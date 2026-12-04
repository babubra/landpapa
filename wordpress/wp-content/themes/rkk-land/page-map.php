<?php
/**
 * Template Name: Карта участков
 * Полноэкранная интерактивная карта (/map/) с фильтрами, кластеризацией и превью-карточкой.
 */

use RkkLand\Post_Types;

get_header();

$locations = rkk_get_location_options();
$land_uses = get_terms(['taxonomy' => Post_Types::TAX_LAND_USE, 'hide_empty' => false]);
if (is_wp_error($land_uses)) {
    $land_uses = [];
}
?>

<main class="container mx-auto max-w-7xl px-4 py-6">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl md:text-3xl font-bold">Карта земельных участков</h1>
            <p class="text-sm text-muted-foreground" id="rkk-map-counter">Загрузка участков...</p>
        </div>
        <a href="<?php echo esc_url(rkk_catalog_url()); ?>" class="rounded-lg border px-4 py-2 text-sm font-medium hover:bg-muted transition">
            📋 Смотреть списком
        </a>
    </div>

    <!-- Фильтры карты -->
    <form id="rkk-map-filters" class="mb-4 rounded-xl border bg-card p-4 shadow-xs grid gap-3 sm:grid-cols-2 lg:grid-cols-6 items-end">
        <div class="lg:col-span-2">
            <label class="block text-xs font-semibold text-muted-foreground mb-1">Локация</label>
            <select name="location_id" class="w-full rounded-lg border bg-background px-3 py-2 text-sm">
                <option value="">Вся область</option>
                <?php foreach ($locations as $loc) : ?>
                    <option value="<?php echo esc_attr((string) $loc['id']); ?>">
                        <?php echo esc_html(str_repeat('— ', $loc['depth']) . $loc['name']); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label class="block text-xs font-semibold text-muted-foreground mb-1">ВРИ</label>
            <select name="land_use_id" class="w-full rounded-lg border bg-background px-3 py-2 text-sm">
                <option value="">Любое</option>
                <?php foreach ($land_uses as $u) : ?>
                    <option value="<?php echo esc_attr((string) $u->term_id); ?>"><?php echo esc_html($u->name); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label class="block text-xs font-semibold text-muted-foreground mb-1">Цена (₽)</label>
            <div class="grid grid-cols-2 gap-1.5">
                <input type="number" name="price_min" placeholder="От" class="w-full rounded-lg border bg-background px-2 py-2 text-sm">
                <input type="number" name="price_max" placeholder="До" class="w-full rounded-lg border bg-background px-2 py-2 text-sm">
            </div>
        </div>
        <div>
            <label class="block text-xs font-semibold text-muted-foreground mb-1">Площадь (сот.)</label>
            <div class="grid grid-cols-2 gap-1.5">
                <input type="number" step="0.5" name="sotki_min" placeholder="От" class="w-full rounded-lg border bg-background px-2 py-2 text-sm">
                <input type="number" step="0.5" name="sotki_max" placeholder="До" class="w-full rounded-lg border bg-background px-2 py-2 text-sm">
            </div>
        </div>
        <div class="flex gap-2">
            <button type="submit" class="flex-1 rounded-lg bg-primary px-4 py-2 text-sm font-semibold text-primary-foreground cursor-pointer">Применить</button>
            <button type="reset" class="rounded-lg border px-3 py-2 text-sm hover:bg-muted cursor-pointer" title="Сбросить">✕</button>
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
