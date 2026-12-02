<?php

declare(strict_types=1);

/*
 * Tests PHP sans dépendance :  php tests/run.php
 * (un mini lanceur suffit : pas besoin de Composer pour tester la bibliothèque)
 */

use Stereo3DGallery\App;
use Stereo3DGallery\Exif;
use Stereo3DGallery\Gallery;
use Stereo3DGallery\Photo;
use Stereo3DGallery\StereoLayout;
use Stereo3DGallery\Thumbnailer;

require __DIR__ . '/../src/autoload.php';

$failures = [];
$count = 0;

function check(bool $ok, string $label): void
{
    global $failures, $count;
    $count++;
    if (!$ok) {
        $failures[] = $label;
        echo "  FAIL $label\n";
    }
}

function same(mixed $expected, mixed $actual, string $label): void
{
    check($expected === $actual, $label . ($expected === $actual ? '' : ' — attendu ' . var_export($expected, true) . ', obtenu ' . var_export($actual, true)));
}

function section(string $title): void
{
    echo "$title\n";
}

function tempDir(): string
{
    $dir = sys_get_temp_dir() . '/s3d-test-' . bin2hex(random_bytes(5));
    mkdir($dir, 0775, true);
    return $dir;
}

function makeImage(string $path, int $w, int $h, string $format = 'jpg'): void
{
    @mkdir(dirname($path), 0775, true);
    $im = imagecreatetruecolor($w, $h);
    imagefilledrectangle($im, 0, 0, intdiv($w, 2), $h, (int) imagecolorallocate($im, 200, 30, 30));
    imagefilledrectangle($im, intdiv($w, 2) + 1, 0, $w, $h, (int) imagecolorallocate($im, 30, 30, 200));
    $format === 'png' ? imagepng($im, $path) : imagejpeg($im, $path);
    imagedestroy($im);
}

/** JPEG GD auquel on ajoute un en-tête EXIF contenant seulement l'étiquette d'orientation. */
function withOrientation(string $jpeg, int $orientation, bool $bigEndian = false): string
{
    $tiff = $bigEndian
        ? "MM\x00\x2A\x00\x00\x00\x08" . pack('n', 1) . pack('nnN', 0x0112, 3, 1) . pack('n', $orientation) . "\x00\x00" . pack('N', 0)
        : "II\x2A\x00\x08\x00\x00\x00" . pack('v', 1) . pack('vvV', 0x0112, 3, 1) . pack('v', $orientation) . "\x00\x00" . pack('V', 0);
    $payload = "Exif\0\0" . $tiff;
    return substr($jpeg, 0, 2) . "\xFF\xE1" . pack('n', strlen($payload) + 2) . $payload . substr($jpeg, 2);
}

function removeTree(string $dir): void
{
    foreach (scandir($dir) ?: [] as $e) {
        if ($e === '.' || $e === '..') {
            continue;
        }
        $p = "$dir/$e";
        is_dir($p) && !is_link($p) ? removeTree($p) : unlink($p);
    }
    rmdir($dir);
}

// ---------------------------------------------------------------------------
section('StereoLayout : détection par le nom de fichier (convention Kodi)');
foreach ([
    '11_41_52.3D.HSBS.jpg' => StereoLayout::HalfSbs,
    'x.3d.sbs.png' => StereoLayout::HalfSbs,
    'x 3D FSBS.jpg' => StereoLayout::FullSbs,
    'x-3D-htab-720p.jpg' => StereoLayout::HalfTab,
    'x_3D_FTAB.jpg' => StereoLayout::FullTab,
    'x.3D.OU.jpg' => StereoLayout::HalfTab,
    '11_41_52_1.3D.HSBS.jpg' => StereoLayout::HalfSbs,
    'FILE0650.JPG' => StereoLayout::Mono,
    'only.sbs.jpg' => StereoLayout::Mono,
    '3d_only.jpg' => StereoLayout::Mono,
    'holiday3dsbs.jpg' => StereoLayout::Mono,
] as $name => $expected) {
    same($expected, StereoLayout::fromFilename($name), "fromFilename($name)");
}
[$rect, $aspect] = StereoLayout::HalfSbs->leftEye(4608, 2592);
same([0, 0, 2304, 2592], $rect, 'HSBS : vue gauche = moitié gauche');
check(abs($aspect - 4608 / 2592) < 1e-9, 'HSBS : le rapport réel d’une vue est celui de l’image entière');
[, $aspect] = StereoLayout::FullSbs->leftEye(3840, 1080);
check(abs($aspect - 16 / 9) < 1e-9, 'FSBS : rapport 16/9 par vue');
[$rect] = StereoLayout::HalfTab->leftEye(1920, 1080);
same([0, 0, 1920, 540], $rect, 'HTAB : vue gauche = moitié haute');
check(!StereoLayout::Mono->isStereo() && StereoLayout::HalfTab->isStereo(), 'isStereo');

// ---------------------------------------------------------------------------
section('Photo : libellés');
$p = new Photo('11_41_52.3D.HSBS.jpg', '2026/11/30/11_41_52.3D.HSBS.jpg', '/x', StereoLayout::HalfSbs, 0, 10, 10);
same('30 novembre 2026 à 11:41:52', $p->takenAt(), 'date lue dans le chemin AAAA/MM/JJ/HH_MM_SS');
check(str_contains($p->alt(), '3D côte à côte') && str_contains($p->alt(), '30 novembre 2026'), 'texte alternatif : type + date');
$p = new Photo('vacances.jpg', 'vacances.jpg', '/x', StereoLayout::Mono, 0, 10, 10);
same(null, $p->takenAt(), 'pas de date dans un nom libre');
same('Photo 2D : vacances.jpg', $p->alt(), 'texte alternatif de repli');
$p = new Photo('x.jpg', '2026/13/40/01_02_03.jpg', '/x', StereoLayout::Mono, 0, 10, 10);
same(null, $p->takenAt(), 'date invalide ignorée');

// ---------------------------------------------------------------------------
section('Gallery : chemins sûrs et listing');
same('', Gallery::cleanRelative(''), 'racine');
same('a/b', Gallery::cleanRelative('/a//b/./'), 'normalisation');
foreach (['../x', 'a/../../x', 'a/..', '.hidden', 'a/.hidden/b', "a\0b", 'a\\b'] as $bad) {
    same(null, Gallery::cleanRelative($bad), 'refusé : ' . json_encode($bad));
}

$root = tempDir();
makeImage("$root/2026/11/30/11_41_52.3D.HSBS.jpg", 400, 200);
makeImage("$root/2026/11/30/11_41_53.jpg", 400, 200);
makeImage("$root/2026/11/30/11_41_9.png", 40, 20, 'png');
makeImage("$root/.secret/hidden.jpg", 40, 20);
makeImage("$root/.hidden.jpg", 40, 20);
file_put_contents("$root/notes.txt", 'x');
file_put_contents("$root/fake.jpg", 'ceci n’est pas une image');
mkdir("$root/vide");
$outside = tempDir();
makeImage("$outside/dehors.jpg", 40, 20);
symlink($outside, "$root/lien-sortant");
symlink("$outside/dehors.jpg", "$root/lien.jpg");

$g = new Gallery($root);
$list = $g->listing('');
same(['2026', 'vide'], array_column($list['folders'], 'name'), 'dossiers : cachés et liens sortants exclus');
same([], $list['photos'], 'aucune photo à la racine (fichier non décodable, caché, lien sortant ignorés)');
$list = $g->listing('2026/11/30');
same(['11_41_9.png', '11_41_52.3D.HSBS.jpg', '11_41_53.jpg'], array_map(static fn (Photo $p) => $p->name, $list['photos']), 'tri naturel (11_41_9 avant 11_41_52)');
same(StereoLayout::HalfSbs, $list['photos'][1]->layout, 'disposition lue dans le nom');
same(null, $g->listing('../'), 'listing hors racine refusé');
same(null, $g->listing('lien-sortant'), 'lien symbolique sortant refusé');
same(null, $g->dir('.secret'), 'dossier caché refusé');
check($g->file('2026/11/30/11_41_53.jpg') !== null, 'file() : image valide');
same(null, $g->file('notes.txt'), 'file() : extension non image refusée');
same(null, $g->file('lien.jpg'), 'file() : lien vers l’extérieur refusé');
same(null, $g->file('2026/11/30'), 'file() : un dossier n’est pas une image');
$skip = $g->listing('', [realpath("$root/vide")]);
same(['2026'], array_column($skip['folders'], 'name'), 'dossiers à ignorer (cache) respectés');

// ---------------------------------------------------------------------------
section('Thumbnailer : vignettes en cache');
$cache = tempDir();
$t = new Thumbnailer($cache, 480, 360);
same([480, 270], Thumbnailer::targetSize(StereoLayout::HalfSbs, 4608, 2592), 'taille : 16/9 depuis une source HSBS');
same([240, 360], Thumbnailer::targetSize(StereoLayout::Mono, 200, 300), 'taille : portrait');
same([480, 120], Thumbnailer::targetSize(StereoLayout::FullSbs, 3840, 480), 'taille : FSBS panoramique');
$src = "$root/2026/11/30/11_41_52.3D.HSBS.jpg";
$thumb = $t->ensure($src, StereoLayout::HalfSbs);
check($thumb !== null && is_file($thumb), 'vignette créée');
$info = getimagesize((string) $thumb);
// source 400x200 HSBS : une vue = 200x200 anamorphosée, rapport réel 2:1 -> 480x240
same([480, 240], [$info[0], $info[1]], 'vignette HSBS : vue gauche, rapport corrigé');
$im = imagecreatefromjpeg((string) $thumb);
$rgb = imagecolorat($im, 240, 120);
check((($rgb >> 16) & 255) > 150 && ($rgb & 255) < 100, 'vignette HSBS : couleur de la vue gauche (rouge)');
$mtime = filemtime($thumb);
sleep(1);
same($thumb, $t->ensure($src, StereoLayout::HalfSbs), 'deuxième appel : même fichier de cache');
same($mtime, filemtime($thumb), 'deuxième appel : pas de régénération');
$mono = $t->ensure($src, StereoLayout::Mono);
check($mono !== $thumb, 'la disposition fait partie de la clé de cache');
touch($src, time() + 5);
check($t->ensure($src, StereoLayout::HalfSbs) !== $thumb, 'modifier la photo invalide la vignette');
same(null, $t->ensure("$root/fake.jpg", StereoLayout::Mono), 'fichier non décodable : null');
$tmp = array_filter(array_map('strval', iterator_to_array(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($cache, FilesystemIterator::SKIP_DOTS)), false)), static fn (string $f) => !str_ends_with($f, '.jpg'));
same([], array_values($tmp), 'aucun fichier temporaire oublié');

// ---------------------------------------------------------------------------
section('Exif : orientation des photos de téléphone (Android, iPhone)');
$gd = imagecreatetruecolor(60, 30); // 60x30 : coin haut-gauche rouge, haut-droit vert, bas-gauche bleu, reste gris
imagefilledrectangle($gd, 0, 0, 59, 29, (int) imagecolorallocate($gd, 128, 128, 128));
imagefilledrectangle($gd, 0, 0, 19, 9, (int) imagecolorallocate($gd, 255, 0, 0));
imagefilledrectangle($gd, 40, 0, 59, 9, (int) imagecolorallocate($gd, 0, 255, 0));
imagefilledrectangle($gd, 0, 20, 19, 29, (int) imagecolorallocate($gd, 0, 0, 255));
ob_start();
imagejpeg($gd, null, 100);
$plain = (string) ob_get_clean();
same(1, Exif::orientationFromJpeg($plain), 'JPEG sans EXIF : orientation 1');
same(1, Exif::orientationFromJpeg('pas un jpeg'), 'données quelconques : 1');
same(1, Exif::orientationFromJpeg(substr(withOrientation($plain, 6), 0, 14)), 'EXIF tronqué : 1');
same(1, Exif::orientationFromJpeg(withOrientation($plain, 9)), 'valeur hors 1-8 : 1');
same([20, 60], Exif::orientedSize(60, 20, 6), 'dimensions tournées pour 5 à 8');
same([60, 20], Exif::orientedSize(60, 20, 3), 'dimensions inchangées pour 1 à 4');

// Où se trouve le pixel (sx, sy) d'une image stockée W×H une fois affichée (table de la norme EXIF).
$display = static fn (int $o, int $sx, int $sy, int $W, int $H): array => match ($o) {
    1 => [$sx, $sy], 2 => [$W - 1 - $sx, $sy], 3 => [$W - 1 - $sx, $H - 1 - $sy], 4 => [$sx, $H - 1 - $sy],
    5 => [$sy, $sx], 6 => [$H - 1 - $sy, $sx], 7 => [$H - 1 - $sy, $W - 1 - $sx], 8 => [$sy, $W - 1 - $sx],
};
$marks = ['rouge' => [10, 5], 'vert' => [50, 5], 'bleu' => [10, 25]];
$colorOf = static function (int $rgb): string {
    [$r, $g, $b] = [($rgb >> 16) & 255, ($rgb >> 8) & 255, $rgb & 255];
    return $r > 200 && $g < 60 && $b < 60 ? 'rouge' : ($g > 200 && $r < 60 && $b < 60 ? 'vert' : ($b > 200 && $r < 60 && $g < 60 ? 'bleu' : 'autre'));
};
$orientDir = tempDir();
$orientCache = tempDir();
foreach ([1, 2, 3, 4, 5, 6, 7, 8] as $o) {
    foreach ([false, true] as $big) {
        $bytes = withOrientation($plain, $o, $big);
        same($o, Exif::orientationFromJpeg($bytes), "orientation $o lue (" . ($big ? 'gros' : 'petit') . '-boutiste)');
    }
    file_put_contents("$orientDir/o$o.jpg", withOrientation($plain, $o));
    [$dw, $dh] = Exif::orientedSize(60, 30, $o);
    $im = Exif::apply(imagecreatefromstring($plain), $o);
    same([$dw, $dh], [imagesx($im), imagesy($im)], "apply($o) : dimensions {$dw}×{$dh}");
    $ok = true;
    foreach ($marks as $name => [$sx, $sy]) {
        [$x, $y] = $display($o, $sx, $sy, 60, 30);
        $ok = $ok && $colorOf(imagecolorat($im, $x, $y)) === $name;
    }
    check($ok, "apply($o) : les repères rouge, vert et bleu arrivent là où la norme EXIF les place");
    imagedestroy($im);
}
$list = (new Gallery($orientDir))->listing('');
$dims = [];
foreach ($list['photos'] as $p) {
    $dims[$p->name] = [$p->width, $p->height];
}
same([60, 30], $dims['o3.jpg'] ?? null, 'listing : photo à l’endroit 60×30');
same([30, 60], $dims['o6.jpg'] ?? null, 'listing : photo portrait (orientation 6) annoncée 30×60');
$thumbs = new Thumbnailer($orientCache, 300, 300);
$t6 = $thumbs->ensure("$orientDir/o6.jpg", StereoLayout::Mono);
$info = getimagesize((string) $t6);
same([150, 300], [$info[0], $info[1]], 'vignette d’une photo portrait : proportions portrait, pas couchée');
$im = imagecreatefromjpeg((string) $t6);
$near = static fn (int $x, int $y): string => $colorOf(imagecolorat($im, (int) ($x * 150 / 30), (int) ($y * 300 / 60)));
same('rouge', $near(24, 10), 'vignette orientation 6 : le rouge (haut-gauche stocké) est en haut à droite');
same('vert', $near(24, 50), 'vignette orientation 6 : le vert est en bas à droite');
same('bleu', $near(6, 10), 'vignette orientation 6 : le bleu est en haut à gauche');
removeTree($orientDir);
removeTree($orientCache);

// ---------------------------------------------------------------------------
section('App : réponses HTTP');
$server = ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/photos/index.php'];
$opts = ['cacheDir' => $cache, 'passthrough' => false, 'title' => 'Ma galerie'];
$r = App::respond([], $server, $root, $opts);
same(200, $r->status, 'page d’accueil 200');
check(str_contains($r->body, '<html lang="fr">') && str_contains($r->body, 'Ma galerie'), 'langue et titre');
check(str_contains($r->body, 'href="?dir=2026"') && !str_contains($r->body, 'secret'), 'dossiers listés, cachés absents');
check(str_contains($r->headers['Content-Security-Policy'] ?? '', "script-src 'self'"), 'CSP');
check(($r->headers['X-Content-Type-Options'] ?? '') === 'nosniff', 'nosniff');

$r = App::respond(['dir' => '2026/11/30'], $server, $root, $opts);
same(200, $r->status, 'dossier de photos 200');
check(str_contains($r->body, 'id="viewer" class="viewer" role="dialog" aria-modal="true"') && str_contains($r->body, 'id="gallery-data"'), 'visionneuse et données présentes');
check(str_contains($r->body, 'href="/photos/2026/11/30/11_41_52.3D.HSBS.jpg"'), 'lien vers l’image d’origine relatif au script');
check(str_contains($r->body, 'aria-current="page"'), 'fil d’Ariane : page courante');
check(substr_count($r->body, 'class="thumb"') === 3 && substr_count($r->body, 'class="badge"') === 1, '3 vignettes dont une avec badge 3D');
preg_match('#<script type="application/json" id="gallery-data">(.*?)</script>#s', $r->body, $m);
$data = json_decode($m[1], true, 512, JSON_THROW_ON_ERROR);
same('hsbs', $data['photos'][1]['layout'], 'JSON : disposition');
check(isset($data['i18n']['photo_of'], $data['i18n']['interval'], $data['modeLabels']['ana-rc'], $data['i18n']['preset_rc-dubois']), 'JSON : textes du visualiseur');

same(404, App::respond(['dir' => '../'], $server, $root, $opts)->status, 'dir hors racine : 404');
same(404, App::respond(['dir' => 'inexistant'], $server, $root, $opts)->status, 'dir inconnu : 404');
same(404, App::respond(['thumb' => '../etc/passwd'], $server, $root, $opts)->status, 'thumb hors racine : 404');
same(404, App::respond(['thumb' => 'notes.txt'], $server, $root, $opts)->status, 'thumb non image : 404');
same(405, App::respond([], ['REQUEST_METHOD' => 'POST'] + $server, $root, $opts)->status, 'POST : 405');
same(500, App::respond([], $server, $root . '/inexistant', $opts)->status, 'racine invalide : 500');

$r = App::respond(['asset' => 'viewer.js'], $server, $root, $opts);
same(200, $r->status, 'asset viewer.js');
check(str_starts_with($r->headers['Content-Type'], 'application/javascript'), 'asset : type MIME');
same(404, App::respond(['asset' => '../src/App.php'], $server, $root, $opts)->status, 'asset hors liste : 404');
same(404, App::respond(['asset' => 'stereo-layout.js/../../composer.json'], $server, $root, $opts)->status, 'asset : traversée refusée');

$r = App::respond(['thumb' => '2026/11/30/11_41_52.3D.HSBS.jpg', 'v' => '1'], $server, $root, $opts);
same(200, $r->status, 'vignette 200');
check(str_contains($r->headers['Cache-Control'], 'immutable') && $r->headers['Content-Type'] === 'image/jpeg', 'vignette : cache long + JPEG');
$again = App::respond(['thumb' => '2026/11/30/11_41_52.3D.HSBS.jpg'], ['HTTP_IF_NONE_MATCH' => $r->headers['ETag']] + $server, $root, $opts);
same(304, $again->status, 'If-None-Match -> 304');

$r = App::respond([], ['REQUEST_URI' => '/2026/11/30/11_41_53.jpg'] + $server, $root, ['passthrough' => true] + $opts);
same(null, $r, 'passthrough : le serveur interne sert lui-même l’image');
same(404, App::respond([], ['REQUEST_URI' => '/notes.txt'] + $server, $root, ['passthrough' => true] + $opts)->status, 'passthrough : URL inconnue 404');
same(200, App::respond([], ['REQUEST_URI' => '/'] + $server, $root, ['passthrough' => true] + $opts)->status, 'passthrough : racine 200');

section('App : noms de fichiers hostiles (XSS)');
$evil = '"><img src=x onerror=alert(1)>.jpg';
makeImage("$root/evil/$evil", 40, 20);
makeImage("$root/evil/</script><script>alert(2)</script>.png", 40, 20, 'png');
$r = App::respond(['dir' => 'evil'], $server, $root, $opts);
same(200, $r->status, 'dossier hostile servi');
check(!str_contains($r->body, '<img src=x') && !str_contains($r->body, '<script>alert'), 'aucune balise injectée dans le HTML');
check(substr_count($r->body, '</script>') === 3, 'le JSON embarqué ne peut pas fermer la balise <script>');
preg_match('#<script type="application/json" id="gallery-data">(.*?)</script>#s', $r->body, $m);
check(is_array(json_decode($m[1], true)), 'JSON embarqué valide malgré les noms hostiles');

removeTree($root);
removeTree($outside);
removeTree($cache);

echo "\n" . ($count - count($failures)) . "/$count vérifications réussies\n";
exit($failures === [] ? 0 : 1);
