<?php
/**
 * Gabarit de la page. Variables : $t (textes), $title, $pageTitle, $rel, $crumbs, $folders, $photos,
 * $modes, $data, $assetVersion ; helpers : $e (échapper), $q (chemin dans une URL), $fmt (remplacer {n}).
 *
 * @var array<string, string> $t
 */
$json = json_encode(
    $data,
    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
);
$groups = [];
foreach ($modes as $mode) {
    $groups[$mode['group']][] = $mode['id'];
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
</head>
<body>
<a class="skip-link" href="#main"><?= $e($t['skip']) ?></a>

<header class="site-header">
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
</header>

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
        <h2 id="h-photos"><?= $e($t['photos']) ?> <span class="count">(<?= $e($fmt($t['photos_count'], ['{n}' => (string) count($photos)])) ?>)</span></h2>
        <?php if ($photos === []) : ?>
            <p><?= $e($t['no_photos']) ?></p>
        <?php else : ?>
            <noscript><p><?= $e($t['no_js']) ?></p></noscript>
            <ul class="grid">
                <?php foreach ($photos as $i => $photo) : ?>
                    <li>
                        <a class="thumb" href="<?= $e($photo['url']) ?>" data-index="<?= $i ?>">
                            <img src="<?= $e($photo['thumb']) ?>" width="<?= (int) $photo['tw'] ?>" height="<?= (int) $photo['th'] ?>"
                                 alt="<?= $e($photo['alt']) ?>" loading="lazy" decoding="async">
                            <?php if ($photo['stereo']) : ?><span class="badge" aria-hidden="true"><?= $e($t['badge_3d']) ?></span><?php endif; ?>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
</main>

<?php if ($photos !== []) : ?>
<div id="viewer" class="viewer" role="dialog" aria-modal="true" aria-labelledby="viewer-title" aria-describedby="viewer-help" tabindex="-1" hidden>
    <div class="viewer__inner" role="region" aria-roledescription="<?= $e($t['viewer_carousel']) ?>" aria-label="<?= $e($t['viewer_label']) ?>">
        <div id="viewer-stage" class="viewer__stage" role="group" aria-roledescription="<?= $e($t['viewer_slide']) ?>">
            <svg id="viewer-svg" class="viewer__svg" xmlns="http://www.w3.org/2000/svg" role="img" aria-labelledby="viewer-alt">
                <title id="viewer-alt"></title>
            </svg>
            <p id="viewer-error" class="viewer__error" hidden></p>
        </div>

        <div id="viewer-top" class="viewer__bar viewer__bar--top">
            <button type="button" id="viewer-close" class="btn"><?= $e($t['close']) ?></button>
            <h2 id="viewer-title" class="viewer__title"></h2>
            <button type="button" id="viewer-settings" class="btn" aria-haspopup="dialog"><?= $e($t['settings']) ?></button>
            <button type="button" id="viewer-fullscreen" class="btn" data-exit="<?= $e($t['exit_fullscreen']) ?>"><?= $e($t['fullscreen']) ?></button>
        </div>

        <div id="viewer-bottom" class="viewer__bar viewer__bar--bottom">
            <button type="button" id="viewer-prev" class="btn btn--icon" aria-label="<?= $e($t['prev']) ?>"><span aria-hidden="true">‹</span></button>
            <button type="button" id="viewer-play" class="btn btn--icon" aria-label="<?= $e($t['play']) ?>" data-pause="<?= $e($t['pause']) ?>"><span aria-hidden="true" id="viewer-play-icon">▶</span></button>
            <button type="button" id="viewer-next" class="btn btn--icon" aria-label="<?= $e($t['next']) ?>"><span aria-hidden="true">›</span></button>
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
                <?php
                $sliders = [
                    ['ghostR', 'calib_ghostR', 0, 0.6, 'right', 'ghostR'],
                    ['gainL', 'calib_gainL', 0.4, 1.6, 'left', 'ghostR gray'],
                    ['ghostL', 'calib_ghostL', 0, 0.6, 'left', 'ghostL'],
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
<script type="application/json" id="gallery-data"><?= $json ?></script>
<?php endif; ?>
</body>
</html>
