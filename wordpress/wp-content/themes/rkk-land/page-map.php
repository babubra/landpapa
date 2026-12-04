<?php
/**
 * Template Name: Карта участков
 * Полноэкранная интерактивная карта (/map/) с фильтрами, кластеризацией и превью-карточкой.
 */

use RkkLand\Post_Types;

get_header();

$locations = rkk_get_location_options();
$land_uses = rkk_get_active_land_uses();

// Читаем переданные фильтры из URL (например, при переходе из каталога «На карте»)
$selected_locations = [];
if (!empty($_GET['locations'])) {
    $raw_locs           = is_array($_GET['locations']) ? $_GET['locations'] : explode(',', sanitize_text_field(wp_unslash($_GET['locations'])));
    $selected_locations = array_values(array_unique(array_filter(array_map('intval', $raw_locs))));
} elseif (isset($_GET['location_id']) && $_GET['location_id'] !== '') {
    $selected_locations = [(int) $_GET['location_id']];
}

$land_use_id = isset($_GET['land_use_id']) && $_GET['land_use_id'] !== '' ? (int) $_GET['land_use_id'] : 0;
$near_sea    = !empty($_GET['near_sea']) && $_GET['near_sea'] !== '0';
$price_min   = isset($_GET['price_min']) && $_GET['price_min'] !== '' ? (int) $_GET['price_min'] : '';
$price_max   = isset($_GET['price_max']) && $_GET['price_max'] !== '' ? (int) $_GET['price_max'] : '';
$sotki_min   = isset($_GET['sotki_min']) && $_GET['sotki_min'] !== '' ? (float) $_GET['sotki_min'] : '';
$sotki_max   = isset($_GET['sotki_max']) && $_GET['sotki_max'] !== '' ? (float) $_GET['sotki_max'] : '';

$catalog_query = array_filter([
    'locations'   => !empty($selected_locations) ? implode(',', $selected_locations) : '',
    'land_use_id' => $land_use_id ?: '',
    'near_sea'    => $near_sea ? '1' : '',
    'price_min'   => $price_min,
    'price_max'   => $price_max,
    'sotki_min'   => $sotki_min,
    'sotki_max'   => $sotki_max,
], static fn ($v) => $v !== '' && $v !== null);
$catalog_back_url = !empty($catalog_query) ? add_query_arg($catalog_query, rkk_catalog_url()) : rkk_catalog_url();
?>

<main class="container mx-auto px-4 py-6">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl md:text-3xl font-bold">Карта земельных участков</h1>
            <p class="text-sm text-muted-foreground" id="rkk-map-counter">Загрузка участков...</p>
        </div>
        <a href="<?php echo esc_url($catalog_back_url); ?>"
           id="rkk-map-to-catalog"
           data-base-url="<?php echo esc_url(rkk_catalog_url()); ?>"
           class="rounded-lg border px-4 py-2 text-sm font-medium hover:bg-muted transition">
            📋 Смотреть списком
        </a>
    </div>

    <!-- Фильтры карты -->
    <form id="rkk-map-filters" class="mb-4 rounded-xl border bg-card p-4 shadow-xs grid gap-3 sm:grid-cols-2 lg:grid-cols-6 items-end">
        <div class="lg:col-span-2">
            <label class="block text-xs font-semibold text-muted-foreground mb-1">Локации (можно несколько)</label>
            <?php get_template_part('template-parts/location', 'picker', ['selected_ids' => $selected_locations, 'placeholder' => 'Вся область']); ?>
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
                <input type="number" name="price_min" value="<?php echo esc_attr((string) $price_min); ?>" placeholder="От" class="w-full rounded-lg border bg-background px-2 py-2 text-sm">
                <input type="number" name="price_max" value="<?php echo esc_attr((string) $price_max); ?>" placeholder="До" class="w-full rounded-lg border bg-background px-2 py-2 text-sm">
            </div>
        </div>
        <div>
            <label class="block text-xs font-semibold text-muted-foreground mb-1">Площадь (сот.)</label>
            <div class="grid grid-cols-2 gap-1.5">
                <input type="number" step="0.5" name="sotki_min" value="<?php echo esc_attr((string) $sotki_min); ?>" placeholder="От" class="w-full rounded-lg border bg-background px-2 py-2 text-sm">
                <input type="number" step="0.5" name="sotki_max" value="<?php echo esc_attr((string) $sotki_max); ?>" placeholder="До" class="w-full rounded-lg border bg-background px-2 py-2 text-sm">
            </div>
        </div>
        <div class="flex gap-2">
            <button type="submit" class="flex-1 rounded-lg bg-primary px-4 py-2 text-sm font-semibold text-primary-foreground cursor-pointer">Применить</button>
            <button type="reset" class="rounded-lg border px-3 py-2 text-sm hover:bg-muted cursor-pointer" title="Сбросить">✕</button>
        </div>
        <div class="sm:col-span-2 lg:col-span-6 flex items-center pt-1">
            <label class="inline-flex items-center gap-2 text-sm font-medium cursor-pointer select-none">
                <input type="checkbox" name="near_sea" value="1" <?php checked($near_sea); ?> class="h-4 w-4 rounded border text-primary">
                <span>🌊 Только у моря (до 6 км от побережья)</span>
            </label>
        </div>
    </form>

    <!-- Карта + превью-карточка снизу -->
    <div class="relative rounded-2xl border overflow-hidden shadow-sm">
        <div id="rkk-public-map" class="h-[72vh] min-h-[500px] w-full"></div>

        <!-- Превью выбранного объявления -->
        <div id="rkk-map-preview" class="hidden absolute bottom-4 left-4 right-4 md:left-auto md:w-96 z-20 rounded-xl border bg-card p-4 shadow-2xl">
            <button type="button" id="rkk-map-preview-close" class="absolute top-2 right-2 h-7 w-7 rounded-full hover:bg-muted text-lg leading-none cursor-pointer">&times;</button>
            <div class="flex gap-3">
                <img id="rkk-mp-img" src="" alt="" class="h-20 w-24 shrink-0 rounded-lg object-cover bg-muted">
                <div class="min-w-0 flex-1 pr-5">
                    <h3 id="rkk-mp-title" class="font-bold text-sm line-clamp-2"></h3>
                    <p id="rkk-mp-meta" class="text-xs text-muted-foreground mt-1"></p>
                    <p id="rkk-mp-price" class="text-base font-bold text-primary mt-1"></p>
                </div>
            </div>
            <a id="rkk-mp-link" href="#" class="mt-3 block w-full rounded-lg bg-primary py-2 text-center text-sm font-semibold text-primary-foreground hover:opacity-90">
                Открыть объявление
            </a>
        </div>
    </div>
</main>

<?php
get_footer();
