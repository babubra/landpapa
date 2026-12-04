<?php
/**
 * Template Name: Контакты
 */

use RkkLand\Settings;

get_header();

$phone    = Settings::get('site_phone', '+7 (4012) 12-34-56');
$email    = Settings::get('site_email', 'info@rkkland.ru');
$address  = Settings::get('site_address', 'г. Калининград, ул. Брамса, 40');
$hours_wd   = Settings::get('site_work_hours_weekdays', 'Пн–Пт: 9:00 – 18:00');
$hours_we   = Settings::get('site_work_hours_weekend', 'Сб: 10:00 – 16:00, Вс: выходной');
$legal_name = Settings::get('company_legal_name', '');
$inn        = Settings::get('company_inn', '');
$ogrn       = Settings::get('company_ogrn', '');
$iframe     = Settings::get('contacts_map_iframe');
?>
<main class="container mx-auto px-4 py-8 space-y-8">
    <nav class="flex flex-wrap items-center gap-2 text-sm text-muted-foreground" aria-label="Хлебные крошки">
        <a href="<?php echo esc_url(home_url('/')); ?>" class="hover:text-primary">Главная</a>
        <span>/</span>
        <span class="text-foreground"><?php the_title(); ?></span>
    </nav>

    <h1 class="text-3xl md:text-4xl font-bold"><?php the_title(); ?></h1>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="rounded-2xl border bg-card p-6 space-y-4 shadow-xs">
            <h2 class="text-xl font-bold">Наши контакты</h2>
            <div class="space-y-3 text-sm">
                <div>
                    <div class="text-muted-foreground text-xs">Телефон</div>
                    <a href="tel:<?php echo esc_attr(preg_replace('/[^\d+]/', '', $phone)); ?>" class="text-lg font-bold text-primary"><?php echo esc_html($phone); ?></a>
                </div>
                <div>
                    <div class="text-muted-foreground text-xs">Email</div>
                    <a href="mailto:<?php echo esc_attr($email); ?>" class="font-medium hover:text-primary"><?php echo esc_html($email); ?></a>
                </div>
                <div>
                    <div class="text-muted-foreground text-xs">Адрес офиса</div>
                    <div class="font-medium"><?php echo esc_html($address); ?></div>
                </div>
                <div>
                    <div class="text-muted-foreground text-xs">Режим работы</div>
                    <div><?php echo esc_html($hours_wd); ?></div>
                    <div><?php echo esc_html($hours_we); ?></div>
                </div>
                <?php if ($legal_name !== '' || $inn !== '' || $ogrn !== '') : ?>
                    <div class="pt-2 border-t text-xs text-muted-foreground space-y-0.5">
                        <div class="font-semibold text-foreground">Реквизиты</div>
                        <?php if ($legal_name !== '') : ?>
                            <div><?php echo esc_html($legal_name); ?></div>
                        <?php endif; ?>
                        <?php if ($inn !== '' || $ogrn !== '') : ?>
                            <div>
                                <?php echo $inn !== '' ? 'ИНН: ' . esc_html($inn) : ''; ?>
                                <?php echo ($inn !== '' && $ogrn !== '') ? ' • ' : ''; ?>
                                <?php echo $ogrn !== '' ? 'ОГРН: ' . esc_html($ogrn) : ''; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
            <button type="button" data-open-callback class="w-full rounded-lg bg-primary px-4 py-2.5 text-sm font-semibold text-primary-foreground cursor-pointer">
                Заказать обратный звонок
            </button>
        </div>

        <div class="lg:col-span-2 rounded-2xl border bg-card overflow-hidden shadow-xs min-h-[380px]">
            <?php
            if ($iframe !== '') {
                echo $iframe; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            }
            ?>
        </div>
    </div>

    <?php while (have_posts()) : the_post(); ?>
        <?php if (get_the_content() !== '') : ?>
            <div class="rounded-2xl border bg-card p-6 prose max-w-none dark:prose-invert">
                <?php the_content(); ?>
            </div>
        <?php endif; ?>
    <?php endwhile; ?>
</main>
<?php
get_footer();
