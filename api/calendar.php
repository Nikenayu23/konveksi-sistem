<?php
// api/calendar.php — API untuk kalender detail
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';

// Set header JSON
header('Content-Type: application/json; charset=utf-8');

// Cek login (sesi harus dimulai dulu agar $_SESSION terbaca)
startSession();
if (!isset($_SESSION['user_id']) || empty($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized', 'message' => 'Please login first']);
    exit;
}

try {
    $pdo = getDB();
    $date = $_GET['date'] ?? date('Y-m-d');

    // Validasi date format
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid date format', 'received' => $date]);
        exit;
    }

    // Query orders untuk tanggal tertentu
    $stmt = $pdo->prepare("
        SELECT 
            o.id, 
            o.kode_order, 
            o.nama_produk, 
            o.status, 
            o.tgl_deadline,
            c.nama as customer_nama,
            DATEDIFF(o.tgl_deadline, CURDATE()) as sisa_hari
        FROM orders o
        JOIN customers c ON o.customer_id = c.id
        WHERE DATE(o.tgl_deadline) = ?
        ORDER BY o.tgl_deadline ASC
    ");
    
    if (!$stmt->execute([$date])) {
        throw new Exception('Database query failed: ' . implode(', ', $stmt->errorInfo()));
    }
    
    $orders = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Return JSON
    echo json_encode([
        'success' => true,
        'orders' => $orders,
        'count' => count($orders),
        'date' => $date
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => 'Server error',
        'message' => $e->getMessage(),
        'trace' => defined('APP_DEBUG') && APP_DEBUG ? $e->getTraceAsString() : 'N/A'
    ]);
}
?>