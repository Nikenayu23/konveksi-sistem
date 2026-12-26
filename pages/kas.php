<?php
wajibLogin('admin');
$r = q('SELECT * FROM kas ORDER BY tanggal DESC, id DESC')->fetchAll();
$j = ['masuk' => 0, 'keluar' => 0];
foreach ($r as $k) $j[$k['jenis']] += $k['jumlah'];
ambilLama();
kepala('Kas', 'kas'); ?>
<div class="baris"><h1>Kas</h1><a class="tombol" href="<?= url('kas/form') ?>">Kas Keluar</a></div>
<div class="angka"><div class="kartu"><span>Masuk</span><strong><?= rp($j['masuk']) ?></strong></div><div class="kartu"><span>Keluar</span><strong><?= rp($j['keluar']) ?></strong></div><div class="kartu"><span>Saldo</span><strong><?= rp($j['masuk'] - $j['keluar']) ?></strong></div></div>
<?php if (!$r): ?><p class="kosong">Belum ada catatan kas.</p><?php else: ?><div class="gulir"><table><thead><tr><th>Tanggal</th><th>Kategori</th><th>Keterangan</th><th class="kanan">Masuk</th><th class="kanan">Keluar</th><th></th></tr></thead><tbody>
<?php foreach ($r as $k): ?><tr><td><?= tgl($k['tanggal']) ?></td><td class="patah"><?= e($k['kategori']) ?></td><td class="patah"><?= e($k['keterangan'] ?: '-') ?></td><td class="kanan"><?= $k['jenis'] === 'masuk' ? rp($k['jumlah']) : '' ?></td><td class="kanan"><?= $k['jenis'] === 'keluar' ? rp($k['jumlah']) : '' ?></td><td><?php if ($k['order_id']): ?><span class="redup">Otomatis</span><?php else: ?><form method="post" action="<?= url('api/kas.php') ?>"><?= inputCsrf() ?><input type="hidden" name="aksi" value="hapus"><input type="hidden" name="id" value="<?= $k['id'] ?>"><details><summary>Hapus</summary><button class="merah">Ya, hapus</button></details></form><?php endif ?></td></tr><?php endforeach ?></tbody></table></div><?php endif; kaki();
