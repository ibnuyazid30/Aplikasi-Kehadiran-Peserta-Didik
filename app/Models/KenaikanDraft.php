<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/**
 * Tabel kenaikan_draft: progres wizard kenaikan kelas per siswa.
 */
final class KenaikanDraft
{
    public const TUJUAN = ['kelas', 'tinggal_kelas', 'lulus', 'pindah', 'keluar'];

    /**
     * Semua draft untuk semester baru, dengan data siswa dan kelas asal.
     */
    public static function bySemester(int $semesterBaruId, ?int $kelasAsalId = null): array
    {
        $sql = 'SELECT d.*, s.nama, s.nis, s.nisn, s.jenis_kelamin, s.status AS siswa_status,
                       ka.nama AS kelas_asal, ka.tingkat AS tingkat_asal, kt.nama AS kelas_tujuan
                  FROM kenaikan_draft d
                  JOIN siswa s ON s.id = d.siswa_id
                  JOIN kelas ka ON ka.id = d.kelas_asal_id
                  LEFT JOIN kelas kt ON kt.id = d.kelas_tujuan_id
                 WHERE d.semester_baru_id = :s';
        $params = ['s' => $semesterBaruId];
        if ($kelasAsalId !== null) {
            $sql .= ' AND d.kelas_asal_id = :k';
            $params['k'] = $kelasAsalId;
        }
        return Database::fetchAll($sql . ' ORDER BY ka.tingkat, ka.nama, s.nama', $params);
    }

    /**
     * Jumlah siswa AKTIF yang belum memiliki tujuan.
     */
    public static function jumlahTanpaTujuan(int $semesterBaruId): int
    {
        return (int) Database::value(
            "SELECT COUNT(*) FROM kenaikan_draft d JOIN siswa s ON s.id = d.siswa_id
              WHERE d.semester_baru_id = :s AND d.tujuan IS NULL AND s.status = 'aktif'",
            ['s' => $semesterBaruId]
        );
    }

    /**
     * Hanya baris yang benar-benar berubah yang diperbarui (updated_at dipakai
     * untuk mendeteksi draft yang berubah setelah diproses).
     */
    public static function setTujuan(int $semesterBaruId, int $siswaId, ?string $tujuan, ?int $kelasTujuanId, bool $perSiswa): void
    {
        Database::execute(
            'UPDATE kenaikan_draft
                SET tujuan = :t, kelas_tujuan_id = :k, diatur_per_siswa = :p, updated_at = NOW()
              WHERE semester_baru_id = :s AND siswa_id = :si
                AND NOT (tujuan <=> :t2 AND kelas_tujuan_id <=> :k2 AND diatur_per_siswa = :p2)',
            [
                't' => $tujuan, 'k' => $kelasTujuanId, 'p' => $perSiswa ? 1 : 0,
                's' => $semesterBaruId, 'si' => $siswaId,
                't2' => $tujuan, 'k2' => $kelasTujuanId, 'p2' => $perSiswa ? 1 : 0,
            ]
        );
    }

    /**
     * Menerapkan pilihan per kelas ke semua siswa kelas asal yang TIDAK diatur per siswa.
     */
    public static function setTujuanKelas(int $semesterBaruId, int $kelasAsalId, ?string $tujuan, ?int $kelasTujuanId): void
    {
        Database::execute(
            'UPDATE kenaikan_draft
                SET tujuan = :t, kelas_tujuan_id = :k, updated_at = NOW()
              WHERE semester_baru_id = :s AND kelas_asal_id = :ka AND diatur_per_siswa = 0
                AND NOT (tujuan <=> :t2 AND kelas_tujuan_id <=> :k2)',
            ['t' => $tujuan, 'k' => $kelasTujuanId, 's' => $semesterBaruId, 'ka' => $kelasAsalId,
             't2' => $tujuan, 'k2' => $kelasTujuanId]
        );
    }
}
