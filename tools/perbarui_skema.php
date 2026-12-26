<?php
// ============================================================
//  tools/perbarui_skema.php — Samakan struktur basis data lokal
//  dengan database/konveksi_db.sql. HANYA menambah tabel dan kolom
//  yang belum ada; tidak menghapus atau mengubah data.
//  Hanya dapat dibuka dari komputer sendiri (localhost), bukan di hosting.
//  Buka: http://localhost/konveksi-sistem/tools/perbarui-skema
// ============================================================
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
if (AWAN || !in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)) {
    http_response_code(403);
    exit('Alat ini hanya dapat dipakai dari komputer yang menjalankan XAMPP.');
}
startSession();
$pdo = getDB();
$tmp = DB_NAME . '_skema_tmp';

/** Bandingkan basis data aktif dengan skema terbaru (dibuat di basis data sementara). */
function bandingkan(PDO $pdo, string $tmp): array {
    $pdo->exec("DROP DATABASE IF EXISTS `$tmp`");
    $pdo->exec("CREATE DATABASE `$tmp` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $pdo->exec("USE `$tmp`");
    $sql = preg_replace('/^\s*--.*$/m', '', file_get_contents(__DIR__ . '/../database/konveksi_db.sql'));
    foreach (preg_split('/;\s*\n/', $sql) as $q) if (trim($q) !== '') $pdo->exec($q);
    $pdo->exec('USE `' . DB_NAME . '`');
    $kol = function (string $db) use ($pdo) {
        $s = $pdo->prepare('SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? ORDER BY TABLE_NAME, ORDINAL_POSITION');
        $s->execute([$db]);
        $h = [];
        foreach ($s->fetchAll() as $r) $h[$r['TABLE_NAME']][] = $r['COLUMN_NAME'];
        return $h;
    };
    $baru = $kol($tmp); $lama = $kol(DB_NAME);
    $tabel = []; $kolom = [];
    foreach ($baru as $t => $cols) {
        if (!isset($lama[$t])) { $tabel[] = $t; continue; }
        $create = $pdo->query("SHOW CREATE TABLE `$tmp`.`$t`")->fetch()['Create Table'];
        $sebelum = null;
        foreach ($cols as $c) {
            if (!in_array($c, $lama[$t], true) && preg_match('/^\s*`' . preg_quote($c, '/') . '`\s+(.+?),?$/m', $create, $m)) {
                $kolom[] = [$t, $c, rtrim($m[1], ','), $sebelum];
            }
            $sebelum = $c;
        }
    }
    return [$tabel, $kolom];
}

$pesan = ''; $galat = '';
try {
    [$tabel, $kolom] = bandingkan($pdo, $tmp);
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        verifyCsrf();
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach ($tabel as $t) {
            $create = $pdo->query("SHOW CREATE TABLE `$tmp`.`$t`")->fetch()['Create Table'];
            $pdo->exec($create);
        }
        foreach ($kolom as [$t, $c, $def, $sebelum]) {
            $pdo->exec("ALTER TABLE `$t` ADD COLUMN `$c` $def" . ($sebelum ? " AFTER `$sebelum`" : ' FIRST'));
        }
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
        $pesan = 'Selesai: ' . count($tabel) . ' tabel dan ' . count($kolom) . ' kolom ditambahkan.';
        [$tabel, $kolom] = bandingkan($pdo, $tmp);
    }
} catch (Throwable $e) {
    $galat = $e->getMessage();
}
try { $pdo->exec("DROP DATABASE IF EXISTS `$tmp`"); } catch (Throwable $e) {}
?>
<!DOCTYPE html>
<html lang="id"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Perbarui Skema Basis Data</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<style>body{background:#f0f5ff}.kartu{max-width:720px;margin:40px auto;background:#fff;border-radius:16px;box-shadow:0 8px 30px rgba(30,58,138,.12);overflow:hidden}.kepala{background:#1e3a8a;color:#fff;padding:20px 24px}</style>
</head><body><div class="kartu"><div class="kepala"><h1 class="h4 mb-1">Perbarui Skema Basis Data</h1><div style="color:#bfdbfe">Basis data: <?= e(DB_NAME) ?> — hanya menambah, tidak menghapus data</div></div>
<div class="p-4">
<?php if ($pesan): ?><div class="alert alert-success"><?= e($pesan) ?></div><?php endif ?>
<?php if ($galat): ?><div class="alert alert-danger">Gagal: <?= e($galat) ?></div><?php endif ?>
<?php if (!$galat && !$tabel && !$kolom): ?>
  <div class="alert alert-success mb-0">Struktur basis data sudah sama dengan skema terbaru. Tidak ada yang perlu ditambahkan.</div>
<?php elseif (!$galat): ?>
  <p>Yang belum ada di basis data lokal:</p>
  <ul>
    <?php foreach ($tabel as $t): ?><li>Tabel <b><?= e($t) ?></b></li><?php endforeach ?>
    <?php foreach ($kolom as [$t, $c, $def]): ?><li>Kolom <b><?= e($t) ?>.<?= e($c) ?></b> <span class="text-muted small"><?= e($def) ?></span></li><?php endforeach ?>
  </ul>
  <form method="post" action="<?= BASE_URL ?>/tools/perbarui-skema"><?= csrfField() ?><button class="btn btn-primary w-100 py-2">Tambahkan yang kurang</button></form>
<?php endif ?>
<a class="d-block text-center mt-3" href="<?= BASE_URL ?>/">Kembali ke aplikasi</a>
</div></div></body></html>
