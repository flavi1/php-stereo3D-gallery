<?php

declare(strict_types=1);

namespace Stereo3DGallery;

/**
 * Recherche d'un lieu par son nom (« Lyon », « Mont-Saint-Michel ») auprès d'OpenStreetMap (Nominatim). La requête
 * part du SERVEUR, jamais du navigateur du visiteur : la politique de sécurité de la page interdit toute connexion
 * externe, et les éditeurs seuls peuvent chercher. Si le serveur ne peut pas sortir sur le réseau, l'éditeur saisit
 * latitude et longitude à la main.
 */
final class Geocoder
{
    public const ENDPOINT = 'https://nominatim.openstreetmap.org/search';
    public const USER_AGENT = 'php-stereo3d-gallery (https://github.com/flavi1/php-stereo3d-gallery)';
    public const MAX_QUERY = 120;

    /**
     * @param ?callable(string): ?string $fetch remplace l'accès réseau (tests) : reçoit l'adresse, rend le corps JSON
     * @return list<array{name: string, label: string, lat: float, lon: float}>|array{error: string}
     */
    public static function search(string $query, string $lang, ?callable $fetch = null): array
    {
        $query = trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $query));
        if ($query === '' || mb_strlen($query, 'UTF-8') > self::MAX_QUERY) {
            return ['error' => 'invalid'];
        }
        $lang = preg_match('/^[a-z]{2}$/', $lang) === 1 ? $lang : 'en';
        $url = self::ENDPOINT . '?' . http_build_query([
            'q' => $query, 'format' => 'jsonv2', 'limit' => 6, 'accept-language' => $lang, 'addressdetails' => 0,
        ]);
        $body = $fetch !== null ? $fetch($url) : self::download($url);
        $json = $body === null ? null : json_decode($body, true, 6);
        if (!is_array($json)) {
            return ['error' => 'unavailable'];
        }
        $found = [];
        foreach ($json as $row) {
            if (!is_array($row) || !isset($row['lat'], $row['lon']) || !is_numeric($row['lat']) || !is_numeric($row['lon'])) {
                continue;
            }
            $lat = (float) $row['lat'];
            $lon = (float) $row['lon'];
            if ($lat < -90 || $lat > 90 || $lon < -180 || $lon > 180) {
                continue;
            }
            $label = trim((string) ($row['display_name'] ?? ''));
            $name = trim((string) ($row['name'] ?? ''));
            if ($name === '') {
                $name = trim(explode(',', $label)[0]);
            }
            if ($name === '') {
                continue;
            }
            $found[] = [
                'name' => mb_substr($name, 0, 80, 'UTF-8'), 'label' => mb_substr($label !== '' ? $label : $name, 0, 200, 'UTF-8'),
                'lat' => round($lat, 4), 'lon' => round($lon, 4),
            ];
        }
        return $found;
    }

    private static function download(string $url): ?string
    {
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            if ($ch !== false) {
                curl_setopt_array($ch, [
                    CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 8, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_USERAGENT => self::USER_AGENT,
                    CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_FOLLOWLOCATION => false, CURLOPT_MAXFILESIZE => 200000,
                ]);
                $body = curl_exec($ch);
                $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
                curl_close($ch);
                return is_string($body) && $code === 200 ? $body : null;
            }
        }
        if (!(bool) ini_get('allow_url_fopen')) {
            return null;
        }
        $context = stream_context_create(['http' => ['timeout' => 8, 'header' => 'User-Agent: ' . self::USER_AGENT . "\r\n", 'ignore_errors' => false]]);
        $body = @file_get_contents($url, false, $context, 0, 200000);
        return is_string($body) ? $body : null;
    }
}
