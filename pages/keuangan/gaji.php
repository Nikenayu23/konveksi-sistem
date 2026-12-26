<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);
// pages/keuangan/gaji.php — Manajemen Gaji
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
requireLogin();
requireAdmin();

$pdo = getDB();

// ── Filter Periode ───────────────────────────────────────────
$bulan = (int)($_GET['bulan'] ?? date('n'));
$tahun = (int)($_GET['tahun'] ?? date('Y'));

$namaBulanList = ['','Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];

// ── Ambil order BELUM dibayar (tampil di halaman utama) ──
$stmtPending = $pdo->prepare("
    SELECT
        o.id, o.kode_order, o.nama_produk, o.qty, o.profit, o.tgl_selesai,
        go2.id               AS gaji_order_id,
        go2.penerima_70_nama,
        go2.penerima_30_nama,
        go2.total_beban,
        go2.pembagian,
        go2.status           AS status_gaji,
        go2.tgl_dibayar
    FROM orders o
    LEFT JOIN gaji_order go2 ON go2.order_id = o.id
    WHERE o.payment_status = 'lunas'
      AND (go2.status IS NULL OR go2.status != 'dibayar')
      AND MONTH(COALESCE(o.tgl_selesai, o.updated_at)) = ?
      AND YEAR(COALESCE(o.tgl_selesai, o.updated_at))  = ?
    ORDER BY o.tgl_selesai DESC
");
$stmtPending->execute([$bulan, $tahun]);
$orderPending = $stmtPending->fetchAll();

$stmtRiwayat = $pdo->prepare("
    SELECT
        o.id, o.kode_order, o.nama_produk, o.qty, o.profit, o.tgl_selesai,
        go2.id               AS gaji_order_id,
        go2.penerima_70_nama,
        go2.penerima_30_nama,
        go2.total_beban,
        go2.pembagian,
        go2.status           AS status_gaji,
        go2.tgl_dibayar
    FROM orders o
    JOIN gaji_order go2 ON go2.order_id = o.id
    WHERE o.payment_status = 'lunas'
      AND go2.status = 'dibayar'
      AND MONTH(COALESCE(o.tgl_selesai, o.updated_at)) = ?
      AND YEAR(COALESCE(o.tgl_selesai, o.updated_at))  = ?
    ORDER BY go2.tgl_dibayar DESC
");
$stmtRiwayat->execute([$bulan, $tahun]);
$orderRiwayat = $stmtRiwayat->fetchAll();

// Gabungkan untuk keperluan beban & summary
$orderLunas = array_merge($orderPending, $orderRiwayat);

// ── Ambil beban per gaji_order ────────────────────────────────
$listBebanPerOrder = [];
$gajiOrderIds = array_filter(array_column($orderLunas, 'gaji_order_id'));
if (!empty($gajiOrderIds)) {
    $inPlaceholder = implode(',', array_fill(0, count($gajiOrderIds), '?'));
    $stmtBeban = $pdo->prepare("
        SELECT * FROM gaji_order_beban
        WHERE gaji_order_id IN ($inPlaceholder)
        ORDER BY created_at ASC
    ");
    $stmtBeban->execute(array_values($gajiOrderIds));
    foreach ($stmtBeban->fetchAll() as $b) {
        $listBebanPerOrder[$b['gaji_order_id']][] = $b;
    }
}

// ── Hitung ringkasan bulan ────────────────────────────────────
$totalProfitKotor  = 0;
$totalSudahDibayar = 0;
$totalBelumDibayar = 0;

foreach ($orderLunas as $o) {
    $kas10  = (float)$o['profit'] * 0.10;
    $beban  = (float)($o['total_beban'] ?? 0);
    $bersih = (float)$o['profit'] - $kas10 - $beban;
    $totalProfitKotor += (float)$o['profit'];
    if ($o['status_gaji'] === 'dibayar') {
        $totalSudahDibayar += $bersih;
    } else {
        $totalBelumDibayar += $bersih;
    }
}

$csrfToken      = csrfToken();
$pageTitle      = 'Manajemen Gaji';
$pageBreadcrumb = 'Rekap & pembagian profit per order';
ob_start();
?>

<div id="main-content-area">

<style>
.badge-dibayar { background:#dcfce7; color:#15803d; }
.badge-draft   { background:#fef9c3; color:#a16207; }
.profit-card {
    background: linear-gradient(135deg, #1e3a8a 0%, #1d4ed8 50%, #2563eb 100%);
    position: relative; overflow: hidden;
}
.profit-card::before {
    content:''; position:absolute; top:-50%; right:-20%;
    width:200px; height:200px; background:rgba(255,255,255,0.06); border-radius:50%;
}

/* ── Notifikasi Center ───────────────────────────────────── */
#notif-overlay {
    position: fixed;
    inset: 0;
    z-index: 9999;
    display: flex;
    align-items: center;
    justify-content: center;
    pointer-events: none;
    background: rgba(0,0,0,0);
    transition: background 0.25s ease;
}
#notif-overlay.notif-active {
    pointer-events: all;
    background: rgba(0,0,0,0.3);
    backdrop-filter: blur(3px);
}
.notif-item {
    position: relative;
    display: flex;
    flex-direction: column;
    align-items: center;
    text-align: center;
    background: #fff;
    border-radius: 28px;
    padding: 40px 44px 36px;
    min-width: 290px;
    max-width: 350px;
    box-shadow: 0 32px 80px rgba(0,0,0,0.18), 0 4px 20px rgba(0,0,0,0.08);
    overflow: hidden;
    transform: scale(0.82) translateY(24px);
    opacity: 0;
    transition: transform 0.38s cubic-bezier(0.34, 1.56, 0.64, 1), opacity 0.28s ease;
}
.notif-item.notif-show { transform: scale(1) translateY(0); opacity: 1; }
.notif-item.notif-hide {
    transform: scale(0.88) translateY(-14px);
    opacity: 0;
    transition: transform 0.22s ease-in, opacity 0.18s ease-in;
}
.notif-icon {
    width: 72px; height: 72px;
    border-radius: 50%;
    background: #dcfce7;
    display: flex; align-items: center; justify-content: center;
    font-size: 32px; line-height: 1;
    margin-bottom: 20px;
}
.notif-item.notif-error .notif-icon { background: #fee2e2; }
.notif-title {
    font-size: 16px; font-weight: 800;
    color: #111827; line-height: 1.3;
    margin-bottom: 8px;
}
.notif-msg {
    font-size: 13px; color: #6b7280; line-height: 1.55;
}

/* ── Modal Konfirmasi Hapus ────────────────────────────────── */
#modal-confirm-delete {
    position: fixed;
    inset: 0;
    z-index: 9998;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 1rem;
    background: rgba(0,0,0,0);
    pointer-events: none;
    transition: background 0.3s ease;
}
#modal-confirm-delete.confirm-active {
    background: rgba(0,0,0,0.5);
    pointer-events: all;
}
.confirm-dialog {
    background: white;
    border-radius: 1.5rem;
    box-shadow: 0 20px 60px rgba(0,0,0,0.2);
    padding: 2rem;
    max-width: 400px;
    width: 100%;
    transform: scale(0.85) translateY(40px);
    opacity: 0;
    transition: transform 0.3s cubic-bezier(0.34, 1.56, 0.64, 1), opacity 0.25s ease;
}
#modal-confirm-delete.confirm-active .confirm-dialog {
    transform: scale(1) translateY(0);
    opacity: 1;
}
.confirm-title {
    font-size: 1.125rem;
    font-weight: 700;
    color: #111827;
    margin-bottom: 0.75rem;
}
.confirm-msg {
    font-size: 0.875rem;
    color: #6b7280;
    line-height: 1.6;
    margin-bottom: 1.5rem;
}
.confirm-buttons {
    display: flex;
    gap: 0.75rem;
}
.confirm-btn {
    flex: 1;
    padding: 0.625rem 1rem;
    border-radius: 0.75rem;
    font-size: 0.875rem;
    font-weight: 600;
    border: none;
    cursor: pointer;
    transition: all 0.2s ease;
}
.confirm-btn-cancel {
    background: #f3f4f6;
    color: #374151;
    border: 1px solid #d1d5db;
}
.confirm-btn-cancel:hover {
    background: #e5e7eb;
}
.confirm-btn-delete {
    background: #ef4444;
    color: white;
}
.confirm-btn-delete:hover {
    background: #dc2626;
}
.confirm-btn-delete:active {
    background: #b91c1c;
}
</style>

<!-- Overlay notifikasi tengah -->
<div id="notif-overlay"></div>

<!-- Modal Konfirmasi Hapus Beban -->
<div id="modal-confirm-delete" class="confirm-active-hidden">
    <div class="confirm-dialog">
        <div class="confirm-title">Hapus Beban?</div>
        <div class="confirm-msg">Anda yakin ingin menghapus beban ini? Tindakan ini tidak dapat dibatalkan.</div>
        <div class="confirm-buttons">
            <button class="confirm-btn confirm-btn-cancel" onclick="batalkanHapusBeban()">Batal</button>
            <button class="confirm-btn confirm-btn-delete" onclick="konfirmasiHapusBeban()">Hapus</button>
        </div>
    </div>
</div>

<!-- ── Filter Periode (auto-submit) ──────────────────────── -->
<form method="GET" id="form-filter" class="flex flex-wrap gap-2 items-end mb-6">
    <div>
        <label class="block text-xs font-semibold text-gray-500 mb-1">Bulan</label>
        <select name="bulan" onchange="document.getElementById('form-filter').submit()"
                class="text-sm border border-gray-200 rounded-xl px-3 py-2 bg-white focus:outline-none focus:ring-2 focus:ring-blue-500 cursor-pointer">
            <?php for ($i = 1; $i <= 12; $i++): ?>
            <option value="<?= $i ?>" <?= $i === $bulan ? 'selected' : '' ?>><?= $namaBulanList[$i] ?></option>
            <?php endfor; ?>
        </select>
    </div>
    <div>
        <label class="block text-xs font-semibold text-gray-500 mb-1">Tahun</label>
        <select name="tahun" onchange="document.getElementById('form-filter').submit()"
                class="text-sm border border-gray-200 rounded-xl px-3 py-2 bg-white focus:outline-none focus:ring-2 focus:ring-blue-500 cursor-pointer">
            <?php for ($y = date('Y'); $y >= date('Y') - 3; $y--): ?>
            <option value="<?= $y ?>" <?= $y === $tahun ? 'selected' : '' ?>><?= $y ?></option>
            <?php endfor; ?>
        </select>
    </div>
</form>

<!-- ── Summary Cards ──────────────────────────────────────── -->
<div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-6">
    <div class="profit-card rounded-2xl p-5 text-white shadow-sm">
        <p class="text-xs font-semibold text-blue-200 mb-3 relative z-10">Total Order Lunas</p>
        <p class="text-2xl font-extrabold relative z-10"><?= count($orderLunas) ?> Order</p>
        <p class="text-xs text-blue-200 mt-1 relative z-10"><?= $namaBulanList[$bulan] . ' ' . $tahun ?></p>
    </div>
    <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-5">
        <p class="text-xs font-semibold text-gray-500 mb-3">Sudah Dibayar</p>
        <p class="text-xl font-extrabold text-emerald-600"><?= rupiah($totalSudahDibayar) ?></p>
        <p class="text-xs text-gray-400 mt-1">Total profit bersih terbayar</p>
    </div>
    <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-5">
        <p class="text-xs font-semibold text-gray-500 mb-3">Belum Dibayar</p>
        <p class="text-xl font-extrabold text-amber-600"><?= rupiah($totalBelumDibayar) ?></p>
        <p class="text-xs text-gray-400 mt-1">Total profit bersih pending</p>
    </div>
</div>

<!-- ── List Order ─────────────────────────────────────────── -->
<!-- ── Order Menunggu Pembayaran ──────────────────────── -->
<?php if (empty($orderPending)): ?>
<div class="bg-white rounded-2xl border border-gray-100 shadow-sm py-12 text-center mb-6">
    <p class="text-3xl mb-3">🎉</p>
    <p class="text-gray-500 text-sm font-semibold">Semua gaji sudah dibayar!</p>
    <p class="text-gray-400 text-xs mt-1"><?= $namaBulanList[$bulan] . ' ' . $tahun ?></p>
</div>

<?php else: ?>
<div class="flex items-center gap-2 mb-3">
    <span class="text-sm font-bold text-gray-700">Menunggu Pembayaran</span>
    <span class="bg-amber-100 text-amber-700 text-xs font-bold px-2 py-0.5 rounded-full"><?= count($orderPending) ?></span>
</div>
<div class="space-y-4 mb-8">
<?php foreach ($orderPending as $o):
    $bebanList    = isset($o['gaji_order_id']) ? ($listBebanPerOrder[$o['gaji_order_id']] ?? []) : [];
    $totalBeban   = array_sum(array_column($bebanList, 'jumlah'));
    $kas10        = (float)$o['profit'] * 0.10;
    $profitBersih = (float)$o['profit'] - $kas10 - $totalBeban;
    $pembagian    = $o['pembagian'] ?? '70_30';
    if ($pembagian === '50_50') {
        $pct1 = 50; $pct2 = 50;
        $bagian1 = $profitBersih * 0.50;
        $bagian2 = $profitBersih * 0.50;
    } else {
        $pct1 = 70; $pct2 = 30;
        $bagian1 = $profitBersih * 0.70;
        $bagian2 = $profitBersih * 0.30;
    }
    $nama1 = $o['penerima_70_nama'] ?? '';
    $nama2 = $o['penerima_30_nama'] ?? '';
?>
<div class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden">
    <div class="flex items-center justify-between px-5 py-4 border-b border-gray-50">
        <div>
            <div class="flex items-center gap-2 flex-wrap">
                <a href="<?= BASE_URL ?>/orders/detail?id=<?= $o['id'] ?>"
                   class="font-bold text-blue-600 hover:underline text-sm"><?= e($o['kode_order']) ?></a>
                <span class="inline-block text-xs font-semibold px-2.5 py-0.5 rounded-full badge-draft">⏳ Belum Dibayar</span>
            </div>
            <p class="text-xs text-gray-400 mt-0.5">
                <?= e($o['nama_produk']) ?> · <?= $o['qty'] ?> pcs
                <?php if ($o['tgl_selesai']): ?> · Selesai <?= tglIndonesia($o['tgl_selesai']) ?><?php endif; ?>
            </p>
        </div>
        <button onclick="bukaModalGaji(<?= $o['id'] ?>, '<?= e($o['kode_order']) ?>', <?= (float)$o['profit'] ?>, <?= $totalBeban ?>, '<?= e($nama1) ?>', '<?= e($nama2) ?>', '<?= $pembagian ?>')"
                class="inline-flex items-center gap-1.5 bg-blue-700 hover:bg-blue-800 text-white px-3 py-2 rounded-xl text-xs font-semibold transition whitespace-nowrap">
            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"/>
            </svg>
            Bayar Gaji
        </button>
    </div>
    <div class="px-5 py-4 grid grid-cols-2 sm:grid-cols-4 gap-4 border-b border-gray-50">
        <div>
            <p class="text-xs text-gray-400 mb-1">Profit Kotor</p>
            <p class="font-bold text-gray-800"><?= rupiah((float)$o['profit']) ?></p>
        </div>
        <div>
            <p class="text-xs text-amber-500 mb-1">− Kas 10%</p>
            <p class="font-bold text-amber-600"><?= rupiah($kas10) ?></p>
        </div>
        <div>
            <p class="text-xs text-red-400 mb-1">− Beban</p>
            <p class="font-bold text-red-600"><?= $totalBeban > 0 ? rupiah($totalBeban) : '<span class="text-gray-300 font-normal text-xs">Tidak ada</span>' ?></p>
        </div>
        <div class="bg-emerald-50 rounded-xl px-3 py-2">
            <p class="text-xs text-emerald-500 mb-1">Profit Bersih</p>
            <p class="font-extrabold text-emerald-700"><?= rupiah($profitBersih) ?></p>
        </div>
    </div>
    <div class="px-5 py-4 grid grid-cols-2 gap-4 border-b border-gray-50">
        <div class="flex items-center gap-3">
            <div class="w-9 h-9 <?= $pct1===70 ? 'bg-blue-100' : 'bg-violet-100' ?> rounded-xl flex items-center justify-center flex-shrink-0">
                <span class="<?= $pct1===70 ? 'text-blue-700' : 'text-violet-700' ?> font-extrabold text-xs"><?= $pct1 ?>%</span>
            </div>
            <div>
                <p class="text-xs text-gray-400"><?= $nama1 ?: '<span class="italic text-gray-300">Belum diatur</span>' ?></p>
                <p class="font-bold <?= $pct1===70 ? 'text-blue-700' : 'text-violet-700' ?>"><?= rupiah($bagian1) ?></p>
            </div>
        </div>
        <div class="flex items-center gap-3">
            <div class="w-9 h-9 <?= $pct2===30 ? 'bg-sky-100' : 'bg-violet-100' ?> rounded-xl flex items-center justify-center flex-shrink-0">
                <span class="<?= $pct2===30 ? 'text-sky-700' : 'text-violet-700' ?> font-extrabold text-xs"><?= $pct2 ?>%</span>
            </div>
            <div>
                <p class="text-xs text-gray-400"><?= $nama2 ?: '<span class="italic text-gray-300">Belum diatur</span>' ?></p>
                <p class="font-bold <?= $pct2===30 ? 'text-sky-700' : 'text-violet-700' ?>"><?= rupiah($bagian2) ?></p>
            </div>
        </div>
    </div>
    <div class="px-5 py-3 flex items-center justify-between gap-3 flex-wrap">
        <div class="flex items-center gap-2 flex-wrap">
            <span class="text-xs text-gray-400 font-semibold">Beban:</span>
            <?php if (empty($bebanList)): ?>
                <span class="text-xs text-gray-300 italic">Tidak ada beban</span>
            <?php else: ?>
                <?php foreach ($bebanList as $b): ?>
                <span class="inline-flex items-center gap-1 bg-red-50 text-red-600 text-xs font-semibold px-2 py-0.5 rounded-full">
                    <?= e($b['nama_beban']) ?> · <?= rupiah((float)$b['jumlah']) ?>
                    <button onclick="bukaConfirmHapusBeban(<?= $b['id'] ?>, <?= $o['id'] ?>)" class="ml-0.5 hover:text-red-800 leading-none" title="Hapus">✕</button>
                </span>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
        <button onclick="bukaModalBeban(<?= $o['id'] ?>, '<?= e($o['kode_order']) ?>')"
                class="inline-flex items-center gap-1 text-xs text-gray-500 hover:text-gray-800 border border-gray-200 hover:border-gray-300 px-2.5 py-1.5 rounded-lg transition whitespace-nowrap">
            <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
            </svg>
            Tambah Beban
        </button>
    </div>
</div>
<?php endforeach; ?>
</div>
<?php endif; ?>

<!-- ── Riwayat Gaji (sudah dibayar) ─────────────────────── -->
<?php if (!empty($orderRiwayat)): ?>
<div class="mt-2">
    <button onclick="toggleRiwayat()" id="btn-toggle-riwayat"
            class="flex items-center gap-2 text-sm font-bold text-gray-600 hover:text-gray-800 mb-3 transition">
        <span id="riwayat-chevron" class="transition-transform duration-200">▶</span>
        Riwayat Gaji Terbayar
        <span class="bg-emerald-100 text-emerald-700 text-xs font-bold px-2 py-0.5 rounded-full"><?= count($orderRiwayat) ?></span>
    </button>
    <div id="riwayat-list" class="hidden space-y-3">
    <?php foreach ($orderRiwayat as $o):
        $kas10        = (float)$o['profit'] * 0.10;
        $bebanList    = isset($o['gaji_order_id']) ? ($listBebanPerOrder[$o['gaji_order_id']] ?? []) : [];
        $totalBeban   = array_sum(array_column($bebanList, 'jumlah'));
        $profitBersih = (float)$o['profit'] - $kas10 - $totalBeban;
        $pembagian    = $o['pembagian'] ?? '70_30';
        if ($pembagian === '50_50') {
            $pct1 = 50; $pct2 = 50;
            $bagian1 = $profitBersih * 0.50;
            $bagian2 = $profitBersih * 0.50;
        } else {
            $pct1 = 70; $pct2 = 30;
            $bagian1 = $profitBersih * 0.70;
            $bagian2 = $profitBersih * 0.30;
        }
        $nama1 = $o['penerima_70_nama'] ?? '';
        $nama2 = $o['penerima_30_nama'] ?? '';
    ?>
    <div class="bg-white rounded-2xl border border-emerald-100 shadow-sm overflow-hidden opacity-80">
        <div class="flex items-center justify-between px-5 py-3 border-b border-gray-50">
            <div>
                <div class="flex items-center gap-2 flex-wrap">
                    <a href="<?= BASE_URL ?>/orders/detail?id=<?= $o['id'] ?>"
                       class="font-bold text-blue-600 hover:underline text-sm"><?= e($o['kode_order']) ?></a>
                    <span class="inline-block text-xs font-semibold px-2.5 py-0.5 rounded-full badge-dibayar">✓ Dibayar</span>
                    <?php if ($o['tgl_dibayar']): ?>
                    <span class="text-xs text-gray-400"><?= tglIndonesia($o['tgl_dibayar']) ?></span>
                    <?php endif; ?>
                </div>
                <p class="text-xs text-gray-400 mt-0.5"><?= e($o['nama_produk']) ?> · <?= $o['qty'] ?> pcs</p>
            </div>
            <button onclick="bukaModalGaji(<?= $o['id'] ?>, '<?= e($o['kode_order']) ?>', <?= (float)$o['profit'] ?>, <?= $totalBeban ?>, '<?= e($nama1) ?>', '<?= e($nama2) ?>', '<?= $pembagian ?>')"
                    class="inline-flex items-center gap-1.5 border border-gray-200 text-gray-500 hover:bg-gray-50 px-3 py-1.5 rounded-xl text-xs font-semibold transition whitespace-nowrap">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                </svg>
                Edit
            </button>
        </div>
        <div class="px-5 py-3 grid grid-cols-2 sm:grid-cols-4 gap-3">
            <div>
                <p class="text-xs text-gray-400 mb-0.5">Profit Bersih</p>
                <p class="font-bold text-emerald-700 text-sm"><?= rupiah($profitBersih) ?></p>
            </div>
            <div>
                <p class="text-xs text-gray-400 mb-0.5">Pembagian</p>
                <p class="font-bold text-gray-700 text-sm"><?= $pct1 ?>/<?= $pct2 ?></p>
            </div>
            <div>
                <p class="text-xs text-gray-400 mb-0.5"><?= $pct1 ?>% · <?= $nama1 ?: '—' ?></p>
                <p class="font-bold text-blue-700 text-sm"><?= rupiah($bagian1) ?></p>
            </div>
            <div>
                <p class="text-xs text-gray-400 mb-0.5"><?= $pct2 ?>% · <?= $nama2 ?: '—' ?></p>
                <p class="font-bold text-sky-700 text-sm"><?= rupiah($bagian2) ?></p>
            </div>
        </div>
    </div>
    <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>

<!-- ════════════════════════════════════════════════════════ -->
<!-- Modal: Bayar / Edit Gaji Per Order                      -->
<!-- ════════════════════════════════════════════════════════ -->
<div id="modal-gaji" class="fixed inset-0 bg-black bg-opacity-50 z-50 hidden items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-xl max-w-sm w-full p-6">
        <div class="flex items-center justify-between mb-4">
            <div>
                <h3 class="font-bold text-gray-800 text-lg">Bayar Gaji</h3>
                <p id="modal-gaji-kode" class="text-xs text-gray-400"></p>
            </div>
            <button onclick="tutupModalGaji()" class="text-gray-400 hover:text-gray-600">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                </svg>
            </button>
        </div>
        <div id="modal-gaji-info" class="bg-gray-50 rounded-xl p-3 mb-4 text-xs text-gray-500 space-y-1.5"></div>

        <!-- Pilihan Pembagian -->
        <div class="mb-4">
            <label class="block text-xs font-semibold text-gray-600 mb-2">Skema Pembagian</label>
            <div class="grid grid-cols-2 gap-2">
                <label id="lbl-7030" class="flex items-center gap-2 border-2 border-blue-500 bg-blue-50 rounded-xl px-3 py-2.5 cursor-pointer transition">
                    <input type="radio" name="pembagian" value="70_30" checked onchange="updatePembagian()" class="accent-blue-600">
                    <div>
                        <p class="text-xs font-bold text-blue-700">70% / 30%</p>
                        <p class="text-xs text-gray-400">Pemilik / Karyawan</p>
                    </div>
                </label>
                <label id="lbl-5050" class="flex items-center gap-2 border-2 border-gray-200 bg-white rounded-xl px-3 py-2.5 cursor-pointer transition">
                    <input type="radio" name="pembagian" value="50_50" onchange="updatePembagian()" class="accent-violet-600">
                    <div>
                        <p class="text-xs font-bold text-violet-700">50% / 50%</p>
                        <p class="text-xs text-gray-400">Bagi Rata</p>
                    </div>
                </label>
            </div>
        </div>

        <div class="space-y-3">
            <div>
                <label class="block text-xs font-semibold text-gray-600 mb-1">
                    Nama Penerima <span id="lbl-pct1" class="text-blue-600">70%</span> <span class="text-red-500">*</span>
                </label>
                <input type="text" id="inp-nama70" placeholder="Contoh: Heri / Pemilik"
                       class="w-full text-sm border border-gray-200 rounded-xl px-3 py-2.5 focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-600 mb-1">
                    Nama Penerima <span id="lbl-pct2" class="text-sky-600">30%</span> <span class="text-red-500">*</span>
                </label>
                <input type="text" id="inp-nama30" placeholder="Contoh: Rahmat / Karyawan"
                       class="w-full text-sm border border-gray-200 rounded-xl px-3 py-2.5 focus:outline-none focus:ring-2 focus:ring-sky-500">
            </div>
            <div class="flex items-center gap-2 pt-1">
                <input type="checkbox" id="inp-mark-dibayar" class="w-4 h-4 rounded accent-emerald-600">
                <label for="inp-mark-dibayar" class="text-xs text-gray-600">Tandai sebagai <strong>sudah dibayar</strong> sekarang</label>
            </div>
        </div>
        <div class="flex gap-3 mt-5">
            <button onclick="tutupModalGaji()"
                    class="flex-1 py-2.5 border border-gray-200 rounded-xl text-sm font-semibold text-gray-600 hover:bg-gray-50 transition">Batal</button>
            <button onclick="simpanGaji()"
                    class="flex-1 py-2.5 bg-blue-700 text-white rounded-xl text-sm font-semibold hover:bg-blue-800 transition">Simpan</button>
        </div>
    </div>
</div>

<!-- ════════════════════════════════════════════════════════ -->
<!-- Modal: Tambah Beban Per Order                           -->
<!-- ════════════════════════════════════════════════════════ -->
<div id="modal-beban" class="fixed inset-0 bg-black bg-opacity-50 z-50 hidden items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-xl max-w-sm w-full p-6">
        <div class="flex items-center justify-between mb-5">
            <div>
                <h3 class="font-bold text-gray-800 text-lg">Tambah Beban</h3>
                <p id="modal-beban-kode" class="text-xs text-gray-400"></p>
            </div>
            <button onclick="tutupModalBeban()" class="text-gray-400 hover:text-gray-600">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                </svg>
            </button>
        </div>
        <div class="space-y-4">
            <div>
                <label class="block text-xs font-semibold text-gray-600 mb-1">Nama Beban <span class="text-red-500">*</span></label>
                <input type="text" id="inp-beban-nama" placeholder="Contoh: Ongkir, Bahan Tambahan..."
                       class="w-full text-sm border border-gray-200 rounded-xl px-3 py-2.5 focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-600 mb-1">Jumlah (Rp) <span class="text-red-500">*</span></label>
                <input type="text" id="inp-beban-jumlah" placeholder="Contoh: 50000" oninput="formatRibuan(this)"
                       class="w-full text-sm border border-gray-200 rounded-xl px-3 py-2.5 focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-600 mb-1">Keterangan</label>
                <textarea id="inp-beban-ket" rows="2" placeholder="Opsional..."
                          class="w-full text-sm border border-gray-200 rounded-xl px-3 py-2.5 resize-none focus:outline-none focus:ring-2 focus:ring-blue-500"></textarea>
            </div>
        </div>
        <div class="flex gap-3 mt-5">
            <button onclick="tutupModalBeban()"
                    class="flex-1 py-2.5 border border-gray-200 rounded-xl text-sm font-semibold text-gray-600 hover:bg-gray-50 transition">Batal</button>
            <button onclick="simpanBeban()"
                    class="flex-1 py-2.5 bg-gray-800 text-white rounded-xl text-sm font-semibold hover:bg-gray-900 transition">Simpan</button>
        </div>
    </div>
</div>

<script>
var _activeOrderId  = null;
var _activeProfitKotor = 0;
var _activeBeban    = 0;
var _pendingDeleteBebanId = null;
var _pendingDeleteOrderId = null;

function rupiah(n) {
    return 'Rp ' + Math.round(n).toLocaleString('id-ID');
}
function formatRibuan(el) {
    var raw = el.value.replace(/\D/g, '');
    el.value = raw ? parseInt(raw).toLocaleString('id-ID') : '';
}

// ── Toggle Riwayat ────────────────────────────────────────
function toggleRiwayat() {
    var list     = document.getElementById('riwayat-list');
    var chevron  = document.getElementById('riwayat-chevron');
    var isHidden = list.classList.contains('hidden');
    list.classList.toggle('hidden', !isHidden);
    chevron.style.transform = isHidden ? 'rotate(90deg)' : 'rotate(0deg)';
}

// ── Silent Refresh ────────────────────────────────────────
function silentRefresh() {
    var url = window.location.href;
    fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
        .then(function(r) { return r.text(); })
        .then(function(html) {
            var parser  = new DOMParser();
            var doc     = parser.parseFromString(html, 'text/html');
            var newMain = doc.getElementById('main-content-area');
            var oldMain = document.getElementById('main-content-area');
            if (newMain && oldMain) {
                var scrollY = window.scrollY;
                oldMain.innerHTML = newMain.innerHTML;
                window.scrollTo(0, scrollY);
            }
        })
        .catch(function() {});
}

// ── Notifikasi Center ─────────────────────────────────────
var _notifTimer = null;
var _notifItem  = null;

function showNotif(icon, title, msg, isError) {
    var overlay = document.getElementById('notif-overlay');
    if (_notifItem) { clearTimeout(_notifTimer); overlay.innerHTML = ''; _notifItem = null; }
    var item = document.createElement('div');
    item.className = 'notif-item' + (isError ? ' notif-error' : '');
    item.innerHTML =
        '<div class="notif-icon">' + icon + '</div>' +
        '<div class="notif-title">' + title + '</div>' +
        (msg ? '<div class="notif-msg">' + msg + '</div>' : '');
    overlay.appendChild(item);
    overlay.classList.add('notif-active');
    _notifItem = item;
    requestAnimationFrame(function() {
        requestAnimationFrame(function() { item.classList.add('notif-show'); });
    });
    _notifTimer = setTimeout(function() { tutupNotif(); }, 500);
}
function tutupNotif() {
    var overlay = document.getElementById('notif-overlay');
    if (!_notifItem || _notifItem._closing) return;
    _notifItem._closing = true;
    _notifItem.classList.remove('notif-show');
    _notifItem.classList.add('notif-hide');
    overlay.classList.remove('notif-active');
    setTimeout(function() { overlay.innerHTML = ''; _notifItem = null; }, 280);
}
function notifOk(title, msg, icon)  { showNotif(icon || '✅', title, msg || '', false); }
function notifErr(title, msg)       { showNotif('❌', title, msg || '', true); }

// ── Update label & preview modal saat pembagian berubah ──
function updatePembagian() {
    var val   = document.querySelector('input[name="pembagian"]:checked').value;
    var is5050 = val === '50_50';

    // Update border pilihan
    document.getElementById('lbl-7030').className = 'flex items-center gap-2 border-2 rounded-xl px-3 py-2.5 cursor-pointer transition ' +
        (!is5050 ? 'border-blue-500 bg-blue-50' : 'border-gray-200 bg-white');
    document.getElementById('lbl-5050').className = 'flex items-center gap-2 border-2 rounded-xl px-3 py-2.5 cursor-pointer transition ' +
        (is5050  ? 'border-violet-500 bg-violet-50' : 'border-gray-200 bg-white');

    // Update label persen di input
    var lbl1 = document.getElementById('lbl-pct1');
    var lbl2 = document.getElementById('lbl-pct2');
    if (is5050) {
        lbl1.textContent = '50%'; lbl1.className = 'text-violet-600';
        lbl2.textContent = '50%'; lbl2.className = 'text-violet-600';
    } else {
        lbl1.textContent = '70%'; lbl1.className = 'text-blue-600';
        lbl2.textContent = '30%'; lbl2.className = 'text-sky-600';
    }

    // Refresh preview info
    refreshModalInfo();
}

function refreshModalInfo() {
    var val   = document.querySelector('input[name="pembagian"]:checked').value;
    var is5050 = val === '50_50';
    var kas10  = _activeProfitKotor * 0.10;
    var bersih = _activeProfitKotor - kas10 - _activeBeban;
    var b1     = bersih * (is5050 ? 0.50 : 0.70);
    var b2     = bersih * (is5050 ? 0.50 : 0.30);
    var pct1   = is5050 ? 50 : 70;
    var pct2   = is5050 ? 50 : 30;

    document.getElementById('modal-gaji-info').innerHTML =
        '<div class="flex justify-between"><span>Profit Kotor</span><span class="font-bold text-gray-700">'   + rupiah(_activeProfitKotor) + '</span></div>' +
        '<div class="flex justify-between text-amber-600"><span>− Kas 10%</span><span class="font-bold">'     + rupiah(kas10) + '</span></div>' +
        (_activeBeban > 0 ? '<div class="flex justify-between text-red-500"><span>− Beban</span><span class="font-bold">' + rupiah(_activeBeban) + '</span></div>' : '') +
        '<div class="flex justify-between border-t border-gray-200 pt-1.5 mt-1"><span class="font-semibold text-gray-700">Profit Bersih</span><span class="font-extrabold text-emerald-700">' + rupiah(bersih) + '</span></div>' +
        '<div class="flex justify-between ' + (is5050 ? 'text-violet-600' : 'text-blue-600') + '"><span>' + pct1 + '% →</span><span class="font-bold">' + rupiah(b1) + '</span></div>' +
        '<div class="flex justify-between ' + (is5050 ? 'text-violet-600' : 'text-sky-600') + '"><span>' + pct2 + '% →</span><span class="font-bold">' + rupiah(b2) + '</span></div>';
}

// ── Modal Gaji ────────────────────────────────────────────
function bukaModalGaji(orderId, kode, profit, beban, nama1, nama2, pembagian) {
    _activeOrderId     = orderId;
    _activeProfitKotor = profit;
    _activeBeban       = beban;
    pembagian          = pembagian || '70_30';

    document.getElementById('modal-gaji-kode').textContent = kode;
    document.getElementById('inp-nama70').value = nama1;
    document.getElementById('inp-nama30').value = nama2;
    document.getElementById('inp-mark-dibayar').checked = false;

    // Set radio pembagian
    var radios = document.querySelectorAll('input[name="pembagian"]');
    radios.forEach(function(r) { r.checked = (r.value === pembagian); });
    updatePembagian();

    var m = document.getElementById('modal-gaji');
    m.classList.remove('hidden'); m.style.display = 'flex';
}
function tutupModalGaji() {
    var m = document.getElementById('modal-gaji');
    m.classList.add('hidden'); m.style.display = '';
    _activeOrderId = null;
}
document.getElementById('modal-gaji').addEventListener('click', function(e) {
    if (e.target === this) tutupModalGaji();
});

function simpanGaji() {
    var nama70      = document.getElementById('inp-nama70').value.trim();
    var nama30      = document.getElementById('inp-nama30').value.trim();
    var markDibayar = document.getElementById('inp-mark-dibayar').checked;
    var pembagian   = document.querySelector('input[name="pembagian"]:checked').value;

    if (!nama70 || !nama30) {
        notifErr('Data tidak lengkap', 'Nama penerima wajib diisi.');
        return;
    }
    var fd = new FormData();
    fd.append('action',       'simpan_gaji_order');
    fd.append('csrf_token',   '<?= addslashes($csrfToken) ?>');
    fd.append('order_id',     _activeOrderId);
    fd.append('nama70',       nama70);
    fd.append('nama30',       nama30);
    fd.append('pembagian',    pembagian);
    fd.append('mark_dibayar', markDibayar ? '1' : '0');

    fetch('<?= BASE_URL ?>/api/gaji', { method: 'POST', body: fd })
        .then(function(r) { return r.json(); })
        .then(function(d) {
            tutupModalGaji();
            if (d.ok) {
                notifOk(
                    markDibayar ? 'Gaji Berhasil Dibayar' : 'Data Gaji Disimpan',
                    markDibayar ? 'Pembayaran telah dicatat.' : 'Nama penerima berhasil diperbarui.',
                    markDibayar ? '💸' : '✅'
                );
                setTimeout(function() { silentRefresh(); }, 600);
            } else {
                notifErr('Gagal menyimpan', d.msg);
            }
        })
        .catch(function() { notifErr('Terjadi kesalahan', 'Periksa koneksi.'); });
}

// ── Modal Beban ───────────────────────────────────────────
function bukaModalBeban(orderId, kode) {
    _activeOrderId = orderId;
    document.getElementById('modal-beban-kode').textContent = kode;
    document.getElementById('inp-beban-nama').value   = '';
    document.getElementById('inp-beban-jumlah').value = '';
    document.getElementById('inp-beban-ket').value    = '';
    var m = document.getElementById('modal-beban');
    m.classList.remove('hidden'); m.style.display = 'flex';
}
function tutupModalBeban() {
    var m = document.getElementById('modal-beban');
    m.classList.add('hidden'); m.style.display = '';
    _activeOrderId = null;
}
document.getElementById('modal-beban').addEventListener('click', function(e) {
    if (e.target === this) tutupModalBeban();
});

function simpanBeban() {
    var nama   = document.getElementById('inp-beban-nama').value.trim();
    var raw    = document.getElementById('inp-beban-jumlah').value.replace(/\./g, '').replace(/,/g, '');
    var jumlah = parseFloat(raw);
    var ket    = document.getElementById('inp-beban-ket').value;

    if (!nama)                  { notifErr('Data tidak lengkap', 'Nama beban wajib diisi.'); return; }
    if (!jumlah || jumlah <= 0) { notifErr('Jumlah tidak valid', 'Jumlah harus lebih dari 0.'); return; }

    var fd = new FormData();
    fd.append('action',     'tambah_beban_order');
    fd.append('csrf_token', '<?= addslashes($csrfToken) ?>');
    fd.append('order_id',   _activeOrderId);
    fd.append('nama_beban', nama);
    fd.append('jumlah',     jumlah);
    fd.append('keterangan', ket);

    fetch('<?= BASE_URL ?>/api/gaji', { method: 'POST', body: fd })
        .then(function(r) { return r.json(); })
        .then(function(d) {
            tutupModalBeban();
            if (d.ok) {
                notifOk('Beban Ditambahkan', '', '📋');
                setTimeout(function() { silentRefresh(); }, 600);
            } else {
                notifErr('Gagal menambah beban', d.msg);
            }
        })
        .catch(function() { notifErr('Terjadi kesalahan', ''); });
}

// ── Hapus Beban ───────────────────────────────────────────
function bukaConfirmHapusBeban(bebanId, orderId) {
    _pendingDeleteBebanId = bebanId;
    _pendingDeleteOrderId = orderId;
    document.getElementById('modal-confirm-delete').classList.add('confirm-active');
}
function batalkanHapusBeban() {
    document.getElementById('modal-confirm-delete').classList.remove('confirm-active');
    _pendingDeleteBebanId = null;
    _pendingDeleteOrderId = null;
}
function konfirmasiHapusBeban() {
    document.getElementById('modal-confirm-delete').classList.remove('confirm-active');
    if (!_pendingDeleteBebanId) return;

    var fd = new FormData();
    fd.append('action',     'hapus_beban_order');
    fd.append('csrf_token', '<?= addslashes($csrfToken) ?>');
    fd.append('beban_id',   _pendingDeleteBebanId);
    fd.append('order_id',   _pendingDeleteOrderId);

    fetch('<?= BASE_URL ?>/api/gaji', { method: 'POST', body: fd })
        .then(function(r) { return r.json(); })
        .then(function(d) {
            if (d.ok) {
                notifOk('Beban Dihapus', '', '🗑️');
                setTimeout(function() { silentRefresh(); }, 600);
            } else {
                notifErr('Gagal menghapus', d.msg);
            }
        })
        .catch(function() { notifErr('Terjadi kesalahan', ''); });

    _pendingDeleteBebanId = null;
    _pendingDeleteOrderId = null;
}
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') batalkanHapusBeban();
});
</script>

</div><!-- #main-content-area -->

<?php
$content = ob_get_clean();
require_once __DIR__ . '/../../includes/header.php';
echo $content;
require_once __DIR__ . '/../../includes/footer.php';
