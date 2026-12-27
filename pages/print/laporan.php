<?php
// pages/print/laporan.php — Laporan Keuangan versi cetak (A4)
// Memakai filter yang sama dengan halaman Laporan Keuangan.
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
requireLogin();
requireAdmin();

$pdo = getDB();

// ── Filter (sama dengan pages/reports/index.php) ─────────────
$dateFrom = tanggalSah($_GET['date_from'] ?? '') ?? date('Y-m-01');
$dateTo   = tanggalSah($_GET['date_to']   ?? '') ?? date('Y-m-d');
if ($dateFrom > $dateTo) [$dateFrom, $dateTo] = [$dateTo, $dateFrom];
$status   = in_array($_GET['status'] ?? '', ['pending', 'proses', 'selesai', 'batal'], true) ? $_GET['status'] : '';
$customer = sanitizeInt($_GET['customer'] ?? 0);

$where  = 'WHERE o.tgl_masuk BETWEEN ? AND ?';
$params = [$dateFrom, $dateTo];
if ($status)   { $where .= ' AND o.status = ?';      $params[] = $status; }
if ($customer) { $where .= ' AND o.customer_id = ?'; $params[] = $customer; }

// ── Daftar order periode ini ─────────────────────────────────
$stmt = $pdo->prepare("
    SELECT o.kode_order, o.tgl_masuk, o.nama_produk, o.qty, o.status, o.payment_status,
           o.total_harga + o.total_surcharge AS total, o.total_hpp, o.profit, o.dp,
           IF(o.payment_status = 'lunas', 0, GREATEST(o.total_harga + o.total_surcharge - o.dp, 0)) AS sisa,
           c.nama AS pelanggan, r.nama AS reseller
    FROM orders o
    JOIN customers c ON c.id = o.customer_id
    LEFT JOIN resellers r ON r.id = o.reseller_id
    $where
    ORDER BY o.tgl_masuk, o.kode_order
");
$stmt->execute($params);
$orders = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Ringkasan (order batal tidak dihitung sebagai pendapatan)
$aktif   = array_filter($orders, fn($o) => $o['status'] !== 'batal');
$omzet   = array_sum(array_column($aktif, 'total'));
$hpp     = array_sum(array_column($aktif, 'total_hpp'));
$profit  = array_sum(array_column($aktif, 'profit'));
$piutang = array_sum(array_column($aktif, 'sisa'));
$dibayar = $omzet - $piutang;
$margin  = $omzet > 0 ? round($profit / $omzet * 100, 1) : 0;
$jmlStatus = ['pending' => 0, 'proses' => 0, 'selesai' => 0, 'batal' => 0];
foreach ($orders as $o) if (isset($jmlStatus[$o['status']])) $jmlStatus[$o['status']]++;
$jmlLunas = count(array_filter($aktif, fn($o) => $o['payment_status'] === 'lunas'));

// ── Kas pada periode yang sama ───────────────────────────────
$k = $pdo->prepare("
    SELECT COALESCE(SUM(CASE WHEN tipe = 'masuk'  THEN jumlah END), 0) AS masuk,
           COALESCE(SUM(CASE WHEN tipe = 'keluar' THEN jumlah END), 0) AS keluar
    FROM kas WHERE tgl BETWEEN ? AND ?
");
$k->execute([$dateFrom, $dateTo]);
$kas = $k->fetch(PDO::FETCH_ASSOC);
$saldoAkhir = (float) $pdo->query("SELECT COALESCE(SUM(CASE WHEN tipe = 'masuk' THEN jumlah ELSE -jumlah END), 0) FROM kas WHERE tgl <= " . $pdo->quote($dateTo))->fetchColumn();
$kk = $pdo->prepare("SELECT tipe, kategori, SUM(jumlah) AS jumlah FROM kas WHERE tgl BETWEEN ? AND ? GROUP BY tipe, kategori ORDER BY tipe DESC, jumlah DESC");
$kk->execute([$dateFrom, $dateTo]);
$kasKategori = $kk->fetchAll(PDO::FETCH_ASSOC);

// ── Pelanggan teratas ────────────────────────────────────────
$tc = $pdo->prepare("
    SELECT c.nama, COUNT(*) AS jml, SUM(o.total_harga + o.total_surcharge) AS omzet, SUM(o.profit) AS profit
    FROM orders o JOIN customers c ON c.id = o.customer_id
    $where AND o.status <> 'batal'
    GROUP BY o.customer_id, c.nama ORDER BY omzet DESC LIMIT 5
");
$tc->execute($params);
$topPelanggan = $tc->fetchAll(PDO::FETCH_ASSOC);

$namaPelanggan = '';
if ($customer) {
    $s = $pdo->prepare('SELECT nama FROM customers WHERE id = ?');
    $s->execute([$customer]);
    $namaPelanggan = (string) $s->fetchColumn();
}
$labelStatus = ['pending' => 'Pending', 'proses' => 'Proses', 'selesai' => 'Selesai', 'batal' => 'Batal', 'lunas' => 'Selesai'];
$pencetak = currentUser()['nama'] ?? 'Admin';
$rp = fn($n) => 'Rp ' . number_format((float) $n, 0, ',', '.');
$logo = is_file(__DIR__ . '/../../assets/images/logoo.png') ? BASE_URL . '/assets/images/logoo.png' : '';
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Laporan Keuangan <?= e(tglIndonesia($dateFrom)) ?> – <?= e(tglIndonesia($dateTo)) ?> — <?= e(TOKO_NAMA) ?></title>
<link rel="icon" href="<?= BASE_URL ?>/assets/images/favicon-32x32.png">
<style>
  @page { size: A4 portrait; margin: 14mm 12mm 16mm; }
  * { box-sizing: border-box; }
  body { font-family: Arial, Helvetica, sans-serif; color: #111827; font-size: 11px; margin: 0; background: #e5e7eb; }
  .kertas { width: 210mm; min-height: 297mm; margin: 16px auto; background: #fff; padding: 14mm 12mm; box-shadow: 0 2px 12px rgba(0,0,0,.15); }
  .alat { max-width: 210mm; margin: 16px auto 0; display: flex; gap: 8px; justify-content: flex-end; }
  .alat button, .alat a { font: 600 13px Arial, sans-serif; padding: 9px 16px; border-radius: 8px; border: 0; cursor: pointer; text-decoration: none; }
  .btn-cetak { background: #1d4ed8; color: #fff; }
  .btn-kembali { background: #fff; color: #374151; border: 1px solid #d1d5db !important; }
  header { display: flex; align-items: center; gap: 12px; border-bottom: 2px solid #1e3a8a; padding-bottom: 10px; margin-bottom: 12px; }
  header img { width: 52px; height: 52px; object-fit: contain; }
  header h1 { font-size: 17px; margin: 0; color: #1e3a8a; }
  header .toko { font-size: 10px; color: #4b5563; margin-top: 2px; }
  header .kanan { margin-left: auto; text-align: right; }
  header .kanan b { display: block; font-size: 14px; }
  .meta { display: flex; flex-wrap: wrap; gap: 4px 18px; font-size: 10.5px; color: #374151; margin-bottom: 12px; }
  h2 { font-size: 12.5px; margin: 16px 0 6px; color: #1e3a8a; }
  .ringkas { display: grid; grid-template-columns: repeat(4, 1fr); gap: 6px; }
  .ringkas div { border: 1px solid #d1d5db; border-radius: 6px; padding: 7px 8px; }
  .ringkas span { display: block; font-size: 9.5px; color: #6b7280; }
  .ringkas b { font-size: 13px; }
  table { width: 100%; border-collapse: collapse; }
  th, td { border: 1px solid #d1d5db; padding: 4px 5px; vertical-align: top; }
  th { background: #eff6ff; font-size: 10px; text-align: left; }
  td.r, th.r { text-align: right; white-space: nowrap; }
  td.c, th.c { text-align: center; }
  td.n { white-space: nowrap; }
  tfoot td { font-weight: 700; background: #f9fafb; }
  tr { page-break-inside: avoid; }
  thead { display: table-header-group; }
  .dua { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; }
  .kosong { color: #6b7280; font-style: italic; padding: 8px 0; }
  .ttd { display: flex; justify-content: flex-end; margin-top: 28px; page-break-inside: avoid; }
  .ttd div { width: 200px; text-align: center; }
  .ttd .garis { margin-top: 56px; border-top: 1px solid #111827; padding-top: 3px; }
  .kaki { margin-top: 18px; font-size: 9px; color: #6b7280; border-top: 1px solid #e5e7eb; padding-top: 6px; }
  @media print {
    body { background: #fff; }
    .alat { display: none; }
    .kertas { width: auto; min-height: 0; margin: 0; padding: 0; box-shadow: none; }
    th { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
  }
  @media screen and (max-width: 800px) {
    .kertas { width: auto; margin: 8px; padding: 14px; overflow-x: auto; }
    .ringkas { grid-template-columns: repeat(2, 1fr); }
    .dua { grid-template-columns: 1fr; }
  }
</style>
</head>
<body>
<div class="alat">
  <a class="btn-kembali" href="<?= BASE_URL ?>/reports?<?= e(http_build_query(['date_from' => $dateFrom, 'date_to' => $dateTo, 'status' => $status, 'customer' => $customer ?: ''])) ?>">Kembali</a>
  <button class="btn-cetak" onclick="window.print()">Cetak / Simpan PDF</button>
</div>

<div class="kertas">
  <header>
    <?php if ($logo): ?><img src="<?= e($logo) ?>" alt=""><?php endif; ?>
    <div>
      <h1><?= e(TOKO_NAMA) ?></h1>
      <div class="toko">Jl. Kiyai H. Noer Ali, Kec. Babelan, Kabupaten Bekasi, Jawa Barat · 087805997149</div>
    </div>
    <div class="kanan"><b>LAPORAN KEUANGAN</b><?= e(tglIndonesia($dateFrom)) ?> – <?= e(tglIndonesia($dateTo)) ?></div>
  </header>

  <div class="meta">
    <span>Status order: <b><?= $status ? e($labelStatus[$status]) : 'Semua' ?></b></span>
    <span>Pelanggan: <b><?= $namaPelanggan !== '' ? e($namaPelanggan) : 'Semua' ?></b></span>
    <span>Dicetak: <b><?= e(tglIndonesia(date('Y-m-d'))) ?>, <?= date('H:i') ?></b> oleh <?= e($pencetak) ?></span>
  </div>

  <h2>Ringkasan</h2>
  <div class="ringkas">
    <div><span>Omzet (termasuk surcharge)</span><b><?= $rp($omzet) ?></b></div>
    <div><span>Total HPP</span><b><?= $rp($hpp) ?></b></div>
    <div><span>Profit kotor · margin <?= str_replace('.', ',', (string) $margin) ?>%</span><b><?= $rp($profit) ?></b></div>
    <div><span>Jumlah order</span><b><?= count($orders) ?></b></div>
    <div><span>Sudah dibayar</span><b><?= $rp($dibayar) ?></b></div>
    <div><span>Piutang (sisa bayar)</span><b><?= $rp($piutang) ?></b></div>
    <div><span>Order lunas</span><b><?= $jmlLunas ?> dari <?= count($aktif) ?></b></div>
    <div><span>Pending / proses / selesai / batal</span><b><?= $jmlStatus['pending'] ?> / <?= $jmlStatus['proses'] ?> / <?= $jmlStatus['selesai'] ?> / <?= $jmlStatus['batal'] ?></b></div>
  </div>

  <h2>Daftar Order</h2>
  <?php if (!$orders): ?>
    <p class="kosong">Tidak ada order pada periode dan filter ini.</p>
  <?php else: ?>
  <table>
    <thead><tr>
      <th class="c">No</th><th>Kode</th><th>Tanggal</th><th>Pelanggan</th><th>Produk</th><th class="r">Qty</th>
      <th class="r">Total</th><th class="r">Profit</th><th class="r">Sisa</th><th class="c">Status</th>
    </tr></thead>
    <tbody>
    <?php foreach ($orders as $i => $o): ?>
      <tr>
        <td class="c"><?= $i + 1 ?></td>
        <td class="n"><?= e($o['kode_order']) ?></td>
        <td class="n"><?= e(tglIndonesia($o['tgl_masuk'])) ?></td>
        <td><?= e($o['pelanggan']) ?><?= $o['reseller'] ? '<br><small>via ' . e($o['reseller']) . '</small>' : '' ?></td>
        <td><?= e($o['nama_produk']) ?></td>
        <td class="r"><?= (int) $o['qty'] ?></td>
        <td class="r"><?= $rp($o['total']) ?></td>
        <td class="r"><?= $rp($o['profit']) ?></td>
        <td class="r"><?= $o['sisa'] > 0 ? $rp($o['sisa']) : 'Lunas' ?></td>
        <td class="c"><?= e($labelStatus[$o['status']] ?? $o['status']) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
    <tfoot><tr>
      <td colspan="6">Jumlah (tanpa order batal)</td>
      <td class="r"><?= $rp($omzet) ?></td><td class="r"><?= $rp($profit) ?></td><td class="r"><?= $rp($piutang) ?></td><td></td>
    </tr></tfoot>
  </table>
  <?php endif; ?>

  <div class="dua">
    <div>
      <h2>Kas Periode Ini</h2>
      <table>
        <tbody>
          <?php foreach ($kasKategori as $kk): ?>
          <tr><td><?= $kk['tipe'] === 'masuk' ? 'Masuk' : 'Keluar' ?> · <?= e($kk['kategori']) ?></td><td class="r"><?= $kk['tipe'] === 'masuk' ? '' : '−' ?><?= $rp($kk['jumlah']) ?></td></tr>
          <?php endforeach; ?>
          <?php if (!$kasKategori): ?><tr><td colspan="2" class="kosong">Tidak ada transaksi kas.</td></tr><?php endif; ?>
        </tbody>
        <tfoot>
          <tr><td>Total kas masuk</td><td class="r"><?= $rp($kas['masuk']) ?></td></tr>
          <tr><td>Total kas keluar</td><td class="r">−<?= $rp($kas['keluar']) ?></td></tr>
          <tr><td>Saldo kas per <?= e(tglIndonesia($dateTo)) ?></td><td class="r"><?= $rp($saldoAkhir) ?></td></tr>
        </tfoot>
      </table>
    </div>
    <div>
      <h2>Pelanggan Teratas</h2>
      <table>
        <thead><tr><th>Pelanggan</th><th class="r">Order</th><th class="r">Omzet</th></tr></thead>
        <tbody>
          <?php foreach ($topPelanggan as $p): ?>
          <tr><td><?= e($p['nama']) ?></td><td class="r"><?= (int) $p['jml'] ?></td><td class="r"><?= $rp($p['omzet']) ?></td></tr>
          <?php endforeach; ?>
          <?php if (!$topPelanggan): ?><tr><td colspan="3" class="kosong">Belum ada data.</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

  <div class="ttd">
    <div>Bekasi, <?= e(tglIndonesia(date('Y-m-d'))) ?><br>Mengetahui,<div class="garis"><?= e($pencetak) ?></div></div>
  </div>

  <div class="kaki">Profit kotor = (harga jual − HPP) × qty. Piutang = total termasuk surcharge − DP untuk order yang belum lunas. Kas masuk otomatis sebesar 10% profit dicatat saat order lunas.</div>
</div>
<?php if (isset($_GET['cetak'])): ?><script>window.addEventListener('load', function () { window.print(); });</script><?php endif; ?>
</body>
</html>
