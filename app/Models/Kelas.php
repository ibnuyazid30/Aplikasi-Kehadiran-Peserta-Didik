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
     * Daftar kelas satu semester beserta wali dan jumlah anggota.
     */
    public static function bySemester(int $semesterId): array
    {
        return Database::fetchAll(
            'SELECT k.*, g.nama AS wali_nama,
                    (SELECT COUNT(*) FROM anggota_kelas a WHERE a.kelas_id = k.id) AS jumlah_siswa,
                    (SELECT COUNT(*) FROM anggota_kelas a JOIN siswa s ON s.id = a.siswa_id
                      WHERE a.kelas_id = k.id AND s.status = \'aktif\') AS jumlah_aktif
               FROM kelas k
               LEFT JOIN guru g ON g.id = k.wali_kelas_id
              WHERE k.semester_id = :s
              ORDER BY k.tingkat, k.nama',
            ['s' => $semesterId]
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

    public static function cariNama(int $semesterId, string $nama): ?array
    {
        return Database::fetch(
            'SELECT * FROM kelas WHERE semester_id = :s AND nama = :n',
            ['s' => $semesterId, 'n' => $nama]
        );
    }

    public static function namaDipakai(int $semesterId, string $nama, ?int $kecualiId = null): bool
    {
        return Database::value(
            'SELECT 1 FROM kelas WHERE semester_id = :s AND nama = :n AND id <> :id',
            ['s' => $semesterId, 'n' => $nama, 'id' => $kecualiId ?? 0]
        ) !== null;
    }

    /**
     * Kelas lain di semester yang sama yang sudah diampu guru ini (1 guru = 1 kelas).
     */
    public static function kelasWaliLain(int $semesterId, int $guruId, ?int $kecualiId = null): ?array
    {
        return Database::fetch(
            'SELECT * FROM kelas WHERE semester_id = :s AND wali_kelas_id = :g AND id <> :id',
            ['s' => $semesterId, 'g' => $guruId, 'id' => $kecualiId ?? 0]
        );
    }

    public static function create(int $semesterId, string $nama, int $tingkat, ?int $waliId): int
    {
        return Database::insert(
            'INSERT INTO kelas (semester_id, nama, tingkat, wali_kelas_id) VALUES (:s, :n, :t, :w)',
            ['s' => $semesterId, 'n' => $nama, 't' => $tingkat, 'w' => $waliId]
        );
    }

    public static function update(int $id, string $nama, int $tingkat, ?int $waliId): void
    {
        Database::execute(
            'UPDATE kelas SET nama = :n, tingkat = :t, wali_kelas_id = :w WHERE id = :id',
            ['n' => $nama, 't' => $tingkat, 'w' => $waliId, 'id' => $id]
        );
    }

    /**
     * Alasan kelas tidak boleh dihapus (null = boleh).
     */
    public static function alasanTidakBisaDihapus(int $id): ?string
    {
        if (Database::value('SELECT 1 FROM sesi_kehadiran WHERE kelas_id = :k LIMIT 1', ['k' => $id]) !== null) {
            return 'Kelas sudah memiliki data kehadiran.';
        }
        if (Database::value('SELECT 1 FROM anggota_kelas WHERE kelas_id = :k LIMIT 1', ['k' => $id]) !== null) {
            return 'Kelas masih memiliki anggota. Pindahkan siswanya terlebih dahulu.';
        }
        return null;
    }

    public static function delete(int $id): void
    {
        Database::execute('DELETE FROM kelas WHERE id = :id', ['id' => $id]);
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
