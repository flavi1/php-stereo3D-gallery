<?php

declare(strict_types=1);

namespace Stereo3DGallery;

use InvalidArgumentException;

/** Lecture sécurisée d'un dossier de photos (rien en dehors de la racine, rien de caché). */
final class Gallery
{
    public const IMAGE_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'avif'];
    public const VIDEO_EXTENSIONS = ['mp4', 'm4v', 'mov', 'webm', 'mkv'];
    public const AUDIO_EXTENSIONS = ['mp3', 'ogg', 'oga', 'opus', 'flac', 'wav', 'm4a', 'aac'];

    private string $root;
    private ?Media $media = null;

    public function __construct(string $root)
    {
        $real = realpath($root);
        if ($real === false || !is_dir($real)) {
            throw new InvalidArgumentException("Dossier introuvable : $root");
        }
        $this->root = rtrim($real, DIRECTORY_SEPARATOR);
    }

    /** Index des renseignements (dimensions, durée) : évite de rouvrir chaque fichier à chaque affichage. */
    public function useMedia(Media $media): void
    {
        $this->media = $media;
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

    /** Chemin absolu d'une photo ou d'une vidéo (extension autorisée), ou null. */
    public function file(string $relative): ?string
    {
        $rel = self::cleanRelative($relative);
        if ($rel === null || $rel === '' || !self::isMediaName(basename($rel))) {
            return null;
        }
        $real = realpath($this->root . DIRECTORY_SEPARATOR . $rel);
        return $real !== false && is_file($real) && $this->inside($real) ? $real : null;
    }

    /** Chemin absolu d'un fichier son (extension autorisée) de la galerie, ou null. */
    public function audio(string $relative): ?string
    {
        $rel = self::cleanRelative($relative);
        if ($rel === null || $rel === '' || !in_array(strtolower(pathinfo($rel, PATHINFO_EXTENSION)), self::AUDIO_EXTENSIONS, true)) {
            return null;
        }
        $real = realpath($this->root . DIRECTORY_SEPARATOR . $rel);
        return $real !== false && is_file($real) && $this->inside($real) ? $real : null;
    }

    /**
     * Fichiers son de la galerie (hors dossiers cachés), chemins relatifs triés : la bibliothèque proposée à
     * l'éditeur pour composer une playlist audio.
     *
     * @return list<string>
     */
    public function audioFiles(int $limit = 500): array
    {
        $found = [];
        $walk = function (string $abs, string $rel, int $depth) use (&$walk, &$found, $limit): void {
            if ($depth > 6 || count($found) >= $limit) {
                return;
            }
            $names = @scandir($abs) ?: [];
            sort($names, SORT_NATURAL | SORT_FLAG_CASE);
            foreach ($names as $name) {
                if ($name === '' || $name[0] === '.' || count($found) >= $limit) {
                    continue;
                }
                $full = $abs . DIRECTORY_SEPARATOR . $name;
                $path = $rel === '' ? $name : "$rel/$name";
                if (is_dir($full) && !is_link($full)) {
                    $walk($full, $path, $depth + 1);
                } elseif (in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), self::AUDIO_EXTENSIONS, true) && is_file($full)) {
                    $found[] = $path;
                }
            }
        };
        $walk($this->root, '', 0);
        return $found;
    }

    public static function isImageName(string $name): bool
    {
        return in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), self::IMAGE_EXTENSIONS, true);
    }

    public static function isVideoName(string $name): bool
    {
        return in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), self::VIDEO_EXTENSIONS, true);
    }

    /** Photo ou vidéo. */
    public static function isMediaName(string $name): bool
    {
        return self::isImageName($name) || self::isVideoName($name);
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
            if (!self::isMediaName($name) || !is_file($full)) {
                continue;
            }
            $photo = $this->makePhoto($full, $path);
            if ($photo !== null) {
                $photos[] = $photo;
            }
        }
        return ['folders' => $folders, 'photos' => $photos];
    }

    /** Une photo à partir de son chemin relatif (déjà nettoyé), ou null si elle n'existe pas. */
    public function photo(string $relative): ?Photo
    {
        $rel = self::cleanRelative($relative);
        if ($rel === null || $rel === '' || !self::isMediaName(basename($rel))) {
            return null;
        }
        return $this->makePhoto($this->root . DIRECTORY_SEPARATOR . $rel, $rel);
    }

    private function makePhoto(string $full, string $path): ?Photo
    {
        $real = realpath($full);
        if ($real === false || !is_file($real) || !$this->inside($real)) {
            return null;
        }
        $info = $this->media !== null ? $this->media->info($real) : Media::probe($real);
        if ($info === null) {
            return null;
        }
        $video = $info['kind'] === 'video';
        [$w, $h] = $video && $info['w'] === 0 ? [1920, 1080] : [$info['w'], $info['h']]; // dimensions inconnues : 16/9
        return new Photo(
            basename($path), $path, $real, StereoLayout::fromFilename(basename($path)),
            (int) filemtime($real), $w, $h, $info['kind'], $info['duration']
        );
    }

    /**
     * Jours (arborescence AAAA/MM/JJ) entre deux dates incluses, avec le nombre d'images de chacun.
     *
     * @param list<string> $skipDirs
     * @return list<array{date: string, count: int}>
     */
    public function days(string $from, string $to, array $skipDirs = []): array
    {
        $days = [];
        foreach ($this->numericDirs('', 4) as $year) {
            if ($year < substr($from, 0, 4) || $year > substr($to, 0, 4)) {
                continue;
            }
            foreach ($this->numericDirs($year, 2) as $month) {
                foreach ($this->numericDirs("$year/$month", 2) as $day) {
                    $date = "$year-$month-$day";
                    if (!checkdate((int) $month, (int) $day, (int) $year) || $date < $from || $date > $to) {
                        continue;
                    }
                    $abs = $this->dir("$year/$month/$day");
                    if ($abs === null || in_array($abs, $skipDirs, true)) {
                        continue;
                    }
                    $count = 0;
                    foreach (@scandir($abs) ?: [] as $name) {
                        if ($name !== '' && $name[0] !== '.' && self::isMediaName($name) && is_file($abs . DIRECTORY_SEPARATOR . $name)) {
                            $count++;
                        }
                    }
                    if ($count > 0) {
                        $days[] = ['date' => $date, 'count' => $count];
                    }
                }
            }
        }
        return $days;
    }

    /** @return list<Photo> les photos d'un jour (« AAAA-MM-JJ »), triées par nom */
    public function dayPhotos(string $date, array $skipDirs = []): array
    {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m)) {
            return [];
        }
        return $this->listing("$m[1]/$m[2]/$m[3]", $skipDirs)['photos'] ?? [];
    }

    /**
     * Voisins d'un dossier de l'arborescence AAAA, AAAA/MM ou AAAA/MM/JJ : le plus proche dossier du même niveau,
     * avant et après, qui contient au moins une photo ou vidéo (au jour près, quel que soit le mois ou l'année).
     *
     * @param list<string> $skipDirs
     * @return array{level: string, prev: ?string, next: ?string}|null null si $relative n'est pas un dossier daté
     */
    public function adjacent(string $relative, array $skipDirs = []): ?array
    {
        $rel = self::cleanRelative($relative);
        if ($rel === null || !preg_match('#^(\d{4})(?:/(\d{2})(?:/(\d{2}))?)?$#', $rel, $m)) {
            return null;
        }
        $level = isset($m[3]) ? 'day' : (isset($m[2]) ? 'month' : 'year');
        if ($level === 'day' && !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return null;
        }
        if ($level === 'month' && ((int) $m[2] < 1 || (int) $m[2] > 12)) {
            return null;
        }
        $days = [];
        foreach ($this->numericDirs('', 4) as $year) {
            foreach ($this->numericDirs($year, 2) as $month) {
                foreach ($this->numericDirs("$year/$month", 2) as $day) {
                    if (checkdate((int) $month, (int) $day, (int) $year)) {
                        $days[] = "$year/$month/$day";
                    }
                }
            }
        }
        $cut = static fn (string $day): string => $level === 'day' ? $day : substr($day, 0, $level === 'month' ? 7 : 4);
        $hasMedia = function (string $day) use ($skipDirs): bool {
            $abs = $this->dir($day);
            if ($abs === null || in_array($abs, $skipDirs, true)) {
                return false;
            }
            foreach (@scandir($abs) ?: [] as $name) {
                if ($name !== '' && $name[0] !== '.' && self::isMediaName($name) && is_file($abs . DIRECTORY_SEPARATOR . $name)) {
                    return true;
                }
            }
            return false;
        };
        $prev = null;
        foreach (array_reverse($days) as $day) {
            if ($cut($day) < $rel && $hasMedia($day)) {
                $prev = $cut($day);
                break;
            }
        }
        $next = null;
        foreach ($days as $day) {
            if ($cut($day) > $rel && $hasMedia($day)) {
                $next = $cut($day);
                break;
            }
        }
        return ['level' => $level, 'prev' => $prev, 'next' => $next];
    }

    /** @return list<string> noms de sous-dossiers composés de $digits chiffres, en ordre croissant */
    private function numericDirs(string $relative, int $digits): array
    {
        $abs = $this->dir($relative);
        $names = [];
        foreach ($abs === null ? [] : (@scandir($abs) ?: []) as $name) {
            if (preg_match('/^\d{' . $digits . '}$/', $name) && is_dir($abs . DIRECTORY_SEPARATOR . $name)) {
                $names[] = $name;
            }
        }
        sort($names, SORT_STRING);
        return $names;
    }

    private function inside(string $real): bool
    {
        return $real === $this->root || str_starts_with($real, $this->root . DIRECTORY_SEPARATOR);
    }
}
