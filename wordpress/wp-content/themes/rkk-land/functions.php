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
    wp_localize_script('rkk-theme-js', 'RkkSite', [
        'restUrl' => esc_url_raw(rest_url('rkk/v1')),
        'siteUrl' => esc_url_raw(home_url('/')),
    ]);
});

/**
 * Проверка, установлен ли сторонний SEO-плагин (Rank Math / Yoast / SEOPress).
 */
function rkk_has_external_seo_plugin(): bool
{
    return defined('WPSEO_VERSION') || defined('RANK_MATH_VERSION') || defined('SEOPRESS_VERSION');
}

/**
 * Динамический <title> если не установлен сторонний SEO-плагин.
 */
add_filter('pre_get_document_title', static function (string $title): string {
    if (rkk_has_external_seo_plugin() || !class_exists(Settings::class)) {
        return $title;
    }

    if (is_front_page()) {
        return Settings::get('site_title', get_bloginfo('name'));
    }
    if (is_singular(Post_Types::CPT_LISTING)) {
        return Listing_Service::render_seo_template((int) get_the_ID(), 'seo_listing_title_template');
    }
    if (is_post_type_archive(Post_Types::CPT_LISTING) || is_tax([Post_Types::TAX_LOCATION, Post_Types::TAX_LAND_USE])) {
        $seo_col   = class_exists(Seo_Router::class) ? Seo_Router::current_collection() : null;
        $seo_loc   = class_exists(Seo_Router::class) ? Seo_Router::current_location() : null;
        $seo_use   = class_exists(Seo_Router::class) ? Seo_Router::current_land_use() : null;
        $site_name = Settings::get('site_name', 'РКК Земля');

        if ($seo_col !== null && !empty($seo_col['title'])) {
            return (string) $seo_col['title'];
        }
        if ($seo_loc instanceof WP_Term && $seo_use instanceof WP_Term) {
            $locative = (string) get_term_meta($seo_loc->term_id, 'name_locative', true) ?: ('в ' . $seo_loc->name);
            return sprintf('Купить участок %s %s — цены, каталог | %s', $seo_use->name, $locative, $site_name);
        }
        if ($seo_loc instanceof WP_Term) {
            $locative = (string) get_term_meta($seo_loc->term_id, 'name_locative', true) ?: ('в ' . $seo_loc->name);
            return strtr(Settings::get('seo_geo_title_template', 'Купить участок {location} | РКК Земля'), [
                '{location}'      => $locative,
                '{location_name}' => $seo_loc->name,
            ]);
        }
        if ($seo_use instanceof WP_Term) {
            return sprintf('Купить земельный участок %s в Калининградской области | %s', $seo_use->name, $site_name);
        }

        $t = Settings::get('seo_catalog_title');
        return $t !== '' ? $t : Settings::get('seo_catalog_h1', 'Каталог земельных участков') . ' | ' . $site_name;
    }
    return $title;
});

/**
 * Вывод meta description, OpenGraph, Schema.org JSON-LD (RealEstateAgent, Product/AggregateOffer, BreadcrumbList) и аналитики.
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
    } elseif ($seo_col !== null && !empty($seo_col['description'])) {
        $desc = (string) $seo_col['description'];
    } elseif ($seo_loc instanceof WP_Term && $seo_use instanceof WP_Term) {
        $locative = (string) get_term_meta($seo_loc->term_id, 'name_locative', true) ?: ('в ' . $seo_loc->name);
        $desc     = sprintf('Купить земельный участок %s %s. Актуальные цены, точные границы ЕГРН на карте, помощь с ипотекой.', $seo_use->name, $locative);
    } elseif ($seo_loc instanceof WP_Term) {
        $locative = (string) get_term_meta($seo_loc->term_id, 'name_locative', true) ?: ('в ' . $seo_loc->name);
        $desc     = strtr(Settings::get('seo_geo_description_template'), [
            '{location}'      => $locative,
            '{location_name}' => $seo_loc->name,
        ]);
    } elseif ($seo_use instanceof WP_Term) {
        $desc = sprintf('Земельные участки %s в Калининградской области — актуальный каталог с ценами, границами на карте и проверенными документами.', $seo_use->name);
    } elseif (is_post_type_archive(Post_Types::CPT_LISTING)) {
        $cat_desc = Settings::get('seo_catalog_description');
        if ($cat_desc !== '') {
            $desc = $cat_desc;
        }
    }

    if (!rkk_has_external_seo_plugin()) {
        $canonical = class_exists(Seo_Router::class) ? Seo_Router::current_canonical_url() : '';
        if ($canonical !== '') {
            remove_action('wp_head', 'rel_canonical');
            echo '<link rel="canonical" href="' . esc_url($canonical) . '">' . "\n";
        }
        if (
            (is_post_type_archive(Post_Types::CPT_LISTING) || is_tax([Post_Types::TAX_LOCATION, Post_Types::TAX_LAND_USE]))
            && class_exists(Seo_Router::class)
            && Seo_Router::is_filtered_catalog_request()
        ) {
            echo '<meta name="robots" content="noindex, follow">' . "\n";
        }

        echo '<meta name="description" content="' . esc_attr($desc) . '">' . "\n";
        echo '<meta property="og:site_name" content="' . esc_attr($site_name) . '">' . "\n";
        echo '<meta property="og:locale" content="ru_RU">' . "\n";
        echo '<meta property="og:description" content="' . esc_attr($desc) . '">' . "\n";

        if (is_singular(Post_Types::CPT_LISTING)) {
            $lid = (int) get_the_ID();
            $img = Listing_Service::get_main_image_url($lid, 'large');
            echo '<meta property="og:type" content="product">' . "\n";
            echo '<meta property="og:title" content="' . esc_attr(Listing_Service::get_display_title($lid)) . '">' . "\n";
            echo '<meta property="og:image" content="' . esc_url($img) . '">' . "\n";
        } else {
            echo '<meta property="og:type" content="website">' . "\n";
            echo '<meta property="og:title" content="' . esc_attr(wp_get_document_title()) . '">' . "\n";
        }
    }

    // Schema.org JSON-LD: RealEstateAgent на главной
    if (is_front_page()) {
        $same_as = array_values(array_filter([
            Settings::get('org_vk_url'),
            Settings::get('org_telegram_url'),
            Settings::get('org_max_url'),
        ]));
        $org = [
            '@context'    => 'https://schema.org',
            '@type'       => 'RealEstateAgent',
            'name'        => $site_name,
            'url'         => home_url('/'),
            'description' => $desc,
            'telephone'   => Settings::get('site_phone'),
            'email'       => Settings::get('site_email'),
            'areaServed'  => ['@type' => 'State', 'name' => 'Калининградская область'],
            'address'     => [
                '@type'           => 'PostalAddress',
                'streetAddress'   => Settings::get('site_address'),
                'addressLocality' => 'Калининград',
                'addressRegion'   => 'Калининградская область',
                'addressCountry'  => 'RU',
            ],
        ];
        if (!empty($same_as)) {
            $org['sameAs'] = $same_as;
        }
        echo '<script type="application/ld+json">' . wp_json_encode($org, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . '</script>' . "\n";
    }

    // Schema.org JSON-LD: Product / Offer / AggregateOffer + BreadcrumbList на карточке объявления
    if (is_singular(Post_Types::CPT_LISTING)) {
        $lid       = (int) get_the_ID();
        $title_seo = Listing_Service::get_display_title($lid);
        $price_min = (int) get_post_meta($lid, '_rkk_price_min', true);
        $price_max = (int) get_post_meta($lid, '_rkk_price_max', true);
        $plots_cnt = max(1, (int) get_post_meta($lid, '_rkk_plots_count', true));

        $product = [
            '@context'    => 'https://schema.org',
            '@type'       => 'Product',
            'name'        => $title_seo,
            'description' => wp_strip_all_tags($desc),
            'image'       => Listing_Service::get_main_image_url($lid, 'large'),
            'url'         => get_permalink($lid),
        ];

        if ($price_min >= Listing_Service::MIN_SANE_PRICE) {
            if ($plots_cnt > 1 && $price_max > $price_min) {
                $product['offers'] = [
                    '@type'         => 'AggregateOffer',
                    'priceCurrency' => 'RUB',
                    'lowPrice'      => $price_min,
                    'highPrice'     => $price_max,
                    'offerCount'    => $plots_cnt,
                    'availability'  => 'https://schema.org/InStock',
                ];
            } else {
                $product['offers'] = [
                    '@type'         => 'Offer',
                    'priceCurrency' => 'RUB',
                    'price'         => $price_min,
                    'availability'  => 'https://schema.org/InStock',
                    'url'           => get_permalink($lid),
                ];
            }
        }
        echo '<script type="application/ld+json">' . wp_json_encode($product, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . '</script>' . "\n";

        // BreadcrumbList для карточки
        $loc    = Listing_Service::get_primary_location($lid);
        $crumbs = [
            ['@type' => 'ListItem', 'position' => 1, 'name' => 'Главная', 'item' => home_url('/')],
            ['@type' => 'ListItem', 'position' => 2, 'name' => 'Каталог участков', 'item' => home_url('/catalog/')],
        ];
        $pos = 3;
        if ($loc && !empty($loc['parent_name']) && !empty($loc['parent_url'])) {
            $crumbs[] = ['@type' => 'ListItem', 'position' => $pos++, 'name' => $loc['parent_name'], 'item' => $loc['parent_url']];
        }
        if ($loc && !is_wp_error($loc['url'])) {
            $crumbs[] = ['@type' => 'ListItem', 'position' => $pos++, 'name' => $loc['display_name'], 'item' => (string) $loc['url']];
        }
        $crumbs[] = ['@type' => 'ListItem', 'position' => $pos, 'name' => $title_seo, 'item' => get_permalink($lid)];
        echo '<script type="application/ld+json">' . wp_json_encode([
            '@context'        => 'https://schema.org',
            '@type'           => 'BreadcrumbList',
            'itemListElement' => $crumbs,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . '</script>' . "\n";
    } elseif (is_post_type_archive(Post_Types::CPT_LISTING) || is_tax([Post_Types::TAX_LOCATION, Post_Types::TAX_LAND_USE])) {
        $crumbs = [
            ['@type' => 'ListItem', 'position' => 1, 'name' => 'Главная', 'item' => home_url('/')],
            ['@type' => 'ListItem', 'position' => 2, 'name' => 'Каталог участков', 'item' => home_url('/catalog/')],
        ];
        $pos = 3;
        if ($seo_col !== null) {
            $crumbs[] = ['@type' => 'ListItem', 'position' => $pos, 'name' => $seo_col['short_label'], 'item' => Seo_Router::collection_url($seo_col['slug'])];
        } elseif ($seo_loc instanceof WP_Term) {
            $crumbs[] = ['@type' => 'ListItem', 'position' => $pos++, 'name' => $seo_loc->name, 'item' => Seo_Router::location_url($seo_loc)];
            if ($seo_use instanceof WP_Term) {
                $crumbs[] = ['@type' => 'ListItem', 'position' => $pos, 'name' => $seo_use->name, 'item' => Seo_Router::location_url($seo_loc, $seo_use)];
            }
        } elseif ($seo_use instanceof WP_Term) {
            $crumbs[] = ['@type' => 'ListItem', 'position' => $pos, 'name' => $seo_use->name, 'item' => Seo_Router::land_use_url($seo_use)];
        }
        echo '<script type="application/ld+json">' . wp_json_encode([
            '@context'        => 'https://schema.org',
            '@type'           => 'BreadcrumbList',
            'itemListElement' => $crumbs,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . '</script>' . "\n";
    }

    // Яндекс.Метрика (если указан ID в настройках)
    $ym_id = preg_replace('/\D+/', '', Settings::get('yandex_metrika_id'));
    if ($ym_id !== '') {
        ?>
        <script>(function(m,e,t,r,i,k,a){m[i]=m[i]||function(){(m[i].a=m[i].a||[]).push(arguments)};m[i].l=1*new Date();for(var j=0;j<document.scripts.length;j++){if(document.scripts[j].src===r){return;}}k=e.createElement(t),a=e.getElementsByTagName(t)[0],k.async=1,k.src=r,a.parentNode.insertBefore(k,a)})(window,document,"script","https://mc.yandex.ru/metrika/tag.js","ym");ym(<?php echo esc_js($ym_id); ?>,"init",{clickmap:true,trackLinks:true,accurateTrackBounce:true,webvisor:true});</script>
        <?php
    }
}, 5);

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
