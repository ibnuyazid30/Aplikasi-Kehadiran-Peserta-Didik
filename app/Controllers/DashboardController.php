<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Models\Jadwal;
use App\Models\Kehadiran;
use App\Models\Kelas;
use App\Models\Semester;
use App\Services\BackupService;
use App\Services\PeringatanService;

/**
 * Beranda. Admin mendapat Beranda Admin (tingkat pengisian & kehadiran hari ini, peringatan backup,
 * siswa perlu perhatian semua kelas); peran lain melihat identitas dan penugasan di semester aktif,
 * ditambah siswa perlu perhatian di kelasnya bagi Wali Kelas.
 */
final class DashboardController extends Controller
{
    public function index(Request $request): Response
    {
        if (Auth::isAdmin()) {
            return $this->admin();
        }

        $user = Auth::user();
        $semester = Semester::aktif();
        $roles = Auth::roles();

        $kelasWali = Auth::kelasWali();
        $kelasSekretaris = Auth::kelasSekretaris();
        $mengajar = ($semester !== null && Auth::guruId() !== null)
            ? Jadwal::ringkasanGuru((int) Auth::guruId(), (int) $semester['id'])
            : [];

        return $this->view('dashboard/index', [
            'title'           => 'Beranda',
            'user'            => $user,
            'semester'        => $semester,
            'roles'           => $roles,
            'kelasWali'       => $kelasWali,
            'jumlahSiswaWali' => $kelasWali ? Kelas::jumlahSiswa((int) $kelasWali['id']) : 0,
            'kelasSekretaris' => $kelasSekretaris,
            'mengajar'        => $mengajar,
            'peringatan'      => $semester !== null && $kelasWali !== null
                ? PeringatanService::daftar($semester, (int) $kelasWali['id'], today())
                : null,
        ]);
    }

    private function admin(): Response
    {
        $semester = Semester::aktif();
        $sekarang = now();
        $ringkasan = $semester !== null
            ? Kehadiran::ringkasanHariIni($semester, $sekarang->format('Y-m-d'), $sekarang->format('H:i:s'))
            : null;
        return $this->view('dashboard/admin', [
            'title'     => 'Beranda Admin',
            'semester'  => $semester,
            'ringkasan' => $ringkasan,
            'sekarang'  => $sekarang,
            'peringatanBackup' => BackupService::peringatan(),
            'peringatan' => $semester !== null
                ? PeringatanService::daftar($semester, null, $sekarang->format('Y-m-d'))
                : null,
        ]);
    }
}
