<?php
/**
 * Каталог земельных участков (/catalog/, /catalog/{location}/, /catalog/{use}/, /catalog/{location}/{use}/ и SEO-подборки).
 */

use RkkLand\Listing_Service;
use RkkLand\Plot_Repository;
use RkkLand\Post_Types;
use RkkLand\Seo_Router;
use RkkLand\Settings;

get_header();

$seo_col    = class_exists(Seo_Router::class) ? Seo_Router::current_collection() : null;
$seo_loc    = class_exists(Seo_Router::class) ? Seo_Router::current_location() : null;
$seo_use    = class_exists(Seo_Router::class) ? Seo_Router::current_land_use() : null;
$tax_loc_id = $seo_loc instanceof WP_Term ? (int) $seo_loc->term_id : 0;
$tax_use_id = $seo_use instanceof WP_Term ? (int) $seo_use->term_id : 0;

$selected_locations = [];
if (!empty($_GET['locations'])) {
    $raw_locs           = is_array($_GET['locations']) ? $_GET['locations'] : explode(',', sanitize_text_field(wp_unslash($_GET['locations'])));
    $selected_locations = array_values(array_unique(array_filter(array_map('intval', $raw_locs))));
} elseif (isset($_GET['location_id']) && $_GET['location_id'] !== '') {
    $selected_locations = [(int) $_GET['location_id']];
} elseif ($tax_loc_id > 0) {
    $selected_locations = [$tax_loc_id];
}

$land_use_id = isset($_GET['land_use_id']) && $_GET['land_use_id'] !== '' ? (int) $_GET['land_use_id'] : $tax_use_id;
$near_sea    = (!empty($_GET['near_sea']) && $_GET['near_sea'] !== '0') || !empty($seo_col['near_sea']);
$price_min   = isset($_GET['price_min']) && $_GET['price_min'] !== '' ? (int) $_GET['price_min'] : ($seo_col['price_min'] ?? '');
$price_max   = isset($_GET['price_max']) && $_GET['price_max'] !== '' ? (int) $_GET['price_max'] : ($seo_col['price_max'] ?? '');
$sotki_min   = isset($_GET['sotki_min']) && $_GET['sotki_min'] !== '' ? (float) $_GET['sotki_min'] : (isset($seo_col['area_min']) ? $seo_col['area_min'] / 100.0 : '');
$sotki_max   = isset($_GET['sotki_max']) && $_GET['sotki_max'] !== '' ? (float) $_GET['sotki_max'] : (isset($seo_col['area_max']) ? $seo_col['area_max'] / 100.0 : '');
$sort        = isset($_GET['sort']) ? sanitize_text_field(wp_unslash($_GET['sort'])) : 'newest';
$page_num    = max(1, isset($_GET['pg']) ? (int) $_GET['pg'] : (int) (get_query_var('paged') ?: 1));

$query_params = [
    'location_id'  => count($selected_locations) === 1 ? $selected_locations[0] : null,
    'location_ids' => count($selected_locations) > 1 ? $selected_locations : null,
    'land_use_id'  => $land_use_id ?: null,
    'near_sea'     => $near_sea ? true : null,
    'price_min'    => $price_min,
    'price_max'    => $price_max,
    'area_min'     => $sotki_min !== '' ? $sotki_min * 100.0 : '',
    'area_max'     => $sotki_max !== '' ? $sotki_max * 100.0 : '',
    'sort'         => $sort,
    'page'         => $page_num,
    'size'         => 12,
];
if (empty($selected_locations) && !empty($seo_col['location_ids'])) {
    $query_params['location_ids'] = $seo_col['location_ids'];
}

$catalog           = Listing_Service::query_catalog($query_params);
$total_plots_match = Plot_Repository::count_matching_plots($query_params);

// Заголовок H1 и SEO-интро (с динамической сводкой для посадочных без ручного описания)
$h1        = Settings::get('seo_catalog_h1', 'Каталог земельных участков Калининградской области');
$seo_intro = '';
if ($seo_col !== null) {
    $h1 = (string) $seo_col['h1'];
    $st = Listing_Service::get_landing_stats([
        'near_sea'  => !empty($seo_col['near_sea']),
        'price_min' => $seo_col['price_min'] ?? '',
        'price_max' => $seo_col['price_max'] ?? '',
        'area_min'  => $seo_col['area_min'] ?? '',
        'area_max'  => $seo_col['area_max'] ?? '',
    ]);
    $intro_extra = '';
    if ($st['plots_count'] > 0 && !empty($st['min_price'])) {
        $intro_extra = sprintf(
            ' В подборке %s %s от %s%s.',
            number_format($st['plots_count'], 0, ',', ' '),
            function_exists('rkk_plural_plots') ? rkk_plural_plots($st['plots_count']) : 'участков',
            Listing_Service::format_price((int) $st['min_price']),
            $st['area_range'] !== '' ? (' (площадь ' . $st['area_range'] . ')') : ''
        );
    }
    $seo_intro = '<p>' . esc_html((string) $seo_col['intro'] . $intro_extra) . '</p>';
} elseif ($seo_loc instanceof WP_Term && $seo_use instanceof WP_Term) {
    $locative  = (string) get_term_meta($seo_loc->term_id, 'name_locative', true) ?: ('в ' . $seo_loc->name);
    $h1        = (function_exists('rkk_land_use_seo_phrase') ? rkk_land_use_seo_phrase($seo_use, true) : ('Земельные участки ' . $seo_use->name)) . ' ' . $locative;
    $st        = Listing_Service::get_landing_stats(['location_id' => (int) $seo_loc->term_id, 'land_use_id' => (int) $seo_use->term_id]);
    if ($st['plots_count'] > 0) {
        $pr_part   = !empty($st['min_price']) ? (' по цене от ' . Listing_Service::format_price((int) $st['min_price'])) : '';
        $ar_part   = $st['area_range'] !== '' ? (', площадью ' . $st['area_range']) : '';
        $seo_intro = '<p>' . esc_html(sprintf(
            'В каталоге %s %s категории %s %s%s%s. Каждый лот сопровождается кадастровым номером и точными границами на карте ЕГРН/НСПД.',
            number_format($st['plots_count'], 0, ',', ' '),
            function_exists('rkk_plural_plots') ? rkk_plural_plots($st['plots_count']) : 'участков',
            $seo_use->name,
            $locative,
            $pr_part,
            $ar_part
        )) . '</p>';
    }
} elseif ($seo_loc instanceof WP_Term) {
    $locative  = (string) get_term_meta($seo_loc->term_id, 'name_locative', true) ?: ('в ' . $seo_loc->name);
    $h1        = strtr(Settings::get('seo_geo_h1_template', 'Земельные участки {location}'), [
        '{location}'      => $locative,
        '{location_name}' => $seo_loc->name,
    ]);
    $seo_intro = trim((string) term_description($seo_loc->term_id, Post_Types::TAX_LOCATION));
    if ($seo_intro === '') {
        $st       = Listing_Service::get_landing_stats(['location_id' => (int) $seo_loc->term_id]);
        $loc_type = (string) get_term_meta($seo_loc->term_id, 'location_type', true);
        if ($st['plots_count'] > 0) {
            $pr_part    = !empty($st['min_price']) ? (' по цене от ' . Listing_Service::format_price((int) $st['min_price'])) : '';
            $sotka_part = !empty($st['min_per_sotka']) ? (' (от ' . number_format((int) $st['min_per_sotka'], 0, ',', ' ') . ' ₽/сот.)') : '';
            $ar_part    = $st['area_range'] !== '' ? (' Площадь участков — ' . $st['area_range'] . '.') : '';
            $uses_part  = !empty($st['land_uses']) ? (' Доступные назначения: ' . implode(', ', $st['land_uses']) . '.') : '';
            if ($loc_type === 'settlement' && $seo_loc->parent > 0) {
                $p_term    = get_term($seo_loc->parent, Post_Types::TAX_LOCATION);
                $p_label   = ($p_term instanceof WP_Term && get_term_meta($p_term->term_id, 'location_type', true) !== 'region') ? (' (' . $p_term->name . ')') : '';
                $seo_intro = '<p>' . esc_html(sprintf(
                    'Актуальная база из %s %s %s%s%s%s.%s Вы можете сравнить стоимость сотки, посмотреть точное расположение границ на карте и оставить заявку на показ или проверку документов.',
                    number_format($st['plots_count'], 0, ',', ' '),
                    function_exists('rkk_plural_plots') ? rkk_plural_plots($st['plots_count']) : 'участков',
                    $locative,
                    $p_label,
                    $pr_part,
                    $sotka_part,
                    $ar_part
                )) . '</p>';
            } else {
                $seo_intro = '<p>' . esc_html(sprintf(
                    'В разделе представлено %s %s %s%s%s.%s%s Все объекты размещены на интерактивной карте с точными границами по данным ЕГРН/НСПД.',
                    number_format($st['plots_count'], 0, ',', ' '),
                    function_exists('rkk_plural_plots') ? rkk_plural_plots($st['plots_count']) : 'участков',
                    $locative,
                    $pr_part,
                    $sotka_part,
                    $ar_part,
                    $uses_part
                )) . '</p>';
            }
        }
    }
} elseif ($seo_use instanceof WP_Term) {
    $h1        = (function_exists('rkk_land_use_seo_phrase') ? rkk_land_use_seo_phrase($seo_use, true) : ('Земельные участки ' . $seo_use->name)) . ' в Калининградской области';
    $seo_intro = trim((string) term_description($seo_use->term_id, Post_Types::TAX_LAND_USE));
    if ($seo_intro === '') {
        $st = Listing_Service::get_landing_stats(['land_use_id' => (int) $seo_use->term_id]);
        if ($st['plots_count'] > 0) {
            $pr_part   = !empty($st['min_price']) ? (' по цене от ' . Listing_Service::format_price((int) $st['min_price'])) : '';
            $ar_part   = $st['area_range'] !== '' ? (' Площадь — ' . $st['area_range'] . '.') : '';
            $seo_intro = '<p>' . esc_html(sprintf(
                'В каталоге %s %s категории %s в Калининграде и области%s.%s Точные границы ЕГРН/НСПД на карте и проверенные документы.',
                number_format($st['plots_count'], 0, ',', ' '),
                function_exists('rkk_plural_plots') ? rkk_plural_plots($st['plots_count']) : 'участков',
                $seo_use->name,
                $pr_part,
                $ar_part
            )) . '</p>';
        }
    }
}

$locations = rkk_get_location_options();
$land_uses = rkk_get_active_land_uses();

// Перелинковка: дочерние посёлки (на странице района) ИЛИ соседние посёлки того же района (на странице посёлка)
$child_locations    = [];
$sibling_locations  = [];
$parent_district    = null;
if ($seo_loc instanceof WP_Term) {
    $loc_plot_counts = Listing_Service::get_active_plot_counts_by_location();
    $kids            = get_terms([
        'taxonomy'   => Post_Types::TAX_LOCATION,
        'parent'     => $seo_loc->term_id,
        'hide_empty' => true,
    ]);
    if (!is_wp_error($kids) && !empty($kids)) {
        foreach ($kids as $kid) {
            $cnt = $loc_plot_counts[(int) $kid->term_id] ?? 0;
            if ($cnt > 0) {
                $child_locations[] = [
                    'term'  => $kid,
                    'count' => $cnt,
                ];
            }
        }
        usort($child_locations, static fn ($a, $b) => $b['count'] <=> $a['count']);
        $child_locations = array_slice($child_locations, 0, 16);
    } elseif ($seo_loc->parent > 0 && get_term_meta($seo_loc->term_id, 'location_type', true) === 'settlement') {
        $p_term = get_term($seo_loc->parent, Post_Types::TAX_LOCATION);
        if ($p_term instanceof WP_Term && get_term_meta($p_term->term_id, 'location_type', true) !== 'region') {
            $parent_district = $p_term;
            $sibs            = get_terms([
                'taxonomy'   => Post_Types::TAX_LOCATION,
                'parent'     => $p_term->term_id,
                'hide_empty' => true,
            ]);
            if (!is_wp_error($sibs) && !empty($sibs)) {
                foreach ($sibs as $sib) {
                    if ((int) $sib->term_id === (int) $seo_loc->term_id) {
                        continue;
                    }
                    $cnt = $loc_plot_counts[(int) $sib->term_id] ?? 0;
                    if ($cnt > 0) {
                        $sibling_locations[] = [
                            'term'  => $sib,
                            'count' => $cnt,
                        ];
                    }
                }
                usort($sibling_locations, static fn ($a, $b) => $b['count'] <=> $a['count']);
                $sibling_locations = array_slice($sibling_locations, 0, 12);
            }
        }
    }
}
?>

<?php
$breadcrumbs = function_exists('rkk_get_catalog_breadcrumbs') ? rkk_get_catalog_breadcrumbs() : [];
if (function_exists('rkk_render_catalog_collection_jsonld')) {
    rkk_render_catalog_collection_jsonld($h1, (string) $seo_intro, $catalog['items'] ?? []);
}
?>

<main class="container mx-auto px-4 py-8">
    <!-- Хлебные крошки (100% синхронизированы с JSON-LD BreadcrumbList) -->
    <nav class="mb-3 flex flex-wrap items-center gap-2 text-sm text-muted-foreground" aria-label="Хлебные крошки">
        <?php
        $last_idx = count($breadcrumbs) - 1;
        foreach ($breadcrumbs as $idx => $crumb) :
            if ($idx > 0) : ?>
                <span>/</span>
            <?php endif;
            if ($idx === $last_idx) : ?>
                <span class="text-foreground"><?php echo esc_html($crumb['name']); ?></span>
            <?php else : ?>
                <a href="<?php echo esc_url($crumb['url']); ?>" class="hover:text-primary"><?php echo esc_html($crumb['name']); ?></a>
            <?php endif;
        endforeach;
        ?>
    </nav>

    <div class="mb-5">
        <h1 class="text-3xl md:text-4xl font-bold"><?php echo esc_html($h1); ?></h1>
        <?php if ($seo_intro) : ?>
            <div class="mt-2 text-muted-foreground text-sm md:text-base max-w-4xl"><?php echo wp_kses_post(str_replace('..', '.', $seo_intro)); ?></div>
        <?php endif; ?>
    </div>

    <!-- Быстрые SEO-подборки и перелинковка дочерних посёлков -->
    <div class="mb-6 flex flex-wrap gap-2">
        <?php foreach (Seo_Router::collections() as $col) : ?>
            <?php $active = ($seo_col && $seo_col['slug'] === $col['slug']); ?>
            <a href="<?php echo esc_url(Seo_Router::collection_url($col['slug'])); ?>"
               class="rounded-full border px-3 py-1 text-xs font-semibold transition <?php echo $active ? 'bg-primary text-primary-foreground border-primary' : 'bg-card hover:border-primary hover:text-primary'; ?>">
                <?php echo esc_html($col['short_label']); ?>
            </a>
        <?php endforeach; ?>
        <?php foreach ($land_uses as $u) : ?>
            <?php
            $u_term = get_term($u['id'], Post_Types::TAX_LAND_USE);
            if ($u_term instanceof WP_Term) :
                $href   = ($seo_loc instanceof WP_Term) ? Seo_Router::location_url($seo_loc, $u_term) : Seo_Router::land_use_url($u_term);
                $active = ($seo_use instanceof WP_Term && $seo_use->term_id === $u_term->term_id);
                ?>
                <a href="<?php echo esc_url($href); ?>"
                   class="rounded-full border px-3 py-1 text-xs font-semibold transition <?php echo $active ? 'bg-primary text-primary-foreground border-primary' : 'bg-accent/70 text-accent-foreground border-transparent hover:border-primary'; ?>">
                    <?php echo esc_html($u['name']); ?>
                </a>
            <?php endif; ?>
        <?php endforeach; ?>
    </div>

    <?php if (!empty($child_locations)) : ?>
        <div class="mb-6 rounded-xl border bg-card p-4">
            <div class="text-xs font-semibold uppercase tracking-wide text-muted-foreground mb-2">Населённые пункты (<?php echo esc_html($seo_loc->name); ?>):</div>
            <div class="flex flex-wrap gap-1.5">
                <?php foreach ($child_locations as $kid_item) : ?>
                    <a href="<?php echo esc_url(Seo_Router::location_url($kid_item['term'])); ?>"
                       class="rounded-lg border bg-background px-2.5 py-1 text-xs font-medium hover:border-primary hover:text-primary">
                        <?php echo esc_html($kid_item['term']->name); ?> <span class="text-muted-foreground">(<?php echo esc_html((string) $kid_item['count']); ?>)</span>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>
    <?php elseif ($parent_district instanceof WP_Term && !empty($sibling_locations)) : ?>
        <div class="mb-6 rounded-xl border bg-card p-4">
            <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
                <div class="text-xs font-semibold uppercase tracking-wide text-muted-foreground">Другие населённые пункты (<?php echo esc_html($parent_district->name); ?>):</div>
                <a href="<?php echo esc_url(Seo_Router::location_url($parent_district)); ?>" class="text-xs font-semibold text-primary hover:underline">
                    Все участки: <?php echo esc_html($parent_district->name); ?> →
                </a>
            </div>
            <div class="flex flex-wrap gap-1.5">
                <?php foreach ($sibling_locations as $sib_item) : ?>
                    <a href="<?php echo esc_url(Seo_Router::location_url($sib_item['term'])); ?>"
                       class="rounded-lg border bg-background px-2.5 py-1 text-xs font-medium hover:border-primary hover:text-primary">
                        <?php echo esc_html($sib_item['term']->name); ?> <span class="text-muted-foreground">(<?php echo esc_html((string) $sib_item['count']); ?>)</span>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>

    <!-- Панель фильтров -->
    <form id="rkk-catalog-filters" method="get" action="<?php echo esc_url(rkk_catalog_url()); ?>"
          class="mb-8 rounded-2xl border bg-card p-5 shadow-xs grid gap-4 sm:grid-cols-2 lg:grid-cols-6 items-end">
        <?php if ($near_sea) : ?>
            <input type="hidden" name="near_sea" value="1">
        <?php endif; ?>
        <div class="lg:col-span-2">
            <label class="block text-xs font-semibold text-muted-foreground mb-1">Локации (можно несколько)</label>
            <?php get_template_part('template-parts/location', 'picker', ['selected_ids' => $selected_locations, 'placeholder' => 'Вся Калининградская область']); ?>
        </div>
        <div>
            <label class="block text-xs font-semibold text-muted-foreground mb-1">ВРИ</label>
            <select name="land_use_id" class="w-full rounded-lg border bg-background px-3 py-2 text-sm">
                <option value="">Любое</option>
                <?php foreach ($land_uses as $u) : ?>
                    <option value="<?php echo esc_attr((string) $u['id']); ?>" <?php selected($land_use_id, (int) $u['id']); ?>>
                        <?php echo esc_html($u['name'] . ' (' . number_format($u['count'], 0, ',', ' ') . ')'); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label class="block text-xs font-semibold text-muted-foreground mb-1">Цена (₽)</label>
            <div class="grid grid-cols-2 gap-1.5">
                <input type="number" name="price_min" value="<?php echo esc_attr((string) $price_min); ?>" placeholder="От" class="w-full rounded-lg border bg-background px-2.5 py-2 text-sm">
                <input type="number" name="price_max" value="<?php echo esc_attr((string) $price_max); ?>" placeholder="До" class="w-full rounded-lg border bg-background px-2.5 py-2 text-sm">
            </div>
        </div>
        <div>
            <label class="block text-xs font-semibold text-muted-foreground mb-1">Площадь (сот.)</label>
            <div class="grid grid-cols-2 gap-1.5">
                <input type="number" step="0.5" name="sotki_min" value="<?php echo esc_attr((string) $sotki_min); ?>" placeholder="От" class="w-full rounded-lg border bg-background px-2.5 py-2 text-sm">
                <input type="number" step="0.5" name="sotki_max" value="<?php echo esc_attr((string) $sotki_max); ?>" placeholder="До" class="w-full rounded-lg border bg-background px-2.5 py-2 text-sm">
            </div>
        </div>
        <div class="flex gap-2">
            <button type="submit" class="flex-1 rounded-lg bg-primary px-4 py-2 text-sm font-semibold text-primary-foreground hover:opacity-90 transition cursor-pointer">
                Найти
            </button>
            <a href="<?php echo esc_url(rkk_catalog_url()); ?>" class="rounded-lg border px-3 py-2 text-sm hover:bg-muted transition" title="Сбросить">✕</a>
        </div>
    </form>

    <!-- Счётчик и сортировка -->
    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <p class="text-sm text-muted-foreground">
            Найдено участков: <strong class="text-foreground"><?php echo esc_html(number_format($total_plots_match, 0, ',', ' ')); ?></strong>
        </p>
        <div class="flex items-center gap-3">
            <?php
            $map_locations = !empty($selected_locations) ? $selected_locations : (!empty($seo_col['location_ids']) ? $seo_col['location_ids'] : []);
            $map_query     = array_filter([
                'locations'   => !empty($map_locations) ? implode(',', array_map('intval', $map_locations)) : '',
                'land_use_id' => $land_use_id ?: '',
                'near_sea'    => $near_sea ? '1' : '',
                'price_min'   => $price_min,
                'price_max'   => $price_max,
                'sotki_min'   => $sotki_min,
                'sotki_max'   => $sotki_max,
            ], static fn ($v) => $v !== '' && $v !== null);
            $map_url = !empty($map_query) ? add_query_arg($map_query, home_url('/map/')) : home_url('/map/');
            ?>
            <a href="<?php echo esc_url($map_url); ?>"
               id="rkk-catalog-to-map"
               data-base-url="<?php echo esc_url(home_url('/map/')); ?>"
               class="rounded-lg border px-3.5 py-1.5 text-sm font-medium hover:bg-muted transition">
                🗺️ На карте
            </a>
            <form method="get" class="flex items-center gap-2">
                <?php foreach (['locations', 'location_id', 'land_use_id', 'near_sea', 'price_min', 'price_max', 'sotki_min', 'sotki_max'] as $k) : ?>
                    <?php if (isset($_GET[$k]) && $_GET[$k] !== '') : ?>
                        <input type="hidden" name="<?php echo esc_attr($k); ?>" value="<?php echo esc_attr(sanitize_text_field(wp_unslash($_GET[$k]))); ?>">
                    <?php endif; ?>
                <?php endforeach; ?>
                <select name="sort" onchange="this.form.submit()" class="rounded-lg border bg-background px-3 py-1.5 text-sm">
                    <option value="newest" <?php selected($sort, 'newest'); ?>>Сначала новые</option>
                    <option value="price_asc" <?php selected($sort, 'price_asc'); ?>>Сначала дешевле</option>
                    <option value="price_desc" <?php selected($sort, 'price_desc'); ?>>Сначала дороже</option>
                </select>
            </form>
        </div>
    </div>

    <!-- Сетка карточек -->
    <?php if (!empty($catalog['items'])) : ?>
        <div class="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
            <?php foreach ($catalog['items'] as $card) : ?>
                <?php get_template_part('template-parts/listing', 'card', ['card' => $card]); ?>
            <?php endforeach; ?>
        </div>

        <!-- Компактная пагинация с окном страниц (ЧПУ /page/N/ для чистых разделов и ?pg=N для GET-фильтров) -->
        <?php if ($catalog['pages'] > 1) : ?>
            <?php
            $is_filtered = class_exists(Seo_Router::class) && Seo_Router::is_filtered_request();
            $base_clean  = class_exists(Seo_Router::class) ? Seo_Router::current_canonical_url() : rkk_catalog_url();
            $make_page_url = static function (int $num) use ($is_filtered, $base_clean): string {
                if (!$is_filtered && $base_clean !== '') {
                    return $num <= 1 ? $base_clean : trailingslashit($base_clean) . 'page/' . $num . '/';
                }
                return $num <= 1
                    ? remove_query_arg(['pg', 'p'])
                    : add_query_arg('pg', $num, remove_query_arg(['p']));
            };
            ?>
            <nav class="mt-10 flex flex-wrap justify-center gap-2" aria-label="Пагинация">
                <?php
                $start = max(1, $page_num - 3);
                $end   = min($catalog['pages'], $page_num + 3);
                if ($page_num > 1) : ?>
                    <a href="<?php echo esc_url($make_page_url($page_num - 1)); ?>" rel="prev" class="inline-flex h-10 px-3 items-center justify-center rounded-lg border text-sm font-semibold hover:bg-muted">← Назад</a>
                <?php endif;
                for ($i = $start; $i <= $end; $i++) : ?>
                    <a href="<?php echo esc_url($make_page_url($i)); ?>"
                       <?php echo $i === $page_num ? 'aria-current="page"' : ''; ?>
                       class="inline-flex h-10 w-10 items-center justify-center rounded-lg border text-sm font-semibold <?php echo $i === $page_num ? 'bg-primary text-primary-foreground border-primary' : 'hover:bg-muted'; ?>">
                        <?php echo esc_html((string) $i); ?>
                    </a>
                <?php endfor;
                if ($page_num < $catalog['pages']) : ?>
                    <a href="<?php echo esc_url($make_page_url($page_num + 1)); ?>" rel="next" class="inline-flex h-10 px-3 items-center justify-center rounded-lg border text-sm font-semibold hover:bg-muted">Вперёд →</a>
                <?php endif; ?>
            </nav>
        <?php endif; ?>
    <?php else : ?>
        <div class="rounded-2xl border border-dashed bg-muted/30 p-12 text-center space-y-3">
            <p class="text-lg font-semibold">По выбранным параметрам участки не найдены</p>
            <p class="text-sm text-muted-foreground">Попробуйте изменить фильтры или оставьте заявку — мы подберём участок под ваш запрос.</p>
            <div class="pt-2 flex justify-center gap-3">
                <a href="<?php echo esc_url(rkk_catalog_url()); ?>" class="rounded-lg border px-4 py-2 text-sm font-medium hover:bg-muted">Сбросить фильтры</a>
                <button type="button" data-open-callback class="rounded-lg bg-primary px-4 py-2 text-sm font-semibold text-primary-foreground cursor-pointer">Подберите мне участок</button>
            </div>
        </div>
    <?php endif; ?>
</main>

<?php
get_footer();
