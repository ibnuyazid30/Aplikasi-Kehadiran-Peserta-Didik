<?php

/**
 * Daftar route aplikasi.
 *
 * @var \App\Core\Router $router
 */

declare(strict_types=1);

use App\Controllers\Admin\AkunController;
use App\Controllers\Admin\BackupController;
use App\Controllers\Admin\CetakController;
use App\Controllers\Admin\GuruController;
use App\Controllers\Admin\HariLiburController;
use App\Controllers\Admin\ImportController;
use App\Controllers\Admin\JadwalController;
use App\Controllers\Admin\JamPelajaranController;
use App\Controllers\Admin\KelasController;
use App\Controllers\Admin\KenaikanController;
use App\Controllers\Admin\KoreksiController;
use App\Controllers\Admin\MapelController;
use App\Controllers\Admin\PengaturanController;
use App\Controllers\Admin\SemesterController;
use App\Controllers\Admin\SiswaController;
use App\Controllers\Admin\StatistikController;
use App\Controllers\AuthController;
use App\Controllers\DashboardController;
use App\Controllers\GuruMapelController;
use App\Controllers\JadwalGuruController;
use App\Controllers\KehadiranKelasController;
use App\Controllers\PasswordController;
use App\Controllers\RekapController;
use App\Controllers\SekretarisController;
use App\Controllers\WaliKelasController;

// ---------------------------------------------------------------------
// Tamu
// ---------------------------------------------------------------------
$router->group(['middleware' => ['guest']], function ($r) {
    $r->get('/login', [AuthController::class, 'showLogin']);
    $r->post('/login', [AuthController::class, 'login']);
});

// ---------------------------------------------------------------------
// Semua pengguna yang sudah login
// ('auth' juga memaksa ke halaman Ganti Password bila wajib_ganti_password = 1)
// ---------------------------------------------------------------------
$router->group(['middleware' => ['auth']], function ($r) {
    $r->post('/logout', [AuthController::class, 'logout']);
    $r->get('/ganti-password', [PasswordController::class, 'edit']);
    $r->post('/ganti-password', [PasswordController::class, 'update']);

    $r->get('/', [DashboardController::class, 'index']);
});

// ---------------------------------------------------------------------
// Publik: logo sekolah (dipakai di halaman login, kop, dan pengaturan)
// ---------------------------------------------------------------------
$router->get('/logo', [PengaturanController::class, 'logo']);

// ---------------------------------------------------------------------
// Admin
// 'bukan_arsip' menolak aksi tulis bila {semester}/{kelas} milik semester arsip.
// ---------------------------------------------------------------------
$router->group(['prefix' => '/admin', 'middleware' => ['auth', 'role:admin']], function ($r) {
    // Mata pelajaran
    $r->get('/mapel', [MapelController::class, 'index']);
    $r->get('/mapel/tambah', [MapelController::class, 'create']);
    $r->post('/mapel', [MapelController::class, 'store']);
    $r->get('/mapel/{id:\d+}/ubah', [MapelController::class, 'edit']);
    $r->post('/mapel/{id:\d+}', [MapelController::class, 'update']);
    $r->post('/mapel/{id:\d+}/hapus', [MapelController::class, 'destroy']);

    // Guru
    $r->get('/guru', [GuruController::class, 'index']);
    $r->get('/guru/tambah', [GuruController::class, 'create']);
    $r->post('/guru', [GuruController::class, 'store']);
    $r->get('/guru/{id:\d+}/ubah', [GuruController::class, 'edit']);
    $r->post('/guru/{id:\d+}', [GuruController::class, 'update']);
    $r->post('/guru/{id:\d+}/hapus', [GuruController::class, 'destroy']);

    // Siswa (semester lewat ?semester= / field semester; arsip dicek di controller)
    $r->get('/siswa', [SiswaController::class, 'index']);
    $r->get('/siswa/tambah', [SiswaController::class, 'create']);
    $r->post('/siswa', [SiswaController::class, 'store']);
    $r->get('/siswa/{id:\d+}/ubah', [SiswaController::class, 'edit']);
    $r->post('/siswa/{id:\d+}', [SiswaController::class, 'update']);
    $r->post('/siswa/{id:\d+}/hapus', [SiswaController::class, 'destroy']);

    // Import CSV (guru, siswa, mapel)
    $r->get('/import', [ImportController::class, 'index']);
    $r->post('/import/{jenis:guru|siswa|mapel|kelas}', [ImportController::class, 'upload']);
    $r->get('/import/pratinjau/{token:[a-f0-9]+}', [ImportController::class, 'pratinjau']);
    $r->post('/import/pratinjau/{token:[a-f0-9]+}/proses', [ImportController::class, 'proses']);
    $r->post('/import/pratinjau/{token:[a-f0-9]+}/batal', [ImportController::class, 'batal']);
    $r->get('/import/hasil/{id:\d+}', [ImportController::class, 'hasil']);
    $r->get('/import/hasil/{id:\d+}/gagal', [ImportController::class, 'unduhGagal']);

    // Kelas per semester
    $r->get('/kelas', [KelasController::class, 'index']);
    $r->get('/semester/{semester:\d+}/kelas/tambah', [KelasController::class, 'create'], ['bukan_arsip']);
    $r->post('/semester/{semester:\d+}/kelas', [KelasController::class, 'store'], ['bukan_arsip']);
    $r->get('/kelas/{kelas:\d+}/ubah', [KelasController::class, 'edit'], ['bukan_arsip']);
    $r->post('/kelas/{kelas:\d+}', [KelasController::class, 'update'], ['bukan_arsip']);
    $r->post('/kelas/{kelas:\d+}/hapus', [KelasController::class, 'destroy'], ['bukan_arsip']);

    // Jam pelajaran & jadwal
    $r->get('/jam', [JamPelajaranController::class, 'index']);
    $r->post('/semester/{semester:\d+}/jam', [JamPelajaranController::class, 'update'], ['bukan_arsip']);
    $r->get('/jadwal', [JadwalController::class, 'index']);
    $r->post('/jadwal/{kelas:\d+}', [JadwalController::class, 'update'], ['bukan_arsip']);

    // Hari libur
    $r->get('/hari-libur', [HariLiburController::class, 'index']);
    $r->post('/hari-libur', [HariLiburController::class, 'store']);
    $r->post('/hari-libur/{tanggal:[0-9-]+}/hapus', [HariLiburController::class, 'destroy']);
    $r->post('/hari-libur/ambil', [HariLiburController::class, 'ambil']);
    $r->post('/hari-libur/import', [HariLiburController::class, 'import']);
    $r->get('/hari-libur/pratinjau', [HariLiburController::class, 'pratinjau']);
    $r->post('/hari-libur/pratinjau', [HariLiburController::class, 'simpanPratinjau']);
    $r->post('/hari-libur/pratinjau/batal', [HariLiburController::class, 'batal']);

    // Semester & wizard
    $r->get('/semester', [SemesterController::class, 'index']);
    $r->get('/semester/tambah', [SemesterController::class, 'create']);
    $r->post('/semester', [SemesterController::class, 'store']);
    $r->get('/semester/{semester:\d+}/ubah', [SemesterController::class, 'edit'], ['bukan_arsip']);
    $r->post('/semester/{semester:\d+}', [SemesterController::class, 'update'], ['bukan_arsip']);
    $r->post('/semester/{semester:\d+}/hapus', [SemesterController::class, 'destroy'], ['bukan_arsip']);
    $r->get('/semester/{semester:\d+}/wizard', [SemesterController::class, 'wizard']);
    $r->get('/semester/{semester:\d+}/salin', [SemesterController::class, 'salinForm'], ['bukan_arsip']);
    $r->post('/semester/{semester:\d+}/salin', [SemesterController::class, 'salin'], ['bukan_arsip']);
    $r->post('/semester/{semester:\d+}/aktifkan', [SemesterController::class, 'aktifkan'], ['bukan_arsip']);

    // Kenaikan kelas ({asal} = kelas di semester sumber, sengaja bukan {kelas})
    $r->get('/semester/{semester:\d+}/kenaikan', [KenaikanController::class, 'index'], ['bukan_arsip']);
    $r->post('/semester/{semester:\d+}/kenaikan', [KenaikanController::class, 'simpan'], ['bukan_arsip']);
    $r->get('/semester/{semester:\d+}/kenaikan/kelas/{asal:\d+}', [KenaikanController::class, 'perSiswa'], ['bukan_arsip']);
    $r->post('/semester/{semester:\d+}/kenaikan/kelas/{asal:\d+}', [KenaikanController::class, 'simpanPerSiswa'], ['bukan_arsip']);
    $r->get('/semester/{semester:\d+}/kenaikan/ringkasan', [KenaikanController::class, 'ringkasan'], ['bukan_arsip']);
    $r->post('/semester/{semester:\d+}/kenaikan/proses', [KenaikanController::class, 'proses'], ['bukan_arsip']);

    // Sistem
    $r->get('/pengaturan', [PengaturanController::class, 'edit']);
    $r->post('/pengaturan', [PengaturanController::class, 'update']);
    $r->get('/pengaturan/kop', [PengaturanController::class, 'pratinjauKop']);
    $r->get('/pengaturan/logo-pemda', [PengaturanController::class, 'logoPemda']);
    $r->get('/akun', [AkunController::class, 'index']);
    $r->post('/akun/{id:\d+}/reset', [AkunController::class, 'reset']);
    $r->post('/akun/{id:\d+}/status', [AkunController::class, 'status']);
    $r->get('/backup', [BackupController::class, 'index']);
    $r->post('/backup/unduh', [BackupController::class, 'unduh']);

    // Koreksi kehadiran: pilih kelas -> halaman Data Kehadiran kelas (di bawah)
    $r->get('/koreksi', [KoreksiController::class, 'index']);

    // Cetak PDF: daftar guru, siswa per kelas, akun
    $r->get('/cetak', [CetakController::class, 'index']);
    $r->get('/cetak/guru', [CetakController::class, 'guru']);
    $r->get('/cetak/siswa', [CetakController::class, 'siswa']);
    $r->get('/cetak/akun', [CetakController::class, 'akun']);

    // Statistik: tab keaktifan & absensi, data grafik (JSON), CSV, PDF, riwayat siswa
    $r->get('/statistik', [StatistikController::class, 'index']);
    $r->get('/statistik/data', [StatistikController::class, 'data']);
    $r->get('/statistik/csv', [StatistikController::class, 'csv']);
    $r->post('/statistik/pdf', [StatistikController::class, 'pdf']);
    $r->get('/statistik/siswa/{id:\d+}', [StatistikController::class, 'siswa']);
});

// ---------------------------------------------------------------------
// Wali Kelas (kelas yang diampu) & Admin (Koreksi Kehadiran)
// ---------------------------------------------------------------------
$router->group(['prefix' => '/kelas/{kelas:\d+}', 'middleware' => ['auth', 'role:wali_kelas,admin', 'akses:wali_kelas']], function ($r) {
    $r->get('/kehadiran', [KehadiranKelasController::class, 'index']);
    $r->get('/kehadiran/harian', [KehadiranKelasController::class, 'harian']);
    $r->post('/kehadiran/harian', [KehadiranKelasController::class, 'simpanHarian'], ['bukan_arsip']);
    $r->get('/kehadiran/jam/{jam:\d+}', [KehadiranKelasController::class, 'perJam']);
    $r->post('/kehadiran/jam/{jam:\d+}', [KehadiranKelasController::class, 'simpanPerJam'], ['bukan_arsip']);
    $r->post('/kehadiran/sesi/{sesi:\d+}/verifikasi', [KehadiranKelasController::class, 'verifikasi'], ['bukan_arsip']);

    $r->get('/siswa', [WaliKelasController::class, 'siswa']);
    $r->get('/siswa/tambah', [WaliKelasController::class, 'tambahSiswa'], ['bukan_arsip']);
    $r->post('/siswa', [WaliKelasController::class, 'simpanSiswa'], ['bukan_arsip']);
    $r->get('/siswa/{id:\d+}/ubah', [WaliKelasController::class, 'editSiswa'], ['bukan_arsip']);
    $r->post('/siswa/{id:\d+}', [WaliKelasController::class, 'updateSiswa'], ['bukan_arsip']);
    $r->get('/siswa/{id:\d+}/riwayat', [WaliKelasController::class, 'riwayatSiswa']);

    $r->get('/sekretaris', [WaliKelasController::class, 'sekretaris']);
    $r->post('/sekretaris', [WaliKelasController::class, 'angkat'], ['bukan_arsip']);
    $r->post('/sekretaris/{siswa:\d+}/lepas', [WaliKelasController::class, 'lepas'], ['bukan_arsip']);
    $r->post('/sekretaris/{siswa:\d+}/reset', [WaliKelasController::class, 'resetPassword'], ['bukan_arsip']);
});

// ---------------------------------------------------------------------
// Jadwal Pelajaran oleh guru (Wali Kelas: kelasnya; Guru Mapel: slot kosong / miliknya)
// ---------------------------------------------------------------------
$router->group(['prefix' => '/jadwal-pelajaran', 'middleware' => ['auth']], function ($r) {
    $r->get('', [JadwalGuruController::class, 'index']);
    $r->post('/{kelas:\d+}', [JadwalGuruController::class, 'update'], ['bukan_arsip']);
});

// ---------------------------------------------------------------------
// Guru Mapel ({jadwal} harus slot milik guru ini)
// ---------------------------------------------------------------------
$router->group(['prefix' => '/mengajar', 'middleware' => ['auth', 'role:guru_mapel']], function ($r) {
    $r->get('', [GuruMapelController::class, 'index']);
    $r->get('/riwayat', [GuruMapelController::class, 'riwayat']);
    $r->get('/jadwal/{jadwal:\d+}', [GuruMapelController::class, 'isi'], ['akses:guru_mapel']);
    $r->post('/jadwal/{jadwal:\d+}', [GuruMapelController::class, 'simpanIsi'], ['akses:guru_mapel', 'bukan_arsip']);
});

// ---------------------------------------------------------------------
// Sekretaris Kelas (kelas sendiri, hari ini saja)
// ---------------------------------------------------------------------
$router->group(['prefix' => '/sekretaris', 'middleware' => ['auth', 'role:sekretaris']], function ($r) {
    $r->get('', [SekretarisController::class, 'index']);
    $r->get('/harian', [SekretarisController::class, 'harian']);
    $r->post('/harian', [SekretarisController::class, 'simpanHarian']);
    $r->get('/jam/{jam:\d+}', [SekretarisController::class, 'perJam']);
    $r->post('/jam/{jam:\d+}', [SekretarisController::class, 'simpanPerJam']);
});

// ---------------------------------------------------------------------
// Rekap & cetak PDF (Admin, Wali Kelas, Guru Mapel; kepemilikan dicek di controller
// berdasarkan semester yang dipilih, termasuk semester arsip)
// ---------------------------------------------------------------------
$router->group(['prefix' => '/rekap', 'middleware' => ['auth']], function ($r) {
    $r->get('', [RekapController::class, 'index']);
    $r->get('/pdf', [RekapController::class, 'pdf']);
    $r->get('/mapel', [RekapController::class, 'mapel']);
    $r->get('/mapel/pdf', [RekapController::class, 'mapelPdf']);
});
