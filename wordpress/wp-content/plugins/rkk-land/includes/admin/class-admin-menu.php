<?php
/**
 * Меню и страницы админки «РКК Земля» в wp-admin.
 */

declare(strict_types=1);

namespace RkkLand\Admin;

use RkkLand\Listing_Service;
use RkkLand\Post_Types;
use RkkLand\Services\Feed_Generator;
use RkkLand\Services\IndexNow;
use RkkLand\Settings;

if (!defined('ABSPATH')) {
    exit;
}

class Admin_Menu
{
    public static function register(): void
    {
        add_action('admin_menu', [self::class, 'register_pages']);
        add_action('admin_enqueue_scripts', [self::class, 'enqueue_assets']);
    }

    public static function register_pages(): void
    {
        add_menu_page(
            'РКК Земля',
            'РКК Земля',
            'edit_posts',
            'rkk-land',
            [self::class, 'render_plots_page'],
            'dashicons-admin-multisite',
            24
        );

        add_submenu_page(
            'rkk-land',
            'Участки (Кадастр)',
            'Участки (Кадастр)',
            'edit_posts',
            'rkk-land',
            [self::class, 'render_plots_page']
        );

        add_submenu_page(
            'rkk-land',
            'Карта участков',
            'Карта участков',
            'edit_posts',
            'rkk-land-map',
            [self::class, 'render_map_page']
        );

        add_submenu_page(
            'rkk-land',
            'Владельцы участков',
            'Владельцы',
            'edit_posts',
            'rkk-land-owners',
            [self::class, 'render_owners_page']
        );

        add_submenu_page(
            'rkk-land',
            'Настройки РКК Земля',
            'Настройки',
            'manage_options',
            'rkk-land-settings',
            [self::class, 'render_settings_page']
        );
    }

    public static function enqueue_assets(string $hook): void
    {
        $is_rkk_page = str_contains($hook, 'rkk-land');
        $screen      = get_current_screen();
        $is_listing  = $screen && $screen->post_type === Post_Types::CPT_LISTING;

        if (!$is_rkk_page && !$is_listing) {
            return;
        }

        $ver_css = file_exists(RKK_LAND_DIR . 'assets/css/admin.css') ? (string) filemtime(RKK_LAND_DIR . 'assets/css/admin.css') : RKK_LAND_VERSION;
        $ver_pl  = file_exists(RKK_LAND_DIR . 'assets/js/admin-plots.js') ? (string) filemtime(RKK_LAND_DIR . 'assets/js/admin-plots.js') : RKK_LAND_VERSION;
        $ver_map = file_exists(RKK_LAND_DIR . 'assets/js/admin-map.js') ? (string) filemtime(RKK_LAND_DIR . 'assets/js/admin-map.js') : RKK_LAND_VERSION;
        $ver_lst = file_exists(RKK_LAND_DIR . 'assets/js/admin-listing.js') ? (string) filemtime(RKK_LAND_DIR . 'assets/js/admin-listing.js') : RKK_LAND_VERSION;

        wp_enqueue_style('rkk-admin-css', RKK_LAND_URL . 'assets/css/admin.css', [], $ver_css);

        $common_data = [
            'restUrl'   => esc_url_raw(rest_url('rkk/v1/admin')),
            'nonce'     => wp_create_nonce('wp_rest'),
            'landUses'  => self::get_terms_simple(Post_Types::TAX_LAND_USE),
            'landCats'  => self::get_terms_simple(Post_Types::TAX_LAND_CATEGORY),
            'listings'  => self::get_listings_simple(),
        ];

        if ($hook === 'toplevel_page_rkk-land' || $hook === 'rkk-zemlya_page_rkk-land-owners' || str_ends_with($hook, 'rkk-land-owners')) {
            wp_enqueue_script('rkk-admin-plots', RKK_LAND_URL . 'assets/js/admin-plots.js', [], $ver_pl, true);
            wp_localize_script('rkk-admin-plots', 'RkkAdmin', $common_data);
        }

        if (str_ends_with($hook, 'rkk-land-map')) {
            wp_enqueue_style('leaflet-css', RKK_LAND_URL . 'assets/vendor/leaflet/leaflet.css', [], '1.9.4');
            wp_enqueue_script('leaflet-js', RKK_LAND_URL . 'assets/vendor/leaflet/leaflet.js', [], '1.9.4', true);
            wp_enqueue_script('rkk-admin-map', RKK_LAND_URL . 'assets/js/admin-map.js', ['leaflet-js'], $ver_map, true);
            wp_localize_script('rkk-admin-map', 'RkkAdmin', $common_data);
        }

        if (str_ends_with($hook, 'rkk-land-settings')) {
            wp_enqueue_media();
            wp_enqueue_script('rkk-admin-plots', RKK_LAND_URL . 'assets/js/admin-plots.js', [], $ver_pl, true);
            wp_localize_script('rkk-admin-plots', 'RkkAdmin', $common_data);
        }

        if ($is_listing) {
            wp_enqueue_media();
            wp_enqueue_script('rkk-admin-listing', RKK_LAND_URL . 'assets/js/admin-listing.js', ['jquery'], $ver_lst, true);
            wp_localize_script('rkk-admin-listing', 'RkkAdmin', $common_data);
        }
    }

    /**
     * Страница «Участки (Кадастр)».
     */
    public static function render_plots_page(): void
    {
        $land_uses = self::get_terms_simple(Post_Types::TAX_LAND_USE);
        $land_cats = self::get_terms_simple(Post_Types::TAX_LAND_CATEGORY);
        $listings  = self::get_listings_simple();
        ?>
        <div class="wrap rkk-wrap">
            <div class="rkk-header">
                <div>
                    <h1>Реестр земельных участков (Кадастр)</h1>
                    <p class="description">Управление кадастровыми участками, геометрией NSPD и привязкой к объявлениям.</p>
                </div>
                <div class="rkk-header-actions">
                    <button type="button" class="button" id="rkk-btn-open-import">📥 Массовый импорт JSON</button>
                    <button type="button" class="button button-primary" id="rkk-btn-add-plot">+ Добавить участок</button>
                </div>
            </div>

            <!-- Фильтры -->
            <div class="rkk-card rkk-filters">
                <input type="text" id="rkk-filter-search" placeholder="Поиск по кадастровому номеру, адресу, комментарию..." class="regular-text">
                <select id="rkk-filter-status">
                    <option value="">Все статусы</option>
                    <option value="active">🟢 В продаже</option>
                    <option value="reserved">🟠 Забронирован</option>
                    <option value="sold">🔴 Продан</option>
                </select>
                <select id="rkk-filter-land-use">
                    <option value="">Все ВРИ</option>
                    <?php foreach ($land_uses as $u) : ?>
                        <option value="<?php echo esc_attr((string) $u['id']); ?>"><?php echo esc_html($u['name']); ?></option>
                    <?php endforeach; ?>
                </select>
                <select id="rkk-filter-geometry">
                    <option value="">Геометрия: любая</option>
                    <option value="1">С полигоном</option>
                    <option value="0">Без полигона</option>
                </select>
                <select id="rkk-filter-listing">
                    <option value="">Объявление: любое</option>
                    <option value="none">Без объявления</option>
                    <?php foreach ($listings as $l) : ?>
                        <option value="<?php echo esc_attr((string) $l['id']); ?>">#<?php echo esc_html((string) $l['id']); ?> — <?php echo esc_html($l['title']); ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="button" class="button" id="rkk-btn-apply-filters">Найти</button>
            </div>

            <!-- Панель массовых действий -->
            <div class="rkk-card rkk-bulk-bar" id="rkk-bulk-bar" style="display:none;">
                <span>Выбрано: <strong id="rkk-selected-count">0</strong></span>
                <button type="button" class="button button-primary" id="rkk-btn-bulk-create-listing">✨ Создать объявление из выбранных</button>
                <span style="color:#cbd5e1;">|</span>
                <input type="text" id="rkk-bulk-listing-search" placeholder="Поиск объявления (ID, посёлок)..." style="width:210px;">
                <select id="rkk-bulk-listing-select" style="max-width:300px;">
                    <option value="">— Привязать к объявлению —</option>
                    <option value="0">Отвязать от объявления</option>
                    <?php foreach ($listings as $l) : ?>
                        <option value="<?php echo esc_attr((string) $l['id']); ?>">#<?php echo esc_html((string) $l['id']); ?> — <?php echo esc_html($l['title']); ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="button" class="button" id="rkk-btn-bulk-assign">Привязать</button>
                <select id="rkk-bulk-status-select">
                    <option value="">— Сменить статус —</option>
                    <option value="active">В продаже</option>
                    <option value="reserved">Забронирован</option>
                    <option value="sold">Продан</option>
                </select>
                <button type="button" class="button" id="rkk-btn-bulk-status">Сменить статус</button>
                <button type="button" class="button button-link-delete" id="rkk-btn-bulk-delete">Удалить выбранные</button>
            </div>

            <!-- Таблица участков -->
            <div class="rkk-card">
                <table class="wp-list-table widefat fixed striped rkk-table">
                    <thead>
                        <tr>
                            <th style="width:32px;"><input type="checkbox" id="rkk-select-all"></th>
                            <th style="width:175px;">Кадастровый номер</th>
                            <th>Адрес / Комментарий</th>
                            <th style="width:95px;">Площадь</th>
                            <th style="width:125px;">Цена (публ.)</th>
                            <th style="width:100px;">ВРИ</th>
                            <th style="width:110px;">Статус</th>
                            <th style="width:80px;">Полигон</th>
                            <th style="width:160px;">Объявление</th>
                            <th style="width:110px;">Действия</th>
                        </tr>
                    </thead>
                    <tbody id="rkk-plots-tbody">
                        <tr><td colspan="10">Загрузка участков...</td></tr>
                    </tbody>
                </table>
                <div class="rkk-pagination" id="rkk-plots-pagination"></div>
            </div>
        </div>

        <!-- Модалка создания / редактирования участка -->
        <div class="rkk-modal" id="rkk-plot-modal" style="display:none;">
            <div class="rkk-modal-backdrop"></div>
            <div class="rkk-modal-content">
                <div class="rkk-modal-header">
                    <h2 id="rkk-plot-modal-title">Новый участок</h2>
                    <button type="button" class="rkk-modal-close">&times;</button>
                </div>
                <form id="rkk-plot-form" class="rkk-form-grid">
                    <input type="hidden" id="plot-id" value="">
                    <div class="rkk-field rkk-col-2">
                        <label>Кадастровый номер</label>
                        <div class="rkk-inline-group">
                            <input type="text" id="plot-cadastral" placeholder="39:03:060012:123" class="regular-text">
                            <button type="button" class="button" id="rkk-btn-nspd-fetch">🛰️ Загрузить из NSPD</button>
                        </div>
                        <small id="rkk-nspd-feedback" class="rkk-help"></small>
                    </div>
                    <div class="rkk-field">
                        <label>Статус</label>
                        <select id="plot-status">
                            <option value="active">В продаже</option>
                            <option value="reserved">Забронирован</option>
                            <option value="sold">Продан</option>
                        </select>
                    </div>
                    <div class="rkk-field">
                        <label>Площадь (м²)</label>
                        <input type="number" step="0.01" id="plot-area" placeholder="1000">
                    </div>
                    <div class="rkk-field">
                        <label>Цена публичная (₽)</label>
                        <input type="number" id="plot-price-public" placeholder="1500000">
                    </div>
                    <div class="rkk-field">
                        <label>Цена приватная (₽)</label>
                        <input type="number" id="plot-price-private" placeholder="1300000">
                    </div>
                    <div class="rkk-field">
                        <label>ВРИ (Назначение)</label>
                        <select id="plot-land-use">
                            <option value="">— Не указано —</option>
                            <?php foreach ($land_uses as $u) : ?>
                                <option value="<?php echo esc_attr((string) $u['id']); ?>"><?php echo esc_html($u['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="rkk-field">
                        <label>Категория земель</label>
                        <select id="plot-land-cat">
                            <option value="">— Не указано —</option>
                            <?php foreach ($land_cats as $c) : ?>
                                <option value="<?php echo esc_attr((string) $c['id']); ?>"><?php echo esc_html($c['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="rkk-field rkk-col-2">
                        <label>Привязка к объявлению</label>
                        <input type="text" id="plot-listing-search" placeholder="Поиск объявления по ID или посёлку (например: Синявино или 1245)..." style="margin-bottom:6px;">
                        <select id="plot-listing-id">
                            <option value="">— Без объявления —</option>
                            <?php foreach ($listings as $l) : ?>
                                <option value="<?php echo esc_attr((string) $l['id']); ?>">#<?php echo esc_html((string) $l['id']); ?> — <?php echo esc_html($l['title']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="rkk-field rkk-col-2">
                        <label>Адрес</label>
                        <input type="text" id="plot-address" placeholder="Калининградская обл., Гурьевский р-н...">
                    </div>
                    <div class="rkk-field rkk-col-2">
                        <label>Комментарий</label>
                        <textarea id="plot-comment" rows="2"></textarea>
                    </div>
                    <div class="rkk-field rkk-col-2">
                        <label>Координаты полигона JSON (<code>[[lat, lon], ...]</code>)</label>
                        <textarea id="plot-polygon" rows="3" placeholder="Заполняется автоматически из NSPD"></textarea>
                    </div>
                    <div class="rkk-modal-footer rkk-col-2">
                        <button type="button" class="button rkk-modal-close">Отмена</button>
                        <button type="submit" class="button button-primary">Сохранить участок</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Модалка массового импорта JSON -->
        <div class="rkk-modal" id="rkk-import-modal" style="display:none;">
            <div class="rkk-modal-backdrop"></div>
            <div class="rkk-modal-content">
                <div class="rkk-modal-header">
                    <h2>Массовый импорт участков (JSON + NSPD)</h2>
                    <button type="button" class="rkk-modal-close">&times;</button>
                </div>
                <div class="rkk-import-body">
                    <p>Загрузите JSON-файл с массивом объектов (обязательное поле <code>cadastral_number</code>; опционально: <code>price_public</code>, <code>area</code>, <code>address</code>, <code>land_use</code>, <code>comment</code>).</p>
                    <input type="file" id="rkk-import-file" accept=".json,application/json">
                    <label style="display:block;margin:10px 0;">
                        <input type="checkbox" id="rkk-import-fetch-nspd" checked> Подгружать границы и площадь из NSPD (Росреестр)
                    </label>
                    <div id="rkk-import-preview" style="display:none;margin:10px 0;">
                        Найдено участков в файле: <strong id="rkk-import-count">0</strong>
                    </div>
                    <div class="rkk-progress-wrap" id="rkk-import-progress-wrap" style="display:none;">
                        <div class="rkk-progress-bar"><div id="rkk-import-progress-fill" style="width:0%"></div></div>
                        <div id="rkk-import-status-text" style="margin-top:6px;font-size:12px;"></div>
                    </div>
                    <div id="rkk-import-logs" class="rkk-import-logs"></div>
                </div>
                <div class="rkk-modal-footer">
                    <button type="button" class="button rkk-modal-close">Закрыть</button>
                    <button type="button" class="button button-primary" id="rkk-btn-start-import" disabled>Начать импорт</button>
                </div>
            </div>
        </div>
        <?php
    }

    /**
     * Страница «Карта участков» (Leaflet + полигоны + кластеры).
     */
    public static function render_map_page(): void
    {
        ?>
        <div class="wrap rkk-wrap">
            <div class="rkk-header">
                <div>
                    <h1>Карта участков (Полигоны)</h1>
                    <p class="description">Зелёный — в продаже, оранжевый — забронирован, красный — продан. Приблизьте карту (zoom ≥ 13) для отображения полигонов.</p>
                </div>
                <div class="rkk-header-actions">
                    <span id="rkk-admin-map-stats" class="rkk-badge">Загрузка...</span>
                </div>
            </div>
            <div class="rkk-card" style="padding:0;overflow:hidden;">
                <div id="rkk-admin-map" style="height:75vh;min-height:520px;width:100%;"></div>
            </div>
        </div>
        <?php
    }

    /**
     * Страница «Владельцы» (приватный справочник).
     */
    public static function render_owners_page(): void
    {
        ?>
        <div class="wrap rkk-wrap" id="rkk-owners-app">
            <div class="rkk-header">
                <div>
                    <h1>Владельцы участков (Приватный реестр)</h1>
                    <p class="description">Контактная информация собственников доступна только сотрудникам в админке.</p>
                </div>
                <button type="button" class="button button-primary" id="rkk-btn-add-owner">+ Добавить владельца</button>
            </div>
            <div class="rkk-card">
                <table class="wp-list-table widefat fixed striped">
                    <thead>
                        <tr>
                            <th>ФИО</th>
                            <th style="width:180px;">Телефон</th>
                            <th style="width:220px;">Email</th>
                            <th>Заметки</th>
                            <th style="width:140px;">Действия</th>
                        </tr>
                    </thead>
                    <tbody id="rkk-owners-tbody">
                        <tr><td colspan="5">Загрузка...</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
        <?php
    }

    /**
     * Страница «Настройки РКК Земля».
     */
    public static function render_settings_page(): void
    {
        if (!current_user_can('manage_options')) {
            return;
        }

        $saved_notice    = false;
        $indexnow_notice = null;
        $feeds_cleared   = false;
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['rkk_settings_nonce']) && wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['rkk_settings_nonce'])), 'rkk_save_settings')) {
            if (isset($_POST['rkk_indexnow_ping'])) {
                $indexnow_notice = IndexNow::ping_priority_pages();
            } elseif (isset($_POST['rkk_feeds_clear'])) {
                Feed_Generator::clear_cache();
                $feeds_cleared = true;
            } else {
                $raw = isset($_POST['rkk']) && is_array($_POST['rkk']) ? wp_unslash($_POST['rkk']) : [];
                Settings::update($raw);
                Feed_Generator::clear_cache();
                $saved_notice = true;
            }
        }

        $s            = Settings::all();
        $indexnow_key = IndexNow::get_key();
        $indexnow_url = IndexNow::key_location_url();
        $indexnow_log = IndexNow::get_last_log();
        $feed_urls    = Feed_Generator::get_feed_urls();
        $feed_stats   = Feed_Generator::get_stats();
        ?>
        <div class="wrap rkk-wrap">
            <h1>Настройки РКК Земля</h1>
            <?php if ($saved_notice) : ?>
                <div class="notice notice-success is-dismissible"><p>Настройки сохранены (кэш XML-фидов сброшен).</p></div>
            <?php endif; ?>
            <?php if ($feeds_cleared) : ?>
                <div class="notice notice-success is-dismissible"><p>Кэш всех XML-фидов очищен — при следующем обращении они пересоберутся из актуальной базы.</p></div>
            <?php endif; ?>
            <?php if ($indexnow_notice !== null) : ?>
                <div class="notice <?php echo !empty($indexnow_notice['ok']) ? 'notice-success' : 'notice-warning'; ?> is-dismissible">
                    <p><strong>IndexNow:</strong> <?php echo esc_html((string) ($indexnow_notice['message'] ?? '')); ?> (URL: <?php echo (int) ($indexnow_notice['count'] ?? 0); ?>)</p>
                </div>
            <?php endif; ?>

            <form method="post" class="rkk-settings-form">
                <?php wp_nonce_field('rkk_save_settings', 'rkk_settings_nonce'); ?>

                <div class="rkk-card">
                    <h2>🌐 Сайт и контакты</h2>
                    <table class="form-table">
                        <tr><th>Название бренда</th><td><input type="text" name="rkk[site_name]" value="<?php echo esc_attr($s['site_name']); ?>" class="regular-text"></td></tr>
                        <tr><th>Подзаголовок</th><td><input type="text" name="rkk[site_subtitle]" value="<?php echo esc_attr($s['site_subtitle']); ?>" class="regular-text"></td></tr>
                        <tr><th>Meta Title по умолчанию</th><td><input type="text" name="rkk[site_title]" value="<?php echo esc_attr($s['site_title']); ?>" class="large-text"></td></tr>
                        <tr><th>Meta Description</th><td><textarea name="rkk[site_description]" rows="2" class="large-text"><?php echo esc_textarea($s['site_description']); ?></textarea></td></tr>
                        <tr><th>Телефон</th><td><input type="text" name="rkk[site_phone]" value="<?php echo esc_attr($s['site_phone']); ?>" class="regular-text"></td></tr>
                        <tr><th>Email</th><td><input type="email" name="rkk[site_email]" value="<?php echo esc_attr($s['site_email']); ?>" class="regular-text"></td></tr>
                        <tr><th>Адрес офиса</th><td><input type="text" name="rkk[site_address]" value="<?php echo esc_attr($s['site_address']); ?>" class="large-text"></td></tr>
                        <tr><th>Режим работы (будни)</th><td><input type="text" name="rkk[site_work_hours_weekdays]" value="<?php echo esc_attr($s['site_work_hours_weekdays']); ?>" class="regular-text"></td></tr>
                        <tr><th>Режим работы (выходные)</th><td><input type="text" name="rkk[site_work_hours_weekend]" value="<?php echo esc_attr($s['site_work_hours_weekend']); ?>" class="regular-text"></td></tr>
                        <tr><th>Юр. лицо / ИП (для футера и SEO)</th><td><input type="text" name="rkk[company_legal_name]" value="<?php echo esc_attr($s['company_legal_name']); ?>" class="regular-text" placeholder="ООО «РКК Земля»"></td></tr>
                        <tr><th>ИНН / ОГРН</th><td><input type="text" name="rkk[company_inn]" value="<?php echo esc_attr($s['company_inn']); ?>" class="regular-text" placeholder="ИНН"> <input type="text" name="rkk[company_ogrn]" value="<?php echo esc_attr($s['company_ogrn']); ?>" class="regular-text" placeholder="ОГРН / ОГРНИП"></td></tr>
                        <tr><th>Логотип (SVG код)</th><td><textarea name="rkk[site_logo]" rows="3" class="large-text code"><?php echo esc_textarea($s['site_logo']); ?></textarea></td></tr>
                    </table>
                </div>

                <div class="rkk-card">
                    <h2>🏡 Главная страница и контакты</h2>
                    <table class="form-table">
                        <tr><th>Заголовок Hero</th><td><input type="text" name="rkk[hero_title]" value="<?php echo esc_attr($s['hero_title']); ?>" class="large-text"></td></tr>
                        <tr><th>Подзаголовок Hero</th><td><textarea name="rkk[hero_subtitle]" rows="2" class="large-text"><?php echo esc_textarea($s['hero_subtitle']); ?></textarea></td></tr>
                        <tr><th>Фоновое фото Hero (URL)</th><td><input type="text" name="rkk[hero_image]" value="<?php echo esc_attr($s['hero_image']); ?>" class="large-text"></td></tr>
                        <tr><th>Заглушка для карточек (URL)</th><td><input type="text" name="rkk[placeholder_image]" value="<?php echo esc_attr($s['placeholder_image']); ?>" class="large-text"></td></tr>
                        <tr><th>SEO-текст на главной (HTML)</th><td><textarea name="rkk[seo_homepage_text]" rows="4" class="large-text"><?php echo esc_textarea($s['seo_homepage_text']); ?></textarea></td></tr>
                        <tr><th>Iframe карты (Контакты)</th><td><textarea name="rkk[contacts_map_iframe]" rows="3" class="large-text code"><?php echo esc_textarea($s['contacts_map_iframe']); ?></textarea></td></tr>
                    </table>
                </div>

                <div class="rkk-card">
                    <h2>🛰️ Интеграции: NSPD (Росреестр) и DaData</h2>
                    <table class="form-table">
                        <tr>
                            <th>NSPD Прокси</th>
                            <td>
                                <input type="text" id="rkk-nspd-proxy-input" name="rkk[nspd_proxy]" value="<?php echo esc_attr($s['nspd_proxy']); ?>" class="regular-text" placeholder="user:pass@host:port">
                                <button type="button" class="button" id="rkk-btn-check-proxy">Проверить прокси</button>
                                <span id="rkk-proxy-result" style="margin-left:10px;"></span>
                            </td>
                        </tr>
                        <tr><th>NSPD Таймаут (сек.)</th><td><input type="number" name="rkk[nspd_timeout]" value="<?php echo esc_attr($s['nspd_timeout']); ?>" class="small-text"></td></tr>
                        <tr><th>NSPD User-Agent</th><td><input type="text" name="rkk[nspd_user_agent]" value="<?php echo esc_attr($s['nspd_user_agent']); ?>" class="large-text" placeholder="Пусто = Chrome 145 по умолчанию"></td></tr>
                        <tr><th>DaData API ключ</th><td><input type="text" name="rkk[dadata_api_key]" value="<?php echo esc_attr($s['dadata_api_key']); ?>" class="regular-text"></td></tr>
                    </table>
                </div>

                <div class="rkk-card">
                    <h2>📧 Уведомления о заявках по Email (SMTP)</h2>
                    <table class="form-table">
                        <tr>
                            <th>Отправлять заявки на Email</th>
                            <td>
                                <input type="hidden" name="rkk[email_notify_enabled]" value="0">
                                <label>
                                    <input type="checkbox" name="rkk[email_notify_enabled]" value="1" <?php checked($s['email_notify_enabled'], '1'); ?>>
                                    <strong>Включить оповещения о новых заявках по электронной почте</strong>
                                </label>
                            </td>
                        </tr>
                        <tr>
                            <th>Адреса получателей</th>
                            <td>
                                <textarea name="rkk[email_notify_recipients]" rows="3" class="large-text" placeholder="manager1@example.com&#10;manager2@proton.me"><?php echo esc_textarea($s['email_notify_recipients']); ?></textarea>
                                <p class="description">Можно указать <strong>несколько адресов</strong> — каждый с новой строки или через запятую.</p>
                            </td>
                        </tr>
                        <tr>
                            <th>SMTP-сервер и порт</th>
                            <td>
                                <input type="text" name="rkk[smtp_host]" value="<?php echo esc_attr($s['smtp_host']); ?>" class="regular-text" placeholder="smtp.yandex.ru">
                                <input type="number" name="rkk[smtp_port]" value="<?php echo esc_attr($s['smtp_port']); ?>" class="small-text" placeholder="465">
                                <select name="rkk[smtp_encryption]">
                                    <option value="ssl" <?php selected($s['smtp_encryption'], 'ssl'); ?>>SSL (порт 465)</option>
                                    <option value="tls" <?php selected($s['smtp_encryption'], 'tls'); ?>>STARTTLS (порт 587)</option>
                                    <option value="none" <?php selected($s['smtp_encryption'], 'none'); ?>>Без шифрования</option>
                                </select>
                                <p class="description">Яндекс Почта: <code>smtp.yandex.ru</code>, порт <code>465</code>, <code>SSL</code>. Mail.ru: <code>smtp.mail.ru</code>, порт <code>465</code>, <code>SSL</code>.</p>
                            </td>
                        </tr>
                        <tr>
                            <th>SMTP Логин (почта отправителя)</th>
                            <td>
                                <input type="email" name="rkk[smtp_user]" value="<?php echo esc_attr($s['smtp_user']); ?>" class="regular-text" placeholder="your-box@yandex.ru">
                            </td>
                        </tr>
                        <tr>
                            <th>SMTP Пароль приложения</th>
                            <td>
                                <input type="password" name="rkk[smtp_password]" value="<?php echo esc_attr($s['smtp_password']); ?>" class="regular-text" autocomplete="new-password" placeholder="Пароль приложения">
                                <p class="description">Для Яндекс Почты создайте отдельный пароль приложения типа «Почта» на <a href="https://id.yandex.ru/security/app-passwords" target="_blank" rel="noopener noreferrer">id.yandex.ru/security/app-passwords</a> (обычный пароль от входа не подойдёт).</p>
                            </td>
                        </tr>
                        <tr>
                            <th>Имя и адрес отправителя</th>
                            <td>
                                <input type="text" name="rkk[smtp_from_name]" value="<?php echo esc_attr($s['smtp_from_name']); ?>" class="regular-text" placeholder="РКК Земля">
                                <input type="email" name="rkk[smtp_from_email]" value="<?php echo esc_attr($s['smtp_from_email']); ?>" class="regular-text" placeholder="Пусто = как SMTP Логин">
                                <p class="description">Для Яндекс Почты оставьте адрес отправителя пустым (Яндекс требует совпадения с SMTP-логином).</p>
                            </td>
                        </tr>
                        <tr>
                            <th>Тест отправки Email</th>
                            <td>
                                <button type="button" class="button" id="rkk-btn-check-email">Отправить тестовое письмо</button>
                                <span id="rkk-email-result" style="margin-left:10px;"></span>
                                <p class="description">Сначала нажмите «Сохранить все настройки» внизу страницы, затем запустите тест.</p>
                            </td>
                        </tr>
                    </table>
                </div>

                <div class="rkk-card">
                    <h2>📨 Уведомления Telegram</h2>
                    <table class="form-table">
                        <tr><th>Bot Token</th><td><input type="text" name="rkk[tg_bot_token]" value="<?php echo esc_attr($s['tg_bot_token']); ?>" class="regular-text"></td></tr>
                        <tr><th>Chat ID</th><td><input type="text" name="rkk[tg_chat_id]" value="<?php echo esc_attr($s['tg_chat_id']); ?>" class="regular-text"></td></tr>
                        <tr>
                            <th>Тип прокси Telegram</th>
                            <td>
                                <select name="rkk[tg_proxy_type]">
                                    <option value="http" <?php selected($s['tg_proxy_type'], 'http'); ?>>HTTP</option>
                                    <option value="socks5" <?php selected($s['tg_proxy_type'], 'socks5'); ?>>SOCKS5</option>
                                    <option value="socks5h" <?php selected($s['tg_proxy_type'], 'socks5h'); ?>>SOCKS5H</option>
                                </select>
                            </td>
                        </tr>
                        <tr><th>Прокси хост / порт</th><td><input type="text" name="rkk[tg_proxy_host]" value="<?php echo esc_attr($s['tg_proxy_host']); ?>" placeholder="host" class="regular-text"> <input type="text" name="rkk[tg_proxy_port]" value="<?php echo esc_attr($s['tg_proxy_port']); ?>" placeholder="port" class="small-text"></td></tr>
                        <tr><th>Прокси логин / пароль</th><td><input type="text" name="rkk[tg_proxy_user]" value="<?php echo esc_attr($s['tg_proxy_user']); ?>" placeholder="user" class="regular-text"> <input type="password" name="rkk[tg_proxy_password]" value="<?php echo esc_attr($s['tg_proxy_password']); ?>" placeholder="password" class="regular-text"></td></tr>
                        <tr>
                            <th>Тест отправки</th>
                            <td>
                                <button type="button" class="button" id="rkk-btn-check-telegram">Отправить тестовое сообщение</button>
                                <span id="rkk-tg-result" style="margin-left:10px;"></span>
                                <p class="description">Сначала сохраните настройки, затем нажмите тест.</p>
                            </td>
                        </tr>
                    </table>
                </div>

                <div class="rkk-card">
                    <h2>🔍 SEO-шаблоны, соцсети и аналитика</h2>
                    <table class="form-table">
                        <tr><th>H1 каталога</th><td><input type="text" name="rkk[seo_catalog_h1]" value="<?php echo esc_attr($s['seo_catalog_h1']); ?>" class="large-text"></td></tr>
                        <tr><th>Шаблон Title гео-страниц</th><td><input type="text" name="rkk[seo_geo_title_template]" value="<?php echo esc_attr($s['seo_geo_title_template']); ?>" class="large-text"><p class="description">Переменные: {location}, {location_name}</p></td></tr>
                        <tr><th>Шаблон Description гео-страниц</th><td><input type="text" name="rkk[seo_geo_description_template]" value="<?php echo esc_attr($s['seo_geo_description_template']); ?>" class="large-text"></td></tr>
                        <tr><th>Шаблон Title объявления</th><td><input type="text" name="rkk[seo_listing_title_template]" value="<?php echo esc_attr($s['seo_listing_title_template']); ?>" class="large-text"><p class="description">Переменные: {title}, {price}, {area}, {location}, {cadastral}, {purpose}</p></td></tr>
                        <tr><th>Шаблон Description объявления</th><td><input type="text" name="rkk[seo_listing_description_template]" value="<?php echo esc_attr($s['seo_listing_description_template']); ?>" class="large-text"></td></tr>
                        <tr><th>VK URL</th><td><input type="url" name="rkk[org_vk_url]" value="<?php echo esc_attr($s['org_vk_url']); ?>" class="regular-text"></td></tr>
                        <tr><th>Telegram URL</th><td><input type="url" name="rkk[org_telegram_url]" value="<?php echo esc_attr($s['org_telegram_url']); ?>" class="regular-text"></td></tr>
                        <tr><th>Max URL</th><td><input type="url" name="rkk[org_max_url]" value="<?php echo esc_attr($s['org_max_url']); ?>" class="regular-text"></td></tr>
                        <tr><th>ID Яндекс.Метрики</th><td><input type="text" name="rkk[yandex_metrika_id]" value="<?php echo esc_attr($s['yandex_metrika_id']); ?>" class="regular-text" placeholder="Например: 106817393"></td></tr>
                        <tr><th>ID Google Analytics (G-...)</th><td><input type="text" name="rkk[google_analytics_id]" value="<?php echo esc_attr($s['google_analytics_id']); ?>" class="regular-text" placeholder="G-XXXXXXXXXX"></td></tr>
                        <tr>
                            <th>IndexNow (Яндекс / Bing)</th>
                            <td>
                                <input type="hidden" name="rkk[indexnow_enabled]" value="0">
                                <label>
                                    <input type="checkbox" name="rkk[indexnow_enabled]" value="1" <?php checked($s['indexnow_enabled'], '1'); ?>>
                                    <strong>Автоматически уведомлять Яндекс при изменении объявлений, цен и статусов участков</strong>
                                </label>
                                <p class="description">
                                    Ключ: <input type="text" name="rkk[indexnow_key]" value="<?php echo esc_attr($indexnow_key); ?>" class="regular-text code" style="margin-left:6px;">
                                </p>
                                <p class="description">
                                    Файл верификации: <a href="<?php echo esc_url($indexnow_url); ?>" target="_blank" rel="noopener noreferrer"><code><?php echo esc_html($indexnow_url); ?></code></a>
                                </p>
                                <?php if ($indexnow_log !== null) : ?>
                                    <p class="description">
                                        Последняя отправка (<?php echo esc_html((string) ($indexnow_log['time'] ?? '')); ?>):
                                        <strong><?php echo esc_html((string) ($indexnow_log['message'] ?? '')); ?></strong>
                                        (URL: <?php echo (int) ($indexnow_log['count'] ?? 0); ?>)
                                    </p>
                                <?php endif; ?>
                                <p style="margin-top:8px;">
                                    <button type="submit" name="rkk_indexnow_ping" value="1" class="button">🚀 Отправить ключевые страницы в Яндекс (IndexNow)</button>
                                </p>
                            </td>
                        </tr>
                    </table>
                </div>

                <div class="rkk-card">
                    <h2>📦 XML-фиды (Яндекс.Директ / Недвижимость, Авито, Циан)</h2>
                    <p class="description" style="margin-bottom:12px;">
                        Автоматическая выгрузка <strong>только активных участков</strong> с валидной ценой (от 50 000 ₽), площадью и кадастровым номером. Пока ссылка фида не добавлена в личный кабинет площадки, никакой публикации и списаний не происходит.
                    </p>
                    <table class="form-table">
                        <tr>
                            <th>Статус генератора</th>
                            <td>
                                <input type="hidden" name="rkk[feeds_enabled]" value="0">
                                <label>
                                    <input type="checkbox" name="rkk[feeds_enabled]" value="1" <?php checked($s['feeds_enabled'], '1'); ?>>
                                    <strong>Включить отдачу XML-фидов</strong>
                                </label>
                            </td>
                        </tr>
                        <tr>
                            <th>Единица выгрузки</th>
                            <td>
                                <select name="rkk[feeds_mode]">
                                    <option value="plots" <?php selected($s['feeds_mode'], 'plots'); ?>>1 активный участок = 1 объект (рекомендуется для Авито, Циан и Директа)</option>
                                    <option value="listings" <?php selected($s['feeds_mode'], 'listings'); ?>>1 объявление = 1 объект (компактный режим)</option>
                                </select>
                            </td>
                        </tr>
                        <tr>
                            <th>Лимит объектов в фиде</th>
                            <td>
                                <input type="number" min="0" step="1" name="rkk[feeds_limit]" value="<?php echo esc_attr($s['feeds_limit']); ?>" class="small-text">
                                <p class="description"><code>0</code> = без ограничений. Можно указать, например, <code>50</code> или <code>100</code> для тестового запуска автозагрузки на Авито/Циан.</p>
                            </td>
                        </tr>
                        <tr>
                            <th>Статус продавца (Яндекс YRL)</th>
                            <td>
                                <select name="rkk[feeds_agent_category]">
                                    <option value="агентство" <?php selected($s['feeds_agent_category'], 'агентство'); ?>>Агентство</option>
                                    <option value="собственник" <?php selected($s['feeds_agent_category'], 'собственник'); ?>>Собственник</option>
                                </select>
                            </td>
                        </tr>
                        <tr>
                            <th>Статистика и ссылки фидов</th>
                            <td>
                                <p style="margin-top:0;">
                                    Готово к выгрузке: <strong><?php echo esc_html(number_format((int) $feed_stats['eligible_plots'], 0, ',', ' ')); ?></strong> активных участков
                                    (с кадастром: <strong><?php echo esc_html(number_format((int) $feed_stats['with_cadastral'], 0, ',', ' ')); ?></strong>,
                                    объявлений: <strong><?php echo esc_html(number_format((int) $feed_stats['eligible_listings'], 0, ',', ' ')); ?></strong>) →
                                    попадёт в фид с учётом режима и лимита: <strong><?php echo esc_html(number_format((int) $feed_stats['effective_items'], 0, ',', ' ')); ?></strong>.
                                </p>
                                <ul style="margin:8px 0 12px 18px; list-style:disc;">
                                    <li><strong>Яндекс.Директ (Товарная галерея / ЕПК) и Яндекс.Недвижимость (YRL):</strong> <a href="<?php echo esc_url($feed_urls['yandex-realty']); ?>" target="_blank" rel="noopener noreferrer"><code><?php echo esc_html($feed_urls['yandex-realty']); ?></code></a></li>
                                    <li><strong>Авито (Avito XML v3):</strong> <a href="<?php echo esc_url($feed_urls['avito']); ?>" target="_blank" rel="noopener noreferrer"><code><?php echo esc_html($feed_urls['avito']); ?></code></a></li>
                                    <li><strong>Циан (Feed v2):</strong> <a href="<?php echo esc_url($feed_urls['cian']); ?>" target="_blank" rel="noopener noreferrer"><code><?php echo esc_html($feed_urls['cian']); ?></code></a></li>
                                </ul>
                                <button type="submit" name="rkk_feeds_clear" value="1" class="button">🔄 Очистить кэш фидов</button>
                            </td>
                        </tr>
                    </table>
                </div>

                <?php submit_button('Сохранить все настройки'); ?>
            </form>
        </div>
        <?php
    }

    private static function get_terms_simple(string $taxonomy): array
    {
        $terms = get_terms(['taxonomy' => $taxonomy, 'hide_empty' => false]);
        if (is_wp_error($terms) || !is_array($terms)) {
            return [];
        }
        return array_map(static fn (\WP_Term $t): array => [
            'id'   => (int) $t->term_id,
            'name' => $t->name,
            'slug' => $t->slug,
        ], $terms);
    }

    private static function get_listings_simple(): array
    {
        $posts = get_posts([
            'post_type'      => Post_Types::CPT_LISTING,
            'post_status'    => ['publish', 'draft', 'pending'],
            'posts_per_page' => 100,
            'orderby'        => 'date',
            'order'          => 'DESC',
        ]);
        return array_map(static fn (\WP_Post $p): array => [
            'id'    => (int) $p->ID,
            'title' => Listing_Service::get_display_title((int) $p->ID),
        ], $posts);
    }
}
