<?php

declare(strict_types=1);

namespace Stereo3DGallery;

/** Tous les textes de l'interface (en, fr, km, vi : src/lang). Les clés « js.* » sont aussi envoyées au visualiseur. */
final class Messages
{
    /** Langues proposées : code => nom dans sa propre langue. */
    public const LANGUAGES = ['en' => 'English', 'fr' => 'Français', 'km' => 'ភាសាខ្មែរ', 'vi' => 'Tiếng Việt'];

    public const DEFAULT = 'en';

    /** @var array<string, array<string, string>> */
    private static array $cache = [];

    /**
     * Textes dans la langue demandée (src/lang/<code>.json) ; une clé absente retombe sur l'anglais.
     * @return array<string, string>
     */
    public static function for(string $lang): array
    {
        if (!isset(self::LANGUAGES[$lang])) {
            $lang = self::DEFAULT;
        }
        if (!isset(self::$cache[$lang])) {
            $load = static function (string $code): array {
                $data = json_decode((string) @file_get_contents(__DIR__ . '/lang/' . $code . '.json'), true);
                return is_array($data) ? $data : [];
            };
            self::$cache[$lang] = $lang === self::DEFAULT ? $load($lang) : $load($lang) + $load(self::DEFAULT);
        }
        return self::$cache[$lang];
    }

    /** @return array<string, string> */
    public static function fr(): array
    {
        return self::for('fr');
    }

    /** Langue de la requête : ?lang=, puis cookie « s3d_lang », puis en-tête Accept-Language, puis l'anglais. */
    public static function negotiate(array $get, array $server): string
    {
        $asked = $get['lang'] ?? null;
        if (is_string($asked) && isset(self::LANGUAGES[$asked])) {
            return $asked;
        }
        foreach (explode(';', (string) ($server['HTTP_COOKIE'] ?? '')) as $pair) {
            [$name, $value] = array_pad(explode('=', trim($pair), 2), 2, '');
            if ($name === 's3d_lang' && isset(self::LANGUAGES[$value])) {
                return $value;
            }
        }
        return self::fromAcceptLanguage((string) ($server['HTTP_ACCEPT_LANGUAGE'] ?? '')) ?? self::DEFAULT;
    }

    /** Première langue proposée parmi celles de l'en-tête, par ordre de préférence (q). */
    public static function fromAcceptLanguage(string $header): ?string
    {
        $found = [];
        foreach (explode(',', $header) as $i => $part) {
            $bits = explode(';', trim($part));
            $tag = strtolower(trim($bits[0]));
            $q = 1.0;
            foreach (array_slice($bits, 1) as $param) {
                if (preg_match('/^\s*q\s*=\s*([0-9.]+)\s*$/i', $param, $m)) {
                    $q = (float) $m[1];
                }
            }
            $code = explode('-', $tag)[0];
            if ($q > 0 && isset(self::LANGUAGES[$code])) {
                $found[] = [$q, $i, $code];
            }
        }
        usort($found, static fn (array $a, array $b): int => [$b[0], $a[1]] <=> [$a[0], $b[1]]);
        return $found[0][2] ?? null;
    }

    /** Remplace les « {nom} » d'un modèle. @param array<string, string|int> $vars */
    public static function fill(string $template, array $vars): string
    {
        $map = [];
        foreach ($vars as $k => $v) {
            $map['{' . $k . '}'] = (string) $v;
        }
        return strtr($template, $map);
    }

    /** « 30 novembre 2026 », éventuellement précédé du jour de la semaine. @param array<string, string> $t */
    public static function dateText(array $t, int $y, int $m, int $d, bool $weekday = false): string
    {
        $months = explode('|', $t['months']);
        $vars = ['d' => $d, 'month' => $months[$m - 1] ?? '', 'y' => $y];
        if ($weekday) {
            $days = explode('|', $t['weekdays']);
            $vars['weekday'] = $days[(int) date('N', (int) mktime(12, 0, 0, $m, $d, $y)) - 1] ?? '';
            return self::fill($t['fmt_date_long'], $vars);
        }
        return self::fill($t['fmt_date'], $vars);
    }

    /** @return list<array{id: string, group: string}> */
    public static function modes(): array
    {
        return [
            ['id' => '2d', 'group' => '2d'],
            ['id' => 'sbs', 'group' => 'tv'],
            ['id' => 'tab', 'group' => 'tv'],
            ['id' => 'parallel', 'group' => 'vr'],
            ['id' => 'ana-rc', 'group' => 'ana'],
            ['id' => 'ana-gm', 'group' => 'ana'],
            ['id' => 'ana-ab', 'group' => 'ana'],
        ];
    }

    /** « 2026-11-30 » -> « lundi 30 novembre 2026 » (null si la date est invalide). */
    /** @param ?array<string, string> $t */
    public static function longDate(string $ymd, ?array $t = null): ?string
    {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $ymd, $m) || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return null;
        }
        return self::dateText($t ?? self::for('fr'), (int) $m[1], (int) $m[2], (int) $m[3], true);
    }
}
