-- Skema Sistem Informasi Affortebel Konveksi 1.0.0 (MariaDB 10.4+ / MySQL 8)
SET NAMES utf8mb4;
CREATE TABLE users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(50) NOT NULL UNIQUE,
  nama VARCHAR(100) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('admin','staff') NOT NULL DEFAULT 'staff',
  gagal_login TINYINT UNSIGNED NOT NULL DEFAULT 0,
  terkunci_sampai DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE customers (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nama VARCHAR(150) NOT NULL,
  telepon VARCHAR(20) NOT NULL DEFAULT '',
  alamat VARCHAR(255) NOT NULL DEFAULT '',
  dibuat_pada TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE orders (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  kode_order VARCHAR(20) NOT NULL UNIQUE,
  token CHAR(32) NOT NULL UNIQUE,
  password_resi VARCHAR(255) NULL,
  customer_id INT UNSIGNED NOT NULL,
  nama_produk VARCHAR(150) NOT NULL,
  nama_bahan VARCHAR(150) NULL,
  kode_warna TEXT NULL,
  desain VARCHAR(50) NULL,
  qty INT UNSIGNED NOT NULL,
  hpp DECIMAL(12,2) NOT NULL DEFAULT 0,
  harga_jual DECIMAL(12,2) NOT NULL,
  is_reseller TINYINT(1) NOT NULL DEFAULT 0,
  harga_reseller DECIMAL(12,2) NULL,
  total_surcharge DECIMAL(12,2) NOT NULL DEFAULT 0,
  total_harga DECIMAL(12,2) NOT NULL,
  dp DECIMAL(12,2) NOT NULL DEFAULT 0,
  payment_status ENUM('belum','dp','lunas') NOT NULL DEFAULT 'belum',
  status ENUM('pending','proses','selesai') NOT NULL DEFAULT 'pending',
  tgl_masuk DATE NOT NULL,
  tgl_deadline DATE NOT NULL,
  tgl_selesai DATE NULL,
  CONSTRAINT fk_orders_customer FOREIGN KEY (customer_id) REFERENCES customers(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE order_sizes (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_id INT UNSIGNED NOT NULL,
  ukuran VARCHAR(10) NOT NULL,
  qty INT UNSIGNED NOT NULL,
  biaya DECIMAL(12,2) NOT NULL,
  CONSTRAINT fk_sizes_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE order_stages (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_id INT UNSIGNED NOT NULL,
  tahap ENUM('potong','sablon','jahit','obras','finishing','qc','packing') NOT NULL,
  status ENUM('belum','proses','selesai') NOT NULL DEFAULT 'belum',
  diubah_oleh INT UNSIGNED NULL,
  diubah_pada TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_order_tahap (order_id, tahap),
  CONSTRAINT fk_stages_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
  CONSTRAINT fk_stages_user FOREIGN KEY (diubah_oleh) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE kas (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_id INT UNSIGNED NULL UNIQUE,
  jenis ENUM('masuk','keluar') NOT NULL,
  kategori VARCHAR(100) NOT NULL,
  keterangan VARCHAR(255) NOT NULL DEFAULT '',
  jumlah DECIMAL(12,2) NOT NULL,
  tanggal DATE NOT NULL,
  dibuat_oleh INT UNSIGNED NULL,
  CONSTRAINT fk_kas_order FOREIGN KEY (order_id) REFERENCES orders(id),
  CONSTRAINT fk_kas_user FOREIGN KEY (dibuat_oleh) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
