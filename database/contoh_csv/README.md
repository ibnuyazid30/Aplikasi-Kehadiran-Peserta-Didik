# Contoh file CSV untuk uji import

File di folder ini sengaja berisi baris valid **dan** baris error untuk menguji halaman pratinjau import
(menu Admin → Import CSV). Hasil yang diharapkan bila diimpor ke data seed (`database/seed.sql`):

## contoh_guru.csv (pemisah titik koma, UTF-8 dengan BOM)

| Baris | Data | Status | Alasan |
|---|---|---|---|
| 2 | Rina Kartika | Baru | |
| 3 | Hendro Wibowo | Baru | honorer, username dibuat otomatis |
| 4 | Agus Prasetyo | Update | cocok berdasarkan username (NIP kosong) |
| 5 | Budi Santoso | Update | cocok berdasarkan NIP |
| 6 | Joko Susilo | Error | NIP harus 18 digit |
| 7 | Lina Marlina | Error | mapel lebih dari 2 (MTK, BIN, BIG) |
| 8 | Wawan Setiawan | Error | kode mapel KIM tidak ditemukan (kecuali mapel KIM sudah diimpor) |
| 9 | Yanti Rahayu | Error | format email tidak valid |
| 10 | Rini Kartini | Error | NIP duplikat dengan baris 2 |
| 11 | (nama kosong) | Error | nama wajib diisi |
| 13 | Teguh Santosa | Baru | spasi berlebih dirapikan; baris kosong 12 diabaikan |

## contoh_siswa.csv (pemisah koma, tanpa BOM; semester tujuan: 2026/2027 Ganjil)

| Baris | Data | Status | Alasan |
|---|---|---|---|
| 2 | Raka Aditya | Baru | NIS kosong |
| 3 | Salsa Nabila | Baru | |
| 4 | Ahmad Fauzi | Update | cocok berdasarkan NISN |
| 5 | Hendra Saputra Wijaya | Update | nama diperbarui |
| 6 | Tono Sugiarto | Error | NISN harus 10 digit |
| 7 | Umi Kalsum | Error | kelas XII-9 tidak ditemukan |
| 8 | Vina Melati | Error | NIS sudah dipakai siswa lain |
| 9 | Wulan Sari | Error | jenis kelamin harus L atau P |
| 10 | Xaverius Adi | Error | NISN duplikat dengan baris 2 |
| 12 | Yudi Hermawan | Baru | tanda kutip, spasi, huruf kecil `l` dan `xi-2` tetap terbaca |
| 13 | Zaki Mubarak | Error | kelas wajib diisi |

## contoh_mapel.csv (pemisah koma)

| Baris | Data | Status | Alasan |
|---|---|---|---|
| 2 | KIM Kimia | Baru | |
| 3 | MTK Matematika Wajib | Update | cocok berdasarkan kode |
| 4 | (kode kosong) | Error | kode wajib diisi |
| 5 | EKO Ekonomi | Baru | |
| 6 | EKO Ekonomi Lanjut | Error | kode duplikat dengan baris 5 |
