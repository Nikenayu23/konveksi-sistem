<?php
wajibLogin('admin', 'staff');
$o = q('SELECT id, kode_order, nama_produk, nama_bahan, kode_warna, qty, tgl_deadline, status, desain FROM orders WHERE id = ?', [(int) masukan($_GET, 'id')])->fetch();
if (!$o) halamanGalat(404, 'Pesanan tidak ditemukan.');
$s = q('SELECT tahap, status FROM order_stages WHERE order_id = ?', [$o['id']])->fetchAll(PDO::FETCH_KEY_PAIR);
ambilLama();
kepala('Produksi ' . $o['kode_order'], 'produksi'); ?>
<div class="baris"><h1><?= e($o['kode_order']) ?> <span class="cap <?= $o['status'] ?>"><?= STATUS_ORDER[$o['status']] ?></span></h1><a href="<?= url('produksi') ?>">Kembali ke daftar</a></div>
<dl class="kartu rinci"><dt>Produk</dt><dd><?= e($o['nama_produk']) ?></dd><dt>Bahan dan warna</dt><dd><?= e($o['nama_bahan'] ?: '-') ?>, <?= e($o['kode_warna'] ?: '-') ?></dd><dt>Jumlah</dt><dd><?= $o['qty'] ?></dd><dt>Deadline</dt><dd><?= tgl($o['tgl_deadline']) ?></dd><?php if ($o['desain']): ?><dt>Desain</dt><dd><a href="<?= url('uploads/' . $o['desain']) ?>">Lihat gambar</a></dd><?php endif ?></dl>
<h2>Tahap produksi</h2><div class="gulir"><table><thead><tr><th>Tahap</th><th>Sekarang</th><th>Ubah status</th></tr></thead><tbody>
<?php foreach (TAHAP as $t => $n): $k = $s[$t] ?? 'belum'; ?><tr><td><?= $n ?></td><td><span class="cap <?= $k === 'belum' ? 'pending' : $k ?>"><?= STATUS_TAHAP[$k] ?></span></td><td><form method="post" action="<?= url('api/produksi.php') ?>" class="sebaris"><?= inputCsrf() ?><input type="hidden" name="order_id" value="<?= $o['id'] ?>"><input type="hidden" name="tahap" value="<?= $t ?>"><select name="status" aria-label="Status <?= $n ?>"><?php foreach (STATUS_TAHAP as $a => $b): ?><option value="<?= $a ?>"<?= $a === $k ? ' selected' : '' ?>><?= $b ?></option><?php endforeach ?></select><button>Simpan</button></form></td></tr><?php endforeach ?></tbody></table></div>
<p class="redup">Pesanan menjadi selesai setelah ketujuh tahap selesai.</p><?php kaki();
