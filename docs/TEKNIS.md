# Dokumentasi Teknis — Sistem Kehadiran Siswa

Untuk pengembang atau teknisi yang merawat aplikasi. Instalasi, pemakaian, dan server ada di
[README](../README.md); daftar uji manual ada di [SKENARIO_UJI.md](SKENARIO_UJI.md).

> **Aturan utama perawatan.** Spesifikasi aplikasi adalah acuan tunggal: fitur, alur, aturan,
> nama tabel, dan nama kolom tidak diubah tanpa persetujuan pemilik aplikasi. Setiap perubahan
> wajib lolos tes otomatis (`composer test`) sebelum digabung ke `main`.

## Daftar isi

1. [Teknologi](#1-teknologi)
2. [Struktur folder](#2-struktur-folder)
3. [Alur satu request](#3-alur-satu-request)
4. [Kelas inti (`app/Core`)](#4-kelas-inti-appcore)
5. [Middleware dan hak akses](#5-middleware-dan-hak-akses)
6. [Aturan bisnis penting dan letak kodenya](#6-aturan-bisnis-penting-dan-letak-kodenya)
7. [Database](#7-database)
8. [Tampilan](#8-tampilan)
9. [Keamanan](#9-keamanan)
10. [Resep perawatan](#10-resep-perawatan)
11. [Tes otomatis](#11-tes-otomatis)
12. [Log dan pelacakan masalah](#12-log-dan-pelacakan-masalah)

---

## 1. Teknologi

| Bagian | Pilihan |
|---|---|
| Bahasa | PHP 8.3 tanpa framework, pola MVC sederhana, namespace `App\` (PSR-4 dari `app/`) |
| Database | MySQL 8.0.16+ / MariaDB 10.6+ lewat PDO (`ATTR_EMULATE_PREPARES = false`) |
| Tampilan | Template PHP + Bootstrap 5.3 lokal (`public/assets/vendor/bootstrap`), Chart.js |
| PDF | dompdf (`app/Services/PdfService.php`) |
| Konfigurasi | `.env` dibaca vlucas/phpdotenv, diteruskan lewat `config/*.php` |
| Tes | PHPUnit 12 (hanya `require-dev`; tidak terpasang di server produksi) |
| Server | Nginx/Apache + PHP-FPM, skrip `deploy/install.sh`, `update.sh`, `backup.sh` |

## 2. Struktur folder

```
app/
  Core/         Kerangka: App, Router, Request, Response, Session, Auth, Gate, Csrf, Database, View, ...
  Middleware/   auth, guest, role, akses, bukan_arsip, CSRF, wajib ganti password
  Controllers/  Satu controller per halaman/kelompok halaman; Admin/ untuk menu Admin
  Models/       Akses tabel (query SQL langsung, statis): Jadwal, Kehadiran, Semester, Siswa, ...
  Services/     Aturan bisnis lintas tabel: Kehadiran, Rekap, Statistik, Kenaikan, CSV, PDF, Hari Libur, Backup
  Views/        Template PHP; layouts/ (app, guest), partials/, pdf/
config/         app.php, database.php, routes.php (SEMUA route ada di sini)
database/       schema.sql (struktur + trigger), seed.sql (data contoh), contoh_csv/
deploy/         install.sh, update.sh, backup.sh, konfigurasi nginx/apache/php/cron
public/         Document root: index.php (satu-satunya pintu masuk), assets/, templates/ (CSV)
storage/        logs/, uploads/ (logo), imports/ (CSV sementara), cache/ — ditulis www-data
tests/          Tes otomatis (lihat bagian 11)
bin/            buat-admin.php (membuat/me-reset Admin dari terminal)
```

## 3. Alur satu request

```
Browser ──> public/index.php
              App::boot()            .env → Config, error handler, zona waktu awal
              require config/routes.php
              App::handle()
                Session::start()     cookie HttpOnly, Secure, SameSite=Lax
                App::terapkanZonaWaktu()   zona waktu dari Pengaturan Sekolah
                Router::dispatch()
                  CsrfMiddleware (selalu, untuk semua POST)
                  middleware route: auth → role → akses → bukan_arsip
                  Controller::aksi(Request, ...parameter route)
                    Model / Service  (SQL lewat Database::*)
                    $this->view('folder/template', data)  → layouts/app.php
              Response::send()
```

- `HttpException(403/404/419/...)` di mana pun → halaman error (`Views/errors/error.php`).
- Error lain → dicatat `Logger::exception()`; layar hanya menampilkan pesan umum bila `APP_DEBUG=false`.
- Setelah POST yang berhasil, controller memakai pola **redirect + flash** (`Controller::success()`,
  `backWithErrors()`), jadi tidak ada form yang terkirim dua kali saat halaman dimuat ulang.

## 4. Kelas inti (`app/Core`)

| Kelas | Fungsi |
|---|---|
| `App` | Boot, penanganan error, zona waktu |
| `Router` | Route GET/POST, parameter `{nama}`/`{nama:regex}`, grup prefix + middleware |
| `Request` | Input: `string()` (trim + rapikan spasi), `int()`, `raw()`, `param()`, `ip()` |
| `Response` | `html`, `json`, `redirect`, `download`, `inline`, `berkas` (mengalirkan file besar) |
| `Session` | Data sesi, flash (`alert()`, `flash()`, `flashInput()`) |
| `Auth` | Pengguna login, peran (`roles()`, `hasRole()`), `kelasWali()`, `kelasSekretaris()` |
| `Gate` | Pemeriksaan kepemilikan (wali kelas, pengajar, sekretaris) dan semester arsip |
| `Csrf` | Token per sesi; dipakai `csrf_field()` dan meta `csrf-token` (AJAX: header `X-CSRF-Token`) |
| `Database` | `fetch`, `fetchAll`, `value`, `execute`, `insert`, `transaction` (bisa bersarang) |
| `LoginThrottle` | 5 kali gagal → kunci 15 menit, file di `storage/cache/login/` |
| `View` | Render template + layout; `partial()` |
| `Menu` | Menu samping per peran |
| `Logger` | `storage/logs/app-YYYY-MM-DD.log` |
| `helpers.php` | `e()`, `url()`, `asset()`, `old()`, `invalid()`, `feedback()`, `csrf_field()`, `today()`, `now()`, `tanggal_indo()`, `nama_hari()`, `label_peran()`, `label_status_siswa()`, `config()`, `env()` |

**Konvensi query:** selalu prepared statement dengan parameter bernama. Karena emulasi prepare
mati, **satu nama parameter tidak boleh dipakai dua kali** dalam satu query; buat nama berbeda
(contoh `Jadwal::sqlBerlaku('j', 't1', 't2')`, `Kehadiran::paramHarianEfektif()`).

## 5. Middleware dan hak akses

| Alias | Kelas | Arti |
|---|---|---|
| (global) | `CsrfMiddleware` | Setiap POST wajib token CSRF → 419 bila salah |
| `auth` | `AuthMiddleware` + `WajibGantiPasswordMiddleware` | Wajib login; akun yang wajib ganti password hanya bisa membuka Ganti Password |
| `guest` | `GuestMiddleware` | Hanya untuk yang belum login (halaman login) |
| `role:a,b` | `RoleMiddleware` | Harus punya salah satu peran: `admin`, `wali_kelas`, `guru_mapel`, `sekretaris` |
| `akses:jenis` | `AksesMiddleware` | Kepemilikan data dari parameter route; Admin selalu lolos. `wali_kelas` ({kelas} miliknya), `pengajar`, `guru_mapel` ({jadwal} miliknya), `sekretaris` |
| `bukan_arsip` | `ArsipMiddleware` | Aksi tulis ditolak (403) bila semester dari {semester}/{kelas}/{jadwal} berstatus Arsip |

Grup route di `config/routes.php`:

| Prefix | Middleware | Untuk |
|---|---|---|
| `/login` | guest | Tamu |
| `/`, `/logout`, `/ganti-password` | auth | Semua yang login |
| `/admin/...` | auth, role:admin | Admin |
| `/kelas/{kelas}/...` | auth, role:wali_kelas,admin, akses:wali_kelas | Wali Kelas (kelasnya) & Admin |
| `/jadwal-pelajaran` | auth | Guru (wali kelas / guru mapel) mengisi jadwal |
| `/mengajar/...` | auth, role:guru_mapel | Guru Mapel |
| `/sekretaris/...` | auth, role:sekretaris | Sekretaris Kelas |
| `/rekap/...` | auth (+ pemeriksaan di controller) | Rekap sesuai hak masing-masing |

**Prioritas pengisian kehadiran:** Admin = Wali Kelas > Guru Mapel > Sekretaris
(`KehadiranService::PERINGKAT`). Data dari peran lebih tinggi tidak bisa ditimpa peran lebih rendah;
versi lama yang ditimpa disimpan di `audit_log`.

## 6. Aturan bisnis penting dan letak kodenya

| Aturan | Kode | Tes |
|---|---|---|
| Status semester: Draft → Aktif → Arsip; hanya satu Aktif; Arsip hanya dibaca | `SemesterService`, trigger `trg_semester_*`, `trg_sesi_kehadiran_*`, `trg_kehadiran_*`, `ArsipMiddleware`, `Gate::semesterDapatDiubah` | `IntegritasDataTest`, `HakAksesTest` |
| Tanggal yang boleh diisi kehadiran (semester aktif, bukan masa depan, bukan libur, hari sekolah) | `KehadiranService::alasanTanggalDitolak` | `AturanKehadiranTest` |
| Hak isi per peran (sekretaris hanya hari ini, guru mapel per jam & batas hari `batas_edit_hari`, prioritas peran, verifikasi wali) | `KehadiranService::alasanReadOnly` | `AturanKehadiranTest` |
| Tabel `kehadiran` hanya menyimpan siswa yang TIDAK hadir; 1 sesi per pengisian walau semua hadir | `KehadiranService::simpan` | — |
| C (cabut) hanya pada sesi per jam | trigger `trg_kehadiran_bi/bu` | `IntegritasDataTest` |
| **Jadwal mingguan**: di semester Aktif yang berjalan perubahan berlaku Senin depan; slot yang sudah punya kehadiran diakhiri (`berlaku_sampai`) lalu diganti baris baru (`berlaku_mulai`); bentrok guru diperiksa per rentang tanggal | `Jadwal::mode`, `Jadwal::simpanGrid`, `Jadwal::sqlBerlaku` | `JadwalMingguanTest` |
| Status harian efektif: input harian; bila tidak ada, S/I/A/D di SEMUA jam terisi (status terbanyak) | `Kehadiran::sqlHarianEfektif` | `RekapTest` |
| % hadir = (hari terisi − hari tidak hadir) ÷ hari terisi | `RekapService::ringkas` | `RekapTest` |
| Hari efektif (hari sekolah, bukan Minggu/libur, dalam semester, bukan masa depan) | `RekapService::jenisTanggal`, `StatistikService` (CTE) | `RekapTest` |
| Siswa Perlu Perhatian di Beranda Wali Kelas (kelasnya) & Admin: alpa ≥ `batas_alpa_hari` hari (bawaan 3) atau cabut ≥ `batas_cabut_jam` jam (bawaan 4) dalam 30 hari terakhir di semester aktif; 0 = dimatikan; cara hitung sama dengan rekap | `PeringatanService`, `Views/dashboard/_peringatan.php` | `PeringatanTest`, `PeringatanHttpTest` |
| Ringkasan kelas hari ini untuk Sekretaris: hanya no. absen, nama, status; tanpa NIS/NISN, keterangan, atau data hari lain | `KehadiranService::ringkasanKelas`, `Views/sekretaris/_ringkasan.php` | `RingkasanSekretarisTest` |
| Statistik dihitung SQL agregat; cache 10 menit, dihapus saat kehadiran berubah | `StatistikService` | — |
| Kenaikan kelas lewat draft yang bisa dilanjutkan | `KenaikanKelasService`, tabel `kenaikan_draft` | — |
| Import CSV (guru, siswa, mapel, kelas, hari libur) dengan pratinjau; file sementara dihapus | `CsvImportService` | `HariLiburParserTest` (CSV hari libur) |
| Libur nasional dari kalender iCal | `HariLiburService` | `HariLiburParserTest` |
| Batas login 5 kali / 15 menit | `LoginThrottle`, `AuthController` | `LoginThrottleTest`, `AutentikasiTest` |
| Backup harian & halaman Backup | `deploy/backup.sh`, `BackupService`, `BackupController` | `BackupServiceTest` |

## 7. Database

- **Struktur lengkap:** `database/schema.sql` (tabel, index, foreign key, CHECK, trigger).
  Nama tabel dan kolom mengikuti spesifikasi bagian 13 — **jangan diganti**.
- **Tabel:** `pengaturan` (key/value), `guru`, `siswa`, `users`, `mapel`, `guru_mapel` (maks. 2 per guru),
  `semester`, `kelas` (per semester), `anggota_kelas`, `kenaikan_draft`, `sekretaris_kelas` (maks. 2 per kelas),
  `jam_pelajaran` (per semester), `jadwal` (per semester, dengan `berlaku_mulai`/`berlaku_sampai`),
  `hari_libur`, `sesi_kehadiran` (1 baris per pengisian; `jam_ke = 0` untuk harian),
  `kehadiran` (hanya yang tidak hadir), `import_log`, `audit_log`.
- **Lapis pengaman di database** (trigger): semester arsip terkunci, C hanya per jam, satu semester aktif,
  maksimal 2 mapel per guru dan 2 sekretaris per kelas. Kode aplikasi tetap memeriksa lebih dulu
  agar pesan ke pengguna jelas; trigger adalah jaring terakhir.
- **Transaksi:** `Database::transaction()` bisa bersarang (bila sudah di dalam transaksi, callback
  langsung dijalankan). Penyimpanan yang memeriksa bentrok mengunci baris dengan `SELECT ... FOR UPDATE`.
- **Audit:** `AuditLog::catat(aksi, tabel, id, lama, baru)`; kolom `aksi` maksimal 50 karakter.
- **Pengaturan sekolah** (`Pengaturan::get/int`): `nama_sekolah`, `alamat_sekolah`, `kop_instansi`,
  `logo_sekolah`, `logo_pemda`, `kepala_sekolah_nama`, `kepala_sekolah_nip`, `zona_waktu`,
  `batas_edit_hari`, `ambang_rajin`, `ambang_cukup`, `batas_alpa_hari`, `batas_cabut_jam`, password default guru/sekretaris (hash).
  Kunci baru cukup diberi nilai bawaan di kode (`Pengaturan::int($key, $bawaan)`), sehingga server lama
  tidak perlu migrasi; barisnya dibuat saat Admin menyimpan Pengaturan.

## 8. Tampilan

- Template di `app/Views/`, layout `layouts/app.php` (sudah login) dan `layouts/guest.php` (login, error).
- **Semua output wajib `e()`**. Form wajib `<?= csrf_field() ?>`. Input lama & pesan error:
  `old()`, `invalid()`, `feedback()`, `form_errors()`.
- Tema (warna, kartu, tabel, lencana) ada di `public/assets/css/app.css` lewat variabel CSS
  Bootstrap; ubah warna utama cukup di `:root { --app-primary ... }`.
- JavaScript inline (`onclick`, `onsubmit`) dipakai dan diizinkan; Bootstrap JS untuk modal/offcanvas.
- PDF memakai template `app/Views/pdf/` dan `PdfService::unduh()`; kop diambil dari Pengaturan.

## 9. Keamanan

Daftar periksa yang wajib tetap benar setelah setiap perubahan:

- [ ] Password: `password_hash`/`password_verify`; `session_regenerate_id` saat login.
- [ ] Cookie sesi HttpOnly + Secure (produksi) + SameSite=Lax.
- [ ] Token CSRF di setiap form dan POST (termasuk AJAX).
- [ ] Semua output di-escape `e()`; tidak ada SQL dari gabungan string input (pakai parameter).
- [ ] Route baru diberi middleware yang tepat (`auth`, `role`, `akses`, `bukan_arsip` untuk aksi tulis).
- [ ] Upload: validasi MIME & ukuran, nama acak, simpan di luar `public/`, file sementara dihapus.
- [ ] Rahasia hanya di `.env`; produksi `APP_DEBUG=false`.

Tes `AutentikasiTest` dan `HakAksesTest` memeriksa sebagian besar butir ini secara otomatis.

## 10. Resep perawatan

### 10.1 Menambah halaman

1. Route di `config/routes.php`, di grup dengan middleware yang sesuai. Aksi tulis pada data per
   semester: tambahkan `['bukan_arsip']`.
2. Method controller (`app/Controllers/...`) yang memanggil Model/Service lalu `$this->view(...)`.
3. Template di `app/Views/...`; escape semua output, `csrf_field()` di form.
4. Menu (bila perlu) di `app/Core/Menu.php`.
5. Tambahkan tes: minimal satu baris di `HakAksesTest` (halaman terbuka untuk peran yang benar
   dan 403 untuk peran lain), dan tes aturan di `tests/Database/` bila ada aturan baru.
6. Tambahkan skenario manual di `docs/SKENARIO_UJI.md` dan dokumentasi di README.

### 10.2 Mengubah struktur database

Perubahan tabel/kolom **harus disetujui** pemilik aplikasi (spesifikasi bagian 13). Bila disetujui:

1. Ubah `database/schema.sql` (untuk instalasi baru) dan, bila perlu, `database/seed.sql`.
2. Tambahkan langkah migrasi di `deploy/update.sh` bagian "Struktur database": periksa dulu lewat
   `information_schema`, baru jalankan `ALTER` — harus **aman diulang** dan **tidak menghapus data**.
   Contohnya sudah ada untuk `import_log.jenis` dan kolom `jadwal.berlaku_*`.
3. Tulis perintah `ALTER` manual yang sama di README bagian 9 (pembaruan manual).
4. Jalankan `composer test` (database uji dibuat ulang dari `schema.sql`, jadi kesalahan sintaks langsung terlihat).

### 10.3 Rilis ke server

1. Kerjakan di branch, buka pull request ke `main`; GitHub Actions menjalankan tes (tanda ✓/✗ di PR).
2. Merge hanya bila tes hijau.
3. Di server: `sudo bash /var/www/kehadiran/deploy/update.sh` (backup → git pull → composer → migrasi →
   hak akses → cron → reload). Bila `update.sh` ikut berubah, skrip otomatis melanjutkan dengan versi baru.
4. Bila ada masalah: pulihkan database dari backup yang dicetak di akhir `update.sh` (README bagian 9).

## 11. Tes otomatis

### 11.1 Menjalankan

```bash
composer install
```

```bash
composer test
```

Tes memakai **database terpisah** yang namanya **wajib berakhiran `_test`** (bawaan `kehadiran_test`).
Setiap kali tes dijalankan, database itu dikosongkan lalu dibuat ulang dari `schema.sql` + `seed.sql`.
Tes menolak berjalan bila namanya tidak berakhiran `_test`, sehingga database produksi aman.

Koneksi diambil dari variabel lingkungan `TEST_DB_HOST`, `TEST_DB_PORT`, `TEST_DB_USERNAME`,
`TEST_DB_PASSWORD`, `TEST_DB_DATABASE`; bila tidak ada, host/port/user/password diambil dari `.env`.
User tersebut butuh hak penuh atas database uji (termasuk membuat trigger), contoh di MySQL/MariaDB:

```bash
sudo mysql -e "CREATE DATABASE IF NOT EXISTS kehadiran_test; GRANT ALL ON kehadiran_test.* TO 'kehadiran'@'localhost'; GRANT ALL ON kehadiran_test.* TO 'kehadiran'@'127.0.0.1';"
```

Menjalankan sebagian: `vendor/bin/phpunit --testsuite Unit` (tanpa HTTP), `--testsuite Database`,
`--testsuite Http`, atau `vendor/bin/phpunit --filter JadwalMingguanTest`.

> Jangan menjalankan tes di server produksi. Di server produksi `vendor/` dipasang `--no-dev`
> sehingga PHPUnit memang tidak tersedia.

### 11.2 Isi tes

| Suite | File | Yang diperiksa |
|---|---|---|
| Unit | `HelpersTest` | escape, nama hari, tanggal Indonesia, label |
| Unit | `HariLiburParserTest` | baca iCal (nasional/perayaan, acara beberapa hari, baris terlipat) & CSV hari libur |
| Unit | `LoginThrottleTest` | kunci setelah 5 kali gagal, reset setelah berhasil |
| Unit | `BackupServiceTest` | daftar & pola nama file backup, tolak nama berbahaya, peringatan |
| Database | `JadwalMingguanTest` | mode mingguan, slot terkunci diakhiri, batal perubahan, bentrok per rentang, hak guru, semester tutup/arsip/draft |
| Database | `RekapTest` | status harian efektif, % hadir, rekap jam & C, hari efektif, periode |
| Database | `PeringatanTest` | tepat di batas, 30 hari & batas semester, batas dari Pengaturan (0 = mati), hanya siswa aktif, angka sama dengan Rekap Ringkas |
| Database | `RingkasanSekretarisTest` | jumlah hadir/tidak hadir, harian belum diisi ≠ semua hadir, cabut per jam, jam terisi dari yang sudah selesai |
| Database | `AturanKehadiranTest` | tanggal yang ditolak, prioritas peran, sekretaris/guru mapel, slot berakhir |
| Database | `IntegritasDataTest` | trigger arsip, C hanya per jam, satu semester aktif, maks. 2 mapel, sesi unik |
| Http | `AutentikasiTest` | login/logout, sisa percobaan, ID sesi berganti, cookie, wajib ganti password, CSRF 419 |
| Http | `HakAksesTest` | semua halaman Admin terbuka (200), 403 lintas peran/kelas, tulis ke arsip ditolak, 404 |
| Http | `PeringatanHttpTest` | kartu hanya untuk Wali Kelas & Admin, riwayat siswa hanya kelas sendiri, validasi batas di Pengaturan, 10 teratas di Beranda Admin |

### 11.3 Cara kerja

- `tests/bootstrap.php`: memeriksa nama database uji, membuat ulang database
  (`tests/Support/SqlLoader.php` menjalankan file SQL termasuk blok `DELIMITER`), mengatur lingkungan uji.
- `tests/Support/DatabaseTestCase.php`: setiap tes berjalan di dalam **transaksi yang di-rollback**,
  jadi data contoh selalu utuh. `semesterAktifBerjalan()` menggeser tanggal semester aktif agar
  "hari ini" ada di tengah semester — tes tidak bergantung pada tanggal saat dijalankan.
- `tests/Support/HttpTestCase.php`: menyalakan `php -S` dengan database uji, lalu mengirim request
  sungguhan (cookie, token CSRF). Log server: `storage/logs/server-uji.log`.

### 11.4 Menulis tes baru

- Aturan yang memakai database → turunkan dari `DatabaseTestCase`; siapkan data dengan SQL di dalam tes
  (otomatis di-rollback). Jangan bergantung pada tanggal hari ini; gunakan tanggal tetap di masa lalu
  atau `semesterAktifBerjalan()`.
- Halaman/hak akses → turunkan dari `HttpTestCase`; `login()`, `get()`, `post()` (token CSRF otomatis).
- Tes yang gagal karena **bug sungguhan** dilaporkan dan diperbaiki kodenya — **jangan** melewati,
  menghapus, atau melonggarkan tes supaya hijau.

### 11.5 GitHub Actions

`.github/workflows/tes.yml` menjalankan seluruh tes di setiap push dan pull request (PHP 8.3 + MySQL 8.0).
Hasilnya terlihat sebagai tanda ✓/✗ di halaman pull request dan tab **Actions** di GitHub.

## 12. Log dan pelacakan masalah

| Log | Isi |
|---|---|
| `storage/logs/app-YYYY-MM-DD.log` | Exception aplikasi (pesan, file, baris, trace) |
| `storage/logs/php-error.log` | Error PHP |
| `/var/log/nginx/kehadiran.*.log` | Akses & error web server |
| `/var/log/kehadiran-install.log` | `install.sh` dan `update.sh` |
| `/var/log/kehadiran-backup.log` | `backup.sh` |
| tabel `audit_log` | Siapa mengubah apa (login, kehadiran ditimpa, reset password, unduh backup, ...) |

Langkah umum saat ada laporan bug:

1. Cari waktu kejadian di `storage/logs/app-*.log`.
2. Ulangi di komputer pengembang dengan data contoh (`seed.sql`) atau salinan backup
   (jangan menguji di database produksi).
3. Tulis tes yang gagal karena bug itu, perbaiki kodenya, pastikan `composer test` hijau.
4. Ikuti 10.3 untuk rilis.
