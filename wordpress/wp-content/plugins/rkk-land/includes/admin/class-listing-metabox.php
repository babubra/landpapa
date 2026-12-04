<?php
/**
 * Метабоксы для редактирования Объявлений (rkk_listing), Риэлторов (rkk_realtor) и Заявок (rkk_lead).
 */

declare(strict_types=1);

namespace RkkLand\Admin;

use RkkLand\Listing_Service;
use RkkLand\Plot_Repository;
use RkkLand\Post_Types;

if (!defined('ABSPATH')) {
    exit;
}

class Listing_Metabox
{
    public static function register(): void
    {
        add_filter('use_block_editor_for_post_type', static function (bool $use, string $post_type): bool {
            return $post_type === Post_Types::CPT_LISTING ? false : $use;
        }, 10, 2);

        add_action('add_meta_boxes', [self::class, 'add_boxes']);
        add_action('save_post_' . Post_Types::CPT_LISTING, [self::class, 'save_listing']);
        add_action('save_post_' . Post_Types::CPT_REALTOR, [self::class, 'save_realtor']);
        add_action('save_post_' . Post_Types::CPT_LEAD, [self::class, 'save_lead']);
    }

    public static function add_boxes(): void
    {
        add_meta_box('rkk_listing_params', 'Параметры объявления и DaData-локация', [self::class, 'render_listing_params'], Post_Types::CPT_LISTING, 'normal', 'high');
        add_meta_box('rkk_listing_plots', 'Привязанные кадастровые участки (1 → N)', [self::class, 'render_listing_plots'], Post_Types::CPT_LISTING, 'normal', 'high');
        add_meta_box('rkk_listing_gallery', 'Галерея фотографий', [self::class, 'render_listing_gallery'], Post_Types::CPT_LISTING, 'side', 'default');

        add_meta_box('rkk_realtor_meta', 'Контакты риэлтора', [self::class, 'render_realtor_meta'], Post_Types::CPT_REALTOR, 'normal', 'high');
        add_meta_box('rkk_lead_meta', 'Данные заявки (Лида)', [self::class, 'render_lead_meta'], Post_Types::CPT_LEAD, 'normal', 'high');
    }

    public static function render_listing_params(\WP_Post $post): void
    {
        wp_nonce_field('rkk_listing_meta', 'rkk_listing_meta_nonce');

        $is_featured = get_post_meta($post->ID, '_rkk_is_featured', true) === '1';
        $is_near_sea = get_post_meta($post->ID, '_rkk_near_sea', true) === '1';
        $sea_dist_km = Plot_Repository::get_listing_distance_to_sea_km($post->ID);
        $realtor_id  = (int) get_post_meta($post->ID, '_rkk_realtor_id', true);
        $realtors    = get_posts(['post_type' => Post_Types::CPT_REALTOR, 'post_status' => 'publish', 'numberposts' => 100]);
        $loc         = Listing_Service::get_primary_location($post->ID);
        ?>
        <table class="form-table">
            <tr>
                <th>Специальное предложение</th>
                <td>
                    <label>
                        <input type="checkbox" name="rkk_is_featured" value="1" <?php checked($is_featured); ?>>
                        Показывать в блоке «Популярные участки» на главной
                    </label>
                </td>
            </tr>
            <tr>
                <th>У моря (≤ <?php echo esc_html((string) Plot_Repository::NEAR_SEA_MAX_KM); ?> км)</th>
                <td>
                    <label>
                        <input type="checkbox" name="rkk_near_sea" value="1" <?php checked($is_near_sea); ?>>
                        Показывать в подборке «Участки у моря» (<code>/catalog/u-morya/</code>)
                    </label>
                    <?php if ($sea_dist_km !== null) : ?>
                        <p class="description">
                            Фактическое расстояние до Балтийского моря по координатам: <strong><?php echo esc_html(number_format($sea_dist_km, 1, ',', ' ')); ?> км</strong>.
                        </p>
                    <?php endif; ?>
                </td>
            </tr>
            <tr>
                <th><label for="rkk_realtor_id">Риэлтор (контакт)</label></th>
                <td>
                    <select name="rkk_realtor_id" id="rkk_realtor_id" class="regular-text">
                        <option value="">— Использовать общие контакты сайта —</option>
                        <?php foreach ($realtors as $r) : ?>
                            <option value="<?php echo esc_attr((string) $r->ID); ?>" <?php selected($realtor_id, (int) $r->ID); ?>>
                                <?php echo esc_html($r->post_title . ' (' . get_post_meta($r->ID, '_rkk_realtor_phone', true) . ')'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </td>
            </tr>
            <tr>
                <th><label for="rkk-dadata-search">Быстрый выбор локации (DaData)</label></th>
                <td>
                    <input type="text" id="rkk-dadata-search" class="regular-text" placeholder="Начните вводить посёлок или город (например: Поддубное)...">
                    <div id="rkk-dadata-results" class="rkk-dadata-dropdown"></div>
                    <p class="description">
                        Текущая локация: <strong id="rkk-current-location"><?php echo esc_html($loc ? $loc['full_label'] : 'не задана'); ?></strong>
                        <input type="hidden" name="rkk_resolved_location_id" id="rkk-resolved-location-id" value="">
                    </p>
                </td>
            </tr>
            <tr>
                <th>Сводка (пересчитывается автоматически)</th>
                <td>
                    Активных участков: <strong><?php echo esc_html((string) (int) get_post_meta($post->ID, '_rkk_plots_count', true)); ?></strong> &nbsp;|&nbsp;
                    Цена: <strong><?php echo esc_html(Listing_Service::format_price_range($post->ID)); ?></strong> &nbsp;|&nbsp;
                    Площадь: <strong><?php echo esc_html(Listing_Service::format_area_range($post->ID, true)); ?></strong>
                </td>
            </tr>
        </table>
        <?php
    }

    public static function render_listing_plots(\WP_Post $post): void
    {
        $plots = Plot_Repository::get_by_listing($post->ID, null, true);
        ?>
        <div id="rkk-listing-plots-box" data-listing-id="<?php echo esc_attr((string) $post->ID); ?>">
            <!-- 1. Привязать существующий участок из реестра -->
            <div style="margin-bottom:12px;padding:10px 12px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:6px;">
                <label for="rkk-existing-plot-search" style="display:block;font-weight:600;margin-bottom:6px;">🔎 Привязать существующий участок из реестра</label>
                <input type="text" id="rkk-existing-plot-search" placeholder="Введите кадастровый номер или посёлок (например: 39:03: или Синявино)..." class="large-text">
                <div id="rkk-existing-plot-results" class="rkk-dadata-dropdown" style="max-width:100%;"></div>
            </div>

            <!-- 2. Или добавить новый по кадастровому номеру из NSPD -->
            <div style="display:flex;gap:8px;margin-bottom:12px;flex-wrap:wrap;align-items:center;">
                <input type="text" id="rkk-quick-cadastral" placeholder="Новый кадастровый номер (39:03:...)" class="regular-text">
                <input type="number" id="rkk-quick-price" placeholder="Цена ₽" style="width:140px;">
                <button type="button" class="button button-primary" id="rkk-btn-quick-add-plot">🛰️ Загрузить из NSPD и привязать</button>
                <a href="<?php echo esc_url(admin_url('admin.php?page=rkk-land')); ?>" class="button" target="_blank">Открыть весь реестр</a>
            </div>
            <div id="rkk-quick-plot-msg" style="margin-bottom:8px;"></div>

            <table class="wp-list-table widefat fixed striped">
                <thead>
                    <tr>
                        <th>Кадастровый номер</th>
                        <th style="width:100px;">Площадь</th>
                        <th style="width:130px;">Цена</th>
                        <th style="width:110px;">Статус</th>
                        <th style="width:85px;">Полигон</th>
                        <th style="width:100px;">Действие</th>
                    </tr>
                </thead>
                <tbody id="rkk-listing-plots-tbody">
                    <?php if (empty($plots)) : ?>
                        <tr><td colspan="6">К этому объявлению пока не привязано ни одного участка.</td></tr>
                    <?php else : ?>
                        <?php foreach ($plots as $p) : ?>
                            <tr data-plot-id="<?php echo esc_attr((string) $p['id']); ?>">
                                <td><strong><?php echo esc_html($p['cadastral_number'] ?: ('#' . $p['id'])); ?></strong><br><small><?php echo esc_html((string) $p['address']); ?></small></td>
                                <td><?php echo esc_html(Listing_Service::format_sotki($p['area'])); ?></td>
                                <td><?php echo esc_html(Listing_Service::format_price($p['price_public'])); ?></td>
                                <td><?php echo esc_html($p['status']); ?></td>
                                <td><?php echo $p['has_geometry'] ? '✅ Да' : '—'; ?></td>
                                <td><button type="button" class="button button-small rkk-btn-unlink-plot" data-id="<?php echo esc_attr((string) $p['id']); ?>">Отвязать</button></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php
    }

    public static function render_listing_gallery(\WP_Post $post): void
    {
        $raw = (string) get_post_meta($post->ID, '_rkk_gallery_ids', true);
        $ids = array_values(array_filter(array_map('intval', explode(',', $raw))));
        ?>
        <div id="rkk-gallery-wrap">
            <input type="hidden" name="rkk_gallery_ids" id="rkk-gallery-ids" value="<?php echo esc_attr(implode(',', $ids)); ?>">
            <div id="rkk-gallery-list" class="rkk-gallery-grid">
                <?php foreach ($ids as $img_id) : ?>
                    <?php $src = wp_get_attachment_image_url($img_id, 'thumbnail'); ?>
                    <?php if ($src) : ?>
                        <div class="rkk-gallery-item" data-id="<?php echo esc_attr((string) $img_id); ?>">
                            <img src="<?php echo esc_url($src); ?>" alt="">
                            <button type="button" class="rkk-gallery-remove">&times;</button>
                        </div>
                    <?php endif; ?>
                <?php endforeach; ?>
            </div>
            <button type="button" class="button" id="rkk-btn-add-gallery" style="margin-top:8px;width:100%;">+ Добавить фото в галерею</button>
            <p class="description">Главное фото задаётся через «Изображение записи» ниже.</p>
        </div>
        <?php
    }

    public static function save_listing(int $post_id): void
    {
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }
        if (!isset($_POST['rkk_listing_meta_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['rkk_listing_meta_nonce'])), 'rkk_listing_meta')) {
            return;
        }
        if (!current_user_can('edit_post', $post_id)) {
            return;
        }

        update_post_meta($post_id, '_rkk_is_featured', !empty($_POST['rkk_is_featured']) ? '1' : '0');
        update_post_meta($post_id, '_rkk_near_sea', !empty($_POST['rkk_near_sea']) ? '1' : '0');
        update_post_meta($post_id, '_rkk_near_sea_manual', '1');

        $realtor_id = isset($_POST['rkk_realtor_id']) ? (int) $_POST['rkk_realtor_id'] : 0;
        if ($realtor_id > 0) {
            update_post_meta($post_id, '_rkk_realtor_id', $realtor_id);
        } else {
            delete_post_meta($post_id, '_rkk_realtor_id');
        }

        if (isset($_POST['rkk_gallery_ids'])) {
            $clean = implode(',', array_values(array_filter(array_map('intval', explode(',', sanitize_text_field(wp_unslash($_POST['rkk_gallery_ids'])))))));
            update_post_meta($post_id, '_rkk_gallery_ids', $clean);
        }

        if (!empty($_POST['rkk_resolved_location_id'])) {
            $loc_id = (int) $_POST['rkk_resolved_location_id'];
            if ($loc_id > 0) {
                wp_set_object_terms($post_id, [$loc_id], Post_Types::TAX_LOCATION, false);
            }
        }

        Plot_Repository::sync_listing_aggregates($post_id);
    }

    public static function render_realtor_meta(\WP_Post $post): void
    {
        wp_nonce_field('rkk_realtor_meta', 'rkk_realtor_meta_nonce');
        $phone  = (string) get_post_meta($post->ID, '_rkk_realtor_phone', true);
        $email  = (string) get_post_meta($post->ID, '_rkk_realtor_email', true);
        $active = get_post_meta($post->ID, '_rkk_realtor_is_active', true);
        $is_act = ($active === '' || $active === '1');
        ?>
        <table class="form-table">
            <tr><th><label>Телефон для публикации</label></th><td><input type="text" name="rkk_realtor_phone" value="<?php echo esc_attr($phone); ?>" class="regular-text" placeholder="+7 (900) 000-00-00"></td></tr>
            <tr><th><label>Email</label></th><td><input type="email" name="rkk_realtor_email" value="<?php echo esc_attr($email); ?>" class="regular-text"></td></tr>
            <tr><th>Активен</th><td><label><input type="checkbox" name="rkk_realtor_is_active" value="1" <?php checked($is_act); ?>> Доступен для выбора в объявлениях</label></td></tr>
        </table>
        <?php
    }

    public static function save_realtor(int $post_id): void
    {
        if (!isset($_POST['rkk_realtor_meta_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['rkk_realtor_meta_nonce'])), 'rkk_realtor_meta')) {
            return;
        }
        update_post_meta($post_id, '_rkk_realtor_phone', sanitize_text_field(wp_unslash($_POST['rkk_realtor_phone'] ?? '')));
        update_post_meta($post_id, '_rkk_realtor_email', sanitize_email(wp_unslash($_POST['rkk_realtor_email'] ?? '')));
        update_post_meta($post_id, '_rkk_realtor_is_active', !empty($_POST['rkk_realtor_is_active']) ? '1' : '0');
    }

    public static function render_lead_meta(\WP_Post $post): void
    {
        wp_nonce_field('rkk_lead_meta', 'rkk_lead_meta_nonce');
        $name    = (string) get_post_meta($post->ID, '_rkk_lead_name', true);
        $phone   = (string) get_post_meta($post->ID, '_rkk_lead_phone', true);
        $comment = (string) get_post_meta($post->ID, '_rkk_lead_comment', true);
        $source  = (string) get_post_meta($post->ID, '_rkk_lead_source_url', true);
        $ip      = (string) get_post_meta($post->ID, '_rkk_lead_ip', true);
        $status  = (string) get_post_meta($post->ID, '_rkk_lead_status', true) ?: 'new';
        ?>
        <table class="form-table">
            <tr><th>Имя клиента</th><td><input type="text" name="rkk_lead_name" value="<?php echo esc_attr($name); ?>" class="regular-text"></td></tr>
            <tr><th>Телефон</th><td><input type="text" name="rkk_lead_phone" value="<?php echo esc_attr($phone); ?>" class="regular-text"></td></tr>
            <tr><th>Комментарий</th><td><textarea name="rkk_lead_comment" rows="3" class="large-text"><?php echo esc_textarea($comment); ?></textarea></td></tr>
            <tr>
                <th>Статус обработки</th>
                <td>
                    <select name="rkk_lead_status">
                        <option value="new" <?php selected($status, 'new'); ?>>Новый</option>
                        <option value="processing" <?php selected($status, 'processing'); ?>>В работе</option>
                        <option value="completed" <?php selected($status, 'completed'); ?>>Завершён</option>
                        <option value="rejected" <?php selected($status, 'rejected'); ?>>Отклонён</option>
                    </select>
                </td>
            </tr>
            <tr><th>Источник</th><td><?php echo $source ? '<a href="' . esc_url($source) . '" target="_blank">' . esc_html($source) . '</a>' : '—'; ?></td></tr>
            <tr><th>IP-адрес</th><td><code><?php echo esc_html($ip ?: '—'); ?></code></td></tr>
        </table>
        <?php
    }

    public static function save_lead(int $post_id): void
    {
        if (!isset($_POST['rkk_lead_meta_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['rkk_lead_meta_nonce'])), 'rkk_lead_meta')) {
            return;
        }
        update_post_meta($post_id, '_rkk_lead_name', sanitize_text_field(wp_unslash($_POST['rkk_lead_name'] ?? '')));
        update_post_meta($post_id, '_rkk_lead_phone', sanitize_text_field(wp_unslash($_POST['rkk_lead_phone'] ?? '')));
        update_post_meta($post_id, '_rkk_lead_comment', sanitize_textarea_field(wp_unslash($_POST['rkk_lead_comment'] ?? '')));
        update_post_meta($post_id, '_rkk_lead_status', sanitize_text_field(wp_unslash($_POST['rkk_lead_status'] ?? 'new')));
    }
}
