<?php
require __DIR__ . '/lib.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
function reply($code, $body) { http_response_code($code); echo json_encode($body); exit; }

$dir = base_dir();
if (!$dir) reply(500, ['error' => 'stockage']);
if (isset($_GET['key'])) { $v = vapid($dir); $v ? reply(200, ['key' => $v['pub']]) : reply(500, ['error' => 'cle']); }

$id = $_GET['id'] ?? '';
if (!is_string($id) || !preg_match('/^[0-9a-f]{64}$/', $id)) reply(400, ['error' => 'id']);
$m = $_SERVER['REQUEST_METHOD'];
$file = "$dir/$id.json";

if ($m === 'GET') {
    if (!is_file($file)) reply(404, ['error' => 'absent']);
    push_due($dir, $id);
    $h = json_decode(file_get_contents($file), true);
    if (isset($_GET['v']) && (int)$_GET['v'] === $h['v']) reply(200, ['v' => $h['v']]);
    reply(200, ['v' => $h['v'], 'c' => $h['c']]);
}

$raw = file_get_contents('php://input', false, null, 0, 500001);
if (strlen($raw) > 500000) reply(413, ['error' => 'taille']);
$j = json_decode($raw, true);
if (!is_array($j)) reply(400, ['error' => 'format']);

if ($m === 'PUT') {
    if (!is_string($j['c'] ?? null) || !preg_match('/^[A-Za-z0-9+\/=]+$/', $j['c'])) reply(400, ['error' => 'format']);
    if (!is_file($file) && count(glob("$dir/*.json")) >= 500) reply(507, ['error' => 'plein']);
    push_due($dir, $id);
    $shift = time() - (int)($j['now'] ?? time()); // écart entre l'horloge du téléphone et celle du serveur
    $due = [];
    foreach (array_slice(is_array($j['due'] ?? null) ? $j['due'] : [], 0, 10) as $at) { $at = (int)$at + $shift; if ($at > time() && $at < time() + 86400) $due[] = ['at' => $at]; }
    $r = with_home($dir, $id, function ($h) use ($j, $due) {
        $v = $h['v'] ?? 0;
        if ($v !== (int)($j['base'] ?? -1)) return [null, ['conflict' => true, 'v' => $v, 'c' => $h['c'] ?? null]];
        return [['v' => $v + 1, 'c' => $j['c'], 'due' => $due, 'subs' => $h['subs'] ?? []], ['v' => $v + 1]];
    });
    if (!$r) reply(500, ['error' => 'écriture']);
    reply(isset($r['conflict']) ? 409 : 200, $r);
}

if ($m === 'POST') { // inscription d'un appareil aux notifications
    $dev = $j['dev'] ?? ''; $e = $j['e'] ?? null;
    if (!is_string($dev) || !preg_match('/^[a-z0-9]{6,32}$/', $dev)) reply(400, ['error' => 'format']);
    if ($e !== null && (!is_string($e) || strlen($e) > 1000 || !(push_host_ok($e) || getenv('MAISON_TEST')))) reply(400, ['error' => 'adresse']);
    if (!is_file($file)) reply(404, ['error' => 'absent']);
    $r = with_home($dir, $id, function ($h) use ($dev, $e) {
        $s = $h['subs'] ?? []; foreach ($s as $k => $x) if ($x['e'] === $e) unset($s[$k]);
        if ($e === null) unset($s[$dev]); else { if (count($s) >= 10 && !isset($s[$dev])) return [null, ['full' => true]]; $s[$dev] = ['e' => $e]; }
        $h['subs'] = $s; return [$h, ['ok' => true]];
    });
    if (!empty($j['test']) && $e !== null) $r['push'] = push_send($dir, $e);
    reply($r ? 200 : 500, $r ?: ['error' => 'écriture']);
}
reply(405, ['error' => 'méthode']);
