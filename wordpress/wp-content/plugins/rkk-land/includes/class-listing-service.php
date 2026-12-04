<?php
/**
 * Сервис объявлений: умные SEO-заголовки, форматирование площадей/цен/цены за сотку,
 * SEO-хаб статистики, похожие участки и фильтрация каталога.
 */

declare(strict_types=1);

namespace RkkLand;

if (!defined('ABSPATH')) {
    exit;
}

class Listing_Service
{
    /** Порог отсечки аномальных цен (опечатки вроде 771 ₽ или 0 ₽) в SEO-витринах. */
    public const MIN_SANE_PRICE = 50000;

    /** Шаблонные заголовки из старой БД, требующие автогенерации уникального SEO-заголовка. */
    private const GENERIC_TITLES = [
        'участок',
        'продажа участка',
        'земельный участок',
        'участок земли',
        'продажа земельного участка',
    ];

    /**
     * Форматирование цены в рублях (например: "1 250 000 ₽").
     */
    public static function format_price(?int $price): string
    {
        if ($price === null || $price <= 0) {
            return 'Цена по запросу';
        }
        return number_format($price, 0, ',', ' ') . ' ₽';
    }

    /**
     * Диапазон цены объявления (для карточки в каталоге и админке).
     */
    public static function format_price_range(int $listing_id): string
    {
        $min = get_post_meta($listing_id, '_rkk_price_min', true);
        $max = get_post_meta($listing_id, '_rkk_price_max', true);

        $min_i = ($min !== '' && $min !== false) ? (int) $min : null;
        $max_i = ($max !== '' && $max !== false) ? (int) $max : null;

        if ($min_i === null || $min_i <= 0) {
            return 'Цена по запросу';
        }
        if ($max_i !== null && $max_i > $min_i) {
            return 'от ' . number_format($min_i, 0, ',', ' ') . ' ₽';
        }
        return number_format($min_i, 0, ',', ' ') . ' ₽';
    }

    /**
     * Форматирование цены за сотку (коммерческий фактор Яндекса).
     */
    public static function format_price_per_sotka(int $listing_id): string
    {
        $min_price = (int) get_post_meta($listing_id, '_rkk_price_min', true);
        $min_area  = (float) get_post_meta($listing_id, '_rkk_area_min', true);

        if ($min_price < self::MIN_SANE_PRICE || $min_area <= 0) {
            return '';
        }

        $per_sotka = (int) round($min_price / ($min_area / 100.0));
        if ($per_sotka < 1000) {
            return '';
        }

        $count  = (int) get_post_meta($listing_id, '_rkk_plots_count', true);
        $prefix = $count > 1 ? 'от ' : '';
        return $prefix . number_format($per_sotka, 0, ',', ' ') . ' ₽/сот.';
    }

    /**
     * Форматирование площади из м² в сотки (например: "8.5 сот.").
     */
    public static function format_sotki(?float $area_sqm): string
    {
        if ($area_sqm === null || $area_sqm <= 0) {
            return '—';
        }
        $sotki = $area_sqm / 100.0;
        $str   = rtrim(rtrim(number_format($sotki, 2, '.', ''), '0'), '.');
        return $str . ' сот.';
    }

    /**
     * Диапазон площадей объявления (например: "6–12 сот." или "10 сот.").
     */
    public static function format_area_range(int $listing_id, bool $verbose = false): string
    {
        $min = get_post_meta($listing_id, '_rkk_area_min', true);
        $max = get_post_meta($listing_id, '_rkk_area_max', true);

        $min_f = ($min !== '' && $min !== false) ? (float) $min : null;
        $max_f = ($max !== '' && $max !== false) ? (float) $max : null;

        if ($min_f === null || $min_f <= 0) {
            return '—';
        }

        $s1 = rtrim(rtrim(number_format($min_f / 100.0, 2, '.', ''), '0'), '.');
        if ($max_f !== null && $max_f > $min_f + 1.0) {
            $s2 = rtrim(rtrim(number_format($max_f / 100.0, 2, '.', ''), '0'), '.');
            return $verbose ? "от {$s1} до {$s2} сот." : "{$s1}–{$s2} сот.";
        }
        return "{$s1} сот.";
    }

    /**
     * Уникальный SEO-заголовок объявления (для H1, карточек каталога, alt и микроразметки).
     * Если в БД стоит шаблонное «Участок» / «Продажа участка», формирует продающий заголовок с ВРИ, площадью и локацией.
     */
    public static function get_display_title(int $listing_id): string
    {
        $raw   = trim((string) get_the_title($listing_id));
        $lower = mb_strtolower($raw);

        if ($raw !== '' && !in_array($lower, self::GENERIC_TITLES, true)) {
            return $raw;
        }

        $count = (int) get_post_meta($listing_id, '_rkk_plots_count', true);
        $area  = self::format_area_range($listing_id, false);
        $loc   = self::get_primary_location($listing_id);
        $uses  = wp_get_object_terms($listing_id, Post_Types::TAX_LAND_USE, ['fields' => 'names']);
        $use   = (!is_wp_error($uses) && !empty($uses)) ? (string) $uses[0] : '';

        $head = $count > 1 ? 'Участки' : 'Участок';
        if ($use !== '') {
            $head .= ' ' . $use;
        } else {
            $head = $count > 1 ? 'Земельные участки' : 'Земельный участок';
        }

        $parts = [$head];
        if ($area !== '—') {
            $parts[] = $area;
        }
        if ($count > 1) {
            $parts[] = "({$count} уч.)";
        }
        if ($loc) {
            $parts[] = $loc['name_locative'];
        } else {
            $parts[] = 'в Калининградской области';
        }

        return implode(' ', $parts);
    }

    /**
     * Аккуратная нормализация типа населённого пункта (например: "поселок" -> "п. Рассвет").
     */
    public static function format_location_name(string $name, string $settlement_type = ''): string
    {
        $st = rtrim(mb_strtolower(trim($settlement_type)), '.');
        if ($st === '') {
            return $name;
        }
        $map = [
            'поселок' => 'п.',
            'посёлок' => 'п.',
            'пос'     => 'п.',
            'п'       => 'п.',
            'город'   => 'г.',
            'г'       => 'г.',
            'пгт'     => 'пгт',
            'село'    => 'с.',
            'с'       => 'с.',
            'деревня' => 'д.',
            'д'       => 'д.',
            'снт'     => 'СНТ',
            'днт'     => 'ДНТ',
        ];
        $prefix = $map[$st] ?? ($st . '.');
        return $prefix . ' ' . $name;
    }

    /**
     * Получить основную локацию объявления (самый глубокий термин в дереве).
     */
    public static function get_primary_location(int $listing_id): ?array
    {
        $terms = wp_get_object_terms($listing_id, Post_Types::TAX_LOCATION);
        if (is_wp_error($terms) || empty($terms)) {
            return null;
        }

        $best       = $terms[0];
        $best_depth = count(get_ancestors($best->term_id, Post_Types::TAX_LOCATION, 'taxonomy'));
        foreach ($terms as $t) {
            $depth = count(get_ancestors($t->term_id, Post_Types::TAX_LOCATION, 'taxonomy'));
            if ($depth > $best_depth) {
                $best       = $t;
                $best_depth = $depth;
            }
        }

        $settlement_type = (string) get_term_meta($best->term_id, 'settlement_type', true);
        $name_locative   = (string) get_term_meta($best->term_id, 'name_locative', true);
        $display_name    = self::format_location_name($best->name, $settlement_type);

        $parent_name = '';
        $parent_id   = 0;
        $parent_url  = '';
        if ($best->parent > 0) {
            $parent = get_term($best->parent, Post_Types::TAX_LOCATION);
            if ($parent instanceof \WP_Term && get_term_meta($parent->term_id, 'location_type', true) !== 'region') {
                $parent_name = $parent->name;
                $parent_id   = (int) $parent->term_id;
                $link        = get_term_link($parent);
                $parent_url  = is_wp_error($link) ? '' : (string) $link;
            }
        }

        $full_label = $parent_name !== '' ? "{$parent_name}, {$display_name}" : $display_name;

        return [
            'term_id'       => (int) $best->term_id,
            'parent_id'     => $parent_id,
            'parent_name'   => $parent_name,
            'parent_url'    => $parent_url,
            'name'          => $best->name,
            'slug'          => $best->slug,
            'display_name'  => $display_name,
            'full_label'    => $full_label,
            'name_locative' => $name_locative !== '' ? $name_locative : "в {$display_name}",
            'url'           => get_term_link($best),
        ];
    }

    /**
     * Получить список изображений галереи объявления (ID вложений).
     */
    public static function get_gallery_ids(int $listing_id): array
    {
        $ids   = [];
        $thumb = (int) get_post_thumbnail_id($listing_id);
        if ($thumb > 0) {
            $ids[] = $thumb;
        }

        $raw = (string) get_post_meta($listing_id, '_rkk_gallery_ids', true);
        if ($raw !== '') {
            foreach (explode(',', $raw) as $part) {
                $id = (int) trim($part);
                if ($id > 0 && !in_array($id, $ids, true)) {
                    $ids[] = $id;
                }
            }
        }

        return $ids;
    }

    /**
     * Получить URL главного изображения объявления (или заглушки).
     */
    public static function get_main_image_url(int $listing_id, string $size = 'large'): string
    {
        $ids = self::get_gallery_ids($listing_id);
        if (!empty($ids)) {
            $url = wp_get_attachment_image_url($ids[0], $size);
            if ($url) {
                return $url;
            }
        }

        $placeholder = Settings::get('placeholder_image');
        if ($placeholder !== '') {
            return $placeholder;
        }

        return get_template_directory_uri() . '/assets/img/placeholder-land.svg';
    }

    /**
     * Получить данные риэлтора объявления.
     */
    public static function get_realtor(int $listing_id): ?array
    {
        $realtor_id = (int) get_post_meta($listing_id, '_rkk_realtor_id', true);
        if ($realtor_id <= 0) {
            return null;
        }
        $post = get_post($realtor_id);
        if (!$post || $post->post_type !== Post_Types::CPT_REALTOR) {
            return null;
        }
        return [
            'id'    => $realtor_id,
            'name'  => $post->post_title,
            'phone' => (string) get_post_meta($realtor_id, '_rkk_realtor_phone', true),
            'email' => (string) get_post_meta($realtor_id, '_rkk_realtor_email', true),
            'photo' => get_the_post_thumbnail_url($realtor_id, 'thumbnail') ?: '',
        ];
    }

    /**
     * Применить SEO-шаблон объявления (с уникальным display_title, ценой за сотку и кадастровым номером).
     */
    public static function render_seo_template(int $listing_id, string $template_key, string $fallback = ''): string
    {
        $custom_meta = $template_key === 'seo_listing_title_template'
            ? trim((string) get_post_meta($listing_id, '_rkk_meta_title', true))
            : trim((string) get_post_meta($listing_id, '_rkk_meta_description', true));
        if ($custom_meta !== '') {
            return $custom_meta;
        }

        $display_title = self::get_display_title($listing_id);
        $loc           = self::get_primary_location($listing_id);
        $plots         = Plot_Repository::get_by_listing($listing_id, ['active'], false);
        if (empty($plots)) {
            $plots = Plot_Repository::get_by_listing($listing_id, ['reserved'], false);
        }
        $plots_count = max(1, count($plots));
        $cadastrals  = array_values(array_filter(array_map(static fn (array $p) => $p['cadastral_number'], $plots)));
        $purpose     = !empty($plots[0]['land_use_name']) ? (string) $plots[0]['land_use_name'] : '';
        $price       = self::format_price_range($listing_id);
        $sotka_lbl   = self::format_price_per_sotka($listing_id);
        $area        = self::format_area_range($listing_id);
        $site_name   = Settings::get('site_name', 'РКК Земля');

        if ($template_key === 'seo_listing_title_template') {
            $title_lc  = mb_strtolower(mb_substr($display_title, 0, 1)) . mb_substr($display_title, 1);
            $cad_short = !empty($cadastrals) ? ' (к/н ' . $cadastrals[0] . ')' : '';
            $with_cad  = sprintf('Купить %s — %s%s | %s', $title_lc, $price, $cad_short, $site_name);
            if ($cad_short !== '' && mb_strlen($with_cad) > 95) {
                return sprintf('Купить %s — %s | %s', $title_lc, $price, $site_name);
            }
            return $with_cad;
        }

        $template = Settings::get($template_key, $fallback);
        if ($template === '') {
            $sotka_part = $sotka_lbl !== '' ? " ({$sotka_lbl})" : '';
            $cad_part   = !empty($cadastrals) ? ' Кадастровый номер: ' . $cadastrals[0] . '.' : '';
            return sprintf('%s. Цена: %s%s. Площадь: %s.%s Точные границы ЕГРН на карте.', $display_title, $price, $sotka_part, $area, $cad_part);
        }

        $replacements = [
            '{title}'           => $display_title,
            '{price}'           => $price,
            '{price_per_sotka}' => $sotka_lbl !== '' ? "({$sotka_lbl})" : '',
            '{area}'            => $area,
            '{location}'        => $loc ? $loc['full_label'] : 'Калининградская область',
            '{cadastral}'       => !empty($cadastrals) ? implode(', ', array_slice($cadastrals, 0, 2)) : 'уточняйте',
            '{purpose}'         => $purpose,
            '{Участок/Участки}' => $plots_count > 1 ? 'Участки' : 'Участок',
            '{участок/участки}' => $plots_count > 1 ? 'участки' : 'участок',
        ];

        $result = strtr($template, $replacements);
        $result = (string) preg_replace('/\s+([.,:;!?])/', '$1', $result);
        $result = (string) preg_replace('/,\s*,+/', ',', $result);
        return trim((string) preg_replace('/\s+/', ' ', $result));
    }

    /** @var array<string, array> */
    private static array $landing_stats_cache = [];

    /**
     * Живая SEO-статистика для посадочной страницы каталога (1 быстрый SQL-запрос + кэш в памяти запроса).
     * Возвращает: plots_count, min_price, min_per_sotka, area_min, area_max, area_range, land_uses.
     */
    public static function get_landing_stats(array $params = []): array
    {
        $cache_key = md5((string) wp_json_encode($params));
        if (isset(self::$landing_stats_cache[$cache_key])) {
            return self::$landing_stats_cache[$cache_key];
        }

        global $wpdb;
        $plots_table = Database::plots_table();
        $posts_table = $wpdb->posts;

        $where  = [
            "p.status = 'active'",
            'l.post_type = %s',
            "l.post_status = 'publish'",
        ];
        $sql_params = [Post_Types::CPT_LISTING];

        // Локация (с дочерними)
        $loc_ids = [];
        if (!empty($params['location_id'])) {
            $lid       = (int) $params['location_id'];
            $loc_ids[] = $lid;
            $kids      = get_term_children($lid, Post_Types::TAX_LOCATION);
            if (!is_wp_error($kids)) {
                $loc_ids = array_merge($loc_ids, array_map('intval', $kids));
            }
        } elseif (!empty($params['location_ids']) && is_array($params['location_ids'])) {
            foreach ($params['location_ids'] as $raw_id) {
                $lid = (int) $raw_id;
                if ($lid > 0) {
                    $loc_ids[] = $lid;
                    $kids      = get_term_children($lid, Post_Types::TAX_LOCATION);
                    if (!is_wp_error($kids)) {
                        $loc_ids = array_merge($loc_ids, array_map('intval', $kids));
                    }
                }
            }
        }
        $loc_ids = array_values(array_unique($loc_ids));

        $scoped_listing_ids = null;
        if (!empty($loc_ids)) {
            $obj_ids            = get_objects_in_term($loc_ids, Post_Types::TAX_LOCATION);
            $scoped_listing_ids = is_wp_error($obj_ids) ? [] : array_map('intval', $obj_ids);
        }

        if (!empty($params['near_sea'])) {
            $sea_ids = $wpdb->get_col(
                $wpdb->prepare(
                    "SELECT pm.post_id
                     FROM {$wpdb->postmeta} pm
                     INNER JOIN {$posts_table} lp ON lp.ID = pm.post_id
                     WHERE pm.meta_key = '_rkk_near_sea' AND pm.meta_value = '1'
                       AND lp.post_type = %s AND lp.post_status = 'publish'",
                    Post_Types::CPT_LISTING
                )
            );
            $sea_ids            = array_map('intval', $sea_ids ?: []);
            $scoped_listing_ids = $scoped_listing_ids === null
                ? $sea_ids
                : array_values(array_intersect($scoped_listing_ids, $sea_ids));
        }

        if ($scoped_listing_ids !== null) {
            if ($scoped_listing_ids === []) {
                $empty = [
                    'plots_count'   => 0,
                    'min_price'     => null,
                    'min_per_sotka' => null,
                    'area_min'      => null,
                    'area_max'      => null,
                    'area_range'    => '',
                    'land_uses'     => [],
                ];
                self::$landing_stats_cache[$cache_key] = $empty;
                return $empty;
            }
            $in_ph      = implode(',', array_fill(0, count($scoped_listing_ids), '%d'));
            $where[]    = "l.ID IN ({$in_ph})";
            $sql_params = array_merge($sql_params, $scoped_listing_ids);
        }

        if (!empty($params['land_use_id'])) {
            $where[]      = 'p.land_use_term_id = %d';
            $sql_params[] = (int) $params['land_use_id'];
        }
        if (isset($params['price_min']) && $params['price_min'] !== '' && $params['price_min'] !== null) {
            $where[]      = 'p.price_public >= %d';
            $sql_params[] = (int) $params['price_min'];
        }
        if (isset($params['price_max']) && $params['price_max'] !== '' && $params['price_max'] !== null) {
            $where[]      = 'p.price_public <= %d';
            $sql_params[] = (int) $params['price_max'];
        }
        if (isset($params['area_min']) && $params['area_min'] !== '' && $params['area_min'] !== null) {
            $where[]      = 'p.area >= %f';
            $sql_params[] = (float) $params['area_min'];
        }
        if (isset($params['area_max']) && $params['area_max'] !== '' && $params['area_max'] !== null) {
            $where[]      = 'p.area <= %f';
            $sql_params[] = (float) $params['area_max'];
        }

        $where_sql = implode(' AND ', $where);
        $row       = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT COUNT(p.id) AS plots_count,
                        MIN(CASE WHEN p.price_public >= %d THEN p.price_public ELSE NULL END) AS min_price,
                        MIN(CASE WHEN p.price_public >= %d AND p.area > 0 THEN ROUND(p.price_public / (p.area / 100.0)) ELSE NULL END) AS min_per_sotka,
                        MIN(CASE WHEN p.area > 0 THEN p.area ELSE NULL END) AS area_min,
                        MAX(CASE WHEN p.area > 0 THEN p.area ELSE NULL END) AS area_max,
                        GROUP_CONCAT(DISTINCT p.land_use_term_id) AS use_ids
                 FROM {$plots_table} p
                 INNER JOIN {$posts_table} l ON l.ID = p.listing_id
                 WHERE {$where_sql}",
                array_merge([self::MIN_SANE_PRICE, self::MIN_SANE_PRICE], $sql_params)
            ),
            ARRAY_A
        );

        $area_min   = !empty($row['area_min']) ? (float) $row['area_min'] : null;
        $area_max   = !empty($row['area_max']) ? (float) $row['area_max'] : null;
        $area_range = '';
        if ($area_min !== null) {
            $s1 = rtrim(rtrim(number_format($area_min / 100.0, 1, ',', ' '), '0'), ',');
            if ($area_max !== null && $area_max > $area_min + 10.0) {
                $s2         = rtrim(rtrim(number_format($area_max / 100.0, 1, ',', ' '), '0'), ',');
                $area_range = "от {$s1} до {$s2} сот.";
            } else {
                $area_range = "{$s1} сот.";
            }
        }

        $use_names = [];
        if (!empty($row['use_ids'])) {
            foreach (explode(',', (string) $row['use_ids']) as $uid) {
                $t = get_term((int) $uid, Post_Types::TAX_LAND_USE);
                if ($t instanceof \WP_Term) {
                    $use_names[] = $t->name;
                }
            }
        }

        $res = [
            'plots_count'   => (int) ($row['plots_count'] ?? 0),
            'min_price'     => !empty($row['min_price']) ? (int) $row['min_price'] : null,
            'min_per_sotka' => (!empty($row['min_per_sotka']) && (int) $row['min_per_sotka'] >= 1000) ? (int) $row['min_per_sotka'] : null,
            'area_min'      => $area_min,
            'area_max'      => $area_max,
            'area_range'    => $area_range,
            'land_uses'     => $use_names,
        ];

        self::$landing_stats_cache[$cache_key] = $res;
        return $res;
    }

    /**
     * Похожие участки рядом (сначала из того же посёлка, затем из того же района).
     */
    public static function get_similar_listings(int $listing_id, int $limit = 4): array
    {
        $loc = self::get_primary_location($listing_id);
        $ids = [];

        if ($loc) {
            $same_loc = get_posts([
                'post_type'      => Post_Types::CPT_LISTING,
                'post_status'    => 'publish',
                'posts_per_page' => $limit,
                'post__not_in'   => [$listing_id],
                'fields'         => 'ids',
                'tax_query'      => [[
                    'taxonomy' => Post_Types::TAX_LOCATION,
                    'field'    => 'term_id',
                    'terms'    => [$loc['term_id']],
                ]],
            ]);
            $ids = array_map('intval', $same_loc);

            if (count($ids) < $limit && !empty($loc['parent_id'])) {
                $more = get_posts([
                    'post_type'      => Post_Types::CPT_LISTING,
                    'post_status'    => 'publish',
                    'posts_per_page' => $limit - count($ids),
                    'post__not_in'   => array_merge([$listing_id], $ids),
                    'fields'         => 'ids',
                    'tax_query'      => [[
                        'taxonomy'         => Post_Types::TAX_LOCATION,
                        'field'            => 'term_id',
                        'terms'            => [$loc['parent_id']],
                        'include_children' => true,
                    ]],
                ]);
                $ids = array_merge($ids, array_map('intval', $more));
            }
        }

        if (count($ids) < $limit) {
            $fallback = get_posts([
                'post_type'      => Post_Types::CPT_LISTING,
                'post_status'    => 'publish',
                'posts_per_page' => $limit - count($ids),
                'post__not_in'   => array_merge([$listing_id], $ids),
                'fields'         => 'ids',
            ]);
            $ids = array_merge($ids, array_map('intval', $fallback));
        }

        return array_map([self::class, 'serialize_card'], array_slice($ids, 0, $limit));
    }

    /**
     * Сводная статистика для SEO-хаба главной страницы (кэшируется на 10 минут).
     */
    public static function get_seo_hub_stats(bool $force_refresh = false): array
    {
        $cache_key = 'rkk_seo_hub_stats_v2';
        if (!$force_refresh) {
            $cached = get_transient($cache_key);
            if (is_array($cached)) {
                return $cached;
            }
        }

        global $wpdb;
        $plots_table = Database::plots_table();
        $posts_table = $wpdb->posts;

        $total_listings = (int) wp_count_posts(Post_Types::CPT_LISTING)->publish;
        $plot_totals    = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT MIN(CASE WHEN p.price_public >= %d THEN p.price_public ELSE NULL END) AS min_price
                 FROM {$plots_table} p
                 INNER JOIN {$posts_table} l ON l.ID = p.listing_id
                 WHERE p.status = 'active' AND l.post_type = %s AND l.post_status = 'publish'",
                self::MIN_SANE_PRICE,
                Post_Types::CPT_LISTING
            ),
            ARRAY_A
        );

        // Быстрый подсчёт активных участков и минимальной цены для каждого термина rkk_location
        $direct_plot_counts = self::get_active_plot_counts_by_location();
        $direct_min_prices  = self::get_active_plot_min_prices_by_location();

        // Все локации с подсчётом именно активных участков
        $all_locs = get_terms([
            'taxonomy'   => Post_Types::TAX_LOCATION,
            'hide_empty' => false,
        ]);
        $districts       = [];
        $top_settlements = [];

        if (!is_wp_error($all_locs) && is_array($all_locs)) {
            foreach ($all_locs as $term) {
                $type = (string) get_term_meta($term->term_id, 'location_type', true);
                if ($type === 'region') {
                    continue;
                }

                if ($type === 'district' || $type === 'city') {
                    // Суммируем участки самого термина + всех его дочерних посёлков и находим минимальную цену
                    $cnt      = $direct_plot_counts[(int) $term->term_id] ?? 0;
                    $min_p    = $direct_min_prices[(int) $term->term_id] ?? null;
                    $children = get_term_children((int) $term->term_id, Post_Types::TAX_LOCATION);
                    if (!is_wp_error($children)) {
                        foreach ($children as $child_id) {
                            $cid  = (int) $child_id;
                            $cnt += $direct_plot_counts[$cid] ?? 0;
                            $cp   = $direct_min_prices[$cid] ?? null;
                            if ($cp !== null && ($min_p === null || $cp < $min_p)) {
                                $min_p = $cp;
                            }
                        }
                    }
                    if ($cnt > 0) {
                        $districts[] = [
                            'id'            => (int) $term->term_id,
                            'name'          => $term->name,
                            'slug'          => $term->slug,
                            'count'         => $cnt,
                            'min_price'     => $min_p,
                            'url'           => Seo_Router::location_url($term),
                            'name_locative' => (string) get_term_meta($term->term_id, 'name_locative', true) ?: ('в ' . $term->name),
                        ];
                    }
                } elseif ($type === 'settlement') {
                    $cnt = $direct_plot_counts[(int) $term->term_id] ?? 0;
                    if ($cnt > 0) {
                        $st                = (string) get_term_meta($term->term_id, 'settlement_type', true);
                        $top_settlements[] = [
                            'id'    => (int) $term->term_id,
                            'name'  => self::format_location_name($term->name, $st),
                            'slug'  => $term->slug,
                            'count' => $cnt,
                            'url'   => Seo_Router::location_url($term),
                        ];
                    }
                }
            }
        }

        usort($districts, static fn ($a, $b) => $b['count'] <=> $a['count']);
        usort($top_settlements, static fn ($a, $b) => $b['count'] <=> $a['count']);

        // ВРИ с количеством активных участков
        $use_plot_rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT p.land_use_term_id AS term_id, COUNT(p.id) AS cnt
                 FROM {$plots_table} p
                 INNER JOIN {$posts_table} l ON l.ID = p.listing_id
                 WHERE p.status = 'active' AND p.land_use_term_id IS NOT NULL
                   AND l.post_type = %s AND l.post_status = 'publish'
                 GROUP BY p.land_use_term_id",
                Post_Types::CPT_LISTING
            ),
            ARRAY_A
        ) ?: [];
        $use_counts = [];
        foreach ($use_plot_rows as $ur) {
            $use_counts[(int) $ur['term_id']] = (int) $ur['cnt'];
        }

        $land_uses = [];
        $use_terms = get_terms(['taxonomy' => Post_Types::TAX_LAND_USE, 'hide_empty' => false]);
        if (!is_wp_error($use_terms) && is_array($use_terms)) {
            foreach ($use_terms as $u) {
                $cnt = $use_counts[(int) $u->term_id] ?? 0;
                if ($cnt > 0) {
                    $land_uses[] = [
                        'id'    => (int) $u->term_id,
                        'name'  => $u->name,
                        'slug'  => $u->slug,
                        'count' => $cnt,
                        'url'   => Seo_Router::land_use_url($u),
                    ];
                }
            }
        }
        usort($land_uses, static fn ($a, $b) => $b['count'] <=> $a['count']);

        $stats = [
            'total_listings'  => $total_listings,
            'active_plots'    => Plot_Repository::count_matching_plots([]),
            'near_sea_plots'  => Plot_Repository::count_matching_plots(['near_sea' => true]),
            'min_price'       => !empty($plot_totals['min_price']) ? (int) $plot_totals['min_price'] : null,
            'total_locations' => is_array($all_locs) ? count($all_locs) : 0,
            'districts'       => $districts,
            'top_settlements' => array_slice($top_settlements, 0, 16),
            'land_uses'       => $land_uses,
        ];

        set_transient($cache_key, $stats, 600);
        return $stats;
    }

    /**
     * Количество активных участков по каждому term_id таксономии rkk_location (за 1 SQL-запрос).
     *
     * @return array<int, int>
     */
    public static function get_active_plot_counts_by_location(): array
    {
        global $wpdb;
        $plots_table = Database::plots_table();

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT tt.term_id, COUNT(p.id) AS cnt
                 FROM {$plots_table} p
                 INNER JOIN {$wpdb->posts} l ON l.ID = p.listing_id
                 INNER JOIN {$wpdb->term_relationships} tr ON tr.object_id = l.ID
                 INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
                 WHERE p.status = 'active'
                   AND l.post_type = %s
                   AND l.post_status = 'publish'
                   AND tt.taxonomy = %s
                 GROUP BY tt.term_id",
                Post_Types::CPT_LISTING,
                Post_Types::TAX_LOCATION
            ),
            ARRAY_A
        ) ?: [];

        $map = [];
        foreach ($rows as $row) {
            $map[(int) $row['term_id']] = (int) $row['cnt'];
        }
        return $map;
    }

    /**
     * Минимальная адекватная цена активного участка по каждому term_id таксономии rkk_location.
     *
     * @return array<int, int>
     */
    public static function get_active_plot_min_prices_by_location(): array
    {
        global $wpdb;
        $plots_table = Database::plots_table();

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT tt.term_id, MIN(p.price_public) AS min_price
                 FROM {$plots_table} p
                 INNER JOIN {$wpdb->posts} l ON l.ID = p.listing_id
                 INNER JOIN {$wpdb->term_relationships} tr ON tr.object_id = l.ID
                 INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
                 WHERE p.status = 'active'
                   AND p.price_public >= %d
                   AND l.post_type = %s
                   AND l.post_status = 'publish'
                   AND tt.taxonomy = %s
                 GROUP BY tt.term_id",
                self::MIN_SANE_PRICE,
                Post_Types::CPT_LISTING,
                Post_Types::TAX_LOCATION
            ),
            ARRAY_A
        ) ?: [];

        $map = [];
        foreach ($rows as $row) {
            if (!empty($row['min_price'])) {
                $map[(int) $row['term_id']] = (int) $row['min_price'];
            }
        }
        return $map;
    }

    /**
     * Запрос каталога объявлений с фильтрами, поддержкой массива location_ids и сортировкой.
     */
    public static function query_catalog(array $params = []): array
    {
        $page = max(1, (int) ($params['page'] ?? 1));
        $size = min(100, max(1, (int) ($params['size'] ?? 12)));
        $sort = (string) ($params['sort'] ?? 'newest');

        $has_plot_filters = !empty($params['land_use_id'])
            || (isset($params['price_min']) && $params['price_min'] !== '')
            || (isset($params['price_max']) && $params['price_max'] !== '')
            || (isset($params['area_min']) && $params['area_min'] !== '')
            || (isset($params['area_max']) && $params['area_max'] !== '');

        $query_args = [
            'post_type'      => Post_Types::CPT_LISTING,
            'post_status'    => 'publish',
            'posts_per_page' => $size,
            'paged'          => $page,
        ];

        if ($has_plot_filters) {
            $matching_ids = Plot_Repository::get_matching_listing_ids($params);
            if ($matching_ids === []) {
                return [
                    'items' => [],
                    'total' => 0,
                    'page'  => $page,
                    'size'  => $size,
                    'pages' => 1,
                ];
            }
            $query_args['post__in'] = $matching_ids;
        }

        $tax_query = [];
        if (!empty($params['location_id'])) {
            $tax_query[] = [
                'taxonomy'         => Post_Types::TAX_LOCATION,
                'field'            => 'term_id',
                'terms'            => [(int) $params['location_id']],
                'include_children' => true,
            ];
        } elseif (!empty($params['location_ids']) && is_array($params['location_ids'])) {
            $loc_ids = array_values(array_filter(array_map('intval', $params['location_ids'])));
            if ($loc_ids !== []) {
                $tax_query[] = [
                    'taxonomy'         => Post_Types::TAX_LOCATION,
                    'field'            => 'term_id',
                    'terms'            => $loc_ids,
                    'include_children' => true,
                ];
            }
        } elseif (!empty($params['locations'])) {
            $loc_ids = is_array($params['locations'])
                ? array_map('intval', $params['locations'])
                : array_values(array_filter(array_map('intval', explode(',', (string) $params['locations']))));
            if ($loc_ids !== []) {
                $tax_query[] = [
                    'taxonomy'         => Post_Types::TAX_LOCATION,
                    'field'            => 'term_id',
                    'terms'            => $loc_ids,
                    'include_children' => true,
                ];
            }
        }

        if ($tax_query !== []) {
            $query_args['tax_query'] = $tax_query;
        }

        $meta_query = [];
        if (!empty($params['featured'])) {
            $meta_query[] = [
                'key'   => '_rkk_is_featured',
                'value' => '1',
            ];
        }
        if (!empty($params['near_sea']) && $params['near_sea'] !== '0' && $params['near_sea'] !== 'false') {
            $meta_query[] = [
                'key'   => '_rkk_near_sea',
                'value' => '1',
            ];
        }
        if ($meta_query !== []) {
            $query_args['meta_query'] = $meta_query;
        }

        if ($sort === 'price_asc') {
            $query_args['meta_key'] = '_rkk_price_min';
            $query_args['orderby']  = 'meta_value_num';
            $query_args['order']    = 'ASC';
        } elseif ($sort === 'price_desc') {
            $query_args['meta_key'] = '_rkk_price_min';
            $query_args['orderby']  = 'meta_value_num';
            $query_args['order']    = 'DESC';
        } else {
            $query_args['orderby'] = 'date';
            $query_args['order']   = 'DESC';
        }

        $wp_query = new \WP_Query($query_args);
        $items    = [];
        foreach ($wp_query->posts as $post) {
            $items[] = self::serialize_card((int) $post->ID);
        }

        return [
            'items' => $items,
            'total' => (int) $wp_query->found_posts,
            'page'  => $page,
            'size'  => $size,
            'pages' => max(1, (int) $wp_query->max_num_pages),
        ];
    }

    /**
     * Сериализация карточки объявления для шаблонов и REST API.
     */
    public static function serialize_card(int $listing_id): array
    {
        $loc  = self::get_primary_location($listing_id);
        $uses = wp_get_object_terms($listing_id, Post_Types::TAX_LAND_USE, ['fields' => 'names']);
        $use  = (!is_wp_error($uses) && !empty($uses)) ? (string) $uses[0] : '';

        return [
            'id'                    => $listing_id,
            'slug'                  => (string) get_post_field('post_name', $listing_id),
            'url'                   => (string) get_permalink($listing_id),
            'title'                 => self::get_display_title($listing_id),
            'image'                 => self::get_main_image_url($listing_id, 'medium_large'),
            'price_min'             => get_post_meta($listing_id, '_rkk_price_min', true) !== '' ? (int) get_post_meta($listing_id, '_rkk_price_min', true) : null,
            'price_max'             => get_post_meta($listing_id, '_rkk_price_max', true) !== '' ? (int) get_post_meta($listing_id, '_rkk_price_max', true) : null,
            'price_label'           => self::format_price_range($listing_id),
            'price_per_sotka_label' => self::format_price_per_sotka($listing_id),
            'area_label'            => self::format_area_range($listing_id),
            'plots_count'           => (int) get_post_meta($listing_id, '_rkk_plots_count', true),
            'is_featured'           => get_post_meta($listing_id, '_rkk_is_featured', true) === '1',
            'near_sea'              => get_post_meta($listing_id, '_rkk_near_sea', true) === '1',
            'land_use'              => $use,
            'location'              => $loc,
        ];
    }
}
