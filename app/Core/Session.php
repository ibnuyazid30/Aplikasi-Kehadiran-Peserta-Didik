<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Pengelola session PHP: cookie HttpOnly + Secure + SameSite=Lax, flash message.
 */
final class Session
{
    /** Data flash dari request sebelumnya (hanya tersedia selama request ini). */
    private static array $flashNow = [];

    public static function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.use_trans_sid', '0');
        ini_set('session.cookie_httponly', '1');

        session_name((string) Config::get('app.session.name', 'kehadiran_sess'));
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => Request::basePath() === '' ? '/' : Request::basePath() . '/',
            'secure'   => (bool) Config::get('app.session.secure', true),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();

        self::$flashNow = $_SESSION['_flash'] ?? [];
        unset($_SESSION['_flash']);
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        return $_SESSION[$key] ?? $default;
    }

    public static function set(string $key, mixed $value): void
    {
        $_SESSION[$key] = $value;
    }

    public static function has(string $key): bool
    {
        return isset($_SESSION[$key]);
    }

    public static function forget(string $key): void
    {
        unset($_SESSION[$key]);
    }

    /**
     * Menyimpan data yang hanya tersedia pada request berikutnya.
     */
    public static function flash(string $key, mixed $value): void
    {
        $_SESSION['_flash'][$key] = $value;
    }

    public static function getFlash(string $key, mixed $default = null): mixed
    {
        return self::$flashNow[$key] ?? $default;
    }

    /**
     * Pesan notifikasi untuk ditampilkan setelah redirect.
     * Jenis: success | danger | warning | info.
     */
    public static function alert(string $type, string $message): void
    {
        $_SESSION['_flash']['_alerts'][] = ['type' => $type, 'message' => $message];
    }

    public static function alerts(): array
    {
        return self::$flashNow['_alerts'] ?? [];
    }

    public static function flashInput(array $input): void
    {
        foreach (['password', 'password_lama', 'password_baru', 'konfirmasi_password', '_token'] as $secret) {
            unset($input[$secret]);
        }
        self::flash('_old', $input);
    }

    public static function regenerate(): void
    {
        session_regenerate_id(true);
    }

    public static function destroy(): void
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires'  => time() - 42000,
                'path'     => $p['path'],
                'domain'   => $p['domain'],
                'secure'   => $p['secure'],
                'httponly' => $p['httponly'],
                'samesite' => $p['samesite'] ?? 'Lax',
            ]);
        }
        session_destroy();
    }
}
