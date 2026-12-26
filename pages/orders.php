<?php
wajibLogin('admin');
$r = q('SELECT o.*, c.nama FROM orders o JOIN customers c ON c.id = o.customer_id ORDER BY o.id DESC')->fetchAll();
kepala('Pesanan', 'pesanan'); ?>
<div class="baris"><h1>Pesanan</h1><a class="tombol" href="<?= url('pesanan/form') ?>">Tambah</a></div>
<?php if (!$r): ?><p class="kosong">Belum ada pesanan. Tambahkan pelanggan lebih dahulu, lalu klik Tambah.</p><?php else: ?><div class="gulir"><table><thead><tr><th>Kode</th><th>Pelanggan</th><th>Produk</th><th class="kanan">Jumlah</th><th class="kanan">Total</th><th>Deadline</th><th>Bayar</th><th>Status</th></tr></thead><tbody>
<?php foreach ($r as $o): ?><tr><td><a href="<?= url('pesanan/detail?id=' . $o['id']) ?>"><?= e($o['kode_order']) ?></a></td><td><?= e($o['nama']) ?></td><td><?= e($o['nama_produk']) ?></td><td class="kanan"><?= $o['qty'] ?></td><td class="kanan"><?= rp($o['total_harga']) ?></td><td><?= tgl($o['tgl_deadline']) ?></td><td><?= STATUS_BAYAR[$o['payment_status']] ?></td><td><span class="cap <?= $o['status'] ?>"><?= STATUS_ORDER[$o['status']] ?></span></td></tr><?php endforeach ?></tbody></table></div><?php endif; kaki();
