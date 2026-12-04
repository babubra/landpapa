<?php
/**
 * Уведомления в Telegram с поддержкой HTTP/SOCKS5 прокси и повторных попыток.
 * Порт backend/app/services/telegram.py.
 */

declare(strict_types=1);

namespace RkkLand\Services;

use RkkLand\Settings;

if (!defined('ABSPATH')) {
    exit;
}

class Telegram_Notifier
{
    private const MAX_ATTEMPTS = 3;
    private const TIMEOUT      = 15;

    /**
     * Собрать URL прокси из настроек.
     */
    public static function build_proxy_url(): ?string
    {
        $host = trim(Settings::get('tg_proxy_host'));
        if ($host === '') {
            return null;
        }

        $scheme = strtolower(trim(Settings::get('tg_proxy_type', 'http')));
        if (!in_array($scheme, ['http', 'https', 'socks5', 'socks5h'], true)) {
            $scheme = 'http';
        }

        $host = (string) preg_replace('#^(https?|socks5h?)://#i', '', $host);
        $host = trim($host, '/');

        $port = trim(Settings::get('tg_proxy_port'));
        if (str_contains($host, ':') && $port === '') {
            [$host, $port] = explode(':', $host, 2);
        }

        $user = trim(Settings::get('tg_proxy_user'));
        $pass = trim(Settings::get('tg_proxy_password'));

        $auth = '';
        if ($user !== '' && $pass !== '') {
            $auth = rawurlencode($user) . ':' . rawurlencode($pass) . '@';
        } elseif ($user !== '') {
            $auth = rawurlencode($user) . '@';
        }

        return $port !== '' ? "{$scheme}://{$auth}{$host}:{$port}" : "{$scheme}://{$auth}{$host}";
    }

    /**
     * Замаскировать пароль в адресе прокси для вывода в админке.
     */
    public static function mask_proxy_url(?string $proxy_url): ?string
    {
        if ($proxy_url === null || !str_contains($proxy_url, '@')) {
            return $proxy_url;
        }
        return (string) preg_replace('#(://[^:@]+):[^@]+@#', '$1:***@', $proxy_url);
    }

    /**
     * Сформировать текст уведомления о новой заявке.
     */
    public static function format_lead_message(array $lead): string
    {
        $name    = !empty($lead['name']) ? (string) $lead['name'] : 'не указано';
        $phone   = (string) ($lead['phone'] ?? '');
        $comment = !empty($lead['comment']) ? (string) $lead['comment'] : '-';
        $source  = !empty($lead['source_url']) ? (string) $lead['source_url'] : 'неизвестно';

        return "🔔 *Новая заявка!*\n\n"
            . "👤 *Имя:* {$name}\n"
            . "📞 *Телефон:* `{$phone}`\n"
            . "💬 *Коммент:* {$comment}\n"
            . "🔗 *Источник:* {$source}";
    }

    /**
     * Отправить сообщение в Telegram.
     *
     * @return array{success:bool, error:?string, proxy:?string, elapsed_ms:float}
     */
    public static function send_message(string $text): array
    {
        $start     = microtime(true);
        $bot_token = trim(Settings::get('tg_bot_token'));
        $chat_id   = trim(Settings::get('tg_chat_id'));
        $proxy_url = self::build_proxy_url();

        if ($bot_token === '' || $chat_id === '') {
            return [
                'success'    => false,
                'error'      => 'Не заданы токен бота или Chat ID',
                'proxy'      => self::mask_proxy_url($proxy_url),
                'elapsed_ms' => round((microtime(true) - $start) * 1000, 1),
            ];
        }

        $url     = "https://api.telegram.org/bot{$bot_token}/sendMessage";
        $payload = wp_json_encode([
            'chat_id'    => $chat_id,
            'text'       => $text,
            'parse_mode' => 'Markdown',
        ]);

        $last_error = 'Неизвестная ошибка';
        for ($attempt = 1; $attempt <= self::MAX_ATTEMPTS; $attempt++) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => $payload,
                CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
                CURLOPT_TIMEOUT        => self::TIMEOUT,
                CURLOPT_CONNECTTIMEOUT => 10,
            ]);

            if ($proxy_url !== null) {
                Nspd_Client::apply_proxy($ch, $proxy_url);
            }

            $body      = curl_exec($ch);
            $curl_err  = curl_error($ch);
            $http_code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($body !== false && $curl_err === '' && $http_code === 200) {
                return [
                    'success'    => true,
                    'error'      => null,
                    'proxy'      => self::mask_proxy_url($proxy_url),
                    'elapsed_ms' => round((microtime(true) - $start) * 1000, 1),
                ];
            }

            $last_error = $curl_err !== '' ? $curl_err : "HTTP {$http_code}: " . mb_substr((string) $body, 0, 250);
            if ($http_code > 0 && $http_code < 500) {
                break;
            }
            if ($attempt < self::MAX_ATTEMPTS) {
                sleep($attempt);
            }
        }

        return [
            'success'    => false,
            'error'      => $last_error,
            'proxy'      => self::mask_proxy_url($proxy_url),
            'elapsed_ms' => round((microtime(true) - $start) * 1000, 1),
        ];
    }

    /**
     * Проверка соединения через указанный прокси (как /api/admin/settings/check-proxy).
     */
    public static function check_proxy(string $proxy, string $test_url = 'https://api.ipify.org?format=json'): array
    {
        $start = microtime(true);
        $ch    = curl_init($test_url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_SSL_VERIFYPEER => false,
        ]);

        if (trim($proxy) !== '') {
            Nspd_Client::apply_proxy($ch, $proxy);
        }

        $body      = curl_exec($ch);
        $err       = curl_error($ch);
        $http_code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $elapsed = round((microtime(true) - $start) * 1000, 1);

        if ($body === false || $err !== '') {
            return [
                'success'     => false,
                'status_code' => null,
                'ip'          => null,
                'error'       => $err,
                'elapsed_ms'  => $elapsed,
            ];
        }

        $json = json_decode((string) $body, true);
        $ip   = is_array($json) ? ($json['ip'] ?? $json['origin'] ?? null) : null;

        return [
            'success'     => $http_code === 200,
            'status_code' => $http_code,
            'ip'          => $ip,
            'error'       => $http_code === 200 ? null : "HTTP {$http_code}",
            'elapsed_ms'  => $elapsed,
        ];
    }
}
