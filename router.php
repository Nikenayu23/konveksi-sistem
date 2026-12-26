<?php
// Pintu masuk semua permintaan (Apache lewat .htaccess, atau server bawaan PHP).
$folder = '/' . basename(__DIR__);
$path = rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/');
$base = ($path === $folder || strpos($path, $folder . '/') === 0) ? $folder : '';
define('BASE', $base);
$rute = trim(substr($path, strlen($base)), '/');

// Berkas statis: hanya CSS, huruf, dan gambar unggahan.
if (preg_match('~^(assets/(style\.css|fonts/[a-z]+\.woff2)|uploads/[a-f0-9]+\.(png|jpg|webp))$~', $rute) && is_file(__DIR__ . '/' . $rute)) {
    return false;
}
if ($rute === 'cek') { require __DIR__ . '/api/cek.php'; return; }
require __DIR__ . '/includes/bootstrap.php';
// Di Vercel, gambar desain disimpan di database dan dikirim lewat PHP.
if (AWAN && preg_match('~^uploads/([a-f0-9]{32}\.(png|jpg|webp))$~', $rute, $m)) {
    wajibLogin();
    kirimBerkas($m[1]);
}

$rute = preg_replace('~\.php$~', '', $rute);
$daftar = [
    '' => 'pages/dashboard.php', 'login' => 'login.php', 'pasang' => 'pages/pasang.php', 'logout' => 'logout.php',
    'pelanggan' => 'pages/customers.php', 'pelanggan/form' => 'pages/customer_form.php', 'pelanggan/detail' => 'pages/customer_detail.php',
    'pesanan' => 'pages/orders.php', 'pesanan/form' => 'pages/order_form.php', 'pesanan/detail' => 'pages/order_detail.php',
    'produksi' => 'pages/produksi.php', 'produksi/detail' => 'pages/produksi_detail.php',
    'kas' => 'pages/kas.php', 'kas/form' => 'pages/kas_form.php', 'track' => 'pages/track.php',
    'api/customer' => 'api/customer.php', 'api/order' => 'api/order.php',
    'api/produksi' => 'api/produksi.php', 'api/kas' => 'api/kas.php',
];
if (!isset($daftar[$rute])) {
    halamanGalat(404, 'Halaman tidak ditemukan.');
}
require __DIR__ . '/' . $daftar[$rute];
