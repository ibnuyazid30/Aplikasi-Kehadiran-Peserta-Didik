-- =====================================================================
-- Sistem Kehadiran Siswa - Skema Database
-- Kompatibel: MySQL 8.0.16+ / MariaDB 10.6+
-- Jalankan dengan klien mysql/mariadb (file ini memakai DELIMITER):
--   mysql -u USER -p NAMA_DB < database/schema.sql
-- =====================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

DROP TRIGGER IF EXISTS trg_guru_mapel_bi;
DROP TRIGGER IF EXISTS trg_guru_mapel_bu;
DROP TRIGGER IF EXISTS trg_semester_bi;
DROP TRIGGER IF EXISTS trg_semester_bu;
DROP TRIGGER IF EXISTS trg_sekretaris_kelas_bi;
DROP TRIGGER IF EXISTS trg_sekretaris_kelas_bu;
DROP TRIGGER IF EXISTS trg_sesi_kehadiran_bi;
DROP TRIGGER IF EXISTS trg_sesi_kehadiran_bu;
DROP TRIGGER IF EXISTS trg_sesi_kehadiran_bd;
DROP TRIGGER IF EXISTS trg_kehadiran_bi;
DROP TRIGGER IF EXISTS trg_kehadiran_bu;
DROP TRIGGER IF EXISTS trg_kehadiran_bd;

DROP TABLE IF EXISTS audit_log;
DROP TABLE IF EXISTS import_log;
DROP TABLE IF EXISTS kehadiran;
DROP TABLE IF EXISTS sesi_kehadiran;
DROP TABLE IF EXISTS hari_libur;
DROP TABLE IF EXISTS jadwal;
DROP TABLE IF EXISTS jam_pelajaran;
DROP TABLE IF EXISTS sekretaris_kelas;
DROP TABLE IF EXISTS kenaikan_draft;
DROP TABLE IF EXISTS anggota_kelas;
DROP TABLE IF EXISTS kelas;
DROP TABLE IF EXISTS siswa;
DROP TABLE IF EXISTS semester;
DROP TABLE IF EXISTS guru_mapel;
DROP TABLE IF EXISTS mapel;
DROP TABLE IF EXISTS users;
DROP TABLE IF EXISTS guru;
DROP TABLE IF EXISTS pengaturan;

SET FOREIGN_KEY_CHECKS = 1;

-- ---------------------------------------------------------------------
-- pengaturan: pasangan key/value konfigurasi sekolah
-- ---------------------------------------------------------------------
CREATE TABLE pengaturan (
    `key`   VARCHAR(64) NOT NULL,
    `value` TEXT        NULL,
    PRIMARY KEY (`key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- guru: data induk guru (tidak dihapus, hanya dinonaktifkan)
-- ---------------------------------------------------------------------
CREATE TABLE guru (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    nama       VARCHAR(100) NOT NULL,
    nip        CHAR(18)     NULL,
    email      VARCHAR(100) NULL,
    status     ENUM('aktif','nonaktif') NOT NULL DEFAULT 'aktif',
    created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uk_guru_nip (nip),
    KEY idx_guru_nama (nama)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- siswa: data induk siswa
-- ---------------------------------------------------------------------
CREATE TABLE siswa (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    nama          VARCHAR(100) NOT NULL,
    jenis_kelamin ENUM('L','P') NOT NULL,
    nis           VARCHAR(20)  NULL,
    nisn          CHAR(10)     NOT NULL,
    status        ENUM('aktif','pindah','lulus','keluar') NOT NULL DEFAULT 'aktif',
    created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uk_siswa_nis (nis),
    UNIQUE KEY uk_siswa_nisn (nisn),
    KEY idx_siswa_nama (nama),
    KEY idx_siswa_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- users: akun login (admin, guru, siswa/sekretaris)
-- ---------------------------------------------------------------------
CREATE TABLE users (
    id                   INT UNSIGNED NOT NULL AUTO_INCREMENT,
    username             VARCHAR(50)  NOT NULL,
    password_hash        VARCHAR(255) NOT NULL,
    tipe                 ENUM('admin','guru','siswa') NOT NULL,
    guru_id              INT UNSIGNED NULL,
    siswa_id             INT UNSIGNED NULL,
    wajib_ganti_password TINYINT(1)   NOT NULL DEFAULT 1,
    aktif                TINYINT(1)   NOT NULL DEFAULT 1,
    last_login_at        DATETIME     NULL,
    password_changed_at  DATETIME     NULL,
    created_at           DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at           DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uk_users_username (username),
    UNIQUE KEY uk_users_guru (guru_id),
    UNIQUE KEY uk_users_siswa (siswa_id),
    KEY idx_users_tipe (tipe),
    CONSTRAINT fk_users_guru  FOREIGN KEY (guru_id)  REFERENCES guru (id)  ON DELETE CASCADE,
    CONSTRAINT fk_users_siswa FOREIGN KEY (siswa_id) REFERENCES siswa (id) ON DELETE CASCADE,
    CONSTRAINT ck_users_tipe CHECK (
        (tipe = 'admin' AND guru_id IS NULL AND siswa_id IS NULL) OR
        (tipe = 'guru'  AND siswa_id IS NULL) OR
        (tipe = 'siswa' AND guru_id IS NULL)
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- mapel: mata pelajaran
-- ---------------------------------------------------------------------
CREATE TABLE mapel (
    id   INT UNSIGNED NOT NULL AUTO_INCREMENT,
    kode VARCHAR(20)  NOT NULL,
    nama VARCHAR(100) NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uk_mapel_kode (kode)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- guru_mapel: mapel yang diampu guru (maksimal 2 per guru, dijaga trigger)
-- ---------------------------------------------------------------------
CREATE TABLE guru_mapel (
    guru_id  INT UNSIGNED NOT NULL,
    mapel_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (guru_id, mapel_id),
    KEY idx_guru_mapel_mapel (mapel_id),
    CONSTRAINT fk_guru_mapel_guru  FOREIGN KEY (guru_id)  REFERENCES guru (id)  ON DELETE CASCADE,
    CONSTRAINT fk_guru_mapel_mapel FOREIGN KEY (mapel_id) REFERENCES mapel (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- semester (hanya satu yang berstatus aktif, dijaga trigger)
-- ---------------------------------------------------------------------
CREATE TABLE semester (
    id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    tahun_ajaran CHAR(9)      NOT NULL,
    semester     ENUM('Ganjil','Genap') NOT NULL,
    tgl_mulai    DATE         NOT NULL,
    tgl_selesai  DATE         NOT NULL,
    status       ENUM('draft','aktif','arsip') NOT NULL DEFAULT 'draft',
    PRIMARY KEY (id),
    UNIQUE KEY uk_semester (tahun_ajaran, semester),
    KEY idx_semester_status (status),
    CONSTRAINT ck_semester_tanggal CHECK (tgl_selesai > tgl_mulai)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- kelas (per semester). Tingkat 7-12 (ditampilkan VII-XII).
-- uk_kelas_id_semester dipakai sebagai target FK gabungan agar
-- semester_id di tabel anak selalu sama dengan semester kelasnya.
-- ---------------------------------------------------------------------
CREATE TABLE kelas (
    id            INT UNSIGNED     NOT NULL AUTO_INCREMENT,
    semester_id   INT UNSIGNED     NOT NULL,
    nama          VARCHAR(30)      NOT NULL,
    tingkat       TINYINT UNSIGNED NOT NULL,
    wali_kelas_id INT UNSIGNED     NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uk_kelas_semester_nama (semester_id, nama),
    UNIQUE KEY uk_kelas_semester_wali (semester_id, wali_kelas_id),
    UNIQUE KEY uk_kelas_id_semester (id, semester_id),
    KEY idx_kelas_wali (wali_kelas_id),
    CONSTRAINT fk_kelas_semester FOREIGN KEY (semester_id)   REFERENCES semester (id) ON DELETE CASCADE,
    CONSTRAINT fk_kelas_wali     FOREIGN KEY (wali_kelas_id) REFERENCES guru (id)     ON DELETE SET NULL,
    CONSTRAINT ck_kelas_tingkat CHECK (tingkat BETWEEN 7 AND 12)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- anggota_kelas: siswa di kelas pada semester tertentu
-- ---------------------------------------------------------------------
CREATE TABLE anggota_kelas (
    id          INT UNSIGNED      NOT NULL AUTO_INCREMENT,
    semester_id INT UNSIGNED      NOT NULL,
    kelas_id    INT UNSIGNED      NOT NULL,
    siswa_id    INT UNSIGNED      NOT NULL,
    no_absen    SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    UNIQUE KEY uk_anggota_semester_siswa (semester_id, siswa_id),
    KEY idx_anggota_kelas (kelas_id),
    KEY idx_anggota_siswa (siswa_id),
    CONSTRAINT fk_anggota_kelas FOREIGN KEY (kelas_id, semester_id) REFERENCES kelas (id, semester_id) ON DELETE CASCADE,
    CONSTRAINT fk_anggota_siswa FOREIGN KEY (siswa_id) REFERENCES siswa (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- kenaikan_draft: progres wizard kenaikan kelas (bisa dilanjutkan)
-- ---------------------------------------------------------------------
CREATE TABLE kenaikan_draft (
    id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
    semester_baru_id INT UNSIGNED NOT NULL,
    siswa_id         INT UNSIGNED NOT NULL,
    kelas_asal_id    INT UNSIGNED NOT NULL,
    tujuan           ENUM('kelas','tinggal_kelas','lulus','pindah','keluar') NULL,
    kelas_tujuan_id  INT UNSIGNED NULL,
    diatur_per_siswa TINYINT(1)   NOT NULL DEFAULT 0,
    updated_at       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uk_kenaikan_semester_siswa (semester_baru_id, siswa_id),
    KEY idx_kenaikan_kelas_asal (kelas_asal_id),
    KEY idx_kenaikan_kelas_tujuan (kelas_tujuan_id),
    CONSTRAINT fk_kenaikan_semester     FOREIGN KEY (semester_baru_id) REFERENCES semester (id) ON DELETE CASCADE,
    CONSTRAINT fk_kenaikan_siswa        FOREIGN KEY (siswa_id)         REFERENCES siswa (id)    ON DELETE CASCADE,
    CONSTRAINT fk_kenaikan_kelas_asal   FOREIGN KEY (kelas_asal_id)    REFERENCES kelas (id)    ON DELETE CASCADE,
    CONSTRAINT fk_kenaikan_kelas_tujuan FOREIGN KEY (kelas_tujuan_id)  REFERENCES kelas (id)    ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- sekretaris_kelas: maksimal 2 per kelas (dijaga trigger)
-- ---------------------------------------------------------------------
CREATE TABLE sekretaris_kelas (
    id       INT UNSIGNED NOT NULL AUTO_INCREMENT,
    kelas_id INT UNSIGNED NOT NULL,
    siswa_id INT UNSIGNED NOT NULL,
    user_id  INT UNSIGNED NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uk_sekretaris_kelas_siswa (kelas_id, siswa_id),
    KEY idx_sekretaris_siswa (siswa_id),
    KEY idx_sekretaris_user (user_id),
    CONSTRAINT fk_sekretaris_kelas FOREIGN KEY (kelas_id) REFERENCES kelas (id) ON DELETE CASCADE,
    CONSTRAINT fk_sekretaris_siswa FOREIGN KEY (siswa_id) REFERENCES siswa (id) ON DELETE CASCADE,
    CONSTRAINT fk_sekretaris_user  FOREIGN KEY (user_id)  REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- jam_pelajaran (per semester). Hari: 1=Senin ... 6=Sabtu.
-- Hari sekolah = hari yang memiliki baris jam_pelajaran pada semester itu.
-- ---------------------------------------------------------------------
CREATE TABLE jam_pelajaran (
    id          INT UNSIGNED     NOT NULL AUTO_INCREMENT,
    semester_id INT UNSIGNED     NOT NULL,
    hari        TINYINT UNSIGNED NOT NULL,
    jam_ke      TINYINT UNSIGNED NOT NULL,
    jam_mulai   TIME             NOT NULL,
    jam_selesai TIME             NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uk_jam_pelajaran (semester_id, hari, jam_ke),
    CONSTRAINT fk_jam_pelajaran_semester FOREIGN KEY (semester_id) REFERENCES semester (id) ON DELETE CASCADE,
    CONSTRAINT ck_jam_pelajaran_hari    CHECK (hari BETWEEN 1 AND 6),
    CONSTRAINT ck_jam_pelajaran_jam_ke  CHECK (jam_ke BETWEEN 1 AND 10),
    CONSTRAINT ck_jam_pelajaran_waktu   CHECK (jam_selesai > jam_mulai)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- jadwal (per semester). FK ke jam_pelajaran memastikan jam ke-n
-- tidak melebihi jumlah jam pada hari tersebut.
-- ---------------------------------------------------------------------
CREATE TABLE jadwal (
    id          INT UNSIGNED     NOT NULL AUTO_INCREMENT,
    semester_id INT UNSIGNED     NOT NULL,
    kelas_id    INT UNSIGNED     NOT NULL,
    hari        TINYINT UNSIGNED NOT NULL,
    jam_ke      TINYINT UNSIGNED NOT NULL,
    mapel_id    INT UNSIGNED     NOT NULL,
    guru_id     INT UNSIGNED     NOT NULL,
    -- Rentang berlaku (perubahan jadwal di tengah semester). NULL = sejak awal / sampai akhir semester.
    -- berlaku_mulai selalu hari Senin, berlaku_sampai selalu hari Minggu (diisi otomatis oleh aplikasi).
    -- Bentrok slot kelas/guru pada rentang yang beririsan diperiksa aplikasi (Jadwal::simpanGrid).
    berlaku_mulai  DATE NULL,
    berlaku_sampai DATE NULL,
    PRIMARY KEY (id),
    KEY idx_jadwal_slot_kelas (semester_id, kelas_id, hari, jam_ke),
    KEY idx_jadwal_slot_guru (semester_id, guru_id, hari, jam_ke),
    KEY idx_jadwal_jam (semester_id, hari, jam_ke),
    KEY idx_jadwal_semester_guru (semester_id, guru_id),
    KEY idx_jadwal_kelas (kelas_id, semester_id),
    KEY idx_jadwal_mapel (mapel_id),
    KEY idx_jadwal_guru (guru_id),
    CONSTRAINT fk_jadwal_kelas FOREIGN KEY (kelas_id, semester_id) REFERENCES kelas (id, semester_id) ON DELETE CASCADE,
    CONSTRAINT fk_jadwal_jam   FOREIGN KEY (semester_id, hari, jam_ke) REFERENCES jam_pelajaran (semester_id, hari, jam_ke),
    CONSTRAINT fk_jadwal_mapel FOREIGN KEY (mapel_id) REFERENCES mapel (id),
    CONSTRAINT fk_jadwal_guru  FOREIGN KEY (guru_id)  REFERENCES guru (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- hari_libur
-- ---------------------------------------------------------------------
CREATE TABLE hari_libur (
    tanggal    DATE         NOT NULL,
    keterangan VARCHAR(150) NOT NULL,
    PRIMARY KEY (tanggal)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- sesi_kehadiran: 1 record per pengisian (termasuk "Semua Hadir").
-- jam_ke = 0 untuk sesi harian (tidak NULL agar unique key berfungsi).
-- jadwal_id tanpa ON DELETE: slot jadwal yang sudah punya sesi tidak
-- dapat dihapus (riwayat mapel/guru tetap utuh).
-- ---------------------------------------------------------------------
CREATE TABLE sesi_kehadiran (
    id                INT UNSIGNED     NOT NULL AUTO_INCREMENT,
    semester_id       INT UNSIGNED     NOT NULL,
    kelas_id          INT UNSIGNED     NOT NULL,
    tanggal           DATE             NOT NULL,
    jenis             ENUM('harian','per_jam') NOT NULL,
    jam_ke            TINYINT UNSIGNED NOT NULL DEFAULT 0,
    jadwal_id         INT UNSIGNED     NULL,
    diisi_oleh        INT UNSIGNED     NOT NULL,
    peran_pengisi     ENUM('admin','wali_kelas','guru_mapel','sekretaris') NOT NULL,
    diverifikasi_oleh INT UNSIGNED     NULL,
    created_at        DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at        DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uk_sesi (kelas_id, tanggal, jenis, jam_ke),
    KEY idx_sesi_semester_kelas_tanggal (semester_id, kelas_id, tanggal),
    KEY idx_sesi_semester_tanggal_jenis (semester_id, tanggal, jenis),
    KEY idx_sesi_kelas_semester (kelas_id, semester_id),
    KEY idx_sesi_jadwal (jadwal_id),
    KEY idx_sesi_diisi_oleh (diisi_oleh),
    KEY idx_sesi_diverifikasi_oleh (diverifikasi_oleh),
    CONSTRAINT fk_sesi_semester     FOREIGN KEY (semester_id) REFERENCES semester (id),
    CONSTRAINT fk_sesi_kelas        FOREIGN KEY (kelas_id, semester_id) REFERENCES kelas (id, semester_id),
    CONSTRAINT fk_sesi_jadwal       FOREIGN KEY (jadwal_id)  REFERENCES jadwal (id),
    CONSTRAINT fk_sesi_diisi_oleh   FOREIGN KEY (diisi_oleh) REFERENCES users (id),
    CONSTRAINT fk_sesi_diverifikasi FOREIGN KEY (diverifikasi_oleh) REFERENCES users (id) ON DELETE SET NULL,
    CONSTRAINT ck_sesi_jenis_jam CHECK (
        (jenis = 'harian'  AND jam_ke = 0) OR
        (jenis = 'per_jam' AND jam_ke BETWEEN 1 AND 10)
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- kehadiran: hanya siswa yang TIDAK hadir. Status C hanya pada sesi per_jam
-- (dijaga trigger).
-- ---------------------------------------------------------------------
CREATE TABLE kehadiran (
    id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    sesi_id    INT UNSIGNED    NOT NULL,
    siswa_id   INT UNSIGNED    NOT NULL,
    status     ENUM('S','I','A','D','C') NOT NULL,
    keterangan VARCHAR(255)    NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uk_kehadiran_sesi_siswa (sesi_id, siswa_id),
    KEY idx_kehadiran_siswa_status (siswa_id, status),
    CONSTRAINT fk_kehadiran_sesi  FOREIGN KEY (sesi_id)  REFERENCES sesi_kehadiran (id) ON DELETE CASCADE,
    CONSTRAINT fk_kehadiran_siswa FOREIGN KEY (siswa_id) REFERENCES siswa (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- import_log
-- ---------------------------------------------------------------------
CREATE TABLE import_log (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id     INT UNSIGNED NOT NULL,
    jenis       ENUM('guru','siswa','mapel','kelas') NOT NULL,
    nama_file   VARCHAR(255) NOT NULL,
    total_baris INT UNSIGNED NOT NULL DEFAULT 0,
    berhasil    INT UNSIGNED NOT NULL DEFAULT 0,
    diperbarui  INT UNSIGNED NOT NULL DEFAULT 0,
    gagal       INT UNSIGNED NOT NULL DEFAULT 0,
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_import_log_user (user_id),
    KEY idx_import_log_created (created_at),
    CONSTRAINT fk_import_log_user FOREIGN KEY (user_id) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- audit_log
-- ---------------------------------------------------------------------
CREATE TABLE audit_log (
    id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id    INT UNSIGNED    NULL,
    aksi       VARCHAR(50)     NOT NULL,
    tabel      VARCHAR(50)     NOT NULL,
    record_id  VARCHAR(64)     NULL,
    data_lama  JSON            NULL,
    data_baru  JSON            NULL,
    ip         VARCHAR(45)     NULL,
    user_agent VARCHAR(255)    NULL,
    created_at DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_audit_user (user_id),
    KEY idx_audit_tabel_record (tabel, record_id),
    KEY idx_audit_created (created_at),
    CONSTRAINT fk_audit_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- TRIGGER
-- =====================================================================
DELIMITER $$

-- Maksimal 2 mapel per guru -------------------------------------------
CREATE TRIGGER trg_guru_mapel_bi BEFORE INSERT ON guru_mapel
FOR EACH ROW
BEGIN
    IF (SELECT COUNT(*) FROM guru_mapel WHERE guru_id = NEW.guru_id) >= 2 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Seorang guru maksimal mengampu 2 mata pelajaran.';
    END IF;
END$$

CREATE TRIGGER trg_guru_mapel_bu BEFORE UPDATE ON guru_mapel
FOR EACH ROW
BEGIN
    IF NEW.guru_id <> OLD.guru_id
       AND (SELECT COUNT(*) FROM guru_mapel WHERE guru_id = NEW.guru_id) >= 2 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Seorang guru maksimal mengampu 2 mata pelajaran.';
    END IF;
END$$

-- Hanya satu semester aktif ---------------------------------------------
CREATE TRIGGER trg_semester_bi BEFORE INSERT ON semester
FOR EACH ROW
BEGIN
    IF NEW.status = 'aktif'
       AND EXISTS (SELECT 1 FROM semester WHERE status = 'aktif') THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Hanya boleh ada satu semester aktif.';
    END IF;
END$$

CREATE TRIGGER trg_semester_bu BEFORE UPDATE ON semester
FOR EACH ROW
BEGIN
    IF NEW.status = 'aktif' AND OLD.status <> 'aktif'
       AND EXISTS (SELECT 1 FROM semester WHERE status = 'aktif' AND id <> NEW.id) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Hanya boleh ada satu semester aktif.';
    END IF;
END$$

-- Maksimal 2 sekretaris per kelas ---------------------------------------
CREATE TRIGGER trg_sekretaris_kelas_bi BEFORE INSERT ON sekretaris_kelas
FOR EACH ROW
BEGIN
    IF (SELECT COUNT(*) FROM sekretaris_kelas WHERE kelas_id = NEW.kelas_id) >= 2 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Satu kelas maksimal memiliki 2 sekretaris.';
    END IF;
END$$

CREATE TRIGGER trg_sekretaris_kelas_bu BEFORE UPDATE ON sekretaris_kelas
FOR EACH ROW
BEGIN
    IF NEW.kelas_id <> OLD.kelas_id
       AND (SELECT COUNT(*) FROM sekretaris_kelas WHERE kelas_id = NEW.kelas_id) >= 2 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Satu kelas maksimal memiliki 2 sekretaris.';
    END IF;
END$$

-- Data kehadiran semester arsip tidak dapat diubah ----------------------
CREATE TRIGGER trg_sesi_kehadiran_bi BEFORE INSERT ON sesi_kehadiran
FOR EACH ROW
BEGIN
    IF (SELECT status FROM semester WHERE id = NEW.semester_id) = 'arsip' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Data semester arsip tidak dapat diubah.';
    END IF;
END$$

CREATE TRIGGER trg_sesi_kehadiran_bu BEFORE UPDATE ON sesi_kehadiran
FOR EACH ROW
BEGIN
    IF (SELECT status FROM semester WHERE id = OLD.semester_id) = 'arsip'
       OR (SELECT status FROM semester WHERE id = NEW.semester_id) = 'arsip' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Data semester arsip tidak dapat diubah.';
    END IF;
END$$

CREATE TRIGGER trg_sesi_kehadiran_bd BEFORE DELETE ON sesi_kehadiran
FOR EACH ROW
BEGIN
    IF (SELECT status FROM semester WHERE id = OLD.semester_id) = 'arsip' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Data semester arsip tidak dapat diubah.';
    END IF;
END$$

-- kehadiran: status C hanya pada sesi per_jam + proteksi arsip ----------
CREATE TRIGGER trg_kehadiran_bi BEFORE INSERT ON kehadiran
FOR EACH ROW
BEGIN
    DECLARE v_jenis  VARCHAR(10);
    DECLARE v_status VARCHAR(10);

    SELECT s.jenis, sm.status INTO v_jenis, v_status
      FROM sesi_kehadiran s
      JOIN semester sm ON sm.id = s.semester_id
     WHERE s.id = NEW.sesi_id;

    IF v_status = 'arsip' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Data semester arsip tidak dapat diubah.';
    END IF;
    IF NEW.status = 'C' AND v_jenis <> 'per_jam' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Status C (Cabut) hanya boleh pada input per jam.';
    END IF;
END$$

CREATE TRIGGER trg_kehadiran_bu BEFORE UPDATE ON kehadiran
FOR EACH ROW
BEGIN
    DECLARE v_jenis  VARCHAR(10);
    DECLARE v_status VARCHAR(10);

    IF (SELECT sm.status FROM sesi_kehadiran s JOIN semester sm ON sm.id = s.semester_id
         WHERE s.id = OLD.sesi_id) = 'arsip' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Data semester arsip tidak dapat diubah.';
    END IF;

    SELECT s.jenis, sm.status INTO v_jenis, v_status
      FROM sesi_kehadiran s
      JOIN semester sm ON sm.id = s.semester_id
     WHERE s.id = NEW.sesi_id;

    IF v_status = 'arsip' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Data semester arsip tidak dapat diubah.';
    END IF;
    IF NEW.status = 'C' AND v_jenis <> 'per_jam' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Status C (Cabut) hanya boleh pada input per jam.';
    END IF;
END$$

CREATE TRIGGER trg_kehadiran_bd BEFORE DELETE ON kehadiran
FOR EACH ROW
BEGIN
    IF (SELECT sm.status FROM sesi_kehadiran s JOIN semester sm ON sm.id = s.semester_id
         WHERE s.id = OLD.sesi_id) = 'arsip' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Data semester arsip tidak dapat diubah.';
    END IF;
END$$

DELIMITER ;

-- =====================================================================
-- Pengaturan bawaan (nilai sekolah & password default diisi saat
-- instalasi / lewat menu Pengaturan; seed.sql mengisi nilai demo).
-- =====================================================================
INSERT INTO pengaturan (`key`, `value`) VALUES
    ('kop_instansi', ''),
    ('nama_sekolah', ''),
    ('alamat_sekolah', ''),
    ('logo_sekolah', ''),
    ('logo_pemda', ''),
    ('kepala_sekolah_nama', ''),
    ('kepala_sekolah_nip', ''),
    ('zona_waktu', 'Asia/Jakarta'),
    ('password_default_guru_hash', ''),
    ('password_default_sekretaris_hash', ''),
    ('batas_edit_hari', '3'),
    ('ambang_rajin', '90'),
    ('ambang_cukup', '70'),
    ('batas_alpa_hari', '3'),
    ('batas_cabut_jam', '4');
