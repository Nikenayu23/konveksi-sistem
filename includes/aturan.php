<?php
// Aturan bisnis. Tidak menyentuh basis data sehingga mudah diuji.
const TAHAP = ['potong' => 'Potong', 'sablon' => 'Sablon', 'jahit' => 'Jahit', 'obras' => 'Obras', 'finishing' => 'Finishing', 'qc' => 'Pemeriksaan (QC)', 'packing' => 'Packing'];
const STATUS_TAHAP = ['belum' => 'Belum', 'proses' => 'Dikerjakan', 'selesai' => 'Selesai'];
const STATUS_ORDER = ['pending' => 'Pending', 'proses' => 'Proses', 'selesai' => 'Selesai'];
const STATUS_BAYAR = ['belum' => 'Belum bayar', 'dp' => 'DP', 'lunas' => 'Lunas'];
const MAKS_UANG = 9999999999;

/** "1.500.000" atau "1500000" menjadi 1500000. Null bila bukan angka rupiah. */
function uang(string $s): ?int
{
    if (!preg_match('/^-?(\d{1,12}|\d{1,3}(\.\d{3}){1,3})$/', $s)) return null;
    return (int) str_replace('.', '', $s);
}
function tanggalSah(string $s): bool
{
    $d = DateTime::createFromFormat('!Y-m-d', $s);
    return $d && $d->format('Y-m-d') === $s;
}
function validasiOrder(array $d, float $total): array
{
    $e = [];
    if ($d['nama_produk'] === '') $e[] = 'Nama produk wajib diisi.';
    if (mb_strlen($d['nama_produk']) > 150 || mb_strlen($d['nama_bahan']) > 150) $e[] = 'Nama produk dan bahan maksimal 150 karakter.';
    if (mb_strlen($d['kode_warna']) > 1000) $e[] = 'Warna maksimal 1000 karakter.';
    if ($d['qty'] < 1 || $d['qty'] > 100000) $e[] = 'Jumlah harus 1 sampai 100.000.';
    foreach (['harga_jual' => 'Harga jual', 'hpp' => 'HPP', 'dp' => 'DP'] as $k => $n)
        if ($d[$k] === null || $d[$k] > MAKS_UANG) $e[] = "$n harus berupa angka rupiah yang wajar.";
    // BUG-04: harga, HPP, dan DP
    if ($d['harga_jual'] !== null && $d['harga_jual'] <= 0) $e[] = 'Harga jual harus lebih dari 0.';
    if ($d['hpp'] < 0 || $d['dp'] < 0) $e[] = 'HPP dan DP tidak boleh negatif.';
    if ($d['is_reseller'] && ($d['harga_reseller'] === null || $d['harga_reseller'] <= 0 || $d['harga_reseller'] > MAKS_UANG)) $e[] = 'Harga reseller wajib diisi dan lebih dari 0.';
    if ($total > MAKS_UANG) $e[] = 'Total harga terlalu besar.';
    // BUG-05: batas atas DP
    if ($total > 0 && $d['dp'] > $total) $e[] = 'DP tidak boleh melebihi total harga.';
    // BUG-06: daftar status yang diizinkan
    if (!array_key_exists($d['status'], STATUS_ORDER)) $e[] = 'Status order tidak dikenal.';
    elseif ($d['status'] === 'selesai') $e[] = 'Status selesai hanya dapat dicapai lewat tahap produksi.';
    $masuk = tanggalSah($d['tgl_masuk']);
    $akhir = tanggalSah($d['tgl_deadline']);
    if (!$masuk) $e[] = 'Tanggal masuk wajib diisi dengan benar.';
    if (!$akhir) $e[] = 'Deadline wajib diisi dengan benar.';
    // BUG-07: urutan tanggal
    if ($masuk && $akhir && $d['tgl_deadline'] < $d['tgl_masuk'])
        $e[] = 'Deadline harus sama dengan atau setelah tanggal masuk.';
    return $e;
}
/** Status order dihitung dari SELURUH tahap wajib, bukan dari baris yang ada (BUG-08). */
function statusDariTahap(array $statusTahap): string
{
    $selesai = array_keys($statusTahap, 'selesai', true);
    if (array_diff(array_keys(TAHAP), $selesai) === []) return 'selesai';
    foreach ($statusTahap as $s) if ($s !== 'belum') return 'proses';
    return 'pending';
}
function statusBayar(float $dp, float $total): string
{
    return $dp >= $total ? 'lunas' : ($dp > 0 ? 'dp' : 'belum');
}
