<?php

declare(strict_types=1);

namespace Stereo3DGallery;

/**
 * Disposition stéréo d'une photo *source*, déduite de son nom de fichier (convention Kodi/Emby :
 * un jeton « 3D » suivi de SBS, HSBS, FSBS, TAB, HTAB, FTAB ou OU, séparés par . - _ ou espace).
 *
 * « Half » : chaque vue est écrasée de moitié (format des téléviseurs 3D) ; « Full » : pleine résolution.
 */
enum StereoLayout: string
{
    case Mono = '2d';
    case HalfSbs = 'hsbs';
    case FullSbs = 'fsbs';
    case HalfTab = 'htab';
    case FullTab = 'ftab';

    public static function fromFilename(string $filename): self
    {
        $dot = strrpos($filename, '.');
        $stem = $dot === false ? $filename : substr($filename, 0, $dot);
        if (!preg_match('/(?<![a-z0-9])3d(?![a-z0-9])/i', $stem)) {
            return self::Mono;
        }
        if (!preg_match('/(?<![a-z0-9])([hf]?)(sbs|tab|ou)(?![a-z0-9])/i', $stem, $m)) {
            return self::Mono;
        }
        $full = strtolower($m[1]) === 'f';
        $sideBySide = strtolower($m[2]) === 'sbs';
        return match (true) {
            $sideBySide && $full => self::FullSbs,
            $sideBySide => self::HalfSbs,
            $full => self::FullTab,
            default => self::HalfTab,
        };
    }

    public function isStereo(): bool
    {
        return $this !== self::Mono;
    }

    /**
     * Rectangle [x, y, largeur, hauteur] de la vue gauche dans l'image source, et rapport
     * largeur/hauteur *réel* d'une vue (une vue « half » est anamorphosée).
     *
     * @return array{0: array{int, int, int, int}, 1: float}
     */
    public function leftEye(int $width, int $height): array
    {
        $halfW = intdiv($width, 2);
        $halfH = intdiv($height, 2);
        return match ($this) {
            self::Mono => [[0, 0, $width, $height], $width / $height],
            self::HalfSbs => [[0, 0, $halfW, $height], $width / $height],
            self::FullSbs => [[0, 0, $halfW, $height], $halfW / $height],
            self::HalfTab => [[0, 0, $width, $halfH], $width / $height],
            self::FullTab => [[0, 0, $width, $halfH], $width / $halfH],
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Mono => '2D',
            self::HalfSbs => '3D côte à côte (demi-largeur)',
            self::FullSbs => '3D côte à côte (pleine largeur)',
            self::HalfTab => '3D haut-bas (demi-hauteur)',
            self::FullTab => '3D haut-bas (pleine hauteur)',
        };
    }
}
