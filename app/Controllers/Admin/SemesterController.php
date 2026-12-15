<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Models\KenaikanDraft;
use App\Models\Semester;
use App\Services\KenaikanKelasService;
use App\Services\SemesterService;
use RuntimeException;

/**
 * Semester + wizard "Buka Semester Baru".
 */
final class SemesterController extends AdminController
{
    public function index(Request $request): Response
    {
        $semesters = Semester::all();
        foreach ($semesters as &$s) {
            $s['ringkasan'] = Semester::ringkasan((int) $s['id']);
        }
        unset($s);
        return $this->view('admin/semester/index', ['title' => 'Semester', 'semesters' => $semesters]);
    }

    public function create(Request $request): Response
    {
        return $this->view('admin/semester/form', [
            'title'    => 'Buka Semester Baru',
            'semRow'   => null,
            'aktif'    => Semester::aktif(),
            'usulan'   => $this->usulan(),
        ]);
    }

    public function store(Request $request): Response
    {
        $data = $this->input($request);
        $errors = SemesterService::validasi($data);
        if ($errors !== []) {
            return $this->backWithErrors('/admin/semester/tambah', $errors, $data);
        }
        $id = SemesterService::buat($data);
        Session::alert('success', 'Semester ' . $data['tahun_ajaran'] . ' ' . $data['semester'] . ' dibuat dengan status Draft.');
        return redirect('/admin/semester/' . $id . '/wizard');
    }

    public function edit(Request $request, string $semester): Response
    {
        $sem = $this->semesterAtau404((int) $semester);
        return $this->view('admin/semester/form', ['title' => 'Ubah Semester', 'semRow' => $sem, 'aktif' => Semester::aktif(), 'usulan' => null]);
    }

    public function update(Request $request, string $semester): Response
    {
        $sem = $this->semesterAtau404((int) $semester);
        $data = $this->input($request);
        if ($sem['status'] !== 'draft') {
            $data['tahun_ajaran'] = $sem['tahun_ajaran'];
            $data['semester'] = $sem['semester'];
        }
        $errors = SemesterService::validasi($data, (int) $sem['id']);
        if ($errors !== []) {
            return $this->backWithErrors('/admin/semester/' . (int) $sem['id'] . '/ubah', $errors, $data);
        }
        SemesterService::ubah($sem, $data);
        return $this->success('/admin/semester', 'Semester diperbarui.');
    }

    public function destroy(Request $request, string $semester): Response
    {
        $sem = $this->semesterAtau404((int) $semester);
        try {
            SemesterService::hapus($sem);
            Session::alert('success', 'Semester draft ' . Semester::label($sem) . ' dihapus.');
        } catch (RuntimeException $e) {
            Session::alert('danger', $e->getMessage());
        }
        return redirect('/admin/semester');
    }

    /**
     * Halaman utama wizard: status setiap langkah.
     */
    public function wizard(Request $request, string $semester): Response
    {
        $sem = $this->semesterAtau404((int) $semester);
        $sumber = Semester::sebelum($sem);
        $gantiTa = SemesterService::gantiTahunAjaran($sem, $sumber);
        $kenaikan = null;
        if ($gantiTa && $sem['status'] === 'draft') {
            KenaikanKelasService::sinkronkan($sem, $sumber);
            $kenaikan = [
                'tanpa_tujuan' => KenaikanDraft::jumlahTanpaTujuan((int) $sem['id']),
                'diproses'     => KenaikanKelasService::waktuProses((int) $sem['id']),
                'terbaru'      => KenaikanKelasService::sudahDiprosesTerbaru((int) $sem['id']),
            ];
        }
        return $this->view('admin/semester/wizard', [
            'title'     => 'Wizard Semester ' . Semester::label($sem),
            'semRow'    => $sem,
            'sumber'    => $sumber,
            'gantiTa'   => $gantiTa,
            'ringkasan' => Semester::ringkasan((int) $sem['id']),
            'kenaikan'  => $kenaikan,
            'syarat'    => $sem['status'] === 'draft' ? SemesterService::syaratAktivasi($sem) : [],
            'aktif'     => Semester::aktif(),
            'sudahSalin' => \App\Core\Database::value(
                "SELECT 1 FROM audit_log WHERE aksi = 'salin_semester' AND tabel = 'semester' AND record_id = :id LIMIT 1",
                ['id' => (string) $sem['id']]
            ) !== null,
        ]);
    }

    public function salinForm(Request $request, string $semester): Response
    {
        $sem = $this->semesterAtau404((int) $semester);
        $sumber = Semester::sebelum($sem);
        return $this->view('admin/semester/salin', [
            'title'   => 'Salin dari Semester Sebelumnya',
            'semRow'  => $sem,
            'sumber'  => $sumber,
            'gantiTa' => SemesterService::gantiTahunAjaran($sem, $sumber),
            'opsi'    => SemesterService::opsiSalinBawaan($sem, $sumber),
            'ringkasanSumber' => $sumber !== null ? Semester::ringkasan((int) $sumber['id']) : [],
            'ringkasanBaru'   => Semester::ringkasan((int) $sem['id']),
        ]);
    }

    public function salin(Request $request, string $semester): Response
    {
        $sem = $this->semesterAtau404((int) $semester);
        $sumber = Semester::sebelum($sem);
        if ($sumber === null) {
            Session::alert('danger', 'Tidak ada semester sebelumnya untuk disalin.');
            return redirect('/admin/semester/' . (int) $sem['id'] . '/wizard');
        }
        $dipilih = $request->array('opsi');
        $opsi = [];
        foreach (array_keys(SemesterService::OPSI_SALIN) as $k) {
            $opsi[$k] = in_array($k, $dipilih, true);
        }
        try {
            $hasil = SemesterService::salin($sem, $sumber, $opsi);
            foreach ($hasil as $h) {
                Session::alert('info', $h);
            }
            Session::alert('success', 'Penyalinan dari ' . Semester::label($sumber) . ' selesai.');
        } catch (RuntimeException $e) {
            Session::alert('danger', $e->getMessage());
        }
        return redirect('/admin/semester/' . (int) $sem['id'] . '/wizard');
    }

    public function aktifkan(Request $request, string $semester): Response
    {
        $sem = $this->semesterAtau404((int) $semester);
        try {
            SemesterService::aktifkan($sem);
            Session::alert('success', 'Semester ' . Semester::label($sem) . ' sekarang Aktif. Semester sebelumnya menjadi Arsip.');
            return redirect('/admin/semester');
        } catch (RuntimeException $e) {
            Session::alert('danger', 'Semester belum bisa diaktifkan: ' . $e->getMessage());
            return redirect('/admin/semester/' . (int) $sem['id'] . '/wizard');
        }
    }

    private function input(Request $request): array
    {
        return [
            'tahun_ajaran' => $request->string('tahun_ajaran'),
            'semester'     => $request->string('semester'),
            'tgl_mulai'    => $request->string('tgl_mulai'),
            'tgl_selesai'  => $request->string('tgl_selesai'),
        ];
    }

    /**
     * Usulan tahun ajaran & semester berikutnya (hanya isian awal form, admin tetap menentukan).
     */
    private function usulan(): ?array
    {
        $terbaru = Semester::all()[0] ?? null;
        if ($terbaru === null) {
            return null;
        }
        if ($terbaru['semester'] === 'Ganjil') {
            return ['tahun_ajaran' => $terbaru['tahun_ajaran'], 'semester' => 'Genap'];
        }
        [$a, $b] = array_map('intval', explode('/', $terbaru['tahun_ajaran']));
        return ['tahun_ajaran' => ($a + 1) . '/' . ($b + 1), 'semester' => 'Ganjil'];
    }
}
