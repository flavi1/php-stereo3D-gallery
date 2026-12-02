<?php

declare(strict_types=1);

namespace Stereo3DGallery;

/**
 * Fond sonore des diaporamas : lecture d'un fichier .m3u et choix des morceaux autorisés.
 *
 * Un morceau est accepté s'il se lit depuis la page sans sortir de la politique de sécurité :
 *  - chemin relatif au fichier .m3u, vers un fichier son de la galerie (servi tel quel) ;
 *  - adresse du même site (« /musique/a.mp3 » ou « https://ce-site/musique/a.mp3 ») ;
 *  - adresse d'un autre site, seulement s'il figure dans l'option « musicOrigins » (ajouté à la CSP) ;
 *  - en local (option « localMusic », réservée au serveur de bouclage), n'importe quel fichier son de
 *    l'ordinateur : « ~/Musique/a.mp3 », « /home/moi/Musique/a.mp3 » ou « ../Musique/a.mp3 ». Il passe par
 *    une adresse signée (« ?music=… ») que seul ce serveur peut produire, jamais par un chemin fourni par
 *    l'URL.
 */
final class Music
{
    private const MAX_TRACKS = 200;
    private const MAX_BYTES = 200000;

    /**
     * @param array<string, mixed> $server
     * @param array<string, mixed> $options
     * @return list<string> adresses utilisables par l'élément audio
     */
    public static function tracks(string $m3u, Gallery $gallery, array $server, array $options, string $cacheDir): array
    {
        if (!is_file($m3u) || (int) filesize($m3u) > self::MAX_BYTES) {
            return [];
        }
        $raw = (string) @file_get_contents($m3u);
        $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw) ?? '';
        if (!mb_check_encoding($raw, 'UTF-8')) {
            $raw = mb_convert_encoding($raw, 'UTF-8', 'ISO-8859-1');
        }
        $dir = dirname($m3u);
        $urls = [];
        foreach (preg_split('/\R/', $raw) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#') {
                continue;
            }
            $url = self::resolve($line, $dir, $gallery, $server, $options, $cacheDir);
            if ($url !== null) {
                $urls[$url] = true;
                if (count($urls) >= self::MAX_TRACKS) {
                    break;
                }
            }
        }
        return array_map('strval', array_keys($urls));
    }

    /** Fichier .playlist.m3u le plus proche : jour, puis mois, puis année, puis racine. Null s'il n'y en a pas. */
    public static function defaultPlaylist(Gallery $gallery, ?string $date, string $dirRel = ''): ?string
    {
        $chain = [];
        $parts = [];
        if ($date !== null && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m)) {
            $parts = [$m[1], $m[2], $m[3]];
        } else {
            foreach (explode('/', $dirRel) as $i => $segment) {
                if ($i < 3 && preg_match($i === 0 ? '/^\d{4}$/' : '/^\d{2}$/', $segment)) {
                    $parts[] = $segment;
                } else {
                    break;
                }
            }
        }
        for ($n = count($parts); $n >= 0; $n--) {
            $chain[] = implode('/', array_slice($parts, 0, $n));
        }
        foreach ($chain as $rel) {
            $file = $gallery->root() . ($rel === '' ? '' : '/' . $rel) . '/.playlist.m3u';
            $real = realpath($file);
            if ($real !== false && is_file($real) && str_starts_with($real, $gallery->root() . DIRECTORY_SEPARATOR)) {
                return $real;
            }
        }
        return null;
    }

    /** Signature d'un chemin local, pour l'adresse « ?music=… ». */
    public static function sign(string $path, string $cacheDir): string
    {
        return hash_hmac('sha256', $path, self::key($cacheDir));
    }

    /** Chemin local désigné par une adresse « ?music=… » valide, sinon null. */
    public static function verify(string $encoded, string $sig, string $cacheDir): ?string
    {
        $path = base64_decode(strtr($encoded, '-_', '+/'), true);
        if ($path === false || $path === '' || !hash_equals(self::sign($path, $cacheDir), $sig)) {
            return null;
        }
        return self::isAudioFile($path) ? $path : null;
    }

    public static function mime(string $file): string
    {
        return match (strtolower(pathinfo($file, PATHINFO_EXTENSION))) {
            'mp3' => 'audio/mpeg',
            'ogg', 'oga', 'opus' => 'audio/ogg',
            'flac' => 'audio/flac',
            'wav' => 'audio/wav',
            'm4a', 'aac' => 'audio/mp4',
            default => 'application/octet-stream',
        };
    }

    /** Origines (schéma://hôte[:port]) autorisées par l'option « musicOrigins ». @return list<string> */
    public static function origins(array $options): array
    {
        $found = [];
        foreach (is_array($options['musicOrigins'] ?? null) ? $options['musicOrigins'] : [] as $origin) {
            if (is_string($origin) && preg_match('#^https?://[a-z0-9.-]+(:\d{1,5})?$#i', $origin)) {
                $found[strtolower($origin)] = true;
            }
        }
        return array_map('strval', array_keys($found));
    }

    // ------------------------------------------------------------------ interne

    private static function resolve(string $line, string $dir, Gallery $gallery, array $server, array $options, string $cacheDir): ?string
    {
        $local = !empty($options['localMusic']);
        $base = App::basePathOf($server);

        if (preg_match('#^([a-z][a-z0-9+.-]*)://#i', $line, $m)) {
            if (!in_array(strtolower($m[1]), ['http', 'https'], true)) {
                return null;
            }
            $parts = parse_url($line);
            if (!is_array($parts) || !isset($parts['host'], $parts['path']) || !self::audioPath($parts['path'])) {
                return null;
            }
            $origin = strtolower($parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : ''));
            $host = strtolower($parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : ''));
            if ($host === strtolower((string) ($server['HTTP_HOST'] ?? '-'))) {
                return $parts['path'] . (isset($parts['query']) ? '?' . $parts['query'] : '');
            }
            return in_array($origin, self::origins($options), true) ? $line : null;
        }
        if (str_contains($line, '\\') || preg_match('/[\x00-\x1F]/', $line)) {
            return null;
        }
        if ($local && str_starts_with($line, '~/')) {
            $home = getenv('HOME');
            $line = is_string($home) && $home !== '' ? rtrim($home, '/') . substr($line, 1) : $line;
        }
        $abs = $line !== '' && $line[0] === '/' ? $line : $dir . DIRECTORY_SEPARATOR . $line;
        $real = realpath($abs);
        if ($real !== false && self::isAudioFile($real)) {
            $root = $gallery->root();
            if (str_starts_with($real, $root . DIRECTORY_SEPARATOR)) {
                $rel = str_replace(DIRECTORY_SEPARATOR, '/', substr($real, strlen($root) + 1));
                return $gallery->audio($rel) !== null ? $base . implode('/', array_map('rawurlencode', explode('/', $rel))) : null;
            }
            if ($local) {
                return '?music=' . rtrim(strtr(base64_encode($real), '+/', '-_'), '=') . '&sig=' . self::sign($real, $cacheDir);
            }
        }
        // Site web : « /musique/a.mp3 » est une adresse du même site (« //hôte/… » n'en est pas une).
        if (!$local && $line[0] === '/' && !str_starts_with($line, '//') && self::audioPath($line)) {
            return $line;
        }
        return null;
    }

    private static function audioPath(string $path): bool
    {
        return in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), Gallery::AUDIO_EXTENSIONS, true)
            && !preg_match('#(^|/)\.\.?(/|$)#', $path) && !preg_match('/[\x00-\x1F\x7F\\\\]/', $path);
    }

    private static function isAudioFile(string $path): bool
    {
        return is_file($path) && in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), Gallery::AUDIO_EXTENSIONS, true);
    }

    private static function key(string $cacheDir): string
    {
        $file = $cacheDir . '/music.key';
        $key = is_file($file) ? (string) @file_get_contents($file) : '';
        if (strlen($key) < 32) {
            $key = bin2hex(random_bytes(32));
            @mkdir($cacheDir, 0775, true);
            $tmp = $file . '.' . bin2hex(random_bytes(4));
            if (@file_put_contents($tmp, $key) !== false) {
                @chmod($tmp, 0600);
                @rename($tmp, $file);
            }
        }
        return $key;
    }
}
