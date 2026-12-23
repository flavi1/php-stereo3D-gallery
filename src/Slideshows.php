<?php

declare(strict_types=1);

namespace Stereo3DGallery;

/**
 * Diaporamas enregistrés : un petit fichier JSON « <id>.diaporama.json » par diaporama, rangé dans un dossier
 * (par défaut la racine de la galerie). Le fichier ne contient que ce que le visionneur ne sait pas
 * déjà : titre, dates de création et de modification, vitesse et chemins relatifs des photos DANS L'ORDRE DE
 * LECTURE (c'est une liste de lecture). Le mode d'affichage (2D, 3D, anaglyphe) et le format stéréo sont choisis
 * à la lecture. La vitesse 0 signifie « automatique » : synchronisée sur la durée de la playlist audio.
 *
 *   {"format":"stereo3d-gallery-slideshow","version":1,"title":"Vacances","created":"2026-12-02T10:41:00+01:00",
 *    "updated":"2026-12-02T10:50:00+01:00","interval":5,"photos":["2026/11/30/10_00_00.3D.HSBS.jpg"]}
 *
 * Entre les chemins, la liste peut aussi contenir des éléments qui ne sont pas des fichiers :
 *   {"type":"message","title":"Jour 2","text":"Départ à l'aube","seconds":6,"bg":"dark"}
 *   {"type":"place","from":{"name":"Lyon","lat":45.76,"lon":4.83},"to":{"name":"Rome","lat":41.9,"lon":12.5},"seconds":8}
 */
final class Slideshows
{
    public const SUFFIX = '.diaporama.json';
    public const FORMAT = 'stereo3d-gallery-slideshow';
    /** Mêmes valeurs que INTERVALS dans assets/stereo-layout.js (secondes). */
    public const INTERVALS = [1, 2, 3, 5, 8, 12, 20, 30];
    public const DEFAULT_INTERVAL = 5;
    /** Vitesse « automatique » : la dernière photo s'affiche à la fin du dernier morceau de la playlist audio. */
    public const AUTO_INTERVAL = 0;
    public const MAX_PHOTOS = 20000;
    /** Éléments « message » et « changement de lieu » : durées en secondes et fonds possibles. */
    public const SPECIAL_BACKGROUNDS = ['dark', 'light', 'black', 'white'];
    public const SPECIAL_MIN_SECONDS = 1;
    public const SPECIAL_MAX_SECONDS = 120;
    public const MESSAGE_SECONDS = 6;
    public const PLACE_SECONDS = 8;
    private const MAX_TEXT = 600;
    private const MAX_PLACE_NAME = 80;
    public const MAX_BYTES = 4000000;
    private const MAX_FILES = 200;
    private const MAX_TITLE = 120;
    private const MAX_CAPTION = 120;

    private string $dir;

    public function __construct(string $dir)
    {
        $real = realpath($dir);
        $this->dir = $real !== false ? rtrim($real, DIRECTORY_SEPARATOR) : $dir;
    }

    public function dir(): string
    {
        return $this->dir;
    }

    public function writable(): bool
    {
        return is_dir($this->dir) && is_writable($this->dir);
    }

    public static function validId(string $id): bool
    {
        return preg_match('/^[a-z0-9][a-z0-9-]{0,59}$/', $id) === 1;
    }

    /** « Été à la mer ! » -> « ete-a-la-mer ». */
    public static function slug(string $title): string
    {
        $s = mb_strtolower($title, 'UTF-8');
        $s = strtr($s, [
            'à' => 'a', 'â' => 'a', 'ä' => 'a', 'á' => 'a', 'ã' => 'a', 'å' => 'a', 'ç' => 'c',
            'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'í' => 'i', 'î' => 'i', 'ï' => 'i', 'ì' => 'i',
            'ñ' => 'n', 'ó' => 'o', 'ô' => 'o', 'ö' => 'o', 'ò' => 'o', 'õ' => 'o', 'œ' => 'oe', 'æ' => 'ae',
            'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ý' => 'y', 'ÿ' => 'y',
        ]);
        $s = trim((string) preg_replace('/[^a-z0-9]+/', '-', $s), '-');
        $s = rtrim(substr($s, 0, 60), '-');
        return $s === '' ? 'diaporama' : $s;
    }

    public static function validDate(mixed $value): bool
    {
        return is_string($value) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) === 1
            && checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }

    /**
     * Valide des données non fiables (fichier ou requête) et retourne le diaporama normalisé, ou null.
     * Les chemins de photos sont nettoyés (jamais de « .. », de segment caché ni d'extension inconnue).
     *
     * @return array{title: string, created: string, updated: string, interval: int, loop: bool, photos: list<string|array<string, mixed>>}|null
     */
    public static function normalize(mixed $data): ?array
    {
        if (!is_array($data) || !isset($data['title'], $data['photos']) || !is_string($data['title']) || !is_array($data['photos'])) {
            return null;
        }
        $title = trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $data['title']));
        if ($title === '' || mb_strlen($title, 'UTF-8') > self::MAX_TITLE) {
            return null;
        }
        $photos = [];  // chemin => true, ou rang => élément spécial ; l'ordre de la liste est conservé
        $entries = [];
        $count = 0;
        foreach ($data['photos'] as $entry) {
            if (is_array($entry)) {
                $special = self::normalizeSpecial($entry);
                if ($special === null) {
                    return null;
                }
                $entries[] = $special;
            } elseif (is_string($entry)) {
                $clean = Gallery::cleanRelative($entry);
                if ($clean === null || $clean === '' || !Gallery::isMediaName(basename($clean))) {
                    return null;
                }
                if (isset($photos[$clean])) {
                    continue; // un fichier n'apparaît qu'une fois
                }
                $photos[$clean] = true;
                $entries[] = $clean;
            } else {
                return null;
            }
            if (++$count > self::MAX_PHOTOS) {
                return null;
            }
        }
        $interval = $data['interval'] ?? self::DEFAULT_INTERVAL;
        if (!is_int($interval) || ($interval !== self::AUTO_INTERVAL && !in_array($interval, self::INTERVALS, true))) {
            $interval = self::DEFAULT_INTERVAL;
        }
        $loop = ($data['loop'] ?? true) !== false; // lecture en boucle (par défaut) ou arrêt à la fin
        $created = $data['created'] ?? null;
        if (!is_string($created) || strtotime($created) === false) {
            $created = date('c');
        }
        $updated = $data['updated'] ?? null;
        if (!is_string($updated) || strtotime($updated) === false) {
            $updated = $created;
        }
        return [
            'title' => $title,
            'created' => $created,
            'updated' => $updated,
            'interval' => $interval,
            'loop' => $loop,
            'photos' => $entries,
        ];
    }

    private static function cleanText(mixed $value, int $max, bool $multiline): ?string
    {
        if (!is_string($value)) {
            return null;
        }
        $value = (string) preg_replace($multiline ? '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]+/u' : '/[\x00-\x1F\x7F]+/u', ' ', $value);
        $value = trim(str_replace("\r\n", "\n", $value));
        return mb_strlen($value, 'UTF-8') > $max ? null : $value;
    }

    private static function seconds(mixed $value, int $default): int|float|null
    {
        if ($value === null) {
            return $default;
        }
        if ((!is_int($value) && !is_float($value)) || $value < self::SPECIAL_MIN_SECONDS || $value > self::SPECIAL_MAX_SECONDS) {
            return null;
        }
        return is_float($value) ? round($value, 1) : $value;
    }

    /** @return array{name: string, lat: float, lon: float}|null */
    private static function normalizePoint(mixed $point): ?array
    {
        if (!is_array($point)) {
            return null;
        }
        $name = self::cleanText($point['name'] ?? null, self::MAX_PLACE_NAME, false);
        $lat = $point['lat'] ?? null;
        $lon = $point['lon'] ?? null;
        if ($name === null || $name === '' || (!is_int($lat) && !is_float($lat)) || (!is_int($lon) && !is_float($lon))) {
            return null;
        }
        if ($lat < -90 || $lat > 90 || $lon < -180 || $lon > 180) {
            return null;
        }
        return ['name' => $name, 'lat' => round((float) $lat, 4), 'lon' => round((float) $lon, 4)];
    }

    /**
     * Élément « message » (titre centré, description facultative) ou « place » (changement de lieu), ou null.
     *
     * @param array<mixed> $entry
     * @return array<string, mixed>|null
     */
    public static function normalizeSpecial(array $entry): ?array
    {
        $type = $entry['type'] ?? null;
        if ($type === 'message') {
            $title = self::cleanText($entry['title'] ?? null, self::MAX_TITLE, false);
            $text = self::cleanText($entry['text'] ?? '', self::MAX_TEXT, true);
            $seconds = self::seconds($entry['seconds'] ?? null, self::MESSAGE_SECONDS);
            $bg = $entry['bg'] ?? 'dark';
            if ($title === null || $text === null || ($title === '' && $text === '') || $seconds === null || !in_array($bg, self::SPECIAL_BACKGROUNDS, true)) {
                return null;
            }
            return ['type' => 'message', 'title' => $title, 'text' => $text, 'seconds' => $seconds, 'bg' => $bg];
        }
        if ($type === 'place') {
            $from = self::normalizePoint($entry['from'] ?? null);
            $to = self::normalizePoint($entry['to'] ?? null);
            $seconds = self::seconds($entry['seconds'] ?? null, self::PLACE_SECONDS);
            $caption = array_key_exists('caption', $entry) ? self::cleanText($entry['caption'], self::MAX_CAPTION, false) : '';
            if ($from === null || $to === null || $seconds === null || $caption === null) {
                return null;
            }
            $place = ['type' => 'place', 'from' => $from, 'to' => $to, 'seconds' => $seconds];
            if ($caption !== '') {
                $place['caption'] = $caption;
            }
            return $place;
        }
        return null;
    }

    /** Les chemins de fichiers d'une liste (sans les éléments spéciaux). @param list<mixed> $entries @return list<string> */
    public static function paths(array $entries): array
    {
        return array_values(array_filter($entries, 'is_string'));
    }

    /** @return array{title: string, created: string, updated: string, interval: int, loop: bool, photos: list<string|array<string, mixed>>, version: string}|null */
    public function load(string $id): ?array
    {
        if (!self::validId($id)) {
            return null;
        }
        $file = $this->dir . DIRECTORY_SEPARATOR . $id . self::SUFFIX;
        if (!is_file($file) || (int) filesize($file) > self::MAX_BYTES) {
            return null;
        }
        $raw = @file_get_contents($file);
        $json = $raw === false ? null : json_decode($raw, true, 8);
        if (!is_array($json) || ($json['format'] ?? null) !== self::FORMAT || ($json['version'] ?? null) !== 1) {
            return null;
        }
        $show = self::normalize($json);
        return $show === null ? null : $show + ['version' => substr(sha1($raw), 0, 12)];
    }

    /**
     * Les diaporamas présents, du plus récent au plus ancien.
     *
     * @return list<array{id: string, title: string, created: string, count: int, interval: int}>
     */
    public function all(): array
    {
        $found = [];
        foreach (@scandir($this->dir) ?: [] as $name) {
            if (!str_ends_with($name, self::SUFFIX)) {
                continue;
            }
            $id = substr($name, 0, -strlen(self::SUFFIX));
            $show = self::validId($id) ? $this->load($id) : null;
            if ($show === null) {
                continue;
            }
            $found[] = [
                'id' => $id, 'title' => $show['title'], 'created' => $show['created'], 'count' => count(self::paths($show['photos'])),
                'interval' => $show['interval'],
            ];
            if (count($found) >= self::MAX_FILES) {
                break;
            }
        }
        usort($found, static fn (array $a, array $b): int => [$b['created'], $a['id']] <=> [$a['created'], $b['id']]);
        return $found;
    }

    /**
     * Enregistre un diaporama. Sans $id, un nouveau fichier est créé (le nom vient du titre, rendu unique) ;
     * avec $id, le fichier existant est remplacé en conservant sa date de création. Si $version est donné, il doit
     * être celui du fichier actuel (sinon « conflict » : quelqu'un d'autre l'a modifié entre-temps).
     *
     * @param array<string, mixed> $input titre, interval, photos
     * @return array{id: string, version: string}|array{error: string}
     */
    public function save(array $input, Gallery $gallery, ?string $id = null, ?string $version = null): array
    {
        $show = self::normalize($input);
        if ($show === null) {
            return ['error' => 'invalid'];
        }
        $kept = [];
        foreach ($show['photos'] as $entry) {
            if (is_array($entry) || $gallery->file($entry) !== null) {
                $kept[] = $entry; // les éléments spéciaux n'ont pas de fichier à retrouver
            }
        }
        if (self::paths($kept) === [] && $id === null) {
            return ['error' => 'empty']; // on ne crée pas de diaporama vide ; on peut en vider un existant
        }
        $show['photos'] = $kept;
        if (!$this->writable()) {
            return ['error' => 'not_writable'];
        }
        $show['updated'] = date('c');
        if ($id !== null) {
            $previous = $this->load($id);
            if ($previous === null) {
                return ['error' => 'not_found'];
            }
            if ($version !== null && $version !== $previous['version']) {
                return ['error' => 'conflict'];
            }
            $show['created'] = $previous['created'];
        } else {
            $show['created'] = $show['updated'];
            $base = self::slug($show['title']);
            $id = $base;
            for ($n = 2; is_file($this->path($id)) && $n < 1000; $n++) {
                $id = substr($base, 0, 56) . "-$n";
            }
            if (is_file($this->path($id))) {
                return ['error' => 'invalid'];
            }
        }
        $json = json_encode(
            ['format' => self::FORMAT, 'version' => 1] + $show,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );
        if ($json === false || strlen($json) > self::MAX_BYTES) {
            return ['error' => 'invalid'];
        }
        $tmp = $this->dir . DIRECTORY_SEPARATOR . '.tmp-' . bin2hex(random_bytes(6));
        if (@file_put_contents($tmp, $json . "\n") === false || !@rename($tmp, $this->path($id))) {
            @unlink($tmp);
            return ['error' => 'not_writable'];
        }
        return ['id' => $id, 'version' => substr(sha1($json . "\n"), 0, 12)];
    }

    /**
     * Ajoute des photos à la fin d'un diaporama (celles qui y sont déjà sont ignorées). Le serveur fusionne lui-même :
     * deux ajouts simultanés ne s'écrasent pas.
     *
     * @param list<string> $paths
     * @return array{id: string, version: string, added: int, skipped: int}|array{error: string}
     */
    public function add(string $id, array $paths, Gallery $gallery): array
    {
        $show = $this->load($id);
        if ($show === null) {
            return ['error' => 'not_found'];
        }
        $have = array_flip(self::paths($show['photos']));
        $added = 0;
        $skipped = 0;
        foreach ($paths as $path) {
            $clean = is_string($path) ? Gallery::cleanRelative($path) : null;
            if ($clean === null || $clean === '' || $gallery->file($clean) === null) {
                return ['error' => 'invalid'];
            }
            if (isset($have[$clean])) {
                $skipped++;
                continue;
            }
            $have[$clean] = true;
            $show['photos'][] = $clean;
            $added++;
        }
        if (count($show['photos']) > self::MAX_PHOTOS) {
            return ['error' => 'invalid'];
        }
        $result = $this->save($show, $gallery, $id);
        return isset($result['error']) ? $result : $result + ['added' => $added, 'skipped' => $skipped];
    }

    /** Fichier « <id>.m3u » du fond sonore, à côté du diaporama (même identifiant). */
    /** Copie un diaporama sous un nouveau titre (photos, vitesse et liste audio « .m3u »). */
    public function duplicate(string $id, string $title, Gallery $gallery): array
    {
        $source = $this->load($id);
        if ($source === null) {
            return ['error' => 'not_found'];
        }
        $result = $this->save(['title' => $title !== '' ? $title : (string) $source['title'], 'interval' => $source['interval'], 'loop' => $source['loop'], 'photos' => $source['photos']], $gallery, null);
        if (isset($result['error'])) {
            return $result;
        }
        $m3u = $this->playlistFile($id);
        if (is_file($m3u)) {
            @copy($m3u, $this->playlistFile($result['id']));
        }
        return $result;
    }

    public function playlistFile(string $id): string
    {
        return $this->dir . DIRECTORY_SEPARATOR . $id . '.m3u';
    }

    public function delete(string $id): bool
    {
        return self::validId($id) && is_file($this->path($id)) && @unlink($this->path($id));
    }

    private function path(string $id): string
    {
        return $this->dir . DIRECTORY_SEPARATOR . $id . self::SUFFIX;
    }
}
