<?php
/**
 * Функции темы РКК Земля (LandPapa).
 * Подключение ассетов, встроенное SEO (совместимо с Rank Math / Yoast), Schema.org и аналитика.
 */

declare(strict_types=1);

use RkkLand\Listing_Service;
use RkkLand\Plot_Repository;
use RkkLand\Post_Types;
use RkkLand\Seo_Router;
use RkkLand\Settings;

if (!defined('ABSPATH')) {
    exit;
}

define('RKK_THEME_VERSION', '1.0.0');

add_action('after_setup_theme', static function (): void {
    add_theme_support('title-tag');
    add_theme_support('post-thumbnails');
    add_theme_support('html5', ['search-form', 'comment-form', 'comment-list', 'gallery', 'caption', 'style', 'script']);
    register_nav_menus([
        'primary' => 'Главное меню в шапке',
        'footer'  => 'Меню в подвале',
    ]);
});

/**
 * Вывод фирменной фавиконки РКК Земля (SVG + PNG 120x120 для Яндекса + 32x32 + ICO + Apple Touch Icon).
 * Если в Кастомайзере WP загружена пользовательская «Иконка сайта», она имеет приоритет.
 */
function rkk_render_favicons(): void
{
    if (function_exists('has_site_icon') && has_site_icon()) {
        return;
    }

    $img_dir = get_template_directory() . '/assets/img/';
    $img_uri = get_template_directory_uri() . '/assets/img/';
    $ver     = file_exists($img_dir . 'favicon.svg') ? (string) filemtime($img_dir . 'favicon.svg') : RKK_THEME_VERSION;

    echo '<link rel="icon" href="' . esc_url($img_uri . 'favicon.svg?v=' . $ver) . '" type="image/svg+xml">' . "\n";
    if (file_exists($img_dir . 'favicon-120x120.png')) {
        echo '<link rel="icon" href="' . esc_url($img_uri . 'favicon-120x120.png?v=' . $ver) . '" sizes="120x120" type="image/png">' . "\n";
    }
    if (file_exists($img_dir . 'favicon-32x32.png')) {
        echo '<link rel="icon" href="' . esc_url($img_uri . 'favicon-32x32.png?v=' . $ver) . '" sizes="32x32" type="image/png">' . "\n";
    }
    if (file_exists($img_dir . 'favicon.ico')) {
        echo '<link rel="shortcut icon" href="' . esc_url($img_uri . 'favicon.ico?v=' . $ver) . '" type="image/x-icon">' . "\n";
    }
    if (file_exists($img_dir . 'apple-touch-icon.png')) {
        echo '<link rel="apple-touch-icon" sizes="180x180" href="' . esc_url($img_uri . 'apple-touch-icon.png?v=' . $ver) . '">' . "\n";
    }
}
add_action('wp_head', 'rkk_render_favicons', 2);
add_action('admin_head', 'rkk_render_favicons', 2);
add_action('login_head', 'rkk_render_favicons', 2);

/**
 * Проверка, открыт ли сайт на локальном хосте (чтобы не слать тестовые хиты в боевую Метрику/GA4).
 * Учитывает reverse-proxy (X-Forwarded-Host) и настроенный домен сайта (home_url).
 */
function rkk_is_local_host(): bool
{
    $is_local = static function (string $h): bool {
        $h = strtolower(trim(explode(',', $h)[0]));
        $h = (string) preg_replace('/:\d+$/', '', $h);
        return $h === ''
            || $h === 'localhost'
            || $h === '127.0.0.1'
            || $h === '::1'
            || str_ends_with($h, '.local')
            || str_ends_with($h, '.test');
    };

    $forwarded = (string) ($_SERVER['HTTP_X_FORWARDED_HOST'] ?? '');
    if ($forwarded !== '') {
        return $is_local($forwarded);
    }

    $http_host = (string) ($_SERVER['HTTP_HOST'] ?? '');
    if ($http_host !== '' && !$is_local($http_host)) {
        return false;
    }

    $home_host = (string) wp_parse_url(home_url('/'), PHP_URL_HOST);
    if ($home_host !== '' && !$is_local($home_host)) {
        return false;
    }

    return true;
}

add_action('wp_enqueue_scripts', static function (): void {
    // Локальные шрифты Montserrat + Manrope (без зависимости от Google Fonts)
    wp_enqueue_style(
        'rkk-local-fonts',
        get_template_directory_uri() . '/assets/vendor/fonts/fonts.css',
        [],
        RKK_THEME_VERSION
    );

    // Собранный Tailwind CSS 4
    $css_path = get_template_directory() . '/assets/dist/theme.css';
    $css_ver  = file_exists($css_path) ? (string) filemtime($css_path) : RKK_THEME_VERSION;
    wp_enqueue_style('rkk-theme-css', get_template_directory_uri() . '/assets/dist/theme.css', ['rkk-local-fonts'], $css_ver);

    // Локальный Leaflet подключаем только там, где есть карта (без внешних CDN)
    $needs_map = is_singular(Post_Types::CPT_LISTING) || is_page_template('page-map.php') || is_page('map');
    $deps      = [];
    if ($needs_map) {
        $vendor = get_template_directory_uri() . '/assets/vendor';
        wp_enqueue_style('leaflet-css', $vendor . '/leaflet/leaflet.css', [], '1.9.4');
        wp_enqueue_script('leaflet-js', $vendor . '/leaflet/leaflet.js', [], '1.9.4', true);
        $deps[] = 'leaflet-js';

        if (is_page_template('page-map.php') || is_page('map')) {
            wp_enqueue_style('leaflet-cluster-css', $vendor . '/markercluster/MarkerCluster.css', ['leaflet-css'], '1.5.3');
            wp_enqueue_style('leaflet-cluster-def', $vendor . '/markercluster/MarkerCluster.Default.css', ['leaflet-cluster-css'], '1.5.3');
            wp_enqueue_script('leaflet-cluster-js', $vendor . '/markercluster/leaflet.markercluster.js', ['leaflet-js'], '1.5.3', true);
            $deps[] = 'leaflet-cluster-js';
        }
    }

    $js_path = get_template_directory() . '/assets/js/theme.js';
    $js_ver  = file_exists($js_path) ? (string) filemtime($js_path) : RKK_THEME_VERSION;
    wp_enqueue_script('rkk-theme-js', get_template_directory_uri() . '/assets/js/theme.js', $deps, $js_ver, true);
    $ym_id = (!rkk_is_local_host() && class_exists(Settings::class)) ? preg_replace('/\D+/', '', Settings::get('yandex_metrika_id')) : '';
    wp_localize_script('rkk-theme-js', 'RkkSite', [
        'restUrl'   => esc_url_raw(rest_url('rkk/v1')),
        'siteUrl'   => esc_url_raw(home_url('/')),
        'metrikaId' => $ym_id !== '' ? (int) $ym_id : null,
    ]);

    // Отключаем неиспользуемые на фронте стандартные стили блоков WP (тема полностью на Tailwind CSS 4)
    if (!is_admin()) {
        wp_dequeue_style('wp-block-library');
        wp_dequeue_style('wp-block-library-theme');
        wp_dequeue_style('classic-theme-styles');
        wp_dequeue_style('global-styles');
        wp_dequeue_style('core-block-supports');
    }
});

/**
 * Очистка <head> от лишних системных тегов и emoji-скриптов WordPress (ускорение FCP/LCP).
 */
add_action('init', static function (): void {
    if (is_admin()) {
        return;
    }
    remove_action('wp_head', 'print_emoji_detection_script', 7);
    remove_action('wp_print_styles', 'print_emoji_styles');
    remove_action('wp_enqueue_scripts', 'wp_enqueue_global_styles');
    remove_action('wp_footer', 'wp_enqueue_global_styles', 1);
    remove_action('wp_head', 'rsd_link');
    remove_action('wp_head', 'wlwmanifest_link');
    remove_action('wp_head', 'wp_generator');
    remove_action('wp_head', 'wp_shortlink_wp_head', 10);
    remove_action('wp_head', 'rest_output_link_wp_head', 10);
    remove_action('wp_head', 'wp_oembed_add_discovery_links', 10);
    remove_action('wp_head', 'feed_links_extra', 3);
    add_filter('emoji_svg_url', '__return_false');
}, 1);

/**
 * Автоматическая генерация WebP-миниатюр для всех новых загружаемых JPEG и PNG.
 */
add_filter('image_editor_output_format', static function (array $formats): array {
    $formats['image/jpeg'] = 'image/webp';
    $formats['image/png']  = 'image/webp';
    return $formats;
}, 10, 1);

add_filter('wp_editor_set_quality', static function (int $quality, string $mime_type): int {
    return $mime_type === 'image/webp' ? 82 : $quality;
}, 10, 2);

/**
 * Проверка, установлен ли сторонний SEO-плагин (Rank Math / Yoast / SEOPress).
 */
function rkk_has_external_seo_plugin(): bool
{
    return defined('WPSEO_VERSION') || defined('RANK_MATH_VERSION') || defined('SEOPRESS_VERSION');
}

/**
 * Склонение числительного «участок / участка / участков».
 */
function rkk_plural_plots(int $n): string
{
    $n100 = abs($n) % 100;
    $n10  = $n100 % 10;
    if ($n100 >= 11 && $n100 <= 19) {
        return 'участков';
    }
    if ($n10 === 1) {
        return 'участок';
    }
    if ($n10 >= 2 && $n10 <= 4) {
        return 'участка';
    }
    return 'участков';
}

/**
 * Человекочитаемое название ВРИ для SEO-заголовков (по данным Яндекс Wordstat).
 */
function rkk_land_use_seo_phrase(WP_Term $use, bool $for_h1 = false): string
{
    $slug = $use->slug;
    if ($slug === 'commercial') {
        return $for_h1 ? 'Коммерческие земельные участки' : 'коммерческий земельный участок';
    }
    if ($slug === 'farm') {
        return $for_h1 ? 'Земельные участки сельхозназначения' : 'участок сельхозназначения';
    }
    if ($slug === 'izhs') {
        return $for_h1 ? 'Земельные участки ИЖС' : 'участок ИЖС';
    }
    return $for_h1 ? ('Земельные участки ' . $use->name) : ('участок ' . $use->name);
}

/**
 * Динамический <title> с живыми цифрами из БД и семантикой Яндекс Wordstat (если не установлен сторонний SEO-плагин).
 */
add_filter('pre_get_document_title', static function (string $title): string {
    if (rkk_has_external_seo_plugin() || !class_exists(Settings::class)) {
        return $title;
    }

    $site_name = Settings::get('site_name', 'РКК Земля');

    if (is_front_page()) {
        return Settings::get('site_title', 'Купить участок в Калининграде и Калининградской области — цены, карта ЕГРН | ' . $site_name);
    }
    if (is_singular(Post_Types::CPT_LISTING)) {
        return Listing_Service::render_seo_template((int) get_the_ID(), 'seo_listing_title_template');
    }
    if (is_page_template('page-map.php') || is_page('map')) {
        $map_t = Settings::get('seo_map_title');
        if ($map_t !== '') {
            return str_contains($map_t, $site_name) ? $map_t : ($map_t . ' | ' . $site_name);
        }
        $hub = Listing_Service::get_seo_hub_stats();
        return sprintf(
            'Карта земельных участков Калининградской области — %s %s с границами ЕГРН | %s',
            number_format((int) $hub['active_plots'], 0, ',', ' '),
            rkk_plural_plots((int) $hub['active_plots']),
            $site_name
        );
    }
    if (is_page('about')) {
        return sprintf('О компании %s — продажа земельных участков в Калининградской области', $site_name);
    }
    if (is_page('contacts')) {
        return sprintf('Контакты %s в Калининграде — адрес офиса, телефон, график работы', $site_name);
    }
    if (is_post_type_archive(Post_Types::CPT_LISTING) || is_tax([Post_Types::TAX_LOCATION, Post_Types::TAX_LAND_USE])) {
        $seo_col = class_exists(Seo_Router::class) ? Seo_Router::current_collection() : null;
        $seo_loc = class_exists(Seo_Router::class) ? Seo_Router::current_location() : null;
        $seo_use = class_exists(Seo_Router::class) ? Seo_Router::current_land_use() : null;

        if ($seo_col !== null) {
            $st = Listing_Service::get_landing_stats([
                'near_sea'  => !empty($seo_col['near_sea']),
                'price_min' => $seo_col['price_min'] ?? '',
                'price_max' => $seo_col['price_max'] ?? '',
                'area_min'  => $seo_col['area_min'] ?? '',
                'area_max'  => $seo_col['area_max'] ?? '',
            ]);
            $cnt_part   = $st['plots_count'] > 0 ? (number_format($st['plots_count'], 0, ',', ' ') . ' уч.') : '';
            $price_part = !empty($st['min_price']) ? ('от ' . Listing_Service::format_price((int) $st['min_price'])) : '';
            $tail       = trim(implode(' ', array_filter([$cnt_part, $price_part])));
            $slug       = (string) ($seo_col['slug'] ?? '');

            $heads = [
                'u-morya'     => 'Купить участок у моря в Калининградской области (до 6 км)',
                'do-1-mln'    => 'Купить участок недорого до 1 млн ₽ в Калининградской области',
                'do-2-mln'    => 'Купить участок до 2 млн ₽ в Калининградской области',
                '6-10-sotok'  => 'Купить участок 6–10 соток в Калининградской области',
                'ot-10-sotok' => 'Купить участок от 10 соток в Калининградской области',
            ];
            $head = $heads[$slug] ?? (string) ($seo_col['h1'] ?? 'Каталог участков');
            return $tail !== '' ? sprintf('%s — %s | %s', $head, $tail, $site_name) : sprintf('%s | %s', $head, $site_name);
        }

        if ($seo_loc instanceof WP_Term && $seo_use instanceof WP_Term) {
            $locative = (string) get_term_meta($seo_loc->term_id, 'name_locative', true) ?: ('в ' . $seo_loc->name);
            $st       = Listing_Service::get_landing_stats(['location_id' => (int) $seo_loc->term_id, 'land_use_id' => (int) $seo_use->term_id]);
            $phrase   = rkk_land_use_seo_phrase($seo_use, false);
            $stats_s  = $st['plots_count'] > 0
                ? (number_format($st['plots_count'], 0, ',', ' ') . ' уч.' . (!empty($st['min_price']) ? ' от ' . Listing_Service::format_price((int) $st['min_price']) : ''))
                : 'цены, каталог';
            return sprintf('Купить %s %s — %s | %s', $phrase, $locative, $stats_s, $site_name);
        }

        if ($seo_loc instanceof WP_Term) {
            $locative = (string) get_term_meta($seo_loc->term_id, 'name_locative', true) ?: ('в ' . $seo_loc->name);
            $loc_type = (string) get_term_meta($seo_loc->term_id, 'location_type', true);
            $st       = Listing_Service::get_landing_stats(['location_id' => (int) $seo_loc->term_id]);
            $parent_s = '';
            if ($loc_type === 'settlement' && $seo_loc->parent > 0) {
                $p = get_term($seo_loc->parent, Post_Types::TAX_LOCATION);
                if ($p instanceof WP_Term && get_term_meta($p->term_id, 'location_type', true) !== 'region') {
                    $parent_s = ' (' . $p->name . ')';
                }
            }
            if ($st['plots_count'] > 0) {
                $cnt_str = $loc_type === 'settlement'
                    ? (number_format($st['plots_count'], 0, ',', ' ') . ' уч.')
                    : (number_format($st['plots_count'], 0, ',', ' ') . ' ' . rkk_plural_plots($st['plots_count']));
                $pr_str = !empty($st['min_price']) ? (' от ' . Listing_Service::format_price((int) $st['min_price'])) : '';
                return sprintf('Купить участок %s%s — %s%s | %s', $locative, $parent_s, $cnt_str, $pr_str, $site_name);
            }
            return sprintf('Купить участок %s%s | %s', $locative, $parent_s, $site_name);
        }

        if ($seo_use instanceof WP_Term) {
            $st     = Listing_Service::get_landing_stats(['land_use_id' => (int) $seo_use->term_id]);
            $phrase = rkk_land_use_seo_phrase($seo_use, false);
            $geo    = $seo_use->slug === 'farm' ? 'в Калининградской области' : 'в Калининграде и области';
            if ($st['plots_count'] > 0) {
                $cnt_str = number_format($st['plots_count'], 0, ',', ' ') . ' ' . rkk_plural_plots($st['plots_count']);
                $pr_str  = !empty($st['min_price']) ? (' от ' . Listing_Service::format_price((int) $st['min_price'])) : '';
                return sprintf('Купить %s %s — %s%s | %s', $phrase, $geo, $cnt_str, $pr_str, $site_name);
            }
            return sprintf('Купить %s %s | %s', $phrase, $geo, $site_name);
        }

        $hub    = Listing_Service::get_seo_hub_stats();
        $pr_str = !empty($hub['min_price']) ? (' от ' . Listing_Service::format_price((int) $hub['min_price'])) : '';
        return sprintf(
            'Купить участок в Калининградской области — каталог %s %s%s | %s',
            number_format((int) $hub['active_plots'], 0, ',', ' '),
            rkk_plural_plots((int) $hub['active_plots']),
            $pr_str,
            $site_name
        );
    }
    return $title;
});

/**
 * Управление единым тегом <meta name="robots"> через нативный фильтр wp_robots (без дублирования тега).
 */
add_filter('wp_robots', static function (array $robots): array {
    if (rkk_has_external_seo_plugin() || !class_exists(Seo_Router::class)) {
        return $robots;
    }

    $should_noindex = false;

    if (is_404() || is_search() || is_author() || is_home() || is_page('news')) {
        $should_noindex = true;
    } elseif (
        (is_post_type_archive(Post_Types::CPT_LISTING) || is_tax([Post_Types::TAX_LOCATION, Post_Types::TAX_LAND_USE]))
        && (Seo_Router::is_filtered_catalog_request() || Seo_Router::is_empty_catalog_landing())
    ) {
        $should_noindex = true;
    } elseif ((is_page_template('page-map.php') || is_page('map')) && Seo_Router::is_filtered_request()) {
        $should_noindex = true;
    }

    if ($should_noindex) {
        unset($robots['max-image-preview']);
        $robots['noindex'] = true;
        $robots['follow']  = true;
    }

    return $robots;
}, 20);

/**
 * Сборка единого объекта Schema.org RealEstateAgent (для главной, контактов и ссылок seller).
 */
function rkk_build_organization_schema(string $desc = ''): array
{
    $site_name  = Settings::get('site_name', get_bloginfo('name'));
    $hero_image = Settings::get('hero_image') ?: (get_template_directory_uri() . '/assets/img/hero-bg.jpg');
    $same_as    = array_values(array_filter([
        Settings::get('org_vk_url'),
        Settings::get('org_telegram_url'),
        Settings::get('org_max_url'),
    ]));

    $org = [
        '@context'   => 'https://schema.org',
        '@type'      => 'RealEstateAgent',
        '@id'        => home_url('/#organization'),
        'name'       => $site_name,
        'url'        => home_url('/'),
        'image'      => $hero_image,
        'telephone'  => Settings::get('site_phone'),
        'email'      => Settings::get('site_email'),
        'areaServed' => ['@type' => 'State', 'name' => 'Калининградская область'],
        'address'    => [
            '@type'           => 'PostalAddress',
            'streetAddress'   => Settings::get('site_address'),
            'addressLocality' => 'Калининград',
            'addressRegion'   => 'Калининградская область',
            'addressCountry'  => 'RU',
        ],
    ];

    if ($desc !== '') {
        $org['description'] = wp_strip_all_tags($desc);
    }
    $legal_name = Settings::get('company_legal_name');
    if ($legal_name !== '') {
        $org['legalName'] = $legal_name;
    }
    $inn = Settings::get('company_inn');
    if ($inn !== '') {
        $org['taxID'] = $inn;
    }

    // Парсим стандартный график работы в валидный OpeningHoursSpecification (поддержка «Пн–Вс», «Пн–Пт», «Сб»)
    $hours_spec = [];
    $wd         = Settings::get('site_work_hours_weekdays');
    if (preg_match('/(\d{1,2}:\d{2})\s*[–\-—]\s*(\d{1,2}:\d{2})/u', $wd, $m)) {
        $is_daily = (bool) preg_match('/Пн\s*[–\-—]\s*Вс|ежедневно|без\s+выходных/iu', $wd . ' ' . Settings::get('site_work_hours_weekend'));
        $hours_spec[] = [
            '@type'     => 'OpeningHoursSpecification',
            'dayOfWeek' => $is_daily
                ? ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday']
                : ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'],
            'opens'     => sprintf('%05s', str_pad($m[1], 5, '0', STR_PAD_LEFT)),
            'closes'    => sprintf('%05s', str_pad($m[2], 5, '0', STR_PAD_LEFT)),
        ];
    }
    $we = Settings::get('site_work_hours_weekend');
    if (preg_match('/Сб[^0-9]*(\d{1,2}:\d{2})\s*[–\-—]\s*(\d{1,2}:\d{2})/iu', $we, $m)) {
        $hours_spec[] = [
            '@type'     => 'OpeningHoursSpecification',
            'dayOfWeek' => ['Saturday'],
            'opens'     => sprintf('%05s', str_pad($m[1], 5, '0', STR_PAD_LEFT)),
            'closes'    => sprintf('%05s', str_pad($m[2], 5, '0', STR_PAD_LEFT)),
        ];
    }
    if (!empty($hours_spec)) {
        $org['openingHoursSpecification'] = $hours_spec;
    }

    if (!empty($same_as)) {
        $org['sameAs'] = $same_as;
    }

    return $org;
}

/**
 * Единый расчёт хлебных крошек каталога (используется и в HTML, и в JSON-LD BreadcrumbList).
 *
 * @return array<int, array{name: string, url: string}>
 */
function rkk_get_catalog_breadcrumbs(): array
{
    $crumbs = [
        ['name' => 'Главная', 'url' => home_url('/')],
        ['name' => 'Каталог участков', 'url' => rkk_catalog_url()],
    ];

    if (!class_exists(Seo_Router::class)) {
        return $crumbs;
    }

    $seo_col = Seo_Router::current_collection();
    $seo_loc = Seo_Router::current_location();
    $seo_use = Seo_Router::current_land_use();

    if ($seo_col !== null) {
        $crumbs[] = [
            'name' => (string) $seo_col['short_label'],
            'url'  => Seo_Router::collection_url((string) $seo_col['slug']),
        ];
    } elseif ($seo_loc instanceof WP_Term) {
        // Для посёлков добавляем родительский район/ГО
        if ($seo_loc->parent > 0) {
            $parent = get_term($seo_loc->parent, Post_Types::TAX_LOCATION);
            if ($parent instanceof WP_Term && get_term_meta($parent->term_id, 'location_type', true) !== 'region') {
                $crumbs[] = [
                    'name' => $parent->name,
                    'url'  => Seo_Router::location_url($parent),
                ];
            }
        }
        $loc_type  = (string) get_term_meta($seo_loc->term_id, 'location_type', true);
        $st        = (string) get_term_meta($seo_loc->term_id, 'settlement_type', true);
        $loc_label = ($loc_type === 'settlement' && $st !== '')
            ? Listing_Service::format_location_name($seo_loc->name, $st)
            : $seo_loc->name;
        $crumbs[] = [
            'name' => $loc_label,
            'url'  => Seo_Router::location_url($seo_loc),
        ];
        if ($seo_use instanceof WP_Term) {
            $crumbs[] = [
                'name' => $seo_use->name,
                'url'  => Seo_Router::location_url($seo_loc, $seo_use),
            ];
        }
    } elseif ($seo_use instanceof WP_Term) {
        $crumbs[] = [
            'name' => $seo_use->name,
            'url'  => Seo_Router::land_use_url($seo_use),
        ];
    }

    return $crumbs;
}

/**
 * Вывод JSON-LD BreadcrumbList из массива пар ['name', 'url'].
 */
function rkk_echo_breadcrumb_jsonld(array $items): void
{
    if (count($items) < 2) {
        return;
    }
    $elements = [];
    foreach (array_values($items) as $idx => $item) {
        $elements[] = [
            '@type'    => 'ListItem',
            'position' => $idx + 1,
            'name'     => (string) $item['name'],
            'item'     => (string) $item['url'],
        ];
    }
    echo '<script type="application/ld+json">' . wp_json_encode([
        '@context'        => 'https://schema.org',
        '@type'           => 'BreadcrumbList',
        'itemListElement' => $elements,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . '</script>' . "\n";
}

/**
 * Вывод JSON-LD CollectionPage + ItemList для чистых (индексируемых) страниц каталога и подборок.
 */
function rkk_render_catalog_collection_jsonld(string $h1, string $description, array $items): void
{
    if (empty($items) || (class_exists(Seo_Router::class) && Seo_Router::is_filtered_catalog_request())) {
        return;
    }

    $canonical = class_exists(Seo_Router::class) ? Seo_Router::current_canonical_url() : rkk_catalog_url();
    if ($canonical === '') {
        return;
    }

    $list_elements = [];
    foreach (array_values($items) as $idx => $card) {
        if (empty($card['url']) || empty($card['title'])) {
            continue;
        }
        $list_elements[] = [
            '@type'    => 'ListItem',
            'position' => $idx + 1,
            'url'      => (string) $card['url'],
            'name'     => (string) $card['title'],
        ];
    }

    if (empty($list_elements)) {
        return;
    }

    $schema = [
        '@context'   => 'https://schema.org',
        '@type'      => 'CollectionPage',
        'name'       => wp_strip_all_tags($h1),
        'url'        => $canonical,
        'mainEntity' => [
            '@type'           => 'ItemList',
            'numberOfItems'   => count($list_elements),
            'itemListOrder'   => 'https://schema.org/ItemListOrderDescending',
            'itemListElement' => $list_elements,
        ],
    ];
    $clean_desc = trim(wp_strip_all_tags($description));
    if ($clean_desc !== '') {
        $schema['description'] = $clean_desc;
    }

    echo '<script type="application/ld+json">' . wp_json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . '</script>' . "\n";
}

/**
 * Вывод meta description, OpenGraph, Schema.org JSON-LD (RealEstateAgent, WebSite, Product/Offer, Place, BreadcrumbList, ContactPage/AboutPage) и аналитики.
 */
add_action('wp_head', static function (): void {
    if (!class_exists(Settings::class)) {
        return;
    }

    $site_name = Settings::get('site_name', get_bloginfo('name'));
    $desc      = Settings::get('site_description', get_bloginfo('description'));
    $seo_col   = class_exists(Seo_Router::class) ? Seo_Router::current_collection() : null;
    $seo_loc   = class_exists(Seo_Router::class) ? Seo_Router::current_location() : null;
    $seo_use   = class_exists(Seo_Router::class) ? Seo_Router::current_land_use() : null;

    if (is_singular(Post_Types::CPT_LISTING)) {
        $desc = Listing_Service::render_seo_template((int) get_the_ID(), 'seo_listing_description_template', $desc);
    } elseif (is_front_page()) {
        $hub = Listing_Service::get_seo_hub_stats();
        $pr  = !empty($hub['min_price']) ? (' от ' . Listing_Service::format_price((int) $hub['min_price'])) : '';
        $desc = sprintf(
            'Продажа %s земельных участков в Калининграде и Калининградской области%s. ИЖС, у моря (до 6 км) и коммерческие — точные границы ЕГРН/НСПД на карте, ипотека и проверка документов.',
            number_format((int) $hub['active_plots'], 0, ',', ' '),
            $pr
        );
    } elseif (is_page_template('page-map.php') || is_page('map')) {
        $map_d = Settings::get('seo_map_description');
        if ($map_d !== '') {
            $desc = $map_d;
        } else {
            $hub  = Listing_Service::get_seo_hub_stats();
            $desc = sprintf(
                'Интерактивная карта %s земельных участков в Калининграде и Калининградской области с точными кадастровыми границами ЕГРН/НСПД, ценами и фильтрами по районам, ИЖС и близости к морю.',
                number_format((int) $hub['active_plots'], 0, ',', ' ')
            );
        }
    } elseif (is_page('about')) {
        $desc = sprintf(
            'Компания %s — подбор и продажа земельных участков в Калининграде и Калининградской области. Проверка документов ЕГРН, показ на местности и полное сопровождение сделки.',
            $site_name
        );
    } elseif (is_page('contacts')) {
        $desc = sprintf(
            'Контакты %s: офис %s, телефон %s, %s. Консультация по подбору и покупке земельных участков в Калининградской области.',
            $site_name,
            Settings::get('site_address'),
            Settings::get('site_phone'),
            Settings::get('site_work_hours_weekdays')
        );
    } elseif ($seo_col !== null) {
        $st = Listing_Service::get_landing_stats([
            'near_sea'  => !empty($seo_col['near_sea']),
            'price_min' => $seo_col['price_min'] ?? '',
            'price_max' => $seo_col['price_max'] ?? '',
            'area_min'  => $seo_col['area_min'] ?? '',
            'area_max'  => $seo_col['area_max'] ?? '',
        ]);
        $base_d = (string) ($seo_col['description'] ?? $desc);
        if ($st['plots_count'] > 0) {
            $pr_s = !empty($st['min_price']) ? (' от ' . Listing_Service::format_price((int) $st['min_price'])) : '';
            $ar_s = $st['area_range'] !== '' ? (', площадь ' . $st['area_range']) : '';
            $desc = sprintf(
                '%s — %s %s%s%s. %s',
                (string) $seo_col['short_label'],
                number_format($st['plots_count'], 0, ',', ' '),
                rkk_plural_plots($st['plots_count']),
                $pr_s,
                $ar_s,
                $base_d
            );
        } else {
            $desc = $base_d;
        }
    } elseif ($seo_loc instanceof WP_Term && $seo_use instanceof WP_Term) {
        $locative = (string) get_term_meta($seo_loc->term_id, 'name_locative', true) ?: ('в ' . $seo_loc->name);
        $st       = Listing_Service::get_landing_stats(['location_id' => (int) $seo_loc->term_id, 'land_use_id' => (int) $seo_use->term_id]);
        $phrase   = rkk_land_use_seo_phrase($seo_use, false);
        $pr_s     = !empty($st['min_price']) ? (' от ' . Listing_Service::format_price((int) $st['min_price'])) : '';
        $ar_s     = $st['area_range'] !== '' ? (', площадь ' . $st['area_range']) : '';
        $desc     = $st['plots_count'] > 0
            ? sprintf('Купить %s %s: %s %s%s%s. Точные границы ЕГРН на карте, актуальные цены за сотку, помощь с ипотекой.', $phrase, $locative, number_format($st['plots_count'], 0, ',', ' '), rkk_plural_plots($st['plots_count']), $pr_s, $ar_s)
            : sprintf('Купить %s %s. Актуальные цены, точные границы ЕГРН на карте, помощь с ипотекой.', $phrase, $locative);
    } elseif ($seo_loc instanceof WP_Term) {
        $locative = (string) get_term_meta($seo_loc->term_id, 'name_locative', true) ?: ('в ' . $seo_loc->name);
        $loc_type = (string) get_term_meta($seo_loc->term_id, 'location_type', true);
        $st       = Listing_Service::get_landing_stats(['location_id' => (int) $seo_loc->term_id]);
        $parent_s = '';
        if ($loc_type === 'settlement' && $seo_loc->parent > 0) {
            $p = get_term($seo_loc->parent, Post_Types::TAX_LOCATION);
            if ($p instanceof WP_Term && get_term_meta($p->term_id, 'location_type', true) !== 'region') {
                $parent_s = $p->name . ', ';
            }
        }
        if ($st['plots_count'] > 0) {
            $pr_s = !empty($st['min_price']) ? (' от ' . Listing_Service::format_price((int) $st['min_price'])) : '';
            $ar_s = $st['area_range'] !== '' ? (', площадь ' . $st['area_range']) : '';
            $desc = sprintf(
                'Купить земельный участок %s (%sКалининградская область): %s %s%s%s. Кадастровые границы ЕГРН на карте, актуальные цены, ипотека.',
                $locative,
                $parent_s,
                number_format($st['plots_count'], 0, ',', ' '),
                rkk_plural_plots($st['plots_count']),
                $pr_s,
                $ar_s
            );
        } else {
            $desc = strtr(Settings::get('seo_geo_description_template'), [
                '{location}'      => $locative,
                '{location_name}' => $seo_loc->name,
            ]);
        }
    } elseif ($seo_use instanceof WP_Term) {
        $st     = Listing_Service::get_landing_stats(['land_use_id' => (int) $seo_use->term_id]);
        $phrase = rkk_land_use_seo_phrase($seo_use, true);
        $pr_s   = !empty($st['min_price']) ? (' от ' . Listing_Service::format_price((int) $st['min_price'])) : '';
        $ar_s   = $st['area_range'] !== '' ? (', площадь ' . $st['area_range']) : '';
        $desc   = $st['plots_count'] > 0
            ? sprintf('%s в Калининграде и Калининградской области: %s %s%s%s. Точные границы ЕГРН на карте и проверенные документы.', $phrase, number_format($st['plots_count'], 0, ',', ' '), rkk_plural_plots($st['plots_count']), $pr_s, $ar_s)
            : sprintf('%s в Калининградской области — актуальный каталог с ценами, границами на карте и проверенными документами.', $phrase);
    } elseif (is_post_type_archive(Post_Types::CPT_LISTING)) {
        $hub  = Listing_Service::get_seo_hub_stats();
        $pr_s = !empty($hub['min_price']) ? (' по цене от ' . Listing_Service::format_price((int) $hub['min_price'])) : '';
        $desc = sprintf(
            'Актуальный каталог из %s земельных участков в Калининграде и Калининградской области%s. Фильтр по районам, посёлкам, соткам, ИЖС, коммерческой земле и участкам у моря.',
            number_format((int) $hub['active_plots'], 0, ',', ' '),
            $pr_s
        );
    }

    if (!rkk_has_external_seo_plugin()) {
        remove_action('wp_head', 'rel_canonical');
        $canonical        = class_exists(Seo_Router::class) ? Seo_Router::current_canonical_url() : '';
        $default_og_image = Settings::get('hero_image') ?: (get_template_directory_uri() . '/assets/img/hero-bg.jpg');
        if ($canonical !== '') {
            echo '<link rel="canonical" href="' . esc_url($canonical) . '">' . "\n";
        }

        $desc = str_replace('..', '.', $desc);
        echo '<meta name="description" content="' . esc_attr($desc) . '">' . "\n";
        echo '<meta property="og:site_name" content="' . esc_attr($site_name) . '">' . "\n";
        echo '<meta property="og:locale" content="ru_RU">' . "\n";
        echo '<meta property="og:description" content="' . esc_attr($desc) . '">' . "\n";
        if ($canonical !== '') {
            echo '<meta property="og:url" content="' . esc_url($canonical) . '">' . "\n";
        }

        if (is_singular(Post_Types::CPT_LISTING)) {
            $lid = (int) get_the_ID();
            $img = Listing_Service::get_main_image_url($lid, 'large');
            echo '<meta property="og:type" content="product">' . "\n";
            echo '<meta property="og:title" content="' . esc_attr(Listing_Service::get_display_title($lid)) . '">' . "\n";
            echo '<meta property="og:image" content="' . esc_url($img) . '">' . "\n";
        } else {
            echo '<meta property="og:type" content="website">' . "\n";
            echo '<meta property="og:title" content="' . esc_attr(wp_get_document_title()) . '">' . "\n";
            echo '<meta property="og:image" content="' . esc_url($default_og_image) . '">' . "\n";
        }
        echo '<meta name="twitter:card" content="summary_large_image">' . "\n";
    }

    // Schema.org JSON-LD: RealEstateAgent + WebSite на главной
    if (is_front_page()) {
        $org = rkk_build_organization_schema($desc);
        echo '<script type="application/ld+json">' . wp_json_encode($org, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . '</script>' . "\n";

        $website = [
            '@context'  => 'https://schema.org',
            '@type'     => 'WebSite',
            '@id'       => home_url('/#website'),
            'name'      => $site_name,
            'url'       => home_url('/'),
            'inLanguage'=> 'ru-RU',
            'publisher' => ['@id' => home_url('/#organization')],
        ];
        echo '<script type="application/ld+json">' . wp_json_encode($website, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . '</script>' . "\n";
    }

    // Schema.org JSON-LD: Product / Offer / AggregateOffer + Place + BreadcrumbList на карточке объявления
    if (is_singular(Post_Types::CPT_LISTING)) {
        $lid          = (int) get_the_ID();
        $title_seo    = Listing_Service::get_display_title($lid);
        $price_min    = (int) get_post_meta($lid, '_rkk_price_min', true);
        $price_max    = (int) get_post_meta($lid, '_rkk_price_max', true);
        $plots_cnt    = (int) get_post_meta($lid, '_rkk_plots_count', true);
        $loc          = Listing_Service::get_primary_location($lid);
        $active_plots = Plot_Repository::get_by_listing($lid, ['active'], false);
        $all_plots    = !empty($active_plots) ? $active_plots : Plot_Repository::get_by_listing($lid, ['reserved', 'sold'], false);

        // Статус наличия на основе реальных участков
        if (!empty($active_plots)) {
            $availability = 'https://schema.org/InStock';
        } elseif (!empty($all_plots) && ($all_plots[0]['status'] ?? '') === 'reserved') {
            $availability = 'https://schema.org/LimitedAvailability';
        } else {
            $availability = 'https://schema.org/OutOfStock';
        }

        // Все фото галереи
        $images = [];
        foreach (Listing_Service::get_gallery_ids($lid) as $gid) {
            $u = wp_get_attachment_image_url($gid, 'large');
            if ($u) {
                $images[] = $u;
            }
        }
        if (empty($images)) {
            $images[] = Listing_Service::get_main_image_url($lid, 'large');
        }

        $uses_names = wp_get_object_terms($lid, Post_Types::TAX_LAND_USE, ['fields' => 'names']);
        $use_name   = (!is_wp_error($uses_names) && !empty($uses_names)) ? (string) $uses_names[0] : '';
        $first_plot = $all_plots[0] ?? null;
        $first_cad  = ($first_plot && !empty($first_plot['cadastral_number'])) ? (string) $first_plot['cadastral_number'] : '';

        $product = [
            '@context'    => 'https://schema.org',
            '@type'       => 'Product',
            'name'        => $title_seo,
            'description' => wp_strip_all_tags($desc),
            'image'       => count($images) === 1 ? $images[0] : $images,
            'url'         => get_permalink($lid),
            'category'    => $use_name !== '' ? ('Земельные участки — ' . $use_name) : 'Земельные участки',
        ];
        if ($first_cad !== '') {
            $product['sku'] = $first_cad;
        }

        // Структурированные характеристики участка (PropertyValue)
        $props = [];
        if ($first_cad !== '') {
            $props[] = ['@type' => 'PropertyValue', 'name' => 'Кадастровый номер', 'value' => $first_cad];
        }
        $area_lbl = Listing_Service::format_area_range($lid);
        if ($area_lbl !== '—') {
            $props[] = ['@type' => 'PropertyValue', 'name' => 'Площадь', 'value' => $area_lbl];
        }
        if ($use_name !== '') {
            $props[] = ['@type' => 'PropertyValue', 'name' => 'Вид разрешённого использования (ВРИ)', 'value' => $use_name];
        }
        if ($loc && !empty($loc['full_label'])) {
            $props[] = ['@type' => 'PropertyValue', 'name' => 'Расположение', 'value' => $loc['full_label']];
        }
        $sotka_lbl = Listing_Service::format_price_per_sotka($lid);
        if ($sotka_lbl !== '') {
            $props[] = ['@type' => 'PropertyValue', 'name' => 'Цена за сотку', 'value' => $sotka_lbl];
        }
        if ($plots_cnt > 1) {
            $props[] = ['@type' => 'PropertyValue', 'name' => 'Участков в предложении', 'value' => $plots_cnt];
        }
        if (!empty($props)) {
            $product['additionalProperty'] = $props;
        }

        $seller_ref = [
            '@type' => 'RealEstateAgent',
            '@id'   => home_url('/#organization'),
            'name'  => $site_name,
            'url'   => home_url('/'),
        ];

        if ($price_min >= Listing_Service::MIN_SANE_PRICE) {
            if ($plots_cnt > 1 && $price_max > $price_min) {
                $product['offers'] = [
                    '@type'         => 'AggregateOffer',
                    'priceCurrency' => 'RUB',
                    'lowPrice'      => $price_min,
                    'highPrice'     => $price_max,
                    'offerCount'    => $plots_cnt,
                    'availability'  => $availability,
                    'seller'        => $seller_ref,
                ];
            } else {
                $product['offers'] = [
                    '@type'         => 'Offer',
                    'priceCurrency' => 'RUB',
                    'price'         => $price_min,
                    'availability'  => $availability,
                    'url'           => get_permalink($lid),
                    'seller'        => $seller_ref,
                ];
            }
        }
        echo '<script type="application/ld+json">' . wp_json_encode($product, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . '</script>' . "\n";

        // Place + GeoCoordinates (отдельным блоком для точной гео-привязки участка)
        if ($first_plot && $first_plot['latitude'] !== null && $first_plot['longitude'] !== null) {
            $place = [
                '@context' => 'https://schema.org',
                '@type'    => 'Place',
                'name'     => $title_seo,
                'url'      => get_permalink($lid),
                'geo'      => [
                    '@type'     => 'GeoCoordinates',
                    'latitude'  => (float) $first_plot['latitude'],
                    'longitude' => (float) $first_plot['longitude'],
                ],
                'address'  => [
                    '@type'           => 'PostalAddress',
                    'addressLocality' => $loc ? $loc['display_name'] : 'Калининградская область',
                    'addressRegion'   => 'Калининградская область',
                    'addressCountry'  => 'RU',
                ],
            ];
            echo '<script type="application/ld+json">' . wp_json_encode($place, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . '</script>' . "\n";
        }

        // BreadcrumbList для карточки
        $crumbs = [
            ['name' => 'Главная', 'url' => home_url('/')],
            ['name' => 'Каталог участков', 'url' => rkk_catalog_url()],
        ];
        if ($loc && !empty($loc['parent_name']) && !empty($loc['parent_url'])) {
            $crumbs[] = ['name' => $loc['parent_name'], 'url' => $loc['parent_url']];
        }
        if ($loc && !is_wp_error($loc['url'])) {
            $crumbs[] = ['name' => $loc['display_name'], 'url' => (string) $loc['url']];
        }
        $crumbs[] = ['name' => $title_seo, 'url' => (string) get_permalink($lid)];
        rkk_echo_breadcrumb_jsonld($crumbs);
    } elseif (is_post_type_archive(Post_Types::CPT_LISTING) || is_tax([Post_Types::TAX_LOCATION, Post_Types::TAX_LAND_USE])) {
        rkk_echo_breadcrumb_jsonld(rkk_get_catalog_breadcrumbs());
    } elseif (is_page('contacts')) {
        $org = rkk_build_organization_schema($desc);
        echo '<script type="application/ld+json">' . wp_json_encode([
            '@context'   => 'https://schema.org',
            '@type'      => 'ContactPage',
            'name'       => get_the_title(),
            'url'        => get_permalink(),
            'mainEntity' => $org,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . '</script>' . "\n";
        rkk_echo_breadcrumb_jsonld([
            ['name' => 'Главная', 'url' => home_url('/')],
            ['name' => get_the_title() ?: 'Контакты', 'url' => (string) get_permalink()],
        ]);
    } elseif (is_page('about')) {
        $org = rkk_build_organization_schema($desc);
        echo '<script type="application/ld+json">' . wp_json_encode([
            '@context'   => 'https://schema.org',
            '@type'      => 'AboutPage',
            'name'       => get_the_title(),
            'url'        => get_permalink(),
            'mainEntity' => $org,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . '</script>' . "\n";
        rkk_echo_breadcrumb_jsonld([
            ['name' => 'Главная', 'url' => home_url('/')],
            ['name' => get_the_title() ?: 'О компании', 'url' => (string) get_permalink()],
        ]);
    } elseif (is_page_template('page-map.php') || is_page('map')) {
        echo '<script type="application/ld+json">' . wp_json_encode([
            '@context'    => 'https://schema.org',
            '@type'       => 'WebPage',
            'name'        => get_the_title() ?: 'Карта земельных участков',
            'url'         => home_url('/map/'),
            'description' => wp_strip_all_tags($desc),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . '</script>' . "\n";
        rkk_echo_breadcrumb_jsonld([
            ['name' => 'Главная', 'url' => home_url('/')],
            ['name' => get_the_title() ?: 'Карта участков', 'url' => home_url('/map/')],
        ]);
    } elseif (is_page() && !is_front_page()) {
        rkk_echo_breadcrumb_jsonld([
            ['name' => 'Главная', 'url' => home_url('/')],
            ['name' => get_the_title(), 'url' => (string) get_permalink()],
        ]);
    }

    // Аналитика (Яндекс.Метрика + Google Analytics GA4) — не выводится на localhost, чтобы не портить боевую статистику
    if (!rkk_is_local_host()) {
        $ym_id = preg_replace('/\D+/', '', Settings::get('yandex_metrika_id'));
        if ($ym_id !== '') {
            ?>
            <script>(function(m,e,t,r,i,k,a){m[i]=m[i]||function(){(m[i].a=m[i].a||[]).push(arguments)};m[i].l=1*new Date();for(var j=0;j<document.scripts.length;j++){if(document.scripts[j].src===r){return;}}k=e.createElement(t),a=e.getElementsByTagName(t)[0],k.async=1,k.src=r,a.parentNode.insertBefore(k,a)})(window,document,"script","https://mc.yandex.ru/metrika/tag.js?id=<?php echo esc_js($ym_id); ?>","ym");ym(<?php echo esc_js($ym_id); ?>,"init",{ssr:true,webvisor:true,clickmap:true,ecommerce:"dataLayer",referrer:document.referrer,url:location.href,accurateTrackBounce:true,trackLinks:true});</script>
            <?php
        }

        $ga_id = trim(Settings::get('google_analytics_id'));
        if ($ga_id !== '' && preg_match('/^(G|AW|GT)-[A-Z0-9]+$/i', $ga_id)) {
            ?>
            <script async src="https://www.googletagmanager.com/gtag/js?id=<?php echo esc_attr($ga_id); ?>"></script>
            <script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}gtag("js",new Date());gtag("config","<?php echo esc_js($ga_id); ?>");</script>
            <?php
        }
    }
}, 5);

/**
 * Носкрипт-пиксель Яндекс.Метрики в начале <body> (валидный HTML5).
 */
add_action('wp_body_open', static function (): void {
    if (!class_exists(Settings::class) || rkk_is_local_host()) {
        return;
    }
    $ym_id = preg_replace('/\D+/', '', Settings::get('yandex_metrika_id'));
    if ($ym_id !== '') {
        echo '<noscript><div><img src="https://mc.yandex.ru/watch/' . esc_attr($ym_id) . '" style="position:absolute; left:-9999px;" alt="" /></div></noscript>' . "\n";
    }
});

/**
 * Удобный хелпер для получения URL архива каталога.
 */
function rkk_catalog_url(): string
{
    $url = get_post_type_archive_link(Post_Types::CPT_LISTING);
    return $url ? (string) $url : home_url('/catalog/');
}

/**
 * Получить дерево локаций для селектов и фильтров (только районы и нас. пункты, где есть активные участки).
 */
function rkk_get_location_options(): array
{
    $terms = get_terms([
        'taxonomy'   => Post_Types::TAX_LOCATION,
        'hide_empty' => false,
    ]);
    if (is_wp_error($terms) || empty($terms)) {
        return [];
    }

    $direct_counts = class_exists(Listing_Service::class)
        ? Listing_Service::get_active_plot_counts_by_location()
        : [];

    $by_parent = [];
    foreach ($terms as $t) {
        $by_parent[(int) $t->parent][] = $t;
    }

    // Рекурсивно считаем активные участки в каждом узле (сам узел + все потомки)
    $subtree_counts = [];
    $calc_count     = static function (int $term_id) use (&$calc_count, &$subtree_counts, $by_parent, $direct_counts): int {
        if (isset($subtree_counts[$term_id])) {
            return $subtree_counts[$term_id];
        }
        $sum = $direct_counts[$term_id] ?? 0;
        if (!empty($by_parent[$term_id])) {
            foreach ($by_parent[$term_id] as $child) {
                $sum += $calc_count((int) $child->term_id);
            }
        }
        $subtree_counts[$term_id] = $sum;
        return $sum;
    };

    foreach ($terms as $t) {
        $calc_count((int) $t->term_id);
    }

    $flat = [];
    $walk = static function (int $parent_id, int $depth) use (&$walk, &$flat, $by_parent, $subtree_counts): void {
        if (empty($by_parent[$parent_id])) {
            return;
        }
        $list = $by_parent[$parent_id];
        usort($list, static function (WP_Term $a, WP_Term $b): int {
            $sa = (int) get_term_meta($a->term_id, 'sort_order', true);
            $sb = (int) get_term_meta($b->term_id, 'sort_order', true);
            return $sa !== $sb ? $sa <=> $sb : strcmp($a->name, $b->name);
        });
        foreach ($list as $t) {
            $cnt = $subtree_counts[(int) $t->term_id] ?? 0;
            if ($cnt <= 0) {
                continue;
            }
            $type = (string) get_term_meta($t->term_id, 'location_type', true);
            if ($type !== 'region') {
                $st     = (string) get_term_meta($t->term_id, 'settlement_type', true);
                $label  = class_exists(Listing_Service::class)
                    ? Listing_Service::format_location_name($t->name, $st)
                    : ($st !== '' ? "{$st}. {$t->name}" : $t->name);
                $flat[] = [
                    'id'    => (int) $t->term_id,
                    'name'  => $label . ' (' . number_format($cnt, 0, ',', ' ') . ')',
                    'depth' => max(0, $depth - 1),
                    'type'  => $type,
                    'count' => $cnt,
                ];
            }
            $walk((int) $t->term_id, $depth + 1);
        }
    };

    $walk(0, 0);
    return $flat;
}

/**
 * Получить дерево локаций (Район/Город -> Посёлки) только с активными участками для мультиселекта с чекбоксами.
 */
function rkk_get_location_tree(): array
{
    $terms = get_terms([
        'taxonomy'   => Post_Types::TAX_LOCATION,
        'hide_empty' => false,
    ]);
    if (is_wp_error($terms) || empty($terms)) {
        return [];
    }

    $direct_counts = class_exists(Listing_Service::class)
        ? Listing_Service::get_active_plot_counts_by_location()
        : [];

    $by_parent = [];
    $region_id = 0;
    foreach ($terms as $t) {
        $type = (string) get_term_meta($t->term_id, 'location_type', true);
        if ($type === 'region') {
            $region_id = (int) $t->term_id;
        }
        $by_parent[(int) $t->parent][] = $t;
    }

    $subtree_counts = [];
    $calc_count     = static function (int $term_id) use (&$calc_count, &$subtree_counts, $by_parent, $direct_counts): int {
        if (isset($subtree_counts[$term_id])) {
            return $subtree_counts[$term_id];
        }
        $sum = $direct_counts[$term_id] ?? 0;
        if (!empty($by_parent[$term_id])) {
            foreach ($by_parent[$term_id] as $child) {
                $sum += $calc_count((int) $child->term_id);
            }
        }
        $subtree_counts[$term_id] = $sum;
        return $sum;
    };

    foreach ($terms as $t) {
        $calc_count((int) $t->term_id);
    }

    $top_nodes = $region_id > 0 ? ($by_parent[$region_id] ?? []) : ($by_parent[0] ?? []);
    usort($top_nodes, static function (WP_Term $a, WP_Term $b): int {
        $sa = (int) get_term_meta($a->term_id, 'sort_order', true);
        $sb = (int) get_term_meta($b->term_id, 'sort_order', true);
        return $sa !== $sb ? $sa <=> $sb : strcmp($a->name, $b->name);
    });

    $tree = [];
    foreach ($top_nodes as $node) {
        $cnt = $subtree_counts[(int) $node->term_id] ?? 0;
        if ($cnt <= 0) {
            continue;
        }
        $st    = (string) get_term_meta($node->term_id, 'settlement_type', true);
        $label = class_exists(Listing_Service::class)
            ? Listing_Service::format_location_name($node->name, $st)
            : $node->name;

        // Собираем все дочерние посёлки (1–2 уровня в глубину)
        $children = [];
        $collect  = static function (int $pid) use (&$collect, &$children, $by_parent, $subtree_counts): void {
            if (empty($by_parent[$pid])) {
                return;
            }
            foreach ($by_parent[$pid] as $ch) {
                $ccnt = $subtree_counts[(int) $ch->term_id] ?? 0;
                if ($ccnt > 0) {
                    $cst        = (string) get_term_meta($ch->term_id, 'settlement_type', true);
                    $children[] = [
                        'id'    => (int) $ch->term_id,
                        'name'  => class_exists(Listing_Service::class) ? Listing_Service::format_location_name($ch->name, $cst) : $ch->name,
                        'count' => $ccnt,
                    ];
                }
                $collect((int) $ch->term_id);
            }
        };
        $collect((int) $node->term_id);
        usort($children, static fn ($a, $b) => strcmp($a['name'], $b['name']));

        $tree[] = [
            'id'       => (int) $node->term_id,
            'name'     => $label,
            'count'    => $cnt,
            'children' => $children,
        ];
    }

    return $tree;
}

/**
 * Получить только те ВРИ, в которых есть активные участки.
 */
function rkk_get_active_land_uses(): array
{
    $hub = class_exists(Listing_Service::class) ? Listing_Service::get_seo_hub_stats() : ['land_uses' => []];
    return $hub['land_uses'] ?? [];
}
