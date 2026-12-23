-- =====================================================================
-- Sistem Kehadiran Siswa - Data Contoh (seed)
-- Jalankan SETELAH schema.sql pada database yang masih kosong:
--   mysql -u USER -p NAMA_DB < database/seed.sql
--
-- Isi:
--   * 1 admin, 4 guru, 6 mapel, 26 siswa (5 tanpa NIS, 1 pindah, 1 keluar)
--   * Semester 2025/2026 Genap (arsip) dengan 2 kelas
--   * Semester 2026/2027 Ganjil (aktif) dengan 3 kelas
--   * Jam pelajaran (Senin-Kamis 8 jam, Jumat 6 jam), jadwal, hari libur
--   * Data kehadiran dibangkitkan secara deterministik (CRC32, tanpa RAND)
--     dari tanggal mulai semester s.d. HARI INI (atau tanggal selesai
--     semester jika sudah lewat), dengan profil kelas:
--        X-1  (aktif) : CUKUP  - ~80% jam terisi, campuran guru & sekretaris
--        XI-1 (aktif) : RAJIN  - 100% jam diisi guru mapel, 100% harian wali kelas
--        XI-2 (aktif) : KURANG - ~50% jam terisi
--
-- Akun demo (lihat README):
--   admin / admin123
--   budisantoso, sitirahmawati, agusprasetyo  / demo123
--   dewilestari  / guru123  (baru di-reset -> wajib ganti password)
--   Sekretaris: 0101234502 (Bella, tanpa NIS -> NISN), 25260002, 25260006,
--               25260016 / demo123
--   Sekretaris 25260011 (Oktavia) / siswa123 (akun baru -> wajib ganti password)
--   Sekretaris 25260014 (Sinta) / demo123 - NONAKTIF (sudah diganti)
-- Password default: guru = guru123, sekretaris = siswa123
-- =====================================================================

SET NAMES utf8mb4;
SET time_zone = '+07:00';

-- Tabel bantu sementara (dihapus lagi di akhir file)
DROP TABLE IF EXISTS _seed_absen;
DROP TABLE IF EXISTS _seed_hari;
DROP TABLE IF EXISTS _seed_kelas;
DROP TABLE IF EXISTS _seed_hari_sekolah;
DROP TABLE IF EXISTS _seed_jam;
DROP TABLE IF EXISTS _seed_anggota;

-- ---------------------------------------------------------------------
-- Pengaturan sekolah
-- ---------------------------------------------------------------------
REPLACE INTO pengaturan (`key`, `value`) VALUES
    ('kop_instansi', 'PEMERINTAH PROVINSI CONTOH\nDINAS PENDIDIKAN'),
    ('nama_sekolah', 'SMA Negeri Contoh'),
    ('alamat_sekolah', 'Jl. Pendidikan No. 1, Kelurahan Contoh\nKecamatan Contoh, Kota Contoh 12345\nTelp. (0123) 456789, Pos-el: info@sman-contoh.sch.id'),
    ('logo_sekolah', ''),
    ('logo_pemda', ''),
    ('kepala_sekolah_nama', 'Drs. Hendra Wijaya, M.Pd.'),
    ('kepala_sekolah_nip', '196805121994031004'),
    ('zona_waktu', 'Asia/Jakarta'),
    ('password_default_guru_hash', '$2y$10$B6rO2r/YNcREYGR9K7AqNeoJSLyD3or7XKotU/JF0ZU9Zf0GJvzzy'),
    ('password_default_sekretaris_hash', '$2y$10$K7sDIG7Os8pCOkZUjc/.QupOF8jCMbA8id/fmmZfV58ZGWkXAQY9.'),
    ('batas_edit_hari', '3'),
    ('ambang_rajin', '90'),
    ('ambang_cukup', '70'),
    ('batas_alpa_hari', '3'),
    ('batas_cabut_jam', '4');

-- ---------------------------------------------------------------------
-- Mata pelajaran
-- ---------------------------------------------------------------------
INSERT INTO mapel (id, kode, nama) VALUES
    (1, 'MTK', 'Matematika'),
    (2, 'BIN', 'Bahasa Indonesia'),
    (3, 'BIG', 'Bahasa Inggris'),
    (4, 'FIS', 'Fisika'),
    (5, 'BIO', 'Biologi'),
    (6, 'SEJ', 'Sejarah Indonesia');

-- ---------------------------------------------------------------------
-- Guru (Agus Prasetyo: guru honorer tanpa NIP)
-- ---------------------------------------------------------------------
INSERT INTO guru (id, nama, nip, email, status) VALUES
    (1, 'Budi Santoso',   '197805122005011003', 'budi.santoso@contoh.sch.id', 'aktif'),
    (2, 'Siti Rahmawati', '198203152008012011', NULL,                         'aktif'),
    (3, 'Agus Prasetyo',  NULL,                 'agus.prasetyo@contoh.sch.id','aktif'),
    (4, 'Dewi Lestari',   '199001202015032002', NULL,                         'aktif');

-- Budi: MTK + FIS, Siti: BIN, Agus: BIG + SEJ, Dewi: BIO
INSERT INTO guru_mapel (guru_id, mapel_id) VALUES
    (1, 1), (1, 4),
    (2, 2),
    (3, 3), (3, 6),
    (4, 5);

-- ---------------------------------------------------------------------
-- Siswa
--   1-8   : angkatan 2026 (kelas X-1)  -> 4 siswa belum punya NIS
--   9-16  : angkatan 2025 (kelas XI-1)
--   17-24 : angkatan 2025 (kelas XI-2) -> 1 siswa belum punya NIS
--   25-26 : sudah tidak aktif (pindah / keluar) - hanya ada di semester arsip
-- ---------------------------------------------------------------------
INSERT INTO siswa (id, nama, jenis_kelamin, nis, nisn, status) VALUES
    (1,  'Ahmad Fauzi',          'L', '26270001', '0101234501', 'aktif'),
    (2,  'Bella Safitri',        'P', NULL,       '0101234502', 'aktif'),
    (3,  'Citra Ayu Lestari',    'P', '26270003', '0101234503', 'aktif'),
    (4,  'Dimas Pratama',        'L', NULL,       '0101234504', 'aktif'),
    (5,  'Eka Putri Wulandari',  'P', '26270005', '0101234505', 'aktif'),
    (6,  'Fajar Nugroho',        'L', NULL,       '0101234506', 'aktif'),
    (7,  'Gita Permatasari',     'P', '26270007', '0101234507', 'aktif'),
    (8,  'Hendra Saputra',       'L', NULL,       '0101234508', 'aktif'),
    (9,  'Aditya Rahman',        'L', '25260001', '0091234501', 'aktif'),
    (10, 'Anisa Rahmawati',      'P', '25260002', '0091234502', 'aktif'),
    (11, 'Bagus Setiawan',       'L', '25260003', '0091234503', 'aktif'),
    (12, 'Dinda Maharani',       'P', '25260004', '0091234504', 'aktif'),
    (13, 'Farhan Hidayat',       'L', '25260005', '0091234505', 'aktif'),
    (14, 'Intan Nuraini',        'P', '25260006', '0091234506', 'aktif'),
    (15, 'Kevin Wijaya',         'L', '25260007', '0091234507', 'aktif'),
    (16, 'Laras Sekar Arum',     'P', '25260008', '0091234508', 'aktif'),
    (17, 'Maya Anggraini',       'P', '25260009', '0091234509', 'aktif'),
    (18, 'Nanda Putra',          'L', '25260010', '0091234510', 'aktif'),
    (19, 'Oktavia Sari',         'P', '25260011', '0091234511', 'aktif'),
    (20, 'Putri Handayani',      'P', NULL,       '0091234512', 'aktif'),
    (21, 'Rizky Ramadhan',       'L', '25260013', '0091234513', 'aktif'),
    (22, 'Sinta Dewi',           'P', '25260014', '0091234514', 'aktif'),
    (23, 'Taufik Hidayat',       'L', '25260015', '0091234515', 'aktif'),
    (24, 'Yoga Pratama',         'L', '25260016', '0091234516', 'aktif'),
    (25, 'Wahyu Kurniawan',      'L', '25260017', '0091234517', 'pindah'),
    (26, 'Zahra Amelia',         'P', '25260018', '0091234518', 'keluar');

-- ---------------------------------------------------------------------
-- Akun pengguna
--   demo123  : $2y$10$koro73F1OkWkEAFjBWkNyeFteZRHLRTeOLSu4emAhqqFVNpNZ4tL2
--   admin123 : $2y$10$Hibtn4lkcapytG9o3KFQYe1krWQgP1xQnHF2GDMGll4LMEiXC52ea
--   guru123  : (sama dengan password default guru)
--   siswa123 : (sama dengan password default sekretaris)
-- ---------------------------------------------------------------------
INSERT INTO users (id, username, password_hash, tipe, guru_id, siswa_id, wajib_ganti_password, aktif, last_login_at, password_changed_at) VALUES
    (1,  'admin',         '$2y$10$Hibtn4lkcapytG9o3KFQYe1krWQgP1xQnHF2GDMGll4LMEiXC52ea', 'admin', NULL, NULL, 0, 1, NOW() - INTERVAL 1 DAY,  '2026-07-01 08:00:00'),
    (2,  'budisantoso',   '$2y$10$koro73F1OkWkEAFjBWkNyeFteZRHLRTeOLSu4emAhqqFVNpNZ4tL2', 'guru',  1,    NULL, 0, 1, NOW() - INTERVAL 1 DAY,  '2026-07-13 07:05:00'),
    (3,  'sitirahmawati', '$2y$10$koro73F1OkWkEAFjBWkNyeFteZRHLRTeOLSu4emAhqqFVNpNZ4tL2', 'guru',  2,    NULL, 0, 1, NOW() - INTERVAL 1 DAY,  '2026-01-05 07:10:00'),
    (4,  'agusprasetyo',  '$2y$10$koro73F1OkWkEAFjBWkNyeFteZRHLRTeOLSu4emAhqqFVNpNZ4tL2', 'guru',  3,    NULL, 0, 1, NOW() - INTERVAL 2 DAY,  '2026-01-05 07:15:00'),
    (5,  'dewilestari',   '$2y$10$B6rO2r/YNcREYGR9K7AqNeoJSLyD3or7XKotU/JF0ZU9Zf0GJvzzy', 'guru',  4,    NULL, 1, 1, NOW() - INTERVAL 3 DAY,  NULL),
    (6,  '0101234502',    '$2y$10$koro73F1OkWkEAFjBWkNyeFteZRHLRTeOLSu4emAhqqFVNpNZ4tL2', 'siswa', NULL, 2,    0, 1, NOW() - INTERVAL 1 DAY,  '2026-07-20 07:00:00'),
    (7,  '25260002',      '$2y$10$koro73F1OkWkEAFjBWkNyeFteZRHLRTeOLSu4emAhqqFVNpNZ4tL2', 'siswa', NULL, 10,   0, 1, NOW() - INTERVAL 10 DAY, '2026-01-12 07:00:00'),
    (8,  '25260006',      '$2y$10$koro73F1OkWkEAFjBWkNyeFteZRHLRTeOLSu4emAhqqFVNpNZ4tL2', 'siswa', NULL, 14,   0, 1, NOW() - INTERVAL 20 DAY, '2026-07-20 07:00:00'),
    (9,  '25260011',      '$2y$10$K7sDIG7Os8pCOkZUjc/.QupOF8jCMbA8id/fmmZfV58ZGWkXAQY9.', 'siswa', NULL, 19,   1, 1, NULL,                    NULL),
    (10, '25260014',      '$2y$10$koro73F1OkWkEAFjBWkNyeFteZRHLRTeOLSu4emAhqqFVNpNZ4tL2', 'siswa', NULL, 22,   0, 0, '2026-06-19 13:00:00',   '2026-01-12 07:00:00'),
    (11, '25260016',      '$2y$10$koro73F1OkWkEAFjBWkNyeFteZRHLRTeOLSu4emAhqqFVNpNZ4tL2', 'siswa', NULL, 24,   0, 1, NOW() - INTERVAL 1 DAY,  '2026-07-20 07:00:00');

-- ---------------------------------------------------------------------
-- Semester (semester 1 dibuat 'draft' dulu agar data kehadirannya bisa
-- dimasukkan, lalu diubah menjadi 'arsip' di akhir file ini)
-- ---------------------------------------------------------------------
INSERT INTO semester (id, tahun_ajaran, semester, tgl_mulai, tgl_selesai, status) VALUES
    (1, '2025/2026', 'Genap',  '2026-01-05', '2026-06-19', 'draft'),
    (2, '2026/2027', 'Ganjil', '2026-07-13', '2026-12-19', 'aktif');

-- ---------------------------------------------------------------------
-- Kelas
-- ---------------------------------------------------------------------
INSERT INTO kelas (id, semester_id, nama, tingkat, wali_kelas_id) VALUES
    (1, 1, 'X-1',  10, 2),
    (2, 1, 'X-2',  10, 3),
    (3, 2, 'X-1',  10, 1),
    (4, 2, 'XI-1', 11, 2),
    (5, 2, 'XI-2', 11, 3);

-- ---------------------------------------------------------------------
-- Anggota kelas (nomor absen urut abjad per kelas)
-- ---------------------------------------------------------------------
CREATE TABLE _seed_anggota (
    semester_id INT UNSIGNED NOT NULL,
    kelas_id    INT UNSIGNED NOT NULL,
    siswa_id    INT UNSIGNED NOT NULL
) ENGINE=InnoDB;

INSERT INTO _seed_anggota (semester_id, kelas_id, siswa_id) VALUES
    -- 2025/2026 Genap
    (1, 1, 9), (1, 1, 10), (1, 1, 11), (1, 1, 12), (1, 1, 13), (1, 1, 14), (1, 1, 15), (1, 1, 16), (1, 1, 26),
    (1, 2, 17), (1, 2, 18), (1, 2, 19), (1, 2, 20), (1, 2, 21), (1, 2, 22), (1, 2, 23), (1, 2, 24), (1, 2, 25),
    -- 2026/2027 Ganjil
    (2, 3, 1), (2, 3, 2), (2, 3, 3), (2, 3, 4), (2, 3, 5), (2, 3, 6), (2, 3, 7), (2, 3, 8),
    (2, 4, 9), (2, 4, 10), (2, 4, 11), (2, 4, 12), (2, 4, 13), (2, 4, 14), (2, 4, 15), (2, 4, 16),
    (2, 5, 17), (2, 5, 18), (2, 5, 19), (2, 5, 20), (2, 5, 21), (2, 5, 22), (2, 5, 23), (2, 5, 24);

INSERT INTO anggota_kelas (semester_id, kelas_id, siswa_id, no_absen)
SELECT m.semester_id, m.kelas_id, m.siswa_id,
       ROW_NUMBER() OVER (PARTITION BY m.kelas_id ORDER BY s.nama, s.id)
  FROM _seed_anggota m
  JOIN siswa s ON s.id = m.siswa_id;

-- ---------------------------------------------------------------------
-- Sekretaris kelas
-- ---------------------------------------------------------------------
INSERT INTO sekretaris_kelas (kelas_id, siswa_id, user_id) VALUES
    (1, 10, 7),   -- arsip X-1  : Anisa
    (2, 22, 10),  -- arsip X-2  : Sinta (akunnya kini nonaktif karena sudah diganti)
    (3, 2,  6),   -- aktif X-1  : Bella (tanpa NIS -> username NISN)
    (4, 10, 7),   -- aktif XI-1 : Anisa
    (4, 14, 8),   -- aktif XI-1 : Intan
    (5, 24, 11),  -- aktif XI-2 : Yoga
    (5, 19, 9);   -- aktif XI-2 : Oktavia (akun baru, wajib ganti password)

-- ---------------------------------------------------------------------
-- Jam pelajaran: 5 hari sekolah. Senin-Kamis 8 jam, Jumat 6 jam.
-- ---------------------------------------------------------------------
CREATE TABLE _seed_jam (
    jam_ke      TINYINT UNSIGNED NOT NULL,
    jam_mulai   TIME NOT NULL,
    jam_selesai TIME NOT NULL
) ENGINE=InnoDB;

INSERT INTO _seed_jam (jam_ke, jam_mulai, jam_selesai) VALUES
    (1, '07:15:00', '08:00:00'),
    (2, '08:00:00', '08:45:00'),
    (3, '08:45:00', '09:30:00'),
    (4, '09:30:00', '10:15:00'),
    (5, '10:30:00', '11:15:00'),
    (6, '11:15:00', '12:00:00'),
    (7, '12:30:00', '13:15:00'),
    (8, '13:15:00', '14:00:00');

CREATE TABLE _seed_hari_sekolah (hari TINYINT UNSIGNED NOT NULL, jumlah_jam TINYINT UNSIGNED NOT NULL) ENGINE=InnoDB;
INSERT INTO _seed_hari_sekolah (hari, jumlah_jam) VALUES (1, 8), (2, 8), (3, 8), (4, 8), (5, 6);

INSERT INTO jam_pelajaran (semester_id, hari, jam_ke, jam_mulai, jam_selesai)
SELECT sm.id, hs.hari, j.jam_ke, j.jam_mulai, j.jam_selesai
  FROM semester sm
  CROSS JOIN _seed_hari_sekolah hs
  JOIN _seed_jam j ON j.jam_ke <= hs.jumlah_jam
 ORDER BY sm.id, hs.hari, j.jam_ke;

-- ---------------------------------------------------------------------
-- Profil kelas untuk pembangkitan data
--   k              : urutan kelas dalam semester (untuk rotasi jadwal)
--   pj_guru/pj_sek : % slot per jam yang diisi guru mapel / sekretaris
--   ph_wali/ph_sek : % hari yang diisi wali kelas / sekretaris
--   tepat          : % pengisian guru/wali yang dilakukan di hari yang sama
-- ---------------------------------------------------------------------
CREATE TABLE _seed_kelas (
    kelas_id     INT UNSIGNED NOT NULL,
    semester_id  INT UNSIGNED NOT NULL,
    k            TINYINT UNSIGNED NOT NULL,
    wali_user_id INT UNSIGNED NOT NULL,
    sek_user_id  INT UNSIGNED NOT NULL,
    pj_guru      TINYINT UNSIGNED NOT NULL,
    pj_sek       TINYINT UNSIGNED NOT NULL,
    ph_wali      TINYINT UNSIGNED NOT NULL,
    ph_sek       TINYINT UNSIGNED NOT NULL,
    tepat        TINYINT UNSIGNED NOT NULL
) ENGINE=InnoDB;

INSERT INTO _seed_kelas VALUES
    (1, 1, 0, 3, 7,   85,  8,  90,  5, 92),  -- arsip X-1
    (2, 1, 1, 4, 10,  70, 10,  75, 10, 85),  -- arsip X-2
    (3, 2, 0, 2, 6,   65, 17,  70, 15, 85),  -- aktif X-1  : CUKUP
    (4, 2, 1, 3, 7,  100,  0, 100,  0, 97),  -- aktif XI-1 : RAJIN
    (5, 2, 2, 4, 11,  35, 15,  40, 15, 60);  -- aktif XI-2 : KURANG

-- ---------------------------------------------------------------------
-- Jadwal: blok 2 jam. Guru dirotasi per blok sehingga tidak pernah bentrok
--   p    = indeks blok dalam seminggu (Senin blok 0-3, ..., Jumat blok 16-18)
--   guru = ((p + k) mod 4) + 1
--   Guru dengan 2 mapel bergantian mapel setiap putaran rotasi.
-- ---------------------------------------------------------------------
INSERT INTO jadwal (semester_id, kelas_id, hari, jam_ke, mapel_id, guru_id)
SELECT x.semester_id, x.kelas_id, x.hari, x.jam_ke,
       CASE x.guru_id
           WHEN 1 THEN IF(MOD(FLOOR(x.p / 4), 2) = 0, 1, 4)  -- MTK / FIS
           WHEN 2 THEN 2                                     -- BIN
           WHEN 3 THEN IF(MOD(FLOOR(x.p / 4), 2) = 0, 3, 6)  -- BIG / SEJ
           ELSE 5                                            -- BIO
       END AS mapel_id,
       x.guru_id
  FROM (
        SELECT jp.semester_id, kp.kelas_id, jp.hari, jp.jam_ke,
               (jp.hari - 1) * 4 + FLOOR((jp.jam_ke - 1) / 2) AS p,
               MOD((jp.hari - 1) * 4 + FLOOR((jp.jam_ke - 1) / 2) + kp.k, 4) + 1 AS guru_id
          FROM jam_pelajaran jp
          JOIN _seed_kelas kp ON kp.semester_id = jp.semester_id
       ) x
 ORDER BY x.semester_id, x.kelas_id, x.hari, x.jam_ke;

-- ---------------------------------------------------------------------
-- Hari libur (contoh; sesuaikan dengan kalender pendidikan daerah)
-- ---------------------------------------------------------------------
INSERT INTO hari_libur (tanggal, keterangan) VALUES
    ('2026-01-16', 'Isra Mi''raj Nabi Muhammad SAW'),
    ('2026-02-17', 'Tahun Baru Imlek'),
    ('2026-03-19', 'Hari Suci Nyepi'),
    ('2026-03-20', 'Hari Raya Idul Fitri'),
    ('2026-03-23', 'Libur Idul Fitri'),
    ('2026-03-24', 'Libur Idul Fitri'),
    ('2026-03-25', 'Libur Idul Fitri'),
    ('2026-03-26', 'Libur Idul Fitri'),
    ('2026-03-27', 'Libur Idul Fitri'),
    ('2026-04-03', 'Wafat Yesus Kristus'),
    ('2026-05-01', 'Hari Buruh Internasional'),
    ('2026-05-14', 'Kenaikan Yesus Kristus'),
    ('2026-05-27', 'Hari Raya Idul Adha'),
    ('2026-06-01', 'Hari Lahir Pancasila'),
    ('2026-08-17', 'Hari Kemerdekaan Republik Indonesia'),
    ('2026-08-25', 'Maulid Nabi Muhammad SAW'),
    ('2026-10-05', 'Libur Tengah Semester Ganjil'),
    ('2026-10-06', 'Libur Tengah Semester Ganjil'),
    ('2026-10-07', 'Libur Tengah Semester Ganjil'),
    ('2026-10-08', 'Libur Tengah Semester Ganjil'),
    ('2026-10-09', 'Libur Tengah Semester Ganjil');

-- ---------------------------------------------------------------------
-- Hari efektif tiap semester: hari sekolah, bukan hari libur,
-- dari tgl_mulai s.d. MIN(tgl_selesai, hari ini)
-- ---------------------------------------------------------------------
CREATE TABLE _seed_hari (
    semester_id INT UNSIGNED NOT NULL,
    tanggal     DATE NOT NULL,
    hari        TINYINT UNSIGNED NOT NULL,
    PRIMARY KEY (semester_id, tanggal)
) ENGINE=InnoDB;

INSERT INTO _seed_hari (semester_id, tanggal, hari)
WITH RECURSIVE d (semester_id, tanggal, batas) AS (
    SELECT id, tgl_mulai, LEAST(tgl_selesai, CURDATE()) FROM semester
    UNION ALL
    SELECT semester_id, tanggal + INTERVAL 1 DAY, batas FROM d WHERE tanggal < batas
)
SELECT d.semester_id, d.tanggal, WEEKDAY(d.tanggal) + 1
  FROM d
 WHERE d.tanggal <= d.batas
   AND NOT EXISTS (SELECT 1 FROM hari_libur hl WHERE hl.tanggal = d.tanggal)
   AND EXISTS (SELECT 1 FROM jam_pelajaran jp
                WHERE jp.semester_id = d.semester_id
                  AND jp.hari = WEEKDAY(d.tanggal) + 1);

-- ---------------------------------------------------------------------
-- "Kebenaran" ketidakhadiran harian per siswa (sekitar 5-6% per hari).
-- Siswa 4 (Dimas) dan 15 (Kevin) cenderung sering Alpa.
-- ---------------------------------------------------------------------
CREATE TABLE _seed_absen (
    semester_id INT UNSIGNED NOT NULL,
    kelas_id    INT UNSIGNED NOT NULL,
    siswa_id    INT UNSIGNED NOT NULL,
    tanggal     DATE NOT NULL,
    status      CHAR(1) NOT NULL,
    keterangan  VARCHAR(255) NULL,
    PRIMARY KEY (siswa_id, tanggal),
    KEY idx_seed_absen_kelas (kelas_id, tanggal)
) ENGINE=InnoDB;

INSERT INTO _seed_absen (semester_id, kelas_id, siswa_id, tanggal, status, keterangan)
SELECT y.semester_id, y.kelas_id, y.siswa_id, y.tanggal, y.status,
       CASE y.status
           WHEN 'S' THEN ELT(1 + MOD(y.r, 3), 'Demam', 'Sakit perut', 'Surat keterangan dokter')
           WHEN 'I' THEN ELT(1 + MOD(y.r, 2), 'Acara keluarga', 'Keperluan keluarga')
           WHEN 'D' THEN ELT(1 + MOD(y.r, 3), 'Lomba OSN tingkat kabupaten', 'Kegiatan OSIS', 'Latihan Paskibra')
           ELSE NULL
       END
  FROM (
        SELECT x.*,
               CASE
                   WHEN x.r < 25 THEN 'S'
                   WHEN x.r < 40 THEN 'I'
                   WHEN x.r < IF(x.siswa_id IN (4, 15), 110, 48) THEN 'A'
                   WHEN x.r < IF(x.siswa_id IN (4, 15), 118, 56) THEN 'D'
                   ELSE NULL
               END AS status
          FROM (
                SELECT h.semester_id, a.kelas_id, a.siswa_id, h.tanggal,
                       MOD(CRC32(CONCAT('A', a.siswa_id, '|', h.tanggal)), 1000) AS r
                  FROM _seed_hari h
                  JOIN anggota_kelas a ON a.semester_id = h.semester_id
               ) x
       ) y
 WHERE y.status IS NOT NULL;

-- ---------------------------------------------------------------------
-- Sesi HARIAN
-- ---------------------------------------------------------------------
INSERT INTO sesi_kehadiran (semester_id, kelas_id, tanggal, jenis, jam_ke, jadwal_id,
                            diisi_oleh, peran_pengisi, diverifikasi_oleh, created_at, updated_at)
SELECT x.semester_id, x.kelas_id, x.tanggal, 'harian', 0, NULL,
       IF(x.r < x.ph_wali, x.wali_user_id, x.sek_user_id),
       IF(x.r < x.ph_wali, 'wali_kelas', 'sekretaris'),
       IF(x.r >= x.ph_wali AND MOD(x.rt, 2) = 0, x.wali_user_id, NULL),
       x.waktu, x.waktu
  FROM (
        SELECT h.semester_id, h.tanggal, kp.kelas_id, kp.wali_user_id, kp.sek_user_id,
               kp.ph_wali, kp.ph_sek,
               MOD(CRC32(CONCAT('H', kp.kelas_id, '|', h.tanggal)), 100)  AS r,
               MOD(CRC32(CONCAT('HT', kp.kelas_id, '|', h.tanggal)), 100) AS rt,
               LEAST(NOW(),
                     IF(MOD(CRC32(CONCAT('H', kp.kelas_id, '|', h.tanggal)), 100) < kp.ph_wali
                        AND MOD(CRC32(CONCAT('HT', kp.kelas_id, '|', h.tanggal)), 100) >= kp.tepat
                        AND h.tanggal < CURDATE() - INTERVAL 2 DAY,
                        TIMESTAMP(h.tanggal + INTERVAL 1 DAY, '19:30:00'),
                        TIMESTAMP(h.tanggal, '07:20:00'))) AS waktu
          FROM _seed_hari h
          JOIN _seed_kelas kp ON kp.semester_id = h.semester_id
       ) x
 WHERE x.r < x.ph_wali + x.ph_sek;

-- ---------------------------------------------------------------------
-- Sesi PER JAM (hanya jam yang sudah selesai untuk hari ini)
--   Guru 1 (Budi) sedikit lebih rajin, guru 4 (Dewi) lebih jarang mengisi,
--   kecuali pada kelas berprofil 100%.
-- ---------------------------------------------------------------------
INSERT INTO sesi_kehadiran (semester_id, kelas_id, tanggal, jenis, jam_ke, jadwal_id,
                            diisi_oleh, peran_pengisi, diverifikasi_oleh, created_at, updated_at)
SELECT x.semester_id, x.kelas_id, x.tanggal, 'per_jam', x.jam_ke, x.jadwal_id,
       IF(x.r < x.thr_guru, x.guru_id + 1, x.sek_user_id),
       IF(x.r < x.thr_guru, 'guru_mapel', 'sekretaris'),
       IF(x.r >= x.thr_guru AND MOD(x.rt, 3) = 0, x.wali_user_id, NULL),
       x.waktu, x.waktu
  FROM (
        SELECT z.*,
               LEAST(NOW(),
                     IF(z.r < z.thr_guru
                        AND z.rt >= z.tepat
                        AND z.tanggal < CURDATE() - INTERVAL 2 DAY,
                        TIMESTAMP(z.tanggal + INTERVAL (1 + MOD(z.rt, 2)) DAY, '20:00:00'),
                        TIMESTAMP(z.tanggal, z.jam_selesai) + INTERVAL MOD(z.rt, 10) MINUTE)) AS waktu
          FROM (
                SELECT h.semester_id, h.tanggal, j.kelas_id, j.jam_ke, j.id AS jadwal_id, j.guru_id,
                       jp.jam_selesai, kp.wali_user_id, kp.sek_user_id, kp.pj_sek, kp.tepat,
                       IF(kp.pj_guru >= 100, 100,
                          kp.pj_guru + CASE j.guru_id WHEN 1 THEN 10 WHEN 4 THEN -15 ELSE 0 END) AS thr_guru,
                       MOD(CRC32(CONCAT('J', j.kelas_id, '|', h.tanggal, '|', j.jam_ke)), 100)  AS r,
                       MOD(CRC32(CONCAT('JT', j.kelas_id, '|', h.tanggal, '|', j.jam_ke)), 100) AS rt
                  FROM _seed_hari h
                  JOIN _seed_kelas kp ON kp.semester_id = h.semester_id
                  JOIN jadwal j ON j.semester_id = h.semester_id
                               AND j.kelas_id = kp.kelas_id
                               AND j.hari = h.hari
                  JOIN jam_pelajaran jp ON jp.semester_id = j.semester_id
                                       AND jp.hari = j.hari
                                       AND jp.jam_ke = j.jam_ke
                 WHERE h.tanggal < CURDATE()
                    OR jp.jam_selesai <= CURTIME()
               ) z
       ) x
 WHERE x.r < x.thr_guru + x.pj_sek;

-- ---------------------------------------------------------------------
-- Kehadiran pada sesi HARIAN (S/I/A/D)
-- ---------------------------------------------------------------------
INSERT INTO kehadiran (sesi_id, siswa_id, status, keterangan)
SELECT s.id, a.siswa_id, a.status, a.keterangan
  FROM sesi_kehadiran s
  JOIN _seed_absen a ON a.kelas_id = s.kelas_id AND a.tanggal = s.tanggal
 WHERE s.jenis = 'harian';

-- ---------------------------------------------------------------------
-- Kehadiran pada sesi PER JAM: status harian terbawa ke setiap jam
-- ---------------------------------------------------------------------
INSERT INTO kehadiran (sesi_id, siswa_id, status, keterangan)
SELECT s.id, a.siswa_id, a.status, a.keterangan
  FROM sesi_kehadiran s
  JOIN _seed_absen a ON a.kelas_id = s.kelas_id AND a.tanggal = s.tanggal
 WHERE s.jenis = 'per_jam';

-- ---------------------------------------------------------------------
-- Kehadiran pada sesi PER JAM: Cabut (C) bagi siswa yang masuk sekolah.
-- Jam 7-8 (setelah istirahat siang) lebih rawan; siswa 15 (Kevin) dan
-- 23 (Taufik) sering cabut.
-- ---------------------------------------------------------------------
INSERT INTO kehadiran (sesi_id, siswa_id, status, keterangan)
SELECT s.id, ak.siswa_id, 'C',
       ELT(1 + MOD(CRC32(CONCAT('CK', ak.siswa_id, '|', s.tanggal, '|', s.jam_ke)), 2),
           'Tidak kembali ke kelas setelah istirahat', 'Keluar kelas tanpa izin')
  FROM sesi_kehadiran s
  JOIN anggota_kelas ak ON ak.semester_id = s.semester_id AND ak.kelas_id = s.kelas_id
  LEFT JOIN _seed_absen a ON a.siswa_id = ak.siswa_id AND a.tanggal = s.tanggal
 WHERE s.jenis = 'per_jam'
   AND a.siswa_id IS NULL
   AND MOD(CRC32(CONCAT('C', ak.siswa_id, '|', s.tanggal, '|', s.jam_ke)), 1000)
       < IF(ak.siswa_id IN (15, 23), IF(s.jam_ke >= 7, 150, 40), IF(s.jam_ke >= 7, 12, 4));

-- ---------------------------------------------------------------------
-- Bersihkan tabel bantu & arsipkan semester lama
-- ---------------------------------------------------------------------
DROP TABLE _seed_absen;
DROP TABLE _seed_hari;
DROP TABLE _seed_kelas;
DROP TABLE _seed_hari_sekolah;
DROP TABLE _seed_jam;
DROP TABLE _seed_anggota;

UPDATE semester SET status = 'arsip' WHERE id = 1;
