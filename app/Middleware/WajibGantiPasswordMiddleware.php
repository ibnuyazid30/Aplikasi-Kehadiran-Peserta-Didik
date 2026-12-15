<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Auth;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use Closure;

/**
 * Memblokir semua halaman bagi akun yang wajib mengganti password,
 * kecuali halaman Ganti Password dan Logout.
 */
final class WajibGantiPasswordMiddleware implements Middleware
{
    private const DIIZINKAN = ['/ganti-password', '/logout'];

    public function handle(Request $request, Closure $next, string ...$args): Response
    {
        $user = Auth::user();
        if ($user !== null && (int) $user['wajib_ganti_password'] === 1
            && !in_array($request->path, self::DIIZINKAN, true)) {
            if ($request->wantsJson()) {
                throw new HttpException(403, 'Anda wajib mengganti password terlebih dahulu.');
            }
            return redirect('/ganti-password');
        }
        return $next($request);
    }
}
