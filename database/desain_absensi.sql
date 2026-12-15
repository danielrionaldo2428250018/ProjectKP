-- Desain database Sistem Absensi sesuai ERD 7 tabel.
-- CATATAN: ini desain konseptual awal. Skema yang dipakai aplikasi saat ini
-- adalah database/schema.sql + database/features.sql (11 tabel) dengan relasi
-- di database/relations.sql. Jangan jalankan file ini pada database absensi_toko.
-- Jalankan pada database BARU/KOSONG, bukan database aplikasi yang sedang berjalan.
-- Tabel fisik menyimpan ID relasi; kolom Nama Pengguna/Nama Mesin/Status/Jenis Hari
-- disediakan oleh view di bagian bawah agar tampilan tetap seperti ERD.
--
-- Contoh:
--   CREATE DATABASE absensi_desain CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
--   mysql -u USER -p absensi_desain < database/desain_absensi.sql

SET NAMES utf8mb4;

-- 1. Pengguna
CREATE TABLE pengguna (
    id_pengguna INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(80) NOT NULL,
    password VARCHAR(255) NOT NULL,
    peran ENUM('KARYAWAN','ADMIN','SUPER_ADMIN') NOT NULL DEFAULT 'KARYAWAN',
    nama VARCHAR(120) NOT NULL,
    aktif TINYINT NOT NULL DEFAULT 1,
    dibuat_pada TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_pengguna_username (username)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 2. Status kehadiran (lookup)
CREATE TABLE status_kehadiran (
    id_status TINYINT NOT NULL PRIMARY KEY,
    nama_status VARCHAR(20) NOT NULL,
    UNIQUE KEY uq_status_nama (nama_status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 3. Absensi manual
CREATE TABLE absensi_manual (
    id_absensi BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    id_pengguna INT NOT NULL,
    tanggal DATE NOT NULL,
    id_status TINYINT NOT NULL,
    keterangan VARCHAR(255) DEFAULT NULL,
    dibuat_pada TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_absensi_pengguna_tanggal (id_pengguna, tanggal),
    KEY idx_absensi_tanggal (tanggal),
    CONSTRAINT fk_absensi_pengguna FOREIGN KEY (id_pengguna)
        REFERENCES pengguna (id_pengguna) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_absensi_status FOREIGN KEY (id_status)
        REFERENCES status_kehadiran (id_status) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 4. Mesin absensi
CREATE TABLE mesin_absensi (
    id_mesin INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    nama_mesin VARCHAR(120) NOT NULL,
    cloud_id VARCHAR(100) NOT NULL,
    aktif TINYINT NOT NULL DEFAULT 1,
    UNIQUE KEY uq_mesin_cloud (cloud_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 5. Kartu pengguna (PIN mesin + nomor kartu)
CREATE TABLE kartu_pengguna (
    id_kartu BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    id_mesin INT NOT NULL,
    id_pengguna INT NOT NULL,
    pin_mesin VARCHAR(22) NOT NULL,
    nomor_kartu VARCHAR(40) NOT NULL DEFAULT '',
    dibuat_pada TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_kartu_pin (id_mesin, pin_mesin),
    KEY idx_kartu_pengguna (id_pengguna),
    CONSTRAINT fk_kartu_mesin FOREIGN KEY (id_mesin)
        REFERENCES mesin_absensi (id_mesin) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_kartu_pengguna FOREIGN KEY (id_pengguna)
        REFERENCES pengguna (id_pengguna) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 6. Jenis hari (lookup)
CREATE TABLE jenis_hari (
    id_jenis_hari TINYINT NOT NULL PRIMARY KEY,
    nama_jenis_hari VARCHAR(20) NOT NULL,
    UNIQUE KEY uq_jenis_nama (nama_jenis_hari)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 7. Hari libur
CREATE TABLE hari_libur (
    id_hari INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    tanggal DATE NOT NULL,
    id_jenis_hari TINYINT NOT NULL,
    keterangan VARCHAR(255) NOT NULL DEFAULT '',
    UNIQUE KEY uq_hari_tanggal (tanggal),
    CONSTRAINT fk_hari_jenis FOREIGN KEY (id_jenis_hari)
        REFERENCES jenis_hari (id_jenis_hari) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Data awal lookup
INSERT INTO status_kehadiran (id_status, nama_status) VALUES
    (1, 'HADIR'), (2, 'IZIN'), (3, 'SAKIT'), (4, 'ALPA')
ON DUPLICATE KEY UPDATE nama_status = VALUES(nama_status);

INSERT INTO jenis_hari (id_jenis_hari, nama_jenis_hari) VALUES
    (1, 'libur'), (2, 'aktif')
ON DUPLICATE KEY UPDATE nama_jenis_hari = VALUES(nama_jenis_hari);

-- View tampilan: melengkapi kolom teks seperti pada ERD.
CREATE OR REPLACE VIEW v_absensi_manual AS
SELECT
    a.id_absensi,
    a.id_pengguna,
    p.nama AS nama_pengguna,
    a.tanggal,
    a.id_status,
    s.nama_status AS status,
    a.keterangan
FROM absensi_manual a
JOIN pengguna p ON p.id_pengguna = a.id_pengguna
JOIN status_kehadiran s ON s.id_status = a.id_status;

CREATE OR REPLACE VIEW v_kartu_pengguna AS
SELECT
    k.id_kartu,
    k.id_mesin,
    m.nama_mesin,
    k.id_pengguna,
    p.nama AS nama_pengguna,
    k.pin_mesin,
    k.nomor_kartu
FROM kartu_pengguna k
JOIN mesin_absensi m ON m.id_mesin = k.id_mesin
JOIN pengguna p ON p.id_pengguna = k.id_pengguna;

CREATE OR REPLACE VIEW v_hari_libur AS
SELECT
    h.id_hari,
    h.tanggal,
    h.id_jenis_hari,
    j.nama_jenis_hari AS jenis_hari,
    h.keterangan
FROM hari_libur h
JOIN jenis_hari j ON j.id_jenis_hari = h.id_jenis_hari;
