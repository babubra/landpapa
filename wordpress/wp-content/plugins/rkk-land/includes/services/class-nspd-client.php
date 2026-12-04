<?php
/**
 * Клиент для геопортала NSPD (nspd.gov.ru).
 * Порт backend/app/nspd_client.py с перепроекцией EPSG:3857 -> WGS84, прокси и Circuit Breaker.
 */

declare(strict_types=1);

namespace RkkLand\Services;

use RkkLand\Settings;

if (!defined('ABSPATH')) {
    exit;
}

class Nspd_Client
{
    private const BASE_URL          = 'https://nspd.gov.ru';
    private const DEFAULT_UA        = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36';
    private const CIRCUIT_KEY       = 'rkk_nspd_circuit';
    private const FAILURE_THRESHOLD = 2;
    private const COOLDOWN_SECONDS  = 300; // 5 минут
    private const EARTH_HALF_CIRC   = 20037508.342789244;

    /**
     * Получить данные об участке по кадастровому номеру.
     *
     * @return array{found:bool, error:?string, data:?array}
     */
    public static function get_object_info(string $cadastral_number, bool $bypass_circuit = false): array
    {
        $cadastral_number = trim($cadastral_number);
        if ($cadastral_number === '') {
            return ['found' => false, 'error' => 'Пустой кадастровый номер', 'data' => null];
        }

        if (!$bypass_circuit && self::is_circuit_open()) {
            return ['found' => false, 'error' => 'NSPD временно на паузе (Circuit Breaker OPEN). Повторите через несколько минут.', 'data' => null];
        }

        $proxy   = Settings::get('nspd_proxy');
        $timeout = max(5, (int) Settings::get('nspd_timeout', '30'));
        $ua      = Settings::get('nspd_user_agent', self::DEFAULT_UA);

        $url = self::BASE_URL . '/api/geoportal/v2/search/geoportal?' . http_build_query([
            'thematicSearchId' => 1,
            'query'            => $cadastral_number,
        ]);

        $headers = self::build_headers($ua);

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_CONNECTTIMEOUT => min(15, $timeout),
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => 0,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_ENCODING       => '',
        ]);

        if ($proxy !== '') {
            self::apply_proxy($ch, $proxy);
        }

        $body      = curl_exec($ch);
        $curl_err  = curl_error($ch);
        $http_code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($body === false || $curl_err !== '') {
            self::record_failure();
            return ['found' => false, 'error' => 'Сетевая ошибка NSPD: ' . $curl_err, 'data' => null];
        }

        if ($http_code >= 400) {
            self::record_failure();
            return ['found' => false, 'error' => "NSPD вернул HTTP {$http_code}", 'data' => null];
        }

        $json = json_decode((string) $body, true);
        if (!is_array($json)) {
            self::record_failure();
            return ['found' => false, 'error' => 'Некорректный JSON-ответ от NSPD', 'data' => null];
        }

        self::record_success();

        $features = $json['data']['features'] ?? [];
        if (empty($features) || !is_array($features)) {
            return ['found' => false, 'error' => null, 'data' => null];
        }

        $feature    = $features[0];
        $properties = $feature['properties'] ?? [];
        $options    = $properties['options'] ?? [];
        $geometry   = $feature['geometry'] ?? null;

        $cad_num = $options['cad_num'] ?? $options['cad_number'] ?? $cadastral_number;
        $address = $options['readable_address'] ?? $options['address_readable_address'] ?? null;
        $area    = $options['specified_area']
            ?? $options['build_record_area']
            ?? $options['params_area']
            ?? $options['land_record_area']
            ?? $options['area']
            ?? null;

        $polygon_latlng  = null;
        $centroid_lat    = null;
        $centroid_lng    = null;
        $geometry_type   = is_array($geometry) ? ($geometry['type'] ?? null) : null;

        if (is_array($geometry) && !empty($geometry['coordinates'])) {
            if ($geometry_type === 'Polygon') {
                $outer_ring     = $geometry['coordinates'][0] ?? [];
                $polygon_latlng = self::transform_ring_to_latlng($outer_ring);
            } elseif ($geometry_type === 'MultiPolygon') {
                // Берём наибольший полигон по числу вершин
                $best_ring = [];
                foreach ($geometry['coordinates'] as $poly) {
                    $ring = $poly[0] ?? [];
                    if (count($ring) > count($best_ring)) {
                        $best_ring = $ring;
                    }
                }
                if ($best_ring !== []) {
                    $polygon_latlng = self::transform_ring_to_latlng($best_ring);
                }
            } elseif ($geometry_type === 'Point') {
                [$lon, $lat]  = self::mercator_to_wgs84((float) $geometry['coordinates'][0], (float) $geometry['coordinates'][1]);
                $centroid_lat = round($lat, 7);
                $centroid_lng = round($lon, 7);
            }

            if ($polygon_latlng !== null && count($polygon_latlng) >= 3) {
                [$centroid_lat, $centroid_lng] = self::calculate_centroid($polygon_latlng);
            }
        }

        return [
            'found' => true,
            'error' => null,
            'data'  => [
                'cadastral_number' => (string) $cad_num,
                'category_name'    => isset($properties['categoryName']) ? (string) $properties['categoryName'] : null,
                'address'          => $address !== null ? (string) $address : null,
                'area_sq_m'        => $area !== null ? (float) $area : null,
                'geometry_type'    => $geometry_type,
                'polygon_coords'   => $polygon_latlng,
                'centroid_lat'     => $centroid_lat,
                'centroid_lng'     => $centroid_lng,
            ],
        ];
    }

    /**
     * Сбросить состояние Circuit Breaker.
     */
    public static function reset_circuit(): void
    {
        delete_transient(self::CIRCUIT_KEY);
    }

    /**
     * Перепроекция координат EPSG:3857 (Web Mercator) -> EPSG:4326 (WGS84).
     *
     * @return array{0:float, 1:float} [lon, lat]
     */
    public static function mercator_to_wgs84(float $x, float $y): array
    {
        // Если координаты уже в градусах WGS84 (например, |x| <= 180 && |y| <= 90)
        if (abs($x) <= 180.0 && abs($y) <= 90.0) {
            return [$x, $y];
        }
        $lon = ($x / self::EARTH_HALF_CIRC) * 180.0;
        $lat = rad2deg(2.0 * atan(exp(($y / self::EARTH_HALF_CIRC) * M_PI)) - M_PI_2);
        return [$lon, $lat];
    }

    /**
     * Преобразовать внешнее кольцо полигона в формат Leaflet [[lat, lon], ...].
     */
    private static function transform_ring_to_latlng(array $ring): array
    {
        $result = [];
        foreach ($ring as $pt) {
            if (!is_array($pt) || count($pt) < 2) {
                continue;
            }
            [$lon, $lat] = self::mercator_to_wgs84((float) $pt[0], (float) $pt[1]);
            $result[]    = [round($lat, 7), round($lon, 7)];
        }
        return $result;
    }

    /**
     * Вычисление центроида полигона [[lat, lon], ...].
     */
    private static function calculate_centroid(array $ring_latlng): array
    {
        $count = count($ring_latlng);
        $limit = ($count > 1 && $ring_latlng[0] === $ring_latlng[$count - 1]) ? $count - 1 : $count;
        if ($limit < 1) {
            return [null, null];
        }
        $sum_lat = 0.0;
        $sum_lng = 0.0;
        for ($i = 0; $i < $limit; $i++) {
            $sum_lat += $ring_latlng[$i][0];
            $sum_lng += $ring_latlng[$i][1];
        }
        return [round($sum_lat / $limit, 7), round($sum_lng / $limit, 7)];
    }

    /**
     * Собрать заголовки запроса к NSPD (синхронизировано с nspd_client.py).
     */
    private static function build_headers(string $ua): array
    {
        $chrome_ver = '145';
        if (preg_match('/Chrome\/(\d+)/', $ua, $m)) {
            $chrome_ver = $m[1];
        }

        $platform = '"macOS"';
        if (str_contains($ua, 'Windows')) {
            $platform = '"Windows"';
        } elseif (str_contains($ua, 'Linux')) {
            $platform = '"Linux"';
        }

        return [
            'User-Agent: ' . $ua,
            'Accept: */*',
            'Accept-Language: ru-RU,ru;q=0.9,en-US;q=0.8,en;q=0.7',
            'Referer: https://nspd.gov.ru/map?thematic=PKK&zoom=5&coordinate_x=7804891.637510094&coordinate_y=8181287.398947453&theme_id=1&baseLayerId=235&is_copy_url=true',
            'Origin: https://nspd.gov.ru',
            'Sec-Ch-Ua: "Not:A-Brand";v="99", "Google Chrome";v="' . $chrome_ver . '", "Chromium";v="' . $chrome_ver . '"',
            'Sec-Ch-Ua-Mobile: ?0',
            'Sec-Ch-Ua-Platform: ' . $platform,
            'Sec-Fetch-Dest: empty',
            'Sec-Fetch-Mode: cors',
            'Sec-Fetch-Site: same-origin',
            'Priority: u=1, i',
        ];
    }

    /**
     * Настроить cURL-прокси (поддерживаются http/https/socks5/socks5h).
     */
    public static function apply_proxy($ch, string $proxy): void
    {
        $proxy = trim($proxy);
        if ($proxy === '') {
            return;
        }
        if (!preg_match('#^(https?|socks5h?)://#i', $proxy)) {
            $proxy = 'http://' . $proxy;
        }
        $parts = wp_parse_url($proxy);
        if (!$parts || empty($parts['host'])) {
            return;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? 'http'));
        $host   = $parts['host'];
        $port   = isset($parts['port']) ? ':' . $parts['port'] : '';

        curl_setopt($ch, CURLOPT_PROXY, $host . $port);
        if ($scheme === 'socks5') {
            curl_setopt($ch, CURLOPT_PROXYTYPE, CURLPROXY_SOCKS5);
        } elseif ($scheme === 'socks5h') {
            curl_setopt($ch, CURLOPT_PROXYTYPE, CURLPROXY_SOCKS5_HOSTNAME);
        } else {
            curl_setopt($ch, CURLOPT_PROXYTYPE, CURLPROXY_HTTP);
        }

        if (!empty($parts['user'])) {
            $auth = urldecode((string) $parts['user']);
            if (isset($parts['pass'])) {
                $auth .= ':' . urldecode((string) $parts['pass']);
            }
            curl_setopt($ch, CURLOPT_PROXYUSERPWD, $auth);
        }
    }

    private static function is_circuit_open(): bool
    {
        $state = get_transient(self::CIRCUIT_KEY);
        if (!is_array($state)) {
            return false;
        }
        if (($state['state'] ?? 'CLOSED') === 'OPEN') {
            if (time() < (int) ($state['open_until'] ?? 0)) {
                return true;
            }
        }
        return false;
    }

    private static function record_success(): void
    {
        delete_transient(self::CIRCUIT_KEY);
    }

    private static function record_failure(): void
    {
        $state    = get_transient(self::CIRCUIT_KEY);
        $failures = is_array($state) ? ((int) ($state['failures'] ?? 0) + 1) : 1;

        if ($failures >= self::FAILURE_THRESHOLD) {
            set_transient(self::CIRCUIT_KEY, [
                'state'      => 'OPEN',
                'failures'   => $failures,
                'open_until' => time() + self::COOLDOWN_SECONDS,
            ], self::COOLDOWN_SECONDS);
        } else {
            set_transient(self::CIRCUIT_KEY, [
                'state'    => 'CLOSED',
                'failures' => $failures,
            ], self::COOLDOWN_SECONDS);
        }
    }
}
