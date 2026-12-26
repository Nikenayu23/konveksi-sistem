<?php
// ============================================================
//  tests/uji.php — Uji otomatis (black-box lewat HTTP)
//  Jalankan dari folder proyek:  php tests/uji.php
//  Memakai basis data terpisah konveksi_uji (dibuat ulang setiap kali)
//  dan server bawaan PHP di port 8099. Tidak menyentuh konveksi_db.
//  Kredensial MySQL: variabel KONVEKSI_DB_HOST/USER/PASS (bawaan root tanpa sandi).
// ============================================================
if (PHP_SAPI !== 'cli') exit("Jalankan lewat terminal.\n");
$akar = dirname(__DIR__);
$host = getenv('KONVEKSI_DB_HOST') ?: 'localhost';
$user = getenv('KONVEKSI_DB_USER') ?: 'root';
$pass = getenv('KONVEKSI_DB_PASS') ?: '';
$db   = 'konveksi_uji';

// 1. Siapkan basis data uji
$pdo = new PDO("mysql:host=$host;charset=utf8mb4", $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec("DROP DATABASE IF EXISTS `$db`");
$pdo->exec("CREATE DATABASE `$db` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$pdo->exec("USE `$db`");
foreach (['konveksi_db.sql', 'data_contoh_akun', 'data_contoh.sql'] as $f) {
    if ($f === 'data_contoh_akun') {
        $h = password_hash('Rahasia123', PASSWORD_DEFAULT);
        $pdo->prepare("INSERT INTO users (id, nama, username, password, role) VALUES (1,'Admin Uji','admin',?,'admin'),(2,'Staff Uji','staff1',?,'staff')")->execute([$h, $h]);
        continue;
    }
    $sql = preg_replace('/^\s*--.*$/m', '', file_get_contents("$akar/database/$f"));
    foreach (preg_split('/;\s*\n/', $sql) as $q) if (trim($q) !== '') $pdo->exec($q);
}

// 2. Jalankan server bawaan PHP
$port = 8099;
$env = "KONVEKSI_BASE_URL= KONVEKSI_DB_HOST=" . escapeshellarg($host) . " KONVEKSI_DB_USER=" . escapeshellarg($user) . " KONVEKSI_DB_PASS=" . escapeshellarg($pass) . " KONVEKSI_DB_NAME_APP=$db";
$proc = proc_open("exec env $env " . escapeshellarg(PHP_BINARY) . " -S 127.0.0.1:$port router.php", [1 => ['file', '/dev/null', 'w'], 2 => ['file', sys_get_temp_dir() . '/uji_server.log', 'w']], $pipa, $akar);
usleep(700000);
register_shutdown_function(fn() => proc_terminate($proc));

// 3. Pembantu HTTP
class Klien {
    private string $jar;
    function __construct(private int $port) { $this->jar = tempnam(sys_get_temp_dir(), 'cj'); }
    function minta(string $url, ?array $post = null): array {
        $c = curl_init("http://127.0.0.1:{$this->port}$url");
        curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $this->jar, CURLOPT_COOKIEFILE => $this->jar, CURLOPT_HEADER => false]);
        if ($post !== null) { curl_setopt($c, CURLOPT_POST, true); curl_setopt($c, CURLOPT_POSTFIELDS, $post); }
        $isi = curl_exec($c);
        $r = ['kode' => curl_getinfo($c, CURLINFO_HTTP_CODE), 'isi' => (string) $isi, 'ke' => (string) curl_getinfo($c, CURLINFO_REDIRECT_URL)];
        curl_close($c);
        return $r;
    }
    function token(string $url): string {
        $h = $this->minta($url)['isi'];
        return preg_match('/name="csrf_token" value="([a-f0-9]{64})"|CSRF_TOKEN = \'([a-f0-9]{64})\'/', $h, $m) ? ($m[1] ?: $m[2]) : '';
    }
}
$lulus = 0; $gagal = 0;
function tc(string $kode, string $nama, bool $ok, string $ket = ''): void {
    global $lulus, $gagal;
    $ok ? $lulus++ : $gagal++;
    printf("%-9s %-6s %s%s\n", $kode, $ok ? 'LULUS' : 'GAGAL', $nama, $ket ? " | $ket" : '');
}
$bersih = fn(array $r) => !preg_match('/(Fatal error|Warning:|Notice:|Deprecated:|Uncaught)/', $r['isi']);
$satu = function (string $sql, array $p = []) use ($pdo) { $s = $pdo->prepare($sql); $s->execute($p); return $s->fetchColumn(); };

// 4. Skenario
$tamu = new Klien($port);
tc('TC-01-01', 'Halaman dilindungi tanpa login', $tamu->minta('/dashboard')['kode'] === 302, 'dialihkan ke login');
$r = $tamu->minta('/login', ['username' => 'admin', 'password' => 'salah']);
tc('TC-01-02', 'Login dengan password salah', $r['kode'] === 200 && str_contains($r['isi'], 'salah'), 'pesan galat tampil');
$r = $tamu->minta('/login', ['username' => "admin' OR '1'='1", 'password' => 'x']);
tc('TC-01-03', 'Login dengan SQL injection', $r['kode'] === 200 && !str_contains($r['ke'], 'dashboard'), 'tetap di halaman login');

$A = new Klien($port);
$r = $A->minta('/login', ['username' => 'admin', 'password' => 'Rahasia123']);
tc('TC-01-04', 'Login admin valid', str_ends_with($r['ke'], '/dashboard'));
$S = new Klien($port);
$r = $S->minta('/login', ['username' => 'staff1', 'password' => 'Rahasia123']);
tc('TC-01-05', 'Login staff valid', str_ends_with($r['ke'], '/produksi'));
$tolak = array_filter(['/orders', '/customers', '/resellers', '/keuangan/kas', '/keuangan/gaji', '/reports'], fn($u) => $S->minta($u)['kode'] !== 403);
tc('TC-01-06', 'Staff ditolak di halaman admin (6 halaman)', !$tolak, $tolak ? implode(', ', $tolak) : '403 semua');

$hal = ['/dashboard', '/orders', '/orders/create', '/orders/detail?id=1', '/orders/edit?id=2', '/orders/produksi?id=2', '/produksi', '/produksi/detail?id=2',
        '/customers', '/customers/create', '/customers/view?id=1', '/customers/edit?id=1', '/resellers', '/resellers/create', '/resellers/view?id=1', '/resellers/edit?id=1',
        '/keuangan/kas', '/keuangan/gaji', '/reports', '/calendar', '/print/invoice?id=1'];
$rusak = array_filter($hal, function ($u) use ($A, $bersih) { $r = $A->minta($u); return $r['kode'] !== 200 || !$bersih($r); });
tc('TC-02-01', 'Semua halaman admin tampil tanpa galat PHP (' . count($hal) . ' halaman)', !$rusak, $rusak ? implode(', ', $rusak) : 'HTTP 200');
tc('TC-02-02', 'Edit order dengan catatan kosong (NULL)', ($r = $A->minta('/orders/edit?id=3'))['kode'] === 200 && $bersih($r), 'perbaikan e(?string)');
tc('TC-02-03', 'URL file lama /pages/...php tetap terbuka', $A->minta('/pages/orders/detail.php?id=1')['kode'] === 200);
tc('TC-02-04', 'File konfigurasi tidak dapat dibuka lewat URL', $A->minta('/config/database.php')['kode'] === 404);

$t = $A->token('/customers/create');
$n = (int) $satu('SELECT COUNT(*) FROM customers');
$A->minta('/api/customer', ['action' => 'create', 'nama' => 'Pelanggan Uji', 'telp' => '0800', 'alamat' => 'Bekasi']);
tc('TC-03-01', 'Simpan pelanggan tanpa token CSRF', (int) $satu('SELECT COUNT(*) FROM customers') === $n, 'ditolak');
$A->minta('/api/customer', ['csrf_token' => $t, 'action' => 'create', 'nama' => 'Pelanggan Uji', 'telp' => '0800', 'alamat' => 'Bekasi']);
tc('TC-03-02', 'Simpan pelanggan valid', (int) $satu('SELECT COUNT(*) FROM customers') === $n + 1);
$A->minta('/api/customer', ['csrf_token' => $t, 'action' => 'create', 'nama' => '', 'telp' => '', 'alamat' => '']);
tc('TC-03-03', 'Simpan pelanggan tanpa nama', (int) $satu('SELECT COUNT(*) FROM customers') === $n + 1, 'ditolak');
$A->minta('/api/customer', ['csrf_token' => $t, 'action' => 'delete', 'id' => 1]);
tc('TC-03-04', 'Hapus pelanggan yang masih punya order', (int) $satu('SELECT COUNT(*) FROM customers WHERE id = 1') === 1, 'ditolak');

$tmp = tempnam(sys_get_temp_dir(), 'png');
imagepng(imagecreatetruecolor(20, 20), $tmp);
$php = tempnam(sys_get_temp_dir(), 'php');
file_put_contents($php, '<?php echo 1;');
$kode = $satu("SELECT CONCAT('ORD-', YEAR(CURDATE()), '-', LPAD(COALESCE(MAX(CAST(RIGHT(kode_order,3) AS UNSIGNED)),0)+1,3,'0')) FROM orders WHERE kode_order LIKE CONCAT('ORD-', YEAR(CURDATE()), '-%')");
$order = fn(array $tambah) => $A->minta('/api/order', $tambah + ['csrf_token' => $t, 'action' => 'create', 'customer_id' => 2, 'nama_produk' => 'Kemeja Uji', 'qty' => 10, 'harga_jual' => 100000, 'hpp' => 70000,
    'dp' => 300000, 'status' => 'pending', 'payment_status' => 'dp', 'tgl_masuk' => date('Y-m-d'), 'tgl_deadline' => date('Y-m-d', strtotime('+20 days')), 'size_list' => '[{"qty":10,"size":"L","surcharge":0}]']);
$r = $order(['kode_order' => $kode, 'design_files[0]' => new CURLFile($tmp, 'image/png', 'desain.png')]);
$id = (int) $satu('SELECT id FROM orders WHERE kode_order = ?', [$kode]);
tc('TC-04-01', 'Buat order valid dengan desain PNG', $id > 0 && str_contains($r['ke'], 'detail'), $kode);
$f = json_decode((string) $satu('SELECT design_files FROM orders WHERE id = ?', [$id]), true)[0] ?? '';
tc('TC-04-02', 'Desain tersimpan dan hanya dapat diunduh setelah login', $f && $A->minta("/uploads/designs/$f")['kode'] === 200 && (new Klien($port))->minta("/uploads/designs/$f")['kode'] === 302);
$kode2 = preg_replace_callback('/\d{3}$/', fn($m) => sprintf('%03d', $m[0] + 1), $kode);
$order(['kode_order' => $kode2, 'design_files[0]' => new CURLFile($php, 'image/png', 'shell.php')]);
$f2 = (string) $satu('SELECT design_files FROM orders WHERE kode_order = ?', [$kode2]);
tc('TC-04-03', 'Unggah shell.php sebagai desain', !str_contains($f2, '.php'), 'file ditolak');
$sisa = (float) $satu('SELECT sisa_bayar FROM orders WHERE id = ?', [$id]);
tc('TC-04-04', 'Sisa bayar dihitung otomatis', abs($sisa - 700000) < 1, 'Rp1.000.000 - DP Rp300.000');
if ($f) @unlink("$akar/uploads/designs/$f");

$tp = $S->token('/produksi/detail?id=2');
$r = $S->minta('/api/produksi', ['csrf_token' => $tp, 'action' => 'update_tahap', 'order_id' => 2, 'tahap' => 'jahit', 'status' => 'selesai']);
tc('TC-05-01', 'Staff memperbarui tahap produksi', $satu("SELECT status FROM order_produksi WHERE order_id = 2 AND tahap = 'jahit'") === 'selesai', trim($r['isi']));
$r = $S->minta('/api/produksi', ['action' => 'update_tahap', 'order_id' => 2, 'tahap' => 'qc', 'status' => 'selesai']);
tc('TC-05-02', 'Perbarui tahap tanpa token CSRF', $satu("SELECT status FROM order_produksi WHERE order_id = 2 AND tahap = 'qc'") === 'belum', 'ditolak');

$te = $A->token('/orders/edit?id=2');
$sl = (string) $satu('SELECT size_list FROM orders WHERE id = 2');
$dasar = ['nama_produk' => 'PDH Himpunan', 'qty' => 30, 'harga_jual' => 150000, 'hpp' => 105000, 'status' => 'proses', 'tgl_masuk' => '2026-12-05', 'tgl_deadline' => '2027-01-05', 'size_list' => $sl, 'nama_bahan' => 'American Drill'];
$A->minta('/orders/edit?id=2', $dasar + ['dp' => 4500000, 'payment_status' => 'lunas']);
tc('TC-06-01', 'Edit order tanpa token CSRF', $satu('SELECT payment_status FROM orders WHERE id = 2') === 'dp', 'ditolak');
$kas = (int) $satu('SELECT COUNT(*) FROM kas');
$A->minta('/orders/edit?id=2', $dasar + ['csrf_token' => $te, 'dp' => 4500000, 'payment_status' => 'lunas']);
tc('TC-06-02', 'Pelunasan order mencatat kas otomatis', $satu('SELECT payment_status FROM orders WHERE id = 2') === 'lunas' && (int) $satu('SELECT COUNT(*) FROM kas') === $kas + 1);

// --- Kebutuhan Must tambahan (setiap kebutuhan prioritas tinggi punya test case) ---
tc('TC-04-05', 'Kode order otomatis berformat ORD-tahun-nomor', (bool) preg_match('/^ORD-\d{4}-\d{3}$/', (string) $satu('SELECT kode_order FROM orders WHERE id = ?', [$id])));
$n = (int) $satu('SELECT COUNT(*) FROM orders');
$order(['kode_order' => 'ORD-2099-901', 'customer_id' => 0]);
$order(['kode_order' => 'ORD-2099-902', 'nama_produk' => '']);
$order(['kode_order' => 'ORD-2099-903', 'tgl_deadline' => '']);
tc('TC-04-06', 'Order tanpa pelanggan, nama produk, atau deadline ditolak', (int) $satu('SELECT COUNT(*) FROM orders') === $n, '3 percobaan ditolak');
$order(['kode_order' => 'ORD-2099-904', 'reseller_id' => 1, 'harga_reseller' => '']);
tc('TC-04-07', 'Order reseller tanpa harga reseller ditolak', (int) $satu('SELECT COUNT(*) FROM orders') === $n);
$kas0 = (int) $satu('SELECT COUNT(*) FROM kas');
$order(['kode_order' => 'ORD-2099-905', 'qty' => 10, 'harga_jual' => 100000, 'hpp' => 70000, 'dp' => 1000000]);
$idL = (int) $satu("SELECT id FROM orders WHERE kode_order = 'ORD-2099-905'");
$kasL = (float) $satu("SELECT jumlah FROM kas WHERE order_id = ? AND kategori = 'Profit Order'", [$idL]);
tc('TC-04-08', 'Order dengan DP = total langsung lunas dan kas = 10% profit', $satu('SELECT payment_status FROM orders WHERE id = ?', [$idL]) === 'lunas' && abs($kasL - 30000) < 1, 'profit Rp300.000 → kas Rp30.000');
$A->minta('/api/order', ['csrf_token' => $t, 'action' => 'delete', 'id' => $idL]);
tc('TC-04-09', 'Hapus order', (int) $satu('SELECT COUNT(*) FROM orders WHERE id = ?', [$idL]) === 0);
$A->minta('/api/customer', ['csrf_token' => $t, 'action' => 'update', 'id' => 2, 'nama' => 'Himpunan Diubah', 'telp' => '0800-9', 'alamat' => 'Cikarang']);
tc('TC-03-05', 'Ubah data pelanggan', $satu('SELECT nama FROM customers WHERE id = 2') === 'Himpunan Diubah');
$A->minta('/orders/produksi?id=' . $id);
$jml = (int) $satu('SELECT COUNT(*) FROM order_produksi WHERE order_id = ?', [$id]);
$tahapUji = $satu("SELECT GROUP_CONCAT(tahap ORDER BY id) FROM order_produksi WHERE order_id = ?", [$id]);
tc('TC-05-03', 'Tujuh tahap produksi dan token dibuat untuk order baru', $jml === 7 && strlen((string) $satu('SELECT track_token FROM orders WHERE id = ?', [$id])) === 48, (string) $tahapUji);
$tp = $S->token('/produksi/detail?id=' . $id);
foreach (explode(',', (string) $tahapUji) as $th) $S->minta('/api/produksi', ['csrf_token' => $tp, 'action' => 'update_tahap', 'order_id' => $id, 'tahap' => $th, 'status' => 'selesai']);
tc('TC-05-04', 'Order otomatis selesai saat semua tahap selesai', $satu('SELECT status FROM orders WHERE id = ?', [$id]) === 'selesai');
$L = new Klien($port);
$L->minta('/login', ['username' => 'staff1', 'password' => 'Rahasia123']);
$L->minta('/logout');
tc('TC-01-07', 'Logout mengakhiri sesi', $L->minta('/produksi')['kode'] === 302, 'halaman produksi kembali meminta login');

$tok = (string) $satu('SELECT track_token FROM orders WHERE id = 2');
$r = $tamu->minta('/track?token=' . urlencode($tok));
tc('TC-07-01', 'Pelacakan dengan token valid', $r['kode'] === 200 && str_contains($r['isi'], 'ORD-2026-002'));
tc('TC-07-02', 'Pelacakan dengan token salah', $tamu->minta('/track?token=salah')['kode'] === 404);
tc('TC-07-03', 'Halaman pelacakan tidak menampilkan HPP', !preg_match('/\bHPP\b|105\.000/', $r['isi']));
tc('TC-07-04', 'Halaman yang tidak ada', $tamu->minta('/tidak-ada')['kode'] === 404);

$total = $lulus + $gagal;
echo "\n$lulus/$total test case lulus.\n";
exit($gagal ? 1 : 0);
