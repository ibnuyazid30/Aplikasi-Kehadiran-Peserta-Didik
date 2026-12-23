# Sistem Kehadiran Siswa

Aplikasi web untuk mencatat dan merekap kehadiran siswa SMP/SMA/SMK: input harian oleh
Wali Kelas, input per jam oleh Guru Mapel, bantuan input oleh Sekretaris Kelas, rekap dan
cetak PDF, serta statistik keaktifan pengisian dan absensi untuk Admin.

- PHP 8.3 native (pola MVC sederhana, tanpa framework besar), MySQL 8 / MariaDB 10.6+ lewat PDO
- dompdf (PDF), phpdotenv (konfigurasi `.env`), Bootstrap 5, JavaScript vanilla, Chart.js lokal
- Nginx + PHP-FPM (utama) atau Apache; document root **hanya** folder `public/`
- Antarmuka Bahasa Indonesia, zona waktu bawaan Asia/Jakarta (bisa diubah di Pengaturan)

Daftar isi:

1. [Persyaratan](#1-persyaratan)
2. [Struktur folder](#2-struktur-folder)
3. [Instalasi di Ubuntu Server 24.04 LTS](#3-instalasi-di-ubuntu-server-2404-lts)
4. [Data demo dan akun demo](#4-data-demo-dan-akun-demo)
5. [Langkah pertama setelah instalasi](#5-langkah-pertama-setelah-instalasi)
6. [Cara mengganti semester](#6-cara-mengganti-semester)
7. [Cara melakukan kenaikan kelas](#7-cara-melakukan-kenaikan-kelas)
8. [Alternatif: Apache](#8-alternatif-apache)
9. [Pembaruan aplikasi, backup, dan perawatan](#9-pembaruan-aplikasi-backup-dan-perawatan)
10. [Pemecahan masalah](#10-pemecahan-masalah)
11. [Skenario uji manual](#11-skenario-uji-manual)

Untuk pengembang/perawat aplikasi: **[docs/TEKNIS.md](docs/TEKNIS.md)** (arsitektur, aturan bisnis
dan letak kodenya, resep perawatan) dan tes otomatis `composer test`.

---

## 1. Persyaratan

| Komponen | Versi / catatan |
|---|---|
| Sistem operasi | Ubuntu Server 24.04 LTS (panduan ini); distro lain dengan PHP 8.3 juga bisa |
| PHP | 8.3 atau lebih baru, dengan ekstensi `pdo_mysql`, `mbstring`, `gd`, `xml`/`dom`, `zip`, `fileinfo` |
| Database | MySQL 8.0.16+ atau MariaDB 10.6+ (dibutuhkan dukungan `CHECK`, trigger, dan CTE rekursif) |
| Web server | Nginx + PHP-FPM (disarankan) atau Apache 2.4 + PHP-FPM |
| Composer | 2.x |
| HTTPS | Wajib di produksi (cookie sesi bertanda `Secure`); gratis lewat Let's Encrypt |

Server kecil (1 vCPU, 1–2 GB RAM) cukup untuk satu sekolah.

## 2. Struktur folder

```
app/            Controllers, Models, Middleware, Services, Views, Core (router, sesi, dll.)
bin/            buat-admin.php (membuat akun Admin pertama / reset password Admin)
config/         app.php, database.php, routes.php
database/       schema.sql, seed.sql (data demo), contoh_csv/ (CSV uji berisi baris error)
deploy/         install.sh (instalasi otomatis), update.sh (pembaruan), backup.sh (backup harian), nginx/, apache/, php/, cron/
docs/           TEKNIS.md (dokumentasi teknis), SKENARIO_UJI.md (daftar skenario uji manual per peran)
public/         index.php (front controller), assets/ (CSS, JS, Chart.js lokal), templates/ (template CSV)
storage/        logs/, uploads/ (logo), imports/ (CSV sementara), cache/ (statistik, login, PDF)
tests/          tes otomatis PHPUnit (composer test; lihat docs/TEKNIS.md bagian 11)
vendor/         dibuat oleh composer install
.env.example    contoh konfigurasi lingkungan
```

Hanya `public/` yang boleh bisa diakses dari web. `.env`, `vendor/`, `storage/`, dan kode
aplikasi berada di luar document root.

## 3. Instalasi di Ubuntu Server 24.04 LTS

Contoh di bawah memakai:

- folder aplikasi `/var/www/kehadiran`
- domain `absensi.sekolah.sch.id` (ganti dengan domain sekolah; domain harus sudah mengarah ke IP server)
- database `kehadiran` dengan user `kehadiran`

Semua perintah dijalankan sebagai pengguna dengan akses `sudo`.

Ada dua cara: **instalasi otomatis** (3.0, disarankan) yang menjalankan seluruh langkah
3.1–3.10 dengan satu skrip, atau **instalasi manual** langkah demi langkah (3.1–3.10).

### 3.0 Instalasi otomatis (disarankan)

Skrip `deploy/install.sh` hanya untuk **Ubuntu Server 24.04 LTS** dan harus dijalankan sebagai
root dari folder hasil clone:

```bash
sudo apt update && sudo apt install -y git
```

```bash
sudo git clone https://github.com/ibnuyazid30/Aplikasi-Kehadiran-Peserta-Didik.git /var/www/kehadiran
```

```bash
cd /var/www/kehadiran && sudo bash deploy/install.sh
```

Skrip menanyakan hal berikut. Tekan Enter untuk memakai nilai bawaan dalam `[kurung]`:

| Pertanyaan | Bawaan |
|---|---|
| Folder instalasi | `/var/www/kehadiran` (folder hasil clone bila sudah terpasang) |
| Domain aplikasi | – (wajib, mis. `absensi.sekolah.sch.id`) |
| Web server | `nginx` (atau `apache`) |
| Nama database / user database | `kehadiran` / `kehadiran` |
| Buat sertifikat HTTPS sekarang? | tidak (`y` bila domain sudah mengarah ke server) |
| Email Let's Encrypt | kosong (hanya ditanya bila HTTPS = ya) |
| Muat data demo? | tidak (**jangan** untuk produksi) |
| Aktifkan firewall ufw? | tidak (bila ya: SSH, HTTP, HTTPS diizinkan) |
| Server database (bila belum terpasang) | `mysql` (MySQL 8; atau `mariadb`) |
| Username & password Admin pertama | `admin`; password tidak tampil saat diketik, min. 8 karakter |

Lalu skrip menjalankan, berurutan, dan **berhenti seketika** bila satu langkah gagal (pesan
menyebut langkah yang gagal; rincian di `/var/log/kehadiran-install.log`):

1. memeriksa OS dan hak root;
2. memasang paket (PHP 8.3 + ekstensi, Nginx/Apache, MySQL/MariaDB bila belum ada, composer, certbot, cron);
3. menyalin kode ke folder instalasi (bila skrip dijalankan dari folder lain) dan `composer install --no-dev`;
4. membuat database dan user dengan hak terbatas (`SELECT, INSERT, UPDATE, DELETE`); password
   database dibuat acak, hanya disimpan di `.env` (mode 640) dan **tidak pernah ditampilkan**;
5. mengimpor `schema.sql` (dan `seed.sql` bila data demo dipilih) dengan akun root MySQL;
6. menulis `.env` dan mengatur hak akses folder (seperti 3.6);
7. memasang `99-kehadiran.ini`, konfigurasi Nginx/Apache untuk domain tersebut, dan cron (3.10);
8. membuat sertifikat Let's Encrypt bila dipilih (3.8);
9. membuat akun Admin pertama lewat `bin/buat-admin.php` (dilewati bila sudah ada Admin).

**Tanpa tanya** (mis. untuk otomasi): isi lewat opsi, password Admin lewat variabel lingkungan:

```bash
sudo KEHADIRAN_ADMIN_PASSWORD='GantiDenganPasswordKuat' bash deploy/install.sh --domain=absensi.sekolah.sch.id --email=it@sekolah.sch.id --https=ya --tanpa-tanya
```

| Opsi | Arti |
|---|---|
| `--domain=NAMA` | domain aplikasi |
| `--email=ALAMAT` | email Let's Encrypt |
| `--dir=FOLDER` | folder instalasi |
| `--web=nginx\|apache` | web server |
| `--db=mysql\|mariadb` | server database yang dipasang bila belum ada |
| `--db-nama=NAMA`, `--db-user=NAMA` | nama database dan user aplikasi |
| `--https=ya\|tidak` | buat sertifikat Let's Encrypt sekarang |
| `--demo=ya\|tidak` | muat data demo |
| `--ufw=ya\|tidak` | aktifkan firewall ufw |
| `--admin=USERNAME` | username Admin pertama |
| `--tanpa-tanya` | tidak bertanya; pakai opsi dan nilai bawaan |
| `--https-saja` | hanya mengaktifkan HTTPS pada instalasi yang sudah ada |
| `--bantuan` | tampilkan daftar opsi |

**Bila HTTPS gagal** (domain belum mengarah ke server atau port 80 tertutup), instalasi tetap
diselesaikan dalam mode HTTP dengan `SESSION_SECURE_COOKIE=false`. Setelah DNS siap, aktifkan
HTTPS (sertifikat dibuat, konfigurasi web diganti ke HTTPS, `.env` diubah ke
`SESSION_SECURE_COOKIE=true`):

```bash
sudo bash /var/www/kehadiran/deploy/install.sh --https-saja
```

**Aman dijalankan ulang.** Bila database sudah berisi tabel, `schema.sql`/`seed.sql` **tidak**
dijalankan (data tidak terhapus); bila `.env` sudah ada, file itu dipakai apa adanya; kode yang
sudah ada di folder instalasi tidak ditimpa. Untuk memperbarui aplikasi pakai `deploy/update.sh`
(bagian 9).

Setelah selesai, lanjutkan ke [bagian 5](#5-langkah-pertama-setelah-instalasi). Langkah 3.1–3.10
di bawah ini tidak perlu dijalankan lagi.

### 3.1 Pasang paket

```bash
sudo apt update
```

```bash
sudo apt install -y nginx mysql-server php8.3-fpm php8.3-cli php8.3-mysql php8.3-mbstring php8.3-gd php8.3-xml php8.3-zip composer unzip git certbot
```

Ingin memakai MariaDB? Ganti `mysql-server` dengan `mariadb-server` (Ubuntu 24.04 membawa
MariaDB 10.11). Perintah lainnya sama.

Pastikan versi PHP 8.3 dan ekstensinya aktif:

```bash
php -v
```

```bash
php -m | grep -E 'pdo_mysql|mbstring|gd|dom|zip|fileinfo'
```

### 3.2 Amankan dan siapkan database

```bash
sudo mysql_secure_installation
```

Buat database dan user aplikasi. User aplikasi cukup diberi hak baca/tulis data (tanpa hak
mengubah struktur):

```bash
sudo mysql
```

```sql
CREATE DATABASE kehadiran CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'kehadiran'@'localhost' IDENTIFIED BY 'GANTI_DENGAN_PASSWORD_KUAT';
GRANT SELECT, INSERT, UPDATE, DELETE ON kehadiran.* TO 'kehadiran'@'localhost';
FLUSH PRIVILEGES;
EXIT;
```

### 3.3 Ambil kode aplikasi

Salin kode ke `/var/www/kehadiran`, misalnya dengan git:

```bash
sudo git clone https://github.com/ibnuyazid30/Aplikasi-Kehadiran-Peserta-Didik.git /var/www/kehadiran
```

(atau unggah arsip kode lalu ekstrak ke folder yang sama).

Pasang dependensi PHP (tanpa paket pengembangan):

```bash
cd /var/www/kehadiran && sudo composer install --no-dev --optimize-autoloader --no-interaction
```

### 3.4 Import struktur database

Struktur (tabel, trigger) diimport dengan akun root MySQL, karena pembuatan trigger butuh hak
lebih tinggi daripada hak user aplikasi:

```bash
sudo mysql kehadiran < /var/www/kehadiran/database/schema.sql
```

Untuk server uji/pelatihan, data demo bisa dimuat **langsung setelah** `schema.sql`, sebelum
akun Admin dibuat (lihat [bagian 4](#4-data-demo-dan-akun-demo)). Jangan memuat `seed.sql` di
server produksi.

> `schema.sql` menghapus lalu membuat ulang semua tabel. Jangan menjalankannya lagi pada
> database yang sudah berisi data sekolah.

### 3.5 Konfigurasi `.env`

```bash
cd /var/www/kehadiran && sudo cp .env.example .env && sudo nano .env
```

Isi minimal:

```ini
APP_ENV=production
APP_DEBUG=false
APP_URL=https://absensi.sekolah.sch.id

DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=kehadiran
DB_USERNAME=kehadiran
DB_PASSWORD="GANTI_DENGAN_PASSWORD_KUAT"

# Selama HTTPS belum aktif (langkah 3.8) isi false, setelah itu WAJIB true.
SESSION_SECURE_COOKIE=false
```

`APP_DEBUG=false` membuat error tidak tampil di layar. Error dicatat ke
`storage/logs/app-YYYY-MM-DD.log` dan `storage/logs/php-error.log`.

### 3.6 Hak akses folder

Kode hanya bisa dibaca oleh web server (`www-data`). Hanya `storage/` yang bisa ditulis.

```bash
sudo chown -R root:www-data /var/www/kehadiran
```

```bash
sudo find /var/www/kehadiran -type d -exec chmod 750 {} + && sudo find /var/www/kehadiran -type f -exec chmod 640 {} +
```

```bash
sudo chown -R www-data:www-data /var/www/kehadiran/storage && sudo find /var/www/kehadiran/storage -type d -exec chmod 770 {} +
```

```bash
sudo chmod 640 /var/www/kehadiran/.env
```

### 3.7 PHP-FPM dan Nginx

Pengaturan PHP (batas upload 4 MB, kiriman 20 MB untuk PDF statistik bergrafik, memori dompdf,
error tidak tampil di layar):

```bash
sudo cp /var/www/kehadiran/deploy/php/99-kehadiran.ini /etc/php/8.3/fpm/conf.d/
```

```bash
sudo systemctl restart php8.3-fpm
```

Nginx memakai dua file: `snippets/kehadiran-app.conf` (root ke `public/`, `try_files` ke
`index.php`, `fastcgi_pass` ke socket PHP-FPM, blokir file tersembunyi/`.env`/`vendor`/
`storage`, `client_max_body_size`, gzip, header keamanan) dan server block. Sebelum sertifikat
HTTPS ada, pakai server block **HTTP sementara**:

```bash
sudo cp /var/www/kehadiran/deploy/nginx/kehadiran-app.conf /etc/nginx/snippets/
```

```bash
sudo cp /var/www/kehadiran/deploy/nginx/kehadiran-http.conf /etc/nginx/sites-available/kehadiran.conf
```

Ganti `absensi.sekolah.sch.id` di file itu dengan domain sekolah:

```bash
sudo nano /etc/nginx/sites-available/kehadiran.conf
```

Aktifkan situs, nonaktifkan situs bawaan, lalu uji dan muat ulang:

```bash
sudo ln -s /etc/nginx/sites-available/kehadiran.conf /etc/nginx/sites-enabled/ && sudo rm -f /etc/nginx/sites-enabled/default
```

```bash
sudo nginx -t && sudo systemctl reload nginx
```

Bila firewall `ufw` aktif:

```bash
sudo ufw allow OpenSSH && sudo ufw allow 'Nginx Full' && sudo ufw enable
```

Sampai di sini aplikasi sudah bisa dibuka di `http://absensi.sekolah.sch.id`.

### 3.8 HTTPS dengan Let's Encrypt (certbot)

Buat sertifikat dengan metode webroot (Nginx tetap berjalan). `--deploy-hook` memuat ulang
Nginx setiap kali sertifikat diperpanjang:

```bash
sudo certbot certonly --webroot -w /var/www/kehadiran/public -d absensi.sekolah.sch.id --deploy-hook "systemctl reload nginx"
```

Ganti server block sementara dengan server block HTTPS (HTTP otomatis dialihkan ke HTTPS),
lalu sesuaikan domainnya:

```bash
sudo cp /var/www/kehadiran/deploy/nginx/kehadiran.conf /etc/nginx/sites-available/kehadiran.conf && sudo nano /etc/nginx/sites-available/kehadiran.conf
```

```bash
sudo nginx -t && sudo systemctl reload nginx
```

Aktifkan cookie aman: ubah `SESSION_SECURE_COOKIE=true` di `.env`.

```bash
sudo nano /var/www/kehadiran/.env
```

Perpanjangan otomatis sudah dijadwalkan oleh paket certbot (`certbot.timer`). Uji dengan:

```bash
sudo certbot renew --dry-run
```

Setelah HTTPS berjalan stabil, HSTS bisa diaktifkan dengan menghapus tanda `#` pada baris
`Strict-Transport-Security` di `kehadiran.conf`.

Catatan: server block memakai `listen 443 ssl http2;` (format Nginx 1.24 di Ubuntu 24.04). Pada
Nginx 1.25.1 ke atas, Nginx menyarankan format baru `listen 443 ssl;` ditambah `http2 on;`.

### 3.9 Membuat akun Admin pertama

Username Admin ditentukan saat instalasi. Jalankan skrip berikut sebagai `www-data`, lalu
isi username dan password (minimal 8 karakter, tidak tampil saat diketik):

```bash
cd /var/www/kehadiran && sudo -u www-data php bin/buat-admin.php
```

Skrip yang sama dipakai untuk me-reset password Admin yang lupa: masukkan username Admin yang
sudah ada lalu jawab `y`. Penguncian login yang sedang berlaku ikut dibuka.

### 3.10 Backup harian & pembersihan berkala (cron)

Setiap hari pukul 01.30 menjalankan `deploy/backup.sh` (lihat [bagian 9](#9-pembaruan-aplikasi-backup-dan-perawatan)),
lalu pukul 02.15–02.25 menghapus log yang lebih tua dari 90 hari dan file sementara (sisa CSV
import, penguncian login, gambar grafik PDF) yang lebih tua dari 1 hari:

```bash
sudo cp /var/www/kehadiran/deploy/cron/kehadiran /etc/cron.d/kehadiran && sudo chmod 644 /etc/cron.d/kehadiran
```

```bash
sudo mkdir -p /var/backups/kehadiran && sudo chown root:www-data /var/backups/kehadiran && sudo chmod 750 /var/backups/kehadiran
```

Buka `https://absensi.sekolah.sch.id`, login sebagai Admin, lalu lanjut ke
[bagian 5](#5-langkah-pertama-setelah-instalasi).

## 4. Data demo dan akun demo

Untuk server uji atau pelatihan. **Jangan dipakai di produksi**: `seed.sql` mengisi akun
dengan password yang diketahui umum.

```bash
sudo mysql kehadiran < /var/www/kehadiran/database/schema.sql && sudo mysql kehadiran < /var/www/kehadiran/database/seed.sql
```

`seed.sql` harus dimuat pada database yang baru saja diisi `schema.sql`. Bila akun Admin sudah
dibuat lebih dulu, seed gagal karena id akun bentrok. Seed sudah berisi akun `admin`, jadi
`bin/buat-admin.php` tidak perlu dijalankan.

Isi data demo:

- Semester **2025/2026 Genap** (Arsip, 5 Jan–19 Jun 2026): kelas X-1 dan X-2.
- Semester **2026/2027 Ganjil** (Aktif, 13 Jul–19 Des 2026): kelas X-1, XI-1, XI-2.
- 4 guru, 6 mapel, 26 siswa (5 tanpa NIS, 1 pindah, 1 keluar), jam pelajaran Senin–Kamis 8 jam
  dan Jumat 6 jam, jadwal, hari libur.
- Data kehadiran dibangkitkan dari tanggal mulai semester sampai **hari saat seed dimuat**,
  dengan profil kelas XI-1 rajin (100%), X-1 cukup (±80%), XI-2 kurang (±50%).

| Peran | Username | Password | Catatan |
|---|---|---|---|
| Admin | `admin` | `admin123` | |
| Guru: Wali X-1, mengajar Matematika & Fisika | `budisantoso` | `demo123` | |
| Guru: Wali XI-1, mengajar Bahasa Indonesia | `sitirahmawati` | `demo123` | Juga wali X-1 di semester arsip |
| Guru: Wali XI-2, mengajar Bahasa Inggris & Sejarah Indonesia | `agusprasetyo` | `demo123` | |
| Guru: mengajar Biologi, bukan wali kelas | `dewilestari` | `guru123` | Baru di-reset → dipaksa ganti password |
| Sekretaris X-1: Bella (tanpa NIS) | `0101234502` | `demo123` | Username = NISN |
| Sekretaris XI-1: Anisa, Intan | `25260002`, `25260006` | `demo123` | |
| Sekretaris XI-2: Yoga | `25260016` | `demo123` | |
| Sekretaris XI-2: Oktavia | `25260011` | `siswa123` | Akun baru → dipaksa ganti password |
| Sekretaris lama X-2 (semester arsip): Sinta | `25260014` | `demo123` | Nonaktif (sudah diganti), tidak bisa login |

Password default di Pengaturan demo: guru `guru123`, sekretaris `siswa123`.

Beberapa uji (input Sekretaris "hanya hari ini", jadwal hari ini Guru Mapel) hanya bisa
dicoba pada hari sekolah di dalam rentang semester aktif demo (13 Jul–19 Des 2026). Bila server
uji dipasang setelah itu, Admin dapat menggeser tanggal selesai semester aktif di menu
**Semester & Kenaikan → Ubah**, atau membuka semester baru seperti di bagian 6.

## 5. Langkah pertama setelah instalasi

Urutan yang disarankan di server baru (login sebagai Admin):

1. **Pengaturan Sekolah**: isi kop cetak (lihat di bawah), nama dan NIP Kepala Sekolah,
   **Password Default Guru** dan **Password Default Sekretaris** (wajib diisi sebelum
   membuat akun guru/sekretaris), batas hari edit guru, ambang label keaktifan,
   Batas Alpa dan Batas Cabut (siswa yang mencapainya dalam 30 hari terakhir tampil di Beranda
   Wali Kelas dan Admin; 0 = dimatikan).
2. **Mata Pelajaran**: tambah manual atau import CSV (menu **Import CSV**, unduh template dulu).
3. **Guru**: tambah manual atau import CSV. Akun login dibuat otomatis dengan Password Default
   Guru dan wajib ganti password saat login pertama. Bagikan daftar akun lewat
   **Cetak PDF → Daftar Akun**.
4. **Semester & Kenaikan → + Buka Semester Baru**: isi tahun ajaran, semester, tanggal mulai
   dan selesai. Ikuti wizard: tambah kelas (nama, tingkat, wali kelas; satu per satu atau
   sekaligus lewat **Import CSV → Kelas**), atur **Jam Pelajaran**
   dan **Jadwal Pelajaran** (boleh juga diisi para guru, lihat di bawah), import/tambah siswa ke
   kelasnya, lalu **Aktifkan Semester**.
5. **Hari Libur**: masukkan tanggal libur nasional/sekolah (input kehadiran diblokir dan
   tanggal itu tidak dihitung sebagai sesi yang seharusnya diisi). Cara cepat:
   - **Ambil Libur Nasional**: pilih tahun lalu klik tombolnya. Libur nasional dan cuti bersama
     diambil dari kalender publik Google "Hari libur di Indonesia" (server perlu internet; alamat
     lain bisa diatur dengan `HARI_LIBUR_ICS_URL` di `.env`).
   - **Import CSV**: kolom `tanggal; keterangan` (tanggal `YYYY-MM-DD` atau `DD/MM/YYYY`), untuk
     libur khusus sekolah atau server tanpa internet. File dihapus segera setelah dibaca.

   Keduanya tampil dulu di **Pratinjau Hari Libur**: centang tanggal yang benar-benar diliburkan
   sekolah dan ubah keterangan bila perlu, lalu **Simpan yang Dicentang**. Libur nasional tercentang
   otomatis; perayaan, hari Minggu, dan tanggal yang sudah punya data kehadiran tidak. Tanggal yang
   sudah terdaftar tidak ditimpa, tanggal di semester arsip tidak bisa dipilih, dan tanggal
   "(belum pasti)" diberi catatan. Tidak ada pengambilan otomatis terjadwal; periksa juga keputusan
   cuti bersama terbaru dari pemerintah.
6. Wali Kelas login, buka **Sekretaris Kelas**, pilih 1–2 siswa lalu **Generate Akun**.

**Kop cetak PDF.** Semua PDF memakai kop yang sama, diisi di **Pengaturan Sekolah**:

| Isian | Posisi di kop |
|---|---|
| Baris Instansi (mis. `PEMERINTAH PROVINSI ...` lalu `DINAS PENDIDIKAN`) | di atas nama sekolah, satu baris per baris, maks. 5 baris, boleh kosong |
| Nama Sekolah | tengah, huruf besar tebal |
| Alamat (alamat, kecamatan/kota, telepon, pos-el/laman) | di bawah nama sekolah, satu baris per baris, maks. 5 baris |
| Logo Pemerintah Daerah | kiri (PNG/JPG maks. 1 MB, boleh kosong) |
| Logo Sekolah | kanan (PNG/JPG maks. 1 MB) |

Di bawahnya tercetak garis ganda (tebal dan tipis). Tombol **Pratinjau Kop (PDF)** menampilkan
kop dari pengaturan yang sudah disimpan, untuk dicek sebelum mencetak laporan.

**Jam Pelajaran.** Isi satu hari (mis. Senin), lalu pakai **Salin ke** di kartu hari itu untuk
menyalin jumlah jam serta jam mulai/selesai ke hari tertentu atau **Semua hari lain**, ubah
seperlunya (mis. Jumat lebih pendek), kemudian klik **Simpan Jam Pelajaran**. Penyalinan belum
tersimpan sebelum tombol Simpan ditekan.

**Siswa oleh Wali Kelas.** Di tab **Siswa** kelasnya (semester Aktif/Draft), Wali Kelas bisa
**+ Tambah Siswa** (nama, L/P, NIS boleh kosong, NISN 10 digit): siswa baru berstatus Aktif dan
langsung masuk kelas itu, nomor absen diurutkan ulang menurut abjad. NIS/NISN yang sudah dipakai
ditolak dengan menyebut pemilik dan kelasnya (pindah antarkelas tetap lewat Admin). Di **Ubah**,
Wali Kelas juga bisa mengganti status **Aktif / Pindah / Keluar** (dengan konfirmasi; bisa
dikembalikan ke Aktif bila salah). Siswa Pindah/Keluar tidak muncul lagi di input kehadiran, data
kehadiran lamanya tetap tersimpan dan tampil di rekap dengan label statusnya; bila ia sekretaris,
jabatannya dilepas dan akunnya dinonaktifkan. Status Lulus, pemindahan kelas, dan hapus siswa tetap
hanya oleh Admin. Semua perubahan tercatat di audit log.

**Jadwal Pelajaran oleh guru.** Semua akun guru aktif punya menu **Jadwal → Jadwal Pelajaran**
(semester Aktif dan Draft; Arsip hanya baca). **Wali Kelas** bisa mengisi dan mengubah semua slot
kelasnya di semester yang dipilih, dengan mapel dan guru siapa pun. **Guru Mapel** bisa mengisi slot
kosong di kelas mana pun dengan dirinya sendiri (mapel yang ia ampu) serta mengubah/menghapus slot
miliknya; slot guru lain tampil hanya baca. Validasinya sama dengan Admin (mapel diampu, bentrok
jam, jumlah jam, perubahan jadwal di tengah semester). Bila slot diubah orang lain sejak
halaman dibuka, penyimpanan slot itu ditolak dengan permintaan muat ulang. Jam Pelajaran tetap
diatur Admin. Setiap penyimpanan tercatat di audit log.

**Perubahan jadwal di tengah semester (jadwal mingguan).** Di semester **Draft** (dan semester
Aktif yang belum dimulai) perubahan jadwal langsung berlaku. Di semester **Aktif** yang sedang
berjalan, perubahan berlaku mulai **Senin minggu depan**; minggu ini tetap memakai jadwal lama
sampai hari Minggu (di grid tampil "Minggu ini: … — Berubah mulai Senin, …"). Data kehadiran yang
sudah diisi tetap tersimpan dengan jadwal lamanya. Slot yang belum pernah diisi kehadirannya
(mis. salah input atau perubahan yang belum berlaku) langsung berubah. Perubahan yang belum
berlaku bisa diubah lagi atau dibatalkan dengan memilih kembali isi minggu ini. Setelah slot lama
berakhir, kehadirannya tidak bisa diubah Guru Mapel atau Sekretaris; Wali Kelas dan Admin tetap
bisa mengoreksi. Jadwal Hari Ini, input kehadiran, rekap (harian, mingguan, matriks, per mapel),
dan statistik memakai jadwal yang berlaku pada tanggalnya; salin jadwal ke semester baru memakai
jadwal terakhir. Bila semester berakhir sebelum Senin depan, jadwal tidak bisa diubah lagi.
Contoh: Budi pindah dari Senin jam 1–2 ke Kamis jam 6–7 → kosongkan/ganti Senin 1–2 dan isi
Kamis 6–7; keduanya berlaku Senin depan, Senin lalu tetap tercatat jam Budi.

**Salin kehadiran ke jam berikutnya (Guru Mapel).** Di Jadwal Mengajar, bila seorang guru mengajar
dua jam berurutan di kelas yang sama (mis. Biologi XI-2 jam ke-3 dan ke-4) dan jam sebelumnya sudah
diisi, kartu jam berikutnya menampilkan **Salin dari Jam ke-n**. Tombol ini membuka form jam tersebut
dengan status S/I/A/D/C dan keterangan dari jam sebelumnya; periksa lalu klik **Simpan**. Tombol hanya
muncul bila jam tujuan belum diisi atau baru diisi Sekretaris.

**Rekap Kehadiran** (Admin semua kelas, Wali Kelas kelasnya sendiri) punya tab **Rekap Ringkas**,
**Rekap Harian** (satu tanggal: jam ke-1…n beserta jam & mapel, status harian, jumlah jam dan
keterangan; bawaannya hanya siswa yang tidak hadir), **Rekap Mingguan** (Senin s.d. Jumat/Sabtu,
tiap hari dirinci per jam + status harian, total jam S/I/A/D/C dan hari tidak hadir),
**Rekap Bulanan (Matriks)**, dan **Cabut Terbanyak**; semuanya bisa dicetak PDF A4/F4.
Setiap tombol cetak PDF (rekap, rekap per mapel, cetak daftar, laporan statistik) punya pilihan
**Orientasi** Portrait/Landscape; bawaannya landscape untuk Rekap Ringkas, Mingguan, dan Matriks
(tabel lebar dikecilkan agar muat bila dicetak portrait) dan portrait untuk yang lain.

## 6. Cara mengganti semester

Data semester lama tidak dihapus. Begitu semester baru diaktifkan, semester lama otomatis
menjadi **Arsip** (hanya baca): rekap, statistik, dan PDF-nya tetap bisa dibuka lewat pemilih
semester.

1. Buka **Semester & Kenaikan → + Buka Semester Baru**. Isi tahun ajaran (mis. `2026/2027`),
   semester (Ganjil/Genap), tanggal mulai, dan tanggal selesai. Semester dibuat berstatus
   **Draft**, dan wizard terbuka.
2. **Salin dari Semester Sebelumnya → Pilih Data yang Disalin**: centang yang ingin disalin
   (kelas + wali kelas, anggota kelas, sekretaris, jam pelajaran, jadwal).
   - Ganjil → Genap (tahun ajaran sama): semua opsi tercentang secara default. Biasanya cukup
     disalin semua, lalu langsung ke langkah 6.
   - Genap → Ganjil (ganti tahun ajaran): kelas, anggota kelas, sekretaris, dan jadwal tidak
     tercentang, karena siswa naik kelas. Jam pelajaran boleh disalin.
3. **Kelas Semester Baru**: tambah kelas satu per satu (**+ Tambah Kelas**) atau banyak sekaligus
   lewat tombol **Import CSV** di halaman Data Kelas (kolom `nama; tingkat; wali_kelas`; tingkat
   7–12 atau VII–XII; wali kelas = NIP guru, atau username bila guru tanpa NIP, boleh kosong).
   Kelas dicocokkan dengan nama di semester tujuan: yang sudah ada diperbarui tingkat dan walinya.
   Sistem tidak mengisi nama atau tingkat kelas secara otomatis. Atur juga **Jam Pelajaran** dan **Jadwal**.
4. **Kenaikan Kelas** (hanya saat ganti tahun ajaran): lihat [bagian 7](#7-cara-melakukan-kenaikan-kelas).
   **Guru ganti mapel di semester baru**: ubah **Mapel Diampu** di Data Guru → Ubah (maks. 2). Jadwal
   semester lama tidak diubah, jadi rekap dan riwayat semester itu tetap memakai mapel lama; aplikasi
   menampilkan peringatan berisi semester yang masih memakai mapel lama. Saat menyalin jadwal ke
   semester baru, slot mapel lama tidak ikut disalin; slot yang terlanjur ada di semester baru tampil
   "(guru tidak lagi mengampu mapel ini)" di Jadwal Pelajaran dan cukup diganti. Guru yang sudah
   punya jadwal tetap tidak bisa dihapus (nonaktifkan bila keluar).
5. **Guru & Siswa Baru**: tambah guru/siswa baru secara manual atau import CSV, dan tempatkan
   siswa baru di kelasnya (tombol **Siswa Tanpa Kelas** membantu menemukan yang belum punya kelas).
6. **Aktifkan Semester**. Tombol hanya bisa ditekan bila syarat terpenuhi (ada kelas, dan saat
   ganti tahun ajaran kenaikan kelas sudah diproses tanpa siswa aktif yang belum punya tujuan).
   Setelah dikonfirmasi, semester lama menjadi Arsip.

Semester Draft yang belum diaktifkan bisa dilanjutkan kapan saja lewat tombol
**Lanjutkan Wizard** di daftar semester.

## 7. Cara melakukan kenaikan kelas

Dilakukan di wizard semester baru (ganti tahun ajaran), langkah **Kenaikan Kelas**, setelah
kelas-kelas semester baru dibuat.

1. Klik **Atur Kenaikan Kelas**. Tabel menampilkan setiap kelas lama, jumlah siswanya, dan
   dropdown **Kelas Tujuan**. Semua dropdown **kosong** ("-- Pilih Kelas Tujuan --"); sistem
   tidak menebak tujuan dari nama kelas. Pilih kelas tujuan atau **Lulus** untuk setiap kelas
   lama. Kelas tujuan yang belum ada bisa dibuat dengan **+ Tambah Kelas Baru** tanpa keluar
   dari halaman ini.
2. Untuk siswa yang tujuannya berbeda dari kelasnya (tinggal kelas, pindah, keluar, atau
   dipisah ke kelas lain), klik **Atur per Siswa** pada kelas lama itu. Pilihan per siswa:
   kelas di semester baru, **Tinggal Kelas** (kelas dengan tingkat yang sama), **Lulus**,
   **Pindah**, atau **Keluar**. Pilihan per siswa selalu mengalahkan pilihan per kelas.
3. Simpan. Progres tersimpan sebagai **draft**, jadi bisa ditinggal (bahkan logout) lalu
   dilanjutkan nanti. Penghitung **"X siswa belum memiliki tujuan"** menunjukkan sisa
   pekerjaan.
4. Klik **Ringkasan & Proses**: periksa jumlah siswa per kelas tujuan, lulus, tinggal kelas,
   dan pindah/keluar, lalu konfirmasi **Proses**. Sistem membuat data anggota kelas di
   semester baru, mengubah status siswa yang lulus/pindah/keluar, dan menghitung ulang nomor
   absen dalam satu transaksi, serta mencatatnya di audit log.
5. Bila draft diubah setelah diproses, proses ulang dari halaman ringkasan. Semester baru baru
   bisa diaktifkan bila hasil proses terbaru tidak menyisakan siswa aktif tanpa tujuan.

## 8. Alternatif: Apache

Bila server memakai Apache 2.4, gunakan `deploy/apache/kehadiran.conf` (VirtualHost HTTP → HTTPS,
document root `public/`, PHP lewat PHP-FPM) dan `public/.htaccess` (mod_rewrite ke `index.php`,
blokir file tersembunyi dan file konfigurasi, header keamanan, gzip, cache aset).

```bash
sudo apt install -y apache2
```

```bash
sudo a2enmod rewrite headers deflate expires ssl proxy_fcgi setenvif && sudo a2dissite 000-default
```

```bash
sudo cp /var/www/kehadiran/deploy/apache/kehadiran.conf /etc/apache2/sites-available/ && sudo nano /etc/apache2/sites-available/kehadiran.conf
```

Sebelum sertifikat ada, buat sertifikat dulu dengan certbot webroot (seperti 3.8, dengan
`--deploy-hook "systemctl reload apache2"`) memakai `deploy/apache/kehadiran-http.conf`
(VirtualHost HTTP saja, butuh `SESSION_SECURE_COOKIE=false` selama dipakai), lalu ganti ke
`kehadiran.conf`. Lalu:

```bash
sudo a2ensite kehadiran && sudo apache2ctl configtest && sudo systemctl reload apache2
```

Sembunyikan versi Apache dari header `Server`: ubah `ServerTokens Prod` dan
`ServerSignature Off` di `/etc/apache2/conf-available/security.conf`, lalu muat ulang Apache.

Di hosting yang tidak memberi akses ke VirtualHost, arahkan document root (domain/subdomain)
ke folder `public/`. File `.htaccess` di folder induk menolak semua akses sebagai pengaman bila
document root salah diarahkan ke folder aplikasi.

## 9. Pembaruan aplikasi, backup, dan perawatan

**Pembaruan otomatis** (untuk instalasi hasil `git clone`):

```bash
sudo bash /var/www/kehadiran/deploy/update.sh
```

Skrip ini berurutan: backup database ke `/var/backups/kehadiran/NAMADB-TANGGAL-JAM.sql.gz`
(10 terakhir disimpan) → `git pull --ff-only` → `composer install --no-dev` → penyesuaian
struktur database → mengatur ulang hak akses folder → memasang ulang jadwal cron (3.10) →
reload PHP-FPM dan web server. Bila `git pull` membawa versi baru `update.sh`, langkah sesudahnya
otomatis dijalankan dengan versi baru.

> **Sekali saja:** server yang diperbarui dari versi sebelum fitur backup harian masih menjalankan
> `update.sh` versi lama, sehingga jadwal backup belum terpasang. Jalankan `update.sh` **dua kali**
> (yang kedua memasang cron backup), lalu uji dengan `sudo bash /var/www/kehadiran/deploy/backup.sh`. Bila satu
langkah gagal, skrip berhenti (backup gagal = kode tidak disentuh). `schema.sql` **tidak pernah**
dijalankan oleh skrip ini; penyesuaian struktur hanya berupa `ALTER` kecil yang aman diulang dan
tidak menghapus data (saat ini: jenis import `kelas` pada `import_log.jenis`; kolom
`berlaku_mulai`/`berlaku_sampai` pada `jadwal` dan penggantian unique key jadwal dengan index biasa,
jadwal lama tetap berlaku sepanjang semester).
Folder lain: tambahkan `--dir=FOLDER`. Log ada di `/var/log/kehadiran-install.log`.

**Pembaruan manual** (backup dulu, lihat di bawah):

```bash
cd /var/www/kehadiran && sudo git pull && sudo composer install --no-dev --optimize-autoloader --no-interaction
```

```bash
sudo chown -R root:www-data /var/www/kehadiran && sudo chown -R www-data:www-data /var/www/kehadiran/storage && sudo systemctl reload php8.3-fpm
```

Pada pembaruan manual, jalankan juga penyesuaian struktur database (aman diulang):

```bash
sudo mysql kehadiran -e "ALTER TABLE import_log MODIFY jenis ENUM('guru','siswa','mapel','kelas') NOT NULL"
```

Dan, sekali saja bila kolom `berlaku_mulai` belum ada di tabel `jadwal` (cek dengan
`sudo mysql kehadiran -e "SHOW COLUMNS FROM jadwal LIKE 'berlaku%'"`):

```bash
sudo mysql kehadiran -e "ALTER TABLE jadwal ADD COLUMN berlaku_mulai DATE NULL AFTER guru_id, ADD COLUMN berlaku_sampai DATE NULL AFTER berlaku_mulai, ADD KEY idx_jadwal_slot_kelas (semester_id, kelas_id, hari, jam_ke), ADD KEY idx_jadwal_slot_guru (semester_id, guru_id, hari, jam_ke), DROP INDEX uk_jadwal_kelas, DROP INDEX uk_jadwal_guru"
```

**Backup harian otomatis.** Cron (3.10) menjalankan `deploy/backup.sh` setiap hari pukul 01.30.
Hasilnya di `/var/backups/kehadiran/` (folder lain: isi `BACKUP_DIR` di `.env`):

| File | Isi | Disimpan |
|---|---|---|
| `NAMADB-harian-TANGGAL-JAM.sql.gz` | seluruh database | 14 hari |
| `NAMADB-berkas-TANGGAL-JAM.tar.gz` | `.env` dan `storage/uploads/` (logo) | 14 hari |
| `NAMADB-TANGGAL-JAM.sql.gz` | database sebelum `update.sh` | 10 terakhir |

Folder dan file hanya bisa dibaca root dan grup `www-data` (aplikasi). Log ada di
`/var/log/kehadiran-backup.log`. Backup manual kapan saja:

```bash
sudo bash /var/www/kehadiran/deploy/backup.sh
```

Admin dapat melihat dan mengunduh backup di menu **Sistem → Backup** (wajib memasukkan ulang
password; setiap unduhan dicatat di audit log). **Simpan salinan di luar server secara berkala**
(mis. unduh seminggu sekali ke flashdisk atau penyimpanan awan sekolah): backup di server ikut
hilang bila server rusak. Beranda Admin menampilkan peringatan bila backup terakhir gagal, belum
pernah berjalan, atau sudah lebih dari 2 hari.

**Pemulihan** (database ditimpa isi backup; lakukan di luar jam sekolah):

```bash
gunzip -c /var/backups/kehadiran/kehadiran-harian-TANGGAL-JAM.sql.gz | sudo mysql kehadiran
```

Berkas (`.env`, logo), bila perlu:

```bash
sudo tar -C /var/www/kehadiran -xzf /var/backups/kehadiran/kehadiran-berkas-TANGGAL-JAM.tar.gz
```

**Log**: error aplikasi di `storage/logs/app-YYYY-MM-DD.log`, error PHP di
`storage/logs/php-error.log`, akses dan error web server di
`/var/log/nginx/kehadiran.*.log`, backup di `/var/log/kehadiran-backup.log`. Cron di 3.10 menghapus log yang lebih tua dari 90 hari.

**Cache statistik** disimpan di `storage/cache/` paling lama 10 menit dan otomatis dihapus
setiap ada input kehadiran. Perubahan lain (jadwal, hari libur, pengaturan ambang) terlihat di
Statistik paling lambat 10 menit kemudian.

## 10. Pemecahan masalah

| Gejala | Penyebab dan solusi |
|---|---|
| Login selalu gagal dengan "419 Sesi Kedaluwarsa" | Situs dibuka lewat `http://` padahal `SESSION_SECURE_COOKIE=true`, sehingga browser tidak mengirim cookie sesi. Pakai HTTPS, atau isi `false` hanya selama uji tanpa HTTPS. |
| "Kesalahan Server" (500) | Lihat `storage/logs/app-*.log`. Penyebab umum: `DB_*` di `.env` salah, atau `storage/` tidak bisa ditulis `www-data` (ulangi 3.6). |
| Halaman putih / 502 Bad Gateway | PHP-FPM tidak berjalan atau socket berbeda. Cek `systemctl status php8.3-fpm` dan `fastcgi_pass` di `kehadiran-app.conf`. |
| "Folder vendor/ belum ada" / error autoload | Jalankan `composer install --no-dev` (3.3). |
| 413 Request Entity Too Large | File melebihi batas Nginx/Apache (20 MB). CSV maksimal 2 MB, logo 1 MB. |
| Akun terkunci 15 menit | 5 kali salah password dari perangkat yang sama. Tunggu 15 menit (bila lupa password, minta Admin atau Wali Kelas me-reset ke password default). Admin yang terkunci: jalankan `bin/buat-admin.php` (3.9), yang juga membuka semua penguncian. |
| Admin lupa password | Jalankan `bin/buat-admin.php` dengan username Admin yang ada, jawab `y`. |
| Tidak bisa membuat akun guru/sekretaris | Password Default Guru/Sekretaris belum diatur di **Pengaturan Sekolah**. |
| Jam di aplikasi tidak sesuai | Atur zona waktu di **Pengaturan Sekolah** (WIB Asia/Jakarta, WITA Asia/Makassar, WIT Asia/Jayapura). |
| `install.sh`/`update.sh` berhenti dengan "GAGAL pada langkah: …" | Baca bagian akhir `/var/log/kehadiran-install.log`, perbaiki penyebabnya, lalu jalankan ulang skrip (aman dijalankan ulang). |
| `install.sh` memberi peringatan "certbot gagal" | Domain belum mengarah ke IP server atau port 80 tertutup. Aplikasi berjalan lewat HTTP; setelah DNS siap jalankan `sudo bash deploy/install.sh --https-saja`. |
| `update.sh`: "git pull gagal" | Ada perubahan lokal pada file aplikasi. Lihat `sudo git -C /var/www/kehadiran status`, kembalikan perubahan itu, lalu ulangi. |
| Import `schema.sql` gagal pada trigger | Import dengan akun root MySQL (`sudo mysql ...`), bukan user aplikasi. |

## 11. Skenario uji manual

Daftar skenario uji per peran (Admin, Wali Kelas, Guru Mapel, Sekretaris, keamanan), termasuk
seluruh uji wajib spesifikasi, ada di [`docs/SKENARIO_UJI.md`](docs/SKENARIO_UJI.md). Skenario
memakai data dan akun demo dari [bagian 4](#4-data-demo-dan-akun-demo). File CSV uji (berisi
baris valid dan baris error) ada di `database/contoh_csv/`.

Selain uji manual, aplikasi punya **tes otomatis** (PHPUnit) untuk aturan inti: jadwal mingguan,
rumus rekap, peringatan siswa perlu perhatian, aturan input kehadiran, trigger database, login/CSRF,
dan hak akses per peran.
Jalankan di komputer pengembang (bukan server produksi) dengan `composer test`; tes juga berjalan
otomatis di GitHub untuk setiap pull request. Cara menyiapkan database uji ada di
[`docs/TEKNIS.md` bagian 11](docs/TEKNIS.md#11-tes-otomatis).
