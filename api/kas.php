<?php
// api/kas.php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
requireLogin();

header('Content-Type: application/json');

if (!isAdmin()) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'msg' => 'Akses hanya untuk admin']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'msg' => 'Method not allowed']);
    exit;
}

// ── CSRF Token Validation ────────────────────────────────────
// FIX #1: Jangan panggil startSession() karena session sudah aktif dari requireLogin()
// startSession() bisa menyebabkan "headers already sent" error
$token = $_POST['csrf_token'] ?? '';
if (empty($token) || !hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'msg' => 'Invalid CSRF token']);
    exit;
}

$action = $_POST['action'] ?? '';
$pdo    = getDB();
$userId = $_SESSION['user_id'] ?? null;

// FIX #2: Cek userId
if (!$userId) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'msg' => 'User tidak teridentifikasi']);
    exit;
}

// ── TAMBAH KAS KELUAR (manual) ───────────────────────────────
if ($action === 'tambah_keluar') {
    try {
        $kategori   = trim($_POST['kategori']   ?? '');
        $keterangan = trim($_POST['keterangan'] ?? '');
        
        // FIX #3: Parse jumlah lebih robust
        $jumlahStr = $_POST['jumlah'] ?? '0';
        $jumlah    = (float)str_replace(['.', ','], '', $jumlahStr); // Hapus semua titik & koma
        
        $tgl        = $_POST['tgl'] ?? date('Y-m-d');

        // FIX #4: Validasi lebih ketat
        if (empty($kategori)) {
            echo json_encode(['ok' => false, 'msg' => 'Kategori wajib diisi']);
            exit;
        }
        if ($jumlah <= 0) {
            echo json_encode(['ok' => false, 'msg' => 'Jumlah harus lebih dari 0']);
            exit;
        }

        // FIX #5: Validasi format tanggal
        $tglObj = DateTime::createFromFormat('Y-m-d', $tgl);
        if (!$tglObj || $tglObj->format('Y-m-d') !== $tgl) {
            echo json_encode(['ok' => false, 'msg' => 'Format tanggal tidak valid']);
            exit;
        }
        
        $stmt = $pdo->prepare("
            INSERT INTO kas (tipe, kategori, keterangan, jumlah, tgl, created_by)
            VALUES ('keluar', ?, ?, ?, ?, ?)
        ");
        
        if (!$stmt->execute([$kategori, $keterangan ?: null, $jumlah, $tgl, $userId])) {
            throw new Exception('Database insert failed');
        }

        echo json_encode(['ok' => true, 'msg' => 'Kas keluar berhasil dicatat']);
        exit;
    } catch (Exception $e) {
        // FIX #6: Catch exception & return error detail
        http_response_code(500);
        echo json_encode(['ok' => false, 'msg' => 'Error: ' . $e->getMessage()]);
        exit;
    }
}

// ── HAPUS TRANSAKSI KAS ──────────────────────────────────────
if ($action === 'hapus') {
    try {
        $kasId = (int)($_POST['kas_id'] ?? 0);
        if (!$kasId) {
            echo json_encode(['ok' => false, 'msg' => 'ID tidak valid']);
            exit;
        }

        // Jangan hapus kas masuk dari order (otomatis)
        $cek = $pdo->prepare("SELECT tipe, order_id FROM kas WHERE id=?");
        $cek->execute([$kasId]);
        $row = $cek->fetch();

        if (!$row) {
            echo json_encode(['ok' => false, 'msg' => 'Data tidak ditemukan']);
            exit;
        }

        if ($row['tipe'] === 'masuk' && $row['order_id']) {
            echo json_encode(['ok' => false, 'msg' => 'Kas masuk dari order tidak bisa dihapus manual']);
            exit;
        }

        $stmt = $pdo->prepare("DELETE FROM kas WHERE id=?");
        if (!$stmt->execute([$kasId])) {
            throw new Exception('Database delete failed');
        }

        echo json_encode(['ok' => true, 'msg' => 'Transaksi berhasil dihapus']);
        exit;
    } catch (Exception $e) {
        // FIX #6: Catch exception & return error detail
        http_response_code(500);
        echo json_encode(['ok' => false, 'msg' => 'Error: ' . $e->getMessage()]);
        exit;
    }
}

// FIX #7: Default response untuk action tidak dikenal
http_response_code(400);
echo json_encode(['ok' => false, 'msg' => 'Action tidak dikenal']);
exit;
