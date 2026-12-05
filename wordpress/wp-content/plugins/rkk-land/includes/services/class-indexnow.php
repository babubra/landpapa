<?php
/**
 * Сервис ускоренной индексации IndexNow (Яндекс + партнерские ПС: Bing и др.).
 * - Виртуально отдаёт файл верификации /{key}.txt без записи на диск.
 * - Копит изменённые URL объявлений/локаций в очереди и отправляет батчем через WP-Cron.
 * - Блокирует отправку с локальных доменов (localhost / 127.0.0.1 / .local).
 */

declare(strict_types=1);

namespace RkkLand\Services;

use RkkLand\Listing_Service;
use RkkLand\Post_Types;
use RkkLand\Seo_Router;
use RkkLand\Settings;

if (!defined('ABSPATH')) {
    exit;
}

class IndexNow
{
    public const ENDPOINT        = 'https://yandex.com/indexnow';
    public const OPTION_QUEUE    = 'rkk_indexnow_queue';
    public const OPTION_LAST_LOG = 'rkk_indexnow_last_log';
    public const CRON_HOOK       = 'rkk_indexnow_flush_queue';
    private const MAX_BATCH      = 1000;

    public static function register(): void
    {
        add_action('init', [self::class, 'maybe_serve_key_file'], 1);
        add_action('save_post_' . Post_Types::CPT_LISTING, [self::class, 'on_listing_saved'], 20, 3);
        add_action('before_delete_post', [self::class, 'on_post_deleted'], 10, 1);
        add_action('rkk_listing_synced', [self::class, 'on_listing_synced'], 20, 1);
        add_action(self::CRON_HOOK, [self::class, 'flush_queue']);

        if (defined('WP_CLI') && WP_CLI) {
            \WP_CLI::add_command('rkk indexnow', [self::class, 'cli_command']);
        }
    }

    /**
     * Включён ли IndexNow в настройках.
     */
    public static function is_enabled(): bool
    {
        return Settings::get('indexnow_enabled', '1') === '1';
    }

    /**
     * Получить или автоматически сгенерировать ключ IndexNow (32 hex-символа).
     */
    public static function get_key(): string
    {
        $key = trim(Settings::get('indexnow_key'));
        if ($key !== '' && preg_match('/^[a-zA-Z0-9-]{8,128}$/', $key)) {
            return $key;
        }

        try {
            $key = bin2hex(random_bytes(16));
        } catch (\Throwable $e) {
            $key = md5(wp_salt('auth') . home_url('/') . (string) time());
        }

        Settings::update(['indexnow_key' => $key]);
        return $key;
    }

    /**
     * Полный URL файла подтверждения /{key}.txt.
     */
    public static function key_location_url(): string
    {
        return home_url('/' . self::get_key() . '.txt');
    }

    /**
     * Проверка, не является ли home_url локальным (чтобы не пинговать Яндекс с dev-машины).
     */
    public static function is_local_site(): bool
    {
        $host = strtolower((string) wp_parse_url(home_url('/'), PHP_URL_HOST));
        return $host === ''
            || $host === 'localhost'
            || $host === '127.0.0.1'
            || $host === '::1'
            || str_ends_with($host, '.local')
            || str_ends_with($host, '.test');
    }

    /**
     * Отдача текстового файла подтверждения /{key}.txt для поисковых роботов.
     */
    public static function maybe_serve_key_file(): void
    {
        if (is_admin() || !self::is_enabled()) {
            return;
        }

        $req_uri = (string) ($_SERVER['REQUEST_URI'] ?? '');
        $path    = (string) wp_parse_url($req_uri, PHP_URL_PATH);
        if ($path === '' || !str_ends_with($path, '.txt')) {
            return;
        }

        $key = self::get_key();
        if ($key !== '' && $path === '/' . $key . '.txt') {
            status_header(200);
            header('Content-Type: text/plain; charset=utf-8');
            header('Cache-Control: public, max-age=86400');
            echo $key;
            exit;
        }
    }

    /**
     * Хук сохранения объявления rkk_listing.
     */
    public static function on_listing_saved(int $post_id, \WP_Post $post, bool $update): void
    {
        if (!self::is_enabled() || wp_is_post_revision($post_id) || wp_is_post_autosave($post_id)) {
            return;
        }

        if ($post->post_status !== 'publish' && !$update) {
            return;
        }

        self::enqueue_listing_urls($post_id);
    }

    /**
     * Хук пересчёта агрегатов объявления при изменении участков (цена, статус, площадь).
     */
    public static function on_listing_synced(int $listing_id): void
    {
        if (!self::is_enabled() || $listing_id <= 0) {
            return;
        }
        if (get_post_status($listing_id) !== 'publish') {
            return;
        }
        self::enqueue_listing_urls($listing_id);
    }

    /**
     * Хук удаления объявления.
     */
    public static function on_post_deleted(int $post_id): void
    {
        if (!self::is_enabled() || get_post_type($post_id) !== Post_Types::CPT_LISTING) {
            return;
        }
        $url = get_permalink($post_id);
        if ($url) {
            self::enqueue_urls([(string) $url, home_url('/catalog/')]);
        }
    }

    /**
     * Добавить в очередь карточку объявления и её родительские гео-посадочные.
     */
    public static function enqueue_listing_urls(int $listing_id): void
    {
        $urls = [];
        $perm = get_permalink($listing_id);
        if ($perm) {
            $urls[] = (string) $perm;
        }

        $loc = Listing_Service::get_primary_location($listing_id);
        if ($loc) {
            if (!empty($loc['url']) && !is_wp_error($loc['url'])) {
                $urls[] = (string) $loc['url'];
            }
            if (!empty($loc['parent_url'])) {
                $urls[] = (string) $loc['parent_url'];
            }
        }

        $urls[] = home_url('/catalog/');
        self::enqueue_urls($urls);
    }

    /**
     * Поставить URL в отложенную батч-очередь (отправка через 60 сек для склейки массовых правок).
     *
     * @param string[] $urls
     */
    public static function enqueue_urls(array $urls): void
    {
        if (!self::is_enabled() || self::is_local_site()) {
            return;
        }

        $host  = strtolower((string) wp_parse_url(home_url('/'), PHP_URL_HOST));
        $queue = get_option(self::OPTION_QUEUE, []);
        if (!is_array($queue)) {
            $queue = [];
        }

        $added = false;
        foreach ($urls as $u) {
            $u = trim((string) $u);
            if ($u === '' || !filter_var($u, FILTER_VALIDATE_URL)) {
                continue;
            }
            $u_host = strtolower((string) wp_parse_url($u, PHP_URL_HOST));
            if ($u_host !== $host) {
                continue;
            }
            if (!in_array($u, $queue, true)) {
                $queue[] = $u;
                $added   = true;
            }
        }

        if (!$added) {
            return;
        }

        // Ограничиваем размер очереди на случай массового импорта
        if (count($queue) > 5000) {
            $queue = array_slice($queue, -5000);
        }

        update_option(self::OPTION_QUEUE, $queue, false);

        if (!wp_next_scheduled(self::CRON_HOOK)) {
            wp_schedule_single_event(time() + 60, self::CRON_HOOK);
        }
    }

    /**
     * Обработчик WP-Cron: отправить накопленную очередь в IndexNow.
     */
    public static function flush_queue(): void
    {
        $queue = get_option(self::OPTION_QUEUE, []);
        if (!is_array($queue) || $queue === []) {
            return;
        }

        delete_option(self::OPTION_QUEUE);

        if (!self::is_enabled() || self::is_local_site()) {
            return;
        }

        foreach (array_chunk(array_values(array_unique($queue)), self::MAX_BATCH) as $batch) {
            self::submit_urls($batch);
        }
    }

    /**
     * Отправить ключевые SEO-страницы сайта (главная, каталог, карта, подборки, ВРИ и районы).
     */
    public static function ping_priority_pages(): array
    {
        $urls = [
            home_url('/'),
            home_url('/catalog/'),
            home_url('/map/'),
            home_url('/about/'),
            home_url('/contacts/'),
        ];

        foreach (Seo_Router::collections() as $slug => $col) {
            $urls[] = Seo_Router::collection_url((string) $slug);
        }

        $hub = Listing_Service::get_seo_hub_stats();
        foreach (($hub['land_uses'] ?? []) as $lu) {
            if (!empty($lu['url'])) {
                $urls[] = (string) $lu['url'];
            }
        }
        foreach (($hub['districts'] ?? []) as $dist) {
            if (!empty($dist['url'])) {
                $urls[] = (string) $dist['url'];
            }
        }

        return self::submit_urls($urls);
    }

    /**
     * Немедленная отправка массива URL в Yandex IndexNow (POST JSON).
     *
     * @param string[] $urls
     */
    public static function submit_urls(array $urls): array
    {
        if (self::is_local_site()) {
            $res = [
                'ok'      => false,
                'code'    => 0,
                'count'   => 0,
                'message' => 'Отправка пропущена: сайт открыт на локальном хосте.',
                'time'    => current_time('mysql'),
            ];
            update_option(self::OPTION_LAST_LOG, $res, false);
            return $res;
        }

        $host       = (string) wp_parse_url(home_url('/'), PHP_URL_HOST);
        $clean_urls = [];
        foreach ($urls as $u) {
            $u = trim((string) $u);
            if ($u !== '' && filter_var($u, FILTER_VALIDATE_URL) && strtolower((string) wp_parse_url($u, PHP_URL_HOST)) === strtolower($host)) {
                $clean_urls[] = $u;
            }
        }
        $clean_urls = array_values(array_unique($clean_urls));

        if ($clean_urls === []) {
            return [
                'ok'      => false,
                'code'    => 0,
                'count'   => 0,
                'message' => 'Нет валидных URL для отправки.',
                'time'    => current_time('mysql'),
            ];
        }

        $key     = self::get_key();
        $payload = [
            'host'        => $host,
            'key'         => $key,
            'keyLocation' => self::key_location_url(),
            'urlList'     => array_slice($clean_urls, 0, self::MAX_BATCH),
        ];

        $response = wp_remote_post(self::ENDPOINT, [
            'timeout'     => 15,
            'redirection' => 2,
            'headers'     => [
                'Content-Type' => 'application/json; charset=utf-8',
                'User-Agent'   => 'RkkLand-IndexNow/1.0 (+https://rkkland.ru)',
            ],
            'body'        => wp_json_encode($payload, JSON_UNESCAPED_SLASHES),
        ]);

        if (is_wp_error($response)) {
            $res = [
                'ok'      => false,
                'code'    => 0,
                'count'   => count($payload['urlList']),
                'message' => 'Ошибка сети: ' . $response->get_error_message(),
                'time'    => current_time('mysql'),
            ];
        } else {
            $code = (int) wp_remote_retrieve_response_code($response);
            $ok   = ($code === 200 || $code === 202);
            $msg  = match ($code) {
                200 => 'OK (200) — URL приняты Яндексом',
                202 => 'Accepted (202) — URL приняты, ключ проверяется Яндексом',
                403 => 'Forbidden (403) — проверьте доступность файла ' . self::key_location_url(),
                422 => 'Unprocessable Entity (422) — проверьте формат URL и домен',
                429 => 'Too Many Requests (429) — временное ограничение частоты',
                default => 'HTTP ' . $code . ': ' . mb_substr(trim((string) wp_remote_retrieve_body($response)), 0, 160),
            };
            $res = [
                'ok'      => $ok,
                'code'    => $code,
                'count'   => count($payload['urlList']),
                'message' => $msg,
                'time'    => current_time('mysql'),
            ];
        }

        update_option(self::OPTION_LAST_LOG, $res, false);
        return $res;
    }

    /**
     * Получить журнал последней отправки IndexNow.
     */
    public static function get_last_log(): ?array
    {
        $log = get_option(self::OPTION_LAST_LOG, null);
        return is_array($log) ? $log : null;
    }

    /**
     * WP-CLI: `wp rkk indexnow ping` / `wp rkk indexnow flush` / `wp rkk indexnow status`.
     */
    public static function cli_command(array $args): void
    {
        $sub = $args[0] ?? 'status';
        if ($sub === 'ping') {
            $res = self::ping_priority_pages();
            if ($res['ok']) {
                \WP_CLI::success(sprintf('IndexNow: отправлено %d URL (%s)', $res['count'], $res['message']));
            } else {
                \WP_CLI::warning(sprintf('IndexNow: %s', $res['message']));
            }
            return;
        }
        if ($sub === 'flush') {
            self::flush_queue();
            \WP_CLI::success('Очередь IndexNow обработана.');
            return;
        }

        $queue = get_option(self::OPTION_QUEUE, []);
        $log   = self::get_last_log();
        \WP_CLI::line('IndexNow enabled: ' . (self::is_enabled() ? 'yes' : 'no'));
        \WP_CLI::line('Key URL: ' . self::key_location_url());
        \WP_CLI::line('Queue size: ' . (is_array($queue) ? count($queue) : 0));
        if ($log) {
            \WP_CLI::line(sprintf('Last log: [%s] HTTP %d (%d URLs) — %s', $log['time'], $log['code'], $log['count'], $log['message']));
        }
    }
}
