<?php
// pages/customers/view.php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
requireLogin();
requireAdmin();

$pdo = getDB();
$id  = (int)($_GET['id'] ?? 0);

$stmt = $pdo->prepare("SELECT * FROM customers WHERE id = ?");
$stmt->execute([$id]);
$c = $stmt->fetch();

if (!$c) {
    header('Location: ' . BASE_URL . '/customers');
    exit;
}

// Statistik order pelanggan ini
$stmtStat = $pdo->prepare("
    SELECT
        COUNT(*) as total_order,
        COALESCE(SUM(total_harga),0) as total_nilai,
        COALESCE(SUM(profit),0) as total_profit
    FROM orders
    WHERE customer_id = ? AND status != 'batal'
");
$stmtStat->execute([$id]);
$stat = $stmtStat->fetch();

// Daftar order pelanggan
$stmtOrders = $pdo->prepare("
    SELECT * FROM orders
    WHERE customer_id = ?
    ORDER BY created_at DESC
    LIMIT 20
");
$stmtOrders->execute([$id]);
$orders = $stmtOrders->fetchAll();

$pageTitle      = 'Detail Pelanggan';
$pageBreadcrumb = 'Pelanggan → ' . e($c['nama']);
ob_start();
?>

<!-- ══════════════════════════════════════
     HEADER AKSI
     Mobile : [← Kembali]  ............  [Edit]
     Desktop: judul kiri, tombol kanan
══════════════════════════════════════ -->
<div class="flex flex-wrap items-center justify-between gap-3 mb-6">

  <!-- Judul (desktop) / tersembunyi di mobile karena topbar sudah tampilkan -->
  <div class="hidden sm:block">
    <h2 class="text-lg font-bold text-gray-800"><?=e($c['nama'])?></h2>
    <p class="text-sm text-gray-500">Detail &amp; riwayat order pelanggan</p>
  </div>

  <!-- Tombol aksi -->
  <div class="flex w-full sm:w-auto items-center justify-between sm:justify-end gap-2">

    <!-- Kiri (mobile) / kanan urutan pertama (desktop) -->
    <a href="<?=BASE_URL?>/customers"
       class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg text-sm font-semibold
              text-gray-500 hover:text-gray-700 hover:bg-gray-100 transition">
      <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
              d="M10 19l-7-7m0 0l7-7m-7 7h18"/>
      </svg>
      Kembali
    </a>

    <!-- Kanan (mobile) / kanan urutan kedua (desktop) -->
    <a href="<?=BASE_URL?>/customers/edit?id=<?=$c['id']?>"
       class="inline-flex items-center gap-1.5 px-4 py-2 border border-gray-300 rounded-lg
              text-sm font-semibold text-gray-700 hover:bg-gray-50 transition">
      <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
              d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5
                 m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
      </svg>
      Edit
    </a>

  </div>
</div>

<!-- ══════════════════════════════════════
     INFO + STAT CARDS
══════════════════════════════════════ -->
<div class="grid grid-cols-1 lg:grid-cols-3 gap-4 mb-4">

  <!-- Info Pelanggan -->
  <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-5">
    <div class="flex items-center gap-4 mb-4">
      <div class="w-14 h-14 rounded-2xl bg-blue-100 flex items-center justify-center flex-shrink-0">
        <span class="text-2xl font-extrabold text-blue-700">
          <?= strtoupper(substr($c['nama'], 0, 1)) ?>
        </span>
      </div>
      <div>
        <p class="font-bold text-gray-800"><?=e($c['nama'])?></p>
        <p class="text-xs text-gray-400">Pelanggan sejak <?= tglIndonesia($c['created_at']) ?></p>
      </div>
    </div>
    <div class="space-y-2.5 text-sm">
      <div class="flex items-start gap-2.5 text-gray-600">
        <svg class="w-4 h-4 mt-0.5 flex-shrink-0 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21
                   l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502
                   l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z"/>
        </svg>
        <span><?=e($c['telepon'] ?? '-')?></span>
      </div>
      <?php if (!empty($c['email'])): ?>
      <div class="flex items-start gap-2.5 text-gray-600">
        <svg class="w-4 h-4 mt-0.5 flex-shrink-0 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5
                   a2 2 0 00-2 2v10a2 2 0 002 2z"/>
        </svg>
        <span><?=e($c['email'])?></span>
      </div>
      <?php endif; ?>
      <?php if (!empty($c['alamat'])): ?>
      <div class="flex items-start gap-2.5 text-gray-600">
        <svg class="w-4 h-4 mt-0.5 flex-shrink-0 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243
                   a8 8 0 1111.314 0z"/>
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/>
        </svg>
        <span><?=e($c['alamat'])?></span>
      </div>
      <?php endif; ?>
      <?php if (!empty($c['catatan'])): ?>
      <div class="mt-3 p-3 bg-amber-50 rounded-lg text-xs text-amber-800 border border-amber-100">
        <span class="font-semibold block mb-1">Catatan:</span>
        <?=e($c['catatan'])?>
      </div>
      <?php endif; ?>
    </div>
  </div>

  <!-- Stat Cards -->
  <div class="lg:col-span-2 grid grid-cols-1 sm:grid-cols-3 gap-4">

    <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-5">
      <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide mb-2">Total Order</p>
      <p class="text-3xl font-extrabold text-gray-800"><?= $stat['total_order'] ?></p>
      <p class="text-xs text-gray-400 mt-1">order tidak dibatalkan</p>
    </div>

    <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-5">
      <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide mb-2">Total Nilai</p>
      <p class="text-lg font-extrabold text-gray-800"><?= rupiah((float)$stat['total_nilai']) ?></p>
      <p class="text-xs text-gray-400 mt-1">total harga jual</p>
    </div>

    <div class="bg-gradient-to-br from-blue-700 to-blue-900 rounded-2xl p-5 shadow-sm">
      <p class="text-xs font-semibold text-blue-200 uppercase tracking-wide mb-2">Total Profit</p>
      <p class="text-lg font-extrabold text-white"><?= rupiah((float)$stat['total_profit']) ?></p>
      <p class="text-xs text-blue-200 mt-1">dari semua order</p>
    </div>

    <!-- Tombol order baru -->
    <div class="sm:col-span-3 bg-blue-50 border border-blue-100 rounded-2xl p-4
                flex items-center justify-between gap-3">
      <div>
        <p class="text-sm font-semibold text-blue-800">Buat Order Baru</p>
        <p class="text-xs text-blue-500">Langsung buat order untuk pelanggan ini</p>
      </div>
      <a href="<?=BASE_URL?>/orders/create?customer_id=<?=$c['id']?>"
         class="bg-blue-700 hover:bg-blue-800 text-white px-4 py-2 rounded-lg
                text-sm font-semibold transition whitespace-nowrap flex-shrink-0">
        + Order Baru
      </a>
    </div>

  </div>
</div>


<!-- ══════════════════════════════════════
     RIWAYAT ORDER
     Desktop : tabel biasa
     Mobile  : card per order (tanpa scroll horizontal)
══════════════════════════════════════ -->
<div class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden">

  <div class="px-5 py-4 border-b border-gray-100 flex items-center justify-between">
    <div>
      <h3 class="font-bold text-gray-800">Riwayat Order</h3>
    </div>
    <?php if (!empty($orders)): ?>
    <span class="bg-blue-100 text-blue-700 text-xs font-bold px-2.5 py-1 rounded-full">
      <?= count($orders) ?> order
    </span>
    <?php endif; ?>
  </div>

  <?php if (empty($orders)): ?>
  <div class="py-12 text-center text-gray-400 text-sm">
    Belum ada order dari pelanggan ini
  </div>

  <?php else: ?>

  <!-- ── DESKTOP: tabel ── -->
  <div class="hidden md:block overflow-x-auto">
    <table class="w-full text-sm">
      <thead>
        <tr class="border-b border-gray-100 bg-gray-50">
          <th class="text-left px-5 py-3 text-xs font-semibold text-gray-500 uppercase tracking-wide">Kode</th>
          <th class="text-left px-5 py-3 text-xs font-semibold text-gray-500 uppercase tracking-wide">Produk</th>
          <th class="text-center px-5 py-3 text-xs font-semibold text-gray-500 uppercase tracking-wide">Status</th>
          <th class="text-right px-5 py-3 text-xs font-semibold text-gray-500 uppercase tracking-wide">Nilai</th>
          <th class="text-right px-5 py-3 text-xs font-semibold text-gray-500 uppercase tracking-wide">Deadline</th>
        </tr>
      </thead>
      <tbody class="divide-y divide-gray-50">
        <?php foreach ($orders as $o): ?>
        <tr class="hover:bg-gray-50 transition">
          <td class="px-5 py-3">
            <a href="<?=BASE_URL?>/orders/detail?id=<?=$o['id']?>"
               class="font-mono text-xs font-bold text-blue-700 hover:underline">
              <?=e($o['kode_order'])?>
            </a>
          </td>
          <td class="px-5 py-3 text-gray-700"><?=e($o['nama_produk'])?></td>
          <td class="px-5 py-3 text-center"><?= badgeStatus($o['status']) ?></td>
          <td class="px-5 py-3 text-right font-semibold text-gray-800">
            <?= rupiah((float)$o['total_harga']) ?>
          </td>
          <td class="px-5 py-3 text-right text-gray-500">
            <?= tglIndonesia($o['tgl_deadline']) ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <!-- ── MOBILE: card list (tanpa scroll horizontal) ── -->
  <div class="md:hidden divide-y divide-gray-100">
    <?php foreach ($orders as $o): ?>
    <a href="<?=BASE_URL?>/orders/detail?id=<?=$o['id']?>"
       class="flex items-start gap-3 px-4 py-3.5 hover:bg-gray-50 transition active:bg-gray-100">

      <!-- Ikon status kiri -->
      <div class="mt-0.5 flex-shrink-0">
        <?php
        $dotColor = match($o['status']) {
            'selesai' => 'bg-green-500',
            'proses'  => 'bg-blue-500',
            'pending' => 'bg-amber-400',
            'batal'   => 'bg-red-400',
            default   => 'bg-gray-400',
        };
        ?>
        <span class="inline-block w-2.5 h-2.5 rounded-full <?= $dotColor ?>"></span>
      </div>

      <!-- Konten tengah -->
      <div class="flex-1 min-w-0">
        <!-- Baris 1: kode + badge status -->
        <div class="flex items-center gap-2 mb-0.5">
          <span class="font-mono text-xs font-bold text-blue-700">
            <?=e($o['kode_order'])?>
          </span>
          <?= badgeStatus($o['status']) ?>
        </div>
        <!-- Baris 2: nama produk -->
        <p class="text-sm text-gray-700 font-medium truncate"><?=e($o['nama_produk'])?></p>
        <!-- Baris 3: deadline -->
        <p class="text-xs text-gray-400 mt-0.5">
          Deadline: <?= tglIndonesia($o['tgl_deadline']) ?>
        </p>
      </div>

      <!-- Nilai kanan -->
      <div class="flex-shrink-0 text-right">
        <p class="text-sm font-bold text-gray-800"><?= rupiah((float)$o['total_harga']) ?></p>
        <svg class="w-4 h-4 text-gray-300 ml-auto mt-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/>
        </svg>
      </div>

    </a>
    <?php endforeach; ?>
  </div>

  <?php endif; ?>
</div>

<?php
$content = ob_get_clean();
require_once __DIR__ . '/../../includes/header.php';
echo $content;
require_once __DIR__ . '/../../includes/footer.php';