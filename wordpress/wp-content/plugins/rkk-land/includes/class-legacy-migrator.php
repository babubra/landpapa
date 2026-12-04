<?php
/**
 * Идемпотентный WP-CLI мигратор данных и изображений из LandPapa (PostgreSQL/PostGIS) в WordPress.
 *
 * Использование:
 *   wp rkk import-legacy /migration/export.json /migration/uploads
 */

declare(strict_types=1);

namespace RkkLand;

if (!defined('ABSPATH')) {
    exit;
}

class Legacy_Migrator
{
    private array $stats = [];
    private array $missing_files = [];
    private array $uploaded_cache = []; // relative_path => attachment_id

    public static function register_cli(): void
    {
        if (defined('WP_CLI') && WP_CLI) {
            \WP_CLI::add_command('rkk import-legacy', [self::class, 'cli_import']);
        }
    }

    /**
     * WP-CLI обработчик: wp rkk import-legacy <json_file> [uploads_dir]
     */
    public static function cli_import(array $args): void
    {
        $json_path   = $args[0] ?? '/migration/export.json';
        $uploads_dir = rtrim($args[1] ?? '/migration/uploads', '/');

        if (!file_exists($json_path)) {
            \WP_CLI::error("Файл экспорта не найден: {$json_path}");
        }

        $raw  = file_get_contents($json_path);
        $data = json_decode((string) $raw, true);
        if (!is_array($data)) {
            \WP_CLI::error('Не удалось распарсить JSON-файл экспорта.');
        }

        // Подключаем функции Медиатеки WP
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';

        Database::install();

        $migrator = new self();
        $migrator->run($data, $uploads_dir);
    }

    private function run(array $data, string $uploads_dir): void
    {
        \WP_CLI::log('=== Старт миграции LandPapa -> WordPress ===');

        $ref_map      = $this->import_references($data['references'] ?? []);
        $loc_map      = $this->import_locations($data['locations'] ?? []);
        $realtor_map  = $this->import_realtors($data['realtors'] ?? []);
        $owner_map    = $this->import_owners($data['owners'] ?? []);
        $this->import_settings_and_pages($data['settings'] ?? [], $uploads_dir);
        $listing_map  = $this->import_listings($data['listings'] ?? [], $loc_map, $realtor_map, $uploads_dir);
        $this->import_plots($data['plots'] ?? [], $listing_map, $ref_map, $owner_map);
        $news_map     = $this->import_news($data['news'] ?? [], $uploads_dir);
        $this->import_images($data['images'] ?? [], $listing_map, $news_map, $uploads_dir);
        $this->import_leads($data['leads'] ?? []);

        // Пересчитываем агрегаты всех объявлений и сбрасываем ЧПУ
        foreach ($listing_map as $wp_id) {
            Plot_Repository::sync_listing_aggregates($wp_id);
        }
        flush_rewrite_rules();

        \WP_CLI::log('');
        \WP_CLI::log('=== Итоговый отчёт миграции (Audit Report) ===');
        foreach ($this->stats as $entity => $s) {
            \WP_CLI::log(sprintf(
                '  %-14s | в PG: %4d | перенесено/обновлено: %4d | пропущено/ошибок: %d',
                $entity,
                $s['source'],
                $s['ok'],
                $s['err']
            ));
        }

        if (!empty($this->missing_files)) {
            \WP_CLI::warning('Отсутствующие файлы в uploads (' . count($this->missing_files) . '):');
            foreach (array_slice(array_unique($this->missing_files), 0, 20) as $f) {
                \WP_CLI::log('  - ' . $f);
            }
        }

        \WP_CLI::success('Миграция полностью завершена!');
    }

    private function import_references(array $rows): array
    {
        $map = [];
        $ok  = 0;
        $err = 0;

        foreach ($rows as $r) {
            $tax = ($r['type'] ?? '') === 'land_category' ? Post_Types::TAX_LAND_CATEGORY : Post_Types::TAX_LAND_USE;
            $slug = sanitize_title((string) ($r['code'] ?? $r['name'] ?? ''));
            $name = (string) ($r['name'] ?? $slug);

            $existing = get_term_by('slug', $slug, $tax);
            if ($existing instanceof \WP_Term) {
                $term_id = (int) $existing->term_id;
                wp_update_term($term_id, $tax, [
                    'name'        => $name,
                    'description' => (string) ($r['description'] ?? ''),
                ]);
            } else {
                $res = wp_insert_term($name, $tax, [
                    'slug'        => $slug,
                    'description' => (string) ($r['description'] ?? ''),
                ]);
                if (is_wp_error($res)) {
                    $err++;
                    continue;
                }
                $term_id = (int) $res['term_id'];
            }

            update_term_meta($term_id, 'sort_order', (int) ($r['sort_order'] ?? 0));
            update_term_meta($term_id, '_rkk_legacy_id', (int) $r['id']);
            $map[(int) $r['id']] = $term_id;
            $ok++;
        }

        $this->stats['references'] = ['source' => count($rows), 'ok' => $ok, 'err' => $err];
        return $map;
    }

    private function import_locations(array $rows): array
    {
        $map       = [];
        $remaining = $rows;
        $ok        = 0;
        $err       = 0;

        // Многопроходная вставка от корня (parent_id = null) к листьям
        for ($pass = 0; $pass < 6 && !empty($remaining); $pass++) {
            $next = [];
            foreach ($remaining as $r) {
                $old_parent = $r['parent_id'] !== null ? (int) $r['parent_id'] : null;
                if ($old_parent !== null && !isset($map[$old_parent])) {
                    $next[] = $r;
                    continue;
                }

                $wp_parent = $old_parent !== null ? $map[$old_parent] : 0;
                $slug      = sanitize_title((string) ($r['slug'] ?? $r['name']));
                $name      = (string) $r['name'];

                $existing = get_term_by('slug', $slug, Post_Types::TAX_LOCATION);
                if ($existing instanceof \WP_Term) {
                    $term_id = (int) $existing->term_id;
                    wp_update_term($term_id, Post_Types::TAX_LOCATION, [
                        'name'        => $name,
                        'parent'      => $wp_parent,
                        'description' => (string) ($r['description'] ?? ''),
                    ]);
                } else {
                    $res = wp_insert_term($name, Post_Types::TAX_LOCATION, [
                        'slug'        => $slug,
                        'parent'      => $wp_parent,
                        'description' => (string) ($r['description'] ?? ''),
                    ]);
                    if (is_wp_error($res)) {
                        $err++;
                        continue;
                    }
                    $term_id = (int) $res['term_id'];
                }

                update_term_meta($term_id, 'location_type', strtolower((string) ($r['type'] ?? 'settlement')));
                if (!empty($r['settlement_type'])) {
                    update_term_meta($term_id, 'settlement_type', (string) $r['settlement_type']);
                }
                if (!empty($r['fias_id'])) {
                    update_term_meta($term_id, 'fias_id', (string) $r['fias_id']);
                }
                if (!empty($r['name_locative'])) {
                    update_term_meta($term_id, 'name_locative', (string) $r['name_locative']);
                }
                update_term_meta($term_id, 'sort_order', (int) ($r['sort_order'] ?? 0));
                update_term_meta($term_id, '_rkk_legacy_id', (int) $r['id']);

                $map[(int) $r['id']] = $term_id;
                $ok++;
            }
            $remaining = $next;
        }

        $err += count($remaining);
        $this->stats['locations'] = ['source' => count($rows), 'ok' => $ok, 'err' => $err];
        return $map;
    }

    private function import_realtors(array $rows): array
    {
        $map = [];
        $ok  = 0;
        $err = 0;

        foreach ($rows as $r) {
            $legacy_id = (int) $r['id'];
            $post_id   = $this->find_post_by_legacy_id(Post_Types::CPT_REALTOR, $legacy_id);

            $post_data = [
                'post_type'   => Post_Types::CPT_REALTOR,
                'post_status' => 'publish',
                'post_title'  => (string) ($r['name'] ?? 'Риэлтор'),
            ];
            if ($post_id) {
                $post_data['ID'] = $post_id;
                $res             = wp_update_post($post_data, true);
            } else {
                $res = wp_insert_post($post_data, true);
            }

            if (is_wp_error($res)) {
                $err++;
                continue;
            }

            $wp_id = (int) $res;
            update_post_meta($wp_id, '_rkk_legacy_id', $legacy_id);
            update_post_meta($wp_id, '_rkk_realtor_phone', (string) ($r['phone'] ?? ''));
            update_post_meta($wp_id, '_rkk_realtor_email', (string) ($r['email'] ?? ''));
            update_post_meta($wp_id, '_rkk_realtor_is_active', !empty($r['is_active']) ? '1' : '0');

            $map[$legacy_id] = $wp_id;
            $ok++;
        }

        $this->stats['realtors'] = ['source' => count($rows), 'ok' => $ok, 'err' => $err];
        return $map;
    }

    private function import_owners(array $rows): array
    {
        global $wpdb;
        $table = Database::owners_table();
        $map   = [];
        $ok    = 0;

        foreach ($rows as $r) {
            $name  = (string) ($r['name'] ?? 'Владелец');
            $phone = !empty($r['phone']) ? (string) $r['phone'] : null;

            $existing_id = $wpdb->get_var($wpdb->prepare(
                "SELECT id FROM {$table} WHERE name = %s AND (phone = %s OR (phone IS NULL AND %s IS NULL)) LIMIT 1",
                $name,
                $phone,
                $phone
            ));

            if ($existing_id) {
                Owner_Repository::update((int) $existing_id, $r);
                $map[(int) $r['id']] = (int) $existing_id;
            } else {
                $map[(int) $r['id']] = Owner_Repository::create($r);
            }
            $ok++;
        }

        $this->stats['owners'] = ['source' => count($rows), 'ok' => $ok, 'err' => 0];
        return $map;
    }

    private function import_settings_and_pages(array $rows, string $uploads_dir): void
    {
        $kv = [];
        foreach ($rows as $r) {
            if (!empty($r['key'])) {
                $kv[(string) $r['key']] = (string) ($r['value'] ?? '');
            }
        }

        // Импортируем картинки настроек (hero_image, placeholder_image) в Медиатеку WP
        foreach (['hero_image', 'placeholder_image'] as $img_key) {
            if (!empty($kv[$img_key])) {
                $att_id = $this->import_media_file($kv[$img_key], $uploads_dir, 0);
                if ($att_id) {
                    $url = wp_get_attachment_url($att_id);
                    if ($url) {
                        $kv[$img_key] = $url;
                    }
                }
            }
        }

        Settings::update($kv);

        // Перенос контента страниц О нас / Контакты / Политика конфиденциальности
        $page_map = [
            'about_page'     => ['slug' => 'about', 'title' => 'О компании'],
            'contacts_page'  => ['slug' => 'contacts', 'title' => 'Контакты'],
            'privacy_policy' => ['slug' => 'privacy-policy', 'title' => 'Политика конфиденциальности'],
        ];

        foreach ($page_map as $key => $meta) {
            if (empty($kv[$key])) {
                continue;
            }
            $html = $this->rewrite_inline_uploads($kv[$key], $uploads_dir, 0);
            $page = get_page_by_path($meta['slug'], OBJECT, 'page');
            if ($page instanceof \WP_Post) {
                wp_update_post(['ID' => $page->ID, 'post_content' => $html]);
            } else {
                wp_insert_post([
                    'post_type'    => 'page',
                    'post_status'  => 'publish',
                    'post_name'    => $meta['slug'],
                    'post_title'   => $meta['title'],
                    'post_content' => $html,
                ]);
            }
        }

        $this->stats['settings'] = ['source' => count($rows), 'ok' => count($kv), 'err' => 0];
    }

    private function import_listings(array $rows, array $loc_map, array $realtor_map, string $uploads_dir): array
    {
        $map = [];
        $ok  = 0;
        $err = 0;

        foreach ($rows as $r) {
            $legacy_id = (int) $r['id'];
            $slug      = sanitize_title((string) ($r['slug'] ?? 'listing-' . $legacy_id));
            $post_id   = $this->find_post_by_legacy_id(Post_Types::CPT_LISTING, $legacy_id);

            if (!$post_id) {
                $by_slug = get_page_by_path($slug, OBJECT, Post_Types::CPT_LISTING);
                if ($by_slug instanceof \WP_Post) {
                    $post_id = (int) $by_slug->ID;
                }
            }

            $post_data = [
                'post_type'    => Post_Types::CPT_LISTING,
                'post_status'  => !empty($r['is_published']) ? 'publish' : 'draft',
                'post_name'    => $slug,
                'post_title'   => (string) ($r['title'] ?? 'Участок'),
                'post_content' => (string) ($r['description'] ?? ''),
            ];
            if (!empty($r['created_at'])) {
                $post_data['post_date'] = $this->format_mysql_date((string) $r['created_at']);
            }

            if ($post_id) {
                $post_data['ID'] = $post_id;
                $res             = wp_update_post($post_data, true);
            } else {
                $res = wp_insert_post($post_data, true);
            }

            if (is_wp_error($res)) {
                $err++;
                continue;
            }

            $wp_id = (int) $res;
            // Переписываем встроенные картинки /uploads/... в описании
            if (!empty($r['description'])) {
                $rewritten = $this->rewrite_inline_uploads((string) $r['description'], $uploads_dir, $wp_id);
                if ($rewritten !== $r['description']) {
                    wp_update_post(['ID' => $wp_id, 'post_content' => $rewritten]);
                }
            }

            update_post_meta($wp_id, '_rkk_legacy_id', $legacy_id);
            update_post_meta($wp_id, '_rkk_is_featured', !empty($r['is_featured']) ? '1' : '0');
            if (!empty($r['realtor_id']) && isset($realtor_map[(int) $r['realtor_id']])) {
                update_post_meta($wp_id, '_rkk_realtor_id', $realtor_map[(int) $r['realtor_id']]);
            }
            if (!empty($r['meta_title'])) {
                update_post_meta($wp_id, '_rkk_meta_title', (string) $r['meta_title']);
            }
            if (!empty($r['meta_description'])) {
                update_post_meta($wp_id, '_rkk_meta_description', (string) $r['meta_description']);
            }
            if (!empty($r['location_id']) && isset($loc_map[(int) $r['location_id']])) {
                wp_set_object_terms($wp_id, [$loc_map[(int) $r['location_id']]], Post_Types::TAX_LOCATION, false);
            }

            $map[$legacy_id] = $wp_id;
            $ok++;
        }

        $this->stats['listings'] = ['source' => count($rows), 'ok' => $ok, 'err' => $err];
        return $map;
    }

    private function import_plots(array $rows, array $listing_map, array $ref_map, array $owner_map): void
    {
        $ok  = 0;
        $err = 0;

        foreach ($rows as $r) {
            $polygon_coords = $this->extract_polygon_latlng($r['polygon_geojson'] ?? null);

            $payload = [
                'listing_id'              => (!empty($r['listing_id']) && isset($listing_map[(int) $r['listing_id']])) ? $listing_map[(int) $r['listing_id']] : null,
                'cadastral_number'        => $r['cadastral_number'] ?? null,
                'land_use_term_id'        => (!empty($r['land_use_id']) && isset($ref_map[(int) $r['land_use_id']])) ? $ref_map[(int) $r['land_use_id']] : null,
                'land_category_term_id'   => (!empty($r['land_category_id']) && isset($ref_map[(int) $r['land_category_id']])) ? $ref_map[(int) $r['land_category_id']] : null,
                'area'                    => $r['area'] ?? null,
                'address'                 => $r['address'] ?? null,
                'price_public'            => $r['price_public'] ?? null,
                'price_per_sotka'         => $r['price_per_sotka'] ?? null,
                'price_private'           => $r['price_private'] ?? null,
                'price_per_sotka_private' => $r['price_per_sotka_private'] ?? null,
                'status'                  => strtolower((string) ($r['status'] ?? 'active')),
                'owner_id'                => (!empty($r['owner_id']) && isset($owner_map[(int) $r['owner_id']])) ? $owner_map[(int) $r['owner_id']] : null,
                'comment'                 => $r['comment'] ?? null,
            ];

            if ($polygon_coords !== null) {
                $payload['polygon_coords'] = $polygon_coords;
            }
            if ($r['centroid_lat'] !== null && $r['centroid_lng'] !== null) {
                $payload['centroid_lat'] = (float) $r['centroid_lat'];
                $payload['centroid_lng'] = (float) $r['centroid_lng'];
            }

            $cad      = trim((string) ($r['cadastral_number'] ?? ''));
            $existing = $cad !== '' ? Plot_Repository::find_by_cadastral($cad) : null;

            if ($existing) {
                Plot_Repository::update((int) $existing['id'], $payload);
                $ok++;
            } else {
                $new_id = Plot_Repository::create($payload);
                if ($new_id > 0) {
                    $ok++;
                } else {
                    $err++;
                }
            }
        }

        $this->stats['plots'] = ['source' => count($rows), 'ok' => $ok, 'err' => $err];
    }

    private function import_news(array $rows, string $uploads_dir): array
    {
        $map = [];
        $ok  = 0;
        $err = 0;

        foreach ($rows as $r) {
            $legacy_id = (int) $r['id'];
            $slug      = sanitize_title((string) ($r['slug'] ?? 'news-' . $legacy_id));
            $post_id   = $this->find_post_by_legacy_id('post', $legacy_id);

            if (!$post_id) {
                $by_slug = get_page_by_path($slug, OBJECT, 'post');
                if ($by_slug instanceof \WP_Post) {
                    $post_id = (int) $by_slug->ID;
                }
            }

            $date_src  = (string) ($r['published_at'] ?: $r['created_at'] ?: '');
            $post_data = [
                'post_type'    => 'post',
                'post_status'  => !empty($r['is_published']) ? 'publish' : 'draft',
                'post_name'    => $slug,
                'post_title'   => (string) ($r['title'] ?? 'Новость'),
                'post_excerpt' => (string) ($r['excerpt'] ?? ''),
                'post_content' => (string) ($r['content'] ?? ''),
            ];
            if ($date_src !== '') {
                $post_data['post_date'] = $this->format_mysql_date($date_src);
            }

            if ($post_id) {
                $post_data['ID'] = $post_id;
                $res             = wp_update_post($post_data, true);
            } else {
                $res = wp_insert_post($post_data, true);
            }

            if (is_wp_error($res)) {
                $err++;
                continue;
            }

            $wp_id = (int) $res;
            if (!empty($r['content'])) {
                $rewritten = $this->rewrite_inline_uploads((string) $r['content'], $uploads_dir, $wp_id);
                if ($rewritten !== $r['content']) {
                    wp_update_post(['ID' => $wp_id, 'post_content' => $rewritten]);
                }
            }

            update_post_meta($wp_id, '_rkk_legacy_id', $legacy_id);
            update_post_meta($wp_id, '_rkk_views_count', (int) ($r['views_count'] ?? 0));
            if (!empty($r['meta_title'])) {
                update_post_meta($wp_id, '_rkk_meta_title', (string) $r['meta_title']);
            }
            if (!empty($r['meta_description'])) {
                update_post_meta($wp_id, '_rkk_meta_description', (string) $r['meta_description']);
            }

            $map[$legacy_id] = $wp_id;
            $ok++;
        }

        $this->stats['news'] = ['source' => count($rows), 'ok' => $ok, 'err' => $err];
        return $map;
    }

    private function import_images(array $rows, array $listing_map, array $news_map, string $uploads_dir): void
    {
        $galleries = []; // listing_wp_id => [att_id, ...]
        $main_pics = []; // post_wp_id => att_id
        $ok        = 0;
        $err       = 0;

        foreach ($rows as $r) {
            $entity_type = (string) ($r['entity_type'] ?? '');
            $entity_id   = !empty($r['entity_id']) ? (int) $r['entity_id'] : 0;
            $parent_post = 0;

            if ($entity_type === 'listing' && isset($listing_map[$entity_id])) {
                $parent_post = $listing_map[$entity_id];
            } elseif ($entity_type === 'news' && isset($news_map[$entity_id])) {
                $parent_post = $news_map[$entity_id];
            }

            $att_id = $this->import_media_file(
                (string) ($r['url'] ?? ''),
                $uploads_dir,
                $parent_post,
                (string) ($r['alt'] ?? ''),
                (string) ($r['title'] ?? '')
            );

            if (!$att_id) {
                $err++;
                continue;
            }

            if ($parent_post > 0) {
                if (!empty($r['is_main']) || !isset($main_pics[$parent_post])) {
                    if (!empty($r['is_main'])) {
                        $main_pics[$parent_post] = $att_id;
                    } elseif (!isset($main_pics[$parent_post])) {
                        $main_pics[$parent_post] = $att_id;
                    }
                }
                if ($entity_type === 'listing') {
                    $galleries[$parent_post][] = $att_id;
                }
            }
            $ok++;
        }

        foreach ($main_pics as $post_id => $att_id) {
            set_post_thumbnail($post_id, $att_id);
        }

        foreach ($galleries as $listing_id => $att_ids) {
            $thumb   = (int) get_post_thumbnail_id($listing_id);
            $ordered = array_values(array_unique(array_filter($att_ids, static fn ($id) => $id !== $thumb)));
            update_post_meta($listing_id, '_rkk_gallery_ids', implode(',', $ordered));
        }

        $this->stats['images'] = ['source' => count($rows), 'ok' => $ok, 'err' => $err];
    }

    private function import_leads(array $rows): void
    {
        $ok  = 0;
        $err = 0;

        foreach ($rows as $r) {
            $legacy_id = (int) $r['id'];
            if ($this->find_post_by_legacy_id(Post_Types::CPT_LEAD, $legacy_id)) {
                $ok++;
                continue;
            }

            $name  = (string) ($r['name'] ?? '');
            $phone = (string) ($r['phone'] ?? '');
            $title = sprintf('Заявка: %s (%s)', $name !== '' ? $name : 'Без имени', $phone);

            $res = wp_insert_post([
                'post_type'   => Post_Types::CPT_LEAD,
                'post_status' => 'publish',
                'post_title'  => $title,
                'post_date'   => !empty($r['created_at']) ? $this->format_mysql_date((string) $r['created_at']) : current_time('mysql'),
            ], true);

            if (is_wp_error($res)) {
                $err++;
                continue;
            }

            $wp_id = (int) $res;
            update_post_meta($wp_id, '_rkk_legacy_id', $legacy_id);
            update_post_meta($wp_id, '_rkk_lead_name', $name);
            update_post_meta($wp_id, '_rkk_lead_phone', $phone);
            update_post_meta($wp_id, '_rkk_lead_comment', (string) ($r['comment'] ?? ''));
            update_post_meta($wp_id, '_rkk_lead_source_url', (string) ($r['source_url'] ?? ''));
            update_post_meta($wp_id, '_rkk_lead_ip', (string) ($r['ip_address'] ?? ''));
            update_post_meta($wp_id, '_rkk_lead_ua', (string) ($r['user_agent'] ?? ''));
            update_post_meta($wp_id, '_rkk_lead_status', (string) ($r['status'] ?? 'new'));
            $ok++;
        }

        $this->stats['leads'] = ['source' => count($rows), 'ok' => $ok, 'err' => $err];
    }

    /**
     * Импорт файла изображения из локальной папки uploads в Медиатеку WordPress (с кэшем и дедупликацией).
     */
    private function import_media_file(
        string $legacy_url,
        string $uploads_dir,
        int $parent_post_id = 0,
        string $alt = '',
        string $title = ''
    ): ?int {
        $rel = $this->normalize_upload_relative_path($legacy_url);
        if ($rel === '') {
            return null;
        }

        if (isset($this->uploaded_cache[$rel])) {
            return $this->uploaded_cache[$rel];
        }

        // Проверяем, не импортирован ли файл ранее
        $existing = get_posts([
            'post_type'      => 'attachment',
            'post_status'    => 'inherit',
            'meta_key'       => '_rkk_legacy_path',
            'meta_value'     => $rel,
            'posts_per_page' => 1,
            'fields'         => 'ids',
        ]);
        if (!empty($existing)) {
            $att_id                     = (int) $existing[0];
            $this->uploaded_cache[$rel] = $att_id;
            return $att_id;
        }

        $src_file = $uploads_dir . '/' . ltrim($rel, '/');
        if (!file_exists($src_file) || !is_file($src_file)) {
            $this->missing_files[] = $rel;
            return null;
        }

        // Копируем во временный файл для media_handle_sideload (sideload перемещает файл)
        $tmp_file = wp_tempnam(basename($src_file));
        if (!copy($src_file, $tmp_file)) {
            @unlink($tmp_file);
            return null;
        }

        $file_array = [
            'name'     => basename($src_file),
            'tmp_name' => $tmp_file,
        ];

        $att_id = media_handle_sideload($file_array, $parent_post_id, $title !== '' ? $title : null);
        if (is_wp_error($att_id)) {
            @unlink($tmp_file);
            return null;
        }

        $att_id = (int) $att_id;
        update_post_meta($att_id, '_rkk_legacy_path', $rel);
        if ($alt !== '') {
            update_post_meta($att_id, '_wp_attachment_image_alt', $alt);
        }

        $this->uploaded_cache[$rel] = $att_id;
        return $att_id;
    }

    /**
     * Замена всех встроенных ссылок `/uploads/...` внутри HTML на импортированные URL Медиатеки WP.
     */
    private function rewrite_inline_uploads(string $html, string $uploads_dir, int $parent_post_id): string
    {
        if (!str_contains($html, '/uploads/')) {
            return $html;
        }

        return (string) preg_replace_callback(
            '#(?:https?://[^"\'\s<>]+)?(/uploads/[^"\'\s<>)]+)#i',
            function (array $m) use ($uploads_dir, $parent_post_id): string {
                $att_id = $this->import_media_file($m[1], $uploads_dir, $parent_post_id);
                if ($att_id) {
                    $url = wp_get_attachment_url($att_id);
                    if ($url) {
                        return $url;
                    }
                }
                return $m[0];
            },
            $html
        );
    }

    private function normalize_upload_relative_path(string $url): string
    {
        $url = trim($url);
        if ($url === '') {
            return '';
        }
        $path = (string) (wp_parse_url($url, PHP_URL_PATH) ?: $url);
        $pos  = strpos($path, '/uploads/');
        if ($pos !== false) {
            return ltrim(substr($path, $pos + strlen('/uploads/')), '/');
        }
        if (str_starts_with($path, 'uploads/')) {
            return ltrim(substr($path, strlen('uploads/')), '/');
        }
        return ltrim($path, '/');
    }

    /**
     * Преобразование GeoJSON Polygon/MultiPolygon из PostGIS (lon, lat) в формат Leaflet [[lat, lon], ...].
     */
    private function extract_polygon_latlng(mixed $geojson): ?array
    {
        if (is_string($geojson)) {
            $geojson = json_decode($geojson, true);
        }
        if (!is_array($geojson) || empty($geojson['coordinates'])) {
            return null;
        }

        $type = (string) ($geojson['type'] ?? '');
        $ring = [];
        if ($type === 'Polygon') {
            $ring = $geojson['coordinates'][0] ?? [];
        } elseif ($type === 'MultiPolygon') {
            foreach ($geojson['coordinates'] as $poly) {
                $candidate = $poly[0] ?? [];
                if (count($candidate) > count($ring)) {
                    $ring = $candidate;
                }
            }
        }

        if (count($ring) < 3) {
            return null;
        }

        $coords = [];
        foreach ($ring as $pt) {
            if (is_array($pt) && count($pt) >= 2) {
                // В GeoJSON порядок [lon, lat], в Leaflet — [lat, lon]
                $coords[] = [round((float) $pt[1], 7), round((float) $pt[0], 7)];
            }
        }
        return count($coords) >= 3 ? $coords : null;
    }

    private function find_post_by_legacy_id(string $post_type, int $legacy_id): ?int
    {
        $posts = get_posts([
            'post_type'      => $post_type,
            'post_status'    => 'any',
            'meta_key'       => '_rkk_legacy_id',
            'meta_value'     => $legacy_id,
            'posts_per_page' => 1,
            'fields'         => 'ids',
        ]);
        return !empty($posts) ? (int) $posts[0] : null;
    }

    private function format_mysql_date(string $iso): string
    {
        $ts = strtotime($iso);
        return $ts ? gmdate('Y-m-d H:i:s', $ts) : current_time('mysql');
    }
}
