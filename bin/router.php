<?php

declare(strict_types=1);

// Routeur du serveur interne de PHP, utilisé par bin/stereo3d-gallery (aucune copie d'index.php nécessaire).
require __DIR__ . '/../src/autoload.php';

$root = getenv('STEREO3D_ROOT') ?: getcwd();
$title = getenv('STEREO3D_TITLE') ?: 'Galerie stéréo 3D';

if (Stereo3DGallery\App::run($root, ['title' => $title]) === false) {
    return false;
}
