-- =======================================================
-- MIGRASI SINKRONISASI TABEL PEMANTAUAN & VERIFIKASI ADMIN
-- Database: db_donasi_barang
-- Status Donasi: ENUM('menunggu', 'disetujui', 'ditolak')
-- Aman dijalankan berulang (Idempotent Migration)
-- =======================================================

USE `db_donasi_barang`;

-- 1. Pastikan tabel pendukung `users`, `posko`, `donasi`, dan `detail_donasi` tersedia
CREATE TABLE IF NOT EXISTS `users` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `nama_lengkap` VARCHAR(100) NOT NULL,
  `email` VARCHAR(100) NOT NULL,
  `password` VARCHAR(255) NOT NULL,
  `alamat` TEXT DEFAULT NULL,
  `role` ENUM('admin', 'donatur') NOT NULL DEFAULT 'donatur',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `posko` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `nama_posko` VARCHAR(150) NOT NULL,
  `alamat_posko` TEXT NOT NULL,
  `kota` VARCHAR(100) NOT NULL,
  `status` ENUM('aktif', 'nonaktif') NOT NULL DEFAULT 'aktif',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `donasi` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `user_id` INT(11) NOT NULL,
  `posko_id` INT(11) NOT NULL,
  `admin_id` INT(11) DEFAULT NULL,
  `nama_pengirim` VARCHAR(100) NOT NULL,
  `email_pengirim` VARCHAR(100) NOT NULL,
  `alamat_pengirim` TEXT NOT NULL,
  `estimasi_pengiriman` DATE NOT NULL,
  `status` ENUM('menunggu', 'disetujui', 'ditolak') NOT NULL DEFAULT 'menunggu',
  `catatan_admin` TEXT DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`),
  KEY `posko_id` (`posko_id`),
  KEY `admin_id` (`admin_id`),
  CONSTRAINT `donasi_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `donasi_ibfk_2` FOREIGN KEY (`posko_id`) REFERENCES `posko` (`id`),
  CONSTRAINT `donasi_ibfk_3` FOREIGN KEY (`admin_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `detail_donasi` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `donasi_id` INT(11) NOT NULL,
  `nama_barang` VARCHAR(150) NOT NULL,
  `jumlah` INT(11) NOT NULL,
  `satuan` VARCHAR(30) NOT NULL DEFAULT 'pcs',
  `spesifikasi` TEXT DEFAULT NULL,
  `foto_barang` VARCHAR(255) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `donasi_id` (`donasi_id`),
  CONSTRAINT `detail_donasi_ibfk_1` FOREIGN KEY (`donasi_id`) REFERENCES `donasi` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 2. Sinkronisasi kolom pemantauan admin pada tabel `donasi` jika tabel sudah ada sebelumnya
SET @db_name = DATABASE();

-- Kolom `admin_id` INT NULL
SET @col_admin_exists = (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = @db_name AND TABLE_NAME = 'donasi' AND COLUMN_NAME = 'admin_id'
);
SET @sql_add_admin = IF(
    @col_admin_exists = 0,
    'ALTER TABLE `donasi` ADD COLUMN `admin_id` INT(11) NULL DEFAULT NULL AFTER `posko_id`, ADD KEY `admin_id` (`admin_id`)',
    'ALTER TABLE `donasi` MODIFY COLUMN `admin_id` INT(11) NULL DEFAULT NULL'
);
PREPARE stmt_admin FROM @sql_add_admin;
EXECUTE stmt_admin;
DEALLOCATE PREPARE stmt_admin;

-- Kolom `catatan_admin` TEXT NULL
SET @col_catatan_exists = (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = @db_name AND TABLE_NAME = 'donasi' AND COLUMN_NAME = 'catatan_admin'
);
SET @sql_add_catatan = IF(
    @col_catatan_exists = 0,
    'ALTER TABLE `donasi` ADD COLUMN `catatan_admin` TEXT NULL DEFAULT NULL AFTER `status`',
    'ALTER TABLE `donasi` MODIFY COLUMN `catatan_admin` TEXT NULL DEFAULT NULL'
);
PREPARE stmt_catatan FROM @sql_add_catatan;
EXECUTE stmt_catatan;
DEALLOCATE PREPARE stmt_catatan;

-- Penyesuaian kolom `status` ke ENUM('menunggu', 'disetujui', 'ditolak') NOT NULL DEFAULT 'menunggu'
-- Langkah A: Izinkan nilai lama & baru sementara agar konversi baris lama tidak memicu error truncation
ALTER TABLE `donasi`
    MODIFY COLUMN `status` ENUM('menunggu', 'disetujui', 'diverifikasi', 'dikirim', 'diterima', 'ditolak') NOT NULL DEFAULT 'menunggu';

-- Langkah B: Konversi status lama ('diverifikasi', 'dikirim', 'diterima') menjadi 'disetujui'
UPDATE `donasi`
SET `status` = 'disetujui'
WHERE `status` IN ('diverifikasi', 'dikirim', 'diterima');

-- Langkah C: Kunci definisi kolom `status` menjadi hanya 3 status resmi
ALTER TABLE `donasi`
    MODIFY COLUMN `status` ENUM('menunggu', 'disetujui', 'ditolak') NOT NULL DEFAULT 'menunggu';

-- Kolom `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
SET @col_updated_exists = (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = @db_name AND TABLE_NAME = 'donasi' AND COLUMN_NAME = 'updated_at'
);
SET @sql_add_updated = IF(
    @col_updated_exists = 0,
    'ALTER TABLE `donasi` ADD COLUMN `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP',
    'ALTER TABLE `donasi` MODIFY COLUMN `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP'
);
PREPARE stmt_updated FROM @sql_add_updated;
EXECUTE stmt_updated;
DEALLOCATE PREPARE stmt_updated;

-- Foreign Key `admin_id` -> `users(id)` ON DELETE SET NULL
SET @fk_admin_exists = (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE
    WHERE TABLE_SCHEMA = @db_name
      AND TABLE_NAME = 'donasi'
      AND COLUMN_NAME = 'admin_id'
      AND REFERENCED_TABLE_NAME = 'users'
);
SET @sql_add_fk = IF(
    @fk_admin_exists = 0,
    'ALTER TABLE `donasi` ADD CONSTRAINT `donasi_admin_fk` FOREIGN KEY (`admin_id`) REFERENCES `users` (`id`) ON DELETE SET NULL',
    'SELECT 1'
);
PREPARE stmt_fk FROM @sql_add_fk;
EXECUTE stmt_fk;
DEALLOCATE PREPARE stmt_fk;

-- 3. Seeder Akun Admin & Posko Resmi (ON DUPLICATE KEY aman tanpa merusak data existing)
INSERT INTO `users` (`id`, `nama_lengkap`, `email`, `password`, `alamat`, `role`) VALUES
(1, 'Administrator Pusat', 'admin1@example.com', '$2y$12$rlJpT19SLbot.M/eN.aXrOTKabZv0HK1GPo4DyG2S/Sc5oGdCSBt2', 'Mako BPBD Kota Tarakan', 'admin'),
(2, 'Admin Logistik Posko', 'admin2@example.com', '$2y$12$rlJpT19SLbot.M/eN.aXrOTKabZv0HK1GPo4DyG2S/Sc5oGdCSBt2', 'Markas PMI Kota Tarakan', 'admin'),
(3, 'Budi Santoso', 'donatur1@example.com', '$2y$12$FEotStRttH5InwOM3CEVf.IY8qXrBLXCzcE0omhPYwirM5R6XoWG.', 'Jl. Kusuma Bangsa No. 12, Tarakan Tengah', 'donatur'),
(4, 'Siti Nurhaliza', 'donatur2@example.com', '$2y$12$FEotStRttH5InwOM3CEVf.IY8qXrBLXCzcE0omhPYwirM5R6XoWG.', 'Jl. Mulawarman No. 45, Tarakan Barat', 'donatur'),
(5, 'Andi Wijaya', 'donatur3@example.com', '$2y$12$FEotStRttH5InwOM3CEVf.IY8qXrBLXCzcE0omhPYwirM5R6XoWG.', 'Jl. Yos Sudarso No. 8, Tarakan Timur', 'donatur')
ON DUPLICATE KEY UPDATE
  `nama_lengkap` = VALUES(`nama_lengkap`),
  `role` = VALUES(`role`);

INSERT INTO `posko` (`id`, `nama_posko`, `alamat_posko`, `kota`, `status`) VALUES
(1, 'Posko 1: Mako BPBD Kota Tarakan', 'Jl. Pangeran Diponegoro, Sebengkok, Tarakan Tengah', 'Tarakan', 'aktif'),
(2, 'Posko 2: Markas PMI Kota Tarakan', 'Jl. Pulau Sumatera, Pamusian, Tarakan Tengah', 'Tarakan', 'aktif'),
(3, 'Posko 3: Posko Dapur Umum Karang Anyar', 'Jl. Mulawarman, Karang Anyar, Tarakan Barat', 'Tarakan', 'aktif')
ON DUPLICATE KEY UPDATE
  `nama_posko` = VALUES(`nama_posko`),
  `alamat_posko` = VALUES(`alamat_posko`),
  `kota` = VALUES(`kota`),
  `status` = VALUES(`status`);
