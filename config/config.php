<?php
// ============================================================
//  config/config.php — Konfigurasi Global & Helper Functions
// ============================================================
require_once __DIR__ . '/database.php';   // juga memuat includes/awan.php (konstanta AWAN)

// Pesan galat teknis tidak ditampilkan ke pengguna; dicatat ke log PHP.
ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');
ini_set('log_errors', '1');

// --- Informasi Toko ---
define('TOKO_NAMA',    'Affortebel Konveksi');
define('TOKO_ALAMAT',  'Jl. Industri No. 1, Bekasi');
define('TOKO_TELEPON', '08123456789');
define('TOKO_EMAIL',   'info@affortebelkonveksi.com');

// --- Pengaturan Sistem ---
// Di XAMPP aplikasi ada di subfolder /konveksi-sistem; di Vercel di akar domain.
define('BASE_URL',   getenv('KONVEKSI_BASE_URL') !== false ? rtrim((string) getenv('KONVEKSI_BASE_URL'), '/') : (AWAN ? '' : '/konveksi-sistem'));
define('TIMEZONE',   'Asia/Jakarta');
define('APP_VERSION','2.0.0');

// --- Set Timezone ---
date_default_timezone_set(TIMEZONE);

// ============================================================
//  SESSION & AUTH HELPERS
// ============================================================

function startSession(): void {
    if (session_status() === PHP_SESSION_NONE) {
        if (AWAN) {
            $aman = !empty($_SERVER['HTTPS']) || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
            session_set_cookie_params(['path' => '/', 'httponly' => true, 'samesite' => 'Lax', 'secure' => $aman]);
            session_set_save_handler(new SesiDatabase(), true);
        }
        // Nama cookie sendiri agar tidak bentrok dengan aplikasi lain di localhost.
        session_name('AFFORTEBEL_SESI');
        // Bila file sesi lama tidak dapat dibuka (mis. dibuat oleh program lain
        // dengan akun berbeda), buat sesi baru alih-alih menampilkan peringatan.
        if (!@session_start()) {
            session_id(session_create_id());
            @session_start();
        }
    }
}

const SKEMA_VERSI = 2;   // naikkan bila pastikanSkema() mendapat pembaruan baru

function isLoggedIn(): bool {
    startSession();
    return isset($_SESSION['user_id']);
}

function requireLogin(): void {
    if (!isLoggedIn()) {
        header('Location: ' . BASE_URL . '/login');
        exit;
    }
    // Pembaruan basis data dijalankan sekali per sesi, juga bagi pengguna yang sudah login.
    if (($_SESSION['skema_versi'] ?? 0) < SKEMA_VERSI) {
        pastikanSkema();
        $_SESSION['skema_versi'] = SKEMA_VERSI;
    }
}


function currentUser(): array {
    startSession();
    return [
        'id'       => $_SESSION['user_id']   ?? 0,
        'nama'     => $_SESSION['user_nama'] ?? '',
        'username' => $_SESSION['username']  ?? '',
        'role'     => $_SESSION['role']      ?? 'staff',
    ];
}

function isAdmin(): bool {
    return currentUser()['role'] === 'admin';
}

function isStaff(): bool {
    return currentUser()['role'] === 'staff';
}

/**
 * Wajib login DAN role harus admin atau staff (menolak role lain / tidak dikenal).
 * Dipakai di halaman-halaman yang boleh diakses admin maupun staff (mis. /produksi).
 */
function requireStaffOrAdmin(): void {
    requireLogin();
    $role = currentUser()['role'];
    if (!in_array($role, ['admin', 'staff'], true)) {
        http_response_code(403);
        exit('Akses ditolak.');
    }
}

/**
 * Wajib login DAN role admin. Dipakai di seluruh halaman/endpoint admin-only
 * (data order lengkap, keuangan, customer, reseller, dsb) supaya staff tidak
 * bisa mengaksesnya walau tahu URL-nya secara langsung.
 */
function requireAdmin(): void {
    requireLogin();
    if (!isAdmin()) {
        http_response_code(403);
        forbiddenPage();
    }
}

/**
 * Halaman 403 sederhana, mengikuti style halaman 404 di router.php,
 * dengan tombol kembali yang mengarah sesuai role user.
 */
function forbiddenPage(): never {
    $back = isStaff() ? BASE_URL . '/produksi' : BASE_URL . '/dashboard';
    ?>
    <!DOCTYPE html>
    <html lang="id">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>403 — Akses Ditolak</title>
        <style>
            body { font-family:'Segoe UI',sans-serif; display:flex; align-items:center; justify-content:center; min-height:100vh; margin:0; background:#f8f9fa; color:#333; }
            .box { text-align:center; padding:3rem; background:#fff; border-radius:12px; box-shadow:0 4px 20px rgba(0,0,0,.08); }
            h1 { font-size:5rem; margin:0; color:#e74c3c; }
            p  { font-size:1.1rem; color:#666; }
            a  { display:inline-block; margin-top:1rem; padding:.6rem 1.5rem; background:#3498db; color:#fff; text-decoration:none; border-radius:8px; }
        </style>
    </head>
    <body>
        <div class="box">
            <h1>403</h1>
            <p>Anda tidak memiliki akses ke halaman ini.</p>
            <a href="<?= e($back) ?>">Kembali</a>
        </div>
    </body>
    </html>
    <?php
    exit;
}

// ============================================================
//  FORMAT HELPERS
// ============================================================

/**
 * Format angka ke Rupiah: 1500000 → "Rp 1.500.000"
 */
function rupiah($angka): string {
    // Step 1: Jika string, bersihkan format lama (hapus semua non-digit)
    if (is_string($angka)) {
        // Simpan tanda negatif jika ada
        $isNegative = strpos($angka, '-') !== false;
        // Hapus semua karakter non-digit kecuali minus
        $angka = preg_replace('/[^\d-]/', '', $angka);
        if ($isNegative && $angka[0] !== '-') {
            $angka = '-' . $angka;
        }
    }
    
    // Step 2: Convert ke integer (buang desimal jika ada)
    $angka = (int)$angka;
    
    // Step 3: Format dengan number_format
    $formatted = number_format(abs($angka), 0, ',', '.');
    
    // Step 4: Tambah tanda minus jika negatif
    if ($angka < 0) {
        $formatted = '-' . $formatted;
    }
    
    // Step 5: Return dengan prefix Rp
    return 'Rp ' . $formatted;
}

// Bonus: Function tambahan untuk ambil nilai numerik dari string formatted
function getNumericValue($val): int {
    if (is_string($val)) {
        // Hapus semua non-digit kecuali minus
        $val = preg_replace('/[^\d-]/', '', $val);
    }
    return (int)$val;
}

/**
 * Format tanggal ke Indonesia: 2025-05-01 → "01 Mei 2025"
 */
function tglIndonesia(string $tgl): string {
    if (empty($tgl) || $tgl === '0000-00-00') return '-';
    $bulan = [
        1=>'Jan',2=>'Feb',3=>'Mar',4=>'Apr',5=>'Mei',6=>'Jun',
        7=>'Jul',8=>'Agu',9=>'Sep',10=>'Okt',11=>'Nov',12=>'Des'
    ];
    $ts = strtotime($tgl);
    return date('d', $ts) . ' ' . $bulan[(int)date('n', $ts)] . ' ' . date('Y', $ts);
}

/**
 * Format tanggal panjang: "Kamis, 01 Mei 2025"
 */
function tglPanjang(string $tgl): string {
    if (empty($tgl)) return '-';
    $hari  = ['Minggu','Senin','Selasa','Rabu','Kamis','Jumat','Sabtu'];
    $bulan = [
        1=>'Januari',2=>'Februari',3=>'Maret',4=>'April',5=>'Mei',6=>'Juni',
        7=>'Juli',8=>'Agustus',9=>'September',10=>'Oktober',11=>'November',12=>'Desember'
    ];
    $ts = strtotime($tgl);
    return $hari[(int)date('w',$ts)] . ', ' . date('d',$ts) . ' ' . $bulan[(int)date('n',$ts)] . ' ' . date('Y',$ts);
}

/**
 * Hitung sisa hari dari deadline
 * Positif = belum lewat, Negatif = sudah lewat
 */
function sisaHari(string $deadline): int {
    $today    = new DateTime(date('Y-m-d'));
    $deadlineDate = new DateTime($deadline);
    $diff     = $today->diff($deadlineDate);
    return ($diff->invert ? -1 : 1) * $diff->days;
}

/**
 * Label badge status order (HTML)
 */
function badgeStatus(string $status): string {
    $map = [
        'pending'  => ['bg-amber-100 text-amber-800',  'Pending'],
        'proses'   => ['bg-blue-100 text-blue-800',    'Proses'],
        'selesai'  => ['bg-green-100 text-green-800',  'Selesai'],
        'lunas'    => ['bg-emerald-100 text-emerald-800','Lunas'],
        'batal'    => ['bg-red-100 text-red-800',       'Batal'],
    ];
    [$cls, $label] = $map[$status] ?? ['bg-gray-100 text-gray-700', ucfirst($status)];
    return "<span class=\"inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold $cls\">$label</span>";
}

/**
 * Generate kode order otomatis: ORD-2025-001
 */

function generateKodeOrder(PDO $pdo): string {
    $tahun = date('Y');
    
    // Ambil nomor terakhir untuk tahun ini
    $stmt = $pdo->prepare("
        SELECT MAX(CAST(SUBSTRING(kode_order, -3) AS UNSIGNED)) as max_no
        FROM orders
        WHERE kode_order LIKE ?
    ");
    $stmt->execute(["ORD-" . $tahun . "-%"]);
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    
    $maxNo = (int)($result['max_no'] ?? 0);
    $nextNo = $maxNo + 1;
    
    return sprintf('ORD-%s-%03d', $tahun, $nextNo);
}

// ============================================================
//  SECURITY HELPERS
// ============================================================

function e(?string $str): string {
    // NULL dianggap teks kosong (mis. kolom catatan yang belum diisi).
    return htmlspecialchars($str ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

function sanitizeInt(mixed $val, int $default = 0): int {
    return filter_var($val, FILTER_VALIDATE_INT) !== false
        ? (int)$val
        : $default;
}

function sanitizeFloat(mixed $val, float $default = 0.0): float {
    return filter_var($val, FILTER_VALIDATE_FLOAT) !== false
        ? (float)$val
        : $default;
}

/**
 * Redirect dengan flash message
 */
function redirect(string $url, string $type = '', string $msg = ''): never {
    startSession();
    if ($type && $msg) {
        $_SESSION['flash'] = ['type' => $type, 'msg' => $msg];
    }
    header("Location: $url");
    exit;
}

/**
 * Ambil & hapus flash message (sekali pakai)
 */
function getFlash(): ?array {
    startSession();
    if (isset($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $flash;
    }
    return null;
}

// ============================================================
//  CSRF PROTECTION
// ============================================================

function csrfToken(): string {
    startSession();
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrfField(): string {
    return '<input type="hidden" name="csrf_token" value="' . csrfToken() . '">';
}

function verifyCsrf(): void {
    startSession();
    $token = $_POST['csrf_token'] ?? '';
    if (!hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
        redirect(BASE_URL . '/', 'error', 'Permintaan tidak valid.');
    }
}

function redirectWithMsg(string $type, string $msg, string $url): never {
    redirect($url, $type, $msg);
}
/**
 * Ubah input uang ("1.500.000", "1500000", "Rp 1.500.000,00") menjadi angka.
 */
function angkaRupiah(mixed $val): float {
    $s = trim((string) $val);
    if ($s === '') return 0.0;
    $s = explode(',', $s)[0];                 // buang desimal gaya Indonesia
    return (float) preg_replace('/\D/', '', $s);
}

/** Tanggal Y-m-d yang sah, atau null. */
function tanggalSah(?string $tgl): ?string {
    $tgl = trim((string) $tgl);
    $d = DateTime::createFromFormat('Y-m-d', $tgl);
    return ($d && $d->format('Y-m-d') === $tgl) ? $tgl : null;
}

/**
 * Samakan kas otomatis "Profit Order" (10% profit) dengan keadaan order:
 * order lunas → kas ada dan nilainya mengikuti profit terbaru;
 * order belum lunas atau profit ≤ 0 → kas otomatis dihapus.
 */
function sinkronKasProfit(PDO $pdo, int $orderId, ?int $userId = null): void {
    $o = $pdo->prepare('SELECT kode_order, payment_status, profit FROM orders WHERE id = ?');
    $o->execute([$orderId]);
    $order = $o->fetch();
    $k = $pdo->prepare("SELECT id FROM kas WHERE order_id = ? AND kategori = 'Profit Order' ORDER BY id");
    $k->execute([$orderId]);
    $ids = $k->fetchAll(PDO::FETCH_COLUMN);

    $nilai = $order ? round((float) $order['profit'] * 0.10, 2) : 0;
    if (!$order || $order['payment_status'] !== 'lunas' || $nilai <= 0) {
        if ($ids) $pdo->prepare("DELETE FROM kas WHERE order_id = ? AND kategori = 'Profit Order'")->execute([$orderId]);
        return;
    }
    if ($ids) {
        $pdo->prepare('UPDATE kas SET jumlah = ?, keterangan = ? WHERE id = ?')
            ->execute([$nilai, '10% profit dari order ' . $order['kode_order'], $ids[0]]);
        if (count($ids) > 1) {   // bersihkan catatan ganda bila ada
            $pdo->prepare("DELETE FROM kas WHERE order_id = ? AND kategori = 'Profit Order' AND id <> ?")->execute([$orderId, $ids[0]]);
        }
        return;
    }
    $pdo->prepare("INSERT INTO kas (tipe, kategori, keterangan, jumlah, order_id, tgl, created_by)
                   VALUES ('masuk', 'Profit Order', ?, ?, ?, ?, ?)")
        ->execute(['10% profit dari order ' . $order['kode_order'], $nilai, $orderId, date('Y-m-d'), $userId]);
}

/**
 * Samakan status order dengan tahap produksi:
 * semua tahap selesai → selesai; ada tahap berjalan/selesai → proses; belum ada → pending.
 * Order batal tidak diubah.
 */
function sinkronStatusProduksi(PDO $pdo, int $orderId): void {
    $s = $pdo->prepare("SELECT COUNT(*) AS total, SUM(status = 'selesai') AS selesai, SUM(status <> 'belum') AS jalan
                        FROM order_produksi WHERE order_id = ?");
    $s->execute([$orderId]);
    $r = $s->fetch();
    $total = (int) ($r['total'] ?? 0);
    if ($total === 0) return;
    if ((int) $r['selesai'] === $total) {
        $pdo->prepare("UPDATE orders SET status = 'selesai', tgl_selesai = COALESCE(tgl_selesai, CURDATE())
                       WHERE id = ? AND status NOT IN ('selesai', 'batal')")->execute([$orderId]);
    } elseif ((int) $r['jalan'] > 0) {
        $pdo->prepare("UPDATE orders SET status = 'proses', tgl_selesai = NULL
                       WHERE id = ? AND status IN ('pending', 'selesai', 'lunas')")->execute([$orderId]);
    } else {
        $pdo->prepare("UPDATE orders SET status = 'pending', tgl_selesai = NULL
                       WHERE id = ? AND status IN ('proses', 'selesai', 'lunas')")->execute([$orderId]);
    }
}
