<?php
// pages/produksi/index.php — Daftar Produksi (Staff & Admin)
//
// PENTING: Halaman ini TIDAK PERNAH melakukan SELECT o.* pada tabel orders.
// Kolom yang diambil dibatasi eksplisit agar data finansial (harga_jual, hpp,
// profit, dp, dp_reseller, sisa_bayar, payment_status, dll) tidak pernah
// sampai ke query, apalagi ke browser staff.
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
requireStaffOrAdmin();

$pdo  = getDB();
$user = currentUser();

$filter = $_GET['filter'] ?? 'semua';
$q      = trim($_GET['q'] ?? '');

// ── Ambil data order (kolom non-finansial saja) ──────────────────
$sql = "
    SELECT
        o.id,
        o.kode_order,
        o.nama_produk,
        o.qty,
        o.tgl_masuk,
        o.tgl_deadline,
        o.tgl_selesai,
        o.status,
        o.has_sablon,
        c.nama AS customer_nama
    FROM orders o
    JOIN customers c ON o.customer_id = c.id
    WHERE o.status != 'batal'
";
$params = [];

if ($q !== '') {
    $sql .= " AND (o.kode_order LIKE ? OR o.nama_produk LIKE ?)";
    $params[] = '%' . $q . '%';
    $params[] = '%' . $q . '%';
}

$sql .= " ORDER BY o.tgl_deadline ASC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$orders = $stmt->fetchAll();

// ── Ambil tahap produksi untuk semua order di atas (tanpa password_resi) ──
$tahapByOrder = [];
if ($orders) {
    $ids  = array_column($orders, 'id');
    $in   = implode(',', array_fill(0, count($ids), '?'));
    $stmtT = $pdo->prepare("
        SELECT
            order_id, tahap, status, catatan,
            nama_ekspedisi, kode_resi, updated_at, created_at
        FROM order_produksi
        WHERE order_id IN ($in)
        ORDER BY FIELD(tahap,'potong','jahit','sablon','bordir','finishing','qc','packing','pengiriman')
    ");
    $stmtT->execute($ids);
    foreach ($stmtT->fetchAll() as $row) {
        $tahapByOrder[$row['order_id']][$row['tahap']] = $row;
    }
}

$labelTahap = [
    'potong'     => ['label' => 'Potong',     'icon' => '✂️'],
    'jahit'      => ['label' => 'Jahit',      'icon' => '🧵'],
    'sablon'     => ['label' => 'Sablon',     'icon' => '🖨️'],
    'bordir'     => ['label' => 'Bordir',     'icon' => '🪡'],
    'finishing'  => ['label' => 'Finishing',  'icon' => '✨'],
    'qc'         => ['label' => 'QC',         'icon' => '🔍'],
    'packing'    => ['label' => 'Packing',    'icon' => '📦'],
    'pengiriman' => ['label' => 'Pengiriman', 'icon' => '🚚'],
];

// ── Hitung progress & status produksi (independen dari o.status finansial) ──
$list = [];
foreach ($orders as $o) {
    $urutan = $o['has_sablon']
        ? ['potong','jahit','sablon','finishing','qc','packing','pengiriman']
        : ['potong','jahit','bordir','finishing','qc','packing','pengiriman'];

    $tahapMap = $tahapByOrder[$o['id']] ?? [];
    $total    = count($urutan);
    $selesai  = 0;
    $sedangProses = false;
    $tahapSaatIni = null;

    foreach ($urutan as $t) {
        $st = $tahapMap[$t]['status'] ?? 'belum';
        if ($st === 'selesai') {
            $selesai++;
        } elseif ($st === 'proses') {
            $sedangProses = true;
            if ($tahapSaatIni === null) $tahapSaatIni = $t;
        } elseif ($tahapSaatIni === null) {
            $tahapSaatIni = $t;
        }
    }

    $persen = $total > 0 ? (int)round(($selesai / $total) * 100) : 0;

    if ($selesai === $total) {
        $statusProduksi = 'selesai';
    } elseif ($selesai > 0 || $sedangProses) {
        $statusProduksi = 'proses';
    } else {
        $statusProduksi = 'belum';
    }

    $sisa      = sisaHari($o['tgl_deadline']);
    $terlambat = $statusProduksi !== 'selesai' && $sisa < 0;

    $list[] = [
        'order'          => $o,
        'urutan'         => $urutan,
        'tahapMap'       => $tahapMap,
        'total'          => $total,
        'selesai'        => $selesai,
        'persen'         => $persen,
        'statusProduksi' => $statusProduksi,
        'tahapSaatIni'   => $tahapSaatIni,
        'sisaHari'       => $sisa,
        'terlambat'      => $terlambat,
    ];
}

// ── Statistik (produksi saja, bukan keuangan) ──────────────────
$statTotal   = count($list);
$statBelum   = count(array_filter($list, fn($r) => $r['statusProduksi'] === 'belum'));
$statProses  = count(array_filter($list, fn($r) => $r['statusProduksi'] === 'proses'));
$statSelesai = count(array_filter($list, fn($r) => $r['statusProduksi'] === 'selesai'));
$statDeadlineDekat = count(array_filter($list, fn($r) => $r['statusProduksi'] !== 'selesai' && $r['sisaHari'] <= 3));

// ── Terapkan filter tampilan ──────────────────────────────────
$filtered = array_filter($list, function ($r) use ($filter) {
    return match ($filter) {
        'pending' => $r['statusProduksi'] === 'belum',
        'proses'  => $r['statusProduksi'] === 'proses',
        'selesai' => $r['statusProduksi'] === 'selesai',
        'deadline'=> $r['statusProduksi'] !== 'selesai' && $r['sisaHari'] <= 3,
        default   => true,
    };
});

$pageTitle      = 'Produksi';
$pageBreadcrumb = 'Pantau progres pengerjaan setiap order';

ob_start();
?>

<!-- ══════════════════════════════════════
     HEADER / WELCOME
══════════════════════════════════════ -->
<div class="mb-5">
    <h2 class="text-lg font-bold text-gray-900">Selamat datang, <?= e($user['nama']) ?> 👋</h2>
    <p class="text-sm text-gray-500 mt-0.5">Pantau progres pengerjaan setiap order produksi.</p>
</div>

<!-- ══════════════════════════════════════
     STATISTIK PRODUKSI
══════════════════════════════════════ -->
<div class="grid grid-cols-2 lg:grid-cols-4 gap-3 mb-5">
    <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-4">
        <p class="text-xs text-gray-400 mb-1">Total Order Aktif</p>
        <p class="text-2xl font-bold text-gray-900"><?= $statTotal ?></p>
    </div>
    <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-4">
        <p class="text-xs text-gray-400 mb-1">Belum Mulai</p>
        <p class="text-2xl font-bold text-gray-500"><?= $statBelum ?></p>
    </div>
    <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-4">
        <p class="text-xs text-gray-400 mb-1">Sedang Proses</p>
        <p class="text-2xl font-bold text-blue-600"><?= $statProses ?></p>
    </div>
    <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-4">
        <p class="text-xs text-gray-400 mb-1">Selesai</p>
        <p class="text-2xl font-bold text-emerald-600"><?= $statSelesai ?></p>
    </div>
</div>

<!-- ══════════════════════════════════════
     FILTER & SEARCH
══════════════════════════════════════ -->
<form method="get" action="<?= BASE_URL ?>/produksi" class="mb-5">
    <div class="flex flex-col sm:flex-row gap-3">
        <div class="flex gap-1.5 flex-wrap">
            <?php
            $filters = [
                'semua'    => 'Semua',
                'pending'  => 'Pending',
                'proses'   => 'Proses',
                'selesai'  => 'Selesai',
                'deadline' => 'Mendekati Deadline',
            ];
            foreach ($filters as $key => $label):
                $active = $filter === $key;
            ?>
            <button type="submit" name="filter" value="<?= $key ?>"
                    class="px-3 py-2 rounded-xl text-xs font-semibold transition
                           <?= $active
                               ? 'bg-blue-600 text-white shadow-sm'
                               : 'bg-white border border-gray-200 text-gray-500 hover:bg-gray-50' ?>">
                <?= e($label) ?>
                <?php if ($key === 'deadline' && $statDeadlineDekat > 0): ?>
                    <span class="ml-1 <?= $active ? 'text-blue-100' : 'text-amber-600' ?>">(<?= $statDeadlineDekat ?>)</span>
                <?php endif; ?>
            </button>
            <?php endforeach; ?>
        </div>
        <div class="flex-1 flex gap-2">
            <input type="text" name="q" value="<?= e($q) ?>"
                   placeholder="Cari kode order / produk..."
                   class="flex-1 text-sm border border-gray-200 rounded-xl px-3 py-2
                          bg-white text-gray-700 placeholder-gray-300
                          focus:outline-none focus:ring-2 focus:ring-blue-400 focus:border-transparent transition">
            <button type="submit"
                    class="px-4 py-2 bg-blue-700 hover:bg-blue-800 text-white rounded-xl
                           text-xs font-semibold transition shadow-sm whitespace-nowrap">
                Cari
            </button>
        </div>
    </div>
</form>

<!-- ══════════════════════════════════════
     DAFTAR ORDER
══════════════════════════════════════ -->
<?php if (empty($filtered)): ?>
<div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-10 text-center">
    <p class="text-sm text-gray-400">Tidak ada order produksi yang cocok dengan filter ini.</p>
</div>
<?php else: ?>
<div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
<?php foreach ($filtered as $r):
    $o = $r['order'];
    $deadlineBadge = '';
    if ($r['statusProduksi'] !== 'selesai') {
        if ($r['sisaHari'] < 0) {
            $deadlineBadge = '<span class="text-xs font-semibold px-2 py-0.5 rounded-full bg-red-100 text-red-700">Terlambat ' . abs($r['sisaHari']) . ' hari</span>';
        } elseif ($r['sisaHari'] <= 3) {
            $deadlineBadge = '<span class="text-xs font-semibold px-2 py-0.5 rounded-full bg-amber-100 text-amber-700">Deadline dekat</span>';
        }
    }
    $statusBadge = match ($r['statusProduksi']) {
        'selesai' => '<span class="text-xs font-semibold px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-700">Selesai</span>',
        'proses'  => '<span class="text-xs font-semibold px-2 py-0.5 rounded-full bg-blue-100 text-blue-600">Proses</span>',
        default   => '<span class="text-xs font-semibold px-2 py-0.5 rounded-full bg-gray-100 text-gray-500">Belum Mulai</span>',
    };
?>
<div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-4 flex flex-col">
    <div class="flex items-start justify-between gap-2 mb-1">
        <h3 class="font-bold text-gray-900 text-sm"><?= e($o['kode_order']) ?></h3>
        <?= $statusBadge ?>
    </div>
    <p class="text-xs text-gray-500 mb-0.5"><?= e($o['nama_produk']) ?></p>
    <p class="text-xs text-gray-400 mb-3"><?= (int)$o['qty'] ?> pcs &nbsp;·&nbsp; <?= e($o['customer_nama']) ?></p>

    <div class="flex items-center justify-between text-xs mb-3">
        <span class="text-gray-400">Deadline: <span class="font-medium text-gray-600"><?= tglIndonesia($o['tgl_deadline']) ?></span></span>
        <?= $deadlineBadge ?>
    </div>

    <div class="mb-3">
        <div class="flex items-center justify-between mb-1">
            <span class="text-xs text-gray-500">Progress Produksi</span>
            <span class="text-xs font-bold <?= $r['persen'] == 100 ? 'text-emerald-600' : 'text-blue-600' ?>"><?= $r['persen'] ?>%</span>
        </div>
        <div class="w-full bg-gray-100 rounded-full overflow-hidden" style="height:6px">
            <div class="h-full rounded-full <?= $r['persen'] == 100 ? 'bg-emerald-500' : 'bg-blue-500' ?>"
                 style="width:<?= $r['persen'] ?>%"></div>
        </div>
    </div>

    <div class="flex items-center gap-1 flex-wrap mb-4">
        <?php foreach ($r['urutan'] as $t):
            $st = $r['tahapMap'][$t]['status'] ?? 'belum';
            $pc = match($st) {
                'selesai' => 'bg-emerald-100 text-emerald-700',
                'proses'  => 'bg-blue-100 text-blue-600',
                default   => 'bg-gray-100 text-gray-400',
            };
        ?>
        <span class="text-xs px-2 py-0.5 rounded-full font-medium <?= $pc ?>" title="<?= e($labelTahap[$t]['label']) ?>">
            <?= $labelTahap[$t]['icon'] ?>
        </span>
        <?php endforeach; ?>
        <span class="text-xs text-gray-400 ml-0.5"><?= $r['selesai'] ?>/<?= $r['total'] ?></span>
    </div>

    <a href="<?= BASE_URL ?>/produksi/detail?id=<?= (int)$o['id'] ?>"
       class="mt-auto block text-center py-2 rounded-xl text-xs font-semibold text-white
              bg-blue-600 hover:bg-blue-700 active:scale-95 transition shadow-sm shadow-blue-100">
        Lihat Produksi
    </a>
</div>
<?php endforeach; ?>
</div>
<?php endif; ?>

<?php
$content = ob_get_clean();
require_once __DIR__ . '/../../includes/header.php';
echo $content;
require_once __DIR__ . '/../../includes/footer.php';
