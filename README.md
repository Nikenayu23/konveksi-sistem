# Sistem Informasi Affortebel Konveksi
Pengelolaan pelanggan, pesanan, produksi, kas, dan pelacakan pesanan konveksi.
Versi 1.0.0 (versi bangun ulang dari aturan bisnis laporan Pertemuan 11-13)

## Prasyarat
PHP 8.0 atau lebih baru (pdo_mysql, mbstring, fileinfo, curl untuk uji),
MariaDB 10.4 atau lebih baru, peramban modern. XAMPP sudah memuat semuanya.

## Menjalankan di Visual Studio Code
1. Buka XAMPP lalu nyalakan MySQL
2. Di VS Code pilih File > Open Folder, lalu pilih folder konveksi-sistem
   (atau klik dua kali konveksi-sistem.code-workspace)
3. Buka Run and Debug, lalu klik tombol Jalankan Affortebel Konveksi (atau tekan F5)
4. Saat pertama kali, data contoh dimuat otomatis dan peramban membuka halaman
   Buat akun pertama. Isi kata sandi admin dan staff di sana.
Peramban terbuka otomatis. Tekan Ctrl+C di terminal untuk berhenti.
Tanpa VS Code, perintah yang sama adalah: php jalankan.php

## Pemasangan manual (tanpa VS Code)
1. Buka terminal di dalam folder konveksi-sistem.
   Di XAMPP macOS, perintah mysql dan php ada di /Applications/XAMPP/xamppfiles/bin/
2. Buat basis data lalu impor skema
   mysql -u root -p -e "CREATE DATABASE konveksi_db CHARACTER SET utf8mb4"
   mysql -u root -p konveksi_db < database/konveksi_db.sql
   Data latihan (opsional): mysql -u root -p konveksi_db < database/data_contoh.sql
3. Bila user basis data bukan root tanpa kata sandi, salin
   config/local.example.php menjadi config/local.php dan sesuaikan isinya
4. Buat akun, kata sandi diketik saat diminta
   php database/buat_akun.php admin admin "Admin Konveksi"
   php database/buat_akun.php staff staff "Staf Produksi"

## Menjalankan lewat Apache
Letakkan folder di htdocs, buka http://localhost/konveksi-sistem/
Folder uploads/ dan logs/ harus dapat ditulisi oleh web server.
Di XAMPP macOS: chmod 777 uploads logs

## Pengujian
php tests/uji.php    (41 test case, memakai basis data terpisah konveksi_uji)

## Struktur
router.php   pintu masuk semua halaman      includes/  aturan bisnis dan fungsi umum
pages/       halaman                        api/       penyimpanan data
config/      koneksi basis data             database/  skema, data contoh, pembuat akun

## Pengaturan produksi
Pesan teknis tidak tampil ke pengguna dan dicatat di logs/app.log.
Pakai HTTPS dan akun basis data khusus, bukan root.

## Cakupan
Login, pelanggan, pesanan, produksi, kas, dan pelacakan publik. Modul gaji, reseller,
kalender, laporan, dan cetak invoice tidak termasuk versi ini.

## Kontribusi
Satu tiket satu branch. Perbaikan diuji ulang oleh anggota lain sebelum tiket ditutup.
