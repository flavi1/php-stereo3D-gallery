<?php

declare(strict_types=1);

namespace Stereo3DGallery;

/** Une photo du dossier courant. */
final class Photo
{
    private const MONTHS = [
        1 => 'janvier', 2 => 'février', 3 => 'mars', 4 => 'avril', 5 => 'mai', 6 => 'juin',
        7 => 'juillet', 8 => 'août', 9 => 'septembre', 10 => 'octobre', 11 => 'novembre', 12 => 'décembre',
    ];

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
    public function takenAt(): ?string
    {
        if (!preg_match('#(?:^|/)(\d{4})/(\d{2})/(\d{2})/(\d{2})_(\d{2})_(\d{2})(?:_\d+)?\.#', $this->path, $m)) {
            return null;
        }
        $month = (int) $m[2];
        if (!isset(self::MONTHS[$month]) || (int) $m[3] < 1 || (int) $m[3] > 31) {
            return null;
        }
        return sprintf('%d %s %s à %s:%s:%s', (int) $m[3], self::MONTHS[$month], $m[1], $m[4], $m[5], $m[6]);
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
    public function title(): string
    {
        return $this->takenAt() ?? $this->name;
    }

    /** Texte alternatif : type de photo + titre. */
    public function alt(): string
    {
        $noun = $this->isVideo() ? 'Vidéo' : 'Photo';
        $kind = $this->layout->isStereo() ? $noun . ' ' . $this->layout->label() : $noun . ' 2D';
        $date = $this->takenAt();
        return $date !== null ? "$kind du $date" : "$kind : {$this->name}";
    }
}
