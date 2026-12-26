<?php
wajibLogin('admin');
$o = q('SELECT o.*, c.nama FROM orders o JOIN customers c ON c.id = o.customer_id WHERE o.id = ?', [(int) masukan($_GET, 'id')])->fetch();
if (!$o) halamanGalat(404, 'Pesanan tidak ditemukan.');
ambilLama();
$uk = q('SELECT * FROM order_sizes WHERE order_id = ? ORDER BY id', [$o['id']])->fetchAll();
$skema = !empty($_SERVER['HTTPS']) ? 'https' : 'http';
$tautan = "$skema://{$_SERVER['HTTP_HOST']}" . url('track?token=' . $o['token']);
kepala($o['kode_order'], 'pesanan'); ?>
<div class="baris"><h1><?= e($o['kode_order']) ?> <span class="cap <?= $o['status'] ?>"><?= STATUS_ORDER[$o['status']] ?></span></h1><div><a class="tombol" href="<?= url('pesanan/form?id=' . $o['id']) ?>">Ubah</a> <a class="tombol" href="<?= url('produksi/detail?id=' . $o['id']) ?>">Tahap produksi</a></div></div>
<div class="kartu"><?= benang(tahapOrder((int) $o['id'])) ?></div>
<div class="kartu"><label>Tautan pelacakan untuk pelanggan<input readonly value="<?= e($tautan) ?>"></label><p class="redup"><?= $o['password_resi'] ? 'Pelanggan diminta memasukkan password resi.' : 'Siapa pun yang memegang tautan ini dapat melihat kemajuan pesanan.' ?></p></div>
<div class="dua"><dl class="kartu rinci"><dt>Pelanggan</dt><dd><a href="<?= url('pelanggan/detail?id=' . $o['customer_id']) ?>"><?= e($o['nama']) ?></a></dd><dt>Produk</dt><dd><?= e($o['nama_produk']) ?></dd><dt>Bahan</dt><dd><?= e($o['nama_bahan'] ?: '-') ?></dd><dt>Warna</dt><dd><?= e($o['kode_warna'] ?: '-') ?></dd><dt>Jumlah</dt><dd><?= $o['qty'] ?></dd><dt>Tanggal masuk</dt><dd><?= tgl($o['tgl_masuk']) ?></dd><dt>Deadline</dt><dd><?= tgl($o['tgl_deadline']) ?></dd><dt>Tanggal selesai</dt><dd><?= tgl($o['tgl_selesai']) ?></dd></dl>
<dl class="kartu rinci"><dt>HPP per potong</dt><dd><?= rp($o['hpp']) ?></dd><dt><?= $o['is_reseller'] ? 'Harga reseller' : 'Harga jual' ?></dt><dd><?= rp($o['is_reseller'] ? $o['harga_reseller'] : $o['harga_jual']) ?></dd>
<?php foreach ($uk as $x): ?><dt>Tambahan <?= e($x['ukuran']) ?></dt><dd><?= $x['qty'] ?> × <?= rp($x['biaya']) ?></dd><?php endforeach ?>
<dt>Total</dt><dd><strong><?= rp($o['total_harga']) ?></strong></dd><dt>Sudah dibayar</dt><dd><?= rp($o['dp']) ?></dd><dt>Sisa</dt><dd><?= rp($o['total_harga'] - $o['dp']) ?></dd><dt>Pembayaran</dt><dd><?= STATUS_BAYAR[$o['payment_status']] ?></dd>
<?php if ($o['desain']): ?><dt>Desain</dt><dd><a href="<?= url('uploads/' . $o['desain']) ?>"><img src="<?= url('uploads/' . $o['desain']) ?>" alt="Desain pesanan"></a></dd><?php endif ?></dl></div>
<?php if ($o['payment_status'] !== 'lunas'): ?><form method="post" action="<?= url('api/order.php') ?>"><?= inputCsrf() ?><input type="hidden" name="aksi" value="lunasi"><input type="hidden" name="id" value="<?= $o['id'] ?>"><button>Catat pelunasan <?= rp($o['total_harga'] - $o['dp']) ?></button></form><?php endif ?>
<?php if ($o['payment_status'] === 'belum'): ?><form method="post" action="<?= url('api/order.php') ?>" class="bahaya"><?= inputCsrf() ?><input type="hidden" name="aksi" value="hapus"><input type="hidden" name="id" value="<?= $o['id'] ?>"><details><summary>Hapus pesanan</summary><p>Pesanan dan seluruh tahapnya akan dihapus permanen.</p><button class="merah">Hapus</button></details></form><?php endif; kaki();
