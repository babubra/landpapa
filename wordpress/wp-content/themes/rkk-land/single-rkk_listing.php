<?php
/**
 * Детальная страница объявления (/listing/{slug}/).
 * Уникальный SEO H1, галерея с клавиатурой, карта полигонов Leaflet, цена за сотку, ипотечный калькулятор и похожие участки рядом.
 */

use RkkLand\Listing_Service;
use RkkLand\Plot_Repository;
use RkkLand\Settings;

get_header();

while (have_posts()) :
    the_post();
    $listing_id    = (int) get_the_ID();
    $display_title = Listing_Service::get_display_title($listing_id);
    $loc           = Listing_Service::get_primary_location($listing_id);
    $plots         = Plot_Repository::get_by_listing($listing_id, ['active', 'reserved'], false);
    $price_min_raw = (int) get_post_meta($listing_id, '_rkk_price_min', true);
    $sotka_label   = Listing_Service::format_price_per_sotka($listing_id);

    $gallery_ids = Listing_Service::get_gallery_ids($listing_id);
    $gallery     = [];
    foreach ($gallery_ids as $gid) {
        $full  = wp_get_attachment_image_url($gid, 'large');
        $thumb = wp_get_attachment_image_url($gid, 'thumbnail') ?: $full;
        if ($full) {
            $gallery[] = ['url' => $full, 'thumb' => $thumb];
        }
    }
    if (empty($gallery)) {
        $ph        = Listing_Service::get_main_image_url($listing_id, 'large');
        $gallery[] = ['url' => $ph, 'thumb' => $ph];
    }

    $realtor      = Listing_Service::get_realtor($listing_id);
    $phone        = ($realtor && !empty($realtor['phone'])) ? $realtor['phone'] : Settings::get('site_phone', '+7 (4012) 12-34-56');
    $phone_href   = 'tel:' . preg_replace('/[^\d+]/', '', $phone);
    $contact_name = $realtor ? $realtor['name'] : Settings::get('site_name', 'РКК Земля');

    $map_plots = [];
    foreach ($plots as $p) {
        if ($p['has_geometry'] || ($p['latitude'] !== null && $p['longitude'] !== null)) {
            $map_plots[] = [
                'id'        => $p['id'],
                'cadastral' => $p['cadastral_number'],
                'area'      => $p['area'],
                'price'     => $p['price_public'],
                'status'    => $p['status'],
                'lat'       => $p['latitude'],
                'lon'       => $p['longitude'],
                'polygon'   => $p['polygon_coords'],
            ];
        }
    }

    $similar        = Listing_Service::get_similar_listings($listing_id, 4);
    $map_first_mode = !empty($map_plots) && count($gallery) <= 1;
    ?>
    <main class="container mx-auto max-w-7xl px-4 py-8">
        <!-- Хлебные крошки (с полной иерархией Район -> Посёлок) -->
        <nav class="mb-4 flex flex-wrap items-center gap-2 text-sm text-muted-foreground" aria-label="Хлебные крошки">
            <a href="<?php echo esc_url(home_url('/')); ?>" class="hover:text-primary">Главная</a>
            <span>/</span>
            <a href="<?php echo esc_url(rkk_catalog_url()); ?>" class="hover:text-primary">Каталог</a>
            <?php if ($loc && !empty($loc['parent_name']) && !empty($loc['parent_url'])) : ?>
                <span>/</span>
                <a href="<?php echo esc_url($loc['parent_url']); ?>" class="hover:text-primary"><?php echo esc_html($loc['parent_name']); ?></a>
            <?php endif; ?>
            <?php if ($loc && !is_wp_error($loc['url'])) : ?>
                <span>/</span>
                <a href="<?php echo esc_url($loc['url']); ?>" class="hover:text-primary"><?php echo esc_html($loc['display_name']); ?></a>
            <?php endif; ?>
            <span>/</span>
            <span class="text-foreground"><?php echo esc_html($display_title); ?></span>
        </nav>

        <h1 class="text-2xl md:text-4xl font-bold mb-2"><?php echo esc_html($display_title); ?></h1>
        <?php if ($loc) : ?>
            <p class="text-muted-foreground mb-6 flex items-center gap-1.5">
                <svg class="h-4 w-4 text-primary" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/></svg>
                <span><?php echo esc_html($loc['full_label']); ?></span>
            </p>
        <?php endif; ?>

        <div class="grid gap-8 lg:grid-cols-3">
            <!-- Левая колонка (2/3) -->
            <div class="lg:col-span-2 space-y-8">
                <?php if ($map_first_mode) : ?>
                    <!-- Чистая интерактивная карта полигонов (без дублирующей вкладки «Схема / Фото») -->
                    <section class="rounded-2xl border bg-card overflow-hidden shadow-xs">
                        <div class="flex flex-wrap items-center justify-between gap-3 border-b bg-muted/40 px-5 py-3">
                            <div class="flex items-center gap-2 text-sm font-bold">
                                <span>🗺️ Расположение и границы на карте</span>
                            </div>
                            <div class="flex items-center gap-3 text-xs text-muted-foreground">
                                <span class="flex items-center gap-1"><span class="inline-block h-2.5 w-2.5 rounded-full bg-green-500"></span> В продаже</span>
                                <span class="flex items-center gap-1"><span class="inline-block h-2.5 w-2.5 rounded-full bg-orange-500"></span> Бронь</span>
                            </div>
                        </div>
                        <div id="rkk-listing-map" class="h-[460px] w-full"
                             data-plots="<?php echo esc_attr(wp_json_encode($map_plots)); ?>"></div>
                    </section>
                <?php else : ?>
                    <!-- Полноценная галерея (когда загружено 2+ реальных фото) -->
                    <section class="rounded-2xl border bg-card overflow-hidden shadow-xs" id="rkk-gallery"
                             data-images="<?php echo esc_attr(wp_json_encode($gallery)); ?>">
                        <div class="relative aspect-[16/10] bg-slate-900">
                            <img id="rkk-gallery-main" src="<?php echo esc_url($gallery[0]['url']); ?>" alt="<?php echo esc_attr($display_title); ?>"
                                 class="h-full w-full object-cover">
                            <?php if (count($gallery) > 1) : ?>
                                <button type="button" id="rkk-gallery-prev" aria-label="Предыдущее фото"
                                        class="absolute left-3 top-1/2 -translate-y-1/2 h-10 w-10 rounded-full bg-black/60 text-white hover:bg-black/80 flex items-center justify-center cursor-pointer">‹</button>
                                <button type="button" id="rkk-gallery-next" aria-label="Следующее фото"
                                        class="absolute right-3 top-1/2 -translate-y-1/2 h-10 w-10 rounded-full bg-black/60 text-white hover:bg-black/80 flex items-center justify-center cursor-pointer">›</button>
                                <span id="rkk-gallery-counter" class="absolute bottom-3 right-3 rounded-full bg-black/70 px-3 py-1 text-xs font-semibold text-white">
                                    1 / <?php echo esc_html((string) count($gallery)); ?>
                                </span>
                            <?php endif; ?>
                        </div>
                        <?php if (count($gallery) > 1) : ?>
                            <div class="flex gap-2 overflow-x-auto p-3 bg-muted/40">
                                <?php foreach ($gallery as $idx => $img) : ?>
                                    <button type="button" data-gallery-idx="<?php echo esc_attr((string) $idx); ?>"
                                            class="rkk-gallery-thumb h-16 w-24 shrink-0 overflow-hidden rounded-lg border-2 <?php echo $idx === 0 ? 'border-primary' : 'border-transparent opacity-70'; ?> cursor-pointer">
                                        <img src="<?php echo esc_url($img['thumb']); ?>" alt="<?php echo esc_attr($display_title . ' — фото ' . ($idx + 1)); ?>" class="h-full w-full object-cover">
                                    </button>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </section>
                <?php endif; ?>

                <!-- Описание -->
                <?php if (get_the_content() !== '') : ?>
                    <section class="rounded-2xl border bg-card p-6 shadow-xs">
                        <h2 class="text-xl font-bold mb-4">Описание участка</h2>
                        <div class="prose max-w-none dark:prose-invert text-foreground/90 leading-relaxed space-y-3">
                            <?php the_content(); ?>
                        </div>
                    </section>
                <?php endif; ?>

                <!-- Таблица участков объявления -->
                <?php if (!empty($plots)) : ?>
                    <section class="rounded-2xl border bg-card p-6 shadow-xs">
                        <h2 class="text-xl font-bold mb-4">Кадастровые участки в предложении (<?php echo esc_html((string) count($plots)); ?>)</h2>
                        <div class="overflow-x-auto">
                            <table class="w-full text-sm text-left">
                                <thead class="border-b text-xs uppercase text-muted-foreground">
                                    <tr>
                                        <th class="py-2.5 pr-4">Кадастровый номер</th>
                                        <th class="py-2.5 px-3">Площадь</th>
                                        <th class="py-2.5 px-3">ВРИ</th>
                                        <th class="py-2.5 px-3">Статус</th>
                                        <th class="py-2.5 pl-3 text-right">Цена / за сотку</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y">
                                    <?php foreach ($plots as $p) : ?>
                                        <tr>
                                            <td class="py-3 pr-4 font-mono text-xs md:text-sm"><?php echo esc_html($p['cadastral_number'] ?: '—'); ?></td>
                                            <td class="py-3 px-3 whitespace-nowrap"><?php echo esc_html(Listing_Service::format_sotki($p['area'])); ?></td>
                                            <td class="py-3 px-3"><?php echo esc_html($p['land_use_name'] ?: '—'); ?></td>
                                            <td class="py-3 px-3">
                                                <?php if ($p['status'] === 'active') : ?>
                                                    <span class="inline-flex rounded-full bg-green-100 text-green-800 dark:bg-green-900/40 dark:text-green-300 px-2.5 py-0.5 text-xs font-semibold">В продаже</span>
                                                <?php else : ?>
                                                    <span class="inline-flex rounded-full bg-orange-100 text-orange-800 dark:bg-orange-900/40 dark:text-orange-300 px-2.5 py-0.5 text-xs font-semibold">Забронирован</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="py-3 pl-3 text-right whitespace-nowrap">
                                                <div class="font-bold"><?php echo esc_html(Listing_Service::format_price($p['price_public'])); ?></div>
                                                <?php if (!empty($p['price_per_sotka']) && (int) $p['price_per_sotka'] >= 1000) : ?>
                                                    <div class="text-xs text-muted-foreground"><?php echo esc_html(number_format((int) $p['price_per_sotka'], 0, ',', ' ') . ' ₽/сот.'); ?></div>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </section>
                <?php endif; ?>

                <!-- Нижняя карта участков (выводится только если наверху показана галерея 2+ фото) -->
                <?php if (!$map_first_mode && !empty($map_plots)) : ?>
                    <section class="rounded-2xl border bg-card p-6 shadow-xs">
                        <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
                            <h2 class="text-xl font-bold">Границы участка на карте (ЕГРН / НСПД)</h2>
                            <div class="flex items-center gap-3 text-xs text-muted-foreground">
                                <span class="flex items-center gap-1"><span class="inline-block h-2.5 w-2.5 rounded-full bg-green-500"></span> В продаже</span>
                                <span class="flex items-center gap-1"><span class="inline-block h-2.5 w-2.5 rounded-full bg-orange-500"></span> Бронь</span>
                            </div>
                        </div>
                        <div id="rkk-listing-map" class="h-[420px] w-full rounded-xl overflow-hidden border"
                             data-plots="<?php echo esc_attr(wp_json_encode($map_plots)); ?>"></div>
                    </section>
                <?php endif; ?>
            </div>

            <!-- Правая колонка (1/3): Цена, характеристики, риэлтор и ипотечный калькулятор -->
            <aside class="lg:col-span-1">
                <div class="sticky top-24 space-y-5">
                    <div class="rounded-2xl border bg-card p-6 shadow-sm space-y-5">
                        <div>
                            <div class="text-sm text-muted-foreground mb-1">Стоимость</div>
                            <div class="text-3xl font-bold text-primary"><?php echo esc_html(Listing_Service::format_price_range($listing_id)); ?></div>
                            <?php if ($sotka_label !== '') : ?>
                                <div class="text-sm text-muted-foreground mt-1"><?php echo esc_html($sotka_label); ?></div>
                            <?php endif; ?>
                        </div>

                        <dl class="divide-y text-sm">
                            <div class="flex justify-between py-2.5">
                                <dt class="text-muted-foreground">Площадь</dt>
                                <dd class="font-semibold"><?php echo esc_html(Listing_Service::format_area_range($listing_id, true)); ?></dd>
                            </div>
                            <div class="flex justify-between py-2.5">
                                <dt class="text-muted-foreground">Доступно участков</dt>
                                <dd class="font-semibold"><?php echo esc_html((string) (int) get_post_meta($listing_id, '_rkk_plots_count', true)); ?></dd>
                            </div>
                            <?php if (!empty($plots[0]['land_use_name'])) : ?>
                                <div class="flex justify-between py-2.5">
                                    <dt class="text-muted-foreground">Назначение (ВРИ)</dt>
                                    <dd class="font-semibold"><?php echo esc_html($plots[0]['land_use_name']); ?></dd>
                                </div>
                            <?php endif; ?>
                            <?php if (!empty($plots[0]['land_category_name'])) : ?>
                                <div class="flex justify-between py-2.5">
                                    <dt class="text-muted-foreground">Категория земель</dt>
                                    <dd class="font-semibold text-right max-w-[60%]"><?php echo esc_html($plots[0]['land_category_name']); ?></dd>
                                </div>
                            <?php endif; ?>
                        </dl>

                        <div class="border-t pt-4 space-y-3">
                            <div class="text-sm">
                                <div class="text-muted-foreground text-xs">Контактное лицо</div>
                                <div class="font-semibold text-base"><?php echo esc_html($contact_name); ?></div>
                            </div>
                            <a href="<?php echo esc_attr($phone_href); ?>"
                               class="flex w-full items-center justify-center gap-2 rounded-lg bg-primary px-4 py-3 text-base font-semibold text-primary-foreground hover:opacity-90 transition">
                                📞 <?php echo esc_html($phone); ?>
                            </a>
                            <button type="button" data-open-callback
                                    class="w-full rounded-lg border px-4 py-2.5 text-sm font-semibold hover:bg-muted transition cursor-pointer">
                                Заказать обратный звонок
                            </button>
                        </div>
                    </div>

                    <?php if ($price_min_raw >= Listing_Service::MIN_SANE_PRICE) : ?>
                        <div class="rounded-2xl border bg-accent/40 p-5 space-y-3 text-sm" data-mortgage-calc>
                            <div class="font-bold text-base">Ипотека на этот участок</div>
                            <input type="hidden" data-mc-price value="<?php echo esc_attr((string) $price_min_raw); ?>">
                            <div class="grid grid-cols-2 gap-2">
                                <div>
                                    <label class="block text-xs text-muted-foreground mb-1">Взнос, %</label>
                                    <select data-mc-down class="w-full rounded-lg border bg-background px-2.5 py-1.5 text-sm">
                                        <option value="15">15%</option>
                                        <option value="20" selected>20%</option>
                                        <option value="30">30%</option>
                                        <option value="50">50%</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-xs text-muted-foreground mb-1">Ставка</label>
                                    <select data-mc-rate class="w-full rounded-lg border bg-background px-2.5 py-1.5 text-sm">
                                        <option value="3">3% (Сельская)</option>
                                        <option value="6" selected>6% (Семейная)</option>
                                        <option value="16">16% (Базовая)</option>
                                    </select>
                                </div>
                            </div>
                            <div>
                                <label class="block text-xs text-muted-foreground mb-1">Срок</label>
                                <select data-mc-years class="w-full rounded-lg border bg-background px-2.5 py-1.5 text-sm">
                                    <option value="10">10 лет</option>
                                    <option value="15" selected>15 лет</option>
                                    <option value="20">20 лет</option>
                                </select>
                            </div>
                            <div class="flex items-baseline justify-between pt-2 border-t border-primary/20">
                                <span class="text-xs text-muted-foreground">Платёж от:</span>
                                <span class="text-xl font-extrabold text-primary" data-mc-monthly>—</span>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </aside>
        </div>

        <!-- Похожие участки рядом (внутренняя SEO-перелинковка) -->
        <?php if (!empty($similar)) : ?>
            <section class="mt-14 pt-10 border-t">
                <div class="mb-6 flex items-center justify-between gap-4">
                    <h2 class="text-2xl font-bold">Похожие участки рядом</h2>
                    <?php if ($loc && !is_wp_error($loc['url'])) : ?>
                        <a href="<?php echo esc_url($loc['url']); ?>" class="text-sm font-semibold text-primary hover:underline">
                            Все участки <?php echo esc_html($loc['name_locative']); ?> →
                        </a>
                    <?php endif; ?>
                </div>
                <div class="grid gap-6 sm:grid-cols-2 lg:grid-cols-4">
                    <?php foreach ($similar as $sim_card) : ?>
                        <?php get_template_part('template-parts/listing', 'card', ['card' => $sim_card]); ?>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endif; ?>
    </main>
<?php
endwhile;
get_footer();
