<?php
// Menjalankan 41 test case (TC-01-01 s.d. TC-06-04) pada basis data terpisah "konveksi_uji".
// Pakai: php tests/uji.php          Basis data konveksi_uji DIHAPUS dan dibuat ulang.
if (PHP_SAPI !== 'cli') exit;
$akar = dirname(__DIR__);
$c = require "$akar/config/database.php";
const DBU = 'konveksi_uji';
$pdo = new PDO("mysql:host={$c['host']};port={$c['port']};charset=utf8mb4", $c['user'], $c['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$pdo->exec('DROP DATABASE IF EXISTS ' . DBU . '; CREATE DATABASE ' . DBU . ' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci; USE ' . DBU);
$impor = null;
try { $pdo->exec(file_get_contents("$akar/database/konveksi_db.sql")); } catch (PDOException $x) { exit('Impor skema gagal: ' . $x->getMessage() . "\n"); }
$pdo = new PDO("mysql:host={$c['host']};port={$c['port']};dbname=" . DBU . ';charset=utf8mb4', $c['user'], $c['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$sandi = bin2hex(random_bytes(8));
foreach (['admin', 'staff'] as $r) $pdo->prepare('INSERT INTO users (username, nama, password_hash, role) VALUES (?, ?, ?, ?)')->execute(["uji_$r", "Uji $r", password_hash($sandi, PASSWORD_DEFAULT), $r]);

$port = 8097; $env = getenv();
foreach (['HOST' => 'host', 'PORT' => 'port', 'USER' => 'user', 'PASS' => 'pass'] as $k => $v) $env["KONVEKSI_DB_$k"] = $c[$v];
$env['KONVEKSI_DB_NAME'] = DBU;
$srv = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", basename($akar) . '/router.php'], [['pipe', 'r'], ['file', "$akar/logs/server_uji.log", 'w'], ['file', "$akar/logs/server_uji.log", 'a']], $pp, dirname($akar), $env);
register_shutdown_function(fn() => proc_terminate($srv));
for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', $port); $i++) usleep(100000);

$U = "http://127.0.0.1:$port/" . basename($akar) . '/';
class Klien {
    private $jar; public $csrf = '';
    function __construct(private string $U) { $this->jar = tempnam(sys_get_temp_dir(), 'kv'); }
    function minta(string $p, ?array $post = null, bool $json = false): array {
        $h = curl_init($this->U . $p);
        curl_setopt_array($h, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_COOKIEJAR => $this->jar, CURLOPT_COOKIEFILE => $this->jar, CURLOPT_HTTPHEADER => $json ? ['Accept: application/json'] : []]);
        if ($post !== null) curl_setopt($h, CURLOPT_POSTFIELDS, array_filter($post, fn($x) => is_object($x)) ? $post : http_build_query($post));
        $r = curl_exec($h); $n = curl_getinfo($h, CURLINFO_HEADER_SIZE); $k = curl_getinfo($h, CURLINFO_HTTP_CODE);
        curl_setopt($h, CURLOPT_COOKIELIST, 'FLUSH'); unset($h);
        $b = substr($r, $n);
        if (preg_match('/name="csrf" value="([a-f0-9]+)"/', $b, $m)) $this->csrf = $m[1];
        preg_match('/^Location: (.+)$/mi', substr($r, 0, $n), $l);
        return ['kode' => $k, 'isi' => $b, 'ke' => trim($l[1] ?? ''), 'json' => $json ? json_decode($b, true) : null];
    }
    function api(string $p, array $d): array { return $this->minta("api/$p.php", $d + ['csrf' => $this->csrf], true); }
    function masuk(string $u, string $s): array { $this->minta('login'); $r = $this->minta('login', ['username' => $u, 'password' => $s, 'csrf' => $this->csrf]); $this->minta('produksi'); $this->minta(''); return $r; }
}
$hasil = [];
function tc(string $id, string $nama, bool $ok, string $aktual): void { global $hasil; $hasil[] = [$id, $nama, $ok, $aktual]; printf("%-9s %-6s %s | %s\n", $id, $ok ? 'LULUS' : 'GAGAL', $nama, $aktual); }
$satu = fn(string $s, array $p = []) => (function () use ($pdo, $s, $p) { $q = $pdo->prepare($s); $q->execute($p); return $q->fetchColumn(); })();
$bocor = fn(string $s) => (bool) preg_match('/SQLSTATE|PDOException|Fatal error|Stack trace|\.php on line/i', $s);
$pesan = fn(array $r) => $r['kode'] . ': ' . mb_strimwidth(implode(' ', $r['json']['pesan'] ?? [trim(strip_tags($r['isi']))]), 0, 90, '…');
$tamu = new Klien($U); $A = new Klien($U); $S = new Klien($U);

// UC-01
$r = $tamu->minta('pesanan'); tc('TC-01-01', 'Akses halaman admin tanpa login', $r['kode'] === 303 && str_ends_with($r['ke'], '/login'), "{$r['kode']} ke login");
$r = $tamu->minta('login.php'); $la = $A->masuk('uji_admin', $sandi); $ls = $S->masuk('uji_staff', $sandi);
$k = new Klien($U); $k->masuk('uji_staff', $sandi); $k->minta('logout', ['csrf' => $k->csrf]); $sesudah = $k->minta('');
tc('TC-01-02', 'Halaman login tersedia', $r['kode'] === 200 && str_contains($r['isi'], 'name="password"') && $la['kode'] === 303 && $sesudah['kode'] === 303, 'Form tampil, login dan logout berhasil');
$r = $S->minta('pesanan'); tc('TC-01-03', 'Staff membuka halaman khusus admin', $r['kode'] === 403, (string) $r['kode']);
$r = $A->api('customer', ['aksi' => 'simpan', 'nama' => 'Pelanggan Uji']); $P = $r['json']['id'];
$dasar = ['aksi' => 'simpan', 'customer_id' => $P, 'nama_produk' => 'Kaos', 'nama_bahan' => 'Cotton', 'kode_warna' => 'Navy', 'qty' => 10, 'hpp' => '46.000', 'harga_jual' => '50.000', 'dp' => '0', 'tgl_masuk' => '2026-12-01', 'tgl_deadline' => '2026-12-20'];
$O1 = $A->api('order', $dasar); $id1 = $O1['json']['id'] ?? 0;
$r = $S->api('order', ['aksi' => 'hapus', 'id' => $id1]); tc('TC-01-04', 'Staff memanggil API hapus order', $r['kode'] === 403 && $satu('SELECT COUNT(*) FROM orders WHERE id = ?', [$id1]) == 1, "{$r['kode']}, order tetap ada");
$n = $satu('SELECT COUNT(*) FROM customers'); $r = $A->minta('api/customer.php', ['aksi' => 'simpan', 'nama' => 'Tanpa Token'], true); tc('TC-01-05', 'POST tanpa token CSRF', $r['kode'] === 403 && $n == $satu('SELECT COUNT(*) FROM customers'), "{$r['kode']}, data tidak tersimpan");
// UC-02
$r = $A->minta('api/customer.php', ['aksi' => 'simpan', 'nama' => 'Valid', 'telepon' => '08123', 'csrf' => $A->csrf]); tc('TC-02-01', 'Tambah pelanggan data valid', $r['kode'] === 303 && str_contains($r['ke'], 'pelanggan/detail?id='), 'Tersimpan, ke halaman detail');
$r = $A->api('customer', ['aksi' => 'simpan', 'nama' => ' ']); tc('TC-02-02', 'Tambah pelanggan tanpa nama', $r['kode'] === 422, $pesan($r));
$r = $A->api('customer', ['aksi' => 'simpan', 'nama' => '<script>alert(1)</script>']); $h = $A->minta('pelanggan/detail?id=' . $r['json']['id'])['isi']; tc('TC-02-03', 'Nama pelanggan berisi tag HTML', !str_contains($h, '<script>') && str_contains($h, '&lt;script&gt;'), 'Teks ter-escape');
$r = $A->api('customer', ['aksi' => 'hapus', 'id' => $P]); tc('TC-02-04', 'Hapus pelanggan dengan order aktif', $r['kode'] === 422 && str_contains($pesan($r), 'aktif'), $pesan($r));
$P2 = $A->api('customer', ['aksi' => 'simpan', 'nama' => 'Riwayat'])['json']['id']; $o2 = $A->api('order', ['customer_id' => $P2] + $dasar)['json']['id'];
foreach (['potong', 'sablon', 'jahit', 'obras', 'finishing', 'qc', 'packing'] as $t) $akhir = $S->api('produksi', ['order_id' => $o2, 'tahap' => $t, 'status' => 'selesai']);
$r = $A->api('customer', ['aksi' => 'hapus', 'id' => $P2]); tc('TC-02-05', 'Hapus pelanggan dengan order selesai', $r['kode'] === 422 && !$bocor($r['isi']) && $akhir['json']['status_order'] === 'selesai' && $satu('SELECT COUNT(*) FROM customers WHERE id = ?', [$P2]) == 1, $pesan($r));
// UC-03
$o = fn(array $u) => $A->api('order', $u + $dasar);
tc('TC-03-01', 'Buat order valid (skema dump SQL)', $O1['kode'] === 200 && $satu('SELECT nama_bahan FROM orders WHERE id = ?', [$id1]) === 'Cotton', 'Order tersimpan pada skema impor bersih');
$r = $o(['nama_produk' => '']); tc('TC-03-02', 'Order tanpa nama produk', $r['kode'] === 422, $pesan($r));
$r = $o(['tgl_deadline' => '']); tc('TC-03-03', 'Order tanpa deadline', $r['kode'] === 422, $pesan($r));
$r = $o(['qty' => 1]); $r0 = $o(['qty' => 0]); tc('TC-03-04', 'Qty batas bawah (1)', $r['kode'] === 200 && $r0['kode'] === 422, 'Qty 1 diterima, qty 0 ditolak');
$r = $o(['harga_jual' => '-50000']); tc('TC-03-05', 'Harga jual negatif', $r['kode'] === 422, $pesan($r));
$n = $satu('SELECT COUNT(*) FROM kas'); $r = $o(['harga_jual' => '100.000', 'dp' => '5.000.000']); $rb = $o(['dp' => '500.001']); tc('TC-03-06', 'DP lebih besar dari total', $r['kode'] === 422 && $rb['kode'] === 422 && $n == $satu('SELECT COUNT(*) FROM kas'), $pesan($r));
$r = $o(['is_reseller' => 1]); tc('TC-03-07', 'Reseller tanpa harga reseller', $r['kode'] === 422, $pesan($r));
$r = $o(['dp' => '500.000']); $i = $r['json']['id'] ?? 0; $kas = (float) $satu('SELECT jumlah FROM kas WHERE order_id = ?', [$i]); tc('TC-03-08', 'DP sama dengan total (batas lunas)', $satu('SELECT payment_status FROM orders WHERE id = ?', [$i]) === 'lunas' && $kas === 40000.0, 'Lunas, kas profit ' . number_format($kas, 0, ',', '.')); $lunas = $i;
$r = $o(['status' => 'hacked']); tc('TC-03-09', 'Status di luar daftar', $r['kode'] === 422 && !$bocor($r['isi']), $pesan($r));
$r = $o(['tgl_masuk' => '2026-12-20', 'tgl_deadline' => '2026-12-01']); $rb = $o(['tgl_masuk' => '2026-12-20']); tc('TC-03-10', 'Deadline sebelum tanggal masuk', $r['kode'] === 422 && $rb['kode'] === 200, $pesan($r));
$tmp = tempnam(sys_get_temp_dir(), 'up'); file_put_contents($tmp, '<?php echo 1;'); $jml = fn() => count(glob("$akar/uploads/*.*")); $n = $jml();
$r = $o(['desain' => new CURLFile($tmp, 'application/x-php', 'shell.php')]); $r2 = $o(['desain' => new CURLFile($tmp, 'image/png', 'shell.png')]); tc('TC-03-11', 'Unggah shell.php sebagai desain', $r['kode'] === 422 && $r2['kode'] === 422 && $n === $jml(), $pesan($r));
file_put_contents($tmp, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));
$r = $o(['desain' => new CURLFile($tmp, 'image/png', 'desain.png')]); $f = $satu('SELECT desain FROM orders WHERE id = ?', [$r['json']['id'] ?? 0]); tc('TC-03-12', 'Unggah PNG valid', $f && $A->minta("uploads/$f")['kode'] === 200, 'Berkas tersimpan dan dapat dibuka'); if ($f) unlink("$akar/uploads/$f"); unlink($tmp);
$r = $o(['nama_produk' => '<b>Kaos</b>']); $h = $A->minta('pesanan/detail?id=' . $r['json']['id'])['isi']; tc('TC-03-13', 'Nama produk berisi tag HTML', !str_contains($h, '<b>Kaos') && str_contains($h, '&lt;b&gt;'), 'Teks ter-escape');
$kd = $satu('SELECT kode_order FROM orders WHERE id = ?', [$id1]); $r = $o(['kode_order' => $kd]); $kb = $satu('SELECT kode_order FROM orders WHERE id = ?', [$r['json']['id'] ?? 0]); tc('TC-03-14', 'Kode order duplikat', $kb && $kb !== $kd, "$kd menjadi $kb");
$r = $o(['ukuran' => ['XXL'], 'ukuran_qty' => ['4'], 'ukuran_biaya' => ['5.000']]); $s = (float) $satu('SELECT total_surcharge FROM orders WHERE id = ?', [$r['json']['id'] ?? 0]); tc('TC-03-15', 'Biaya tambahan ukuran', $s === 20000.0, 'total_surcharge ' . number_format($s, 0, ',', '.'));
// UC-04
$baru = $o(['password_resi' => 'resi-awal'])['json']['id'];
$r = $S->api('produksi', ['order_id' => $baru, 'tahap' => 'jahit', 'status' => 'proses']); tc('TC-04-01', 'Staff memperbarui tahap valid', $r['kode'] === 200 && $satu("SELECT status FROM order_stages WHERE order_id = ? AND tahap = 'jahit'", [$baru]) === 'proses', $pesan($r));
$r = $S->api('produksi', ['order_id' => $baru, 'tahap' => 'terbang', 'status' => 'selesai']); tc('TC-04-02', 'Tahap tidak dikenal', $r['kode'] === 422, $pesan($r));
$r = $S->api('produksi', ['order_id' => $baru, 'tahap' => 'potong', 'status' => 'beres']); tc('TC-04-03', 'Status tahap tidak dikenal', $r['kode'] === 422, $pesan($r));
$l = $satu('SELECT password_resi FROM orders WHERE id = ?', [$baru]); $S->api('produksi', ['order_id' => $baru, 'tahap' => 'jahit', 'status' => 'selesai', 'password_resi' => 'diganti']); tc('TC-04-04', 'Staff menimpa password resi', $l && $l === $satu('SELECT password_resi FROM orders WHERE id = ?', [$baru]), 'Nilai tetap');
$x = $o([])['json']['id']; $r = $S->api('produksi', ['order_id' => $x, 'tahap' => 'potong', 'status' => 'selesai']); tc('TC-04-05', 'Satu tahap selesai pada order baru', $satu('SELECT status FROM orders WHERE id = ?', [$x]) === 'proses' && $satu('SELECT tgl_selesai FROM orders WHERE id = ?', [$x]) === null, 'Status proses, tgl_selesai kosong');
// UC-05
$kk = fn(array $u) => $A->api('kas', $u + ['aksi' => 'simpan', 'tanggal' => '2026-12-05', 'kategori' => 'Benang', 'jumlah' => '1.500.000']);
$r = $kk([]); tc('TC-05-01', 'Kas keluar valid format ribuan', (float) $satu('SELECT jumlah FROM kas WHERE id = ?', [$r['json']['id'] ?? 0]) === 1500000.0, 'Tersimpan 1.500.000');
$r = $kk(['jumlah' => '0']); tc('TC-05-02', 'Kas keluar jumlah 0', $r['kode'] === 422, $pesan($r));
$r = $kk(['jumlah' => '-1000']); tc('TC-05-03', 'Kas keluar jumlah negatif', $r['kode'] === 422, $pesan($r));
$r = $kk(['tanggal' => '2026-02-30']); tc('TC-05-04', 'Tanggal tidak ada (30 Feb)', $r['kode'] === 422, $pesan($r));
$r = $kk(['kategori' => str_repeat('a', 100)]); tc('TC-05-05', 'Kategori tepat 100 karakter', $r['kode'] === 200, $pesan($r));
$r = $kk(['kategori' => str_repeat('a', 101)]); tc('TC-05-06', 'Kategori 101 karakter', $r['kode'] === 422 && !$bocor($r['isi']), $pesan($r));
$r = $A->api('kas', ['aksi' => 'hapus', 'id' => $satu('SELECT id FROM kas WHERE order_id = ?', [$lunas])]); tc('TC-05-07', 'Hapus kas masuk otomatis dari order', $r['kode'] === 422 && $satu('SELECT COUNT(*) FROM kas WHERE order_id = ?', [$lunas]) == 1, $pesan($r));
// UC-06
$tk = $satu('SELECT token FROM orders WHERE id = ?', [$x]); $r = $tamu->minta("track?token=$tk"); $lacak = $r['isi']; tc('TC-06-01', 'Tracking dengan token valid', $r['kode'] === 200 && str_contains($lacak, 'Potong'), 'Progres tampil');
$r = $tamu->minta('track?token=' . str_repeat('0', 32)); tc('TC-06-02', 'Tracking dengan token salah', $r['kode'] === 404, '404');
$r = $tamu->minta('track?token=' . urlencode("' OR '1'='1")); tc('TC-06-03', 'Tracking dengan SQL injection', $r['kode'] === 404 && !$bocor($r['isi']), '404, tanpa kebocoran');
tc('TC-06-04', 'Tracking tidak membocorkan HPP', !preg_match('/hpp|46\.?000|50\.?000|harga/i', $lacak), 'Tidak ada data HPP');
// Pemeriksaan tambahan di luar 41 test case
$tambah = ['Password resi diminta di halaman pelacakan' => str_contains($tamu->minta('track?token=' . $satu('SELECT token FROM orders WHERE id = ?', [$baru]))['isi'], 'name="password_resi"')];
foreach (['config/database.php', 'logs/app.log', 'database/konveksi_db.sql', 'tests/uji.php', '.gitignore'] as $p) $tambah["$p tidak dapat dibuka dari web"] = $tamu->minta($p)['kode'] === 404;
foreach (['', 'pelanggan', 'pelanggan/form', "pelanggan/detail?id=$P", 'pesanan', 'pesanan/form', "pesanan/form?id=$id1", "pesanan/detail?id=$id1", 'produksi', "produksi/detail?id=$id1", 'kas', 'kas/form'] as $p) $tambah["Halaman /$p terbuka tanpa galat"] = $A->minta($p)['kode'] === 200;
$e = $A->api('order', ['aksi' => 'simpan', 'id' => $lunas, 'dp' => '0'] + $dasar); $tambah['Ubah order lunas menjadi belum bayar menghapus kas otomatis'] = $e['kode'] === 200 && !$satu('SELECT COUNT(*) FROM kas WHERE order_id = ?', [$lunas]);
$A->api('order', ['aksi' => 'lunasi', 'id' => $lunas]); $tambah['Pelunasan mencatat kas satu kali'] = $satu('SELECT COUNT(*) FROM kas WHERE order_id = ?', [$lunas]) == 1;
$k = new Klien($U); for ($i = 0; $i < 5; $i++) $k->masuk('uji_staff', 'salah'); $tambah['Akun terkunci setelah 5 kali salah'] = $k->masuk('uji_staff', $sandi)['kode'] === 401;
foreach ($tambah as $n => $ok) if (!$ok) echo "GAGAL tambahan: $n\n";
$lulus = count(array_filter($hasil, fn($h) => $h[2]));
$galatLog = is_file("$akar/logs/app.log") ? trim(file_get_contents("$akar/logs/app.log")) : '';
echo "\n$lulus/" . count($hasil) . ' test case lulus, ' . count(array_filter($tambah)) . '/' . count($tambah) . ' pemeriksaan tambahan lulus, isi logs/app.log: ' . ($galatLog === '' ? 'kosong' : "ADA\n$galatLog") . "\n";
exit($lulus === count($hasil) && !in_array(false, $tambah, true) ? 0 : 1);
