<?php
// ============================================================
//  pages/pasang.php — Pembuatan akun pertama
//  Hanya terbuka selama tabel users masih kosong.
//  Di XAMPP: hanya dari komputer sendiri (localhost).
//  Di hosting: wajib mengisi kode pasang (variabel KONVEKSI_KODE_PASANG).
// ============================================================
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
startSession();
pastikanSkema();   // buat tabel bila basis data masih kosong
$pdo = getDB();

if ((int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() > 0) {
    redirect(BASE_URL . '/login');
}
$kodePasang = (string) getenv('KONVEKSI_KODE_PASANG');
$lokal = !AWAN && in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true);
if (!$lokal && strlen($kodePasang) < 8) {
    http_response_code(403);
    exit('Akun pertama hanya dapat dibuat dari komputer yang menjalankan aplikasi, atau dengan kode pasang (variabel KONVEKSI_KODE_PASANG, minimal 8 karakter).');
}

$errors = [];
$isi = ['admin' => ['admin', 'Administrator'], 'staff' => ['staff1', 'Staff Produksi']];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    if (!$lokal && !hash_equals($kodePasang, (string) ($_POST['kode_pasang'] ?? ''))) {
        $errors[] = 'Kode pasang salah.';
    }
    foreach ($isi as $role => &$a) {
        $a = [strtolower(trim((string) ($_POST["user_$role"] ?? ''))), trim((string) ($_POST["nama_$role"] ?? '')) ?: $a[1]];
        $sandi = (string) ($_POST["sandi_$role"] ?? '');
        $ulang = (string) ($_POST["ulang_$role"] ?? '');
        if (!preg_match('/^[a-z0-9_.]{3,50}$/', $a[0])) $errors[] = "Username $role 3–50 karakter: huruf kecil, angka, titik, atau garis bawah.";
        if (mb_strlen($a[1]) > 100) $errors[] = "Nama $role maksimal 100 karakter.";
        if (strlen($sandi) < 8) $errors[] = "Password $role minimal 8 karakter.";
        elseif ($sandi !== $ulang) $errors[] = "Ulangan password $role tidak sama.";
        $a[2] = $sandi;
    }
    unset($a);
    if ($isi['admin'][0] === $isi['staff'][0]) $errors[] = 'Username admin dan staff harus berbeda.';
    if (!$errors) {
        $pdo->beginTransaction();
        $s = $pdo->prepare('INSERT INTO users (nama, username, password, role) VALUES (?, ?, ?, ?)');
        foreach ($isi as $role => [$user, $nama, $sandi]) {
            $s->execute([$nama, $user, password_hash($sandi, PASSWORD_DEFAULT), $role]);
        }
        $pdo->commit();
        redirect(BASE_URL . '/login', 'success', 'Akun dibuat. Silakan login.');
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Buat Akun Pertama — <?= e(TOKO_NAMA) ?></title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://fonts.googleapis.com/css2?family=Sora:wght@400;600;700&family=Inter:wght@400;500&display=swap" rel="stylesheet">
  <link rel="icon" href="<?= BASE_URL ?>/assets/images/favicon-32x32.png">
  <style>
    body { font-family: 'Inter', sans-serif; background: #f0f5ff; }
    h1, legend { font-family: 'Sora', sans-serif; }
    .kartu { max-width: 560px; margin: 40px auto; background: #fff; border-radius: 16px; box-shadow: 0 8px 30px rgba(30,58,138,.12); overflow: hidden; }
    .kepala { background: #1e3a8a; color: #fff; padding: 24px 28px; }
    .kepala p { color: #bfdbfe; margin: 0; }
    fieldset { border: 1px solid #dbeafe; border-radius: 12px; padding: 12px 16px 4px; margin-bottom: 16px; }
    legend { font-size: 1rem; font-weight: 600; color: #1e40af; float: none; width: auto; padding: 0 6px; }
    .btn-primary { background: #2563eb; border-color: #2563eb; }
  </style>
</head>
<body>
<div class="kartu">
  <div class="kepala">
    <h1 class="h4 mb-1">Buat Akun Pertama</h1>
    <p>Sistem belum punya akun. Buat satu akun admin dan satu akun staff produksi.</p>
  </div>
  <form method="post" class="p-4" action="<?= BASE_URL ?>/pasang">
    <?= csrfField() ?>
    <?php if ($errors): ?>
      <div class="alert alert-danger" role="alert"><?php foreach ($errors as $p): ?><div><?= e($p) ?></div><?php endforeach ?></div>
    <?php endif ?>
    <?php if (!$lokal): ?>
      <div class="mb-3">
        <label class="form-label fw-semibold" for="kode">Kode pasang (KONVEKSI_KODE_PASANG di pengaturan server)</label>
        <input class="form-control" type="password" id="kode" name="kode_pasang" required autocomplete="off">
      </div>
    <?php endif ?>
    <?php foreach (['admin' => 'Admin', 'staff' => 'Staff produksi'] as $role => $judul): ?>
      <fieldset>
        <legend><?= $judul ?></legend>
        <div class="row g-2">
          <div class="col-sm-6 mb-2"><label class="form-label">Username</label><input class="form-control" name="user_<?= $role ?>" required value="<?= e($isi[$role][0]) ?>"></div>
          <div class="col-sm-6 mb-2"><label class="form-label">Nama</label><input class="form-control" name="nama_<?= $role ?>" maxlength="100" value="<?= e($isi[$role][1]) ?>"></div>
          <div class="col-sm-6 mb-2"><label class="form-label">Password (min. 8)</label><input class="form-control" type="password" name="sandi_<?= $role ?>" minlength="8" required autocomplete="new-password"></div>
          <div class="col-sm-6 mb-2"><label class="form-label">Ulangi password</label><input class="form-control" type="password" name="ulang_<?= $role ?>" minlength="8" required autocomplete="new-password"></div>
        </div>
      </fieldset>
    <?php endforeach ?>
    <button class="btn btn-primary w-100 py-2">Buat Akun</button>
  </form>
</div>
</body>
</html>
