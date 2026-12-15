<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\LoginThrottle;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Models\AuditLog;
use App\Models\User;

/**
 * Login (username + password) dan logout.
 */
final class AuthController extends Controller
{
    /** Hash pengganti agar waktu respons sama walau username tidak ditemukan. */
    private const DUMMY_HASH = '$2y$10$koro73F1OkWkEAFjBWkNyeFteZRHLRTeOLSu4emAhqqFVNpNZ4tL2';

    public function showLogin(Request $request): Response
    {
        return $this->view('auth/login', ['title' => 'Masuk'], 'layouts/guest');
    }

    public function login(Request $request): Response
    {
        $username = $request->string('username');
        $password = $request->raw('password');

        if ($username === '' || $password === '') {
            return $this->backWithErrors('/login', ['login' => 'Username dan password wajib diisi.'], ['username' => $username]);
        }

        $throttle = LoginThrottle::fromConfig();
        $key = $throttle->key($username, $request->ip());

        $terkunci = $throttle->lockedSeconds($key);
        if ($terkunci > 0) {
            return $this->backWithErrors('/login', [
                'login' => sprintf('Terlalu banyak percobaan login gagal. Coba lagi dalam %d menit.', (int) ceil($terkunci / 60)),
            ], ['username' => $username]);
        }

        $user = User::findByUsername($username);
        $cocok = password_verify($password, $user['password_hash'] ?? self::DUMMY_HASH) && $user !== null;

        if (!$cocok) {
            $sisa = $throttle->hit($key);
            $pesan = $sisa > 0
                ? sprintf('Username atau password salah. Sisa percobaan: %d.', $sisa)
                : sprintf('Terlalu banyak percobaan login gagal. Akun dikunci selama %d menit.', (int) config('app.login.lock_minutes', 15));
            return $this->backWithErrors('/login', ['login' => $pesan], ['username' => $username]);
        }

        $throttle->clear($key);

        if (!User::bolehLogin($user)) {
            return $this->backWithErrors('/login', [
                'login' => 'Akun Anda tidak aktif. Hubungi admin sekolah.',
            ], ['username' => $username]);
        }

        if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
            User::perbaruiHash((int) $user['id'], password_hash($password, PASSWORD_DEFAULT));
        }

        Auth::login($user);
        User::catatLogin((int) $user['id']);
        AuditLog::catat('login', 'users', (int) $user['id'], null, null, (int) $user['id']);

        if ((int) $user['wajib_ganti_password'] === 1) {
            Session::alert('warning', 'Demi keamanan, Anda wajib mengganti password sebelum memakai aplikasi.');
            return $this->redirect('/ganti-password');
        }

        $tujuan = Session::get('_intended');
        Session::forget('_intended');
        if (is_string($tujuan) && str_starts_with($tujuan, '/') && !str_starts_with($tujuan, '//')) {
            return Response::redirect(url($tujuan));
        }
        return $this->redirect('/');
    }

    public function logout(Request $request): Response
    {
        $id = Auth::id();
        if ($id !== null) {
            AuditLog::catat('logout', 'users', $id, null, null, $id);
        }
        Auth::logout();
        // Session baru untuk pesan flash di halaman login.
        Session::start();
        Session::alert('success', 'Anda telah keluar.');
        return $this->redirect('/login');
    }
}
