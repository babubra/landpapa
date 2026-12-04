<?php
/**
 * Админский REST API плагина (/wp-json/rkk/v1/admin/...).
 * Все эндпоинты защищены проверкой прав edit_posts / manage_options и WP Nonce.
 */

declare(strict_types=1);

namespace RkkLand\Api;

use RkkLand\Listing_Service;
use RkkLand\Owner_Repository;
use RkkLand\Plot_Repository;
use RkkLand\Post_Types;
use RkkLand\Services\DaData_Client;
use RkkLand\Services\Email_Notifier;
use RkkLand\Services\Nspd_Client;
use RkkLand\Services\Telegram_Notifier;
use WP_REST_Request;
use WP_REST_Response;

if (!defined('ABSPATH')) {
    exit;
}

class Rest_Admin
{
    public const NAMESPACE = 'rkk/v1';

    public static function register(): void
    {
        add_action('rest_api_init', [self::class, 'register_routes']);
    }

    public static function can_edit(): bool
    {
        return current_user_can('edit_posts');
    }

    public static function can_manage(): bool
    {
        return current_user_can('manage_options');
    }

    public static function register_routes(): void
    {
        // Участки: список и создание
        register_rest_route(self::NAMESPACE, '/admin/plots', [
            [
                'methods'             => 'GET',
                'callback'            => [self::class, 'list_plots'],
                'permission_callback' => [self::class, 'can_edit'],
            ],
            [
                'methods'             => 'POST',
                'callback'            => [self::class, 'create_plot'],
                'permission_callback' => [self::class, 'can_edit'],
            ],
        ]);

        // Участок по ID: чтение, обновление, удаление
        register_rest_route(self::NAMESPACE, '/admin/plots/(?P<id>\d+)', [
            [
                'methods'             => 'GET',
                'callback'            => [self::class, 'get_plot'],
                'permission_callback' => [self::class, 'can_edit'],
            ],
            [
                'methods'             => 'PUT,PATCH',
                'callback'            => [self::class, 'update_plot'],
                'permission_callback' => [self::class, 'can_edit'],
            ],
            [
                'methods'             => 'DELETE',
                'callback'            => [self::class, 'delete_plot'],
                'permission_callback' => [self::class, 'can_edit'],
            ],
        ]);

        // Проверка дубликата кадастрового номера
        register_rest_route(self::NAMESPACE, '/admin/plots/check-cadastral', [
            'methods'             => 'GET',
            'callback'            => [self::class, 'check_cadastral'],
            'permission_callback' => [self::class, 'can_edit'],
        ]);

        // Админская карта полигонов (viewport + кластеры)
        register_rest_route(self::NAMESPACE, '/admin/plots/map', [
            'methods'             => 'GET',
            'callback'            => [self::class, 'get_plots_map'],
            'permission_callback' => [self::class, 'can_edit'],
        ]);

        // Массовые операции над участками
        register_rest_route(self::NAMESPACE, '/admin/plots/bulk-delete', [
            'methods'             => 'POST',
            'callback'            => [self::class, 'bulk_delete'],
            'permission_callback' => [self::class, 'can_edit'],
        ]);

        register_rest_route(self::NAMESPACE, '/admin/plots/bulk-assign', [
            'methods'             => 'POST',
            'callback'            => [self::class, 'bulk_assign'],
            'permission_callback' => [self::class, 'can_edit'],
        ]);

        register_rest_route(self::NAMESPACE, '/admin/plots/bulk-update', [
            'methods'             => 'POST',
            'callback'            => [self::class, 'bulk_update'],
            'permission_callback' => [self::class, 'can_edit'],
        ]);

        // Создать новое объявление из выбранных участков
        register_rest_route(self::NAMESPACE, '/admin/plots/create-listing', [
            'methods'             => 'POST',
            'callback'            => [self::class, 'create_listing_from_plots'],
            'permission_callback' => [self::class, 'can_edit'],
        ]);

        // NSPD: одиночный запрос и импорт одного элемента из JSON-списка (для батчевого прогресса)
        register_rest_route(self::NAMESPACE, '/admin/plots/nspd-lookup', [
            'methods'             => 'POST',
            'callback'            => [self::class, 'nspd_lookup'],
            'permission_callback' => [self::class, 'can_edit'],
        ]);

        register_rest_route(self::NAMESPACE, '/admin/plots/import-item', [
            'methods'             => 'POST',
            'callback'            => [self::class, 'import_item'],
            'permission_callback' => [self::class, 'can_edit'],
        ]);

        // DaData: подсказки и резолв иерархии локаций
        register_rest_route(self::NAMESPACE, '/admin/geo/suggest', [
            'methods'             => 'GET',
            'callback'            => [self::class, 'geo_suggest'],
            'permission_callback' => [self::class, 'can_edit'],
        ]);

        register_rest_route(self::NAMESPACE, '/admin/geo/resolve', [
            'methods'             => 'POST',
            'callback'            => [self::class, 'geo_resolve'],
            'permission_callback' => [self::class, 'can_edit'],
        ]);

        // Владельцы (приватный справочник)
        register_rest_route(self::NAMESPACE, '/admin/owners', [
            [
                'methods'             => 'GET',
                'callback'            => [self::class, 'list_owners'],
                'permission_callback' => [self::class, 'can_edit'],
            ],
            [
                'methods'             => 'POST',
                'callback'            => [self::class, 'create_owner'],
                'permission_callback' => [self::class, 'can_edit'],
            ],
        ]);

        register_rest_route(self::NAMESPACE, '/admin/owners/(?P<id>\d+)', [
            [
                'methods'             => 'PUT,PATCH',
                'callback'            => [self::class, 'update_owner'],
                'permission_callback' => [self::class, 'can_edit'],
            ],
            [
                'methods'             => 'DELETE',
                'callback'            => [self::class, 'delete_owner'],
                'permission_callback' => [self::class, 'can_edit'],
            ],
        ]);

        // Поиск объявлений для привязки в админке (по ID, заголовку, локации или слагу)
        register_rest_route(self::NAMESPACE, '/admin/listings/search', [
            'methods'             => 'GET',
            'callback'            => [self::class, 'search_listings'],
            'permission_callback' => [self::class, 'can_edit'],
        ]);

        // Проверка прокси и Telegram
        register_rest_route(self::NAMESPACE, '/admin/settings/check-proxy', [
            'methods'             => 'POST',
            'callback'            => [self::class, 'check_proxy'],
            'permission_callback' => [self::class, 'can_manage'],
        ]);

        register_rest_route(self::NAMESPACE, '/admin/settings/check-telegram', [
            'methods'             => 'POST',
            'callback'            => [self::class, 'check_telegram'],
            'permission_callback' => [self::class, 'can_manage'],
        ]);

        register_rest_route(self::NAMESPACE, '/admin/settings/check-email', [
            'methods'             => 'POST',
            'callback'            => [self::class, 'check_email'],
            'permission_callback' => [self::class, 'can_manage'],
        ]);
    }

    public static function list_plots(WP_REST_Request $request): WP_REST_Response
    {
        $res = Plot_Repository::paginate_admin([
            'page'         => $request->get_param('page') ?: 1,
            'per_page'     => $request->get_param('per_page') ?: 20,
            'search'       => $request->get_param('search') ?: '',
            'status'       => $request->get_param('status') ?: '',
            'listing_id'   => $request->get_param('listing_id') ?? '',
            'land_use_id'  => $request->get_param('land_use_id') ?: '',
            'has_geometry' => $request->get_param('has_geometry') ?? '',
        ]);
        return new WP_REST_Response($res, 200);
    }

    public static function get_plot(WP_REST_Request $request): WP_REST_Response
    {
        $plot = Plot_Repository::find((int) $request['id'], true);
        if (!$plot) {
            return new WP_REST_Response(['message' => 'Участок не найден'], 404);
        }
        return new WP_REST_Response($plot, 200);
    }

    public static function create_plot(WP_REST_Request $request): WP_REST_Response
    {
        $body = $request->get_json_params() ?: $request->get_params();
        $id   = Plot_Repository::create($body);
        if ($id <= 0) {
            return new WP_REST_Response(['message' => 'Не удалось создать участок'], 500);
        }
        return new WP_REST_Response(Plot_Repository::find($id, true), 201);
    }

    public static function update_plot(WP_REST_Request $request): WP_REST_Response
    {
        $id   = (int) $request['id'];
        $body = $request->get_json_params() ?: $request->get_params();
        if (!Plot_Repository::update($id, $body)) {
            return new WP_REST_Response(['message' => 'Участок не найден'], 404);
        }
        return new WP_REST_Response(Plot_Repository::find($id, true), 200);
    }

    public static function delete_plot(WP_REST_Request $request): WP_REST_Response
    {
        $id = (int) $request['id'];
        if (!Plot_Repository::delete($id)) {
            return new WP_REST_Response(['message' => 'Участок не найден'], 404);
        }
        return new WP_REST_Response(['deleted' => true, 'id' => $id], 200);
    }

    public static function check_cadastral(WP_REST_Request $request): WP_REST_Response
    {
        $cad        = (string) ($request->get_param('cadastral_number') ?: '');
        $exclude_id = $request->get_param('exclude_id') ? (int) $request->get_param('exclude_id') : null;
        $existing   = Plot_Repository::find_by_cadastral($cad, $exclude_id);

        if ($existing) {
            return new WP_REST_Response([
                'exists'  => true,
                'plot_id' => $existing['id'],
                'address' => $existing['address'],
                'status'  => $existing['status'],
            ], 200);
        }

        return new WP_REST_Response(['exists' => false], 200);
    }

    public static function get_plots_map(WP_REST_Request $request): WP_REST_Response
    {
        $north = $request->get_param('north') !== null ? (float) $request->get_param('north') : null;
        $south = $request->get_param('south') !== null ? (float) $request->get_param('south') : null;
        $east  = $request->get_param('east') !== null ? (float) $request->get_param('east') : null;
        $west  = $request->get_param('west') !== null ? (float) $request->get_param('west') : null;
        $zoom  = $request->get_param('zoom') !== null ? (int) $request->get_param('zoom') : null;

        return new WP_REST_Response(Plot_Repository::get_admin_map_data($north, $south, $east, $west, $zoom), 200);
    }

    public static function bulk_delete(WP_REST_Request $request): WP_REST_Response
    {
        $body = $request->get_json_params() ?: [];
        $ids  = is_array($body['plot_ids'] ?? null) ? $body['plot_ids'] : [];
        return new WP_REST_Response(['deleted' => Plot_Repository::bulk_delete($ids)], 200);
    }

    public static function bulk_assign(WP_REST_Request $request): WP_REST_Response
    {
        $body       = $request->get_json_params() ?: [];
        $ids        = is_array($body['plot_ids'] ?? null) ? $body['plot_ids'] : [];
        $listing_id = isset($body['listing_id']) && $body['listing_id'] !== '' ? (int) $body['listing_id'] : null;
        return new WP_REST_Response(['updated' => Plot_Repository::bulk_assign($ids, $listing_id)], 200);
    }

    public static function bulk_update(WP_REST_Request $request): WP_REST_Response
    {
        $body   = $request->get_json_params() ?: [];
        $ids    = is_array($body['plot_ids'] ?? null) ? $body['plot_ids'] : [];
        $fields = is_array($body['fields'] ?? null) ? $body['fields'] : [];
        return new WP_REST_Response(['updated' => Plot_Repository::bulk_update($ids, $fields)], 200);
    }

    /**
     * Создать новое объявление из выбранных участков с автоподбором локации по адресу.
     */
    public static function create_listing_from_plots(WP_REST_Request $request): WP_REST_Response
    {
        $body   = $request->get_json_params() ?: [];
        $ids    = array_values(array_unique(array_filter(array_map('intval', is_array($body['plot_ids'] ?? null) ? $body['plot_ids'] : []))));
        if ($ids === []) {
            return new WP_REST_Response(['message' => 'Не выбрано ни одного участка'], 400);
        }

        $title  = trim(sanitize_text_field((string) ($body['title'] ?? '')));
        $status = in_array((string) ($body['status'] ?? 'draft'), ['draft', 'publish'], true)
            ? (string) $body['status']
            : 'draft';

        // Создаём объявление-черновик
        $listing_id = wp_insert_post([
            'post_type'   => Post_Types::CPT_LISTING,
            'post_status' => $status,
            'post_title'  => $title !== '' ? $title : 'Продажа участка',
        ], true);

        if (is_wp_error($listing_id)) {
            return new WP_REST_Response(['message' => 'Не удалось создать объявление: ' . $listing_id->get_error_message()], 500);
        }

        $listing_id = (int) $listing_id;

        // Привязываем все выбранные участки и пересчитываем агрегаты
        Plot_Repository::bulk_assign($ids, $listing_id);

        // Пытаемся автоматически определить локацию по адресу первого участка
        $first_plot = Plot_Repository::find($ids[0], false);
        if ($first_plot && !empty($first_plot['address'])) {
            $addr_lower = mb_strtolower((string) $first_plot['address']);
            $all_locs   = get_terms(['taxonomy' => Post_Types::TAX_LOCATION, 'hide_empty' => false]);
            if (!is_wp_error($all_locs) && is_array($all_locs)) {
                $best_term  = null;
                $best_depth = -1;
                foreach ($all_locs as $t) {
                    $type = (string) get_term_meta($t->term_id, 'location_type', true);
                    if ($type === 'region') {
                        continue;
                    }
                    $name_l = mb_strtolower($t->name);
                    if (mb_strlen($name_l) >= 3 && str_contains($addr_lower, $name_l)) {
                        $depth = count(get_ancestors($t->term_id, Post_Types::TAX_LOCATION, 'taxonomy'));
                        if ($depth > $best_depth) {
                            $best_term  = $t;
                            $best_depth = $depth;
                        }
                    }
                }
                if ($best_term instanceof \WP_Term) {
                    wp_set_object_terms($listing_id, [(int) $best_term->term_id], Post_Types::TAX_LOCATION, false);
                }
            }
        }

        // Если название не задано вручную — генерируем умный заголовок сразу
        $final_title = $title !== '' ? $title : Listing_Service::get_display_title($listing_id);
        wp_update_post([
            'ID'         => $listing_id,
            'post_title' => $final_title,
        ]);

        return new WP_REST_Response([
            'listing_id' => $listing_id,
            'title'      => $final_title,
            'plots_cnt'  => count($ids),
            'edit_url'   => admin_url('post.php?post=' . $listing_id . '&action=edit'),
        ], 201);
    }

    public static function nspd_lookup(WP_REST_Request $request): WP_REST_Response
    {
        $body   = $request->get_json_params() ?: $request->get_params();
        $cad    = trim((string) ($body['cadastral_number'] ?? ''));
        $bypass = !empty($body['bypass_circuit']);
        if ($bypass) {
            Nspd_Client::reset_circuit();
        }
        $res = Nspd_Client::get_object_info($cad, $bypass);
        return new WP_REST_Response($res, 200);
    }

    /**
     * Импорт одного участка из JSON-файла (вызывается по очереди с прогресс-баром на фронте).
     */
    public static function import_item(WP_REST_Request $request): WP_REST_Response
    {
        $item = $request->get_json_params() ?: [];
        $cad  = trim((string) ($item['cadastral_number'] ?? ''));
        if ($cad === '') {
            return new WP_REST_Response([
                'cadastral_number' => '',
                'status'           => 'error',
                'nspd_status'      => null,
                'message'          => 'Отсутствует cadastral_number',
            ], 200);
        }

        $fetch_nspd  = !isset($item['fetch_nspd']) || (bool) $item['fetch_nspd'];
        $nspd_status = null;
        $nspd_data   = null;

        if ($fetch_nspd) {
            $nspd = Nspd_Client::get_object_info($cad);
            if ($nspd['found'] && is_array($nspd['data'])) {
                $nspd_status = 'success';
                $nspd_data   = $nspd['data'];
            } else {
                $nspd_status = $nspd['error'] ? 'error' : 'not_found';
            }
        }

        // Резолв ВРИ по коду или названию (если передан строкой)
        $land_use_id = !empty($item['land_use_id']) ? (int) $item['land_use_id'] : null;
        if (!$land_use_id && !empty($item['land_use'])) {
            $term = get_term_by('slug', (string) $item['land_use'], Post_Types::TAX_LAND_USE)
                ?: get_term_by('name', (string) $item['land_use'], Post_Types::TAX_LAND_USE);
            if ($term instanceof \WP_Term) {
                $land_use_id = (int) $term->term_id;
            }
        }

        $payload = [
            'cadastral_number' => $cad,
            'area'             => $item['area'] ?? ($nspd_data['area_sq_m'] ?? null),
            'address'          => $item['address'] ?? ($nspd_data['address'] ?? null),
            'price_public'     => $item['price_public'] ?? ($item['price'] ?? null),
            'price_private'    => $item['price_private'] ?? null,
            'status'           => $item['status'] ?? 'active',
            'comment'          => $item['comment'] ?? null,
            'listing_id'       => $item['listing_id'] ?? null,
        ];

        if ($land_use_id) {
            $payload['land_use_term_id'] = $land_use_id;
        }
        if ($nspd_data && !empty($nspd_data['polygon_coords'])) {
            $payload['polygon_coords'] = $nspd_data['polygon_coords'];
        } elseif ($nspd_data && $nspd_data['centroid_lat'] !== null) {
            $payload['centroid_lat'] = $nspd_data['centroid_lat'];
            $payload['centroid_lng'] = $nspd_data['centroid_lng'];
        }

        $existing = Plot_Repository::find_by_cadastral($cad);
        if ($existing) {
            // Не затираем заполненные поля пустыми значениями
            $update_payload = array_filter($payload, static fn ($v) => $v !== null && $v !== '');
            Plot_Repository::update((int) $existing['id'], $update_payload);
            return new WP_REST_Response([
                'cadastral_number' => $cad,
                'plot_id'          => (int) $existing['id'],
                'status'           => 'updated',
                'nspd_status'      => $nspd_status,
                'message'          => 'Обновлён существующий участок #' . $existing['id'],
            ], 200);
        }

        $new_id = Plot_Repository::create($payload);
        return new WP_REST_Response([
            'cadastral_number' => $cad,
            'plot_id'          => $new_id,
            'status'           => $new_id > 0 ? 'created' : 'error',
            'nspd_status'      => $nspd_status,
            'message'          => $new_id > 0 ? 'Создан участок #' . $new_id : 'Ошибка записи в БД',
        ], 200);
    }

    public static function geo_suggest(WP_REST_Request $request): WP_REST_Response
    {
        $query = (string) ($request->get_param('query') ?: '');
        return new WP_REST_Response([
            'suggestions' => DaData_Client::suggest_settlement($query),
        ], 200);
    }

    public static function geo_resolve(WP_REST_Request $request): WP_REST_Response
    {
        $body = $request->get_json_params() ?: [];
        if (empty($body['name'])) {
            return new WP_REST_Response(['message' => 'Укажите название локации'], 400);
        }
        return new WP_REST_Response(DaData_Client::resolve_location($body), 200);
    }

    public static function list_owners(WP_REST_Request $request): WP_REST_Response
    {
        $search = (string) ($request->get_param('search') ?: '');
        return new WP_REST_Response(['items' => Owner_Repository::all($search)], 200);
    }

    public static function create_owner(WP_REST_Request $request): WP_REST_Response
    {
        $body = $request->get_json_params() ?: [];
        if (empty($body['name'])) {
            return new WP_REST_Response(['message' => 'Укажите ФИО владельца'], 400);
        }
        $id = Owner_Repository::create($body);
        return new WP_REST_Response(Owner_Repository::find($id), 201);
    }

    public static function update_owner(WP_REST_Request $request): WP_REST_Response
    {
        $id   = (int) $request['id'];
        $body = $request->get_json_params() ?: [];
        Owner_Repository::update($id, $body);
        return new WP_REST_Response(Owner_Repository::find($id), 200);
    }

    public static function delete_owner(WP_REST_Request $request): WP_REST_Response
    {
        $id = (int) $request['id'];
        Owner_Repository::delete($id);
        return new WP_REST_Response(['deleted' => true, 'id' => $id], 200);
    }

    public static function search_listings(WP_REST_Request $request): WP_REST_Response
    {
        $q     = trim((string) ($request->get_param('q') ?: ''));
        $items = [];
        $seen  = [];

        $add_post = static function (int $id) use (&$items, &$seen): void {
            if ($id <= 0 || isset($seen[$id]) || get_post_type($id) !== Post_Types::CPT_LISTING) {
                return;
            }
            $seen[$id] = true;
            $items[]   = [
                'id'    => $id,
                'title' => Listing_Service::get_display_title($id),
            ];
        };

        // Поиск по точному ID объявления (например, "1245" или "#1245")
        $num = ltrim($q, '#');
        if ($num !== '' && ctype_digit($num)) {
            $add_post((int) $num);
        }

        // Поиск по названию локации (например, "Синявино" или "Голубево")
        if ($q !== '' && mb_strlen($q) >= 2) {
            $loc_terms = get_terms([
                'taxonomy'   => Post_Types::TAX_LOCATION,
                'search'     => $q,
                'hide_empty' => false,
                'number'     => 10,
                'fields'     => 'ids',
            ]);
            if (!is_wp_error($loc_terms) && !empty($loc_terms)) {
                $by_loc = get_posts([
                    'post_type'      => Post_Types::CPT_LISTING,
                    'post_status'    => ['publish', 'draft', 'pending'],
                    'posts_per_page' => 25,
                    'fields'         => 'ids',
                    'tax_query'      => [[
                        'taxonomy'         => Post_Types::TAX_LOCATION,
                        'field'            => 'term_id',
                        'terms'            => array_map('intval', $loc_terms),
                        'include_children' => true,
                    ]],
                ]);
                foreach ($by_loc as $pid) {
                    $add_post((int) $pid);
                }
            }
        }

        // Поиск по заголовку / описанию
        $query_args = [
            'post_type'      => Post_Types::CPT_LISTING,
            'post_status'    => ['publish', 'draft', 'pending'],
            'posts_per_page' => 30,
            'fields'         => 'ids',
            'orderby'        => 'date',
            'order'          => 'DESC',
        ];
        if ($q !== '') {
            $query_args['s'] = $q;
        }
        foreach (get_posts($query_args) as $pid) {
            $add_post((int) $pid);
            if (count($items) >= 40) {
                break;
            }
        }

        return new WP_REST_Response(['items' => $items], 200);
    }

    public static function check_proxy(WP_REST_Request $request): WP_REST_Response
    {
        $body  = $request->get_json_params() ?: [];
        $proxy = (string) ($body['proxy'] ?? '');
        $url   = (string) ($body['test_url'] ?? 'https://api.ipify.org?format=json');
        return new WP_REST_Response(Telegram_Notifier::check_proxy($proxy, $url), 200);
    }

    public static function check_telegram(): WP_REST_Response
    {
        $res = Telegram_Notifier::send_message('✅ Проверка связи: уведомления о заявках с сайта настроены.');
        return new WP_REST_Response($res, 200);
    }

    public static function check_email(): WP_REST_Response
    {
        $res = Email_Notifier::send_test();
        return new WP_REST_Response($res, 200);
    }
}
