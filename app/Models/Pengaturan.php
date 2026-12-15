<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/**
 * Tabel pengaturan (key/value).
 */
final class Pengaturan
{
    /** @var array<string, string>|null */
    private static ?array $cache = null;

    public static function all(): array
    {
        if (self::$cache === null) {
            self::$cache = [];
            foreach (Database::fetchAll('SELECT `key`, `value` FROM pengaturan') as $row) {
                self::$cache[$row['key']] = (string) $row['value'];
            }
        }
        return self::$cache;
    }

    public static function get(string $key, ?string $default = null): ?string
    {
        $all = self::all();
        return array_key_exists($key, $all) && $all[$key] !== '' ? $all[$key] : $default;
    }

    public static function int(string $key, int $default): int
    {
        $value = self::get($key);
        return $value !== null && is_numeric($value) ? (int) $value : $default;
    }

    public static function set(string $key, ?string $value): void
    {
        Database::execute(
            'INSERT INTO pengaturan (`key`, `value`) VALUES (:k, :v) ON DUPLICATE KEY UPDATE `value` = :v2',
            ['k' => $key, 'v' => $value, 'v2' => $value]
        );
        self::$cache = null;
    }

    /**
     * Mengecek apakah password teks sama dengan salah satu password default
     * ('guru' / 'sekretaris'). Password default disimpan sebagai hash.
     */
    public static function samaDenganPasswordDefault(string $password, array $jenis): bool
    {
        foreach ($jenis as $j) {
            $hash = self::get('password_default_' . $j . '_hash');
            if ($hash !== null && password_verify($password, $hash)) {
                return true;
            }
        }
        return false;
    }
}
