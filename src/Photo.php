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
    public function takenAt(?array $t = null): ?string
    {
        if (!preg_match('#(?:^|/)(\d{4})/(\d{2})/(\d{2})/(\d{2})_(\d{2})_(\d{2})(?:_\d+)?\.#', $this->path, $m)) {
            return null;
        }
        if (!checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return null;
        }
        $t ??= Messages::for('fr');
        return Messages::fill($t['fmt_datetime'], [
            'date' => Messages::dateText($t, (int) $m[1], (int) $m[2], (int) $m[3]),
            'time' => "$m[4]:$m[5]:$m[6]",
        ]);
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

    /** Texte alternatif : type de photo + titre. */
    public function alt(?array $t = null): string
    {
        $t ??= Messages::for('fr');
        $noun = $t[$this->isVideo() ? 'noun_video' : 'noun_photo'];
        $kind = $this->layout->isStereo()
            ? Messages::fill($t['kind_3d'], ['noun' => $noun, 'layout' => $t['layout_' . $this->layout->value]])
            : Messages::fill($t['kind_2d'], ['noun' => $noun]);
        $date = $this->takenAt($t);
        return $date !== null
            ? Messages::fill($t['alt_dated'], ['kind' => $kind, 'date' => $date])
            : Messages::fill($t['alt_undated'], ['kind' => $kind, 'name' => $this->name]);
    }
}
