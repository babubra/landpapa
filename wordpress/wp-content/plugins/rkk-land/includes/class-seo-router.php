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
    private static ?\WP_Term $current_location = null;
    private static ?\WP_Term $current_land_use = null;
    private static ?array $current_collection  = null;

    /**
     * Коммерческие SEO-подборки (чистые индексируемые страницы под кластеры Wordstat).
     */
    public static function collections(): array
    {
        return [
            'u-morya' => [
                'slug'           => 'u-morya',
                'short_label'    => 'У моря',
                'h1'             => 'Купить земельный участок у моря в Калининградской области',
                'title'          => 'Купить участок у моря в Калининградской области — цены, каталог | РКК Земля',
                'description'    => 'Продажа земельных участков у Балтийского моря: Зеленоградский район, Светлогорск, Пионерский, Янтарный и Балтийский район. Проверенные границы ЕГРН.',
                'intro'          => 'Подборка участков в прибрежных муниципалитетах Калининградской области — Зеленоградском и Балтийском районах, Светлогорске, Пионерском и Янтарном.',
                'location_slugs' => ['zelenogradskij-r-n', 'svetlogorsk', 'pionerskij', 'yantarnyj', 'baltijskij-r-n'],
            ],
            'do-1-mln' => [
                'slug'        => 'do-1-mln',
                'short_label' => 'До 1 млн ₽',
                'h1'          => 'Недорогие земельные участки до 1 млн рублей в Калининградской области',
                'title'       => 'Купить участок до 1 млн рублей в Калининградской области | РКК Земля',
                'description' => 'Актуальные недорогие земельные участки стоимостью до 1 000 000 ₽ в Калининграде и области. ИЖС и сельхоз, прямая продажа, помощь с ипотекой.',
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
        add_rewrite_rule('^catalog/page/([0-9]+)/?$', 'index.php?post_type=' . Post_Types::CPT_LISTING . '&paged=$matches[1]', 'top');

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

        self::$current_location   = null;
        self::$current_land_use   = null;
        self::$current_collection = null;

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
        if (is_singular()) {
            return (string) get_permalink();
        }
        if (is_front_page()) {
            return home_url('/');
        }
        return home_url(add_query_arg([], ''));
    }

    public static function is_filtered_catalog_request(): bool
    {
        $filter_keys = ['location_id', 'locations', 'land_use_id', 'price_min', 'price_max', 'sotki_min', 'sotki_max', 'area_min', 'area_max', 'sort'];
        foreach ($filter_keys as $k) {
            if (isset($_GET[$k]) && $_GET[$k] !== '') {
                return true;
            }
        }
        if (isset($_GET['p']) && (int) $_GET['p'] > 1) {
            return true;
        }
        return false;
    }

    /**
     * SEO-оптимизированный robots.txt с директивой Clean-param для Яндекса и Sitemap.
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
            '',
            'User-agent: Yandex',
            'Disallow: /wp-admin/',
            'Allow: /wp-admin/admin-ajax.php',
            'Disallow: /wp-json/',
            'Disallow: /?s=',
            'Clean-param: sort&price_min&price_max&sotki_min&sotki_max&location_id&land_use_id&p&utm_source&utm_medium&utm_campaign&utm_content&utm_term /catalog/',
            '',
            'Sitemap: ' . $sitemap,
        ];

        return implode("\n", $lines) . "\n";
    }

    /**
     * Добавляет кастомный провайдер SEO-подборок и пересечений в нативный /wp-sitemap.xml.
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
                $urls = [
                    ['loc' => home_url('/catalog/')],
                ];
                foreach (Seo_Router::collections() as $col) {
                    $urls[] = ['loc' => Seo_Router::collection_url($col['slug'])];
                }
                // Добавляем пересечения топ-районов + ИЖС
                $izhs = get_term_by('slug', 'izhs', Post_Types::TAX_LAND_USE);
                if ($izhs instanceof \WP_Term) {
                    $stats = Listing_Service::get_seo_hub_stats();
                    foreach ($stats['districts'] as $d) {
                        $t = get_term($d['id'], Post_Types::TAX_LOCATION);
                        if ($t instanceof \WP_Term) {
                            $urls[] = ['loc' => Seo_Router::location_url($t, $izhs)];
                        }
                    }
                }
                return $urls;
            }

            public function get_max_num_pages($object_subtype = ''): int
            {
                return 1;
            }
        });
    }
}
