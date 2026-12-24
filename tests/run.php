<?php

declare(strict_types=1);

/*
 * Tests PHP sans dépendance :  php tests/run.php
 * (un mini lanceur suffit : pas besoin de Composer pour tester la bibliothèque)
 */

use Stereo3DGallery\App;
use Stereo3DGallery\Editor;
use Stereo3DGallery\Exif;
use Stereo3DGallery\Media;
use Stereo3DGallery\Messages;
use Stereo3DGallery\Music;
use Stereo3DGallery\Slideshows;
use Stereo3DGallery\Gallery;
use Stereo3DGallery\ImageProfiles;
use Stereo3DGallery\Trash;
use Stereo3DGallery\Captions;
use Stereo3DGallery\AudioList;
use Stereo3DGallery\AudioUpload;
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
same('30 novembre 2026, 11:41:52 · 3D', $p->alt(), 'texte alternatif : date, puis « 3D »');
$p = new Photo('vacances.jpg', 'vacances.jpg', '/x', StereoLayout::Mono, 0, 10, 10);
same(null, $p->takenAt(), 'pas de date dans un nom libre');
same('vacances.jpg', $p->alt(), 'texte alternatif de repli : le nom du fichier');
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

// AVIF : reconnu par la galerie ; vignette via GD (si AVIF) ou ffmpeg
$ff = Media::binary('ffmpeg');
if ($ff !== null) {
    $avif = "$root/2026/11/30/11_41_54.3D.HSBS.avif";
    Media::run([$ff, '-v', 'error', '-y', '-f', 'lavfi', '-i', 'color=c=red:s=200x200,format=yuv420p', '-f', 'lavfi', '-i', 'color=c=blue:s=200x200,format=yuv420p',
        '-filter_complex', '[0][1]hstack', '-frames:v', '1', $avif], 60);
    if (is_file($avif)) {
        check(Gallery::isImageName($avif), 'AVIF : extension reconnue comme image');
        $ta = (new Thumbnailer(tempDir(), 480, 360))->ensure($avif, StereoLayout::HalfSbs);
        $tai = $ta === null ? false : getimagesize($ta);
        check($tai !== false && $tai[0] === 480 && $tai[1] === 240, 'AVIF : vignette HSBS (vue gauche) créée');
        if ($ta !== null) {
            $im = imagecreatefromjpeg($ta);
            $rgb = imagecolorat($im, 240, 120);
            check((($rgb >> 16) & 255) > 150 && ($rgb & 255) < 100, 'AVIF : vignette = vue gauche (rouge)');
        }
    } else {
        echo "  (ffmpeg sans encodeur AVIF : test AVIF ignoré)\n";
    }
}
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
section('Slideshows : fichiers JSON, validation, sécurité');
$sg = tempDir();
foreach (['2026/11/29/09_00_00.jpg', '2026/11/30/10_00_00.jpg', '2026/11/30/11_00_00.3D.HSBS.jpg', '2026/12/01/08_00_00.jpg', '2025/05/05/12_00_00.jpg'] as $f) {
    makeImage("$sg/$f", 40, 20);
}
mkdir("$sg/2026/12/02");
file_put_contents("$sg/2026/12/02/notes.txt", 'x');
$sgal = new Gallery($sg);

same('ete-a-la-mer', Slideshows::slug('Été à la mer !'), 'slug : accents et ponctuation');
same('diaporama', Slideshows::slug('???'), 'slug : titre sans lettre');
check(Slideshows::validId('ete-2') && !Slideshows::validId('../x') && !Slideshows::validId('A') && !Slideshows::validId(''), 'identifiants valides / invalides');
$intervalsInJs = [];
preg_match('/var INTERVALS = \[([\d, ]+)\];/', (string) file_get_contents(__DIR__ . '/../assets/stereo-layout.js'), $im2);
$intervalsInJs = array_map('intval', explode(',', $im2[1] ?? ''));
same($intervalsInJs, Slideshows::INTERVALS, 'vitesses : mêmes valeurs en PHP et en JavaScript');

$store = new Slideshows($sg);
$good = ['title' => '  Fin de novembre ', 'interval' => 8,
    'photos' => ['2026/11/30/10_00_00.jpg', '2026/11/30/11_00_00.3D.HSBS.jpg', '2026/11/30/10_00_00.jpg', 'absente.jpg']];
$res = $store->save($good, $sgal);
same('fin-de-novembre', $res['id'] ?? null, 'enregistrement : identifiant tiré du titre');
$loaded = $store->load('fin-de-novembre');
same('Fin de novembre', $loaded['title'] ?? null, 'titre nettoyé');
same(['2026/11/30/10_00_00.jpg', '2026/11/30/11_00_00.3D.HSBS.jpg'], $loaded['photos'] ?? null, 'photos : doublons et fichiers absents écartés');
same(8, $loaded['interval'] ?? null, 'vitesse conservée');
check(!array_key_exists('from', $loaded) && !array_key_exists('excluded', $loaded), 'plus de période ni de dates décochées');
$raw = json_decode((string) file_get_contents("$sg/fin-de-novembre.diaporama.json"), true);
check(!array_key_exists('layout', $raw) && !array_key_exists('mode', $raw), 'aucun mode 3D n’est stocké');
$again = $store->save($good, $sgal);
same('fin-de-novembre-2', $again['id'] ?? null, 'même titre : nom rendu unique');
$created = $store->load('fin-de-novembre')['created'];
$upd = $store->save(['title' => 'Renommé'] + $good, $sgal, 'fin-de-novembre');
same('fin-de-novembre', $upd['id'] ?? null, 'mise à jour : même fichier');
same([$created, 'Renommé'], [$store->load('fin-de-novembre')['created'], $store->load('fin-de-novembre')['title']], 'mise à jour : date de création conservée, titre changé');
same(['error' => 'not_found'], $store->save($good, $sgal, 'inconnu'), 'mise à jour d’un inconnu refusée');
same(['error' => 'empty'], $store->save(['photos' => ['absente.jpg']] + $good, $sgal), 'création sans photo existante : refusée');
same(['error' => 'invalid'], $store->save(['photos' => ['../x.jpg']] + $good, $sgal), 'chemin « .. » refusé');
same(['error' => 'invalid'], $store->save(['photos' => ['.cache/x.jpg']] + $good, $sgal), 'segment caché refusé');
same(['error' => 'invalid'], $store->save(['photos' => ['notes.txt']] + $good, $sgal), 'extension non image refusée');
same(['error' => 'invalid'], $store->save(['title' => '   '] + $good, $sgal), 'titre vide refusé');
same(5, Slideshows::normalize(['interval' => 7] + $good)['interval'], 'vitesse inconnue : valeur par défaut');
same(2, count($store->all()), 'liste : deux diaporamas');
file_put_contents("$sg/mauvais.diaporama.json", '{"format":"autre"}');
file_put_contents("$sg/cassé.diaporama.json", '{');
same(2, count($store->all()), 'liste : fichiers invalides ignorés');
check($store->delete('fin-de-novembre-2') && !$store->delete('fin-de-novembre-2') && !$store->delete('../etc'), 'suppression');

section('Gallery : période AAAA/MM/JJ');
$days = $sgal->days('2026-11-30', '2026-12-02');
same([['date' => '2026-11-30', 'count' => 2], ['date' => '2026-12-01', 'count' => 1]], $days, 'jours entre deux dates (jour sans image ignoré)');
same(1, count($sgal->days('0000-01-01', '2025-12-31')), 'période ouverte vers le passé');
same(3, count($sgal->days('2026-01-01', '9999-12-31')), 'période ouverte vers l’avenir');
same(['10_00_00.jpg', '11_00_00.3D.HSBS.jpg'], array_map(static fn ($p) => $p->name, $sgal->dayPhotos('2026-11-30')), 'photos d’un jour, triées');
same('2026-11-30', $sgal->dayPhotos('2026-11-30')[0]->dateKey(), 'Photo::dateKey');
same('lundi 30 novembre 2026', Messages::longDate('2026-11-30'), 'date longue');

section('App : période, diaporama, rôles éditeur / visiteur');
$sv = ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/index.php', 'HTTP_ACCEPT_LANGUAGE' => 'fr'];
$o = ['cacheDir' => $cache, 'passthrough' => false];
$data = static function (?\Stereo3DGallery\Response $r): array {
    preg_match('#<script type="application/json" id="gallery-data">(.*?)</script>#s', (string) $r->body, $mm);
    return json_decode($mm[1] ?? 'null', true) ?? [];
};
$r = App::respond(['from' => '2026-11-29', 'to' => '2026-12-01'], $sv, $sg, $o);
same(200, $r->status, 'période : 200');
same(4, count($data($r)['photos']), 'période : toutes les photos de la période');
check(str_contains($r->body, 'lundi 30 novembre 2026') && str_contains($r->body, 'name="days[]"'), 'période : un titre et une case par jour');
$r = App::respond(['from' => '2026-11-29', 'to' => '2026-12-01', 'sel' => '1', 'days' => ['2026-11-30']], $sv, $sg, $o);
same(2, count($data($r)['photos']), 'dates décochées : leurs photos ne sont plus listées');
same(['2026-11-29', '2026-12-01'], $data($r)['range']['excluded'], 'dates décochées transmises au script');
check(str_contains($r->body, 'value="2026-11-29">') && !preg_match('/value="2026-11-29" checked/', $r->body), 'case décochée dans le panneau');
same(3, count($data(App::respond(['from' => '2026-11-30'], $sv, $sg, $o))['photos']), 'seulement « from » : jusqu’à la fin');
$r = App::respond(['from' => '2026-12-01', 'to' => '2026-11-01'], $sv, $sg, $o);
check(str_contains($r->body, 'Période invalide') && $data($r)['photos'] === [], 'période inversée : message, aucune photo');
$r = App::respond(['from' => 'pas-une-date'], $sv, $sg, $o);
check(str_contains($r->body, 'Période invalide'), 'date mal formée : message');
$r = App::respond(['from' => '2026-11-29', 'to' => '2026-12-01'], $sv, $sg, $o + ['maxRangePhotos' => 2]);
check(str_contains($r->body, 'Trop de photos') && count($data($r)['photos']) === 1, 'plafond du nombre de photos');

// visiteur : voit un diaporama par son lien, mais ni cases, ni liste, ni enregistrement
$r = App::respond(['show' => 'fin-de-novembre'], $sv, $sg, $o);
same(200, $r->status, 'diaporama ouvert par son lien');
$d = $data($r);
same([2, 'Renommé', 8, false, true], [count($d['photos']), $d['slideshow']['title'], $d['slideshow']['interval'], $d['editor'], $d['share']], 'visiteur : photos, titre, vitesse, partage proposé');
check(!str_contains($r->body, 'class="pick"') && !str_contains($r->body, 'id="ss-save"') && count($d['slideshows']) === 1 && str_contains($r->body, 'id="ss-list"') && !str_contains($r->body, 'iconbtn'), 'visiteur : pas de cases ni d’enregistrement, mais la liste des diaporamas');
check(str_contains($r->body, 'id="viewer-share"') && str_contains($r->body, 'id="viewer-download"'), 'boutons télécharger et partager');
same(404, App::respond(['show' => 'inconnu'], $sv, $sg, $o)->status, 'diaporama inconnu : 404');
same(404, App::respond(['show' => '../etc/passwd'], $sv, $sg, $o)->status, 'identifiant hostile : 404');
unlink("$sg/2026/11/30/10_00_00.jpg");
$r = App::respond(['show' => 'fin-de-novembre'], $sv, $sg, $o);
check(str_contains($r->body, '1 photo(s) de ce diaporama n’existent plus') && count($data($r)['photos']) === 1, 'photo disparue : signalée, le reste s’affiche');
makeImage("$sg/2026/11/30/10_00_00.jpg", 40, 20);

// éditeur
$oe = $o + ['editor' => true];
$r = App::respond(['from' => '2026-11-29', 'to' => '2026-12-01'], $sv, $sg, $oe);
$d = $data($r);
check($d['editor'] === true && substr_count($r->body, 'class="pick"') === 4 && substr_count($r->body, 'class="kebab"') === 4 && str_contains($r->body, 'id="selbar"') && !str_contains($r->body, 'id="ss-save"'), 'éditeur : cases à cocher, menu ⋮ par vignette, barre d’actions groupées');
check(str_contains(App::respond(['show' => 'fin-de-novembre'], $sv, $sg, $oe)->body, 'id="playlist"') && !str_contains(App::respond(['show' => 'fin-de-novembre'], $sv, $sg, $o)->body, 'id="playlist"'), 'éditeur : liste de lecture éditable ; visiteur : grille seule');
same(1, count($d['slideshows']), 'éditeur : liste des diaporamas');
$oc = $o + ['editor' => static fn (): bool => true, 'share' => false];
$d = $data(App::respond(['show' => 'fin-de-novembre'], $sv, $sg, $oc));
check($d['editor'] === true && $d['share'] === false && !str_contains(App::respond(['show' => 'fin-de-novembre'], $sv, $sg, $oc)->body, 'id="viewer-share"'), 'fonction « editor » acceptée ; partage désactivé (mode local)');

// API d'écriture
$post = ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/index.php', 'CONTENT_TYPE' => 'application/json', 'HTTP_X_STEREO3D' => '1', 'HTTP_HOST' => 'galerie.test'];
$payload = json_encode(['title' => 'Via API', 'interval' => 3, 'photos' => ['2026/12/01/08_00_00.jpg']]);
same(403, App::respond(['api' => 'save'], $post, $sg, $o, $payload)->status, 'visiteur : enregistrement refusé (403)');
same(403, App::respond(['api' => 'delete'], $post, $sg, $o, '{"id":"fin-de-novembre"}')->status, 'visiteur : suppression refusée (403)');
$r = App::respond(['api' => 'save'], $post, $sg, $oe, $payload);
same(200, $r->status, 'éditeur : enregistrement 200');
same('via-api', json_decode((string) $r->body, true)['id'] ?? null, 'identifiant renvoyé');
check(is_file("$sg/via-api.diaporama.json"), 'fichier créé à la racine');
same(400, App::respond(['api' => 'save'], ['CONTENT_TYPE' => 'text/plain'] + $post, $sg, $oe, $payload)->status, 'type de contenu non JSON refusé');
same(400, App::respond(['api' => 'save'], array_diff_key($post, ['HTTP_X_STEREO3D' => 1]), $sg, $oe, $payload)->status, 'sans en-tête X-Stereo3D refusé');
same(400, App::respond(['api' => 'save'], $post + ['HTTP_ORIGIN' => 'https://pirate.test'], $sg, $oe, $payload)->status, 'origine étrangère refusée');
same(200, App::respond(['api' => 'save'], ['HTTP_ORIGIN' => 'https://galerie.test'] + $post, $sg, $oe, json_encode(['title' => 'Même origine', 'photos' => ['2026/12/01/08_00_00.jpg']]))->status, 'même origine acceptée');
same(400, App::respond(['api' => 'save'], $post, $sg, $oe, '{pas du json')->status, 'JSON invalide : 400');
same(422, App::respond(['api' => 'save'], $post, $sg, $oe, json_encode(['title' => 'Vide', 'photos' => ['inconnue.jpg']]))->status, 'sélection sans photo existante : 422');
same(400, App::respond(['api' => 'save'], $post, $sg, $oe, json_encode(['id' => '../x', 'title' => 'x', 'photos' => ['2026/12/01/08_00_00.jpg']]))->status, 'identifiant hostile : 400');
same(404, App::respond(['api' => 'delete'], $post, $sg, $oe, '{"id":"inconnu"}')->status, 'suppression d’un inconnu : 404');
$r = App::respond(['api' => 'delete'], $post, $sg, $oe, '{"id":"via-api"}');
check($r->status === 200 && !is_file("$sg/via-api.diaporama.json"), 'suppression');
same(404, App::respond(['api' => 'autre'], $post, $sg, $oe, '{}')->status, 'action inconnue : 404');
same(404, App::respond(['login' => ''], $post, $sg, $oe, 'password=x')->status, 'connexion absente sans objet Editor');
$ro = tempDir();
$store2 = new Slideshows($ro);
chmod($ro, 0555);
if (!is_writable($ro)) { // (un utilisateur root peut toujours écrire)
    $r = App::respond(['api' => 'save'], $post, $sg, $oe + ['slideshowDir' => $ro], $payload);
    same(500, $r->status, 'dossier non inscriptible : 500 not_writable');
}
chmod($ro, 0755);
rmdir($ro);
$other = tempDir();
App::respond(['api' => 'save'], $post, $sg, $oe + ['slideshowDir' => $other], $payload);
check(is_file("$other/via-api.diaporama.json"), 'option slideshowDir : fichier écrit ailleurs');
removeTree($other);

// connexion par mot de passe
$editor = new Editor(password_hash('secret', PASSWORD_DEFAULT));
check($editor->check('secret') && !$editor->check('Secret') && !$editor->check('') && !(new Editor(''))->check(''), 'Editor : mot de passe vérifié, jamais de mot de passe vide');
$oa = $o + ['editor' => $editor];
$r = App::respond(['login' => ''], $sv, $sg, $oa);
check($r->status === 200 && str_contains($r->body, 'type="password"') && str_contains($r->headers['Content-Security-Policy'], "form-action 'self'"), 'page de connexion');
$r = App::respond([], $sv, $sg, $oa);
check(str_contains($r->body, 'href="?login"') && !str_contains($r->body, 'class="pick"'), 'visiteur : lien de connexion, aucun outil d’édition');
same(403, App::respond(['api' => 'save'], $post, $sg, $oa, $payload)->status, 'sans session : 403');
removeTree($sg);

section('Fond sonore : <titre>.m3u, playlists par défaut, origines autorisées, fichiers locaux');
$mg = tempDir();
$ext = tempDir(); // « ~/Musique » : hors de la galerie
makeImage("$mg/2026/12/01/08_00_00.jpg", 40, 20);
mkdir("$mg/musique");
mkdir("$ext/Musique");
foreach (["$mg/musique/a.mp3", "$mg/musique/b.ogg", "$mg/musique/texte.txt", "$ext/Musique/z.mp3"] as $f) {
    file_put_contents($f, 'x');
}
file_put_contents("$mg/ete.diaporama.json", json_encode(['format' => Slideshows::FORMAT, 'version' => 1, 'title' => 'Été', 'photos' => ['2026/12/01/08_00_00.jpg']]));
file_put_contents("$mg/ete.m3u", "\xEF\xBB\xBF#EXTM3U\n#EXTINF:12,Titre\nmusique/a.mp3\n\nhttp://exemple.test/x.mp3\nhttp://galerie.test/zic/c.mp3\n/zic/d.ogg\n//evil.test/e.mp3\n/etc/passwd\n../hors.mp3\nmusique/texte.txt\nmusique/absent.mp3\nmusique/b.ogg\nmusique/a.mp3\nftp://x/y.mp3\n");
$mgal = new Gallery($mg);
$ms = ['REQUEST_URI' => '/index.php', 'HTTP_HOST' => 'galerie.test', 'REQUEST_METHOD' => 'GET'];
$mcache = tempDir();
$tracks = Music::tracks("$mg/ete.m3u", $mgal, $ms, [], $mcache);
same(['/musique/a.mp3', '/zic/c.mp3', '/zic/d.ogg', '/musique/b.ogg'], $tracks, 'web : relatif dans la galerie, même site (adresse ou chemin) ; reste ignoré, sans doublon');
same(['https://cdn.test/a.mp3'], array_slice(Music::tracks(
    (function () use ($mg) { file_put_contents("$mg/cdn.m3u", "https://cdn.test/a.mp3\nhttps://autre.test/b.mp3\nhttps://cdn.test/c.txt\n"); return "$mg/cdn.m3u"; })(),
    $mgal, $ms, ['musicOrigins' => ['https://cdn.test', 'javascript:alert(1)', 'https://x y']], $mcache
), 0, 5), 'origine déclarée acceptée, les autres refusées');
same(['https://cdn.test'], Music::origins(['musicOrigins' => ['https://CDN.test', 'ftp://x', "https://a.test/\r\nX: y"]]), 'origines : schéma et forme contrôlés');
$r = App::respond(['dir' => ''], $ms, $mg, $o + ['musicOrigins' => ['https://cdn.test']]);
check(str_contains($r->headers['Content-Security-Policy'], "media-src 'self' https://cdn.test"), 'CSP : origine ajoutée à media-src');
same([], Music::tracks("$mg/absent.m3u", $mgal, $ms, [], $mcache), 'pas de m3u : pas de musique');

// local : fichiers de l'ordinateur, adresses signées
$homeBefore = getenv('HOME');
putenv("HOME=$ext");
file_put_contents("$mg/loc.m3u", "~/Musique/z.mp3\n$ext/Musique/z.mp3\n../" . basename($ext) . "/Musique/z.mp3\n/etc/hostname\n~/Musique/inconnu.mp3\n");
$loc = Music::tracks("$mg/loc.m3u", $mgal, $ms, ['localMusic' => true], $mcache);
same(1, count($loc), 'local : trois écritures du même fichier, fichiers non son ou absents ignorés');
check(str_starts_with($loc[0] ?? '', '?music=') && str_contains($loc[0], '&sig='), 'local : adresse signée');
parse_str(substr($loc[0], 1), $q);
same(realpath("$ext/Musique/z.mp3"), Music::verify($q['music'], $q['sig'], $mcache), 'signature valide : chemin retrouvé');
same(null, Music::verify($q['music'], str_repeat('0', 64), $mcache), 'signature fausse refusée');
same(null, Music::verify(rtrim(strtr(base64_encode('/etc/passwd'), '+/', '-_'), '='), Music::sign('/etc/passwd', $mcache), $mcache), 'chemin non son refusé même signé');
check(array_filter(Music::tracks("$mg/loc.m3u", $mgal, $ms, [], $mcache), static fn (string $u): bool => str_starts_with($u, '?music=')) === [], 'hors mode local : aucune adresse signée, fichiers de l’ordinateur non lus');
$ol = ['localMusic' => true, 'cacheDir' => $mcache] + $o;
$r = App::respond(['music' => $q['music'], 'sig' => $q['sig']], $ms, $mg, $ol);
check($r->status === 200 && ($r->headers['Content-Type'] ?? '') === 'audio/mpeg', 'route ?music= : fichier servi avec le bon type ');
same(404, App::respond(['music' => $q['music'], 'sig' => $q['sig']], $ms, $mg, $o)->status, 'route ?music= inactive hors mode local');
same(404, App::respond(['music' => $q['music'], 'sig' => 'faux'], $ms, $mg, $ol)->status, 'route ?music= : signature fausse = 404');
putenv($homeBefore === false ? 'HOME' : "HOME=$homeBefore");

// diaporama enregistré : son <id>.m3u
$mstore = new Slideshows($mg);
$r = App::respond(['show' => 'ete'], $ms, $mg, $o);
same(['/musique/a.mp3', '/zic/c.mp3', '/zic/d.ogg', '/musique/b.ogg'], $data($r)['music'], 'diaporama : morceaux de <id>.m3u');
check(str_contains($r->body, 'id="viewer-music"'), 'bouton musique présent');
unlink("$mg/ete.m3u");
$r = App::respond(['show' => 'ete'], $ms, $mg, $o);
check($data($r)['music'] === [] && str_contains($r->body, 'id="viewer-music" class="btn btn--icon" hidden'), 'sans m3u : aucune piste, le bouton musique reste masqué');
// plus de playlist par défaut : un .playlist.m3u est ignoré, les vues non enregistrées n'ont pas de musique
file_put_contents("$mg/.playlist.m3u", "musique/a.mp3\n");
file_put_contents("$mg/2026/12/01/.playlist.m3u", "../../../musique/a.mp3\n");
same([], $data(App::respond(['dir' => '2026/12/01'], $ms, $mg, $o))['music'], 'dossier : pas de musique par défaut');
same([], $data(App::respond([], $ms, $mg, $o))['music'], 'racine : pas de musique par défaut');
check(!method_exists(Music::class, 'defaultPlaylist') && !str_contains(App::respond([], $ms, $mg, $oe ?? $o)->body, 'music-help'), 'plus de playlist par défaut ni de bouton d’aide');
removeTree($mg);
removeTree($ext);
removeTree($mcache);


// ---------------------------------------------------------------------------
section('Vidéos : renseignements, index SQLite, vignettes, plages d’octets');
$ffmpeg = Media::binary('ffmpeg');
// Lecture d'un MP4 sans ffprobe : durée et dimensions tirées de la boîte moov.
section('Vidéo MP4 : durée sans ffprobe');
$box = static fn (string $type, string $body): string => pack('N', 8 + strlen($body)) . $type . $body;
$mvhd = $box('mvhd', "\0\0\0\0" . pack('N', 0) . pack('N', 0) . pack('N', 1000) . pack('N', 12500) . str_repeat("\0", 80));
$tkhdBody = "\0\0\0\7" . pack('N', 0) . pack('N', 0) . pack('N', 1) . pack('N', 0) . pack('N', 12500) . str_repeat("\0", 8) . str_repeat("\0", 8)
    . pack('N', 0x10000) . pack('N', 0) . pack('N', 0) . pack('N', 0) . pack('N', 0x10000) . pack('N', 0) . pack('N', 0) . pack('N', 0) . pack('N', 0x40000000)
    . pack('N', 1280 << 16) . pack('N', 720 << 16);
$hdlr = $box('hdlr', "\0\0\0\0" . "\0\0\0\0" . 'vide' . str_repeat("\0", 13));
$trak = $box('trak', $box('tkhd', $tkhdBody) . $box('mdia', $hdlr));
$mp4 = $box('ftyp', 'isom' . "\0\0\0\0" . 'isom') . $box('mdat', str_repeat("\1", 64)) . $box('moov', $mvhd . $trak);
@mkdir("$root/mp4", 0775, true);
file_put_contents("$root/mp4/clip.mp4", $mp4);
$mp = Media::probeMp4("$root/mp4/clip.mp4");
same([1280, 720], [$mp['w'] ?? 0, $mp['h'] ?? 0], 'MP4 : dimensions lues dans moov (moov en fin de fichier)');
check($mp !== null && abs($mp['duration'] - 12.5) < 0.001, 'MP4 : durée 12,5 s');
// piste tournée d'un quart de tour : largeur et hauteur échangées
$rot = str_replace(pack('N', 0x10000) . pack('N', 0) . pack('N', 0) . pack('N', 0) . pack('N', 0x10000), pack('N', 0) . pack('N', 0x10000) . pack('N', 0) . pack('N', 0xFFFF0000) . pack('N', 0), $mp4);
file_put_contents("$root/mp4/rot.mp4", $rot);
$mr = Media::probeMp4("$root/mp4/rot.mp4");
same([720, 1280], [$mr['w'] ?? 0, $mr['h'] ?? 0], 'MP4 tourné de 90° : dimensions échangées');
same(null, Media::probeMp4("$root/mp4/absent.mp4"), 'MP4 absent : null');
file_put_contents("$root/mp4/bad.mp4", 'pas une vidéo');
same(null, Media::probeMp4("$root/mp4/bad.mp4"), 'MP4 illisible : null');

if ($ffmpeg === null || Media::binary('ffprobe') === null) {
    echo "  (ffmpeg / ffprobe absents : tests vidéo ignorés)\n";
} else {
    $vg = tempDir();
    $vc = tempDir();
    mkdir("$vg/2026/12/01", 0775, true);
    $mk = static function (string $out, array $extra = []) use ($ffmpeg): void {
        Media::run(array_merge([$ffmpeg, '-v', 'error', '-y'], $extra, [
            '-f', 'lavfi', '-i', 'testsrc=size=320x180:rate=10:duration=2', '-pix_fmt', 'yuv420p', '-c:v', 'libx264', $out,
        ]), 60);
    };
    $mk("$vg/2026/12/01/10_00_00.mp4");
    $mk("$vg/2026/12/01/10_01_00.3D.HSBS.mp4");
    Media::run([$ffmpeg, '-v', 'error', '-y', '-display_rotation', '90', '-f', 'lavfi', '-i', 'testsrc=size=320x180:rate=10:duration=1',
        '-pix_fmt', 'yuv420p', '-c:v', 'libx264', "$vg/2026/12/01/10_02_00.mp4"], 60);
    file_put_contents("$vg/2026/12/01/10_03_00.mp4", 'ceci n’est pas une vidéo');
    check(is_file("$vg/2026/12/01/10_00_00.mp4"), 'vidéo de test créée');
    $info = Media::probe("$vg/2026/12/01/10_00_00.mp4");
    same(['video', 320, 180], [$info['kind'], $info['w'], $info['h']], 'ffprobe : type et dimensions');
    check(abs($info['duration'] - 2.0) < 0.3, 'ffprobe : durée');
    $rot = Media::probe("$vg/2026/12/01/10_02_00.mp4");
    same([180, 320], [$rot['w'], $rot['h']], 'vidéo tournée de 90° : dimensions affichées échangées');

    $media = new Media($vc);
    $vgal = new Gallery($vg);
    $vgal->useMedia($media);
    $photos = $vgal->dayPhotos('2026-12-01');
    same(['10_00_00.mp4', '10_01_00.3D.HSBS.mp4', '10_02_00.mp4', '10_03_00.mp4'], array_map(static fn ($p) => $p->name, $photos), 'les vidéos sont listées avec les photos');
    same(['video', true, 'hsbs'], [$photos[1]->kind, $photos[1]->isVideo(), $photos[1]->layout->value], 'vidéo 3D : format lu dans le nom');
    same([1920, 1080], [$photos[3]->width, $photos[3]->height], 'vidéo illisible : 16/9 par défaut');
    check(str_ends_with($photos[0]->alt(), '· vidéo') || str_ends_with($photos[0]->alt(), 'vidéo'), 'texte alternatif : « … · vidéo »');
    $db = new PDO("sqlite:$vc/index.sqlite");
    same(3, (int) $db->query('SELECT COUNT(*) FROM media')->fetchColumn(), 'index SQLite : 3 vidéos lisibles mémorisées (pas la fausse)');
    $db->exec("UPDATE media SET w = 999 WHERE path LIKE '%10_00_00.mp4'");
    same(999, $vgal->dayPhotos('2026-12-01')[0]->width, 'index : une ligne à jour est réutilisée sans relire le fichier');
    touch("$vg/2026/12/01/10_00_00.mp4", time() + 10);
    clearstatcache();
    same(320, $vgal->dayPhotos('2026-12-01')[0]->width, 'index : fichier modifié, renseignements relus');
    check(Media::probe("$vg/2026/12/01/10_03_00.mp4")['w'] === 0, 'probe : vidéo illisible = dimensions inconnues');

    $thumbs = new Thumbnailer($vc . '/t', 300, 300);
    $t = $thumbs->ensure("$vg/2026/12/01/10_00_00.mp4", StereoLayout::Mono);
    $ti = $t === null ? false : getimagesize($t);
    same([300, 169], $ti ? [$ti[0], $ti[1]] : null, 'vignette extraite d’une vidéo 16/9');
    $t3 = $thumbs->ensure("$vg/2026/12/01/10_01_00.3D.HSBS.mp4", StereoLayout::HalfSbs);
    $ti3 = $t3 === null ? false : getimagesize($t3);
    check($ti3 !== false && abs($ti3[0] / $ti3[1] - (320 / 180)) < 0.03, 'vidéo 3D demi-largeur : vignette de la vue gauche, au bon rapport');
    $tp = $thumbs->ensure("$vg/2026/12/01/10_03_00.mp4", StereoLayout::Mono);
    $tpi = $tp === null ? false : getimagesize($tp);
    same([300, 169], $tpi ? [$tpi[0], $tpi[1]] : null, 'vidéo illisible : vignette d’attente 16/9');

    // plages d'octets : un lecteur vidéo en a besoin pour avancer dans le film
    $sv2 = ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/2026/12/01/10_00_00.mp4'];
    $po = ['passthrough' => true, 'cacheDir' => $vc];
    $size = filesize("$vg/2026/12/01/10_00_00.mp4");
    $r = App::respond([], $sv2, $vg, $po);
    check($r->status === 200 && ($r->headers['Accept-Ranges'] ?? '') === 'bytes' && ($r->headers['Content-Type'] ?? '') === 'video/mp4', 'vidéo : 200, Accept-Ranges, type MIME');
    $r = App::respond([], ['HTTP_RANGE' => 'bytes=0-99'] + $sv2, $vg, $po);
    same([206, 'bytes 0-99/' . $size, 100], [$r->status, $r->headers['Content-Range'] ?? null, $r->length], 'plage : 206 et Content-Range');
    $r = App::respond([], ['HTTP_RANGE' => 'bytes=-50'] + $sv2, $vg, $po);
    same([206, $size - 50, 50], [$r->status, $r->offset, $r->length], 'plage finale « -50 »');
    $r = App::respond([], ['HTTP_RANGE' => 'bytes=100-'] + $sv2, $vg, $po);
    same([206, 100, $size - 100], [$r->status, $r->offset, $r->length], 'plage ouverte « 100- »');
    same(416, App::respond([], ['HTTP_RANGE' => "bytes=$size-"] + $sv2, $vg, $po)->status, 'plage hors du fichier : 416');
    $r = App::respond([], ['HTTP_RANGE' => 'bytes=10-5'] + $sv2, $vg, $po);
    same(416, $r->status, 'plage inversée : 416');
    ob_start();
    @App::respond([], ['HTTP_RANGE' => 'bytes=5-9'] + $sv2, $vg, $po)->send();
    $sent = (string) ob_get_clean();
    same(file_get_contents("$vg/2026/12/01/10_00_00.mp4", false, null, 5, 5), $sent, 'envoi d’une plage : les octets demandés, pas plus');
    same(404, App::respond([], ['REQUEST_URI' => '/2026/12/01/absent.mp4'] + $sv2, $vg, $po)->status, 'vidéo absente : 404');
    $img = tempDir();
    makeImage("$img/p.jpg", 20, 10);
    same(null, App::respond([], ['REQUEST_URI' => '/p.jpg'] + $sv2, $img, ['passthrough' => true, 'cacheDir' => $vc]), 'image : laissée au serveur interne');
    removeTree($img);

    // page : vidéos dans le JSON, vignette
    $r = App::respond(['dir' => '2026/12/01'], ['REQUEST_URI' => '/index.php', 'REQUEST_METHOD' => 'GET', 'HTTP_ACCEPT_LANGUAGE' => 'fr'], $vg, ['cacheDir' => $vc, 'passthrough' => false]);
    $d = $data($r);
    same(['video', 'video', 'video', 'video'], array_column($d['photos'], 'kind'), 'page : kind=video dans les données');
    same(2, $d['photos'][0]['duration'] ?? null, 'page : durée arrondie');
    check(str_contains($r->body, 'badge--video'), 'page : badge vidéo');
    $thumbUrl = $d['photos'][0]['thumb'];
    parse_str(substr($thumbUrl, 1), $tq);
    $rt = App::respond($tq, ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/index.php'], $vg, ['cacheDir' => $vc, 'passthrough' => false]);
    check($rt->status === 200 && ($rt->headers['Content-Type'] ?? '') === 'image/jpeg', 'route ?thumb= pour une vidéo : JPEG');
    // une vidéo peut entrer dans un diaporama
    $vstore = new Slideshows($vg);
    same('clips', $vstore->save(['title' => 'Clips', 'photos' => ['2026/12/01/10_00_00.mp4']], $vgal)['id'] ?? null, 'diaporama : vidéo acceptée');
    removeTree($vg);
    removeTree($vc);
}

// ---------------------------------------------------------------------------
section('App : réponses HTTP');
$server = ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/photos/index.php', 'HTTP_ACCEPT_LANGUAGE' => 'fr'];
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
$withAvif = is_file("$root/2026/11/30/11_41_54.3D.HSBS.avif");
check(substr_count($r->body, 'class="thumb"') === ($withAvif ? 4 : 3) && substr_count($r->body, 'class="badge"') === ($withAvif ? 2 : 1), 'vignettes et badges 3D (avec l’AVIF éventuel)');
preg_match('#<script type="application/json" id="gallery-data">(.*?)</script>#s', $r->body, $m);
$data = json_decode($m[1], true, 512, JSON_THROW_ON_ERROR);
same('hsbs', $data['photos'][1]['layout'], 'JSON : disposition');
check(isset($data['i18n']['photo_of'], $data['i18n']['interval'], $data['modeLabels']['ana-rc'], $data['i18n']['preset_rc-dubois']), 'JSON : textes du visualiseur');

same(404, App::respond(['dir' => '../'], $server, $root, $opts)->status, 'dir hors racine : 404');
same(404, App::respond(['dir' => 'inexistant'], $server, $root, $opts)->status, 'dir inconnu : 404');
same(404, App::respond(['thumb' => '../etc/passwd'], $server, $root, $opts)->status, 'thumb hors racine : 404');
same(404, App::respond(['thumb' => 'notes.txt'], $server, $root, $opts)->status, 'thumb non image : 404');
same(405, App::respond([], ['REQUEST_METHOD' => 'PUT'] + $server, $root, $opts)->status, 'PUT : 405');
same(404, App::respond([], ['REQUEST_METHOD' => 'POST'] + $server, $root, $opts, '')->status, 'POST sans route : 404');
same(500, App::respond([], $server, $root . '/inexistant', $opts)->status, 'racine invalide : 500');

$r = App::respond(['asset' => 'viewer.js'], $server, $root, $opts);
same(200, $r->status, 'asset viewer.js');
check(str_starts_with($r->headers['Content-Type'], 'application/javascript'), 'asset : type MIME');
same(404, App::respond(['asset' => '../src/App.php'], $server, $root, $opts)->status, 'asset hors liste : 404');
same(404, App::respond(['asset' => 'stereo-layout.js/../../composer.json'], $server, $root, $opts)->status, 'asset : traversée refusée');
same(200, App::respond(['asset' => 'world/9-2.js'], $server, $root, $opts)->status, 'tuile de carte : servie');
same(404, App::respond(['asset' => 'world/9-2.js/../../src/App.php'], $server, $root, $opts)->status, 'tuile de carte : traversée refusée');
same(404, App::respond(['asset' => 'world/99-9.js'], $server, $root, $opts)->status, 'tuile de carte absente : 404');

$r = App::respond(['thumb' => '2026/11/30/11_41_52.3D.HSBS.jpg', 'v' => '1'], $server, $root, $opts);
same(200, $r->status, 'vignette 200');
check(str_contains($r->headers['Cache-Control'], 'immutable') && $r->headers['Content-Type'] === 'image/jpeg', 'vignette : cache long + JPEG');
$again = App::respond(['thumb' => '2026/11/30/11_41_52.3D.HSBS.jpg'], ['HTTP_IF_NONE_MATCH' => $r->headers['ETag']] + $server, $root, $opts);
same(304, $again->status, 'If-None-Match -> 304');

$r = App::respond([], ['REQUEST_URI' => '/2026/11/30/11_41_53.jpg'] + $server, $root, ['passthrough' => true] + $opts);
same(null, $r, 'passthrough : le serveur interne sert lui-même l’image');
same(404, App::respond([], ['REQUEST_URI' => '/notes.txt'] + $server, $root, ['passthrough' => true] + $opts)->status, 'passthrough : URL inconnue 404');
same(200, App::respond([], ['REQUEST_URI' => '/'] + $server, $root, ['passthrough' => true] + $opts)->status, 'passthrough : racine 200');

section('Langues : en, fr, km, vi');
$ref = array_keys(Messages::for('en'));
foreach (array_keys(Messages::LANGUAGES) as $code) {
    $t = Messages::for($code);
    same([], array_merge(array_diff($ref, array_keys($t)), array_diff(array_keys($t), $ref)), "$code : toutes les clés sont traduites");
    $empty = array_filter($t, static fn ($v): bool => !is_string($v) || trim($v) === '');
    same([], array_keys($empty), "$code : aucune chaîne vide");
    same(12, count(explode('|', $t['months'])), "$code : douze mois");
    same(7, count(explode('|', $t['weekdays'])), "$code : sept jours");
    foreach (Messages::for('en') as $k => $v) {
        preg_match_all('/\{[a-z]+\}/', $v, $a);
        preg_match_all('/\{[a-z]+\}/', $t[$k], $b);
        $x = array_unique($a[0]);
        $y = array_unique($b[0]);
        sort($x);
        sort($y);
        if ($x !== $y) {
            check(false, "$code : marqueurs de « $k »");
        }
    }
}
same('en', Messages::negotiate([], []), 'défaut : anglais');
same('vi', Messages::fromAcceptLanguage('km;q=0.4, vi-VN,vi;q=0.9, en;q=0.8'), 'Accept-Language : plus haut q (vi)');
same('km', Messages::fromAcceptLanguage('de, km-KH;q=0.7, ja;q=0.9'), 'Accept-Language : première langue proposée');
same(null, Messages::fromAcceptLanguage('de, ja'), 'Accept-Language : aucune langue connue');
same('fr', Messages::negotiate([], ['HTTP_ACCEPT_LANGUAGE' => 'fr-CA,fr;q=0.9,en;q=0.5']), 'négociation par en-tête');
same('km', Messages::negotiate([], ['HTTP_ACCEPT_LANGUAGE' => 'fr', 'HTTP_COOKIE' => 'a=1; s3d_lang=km']), 'le cookie l’emporte sur l’en-tête');
same('vi', Messages::negotiate(['lang' => 'vi'], ['HTTP_COOKIE' => 's3d_lang=km']), 'le paramètre lang l’emporte sur le cookie');
same('en', Messages::negotiate(['lang' => 'xx'], ['HTTP_COOKIE' => 's3d_lang=zz']), 'langue inconnue ignorée');
same('lundi 30 novembre 2026', Messages::longDate('2026-11-30', Messages::for('fr')), 'date longue en français');
same('Monday, 30 November 2026', Messages::longDate('2026-11-30', Messages::for('en')), 'date longue en anglais');
check(str_contains((string) Messages::longDate('2026-11-30', Messages::for('km')), 'វិច្ឆិកា'), 'date longue en khmer');
check(str_contains((string) Messages::longDate('2026-11-30', Messages::for('vi')), 'Thứ Hai'), 'date longue en vietnamien');
$lo = ['cacheDir' => $cache, 'passthrough' => false];
$lb = ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/photos/index.php'];
foreach (['en' => 'Skip to content', 'fr' => 'Aller au contenu', 'km' => 'រំលងទៅមាតិកា', 'vi' => 'Chuyển đến nội dung'] as $code => $text) {
    $r = App::respond([], $lb + ['HTTP_ACCEPT_LANGUAGE' => $code], $root, $lo);
    check(str_contains($r->body, '<html lang="' . $code . '">') && str_contains($r->body, $text), "page en $code (en-tête)");
}
$r = App::respond([], $lb, $root, $lo);
check(str_contains($r->body, '<html lang="en">') && str_contains($r->body, 'id="lang-select"'), 'sans préférence : anglais et sélecteur');
check(str_contains($r->headers['Vary'] ?? '', 'Accept-Language') && !isset($r->headers['Set-Cookie']), 'Vary présent, pas de cookie sans choix');
$r = App::respond(['lang' => 'km', 'dir' => '2026/11'], $lb + ['HTTP_ACCEPT_LANGUAGE' => 'fr'], $root, $lo);
check(str_contains($r->headers['Set-Cookie'] ?? '', 's3d_lang=km') && str_contains($r->headers['Set-Cookie'], 'SameSite=Lax'), 'choix explicite : cookie');
check(str_contains($r->body, '<option value="km" lang="km" selected>') && str_contains($r->body, 'name="dir" value="2026/11"'), 'sélecteur : langue active et paramètres conservés');

section('App : noms de fichiers hostiles (XSS)');
$evil = '"><img src=x onerror=alert(1)>.jpg';
makeImage("$root/evil/$evil", 40, 20);
makeImage("$root/evil/</script><script>alert(2)</script>.png", 40, 20, 'png');
$r = App::respond(['dir' => 'evil'], $server, $root, $opts);
same(200, $r->status, 'dossier hostile servi');
check(!str_contains($r->body, '<img src=x') && !str_contains($r->body, '<script>alert'), 'aucune balise injectée dans le HTML');
check(substr_count($r->body, '</script>') === 8, 'le JSON embarqué ne peut pas fermer la balise <script>');
preg_match('#<script type="application/json" id="gallery-data">(.*?)</script>#s', $r->body, $m);
check(is_array(json_decode($m[1], true)), 'JSON embarqué valide malgré les noms hostiles');

// Mise à jour de la bibliothèque (git pull --ff-only), réservée à l'éditeur
$ut = sys_get_temp_dir() . '/s3d-upd-' . getmypid();
mkdir($ut);
$git = static fn (string $args) => shell_exec("cd " . escapeshellarg($ut) . " && git -c user.email=t@t -c user.name=t $args 2>&1");
$git('init -q --bare origin.git');
$git('clone -q origin.git work');
file_put_contents("$ut/work/a.txt", "1");
$git('-C work add -A');
$git('-C work commit -qm un');
$git('-C work push -q origin HEAD');
$git('clone -q origin.git lib');
file_put_contents("$ut/work/a.txt", "2");
$git('-C work commit -qam deux');
$git('-C work push -q origin HEAD');
$up = Stereo3DGallery\Updater::run("$ut/lib");
check($up['ok'] && file_get_contents("$ut/lib/a.txt") === '2', 'Updater : git pull récupère le dernier commit (' . $up['output'] . ')');
check(!Stereo3DGallery\Updater::run("$ut/absent")['ok'] && !Stereo3DGallery\Updater::available(''), 'Updater : dossier sans dépôt refusé');
$upPost = ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/index.php', 'HTTP_HOST' => 'galerie.test'];
same(404, App::respond(['update' => ''], $upPost, $root, $oe)->status, 'update sans libDir : introuvable');
same(403, App::respond(['update' => ''], $upPost, $root, $o + ['libDir' => "$ut/lib"])->status, 'update : visiteur refusé');
same(400, App::respond(['update' => ''], $upPost + ['HTTP_ORIGIN' => 'https://autre.test'], $root, $oe + ['libDir' => "$ut/lib"])->status, 'update : origine étrangère refusée');
file_put_contents("$ut/work/a.txt", "3");
$git('-C work commit -qam trois');
$git('-C work push -q origin HEAD');
$r = App::respond(['update' => ''], $upPost, $root, $oe + ['libDir' => "$ut/lib"]);
check($r->status === 200 && file_get_contents("$ut/lib/a.txt") === '3', 'update : l\'éditeur met à jour la bibliothèque');
check(str_contains(App::respond(['dir' => ''], ['REQUEST_METHOD' => 'GET', 'HTTP_HOST' => 'galerie.test'], $root, $oe + ['libDir' => "$ut/lib"])->body, 'action="?update"'), 'bouton de mise à jour affiché à l\'éditeur');
check(!str_contains(App::respond(['dir' => ''], ['REQUEST_METHOD' => 'GET', 'HTTP_HOST' => 'galerie.test'], $root, $o + ['libDir' => "$ut/lib"])->body, 'action="?update"'), 'bouton de mise à jour absent pour un visiteur');
removeTree($ut);

// ?viewmode= : mode d'affichage demandé par l'adresse
$vmData = static fn (array $get) => json_decode((string) preg_replace('#^.*<script type="application/json" id="gallery-data">(.*?)</script>.*$#s', '$1', App::respond($get, ['REQUEST_METHOD' => 'GET', 'HTTP_HOST' => 'galerie.test'], $root, $o)->body), true); 
$vm = static fn (array $get) => array_key_exists('viewmode', $d = $vmData($get)) ? $d['viewmode'] : 'absent';
same('ana-rc', $vm(['viewmode' => 'ana-rc']), 'viewmode=ana-rc transmis à la visionneuse');
same(null, $vm(['viewmode' => 'inconnu']), 'viewmode inconnu ignoré');
same(null, $vm(['viewmode' => ['ana-rc']]), 'viewmode non textuel ignoré');

// Content-Length : omis pour les textes (compression en aval → NS_ERROR_NET_PARTIAL_TRANSFER), gardé pour les médias
$declares = static function (int $status, string $type): bool {
    $m = new ReflectionMethod(Stereo3DGallery\Response::class, 'declaresLength');
    return $m->invoke(new Stereo3DGallery\Response($status, ['Content-Type' => $type], null, __FILE__));
};
check(!$declares(200, 'application/javascript; charset=utf-8'), 'JS : pas de Content-Length (compression en aval possible)');
check(!$declares(200, 'text/css; charset=utf-8'), 'CSS : pas de Content-Length');
check($declares(200, 'image/jpeg') && $declares(200, 'video/mp4'), 'médias : Content-Length conservé');
check($declares(206, 'video/mp4'), 'plage 206 : Content-Length conservé');


section('Liste de lecture, corbeille, audio, téléversement');
$pg = tempDir();
foreach (['2026/12/05/10_00_00.jpg', '2026/12/05/10_01_00.jpg', '2026/12/05/10_02_00.jpg'] as $f) {
    makeImage("$pg/$f", 40, 20);
}
mkdir("$pg/musique");
file_put_contents("$pg/musique/a.mp3", "ID3\x03\x00\x00\x00\x00\x00\x00" . str_repeat('x', 100));
file_put_contents("$pg/musique/b.ogg", 'OggS' . str_repeat('x', 100));
$pgal = new Gallery($pg);
$ps = new Slideshows($pg);
$c1 = $ps->save(['title' => 'Liste', 'interval' => 0, 'photos' => ['2026/12/05/10_02_00.jpg', '2026/12/05/10_00_00.jpg']], $pgal);
$v1 = $ps->load($c1['id']);
same(['2026/12/05/10_02_00.jpg', '2026/12/05/10_00_00.jpg'], $v1['photos'], 'l’ordre manuel est conservé');
same(0, $v1['interval'], 'vitesse 0 = automatique');
$add = $ps->add($c1['id'], ['2026/12/05/10_01_00.jpg', '2026/12/05/10_00_00.jpg'], $pgal);
same([1, 1], [$add['added'] ?? null, $add['skipped'] ?? null], 'ajout : doublons ignorés');
same('2026/12/05/10_01_00.jpg', end($ps->load($c1['id'])['photos']), 'ajout : à la fin de la liste');
same(['error' => 'conflict'], $ps->save(['title' => 'Liste', 'photos' => ['2026/12/05/10_00_00.jpg']], $pgal, $c1['id'], $v1['version']), 'version périmée : conflit');
$cur = $ps->load($c1['id']);
check(isset($ps->save(['title' => 'Liste', 'photos' => []], $pgal, $c1['id'], $cur['version'])['id']) && $ps->load($c1['id'])['photos'] === [], 'on peut vider un diaporama existant');
same(['error' => 'invalid'], $ps->add($c1['id'], ['../x.jpg'], $pgal), 'ajout : chemin hostile refusé');
same(['error' => 'not_found'], $ps->add('inconnu', ['2026/12/05/10_00_00.jpg'], $pgal), 'ajout à un inconnu');

$tr = Trash::move($pgal, ['2026/12/05/10_00_00.jpg', 'absent.jpg', '../x.jpg', '2026/12/05/10_00_00.jpg']);
same(['2026/12/05/10_00_00.jpg'], $tr['moved'], 'corbeille : fichier déplacé');
same(3, count($tr['failed']), 'corbeille : absent, hostile et doublon refusés');
check(!is_file("$pg/2026/12/05/10_00_00.jpg") && is_file("$pg/.trash/2026/12/05/10_00_00.jpg"), 'corbeille : le fichier est dans .trash, chemin conservé');
makeImage("$pg/2026/12/05/10_00_00.jpg", 40, 20);
Trash::move($pgal, ['2026/12/05/10_00_00.jpg']);
check(is_file("$pg/.trash/2026/12/05/10_00_00 (2).jpg"), 'corbeille : jamais d’écrasement');
same(0, count($pgal->listing('.trash') ?? []), 'corbeille : dossier caché non servi');

$m3u = $ps->playlistFile($c1['id']);
same(['error' => 'invalid'], AudioList::write($m3u, ['/etc/passwd'], $pgal), 'audio : chemin hors galerie refusé');
same(['error' => 'invalid'], AudioList::write($m3u, ['2026/12/05/10_01_00.jpg'], $pgal), 'audio : une image n’est pas un son');
$w = AudioList::write($m3u, ['musique/a.mp3', 'musique/b.ogg'], $pgal);
same(['musique/a.mp3', 'musique/b.ogg'], $w['entries'] ?? null, 'audio : playlist écrite (relative au .m3u)');
$w = AudioList::write($m3u, ['musique/b.ogg', 'musique/a.mp3'], $pgal);
same(['musique/b.ogg', 'musique/a.mp3'], AudioList::read($m3u), 'audio : ordre modifié');
file_put_contents($m3u, "#EXTM3U\nhttps://exemple.test/x.mp3\nmusique/a.mp3\n");
$w = AudioList::write($m3u, ['musique/a.mp3', 'https://exemple.test/x.mp3'], $pgal);
same(['musique/a.mp3', 'https://exemple.test/x.mp3'], $w['entries'] ?? null, 'audio : une adresse déjà présente est conservée');
same(['error' => 'invalid'], AudioList::write($m3u, ['https://autre.test/y.mp3'], $pgal), 'audio : nouvelle adresse externe refusée');
check(in_array('musique/a.mp3', $pgal->audioFiles(), true) && !in_array('.trash/x', $pgal->audioFiles(), true), 'bibliothèque : fichiers son de la galerie');

$tmp = tempnam(sys_get_temp_dir(), 'up');
file_put_contents($tmp, 'ID3' . str_repeat('x', 50));
$up = AudioUpload::store($pgal, $tmp, 'Ma Chanson (live).MP3');
same('audio/ma-chanson-live.mp3', $up['path'] ?? null, 'téléversement : nom nettoyé, rangé dans audio/');
file_put_contents($tmp, 'ID3' . str_repeat('x', 50));
same('audio/ma-chanson-live-2.mp3', AudioUpload::store($pgal, $tmp, 'Ma Chanson (live).MP3')['path'] ?? null, 'téléversement : jamais d’écrasement');
file_put_contents($tmp, '<?php echo 1;');
same(['error' => 'invalid'], AudioUpload::store($pgal, $tmp, 'x.mp3'), 'téléversement : signature incorrecte refusée');
file_put_contents($tmp, 'ID3' . str_repeat('x', 50));
same(['error' => 'invalid'], AudioUpload::store($pgal, $tmp, 'x.php'), 'téléversement : extension non son refusée');
same(['error' => 'too_large'], AudioUpload::store($pgal, $tmp, 'x.mp3', 10), 'téléversement : trop gros');
unlink($tmp);

// API HTTP
$pgo = ['passthrough' => false, 'cacheDir' => "$pg/.cache", 'editor' => true];
$ppost = ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/index.php', 'CONTENT_TYPE' => 'application/json', 'HTTP_X_STEREO3D' => '1', 'HTTP_HOST' => 'galerie.test'];
$mk = static fn (string $api, array $body, array $opts = []) => App::respond(['api' => $api], $ppost, $pg, $opts + $pgo, json_encode($body));
same(200, $mk('ping', [])->status, 'API ping : l’éditeur est reconnu');
same(403, $mk('ping', [], ['editor' => false])->status, 'API ping : visiteur refusé');
$r = $mk('create', ['title' => 'Via create', 'photos' => ['2026/12/05/10_01_00.jpg', '2026/12/05/10_02_00.jpg']]);
$created = json_decode((string) $r->body, true);
same([200, 'via-create'], [$r->status, $created['id'] ?? null], 'API create');
same(403, $mk('create', ['title' => 'x', 'photos' => ['2026/12/05/10_01_00.jpg']], ['editor' => false])->status, 'API create : visiteur refusé');
$r = $mk('duplicate', ['id' => 'via-create', 'title' => 'Via create (copie)']);
$dj = json_decode((string) $r->body, true);
same([200, 'via-create-copie'], [$r->status, $dj['id'] ?? null], 'API duplicate : nouvelle liste');
same($ps->load('via-create')['photos'], $ps->load('via-create-copie')['photos'] ?? null, 'duplicate : mêmes photos, dans le même ordre');
same(404, $mk('duplicate', ['id' => 'inconnu', 'title' => 'x'])->status, 'duplicate : inconnu = 404');
same(403, $mk('duplicate', ['id' => 'via-create', 'title' => 'x'], ['editor' => false])->status, 'duplicate : visiteur refusé');
same(true, $ps->load('via-create')['loop'], 'lecture en boucle par défaut');
$nl = json_decode((string) $mk('create', ['title' => 'Sans boucle', 'loop' => false, 'photos' => ['2026/12/05/10_01_00.jpg']])->body, true);
same(false, $ps->load($nl['id'])['loop'], 'loop=false enregistré');
$nd = json_decode((string) $mk('duplicate', ['id' => $nl['id'], 'title' => 'Sans boucle (copie)'])->body, true);
same(false, $ps->load($nd['id'])['loop'], 'duplicate : conserve l’arrêt en fin de lecture');
$r = $mk('add', ['id' => 'via-create', 'paths' => ['2026/12/05/10_01_00.jpg']]);
same([200, 0, 1], [$r->status, json_decode((string) $r->body, true)['added'] ?? null, json_decode((string) $r->body, true)['skipped'] ?? null], 'API add : doublon ignoré');
// Messages et changements de lieu dans un diaporama
$msg = ['type' => 'message', 'title' => 'Jour 2', 'text' => "Départ à l'aube\nvers Rome", 'seconds' => 7, 'bg' => 'light'];
$plc = ['type' => 'place', 'from' => ['name' => 'Lyon', 'lat' => 45.764, 'lon' => 4.8357], 'to' => ['name' => 'Rome', 'lat' => 41.9028, 'lon' => 12.4964], 'seconds' => 9, 'caption' => 'Train de nuit'];
$r = $mk('create', ['title' => 'Avec éléments', 'photos' => ['2026/12/05/10_01_00.jpg', $msg, $plc, '2026/12/05/10_01_00.jpg', ['type' => 'message', 'title' => 'Fin', 'text' => '']]]);
$withItems = json_decode((string) $r->body, true);
same(200, $r->status, 'diaporama avec message et lieu : créé');
$loaded = $ps->load($withItems['id'] ?? 'x');
same(['2026/12/05/10_01_00.jpg', $msg, $plc, ['type' => 'message', 'title' => 'Fin', 'text' => '', 'seconds' => 6, 'bg' => 'dark']], $loaded['photos'] ?? null, 'éléments conservés dans l’ordre (valeurs par défaut, doublon de photo ignoré)');
same(1, $ps->all()[array_search($withItems['id'], array_column($ps->all(), 'id'), true)]['count'], 'compte du diaporama : photos seulement');
foreach ([
    'message vide' => ['type' => 'message', 'title' => '', 'text' => ''],
    'durée hors limites' => ['type' => 'message', 'title' => 'x', 'seconds' => 500],
    'fond inconnu' => ['type' => 'message', 'title' => 'x', 'bg' => 'rouge'],
    'latitude hors limites' => ['type' => 'place', 'from' => ['name' => 'A', 'lat' => 91, 'lon' => 0], 'to' => ['name' => 'B', 'lat' => 0, 'lon' => 0]],
    'lieu sans nom' => ['type' => 'place', 'from' => ['name' => '', 'lat' => 1, 'lon' => 0], 'to' => ['name' => 'B', 'lat' => 0, 'lon' => 0]],
    'légende trop longue' => ['type' => 'place', 'from' => ['name' => 'A', 'lat' => 1, 'lon' => 0], 'to' => ['name' => 'B', 'lat' => 0, 'lon' => 0], 'caption' => str_repeat('x', 200)],
    'type inconnu' => ['type' => 'script', 'title' => 'x'],
] as $label => $bad) {
    same(400, $mk('create', ['title' => 'Mauvais', 'photos' => ['2026/12/05/10_01_00.jpg', $bad]])->status, "élément refusé : $label");
}
same(422, $mk('create', ['title' => 'Que des messages', 'photos' => [$msg]])->status, 'pas de diaporama sans aucune photo');
$page = App::respond(['show' => $withItems['id']], ['REQUEST_METHOD' => 'GET', 'HTTP_HOST' => 'galerie.test', 'REQUEST_URI' => '/'], $pg, $pgo);
preg_match('#<script type="application/json" id="gallery-data">(.*?)</script>#s', (string) $page->body, $pm2);
$pd2 = json_decode(html_entity_decode($pm2[1] ?? '{}'), true) ?: [];
same(['image', 'message', 'place'], array_slice(array_column($pd2['photos'] ?? [], 'kind'), 0, 3), 'page du diaporama : éléments mêlés aux photos, dans l’ordre');
same(['Lyon → Rome', 'Jour 2'], [$pd2['photos'][2]['title'] ?? null, $pd2['photos'][1]['title'] ?? null], 'page du diaporama : titres des éléments');
check(isset($pd2['photos'][0]['ts']) && $pd2['photos'][0]['ts'] === mktime(10, 1, 0, 12, 5, 2026), 'chaque photo porte son instant de prise de vue (« ts »)');
same(1, substr_count((string) $page->body, 'class="thumb'), 'page du diaporama : pas de vignette pour les éléments spéciaux');
$ad = $mk('add', ['id' => $withItems['id'], 'paths' => ['2026/12/05/10_02_00.jpg']]);
same(['2026/12/05/10_01_00.jpg', $msg, $plc], array_slice($ps->load($withItems['id'])['photos'], 0, 3), 'ajout de photos : les éléments restent en place');
// recherche d'un lieu (réseau simulé)
$fakeNet = static fn (string $url): ?string => str_contains($url, 'q=Lyon') ? json_encode([['name' => 'Lyon', 'display_name' => 'Lyon, Rhône, France', 'lat' => '45.7578', 'lon' => '4.8320']]) : null;
$r = $mk('geocode', ['q' => 'Lyon'], ['geocoder' => $fakeNet]);
same([200, 'Lyon', 45.7578, 4.832], [$r->status, json_decode((string) $r->body, true)['places'][0]['name'] ?? null, json_decode((string) $r->body, true)['places'][0]['lat'] ?? null, json_decode((string) $r->body, true)['places'][0]['lon'] ?? null], 'API geocode : lieu trouvé');
same(502, $mk('geocode', ['q' => 'Inconnu'], ['geocoder' => $fakeNet])->status, 'API geocode : service indisponible = 502');
same(400, $mk('geocode', ['q' => '  '], ['geocoder' => $fakeNet])->status, 'API geocode : requête vide refusée');
same(403, $mk('geocode', ['q' => 'Lyon'], ['geocoder' => $fakeNet, 'editor' => false])->status, 'API geocode : visiteur refusé');
$r = $mk('save', ['id' => 'via-create', 'version' => 'perime', 'title' => 'Via create', 'photos' => ['2026/12/05/10_01_00.jpg']]);
same(409, $r->status, 'API save : conflit 409');
$r = $mk('audio-save', ['id' => 'via-create', 'entries' => ['musique/a.mp3']]);
same([200, 'a.mp3'], [$r->status, json_decode((string) $r->body, true)['tracks'][0]['name'] ?? null], 'API audio-save');
same(400, $mk('audio-save', ['id' => 'via-create', 'entries' => ['../../x.mp3']])->status, 'API audio-save : chemin hostile');
$page = App::respond(['show' => 'via-create'], ['REQUEST_METHOD' => 'GET', 'HTTP_HOST' => 'galerie.test', 'REQUEST_URI' => '/'], $pg, $pgo);
preg_match('#<script type="application/json" id="gallery-data">(.*?)</script>#s', (string) $page->body, $pm);
$pd = json_decode(html_entity_decode($pm[1] ?? '{}'), true) ?: [];
same(['a.mp3'], array_map(static fn ($x) => $x['name'], $pd['audio']['tracks'] ?? []), 'page ?show= : playlist audio décrite pour l’éditeur');
check(in_array('musique/a.mp3', $pd['audio']['library'] ?? [], true) && in_array('musique/b.ogg', $pd['audio']['library'] ?? [], true), 'page ?show= : bibliothèque audio');
$r = $mk('files-delete', ['paths' => ['2026/12/05/10_02_00.jpg', 'nope.jpg']]);
$j = json_decode((string) $r->body, true);
same([200, ['2026/12/05/10_02_00.jpg'], 1], [$r->status, $j['moved'] ?? null, count($j['failed'] ?? [])], 'API files-delete : résultat fichier par fichier');
same(403, $mk('files-delete', ['paths' => ['2026/12/05/10_01_00.jpg']], ['editor' => false])->status, 'API files-delete : visiteur refusé');
$pgOk = ['HTTP_X_STEREO3D' => '1', 'HTTP_HOST' => 'galerie.test', 'REQUEST_METHOD' => 'POST'];
$ut = tempnam(sys_get_temp_dir(), 'up');
file_put_contents($ut, 'OggS' . str_repeat('x', 50));
$r = App::respond(['api' => 'upload'], $pgOk + ['S3D_UPLOAD' => $ut, 'HTTP_X_FILENAME' => rawurlencode('Été.ogg')], $pg, $pgo, '');
same([200, 'audio/ete.ogg'], [$r->status, json_decode((string) $r->body, true)['path'] ?? null], 'API upload');
file_put_contents($ut, 'OggS' . str_repeat('x', 50));
same(403, App::respond(['api' => 'upload'], $pgOk + ['S3D_UPLOAD' => $ut, 'HTTP_X_FILENAME' => 'x.ogg'], $pg, ['editor' => false] + $pgo, '')->status, 'API upload : visiteur refusé');
same(400, App::respond(['api' => 'upload'], $pgOk + ['S3D_UPLOAD' => $ut, 'HTTP_X_FILENAME' => 'x.ogg', 'HTTP_ORIGIN' => 'https://pirate.test'], $pg, $pgo, '')->status, 'API upload : origine étrangère refusée');
@unlink($ut);

// Import d'une photo ou d'une vidéo dans la bibliothèque (AAAA/MM/JJ/HH_MM_SS, même logique que dcim-import)
$upMedia = static function (string $content, string $name, array $headers = [], array $opts = []) use ($pg, $pgo, $pgOk): array {
    $tmp = tempnam(sys_get_temp_dir(), 'um');
    file_put_contents($tmp, $content);
    $server = $pgOk + ['S3D_UPLOAD' => $tmp, 'HTTP_X_FILENAME' => rawurlencode($name)] + $headers;
    $r = App::respond(['api' => 'upload-media'], $server, $pg, $opts + $pgo, '');
    @unlink($tmp);
    return [$r->status, json_decode((string) $r->body, true) ?: []];
};
$gd = imagecreatetruecolor(8, 6);
ob_start();
imagejpeg($gd);
$jpeg = (string) ob_get_clean();
ob_start();
imagepng($gd);
$png = (string) ob_get_clean();
[$st, $j] = $upMedia($jpeg, 'montage.jpg', ['HTTP_X_TAKEN' => '2026-12-20T14:03:10']);
same([200, '2026/12/20/14_03_10.jpg', 'given', 'image'], [$st, $j['path'] ?? null, $j['source'] ?? null, $j['photo']['kind'] ?? null], 'import : date saisie → AAAA/MM/JJ/HH_MM_SS.ext');
check(is_file($pg . '/2026/12/20/14_03_10.jpg'), 'import : fichier rangé dans la bibliothèque');
[$st, $j] = $upMedia($jpeg, 'autre.jpg', ['HTTP_X_TAKEN' => '2026-12-20T14:03:10']);
same('2026/12/20/14_03_10_1.jpg', $j['path'] ?? null, 'import : même seconde → compteur _1, rien n’est écrasé');
[$st, $j] = $upMedia($jpeg, 'x.jpg', ['HTTP_X_TAKEN' => '2026-12-20T14:03:10', 'HTTP_X_LAYOUT' => 'hsbs']);
same(['2026/12/20/14_03_10.3D.HSBS.jpg', true], [$j['path'] ?? null, $j['photo']['stereo'] ?? null], 'import : disposition 3D → suffixe .3D.HSBS');
[$st, $j] = $upMedia($jpeg, 'montage.3D.HTAB.jpg', ['HTTP_X_TAKEN' => '2026-12-20T14:03:11']);
same('2026/12/20/14_03_11.3D.HTAB.jpg', $j['path'] ?? null, 'import : disposition « auto » lue dans le nom du fichier');
$exif = static function (string $jpeg, string $when): string { // JPEG + segment EXIF minimal (DateTimeOriginal)
    $text = $when . "\0";
    $tiff = "II*\0" . pack('V', 8) . pack('v', 1) . pack('vvVV', 0x8769, 4, 1, 26) . pack('V', 0)
        . pack('v', 1) . pack('vvVV', 0x9003, 2, 20, 44) . pack('V', 0) . $text;
    $body = "Exif\0\0" . $tiff;
    return substr($jpeg, 0, 2) . "\xFF\xE1" . pack('n', strlen($body) + 2) . $body . substr($jpeg, 2);
};
[$st, $j] = $upMedia($exif($jpeg, '2025:07:04 09:08:07'), 'IMG_0001.jpg');
same(['2025/07/04/09_08_07.jpg', 'metadata'], [$j['path'] ?? null, $j['source'] ?? null], 'import : sans date saisie, date lue dans l’EXIF');
[$st, $j] = $upMedia($png, 'capture.png', ['HTTP_X_FALLBACK_TAKEN' => '2024-01-02T03:04:05']);
same(['2024/01/02/03_04_05.png', 'modified'], [$j['path'] ?? null, $j['source'] ?? null], 'import : sans métadonnée, date de modification envoyée par le navigateur');
[$st, $j] = $upMedia("\0\0\0\x18ftypisom" . str_repeat("\0", 64), 'film.mp4', ['HTTP_X_TAKEN' => '2026-12-21 08:00:00']);
same([200, '2026/12/21/08_00_00.mp4', 'video'], [$st, $j['path'] ?? null, $j['photo']['kind'] ?? null], 'import : vidéo (le serveur ne lit pas l’extension seule)');
same(400, $upMedia('<?php echo 1;', 'piege.jpg', ['HTTP_X_TAKEN' => '2026-12-20T14:03:10'])[0], 'import : contenu qui n’est pas une image : refusé');
same(400, $upMedia($jpeg, 'script.php', ['HTTP_X_TAKEN' => '2026-12-20T14:03:10'])[0], 'import : extension inconnue : refusée');
same(400, $upMedia($jpeg, 'x.jpg', ['HTTP_X_LAYOUT' => '../x'])[0], 'import : disposition inconnue : refusée');
same(413, $upMedia($jpeg, 'x.jpg', [], ['mediaMaxBytes' => 10])[0], 'import : fichier trop gros : 413');
same(403, $upMedia($jpeg, 'x.jpg', [], ['editor' => false])[0], 'import : visiteur refusé');
same(400, $upMedia($jpeg, 'x.jpg', ['HTTP_ORIGIN' => 'https://pirate.test'])[0], 'import : origine étrangère refusée');
same(['2026-12-20 14:03:10', null], [\Stereo3DGallery\MediaUpload::parseLocal('2026-12-20T14:03:10')?->format('Y-m-d H:i:s'), \Stereo3DGallery\MediaUpload::parseLocal('2026-02-30T14:03:10')?->format('Y')], 'import : date saisie validée');

removeTree($pg);

section('Descriptions (XMP à côté du fichier)');
$cg = tempDir();
mkdir("$cg/2026/12/08", 0775, true);
makeImage("$cg/2026/12/08/15_58_48.3D.HSBS.jpg", 40, 20);
makeImage("$cg/2026/12/08/16_00_00.jpg", 40, 20);
$cgal = new Gallery($cg);
$abs = (string) $cgal->file('2026/12/08/15_58_48.3D.HSBS.jpg');
same(null, Captions::read($abs), 'aucune description au départ');
same(['caption' => 'Coucher de soleil sur le <b>lac</b>'], Captions::write($abs, "  Coucher de soleil\n sur le <b>lac</b>  "), 'écriture : espaces et sauts de ligne normalisés');
check(is_file("$abs.xmp") && str_contains((string) file_get_contents("$abs.xmp"), 'dc:description'), 'sidecar « fichier.jpg.xmp » créé');
same('Coucher de soleil sur le <b>lac</b>', Captions::read($abs), 'relecture : le texte est conservé tel quel (échappé dans le fichier XML)');
Captions::write($abs, 'Café & "crème" <ok>');
same('Café & "crème" <ok>', Captions::read($abs), 'caractères spéciaux XML');
check(simplexml_load_string((string) file_get_contents("$abs.xmp")) !== false || str_contains((string) file_get_contents("$abs.xmp"), '&amp;'), 'sidecar : XML bien formé');
same(500, mb_strlen((string) Captions::write($abs, str_repeat('é', 800))['caption']), 'longueur limitée à 500 caractères');
// sidecar d'un autre logiciel : on conserve ses propriétés
file_put_contents("$abs.xmp", '<x:xmpmeta xmlns:x="adobe:ns:meta/"><rdf:RDF xmlns:rdf="http://www.w3.org/1999/02/22-rdf-syntax-ns#"><rdf:Description rdf:about="" xmlns:xmp="http://ns.adobe.com/xap/1.0/"><xmp:Rating>4</xmp:Rating></rdf:Description></rdf:RDF></x:xmpmeta>');
Captions::write($abs, 'Ajoutée');
$x = (string) file_get_contents("$abs.xmp");
check(str_contains($x, '<xmp:Rating>4</xmp:Rating>') && str_contains($x, 'xmlns:dc=') && Captions::read($abs) === 'Ajoutée', 'sidecar existant : propriétés conservées, description ajoutée');
Captions::write($abs, 'Modifiée');
same('Modifiée', Captions::read($abs), 'modification');
Captions::write($abs, '');
check(is_file("$abs.xmp") && Captions::read($abs) === null && str_contains((string) file_get_contents("$abs.xmp"), 'xmp:Rating'), 'effacement : description retirée, le reste du sidecar conservé');
unlink("$abs.xmp");
Captions::write($abs, 'Seule');
Captions::write($abs, '');
check(!is_file("$abs.xmp"), 'effacement : un sidecar devenu vide est supprimé');
file_put_contents("$abs.xmp", 'pas du xmp');
same(['error' => 'invalid'], Captions::write($abs, 'x'), 'sidecar illisible : jamais écrasé');
unlink("$abs.xmp");
// description intégrée au fichier (paquet XMP)
file_put_contents($abs, (string) file_get_contents($abs) . '<x:xmpmeta xmlns:x="adobe:ns:meta/"><rdf:RDF xmlns:rdf="r"><rdf:Description xmlns:dc="d"><dc:description><rdf:Alt><rdf:li xml:lang="fr">Intégrée</rdf:li><rdf:li xml:lang="x-default">Par défaut</rdf:li></rdf:Alt></dc:description></rdf:Description></rdf:RDF></x:xmpmeta>');
same('Par défaut', Captions::read($abs), 'description intégrée lue (x-default prioritaire)');
Captions::write($abs, 'Sidecar');
same('Sidecar', Captions::read($abs), 'le sidecar a priorité sur la description intégrée');
unlink("$abs.xmp");
$cache = "$cg/.cache";
mkdir($cache);
$lp = $cgal->listing('2026/12/08')['photos'];
$got = Captions::forPhotos($lp, $cache);
same(['2026/12/08/15_58_48.3D.HSBS.jpg' => 'Par défaut'], $got, 'forPhotos : seules les photos décrites');
check(is_file("$cache/captions.json"), 'cache des descriptions écrit');
Captions::write($abs, 'Nouvelle');
same('Nouvelle', Captions::forPhotos($lp, $cache)['2026/12/08/15_58_48.3D.HSBS.jpg'] ?? null, 'cache : invalidé par la modification du sidecar');
same('Nouvelle · 8 décembre 2026, 15:58:48 · 3D', $lp[0]->alt(null, 'Nouvelle'), 'texte alternatif : description, puis date et 3D');
// API
$co = ['passthrough' => false, 'cacheDir' => $cache, 'editor' => true];
$cpost = ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/index.php', 'CONTENT_TYPE' => 'application/json', 'HTTP_X_STEREO3D' => '1', 'HTTP_HOST' => 'galerie.test'];
$ck = static fn (array $b, array $opts = []) => App::respond(['api' => 'caption'], $cpost, $cg, $opts + $co, json_encode($b));
$r = $ck(['path' => '2026/12/08/16_00_00.jpg', 'text' => 'Via API']);
same([200, 'Via API'], [$r->status, json_decode((string) $r->body, true)['caption'] ?? null], 'API caption');
check(is_file("$cg/2026/12/08/16_00_00.jpg.xmp"), 'API caption : sidecar écrit');
same(403, $ck(['path' => '2026/12/08/16_00_00.jpg', 'text' => 'x'], ['editor' => false])->status, 'API caption : visiteur refusé');
same(400, $ck(['path' => '../x.jpg', 'text' => 'x'])->status, 'API caption : chemin hostile refusé');
same(400, $ck(['path' => 'absent.jpg', 'text' => 'x'])->status, 'API caption : fichier inconnu');
$page = App::respond(['dir' => '2026/12/08'], ['REQUEST_METHOD' => 'GET', 'HTTP_HOST' => 'galerie.test', 'REQUEST_URI' => '/'], $cg, $co);
check(str_contains($page->body, 'alt="Via API · 8 December 2026, 16:00:00"') || str_contains($page->body, 'alt="Via API · 8 décembre 2026, 16:00:00"'), 'page : la description devient le texte alternatif des vignettes');
Trash::move($cgal, ['2026/12/08/16_00_00.jpg']);
check(is_file("$cg/.trash/2026/12/08/16_00_00.jpg.xmp") && !is_file("$cg/2026/12/08/16_00_00.jpg.xmp"), 'corbeille : le sidecar suit le fichier');
removeTree($cg);

section('Navigation par date (précédent / suivant)');
$ng = tempDir();
foreach (['2025/12/31/10_00_00.jpg', '2026/01/02/10_00_00.jpg', '2026/01/05/10_00_00.jpg', '2026/03/10/10_00_00.jpg'] as $f) {
    mkdir(dirname("$ng/$f"), 0775, true);
    makeImage("$ng/$f", 20, 10);
}
mkdir("$ng/2026/01/03", 0775, true); // jour vide : ignoré
mkdir("$ng/2026/01/04", 0775, true);
file_put_contents("$ng/2026/01/04/notes.txt", 'pas un média');
$ngal = new Gallery($ng);
same(['level' => 'day', 'prev' => '2025/12/31', 'next' => '2026/01/05'], $ngal->adjacent('2026/01/02'), 'jour : voisins qui ont des photos');
same(['level' => 'day', 'prev' => '2026/01/02', 'next' => '2026/03/10'], $ngal->adjacent('2026/01/05'), 'jour : saute les jours vides et change de mois');
same(['level' => 'day', 'prev' => '2026/03/10', 'next' => null], $ngal->adjacent('2026/03/11'), 'jour sans dossier : le plus proche avant, rien après');
same(['level' => 'month', 'prev' => '2025/12', 'next' => '2026/03'], $ngal->adjacent('2026/01'), 'mois : voisins');
same(['level' => 'year', 'prev' => '2025', 'next' => null], $ngal->adjacent('2026'), 'année : voisins');
same(null, $ngal->adjacent('2026/13'), 'mois invalide');
same(null, $ngal->adjacent('2026/02/30'), 'jour invalide');
same(null, $ngal->adjacent('vacances'), 'dossier non daté : pas de navigation');
$nv = App::respond(['dir' => '2026/01/02'], ['REQUEST_METHOD' => 'GET', 'HTTP_HOST' => 'galerie.test', 'REQUEST_URI' => '/'], $ng, ['passthrough' => false, 'cacheDir' => "$ng/.cache"]);
check(str_contains($nv->body, 'class="btn datenav__prev"') && str_contains($nv->body, 'href="?dir=2025/12/31"') && str_contains($nv->body, 'href="?dir=2026/01/05"') && str_contains($nv->body, 'datenav__next'), 'page : boutons précédent / suivant vers les jours voisins');
$nv2 = App::respond(['dir' => '2026/03/10'], ['REQUEST_METHOD' => 'GET', 'HTTP_HOST' => 'galerie.test', 'REQUEST_URI' => '/'], $ng, ['passthrough' => false, 'cacheDir' => "$ng/.cache"]);
check(str_contains($nv2->body, 'datenav__prev') && !str_contains($nv2->body, 'datenav__next'), 'page : pas de bouton « suivant » sur le dernier jour');
check(!str_contains(App::respond([], ['REQUEST_METHOD' => 'GET', 'HTTP_HOST' => 'galerie.test', 'REQUEST_URI' => '/'], $ng, ['passthrough' => false, 'cacheDir' => "$ng/.cache"])->body, 'datenav'), 'racine : pas de navigation par date');
removeTree($ng);

section('Profils de dimensions : vignettes et vues');
$pn = ImageProfiles::normalize(['thumb' => ['width' => 99999, 'height' => 1, 'quality' => '70'], 'view' => 'x']);
same([1024, 96, 70], [$pn['thumb']['width'], $pn['thumb']['height'], $pn['thumb']['quality']], 'profils : valeurs ramenées dans les bornes');
same(ImageProfiles::DEFAULTS['view'], $pn['view'], 'profils : donnée invalide = valeurs par défaut');
same(ImageProfiles::DEFAULTS, ImageProfiles::normalize(null), 'profils : défauts');
$pd = tempDir();
$ip = new ImageProfiles($pd);
same(['ok' => true], $ip->save(['view' => ['width' => 1600, 'height' => 900, 'quality' => 70]]), 'profils : enregistrement');
same([1600, 900, 70], array_values((new ImageProfiles($pd))->get()['view']), 'profils : relus depuis le disque');
same(480, (new ImageProfiles($pd))->get()['thumb']['width'], 'profils : le profil non touché reste par défaut');
same(['error' => 'invalid'], $ip->save('x'), 'profils : enregistrement invalide refusé');

$vcache = tempDir();
$vroot = tempDir();
makeImage("$vroot/2026/12/01/10_00_00.jpg", 3000, 2000);
makeImage("$vroot/2026/12/01/10_01_00.jpg", 800, 600);
$vt = new Thumbnailer($vcache, 1200, 1200, 75);
$vp = $vt->view("$vroot/2026/12/01/10_00_00.jpg");
$vi = $vp === null ? false : getimagesize($vp);
same([1200, 800], $vi ? [$vi[0], $vi[1]] : null, 'vue : photo entière ramenée dans la boîte, rapport conservé');
same(null, $vt->view("$vroot/2026/12/01/10_01_00.jpg"), 'vue : jamais d’agrandissement, l’original est servi');
same($vp, $vt->view("$vroot/2026/12/01/10_00_00.jpg"), 'vue : deuxième appel = fichier en cache');
$vo = ['passthrough' => false, 'cacheDir' => $vcache];
$vget = App::respond(['view' => '2026/12/01/10_00_00.jpg'], ['REQUEST_METHOD' => 'GET'], $vroot, $vo);
same([200, 'image/jpeg'], [$vget->status, $vget->headers['Content-Type'] ?? null], 'route ?view= : JPEG');
$vsmall = App::respond(['view' => '2026/12/01/10_01_00.jpg'], ['REQUEST_METHOD' => 'GET'], $vroot, $vo);
same('image/jpeg', $vsmall->headers['Content-Type'] ?? null, 'route ?view= : petite image servie telle quelle');
same(404, App::respond(['view' => '../etc/passwd'], ['REQUEST_METHOD' => 'GET'], $vroot, $vo)->status, 'route ?view= : chemin hostile = 404');
same(404, App::respond(['view' => 'nexiste/pas.jpg'], ['REQUEST_METHOD' => 'GET'], $vroot, $vo)->status, 'route ?view= : inconnu = 404');
// aucune dimension n'est acceptée de l'extérieur : « w » et « width » ne changent rien
$wide = App::respond(['view' => '2026/12/01/10_00_00.jpg', 'w' => '50', 'width' => '50', 'size' => '50'], ['REQUEST_METHOD' => 'GET'], $vroot, $vo);
$wf = getimagesize($wide->file ?? '');
same(2160, $wf ? $wf[0] : null, 'route ?view= : taille imposée par le profil, jamais par la requête');
$before = glob("$vcache/*/*.jpg") ?: [];
for ($k = 1; $k <= 8; $k++) {
    App::respond(['view' => '2026/12/01/10_00_00.jpg', 'w' => (string) (100 * $k)], ['REQUEST_METHOD' => 'GET'], $vroot, $vo);
}
same(count($before), count(glob("$vcache/*/*.jpg") ?: []), 'anti-DoS : des tailles variées ne multiplient pas les fichiers en cache');
check(Thumbnailer::purge($vcache) >= 1 && (glob("$vcache/*/*.jpg") ?: []) === [], 'purge du cache');
$cap = Thumbnailer::capabilities();
check(array_keys($cap) === ['gd', 'jpeg', 'png', 'webp', 'avif', 'ffmpeg'], 'capacités du serveur listées');
removeTree($pd);
removeTree($vcache);
removeTree($vroot);

removeTree($root);
removeTree($outside);
removeTree($cache);

echo "\n" . ($count - count($failures)) . "/$count vérifications réussies\n";
exit($failures === [] ? 0 : 1);
