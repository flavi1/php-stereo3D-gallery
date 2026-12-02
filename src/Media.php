<?php

declare(strict_types=1);

namespace Stereo3DGallery;

use PDO;
use Throwable;

/**
 * Renseignements sur un fichier photo ou vidéo (type, dimensions affichées, durée), avec un index SQLite
 * dans le dossier de cache : une photo déjà vue n'est plus rouverte tant que sa date et sa taille ne
 * changent pas. Pour les vidéos, la lecture passe par ffprobe (s'il est installé).
 * Sans SQLite, les renseignements sont simplement relus à chaque fois.
 */
final class Media
{
    private ?PDO $db = null;
    private bool $dbTried = false;

    public function __construct(private ?string $cacheDir = null)
    {
    }

    /**
     * @return array{kind: string, w: int, h: int, duration: float}|null null si le fichier n'est pas lisible
     */
    public function info(string $file): ?array
    {
        $mtime = (int) @filemtime($file);
        $size = (int) @filesize($file);
        $db = $this->db();
        if ($db !== null) {
            try {
                $q = $db->prepare('SELECT kind, w, h, duration FROM media WHERE path = ? AND mtime = ? AND size = ?');
                $q->execute([$file, $mtime, $size]);
                $row = $q->fetch(PDO::FETCH_ASSOC);
                if (is_array($row)) {
                    return ['kind' => (string) $row['kind'], 'w' => (int) $row['w'], 'h' => (int) $row['h'], 'duration' => (float) $row['duration']];
                }
            } catch (Throwable) {
                $db = null;
            }
        }
        $info = self::probe($file);
        if ($info !== null && $db !== null && !($info['kind'] === 'video' && $info['w'] === 0)) { // vidéo illisible : on réessaiera
            try {
                $db->prepare('INSERT OR REPLACE INTO media (path, mtime, size, kind, w, h, duration) VALUES (?, ?, ?, ?, ?, ?, ?)')
                    ->execute([$file, $mtime, $size, $info['kind'], $info['w'], $info['h'], $info['duration']]);
            } catch (Throwable) {
                // index indisponible : les renseignements restent valables, ils ne sont pas mémorisés
            }
        }
        return $info;
    }

    /** @return array{kind: string, w: int, h: int, duration: float}|null */
    public static function probe(string $file): ?array
    {
        if (Gallery::isVideoName($file)) {
            $v = self::probeVideo($file);
            // ffprobe absent ou en échec : le fichier reste listé (16/9 par défaut), mais on ne le mémorise pas
            return $v === null ? ['kind' => 'video', 'w' => 0, 'h' => 0, 'duration' => 0.0] : $v;
        }
        $size = @getimagesize($file);
        if ($size === false) {
            return null;
        }
        [$w, $h] = [(int) $size[0], (int) $size[1]];
        if ($size[2] === IMAGETYPE_JPEG) {
            [$w, $h] = Exif::orientedSize($w, $h, Exif::orientation($file));
        }
        return ['kind' => 'image', 'w' => $w, 'h' => $h, 'duration' => 0.0];
    }

    /** @return array{kind: string, w: int, h: int, duration: float}|null */
    public static function probeVideo(string $file): ?array
    {
        $bin = self::binary('ffprobe');
        if ($bin === null) {
            return null;
        }
        $out = self::run([
            $bin, '-v', 'error', '-select_streams', 'v:0',
            '-show_entries', 'stream=width,height:stream_tags=rotate:stream_side_data=rotation:format=duration',
            '-of', 'json', '--', $file,
        ], 15);
        $json = $out === null ? null : json_decode($out, true);
        $stream = is_array($json) ? ($json['streams'][0] ?? null) : null;
        if (!is_array($stream) || empty($stream['width']) || empty($stream['height'])) {
            return null;
        }
        $rotation = (int) ($stream['tags']['rotate'] ?? 0);
        foreach ($stream['side_data_list'] ?? [] as $side) {
            if (isset($side['rotation'])) {
                $rotation = (int) $side['rotation'];
            }
        }
        [$w, $h] = abs($rotation) % 180 === 90 ? [(int) $stream['height'], (int) $stream['width']] : [(int) $stream['width'], (int) $stream['height']];
        return ['kind' => 'video', 'w' => $w, 'h' => $h, 'duration' => (float) ($json['format']['duration'] ?? 0)];
    }

    /** Chemin d'un programme du PATH (ou de l'option STEREO3D_FFMPEG_DIR), null s'il est absent. */
    public static function binary(string $name): ?string
    {
        static $found = [];
        if (array_key_exists($name, $found)) {
            return $found[$name];
        }
        $dirs = explode(PATH_SEPARATOR, (string) getenv('PATH'));
        $extra = getenv('STEREO3D_FFMPEG_DIR');
        if (is_string($extra) && $extra !== '') {
            array_unshift($dirs, $extra);
        }
        foreach ($dirs as $dir) {
            $path = rtrim($dir, '/') . '/' . $name;
            if ($dir !== '' && is_file($path) && is_executable($path)) {
                return $found[$name] = $path;
            }
        }
        return $found[$name] = null;
    }

    /**
     * Lance un programme (sans passer par un interpréteur de commandes) et retourne sa sortie standard,
     * ou null en cas d'échec ou de dépassement du délai.
     *
     * @param list<string> $command
     */
    public static function run(array $command, int $timeout): ?string
    {
        $process = @proc_open($command, [1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
        if (!is_resource($process)) {
            return null;
        }
        stream_set_blocking($pipes[1], false);
        $out = '';
        $deadline = microtime(true) + $timeout;
        while (true) {
            $chunk = fread($pipes[1], 65536);
            if ($chunk !== false && $chunk !== '') {
                $out .= $chunk;
                if (strlen($out) > 4000000) {
                    break;
                }
                continue;
            }
            $status = proc_get_status($process);
            if (!$status['running']) {
                $out .= (string) stream_get_contents($pipes[1]);
                break;
            }
            if (microtime(true) > $deadline) {
                proc_terminate($process, 9);
                fclose($pipes[1]);
                proc_close($process);
                return null;
            }
            usleep(20000);
        }
        fclose($pipes[1]);
        return proc_close($process) === 0 ? $out : null;
    }

    private function db(): ?PDO
    {
        if ($this->dbTried) {
            return $this->db;
        }
        $this->dbTried = true;
        if ($this->cacheDir === null || !extension_loaded('pdo_sqlite')) {
            return null;
        }
        try {
            if (!is_dir($this->cacheDir) && !@mkdir($this->cacheDir, 0775, true) && !is_dir($this->cacheDir)) {
                return null;
            }
            $db = new PDO('sqlite:' . $this->cacheDir . '/index.sqlite', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            $db->exec('PRAGMA busy_timeout = 5000');
            $db->exec('PRAGMA journal_mode = WAL');
            $db->exec('PRAGMA synchronous = OFF'); // simple cache : on peut tout reconstruire
            $db->exec('CREATE TABLE IF NOT EXISTS media (path TEXT PRIMARY KEY, mtime INTEGER NOT NULL, size INTEGER NOT NULL, '
                . 'kind TEXT NOT NULL, w INTEGER NOT NULL, h INTEGER NOT NULL, duration REAL NOT NULL)');
            return $this->db = $db;
        } catch (Throwable) {
            return null;
        }
    }
}
