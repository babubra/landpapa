<?php
/**
 * Управление кастомными таблицами БД плагина РКК Земля.
 *
 * Таблицы:
 * - {prefix}rkk_plots  — земельные участки с координатами, bbox и полигонами (GeoJSON).
 * - {prefix}rkk_owners — приватный реестр владельцев участков.
 */

declare(strict_types=1);

namespace RkkLand;

if (!defined('ABSPATH')) {
    exit;
}

class Database
{
    public const DB_VERSION = '1.0.0';

    public static function plots_table(): string
    {
        global $wpdb;
        return $wpdb->prefix . 'rkk_plots';
    }

    public static function owners_table(): string
    {
        global $wpdb;
        return $wpdb->prefix . 'rkk_owners';
    }

    /**
     * Создать или обновить кастомные таблицы.
     */
    public static function install(): void
    {
        global $wpdb;

        $charset_collate = $wpdb->get_charset_collate();
        $plots_table     = self::plots_table();
        $owners_table    = self::owners_table();

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $sql_owners = "CREATE TABLE {$owners_table} (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            name VARCHAR(255) NOT NULL,
            phone VARCHAR(50) NULL DEFAULT NULL,
            email VARCHAR(255) NULL DEFAULT NULL,
            notes TEXT NULL DEFAULT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_name (name(100))
        ) {$charset_collate} ENGINE=InnoDB;";

        $sql_plots = "CREATE TABLE {$plots_table} (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            listing_id BIGINT(20) UNSIGNED NULL DEFAULT NULL,
            cadastral_number VARCHAR(50) NULL DEFAULT NULL,
            land_use_term_id BIGINT(20) UNSIGNED NULL DEFAULT NULL,
            land_category_term_id BIGINT(20) UNSIGNED NULL DEFAULT NULL,
            area DOUBLE NULL DEFAULT NULL,
            address VARCHAR(500) NULL DEFAULT NULL,
            centroid_lat DECIMAL(10,7) NULL DEFAULT NULL,
            centroid_lng DECIMAL(10,7) NULL DEFAULT NULL,
            bbox_min_lat DECIMAL(10,7) NULL DEFAULT NULL,
            bbox_max_lat DECIMAL(10,7) NULL DEFAULT NULL,
            bbox_min_lng DECIMAL(10,7) NULL DEFAULT NULL,
            bbox_max_lng DECIMAL(10,7) NULL DEFAULT NULL,
            polygon_geojson LONGTEXT NULL DEFAULT NULL,
            price_public BIGINT(20) NULL DEFAULT NULL,
            price_per_sotka BIGINT(20) NULL DEFAULT NULL,
            price_private BIGINT(20) NULL DEFAULT NULL,
            price_per_sotka_private BIGINT(20) NULL DEFAULT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'active',
            owner_id BIGINT(20) UNSIGNED NULL DEFAULT NULL,
            comment TEXT NULL DEFAULT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_listing_status (listing_id, status),
            KEY idx_cadastral (cadastral_number),
            KEY idx_status_price (status, price_public),
            KEY idx_status_area (status, area),
            KEY idx_land_use (land_use_term_id),
            KEY idx_owner (owner_id),
            KEY idx_centroid (centroid_lat, centroid_lng),
            KEY idx_bbox (bbox_min_lat, bbox_max_lat, bbox_min_lng, bbox_max_lng)
        ) {$charset_collate} ENGINE=InnoDB;";

        dbDelta($sql_owners);
        dbDelta($sql_plots);

        update_option('rkk_land_db_version', self::DB_VERSION);
    }

    /**
     * Проверить необходимость обновления схемы БД.
     */
    public static function maybe_upgrade(): void
    {
        if (get_option('rkk_land_db_version') !== self::DB_VERSION) {
            self::install();
        }
    }
}
