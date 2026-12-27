<?php
// ============================================================
//  pages/data_awal.php — Isi data awal FIKTIF (sekali klik)
//  Hanya admin, hanya selama tabel customers dan orders masih kosong.
//  Untuk demo/presentasi; bukan data pelanggan asli.
// ============================================================
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
requireAdmin();
$pdo  = getDB();
$user = currentUser();

$kosong = (int) $pdo->query('SELECT COUNT(*) FROM customers')->fetchColumn() === 0
       && (int) $pdo->query('SELECT COUNT(*) FROM orders')->fetchColumn() === 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    if (!$kosong) redirect(BASE_URL . '/dashboard', 'error', 'Data awal hanya dapat diisi saat data pelanggan dan order masih kosong.');

    $th = (int) date('Y');
    $tgl = fn(string $rel) => date('Y-m-d', strtotime($rel));
    $pdo->beginTransaction();
    try {
        $pdo->prepare('INSERT INTO customers (nama, telepon, alamat) VALUES (?, ?, ?), (?, ?, ?), (?, ?, ?), (?, ?, ?)')->execute([
            'Klub Futsal Garuda Muda', '0800-1111-0001', 'Bekasi Utara', 'Himpunan Mahasiswa Teknik Mesin', '0800-1111-0002', 'Cikarang',
            'OSIS SMA Nusantara', '0800-1111-0003', 'Tambun', 'Komunitas Sepeda Pagi', '0800-1111-0004', 'Bekasi Timur']);
        $cust = array_map('intval', $pdo->query("SELECT id FROM customers WHERE telepon LIKE '0800-1111-000%' ORDER BY telepon")->fetchAll(PDO::FETCH_COLUMN));
        $pdo->prepare('INSERT INTO resellers (nama, telepon, pic_nama, catatan) VALUES (?, ?, ?, ?)')
            ->execute(['CV Sinar Sejahtera', '0800-2222-0001', 'Budi Santoso', 'Reseller wilayah Bekasi']);
        $res = (int) $pdo->lastInsertId();

        // [pelanggan, reseller, harga reseller, produk, qty, harga, hpp, dp, masuk, deadline, selesai, status, bayar, sablon, ukuran, bahan, tahap selesai]
        $daftar = [
            [3, null, null, 'Jersey Sepeda', 25, 130000, 85000, 3250000, '-80 days', '-60 days', '-62 days', 'selesai', 'lunas', 1, [['L', 25, 0]], 'Dryfit', 7],
            [0, null, null, 'Jaket Tim', 15, 210000, 150000, 3150000, '-50 days', '-25 days', '-27 days', 'selesai', 'lunas', 0, [['XL', 15, 0]], 'Parasut Taslan', 7],
            [0, null, null, 'Jersey Futsal', 20, 95000, 60000, 1920000, '-25 days', '-6 days', '-8 days', 'selesai', 'lunas', 1, [['M', 10, 0], ['L', 8, 0], ['2XL', 2, 10000]], 'Dryfit Milano', 7],
            [1, null, null, 'PDH Himpunan', 30, 150000, 105000, 2000000, '-20 days', '+10 days', null, 'proses', 'dp', 0, [['M', 12, 0], ['L', 14, 0], ['XL', 4, 0]], 'American Drill', 2],
            [2, $res, 140000, 'Kaos Angkatan', 40, 80000, 52000, 1000000, '-15 days', '+15 days', null, 'pending', 'dp', 1, [['M', 20, 0], ['L', 20, 0]], 'Cotton Combed 30s', 0],
            [1, null, null, 'Polo Kepanitiaan', 50, 95000, 65000, 2000000, '-10 days', '+3 days', null, 'proses', 'dp', 0, [['M', 30, 0], ['L', 20, 0]], 'Lacoste CVC', 1],
        ];
        $desk = ['Jersey sepeda full printing', 'Jaket tim bordir logo', 'Jersey futsal printing nama dan nomor', 'PDH bordir logo dada', 'Kaos sablon plastisol', 'Polo bordir logo kepanitiaan'];
        $o = $pdo->prepare('INSERT INTO orders (kode_order, customer_id, reseller_id, harga_reseller, nama_produk, deskripsi, qty, harga_jual, hpp, tgl_masuk, tgl_deadline, tgl_selesai, status, payment_status, track_token, has_sablon, dp, user_id, size_list, total_surcharge, nama_bahan)
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $tahapRows = []; $kasRows = [];
        foreach ($daftar as $i => $d) {
            [$ci, $rid, $hr, $prod, $qty, $harga, $hpp, $dp, $masuk, $dl, $sel, $status, $bayar, $sablon, $ukuran, $bahan, $jmlSelesai] = $d;
            $kode = sprintf('ORD-%d-%03d', $th, $i + 1);
            $sizes = array_map(fn($u) => ['size' => $u[0], 'qty' => $u[1], 'surcharge' => $u[2]], $ukuran);
            $sur = array_sum(array_map(fn($u) => $u[1] * $u[2], $ukuran));
            $o->execute([$kode, $cust[$ci], $rid, $hr, $prod, $desk[$i], $qty, $harga, $hpp, $tgl($masuk), $tgl($dl), $sel ? $tgl($sel) : null,
                         $status, $bayar, bin2hex(random_bytes(24)), $sablon, $dp, $user['id'], json_encode($sizes), $sur, $bahan]);
            $oid = (int) $pdo->lastInsertId();
            $tahap = ['potong', 'jahit', $sablon ? 'sablon' : 'bordir', 'finishing', 'qc', 'packing', 'pengiriman'];
            foreach ($tahap as $j => $t) {
                $st = $j < $jmlSelesai ? 'selesai' : ($j === $jmlSelesai && $status === 'proses' ? 'proses' : 'belum');
                array_push($tahapRows, $oid, $t, $st, $st === 'belum' ? null : $user['id']);
            }
            if ($bayar === 'lunas') {
                array_push($kasRows, 'masuk', 'Profit Order', '10% profit dari order ' . $kode, round(($harga - $hpp) * $qty * 0.10, 2), $oid, $sel ? $tgl($sel) : date('Y-m-d'), $user['id']);
            }
        }
        array_push($kasRows, 'keluar', 'Operasional', 'Benang dan jarum', 150000, null, $tgl('-12 days'), $user['id']);
        // Satu perintah per tabel agar cepat di basis data daring (Vercel → TiDB).
        $pdo->prepare('INSERT INTO order_produksi (order_id, tahap, status, updated_by, created_at) VALUES ' . implode(',', array_fill(0, count($tahapRows) / 4, '(?, ?, ?, ?, NOW())')))->execute($tahapRows);
        $pdo->prepare('INSERT INTO kas (tipe, kategori, keterangan, jumlah, order_id, tgl, created_by) VALUES ' . implode(',', array_fill(0, count($kasRows) / 7, '(?, ?, ?, ?, ?, ?, ?)')))->execute($kasRows);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        error_log('Data awal gagal: ' . $e->getMessage());
        redirect(BASE_URL . '/data-awal', 'error', 'Data awal gagal diisi. Coba lagi.');
    }
    redirect(BASE_URL . '/dashboard', 'success', 'Data awal berhasil diisi: 4 pelanggan, 1 reseller, 6 order.');
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Isi Data Awal — <?= e(TOKO_NAMA) ?></title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="icon" href="<?= BASE_URL ?>/assets/images/favicon-32x32.png">
  <style>body{background:#f0f5ff;font-family:Inter,system-ui,sans-serif}.kartu{max-width:540px;margin:60px auto;background:#fff;border-radius:16px;box-shadow:0 8px 30px rgba(30,58,138,.12);overflow:hidden}.kepala{background:#1e3a8a;color:#fff;padding:22px 26px}</style>
</head>
<body>
<div class="kartu">
  <div class="kepala"><h1 class="h4 mb-1">Isi Data Awal</h1><div style="color:#bfdbfe">Data fiktif untuk demo dan presentasi</div></div>
  <div class="p-4">
    <?php if ($f = getFlash()): ?><div class="alert alert-<?= $f['type'] === 'error' ? 'danger' : 'success' ?>"><?= e($f['msg']) ?></div><?php endif ?>
    <?php if ($kosong): ?>
      <p>Tombol di bawah mengisi <b>4 pelanggan, 1 reseller, dan 6 order</b> beserta tahap produksi dan kas. Semua nama dan nomor telepon fiktif.</p>
      <form method="post" action="<?= BASE_URL ?>/data-awal"><?= csrfField() ?><button class="btn btn-primary w-100 py-2">Isi Data Awal</button></form>
    <?php else: ?>
      <p class="mb-3">Data pelanggan atau order sudah ada, jadi data awal tidak diisi agar tidak bercampur dengan data sungguhan.</p>
    <?php endif ?>
    <a class="d-block text-center mt-3" href="<?= BASE_URL ?>/dashboard">Kembali ke Dashboard</a>
  </div>
</div>
</body>
</html>
