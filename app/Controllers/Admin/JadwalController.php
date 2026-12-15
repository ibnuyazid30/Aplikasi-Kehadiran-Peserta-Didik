<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Models\AuditLog;
use App\Models\Guru;
use App\Models\Jadwal;
use App\Models\JamPelajaran;
use App\Models\Kelas;
use App\Models\Semester;

/**
 * Jadwal pelajaran per kelas (grid hari x jam ke-n -> mapel + guru).
 */
final class JadwalController extends AdminController
{
    public function index(Request $request): Response
    {
        $semester = $this->semesterDipilih($request);
        if ($semester === null) {
            return $this->belumAdaSemester('Jadwal Pelajaran');
        }
        $semesterId = (int) $semester['id'];
        $daftarKelas = Kelas::bySemester($semesterId);
        $kelasId = $request->int('kelas');
        $kelas = null;
        foreach ($daftarKelas as $k) {
            if ((int) $k['id'] === $kelasId || ($kelasId === 0 && $kelas === null)) {
                $kelas = $k;
            }
        }
        return $this->view('admin/jadwal/index', [
            'title'       => 'Jadwal Pelajaran',
            'semester'    => $semester,
            'semesters'   => Semester::all(),
            'daftarKelas' => $daftarKelas,
            'kelasRow'    => $kelas,
            'perHari'     => JamPelajaran::perHari($semesterId),
            'grid'        => $kelas !== null ? Jadwal::gridKelas($semesterId, (int) $kelas['id']) : [],
            'bentrok'     => $kelas !== null ? Jadwal::slotGuruKelasLain($semesterId, (int) $kelas['id']) : [],
            'pasangan'    => Guru::pasanganMapel(),
        ]);
    }

    public function update(Request $request, string $kelas): Response
    {
        $k = Kelas::find((int) $kelas) ?? throw new HttpException(404, 'Kelas tidak ditemukan.');
        $semesterId = (int) $k['semester_id'];
        $sel = $request->array('slot');
        $errors = Jadwal::simpanGrid($semesterId, (int) $k['id'], $sel, $request->array('asal'));
        $kembali = url('/admin/jadwal', ['semester' => $semesterId, 'kelas' => $k['id']]);
        if ($errors !== []) {
            Session::flash('_errors', $errors);
            Session::flash('_jadwal_input', $sel);
            Session::alert('danger', 'Jadwal belum tersimpan: ' . count($errors) . ' slot bermasalah.');
            return Response::redirect($kembali);
        }
        AuditLog::catat('ubah', 'jadwal', (int) $k['id'], null, ['kelas' => $k['nama'], 'semester_id' => $semesterId, 'slot' => array_filter($sel)]);
        Session::alert('success', 'Jadwal kelas ' . $k['nama'] . ' disimpan.');
        return Response::redirect($kembali);
    }
}
