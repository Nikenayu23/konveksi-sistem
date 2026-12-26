# Sistem Informasi Affortebel Konveksi

Sistem informasi berbasis web untuk usaha konveksi: pesanan (order), pelanggan, reseller,
tahap produksi, kas, gaji per order, laporan, kalender deadline, cetak invoice, dan
pelacakan pesanan untuk pelanggan. Versi 2.0.0, Kelompok 4 — Proyek Sistem Informasi
(TIF708), Universitas Pelita Bangsa.

Versi daring: https://konveksi-sistem.vercel.app

## Teknologi
PHP 8 tanpa framework, MySQL/MariaDB (PDO), Tailwind CSS dan Bootstrap 5 (CDN), Chart.js.
Di hosting: Vercel (runtime `vercel-php`) dan TiDB Cloud (kompatibel MySQL).

## Menjalankan di XAMPP (laptop)
1. Salin folder `konveksi-sistem` ke `htdocs`, lalu nyalakan Apache dan MySQL di XAMPP.
2. Buat basis data `konveksi_db` dan impor skema:
   `mysql -u root konveksi_db < database/konveksi_db.sql`
3. Buka http://localhost/konveksi-sistem — saat belum ada akun, halaman
   **Buat Akun Pertama** muncul (hanya dari komputer sendiri). Buat akun admin dan staff.
4. Opsional, data latihan fiktif: `mysql -u root konveksi_db < database/data_contoh.sql`
   (impor setelah akun dibuat).

Bila user MySQL bukan root tanpa kata sandi, atur variabel lingkungan
`KONVEKSI_DB_USER` dan `KONVEKSI_DB_PASS`, atau ubah nilai bawaan di `config/database.php`.

## Hosting di Vercel
`vercel.json` mengarahkan semua permintaan ke `api/index.php` (runtime `vercel-php@0.7.4`,
PHP 8.3). Di Vercel, sesi login dan file desain disimpan di basis data karena disk Vercel
hanya sementara (`includes/awan.php`). Variabel lingkungan yang dipakai:

| Nama | Isi |
|---|---|
| `KONVEKSI_DB_HOST` | host TiDB Cloud, mis. `gateway01.ap-southeast-1.prod.aws.tidbcloud.com` |
| `KONVEKSI_DB_PORT` | `4000` |
| `KONVEKSI_DB_USER` | pengguna TiDB |
| `KONVEKSI_DB_PASS` | kata sandi TiDB |
| `KONVEKSI_DB_SSL` | `1` |
| `KONVEKSI_KODE_PASANG` | kode rahasia (min. 8 karakter) untuk membuat akun pertama |
| `KONVEKSI_DB_NAME_APP` | opsional; bawaan di hosting `affortebel_konveksi` (dibuat otomatis) |

Tabel dibuat otomatis pada kunjungan pertama, lalu halaman Buat Akun Pertama meminta kode pasang.

## Pengujian
`php tests/uji.php` — 26 test case black-box lewat HTTP (login, hak akses, semua halaman,
CSRF, pelanggan, order dan unggah desain, produksi, pelunasan dan kas, pelacakan).
Memakai basis data terpisah `konveksi_uji`.

## Struktur
- `router.php` — pintu masuk semua URL (clean URL lewat `.htaccess` atau `vercel.json`)
- `config/` — konfigurasi, fungsi bantu, koneksi basis data
- `includes/` — header, footer, dan dukungan hosting (`awan.php`)
- `pages/` — halaman: dashboard, orders, produksi, customers, resellers, keuangan, reports, calendar, print, track
- `api/` — proses simpan data; `api/index.php` khusus Vercel
- `database/` — skema (`konveksi_db.sql`) dan data contoh fiktif
- `tests/uji.php` — uji otomatis

## Keamanan data
Repositori ini publik: jangan pernah meng-commit dump basis data berisi data pelanggan asli,
file di `uploads/`, atau kata sandi. Kredensial hosting disimpan di variabel lingkungan Vercel.
