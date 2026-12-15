<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Penyimpan konfigurasi dari folder config/ (diakses dengan notasi titik, mis. "app.debug").
 */
final class Config
{
    /** @var array<string, mixed> */
    private static array $items = [];

    /** File konfigurasi yang dimuat (config/routes.php bukan konfigurasi, dimuat terpisah). */
    private const FILES = ['app', 'database'];

    public static function load(string $directory): void
    {
        foreach (self::FILES as $name) {
            $file = rtrim($directory, '/') . '/' . $name . '.php';
            if (is_file($file)) {
                self::$items[$name] = require $file;
            }
        }
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        $value = self::$items;
        foreach (explode('.', $key) as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                return $default;
            }
            $value = $value[$segment];
        }
        return $value;
    }

    public static function set(string $key, mixed $value): void
    {
        $ref = &self::$items;
        foreach (explode('.', $key) as $segment) {
            if (!isset($ref[$segment]) || !is_array($ref[$segment])) {
                $ref[$segment] = [];
            }
            $ref = &$ref[$segment];
        }
        $ref = $value;
    }
}
