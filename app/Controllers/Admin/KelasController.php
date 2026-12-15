<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Database;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Models\AuditLog;
use App\Models\Guru;
use App\Models\Kelas;
use App\Models\Semester;

/**
 * CRUD Kelas per semester. Nama dan tingkat diisi admin (tidak ditebak sistem).
 * Satu guru maksimal menjadi wali satu kelas per semester.
 */
final class KelasController extends AdminController
{
    /** Halaman tujuan setelah simpan (dipakai wizard semester). */
    private const KEMBALI = ['kelas', 'wizard', 'kenaikan'];

    public function index(Request $request): Response
    {
        $semester = $this->semesterDipilih($request);
        if ($semester === null) {
            return $this->belumAdaSemester('Data Kelas');
        }
        return $this->view('admin/kelas/index', [
            'title'     => 'Data Kelas',
            'semester'  => $semester,
            'semesters' => Semester::all(),
            'kelas'     => Kelas::bySemester((int) $semester['id']),
        ]);
    }

    public function create(Request $request, string $semester): Response
    {
        $sem = $this->semesterAtau404((int) $semester);
        return $this->form($sem, null, $this->kembali($request));
    }

    public function store(Request $request, string $semester): Response
    {
        $sem = $this->semesterAtau404((int) $semester);
        $data = $this->input($request);
        $kembali = $this->kembali($request);
        $errors = $this->validasi($sem, $data);
        if ($errors !== []) {
            Session::flash('_errors', $errors);
            Session::flashInput($data);
            Session::alert('danger', 'Kelas belum tersimpan: ' . implode(' ', $errors));
            return $kembali === 'kenaikan'
                ? redirect('/admin/semester/' . (int) $sem['id'] . '/kenaikan')
                : redirect('/admin/semester/' . (int) $sem['id'] . '/kelas/tambah', ['kembali' => $kembali]);
        }
        $id = Kelas::create((int) $sem['id'], $data['nama'], $data['tingkat'], $data['wali_kelas_id']);
        AuditLog::catat('tambah', 'kelas', $id, null, $data + ['semester_id' => (int) $sem['id']]);
        Session::alert('success', 'Kelas ' . $data['nama'] . ' ditambahkan.');
        return $this->arahKembali($kembali, $sem);
    }

    public function edit(Request $request, string $kelas): Response
    {
        $k = $this->temukan((int) $kelas);
        return $this->form($this->semesterAtau404((int) $k['semester_id']), $k, $this->kembali($request));
    }

    public function update(Request $request, string $kelas): Response
    {
        $k = $this->temukan((int) $kelas);
        $sem = $this->semesterAtau404((int) $k['semester_id']);
        $data = $this->input($request);
        $kembali = $this->kembali($request);
        $errors = $this->validasi($sem, $data, (int) $k['id']);
        if ($errors !== []) {
            return $this->backWithErrors('/admin/kelas/' . (int) $k['id'] . '/ubah', $errors, $data, ['kembali' => $kembali]);
        }
        Kelas::update((int) $k['id'], $data['nama'], $data['tingkat'], $data['wali_kelas_id']);
        AuditLog::catat('ubah', 'kelas', (int) $k['id'], $k, $data);
        Session::alert('success', 'Kelas ' . $data['nama'] . ' diperbarui.');
        return $this->arahKembali($kembali, $sem);
    }

    public function destroy(Request $request, string $kelas): Response
    {
        $k = $this->temukan((int) $kelas);
        $sem = $this->semesterAtau404((int) $k['semester_id']);
        $alasan = Kelas::alasanTidakBisaDihapus((int) $k['id']);
        if ($alasan !== null) {
            Session::alert('danger', 'Tidak bisa menghapus kelas ' . $k['nama'] . ': ' . $alasan);
        } else {
            Database::transaction(function () use ($k) {
                Kelas::delete((int) $k['id']);
                AuditLog::catat('hapus', 'kelas', (int) $k['id'], $k, null);
            });
            Session::alert('success', 'Kelas ' . $k['nama'] . ' dihapus.');
        }
        return $this->arahKembali($this->kembali($request), $sem);
    }

    private function form(array $semester, ?array $kelas, string $kembali): Response
    {
        return $this->view('admin/kelas/form', [
            'title'    => $kelas === null ? 'Tambah Kelas' : 'Ubah Kelas',
            'semester' => $semester,
            'kelasRow' => $kelas,
            'guru'     => Guru::aktif(),
            'kembali'  => $kembali,
        ]);
    }

    private function temukan(int $id): array
    {
        return Kelas::find($id) ?? throw new HttpException(404, 'Kelas tidak ditemukan.');
    }

    private function kembali(Request $request): string
    {
        $k = $request->string('kembali', 'kelas');
        return in_array($k, self::KEMBALI, true) ? $k : 'kelas';
    }

    private function arahKembali(string $kembali, array $semester): Response
    {
        return match ($kembali) {
            'wizard'   => redirect('/admin/semester/' . (int) $semester['id'] . '/wizard'),
            'kenaikan' => redirect('/admin/semester/' . (int) $semester['id'] . '/kenaikan'),
            default    => redirect('/admin/kelas', ['semester' => $semester['id']]),
        };
    }

    private function input(Request $request): array
    {
        $wali = $request->int('wali_kelas_id');
        return [
            'nama'          => $request->string('nama'),
            'tingkat'       => $request->int('tingkat'),
            'wali_kelas_id' => $wali > 0 ? $wali : null,
        ];
    }

    private function validasi(array $semester, array $data, ?int $kecualiId = null): array
    {
        $errors = [];
        $semesterId = (int) $semester['id'];
        if ($data['nama'] === '') {
            $errors['nama'] = 'Nama kelas wajib diisi.';
        } elseif (mb_strlen($data['nama']) > 30) {
            $errors['nama'] = 'Nama kelas maksimal 30 karakter.';
        } elseif (Kelas::namaDipakai($semesterId, $data['nama'], $kecualiId)) {
            $errors['nama'] = 'Nama kelas sudah ada di semester ini.';
        }
        if ($data['tingkat'] < 7 || $data['tingkat'] > 12) {
            $errors['tingkat'] = 'Pilih tingkat VII sampai XII.';
        }
        if ($data['wali_kelas_id'] !== null) {
            $guru = Guru::find($data['wali_kelas_id']);
            if ($guru === null || $guru['status'] !== 'aktif') {
                $errors['wali_kelas_id'] = 'Wali kelas harus guru yang aktif.';
            } elseif (($lain = Kelas::kelasWaliLain($semesterId, $data['wali_kelas_id'], $kecualiId)) !== null) {
                $errors['wali_kelas_id'] = $guru['nama'] . ' sudah menjadi wali kelas ' . $lain['nama'] . ' di semester ini.';
            }
        }
        return $errors;
    }
}
