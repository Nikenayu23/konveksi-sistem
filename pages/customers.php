<?php
wajibLogin('admin');
$r = q('SELECT c.*, COUNT(o.id) n FROM customers c LEFT JOIN orders o ON o.customer_id = c.id GROUP BY c.id ORDER BY c.nama')->fetchAll();
kepala('Pelanggan', 'pelanggan'); ?>
<div class="baris"><h1>Pelanggan</h1><a class="tombol" href="<?= url('pelanggan/form') ?>">Tambah</a></div>
<?php if (!$r): ?><p class="kosong">Belum ada pelanggan. Klik Tambah untuk mencatat yang pertama.</p><?php else: ?><div class="gulir"><table><thead><tr><th>Nama</th><th>Telepon</th><th>Alamat</th><th class="kanan">Pesanan</th></tr></thead><tbody>
<?php foreach ($r as $c): ?><tr><td><a href="<?= url('pelanggan/detail?id=' . $c['id']) ?>"><?= e($c['nama']) ?></a></td><td><?= e($c['telepon'] ?: '-') ?></td><td><?= e($c['alamat'] ?: '-') ?></td><td class="kanan"><?= $c['n'] ?></td></tr><?php endforeach ?></tbody></table></div><?php endif; kaki();
