<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Database;
use App\Core\Gate;
use App\Core\HttpException;
use App\Core\Paginator;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Models\AnggotaKelas;
use App\Models\AuditLog;
use App\Models\Kelas;
use App\Models\Semester;
use App\Models\Siswa;

/**
 * CRUD Data Siswa. Kelas diatur per semester (bawaan semester aktif; semester draft
 * juga bisa diatur untuk persiapan semester baru; semester arsip hanya baca).
 */
final class SiswaController extends AdminController
{
    public function index(Request $request): Response
    {
        $semester = $this->semesterDipilih($request);
        if ($semester === null) {
            return $this->belumAdaSemester('Data Siswa');
        }
        $filter = [
            'q'           => $request->string('q'),
            'kelas_id'    => $request->int('kelas'),
            'tanpa_kelas' => $request->string('kelas') === 'tanpa',
            'tanpa_nis'   => $request->string('tanpa_nis') === '1',
            'status'      => $request->string('status'),
        ];
        $semesterId = (int) $semester['id'];
        $paginator = Paginator::dari($request, Siswa::jumlah($semesterId, $filter), 25);
        return $this->view('admin/siswa/index', [
            'title'     => 'Data Siswa',
            'semester'  => $semester,
            'semesters' => Semester::all(),
            'kelas'     => Kelas::bySemester($semesterId),
            'siswa'     => Siswa::daftar($semesterId, $filter, $paginator->perPage, $paginator->offset()),
            'paginator' => $paginator,
            'filter'    => $filter,
            'query'     => array_filter([
                'semester'  => $semesterId,
                'q'         => $filter['q'],
                'kelas'     => $request->string('kelas'),
                'tanpa_nis' => $filter['tanpa_nis'] ? '1' : '',
                'status'    => $filter['status'],
            ]),
        ]);
    }

    public function create(Request $request): Response
    {
        $semester = $this->semesterDipilih($request);
        if ($semester === null) {
            return $this->belumAdaSemester('Tambah Siswa');
        }
        return $this->form(null, $semester);
    }

    public function store(Request $request): Response
    {
        $semester = $this->semesterAtau404($request->int('semester'));
        $data = $this->input($request);
        $kelasId = $this->kelasDipilih($request, $semester, $errors);
        $errors += Siswa::validasi($data);
        $kembali = url('/admin/siswa/tambah', ['semester' => $semester['id']]);
        if ($errors !== []) {
            Session::flash('_errors', $errors);
            Session::flashInput($data + ['kelas_id' => (string) $kelasId]);
            return Response::redirect($kembali);
        }
        $id = Database::transaction(function () use ($data, $semester, $kelasId) {
            $id = Siswa::create($data);
            if ($kelasId !== null) {
                AnggotaKelas::tetapkan((int) $semester['id'], $id, $kelasId);
            }
            AuditLog::catat('tambah', 'siswa', $id, null, $data + ['kelas_id' => $kelasId, 'semester_id' => (int) $semester['id']]);
            return $id;
        });
        Session::alert('success', 'Siswa ' . $data['nama'] . ' ditambahkan.');
        return redirect('/admin/siswa', ['semester' => $semester['id']]);
    }

    public function edit(Request $request, string $id): Response
    {
        $semester = $this->semesterDipilih($request);
        if ($semester === null) {
            return $this->belumAdaSemester('Ubah Siswa');
        }
        return $this->form($this->temukan((int) $id), $semester);
    }

    public function update(Request $request, string $id): Response
    {
        $siswa = $this->temukan((int) $id);
        $semester = $this->semesterAtau404($request->int('semester'));
        $data = $this->input($request);
        $errors = [];
        $kelasId = $this->kelasDipilih($request, $semester, $errors);
        $errors += Siswa::validasi($data, (int) $id);
        if ($errors !== []) {
            Session::flash('_errors', $errors);
            Session::flashInput($data + ['kelas_id' => (string) $kelasId]);
            return Response::redirect(url('/admin/siswa/' . (int) $id . '/ubah', ['semester' => $semester['id']]));
        }
        $kelasLama = AnggotaKelas::kelasSiswa((int) $semester['id'], (int) $id);
        Database::transaction(function () use ($id, $siswa, $data, $semester, $kelasId, $kelasLama) {
            Siswa::update((int) $id, $data);
            if ($semester['status'] !== 'arsip') {
                AnggotaKelas::tetapkan((int) $semester['id'], (int) $id, $kelasId);
            }
            AuditLog::catat('ubah', 'siswa', (int) $id, $siswa + ['kelas_id' => $kelasLama['kelas_id'] ?? null], $data + ['kelas_id' => $kelasId, 'semester_id' => (int) $semester['id']]);
        });
        Session::alert('success', 'Data siswa ' . $data['nama'] . ' diperbarui.');
        return redirect('/admin/siswa', ['semester' => $semester['id']]);
    }

    public function destroy(Request $request, string $id): Response
    {
        $siswa = $this->temukan((int) $id);
        $alasan = Siswa::alasanTidakBisaDihapus((int) $id);
        $kembali = ['semester' => $request->int('semester') ?: null];
        if ($alasan !== null) {
            Session::alert('danger', 'Tidak bisa menghapus ' . $siswa['nama'] . ': ' . $alasan);
            return redirect('/admin/siswa', $kembali);
        }
        Database::transaction(function () use ($id, $siswa) {
            Siswa::delete((int) $id);
            AuditLog::catat('hapus', 'siswa', (int) $id, $siswa, null);
        });
        Session::alert('success', 'Siswa ' . $siswa['nama'] . ' dihapus.');
        return redirect('/admin/siswa', $kembali);
    }

    private function form(?array $siswa, array $semester): Response
    {
        $kelasSekarang = $siswa !== null ? AnggotaKelas::kelasSiswa((int) $semester['id'], (int) $siswa['id']) : null;
        return $this->view('admin/siswa/form', [
            'title'         => $siswa === null ? 'Tambah Siswa' : 'Ubah Siswa',
            'siswa'         => $siswa,
            'semester'      => $semester,
            'kelas'         => Kelas::bySemester((int) $semester['id']),
            'kelasSekarang' => $kelasSekarang,
        ]);
    }

    private function temukan(int $id): array
    {
        return Siswa::find($id) ?? throw new HttpException(404, 'Siswa tidak ditemukan.');
    }

    private function input(Request $request): array
    {
        $nis = preg_replace('/\s+/', '', $request->string('nis')) ?? '';
        $status = $request->string('status', 'aktif');
        return [
            'nama'          => $request->string('nama'),
            'jenis_kelamin' => strtoupper($request->string('jenis_kelamin')),
            'nis'           => $nis === '' ? null : $nis,
            'nisn'          => preg_replace('/\s+/', '', $request->string('nisn')) ?? '',
            'status'        => $status,
        ];
    }

    /**
     * Kelas dari form; harus kelas di semester yang sama dan semester tidak arsip.
     */
    private function kelasDipilih(Request $request, array $semester, ?array &$errors): ?int
    {
        $errors ??= [];
        $kelasId = $request->int('kelas_id');
        if ($kelasId === 0) {
            return null;
        }
        if (!Gate::semesterDapatDiubah((int) $semester['id'])) {
            $errors['kelas_id'] = 'Kelas di semester arsip tidak dapat diubah.';
            return null;
        }
        $kelas = Kelas::find($kelasId);
        if ($kelas === null || (int) $kelas['semester_id'] !== (int) $semester['id']) {
            $errors['kelas_id'] = 'Kelas tidak ditemukan di semester ini.';
            return null;
        }
        return $kelasId;
    }
}
