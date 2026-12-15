<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Auth;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use Closure;

/**
 * Pemeriksaan peran. Contoh: 'role:admin' atau 'role:wali_kelas,guru_mapel' (salah satu).
 * Peran guru dihitung dari penugasan di semester aktif (lihat Auth::roles()).
 */
final class RoleMiddleware implements Middleware
{
    public function handle(Request $request, Closure $next, string ...$args): Response
    {
        if ($args === [] || !Auth::hasRole(...$args)) {
            throw new HttpException(403);
        }
        return $next($request);
    }
}
