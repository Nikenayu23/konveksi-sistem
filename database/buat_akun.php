<?php
// Membuat akun atau mengganti kata sandi lewat terminal:
//   php database/buat_akun.php NAMA_PENGGUNA admin|staff "Nama Lengkap"
// Kata sandi diketik saat diminta sehingga tidak tersimpan di berkas mana pun.
if (PHP_SAPI !== 'cli') exit;
[, $user, $role, $nama] = $argv + [null, '', '', ''];
if (!preg_match('/^[a-z0-9_.]{3,50}$/', $user) || !in_array($role, ['admin', 'staff'], true)) {
    exit("Pakai: php database/buat_akun.php nama_pengguna admin|staff \"Nama Lengkap\"\n");
}
echo "Kata sandi (minimal 8 karakter): ";
$sembunyi = PHP_OS_FAMILY !== 'Windows' && stream_isatty(STDIN);
if ($sembunyi) shell_exec('stty -echo');
$sandi = rtrim((string) fgets(STDIN), "\r\n");
if ($sembunyi) { shell_exec('stty echo'); echo "\n"; }
if (strlen($sandi) < 8) exit("Kata sandi terlalu pendek.\n");
$c = require __DIR__ . '/../config/database.php';
$pdo = new PDO("mysql:host={$c['host']};port={$c['port']};dbname={$c['name']};charset=utf8mb4", $c['user'], $c['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->prepare('INSERT INTO users (username, nama, password_hash, role) VALUES (?, ?, ?, ?)
  ON DUPLICATE KEY UPDATE nama = VALUES(nama), password_hash = VALUES(password_hash), role = VALUES(role), gagal_login = 0, terkunci_sampai = NULL')
  ->execute([$user, $nama ?: $user, password_hash($sandi, PASSWORD_DEFAULT), $role]);
echo "Akun $user ($role) siap dipakai.\n";
