-- ============================================================================
-- FALLBACK DATABASE EXPORT (DEVELOPMENT / DEMO LOKAL LARAGON 5)
-- Proyek   : Platform Donasi Barang & Tanggap Bencana Kota Tarakan
-- Versi    : v1.0.0-rc1 (Modul 15 - Release Candidate)
-- Database : db_donasi_barang
-- Catatan  : Berisi data simulasi realistis dan aman untuk rehearsal demo
--            lokal (bebas email pribadi/kredensial production).
-- ============================================================================

CREATE DATABASE IF NOT EXISTS `db_donasi_barang`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_general_ci;

USE `db_donasi_barang`;

SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS `detail_donasi`;
DROP TABLE IF EXISTS `donasi`;
DROP TABLE IF EXISTS `posko`;
DROP TABLE IF EXISTS `users`;

CREATE TABLE `users` (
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

CREATE TABLE `posko` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `nama_posko` VARCHAR(150) NOT NULL,
  `alamat_posko` TEXT NOT NULL,
  `kota` VARCHAR(100) NOT NULL,
  `status` ENUM('aktif', 'nonaktif') NOT NULL DEFAULT 'aktif',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `donasi` (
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

CREATE TABLE `detail_donasi` (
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

SET FOREIGN_KEY_CHECKS = 1;

-- Data pengguna dummy lokal (password terenkripsi bcrypt; khusus development/demo lokal)
INSERT INTO `users` (`id`, `nama_lengkap`, `email`, `password`, `alamat`, `role`, `created_at`) VALUES
(1, 'Administrator Pusat', 'admin1@example.com', '$2y$12$rlJpT19SLbot.M/eN.aXrOTKabZv0HK1GPo4DyG2S/Sc5oGdCSBt2', 'Mako BPBD Kota Tarakan', 'admin', NOW()),
(2, 'Admin Logistik Posko', 'admin2@example.com', '$2y$12$rlJpT19SLbot.M/eN.aXrOTKabZv0HK1GPo4DyG2S/Sc5oGdCSBt2', 'Markas PMI Kota Tarakan', 'admin', NOW()),
(3, 'Budi Santoso', 'donatur1@example.com', '$2y$12$FEotStRttH5InwOM3CEVf.IY8qXrBLXCzcE0omhPYwirM5R6XoWG.', 'Jl. Kusuma Bangsa No. 12, Tarakan Tengah', 'donatur', NOW()),
(4, 'Siti Nurhaliza', 'donatur2@example.com', '$2y$12$FEotStRttH5InwOM3CEVf.IY8qXrBLXCzcE0omhPYwirM5R6XoWG.', 'Jl. Mulawarman No. 45, Tarakan Barat', 'donatur', NOW()),
(5, 'Andi Wijaya', 'donatur3@example.com', '$2y$12$FEotStRttH5InwOM3CEVf.IY8qXrBLXCzcE0omhPYwirM5R6XoWG.', 'Jl. Yos Sudarso No. 8, Tarakan Timur', 'donatur', NOW());

-- Posko resmi penerima bantuan bencana di Kota Tarakan
INSERT INTO `posko` (`id`, `nama_posko`, `alamat_posko`, `kota`, `status`, `created_at`) VALUES
(1, 'Posko 1: Mako BPBD Kota Tarakan', 'Jl. Pangeran Diponegoro, Sebengkok, Tarakan Tengah', 'Tarakan', 'aktif', NOW()),
(2, 'Posko 2: Markas PMI Kota Tarakan', 'Jl. Pulau Sumatera, Pamusian, Tarakan Tengah', 'Tarakan', 'aktif', NOW()),
(3, 'Posko 3: Posko Dapur Umum Karang Anyar', 'Jl. Mulawarman, Karang Anyar, Tarakan Barat', 'Tarakan', 'aktif', NOW());

-- Data donasi realistis mencakup seluruh status (menunggu, disetujui, ditolak)
INSERT INTO `donasi` (`id`, `user_id`, `posko_id`, `admin_id`, `nama_pengirim`, `email_pengirim`, `alamat_pengirim`, `estimasi_pengiriman`, `status`, `catatan_admin`, `created_at`, `updated_at`) VALUES
(1, 3, 1, NULL, 'Budi Santoso', 'donatur1@example.com', 'Jl. Kusuma Bangsa No. 12, Tarakan Tengah', DATE_ADD(CURDATE(), INTERVAL 2 DAY), 'menunggu', NULL, NOW(), NOW()),
(2, 4, 3, 1, 'Siti Nurhaliza', 'donatur2@example.com', 'Jl. Mulawarman No. 45, Tarakan Barat', DATE_ADD(CURDATE(), INTERVAL 1 DAY), 'disetujui', 'Kemasan sembako utuh dan masa kedaluwarsa aman.', NOW(), NOW()),
(3, 5, 2, 2, 'Andi Wijaya', 'donatur3@example.com', 'Jl. Yos Sudarso No. 8, Tarakan Timur', CURDATE(), 'ditolak', 'Sebagian kemasan obat terbuka segelnya, mohon diajukan ulang.', NOW(), NOW()),
(4, 3, 2, NULL, 'Budi Santoso', 'donatur1@example.com', 'Jl. Kusuma Bangsa No. 12, Tarakan Tengah', DATE_ADD(CURDATE(), INTERVAL 3 DAY), 'menunggu', NULL, NOW(), NOW());

INSERT INTO `detail_donasi` (`id`, `donasi_id`, `nama_barang`, `jumlah`, `satuan`, `spesifikasi`, `foto_barang`) VALUES
(1, 1, 'Selimut & Jaket Hangat Dewasa', 30, 'pcs', 'Selimut tebal dan jaket bersih layak pakai dikemas rapi.', 'html/img/berita/berita-7-logistik.jpg'),
(2, 2, 'Beras 10 Kg & Paket Sembako', 50, 'paket', 'Beras premium 10 kg, minyak goreng 2L, dan mie instan dus.', 'html/img/berita/berita-2-pangan.jpg'),
(3, 3, 'Paket Obat P3K & Vitamin BPOM', 25, 'paket', 'Kotak P3K tersegel rapat, antiseptik, perban steril, dan vitamin.', 'html/img/berita/berita-4-pmi.jpg'),
(4, 4, 'Air Mineral Kemasan Galon & Dus', 40, 'dus', 'Air mineral tersegel pabrik untuk kebutuhan posko pengungsian.', 'html/img/berita/berita-1-banjir.jpg');
