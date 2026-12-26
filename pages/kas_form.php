<?php
wajibLogin('admin');
$v = ambilLama() + ['tanggal' => date('Y-m-d')];
kepala('Catat kas keluar', 'kas'); ?>
<h1>Catat kas keluar</h1><form class="kartu formulir" method="post" action="<?= url('api/kas.php') ?>"><?= inputCsrf() ?><input type="hidden" name="aksi" value="simpan">
<label>Tanggal<input type="date" name="tanggal" required value="<?= e(masukan($v, 'tanggal')) ?>"></label>
<label>Kategori (maks. 100 karakter)<input name="kategori" required maxlength="100" value="<?= e(masukan($v, 'kategori')) ?>"></label>
<label>Jumlah (Rp)<input name="jumlah" required inputmode="numeric" placeholder="1.500.000" value="<?= e(masukan($v, 'jumlah')) ?>"></label>
<label>Keterangan<input name="keterangan" maxlength="255" value="<?= e(masukan($v, 'keterangan')) ?>"></label>
<div class="lebar aksi"><button>Simpan</button><a href="<?= url('kas') ?>">Batal</a></div></form><?php kaki();
