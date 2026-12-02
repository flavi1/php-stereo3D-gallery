<?php

declare(strict_types=1);

namespace Stereo3DGallery;

/** Tous les textes de l'interface (français). Les clés « js.* » sont aussi envoyées au visualiseur. */
final class Messages
{
    /** @return array<string, string> */
    public static function fr(): array
    {
        return [
            'lang' => 'fr',
            'skip' => 'Aller au contenu',
            'breadcrumb' => "Fil d'Ariane",
            'home' => 'Accueil',
            'folders' => 'Dossiers',
            'photos' => 'Photos',
            'photos_count' => '{n} photo(s)',
            'no_photos' => 'Aucune photo dans ce dossier.',
            'no_js' => 'Le visualiseur 3D nécessite JavaScript. Sans lui, chaque vignette ouvre la photo d’origine.',
            'not_found' => 'Dossier introuvable.',
            'badge_3d' => '3D',

            'viewer_label' => 'Visionneuse de photos',
            'viewer_slide' => 'diapositive',
            'viewer_carousel' => 'carrousel',
            'close' => 'Fermer',
            'prev' => 'Photo précédente',
            'next' => 'Photo suivante',
            'play' => 'Lancer le diaporama',
            'pause' => 'Mettre le diaporama en pause',
            'speed_down' => 'Ralentir le diaporama',
            'speed_up' => 'Accélérer le diaporama',
            'js.interval' => 'Vitesse : {level}/{max} ({n} s)',
            'mode' => "Mode d'affichage",
            'swap' => 'Inverser les yeux',
            'fullscreen' => 'Plein écran',
            'exit_fullscreen' => 'Quitter le plein écran',
            'help' => 'Raccourcis : flèches gauche et droite pour changer de photo, Début et Fin pour la première '
                . 'et la dernière, espace pour lancer ou arrêter le diaporama, plus et moins pour sa vitesse, '
                . 'F pour le plein écran, M pour changer de mode d’affichage, Échap pour fermer.',

            'group_2d' => 'Écran 2D',
            'group_tv' => 'Téléviseur 3D',
            'group_vr' => 'Casque / vision parallèle',
            'group_ana' => 'Lunettes anaglyphes',
            'mode_2d' => '2D (vue gauche)',
            'mode_sbs' => 'Côte à côte (SBS demi-largeur)',
            'mode_tab' => 'Haut-bas (TAB demi-hauteur)',
            'mode_parallel' => 'Côte à côte sans déformation',
            'mode_ana-dubois' => 'Rouge/cyan optimisé (Dubois)',
            'mode_ana-color' => 'Rouge/cyan couleur',
            'mode_ana-gray' => 'Rouge/cyan noir et blanc',
            'mode_ana-gm' => 'Vert/magenta',

            'js.photo_of' => 'Photo {n} sur {total}',
            'js.interval_set' => 'Vitesse du diaporama : {level} sur {max}, une photo toutes les {n} secondes',
            'js.playing' => 'Diaporama lancé',
            'js.paused' => 'Diaporama en pause',
            'js.mode_set' => "Mode d'affichage : {mode}",
            'js.swap_on' => 'Yeux inversés',
            'js.swap_off' => 'Yeux dans l’ordre normal',
            'js.load_error' => 'Impossible de charger cette photo.',
            'js.loading' => 'Chargement de la photo…',
        ];
    }

    /** @return list<array{id: string, group: string}> */
    public static function modes(): array
    {
        return [
            ['id' => '2d', 'group' => '2d'],
            ['id' => 'sbs', 'group' => 'tv'],
            ['id' => 'tab', 'group' => 'tv'],
            ['id' => 'parallel', 'group' => 'vr'],
            ['id' => 'ana-dubois', 'group' => 'ana'],
            ['id' => 'ana-color', 'group' => 'ana'],
            ['id' => 'ana-gray', 'group' => 'ana'],
            ['id' => 'ana-gm', 'group' => 'ana'],
        ];
    }
}
