<?php

declare(strict_types=1);

namespace Stereo3DGallery;

use InvalidArgumentException;

/** Lecture sécurisée d'un dossier de photos (rien en dehors de la racine, rien de caché). */
final class Gallery
{
    public const IMAGE_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp', 'gif'];

    private string $root;

    public function __construct(string $root)
    {
        $real = realpath($root);
        if ($real === false || !is_dir($real)) {
            throw new InvalidArgumentException("Dossier introuvable : $root");
        }
        $this->root = rtrim($real, DIRECTORY_SEPARATOR);
    }

    public function root(): string
    {
        return $this->root;
    }

    /**
     * Normalise un chemin relatif venant d'une requête. Retourne null s'il est dangereux
     * (« .. », octet nul, antislash, segment caché), '' pour la racine.
     */
    public static function cleanRelative(string $path): ?string
    {
        if ($path === '') {
            return '';
        }
        if (str_contains($path, "\0") || str_contains($path, '\\')) {
            return null;
        }
        $clean = [];
        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }
            if ($segment === '..' || $segment[0] === '.') {
                return null;
            }
            $clean[] = $segment;
        }
        return implode('/', $clean);
    }

    /** Chemin absolu d'un sous-dossier, ou null s'il n'existe pas / sort de la racine. */
    public function dir(string $relative): ?string
    {
        $rel = self::cleanRelative($relative);
        if ($rel === null) {
            return null;
        }
        $real = realpath($this->root . ($rel === '' ? '' : DIRECTORY_SEPARATOR . $rel));
        return $real !== false && is_dir($real) && $this->inside($real) ? $real : null;
    }

    /** Chemin absolu d'une image (extension autorisée), ou null. */
    public function file(string $relative): ?string
    {
        $rel = self::cleanRelative($relative);
        if ($rel === null || $rel === '' || !self::isImageName(basename($rel))) {
            return null;
        }
        $real = realpath($this->root . DIRECTORY_SEPARATOR . $rel);
        return $real !== false && is_file($real) && $this->inside($real) ? $real : null;
    }

    public static function isImageName(string $name): bool
    {
        return in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), self::IMAGE_EXTENSIONS, true);
    }

    /**
     * @param list<string> $skipDirs chemins absolus de dossiers à ne pas lister (ex. un cache)
     * @return array{folders: list<array{name: string, path: string}>, photos: list<Photo>}|null
     */
    public function listing(string $relative, array $skipDirs = []): ?array
    {
        $abs = $this->dir($relative);
        if ($abs === null) {
            return null;
        }
        $rel = self::cleanRelative($relative);
        $entries = @scandir($abs) ?: [];
        natcasesort($entries);
        $folders = [];
        $photos = [];
        foreach ($entries as $name) {
            if ($name === '' || $name[0] === '.') {
                continue;
            }
            $full = $abs . DIRECTORY_SEPARATOR . $name;
            $path = $rel === '' ? $name : "$rel/$name";
            if (is_dir($full)) {
                $real = realpath($full);
                if ($real !== false && $this->inside($real) && !in_array($real, $skipDirs, true)) {
                    $folders[] = ['name' => $name, 'path' => $path];
                }
                continue;
            }
            if (!self::isImageName($name) || !is_file($full)) {
                continue;
            }
            $real = realpath($full);
            $size = $real !== false && $this->inside($real) ? @getimagesize($real) : false;
            if ($size === false) {
                continue;
            }
            [$w, $h] = [(int) $size[0], (int) $size[1]];
            if ($size[2] === IMAGETYPE_JPEG) { // dimensions affichées : orientation EXIF appliquée
                [$w, $h] = Exif::orientedSize($w, $h, Exif::orientation($real));
            }
            $photos[] = new Photo(
                $name, $path, $real, StereoLayout::fromFilename($name),
                (int) filemtime($real), $w, $h
            );
        }
        return ['folders' => $folders, 'photos' => $photos];
    }

    private function inside(string $real): bool
    {
        return $real === $this->root || str_starts_with($real, $this->root . DIRECTORY_SEPARATOR);
    }
}
