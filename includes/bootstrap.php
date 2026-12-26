<?php
// Pesan teknis tidak pernah tampil ke pengguna; semuanya masuk ke logs/app.log (AUD-07).
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');
date_default_timezone_set('Asia/Jakarta');
mb_internal_encoding('UTF-8');

require __DIR__ . '/aturan.php';
require __DIR__ . '/awan.php';
// Di Vercel disk tidak bisa ditulisi; catatan galat masuk ke log Vercel (stderr).
if (!AWAN) ini_set('error_log', __DIR__ . '/../logs/app.log');

set_exception_handler(function (Throwable $e) {
    error_log((string) $e);
    halamanGalat(500, 'Terjadi gangguan pada sistem. Silakan coba lagi atau hubungi admin.');
});

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'self'; frame-ancestors 'none'; form-action 'self'; base-uri 'none'");

session_name('konveksi_sesi');
$aman = !empty($_SERVER['HTTPS']) || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
session_set_cookie_params(['path' => BASE . '/', 'httponly' => true, 'samesite' => 'Lax', 'secure' => $aman]);
ini_set('session.use_strict_mode', '1');
if (AWAN) session_set_save_handler(new SesiDatabase(), true);
session_start();

function db(): PDO
{
    static $pdo;
    if (!$pdo) {
        $c = require __DIR__ . '/../config/database.php';
        $opsi = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ];
        // Database online (TiDB Cloud, Aiven, dll.) mewajibkan koneksi TLS.
        if ($c['ssl']) {
            $ca = class_exists('Pdo\\Mysql') ? Pdo\Mysql::ATTR_SSL_CA : PDO::MYSQL_ATTR_SSL_CA;
            foreach (['/etc/pki/tls/certs/ca-bundle.crt', '/etc/ssl/certs/ca-certificates.crt', '/etc/ssl/cert.pem'] as $f) {
                if (is_file($f)) { $opsi[$ca] = $f; break; }
            }
        }
        $dsn = "mysql:host={$c['host']};port={$c['port']};charset=utf8mb4";
        try {
            $pdo = new PDO("$dsn;dbname={$c['name']}", $c['user'], $c['pass'], $opsi);
        } catch (PDOException $e) {
            // Di hosting: database belum dibuat (galat 1049), buat otomatis lalu sambung ulang.
            if (!AWAN || ($e->errorInfo[1] ?? 0) != 1049 || !preg_match('/^[A-Za-z0-9_]+$/', $c['name'])) throw $e;
            (new PDO($dsn, $c['user'], $c['pass'], $opsi))->exec("CREATE DATABASE IF NOT EXISTS `{$c['name']}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
            $pdo = new PDO("$dsn;dbname={$c['name']}", $c['user'], $c['pass'], $opsi);
        }
    }
    return $pdo;
}
function q(string $sql, array $p = []): PDOStatement
{
    $s = db()->prepare($sql);
    $s->execute($p);
    return $s;
}
function e($s): string { return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function url(string $p = ''): string { return BASE . '/' . $p; }
function rp($n): string { return ($n < 0 ? '-' : '') . 'Rp' . number_format(abs((float) $n), 0, ',', '.'); }
function tgl(?string $d): string { return $d ? date('d/m/Y', strtotime($d)) : '-'; }
/** Nilai teks dari formulir. Nilai berbentuk larik dianggap kosong. */
function masukan(array $sumber, string $k): string { return is_string($sumber[$k] ?? null) ? trim($sumber[$k]) : ''; }

function pengguna(): ?array { return $_SESSION['user'] ?? null; }
function mauJson(): bool { return strpos($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') !== false; }
function kirimJson(int $kode, array $isi): void
{
    http_response_code($kode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($isi, JSON_UNESCAPED_UNICODE);
    exit;
}
function alihkan(string $p): void { header('Location: ' . url($p), true, 303); exit; }
function halamanGalat(int $kode, string $pesan): void
{
    if (mauJson()) kirimJson($kode, ['ok' => false, 'pesan' => [$pesan]]);
    http_response_code($kode);
    $judul = "Galat $kode";
    require __DIR__ . '/galat.php';
    exit;
}
function wajibLogin(string ...$peran): array
{
    $u = pengguna();
    if (!$u) {
        if (mauJson()) kirimJson(401, ['ok' => false, 'pesan' => ['Silakan login.']]);
        alihkan('login');
    }
    if ($peran && !in_array($u['role'], $peran, true)) halamanGalat(403, 'Akses ditolak. Halaman ini hanya untuk admin.');
    return $u;
}
function csrf(): string { return $_SESSION['csrf'] ??= bin2hex(random_bytes(32)); }
function inputCsrf(): string { return '<input type="hidden" name="csrf" value="' . csrf() . '">'; }
function wajibPost(): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') halamanGalat(405, 'Metode tidak diizinkan.');
    if (!hash_equals(csrf(), masukan($_POST, 'csrf'))) halamanGalat(403, 'Sesi formulir tidak valid. Muat ulang halaman lalu coba lagi.');
}
function berhasil(string $pesan, string $ke, array $data = []): void
{
    if (mauJson()) kirimJson(200, ['ok' => true, 'pesan' => [$pesan]] + $data);
    $_SESSION['flash'] = ['ok', [$pesan]];
    alihkan($ke);
}
function tolak(array $pesan, string $ke): void
{
    if (mauJson()) kirimJson(422, ['ok' => false, 'pesan' => $pesan]);
    $_SESSION['flash'] = ['galat', $pesan];
    $_SESSION['lama'] = $_POST;
    alihkan($ke);
}
/** Isian terakhir yang ditolak, agar pengguna tidak mengetik ulang. */
function ambilLama(): array { $l = $_SESSION['lama'] ?? []; unset($_SESSION['lama']); return $l; }
function kepala(string $judul, string $aktif = ''): void { require __DIR__ . '/kepala.php'; }
function kaki(): void { echo pengguna() ? '</main></div></body></html>' : '</main></body></html>'; }
/** Tahap order dalam urutan produksi; tahap yang belum tercatat dianggap belum. */
function tahapOrder(int $id): array
{
    $s = q('SELECT tahap, status FROM order_stages WHERE order_id = ?', [$id])->fetchAll(PDO::FETCH_KEY_PAIR);
    return array_map(fn($t) => $s[$t] ?? 'belum', array_combine(array_keys(TAHAP), array_keys(TAHAP)));
}
/** Kemajuan tujuh tahap digambar sebagai benang jahitan. */
function benang(array $s): string
{
    $jadi = count(array_keys($s, 'selesai', true));
    $kini = array_keys($s, 'proses', true);
    $ket = $jadi === count(TAHAP) ? 'Semua tahap selesai' : ($kini ? implode(', ', array_map(fn($t) => TAHAP[$t], $kini)) . ' sedang dikerjakan' : ($jadi ? 'Menunggu tahap berikutnya' : 'Belum mulai'));
    $h = '<div><ol class="benang" aria-hidden="true">';
    foreach ($s as $t => $k) $h .= "<li class=\"$k\" title=\"" . TAHAP[$t] . '"></li>';
    return $h . "</ol><p class=\"kini\">$jadi dari " . count(TAHAP) . " tahap. $ket</p></div>";
}
function sisaHari(string $d): string
{
    $n = (int) round((strtotime($d) - strtotime(date('Y-m-d'))) / 86400);
    return $n < 0 ? 'Terlambat ' . -$n . ' hari' : ($n === 0 ? 'Hari ini' : "$n hari lagi");
}
