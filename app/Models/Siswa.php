<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/**
 * Tabel siswa (data induk lintas semester).
 */
final class Siswa
{
    public const STATUS = ['aktif', 'pindah', 'lulus', 'keluar'];

    public static function find(int $id): ?array
    {
        return Database::fetch('SELECT * FROM siswa WHERE id = :id', ['id' => $id]);
    }

    public static function findByNisn(string $nisn): ?array
    {
        return Database::fetch('SELECT * FROM siswa WHERE nisn = :n', ['n' => $nisn]);
    }

    /**
     * Daftar siswa dengan kelas pada semester terpilih.
     *
     * @param array{q?:string, kelas_id?:int, tanpa_nis?:bool, status?:string, tanpa_kelas?:bool} $filter
     */
    public static function daftar(int $semesterId, array $filter, int $limit, int $offset): array
    {
        [$where, $params] = self::filterSql($semesterId, $filter);
        $params['lim'] = $limit;
        $params['off'] = $offset;
        return Database::fetchAll(
            "SELECT s.*, a.no_absen, k.id AS kelas_id, k.nama AS kelas_nama
               FROM siswa s
               LEFT JOIN anggota_kelas a ON a.siswa_id = s.id AND a.semester_id = :sem
               LEFT JOIN kelas k ON k.id = a.kelas_id
              WHERE $where
              ORDER BY (k.id IS NULL), k.tingkat, k.nama, a.no_absen, s.nama
              LIMIT :lim OFFSET :off",
            $params
        );
    }

    public static function jumlah(int $semesterId, array $filter): int
    {
        [$where, $params] = self::filterSql($semesterId, $filter);
        return (int) Database::value(
            "SELECT COUNT(*)
               FROM siswa s
               LEFT JOIN anggota_kelas a ON a.siswa_id = s.id AND a.semester_id = :sem
               LEFT JOIN kelas k ON k.id = a.kelas_id
              WHERE $where",
            $params
        );
    }

    private static function filterSql(int $semesterId, array $filter): array
    {
        $where = ['1 = 1'];
        $params = ['sem' => $semesterId];
        if (($filter['q'] ?? '') !== '') {
            $where[] = '(s.nama LIKE :q1 OR s.nis LIKE :q2 OR s.nisn LIKE :q3)';
            $params['q1'] = $params['q2'] = $params['q3'] = '%' . $filter['q'] . '%';
        }
        if (!empty($filter['kelas_id'])) {
            $where[] = 'k.id = :kelas';
            $params['kelas'] = (int) $filter['kelas_id'];
        }
        if (!empty($filter['tanpa_kelas'])) {
            $where[] = 'k.id IS NULL';
        }
        if (!empty($filter['tanpa_nis'])) {
            $where[] = "(s.nis IS NULL OR s.nis = '')";
        }
        if (in_array($filter['status'] ?? '', self::STATUS, true)) {
            $where[] = 's.status = :st';
            $params['st'] = $filter['status'];
        }
        return [implode(' AND ', $where), $params];
    }

    public static function nisDipakai(string $nis, ?int $kecualiId = null): bool
    {
        return Database::value('SELECT 1 FROM siswa WHERE nis = :n AND id <> :id', ['n' => $nis, 'id' => $kecualiId ?? 0]) !== null;
    }

    public static function nisnDipakai(string $nisn, ?int $kecualiId = null): bool
    {
        return Database::value('SELECT 1 FROM siswa WHERE nisn = :n AND id <> :id', ['n' => $nisn, 'id' => $kecualiId ?? 0]) !== null;
    }

    public static function create(array $data): int
    {
        return Database::insert(
            'INSERT INTO siswa (nama, jenis_kelamin, nis, nisn, status) VALUES (:n, :jk, :nis, :nisn, :st)',
            [
                'n'    => $data['nama'],
                'jk'   => $data['jenis_kelamin'],
                'nis'  => $data['nis'],
                'nisn' => $data['nisn'],
                'st'   => $data['status'] ?? 'aktif',
            ]
        );
    }

    /**
     * Memperbarui data siswa. Username akun sekretaris ikut menyesuaikan NIS/NISN.
     */
    public static function update(int $id, array $data): void
    {
        $lama = self::find($id);
        Database::execute(
            'UPDATE siswa SET nama = :n, jenis_kelamin = :jk, nis = :nis, nisn = :nisn, status = :st WHERE id = :id',
            [
                'n'    => $data['nama'],
                'jk'   => $data['jenis_kelamin'],
                'nis'  => $data['nis'],
                'nisn' => $data['nisn'],
                'st'   => $data['status'],
                'id'   => $id,
            ]
        );
        $akun = User::untukSiswa($id);
        if ($akun !== null) {
            $baru = User::usernameSiswa($data);
            if ($baru !== $akun['username']) {
                User::ubahUsername((int) $akun['id'], $baru);
            }
        }
        if ($lama !== null && $lama['nama'] !== $data['nama']) {
            AnggotaKelas::nomoriUlangUntukSiswa($id);
        }
    }

    public static function alasanTidakBisaDihapus(int $id): ?string
    {
        if (Database::value('SELECT 1 FROM kehadiran WHERE siswa_id = :s LIMIT 1', ['s' => $id]) !== null) {
            return 'Siswa sudah memiliki data kehadiran. Ubah statusnya (pindah/lulus/keluar) agar riwayat tetap utuh.';
        }
        $arsip = Database::value(
            "SELECT 1 FROM anggota_kelas a JOIN semester sm ON sm.id = a.semester_id
              WHERE a.siswa_id = :s AND sm.status = 'arsip' LIMIT 1",
            ['s' => $id]
        );
        if ($arsip !== null) {
            return 'Siswa tercatat di semester arsip. Ubah statusnya agar riwayat tetap utuh.';
        }
        return null;
    }

    public static function delete(int $id): void
    {
        $kelas = array_column(Database::fetchAll('SELECT kelas_id FROM anggota_kelas WHERE siswa_id = :s', ['s' => $id]), 'kelas_id');
        Database::execute('DELETE FROM siswa WHERE id = :id', ['id' => $id]);
        foreach ($kelas as $k) {
            AnggotaKelas::nomoriUlang((int) $k);
        }
    }

    /**
     * Validasi data siswa (dipakai form manual, wali kelas, dan import CSV).
     *
     * @return array<string, string>
     */
    public static function validasi(array $data, ?int $kecualiId = null): array
    {
        $errors = [];
        if ($data['nama'] === '') {
            $errors['nama'] = 'Nama wajib diisi.';
        } elseif (mb_strlen($data['nama']) > 100) {
            $errors['nama'] = 'Nama maksimal 100 karakter.';
        }
        if (!in_array($data['jenis_kelamin'], ['L', 'P'], true)) {
            $errors['jenis_kelamin'] = 'Jenis kelamin harus L atau P.';
        }
        if ($data['nis'] !== null) {
            if (!preg_match('/^[0-9]{1,20}$/', $data['nis'])) {
                $errors['nis'] = 'NIS hanya boleh berisi angka (maksimal 20 digit).';
            } elseif (self::nisDipakai($data['nis'], $kecualiId)) {
                $errors['nis'] = 'NIS sudah dipakai siswa lain.';
            }
        }
        if ($data['nisn'] === '') {
            $errors['nisn'] = 'NISN wajib diisi.';
        } elseif (!preg_match('/^[0-9]{10}$/', $data['nisn'])) {
            $errors['nisn'] = 'NISN harus 10 digit angka.';
        } elseif (self::nisnDipakai($data['nisn'], $kecualiId)) {
            $errors['nisn'] = 'NISN sudah dipakai siswa lain.';
        }
        if (isset($data['status']) && !in_array($data['status'], self::STATUS, true)) {
            $errors['status'] = 'Status tidak valid.';
        }
        // Username akun sekretaris (NIS/NISN) harus tetap unik.
        if ($kecualiId !== null && !isset($errors['nis']) && !isset($errors['nisn'])) {
            $akun = User::untukSiswa($kecualiId);
            if ($akun !== null && User::usernameDipakai(User::usernameSiswa($data), (int) $akun['id'])) {
                $errors['nis'] = 'NIS/NISN ini sudah dipakai sebagai username akun lain.';
            }
        }
        return $errors;
    }
}
