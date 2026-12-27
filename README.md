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
2. Buka http://localhost/konveksi-sistem — basis data `affortebel_konveksi` dan tabelnya
   dibuat otomatis, lalu halaman **Buat Akun Pertama** muncul (hanya dari komputer sendiri).
3. Login sebagai admin. Untuk data latihan fiktif, buka http://localhost/konveksi-sistem/data-awal
   lalu klik **Isi Data Awal**.

Bila user MySQL bukan root tanpa kata sandi, atur variabel lingkungan `KONVEKSI_DB_USER` dan
`KONVEKSI_DB_PASS`, atau ubah nilai bawaan di `config/database.php`. Untuk memakai basis data lain,
atur `KONVEKSI_DB_NAME_APP`. Struktur basis data lama dapat disamakan lewat
http://localhost/konveksi-sistem/tools/perbarui-skema (hanya menambah tabel dan kolom).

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
| `KONVEKSI_DB_NAME_APP` | opsional; bawaan `affortebel_konveksi` (dibuat otomatis) |

Tabel dibuat otomatis pada kunjungan pertama, lalu halaman Buat Akun Pertama meminta kode pasang.

## Pengujian
`php tests/uji.php` — 59 test case black-box lewat HTTP: login, hak akses, semua halaman,
CSRF, serta tambah/lihat/ubah/hapus pelanggan, reseller, order (termasuk unggah desain dan
pelunasan), tahap produksi, kas masuk/keluar, gaji per order, dan pelacakan.
Memakai basis data terpisah `konveksi_uji`.

## Struktur
- `router.php` — pintu masuk semua URL (clean URL lewat `.htaccess` atau `vercel.json`)
- `config/` — konfigurasi, fungsi bantu, koneksi basis data
- `includes/` — header, footer, dan dukungan hosting (`awan.php`)
- `pages/` — halaman: dashboard, orders, produksi, customers, resellers, keuangan, reports, calendar, print, track
- `api/` — proses simpan data; `api/index.php` khusus Vercel
- `database/` — skema (`konveksi_db.sql`) dan data awal fiktif
- `tests/uji.php` — uji otomatis

## Keamanan data
Repositori ini publik: jangan pernah meng-commit dump basis data berisi data pelanggan asli,
file di `uploads/`, atau kata sandi. Kredensial hosting disimpan di variabel lingkungan Vercel.
