<?php
// pages/orders/detail.php — Detail Order
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
requireLogin();
requireAdmin();

$pdo = getDB();
$id  = sanitizeInt($_GET['id'] ?? 0);

if (!$id) redirect(BASE_URL . '/orders/', 'error', 'ID tidak valid.');

$stmt = $pdo->prepare("
    SELECT o.*, 
           c.nama as customer_nama, c.telepon as customer_telp, c.alamat as customer_alamat,
           r.nama as reseller_nama, r.telepon as reseller_telp
    FROM orders o 
    JOIN customers c ON o.customer_id = c.id
    LEFT JOIN resellers r ON o.reseller_id = r.id
    WHERE o.id = ?
");
$stmt->execute([$id]);
$order = $stmt->fetch();

if (!$order) redirect(BASE_URL . '/orders/', 'error', 'Order tidak ditemukan.');

// Parse size_list dari DB
$sizeList = [];
if (!empty($order['size_list'])) {
    $decoded = json_decode($order['size_list'], true);
    if (is_array($decoded)) $sizeList = $decoded;
}

// Helper surcharge (tarif dibaca dari data order agar order lama tetap akurat)
if (!function_exists('surTier')) {
    function surTier(int $s): string { return $s >= 15000 ? 'red' : ($s >= 10000 ? 'orange' : ($s > 0 ? 'amber' : 'none')); }
}
if (!function_exists('surGroups')) {
    function surGroups(array $list): array {
        $g = [];
        foreach ($list as $r) { $v = (int)($r['surcharge'] ?? 0); if ($v > 0) $g[$v][] = (string)($r['size'] ?? ''); }
        ksort($g); return $g;
    }
}

// Hitung total surcharge dari size_list
$calculatedTotalSurcharge = 0;
foreach ($sizeList as $s) {
    $calculatedTotalSurcharge += ($s['qty'] ?? 0) * ($s['surcharge'] ?? 0);
}

// Gunakan nilai dari database jika tersedia
$totalSurcharge = !empty($order['total_surcharge']) ? (float)$order['total_surcharge'] : $calculatedTotalSurcharge;

$designFiles = [];
if (!empty($order['design_files'])) {
    $decoded = json_decode($order['design_files'], true);
    if (is_array($decoded)) $designFiles = $decoded;
}

// Parse data finansial dengan type casting yang tepat
$hargaJual       = (float)$order['harga_jual'];
$hpp             = (float)$order['hpp'];
$qty             = (int)$order['qty'];
$dp              = (float)$order['dp'];
$totalHargaDasar = $hargaJual * $qty;
$totalHarga      = $totalHargaDasar + $totalSurcharge;
$totalHpp        = $hpp * $qty;
$profit          = $totalHarga - $totalHpp;
$sisaBayar       = $totalHarga - $dp;

// Jika ada harga_reseller
$hargaReseller      = !empty($order['harga_reseller']) ? (float)$order['harga_reseller'] : null;
$isReseller         = !empty($order['reseller_id']) && !empty($order['reseller_nama']);

// Kalkulasi keuangan reseller (hanya jika ada)
$totalHargaReseller = $isReseller && $hargaReseller ? ($hargaReseller * $qty + $totalSurcharge) : 0;
$dpResellerRaw      = !empty($order['dp_reseller']) ? (float)$order['dp_reseller'] : 0;
$dpReseller         = $dpResellerRaw > 0 ? $dpResellerRaw : ($totalHargaReseller * 0.6);
$sisaBayarReseller  = $totalHargaReseller - $dpReseller;

$sisa = sisaHari($order['tgl_deadline']);
$pageTitle      = 'Detail Order ' . $order['kode_order'];
$pageBreadcrumb = 'Data Order → Detail';
ob_start();
?>

<div class="flex flex-wrap items-center justify-between gap-3 mb-5">
  <a href="<?=BASE_URL?>/orders" class="flex items-center gap-1 text-sm text-gray-500 hover:text-gray-700">
    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
    Kembali
  </a>
  <div class="flex gap-2">
    <a href="<?=BASE_URL?>/orders/edit?id=<?=$order['id']?>"
       class="inline-flex items-center gap-2 px-4 py-2 border border-amber-300 bg-amber-50 text-amber-700 rounded-xl text-sm font-semibold hover:bg-amber-100 transition">
      <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
      Edit
    </a>
    <a href="<?= BASE_URL ?>/orders/produksi?id=<?= $order['id'] ?>"
      class="inline-flex items-center gap-2 bg-indigo-600 hover:bg-indigo-700 text-white px-4 py-2.5 rounded-xl text-sm font-semibold transition shadow-sm">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                  d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2
                    M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2
                    M9 12l2 2 4-4"/>
        </svg>
        Progress Produksi
    </a>
    <a href="<?=BASE_URL?>/print/invoice?id=<?=$order['id']?>" target="_blank"
       class="inline-flex items-center gap-2 px-4 py-2 bg-blue-700 text-white rounded-xl text-sm font-semibold hover:bg-blue-800 transition">
      <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
      Cetak Invoice
    </a>
  </div>
</div>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-5">

  <!-- ═══════════════════════════════════════════
       KOLOM KIRI & TENGAH
  ════════════════════════════════════════════ -->
  <div class="lg:col-span-2 space-y-4">

    <!-- Header Card -->
    <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-6">
      <div class="flex items-start justify-between flex-wrap gap-3">
        <div>
          <p class="text-xs font-semibold text-gray-400 uppercase tracking-wide mb-1">Kode Order</p>
          <h2 class="text-2xl font-extrabold text-gray-800"><?=e($order['kode_order'])?></h2>
          <p class="text-gray-600 mt-1"><?=e($order['nama_produk'])?></p>
          <?php if ($order['deskripsi']): ?>
          <p class="text-sm text-gray-400 mt-1"><?=e($order['deskripsi'])?></p>
          <?php endif; ?>

          <?php
            $kodeWarnaList = [];
            if (!empty($order['kode_warna'])) {
                $dw = json_decode($order['kode_warna'], true);
                if (is_array($dw)) $kodeWarnaList = $dw;
            }
          ?>
          <?php if (!empty($order['nama_bahan']) || !empty($kodeWarnaList)): ?>
          <div class="mt-3 pt-3 border-t border-gray-100 space-y-2">
            <?php if (!empty($order['nama_bahan'])): ?>
            <p class="text-sm text-gray-600">
              <span class="text-xs font-semibold text-gray-400 uppercase tracking-wide mr-1">Bahan</span>
              <span class="font-semibold text-gray-800"><?=e($order['nama_bahan'])?></span>
            </p>
            <?php endif; ?>
            <?php if (!empty($kodeWarnaList)): ?>
            <div class="flex flex-wrap items-center gap-1.5">
              <span class="text-xs font-semibold text-gray-400 uppercase tracking-wide mr-1">Kode Warna</span>
              <?php foreach ($kodeWarnaList as $kw): ?>
                <span class="px-2.5 py-1 rounded-full bg-blue-50 text-blue-700 text-xs font-semibold border border-blue-100"><?=e($kw)?></span>
              <?php endforeach; ?>
            </div>
            <?php endif; ?>
          </div>
          <?php endif; ?>

          <!-- Info Reseller jika ada -->
          <?php if ($isReseller): ?>
          <div class="mt-3 pt-3 border-t border-gray-200">
            <p class="text-xs font-semibold text-indigo-600 uppercase tracking-wide mb-1">📤 Order dari Reseller</p>
            <p class="text-sm font-semibold text-gray-800"><?=e($order['reseller_nama'])?></p>
            <?php if ($order['reseller_telp']): ?>
              <p class="text-xs text-gray-500 mt-1">📞 <?=e($order['reseller_telp'])?></p>
            <?php endif; ?>
            <?php if ($hargaReseller): ?>
              <p class="text-xs font-semibold text-indigo-700 mt-2">Harga Reseller: <span class="text-indigo-900"><?=rupiah($hargaReseller)?>/pcs</span></p>
            <?php endif; ?>
          </div>
          <?php endif; ?>
        </div>
        <div class="text-right">
          <div class="flex flex-col gap-2 items-end">
            <?=badgeStatus($order['status'])?>
            <?php if ($order['payment_status'] === 'lunas'): ?>
              <span class="inline-flex items-center gap-1 px-3 py-1 rounded-full text-xs font-semibold bg-green-100 text-green-700">
                <svg class="w-3.5 h-3.5" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"/></path></svg>
                Lunas
              </span>
            <?php else: ?>
              <span class="inline-flex items-center gap-1 px-3 py-1 rounded-full text-xs font-semibold bg-orange-100 text-orange-700">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                DP
              </span>
            <?php endif; ?>
          </div>
          <p class="text-xs text-gray-400 mt-2">Qty: <span class="font-bold text-gray-700"><?=$qty?> pcs</span></p>
        </div>
      </div>
    </div>

    <!-- ── TABEL UKURAN ── -->
    <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-6">
      <div class="flex items-start justify-between gap-3 mb-1">
        <div>
          <h3 class="font-bold text-gray-700 text-sm">Tabel Ukuran</h3>
          <p class="text-xs text-gray-400 mt-0.5">
            Surcharge:
            <?php $__sg = surGroups($sizeList); $__tc = ['amber'=>'text-amber-600','orange'=>'text-orange-600','red'=>'text-red-600'];
            if (!$__sg): ?>
              <span class="font-semibold text-gray-500">tidak ada</span>
            <?php else: $__first = true; foreach ($__sg as $__amt => $__szs): ?><?= $__first ? '' : ', ' ?><span class="font-semibold <?=$__tc[surTier($__amt)]?>"><?=e(implode('/', $__szs))?> +Rp<?=number_format($__amt,0,',','.')?>/pcs</span><?php $__first = false; endforeach; endif; ?>
          </p>
        </div>
        <?php if (!empty($sizeList)): ?>
        <span class="flex-shrink-0 text-xs font-semibold text-gray-500 bg-gray-100 px-3 py-1.5 rounded-lg">
          <?=count($sizeList)?> ukuran
        </span>
        <?php endif; ?>
      </div>

      <?php if (empty($sizeList)): ?>
        <div class="mt-3 rounded-xl border border-dashed border-gray-200 bg-gray-50 px-4 py-8 text-center">
          <svg class="w-8 h-8 text-gray-300 mx-auto mb-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
          </svg>
          <p class="text-sm text-gray-400">Belum ada data ukuran.</p>
          <a href="<?=BASE_URL?>/orders/edit?id=<?=$order['id']?>"
             class="mt-2 inline-block text-xs text-blue-600 hover:underline">
            Tambah lewat Edit Order →
          </a>
        </div>
      <?php else: ?>
        <div class="overflow-x-auto rounded-xl border border-gray-200 mt-3">
          <table class="w-full text-sm">
            <thead>
              <tr class="bg-gray-800 text-white">
                <th class="px-4 py-3 text-left font-semibold text-xs tracking-wide w-24">Ukuran</th>
                <th class="px-4 py-3 text-center font-semibold text-xs tracking-wide">Jumlah (pcs)</th>
                <th class="px-4 py-3 text-center font-semibold text-xs tracking-wide">Surcharge/pcs</th>
                <th class="px-4 py-3 text-right font-semibold text-xs tracking-wide">Subtotal Surcharge</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($sizeList as $i => $row):
                $size      = $row['size']      ?? '—';
                $sizeQty   = (int)($row['qty'] ?? 0);
                $surcharge = (int)($row['surcharge'] ?? 0);
                $subtotal  = $sizeQty * $surcharge;

                $tier  = surTier($surcharge);
                $rowBg = ['red'=>'bg-red-50','orange'=>'bg-orange-50','amber'=>'bg-amber-50'][$tier] ?? (($i % 2 === 0) ? '' : 'bg-gray-50/60');
                $pill  = ['red'=>'bg-red-100 text-red-700','orange'=>'bg-orange-100 text-orange-700','amber'=>'bg-amber-100 text-amber-700'][$tier] ?? '';
                $surchargeLabel = $tier !== 'none'
                  ? '<span class="inline-block '.$pill.' text-xs font-bold px-2 py-0.5 rounded-full">+Rp '.number_format($surcharge,0,',','.').'</span>'
                  : '<span class="text-gray-300 text-xs">—</span>';
              ?>
              <tr class="border-b border-gray-100 <?=$rowBg?>">
                <td class="px-4 py-2.5">
                  <span class="font-bold text-gray-700 text-sm"><?=e($size)?></span>
                </td>
                <td class="px-4 py-2.5 text-center">
                  <span class="font-semibold text-gray-800"><?=$sizeQty?> <span class="text-xs text-gray-400 font-normal">pcs</span></span>
                </td>
                <td class="px-4 py-2.5 text-center">
                  <?=$surchargeLabel?>
                </td>
                <td class="px-4 py-2.5 text-right">
                  <?php if ($subtotal > 0): ?>
                    <span class="font-bold text-orange-700">Rp <?=number_format($subtotal, 0, ',', '.')?></span>
                  <?php else: ?>
                    <span class="text-gray-300">—</span>
                  <?php endif; ?>
                </td>
              </tr>
              <?php endforeach; ?>
            </tbody>
            <tfoot>
              <tr class="bg-gray-50 border-t-2 border-gray-200 font-bold">
                <td class="px-4 py-3 text-xs text-gray-700">TOTAL</td>
                <td class="px-4 py-3 text-center text-gray-800 text-xs">
                  <?=array_sum(array_column($sizeList, 'qty'))?> pcs
                </td>
                <td class="px-4 py-3 text-center text-gray-400 text-xs">—</td>
                <td class="px-4 py-3 text-right text-orange-700 text-xs">
                  Rp <?=number_format($totalSurcharge, 0, ',', '.')?>
                </td>
              </tr>
            </tfoot>
          </table>
        </div>
        <?php if ($totalSurcharge > 0): ?>
        <p class="text-xs text-orange-600 mt-2 text-right">
          * Surcharge Rp <?=number_format($totalSurcharge, 0, ',', '.')?> sudah termasuk dalam Total Jual.
        </p>
        <?php endif; ?>
      <?php endif; ?>
    </div>

    <!-- ══════════════════════════════════════════
         RINCIAN KEUANGAN
    ═══════════════════════════════════════════ -->
    <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-6">
      <h3 class="font-bold text-gray-700 mb-4 text-sm">Rincian Keuangan</h3>

      <?php if ($isReseller && $hargaReseller): ?>
      <!-- ── TAB BAR (hanya untuk order reseller) ── -->
      <div class="flex gap-1 p-1 bg-gray-100 rounded-xl mb-5" role="tablist">
        <button onclick="switchFinTab('reseller')" id="tab-reseller" role="tab"
          class="fin-tab flex-1 py-2 px-3 rounded-lg text-xs font-semibold transition-all duration-200 bg-white text-indigo-700 shadow-sm">
          📤 Keuangan Reseller
        </button>
        <button onclick="switchFinTab('internal')" id="tab-internal" role="tab"
          class="fin-tab flex-1 py-2 px-3 rounded-lg text-xs font-semibold transition-all duration-200 text-gray-500 hover:text-gray-700">
          🏭 Keuangan Internal
        </button>
      </div>

      <!-- ══ PANEL RESELLER ══ -->
      <div id="panel-reseller" role="tabpanel">
        <!-- Info harga per pcs -->
        <div class="grid grid-cols-2 gap-3">
          <div class="bg-indigo-50 rounded-xl p-3 text-center">
            <p class="text-xs text-indigo-400 mb-1">Harga Reseller /pcs</p>
            <p class="font-bold text-indigo-700 text-sm"><?=rupiah($hargaReseller)?></p>
          </div>
          <div class="bg-gray-50 rounded-xl p-3 text-center">
            <p class="text-xs text-gray-400 mb-1">Total Qty</p>
            <p class="font-bold text-gray-800 text-sm"><?=$qty?> pcs</p>
          </div>
        </div>

        <!-- Breakdown total harga reseller -->
        <div class="mt-4 p-4 bg-indigo-50 border border-indigo-200 rounded-xl">
          <p class="text-xs font-semibold text-indigo-700 mb-3">📊 Rincian Total Tagihan Reseller:</p>
          <div class="space-y-2">
            <div class="flex flex-col gap-0.5">
              <span class="text-xs text-gray-500">Harga Reseller × Qty</span>
              <div class="flex items-center justify-between">
                <span class="text-sm text-gray-700"><?=rupiah($hargaReseller)?> × <?=$qty?></span>
                <span class="text-sm font-semibold text-indigo-700"><?=rupiah($hargaReseller * $qty)?></span>
              </div>
            </div>
            <?php if ($totalSurcharge > 0): ?>
            <div class="flex items-center justify-between text-sm">
              <span class="text-gray-700">+ Surcharge</span>
              <span class="font-semibold text-orange-700">+ <?=rupiah($totalSurcharge)?></span>
            </div>
            <?php endif; ?>
            <div class="flex items-center justify-between border-t border-indigo-200 pt-2 mt-2">
              <span class="text-sm font-bold text-gray-800">= Total Tagihan Reseller</span>
              <span class="text-lg font-extrabold text-indigo-700"><?=rupiah($totalHargaReseller)?></span>
            </div>
          </div>
        </div>

        <!-- DP & Sisa -->
        <div class="mt-4 grid grid-cols-2 gap-3">
          <div class="bg-blue-50 rounded-xl p-3 text-center">
            <p class="text-xs text-blue-500 mb-1">Uang Muka/DP</p>
            <p class="font-bold text-blue-700"><?=rupiah($dpReseller)?></p>
          </div>
          <div class="bg-gray-50 rounded-xl p-3 text-center">
            <p class="text-xs text-gray-400 mb-1">Sisa Tagihan</p>
            <p class="font-bold text-gray-800"><?=rupiah($sisaBayarReseller)?></p>
          </div>
        </div>

        <!-- Disclaimer -->
        <div class="mt-3 p-3 bg-amber-50 border border-amber-200 rounded-xl">
          <p class="text-xs text-amber-700">
            ⚠️ Rincian ini khusus tagihan ke reseller. Data HPP & profit internal tersimpan di tab <strong>Keuangan Internal</strong>.
          </p>
        </div>
      </div>

      <!-- ══ PANEL INTERNAL ══ -->
      <div id="panel-internal" role="tabpanel" class="hidden">
        <!-- Info harga per pcs -->
        <div class="grid grid-cols-2 gap-3">
          <div class="bg-gray-50 rounded-xl p-3 text-center">
            <p class="text-xs text-gray-400 mb-1">Harga Jual /pcs</p>
            <p class="font-bold text-gray-800 text-sm"><?=rupiah($hargaJual)?></p>
          </div>
          <div class="bg-orange-50 rounded-xl p-3 text-center">
            <p class="text-xs text-orange-400 mb-1">HPP /pcs</p>
            <p class="font-bold text-orange-700 text-sm"><?=rupiah($hpp)?></p>
          </div>
          <div class="bg-gray-50 rounded-xl p-3 text-center col-span-2">
            <p class="text-xs text-gray-400 mb-1">Total Qty</p>
            <p class="font-bold text-gray-800 text-sm"><?=$qty?> pcs</p>
          </div>
        </div>

        <!-- Breakdown total harga internal -->
        <div class="mt-4 p-4 bg-blue-50 border border-blue-200 rounded-xl">
          <p class="text-xs font-semibold text-blue-700 mb-3">📊 Rincian Total Harga Jual Internal:</p>
          <div class="space-y-2">
            <div class="flex flex-col gap-0.5">
              <span class="text-xs text-gray-500">Harga Jual × Qty</span>
              <div class="flex items-center justify-between">
                <span class="text-sm text-gray-700"><?=rupiah($hargaJual)?> × <?=$qty?></span>
                <span class="text-sm font-semibold text-blue-700"><?=rupiah($totalHargaDasar)?></span>
              </div>
            </div>
            <?php if ($totalSurcharge > 0): ?>
            <div class="flex items-center justify-between text-sm">
              <span class="text-gray-700">+ Surcharge</span>
              <span class="font-semibold text-orange-700">+ <?=rupiah($totalSurcharge)?></span>
            </div>
            <?php endif; ?>
            <div class="flex items-center justify-between border-t border-blue-200 pt-2 mt-2">
              <span class="text-sm font-bold text-gray-800">= Total Harga Jual</span>
              <span class="text-lg font-extrabold text-blue-700"><?=rupiah($totalHarga)?></span>
            </div>
          </div>
        </div>

        

        <!-- Profit & DP -->
        <div class="mt-4 grid grid-cols-2 gap-3">
          <div class="bg-emerald-50 rounded-xl p-3 text-center col-span-2">
            <p class="text-xs text-emerald-500 mb-1">💰 Profit Internal</p>
            <p class="font-bold text-emerald-700"><?=rupiah($profit)?></p>
          </div>
          <div class="bg-blue-50 rounded-xl p-3 text-center">
            <p class="text-xs text-blue-500 mb-1">Uang Muka/DP</p>
            <p class="font-bold text-blue-700"><?=rupiah($dp)?></p>
          </div>
          <div class="bg-gray-50 rounded-xl p-3 text-center">
            <p class="text-xs text-gray-400 mb-1">Sisa Bayar</p>
            <p class="font-bold text-gray-800"><?=rupiah($sisaBayar)?></p>
          </div>
        </div>
      </div>

      <?php else: ?>
      <!-- ══ TAMPILAN BIASA (bukan reseller) ══ -->

      <!-- Info harga per pcs -->
      <div class="grid grid-cols-2 gap-3">
        <div class="bg-gray-50 rounded-xl p-3 text-center">
          <p class="text-xs text-gray-400 mb-1">Harga Jual /pcs</p>
          <p class="font-bold text-gray-800 text-sm"><?=rupiah($hargaJual)?></p>
        </div>
        <div class="bg-orange-50 rounded-xl p-3 text-center">
          <p class="text-xs text-orange-400 mb-1">HPP /pcs</p>
          <p class="font-bold text-orange-700 text-sm"><?=rupiah($hpp)?></p>
        </div>
        <div class="bg-gray-50 rounded-xl p-3 text-center col-span-2">
          <p class="text-xs text-gray-400 mb-1">Total Qty</p>
          <p class="font-bold text-gray-800 text-sm"><?=$qty?> pcs</p>
        </div>
      </div>

      <!-- Breakdown total harga -->
      <div class="mt-4 p-4 bg-blue-50 border border-blue-200 rounded-xl">
        <p class="text-xs font-semibold text-blue-700 mb-3">📊 Rincian Total Harga Jual:</p>
        <div class="space-y-2">
          <div class="flex flex-col gap-0.5">
            <span class="text-xs text-gray-500">Harga Dasar × Qty</span>
            <div class="flex items-center justify-between">
              <span class="text-sm text-gray-700"><?=rupiah($hargaJual)?> × <?=$qty?></span>
              <span class="text-sm font-semibold text-blue-700"><?=rupiah($totalHargaDasar)?></span>
            </div>
          </div>
          <?php if ($totalSurcharge > 0): ?>
          <div class="flex items-center justify-between text-sm">
            <span class="text-gray-700">+ Surcharge</span>
            <span class="font-semibold text-orange-700">+ <?=rupiah($totalSurcharge)?></span>
          </div>
          <?php endif; ?>
          <div class="flex items-center justify-between border-t border-blue-200 pt-2 mt-2">
            <span class="text-sm font-bold text-gray-800">= Total Harga Jual</span>
            <span class="text-lg font-extrabold text-blue-700"><?=rupiah($totalHarga)?></span>
          </div>
        </div>
      </div>

      <!-- Profit & DP -->
      <div class="mt-4 grid grid-cols-2 gap-3">
        <div class="bg-emerald-50 rounded-xl p-3 text-center col-span-2">
          <p class="text-xs text-emerald-500 mb-1">💰 Profit</p>
          <p class="font-bold text-emerald-700"><?=rupiah($profit)?></p>
        </div>
        <div class="bg-blue-50 rounded-xl p-3 text-center">
          <p class="text-xs text-blue-500 mb-1">DP</p>
          <p class="font-bold text-blue-700"><?=rupiah($dp)?></p>
        </div>
        <div class="bg-gray-50 rounded-xl p-3 text-center">
          <p class="text-xs text-gray-400 mb-1">Sisa Bayar</p>
          <p class="font-bold text-gray-800"><?=rupiah($sisaBayar)?></p>
        </div>
      </div>

      <?php endif; ?>
    </div>

    <!-- Foto Design Fix -->
    <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-6">
      <div class="flex items-center justify-between mb-4">
        <div>
          <h3 class="font-bold text-gray-700 text-sm">Foto Design Fix</h3>
          <p class="text-xs text-gray-400 mt-0.5">Desain yang sudah disetujui customer</p>
        </div>
      </div>
      <?php if (empty($designFiles)): ?>
        <div class="rounded-xl border border-dashed border-gray-200 bg-gray-50 px-4 py-8 text-center">
          <svg class="w-8 h-8 text-gray-300 mx-auto mb-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/>
          </svg>
          <p class="text-sm text-gray-400">Belum ada foto design.</p>
          <a href="<?= BASE_URL ?>/orders/edit?id=<?= $order['id'] ?>"
             class="mt-2 inline-block text-xs text-blue-600 hover:underline">
            Upload lewat Edit Order →
          </a>
        </div>
      <?php else: ?>
        <div class="space-y-3">
          <?php foreach ($designFiles as $filename): ?>
          <?php $url = BASE_URL . '/uploads/designs/' . rawurlencode($filename); ?>
          <a href="<?= $url ?>" target="_blank"
            class="group relative block rounded-xl overflow-hidden border border-gray-200 bg-gray-50 hover:border-blue-400 hover:shadow-md transition" style="aspect-ratio: 16/9;">
            <img src="<?= $url ?>"
                alt="<?= e($filename) ?>"
                class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-200">
            <div class="absolute inset-0 bg-black/0 group-hover:bg-black/20 transition flex items-center justify-center">
              <svg class="w-6 h-6 text-white opacity-0 group-hover:opacity-100 transition" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/>
              </svg>
            </div>
            <div class="absolute bottom-0 left-0 right-0 bg-black/50 text-white text-xs px-2 py-1 truncate">
              <?= e($filename) ?>
            </div>
          </a>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>

    <!-- Catatan -->
    <?php if ($order['catatan']): ?>
    <div class="bg-amber-50 border border-amber-200 rounded-2xl p-4">
      <p class="text-xs font-semibold text-amber-700 mb-1">📝 Catatan</p>
      <p class="text-sm text-amber-900"><?=e($order['catatan'])?></p>
    </div>
    <?php endif; ?>
  </div>

  <!-- ═══════════════════════════════════════════
       SIDEBAR
  ════════════════════════════════════════════ -->
  <div class="space-y-4">

    <!-- Pelanggan / Penerima -->
    <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-5">
      <h3 class="font-bold text-gray-700 text-sm mb-3">
        <?php if ($isReseller): ?>
          📤 Penerima Pesanan
        <?php else: ?>
          👤 Pelanggan
        <?php endif; ?>
      </h3>
      <p class="font-semibold text-gray-800"><?=e($order['customer_nama'])?></p>
      <?php if ($order['customer_telp']): ?>
      <p class="text-sm text-gray-500 mt-1">📞 <?=e($order['customer_telp'])?></p>
      <?php endif; ?>
      <?php if ($order['customer_alamat']): ?>
      <p class="text-sm text-gray-500 mt-1">📍 <?=e($order['customer_alamat'])?></p>
      <?php endif; ?>
    </div>

    <!-- Info Reseller (sidebar, hanya jika ada) -->
    <?php if ($isReseller): ?>
    <div class="bg-indigo-50 border border-indigo-200 rounded-2xl p-5">
      <h3 class="font-bold text-indigo-700 text-sm mb-3">📤 Info Reseller</h3>
      <p class="font-semibold text-gray-800"><?=e($order['reseller_nama'])?></p>
      <?php if ($order['reseller_telp']): ?>
        <p class="text-sm text-gray-500 mt-1">📞 <?=e($order['reseller_telp'])?></p>
      <?php endif; ?>
      <?php if ($hargaReseller): ?>
        <div class="mt-3 pt-3 border-t border-indigo-200">
          <p class="text-xs text-indigo-600 font-semibold">Harga Jual Reseller ke Customer:</p>
          <p class="text-lg font-extrabold text-indigo-900 mt-1"><?=rupiah($hargaReseller)?><span class="text-xs text-indigo-600 font-normal">/pcs</span></p>
        </div>
      <?php endif; ?>
    </div>
    <?php endif; ?>

    <!-- Status Pembayaran -->
    <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-5">
      <h3 class="font-bold text-gray-700 text-sm mb-3">Status Pembayaran</h3>
      <?php if ($order['payment_status'] === 'lunas'): ?>
        <div class="bg-green-50 border border-green-200 rounded-xl p-4 text-center">
          <div class="text-3xl mb-2">✓</div>
          <p class="font-bold text-green-700 text-sm">Pembayaran Lunas</p>
          <p class="text-xs text-green-600 mt-1">Pembayaran sudah diterima penuh</p>
        </div>
      <?php else: ?>
        <div class="bg-orange-50 border border-orange-200 rounded-xl p-4 text-center">
          <div class="text-3xl mb-2">⏳</div>
          <p class="font-bold text-orange-700 text-sm">DP</p>
          <p class="text-xs text-orange-600 mt-1">Pembayaran DP sudah diterima</p>
          <?php if ($isReseller && $hargaReseller): ?>
              <p class="text-xs text-indigo-600 font-semibold mt-2">Sisa (Reseller): <?=rupiah($sisaBayarReseller)?></p>
          <?php else: ?>
              <p class="text-xs text-orange-600 font-semibold mt-2">Sisa: <?=rupiah($sisaBayar)?></p>
          <?php endif; ?>
        </div>
      <?php endif; ?>
    </div>

    <!-- Timeline -->
    <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-5">
      <h3 class="font-bold text-gray-700 text-sm mb-3">Timeline</h3>
      <div class="space-y-3">
        <div class="flex items-center gap-3">
          <div class="w-8 h-8 bg-blue-100 rounded-full flex items-center justify-center flex-shrink-0">
            <svg class="w-4 h-4 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
          </div>
          <div>
            <p class="text-xs text-gray-400">Masuk</p>
            <p class="text-sm font-semibold text-gray-800"><?=tglIndonesia($order['tgl_masuk'])?></p>
          </div>
        </div>
        <div class="flex items-center gap-3">
          <?php
          $deadlineColor = 'bg-gray-100';
          $deadlineIcon  = 'text-gray-500';
          if (in_array($order['status'], ['pending','proses'])) {
            if ($sisa < 0)      { $deadlineColor = 'bg-red-100';   $deadlineIcon = 'text-red-600'; }
            elseif ($sisa <= 3) { $deadlineColor = 'bg-amber-100'; $deadlineIcon = 'text-amber-600'; }
          }
          ?>
          <div class="w-8 h-8 <?=$deadlineColor?> rounded-full flex items-center justify-center flex-shrink-0">
            <svg class="w-4 h-4 <?=$deadlineIcon?>" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
          </div>
          <div>
            <p class="text-xs text-gray-400">Deadline</p>
            <p class="text-sm font-semibold text-gray-800"><?=tglIndonesia($order['tgl_deadline'])?></p>
            <?php if (in_array($order['status'], ['pending','proses'])): ?>
            <p class="text-xs <?= $sisa < 0 ? 'text-red-500' : ($sisa <= 3 ? 'text-amber-500' : 'text-gray-400') ?>">
              <?= $sisa === 0 ? 'Hari ini!' : ($sisa < 0 ? abs($sisa).' hari lewat' : $sisa.' hari lagi') ?>
            </p>
            <?php endif; ?>
          </div>
        </div>
        <?php if ($order['tgl_selesai']): ?>
        <div class="flex items-center gap-3">
          <div class="w-8 h-8 bg-emerald-100 rounded-full flex items-center justify-center flex-shrink-0">
            <svg class="w-4 h-4 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
          </div>
          <div>
            <p class="text-xs text-gray-400">Selesai</p>
            <p class="text-sm font-semibold text-gray-800"><?=tglIndonesia($order['tgl_selesai'])?></p>
          </div>
        </div>
        <?php endif; ?>
      </div>
    </div>

    <!-- Ringkasan Ukuran (sidebar) -->
    <?php if (!empty($sizeList)): ?>
    <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-5">
      <h3 class="font-bold text-gray-700 text-sm mb-3">Ringkasan Ukuran</h3>
      <div class="flex flex-wrap gap-2">
        <?php foreach ($sizeList as $row):
          $s   = (int)($row['surcharge'] ?? 0);
          $chip = ['red'=>'bg-red-100 text-red-700 border-red-200','orange'=>'bg-orange-100 text-orange-700 border-orange-200','amber'=>'bg-amber-100 text-amber-700 border-amber-200'][surTier($s)] ?? 'bg-gray-100 text-gray-700 border-gray-200';
        ?>
        <div class="flex items-center gap-1.5 border <?=$chip?> rounded-lg px-2.5 py-1.5 text-xs font-semibold">
          <span><?=e($row['size'])?></span>
          <span class="text-gray-400 font-normal">×</span>
          <span><?=(int)$row['qty']?></span>
        </div>
        <?php endforeach; ?>
      </div>
      <?php if ($totalSurcharge > 0): ?>
      <p class="text-xs text-orange-600 mt-3 font-semibold border-t border-gray-100 pt-2">
        Total surcharge: Rp <?=number_format($totalSurcharge, 0, ',', '.')?>
      </p>
      <?php endif; ?>
    </div>
    <?php endif; ?>

    <!-- Meta -->
    <div class="bg-gray-50 rounded-2xl border border-gray-100 p-4">
      <p class="text-xs text-gray-400 mb-1">Dibuat: <?=tglIndonesia(substr($order['created_at'],0,10))?></p>
      <p class="text-xs text-gray-400">Update: <?=tglIndonesia(substr($order['updated_at'],0,10))?></p>
    </div>
  </div>
</div>

<script>
function switchFinTab(tab) {
  // Sembunyikan semua panel
  document.getElementById('panel-reseller').classList.add('hidden');
  document.getElementById('panel-internal').classList.add('hidden');

  // Reset semua tab button
  document.getElementById('tab-reseller').className =
    'fin-tab flex-1 py-2 px-3 rounded-lg text-xs font-semibold transition-all duration-200 text-gray-500 hover:text-gray-700';
  document.getElementById('tab-internal').className =
    'fin-tab flex-1 py-2 px-3 rounded-lg text-xs font-semibold transition-all duration-200 text-gray-500 hover:text-gray-700';

  // Aktifkan tab & panel yang dipilih
  document.getElementById('panel-' + tab).classList.remove('hidden');

  const activeColor = tab === 'reseller' ? 'text-indigo-700' : 'text-blue-700';
  document.getElementById('tab-' + tab).className =
    'fin-tab flex-1 py-2 px-3 rounded-lg text-xs font-semibold transition-all duration-200 bg-white shadow-sm ' + activeColor;
}
</script>

<?php
$content = ob_get_clean();
require_once __DIR__ . '/../../includes/header.php';
echo $content;
require_once __DIR__ . '/../../includes/footer.php';
?>