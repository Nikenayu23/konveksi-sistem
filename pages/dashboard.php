<?php
$u = wajibLogin();
$s = q('SELECT status, COUNT(*) FROM orders GROUP BY status')->fetchAll(PDO::FETCH_KEY_PAIR);
$dekat = q("SELECT o.id, o.kode_order, o.nama_produk, o.tgl_deadline, o.status, c.nama FROM orders o JOIN customers c ON c.id = o.customer_id WHERE o.status <> 'selesai' ORDER BY o.tgl_deadline LIMIT 8")->fetchAll();
$jalan = (int) ($s['pending'] ?? 0) + (int) ($s['proses'] ?? 0);
kepala('Dasbor', ''); ?>
<section class="sapa"><h1><?= $jalan ? "$jalan pesanan sedang berjalan" : 'Semua pesanan sudah selesai' ?></h1>
<p><?= $dekat ? 'Deadline terdekat ' . e($dekat[0]['kode_order']) . ', ' . e($dekat[0]['nama_produk']) . ': ' . lcfirst(sisaHari($dekat[0]['tgl_deadline'])) . '.' : 'Belum ada deadline yang perlu dikejar.' ?></p>
<div class="angka"><?php foreach (STATUS_ORDER as $k => $n): ?><div><span><?= $n ?></span><strong><?= (int) ($s[$k] ?? 0) ?></strong></div><?php endforeach ?>
<?php if ($u['role'] === 'admin'): $saldo = q("SELECT COALESCE(SUM(IF(jenis = 'masuk', jumlah, -jumlah)), 0) FROM kas")->fetchColumn(); ?><div><span>Saldo kas</span><strong><?= rp($saldo) ?></strong></div><?php endif ?></div></section>
<h2>Deadline terdekat</h2>
<?php if (!$dekat): ?><p class="kosong">Pesanan baru akan muncul di sini setelah dicatat.</p><?php else: ?><ol class="daftar"><?php foreach ($dekat as $o): $telat = $o['tgl_deadline'] < date('Y-m-d'); ?>
<li class="order"><div><strong><a href="<?= url('produksi/detail?id=' . $o['id']) ?>"><?= e($o['kode_order']) ?></a></strong><p><?= e($o['nama_produk']) ?>, <?= e($o['nama']) ?></p></div><?= benang(tahapOrder((int) $o['id'])) ?><div class="waktu"><span class="cap <?= $telat ? 'telat' : $o['status'] ?>"><?= sisaHari($o['tgl_deadline']) ?></span><p><?= tgl($o['tgl_deadline']) ?></p></div></li><?php endforeach ?></ol><?php endif; kaki();
