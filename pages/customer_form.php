<?php
wajibLogin('admin');
$id = (int) masukan($_GET, 'id');
$c = $id ? q('SELECT * FROM customers WHERE id = ?', [$id])->fetch() : [];
if ($id && !$c) halamanGalat(404, 'Pelanggan tidak ditemukan.');
$v = ambilLama() + ($c ?: []);
kepala($id ? 'Ubah pelanggan' : 'Tambah pelanggan', 'pelanggan'); ?>
<h1><?= $id ? 'Ubah pelanggan' : 'Tambah pelanggan' ?></h1><form class="kartu formulir" method="post" action="<?= url('api/customer.php') ?>"><?= inputCsrf() ?><input type="hidden" name="aksi" value="simpan"><input type="hidden" name="id" value="<?= $id ?: '' ?>">
<label>Nama<input name="nama" required maxlength="150" value="<?= e(masukan($v, 'nama')) ?>"></label>
<label>Telepon<input name="telepon" maxlength="20" inputmode="tel" value="<?= e(masukan($v, 'telepon')) ?>"></label>
<label class="lebar">Alamat<textarea name="alamat" maxlength="255" rows="2"><?= e(masukan($v, 'alamat')) ?></textarea></label>
<div class="lebar aksi"><button>Simpan</button><a href="<?= url('pelanggan') ?>">Batal</a></div></form><?php kaki();
