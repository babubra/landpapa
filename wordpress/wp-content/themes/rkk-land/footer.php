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
$phone_href    = 'tel:' . preg_replace('/[^\d+]/', '', $site_phone);
$hub           = class_exists(Listing_Service::class) ? Listing_Service::get_seo_hub_stats() : ['districts' => []];
?>
</div><!-- /.flex-1 -->

<footer class="border-t bg-muted/50 mt-12">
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

<?php get_template_part('template-parts/modal', 'callback'); ?>
<?php wp_footer(); ?>
</body>
</html>
