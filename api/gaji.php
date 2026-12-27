<?php
// api/gaji.php — API Handler Manajemen Gaji (model per-order)
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
requireLogin();

header('Content-Type: application/json');

if (!isAdmin()) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'msg' => 'Akses hanya untuk admin']);
    exit;
}

$pdo    = getDB();
$action = $_POST['action'] ?? '';

// ── CSRF Check ───────────────────────────────────────────────
startSession();
$csrfValid = hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'] ?? '');

if (!$csrfValid) {
    echo json_encode(['ok' => false, 'msg' => 'Token tidak valid']);
    exit;
}

// ════════════════════════════════════════════════════════════
// ACTION: simpan_gaji_order
// Membuat atau mengupdate gaji_order untuk satu order
// ════════════════════════════════════════════════════════════
if ($action === 'simpan_gaji_order') {
    $orderId     = (int)($_POST['order_id'] ?? 0);
    $nama70      = mb_substr(trim($_POST['nama70'] ?? ''), 0, 100);
    $nama30      = mb_substr(trim($_POST['nama30'] ?? ''), 0, 100);
    $markDibayar = ($_POST['mark_dibayar']   ?? '0') === '1';
    $pembagian   = in_array($_POST['pembagian'] ?? '', ['70_30', '50_50'])
                   ? $_POST['pembagian']
                   : '70_30';

    if (!$orderId || !$nama70 || !$nama30) {
        echo json_encode(['ok' => false, 'msg' => 'Data tidak lengkap']);
        exit;
    }

    // Pastikan order valid & lunas
    $stmtOrder = $pdo->prepare("SELECT id FROM orders WHERE id = ? AND payment_status = 'lunas'");
    $stmtOrder->execute([$orderId]);
    if (!$stmtOrder->fetch()) {
        echo json_encode(['ok' => false, 'msg' => 'Order tidak ditemukan atau belum lunas']);
        exit;
    }

    // Cek apakah gaji_order sudah ada untuk order ini
    $stmtCek = $pdo->prepare("SELECT id, status FROM gaji_order WHERE order_id = ?");
    $stmtCek->execute([$orderId]);
    $existing = $stmtCek->fetch();

    if ($existing) {
        // Jika sudah dibayar, status tidak bisa balik ke draft
        $statusBaru = ($existing['status'] === 'dibayar')
                      ? 'dibayar'
                      : ($markDibayar ? 'dibayar' : 'draft');
        $tglDibayar = ($existing['status'] === 'dibayar')
                      ? null
                      : ($markDibayar ? date('Y-m-d') : null);

        $pdo->prepare("
            UPDATE gaji_order
            SET penerima_70_nama = ?,
                penerima_30_nama = ?,
                pembagian        = ?,
                status           = ?,
                tgl_dibayar      = COALESCE(tgl_dibayar, ?)
            WHERE id = ?
        ")->execute([
            $nama70, $nama30, $pembagian,
            $statusBaru, $tglDibayar,
            $existing['id']
        ]);

    } else {
        $statusBaru = $markDibayar ? 'dibayar' : 'draft';
        $tglDibayar = $markDibayar ? date('Y-m-d') : null;

        $pdo->prepare("
            INSERT INTO gaji_order
                (order_id, penerima_70_nama, penerima_30_nama, pembagian,
                 total_beban, status, tgl_dibayar, created_by)
            VALUES (?, ?, ?, ?, 0, ?, ?, ?)
        ")->execute([
            $orderId, $nama70, $nama30, $pembagian,
            $statusBaru, $tglDibayar,
            $_SESSION['user_id'] ?? null
        ]);
    }

    echo json_encode(['ok' => true, 'msg' => 'Pembagian gaji berhasil disimpan']);
    exit;
}


// ════════════════════════════════════════════════════════════
// ACTION: tambah_beban_order
// Menambahkan beban pengeluaran ke gaji_order
// ════════════════════════════════════════════════════════════
if ($action === 'tambah_beban_order') {
    $orderId    = (int)($_POST['order_id']    ?? 0);
    $namaBeban  = trim($_POST['nama_beban']   ?? '');
    $jumlah     = angkaRupiah($_POST['jumlah'] ?? 0);
    $keterangan = trim($_POST['keterangan']   ?? '');

    if (!$orderId || !$namaBeban || $jumlah <= 0) {
        echo json_encode(['ok' => false, 'msg' => 'Data tidak lengkap']);
        exit;
    }

    // Pastikan order valid & lunas
    $stmtOrder = $pdo->prepare("SELECT id FROM orders WHERE id = ? AND payment_status = 'lunas'");
    $stmtOrder->execute([$orderId]);
    if (!$stmtOrder->fetch()) {
        echo json_encode(['ok' => false, 'msg' => 'Order tidak ditemukan atau belum lunas']);
        exit;
    }

    // Auto-buat gaji_order jika belum ada
    $stmtCek = $pdo->prepare("SELECT id, status FROM gaji_order WHERE order_id = ?");
    $stmtCek->execute([$orderId]);
    $gajiOrder = $stmtCek->fetch();

    if (!$gajiOrder) {
        $pdo->prepare("
            INSERT INTO gaji_order
                (order_id, penerima_70_nama, penerima_30_nama, pembagian,
                 total_beban, status, created_by)
            VALUES (?, '', '', '70_30', 0, 'draft', ?)
        ")->execute([$orderId, $_SESSION['user_id'] ?? null]);
        $gajiOrderId = $pdo->lastInsertId();
    } else {
        if ($gajiOrder['status'] === 'dibayar') {
            echo json_encode(['ok' => false, 'msg' => 'Tidak bisa menambah beban, gaji sudah dibayar']);
            exit;
        }
        $gajiOrderId = $gajiOrder['id'];
    }

    // Simpan beban
    $pdo->prepare("
        INSERT INTO gaji_order_beban (gaji_order_id, nama_beban, jumlah, keterangan, created_by)
        VALUES (?, ?, ?, ?, ?)
    ")->execute([
        $gajiOrderId, $namaBeban, $jumlah,
        $keterangan ?: null,
        $_SESSION['user_id'] ?? null
    ]);

    // Update total_beban di gaji_order
    $pdo->prepare("
        UPDATE gaji_order
        SET total_beban = (
            SELECT COALESCE(SUM(jumlah), 0)
            FROM gaji_order_beban
            WHERE gaji_order_id = ?
        )
        WHERE id = ?
    ")->execute([$gajiOrderId, $gajiOrderId]);

    echo json_encode(['ok' => true, 'msg' => 'Beban berhasil ditambahkan']);
    exit;
}


// ════════════════════════════════════════════════════════════
// ACTION: hapus_beban_order
// Menghapus beban dari gaji_order_beban
// ════════════════════════════════════════════════════════════
if ($action === 'hapus_beban_order') {
    $bebanId = (int)($_POST['beban_id'] ?? 0);
    $orderId = (int)($_POST['order_id'] ?? 0);

    if (!$bebanId) {
        echo json_encode(['ok' => false, 'msg' => 'ID tidak valid']);
        exit;
    }

    // Ambil gaji_order_id sebelum hapus
    $stmtCek = $pdo->prepare("SELECT gaji_order_id FROM gaji_order_beban WHERE id = ?");
    $stmtCek->execute([$bebanId]);
    $gajiOrderId = $stmtCek->fetchColumn();

    if (!$gajiOrderId) {
        echo json_encode(['ok' => false, 'msg' => 'Beban tidak ditemukan']);
        exit;
    }

    // Cek status gaji_order — tidak boleh hapus beban jika sudah dibayar
    $stmtStatus = $pdo->prepare("SELECT status FROM gaji_order WHERE id = ?");
    $stmtStatus->execute([$gajiOrderId]);
    $status = $stmtStatus->fetchColumn();

    if ($status === 'dibayar') {
        echo json_encode(['ok' => false, 'msg' => 'Tidak bisa menghapus beban, gaji sudah dibayar']);
        exit;
    }

    $pdo->prepare("DELETE FROM gaji_order_beban WHERE id = ?")->execute([$bebanId]);

    // Update total_beban di gaji_order
    $pdo->prepare("
        UPDATE gaji_order
        SET total_beban = (
            SELECT COALESCE(SUM(jumlah), 0)
            FROM gaji_order_beban
            WHERE gaji_order_id = ?
        )
        WHERE id = ?
    ")->execute([$gajiOrderId, $gajiOrderId]);

    echo json_encode(['ok' => true, 'msg' => 'Beban berhasil dihapus']);
    exit;
}


// ── Fallback ─────────────────────────────────────────────────
echo json_encode(['ok' => false, 'msg' => 'Action tidak dikenal']);