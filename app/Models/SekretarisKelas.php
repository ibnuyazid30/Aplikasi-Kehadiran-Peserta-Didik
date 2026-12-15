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
}
