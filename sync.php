<?php
// Trousse à outils : stockage des données synchronisées.
// Le serveur ne reçoit que des blocs chiffrés sur l'appareil avec le code de synchronisation :
// il ne peut pas les lire. Chaque bloc est rangé sous un identifiant dérivé du code (64 caractères hexadécimaux).

$ALLOWED_ORIGINS = ['https://rw602.github.io'];
$MAX_BYTES = 2000000;   // taille maximale d'un bloc
$MAX_FILES = 3000;      // nombre maximal de codes enregistrés

$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if (in_array($origin, $ALLOWED_ORIGINS, true)) {
    header('Access-Control-Allow-Origin: ' . $origin);
    header('Vary: Origin');
    header('Access-Control-Allow-Methods: GET, PUT, DELETE, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type');
    header('Access-Control-Max-Age: 86400');
}
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function reply($code, $body) { http_response_code($code); echo json_encode($body); exit; }

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($method === 'OPTIONS') { http_response_code(204); exit; }
if (isset($_GET['ping'])) reply(200, ['ok' => true]);

// Relier un appareil : boîte de passage à usage unique, effacée dès sa lecture ou après 3 minutes.
// Son contenu est chiffré pour l'appareil qui affiche le QR code ; le serveur ne peut pas le lire.
if (isset($_GET['lien'])) {
    $l = $_GET['lien'];
    if (!is_string($l) || !preg_match('/^[0-9a-f]{24}$/', $l)) reply(400, ['error' => 'lien']);
    $d = dirname(__DIR__) . '/trousse-data/liens';
    if (!is_dir($d) && !@mkdir($d, 0700, true)) reply(500, ['error' => 'stockage']);
    $f = "$d/$l.json";
    if ($method === 'GET') {
        $p = "$f." . bin2hex(random_bytes(4)) . '.lu';
        if (!is_file($f) || filemtime($f) < time() - 180 || !@rename($f, $p)) reply(404, ['error' => 'absent']);
        $c = file_get_contents($p); @unlink($p); echo $c; exit;
    }
    if ($method !== 'PUT') reply(405, ['error' => 'méthode']);
    foreach (glob("$d/*") ?: [] as $x) if (@filemtime($x) < time() - 180) @unlink($x);
    $j = json_decode(file_get_contents('php://input', false, null, 0, 4001), true);
    if (!is_array($j) || !is_string($j['c'] ?? null) || !preg_match('/^[A-Za-z0-9+\/=]{1,3000}$/', $j['c'])) reply(400, ['error' => 'format']);
    if (count(glob("$d/*") ?: []) > 100) reply(429, ['error' => 'plein']);
    $h = @fopen($f, 'x'); if (!$h) reply(409, ['error' => 'déjà']);
    fwrite($h, json_encode(['c' => $j['c']])); fclose($h); reply(200, ['ok' => true]);
}

$id = $_GET['id'] ?? '';
if (!is_string($id) || !preg_match('/^[0-9a-f]{64}$/', $id)) reply(400, ['error' => 'id']);

// Les données sont gardées hors du dossier du site.
$dir = dirname(__DIR__) . '/trousse-data';
if (!is_dir($dir) && !@mkdir($dir, 0700, true)) reply(500, ['error' => 'stockage']);
$file = $dir . '/' . $id . '.json';

if ($method === 'GET') {
    if (!is_file($file)) reply(404, ['error' => 'absent']);
    readfile($file);
    exit;
}

if ($method === 'PUT') {
    $raw = file_get_contents('php://input', false, null, 0, $MAX_BYTES + 1);
    if ($raw === false || strlen($raw) > $MAX_BYTES) reply(413, ['error' => 'taille']);
    $j = json_decode($raw, true);
    if (!is_array($j) || !isset($j['c']) || !is_string($j['c']) || !preg_match('/^[A-Za-z0-9+\/=]+$/', $j['c'])) reply(400, ['error' => 'format']);
    if (!is_file($file) && count(glob($dir . '/*.json')) >= $MAX_FILES) reply(507, ['error' => 'plein']);
    $out = json_encode(['c' => $j['c'], 't' => (int)($j['t'] ?? 0), 'v' => (int)($j['v'] ?? 1)]);
    $tmp = $file . '.' . bin2hex(random_bytes(6)) . '.tmp';
    if (file_put_contents($tmp, $out, LOCK_EX) === false || !rename($tmp, $file)) { @unlink($tmp); reply(500, ['error' => 'écriture']); }
    reply(200, ['ok' => true]);
}

if ($method === 'DELETE') {
    if (is_file($file)) @unlink($file);
    reply(200, ['ok' => true]);
}

reply(405, ['error' => 'méthode']);
