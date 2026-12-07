<?php

declare(strict_types=1);

/*
 * Galerie stéréo 3D — à copier à la racine du dossier de photos à parcourir.
 *
 *   cp dist/index.php /chemin/vers/mes/photos/index.php
 *
 * Diaporamas : les fichiers « *.diaporama.json » sont rangés à côté de ce fichier (option « slideshowDir »). Les
 * visiteurs les ouvrent par leur lien ; seul l'éditeur en crée, en modifie ou en supprime. Pour activer la
 * connexion éditeur, générez un mot de passe haché et collez-le dans $editorHash ci-dessous :
 *
 *   php -r 'echo password_hash("mon mot de passe", PASSWORD_DEFAULT), "\n";'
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

$editorHash = getenv('STEREO3D_EDITOR_HASH') ?: ''; // ou collez ici le hachage : '$2y$10$...'

$served = Stereo3DGallery\App::run(__DIR__, [
    'title' => 'Galerie stéréo 3D',
    // Éditeur : connexion par mot de passe. Sans hachage, tout le monde est visiteur (lecture seule).
    // Dans un CMS (Grav, WordPress…), remplacez par une fonction : 'editor' => fn () => utilisateur_connecté(),
    'editor' => $editorHash !== '' ? new Stereo3DGallery\Editor($editorHash) : false,
    // Bouton « Mettre à jour la galerie » (git pull de la bibliothèque) pour l'éditeur connecté :
    'libDir' => $lib,
    // 'share' => false,            // masquer les boutons de partage de lien
    // 'slideshowDir' => __DIR__,   // dossier des diaporamas (par défaut : celui de index.php)
    // 'cacheDir' => '/tmp/ma-galerie-cache',   // par défaut : ~/.cache/stereo3d-gallery
]);
if ($served === false) {
    return false; // « php -S » : laisse le serveur interne envoyer l'image d'origine
}
