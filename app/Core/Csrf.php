<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Token CSRF per session. Diperiksa untuk semua request POST (form & AJAX).
 */
final class Csrf
{
    private const KEY = '_csrf_token';

    public static function token(): string
    {
        $token = Session::get(self::KEY);
        if (!is_string($token) || $token === '') {
            $token = bin2hex(random_bytes(32));
            Session::set(self::KEY, $token);
        }
        return $token;
    }

    public static function refresh(): void
    {
        Session::set(self::KEY, bin2hex(random_bytes(32)));
    }

    public static function valid(?string $token): bool
    {
        $current = Session::get(self::KEY);
        return is_string($token) && $token !== '' && is_string($current) && $current !== ''
            && hash_equals($current, $token);
    }
}
