<?php
/**
 * Клиент DaData (подсказки населённых пунктов Калининградской области)
 * и автоматический резолв дерева таксономии rkk_location по FIAS ID.
 */

declare(strict_types=1);

namespace RkkLand\Services;

use RkkLand\Post_Types;
use RkkLand\Settings;

if (!defined('ABSPATH')) {
    exit;
}

class DaData_Client
{
    private const SUGGEST_URL = 'https://suggestions.dadata.ru/suggestions/api/4_1/rs/suggest/address';

    /**
     * Подсказки населённых пунктов (КЛАДР 39 — Калининградская область).
     */
    public static function suggest_settlement(string $query, int $count = 10): array
    {
        $api_key = Settings::get('dadata_api_key');
        $query   = trim($query);
        if ($api_key === '' || $query === '') {
            return [];
        }

        $response = wp_remote_post(self::SUGGEST_URL, [
            'timeout' => 10,
            'headers' => [
                'Authorization' => 'Token ' . $api_key,
                'Content-Type'  => 'application/json',
                'Accept'        => 'application/json',
            ],
            'body'    => wp_json_encode([
                'query'          => $query,
                'count'          => $count,
                'from_bound'     => ['value' => 'city'],
                'to_bound'       => ['value' => 'settlement'],
                'locations'      => [['kladr_id' => '39']],
                'restrict_value' => true,
            ]),
        ]);

        if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
            return [];
        }

        $data = json_decode((string) wp_remote_retrieve_body($response), true);
        if (!is_array($data) || empty($data['suggestions'])) {
            return [];
        }

        return $data['suggestions'];
    }

    /**
     * Найти или создать иерархию терминов rkk_location (Область → Район/Город → Нас. пункт).
     */
    public static function resolve_location(array $payload): array
    {
        $name            = trim((string) ($payload['name'] ?? ''));
        $settlement_type = trim((string) ($payload['settlement_type'] ?? ''));
        $settlement_fias = trim((string) ($payload['settlement_fias_id'] ?? ''));
        $district_name   = trim((string) ($payload['district_name'] ?? ''));
        $district_fias   = trim((string) ($payload['district_fias_id'] ?? ''));
        $city_name       = trim((string) ($payload['city_name'] ?? ''));
        $city_fias       = trim((string) ($payload['city_fias_id'] ?? ''));

        // 1. Находим или создаём корень — Калининградская область
        $region = self::find_or_create_term(
            'Калининградская область',
            0,
            'region',
            '',
            '',
            'kaliningradskaja-oblast'
        );
        $parent_id = $region['term_id'];
        $path      = [$region['name']];

        // 2. Район (если есть)
        if ($district_name !== '') {
            $district  = self::find_or_create_term($district_name, $parent_id, 'district', '', $district_fias);
            $parent_id = $district['term_id'];
            $path[]    = $district['name'];
        }

        // 3. Город / городской округ (если указан и не совпадает с конечным именем)
        if ($city_name !== '' && mb_strtolower($city_name) !== mb_strtolower($name)) {
            $city      = self::find_or_create_term($city_name, $parent_id, 'city', 'г', $city_fias);
            $parent_id = $city['term_id'];
            $path[]    = $city['name'];
        }

        // 4. Конечный населённый пункт (или город)
        $final_type = ($city_name !== '' && mb_strtolower($city_name) === mb_strtolower($name)) ? 'city' : 'settlement';
        $final_fias = $settlement_fias !== '' ? $settlement_fias : $city_fias;
        $final      = self::find_or_create_term($name, $parent_id, $final_type, $settlement_type, $final_fias);

        $display = $settlement_type !== '' ? "{$settlement_type}. {$final['name']}" : $final['name'];
        $path[]  = $display;

        return [
            'location_id' => $final['term_id'],
            'name'        => $final['name'],
            'full_name'   => implode(', ', array_slice($path, 1)),
            'path'        => $path,
        ];
    }

    private static function find_or_create_term(
        string $name,
        int $parent_id,
        string $location_type,
        string $settlement_type = '',
        string $fias_id = '',
        string $forced_slug = ''
    ): array {
        // Поиск по FIAS ID
        if ($fias_id !== '') {
            $found = get_terms([
                'taxonomy'   => Post_Types::TAX_LOCATION,
                'hide_empty' => false,
                'meta_key'   => 'fias_id',
                'meta_value' => $fias_id,
                'number'     => 1,
            ]);
            if (!is_wp_error($found) && !empty($found)) {
                return ['term_id' => (int) $found[0]->term_id, 'name' => $found[0]->name];
            }
        }

        // Поиск по имени в рамках родителя (или по forced_slug)
        if ($forced_slug !== '') {
            $by_slug = get_term_by('slug', $forced_slug, Post_Types::TAX_LOCATION);
            if ($by_slug instanceof \WP_Term) {
                return ['term_id' => (int) $by_slug->term_id, 'name' => $by_slug->name];
            }
        }

        $siblings = get_terms([
            'taxonomy'   => Post_Types::TAX_LOCATION,
            'hide_empty' => false,
            'parent'     => $parent_id,
            'name'       => $name,
        ]);
        if (!is_wp_error($siblings) && !empty($siblings)) {
            $term = $siblings[0];
            if ($fias_id !== '') {
                update_term_meta($term->term_id, 'fias_id', $fias_id);
            }
            return ['term_id' => (int) $term->term_id, 'name' => $term->name];
        }

        $slug = $forced_slug !== '' ? $forced_slug : self::slugify($name);
        if (term_exists($slug, Post_Types::TAX_LOCATION)) {
            $slug .= '-' . ($fias_id !== '' ? substr($fias_id, 0, 6) : substr(md5($name . $parent_id), 0, 5));
        }

        $created = wp_insert_term($name, Post_Types::TAX_LOCATION, [
            'parent' => $parent_id,
            'slug'   => $slug,
        ]);

        if (is_wp_error($created)) {
            return ['term_id' => $parent_id, 'name' => $name];
        }

        $term_id = (int) $created['term_id'];
        update_term_meta($term_id, 'location_type', $location_type);
        if ($settlement_type !== '') {
            update_term_meta($term_id, 'settlement_type', $settlement_type);
        }
        if ($fias_id !== '') {
            update_term_meta($term_id, 'fias_id', $fias_id);
        }

        return ['term_id' => $term_id, 'name' => $name];
    }

    public static function slugify(string $text): string
    {
        $map = [
            'а'=>'a','б'=>'b','в'=>'v','г'=>'g','д'=>'d','е'=>'e','ё'=>'e','ж'=>'zh','з'=>'z','и'=>'i','й'=>'j',
            'к'=>'k','л'=>'l','м'=>'m','н'=>'n','о'=>'o','п'=>'p','р'=>'r','с'=>'s','т'=>'t','у'=>'u','ф'=>'f',
            'х'=>'h','ц'=>'c','ч'=>'ch','ш'=>'sh','щ'=>'sch','ъ'=>'','ы'=>'y','ь'=>'','э'=>'e','ю'=>'ju','я'=>'ja',
        ];
        $lower = mb_strtolower($text);
        $trans = strtr($lower, $map);
        $clean = (string) preg_replace('/[^a-z0-9]+/', '-', $trans);
        return trim($clean, '-') ?: 'location';
    }
}
