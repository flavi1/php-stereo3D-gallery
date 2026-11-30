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
<dialog id="viewer" class="viewer" aria-labelledby="viewer-title" aria-describedby="viewer-help" tabindex="-1">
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
            <div class="viewer__field">
                <label for="viewer-mode"><?= $e($t['mode']) ?></label>
                <select id="viewer-mode">
                    <?php foreach ($groups as $group => $ids) : ?>
                        <optgroup label="<?= $e($t['group_' . $group]) ?>">
                            <?php foreach ($ids as $id) : ?>
                                <option value="<?= $e($id) ?>"><?= $e($t['mode_' . $id]) ?></option>
                            <?php endforeach; ?>
                        </optgroup>
                    <?php endforeach; ?>
                </select>
            </div>
            <label class="viewer__check"><input type="checkbox" id="viewer-swap"> <?= $e($t['swap']) ?></label>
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
</dialog>
<script type="application/json" id="gallery-data"><?= $json ?></script>
<?php endif; ?>
</body>
</html>
