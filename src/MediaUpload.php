<?php

declare(strict_types=1);

namespace Stereo3DGallery;

/**
 * Dépôt d'une photo ou d'une vidéo dans la bibliothèque (éditeur seulement), avec la même arborescence que
 * dcim-import : « AAAA/MM/JJ/HH_MM_SS[_N][.3D.XXX].ext ». Le fichier arrive tel quel dans le corps de la requête ; on
 * contrôle l'extension, la taille et la signature, on détermine la date de prise de vue (voir resolveDate), puis on le
 * range sans jamais écraser un fichier existant (un compteur « _N » est ajouté avant le suffixe 3D, comme dcim-import).
 */
final class MediaUpload
{
    public const DEFAULT_MAX = 2147483648; // 2 Gio

    /** Suffixe de nom pour chaque disposition stéréo (convention Kodi, comme dcim-import). */
    private const SUFFIXES = ['hsbs' => '.3D.HSBS', 'fsbs' => '.3D.FSBS', 'htab' => '.3D.HTAB', 'ftab' => '.3D.FTAB'];

    public static function validLayout(string $layout): bool
    {
        return $layout === 'auto' || $layout === '2d' || isset(self::SUFFIXES[$layout]);
    }

    /** « AAAA-MM-JJTHH:MM:SS » (ou avec un espace) bien formé et existant, sinon null. Heure locale « naïve », sans fuseau. */
    public static function parseLocal(?string $text): ?\DateTimeImmutable
    {
        if ($text === null || !preg_match('/^(\d{4})-(\d{2})-(\d{2})[T ](\d{2}):(\d{2}):(\d{2})$/', trim($text), $m)) {
            return null;
        }
        if (!checkdate((int) $m[2], (int) $m[3], (int) $m[1]) || (int) $m[4] > 23 || (int) $m[5] > 59 || (int) $m[6] > 59 || (int) $m[1] < 1971) {
            return null;
        }
        return new \DateTimeImmutable("$m[1]-$m[2]-$m[3] $m[4]:$m[5]:$m[6]");
    }

    /** Début de fichier attendu, par extension (un .jpg qui est un script PHP est refusé). */
    private static function signatureOk(string $ext, string $head): bool
    {
        return match ($ext) {
            'jpg', 'jpeg' => str_starts_with($head, "\xFF\xD8\xFF"),
            'png' => str_starts_with($head, "\x89PNG\r\n\x1A\n"),
            'gif' => str_starts_with($head, 'GIF8'),
            'webp' => str_starts_with($head, 'RIFF') && substr($head, 8, 4) === 'WEBP',
            'avif', 'mp4', 'm4v', 'mov' => in_array(substr($head, 4, 4), ['ftyp', 'moov', 'mdat', 'free', 'wide', 'skip', 'pnot'], true),
            'webm', 'mkv' => str_starts_with($head, "\x1A\x45\xDF\xA3"),
            default => false,
        };
    }

    /** Heure de prise de vue écrite dans un JPEG (EXIF : DateTimeOriginal, puis DateTimeDigitized, puis DateTime), ou null. */
    public static function exifDate(string $file): ?\DateTimeImmutable
    {
        $handle = @fopen($file, 'rb');
        if ($handle === false) {
            return null;
        }
        $data = (string) fread($handle, 262144);
        fclose($handle);
        if (strlen($data) < 4 || !str_starts_with($data, "\xFF\xD8")) {
            return null;
        }
        $pos = 2;
        $length = strlen($data);
        while ($pos + 4 <= $length && $data[$pos] === "\xFF") {
            $marker = ord($data[$pos + 1]);
            if ($marker === 0xDA || $marker === 0xD9) {
                return null;
            }
            $size = (ord($data[$pos + 2]) << 8) | ord($data[$pos + 3]);
            if ($size < 2) {
                return null;
            }
            if ($marker === 0xE1 && substr($data, $pos + 4, 6) === "Exif\0\0") {
                return self::dateFromTiff(substr($data, $pos + 10, $size - 8));
            }
            $pos += 2 + $size;
        }
        return null;
    }

    private static function dateFromTiff(string $tiff): ?\DateTimeImmutable
    {
        $order = substr($tiff, 0, 2);
        if ($order !== 'II' && $order !== 'MM') {
            return null;
        }
        $little = $order === 'II';
        $u16 = static fn (int $at): int => strlen($tiff) >= $at + 2 ? ($little ? ord($tiff[$at]) | (ord($tiff[$at + 1]) << 8) : (ord($tiff[$at]) << 8) | ord($tiff[$at + 1])) : 0;
        $u32 = static function (int $at) use ($tiff, $little): int {
            if (strlen($tiff) < $at + 4) {
                return 0;
            }
            $b = array_map('ord', str_split(substr($tiff, $at, 4)));
            return $little ? $b[0] | ($b[1] << 8) | ($b[2] << 16) | ($b[3] << 24) : ($b[0] << 24) | ($b[1] << 16) | ($b[2] << 8) | $b[3];
        };
        $found = [];
        $exifPointer = 0;
        $readIfd = static function (int $offset, array $wanted) use ($u16, $u32, $tiff, &$found, &$exifPointer): void {
            $count = $u16($offset);
            for ($i = 0; $i < $count && $i < 200; $i++) {
                $entry = $offset + 2 + 12 * $i;
                $tag = $u16($entry);
                if ($tag === 0x8769) {
                    $exifPointer = $u32($entry + 8);
                }
                if (isset($wanted[$tag]) && $u16($entry + 2) === 2 && $u32($entry + 4) >= 19) {
                    $at = $u32($entry + 8);
                    $found[$wanted[$tag]] = substr($tiff, $at, 19);
                }
            }
        };
        $readIfd($u32(4), [0x0132 => 'datetime']);
        if ($exifPointer > 0) {
            $readIfd($exifPointer, [0x9003 => 'original', 0x9004 => 'digitized']);
        }
        foreach (['original', 'digitized', 'datetime'] as $key) {
            if (isset($found[$key]) && preg_match('/^(\d{4}):(\d{2}):(\d{2}) (\d{2}:\d{2}:\d{2})$/', $found[$key], $m)) {
                $date = self::parseLocal("$m[1]-$m[2]-$m[3]T$m[4]");
                if ($date !== null) {
                    return $date;
                }
            }
        }
        return null;
    }

    /** Date de création d'une vidéo (ffprobe, sinon boîte « mvhd » d'un MP4 / MOV), convertie en heure locale du serveur. */
    public static function videoDate(string $file): ?\DateTimeImmutable
    {
        $raw = null;
        $bin = Media::binary('ffprobe');
        if ($bin !== null) {
            $out = Media::run([$bin, '-v', 'error', '-show_entries', 'format_tags=creation_time', '-of', 'json', '--', $file], 15);
            $json = $out === null ? null : json_decode($out, true);
            $tag = is_array($json) ? ($json['format']['tags']['creation_time'] ?? null) : null;
            $raw = is_string($tag) ? $tag : null;
        }
        if ($raw === null) {
            $seconds = self::mvhdCreation($file);
            if ($seconds !== null) {
                $raw = '@' . $seconds;
            }
        }
        if ($raw === null) {
            return null;
        }
        try {
            $date = new \DateTimeImmutable($raw, new \DateTimeZone('UTC'));
        } catch (\Throwable) {
            return null;
        }
        $local = $date->setTimezone(new \DateTimeZone(date_default_timezone_get()));
        return self::parseLocal($local->format('Y-m-d H:i:s'));
    }

    /** Secondes Unix de création lues dans « moov/mvhd » (lecture des premiers Mo seulement), ou null. */
    private static function mvhdCreation(string $file): ?int
    {
        if (!in_array(strtolower(pathinfo($file, PATHINFO_EXTENSION)), ['mp4', 'm4v', 'mov'], true)) {
            return null;
        }
        $handle = @fopen($file, 'rb');
        if ($handle === false) {
            return null;
        }
        $size = (int) filesize($file);
        $pos = 0;
        $result = null;
        while ($pos + 16 <= $size) {
            fseek($handle, $pos);
            $head = (string) fread($handle, 16);
            $boxSize = (int) unpack('N', substr($head, 0, 4))[1];
            $type = substr($head, 4, 4);
            $headerLen = 8;
            if ($boxSize === 1) {
                $boxSize = (int) unpack('J', substr($head, 8, 8))[1];
                $headerLen = 16;
            } elseif ($boxSize === 0) {
                $boxSize = $size - $pos;
            }
            if ($boxSize < $headerLen) {
                break;
            }
            if ($type === 'moov') {
                fseek($handle, $pos + $headerLen);
                $inner = (string) fread($handle, min($boxSize - $headerLen, 1 << 20));
                $at = strpos($inner, 'mvhd');
                if ($at !== false && strlen($inner) >= $at + 12) {
                    $version = ord($inner[$at + 4]);
                    $created = $version === 1 ? (int) unpack('J', substr($inner, $at + 8, 8))[1] : (int) unpack('N', substr($inner, $at + 8, 4))[1];
                    $unix = $created - 2082844800; // l'époque QuickTime est le 1er janvier 1904
                    $result = $created > 0 && $unix > 0 ? $unix : null;
                }
                break;
            }
            $pos += $boxSize;
        }
        fclose($handle);
        return $result;
    }

    /**
     * Date retenue : celle que l'éditeur a saisie ; sinon celle écrite dans le fichier (EXIF d'une photo, création d'une
     * vidéo) ; sinon la date de modification du fichier envoyée par le navigateur ; sinon l'instant présent.
     *
     * @return array{0: \DateTimeImmutable, 1: string} la date (heure locale) et sa provenance (given|metadata|modified|now)
     */
    public static function resolveDate(string $file, ?string $given, ?string $fallback, ?\DateTimeImmutable $now = null): array
    {
        $date = self::parseLocal($given);
        if ($date !== null) {
            return [$date, 'given'];
        }
        $isVideo = Gallery::isVideoName($file);
        $meta = $isVideo ? self::videoDate($file) : self::exifDate($file);
        if ($meta !== null && $meta <= ($now ?? new \DateTimeImmutable('+1 day'))) {
            return [$meta, 'metadata'];
        }
        $date = self::parseLocal($fallback);
        if ($date !== null) {
            return [$date, 'modified'];
        }
        $at = $now ?? new \DateTimeImmutable();
        return [$at->setTime((int) $at->format('H'), (int) $at->format('i'), (int) $at->format('s')), 'now'];
    }

    /**
     * @return array{path: string, taken: string, source: string}|array{error: string}
     */
    public static function store(
        Gallery $gallery,
        string $tmpFile,
        string $originalName,
        string $layout = 'auto',
        ?string $given = null,
        ?string $fallback = null,
        int $maxBytes = self::DEFAULT_MAX
    ): array {
        $name = basename(str_replace('\\', '/', $originalName));
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (!Gallery::isMediaName($name) || !is_file($tmpFile) || !self::validLayout($layout)) {
            return ['error' => 'invalid'];
        }
        $size = (int) filesize($tmpFile);
        if ($size <= 0) {
            return ['error' => 'invalid'];
        }
        if ($size > $maxBytes) {
            return ['error' => 'too_large'];
        }
        $in = @fopen($tmpFile, 'rb');
        $head = $in === false ? '' : (string) fread($in, 16);
        if ($in !== false) {
            fclose($in);
        }
        if (!self::signatureOk($ext, $head)) {
            return ['error' => 'invalid'];
        }
        // La date se lit sur le fichier reçu, avant de le ranger : le fichier temporaire garde son extension d'origine.
        $probe = $tmpFile . '.' . $ext;
        $probed = @rename($tmpFile, $probe);
        [$date, $source] = self::resolveDate($probed ? $probe : $tmpFile, $given, $fallback);
        if ($probed) {
            $tmpFile = $probe;
        }
        if ($layout === 'auto') {
            $detected = StereoLayout::fromFilename($name);
            $suffix = self::SUFFIXES[$detected->value] ?? '';
        } else {
            $suffix = self::SUFFIXES[$layout] ?? '';
        }
        $rel = $date->format('Y/m/d');
        $dir = $gallery->root() . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            @unlink($tmpFile);
            return ['error' => 'not_writable'];
        }
        $stem = $date->format('H_i_s');
        $counter = 0;
        do {
            $file = $stem . ($counter > 0 ? "_$counter" : '') . $suffix . '.' . $ext;
            $counter++;
        } while (file_exists($dir . DIRECTORY_SEPARATOR . $file) && $counter < 1000);
        $target = $dir . DIRECTORY_SEPARATOR . $file;
        if (file_exists($target) || (!@rename($tmpFile, $target) && !(@copy($tmpFile, $target) && @unlink($tmpFile)))) {
            @unlink($tmpFile);
            return ['error' => 'not_writable'];
        }
        @chmod($target, 0644);
        @touch($target, $date->getTimestamp()); // la date de modification suit la date de prise de vue
        return ['path' => "$rel/$file", 'taken' => $date->format('Y-m-d H:i:s'), 'source' => $source];
    }
}
