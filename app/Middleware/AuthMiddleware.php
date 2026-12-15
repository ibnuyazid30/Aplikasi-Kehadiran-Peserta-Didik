<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Auth;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use Closure;

/**
 * Wajib login. Akun yang dinonaktifkan di tengah sesi otomatis dikeluarkan (lihat Auth::user()).
 */
final class AuthMiddleware implements Middleware
{
    public function handle(Request $request, Closure $next, string ...$args): Response
    {
        if (Auth::user() === null) {
            if ($request->wantsJson()) {
                throw new HttpException(401, 'Sesi login berakhir. Silakan login kembali.');
            }
            if ($request->isReadOnly()) {
                Session::set('_intended', $request->fullPath());
            }
            if (!Auth::dikeluarkan()) {
                Session::alert('warning', 'Silakan login terlebih dahulu.');
            }
            return redirect('/login');
        }
        return $next($request);
    }
}
