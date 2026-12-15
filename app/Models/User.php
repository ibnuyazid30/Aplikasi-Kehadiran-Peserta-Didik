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

    public static function find(int $id): ?array
    {
        return Database::fetch(self::SELECT . ' WHERE u.id = :id', ['id' => $id]);
    }

    public static function findByUsername(string $username): ?array
    {
        return Database::fetch(self::SELECT . ' WHERE u.username = :u', ['u' => $username]);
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
}
