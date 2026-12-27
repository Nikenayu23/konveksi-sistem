<?php
// pages/keuangan/kas.php — Kas Masuk & Keluar
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
requireLogin();
requireAdmin();

$pdo = getDB();

// ── Filter ───────────────────────────────────────────────────
$bulan  = (int)($_GET['bulan'] ?? date('n'));
$tahun  = (int)($_GET['tahun'] ?? date('Y'));
$tipe   = $_GET['tipe'] ?? '';
$page   = max(1, (int)($_GET['page'] ?? 1));
$perPage = 15;
$offset  = ($page - 1) * $perPage;

$where  = ['YEAR(tgl) = ?', 'MONTH(tgl) = ?'];
$params = [$tahun, $bulan];

if ($tipe === 'masuk' || $tipe === 'keluar') {
    $where[]  = 'tipe = ?';
    $params[] = $tipe;
}

$whereSQL = implode(' AND ', $where);

// ── Saldo keseluruhan (semua waktu) ──────────────────────────
$stmtSaldo = $pdo->query("
    SELECT
        COALESCE(SUM(CASE WHEN tipe='masuk'  THEN jumlah ELSE 0 END), 0) as total_masuk,
        COALESCE(SUM(CASE WHEN tipe='keluar' THEN jumlah ELSE 0 END), 0) as total_keluar
    FROM kas
");
$saldo = $stmtSaldo->fetch();
$saldoAkhir = (float)$saldo['total_masuk'] - (float)$saldo['total_keluar'];

// ── Ringkasan bulan ini ──────────────────────────────────────
$stmtBulan = $pdo->prepare("
    SELECT
        COALESCE(SUM(CASE WHEN tipe='masuk'  THEN jumlah ELSE 0 END), 0) as masuk,
        COALESCE(SUM(CASE WHEN tipe='keluar' THEN jumlah ELSE 0 END), 0) as keluar
    FROM kas WHERE YEAR(tgl)=? AND MONTH(tgl)=?
");
$stmtBulan->execute([$tahun, $bulan]);
$ringkasanBulan = $stmtBulan->fetch();

// ── Data grafik 6 bulan terakhir ─────────────────────────────
$grafik = [];
for ($i = 5; $i >= 0; $i--) {
    $ts  = mktime(0, 0, 0, $bulan - $i, 1, $tahun);
    $bln = (int)date('n', $ts);
    $thn = (int)date('Y', $ts);

    $stmtG = $pdo->prepare("
        SELECT
            COALESCE(SUM(CASE WHEN tipe='masuk'  THEN jumlah ELSE 0 END), 0) as masuk,
            COALESCE(SUM(CASE WHEN tipe='keluar' THEN jumlah ELSE 0 END), 0) as keluar
        FROM kas WHERE YEAR(tgl)=? AND MONTH(tgl)=?
    ");
    $stmtG->execute([$thn, $bln]);
    $row = $stmtG->fetch();

    $namaBulan = ['','Jan','Feb','Mar','Apr','Mei','Jun','Jul','Agu','Sep','Okt','Nov','Des'];
    $grafik[] = [
        'label'  => $namaBulan[$bln] . ' ' . $thn,
        'masuk'  => (float)$row['masuk'],
        'keluar' => (float)$row['keluar'],
    ];
}

// ── List transaksi (filtered) ────────────────────────────────
$stmtCount = $pdo->prepare("SELECT COUNT(*) FROM kas WHERE $whereSQL");
$stmtCount->execute($params);
$totalRows  = (int)$stmtCount->fetchColumn();
$totalPages = max(1, ceil($totalRows / $perPage));

$stmtList = $pdo->prepare("
    SELECT k.*, o.kode_order
    FROM kas k
    LEFT JOIN orders o ON k.order_id = o.id
    WHERE $whereSQL
    ORDER BY k.tgl DESC, k.created_at DESC
    LIMIT $perPage OFFSET $offset
");
$stmtList->execute($params);
$transaksi = $stmtList->fetchAll();

// ── Kategori kas keluar (untuk dropdown) ────────────────────
$kategoriList = [
    'Gaji Karyawan',
    'Listrik & Air',
    'Bahan Baku',
    'Sewa Tempat',
    'Perawatan Mesin',
    'Transportasi',
    'Perlengkapan Kantor',
    'Lain-lain',
];
// ── Kategori kas masuk manual ───────────────────────────────
$kategoriMasuk = ['Modal Usaha', 'Pemasukan Lain'];

$namaBulanList = ['','Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
$csrfToken     = csrfToken();

$pageTitle      = 'Kas Masuk & Keluar';
$pageBreadcrumb = 'Pencatatan arus kas bisnis';
ob_start();
?>

<div id="main-content-area">

<style>
/* ── Modal Kas Keluar ────────────────────────────────────── */
#modal-keluar {
    display: none;
    position: fixed;
    inset: 0;
    background: rgba(0,0,0,0.5);
    z-index: 35;  /* ✅ PENURUNAN: Lebih rendah dari sidebar (40) */
    align-items: center;
    justify-content: center;
    padding: 1rem;
    pointer-events: none;  /* ✅ Default non-blocking */
}
#modal-keluar.modal-open {
    display: flex;
    pointer-events: auto;  /* ✅ Aktif hanya saat modal open */
}

/* ── Modal Konfirmasi Hapus ──────────────────────────────── */
#hapus-overlay {
    position: fixed;
    inset: 0;
    z-index: 35;  /* ✅ PENURUNAN: Lebih rendah dari sidebar */
    display: flex;
    align-items: center;
    justify-content: center;
    pointer-events: none;  /* ✅ Default non-blocking */
    background: rgba(0,0,0,0);
    transition: background 0.25s ease;
}
#hapus-overlay.hapus-active {
    pointer-events: all;  /* ✅ Aktif hanya saat hapus-active */
    background: rgba(0,0,0,0.35);
    backdrop-filter: blur(3px);
}
.hapus-card {
    pointer-events: all;
    background: #fff;
    border-radius: 24px;
    padding: 36px 40px 32px;
    min-width: 300px;
    max-width: 360px;
    box-shadow: 0 32px 80px rgba(0,0,0,0.18), 0 4px 20px rgba(0,0,0,0.08);
    text-align: center;
    transform: scale(0.82) translateY(24px);
    opacity: 0;
    transition: transform 0.38s cubic-bezier(0.34, 1.56, 0.64, 1), opacity 0.28s ease;
}
.hapus-card.hapus-show { transform: scale(1) translateY(0); opacity: 1; }
.hapus-card.hapus-hide {
    transform: scale(0.88) translateY(-14px);
    opacity: 0;
    transition: transform 0.22s ease-in, opacity 0.18s ease-in;
}
.hapus-icon {
    width: 68px; height: 68px;
    border-radius: 50%;
    background: #fee2e2;
    display: flex; align-items: center; justify-content: center;
    font-size: 30px; line-height: 1;
    margin: 0 auto 18px;
}
.hapus-title {
    font-size: 16px; font-weight: 800;
    color: #111827; margin-bottom: 8px;
}
.hapus-msg {
    font-size: 13px; color: #6b7280; line-height: 1.55; margin-bottom: 24px;
}
.hapus-actions {
    display: flex; gap: 10px;
}
.hapus-btn-batal {
    flex: 1; padding: 10px 0;
    border: 1.5px solid #e5e7eb;
    border-radius: 14px;
    font-size: 13px; font-weight: 700;
    color: #6b7280; background: #fff;
    cursor: pointer; transition: background 0.15s;
}
.hapus-btn-batal:hover { background: #f9fafb; }
.hapus-btn-hapus {
    flex: 1; padding: 10px 0;
    border: none;
    border-radius: 14px;
    font-size: 13px; font-weight: 700;
    color: #fff; background: #dc2626;
    cursor: pointer; transition: background 0.15s;
}
.hapus-btn-hapus:hover { background: #b91c1c; }

/* ── Notifikasi Center ───────────────────────────────────── */
#notif-overlay {
    position: fixed;
    inset: 0;
    z-index: 9997;  /* ✅ Tetap tinggi tapi non-blocking */
    display: flex;
    align-items: center;
    justify-content: center;
    pointer-events: none;  /* ✅ Default non-blocking */
    background: rgba(0,0,0,0);
    transition: background 0.25s ease;
}
#notif-overlay.notif-active {
    pointer-events: none;  /* ✅ Tetap non-blocking */
    background: rgba(0,0,0,0.2);
    backdrop-filter: blur(2px);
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
    pointer-events: none;  /* ✅ Notifikasi tidak bisa diklik */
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
</style>

<!-- Overlay notifikasi tengah -->
<div id="notif-overlay"></div>

<!-- Overlay konfirmasi hapus -->
<div id="hapus-overlay">
    <div class="hapus-card" id="hapus-card">
        <div class="hapus-icon">🗑️</div>
        <div class="hapus-title">Hapus Transaksi?</div>
        <div class="hapus-msg">Data pengeluaran ini akan dihapus permanen dan tidak bisa dikembalikan.</div>
        <div class="hapus-actions">
            <button class="hapus-btn-batal" onclick="tutupModalHapus()">Batal</button>
            <button class="hapus-btn-hapus" id="hapus-btn-konfirm">Ya, Hapus</button>
        </div>
    </div>
</div>

<!-- ── Summary Cards ─────────────────────────────────────── -->
<div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-6">

    <!-- Saldo Kas -->
    <div class="<?= $saldoAkhir >= 0 ? 'bg-blue-700' : 'bg-red-600' ?> rounded-2xl p-5 text-white shadow-sm sm:col-span-1">
        <div class="flex items-center justify-between mb-3">
            <p class="text-sm font-medium text-blue-200">Saldo Kas</p>
            <div class="w-9 h-9 bg-white bg-opacity-20 rounded-xl flex items-center justify-center">
                <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"/>
                </svg>
            </div>
        </div>
        <p class="text-2xl font-extrabold"><?= rupiah($saldoAkhir) ?></p>
        <p class="text-xs text-blue-200 mt-1">Total semua waktu</p>
    </div>

    <!-- Kas Masuk Bulan Ini -->
    <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-5">
        <div class="flex items-center justify-between mb-3">
            <p class="text-xs font-semibold text-gray-500">Kas Masuk</p>
            <div class="w-9 h-9 bg-emerald-50 rounded-xl flex items-center justify-center">
                <svg class="w-5 h-5 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 11l5-5m0 0l5 5m-5-5v12"/>
                </svg>
            </div>
        </div>
        <p class="text-xl font-extrabold text-emerald-700"><?= rupiah((float)$ringkasanBulan['masuk']) ?></p>
        <p class="text-xs text-gray-400 mt-1"><?= $namaBulanList[$bulan] . ' ' . $tahun ?></p>
    </div>

    <!-- Kas Keluar Bulan Ini -->
    <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-5">
        <div class="flex items-center justify-between mb-3">
            <p class="text-xs font-semibold text-gray-500">Kas Keluar</p>
            <div class="w-9 h-9 bg-red-50 rounded-xl flex items-center justify-center">
                <svg class="w-5 h-5 text-red-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 13l-5 5m0 0l-5-5m5 5V6"/>
                </svg>
            </div>
        </div>
        <p class="text-xl font-extrabold text-red-600"><?= rupiah((float)$ringkasanBulan['keluar']) ?></p>
        <p class="text-xs text-gray-400 mt-1"><?= $namaBulanList[$bulan] . ' ' . $tahun ?></p>
    </div>
</div>

<!-- ── Grafik ─────────────────────────────────────────────── -->
<div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-5 mb-6">
    <div class="flex items-center justify-between mb-4">
        <div>
            <p class="text-sm font-bold text-gray-800">Grafik Arus Kas</p>
            <p class="text-xs text-gray-400">6 bulan terakhir</p>
        </div>
        <div class="flex items-center gap-3 text-xs text-gray-500">
            <span class="flex items-center gap-1"><span class="w-3 h-3 rounded-full bg-emerald-500 inline-block"></span>Masuk</span>
            <span class="flex items-center gap-1"><span class="w-3 h-3 rounded-full bg-red-400 inline-block"></span>Keluar</span>
        </div>
    </div>
    <canvas id="chartKas" height="120"></canvas>
</div>

<!-- ── Toolbar: Filter + Tambah ──────────────────────────── -->
<div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 mb-4">
    <form method="GET" class="flex flex-wrap gap-2 items-end">
        <div>
            <label class="block text-xs font-semibold text-gray-500 mb-1">Bulan</label>
            <select name="bulan" class="text-sm border border-gray-200 rounded-xl px-3 py-2 bg-white focus:outline-none focus:ring-2 focus:ring-blue-500">
                <?php for ($i = 1; $i <= 12; $i++): ?>
                <option value="<?= $i ?>" <?= $i === $bulan ? 'selected' : '' ?>><?= $namaBulanList[$i] ?></option>
                <?php endfor; ?>
            </select>
        </div>
        <div>
            <label class="block text-xs font-semibold text-gray-500 mb-1">Tahun</label>
            <select name="tahun" class="text-sm border border-gray-200 rounded-xl px-3 py-2 bg-white focus:outline-none focus:ring-2 focus:ring-blue-500">
                <?php for ($y = date('Y'); $y >= date('Y') - 3; $y--): ?>
                <option value="<?= $y ?>" <?= $y === $tahun ? 'selected' : '' ?>><?= $y ?></option>
                <?php endfor; ?>
            </select>
        </div>
        <div>
            <label class="block text-xs font-semibold text-gray-500 mb-1">Tipe</label>
            <select name="tipe" class="text-sm border border-gray-200 rounded-xl px-3 py-2 bg-white focus:outline-none focus:ring-2 focus:ring-blue-500">
                <option value="">Semua</option>
                <option value="masuk"  <?= $tipe === 'masuk'  ? 'selected' : '' ?>>Masuk</option>
                <option value="keluar" <?= $tipe === 'keluar' ? 'selected' : '' ?>>Keluar</option>
            </select>
        </div>
        <button type="submit" class="bg-blue-700 text-white px-4 py-2 rounded-xl text-sm font-semibold hover:bg-blue-800 transition">Filter</button>
        <a href="<?= BASE_URL ?>/keuangan/kas" class="px-4 py-2 text-sm text-gray-500 border border-gray-200 rounded-xl hover:bg-gray-50 transition">Reset</a>
    </form>

    <button onclick="bukaModalKas()"
            class="inline-flex items-center gap-2 bg-blue-700 hover:bg-blue-800 text-white px-4 py-2.5 rounded-xl text-sm font-semibold transition shadow-sm whitespace-nowrap">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
        </svg>
        Catat Transaksi
    </button>
</div>

<!-- ── Tabel Transaksi ────────────────────────────────────── -->
<div class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden">
    <?php if (empty($transaksi)): ?>
    <div class="py-16 text-center">
        <svg class="w-12 h-12 text-gray-200 mx-auto mb-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"/>
        </svg>
        <p class="text-gray-400 text-sm">Belum ada transaksi kas</p>
    </div>
    <?php else: ?>

    <!-- Desktop -->
    <div class="hidden md:block overflow-x-auto">
        <table class="w-full text-sm">
            <thead>
                <tr class="bg-gray-50 border-b border-gray-100">
                    <th class="px-4 py-3 text-center text-xs font-semibold text-gray-500 uppercase">Tanggal</th>
                    <th class="px-4 py-3 text-center text-xs font-semibold text-gray-500 uppercase">Kategori</th>
                    <th class="px-4 py-3 text-center text-xs font-semibold text-gray-500 uppercase">Keterangan</th>
                    <th class="px-4 py-3 text-center text-xs font-semibold text-gray-500 uppercase">Tipe</th>
                    <th class="px-4 py-3 text-center text-xs font-semibold text-gray-500 uppercase">Jumlah</th>
                    <th class="px-4 py-3 text-center text-xs font-semibold text-gray-500 uppercase">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-50">
            <?php foreach ($transaksi as $t): ?>
            <tr class="hover:bg-gray-50 transition-colors">
                <td class="px-4 py-3 text-center text-gray-600 whitespace-nowrap"><?= tglIndonesia($t['tgl']) ?></td>
                <td class="px-4 py-3 text-center font-medium text-gray-800 whitespace-nowrap"><?= e($t['kategori']) ?></td>
                <td class="px-4 py-3 text-center text-gray-500 max-w-xs truncate">
                    <?= e($t['keterangan'] ?? '-') ?>
                    <?php if ($t['kode_order']): ?>
                    <br>
                    <a href="<?= BASE_URL ?>/orders/detail?id=<?= $t['order_id'] ?>"
                       class="text-blue-500 text-xs ml-1 hover:underline"><?= e($t['kode_order']) ?></a>
                    <?php endif; ?>
                </td>
                <td class="px-4 py-3 text-center">
                    <span class="inline-block text-xs px-2.5 py-1 rounded-full font-semibold
                        <?= $t['tipe'] === 'masuk' ? 'bg-emerald-100 text-emerald-700' : 'bg-red-100 text-red-700' ?>">
                        <?= $t['tipe'] === 'masuk' ? '↑ Masuk' : '↓ Keluar' ?>
                    </span>
                </td>
                <td class="px-4 py-3 text-center font-bold whitespace-nowrap
                    <?= $t['tipe'] === 'masuk' ? 'text-emerald-700' : 'text-red-600' ?>">
                    <?= $t['tipe'] === 'masuk' ? '+' : '-' ?><?= rupiah((float)$t['jumlah']) ?>
                </td>
                <td class="px-4 py-3 text-center">
                    <?php if (!$t['order_id']): ?>
                    <button onclick="editKas(this)" data-kas="<?= e(json_encode(['id' => (int) $t['id'], 'tipe' => $t['tipe'], 'kategori' => $t['kategori'], 'keterangan' => (string) $t['keterangan'], 'jumlah' => (int) $t['jumlah'], 'tgl' => $t['tgl']])) ?>"
                            class="p-1.5 rounded-lg text-gray-400 hover:text-blue-600 hover:bg-blue-50 transition" title="Ubah">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                        </svg>
                    </button>
                    <button onclick="hapusKas(<?= $t['id'] ?>)"
                            class="p-1.5 rounded-lg text-gray-400 hover:text-red-600 hover:bg-red-50 transition" title="Hapus">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                        </svg>
                    </button>
                    <?php else: ?>
                    <span class="text-xs text-gray-300">Auto</span>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <!-- Mobile Cards -->
    <div class="md:hidden divide-y divide-gray-100">
        <?php foreach ($transaksi as $t): ?>
        <div class="p-4 flex items-start justify-between gap-3">
            <div class="flex-1 min-w-0">
                <div class="flex items-center gap-2 mb-0.5">
                    <span class="text-xs px-2 py-0.5 rounded-full font-semibold
                        <?= $t['tipe'] === 'masuk' ? 'bg-emerald-100 text-emerald-700' : 'bg-red-100 text-red-700' ?>">
                        <?= $t['tipe'] === 'masuk' ? '↑ Masuk' : '↓ Keluar' ?>
                    </span>
                    <span class="text-xs text-gray-400"><?= tglIndonesia($t['tgl']) ?></span>
                </div>
                <p class="font-semibold text-gray-800 text-sm"><?= e($t['kategori']) ?></p>
                <?php if ($t['keterangan']): ?>
                <p class="text-xs text-gray-400 truncate"><?= e($t['keterangan']) ?></p>
                <?php endif; ?>
                <?php if ($t['kode_order']): ?>
                <a href="<?= BASE_URL ?>/orders/detail?id=<?= $t['order_id'] ?>"
                   class="text-xs text-blue-500 hover:underline"><?= e($t['kode_order']) ?></a>
                <?php endif; ?>
            </div>
            <div class="text-right flex-shrink-0">
                <p class="font-extrabold <?= $t['tipe'] === 'masuk' ? 'text-emerald-700' : 'text-red-600' ?>">
                    <?= $t['tipe'] === 'masuk' ? '+' : '-' ?><?= rupiah((float)$t['jumlah']) ?>
                </p>
                <?php if (!$t['order_id']): ?>
                <button onclick="editKas(this)" data-kas="<?= e(json_encode(['id' => (int) $t['id'], 'tipe' => $t['tipe'], 'kategori' => $t['kategori'], 'keterangan' => (string) $t['keterangan'], 'jumlah' => (int) $t['jumlah'], 'tgl' => $t['tgl']])) ?>" class="text-xs text-blue-500 mt-1 mr-2 hover:text-blue-700">Ubah</button>
                <button onclick="hapusKas(<?= $t['id'] ?>)" class="text-xs text-red-400 mt-1 hover:text-red-600">Hapus</button>
                <?php endif; ?>
            </div>
        </div>
        <?php endforeach; ?>
    </div>

    <!-- Pagination -->
    <?php if ($totalPages > 1): ?>
    <div class="px-5 py-4 border-t border-gray-100 flex items-center justify-between">
        <p class="text-xs text-gray-500">
            <?= $offset + 1 ?>–<?= min($offset + $perPage, $totalRows) ?> dari <?= $totalRows ?> transaksi
        </p>
        <div class="flex gap-1">
            <?php for ($p = 1; $p <= $totalPages; $p++):
                $qp = http_build_query(array_merge($_GET, ['page' => $p]));
            ?>
            <a href="?<?= $qp ?>"
               class="w-8 h-8 flex items-center justify-center rounded-lg text-xs font-semibold transition
                      <?= $p === $page ? 'bg-blue-700 text-white' : 'text-gray-600 hover:bg-gray-100' ?>">
                <?= $p ?>
            </a>
            <?php endfor; ?>
        </div>
    </div>
    <?php endif; ?>
    <?php endif; ?>
</div>

<!-- ── Modal Kas Keluar ───────────────────────────────────── -->
<div id="modal-keluar">
    <div class="bg-white rounded-2xl shadow-xl max-w-sm w-full p-6">
        <div class="flex items-center justify-between mb-5">
            <h3 id="modal-kas-judul" class="font-bold text-gray-800 text-lg">Catat Transaksi Kas</h3>
            <button onclick="tutupModal()" class="text-gray-400 hover:text-gray-600 transition">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                </svg>
            </button>
        </div>

        <div class="space-y-4">
            <input type="hidden" id="inp-kas-id" value="">
            <div>
                <label class="block text-xs font-semibold text-gray-600 mb-1">Jenis <span class="text-red-500">*</span></label>
                <select id="inp-tipe" onchange="aturKategoriTipe()"
                        class="w-full text-sm border border-gray-200 rounded-xl px-3 py-2.5 focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                    <option value="keluar">Kas keluar</option>
                    <option value="masuk">Kas masuk</option>
                </select>
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-600 mb-1">Tanggal <span class="text-red-500">*</span></label>
                <input type="date" id="inp-tgl" value="<?= date('Y-m-d') ?>"
                       class="w-full text-sm border border-gray-200 rounded-xl px-3 py-2.5 focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-600 mb-1">Kategori <span class="text-red-500">*</span></label>
                <select id="inp-kategori"
                        class="w-full text-sm border border-gray-200 rounded-xl px-3 py-2.5 focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                    <option value="">-- Pilih kategori --</option>
                    <?php foreach ($kategoriList as $kat): ?>
                    <option value="<?= e($kat) ?>" data-tipe="keluar"><?= e($kat) ?></option>
                    <?php endforeach; ?>
                    <?php foreach ($kategoriMasuk as $kat): ?>
                    <option value="<?= e($kat) ?>" data-tipe="masuk" hidden><?= e($kat) ?></option>
                    <?php endforeach; ?>
                    <option value="__custom__">+ Ketik sendiri...</option>
                </select>
                <input type="text" id="inp-kategori-custom" placeholder="Tulis kategori..."
                       style="display:none;"
                       class="w-full text-sm border border-gray-200 rounded-xl px-3 py-2.5 mt-2 focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-600 mb-1">Jumlah (Rp) <span class="text-red-500">*</span></label>
                <input type="text" id="inp-jumlah" placeholder="500.000"
                       oninput="formatRibuan(this)"
                       class="w-full text-sm border border-gray-200 rounded-xl px-3 py-2.5 focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-600 mb-1">Keterangan</label>
                <textarea id="inp-keterangan" rows="2" placeholder="Opsional..."
                          class="w-full text-sm border border-gray-200 rounded-xl px-3 py-2.5 resize-none focus:outline-none focus:ring-2 focus:ring-blue-500"></textarea>
            </div>
        </div>

        <div class="flex gap-3 mt-5">
            <button type="button" onclick="tutupModal()"
                    class="flex-1 py-2.5 border border-gray-200 rounded-xl text-sm font-semibold text-gray-600 hover:bg-gray-50 transition">
                Batal
            </button>
            <button type="button" onclick="simpanKas()"
                    class="flex-1 py-2.5 bg-blue-700 text-white rounded-xl text-sm font-semibold hover:bg-blue-800 transition">
                Simpan
            </button>
        </div>
    </div>
</div>

<!-- Chart.js -->
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
// ── State chart global ────────────────────────────────────
var _chartKasInstance = null;
var _grafikDataAwal = <?= json_encode($grafik) ?>;

function initChart(data) {
    var canvas = document.getElementById('chartKas');
    if (!canvas) return;

    if (_chartKasInstance) {
        // ✅ PERBAIKAN: Update data chart, jangan destroy & recreate
        _chartKasInstance.data.labels = data.map(function(d) { return d.label; });
        _chartKasInstance.data.datasets[0].data = data.map(function(d) { return d.masuk; });
        _chartKasInstance.data.datasets[1].data = data.map(function(d) { return d.keluar; });
        _chartKasInstance.update();
        return;
    }

    var ctx = canvas.getContext('2d');
    _chartKasInstance = new Chart(ctx, {
        type: 'bar',
        data: {
            labels: data.map(function(d) { return d.label; }),
            datasets: [
                {
                    label: 'Kas Masuk',
                    data: data.map(function(d) { return d.masuk; }),
                    backgroundColor: 'rgba(16,185,129,0.7)',
                    borderRadius: 6,
                    borderSkipped: false,
                },
                {
                    label: 'Kas Keluar',
                    data: data.map(function(d) { return d.keluar; }),
                    backgroundColor: 'rgba(239,68,68,0.65)',
                    borderRadius: 6,
                    borderSkipped: false,
                }
            ]
        },
        options: {
            responsive: true,
            plugins: {
                legend: { display: false },
                tooltip: {
                    callbacks: {
                        label: function(ctx) {
                            return ' Rp ' + ctx.raw.toLocaleString('id-ID');
                        }
                    }
                }
            },
            scales: {
                y: {
                    ticks: {
                        callback: function(v) {
                            return 'Rp ' + (v >= 1000000 ? (v/1000000).toFixed(1)+'jt' : v.toLocaleString('id-ID'));
                        },
                        font: { size: 11 }
                    },
                    grid: { color: 'rgba(0,0,0,0.05)' }
                },
                x: {
                    grid: { display: false },
                    ticks: { font: { size: 11 } }
                }
            }
        }
    });
}

// Inisialisasi chart pertama kali
initChart(_grafikDataAwal);

// ── Silent Refresh ────────────────────────────────────────
function silentRefresh() {
    var url = window.location.href;
    fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
        .then(function(r) { return r.text(); })
        .then(function(html) {
            // Tutup notif sebelum refresh agar tidak block interaksi
            tutupNotif();

            var parser  = new DOMParser();
            var doc     = parser.parseFromString(html, 'text/html');
            var newMain = doc.getElementById('main-content-area');
            var oldMain = document.getElementById('main-content-area');
            if (!newMain || !oldMain) return;

            var scrollY = window.scrollY;

            // ✅ PERBAIKAN: Tidak destroy chart, hanya update data
            oldMain.innerHTML = newMain.innerHTML;
            window.scrollTo(0, scrollY);

            // PERBAIKAN: Extract data grafik dengan parser yang lebih robust
            var newGrafikData = null;
            var scriptTags = doc.querySelectorAll('script');
            for (var i = 0; i < scriptTags.length; i++) {
                var scriptText = scriptTags[i].textContent;
                var match = scriptText.match(/var\s+_grafikDataAwal\s*=\s*(\[.*?\]);/s);
                if (match) {
                    try {
                        newGrafikData = JSON.parse(match[1]);
                        break;
                    } catch(e) {
                        console.error('Error parsing grafik data:', e);
                    }
                }
            }

            if (newGrafikData) {
                _grafikDataAwal = newGrafikData;
                initChart(newGrafikData);
            } else {
                initChart(_grafikDataAwal);
            }

            reAttachEvents();
        })
        .catch(function(err) { 
            console.error('Silent refresh error:', err);
        });
}

// ── Re-attach events setelah silentRefresh ────────────────
function reAttachEvents() {
    var modal = document.getElementById('modal-keluar');
    if (modal) {
        modal.removeEventListener('click', modalClickHandler);
        modal.addEventListener('click', modalClickHandler);
    }

    var hapusOverlay = document.getElementById('hapus-overlay');
    if (hapusOverlay) {
        hapusOverlay.removeEventListener('click', hapusClickHandler);
        hapusOverlay.addEventListener('click', hapusClickHandler);
    }

    var hapusBtn = document.getElementById('hapus-btn-konfirm');
    if (hapusBtn) {
        hapusBtn.removeEventListener('click', doHapus);
        hapusBtn.addEventListener('click', doHapus);
    }

    var kategoriSel = document.getElementById('inp-kategori');
    if (kategoriSel) {
        kategoriSel.removeEventListener('change', handleKategoriChange);
        kategoriSel.addEventListener('change', handleKategoriChange);
    }
}

// ── Event Handlers ────────────────────────────────────────
function modalClickHandler(e) {
    if (e.target === this) tutupModal();
}

function hapusClickHandler(e) {
    if (e.target === this) tutupModalHapus();
}

// ── Notifikasi Center ─────────────────────────────────────
var _notifTimer = null;
var _notifItem  = null;

function showNotif(icon, title, msg, isError) {
    var overlay = document.getElementById('notif-overlay');
    if (!overlay) return;

    if (_notifItem) {
        clearTimeout(_notifTimer);
        overlay.innerHTML = '';
        _notifItem = null;
    }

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

    _notifTimer = setTimeout(function() { tutupNotif(); }, 2000);
}

function tutupNotif() {
    var overlay = document.getElementById('notif-overlay');
    if (!_notifItem || _notifItem._closing) return;
    _notifItem._closing = true;
    _notifItem.classList.remove('notif-show');
    _notifItem.classList.add('notif-hide');
    if (overlay) overlay.classList.remove('notif-active');
    setTimeout(function() {
        if (overlay) overlay.innerHTML = '';
        _notifItem = null;
    }, 280);
}

function notifOk(title, msg, icon)  { showNotif(icon || '✅', title, msg || '', false); }
function notifErr(title, msg)       { showNotif('❌', title, msg || '', true); }

// ── Modal Transaksi Kas (tambah / ubah) ───────────────────
function aturKategoriTipe() {
    var tipe = document.getElementById('inp-tipe').value;
    var sel  = document.getElementById('inp-kategori');
    Array.prototype.forEach.call(sel.options, function(o) {
        var t = o.getAttribute('data-tipe');
        if (t) o.hidden = (t !== tipe);
    });
    var pilih = sel.options[sel.selectedIndex];
    if (pilih && pilih.hidden) sel.value = '';
}

function isiModalKas(d) {
    document.getElementById('inp-kas-id').value     = d.id || '';
    document.getElementById('inp-tipe').value       = d.tipe || 'keluar';
    document.getElementById('inp-tgl').value        = d.tgl || new Date().toISOString().slice(0, 10);
    document.getElementById('inp-jumlah').value     = d.jumlah ? Number(d.jumlah).toLocaleString('id-ID') : '';
    document.getElementById('inp-keterangan').value = d.keterangan || '';
    aturKategoriTipe();
    var sel = document.getElementById('inp-kategori'), custom = document.getElementById('inp-kategori-custom');
    var ada = Array.prototype.some.call(sel.options, function(o) { return o.value === d.kategori && !o.hidden; });
    if (d.kategori && !ada) { sel.value = '__custom__'; custom.style.display = 'block'; custom.value = d.kategori; }
    else { sel.value = d.kategori || ''; custom.style.display = 'none'; custom.value = ''; }
    document.getElementById('modal-kas-judul').textContent = d.id ? 'Ubah Transaksi Kas' : 'Catat Transaksi Kas';
}

function bukaModalKas() {
    isiModalKas({});
    var m = document.getElementById('modal-keluar');
    if (m) m.classList.add('modal-open');
}
function bukaModalKeluar() { bukaModalKas(); }

function editKas(btn) {
    var d = {};
    try { d = JSON.parse(btn.getAttribute('data-kas')); } catch (e) { return; }
    isiModalKas(d);
    var m = document.getElementById('modal-keluar');
    if (m) m.classList.add('modal-open');
}

function tutupModal() {
    var m = document.getElementById('modal-keluar');
    if (m) m.classList.remove('modal-open');
}

var modal = document.getElementById('modal-keluar');
if (modal) {
    modal.addEventListener('click', modalClickHandler);
}

// ── Kategori custom handler ───────────────────────────────
function handleKategoriChange() {
    var custom = document.getElementById('inp-kategori-custom');
    if (!custom) return;
    if (this.value === '__custom__') {
        custom.style.display = 'block';
        custom.focus();
    } else {
        custom.style.display = 'none';
    }
}

var kategoriSel = document.getElementById('inp-kategori');
if (kategoriSel) {
    kategoriSel.addEventListener('change', handleKategoriChange);
}

// Format ribuan
function formatRibuan(el) {
    var raw = el.value.replace(/\D/g, '');
    el.value = raw ? parseInt(raw).toLocaleString('id-ID') : '';
}

// ── Simpan transaksi kas (tambah / ubah) ──────────────────
function simpanKas() {
    var kategoriEl = document.getElementById('inp-kategori');
    var kategori   = kategoriEl.value === '__custom__'
        ? document.getElementById('inp-kategori-custom').value.trim()
        : kategoriEl.value;
    var jumlah     = parseInt(document.getElementById('inp-jumlah').value.replace(/\D/g, ''), 10) || 0;
    var tgl        = document.getElementById('inp-tgl').value;
    var keterangan = document.getElementById('inp-keterangan').value;
    var kasId      = document.getElementById('inp-kas-id').value;
    var tipe       = document.getElementById('inp-tipe').value;

    if (!kategori)   { notifErr('Data tidak lengkap', 'Kategori wajib diisi.'); return; }
    if (jumlah <= 0) { notifErr('Jumlah tidak valid', 'Jumlah harus lebih dari 0.'); return; }
    if (!tgl)        { notifErr('Data tidak lengkap', 'Tanggal wajib diisi.'); return; }

    var fd = new FormData();
    fd.append('action',     'simpan');
    fd.append('csrf_token', '<?= addslashes($csrfToken) ?>');
    fd.append('kas_id',     kasId);
    fd.append('tipe',       tipe);
    fd.append('kategori',   kategori);
    fd.append('jumlah',     jumlah);
    fd.append('tgl',        tgl);
    fd.append('keterangan', keterangan);

    fetch('<?= BASE_URL ?>/api/kas', { method: 'POST', body: fd })
        .then(function(r) { return r.json(); })
        .then(function(d) {
            if (d.ok) {
                tutupModal();
                notifOk(kasId ? 'Transaksi Diperbarui' : 'Transaksi Dicatat', d.msg, kasId ? '✏️' : (tipe === 'masuk' ? '💰' : '💸'));
                setTimeout(function() { silentRefresh(); }, 600);
            } else {
                notifErr('Gagal menyimpan', d.msg);
            }
        })
        .catch(function() { notifErr('Terjadi kesalahan', 'Periksa koneksi dan coba lagi.'); });
}
function simpanKeluar() { simpanKas(); }

// ── Modal Konfirmasi Hapus ────────────────────────────────
var _hapusId = null;

function hapusKas(id) {
    _hapusId = id;
    var overlay = document.getElementById('hapus-overlay');
    var card    = document.getElementById('hapus-card');
    if (!overlay || !card) return;
    overlay.classList.add('hapus-active');
    requestAnimationFrame(function() {
        requestAnimationFrame(function() { card.classList.add('hapus-show'); });
    });
}

function tutupModalHapus() {
    var overlay = document.getElementById('hapus-overlay');
    var card    = document.getElementById('hapus-card');
    if (!overlay || !card) return;
    card.classList.remove('hapus-show');
    card.classList.add('hapus-hide');
    overlay.classList.remove('hapus-active');
    setTimeout(function() {
        card.classList.remove('hapus-hide');
        _hapusId = null;
    }, 280);
}

function doHapus() {
    if (!_hapusId) return;
    var id = _hapusId;
    tutupModalHapus();

    var fd = new FormData();
    fd.append('action',     'hapus');
    fd.append('csrf_token', '<?= addslashes($csrfToken) ?>');
    fd.append('kas_id',     id);

    fetch('<?= BASE_URL ?>/api/kas', { method: 'POST', body: fd })
        .then(function(r) { return r.json(); })
        .then(function(d) {
            if (d.ok) {
                notifOk('Transaksi Dihapus', 'Data berhasil dihapus dari kas.', '🗑️');
                setTimeout(function() { silentRefresh(); }, 600);
            } else {
                notifErr('Gagal menghapus', d.msg);
            }
        })
        .catch(function() { notifErr('Terjadi kesalahan', 'Periksa koneksi dan coba lagi.'); });
}

var hapusOverlay = document.getElementById('hapus-overlay');
if (hapusOverlay) {
    hapusOverlay.addEventListener('click', hapusClickHandler);
}

var hapusBtn = document.getElementById('hapus-btn-konfirm');
if (hapusBtn) {
    hapusBtn.addEventListener('click', doHapus);
}
</script>

</div><!-- #main-content-area -->

<?php
$content = ob_get_clean();
require_once __DIR__ . '/../../includes/header.php';
echo $content;
require_once __DIR__ . '/../../includes/footer.php';
?>
