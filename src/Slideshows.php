<?php

declare(strict_types=1);

namespace Stereo3DGallery;

/**
 * Diaporamas enregistrés : un petit fichier JSON « <id>.diaporama.json » par diaporama, rangé dans un dossier
 * (par défaut la racine de la galerie). Le fichier ne contient que ce que le visionneur ne sait pas
 * déjà : titre, date de création, plage de dates, dates décochées, vitesse et chemins relatifs des
 * photos. Le mode d'affichage (2D, 3D, anaglyphe) et le format stéréo sont choisis à la lecture.
 *
 *   {"format":"stereo3d-gallery-slideshow","version":1,"title":"Vacances","created":"2026-12-02T10:41:00+01:00",
 *    "from":"2026-11-01","to":"2026-11-30","excluded":["2026-11-05"],"interval":5,
 *    "photos":["2026/11/30/10_00_00.3D.HSBS.jpg"]}
 */
final class Slideshows
{
    public const SUFFIX = '.diaporama.json';
    public const FORMAT = 'stereo3d-gallery-slideshow';
    /** Mêmes valeurs que INTERVALS dans assets/stereo-layout.js (secondes). */
    public const INTERVALS = [1, 2, 3, 5, 8, 12, 20, 30];
    public const DEFAULT_INTERVAL = 5;
    public const MAX_PHOTOS = 20000;
    public const MAX_BYTES = 4000000;
    private const MAX_FILES = 200;
    private const MAX_TITLE = 120;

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
     * @return array{title: string, created: string, from: ?string, to: ?string, excluded: list<string>, interval: int, photos: list<string>}|null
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
        $photos = [];
        foreach ($data['photos'] as $path) {
            if (!is_string($path)) {
                return null;
            }
            $clean = Gallery::cleanRelative($path);
            if ($clean === null || $clean === '' || !Gallery::isImageName(basename($clean))) {
                return null;
            }
            $photos[$clean] = true;
            if (count($photos) > self::MAX_PHOTOS) {
                return null;
            }
        }
        $from = $data['from'] ?? null;
        $to = $data['to'] ?? null;
        if (($from !== null && !self::validDate($from)) || ($to !== null && !self::validDate($to))) {
            return null;
        }
        $excluded = [];
        foreach (is_array($data['excluded'] ?? null) ? $data['excluded'] : [] as $date) {
            if (!self::validDate($date)) {
                return null;
            }
            $excluded[$date] = true;
            if (count($excluded) > 4000) {
                return null;
            }
        }
        $interval = $data['interval'] ?? self::DEFAULT_INTERVAL;
        if (!is_int($interval) || !in_array($interval, self::INTERVALS, true)) {
            $interval = self::DEFAULT_INTERVAL;
        }
        $created = $data['created'] ?? null;
        if (!is_string($created) || strtotime($created) === false) {
            $created = date('c');
        }
        $excludedList = array_map('strval', array_keys($excluded));
        sort($excludedList);
        return [
            'title' => $title,
            'created' => $created,
            'from' => $from,
            'to' => $to,
            'excluded' => $excludedList,
            'interval' => $interval,
            'photos' => array_map('strval', array_keys($photos)),
        ];
    }

    /** @return array{title: string, created: string, from: ?string, to: ?string, excluded: list<string>, interval: int, photos: list<string>}|null */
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
        return self::normalize($json);
    }

    /**
     * Les diaporamas présents, du plus récent au plus ancien.
     *
     * @return list<array{id: string, title: string, created: string, count: int, interval: int, from: ?string, to: ?string}>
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
                'id' => $id, 'title' => $show['title'], 'created' => $show['created'], 'count' => count($show['photos']),
                'interval' => $show['interval'], 'from' => $show['from'], 'to' => $show['to'],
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
     * avec $id, le fichier existant est mis à jour en conservant sa date de création.
     *
     * @param array<string, mixed> $input titre, from, to, excluded, interval, photos
     * @return array{id: string}|array{error: string}
     */
    public function save(array $input, Gallery $gallery, ?string $id = null): array
    {
        $show = self::normalize($input);
        if ($show === null) {
            return ['error' => 'invalid'];
        }
        $kept = [];
        foreach ($show['photos'] as $path) {
            if ($gallery->file($path) !== null) {
                $kept[] = $path;
            }
        }
        if ($kept === []) {
            return ['error' => 'empty'];
        }
        $show['photos'] = $kept;
        if (!$this->writable()) {
            return ['error' => 'not_writable'];
        }
        if ($id !== null) {
            $previous = $this->load($id);
            if ($previous === null) {
                return ['error' => 'not_found'];
            }
            $show['created'] = $previous['created'];
        } else {
            $show['created'] = date('c');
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
        return ['id' => $id];
    }

    /**
     * Fond sonore : si « <id>.m3u » existe à côté du diaporama, les fichiers son qu'il liste (chemins relatifs
     * au fichier .m3u, situés dans la galerie) sont lus pendant le diaporama. Les lignes de commentaire,
     * les adresses http(s), les chemins absolus ou hors de la galerie, et les fichiers inconnus sont ignorés.
     *
     * @return list<string> chemins relatifs à la racine de la galerie
     */
    public function music(string $id, Gallery $gallery): array
    {
        $file = $this->dir . DIRECTORY_SEPARATOR . $id . '.m3u';
        if (!self::validId($id) || !is_file($file) || (int) filesize($file) > 200000) {
            return [];
        }
        $raw = (string) @file_get_contents($file);
        $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw) ?? '';
        if (!mb_check_encoding($raw, 'UTF-8')) {
            $raw = mb_convert_encoding($raw, 'UTF-8', 'ISO-8859-1');
        }
        $tracks = [];
        foreach (preg_split('/\R/', $raw) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#' || preg_match('#^[a-z][a-z0-9+.-]*://#i', $line) || $line[0] === '/' || str_contains($line, '\\')) {
                continue;
            }
            $abs = realpath($this->dir . DIRECTORY_SEPARATOR . $line);
            $root = $gallery->root();
            if ($abs === false || !str_starts_with($abs, $root . DIRECTORY_SEPARATOR)) {
                continue;
            }
            $rel = str_replace(DIRECTORY_SEPARATOR, '/', substr($abs, strlen($root) + 1));
            if ($gallery->audio($rel) !== null) {
                $tracks[$rel] = true;
            }
            if (count($tracks) >= 200) {
                break;
            }
        }
        return array_map('strval', array_keys($tracks));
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
