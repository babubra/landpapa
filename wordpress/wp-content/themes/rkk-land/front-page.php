<?php
/**
 * Главная страница РКК Земля — SEO-ориентированная 9-блочная компоновка
 * (под ВЧ/СЧ/НЧ спрос Калининградской области + коммерческие факторы Яндекса).
 */

use RkkLand\Listing_Service;
use RkkLand\Post_Types;
use RkkLand\Seo_Router;
use RkkLand\Settings;

get_header();

$hub           = Listing_Service::get_seo_hub_stats();
$hero_title    = Settings::get('hero_title', 'Купить земельный участок в Калининградской области');
$hero_subtitle = Settings::get('hero_subtitle', 'Проверенные земельные участки с кадастровыми границами ЕГРН/НСПД для строительства дома, дачи и инвестиций');
$hero_image    = Settings::get('hero_image') ?: (get_template_directory_uri() . '/assets/img/hero-bg.jpg');
$seo_text      = Settings::get('seo_homepage_text');

$locations = rkk_get_location_options();
$land_uses = rkk_get_active_land_uses();

$popular = Listing_Service::query_catalog(['featured' => true, 'size' => 6]);
if (count($popular['items']) < 6) {
    $popular = Listing_Service::query_catalog(['size' => 6]);
}

$collections = Seo_Router::collections();

// Живое количество активных участков ИЖС для FAQ
$izhs_plots_cnt = 0;
foreach (($hub['land_uses'] ?? []) as $lu_item) {
    if (($lu_item['slug'] ?? '') === 'izhs') {
        $izhs_plots_cnt = (int) ($lu_item['count'] ?? 0);
        break;
    }
}
$izhs_label = $izhs_plots_cnt > 0 ? number_format($izhs_plots_cnt, 0, ',', ' ') : 'более 2 500';

$faqs = [
    [
        'q' => 'Какие земельные участки лучше выбрать для строительства дома в Калининградской области?',
        'a' => 'Для постоянного проживания и прописки оптимально подходят участки категорий ИЖС (индивидуальное жилищное строительство) и ЛПХ в границах населённых пунктов. В нашем каталоге ' . $izhs_label . ' активных участков ИЖС в Гурьевском, Зеленоградском, Гвардейском, Багратионовском районах и Калининграде.',
    ],
    [
        'q' => 'Как проверить границы и юридическую чистоту участка перед покупкой?',
        'a' => 'У каждого участка в каталоге указан кадастровый номер и реальные границы по данным ЕГРН/НСПД на интерактивной карте. Перед сделкой мы проверяем выписку ЕГРН, отсутствие обременений, охранных зон и возможность подключения электричества и газа.',
    ],
    [
        'q' => 'Можно ли купить земельный участок в ипотеку или с материнским капиталом?',
        'a' => 'Да. Большинство участков ИЖС подходят под семейную, сельскую и стандартную ипотеку, а также под строительство с использованием материнского капитала. Мы помогаем подобрать подходящий участок и сопровождаем сделку с банком.',
    ],
    [
        'q' => 'Где в Калининградской области лучше купить участок у моря?',
        'a' => 'Самые востребованные прибрежные локации в пределах 6 км от пляжей Балтийского моря — Янтарный, Пионерский, Куликово, Малиновка, Филино, Рыбачий, Рощино, Горбатовка, Богатое и Поваровка. Откройте специальный раздел «Участки у моря» или включите фильтр «У моря» на интерактивной карте.',
    ],
    [
        'q' => 'Можно ли оформить покупку участка дистанционно из другого региона?',
        'a' => 'Да, многие покупатели из других регионов РФ приобретают землю в Калининградской области удалённо. Мы организуем видеопоказ участка, проверку документов и безопасную электронную регистрацию сделки через Росреестр или аккредитив.',
    ],
    [
        'q' => 'Сколько стоит оформление сделки и есть ли скрытые комиссии?',
        'a' => 'Все цены в каталоге актуальны и указаны в рублях, также отображается стоимость за сотку. Подбор участка, консультация и показ объектов бесплатны, а условия сопровождения фиксируются заранее.',
    ],
];

// Микроразметка FAQPage JSON-LD для расширенного сниппета в поиске
$faq_schema = [
    '@context'   => 'https://schema.org',
    '@type'      => 'FAQPage',
    'mainEntity' => array_map(static fn (array $item): array => [
        '@type'          => 'Question',
        'name'           => $item['q'],
        'acceptedAnswer' => [
            '@type' => 'Answer',
            'text'  => $item['a'],
        ],
    ], $faqs),
];
echo '<script type="application/ld+json">' . wp_json_encode($faq_schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . '</script>' . "\n";
?>

<main class="container mx-auto px-4 py-8 space-y-12">
    <!-- 1. ПЕРВЫЙ ЭКРАН: Hero (2/3) + Быстрый подбор и SEO-чипсы (1/3) -->
    <section class="grid gap-6 lg:grid-cols-3">
        <div class="lg:col-span-2 relative min-h-[390px] overflow-hidden rounded-2xl border shadow-sm flex flex-col justify-between">
            <img src="<?php echo esc_url($hero_image); ?>" alt="<?php echo esc_attr($hero_title); ?>"
                 fetchpriority="high" decoding="async"
                 class="absolute inset-0 h-full w-full object-cover">
            <div class="absolute inset-0 bg-gradient-to-r from-black/80 via-black/60 to-black/25"></div>
            <div class="relative z-10 flex flex-1 flex-col justify-center p-6 md:p-10 lg:p-12">
                <span class="mb-3 inline-flex w-fit items-center gap-2 rounded-full border border-white/25 bg-white/15 px-3.5 py-1 text-xs font-semibold text-white backdrop-blur-md">
                    <span class="text-lime-400 font-bold">✓</span>
                    <span><?php echo esc_html(number_format($hub['active_plots'], 0, ',', ' ')); ?> активных участков</span>
                    <span class="text-white/50">•</span>
                    <span><?php echo esc_html((string) $hub['total_locations']); ?> локаций области</span>
                </span>
                <h1 class="mb-4 max-w-2xl text-3xl md:text-4xl lg:text-5xl font-bold leading-tight text-white">
                    <?php echo esc_html($hero_title); ?>
                </h1>
                <p class="mb-7 max-w-xl text-base md:text-lg text-white/90">
                    <?php echo esc_html($hero_subtitle); ?>
                </p>
                <div class="flex flex-wrap gap-3">
                    <a href="<?php echo esc_url(rkk_catalog_url()); ?>"
                       class="inline-flex items-center justify-center rounded-lg bg-primary px-6 py-3 text-base font-semibold text-primary-foreground shadow hover:opacity-90 transition">
                        Смотреть каталог
                    </a>
                    <a href="<?php echo esc_url(home_url('/map/')); ?>"
                       class="inline-flex items-center justify-center gap-2 rounded-lg border border-white/30 bg-white/10 px-6 py-3 text-base font-semibold text-white backdrop-blur hover:bg-white/20 transition">
                        <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M14.106 5.553a2 2 0 0 0 1.788 0l3.659-1.83A1 1 0 0 1 21 4.619v12.764a1 1 0 0 1-.553.894l-4.553 2.277a2 2 0 0 1-1.788 0l-4.212-2.106a2 2 0 0 0-1.788 0l-3.659 1.83A1 1 0 0 1 3 19.381V6.618a1 1 0 0 1 .553-.894l4.553-2.277a2 2 0 0 1 1.788 0z"/>
                            <path d="M15 5.764v15"/>
                            <path d="M9 3.236v15"/>
                        </svg>
                        <span>Показать на карте</span>
                    </a>
                </div>
            </div>
        </div>

        <!-- Умный поиск + быстрые SEO-теги -->
        <div class="lg:col-span-1 rounded-2xl border bg-card p-6 shadow-sm flex flex-col justify-between">
            <div>
                <h2 class="text-lg font-bold mb-4">
                    Выбирайте из <span class="text-primary text-2xl font-extrabold"><?php echo esc_html(number_format($hub['active_plots'], 0, ',', ' ')); ?></span> земельных участков
                </h2>
                <form action="<?php echo esc_url(rkk_catalog_url()); ?>" method="get" class="space-y-3">
                    <div>
                        <label class="block text-xs font-semibold uppercase tracking-wide text-muted-foreground mb-1">Район / Нас. пункты</label>
                        <?php get_template_part('template-parts/location', 'picker', ['selected_ids' => [], 'placeholder' => 'Вся Калининградская область']); ?>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold uppercase tracking-wide text-muted-foreground mb-1">Назначение (ВРИ)</label>
                        <select name="land_use_id" class="w-full rounded-lg border bg-background px-3 py-2 text-sm">
                            <option value="">Любое назначение</option>
                            <?php foreach ($land_uses as $u) : ?>
                                <option value="<?php echo esc_attr((string) $u['id']); ?>"><?php echo esc_html($u['name'] . ' (' . number_format($u['count'], 0, ',', ' ') . ')'); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label class="block text-xs font-semibold uppercase tracking-wide text-muted-foreground mb-1">Цена от, ₽</label>
                            <input type="number" name="price_min" placeholder="500 000" class="w-full rounded-lg border bg-background px-2.5 py-2 text-sm">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold uppercase tracking-wide text-muted-foreground mb-1">Цена до, ₽</label>
                            <input type="number" name="price_max" placeholder="2 000 000" class="w-full rounded-lg border bg-background px-2.5 py-2 text-sm">
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label class="block text-xs font-semibold uppercase tracking-wide text-muted-foreground mb-1">От, сот.</label>
                            <input type="number" step="0.5" name="sotki_min" placeholder="6" class="w-full rounded-lg border bg-background px-2.5 py-2 text-sm">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold uppercase tracking-wide text-muted-foreground mb-1">До, сот.</label>
                            <input type="number" step="0.5" name="sotki_max" placeholder="15" class="w-full rounded-lg border bg-background px-2.5 py-2 text-sm">
                        </div>
                    </div>
                    <button type="submit" class="w-full rounded-lg bg-primary px-4 py-2.5 text-sm font-semibold text-primary-foreground hover:opacity-90 transition cursor-pointer">
                        Найти участки
                    </button>
                </form>
            </div>

            <!-- Быстрые SEO-чипсы под фильтром -->
            <div class="mt-4 pt-3 border-t">
                <div class="text-xs font-semibold text-muted-foreground mb-2">Быстрый переход:</div>
                <div class="flex flex-wrap gap-1.5">
                    <a href="<?php echo esc_url(home_url('/catalog/izhs/')); ?>" class="rounded-full bg-accent px-2.5 py-1 text-xs font-semibold text-accent-foreground hover:opacity-85">ИЖС</a>
                    <a href="<?php echo esc_url(Seo_Router::collection_url('u-morya')); ?>" class="rounded-full bg-muted px-2.5 py-1 text-xs font-medium hover:bg-accent hover:text-accent-foreground">У моря</a>
                    <a href="<?php echo esc_url(Seo_Router::collection_url('do-1-mln')); ?>" class="rounded-full bg-muted px-2.5 py-1 text-xs font-medium hover:bg-accent hover:text-accent-foreground">До 1 млн ₽</a>
                    <a href="<?php echo esc_url(Seo_Router::collection_url('do-2-mln')); ?>" class="rounded-full bg-muted px-2.5 py-1 text-xs font-medium hover:bg-accent hover:text-accent-foreground">До 2 млн ₽</a>
                    <a href="<?php echo esc_url(Seo_Router::collection_url('6-10-sotok')); ?>" class="rounded-full bg-muted px-2.5 py-1 text-xs font-medium hover:bg-accent hover:text-accent-foreground">6–10 соток</a>
                    <a href="<?php echo esc_url(home_url('/catalog/commercial/')); ?>" class="rounded-full bg-muted px-2.5 py-1 text-xs font-medium hover:bg-accent hover:text-accent-foreground">Коммерция</a>
                </div>
            </div>
        </div>
    </section>

    <!-- 2. УЧАСТКИ ПО РАЙОНАМ И ПОПУЛЯРНЫМ ПОСЁЛКАМ (SEO-хаб перелинковки) -->
    <?php if (!empty($hub['districts']) || !empty($hub['top_settlements'])) : ?>
        <section class="space-y-6">
            <div class="flex flex-wrap items-end justify-between gap-4">
                <div>
                    <h2 class="text-2xl md:text-3xl font-bold">Земельные участки по районам и посёлкам</h2>
                    <p class="text-sm text-muted-foreground mt-1">Выберите направление в Калининградской области — актуальные предложения с границами на карте</p>
                </div>
                <a href="<?php echo esc_url(rkk_catalog_url()); ?>" class="text-sm font-semibold text-primary hover:underline">Весь каталог →</a>
            </div>

            <?php if (!empty($hub['districts'])) :
                $coastal_slugs = ['zelenogradskij-r-n', 'svetlogorsk', 'svetlogorskij-g-o', 'pionerskij', 'yantarnyj', 'baltijskij-r-n'];
                $format_short_price = static function (?int $price): string {
                    if ($price === null || $price <= 0) {
                        return '';
                    }
                    if ($price >= 1000000) {
                        $m = rtrim(rtrim(number_format($price / 1000000, 1, ',', ''), '0'), ',');
                        return 'от ' . $m . ' млн ₽';
                    }
                    return 'от ' . number_format((int) round($price / 1000), 0, ',', ' ') . ' тыс. ₽';
                };
                ?>
                <div class="grid gap-3.5 sm:grid-cols-2 lg:grid-cols-4">
                    <?php foreach ($hub['districts'] as $d) :
                        $is_city     = ($d['slug'] === 'kaliningrad' || mb_stripos($d['name'], 'калининград') !== false);
                        $is_coastal  = !$is_city && in_array($d['slug'], $coastal_slugs, true);
                        $price_short = $format_short_price($d['min_price'] ?? null);

                        if ($is_city) {
                            $stripe_cls = 'bg-amber-400 dark:bg-amber-500';
                        } elseif ($is_coastal) {
                            $stripe_cls = 'bg-sky-400 dark:bg-sky-500';
                        } else {
                            $stripe_cls = 'bg-lime-500 dark:bg-lime-400';
                        }
                        ?>
                        <a href="<?php echo esc_url($d['url']); ?>"
                           class="group relative overflow-hidden rounded-xl border border-slate-200/85 bg-slate-50/75 hover:bg-white hover:border-slate-300 dark:border-border dark:bg-card dark:hover:bg-slate-700/60 dark:hover:border-primary/60 py-4 pr-4 pl-5 shadow-xs hover:shadow-md transition-all flex items-center justify-between gap-3">
                            <span class="absolute inset-y-0 left-0 w-[3px] group-hover:w-1 transition-all <?php echo esc_attr($stripe_cls); ?>" aria-hidden="true"></span>
                            <div class="min-w-0">
                                <div class="font-bold text-base leading-snug truncate group-hover:text-primary transition-colors"><?php echo esc_html($d['name']); ?></div>
                                <div class="mt-1 flex flex-wrap items-center gap-x-1.5 text-xs text-muted-foreground">
                                    <span class="font-semibold text-foreground/85"><?php echo esc_html(number_format($d['count'], 0, ',', ' ')); ?> уч.</span>
                                    <?php if ($price_short !== '') : ?>
                                        <span>•</span>
                                        <span><?php echo esc_html($price_short); ?></span>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <span class="shrink-0 flex h-7 w-7 items-center justify-center rounded-lg border border-slate-200/80 bg-white text-xs font-bold text-muted-foreground group-hover:border-primary group-hover:text-primary group-hover:translate-x-0.5 dark:border-border dark:bg-muted transition-all">→</span>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <?php if (!empty($hub['top_settlements'])) : ?>
                <div class="rounded-2xl border border-slate-200/80 bg-slate-50/60 dark:border-border dark:bg-card p-5 shadow-xs">
                    <h3 class="text-sm font-bold uppercase tracking-wide text-muted-foreground mb-3">Популярные посёлки и населённые пункты</h3>
                    <div class="flex flex-wrap gap-2">
                        <?php foreach ($hub['top_settlements'] as $st) : ?>
                            <a href="<?php echo esc_url($st['url']); ?>"
                               class="inline-flex items-center gap-1.5 rounded-lg border bg-white dark:bg-background px-3 py-1.5 text-sm font-medium shadow-2xs hover:border-primary hover:text-primary transition">
                                <span><?php echo esc_html($st['name']); ?></span>
                                <span class="rounded-full bg-muted px-1.5 py-0.5 text-xs text-muted-foreground"><?php echo esc_html((string) $st['count']); ?></span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <!-- 3. ПОДБОРКИ ПО НАЗНАЧЕНИЮ И БЮДЖЕТУ -->
    <section class="space-y-5">
        <h2 class="text-2xl md:text-3xl font-bold">Популярные подборки участков</h2>
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <?php
            $cards_promo = [
                [
                    'title'      => 'Участки под ИЖС',
                    'sub'        => 'Для строительства жилого дома и прописки',
                    'url'        => home_url('/catalog/izhs/'),
                    'badge'      => 'Хит',
                    'card_cls'   => 'bg-gradient-to-br from-lime-50/90 via-lime-50/35 to-white border-lime-200/80 hover:border-lime-400 dark:from-lime-950/35 dark:via-card dark:to-card dark:border-lime-800/50',
                    'icon_cls'   => 'bg-lime-100/90 text-lime-700 dark:bg-lime-900/50 dark:text-lime-300',
                    'badge_cls'  => 'bg-lime-100/90 text-lime-800 dark:bg-lime-900/60 dark:text-lime-200',
                    'icon_svg'   => '<path d="M15 21v-8a1 1 0 0 0-1-1h-4a1 1 0 0 0-1 1v8"/><path d="M3 10a2 2 0 0 1 .709-1.528l7-5.999a2 2 0 0 1 2.582 0l7 5.999A2 2 0 0 1 21 10v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/>',
                ],
                [
                    'title'      => 'Участки у Балтийского моря',
                    'sub'        => 'До 6 км от моря: Янтарный, Пионерский, Куликово, Филино, Рощино',
                    'url'        => Seo_Router::collection_url('u-morya'),
                    'badge'      => 'Побережье',
                    'card_cls'   => 'bg-gradient-to-br from-sky-50/90 via-sky-50/35 to-white border-sky-200/80 hover:border-sky-400 dark:from-sky-950/35 dark:via-card dark:to-card dark:border-sky-800/50',
                    'icon_cls'   => 'bg-sky-100/90 text-sky-700 dark:bg-sky-900/50 dark:text-sky-300',
                    'badge_cls'  => 'bg-sky-100/90 text-sky-800 dark:bg-sky-900/60 dark:text-sky-200',
                    'icon_svg'   => '<path d="M2 6c.6.5 1.2 1 2.5 1C7 7 7 5 9.5 5c2.6 0 2.4 2 5 2 2.5 0 2.5-2 5-2 1.3 0 1.9.5 2.5 1"/><path d="M2 12c.6.5 1.2 1 2.5 1 2.5 0 2.5-2 5-2 2.6 0 2.4 2 5 2 2.5 0 2.5-2 5-2 1.3 0 1.9.5 2.5 1"/><path d="M2 18c.6.5 1.2 1 2.5 1 2.5 0 2.5-2 5-2 2.6 0 2.4 2 5 2 2.5 0 2.5-2 5-2 1.3 0 1.9.5 2.5 1"/>',
                ],
                [
                    'title'      => 'Недорогие до 1 млн ₽',
                    'sub'        => 'Доступные варианты для старта и инвестиций',
                    'url'        => Seo_Router::collection_url('do-1-mln'),
                    'badge'      => 'Бюджет',
                    'card_cls'   => 'bg-gradient-to-br from-amber-50/90 via-amber-50/35 to-white border-amber-200/80 hover:border-amber-400 dark:from-amber-950/35 dark:via-card dark:to-card dark:border-amber-800/50',
                    'icon_cls'   => 'bg-amber-100/90 text-amber-700 dark:bg-amber-900/50 dark:text-amber-300',
                    'badge_cls'  => 'bg-amber-100/90 text-amber-800 dark:bg-amber-900/60 dark:text-amber-200',
                    'icon_svg'   => '<path d="M19 7V4a1 1 0 0 0-1-1H5a2 2 0 0 0 0 4h15a1 1 0 0 1 1 1v4h-3a2 2 0 0 0 0 4h3a1 1 0 0 0 1-1v-2a1 1 0 0 0-1-1"/><path d="M3 5v14a2 2 0 0 0 2 2h15a1 1 0 0 0 1-1v-4"/>',
                ],
                [
                    'title'      => 'Участки до 2 млн ₽',
                    'sub'        => 'Популярные посёлки рядом с Калининградом',
                    'url'        => Seo_Router::collection_url('do-2-mln'),
                    'badge'      => 'Оптимум',
                    'card_cls'   => 'bg-gradient-to-br from-indigo-50/90 via-indigo-50/35 to-white border-indigo-200/80 hover:border-indigo-400 dark:from-indigo-950/35 dark:via-card dark:to-card dark:border-indigo-800/50',
                    'icon_cls'   => 'bg-indigo-100/90 text-indigo-700 dark:bg-indigo-900/50 dark:text-indigo-300',
                    'badge_cls'  => 'bg-indigo-100/90 text-indigo-800 dark:bg-indigo-900/60 dark:text-indigo-200',
                    'icon_svg'   => '<path d="m15.477 12.89 1.515 8.526a.5.5 0 0 1-.81.47l-3.58-2.687a1 1 0 0 0-1.197 0l-3.586 2.686a.5.5 0 0 1-.81-.469l1.514-8.526"/><circle cx="12" cy="8" r="6"/>',
                ],
                [
                    'title'      => 'Площадь 6–10 соток',
                    'sub'        => 'Идеальный формат для коттеджа с садом',
                    'url'        => Seo_Router::collection_url('6-10-sotok'),
                    'badge'      => 'Популярно',
                    'card_cls'   => 'bg-gradient-to-br from-teal-50/90 via-teal-50/35 to-white border-teal-200/80 hover:border-teal-400 dark:from-teal-950/35 dark:via-card dark:to-card dark:border-teal-800/50',
                    'icon_cls'   => 'bg-teal-100/90 text-teal-700 dark:bg-teal-900/50 dark:text-teal-300',
                    'badge_cls'  => 'bg-teal-100/90 text-teal-800 dark:bg-teal-900/60 dark:text-teal-200',
                    'icon_svg'   => '<rect width="7" height="7" x="3" y="3" rx="1"/><rect width="7" height="7" x="14" y="3" rx="1"/><rect width="7" height="7" x="14" y="14" rx="1"/><rect width="7" height="7" x="3" y="14" rx="1"/>',
                ],
                [
                    'title'      => 'Большие от 10 соток',
                    'sub'        => 'Усадьбы, коммерческие и сельхозпроекты',
                    'url'        => Seo_Router::collection_url('ot-10-sotok'),
                    'badge'      => 'Простор',
                    'card_cls'   => 'bg-gradient-to-br from-orange-50/90 via-orange-50/35 to-white border-orange-200/80 hover:border-orange-400 dark:from-orange-950/35 dark:via-card dark:to-card dark:border-orange-800/50',
                    'icon_cls'   => 'bg-orange-100/90 text-orange-700 dark:bg-orange-900/50 dark:text-orange-300',
                    'badge_cls'  => 'bg-orange-100/90 text-orange-800 dark:bg-orange-900/60 dark:text-orange-200',
                    'icon_svg'   => '<path d="M10 10v.2A3 3 0 0 1 8.9 16H5a3 3 0 0 1-1-5.8V10a3 3 0 0 1 6 0Z"/><path d="M7 16v6"/><path d="M13 19v3"/><path d="M12 19h8.3a1 1 0 0 0 .7-1.7L18 14h.3a1 1 0 0 0 .7-1.7L16 9h.2a1 1 0 0 0 .8-1.7L13 3l-1.4 1.5"/>',
                ],
                [
                    'title'      => 'Коммерческие участки',
                    'sub'        => 'Под бизнес, склад, торговлю и инвестпроекты',
                    'url'        => home_url('/catalog/commercial/'),
                    'badge'      => 'Бизнес',
                    'card_cls'   => 'bg-gradient-to-br from-emerald-50/90 via-emerald-50/35 to-white border-emerald-200/80 hover:border-emerald-400 dark:from-emerald-950/35 dark:via-card dark:to-card dark:border-emerald-800/50',
                    'icon_cls'   => 'bg-emerald-100/90 text-emerald-700 dark:bg-emerald-900/50 dark:text-emerald-300',
                    'badge_cls'  => 'bg-emerald-100/90 text-emerald-800 dark:bg-emerald-900/60 dark:text-emerald-200',
                    'icon_svg'   => '<path d="M6 22V4a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v18Z"/><path d="M6 12H4a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2h2"/><path d="M18 9h2a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2h-2"/><path d="M10 6h4"/><path d="M10 10h4"/><path d="M10 14h4"/><path d="M10 18h4"/>',
                ],
                [
                    'title'      => 'Земля сельхозназначения',
                    'sub'        => 'Крупные массивы для фермерства и КФХ',
                    'url'        => home_url('/catalog/farm/'),
                    'badge'      => 'СХ',
                    'card_cls'   => 'bg-gradient-to-br from-yellow-50/90 via-yellow-50/35 to-white border-yellow-200/80 hover:border-yellow-400 dark:from-yellow-950/35 dark:via-card dark:to-card dark:border-yellow-800/50',
                    'icon_cls'   => 'bg-yellow-100/90 text-yellow-700 dark:bg-yellow-900/50 dark:text-yellow-300',
                    'badge_cls'  => 'bg-yellow-100/90 text-yellow-800 dark:bg-yellow-900/60 dark:text-yellow-200',
                    'icon_svg'   => '<path d="M11 20A7 7 0 0 1 9.8 6.1C15.5 5 17 4.48 19 2c1 2 2 4.18 2 8 0 5.5-4.78 10-10 10Z"/><path d="M2 21c0-3 1.85-5.36 5.08-6C9.5 14.52 12 13 13 12"/>',
                ],
            ];
            foreach ($cards_promo as $cp) :
            ?>
                <a href="<?php echo esc_url($cp['url']); ?>"
                   class="group rounded-xl border p-5 shadow-xs hover:shadow-md transition-all flex items-start gap-4 <?php echo esc_attr($cp['card_cls']); ?>">
                    <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl transition-transform group-hover:scale-105 <?php echo esc_attr($cp['icon_cls']); ?>">
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <?php echo $cp['icon_svg']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                        </svg>
                    </span>
                    <div class="min-w-0 flex-1">
                        <div class="flex items-start justify-between gap-2 mb-1.5">
                            <h3 class="text-lg font-bold leading-snug group-hover:text-primary transition-colors"><?php echo esc_html($cp['title']); ?></h3>
                            <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold shrink-0 <?php echo esc_attr($cp['badge_cls']); ?>"><?php echo esc_html($cp['badge']); ?></span>
                        </div>
                        <p class="text-sm text-muted-foreground"><?php echo esc_html($cp['sub']); ?></p>
                    </div>
                </a>
            <?php endforeach; ?>
        </div>
    </section>

    <!-- 4. ВИТРИНА: АКТУАЛЬНЫЕ И ПОПУЛЯРНЫЕ УЧАСТКИ -->
    <section>
        <div class="mb-6 flex items-center justify-between gap-4">
            <div>
                <h2 class="text-2xl md:text-3xl font-bold">Актуальные предложения</h2>
                <p class="text-sm text-muted-foreground mt-1">Свежие участки с ценами за сотку и проверенными границами</p>
            </div>
            <a href="<?php echo esc_url(rkk_catalog_url()); ?>" class="text-sm font-semibold text-primary hover:underline">
                Смотреть все участки →
            </a>
        </div>

        <?php if (!empty($popular['items'])) : ?>
            <div class="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                <?php foreach ($popular['items'] as $card) : ?>
                    <?php get_template_part('template-parts/listing', 'card', ['card' => $card]); ?>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <!-- 5. БАННЕР ИНТЕРАКТИВНОЙ КАРТЫ -->
    <section class="relative overflow-hidden rounded-2xl border shadow-sm min-h-[240px] md:min-h-[270px] flex items-center">
        <img src="<?php echo esc_url(get_template_directory_uri() . '/assets/img/map-banner-bg.jpg'); ?>"
             alt="Аэрофотосъёмка земельных участков Калининградской области с кадастровыми границами"
             loading="lazy" decoding="async"
             class="absolute inset-0 h-full w-full object-cover object-[center_58%]">
        <div class="absolute inset-0 bg-gradient-to-r from-slate-950/90 via-slate-950/50 to-transparent" aria-hidden="true"></div>
        <div class="relative z-10 w-full p-6 md:p-10">
            <div class="max-w-xl space-y-3">
                <span class="inline-flex items-center gap-2 rounded-full border border-white/25 bg-white/15 px-3.5 py-1 text-xs font-semibold text-white backdrop-blur-md">
                    <span class="h-2 w-2 rounded-full bg-lime-400" aria-hidden="true"></span>
                    <span>Интерактивная кадастровая карта</span>
                </span>
                <h2 class="text-2xl md:text-3xl font-bold text-white leading-tight">
                    Смотрите точные границы участков на карте области
                </h2>
                <p class="text-sm md:text-base text-white/90 leading-relaxed">
                    На карте отмечено <strong class="text-white font-semibold"><?php echo esc_html(number_format($hub['active_plots'], 0, ',', ' ')); ?> активных участков</strong> с реальными кадастровыми полигонами из ЕГРН/НСПД, спутниковым слоем и фильтрами по цене и площади.
                </p>
                <div class="pt-1">
                    <a href="<?php echo esc_url(home_url('/map/')); ?>"
                       class="inline-flex items-center justify-center gap-2 rounded-xl bg-primary px-6 py-3.5 text-base font-semibold text-primary-foreground shadow-lg hover:opacity-95 transition">
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M14.106 5.553a2 2 0 0 0 1.788 0l3.659-1.83A1 1 0 0 1 21 4.619v12.764a1 1 0 0 1-.553.894l-4.553 2.277a2 2 0 0 1-1.788 0l-4.212-2.106a2 2 0 0 0-1.788 0l-3.659 1.83A1 1 0 0 1 3 19.381V6.618a1 1 0 0 1 .553-.894l4.553-2.277a2 2 0 0 1 1.788 0z"/>
                            <path d="M15 5.764v15"/>
                            <path d="M9 3.236v15"/>
                        </svg>
                        <span>Открыть карту участков</span>
                    </a>
                </div>
            </div>
        </div>
    </section>

    <!-- 6. КАК ПРОХОДИТ ПОКУПКА (4 ШАГА) -->
    <section class="rounded-2xl border bg-card p-6 md:p-8 shadow-xs space-y-6">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <h2 class="text-2xl md:text-3xl font-bold">Как проходит покупка участка</h2>
                <p class="text-sm text-muted-foreground mt-1">Полное юридическое сопровождение от подбора до выписки ЕГРН на ваше имя</p>
            </div>
            <button type="button" data-open-callback
                    class="rounded-lg bg-primary px-5 py-2.5 text-sm font-semibold text-primary-foreground hover:opacity-90 transition cursor-pointer">
                Получить консультацию
            </button>
        </div>
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <?php
            $steps = [
                ['num' => '01', 'title' => 'Подбор и показ',       'desc' => 'Подбираем участки под ваш бюджет и цель (ПМЖ, море, инвестиции), организуем выезд или видеопоказ.'],
                ['num' => '02', 'title' => 'Проверка документов',  'desc' => 'Проверяем выписку ЕГРН, межевание, ВРИ, отсутствие обременений и возможность подключения сетей.'],
                ['num' => '03', 'title' => 'Ипотека и маткапитал', 'desc' => 'Помогаем оформить семейную/сельскую ипотеку или использовать средства материнского капитала.'],
                ['num' => '04', 'title' => 'Безопасная сделка',    'desc' => 'Готовим договор купли-продажи и проводим регистрацию права собственности в Росреестре.'],
            ];
            foreach ($steps as $st) :
            ?>
                <div class="rounded-xl border bg-background p-5">
                    <div class="text-xs font-extrabold text-primary mb-1.5">ШАГ <?php echo esc_html($st['num']); ?></div>
                    <h3 class="font-bold text-base mb-1.5"><?php echo esc_html($st['title']); ?></h3>
                    <p class="text-xs md:text-sm text-muted-foreground leading-relaxed"><?php echo esc_html($st['desc']); ?></p>
                </div>
            <?php endforeach; ?>
        </div>
    </section>

    <!-- 7. FAQ С МИКРОРАЗМЕТКОЙ FAQPage -->
    <section class="rounded-2xl border bg-card p-6 md:p-8 shadow-xs space-y-5">
        <div>
            <h2 class="text-2xl md:text-3xl font-bold">Частые вопросы о покупке участка в Калининградской области</h2>
            <p class="text-sm text-muted-foreground mt-1">Ответы на главные вопросы покупателей земли под ИЖС и у моря</p>
        </div>
        <div class="divide-y">
            <?php foreach ($faqs as $idx => $faq) : ?>
                <details class="group py-4" <?php echo $idx === 0 ? 'open' : ''; ?>>
                    <summary class="flex cursor-pointer list-none items-center justify-between gap-4 font-bold text-base hover:text-primary transition-colors">
                        <span><?php echo esc_html($faq['q']); ?></span>
                        <span class="shrink-0 text-xl text-primary transition-transform group-open:rotate-45">+</span>
                    </summary>
                    <p class="mt-3 text-sm md:text-base text-muted-foreground leading-relaxed">
                        <?php echo esc_html($faq['a']); ?>
                    </p>
                </details>
            <?php endforeach; ?>
        </div>
    </section>

    <!-- 8. ЭКСПЕРТНЫЙ SEO-ТЕКСТ -->
    <section class="rounded-2xl border bg-card p-6 md:p-8 prose max-w-none dark:prose-invert">
        <?php if ($seo_text !== '') : ?>
            <?php echo wp_kses_post($seo_text); ?>
        <?php else : ?>
            <h2>Продажа земельных участков в Калининградской области</h2>
            <p>
                Компания <strong><?php echo esc_html(Settings::get('site_name', 'РКК Земля')); ?></strong> предлагает актуальную базу земельных участков в Калининграде и всех муниципальных районах области — от перспективных пригородных посёлков Гурьевского района (Голубево, Авангардное, Заозерье, Луговое, Поддубное) до курортного побережья Балтийского моря (Зеленоградский район, Светлогорск, Пионерский, Янтарный).
            </p>
            <h3>Почему выгодно выбирать участок по кадастровой карте</h3>
            <p>
                В нашем каталоге собраны участки под ИЖС, ЛПХ, коммерческое и сельскохозяйственное использование с проверенными границами по данным ЕГРН и НСПД. Вы можете сравнить стоимость сотки, оценить точную форму участка на спутниковом слое и сразу получить консультацию специалиста по коммуникациям, ипотеке и оформлению сделки.
            </p>
        <?php endif; ?>
    </section>
</main>

<?php
get_footer();
