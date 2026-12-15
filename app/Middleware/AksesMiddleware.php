<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Gate;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use Closure;

/**
 * Pemeriksaan kepemilikan data di sisi server berdasarkan parameter route.
 * Admin selalu lolos (boleh mengoreksi semua data).
 *
 *   akses:wali_kelas  -> {kelas} harus kelas yang diampu wali kelas ini
 *   akses:pengajar    -> {kelas} harus kelas yang ada di jadwal mengajar guru ini
 *   akses:guru_mapel  -> {jadwal} harus slot jadwal milik guru ini
 *   akses:sekretaris  -> {kelas} harus kelas sekretaris ini di semester aktif
 */
final class AksesMiddleware implements Middleware
{
    public function handle(Request $request, Closure $next, string ...$args): Response
    {
        $jenis = $args[0] ?? '';
        $kelas = (int) $request->param('kelas', '0');
        $jadwal = (int) $request->param('jadwal', '0');

        $boleh = match ($jenis) {
            'wali_kelas' => Gate::waliKelas($kelas),
            'pengajar'   => Gate::pengajarKelas($kelas),
            'guru_mapel' => Gate::guruMapelJadwal($jadwal),
            'sekretaris' => Gate::sekretarisKelas($kelas),
            default      => false,
        };

        if (!$boleh) {
            throw new HttpException(403);
        }
        return $next($request);
    }
}
