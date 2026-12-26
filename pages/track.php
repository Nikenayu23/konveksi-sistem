<?php
// Halaman publik. Hanya kolom yang boleh dilihat pelanggan yang diambil; HPP dan harga tidak.
header('X-Robots-Tag: noindex');
$token = masukan($_GET, 'token');
$o = preg_match('/^[a-f0-9]{32}$/', $token) ? q('SELECT id, kode_order, nama_produk, qty, status, tgl_masuk, tgl_deadline, tgl_selesai, password_resi FROM orders WHERE token = ?', [$token])->fetch() : null;
if (!$o) halamanGalat(404, 'Pesanan tidak ditemukan. Periksa kembali tautan dari Affortebel Konveksi.');
$kunci = 'resi_' . $o['id'];
$salah = false;
if ($o['password_resi'] && ($_SESSION[$kunci] ?? '') !== $o['password_resi'] && $_SERVER['REQUEST_METHOD'] === 'POST') {
    wajibPost();
    $salah = !password_verify(masukan($_POST, 'password_resi'), $o['password_resi']);
    if ($salah) sleep(1);
    else { $_SESSION[$kunci] = $o['password_resi']; alihkan("track?token=$token"); }
}
$judul = 'Lacak pesanan'; ?>
<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Lacak pesanan | Affortebel Konveksi</title><link rel="stylesheet" href="<?= url('assets/style.css') ?>"></head><body><main class="sempit">
<?php if ($o['password_resi'] && ($_SESSION[$kunci] ?? '') !== $o['password_resi']): ?>
<form method="post" class="kartu"><h1>Lacak pesanan</h1><?= inputCsrf() ?><?php if ($salah): ?><div class="pesan galat"><p>Password resi salah.</p></div><?php endif ?><label>Password resi<input type="password" name="password_resi" required></label><button class="penuh">Lihat pesanan</button></form>
<?php else: $s = q('SELECT tahap, status FROM order_stages WHERE order_id = ?', [$o['id']])->fetchAll(PDO::FETCH_KEY_PAIR); ?>
<div class="kartu"><p class="redup">Affortebel Konveksi</p><h1><?= e($o['kode_order']) ?> <span class="cap <?= $o['status'] ?>"><?= STATUS_ORDER[$o['status']] ?></span></h1>
<dl class="rinci"><dt>Produk</dt><dd><?= e($o['nama_produk']) ?></dd><dt>Jumlah</dt><dd><?= $o['qty'] ?></dd><dt>Perkiraan selesai</dt><dd><?= tgl($o['tgl_deadline']) ?></dd><?php if ($o['tgl_selesai']): ?><dt>Selesai</dt><dd><?= tgl($o['tgl_selesai']) ?></dd><?php endif ?></dl>
<h2>Kemajuan</h2><ol class="langkah"><?php foreach (TAHAP as $t => $n): $k = $s[$t] ?? 'belum'; ?><li class="<?= $k ?>"><span><?= $n ?></span><em><?= STATUS_TAHAP[$k] ?></em></li><?php endforeach ?></ol></div>
<?php endif ?></main></body></html>
