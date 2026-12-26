<?php
wajibLogin('admin');
$id = (int) masukan($_GET, 'id');
$o = $id ? q('SELECT * FROM orders WHERE id = ?', [$id])->fetch() : ['tgl_masuk' => date('Y-m-d')];
if (!$o) halamanGalat(404, 'Pesanan tidak ditemukan.');
$uk = $id ? q('SELECT ukuran, qty, biaya FROM order_sizes WHERE order_id = ? ORDER BY id', [$id])->fetchAll(PDO::FETCH_NUM) : [];
foreach (['hpp', 'harga_jual', 'harga_reseller', 'dp'] as $k) if (isset($o[$k])) $o[$k] = number_format((float) $o[$k], 0, ',', '.');
$l = ambilLama();
if ($l) {
    $o = $l;
    $uk = [];
    foreach (is_array($l['ukuran'] ?? null) ? array_values($l['ukuran']) : [] as $i => $n) $uk[] = [$n, $l['ukuran_qty'][$i] ?? '', $l['ukuran_biaya'][$i] ?? ''];
} else foreach ($uk as &$x) $x[2] = number_format((float) $x[2], 0, ',', '.');
unset($x);
$uk = array_pad($uk, max(3, count($uk)), ['', '', '']);
$v = fn($k) => e(isset($o[$k]) && !is_array($o[$k]) ? $o[$k] : '');
$plg = q('SELECT id, nama FROM customers ORDER BY nama')->fetchAll(PDO::FETCH_KEY_PAIR);
kepala($id ? 'Ubah pesanan' : 'Tambah pesanan', 'pesanan'); ?>
<h1><?= $id ? 'Ubah pesanan' : 'Tambah pesanan' ?></h1>
<form class="kartu formulir" method="post" enctype="multipart/form-data" action="<?= url('api/order.php') ?>"><?= inputCsrf() ?><input type="hidden" name="aksi" value="simpan"><input type="hidden" name="id" value="<?= $id ?: '' ?>">
<label>Pelanggan<select name="customer_id" required><option value="">Pilih pelanggan</option><?php foreach ($plg as $k => $n): ?><option value="<?= $k ?>"<?= (string) $k === $v('customer_id') ? ' selected' : '' ?>><?= e($n) ?></option><?php endforeach ?></select></label>
<label>Nama produk<input name="nama_produk" required maxlength="150" value="<?= $v('nama_produk') ?>"></label>
<label>Bahan<input name="nama_bahan" maxlength="150" value="<?= $v('nama_bahan') ?>"></label>
<label>Warna<input name="kode_warna" maxlength="1000" value="<?= $v('kode_warna') ?>"></label>
<label>Tanggal masuk<input type="date" name="tgl_masuk" required value="<?= $v('tgl_masuk') ?>"></label>
<label>Deadline<input type="date" name="tgl_deadline" required value="<?= $v('tgl_deadline') ?>"></label>
<label>Jumlah<input type="number" name="qty" required min="1" max="100000" value="<?= $v('qty') ?>"></label>
<label>HPP per potong (Rp)<input name="hpp" inputmode="numeric" required value="<?= $v('hpp') ?>"></label>
<label>Harga jual per potong (Rp)<input name="harga_jual" inputmode="numeric" required value="<?= $v('harga_jual') ?>"></label>
<label>DP (Rp)<input name="dp" inputmode="numeric" value="<?= $v('dp') ?>"></label>
<label class="centang"><input type="checkbox" name="is_reseller" value="1"<?= $v('is_reseller') === '1' ? ' checked' : '' ?>> Pesanan reseller</label>
<label>Harga reseller per potong (Rp)<input name="harga_reseller" inputmode="numeric" value="<?= $v('harga_reseller') ?>"></label>
<fieldset class="lebar"><legend>Biaya tambahan ukuran (opsional)</legend><?php foreach ($uk as $i => $x): ?><div class="tiga"><label>Ukuran<input name="ukuran[]" maxlength="10" placeholder="XXL" value="<?= e($x[0]) ?>"></label><label>Jumlah<input name="ukuran_qty[]" inputmode="numeric" value="<?= e($x[1]) ?>"></label><label>Biaya per potong (Rp)<input name="ukuran_biaya[]" inputmode="numeric" value="<?= e($x[2]) ?>"></label></div><?php endforeach ?></fieldset>
<label>Gambar desain (PNG, JPG, WebP, maks. 2 MB)<input type="file" name="desain" accept="image/png,image/jpeg,image/webp"></label>
<label>Password resi (opsional)<input name="password_resi" maxlength="50" autocomplete="off" placeholder="<?= $id ? 'Kosongkan bila tidak diubah' : '' ?>"></label>
<?php if ($id): ?><label class="centang lebar"><input type="checkbox" name="hapus_password_resi" value="1"> Hapus password resi</label><?php endif ?>
<div class="lebar aksi"><button>Simpan</button><a href="<?= url($id ? "pesanan/detail?id=$id" : 'pesanan') ?>">Batal</a></div></form><?php kaki();
