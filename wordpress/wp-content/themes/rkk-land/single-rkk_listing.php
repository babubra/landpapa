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

    $realtor           = Listing_Service::get_realtor($listing_id);
    $phone             = ($realtor && !empty($realtor['phone'])) ? $realtor['phone'] : Settings::get('site_phone', '+7 (4012) 12-34-56');
    $phone_href        = 'tel:' . preg_replace('/[^\d+]/', '', $phone);
    $contact_name      = $realtor ? $realtor['name'] : Settings::get('site_name', 'РКК Земля');
    $telegram_url      = Settings::get('org_telegram_url', '');
    $price_range_label = Listing_Service::format_price_range($listing_id);
    $area_range_label  = Listing_Service::format_area_range($listing_id, true);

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
    <main class="container mx-auto px-4 py-8">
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
            <p class="text-muted-foreground mb-5 lg:mb-6 flex items-center gap-1.5">
                <svg class="h-4 w-4 text-primary shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/></svg>
                <span><?php echo esc_html($loc['full_label']); ?></span>
            </p>
        <?php endif; ?>

        <!-- Компактная плашка цены и быстрых действий на мобильных (< 1024px) выше карты и таблицы -->
        <div class="lg:hidden mb-6 rounded-2xl border bg-card p-4 shadow-sm space-y-3">
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <div>
                    <div class="text-2xl font-bold text-primary leading-tight"><?php echo esc_html($price_range_label); ?></div>
                    <?php if ($sotka_label !== '') : ?>
                        <div class="text-xs text-muted-foreground mt-0.5"><?php echo esc_html($sotka_label); ?></div>
                    <?php endif; ?>
                </div>
                <div class="flex flex-wrap items-center gap-1.5 text-xs">
                    <?php if ($area_range_label !== '') : ?>
                        <span class="rounded-md bg-muted px-2 py-1 font-semibold text-foreground"><?php echo esc_html($area_range_label); ?></span>
                    <?php endif; ?>
                    <?php if (!empty($plots[0]['land_use_name'])) : ?>
                        <span class="rounded-md bg-accent px-2 py-1 font-semibold text-accent-foreground"><?php echo esc_html($plots[0]['land_use_name']); ?></span>
                    <?php endif; ?>
                </div>
            </div>
            <div class="grid grid-cols-2 gap-2">
                <a href="<?php echo esc_attr($phone_href); ?>"
                   class="inline-flex items-center justify-center gap-1.5 rounded-lg bg-primary px-3 py-2.5 text-sm font-semibold text-primary-foreground shadow-xs hover:opacity-90 transition">
                    <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.127.96.361 1.903.7 2.81a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.907.339 1.85.573 2.81.7A2 2 0 0 1 22 16.92z"/></svg>
                    <span>Позвонить</span>
                </a>
                <button type="button" data-open-callback
                        class="inline-flex items-center justify-center rounded-lg border bg-background px-3 py-2.5 text-sm font-semibold hover:bg-muted transition cursor-pointer">
                    Подобрать
                </button>
            </div>
        </div>

        <div class="grid gap-8 lg:grid-cols-3">
            <!-- Левая колонка (2/3) -->
            <div class="min-w-0 lg:col-span-2 space-y-6 sm:space-y-8">
                <?php if ($map_first_mode) : ?>
                    <!-- Чистая интерактивная карта полигонов (без дублирующей вкладки «Схема / Фото») -->
                    <section class="rounded-2xl border bg-card overflow-hidden shadow-xs">
                        <div class="flex flex-wrap items-center justify-between gap-2 sm:gap-3 border-b bg-muted/40 px-4 sm:px-5 py-3">
                            <div class="flex items-center gap-2 text-sm font-bold">
                                <span>🗺️ Расположение и границы на карте</span>
                            </div>
                            <div class="flex items-center gap-3 text-xs text-muted-foreground">
                                <span class="flex items-center gap-1"><span class="inline-block h-2.5 w-2.5 rounded-full bg-green-500"></span> В продаже</span>
                                <span class="flex items-center gap-1"><span class="inline-block h-2.5 w-2.5 rounded-full bg-orange-500"></span> Бронь</span>
                            </div>
                        </div>
                        <div id="rkk-listing-map" class="h-[340px] sm:h-[460px] w-full"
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
                    <section class="rounded-2xl border bg-card p-4 sm:p-6 shadow-xs min-w-0">
                        <h2 class="text-xl font-bold mb-4">Описание участка</h2>
                        <div class="prose max-w-none dark:prose-invert text-foreground/90 leading-relaxed space-y-3 break-words">
                            <?php the_content(); ?>
                        </div>
                    </section>
                <?php endif; ?>

                <!-- Таблица участков объявления -->
                <?php if (!empty($plots)) : ?>
                    <section class="rounded-2xl border bg-card p-4 sm:p-6 shadow-xs min-w-0">
                        <h2 class="text-xl font-bold mb-4">Кадастровые участки в предложении (<?php echo esc_html((string) count($plots)); ?>)</h2>
                        <div class="overflow-x-auto -mx-1 px-1">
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
                    <section class="rounded-2xl border bg-card p-4 sm:p-6 shadow-xs min-w-0">
                        <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
                            <h2 class="text-xl font-bold">Границы участка на карте (ЕГРН / НСПД)</h2>
                            <div class="flex items-center gap-3 text-xs text-muted-foreground">
                                <span class="flex items-center gap-1"><span class="inline-block h-2.5 w-2.5 rounded-full bg-green-500"></span> В продаже</span>
                                <span class="flex items-center gap-1"><span class="inline-block h-2.5 w-2.5 rounded-full bg-orange-500"></span> Бронь</span>
                            </div>
                        </div>
                        <div id="rkk-listing-map" class="h-[340px] sm:h-[420px] w-full rounded-xl overflow-hidden border"
                             data-plots="<?php echo esc_attr(wp_json_encode($map_plots)); ?>"></div>
                    </section>
                <?php endif; ?>
            </div>

            <!-- Правая колонка (1/3): Цена, характеристики, риэлтор -->
            <aside class="min-w-0 lg:col-span-1">
                <div class="sticky top-24 space-y-5">
                    <div class="rounded-2xl border bg-card p-5 sm:p-6 shadow-sm space-y-5">
                        <div>
                            <div class="text-sm text-muted-foreground mb-1">Стоимость</div>
                            <div class="text-3xl font-bold text-primary"><?php echo esc_html($price_range_label); ?></div>
                            <?php if ($sotka_label !== '') : ?>
                                <div class="text-sm text-muted-foreground mt-1"><?php echo esc_html($sotka_label); ?></div>
                            <?php endif; ?>
                        </div>

                        <dl class="divide-y text-sm">
                            <div class="flex justify-between py-2.5">
                                <dt class="text-muted-foreground">Площадь</dt>
                                <dd class="font-semibold"><?php echo esc_html($area_range_label); ?></dd>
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
                            <?php if ($telegram_url !== '') : ?>
                                <a href="<?php echo esc_url($telegram_url); ?>" target="_blank" rel="noopener noreferrer"
                                   class="flex w-full items-center justify-center gap-2 rounded-lg border px-4 py-2.5 text-sm font-semibold hover:border-primary hover:text-primary transition">
                                    <svg class="h-4 w-4 text-sky-500 shrink-0" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M11.944 0A12 12 0 0 0 0 12a12 12 0 0 0 12 12 12 12 0 0 0 12-12A12 12 0 0 0 12 0a12 12 0 0 0-.056 0zm4.962 7.224c.1-.002.321.023.465.14a.506.506 0 0 1 .171.325c.016.093.036.306.02.472-.18 1.898-.962 6.502-1.36 8.627-.168.9-.499 1.201-.82 1.23-.696.065-1.225-.46-1.9-.902-1.056-.693-1.653-1.124-2.678-1.8-1.185-.78-.417-1.21.258-1.91.177-.184 3.247-2.977 3.307-3.23.007-.032.014-.15-.056-.212s-.174-.041-.249-.024c-.106.024-1.793 1.14-5.061 3.345-.48.33-.913.49-1.302.48-.428-.008-1.252-.241-1.865-.44-.752-.245-1.349-.374-1.297-.789.027-.216.325-.437.893-.663 3.498-1.524 5.83-2.529 6.998-3.014 3.332-1.386 4.025-1.627 4.476-1.635z"/></svg>
                                    <span>Написать в Telegram</span>
                                </a>
                            <?php endif; ?>
                            <button type="button" data-open-callback
                                    class="w-full rounded-lg border px-4 py-2.5 text-sm font-semibold hover:bg-muted transition cursor-pointer">
                                Заказать обратный звонок
                            </button>
                        </div>
                    </div>
                </div>
            </aside>
        </div>

        <!-- Похожие участки рядом (внутренняя SEO-перелинковка) -->
        <?php if (!empty($similar)) : ?>
            <section class="mt-14 pt-10 border-t">
                <div class="mb-6 flex flex-wrap items-center justify-between gap-2 sm:gap-4">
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
