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

            'js.download' => 'Télécharger',
            'js.video_play' => 'Lire la vidéo',
            'js.video_pause' => 'Mettre la vidéo en pause',
            'js.video_seek' => 'Position dans la vidéo',
            'js.music_on' => 'Musique activée',
            'js.music_off' => 'Musique coupée',
            'js.music_label_on' => 'Couper la musique',
            'js.music_label_off' => 'Activer la musique',
            'js.share' => 'Partager',
            'download' => 'Télécharger',
            'share' => 'Partager',
            'js.share_copied' => 'Lien copié : {url}',
            'js.share_failed' => 'Copie impossible. Lien : {url}',
            'js.share_none' => 'Enregistrez d’abord ce diaporama pour pouvoir le partager.',
            'js.saved' => 'Diaporama « {title} » enregistré.',
            'js.updated' => 'Diaporama « {title} » mis à jour.',
            'js.deleted' => 'Diaporama supprimé.',
            'js.confirm_delete' => 'Confirmer la suppression',
            'js.delete' => 'Supprimer',
            'js.copy_link' => 'Copier le lien',
            'js.error_invalid' => 'Enregistrement refusé : données invalides.',
            'js.error_empty' => 'Aucune photo sélectionnée n’existe encore.',
            'js.error_not_writable' => 'Le dossier des diaporamas n’est pas accessible en écriture.',
            'js.error_forbidden' => 'Réservé à l’éditeur.',
            'js.error_not_found' => 'Diaporama introuvable.',
            'js.error_network' => 'Échec de la requête. Réessayez.',
            'js.selected' => '{n} photo(s) sélectionnée(s)',
            'js.pick' => 'Sélectionner',
            'js.slideshow_none' => 'Aucun diaporama enregistré.',
            'js.open_slideshow' => '{title} ({n})',

            'help_music_btn' => 'Aide : musique de fond',
            'help_music_title' => 'Ajouter une musique de fond',
            'help_music_intro' => 'La musique d’un diaporama enregistré vient d’un fichier « <identifiant>.m3u » rangé dans le dossier des diaporamas, à côté de son fichier « <identifiant>.diaporama.json » (l’identifiant est le nom de ce fichier, sans le suffixe).',
            'help_music_dir' => 'Dossier des diaporamas :',
            'help_music_this' => 'Pour ce diaporama, créez ou modifiez :',
            'help_music_edit' => 'Un morceau par ligne, dans un éditeur de texte. Pour changer la musique, modifiez ce fichier ; pour la couper, supprimez-le. Rechargez ensuite la page : le bouton « Couper la musique » apparaît dans la visionneuse.',
            'help_music_default_title' => 'Musique par défaut (vues non enregistrées)',
            'help_music_default' => 'Sans diaporama enregistré (dossier, période), la visionneuse cherche un fichier « .playlist.m3u » dans AAAA/MM/JJ, sinon dans AAAA/MM, sinon dans AAAA, sinon à la racine :',
            'help_music_paths_title' => 'Chemins acceptés dans le fichier .m3u',
            'help_music_rel' => 'un chemin relatif au fichier .m3u (par exemple « ../musique/a.mp3 »), vers un fichier son situé dans la galerie ;',
            'help_music_site' => 'une adresse du même site, comme « /musique/a.mp3 » ou « https://votre-site/musique/a.mp3 » ;',
            'help_music_origins' => 'une adresse d’un autre site, seulement si l’administrateur l’a déclaré dans l’option « musicOrigins » de index.php ;',
            'help_music_local' => 'en local (utilitaire en ligne de commande) : n’importe quel fichier son de l’ordinateur, comme « ~/Musique/a.mp3 ».',
            'help_music_example' => 'Exemple de fichier .m3u :',
            'help_music_formats' => 'Formats lus : mp3, ogg, opus, flac, wav, m4a, aac.',

            'panel_title' => 'Sélection et diaporamas',
            'period' => 'Période',
            'from' => 'Du',
            'to' => 'Au',
            'show_period' => 'Afficher',
            'days_title' => 'Dates affichées',
            'days_apply' => 'Appliquer',
            'range_label' => 'Du {from} au {to}',
            'range_open_from' => 'Depuis le {from}',
            'range_open_to' => 'Jusqu’au {to}',
            'range_invalid' => 'Période invalide : la date de début doit précéder la date de fin.',
            'range_truncated' => 'Trop de photos : l’affichage s’arrête avant les dernières dates. Réduisez la période.',
            'range_none' => 'Aucune photo sur cette période.',
            'select_all' => 'Tout sélectionner',
            'select_none' => 'Tout désélectionner',
            'save_title' => 'Enregistrer la sélection',
            'slideshow_title' => 'Titre du diaporama',
            'speed' => 'Vitesse',
            'speed_option' => '{n} s par photo',
            'save_new' => 'Enregistrer',
            'save_update' => 'Mettre à jour « {title} »',
            'slideshows' => 'Diaporamas enregistrés',
            'slideshow_play' => 'Lancer le diaporama',
            'slideshow_missing' => '{n} photo(s) de ce diaporama n’existent plus.',
            'slideshow_not_found' => 'Diaporama introuvable.',
            'slideshow_reopen' => 'Rouvrir la période',
            'editor_mode' => 'Mode éditeur',
            'login' => 'Connexion éditeur',
            'login_title' => 'Connexion éditeur',
            'login_password' => 'Mot de passe',
            'login_submit' => 'Se connecter',
            'login_failed' => 'Mot de passe incorrect.',
            'logout' => 'Se déconnecter',
            'back_gallery' => 'Retour à la galerie',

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
            'settings' => 'Réglages',
            'settings_title' => "Réglages d'affichage",
            'profile' => 'Réglage des couleurs',
            'profile_hint' => 'Les réglages enregistrés restent dans ce navigateur. Exportez-les pour les copier ailleurs.',
            'profile_presets' => 'Préréglages',
            'profile_custom' => 'Mes réglages',
            'calibrate' => 'Calibrer à partir de ce réglage…',
            'delete_profile' => 'Supprimer ce réglage',
            'export_profiles' => 'Exporter mes réglages',
            'import_profiles' => 'Importer des réglages',
            'calib_title' => 'Calibrage des couleurs',
            'calib_intro' => 'Mettez vos lunettes. Un carré clair est envoyé à un seul œil : vous le regardez avec l’autre œil '
                . 'et vous réglez les curseurs jusqu’à ce qu’il ne reste aucun résidu de couleur. '
                . 'On règle ici les couleurs, pas la profondeur.',
            'calib_test' => 'Test',
            'calib_test_ghostR' => '1. Œil droit propre : regarder avec l’œil droit seulement',
            'calib_test_ghostL' => '2. Œil gauche propre : regarder avec l’œil gauche seulement',
            'calib_test_gray' => '3. Gris neutre : les deux yeux ouverts',
            'calib_ghostR' => 'Suppression du fantôme dans l’œil droit',
            'calib_gainL' => 'Intensité de l’œil gauche',
            'calib_ghostL' => 'Suppression du fantôme dans l’œil gauche',
            'calib_gainR' => 'Intensité de l’œil droit',
            'calib_sat' => 'Saturation des couleurs',
            'calib_pattern' => 'Motif de calibrage : carrés gris sur fond gris',
            'calib_name' => 'Nom du réglage',
            'calib_save' => 'Enregistrer',
            'calib_reset' => 'Revenir au réglage de départ',
            'calib_cancel' => 'Annuler',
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
            'mode_ana-rc' => 'Anaglyphe rouge/cyan',
            'mode_ana-gm' => 'Anaglyphe vert/magenta',
            'mode_ana-ab' => 'Anaglyphe ambre/bleu',

            'js.photo_of' => 'Photo {n} sur {total}',
            'js.interval_set' => 'Vitesse du diaporama : {level} sur {max}, une photo toutes les {n} secondes',
            'js.playing' => 'Diaporama lancé',
            'js.paused' => 'Diaporama en pause',
            'js.mode_set' => "Mode d'affichage : {mode}",
            'js.swap_on' => 'Yeux inversés',
            'js.swap_off' => 'Yeux dans l’ordre normal',
            'js.load_error' => 'Impossible de charger cette photo.',
            'js.loading' => 'Chargement de la photo…',
            'js.preset_rc-dubois' => 'Rouge/cyan optimisé (Dubois)',
            'js.preset_rc-color' => 'Rouge/cyan couleur',
            'js.preset_rc-gray' => 'Rouge/cyan noir et blanc',
            'js.preset_gm-color' => 'Vert/magenta couleur',
            'js.preset_ab-color' => 'Ambre/bleu couleur',
            'js.profile_set' => 'Réglage des couleurs : {name}',
            'js.profile_saved' => 'Réglage « {name} » enregistré',
            'js.profile_deleted' => 'Réglage « {name} » supprimé',
            'js.profile_need_name' => 'Donnez un nom au réglage.',
            'js.profile_limit' => 'Trop de réglages enregistrés : supprimez-en un d’abord.',
            'js.import_done' => '{n} réglage(s) importé(s)',
            'js.import_none' => 'Aucun réglage valide dans ce fichier.',
            'js.import_error' => 'Ce fichier n’a pas pu être lu.',
            'js.export_none' => 'Aucun réglage personnel à exporter.',
            'js.calib_default_name' => 'Mon écran',
            'js.color_rc_left' => 'rouge',
            'js.color_rc_right' => 'cyan',
            'js.color_gm_left' => 'vert',
            'js.color_gm_right' => 'magenta',
            'js.color_ab_left' => 'ambre',
            'js.color_ab_right' => 'bleu',
            'js.calib_instr_ghostR' => 'Un carré clair est envoyé à l’œil gauche seulement. Fermez l’œil gauche et regardez avec l’œil droit : '
                . 'le carré doit disparaître. Réglez jusqu’à ne plus voir de résidu.',
            'js.calib_instr_ghostL' => 'Un carré clair est envoyé à l’œil droit seulement. Fermez l’œil droit et regardez avec l’œil gauche : '
                . 'le carré doit disparaître. Réglez jusqu’à ne plus voir de résidu.',
            'js.calib_instr_gray' => 'Les deux yeux ouverts, les carrés doivent paraître gris, sans teinte ni bord coloré. '
                . 'Équilibrez l’intensité des deux yeux ou baissez la saturation.',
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
            ['id' => 'ana-rc', 'group' => 'ana'],
            ['id' => 'ana-gm', 'group' => 'ana'],
            ['id' => 'ana-ab', 'group' => 'ana'],
        ];
    }

    /** « 2026-11-30 » -> « lundi 30 novembre 2026 » (null si la date est invalide). */
    public static function longDate(string $ymd): ?string
    {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $ymd, $m) || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return null;
        }
        $days = [1 => 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi', 'dimanche'];
        $months = [1 => 'janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
        $weekday = (int) date('N', (int) mktime(12, 0, 0, (int) $m[2], (int) $m[3], (int) $m[1]));
        return sprintf('%s %d %s %s', $days[$weekday], (int) $m[3], $months[(int) $m[2]], $m[1]);
    }
}
