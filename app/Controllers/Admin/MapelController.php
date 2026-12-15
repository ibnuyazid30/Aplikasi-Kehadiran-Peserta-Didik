<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Database;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Models\AuditLog;
use App\Models\Mapel;

/**
 * CRUD Mata Pelajaran.
 */
final class MapelController extends AdminController
{
    public function index(Request $request): Response
    {
        return $this->view('admin/mapel/index', ['title' => 'Data Mata Pelajaran', 'mapel' => Mapel::all()]);
    }

    public function create(Request $request): Response
    {
        return $this->view('admin/mapel/form', ['title' => 'Tambah Mata Pelajaran', 'mapel' => null]);
    }

    public function store(Request $request): Response
    {
        $data = $this->input($request);
        $errors = $this->validasi($data);
        if ($errors !== []) {
            return $this->backWithErrors('/admin/mapel/tambah', $errors, $data);
        }
        $id = Mapel::create($data['kode'], $data['nama']);
        AuditLog::catat('tambah', 'mapel', $id, null, $data);
        return $this->success('/admin/mapel', 'Mata pelajaran ' . $data['nama'] . ' ditambahkan.');
    }

    public function edit(Request $request, string $id): Response
    {
        return $this->view('admin/mapel/form', ['title' => 'Ubah Mata Pelajaran', 'mapel' => $this->temukan((int) $id)]);
    }

    public function update(Request $request, string $id): Response
    {
        $mapel = $this->temukan((int) $id);
        $data = $this->input($request);
        $errors = $this->validasi($data, (int) $id);
        if ($errors !== []) {
            return $this->backWithErrors('/admin/mapel/' . (int) $id . '/ubah', $errors, $data);
        }
        Mapel::update((int) $id, $data['kode'], $data['nama']);
        AuditLog::catat('ubah', 'mapel', (int) $id, $mapel, $data);
        return $this->success('/admin/mapel', 'Mata pelajaran diperbarui.');
    }

    public function destroy(Request $request, string $id): Response
    {
        $mapel = $this->temukan((int) $id);
        $alasan = Mapel::alasanTidakBisaDihapus((int) $id);
        if ($alasan !== null) {
            Session::alert('danger', 'Tidak bisa menghapus ' . $mapel['nama'] . ': ' . $alasan);
            return $this->redirect('/admin/mapel');
        }
        Database::transaction(function () use ($id, $mapel) {
            Mapel::delete((int) $id);
            AuditLog::catat('hapus', 'mapel', (int) $id, $mapel, null);
        });
        return $this->success('/admin/mapel', 'Mata pelajaran ' . $mapel['nama'] . ' dihapus.');
    }

    private function temukan(int $id): array
    {
        return Mapel::find($id) ?? throw new HttpException(404, 'Mata pelajaran tidak ditemukan.');
    }

    private function input(Request $request): array
    {
        return [
            'kode' => strtoupper($request->string('kode')),
            'nama' => $request->string('nama'),
        ];
    }

    /**
     * Dipakai juga oleh import CSV.
     *
     * @return array<string, string>
     */
    public static function validasi(array $data, ?int $kecualiId = null): array
    {
        $errors = [];
        if ($data['kode'] === '') {
            $errors['kode'] = 'Kode wajib diisi.';
        } elseif (!preg_match('/^[A-Z0-9._-]{1,20}$/', $data['kode'])) {
            $errors['kode'] = 'Kode hanya huruf, angka, titik, strip, garis bawah (maks. 20).';
        } elseif (Mapel::kodeDipakai($data['kode'], $kecualiId)) {
            $errors['kode'] = 'Kode sudah dipakai mata pelajaran lain.';
        }
        if ($data['nama'] === '') {
            $errors['nama'] = 'Nama wajib diisi.';
        } elseif (mb_strlen($data['nama']) > 100) {
            $errors['nama'] = 'Nama maksimal 100 karakter.';
        }
        return $errors;
    }
}
