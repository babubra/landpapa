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
$land_uses = get_terms(['taxonomy' => Post_Types::TAX_LAND_USE, 'hide_empty' => false]);
if (is_wp_error($land_uses)) {
    $land_uses = [];
}

$popular = Listing_Service::query_catalog(['featured' => true, 'size' => 6]);
if (count($popular['items']) < 6) {
    $popular = Listing_Service::query_catalog(['size' => 6]);
}

$news_posts  = get_posts(['post_type' => 'post', 'post_status' => 'publish', 'numberposts' => 3]);
$collections = Seo_Router::collections();

$faqs = [
    [
        'q' => 'Какие земельные участки лучше выбрать для строительства дома в Калининградской области?',
        'a' => 'Для постоянного проживания и прописки оптимально подходят участки категорий ИЖС (индивидуальное жилищное строительство) и ЛПХ в границах населённых пунктов. В нашем каталоге более 1 180 предложений ИЖС в Гурьевском, Зеленоградском, Багратионовском районах и Калининграде.',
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
        'a' => 'Самые популярные прибрежные направления — Зеленоградский район, Светлогорск, Пионерский, Янтарный и Балтийский район. Для быстрого подбора откройте специальный раздел «Участки у моря» или воспользуйтесь фильтром на интерактивной карте.',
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

<main class="container mx-auto max-w-7xl px-4 py-8 space-y-12">
    <!-- 1. ПЕРВЫЙ ЭКРАН: Hero (2/3) + Быстрый подбор и SEO-чипсы (1/3) -->
    <section class="grid gap-6 lg:grid-cols-3">
        <div class="lg:col-span-2 relative min-h-[390px] overflow-hidden rounded-2xl border shadow-sm flex flex-col justify-between">
            <img src="<?php echo esc_url($hero_image); ?>" alt="<?php echo esc_attr($hero_title); ?>"
                 class="absolute inset-0 h-full w-full object-cover">
            <div class="absolute inset-0 bg-gradient-to-r from-black/80 via-black/60 to-black/25"></div>
            <div class="relative z-10 flex flex-1 flex-col justify-center p-6 md:p-10 lg:p-12">
                <span class="mb-3 inline-flex w-fit items-center gap-2 rounded-full bg-primary/90 px-3.5 py-1 text-xs font-semibold text-primary-foreground">
                    <span>✓ <?php echo esc_html(number_format($hub['active_plots'], 0, ',', ' ')); ?> активных участков</span>
                    <span>•</span>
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
                       class="inline-flex items-center justify-center rounded-lg border border-white/30 bg-white/10 px-6 py-3 text-base font-semibold text-white backdrop-blur hover:bg-white/20 transition">
                        🗺️ Показать на карте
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
                        <label class="block text-xs font-semibold uppercase tracking-wide text-muted-foreground mb-1">Район / Нас. пункт</label>
                        <select name="location_id" class="w-full rounded-lg border bg-background px-3 py-2 text-sm">
                            <option value="">Вся Калининградская область</option>
                            <?php foreach ($locations as $loc) : ?>
                                <option value="<?php echo esc_attr((string) $loc['id']); ?>">
                                    <?php echo esc_html(str_repeat('— ', $loc['depth']) . $loc['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold uppercase tracking-wide text-muted-foreground mb-1">Назначение (ВРИ)</label>
                        <select name="land_use_id" class="w-full rounded-lg border bg-background px-3 py-2 text-sm">
                            <option value="">Любое назначение</option>
                            <?php foreach ($land_uses as $u) : ?>
                                <option value="<?php echo esc_attr((string) $u->term_id); ?>"><?php echo esc_html($u->name); ?></option>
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

            <?php if (!empty($hub['districts'])) : ?>
                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <?php foreach ($hub['districts'] as $d) : ?>
                        <a href="<?php echo esc_url($d['url']); ?>"
                           class="group rounded-xl border bg-card p-4 shadow-xs hover:border-primary hover:shadow-md transition flex items-center justify-between gap-3">
                            <div>
                                <div class="font-bold text-base group-hover:text-primary transition-colors"><?php echo esc_html($d['name']); ?></div>
                                <div class="text-xs text-muted-foreground mt-0.5"><?php echo esc_html((string) $d['count']); ?> предл.</div>
                            </div>
                            <span class="rounded-lg bg-accent px-2.5 py-1 text-xs font-bold text-accent-foreground">→</span>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <?php if (!empty($hub['top_settlements'])) : ?>
                <div class="rounded-2xl border bg-card p-5 shadow-xs">
                    <h3 class="text-sm font-bold uppercase tracking-wide text-muted-foreground mb-3">Популярные посёлки и населённые пункты</h3>
                    <div class="flex flex-wrap gap-2">
                        <?php foreach ($hub['top_settlements'] as $st) : ?>
                            <a href="<?php echo esc_url($st['url']); ?>"
                               class="inline-flex items-center gap-1.5 rounded-lg border bg-background px-3 py-1.5 text-sm font-medium hover:border-primary hover:text-primary transition">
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
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <?php
            $cards_promo = [
                ['title' => 'Участки под ИЖС',           'sub' => 'Для строительства жилого дома и прописки',         'url' => home_url('/catalog/izhs/'),                   'badge' => 'Хит'],
                ['title' => 'Участки у Балтийского моря','sub' => 'Зеленоградск, Светлогорск, Пионерский, Янтарный', 'url' => Seo_Router::collection_url('u-morya'),       'badge' => 'Побережье'],
                ['title' => 'Недорогие до 1 млн ₽',      'sub' => 'Доступные варианты для старта и инвестиций',      'url' => Seo_Router::collection_url('do-1-mln'),      'badge' => 'Бюджет'],
                ['title' => 'Участки до 2 млн ₽',        'sub' => 'Популярные посёлки рядом с Калининградом',        'url' => Seo_Router::collection_url('do-2-mln'),      'badge' => 'Оптимум'],
                ['title' => 'Площадь 6–10 соток',        'sub' => 'Идеальный формат для коттеджа с садом',           'url' => Seo_Router::collection_url('6-10-sotok'),    'badge' => 'Популярно'],
                ['title' => 'Большие от 10 соток',       'sub' => 'Усадьбы, коммерческие и сельхозпроекты',          'url' => Seo_Router::collection_url('ot-10-sotok'),   'badge' => 'Простор'],
            ];
            foreach ($cards_promo as $cp) :
            ?>
                <a href="<?php echo esc_url($cp['url']); ?>"
                   class="group rounded-xl border bg-card p-5 shadow-xs hover:border-primary hover:shadow-md transition flex flex-col justify-between">
                    <div class="flex items-start justify-between gap-2 mb-2">
                        <h3 class="text-lg font-bold group-hover:text-primary transition-colors"><?php echo esc_html($cp['title']); ?></h3>
                        <span class="rounded-full bg-accent px-2.5 py-0.5 text-xs font-semibold text-accent-foreground shrink-0"><?php echo esc_html($cp['badge']); ?></span>
                    </div>
                    <p class="text-sm text-muted-foreground"><?php echo esc_html($cp['sub']); ?></p>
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
    <section class="rounded-2xl border bg-card p-6 md:p-8 shadow-xs flex flex-col md:flex-row items-start md:items-center justify-between gap-6">
        <div class="max-w-2xl space-y-2">
            <span class="inline-block rounded-full bg-accent px-3 py-1 text-xs font-semibold text-accent-foreground">Интерактивная кадастровая карта</span>
            <h2 class="text-2xl md:text-3xl font-bold">Смотрите точные границы участков на карте области</h2>
            <p class="text-sm md:text-base text-muted-foreground">
                На карте отмечено <strong><?php echo esc_html(number_format($hub['active_plots'], 0, ',', ' ')); ?> активных участков</strong> с реальными кадастровыми полигонами из ЕГРН/НСПД, спутниковым слоем и фильтрами по цене и площади.
            </p>
        </div>
        <a href="<?php echo esc_url(home_url('/map/')); ?>"
           class="shrink-0 inline-flex items-center justify-center rounded-lg bg-primary px-6 py-3.5 text-base font-semibold text-primary-foreground shadow hover:opacity-90 transition">
            🗺️ Открыть карту участков
        </a>
    </section>

    <!-- 6. КАК ПРОХОДИТ ПОКУПКА (4 ШАГА) + ИПОТЕЧНЫЙ КАЛЬКУЛЯТОР -->
    <section class="grid gap-6 lg:grid-cols-5">
        <div class="lg:col-span-3 rounded-2xl border bg-card p-6 md:p-8 shadow-xs space-y-6">
            <div>
                <h2 class="text-2xl font-bold">Как проходит покупка участка</h2>
                <p class="text-sm text-muted-foreground mt-1">Полное юридическое сопровождение от подбора до выписки ЕГРН на ваше имя</p>
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <?php
                $steps = [
                    ['num' => '01', 'title' => 'Подбор и показ',       'desc' => 'Подбираем участки под ваш бюджет и цель (ПМЖ, море, инвестиции), организуем выезд или видеопоказ.'],
                    ['num' => '02', 'title' => 'Проверка документов',  'desc' => 'Проверяем выписку ЕГРН, межевание, ВРИ, отсутствие обременений и возможность подключения сетей.'],
                    ['num' => '03', 'title' => 'Ипотека и маткапитал', 'desc' => 'Помогаем оформить семейную/сельскую ипотеку или использовать средства материнского капитала.'],
                    ['num' => '04', 'title' => 'Безопасная сделка',    'desc' => 'Готовим договор купли-продажи и проводим регистрацию права собственности в Росреестре.'],
                ];
                foreach ($steps as $st) :
                ?>
                    <div class="rounded-xl border bg-background p-4">
                        <div class="text-xs font-extrabold text-primary mb-1">ШАГ <?php echo esc_html($st['num']); ?></div>
                        <h3 class="font-bold text-base mb-1"><?php echo esc_html($st['title']); ?></h3>
                        <p class="text-xs md:text-sm text-muted-foreground"><?php echo esc_html($st['desc']); ?></p>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- Интерактивный калькулятор ипотеки (усиливает коммерческие и поведенческие факторы) -->
        <div class="lg:col-span-2 rounded-2xl border bg-accent/50 p-6 md:p-8 shadow-xs flex flex-col justify-between" data-mortgage-calc>
            <div class="space-y-4">
                <div>
                    <span class="inline-block rounded-full bg-primary px-3 py-0.5 text-xs font-semibold text-primary-foreground mb-2">Ипотека и маткапитал</span>
                    <h2 class="text-xl font-bold">Калькулятор ипотеки на участок</h2>
                </div>
                <div class="space-y-3 text-sm">
                    <div>
                        <label class="flex justify-between font-medium mb-1">
                            <span>Стоимость участка</span>
                            <strong data-mc-price-out>1 500 000 ₽</strong>
                        </label>
                        <input type="range" min="300000" max="10000000" step="50000" value="1500000" data-mc-price class="w-full accent-primary cursor-pointer">
                    </div>
                    <div>
                        <label class="flex justify-between font-medium mb-1">
                            <span>Первый взнос (20%)</span>
                            <strong data-mc-down-out>300 000 ₽</strong>
                        </label>
                        <input type="range" min="10" max="70" step="5" value="20" data-mc-down class="w-full accent-primary cursor-pointer">
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-semibold text-muted-foreground mb-1">Срок (лет)</label>
                            <select data-mc-years class="w-full rounded-lg border bg-background px-3 py-2 text-sm">
                                <option value="10">10 лет</option>
                                <option value="15" selected>15 лет</option>
                                <option value="20">20 лет</option>
                                <option value="30">30 лет</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-muted-foreground mb-1">Программа (%)</label>
                            <select data-mc-rate class="w-full rounded-lg border bg-background px-3 py-2 text-sm">
                                <option value="3">Сельская (3%)</option>
                                <option value="6" selected>Семейная (6%)</option>
                                <option value="16">Базовая (16%)</option>
                            </select>
                        </div>
                    </div>
                </div>
            </div>

            <div class="mt-5 pt-4 border-t border-primary/20 space-y-3">
                <div class="flex items-baseline justify-between">
                    <span class="text-sm text-muted-foreground">Ежемесячный платёж:</span>
                    <span class="text-2xl font-extrabold text-primary" data-mc-monthly>10 126 ₽/мес</span>
                </div>
                <button type="button" data-open-callback
                        class="w-full rounded-lg bg-primary px-4 py-2.5 text-sm font-semibold text-primary-foreground hover:opacity-90 transition cursor-pointer">
                    Рассчитать и подобрать участок
                </button>
            </div>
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

    <!-- 9. НОВОСТИ И СТАТЬИ -->
    <?php if (!empty($news_posts)) : ?>
        <section>
            <div class="mb-6 flex items-center justify-between">
                <h2 class="text-2xl md:text-3xl font-bold">Новости и полезные статьи</h2>
                <a href="<?php echo esc_url(home_url('/news/')); ?>" class="text-sm font-semibold text-primary hover:underline">Все статьи →</a>
            </div>
            <div class="grid gap-6 md:grid-cols-3">
                <?php foreach ($news_posts as $np) : ?>
                    <article class="rounded-xl border bg-card p-5 shadow-xs flex flex-col">
                        <time class="text-xs text-muted-foreground mb-2"><?php echo esc_html(get_the_date('d.m.Y', $np)); ?></time>
                        <h3 class="text-lg font-bold mb-2 line-clamp-2">
                            <a href="<?php echo esc_url(get_permalink($np)); ?>" class="hover:text-primary transition-colors">
                                <?php echo esc_html(get_the_title($np)); ?>
                            </a>
                        </h3>
                        <p class="text-sm text-muted-foreground line-clamp-3 mb-4"><?php echo esc_html(wp_trim_words(wp_strip_all_tags($np->post_excerpt ?: $np->post_content), 22)); ?></p>
                        <a href="<?php echo esc_url(get_permalink($np)); ?>" class="mt-auto text-sm font-semibold text-primary hover:underline">Читать далее →</a>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>
</main>

<?php
get_footer();
