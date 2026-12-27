<?php
// pages/reports/index.php — Laporan & Analitik Order
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
requireLogin();
requireAdmin();

$pdo = getDB();

// ── Filter ────────────────────────────────────────────
$dateFrom = $_GET['date_from'] ?? date('Y-m-01');
$dateTo   = $_GET['date_to']   ?? date('Y-m-d');
$status   = $_GET['status']    ?? '';
$customer = sanitizeInt($_GET['customer'] ?? 0);

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom) ||
    !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
    $dateFrom = date('Y-m-01');
    $dateTo   = date('Y-m-d');
}

// ── Helper build WHERE ────────────────────────────────
function buildWhere(string $dateFrom, string $dateTo, string $status, int $customer, string $prefix = ''): array {
    $col    = $prefix ? "{$prefix}." : '';
    $where  = "WHERE {$col}tgl_masuk BETWEEN ? AND ?";
    $params = [$dateFrom, $dateTo];
    if ($status)   { $where .= " AND {$col}status = ?";      $params[] = $status;   }
    if ($customer) { $where .= " AND {$col}customer_id = ?"; $params[] = $customer; }
    return [$where, $params];
}

// ── Revenue & Profit ──────────────────────────────────
[$w, $p] = buildWhere($dateFrom, $dateTo, $status, $customer);
$stmt = $pdo->prepare("
    SELECT COALESCE(SUM(total_harga),0) as total_revenue,
           COALESCE(SUM(profit),0)      as total_profit,
           COALESCE(SUM(total_hpp),0)   as total_hpp,
           COUNT(*)                     as total_orders,
           COALESCE(AVG(total_harga),0) as avg_order_value
    FROM orders $w
");
$stmt->execute($p);
$kpi = $stmt->fetch(PDO::FETCH_ASSOC);

$totalRevenue  = (float)$kpi['total_revenue'];
$totalProfit   = (float)$kpi['total_profit'];
$totalHPP      = (float)$kpi['total_hpp'];
$totalOrders   = (int)  $kpi['total_orders'];
$avgOrderValue = (float)$kpi['avg_order_value'];
$profitMargin  = $totalRevenue > 0 ? round(($totalProfit / $totalRevenue) * 100, 1) : 0;

// ── Previous period ───────────────────────────────────
$diffDays = (strtotime($dateTo) - strtotime($dateFrom)) / 86400 + 1;
$prevFrom = date('Y-m-d', strtotime($dateFrom) - $diffDays * 86400);
$prevTo   = date('Y-m-d', strtotime($dateFrom) - 86400);
[$wp, $pp] = buildWhere($prevFrom, $prevTo, $status, $customer);
$stmt = $pdo->prepare("
    SELECT COALESCE(SUM(total_harga),0) as prev_revenue,
           COALESCE(SUM(profit),0)      as prev_profit,
           COUNT(*)                     as prev_orders
    FROM orders $wp
");
$stmt->execute($pp);
$prev        = $stmt->fetch(PDO::FETCH_ASSOC);
$prevRevenue = (float)$prev['prev_revenue'];
$prevProfit  = (float)$prev['prev_profit'];
$prevOrders  = (int)  $prev['prev_orders'];

function growthPct(float $now, float $old): ?float {
    if ($old <= 0) return null;
    return round((($now - $old) / $old) * 100, 1);
}
$growthRevenue = growthPct($totalRevenue, $prevRevenue);
$growthProfit  = growthPct($totalProfit,  $prevProfit);
$growthOrders  = growthPct((float)$totalOrders, (float)$prevOrders);

// ── Order by status ───────────────────────────────────
[$wSt, $pSt] = buildWhere($dateFrom, $dateTo, '', $customer);
$stmt = $pdo->prepare("SELECT status, COUNT(*) as count FROM orders $wSt GROUP BY status");
$stmt->execute($pSt);
$byStatus = ['pending'=>0,'proses'=>0,'selesai'=>0,'batal'=>0];
foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row)
    $byStatus[$row['status']] = (int)$row['count'];

// ── Piutang ───────────────────────────────────────────
[$wUnpaid, $pUnpaid] = buildWhere($dateFrom, $dateTo, '', $customer);
$stmt = $pdo->prepare("
    SELECT COUNT(*) as count, COALESCE(SUM(total_harga + total_surcharge - dp),0) as total_sisa
    FROM orders $wUnpaid AND status != 'batal' AND payment_status <> 'lunas' AND (total_harga + total_surcharge - dp) > 0
");
$stmt->execute($pUnpaid);
$unpaid      = $stmt->fetch(PDO::FETCH_ASSOC);
$unpaidCount = (int)  $unpaid['count'];
$unpaidTotal = (float)$unpaid['total_sisa'];

// ── Daily Revenue ─────────────────────────────────────
[$wDay, $pDay] = buildWhere($dateFrom, $dateTo, '', $customer);
$stmt = $pdo->prepare("
    SELECT DATE(tgl_masuk) as date, COUNT(*) as order_count,
           COALESCE(SUM(total_harga),0) as daily_revenue,
           COALESCE(SUM(profit),0)      as daily_profit
    FROM orders $wDay GROUP BY DATE(tgl_masuk) ORDER BY date ASC
");
$stmt->execute($pDay);
$dailyData  = $stmt->fetchAll(PDO::FETCH_ASSOC);
$maxRevenue = $dailyData ? max(array_column($dailyData,'daily_revenue')) : 1;
$maxRevenue = $maxRevenue ?: 1;

// ── Top Customers ─────────────────────────────────────
[$wCust, $pCust] = buildWhere($dateFrom, $dateTo, '', $customer, 'o');
$stmt = $pdo->prepare("
    SELECT c.nama, COUNT(o.id) as order_count,
           COALESCE(SUM(o.total_harga),0) as revenue,
           COALESCE(SUM(o.profit),0)      as profit
    FROM orders o JOIN customers c ON o.customer_id = c.id
    $wCust GROUP BY o.customer_id, c.nama ORDER BY revenue DESC LIMIT 5
");
$stmt->execute($pCust);
$topCustomers = $stmt->fetchAll(PDO::FETCH_ASSOC);
$maxCustRev   = $topCustomers ? max(array_column($topCustomers,'revenue')) : 1;
$maxCustRev   = $maxCustRev ?: 1;

// ── Top 10 Orders ─────────────────────────────────────
[$wTop, $pTop] = buildWhere($dateFrom, $dateTo, $status, $customer, 'o');
$stmt = $pdo->prepare("
    SELECT o.id, o.kode_order, o.nama_produk, c.nama as customer_nama,
           o.qty, o.total_harga as revenue, o.profit,
           IF(o.payment_status = 'lunas', 0, GREATEST(o.total_harga + o.total_surcharge - o.dp, 0)) AS sisa_bayar, o.status, o.tgl_deadline
    FROM orders o JOIN customers c ON o.customer_id = c.id
    $wTop ORDER BY o.profit DESC LIMIT 10
");
$stmt->execute($pTop);
$topOrders = $stmt->fetchAll(PDO::FETCH_ASSOC);

// ── Customers for filter ──────────────────────────────
$customers = $pdo->query("SELECT id, nama FROM customers ORDER BY nama ASC")->fetchAll(PDO::FETCH_ASSOC);

// ── Helpers ───────────────────────────────────────────
function rp(float $n): string {
    if ($n >= 1_000_000) return 'Rp ' . number_format($n/1_000_000, 1, ',', '.') . ' jt';
    return 'Rp ' . number_format($n, 0, ',', '.');
}
function rpFull(float $n): string {
    return 'Rp ' . number_format($n, 0, ',', '.');
}

$pageTitle      = 'Laporan & Analitik';
$pageBreadcrumb = 'Laporan → Dashboard';
ob_start();
?>

<style>
/* ════════════════════════════════════════════════════
   BASE RESET & iOS / Android Cross-Platform Fixes
   ════════════════════════════════════════════════════ */

/* Prevent iOS text size adjustment */
* { -webkit-text-size-adjust: 100%; text-size-adjust: 100%; }

/* Box sizing universal */
*, *::before, *::after { box-sizing: border-box; }

/* ── Input & Select: Fix iOS Safari native appearance ── */
input[type="date"],
input[type="text"],
input[type="number"],
select,
textarea,
button {
    /* Hapus native iOS styling */
    -webkit-appearance: none;
    -moz-appearance: none;
    appearance: none;
    /* Minimum 16px agar tidak auto-zoom di iOS */
    font-size: 16px;
    font-family: inherit;
    /* Prevent tap callout */
    -webkit-tap-highlight-color: transparent;
}

/* Date input fix Safari */
input[type="date"] {
    min-height: 44px; /* Apple HIG minimum touch target */
    line-height: 1.4;
    color: #111827;
    background-color: #fff;
    cursor: pointer;
    padding: 10px 12px;
}

/* Pastikan teks date input terlihat di iOS */
input[type="date"]::-webkit-date-and-time-value {
    text-align: left;
    min-height: 1.4em;
}

/* Select: custom arrow, hapus default iOS */
select {
    background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='14' height='14' viewBox='0 0 14 14'%3E%3Cpath fill='%236b7280' d='M7 9.5L2 4h10z'/%3E%3C/svg%3E");
    background-repeat: no-repeat;
    background-position: right 10px center;
    background-color: #fff;
    padding-right: 34px;
    min-height: 44px;
    color: #111827;
    cursor: pointer;
}

/* Button: hapus iOS default & pastikan touch target cukup besar */
button {
    cursor: pointer;
    touch-action: manipulation; /* prevent double-tap zoom */
    min-height: 44px;
    border: none;
    background: none;
}

/* Link: hapus iOS tap highlight */
a {
    -webkit-tap-highlight-color: transparent;
    touch-action: manipulation;
}

/* ── Scrollbar tipis ── */
.thin-scroll::-webkit-scrollbar { width: 4px; height: 4px; }
.thin-scroll::-webkit-scrollbar-track { background: transparent; }
.thin-scroll::-webkit-scrollbar-thumb { background: #d1d5db; border-radius: 99px; }

/* Momentum scroll di iOS */
.thin-scroll,
.overflow-x-auto,
.overflow-y-auto {
    -webkit-overflow-scrolling: touch;
}

/* ── Bar animasi ── */
.bar-fill {
    -webkit-transition: width .5s cubic-bezier(.4,0,.2,1);
    transition: width .5s cubic-bezier(.4,0,.2,1);
}

/* ── KPI Card ── */
.kpi-card {
    -webkit-transition: -webkit-transform .15s, box-shadow .15s;
    transition: transform .15s, box-shadow .15s;
    /* GPU layer untuk smooth rendering di iOS */
    -webkit-transform: translateZ(0);
    transform: translateZ(0);
    -webkit-backface-visibility: hidden;
    backface-visibility: hidden;
    /* Fix: border-radius clip di Safari */
    -webkit-mask-image: -webkit-radial-gradient(white, black);
    isolation: isolate;
    will-change: transform;
}
.kpi-card:active {
    -webkit-transform: scale(0.98) translateZ(0);
    transform: scale(0.98) translateZ(0);
}

/* ── Gradient dengan webkit prefix ── */
.grad-blue    { background: -webkit-linear-gradient(135deg,#3b82f6,#1d4ed8); background: linear-gradient(135deg,#3b82f6,#1d4ed8); }
.grad-green   { background: -webkit-linear-gradient(135deg,#10b981,#047857); background: linear-gradient(135deg,#10b981,#047857); }
.grad-violet  { background: -webkit-linear-gradient(135deg,#8b5cf6,#6d28d9); background: linear-gradient(135deg,#8b5cf6,#6d28d9); }
.grad-rose    { background: -webkit-linear-gradient(135deg,#f43f5e,#be123c); background: linear-gradient(135deg,#f43f5e,#be123c); }

/* ── Tabel row hover ── */
.tbl-row:hover td { background: #f8fafc; }

/* ── Rounded + overflow fix di Safari ── */
.card-overflow {
    overflow: hidden;
    border-radius: 1rem;
    -webkit-mask-image: -webkit-radial-gradient(white, black);
}

/* ── Safe area untuk iPhone notch / Dynamic Island ── */
.safe-wrap {
    padding-left: max(12px, env(safe-area-inset-left));
    padding-right: max(12px, env(safe-area-inset-right));
    padding-bottom: max(40px, env(safe-area-inset-bottom));
}

/* ── Flexbox gap fallback untuk Safari < 14 ── */
.shortcut-row { display: -webkit-flex; display: flex; -webkit-flex-wrap: wrap; flex-wrap: wrap; gap: 8px; margin-top: 12px; margin-bottom: 12px; }
.shortcut-row > * { flex-shrink: 0; }

/* ── Grid fallback ── */
.grid-kpi-1 {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 12px;
}
.grid-kpi-2 {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 12px;
}
.grid-filter {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 12px;
}
@media (min-width: 640px) {
    .grid-kpi-2  { grid-template-columns: repeat(3, 1fr); }
    .grid-filter { grid-template-columns: repeat(2, 1fr); }
}
@media (min-width: 1024px) {
    .grid-kpi-1  { grid-template-columns: repeat(4, 1fr); }
    .grid-kpi-2  { grid-template-columns: repeat(4, 1fr); }
    .grid-filter { grid-template-columns: repeat(4, 1fr); }
}

/* ── Status+Daily row ── */
.grid-status-daily {
    display: grid;
    grid-template-columns: 1fr;
    gap: 16px;
}
@media (min-width: 1024px) {
    .grid-status-daily { grid-template-columns: 1fr 2fr; }
}

/* ── Text overflow fix ── */
.kpi-value {
    word-break: break-word;
    overflow-wrap: break-word;
    -webkit-hyphens: auto;
    hyphens: auto;
    line-height: 1.2;
}

/* ── Layar sangat kecil (iPhone SE lama, < 375px) ── */
@media (max-width: 374px) {
    .grid-kpi-1,
    .grid-kpi-2 {
        grid-template-columns: repeat(2, 1fr);
        gap: 8px;
    }
    .kpi-value { font-size: 1rem !important; }
    .grid-filter { grid-template-columns: 1fr; }
}

/* ── Focus ring yang bagus di semua browser ── */
input:focus, select:focus, button:focus {
    outline: 2px solid #3b82f6;
    outline-offset: 2px;
}
input:focus-visible, select:focus-visible, button:focus-visible {
    outline: 2px solid #3b82f6;
    outline-offset: 2px;
}

/* ── Opacity utility ── */
.opacity-60 { opacity: .6; }
.opacity-80 { opacity: .8; }

/* ── White/opacity untuk badge dalam gradient card ── */
.badge-white-20 {
    background-color: rgba(255,255,255,0.2);
    color: #fff;
}
.badge-red-light {
    background-color: rgba(254,202,202,0.3);
    color: #fecaca;
}
</style>

<div class="safe-wrap max-w-7xl mx-auto px-3 sm:px-5 lg:px-6 pb-10">

  <!-- ══════════════════════════════════════════
       HEADER
  ══════════════════════════════════════════ -->
  <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:flex-end;gap:12px;margin-bottom:24px;padding-top:8px;">
    <div>
      <h2 style="font-size:1.5rem;font-weight:800;color:#111827;letter-spacing:-0.02em;margin:0 0 2px;">Laporan &amp; Analitik</h2>
      <p style="font-size:0.75rem;color:#6b7280;margin:0;">
        Periode: <span style="font-weight:600;color:#374151;"><?=date('d M Y', strtotime($dateFrom))?> – <?=date('d M Y', strtotime($dateTo))?></span>
      </p>
    </div>
    <span style="font-size:0.7rem;color:#9ca3af;display:none;" class="sm-show">Diperbarui: <?=date('d M Y, H:i')?></span>
  </div>

  <!-- ══════════════════════════════════════════
       FILTER
  ══════════════════════════════════════════ -->
  <div style="background:#fff;border-radius:1rem;border:1px solid #f3f4f6;box-shadow:0 1px 3px rgba(0,0,0,.06);padding:16px;margin-bottom:20px;">
    <p style="font-size:0.65rem;font-weight:700;color:#9ca3af;letter-spacing:.08em;text-transform:uppercase;margin:0 0 12px;">Filter Data</p>
    <form method="GET" style="margin:0;">

      <!-- Grid 2x2 / 4 kolom -->
      <div class="grid-filter" style="margin-bottom:0;">

        <div>
          <label style="display:block;font-size:0.7rem;font-weight:600;color:#4b5563;margin-bottom:4px;">Dari Tanggal</label>
          <input type="date" name="date_from" value="<?=e($dateFrom)?>"
                 style="width:100%;border:1px solid #e5e7eb;border-radius:8px;padding:10px 12px;color:#111827;background:#fff;">
        </div>

        <div>
          <label style="display:block;font-size:0.7rem;font-weight:600;color:#4b5563;margin-bottom:4px;">Sampai Tanggal</label>
          <input type="date" name="date_to" value="<?=e($dateTo)?>"
                 style="width:100%;border:1px solid #e5e7eb;border-radius:8px;padding:10px 12px;color:#111827;background:#fff;">
        </div>

        <div>
          <label style="display:block;font-size:0.7rem;font-weight:600;color:#4b5563;margin-bottom:4px;">Status</label>
          <select name="status"
                  style="width:100%;border:1px solid #e5e7eb;border-radius:8px;padding:10px 12px;color:#111827;">
            <option value="">Semua Status</option>
            <option value="pending"  <?=$status==='pending' ?'selected':''?>>Pending</option>
            <option value="proses"   <?=$status==='proses'  ?'selected':''?>>Proses</option>
            <option value="selesai"  <?=$status==='selesai' ?'selected':''?>>Selesai</option>
            <option value="batal"    <?=$status==='batal'   ?'selected':''?>>Dibatalkan</option>
          </select>
        </div>

        <div>
          <label style="display:block;font-size:0.7rem;font-weight:600;color:#4b5563;margin-bottom:4px;">Pelanggan</label>
          <select name="customer"
                  style="width:100%;border:1px solid #e5e7eb;border-radius:8px;padding:10px 12px;color:#111827;">
            <option value="">Semua Pelanggan</option>
            <?php foreach ($customers as $c): ?>
            <option value="<?=$c['id']?>" <?=$customer==$c['id']?'selected':''?>><?=e($c['nama'])?></option>
            <?php endforeach; ?>
          </select>
        </div>

      </div>

      <!-- Shortcut periode -->
      <div class="shortcut-row">
        <?php
        $tdM   = (int)date('m'); $tdY = (int)date('Y');
        $prevM = $tdM === 1 ? 12 : $tdM - 1;
        $prevY = $tdM === 1 ? $tdY - 1 : $tdY;
        $shortcuts = [
          'Hari Ini'   => [date('Y-m-d'),                                    date('Y-m-d')],
          '7 Hari'     => [date('Y-m-d', strtotime('-6 days')),              date('Y-m-d')],
          'Bulan Ini'  => [date('Y-m-01'),                                   date('Y-m-d')],
          'Bulan Lalu' => [date('Y-m-01', mktime(0,0,0,$prevM,1,$prevY)),  date('Y-m-t', mktime(0,0,0,$prevM,1,$prevY))],
          'Tahun Ini'  => [date('Y-01-01'),                                  date('Y-m-d')],
        ];
        foreach ($shortcuts as $label => [$f, $t]):
          $active = ($dateFrom === $f && $dateTo === $t);
          $sc_style = $active
            ? 'background:#2563eb;color:#fff;'
            : 'background:#f3f4f6;color:#4b5563;';
        ?>
        <a href="?date_from=<?=$f?>&date_to=<?=$t?>&status=<?=urlencode($status)?>&customer=<?=$customer?>"
           style="<?=$sc_style?>font-size:0.72rem;font-weight:600;padding:8px 12px;border-radius:8px;text-decoration:none;display:inline-block;line-height:1;white-space:nowrap;">
          <?=$label?>
        </a>
        <?php endforeach; ?>
      </div>

      <!-- Tombol -->
      <div style="display:flex;gap:8px;border-top:1px solid #f3f4f6;padding-top:12px;">
        <button type="submit"
                style="padding:10px 20px;background:#2563eb;color:#fff;font-size:0.85rem;font-weight:600;border-radius:10px;min-height:44px;">
          Terapkan Filter
        </button>
        <a href="<?=BASE_URL?>/reports"
           style="padding:10px 20px;background:#f3f4f6;color:#374151;font-size:0.85rem;font-weight:600;border-radius:10px;text-decoration:none;display:inline-flex;align-items:center;min-height:44px;">
          Reset
        </a>
        <a href="<?=BASE_URL?>/print/laporan?<?=e(http_build_query(['date_from' => $dateFrom, 'date_to' => $dateTo, 'status' => $status, 'customer' => $customer ?: '', 'cetak' => 1]))?>"
           target="_blank" rel="noopener"
           style="margin-left:auto;padding:10px 20px;background:#1e3a8a;color:#fff;font-size:0.85rem;font-weight:600;border-radius:10px;text-decoration:none;display:inline-flex;align-items:center;gap:6px;min-height:44px;">
          <svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4"/></svg>
          Cetak Laporan
        </a>
      </div>

    </form>
  </div>

  <!-- ══════════════════════════════════════════
       ALERT PIUTANG
  ══════════════════════════════════════════ -->
  <?php if ($unpaidCount > 0): ?>
  <div style="display:flex;align-items:flex-start;gap:12px;background:#fffbeb;border:1px solid #fcd34d;border-radius:10px;padding:12px 16px;margin-bottom:20px;">
    <svg style="width:20px;height:20px;color:#f59e0b;flex-shrink:0;margin-top:2px;" fill="currentColor" viewBox="0 0 20 20">
      <path fill-rule="evenodd" d="M8.257 3.099c.765-1.36 2.722-1.36 3.486 0l5.58 9.92c.75 1.334-.213 2.98-1.742 2.98H4.42c-1.53 0-2.493-1.646-1.743-2.98l5.58-9.92zM11 13a1 1 0 11-2 0 1 1 0 012 0zm-1-8a1 1 0 00-1 1v3a1 1 0 002 0V6a1 1 0 00-1-1z" clip-rule="evenodd"/>
    </svg>
    <div>
      <p style="font-size:0.85rem;font-weight:700;color:#92400e;margin:0 0 2px;">Piutang Belum Lunas</p>
      <p style="font-size:0.75rem;color:#b45309;margin:0;">
        <strong><?=$unpaidCount?> order</strong> belum lunas dengan total sisa <strong><?=rpFull($unpaidTotal)?></strong> pada periode ini.
      </p>
    </div>
  </div>
  <?php endif; ?>

  <!-- ══════════════════════════════════════════
       KPI CARDS — BARIS 1
  ══════════════════════════════════════════ -->
  <div class="grid-kpi-1" style="margin-bottom:12px;">

    <?php
    $kpiCards = [
      ['label'=>'Total Revenue', 'value'=>rp($totalRevenue), 'growth'=>$growthRevenue, 'grad'=>'grad-blue'],
      ['label'=>'Total Profit',  'value'=>rp($totalProfit),  'growth'=>$growthProfit,  'grad'=>'grad-green'],
      ['label'=>'Total Order',   'value'=>$totalOrders.' <span style="font-size:.9rem;opacity:.7;">order</span>', 'growth'=>$growthOrders, 'grad'=>'grad-violet'],
    ];
    foreach ($kpiCards as $card): ?>
    <div class="kpi-card <?=$card['grad']?>" style="border-radius:1rem;padding:16px;color:#fff;box-shadow:0 4px 12px rgba(0,0,0,.12);">
      <p style="font-size:0.65rem;font-weight:600;opacity:.8;text-transform:uppercase;letter-spacing:.06em;margin:0 0 6px;"><?=$card['label']?></p>
      <p class="kpi-value" style="font-size:1.2rem;font-weight:800;margin:0 0 8px;"><?=$card['value']?></p>
      <?php if ($card['growth'] !== null): $up = $card['growth'] >= 0; ?>
      <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;">
        <span style="font-size:0.7rem;font-weight:700;padding:2px 8px;border-radius:99px;<?=$up?'background:rgba(255,255,255,.2);color:#fff;':'background:rgba(254,202,202,.3);color:#fecaca;'?>">
          <?=$up?'↑':'↓'?> <?=abs($card['growth'])?>%
        </span>
        <span style="font-size:0.7rem;opacity:.6;">vs periode lalu</span>
      </div>
      <?php endif; ?>
    </div>
    <?php endforeach; ?>

    <!-- Profit Margin -->
    <div class="kpi-card grad-rose" style="border-radius:1rem;padding:16px;color:#fff;box-shadow:0 4px 12px rgba(0,0,0,.12);">
      <p style="font-size:0.65rem;font-weight:600;opacity:.8;text-transform:uppercase;letter-spacing:.06em;margin:0 0 6px;">Profit Margin</p>
      <p class="kpi-value" style="font-size:1.2rem;font-weight:800;margin:0 0 8px;"><?=$profitMargin?>%</p>
      <div style="width:100%;background:rgba(255,255,255,.2);border-radius:99px;height:5px;margin-bottom:6px;">
        <div class="bar-fill" style="width:<?=min($profitMargin,100)?>%;height:5px;background:#fff;border-radius:99px;"></div>
      </div>
      <p style="font-size:0.7rem;opacity:.6;margin:0;">Avg: <?=rp($avgOrderValue)?></p>
    </div>

  </div>

  <!-- ══════════════════════════════════════════
       KPI CARDS — BARIS 2
  ══════════════════════════════════════════ -->
  <div class="grid-kpi-2" style="margin-bottom:20px;">

    <?php
    $kpi2 = [
      ['lbl'=>'Total HPP',           'val'=>rp($totalHPP),      'sub'=>rpFull($totalHPP),             'ac'=>'#374151', 'warn'=>false],
      ['lbl'=>'Avg. Nilai Order',    'val'=>rp($avgOrderValue), 'sub'=>'Per order',                   'ac'=>'#374151', 'warn'=>false],
      ['lbl'=>'Piutang Belum Lunas', 'val'=>rp($unpaidTotal),   'sub'=>$unpaidCount.' order',         'ac'=>($unpaidTotal>0?'#d97706':'#374151'), 'warn'=>$unpaidTotal>0],
      ['lbl'=>'Order Selesai',       'val'=>$byStatus['selesai'],'sub'=>($totalOrders>0?round(($byStatus['selesai']/$totalOrders)*100):0).'% completion','ac'=>'#059669','warn'=>false],
    ];
    foreach ($kpi2 as $k):
      $border = $k['warn'] ? '1px solid #fcd34d' : '1px solid #f3f4f6';
      $lbl_c  = $k['warn'] ? '#f59e0b' : '#9ca3af';
    ?>
    <div style="background:#fff;border-radius:10px;border:<?=$border?>;box-shadow:0 1px 3px rgba(0,0,0,.05);padding:14px;">
      <p style="font-size:0.65rem;font-weight:600;text-transform:uppercase;letter-spacing:.05em;color:<?=$lbl_c?>;margin:0 0 4px;"><?=$k['lbl']?></p>
      <p style="font-size:1.05rem;font-weight:800;color:<?=$k['ac']?>;margin:0 0 2px;" class="kpi-value"><?=$k['val']?></p>
      <p style="font-size:0.7rem;color:#9ca3af;margin:0;"><?=$k['sub']?></p>
    </div>
    <?php endforeach; ?>

  </div>

  <!-- ══════════════════════════════════════════
       STATUS + DAILY REVENUE
  ══════════════════════════════════════════ -->
  <div class="grid-status-daily" style="margin-bottom:16px;">

    <!-- Status Breakdown -->
    <div style="background:#fff;border-radius:1rem;border:1px solid #f3f4f6;box-shadow:0 1px 3px rgba(0,0,0,.05);padding:16px;">
      <p style="font-size:0.65rem;font-weight:700;color:#9ca3af;letter-spacing:.08em;text-transform:uppercase;margin:0 0 16px;">Status Order</p>

      <?php
      $statusItems = [
        ['key'=>'pending','label'=>'Pending',    'hex'=>'#f59e0b','bg'=>'#fffbeb','tc'=>'#92400e'],
        ['key'=>'proses', 'label'=>'Proses',     'hex'=>'#3b82f6','bg'=>'#eff6ff','tc'=>'#1e40af'],
        ['key'=>'selesai','label'=>'Selesai',    'hex'=>'#10b981','bg'=>'#ecfdf5','tc'=>'#065f46'],
        ['key'=>'batal',  'label'=>'Dibatalkan', 'hex'=>'#f87171','bg'=>'#fef2f2','tc'=>'#991b1b'],
      ];
      foreach ($statusItems as $si):
        $cnt = $byStatus[$si['key']];
        $pct = $totalOrders > 0 ? round(($cnt / $totalOrders) * 100) : 0;
      ?>
      <div style="margin-bottom:12px;">
        <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:4px;">
          <div style="display:flex;align-items:center;gap:8px;">
            <div style="width:10px;height:10px;border-radius:50%;background:<?=$si['hex']?>;flex-shrink:0;"></div>
            <span style="font-size:0.85rem;font-weight:600;color:#374151;"><?=$si['label']?></span>
          </div>
          <div style="display:flex;align-items:center;gap:8px;">
            <span style="font-size:0.85rem;font-weight:800;color:#111827;"><?=$cnt?></span>
            <span style="font-size:0.7rem;font-weight:600;color:<?=$si['tc']?>;background:<?=$si['bg']?>;padding:2px 6px;border-radius:5px;"><?=$pct?>%</span>
          </div>
        </div>
        <div style="width:100%;background:#f3f4f6;border-radius:99px;height:6px;overflow:hidden;">
          <div class="bar-fill" style="width:<?=$pct?>%;height:6px;background:<?=$si['hex']?>;border-radius:99px;"></div>
        </div>
      </div>
      <?php endforeach; ?>

      <div style="border-top:1px solid #f3f4f6;margin-top:12px;padding-top:10px;display:flex;justify-content:space-between;align-items:center;">
        <span style="font-size:0.7rem;color:#9ca3af;font-weight:600;">Total</span>
        <span style="font-size:0.85rem;font-weight:800;color:#111827;"><?=$totalOrders?> order</span>
      </div>
    </div>

    <!-- Daily Revenue Chart -->
    <div style="background:#fff;border-radius:1rem;border:1px solid #f3f4f6;box-shadow:0 1px 3px rgba(0,0,0,.05);padding:16px;">
      <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:16px;">
        <p style="font-size:0.65rem;font-weight:700;color:#9ca3af;letter-spacing:.08em;text-transform:uppercase;margin:0;">Revenue Harian</p>
        <span style="font-size:0.7rem;color:#9ca3af;"><?=count($dailyData)?> hari</span>
      </div>

      <?php if (empty($dailyData)): ?>
        <div style="display:flex;align-items:center;justify-content:center;height:100px;color:#9ca3af;font-size:0.85rem;">Tidak ada data</div>
      <?php else: ?>
        <div class="thin-scroll" style="max-height:280px;overflow-y:auto;padding-right:4px;">
          <?php foreach (array_reverse($dailyData) as $daily):
            $barW    = ($daily['daily_revenue'] / $maxRevenue) * 100;
            $profitW = $daily['daily_revenue'] > 0 ? ($daily['daily_profit'] / $daily['daily_revenue']) * 100 : 0;
          ?>
          <div style="margin-bottom:10px;">
            <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:3px;">
              <div style="display:flex;align-items:center;gap:8px;">
                <span style="font-size:0.72rem;font-weight:600;color:#4b5563;min-width:50px;"><?=date('d M', strtotime($daily['date']))?></span>
                <span style="font-size:0.7rem;color:#9ca3af;"><?=$daily['order_count']?> order</span>
              </div>
              <div style="display:flex;align-items:center;gap:10px;">
                <span style="font-size:0.7rem;color:#059669;font-weight:600;">+<?=rpFull($daily['daily_profit'])?></span>
                <span style="font-size:0.72rem;font-weight:700;color:#111827;"><?=rpFull($daily['daily_revenue'])?></span>
              </div>
            </div>
            <div style="width:100%;background:#f3f4f6;border-radius:99px;height:7px;overflow:hidden;position:relative;">
              <div class="bar-fill" style="position:absolute;inset:0;width:<?=$barW?>%;background:#bfdbfe;border-radius:99px;"></div>
              <div class="bar-fill" style="position:absolute;inset:0;width:<?=$profitW * $barW / 100?>%;background:#34d399;border-radius:99px;"></div>
            </div>
          </div>
          <?php endforeach; ?>
        </div>
        <div style="display:flex;align-items:center;gap:16px;margin-top:10px;padding-top:8px;border-top:1px solid #f3f4f6;">
          <div style="display:flex;align-items:center;gap:5px;"><div style="width:12px;height:7px;background:#bfdbfe;border-radius:3px;"></div><span style="font-size:0.7rem;color:#6b7280;">Revenue</span></div>
          <div style="display:flex;align-items:center;gap:5px;"><div style="width:12px;height:7px;background:#34d399;border-radius:3px;"></div><span style="font-size:0.7rem;color:#6b7280;">Profit</span></div>
        </div>
      <?php endif; ?>
    </div>

  </div>

  <!-- ══════════════════════════════════════════
       TOP 5 CUSTOMERS
  ══════════════════════════════════════════ -->
  <?php if (!empty($topCustomers)): ?>
  <div style="background:#fff;border-radius:1rem;border:1px solid #f3f4f6;box-shadow:0 1px 3px rgba(0,0,0,.05);padding:16px;margin-bottom:16px;">
    <p style="font-size:0.65rem;font-weight:700;color:#9ca3af;letter-spacing:.08em;text-transform:uppercase;margin:0 0 16px;">Top 5 Pelanggan</p>
    <?php
    $cColors = ['#3b82f6','#10b981','#8b5cf6','#f59e0b','#f43f5e'];
    foreach ($topCustomers as $i => $tc):
      $barW = ($tc['revenue'] / $maxCustRev) * 100;
      $hex  = $cColors[$i] ?? '#9ca3af';
    ?>
    <div style="display:flex;align-items:center;gap:10px;margin-bottom:12px;">
      <div style="width:24px;height:24px;border-radius:50%;background:<?=$hex?>;color:#fff;font-size:0.7rem;font-weight:700;display:flex;align-items:center;justify-content:center;flex-shrink:0;">
        <?=$i+1?>
      </div>
      <div style="flex:1;min-width:0;">
        <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:3px;">
          <span style="font-size:0.85rem;font-weight:600;color:#1f2937;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;max-width:55%;"><?=e($tc['nama'])?></span>
          <div style="display:flex;align-items:center;gap:10px;flex-shrink:0;">
            <span style="font-size:0.7rem;color:#059669;font-weight:600;"><?=rpFull($tc['profit'])?></span>
            <span style="font-size:0.82rem;font-weight:700;color:#111827;"><?=rpFull($tc['revenue'])?></span>
          </div>
        </div>
        <div style="width:100%;background:#f3f4f6;border-radius:99px;height:5px;overflow:hidden;">
          <div class="bar-fill" style="width:<?=$barW?>%;height:5px;background:<?=$hex?>;border-radius:99px;"></div>
        </div>
      </div>
      <span style="font-size:0.7rem;color:#9ca3af;width:44px;text-align:right;flex-shrink:0;"><?=$tc['order_count']?> order</span>
    </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

  <!-- ══════════════════════════════════════════
       TOP 10 ORDERS TABLE
  ══════════════════════════════════════════ -->
  <div class="card-overflow" style="background:#fff;border:1px solid #f3f4f6;box-shadow:0 1px 3px rgba(0,0,0,.05);">
    <div style="display:flex;align-items:center;justify-content:space-between;padding:14px 16px;border-bottom:1px solid #f3f4f6;">
      <div>
        <p style="font-size:0.85rem;font-weight:700;color:#111827;margin:0 0 2px;">Top 10 Order by Profit</p>
        <p style="font-size:0.7rem;color:#9ca3af;margin:0;">Diurutkan berdasarkan profit tertinggi</p>
      </div>
      <a href="<?=BASE_URL?>/orders"
         style="font-size:0.75rem;color:#2563eb;font-weight:600;text-decoration:none;">Lihat semua →</a>
    </div>

    <?php if (empty($topOrders)): ?>
      <div style="padding:40px;text-align:center;">
        <svg style="width:48px;height:48px;color:#e5e7eb;margin:0 auto 12px;" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
        </svg>
        <p style="font-size:0.85rem;color:#6b7280;font-weight:500;">Tidak ada data order untuk periode ini</p>
      </div>
    <?php else: ?>
    <div class="thin-scroll" style="overflow-x:auto;">
      <table style="width:100%;border-collapse:collapse;font-size:0.82rem;">
        <thead>
          <tr style="background:#f9fafb;">
            <th style="padding:10px 14px;text-align:left;font-size:0.65rem;font-weight:700;color:#6b7280;text-transform:uppercase;letter-spacing:.05em;white-space:nowrap;">Order</th>
            <th style="padding:10px 14px;text-align:right;font-size:0.65rem;font-weight:700;color:#6b7280;text-transform:uppercase;letter-spacing:.05em;white-space:nowrap;">Revenue</th>
            <th style="padding:10px 14px;text-align:right;font-size:0.65rem;font-weight:700;color:#6b7280;text-transform:uppercase;letter-spacing:.05em;white-space:nowrap;">Profit</th>
            <th style="padding:10px 14px;text-align:center;font-size:0.65rem;font-weight:700;color:#6b7280;text-transform:uppercase;letter-spacing:.05em;white-space:nowrap;">Status</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($topOrders as $ord):
            $margin = $ord['revenue'] > 0 ? round(($ord['profit'] / $ord['revenue']) * 100, 1) : 0;
            $stMap = [
              'pending' => ['#fffbeb','#92400e','Pending'],
              'proses'  => ['#eff6ff','#1e40af','Proses'],
              'selesai' => ['#ecfdf5','#065f46','Selesai'],
              'batal'   => ['#fef2f2','#991b1b','Batal'],
            ];
            [$stBg,$stTc,$stLbl] = $stMap[$ord['status']] ?? ['#f3f4f6','#374151','—'];
            $sisaColor = $ord['sisa_bayar'] > 0 ? '#d97706' : '#059669';
          ?>
          <tr class="tbl-row" style="border-top:1px solid #f9fafb;">
            <td style="padding:12px 14px;">
              <a href="<?=BASE_URL?>/orders/detail?id=<?=$ord['id']?>"
                 style="font-weight:700;color:#2563eb;text-decoration:none;font-size:0.8rem;">
                <?=e($ord['kode_order'])?>
              </a>
              <p style="font-size:0.7rem;color:#9ca3af;margin:2px 0 0;"><?=e(mb_strimwidth($ord['nama_produk'],0,20,'…'))?></p>
              <p style="font-size:0.7rem;color:#6b7280;margin:1px 0 0;"><?=e($ord['customer_nama'])?></p>
            </td>
            <td style="padding:12px 14px;text-align:right;font-weight:600;color:#111827;white-space:nowrap;">
              <?=rpFull($ord['revenue'])?>
            </td>
            <td style="padding:12px 14px;text-align:right;font-weight:700;color:#059669;white-space:nowrap;">
              <?=rpFull($ord['profit'])?>
              <div style="font-size:0.65rem;font-weight:600;color:<?=$margin>=30?'#059669':($margin>=15?'#2563eb':'#6b7280')?>;margin-top:2px;"><?=$margin?>%</div>
            </td>
            <td style="padding:12px 14px;text-align:center;">
              <span style="font-size:0.7rem;font-weight:600;padding:4px 8px;border-radius:99px;background:<?=$stBg?>;color:<?=$stTc?>;white-space:nowrap;">
                <?=$stLbl?>
              </span>
              <?php if ($ord['sisa_bayar'] > 0): ?>
              <div style="font-size:0.65rem;color:<?=$sisaColor?>;font-weight:700;margin-top:3px;white-space:nowrap;"><?=rpFull($ord['sisa_bayar'])?></div>
              <?php else: ?>
              <div style="font-size:0.65rem;color:#059669;font-weight:600;margin-top:3px;">Lunas</div>
              <?php endif; ?>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  </div>

</div><!-- /safe-wrap -->

<script>
/* ════════════════════════════════════════════════
   iOS Safari & Android Cross-Platform Script Fix
   ════════════════════════════════════════════════ */
(function() {

  /* ── 1. Bar animasi: iOS kadang tidak trigger CSS transition ── */
  window.addEventListener('load', function() {
    var bars = document.querySelectorAll('.bar-fill');
    bars.forEach(function(bar) {
      var targetW = bar.style.width;
      bar.style.width = '0%';
      bar.style.webkitTransition = 'none';
      bar.style.transition = 'none';
      /* Force reflow */
      void bar.offsetWidth;
      bar.style.webkitTransition = 'width .5s cubic-bezier(.4,0,.2,1)';
      bar.style.transition       = 'width .5s cubic-bezier(.4,0,.2,1)';
      setTimeout(function() { bar.style.width = targetW; }, 80);
    });
  });

  /* ── 2. Date input iOS fix: pastikan warna teks terlihat ── */
  var dateInputs = document.querySelectorAll('input[type="date"]');
  dateInputs.forEach(function(inp) {
    /* Trigger color saat value sudah ada */
    if (inp.value) inp.style.color = '#111827';
    inp.addEventListener('change', function() {
      this.style.color = '#111827';
    });
    /* iOS: kadang perlu ini agar nilai tidak kosong secara visual */
    inp.addEventListener('focus', function() {
      this.style.color = '#111827';
    });
  });

  /* ── 3. Prevent double-tap zoom pada seluruh elemen interaktif ── */
  var touchEls = document.querySelectorAll('a, button, select, input');
  touchEls.forEach(function(el) {
    el.style.touchAction = 'manipulation';
  });

  /* ── 4. Fix: klik area tabel di iOS ── */
  var tblRows = document.querySelectorAll('.tbl-row');
  tblRows.forEach(function(row) {
    var link = row.querySelector('a');
    if (link) {
      row.style.cursor = 'pointer';
      row.addEventListener('click', function(e) {
        if (e.target.tagName !== 'A') link.click();
      });
    }
  });

  /* ── 5. Detect iOS & terapkan font-size 16px paksa ── */
  var isIOS = /iPad|iPhone|iPod/.test(navigator.userAgent) && !window.MSStream;
  if (isIOS) {
    var inputs = document.querySelectorAll('input, select, textarea');
    inputs.forEach(function(el) {
      /* Pastikan tidak ada zoom saat focus */
      if (parseFloat(window.getComputedStyle(el).fontSize) < 16) {
        el.style.fontSize = '16px';
      }
    });
  }

})();
</script>

<?php
$content = ob_get_clean();
$extraScript = '';
require_once __DIR__ . '/../../includes/header.php';
echo $content;
require_once __DIR__ . '/../../includes/footer.php';
?>