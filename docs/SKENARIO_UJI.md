# Skenario Uji Manual: Sistem Kehadiran Siswa

Skenario ini memakai **data demo** (`database/schema.sql` lalu `database/seed.sql`, lihat README
bagian 4). Muat ulang data demo sebelum satu putaran uji penuh, karena beberapa skenario
mengubah data.

**Konvensi**

- Akun ditulis `username / password`. Password akun demo: lihat README bagian 4.
- "Hari ini" = hari sekolah (Senin–Jumat, bukan hari libur) di dalam semester aktif demo,
  13 Juli–19 Desember 2026. Uji yang ditandai **(hari ini)** hanya bisa dilakukan pada hari
  seperti itu.
- Butir bertanda ★ adalah uji wajib dari spesifikasi bagian 17.
- Kolom **Hasil** diisi penguji: ✔ lulus / ✘ gagal (+ catatan).

Data demo yang sering dipakai:

| Kelas (semester aktif 2026/2027 Ganjil) | Wali Kelas | Sekretaris | Profil pengisian |
|---|---|---|---|
| X-1 | Budi Santoso (`budisantoso`) | Bella (`0101234502`, tanpa NIS) | Cukup (±80%) |
| XI-1 | Siti Rahmawati (`sitirahmawati`) | Anisa (`25260002`), Intan (`25260006`) | Rajin (100%) |
| XI-2 | Agus Prasetyo (`agusprasetyo`) | Yoga (`25260016`), Oktavia (`25260011`, akun baru) | Kurang (±50%) |

Semester arsip 2025/2026 Genap berisi kelas X-1 (wali Siti) dan X-2 (wali Agus).

---

## A. Akun, login, dan password

| No | Skenario | Langkah | Hasil yang diharapkan | Hasil |
|---|---|---|---|---|
| AKN-01 ★ | Login pertama guru dipaksa ganti password | Login `dewilestari / guru123`. Coba buka Beranda, Rekap, atau menu lain lewat alamat langsung. | Selalu diarahkan ke halaman **Ganti Password**; menu lain tidak bisa dibuka sebelum password diganti. | |
| AKN-02 ★ | Password 4 karakter ditolak | Di halaman Ganti Password (akun AKN-01) isi password lama `guru123`, password baru `abcd` dua kali. | Ditolak: "Password baru minimal 5 karakter." (peringatan muncul di form sebelum dikirim, dan server juga menolak). | |
| AKN-03 ★ | Password sama dengan default ditolak | Isi password baru `guru123` dua kali. | Ditolak: "Password baru tidak boleh sama dengan password default." | |
| AKN-04 | Konfirmasi tidak sama ditolak | Isi password baru `dewi2026`, konfirmasi `dewi2027`. | Ditolak, konfirmasi tidak cocok. | |
| AKN-05 | Ganti password berhasil | Isi password baru `dewi2026` dua kali. | Berhasil, diarahkan ke Beranda Guru; logout lalu login dengan password baru berhasil. | |
| AKN-06 | Sekretaris baru dipaksa ganti password | Login `25260011 / siswa123`. | Dipaksa ke Ganti Password; password `siswa123` (default sekretaris) ditolak. | |
| AKN-07 | Login memakai username, bukan email | Coba login dengan email guru. | Gagal: username atau password salah. | |
| AKN-08 | Batas percobaan login | Salah password 5 kali berturut-turut untuk `budisantoso`. | Setelah kegagalan ke-5 akun terkunci 15 menit; password benar pun ditolak selama terkunci. | |
| AKN-09 | Akun nonaktif | Login `25260014 / demo123` (sekretaris lama). | Ditolak karena akun nonaktif. | |
| AKN-10 | Reset password oleh Admin | Admin → Manajemen Akun → reset `agusprasetyo`. Login sebagai Agus dengan `guru123`. | Login berhasil dan dipaksa ganti password. | |
| AKN-11 | Menonaktifkan akun | Admin → Manajemen Akun → nonaktifkan satu akun guru, lalu coba login dengan akun itu. | Login ditolak; aktifkan kembali → bisa login. | |
| AKN-12 | Ganti Password selalu tersedia | Login dengan peran apa saja. | Menu **Ganti Password** ada di semua peran. | |

## B. Admin: data induk dan import CSV

| No | Skenario | Langkah | Hasil yang diharapkan | Hasil |
|---|---|---|---|---|
| ADM-01 ★ | Guru dengan 3 mapel (manual) ditolak | `admin / admin123` → Guru → Tambah. Isi nama, centang 3 mapel. | Di form, mapel ke-3 tidak bisa dicentang (maks. 2). Bila tetap dikirim (mis. lewat alat pengembang), server menolak: "Seorang guru maksimal mengampu 2 mata pelajaran." Guru tidak tersimpan. | |
| ADM-02 ★ | Guru dengan 3 mapel (CSV) ditolak | Import CSV → Guru → unggah `database/contoh_csv/contoh_guru.csv`. | Pratinjau baris 7 (Lina Marlina): **Error** "Mapel lebih dari 2 (MTK, BIN, BIG)". | |
| ADM-03 ★ | CSV pemisah titik koma terbaca benar | Masih dengan `contoh_guru.csv` (pemisah `;`, UTF-8 dengan BOM). | Semua kolom terbaca di tempatnya (nama, NIP, email, username, mapel); nama baris 13 "Teguh Santosa" dirapikan; baris kosong 12 diabaikan. | |
| ADM-04 ★ | Baris error tampil di pratinjau dan tidak tersimpan | Periksa pratinjau, lalu klik **Proses**. | Pratinjau: baris 2, 3, 13 **Baru**; 4, 5 **Update**; 6–11 **Error** dengan pesan per baris (NIP 18 digit, mapel > 2, kode mapel tidak ditemukan, email, NIP duplikat, nama wajib). Setelah diproses hanya Rina Kartika, Hendro Wibowo, Teguh Santosa yang bertambah; Joko, Lina, Wawan, Yanti, Rini tidak ada di Data Guru. Ringkasan menampilkan jumlah berhasil/diperbarui/gagal dan tombol unduh CSV baris gagal. | |
| ADM-05 | Import siswa (pemisah koma, tanpa BOM) | Import CSV → Siswa → unggah `contoh_siswa.csv` untuk semester 2026/2027 Ganjil. | Status per baris sesuai `database/contoh_csv/README.md` (mis. "NISN harus 10 digit", "kelas tidak ditemukan", "NIS sudah dipakai siswa lain"). | |
| ADM-06 | Import mapel | Import CSV → Mapel → unggah `contoh_mapel.csv`. | Sesuai `database/contoh_csv/README.md`. | |
| ADM-07 | File CSV tidak tertinggal | Setelah ADM-04/05/06 diproses atau dibatalkan, periksa `storage/imports/`. | File unggahan sudah terhapus (yang tersisa hanya CSV baris gagal untuk diunduh, dibersihkan cron setelah 1 hari). | |
| ADM-08 | Validasi file CSV | Unggah file kosong, file `.xlsx`, atau file > 2 MB. | Ditolak dengan pesan yang jelas. | |
| ADM-09 | Akun guru otomatis | Setelah ADM-04, login dengan username guru baru dan `guru123`. | Akun ada, wajib ganti password. | |
| ADM-10 | Validasi NIP/NISN | Tambah guru dengan NIP 10 digit; tambah siswa dengan NISN 9 digit atau NIS yang sudah dipakai. | Ditolak dengan pesan per kolom. | |
| ADM-11 | Siswa tanpa NIS | Data Siswa → filter "siswa tanpa NIS". | Tampil 5 siswa dengan penanda "NIS belum ada". | |
| ADM-12 ★ | Jam ke-11 ditolak | Jam Pelajaran (semester Draft, atau semester aktif) → jumlah jam per hari. | Pilihan jumlah jam hanya 1–10. Bila dikirim 11 (lewat alat pengembang), server menolak: "Jumlah jam Senin harus 1 sampai 10." | |
| ADM-13 | Jam tumpang tindih | Atur jam ke-2 mulai sebelum jam ke-1 selesai. | Ditolak. | |
| ADM-14 | Jadwal bentrok | Jadwal → pasang guru yang sama di 2 kelas pada hari dan jam yang sama. | Ditolak (bentrok). Guru hanya bisa dipilih untuk mapel yang diampunya. | |
| ADM-15 | Wali kelas ganda | Kelas → jadikan satu guru wali di 2 kelas pada semester yang sama. | Ditolak. | |
| ADM-16 | Pengaturan sekolah | Ubah nama sekolah, unggah logo PNG < 1 MB; coba unggah file bukan gambar atau > 1 MB. | Logo valid tersimpan dengan nama acak dan tampil di kop PDF; file tidak valid ditolak. | |
| ADM-17 | Salin jam pelajaran & menu aktif | Jam Pelajaran: ubah Senin menjadi 9 jam, **Salin ke → Selasa**; lalu pilih 6 hari dan **Salin ke → Semua hari lain**; klik Simpan. Buka juga **Rekap per Mapel**. | Konfirmasi "Timpa jam … dengan jam Senin?" muncul hanya bila hari tujuan berisi jam berbeda; jumlah jam dan semua jam Selasa s.d. Sabtu sama dengan Senin; Sabtu hanya ada di pilihan bila 6 hari; belum tersimpan sebelum Simpan (validasi server tetap berlaku). Tombol Salin tidak ada di semester Arsip. Di menu hanya **Rekap per Mapel** yang tersorot (bukan juga Rekap Kehadiran). | |
| ADM-18 | Kop cetak | Pengaturan Sekolah: isi Baris Instansi 2 baris, Alamat 4 baris, unggah Logo Pemerintah Daerah dan Logo Sekolah, simpan, klik **Pratinjau Kop (PDF)**; cetak satu rekap. Coba Baris Instansi 6 baris; hapus logo pemda. | Kop: logo pemda kiri, logo sekolah kanan, baris instansi, nama sekolah tebal, baris alamat, garis ganda; sama di pratinjau dan rekap. 6 baris ditolak ("maksimal 5 baris"). Logo pemda dihapus → kolom kiri kosong, teks tetap di tengah. | |
| ADM-19 | Import kelas | Data Kelas → pilih semester Draft/Aktif → **Import CSV** (tab Kelas, semester tujuan terpilih) → unggah `contoh_kelas.csv` (pemisah titik koma) ke semester aktif 2026/2027 Ganjil → Proses → unduh CSV baris gagal. Ulangi dengan semester tujuan Arsip (ubah nilai select). | Pratinjau: X-2 (wali Dewi) dan X-3 (tanpa wali) Baru; xi-1 dan XI-2 Update dengan wali bertukar (Siti ↔ Agus) tanpa error; Error untuk tingkat 13, NIP tidak ditemukan, Budi sudah wali X-1, nama duplikat, nama kosong. Setelah Proses: 2 ditambahkan, 2 diperbarui, 5 gagal; nama XI-1 tetap huruf besar; CSV gagal berisi alasan; tercatat di Riwayat Import (jenis Kelas). Semester Arsip → ditolak "Pilih semester tujuan yang berstatus Aktif atau Draft." | |
| ADM-20 | Guru ganti mapel di semester baru | Buat semester Draft dengan jadwal disalin (berisi Fisika — Budi). Tambah mapel Kimia. Guru → Ubah Budi Santoso: Mapel Diampu Matematika + Kimia → Simpan. Coba centang 3 mapel. Buka Jadwal semester Draft kelas X-1, ganti dua slot Fisika menjadi Kimia — Budi, simpan. Login budisantoso: Jadwal Mengajar dan Rekap per Mapel semester aktif. Coba Hapus Budi. | Tersimpan dengan peringatan "Fisika masih dipakai di jadwal Budi Santoso: … (Arsip, … slot), … (Aktif, … slot), … (Draft, … slot)…". 3 mapel ditolak. Grid Draft: slot Fisika berlabel "(guru tidak lagi mengampu mapel ini)", slot yang diganti menjadi Kimia, slot lain tetap. Semester aktif dan arsip tetap Fisika (dashboard, rekap). Hapus ditolak dengan saran nonaktifkan atau ganti mapel di menu Ubah. Import CSV guru yang melepas mapel terjadwal: Update + peringatan (bukan Error). | |
| ADM-21 | Ambil libur nasional & import CSV hari libur **(server terhubung internet)** | Hari Libur → Ambil Libur Nasional tahun 2026, lalu 2027. Di pratinjau 2026 centang 24 & 25 Desember, ubah keterangan 24 Desember menjadi "Cuti Bersama Natal", Simpan. Import CSV `database/contoh_csv/contoh_hari_libur.csv`, lalu **Batal**. Upload file .txt dan CSV dengan header salah. Isi `HARI_LIBUR_ICS_URL` di `.env` dengan alamat yang tidak bisa diakses, lalu Ambil lagi. | 2026: tanggal Januari–Juni berstatus Arsip, tanggal yang sudah ada berstatus "Sudah terdaftar" (keterangan lama tidak berubah), Malam Tahun Baru "Perayaan" tidak tercentang. Tersimpan 2 tanggal dengan keterangan yang diedit; audit log mencatat sumber. 2027: libur nasional tercentang, hari Minggu/perayaan tidak, "(belum pasti)" diberi catatan. CSV: sesuai `database/contoh_csv/README.md`; file tidak tertinggal di `storage/imports`. Batal: tidak ada yang tersimpan. File salah: pesan "File harus berekstensi .csv" / "Header tidak sesuai template Hari Libur". Alamat salah: "Kalender libur nasional tidak dapat diakses… gunakan Import CSV". | |
| ADM-22 | Batas Siswa Perlu Perhatian **(hari ini)** | Pengaturan Sekolah → Batas Alpa 1, Batas Cabut 1, Simpan. Buka Beranda. Lalu isi kedua batas 0, Simpan, buka Beranda. Coba juga Batas Alpa 31. Kembalikan ke 3 dan 4. | Batas 1: siswa semua kelas tampil, 10 teratas; bila lebih dari 10 ada tombol **Tampilkan … siswa lainnya**. Batas 0: kartu hilang dari Beranda. 31 ditolak: "Batas Alpa berupa angka 0 sampai 30 hari." | |

## C. Semester dan kenaikan kelas

Gunakan semester baru **2027/2028 Ganjil** (12 Jul–18 Des 2027) agar langkah kenaikan kelas
muncul (tahun ajaran berganti).

| No | Skenario | Langkah | Hasil yang diharapkan | Hasil |
|---|---|---|---|---|
| SEM-01 | Buka semester baru | Semester & Kenaikan → + Buka Semester Baru → 2027/2028 Ganjil. | Semester berstatus **Draft**, wizard terbuka. | |
| SEM-02 | Opsi salin saat ganti tahun ajaran | Wizard → Pilih Data yang Disalin. | Kelas, anggota kelas, sekretaris, jadwal **tidak** tercentang; jam pelajaran tercentang. | |
| SEM-03 | Kelas tidak dibuat otomatis | Wizard → + Tambah Kelas. Buat X-1 (X), XI-1 (XI), XII-1 (XII), XII-2 (XII). | Nama dan tingkat harus diisi admin; sistem tidak mengisi/menebak. | |
| SEM-04 ★ | Dropdown kelas tujuan kosong | Wizard → Atur Kenaikan Kelas. | Semua dropdown **Kelas Tujuan** berisi "-- Pilih Kelas Tujuan --" (tidak ada yang terisi otomatis, mis. X-1 tidak otomatis ke XI-1). Isi dropdown: semua kelas semester baru + "Lulus". Penghitung menampilkan "24 siswa belum memiliki tujuan". | |
| SEM-05 ★ | Tidak bisa diaktifkan bila ada siswa tanpa tujuan | Kembali ke wizard, klik **Aktifkan Semester** (atau kirim formnya). | Tombol nonaktif dan server menolak: "... siswa belum memiliki tujuan kenaikan kelas." | |
| SEM-06 | Tambah kelas dari halaman kenaikan | Klik **+ Tambah Kelas Baru** di halaman kenaikan. | Kelas dibuat dan langsung muncul di dropdown tanpa keluar dari wizard. | |
| SEM-07 ★ | Pengaturan per siswa tidak ikut kelasnya | Atur per kelas: X-1 → XI-1, XI-1 → XII-1, XI-2 → Lulus, simpan. Klik **Atur per Siswa** pada X-1: Hendra Saputra → *Tinggal Kelas → X-1*, Dimas Pratama → *Keluar*, simpan. Buka Ringkasan & Proses lalu proses. | Ringkasan: XI-1 berisi 6 siswa dari X-1, X-1 berisi 1 siswa tinggal kelas, XII-1 8 siswa, lulus 8, keluar 1. Setelah diproses, Hendra ada di X-1 (bukan XI-1) dan Dimas berstatus Keluar. Pilihan per siswa mengalahkan pilihan per kelas. | |
| SEM-08 ★ | Draft kenaikan tersimpan setelah logout | Setelah menyimpan sebagian pilihan di SEM-07 (sebelum diproses), logout lalu login lagi sebagai Admin dan buka Atur Kenaikan Kelas. | Semua pilihan per kelas dan per siswa masih ada. | |
| SEM-09 | Proses ulang setelah draft diubah | Setelah diproses, ubah satu pilihan. | Wizard menandai draft berubah dan meminta proses ulang sebelum aktivasi. | |
| SEM-10 | Aktivasi | Setelah semua siswa punya tujuan dan diproses, klik Aktifkan Semester. | 2027/2028 Ganjil menjadi Aktif; 2026/2027 Ganjil otomatis menjadi **Arsip**. | |
| SEM-11 | Ganjil → Genap | Buka semester 2026/2027 Genap dari semester aktif 2026/2027 Ganjil. | Semua opsi salin tercentang; langkah kenaikan kelas tidak diperlukan. | |
| SEM-12 | Data induk tidak dihapus | Nonaktifkan guru / ubah siswa jadi Pindah. | Data tetap ada dan muncul di rekap semester lama. | |

## D. Wali Kelas

| No | Skenario | Langkah | Hasil yang diharapkan | Hasil |
|---|---|---|---|---|
| WAL-01 ★ | Generate akun sekretaris memakai NIS | `budisantoso / demo123` → Sekretaris Kelas → pilih Citra Ayu Lestari → Generate Akun. | Pesan: akun dibuat dengan username `26270003` (NIS Citra) dan Password Default Sekretaris; wajib ganti password. | |
| WAL-02 ★ | Siswa tanpa NIS memakai NISN | Lepas Citra, lalu pilih Dimas Pratama (tanpa NIS) → Generate Akun. | Username `0101234504` (NISN) dengan pemberitahuan bahwa NIS belum ada. Akun Citra otomatis nonaktif. | |
| WAL-03 | Maksimal 2 sekretaris | Coba tambah sekretaris ke-3. | Ditolak: "Sekretaris kelas maksimal 2 siswa." | |
| WAL-04 | Username ikut NIS | Isi NIS untuk Dimas lewat menu Siswa (wali kelas). | Username sekretaris Dimas otomatis berubah menjadi NIS baru. | |
| WAL-05 | Reset password sekretaris | Reset password Bella. | Bella bisa login dengan `siswa123` dan wajib ganti password. | |
| WAL-06 | Edit data siswa kelas sendiri | Siswa → ubah nama/JK/NIS/NISN siswa X-1. | Tersimpan dan tercatat di audit log. Tidak ada opsi memindah kelas atau menghapus siswa; status hanya Aktif/Pindah/Keluar. | |
| WAL-07 ★ | Status C tidak ada di input harian | Data Kehadiran → Input Harian hari ini. | Pilihan status hanya S, I, A, D (tidak ada C). Pengiriman status C lewat alat pengembang ditolak server. Di form per jam, C tersedia. | |
| WAL-08 | Tanggal masa depan / hari libur / di luar semester | Input harian tanggal besok, 17 Agustus 2026 (libur), Minggu, atau 1 Juli 2026. | Ditolak. | |
| WAL-09 ★ | "Semua Hadir" terhitung terisi **(hari ini)** | Input Harian X-1 hari ini → **Semua Hadir**. Lalu Admin → Statistik. | Sesi tersimpan walau tidak ada siswa absen; "Pengisian harian" bertambah 1 sesi; Beranda Admin menghitung kelas itu sudah mengisi. | |
| WAL-10 | Status harian jadi data awal per jam | Isi harian: 1 siswa S. Buka form per jam hari itu. | Siswa tersebut sudah berstatus S di form per jam. | |
| WAL-11 | Verifikasi / koreksi input sekretaris | Buka sesi berlabel "Diisi Sekretaris" → Verifikasi, atau ubah lalu simpan. | Terverifikasi; bila diubah, peran pengisi menjadi Wali Kelas dan versi lama tersimpan di audit log. | |
| WAL-12 | Akses kelas lain | Budi membuka `/kelas/4/kehadiran` (XI-1). | **403**. | |
| WAL-13 | Rekap kelas & PDF | Rekap → kelas X-1 → ringkas, matriks bulanan, cabut; cetak PDF A4 dan F4. | PDF memuat kop + logo, kelas, semester, periode, keterangan kode, nomor halaman, tanda tangan Wali Kelas dan Kepala Sekolah; matriks landscape dengan arsiran hari libur/Minggu. | |
| WAL-14 | Tambah siswa oleh Wali Kelas | `budisantoso` → Siswa X-1 → **+ Tambah Siswa**: Andi Wijaya, L, NIS 26270099, NISN 0101234599. Ulangi dengan NISN milik siswa XI-1, lalu dengan nama kosong & NISN 3 digit. Login sitirahmawati, buka `/kelas/3/siswa/tambah`. Buka tambah siswa untuk kelas semester Arsip. | Andi masuk X-1 berstatus Aktif dengan nomor absen sesuai abjad (siswa sesudahnya bergeser); tercatat di audit log. NISN ganda: "NISN sudah dipakai … (kelas XI-1, status Aktif). Untuk memindahkan siswa ke kelas ini, hubungi Admin." Isian salah: pesan per kolom. Siti & Arsip: **403**. | |
| WAL-15 | Status Pindah/Keluar oleh Wali Kelas | Generate akun sekretaris Bella (bila belum). Siswa → Ubah Bella → Status **Keluar** → Simpan (konfirmasi muncul). Buka Input Harian dan Rekap X-1. Ubah lagi Bella → **Aktif**. Kirim `status=lulus` lewat form yang dimodifikasi. | Konfirmasi "Ubah status Bella Safitri menjadi Keluar? …". Tersimpan "Status: Keluar. Jabatan sekretarisnya dilepas dan akunnya dinonaktifkan."; Bella tidak ada di form input, tetap ada di rekap dengan label Keluar. Kembali Aktif: muncul lagi di form input (jabatan sekretaris tidak kembali otomatis). Lulus ditolak "Status harus Aktif, Pindah, atau Keluar"; siswa berstatus Lulus tampil hanya baca. | |
| WAL-16 | Siswa Perlu Perhatian **(hari ini)** | `sitirahmawati / demo123` → Beranda. Bandingkan angkanya dengan Rekap Ringkas XI-1 untuk periode yang tertulis di kartu. Klik nama siswa. Lalu ubah alamatnya menjadi `/kelas/3/siswa/<id>/riwayat`. | Hanya siswa XI-1 dengan alpa ≥ 3 hari atau cabut ≥ 4 jam dalam 30 hari terakhir; angka sama dengan rekap. Bila tidak ada: "Tidak ada siswa yang melewati batas." Klik nama membuka Riwayat Ketidakhadiran (hanya baca). Kelas lain: **403**. | |

## E. Guru Mapel

| No | Skenario | Langkah | Hasil yang diharapkan | Hasil |
|---|---|---|---|---|
| GUR-01 | Jadwal hari ini **(hari ini)** | `budisantoso / demo123` → Jadwal Hari Ini. | Daftar jam sesuai jadwal dengan status Belum diisi / Diisi Sekretaris / Sudah diisi Guru. | |
| GUR-02 ★ | Akses kelas/jam di luar jadwal | Budi membuka form jadwal milik guru lain (`/mengajar/jadwal/<id>`), atau rekap per mapel kelas yang tidak dia ajar. | **403**, juga untuk pengiriman form (POST). | |
| GUR-03 | Input per jam dengan C | Isi satu jam: 1 siswa C + keterangan. | Tersimpan; di rekap JAM terhitung C, tetapi status harian siswa tetap hadir. | |
| GUR-04 | Menimpa input sekretaris | Pilih jam berlabel "Diisi Sekretaris" → ubah → simpan. | Berhasil; label menjadi "Sudah diisi Guru"; versi sekretaris tersimpan di audit log. | |
| GUR-05 | Batas edit | Coba ubah input milik sendiri yang lebih lama dari batas hari di Pengaturan (bawaan 3 hari). | Ditolak. | |
| GUR-06 | Tanggal yang bukan hari jadwal | Buka slot Selasa dengan tanggal Rabu. | Ditolak (404). | |
| GUR-07 | Riwayat & rekap per mapel | Riwayat Input; Rekap per Mapel Fisika X-1. | Riwayat menampilkan input milik guru; rekap per mapel memuat jumlah C per siswa, PDF bisa dicetak. | |
| GUR-08 | Salin ke jam berikutnya | Login budisantoso, Jadwal Mengajar Selasa 15/12. Isi Jam ke-5 XI-2: satu siswa C (keterangan "Ke kantin"), satu A. Kembali ke dashboard, klik **Salin dari Jam ke-5** di kartu Jam ke-6 (Diisi Sekretaris), lalu Simpan. Coba juga `?salin=1` pada jam ke-1, pada jam yang sudah diisi Guru, dan pada jam yang jam sebelumnya milik guru lain. | Sebelum Jam ke-5 diisi tidak ada tombol salin. Form Jam ke-6 terisi C + keterangan dan A dengan info "Data awal disalin dari Jam ke-5"; setelah Simpan status "Sudah diisi Guru", data sama dengan Jam ke-5, tombol salin hilang. Kasus lain: form biasa + peringatan "Data tidak disalin: …". | |
| GUR-09 | Jadwal Pelajaran oleh guru | Admin: buat semester Draft dengan kelas X-1 (wali Dewi), XI-1 (wali Agus), salin jam pelajaran; isi XI-1 Senin jam 1 Bahasa Indonesia — Siti. Login budisantoso → **Jadwal Pelajaran**, semester Draft, XI-1: isi Senin jam 2 Fisika — Budi, simpan; coba ubah slot Siti lewat form yang dimodifikasi; coba isi slot dengan guru lain. Buka form di dua tab, ubah slot yang sama di keduanya. Login agusprasetyo (wali XI-1): ganti slot Siti, isi slot dengan Biologi — Dewi. Kirim POST ke kelas semester Arsip. | Menu Jadwal Pelajaran tampil untuk semua guru. Budi: slot kosong tersimpan; slot Siti tampil "Guru lain" (hanya baca) dan POST yang memaksa ditolak "slot milik Siti Rahmawati; hanya Wali Kelas atau Admin…"; isi dengan guru lain ditolak "hanya bisa mengisi slot dengan diri sendiri"; pilihan hanya mapel Budi. Tab kedua ditolak "slot sudah diubah oleh orang lain…; muat ulang". Agus (wali): semua slot XI-1 bisa diubah. Arsip → 403. | |
| GUR-10 | Jadwal berubah di tengah semester **(semester aktif berjalan, akhir semester > Senin depan)** | Catat Rekap per Mapel Matematika X-1 dan Statistik X-1 untuk minggu-minggu lalu. Login budisantoso (wali X-1) → Jadwal Pelajaran X-1: ganti Senin jam 1–2 (Matematika — Budi) menjadi Biologi — Dewi, kosongkan Kamis jam 7, simpan. Lihat grid. Login sitirahmawati: ubah slot Senin jam 2 X-1 lewat form yang dimodifikasi. Admin: isi XI-1 Senin jam 1 dengan Biologi — Dewi. Budi: pilih kembali Matematika — Budi di Senin jam 1 dan Biologi — Dewi di Kamis jam 7, simpan. Ulangi perubahan Senin jam 1, lalu setelah Senin depan (atau server dengan tanggal disimulasikan): Dewi membuka kehadiran Kamis jam 7 minggu lalu; Budi (wali) membuka yang sama; Budi mengganti lagi slot Senin jam 1 yang belum ada kehadirannya. Bila semester berakhir sebelum Senin depan, buka grid dan coba simpan. | Info "Perubahan jadwal berlaku mulai Senin, …". Sel berubah menampilkan "Minggu ini: Matematika — Budi Santoso" + "Berubah mulai Senin, …"; database: baris lama `berlaku_sampai` = Minggu ini, baris baru `berlaku_mulai` = Senin depan; Jadwal Hari Ini minggu ini tidak berubah. Rekap & statistik minggu lalu sama persis; mulai Senin depan Rekap Mingguan menampilkan BIO di Senin jam 1–2 dan kosong di Kamis jam 7, Rekap per Mapel Matematika terhitung 2 jam lebih sedikit per minggu. Siti ditolak "slot milik Dewi Lestari…". Admin ditolak "Dewi Lestari sudah mengajar di kelas X-1 … (mulai …)". Memilih kembali isi minggu ini membatalkan perubahan (baris lama berlaku lagi, baris tertunda terhapus). Kehadiran slot yang sudah berakhir: Dewi hanya baca "Jadwal jam ini sudah berakhir pada Minggu, … kehadirannya hanya bisa dikoreksi Wali Kelas atau Admin", Budi (wali) tetap bisa mengubah. Slot tanpa kehadiran langsung berubah. Semester hampir selesai: peringatan "Semester berakhir sebelum Senin depan…", form nonaktif, POST ditolak. Semester Draft: perubahan langsung berlaku (tanpa tanggal). | |

## F. Sekretaris Kelas

| No | Skenario | Langkah | Hasil yang diharapkan | Hasil |
|---|---|---|---|---|
| SEK-01 | Hanya kelas sendiri, hanya nama + nomor absen | `0101234502 / demo123` → Kehadiran Hari Ini. | Hanya kelas X-1; daftar siswa tanpa NIS/NISN. | |
| SEK-02 ★ | Menimpa input guru ditolak **(hari ini)** | Buka jam yang sudah "Sudah diisi Guru". Kirim form (mis. lewat alat pengembang). | Form hanya baca: "Sudah diisi Guru; tidak bisa diubah oleh Sekretaris Kelas." Pengiriman ditolak; data guru tidak berubah. | |
| SEK-03 ★ | Mengisi tanggal kemarin ditolak | Kirim form per jam/harian dengan tanggal kemarin (ubah nilai `tanggal` lewat alat pengembang). | **403**; tidak ada data tersimpan. Form sekretaris selalu memakai tanggal hari ini. | |
| SEK-04 | Mengisi jam yang belum diisi guru **(hari ini)** | Isi jam yang "Belum diisi" dengan 1 siswa C. | Tersimpan dengan label "Diisi Sekretaris". | |
| SEK-05 | Harian bila wali belum mengisi **(hari ini)** | Isi harian (S/I/A/D) sebelum wali mengisi; lalu wali mengisi. | Sekretaris berhasil; setelah wali mengisi, form sekretaris menjadi hanya baca. | |
| SEK-06 | Halaman lain | Buka `/admin`, `/rekap`, `/kelas/3/kehadiran`. | **403**. | |
| SEK-07 | Ringkasan Hari Ini **(hari ini)** | `0101234502 / demo123` → Kehadiran Hari Ini, sebelum harian diisi. Isi harian: 1 siswa S (keterangan "Demam"), 1 siswa A. Isi satu jam yang sudah selesai: 1 siswa C. | Sebelum diisi: "Harian belum diisi", bukan jumlah hadir. Sesudahnya: jumlah hadir dan tidak hadir, nama + status, "Cabut jam ke-…", dan jam terisi dari jam yang sudah selesai. Keterangan "Demam", NIS, dan NISN tidak tampil. Kartu Siswa Perlu Perhatian tidak ada. | |

## G. Rekap dan statistik

| No | Skenario | Langkah | Hasil yang diharapkan | Hasil |
|---|---|---|---|---|
| REK-01 ★ | Semester arsip tidak bisa diubah, tetapi rekap & statistik bisa dicetak | Admin/Siti: buka kelas X-1 semester 2025/2026 Genap → coba simpan input harian, ubah kelas, ubah semester. Lalu Rekap (semester arsip) → PDF; Statistik (semester arsip) → Cetak Laporan PDF. | Semua aksi ubah: **403**. Rekap, statistik, dan PDF semester arsip terbuka normal; PDF statistik bertuliskan "2025/2026 Genap (Arsip)". | |
| REK-02 ★ | Hari libur & tanggal sebelum semester tidak dihitung | Statistik semester 2026/2027 Ganjil; isi filter Dari = 1 Juli 2026. | Tanggal Dari otomatis menjadi 13 Juli 2026. "Pengisian harian" seharusnya = jumlah hari Senin–Jumat dari 13 Juli s.d. hari ini **dikurangi** 7 hari libur (17 & 25 Agustus, 5–9 Oktober) × 3 kelas (contoh: s.d. 15 Des 2026 = 105 × 3 = 315 sesi). | |
| REK-03 ★ | Kelas yang semua jamnya diisi guru: 100% Rajin | Statistik → tab Keaktifan Pengisian. | XI-1 peringkat 1, % jam 100,0%, % harian 100,0%, label **Rajin**. X-1 **Cukup**, XI-2 **Kurang**. | |
| REK-04 | Aturan hitung harian | Hari tanpa input harian, siswa S di semua jam terisi. | Dihitung 1 hari S di rekap ringkas; siswa yang hanya C tetap dihitung hadir. | |
| REK-05 | Statistik: ekspor & grafik | Unduh CSV tiap tabel; Cetak Laporan PDF A4/F4; ubah periode tren. | CSV terbuka benar di Excel (pemisah `;`); PDF memuat tabel dan grafik. | |
| REK-06 | Riwayat siswa | Statistik → Rekap Absensi → klik nama di "Alpa Terbanyak". | Riwayat ketidakhadiran harian dan per jam siswa tersebut. | |
| REK-07 | Cache statistik | Buka Statistik, isi kehadiran satu kelas, buka Statistik lagi. | Angka langsung berubah (cache dihapus saat input). | |
| REK-08 | Rekap harian | Rekap Kehadiran → **Rekap Harian**, kelas XI-1, tanggal 14 Oktober 2026; centang **Tampilkan semua siswa**; Cetak PDF. Pilih juga 17 Agustus 2026. | Kolom jam ke-1…8 berisi jam & kode mapel; Anisa & Bagus S di semua jam (Status Harian S), Intan I, Kevin hanya C di jam 8 (Status Harian kosong, Jml Jam 1); keterangan sama digabung "(harian, jam 1–8)"; baris Jumlah 3,3,…,4. Bawaan hanya 4 siswa itu; dicentang → 8 siswa. 17 Agustus: pesan hari libur. Jam yang belum diisi tampil "–" abu-abu. PDF portrait sama dengan layar. | |
| REK-09 | Rekap mingguan | **Rekap Mingguan**, XI-1, "Minggu ke-14: 12–16 Oktober 2026"; Cetak PDF A4 dan F4. Pilih minggu ke-6 (17–21 Agustus). Bandingkan dengan Rekap Ringkas periode 12–16 Oktober. | Senin–Jumat, tiap hari kolom jam (dengan kode mapel) + Hr; total jam S/I/A/D/C dan hari tidak hadir per siswa sama dengan Rekap Ringkas periode yang sama. Minggu ke-6: Senin 17/8 diarsir "Libur". PDF landscape 1 halaman, kolom rata. Wali Kelas lain (Agus) membuka XI-1 → 403. | |
| REK-10 | Orientasi PDF | Di tiap tab Rekap Kehadiran, Rekap per Mapel, Cetak PDF (Guru/Siswa/Akun), dan Statistik lihat pilihan **Orientasi**. Di tab Matriks pilih Portrait lalu Cetak PDF; ulangi Landscape. Ubah URL PDF menjadi `orientasi=salah`. Buka Pratinjau Kop dengan `?orientasi=landscape`. | Terpilih bawaan: Landscape untuk Ringkas, Mingguan, Matriks; Portrait untuk Harian, Cabut, Mapel, Cetak, Statistik. Saat tabel yang disarankan landscape diubah ke Portrait muncul "Tabel ini disarankan landscape." PDF mengikuti pilihan; tabel Matriks/Mingguan portrait dikecilkan dan tetap muat 1 halaman. `salah` → orientasi bawaan. Pratinjau Kop tetap portrait. | |

## H. Keamanan dan server

| No | Skenario | Langkah | Hasil yang diharapkan | Hasil |
|---|---|---|---|---|
| KAM-01 | CSRF | Kirim POST (mis. form simpan kehadiran) tanpa/ dengan token salah. | **419** "Sesi Kedaluwarsa"; data tidak berubah. | |
| KAM-02 | XSS | Simpan nama siswa `<script>alert(1)</script>`; buka daftar siswa, rekap, PDF. | Tampil sebagai teks, tidak dijalankan. | |
| KAM-03 | File rahasia tidak bisa diunduh | Buka `/.env`, `/.git/config`, `/vendor/autoload.php`, `/storage/logs/`, `/database/schema.sql`, `/composer.json`. | **404/403** semua. | |
| KAM-04 | Header keamanan | `curl -I https://domain/login` | Ada `X-Frame-Options: SAMEORIGIN`, `X-Content-Type-Options: nosniff`, `Referrer-Policy: strict-origin-when-cross-origin`; cookie sesi `Secure; HttpOnly; SameSite=Lax`. | |
| KAM-05 | Error tidak tampil di produksi | Dengan `APP_DEBUG=false`, picu error (mis. ubah sementara `DB_PASSWORD` salah). | Halaman "Kesalahan Server" umum tanpa detail; detail ada di `storage/logs/app-*.log`. Kembalikan `.env`. | |
| KAM-06 | Upload terlalu besar | Unggah file > 20 MB. | **413** dari web server. | |
| KAM-07 | Gambar grafik PDF tidak valid | Kirim `grafik[peringkat]` berisi data bukan PNG atau > 1,5 MB ke `/admin/statistik/pdf`. | **422**; tidak ada file tersisa di `storage/cache/pdf/`. | |
| KAM-08 | Peran lewat URL | Guru membuka `/admin/...`, `/admin/statistik/data?jenis=keaktifan`. | **403**. | |
| KAM-09 | Sesi baru saat login | Catat cookie sesi sebelum login, login, bandingkan. | ID sesi berganti setelah login. | |
| KAM-10 | Admin pertama & lupa password | `sudo -u www-data php bin/buat-admin.php`: buat admin; jalankan lagi dengan username sama → `y`. | Admin dibuat; reset berhasil dan penguncian login dibuka. Password < 8 karakter atau mudah ditebak ditolak. | |
| KAM-11 | Instalasi & pembaruan otomatis | Di Ubuntu 24.04 bersih: `sudo bash deploy/install.sh` (isi domain, Admin). Jalankan lagi skrip yang sama. Lalu `sudo bash deploy/update.sh`. Ulangi `install.sh` dengan `--https=ya` saat domain belum mengarah ke server. | Aplikasi bisa dibuka & Admin bisa login; password DB tidak tampil di layar maupun log, `.env` mode 640. Jalankan ulang: data & `.env` tidak berubah, `schema.sql` tidak dijalankan. `update.sh` membuat backup di `/var/backups/kehadiran/` lalu berhasil. HTTPS gagal → instalasi selesai lewat HTTP dengan petunjuk `--https-saja`. | |
| KAM-12 | Backup harian | Di server: `sudo bash deploy/backup.sh`; `ls -l /var/backups/kehadiran`; `cat /etc/cron.d/kehadiran`. Ubah sementara `DB_DATABASE` di `.env` menjadi nama yang tidak ada, jalankan lagi, buka Beranda Admin, kembalikan `.env` dan jalankan lagi. Buat file uji `touch -d '15 days ago' /var/backups/kehadiran/kehadiran-harian-20260101-013000.sql.gz` lalu jalankan backup. | Terbentuk `…-harian-….sql.gz` dan `…-berkas-….tar.gz` (isi `.env` + `storage/uploads`), folder `root:www-data` 750, file 640; cron berisi baris 01.30. Gagal: tidak ada file setengah jadi, Beranda Admin "Backup otomatis terakhir (…) GAGAL: …"; setelah berhasil peringatan hilang. File > 14 hari terhapus; backup `update.sh` tidak tersentuh. | |
| KAM-13 | Halaman Backup | Admin → Sistem → Backup → Unduh: isi password salah, lalu benar. Salah 5 kali. Kirim POST `/admin/backup/unduh` dengan `nama=../../etc/passwd` / `status.json`. Guru membuka `/admin/backup`. | Daftar backup terbaru di atas dengan jenis dan ukuran. Password salah: "Password salah. Sisa percobaan: …"; benar: file terunduh utuh (`gunzip -t` lolos) dan audit log `unduh_backup`. 5 kali salah: dikunci 15 menit (login biasa tidak ikut terkunci). Nama palsu: "File backup tidak ditemukan." Guru: **403**. | |
