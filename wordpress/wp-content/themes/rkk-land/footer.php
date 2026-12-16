<?php
/**
 * Подвал сайта РКК Земля (усилен коммерческими факторами Яндекса: районы, реквизиты, политика).
 */

use RkkLand\Listing_Service;
use RkkLand\Seo_Router;
use RkkLand\Settings;

$site_name     = class_exists(Settings::class) ? Settings::get('site_name', get_bloginfo('name')) : get_bloginfo('name');
$site_subtitle = class_exists(Settings::class) ? Settings::get('site_subtitle', '') : '';
$site_phone    = class_exists(Settings::class) ? Settings::get('site_phone', '+7 (4012) 12-34-56') : '';
$site_email    = class_exists(Settings::class) ? Settings::get('site_email', 'info@rkkland.ru') : '';
$site_address  = class_exists(Settings::class) ? Settings::get('site_address', 'г. Калининград, ул. Брамса, 40') : '';
$site_logo     = class_exists(Settings::class) ? Settings::get('site_logo', '') : '';
$hours_wd      = class_exists(Settings::class) ? Settings::get('site_work_hours_weekdays', 'Пн–Пт: 9:00 – 18:00') : '';
$hours_we      = class_exists(Settings::class) ? Settings::get('site_work_hours_weekend', 'Сб: 10:00 – 16:00, Вс: выходной') : '';
$legal_name    = class_exists(Settings::class) ? Settings::get('company_legal_name', '') : '';
$inn           = class_exists(Settings::class) ? Settings::get('company_inn', '') : '';
$ogrn          = class_exists(Settings::class) ? Settings::get('company_ogrn', '') : '';
$telegram_url  = class_exists(Settings::class) ? Settings::get('org_telegram_url', '') : '';
$phone_href    = 'tel:' . preg_replace('/[^\d+]/', '', $site_phone);
$hub           = class_exists(Listing_Service::class) ? Listing_Service::get_seo_hub_stats() : ['districts' => []];
$is_map_page   = is_page_template('page-map.php') || is_page('map');
?>
</div><!-- /.flex-1 -->

<footer class="border-t bg-muted/50 mt-12<?php echo !$is_map_page ? ' pb-16 md:pb-0' : ''; ?>">
    <div class="container mx-auto px-4 py-12">
        <div class="grid grid-cols-1 gap-8 md:grid-cols-2 lg:grid-cols-5">
            <!-- Логотип и описание -->
            <div class="lg:col-span-2 space-y-4">
                <a href="<?php echo esc_url(home_url('/')); ?>" class="flex items-center space-x-2.5">
                    <?php if (str_starts_with(trim($site_logo), '<svg')) : ?>
                        <div class="h-10 w-auto text-foreground [&>svg]:h-full [&>svg]:w-auto">
                            <?php echo $site_logo; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                        </div>
                    <?php endif; ?>
                    <div class="flex flex-col leading-tight">
                        <span class="text-lg font-bold text-foreground"><?php echo esc_html($site_name); ?></span>
                        <?php if ($site_subtitle !== '') : ?>
                            <span class="text-xs text-muted-foreground"><?php echo esc_html($site_subtitle); ?></span>
                        <?php endif; ?>
                    </div>
                </a>
                <p class="text-sm text-muted-foreground max-w-md">
                    Продажа земельных участков в Калининградской области. Проверенные границы ЕГРН/НСПД, ипотека, материнский капитал и полное юридическое сопровождение сделки.
                </p>
                <?php if ($legal_name !== '' || $inn !== '' || $ogrn !== '') : ?>
                    <div class="text-xs text-muted-foreground space-y-0.5 pt-1">
                        <?php if ($legal_name !== '') : ?>
                            <div><?php echo esc_html($legal_name); ?></div>
                        <?php endif; ?>
                        <div>
                            <?php echo $inn !== '' ? 'ИНН: ' . esc_html($inn) : ''; ?>
                            <?php echo ($inn !== '' && $ogrn !== '') ? ' • ' : ''; ?>
                            <?php echo $ogrn !== '' ? 'ОГРН: ' . esc_html($ogrn) : ''; ?>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Популярные направления (сквозная SEO-перелинковка) -->
            <div>
                <h3 class="mb-4 text-sm font-semibold text-foreground">Популярные разделы</h3>
                <ul class="space-y-2 text-sm text-muted-foreground">
                    <li><a href="<?php echo esc_url(home_url('/catalog/izhs/')); ?>" class="hover:text-primary transition-colors">Участки ИЖС</a></li>
                    <li><a href="<?php echo esc_url(home_url('/catalog/commercial/')); ?>" class="hover:text-primary transition-colors">Коммерческие участки</a></li>
                    <li><a href="<?php echo esc_url(Seo_Router::collection_url('u-morya')); ?>" class="hover:text-primary transition-colors">Участки у моря</a></li>
                    <li><a href="<?php echo esc_url(Seo_Router::collection_url('do-1-mln')); ?>" class="hover:text-primary transition-colors">Участки до 1 млн ₽</a></li>
                    <?php foreach (array_slice($hub['districts'], 0, 4) as $d) : ?>
                        <li><a href="<?php echo esc_url($d['url']); ?>" class="hover:text-primary transition-colors"><?php echo esc_html($d['name']); ?></a></li>
                    <?php endforeach; ?>
                </ul>
            </div>

            <!-- Навигация -->
            <div>
                <h3 class="mb-4 text-sm font-semibold text-foreground">Навигация</h3>
                <ul class="space-y-2 text-sm text-muted-foreground">
                    <li><a href="<?php echo esc_url(function_exists('rkk_catalog_url') ? rkk_catalog_url() : home_url('/catalog/')); ?>" class="hover:text-primary transition-colors">Каталог участков</a></li>
                    <li><a href="<?php echo esc_url(home_url('/map/')); ?>" class="hover:text-primary transition-colors">Карта участков</a></li>
                    <li><a href="<?php echo esc_url(home_url('/about/')); ?>" class="hover:text-primary transition-colors">О компании</a></li>
                    <li><a href="<?php echo esc_url(home_url('/contacts/')); ?>" class="hover:text-primary transition-colors">Контакты</a></li>
                    <li><a href="<?php echo esc_url(home_url('/privacy-policy/')); ?>" class="hover:text-primary transition-colors">Политика конфиденциальности</a></li>
                </ul>
            </div>

            <!-- Контакты -->
            <div>
                <h3 class="mb-4 text-sm font-semibold text-foreground">Контакты</h3>
                <ul class="space-y-2.5 text-sm text-muted-foreground">
                    <li><a href="<?php echo esc_attr($phone_href); ?>" class="hover:text-primary transition-colors font-semibold text-foreground"><?php echo esc_html($site_phone); ?></a></li>
                    <li><a href="mailto:<?php echo esc_attr($site_email); ?>" class="hover:text-primary transition-colors"><?php echo esc_html($site_email); ?></a></li>
                    <li><?php echo esc_html($site_address); ?></li>
                    <li class="pt-1 text-xs"><?php echo esc_html($hours_wd); ?><br><?php echo esc_html($hours_we); ?></li>
                </ul>
            </div>
        </div>

        <div class="mt-10 border-t pt-6 flex flex-col sm:flex-row items-center justify-between gap-2 text-xs text-muted-foreground">
            <span>© <?php echo esc_html(date('Y')); ?> <?php echo esc_html($site_name); ?>. Все права защищены.</span>
            <span>Информация на сайте не является публичной офертой.</span>
        </div>
    </div>
</footer>

<?php if (!$is_map_page) :
    $mobile_bar_cols = ($site_phone !== '' && $telegram_url !== '') ? 'grid-cols-3' : (($site_phone !== '' || $telegram_url !== '') ? 'grid-cols-2' : 'grid-cols-1');
    ?>
    <!-- Фиксированная нижняя мобильная панель связи (скрыта на десктопе и на /map/) -->
    <div class="md:hidden fixed bottom-0 inset-x-0 z-40 w-full border-t bg-background/95 backdrop-blur px-2.5 py-2 shadow-lg"
         role="region" aria-label="Быстрая связь">
        <div class="mx-auto grid <?php echo esc_attr($mobile_bar_cols); ?> max-w-md gap-1.5">
            <?php if ($site_phone !== '') : ?>
                <a href="<?php echo esc_attr($phone_href); ?>"
                   class="min-w-0 inline-flex items-center justify-center gap-1 rounded-lg bg-primary px-2 py-2.5 text-xs font-semibold text-primary-foreground shadow-xs hover:opacity-90 transition">
                    <svg class="h-3.5 w-3.5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.127.96.361 1.903.7 2.81a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.907.339 1.85.573 2.81.7A2 2 0 0 1 22 16.92z"/></svg>
                    <span class="truncate">Позвонить</span>
                </a>
            <?php endif; ?>
            <?php if ($telegram_url !== '') : ?>
                <a href="<?php echo esc_url($telegram_url); ?>" target="_blank" rel="noopener noreferrer"
                   class="min-w-0 inline-flex items-center justify-center gap-1 rounded-lg border bg-card px-2 py-2.5 text-xs font-semibold text-foreground hover:border-primary hover:text-primary transition">
                    <svg class="h-3.5 w-3.5 shrink-0 text-sky-500" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M11.944 0A12 12 0 0 0 0 12a12 12 0 0 0 12 12 12 12 0 0 0 12-12A12 12 0 0 0 12 0a12 12 0 0 0-.056 0zm4.962 7.224c.1-.002.321.023.465.14a.506.506 0 0 1 .171.325c.016.093.036.306.02.472-.18 1.898-.962 6.502-1.36 8.627-.168.9-.499 1.201-.82 1.23-.696.065-1.225-.46-1.9-.902-1.056-.693-1.653-1.124-2.678-1.8-1.185-.78-.417-1.21.258-1.91.177-.184 3.247-2.977 3.307-3.23.007-.032.014-.15-.056-.212s-.174-.041-.249-.024c-.106.024-1.793 1.14-5.061 3.345-.48.33-.913.49-1.302.48-.428-.008-1.252-.241-1.865-.44-.752-.245-1.349-.374-1.297-.789.027-.216.325-.437.893-.663 3.498-1.524 5.83-2.529 6.998-3.014 3.332-1.386 4.025-1.627 4.476-1.635z"/></svg>
                    <span class="truncate">Telegram</span>
                </a>
            <?php endif; ?>
            <button type="button" data-open-callback
                    class="min-w-0 inline-flex items-center justify-center gap-1 rounded-lg border border-primary/40 bg-accent px-2 py-2.5 text-xs font-semibold text-accent-foreground hover:opacity-90 transition cursor-pointer">
                <span class="truncate">Подобрать</span>
            </button>
        </div>
    </div>
<?php endif; ?>

<?php get_template_part('template-parts/modal', 'callback'); ?>
<?php wp_footer(); ?>
</body>
</html>
