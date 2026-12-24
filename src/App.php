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
 * servir lui-même les images d'origine ; vrai par défaut avec « php -S »), et pour les diaporamas :
 *   - editor : true, false, une fonction (« l'utilisateur est-il éditeur ? ») ou un objet Editor
 *     (connexion par mot de passe). Seul l'éditeur crée, modifie ou supprime des diaporamas ;
 *   - slideshowDir : dossier des fichiers « *.diaporama.json » (par défaut la racine de la galerie) ;
 *   - share : proposer le partage d'un diaporama par son lien (vrai par défaut ; faux en local) ;
 *   - maxRangePhotos : plafond du nombre de photos d'une période (5000 par défaut) ;
 *   - audioMaxBytes : taille maximale d'un fichier son téléversé par l'éditeur (50 Mo par défaut) ;
 *   - mediaMaxBytes : taille maximale d'une photo ou d'une vidéo importée par l'éditeur (2 Gio par défaut) ;
 *   - libDir : dossier de la bibliothèque (dépôt git). Si présent, l'éditeur voit un bouton « Mettre à jour la
 *     galerie » qui lance « git pull --ff-only » dans ce dossier.
 */
final class App
{
    private const ASSETS = [
        'viewer.js' => 'application/javascript; charset=utf-8',
        'stereo-layout.js' => 'application/javascript; charset=utf-8',
        'viewer.css' => 'text/css; charset=utf-8',
        'duration.js' => 'application/javascript; charset=utf-8',
        'chrome.js' => 'application/javascript; charset=utf-8',
        'filters.js' => 'application/javascript; charset=utf-8',
        'selection.js' => 'application/javascript; charset=utf-8',
        'ui-core.js' => 'application/javascript; charset=utf-8',
        'playlist.js' => 'application/javascript; charset=utf-8',
        'world-map.js' => 'application/javascript; charset=utf-8',
        'ui.css' => 'text/css; charset=utf-8',
        'lang.js' => 'application/javascript; charset=utf-8',
        'favicon.svg' => 'image/svg+xml',
    ];

    /** Envoie la réponse. Retourne false si le serveur interne doit servir le fichier demandé (routeur). */
    public static function run(string $root, array $options = []): bool
    {
        $body = null;
        $server = $_SERVER;
        $upload = null;
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            if (in_array($_GET['api'] ?? '', ['upload', 'upload-media'], true)) {
                // Un fichier son, une photo ou une vidéo : copié par morceaux dans un fichier temporaire (jamais entièrement en mémoire).
                $max = ($_GET['api'] ?? '') === 'upload-media'
                    ? (int) ($options['mediaMaxBytes'] ?? MediaUpload::DEFAULT_MAX)
                    : (int) ($options['audioMaxBytes'] ?? AudioUpload::DEFAULT_MAX);
                $upload = tempnam(sys_get_temp_dir(), 's3d-up-');
                $in = fopen('php://input', 'rb');
                $out = $upload === false ? false : fopen($upload, 'wb');
                if ($in !== false && $out !== false) {
                    stream_copy_to_stream($in, $out, $max + 1);
                    fclose($out);
                    $server['S3D_UPLOAD'] = $upload;
                }
                if ($in !== false) {
                    fclose($in);
                }
                $body = '';
            } else {
                $body = (string) file_get_contents('php://input', false, null, 0, Slideshows::MAX_BYTES + 1);
            }
        }
        $response = self::respond($_GET, $server, $root, $options, $body);
        if (is_string($upload) && is_file($upload)) {
            @unlink($upload); // si la requête n'a pas été retenue (refus), rien ne traîne
        }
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
     * @param ?string $body corps de la requête (POST)
     */
    public static function respond(array $get, array $server, string $root, array $options = [], ?string $body = null): ?Response
    {
        $method = (string) ($server['REQUEST_METHOD'] ?? 'GET');
        if (!in_array($method, ['GET', 'HEAD', 'POST'], true)) {
            return self::text(405, 'Méthode non autorisée.', ['Allow' => 'GET, HEAD, POST']);
        }
        try {
            $gallery = new Gallery($root);
        } catch (Throwable $e) {
            return self::text(500, 'Dossier de photos invalide.');
        }
        $passthrough = $options['passthrough'] ?? (PHP_SAPI === 'cli-server');
        if ($passthrough) {
            $static = self::staticRequest($gallery, $server);
            if ($static === 'image') {
                return null;
            }
            if (is_array($static)) { // vidéo ou son : le serveur interne de PHP ne gère pas les requêtes par plages
                return self::ranged($static[0], $static[1], $server);
            }
            // Avec « php -S » et un routeur, toute autre URL que la page elle-même est inconnue.
            $path = parse_url((string) ($server['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
            if (!in_array($path, ['/', '/index.php', false, null], true)) {
                return self::text(404, 'Page introuvable.');
            }
        }
        if ($method === 'POST') {
            return self::post($gallery, $get, $server, $options, (string) $body);
        }
        if (isset($get['asset'])) {
            return self::asset((string) $get['asset'], $server);
        }
        if (isset($get['music'])) {
            return self::localMusic($gallery, $get, $server, $options);
        }
        if (isset($get['thumb'])) {
            return self::thumbnail($gallery, (string) $get['thumb'], $get, $server, $options);
        }
        if (isset($get['view'])) {
            return self::view($gallery, (string) $get['view'], $get, $server, $options);
        }
        if (isset($get['login'])) {
            return self::loginPage($options, $server, false, $get);
        }
        return self::page($gallery, $get, $server, $options);
    }

    // ------------------------------------------------------------------ routes

    /**
     * Requête directe d'un fichier de la galerie : « image » (le serveur interne peut l'envoyer seul),
     * [chemin, type] pour une vidéo ou un son (à servir par plages d'octets), ou null.
     *
     * @return 'image'|array{0: string, 1: string}|null
     */
    private static function staticRequest(Gallery $gallery, array $server): string|array|null
    {
        $path = parse_url((string) ($server['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
        $rel = Gallery::cleanRelative(ltrim(rawurldecode(is_string($path) ? $path : '/'), '/'));
        if ($rel === null || $rel === '') {
            return null;
        }
        $file = $gallery->file($rel);
        if ($file !== null) {
            return Gallery::isVideoName($file) ? [$file, self::mimeOf($file)] : 'image';
        }
        $audio = $gallery->audio($rel);
        return $audio !== null ? [$audio, Music::mime($audio)] : null;
    }

    /** Fichier envoyé en entier (200) ou par plage (206, 416) selon l'en-tête Range. */
    private static function ranged(string $file, string $type, array $server): Response
    {
        $size = (int) filesize($file);
        $headers = ['Content-Type' => $type, 'Accept-Ranges' => 'bytes', 'Cache-Control' => 'private, max-age=3600'] + self::securityHeaders();
        $range = (string) ($server['HTTP_RANGE'] ?? '');
        if (preg_match('/^bytes=(\d*)-(\d*)$/', $range, $m) === 1 && ($m[1] !== '' || $m[2] !== '')) {
            if ($m[1] === '') {
                $start = max(0, $size - (int) $m[2]);
                $end = $size - 1;
            } else {
                $start = (int) $m[1];
                $end = $m[2] === '' ? $size - 1 : min((int) $m[2], $size - 1);
            }
            if ($size === 0 || $start >= $size || $start > $end) {
                return new Response(416, ['Content-Range' => "bytes */$size"] + $headers);
            }
            return new Response(206, ['Content-Range' => "bytes $start-$end/$size"] + $headers, null, $file, $start, $end - $start + 1);
        }
        return new Response(200, $headers, null, $file);
    }

    private static function asset(string $name, array $server): Response
    {
        $type = self::ASSETS[$name] ?? null;
        if ($type === null && preg_match('#^world/\d{1,2}-\d\.js$#', $name) === 1) {
            $type = 'application/javascript; charset=utf-8'; // tuiles de détail de la carte
        }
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
        $p = self::profiles($cacheDir, $options)->get()['thumb'];
        $thumbs = new Thumbnailer($cacheDir, $p['width'], $p['height'], $p['quality']);
        $path = $thumbs->ensure($file, $layout);
        if ($path === null && Gallery::isVideoName($file)) {
            return self::text(404, 'Vignette indisponible.');
        }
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

    /**
     * Vignette : le serveur la fabrique, sauf s'il en est incapable (AVIF sans décodeur, vidéo sans ffmpeg) ;
     * le navigateur prend alors l'original, qu'il sait afficher, ou sa première image pour une vidéo.
     */
    private static function thumbUrl(Photo $photo): string
    {
        if (Thumbnailer::canThumbnail($photo->absolute)) {
            return '?thumb=' . self::q($photo->path) . '&v=' . $photo->mtime;
        }
        return $photo->kind === 'video' ? '' : '?thumb=' . self::q($photo->path) . '&v=' . $photo->mtime;
    }

    /**
     * Quand le serveur ne fabrique pas la vignette (l'original est alors servi), le navigateur doit n'en montrer
     * que la vue gauche : « x » (côte à côte) ou « y » (haut-bas). Chaîne vide quand la vignette est déjà recadrée.
     */
    private static function thumbCrop(Photo $photo): string
    {
        if (!$photo->layout->isStereo() || ($photo->kind !== 'video' && Thumbnailer::canThumbnail($photo->absolute))) {
            return '';
        }
        return in_array($photo->layout, [StereoLayout::HalfTab, StereoLayout::FullTab], true) ? 'y' : 'x';
    }

    /** Adresse de la vue réduite, ou chaîne vide si l'original tient déjà dans le profil (ou est une vidéo). */
    private static function viewUrl(Photo $photo, array $box): string
    {
        if ($photo->kind === 'video' || !Thumbnailer::canThumbnail($photo->absolute)) {
            return '';
        }
        $w = $photo->width;
        $h = $photo->height;
        if ($w <= $box[0] && $h <= $box[1]) {
            return '';
        }
        return '?view=' . self::q($photo->path) . '&v=' . $photo->mtime;
    }

    /**
     * Vue pour la visionneuse : la photo ramenée dans la boîte du profil « view » (jamais une taille choisie par
     * le visiteur). Si elle y tient déjà, ou si le serveur ne sait pas la lire, c'est l'original qui est servi.
     */
    private static function view(Gallery $gallery, string $rel, array $get, array $server, array $options): Response
    {
        $file = $gallery->file($rel);
        if ($file === null || Gallery::isVideoName($file)) {
            return self::text(404, 'Photo introuvable.');
        }
        $cacheDir = self::cacheDir($gallery->root(), $options);
        $p = self::profiles($cacheDir, $options)->get()['view'];
        $path = (new Thumbnailer($cacheDir, $p['width'], $p['height'], $p['quality']))->view($file);
        $served = $path ?? $file;
        $mime = $path !== null ? 'image/jpeg' : self::mimeOf($file);
        $cache = isset($get['v']) ? 'public, max-age=31536000, immutable' : 'public, max-age=3600';
        return self::cacheable(
            new Response(200, ['Content-Type' => $mime, 'Cache-Control' => $cache], null, $served),
            $served,
            $server
        );
    }

    private static function profiles(string $cacheDir, array $options): ImageProfiles
    {
        $defaults = ImageProfiles::normalize([
            'thumb' => ['width' => $options['thumbWidth'] ?? null, 'height' => $options['thumbHeight'] ?? null],
        ]);
        return new ImageProfiles($cacheDir, $defaults);
    }

    /**
     * Page de galerie : un dossier (?dir=), une période (?from=&to=) ou un diaporama enregistré (?show=).
     *
     * @param array<string, mixed> $get
     */
    /** Morceau d'un fichier local hors galerie (mode local seulement), désigné par une adresse signée. */
    private static function localMusic(Gallery $gallery, array $get, array $server, array $options): Response
    {
        if (empty($options['localMusic'])) {
            return self::text(404, 'Ressource introuvable.');
        }
        $path = Music::verify((string) $get['music'], (string) ($get['sig'] ?? ''), self::cacheDir($gallery->root(), $options));
        if ($path === null) {
            return self::text(404, 'Ressource introuvable.');
        }
        return self::ranged($path, Music::mime($path), $server);
    }

    private static function page(Gallery $gallery, array $get, array $server, array $options): Response
    {
        $skip = [];
        $cacheReal = realpath(self::cacheDir($gallery->root(), $options));
        if ($cacheReal !== false) {
            $skip[] = $cacheReal;
        }
        $gallery->useMedia(new Media(self::cacheDir($gallery->root(), $options)));
        $lang = Messages::negotiate($get, $server);
        $t = Messages::for($lang);
        $isEditor = self::isEditor($options);
        $share = (bool) ($options['share'] ?? true);
        $store = self::store($gallery, $options);
        $strings = static fn (string $k): string => is_string($get[$k] ?? null) ? trim((string) $get[$k]) : '';

        $rel = '';
        $folders = [];
        $list = [];          // list<Photo>
        $sections = [];      // list<array{heading: ?string, date: ?string, photos: list<Photo>}>
        $days = [];
        $notice = null;
        $slideshow = null;
        $showEntries = null; // en mode diaporama : photos et éléments spéciaux mêlés
        $mode = 'dir';
        $dateNav = []; // voisins datés du dossier courant (précédent / suivant)
        $crumbLabel = null;
        $audio = null;
        $music = [];
        $from = $strings('from');
        $to = $strings('to');

        if (isset($get['show'])) {
            $mode = 'show';
            $id = $strings('show');
            $saved = $store->load($id);
            if ($saved === null) {
                return self::text(404, $t['slideshow_not_found']);
            }
            $showEntries = []; // photos et éléments spéciaux (messages, changements de lieu), dans l'ordre de lecture
            foreach ($saved['photos'] as $entry) {
                if (is_array($entry)) {
                    $showEntries[] = $entry;
                    continue;
                }
                $photo = $gallery->photo($entry);
                if ($photo !== null) {
                    $list[] = $photo;
                    $showEntries[] = $photo;
                }
            }
            $missing = count(Slideshows::paths($saved['photos'])) - count($list);
            $notice = $missing > 0 ? strtr($t['slideshow_missing'], ['{n}' => (string) $missing]) : null;
            $sections[] = ['heading' => null, 'date' => null, 'photos' => $list];
            $slideshow = [
                'id' => $id, 'title' => $saved['title'], 'interval' => $saved['interval'], 'loop' => $saved['loop'], 'version' => $saved['version'],
                'count' => count($list), 'paths' => Slideshows::paths($saved['photos']),
            ];
            $cacheDirShow = self::cacheDir($gallery->root(), $options);
            $music = Music::tracks($store->playlistFile($id), $gallery, $server, $options, $cacheDirShow);
            if (self::isEditor($options)) {
                $audio = [
                    'tracks' => AudioList::describe($store->playlistFile($id), $gallery, $server, $options, $cacheDirShow),
                    'library' => $gallery->audioFiles(),
                    'maxBytes' => (int) ($options['audioMaxBytes'] ?? AudioUpload::DEFAULT_MAX),
                    'mediaMaxBytes' => (int) ($options['mediaMaxBytes'] ?? MediaUpload::DEFAULT_MAX),
                ];
            }
            $crumbLabel = $saved['title'];
        } elseif ($from !== '' || $to !== '') {
            $mode = 'range';
            $okFrom = $from === '' || Slideshows::validDate($from);
            $okTo = $to === '' || Slideshows::validDate($to);
            if (!$okFrom || !$okTo || ($from !== '' && $to !== '' && $from > $to)) {
                $notice = $t['range_invalid'];
            } else {
                $lo = $from === '' ? '0000-01-01' : $from;
                $hi = $to === '' ? '9999-12-31' : $to;
                $explicit = isset($get['sel']);
                $chosen = [];
                foreach (is_array($get['days'] ?? null) ? $get['days'] : [] as $d) {
                    if (is_string($d)) {
                        $chosen[$d] = true;
                    }
                }
                $cap = max(1, (int) ($options['maxRangePhotos'] ?? 5000));
                $total = 0;
                foreach ($gallery->days($lo, $hi, $skip) as $day) {
                    $included = !$explicit || isset($chosen[$day['date']]);
                    $days[] = [
                        'date' => $day['date'], 'label' => (string) Messages::longDate($day['date'], $t),
                        'count' => $day['count'], 'included' => $included,
                    ];
                    if (!$included) {
                        continue;
                    }
                    if ($total + $day['count'] > $cap) {
                        $notice = $t['range_truncated'];
                        break;
                    }
                    $dayPhotos = $gallery->dayPhotos($day['date'], $skip);
                    $total += count($dayPhotos);
                    $list = array_merge($list, $dayPhotos);
                    $sections[] = ['heading' => (string) Messages::longDate($day['date'], $t), 'date' => $day['date'], 'photos' => $dayPhotos];
                }
                if ($days === []) {
                    $notice = $t['range_none'];
                }
            }
            $crumbLabel = $from !== '' && $to !== ''
                ? strtr($t['range_label'], ['{from}' => $from, '{to}' => $to])
                : ($from !== '' ? strtr($t['range_open_from'], ['{from}' => $from]) : strtr($t['range_open_to'], ['{to}' => $to]));
        } else {
            $listing = $gallery->listing($strings('dir'), $skip);
            if ($listing === null) {
                return self::text(404, $t['not_found']);
            }
            $rel = (string) Gallery::cleanRelative($strings('dir'));
            $near = $gallery->adjacent($rel, $skip);
            if ($near !== null && ($near['prev'] !== null || $near['next'] !== null)) {
                $label = static function (string $path) use ($near, $t): string {
                    $p = array_map('intval', explode('/', $path));
                    if ($near['level'] === 'day') {
                        return (string) Messages::dateText($t, $p[0], $p[1], $p[2], true);
                    }
                    $months = explode('|', $t['months']);
                    return $near['level'] === 'month' ? Messages::fill($t['fmt_month'], ['month' => $months[$p[1] - 1] ?? '', 'y' => $p[0]]) : (string) $p[0];
                };
                foreach (['prev', 'next'] as $side) {
                    if ($near[$side] !== null) {
                        $dateNav[$side] = [
                            'path' => $near[$side], 'label' => $label($near[$side]),
                            'aria' => Messages::fill($t["nav_{$side}_{$near['level']}"], ['label' => $label($near[$side])]),
                        ];
                    }
                }
            }
            $folders = $listing['folders'];
            $list = $listing['photos'];
            $sections[] = ['heading' => null, 'date' => null, 'photos' => $list];
        }

        $base = self::basePath($server);
        $profiles = self::profiles(self::cacheDir($gallery->root(), $options), $options)->get();
        $maxW = $profiles['thumb']['width'];
        $maxH = $profiles['thumb']['height'];
        $viewBox = [$profiles['view']['width'], $profiles['view']['height']];
        $photos = [];
        $indexOf = [];
        $captions = Captions::forPhotos($list, self::cacheDir($gallery->root(), $options));
        foreach ($showEntries ?? $list as $i => $photo) {
            if (is_array($photo)) { // élément spécial : ni fichier ni vignette
                $photos[] = self::specialView($photo, $t);
                continue;
            }
            $indexOf[spl_object_id($photo)] = $i;
            $photos[] = self::photoJson($photo, $base, $viewBox, $maxW, $maxH, $captions[$photo->path] ?? null, $t);
        }
        $sectionsView = [];
        foreach ($sections as $section) {
            $sectionsView[] = [
                'heading' => $section['heading'],
                'date' => $section['date'],
                'indices' => array_map(static fn (Photo $p): int => $indexOf[spl_object_id($p)], $section['photos']),
            ];
        }
        $crumbs = [];
        if ($crumbLabel !== null) {
            $crumbs[] = ['name' => $crumbLabel, 'path' => ''];
        } else {
            $acc = '';
            foreach ($rel === '' ? [] : explode('/', $rel) as $segment) {
                $acc = $acc === '' ? $segment : "$acc/$segment";
                $crumbs[] = ['name' => $segment, 'path' => $acc];
            }
        }
        $title = (string) ($options['title'] ?? $t['site_title']);
        $js = [];
        foreach ($t as $key => $value) {
            if (str_starts_with($key, 'js.')) {
                $js[substr($key, 3)] = $value;
            }
        }
        $modeLabels = [];
        foreach (Messages::modes() as $mode2) {
            $modeLabels[$mode2['id']] = $t['mode_' . $mode2['id']];
        }
        $editorAuth = ($options['editor'] ?? null) instanceof Editor ? ($isEditor ? 'logout' : 'login') : null;
        $slideshows = $store->all(); // la liste est visible de tous ; seuls les éditeurs peuvent la modifier
        $label = $crumbLabel ?? ($rel === '' ? '' : basename($rel));
        $pageTitle = $label === '' ? $title : "$label – $title";
        $view = [
            't' => $t,
            'title' => $title,
            'pageTitle' => $pageTitle,
            'rel' => $rel,
            'mode' => $mode,
            'crumbs' => $crumbs,
            'dateNav' => $dateNav,
            'folders' => $folders,
            'photos' => $photos,
            'sections' => $sectionsView,
            'notice' => $notice,
            'from' => $from,
            'to' => $to,
            'days' => $days,
            'slideshow' => $slideshow,
            'audio' => $audio,
            'music' => $music,
            'slideshows' => $slideshows,
            'isEditor' => $isEditor,
            'share' => $share,
            'editorAuth' => $editorAuth,
            'canWrite' => $isEditor && $store->writable(),
            'profiles' => $profiles,
            'capabilities' => $isEditor ? Thumbnailer::capabilities() : [],
            'canUpdate' => $isEditor && Updater::available((string) ($options['libDir'] ?? '')),
            'modes' => Messages::modes(),
            'lang' => $lang,
            'languages' => Messages::LANGUAGES,
            'langFields' => self::hiddenFields($get),
            'data' => [
                'photos' => $photos, 'i18n' => $js, 'modeLabels' => $modeLabels,
                'editor' => $isEditor, 'share' => $share, 'canWrite' => $isEditor && $store->writable(),
                'slideshow' => $slideshow, 'slideshows' => $slideshows, 'mode' => $mode, 'music' => $music, 'audio' => $audio,
                'viewmode' => self::viewMode($get),
                'range' => $mode === 'range' ? ['from' => $from, 'to' => $to, 'excluded' => array_values(array_map(
                    static fn (array $d): string => $d['date'],
                    array_filter($days, static fn (array $d): bool => !$d['included'])
                ))] : null,
            ],
            'assetVersion' => static fn (string $name): int => (int) @filemtime(dirname(__DIR__) . '/assets/' . $name),
        ];
        return new Response(
            200,
            ['Content-Type' => 'text/html; charset=utf-8', 'Cache-Control' => 'no-cache'] + self::languageHeaders($get, $lang)
                + self::securityHeaders(true, Music::origins($options)),
            self::render('page', $view)
        );
    }

    /** En-têtes liés à la langue : Vary, et mémorisation du choix explicite (?lang=) dans un cookie. @return array<string, string> */
    private static function languageHeaders(array $get, string $lang): array
    {
        $headers = ['Vary' => 'Accept-Language, Cookie'];
        if (isset($get['lang']) && $get['lang'] === $lang) {
            $headers['Set-Cookie'] = 's3d_lang=' . $lang . '; Path=/; Max-Age=31536000; SameSite=Lax; HttpOnly';
        }
        return $headers;
    }

    /**
     * Paramètres de la requête à conserver (sauf la langue) dans le formulaire du sélecteur de langue.
     * @return list<array{string, string}>
     */
    private static function hiddenFields(array $get): array
    {
        $fields = [];
        foreach ($get as $name => $value) {
            if ($name === 'lang' || !is_string($name)) {
                continue;
            }
            foreach ((array) $value as $one) {
                if (is_string($one)) {
                    $fields[] = [is_array($value) ? $name . '[]' : $name, $one];
                }
            }
        }
        return $fields;
    }

    // ------------------------------------------------------------------ édition (POST)

    private static function isEditor(array $options): bool
    {
        $editor = $options['editor'] ?? false;
        if ($editor instanceof Editor) {
            return $editor->isEditor();
        }
        if ($editor instanceof \Closure || (is_array($editor) && is_callable($editor))) {
            return (bool) $editor();
        }
        return $editor === true;
    }

    /**
     * Élément spécial d'un diaporama tel que le voient les scripts : « kind » vaut « message » ou « place » (jamais
     * « image » ni « video »), sans chemin ni adresse de fichier.
     *
     * @param array<string, mixed> $entry élément normalisé par Slideshows::normalizeSpecial
     * @param array<string, string> $t
     * @return array<string, mixed>
     */
    private static function specialView(array $entry, array $t): array
    {
        if ($entry['type'] === 'message') {
            $title = (string) $entry['title'];
            $text = (string) $entry['text'];
            return [
                'kind' => 'message', 'title' => $title !== '' ? $title : $text, 'text' => $text, 'headline' => $title, 'seconds' => $entry['seconds'],
                'bg' => $entry['bg'], 'alt' => trim($title . ($title !== '' && $text !== '' ? '. ' : '') . $text), 'name' => '',
            ];
        }
        $label = Messages::fill($t['place_label'], ['from' => $entry['from']['name'], 'to' => $entry['to']['name']]);
        return [
            'kind' => 'place', 'title' => $label, 'from' => $entry['from'], 'to' => $entry['to'], 'seconds' => $entry['seconds'],
            'caption' => (string) ($entry['caption'] ?? ''),
            'alt' => Messages::fill($t['place_alt'], ['from' => $entry['from']['name'], 'to' => $entry['to']['name']]) . (($entry['caption'] ?? '') !== '' ? '. ' . $entry['caption'] : ''), 'name' => '',
        ];
    }

    /**
     * Description d'un média pour le JSON de la page (et pour la réponse d'un import).
     *
     * @param array{0: int, 1: int} $viewBox
     * @param array<string, string> $t
     * @return array<string, mixed>
     */
    private static function photoJson(Photo $photo, string $base, array $viewBox, int $maxW, int $maxH, ?string $caption, array $t): array
    {
        [$tw, $th] = Thumbnailer::targetSize($photo->layout, $photo->width, $photo->height, $maxW, $maxH);
        return [
            'name' => $photo->name,
            'path' => $photo->path,
            'url' => $base . implode('/', array_map('rawurlencode', explode('/', $photo->path))),
            'thumb' => self::thumbUrl($photo),
            'view' => self::viewUrl($photo, $viewBox),
            'crop' => self::thumbCrop($photo),
            'tw' => $tw,
            'th' => $th,
            'layout' => $photo->layout->value,
            'stereo' => $photo->layout->isStereo(),
            'kind' => $photo->kind,
            'duration' => (int) round($photo->duration),
            'w' => $photo->width,
            'h' => $photo->height,
            'title' => $photo->title($t),
            'alt' => $photo->alt($t, $caption),
            'altBase' => $photo->alt($t),
            'caption' => $caption ?? '',
            'ts' => $photo->sortTime(),
        ];
    }

    private static function store(Gallery $gallery, array $options): Slideshows
    {
        return new Slideshows((string) ($options['slideshowDir'] ?? $gallery->root()));
    }

    /** Une requête qui modifie quelque chose doit venir de notre propre page. */
    private static function sameOrigin(array $server): bool
    {
        $origin = (string) ($server['HTTP_ORIGIN'] ?? '');
        if ($origin === '') {
            return true; // client sans en-tête Origin (outil en ligne de commande) : la requête reste soumise aux autres contrôles
        }
        $host = parse_url($origin, PHP_URL_HOST);
        $port = parse_url($origin, PHP_URL_PORT);
        $given = is_string($host) ? $host . ($port !== null && $port !== false ? ':' . $port : '') : '';
        return $given !== '' && strcasecmp($given, (string) ($server['HTTP_HOST'] ?? '')) === 0;
    }

    private static function post(Gallery $gallery, array $get, array $server, array $options, string $body): Response
    {
        if (isset($get['login']) || isset($get['logout'])) {
            return self::authentication($get, $server, $options, $body);
        }
        if (isset($get['update'])) {
            return self::update($server, $options);
        }
        $api = (string) ($get['api'] ?? '');
        if (!in_array($api, ['save', 'delete', 'profiles', 'purge', 'create', 'add', 'files-delete', 'audio-save', 'upload', 'ping', 'duplicate', 'caption', 'geocode', 'upload-media'], true)) {
            return self::text(404, 'Page introuvable.');
        }
        if (!self::isEditor($options)) {
            return self::json(403, ['error' => 'forbidden']);
        }
        if ($api === 'ping') { // signal de présence : la session éditeur a été rouverte (donc prolongée) par isEditor()
            return self::json(200, ['ok' => true]);
        }
        if ($api === 'upload') {
            return self::upload($gallery, $server, $options);
        }
        if ($api === 'upload-media') {
            return self::uploadMedia($gallery, $get, $server, $options);
        }
        $type = strtolower((string) ($server['CONTENT_TYPE'] ?? $server['HTTP_CONTENT_TYPE'] ?? ''));
        if (!str_starts_with($type, 'application/json') || ($server['HTTP_X_STEREO3D'] ?? '') !== '1' || !self::sameOrigin($server)) {
            return self::json(400, ['error' => 'invalid']);
        }
        $data = strlen($body) <= Slideshows::MAX_BYTES ? json_decode($body, true, 8) : null;
        if (!is_array($data)) {
            return self::json(400, ['error' => 'invalid']);
        }
        if ($api === 'geocode') { // recherche d'un lieu par son nom (éditeurs seulement ; la requête part du serveur)
            $found = Geocoder::search(is_string($data['q'] ?? null) ? $data['q'] : '', Messages::negotiate($get, $server), is_callable($options['geocoder'] ?? null) ? $options['geocoder'] : null);
            return isset($found['error'])
                ? self::json($found['error'] === 'invalid' ? 400 : 502, ['error' => $found['error']])
                : self::json(200, ['ok' => true, 'places' => $found]);
        }
        if ($api === 'profiles' || $api === 'purge') {
            return self::imageSettings($api, $data, $gallery, $options);
        }
        $store = self::store($gallery, $options);
        if ($api === 'files-delete') {
            $paths = is_array($data['paths'] ?? null) ? array_values($data['paths']) : [];
            $result = Trash::move($gallery, $paths);
            return self::json(200, ['ok' => $result['failed'] === []] + $result);
        }
        if ($api === 'caption') {
            $path = is_string($data['path'] ?? null) ? $gallery->file($data['path']) : null;
            if ($path === null || !is_string($data['text'] ?? null)) {
                return self::json(400, ['error' => 'invalid']);
            }
            $result = Captions::write($path, $data['text']);
            return isset($result['error'])
                ? self::json($result['error'] === 'invalid' ? 400 : 500, ['error' => $result['error']])
                : self::json(200, ['ok' => true, 'caption' => $result['caption']]);
        }
        $id = null;
        if (isset($data['id'])) {
            if (!is_string($data['id']) || !Slideshows::validId($data['id'])) {
                return self::json(400, ['error' => 'invalid']);
            }
            $id = $data['id'];
        }
        if ($api === 'delete') {
            if ($id === null || !$store->delete($id)) {
                return self::json(404, ['error' => 'not_found']);
            }
            return self::json(200, ['ok' => true, 'slideshows' => $store->all()]);
        }
        if ($api === 'audio-save') {
            if ($id === null || $store->load($id) === null) {
                return self::json(404, ['error' => 'not_found']);
            }
            $result = AudioList::write($store->playlistFile($id), is_array($data['entries'] ?? null) ? array_values($data['entries']) : [], $gallery);
            if (isset($result['error'])) {
                return self::json($result['error'] === 'invalid' ? 400 : 500, ['error' => $result['error']]);
            }
            $cacheDir = self::cacheDir($gallery->root(), $options);
            return self::json(200, ['ok' => true, 'tracks' => AudioList::describe($store->playlistFile($id), $gallery, $server, $options, $cacheDir)]);
        }
        if ($api === 'add') {
            $paths = is_array($data['paths'] ?? null) ? array_values($data['paths']) : [];
            $result = $id === null ? ['error' => 'invalid'] : $store->add($id, $paths, $gallery);
        } elseif ($api === 'duplicate') {
            $result = $id === null ? ['error' => 'invalid'] : $store->duplicate($id, is_string($data['title'] ?? null) ? $data['title'] : '', $gallery);
        } elseif ($api === 'create') {
            $id = null; // « create » ne remplace jamais un diaporama existant
            $result = $store->save($data, $gallery, null);
        } else {
            $version = is_string($data['version'] ?? null) ? $data['version'] : null;
            $result = $id === null ? $store->save($data, $gallery, null) : $store->save($data, $gallery, $id, $version);
        }
        if (isset($result['error'])) {
            $status = ['invalid' => 400, 'empty' => 422, 'not_found' => 404, 'not_writable' => 500, 'conflict' => 409][$result['error']] ?? 400;
            return self::json($status, ['error' => $result['error']]);
        }
        return self::json(200, ['ok' => true, 'slideshows' => $store->all()] + $result);
    }

    /** Dépôt d'un fichier son (corps brut, nom dans « X-Filename »), rangé dans « audio/ ». */
    private static function upload(Gallery $gallery, array $server, array $options): Response
    {
        $tmp = (string) ($server['S3D_UPLOAD'] ?? '');
        if (($server['HTTP_X_STEREO3D'] ?? '') !== '1' || !self::sameOrigin($server) || $tmp === '' || !is_file($tmp)) {
            return self::json(400, ['error' => 'invalid']);
        }
        $name = rawurldecode((string) ($server['HTTP_X_FILENAME'] ?? ''));
        $result = AudioUpload::store($gallery, $tmp, $name, (int) ($options['audioMaxBytes'] ?? AudioUpload::DEFAULT_MAX));
        if (isset($result['error'])) {
            return self::json(['invalid' => 400, 'too_large' => 413, 'not_writable' => 500][$result['error']] ?? 400, ['error' => $result['error']]);
        }
        return self::json(200, ['ok' => true, 'path' => $result['path']]);
    }

    /**
     * Import d'une photo ou d'une vidéo dans la bibliothèque (corps brut ; en-têtes : X-Filename, X-Layout, X-Taken,
     * X-Fallback-Taken). Répond avec le chemin retenu et la description du média, prête à insérer dans une liste.
     */
    private static function uploadMedia(Gallery $gallery, array $get, array $server, array $options): Response
    {
        $tmp = (string) ($server['S3D_UPLOAD'] ?? '');
        if (($server['HTTP_X_STEREO3D'] ?? '') !== '1' || !self::sameOrigin($server) || $tmp === '' || !is_file($tmp)) {
            return self::json(400, ['error' => 'invalid']);
        }
        $header = static fn (string $name): ?string => isset($server[$name]) && is_string($server[$name]) ? rawurldecode($server[$name]) : null;
        $result = MediaUpload::store(
            $gallery,
            $tmp,
            (string) $header('HTTP_X_FILENAME'),
            (string) ($header('HTTP_X_LAYOUT') ?? 'auto'),
            $header('HTTP_X_TAKEN'),
            $header('HTTP_X_FALLBACK_TAKEN'),
            (int) ($options['mediaMaxBytes'] ?? MediaUpload::DEFAULT_MAX)
        );
        if (isset($result['error'])) {
            return self::json(['invalid' => 400, 'too_large' => 413, 'not_writable' => 500][$result['error']] ?? 400, ['error' => $result['error']]);
        }
        $photo = $gallery->photo($result['path']);
        if ($photo === null) {
            @unlink($gallery->root() . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $result['path']));
            return self::json(400, ['error' => 'invalid']);
        }
        $profiles = self::profiles(self::cacheDir($gallery->root(), $options), $options)->get();
        $view = self::photoJson(
            $photo, self::basePath($server), [$profiles['view']['width'], $profiles['view']['height']],
            $profiles['thumb']['width'], $profiles['thumb']['height'], null, Messages::for(Messages::negotiate($get, $server))
        );
        return self::json(200, ['ok' => true, 'path' => $result['path'], 'taken' => $result['taken'], 'source' => $result['source'], 'photo' => $view]);
    }

    /** Enregistrement des profils de dimensions, ou vidage du cache des vignettes et des vues (éditeur seulement). */
    private static function imageSettings(string $api, array $data, Gallery $gallery, array $options): Response
    {
        $cacheDir = self::cacheDir($gallery->root(), $options);
        if ($api === 'purge') {
            return self::json(200, ['ok' => true, 'removed' => Thumbnailer::purge($cacheDir)]);
        }
        $profiles = self::profiles($cacheDir, $options);
        $result = $profiles->save($data);
        if (isset($result['error'])) {
            return self::json($result['error'] === 'invalid' ? 400 : 500, ['error' => $result['error']]);
        }
        return self::json(200, ['ok' => true, 'profiles' => $profiles->get()]);
    }

    /** Mode d'affichage demandé par « ?viewmode=ana-rc » (identifiant d'un mode connu), ou null. */
    private static function viewMode(array $get): ?string
    {
        $wanted = $get['viewmode'] ?? null;
        foreach (Messages::modes() as $mode) {
            if ($wanted === $mode['id']) {
                return $mode['id'];
            }
        }
        return null;
    }

    private static function update(array $server, array $options): Response
    {
        $lib = (string) ($options['libDir'] ?? '');
        if ($lib === '') {
            return self::text(404, 'Page introuvable.');
        }
        if (!self::isEditor($options)) {
            return self::text(403, 'Réservé à l\'éditeur.');
        }
        if (!self::sameOrigin($server)) {
            return self::text(400, 'Requête refusée.');
        }
        $result = Updater::run($lib);
        return self::text($result['ok'] ? 200 : 500, ($result['ok'] ? "Mise à jour terminée.\n\n" : "Échec de la mise à jour.\n\n")
            . $result['output'] . "\n\nRechargez la galerie (Ctrl+F5).", ['Cache-Control' => 'no-store']);
    }

    private static function authentication(array $get, array $server, array $options, string $body): Response
    {
        $editor = $options['editor'] ?? null;
        if (!$editor instanceof Editor || !self::sameOrigin($server)) {
            return self::text(404, 'Page introuvable.');
        }
        if (isset($get['logout'])) {
            $editor->logout();
            return new Response(303, ['Location' => '?', 'Cache-Control' => 'no-store'] + self::securityHeaders());
        }
        parse_str($body, $form);
        $password = is_string($form['password'] ?? null) ? $form['password'] : '';
        if ($editor->login($password)) {
            return new Response(303, ['Location' => '?', 'Cache-Control' => 'no-store'] + self::securityHeaders());
        }
        return self::loginPage($options, $server, true, $get);
    }

    private static function loginPage(array $options, array $server, bool $failed = false, array $get = []): Response
    {
        $editor = $options['editor'] ?? null;
        if (!$editor instanceof Editor) {
            return self::text(404, 'Page introuvable.');
        }
        if (!$failed && $editor->isEditor()) {
            return new Response(303, ['Location' => '?', 'Cache-Control' => 'no-store'] + self::securityHeaders());
        }
        $lang = Messages::negotiate($get, $server);
        $t = Messages::for($lang);
        return new Response(
            $failed ? 401 : 200,
            ['Content-Type' => 'text/html; charset=utf-8', 'Cache-Control' => 'no-store'] + self::languageHeaders($get, $lang) + self::securityHeaders(true),
            self::render('login', [
                'lang' => $lang, 'languages' => Messages::LANGUAGES, 'langFields' => self::hiddenFields($get),
                't' => $t, 'title' => (string) ($options['title'] ?? $t['site_title']), 'failed' => $failed,
                'assetVersion' => static fn (string $name): int => (int) @filemtime(dirname(__DIR__) . '/assets/' . $name),
            ])
        );
    }

    /** @param array<string, mixed> $data */
    private static function json(int $status, array $data): Response
    {
        return new Response(
            $status,
            ['Content-Type' => 'application/json; charset=utf-8', 'Cache-Control' => 'no-store'] + self::securityHeaders(),
            json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n"
        );
    }

    // ------------------------------------------------------------------ helpers

    /** @param array<string, mixed> $view */
    private static function render(string $template, array $view): string
    {
        extract($view, EXTR_SKIP);
        $e = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $q = static fn (string $path): string => self::q($path);
        $fmt = static fn (string $s, array $vars): string => strtr($s, $vars);
        ob_start();
        require dirname(__DIR__) . '/templates/' . $template . '.php';
        return (string) ob_get_clean();
    }

    private static function q(string $path): string
    {
        return str_replace('%2F', '/', rawurlencode($path));
    }

    /** URL du dossier qui contient le script, pour construire l'adresse des images d'origine. */
    /** @param array<string, mixed> $server */
    public static function basePathOf(array $server): string
    {
        return self::basePath($server);
    }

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
            'avif' => 'image/avif',
            'mp4', 'm4v' => 'video/mp4',
            'mov' => 'video/quicktime',
            'webm' => 'video/webm',
            'mkv' => 'video/x-matroska',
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
    private static function securityHeaders(bool $html = false, array $mediaOrigins = []): array
    {
        // Pages HTML : formulaires (période, connexion) et requêtes d'enregistrement vers le même site seulement.
        return [
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'same-origin',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; script-src 'self'; "
                . "style-src 'self'; base-uri 'none'; frame-ancestors 'none'; "
                . ($html ? "form-action 'self'; connect-src 'self'; media-src 'self'" . ($mediaOrigins === [] ? '' : ' ' . implode(' ', $mediaOrigins)) : "form-action 'none'"),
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
