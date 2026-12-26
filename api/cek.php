<?php
// Diagnosis sementara untuk hosting. Tidak menampilkan nilai rahasia. Hapus setelah web berjalan.
header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');
$v = ['KONVEKSI_DB_HOST', 'KONVEKSI_DB_PORT', 'KONVEKSI_DB_NAME', 'KONVEKSI_DB_USER', 'KONVEKSI_DB_PASS', 'KONVEKSI_DB_SSL', 'KONVEKSI_KODE_PASANG'];
echo "PHP " . PHP_VERSION . " | pdo_mysql: " . (extension_loaded('pdo_mysql') ? 'ada' : 'TIDAK ADA') . " | VERCEL: " . (getenv('VERCEL') !== false ? 'ya' : 'tidak') . "\n\n";
foreach ($v as $k) {
    $x = getenv($k);
    $tampil = in_array($k, ['KONVEKSI_DB_PASS', 'KONVEKSI_KODE_PASANG'], true) ? ($x === false ? '' : '(terisi, ' . strlen($x) . ' karakter)') : $x;
    echo str_pad($k, 22) . ': ' . ($x === false || $x === '' ? 'BELUM DIISI' : $tampil) . (preg_match('/^\s|\s$/', (string) $x) ? '  <- ada spasi di awal/akhir!' : '') . "\n";
}
$ca = '';
foreach (['/etc/pki/tls/certs/ca-bundle.crt', '/etc/ssl/certs/ca-certificates.crt', '/etc/ssl/cert.pem'] as $f) if (is_file($f)) { $ca = $f; break; }
echo "\nSertifikat CA: " . ($ca ?: 'TIDAK DITEMUKAN') . "\n";
try {
    $c = require __DIR__ . '/../config/database.php';
    $o = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 8];
    if ($c['ssl'] && $ca) $o[PDO::MYSQL_ATTR_SSL_CA] = $ca;
    $pdo = new PDO("mysql:host={$c['host']};port={$c['port']};charset=utf8mb4", $c['user'], $c['pass'], $o);
    echo "Koneksi database: BERHASIL (" . $pdo->query('SELECT VERSION()')->fetchColumn() . ")\n";
} catch (Throwable $e) {
    echo "Koneksi database: GAGAL\nPesan: " . str_replace((string) getenv('KONVEKSI_DB_PASS') ?: "\0", '***', $e->getMessage()) . "\n";
}
