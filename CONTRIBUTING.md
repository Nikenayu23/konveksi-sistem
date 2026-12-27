# Aturan Kerja Repositori

## Cabang (GitHub Flow ringkas)
- `main` selalu dapat dijalankan dan otomatis di-deploy ke Vercel. Perubahan masuk lewat Pull Request yang sudah ditinjau.
- Cabang kerja dibuat dari `main` dan berumur pendek:
  - `feature/<nama-singkat>`, misalnya `feature/laporan-bulanan`
  - `bugfix/<kode-tiket>`, misalnya `bugfix/bug-07-edit-catatan`
  - `hotfix/<nama>` untuk perbaikan mendesak di produksi
- Rilis ditandai tag `vMAJOR.MINOR.PATCH`, misalnya `v2.0.0`.

## Pesan commit
Format: `jenis(ruang): ringkasan` dalam bahasa Indonesia, maksimal 72 karakter.
Jenis: feat, fix, test, docs, style, refactor, chore.
Misalnya: `fix(order): tolak edit order tanpa token CSRF`

## Pull Request
1. Tarik `main` terbaru dan selesaikan konflik di cabang sendiri.
2. Jalankan `php tests/uji.php` dan pastikan semua lulus.
3. Isi templat PR, kaitkan kode WBS atau tiket.
4. Minimal satu peninjau selain penulis. Penulis tidak menyetujui PR-nya sendiri.
5. Gabung ke `main`, lalu hapus cabang. Vercel men-deploy otomatis.

## Standar kode
- PHP: indentasi 4 spasi, nama fungsi camelCase, konstanta HURUF_BESAR.
- Semua query memakai prepared statement PDO (`getDB()->prepare(...)`). Keluaran HTML selalu lewat `e()`.
- Setiap form yang mengubah data wajib `csrfField()` dan diperiksa dengan `verifyCsrf()` atau `hash_equals`.
- Halaman admin memanggil `requireAdmin()`; halaman produksi memanggil `requireStaffOrAdmin()`.
- Jangan meng-commit dump data asli, isi `uploads/`, atau kata sandi.
