<?php
// pages/calendar/index.php — Kalender Deadline Order (Responsive)
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
requireLogin();

$pdo = getDB();

// Get bulan dan tahun dari parameter atau gunakan bulan sekarang
$year = (int)($_GET['year'] ?? date('Y'));
$month = (int)($_GET['month'] ?? date('m'));

// Validasi bulan dan tahun
if ($month < 1) { 
    $month = 12; 
    $year--; 
}
if ($month > 12) { 
    $month = 1; 
    $year++; 
}

// Hitung hari pertama dan jumlah hari dalam bulan
$firstDay = (int)date('N', strtotime("$year-$month-01"));
$daysInMonth = (int)date('t', strtotime("$year-$month-01"));

// Query: ambil semua deadline order bulan ini dengan customer
$stmt = $pdo->prepare("
    SELECT 
        o.id, 
        o.kode_order, 
        o.nama_produk, 
        o.status, 
        o.tgl_deadline,
        c.nama as customer_nama,
        DAY(o.tgl_deadline) as deadline_day,
        DATEDIFF(o.tgl_deadline, CURDATE()) as sisa_hari
    FROM orders o
    LEFT JOIN customers c ON o.customer_id = c.id
    WHERE YEAR(o.tgl_deadline) = ? AND MONTH(o.tgl_deadline) = ?
    ORDER BY o.tgl_deadline ASC
");

if (!$stmt->execute([$year, $month])) {
    $orders = [];
} else {
    $orders = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Group orders by deadline day
$ordersByDay = [];
foreach ($orders as $order) {
    $day = (int)$order['deadline_day'];
    if (!isset($ordersByDay[$day])) {
        $ordersByDay[$day] = [];
    }
    $ordersByDay[$day][] = $order;
}

// Nama bulan Indonesia
$bulanIndonesia = [
    1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April', 
    5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus', 
    9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'
];

$pageTitle = 'Kalender Deadline';
$pageBreadcrumb = 'Kalender → Deadline';
ob_start();
?>

<div class="max-w-7xl mx-auto">
  <!-- Header Kalender -->
  <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-4 sm:p-6 mb-6">
    <div class="flex items-center justify-between flex-wrap gap-4">
      <div>
        <h2 class="text-2xl font-bold text-gray-800"><?=$bulanIndonesia[$month]?> <?=$year?></h2>
        <p class="text-xs sm:text-sm text-gray-500 mt-1">Kalender deadline order</p>
      </div>
      <div class="flex gap-2">
        <a href="<?=BASE_URL?>/calendar?month=<?=$month-1?>&year=<?=$year?>"
           class="flex items-center gap-1 sm:gap-2 px-3 sm:px-4 py-2 border border-gray-300 bg-gray-50 hover:bg-gray-100 text-gray-700 rounded-xl text-xs sm:text-sm font-semibold transition">
          <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
          <span class="hidden sm:inline">Sebelumnya</span>
          <span class="sm:hidden">Prev</span>
        </a>
        <a href="<?=BASE_URL?>/calendar"
           class="px-3 sm:px-4 py-2 bg-blue-700 hover:bg-blue-800 text-white rounded-xl text-xs sm:text-sm font-semibold transition">
          Hari Ini
        </a>
        <a href="<?=BASE_URL?>/calendar?month=<?=$month+1?>&year=<?=$year?>"
           class="flex items-center gap-1 sm:gap-2 px-3 sm:px-4 py-2 border border-gray-300 bg-gray-50 hover:bg-gray-100 text-gray-700 rounded-xl text-xs sm:text-sm font-semibold transition">
          <span class="hidden sm:inline">Selanjutnya</span>
          <span class="sm:hidden">Next</span>
          <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
        </a>
      </div>
    </div>

    <!-- Legend Status -->
    <div class="flex flex-wrap gap-3 sm:gap-4 mt-4 pt-4 border-t border-gray-100">
      <div class="flex items-center gap-2">
        <div class="w-2.5 h-2.5 rounded-full bg-red-500"></div>
        <span class="text-xs text-gray-600">Lewat</span>
      </div>
      <div class="flex items-center gap-2">
        <div class="w-2.5 h-2.5 rounded-full bg-amber-500"></div>
        <span class="text-xs text-gray-600">Segera (≤3)</span>
      </div>
      <div class="flex items-center gap-2">
        <div class="w-2.5 h-2.5 rounded-full bg-green-500"></div>
        <span class="text-xs text-gray-600">Aman</span>
      </div>
      <div class="flex items-center gap-2">
        <div class="w-2.5 h-2.5 rounded-full bg-blue-500"></div>
        <span class="text-xs text-gray-600">Selesai</span>
      </div>
    </div>
  </div>

  <!-- Grid Kalender -->
  <div class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden">
    <!-- Header Hari -->
    <div class="grid grid-cols-7 bg-gray-800 text-white">
      <div class="p-2 sm:p-3 text-center text-xs font-semibold">Sen</div>
      <div class="p-2 sm:p-3 text-center text-xs font-semibold">Sel</div>
      <div class="p-2 sm:p-3 text-center text-xs font-semibold">Rab</div>
      <div class="p-2 sm:p-3 text-center text-xs font-semibold">Kam</div>
      <div class="p-2 sm:p-3 text-center text-xs font-semibold">Jum</div>
      <div class="p-2 sm:p-3 text-center text-xs font-semibold">Sab</div>
      <div class="p-2 sm:p-3 text-center text-xs font-semibold">Min</div>
    </div>

    <!-- Grid Tanggal -->
    <div class="grid grid-cols-7">
      <?php
      // Empty cells sebelum tanggal 1
      for ($i = 1; $i < $firstDay; $i++) {
        echo '<div class="min-h-20 sm:min-h-32 p-1 sm:p-2 bg-gray-50 border border-gray-100"></div>';
      }

      // Tanggal
      for ($day = 1; $day <= $daysInMonth; $day++) {
        $dateStr = sprintf('%04d-%02d-%02d', $year, $month, $day);
        $isToday = ($dateStr === date('Y-m-d'));
        $dayOrders = $ordersByDay[$day] ?? [];

        // Tentukan warna
        $cellBg = 'bg-white';
        $indicator = '';

        if (!empty($dayOrders)) {
          $statusIndicator = [];
          foreach ($dayOrders as $ord) {
            if ($ord['status'] === 'selesai') {
              $statusIndicator['selesai'] = true;
            } elseif ($ord['sisa_hari'] < 0) {
              $statusIndicator['lewat'] = true;
            } elseif ($ord['sisa_hari'] <= 3) {
              $statusIndicator['segera'] = true;
            } else {
              $statusIndicator['aman'] = true;
            }
          }

          if (isset($statusIndicator['lewat'])) {
            $indicator = '<span class="inline-block w-2 h-2 bg-red-500 rounded-full"></span>';
            $cellBg = 'bg-red-50';
          } elseif (isset($statusIndicator['segera'])) {
            $indicator = '<span class="inline-block w-2 h-2 bg-amber-500 rounded-full"></span>';
            $cellBg = 'bg-amber-50';
          } elseif (isset($statusIndicator['aman'])) {
            $indicator = '<span class="inline-block w-2 h-2 bg-green-500 rounded-full"></span>';
            $cellBg = 'bg-green-50';
          } elseif (isset($statusIndicator['selesai'])) {
            $indicator = '<span class="inline-block w-2 h-2 bg-blue-500 rounded-full"></span>';
            $cellBg = 'bg-blue-50';
          }
        }

        $todayBorder = $isToday ? 'border-2 border-blue-500' : 'border border-gray-100';
        $hasOrders = !empty($dayOrders);
        $clickable = $hasOrders ? 'cursor-pointer hover:shadow-md' : '';
      ?>
        <div class="min-h-20 sm:min-h-32 p-1 sm:p-2 <?=$cellBg?> <?=$todayBorder?> <?=$clickable?> transition overflow-hidden"
             onclick="<?php if($hasOrders) echo "showDayModal('$dateStr', " . htmlspecialchars(json_encode($dayOrders)) . ")"; ?>">
          <div class="flex items-center justify-between mb-1 sm:mb-2">
            <span class="text-xs sm:text-sm font-bold text-gray-800"><?=$day?></span>
            <?php if ($indicator) echo $indicator; ?>
          </div>

          <?php if (!empty($dayOrders)): ?>
            <div class="space-y-0.5 sm:space-y-1">
              <?php foreach (array_slice($dayOrders, 0, 2) as $ord): 
                $statusClass = $ord['status'] === 'selesai' ? 'bg-blue-100 text-blue-700' :
                               ($ord['sisa_hari'] < 0 ? 'bg-red-100 text-red-700' :
                               ($ord['sisa_hari'] <= 3 ? 'bg-amber-100 text-amber-700' : 'bg-green-100 text-green-700'));
              ?>
                <div class="text-xs px-1.5 sm:px-2 py-0.5 sm:py-1 rounded <?=$statusClass?> truncate font-semibold">
                  <?=e(substr($ord['kode_order'], 0, 10))?>
                </div>
              <?php endforeach; ?>
              <?php if (count($dayOrders) > 2): ?>
                <div class="text-xs px-1.5 sm:px-2 py-0.5 text-gray-500 font-semibold">
                  +<?=count($dayOrders)-2?>
                </div>
              <?php endif; ?>
            </div>
          <?php endif; ?>
        </div>
      <?php
      }

      // Empty cells setelah tanggal terakhir
      $lastCellDay = ($firstDay - 1 + $daysInMonth) % 7;
      if ($lastCellDay !== 0) {
        for ($i = $lastCellDay; $i < 7; $i++) {
          echo '<div class="min-h-20 sm:min-h-32 p-1 sm:p-2 bg-gray-50 border border-gray-100"></div>';
        }
      }
      ?>
    </div>
  </div>
</div>

<!-- Modal Detail Day -->
<div id="dayModal" class="hidden fixed inset-0 bg-black bg-opacity-50 z-50 flex items-center justify-center p-3 sm:p-4">
  <div class="bg-white rounded-2xl max-w-md sm:max-w-2xl w-full max-h-[80vh] overflow-y-auto">
    <div class="sticky top-0 bg-gray-800 text-white p-4 flex items-center justify-between">
      <h3 class="font-bold text-base sm:text-lg" id="modalDate"></h3>
      <button onclick="closeDayModal()" class="text-gray-300 hover:text-white">
        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
        </svg>
      </button>
    </div>
    <div id="modalContent" class="p-4 space-y-2 sm:space-y-3"></div>
  </div>
</div>

<?php
$content = ob_get_clean();
$extraScript = <<<'JS'
<script>
function showDayModal(dateStr, orders) {
  const date = new Date(dateStr + 'T00:00:00');
  const options = { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' };
  const dateFormatted = date.toLocaleDateString('id-ID', options);

  document.getElementById('modalDate').textContent = dateFormatted;

  let html = '';
  if (orders && orders.length > 0) {
    orders.forEach(ord => {
      const statusBg = ord.status === 'selesai' ? 'bg-blue-100 border-l-4 border-blue-500' :
                       (ord.sisa_hari < 0 ? 'bg-red-100 border-l-4 border-red-500' :
                       (ord.sisa_hari <= 3 ? 'bg-amber-100 border-l-4 border-amber-500' : 'bg-green-100 border-l-4 border-green-500'));

      const sisaTxt = ord.status === 'selesai' ? 'Selesai' :
                      (ord.sisa_hari < 0 ? 'Lewat ' + Math.abs(ord.sisa_hari) + ' hari' :
                      (ord.sisa_hari === 0 ? 'Hari ini!' : 'Dalam ' + ord.sisa_hari + ' hari'));

      html += `
        <div class="p-3 rounded-lg ${statusBg}">
          <div class="flex items-start justify-between gap-2">
            <div class="flex-1">
              <a href="<?=BASE_URL?>/orders/detail?id=${ord.id}" 
                 class="font-bold text-gray-800 hover:text-blue-700 text-sm block">
                ${escapeHtml(ord.kode_order)}
              </a>
              <p class="text-xs text-gray-600 mt-1">${escapeHtml(ord.nama_produk)}</p>
              <p class="text-xs text-gray-600">👤 ${escapeHtml(ord.customer_nama || 'N/A')}</p>
            </div>
            <span class="text-xs font-semibold px-2 py-1 rounded-full bg-white whitespace-nowrap">
              ${escapeHtml(sisaTxt)}
            </span>
          </div>
        </div>
      `;
    });
  }
  
  document.getElementById('modalContent').innerHTML = html || '<p class="text-gray-500 text-sm">Tidak ada order.</p>';
  document.getElementById('dayModal').classList.remove('hidden');
}

function closeDayModal() {
  document.getElementById('dayModal').classList.add('hidden');
}

function escapeHtml(text) {
  const map = {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;'};
  return String(text || '').replace(/[&<>"']/g, m => map[m]);
}

// Close modal saat klik di luar
document.getElementById('dayModal')?.addEventListener('click', function(e) {
  if (e.target === this) closeDayModal();
});

// Close modal saat Escape key
document.addEventListener('keydown', function(e) {
  if (e.key === 'Escape') closeDayModal();
});
</script>
JS;
require_once __DIR__ . '/../../includes/header.php';
echo $content;
require_once __DIR__ . '/../../includes/footer.php';
?>
