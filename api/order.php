<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// api/order.php — Handler CRUD Order
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
requireLogin();
requireAdmin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect(BASE_URL . '/pages/orders/index.php');
}

verifyCsrf();

$pdo    = getDB();
$action = $_POST['action'] ?? '';
$user   = currentUser();

// ── Helper: Insert kas profit jika belum ada ──────────────────
function insertKasProfit(PDO $pdo, int $orderId, string $kodeOrder, float $profit, int $userId): void {
    if ($profit <= 0) return;

    $cek = $pdo->prepare("SELECT id FROM kas WHERE order_id = ? AND kategori = 'Profit Order' LIMIT 1");
    $cek->execute([$orderId]);
    if ($cek->fetch()) return;

    $kasProfit = round($profit * 0.10, 2);
    $pdo->prepare("
        INSERT INTO kas (tipe, kategori, keterangan, jumlah, order_id, tgl, created_by)
        VALUES ('masuk', 'Profit Order', ?, ?, ?, ?, ?)
    ")->execute([
        '10% profit dari order ' . $kodeOrder,
        $kasProfit,
        $orderId,
        date('Y-m-d'),
        $userId,
    ]);
}

// ── Helper: Upload design files ───────────────────────────────
// Menerima nama field file input (default: 'design_files')
// Mengembalikan JSON string array nama file, atau NULL jika tidak ada file
function uploadDesignFiles(string $kodeOrder, string $fieldName = 'design_files'): ?string {
    // Tidak ada file yang dikirim
    if (
        empty($_FILES[$fieldName]['name'][0]) ||
        $_FILES[$fieldName]['error'][0] === UPLOAD_ERR_NO_FILE
    ) {
        return null;
    }

    $uploadDir = __DIR__ . '/../uploads/designs/';
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0755, true);
    }

    $allowedMime = ['image/jpeg', 'image/png'];
    $allowedExt  = ['jpg', 'jpeg', 'png'];
    $maxSize     = 5 * 1024 * 1024; // 5 MB
    $maxFiles    = 5;

    $savedFiles  = [];
    $totalFiles  = count($_FILES[$fieldName]['name']);

    for ($i = 0; $i < $totalFiles && count($savedFiles) < $maxFiles; $i++) {
        $tmpName  = $_FILES[$fieldName]['tmp_name'][$i];
        $origName = $_FILES[$fieldName]['name'][$i];
        $errCode  = $_FILES[$fieldName]['error'][$i];
        $size     = $_FILES[$fieldName]['size'][$i];

        // Skip jika ada error upload atau bukan file valid
        if ($errCode !== UPLOAD_ERR_OK || !is_uploaded_file($tmpName)) continue;

        // Validasi ukuran
        if ($size > $maxSize) continue;

        // Validasi ekstensi
        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        if (!in_array($ext, $allowedExt, true)) continue;

        // Validasi MIME type (baca dari file asli, bukan dari $_FILES)
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime  = finfo_file($finfo, $tmpName);
        finfo_close($finfo);
        if (!in_array($mime, $allowedMime, true)) continue;

        // Buat nama file unik: kode_order_index_uniqid.ext
        $safeKode = preg_replace('/[^A-Za-z0-9\-]/', '_', $kodeOrder);
        $newName  = $safeKode . '_' . ($i + 1) . '_' . uniqid() . '.' . $ext;

        if (move_uploaded_file($tmpName, $uploadDir . $newName)) {
            $savedFiles[] = $newName;
        }
    }

    return !empty($savedFiles) ? json_encode($savedFiles) : null;
}

// ── Helper: Hapus design files dari disk ─────────────────────
function deleteDesignFiles(?string $designFilesJson): void {
    if (!$designFilesJson) return;
    $files = json_decode($designFilesJson, true);
    if (!is_array($files)) return;

    $uploadDir = __DIR__ . '/../uploads/designs/';
    foreach ($files as $filename) {
        $path = $uploadDir . basename($filename); // basename() cegah path traversal
        if (file_exists($path)) {
            unlink($path);
        }
    }
}

// ── Helper: Ambil nama bahan & kode warna dari POST ───────────
// Return: [nama_bahan|null, kode_warna_json|null]
function parseBahanFromPost(): array {
    $namaBahan = trim($_POST['nama_bahan'] ?? '');
    $namaBahan = $namaBahan !== '' ? mb_substr($namaBahan, 0, 150) : null;

    $raw    = $_POST['kode_warna'] ?? [];
    $warna  = [];
    foreach ((array)$raw as $w) {
        $w = trim((string)$w);
        if ($w !== '') $warna[] = mb_substr($w, 0, 60);
    }
    $warnaJson = $warna ? json_encode(array_values($warna), JSON_UNESCAPED_UNICODE) : null;
    return [$namaBahan, $warnaJson];
}

switch ($action) {

    // ── CREATE ────────────────────────────────────────────────
    case 'create':
        $kode            = trim($_POST['kode_order']     ?? '');
        $customerId      = sanitizeInt($_POST['customer_id'] ?? 0);
        $resellerId      = sanitizeInt($_POST['reseller_id'] ?? 0) ?: null; // Reseller optional
        $hargaReseller   = sanitizeFloat($_POST['harga_reseller'] ?? 0) ?: null; // Optional
        $namaProduk      = trim($_POST['nama_produk']    ?? '');
        $deskripsi       = trim($_POST['deskripsi']      ?? '');
        $qty             = max(1, sanitizeInt($_POST['qty'] ?? 1));
        $hargaJual       = sanitizeFloat($_POST['harga_jual'] ?? 0);
        $hpp             = sanitizeFloat($_POST['hpp']        ?? 0);
        $dp              = sanitizeFloat($_POST['dp']         ?? 0);
        $tglMasuk        = $_POST['tgl_masuk']      ?? date('Y-m-d');
        $tglDeadline     = $_POST['tgl_deadline']   ?? '';
        $status          = $_POST['status']         ?? 'pending';
        $paymentStatus   = $_POST['payment_status'] ?? 'dp';
        $catatan         = trim($_POST['catatan']   ?? '');

        $sizeListJson = $_POST['size_list'] ?? '[]';
        $sizeList     = json_decode($sizeListJson, true) ?? [];
        [$namaBahan, $kodeWarnaJson] = parseBahanFromPost();

        // Validasi: customer_id selalu wajib
        if (!$customerId || !$namaProduk || !$tglDeadline) {
            redirect(BASE_URL . '/pages/orders/create.php', 'error', 'Pelanggan, nama produk, dan deadline wajib diisi.');
        }

        // Validasi: jika reseller dipilih, harga_reseller wajib diisi
        if ($resellerId && !$hargaReseller) {
            redirect(BASE_URL . '/pages/orders/create.php', 'error', 'Harga reseller wajib diisi jika order dari reseller.');
        }

        // Hitung total surcharge
        $totalSurcharge = 0;
        foreach ($sizeList as $s) {
            $totalSurcharge += ((int)($s['qty'] ?? 0)) * ((int)($s['surcharge'] ?? 0));
        }

        $totalHargaBase  = $hargaJual * $qty;
        $totalHargaFinal = $totalHargaBase + $totalSurcharge;
        $totalHpp        = $hpp * $qty;
        $sisaBayar       = $totalHargaFinal - $dp;

        // Tentukan payment_status final
        $paymentStatus = ($sisaBayar <= 0) ? 'lunas' : $paymentStatus;

        // Validasi & Generate kode order unik
        $cekStmt  = $pdo->prepare("SELECT id FROM orders WHERE kode_order = ? LIMIT 1");
        $maxRetry = 50;
        $attempt  = 0;
        while ($attempt < $maxRetry) {
            $cekStmt->execute([$kode]);
            if (!$cekStmt->fetch()) break;
            $kode = generateKodeOrder($pdo);
            $attempt++;
        }
        if ($attempt >= $maxRetry) {
            redirect(BASE_URL . '/pages/orders/create.php', 'error', 'Gagal generate kode order unik. Hubungi admin.');
        }

        // Proses upload design files
        $designFilesJson = uploadDesignFiles($kode, 'design_files');

        try {
            $stmt = $pdo->prepare("
                INSERT INTO orders
                    (kode_order, customer_id, reseller_id, harga_reseller, nama_produk, deskripsi, qty,
                     harga_jual, hpp, dp, tgl_masuk, tgl_deadline, status, payment_status, catatan,
                     size_list, total_surcharge, design_files, nama_bahan, kode_warna, user_id)
                VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)
            ");
            $stmt->execute([
                $kode, $customerId, $resellerId, $hargaReseller, $namaProduk, $deskripsi, $qty,
                $hargaJual, $hpp, $dp, $tglMasuk, $tglDeadline, $status, $paymentStatus, $catatan,
                $sizeListJson, $totalSurcharge, $designFilesJson, $namaBahan, $kodeWarnaJson, $user['id']
            ]);
            $newId = (int)$pdo->lastInsertId();

            // AUTO KAS: jika langsung lunas saat CREATE
            if ($paymentStatus === 'lunas') {
                $profit = $totalHargaFinal - $totalHpp;
                insertKasProfit($pdo, $newId, $kode, $profit, (int)$user['id']);
            }

            redirect(BASE_URL . '/pages/orders/detail.php?id=' . $newId, 'success', "Order $kode berhasil disimpan!");
        } catch (PDOException $e) {
            // Kalau INSERT gagal, hapus file yang sudah terlanjur diupload
            deleteDesignFiles($designFilesJson);

            if (strpos($e->getMessage(), 'Duplicate') !== false) {
                redirect(BASE_URL . '/pages/orders/create.php', 'error', 'Kode order sudah ada. Silakan coba lagi.');
            }
            throw $e;
        }

    // ── UPDATE ────────────────────────────────────────────────
    case 'update':
        $id              = sanitizeInt($_POST['id'] ?? 0);
        $resellerId      = sanitizeInt($_POST['reseller_id'] ?? 0) ?: null; // Optional
        $hargaReseller   = sanitizeFloat($_POST['harga_reseller'] ?? 0) ?: null; // Optional
        $namaProduk      = trim($_POST['nama_produk']    ?? '');
        $deskripsi       = trim($_POST['deskripsi']      ?? '');
        $qty             = max(1, sanitizeInt($_POST['qty'] ?? 1));
        $hargaJual       = sanitizeFloat($_POST['harga_jual'] ?? 0);
        $hpp             = sanitizeFloat($_POST['hpp']        ?? 0);
        $dp              = sanitizeFloat($_POST['dp']         ?? 0);
        $tglMasuk        = $_POST['tgl_masuk']      ?? date('Y-m-d');
        $tglDeadline     = $_POST['tgl_deadline']   ?? '';
        $tglSelesai      = $_POST['tgl_selesai']    ?? null;
        $newStatus       = $_POST['status']         ?? 'pending';
        $paymentStatus   = $_POST['payment_status'] ?? 'dp';
        $catatan         = trim($_POST['catatan']   ?? '');
        $sizeListJson    = $_POST['size_list']      ?? '[]';
        $sizeList        = json_decode($sizeListJson, true) ?? [];
        [$namaBahan, $kodeWarnaJson] = parseBahanFromPost();

        if (!$id || !$namaProduk || !$tglDeadline) {
            redirect(BASE_URL . '/pages/orders/index.php', 'error', 'Data tidak lengkap.');
        }

        // Validasi: jika reseller dipilih, harga_reseller wajib diisi
        if ($resellerId && !$hargaReseller) {
            redirect(BASE_URL . '/pages/orders/index.php', 'error', 'Harga reseller wajib diisi jika order dari reseller.');
        }

        // Ambil data lama
        $stmtOld = $pdo->prepare("SELECT * FROM orders WHERE id = ?");
        $stmtOld->execute([$id]);
        $oldData = $stmtOld->fetch();
        if (!$oldData) redirect(BASE_URL . '/pages/orders/index.php', 'error', 'Order tidak ditemukan.');

        $oldPaymentStatus = $oldData['payment_status'] ?? 'dp';
        $oldDesignFiles   = $oldData['design_files']   ?? null;
        $kodeOrder        = $oldData['kode_order'];

        // Hitung surcharge dari size_list baru
        $totalSurcharge = 0;
        foreach ($sizeList as $s) {
            $totalSurcharge += ((int)($s['qty'] ?? 0)) * ((int)($s['surcharge'] ?? 0));
        }

        $totalHargaFinal = ($hargaJual * $qty) + $totalSurcharge;
        $totalHpp        = $hpp * $qty;
        $profit          = $totalHargaFinal - $totalHpp;
        $sisaBayar       = $totalHargaFinal - $dp;

        // Tentukan payment_status final
        if (!in_array($paymentStatus, ['dp', 'lunas'])) $paymentStatus = 'dp';
        if ($sisaBayar <= 0) $paymentStatus = 'lunas';

        // Handle design files:
        // - Jika ada file baru diupload → hapus lama, simpan baru
        // - Jika tidak ada file baru → pertahankan yang lama
        $designFilesJson = $oldDesignFiles; // default: pertahankan lama
        $hasNewFiles = !empty($_FILES['design_files']['name'][0])
                       && $_FILES['design_files']['error'][0] !== UPLOAD_ERR_NO_FILE;

        if ($hasNewFiles) {
            // Hapus file lama dulu
            deleteDesignFiles($oldDesignFiles);
            // Upload file baru
            $designFilesJson = uploadDesignFiles($kodeOrder, 'design_files');
        }

        try {
            $stmt = $pdo->prepare("
                UPDATE orders SET
                    reseller_id     = ?,
                    harga_reseller  = ?,
                    nama_produk     = ?,
                    deskripsi       = ?,
                    qty             = ?,
                    harga_jual      = ?,
                    hpp             = ?,
                    dp              = ?,
                    tgl_masuk       = ?,
                    tgl_deadline    = ?,
                    tgl_selesai     = ?,
                    status          = ?,
                    payment_status  = ?,
                    catatan         = ?,
                    size_list       = ?,
                    total_surcharge = ?,
                    design_files    = ?,
                    nama_bahan      = ?,
                    kode_warna      = ?,
                    updated_at      = NOW()
                WHERE id = ?
            ");
            $stmt->execute([
                $resellerId, $hargaReseller,
                $namaProduk, $deskripsi, $qty,
                $hargaJual, $hpp, $dp,
                $tglMasuk, $tglDeadline, ($tglSelesai ?: null),
                $newStatus, $paymentStatus, $catatan,
                $sizeListJson, $totalSurcharge,
                $designFilesJson,
                $namaBahan, $kodeWarnaJson,
                $id
            ]);

            // AUTO KAS: saat payment_status berubah → lunas
            if ($paymentStatus === 'lunas' && $oldPaymentStatus !== 'lunas') {
                insertKasProfit($pdo, $id, $kodeOrder, $profit, (int)$user['id']);
            }

            redirect(BASE_URL . '/pages/orders/detail.php?id=' . $id, 'success', 'Order berhasil diperbarui!');

        } catch (PDOException $e) {
            // Jika upload file baru tapi query gagal, kembalikan file lama
            if ($hasNewFiles && $designFilesJson) {
                deleteDesignFiles($designFilesJson);
            }
            redirect(BASE_URL . '/pages/orders/index.php', 'error', 'Error: ' . $e->getMessage());
        }

    // ── DELETE ────────────────────────────────────────────────
    case 'delete':
        $id = sanitizeInt($_POST['id'] ?? 0);
        if (!$id) {
            redirect(BASE_URL . '/pages/orders/index.php', 'error', 'ID order tidak valid.');
        }
        try {
            // Ambil design_files sebelum dihapus agar file di disk ikut dibersihkan
            $stmtFiles = $pdo->prepare("SELECT design_files FROM orders WHERE id = ?");
            $stmtFiles->execute([$id]);
            $row = $stmtFiles->fetch();

            $stmt = $pdo->prepare("DELETE FROM orders WHERE id = ?");
            $stmt->execute([$id]);

            // Hapus file dari disk setelah row berhasil dihapus
            if ($row) {
                deleteDesignFiles($row['design_files']);
            }

            redirect(BASE_URL . '/pages/orders/index.php', 'success', 'Order berhasil dihapus.');
        } catch (PDOException $e) {
            redirect(BASE_URL . '/pages/orders/index.php', 'error', 'Error: ' . $e->getMessage());
        }

    default:
        redirect(BASE_URL . '/pages/orders/index.php', 'error', 'Aksi tidak dikenali.');
}
?>