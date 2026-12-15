<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Database;
use App\Core\HttpException;
use App\Core\Paginator;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Models\AuditLog;
use App\Models\Guru;
use App\Models\Mapel;
use App\Models\User;

/**
 * CRUD Data Guru. Menyimpan guru baru otomatis membuat akun login dengan
 * Password Default Guru dan wajib ganti password.
 */
final class GuruController extends AdminController
{
    public function index(Request $request): Response
    {
        $q = $request->string('q');
        $status = $request->string('status');
        $paginator = Paginator::dari($request, Guru::jumlah($q, $status));
        return $this->view('admin/guru/index', [
            'title'     => 'Data Guru',
            'guru'      => Guru::daftar($q, $status, $paginator->perPage, $paginator->offset()),
            'paginator' => $paginator,
            'q'         => $q,
            'status'    => $status,
        ]);
    }

    public function create(Request $request): Response
    {
        return $this->form(null);
    }

    public function store(Request $request): Response
    {
        $data = $this->input($request);
        $errors = self::validasi($data, null, null);
        $hash = User::hashDefault('guru');
        if ($hash === null) {
            $errors['_umum'] = 'Password Default Guru belum diatur. Atur di menu Pengaturan terlebih dahulu.';
        }
        if ($errors !== []) {
            return $this->backWithErrors('/admin/guru/tambah', $errors, $this->flashable($data));
        }

        $username = Database::transaction(function () use ($data, $hash) {
            $id = Guru::create($data);
            Guru::setMapel($id, $data['mapel_ids']);
            $username = $data['username'] !== '' ? $data['username'] : User::buatUsernameDariNama($data['nama']);
            $userId = User::buatAkun($username, 'guru', $id, null, (string) $hash);
            AuditLog::catat('tambah', 'guru', $id, null, $data + ['username' => $username]);
            AuditLog::catat('buat_akun', 'users', $userId, null, ['username' => $username, 'tipe' => 'guru']);
            return $username;
        });
        return $this->success('/admin/guru', sprintf(
            'Guru %s ditambahkan. Akun login: %s (password default guru, wajib ganti saat login pertama).',
            $data['nama'],
            $username
        ));
    }

    public function edit(Request $request, string $id): Response
    {
        return $this->form($this->temukan((int) $id));
    }

    public function update(Request $request, string $id): Response
    {
        $guru = $this->temukan((int) $id);
        $data = $this->input($request);
        $errors = self::validasi($data, (int) $id, $guru['user_id'] !== null ? (int) $guru['user_id'] : null);

        $terjadwal = array_diff(Guru::mapelTerjadwal((int) $id), $data['mapel_ids']);
        if ($terjadwal !== [] && !isset($errors['mapel_ids'])) {
            $nama = array_map(static fn ($m) => Mapel::find($m)['nama'] ?? '', $terjadwal);
            $errors['mapel_ids'] = 'Mapel ' . implode(', ', $nama) . ' masih dipakai di jadwal guru ini dan tidak bisa dilepas.';
        }
        if ($errors !== []) {
            return $this->backWithErrors('/admin/guru/' . (int) $id . '/ubah', $errors, $this->flashable($data));
        }

        Database::transaction(function () use ($id, $guru, $data) {
            Guru::update((int) $id, $data);
            Guru::setMapel((int) $id, $data['mapel_ids']);
            if ($guru['user_id'] !== null) {
                $username = $data['username'] !== '' ? $data['username'] : $guru['username'];
                if ($username !== $guru['username']) {
                    User::ubahUsername((int) $guru['user_id'], $username);
                }
            } else {
                $hash = User::hashDefault('guru');
                if ($hash !== null) {
                    $username = $data['username'] !== '' ? $data['username'] : User::buatUsernameDariNama($data['nama']);
                    User::buatAkun($username, 'guru', (int) $id, null, $hash);
                }
            }
            AuditLog::catat('ubah', 'guru', (int) $id, $guru, $data);
        });
        return $this->success('/admin/guru', 'Data guru ' . $data['nama'] . ' diperbarui.');
    }

    public function destroy(Request $request, string $id): Response
    {
        $guru = $this->temukan((int) $id);
        $alasan = Guru::alasanTidakBisaDihapus((int) $id);
        if ($alasan !== null) {
            Session::alert('danger', 'Tidak bisa menghapus ' . $guru['nama'] . ': ' . $alasan);
            return $this->redirect('/admin/guru');
        }
        Database::transaction(function () use ($id, $guru) {
            Guru::delete((int) $id);
            AuditLog::catat('hapus', 'guru', (int) $id, $guru, null);
        });
        return $this->success('/admin/guru', 'Guru ' . $guru['nama'] . ' dihapus.');
    }

    private function form(?array $guru): Response
    {
        return $this->view('admin/guru/form', [
            'title' => $guru === null ? 'Tambah Guru' : 'Ubah Guru',
            'guru'  => $guru,
            'mapel' => Mapel::all(),
        ]);
    }

    private function temukan(int $id): array
    {
        return Guru::find($id) ?? throw new HttpException(404, 'Guru tidak ditemukan.');
    }

    private function input(Request $request): array
    {
        $nip = preg_replace('/\s+/', '', $request->string('nip')) ?? '';
        $email = $request->string('email');
        $status = $request->string('status', 'aktif');
        return [
            'nama'      => $request->string('nama'),
            'nip'       => $nip === '' ? null : $nip,
            'email'     => $email === '' ? null : $email,
            'username'  => strtolower($request->string('username')),
            'status'    => in_array($status, ['aktif', 'nonaktif'], true) ? $status : 'aktif',
            'mapel_ids' => array_values(array_unique(array_map('intval', $request->array('mapel_ids')))),
        ];
    }

    private function flashable(array $data): array
    {
        return array_merge($data, ['mapel_ids' => array_map('strval', $data['mapel_ids'])]);
    }

    /**
     * Validasi data guru (dipakai juga oleh import CSV).
     *
     * @return array<string, string>
     */
    public static function validasi(array $data, ?int $kecualiGuruId, ?int $kecualiUserId): array
    {
        $errors = [];
        if ($data['nama'] === '') {
            $errors['nama'] = 'Nama wajib diisi.';
        } elseif (mb_strlen($data['nama']) > 100) {
            $errors['nama'] = 'Nama maksimal 100 karakter.';
        }
        if ($data['nip'] !== null) {
            if (!preg_match('/^[0-9]{18}$/', $data['nip'])) {
                $errors['nip'] = 'NIP harus 18 digit angka (kosongkan untuk guru honorer).';
            } elseif (Guru::nipDipakai($data['nip'], $kecualiGuruId)) {
                $errors['nip'] = 'NIP sudah dipakai guru lain.';
            }
        }
        if ($data['email'] !== null && (!filter_var($data['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($data['email']) > 100)) {
            $errors['email'] = 'Format email tidak valid.';
        }
        if ($data['username'] !== '') {
            if (!preg_match(User::POLA_USERNAME, $data['username'])) {
                $errors['username'] = 'Username 3-50 karakter: huruf kecil, angka, titik, atau garis bawah, dan wajib mengandung minimal 1 huruf.';
            } elseif (User::usernameDipakai($data['username'], $kecualiUserId)) {
                $errors['username'] = 'Username sudah dipakai akun lain.';
            }
        }
        $jumlahMapel = count($data['mapel_ids']);
        if ($jumlahMapel === 0) {
            $errors['mapel_ids'] = 'Pilih minimal 1 mata pelajaran yang diampu.';
        } elseif ($jumlahMapel > Guru::MAKS_MAPEL) {
            $errors['mapel_ids'] = 'Seorang guru maksimal mengampu ' . Guru::MAKS_MAPEL . ' mata pelajaran.';
        } else {
            foreach ($data['mapel_ids'] as $m) {
                if (Mapel::find($m) === null) {
                    $errors['mapel_ids'] = 'Mata pelajaran tidak ditemukan.';
                    break;
                }
            }
        }
        return $errors;
    }
}
