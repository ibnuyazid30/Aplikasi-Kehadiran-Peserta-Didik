<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/**
 * Tabel users (akun login).
 */
final class User
{
    private const SELECT = "
        SELECT u.*,
               COALESCE(g.nama, s.nama, 'Administrator') AS nama,
               g.status AS guru_status,
               s.status AS siswa_status,
               s.nis    AS siswa_nis,
               s.nisn   AS siswa_nisn
          FROM users u
          LEFT JOIN guru g  ON g.id = u.guru_id
          LEFT JOIN siswa s ON s.id = u.siswa_id";

    /** Username guru/admin: huruf kecil, angka, titik, garis bawah; wajib ada minimal 1 huruf. */
    public const POLA_USERNAME = '/^(?=.*[a-z])[a-z0-9._]{3,50}$/';

    public static function find(int $id): ?array
    {
        return Database::fetch(self::SELECT . ' WHERE u.id = :id', ['id' => $id]);
    }

    public static function findByUsername(string $username): ?array
    {
        return Database::fetch(self::SELECT . ' WHERE u.username = :u', ['u' => $username]);
    }

    public static function untukGuru(int $guruId): ?array
    {
        return Database::fetch(self::SELECT . ' WHERE u.guru_id = :g', ['g' => $guruId]);
    }

    public static function untukSiswa(int $siswaId): ?array
    {
        return Database::fetch(self::SELECT . ' WHERE u.siswa_id = :s', ['s' => $siswaId]);
    }

    /**
     * Akun boleh dipakai bila aktif dan data induknya juga aktif
     * (guru berstatus aktif / siswa berstatus aktif).
     */
    public static function bolehLogin(array $user): bool
    {
        if ((int) $user['aktif'] !== 1) {
            return false;
        }
        return match ($user['tipe']) {
            'guru'  => $user['guru_status'] === 'aktif',
            'siswa' => $user['siswa_status'] === 'aktif',
            default => true,
        };
    }

    public static function catatLogin(int $id): void
    {
        Database::execute('UPDATE users SET last_login_at = NOW() WHERE id = :id', ['id' => $id]);
    }

    public static function perbaruiHash(int $id, string $hash): void
    {
        Database::execute('UPDATE users SET password_hash = :h WHERE id = :id', ['h' => $hash, 'id' => $id]);
    }

    /**
     * Menyimpan password baru dan mencabut tanda wajib ganti password.
     */
    public static function gantiPassword(int $id, string $passwordBaru): void
    {
        Database::execute(
            'UPDATE users
                SET password_hash = :h, wajib_ganti_password = 0, password_changed_at = NOW()
              WHERE id = :id',
            ['h' => password_hash($passwordBaru, PASSWORD_DEFAULT), 'id' => $id]
        );
    }

    /**
     * Jenis password default yang berlaku untuk akun ini (untuk aturan
     * "password baru tidak boleh sama dengan password default").
     */
    public static function jenisPasswordDefault(array $user): array
    {
        return match ($user['tipe']) {
            'guru'  => ['guru'],
            'siswa' => ['sekretaris'],
            default => ['guru', 'sekretaris'],
        };
    }

    public static function usernameDipakai(string $username, ?int $kecualiUserId = null): bool
    {
        return Database::value(
            'SELECT 1 FROM users WHERE username = :u AND id <> :id',
            ['u' => $username, 'id' => $kecualiUserId ?? 0]
        ) !== null;
    }

    /**
     * Username otomatis dari nama: huruf kecil, tanpa spasi/tanda baca,
     * ditambah angka bila sudah dipakai. Selalu mengandung minimal 1 huruf.
     */
    public static function buatUsernameDariNama(string $nama, ?int $kecualiUserId = null): string
    {
        $ascii = function_exists('iconv') ? (string) @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $nama) : $nama;
        $dasar = preg_replace('/[^a-z0-9]/', '', strtolower($ascii)) ?? '';
        if (!preg_match('/[a-z]/', $dasar)) {
            $dasar = 'guru' . $dasar;
        }
        $dasar = substr($dasar, 0, 44);
        $kandidat = $dasar;
        $n = 1;
        while (self::usernameDipakai($kandidat, $kecualiUserId)) {
            $kandidat = $dasar . (++$n);
        }
        return $kandidat;
    }

    /**
     * Username akun sekretaris: NIS, atau NISN bila NIS kosong.
     */
    public static function usernameSiswa(array $siswa): string
    {
        $nis = trim((string) ($siswa['nis'] ?? ''));
        return $nis !== '' ? $nis : (string) $siswa['nisn'];
    }

    /**
     * Membuat akun baru dengan password default (wajib ganti saat login pertama).
     */
    public static function buatAkun(string $username, string $tipe, ?int $guruId, ?int $siswaId, string $hashDefault): int
    {
        return Database::insert(
            'INSERT INTO users (username, password_hash, tipe, guru_id, siswa_id, wajib_ganti_password, aktif)
             VALUES (:u, :h, :t, :g, :s, 1, 1)',
            ['u' => $username, 'h' => $hashDefault, 't' => $tipe, 'g' => $guruId, 's' => $siswaId]
        );
    }

    public static function ubahUsername(int $id, string $username): void
    {
        Database::execute('UPDATE users SET username = :u WHERE id = :id', ['u' => $username, 'id' => $id]);
    }

    /**
     * Reset password ke password default dan tandai wajib ganti password.
     */
    public static function resetKeDefault(int $id, string $hashDefault): void
    {
        Database::execute(
            'UPDATE users SET password_hash = :h, wajib_ganti_password = 1 WHERE id = :id',
            ['h' => $hashDefault, 'id' => $id]
        );
    }

    public static function setAktif(int $id, bool $aktif): void
    {
        Database::execute('UPDATE users SET aktif = :a WHERE id = :id', ['a' => $aktif ? 1 : 0, 'id' => $id]);
    }

    /**
     * Hash password default untuk tipe akun ('guru' atau 'siswa').
     */
    public static function hashDefault(string $tipe): ?string
    {
        return Pengaturan::get($tipe === 'guru' ? 'password_default_guru_hash' : 'password_default_sekretaris_hash');
    }

    /**
     * Daftar akun untuk Manajemen Akun.
     */
    public static function daftar(array $filter, int $limit, int $offset): array
    {
        [$where, $params] = self::filterSql($filter);
        $params['lim'] = $limit;
        $params['off'] = $offset;
        return Database::fetchAll(
            "SELECT u.id, u.username, u.tipe, u.wajib_ganti_password, u.aktif, u.last_login_at,
                    u.password_changed_at, u.created_at,
                    COALESCE(g.nama, s.nama, 'Administrator') AS nama,
                    g.status AS guru_status, s.status AS siswa_status
               FROM users u
               LEFT JOIN guru g ON g.id = u.guru_id
               LEFT JOIN siswa s ON s.id = u.siswa_id
              WHERE $where
              ORDER BY FIELD(u.tipe, 'admin', 'guru', 'siswa'), nama
              LIMIT :lim OFFSET :off",
            $params
        );
    }

    public static function jumlah(array $filter): int
    {
        [$where, $params] = self::filterSql($filter);
        return (int) Database::value(
            "SELECT COUNT(*) FROM users u
               LEFT JOIN guru g ON g.id = u.guru_id
               LEFT JOIN siswa s ON s.id = u.siswa_id
              WHERE $where",
            $params
        );
    }

    private static function filterSql(array $filter): array
    {
        $where = ['1 = 1'];
        $params = [];
        if (($filter['q'] ?? '') !== '') {
            $where[] = '(u.username LIKE :q1 OR g.nama LIKE :q2 OR s.nama LIKE :q3)';
            $params['q1'] = $params['q2'] = $params['q3'] = '%' . $filter['q'] . '%';
        }
        if (in_array($filter['tipe'] ?? '', ['admin', 'guru', 'siswa'], true)) {
            $where[] = 'u.tipe = :tipe';
            $params['tipe'] = $filter['tipe'];
        }
        switch ($filter['status'] ?? '') {
            case 'belum_ganti':
                $where[] = 'u.wajib_ganti_password = 1';
                break;
            case 'sudah_ganti':
                $where[] = 'u.wajib_ganti_password = 0';
                break;
            case 'belum_login':
                $where[] = 'u.last_login_at IS NULL';
                break;
            case 'nonaktif':
                $where[] = 'u.aktif = 0';
                break;
        }
        return [implode(' AND ', $where), $params];
    }
}
