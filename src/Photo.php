<?php

declare(strict_types=1);

namespace Stereo3DGallery;

/** Une photo du dossier courant. */
final class Photo
{
    public function __construct(
        public readonly string $name,
        public readonly string $path,     // relatif à la racine, séparé par « / »
        public readonly string $absolute,
        public readonly StereoLayout $layout,
        public readonly int $mtime,
        public readonly int $width,
        public readonly int $height,
        public readonly string $kind = 'image',   // image | video
        public readonly float $duration = 0.0,
    ) {
    }

    public function isVideo(): bool
    {
        return $this->kind === 'video';
    }

    /** Date lue dans « AAAA/MM/JJ/HH_MM_SS[_n].ext » (arborescence produite par dcim-import). */
    /** @param ?array<string, string> $t */
    public function takenAt(?array $t = null, string $format = 'fmt_datetime'): ?string
    {
        if (!preg_match('#(?:^|/)(\d{4})/(\d{2})/(\d{2})/(\d{2})_(\d{2})_(\d{2})(?:_\d+)?\.#', $this->path, $m)) {
            return null;
        }
        if (!checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return null;
        }
        $t ??= Messages::for('fr');
        return Messages::fill($t[$format], [
            'date' => Messages::dateText($t, (int) $m[1], (int) $m[2], (int) $m[3]),
            'time' => "$m[4]:$m[5]:$m[6]",
        ]);
    }

    /**
     * Instant de prise de vue servant au tri : lu dans « AAAA/MM/JJ/HH_MM_SS » si le chemin suit l'arborescence de
     * dcim-import (heure locale du serveur), sinon la date de modification du fichier.
     */
    public function sortTime(): int
    {
        if (preg_match('#(?:^|/)(\d{4})/(\d{2})/(\d{2})/(\d{2})_(\d{2})_(\d{2})(?:_\d+)?\.#', $this->path, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            $time = mktime((int) $m[4], (int) $m[5], (int) $m[6], (int) $m[2], (int) $m[3], (int) $m[1]);
            if ($time !== false) {
                return $time;
            }
        }
        return $this->mtime;
    }

    /** « AAAA-MM-JJ » lu dans le chemin, ou null (arborescence produite par dcim-import). */
    public function dateKey(): ?string
    {
        if (!preg_match('#(?:^|/)(\d{4})/(\d{2})/(\d{2})/[^/]+$#', $this->path, $m) || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return null;
        }
        return "$m[1]-$m[2]-$m[3]";
    }

    /** Titre court : la date si on la connaît, sinon le nom du fichier. */
    public function title(?array $t = null): string
    {
        return $this->takenAt($t) ?? $this->name;
    }

    /**
     * Texte alternatif, du plus utile au moins utile : « 8 décembre 2026, 15:58:48 · 3D » (la date d'abord, pour que des
     * vignettes voisines se distinguent dès les premiers mots ; « · vidéo » pour une vidéo ; le nom du fichier si la date
     * est inconnue). Le mot « photo » est omis : le lecteur d'écran dit déjà « image ».
     */
    public function alt(?array $t = null, ?string $caption = null): string
    {
        $t ??= Messages::for('fr');
        $parts = [$this->takenAt($t, 'fmt_datetime_alt') ?? $this->name];
        if ($this->layout->isStereo()) {
            $parts[] = $t['badge_3d'];
        }
        if ($this->isVideo()) {
            $parts[] = mb_strtolower($t['noun_video']);
        }
        if ($caption !== null && $caption !== '') {
            array_unshift($parts, $caption); // la description saisie d'abord : c'est elle qui distingue les images
        }
        return implode(' · ', $parts);
    }
}
