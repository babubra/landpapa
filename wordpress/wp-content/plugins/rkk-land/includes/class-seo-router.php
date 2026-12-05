<?php
/**
 * SEO-роутер:
 * - Короткие ЧПУ под /catalog/{location}/, /catalog/{parent}/{settlement}/, /catalog/{land_use}/, /catalog/{location}/{land_use}/
 * - Коммерческие SEO-подборки (/catalog/u-morya/, /catalog/do-1-mln/, /catalog/do-2-mln/, /catalog/6-10-sotok/, /catalog/ot-10-sotok/)
 * - Автоматические 301-редиректы со старых гео-URL (/{district}, /{district}/{settlement}, /{district}/{settlement}/{listing})
 * - Умные canonical, noindex, robots.txt с Clean-param для Яндекса и расширенный XML Sitemap.
 */

declare(strict_types=1);

namespace RkkLand;

if (!defined('ABSPATH')) {
    exit;
}

class Seo_Router
{
    private static ?\WP_Term $current_location  = null;
    private static ?\WP_Term $current_land_use  = null;
    private static ?array $current_collection   = null;
    private static ?bool $is_empty_landing_cache = null;

    /**
     * Коммерческие SEO-подборки (чистые индексируемые страницы под кластеры Wordstat).
     */
    public static function collections(): array
    {
        return [
            'u-morya' => [
                'slug'        => 'u-morya',
                'short_label' => 'У моря',
                'h1'          => 'Купить земельный участок у моря в Калининградской области',
                'title'       => 'Купить участок у моря в Калининградской области (до 6 км) | РКК Земля',
                'description' => 'Продажа земельных участков до 6 км от Балтийского моря: Янтарный, Пионерский, Куликово, Малиновка, Филино, Рыбачий, Рощино и Поваровка. Проверенные границы ЕГРН.',
                'intro'       => 'Отобранные земельные участки в реальной прибрежной зоне (в пределах 6 км от пляжей Балтийского моря) — Янтарный, Пионерский, Куликово, Малиновка, Филино, Рыбачий, Рощино, Горбатовка, Богатое и Поваровка.',
                'near_sea'    => true,
            ],
            'do-1-mln' => [
                'slug'        => 'do-1-mln',
                'short_label' => 'До 1 млн ₽',
                'h1'          => 'Недорогие земельные участки до 1 млн рублей в Калининградской области',
                'title'       => 'Купить участок недорого до 1 млн ₽ в Калининградской области | РКК Земля',
                'description' => 'Недорогие земельные участки стоимостью до 1 000 000 ₽ в Калининграде и области. ИЖС и сельхоз, точные границы ЕГРН на карте, ипотека и маткапитал.',
                'intro'       => 'Доступные земельные участки в Калининградской области с бюджетом до 1 млн рублей — оптимальный вариант для строительства дома или инвестиций.',
                'price_min'   => Listing_Service::MIN_SANE_PRICE,
                'price_max'   => 1000000,
            ],
            'do-2-mln' => [
                'slug'        => 'do-2-mln',
                'short_label' => 'До 2 млн ₽',
                'h1'          => 'Земельные участки до 2 млн рублей в Калининградской области',
                'title'       => 'Купить участок до 2 млн рублей в Калининградской области | РКК Земля',
                'description' => 'Большой выбор земельных участков до 2 000 000 ₽ в Калининграде, Гурьевском и Зеленоградском районах. Границы на карте, полное сопровождение сделки.',
                'intro'       => 'Проверенные земельные участки стоимостью до 2 млн рублей — популярные посёлки в пригороде Калининграда и на побережье.',
                'price_min'   => Listing_Service::MIN_SANE_PRICE,
                'price_max'   => 2000000,
            ],
            '6-10-sotok' => [
                'slug'        => '6-10-sotok',
                'short_label' => '6–10 соток',
                'h1'          => 'Земельные участки от 6 до 10 соток в Калининградской области',
                'title'       => 'Купить участок 6–10 соток в Калининградской области под ИЖС | РКК Земля',
                'description' => 'Участки оптимального размера от 6 до 10 соток для строительства жилого дома в Калининградской области. Точные кадастровые границы и актуальные цены.',
                'intro'       => 'Самый востребованный формат для строительства частного дома — участки площадью от 6 до 10 соток с удобным подъездом.',
                'area_min'    => 600.0,
                'area_max'    => 1000.0,
            ],
            'ot-10-sotok' => [
                'slug'        => 'ot-10-sotok',
                'short_label' => 'От 10 соток',
                'h1'          => 'Большие земельные участки от 10 соток в Калининградской области',
                'title'       => 'Купить большой земельный участок от 10 соток в Калининградской области | РКК Земля',
                'description' => 'Просторные участки площадью от 10 соток в Калининградской области — под усадьбу, ИЖС, коммерцию или фермерское хозяйство.',
                'intro'       => 'Просторные земельные участки площадью 10 соток и более в Калининградской области для загородного дома, бизнеса или инвестиций.',
                'area_min'    => 1000.0,
            ],
        ];
    }

    public static function register(): void
    {
        add_action('init', [self::class, 'add_rewrite_rules'], 20);
        add_action('init', [self::class, 'register_sitemap_provider'], 25);
        add_filter('query_vars', [self::class, 'register_query_vars']);
        add_action('parse_query', [self::class, 'resolve_catalog_query'], 10);
        add_action('template_redirect', [self::class, 'handle_legacy_redirects'], 1);
        add_filter('term_link', [self::class, 'filter_term_link'], 10, 3);
        add_filter('robots_txt', [self::class, 'filter_robots_txt'], 20, 2);

        // Очистка и тонкая настройка нативных XML-карт сайта WordPress
        add_filter('wp_sitemaps_add_provider', [self::class, 'filter_sitemap_providers'], 10, 2);
        add_filter('wp_sitemaps_post_types', [self::class, 'filter_sitemap_post_types'], 10, 1);
        add_filter('wp_sitemaps_taxonomies', [self::class, 'filter_sitemap_taxonomies'], 10, 1);
        add_filter('wp_sitemaps_posts_query_args', [self::class, 'filter_sitemap_posts_query_args'], 10, 2);
        add_filter('wp_sitemaps_taxonomies_query_args', [self::class, 'filter_sitemap_taxonomies_query_args'], 10, 2);
    }

    public static function register_query_vars(array $vars): array
    {
        $vars[] = 'rkk_seg1';
        $vars[] = 'rkk_seg2';
        $vars[] = 'rkk_seg3';
        return $vars;
    }

    public static function add_rewrite_rules(): void
    {
        // ЧПУ-пагинация (обязательно выше общих правил сегментов, чтобы /page/N/ не трактовалось как сегмент)
        add_rewrite_rule(
            '^catalog/page/([0-9]+)/?$',
            'index.php?post_type=' . Post_Types::CPT_LISTING . '&paged=$matches[1]',
            'top'
        );
        add_rewrite_rule(
            '^catalog/([^/]+)/([^/]+)/([^/]+)/page/([0-9]+)/?$',
            'index.php?post_type=' . Post_Types::CPT_LISTING . '&rkk_seg1=$matches[1]&rkk_seg2=$matches[2]&rkk_seg3=$matches[3]&paged=$matches[4]',
            'top'
        );
        add_rewrite_rule(
            '^catalog/([^/]+)/([^/]+)/page/([0-9]+)/?$',
            'index.php?post_type=' . Post_Types::CPT_LISTING . '&rkk_seg1=$matches[1]&rkk_seg2=$matches[2]&paged=$matches[3]',
            'top'
        );
        add_rewrite_rule(
            '^catalog/([^/]+)/page/([0-9]+)/?$',
            'index.php?post_type=' . Post_Types::CPT_LISTING . '&rkk_seg1=$matches[1]&paged=$matches[2]',
            'top'
        );

        // Чистые посадочные страницы каталога (локации, посёлки, ВРИ, пересечения, подборки)
        add_rewrite_rule(
            '^catalog/([^/]+)/([^/]+)/([^/]+)/?$',
            'index.php?post_type=' . Post_Types::CPT_LISTING . '&rkk_seg1=$matches[1]&rkk_seg2=$matches[2]&rkk_seg3=$matches[3]',
            'top'
        );

        add_rewrite_rule(
            '^catalog/([^/]+)/([^/]+)/?$',
            'index.php?post_type=' . Post_Types::CPT_LISTING . '&rkk_seg1=$matches[1]&rkk_seg2=$matches[2]',
            'top'
        );

        add_rewrite_rule(
            '^catalog/([^/]+)/?$',
            'index.php?post_type=' . Post_Types::CPT_LISTING . '&rkk_seg1=$matches[1]',
            'top'
        );
    }

    /**
     * Разбор коротких сегментов /catalog/{seg1}/{seg2}/{seg3}/.
     */
    public static function resolve_catalog_query(\WP_Query $query): void
    {
        if (is_admin() || !$query->is_main_query()) {
            return;
        }

        self::$current_location       = null;
        self::$current_land_use       = null;
        self::$current_collection     = null;
        self::$is_empty_landing_cache = null;

        $seg1 = sanitize_title((string) $query->get('rkk_seg1'));
        $seg2 = sanitize_title((string) $query->get('rkk_seg2'));
        $seg3 = sanitize_title((string) $query->get('rkk_seg3'));

        if ($seg1 === '') {
            if ($query->is_tax(Post_Types::TAX_LOCATION)) {
                $t = $query->get_queried_object();
                if ($t instanceof \WP_Term) {
                    self::$current_location = $t;
                }
            } elseif ($query->is_tax(Post_Types::TAX_LAND_USE)) {
                $t = $query->get_queried_object();
                if ($t instanceof \WP_Term) {
                    self::$current_land_use = $t;
                }
            }
            return;
        }

        // 1. Коммерческие SEO-подборки (/catalog/u-morya/, /catalog/do-1-mln/ и т.д.)
        $collections = self::collections();
        if ($seg2 === '' && $seg3 === '' && isset($collections[$seg1])) {
            $col = $collections[$seg1];
            if (!empty($col['location_slugs'])) {
                $ids = [];
                foreach ($col['location_slugs'] as $lslug) {
                    $t = get_term_by('slug', $lslug, Post_Types::TAX_LOCATION);
                    if ($t instanceof \WP_Term) {
                        $ids[] = (int) $t->term_id;
                    }
                }
                $col['location_ids'] = $ids;
            }
            self::$current_collection = $col;
            return;
        }

        // 2. Старые префиксы /catalog/location/... и /catalog/use/... -> перенаправим в template_redirect
        if ($seg1 === 'location' || $seg1 === 'use') {
            $target_slug = $seg3 !== '' ? $seg3 : $seg2;
            $tax         = $seg1 === 'location' ? Post_Types::TAX_LOCATION : Post_Types::TAX_LAND_USE;
            $term        = $target_slug !== '' ? get_term_by('slug', $target_slug, $tax) : false;
            if ($term instanceof \WP_Term) {
                if ($tax === Post_Types::TAX_LOCATION) {
                    self::$current_location = $term;
                } else {
                    self::$current_land_use = $term;
                }
                return;
            }
        }

        $segments = array_values(array_filter([$seg1, $seg2, $seg3], static fn ($s) => $s !== ''));
        $last     = end($segments);

        // Проверяем, является ли последний сегмент видом разрешённого использования (ВРИ)
        $use_term = get_term_by('slug', (string) $last, Post_Types::TAX_LAND_USE);
        if ($use_term instanceof \WP_Term) {
            self::$current_land_use = $use_term;
            array_pop($segments);
        }

        // Оставшиеся сегменты должны соответствовать локации
        if (!empty($segments)) {
            $loc_slug = end($segments);
            $loc_term = get_term_by('slug', (string) $loc_slug, Post_Types::TAX_LOCATION);

            if (!($loc_term instanceof \WP_Term)) {
                $query->set_404();
                status_header(404);
                return;
            }

            if (count($segments) === 2) {
                $parent_term = $loc_term->parent > 0 ? get_term($loc_term->parent, Post_Types::TAX_LOCATION) : null;
                if (!($parent_term instanceof \WP_Term) || $parent_term->slug !== $segments[0]) {
                    $query->set_404();
                    status_header(404);
                    return;
                }
            }

            self::$current_location = $loc_term;
        }

        if (self::$current_location === null && self::$current_land_use === null) {
            $query->set_404();
            status_header(404);
        }
    }

    /**
     * Автоматические 301-редиректы со старых URL.
     */
    public static function handle_legacy_redirects(): void
    {
        if (is_admin()) {
            return;
        }

        $req_path = trim((string) wp_parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH), '/');

        // 301 со старого /sitemap.xml (добавленного в Яндекс.Вебмастере) на нативную карту WP
        if ($req_path === 'sitemap.xml') {
            wp_safe_redirect(home_url('/wp-sitemap.xml'), 301);
            exit;
        }

        if (preg_match('#^catalog/(location|use)/(.+)$#', $req_path)) {
            if (self::$current_location instanceof \WP_Term) {
                wp_safe_redirect(self::location_url(self::$current_location), 301);
                exit;
            }
            if (self::$current_land_use instanceof \WP_Term) {
                wp_safe_redirect(self::land_use_url(self::$current_land_use), 301);
                exit;
            }
        }

        if (!is_404() || $req_path === '') {
            return;
        }

        $segments = explode('/', $req_path);
        $count    = count($segments);
        if ($count < 1 || $count > 3) {
            return;
        }

        $first = sanitize_title($segments[0]);
        if (in_array($first, ['wp-admin', 'wp-content', 'wp-includes', 'wp-json', 'catalog', 'listing', 'news', 'uploads'], true)) {
            return;
        }

        if ($count === 1) {
            $loc = get_term_by('slug', $first, Post_Types::TAX_LOCATION);
            if ($loc instanceof \WP_Term) {
                self::redirect_with_query(self::location_url($loc));
            }
            return;
        }

        $second = sanitize_title($segments[1]);

        if ($count === 2) {
            $listing = get_page_by_path($second, OBJECT, Post_Types::CPT_LISTING);
            if ($listing instanceof \WP_Post && $listing->post_status === 'publish') {
                self::redirect_with_query((string) get_permalink($listing));
            }
            $loc = get_term_by('slug', $second, Post_Types::TAX_LOCATION);
            if ($loc instanceof \WP_Term) {
                self::redirect_with_query(self::location_url($loc));
            }
            return;
        }

        if ($count === 3) {
            $third   = sanitize_title($segments[2]);
            $listing = get_page_by_path($third, OBJECT, Post_Types::CPT_LISTING);
            if ($listing instanceof \WP_Post && $listing->post_status === 'publish') {
                self::redirect_with_query((string) get_permalink($listing));
            }
        }
    }

    private static function redirect_with_query(string $target_url): void
    {
        $qs = (string) ($_SERVER['QUERY_STRING'] ?? '');
        if ($qs !== '') {
            $target_url .= (str_contains($target_url, '?') ? '&' : '?') . $qs;
        }
        wp_safe_redirect($target_url, 301);
        exit;
    }

    public static function filter_term_link(string $url, \WP_Term $term, string $taxonomy): string
    {
        if ($taxonomy === Post_Types::TAX_LOCATION) {
            return self::location_url($term);
        }
        if ($taxonomy === Post_Types::TAX_LAND_USE) {
            return self::land_use_url($term);
        }
        return $url;
    }

    public static function location_url(\WP_Term $term, ?\WP_Term $land_use = null): string
    {
        $type = (string) get_term_meta($term->term_id, 'location_type', true);
        if ($type === 'region') {
            $base = home_url('/catalog/');
        } elseif ($type === 'settlement' && $term->parent > 0) {
            $parent = get_term($term->parent, Post_Types::TAX_LOCATION);
            if ($parent instanceof \WP_Term && get_term_meta($parent->term_id, 'location_type', true) !== 'region') {
                $base = home_url('/catalog/' . $parent->slug . '/' . $term->slug . '/');
            } else {
                $base = home_url('/catalog/' . $term->slug . '/');
            }
        } else {
            $base = home_url('/catalog/' . $term->slug . '/');
        }

        if ($land_use instanceof \WP_Term) {
            return trailingslashit($base) . $land_use->slug . '/';
        }
        return $base;
    }

    public static function land_use_url(\WP_Term $term): string
    {
        return home_url('/catalog/' . $term->slug . '/');
    }

    public static function collection_url(string $slug): string
    {
        return home_url('/catalog/' . $slug . '/');
    }

    public static function current_location(): ?\WP_Term
    {
        return self::$current_location;
    }

    public static function current_land_use(): ?\WP_Term
    {
        return self::$current_land_use;
    }

    public static function current_collection(): ?array
    {
        return self::$current_collection;
    }

    public static function current_canonical_url(): string
    {
        // На 404, поиске и архивах авторов canonical не выводим
        if (is_404() || is_search() || is_author()) {
            return '';
        }
        if (self::$current_collection !== null) {
            return self::collection_url((string) self::$current_collection['slug']);
        }
        if (self::$current_location instanceof \WP_Term) {
            return self::location_url(self::$current_location, self::$current_land_use);
        }
        if (self::$current_land_use instanceof \WP_Term) {
            return self::land_use_url(self::$current_land_use);
        }
        if (is_post_type_archive(Post_Types::CPT_LISTING)) {
            return home_url('/catalog/');
        }
        if (is_front_page()) {
            return home_url('/');
        }
        if (is_home()) {
            $posts_page = (int) get_option('page_for_posts');
            return $posts_page > 0 ? (string) get_permalink($posts_page) : home_url('/');
        }
        if (is_singular()) {
            return (string) get_permalink();
        }
        $path = trim((string) wp_parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH), '/');
        return $path !== '' ? home_url('/' . $path . '/') : home_url('/');
    }

    /**
     * Есть ли активные GET-параметры фильтрации или сортировки (для каталога и карты).
     */
    public static function is_filtered_request(): bool
    {
        $filter_keys = ['location_id', 'locations', 'land_use_id', 'near_sea', 'price_min', 'price_max', 'sotki_min', 'sotki_max', 'area_min', 'area_max', 'sort'];
        foreach ($filter_keys as $k) {
            if (isset($_GET[$k]) && $_GET[$k] !== '') {
                return true;
            }
        }
        return false;
    }

    /**
     * Является ли текущий запрос страницей пагинации 2+.
     */
    public static function is_paginated_request(): bool
    {
        if (isset($_GET['pg']) && (int) $_GET['pg'] > 1) {
            return true;
        }
        if ((int) get_query_var('paged') > 1) {
            return true;
        }
        return false;
    }

    public static function is_filtered_catalog_request(): bool
    {
        return self::is_filtered_request() || self::is_paginated_request();
    }

    /**
     * Проверка, пуста ли текущая посадочная страница каталога (0 активных участков → noindex, follow).
     */
    public static function is_empty_catalog_landing(): bool
    {
        if (self::$is_empty_landing_cache !== null) {
            return self::$is_empty_landing_cache;
        }

        if (self::$current_collection !== null) {
            $params = [
                'location_ids' => self::$current_collection['location_ids'] ?? null,
                'near_sea'     => !empty(self::$current_collection['near_sea']),
                'price_min'    => self::$current_collection['price_min'] ?? '',
                'price_max'    => self::$current_collection['price_max'] ?? '',
                'area_min'     => self::$current_collection['area_min'] ?? '',
                'area_max'     => self::$current_collection['area_max'] ?? '',
            ];
            self::$is_empty_landing_cache = Plot_Repository::count_matching_plots($params) === 0;
            return self::$is_empty_landing_cache;
        }

        if (self::$current_location instanceof \WP_Term || self::$current_land_use instanceof \WP_Term) {
            $params = [
                'location_id' => self::$current_location instanceof \WP_Term ? (int) self::$current_location->term_id : null,
                'land_use_id' => self::$current_land_use instanceof \WP_Term ? (int) self::$current_land_use->term_id : null,
            ];
            self::$is_empty_landing_cache = Plot_Repository::count_matching_plots($params) === 0;
            return self::$is_empty_landing_cache;
        }

        self::$is_empty_landing_cache = false;
        return false;
    }

    /**
     * SEO-оптимизированный robots.txt с директивами Clean-param для Яндекса и Sitemap.
     */
    public static function filter_robots_txt(string $output, bool $public): string
    {
        if (!$public) {
            return $output;
        }

        $sitemap = home_url('/wp-sitemap.xml');
        $lines   = [
            'User-agent: *',
            'Disallow: /wp-admin/',
            'Allow: /wp-admin/admin-ajax.php',
            'Disallow: /wp-json/',
            'Disallow: /?s=',
            'Disallow: /search/',
            'Disallow: /author/',
            'Disallow: /news/',
            'Disallow: /feed/',
            'Disallow: /*/feed/',
            '',
            'User-agent: Yandex',
            'Disallow: /wp-admin/',
            'Allow: /wp-admin/admin-ajax.php',
            'Disallow: /wp-json/',
            'Disallow: /?s=',
            'Disallow: /search/',
            'Disallow: /author/',
            'Disallow: /news/',
            'Disallow: /feed/',
            'Disallow: /*/feed/',
            'Clean-param: utm_source&utm_medium&utm_campaign&utm_content&utm_term&yclid&gclid&fbclid&_openstat&etext',
            'Clean-param: locations&location_id&land_use_id&near_sea&price_min&price_max&sotki_min&sotki_max&area_min&area_max&sort&pg /catalog/',
            'Clean-param: locations&location_id&land_use_id&near_sea&price_min&price_max&sotki_min&sotki_max&area_min&area_max /map/',
            '',
            'Sitemap: ' . $sitemap,
        ];

        return implode("\n", $lines) . "\n";
    }

    /**
     * Отключаем небезопасную и мусорную карту авторов (users -> /author/...).
     */
    public static function filter_sitemap_providers($provider, string $name)
    {
        if ($name === 'users') {
            return false;
        }
        return $provider;
    }

    /**
     * Исключаем стандартные записи блога (post) из XML Sitemap, т.к. раздел «Новости» не используется.
     */
    public static function filter_sitemap_post_types(array $post_types): array
    {
        unset($post_types['post']);
        return $post_types;
    }

    /**
     * Исключаем стандартные таксономии блога (category, post_tag) из XML Sitemap.
     */
    public static function filter_sitemap_taxonomies(array $taxonomies): array
    {
        unset($taxonomies['category'], $taxonomies['post_tag']);
        return $taxonomies;
    }

    /**
     * Фильтрация постов в XML Sitemap:
     * - для page: исключаем неиспользуемую страницу /news/
     * - для rkk_listing: оставляем объявления с активными ИЛИ забронированными участками (исключаем полностью проданные/пустые).
     */
    public static function filter_sitemap_posts_query_args(array $args, string $post_type): array
    {
        if ($post_type === 'page') {
            $news_page = get_page_by_path('news');
            if ($news_page instanceof \WP_Post) {
                $existing             = isset($args['post__not_in']) ? (array) $args['post__not_in'] : [];
                $existing[]           = (int) $news_page->ID;
                $args['post__not_in'] = array_values(array_unique(array_map('intval', $existing)));
            }
            return $args;
        }

        if ($post_type === Post_Types::CPT_LISTING) {
            global $wpdb;
            $plots_table = Database::plots_table();
            // Исключаем только объявления, у которых нет ни одного active или reserved участка
            $excluded_ids = $wpdb->get_col(
                $wpdb->prepare(
                    "SELECT l.ID
                     FROM {$wpdb->posts} l
                     WHERE l.post_type = %s
                       AND l.post_status = 'publish'
                       AND NOT EXISTS (
                           SELECT 1 FROM {$plots_table} p
                           WHERE p.listing_id = l.ID AND p.status IN ('active', 'reserved')
                       )",
                    Post_Types::CPT_LISTING
                )
            );
            if (!empty($excluded_ids)) {
                $existing             = isset($args['post__not_in']) ? (array) $args['post__not_in'] : [];
                $args['post__not_in'] = array_values(array_unique(array_merge(
                    array_map('intval', $existing),
                    array_map('intval', $excluded_ids)
                )));
            }
        }

        return $args;
    }

    /**
     * Фильтрация таксономий в нативном XML Sitemap:
     * исключаем корень region (дублирует /catalog/) и термины без активных участков.
     */
    public static function filter_sitemap_taxonomies_query_args(array $args, string $taxonomy): array
    {
        if ($taxonomy === Post_Types::TAX_LOCATION) {
            $direct_counts = Listing_Service::get_active_plot_counts_by_location();
            $all_terms     = get_terms([
                'taxonomy'   => Post_Types::TAX_LOCATION,
                'hide_empty' => true,
            ]);
            $exclude = isset($args['exclude']) ? (array) $args['exclude'] : [];
            if (!is_wp_error($all_terms) && is_array($all_terms)) {
                foreach ($all_terms as $t) {
                    $type = (string) get_term_meta($t->term_id, 'location_type', true);
                    if ($type === 'region') {
                        $exclude[] = (int) $t->term_id;
                        continue;
                    }
                    $cnt  = $direct_counts[(int) $t->term_id] ?? 0;
                    $kids = get_term_children((int) $t->term_id, Post_Types::TAX_LOCATION);
                    if (!is_wp_error($kids)) {
                        foreach ($kids as $kid) {
                            $cnt += $direct_counts[(int) $kid] ?? 0;
                        }
                    }
                    if ($cnt <= 0) {
                        $exclude[] = (int) $t->term_id;
                    }
                }
            }
            if (!empty($exclude)) {
                $args['exclude'] = array_values(array_unique(array_map('intval', $exclude)));
            }
        } elseif ($taxonomy === Post_Types::TAX_LAND_USE) {
            $uses    = get_terms(['taxonomy' => Post_Types::TAX_LAND_USE, 'hide_empty' => true]);
            $exclude = isset($args['exclude']) ? (array) $args['exclude'] : [];
            if (!is_wp_error($uses) && is_array($uses)) {
                foreach ($uses as $u) {
                    if (Plot_Repository::count_matching_plots(['land_use_id' => (int) $u->term_id]) <= 0) {
                        $exclude[] = (int) $u->term_id;
                    }
                }
            }
            if (!empty($exclude)) {
                $args['exclude'] = array_values(array_unique(array_map('intval', $exclude)));
            }
        }

        return $args;
    }

    /**
     * Добавляет кастомный провайдер SEO-страниц в нативный /wp-sitemap.xml:
     * - /catalog/
     * - все непустые коммерческие подборки (/catalog/u-morya/, /catalog/do-1-mln/ и т.д.)
     * - активные районы/ГО, у которых wp_cnt = 0 (выпавшие из wp-sitemap-taxonomies-rkk_location)
     * - все непустые пересечения {активный район/ГО} × {активный ВРИ}.
     */
    public static function register_sitemap_provider(): void
    {
        if (!function_exists('wp_register_sitemap_provider') || !class_exists('\WP_Sitemaps_Provider')) {
            return;
        }

        wp_register_sitemap_provider('rkkseo', new class extends \WP_Sitemaps_Provider {
            public function __construct()
            {
                $this->name        = 'rkkseo';
                $this->object_type = 'rkkseo';
            }

            public function get_url_list($page_num, $object_subtype = ''): array
            {
                global $wpdb;

                $urls = [
                    ['loc' => home_url('/catalog/')],
                ];

                // 1. Коммерческие подборки (только если есть активные участки)
                foreach (Seo_Router::collections() as $col) {
                    $params = [
                        'near_sea'  => !empty($col['near_sea']),
                        'price_min' => $col['price_min'] ?? '',
                        'price_max' => $col['price_max'] ?? '',
                        'area_min'  => $col['area_min'] ?? '',
                        'area_max'  => $col['area_max'] ?? '',
                    ];
                    if (!empty($col['location_slugs'])) {
                        $ids = [];
                        foreach ($col['location_slugs'] as $lslug) {
                            $t = get_term_by('slug', $lslug, Post_Types::TAX_LOCATION);
                            if ($t instanceof \WP_Term) {
                                $ids[] = (int) $t->term_id;
                            }
                        }
                        $params['location_ids'] = $ids;
                    }
                    if (Plot_Repository::count_matching_plots($params) > 0) {
                        $urls[] = ['loc' => Seo_Router::collection_url($col['slug'])];
                    }
                }

                // 2. Все активные районы и ГО:
                //    - те, у кого count == 0, отсутствуют в нативном taxonomy sitemap -> добавляем их сами
                //    - для ВСЕХ активных районов/ГО строим непустые пересечения с активными ВРИ за 1 SQL-запрос
                $direct_counts = Listing_Service::get_active_plot_counts_by_location();
                $all_locs      = get_terms(['taxonomy' => Post_Types::TAX_LOCATION, 'hide_empty' => false]);
                $all_uses      = get_terms(['taxonomy' => Post_Types::TAX_LAND_USE, 'hide_empty' => false]);

                $uses_by_id = [];
                if (!is_wp_error($all_uses) && is_array($all_uses)) {
                    foreach ($all_uses as $u) {
                        $uses_by_id[(int) $u->term_id] = $u;
                    }
                }

                // Получаем все пары (term_id локации объявления, land_use_term_id активного участка) за 1 SQL-запрос
                $plots_table = Database::plots_table();
                $pair_rows   = $wpdb->get_results(
                    $wpdb->prepare(
                        "SELECT DISTINCT tt.term_id AS loc_id, p.land_use_term_id AS use_id
                         FROM {$plots_table} p
                         INNER JOIN {$wpdb->posts} l ON l.ID = p.listing_id
                         INNER JOIN {$wpdb->term_relationships} tr ON tr.object_id = l.ID
                         INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
                         WHERE p.status = 'active'
                           AND p.land_use_term_id IS NOT NULL
                           AND l.post_type = %s
                           AND l.post_status = 'publish'
                           AND tt.taxonomy = %s",
                        Post_Types::CPT_LISTING,
                        Post_Types::TAX_LOCATION
                    ),
                    ARRAY_A
                ) ?: [];

                $uses_by_loc = [];
                foreach ($pair_rows as $pr) {
                    $uses_by_loc[(int) $pr['loc_id']][(int) $pr['use_id']] = true;
                }

                $district_urls     = [];
                $intersection_urls = [];

                if (!is_wp_error($all_locs) && is_array($all_locs)) {
                    foreach ($all_locs as $term) {
                        $type = (string) get_term_meta($term->term_id, 'location_type', true);
                        if ($type !== 'district' && $type !== 'city') {
                            continue;
                        }

                        $tid         = (int) $term->term_id;
                        $subtree_ids = [$tid];
                        $children    = get_term_children($tid, Post_Types::TAX_LOCATION);
                        if (!is_wp_error($children)) {
                            $subtree_ids = array_merge($subtree_ids, array_map('intval', $children));
                        }

                        $plots_cnt = 0;
                        $found_uses = [];
                        foreach ($subtree_ids as $sid) {
                            $plots_cnt += $direct_counts[$sid] ?? 0;
                            if (!empty($uses_by_loc[$sid])) {
                                foreach ($uses_by_loc[$sid] as $uid => $_) {
                                    $found_uses[$uid] = true;
                                }
                            }
                        }

                        if ($plots_cnt <= 0) {
                            continue;
                        }

                        // Районы с wp count = 0 выпадают из wp-sitemap-taxonomies-rkk_location, добавляем их сюда без дублей
                        if ((int) $term->count === 0) {
                            $district_urls[] = ['loc' => Seo_Router::location_url($term)];
                        }

                        foreach (array_keys($found_uses) as $uid) {
                            if (isset($uses_by_id[$uid])) {
                                $intersection_urls[] = ['loc' => Seo_Router::location_url($term, $uses_by_id[$uid])];
                            }
                        }
                    }
                }

                return array_merge($urls, $district_urls, $intersection_urls);
            }

            public function get_max_num_pages($object_subtype = ''): int
            {
                return 1;
            }
        });
    }
}
