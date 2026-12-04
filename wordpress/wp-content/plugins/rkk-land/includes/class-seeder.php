<?php
/**
 * Сидер базовых справочников (ВРИ, категории земель) и локаций Калининградской области.
 * Также регистрирует WP-CLI команду `wp rkk seed`.
 */

declare(strict_types=1);

namespace RkkLand;

if (!defined('ABSPATH')) {
    exit;
}

class Seeder
{
    public static function run(): array
    {
        $stats = [
            'land_use'      => self::seed_land_use(),
            'land_category' => self::seed_land_category(),
            'locations'     => self::seed_locations(),
            'settings'      => self::seed_settings(),
        ];
        return $stats;
    }

    private static function seed_land_use(): int
    {
        $items = [
            ['slug' => 'izhs',       'name' => 'ИЖС',          'description' => 'Индивидуальное жилищное строительство'],
            ['slug' => 'lph',        'name' => 'ЛПХ',          'description' => 'Личное подсобное хозяйство'],
            ['slug' => 'snt',        'name' => 'СНТ',          'description' => 'Садовое некоммерческое товарищество'],
            ['slug' => 'dnp',        'name' => 'ДНП',          'description' => 'Дачное некоммерческое партнёрство'],
            ['slug' => 'farm',       'name' => 'СХ',           'description' => 'Для сельскохозяйственного использования'],
            ['slug' => 'commercial', 'name' => 'Коммерческое', 'description' => 'Для коммерческого использования'],
        ];

        $created = 0;
        foreach ($items as $index => $item) {
            if (!term_exists($item['slug'], Post_Types::TAX_LAND_USE)) {
                $res = wp_insert_term($item['name'], Post_Types::TAX_LAND_USE, [
                    'slug'        => $item['slug'],
                    'description' => $item['description'],
                ]);
                if (!is_wp_error($res)) {
                    update_term_meta($res['term_id'], 'sort_order', $index);
                    $created++;
                }
            }
        }
        return $created;
    }

    private static function seed_land_category(): int
    {
        $items = [
            ['slug' => 'settlement',   'name' => 'Земли населённых пунктов'],
            ['slug' => 'agricultural', 'name' => 'Земли сельхозназначения'],
            ['slug' => 'industrial',   'name' => 'Земли промышленности'],
            ['slug' => 'forest',       'name' => 'Земли лесного фонда'],
        ];

        $created = 0;
        foreach ($items as $index => $item) {
            if (!term_exists($item['slug'], Post_Types::TAX_LAND_CATEGORY)) {
                $res = wp_insert_term($item['name'], Post_Types::TAX_LAND_CATEGORY, [
                    'slug' => $item['slug'],
                ]);
                if (!is_wp_error($res)) {
                    update_term_meta($res['term_id'], 'sort_order', $index);
                    $created++;
                }
            }
        }
        return $created;
    }

    private static function seed_locations(): int
    {
        $created = 0;

        // 1. Регион
        $region_id = self::ensure_location(
            'Калининградская область',
            'kaliningradskaja-oblast',
            0,
            'region',
            '',
            'в Калининградской области',
            0,
            $created
        );

        if (!$region_id) {
            return $created;
        }

        // 2. Городские округа
        $urban_okrugs = [
            ['name' => 'Калининград', 'slug' => 'kaliningrad', 'settlement_type' => 'г',   'sort_order' => 0, 'name_locative' => 'в Калининграде'],
            ['name' => 'Пионерский',  'slug' => 'pionerskij',  'settlement_type' => 'г',   'sort_order' => 1, 'name_locative' => 'в Пионерском'],
            ['name' => 'Светлогорск', 'slug' => 'svetlogorsk', 'settlement_type' => 'г',   'sort_order' => 2, 'name_locative' => 'в Светлогорске'],
            ['name' => 'Янтарный',    'slug' => 'yantarnyj',   'settlement_type' => 'пгт', 'sort_order' => 3, 'name_locative' => 'в Янтарном'],
        ];

        foreach ($urban_okrugs as $city) {
            self::ensure_location(
                $city['name'],
                $city['slug'],
                $region_id,
                'city',
                $city['settlement_type'],
                $city['name_locative'],
                $city['sort_order'],
                $created
            );
        }

        // 3. Муниципальные районы
        $districts = [
            ['name' => 'Багратионовский район', 'slug' => 'bagrationovskij-r-n', 'sort_order' => 10, 'name_locative' => 'в Багратионовском районе'],
            ['name' => 'Балтийский район',      'slug' => 'baltijskij-r-n',      'sort_order' => 11, 'name_locative' => 'в Балтийском районе'],
            ['name' => 'Гвардейский район',     'slug' => 'gvardejskij-r-n',     'sort_order' => 12, 'name_locative' => 'в Гвардейском районе'],
            ['name' => 'Гурьевский район',      'slug' => 'gur-evskij-r-n',      'sort_order' => 13, 'name_locative' => 'в Гурьевском районе'],
            ['name' => 'Гусевский район',       'slug' => 'gusevskij-r-n',       'sort_order' => 14, 'name_locative' => 'в Гусевском районе'],
            ['name' => 'Зеленоградский район',  'slug' => 'zelenogradskij-r-n',  'sort_order' => 15, 'name_locative' => 'в Зеленоградском районе'],
            ['name' => 'Краснознаменский район','slug' => 'krasnoznamenskij-r-n','sort_order' => 16, 'name_locative' => 'в Краснознаменском районе'],
            ['name' => 'Мамоновский район',     'slug' => 'mamonovskij-r-n',     'sort_order' => 17, 'name_locative' => 'в Мамоновском районе'],
            ['name' => 'Неманский район',       'slug' => 'nemanskij-r-n',       'sort_order' => 18, 'name_locative' => 'в Неманском районе'],
            ['name' => 'Нестеровский район',    'slug' => 'nesterovskij-r-n',    'sort_order' => 19, 'name_locative' => 'в Нестеровском районе'],
            ['name' => 'Озёрский район',        'slug' => 'ozerskij-r-n',        'sort_order' => 20, 'name_locative' => 'в Озёрском районе'],
            ['name' => 'Полесский район',       'slug' => 'polesskij-r-n',       'sort_order' => 21, 'name_locative' => 'в Полесском районе'],
            ['name' => 'Правдинский район',     'slug' => 'pravdinskij-r-n',     'sort_order' => 22, 'name_locative' => 'в Правдинском районе'],
            ['name' => 'Светловский район',     'slug' => 'svetlovskij-r-n',     'sort_order' => 23, 'name_locative' => 'в Светловском районе'],
            ['name' => 'Славский район',        'slug' => 'slavskij-r-n',        'sort_order' => 24, 'name_locative' => 'в Славском районе'],
            ['name' => 'Советский район',       'slug' => 'sovetskij-r-n',       'sort_order' => 25, 'name_locative' => 'в Советском районе'],
            ['name' => 'Черняховский район',    'slug' => 'chernjahovskij-r-n',  'sort_order' => 26, 'name_locative' => 'в Черняховском районе'],
        ];

        foreach ($districts as $district) {
            self::ensure_location(
                $district['name'],
                $district['slug'],
                $region_id,
                'district',
                '',
                $district['name_locative'],
                $district['sort_order'],
                $created
            );
        }

        return $created;
    }

    private static function ensure_location(
        string $name,
        string $slug,
        int $parent_id,
        string $type,
        string $settlement_type,
        string $name_locative,
        int $sort_order,
        int &$created
    ): int {
        $existing = get_term_by('slug', $slug, Post_Types::TAX_LOCATION);
        if ($existing instanceof \WP_Term) {
            return (int) $existing->term_id;
        }

        $res = wp_insert_term($name, Post_Types::TAX_LOCATION, [
            'slug'   => $slug,
            'parent' => $parent_id,
        ]);

        if (is_wp_error($res)) {
            return 0;
        }

        $term_id = (int) $res['term_id'];
        update_term_meta($term_id, 'location_type', $type);
        if ($settlement_type !== '') {
            update_term_meta($term_id, 'settlement_type', $settlement_type);
        }
        update_term_meta($term_id, 'name_locative', $name_locative);
        update_term_meta($term_id, 'sort_order', $sort_order);
        $created++;

        return $term_id;
    }

    private static function seed_settings(): int
    {
        if (get_option(Settings::OPTION_KEY) === false) {
            update_option(Settings::OPTION_KEY, Settings::defaults(), false);
            return 1;
        }
        return 0;
    }

    /**
     * Регистрация WP-CLI команды `wp rkk seed`.
     */
    public static function register_cli(): void
    {
        if (defined('WP_CLI') && WP_CLI) {
            \WP_CLI::add_command('rkk seed', static function (): void {
                Database::install();
                $stats = self::run();
                \WP_CLI::success(sprintf(
                    'Сидирование завершено: ВРИ=%d, Категории=%d, Локации=%d, Настройки=%d',
                    $stats['land_use'],
                    $stats['land_category'],
                    $stats['locations'],
                    $stats['settings']
                ));
            });
        }
    }
}
