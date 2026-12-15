<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use Closure;

/**
 * Halaman khusus tamu (login). Pengguna yang sudah login diarahkan ke beranda.
 */
final class GuestMiddleware implements Middleware
{
    public function handle(Request $request, Closure $next, string ...$args): Response
    {
        if (Auth::user() !== null) {
            return redirect('/');
        }
        return $next($request);
    }
}
