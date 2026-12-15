<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\Controller;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Models\Jadwal;
use App\Models\Kelas;
use App\Models\Semester;

/**
 * Menu "Koreksi Kehadiran" (Admin): pilih kelas semester aktif, lalu memakai
 * halaman Data Kehadiran yang sama dengan Wali Kelas (peran 'admin').
 */
final class KoreksiController extends Controller
{
    public function index(Request $request): Response
    {
        $semester = Semester::aktif();
        if ($semester === null) {
            return $this->view('admin/koreksi/index', ['title' => 'Koreksi Kehadiran', 'semester' => null]);
        }
        $hariIni = [];
        foreach (Database::fetchAll(
            "SELECT kelas_id, SUM(jenis = 'harian') AS harian, SUM(jenis = 'per_jam') AS per_jam,
                    SUM(peran_pengisi = 'sekretaris' AND diverifikasi_oleh IS NULL) AS belum_verifikasi
               FROM sesi_kehadiran WHERE semester_id = :s AND tanggal = :t GROUP BY kelas_id",
            ['s' => (int) $semester['id'], 't' => today()]
        ) as $row) {
            $hariIni[(int) $row['kelas_id']] = $row;
        }
        $jadwalHariIni = [];
        foreach (Database::fetchAll(
            'SELECT kelas_id, COUNT(*) AS n FROM jadwal j WHERE semester_id = :s AND hari = :h AND '
                . Jadwal::sqlBerlaku('j', 't1', 't2') . ' GROUP BY kelas_id',
            ['s' => (int) $semester['id'], 'h' => (int) date('N', strtotime(today())), 't1' => today(), 't2' => today()]
        ) as $row) {
            $jadwalHariIni[(int) $row['kelas_id']] = (int) $row['n'];
        }
        return $this->view('admin/koreksi/index', [
            'title'         => 'Koreksi Kehadiran',
            'semester'      => $semester,
            'kelas'         => Kelas::bySemester((int) $semester['id']),
            'hariIni'       => $hariIni,
            'jadwalHariIni' => $jadwalHariIni,
        ]);
    }
}
