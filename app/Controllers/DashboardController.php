<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Models\Jadwal;
use App\Models\Kelas;
use App\Models\Semester;

/**
 * Beranda: menampilkan identitas pengguna dan penugasan di semester aktif.
 */
final class DashboardController extends Controller
{
    public function index(Request $request): Response
    {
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
        ]);
    }
}
