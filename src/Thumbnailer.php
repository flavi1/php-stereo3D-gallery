<?php

declare(strict_types=1);

namespace Stereo3DGallery;

/**
 * Vignettes en cache. Pour une photo stéréo, la vignette est la vue gauche, remise au bon
 * rapport d'aspect (une vue « demi-largeur » est anamorphosée dans le fichier source).
 *
 * L'orientation EXIF (photos de téléphone prises en portrait) est appliquée avant tout.
 * Pour une vidéo, la vignette est une image extraite par ffmpeg (si installé), sinon une image d'attente.
 *
 * Le nom du fichier de cache contient chemin, date de modification, taille et disposition :
 * modifier la photo invalide automatiquement sa vignette.
 */
final class Thumbnailer
{
    private const MAX_SOURCE_PIXELS = 160000000; // au-delà, on ne tente pas (mémoire)
    private const VERSION = 'v4'; // v2 : orientation EXIF ; v3 : vidéos ; v4 : JPEG progressif, vues

    public function __construct(
        private string $cacheDir,
        private int $maxWidth = 480,
        private int $maxHeight = 360,
        private int $quality = 80,
    ) {
    }

    /** @return array{0: int, 1: int} dimensions de la vignette */
    public static function targetSize(StereoLayout $layout, int $width, int $height, int $maxW = 480, int $maxH = 360): array
    {
        [, $aspect] = $layout->leftEye($width, $height);
        $w = $maxW;
        $h = (int) round($w / $aspect);
        if ($h > $maxH) {
            $h = $maxH;
            $w = (int) round($h * $aspect);
        }
        return [max(1, $w), max(1, $h)];
    }

    public function cachePath(string $file, StereoLayout $layout, string $kind = 'thumb'): string
    {
        $key = sha1(implode('|', [
            $file, (int) filemtime($file), (int) filesize($file), $layout->value,
            $this->maxWidth, $this->maxHeight, $this->quality, self::VERSION, $kind,
        ]));
        return $this->cacheDir . DIRECTORY_SEPARATOR . substr($key, 0, 2) . DIRECTORY_SEPARATOR . $key . '.jpg';
    }

    /** Retourne le chemin de la vignette (créée si besoin), ou null si GD est absent ou échoue. */
    public function ensure(string $file, StereoLayout $layout): ?string
    {
        $target = $this->cachePath($file, $layout);
        if (is_file($target)) {
            return $target;
        }
        return $this->locked($target, fn (): ?string => is_file($target) ? $target : $this->generate($file, $layout, $target));
    }

    /**
     * Une seule fabrication à la fois pour un même fichier de cache : mille visiteurs qui demandent la même vignette
     * neuve ne la fabriquent pas mille fois.
     */
    private function locked(string $target, callable $make): ?string
    {
        $dir = dirname($target);
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            return $make();
        }
        $lock = @fopen($target . '.lock', 'c');
        if ($lock === false || !flock($lock, LOCK_EX)) {
            return $make();
        }
        try {
            return $make();
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
            @unlink($target . '.lock');
        }
    }

    private function generate(string $file, StereoLayout $layout, string $target): ?string
    {
        if (!function_exists('imagecreatetruecolor')) {
            return null;
        }
        // Image d'attente déjà fabriquée : on la sert une heure avant de réessayer (ffmpeg ou GD ont pu être ajoutés).
        $waiting = $target . '.attente';
        if (is_file($waiting) && time() - (int) filemtime($waiting) < 3600) {
            return $waiting;
        }
        @unlink($waiting);
        if (Gallery::isVideoName($file)) {
            $frame = $this->extractFrame($file);
            if ($frame === null) {
                return $this->placeholder($waiting);
            }
            $done = $this->build($frame, $layout, $target);
            @unlink($frame);
            return $done ?? $this->placeholder($waiting);
        }
        if (strtolower(pathinfo($file, PATHINFO_EXTENSION)) === 'avif' && !function_exists('imagecreatefromavif')) {
            // GD sans AVIF : ffmpeg décode l'image (le plus souvent absent de GD, présent sur les serveurs avec ffmpeg)
            // Ni GD ni ffmpeg ne savent lire l'AVIF : null, la galerie sert alors l'original (le navigateur le décode).
            $frame = $this->extractFrame($file, ['0']);
            if ($frame === null) {
                return null;
            }
            $done = $this->build($frame, $layout, $target);
            @unlink($frame);
            return $done;
        }
        return $this->build($file, $layout, $target);
    }


    /** Supprime les fichiers fabriqués (vignettes, vues, images d'attente) ; renvoie leur nombre. */
    public static function purge(string $cacheDir): int
    {
        $count = 0;
        if (!is_dir($cacheDir)) {
            return 0;
        }
        foreach (@scandir($cacheDir) ?: [] as $sub) {
            if (!preg_match('/^[0-9a-f]{2}$/', $sub) || !is_dir($cacheDir . '/' . $sub)) {
                continue; // seuls les sous-dossiers de vignettes (aa/…) : jamais l'index SQLite ni les réglages
            }
            foreach (@scandir($cacheDir . '/' . $sub) ?: [] as $name) {
                if (preg_match('/^[0-9a-f]{40}\.jpg(\.attente|\.lock)?$|^\.tmp-/', $name) && @unlink($cacheDir . '/' . $sub . '/' . $name)) {
                    $count++;
                }
            }
        }
        return $count;
    }

    /** Ce que ce serveur sait faire (affiché à l'éditeur pour comprendre les vignettes manquantes). */
    public static function capabilities(): array
    {
        $gd = function_exists('imagecreatetruecolor');
        return [
            'gd' => $gd,
            'jpeg' => $gd && function_exists('imagecreatefromjpeg'),
            'png' => $gd && function_exists('imagecreatefrompng'),
            'webp' => $gd && function_exists('imagecreatefromwebp'),
            'avif' => $gd && function_exists('imagecreatefromavif'),
            'ffmpeg' => Media::binary('ffmpeg') !== null,
        ];
    }

    /** Le serveur peut-il fabriquer une vraie vignette de ce fichier ? (sinon : original ou image d'attente) */
    public static function canThumbnail(string $file): bool
    {
        $c = self::capabilities();
        if (Gallery::isVideoName($file)) {
            return $c['gd'] && $c['ffmpeg'];
        }
        return match (strtolower(pathinfo($file, PATHINFO_EXTENSION))) {
            'avif' => $c['gd'] && ($c['avif'] || $c['ffmpeg']),
            'webp' => $c['webp'],
            'png' => $c['png'],
            'gif' => $c['gd'],
            default => $c['jpeg'],
        };
    }

    /**
     * Vue pour la visionneuse : la photo ENTIÈRE (les deux vues d'une paire stéréo), ramenée dans la boîte du profil,
     * orientation EXIF appliquée, JPEG progressif, sans agrandissement. Null si la photo tient déjà dans la boîte, ou si
     * le serveur ne sait pas la lire : on sert alors l'original.
     */
    public function view(string $file): ?string
    {
        if (!function_exists('imagecreatetruecolor') || Gallery::isVideoName($file)) {
            return null;
        }
        $target = $this->cachePath($file, StereoLayout::Mono, 'view');
        if (is_file($target)) {
            return $target;
        }
        return $this->locked($target, fn (): ?string => is_file($target) ? $target : $this->makeView($file, $target));
    }

    private function makeView(string $file, string $target): ?string
    {
        $source = $file;
        $frame = null;
        if (strtolower(pathinfo($file, PATHINFO_EXTENSION)) === 'avif' && !function_exists('imagecreatefromavif')) {
            $frame = $this->extractFrame($file, ['0'], 4096);
            if ($frame === null) {
                return null;
            }
            $source = $frame;
        }
        $done = $this->buildView($source, $target);
        if ($frame !== null) {
            @unlink($frame);
        }
        return $done;
    }

    private function buildView(string $file, string $target): ?string
    {
        $info = @getimagesize($file);
        if ($info === false) {
            return null;
        }
        [$w, $h, $type] = $info;
        if ($w * $h > self::MAX_SOURCE_PIXELS) {
            return null;
        }
        $orientation = $type === IMAGETYPE_JPEG ? Exif::orientation($file) : 1;
        [$ow, $oh] = $orientation !== 1 ? Exif::orientedSize($w, $h, $orientation) : [$w, $h];
        if ($ow <= $this->maxWidth && $oh <= $this->maxHeight && $orientation === 1) {
            return null; // déjà dans la boîte : l'original convient
        }
        $this->allowMemory($w * $h * 5 + 32 * 1024 * 1024);
        $source = match ($type) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($file),
            IMAGETYPE_PNG => @imagecreatefrompng($file),
            IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($file) : false,
            19 /* IMAGETYPE_AVIF */ => function_exists('imagecreatefromavif') ? @imagecreatefromavif($file) : false,
            default => false,
        };
        if ($source === false) {
            return null;
        }
        if ($orientation !== 1) {
            $source = Exif::apply($source, $orientation);
        }
        $k = min(1.0, $this->maxWidth / $ow, $this->maxHeight / $oh);
        $tw = max(1, (int) round($ow * $k));
        $th = max(1, (int) round($oh * $k));
        $view = imagecreatetruecolor($tw, $th);
        imagefill($view, 0, 0, (int) imagecolorallocate($view, 255, 255, 255));
        imagecopyresampled($view, $source, 0, 0, 0, 0, $tw, $th, $ow, $oh);
        imagedestroy($source);
        return $this->write($view, $target);
    }

    /** Dimensions d'une vignette d'attente (16/9), pour les vidéos sans image extraite. */
    private function placeholder(string $target): ?string
    {
        [$tw, $th] = self::targetSize(StereoLayout::Mono, 1920, 1080, $this->maxWidth, $this->maxHeight);
        $im = imagecreatetruecolor($tw, $th);
        imagefill($im, 0, 0, (int) imagecolorallocate($im, 38, 42, 52));
        $cx = intdiv($tw, 2);
        $cy = intdiv($th, 2);
        $r = (int) round($th * 0.18);
        imagefilledpolygon($im, [$cx - intdiv($r, 2), $cy - $r, $cx - intdiv($r, 2), $cy + $r, $cx + $r, $cy], (int) imagecolorallocate($im, 230, 230, 230));
        return $this->write($im, $target);
    }

    /** Image extraite d'une vidéo (fichier temporaire à supprimer), ou null sans ffmpeg ou en cas d'échec. */
    private function extractFrame(string $video, array $seeks = ['1', '0'], int $width = 1280): ?string
    {
        $ffmpeg = Media::binary('ffmpeg');
        if ($ffmpeg === null) {
            return null;
        }
        $tmp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 's3d-frame-' . bin2hex(random_bytes(6)) . '.jpg';
        foreach ($seeks as $seek) { // après 1 s (évite les noirs d'ouverture), sinon la première image
            $ok = Media::run([
                $ffmpeg, '-v', 'error', '-y', '-ss', $seek, '-i', $video, '-frames:v', '1',
                '-vf', "scale=$width:-2:force_original_aspect_ratio=decrease", '-q:v', '3', $tmp,
            ], 40);
            if ($ok !== null && is_file($tmp) && filesize($tmp) > 0) {
                return $tmp;
            }
        }
        @unlink($tmp);
        return null;
    }

    private function build(string $file, StereoLayout $layout, string $target): ?string
    {
        $info = @getimagesize($file);
        if ($info === false) {
            return null;
        }
        [$w, $h, $type] = $info;
        $this->allowMemory($w * $h * 5 + 32 * 1024 * 1024);
        $source = match ($type) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($file),
            IMAGETYPE_PNG => @imagecreatefrompng($file),
            IMAGETYPE_GIF => @imagecreatefromgif($file),
            IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($file) : false,
            19 /* IMAGETYPE_AVIF */ => function_exists('imagecreatefromavif') ? @imagecreatefromavif($file) : false,
            default => false,
        };
        if ($source === false) {
            return null;
        }
        $orientation = $type === IMAGETYPE_JPEG ? Exif::orientation($file) : 1;
        if ($orientation !== 1) {
            $source = Exif::apply($source, $orientation);
            [$w, $h] = Exif::orientedSize($w, $h, $orientation);
        }
        [$rect] = $layout->leftEye($w, $h);
        [$tw, $th] = self::targetSize($layout, $w, $h, $this->maxWidth, $this->maxHeight);
        $thumb = imagecreatetruecolor($tw, $th);
        imagefill($thumb, 0, 0, (int) imagecolorallocate($thumb, 255, 255, 255));
        imagecopyresampled($thumb, $source, 0, 0, $rect[0], $rect[1], $tw, $th, $rect[2], $rect[3]);
        imagedestroy($source);
        return $this->write($thumb, $target);
    }

    /** @param \GdImage $thumb */
    private function write(\GdImage $thumb, string $target): ?string
    {
        $dir = dirname($target);
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            imagedestroy($thumb);
            return null;
        }
        $tmp = $dir . DIRECTORY_SEPARATOR . '.tmp-' . bin2hex(random_bytes(6));
        imageinterlace($thumb, true); // JPEG progressif : une image floue apparaît vite sur une connexion lente
        $ok = imagejpeg($thumb, $tmp, $this->quality);
        imagedestroy($thumb);
        if (!$ok || !@rename($tmp, $target)) {
            @unlink($tmp);
            return null;
        }
        return $target;
    }

    private function allowMemory(int $needed): void
    {
        $limit = ini_get('memory_limit');
        if ($limit === '-1' || $limit === false) {
            return;
        }
        $bytes = (int) $limit;
        $unit = strtolower(substr((string) $limit, -1));
        $bytes *= match ($unit) { 'g' => 1024 ** 3, 'm' => 1024 ** 2, 'k' => 1024, default => 1 };
        if ($bytes < $needed + memory_get_usage()) {
            @ini_set('memory_limit', (string) min($needed + memory_get_usage() + 64 * 1024 * 1024, 1024 ** 3));
        }
    }
}
