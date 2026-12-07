<?php

/*
 * Mise à jour ponctuelle de la bibliothèque par « git pull », quand on n'a pas de shell sur le serveur.
 * FICHIER TEMPORAIRE, SANS PROTECTION : n'importe qui connaissant l'adresse peut le lancer. Envoyez-le par FTP,
 * ouvrez-le une fois dans le navigateur ; il se supprime tout seul après son exécution (vérifiez quand même qu'il a disparu).
 */
$libDir = __DIR__ . '/../../private/php-stereo3d-gallery';

header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');

$lib = realpath($libDir);
if ($lib === false || !file_exists($lib . '/.git')) {
    exit("Dépôt git introuvable : $libDir\n");
}
$disabled = array_map('trim', explode(',', (string) ini_get('disable_functions')));
if (!function_exists('proc_open') || in_array('proc_open', $disabled, true)) {
    exit("proc_open est désactivé sur ce serveur : impossible de lancer git d'ici.\n");
}

$env = ['GIT_TERMINAL_PROMPT' => '0', 'LC_ALL' => 'C', 'PATH' => getenv('PATH') ?: '/usr/local/bin:/usr/bin:/bin', 'HOME' => getenv('HOME') ?: sys_get_temp_dir()];
$process = proc_open(['git', '-C', $lib, 'pull', '--ff-only'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $env);
if (!is_resource($process)) {
    exit("Impossible de lancer git (installé ?).\n");
}
$out = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
fclose($pipes[1]);
fclose($pipes[2]);
$code = proc_close($process);

echo "git pull --ff-only dans $lib\n\n", trim($out) === '' ? "(aucune sortie)\n" : trim($out) . "\n", "\nCode de sortie : $code\n";
if ($code === 0 && @unlink(__FILE__)) {
    echo "\nCe fichier s'est supprimé. Rechargez la galerie avec Ctrl+F5.\n";
} else {
    echo "\nSUPPRIMEZ ce fichier (gitpull.php) du serveur dès que possible.\n";
}
