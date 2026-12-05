<?php
/**
 * Репозиторий земельных участков (wp_rkk_plots).
 * Обеспечивает CRUD, массовые операции, пространственные запросы и синхронизацию агрегатов объявлений.
 */

declare(strict_types=1);

namespace RkkLand;

if (!defined('ABSPATH')) {
    exit;
}

class Plot_Repository
{
    public const STATUSES = ['active', 'reserved', 'sold'];

    /** Порог расстояния до береговой линии Балтийского моря для признака «У моря» (км). */
    public const NEAR_SEA_MAX_KM = 6.0;

    /**
     * Опорные точки береговой линии Балтийского моря Калининградской области [lat, lng]
     * (от юга Балтийской косы до границы Куршской косы с Литвой).
     */
    private const BALTIC_COASTLINE = [
        [54.455, 19.650], [54.560, 19.775], [54.645, 19.878], [54.700, 19.915],
        [54.755, 19.930], [54.825, 19.940], [54.872, 19.933], [54.903, 19.936],
        [54.938, 19.956], [54.959, 19.984], [54.960, 20.025], [54.948, 20.068],
        [54.946, 20.115], [54.947, 20.155], [54.955, 20.225], [54.953, 20.270],
        [54.949, 20.345], [54.952, 20.415], [54.962, 20.476], [55.012, 20.614],
        [55.158, 20.840], [55.230, 20.916],
    ];

    /**
     * Расстояние от точки (lat, lng) до ближайшего отрезка береговой линии Балтийского моря (в км).
     */
    public static function distance_to_sea_km(float $lat, float $lng): float
    {
        $ky   = 111.32;
        $kx   = 111.32 * cos(deg2rad($lat));
        $best = 9999.0;
        $cnt  = count(self::BALTIC_COASTLINE);

        for ($i = 0; $i < $cnt - 1; $i++) {
            $ax   = self::BALTIC_COASTLINE[$i][1] * $kx;
            $ay   = self::BALTIC_COASTLINE[$i][0] * $ky;
            $bx   = self::BALTIC_COASTLINE[$i + 1][1] * $kx;
            $by   = self::BALTIC_COASTLINE[$i + 1][0] * $ky;
            $px   = $lng * $kx;
            $py   = $lat * $ky;
            $dx   = $bx - $ax;
            $dy   = $by - $ay;
            $len2 = $dx * $dx + $dy * $dy;
            $t    = $len2 > 0.0 ? max(0.0, min(1.0, (($px - $ax) * $dx + ($py - $ay) * $dy) / $len2)) : 0.0;
            $d    = hypot($px - ($ax + $t * $dx), $py - ($ay + $t * $dy));
            if ($d < $best) {
                $best = $d;
            }
        }

        return round($best, 2);
    }

    /**
     * Минимальное расстояние участков объявления до берега Балтийского моря (км), или null если нет координат.
     */
    public static function get_listing_distance_to_sea_km(int $listing_id): ?float
    {
        $plots = self::get_by_listing($listing_id, ['active', 'reserved'], false);
        if (empty($plots)) {
            $plots = self::get_by_listing($listing_id, null, false);
        }
        $min = null;
        foreach ($plots as $p) {
            if ($p['latitude'] !== null && $p['longitude'] !== null) {
                $d = self::distance_to_sea_km((float) $p['latitude'], (float) $p['longitude']);
                if ($min === null || $d < $min) {
                    $min = $d;
                }
            }
        }
        return $min;
    }

    /**
     * Получить участок по ID.
     */
    public static function find(int $id, bool $include_private = false): ?array
    {
        global $wpdb;
        $table = Database::plots_table();
        $row   = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d", $id), ARRAY_A);
        return $row ? self::hydrate($row, $include_private) : null;
    }

    /**
     * Найти участок по кадастровому номеру.
     */
    public static function find_by_cadastral(string $cadastral, ?int $exclude_id = null): ?array
    {
        global $wpdb;
        $table     = Database::plots_table();
        $cadastral = trim($cadastral);
        if ($cadastral === '') {
            return null;
        }

        if ($exclude_id !== null && $exclude_id > 0) {
            $row = $wpdb->get_row(
                $wpdb->prepare("SELECT * FROM {$table} WHERE cadastral_number = %s AND id != %d LIMIT 1", $cadastral, $exclude_id),
                ARRAY_A
            );
        } else {
            $row = $wpdb->get_row(
                $wpdb->prepare("SELECT * FROM {$table} WHERE cadastral_number = %s LIMIT 1", $cadastral),
                ARRAY_A
            );
        }

        return $row ? self::hydrate($row, true) : null;
    }

    /**
     * Получить участки объявления.
     */
    public static function get_by_listing(int $listing_id, ?array $statuses = null, bool $include_private = false): array
    {
        global $wpdb;
        $table = Database::plots_table();

        if ($statuses !== null && $statuses !== []) {
            $placeholders = implode(',', array_fill(0, count($statuses), '%s'));
            $params       = array_merge([$listing_id], $statuses);
            $rows         = $wpdb->get_results(
                $wpdb->prepare("SELECT * FROM {$table} WHERE listing_id = %d AND status IN ({$placeholders}) ORDER BY price_public ASC, id ASC", ...$params),
                ARRAY_A
            );
        } else {
            $rows = $wpdb->get_results(
                $wpdb->prepare("SELECT * FROM {$table} WHERE listing_id = %d ORDER BY price_public ASC, id ASC", $listing_id),
                ARRAY_A
            );
        }

        return array_map(static fn (array $r): array => self::hydrate($r, $include_private), $rows ?: []);
    }

    /**
     * Админский список участков с фильтрацией и пагинацией.
     */
    public static function paginate_admin(array $args = []): array
    {
        global $wpdb;
        $table = Database::plots_table();

        $page     = max(1, (int) ($args['page'] ?? 1));
        $per_page = min(100, max(1, (int) ($args['per_page'] ?? 20)));
        $offset   = ($page - 1) * $per_page;

        $where  = ['1=1'];
        $params = [];

        if (!empty($args['search'])) {
            $like     = '%' . $wpdb->esc_like(trim((string) $args['search'])) . '%';
            $where[]  = '(cadastral_number LIKE %s OR address LIKE %s OR comment LIKE %s)';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }

        if (!empty($args['status']) && in_array($args['status'], self::STATUSES, true)) {
            $where[]  = 'status = %s';
            $params[] = $args['status'];
        }

        if (isset($args['listing_id']) && $args['listing_id'] !== '') {
            if ($args['listing_id'] === 'none' || $args['listing_id'] === '0') {
                $where[] = 'listing_id IS NULL';
            } else {
                $where[]  = 'listing_id = %d';
                $params[] = (int) $args['listing_id'];
            }
        }

        if (!empty($args['land_use_id'])) {
            $where[]  = 'land_use_term_id = %d';
            $params[] = (int) $args['land_use_id'];
        }

        if (isset($args['has_geometry']) && $args['has_geometry'] !== '') {
            if ($args['has_geometry'] === '1' || $args['has_geometry'] === 'true') {
                $where[] = 'polygon_geojson IS NOT NULL AND polygon_geojson != ""';
            } elseif ($args['has_geometry'] === '0' || $args['has_geometry'] === 'false') {
                $where[] = '(polygon_geojson IS NULL OR polygon_geojson = "")';
            }
        }

        $where_sql = implode(' AND ', $where);

        $count_sql = "SELECT COUNT(*) FROM {$table} WHERE {$where_sql}";
        $total     = (int) ($params !== [] ? $wpdb->get_var($wpdb->prepare($count_sql, ...$params)) : $wpdb->get_var($count_sql));

        $list_sql = "SELECT * FROM {$table} WHERE {$where_sql} ORDER BY id DESC LIMIT %d OFFSET %d";
        $rows     = $wpdb->get_results(
            $wpdb->prepare($list_sql, ...array_merge($params, [$per_page, $offset])),
            ARRAY_A
        );

        $items = array_map(static fn (array $r): array => self::hydrate($r, true), $rows ?: []);

        return [
            'items'    => $items,
            'total'    => $total,
            'page'     => $page,
            'per_page' => $per_page,
            'pages'    => $total > 0 ? (int) ceil($total / $per_page) : 1,
        ];
    }

    /**
     * Создать участок.
     */
    public static function create(array $data): int
    {
        global $wpdb;
        $table  = Database::plots_table();
        $row    = self::prepare_db_row($data, true);

        $wpdb->insert($table, $row);
        $plot_id = (int) $wpdb->insert_id;

        if ($plot_id > 0 && !empty($row['listing_id'])) {
            self::sync_listing_aggregates((int) $row['listing_id']);
        }

        return $plot_id;
    }

    /**
     * Обновить участок.
     */
    public static function update(int $id, array $data): bool
    {
        global $wpdb;
        $table    = Database::plots_table();
        $existing = self::find($id, true);
        if (!$existing) {
            return false;
        }

        $old_listing_id = $existing['listing_id'];
        $row            = self::prepare_db_row($data, false, $existing);

        if ($row !== []) {
            $wpdb->update($table, $row, ['id' => $id]);
        }

        $new_listing_id = array_key_exists('listing_id', $row) ? $row['listing_id'] : $old_listing_id;

        if ($old_listing_id && $old_listing_id !== $new_listing_id) {
            self::sync_listing_aggregates((int) $old_listing_id);
        }
        if ($new_listing_id) {
            self::sync_listing_aggregates((int) $new_listing_id);
        }

        return true;
    }

    /**
     * Удалить участок.
     */
    public static function delete(int $id): bool
    {
        global $wpdb;
        $existing = self::find($id, true);
        if (!$existing) {
            return false;
        }

        $ok = $wpdb->delete(Database::plots_table(), ['id' => $id], ['%d']) !== false;
        if ($ok && $existing['listing_id']) {
            self::sync_listing_aggregates((int) $existing['listing_id']);
        }
        return $ok;
    }

    /**
     * Массовое удаление участков.
     */
    public static function bulk_delete(array $ids): int
    {
        global $wpdb;
        $ids = array_values(array_filter(array_map('intval', $ids)));
        if ($ids === []) {
            return 0;
        }

        $table        = Database::plots_table();
        $placeholders = implode(',', array_fill(0, count($ids), '%d'));
        $listing_ids  = $wpdb->get_col(
            $wpdb->prepare("SELECT DISTINCT listing_id FROM {$table} WHERE id IN ({$placeholders}) AND listing_id IS NOT NULL", ...$ids)
        );

        $deleted = (int) $wpdb->query($wpdb->prepare("DELETE FROM {$table} WHERE id IN ({$placeholders})", ...$ids));

        foreach ($listing_ids as $lid) {
            self::sync_listing_aggregates((int) $lid);
        }

        return $deleted;
    }

    /**
     * Массовая привязка участков к объявлению (или отвязка если listing_id === null).
     */
    public static function bulk_assign(array $ids, ?int $listing_id): int
    {
        global $wpdb;
        $ids = array_values(array_filter(array_map('intval', $ids)));
        if ($ids === []) {
            return 0;
        }

        $table        = Database::plots_table();
        $placeholders = implode(',', array_fill(0, count($ids), '%d'));
        $old_listings = $wpdb->get_col(
            $wpdb->prepare("SELECT DISTINCT listing_id FROM {$table} WHERE id IN ({$placeholders}) AND listing_id IS NOT NULL", ...$ids)
        );

        if ($listing_id === null || $listing_id <= 0) {
            $updated = (int) $wpdb->query($wpdb->prepare("UPDATE {$table} SET listing_id = NULL WHERE id IN ({$placeholders})", ...$ids));
        } else {
            $updated = (int) $wpdb->query($wpdb->prepare("UPDATE {$table} SET listing_id = %d WHERE id IN ({$placeholders})", $listing_id, ...$ids));
        }

        foreach ($old_listings as $lid) {
            self::sync_listing_aggregates((int) $lid);
        }
        if ($listing_id !== null && $listing_id > 0) {
            self::sync_listing_aggregates($listing_id);
        }

        return $updated;
    }

    /**
     * Массовое обновление статуса / цены / ВРИ / категории.
     */
    public static function bulk_update(array $ids, array $fields): int
    {
        $ids     = array_values(array_filter(array_map('intval', $ids)));
        $updated = 0;
        foreach ($ids as $id) {
            if (self::update($id, $fields)) {
                $updated++;
            }
        }
        return $updated;
    }

    /**
     * Публичные активные участки для карты /map и подсчёта количества.
     */
    public static function query_public_points(array $filters = []): array
    {
        global $wpdb;
        $plots_table = Database::plots_table();
        $posts_table = $wpdb->posts;

        $where  = [
            "p.status = 'active'",
            'p.centroid_lat IS NOT NULL',
            'p.centroid_lng IS NOT NULL',
            "l.post_type = %s",
            "l.post_status = 'publish'",
        ];
        $params = [Post_Types::CPT_LISTING];

        // Фильтр по локации и/или признаку «У моря»
        $scope_listing_ids = self::resolve_listing_ids_by_scope($filters);
        if ($scope_listing_ids !== null) {
            if ($scope_listing_ids === []) {
                return [];
            }
            $in_ph   = implode(',', array_fill(0, count($scope_listing_ids), '%d'));
            $where[] = "l.ID IN ({$in_ph})";
            $params  = array_merge($params, $scope_listing_ids);
        }

        if (!empty($filters['land_use_id'])) {
            $where[]  = 'p.land_use_term_id = %d';
            $params[] = (int) $filters['land_use_id'];
        }
        if (isset($filters['price_min']) && $filters['price_min'] !== '' && $filters['price_min'] !== null) {
            $where[]  = 'p.price_public >= %d';
            $params[] = (int) $filters['price_min'];
        }
        if (isset($filters['price_max']) && $filters['price_max'] !== '' && $filters['price_max'] !== null) {
            $where[]  = 'p.price_public <= %d';
            $params[] = (int) $filters['price_max'];
        }
        if (isset($filters['area_min']) && $filters['area_min'] !== '' && $filters['area_min'] !== null) {
            $where[]  = 'p.area >= %f';
            $params[] = (float) $filters['area_min'];
        }
        if (isset($filters['area_max']) && $filters['area_max'] !== '' && $filters['area_max'] !== null) {
            $where[]  = 'p.area <= %f';
            $params[] = (float) $filters['area_max'];
        }

        $where_sql = implode(' AND ', $where);
        $sql       = "SELECT p.id, p.listing_id, p.centroid_lat, p.centroid_lng, p.price_public, p.area, p.cadastral_number,
                             l.post_name AS listing_slug, l.post_title AS title
                      FROM {$plots_table} p
                      INNER JOIN {$posts_table} l ON l.ID = p.listing_id
                      WHERE {$where_sql}";

        $rows = $wpdb->get_results($wpdb->prepare($sql, ...$params), ARRAY_A) ?: [];

        $points        = [];
        $listing_cache = [];
        foreach ($rows as $r) {
            $listing_id = (int) $r['listing_id'];
            if (!isset($listing_cache[$listing_id])) {
                $loc                        = Listing_Service::get_primary_location($listing_id);
                $listing_cache[$listing_id] = [
                    'url'      => get_permalink($listing_id),
                    'title'    => Listing_Service::get_display_title($listing_id),
                    'location' => $loc ? $loc['display_name'] : '',
                    'image'    => Listing_Service::get_main_image_url($listing_id, 'medium'),
                ];
            }
            $lc       = $listing_cache[$listing_id];
            $points[] = [
                'id'           => (int) $r['id'],
                'listing_id'   => $listing_id,
                'lat'          => (float) $r['centroid_lat'],
                'lon'          => (float) $r['centroid_lng'],
                'price'        => $r['price_public'] !== null ? (int) $r['price_public'] : null,
                'area'         => $r['area'] !== null ? (float) $r['area'] : null,
                'cadastral'    => $r['cadastral_number'],
                'listing_slug' => (string) $r['listing_slug'],
                'listing_url'  => $lc['url'],
                'title'        => $lc['title'],
                'location'     => $lc['location'],
                'image'        => $lc['image'],
            ];
        }

        return $points;
    }

    /**
     * Получить полигоны участков в видимой области карты (для зума >= 14 на /map/).
     */
    public static function query_public_polygons(
        float $north,
        float $south,
        float $east,
        float $west,
        array $filters = []
    ): array {
        global $wpdb;
        $plots_table = Database::plots_table();
        $posts_table = $wpdb->posts;

        $where = [
            "p.status IN ('active', 'reserved')",
            'p.polygon_geojson IS NOT NULL',
            "p.polygon_geojson != ''",
            'p.bbox_max_lat >= %f',
            'p.bbox_min_lat <= %f',
            'p.bbox_max_lng >= %f',
            'p.bbox_min_lng <= %f',
            'l.post_type = %s',
            "l.post_status = 'publish'",
        ];
        $params = [$south, $north, $west, $east, Post_Types::CPT_LISTING];

        $scope_listing_ids = self::resolve_listing_ids_by_scope($filters);
        if ($scope_listing_ids !== null) {
            if ($scope_listing_ids === []) {
                return [];
            }
            $in_ph   = implode(',', array_fill(0, count($scope_listing_ids), '%d'));
            $where[] = "l.ID IN ({$in_ph})";
            $params  = array_merge($params, $scope_listing_ids);
        }

        if (!empty($filters['land_use_id'])) {
            $where[]  = 'p.land_use_term_id = %d';
            $params[] = (int) $filters['land_use_id'];
        }
        if (isset($filters['price_min']) && $filters['price_min'] !== '' && $filters['price_min'] !== null) {
            $where[]  = 'p.price_public >= %d';
            $params[] = (int) $filters['price_min'];
        }
        if (isset($filters['price_max']) && $filters['price_max'] !== '' && $filters['price_max'] !== null) {
            $where[]  = 'p.price_public <= %d';
            $params[] = (int) $filters['price_max'];
        }
        if (isset($filters['area_min']) && $filters['area_min'] !== '' && $filters['area_min'] !== null) {
            $where[]  = 'p.area >= %f';
            $params[] = (float) $filters['area_min'];
        }
        if (isset($filters['area_max']) && $filters['area_max'] !== '' && $filters['area_max'] !== null) {
            $where[]  = 'p.area <= %f';
            $params[] = (float) $filters['area_max'];
        }

        $where_sql = implode(' AND ', $where);
        $sql       = "SELECT p.id, p.listing_id, p.cadastral_number, p.area, p.price_public, p.status, p.polygon_geojson,
                             l.post_title AS title
                      FROM {$plots_table} p
                      INNER JOIN {$posts_table} l ON l.ID = p.listing_id
                      WHERE {$where_sql}
                      LIMIT 500";

        $rows   = $wpdb->get_results($wpdb->prepare($sql, ...$params), ARRAY_A) ?: [];
        $result = [];

        foreach ($rows as $r) {
            $coords = json_decode((string) $r['polygon_geojson'], true);
            if (!is_array($coords) || count($coords) < 3) {
                continue;
            }
            $listing_id = (int) $r['listing_id'];
            $loc        = Listing_Service::get_primary_location($listing_id);
            $result[]   = [
                'id'          => (int) $r['id'],
                'listing_id'  => $listing_id,
                'cadastral'   => $r['cadastral_number'],
                'area'        => $r['area'] !== null ? (float) $r['area'] : null,
                'price'       => $r['price_public'] !== null ? (int) $r['price_public'] : null,
                'status'      => (string) $r['status'],
                'polygon'     => $coords,
                'title'       => Listing_Service::get_display_title($listing_id),
                'listing_url' => get_permalink($listing_id),
                'location'    => $loc ? $loc['display_name'] : '',
                'image'       => Listing_Service::get_main_image_url($listing_id, 'medium'),
            ];
        }

        return $result;
    }

    /**
     * Получить ID опубликованных объявлений, соответствующих фильтрам по участкам.
     */
    public static function get_matching_listing_ids(array $filters = []): array
    {
        global $wpdb;
        $plots_table = Database::plots_table();
        $posts_table = $wpdb->posts;

        $where  = [
            "p.status = 'active'",
            "l.post_type = %s",
            "l.post_status = 'publish'",
        ];
        $params = [Post_Types::CPT_LISTING];

        if (!empty($filters['land_use_id'])) {
            $where[]  = 'p.land_use_term_id = %d';
            $params[] = (int) $filters['land_use_id'];
        }
        if (isset($filters['price_min']) && $filters['price_min'] !== '' && $filters['price_min'] !== null) {
            $where[]  = 'p.price_public >= %d';
            $params[] = (int) $filters['price_min'];
        }
        if (isset($filters['price_max']) && $filters['price_max'] !== '' && $filters['price_max'] !== null) {
            $where[]  = 'p.price_public <= %d';
            $params[] = (int) $filters['price_max'];
        }
        if (isset($filters['area_min']) && $filters['area_min'] !== '' && $filters['area_min'] !== null) {
            $where[]  = 'p.area >= %f';
            $params[] = (float) $filters['area_min'];
        }
        if (isset($filters['area_max']) && $filters['area_max'] !== '' && $filters['area_max'] !== null) {
            $where[]  = 'p.area <= %f';
            $params[] = (float) $filters['area_max'];
        }

        $where_sql = implode(' AND ', $where);
        $sql       = "SELECT DISTINCT p.listing_id
                      FROM {$plots_table} p
                      INNER JOIN {$posts_table} l ON l.ID = p.listing_id
                      WHERE {$where_sql}";

        $ids = $wpdb->get_col($wpdb->prepare($sql, ...$params));
        return array_map('intval', $ids ?: []);
    }

    /**
     * Подсчитать точное количество активных участков с учётом всех фильтров каталога (включая location_ids).
     */
    public static function count_matching_plots(array $filters = []): int
    {
        global $wpdb;
        $plots_table = Database::plots_table();
        $posts_table = $wpdb->posts;

        $where  = [
            "p.status = 'active'",
            "l.post_type = %s",
            "l.post_status = 'publish'",
        ];
        $params = [Post_Types::CPT_LISTING];

        // Поддержка location_id, location_ids (массив), locations и near_sea
        $scope_filters = $filters;
        if (empty($scope_filters['location_id']) && !empty($scope_filters['location_ids']) && is_array($scope_filters['location_ids'])) {
            $scope_filters['locations'] = $scope_filters['location_ids'];
        }
        $scope_listing_ids = self::resolve_listing_ids_by_scope($scope_filters);
        if ($scope_listing_ids !== null) {
            if ($scope_listing_ids === []) {
                return 0;
            }
            $in_ph   = implode(',', array_fill(0, count($scope_listing_ids), '%d'));
            $where[] = "l.ID IN ({$in_ph})";
            $params  = array_merge($params, $scope_listing_ids);
        }

        if (!empty($filters['land_use_id'])) {
            $where[]  = 'p.land_use_term_id = %d';
            $params[] = (int) $filters['land_use_id'];
        }
        if (isset($filters['price_min']) && $filters['price_min'] !== '' && $filters['price_min'] !== null) {
            $where[]  = 'p.price_public >= %d';
            $params[] = (int) $filters['price_min'];
        }
        if (isset($filters['price_max']) && $filters['price_max'] !== '' && $filters['price_max'] !== null) {
            $where[]  = 'p.price_public <= %d';
            $params[] = (int) $filters['price_max'];
        }
        if (isset($filters['area_min']) && $filters['area_min'] !== '' && $filters['area_min'] !== null) {
            $where[]  = 'p.area >= %f';
            $params[] = (float) $filters['area_min'];
        }
        if (isset($filters['area_max']) && $filters['area_max'] !== '' && $filters['area_max'] !== null) {
            $where[]  = 'p.area <= %f';
            $params[] = (float) $filters['area_max'];
        }

        $where_sql = implode(' AND ', $where);
        $sql       = "SELECT COUNT(p.id)
                      FROM {$plots_table} p
                      INNER JOIN {$posts_table} l ON l.ID = p.listing_id
                      WHERE {$where_sql}";

        return (int) $wpdb->get_var($wpdb->prepare($sql, ...$params));
    }

    /**
     * Получить участки с геометрией для админской карты (с viewport-фильтрацией и кластеризацией).
     */
    public static function get_admin_map_data(
        ?float $north = null,
        ?float $south = null,
        ?float $east = null,
        ?float $west = null,
        ?int $zoom = null
    ): array {
        global $wpdb;
        $table = Database::plots_table();

        $where  = ['polygon_geojson IS NOT NULL', "polygon_geojson != ''"];
        $params = [];

        $viewport_mode = ($north !== null && $south !== null && $east !== null && $west !== null && $zoom !== null);
        if ($viewport_mode) {
            $where[]  = 'bbox_max_lat >= %f AND bbox_min_lat <= %f AND bbox_max_lng >= %f AND bbox_min_lng <= %f';
            $params[] = $south;
            $params[] = $north;
            $params[] = $west;
            $params[] = $east;
        }

        $where_sql = implode(' AND ', $where);
        $sql       = "SELECT * FROM {$table} WHERE {$where_sql}";
        $rows      = $params !== []
            ? $wpdb->get_results($wpdb->prepare($sql, ...$params), ARRAY_A)
            : $wpdb->get_results($sql, ARRAY_A);

        $plots = array_map(static fn (array $r): array => self::hydrate($r, true), $rows ?: []);
        $total = count($plots);

        // На дальнем зуме (< 13) отдаём серверные кластеры, как в admin_plots.py
        if ($viewport_mode && $zoom < 13) {
            return [
                'mode'     => 'clusters',
                'items'    => [],
                'clusters' => self::build_admin_clusters($plots, $zoom),
                'total'    => $total,
            ];
        }

        return [
            'mode'     => 'polygons',
            'items'    => $plots,
            'clusters' => [],
            'total'    => $total,
        ];
    }

    /**
     * Пересчитать и сохранить денормализованные агрегаты объявления.
     */
    public static function sync_listing_aggregates(int $listing_id): void
    {
        if ($listing_id <= 0 || get_post_type($listing_id) !== Post_Types::CPT_LISTING) {
            return;
        }

        $active_plots = self::get_by_listing($listing_id, ['active'], false);

        $prices      = [];
        $areas       = [];
        $land_use_id = [];

        foreach ($active_plots as $p) {
            if ($p['price_public'] !== null && $p['price_public'] > 0) {
                $prices[] = (int) $p['price_public'];
            }
            if ($p['area'] !== null && $p['area'] > 0) {
                $areas[] = (float) $p['area'];
            }
            if (!empty($p['land_use_term_id'])) {
                $land_use_id[] = (int) $p['land_use_term_id'];
            }
        }

        update_post_meta($listing_id, '_rkk_plots_count', count($active_plots));

        if ($prices !== []) {
            update_post_meta($listing_id, '_rkk_price_min', min($prices));
            update_post_meta($listing_id, '_rkk_price_max', max($prices));
        } else {
            delete_post_meta($listing_id, '_rkk_price_min');
            delete_post_meta($listing_id, '_rkk_price_max');
        }

        if ($areas !== []) {
            update_post_meta($listing_id, '_rkk_area_min', min($areas));
            update_post_meta($listing_id, '_rkk_area_max', max($areas));
            update_post_meta($listing_id, '_rkk_total_area', array_sum($areas));
        } else {
            delete_post_meta($listing_id, '_rkk_area_min');
            delete_post_meta($listing_id, '_rkk_area_max');
            delete_post_meta($listing_id, '_rkk_total_area');
        }

        // Синхронизируем таксономию ВРИ на объявлении для SEO-посадочных страниц
        $unique_uses = array_values(array_unique($land_use_id));
        if ($unique_uses !== []) {
            wp_set_object_terms($listing_id, $unique_uses, Post_Types::TAX_LAND_USE, false);
        }

        // Автоопределение признака «У моря» (<= 6 км), если менеджер не зафиксировал его вручную
        if (get_post_meta($listing_id, '_rkk_near_sea_manual', true) !== '1') {
            $dist = self::get_listing_distance_to_sea_km($listing_id);
            if ($dist !== null) {
                update_post_meta($listing_id, '_rkk_near_sea', $dist <= self::NEAR_SEA_MAX_KM ? '1' : '0');
            }
        }

        // Хук для сервисов индексации (IndexNow) и кеширования фидов
        do_action('rkk_listing_synced', $listing_id);
    }

    /**
     * Подготовка массива колонок для записи в MySQL.
     */
    private static function prepare_db_row(array $data, bool $is_create, ?array $existing = null): array
    {
        $row = [];

        if (array_key_exists('listing_id', $data)) {
            $lid               = (int) $data['listing_id'];
            $row['listing_id'] = $lid > 0 ? $lid : null;
        }
        if (array_key_exists('cadastral_number', $data)) {
            $cad                     = trim(sanitize_text_field((string) $data['cadastral_number']));
            $row['cadastral_number'] = $cad !== '' ? mb_substr($cad, 0, 50) : null;
        }
        if (array_key_exists('land_use_term_id', $data) || array_key_exists('land_use_id', $data)) {
            $val                     = (int) ($data['land_use_term_id'] ?? $data['land_use_id'] ?? 0);
            $row['land_use_term_id'] = $val > 0 ? $val : null;
        }
        if (array_key_exists('land_category_term_id', $data) || array_key_exists('land_category_id', $data)) {
            $val                          = (int) ($data['land_category_term_id'] ?? $data['land_category_id'] ?? 0);
            $row['land_category_term_id'] = $val > 0 ? $val : null;
        }
        if (array_key_exists('area', $data)) {
            $row['area'] = ($data['area'] !== null && $data['area'] !== '') ? (float) $data['area'] : null;
        }
        if (array_key_exists('address', $data)) {
            $addr           = trim(sanitize_text_field((string) $data['address']));
            $row['address'] = $addr !== '' ? mb_substr($addr, 0, 500) : null;
        }
        if (array_key_exists('price_public', $data)) {
            $row['price_public'] = ($data['price_public'] !== null && $data['price_public'] !== '') ? (int) $data['price_public'] : null;
        }
        if (array_key_exists('price_per_sotka', $data)) {
            $row['price_per_sotka'] = ($data['price_per_sotka'] !== null && $data['price_per_sotka'] !== '') ? (int) $data['price_per_sotka'] : null;
        }
        if (array_key_exists('price_private', $data)) {
            $row['price_private'] = ($data['price_private'] !== null && $data['price_private'] !== '') ? (int) $data['price_private'] : null;
        }
        if (array_key_exists('price_per_sotka_private', $data)) {
            $row['price_per_sotka_private'] = ($data['price_per_sotka_private'] !== null && $data['price_per_sotka_private'] !== '') ? (int) $data['price_per_sotka_private'] : null;
        }
        if (array_key_exists('status', $data)) {
            $st            = (string) $data['status'];
            $row['status'] = in_array($st, self::STATUSES, true) ? $st : 'active';
        } elseif ($is_create) {
            $row['status'] = 'active';
        }
        if (array_key_exists('owner_id', $data)) {
            $oid             = (int) $data['owner_id'];
            $row['owner_id'] = $oid > 0 ? $oid : null;
        }
        if (array_key_exists('comment', $data)) {
            $comment        = trim(sanitize_textarea_field((string) $data['comment']));
            $row['comment'] = $comment !== '' ? $comment : null;
        }

        // Авторасчёт цены за сотку, если цена и площадь заданы, а цена за сотку не передана
        $effective_area  = array_key_exists('area', $row) ? $row['area'] : ($existing['area'] ?? null);
        $effective_price = array_key_exists('price_public', $row) ? $row['price_public'] : ($existing['price_public'] ?? null);
        if (!array_key_exists('price_per_sotka', $row) && $effective_area && $effective_area > 0 && $effective_price && $effective_price > 0) {
            $row['price_per_sotka'] = (int) round($effective_price / ($effective_area / 100.0));
        }

        // Геометрия (полигон в формате [[lat, lng], ...] и/или центроид)
        if (array_key_exists('polygon_coords', $data)) {
            $coords = $data['polygon_coords'];
            if (is_string($coords)) {
                $decoded = json_decode($coords, true);
                $coords  = is_array($decoded) ? $decoded : null;
            }
            if (is_array($coords) && count($coords) >= 3) {
                $geom                   = self::compute_geometry_meta($coords);
                $row['polygon_geojson'] = wp_json_encode($geom['coords']);
                $row['centroid_lat']    = $geom['centroid_lat'];
                $row['centroid_lng']    = $geom['centroid_lng'];
                $row['bbox_min_lat']    = $geom['bbox_min_lat'];
                $row['bbox_max_lat']    = $geom['bbox_max_lat'];
                $row['bbox_min_lng']    = $geom['bbox_min_lng'];
                $row['bbox_max_lng']    = $geom['bbox_max_lng'];
            } else {
                $row['polygon_geojson'] = null;
                $row['bbox_min_lat']    = null;
                $row['bbox_max_lat']    = null;
                $row['bbox_min_lng']    = null;
                $row['bbox_max_lng']    = null;
            }
        }

        if (array_key_exists('centroid_lat', $data) && array_key_exists('centroid_lng', $data)) {
            $lat = ($data['centroid_lat'] !== null && $data['centroid_lat'] !== '') ? (float) $data['centroid_lat'] : null;
            $lng = ($data['centroid_lng'] !== null && $data['centroid_lng'] !== '') ? (float) $data['centroid_lng'] : null;
            if ($lat !== null && $lng !== null) {
                $row['centroid_lat'] = $lat;
                $row['centroid_lng'] = $lng;
            }
        }

        $now               = current_time('mysql');
        $row['updated_at'] = $now;
        if ($is_create) {
            $row['created_at'] = $now;
        }

        return $row;
    }

    /**
     * Расчёт центроида и bbox по массиву точек [[lat, lng], ...].
     */
    private static function compute_geometry_meta(array $coords): array
    {
        $clean   = [];
        $min_lat = 90.0;
        $max_lat = -90.0;
        $min_lng = 180.0;
        $max_lng = -180.0;
        $sum_lat = 0.0;
        $sum_lng = 0.0;

        foreach ($coords as $pt) {
            if (!is_array($pt) || count($pt) < 2) {
                continue;
            }
            $lat     = round((float) $pt[0], 7);
            $lng     = round((float) $pt[1], 7);
            $clean[] = [$lat, $lng];
            $min_lat = min($min_lat, $lat);
            $max_lat = max($max_lat, $lat);
            $min_lng = min($min_lng, $lng);
            $max_lng = max($max_lng, $lng);
        }

        // Исключаем замыкающую точку при усреднении центроида
        $count = count($clean);
        $limit = ($count > 1 && $clean[0][0] === $clean[$count - 1][0] && $clean[0][1] === $clean[$count - 1][1])
            ? $count - 1
            : $count;

        for ($i = 0; $i < $limit; $i++) {
            $sum_lat += $clean[$i][0];
            $sum_lng += $clean[$i][1];
        }

        return [
            'coords'       => $clean,
            'centroid_lat' => $limit > 0 ? round($sum_lat / $limit, 7) : null,
            'centroid_lng' => $limit > 0 ? round($sum_lng / $limit, 7) : null,
            'bbox_min_lat' => $min_lat,
            'bbox_max_lat' => $max_lat,
            'bbox_min_lng' => $min_lng,
            'bbox_max_lng' => $max_lng,
        ];
    }

    /**
     * Серверная сетчатая кластеризация для админской карты.
     */
    private static function build_admin_clusters(array $plots, int $zoom): array
    {
        $grid_size = 360.0 / pow(2, $zoom + 2);
        $buckets   = [];

        foreach ($plots as $plot) {
            if ($plot['latitude'] === null || $plot['longitude'] === null) {
                continue;
            }
            $gx  = (int) floor($plot['longitude'] / $grid_size);
            $gy  = (int) floor($plot['latitude'] / $grid_size);
            $key = $gx . ':' . $gy;

            if (!isset($buckets[$key])) {
                $buckets[$key] = [
                    'sum_lat' => 0.0,
                    'sum_lng' => 0.0,
                    'count'   => 0,
                    'active'  => 0,
                    'reserved'=> 0,
                    'sold'    => 0,
                ];
            }
            $buckets[$key]['sum_lat'] += $plot['latitude'];
            $buckets[$key]['sum_lng'] += $plot['longitude'];
            $buckets[$key]['count']++;
            $st = $plot['status'];
            if (isset($buckets[$key][$st])) {
                $buckets[$key][$st]++;
            }
        }

        $clusters = [];
        foreach ($buckets as $b) {
            $clusters[] = [
                'lat'      => round($b['sum_lat'] / $b['count'], 6),
                'lon'      => round($b['sum_lng'] / $b['count'], 6),
                'count'    => $b['count'],
                'active'   => $b['active'],
                'reserved' => $b['reserved'],
                'sold'     => $b['sold'],
            ];
        }

        return $clusters;
    }

    /**
     * Найти ID объявлений с учётом фильтров локаций и признака «У моря» (_rkk_near_sea = '1').
     */
    private static function resolve_listing_ids_by_scope(array $filters): ?array
    {
        $loc_ids = self::resolve_listing_ids_by_location($filters);

        $want_near_sea = !empty($filters['near_sea'])
            && $filters['near_sea'] !== '0'
            && $filters['near_sea'] !== 'false';

        if (!$want_near_sea) {
            return $loc_ids;
        }

        global $wpdb;
        $sea_ids = $wpdb->get_col(
            $wpdb->prepare(
                "SELECT pm.post_id
                 FROM {$wpdb->postmeta} pm
                 INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
                 WHERE pm.meta_key = '_rkk_near_sea'
                   AND pm.meta_value = '1'
                   AND p.post_type = %s
                   AND p.post_status = 'publish'",
                Post_Types::CPT_LISTING
            )
        );
        $sea_ids = array_map('intval', $sea_ids ?: []);

        if ($loc_ids === null) {
            return $sea_ids;
        }

        return array_values(array_intersect($loc_ids, $sea_ids));
    }

    /**
     * Найти ID объявлений по фильтру локаций (включая дочерние термины таксономии).
     */
    private static function resolve_listing_ids_by_location(array $filters): ?array
    {
        $term_ids = [];
        if (!empty($filters['location_id'])) {
            $lid        = (int) $filters['location_id'];
            $term_ids[] = $lid;
            $children   = get_term_children($lid, Post_Types::TAX_LOCATION);
            if (!is_wp_error($children)) {
                $term_ids = array_merge($term_ids, array_map('intval', $children));
            }
        } elseif (!empty($filters['locations'])) {
            $raw = is_array($filters['locations'])
                ? $filters['locations']
                : explode(',', (string) $filters['locations']);
            foreach ($raw as $id_str) {
                $lid = (int) trim((string) $id_str);
                if ($lid > 0) {
                    $term_ids[] = $lid;
                    $children   = get_term_children($lid, Post_Types::TAX_LOCATION);
                    if (!is_wp_error($children)) {
                        $term_ids = array_merge($term_ids, array_map('intval', $children));
                    }
                }
            }
        }

        if ($term_ids === []) {
            return null;
        }

        $term_ids = array_values(array_unique($term_ids));
        $ids      = get_objects_in_term($term_ids, Post_Types::TAX_LOCATION);
        if (is_wp_error($ids)) {
            return [];
        }
        return array_map('intval', $ids);
    }

    /**
     * Преобразование строки БД в структурированный массив.
     */
    private static function hydrate(array $row, bool $include_private = false): array
    {
        $polygon = null;
        if (!empty($row['polygon_geojson'])) {
            $decoded = json_decode((string) $row['polygon_geojson'], true);
            if (is_array($decoded)) {
                $polygon = $decoded;
            }
        }

        $land_use_term = !empty($row['land_use_term_id'])
            ? get_term((int) $row['land_use_term_id'], Post_Types::TAX_LAND_USE)
            : null;
        $land_cat_term = !empty($row['land_category_term_id'])
            ? get_term((int) $row['land_category_term_id'], Post_Types::TAX_LAND_CATEGORY)
            : null;

        $listing_id    = !empty($row['listing_id']) ? (int) $row['listing_id'] : null;
        $listing_title = $listing_id ? Listing_Service::get_display_title($listing_id) : null;

        $item = [
            'id'                    => (int) $row['id'],
            'listing_id'            => $listing_id,
            'listing_title'         => $listing_title,
            'listing_url'           => $listing_id ? get_permalink($listing_id) : null,
            'cadastral_number'      => $row['cadastral_number'] !== null ? (string) $row['cadastral_number'] : null,
            'land_use_term_id'      => !empty($row['land_use_term_id']) ? (int) $row['land_use_term_id'] : null,
            'land_use_name'         => ($land_use_term instanceof \WP_Term) ? $land_use_term->name : null,
            'land_category_term_id' => !empty($row['land_category_term_id']) ? (int) $row['land_category_term_id'] : null,
            'land_category_name'    => ($land_cat_term instanceof \WP_Term) ? $land_cat_term->name : null,
            'area'                  => $row['area'] !== null ? (float) $row['area'] : null,
            'address'               => $row['address'] !== null ? (string) $row['address'] : null,
            'latitude'              => $row['centroid_lat'] !== null ? (float) $row['centroid_lat'] : null,
            'longitude'             => $row['centroid_lng'] !== null ? (float) $row['centroid_lng'] : null,
            'has_geometry'          => $polygon !== null && count($polygon) >= 3,
            'polygon_coords'        => $polygon,
            'price_public'          => $row['price_public'] !== null ? (int) $row['price_public'] : null,
            'price_per_sotka'       => $row['price_per_sotka'] !== null ? (int) $row['price_per_sotka'] : null,
            'status'                => (string) ($row['status'] ?: 'active'),
            'comment'               => $row['comment'] !== null ? (string) $row['comment'] : null,
            'created_at'            => (string) $row['created_at'],
            'updated_at'            => (string) $row['updated_at'],
        ];

        if ($include_private) {
            $owner_id                       = !empty($row['owner_id']) ? (int) $row['owner_id'] : null;
            $owner                          = $owner_id ? Owner_Repository::find($owner_id) : null;
            $item['price_private']          = $row['price_private'] !== null ? (int) $row['price_private'] : null;
            $item['price_per_sotka_private'] = $row['price_per_sotka_private'] !== null ? (int) $row['price_per_sotka_private'] : null;
            $item['owner_id']               = $owner_id;
            $item['owner_name']             = $owner ? $owner['name'] : null;
        }

        return $item;
    }
}
