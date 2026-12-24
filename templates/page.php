<?php
/**
 * Gabarit de la page. Variables : $t (textes), $title, $pageTitle, $rel, $mode (dir|range|show), $crumbs, $folders,
 * $photos, $sections, $notice, $from, $to, $days, $slideshow, $audio, $slideshows, $isEditor, $share,
 * $editorAuth, $canWrite, $canUpdate, $music, $modes, $data, $assetVersion ; helpers : $e (échapper), $q (chemin dans une URL), $fmt (remplacer {n}).
 *
 * @var array<string, string> $t
 */
$json = json_encode(
    $data,
    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
);
$groups = [];
foreach ($modes as $displayMode) {
    $groups[$displayMode['group']][] = $displayMode['id'];
}
?>
<!doctype html>
<html lang="<?= $e($t['lang']) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="light dark">
<title><?= $e($pageTitle) ?></title>
<link rel="icon" href="?asset=favicon.svg&amp;v=<?= $assetVersion('favicon.svg') ?>" type="image/svg+xml">
<link rel="stylesheet" href="?asset=viewer.css&amp;v=<?= $assetVersion('viewer.css') ?>">
<link rel="stylesheet" href="?asset=ui.css&amp;v=<?= $assetVersion('ui.css') ?>">
<script src="?asset=stereo-layout.js&amp;v=<?= $assetVersion('stereo-layout.js') ?>" defer></script>
<script src="?asset=duration.js&amp;v=<?= $assetVersion('duration.js') ?>" defer></script>
<script src="?asset=viewer.js&amp;v=<?= $assetVersion('viewer.js') ?>" defer></script>
<?php if ($isEditor) : ?>
<script src="?asset=ui-core.js&amp;v=<?= $assetVersion('ui-core.js') ?>" defer></script>
<script src="?asset=playlist.js&amp;v=<?= $assetVersion('playlist.js') ?>" defer></script>
<?php endif; ?>
<script src="?asset=chrome.js&amp;v=<?= $assetVersion('chrome.js') ?>" defer></script>
<script src="?asset=filters.js&amp;v=<?= $assetVersion('filters.js') ?>" defer></script>
<script src="?asset=selection.js&amp;v=<?= $assetVersion('selection.js') ?>" defer></script>
<script src="?asset=lang.js&amp;v=<?= $assetVersion('lang.js') ?>" defer></script>
</head>
<body>
<svg xmlns="http://www.w3.org/2000/svg" width="0" height="0" class="sprite" aria-hidden="true" focusable="false">
<?php // Icônes Tabler (licence MIT), tracé « outline » 24 px : https://tabler.io/icons ?>
<symbol id="i-dots" viewBox="0 0 24 24"><path d="M12 12m-1 0a1 1 0 1 0 2 0a1 1 0 1 0 -2 0"/><path d="M12 19m-1 0a1 1 0 1 0 2 0a1 1 0 1 0 -2 0"/><path d="M12 5m-1 0a1 1 0 1 0 2 0a1 1 0 1 0 -2 0"/></symbol>
<symbol id="i-download" viewBox="0 0 24 24"><path d="M4 17v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2 -2v-2"/><path d="M7 11l5 5l5 -5"/><path d="M12 4l0 12"/></symbol>
<symbol id="i-settings" viewBox="0 0 24 24"><path d="M4 6h8"/><path d="M16 6h4"/><circle cx="14" cy="6" r="2"/><path d="M4 12h2"/><path d="M10 12h10"/><circle cx="8" cy="12" r="2"/><path d="M4 18h10"/><path d="M18 18h2"/><circle cx="16" cy="18" r="2"/></symbol>
<symbol id="i-copy" viewBox="0 0 24 24"><path d="M7 7m0 2.667a2.667 2.667 0 0 1 2.667 -2.667h8.666a2.667 2.667 0 0 1 2.667 2.667v8.666a2.667 2.667 0 0 1 -2.667 2.667h-8.666a2.667 2.667 0 0 1 -2.667 -2.667z"/><path d="M4.012 16.737a2.005 2.005 0 0 1 -1.012 -1.737v-10c0 -1.1 .9 -2 2 -2h10c.75 0 1.158 .385 1.5 1"/></symbol>
<symbol id="i-pencil" viewBox="0 0 24 24"><path d="M4 20h4l10.5 -10.5a2.828 2.828 0 1 0 -4 -4l-10.5 10.5v4"/><path d="M13.5 6.5l4 4"/></symbol>
<symbol id="i-chevron-left" viewBox="0 0 24 24"><path d="M15 6l-6 6l6 6"/></symbol>
<symbol id="i-chevron-right" viewBox="0 0 24 24"><path d="M9 6l6 6l-6 6"/></symbol>
<symbol id="i-trash" viewBox="0 0 24 24"><path d="M4 7l16 0"/><path d="M10 11l0 6"/><path d="M14 11l0 6"/><path d="M5 7l1 12a2 2 0 0 0 2 2h8a2 2 0 0 0 2 -2l1 -12"/><path d="M9 7v-3a1 1 0 0 1 1 -1h4a1 1 0 0 1 1 1v3"/></symbol>
<symbol id="i-playlist-add" viewBox="0 0 24 24"><path d="M19 8h-14"/><path d="M5 12h9"/><path d="M11 16h-6"/><path d="M15 16h6"/><path d="M18 13v6"/></symbol>
<symbol id="i-playlist-x" viewBox="0 0 24 24"><path d="M19 8h-14"/><path d="M5 12h14"/><path d="M5 16h6"/><path d="M16 16l4 4"/><path d="M20 16l-4 4"/></symbol>
<symbol id="i-playlist" viewBox="0 0 24 24"><path d="M14 17v-13h4"/><path d="M3 6h7"/><path d="M3 10h7"/><path d="M3 14h4"/><path d="M14 17m-3 0a3 3 0 1 0 6 0a3 3 0 1 0 -6 0"/></symbol>
<symbol id="i-video-play" viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="14" rx="3"/><path d="M10 9.5v5l4.5 -2.5z"/></symbol>
<symbol id="i-video-pause" viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="14" rx="3"/><path d="M10 9.5v5"/><path d="M14 9.5v5"/></symbol>
<symbol id="i-volume" viewBox="0 0 24 24"><path d="M15 8a5 5 0 0 1 0 8"/><path d="M17.7 5a9 9 0 0 1 0 14"/><path d="M6 15h-2a1 1 0 0 1 -1 -1v-4a1 1 0 0 1 1 -1h2l3.5 -4.5a.8 .8 0 0 1 1.5 .5v14a.8 .8 0 0 1 -1.5 .5l-3.5 -4.5"/></symbol>
<symbol id="i-volume-off" viewBox="0 0 24 24"><path d="M16 10l4 4m0 -4l-4 4"/><path d="M6 15h-2a1 1 0 0 1 -1 -1v-4a1 1 0 0 1 1 -1h2l3.5 -4.5a.8 .8 0 0 1 1.5 .5v14a.8 .8 0 0 1 -1.5 .5l-3.5 -4.5"/></symbol>
<symbol id="i-pause" viewBox="0 0 24 24"><rect x="6" y="5" width="4" height="14" rx="1"/><rect x="14" y="5" width="4" height="14" rx="1"/></symbol>
<symbol id="i-stop" viewBox="0 0 24 24"><rect x="6" y="6" width="12" height="12" rx="2"/></symbol>
<symbol id="i-skip-prev" viewBox="0 0 24 24"><path d="M20 5v14l-12 -7z"/><path d="M5 5v14"/></symbol>
<symbol id="i-skip-next" viewBox="0 0 24 24"><path d="M4 5v14l12 -7z"/><path d="M19 5v14"/></symbol>
<symbol id="i-up" viewBox="0 0 24 24"><path d="M6 15l6 -6l6 6"/></symbol>
<symbol id="i-down" viewBox="0 0 24 24"><path d="M6 9l6 6l6 -6"/></symbol>
<symbol id="i-grip" viewBox="0 0 24 24"><path d="M9 5m-1 0a1 1 0 1 0 2 0a1 1 0 1 0 -2 0"/><path d="M9 12m-1 0a1 1 0 1 0 2 0a1 1 0 1 0 -2 0"/><path d="M9 19m-1 0a1 1 0 1 0 2 0a1 1 0 1 0 -2 0"/><path d="M15 5m-1 0a1 1 0 1 0 2 0a1 1 0 1 0 -2 0"/><path d="M15 12m-1 0a1 1 0 1 0 2 0a1 1 0 1 0 -2 0"/><path d="M15 19m-1 0a1 1 0 1 0 2 0a1 1 0 1 0 -2 0"/></symbol>
<symbol id="i-play" viewBox="0 0 24 24"><path d="M7 4v16l13 -8z"/></symbol>
<symbol id="i-check" viewBox="0 0 24 24"><path d="M5 12l5 5l10 -10"/></symbol>
<symbol id="i-x" viewBox="0 0 24 24"><path d="M18 6l-12 12"/><path d="M6 6l12 12"/></symbol>
<symbol id="i-map-pin" viewBox="0 0 24 24"><path d="M9 11a3 3 0 1 0 6 0a3 3 0 0 0 -6 0"/><path d="M17.657 16.657l-4.243 4.243a2 2 0 0 1 -2.827 0l-4.244 -4.243a8 8 0 1 1 11.314 0z"/></symbol>
<symbol id="i-message" viewBox="0 0 24 24"><path d="M4 21v-13a3 3 0 0 1 3 -3h10a3 3 0 0 1 3 3v6a3 3 0 0 1 -3 3h-9l-4 4"/><path d="M8 9h8"/><path d="M8 13h6"/></symbol>
<symbol id="i-sort" viewBox="0 0 24 24"><path d="M3 9l4 -4l4 4m-4 -4v14"/><path d="M21 15l-4 4l-4 -4m4 4v-14"/></symbol>
<symbol id="i-plus" viewBox="0 0 24 24"><path d="M12 5l0 14"/><path d="M5 12l14 0"/></symbol>
<symbol id="i-upload" viewBox="0 0 24 24"><path d="M4 17v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2 -2v-2"/><path d="M7 9l5 -5l5 5"/><path d="M12 4l0 12"/></symbol>
<symbol id="i-music" viewBox="0 0 24 24"><path d="M3 17a3 3 0 1 0 6 0a3 3 0 0 0 -6 0"/><path d="M13 17a3 3 0 1 0 6 0a3 3 0 0 0 -6 0"/><path d="M9 17v-13h10v13"/><path d="M9 8h10"/></symbol>
<symbol id="i-photo" viewBox="0 0 24 24"><path d="M15 8h.01"/><path d="M3 6a3 3 0 0 1 3 -3h12a3 3 0 0 1 3 3v12a3 3 0 0 1 -3 3h-12a3 3 0 0 1 -3 -3v-12z"/><path d="M3 16l5 -5c.928 -.893 2.072 -.893 3 0l5 5"/><path d="M14 14l1 -1c.928 -.893 2.072 -.893 3 0l3 3"/></symbol>
</svg>
<a class="skip-link" href="#main"><?= $e($t['skip']) ?></a>
<a class="skip-link" href="#panel"><?= $e($t['panel_title']) ?></a>

<header class="site-header" id="site-header">
    <div class="site-header__main">
        <h1 id="page-title" tabindex="-1"><?= $e($title) ?></h1>
        <nav aria-label="<?= $e($t['breadcrumb']) ?>">
            <ol class="breadcrumb">
                <?php if ($crumbs === []) : ?>
                    <li><span aria-current="page"><?= $e($t['home']) ?></span></li>
                <?php else : ?>
                    <li><a href="?"><?= $e($t['home']) ?></a></li>
                    <?php foreach ($crumbs as $i => $crumb) : ?>
                        <?php if ($i === count($crumbs) - 1) : ?>
                            <li><span aria-current="page"><?= $e($crumb['name']) ?></span></li>
                        <?php else : ?>
                            <li><a href="?dir=<?= $q($crumb['path']) ?>"><?= $e($crumb['name']) ?></a></li>
                        <?php endif; ?>
                    <?php endforeach; ?>
                <?php endif; ?>
            </ol>
        </nav>
    </div>
    <div class="site-header__tools">
        <?php include __DIR__ . '/lang.php'; ?>
        <?php if ($isEditor) : ?>
            <button type="button" id="gallery-settings-btn" class="iconbtn iconbtn--bordered" aria-haspopup="dialog" aria-label="<?= $e($t['gallery_settings_btn']) ?>" title="<?= $e($t['gallery_settings_btn']) ?>"><svg class="ic" aria-hidden="true" focusable="false"><use href="#i-settings"/></svg></button>
        <?php endif; ?>
        <?php if ($editorAuth === 'logout') : ?>
            <form method="post" action="?logout" class="site-header__auth">
                <span class="badge-editor"><?= $e($t['editor_mode']) ?></span>
                <button type="submit" class="btn"><?= $e($t['logout']) ?></button>
            </form>
        <?php elseif ($editorAuth === 'login') : ?>
            <p class="site-header__auth"><a href="?login"><?= $e($t['login']) ?></a></p>
        <?php elseif ($isEditor) : ?>
            <p class="site-header__auth"><span class="badge-editor"><?= $e($t['editor_mode']) ?></span></p>
        <?php endif; ?>
    </div>
</header>

<div class="layout">
<main id="main" tabindex="-1">
    <?php if ($folders !== []) : ?>
        <section aria-labelledby="h-folders">
            <h2 id="h-folders"><?= $e($t['folders']) ?></h2>
            <ul class="folders">
                <?php foreach ($folders as $folder) : ?>
                    <li><a href="?dir=<?= $q($folder['path']) ?>"><?= $e($folder['name']) ?></a></li>
                <?php endforeach; ?>
            </ul>
        </section>
    <?php endif; ?>

    <?php if (!empty($dateNav)) : ?>
        <nav class="datenav" aria-label="<?= $e($t['date_nav']) ?>">
            <?php if (isset($dateNav['prev'])) : ?><a class="btn datenav__prev" rel="prev" href="?dir=<?= $q($dateNav['prev']['path']) ?>" aria-label="<?= $e($dateNav['prev']['aria']) ?>"><svg class="ic" aria-hidden="true" focusable="false"><use href="#i-chevron-left"/></svg> <?= $e($dateNav['prev']['label']) ?></a><?php endif; ?>
            <?php if (isset($dateNav['next'])) : ?><a class="btn datenav__next" rel="next" href="?dir=<?= $q($dateNav['next']['path']) ?>" aria-label="<?= $e($dateNav['next']['aria']) ?>"><?= $e($dateNav['next']['label']) ?> <svg class="ic" aria-hidden="true" focusable="false"><use href="#i-chevron-right"/></svg></a><?php endif; ?>
        </nav>
    <?php endif; ?>

    <section aria-labelledby="h-photos">
        <h2 id="h-photos"><?= $e($slideshow['title'] ?? $t['photos']) ?> <span class="count">(<?= $e($fmt($t['photos_count'], ['{n}' => (string) count($photos)])) ?>)</span></h2>
        <?php if ($notice !== null) : ?>
            <p class="notice" role="status"><?= $e($notice) ?></p>
        <?php endif; ?>
        <?php if ($photos === []) : ?>
            <?php if ($mode === 'dir') : ?><p><?= $e($t['no_photos']) ?></p><?php endif; ?>
        <?php else : ?>
            <noscript><p><?= $e($t['no_js']) ?></p></noscript>
            <?php if ($slideshow !== null && !$isEditor) : ?>
                <p id="slideshow-play-row" class="pl__bar pl__bar--sticky"><button type="button" id="slideshow-play" class="btn btn--primary" hidden><svg class="ic" aria-hidden="true" focusable="false"><use href="#i-play"/></svg> <?= $e($t['slideshow_play']) ?></button></p>
            <?php endif; ?>
        <?php if ($isEditor && $slideshow !== null) : ?>
            <?php // Éditeur de liste de lecture : rempli par playlist.js (sans JavaScript, la grille ci-dessous reste affichée). ?>
            <div id="playlist" class="pl" data-id="<?= $e($slideshow['id']) ?>" hidden>
                <div class="pl__sticky" id="pl-sticky">
                <p id="slideshow-play-row" class="pl__bar">
                    <button type="button" id="slideshow-play" class="btn btn--primary" hidden><svg class="ic" aria-hidden="true" focusable="false"><use href="#i-play"/></svg> <?= $e($t['slideshow_play']) ?></button>
                    <button type="button" id="pl-delete" class="btn btn--danger pl__bar-delete"><svg class="ic" aria-hidden="true" focusable="false"><use href="#i-trash"/></svg> <?= $e($t['pl_delete']) ?></button>
                </p>
                <div class="pl__head">
                    <div class="pl__field"><label for="pl-title"><?= $e($t['slideshow_title']) ?></label>
                        <input type="text" id="pl-title" maxlength="120" autocomplete="off" value="<?= $e($slideshow['title']) ?>"></div>
                    <div class="pl__field"><label for="pl-speed"><?= $e($t['speed']) ?></label>
                        <select id="pl-speed" data-label="<?= $e($t['speed_option']) ?>"></select></div>
                    <div class="pl__field pl__field--check"><label class="panel__check"><input type="checkbox" id="pl-loop"> <?= $e($t['loop']) ?></label></div>
                    <p id="pl-summary" class="pl__summary"></p>
                    <p id="pl-save-state" class="pl__state" role="status"></p>
                </div>
                </div>
                <div class="pl__tabs" role="tablist" aria-label="<?= $e($t['pl_tabs']) ?>">
                    <button type="button" role="tab" id="pl-tab-photos" aria-controls="pl-panel-photos" aria-selected="true" class="pl__tab"><svg class="ic" aria-hidden="true" focusable="false"><use href="#i-photo"/></svg> <?= $e($t['pl_tab_photos']) ?> <span id="pl-count-photos" class="count"></span></button>
                    <button type="button" role="tab" id="pl-tab-audio" aria-controls="pl-panel-audio" aria-selected="false" tabindex="-1" class="pl__tab"><svg class="ic" aria-hidden="true" focusable="false"><use href="#i-music"/></svg> <?= $e($t['pl_tab_audio']) ?> <span id="pl-count-audio" class="count"></span></button>
                </div>
                <div id="pl-panel-photos" role="tabpanel" aria-labelledby="pl-tab-photos" class="pl__panel" tabindex="-1">
                    <div class="pl__tools" role="group" aria-label="<?= $e($t['pl_tools']) ?>">
                        <button type="button" id="pl-add-message" class="btn" aria-haspopup="dialog"><svg class="ic" aria-hidden="true" focusable="false"><use href="#i-message"/></svg> <?= $e($t['pl_add_message']) ?></button>
                        <button type="button" id="pl-add-place" class="btn" aria-haspopup="dialog"><svg class="ic" aria-hidden="true" focusable="false"><use href="#i-map-pin"/></svg> <?= $e($t['pl_add_place']) ?></button>
                        <button type="button" id="pl-add-media" class="btn" aria-haspopup="dialog"><svg class="ic" aria-hidden="true" focusable="false"><use href="#i-upload"/></svg> <?= $e($t['pl_add_media']) ?></button>
                        <input type="file" id="pl-media-file" accept="image/*,video/*,.jpg,.jpeg,.png,.webp,.gif,.avif,.mp4,.m4v,.mov,.webm,.mkv" class="sr-only" tabindex="-1" aria-hidden="true">
                        <button type="button" id="pl-sort-date" class="btn" aria-haspopup="dialog"><svg class="ic" aria-hidden="true" focusable="false"><use href="#i-sort"/></svg> <?= $e($t['pl_sort_date']) ?></button>
                    </div>
                    <ol id="pl-photos" class="pl__list"></ol>
                    <p id="pl-photos-empty" class="pl__empty" hidden><?= $e($t['pl_empty']) ?></p>
                    <p id="pl-filter-empty" class="pl__empty" role="status" hidden><?= $e($t['js.pl_filter_empty']) ?></p>
                </div>
                <div id="pl-panel-audio" role="tabpanel" aria-labelledby="pl-tab-audio" class="pl__panel" tabindex="-1" hidden>
                    <div class="pl__tools">
                        <label for="pl-library" class="sr-only"><?= $e($t['au_library']) ?></label>
                        <select id="pl-library"></select>
                        <button type="button" id="pl-add-track" class="btn"><svg class="ic" aria-hidden="true" focusable="false"><use href="#i-plus"/></svg> <?= $e($t['au_add']) ?></button>
                        <label class="btn pl__upload"><svg class="ic" aria-hidden="true" focusable="false"><use href="#i-upload"/></svg> <?= $e($t['au_upload']) ?>
                            <input type="file" id="pl-upload" accept="audio/*,.mp3,.ogg,.oga,.opus,.flac,.wav,.m4a,.aac" multiple class="sr-only"></label>
                    </div>
                    <ol id="pl-tracks" class="pl__list"></ol>
                    <p id="pl-tracks-empty" class="pl__empty" hidden><?= $e($t['au_empty']) ?></p>
                    <p id="pl-audio-total" class="pl__summary"></p>
                </div>
            </div>
        <?php endif; ?>
            <div id="grid-fallback">
            <?php foreach ($sections as $n => $section) : ?>
                <?php if ($section['heading'] !== null) : ?>
                    <h3 class="day-heading" id="day-<?= $e((string) $section['date']) ?>"><?= $e($section['heading']) ?></h3>
                <?php endif; ?>
                <ul class="grid"<?= $section['heading'] !== null ? ' aria-labelledby="day-' . $e((string) $section['date']) . '"' : '' ?>>
                    <?php foreach ($section['indices'] as $i) : $photo = $photos[$i]; ?>
                        <li>
                            <a class="thumb<?= $photo['crop'] !== '' ? ' thumb--crop-' . $photo['crop'] : '' ?>" href="<?= $e($photo['url']) ?>" data-index="<?= $i ?>">
                                <?php if ($photo['crop'] !== '') : // le CSP interdit le style en ligne : un SVG vide donne sa proportion à la case ?>
                                    <svg class="thumb__sizer" viewBox="0 0 <?= (int) $photo['tw'] ?> <?= (int) $photo['th'] ?>" aria-hidden="true" focusable="false"></svg>
                                <?php endif; ?>
                                <?php if ($photo['thumb'] === '') : ?>
                                    <?php // Le serveur ne sait pas extraire d'image de cette vidéo (pas de ffmpeg) : le navigateur affiche sa première image ?>
                                    <video src="<?= $e($photo['url']) ?>#t=0.1" width="<?= (int) $photo['tw'] ?>" height="<?= (int) $photo['th'] ?>"
                                           preload="metadata" muted playsinline tabindex="-1" aria-label="<?= $e($photo['alt']) ?>"></video>
                                <?php else : ?>
                                <img src="<?= $e($photo['thumb']) ?>" width="<?= (int) $photo['tw'] ?>" height="<?= (int) $photo['th'] ?>"
                                     alt="<?= $e($photo['alt']) ?>" loading="lazy" decoding="async">
                                <?php endif; ?>
                                <?php if ($photo['stereo']) : ?><span class="badge" aria-hidden="true"><?= $e($t['badge_3d']) ?></span><?php endif; ?>
                                <?php if ($photo['kind'] === 'video') : ?><span class="badge badge--video" aria-hidden="true"><svg class="ic" focusable="false"><use href="#i-video-play"/></svg><span class="badge__time"><?= $photo['duration'] > 0 ? intdiv($photo['duration'], 60) . ':' . sprintf('%02d', $photo['duration'] % 60) : '' ?></span></span><?php endif; ?>
                            </a>
                            <?php if ($isEditor) : ?>
                                <label class="pick"><input type="checkbox" data-path="<?= $e($photo['path']) ?>">
                                    <span class="pick__box" aria-hidden="true"></span>
                                    <span class="sr-only"><?= $e($t['js.pick']) ?> : <?= $e($photo['title']) ?></span></label>
                                <button type="button" class="kebab" aria-haspopup="menu" aria-expanded="false" data-path="<?= $e($photo['path']) ?>"
                                        aria-label="<?= $e($fmt($t['js.act_actions_for'], ['{name}' => $photo['title']])) ?>"><svg class="ic" aria-hidden="true" focusable="false"><use href="#i-dots"/></svg></button>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endforeach; ?>
            </div>
            <p id="filter-empty" class="notice" role="status" hidden><?= $e($t['filter_empty']) ?></p>
        <?php endif; ?>
    </section>
</main>

<aside id="panel" class="side" aria-labelledby="panel-title" tabindex="-1">
    <h2 id="panel-title"><?= $e($t['panel_title']) ?></h2>

    <?php if (!($isEditor && $slideshow !== null)) : // en édition d'un diaporama, ce panneau sert à filtrer la liste, non à parcourir la bibliothèque ?>
    <form method="get" action="" class="side__section">
        <fieldset>
            <legend><?= $e($t['period']) ?></legend>
            <div class="side__row"><label for="f-from"><?= $e($t['from']) ?></label>
                <input type="date" id="f-from" name="from" value="<?= $e($from) ?>"></div>
            <div class="side__row"><label for="f-to"><?= $e($t['to']) ?></label>
                <input type="date" id="f-to" name="to" value="<?= $e($to) ?>"></div>
            <button type="submit" class="btn"><?= $e($t['show_period']) ?></button>
        </fieldset>
    </form>
    <?php endif; ?>

    <?php if ($photos !== []) : ?>
        <section class="side__section" id="filters-box" aria-labelledby="flt-title" hidden>
            <h3 id="flt-title"><?= $e($t['filter_title']) ?></h3>
            <fieldset>
                <legend><?= $e($t['filter_kind']) ?></legend>
                <ul class="filters">
                    <li><label><input type="checkbox" data-filter="kind" value="image" checked> <?= $e($t['filter_photos']) ?> <span class="count" data-count="image"></span></label></li>
                    <li><label><input type="checkbox" data-filter="kind" value="video" checked> <?= $e($t['filter_videos']) ?> <span class="count" data-count="video"></span></label></li>
                </ul>
            </fieldset>
            <fieldset>
                <legend><?= $e($t['filter_dim']) ?></legend>
                <ul class="filters">
                    <li><label><input type="checkbox" data-filter="dim" value="2d" checked> <?= $e($t['filter_2d']) ?> <span class="count" data-count="2d"></span></label></li>
                    <li><label><input type="checkbox" data-filter="dim" value="3d" checked> <?= $e($t['filter_3d']) ?> <span class="count" data-count="3d"></span></label></li>
                </ul>
            </fieldset>
            <p id="filter-status" class="sr-only" role="status"></p>
            <button type="button" id="filter-reset" class="btn" hidden><?= $e($t['filter_reset']) ?></button>
        </section>
    <?php endif; ?>

    <?php if ($mode === 'range' && $days !== []) : ?>
        <form method="get" action="" class="side__section" id="days-form">
            <input type="hidden" name="from" value="<?= $e($from) ?>">
            <input type="hidden" name="to" value="<?= $e($to) ?>">
            <input type="hidden" name="sel" value="1">
            <fieldset>
                <legend><?= $e($t['days_title']) ?></legend>
                <ul class="days">
                    <?php foreach ($days as $day) : ?>
                        <li><label><input type="checkbox" name="days[]" value="<?= $e($day['date']) ?>"<?= $day['included'] ? ' checked' : '' ?>>
                            <?= $e($day['label']) ?> <span class="count">(<?= (int) $day['count'] ?>)</span></label></li>
                    <?php endforeach; ?>
                </ul>
                <button type="submit" class="btn" id="days-apply"><?= $e($t['days_apply']) ?></button>
            </fieldset>
        </form>
    <?php endif; ?>

    <?php if ($isEditor || $slideshows !== []) : ?>
        <section class="side__section" id="slideshows-box" aria-labelledby="ssl-title">
            <h3 id="ssl-title"><?= $e($t['slideshows']) ?></h3>
            <ul id="ss-list" class="slideshows">
                <?php foreach ($slideshows as $show) : ?>
                    <li class="slideshows__item"><a href="?show=<?= $e(rawurlencode($show['id'])) ?>"><?= $e(strtr($t['js.open_slideshow'], ['{title}' => $show['title'], '{n}' => (string) $show['count']])) ?></a></li>
                <?php endforeach; ?>
            </ul>
            <p id="ss-message" class="side__message" role="status"></p>
        </section>
    <?php endif; ?>
</aside>
</div>

<?php if ($isEditor) : ?>
<div id="selbar" class="selbar" role="region" aria-label="<?= $e($t['bar_label']) ?>" hidden>
    <p id="sel-count" class="selbar__count" aria-live="polite"></p>
    <div class="selbar__links">
        <button type="button" id="sel-all" class="linkbtn"><?= $e($t['select_all']) ?></button>
        <button type="button" id="sel-none" class="linkbtn"><?= $e($t['select_none']) ?></button>
    </div>
    <div class="selbar__actions">
        <button type="button" id="bar-create" class="btn btn--primary"><svg class="ic" aria-hidden="true" focusable="false"><use href="#i-playlist-add"/></svg> <?= $e($t['bar_create']) ?></button>
        <button type="button" id="bar-add" class="btn" aria-haspopup="dialog"><svg class="ic" aria-hidden="true" focusable="false"><use href="#i-playlist"/></svg> <?= $e($t['bar_add']) ?></button>
        <button type="button" id="bar-delete" class="btn btn--danger"><svg class="ic" aria-hidden="true" focusable="false"><use href="#i-trash"/></svg> <?= $e($t['bar_delete']) ?></button>
        <button type="button" id="bar-clear" class="iconbtn" aria-label="<?= $e($t['bar_clear']) ?>"><svg class="ic" aria-hidden="true" focusable="false"><use href="#i-x"/></svg></button>
    </div>
</div>
<div id="toasts" class="toasts" role="region" aria-label="<?= $e($t['toasts_label']) ?>"></div>
<?php endif; ?>

<?php if ($isEditor) : ?>
<dialog id="gallery-settings" class="panel panel--settings" aria-labelledby="gs-title">
    <h2 id="gs-title"><?= $e($t['gallery_settings_title']) ?></h2>
    <section class="side__section" id="profiles-box" aria-labelledby="prof-title">
        <h3 id="prof-title"><?= $e($t['profiles_title']) ?></h3>
        <p class="side__hint"><?= $e($t['profiles_hint']) ?></p>
        <?php foreach (['thumb' => 'profiles_thumb', 'view' => 'profiles_view'] as $name => $key) : ?>
            <fieldset class="side__fieldset">
                <legend><?= $e($t[$key]) ?></legend>
                <?php foreach (['width' => 'profiles_width', 'height' => 'profiles_height', 'quality' => 'profiles_quality'] as $field => $label) :
                    [$min, $max] = \Stereo3DGallery\ImageProfiles::LIMITS[$name][$field]; ?>
                    <div class="side__row"><label for="prof-<?= $name ?>-<?= $field ?>"><?= $e($t[$label]) ?></label>
                        <input type="number" id="prof-<?= $name ?>-<?= $field ?>" data-profile="<?= $name ?>" data-field="<?= $field ?>"
                               min="<?= $min ?>" max="<?= $max ?>" step="<?= $field === 'quality' ? 1 : 16 ?>" inputmode="numeric"
                               value="<?= (int) $profiles[$name][$field] ?>"></div>
                <?php endforeach; ?>
            </fieldset>
        <?php endforeach; ?>
        <div class="side__buttons">
            <button type="button" id="prof-save" class="btn btn--primary"><?= $e($t['profiles_save']) ?></button>
            <button type="button" id="prof-purge" class="btn"><?= $e($t['profiles_purge']) ?></button>
        </div>
        <p id="prof-message" class="side__message" role="status"></p>
        <p class="side__hint"><?= $e($t['profiles_server']) ?>
            <?= $e(implode(', ', array_map(static fn (string $k, bool $v): string => $k . ' ' . ($v ? '✓' : '✗'), array_keys($capabilities), $capabilities))) ?></p>
    </section>
    <?php if (!empty($canUpdate)) : ?>
    <section class="side__section" id="update-box" aria-labelledby="upd-title">
        <h3 id="upd-title"><?= $e($t['update_title']) ?></h3>
        <p class="side__hint"><?= $e($t['update_hint']) ?></p>
        <form method="post" action="?update"><button type="submit" class="btn"><?= $e($t['update_lib']) ?></button></form>
    </section>
    <?php endif; ?>
    <div class="panel__buttons panel__buttons--end">
        <button type="button" id="gs-close" class="btn"><?= $e($t['close']) ?></button>
    </div>
</dialog>
<?php endif; ?>

<button type="button" id="to-top" class="totop" hidden aria-label="<?= $e($t['to_top']) ?>" title="<?= $e($t['to_top']) ?>"><svg class="ic" aria-hidden="true" focusable="false"><use href="#i-up"/></svg></button>

<?php if ($photos !== []) : ?>
<div id="viewer" class="viewer" role="dialog" aria-modal="true" aria-labelledby="viewer-title" aria-describedby="viewer-help" tabindex="-1" hidden>
    <div class="viewer__inner" role="region" aria-roledescription="<?= $e($t['viewer_carousel']) ?>" aria-label="<?= $e($t['viewer_label']) ?>">
        <div id="viewer-stage" class="viewer__stage" role="group" aria-roledescription="<?= $e($t['viewer_slide']) ?>">
            <svg id="viewer-svg" class="viewer__svg" xmlns="http://www.w3.org/2000/svg" role="img" aria-labelledby="viewer-alt">
                <title id="viewer-alt"></title>
            </svg>
            <div id="viewer-card" class="viewer__card" hidden></div>
            <p id="viewer-error" class="viewer__error" hidden></p>
            <button type="button" id="viewer-bigplay" class="viewer__bigplay" tabindex="-1" aria-hidden="true" hidden><svg class="ic" aria-hidden="true" focusable="false"><use href="#i-video-play"/></svg></button>
            <div id="viewer-loading" class="viewer__loading" role="status" hidden><span class="viewer__spinner" aria-hidden="true"></span><span class="sr-only"><?= $e($t['loading']) ?></span></div>
        </div>

        <div id="viewer-top" class="viewer__bar viewer__bar--top">
            <button type="button" id="viewer-close" class="btn"><?= $e($t['close']) ?></button>
            <h2 id="viewer-title" class="viewer__title"></h2>
            <?php // Bouton double : « Télécharger » + une flèche qui est en réalité le <select> des formats (transparent, par-dessus) ?>
            <span id="viewer-download-split" class="btn-split btn-split--single" role="group" aria-label="<?= $e($t['download']) ?>">
                <a id="viewer-download" class="btn btn-split__main" href="#" download><?= $e($t['download']) ?></a>
                <span id="viewer-download-more" class="btn-split__more" hidden>
                    <select id="viewer-download-format" class="btn-split__select" aria-label="<?= $e($t['js.download_format']) ?>" title="<?= $e($t['js.download_format']) ?>" hidden></select>
                    <span class="btn-split__arrow" aria-hidden="true">▾</span>
                </span>
            </span>
            <?php if ($isEditor) : ?>
                <button type="button" id="viewer-caption" class="btn" aria-haspopup="dialog"><svg class="ic" aria-hidden="true" focusable="false"><use href="#i-pencil"/></svg> <?= $e($t['js.act_caption_short']) ?></button>
                <button type="button" id="viewer-add" class="btn" aria-haspopup="dialog"><svg class="ic" aria-hidden="true" focusable="false"><use href="#i-playlist-add"/></svg> <?= $e($t['js.act_add']) ?></button>
                <?php if ($slideshow !== null) : ?>
                    <button type="button" id="viewer-remove" class="btn" aria-keyshortcuts="Control+Delete" title="<?= $e($t['js.act_remove_show']) ?> (Ctrl + Suppr)"><svg class="ic" aria-hidden="true" focusable="false"><use href="#i-x"/></svg> <?= $e($t['js.act_remove_show']) ?></button>
                <?php endif; ?>
            <?php endif; ?>
            <?php if ($share && $slideshow !== null) : ?>
                <button type="button" id="viewer-share" class="btn"><?= $e($t['share']) ?></button>
            <?php endif; ?>
            <button type="button" id="viewer-settings" class="btn" aria-haspopup="dialog"><?= $e($t['settings']) ?></button>
            <button type="button" id="viewer-fullscreen" class="btn" data-exit="<?= $e($t['exit_fullscreen']) ?>"><?= $e($t['fullscreen']) ?></button>
        </div>

        <div id="viewer-bottom" class="viewer__bar viewer__bar--bottom">
            <button type="button" id="viewer-prev" class="btn btn--icon" aria-label="<?= $e($t['prev']) ?>"><span aria-hidden="true">‹</span></button>
            <button type="button" id="viewer-play" class="btn btn--icon" aria-label="<?= $e($t['play']) ?>" data-pause="<?= $e($t['pause']) ?>"><span aria-hidden="true" id="viewer-play-icon">▶</span></button>
            <button type="button" id="viewer-next" class="btn btn--icon" aria-label="<?= $e($t['next']) ?>"><span aria-hidden="true">›</span></button>
            <button type="button" id="viewer-vplay" class="btn btn--icon" hidden aria-label="<?= $e($t['js.video_play']) ?>" data-play="<?= $e($t['js.video_play']) ?>" data-pause="<?= $e($t['js.video_pause']) ?>"><span aria-hidden="true" id="viewer-vplay-icon"><svg class="ic" focusable="false"><use href="#i-video-play"/></svg></span></button>
            <input type="range" id="viewer-seek" class="viewer__seek" min="0" max="1000" value="0" hidden aria-label="<?= $e($t['js.video_seek']) ?>">
            <span id="viewer-time" class="viewer__time" hidden></span>
            <span class="viewer__speed">
                <button type="button" id="viewer-slower" class="btn btn--icon" aria-label="<?= $e($t['speed_down']) ?>"><span aria-hidden="true">−</span></button>
                <span id="viewer-interval" class="viewer__interval"></span>
                <button type="button" id="viewer-faster" class="btn btn--icon" aria-label="<?= $e($t['speed_up']) ?>"><span aria-hidden="true">+</span></button>
            </span>
            <button type="button" id="viewer-music" class="btn btn--icon" hidden aria-haspopup="true" aria-expanded="false" aria-controls="viewer-music-panel" aria-label="<?= $e($t['music_btn']) ?>" title="<?= $e($t['music_btn']) ?>"><svg class="ic" aria-hidden="true" focusable="false"><use id="viewer-music-icon" href="#i-volume"/></svg></button>
        </div>

        <div id="viewer-music-panel" class="viewer__music" role="group" aria-label="<?= $e($t['music_panel']) ?>" hidden>
            <div class="viewer__music-head"><span id="music-title" class="viewer__music-title"></span><span id="music-pos" class="viewer__music-pos"></span></div>
            <p id="music-state" class="viewer__music-state"></p>
            <div class="viewer__music-row">
                <button type="button" id="music-prev" class="btn btn--icon" aria-label="<?= $e($t['js.music_prev']) ?>" title="<?= $e($t['js.music_prev']) ?>"><svg class="ic" aria-hidden="true" focusable="false"><use href="#i-skip-prev"/></svg></button>
                <button type="button" id="music-pause" class="btn btn--icon" aria-pressed="false" aria-label="<?= $e($t['js.music_pause']) ?>" title="<?= $e($t['js.music_pause']) ?>"><svg class="ic" aria-hidden="true" focusable="false"><use id="music-pause-icon" href="#i-pause"/></svg></button>
                <button type="button" id="music-stop" class="btn btn--icon" aria-label="<?= $e($t['js.music_stop']) ?>" title="<?= $e($t['js.music_stop']) ?>"><svg class="ic" aria-hidden="true" focusable="false"><use href="#i-stop"/></svg></button>
                <button type="button" id="music-next" class="btn btn--icon" aria-label="<?= $e($t['js.music_next']) ?>" title="<?= $e($t['js.music_next']) ?>"><svg class="ic" aria-hidden="true" focusable="false"><use href="#i-skip-next"/></svg></button>
            </div>
            <div class="viewer__music-row viewer__music-vol">
                <button type="button" id="music-mute" class="btn btn--icon" aria-pressed="false" aria-label="<?= $e($t['js.music_mute']) ?>" title="<?= $e($t['js.music_mute']) ?>"><svg class="ic" aria-hidden="true" focusable="false"><use id="music-mute-icon" href="#i-volume"/></svg></button>
                <input type="range" id="music-volume" class="viewer__music-range" min="0" max="100" value="80" aria-label="<?= $e($t['js.music_volume']) ?>">
            </div>
            <p class="viewer__music-hint"><?= $e($t['music_hint']) ?></p>
        </div>

        <p id="viewer-help" class="sr-only"><?= $e($t['help']) ?></p>
        <div id="viewer-live" class="sr-only" aria-live="polite" aria-atomic="true"></div>
        <div id="viewer-status" class="sr-only" role="status"></div>
    </div>

    <dialog id="settings" class="panel panel--side" aria-labelledby="settings-title">
        <h2 id="settings-title"><?= $e($t['settings_title']) ?></h2>
        <div class="panel__row">
            <label for="settings-mode"><?= $e($t['mode']) ?></label>
            <select id="settings-mode">
                <?php foreach ($groups as $group => $ids) : ?>
                    <optgroup label="<?= $e($t['group_' . $group]) ?>">
                        <?php foreach ($ids as $id) : ?>
                            <option value="<?= $e($id) ?>"><?= $e($t['mode_' . $id]) ?></option>
                        <?php endforeach; ?>
                    </optgroup>
                <?php endforeach; ?>
            </select>
        </div>
        <label class="panel__check"><input type="checkbox" id="settings-swap"> <?= $e($t['swap']) ?></label>
        <label class="panel__check"><input type="checkbox" id="settings-loop"> <?= $e($t['loop']) ?></label>

        <div id="settings-renderer-box" class="panel__box" hidden>
            <div class="panel__row">
                <label for="settings-renderer"><?= $e($t['renderer']) ?></label>
                <select id="settings-renderer">
                    <option value="svg"><?= $e($t['renderer_svg']) ?></option>
                    <option value="canvas"><?= $e($t['renderer_canvas']) ?></option>
                </select>
            </div>
            <p class="panel__hint"><?= $e($t['renderer_hint']) ?></p>
        </div>

        <fieldset id="settings-converge-box" class="panel__box" hidden>
            <legend><?= $e($t['converge']) ?></legend>
            <div class="calib__row">
                <label for="settings-converge"><?= $e($t['converge_label']) ?></label>
                <input type="range" id="settings-converge" min="-24" max="24" step="1" value="0">
                <span id="settings-converge-value" class="calib__value" aria-hidden="true"></span>
            </div>
            <p class="calib__hint"><?= $e($t['converge_hint']) ?></p>
            <button type="button" id="settings-converge-reset" class="btn"><?= $e($t['converge_reset']) ?></button>
        </fieldset>

        <fieldset id="settings-profile-box" class="panel__box" hidden>
            <legend><?= $e($t['profile']) ?></legend>
            <div class="panel__row">
                <label for="settings-profile" class="sr-only"><?= $e($t['profile']) ?></label>
                <select id="settings-profile" data-presets="<?= $e($t['profile_presets']) ?>" data-custom="<?= $e($t['profile_custom']) ?>"></select>
            </div>
            <div class="panel__buttons">
                <button type="button" id="settings-calibrate" class="btn" aria-haspopup="dialog"><?= $e($t['calibrate']) ?></button>
                <button type="button" id="settings-delete" class="btn" disabled><?= $e($t['delete_profile']) ?></button>
                <button type="button" id="settings-export" class="btn"><?= $e($t['export_profiles']) ?></button>
                <button type="button" id="settings-import" class="btn"><?= $e($t['import_profiles']) ?></button>
                <input type="file" id="settings-import-file" accept="application/json,.json" hidden>
            </div>
            <p class="panel__hint"><?= $e($t['profile_hint']) ?></p>
        </fieldset>

        <div id="settings-status" class="sr-only" role="status"></div>
        <p class="panel__status" id="settings-message" aria-hidden="true"></p>
        <div class="panel__buttons panel__buttons--end">
            <button type="button" id="settings-close" class="btn"><?= $e($t['close']) ?></button>
        </div>
    </dialog>

    <dialog id="calib" class="panel panel--wide" aria-labelledby="calib-title">
        <h2 id="calib-title"><?= $e($t['calib_title']) ?></h2>
        <p><?= $e($t['calib_intro']) ?></p>
        <div class="calib__layout">
            <svg id="calib-svg" class="calib__svg" viewBox="0 0 600 400" xmlns="http://www.w3.org/2000/svg" role="img" aria-label="<?= $e($t['calib_pattern']) ?>"></svg>
            <div class="calib__controls">
                <fieldset class="panel__box">
                    <legend><?= $e($t['calib_test']) ?></legend>
                    <?php foreach (['ghostR', 'ghostL', 'gray'] as $i => $test) : ?>
                        <label class="panel__check"><input type="radio" name="calib-test" value="<?= $test ?>"<?= $i === 0 ? ' checked' : '' ?>> <?= $e($t['calib_test_' . $test]) ?></label>
                    <?php endforeach; ?>
                </fieldset>
                <p id="calib-instruction" class="calib__instruction"></p>
                <p class="calib__hint"><?= $e($t['calib_lens_hint']) ?></p>
                <?php foreach ([['lensL', 'calib_lensL', 'left'], ['lensR', 'calib_lensR', 'right']] as [$id, $key, $eye]) : ?>
                    <div class="calib__row calib__row--color" data-tests="ghostR ghostL gray">
                        <label for="calib-<?= $id ?>"><?= $e($t[$key]) ?></label>
                        <input type="color" id="calib-<?= $id ?>" value="#808080">
                    </div>
                <?php endforeach; ?>
                <?php
                $sliders = [
                    ['pedestal', 'calib_pedestal', 0, 0.5, '', 'ghostR ghostL'],
                    ['gainL', 'calib_gainL', 0.4, 1.6, 'left', 'ghostR gray'],
                    ['gainR', 'calib_gainR', 0.4, 1.6, 'right', 'ghostL gray'],
                    ['sat', 'calib_sat', 0, 1, '', 'gray'],
                ];
                foreach ($sliders as [$id, $key, $min, $max, $eye, $tests]) : ?>
                    <div class="calib__row" data-tests="<?= $tests ?>">
                        <label for="calib-<?= $id ?>"><?= $e($t[$key]) ?><?php if ($eye !== '') : ?> <span class="calib__color" data-eye="<?= $eye ?>"></span><?php endif; ?></label>
                        <input type="range" id="calib-<?= $id ?>" min="<?= $min ?>" max="<?= $max ?>" step="0.01">
                        <span class="calib__value" aria-hidden="true"></span>
                    </div>
                <?php endforeach; ?>
                <div class="calib__row calib__row--check" data-tests="ghostR ghostL gray">
                    <label class="panel__check"><input type="checkbox" id="calib-subtract"> <?= $e($t['calib_cancel_light']) ?></label>
                    <p class="calib__hint"><?= $e($t['calib_cancel_hint']) ?></p>
                </div>
                <p id="calib-message" class="panel__status" role="status"></p>
            </div>
        </div>
        <div class="panel__buttons panel__buttons--end calib__footer">
            <div class="calib__name">
                <label for="calib-name"><?= $e($t['calib_name']) ?></label>
                <input type="text" id="calib-name" maxlength="40" autocomplete="off">
            </div>
            <button type="button" id="calib-reset" class="btn"><?= $e($t['calib_reset']) ?></button>
            <button type="button" id="calib-cancel" class="btn"><?= $e($t['calib_cancel']) ?></button>
            <button type="button" id="calib-save" class="btn btn--primary"><?= $e($t['calib_save']) ?></button>
        </div>
    </dialog>
</div>
<?php endif; ?>
<script type="application/json" id="gallery-data"><?= $json ?></script>
</body>
</html>
