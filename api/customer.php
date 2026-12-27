<?php
// api/customer.php — Handler CRUD pelanggan
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
requireLogin();
requireAdmin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect(BASE_URL . '/customers');
}
verifyCsrf();

$pdo = getDB();
pastikanSkema();   // memastikan kolom baru (mis. customers.catatan) sudah ada

$action = $_POST['action'] ?? '';

/** Ambil dan rapikan isian form pelanggan. */
function isianPelanggan(): array {
    return [
        'nama'    => mb_substr(trim($_POST['nama'] ?? ''), 0, 150),
        'telp'    => mb_substr(trim($_POST['telp'] ?? ''), 0, 20),
        'alamat'  => trim($_POST['alamat'] ?? ''),
        'catatan' => trim($_POST['catatan'] ?? ''),
    ];
}

switch ($action) {

    // ── CREATE ──────────────────────────────────────────────
    case 'create':
        $d    = isianPelanggan();
        $back = trim($_POST['back'] ?? '');

        if ($d['nama'] === '') {
            redirectWithMsg('error', 'Nama pelanggan wajib diisi.', BASE_URL . '/customers/create' . ($back === 'order' ? '?back=order' : ''));
        }

        $pdo->prepare("INSERT INTO customers (nama, telepon, alamat, catatan, created_at) VALUES (?, ?, ?, ?, NOW())")
            ->execute([$d['nama'], $d['telp'] ?: null, $d['alamat'] ?: null, $d['catatan'] ?: null]);
        $newId = (int) $pdo->lastInsertId();

        if ($back === 'order') {
            redirectWithMsg('success', "Pelanggan \"{$d['nama']}\" berhasil ditambahkan.", BASE_URL . '/orders/create?customer_id=' . $newId);
        }
        redirectWithMsg('success', "Pelanggan \"{$d['nama']}\" berhasil ditambahkan.", BASE_URL . '/customers/view?id=' . $newId);

    // ── UPDATE ──────────────────────────────────────────────
    case 'update':
        $id = (int) ($_POST['id'] ?? 0);
        $d  = isianPelanggan();

        $cek = $pdo->prepare('SELECT id FROM customers WHERE id = ?');
        $cek->execute([$id]);
        if (!$id || !$cek->fetch()) {
            redirectWithMsg('error', 'Pelanggan tidak ditemukan.', BASE_URL . '/customers');
        }
        if ($d['nama'] === '') {
            redirectWithMsg('error', 'Nama pelanggan wajib diisi.', BASE_URL . '/customers/edit?id=' . $id);
        }

        $pdo->prepare("UPDATE customers SET nama = ?, telepon = ?, alamat = ?, catatan = ?, updated_at = NOW() WHERE id = ?")
            ->execute([$d['nama'], $d['telp'] ?: null, $d['alamat'] ?: null, $d['catatan'] ?: null, $id]);

        redirectWithMsg('success', 'Data pelanggan berhasil diperbarui.', BASE_URL . '/customers/view?id=' . $id);

    // ── DELETE ──────────────────────────────────────────────
    case 'delete':
        $id = (int) ($_POST['id'] ?? 0);
        if (!$id) {
            redirectWithMsg('error', 'ID tidak valid.', BASE_URL . '/customers');
        }

        // Pelanggan yang sudah punya order tidak dihapus agar riwayat order,
        // invoice, dan laporan keuangan tetap utuh.
        $cek = $pdo->prepare("SELECT COUNT(*) AS semua, SUM(status IN ('pending','proses')) AS aktif FROM orders WHERE customer_id = ?");
        $cek->execute([$id]);
        $jml = $cek->fetch();
        if ((int) $jml['aktif'] > 0) {
            redirectWithMsg('error', 'Pelanggan tidak bisa dihapus karena masih memiliki order aktif.', BASE_URL . '/customers');
        }
        if ((int) $jml['semua'] > 0) {
            redirectWithMsg('error', 'Pelanggan tidak bisa dihapus karena sudah memiliki riwayat order. Hapus ordernya terlebih dahulu bila memang perlu.', BASE_URL . '/customers');
        }

        $pdo->prepare('DELETE FROM customers WHERE id = ?')->execute([$id]);
        redirectWithMsg('success', 'Pelanggan berhasil dihapus.', BASE_URL . '/customers');

    default:
        redirectWithMsg('error', 'Aksi tidak dikenali.', BASE_URL . '/customers');
}
