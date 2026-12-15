<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Csrf;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use Closure;

/**
 * Memeriksa token CSRF pada setiap request selain GET/HEAD/OPTIONS.
 * Token dikirim lewat field "_token" (form) atau header "X-CSRF-Token" (AJAX).
 */
final class CsrfMiddleware implements Middleware
{
    public function handle(Request $request, Closure $next, string ...$args): Response
    {
        if (!$request->isReadOnly()) {
            $token = $request->post('_token') ?? $request->header('X-CSRF-Token');
            if (!Csrf::valid(is_string($token) ? $token : null)) {
                // Upload melebihi post_max_size membuat $_POST kosong: beri pesan yang tepat.
                $max = self::iniBytes((string) ini_get('post_max_size'));
                if ($max > 0 && $request->contentLength() > $max) {
                    throw new HttpException(413, 'Ukuran file melebihi batas yang diizinkan server.');
                }
                throw new HttpException(419);
            }
        }
        return $next($request);
    }

    private static function iniBytes(string $value): int
    {
        $value = trim($value);
        if ($value === '') {
            return 0;
        }
        $unit = strtolower(substr($value, -1));
        $number = (int) $value;
        return match ($unit) {
            'g' => $number * 1024 ** 3,
            'm' => $number * 1024 ** 2,
            'k' => $number * 1024,
            default => (int) $value,
        };
    }
}
