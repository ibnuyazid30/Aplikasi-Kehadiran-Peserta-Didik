<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/**
 * Tabel semester.
 */
final class Semester
{
    private static array|false|null $aktif = null;

    public static function aktif(): ?array
    {
        if (self::$aktif === null) {
            self::$aktif = Database::fetch("SELECT * FROM semester WHERE status = 'aktif' LIMIT 1") ?? false;
        }
        return self::$aktif === false ? null : self::$aktif;
    }

    public static function aktifId(): ?int
    {
        $aktif = self::aktif();
        return $aktif === null ? null : (int) $aktif['id'];
    }

    public static function find(int $id): ?array
    {
        return Database::fetch('SELECT * FROM semester WHERE id = :id', ['id' => $id]);
    }

    public static function label(array $semester): string
    {
        return $semester['tahun_ajaran'] . ' ' . $semester['semester'];
    }

    public static function lupakanCache(): void
    {
        self::$aktif = null;
    }
}
