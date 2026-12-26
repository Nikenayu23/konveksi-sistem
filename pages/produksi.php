<?php
wajibLogin('admin', 'staff');
$r = q("SELECT id, kode_order, nama_produk, qty, tgl_deadline, status FROM orders ORDER BY status = 'selesai', tgl_deadline")->fetchAll();
kepala('Produksi', 'produksi'); ?>
<h1>Produksi</h1><?php if (!$r): ?><p class="kosong">Belum ada pesanan untuk dikerjakan.</p><?php else: ?><ol class="daftar"><?php foreach ($r as $o): ?>
<li class="order"><div><strong><a href="<?= url('produksi/detail?id=' . $o['id']) ?>"><?= e($o['kode_order']) ?></a></strong><p><?= e($o['nama_produk']) ?>, <?= $o['qty'] ?> potong</p></div><?= benang(tahapOrder((int) $o['id'])) ?><div class="waktu"><span class="cap <?= $o['status'] ?>"><?= STATUS_ORDER[$o['status']] ?></span><p>Deadline <?= tgl($o['tgl_deadline']) ?></p></div></li><?php endforeach ?></ol><?php endif; kaki();
