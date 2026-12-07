<?php

/*
 * Mise à jour ponctuelle de la bibliothèque par « git pull », quand on n'a pas de shell sur le serveur.
 * FICHIER TEMPORAIRE, SANS PROTECTION : n'importe qui connaissant l'adresse peut le lancer. Envoyez-le par FTP,
 * ouvrez-le une fois dans le navigateur ; il se supprime tout seul après une exécution réussie.
 *
 *   gitpull.php             git pull --ff-only
 *   gitpull.php?repair=1    réparation : écarte l'index git (.git/index → .git/index.abimé), puis git fetch et
 *                           git reset --hard sur la branche suivie. Écrase toute modification locale de la
 *                           bibliothèque (il n'est pas censé y en avoir). À utiliser si git répond « Unknown index
 *                           entry format », signe d'un index ou de fichiers abîmés par un envoi FTP en mode texte.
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

function git(string $lib, array $args): array
{
    $env = ['GIT_TERMINAL_PROMPT' => '0', 'LC_ALL' => 'C', 'PATH' => getenv('PATH') ?: '/usr/local/bin:/usr/bin:/bin', 'HOME' => getenv('HOME') ?: sys_get_temp_dir()];
    $process = proc_open(['git', '-C', $lib, ...$args], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $env);
    if (!is_resource($process)) {
        return [1, "Impossible de lancer git (installé ?).\n"];
    }
    $out = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
    $status = proc_get_status($process);
    $closed = proc_close($process);
    // proc_close renvoie -1 quand le code a déjà été lu par proc_get_status
    $code = $closed !== -1 ? $closed : (int) ($status['exitcode'] ?? 1);
    echo '$ git ', implode(' ', $args), "\n", trim($out) === '' ? "(aucune sortie)\n" : trim($out) . "\n", "→ code $code\n\n";
    return [$code, $out];
}

echo "Bibliothèque : $lib\n";
$version = shell_exec('git --version 2>&1');
echo 'Version : ', trim((string) $version), "\n\n";

if (isset($_GET['repair'])) {
    $index = $lib . '/.git/index';
    if (is_file($index)) {
        $moved = @rename($index, $index . '.abimé');
        echo $moved ? "Index écarté : .git/index.abimé\n\n" : "Impossible d'écarter .git/index (droits ?).\n\n";
    }
    [$code] = git($lib, ['fetch', '--all', '--prune']);
    if ($code === 0) {
        [$code] = git($lib, ['reset', '--hard', '@{u}']);
    }
} else {
    [$code] = git($lib, ['pull', '--ff-only']);
}

if ($code === 0 && @unlink(__FILE__)) {
    echo "Terminé. Ce fichier s'est supprimé. Rechargez la galerie avec Ctrl+F5.\n";
} else {
    echo $code === 0 ? "Terminé.\n" : "Échec.\n", "SUPPRIMEZ ce fichier (gitpull.php) du serveur dès que possible.\n";
}
