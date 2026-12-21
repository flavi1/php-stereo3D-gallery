<?php

declare(strict_types=1);

namespace Stereo3DGallery;

/**
 * Corbeille de la galerie : « supprimer » déplace le fichier dans « .trash/ » (à la racine de la galerie), en
 * gardant son chemin d'origine (« .trash/2026/11/30/10_00_00.jpg »). Rien n'est jamais détruit : on peut tout
 * récupérer en FTP. Le dossier commence par un point : la galerie ne le montre pas et ne le sert pas.
 */
final class Trash
{
    public const DIR = '.trash';
    public const MAX_PATHS = 500;

    /**
     * @param list<mixed> $paths chemins relatifs (non fiables)
     * @return array{moved: list<string>, failed: list<array{path: string, error: string}>}
     */
    public static function move(Gallery $gallery, array $paths): array
    {
        $moved = [];
        $failed = [];
        $seen = [];
        foreach (array_slice($paths, 0, self::MAX_PATHS) as $path) {
            $clean = is_string($path) ? Gallery::cleanRelative($path) : null;
            if ($clean === null || $clean === '' || isset($seen[$clean])) {
                $failed[] = ['path' => is_string($path) ? $path : '', 'error' => 'invalid'];
                continue;
            }
            $seen[$clean] = true;
            $source = $gallery->file($clean) ?? $gallery->audio($clean);
            if ($source === null || is_link($source)) {
                $failed[] = ['path' => $clean, 'error' => 'not_found'];
                continue;
            }
            $target = self::target($gallery->root(), $clean);
            $dir = dirname($target);
            if ((!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) || !@rename($source, $target)) {
                $failed[] = ['path' => $clean, 'error' => 'not_writable'];
                continue;
            }
            if (is_file($source . '.xmp')) { // la description (sidecar) suit le fichier
                @rename($source . '.xmp', $target . '.xmp');
            }
            $moved[] = $clean;
        }
        return ['moved' => $moved, 'failed' => $failed];
    }

    /** Destination libre dans la corbeille : « nom », puis « nom (2) », « nom (3) »… */
    private static function target(string $root, string $rel): string
    {
        $base = $root . DIRECTORY_SEPARATOR . self::DIR . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
        if (!file_exists($base)) {
            return $base;
        }
        $info = pathinfo($base);
        for ($n = 2; $n < 1000; $n++) {
            $candidate = $info['dirname'] . DIRECTORY_SEPARATOR . $info['filename'] . " ($n)." . ($info['extension'] ?? '');
            if (!file_exists($candidate)) {
                return $candidate;
            }
        }
        return $base . '.' . bin2hex(random_bytes(4));
    }
}
