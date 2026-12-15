<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/**
 * Tabel anggota_kelas: penempatan siswa di kelas per semester + nomor absen.
 */
final class AnggotaKelas
{
    public static function kelasSiswa(int $semesterId, int $siswaId): ?array
    {
        return Database::fetch(
            'SELECT a.*, k.nama AS kelas_nama
               FROM anggota_kelas a JOIN kelas k ON k.id = a.kelas_id
              WHERE a.semester_id = :s AND a.siswa_id = :si',
            ['s' => $semesterId, 'si' => $siswaId]
        );
    }

    /**
     * Menempatkan siswa di kelas (atau mengeluarkannya bila $kelasId null)
     * pada satu semester, lalu menghitung ulang nomor absen kelas terkait.
     */
    public static function tetapkan(int $semesterId, int $siswaId, ?int $kelasId): void
    {
        $lama = self::kelasSiswa($semesterId, $siswaId);
        $kelasLama = $lama !== null ? (int) $lama['kelas_id'] : null;
        if ($kelasLama === $kelasId) {
            return;
        }
        if ($kelasId === null) {
            Database::execute(
                'DELETE FROM anggota_kelas WHERE semester_id = :s AND siswa_id = :si',
                ['s' => $semesterId, 'si' => $siswaId]
            );
        } elseif ($lama === null) {
            Database::insert(
                'INSERT INTO anggota_kelas (semester_id, kelas_id, siswa_id, no_absen) VALUES (:s, :k, :si, 0)',
                ['s' => $semesterId, 'k' => $kelasId, 'si' => $siswaId]
            );
        } else {
            Database::execute(
                'UPDATE anggota_kelas SET kelas_id = :k WHERE semester_id = :s AND siswa_id = :si',
                ['k' => $kelasId, 's' => $semesterId, 'si' => $siswaId]
            );
        }
        // Sekretaris yang pindah kelas tidak lagi menjadi sekretaris kelas lamanya.
        if ($kelasLama !== null) {
            SekretarisKelas::hapusSiswaDariKelas($kelasLama, $siswaId);
            self::nomoriUlang($kelasLama);
        }
        if ($kelasId !== null) {
            self::nomoriUlang($kelasId);
        }
    }

    /**
     * Nomor absen urut abjad nama per kelas.
     */
    public static function nomoriUlang(int $kelasId): void
    {
        $ids = Database::fetchAll(
            'SELECT a.id FROM anggota_kelas a JOIN siswa s ON s.id = a.siswa_id
              WHERE a.kelas_id = :k ORDER BY s.nama, s.id',
            ['k' => $kelasId]
        );
        $no = 0;
        foreach ($ids as $row) {
            Database::execute('UPDATE anggota_kelas SET no_absen = :n WHERE id = :id', ['n' => ++$no, 'id' => (int) $row['id']]);
        }
    }

    /**
     * Nomor ulang semua kelas tempat siswa ini terdaftar (mis. setelah nama diubah).
     */
    public static function nomoriUlangUntukSiswa(int $siswaId): void
    {
        foreach (Database::fetchAll('SELECT kelas_id FROM anggota_kelas WHERE siswa_id = :s', ['s' => $siswaId]) as $row) {
            self::nomoriUlang((int) $row['kelas_id']);
        }
    }

    public static function nomoriUlangSemester(int $semesterId): void
    {
        foreach (Database::fetchAll('SELECT id FROM kelas WHERE semester_id = :s', ['s' => $semesterId]) as $row) {
            self::nomoriUlang((int) $row['id']);
        }
    }
}
