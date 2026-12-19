<?php
/**
 * Gabarit de la page. Variables : $t (textes), $title, $pageTitle, $rel, $mode (dir|range|show), $crumbs, $folders,
 * $photos, $sections, $notice, $from, $to, $days, $slideshow, $reopen, $slideshows, $isEditor, $share,
 * $editorAuth, $canWrite, $canUpdate, $music, $helpDir, $helpId, $helpRoot, $modes, $data, $assetVersion ; helpers : $e (échapper), $q (chemin dans une URL), $fmt (remplacer {n}).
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
<script src="?asset=stereo-layout.js&amp;v=<?= $assetVersion('stereo-layout.js') ?>" defer></script>
<script src="?asset=viewer.js&amp;v=<?= $assetVersion('viewer.js') ?>" defer></script>
<script src="?asset=selection.js&amp;v=<?= $assetVersion('selection.js') ?>" defer></script>
<script src="?asset=lang.js&amp;v=<?= $assetVersion('lang.js') ?>" defer></script>
</head>
<body>
<a class="skip-link" href="#main"><?= $e($t['skip']) ?></a>
<a class="skip-link" href="#panel"><?= $e($t['panel_title']) ?></a>

<header class="site-header">
    <?php include __DIR__ . '/lang.php'; ?>
    <h1><?= $e($title) ?></h1>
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
    <?php if (!empty($canUpdate)) : ?>
        <form method="post" action="?update" class="site-header__auth">
            <button type="submit" class="btn"><?= $e($t['update_lib']) ?></button>
        </form>
    <?php endif; ?>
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

    <section aria-labelledby="h-photos">
        <h2 id="h-photos"><?= $e($slideshow['title'] ?? $t['photos']) ?> <span class="count">(<?= $e($fmt($t['photos_count'], ['{n}' => (string) count($photos)])) ?>)</span></h2>
        <?php if ($notice !== null) : ?>
            <p class="notice" role="status"><?= $e($notice) ?></p>
        <?php endif; ?>
        <?php if ($photos === []) : ?>
            <?php if ($mode === 'dir') : ?><p><?= $e($t['no_photos']) ?></p><?php endif; ?>
        <?php else : ?>
            <noscript><p><?= $e($t['no_js']) ?></p></noscript>
            <?php if ($slideshow !== null) : ?>
                <p><button type="button" id="slideshow-play" class="btn btn--primary" hidden><?= $e($t['slideshow_play']) ?></button></p>
            <?php endif; ?>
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
                                <?php if ($photo['kind'] === 'video') : ?><span class="badge badge--video" aria-hidden="true">▶<?= $photo['duration'] > 0 ? ' ' . intdiv($photo['duration'], 60) . ':' . sprintf('%02d', $photo['duration'] % 60) : '' ?></span><?php endif; ?>
                            </a>
                            <?php if ($isEditor) : ?>
                                <label class="pick"><input type="checkbox" data-path="<?= $e($photo['path']) ?>">
                                    <span class="pick__box" aria-hidden="true"></span>
                                    <span class="sr-only"><?= $e($t['js.pick']) ?> : <?= $e($photo['title']) ?></span></label>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endforeach; ?>
        <?php endif; ?>
    </section>
</main>

<aside id="panel" class="side" aria-labelledby="panel-title" tabindex="-1">
    <h2 id="panel-title"><?= $e($t['panel_title']) ?></h2>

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

    <?php if ($slideshow !== null && $reopen !== null) : ?>
        <p class="side__section"><a href="<?= $e($reopen) ?>"><?= $e($t['slideshow_reopen']) ?></a></p>
    <?php endif; ?>

    <?php if ($isEditor) : ?>
        <section class="side__section" id="selection-box" aria-labelledby="sel-title">
            <h3 id="sel-title"><?= $e($t['save_title']) ?></h3>
            <p id="sel-count" class="side__count"></p>
            <div class="side__buttons">
                <button type="button" id="sel-all" class="btn"><?= $e($t['select_all']) ?></button>
                <button type="button" id="sel-none" class="btn"><?= $e($t['select_none']) ?></button>
            </div>
            <div class="side__row"><label for="ss-title"><?= $e($t['slideshow_title']) ?></label>
                <input type="text" id="ss-title" maxlength="120" autocomplete="off" value="<?= $e($slideshow['title'] ?? '') ?>"></div>
            <div class="side__row"><label for="ss-speed"><?= $e($t['speed']) ?></label>
                <select id="ss-speed" data-label="<?= $e($t['speed_option']) ?>"></select></div>
            <div class="side__buttons">
                <button type="button" id="ss-save" class="btn btn--primary"<?= $canWrite ? '' : ' disabled' ?>><?= $e($t['save_new']) ?></button>
                <?php if ($slideshow !== null) : ?>
                    <button type="button" id="ss-update" class="btn" data-label="<?= $e($t['save_update']) ?>"<?= $canWrite ? '' : ' disabled' ?>><?= $e($fmt($t['save_update'], ['{title}' => $slideshow['title']])) ?></button>
                <?php endif; ?>
            </div>
            <p id="ss-message" class="side__message" role="status"></p>
            <p><button type="button" id="music-help-btn" class="btn" aria-haspopup="dialog"><?= $e($t['help_music_btn']) ?></button></p>
        </section>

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

        <section class="side__section" aria-labelledby="ssl-title">
            <h3 id="ssl-title"><?= $e($t['slideshows']) ?></h3>
            <ul id="ss-list" class="slideshows"></ul>
        </section>
    <?php endif; ?>
</aside>
</div>

<?php if ($isEditor) : ?>
<dialog id="music-help" class="panel panel--wide" aria-labelledby="music-help-title">
    <h2 id="music-help-title"><?= $e($t['help_music_title']) ?></h2>
    <p><?= $e($t['help_music_intro']) ?></p>
    <p><?= $e($t['help_music_dir']) ?> <code><?= $e($helpDir) ?></code></p>
    <?php if ($helpId !== '') : ?>
        <p><?= $e($t['help_music_this']) ?> <code><?= $e($helpDir . '/' . $helpId . '.m3u') ?></code></p>
    <?php endif; ?>
    <p><?= $e($t['help_music_edit']) ?></p>
    <h3><?= $e($t['help_music_paths_title']) ?></h3>
    <ul>
        <li><?= $e($t['help_music_rel']) ?></li>
        <li><?= $e($t['help_music_site']) ?></li>
        <li><?= $e($t['help_music_origins']) ?></li>
        <li><?= $e($t['help_music_local']) ?></li>
    </ul>
    <p><?= $e($t['help_music_example']) ?></p>
    <pre class="code">#EXTM3U
../musique/premier.mp3
/musique/second.ogg
~/Musique/troisieme.flac</pre>
    <p><?= $e($t['help_music_formats']) ?></p>
    <h3><?= $e($t['help_music_default_title']) ?></h3>
    <p><?= $e($t['help_music_default']) ?></p>
    <pre class="code"><?= $e($helpRoot) ?>/AAAA/MM/JJ/.playlist.m3u
<?= $e($helpRoot) ?>/AAAA/MM/.playlist.m3u
<?= $e($helpRoot) ?>/AAAA/.playlist.m3u
<?= $e($helpRoot) ?>/.playlist.m3u</pre>
    <div class="panel__buttons panel__buttons--end">
        <button type="button" id="music-help-close" class="btn"><?= $e($t['close']) ?></button>
    </div>
</dialog>
<?php endif; ?>

<?php if ($photos !== []) : ?>
<div id="viewer" class="viewer" role="dialog" aria-modal="true" aria-labelledby="viewer-title" aria-describedby="viewer-help" tabindex="-1" hidden>
    <div class="viewer__inner" role="region" aria-roledescription="<?= $e($t['viewer_carousel']) ?>" aria-label="<?= $e($t['viewer_label']) ?>">
        <div id="viewer-stage" class="viewer__stage" role="group" aria-roledescription="<?= $e($t['viewer_slide']) ?>">
            <svg id="viewer-svg" class="viewer__svg" xmlns="http://www.w3.org/2000/svg" role="img" aria-labelledby="viewer-alt">
                <title id="viewer-alt"></title>
            </svg>
            <p id="viewer-error" class="viewer__error" hidden></p>
            <button type="button" id="viewer-bigplay" class="viewer__bigplay" tabindex="-1" aria-hidden="true" hidden><span aria-hidden="true">▶</span></button>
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
            <?php if ($share && $slideshow !== null) : ?>
                <button type="button" id="viewer-share" class="btn"><?= $e($t['share']) ?></button>
            <?php endif; ?>
            <?php if ($music !== []) : ?>
                <button type="button" id="viewer-music" class="btn" aria-pressed="true"><?= $e($t['js.music_label_on']) ?></button>
            <?php endif; ?>
            <button type="button" id="viewer-settings" class="btn" aria-haspopup="dialog"><?= $e($t['settings']) ?></button>
            <button type="button" id="viewer-fullscreen" class="btn" data-exit="<?= $e($t['exit_fullscreen']) ?>"><?= $e($t['fullscreen']) ?></button>
        </div>

        <div id="viewer-bottom" class="viewer__bar viewer__bar--bottom">
            <button type="button" id="viewer-prev" class="btn btn--icon" aria-label="<?= $e($t['prev']) ?>"><span aria-hidden="true">‹</span></button>
            <button type="button" id="viewer-play" class="btn btn--icon" aria-label="<?= $e($t['play']) ?>" data-pause="<?= $e($t['pause']) ?>"><span aria-hidden="true" id="viewer-play-icon">▶</span></button>
            <button type="button" id="viewer-next" class="btn btn--icon" aria-label="<?= $e($t['next']) ?>"><span aria-hidden="true">›</span></button>
            <button type="button" id="viewer-vplay" class="btn btn--icon" hidden aria-label="<?= $e($t['js.video_play']) ?>" data-play="<?= $e($t['js.video_play']) ?>" data-pause="<?= $e($t['js.video_pause']) ?>"><span aria-hidden="true" id="viewer-vplay-icon">▶</span></button>
            <input type="range" id="viewer-seek" class="viewer__seek" min="0" max="1000" value="0" hidden aria-label="<?= $e($t['js.video_seek']) ?>">
            <span id="viewer-time" class="viewer__time" hidden></span>
            <span class="viewer__speed">
                <button type="button" id="viewer-slower" class="btn btn--icon" aria-label="<?= $e($t['speed_down']) ?>"><span aria-hidden="true">−</span></button>
                <span id="viewer-interval" class="viewer__interval"></span>
                <button type="button" id="viewer-faster" class="btn btn--icon" aria-label="<?= $e($t['speed_up']) ?>"><span aria-hidden="true">+</span></button>
            </span>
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
