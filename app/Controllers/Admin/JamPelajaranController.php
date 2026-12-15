<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Models\AuditLog;
use App\Models\JamPelajaran;
use App\Models\Semester;

/**
 * Pengaturan jam pelajaran per semester: hari sekolah (5/6 hari),
 * jumlah jam per hari (1-10), dan jam mulai/selesai tiap jam ke-n.
 */
final class JamPelajaranController extends AdminController
{
    public function index(Request $request): Response
    {
        $semester = $this->semesterDipilih($request);
        if ($semester === null) {
            return $this->belumAdaSemester('Jam Pelajaran');
        }
        return $this->view('admin/jam/index', [
            'title'     => 'Jam Pelajaran',
            'semester'  => $semester,
            'semesters' => Semester::all(),
            'perHari'   => JamPelajaran::perHari((int) $semester['id']),
            'scripts'   => ['js/jam.js'],
        ]);
    }

    public function update(Request $request, string $semester): Response
    {
        $sem = $this->semesterAtau404((int) $semester);
        $kembali = url('/admin/jam', ['semester' => $sem['id']]);

        $hariSekolah = $request->int('hari_sekolah') === 6 ? 6 : 5;
        $jumlah = $request->array('jumlah');
        $mulai = $request->array('mulai');
        $selesai = $request->array('selesai');

        $data = [];
        $errors = [];
        for ($hari = 1; $hari <= $hariSekolah; $hari++) {
            $n = (int) ($jumlah[$hari] ?? 0);
            if ($n < 1 || $n > JamPelajaran::MAKS_JAM) {
                $errors["jumlah.$hari"] = sprintf('Jumlah jam %s harus 1 sampai %d.', nama_hari($hari), JamPelajaran::MAKS_JAM);
                continue;
            }
            for ($ke = 1; $ke <= $n; $ke++) {
                $data[$hari][] = [
                    'mulai'   => substr(trim((string) ($mulai[$hari][$ke] ?? '')), 0, 5),
                    'selesai' => substr(trim((string) ($selesai[$hari][$ke] ?? '')), 0, 5),
                ];
            }
        }
        $errors += JamPelajaran::validasi($data);

        if ($errors === []) {
            $gagal = JamPelajaran::simpan((int) $sem['id'], $data);
            if ($gagal !== []) {
                $errors['_simpan'] = implode(' ', $gagal);
            }
        }
        if ($errors !== []) {
            Session::flash('_errors', $errors);
            Session::flash('_jam_input', ['hari_sekolah' => $hariSekolah, 'jumlah' => $jumlah, 'mulai' => $mulai, 'selesai' => $selesai]);
            Session::alert('danger', 'Jam pelajaran belum tersimpan. Periksa isian yang ditandai.');
            return Response::redirect($kembali);
        }
        AuditLog::catat('ubah', 'jam_pelajaran', (int) $sem['id'], null, ['hari_sekolah' => $hariSekolah, 'jam' => $data]);
        Session::alert('success', 'Jam pelajaran semester ' . Semester::label($sem) . ' disimpan.');
        return Response::redirect($kembali);
    }
}
