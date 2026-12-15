<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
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
 * Pengisian jadwal pelajaran oleh guru (semester Aktif dan Draft).
 * - Wali kelas (di semester yang dipilih): semua slot kelasnya, dengan pasangan mapel-guru siapa pun.
 * - Guru lain: slot kosong atau slot miliknya sendiri, hanya dengan dirinya dan mapel yang ia ampu.
 * Validasi bentrok, jumlah jam, dan aturan jadwal mingguan sama dengan Admin (Jadwal::simpanGrid).
 */
final class JadwalGuruController extends Controller
{
    public function index(Request $request): Response
    {
        $guru = $this->guru();
        $semesters = array_values(array_filter(Semester::all(), static fn ($s) => $s['status'] !== 'arsip'));
        $semester = null;
        foreach ($semesters as $s) {
            if ((int) $s['id'] === $request->int('semester')) {
                $semester = $s;
            }
        }
        $semester ??= Semester::aktif() ?? ($semesters[0] ?? null);
        if ($semester === null) {
            return $this->view('jadwal_guru/index', ['title' => 'Jadwal Pelajaran', 'semester' => null]);
        }
        $semesterId = (int) $semester['id'];
        $daftarKelas = Kelas::bySemester($semesterId);
        // Bawaan: kelas pilihan (?kelas=), lalu kelas yang diwalikan guru ini, lalu kelas pertama.
        $kelasWali = Kelas::milikWali((int) $guru['id'], $semesterId);
        $kelas = null;
        foreach ($daftarKelas as $k) {
            if ((int) $k['id'] === $request->int('kelas')) {
                $kelas = $k;
            }
        }
        foreach ($kelas === null && $kelasWali !== null ? $daftarKelas : [] as $k) {
            if ((int) $k['id'] === (int) $kelasWali['id']) {
                $kelas = $k;
            }
        }
        $kelas ??= $daftarKelas[0] ?? null;

        $wali = $kelas !== null && (int) ($kelas['wali_kelas_id'] ?? 0) === (int) $guru['id'];
        $semuaPasangan = Guru::pasanganMapel();
        $pasangan = $wali
            ? $semuaPasangan
            : array_values(array_filter($semuaPasangan, static fn ($p) => (int) $p['guru_id'] === (int) $guru['id']));

        $mode = Jadwal::mode($semester);
        $grid = $kelas !== null ? Jadwal::gridKelas($semesterId, (int) $kelas['id'], $mode['acuan']) : [];
        return $this->view('jadwal_guru/index', [
            'title'        => 'Jadwal Pelajaran',
            'guru'         => $guru,
            'mode'         => $mode,
            'kini'         => $kelas !== null && $mode['mode'] === 'mingguan' ? Jadwal::gridKelas($semesterId, (int) $kelas['id'], today()) : $grid,
            'semester'     => $semester,
            'semesters'    => $semesters,
            'daftarKelas'  => $daftarKelas,
            'kelasRow'     => $kelas,
            'wali'         => $wali,
            'perHari'      => JamPelajaran::perHari($semesterId),
            'grid'         => $grid,
            'bentrok'      => $kelas !== null ? Jadwal::slotGuruKelasLain($semesterId, (int) $kelas['id'], $mode['acuan']) : [],
            'pasangan'     => $pasangan,
            'guruAktifIds' => array_map('intval', array_column($semuaPasangan, 'guru_id')),
            'ringkasan'    => Jadwal::ringkasanGuru((int) $guru['id'], $semesterId, $mode['acuan']),
        ]);
    }

    public function update(Request $request, string $kelas): Response
    {
        $guru = $this->guru();
        $k = Kelas::find((int) $kelas) ?? throw new HttpException(404, 'Kelas tidak ditemukan.');
        $semester = Semester::find((int) $k['semester_id']);
        if ($semester === null || $semester['status'] === 'arsip') {
            throw new HttpException(403, 'Jadwal semester arsip tidak dapat diubah.');
        }
        $semesterId = (int) $semester['id'];
        $wali = (int) ($k['wali_kelas_id'] ?? 0) === (int) $guru['id'];
        $sel = $request->array('slot');
        $errors = Jadwal::simpanGrid($semesterId, (int) $k['id'], $sel, $request->array('asal'), $wali ? null : (int) $guru['id']);
        $kembali = url('/jadwal-pelajaran', ['semester' => $semesterId, 'kelas' => $k['id']]);
        if ($errors !== []) {
            Session::flash('_errors', $errors);
            Session::flash('_jadwal_input', $sel);
            Session::alert('danger', isset($errors['_']) ? 'Jadwal belum tersimpan.' : 'Jadwal belum tersimpan: ' . count($errors) . ' slot bermasalah.');
            return Response::redirect($kembali);
        }
        AuditLog::catat('ubah', 'jadwal', (int) $k['id'], null, [
            'kelas'       => $k['nama'],
            'semester_id' => $semesterId,
            'peran'       => $wali ? 'wali_kelas' : 'guru_mapel',
            'slot'        => array_filter($sel),
        ]);
        Session::alert('success', 'Jadwal kelas ' . $k['nama'] . ' disimpan.');
        return Response::redirect($kembali);
    }

    /**
     * Guru aktif yang sedang login (akun tipe guru).
     */
    private function guru(): array
    {
        $guruId = Auth::guruId() ?? throw new HttpException(403);
        $guru = Guru::find($guruId);
        if ($guru === null || $guru['status'] !== 'aktif') {
            throw new HttpException(403, 'Hanya guru aktif yang bisa mengisi jadwal.');
        }
        return $guru;
    }
}
