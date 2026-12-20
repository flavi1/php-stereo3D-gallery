<?php

declare(strict_types=1);

namespace Stereo3DGallery;

/**
 * Playlist audio d'un diaporama : le fichier « <id>.m3u » à côté du diaporama. L'éditeur n'ajoute que des fichiers
 * son de la galerie ; les lignes déjà présentes (adresses d'autres sites, par exemple) sont conservées tant qu'on
 * ne les retire pas. Les durées ne sont pas stockées : le navigateur les mesure.
 */
final class AudioList
{
    public const MAX_ENTRIES = 500;
    public const MAX_BYTES = 200000;

    /** @return list<string> lignes de morceaux du fichier (commentaires et lignes vides ignorés) */
    public static function read(string $m3u): array
    {
        if (!is_file($m3u) || (int) filesize($m3u) > self::MAX_BYTES) {
            return [];
        }
        $out = [];
        foreach (preg_split('/\R/', (string) @file_get_contents($m3u)) ?: [] as $line) {
            $line = trim($line, " \t\xEF\xBB\xBF");
            if ($line !== '' && $line[0] !== '#') {
                $out[] = $line;
            }
        }
        return $out;
    }

    /**
     * Remplace les morceaux. Chaque ligne demandée doit être soit déjà dans le fichier, soit un fichier son de la
     * galerie (chemin relatif à la racine, réécrit relativement au .m3u).
     *
     * @param list<mixed> $refs
     * @return array{entries: list<string>}|array{error: string}
     */
    public static function write(string $m3u, array $refs, Gallery $gallery): array
    {
        if (count($refs) > self::MAX_ENTRIES) {
            return ['error' => 'invalid'];
        }
        $existing = array_flip(self::read($m3u));
        $lines = [];
        foreach ($refs as $ref) {
            if (!is_string($ref) || $ref === '' || preg_match('/[\x00-\x1F]/', $ref)) {
                return ['error' => 'invalid'];
            }
            if (isset($existing[$ref])) {
                $lines[] = $ref;
                continue;
            }
            $clean = Gallery::cleanRelative($ref);
            $abs = $clean === null || $clean === '' ? null : $gallery->audio($clean);
            if ($abs === null) {
                return ['error' => 'invalid'];
            }
            $lines[] = self::relative(dirname($m3u), $abs);
        }
        $text = "#EXTM3U\n" . implode("\n", $lines) . ($lines === [] ? '' : "\n");
        $tmp = dirname($m3u) . DIRECTORY_SEPARATOR . '.tmp-' . bin2hex(random_bytes(6));
        if (@file_put_contents($tmp, $text) === false || !@rename($tmp, $m3u)) {
            @unlink($tmp);
            return ['error' => 'not_writable'];
        }
        return ['entries' => $lines];
    }

    /** Chemin de $file relatif au dossier $from (les deux absolus). */
    public static function relative(string $from, string $file): string
    {
        $a = explode('/', trim(str_replace(DIRECTORY_SEPARATOR, '/', (string) (realpath($from) ?: $from)), '/'));
        $b = explode('/', trim(str_replace(DIRECTORY_SEPARATOR, '/', $file), '/'));
        $i = 0;
        while ($i < count($a) && $i < count($b) - 1 && $a[$i] === $b[$i]) {
            $i++;
        }
        return str_repeat('../', count($a) - $i) . implode('/', array_slice($b, $i));
    }

    /**
     * Description des morceaux pour l'éditeur (url null : ligne que le navigateur ne pourrait pas lire).
     *
     * @param array<string, mixed> $server
     * @param array<string, mixed> $options
     * @return list<array{ref: string, name: string, url: ?string, local: bool}>
     */
    public static function describe(string $m3u, Gallery $gallery, array $server, array $options, string $cacheDir): array
    {
        $out = [];
        foreach (self::read($m3u) as $line) {
            $path = parse_url($line, PHP_URL_PATH);
            $name = rawurldecode(basename(is_string($path) && $path !== '' ? $path : $line));
            $out[] = [
                'ref' => $line, 'name' => $name,
                'url' => Music::resolve($line, dirname($m3u), $gallery, $server, $options, $cacheDir),
                'local' => preg_match('#^[a-z][a-z0-9+.-]*://#i', $line) !== 1,
            ];
        }
        return $out;
    }
}
