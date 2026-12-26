<?php
if (pengguna()) alihkan('');
if (AWAN) pastikanSkema();
if (!q('SELECT COUNT(*) FROM users')->fetchColumn()) alihkan('pasang');
$salah = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    wajibPost();
    $nama = masukan($_POST, 'username');
    $u = q('SELECT * FROM users WHERE username = ?', [$nama])->fetch();
    $sandi = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    if ($u && $u['terkunci_sampai'] && strtotime($u['terkunci_sampai']) > time()) {
        $salah = 'Terlalu banyak percobaan. Coba lagi beberapa menit lagi.';
    } elseif ($u && password_verify($sandi, $u['password_hash'])) {
        q('UPDATE users SET gagal_login = 0, terkunci_sampai = NULL WHERE id = ?', [$u['id']]);
        session_regenerate_id(true);
        $_SESSION = ['user' => ['id' => $u['id'], 'nama' => $u['nama'], 'role' => $u['role']]];
        alihkan('');
    } else {
        if ($u) {
            $n = $u['gagal_login'] + 1;
            q('UPDATE users SET gagal_login = ?, terkunci_sampai = ? WHERE id = ?', [$n % 5, $n >= 5 ? date('Y-m-d H:i:s', time() + 300) : null, $u['id']]);
        }
        $salah = 'Nama pengguna atau kata sandi salah.';
    }
    http_response_code(401);
}
kepala('Masuk', 'gerbang'); ?>
<section class="saku"><p class="besar">Affortebel Konveksi</p>
<svg viewBox="0 0 280 300" aria-hidden="true" fill="none"><path d="M14 14h252v196L140 286 14 210z" fill="#2b4a7f"/><path d="M14 14h252v44H14z" fill="#365a97"/><path d="M26 70v133l114 69 114-69V70M26 48h228M26 24h228" stroke="#eba834" stroke-width="3" stroke-dasharray="10 6"/><circle cx="26" cy="26" r="7" fill="#eba834"/><circle cx="254" cy="26" r="7" fill="#eba834"/><path d="M196 96 106 214" stroke="#f4f7fb" stroke-width="6" stroke-linecap="round"/><path d="m193 100 4-5" stroke="#2b4a7f" stroke-width="2" stroke-linecap="round"/><path d="M195 97c34-28 46 22 12 36s-78-6-98 22 30 46 66 26" stroke="#eba834" stroke-width="3" stroke-linecap="round"/></svg>
<p>Dari potong sampai packing, setiap pesanan tercatat di satu tempat.</p></section>
<form method="post" action="<?= url('login') ?>"><h1>Masuk</h1><p class="redup">Gunakan akun dari admin sistem.</p>
<?= inputCsrf() ?><?php if ($salah): ?><div class="pesan galat" role="alert"><p><?= e($salah) ?></p></div><?php endif ?>
<label>Nama pengguna<input name="username" required autocomplete="username" autofocus value="<?= e(masukan($_POST, 'username')) ?>"></label>
<label>Kata sandi<input type="password" name="password" required autocomplete="current-password"></label>
<button class="penuh">Masuk</button></form>
<?php kaki();
