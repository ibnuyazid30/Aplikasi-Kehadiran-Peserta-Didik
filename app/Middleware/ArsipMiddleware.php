<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Gate;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use Closure;

/**
 * Menolak aksi tulis (POST) terhadap data semester berstatus Arsip.
 * Semester ditentukan dari parameter route {semester}, {kelas}, atau {jadwal}.
 * Permintaan baca (GET) tetap diizinkan agar rekap/statistik arsip bisa dibuka.
 */
final class ArsipMiddleware implements Middleware
{
    public function handle(Request $request, Closure $next, string ...$args): Response
    {
        if (!$request->isReadOnly()) {
            $semesterId = Gate::semesterDariParameter($request->params());
            if ($semesterId !== null && !Gate::semesterDapatDiubah($semesterId)) {
                throw new HttpException(403, 'Data semester arsip tidak dapat diubah.');
            }
        }
        return $next($request);
    }
}
