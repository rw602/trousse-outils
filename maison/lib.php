<?php
// Maison : stockage chiffré et notifications.
// Le serveur ne voit que des blocs chiffrés, les heures de fin des minuteurs et les adresses d'envoi des téléphones.

function base_dir() {
    $b = dirname(__DIR__);
    while (is_dir($b . '/.git') && dirname($b) !== $b) $b = dirname($b); // hors du dossier du site
    $d = getenv('MAISON_DATA') ?: $b . '/maison-data';
    if (!is_dir($d) && !@mkdir($d, 0700, true)) return null;
    return $d;
}
function b64u($s) { return rtrim(strtr(base64_encode($s), '+/', '-_'), '='); }

/** Lit, modifie et réécrit le fichier d'un foyer sous verrou. $fn reçoit le tableau (ou null) et renvoie [nouveau tableau ou null, résultat]. */
function with_home($dir, $id, $fn) {
    $lock = fopen("$dir/$id.lock", 'c');
    flock($lock, LOCK_EX);
    $f = "$dir/$id.json";
    $cur = is_file($f) ? json_decode(file_get_contents($f), true) : null;
    [$new, $res] = $fn($cur);
    if ($new !== null) {
        $tmp = "$f." . bin2hex(random_bytes(4)) . '.tmp';
        if (file_put_contents($tmp, json_encode($new)) === false || !rename($tmp, $f)) { @unlink($tmp); $res = false; }
    }
    flock($lock, LOCK_UN);
    fclose($lock);
    return $res;
}

/** Clé d'identification du serveur auprès des services de notification (créée au premier usage). */
function vapid($dir) {
    $f = "$dir/vapid.pem";
    if (!is_file($f)) {
        $lock = fopen("$dir/vapid.lock", 'c'); flock($lock, LOCK_EX);
        if (!is_file($f)) {
            $k = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
            if (!$k || !openssl_pkey_export($k, $pem)) return null;
            file_put_contents($f, $pem); chmod($f, 0600);
        }
        flock($lock, LOCK_UN); fclose($lock);
    }
    $k = openssl_pkey_get_private(file_get_contents($f));
    if (!$k) return null;
    $e = openssl_pkey_get_details($k)['ec'];
    return ['key' => $k, 'pub' => b64u("\x04" . str_pad($e['x'], 32, "\0", STR_PAD_LEFT) . str_pad($e['y'], 32, "\0", STR_PAD_LEFT))];
}
function der_to_raw($der) {
    $o = ord($der[1]) & 0x80 ? 3 : 2; $out = '';
    for ($i = 0; $i < 2; $i++) { $l = ord($der[$o + 1]); $n = ltrim(substr($der, $o + 2, $l), "\0"); $out .= str_pad($n, 32, "\0", STR_PAD_LEFT); $o += 2 + $l; }
    return $out;
}
function push_host_ok($url) {
    $p = parse_url($url);
    if (($p['scheme'] ?? '') !== 'https' || isset($p['port']) || isset($p['user'])) return false;
    return (bool)preg_match('/^(fcm\.googleapis\.com|android\.googleapis\.com|([a-z0-9-]+\.)*push\.services\.mozilla\.com|([a-z0-9-]+\.)*push\.apple\.com|([a-z0-9-]+\.)*notify\.windows\.com)$/', $p['host'] ?? '');
}
/** Envoie un signal vide : le téléphone va ensuite lire lui-même, et déchiffrer, le minuteur concerné. Renvoie le code HTTP. */
function push_send($dir, $endpoint) {
    $v = vapid($dir); if (!$v) return 0;
    $p = parse_url($endpoint); $aud = $p['scheme'] . '://' . $p['host'];
    if (getenv('MAISON_TEST') && isset($p['port'])) $aud .= ':' . $p['port'];
    $h = b64u('{"typ":"JWT","alg":"ES256"}') . '.' . b64u(json_encode(['aud' => $aud, 'exp' => time() + 43200, 'sub' => 'https://trousse-outils.alwaysdata.net'], JSON_UNESCAPED_SLASHES));
    openssl_sign($h, $sig, $v['key'], OPENSSL_ALGO_SHA256);
    $jwt = $h . '.' . b64u(der_to_raw($sig));
    $c = curl_init($endpoint);
    curl_setopt_array($c, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => '', CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15,
        CURLOPT_HTTPHEADER => ['TTL: 7200', 'Urgency: high', 'Content-Length: 0', "Authorization: vapid t=$jwt, k={$v['pub']}"]]);
    curl_exec($c); $code = curl_getinfo($c, CURLINFO_RESPONSE_CODE); curl_close($c);
    return $code;
}
/** Envoie les notifications des minuteurs échus d'un foyer. */
function push_due($dir, $id) {
    $subs = with_home($dir, $id, function ($h) {
        if (!$h) return [null, []];
        $now = time(); $due = array_filter($h['due'] ?? [], fn($d) => $d['at'] <= $now);
        if (!$due) return [null, []];
        $h['due'] = array_values(array_filter($h['due'], fn($d) => $d['at'] > $now));
        return [$h, $h['subs'] ?? []];
    });
    $dead = [];
    foreach ($subs ?: [] as $dev => $s) { $c = push_send($dir, $s['e']); if ($c === 404 || $c === 410) $dead[$dev] = $s['e']; }
    if ($dead) with_home($dir, $id, function ($h) use ($dead) { foreach ($dead as $d => $e) if (($h['subs'][$d]['e'] ?? '') === $e) unset($h['subs'][$d]); return [$h, true]; });
    return count($subs ?: []);
}
