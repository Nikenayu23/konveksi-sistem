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

// ── SIMPAN TRANSAKSI MANUAL (tambah atau ubah, masuk atau keluar) ──
if ($action === 'simpan') {
    try {
        $kasId      = (int) ($_POST['kas_id'] ?? 0);
        $tipe       = $_POST['tipe'] ?? 'keluar';
        $kategori   = mb_substr(trim($_POST['kategori'] ?? ''), 0, 100);
        $keterangan = trim($_POST['keterangan'] ?? '');
        $jumlah     = angkaRupiah($_POST['jumlah'] ?? '0');
        $tgl        = tanggalSah($_POST['tgl'] ?? '');

        if (!in_array($tipe, ['masuk', 'keluar'], true)) { echo json_encode(['ok' => false, 'msg' => 'Jenis transaksi tidak valid']); exit; }
        if ($kategori === '')                            { echo json_encode(['ok' => false, 'msg' => 'Kategori wajib diisi']); exit; }
        if ($jumlah <= 0)                                { echo json_encode(['ok' => false, 'msg' => 'Jumlah harus lebih dari 0']); exit; }
        if (!$tgl)                                       { echo json_encode(['ok' => false, 'msg' => 'Format tanggal tidak valid']); exit; }

        if ($kasId) {
            $cek = $pdo->prepare('SELECT order_id FROM kas WHERE id = ?');
            $cek->execute([$kasId]);
            $row = $cek->fetch();
            if (!$row)            { echo json_encode(['ok' => false, 'msg' => 'Data tidak ditemukan']); exit; }
            if ($row['order_id']) { echo json_encode(['ok' => false, 'msg' => 'Kas otomatis dari order tidak bisa diubah manual']); exit; }
            $pdo->prepare('UPDATE kas SET tipe = ?, kategori = ?, keterangan = ?, jumlah = ?, tgl = ? WHERE id = ?')
                ->execute([$tipe, $kategori, $keterangan ?: null, $jumlah, $tgl, $kasId]);
            echo json_encode(['ok' => true, 'msg' => 'Transaksi berhasil diperbarui']);
            exit;
        }
        $pdo->prepare('INSERT INTO kas (tipe, kategori, keterangan, jumlah, tgl, created_by) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([$tipe, $kategori, $keterangan ?: null, $jumlah, $tgl, $userId]);
        echo json_encode(['ok' => true, 'msg' => 'Transaksi berhasil dicatat']);
        exit;
    } catch (Exception $e) {
        error_log('Simpan kas gagal: ' . $e->getMessage());
        http_response_code(500);
        echo json_encode(['ok' => false, 'msg' => 'Transaksi gagal disimpan. Coba lagi.']);
        exit;
    }
}

// ── TAMBAH KAS KELUAR (manual, kompatibel dengan versi lama) ─────
if ($action === 'tambah_keluar') {
    try {
        $kategori   = trim($_POST['kategori']   ?? '');
        $keterangan = trim($_POST['keterangan'] ?? '');
        
        // FIX #3: Parse jumlah lebih robust
        $jumlah    = angkaRupiah($_POST['jumlah'] ?? '0');
        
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
        error_log('Kas gagal: ' . $e->getMessage());
        echo json_encode(['ok' => false, 'msg' => 'Terjadi kesalahan. Coba lagi.']);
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

        if ($row['order_id']) {
            echo json_encode(['ok' => false, 'msg' => 'Kas otomatis dari order tidak bisa dihapus manual']);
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
        error_log('Kas gagal: ' . $e->getMessage());
        echo json_encode(['ok' => false, 'msg' => 'Terjadi kesalahan. Coba lagi.']);
        exit;
    }
}

// FIX #7: Default response untuk action tidak dikenal
http_response_code(400);
echo json_encode(['ok' => false, 'msg' => 'Action tidak dikenal']);
exit;
