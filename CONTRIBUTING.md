# Aturan Kerja Repositori

## Cabang (GitHub Flow ringkas)
- `main` selalu dapat dijalankan dan dilindungi: perubahan masuk hanya lewat Pull Request yang sudah ditinjau.
- Cabang kerja dibuat dari `main` dan berumur pendek:
  - `feature/<nama-singkat>` untuk fitur baru, misalnya `feature/modul-pesanan`
  - `bugfix/<kode-tiket>` untuk perbaikan, misalnya `bugfix/bug-04-harga-negatif`
  - `hotfix/<nama>` untuk perbaikan mendesak di produksi
- Rilis ditandai tag beranotasi `vMAJOR.MINOR.PATCH`, misalnya `v1.0.0`.

## Pesan commit
Format: `jenis(ruang): ringkasan` dalam bahasa Indonesia, kalimat perintah, maksimal 72 karakter.
Jenis: feat, fix, test, docs, style, refactor, chore.
Contoh: `feat(pesanan): validasi DP tidak melebihi total`

## Pull Request
1. Tarik `main` terbaru dan selesaikan konflik di cabang sendiri.
2. Jalankan `php tests/uji.php` dan pastikan lulus.
3. Isi templat PR, kaitkan kode WBS atau tiket.
4. Minimal satu peninjau selain penulis. Penulis tidak menyetujui PR-nya sendiri.
5. Gabung dengan merge commit (`--no-ff`), lalu hapus cabang.

## Standar kode
- PHP: indentasi 4 spasi, nama fungsi camelCase, konstanta HURUF_BESAR, `<?php` tanpa tag penutup pada berkas murni PHP.
- Semua query memakai parameter terikat lewat fungsi `q()`. Keluaran HTML selalu lewat `e()`.
- Aturan bisnis ditulis di `includes/aturan.php`, bukan tersebar di halaman.
- Kredensial hanya di `config/local.php`, yang tidak ikut Git.
