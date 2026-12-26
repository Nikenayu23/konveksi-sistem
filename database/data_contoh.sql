-- Data contoh FIKTIF untuk latihan. Jangan diimpor ke basis data yang dipakai sungguhan.
SET NAMES utf8mb4;
INSERT INTO customers (id, nama, telepon, alamat) VALUES
 (1,'Contoh Komunitas Sepeda','0800-0000-001','Alamat contoh 1'),
 (2,'Contoh Panitia Reuni','0800-0000-002','Alamat contoh 2'),
 (3,'Contoh Toko Seragam','0800-0000-003','Alamat contoh 3');
INSERT INTO orders (id, kode_order, token, customer_id, nama_produk, nama_bahan, kode_warna, qty, hpp, harga_jual, total_surcharge, total_harga, dp, payment_status, status, tgl_masuk, tgl_deadline, tgl_selesai) VALUES
 (1,'ORD-2026-001',LEFT(SHA2(CONCAT(UUID(),RAND()),256),32),1,'Kaos komunitas','Cotton combed 30s','Biru navy',24,48000,75000,20000,1820000,1820000,'lunas','selesai','2026-12-01','2026-12-12','2026-12-11'),
 (2,'ORD-2026-002',LEFT(SHA2(CONCAT(UUID(),RAND()),256),32),2,'Kaos reuni','Cotton combed 24s','Putih',50,42000,65000,0,3250000,1000000,'dp','proses','2026-12-10','2026-12-28',NULL),
 (3,'ORD-2026-003',LEFT(SHA2(CONCAT(UUID(),RAND()),256),32),3,'Kemeja seragam','American drill','Abu-abu',30,85000,130000,0,3900000,0,'belum','pending','2026-12-17','2027-01-10',NULL);
INSERT INTO order_sizes (order_id, ukuran, qty, biaya) VALUES (1,'XXL',4,5000);
INSERT INTO order_stages (order_id, tahap, status) VALUES
 (1,'potong','selesai'),(1,'sablon','selesai'),(1,'jahit','selesai'),(1,'obras','selesai'),(1,'finishing','selesai'),(1,'qc','selesai'),(1,'packing','selesai'),
 (2,'potong','selesai'),(2,'sablon','selesai'),(2,'jahit','proses'),(2,'obras','belum'),(2,'finishing','belum'),(2,'qc','belum'),(2,'packing','belum'),
 (3,'potong','belum'),(3,'sablon','belum'),(3,'jahit','belum'),(3,'obras','belum'),(3,'finishing','belum'),(3,'qc','belum'),(3,'packing','belum');
INSERT INTO kas (order_id, jenis, kategori, keterangan, jumlah, tanggal) VALUES
 (1,'masuk','Profit Order','Order ORD-2026-001',668000,'2026-12-11'),
 (NULL,'keluar','Benang dan jarum','Contoh pengeluaran',150000,'2026-12-14');
