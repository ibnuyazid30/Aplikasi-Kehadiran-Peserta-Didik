<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/**
 * Tabel mapel (mata pelajaran).
 */
final class Mapel
{
    public static function all(): array
    {
        return Database::fetchAll(
            'SELECT m.*,
                    (SELECT COUNT(*) FROM guru_mapel gm WHERE gm.mapel_id = m.id) AS jumlah_guru
               FROM mapel m ORDER BY m.nama'
        );
    }

    public static function find(int $id): ?array
    {
        return Database::fetch('SELECT * FROM mapel WHERE id = :id', ['id' => $id]);
    }

    public static function findByKode(string $kode): ?array
    {
        return Database::fetch('SELECT * FROM mapel WHERE kode = :k', ['k' => $kode]);
    }

    public static function kodeDipakai(string $kode, ?int $kecualiId = null): bool
    {
        return Database::value(
            'SELECT 1 FROM mapel WHERE kode = :k AND id <> :id',
            ['k' => $kode, 'id' => $kecualiId ?? 0]
        ) !== null;
    }

    public static function create(string $kode, string $nama): int
    {
        return Database::insert('INSERT INTO mapel (kode, nama) VALUES (:k, :n)', ['k' => $kode, 'n' => $nama]);
    }

    public static function update(int $id, string $kode, string $nama): void
    {
        Database::execute('UPDATE mapel SET kode = :k, nama = :n WHERE id = :id', ['k' => $kode, 'n' => $nama, 'id' => $id]);
    }

    public static function alasanTidakBisaDihapus(int $id): ?string
    {
        if (Database::value('SELECT 1 FROM jadwal WHERE mapel_id = :m LIMIT 1', ['m' => $id]) !== null) {
            return 'Mata pelajaran sudah dipakai di jadwal.';
        }
        if (Database::value('SELECT 1 FROM guru_mapel WHERE mapel_id = :m LIMIT 1', ['m' => $id]) !== null) {
            return 'Mata pelajaran masih diampu guru. Ubah data guru terlebih dahulu.';
        }
        return null;
    }

    public static function delete(int $id): void
    {
        Database::execute('DELETE FROM mapel WHERE id = :id', ['id' => $id]);
    }
}
