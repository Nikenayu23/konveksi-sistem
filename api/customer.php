<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);
// api/customer.php — Handler CRUD pelanggan
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
requireLogin();
requireAdmin();
verifyCsrf();

$pdo    = getDB();
$action = $_POST['action'] ?? '';

switch ($action) {

    // ── CREATE ──────────────────────────────────────────────
    // ── CREATE ──────────────────────────────────────────────
case 'create':
    $nama   = trim($_POST['nama']   ?? '');
    $telp   = trim($_POST['telp']   ?? '');
    $alamat = trim($_POST['alamat'] ?? '');
    $back   = trim($_POST['back']   ?? '');

    if (!$nama) {
        redirectWithMsg('error', 'Nama pelanggan wajib diisi.', BASE_URL . '/pages/customers/create.php');
    }

    $stmt = $pdo->prepare("
        INSERT INTO customers (nama, telepon, alamat, created_at)
        VALUES (?, ?, ?, NOW())
    ");
    $stmt->execute([$nama, $telp, $alamat]);
    $newId = $pdo->lastInsertId();

    if ($back === 'order') {
        redirectWithMsg('success', "Pelanggan \"$nama\" berhasil ditambahkan.", BASE_URL . '/pages/orders/create.php');
    }

    redirectWithMsg('success', "Pelanggan \"$nama\" berhasil ditambahkan.", BASE_URL . '/pages/customers/view.php?id=' . $newId);
    break;

// ── UPDATE ──────────────────────────────────────────────
case 'update':
    $id     = (int)($_POST['id'] ?? 0);
    $nama   = trim($_POST['nama']   ?? '');
    $telp   = trim($_POST['telp']   ?? '');
    $alamat = trim($_POST['alamat'] ?? '');

    if (!$id || !$nama) {
        redirectWithMsg('error', 'Data tidak valid.', BASE_URL . '/pages/customers/index.php');
    }

    $stmt = $pdo->prepare("
    UPDATE customers
    SET nama=?, telepon=?, alamat=?
    WHERE id=?
    ");
    $stmt->execute([$nama, $telp, $alamat, $id]);

    redirectWithMsg('success', "Data pelanggan berhasil diperbarui.", BASE_URL . '/pages/customers/view.php?id=' . $id);
    break;

    // ── DELETE ──────────────────────────────────────────────
    case 'delete':
        $id = (int)($_POST['id'] ?? 0);

        if (!$id) {
            redirectWithMsg('error', 'ID tidak valid.', BASE_URL . '/pages/customers/index.php');
        }

        // Cek apakah ada order aktif
        $cekOrder = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE customer_id=? AND status IN ('pending','proses')");
        $cekOrder->execute([$id]);
        if ((int)$cekOrder->fetchColumn() > 0) {
            redirectWithMsg('error', 'Pelanggan tidak bisa dihapus karena masih memiliki order aktif.', BASE_URL . '/pages/customers/index.php');
        }

        $pdo->prepare("DELETE FROM customers WHERE id=?")->execute([$id]);
        redirectWithMsg('success', 'Pelanggan berhasil dihapus.', BASE_URL . '/pages/customers/index.php');
        break;

    default:
        redirectWithMsg('error', 'Aksi tidak dikenali.', BASE_URL . '/pages/customers/index.php');
}