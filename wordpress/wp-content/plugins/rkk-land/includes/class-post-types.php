<?php
/**
 * Регистрация Custom Post Types и таксономий РКК Земля.
 */

declare(strict_types=1);

namespace RkkLand;

if (!defined('ABSPATH')) {
    exit;
}

class Post_Types
{
    public const CPT_LISTING = 'rkk_listing';
    public const CPT_REALTOR = 'rkk_realtor';
    public const CPT_LEAD    = 'rkk_lead';

    public const TAX_LOCATION      = 'rkk_location';
    public const TAX_LAND_USE      = 'rkk_land_use';
    public const TAX_LAND_CATEGORY = 'rkk_land_category';

    public static function register(): void
    {
        add_action('init', [self::class, 'register_taxonomies'], 5);
        add_action('init', [self::class, 'register_post_types'], 6);
        add_action(self::TAX_LOCATION . '_add_form_fields', [self::class, 'location_add_fields']);
        add_action(self::TAX_LOCATION . '_edit_form_fields', [self::class, 'location_edit_fields']);
        add_action('created_' . self::TAX_LOCATION, [self::class, 'location_save_fields']);
        add_action('edited_' . self::TAX_LOCATION, [self::class, 'location_save_fields']);

        // Колонки и фильтр «У моря» в списке объявлений и заявок
        add_filter('manage_' . self::CPT_LISTING . '_posts_columns', [self::class, 'listing_columns']);
        add_action('manage_' . self::CPT_LISTING . '_posts_custom_column', [self::class, 'listing_column_content'], 10, 2);
        add_action('restrict_manage_posts', [self::class, 'listing_admin_filters']);
        add_action('pre_get_posts', [self::class, 'listing_admin_filter_query']);

        add_filter('manage_' . self::CPT_LEAD . '_posts_columns', [self::class, 'lead_columns']);
        add_action('manage_' . self::CPT_LEAD . '_posts_custom_column', [self::class, 'lead_column_content'], 10, 2);

        add_filter('manage_' . self::CPT_REALTOR . '_posts_columns', [self::class, 'realtor_columns']);
        add_action('manage_' . self::CPT_REALTOR . '_posts_custom_column', [self::class, 'realtor_column_content'], 10, 2);
    }

    public static function register_taxonomies(): void
    {
        // Иерархические локации (Область → Район → Город → Посёлок)
        register_taxonomy(self::TAX_LOCATION, [self::CPT_LISTING], [
            'labels' => [
                'name'              => 'Локации',
                'singular_name'     => 'Локация',
                'search_items'      => 'Поиск локаций',
                'all_items'         => 'Все локации',
                'parent_item'       => 'Родительская локация',
                'parent_item_colon' => 'Родительская локация:',
                'edit_item'         => 'Редактировать локацию',
                'update_item'       => 'Обновить локацию',
                'add_new_item'      => 'Добавить локацию',
                'new_item_name'     => 'Название локации',
                'menu_name'         => 'Локации',
            ],
            'hierarchical'      => true,
            'public'            => true,
            'show_ui'           => true,
            'show_admin_column' => true,
            'show_in_rest'      => true,
            'rewrite'           => [
                'slug'         => 'catalog/location',
                'with_front'   => false,
                'hierarchical' => true,
            ],
        ]);

        // Разрешённое использование (ВРИ: ИЖС, ЛПХ, СНТ...)
        register_taxonomy(self::TAX_LAND_USE, [self::CPT_LISTING], [
            'labels' => [
                'name'          => 'Виды использования (ВРИ)',
                'singular_name' => 'Вид использования',
                'search_items'  => 'Поиск ВРИ',
                'all_items'     => 'Все виды использования',
                'edit_item'     => 'Редактировать ВРИ',
                'update_item'   => 'Обновить ВРИ',
                'add_new_item'  => 'Добавить ВРИ',
                'menu_name'     => 'ВРИ (Назначение)',
            ],
            'hierarchical'      => false,
            'public'            => true,
            'show_ui'           => true,
            'show_admin_column' => true,
            'show_in_rest'      => true,
            'rewrite'           => [
                'slug'       => 'catalog/use',
                'with_front' => false,
            ],
        ]);

        // Категории земель
        register_taxonomy(self::TAX_LAND_CATEGORY, [self::CPT_LISTING], [
            'labels' => [
                'name'          => 'Категории земель',
                'singular_name' => 'Категория земель',
                'search_items'  => 'Поиск категорий',
                'all_items'     => 'Все категории земель',
                'edit_item'     => 'Редактировать категорию',
                'update_item'   => 'Обновить категорию',
                'add_new_item'  => 'Добавить категорию',
                'menu_name'     => 'Категории земель',
            ],
            'hierarchical'      => false,
            'public'            => false,
            'show_ui'           => true,
            'show_admin_column' => false,
            'show_in_rest'      => true,
        ]);
    }

    public static function register_post_types(): void
    {
        // Объявления о продаже участков
        register_post_type(self::CPT_LISTING, [
            'labels' => [
                'name'               => 'Объявления',
                'singular_name'      => 'Объявление',
                'menu_name'          => 'Объявления',
                'add_new'            => 'Добавить объявление',
                'add_new_item'       => 'Новое объявление',
                'edit_item'          => 'Редактировать объявление',
                'new_item'           => 'Новое объявление',
                'view_item'          => 'Смотреть объявление',
                'search_items'       => 'Поиск объявлений',
                'not_found'          => 'Объявления не найдены',
                'not_found_in_trash' => 'В корзине нет объявлений',
            ],
            'public'              => true,
            'has_archive'         => 'catalog',
            'rewrite'             => ['slug' => 'listing', 'with_front' => false],
            'menu_icon'           => 'dashicons-location-alt',
            'menu_position'       => 25,
            'supports'            => ['title', 'editor', 'thumbnail', 'excerpt', 'custom-fields'],
            'show_in_rest'        => true,
            'taxonomies'          => [self::TAX_LOCATION, self::TAX_LAND_USE, self::TAX_LAND_CATEGORY],
        ]);

        // Риэлторы
        register_post_type(self::CPT_REALTOR, [
            'labels' => [
                'name'          => 'Риэлторы',
                'singular_name' => 'Риэлтор',
                'menu_name'     => 'Риэлторы',
                'add_new'       => 'Добавить риэлтора',
                'add_new_item'  => 'Новый риэлтор',
                'edit_item'     => 'Редактировать риэлтора',
            ],
            'public'        => false,
            'show_ui'       => true,
            'show_in_menu'  => 'rkk-land',
            'supports'      => ['title', 'thumbnail'],
            'show_in_rest'  => false,
        ]);

        // Заявки (Лиды)
        register_post_type(self::CPT_LEAD, [
            'labels' => [
                'name'          => 'Заявки (Лиды)',
                'singular_name' => 'Заявка',
                'menu_name'     => 'Заявки',
                'add_new'       => 'Добавить заявку',
                'add_new_item'  => 'Новая заявка',
                'edit_item'     => 'Просмотр заявки',
            ],
            'public'        => false,
            'show_ui'       => true,
            'show_in_menu'  => 'rkk-land',
            'supports'      => ['title'],
            'show_in_rest'  => false,
        ]);
    }

    /**
     * Дополнительные поля при создании локации (term meta).
     */
    public static function location_add_fields(): void
    {
        ?>
        <div class="form-field">
            <label for="rkk_location_type">Тип локации</label>
            <select name="rkk_location_type" id="rkk_location_type">
                <option value="settlement">Населённый пункт (settlement)</option>
                <option value="city">Город / Городской округ (city)</option>
                <option value="district">Район (district)</option>
                <option value="region">Регион / Область (region)</option>
            </select>
        </div>
        <div class="form-field">
            <label for="rkk_settlement_type">Сокращение типа (г, пос, пгт, с)</label>
            <input type="text" name="rkk_settlement_type" id="rkk_settlement_type" value="">
        </div>
        <div class="form-field">
            <label for="rkk_name_locative">Предложный падеж для SEO («в Калининграде»)</label>
            <input type="text" name="rkk_name_locative" id="rkk_name_locative" value="">
        </div>
        <div class="form-field">
            <label for="rkk_fias_id">FIAS ID</label>
            <input type="text" name="rkk_fias_id" id="rkk_fias_id" value="">
        </div>
        <div class="form-field">
            <label for="rkk_sort_order">Порядок сортировки</label>
            <input type="number" name="rkk_sort_order" id="rkk_sort_order" value="0">
        </div>
        <?php
    }

    /**
     * Дополнительные поля при редактировании локации.
     */
    public static function location_edit_fields(\WP_Term $term): void
    {
        $type            = (string) get_term_meta($term->term_id, 'location_type', true);
        $settlement_type = (string) get_term_meta($term->term_id, 'settlement_type', true);
        $name_locative   = (string) get_term_meta($term->term_id, 'name_locative', true);
        $fias_id         = (string) get_term_meta($term->term_id, 'fias_id', true);
        $sort_order      = (int) get_term_meta($term->term_id, 'sort_order', true);
        ?>
        <tr class="form-field">
            <th><label for="rkk_location_type">Тип локации</label></th>
            <td>
                <select name="rkk_location_type" id="rkk_location_type">
                    <option value="settlement" <?php selected($type, 'settlement'); ?>>Населённый пункт (settlement)</option>
                    <option value="city" <?php selected($type, 'city'); ?>>Город / Городской округ (city)</option>
                    <option value="district" <?php selected($type, 'district'); ?>>Район (district)</option>
                    <option value="region" <?php selected($type, 'region'); ?>>Регион / Область (region)</option>
                </select>
            </td>
        </tr>
        <tr class="form-field">
            <th><label for="rkk_settlement_type">Сокращение типа (г, пос, пгт, с)</label></th>
            <td><input type="text" name="rkk_settlement_type" id="rkk_settlement_type" value="<?php echo esc_attr($settlement_type); ?>"></td>
        </tr>
        <tr class="form-field">
            <th><label for="rkk_name_locative">Предложный падеж для SEO</label></th>
            <td><input type="text" name="rkk_name_locative" id="rkk_name_locative" value="<?php echo esc_attr($name_locative); ?>" placeholder="в Калининграде"></td>
        </tr>
        <tr class="form-field">
            <th><label for="rkk_fias_id">FIAS ID</label></th>
            <td><input type="text" name="rkk_fias_id" id="rkk_fias_id" value="<?php echo esc_attr($fias_id); ?>"></td>
        </tr>
        <tr class="form-field">
            <th><label for="rkk_sort_order">Порядок сортировки</label></th>
            <td><input type="number" name="rkk_sort_order" id="rkk_sort_order" value="<?php echo esc_attr((string) $sort_order); ?>"></td>
        </tr>
        <?php
    }

    public static function location_save_fields(int $term_id): void
    {
        if (isset($_POST['rkk_location_type'])) {
            update_term_meta($term_id, 'location_type', sanitize_text_field(wp_unslash($_POST['rkk_location_type'])));
        }
        if (isset($_POST['rkk_settlement_type'])) {
            update_term_meta($term_id, 'settlement_type', sanitize_text_field(wp_unslash($_POST['rkk_settlement_type'])));
        }
        if (isset($_POST['rkk_name_locative'])) {
            update_term_meta($term_id, 'name_locative', sanitize_text_field(wp_unslash($_POST['rkk_name_locative'])));
        }
        if (isset($_POST['rkk_fias_id'])) {
            update_term_meta($term_id, 'fias_id', sanitize_text_field(wp_unslash($_POST['rkk_fias_id'])));
        }
        if (isset($_POST['rkk_sort_order'])) {
            update_term_meta($term_id, 'sort_order', (int) $_POST['rkk_sort_order']);
        }
    }

    public static function listing_columns(array $columns): array
    {
        $new = [];
        foreach ($columns as $k => $v) {
            $new[$k] = $v;
            if ($k === 'title') {
                $new['rkk_plots']    = 'Участки';
                $new['rkk_price']    = 'Цена';
                $new['rkk_area']     = 'Площадь';
                $new['rkk_near_sea'] = 'У моря';
                $new['rkk_featured'] = 'Спец.';
            }
        }
        return $new;
    }

    public static function listing_column_content(string $column, int $post_id): void
    {
        switch ($column) {
            case 'rkk_plots':
                $count = (int) get_post_meta($post_id, '_rkk_plots_count', true);
                echo '<strong>' . esc_html((string) $count) . '</strong> акт.';
                break;
            case 'rkk_price':
                echo esc_html(Listing_Service::format_price_range($post_id));
                break;
            case 'rkk_area':
                echo esc_html(Listing_Service::format_area_range($post_id));
                break;
            case 'rkk_near_sea':
                echo get_post_meta($post_id, '_rkk_near_sea', true) === '1' ? '🌊 Да' : '—';
                break;
            case 'rkk_featured':
                echo get_post_meta($post_id, '_rkk_is_featured', true) ? '⭐' : '—';
                break;
        }
    }

    /**
     * Выпадающий фильтр «У моря» в админском списке объявлений.
     */
    public static function listing_admin_filters(string $post_type): void
    {
        if ($post_type !== self::CPT_LISTING) {
            return;
        }
        $cur = isset($_GET['rkk_near_sea']) ? sanitize_text_field(wp_unslash($_GET['rkk_near_sea'])) : '';
        ?>
        <select name="rkk_near_sea">
            <option value="">У моря: все</option>
            <option value="1" <?php selected($cur, '1'); ?>>🌊 Только у моря (≤ 6 км)</option>
            <option value="0" <?php selected($cur, '0'); ?>>Не у моря</option>
        </select>
        <?php
    }

    /**
     * Применение фильтра «У моря» в админском списке объявлений.
     */
    public static function listing_admin_filter_query(\WP_Query $query): void
    {
        if (!is_admin() || !$query->is_main_query() || $query->get('post_type') !== self::CPT_LISTING) {
            return;
        }
        $val = isset($_GET['rkk_near_sea']) ? sanitize_text_field(wp_unslash($_GET['rkk_near_sea'])) : '';
        if ($val === '1') {
            $query->set('meta_query', [[
                'key'   => '_rkk_near_sea',
                'value' => '1',
            ]]);
        } elseif ($val === '0') {
            $query->set('meta_query', [
                'relation' => 'OR',
                ['key' => '_rkk_near_sea', 'compare' => 'NOT EXISTS'],
                ['key' => '_rkk_near_sea', 'value' => '1', 'compare' => '!='],
            ]);
        }
    }

    public static function lead_columns(array $columns): array
    {
        return [
            'cb'          => $columns['cb'] ?? '<input type="checkbox">',
            'title'       => 'Заявка',
            'lead_phone'  => 'Телефон',
            'lead_status' => 'Статус',
            'lead_source' => 'Источник',
            'date'        => 'Дата',
        ];
    }

    public static function lead_column_content(string $column, int $post_id): void
    {
        $statuses = [
            'new'        => ['Новый', '#2563eb'],
            'processing' => ['В работе', '#d97706'],
            'completed'  => ['Завершён', '#16a34a'],
            'rejected'   => ['Отклонён', '#dc2626'],
        ];
        switch ($column) {
            case 'lead_phone':
                echo '<strong>' . esc_html((string) get_post_meta($post_id, '_rkk_lead_phone', true)) . '</strong>';
                break;
            case 'lead_status':
                $st   = (string) get_post_meta($post_id, '_rkk_lead_status', true) ?: 'new';
                $info = $statuses[$st] ?? [$st, '#64748b'];
                echo '<span style="display:inline-block;padding:2px 8px;border-radius:999px;color:#fff;font-size:12px;background:' . esc_attr($info[1]) . '">' . esc_html($info[0]) . '</span>';
                break;
            case 'lead_source':
                $url = (string) get_post_meta($post_id, '_rkk_lead_source_url', true);
                echo $url ? '<a href="' . esc_url($url) . '" target="_blank" rel="noopener">' . esc_html(wp_parse_url($url, PHP_URL_PATH) ?: $url) . '</a>' : '—';
                break;
        }
    }

    public static function realtor_columns(array $columns): array
    {
        return [
            'cb'             => $columns['cb'] ?? '<input type="checkbox">',
            'title'          => 'ФИО риэлтора',
            'realtor_phone'  => 'Телефон',
            'realtor_email'  => 'Email',
            'realtor_active' => 'Активен',
        ];
    }

    public static function realtor_column_content(string $column, int $post_id): void
    {
        switch ($column) {
            case 'realtor_phone':
                echo esc_html((string) get_post_meta($post_id, '_rkk_realtor_phone', true));
                break;
            case 'realtor_email':
                echo esc_html((string) get_post_meta($post_id, '_rkk_realtor_email', true));
                break;
            case 'realtor_active':
                $active = get_post_meta($post_id, '_rkk_realtor_is_active', true);
                echo ($active === '' || $active === '1') ? '✅ Да' : '❌ Нет';
                break;
        }
    }
}
