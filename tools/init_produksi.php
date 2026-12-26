<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);
// tools/init_produksi.php
// Jalankan SEKALI via CLI atau browser untuk seed tabel order_produksi
// bagi order-order yang sudah ada sebelum fitur ini ditambahkan.

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
requireLogin();
requireAdmin();

$pdo = getDB();

// Semua tahapan default (tanpa sablon)
// has_sablon = 1 → Kaos      : Potong › Jahit › Sablon  › Finishing › QC › Packing › Pengiriman
// has_sablon = 0 → Kemeja/dst : Potong › Jahit › Bordir  › Finishing › QC › Packing › Pengiriman
$tahapanDefault = ['potong','jahit','bordir','finishing','qc','packing','pengiriman'];
$tahapanKaos    = ['potong','jahit','sablon','finishing','qc','packing','pengiriman'];

// Ambil semua order
$orders = $pdo->query("SELECT id, nama_produk, has_sablon, track_token FROM orders")->fetchAll();

$seeded = 0;
foreach ($orders as $order) {
    // Generate token jika belum ada
    if (empty($order['track_token'])) {
        $token = bin2hex(random_bytes(24));
        $pdo->prepare("UPDATE orders SET track_token=? WHERE id=?")->execute([$token, $order['id']]);
    }

    // Tentukan tahapan
    $tahapan = $order['has_sablon'] ? $tahapanKaos : $tahapanDefault;

    foreach ($tahapan as $tahap) {
        $check = $pdo->prepare("SELECT id FROM order_produksi WHERE order_id=? AND tahap=?");
        $check->execute([$order['id'], $tahap]);
        if (!$check->fetch()) {
            $pdo->prepare("INSERT INTO order_produksi (order_id, tahap, status) VALUES (?,?,?)")
                ->execute([$order['id'], $tahap, 'belum']);
            $seeded++;
        }
    }
}

echo "Selesai! $seeded baris tahapan berhasil di-seed.\n";
echo "Tahapan yang ditambahkan: Potong, Jahit, Sablon/Bordir, Finishing, QC, Packing, Pengiriman\n";