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

    /**
     * Semua semester, terbaru di atas.
     */
    public static function all(): array
    {
        return Database::fetchAll('SELECT * FROM semester ORDER BY tgl_mulai DESC, id DESC');
    }

    /**
     * Semester default untuk pemilih semester: aktif, atau yang terbaru.
     */
    public static function bawaan(): ?array
    {
        return self::aktif() ?? Database::fetch('SELECT * FROM semester ORDER BY tgl_mulai DESC, id DESC LIMIT 1');
    }

    /**
     * Semester tepat sebelum semester ini (sumber penyalinan / kenaikan kelas).
     */
    public static function sebelum(array $semester): ?array
    {
        return Database::fetch(
            'SELECT * FROM semester
              WHERE id <> :id AND tgl_mulai < :mulai
              ORDER BY tgl_mulai DESC, id DESC LIMIT 1',
            ['id' => (int) $semester['id'], 'mulai' => $semester['tgl_mulai']]
        );
    }

    /**
     * Semester lain yang rentang tanggalnya bertumpang tindih.
     */
    public static function tumpangTindih(string $mulai, string $selesai, ?int $kecualiId = null): ?array
    {
        return Database::fetch(
            'SELECT * FROM semester
              WHERE tgl_mulai <= :selesai AND tgl_selesai >= :mulai AND id <> :id
              LIMIT 1',
            ['mulai' => $mulai, 'selesai' => $selesai, 'id' => $kecualiId ?? 0]
        );
    }

    /**
     * Semester berstatus arsip yang mencakup tanggal ini (untuk melindungi data arsip).
     */
    public static function arsipPadaTanggal(string $tanggal): ?array
    {
        return Database::fetch(
            "SELECT * FROM semester WHERE status = 'arsip' AND :t BETWEEN tgl_mulai AND tgl_selesai LIMIT 1",
            ['t' => $tanggal]
        );
    }

    public static function create(array $data): int
    {
        return Database::insert(
            "INSERT INTO semester (tahun_ajaran, semester, tgl_mulai, tgl_selesai, status)
             VALUES (:ta, :sm, :mulai, :selesai, 'draft')",
            [
                'ta'      => $data['tahun_ajaran'],
                'sm'      => $data['semester'],
                'mulai'   => $data['tgl_mulai'],
                'selesai' => $data['tgl_selesai'],
            ]
        );
    }

    public static function updateTanggal(int $id, string $mulai, string $selesai): void
    {
        Database::execute(
            'UPDATE semester SET tgl_mulai = :m, tgl_selesai = :s WHERE id = :id',
            ['m' => $mulai, 's' => $selesai, 'id' => $id]
        );
    }

    public static function duplikat(string $tahunAjaran, string $semester, ?int $kecualiId = null): bool
    {
        return Database::value(
            'SELECT 1 FROM semester WHERE tahun_ajaran = :ta AND semester = :s AND id <> :id',
            ['ta' => $tahunAjaran, 's' => $semester, 'id' => $kecualiId ?? 0]
        ) !== null;
    }

    public static function punyaKehadiran(int $id): bool
    {
        return Database::value('SELECT 1 FROM sesi_kehadiran WHERE semester_id = :id LIMIT 1', ['id' => $id]) !== null;
    }

    /**
     * Ringkasan isi semester (untuk wizard & daftar semester).
     */
    public static function ringkasan(int $id): array
    {
        return Database::fetch(
            'SELECT
                (SELECT COUNT(*) FROM kelas WHERE semester_id = :a) AS kelas,
                (SELECT COUNT(*) FROM anggota_kelas WHERE semester_id = :b) AS anggota,
                (SELECT COUNT(*) FROM sekretaris_kelas sk JOIN kelas k ON k.id = sk.kelas_id WHERE k.semester_id = :c) AS sekretaris,
                (SELECT COUNT(*) FROM jam_pelajaran WHERE semester_id = :d) AS jam,
                (SELECT COUNT(*) FROM jadwal WHERE semester_id = :e) AS jadwal,
                (SELECT COUNT(*) FROM kelas WHERE semester_id = :f AND wali_kelas_id IS NULL) AS kelas_tanpa_wali',
            ['a' => $id, 'b' => $id, 'c' => $id, 'd' => $id, 'e' => $id, 'f' => $id]
        ) ?? [];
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
