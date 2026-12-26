<?php
// Pembuatan akun pertama. Hanya terbuka selama belum ada akun sama sekali,
// dan hanya dari komputer yang menjalankan aplikasi. Di hosting (Vercel), pemasang
// harus mengisi kode pasang yang sama dengan variabel lingkungan KONVEKSI_KODE_PASANG.
if (AWAN) pastikanSkema();
if (q('SELECT COUNT(*) FROM users')->fetchColumn()) halamanGalat(404, 'Halaman tidak ditemukan.');
$kodePasang = (string) getenv('KONVEKSI_KODE_PASANG');
$lokal = in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true) && !AWAN;
if (!$lokal && strlen($kodePasang) < 8) halamanGalat(403, 'Akun pertama hanya dapat dibuat dari komputer yang menjalankan aplikasi, atau dengan kode pasang (variabel KONVEKSI_KODE_PASANG, minimal 8 karakter).');
$e = [];
$akun = ['admin' => ['admin', 'Admin Konveksi'], 'staff' => ['staff', 'Staf Produksi']];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    wajibPost();
    if (!$lokal && !hash_equals($kodePasang, is_string($_POST['kode_pasang'] ?? null) ? $_POST['kode_pasang'] : '')) $e[] = 'Kode pasang salah.';
    foreach ($akun as $r => &$a) {
        $a = [strtolower(masukan($_POST, "user_$r")), masukan($_POST, "nama_$r") ?: $a[1]];
        $s = is_string($_POST["sandi_$r"] ?? null) ? $_POST["sandi_$r"] : '';
        $u = is_string($_POST["ulang_$r"] ?? null) ? $_POST["ulang_$r"] : '';
        if (!preg_match('/^[a-z0-9_.]{3,50}$/', $a[0])) $e[] = "Nama pengguna $r 3 sampai 50 karakter: huruf kecil, angka, titik, atau garis bawah.";
        if (mb_strlen($a[1]) > 100) $e[] = "Nama tampilan $r maksimal 100 karakter.";
        if (strlen($s) < 8) $e[] = "Kata sandi $r minimal 8 karakter.";
        elseif ($s !== $u) $e[] = "Ulangan kata sandi $r tidak sama.";
        $a[2] = $s;
    }
    unset($a);
    if ($akun['admin'][0] === $akun['staff'][0]) $e[] = 'Nama pengguna admin dan staff harus berbeda.';
    if (!$e) {
        db()->beginTransaction();
        foreach ($akun as $r => [$n, $t, $s]) q('INSERT INTO users (username, nama, password_hash, role) VALUES (?, ?, ?, ?)', [$n, $t, password_hash($s, PASSWORD_DEFAULT), $r]);
        db()->commit();
        $_SESSION['flash'] = ['ok', ['Akun dibuat. Silakan masuk.']];
        alihkan('login');
    }
    http_response_code(422);
}
kepala('Buat akun pertama'); ?>
<div class="sempit"><form method="post" class="kartu" action="<?= url('pasang') ?>"><h1>Buat akun pertama</h1>
<p class="redup">Aplikasi belum punya akun. Buat satu akun admin dan satu akun staff produksi.</p>
<?= inputCsrf() ?><?php if (!$lokal): ?><label>Kode pasang (dari pengaturan Vercel)<input type="password" name="kode_pasang" required autocomplete="off"></label><?php endif ?><?php if ($e): ?><div class="pesan galat" role="alert"><?php foreach ($e as $p): ?><p><?= e($p) ?></p><?php endforeach ?></div><?php endif ?>
<?php foreach (['admin' => 'Admin', 'staff' => 'Staff produksi'] as $r => $j): ?>
<fieldset><legend><?= $j ?></legend>
<label>Nama pengguna<input name="user_<?= $r ?>" required autocomplete="off" value="<?= e($akun[$r][0]) ?>"></label>
<label>Nama tampilan<input name="nama_<?= $r ?>" maxlength="100" value="<?= e($akun[$r][1]) ?>"></label>
<label>Kata sandi (minimal 8 karakter)<input type="password" name="sandi_<?= $r ?>" required minlength="8" autocomplete="new-password"></label>
<label>Ulangi kata sandi<input type="password" name="ulang_<?= $r ?>" required minlength="8" autocomplete="new-password"></label></fieldset>
<?php endforeach ?>
<button class="penuh">Buat akun</button></form></div>
<?php kaki();
