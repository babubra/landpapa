<?php
/**
 * Приватный репозиторий владельцев участков (wp_rkk_owners).
 */

declare(strict_types=1);

namespace RkkLand;

if (!defined('ABSPATH')) {
    exit;
}

class Owner_Repository
{
    public static function all(string $search = ''): array
    {
        global $wpdb;
        $table = Database::owners_table();

        if ($search !== '') {
            $like = '%' . $wpdb->esc_like($search) . '%';
            $rows = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT * FROM {$table} WHERE name LIKE %s OR phone LIKE %s OR email LIKE %s ORDER BY name ASC",
                    $like,
                    $like,
                    $like
                ),
                ARRAY_A
            );
        } else {
            $rows = $wpdb->get_results("SELECT * FROM {$table} ORDER BY name ASC", ARRAY_A);
        }

        return array_map([self::class, 'hydrate'], $rows ?: []);
    }

    public static function find(int $id): ?array
    {
        global $wpdb;
        $table = Database::owners_table();
        $row   = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d", $id), ARRAY_A);
        return $row ? self::hydrate($row) : null;
    }

    public static function create(array $data): int
    {
        global $wpdb;
        $table = Database::owners_table();

        $wpdb->insert($table, [
            'name'       => sanitize_text_field((string) ($data['name'] ?? '')),
            'phone'      => self::nullable_str($data['phone'] ?? null, 50),
            'email'      => self::nullable_str($data['email'] ?? null, 255),
            'notes'      => isset($data['notes']) && $data['notes'] !== '' ? sanitize_textarea_field((string) $data['notes']) : null,
            'created_at' => current_time('mysql'),
        ]);

        return (int) $wpdb->insert_id;
    }

    public static function update(int $id, array $data): bool
    {
        global $wpdb;
        $table  = Database::owners_table();
        $fields = [];

        if (array_key_exists('name', $data)) {
            $fields['name'] = sanitize_text_field((string) $data['name']);
        }
        if (array_key_exists('phone', $data)) {
            $fields['phone'] = self::nullable_str($data['phone'], 50);
        }
        if (array_key_exists('email', $data)) {
            $fields['email'] = self::nullable_str($data['email'], 255);
        }
        if (array_key_exists('notes', $data)) {
            $fields['notes'] = ($data['notes'] !== null && $data['notes'] !== '')
                ? sanitize_textarea_field((string) $data['notes'])
                : null;
        }

        if ($fields === []) {
            return true;
        }

        return $wpdb->update($table, $fields, ['id' => $id]) !== false;
    }

    public static function delete(int $id): bool
    {
        global $wpdb;
        $plots_table  = Database::plots_table();
        $owners_table = Database::owners_table();

        // Отвязываем владельца от участков перед удалением
        $wpdb->update($plots_table, ['owner_id' => null], ['owner_id' => $id]);
        return $wpdb->delete($owners_table, ['id' => $id], ['%d']) !== false;
    }

    private static function hydrate(array $row): array
    {
        return [
            'id'         => (int) $row['id'],
            'name'       => (string) $row['name'],
            'phone'      => $row['phone'] !== null ? (string) $row['phone'] : null,
            'email'      => $row['email'] !== null ? (string) $row['email'] : null,
            'notes'      => $row['notes'] !== null ? (string) $row['notes'] : null,
            'created_at' => (string) $row['created_at'],
        ];
    }

    private static function nullable_str(mixed $val, int $max_len): ?string
    {
        if ($val === null) {
            return null;
        }
        $str = trim(sanitize_text_field((string) $val));
        if ($str === '') {
            return null;
        }
        return mb_substr($str, 0, $max_len);
    }
}
