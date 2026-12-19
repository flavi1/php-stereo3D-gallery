<?php

declare(strict_types=1);

namespace Stereo3DGallery;

/**
 * Profils de dimensions des images servies par la galerie : « thumb » (vignettes) et « view » (vues de la
 * visionneuse). Ce sont les SEULES tailles que le serveur fabrique : aucune adresse ne permet de demander une
 * dimension arbitraire, si bien que le nombre de fichiers en cache reste borné (2 par photo) et qu'on ne peut
 * pas saturer le disque ou le processeur en variant les tailles. Chaque profil est une boîte « contenir »
 * (largeur max × hauteur max) : le rapport d'aspect est conservé, jamais d'agrandissement, jamais de recadrage
 * (recadrer couperait une partie d'une paire stéréo).
 *
 * Valeurs par défaut, dans l'esprit des grands sites de photos (Instagram sert 150 à 1080 px de large, Facebook
 * jusqu'à 2048, Flickr jusqu'à 1600 en « grande » taille) :
 *   - vignettes : 480 × 360, qualité 80 (assez pour des cases de ~240 px sur écran Retina) ;
 *   - vues : 2560 × 1440, qualité 82 (écran 2K ; une photo « demi-largeur » garde ~1280 px par œil).
 * Le téléchargement donne toujours l'original, jamais une version redimensionnée.
 */
final class ImageProfiles
{
    public const DEFAULTS = [
        'thumb' => ['width' => 480, 'height' => 360, 'quality' => 80],
        'view' => ['width' => 2560, 'height' => 1440, 'quality' => 82],
    ];

    /** Bornes imposées (un éditeur ne peut pas demander plus). */
    public const LIMITS = [
        'thumb' => ['width' => [96, 1024], 'height' => [96, 1024], 'quality' => [40, 95]],
        'view' => ['width' => [640, 4096], 'height' => [360, 4096], 'quality' => [40, 95]],
    ];

    public const FILE = '.image-profiles.json';

    /** @param array<string, array<string, int>> $defaults valeurs de départ (options de l'application) */
    public function __construct(private readonly string $dir, private readonly array $defaults = self::DEFAULTS)
    {
    }

    public function writable(): bool
    {
        return is_dir($this->dir) && is_writable($this->dir) && (!is_file($this->path()) || is_writable($this->path()));
    }

    private function path(): string
    {
        return rtrim($this->dir, '/\\') . DIRECTORY_SEPARATOR . self::FILE;
    }

    /** @return array<string, array<string, int>> */
    public function get(): array
    {
        $saved = null;
        if (is_file($this->path())) {
            $json = @file_get_contents($this->path(), false, null, 0, 4096);
            $saved = $json === false ? null : json_decode($json, true, 4);
        }
        return self::normalize($saved, $this->defaults);
    }

    /**
     * Ramène des profils quelconques à des valeurs valides : entiers dans les bornes, champs manquants pris dans $base.
     *
     * @param array<string, array<string, int>> $base
     * @return array<string, array<string, int>>
     */
    public static function normalize(mixed $data, array $base = self::DEFAULTS): array
    {
        $out = [];
        foreach (self::LIMITS as $name => $limits) {
            foreach ($limits as $key => [$min, $max]) {
                $value = is_array($data) && is_array($data[$name] ?? null) ? ($data[$name][$key] ?? null) : null;
                $value = (is_int($value) || (is_string($value) && ctype_digit($value)) || (is_float($value) && $value == (int) $value))
                    ? (int) $value : (int) ($base[$name][$key] ?? self::DEFAULTS[$name][$key]);
                $out[$name][$key] = max($min, min($max, $value));
            }
        }
        return $out;
    }

    /** @return array{ok: true}|array{error: string} */
    public function save(mixed $data): array
    {
        if (!is_array($data)) {
            return ['error' => 'invalid'];
        }
        if (!$this->writable()) {
            return ['error' => 'not_writable'];
        }
        $profiles = self::normalize($data, $this->get());
        $tmp = $this->path() . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (@file_put_contents($tmp, json_encode($profiles, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n", LOCK_EX) === false || !@rename($tmp, $this->path())) {
            @unlink($tmp);
            return ['error' => 'not_writable'];
        }
        return ['ok' => true];
    }
}
