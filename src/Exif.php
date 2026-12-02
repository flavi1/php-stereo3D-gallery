<?php

declare(strict_types=1);

namespace Stereo3DGallery;

/**
 * Orientation EXIF d'une photo JPEG (appareils Android, iPhone : le capteur est toujours stocké
 * « paysage » et l'orientation réelle n'est qu'une étiquette). Lecture directe de l'en-tête, sans
 * l'extension exif de PHP : seuls les premiers octets du fichier sont lus.
 *
 * Valeurs : 1 normale, 2 miroir horizontal, 3 rotation 180°, 4 miroir vertical, 5 transposée,
 * 6 rotation 90° horaire, 7 transversale, 8 rotation 90° anti-horaire.
 */
final class Exif
{
    private const MAX_READ = 262144;

    /** @return int 1 à 8 ; 1 si la photo n'est pas un JPEG ou n'a pas d'étiquette valable */
    public static function orientation(string $file): int
    {
        $handle = @fopen($file, 'rb');
        if ($handle === false) {
            return 1;
        }
        $data = (string) fread($handle, self::MAX_READ);
        fclose($handle);
        return self::orientationFromJpeg($data);
    }

    public static function orientationFromJpeg(string $data): int
    {
        $length = strlen($data);
        if ($length < 4 || $data[0] !== "\xFF" || $data[1] !== "\xD8") {
            return 1;
        }
        $pos = 2;
        while ($pos + 4 <= $length) {
            if ($data[$pos] !== "\xFF") {
                return 1;
            }
            $marker = ord($data[$pos + 1]);
            if ($marker === 0xFF) { // octets de remplissage
                $pos++;
                continue;
            }
            if ($marker === 0xD8 || ($marker >= 0xD0 && $marker <= 0xD7) || $marker === 0x01) {
                $pos += 2;
                continue;
            }
            if ($marker === 0xDA || $marker === 0xD9) { // début des données image : plus d'en-têtes
                return 1;
            }
            $size = (ord($data[$pos + 2]) << 8) | ord($data[$pos + 3]);
            if ($size < 2) {
                return 1;
            }
            if ($marker === 0xE1 && substr($data, $pos + 4, 6) === "Exif\0\0") {
                return self::orientationFromTiff(substr($data, $pos + 10, $size - 8));
            }
            $pos += 2 + $size;
        }
        return 1;
    }

    private static function orientationFromTiff(string $tiff): int
    {
        $length = strlen($tiff);
        if ($length < 8) {
            return 1;
        }
        $big = match (substr($tiff, 0, 2)) { 'MM' => true, 'II' => false, default => null };
        if ($big === null) {
            return 1;
        }
        $u16 = static fn (int $o): int => $o + 2 > $length ? -1 : unpack($big ? 'n' : 'v', $tiff, $o)[1];
        $u32 = static fn (int $o): int => $o + 4 > $length ? -1 : unpack($big ? 'N' : 'V', $tiff, $o)[1];
        if ($u16(2) !== 42) {
            return 1;
        }
        $ifd = $u32(4);
        $count = $ifd < 0 ? -1 : $u16($ifd);
        if ($count < 1 || $count > 512) {
            return 1;
        }
        for ($i = 0; $i < $count; $i++) {
            $entry = $ifd + 2 + $i * 12;
            if ($u16($entry) === 0x0112 && $u16($entry + 2) === 3) {
                $value = $u16($entry + 8);
                return $value >= 1 && $value <= 8 ? $value : 1;
            }
        }
        return 1;
    }

    /** Dimensions telles qu'affichées, une fois l'orientation appliquée. @return array{0: int, 1: int} */
    public static function orientedSize(int $width, int $height, int $orientation): array
    {
        return $orientation >= 5 ? [$height, $width] : [$width, $height];
    }

    /**
     * Applique l'orientation à une image GD (retourne une nouvelle image, l'ancienne est libérée).
     *
     * @param \GdImage $image
     * @return \GdImage
     */
    public static function apply(\GdImage $image, int $orientation): \GdImage
    {
        $out = $image;
        switch ($orientation) {
            case 2:
                imageflip($out, IMG_FLIP_HORIZONTAL);
                break;
            case 3:
                $out = self::rotate($out, 180);
                break;
            case 4:
                imageflip($out, IMG_FLIP_VERTICAL);
                break;
            case 5: // transposée = miroir horizontal puis 90° anti-horaire
                imageflip($out, IMG_FLIP_HORIZONTAL);
                $out = self::rotate($out, 90);
                break;
            case 6:
                $out = self::rotate($out, -90);
                break;
            case 7: // transversale = transposée puis 180°
                imageflip($out, IMG_FLIP_HORIZONTAL);
                $out = self::rotate($out, 90);
                $out = self::rotate($out, 180);
                break;
            case 8:
                $out = self::rotate($out, 90);
                break;
        }
        return $out;
    }

    private static function rotate(\GdImage $image, int $angle): \GdImage
    {
        $rotated = imagerotate($image, $angle, 0);
        if ($rotated === false) {
            return $image;
        }
        imagedestroy($image);
        return $rotated;
    }
}
