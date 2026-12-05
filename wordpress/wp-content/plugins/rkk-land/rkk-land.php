<?php
/**
 * Plugin Name: РКК Земля (LandPapa Core)
 * Plugin URI:  https://rkkland.ru
 * Description: Кадастровые участки, полигоны, интеграция с NSPD (Росреестр) и DaData, объявления, интерактивные карты и заявки в Telegram.
 * Version:     1.0.0
 * Author:      RKK Land
 * Text Domain: rkk-land
 * Requires PHP: 8.2
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

define('RKK_LAND_VERSION', '1.0.0');
define('RKK_LAND_FILE', __FILE__);
define('RKK_LAND_DIR', plugin_dir_path(__FILE__));
define('RKK_LAND_URL', plugin_dir_url(__FILE__));

// Подключение модулей ядра
require_once RKK_LAND_DIR . 'includes/class-database.php';
require_once RKK_LAND_DIR . 'includes/class-post-types.php';
require_once RKK_LAND_DIR . 'includes/class-settings.php';
require_once RKK_LAND_DIR . 'includes/class-seeder.php';
require_once RKK_LAND_DIR . 'includes/class-owner-repository.php';
require_once RKK_LAND_DIR . 'includes/class-plot-repository.php';
require_once RKK_LAND_DIR . 'includes/class-listing-service.php';
require_once RKK_LAND_DIR . 'includes/class-seo-router.php';
require_once RKK_LAND_DIR . 'includes/class-legacy-migrator.php';

// Сервисы интеграций
require_once RKK_LAND_DIR . 'includes/services/class-nspd-client.php';
require_once RKK_LAND_DIR . 'includes/services/class-dadata-client.php';
require_once RKK_LAND_DIR . 'includes/services/class-telegram-notifier.php';
require_once RKK_LAND_DIR . 'includes/services/class-email-notifier.php';
require_once RKK_LAND_DIR . 'includes/services/class-indexnow.php';
require_once RKK_LAND_DIR . 'includes/services/class-feed-generator.php';

// REST API
require_once RKK_LAND_DIR . 'includes/api/class-rest-public.php';
require_once RKK_LAND_DIR . 'includes/api/class-rest-admin.php';

// Админка
require_once RKK_LAND_DIR . 'includes/admin/class-admin-menu.php';
require_once RKK_LAND_DIR . 'includes/admin/class-listing-metabox.php';

// Регистрация всех компонентов
RkkLand\Post_Types::register();
RkkLand\Seo_Router::register();
RkkLand\Services\IndexNow::register();
RkkLand\Services\Feed_Generator::register();
RkkLand\Api\Rest_Public::register();
RkkLand\Api\Rest_Admin::register();
RkkLand\Admin\Admin_Menu::register();
RkkLand\Admin\Listing_Metabox::register();
RkkLand\Seeder::register_cli();
RkkLand\Legacy_Migrator::register_cli();

add_action('plugins_loaded', static function (): void {
    RkkLand\Database::maybe_upgrade();
});

// Активация плагина: создание таблиц, регистрация CPT/таксономий, сидирование и сброс ЧПУ
register_activation_hook(__FILE__, static function (): void {
    RkkLand\Database::install();
    RkkLand\Post_Types::register_taxonomies();
    RkkLand\Post_Types::register_post_types();
    RkkLand\Seeder::run();
    flush_rewrite_rules();
});

register_deactivation_hook(__FILE__, static function (): void {
    flush_rewrite_rules();
});
