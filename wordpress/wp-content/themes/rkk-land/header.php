<?php
/**
 * Шапка сайта РКК Земля (дизайн 1-в-1 с Header.tsx).
 */

use RkkLand\Settings;

$site_name     = class_exists(Settings::class) ? Settings::get('site_name', get_bloginfo('name')) : get_bloginfo('name');
$site_subtitle = class_exists(Settings::class) ? Settings::get('site_subtitle', '') : '';
$site_phone    = class_exists(Settings::class) ? Settings::get('site_phone', '+7 (4012) 12-34-56') : '';
$site_logo     = class_exists(Settings::class) ? Settings::get('site_logo', '') : '';
$telegram_url  = class_exists(Settings::class) ? Settings::get('org_telegram_url', '') : '';
$phone_href    = 'tel:' . preg_replace('/[^\d+]/', '', $site_phone);

$nav_items = [
    ['name' => 'Каталог',  'href' => function_exists('rkk_catalog_url') ? rkk_catalog_url() : home_url('/catalog/')],
    ['name' => 'Карта',    'href' => home_url('/map/')],
    ['name' => 'О нас',    'href' => home_url('/about/')],
    ['name' => 'Контакты', 'href' => home_url('/contacts/')],
];
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
    <meta charset="<?php bloginfo('charset'); ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php $rkk_fonts_dir = get_template_directory_uri() . '/assets/vendor/fonts/'; ?>
    <link rel="preload" href="<?php echo esc_url($rkk_fonts_dir . 'manrope-cyrillic-400-normal.woff2'); ?>" as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="<?php echo esc_url($rkk_fonts_dir . 'manrope-cyrillic-600-normal.woff2'); ?>" as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="<?php echo esc_url($rkk_fonts_dir . 'montserrat-cyrillic-700-normal.woff2'); ?>" as="font" type="font/woff2" crossorigin>
    <script>
        (function(){
            var t = localStorage.getItem('rkk-theme');
            if (t === 'dark' || (!t && window.matchMedia('(prefers-color-scheme: dark)').matches)) {
                document.documentElement.classList.add('dark');
            }
        })();
    </script>
    <?php wp_head(); ?>
</head>
<body <?php body_class('min-h-screen flex flex-col bg-background text-foreground antialiased'); ?>>
<?php wp_body_open(); ?>

<header class="sticky top-0 z-50 w-full border-b bg-background/95 backdrop-blur">
    <div class="container mx-auto px-4">
        <div class="flex h-16 items-center justify-between gap-2 sm:gap-4">
            <!-- Логотип -->
            <a href="<?php echo esc_url(home_url('/')); ?>" class="flex items-center gap-2 sm:gap-2.5 min-w-0">
                <?php if (str_starts_with(trim($site_logo), '<svg')) : ?>
                    <div class="h-9 sm:h-10 w-auto shrink-0 text-foreground [&>svg]:h-full [&>svg]:w-auto">
                        <?php echo $site_logo; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                    </div>
                <?php else : ?>
                    <div class="flex h-9 w-9 sm:h-10 sm:w-10 shrink-0 items-center justify-center rounded-lg bg-primary text-primary-foreground font-bold text-lg">
                        <?php echo esc_html(mb_substr($site_name, 0, 1)); ?>
                    </div>
                <?php endif; ?>
                <div class="flex flex-col leading-tight min-w-0">
                    <span class="text-base sm:text-lg font-bold text-foreground truncate"><?php echo esc_html($site_name); ?></span>
                    <?php if ($site_subtitle !== '') : ?>
                        <span class="text-[11px] sm:text-xs text-muted-foreground truncate"><?php echo esc_html($site_subtitle); ?></span>
                    <?php endif; ?>
                </div>
            </a>

            <!-- Навигация -->
            <nav class="hidden lg:flex items-center gap-7" aria-label="Основная навигация">
                <?php foreach ($nav_items as $item) : ?>
                    <a href="<?php echo esc_url($item['href']); ?>" class="text-sm font-medium text-muted-foreground transition-colors hover:text-primary">
                        <?php echo esc_html($item['name']); ?>
                    </a>
                <?php endforeach; ?>
            </nav>

            <!-- Правый блок -->
            <div class="flex items-center gap-2 sm:gap-3 shrink-0">
                <?php if ($telegram_url !== '') : ?>
                    <a href="<?php echo esc_url($telegram_url); ?>" target="_blank" rel="noopener noreferrer"
                       class="hidden xl:flex items-center gap-1.5 text-sm font-medium text-foreground hover:text-primary transition-colors">
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="currentColor"><path d="M11.944 0A12 12 0 0 0 0 12a12 12 0 0 0 12 12 12 12 0 0 0 12-12A12 12 0 0 0 12 0a12 12 0 0 0-.056 0zm4.962 7.224c.1-.002.321.023.465.14a.506.506 0 0 1 .171.325c.016.093.036.306.02.472-.18 1.898-.962 6.502-1.36 8.627-.168.9-.499 1.201-.82 1.23-.696.065-1.225-.46-1.9-.902-1.056-.693-1.653-1.124-2.678-1.8-1.185-.78-.417-1.21.258-1.91.177-.184 3.247-2.977 3.307-3.23.007-.032.014-.15-.056-.212s-.174-.041-.249-.024c-.106.024-1.793 1.14-5.061 3.345-.48.33-.913.49-1.302.48-.428-.008-1.252-.241-1.865-.44-.752-.245-1.349-.374-1.297-.789.027-.216.325-.437.893-.663 3.498-1.524 5.83-2.529 6.998-3.014 3.332-1.386 4.025-1.627 4.476-1.635z"/></svg>
                        <span>Telegram</span>
                    </a>
                <?php endif; ?>

                <?php if ($site_phone !== '') : ?>
                    <a href="<?php echo esc_attr($phone_href); ?>" class="hidden md:flex items-center gap-1.5 text-sm font-semibold text-foreground hover:text-primary transition-colors">
                        <svg class="h-4 w-4 text-primary" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.127.96.361 1.903.7 2.81a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.907.339 1.85.573 2.81.7A2 2 0 0 1 22 16.92z"/></svg>
                        <span><?php echo esc_html($site_phone); ?></span>
                    </a>
                <?php endif; ?>

                <button type="button" data-open-callback
                        class="hidden sm:inline-flex items-center justify-center rounded-lg bg-primary px-4 py-2 text-sm font-semibold text-primary-foreground shadow-sm hover:opacity-90 transition cursor-pointer">
                    Подберите мне участок
                </button>

                <?php if ($site_phone !== '') : ?>
                    <!-- Компактная кнопка звонка на мобильных (< 768px) -->
                    <a href="<?php echo esc_attr($phone_href); ?>" aria-label="Позвонить" title="Позвонить"
                       class="inline-flex md:hidden h-9 w-9 items-center justify-center rounded-lg bg-primary text-primary-foreground shadow-xs hover:opacity-90 transition">
                        <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.127.96.361 1.903.7 2.81a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.907.339 1.85.573 2.81.7A2 2 0 0 1 22 16.92z"/></svg>
                    </a>
                <?php endif; ?>

                <!-- Переключатель темы -->
                <button type="button" id="rkk-theme-toggle" aria-label="Переключить тему"
                        class="inline-flex h-9 w-9 items-center justify-center rounded-lg border hover:bg-muted transition cursor-pointer">
                    <svg class="h-4 w-4 block dark:hidden" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9Z"/></svg>
                    <svg class="h-4 w-4 hidden dark:block" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="4"/><path d="M12 2v2m0 16v2M4.93 4.93l1.41 1.41m11.32 11.32 1.41 1.41M2 12h2m16 0h2M6.34 17.66l-1.41 1.41M19.07 4.93l-1.41 1.41"/></svg>
                </button>

                <!-- Мобильное меню -->
                <button type="button" id="rkk-mobile-toggle" aria-label="Открыть меню"
                        class="inline-flex lg:hidden h-9 w-9 items-center justify-center rounded-lg border hover:bg-muted transition cursor-pointer">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="4" x2="20" y1="12" y2="12"/><line x1="4" x2="20" y1="6" y2="6"/><line x1="4" x2="20" y1="18" y2="18"/></svg>
                </button>
            </div>
        </div>
    </div>

    <!-- Мобильный дровер -->
    <div id="rkk-mobile-menu" class="hidden lg:hidden border-t bg-background px-4 py-4 space-y-3">
        <?php foreach ($nav_items as $item) : ?>
            <a href="<?php echo esc_url($item['href']); ?>" class="block py-1.5 text-base font-medium text-foreground hover:text-primary">
                <?php echo esc_html($item['name']); ?>
            </a>
        <?php endforeach; ?>
        <?php if ($site_phone !== '') : ?>
            <a href="<?php echo esc_attr($phone_href); ?>" class="block pt-2 border-t text-base font-semibold text-primary">
                <?php echo esc_html($site_phone); ?>
            </a>
        <?php endif; ?>
        <?php if ($telegram_url !== '') : ?>
            <a href="<?php echo esc_url($telegram_url); ?>" target="_blank" rel="noopener noreferrer"
               class="inline-flex items-center gap-2 text-sm font-semibold text-foreground hover:text-primary">
                <svg class="h-4 w-4 text-sky-500" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M11.944 0A12 12 0 0 0 0 12a12 12 0 0 0 12 12 12 12 0 0 0 12-12A12 12 0 0 0 12 0a12 12 0 0 0-.056 0zm4.962 7.224c.1-.002.321.023.465.14a.506.506 0 0 1 .171.325c.016.093.036.306.02.472-.18 1.898-.962 6.502-1.36 8.627-.168.9-.499 1.201-.82 1.23-.696.065-1.225-.46-1.9-.902-1.056-.693-1.653-1.124-2.678-1.8-1.185-.78-.417-1.21.258-1.91.177-.184 3.247-2.977 3.307-3.23.007-.032.014-.15-.056-.212s-.174-.041-.249-.024c-.106.024-1.793 1.14-5.061 3.345-.48.33-.913.49-1.302.48-.428-.008-1.252-.241-1.865-.44-.752-.245-1.349-.374-1.297-.789.027-.216.325-.437.893-.663 3.498-1.524 5.83-2.529 6.998-3.014 3.332-1.386 4.025-1.627 4.476-1.635z"/></svg>
                <span>Написать в Telegram</span>
            </a>
        <?php endif; ?>
        <button type="button" data-open-callback class="w-full rounded-lg bg-primary px-4 py-2.5 text-sm font-semibold text-primary-foreground">
            Подберите мне участок
        </button>
    </div>
</header>

<div class="flex-1">
