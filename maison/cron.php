<?php
// À lancer chaque minute par une tâche planifiée : php ~/trousse/maison/cron.php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/lib.php';
$dir = base_dir();
if (!$dir) { fwrite(STDERR, "Dossier de données inaccessible\n"); exit(1); }
foreach (glob("$dir/*.json") as $f) push_due($dir, basename($f, '.json'));
