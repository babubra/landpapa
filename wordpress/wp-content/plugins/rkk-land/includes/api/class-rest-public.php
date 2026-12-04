<?php
/**
 * Публичный REST API плагина (/wp-json/rkk/v1/...).
 */

declare(strict_types=1);

namespace RkkLand\Api;

use RkkLand\Listing_Service;
use RkkLand\Plot_Repository;
use RkkLand\Post_Types;
use RkkLand\Services\Email_Notifier;
use RkkLand\Services\Telegram_Notifier;
use WP_REST_Request;
use WP_REST_Response;

if (!defined('ABSPATH')) {
    exit;
}

class Rest_Public
{
    public const NAMESPACE = 'rkk/v1';

    public static function register(): void
    {
        add_action('rest_api_init', [self::class, 'register_routes']);
    }

    public static function register_routes(): void
    {
        register_rest_route(self::NAMESPACE, '/plots/all', [
            'methods'             => 'GET',
            'callback'            => [self::class, 'get_all_plots'],
            'permission_callback' => '__return_true',
        ]);

        register_rest_route(self::NAMESPACE, '/plots/count', [
            'methods'             => 'GET',
            'callback'            => [self::class, 'get_plots_count'],
            'permission_callback' => '__return_true',
        ]);

        register_rest_route(self::NAMESPACE, '/plots/polygons', [
            'methods'             => 'GET',
            'callback'            => [self::class, 'get_plots_polygons'],
            'permission_callback' => '__return_true',
        ]);

        register_rest_route(self::NAMESPACE, '/listings', [
            'methods'             => 'GET',
            'callback'            => [self::class, 'get_listings'],
            'permission_callback' => '__return_true',
        ]);

        register_rest_route(self::NAMESPACE, '/leads', [
            'methods'             => 'POST',
            'callback'            => [self::class, 'create_lead'],
            'permission_callback' => '__return_true',
        ]);
    }

    public static function get_all_plots(WP_REST_Request $request): WP_REST_Response
    {
        $filters   = self::extract_filters($request);
        $cache_key = 'rkk_map_all_' . md5((string) wp_json_encode($filters));
        $cached    = get_transient($cache_key);

        if (is_array($cached)) {
            return new WP_REST_Response($cached, 200);
        }

        $points  = Plot_Repository::query_public_points($filters);
        $payload = [
            'plots' => $points,
            'total' => count($points),
        ];
        set_transient($cache_key, $payload, 300);

        return new WP_REST_Response($payload, 200);
    }

    public static function get_plots_count(WP_REST_Request $request): WP_REST_Response
    {
        $filters = self::extract_filters($request);
        $points  = Plot_Repository::query_public_points($filters);

        return new WP_REST_Response([
            'count' => count($points),
        ], 200);
    }

    public static function get_plots_polygons(WP_REST_Request $request): WP_REST_Response
    {
        $north = $request->get_param('north');
        $south = $request->get_param('south');
        $east  = $request->get_param('east');
        $west  = $request->get_param('west');

        if ($north === null || $south === null || $east === null || $west === null) {
            return new WP_REST_Response(['polygons' => [], 'total' => 0], 200);
        }

        $filters  = self::extract_filters($request);
        $polygons = Plot_Repository::query_public_polygons(
            (float) $north,
            (float) $south,
            (float) $east,
            (float) $west,
            $filters
        );

        return new WP_REST_Response([
            'polygons' => $polygons,
            'total'    => count($polygons),
        ], 200);
    }

    public static function get_listings(WP_REST_Request $request): WP_REST_Response
    {
        $params         = self::extract_filters($request);
        $params['page'] = (int) ($request->get_param('page') ?: 1);
        $params['size'] = (int) ($request->get_param('size') ?: 12);
        $params['sort'] = sanitize_text_field((string) ($request->get_param('sort') ?: 'newest'));

        return new WP_REST_Response(Listing_Service::query_catalog($params), 200);
    }

    /**
     * Приём заявки на обратный звонок с Honeypot-защитой, rate-limit и уведомлением в Telegram.
     */
    public static function create_lead(WP_REST_Request $request): WP_REST_Response
    {
        $body = $request->get_json_params();
        if (!is_array($body)) {
            $body = $request->get_params();
        }

        // Honeypot: если скрытое поле заполнено ботом — тихо возвращаем 200 OK
        $honeypot = trim((string) ($body['website'] ?? $body['company_site'] ?? ''));
        if ($honeypot !== '') {
            return new WP_REST_Response(['success' => true, 'message' => 'Заявка принята'], 200);
        }

        $phone   = trim(sanitize_text_field((string) ($body['phone'] ?? '')));
        $name    = trim(sanitize_text_field((string) ($body['name'] ?? '')));
        $comment = trim(sanitize_textarea_field((string) ($body['comment'] ?? '')));
        $source  = esc_url_raw((string) ($body['source_url'] ?? wp_get_referer() ?? ''));

        if ($phone === '' || mb_strlen(preg_replace('/\D+/', '', $phone)) < 7) {
            return new WP_REST_Response([
                'success' => false,
                'message' => 'Укажите корректный номер телефона.',
            ], 400);
        }

        // Простой rate-limit: не более 5 заявок за 10 минут с одного IP
        $ip      = sanitize_text_field((string) ($_SERVER['REMOTE_ADDR'] ?? ''));
        $rl_key  = 'rkk_lead_rl_' . md5($ip);
        $rl_cnt  = (int) get_transient($rl_key);
        if ($rl_cnt >= 5) {
            return new WP_REST_Response([
                'success' => false,
                'message' => 'Слишком много запросов. Попробуйте через несколько минут.',
            ], 429);
        }
        set_transient($rl_key, $rl_cnt + 1, 600);

        $title = sprintf('Заявка: %s (%s)', $name !== '' ? $name : 'Без имени', $phone);
        $id    = wp_insert_post([
            'post_type'   => Post_Types::CPT_LEAD,
            'post_status' => 'publish',
            'post_title'  => $title,
        ], true);

        if (is_wp_error($id)) {
            return new WP_REST_Response([
                'success' => false,
                'message' => 'Не удалось сохранить заявку.',
            ], 500);
        }

        $ua = sanitize_text_field(mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 500));
        update_post_meta($id, '_rkk_lead_name', $name);
        update_post_meta($id, '_rkk_lead_phone', $phone);
        update_post_meta($id, '_rkk_lead_comment', $comment);
        update_post_meta($id, '_rkk_lead_source_url', $source);
        update_post_meta($id, '_rkk_lead_ip', $ip);
        update_post_meta($id, '_rkk_lead_ua', $ua);
        update_post_meta($id, '_rkk_lead_status', 'new');

        $lead_data = [
            'id'         => (int) $id,
            'name'       => $name,
            'phone'      => $phone,
            'comment'    => $comment,
            'source_url' => $source,
        ];

        // Отправка уведомлений по Email и в Telegram (ошибка доставки не ломает ответ пользователю)
        Email_Notifier::send_lead_notification($lead_data);
        Telegram_Notifier::send_message(Telegram_Notifier::format_lead_message($lead_data));

        return new WP_REST_Response([
            'success' => true,
            'id'      => (int) $id,
            'message' => 'Спасибо! Ваша заявка отправлена, мы скоро свяжемся с вами.',
        ], 201);
    }

    private static function extract_filters(WP_REST_Request $request): array
    {
        return [
            'location_id' => $request->get_param('location_id'),
            'locations'   => $request->get_param('locations'),
            'land_use_id' => $request->get_param('land_use_id') ?? $request->get_param('land_use'),
            'near_sea'    => $request->get_param('near_sea'),
            'price_min'   => $request->get_param('price_min'),
            'price_max'   => $request->get_param('price_max'),
            'area_min'    => $request->get_param('area_min'),
            'area_max'    => $request->get_param('area_max'),
        ];
    }
}
