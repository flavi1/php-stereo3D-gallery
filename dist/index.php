<?php

declare(strict_types=1);

/*
 * Galerie stéréo 3D — à copier à la racine du dossier de photos à parcourir.
 *
 *   cp dist/index.php /chemin/vers/mes/photos/index.php
 *
 * Indiquez ci-dessous où se trouve la bibliothèque (ou définissez la variable
 * d'environnement STEREO3D_GALLERY_LIB). Ensuite, soit votre serveur web sert le dossier,
 * soit, en local :
 *
 *   cd /chemin/vers/mes/photos && php -S localhost:8080 index.php
 */
$lib = getenv('STEREO3D_GALLERY_LIB') ?: '/chemin/vers/php-stereo3d-gallery';

if (!is_file($lib . '/src/autoload.php')) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    exit("Bibliothèque introuvable : $lib\nModifiez \$lib dans " . basename(__FILE__) . ".\n");
}
require $lib . '/src/autoload.php';

$served = Stereo3DGallery\App::run(__DIR__, [
    'title' => 'Galerie stéréo 3D',
    // 'cacheDir' => '/tmp/ma-galerie-cache',   // par défaut : ~/.cache/stereo3d-gallery
]);
if ($served === false) {
    return false; // « php -S » : laisse le serveur interne envoyer l'image d'origine
}
