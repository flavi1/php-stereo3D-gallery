<?php

declare(strict_types=1);

namespace Stereo3DGallery;

/**
 * Description (texte alternatif) d'une photo ou d'une vidéo.
 *
 * Stockée dans un fichier XMP « sidecar » à côté de l'original (« IMG.avif » → « IMG.avif.xmp », propriété
 * dc:description), comme le font darktable, digiKam ou Lightroom : tous les formats sont gérés et l'original n'est
 * jamais réécrit. En lecture, à défaut de sidecar, on cherche une description déjà intégrée au fichier (paquet XMP
 * dans les premiers 256 Ko, ou EXIF ImageDescription d'un JPEG).
 */
final class Captions
{
    public const MAX_LENGTH = 500;
    private const SCAN_BYTES = 262144;
    private const CACHE_FILE = 'captions.json';

    public static function sidecar(string $absolute): string
    {
        return $absolute . '.xmp';
    }

    /** Texte propre : sans caractères de contrôle, espaces normalisés, au plus MAX_LENGTH caractères (texte brut : il est toujours échappé à l'affichage). */
    public static function clean(string $text): string
    {
        $text = (string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $text);
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));
        return mb_substr($text, 0, self::MAX_LENGTH);
    }

    /** Description contenue dans un texte XMP (dc:description, valeur « x-default » de préférence), ou null. */
    public static function fromXmp(string $xml): ?string
    {
        if (!preg_match('#<dc:description\b[^>]*>(.*?)</dc:description>#s', $xml, $block)) {
            return null;
        }
        $value = null;
        if (preg_match_all('#<rdf:li\b([^>]*)>(.*?)</rdf:li>#s', $block[1], $items, PREG_SET_ORDER)) {
            foreach ($items as $item) {
                if ($value === null || str_contains($item[1], 'x-default')) {
                    $value = $item[2];
                }
            }
        } else {
            $value = $block[1];
        }
        if ($value === null) {
            return null;
        }
        $text = self::clean(html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_XML1, 'UTF-8'));
        return $text !== '' ? $text : null;
    }

    /** Description du fichier : sidecar, sinon description intégrée. */
    public static function read(string $absolute): ?string
    {
        $side = self::sidecar($absolute);
        if (is_file($side) && ($xml = @file_get_contents($side, false, null, 0, 262144)) !== false) {
            $text = self::fromXmp($xml);
            if ($text !== null) {
                return $text;
            }
        }
        $head = @file_get_contents($absolute, false, null, 0, self::SCAN_BYTES);
        if ($head === false || $head === '') {
            return null;
        }
        $start = strpos($head, '<x:xmpmeta');
        if ($start !== false) {
            $text = self::fromXmp(substr($head, $start));
            if ($text !== null) {
                return $text;
            }
        }
        if (function_exists('exif_read_data') && preg_match('/\.jpe?g$/i', $absolute)) {
            $exif = @exif_read_data($absolute, 'IFD0');
            if (is_array($exif) && is_string($exif['ImageDescription'] ?? null)) {
                $text = self::clean($exif['ImageDescription']);
                return $text !== '' ? $text : null;
            }
        }
        return null;
    }

    /**
     * Descriptions de plusieurs photos, avec un cache (par fichier : date et taille de l'original et du sidecar) pour
     * ne pas relire des centaines de fichiers à chaque page.
     *
     * @param list<Photo> $photos
     * @return array<string, string> chemin relatif => description (les photos sans description sont absentes)
     */
    public static function forPhotos(array $photos, string $cacheDir): array
    {
        $file = rtrim($cacheDir, '/\\') . DIRECTORY_SEPARATOR . self::CACHE_FILE;
        $cache = [];
        if (is_file($file) && ($raw = @file_get_contents($file)) !== false) {
            $decoded = json_decode($raw, true);
            $cache = is_array($decoded) ? $decoded : [];
        }
        $dirty = false;
        $result = [];
        foreach ($photos as $photo) {
            $side = self::sidecar($photo->absolute);
            $sideStat = is_file($side) ? [(int) @filemtime($side), (int) @filesize($side)] : [0, 0];
            $key = [$photo->mtime, (int) @filesize($photo->absolute), $sideStat[0], $sideStat[1]];
            $entry = $cache[$photo->path] ?? null;
            if (is_array($entry) && ($entry[0] ?? null) === $key) {
                $text = is_string($entry[1] ?? null) ? $entry[1] : null;
            } else {
                $text = self::read($photo->absolute);
                $cache[$photo->path] = [$key, $text];
                $dirty = true;
            }
            if ($text !== null) {
                $result[$photo->path] = $text;
            }
        }
        if ($dirty && is_dir($cacheDir) && is_writable($cacheDir)) {
            $tmp = $file . '.' . bin2hex(random_bytes(4)) . '.tmp';
            if (@file_put_contents($tmp, json_encode($cache, JSON_UNESCAPED_UNICODE)) !== false) {
                @rename($tmp, $file);
            }
        }
        return $result;
    }

    /**
     * Enregistre (ou, texte vide, retire) la description dans le sidecar.
     *
     * @return array{caption: string}|array{error: string}
     */
    public static function write(string $absolute, string $text): array
    {
        $text = self::clean($text);
        $side = self::sidecar($absolute);
        $escaped = htmlspecialchars($text, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $element = '<dc:description><rdf:Alt><rdf:li xml:lang="x-default">' . $escaped . '</rdf:li></rdf:Alt></dc:description>';

        $existing = is_file($side) ? @file_get_contents($side) : null;
        if ($existing !== null && $existing !== false) {
            if (strlen($existing) > 1048576) {
                return ['error' => 'invalid'];
            }
            $xml = $existing;
            $hasElement = preg_match('#<dc:description\b[^>]*>.*?</dc:description>#s', $xml) === 1;
            if ($text === '') {
                $xml = (string) preg_replace('#[ \t]*<dc:description\b[^>]*>.*?</dc:description>[ \t]*\R?#s', '', $xml);
            } elseif ($hasElement) {
                $xml = (string) preg_replace_callback('#<dc:description\b[^>]*>.*?</dc:description>#s', static fn (): string => $element, $xml, 1);
            } elseif (str_contains($xml, '</rdf:Description>')) {
                if (!str_contains($xml, 'xmlns:dc=')) {
                    $xml = (string) preg_replace('#<rdf:Description\b#', '<rdf:Description xmlns:dc="http://purl.org/dc/elements/1.1/"', $xml, 1);
                }
                $xml = (string) preg_replace_callback('#</rdf:Description>#', static fn (): string => "   $element\n  </rdf:Description>", $xml, 1);
            } else {
                return ['error' => 'invalid']; // sidecar d'un autre logiciel dont on ne comprend pas la forme : on ne l'écrase pas
            }
            // Plus aucune propriété (hors x: et rdf:) : le sidecar n'a plus de raison d'être.
            if ($text === '' && preg_match('#<(?!/?(?:x|rdf):|\?)[A-Za-z][\w.-]*:[A-Za-z]#', $xml) !== 1) {
                return @unlink($side) ? ['caption' => ''] : ['error' => 'not_writable'];
            }
        } else {
            if ($text === '') {
                return ['caption' => ''];
            }
            $xml = "<?xpacket begin=\"\u{FEFF}\" id=\"W5M0MpCehiHzreSzNTczkc9d\"?>\n"
                . "<x:xmpmeta xmlns:x=\"adobe:ns:meta/\">\n"
                . " <rdf:RDF xmlns:rdf=\"http://www.w3.org/1999/02/22-rdf-syntax-ns#\">\n"
                . "  <rdf:Description rdf:about=\"\" xmlns:dc=\"http://purl.org/dc/elements/1.1/\">\n"
                . "   $element\n"
                . "  </rdf:Description>\n"
                . " </rdf:RDF>\n"
                . "</x:xmpmeta>\n"
                . "<?xpacket end=\"w\"?>\n";
        }
        $tmp = $side . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (@file_put_contents($tmp, $xml) === false || !@rename($tmp, $side)) {
            @unlink($tmp);
            return ['error' => 'not_writable'];
        }
        return ['caption' => $text];
    }
}
