-- =======================================================
-- TUGAS 12: AUTHENTICATION & AUTHORIZATION MIGRATION & SEEDER
-- Database: db_donasi_barang
-- Role Resmi: ENUM('donatur', 'admin') NOT NULL DEFAULT 'donatur'
-- Aman dijalankan berulang (Idempotent)
-- =======================================================

CREATE DATABASE IF NOT EXISTS `db_donasi_barang`
CHARACTER SET utf8mb4
COLLATE utf8mb4_general_ci;

USE `db_donasi_barang`;

-- 1. Pastikan tabel `users` tersedia dengan struktur autentikasi & otorisasi yang aman
CREATE TABLE IF NOT EXISTS `users` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `nama_lengkap` VARCHAR(100) NOT NULL,
  `email` VARCHAR(100) NOT NULL,
  `password` VARCHAR(255) NOT NULL,
  `alamat` TEXT DEFAULT NULL,
  `foto_profil` VARCHAR(500) DEFAULT NULL,
  `role` ENUM('donatur', 'admin') NOT NULL DEFAULT 'donatur',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 2. Sinkronisasi kolom pada tabel `users` jika sudah ada sebelumnya
ALTER TABLE `users`
  MODIFY COLUMN `nama_lengkap` VARCHAR(100) NOT NULL,
  MODIFY COLUMN `email` VARCHAR(100) NOT NULL,
  MODIFY COLUMN `password` VARCHAR(255) NOT NULL,
  MODIFY COLUMN `role` ENUM('donatur', 'admin') NOT NULL DEFAULT 'donatur';

-- Pastikan UNIQUE INDEX pada kolom `email` tersedia
SET @db_name = DATABASE();
SET @email_idx_exists = (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
    WHERE TABLE_SCHEMA = @db_name
      AND TABLE_NAME = 'users'
      AND COLUMN_NAME = 'email'
      AND NON_UNIQUE = 0
);
SET @sql_email_unique = IF(
    @email_idx_exists = 0,
    'ALTER TABLE `users` ADD UNIQUE KEY `email` (`email`)',
    'SELECT 1'
);
PREPARE stmt_email_unique FROM @sql_email_unique;
EXECUTE stmt_email_unique;
DEALLOCATE PREPARE stmt_email_unique;

-- 3. Seeder Akun Demo Pengujian (Seluruh password tersimpan dalam hash bcrypt PASSWORD_DEFAULT)
-- Akun Admin Demo:
--   1) admin1@example.com   | Password: admin123
--   2) admin2@example.com | Password: admin123
-- Akun Donatur Demo:
--   3) donatur1@example.com   | Password: donatur123
--   4) donatur2@example.com | Password: donatur123
--   5) donatur3@example.com    | Password: donatur123

INSERT INTO `users` (`id`, `nama_lengkap`, `email`, `password`, `alamat`, `role`) VALUES
(1, 'Administrator Pusat', 'admin1@example.com', '$2y$12$rlJpT19SLbot.M/eN.aXrOTKabZv0HK1GPo4DyG2S/Sc5oGdCSBt2', 'Mako BPBD Kota Tarakan', 'admin'),
(2, 'Admin Logistik Posko', 'admin2@example.com', '$2y$12$rlJpT19SLbot.M/eN.aXrOTKabZv0HK1GPo4DyG2S/Sc5oGdCSBt2', 'Markas PMI Kota Tarakan', 'admin'),
(3, 'Budi Santoso', 'donatur1@example.com', '$2y$12$FEotStRttH5InwOM3CEVf.IY8qXrBLXCzcE0omhPYwirM5R6XoWG.', 'Jl. Kusuma Bangsa No. 12, Tarakan Tengah', 'donatur'),
(4, 'Siti Nurhaliza', 'donatur2@example.com', '$2y$12$FEotStRttH5InwOM3CEVf.IY8qXrBLXCzcE0omhPYwirM5R6XoWG.', 'Jl. Mulawarman No. 45, Tarakan Barat', 'donatur'),
(5, 'Andi Wijaya', 'donatur3@example.com', '$2y$12$FEotStRttH5InwOM3CEVf.IY8qXrBLXCzcE0omhPYwirM5R6XoWG.', 'Jl. Yos Sudarso No. 8, Tarakan Timur', 'donatur')
ON DUPLICATE KEY UPDATE
  `nama_lengkap` = VALUES(`nama_lengkap`),
  `role` = VALUES(`role`);
