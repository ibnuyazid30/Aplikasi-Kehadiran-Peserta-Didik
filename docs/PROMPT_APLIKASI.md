# Prompt Aplikasi: Sistem Kehadiran Siswa

Dokumen ini berisi prompt untuk membangun ulang aplikasi ini dengan bantuan AI. Isinya disusun dari kode dan dokumentasi yang ada di repo.

**Cara pakai**

1. Salin semua teks di bawah garis **MULAI PROMPT** sampai **AKHIR PROMPT**.
2. Tempel ke AI pembuat kode (misalnya Claude Code) di folder proyek yang kosong.
3. Minta AI mengerjakan satu tahap pada satu waktu (bagian 18), lalu periksa hasilnya sebelum lanjut.

Untuk AI yang hanya menerima teks pendek, pakai **Versi singkat** di akhir dokumen.

---

## MULAI PROMPT

Kamu adalah pengembang web senior. Bangun aplikasi web **Sistem Kehadiran Siswa** untuk SMP/SMA/SMK sesuai spesifikasi ini. Ikuti aturan bisnisnya persis. Bila ada yang belum jelas, tanyakan dulu, jangan menebak.

## 1. Tujuan dan prinsip

- Mencatat kehadiran siswa **harian** dan **per jam pelajaran**, lalu mengolahnya menjadi rekap, statistik, dan PDF.
- Seluruh antarmuka, pesan, dan dokumentasi berbahasa Indonesia, dengan format tanggal Indonesia.
- Zona waktu bawaan `Asia/Jakarta`, bisa diubah di Pengaturan.
- Data kehadiran hanya menyimpan siswa yang **tidak hadir**. Siswa tanpa catatan pada sesi yang sudah terisi berarti Hadir.
- "Belum diisi" harus selalu dibedakan dari "semua hadir".
- Data semester lama tidak boleh berubah.

## 2. Teknologi

- PHP 8.3 **native** dengan pola MVC sederhana, tanpa framework. Namespace `App\` (PSR-4) dari folder `app/`.
- MySQL 8.0.16+ atau MariaDB 10.6+, diakses lewat PDO dengan prepared statement asli (`ATTR_EMULATE_PREPARES = false`).
- Paket Composer: `dompdf/dompdf`, `vlucas/phpdotenv`; `phpunit/phpunit` untuk pengembangan.
- Bootstrap 5.3 dan Chart.js disimpan lokal (bukan CDN), JavaScript biasa tanpa framework.
- Server: Ubuntu 24.04, Nginx atau Apache, PHP-FPM, cron.

Struktur folder:

```
app/Core         router, request, response, session, database, auth, csrf, view, menu
app/Middleware   auth, guest, role, akses, bukan_arsip, csrf
app/Controllers  controller tipis, dikelompokkan per peran
app/Models       query per tabel
app/Services     aturan bisnis (kehadiran, rekap, statistik, import, kenaikan, PDF, backup)
app/Views        template PHP
bin/             perintah terminal
config/          konfigurasi dan daftar route
database/        schema.sql, seed.sql, contoh CSV
deploy/          install, update (termasuk perubahan struktur database), backup, konfigurasi server
public/          satu-satunya document root
storage/         log, cache, upload, file import sementara
tests/           Unit, Database, Http
```

## 3. Peran dan hak akses

| Peran | Asal hak akses | Prioritas input |
|---|---|---|
| Admin | Akun bertipe `admin` | 3 |
| Wali Kelas | Guru yang menjadi wali sebuah kelas di semester aktif | 3 |
| Guru Mapel | Guru yang punya baris jadwal di semester aktif | 2 |
| Sekretaris | Akun siswa yang ditunjuk sebagai sekretaris kelas di semester aktif dan masih anggota kelas itu | 1 |

- Peran guru **tidak disimpan** di akun, tetapi dihitung dari data semester aktif. Satu guru bisa menjadi Wali Kelas sekaligus Guru Mapel, dan menunya digabung.
- Sesi hanya menyimpan ID pengguna. Peran dibaca ulang dari database pada setiap permintaan.
- Guru yang pernah menjadi wali atau mengajar tetap bisa membuka Rekap semester arsip miliknya.

Menu:

- **Semua:** Beranda, Ganti Password, Logout.
- **Admin**
  - Data Induk: Guru, Mata Pelajaran, Siswa, Import CSV
  - Semester: Semester & Kenaikan, Kelas, Jam Pelajaran, Jadwal Pelajaran, Hari Libur
  - Kehadiran: Koreksi Kehadiran, Rekap Kehadiran, Rekap per Mapel, Statistik, Cetak PDF
  - Sistem: Pengaturan Sekolah, Manajemen Akun, Backup
- **Wali Kelas:** Data Kehadiran, Siswa, Sekretaris Kelas.
- **Guru Mapel:** Jadwal Hari Ini, Riwayat Input.
- **Semua guru:** Jadwal Pelajaran; Rekap bila pernah menjadi wali atau mengajar.
- **Sekretaris:** Kehadiran Hari Ini.

Route utama: `/login`, `/`, `/ganti-password`, `/admin/...`, `/kelas/{kelas}/kehadiran|siswa|sekretaris`, `/jadwal-pelajaran`, `/mengajar`, `/mengajar/riwayat`, `/sekretaris`, `/rekap`, `/rekap/mapel`.

## 4. Akun dan login

- Login memakai **username dan password**, bukan email.
- Gagal 5 kali untuk pasangan username dan IP yang sama: terkunci 15 menit. Pesannya sama untuk username yang salah maupun password yang salah, disertai sisa percobaan.
- Hanya akun aktif dengan guru/siswa berstatus aktif yang bisa login. Akun yang dinonaktifkan saat sedang login langsung dikeluarkan.
- Akun guru dibuat otomatis saat guru ditambahkan:
  - username dari nama, huruf kecil tanpa spasi, ditambah angka bila sudah dipakai;
  - pola username: 3–50 karakter, huruf kecil, angka, titik, garis bawah, minimal satu huruf;
  - password awal memakai Password Default Guru.
- Username sekretaris adalah NIS, atau NISN bila NIS kosong, dan ikut berubah bila NIS/NISN diubah. Password awalnya Password Default Sekretaris.
- Pengguna dengan password default **wajib menggantinya** sebelum membuka halaman lain.
- Password baru: password lama harus benar, minimal 5 karakter, maksimal 72 byte, konfirmasi sama, dan tidak sama dengan password default.
- Admin pertama dibuat atau di-reset lewat terminal (`php bin/buat-admin.php`), minimal 8 karakter, dan menolak password yang mudah ditebak.
- Manajemen Akun: cari, filter tipe dan status, reset ke password default (kecuali akun admin), aktif/nonaktifkan (kecuali akun sendiri), 25 baris per halaman.

## 5. Modul Admin

### 5a. Guru
- Nama wajib, NIP opsional tetapi 18 digit dan unik, email opsional, mata pelajaran yang diampu 1 sampai 2.
- Tidak bisa dihapus bila punya jadwal, pernah menjadi wali, atau pernah mengisi kehadiran. Sarankan menonaktifkan.
- Melepas mapel yang masih dipakai jadwal diperbolehkan, dengan peringatan daftar semesternya.

### 5b. Mata Pelajaran
- Kode unik (huruf besar, angka, titik, garis bawah, tanda hubung; maksimal 20) dan nama.
- Tidak bisa dihapus bila dipakai jadwal atau diampu guru.

### 5c. Kelas (per semester)
- Nama maksimal 30 karakter dan unik per semester, tingkat VII sampai XII, wali kelas opsional.
- Satu guru hanya boleh menjadi wali satu kelas dalam satu semester.
- Tidak bisa dihapus bila punya anggota atau data kehadiran.

### 5d. Siswa
- Nama, jenis kelamin, NISN 10 digit wajib dan unik, NIS opsional (angka, maksimal 20, unik), kelas, status Aktif/Pindah/Lulus/Keluar.
- Daftar per semester dengan pencarian dan filter kelas, tanpa kelas, tanpa NIS, dan status.
- Nomor absen dihitung otomatis menurut abjad setiap kali anggota berubah.
- Pindah kelas melepas jabatan sekretaris.
- Tidak bisa dihapus bila punya data kehadiran atau ada di semester arsip.

### 5e. Import CSV

| Jenis | Kolom | Dicocokkan dengan |
|---|---|---|
| Guru | `nama;nip;email;username;kode_mapel_1;kode_mapel_2` | NIP, atau username bila NIP kosong |
| Siswa | `nama;jenis_kelamin;nis;nisn;kelas` | NISN |
| Mapel | `kode;nama` | kode |
| Kelas | `nama;tingkat;wali_kelas` | nama kelas dalam semester |

- File `.csv` UTF-8, maksimal 2 MB dan 2.000 baris. Pemisah koma atau titik koma dideteksi otomatis, BOM dibuang, baris kosong diabaikan.
- Alur: unggah → pratinjau per baris (Baru/Update/Error beserta alasannya) → proses → hasil.
- Saat diproses, data divalidasi ulang. Baris valid disimpan dalam satu transaksi, baris gagal bisa diunduh sebagai CSV dengan kolom alasan.
- Import siswa dan kelas meminta semester tujuan (Aktif atau Draft).
- Wali kelas ditulis sebagai NIP atau username. Kolom kosong mempertahankan wali lama. Pertukaran wali dalam satu file harus berhasil.
- Sediakan template CSV, riwayat import, dan pembersihan otomatis file sementara yang lebih tua dari 24 jam.

### 5f. Jam Pelajaran (per semester)
- 5 atau 6 hari sekolah, 1 sampai 10 jam per hari. Jam selesai harus setelah jam mulai dan tidak tumpang tindih.
- Tombol "Salin ke" hari lain atau semua hari. Hasil salinan baru tersimpan setelah tombol Simpan ditekan.
- Jam yang masih dipakai jadwal tidak bisa dihapus.

### 5g. Jadwal Pelajaran
- Bentuk grid per kelas: baris jam, kolom hari. Tiap sel dipilih dari pasangan mapel dan guru aktif yang mengampunya.
- Tolak bila guru bentrok dengan kelas lain pada hari, jam, dan rentang tanggal yang sama. Bila satu sel salah, tidak ada yang disimpan.
- Bila orang lain mengubah jadwal yang sama lebih dulu, tolak simpanan dan minta muat ulang.
- **Semester Draft atau belum mulai:** perubahan langsung berlaku.
- **Semester sedang berjalan:** perubahan berlaku mulai **Senin depan**.
  - Slot yang sudah punya data kehadiran diakhiri pada hari Minggu (`berlaku_sampai`), lalu dibuat baris baru (`berlaku_mulai`).
  - Slot tanpa data kehadiran langsung berubah.
  - Memilih kembali isi minggu ini membatalkan perubahan yang belum berlaku.
  - Bila Senin depan melewati akhir semester, jadwal tidak bisa diubah.
- **Arsip:** hanya baca.
- Wali Kelas boleh mengubah semua slot kelasnya. Guru Mapel hanya slot kosong atau miliknya, dengan dirinya sebagai guru dan mapel yang ia ampu.
- Semua fitur lain memakai jadwal yang berlaku pada tanggal yang dilihat.

### 5h. Hari Libur
- Tambah manual, ambil libur nasional dari kalender iCal Google "Hari libur di Indonesia" (alamatnya bisa diganti lewat `.env`), atau import CSV `tanggal;keterangan` (`YYYY-MM-DD` atau `DD/MM/YYYY`).
- Libur nasional dan CSV melewati pratinjau dengan kotak centang dan keterangan yang bisa diubah.
- Libur nasional tercentang otomatis. Perayaan biasa, hari Minggu, dan tanggal yang sudah punya data kehadiran tidak tercentang.
- Tanggal yang sudah terdaftar tidak ditimpa. Tanggal di semester arsip tidak bisa diubah.
- Beri peringatan bila tanggal sudah punya data kehadiran atau ditandai "belum pasti".

### 5i. Pengaturan Sekolah
- Kop instansi, nama sekolah (wajib), alamat, logo sekolah, logo pemda, nama dan NIP kepala sekolah, zona waktu, password default guru dan sekretaris (disimpan sebagai hash).
- Batas hari edit Guru Mapel (bawaan 3, rentang 0–60).
- Ambang Rajin (bawaan 90) dan Cukup (bawaan 70, harus lebih kecil dari Rajin).
- Batas "perlu perhatian": alpa (bawaan 3 hari, 0–30) dan cabut (bawaan 4 jam, 0–100). Nilai 0 mematikan.
- Logo PNG/JPG maksimal 1 MB, periksa MIME, beri nama acak, simpan di luar `public/`.

### 5j. Koreksi Kehadiran
- Admin bisa mengisi dan mengoreksi kehadiran semua kelas pada semester aktif.

### 5k. Cetak PDF
- Daftar guru, daftar siswa per kelas, dan daftar akun (tanpa password) untuk guru, sekretaris, atau keduanya.
- Pratinjau kop surat.

## 6. Semester dan kenaikan kelas

- Status: **Draft → Aktif → Arsip**. Hanya boleh ada satu semester aktif.
- Tahun ajaran berformat `2026/2027` (berurutan), semester Ganjil atau Genap, kombinasinya unik, tanggal tidak tumpang tindih dengan semester lain.
- Draft bisa diubah seluruhnya, Aktif hanya tanggalnya, Arsip tidak bisa diubah. Hanya Draft tanpa kehadiran yang bisa dihapus.

**Salin dari semester sebelumnya:** kelas dan wali, anggota kelas, sekretaris, jam pelajaran, jadwal.
- Anggota membutuhkan kelas; sekretaris membutuhkan anggota; jadwal membutuhkan kelas dan jam pelajaran.
- Bagian yang sudah terisi dilewati. Hanya siswa aktif, guru aktif, dan mapel yang masih diampu yang disalin.
- Tahun ajaran sama: semua tercentang. Ganti tahun ajaran: hanya jam pelajaran yang tercentang.

**Kenaikan kelas (hanya saat ganti tahun ajaran):**
- Tiap kelas asal punya dropdown tujuan yang **kosong** ("-- Pilih Kelas Tujuan --"). Aplikasi tidak menebak tujuan.
- Tujuan bisa berupa kelas baru atau Lulus. Kelas baru bisa dibuat langsung dari halaman ini.
- Pilihan per siswa (kelas tertentu, Tinggal Kelas, Lulus, Pindah, Keluar) mengalahkan pilihan kelasnya.
- Pilihan tersimpan sebagai draft. Tampilkan jumlah siswa yang belum punya tujuan.
- Halaman Ringkasan, lalu proses dalam satu transaksi. Bila pilihan berubah setelahnya, proses harus diulang.

**Aktivasi:** semester harus punya kelas. Bila ganti tahun ajaran, kenaikan harus sudah diproses dan tidak ada siswa tanpa tujuan. Semester aktif lama otomatis menjadi Arsip.

## 7. Statistik (Admin)

Filter: semester, tanggal dari–sampai, tingkat, kelas. Perhitungan tidak melewati hari ini, dan jam hari ini baru dihitung setelah selesai.

**Tab Keaktifan Pengisian**
- Kartu: persen jam terisi, persen harian terisi, jumlah belum diisi, persen tepat waktu (diisi pada tanggal yang sama), akun yang belum login atau belum ganti password.
- Peringkat kelas dengan label Rajin, Cukup, atau Kurang.
- Komposisi pengisi (guru, sekretaris, wali/admin), keaktifan tiap guru mapel, tren mingguan.
- Daftar sesi yang belum diisi, 50 per halaman, dengan filter.

**Tab Rekap Absensi**
- Kartu hari ini, kehadiran per kelas (beri catatan bila pengisian di bawah 70%) dan per tingkat.
- Tren harian, mingguan, bulanan; komposisi status; pola per hari; pola per jam untuk Cabut dan Alpa.
- 10 siswa dengan alpa terbanyak dan 10 dengan cabut terbanyak, masing-masing menuju riwayat siswa.

**Ekspor**
- 11 tabel CSV: peringkat kelas, guru, tren pengisian, belum diisi, kehadiran kelas, tingkat, tren kehadiran, pola hari, pola jam, alpa, cabut. Pemisah titik koma, UTF-8 dengan BOM.
- PDF laporan dengan gambar grafik PNG dari browser (maksimal 8 gambar, masing-masing 1,5 MB, divalidasi di server).

Gunakan agregasi SQL dan cache 10 menit yang dihapus setiap kali kehadiran berubah.

## 8. Wali Kelas

- Hanya kelasnya sendiri; kelas lain menghasilkan 403. Semua aksi ubah hanya di semester aktif.
- **Data Kehadiran:** pilih tanggal, lihat sesi harian dan semua jam, isi atau koreksi tanpa batas hari selama masih dalam semester.
- **Verifikasi:** menandai input Sekretaris sebagai sudah diverifikasi. Setelah itu Sekretaris tidak bisa mengubahnya.
- **Siswa:** tambah siswa ke kelasnya, ubah nama, jenis kelamin, NIS, NISN, dan status Aktif/Pindah/Keluar. Status Lulus, pindah kelas, dan hapus hanya untuk Admin.
- Bila NIS/NISN sudah dipakai, sebutkan pemilik dan kelasnya lalu sarankan menghubungi Admin.
- Status Pindah atau Keluar melepas jabatan sekretaris dan menonaktifkan akunnya.
- **Riwayat** ketidakhadiran per siswa.
- **Sekretaris:** maksimal 2 per kelas. Aksi: Jadikan Sekretaris & Generate Akun (akun lama diaktifkan kembali dan di-reset), Lepas (akun dinonaktifkan), Reset Password.

## 9. Guru Mapel

- Jadwal mengajar per tanggal, bisa mundur sebanyak batas hari edit.
- Hanya mengisi kehadiran **per jam** pada slot jadwal miliknya.
- Status slot: Belum diisi, Diisi Sekretaris, Sudah diisi Guru, Dikoreksi Wali Kelas, Dikoreksi Admin.
- **Salin dari Jam ke-n:** mengambil isian jam sebelumnya di kelas yang sama milik guru itu. Hanya untuk jam yang belum diisi atau baru diisi Sekretaris, dan baru tersimpan setelah Simpan.
- Riwayat Input, 25 per halaman.

## 10. Sekretaris

- Hanya kelasnya sendiri dan hanya **hari ini**. Bisa mengisi harian dan per jam. NIS dan NISN tidak ditampilkan.
- **Ringkasan Hari Ini:** jumlah hadir dan tidak hadir, daftar nomor absen, nama, dan status, cabut per jam, serta jumlah jam terisi dari jam yang sudah selesai. Keterangan siswa tidak ditampilkan.
- Bila harian belum diisi, tulis "belum diisi", bukan "semua hadir".

## 11. Aturan input kehadiran

Status:

| Kode | Arti | Harian | Per jam |
|---|---|---|---|
| H | Hadir | ya | ya |
| S | Sakit | ya | ya |
| I | Izin | ya | ya |
| A | Alpa | ya | ya |
| D | Dispensasi | ya | ya |
| C | Cabut | tidak | ya |

- Tolak tanggal yang di luar semester aktif, di masa depan, hari libur, atau bukan hari sekolah.
- Form: pilihan status per siswa dengan bawaan Hadir, kolom keterangan (maksimal 255 karakter) muncul bila bukan Hadir, penghitung tidak hadir, tombol Simpan, Semua Hadir (dengan konfirmasi), dan Batal.
- Sesi tetap disimpan walaupun semua siswa hadir. Hanya siswa aktif yang ditampilkan.
- Form per jam yang belum diisi memakai data harian sebagai isian awal.
- Tampilkan siapa pengisi atau pengoreksinya. Bila tidak boleh mengubah, tampilkan "Hanya baca" beserta alasannya.

**Prioritas:** Admin = Wali Kelas > Guru Mapel > Sekretaris.
- Prioritas lebih rendah **tidak bisa** menimpa data dari prioritas lebih tinggi.
- Prioritas lebih tinggi boleh menimpa. Versi lama disimpan di audit log.
- Bila dua orang menyimpan bersamaan, simpanan yang memakai data lama ditolak dengan pesan untuk memuat ulang.

## 12. Beranda, rekap, dan PDF

### 12a. Beranda
- **Admin:** tingkat pengisian hari ini, persen kehadiran, jumlah tidak hadir, maksimal 5 kelas yang belum mengisi, peringatan backup, dan Siswa Perlu Perhatian dari semua kelas (10 teratas, sisanya lewat tombol).
- **Guru dan Sekretaris:** kartu sesuai perannya. Wali Kelas juga melihat Siswa Perlu Perhatian di kelasnya.
- **Perlu Perhatian:** siswa aktif yang dalam 30 hari terakhir pada semester itu mencapai batas alpa atau batas cabut. Urutkan dari yang paling jauh melewati batas.

### 12b. Rumus
- **Status harian efektif:** pakai input harian bila ada. Bila tidak ada, siswa dianggap tidak hadir hanya jika berstatus S/I/A/D pada **semua** jam yang terisi; pakai status terbanyak, dan bila seri urutannya S, I, A, D.
- Cabut tidak pernah mengubah status harian.
- **Hari terisi:** tanggal dengan sesi harian atau minimal satu sesi per jam.
- **Persen hadir** = (hari terisi − hari tidak hadir) ÷ hari terisi. Hari yang belum diisi tidak dihitung sebagai hadir.
- **Hari efektif:** hari sekolah dalam semester, bukan Minggu, bukan hari libur, bukan masa depan.

### 12c. Jenis rekap
Filter semester (aktif atau arsip), kelas, dan periode.
1. **Ringkas:** jumlah hari S/I/A/D, persen hadir, jumlah jam S/I/A/D/C per siswa.
2. **Harian:** satu tanggal, kolom tiap jam beserta mapelnya, pilihan tampilkan semua siswa. Keterangan yang sama digabung, misalnya "Surat dokter (harian, jam 1–8)".
3. **Mingguan:** Senin sampai Jumat/Sabtu, per jam dan status harian.
4. **Bulanan (matriks):** siswa × tanggal; Minggu dan hari libur diarsir.
5. **Cabut terbanyak:** 10 teratas, nilai seri ikut ditampilkan.
6. **Rekap per Mapel:** pertemuan terisi dan terjadwal, S/I/A/D/C, persen hadir per siswa.

Hak lihat: Admin semua kelas; Wali Kelas kelasnya; Guru Mapel kelas dan mapel yang ia ajar.

### 12d. Format PDF
- Kertas A4 atau F4 (215 × 330 mm), Portrait atau Landscape. Bawaan Landscape untuk Ringkas, Mingguan, dan Matriks.
- Kop: logo pemda di kiri, logo sekolah di kanan, di tengah kop instansi, nama sekolah, dan alamat, ditutup garis ganda.
- Header tabel berulang di tiap halaman. Kaki halaman memuat "Dicetak …" dan "Hal. x dari y".
- Tanda tangan: Kepala Sekolah di kiri ("Mengetahui"), Wali Kelas atau Guru Mapel di kanan.

## 13. Database

InnoDB, `utf8mb4_unicode_ci`, lengkap dengan foreign key dan CHECK.

| Tabel | Isi utama |
|---|---|
| `pengaturan` | key, value |
| `guru` | nama, nip, email, status |
| `siswa` | nama, jenis_kelamin, nis, nisn, status |
| `users` | username, password_hash, tipe (admin/guru/siswa), guru_id, siswa_id, wajib_ganti_password, aktif, last_login_at, password_changed_at |
| `mapel` | kode, nama |
| `guru_mapel` | guru_id, mapel_id |
| `semester` | tahun_ajaran, semester, tgl_mulai, tgl_selesai, status |
| `kelas` | semester_id, nama, tingkat, wali_kelas_id |
| `anggota_kelas` | semester_id, kelas_id, siswa_id, no_absen; unik semester + siswa |
| `kenaikan_draft` | semester_baru_id, siswa_id, kelas_asal_id, tujuan, kelas_tujuan_id, diatur_per_siswa |
| `sekretaris_kelas` | kelas_id, siswa_id, user_id |
| `jam_pelajaran` | semester_id, hari, jam_ke, jam_mulai, jam_selesai |
| `jadwal` | semester_id, kelas_id, hari, jam_ke, mapel_id, guru_id, berlaku_mulai, berlaku_sampai |
| `hari_libur` | tanggal, keterangan |
| `sesi_kehadiran` | semester_id, kelas_id, tanggal, jenis (harian/per_jam), jam_ke (0 = harian), jadwal_id, diisi_oleh, peran_pengisi, diverifikasi_oleh; unik kelas + tanggal + jenis + jam_ke |
| `kehadiran` | sesi_id, siswa_id, status (S/I/A/D/C), keterangan; unik sesi + siswa |
| `import_log` | user_id, jenis, nama_file, total_baris, berhasil, diperbarui, gagal |
| `audit_log` | user_id, aksi, tabel, record_id, data_lama, data_baru, ip, user_agent |

Trigger sebagai pengaman terakhir: maksimal 2 mapel per guru, satu semester aktif, maksimal 2 sekretaris per kelas, sesi dan kehadiran semester arsip tidak bisa ditambah/diubah/dihapus, dan status C hanya untuk sesi per jam.

## 14. Keamanan

- Password di-hash dengan bcrypt. ID sesi diganti saat login. Cookie HttpOnly, Secure (HTTPS), SameSite=Lax.
- Token CSRF di setiap POST; bila salah, kembalikan 419.
- Semua output di-escape dan semua query memakai prepared statement.
- Hak akses diperiksa di server pada setiap permintaan, bukan hanya dengan menyembunyikan menu.
- Header `X-Frame-Options: SAMEORIGIN`, `X-Content-Type-Options: nosniff`, dan `Referrer-Policy`.
- Hanya `public/` yang bisa diakses web. `.env`, log, upload, dan backup berada di luar folder itu.
- Cegah formula injection pada setiap CSV yang diunduh.
- Audit log untuk perubahan penting. Pola redirect dan pesan flash setelah POST.
- Produksi tidak menampilkan detail error.

## 15. Tampilan

- Bersih, modern, minimalis, dan nyaman di HP karena guru dan sekretaris mengisi dari HP.
- Warna utama `#2563eb`, latar `#f6f7f9`, garis `#e6e8ec`, teks `#111827`, teks redup `#6b7280`, sudut membulat 0,75 rem, font Inter atau font sistem.
- Bilah atas lengket dengan penanda semester aktif. Sidebar berubah menjadi panel geser di HP.
- Warna status: H hijau, S biru muda, I biru, A merah, D abu-abu, C kuning.
- Aksi penting meminta konfirmasi. Pesan kesalahan menyebut masalah dan cara memperbaikinya.

## 16. Deploy, backup, dan data demo

- `deploy/install.sh` untuk pemasangan pertama. `deploy/update.sh` untuk pembaruan: backup → ambil kode → composer → migrasi yang aman diulang → izin folder → muat ulang layanan.
- Backup otomatis tiap hari pukul 01.30 (database dan berkas upload), disimpan 14 hari. Backup sebelum update disimpan 10 terakhir.
- Halaman Backup: daftar file, unduh dengan memasukkan password lagi, dan catatan di audit log. Beri peringatan bila backup gagal, belum ada, atau lebih tua dari 48 jam.
- Pembersihan otomatis log (90 hari) dan file sementara (1 hari).
- Data demo fiktif: satu semester arsip dan satu semester aktif, 4 guru, 6 mapel, 26 siswa, serta tiga kelas dengan tingkat pengisian Rajin, Cukup, dan Kurang. Data demo tidak boleh dipakai di produksi.

## 17. Uji wajib

Buat tes otomatis (Unit, Database, Http) pada database terpisah yang namanya berakhiran `_test`, dan jalankan di GitHub Actions. Minimal mencakup:

1. Login salah 5 kali terkunci 15 menit, dan password default wajib diganti.
2. Guru yang menjadi Wali Kelas sekaligus Guru Mapel melihat kedua menu.
3. Wali Kelas yang membuka kelas lain mendapat 403.
4. Sekretaris tidak bisa menimpa data Guru Mapel, dan Guru Mapel tidak bisa menimpa data Wali Kelas.
5. Koreksi oleh prioritas lebih tinggi menyimpan versi lama di audit log.
6. Tanggal libur, masa depan, dan di luar semester ditolak.
7. "Semua Hadir" membuat sesi tanpa baris kehadiran, dan tetap berbeda dari "belum diisi".
8. Rumus status harian efektif, persen hadir, dan aturan bahwa Cabut tidak mengubah status harian.
9. Guru bentrok di dua kelas ditolak.
10. Perubahan jadwal di tengah semester berlaku Senin depan dan tidak mengubah rekap lama.
11. Kenaikan kelas tidak menebak tujuan, dan aktivasi ditolak bila masih ada siswa tanpa tujuan.
12. Semester arsip tidak bisa diubah, baik lewat aplikasi maupun langsung di database.
13. Import CSV: pratinjau, baris gagal, pembaruan data, dan pertukaran wali kelas.
14. POST tanpa token CSRF menghasilkan 419.
15. PDF A4 dan F4 tampil benar untuk tabel panjang.

## 18. Cara kerja

Kerjakan bertahap. Di akhir setiap tahap, jalankan tes, laporkan hasilnya apa adanya, lalu tunggu persetujuan saya.

1. Kerangka MVC, database, login, dan ganti password.
2. Pengaturan, guru, mapel, kelas, siswa, dan akun.
3. Import CSV, jam pelajaran, jadwal, dan hari libur.
4. Semester, salin data, dan kenaikan kelas.
5. Input kehadiran untuk Admin, Wali Kelas, Guru Mapel, dan Sekretaris.
6. Beranda, rekap, dan PDF.
7. Statistik dan ekspor.
8. Backup, skrip deploy, data demo, dan dokumentasi (README, panduan teknis, skenario uji).

Aplikasi selesai bila semua uji di bagian 17 lulus, setiap peran hanya bisa mengakses haknya, dan aplikasi bisa dipasang di server baru dengan mengikuti README.

Mulai dengan merangkum pemahamanmu dan menanyakan hal yang belum jelas. Setelah itu kerjakan Tahap 1.

## AKHIR PROMPT

---

## Versi singkat

> Buat aplikasi web **Sistem Kehadiran Siswa** berbahasa Indonesia untuk SMP/SMA/SMK dengan PHP 8.3 native (MVC tanpa framework), MySQL 8, PDO, Bootstrap 5.3, Chart.js, dan dompdf.
>
> **Peran:** Admin, Wali Kelas, Guru Mapel, Sekretaris. Peran guru dihitung dari data semester aktif, dan satu guru bisa punya dua peran. Login memakai username, dan password default wajib diganti.
>
> **Kehadiran:** harian dan per jam dengan status Hadir, Sakit, Izin, Alpa, Dispensasi, serta Cabut (hanya per jam). Simpan hanya siswa yang tidak hadir, dan bedakan "belum diisi" dari "semua hadir". Prioritas input: Admin = Wali Kelas > Guru Mapel > Sekretaris; yang lebih rendah tidak bisa menimpa yang lebih tinggi, dan versi lama masuk audit log. Guru Mapel dibatasi 3 hari ke belakang, Sekretaris hanya hari ini.
>
> **Admin:** guru, mapel, siswa, kelas, jam pelajaran, jadwal dengan cek bentrok (perubahan di tengah semester berlaku Senin depan), hari libur, import CSV dengan pratinjau, semester Draft–Aktif–Arsip, kenaikan kelas tanpa menebak tujuan, akun, pengaturan sekolah, dan backup.
>
> **Laporan:** rekap ringkas, harian, mingguan, bulanan, cabut terbanyak, dan per mapel; statistik keaktifan pengisian dan absensi; ekspor CSV dan PDF A4/F4 dengan kop sekolah dan tanda tangan.
>
> **Keamanan:** bcrypt, CSRF, prepared statement, hak akses diperiksa di server, kunci login setelah 5 kali gagal, dan arsip hanya baca. Tampilan sederhana dan nyaman di HP. Kerjakan bertahap dan sertakan tes otomatis.
