<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Models\AnggotaKelas;
use App\Models\AuditLog;
use App\Models\Semester;
use App\Models\SekretarisKelas;
use App\Models\Siswa;
use App\Models\User;
use App\Services\StatistikService;
use RuntimeException;

/**
 * Modul Wali Kelas (bagian 8): data siswa kelas yang diampu & Sekretaris Kelas.
 * Wali Kelas boleh menambah siswa baru ke kelasnya dan mengubah status siswa (Aktif / Pindah / Keluar).
 * Pemindahan kelas, status Lulus, dan penghapusan siswa tetap hanya oleh Admin.
 * Admin juga boleh membuka halaman ini (middleware akses:wali_kelas).
 */
final class WaliKelasController extends KehadiranBaseController
{
    public const MAKS_SEKRETARIS = 2;

    /** Status yang boleh dipilih Wali Kelas (Lulus hanya lewat wizard kenaikan kelas Admin). */
    public const STATUS_WALI = ['aktif', 'pindah', 'keluar'];

    // -----------------------------------------------------------------
    // Data siswa
    // -----------------------------------------------------------------

    public function siswa(Request $request, string $kelas): Response
    {
        $kelas = $this->kelasAtau404((int) $kelas);
        return $this->view('wali/siswa', [
            'title'    => 'Siswa ' . $kelas['nama'],
            'kelas'    => $kelas,
            'semester' => Semester::find((int) $kelas['semester_id']),
            'siswa'    => $this->anggota((int) $kelas['id']),
        ]);
    }

    /**
     * Riwayat ketidakhadiran satu siswa kelas ini (hanya baca), dibuka dari "Siswa Perlu Perhatian" di Beranda.
     */
    public function riwayatSiswa(Request $request, string $kelas, string $id): Response
    {
        $kelas = $this->kelasAtau404((int) $kelas);
        $siswa = $this->siswaKelas($kelas, (int) $id);
        $f = StatistikService::filter((int) $kelas['semester_id'], $request->string('dari'), $request->string('sampai'), 0, 0);
        if ($f === null || (int) $f['semester']['id'] !== (int) $kelas['semester_id']) {
            throw new HttpException(404, 'Semester kelas ini belum berjalan.');
        }
        return $this->view('admin/statistik/siswa', [
            'title'   => 'Riwayat ' . $siswa['nama'],
            'siswa'   => $siswa,
            'f'       => $f,
            'riwayat' => StatistikService::riwayatSiswa((int) $siswa['id'], $f),
            'kelas'   => ['kelas_nama' => $kelas['nama']],
            'kembali' => ['Kembali ke Beranda', url('/')],
        ]);
    }

    public function editSiswa(Request $request, string $kelas, string $id): Response
    {
        $kelas = $this->kelasAtau404((int) $kelas);
        $siswa = $this->siswaKelas($kelas, (int) $id);
        return $this->view('wali/siswa_form', [
            'title'    => 'Ubah Data Siswa',
            'kelas'    => $kelas,
            'siswa'    => $siswa,
            'akun'     => User::untukSiswa((int) $siswa['id']),
        ]);
    }

    public function tambahSiswa(Request $request, string $kelas): Response
    {
        $kelas = $this->kelasAtau404((int) $kelas);
        return $this->view('wali/siswa_form', [
            'title' => 'Tambah Siswa',
            'kelas' => $kelas,
            'siswa' => null,
            'akun'  => null,
        ]);
    }

    /**
     * Siswa baru (status Aktif) langsung menjadi anggota kelas ini; nomor absen dihitung ulang.
     */
    public function simpanSiswa(Request $request, string $kelas): Response
    {
        $kelas = $this->kelasAtau404((int) $kelas);
        $data = $this->inputSiswa($request) + ['status' => 'aktif'];
        $errors = $this->validasiSiswa($data, null, (int) $kelas['semester_id']);
        if ($errors !== []) {
            return $this->backWithErrors('/kelas/' . (int) $kelas['id'] . '/siswa/tambah', $errors, $request->allPost());
        }
        Database::transaction(function () use ($data, $kelas) {
            $id = Siswa::create($data);
            AnggotaKelas::tetapkan((int) $kelas['semester_id'], $id, (int) $kelas['id']);
            AuditLog::catat('tambah', 'siswa', $id, null, $data + ['oleh' => 'wali_kelas', 'kelas_id' => (int) $kelas['id']]);
        });
        return $this->success('/kelas/' . (int) $kelas['id'] . '/siswa', 'Siswa ' . $data['nama'] . ' ditambahkan ke kelas ' . $kelas['nama'] . '.');
    }

    /**
     * Wali kelas mengubah nama, JK, NIS, NISN, dan status (Aktif / Pindah / Keluar). Kelas tetap.
     * Siswa yang menjadi Pindah/Keluar dilepas dari jabatan sekretaris (akunnya dinonaktifkan).
     * Dicatat di audit log.
     */
    public function updateSiswa(Request $request, string $kelas, string $id): Response
    {
        $kelas = $this->kelasAtau404((int) $kelas);
        $siswa = $this->siswaKelas($kelas, (int) $id);
        $status = $request->string('status', $siswa['status']);
        if ($siswa['status'] === 'lulus') {
            $status = 'lulus'; // Lulus hanya diubah Admin
        }
        $data = $this->inputSiswa($request) + ['status' => $status];
        $path = '/kelas/' . (int) $kelas['id'] . '/siswa/' . (int) $siswa['id'] . '/ubah';
        $errors = $this->validasiSiswa($data, (int) $siswa['id'], (int) $kelas['semester_id']);
        if ($siswa['status'] !== 'lulus' && !in_array($status, self::STATUS_WALI, true)) {
            $errors['status'] = 'Status harus Aktif, Pindah, atau Keluar.';
        }
        if ($errors !== []) {
            return $this->backWithErrors($path, $errors, $request->allPost());
        }
        $akunLama = User::untukSiswa((int) $siswa['id']);
        $jadiNonaktif = $siswa['status'] === 'aktif' && $status !== 'aktif';
        $sekretarisDilepas = $jadiNonaktif && Database::value(
            'SELECT 1 FROM sekretaris_kelas WHERE kelas_id = :k AND siswa_id = :s',
            ['k' => (int) $kelas['id'], 's' => (int) $siswa['id']]
        ) !== null;
        Database::transaction(function () use ($siswa, $data, $kelas, $sekretarisDilepas) {
            Siswa::update((int) $siswa['id'], $data);
            if ($sekretarisDilepas) {
                SekretarisKelas::hapusSiswaDariKelas((int) $kelas['id'], (int) $siswa['id']);
            }
            $lama = array_intersect_key($siswa, array_flip(['nama', 'jenis_kelamin', 'nis', 'nisn', 'status']));
            $baru = array_intersect_key($data, $lama);
            AuditLog::catat('ubah', 'siswa', (int) $siswa['id'], $lama, $baru + [
                'oleh'               => 'wali_kelas',
                'kelas_id'           => (int) $kelas['id'],
                'sekretaris_dilepas' => $sekretarisDilepas,
            ]);
        });
        $pesan = 'Data ' . $data['nama'] . ' disimpan.';
        if ($status !== $siswa['status']) {
            $pesan .= ' Status: ' . label_status_siswa($status) . '.';
        }
        if ($sekretarisDilepas) {
            $pesan .= ' Jabatan sekretarisnya dilepas dan akunnya dinonaktifkan.';
        }
        $akunBaru = User::untukSiswa((int) $siswa['id']);
        if (!$sekretarisDilepas && $akunLama !== null && $akunBaru !== null && $akunLama['username'] !== $akunBaru['username']) {
            $pesan .= ' Username akun sekretaris diperbarui menjadi ' . $akunBaru['username'] . '.';
        }
        return $this->success('/kelas/' . (int) $kelas['id'] . '/siswa', $pesan);
    }

    /**
     * @return array{nama:string, jenis_kelamin:string, nis:?string, nisn:string}
     */
    private function inputSiswa(Request $request): array
    {
        $nis = preg_replace('/\s+/', '', $request->string('nis')) ?? '';
        return [
            'nama'          => $request->string('nama'),
            'jenis_kelamin' => strtoupper($request->string('jenis_kelamin')),
            'nis'           => $nis === '' ? null : $nis,
            'nisn'          => preg_replace('/\s+/', '', $request->string('nisn')) ?? '',
        ];
    }

    /**
     * Validasi seperti Admin; pesan NIS/NISN ganda menyebut pemiliknya dan kelasnya agar Wali Kelas
     * tahu harus menghubungi Admin (pemindahan antarkelas hanya oleh Admin).
     */
    private function validasiSiswa(array $data, ?int $kecualiId, int $semesterId): array
    {
        $errors = Siswa::validasi($data, $kecualiId);
        foreach (['nis' => 'NIS', 'nisn' => 'NISN'] as $kolom => $label) {
            if (($errors[$kolom] ?? '') !== $label . ' sudah dipakai siswa lain.' || $data[$kolom] === null) {
                continue;
            }
            $lain = Database::fetch(
                "SELECT s.nama, s.status, k.nama AS kelas
                   FROM siswa s
                   LEFT JOIN anggota_kelas a ON a.siswa_id = s.id AND a.semester_id = :sm
                   LEFT JOIN kelas k ON k.id = a.kelas_id
                  WHERE s.$kolom = :v AND s.id <> :id LIMIT 1",
                ['sm' => $semesterId, 'v' => $data[$kolom], 'id' => $kecualiId ?? 0]
            );
            if ($lain !== null) {
                $errors[$kolom] = sprintf(
                    '%s sudah dipakai %s (%s, status %s). Untuk memindahkan siswa ke kelas ini, hubungi Admin.',
                    $label,
                    $lain['nama'],
                    $lain['kelas'] !== null ? 'kelas ' . $lain['kelas'] : 'belum masuk kelas di semester ini',
                    label_status_siswa($lain['status'])
                );
            }
        }
        return $errors;
    }

    // -----------------------------------------------------------------
    // Sekretaris kelas
    // -----------------------------------------------------------------

    public function sekretaris(Request $request, string $kelas): Response
    {
        $kelas = $this->kelasAtau404((int) $kelas);
        $sekretaris = $this->daftarSekretaris((int) $kelas['id']);
        $idSekretaris = array_map(static fn ($s) => (int) $s['siswa_id'], $sekretaris);
        $kandidat = array_values(array_filter(
            $this->anggota((int) $kelas['id']),
            static fn ($s) => $s['status'] === 'aktif' && !in_array((int) $s['id'], $idSekretaris, true)
        ));
        return $this->view('wali/sekretaris', [
            'title'         => 'Sekretaris ' . $kelas['nama'],
            'kelas'         => $kelas,
            'semester'      => Semester::find((int) $kelas['semester_id']),
            'sekretaris'    => $sekretaris,
            'kandidat'      => $kandidat,
            'maks'          => self::MAKS_SEKRETARIS,
            'adaDefault'    => User::hashDefault('siswa') !== null,
        ]);
    }

    /**
     * "Jadikan Sekretaris & Generate Akun".
     */
    public function angkat(Request $request, string $kelas): Response
    {
        $kelas = $this->kelasAtau404((int) $kelas);
        $path = '/kelas/' . (int) $kelas['id'] . '/sekretaris';
        $this->pastikanSemesterAktif($kelas);
        $hash = User::hashDefault('siswa');
        if ($hash === null) {
            Session::alert('danger', 'Password Default Sekretaris belum diatur Admin di menu Pengaturan.');
            return redirect($path);
        }
        $siswaId = $request->int('siswa_id');
        try {
            $hasil = Database::transaction(function () use ($kelas, $siswaId, $hash) {
                $siswa = Database::fetch(
                    "SELECT s.* FROM anggota_kelas a JOIN siswa s ON s.id = a.siswa_id
                      WHERE a.kelas_id = :k AND a.siswa_id = :s AND s.status = 'aktif'",
                    ['k' => (int) $kelas['id'], 's' => $siswaId]
                );
                if ($siswa === null) {
                    throw new RuntimeException('Pilih siswa aktif dari kelas ini.');
                }
                $jumlah = (int) Database::value('SELECT COUNT(*) FROM sekretaris_kelas WHERE kelas_id = :k FOR UPDATE', ['k' => (int) $kelas['id']]);
                if ($jumlah >= self::MAKS_SEKRETARIS) {
                    throw new RuntimeException('Sekretaris kelas maksimal ' . self::MAKS_SEKRETARIS . ' siswa. Lepas salah satu sekretaris terlebih dahulu.');
                }
                if (Database::value('SELECT 1 FROM sekretaris_kelas WHERE kelas_id = :k AND siswa_id = :s', ['k' => (int) $kelas['id'], 's' => $siswaId]) !== null) {
                    throw new RuntimeException($siswa['nama'] . ' sudah menjadi sekretaris.');
                }
                $username = User::usernameSiswa($siswa);
                $akun = User::untukSiswa($siswaId);
                if (User::usernameDipakai($username, $akun !== null ? (int) $akun['id'] : null)) {
                    throw new RuntimeException('Username ' . $username . ' sudah dipakai akun lain. Periksa NIS/NISN siswa.');
                }
                if ($akun !== null) {
                    if ($akun['username'] !== $username) {
                        User::ubahUsername((int) $akun['id'], $username);
                    }
                    User::resetKeDefault((int) $akun['id'], $hash);
                    User::setAktif((int) $akun['id'], true);
                    $userId = (int) $akun['id'];
                    $baru = false;
                } else {
                    $userId = User::buatAkun($username, 'siswa', null, $siswaId, $hash);
                    $baru = true;
                }
                Database::insert(
                    'INSERT INTO sekretaris_kelas (kelas_id, siswa_id, user_id) VALUES (:k, :s, :u)',
                    ['k' => (int) $kelas['id'], 's' => $siswaId, 'u' => $userId]
                );
                AuditLog::catat('angkat_sekretaris', 'sekretaris_kelas', (int) $kelas['id'], null, [
                    'kelas_id' => (int) $kelas['id'], 'siswa_id' => $siswaId, 'user_id' => $userId,
                    'username' => $username, 'akun_baru' => $baru,
                ]);
                return ['nama' => $siswa['nama'], 'username' => $username, 'pakaiNisn' => trim((string) $siswa['nis']) === '', 'baru' => $baru];
            });
        } catch (RuntimeException $e) {
            Session::alert('danger', $e->getMessage());
            return redirect($path);
        }
        Session::alert('success', sprintf(
            '%s menjadi sekretaris. %s dengan username %s dan Password Default Sekretaris (wajib ganti saat login pertama).',
            $hasil['nama'],
            $hasil['baru'] ? 'Akun dibuat' : 'Akun lama diaktifkan kembali dan password di-reset',
            $hasil['username']
        ));
        if ($hasil['pakaiNisn']) {
            Session::alert('warning', $hasil['nama'] . ' belum punya NIS, sehingga username memakai NISN. Username otomatis berubah ke NIS bila NIS diisi.');
        }
        return redirect($path);
    }

    /**
     * Melepas sekretaris; akunnya otomatis dinonaktifkan.
     */
    public function lepas(Request $request, string $kelas, string $siswa): Response
    {
        $kelas = $this->kelasAtau404((int) $kelas);
        $this->pastikanSemesterAktif($kelas);
        $data = $this->sekretarisAtau404((int) $kelas['id'], (int) $siswa);
        Database::transaction(function () use ($kelas, $data) {
            SekretarisKelas::hapusSiswaDariKelas((int) $kelas['id'], (int) $data['siswa_id']);
            AuditLog::catat('lepas_sekretaris', 'sekretaris_kelas', (int) $kelas['id'], [
                'kelas_id' => (int) $kelas['id'], 'siswa_id' => (int) $data['siswa_id'], 'user_id' => (int) $data['user_id'],
            ], null);
        });
        return $this->success('/kelas/' . (int) $kelas['id'] . '/sekretaris', $data['nama'] . ' tidak lagi menjadi sekretaris. Akunnya dinonaktifkan.');
    }

    public function resetPassword(Request $request, string $kelas, string $siswa): Response
    {
        $kelas = $this->kelasAtau404((int) $kelas);
        $this->pastikanSemesterAktif($kelas);
        $data = $this->sekretarisAtau404((int) $kelas['id'], (int) $siswa);
        $hash = User::hashDefault('siswa');
        if ($hash === null) {
            Session::alert('danger', 'Password Default Sekretaris belum diatur Admin di menu Pengaturan.');
            return redirect('/kelas/' . (int) $kelas['id'] . '/sekretaris');
        }
        Database::transaction(function () use ($data, $hash) {
            User::resetKeDefault((int) $data['user_id'], $hash);
            User::setAktif((int) $data['user_id'], true);
            AuditLog::catat('reset_password', 'users', (int) $data['user_id'], null, ['oleh' => 'wali_kelas']);
        });
        return $this->success('/kelas/' . (int) $kelas['id'] . '/sekretaris', 'Password ' . $data['nama'] . ' di-reset ke Password Default Sekretaris.');
    }

    // -----------------------------------------------------------------

    private function anggota(int $kelasId): array
    {
        return Database::fetchAll(
            'SELECT s.*, a.no_absen, u.username,
                    (SELECT 1 FROM sekretaris_kelas sk WHERE sk.kelas_id = a.kelas_id AND sk.siswa_id = s.id) AS sekretaris
               FROM anggota_kelas a
               JOIN siswa s ON s.id = a.siswa_id
               LEFT JOIN users u ON u.siswa_id = s.id
              WHERE a.kelas_id = :k
              ORDER BY a.no_absen, s.nama',
            ['k' => $kelasId]
        );
    }

    private function siswaKelas(array $kelas, int $siswaId): array
    {
        return Database::fetch(
            'SELECT s.* FROM anggota_kelas a JOIN siswa s ON s.id = a.siswa_id WHERE a.kelas_id = :k AND s.id = :s',
            ['k' => (int) $kelas['id'], 's' => $siswaId]
        ) ?? throw new HttpException(404, 'Siswa tidak ditemukan di kelas ini.');
    }

    private function daftarSekretaris(int $kelasId): array
    {
        return Database::fetchAll(
            'SELECT sk.siswa_id, sk.user_id, s.nama, s.nis, s.nisn, a.no_absen,
                    u.username, u.aktif, u.wajib_ganti_password, u.last_login_at
               FROM sekretaris_kelas sk
               JOIN siswa s ON s.id = sk.siswa_id
               JOIN users u ON u.id = sk.user_id
               LEFT JOIN anggota_kelas a ON a.kelas_id = sk.kelas_id AND a.siswa_id = sk.siswa_id
              WHERE sk.kelas_id = :k
              ORDER BY a.no_absen, s.nama',
            ['k' => $kelasId]
        );
    }

    private function sekretarisAtau404(int $kelasId, int $siswaId): array
    {
        foreach ($this->daftarSekretaris($kelasId) as $s) {
            if ((int) $s['siswa_id'] === $siswaId) {
                return $s;
            }
        }
        throw new HttpException(404, 'Sekretaris tidak ditemukan.');
    }

    /**
     * Sekretaris hanya dikelola untuk kelas semester aktif.
     */
    private function pastikanSemesterAktif(array $kelas): void
    {
        if ((Semester::find((int) $kelas['semester_id'])['status'] ?? '') !== 'aktif') {
            throw new HttpException(403, 'Sekretaris hanya bisa dikelola untuk kelas di semester aktif.');
        }
    }
}
