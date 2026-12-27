<?php
// ============================================================
//  router.php — Central Router (Clean URLs)
//  Letakkan file ini di ROOT folder konveksi-sistem/
// ============================================================
require_once __DIR__ . '/config/config.php';

// Ambil path dari URL, buang BASE_URL prefix jika ada
$requestUri  = $_SERVER['REQUEST_URI'] ?? '/';

// Bersihkan path: buang query string & base path (mis. /konveksi-sistem)
$path = rawurldecode(parse_url($requestUri, PHP_URL_PATH) ?: '/');
if (BASE_URL !== '' && ($path === BASE_URL || strpos($path, BASE_URL . '/') === 0)) {
    $path = substr($path, strlen(BASE_URL));
}
$path = '/' . trim($path, '/');                    // normalisasi

// Aplikasi dipasang di akar domain (BASE_URL kosong): alamat lama /konveksi-sistem/... dialihkan
if (BASE_URL === '' && ($path === '/konveksi-sistem' || strpos($path, '/konveksi-sistem/') === 0)) {
    $baru = substr($path, strlen('/konveksi-sistem')) ?: '/';
    $qs   = parse_url($requestUri, PHP_URL_QUERY);
    header('Location: ' . $baru . ($qs ? '?' . $qs : ''), true, 301);
    exit;
}

// File desain: di Vercel diambil dari database (wajib login);
// di server bawaan PHP dilayani langsung dari folder uploads/designs.
if (preg_match('~^/uploads/designs/([A-Za-z0-9_\-]+\.(?:jpe?g|png))$~i', $path, $m)) {
    requireLogin();
    if (AWAN) desainKirim($m[1]);
    $f = __DIR__ . '/uploads/designs/' . $m[1];
    if (is_file($f)) {
        header('Content-Type: ' . (new finfo(FILEINFO_MIME_TYPE))->file($f));
        header('X-Content-Type-Options: nosniff');
        readfile($f);
        exit;
    }
}
// Server bawaan PHP (php -S): gambar dan ikon di assets/ dilayani langsung.
if (PHP_SAPI === 'cli-server' && preg_match('~^/assets/images/[A-Za-z0-9_\-]+\.(png|jpe?g|ico)$~', $path) && is_file(__DIR__ . $path)) {
    return false;
}

// ============================================================
//  Definisi Route
//  Format: 'path' => 'file relatif dari root'
// ============================================================
$routes = [
    // --- Auth ---
    '/'                     => 'index.php',
    '/login'                => 'login.php',
    '/logout'               => 'logout.php',
    '/pasang'               => 'pages/pasang.php',
    '/data-awal'            => 'pages/data_awal.php',

    // --- Dashboard ---
    '/dashboard'            => 'pages/dashboard.php',

    // --- Orders ---
    '/orders'               => 'pages/orders/index.php',
    '/orders/create'        => 'pages/orders/create.php',
    '/orders/detail'        => 'pages/orders/detail.php',
    '/orders/edit'          => 'pages/orders/edit.php',
    '/orders/produksi'      => 'pages/orders/produksi.php',

    // --- Produksi (Staff) ---
    '/produksi'              => 'pages/produksi/index.php',
    '/produksi/detail'       => 'pages/produksi/detail.php',

    // --- Customers ---
    '/customers'            => 'pages/customers/index.php',
    '/customers/create'     => 'pages/customers/create.php',
    '/customers/edit'       => 'pages/customers/edit.php',
    '/customers/view'       => 'pages/customers/view.php',

// --- Resellers ---
    '/resellers'            => 'pages/resellers/index.php',
    '/resellers/create'     => 'pages/resellers/create.php',
    '/resellers/edit'       => 'pages/resellers/edit.php',
    '/resellers/view'       => 'pages/resellers/view.php',

    // --- Keuangan ---
    '/keuangan/kas'         => 'pages/keuangan/kas.php',
    '/keuangan/gaji'        => 'pages/keuangan/gaji.php',

    // --- Laporan ---
    '/reports'              => 'pages/reports/index.php',

    // --- Kalender ---
    '/calendar'             => 'pages/calendar/index.php',

    // --- Tracking ---
    '/track'                => 'pages/track.php',

    // --- Print ---
    '/print/invoice'        => 'pages/print/invoice.php',
    '/print/laporan'        => 'pages/print/laporan.php',

    // --- API ---
    '/api/order'            => 'api/order.php',
    '/api/customer'         => 'api/customer.php',
    '/api/gaji'             => 'api/gaji.php',
    '/api/kas'              => 'api/kas.php',
    '/api/calendar'         => 'api/calendar.php',
    '/api/produksi'         => 'api/produksi.php',
    '/api/reseller'         => 'api/reseller.php',

    // --- Tools (internal) ---
    '/tools/init_produksi'  => 'tools/init_produksi.php',
    '/tools/perbarui-skema' => 'tools/perbarui_skema.php',
];

// ============================================================
//  Resolve Route
// ============================================================
if (array_key_exists($path, $routes)) {
    $file = __DIR__ . '/' . $routes[$path];

    if (file_exists($file)) {
        require $file;
        exit;
    }
}

// Kode lama mengarahkan ke file langsung (mis. /pages/orders/detail.php?id=1).
// Apache melayaninya sebagai file; di Vercel dan server bawaan PHP diteruskan
// ke file yang sama, terbatas pada file yang memang terdaftar di $routes.
if (preg_match('~^/((?:pages|api)/[A-Za-z0-9_/]+\.php)$~', $path, $m) && in_array($m[1], $routes, true)) {
    require __DIR__ . '/' . $m[1];
    exit;
}

// ============================================================
//  404 — Route tidak ditemukan
// ============================================================
http_response_code(404);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>404 — Halaman Tidak Ditemukan</title>
    <style>
        body {
            font-family: 'Segoe UI', sans-serif;
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: 100vh;
            margin: 0;
            background: #f8f9fa;
            color: #333;
        }
        .box {
            text-align: center;
            padding: 3rem;
            background: white;
            border-radius: 12px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.08);
        }
        h1 { font-size: 5rem; margin: 0; color: #e74c3c; }
        p  { font-size: 1.1rem; color: #666; }
        a  {
            display: inline-block;
            margin-top: 1rem;
            padding: 0.6rem 1.5rem;
            background: #3498db;
            color: white;
            text-decoration: none;
            border-radius: 8px;
        }
    </style>
</head>
<body>
    <div class="box">
        <h1>404</h1>
        <p>Halaman <strong><?= htmlspecialchars($path) ?></strong> tidak ditemukan.</p>
        <a href="<?= BASE_URL ?>/">Kembali ke Beranda</a>
    </div>
</body>
</html>