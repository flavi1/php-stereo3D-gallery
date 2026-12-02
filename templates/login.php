<?php
/**
 * Page de connexion de l'éditeur. Variables : $t, $title, $failed, $assetVersion, $e.
 *
 * @var array<string, string> $t
 */
?>
<!doctype html>
<html lang="<?= $e($t['lang']) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="light dark">
<meta name="robots" content="noindex">
<title><?= $e($t['login_title']) ?> – <?= $e($title) ?></title>
<link rel="icon" href="?asset=favicon.svg&amp;v=<?= $assetVersion('favicon.svg') ?>" type="image/svg+xml">
<link rel="stylesheet" href="?asset=viewer.css&amp;v=<?= $assetVersion('viewer.css') ?>">
<script src="?asset=lang.js&amp;v=<?= $assetVersion('lang.js') ?>" defer></script>
</head>
<body>
<header><?php include __DIR__ . '/lang.php'; ?></header>
<main class="login" id="main">
    <h1><?= $e($t['login_title']) ?></h1>
    <?php if ($failed) : ?><p class="notice" role="alert"><?= $e($t['login_failed']) ?></p><?php endif; ?>
    <form method="post" action="?login">
        <div class="side__row"><label for="login-password"><?= $e($t['login_password']) ?></label>
            <input type="password" id="login-password" name="password" autocomplete="current-password" required autofocus></div>
        <button type="submit" class="btn btn--primary"><?= $e($t['login_submit']) ?></button>
    </form>
    <p><a href="?"><?= $e($t['back_gallery']) ?></a></p>
</main>
</body>
</html>
