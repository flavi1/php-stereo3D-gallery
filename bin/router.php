<?php

declare(strict_types=1);

// Routeur du serveur interne de PHP, utilisé par bin/stereo3d-gallery (aucune copie d'index.php nécessaire).
require __DIR__ . '/../src/autoload.php';

$root = getenv('STEREO3D_ROOT') ?: getcwd();
$title = getenv('STEREO3D_TITLE') ?: 'Galerie stéréo 3D';

$options = [
    'title' => $title,
    'editor' => getenv('STEREO3D_EDITOR') === '1', // toujours éditeur en local (voir bin/stereo3d-gallery)
    'localMusic' => getenv('STEREO3D_EDITOR') === '1', // fichiers son de l'ordinateur (~/Musique…) : bouclage seulement
    'share' => false,                              // un serveur local n'est pas joignable : pas de lien à partager
];
$slideshowDir = getenv('STEREO3D_SLIDESHOW_DIR');
if (is_string($slideshowDir) && $slideshowDir !== '') {
    $options['slideshowDir'] = $slideshowDir;
}

if (Stereo3DGallery\App::run($root, $options) === false) {
    return false;
}
