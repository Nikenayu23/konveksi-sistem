<?php
// Menyiapkan dan menjalankan aplikasi dengan satu perintah: php jalankan.php
if (PHP_SAPI !== 'cli') exit;
chdir(__DIR__);
$henti = function (string $p) { fwrite(STDERR, "\n$p\n"); exit(1); };
if (PHP_VERSION_ID < 80000) $henti('Perlu PHP 8.0 atau lebih baru. Versi sekarang: ' . PHP_VERSION);
foreach (['pdo_mysql', 'mbstring', 'fileinfo'] as $x) if (!extension_loaded($x)) $henti("Ekstensi PHP $x belum aktif.");

$otomatis = in_array('--otomatis', $argv, true);
$c = require 'config/database.php';
$opsi = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION];
try {
    $pdo = new PDO("mysql:host={$c['host']};port={$c['port']};charset=utf8mb4", $c['user'], $c['pass'], $opsi);
} catch (PDOException $x) {
    $henti($x->getCode() === 1045
        ? "User atau kata sandi basis data salah. Salin config/local.example.php menjadi config/local.php, lalu isi yang benar."
        : "Basis data belum menyala. Buka XAMPP, jalankan MySQL, lalu coba lagi.\n(" . $x->getMessage() . ')');
}
if (!preg_match('/^\w+$/', $c['name'])) $henti('Nama basis data hanya boleh huruf, angka, dan garis bawah.');
$pdo->exec("CREATE DATABASE IF NOT EXISTS `{$c['name']}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$pdo = new PDO("mysql:host={$c['host']};port={$c['port']};dbname={$c['name']};charset=utf8mb4", $c['user'], $c['pass'], $opsi);
$tabel = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
$impor = function (string $f) use ($pdo) { $s = $pdo->query(file_get_contents("database/$f")); while ($s->nextRowset()); };
if (!$tabel) {
    $impor('konveksi_db.sql');
    echo "Basis data {$c['name']} dibuat.\n";
    if (!$otomatis) echo 'Isi dengan data contoh? [Y/n] ';
    if ($otomatis || strtolower(trim((string) fgets(STDIN))) !== 'n') { $impor('data_contoh.sql'); echo "Data contoh dimasukkan.\n"; }
} elseif (array_diff(['users', 'customers', 'orders', 'order_sizes', 'order_stages', 'kas'], $tabel)) {
    $henti("Basis data {$c['name']} sudah ada tetapi isinya bukan dari aplikasi ini. Tidak ada yang diubah.\nPakai nama lain pada config/local.php.");
}
if ($otomatis && !$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn()) echo "\nBelum ada akun. Buat akun admin dan staff di peramban yang terbuka.\n";
foreach ($otomatis ? [] : ['admin' => 'Admin Konveksi', 'staff' => 'Staf Produksi'] as $r => $n) {
    while (!$pdo->query("SELECT COUNT(*) FROM users WHERE role = '$r'")->fetchColumn()) {
        if (feof(STDIN)) $henti('Akun belum dibuat.');
        echo "\nBuat akun $r (nama pengguna: $r).\n";
        proc_close(proc_open([PHP_BINARY, 'database/buat_akun.php', $r, $r, $n], [STDIN, STDOUT, STDERR], $_));
    }
}
for ($port = 8000; $port < 8020 && ($f = @fsockopen('localhost', $port, $a, $b, 1)); $port++) fclose($f);
$alamat = "http://localhost:$port/" . rawurlencode(basename(__DIR__)) . '/';
echo "\nAplikasi berjalan di $alamat\nTekan Ctrl+C untuk berhenti.\n\n";
if (!in_array('--tanpa-peramban', $argv, true)) {
    if (PHP_OS_FAMILY === 'Darwin') exec('(sleep 1; open ' . escapeshellarg($alamat) . ') > /dev/null 2>&1 &');
    elseif (PHP_OS_FAMILY === 'Windows') pclose(popen('start "" "' . $alamat . '"', 'r'));
    else exec('(sleep 1; xdg-open ' . escapeshellarg($alamat) . ') > /dev/null 2>&1 &');
}
exit(proc_close(proc_open([PHP_BINARY, '-S', "localhost:$port", basename(__DIR__) . '/router.php'], [STDIN, STDOUT, STDERR], $_, dirname(__DIR__))));
