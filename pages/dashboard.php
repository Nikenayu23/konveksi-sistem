<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);
// pages/dashboard.php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
requireLogin();
if (isStaff()) {
    redirect(BASE_URL . '/produksi');
}
requireAdmin();

$pdo  = getDB();
$user = currentUser();

// --- Bulan & tahun aktif ---
$bulan = (int)($_GET['bulan'] ?? date('n'));
$tahun = (int)($_GET['tahun'] ?? date('Y'));
$bln2  = sprintf('%02d', $bulan);

// ── Statistik bulan ini ──────────────────────────────────────
$stmtTotal = $pdo->prepare("
    SELECT COUNT(*) as jml,
           COALESCE(SUM(total_harga),0) as pemasukan_kotor,
           COALESCE(SUM(total_hpp),0)   as total_hpp,
           COALESCE(SUM(profit),0)      as profit_kotor
    FROM orders
    WHERE MONTH(tgl_masuk)=? AND YEAR(tgl_masuk)=?
      AND status != 'batal'
");
$stmtTotal->execute([$bulan, $tahun]);
$statsBulan = $stmtTotal->fetch();

$totalExpense = 0;
$profitBersih = (float)$statsBulan['profit_kotor'] - $totalExpense;

// ✅ OPTIMIZATION: Status order dengan single query (tidak loop)
$stmtStatus = $pdo->prepare("
    SELECT status, COUNT(*) as jml FROM orders
    WHERE MONTH(tgl_masuk)=? AND YEAR(tgl_masuk)=?
    GROUP BY status
");
$stmtStatus->execute([$bulan, $tahun]);
$statusMap = array_column($stmtStatus->fetchAll(), 'jml', 'status');

// ── Order mendekati deadline ──
$stmtDeadline = $pdo->prepare("
    SELECT o.id, o.kode_order, o.nama_produk, o.tgl_deadline, o.status, c.nama as customer_nama
    FROM orders o
    JOIN customers c ON o.customer_id = c.id
    WHERE o.tgl_deadline BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY)
      AND o.status IN ('pending','proses')
    ORDER BY o.tgl_deadline ASC
    LIMIT 5
");
$stmtDeadline->execute();
$nearDeadline = $stmtDeadline->fetchAll(PDO::FETCH_ASSOC);

// ── Order terbaru ──
$stmtRecent = $pdo->prepare("
    SELECT o.id, o.kode_order, o.nama_produk, o.customer_id, o.profit, o.status, c.nama as customer_nama
    FROM orders o
    JOIN customers c ON o.customer_id = c.id
    ORDER BY o.created_at DESC
    LIMIT 6
");
$stmtRecent->execute();
$recentOrders = $stmtRecent->fetchAll(PDO::FETCH_ASSOC);

// ── ✅ OPTIMIZATION: Grafik 6 bulan - single query ──
$namaBulan = ['','Jan','Feb','Mar','Apr','Mei','Jun','Jul','Agu','Sep','Okt','Nov','Des'];
$chartLabels = [];
$chartKotor  = [];
$chartBersih = [];

// ✅ Build date range untuk query
$grafik_dates = [];
for ($i = 5; $i >= 0; $i--) {
    $ts = mktime(0,0,0, $bulan - $i, 1, $tahun);
    $m = (int)date('n', $ts);
    $y = (int)date('Y', $ts);
    $grafik_dates[] = ['m' => $m, 'y' => $y, 'label' => $namaBulan[$m] . ' ' . $y];
}

// ✅ Single query untuk semua 6 bulan
$placeholders = [];
$params = [];
foreach ($grafik_dates as $date) {
    $placeholders[] = "(? , ?)";
    $params[] = $date['m'];
    $params[] = $date['y'];
}

$stmtGrafik = $pdo->prepare("
    SELECT 
        MONTH(tgl_masuk) as m,
        YEAR(tgl_masuk) as y,
        COALESCE(SUM(total_harga), 0) as kotor,
        COALESCE(SUM(profit), 0) as bersih
    FROM orders
    WHERE status != 'batal'
      AND (MONTH(tgl_masuk), YEAR(tgl_masuk)) IN (" . implode(',', $placeholders) . ")
    GROUP BY YEAR(tgl_masuk), MONTH(tgl_masuk)
");
$stmtGrafik->execute($params);
$grafikData = array_column($stmtGrafik->fetchAll(PDO::FETCH_ASSOC), null, 'm');

// ✅ Map data ke array dengan urutan yang benar
foreach ($grafik_dates as $date) {
    $chartLabels[] = $date['label'];
    
    // Find data untuk bulan ini
    $found = null;
    foreach ($grafikData as $data) {
        if ($data['m'] == $date['m'] && $data['y'] == $date['y']) {
            $found = $data;
            break;
        }
    }
    
    $chartKotor[]  = $found ? (float)$found['kotor'] : 0;
    $chartBersih[] = $found ? max(0, (float)$found['bersih']) : 0;
}

$pageTitle      = 'Dashboard';
$pageBreadcrumb = 'Ringkasan bisnis ' . ['','Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'][$bulan] . ' ' . $tahun;
ob_start();
?>

<!-- Filter Bulan -->
<div class="flex flex-wrap items-center justify-between gap-3 mb-6">
  <div>
    <h2 class="text-lg font-bold text-gray-800">Ringkasan Bulan Ini</h2>
    <p class="text-sm text-gray-500">Data order & keuangan per bulan</p>
  </div>
  <form method="GET" id="filterForm" class="flex items-center gap-2">
    <?php $namaBulanList = ['','Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember']; ?>
    <select name="bulan" onchange="document.getElementById('filterForm').submit()" class="text-sm border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-blue-500">
      <?php for ($i=1;$i<=12;$i++): ?>
      <option value="<?=$i?>" <?=$i===$bulan?'selected':''?>><?=$namaBulanList[$i]?></option>
      <?php endfor; ?>
    </select>
    <select name="tahun" onchange="document.getElementById('filterForm').submit()" class="text-sm border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-blue-500">
      <?php for ($y=date('Y');$y>=date('Y')-3;$y--): ?>
      <option value="<?=$y?>" <?=$y===$tahun?'selected':''?>><?=$y?></option>
      <?php endfor; ?>
    </select>
  </form>
</div>

<!-- ── STAT CARDS ─────────────────────────────────────────── -->
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">

  <!-- Total Order -->
  <div class="bg-white rounded-2xl p-5 border border-gray-100 shadow-sm">
    <div class="flex items-center justify-between mb-3">
      <span class="text-xs font-semibold text-gray-500 uppercase tracking-wide">Total Order</span>
      <div class="w-9 h-9 bg-blue-100 rounded-xl flex items-center justify-center">
        <svg class="w-4 h-4 text-blue-700" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/>
        </svg>
      </div>
    </div>
    <p class="text-3xl font-extrabold text-gray-800"><?= $statsBulan['jml'] ?></p>
    <div class="flex gap-2 mt-2 flex-wrap">
      <span class="text-xs bg-amber-100 text-amber-700 px-2 py-0.5 rounded-full font-medium"><?= $statusMap['pending'] ?? 0 ?> pending</span>
      <span class="text-xs bg-blue-100 text-blue-700 px-2 py-0.5 rounded-full font-medium"><?= $statusMap['proses'] ?? 0 ?> proses</span>
    </div>
  </div>

  <!-- Pemasukan Kotor -->
  <div class="bg-white rounded-2xl p-5 border border-gray-100 shadow-sm">
    <div class="flex items-center justify-between mb-3">
      <span class="text-xs font-semibold text-gray-500 uppercase tracking-wide">Pemasukan Kotor</span>
      <div class="w-9 h-9 bg-emerald-100 rounded-xl flex items-center justify-center">
        <svg class="w-4 h-4 text-emerald-700" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
        </svg>
      </div>
    </div>
    <p class="text-xl font-extrabold text-gray-800"><?= rupiah((float)$statsBulan['pemasukan_kotor']) ?></p>
    <p class="text-xs text-gray-400 mt-1">Total nilai seluruh order</p>
  </div>

  <!-- Total HPP -->
  <div class="bg-white rounded-2xl p-5 border border-gray-100 shadow-sm">
    <div class="flex items-center justify-between mb-3">
      <span class="text-xs font-semibold text-gray-500 uppercase tracking-wide">Total HPP</span>
      <div class="w-9 h-9 bg-orange-100 rounded-xl flex items-center justify-center">
        <svg class="w-4 h-4 text-orange-700" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"/>
        </svg>
      </div>
    </div>
    <p class="text-xl font-extrabold text-gray-800"><?= rupiah((float)$statsBulan['total_hpp']) ?></p>
    <p class="text-xs text-gray-400 mt-1">Tanpa biaya operasional</p>
  </div>

  <!-- Profit Bersih -->
  <div class="bg-gradient-to-br from-blue-700 to-blue-900 rounded-2xl p-5 shadow-sm">
    <div class="flex items-center justify-between mb-3">
      <span class="text-xs font-semibold text-blue-200 uppercase tracking-wide">Profit Kotor</span>
      <div class="w-9 h-9 bg-white bg-opacity-20 rounded-xl flex items-center justify-center">
        <svg class="w-4 h-4 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"/>
        </svg>
      </div>
    </div>
    <p class="text-xl font-extrabold text-white"><?= rupiah($profitBersih) ?></p>
    <p class="text-xs text-blue-200 mt-1">Profit sebelum biaya operasional</p>
  </div>
</div>

<!-- ── CHART + DEADLINE ──────────────────────────────────── -->
<div class="grid grid-cols-1 lg:grid-cols-3 gap-4 mb-6">

  <!-- Grafik 6 Bulan -->
  <div class="lg:col-span-2 bg-white rounded-2xl p-5 border border-gray-100 shadow-sm">
    <div class="flex items-center justify-between mb-4">
      <div>
        <h3 class="font-bold text-gray-800">Grafik Pemasukan</h3>
        <p class="text-xs text-gray-400">6 bulan terakhir</p>
      </div>
      <div class="flex items-center gap-4 text-xs text-gray-500">
        <span class="flex items-center gap-1.5"><span class="w-3 h-3 rounded-full bg-blue-500 inline-block"></span>Kotor</span>
        <span class="flex items-center gap-1.5"><span class="w-3 h-3 rounded-full bg-emerald-500 inline-block"></span>Bersih</span>
      </div>
    </div>
    <canvas id="chartPemasukan" height="120"></canvas>
  </div>

  <!-- Donut Status -->
  <div class="bg-white rounded-2xl p-5 border border-gray-100 shadow-sm">
    <h3 class="font-bold text-gray-800 mb-1">Status Order</h3>
    <p class="text-xs text-gray-400 mb-4">Bulan ini</p>
    <canvas id="chartStatus" height="160"></canvas>
    <div class="mt-4 space-y-1.5">
      <?php
      $statusInfo = [
        'pending' => ['Pending', '#f59e0b'],
        'proses'  => ['Proses',  '#3b82f6'],
        'selesai' => ['Selesai', '#10b981'],
        'lunas'   => ['Lunas',   '#059669'],
        'batal'   => ['Batal',   '#ef4444'],
      ];
      foreach ($statusInfo as $key => [$label, $color]):
        $jml = $statusMap[$key] ?? 0;
        if ($jml < 1) continue;
      ?>
      <div class="flex items-center justify-between text-xs">
        <span class="flex items-center gap-1.5 text-gray-600">
          <span class="w-2.5 h-2.5 rounded-full inline-block" style="background:<?=$color?>"></span>
          <?=$label?>
        </span>
        <span class="font-bold text-gray-800"><?=$jml?></span>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
</div>

<!-- ── DEADLINE SOON + ORDER TERBARU ────────────────────── -->
<div class="grid grid-cols-1 lg:grid-cols-2 gap-4">

  <!-- Deadline Dekat -->
  <div class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden">
    <div class="px-5 py-4 border-b border-gray-100 flex items-center justify-between">
      <div>
        <h3 class="font-bold text-gray-800">⚠️ Deadline Dekat</h3>
        <p class="text-xs text-gray-400">Order jatuh tempo 7 hari ke depan</p>
      </div>
      <a href="<?=BASE_URL?>/pages/orders/index.php" class="text-xs text-blue-600 font-semibold hover:underline">Lihat semua</a>
    </div>
    <?php if (empty($nearDeadline)): ?>
    <div class="px-5 py-8 text-center text-gray-400 text-sm">Tidak ada order mendesak 🎉</div>
    <?php else: ?>
    <div class="divide-y divide-gray-50">
      <?php foreach ($nearDeadline as $o):
        $sisa = sisaHari($o['tgl_deadline']);
        $cls  = $sisa <= 2 ? 'text-red-600 bg-red-50' : 'text-amber-600 bg-amber-50';
      ?>
      <div class="px-5 py-3 flex items-center justify-between gap-3">
        <div class="min-w-0">
          <p class="text-sm font-semibold text-gray-800 truncate"><?=e($o['kode_order'])?> · <?=e($o['nama_produk'])?></p>
          <p class="text-xs text-gray-400"><?=e($o['customer_nama'])?></p>
        </div>
        <div class="text-right flex-shrink-0">
          <span class="inline-block text-xs font-bold px-2 py-1 rounded-lg <?=$cls?>">
            <?= $sisa === 0 ? 'Hari ini!' : ($sisa < 0 ? abs($sisa).' hari lewat' : $sisa.' hari lagi') ?>
          </span>
          <p class="text-xs text-gray-400 mt-0.5"><?=tglIndonesia($o['tgl_deadline'])?></p>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </div>

  <!-- Order Terbaru -->
  <div class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden">
    <div class="px-5 py-4 border-b border-gray-100 flex items-center justify-between">
      <div>
        <h3 class="font-bold text-gray-800">Order Terbaru</h3>
        <p class="text-xs text-gray-400">6 order paling baru masuk</p>
      </div>
      <a href="<?=BASE_URL?>/pages/orders/create.php" class="text-xs bg-blue-700 text-white px-3 py-1.5 rounded-lg font-semibold hover:bg-blue-800 transition">+ Tambah</a>
    </div>
    <?php if (empty($recentOrders)): ?>
    <div class="px-5 py-8 text-center text-gray-400 text-sm">Belum ada order masuk</div>
    <?php else: ?>
    <div class="divide-y divide-gray-50">
      <?php foreach ($recentOrders as $o): ?>
      <div class="px-5 py-3 flex items-center justify-between gap-3">
        <div class="min-w-0">
          <p class="text-sm font-semibold text-gray-800 truncate"><?=e($o['kode_order'])?></p>
          <p class="text-xs text-gray-400 truncate"><?=e($o['customer_nama'])?> · <?=e($o['nama_produk'])?></p>
        </div>
        <div class="text-right flex-shrink-0">
          <?= badgeStatus($o['status']) ?>
          <p class="text-xs font-semibold text-gray-700 mt-1"><?=rupiah((float)$o['profit'])?></p>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </div>
</div>

<?php
$content = ob_get_clean();

// ── Siapkan data status untuk JS ──
$statusPending = (int)($statusMap['pending'] ?? 0);
$statusProses  = (int)($statusMap['proses']  ?? 0);
$statusSelesai = (int)($statusMap['selesai'] ?? 0);
$statusLunas   = (int)($statusMap['lunas']   ?? 0);
$statusBatal   = (int)($statusMap['batal']   ?? 0);

// ── ✅ OPTIMASI: Inline minimal JS tanpa string concatenation ──
$extraScript  = '<script>' . "\n";
$extraScript .= 'document.addEventListener("DOMContentLoaded", function() {' . "\n";

// Chart Pemasukan
$extraScript .= '  new Chart(document.getElementById("chartPemasukan"), {' . "\n";
$extraScript .= '    type: "bar", data: {' . "\n";
$extraScript .= '      labels: ' . json_encode($chartLabels) . ',' . "\n";
$extraScript .= '      datasets: [{' . "\n";
$extraScript .= '        label: "Pemasukan Kotor", data: ' . json_encode($chartKotor) . ',' . "\n";
$extraScript .= '        backgroundColor: "rgba(59,130,246,0.15)", borderColor: "#3b82f6", borderWidth: 2, borderRadius: 6' . "\n";
$extraScript .= '      }, {' . "\n";
$extraScript .= '        label: "Profit Bersih", data: ' . json_encode($chartBersih) . ',' . "\n";
$extraScript .= '        borderColor: "#10b981", backgroundColor: "rgba(16,185,129,0.1)", borderWidth: 2, fill: true,' . "\n";
$extraScript .= '        tension: 0.4, type: "line", pointBackgroundColor: "#10b981", pointRadius: 4' . "\n";
$extraScript .= '      }]' . "\n";
$extraScript .= '    }, options: {' . "\n";
$extraScript .= '      responsive: true, plugins: { legend: { display: false } },' . "\n";
$extraScript .= '      scales: {' . "\n";
$extraScript .= '        y: { ticks: { callback: v => "Rp " + (v/1000000).toFixed(1) + "jt", font: { size: 11 } }, grid: { color: "rgba(0,0,0,0.05)" } },' . "\n";
$extraScript .= '        x: { grid: { display: false }, ticks: { font: { size: 11 } } }' . "\n";
$extraScript .= '      }' . "\n";
$extraScript .= '    }' . "\n";
$extraScript .= '  });' . "\n\n";

// Chart Status (Donut)
$extraScript .= '  const rawStatusData = [' . $statusPending . ',' . $statusProses . ',' . $statusSelesai . ',' . $statusLunas . ',' . $statusBatal . '];' . "\n";
$extraScript .= '  const totalStatus = rawStatusData.reduce((a,b) => a+b, 0);' . "\n";
$extraScript .= '  new Chart(document.getElementById("chartStatus"), {' . "\n";
$extraScript .= '    type: "doughnut", data: {' . "\n";
$extraScript .= '      labels: ["Pending","Proses","Selesai","Lunas","Batal"],' . "\n";
$extraScript .= '      datasets: [{' . "\n";
$extraScript .= '        data: totalStatus > 0 ? rawStatusData : [1],' . "\n";
$extraScript .= '        backgroundColor: totalStatus > 0 ? ["#f59e0b","#3b82f6","#10b981","#059669","#ef4444"] : ["#e5e7eb"],' . "\n";
$extraScript .= '        borderWidth: 0, hoverOffset: 4' . "\n";
$extraScript .= '      }]' . "\n";
$extraScript .= '    }, options: {' . "\n";
$extraScript .= '      cutout: "68%", plugins: { legend: { display: false }, tooltip: { enabled: totalStatus > 0 } },' . "\n";
$extraScript .= '      responsive: true' . "\n";
$extraScript .= '    }' . "\n";
$extraScript .= '  });' . "\n";

$extraScript .= '});' . "\n";
$extraScript .= '</script>' . "\n";

require_once __DIR__ . '/../includes/header.php';
echo $content;
require_once __DIR__ . '/../includes/footer.php';