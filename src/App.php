<?php

declare(strict_types=1);

namespace Stereo3DGallery;

use Throwable;

/**
 * Point d'entrée : un dossier de photos -> galerie + visionneuse.
 *
 *   exit(App::run(__DIR__) === false ? 0 : 0);   // voir dist/index.php
 *
 * Options : title, cacheDir, thumbWidth, thumbHeight, passthrough (laisser le serveur interne de PHP
 * servir lui-même les images d'origine ; vrai par défaut avec « php -S »).
 */
final class App
{
    private const ASSETS = [
        'viewer.js' => 'application/javascript; charset=utf-8',
        'stereo-layout.js' => 'application/javascript; charset=utf-8',
        'viewer.css' => 'text/css; charset=utf-8',
        'favicon.svg' => 'image/svg+xml',
    ];

    /** Envoie la réponse. Retourne false si le serveur interne doit servir le fichier demandé (routeur). */
    public static function run(string $root, array $options = []): bool
    {
        $response = self::respond($_GET, $_SERVER, $root, $options);
        if ($response === null) {
            return false;
        }
        $response->send(($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'HEAD');
        return true;
    }

    /**
     * @param array<string, mixed> $get
     * @param array<string, mixed> $server
     * @param array<string, mixed> $options
     */
    public static function respond(array $get, array $server, string $root, array $options = []): ?Response
    {
        $method = (string) ($server['REQUEST_METHOD'] ?? 'GET');
        if (!in_array($method, ['GET', 'HEAD'], true)) {
            return self::text(405, 'Méthode non autorisée.', ['Allow' => 'GET, HEAD']);
        }
        try {
            $gallery = new Gallery($root);
        } catch (Throwable $e) {
            return self::text(500, 'Dossier de photos invalide.');
        }
        $passthrough = $options['passthrough'] ?? (PHP_SAPI === 'cli-server');
        if ($passthrough) {
            if (self::isStaticImageRequest($gallery, $server)) {
                return null;
            }
            // Avec « php -S » et un routeur, toute autre URL que la page elle-même est inconnue.
            $path = parse_url((string) ($server['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
            if (!in_array($path, ['/', '/index.php', false, null], true)) {
                return self::text(404, 'Page introuvable.');
            }
        }
        if (isset($get['asset'])) {
            return self::asset((string) $get['asset'], $server);
        }
        if (isset($get['thumb'])) {
            return self::thumbnail($gallery, (string) $get['thumb'], $get, $server, $options);
        }
        return self::page($gallery, (string) ($get['dir'] ?? ''), $server, $options);
    }

    // ------------------------------------------------------------------ routes

    private static function isStaticImageRequest(Gallery $gallery, array $server): bool
    {
        $path = parse_url((string) ($server['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
        $rel = Gallery::cleanRelative(ltrim(rawurldecode(is_string($path) ? $path : '/'), '/'));
        return $rel !== null && $rel !== '' && $gallery->file($rel) !== null;
    }

    private static function asset(string $name, array $server): Response
    {
        $type = self::ASSETS[$name] ?? null;
        $file = dirname(__DIR__) . '/assets/' . $name;
        if ($type === null || !is_file($file)) {
            return self::text(404, 'Ressource introuvable.');
        }
        return self::cacheable(
            new Response(200, ['Content-Type' => $type, 'Cache-Control' => 'public, max-age=3600'], null, $file),
            $file,
            $server
        );
    }

    private static function thumbnail(Gallery $gallery, string $rel, array $get, array $server, array $options): Response
    {
        $file = $gallery->file($rel);
        if ($file === null) {
            return self::text(404, 'Photo introuvable.');
        }
        $layout = StereoLayout::fromFilename(basename($file));
        $cacheDir = self::cacheDir($gallery->root(), $options);
        $thumbs = new Thumbnailer(
            $cacheDir,
            (int) ($options['thumbWidth'] ?? 480),
            (int) ($options['thumbHeight'] ?? 360)
        );
        $path = $thumbs->ensure($file, $layout);
        // Sans GD, on retombe sur l'image d'origine (lente, mais la galerie reste utilisable).
        $served = $path ?? $file;
        $mime = $path !== null ? 'image/jpeg' : (self::mimeOf($file));
        $cache = isset($get['v']) ? 'public, max-age=31536000, immutable' : 'public, max-age=3600';
        return self::cacheable(
            new Response(200, ['Content-Type' => $mime, 'Cache-Control' => $cache], null, $served),
            $served,
            $server
        );
    }

    private static function page(Gallery $gallery, string $dir, array $server, array $options): Response
    {
        $skip = [];
        $cacheReal = realpath(self::cacheDir($gallery->root(), $options));
        if ($cacheReal !== false) {
            $skip[] = $cacheReal;
        }
        $listing = $gallery->listing($dir, $skip);
        $t = Messages::fr();
        if ($listing === null) {
            return self::text(404, $t['not_found']);
        }
        $rel = (string) Gallery::cleanRelative($dir);
        $base = self::basePath($server);
        $maxW = (int) ($options['thumbWidth'] ?? 480);
        $maxH = (int) ($options['thumbHeight'] ?? 360);

        $photos = [];
        foreach ($listing['photos'] as $photo) {
            [$tw, $th] = Thumbnailer::targetSize($photo->layout, $photo->width, $photo->height, $maxW, $maxH);
            $photos[] = [
                'name' => $photo->name,
                'path' => $photo->path,
                'url' => $base . implode('/', array_map('rawurlencode', explode('/', $photo->path))),
                'thumb' => '?thumb=' . self::q($photo->path) . '&v=' . $photo->mtime,
                'tw' => $tw,
                'th' => $th,
                'layout' => $photo->layout->value,
                'stereo' => $photo->layout->isStereo(),
                'title' => $photo->title(),
                'alt' => $photo->alt(),
            ];
        }
        $crumbs = [];
        $acc = '';
        foreach ($rel === '' ? [] : explode('/', $rel) as $segment) {
            $acc = $acc === '' ? $segment : "$acc/$segment";
            $crumbs[] = ['name' => $segment, 'path' => $acc];
        }
        $title = (string) ($options['title'] ?? 'Galerie stéréo 3D');
        $js = [];
        foreach ($t as $key => $value) {
            if (str_starts_with($key, 'js.')) {
                $js[substr($key, 3)] = $value;
            }
        }
        $modeLabels = [];
        foreach (Messages::modes() as $mode) {
            $modeLabels[$mode['id']] = $t['mode_' . $mode['id']];
        }
        $view = [
            't' => $t,
            'title' => $title,
            'pageTitle' => ($rel === '' ? '' : basename($rel) . ' – ') . $title,
            'rel' => $rel,
            'crumbs' => $crumbs,
            'folders' => $listing['folders'],
            'photos' => $photos,
            'modes' => Messages::modes(),
            'data' => ['photos' => $photos, 'i18n' => $js, 'modeLabels' => $modeLabels],
            'assetVersion' => static fn (string $name): int => (int) @filemtime(dirname(__DIR__) . '/assets/' . $name),
        ];
        return new Response(
            200,
            ['Content-Type' => 'text/html; charset=utf-8', 'Cache-Control' => 'no-cache'] + self::securityHeaders(),
            self::render($view)
        );
    }

    // ------------------------------------------------------------------ helpers

    /** @param array<string, mixed> $view */
    private static function render(array $view): string
    {
        extract($view, EXTR_SKIP);
        $e = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $q = static fn (string $path): string => self::q($path);
        $fmt = static fn (string $s, array $vars): string => strtr($s, $vars);
        ob_start();
        require dirname(__DIR__) . '/templates/page.php';
        return (string) ob_get_clean();
    }

    private static function q(string $path): string
    {
        return str_replace('%2F', '/', rawurlencode($path));
    }

    /** URL du dossier qui contient le script, pour construire l'adresse des images d'origine. */
    private static function basePath(array $server): string
    {
        $path = parse_url((string) ($server['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
        $path = is_string($path) && $path !== '' ? $path : '/';
        if (!str_ends_with($path, '/')) {
            $path = dirname($path);
        }
        return rtrim($path, '/') . '/';
    }

    private static function cacheDir(string $root, array $options): string
    {
        $candidates = [];
        if (!empty($options['cacheDir'])) {
            $candidates[] = (string) $options['cacheDir'];
        }
        $env = getenv('STEREO3D_CACHE');
        if (is_string($env) && $env !== '') {
            $candidates[] = $env;
        }
        $id = substr(sha1($root), 0, 12);
        $xdg = getenv('XDG_CACHE_HOME');
        $home = getenv('HOME');
        if (is_string($xdg) && $xdg !== '') {
            $candidates[] = "$xdg/stereo3d-gallery/$id";
        } elseif (is_string($home) && $home !== '') {
            $candidates[] = "$home/.cache/stereo3d-gallery/$id";
        }
        $candidates[] = sys_get_temp_dir() . "/stereo3d-gallery-$id";
        foreach ($candidates as $dir) {
            if ((is_dir($dir) || @mkdir($dir, 0775, true)) && is_writable($dir)) {
                return $dir;
            }
        }
        return end($candidates);
    }

    private static function mimeOf(string $file): string
    {
        return match (strtolower(pathinfo($file, PATHINFO_EXTENSION))) {
            'png' => 'image/png',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
            default => 'image/jpeg',
        };
    }

    /** Ajoute ETag / Last-Modified et répond 304 si le navigateur est à jour. */
    private static function cacheable(Response $response, string $file, array $server): Response
    {
        $mtime = (int) filemtime($file);
        $etag = '"' . sha1($file . '|' . $mtime . '|' . filesize($file)) . '"';
        $response->headers += self::securityHeaders();
        $response->headers['ETag'] = $etag;
        $response->headers['Last-Modified'] = gmdate('D, d M Y H:i:s', $mtime) . ' GMT';
        $ifNone = (string) ($server['HTTP_IF_NONE_MATCH'] ?? '');
        $ifSince = (string) ($server['HTTP_IF_MODIFIED_SINCE'] ?? '');
        if (($ifNone !== '' && $ifNone === $etag) || ($ifNone === '' && $ifSince !== '' && strtotime($ifSince) >= $mtime)) {
            return new Response(304, $response->headers);
        }
        return $response;
    }

    /** @return array<string, string> */
    private static function securityHeaders(): array
    {
        return [
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'same-origin',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; script-src 'self'; "
                . "style-src 'self'; base-uri 'none'; form-action 'none'; frame-ancestors 'none'",
        ];
    }

    /** @param array<string, string> $headers */
    private static function text(int $status, string $message, array $headers = []): Response
    {
        return new Response(
            $status,
            ['Content-Type' => 'text/plain; charset=utf-8'] + $headers + self::securityHeaders(),
            $message . "\n"
        );
    }
}
