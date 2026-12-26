<?php
// api/reseller.php — Handler CRUD Reseller
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';

requireLogin();
requireAdmin();
verifyCsrf();

$pdo    = getDB();
$action = $_POST['action'] ?? '';

switch ($action) {

    // ── CREATE ──────────────────────────────────────────────
    case 'create':
        $nama      = trim($_POST['nama']      ?? '');
        $telepon   = trim($_POST['telepon']   ?? '');
        $pic_nama  = trim($_POST['pic_nama']  ?? '');
        $catatan   = trim($_POST['catatan']   ?? '');
        $back      = trim($_POST['back']      ?? '');

        if (!$nama) {
            redirectWithMsg('error', 'Nama reseller wajib diisi.', BASE_URL . '/resellers/create');
        }
        if (!$pic_nama) {
            redirectWithMsg('error', 'PIC (penanggung jawab) wajib diisi.', BASE_URL . '/resellers/create');
        }

        $stmt = $pdo->prepare("
            INSERT INTO resellers (nama, telepon, pic_nama, catatan, created_at)
            VALUES (?, ?, ?, ?, NOW())
        ");
        $stmt->execute([$nama, $telepon ?: null, $pic_nama, $catatan ?: null]);
        $newId = $pdo->lastInsertId();

        // Jika dipanggil dari halaman order, kembali ke sana
        if ($back === 'order') {
            redirectWithMsg('success', "Reseller \"$nama\" berhasil ditambahkan.", BASE_URL . '/orders/create');
        }

        redirectWithMsg('success', "Reseller \"$nama\" berhasil ditambahkan.", BASE_URL . '/resellers');
        break;

    // ── UPDATE ──────────────────────────────────────────────
    case 'update':
        $id       = (int)($_POST['id']       ?? 0);
        $nama     = trim($_POST['nama']      ?? '');
        $telepon  = trim($_POST['telepon']   ?? '');
        $pic_nama = trim($_POST['pic_nama']  ?? '');
        $catatan  = trim($_POST['catatan']   ?? '');

        if (!$id || !$nama) {
            redirectWithMsg('error', 'Data tidak valid.', BASE_URL . '/resellers');
        }
        if (!$pic_nama) {
            redirectWithMsg('error', 'PIC (penanggung jawab) wajib diisi.', BASE_URL . '/resellers/edit?id=' . $id);
        }

        // Pastikan reseller ada
        $cekReseller = $pdo->prepare("SELECT id FROM resellers WHERE id = ?");
        $cekReseller->execute([$id]);
        if (!$cekReseller->fetch()) {
            redirectWithMsg('error', 'Reseller tidak ditemukan.', BASE_URL . '/resellers');
        }

        $stmt = $pdo->prepare("
            UPDATE resellers
            SET nama = ?, telepon = ?, pic_nama = ?, catatan = ?, updated_at = NOW()
            WHERE id = ?
        ");
        $stmt->execute([$nama, $telepon ?: null, $pic_nama, $catatan ?: null, $id]);

        redirectWithMsg('success', 'Data reseller berhasil diperbarui.', BASE_URL . '/resellers/view?id=' . $id);
        break;

    // ── DELETE ──────────────────────────────────────────────
    case 'delete':
        $id = (int)($_POST['id'] ?? 0);

        if (!$id) {
            redirectWithMsg('error', 'ID tidak valid.', BASE_URL . '/resellers');
        }

        // Pastikan reseller ada
        $cekReseller = $pdo->prepare("SELECT nama FROM resellers WHERE id = ?");
        $cekReseller->execute([$id]);
        $reseller = $cekReseller->fetch(PDO::FETCH_ASSOC);
        if (!$reseller) {
            redirectWithMsg('error', 'Reseller tidak ditemukan.', BASE_URL . '/resellers');
        }

        // Cek apakah ada order aktif yang terhubung ke reseller ini
        $cekOrder = $pdo->prepare("
            SELECT COUNT(*) FROM orders
            WHERE reseller_id = ? AND status IN ('pending', 'proses')
        ");
        $cekOrder->execute([$id]);
        if ((int)$cekOrder->fetchColumn() > 0) {
            redirectWithMsg(
                'error',
                'Reseller tidak bisa dihapus karena masih memiliki order aktif (pending/proses).',
                BASE_URL . '/resellers'
            );
        }

        // Lepas relasi order yang sudah selesai/batal (set NULL via FK ON DELETE SET NULL)
        // lalu hapus reseller
        $pdo->prepare("DELETE FROM resellers WHERE id = ?")->execute([$id]);

        redirectWithMsg('success', "Reseller \"{$reseller['nama']}\" berhasil dihapus.", BASE_URL . '/resellers');
        break;

    // ── DEFAULT ─────────────────────────────────────────────
    default:
        redirectWithMsg('error', 'Aksi tidak dikenali.', BASE_URL . '/resellers');
}
