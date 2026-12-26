<?php
// pages/orders/index.php — Daftar Order
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
requireLogin();
requireAdmin();

$pdo = getDB();

// ── Filter & Search ──────────────────────────────────────────
$search  = trim($_GET['search']  ?? '');
$orderType = $_GET['order_type'] ?? 'semua';
$status  = $_GET['status']  ?? '';
$paymentStatus = $_GET['payment_status'] ?? '';
$bulan   = (int)($_GET['bulan']  ?? 0);
$tahun   = (int)($_GET['tahun']  ?? date('Y'));
$page    = max(1, (int)($_GET['page'] ?? 1));
$perPage = 12;
$offset  = ($page - 1) * $perPage;

// ✅ OPTIMIZATION: Build WHERE clause efficiently
$where  = ['1=1'];
$params = [];

if ($search !== '') {
    $where[]  = '(o.kode_order LIKE ? OR o.nama_produk LIKE ? OR c.nama LIKE ?)';
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

if ($orderType === 'biasa') {
    $where[]  = 'o.reseller_id IS NULL';
} elseif ($orderType === 'reseller') {
    $where[]  = 'o.reseller_id IS NOT NULL';
}

if ($status !== '') {
    $where[]  = 'o.status = ?';
    $params[] = $status;
}
if ($paymentStatus !== '') {
    $where[]  = 'o.payment_status = ?';
    $params[] = $paymentStatus;
}
if ($bulan > 0) {
    $where[]  = 'MONTH(o.tgl_masuk) = ?';
    $params[] = $bulan;
}
if ($tahun > 0) {
    $where[]  = 'YEAR(o.tgl_masuk) = ?';
    $params[] = $tahun;
}

$whereSQL = implode(' AND ', $where);

// Catatan: kolom total_harga & profit di database belum memuat biaya tambahan ukuran
// besar (total_surcharge), jadi ditambahkan di sini agar sama dengan halaman detail.
// ✅ OPTIMIZATION: Single query untuk count & summary (gunakan subquery)
$stmtCount = $pdo->prepare("
    SELECT COUNT(*) as cnt,
           COALESCE(SUM(CASE WHEN o.status != 'batal' THEN o.total_harga + o.total_surcharge ELSE 0 END), 0) as total_jual,
           COALESCE(SUM(CASE WHEN o.status != 'batal' THEN o.total_hpp ELSE 0 END), 0) as total_hpp,
           COALESCE(SUM(CASE WHEN o.status != 'batal' THEN o.profit + o.total_surcharge ELSE 0 END), 0) as total_profit
    FROM orders o
    JOIN customers c ON o.customer_id=c.id
    WHERE $whereSQL
");
$stmtCount->execute($params);
$countData = $stmtCount->fetch();
$totalRows  = (int)$countData['cnt'];
$totalPages = max(1, ceil($totalRows / $perPage));

// ✅ OPTIMIZATION: Select hanya field yang diperlukan (tidak semua field)
$stmtData = $pdo->prepare("
    SELECT 
        o.id, o.kode_order, o.nama_produk, o.qty,
        (o.total_harga + o.total_surcharge) AS total_harga,
        o.total_hpp,
        (o.profit + o.total_surcharge) AS profit,
        o.tgl_deadline, o.status, o.payment_status, o.customer_id, o.reseller_id,
        c.nama as customer_nama, r.nama as reseller_nama
    FROM orders o
    JOIN customers c ON o.customer_id = c.id
    LEFT JOIN resellers r ON o.reseller_id = r.id
    WHERE $whereSQL
    ORDER BY o.created_at DESC
    LIMIT $perPage OFFSET $offset
");
$stmtData->execute($params);
$orders = $stmtData->fetchAll(PDO::FETCH_ASSOC);

// ✅ OPTIMIZATION: Extract summary dari countData (tidak perlu query terpisah)
$summary = [
    'total_jual' => $countData['total_jual'],
    'total_hpp'  => $countData['total_hpp'],
    'total_profit' => $countData['total_profit']
];

$pageTitle      = 'Data Order';
$pageBreadcrumb = 'Kelola seluruh data orderan masuk';
ob_start();
?>

<!-- Toolbar -->
<div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 mb-5">
  <div class="flex items-center gap-2 flex-wrap">
    <span class="text-sm text-gray-500">Total: <strong class="text-gray-800"><?= $totalRows ?> order</strong></span>
  </div>
  <a href="<?=BASE_URL?>/orders/create"
     class="inline-flex items-center gap-2 bg-blue-700 hover:bg-blue-800 text-white px-4 py-2.5 rounded-xl text-sm font-semibold transition shadow-sm">
    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
    </svg>
    Tambah Order
  </a>
</div>

<!-- Summary Strip -->
<div class="mb-5">
  <!-- Mobile: Profit hero full-width, lalu 2 kolom -->
  <div class="bg-blue-700 rounded-2xl px-5 py-4 mb-3 flex items-center justify-between md:hidden">
    <p class="text-sm text-blue-200 font-medium">Total Profit</p>
    <p class="text-lg font-extrabold text-white"><?= rupiah((float)$summary['total_profit']) ?></p>
  </div>
  <div class="grid grid-cols-2 gap-3 md:hidden">
    <div class="bg-white rounded-xl px-4 py-3 border border-gray-100 shadow-sm">
      <p class="text-xs text-gray-400 mb-0.5">Pemasukan Kotor</p>
      <p class="text-sm font-bold text-gray-800"><?= rupiah((float)$summary['total_jual']) ?></p>
    </div>
    <div class="bg-white rounded-xl px-4 py-3 border border-gray-100 shadow-sm">
      <p class="text-xs text-gray-400 mb-0.5">Total HPP</p>
      <p class="text-sm font-bold text-orange-600"><?= rupiah((float)$summary['total_hpp']) ?></p>
    </div>
  </div>
  <!-- Desktop: 3 kolom -->
  <div class="hidden md:grid md:grid-cols-3 gap-3">
    <div class="bg-white rounded-xl px-4 py-3 border border-gray-100 shadow-sm text-center">
      <p class="text-xs text-gray-500 mb-0.5">Pemasukan Kotor</p>
      <p class="text-sm font-bold text-gray-800"><?= rupiah((float)$summary['total_jual']) ?></p>
    </div>
    <div class="bg-white rounded-xl px-4 py-3 border border-gray-100 shadow-sm text-center">
      <p class="text-xs text-gray-500 mb-0.5">Total HPP</p>
      <p class="text-sm font-bold text-orange-600"><?= rupiah((float)$summary['total_hpp']) ?></p>
    </div>
    <div class="bg-blue-700 rounded-xl px-4 py-3 shadow-sm text-center">
      <p class="text-xs text-blue-200 mb-0.5">Total Profit</p>
      <p class="text-sm font-bold text-white"><?= rupiah((float)$summary['total_profit']) ?></p>
    </div>
  </div>
</div>

<!-- Filter Form -->
<div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-4 mb-5">
  <form method="GET" id="filter-form" class="flex flex-wrap gap-3 items-end">

    <!-- Search -->
    <div class="w-full md:flex-1 md:min-w-[180px]">
      <label class="block text-xs font-semibold text-gray-600 mb-1">Cari</label>
      <input type="text" name="search" id="input-search" value="<?=e($search)?>"
             placeholder="Kode, nama produk, pelanggan..."
             class="w-full text-sm border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-blue-500">
    </div>

    <!-- Filter Tipe Order -->
    <div class="w-full md:w-auto">
      <label class="block text-xs font-semibold text-gray-600 mb-1">Tipe Order</label>
      <select name="order_type" onchange="this.form.submit()" class="w-full md:w-auto text-sm border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-blue-500">
        <option value="semua" <?=$orderType==='semua'?'selected':''?>>Semua Order</option>
        <option value="biasa" <?=$orderType==='biasa'?'selected':''?>>Order Biasa</option>
        <option value="reseller" <?=$orderType==='reseller'?'selected':''?>>Order Reseller</option>
      </select>
    </div>

    <!-- Status Pengerjaan -->
    <div class="w-full md:w-auto">
      <label class="block text-xs font-semibold text-gray-600 mb-1">Status Pengerjaan</label>
      <select name="status" onchange="this.form.submit()" class="w-full md:w-auto text-sm border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-blue-500">
        <option value="">Semua</option>
        <?php foreach (['pending','proses','selesai','batal'] as $s): ?>
        <option value="<?=$s?>" <?=$s===$status?'selected':''?>><?=ucfirst($s)?></option>
        <?php endforeach; ?>
      </select>
    </div>

    <!-- Status Pembayaran -->
    <div class="w-full md:w-auto">
      <label class="block text-xs font-semibold text-gray-600 mb-1">Status Pembayaran</label>
      <select name="payment_status" onchange="this.form.submit()" class="w-full md:w-auto text-sm border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-blue-500">
        <option value="">Semua</option>
        <option value="dp" <?=$paymentStatus==='dp'?'selected':''?>>Sudah DP</option>
        <option value="lunas" <?=$paymentStatus==='lunas'?'selected':''?>>Lunas</option>
      </select>
    </div>

    <!-- Bulan & Tahun -->
    <div class="grid grid-cols-2 gap-3 w-full md:contents">
      <div>
        <label class="block text-xs font-semibold text-gray-600 mb-1">Bulan</label>
        <?php $namaBulanList=['','Jan','Feb','Mar','Apr','Mei','Jun','Jul','Agu','Sep','Okt','Nov','Des']; ?>
        <select name="bulan" onchange="this.form.submit()" class="w-full text-sm border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-blue-500">
          <option value="0">Semua</option>
          <?php for($i=1;$i<=12;$i++): ?>
          <option value="<?=$i?>" <?=$i===$bulan?'selected':''?>><?=$namaBulanList[$i]?></option>
          <?php endfor; ?>
        </select>
      </div>
      <div>
        <label class="block text-xs font-semibold text-gray-600 mb-1">Tahun</label>
        <select name="tahun" onchange="this.form.submit()" class="w-full text-sm border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-blue-500">
          <?php for($y=date('Y');$y>=date('Y')-3;$y--): ?>
          <option value="<?=$y?>" <?=$y===$tahun?'selected':''?>><?=$y?></option>
          <?php endfor; ?>
        </select>
      </div>
    </div>

    <!-- Tombol Reset -->
    <div class="flex gap-2 w-full md:w-auto">
      <a href="<?=BASE_URL?>/orders" class="flex-1 md:flex-none text-center px-4 py-2 text-sm text-gray-500 border border-gray-300 rounded-lg hover:bg-gray-50 transition">Reset</a>
    </div>

  </form>
</div>

<!-- Tabel Order -->
<div class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden">
  <?php if (empty($orders)): ?>
  <div class="py-16 text-center">
    <svg class="w-12 h-12 text-gray-200 mx-auto mb-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/>
    </svg>
    <p class="text-gray-400 text-sm">Tidak ada order ditemukan</p>
    <a href="<?=BASE_URL?>/orders/create" class="mt-3 inline-block text-blue-600 text-sm font-semibold hover:underline">+ Tambah order pertama</a>
  </div>
  <?php else: ?>

  <!-- Desktop Table -->
  <div class="hidden md:block overflow-x-auto">
    <table class="w-full text-sm border-collapse">
      <thead>
        <tr class="bg-gray-50 border-b border-gray-100">
          <th class="px-4 py-3 text-center text-xs font-semibold text-gray-500 uppercase tracking-wide whitespace-nowrap w-12">No</th>
          <th class="px-4 py-3 text-center text-xs font-semibold text-gray-500 uppercase tracking-wide">Kode / Produk</th>
          <?php if ($orderType === 'reseller'): ?>
          <th class="px-4 py-3 text-center text-xs font-semibold text-gray-500 uppercase tracking-wide">Reseller</th>
          <?php endif; ?>
          <th class="px-4 py-3 text-center text-xs font-semibold text-gray-500 uppercase tracking-wide">Pelanggan</th>
          <th class="px-4 py-3 text-center text-xs font-semibold text-gray-500 uppercase tracking-wide whitespace-nowrap">Harga Jual</th>
          <th class="px-4 py-3 text-center text-xs font-semibold text-gray-500 uppercase tracking-wide whitespace-nowrap">HPP</th>
          <th class="px-4 py-3 text-center text-xs font-semibold text-gray-500 uppercase tracking-wide whitespace-nowrap">Profit</th>
          <th class="px-4 py-3 text-center text-xs font-semibold text-gray-500 uppercase tracking-wide whitespace-nowrap">Deadline</th>
          <th class="px-4 py-3 text-center text-xs font-semibold text-gray-500 uppercase tracking-wide whitespace-nowrap">Status</th>
          <th class="px-4 py-3 text-center text-xs font-semibold text-gray-500 uppercase tracking-wide whitespace-nowrap">Bayar</th>
          <th class="px-4 py-3 text-center text-xs font-semibold text-gray-500 uppercase tracking-wide whitespace-nowrap w-16">Aksi</th>
        </tr>
      </thead>
      <tbody class="divide-y divide-gray-50">
        <?php foreach ($orders as $i => $o):
          $sisa = sisaHari($o['tgl_deadline']);
          $deadlineCls = 'text-gray-700';
          if (in_array($o['status'], ['pending','proses'])) {
            if ($sisa < 0)       $deadlineCls = 'text-red-600 font-semibold';
            elseif ($sisa <= 3)  $deadlineCls = 'text-amber-600 font-semibold';
          }
        ?>
        <tr class="hover:bg-gray-50 transition-colors">

          <!-- No -->
          <td class="px-4 py-3 text-center text-xs text-gray-400 whitespace-nowrap">
            <?= $offset + $i + 1 ?>
          </td>

          <!-- Kode / Produk -->
          <td class="px-4 py-3 text-center max-w-[140px]">
            <p class="font-semibold text-gray-800 text-xs"><?=e($o['kode_order'])?></p>
            <p class="text-xs text-gray-500 break-words leading-relaxed"><?=e($o['nama_produk'])?> · <?=$o['qty']?>pcs</p>
          </td>

          <!-- Reseller (hanya tampil jika filter reseller) -->
          <?php if ($orderType === 'reseller'): ?>
          <td class="px-4 py-3 text-center text-gray-600 text-xs max-w-[120px] break-words leading-relaxed">
            <span class="inline-block px-2 py-1 bg-purple-100 text-purple-700 rounded-full font-semibold whitespace-nowrap">
              <?=e($o['reseller_nama'])?>
            </span>
          </td>
          <?php endif; ?>

          <!-- Pelanggan -->
          <td class="px-4 py-3 text-center text-gray-600 text-xs max-w-[120px] break-words leading-relaxed">
            <?=e($o['customer_nama'])?>
          </td>

          <!-- Harga Jual -->
          <td class="px-4 py-3 text-center text-gray-800 font-medium text-xs whitespace-nowrap">
            <?=rupiah((float)$o['total_harga'])?>
          </td>

          <!-- HPP -->
          <td class="px-4 py-3 text-center text-orange-600 text-xs whitespace-nowrap">
            <?=rupiah((float)$o['total_hpp'])?>
          </td>

          <!-- Profit -->
          <td class="px-4 py-3 text-center font-bold text-emerald-700 text-xs whitespace-nowrap">
            <?=rupiah((float)$o['profit'])?>
          </td>

          <!-- Deadline -->
          <td class="px-4 py-3 text-center whitespace-nowrap">
            <p class="text-xs <?=$deadlineCls?>"><?=tglIndonesia($o['tgl_deadline'])?></p>
            <?php if (in_array($o['status'],['pending','proses']) && $sisa < 0): ?>
              <p class="text-xs text-red-500">Lewat <?=abs($sisa)?> hari</p>
            <?php elseif (in_array($o['status'],['pending','proses']) && $sisa <= 3): ?>
              <p class="text-xs text-amber-500"><?=$sisa?> hari lagi</p>
            <?php endif; ?>
          </td>

          <!-- Status Pengerjaan -->
          <td class="px-4 py-3 text-center whitespace-nowrap">
            <?=badgeStatus($o['status'])?>
          </td>

          <!-- Status Pembayaran -->
          <td class="px-4 py-3 text-center whitespace-nowrap">
            <?php if ($o['payment_status'] === 'lunas'): ?>
              <span class="inline-flex items-center gap-1 px-3 py-1 rounded-full text-xs font-semibold bg-green-100 text-green-700">
                <svg class="w-3.5 h-3.5" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"/></path></svg>
                Lunas
              </span>
            <?php else: ?>
              <span class="inline-flex items-center gap-1 px-3 py-1 rounded-full text-xs font-semibold bg-orange-100 text-orange-700">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                Sudah DP
              </span>
            <?php endif; ?>
          </td>

          <!-- Aksi -->
          <td class="px-4 py-3 text-center whitespace-nowrap">
            <div class="inline-flex items-center gap-3">
              <a href="<?=BASE_URL?>/orders/detail?id=<?=$o['id']?>"
                 class="text-blue-600 hover:text-blue-800 transition" title="Detail">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                </svg>
              </a>
              <button onclick="hapusOrder(<?=$o['id']?>, '<?=e($o['kode_order'])?>')"
                 class="text-red-600 hover:text-red-800 transition" title="Hapus">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                </svg>
              </button>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <!-- Mobile Cards -->
  <div class="md:hidden flex flex-col gap-3 p-3">
    <?php foreach ($orders as $o): ?>
    <a href="<?=BASE_URL?>/orders/detail?id=<?=$o['id']?>" class="order-card block p-4 bg-white rounded-2xl border border-gray-200 shadow-sm transition-all duration-150 select-none">
      <div class="flex items-start justify-between mb-2">
        <div class="flex-1 min-w-0">
          <p class="font-bold text-gray-800 text-sm truncate"><?=e($o['kode_order'])?></p>
          <p class="text-xs text-gray-500">
            <?php if ($o['reseller_id']): ?>
              <?=e($o['reseller_nama'])?> • <?=e($o['customer_nama'])?>
            <?php else: ?>
              <?=e($o['customer_nama'])?>
            <?php endif; ?>
          </p>
        </div>
        <div class="flex gap-2 flex-wrap justify-end flex-shrink-0 ml-2">
          <?=badgeStatus($o['status'])?>
          <?php if ($o['payment_status'] === 'lunas'): ?>
            <span class="inline-flex items-center gap-1 px-2 py-1 rounded-full text-xs font-semibold bg-green-100 text-green-700 whitespace-nowrap">
              Lunas
            </span>
          <?php else: ?>
            <span class="inline-flex items-center gap-1 px-2 py-1 rounded-full text-xs font-semibold bg-orange-100 text-orange-700 whitespace-nowrap">
              Sudah DP
            </span>
          <?php endif; ?>
        </div>
      </div>
      <p class="text-sm text-gray-700 mb-2 line-clamp-2"><?=e($o['nama_produk'])?> <span class="text-gray-400">(<?=$o['qty']?> pcs)</span></p>
      <div class="grid grid-cols-3 gap-2 text-xs mb-3">
        <div class="bg-gray-50 rounded-lg p-2 text-center">
          <p class="text-gray-400">Harga Jual</p>
          <p class="font-bold text-gray-800" style="font-size:10.5px;"><?=rupiah((float)$o['total_harga'])?></p>
        </div>
        <div class="bg-orange-50 rounded-lg p-2 text-center">
          <p class="text-orange-400">HPP</p>
          <p class="font-bold text-orange-700" style="font-size:10.5px;"><?=rupiah((float)$o['total_hpp'])?></p>
        </div>
        <div class="bg-emerald-50 rounded-lg p-2 text-center">
          <p class="text-emerald-400">Profit</p>
          <p class="font-bold text-emerald-700" style="font-size:10.5px;"><?=rupiah((float)$o['profit'])?></p>
        </div>
      </div>
      <div class="flex items-center justify-between border-t border-gray-100 pt-2">
        <p class="text-xs text-gray-400">Deadline: <span class="font-medium text-gray-600"><?=tglIndonesia($o['tgl_deadline'])?></span></p>
        <button onclick="event.stopPropagation(); hapusOrder(<?=$o['id']?>, '<?=e($o['kode_order'])?>')" class="text-red-500 text-xs font-semibold hover:text-red-700">Hapus</button>
      </div>
    </a>
    <?php endforeach; ?>
  </div>

  <!-- Pagination -->
  <?php if ($totalPages > 1): ?>
  <div class="px-5 py-4 border-t border-gray-100 flex items-center justify-between">
    <p class="text-xs text-gray-500">
      Menampilkan <?= $offset+1 ?>–<?= min($offset+$perPage, $totalRows) ?> dari <?= $totalRows ?> data
    </p>
    <div class="flex gap-1">
      <?php for($p=1;$p<=$totalPages;$p++): ?>
      <?php
        $qp = http_build_query(array_merge($_GET, ['page'=>$p]));
        $isActive = $p === $page;
      ?>
      <a href="?<?=$qp?>"
         class="w-8 h-8 flex items-center justify-center rounded-lg text-xs font-semibold transition
                <?= $isActive ? 'bg-blue-700 text-white' : 'text-gray-600 hover:bg-gray-100' ?>">
        <?=$p?>
      </a>
      <?php endfor; ?>
    </div>
  </div>
  <?php endif; ?>
  <?php endif; ?>
</div>

<!-- Modal Hapus -->
<div id="modal-hapus" class="fixed inset-0 bg-black bg-opacity-50 z-50 hidden flex items-center justify-center p-4">
  <div class="bg-white rounded-2xl shadow-xl max-w-sm w-full p-6">
    <div class="text-center mb-4">
      <div class="w-12 h-12 bg-red-100 rounded-full flex items-center justify-center mx-auto mb-3">
        <svg class="w-6 h-6 text-red-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
        </svg>
      </div>
      <h3 class="font-bold text-gray-800 text-lg">Hapus Order?</h3>
      <p class="text-sm text-gray-500 mt-1">Order <strong id="modal-kode"></strong> akan dihapus permanen.</p>
    </div>
    <form id="form-hapus" method="POST" action="<?=BASE_URL?>/api/order">
      <?= csrfField() ?>
      <input type="hidden" name="action" value="delete">
      <input type="hidden" name="id" id="hapus-id">
      <div class="flex gap-3">
        <button type="button" onclick="tutupModal()" class="flex-1 py-2.5 border border-gray-300 rounded-xl text-sm font-semibold text-gray-700 hover:bg-gray-50 transition">Batal</button>
        <button type="submit" class="flex-1 py-2.5 bg-red-600 text-white rounded-xl text-sm font-semibold hover:bg-red-700 transition">Ya, Hapus</button>
      </div>
    </form>
  </div>
</div>

<?php
$content = ob_get_clean();

// ✅ OPTIMIZATION: Minimal inline script
$extraScript = <<<'JS'
<script>
function hapusOrder(id, kode) {
  document.getElementById('hapus-id').value = id;
  document.getElementById('modal-kode').textContent = kode;
  document.getElementById('modal-hapus').classList.remove('hidden');
  document.getElementById('modal-hapus').style.display = 'flex';
}

function tutupModal() {
  document.getElementById('modal-hapus').classList.add('hidden');
  document.getElementById('modal-hapus').style.display = '';
}

// Close modal when clicking overlay
document.getElementById('modal-hapus').addEventListener('click', function(e) {
  if (e.target === this) tutupModal();
});

// Mobile touch feedback for order cards
document.querySelectorAll('.order-card').forEach(function(card) {
  card.addEventListener('touchstart', function() {
    this.style.transform = 'scale(0.98)';
    this.style.backgroundColor = '#dbeafe';
    this.style.borderColor = '#93c5fd';
  }, { passive: true });

  card.addEventListener('touchend', function() {
    this.style.transform = '';
    this.style.backgroundColor = '';
    this.style.borderColor = '';
  }, { passive: true });

  card.addEventListener('touchcancel', function() {
    this.style.transform = '';
    this.style.backgroundColor = '';
    this.style.borderColor = '';
  }, { passive: true });
});

// ✅ OPTIMIZATION: Debounce search input (600ms delay)
var searchTimer;
document.getElementById('input-search').addEventListener('input', function() {
  clearTimeout(searchTimer);
  searchTimer = setTimeout(function() {
    document.getElementById('filter-form').submit();
  }, 600);
});
</script>
JS;

require_once __DIR__ . '/../../includes/header.php';
echo $content;
require_once __DIR__ . '/../../includes/footer.php';
?>