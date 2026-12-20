<?php

declare(strict_types=1);

namespace Stereo3DGallery;

/**
 * Dépôt d'un fichier son dans la galerie (éditeur seulement). Le fichier arrive tel quel dans le corps de la
 * requête (pas de formulaire multipart) : on contrôle l'extension, la taille et la signature du contenu, on
 * nettoie le nom, et on le range dans « audio/ » à la racine sans jamais écraser un fichier existant.
 */
final class AudioUpload
{
    public const DIR = 'audio';
    public const DEFAULT_MAX = 52428800; // 50 Mo

    /** Début de fichier attendu, par extension (contrôle grossier : un .mp3 qui est un script PHP est refusé). */
    private static function signatureOk(string $ext, string $head): bool
    {
        return match ($ext) {
            'mp3' => str_starts_with($head, 'ID3') || ($head !== '' && ord($head[0]) === 0xFF && isset($head[1]) && (ord($head[1]) & 0xE0) === 0xE0),
            'ogg', 'oga', 'opus' => str_starts_with($head, 'OggS'),
            'flac' => str_starts_with($head, 'fLaC'),
            'wav' => str_starts_with($head, 'RIFF') && substr($head, 8, 4) === 'WAVE',
            'm4a' => substr($head, 4, 4) === 'ftyp',
            'aac' => $head !== '' && ord($head[0]) === 0xFF && isset($head[1]) && (ord($head[1]) & 0xF0) === 0xF0,
            default => false,
        };
    }

    /** « Ma Chanson (live).MP3 » -> « ma-chanson-live.mp3 » ; null si l'extension n'est pas un son connu. */
    public static function cleanName(string $name): ?string
    {
        $name = basename(str_replace('\\', '/', $name));
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (!in_array($ext, Gallery::AUDIO_EXTENSIONS, true)) {
            return null;
        }
        $base = Slideshows::slug(pathinfo($name, PATHINFO_FILENAME));
        return $base . '.' . $ext;
    }

    /**
     * @return array{path: string}|array{error: string}
     */
    public static function store(Gallery $gallery, string $tmpFile, string $originalName, int $maxBytes = self::DEFAULT_MAX): array
    {
        $name = self::cleanName($originalName);
        if ($name === null || !is_file($tmpFile)) {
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
        if (!self::signatureOk(strtolower(pathinfo($name, PATHINFO_EXTENSION)), $head)) {
            return ['error' => 'invalid'];
        }
        $dir = $gallery->root() . DIRECTORY_SEPARATOR . self::DIR;
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            return ['error' => 'not_writable'];
        }
        $info = pathinfo($name);
        $final = $name;
        for ($n = 2; file_exists($dir . DIRECTORY_SEPARATOR . $final) && $n < 1000; $n++) {
            $final = $info['filename'] . "-$n." . $info['extension'];
        }
        $target = $dir . DIRECTORY_SEPARATOR . $final;
        if (file_exists($target) || (!@rename($tmpFile, $target) && !(@copy($tmpFile, $target) && @unlink($tmpFile)))) {
            return ['error' => 'not_writable'];
        }
        @chmod($target, 0644);
        return ['path' => self::DIR . '/' . $final];
    }
}
