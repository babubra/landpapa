<?php
/**
 * Генератор XML-фидов для Яндекс.Директа (Товарная галерея / ЕПК), Яндекс.Недвижимости, Авито и Циан.
 *
 * Эндпоинты:
 * - /feeds/yandex-realty.xml (формат YRL 2010-06: Яндекс.Недвижимость + Яндекс.Директ)
 * - /feeds/avito.xml         (формат Avito XML v3: категория «Земельные участки»)
 * - /feeds/cian.xml          (формат Циан v2: категория landSale / commercialLandSale)
 *
 * Особенности:
 * - Включаются ТОЛЬКО активные участки (status = 'active') в опубликованных объявлениях с валидной ценой (>= 50 000 ₽) и площадью (> 0).
 * - Поддержка двух режимов: 1 активный участок = 1 объект (по умолчанию) или 1 объявление = 1 объект.
 * - Потоковая запись через XMLWriter + файловый кэш (TTL 1 час) с автоматическим сбросом при изменении участков/объявлений.
 */

declare(strict_types=1);

namespace RkkLand\Services;

use RkkLand\Database;
use RkkLand\Listing_Service;
use RkkLand\Post_Types;
use RkkLand\Settings;

if (!defined('ABSPATH')) {
    exit;
}

class Feed_Generator
{
    public const CACHE_TTL = 3600; // 1 час

    private const FEEDS = [
        'yandex-realty' => '/feeds/yandex-realty.xml',
        'avito'         => '/feeds/avito.xml',
        'cian'          => '/feeds/cian.xml',
    ];

    public static function register(): void
    {
        // Приоритет 30: строго после регистрации CPT и таксономий (init, приоритет 10)
        add_action('init', [self::class, 'maybe_serve_feed'], 30);

        // Автоматическая инвалидация кэша фидов при изменении объявлений/участков
        add_action('save_post_' . Post_Types::CPT_LISTING, [self::class, 'clear_cache']);
        add_action('before_delete_post', [self::class, 'on_post_deleted']);
        add_action('rkk_listing_synced', [self::class, 'clear_cache']);

        if (defined('WP_CLI') && WP_CLI) {
            \WP_CLI::add_command('rkk feeds', [self::class, 'cli_command']);
        }
    }

    /**
     * Получить публичные URL всех поддерживаемых фидов.
     *
     * @return array<string, string>
     */
    public static function get_feed_urls(): array
    {
        $out = [];
        foreach (self::FEEDS as $slug => $path) {
            $out[$slug] = home_url($path);
        }
        return $out;
    }

    /**
     * Проверка, включена ли генерация фидов.
     */
    public static function is_enabled(): bool
    {
        return Settings::get('feeds_enabled', '1') === '1';
    }

    /**
     * Перехват запросов /feeds/{slug}.xml и отдача XML с файловым кэшированием.
     */
    public static function maybe_serve_feed(): void
    {
        if (is_admin()) {
            return;
        }

        $req_uri = (string) ($_SERVER['REQUEST_URI'] ?? '');
        $path    = rtrim((string) wp_parse_url($req_uri, PHP_URL_PATH), '/');

        $matched = null;
        foreach (self::FEEDS as $slug => $feed_path) {
            if ($path === $feed_path) {
                $matched = $slug;
                break;
            }
        }

        if ($matched === null) {
            return;
        }

        if (!self::is_enabled()) {
            status_header(404);
            header('Content-Type: text/plain; charset=utf-8');
            echo 'XML feeds are disabled in settings.';
            exit;
        }

        $force = isset($_GET['refresh']) && current_user_can('manage_options');
        $xml   = self::get_or_build_xml($matched, $force);

        status_header(200);
        header('Content-Type: application/xml; charset=utf-8');
        header('X-Robots-Tag: noindex, nofollow');
        header('Cache-Control: public, max-age=900');
        echo $xml;
        exit;
    }

    /**
     * Статистика доступных для выгрузки объектов (для страницы настроек админки).
     */
    public static function get_stats(): array
    {
        global $wpdb;
        $plots_table = Database::plots_table();
        $posts_table = $wpdb->posts;
        $min_price   = Listing_Service::MIN_SANE_PRICE;

        $row = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT
                    COUNT(p.id) AS eligible_plots,
                    COUNT(DISTINCT p.listing_id) AS eligible_listings,
                    SUM(CASE WHEN p.cadastral_number IS NOT NULL AND p.cadastral_number != '' THEN 1 ELSE 0 END) AS with_cadastral
                 FROM {$plots_table} p
                 INNER JOIN {$posts_table} l ON l.ID = p.listing_id
                 WHERE p.status = 'active'
                   AND l.post_type = %s
                   AND l.post_status = 'publish'
                   AND p.price_public >= %d
                   AND p.area > 0",
                Post_Types::CPT_LISTING,
                $min_price
            ),
            ARRAY_A
        );

        $mode  = Settings::get('feeds_mode', 'plots');
        $limit = max(0, (int) Settings::get('feeds_limit', '0'));

        $eligible_plots    = (int) ($row['eligible_plots'] ?? 0);
        $eligible_listings = (int) ($row['eligible_listings'] ?? 0);
        $with_cadastral    = (int) ($row['with_cadastral'] ?? 0);
        $effective         = $mode === 'listings' ? $eligible_listings : $eligible_plots;
        if ($limit > 0 && $effective > $limit) {
            $effective = $limit;
        }

        return [
            'eligible_plots'    => $eligible_plots,
            'eligible_listings' => $eligible_listings,
            'with_cadastral'    => $with_cadastral,
            'effective_items'   => $effective,
            'mode'              => $mode,
            'limit'             => $limit,
        ];
    }

    /**
     * Очистить файловый кэш всех фидов.
     */
    public static function clear_cache(): void
    {
        $dir = self::cache_dir();
        if (!is_dir($dir)) {
            return;
        }
        foreach (array_keys(self::FEEDS) as $slug) {
            $file = $dir . '/' . $slug . '.xml';
            if (is_file($file)) {
                @unlink($file);
            }
        }
    }

    public static function on_post_deleted(int $post_id): void
    {
        if (get_post_type($post_id) === Post_Types::CPT_LISTING) {
            self::clear_cache();
        }
    }

    /**
     * Получить XML из кэша или сгенерировать заново.
     */
    public static function get_or_build_xml(string $feed_slug, bool $force = false): string
    {
        $dir  = self::cache_dir();
        $file = $dir . '/' . $feed_slug . '.xml';

        if (!$force && is_file($file) && (time() - (int) filemtime($file)) < self::CACHE_TTL) {
            $cached = @file_get_contents($file);
            if (is_string($cached) && $cached !== '') {
                return $cached;
            }
        }

        $items = self::load_feed_items();
        $xml   = match ($feed_slug) {
            'yandex-realty' => self::build_yandex_realty_xml($items),
            'avito'         => self::build_avito_xml($items),
            'cian'          => self::build_cian_xml($items),
            default         => '<?xml version="1.0" encoding="UTF-8"?><error>Unknown feed</error>',
        };

        if (wp_mkdir_p($dir)) {
            @file_put_contents($file, $xml, LOCK_EX);
        }

        return $xml;
    }

    /**
     * Собрать нормализованный список объектов из БД за минимальное число запросов (без N+1).
     *
     * @return array<int, array<string, mixed>>
     */
    private static function load_feed_items(): array
    {
        global $wpdb;
        $plots_table = Database::plots_table();
        $posts_table = $wpdb->posts;
        $min_price   = Listing_Service::MIN_SANE_PRICE;
        $mode        = Settings::get('feeds_mode', 'plots');
        $limit       = max(0, (int) Settings::get('feeds_limit', '0'));

        $sql = $wpdb->prepare(
            "SELECT
                p.id AS plot_id,
                p.listing_id,
                p.cadastral_number,
                p.land_use_term_id,
                p.area,
                p.address AS plot_address,
                p.centroid_lat,
                p.centroid_lng,
                p.price_public,
                p.price_per_sotka,
                p.comment AS plot_comment,
                p.created_at AS plot_created_at,
                p.updated_at AS plot_updated_at,
                l.post_title,
                l.post_content,
                l.post_name,
                l.post_date,
                l.post_modified
             FROM {$plots_table} p
             INNER JOIN {$posts_table} l ON l.ID = p.listing_id
             WHERE p.status = 'active'
               AND l.post_type = %s
               AND l.post_status = 'publish'
               AND p.price_public >= %d
               AND p.area > 0
             ORDER BY l.post_modified DESC, p.price_public ASC, p.id ASC",
            Post_Types::CPT_LISTING,
            $min_price
        );

        $rows = $wpdb->get_results($sql, ARRAY_A) ?: [];
        if ($rows === []) {
            return [];
        }

        // Если режим 'listings' — оставляем по 1 самому выгодному активному участку на объявление
        if ($mode === 'listings') {
            $by_listing = [];
            foreach ($rows as $r) {
                $lid = (int) $r['listing_id'];
                if (!isset($by_listing[$lid])) {
                    $by_listing[$lid] = $r;
                }
            }
            $rows = array_values($by_listing);
        }

        if ($limit > 0 && count($rows) > $limit) {
            $rows = array_slice($rows, 0, $limit);
        }

        // Предзагрузка метаданных и терминов для всех задействованных объявлений (устранение N+1)
        $listing_ids = array_values(array_unique(array_map(static fn (array $r): int => (int) $r['listing_id'], $rows)));
        update_meta_cache('post', $listing_ids);
        update_object_term_cache($listing_ids, Post_Types::CPT_LISTING);

        // Кэш всех терминов ВРИ и локаций одним запросом
        $land_uses_map = self::build_term_map(Post_Types::TAX_LAND_USE);
        $locations_map = self::build_location_map();

        $site_phone   = Settings::get('site_phone', '+7 (4012) 12-34-56');
        $site_name    = Settings::get('site_name', 'РКК Земля');
        $placeholder  = self::sanitize_raster_image_url(Settings::get('placeholder_image'));
        $listing_meta = [];

        $items = [];
        foreach ($rows as $r) {
            $lid = (int) $r['listing_id'];
            if (!isset($listing_meta[$lid])) {
                $listing_meta[$lid] = self::resolve_listing_shared_data(
                    $lid,
                    (string) $r['post_name'],
                    (string) $r['post_content'],
                    $locations_map,
                    $placeholder,
                    $site_phone,
                    $site_name
                );
            }
            $shared = $listing_meta[$lid];

            $use_id   = !empty($r['land_use_term_id']) ? (int) $r['land_use_term_id'] : 0;
            $use_info = $land_uses_map[$use_id] ?? $shared['land_use'];

            $area_sqm = (float) $r['area'];
            $sotki    = round($area_sqm / 100.0, 2);
            $price    = (int) $r['price_public'];
            $cadastral = trim((string) ($r['cadastral_number'] ?? ''));

            $sotki_label = rtrim(rtrim(number_format($sotki, 2, '.', ''), '0'), '.');
            $use_short   = $use_info['name'] !== '' ? $use_info['name'] : 'Земельный';
            $loc_phrase  = $shared['location']['locative'] !== '' ? $shared['location']['locative'] : 'в Калининградской области';

            $title = $use_info['name'] !== ''
                ? sprintf('Участок %s %s сот. %s', $use_short, $sotki_label, $loc_phrase)
                : sprintf('Земельный участок %s сот. %s', $sotki_label, $loc_phrase);

            $address = self::clean_rosreestr_address(trim((string) ($r['plot_address'] ?? '')));
            if ($address === '') {
                $address = $shared['location']['full_address'];
            } elseif (!str_contains(mb_strtolower($address), 'калининград')) {
                $address = 'Калининградская область, ' . $address;
            }

            $description = self::build_clean_description(
                $title,
                $price,
                $sotki_label,
                $cadastral,
                $use_info['name'],
                $shared['location']['full_address'],
                $shared['clean_content'],
                trim((string) ($r['plot_comment'] ?? ''))
            );

            $item_id = $mode === 'listings' ? ('listing_' . $lid) : ('plot_' . (int) $r['plot_id']);
            $url     = $shared['url'];

            $items[] = [
                'id'            => $item_id,
                'plot_id'       => (int) $r['plot_id'],
                'listing_id'    => $lid,
                'url'           => $url,
                'title'         => self::clean_xml_text($title),
                'description'   => self::clean_xml_text($description),
                'price'         => $price,
                'area_sqm'      => $area_sqm,
                'sotki'         => $sotki,
                'cadastral'     => self::clean_xml_text($cadastral),
                'use_slug'      => $use_info['slug'],
                'use_name'      => $use_info['name'],
                'address'       => self::clean_xml_text($address),
                'district'      => self::clean_xml_text($shared['location']['district']),
                'locality'      => self::clean_xml_text($shared['location']['locality']),
                'lat'           => $r['centroid_lat'] !== null ? round((float) $r['centroid_lat'], 6) : null,
                'lng'           => $r['centroid_lng'] !== null ? round((float) $r['centroid_lng'], 6) : null,
                'images'        => $shared['images'],
                'phone'         => $shared['phone'],
                'agent_name'    => $shared['agent_name'],
                'created_at'    => self::format_iso_date((string) ($r['plot_created_at'] ?: $r['post_date'])),
                'updated_at'    => self::format_iso_date((string) ($r['plot_updated_at'] ?: $r['post_modified'])),
            ];
        }

        return $items;
    }

    /**
     * Генерация YRL-фида для Яндекс.Недвижимости и Яндекс.Директа (Товарная галерея / ЕПК).
     *
     * @param array<int, array<string, mixed>> $items
     */
    private static function build_yandex_realty_xml(array $items): string
    {
        $xw = new \XMLWriter();
        $xw->openMemory();
        $xw->setIndent(true);
        $xw->setIndentString('  ');
        $xw->startDocument('1.0', 'UTF-8');

        $xw->startElement('realty-feed');
        $xw->writeAttribute('xmlns', 'http://webmaster.yandex.ru/schemas/feed/realty/2010-06');
        $xw->writeElement('generation-date', wp_date('c'));

        $site_name      = self::clean_xml_text(Settings::get('site_name', 'РКК Земля'));
        $site_url       = home_url('/');
        $agent_category = Settings::get('feeds_agent_category', 'агентство');
        if (!in_array($agent_category, ['агентство', 'собственник'], true)) {
            $agent_category = 'агентство';
        }

        foreach ($items as $item) {
            $is_commercial = ($item['use_slug'] === 'commercial');

            $xw->startElement('offer');
            $xw->writeAttribute('internal-id', (string) $item['id']);

            $xw->writeElement('type', 'продажа');
            if ($is_commercial) {
                $xw->writeElement('category', 'коммерческая');
                $xw->writeElement('commercial-type', 'land');
            } else {
                $xw->writeElement('property-type', 'жилая');
                $xw->writeElement('category', 'участок');
            }

            $xw->writeElement('url', (string) $item['url']);
            $xw->writeElement('creation-date', (string) $item['created_at']);
            $xw->writeElement('last-update-date', (string) $item['updated_at']);

            // Локация
            $xw->startElement('location');
            $xw->writeElement('country', 'Россия');
            $xw->writeElement('region', 'Калининградская область');
            if ($item['district'] !== '') {
                $xw->writeElement('district', (string) $item['district']);
            }
            if ($item['locality'] !== '') {
                $xw->writeElement('locality-name', (string) $item['locality']);
            }
            if ($item['address'] !== '') {
                $xw->writeElement('address', (string) $item['address']);
            }
            if ($item['lat'] !== null && $item['lng'] !== null) {
                $xw->writeElement('latitude', (string) $item['lat']);
                $xw->writeElement('longitude', (string) $item['lng']);
            }
            $xw->endElement(); // location

            // Продавец
            $xw->startElement('sales-agent');
            $xw->writeElement('name', (string) $item['agent_name']);
            $xw->writeElement('phone', self::format_phone_e164((string) $item['phone']));
            $xw->writeElement('category', $agent_category);
            $xw->writeElement('organization', $site_name);
            $xw->writeElement('url', $site_url);
            $xw->endElement(); // sales-agent

            // Цена
            $xw->startElement('price');
            $xw->writeElement('value', (string) $item['price']);
            $xw->writeElement('currency', 'RUB');
            $xw->endElement(); // price

            // Площадь строго через lot-area (для земельных участков тег area запрещён валидатором Яндекса!)
            $xw->startElement('lot-area');
            $xw->writeElement('value', (string) $item['sotki']);
            $xw->writeElement('unit', 'сот');
            $xw->endElement(); // lot-area

            if (!$is_commercial) {
                $lot_type = match ($item['use_slug']) {
                    'izhs' => 'ИЖС',
                    'farm' => 'сельхозназначения',
                    default => 'ИЖС',
                };
                $xw->writeElement('lot-type', $lot_type);
            }

            if ($item['cadastral'] !== '') {
                $xw->writeElement('cadastral-number', (string) $item['cadastral']);
            }

            foreach (array_slice((array) $item['images'], 0, 15) as $img_url) {
                $xw->writeElement('image', (string) $img_url);
            }

            $xw->writeElement('description', (string) $item['description']);
            $xw->endElement(); // offer
        }

        $xw->endElement(); // realty-feed
        $xw->endDocument();

        return $xw->outputMemory();
    }

    /**
     * Генерация XML-фида для Авито (Avito XML v3, категория «Земельные участки»).
     *
     * @param array<int, array<string, mixed>> $items
     */
    private static function build_avito_xml(array $items): string
    {
        $xw = new \XMLWriter();
        $xw->openMemory();
        $xw->setIndent(true);
        $xw->setIndentString('  ');
        $xw->startDocument('1.0', 'UTF-8');

        $xw->startElement('Ads');
        $xw->writeAttribute('formatVersion', '3');
        $xw->writeAttribute('target', 'Avito.ru');

        foreach ($items as $item) {
            $xw->startElement('Ad');
            $xw->writeElement('Id', (string) $item['id']);
            $xw->writeElement('ListingFee', 'Package');
            $xw->writeElement('ContactPhone', self::format_phone_e164((string) $item['phone']));
            $xw->writeElement('ManagerName', (string) $item['agent_name']);
            $xw->writeElement('ContactMethod', 'По телефону и в сообщениях');

            $xw->writeElement('Category', 'Земельные участки');
            $xw->writeElement('OperationType', 'Продам');

            $obj_type = match ($item['use_slug']) {
                'commercial' => 'Промназначения',
                'farm'       => 'Сельхозназначения (СНТ, ДНП)',
                default      => 'Поселений (ИЖС)',
            };
            $xw->writeElement('ObjectType', $obj_type);
            $xw->writeElement('LandArea', (string) $item['sotki']);

            if ($item['cadastral'] !== '') {
                $xw->writeElement('CadastralNumber', (string) $item['cadastral']);
            }

            $xw->writeElement('Address', (string) $item['address']);
            if ($item['lat'] !== null && $item['lng'] !== null) {
                $xw->writeElement('Latitude', (string) $item['lat']);
                $xw->writeElement('Longitude', (string) $item['lng']);
            }

            $xw->writeElement('Title', mb_substr((string) $item['title'], 0, 100));
            $xw->writeElement('Description', (string) $item['description']);
            $xw->writeElement('Price', (string) $item['price']);

            $images = array_slice((array) $item['images'], 0, 20);
            if ($images !== []) {
                $xw->startElement('Images');
                foreach ($images as $img_url) {
                    $xw->startElement('Image');
                    $xw->writeAttribute('url', (string) $img_url);
                    $xw->endElement();
                }
                $xw->endElement();
            }

            $xw->endElement(); // Ad
        }

        $xw->endElement(); // Ads
        $xw->endDocument();

        return $xw->outputMemory();
    }

    /**
     * Генерация XML-фида для Циан (Feed_Version 2, категории landSale / commercialLandSale).
     *
     * @param array<int, array<string, mixed>> $items
     */
    private static function build_cian_xml(array $items): string
    {
        $xw = new \XMLWriter();
        $xw->openMemory();
        $xw->setIndent(true);
        $xw->setIndentString('  ');
        $xw->startDocument('1.0', 'UTF-8');

        $xw->startElement('feed');
        $xw->writeElement('feed_version', '2');

        foreach ($items as $item) {
            $is_commercial = ($item['use_slug'] === 'commercial');

            $xw->startElement('object');
            $xw->writeElement('Category', $is_commercial ? 'commercialLandSale' : 'landSale');
            $xw->writeElement('ExternalId', (string) $item['id']);
            $xw->writeElement('Description', (string) $item['description']);
            $xw->writeElement('Address', (string) $item['address']);

            if ($item['lat'] !== null && $item['lng'] !== null) {
                $xw->startElement('Coordinates');
                $xw->writeElement('Lat', (string) $item['lat']);
                $xw->writeElement('Lng', (string) $item['lng']);
                $xw->endElement();
            }

            if ($item['cadastral'] !== '') {
                $xw->writeElement('CadastralNumber', (string) $item['cadastral']);
            }

            // Телефон в формате Циан (+7 и 10 цифр)
            $phone_digits = preg_replace('/\D+/', '', (string) $item['phone']);
            if (strlen($phone_digits) === 11 && ($phone_digits[0] === '7' || $phone_digits[0] === '8')) {
                $phone_digits = substr($phone_digits, 1);
            }
            if (strlen($phone_digits) === 10) {
                $xw->startElement('Phones');
                $xw->startElement('PhoneSchema');
                $xw->writeElement('CountryCode', '+7');
                $xw->writeElement('Number', $phone_digits);
                $xw->endElement();
                $xw->endElement();
            }

            // Параметры участка
            $xw->startElement('Land');
            $xw->writeElement('Area', (string) $item['sotki']);
            $xw->writeElement('AreaUnitType', 'sotka');
            $land_status = match ($item['use_slug']) {
                'commercial' => 'industrialLand',
                'farm'       => 'farm',
                default      => 'individualHousingConstruction',
            };
            $xw->writeElement('Status', $land_status);
            $xw->endElement(); // Land

            // Условия сделки
            $xw->startElement('BargainTerms');
            $xw->writeElement('Price', (string) $item['price']);
            $xw->writeElement('Currency', 'rur');
            $xw->writeElement('SaleType', 'free');
            $xw->endElement(); // BargainTerms

            // Фотографии
            $images = array_slice((array) $item['images'], 0, 20);
            if ($images !== []) {
                $xw->startElement('Photos');
                foreach ($images as $idx => $img_url) {
                    $xw->startElement('PhotoSchema');
                    $xw->writeElement('FullUrl', (string) $img_url);
                    $xw->writeElement('IsDefault', $idx === 0 ? 'true' : 'false');
                    $xw->endElement();
                }
                $xw->endElement();
            }

            $xw->endElement(); // object
        }

        $xw->endElement(); // feed
        $xw->endDocument();

        return $xw->outputMemory();
    }

    /**
     * Общие данные объявления (локация, фото, контакты, очищенный текст), кэшируемые в памяти на один прогон.
     */
    private static function resolve_listing_shared_data(
        int $listing_id,
        string $post_name,
        string $post_content,
        array $locations_map,
        string $placeholder,
        string $site_phone,
        string $site_name
    ): array {
        $url = home_url('/listing/' . $post_name . '/');

        // Основная локация (самая глубокая в иерархии)
        $loc_terms = get_the_terms($listing_id, Post_Types::TAX_LOCATION);
        $best_loc  = null;
        if (is_array($loc_terms) && $loc_terms !== []) {
            foreach ($loc_terms as $t) {
                $tid  = (int) $t->term_id;
                $info = $locations_map[$tid] ?? null;
                if ($info === null) {
                    continue;
                }
                if ($best_loc === null || $info['depth'] > $best_loc['depth']) {
                    $best_loc = $info;
                }
            }
        }

        if ($best_loc === null) {
            $best_loc = [
                'district'     => '',
                'locality'     => 'Калининград',
                'locative'     => 'в Калининградской области',
                'full_address' => 'Калининградская область',
            ];
        }

        // ВРИ по умолчанию с объявления
        $use_terms = get_the_terms($listing_id, Post_Types::TAX_LAND_USE);
        $land_use  = ['slug' => 'izhs', 'name' => 'ИЖС'];
        if (is_array($use_terms) && $use_terms !== []) {
            $land_use = ['slug' => (string) $use_terms[0]->slug, 'name' => (string) $use_terms[0]->name];
        }

        // Галерея растровых фото (без SVG-заглушек!)
        $images = [];
        foreach (Listing_Service::get_gallery_ids($listing_id) as $gid) {
            $img_url = wp_get_attachment_image_url($gid, 'large');
            $clean   = $img_url ? self::sanitize_raster_image_url((string) $img_url) : '';
            if ($clean !== '' && !in_array($clean, $images, true)) {
                $images[] = $clean;
            }
        }
        if ($images === [] && $placeholder !== '') {
            $images[] = $placeholder;
        }

        // Контакты риэлтора (если привязан) или общие контакты сайта
        $phone      = $site_phone;
        $agent_name = $site_name;
        $realtor_id = (int) get_post_meta($listing_id, '_rkk_realtor_id', true);
        if ($realtor_id > 0) {
            $r_phone = trim((string) get_post_meta($realtor_id, '_rkk_realtor_phone', true));
            if ($r_phone !== '') {
                $phone = $r_phone;
            }
            $r_title = trim((string) get_the_title($realtor_id));
            if ($r_title !== '') {
                $agent_name = $r_title;
            }
        }

        $clean_content = trim(preg_replace('/\s+/u', ' ', wp_strip_all_tags($post_content)) ?? '');

        return [
            'url'           => $url,
            'location'      => $best_loc,
            'land_use'      => $land_use,
            'images'        => $images,
            'phone'         => $phone,
            'agent_name'    => self::clean_xml_text($agent_name),
            'clean_content' => $clean_content,
        ];
    }

    /**
     * Карта терминов ВРИ (term_id => [slug, name]).
     */
    private static function build_term_map(string $taxonomy): array
    {
        $terms = get_terms(['taxonomy' => $taxonomy, 'hide_empty' => false]);
        if (is_wp_error($terms) || !is_array($terms)) {
            return [];
        }
        $map = [];
        foreach ($terms as $t) {
            $map[(int) $t->term_id] = [
                'slug' => (string) $t->slug,
                'name' => (string) $t->name,
            ];
        }
        return $map;
    }

    /**
     * Карта всех локаций с глубиной, районом, населённым пунктом и полным адресом (за 1 запрос).
     */
    private static function build_location_map(): array
    {
        $terms = get_terms(['taxonomy' => Post_Types::TAX_LOCATION, 'hide_empty' => false]);
        if (is_wp_error($terms) || !is_array($terms)) {
            return [];
        }

        $by_id = [];
        foreach ($terms as $t) {
            $by_id[(int) $t->term_id] = $t;
        }

        $map = [];
        foreach ($terms as $t) {
            $tid   = (int) $t->term_id;
            $type  = (string) get_term_meta($tid, 'location_type', true);
            $stype = (string) get_term_meta($tid, 'settlement_type', true);
            $locat = (string) get_term_meta($tid, 'name_locative', true);
            $disp  = Listing_Service::format_location_name($t->name, $stype);

            $depth    = 0;
            $cur      = $t;
            $district = '';
            $locality = '';

            if ($type === 'settlement') {
                $locality = $disp;
            } elseif ($type === 'city') {
                $locality = $t->name;
            } elseif ($type === 'district') {
                $district = $t->name;
            }

            while ($cur->parent > 0 && isset($by_id[(int) $cur->parent]) && $depth < 5) {
                $depth++;
                $parent = $by_id[(int) $cur->parent];
                $ptype  = (string) get_term_meta((int) $parent->term_id, 'location_type', true);
                if ($district === '' && $ptype === 'district') {
                    $district = $parent->name;
                } elseif ($locality === '' && $ptype === 'city') {
                    $locality = $parent->name;
                }
                $cur = $parent;
            }

            $addr_parts = ['Калининградская область'];
            if ($district !== '') {
                $addr_parts[] = $district;
            }
            if ($locality !== '' && $locality !== $district) {
                $addr_parts[] = $locality;
            }

            $map[$tid] = [
                'depth'        => $depth,
                'district'     => $district,
                'locality'     => $locality,
                'locative'     => $locat !== '' ? $locat : ('в ' . $disp),
                'full_address' => implode(', ', $addr_parts),
            ];
        }

        return $map;
    }

    /**
     * Формирование продающего описания без лишнего мусора и без запрещённых услуг.
     */
    private static function build_clean_description(
        string $title,
        int $price,
        string $sotki_label,
        string $cadastral,
        string $use_name,
        string $full_address,
        string $listing_content,
        string $plot_comment
    ): string {
        $lines   = [];
        $lines[] = sprintf(
            'Продаётся %s. Площадь: %s сот., стоимость: %s.',
            mb_strtolower(mb_substr($title, 0, 1)) . mb_substr($title, 1),
            $sotki_label,
            Listing_Service::format_price($price)
        );
        if ($use_name !== '') {
            $lines[] = 'Назначение (ВРИ): ' . $use_name . '.';
        }
        if ($cadastral !== '') {
            $lines[] = 'Кадастровый номер: ' . $cadastral . '.';
        }
        if ($full_address !== '') {
            $lines[] = 'Расположение: ' . $full_address . '.';
        }
        if ($listing_content !== '') {
            $lines[] = mb_substr($listing_content, 0, 1800);
        }
        if ($plot_comment !== '' && !str_contains($listing_content, $plot_comment)) {
            $lines[] = mb_substr($plot_comment, 0, 400);
        }
        $lines[] = 'Точные границы участка по данным ЕГРН и подробная информация доступны на карте РКК Земля.';

        return mb_substr(implode("\n\n", $lines), 0, 2900);
    }

    /**
     * Удаление канцелярской шапки Росреестра из адреса для корректного геокодирования площадками.
     */
    private static function clean_rosreestr_address(string $address): string
    {
        if ($address === '') {
            return '';
        }
        $clean = preg_replace('/^Местоположение установлено относительно ориентира[^:]*:\s*/iu', '', $address);
        $clean = preg_replace('/^Российская Федерация,\s*/iu', '', (string) ($clean ?? $address));
        return trim((string) ($clean ?? $address));
    }

    /**
     * Очистка строки от недопустимых для XML 1.0 управляющих символов.
     */
    private static function clean_xml_text(string $text): string
    {
        $clean = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $text);
        return trim((string) ($clean ?? $text));
    }

    /**
     * Оставить только валидные растровые изображения (JPEG/PNG/WebP), исключив SVG-заглушки.
     */
    private static function sanitize_raster_image_url(string $url): string
    {
        $url = trim($url);
        if ($url === '' || !filter_var($url, FILTER_VALIDATE_URL)) {
            return '';
        }
        $path = strtolower((string) wp_parse_url($url, PHP_URL_PATH));
        if (str_ends_with($path, '.svg') || str_ends_with($path, '.svgz')) {
            return '';
        }
        return $url;
    }

    /**
     * Приведение телефона к формату +7XXXXXXXXXX.
     */
    private static function format_phone_e164(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone);
        if (strlen($digits) === 11 && $digits[0] === '8') {
            $digits = '7' . substr($digits, 1);
        } elseif (strlen($digits) === 10) {
            $digits = '7' . $digits;
        }
        return $digits !== '' ? ('+' . $digits) : '+74012000000';
    }

    /**
     * Приведение MySQL datetime к ISO 8601 с часовым поясом WordPress.
     */
    private static function format_iso_date(string $mysql_dt): string
    {
        $ts = $mysql_dt !== '' ? strtotime($mysql_dt) : false;
        return wp_date('c', $ts ?: time());
    }

    private static function cache_dir(): string
    {
        $upload = wp_upload_dir();
        return rtrim((string) ($upload['basedir'] ?? WP_CONTENT_DIR . '/uploads'), '/\\') . '/rkk-feeds';
    }

    /**
     * WP-CLI: `wp rkk feeds stats` / `wp rkk feeds rebuild` / `wp rkk feeds clear`.
     */
    public static function cli_command(array $args): void
    {
        $sub = $args[0] ?? 'stats';
        if ($sub === 'clear') {
            self::clear_cache();
            \WP_CLI::success('Кэш XML-фидов очищен.');
            return;
        }
        if ($sub === 'rebuild') {
            foreach (array_keys(self::FEEDS) as $slug) {
                $t0  = microtime(true);
                $xml = self::get_or_build_xml($slug, true);
                $ms  = (int) round((microtime(true) - $t0) * 1000);
                \WP_CLI::line(sprintf('  %-15s | %8d bytes | %d ms', $slug, strlen($xml), $ms));
            }
            \WP_CLI::success('Все XML-фиды пересобраны.');
            return;
        }

        $st = self::get_stats();
        \WP_CLI::line('Enabled: ' . (self::is_enabled() ? 'yes' : 'no'));
        \WP_CLI::line('Mode: ' . $st['mode'] . ' | Limit: ' . ($st['limit'] > 0 ? $st['limit'] : 'unlimited'));
        \WP_CLI::line(sprintf(
            'Eligible active plots: %d (with cadastral: %d) | listings: %d | effective in feed: %d',
            $st['eligible_plots'],
            $st['with_cadastral'],
            $st['eligible_listings'],
            $st['effective_items']
        ));
        foreach (self::get_feed_urls() as $slug => $url) {
            \WP_CLI::line("  [{$slug}] {$url}");
        }
    }
}
