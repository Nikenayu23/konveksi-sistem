<?php
wajibLogin('admin');
$c = q('SELECT * FROM customers WHERE id = ?', [(int) masukan($_GET, 'id')])->fetch();
if (!$c) halamanGalat(404, 'Pelanggan tidak ditemukan.');
$r = q('SELECT * FROM orders WHERE customer_id = ? ORDER BY id DESC', [$c['id']])->fetchAll();
ambilLama();
kepala($c['nama'], 'pelanggan'); ?>
<div class="baris"><h1><?= e($c['nama']) ?></h1><a class="tombol" href="<?= url('pelanggan/form?id=' . $c['id']) ?>">Ubah</a></div>
<dl class="kartu rinci"><dt>Telepon</dt><dd><?= e($c['telepon'] ?: '-') ?></dd><dt>Alamat</dt><dd><?= e($c['alamat'] ?: '-') ?></dd></dl>
<h2>Riwayat pesanan</h2><?php if (!$r): ?><p class="kosong">Belum ada pesanan.</p><?php else: ?><div class="gulir"><table><thead><tr><th>Kode</th><th>Produk</th><th>Deadline</th><th>Status</th></tr></thead><tbody>
<?php foreach ($r as $o): ?><tr><td><a href="<?= url('pesanan/detail?id=' . $o['id']) ?>"><?= e($o['kode_order']) ?></a></td><td><?= e($o['nama_produk']) ?></td><td><?= tgl($o['tgl_deadline']) ?></td><td><span class="cap <?= $o['status'] ?>"><?= STATUS_ORDER[$o['status']] ?></span></td></tr><?php endforeach ?></tbody></table></div><?php endif ?>
<form method="post" action="<?= url('api/customer.php') ?>" class="bahaya"><?= inputCsrf() ?><input type="hidden" name="aksi" value="hapus"><input type="hidden" name="id" value="<?= $c['id'] ?>"><details><summary>Hapus pelanggan</summary><p>Data pelanggan akan dihapus permanen. Pelanggan yang memiliki pesanan tidak dapat dihapus.</p><button class="merah">Hapus</button></details></form><?php kaki();
