<?php
// pages/print/invoice.php — Cetak Invoice Profesional
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
requireLogin();
requireAdmin();

$pdo = getDB();
$id  = sanitizeInt($_GET['id'] ?? 0);

if (!$id) redirect(BASE_URL . '/orders', 'error', 'ID tidak valid.');

$stmt = $pdo->prepare("
    SELECT o.*,
           c.nama     AS customer_nama,
           c.telepon  AS customer_telp,
           c.alamat   AS customer_alamat,
           r.nama     AS reseller_nama,
           r.telepon  AS reseller_telp
    FROM orders o
    JOIN customers c ON o.customer_id = c.id
    LEFT JOIN resellers r ON o.reseller_id = r.id
    WHERE o.id = ?
");
$stmt->execute([$id]);
$order = $stmt->fetch();

if (!$order) redirect(BASE_URL . '/orders', 'error', 'Order tidak ditemukan.');

$designFiles = [];
if (!empty($order['design_files'])) {
    $decoded = json_decode($order['design_files'], true);
    if (is_array($decoded)) $designFiles = $decoded;
}

// Parse size_list JSON
$sizeList = [];
if (!empty($order['size_list'])) {
    $decoded = json_decode($order['size_list'], true);
    if (is_array($decoded)) $sizeList = $decoded;
}

// ── Helper surcharge: tarif dibaca dari data order (order lama tetap akurat) ──
function surTier(int $v): string { return $v >= 15000 ? 'r' : ($v >= 10000 ? 'o' : ($v > 0 ? 'a' : 'n')); }
function joinSizes(array $a): string {
    if (count($a) <= 1) return implode('', $a);
    $last = array_pop($a);
    return implode(', ', $a) . ' dan ' . $last;
}
$surGroups = [];
foreach ($sizeList as $__r) {
    $__v = (int)($__r['surcharge'] ?? 0);
    if ($__v > 0) $surGroups[$__v][] = (string)($__r['size'] ?? '');
}
ksort($surGroups);
$surSubText = [];
foreach ($surGroups as $__v => $__sz) {
    $surSubText[] = implode('/', $__sz) . ' +Rp' . number_format($__v, 0, ',', '.') . '/pcs';
}

// Hitung total surcharge
$totalSurcharge = 0;
foreach ($sizeList as $s) {
    $totalSurcharge += ($s['qty'] ?? 0) * ($s['surcharge'] ?? 0);
}

// ── Deteksi reseller ──────────────────────────────────────────
$hargaReseller = !empty($order['harga_reseller']) ? (float)$order['harga_reseller'] : null;
$isReseller    = !empty($order['reseller_id']) && !empty($order['reseller_nama']);

$qty = (int)$order['qty'];

// Status lunas mengikuti payment_status di halaman order
$isLunas = (($order['payment_status'] ?? '') === 'lunas');

if ($isReseller && $hargaReseller) {
    // ── Kalkulasi invoice RESELLER ────────────────────────────
    $hargaDasar  = $hargaReseller;
    $totalDasar  = $hargaReseller * $qty;
    $totalHarga  = $totalDasar + $totalSurcharge;

    // Ambil dp_reseller dari DB, fallback ke 60% jika belum diisi
    $dpResellerDb     = !empty($order['dp_reseller']) ? (float)$order['dp_reseller'] : 0;
    $dpDisplay        = $dpResellerDb > 0 ? $dpResellerDb : round($totalHarga * 0.6);
    $sisaBayarDisplay = $totalHarga - $dpDisplay;
    if ($isLunas) { $dpDisplay = 0; $sisaBayarDisplay = 0; }
} else {
    // ── Kalkulasi invoice NORMAL ──────────────────────────────
    $hargaDasar       = (float)$order['harga_jual'];
    $totalDasar       = $hargaDasar * $qty;
    $totalHarga       = (float)$order['total_harga'] + (float)($order['total_surcharge'] ?? 0);
    $dp               = (float)$order['dp'];
    $sisaBayar        = max(0, $totalHarga - $dp);
    if ($sisaBayar <= 0) $isLunas = true; // tetap lunas bila sisa sudah 0
    $dpDisplay        = $isLunas ? 0 : $dp;
    $sisaBayarDisplay = $isLunas ? 0 : $sisaBayar;
}

$totalQtySz   = !empty($sizeList) ? array_sum(array_column($sizeList, 'qty')) : 0;
$totalHargaSz = !empty($sizeList)
    ? array_sum(array_map(fn($s) => ($s['qty']??0) * ($hargaDasar + ($s['surcharge']??0)), $sizeList))
    : 0;

$statusMap = [
    'pending' => 'Menunggu',
    'proses'  => 'Proses',
    'selesai' => 'Selesai',
    'lunas'   => 'Lunas',
    'batal'   => 'Dibatalkan',
];
$stLabel = $statusMap[$order['status']] ?? '—';

// ── Daftar rekening bank yang bisa dipilih ──────────────────────────────────
$bankList = [
    [
        'label'    => 'BCA – Heri Firman',
        'bank'     => 'BCA',
        'rekening' => '8731119911',
        'owner'    => 'HERI FIRMAN WAHYU HIDAYAT',
    ],
    [
        'label'    => 'SEABANK – Rahmat Hidayatullah',
        'bank'     => 'SEABANK',
        'rekening' => '901486766099',
        'owner'    => 'RAHMAT HIDAYATULLAH',
    ],
];

// Default: rekening pertama
$defaultBank = $bankList[0];

$company = [
    'name'     => 'Affortebel Konveksi',
    'owner'    => $defaultBank['owner'],
    'address'  => 'Jl. Kiyai H. Noer Ali, Kec. Babelan, Kabupaten Bekasi, Jawa Barat',
    'phone'    => '087805997149',
    'email'    => 'affortebel.co@email.com',
    'bank'     => $defaultBank['bank'],
    'rekening' => $defaultBank['rekening'],
    'logo'     => BASE_URL . '/assets/images/logoo.png',
    'cap'      => BASE_URL . '/assets/images/cap.png',
];

function rp($n) { return 'Rp ' . number_format((float)$n, 0, ',', '.'); }
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Invoice <?=e($order['kode_order'])?> — <?=$company['name']?></title>
  <link rel="icon" type="image/x-icon"  href="<?=BASE_URL?>/assets/images/favicon.ico">
  <link rel="icon" type="image/png" sizes="32x32" href="<?=BASE_URL?>/assets/images/favicon-32x32.png">
  <link rel="icon" type="image/png" sizes="16x16" href="<?=BASE_URL?>/assets/images/favicon-16x16.png">
  <style>
    @import url('https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Sora:wght@700;800&display=swap');

    @media print {
      * {
        -webkit-print-color-adjust: exact !important;
        print-color-adjust: exact !important;
        color-adjust: exact !important;
      }
      .no-print { display: none !important; }
    }

    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

    :root {
      --ink:       #111827;
      --ink-2:     #374151;
      --ink-3:     #6b7280;
      --ink-4:     #9ca3af;
      --line:      #e5e7eb;
      --line-2:    #f3f4f6;
      --teal:      #0d9488;
      --teal-lt:   #f0fdfa;
      --teal-bd:   #99f6e4;
      --orange:    #c2410c;
      --orange-lt: #fff7ed;
      --orange-bd: #fed7aa;
      --red:       #b91c1c;
      --red-lt:    #fff1f2;
      --red-bd:    #fecdd3;
      --indigo:    #4338ca;
      --indigo-lt: #eef2ff;
      --indigo-bd: #c7d2fe;
      --white:     #ffffff;
    }

    body {
      font-family: 'Inter', sans-serif;
      background: #dde1e7;
      padding: 28px 16px 48px;
      margin: 0;
      color: var(--ink);
    }

    /* ── Action bar ───────────────────────────── */
    .action-bar {
      width: 210mm;
      margin: 0 auto 16px;
      display: flex;
      gap: 10px;
      justify-content: space-between;
      align-items: center;
      flex-wrap: wrap;
    }
    .action-left { display: flex; align-items: center; gap: 12px; flex-wrap: wrap; }
    .action-hint { font-size: 11.5px; color: #6b7280; }
    .btn-wrap { display: flex; gap: 8px; }
    .btn {
      display: inline-flex; align-items: center; gap: 6px;
      padding: 8px 16px; border-radius: 7px;
      font-size: 12.5px; font-weight: 600;
      font-family: inherit; cursor: pointer;
      border: none; text-decoration: none;
      transition: background .12s;
    }
    .btn-print { background: var(--ink); color: #fff; }
    .btn-print:hover { background: #1f2937; }
    .btn-back { background: #fff; color: var(--ink-2); border: 1px solid var(--line); }
    .btn-back:hover { background: var(--line-2); }

    /* ── Bank Selector ───────────────────────── */
    .bank-selector-wrap {
      display: flex;
      align-items: center;
      gap: 7px;
      background: #fff;
      border: 1px solid var(--line);
      border-radius: 8px;
      padding: 5px 10px;
    }
    .bank-selector-wrap label {
      font-size: 11.5px;
      font-weight: 600;
      color: var(--ink-3);
      white-space: nowrap;
    }
    .bank-selector-wrap select {
      font-size: 12.5px;
      font-family: 'Inter', sans-serif;
      font-weight: 600;
      color: var(--ink);
      border: none;
      outline: none;
      background: transparent;
      cursor: pointer;
      padding: 0;
    }

    /* ── Kertas A4 ────────────────────────────── */
    .page {
      width: 210mm;
      min-height: 297mm;
      margin: 0 auto 24px;
      background: var(--white);
      display: flex;
      flex-direction: column;
      box-shadow: 0 6px 32px rgba(0,0,0,.14), 0 1px 4px rgba(0,0,0,.07);
    }

    /* ════════════════════════════════════════════
       HALAMAN 1 — INVOICE UTAMA
    ═══════════════════════════════════════════ */

    .h1-top {
      background: var(--ink);
      padding: 30px 40px 26px;
      display: flex;
      justify-content: space-between;
      align-items: flex-start;
      gap: 16px;
    }
    .brand-logo-box {
      width: 92px; height: 92px;
      border-radius: 0;
      background: transparent;
      border: none;
      display: flex; align-items: center; justify-content: center;
      overflow: hidden; margin-bottom: 1px;
    }
    .brand-logo-box img { max-width: 100%; max-height: 100%; object-fit: contain; }
    .brand-fallback {
      font-family: 'Sora', sans-serif;
      font-size: 8px; font-weight: 800; letter-spacing: 2px;
      color: #fff; text-align: center; padding: 4px;
      display: none;
    }
    .h1-meta { text-align: right; display: flex; flex-direction: column; gap: 5px; align-items: flex-end; }
    .h1-title {
      font-family: 'Sora', sans-serif;
      font-size: 32px; font-weight: 800;
      color: #fff; letter-spacing: -1.5px; text-transform: uppercase; line-height: 1;
    }
    .h1-no { font-size: 13px; font-weight: 600; color: rgba(255,255,255,.7); letter-spacing: .2px; }
    .h1-status {
      font-size: 10px; font-weight: 700; letter-spacing: .7px; text-transform: uppercase;
      padding: 3px 10px; border-radius: 999px;
      background: rgba(255,255,255,.11);
      color: rgba(255,255,255,.8);
      border: 1px solid rgba(255,255,255,.18);
      width: fit-content;
    }
    /* Badge reseller di header */
    .h1-reseller-badge {
      font-size: 10px; font-weight: 700; letter-spacing: .5px;
      padding: 3px 10px; border-radius: 999px;
      background: rgba(99,102,241,.35);
      color: #c7d2fe;
      border: 1px solid rgba(99,102,241,.4);
      width: fit-content;
    }

    /* Parties */
    .h1-parties {
      padding: 22px 40px;
      display: grid;
      grid-template-columns: 1fr 1fr;
      gap: 24px;
    }
    .p-label {
      font-size: 10px; font-weight: 700; text-transform: uppercase;
      letter-spacing: 1px; color: var(--ink-4); margin-bottom: 5px;
    }
    .p-name { font-size: 14px; font-weight: 700; color: var(--ink); }
    .p-detail { font-size: 12px; color: var(--ink-3); line-height: 1.7; margin-top: 3px; }
    /* Info reseller di bawah data customer */
    .p-reseller-note {
      margin-top: 8px;
      padding: 7px 10px;
      background: var(--indigo-lt);
      border: 1px solid var(--indigo-bd);
      border-radius: 6px;
      font-size: 11px;
      color: var(--indigo);
      line-height: 1.6;
    }

    /* Tanggal strip */
    .h1-dates {
      padding: 13px 40px;
      display: flex;
      gap: 28px;
    }
    .date-lbl { font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: .8px; color: var(--ink-4); margin-bottom: 5px; }
    .date-val { font-size: 12.5px; font-weight: 600; color: var(--ink); }

    /* Tabel items */
    .h1-tbl-wrap { padding: 22px 40px 0; }
    .sec-title {
      font-size: 12px; font-weight: 700; text-transform: uppercase;
      letter-spacing: 1.2px; color: var(--ink-4);
      display: flex; align-items: center; gap: 10px;
      margin-bottom: 10px;
    }
    .sec-title::after { content: ''; flex: 1; height: 1px; background: var(--line); }

    table { width: 100%; border-collapse: collapse; }

    .tbl-main thead tr { border-bottom: 2px solid var(--ink); }
    .tbl-main thead th {
      padding: 8px 10px;
      font-size: 10px; font-weight: 700;
      text-transform: uppercase; letter-spacing: .7px;
      color: var(--ink-3); text-align: left;
    }
    .tbl-main thead th.r { text-align: right; }
    .tbl-main thead th.c { text-align: center; }
    .tbl-main tbody tr { border-bottom: 1px solid var(--line); }
    .tbl-main tbody tr:last-child { border-bottom: none; }
    .tbl-main tbody td { padding: 11px 10px; font-size: 13px; color: var(--ink-2); vertical-align: middle; }
    .tbl-main tbody td.c { text-align: center; }
    .tbl-main tbody td.r { text-align: right; }
    .item-title { font-weight: 700; color: var(--ink); }
    .item-sub { font-size: 11.5px; color: var(--ink-4); margin-top: 2px; }
    .surge-title { font-size: 12.5px; font-weight: 600; color: var(--orange); }
    .surge-sub { font-size: 11px; color: var(--ink-4); margin-top: 2px; }
    .free-val { font-size: 12px; font-weight: 600; color: var(--teal); }

    /* Summary box */
    .h1-summary { padding: 14px 40px 0; display: flex; justify-content: flex-end; }
    .sum-wrap {
      width: 255px;
      border-top: 1.5px solid var(--line);
      padding-top: 12px;
    }
    .sum-row {
      display: flex; justify-content: space-between; align-items: baseline;
      padding: 4px 0; font-size: 12.5px; color: var(--ink-3);
    }
    .sum-row .sv { font-weight: 600; color: var(--ink-2); }
    .sum-row.s-surge .sv { color: var(--orange); }
    .sum-row.s-total {
      border-top: 1.5px solid var(--ink);
      border-bottom: 1.5px solid var(--line);
      margin: 6px 0; padding: 7px 0;
      font-size: 13.5px; font-weight: 700; color: var(--ink);
    }
    .sum-row.s-total .sv { color: var(--ink); font-weight: 700; }
    .sum-row.s-dp { color: var(--ink-4); }
    .sum-row.s-dp .sv { color: var(--ink-3); }
    .sisa-box {
      background: var(--ink);
      border-radius: 8px; padding: 12px 14px;
      margin-top: 8px;
      display: flex; justify-content: space-between; align-items: center;
    }
    .sisa-box.lunas { background: #15803d; justify-content: center; }
    .sisa-box.lunas .sisa-lbl { font-size: 15px; font-weight: 800; letter-spacing: 1.5px; }
    .sisa-lbl { font-size: 11px; font-weight: 600; color: #fff; text-transform: uppercase; letter-spacing: .6px; }
    .sisa-val { font-size: 15px; font-weight: 700; color: #fff; }

    /* Catatan */
    .h1-catatan { margin: 14px 40px 0; }
    .catatan-box {
      background: #fffbeb;
      border-left: 3px solid #fbbf24;
      padding: 9px 14px;
      border-radius: 0 6px 6px 0;
    }
    .catatan-box p { font-size: 12px; color: #78350f; line-height: 1.65; }

    /* Info pembayaran */
    .h1-payment { padding: 14px 40px 0; }
    .pay-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
    .pay-card {
      background: var(--line-2);
      border: 1px solid var(--line);
      border-radius: 8px; padding: 11px 13px;
    }
    .pay-lbl { font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: .8px; color: var(--ink-4); margin-bottom: 4px; }
    .pay-val { font-size: 13px; font-weight: 600; color: var(--ink); }
    .pay-sub { font-size: 11.5px; color: var(--ink-3); margin-top: 2px; }

    /* Footer halaman 1 */
    .h1-footer {
      margin-top: auto;
      padding: 18px 40px 26px;
      border-top: 1px solid var(--line);
      display: flex; justify-content: space-between; align-items: flex-end;
    }
    .h1-footer-left { font-size: 11px; color: var(--ink-4); line-height: 1.8; }
    .h1-footer-left strong { color: var(--ink-2); font-size: 12px; }
    .ttd { text-align: center; position: relative; }
    .ttd-space { height: 44px; position: relative; }
    .ttd-cap {
      width: 100px;
      height: 40px;
      margin: 0 auto 8px;
      display: flex;
      align-items: center;
      justify-content: center;
      background: transparent;
    }
    .ttd-cap img {
      max-width: 100%;
      max-height: 100%;
      object-fit: contain;
      opacity: 0.85;
    }
    .ttd-line { width: 128px; border-bottom: 1.5px solid var(--ink-2); margin: 0 auto 5px; }
    .ttd-name { font-size: 12px; font-weight: 700; color: var(--ink); }
    .ttd-role { font-size: 10.5px; color: var(--ink-4); margin-top: 1px; }

    /* ════════════════════════════════════════════
       HALAMAN 2 — DAFTAR UKURAN
    ═══════════════════════════════════════════ */

    .h2-top {
      background: var(--ink);
      padding: 28px 40px 24px;
      display: flex; justify-content: space-between; align-items: flex-end;
    }
    .h2-badge {
      display: inline-flex; align-items: center;
      background: rgba(255,255,255,.15);
      border: 1px solid rgba(255,255,255,.25);
      color: rgba(255,255,255,.9);
      font-size: 10px; font-weight: 700; letter-spacing: 1px; text-transform: uppercase;
      padding: 3px 10px; border-radius: 999px;
      width: fit-content; margin-bottom: 6px;
    }
    .h2-title {
      font-family: 'Sora', sans-serif;
      font-size: 22px; font-weight: 800;
      color: #fff; letter-spacing: -.3px; line-height: 1.1;
    }
    .h2-sub { font-size: 12px; color: rgba(255,255,255,.6); margin-top: 3px; }
    .h2-ref { text-align: right; }
    .h2-ref-lbl { font-size: 10.5px; color: rgba(255,255,255,.5); text-transform: uppercase; letter-spacing: .5px; }
    .h2-ref-val { font-size: 15px; font-weight: 700; color: #fff; margin-top: 2px; }
    .h2-ref-cust { font-size: 11.5px; color: rgba(255,255,255,.55); margin-top: 2px; }

    /* Legend */
    .h2-legend {
      padding: 11px 40px;
      background: var(--line-2);
      border-bottom: 1px solid var(--line);
      display: flex; gap: 20px; align-items: center;
    }
    .leg-lbl { font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: .8px; color: var(--ink-4); margin-right: 2px; }
    .leg-item { display: flex; align-items: center; gap: 7px; font-size: 11.5px; color: var(--ink-3); }
    .leg-dot { width: 10px; height: 10px; border-radius: 2px; flex-shrink: 0; }
    .leg-dot.n { background: #f3f4f6; border: 1px solid var(--line); }
    .leg-dot.o { background: var(--orange-lt); border: 1px solid var(--orange-bd); }
    .leg-dot.a { background: #fefce8; border: 1px solid #fde68a; }
    .leg-dot.r { background: var(--red-lt); border: 1px solid var(--red-bd); }

    /* Stat cards */
    .h2-stats {
      padding: 16px 40px;
      display: grid; grid-template-columns: repeat(4, 1fr); gap: 10px;
      border-bottom: 1px solid var(--line);
    }
    .stat-c {
      background: var(--line-2);
      border-radius: 8px; padding: 12px;
      text-align: center;
    }
    .stat-lbl { font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: .7px; color: var(--ink-4); margin-bottom: 5px; }
    .stat-v { font-size: 16px; font-weight: 700; color: var(--ink); }
    .stat-v.orange { color: var(--orange); }

    /* Tabel ukuran */
    .h2-tbl-wrap { padding: 18px 40px 0; }

    .tbl-size thead tr { border-bottom: 2px solid var(--ink); }
    .tbl-size thead th {
      padding: 8px 10px;
      font-size: 10px; font-weight: 700;
      text-transform: uppercase; letter-spacing: .7px;
      color: var(--ink); text-align: left;
    }
    .tbl-size thead th.r { text-align: right; }
    .tbl-size thead th.c { text-align: center; }
    .tbl-size tbody tr { border-bottom: 1px solid var(--line); }
    .tbl-size tbody tr:last-child { border-bottom: none; }
    .tbl-size tbody tr.rn td { background: var(--white); }
    .tbl-size tbody tr.ro td { background: var(--orange-lt); }
    .tbl-size tbody tr.ra td { background: #fefce8; }
    .tbl-size tbody tr.rr td { background: var(--red-lt); }
    .tbl-size tbody td { padding: 10px 10px; font-size: 13px; color: var(--ink); vertical-align: middle; }
    .tbl-size tbody td.c { text-align: center; }
    .tbl-size tbody td.r { text-align: right; }
    .tbl-size tfoot tr { background: var(--ink); }
    .tbl-size tfoot td { padding: 10px 10px; font-size: 11.5px; font-weight: 700; color: #fff; }
    .tbl-size tfoot td.c { text-align: center; }
    .tbl-size tfoot td.r { text-align: right; }

    .sz-name { font-weight: 800; color: var(--ink); font-size: 14px; }
    .bdg { display: inline-block; font-size: 10px; font-weight: 700; padding: 2px 8px; border-radius: 999px; }
    .bdg-10 { background: var(--orange-bd); color: var(--orange); }
    .bdg-5  { background: #fde68a; color: #a16207; }
    .bdg-20 { background: var(--red-bd);    color: var(--red); }
    .bdg-std { background: var(--line);     color: var(--ink-3); }
    .pr-base { font-size: 12px; font-weight: 600; color: var(--ink); }
    .pr-final { font-size: 12.5px; font-weight: 600; }
    .pr-final.surge { color: var(--orange); }
    .pr-final.std   { color: var(--ink-2); }
    .sub-val { font-size: 13px; font-weight: 700; }
    .sub-val.surge { color: var(--orange); }
    .sub-val.std   { color: var(--ink); }

    /* Catatan biaya tambahan */
    .h2-note {
      margin: 12px 40px 0;
      background: var(--orange-lt);
      border: 1px solid var(--orange-bd);
      border-radius: 8px; padding: 10px 14px;
      display: flex; gap: 10px;
    }
    .h2-note-icon { font-size: 13px; flex-shrink: 0; margin-top: 1px; color: var(--orange); }
    .h2-note-txt { font-size: 11.5px; color: #78350f; line-height: 1.65; }

    /* Footer halaman 2 */
    .h2-footer-right { font-size: 11px; color: var(--ink-4); text-align: right; line-height: 1.8; }

    /* ════════════════════════════════════════════
       HALAMAN 3 — DESIGN APPROVAL
    ═══════════════════════════════════════════ */
    .h3-top {
      background: var(--ink);
      padding: 28px 40px 24px;
      display: flex; justify-content: space-between; align-items: flex-end;
    }
    .h3-title {
      font-family: 'Sora', sans-serif;
      font-size: 22px; font-weight: 800;
      color: #fff; letter-spacing: -.3px; line-height: 1.1;
    }
    .h3-sub { font-size: 12px; color: rgba(255,255,255,.6); margin-top: 3px; }
    .h3-ref { text-align: right; }
    .h3-ref-lbl { font-size: 10.5px; color: rgba(255,255,255,.5); text-transform: uppercase; letter-spacing: .5px; }
    .h3-ref-val { font-size: 15px; font-weight: 700; color: #fff; margin-top: 2px; }

    .h3-content {
      padding: 1px 40px 30px 40px;
      flex: 1;
      display: flex;
      flex-direction: column;
      align-items: center;
      justify-content: center;
    }

    .design-frame {
      width: 100%;
      aspect-ratio: auto;
      border: none;
      border-radius: 0;
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
      gap: 12px;
      background: transparent;
      overflow: visible;
      margin-bottom: 16px;
    }
    .design-frame .design-placeholder {
      grid-column: 1 / -1;
      padding: 40px 20px;
    }
    .design-gallery {
      width: 100%;
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
      gap: 12px;
    }
    .design-card {
      aspect-ratio: 16 / 9;
      border: none;
      border-radius: 0;
      overflow: hidden;
      background: transparent;
      display: flex;
      align-items: center;
      justify-content: center;
    }
    .design-card img {
      width: 100%;
      height: 100%;
      object-fit: contain;
      padding: 0;
    }
    .design-card .design-error {
      width: 100%;
      height: 100%;
      display: flex;
      align-items: center;
      justify-content: center;
      color: var(--ink-4);
      font-size: 12px;
    }
    .design-placeholder {
      text-align: center;
      color: var(--ink-4);
      font-size: 13px;
      grid-column: 1 / -1;
    }
    .design-info {
      margin-top: 20px;
      text-align: center;
      width: 100%;
      background: var(--line-2);
      border-radius: 8px;
      padding: 12px 16px;
    }
    .design-info-label {
      font-size: 10px;
      font-weight: 700;
      text-transform: uppercase;
      letter-spacing: .8px;
      color: var(--ink-4);
      margin-bottom: 6px;
    }
    .design-info-text {
      font-size: 12px;
      color: var(--ink-2);
      line-height: 1.6;
    }

    @media print {
      .design-frame,
      .design-gallery {
        grid-template-columns: repeat(2, 1fr);
        page-break-inside: avoid;
      }
    }
    @media print and (orientation: landscape) {
      .design-frame,
      .design-gallery {
        grid-template-columns: repeat(3, 1fr);
      }
    }
    @media print {
      body { background: #fff; padding: 0; }
      .page { width: 100%; box-shadow: none; page-break-after: always; margin: 0; }
      .page:last-child { page-break-after: auto; }
      @page { margin: 0; size: A4; }
    }
  </style>
</head>
<body>

<!-- ══════════════════════════════════════
     ACTION BAR (tidak ikut cetak)
══════════════════════════════════════ -->
<div class="action-bar no-print">
  <div class="action-left">
    <div class="action-hint">
      <?php
        $pageCount = 1;
        if (!empty($sizeList)) $pageCount++;
        $pageCount++;
      ?>
      <?=$pageCount?> halaman &nbsp;·&nbsp; Halaman 1: Invoice &nbsp;·&nbsp; Halaman 2: Daftar Ukuran &nbsp;·&nbsp; Halaman 3: Design
      <?php if ($isReseller && $hargaReseller): ?>
        &nbsp;·&nbsp; <strong style="color:#4338ca">📤 Invoice Reseller</strong>
      <?php endif; ?>
    </div>

    <!-- ── Selector Bank ── -->
    <div class="bank-selector-wrap">
      <label for="bankSelector">🏦 Rekening:</label>
      <select id="bankSelector" onchange="gantiBank(this.value)">
        <?php foreach ($bankList as $i => $b): ?>
          <option value="<?=$i?>"><?=htmlspecialchars($b['label'])?></option>
        <?php endforeach; ?>
      </select>
    </div>
  </div>

  <div class="btn-wrap">
    <a href="<?=BASE_URL?>/orders/detail?id=<?=$order['id']?>" class="btn btn-back">
      <svg width="13" height="13" fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M10 19l-7-7m0 0l7-7m-7 7h18"/>
      </svg>
      Kembali
    </a>
    <button onclick="window.print()" class="btn btn-print">
      <svg width="13" height="13" fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/>
      </svg>
      Cetak / Simpan PDF
    </button>
  </div>
</div>


<!-- ══════════════════════════════════════
     HALAMAN 1 — INVOICE UTAMA
══════════════════════════════════════ -->
<div class="page">

  <!-- Header gelap -->
  <div class="h1-top">
    <div>
      <div class="brand-logo-box">
        <img src="<?=$company['logo']?>" alt="Logo"
             onerror="this.style.display='none';this.nextElementSibling.style.display='block'">
        <div class="brand-fallback">AFFORT<br>EBEL</div>
      </div>
    </div>
    <div class="h1-meta">
      <div class="h1-title">Invoice</div>
      <div class="h1-no"><?=e($order['kode_order'])?></div>
      <div class="h1-status"><?=$stLabel?></div>
     
    </div>
  </div>

  <!-- Tagihan kepada / Dari -->
  <div class="h1-parties">
    <div>
      <div class="p-label">Tagihan Kepada</div>
      <div class="p-name"><?=e($order['customer_nama'])?></div>
      <div class="p-detail">
        <?php if ($order['customer_telp']): ?><?=e($order['customer_telp'])?><br><?php endif; ?>
        <?php if ($order['customer_alamat']): ?><?=e($order['customer_alamat'])?><?php endif; ?>
      </div>
      
    </div>
    <div>
      <div class="p-label">Dari</div>
      <div class="p-name"><?=$company['name']?></div>
      <div class="p-detail">
        <?=$company['phone']?><br>
        <?=$company['email']?><br>
        Bank <span data-bank><?=$company['bank']?></span>
        · <span data-rek><?=$company['rekening']?></span>
        a.n <span data-owner><?=$company['owner']?></span>
      </div>
    </div>
  </div>

  <!-- Tanggal -->
  <div class="h1-dates">
    <div>
      <div class="date-lbl">Tanggal Masuk</div>
      <div class="date-val"><?=tglIndonesia($order['tgl_masuk'])?></div>
    </div>
  </div>

  <!-- Tabel rincian pesanan -->
  <div class="h1-tbl-wrap">
    <div class="sec-title">Rincian Pesanan</div>
    <table class="tbl-main">
      <thead>
        <tr>
          <th>Item &amp; Deskripsi</th>
          <th class="c" style="width:64px">Qty</th>
          <th class="r" style="width:106px">Harga Satuan</th>
          <th class="r" style="width:106px">Jumlah</th>
        </tr>
      </thead>
      <tbody>
        <!-- Baris produk utama -->
        <tr>
          <td>
            <div class="item-title"><?=e($order['nama_produk'])?></div>
            <?php if ($order['deskripsi']): ?>
            <div class="item-sub"><?=e($order['deskripsi'])?></div>
            <?php endif; ?>
          </td>
          <td class="c"><?=$qty?> pcs</td>
          <td class="r"><?=rp($hargaDasar)?></td>
          <td class="r" style="font-weight:700;color:var(--ink)"><?=rp($totalDasar)?></td>
        </tr>

        <!-- Baris surcharge (jika ada) -->
        <?php if ($totalSurcharge > 0): ?>
        <tr>
          <td>
            <div class="surge-title">Biaya Tambahan Ukuran Besar</div>
            <div class="surge-sub"><?= e(implode('  ·  ', $surSubText)) ?></div>
          </td>
          <td class="c" style="color:var(--ink-4)">—</td>
          <td class="r" style="color:var(--ink-4)">—</td>
          <td class="r" style="font-weight:700;color:var(--orange)"><?=rp($totalSurcharge)?></td>
        </tr>
        <?php endif; ?>

        <!-- Desain gratis -->
        <tr>
          <td style="color:var(--ink-3);font-size:12.5px">Jasa Konsultasi &amp; Desain</td>
          <td class="c">—</td>
          <td class="r free-val">Gratis</td>
          <td class="r free-val">Gratis</td>
        </tr>
      </tbody>
    </table>
  </div>

  <!-- Ringkasan harga -->
  <div class="h1-summary">
    <div class="sum-wrap">
      <?php if ($totalSurcharge > 0): ?>
      <div class="sum-row">
        <span>Subtotal harga dasar</span>
        <span class="sv"><?=rp($totalDasar)?></span>
      </div>
      <div class="sum-row s-surge">
        <span>Biaya tambahan ukuran</span>
        <span class="sv">+ <?=rp($totalSurcharge)?></span>
      </div>
      <?php endif; ?>
      <div class="sum-row s-total">
        <span>Total Keseluruhan</span>
        <span class="sv"><?=rp($totalHarga)?></span>
      </div>
      <?php if ($isLunas): ?>
      <div class="sisa-box lunas">
        <span class="sisa-lbl">SUDAH LUNAS</span>
      </div>
      <?php else: ?>
      <div class="sum-row s-dp">
        <span>Yang perlu dibayar DP</span>
        <span class="sv"><?=rp($dpDisplay)?></span>
      </div>
      <div class="sisa-box">
        <span class="sisa-lbl">Sisa Pembayaran</span>
        <span class="sisa-val"><?=rp($sisaBayarDisplay)?></span>
      </div>
      <?php endif; ?>
    </div>
  </div>

  <!-- Catatan order -->
  <?php if ($order['catatan']): ?>
  <div class="h1-catatan">
    <div class="catatan-box">
      <p><strong>Catatan:</strong> <?=e($order['catatan'])?></p>
    </div>
  </div>
  <?php endif; ?>

  <!-- Informasi pembayaran -->
  <div class="h1-payment">
    <div style="height:14px"></div>
    <div class="sec-title">Informasi Pembayaran</div>
    <div class="pay-grid">
      <div class="pay-card">
        <div class="pay-lbl">Metode Pembayaran</div>
        <div class="pay-val">Transfer Bank</div>
        <div class="pay-sub">
          Bank <span data-bank><?=$company['bank']?></span>
          · <span data-rek><?=$company['rekening']?></span>
          a.n <span data-owner><?=$company['owner']?></span>
        </div>
      </div>
      <div class="pay-card">
        <div class="pay-lbl">Ketentuan</div>
        <?php if ($isReseller && $hargaReseller): ?>
          <div class="pay-val">Minimal DP 60%</div>
          <div class="pay-sub">Dibayar sebelum produksi dimulai</div>
        <?php else: ?>
          <div class="pay-val">Minimal DP 60%</div>
          <div class="pay-sub">Dibayar sebelum produksi dimulai</div>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <!-- Footer halaman 1 -->
  <div class="h1-footer">
    <div class="h1-footer-left">
      <strong><?=$company['name']?></strong><br>
      <?=$company['address']?><br>
      <?=$company['phone']?> &nbsp;·&nbsp; <?=$company['email']?>
      <span style="font-size:10px;margin-top:2px;display:block">
        Terima kasih atas kepercayaan Anda.
      </span>
    </div>
    <div class="ttd">
      <div class="ttd-space">
        <div class="ttd-cap">
          <img src="<?=$company['cap']?>" alt="Cap Perusahaan"
               onerror="this.style.display='none'">
        </div>
      </div>
      <div class="ttd-line"></div>
      <div class="ttd-name"><?=$company['name']?></div>
      <div class="ttd-role">Pemilik / Pengelola</div>
    </div>
  </div>

</div><!-- /halaman 1 -->


<!-- ══════════════════════════════════════
     HALAMAN 2 — DAFTAR UKURAN
══════════════════════════════════════ -->
<?php if (!empty($sizeList)):
  $jmlVarian = count($sizeList);
?>
<div class="page">

  <div class="h2-top">
    <div>
      <div class="h2-badge">Lampiran Invoice</div>
      <div class="h2-title">Daftar Ukuran Pesanan</div>
      <div class="h2-sub">Rincian lengkap ukuran, jumlah, dan harga per ukuran</div>
    </div>
    <div class="h2-ref">
      <div class="h2-ref-lbl">Nomer Order</div>
      <div class="h2-ref-val"><?=e($order['kode_order'])?></div>
      <div class="h2-ref-cust"><?=e($order['customer_nama'])?></div>
    </div>
  </div>

  <div class="h2-legend">
    <span class="leg-lbl">Keterangan:</span>
    <div class="leg-item"><div class="leg-dot n"></div> S, M, L, XL — tanpa biaya tambahan</div>
    <?php foreach ($surGroups as $__v => $__sz): ?>
    <div class="leg-item"><div class="leg-dot <?=surTier($__v)?>"></div> <?=e(implode(', ', $__sz))?> — +Rp<?=number_format($__v,0,',','.')?>/pcs</div>
    <?php endforeach; ?>
  </div>

  <div class="h2-stats">
    <div class="stat-c">
      <div class="stat-lbl">Total Qty</div>
      <div class="stat-v"><?=$totalQtySz?> <span style="font-size:11px;font-weight:500;color:var(--ink-3)">pcs</span></div>
    </div>
    <div class="stat-c">
      <div class="stat-lbl">Jumlah Varian</div>
      <div class="stat-v"><?=$jmlVarian?> <span style="font-size:11px;font-weight:500;color:var(--ink-3)">ukuran</span></div>
    </div>
    <div class="stat-c">
      <div class="stat-lbl">Total Biaya Tambahan</div>
      <div class="stat-v orange"><?=$totalSurcharge > 0 ? rp($totalSurcharge) : '—'?></div>
    </div>
    <div class="stat-c">
      <div class="stat-lbl">Total Seluruhnya</div>
      <div class="stat-v"><?=rp($totalHargaSz)?></div>
    </div>
  </div>

  <div class="h2-tbl-wrap">
    <div class="sec-title">Detail Per Ukuran</div>
    <table class="tbl-size">
      <thead>
        <tr>
          <th style="width:52px">Ukuran</th>
          <th class="c" style="width:58px">Qty</th>
          <th class="r" style="width:98px">Harga Dasar</th>
          <th class="c" style="width:118px">Biaya Tambahan</th>
          <th class="r" style="width:98px">Harga/pcs</th>
          <th class="r" style="width:106px">Subtotal</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($sizeList as $s):
          $sur      = (int)($s['surcharge'] ?? 0);
          $q        = (int)($s['qty'] ?? 0);
          $hargaPcs = $hargaDasar + $sur;
          $subtotal = $q * $hargaPcs;
          $rc = 'r' . surTier($sur);
        ?>
        <tr class="<?=$rc?>">
          <td><span class="sz-name"><?=e($s['size'])?></span></td>
          <td class="c" style="font-weight:600"><?=$q?> pcs</td>
          <td class="r"><span class="pr-base"><?=rp($hargaDasar)?></span></td>
          <td class="c">
            <?php if ($sur > 0): ?>
              <span class="bdg <?= ['r'=>'bdg-20','o'=>'bdg-10','a'=>'bdg-5'][surTier($sur)] ?>">+ Rp <?=number_format($sur,0,',','.')?></span>
            <?php else: ?>
              <span class="bdg bdg-std">Standar</span>
            <?php endif; ?>
          </td>
          <td class="r">
            <span class="pr-final <?=$sur > 0 ? 'surge' : 'std'?>"><?=rp($hargaPcs)?></span>
          </td>
          <td class="r">
            <span class="sub-val <?=$sur > 0 ? 'surge' : 'std'?>"><?=rp($subtotal)?></span>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
      <tfoot>
        <tr>
          <td style="text-transform:uppercase;letter-spacing:.5px">Total</td>
          <td class="c"><?=$totalQtySz?> pcs</td>
          <td class="r">—</td>
          <td class="c" style="font-size:11px;opacity:.8">
            <?php if ($totalSurcharge > 0): ?>Tambahan: <?=rp($totalSurcharge)?><?php else: ?>—<?php endif; ?>
          </td>
          <td class="r">—</td>
          <td class="r"><?=rp($totalHargaSz)?></td>
        </tr>
      </tfoot>
    </table>
  </div>

  <?php if ($totalSurcharge > 0): ?>
  <div class="h2-note">
    <div class="h2-note-icon">&#9432;</div>
    <div class="h2-note-txt">
      <strong>Ketentuan biaya tambahan ukuran besar:</strong>
      <?php foreach ($surGroups as $__v => $__sz): ?>
      Ukuran <?=e(joinSizes($__sz))?> dikenakan biaya tambahan <strong>Rp <?=number_format($__v,0,',','.')?> per pcs</strong>.
      <?php endforeach; ?>
      Seluruh biaya tambahan ini sudah termasuk dalam Total Keseluruhan pada halaman invoice.
    </div>
  </div>
  <?php endif; ?>

  <!-- Footer halaman 2 -->
  <div class="h1-footer">
    <div class="h1-footer-left">
      <strong><?=$company['name']?></strong><br>
      <?=$company['address']?><br>
      <?=$company['phone']?> &nbsp;·&nbsp; <?=$company['email']?><br>
      <span style="font-size:10px;margin-top:2px;display:block">
        Terima kasih atas kepercayaan Anda.
      </span>
    </div>
    <div class="h2-footer-right">
      Lampiran dari Invoice <strong style="color:var(--ink-2)"><?=e($order['kode_order'])?></strong><br>
      Pelanggan: <strong style="color:var(--ink-2)"><?=e($order['customer_nama'])?></strong><br>
      <span style="font-size:10px">Halaman 2 dari 3</span>
    </div>
  </div>

</div><!-- /halaman 2 -->
<?php endif; ?>


<!-- ══════════════════════════════════════
     HALAMAN 3 — DESIGN APPROVAL
══════════════════════════════════════ -->
<div class="page">

  <div class="h3-top">
    <div>
      <div class="h2-badge">Lampiran Invoice</div>
      <div class="h3-title">Design Fix</div>
      <div class="h3-sub">Dokumen persetujuan design dari pelanggan</div>
    </div>
    <div class="h3-ref">
       <div class="h2-ref-lbl">Nomer Order</div>
      <div class="h2-ref-val"><?=e($order['kode_order'])?></div>
      <div class="h2-ref-cust"><?=e($order['customer_nama'])?></div>
    </div>
  </div>

  <div class="h3-content">
    <div class="design-frame" id="designFrame">
      <?php if (empty($designFiles)): ?>
        <div class="design-placeholder">
          📁 Belum ada foto design yang diupload
        </div>
      <?php else: ?>
        <div class="design-gallery">
          <?php foreach ($designFiles as $index => $filename):
            $url = BASE_URL . '/uploads/designs/' . rawurlencode($filename);
          ?>
            <div class="design-card">
              <img
                src="<?=$url?>"
                alt="<?=e($filename)?>"
                class="design-image"
                onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';">
              <div class="design-error" style="display:none;">
                ❌ Tidak dapat memuat foto
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>

    <div class="design-info">
      <div class="design-info-label">Catatan untuk pelanggan</div>
      <div class="design-info-text">
        <?php if (!empty($designFiles)): ?>
          Design yang telah disetujui akan langsung diproses ke tahap produksi dan tidak dapat diubah kembali. Mohon pastikan seluruh detail sudah sesuai.
        <?php else: ?>
          Silakan kirimkan foto design final yang telah disetujui ke email kami atau hubungi customer service.
          Dokumen ini akan diperbarui setelah design diterima dan dikonfirmasi.
        <?php endif; ?>
      </div>
    </div>
  </div>

  <!-- Footer halaman 3 -->
  <div class="h1-footer">
    <div class="h1-footer-left">
      <strong><?=$company['name']?></strong><br>
      <?=$company['address']?><br>
      <?=$company['phone']?> &nbsp;·&nbsp; <?=$company['email']?><br>
      <span style="font-size:10px;margin-top:2px;display:block">
        Terima kasih atas kepercayaan Anda.
      </span>
    </div>
    <div class="h2-footer-right">
      Lampiran dari Invoice <strong style="color:var(--ink-2)"><?=e($order['kode_order'])?></strong><br>
      Pelanggan: <strong style="color:var(--ink-2)"><?=e($order['customer_nama'])?></strong><br>
      <span style="font-size:10px">Halaman 3 dari 3</span>
    </div>
  </div>

</div><!-- /halaman 3 -->


<!-- ══════════════════════════════════════
     JAVASCRIPT — Ganti bank otomatis
══════════════════════════════════════ -->
<script>
const bankList = <?= json_encode($bankList, JSON_UNESCAPED_UNICODE) ?>;

function gantiBank(idx) {
  const b = bankList[parseInt(idx)];
  if (!b) return;
  document.querySelectorAll('[data-bank]').forEach(function(el) {
    el.textContent = b.bank;
  });
  document.querySelectorAll('[data-rek]').forEach(function(el) {
    el.textContent = b.rekening;
  });
  document.querySelectorAll('[data-owner]').forEach(function(el) {
    el.textContent = b.owner;
  });
}
</script>

</body>
</html>