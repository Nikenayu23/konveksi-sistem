<?php
// pages/produksi/detail.php — Detail Produksi (Staff & Admin)
//
// PENTING: query di halaman ini secara eksplisit memilih kolom yang aman
// untuk staff. Kolom finansial pada `orders` dan `password_resi` pada
// `order_produksi` TIDAK PERNAH ikut di-SELECT di sini.
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
requireStaffOrAdmin();

$pdo = getDB();
$id  = (int)($_GET['id'] ?? 0);

if (!$id) { redirect(BASE_URL . '/produksi'); }

$stmtO = $pdo->prepare("
    SELECT
        o.id, o.kode_order, o.nama_produk, o.deskripsi, o.qty,
        o.tgl_masuk, o.tgl_deadline, o.tgl_selesai, o.status, o.has_sablon,
        o.size_list, o.design_files,
        c.nama AS customer_nama
    FROM orders o
    JOIN customers c ON o.customer_id = c.id
    WHERE o.id = ?
");
$stmtO->execute([$id]);
$order = $stmtO->fetch();
if (!$order) { redirect(BASE_URL . '/produksi'); }

// Kolom pengiriman yang aman untuk staff: TANPA password_resi
$stmtT = $pdo->prepare("
    SELECT
        id, order_id, tahap, status, catatan,
        nama_ekspedisi, kode_resi, updated_at, created_at
    FROM order_produksi
    WHERE order_id = ?
    ORDER BY FIELD(tahap,'potong','jahit','sablon','bordir','finishing','qc','packing','pengiriman')
");
$stmtT->execute([$id]);
$tahapMap = [];
foreach ($stmtT->fetchAll() as $r) {
    $tahapMap[$r['tahap']] = $r;
}

$urutanTahap = $order['has_sablon']
    ? ['potong','jahit','sablon','finishing','qc','packing','pengiriman']
    : ['potong','jahit','bordir','finishing','qc','packing','pengiriman'];

foreach ($urutanTahap as $t) {
    if (!isset($tahapMap[$t])) {
        $tahapMap[$t] = [
            'tahap' => $t, 'status' => 'belum', 'catatan' => '',
            'nama_ekspedisi' => null, 'kode_resi' => null, 'updated_at' => null
        ];
    }
}

$total   = count($urutanTahap);
$selesai = 0;
foreach ($urutanTahap as $t) {
    if (($tahapMap[$t]['status'] ?? 'belum') === 'selesai') $selesai++;
}
$persen = $total > 0 ? (int)round(($selesai / $total) * 100) : 0;

$sisaHari  = sisaHari($order['tgl_deadline']);
$terlambat = $persen < 100 && $sisaHari < 0;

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

$csrfToken = csrfToken();

$pageTitle      = 'Produksi - ' . $order['kode_order'];
$pageBreadcrumb = 'Update tahapan produksi order ini';

ob_start();
?>

<style>
@keyframes toastIn {
    0%   { opacity:0; transform: scale(0.82) translateY(20px); filter: blur(4px); }
    55%  { opacity:1; transform: scale(1.03) translateY(-3px); filter: blur(0); }
    100% { opacity:1; transform: scale(1)    translateY(0);    filter: blur(0); }
}
@keyframes toastOut {
    0%   { opacity:1; transform: scale(1)    translateY(0); }
    100% { opacity:0; transform: scale(0.9)  translateY(10px); }
}
@keyframes iconDrop {
    0%   { opacity:0; transform: scale(0.3) translateY(-8px); }
    60%  { opacity:1; transform: scale(1.2) translateY(2px);  }
    80%  { transform: scale(0.93); }
    100% { transform: scale(1); }
}
#toast-overlay { position: fixed; inset: 0; display:flex; align-items:center; justify-content:center; pointer-events:none; z-index:9999; }
#toast-card {
    opacity: 0; pointer-events: none; display:flex; flex-direction:column; align-items:center; gap:10px;
    padding: 24px 28px 20px; border-radius: 24px; min-width:200px; max-width:280px; text-align:center;
    backdrop-filter: blur(20px); -webkit-backdrop-filter: blur(20px);
}
#toast-card.show { animation: toastIn  0.4s cubic-bezier(0.22,1,0.36,1) forwards; }
#toast-card.hide { animation: toastOut 0.25s ease-in forwards; }
#toast-icon-ring { width:52px; height:52px; border-radius:50%; display:flex; align-items:center; justify-content:center; font-size:20px; }
#toast-icon-ring.pop { animation: iconDrop 0.42s cubic-bezier(0.34,1.56,0.64,1) 0.12s both; }
#toast-label  { font-size:14px; font-weight:700; letter-spacing:-0.02em; line-height:1.2; }
#toast-detail { font-size:12px; opacity:.65; line-height:1.45; }
#toast-card.t-success { background: rgba(6,78,59,.93);  color:#d1fae5; border:1px solid rgba(52,211,153,.2);  box-shadow:0 24px 64px rgba(6,78,59,.45); }
#toast-card.t-success #toast-icon-ring { background: rgba(52,211,153,.15); color:#34d399; }
#toast-card.t-error   { background: rgba(69,10,10,.93);  color:#fecaca; border:1px solid rgba(248,113,113,.2); box-shadow:0 24px 64px rgba(69,10,10,.45); }
#toast-card.t-error #toast-icon-ring   { background: rgba(248,113,113,.15); color:#f87171; }
#toast-card.t-ok      { background: rgba(15,23,42,.93);  color:#cbd5e1; border:1px solid rgba(100,116,139,.2); box-shadow:0 24px 64px rgba(15,23,42,.45); }
#toast-card.t-ok #toast-icon-ring      { background: rgba(100,116,139,.15); color:#94a3b8; }

@keyframes softPulse { 0%,100% { opacity:1; transform:scale(1); } 50% { opacity:.5; transform:scale(0.82); } }
.dot-proses { animation: softPulse 1.8s ease-in-out infinite; }
.step-card  { transition: box-shadow .15s, border-color .15s; }
.step-card:hover { box-shadow: 0 2px 12px rgba(0,0,0,.07); }
@keyframes shimmer { 0% { background-position: -200% center; } 100% { background-position: 200% center; } }
.bar-anim { background-size: 200% 100%; animation: shimmer 2s linear infinite; }

@media (max-width: 480px) {
    .hdr-row  { flex-direction: column; align-items: flex-start; gap: 8px; }
    .btn-row  { flex-direction: column; }
    #toast-card { min-width: 180px; max-width: calc(100vw - 40px); padding: 20px 20px 16px; }
}
</style>

<!-- HEADER -->
<div class="hdr-row flex items-center gap-3 mb-6">
    <a href="<?= BASE_URL ?>/produksi"
       class="flex-shrink-0 inline-flex items-center gap-1.5 text-xs font-medium
              text-gray-500 hover:text-gray-800 bg-white border border-gray-200
              rounded-xl px-3 py-2 transition hover:shadow-sm hover:border-gray-300">
        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/>
        </svg>
        Kembali
    </a>
    <div class="min-w-0">
        <h2 class="font-bold text-gray-900 text-base leading-tight truncate"><?= e($order['kode_order']) ?></h2>
        <p class="text-xs text-gray-400 mt-0.5 truncate">
            <?= e($order['nama_produk']) ?>
            &nbsp;·&nbsp;<span class="font-medium text-gray-500"><?= (int)$order['qty'] ?> pcs</span>
            &nbsp;·&nbsp;<?= e($order['customer_nama']) ?>
        </p>
    </div>
</div>

<!-- INFO PRODUKSI -->
<div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-5 mb-3">
    <div class="flex flex-wrap items-center gap-x-4 gap-y-1 mb-3 text-xs">
        <span class="text-gray-400">Deadline: <span class="font-semibold text-gray-700"><?= tglIndonesia($order['tgl_deadline']) ?></span></span>
        <?php if ($persen < 100 && $terlambat): ?>
            <span class="font-semibold px-2 py-0.5 rounded-full bg-red-100 text-red-700">Terlambat <?= abs($sisaHari) ?> hari</span>
        <?php elseif ($persen < 100 && $sisaHari <= 3): ?>
            <span class="font-semibold px-2 py-0.5 rounded-full bg-amber-100 text-amber-700">Deadline dekat (<?= $sisaHari ?> hari lagi)</span>
        <?php endif; ?>
    </div>
    <?php if (!empty($order['deskripsi'])): ?>
    <p class="text-xs text-gray-500 mb-2"><span class="font-medium text-gray-600">Deskripsi:</span> <?= e($order['deskripsi']) ?></p>
    <?php endif; ?>
    <?php
    $sizeList = json_decode($order['size_list'] ?? '[]', true);
    if (is_array($sizeList) && $sizeList):
    ?>
    <div class="flex flex-wrap gap-1.5 mb-1">
        <?php foreach ($sizeList as $s): ?>
        <span class="text-xs px-2 py-0.5 rounded-full bg-gray-100 text-gray-600 font-medium">
            <?= e($s['size'] ?? '') ?>: <?= (int)($s['qty'] ?? 0) ?>
        </span>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</div>

<!-- PROGRESS -->
<div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-5 mb-3">
    <div class="flex items-center justify-between mb-3">
        <span class="text-sm font-semibold text-gray-700">Progress Produksi</span>
        <div class="flex items-center gap-2">
            <?php if ($persen == 100): ?>
            <span class="text-xs font-semibold text-emerald-700 bg-emerald-50 border border-emerald-200 px-2.5 py-0.5 rounded-full">Selesai</span>
            <?php endif; ?>
            <span class="text-sm font-bold tabular-nums <?= $persen == 100 ? 'text-emerald-600' : 'text-blue-600' ?>"><?= $persen ?>%</span>
        </div>
    </div>
    <div class="w-full bg-gray-100 rounded-full overflow-hidden mb-3" style="height:6px">
        <div class="h-full rounded-full <?= $persen < 100 ? 'bar-anim' : '' ?>
                    <?= $persen == 100 ? 'bg-emerald-500' : 'bg-gradient-to-r from-blue-400 via-blue-600 to-blue-400' ?>"
             style="width:<?= $persen ?>%"></div>
    </div>
    <div class="flex items-center gap-1.5 flex-wrap">
        <?php foreach ($urutanTahap as $t):
            $s = $tahapMap[$t]['status'] ?? 'belum';
            $pc = match($s) {
                'selesai' => 'bg-emerald-100 text-emerald-700',
                'proses'  => 'bg-blue-100 text-blue-600',
                default   => 'bg-gray-100 text-gray-400',
            };
        ?>
        <span class="text-xs px-2 py-0.5 rounded-full font-medium <?= $pc ?>"><?= $labelTahap[$t]['icon'] ?></span>
        <?php endforeach; ?>
        <span class="text-xs text-gray-400 ml-0.5"><?= $selesai ?>/<?= $total ?></span>
    </div>
</div>

<!-- TAHAPAN -->
<div class="space-y-2 mb-5">
<?php foreach ($urutanTahap as $idx => $tahap):
    $row            = $tahapMap[$tahap];
    $status         = $row['status'];
    $catatan        = $row['catatan'] ?? '';
    $nama_ekspedisi = $row['nama_ekspedisi'] ?? '';
    $kode_resi      = $row['kode_resi'] ?? '';
    $updAt          = $row['updated_at'] ?? null;
    $info           = $labelTahap[$tahap];
    $isLast         = ($idx === count($urutanTahap) - 1);

    $bgCard   = match($status) { 'selesai' => 'bg-emerald-50 border-emerald-200', 'proses' => 'bg-blue-50 border-blue-200', default => 'bg-white border-gray-100' };
    $dotCls   = match($status) { 'selesai' => 'bg-emerald-500', 'proses' => 'bg-blue-500 dot-proses', default => 'bg-gray-300' };
    $badgeCls = match($status) { 'selesai' => 'bg-emerald-100 text-emerald-700', 'proses' => 'bg-blue-100 text-blue-600', default => 'bg-gray-100 text-gray-400' };
    $badgeLbl = match($status) { 'selesai' => 'Selesai', 'proses' => 'Sedang Proses', default => 'Belum' };
?>
<div class="step-card rounded-2xl border shadow-sm <?= $bgCard ?>">
    <div class="flex items-start gap-3 px-4 py-4">
        <div class="flex flex-col items-center gap-1 pt-1 flex-shrink-0" style="width:10px">
            <div class="w-2.5 h-2.5 rounded-full flex-shrink-0 <?= $dotCls ?>"></div>
            <?php if (!$isLast): ?>
            <div class="w-px flex-1" style="min-height:14px;background:<?= $status==='selesai' ? '#6ee7b7' : '#e5e7eb' ?>"></div>
            <?php endif; ?>
        </div>

        <div class="flex-1 min-w-0">
            <div class="flex items-center justify-between gap-2 mb-1 flex-wrap">
                <div class="flex items-center gap-2 flex-wrap">
                    <span class="text-sm leading-none"><?= $info['icon'] ?></span>
                    <span class="text-sm font-semibold text-gray-800"><?= $info['label'] ?></span>
                    <span class="text-xs px-2 py-0.5 rounded-full font-medium <?= $badgeCls ?>"><?= $badgeLbl ?></span>
                </div>
                <?php if ($updAt): ?>
                <span class="text-xs text-gray-400 tabular-nums flex-shrink-0"><?= date('d/m H:i', strtotime($updAt)) ?></span>
                <?php endif; ?>
            </div>

            <?php if ($catatan): ?>
            <p class="text-xs text-gray-500 italic mb-2">"<?= e($catatan) ?>"</p>
            <?php endif; ?>

            <?php if ($tahap === 'pengiriman' && ($nama_ekspedisi || $kode_resi)): ?>
            <div class="rounded-xl border border-gray-200 bg-white/60 p-3 mb-2.5 space-y-1.5">
                <?php if ($nama_ekspedisi): ?>
                <div class="text-xs text-gray-600"><span class="font-medium text-gray-700">Ekspedisi:</span> <?= e($nama_ekspedisi) ?></div>
                <?php endif; ?>
                <?php if ($kode_resi): ?>
                <div class="text-xs text-gray-600">
                    <span class="font-medium text-gray-700">Kode Resi:</span>
                    <code class="ml-1 bg-gray-100 text-gray-800 px-2 py-0.5 rounded-md font-mono text-xs"><?= e($kode_resi) ?></code>
                </div>
                <?php endif; ?>
            </div>
            <?php endif; ?>

            <?php if ($status !== 'selesai'): ?>
            <textarea id="catatan-<?= $tahap ?>" placeholder="Catatan produksi (opsional)..." rows="2"
                      class="w-full text-xs border border-gray-200 rounded-xl px-3 py-2 mb-2
                             resize-none bg-white/80 text-gray-700 placeholder-gray-300
                             focus:outline-none focus:ring-2 focus:ring-blue-400
                             focus:border-transparent transition"><?= e($catatan) ?></textarea>

            <?php if ($tahap === 'pengiriman'): ?>
            <div class="space-y-1.5 mb-2">
                <input type="text" id="ekspedisi-<?= $tahap ?>" placeholder="Nama ekspedisi (JNE, TIKI, Pos, dll)"
                       value="<?= e($nama_ekspedisi) ?>"
                       class="w-full text-xs border border-gray-200 rounded-xl px-3 py-2
                              bg-white/80 text-gray-700 placeholder-gray-300
                              focus:outline-none focus:ring-2 focus:ring-blue-400 focus:border-transparent transition">
                <input type="text" id="resi-<?= $tahap ?>" placeholder="Kode resi pengiriman"
                       value="<?= e($kode_resi) ?>"
                       class="w-full text-xs border border-gray-200 rounded-xl px-3 py-2
                              bg-white/80 text-gray-700 placeholder-gray-300
                              focus:outline-none focus:ring-2 focus:ring-blue-400 focus:border-transparent transition">
                <p class="text-xs text-gray-300">Password resi hanya dapat diisi/dilihat oleh admin.</p>
            </div>
            <?php endif; ?>

            <div class="btn-row flex gap-2">
                <?php if ($status === 'belum'): ?>
                <button type="button" onclick="updateTahap('<?= $tahap ?>', 'proses')"
                        class="flex-1 py-2 rounded-xl text-xs font-semibold text-white
                               bg-blue-600 hover:bg-blue-700 active:scale-95 transition shadow-sm shadow-blue-100">
                    Mulai Proses
                </button>
                <?php else: ?>
                <button type="button" onclick="updateTahap('<?= $tahap ?>', 'belum')"
                        class="btn-reset px-3 py-2 rounded-xl text-xs font-semibold
                               text-gray-600 border border-gray-200 hover:bg-gray-50 hover:border-gray-300 active:scale-95 transition">
                    ↩ Reset
                </button>
                <button type="button" onclick="updateTahap('<?= $tahap ?>', 'selesai')"
                        class="flex-1 py-2 rounded-xl text-xs font-semibold text-white
                               bg-emerald-600 hover:bg-emerald-700 active:scale-95 transition shadow-sm shadow-emerald-100">
                    ✓ Tandai Selesai
                </button>
                <?php endif; ?>
            </div>
            <?php else: ?>
            <button type="button" onclick="updateTahap('<?= $tahap ?>', 'proses')"
                    class="text-xs text-gray-400 hover:text-amber-600 transition mt-0.5 flex items-center gap-1">
                ↩ Buka kembali
            </button>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php endforeach; ?>
</div>

<!-- TOAST -->
<div id="toast-overlay">
    <div id="toast-card">
        <div id="toast-icon-ring"><span id="toast-glyph"></span></div>
        <div id="toast-label"></div>
        <div id="toast-detail"></div>
    </div>
</div>

<script>
var ORDER_ID   = <?= (int)$id ?>;
var CSRF_TOKEN = '<?= addslashes($csrfToken) ?>';
var BASE_URL   = '<?= addslashes(BASE_URL) ?>';

var _toastTimer = null;
var _TOAST_MS   = 2500;
var T = {
    success: { cls:'t-success', glyph:'✓', label:'Berhasil' },
    error:   { cls:'t-error',   glyph:'✕', label:'Gagal'    },
    ok:      { cls:'t-ok',      glyph:'ℹ', label:'Info'     },
};

function showToast(msg, type) {
    type = type || 'ok';
    var cfg = T[type] || T.ok;
    var card = document.getElementById('toast-card');
    var ring = document.getElementById('toast-icon-ring');
    var glyph = document.getElementById('toast-glyph');
    var lbl = document.getElementById('toast-label');
    var det = document.getElementById('toast-detail');
    if (_toastTimer) clearTimeout(_toastTimer);
    card.className = ''; ring.className = ''; void card.offsetWidth;
    glyph.textContent = cfg.glyph; lbl.textContent = cfg.label; det.textContent = msg;
    card.classList.add(cfg.cls, 'show'); ring.classList.add('pop');
    _toastTimer = setTimeout(function () {
        card.classList.remove('show'); card.classList.add('hide');
        setTimeout(function () { card.className = ''; }, 260);
    }, _TOAST_MS);
}

function updateTahap(tahap, status) {
    var el = document.getElementById('catatan-' + tahap);
    var catatan = el ? el.value : '';

    var fd = new FormData();
    fd.append('action', 'update_tahap');
    fd.append('csrf_token', CSRF_TOKEN);
    fd.append('order_id', ORDER_ID);
    fd.append('tahap', tahap);
    fd.append('status', status);
    fd.append('catatan', catatan);

    if (tahap === 'pengiriman') {
        var eks = document.getElementById('ekspedisi-' + tahap);
        var res = document.getElementById('resi-' + tahap);
        if (eks) fd.append('nama_ekspedisi', eks.value);
        if (res) fd.append('kode_resi', res.value);
        // Catatan: field password resi sengaja tidak ada di form staff/produksi,
        // sehingga tidak pernah dikirim dari sini.
    }

    fetch(BASE_URL + '/api/produksi', { method: 'POST', body: fd })
        .then(function (r) { return r.json(); })
        .then(function (d) {
            if (d.ok) {
                showToast(d.msg, 'success');
                setTimeout(function () { location.reload(); }, 900);
            } else {
                showToast(d.msg || 'Gagal menyimpan', 'error');
            }
        })
        .catch(function () { showToast('Kesalahan koneksi', 'error'); });
}
</script>

<?php
$content = ob_get_clean();
require_once __DIR__ . '/../../includes/header.php';
echo $content;
require_once __DIR__ . '/../../includes/footer.php';
