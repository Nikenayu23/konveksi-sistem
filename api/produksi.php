<?php
// api/produksi.php — Update status tahapan produksi (admin & staff produksi)
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
requireLogin();

header('Content-Type: application/json');

// Admin dan staff boleh memanggil endpoint ini; role lain ditolak.
if (!isAdmin() && !isStaff()) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'msg' => 'Akses ditolak']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'msg' => 'Method not allowed']);
    exit;
}

startSession();
$token = $_POST['csrf_token'] ?? '';
if (empty($token) || !hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'msg' => 'Invalid CSRF token']);
    exit;
}

try {
    $action = $_POST['action'] ?? '';
    $pdo    = getDB();

    // ── UPDATE STATUS TAHAP ──────────────────────────────────────
    if ($action === 'update_tahap') {
        $orderId = (int)($_POST['order_id'] ?? 0);
        $tahap   = trim($_POST['tahap'] ?? '');
        $status  = trim($_POST['status'] ?? '');
        $catatan = trim($_POST['catatan'] ?? '');

        // Kolom pengiriman (hanya untuk tahap 'pengiriman')
        $nama_ekspedisi = trim($_POST['nama_ekspedisi'] ?? '');
        $kode_resi      = trim($_POST['kode_resi'] ?? '');
        $password_resi  = trim($_POST['password_resi'] ?? '');

        $tahapValid  = ['potong', 'jahit', 'sablon', 'bordir', 'finishing', 'qc', 'packing', 'pengiriman'];
        $statusValid = ['belum', 'proses', 'selesai'];

        if (!$orderId) {
            throw new Exception('Order ID tidak valid');
        }

        if (!in_array($tahap, $tahapValid)) {
            throw new Exception('Tahap tidak valid: ' . $tahap);
        }

        if (!in_array($status, $statusValid)) {
            throw new Exception('Status tidak valid: ' . $status);
        }

        // Check order exists
        $cekOrder = $pdo->prepare("SELECT id, has_sablon, status FROM orders WHERE id=?");
        $cekOrder->execute([$orderId]);
        $dataOrder = $cekOrder->fetch();
        if (!$dataOrder) {
            throw new Exception('Order tidak ditemukan');
        }
        if ($dataOrder['status'] === 'batal') {
            throw new Exception('Order sudah dibatalkan');
        }
        // Tahap sablon hanya untuk kaos (has_sablon = 1), bordir untuk selainnya
        if (($tahap === 'sablon' && !$dataOrder['has_sablon']) || ($tahap === 'bordir' && $dataOrder['has_sablon'])) {
            throw new Exception('Tahap ' . $tahap . ' tidak berlaku untuk jenis produk order ini');
        }

        if (isAdmin()) {
            // Admin boleh mengisi/mengubah password_resi.
            $stmt = $pdo->prepare("
                INSERT INTO order_produksi (order_id, tahap, status, catatan, nama_ekspedisi, kode_resi, password_resi, updated_by, updated_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())
                ON DUPLICATE KEY UPDATE
                    status            = VALUES(status),
                    catatan           = VALUES(catatan),
                    nama_ekspedisi    = VALUES(nama_ekspedisi),
                    kode_resi         = VALUES(kode_resi),
                    password_resi     = VALUES(password_resi),
                    updated_by        = VALUES(updated_by),
                    updated_at        = NOW()
            ");

            $result = $stmt->execute([
                $orderId,
                $tahap,
                $status,
                !empty($catatan) ? $catatan : null,
                !empty($nama_ekspedisi) ? $nama_ekspedisi : null,
                !empty($kode_resi) ? $kode_resi : null,
                !empty($password_resi) ? $password_resi : null,
                $_SESSION['user_id'] ?? null
            ]);
        } else {
            // Staff: kolom password_resi TIDAK PERNAH disentuh — apa pun yang
            // dikirim di request diabaikan sepenuhnya, dan nilai yang sudah
            // tersimpan tetap dipertahankan (tidak ikut ditimpa/di-reset).
            $stmt = $pdo->prepare("
                INSERT INTO order_produksi (order_id, tahap, status, catatan, nama_ekspedisi, kode_resi, updated_by, updated_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
                ON DUPLICATE KEY UPDATE
                    status            = VALUES(status),
                    catatan           = VALUES(catatan),
                    nama_ekspedisi    = VALUES(nama_ekspedisi),
                    kode_resi         = VALUES(kode_resi),
                    updated_by        = VALUES(updated_by),
                    updated_at        = NOW()
            ");

            $result = $stmt->execute([
                $orderId,
                $tahap,
                $status,
                !empty($catatan) ? $catatan : null,
                !empty($nama_ekspedisi) ? $nama_ekspedisi : null,
                !empty($kode_resi) ? $kode_resi : null,
                $_SESSION['user_id'] ?? null
            ]);
        }

        if (!$result) {
            throw new Exception('Gagal update tahap produksi');
        }

        // Cek apakah semua tahap selesai → auto update status order
        // Status order mengikuti tahap: semua selesai → selesai, ada yang berjalan → proses
        sinkronStatusProduksi($pdo, $orderId);

        echo json_encode(['ok' => true, 'msg' => 'Tahap berhasil diperbarui']);
        exit;
    }

    // ── TOGGLE JENIS PRODUK (Kaos/Sablon ↔ Kemeja/Bordir) — ADMIN ONLY ─
    if ($action === 'toggle_sablon') {
        if (!isAdmin()) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'msg' => 'Akses hanya untuk admin']);
            exit;
        }

        $orderId   = (int)($_POST['order_id'] ?? 0);
        $hasSablon = (int)($_POST['has_sablon'] ?? 0);

        if (!$orderId) {
            throw new Exception('Order tidak ditemukan');
        }

        if (!in_array($hasSablon, [0, 1])) {
            throw new Exception('Value has_sablon tidak valid');
        }

        // Update flag di tabel orders
        $stmt = $pdo->prepare("UPDATE orders SET has_sablon=? WHERE id=?");
        if (!$stmt->execute([$hasSablon, $orderId])) {
            throw new Exception('Gagal update jenis produk');
        }

        if ($hasSablon) {
            // Kaos: hapus bordir, tambah sablon
            $pdo->prepare("DELETE FROM order_produksi WHERE order_id=? AND tahap='bordir'")->execute([$orderId]);
            $pdo->prepare("INSERT IGNORE INTO order_produksi (order_id, tahap, status) VALUES (?, 'sablon', 'belum')")
                ->execute([$orderId]);
        } else {
            // Kemeja/Jaket/Jas: hapus sablon, tambah bordir
            $pdo->prepare("DELETE FROM order_produksi WHERE order_id=? AND tahap='sablon'")->execute([$orderId]);
            $pdo->prepare("INSERT IGNORE INTO order_produksi (order_id, tahap, status) VALUES (?, 'bordir', 'belum')")
                ->execute([$orderId]);
        }

        sinkronStatusProduksi($pdo, $orderId);
        echo json_encode(['ok' => true, 'msg' => 'Jenis produk berhasil diubah']);
        exit;
    }

    throw new Exception('Action tidak dikenali');

} catch (PDOException $e) {
    error_log('API produksi gagal: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['ok' => false, 'msg' => 'Terjadi kesalahan basis data. Coba lagi.']);
    exit;
} catch (Exception $e) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
    exit;
}