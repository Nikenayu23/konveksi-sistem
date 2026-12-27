-- Skema basis data Sistem Informasi Affortebel Konveksi (MySQL 8 / MariaDB 10.4+ / TiDB)
-- Hanya struktur tabel. Data awal fiktif ada di data_awal.sql.
SET FOREIGN_KEY_CHECKS = 0;
CREATE TABLE `customers` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `nama` varchar(150) NOT NULL,
  `telepon` varchar(20) DEFAULT NULL,
  `alamat` text DEFAULT NULL,
  `catatan` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `gaji_order` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `order_id` int(10) unsigned NOT NULL,
  `penerima_70_nama` varchar(100) NOT NULL DEFAULT '',
  `penerima_30_nama` varchar(100) NOT NULL DEFAULT '',
  `pembagian` varchar(10) NOT NULL DEFAULT '70_30',
  `total_beban` decimal(12,2) NOT NULL DEFAULT 0.00,
  `status` enum('draft','dibayar') NOT NULL DEFAULT 'draft',
  `tgl_dibayar` date DEFAULT NULL,
  `created_by` int(10) unsigned DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_order_id` (`order_id`),
  CONSTRAINT `fk_gaji_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Rekap gaji per order lunas';
CREATE TABLE `gaji_order_beban` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `gaji_order_id` int(10) unsigned NOT NULL,
  `nama_beban` varchar(150) NOT NULL,
  `jumlah` decimal(12,2) NOT NULL DEFAULT 0.00,
  `keterangan` text DEFAULT NULL,
  `created_by` int(10) unsigned DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_gaji_order_id` (`gaji_order_id`),
  CONSTRAINT `fk_beban_gaji_order` FOREIGN KEY (`gaji_order_id`) REFERENCES `gaji_order` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Beban pengeluaran per order sebelum profit dibagi';
CREATE TABLE `kas` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `tipe` enum('masuk','keluar') NOT NULL,
  `kategori` varchar(100) NOT NULL,
  `keterangan` text DEFAULT NULL,
  `jumlah` decimal(15,2) NOT NULL DEFAULT 0.00,
  `order_id` int(10) unsigned DEFAULT NULL,
  `tgl` date NOT NULL,
  `created_by` int(10) unsigned DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `fk_kas_order` (`order_id`),
  KEY `idx_kas_tgl` (`tgl`),
  KEY `idx_kas_tipe` (`tipe`),
  CONSTRAINT `fk_kas_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `order_extras` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `order_id` int(10) unsigned NOT NULL,
  `nama_item` varchar(150) NOT NULL COMMENT 'cth: Tambahan Velcro, Tambah Titik Bordir',
  `qty` int(10) unsigned NOT NULL DEFAULT 1,
  `harga` decimal(12,0) NOT NULL DEFAULT 0 COMMENT 'harga per pcs/unit item tambahan',
  `subtotal` decimal(15,2) GENERATED ALWAYS AS (`qty` * `harga`) STORED,
  `urutan` int(10) unsigned NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `order_id` (`order_id`),
  CONSTRAINT `fk_order_extras_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `order_produksi` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `order_id` int(10) unsigned NOT NULL,
  `tahap` varchar(50) NOT NULL,
  `status` enum('belum','proses','selesai') NOT NULL DEFAULT 'belum',
  `catatan` text DEFAULT NULL,
  `nama_ekspedisi` varchar(100) DEFAULT NULL,
  `kode_resi` varchar(100) DEFAULT NULL,
  `password_resi` varchar(100) DEFAULT NULL,
  `updated_by` int(10) unsigned DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_order_tahap` (`order_id`,`tahap`),
  CONSTRAINT `fk_op_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `orders` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `kode_order` varchar(20) NOT NULL,
  `customer_id` int(10) unsigned NOT NULL,
  `reseller_id` int(10) unsigned DEFAULT NULL COMMENT 'FK ke resellers.id; NULL jika order bukan dari reseller',
  `harga_reseller` decimal(12,0) DEFAULT NULL COMMENT 'Harga jual reseller ke pelanggan per pcs; NULL jika bukan order reseller',
  `nama_produk` varchar(200) NOT NULL,
  `deskripsi` text DEFAULT NULL,
  `qty` int(10) unsigned NOT NULL DEFAULT 1,
  `harga_jual` decimal(12,0) NOT NULL DEFAULT 0,
  `hpp` decimal(12,0) NOT NULL DEFAULT 0,
  `total_harga` decimal(15,2) GENERATED ALWAYS AS (`harga_jual` * `qty`) STORED,
  `total_hpp` decimal(15,2) GENERATED ALWAYS AS (`hpp` * `qty`) STORED,
  `profit` decimal(15,2) GENERATED ALWAYS AS ((`harga_jual` - `hpp`) * `qty`) STORED,
  `tgl_masuk` date NOT NULL,
  `tgl_deadline` date NOT NULL,
  `tgl_selesai` date DEFAULT NULL,
  `status` enum('pending','proses','selesai','lunas','batal') NOT NULL DEFAULT 'pending',
  `payment_status` enum('dp','lunas') DEFAULT 'dp',
  `track_token` varchar(64) DEFAULT NULL,
  `has_sablon` tinyint(1) NOT NULL DEFAULT 0,
  `dp` decimal(12,0) NOT NULL DEFAULT 0,
  `dp_reseller` decimal(15,2) DEFAULT 0.00,
  `sisa_bayar` decimal(15,2) GENERATED ALWAYS AS (`harga_jual` * `qty` - `dp`) STORED,
  `user_id` int(10) unsigned NOT NULL,
  `catatan` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `size_list` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`size_list`)),
  `design_files` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL COMMENT 'Array of uploaded design image filenames, e.g. ["ord001_1.jpg","ord001_2.png"]' CHECK (json_valid(`design_files`)),
  `total_surcharge` decimal(12,0) NOT NULL DEFAULT 0,
  `nama_bahan` varchar(150) DEFAULT NULL COMMENT 'Nama bahan kain',
  `kode_warna` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL COMMENT 'Array kode warna' CHECK (json_valid(`kode_warna`)),
  `total_biaya_tambahan` decimal(12,0) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `kode_order` (`kode_order`),
  UNIQUE KEY `kode_order_2` (`kode_order`),
  UNIQUE KEY `uk_kode_order` (`kode_order`),
  UNIQUE KEY `track_token` (`track_token`),
  KEY `idx_customer` (`customer_id`),
  KEY `idx_status` (`status`),
  KEY `idx_tgl_masuk` (`tgl_masuk`),
  KEY `idx_deadline` (`tgl_deadline`),
  KEY `fk_order_user` (`user_id`),
  KEY `idx_payment_status` (`payment_status`),
  KEY `idx_order_reseller` (`reseller_id`),
  CONSTRAINT `fk_order_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `fk_order_reseller` FOREIGN KEY (`reseller_id`) REFERENCES `resellers` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_order_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `resellers` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `nama` varchar(150) NOT NULL,
  `telepon` varchar(20) DEFAULT NULL,
  `pic_nama` varchar(100) NOT NULL DEFAULT '',
  `catatan` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Data master reseller';
CREATE TABLE `users` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `nama` varchar(100) NOT NULL,
  `username` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL,
  `role` enum('admin','staff') NOT NULL DEFAULT 'staff',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SET FOREIGN_KEY_CHECKS = 1;
