<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Models\AuditLog;
use App\Models\Pengaturan;
use App\Models\User;

/**
 * Ganti password (tersedia untuk semua pengguna; dipaksa bila wajib_ganti_password = 1).
 */
final class PasswordController extends Controller
{
    public function edit(Request $request): Response
    {
        $user = Auth::user();
        return $this->view('auth/ganti_password', [
            'title' => 'Ganti Password',
            'wajib' => (int) $user['wajib_ganti_password'] === 1,
        ]);
    }

    public function update(Request $request): Response
    {
        $user = Auth::user();
        $lama = $request->raw('password_lama');
        $baru = $request->raw('password_baru');
        $konfirmasi = $request->raw('konfirmasi_password');

        $errors = self::validasi($user, $lama, $baru, $konfirmasi);
        if ($errors !== []) {
            return $this->backWithErrors('/ganti-password', $errors);
        }

        User::gantiPassword((int) $user['id'], $baru);
        AuditLog::catat(
            'ganti_password',
            'users',
            (int) $user['id'],
            ['wajib_ganti_password' => (int) $user['wajib_ganti_password']],
            ['wajib_ganti_password' => 0]
        );

        // Ganti ID session setelah perubahan kredensial.
        Session::regenerate();
        Auth::reset();

        return $this->success('/', 'Password berhasil diganti.');
    }

    /**
     * Aturan password baru:
     *  - password lama benar
     *  - minimal 5 karakter (dan maksimal 72 byte, batas bcrypt)
     *  - diisi dua kali dan sama
     *  - tidak boleh sama dengan password default
     *
     * @return array<string, string>
     */
    public static function validasi(array $user, string $lama, string $baru, string $konfirmasi): array
    {
        $errors = [];
        $min = (int) config('app.password.min_length', 5);
        $maxBytes = (int) config('app.password.max_bytes', 72);

        if ($lama === '') {
            $errors['password_lama'] = 'Password lama wajib diisi.';
        } elseif (!password_verify($lama, (string) $user['password_hash'])) {
            $errors['password_lama'] = 'Password lama salah.';
        }

        if ($baru === '') {
            $errors['password_baru'] = 'Password baru wajib diisi.';
        } elseif (mb_strlen($baru) < $min) {
            $errors['password_baru'] = sprintf('Password baru minimal %d karakter.', $min);
        } elseif (strlen($baru) > $maxBytes) {
            $errors['password_baru'] = sprintf('Password baru terlalu panjang (maksimal %d karakter).', $maxBytes);
        } elseif (Pengaturan::samaDenganPasswordDefault($baru, User::jenisPasswordDefault($user))) {
            $errors['password_baru'] = 'Password baru tidak boleh sama dengan password default.';
        }

        if ($konfirmasi === '') {
            $errors['konfirmasi_password'] = 'Ulangi password baru.';
        } elseif (!hash_equals($baru, $konfirmasi)) {
            $errors['konfirmasi_password'] = 'Konfirmasi password tidak sama dengan password baru.';
        }

        return $errors;
    }
}
