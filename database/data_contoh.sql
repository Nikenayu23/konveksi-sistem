-- Data contoh FIKTIF untuk latihan dan demo (bukan data pelanggan asli).
-- Impor SETELAH akun pertama dibuat (orders.user_id merujuk users.id = 1).
SET FOREIGN_KEY_CHECKS = 0;
INSERT INTO customers (id, nama, telepon, alamat) VALUES
 (1, 'Klub Futsal Garuda Muda', '0800-1111-0001', 'Bekasi Utara'),
 (2, 'Himpunan Mahasiswa Teknik Contoh', '0800-1111-0002', 'Cikarang'),
 (3, 'OSIS SMA Nusantara Contoh', '0800-1111-0003', 'Tambun'),
 (4, 'Komunitas Sepeda Pagi', '0800-1111-0004', 'Bekasi Timur');
INSERT INTO resellers (id, nama, telepon, pic_nama, catatan) VALUES
 (1, 'Reseller Contoh Sejahtera', '0800-2222-0001', 'Budi Contoh', 'Data fiktif');
INSERT INTO orders (id, kode_order, customer_id, reseller_id, harga_reseller, nama_produk, deskripsi, qty, harga_jual, hpp, tgl_masuk, tgl_deadline, tgl_selesai, status, payment_status, track_token, has_sablon, dp, dp_reseller, user_id, catatan, size_list, design_files, total_surcharge, nama_bahan, kode_warna, total_biaya_tambahan) VALUES
 (1, 'ORD-2026-001', 1, NULL, NULL, 'Jersey Futsal', 'Jersey printing full', 20, 95000, 60000, '2026-12-01', '2026-12-20', '2026-12-18', 'selesai', 'lunas', 'contoh0000000000000000000000000000000000000000001', 1, 1900000, 0, 1, NULL, '[{"qty":10,"size":"M","surcharge":0},{"qty":8,"size":"L","surcharge":0},{"qty":2,"size":"2XL","surcharge":10000}]', NULL, 20000, 'Dryfit Milano', '["Merah","Putih"]', 0),
 (2, 'ORD-2026-002', 2, NULL, NULL, 'PDH Himpunan', 'PDH bordir logo dada', 30, 150000, 105000, '2026-12-05', '2027-01-05', NULL, 'proses', 'dp', 'contoh0000000000000000000000000000000000000000002', 0, 2000000, 0, 1, NULL, '[{"qty":12,"size":"M","surcharge":0},{"qty":14,"size":"L","surcharge":0},{"qty":4,"size":"XL","surcharge":0}]', NULL, 0, 'American Drill', '["Navy"]', 0),
 (3, 'ORD-2026-003', 3, 1, 140000, 'Kaos Angkatan', 'Kaos sablon plastisol', 40, 80000, 52000, '2026-12-10', '2027-01-10', NULL, 'pending', 'dp', 'contoh0000000000000000000000000000000000000000003', 1, 1000000, 0, 1, NULL, '[{"qty":20,"size":"M","surcharge":0},{"qty":20,"size":"L","surcharge":0}]', NULL, 0, 'Cotton Combed 30s', '["Hitam"]', 0);
INSERT INTO order_produksi (order_id, tahap, status, updated_by, created_at) VALUES
 (1,'potong','selesai',1,NOW()),(1,'jahit','selesai',1,NOW()),(1,'sablon','selesai',1,NOW()),(1,'finishing','selesai',1,NOW()),(1,'qc','selesai',1,NOW()),(1,'packing','selesai',1,NOW()),(1,'pengiriman','selesai',1,NOW()),
 (2,'potong','selesai',1,NOW()),(2,'jahit','proses',1,NOW()),(2,'bordir','belum',NULL,NOW()),(2,'finishing','belum',NULL,NOW()),(2,'qc','belum',NULL,NOW()),(2,'packing','belum',NULL,NOW()),(2,'pengiriman','belum',NULL,NOW()),
 (3,'potong','belum',NULL,NOW()),(3,'jahit','belum',NULL,NOW()),(3,'sablon','belum',NULL,NOW()),(3,'finishing','belum',NULL,NOW()),(3,'qc','belum',NULL,NOW()),(3,'packing','belum',NULL,NOW()),(3,'pengiriman','belum',NULL,NOW());
INSERT INTO kas (tipe, kategori, keterangan, jumlah, order_id, tgl, created_by) VALUES
 ('masuk', 'Profit Order', '10% profit dari order ORD-2026-001', 70000, 1, '2026-12-18', 1),
 ('keluar', 'Operasional', 'Benang dan jarum (contoh)', 150000, NULL, '2026-12-12', 1);
SET FOREIGN_KEY_CHECKS = 1;
