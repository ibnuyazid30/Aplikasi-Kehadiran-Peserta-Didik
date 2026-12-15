<?php

declare(strict_types=1);

namespace App\Core;

use App\Models\Jadwal;
use App\Models\Kelas;
use App\Models\SekretarisKelas;
use App\Models\Semester;
use App\Models\User;

/**
 * Status login & peran pengguna.
 *
 * Session hanya menyimpan user_id. Data akun dan peran dibaca ulang dari database
 * pada setiap request, sehingga perubahan (akun dinonaktifkan, penugasan wali
 * kelas/jadwal berubah, semester berganti) langsung berlaku.
 *
 * Peran:
 *   admin      -> users.tipe = 'admin'
 *   wali_kelas -> guru yang menjadi kelas.wali_kelas_id di semester aktif
 *   guru_mapel -> guru yang memiliki baris jadwal di semester aktif
 *   sekretaris -> akun siswa yang tercatat di sekretaris_kelas pada kelas semester aktif
 */
final class Auth
{
    private const SESSION_KEY = 'auth_user_id';

    private static bool $loaded = false;
    private static bool $dikeluarkan = false;
    private static ?array $user = null;
    private static ?array $roles = null;
    private static array|false|null $kelasWali = null;
    private static array|false|null $kelasSekretaris = null;

    public static function user(): ?array
    {
        if (!self::$loaded) {
            self::$loaded = true;
            $id = Session::get(self::SESSION_KEY);
            if (is_int($id)) {
                $user = User::find($id);
                if ($user !== null && User::bolehLogin($user)) {
                    self::$user = $user;
                } else {
                    // Akun dihapus/dinonaktifkan saat masih login: akhiri sesi.
                    Session::forget(self::SESSION_KEY);
                    Session::alert('warning', 'Akun Anda tidak aktif. Hubungi admin sekolah.');
                    self::$dikeluarkan = true;
                }
            }
        }
        return self::$user;
    }

    /**
     * True bila sesi baru saja diakhiri karena akun dinonaktifkan.
     */
    public static function dikeluarkan(): bool
    {
        return self::$dikeluarkan;
    }

    public static function id(): ?int
    {
        $user = self::user();
        return $user === null ? null : (int) $user['id'];
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function login(array $user): void
    {
        Session::regenerate();
        Csrf::refresh();
        Session::set(self::SESSION_KEY, (int) $user['id']);
        self::reset();
    }

    public static function logout(): void
    {
        Session::destroy();
        self::reset();
    }

    /**
     * Memuat ulang data akun (mis. setelah ganti password).
     */
    public static function reset(): void
    {
        self::$loaded = false;
        self::$user = null;
        self::$roles = null;
        self::$kelasWali = null;
        self::$kelasSekretaris = null;
    }

    public static function guruId(): ?int
    {
        $user = self::user();
        return $user !== null && $user['guru_id'] !== null ? (int) $user['guru_id'] : null;
    }

    public static function siswaId(): ?int
    {
        $user = self::user();
        return $user !== null && $user['siswa_id'] !== null ? (int) $user['siswa_id'] : null;
    }

    /**
     * Daftar peran pengguna saat ini di semester aktif.
     *
     * @return list<string>
     */
    public static function roles(): array
    {
        if (self::$roles !== null) {
            return self::$roles;
        }
        $user = self::user();
        $roles = [];
        if ($user !== null) {
            $semesterId = Semester::aktifId();
            if ($user['tipe'] === 'admin') {
                $roles[] = 'admin';
            } elseif ($user['tipe'] === 'guru' && $semesterId !== null) {
                if (self::kelasWali() !== null) {
                    $roles[] = 'wali_kelas';
                }
                if (Jadwal::guruPunyaJadwal((int) $user['guru_id'], $semesterId)) {
                    $roles[] = 'guru_mapel';
                }
            } elseif ($user['tipe'] === 'siswa' && self::kelasSekretaris() !== null) {
                $roles[] = 'sekretaris';
            }
        }
        return self::$roles = $roles;
    }

    public static function hasRole(string ...$roles): bool
    {
        return array_intersect($roles, self::roles()) !== [];
    }

    public static function isAdmin(): bool
    {
        return self::hasRole('admin');
    }

    /**
     * Kelas yang diampu (wali kelas) di semester aktif.
     */
    public static function kelasWali(): ?array
    {
        if (self::$kelasWali === null) {
            $guruId = self::guruId();
            $semesterId = Semester::aktifId();
            self::$kelasWali = ($guruId !== null && $semesterId !== null)
                ? (Kelas::milikWali($guruId, $semesterId) ?? false)
                : false;
        }
        return self::$kelasWali === false ? null : self::$kelasWali;
    }

    /**
     * Kelas tempat akun siswa ini menjadi sekretaris di semester aktif.
     */
    public static function kelasSekretaris(): ?array
    {
        if (self::$kelasSekretaris === null) {
            $user = self::user();
            $semesterId = Semester::aktifId();
            self::$kelasSekretaris = ($user !== null && $user['tipe'] === 'siswa' && $semesterId !== null)
                ? (SekretarisKelas::kelasUntukUser((int) $user['id'], $semesterId) ?? false)
                : false;
        }
        return self::$kelasSekretaris === false ? null : self::$kelasSekretaris;
    }
}
