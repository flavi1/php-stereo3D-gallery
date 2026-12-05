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
    private const VERSION = 'v3'; // v2 : orientation EXIF ; v3 : vidéos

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

    public function cachePath(string $file, StereoLayout $layout): string
    {
        $key = sha1(implode('|', [
            $file, (int) filemtime($file), (int) filesize($file), $layout->value,
            $this->maxWidth, $this->maxHeight, $this->quality, self::VERSION,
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
        if (!function_exists('imagecreatetruecolor')) {
            return null;
        }
        if (Gallery::isVideoName($file)) {
            $frame = $this->extractFrame($file);
            if ($frame === null) {
                return $this->placeholder($target);
            }
            $done = $this->build($frame, $layout, $target);
            @unlink($frame);
            return $done ?? $this->placeholder($target);
        }
        if (strtolower(pathinfo($file, PATHINFO_EXTENSION)) === 'avif' && !function_exists('imagecreatefromavif')) {
            // GD sans AVIF : ffmpeg décode l'image (le plus souvent absent de GD, présent sur les serveurs avec ffmpeg)
            $frame = $this->extractFrame($file, ['0']);
            if ($frame === null) {
                return $this->placeholder($target);
            }
            $done = $this->build($frame, $layout, $target);
            @unlink($frame);
            return $done ?? $this->placeholder($target);
        }
        return $this->build($file, $layout, $target);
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
    private function extractFrame(string $video, array $seeks = ['1', '0']): ?string
    {
        $ffmpeg = Media::binary('ffmpeg');
        if ($ffmpeg === null) {
            return null;
        }
        $tmp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 's3d-frame-' . bin2hex(random_bytes(6)) . '.jpg';
        foreach ($seeks as $seek) { // après 1 s (évite les noirs d'ouverture), sinon la première image
            $ok = Media::run([
                $ffmpeg, '-v', 'error', '-y', '-ss', $seek, '-i', $video, '-frames:v', '1',
                '-vf', 'scale=1280:-2:force_original_aspect_ratio=decrease', '-q:v', '3', $tmp,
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
