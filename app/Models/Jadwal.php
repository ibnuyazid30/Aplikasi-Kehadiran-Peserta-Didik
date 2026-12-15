<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/**
 * Tabel jadwal pelajaran (per semester).
 */
final class Jadwal
{
    public static function find(int $id): ?array
    {
        return Database::fetch('SELECT * FROM jadwal WHERE id = :id', ['id' => $id]);
    }

    public static function guruPunyaJadwal(int $guruId, int $semesterId): bool
    {
        return Database::value(
            'SELECT 1 FROM jadwal WHERE semester_id = :s AND guru_id = :g LIMIT 1',
            ['s' => $semesterId, 'g' => $guruId]
        ) !== null;
    }

    /**
     * Ringkasan mengajar guru per kelas & mapel di satu semester.
     */
    public static function ringkasanGuru(int $guruId, int $semesterId): array
    {
        return Database::fetchAll(
            'SELECT k.id AS kelas_id, k.nama AS kelas, m.nama AS mapel, COUNT(*) AS jam_per_minggu
               FROM jadwal j
               JOIN kelas k ON k.id = j.kelas_id
               JOIN mapel m ON m.id = j.mapel_id
              WHERE j.semester_id = :s AND j.guru_id = :g
              GROUP BY k.id, k.nama, m.id, m.nama
              ORDER BY k.nama, m.nama',
            ['s' => $semesterId, 'g' => $guruId]
        );
    }
}
