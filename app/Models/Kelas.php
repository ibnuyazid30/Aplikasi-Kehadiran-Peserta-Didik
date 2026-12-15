<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/**
 * Tabel kelas (per semester).
 */
final class Kelas
{
    public static function find(int $id): ?array
    {
        return Database::fetch(
            'SELECT k.*, g.nama AS wali_nama, g.nip AS wali_nip
               FROM kelas k
               LEFT JOIN guru g ON g.id = k.wali_kelas_id
              WHERE k.id = :id',
            ['id' => $id]
        );
    }

    /**
     * Kelas yang diampu seorang wali kelas pada semester tertentu.
     */
    public static function milikWali(int $guruId, int $semesterId): ?array
    {
        return Database::fetch(
            'SELECT * FROM kelas WHERE semester_id = :s AND wali_kelas_id = :g',
            ['s' => $semesterId, 'g' => $guruId]
        );
    }

    public static function jumlahSiswa(int $kelasId): int
    {
        return (int) Database::value('SELECT COUNT(*) FROM anggota_kelas WHERE kelas_id = :k', ['k' => $kelasId]);
    }

    public static function nama(array $kelas): string
    {
        return (string) $kelas['nama'];
    }
}
