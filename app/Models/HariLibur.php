<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/**
 * Tabel hari_libur.
 */
final class HariLibur
{
    public static function daftar(?int $tahun = null): array
    {
        if ($tahun === null) {
            return Database::fetchAll('SELECT * FROM hari_libur ORDER BY tanggal DESC');
        }
        return Database::fetchAll(
            'SELECT * FROM hari_libur WHERE tanggal BETWEEN :a AND :b ORDER BY tanggal',
            ['a' => $tahun . '-01-01', 'b' => $tahun . '-12-31']
        );
    }

    public static function tahunTersedia(): array
    {
        return array_map('intval', array_column(Database::fetchAll(
            'SELECT DISTINCT YEAR(tanggal) AS th FROM hari_libur ORDER BY th DESC'
        ), 'th'));
    }

    public static function find(string $tanggal): ?array
    {
        return Database::fetch('SELECT * FROM hari_libur WHERE tanggal = :t', ['t' => $tanggal]);
    }

    public static function isLibur(string $tanggal): bool
    {
        return self::find($tanggal) !== null;
    }

    public static function create(string $tanggal, string $keterangan): void
    {
        Database::execute(
            'INSERT INTO hari_libur (tanggal, keterangan) VALUES (:t, :k)',
            ['t' => $tanggal, 'k' => $keterangan]
        );
    }

    public static function delete(string $tanggal): void
    {
        Database::execute('DELETE FROM hari_libur WHERE tanggal = :t', ['t' => $tanggal]);
    }

    public static function jumlahSesiPadaTanggal(string $tanggal): int
    {
        return (int) Database::value('SELECT COUNT(*) FROM sesi_kehadiran WHERE tanggal = :t', ['t' => $tanggal]);
    }
}
