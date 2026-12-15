<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/**
 * Tabel sekretaris_kelas.
 */
final class SekretarisKelas
{
    /**
     * Kelas tempat akun ini menjadi sekretaris pada semester tertentu.
     * Siswa juga harus masih menjadi anggota kelas tersebut.
     */
    public static function kelasUntukUser(int $userId, int $semesterId): ?array
    {
        return Database::fetch(
            'SELECT k.*
               FROM sekretaris_kelas sk
               JOIN kelas k ON k.id = sk.kelas_id
               JOIN anggota_kelas ak ON ak.kelas_id = k.id AND ak.siswa_id = sk.siswa_id
              WHERE sk.user_id = :u AND k.semester_id = :s
              LIMIT 1',
            ['u' => $userId, 's' => $semesterId]
        );
    }

    /**
     * Mencabut jabatan sekretaris siswa di kelas tertentu (mis. siswa pindah kelas).
     */
    public static function hapusSiswaDariKelas(int $kelasId, int $siswaId): void
    {
        $row = Database::fetch(
            'SELECT sk.user_id, k.semester_id, sm.status AS semester_status
               FROM sekretaris_kelas sk
               JOIN kelas k ON k.id = sk.kelas_id
               JOIN semester sm ON sm.id = k.semester_id
              WHERE sk.kelas_id = :k AND sk.siswa_id = :s',
            ['k' => $kelasId, 's' => $siswaId]
        );
        if ($row === null) {
            return;
        }
        Database::execute(
            'DELETE FROM sekretaris_kelas WHERE kelas_id = :k AND siswa_id = :s',
            ['k' => $kelasId, 's' => $siswaId]
        );
        if ($row['semester_status'] === 'aktif') {
            self::nonaktifkanBilaTidakMenjabat((int) $row['user_id'], (int) $row['semester_id']);
        }
    }

    /**
     * Akun sekretaris yang tidak lagi menjabat di semester aktif dinonaktifkan.
     */
    public static function nonaktifkanBilaTidakMenjabat(int $userId, int $semesterId): void
    {
        $masih = Database::value(
            'SELECT 1 FROM sekretaris_kelas sk JOIN kelas k ON k.id = sk.kelas_id
              WHERE sk.user_id = :u AND k.semester_id = :s LIMIT 1',
            ['u' => $userId, 's' => $semesterId]
        );
        if ($masih === null) {
            Database::execute("UPDATE users SET aktif = 0 WHERE id = :u AND tipe = 'siswa'", ['u' => $userId]);
        }
    }
}
