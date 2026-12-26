<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);
// pages/orders/produksi.php — Tracking Progress Produksi (Admin)
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
requireLogin();
requireAdmin();

$pdo = getDB();
$id  = (int)($_GET['id'] ?? 0);

if (!$id) { header('Location: ' . BASE_URL . '/orders'); exit; }

$stmtO = $pdo->prepare("SELECT o.*, c.nama as customer_nama FROM orders o JOIN customers c ON o.customer_id=c.id WHERE o.id=?");
$stmtO->execute([$id]);
$order = $stmtO->fetch();
if (!$order) { header('Location: ' . BASE_URL . '/orders'); exit; }

if (empty($order['track_token'])) {
    $token = bin2hex(random_bytes(24));
    $pdo->prepare("UPDATE orders SET track_token=? WHERE id=?")->execute([$token, $id]);
    $order['track_token'] = $token;
}

$stmtT = $pdo->prepare("SELECT * FROM order_produksi WHERE order_id=? ORDER BY FIELD(tahap,'potong','jahit','sablon','bordir','finishing','qc','packing','pengiriman')");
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
        $pdo->prepare("INSERT IGNORE INTO order_produksi (order_id, tahap, status) VALUES (?,?,?)")
            ->execute([$id, $t, 'belum']);
        $tahapMap[$t] = [
            'tahap' => $t, 'status' => 'belum', 'catatan' => '',
            'nama_ekspedisi' => null, 'kode_resi' => null,
            'password_resi' => null, 'updated_at' => null
        ];
    }
}

$total   = count($urutanTahap);
$selesai = 0;
foreach ($urutanTahap as $t) {
    if (($tahapMap[$t]['status'] ?? 'belum') === 'selesai') $selesai++;
}
$persen = $total > 0 ? round(($selesai / $total) * 100) : 0;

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

$trackUrl  = BASE_URL . '/track?token=' . $order['track_token'];
$csrfToken = csrfToken();

$pageTitle      = 'Progress Produksi - ' . $order['kode_order'];
$pageBreadcrumb = 'Update tahapan produksi per order';

ob_start();
?>

<style>
/* ══════════════════════════════════════
   TOAST — clean, modern, no progress bar
══════════════════════════════════════ */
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

#toast-overlay {
    position: fixed;
    inset: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    pointer-events: none;
    z-index: 9999;
}

/* Kartu utama */
#toast-card {
    opacity: 0;
    pointer-events: none;
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 10px;
    padding: 24px 28px 20px;
    border-radius: 24px;
    min-width: 200px;
    max-width: 280px;
    text-align: center;
    backdrop-filter: blur(20px);
    -webkit-backdrop-filter: blur(20px);
}
#toast-card.show { animation: toastIn  0.4s cubic-bezier(0.22,1,0.36,1) forwards; }
#toast-card.hide { animation: toastOut 0.25s ease-in forwards; }

/* Lingkaran ikon */
#toast-icon-ring {
    width: 52px;
    height: 52px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 20px;
}
#toast-icon-ring.pop { animation: iconDrop 0.42s cubic-bezier(0.34,1.56,0.64,1) 0.12s both; }

#toast-label {
    font-size: 14px;
    font-weight: 700;
    letter-spacing: -0.02em;
    line-height: 1.2;
}
#toast-detail {
    font-size: 12px;
    opacity: 0.65;
    line-height: 1.45;
}

/* ── Tema Success: hijau lembut ── */
#toast-card.t-success {
    background: rgba(6, 78, 59, 0.93);
    color: #d1fae5;
    border: 1px solid rgba(52,211,153,0.2);
    box-shadow: 0 24px 64px rgba(6,78,59,0.45), 0 0 0 1px rgba(52,211,153,0.08);
}
#toast-card.t-success #toast-icon-ring {
    background: rgba(52, 211, 153, 0.15);
    color: #34d399;
}

/* ── Tema Error: merah lembut ── */
#toast-card.t-error {
    background: rgba(69, 10, 10, 0.93);
    color: #fecaca;
    border: 1px solid rgba(248,113,113,0.2);
    box-shadow: 0 24px 64px rgba(69,10,10,0.45), 0 0 0 1px rgba(248,113,113,0.08);
}
#toast-card.t-error #toast-icon-ring {
    background: rgba(248, 113, 113, 0.15);
    color: #f87171;
}

/* ── Tema Info/Ok: biru gelap netral ── */
#toast-card.t-ok {
    background: rgba(15, 23, 42, 0.93);
    color: #cbd5e1;
    border: 1px solid rgba(100,116,139,0.2);
    box-shadow: 0 24px 64px rgba(15,23,42,0.45), 0 0 0 1px rgba(100,116,139,0.08);
}
#toast-card.t-ok #toast-icon-ring {
    background: rgba(100, 116, 139, 0.15);
    color: #94a3b8;
}

/* ══════════════════════════════════════
   MISC
══════════════════════════════════════ */
@keyframes softPulse {
    0%,100% { opacity:1; transform:scale(1);    }
    50%     { opacity:.5; transform:scale(0.82); }
}
.dot-proses { animation: softPulse 1.8s ease-in-out infinite; }

.step-card  { transition: box-shadow .15s, border-color .15s; }
.step-card:hover { box-shadow: 0 2px 12px rgba(0,0,0,.07); }

@keyframes shimmer {
    0%   { background-position: -200% center; }
    100% { background-position:  200% center; }
}
.bar-anim {
    background-size: 200% 100%;
    animation: shimmer 2s linear infinite;
}

/* ══════════════════════════════════════
   RESPONSIVE
══════════════════════════════════════ */
@media (max-width: 480px) {
    .hdr-row  { flex-direction: column; align-items: flex-start; gap: 8px; }
    .btn-row  { flex-direction: column; }
    .btn-row .btn-reset { width: 100%; text-align: center; }
    #toast-card { min-width: 180px; max-width: calc(100vw - 40px); padding: 20px 20px 16px; }
}
</style>

<!-- ══════════════════════════════════════
     HEADER
══════════════════════════════════════ -->
<div class="hdr-row flex items-center gap-3 mb-6">
    <a href="<?= BASE_URL ?>/orders/detail?id=<?= $order['id'] ?>"
       class="flex-shrink-0 inline-flex items-center gap-1.5 text-xs font-medium
              text-gray-500 hover:text-gray-800 bg-white border border-gray-200
              rounded-xl px-3 py-2 transition hover:shadow-sm hover:border-gray-300">
        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                  d="M10 19l-7-7m0 0l7-7m-7 7h18"/>
        </svg>
        Kembali
    </a>
    <div class="min-w-0">
        <h2 class="font-bold text-gray-900 text-base leading-tight truncate">
            <?= e($order['kode_order']) ?>
        </h2>
        <p class="text-xs text-gray-400 mt-0.5 truncate">
            <?= e($order['customer_nama']) ?>
            &nbsp;·&nbsp;<?= e($order['nama_produk']) ?>
            &nbsp;·&nbsp;<span class="font-medium text-gray-500"><?= $order['qty'] ?> pcs</span>
        </p>
    </div>
</div>

<!-- ══════════════════════════════════════
     PROGRESS
══════════════════════════════════════ -->
<div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-5 mb-3">
    <div class="flex items-center justify-between mb-3">
        <span class="text-sm font-semibold text-gray-700">Progress Produksi</span>
        <div class="flex items-center gap-2">
            <?php if ($persen == 100): ?>
            <span class="text-xs font-semibold text-emerald-700 bg-emerald-50
                         border border-emerald-200 px-2.5 py-0.5 rounded-full">
                Selesai
            </span>
            <?php endif; ?>
            <span class="text-sm font-bold tabular-nums
                         <?= $persen == 100 ? 'text-emerald-600' : 'text-blue-600' ?>">
                <?= $persen ?>%
            </span>
        </div>
    </div>

    <div class="w-full bg-gray-100 rounded-full overflow-hidden mb-3" style="height:6px">
        <div class="h-full rounded-full <?= $persen < 100 ? 'bar-anim' : '' ?>
                    <?= $persen == 100
                        ? 'bg-emerald-500'
                        : 'bg-gradient-to-r from-blue-400 via-blue-600 to-blue-400' ?>"
             style="width:<?= $persen ?>%"></div>
    </div>

    <!-- Mini pill indicators -->
    <div class="flex items-center gap-1.5 flex-wrap">
        <?php foreach ($urutanTahap as $t):
            $s = $tahapMap[$t]['status'] ?? 'belum';
            $pc = match($s) {
                'selesai' => 'bg-emerald-100 text-emerald-700',
                'proses'  => 'bg-blue-100 text-blue-600',
                default   => 'bg-gray-100 text-gray-400',
            };
        ?>
        <span class="text-xs px-2 py-0.5 rounded-full font-medium <?= $pc ?>">
            <?= $labelTahap[$t]['icon'] ?>
        </span>
        <?php endforeach; ?>
        <span class="text-xs text-gray-400 ml-0.5"><?= $selesai ?>/<?= $total ?></span>
    </div>
</div>

<!-- ══════════════════════════════════════
     TOGGLE JENIS PRODUK
══════════════════════════════════════ -->
<div class="bg-white rounded-2xl border border-gray-100 shadow-sm px-5 py-4 mb-3">
    <div class="flex items-center justify-between gap-4">
        <div class="min-w-0">
            <p class="text-sm font-semibold text-gray-700 mb-0.5">Jenis Produk</p>
            <p class="text-xs text-gray-400">
                <?php if ($order['has_sablon']): ?>
                    🖨️ <span class="font-medium text-gray-600">Kaos</span>
                    <span class="text-gray-300 mx-1">·</span> ada tahap Sablon
                <?php else: ?>
                    🪡 <span class="font-medium text-gray-600">Kemeja / Jaket / Jas</span>
                    <span class="text-gray-300 mx-1">·</span> ada tahap Bordir
                <?php endif; ?>
            </p>
            <p class="text-xs text-gray-300 mt-1">ON = Kaos &nbsp;·&nbsp; OFF = Kemeja/Jaket/Jas</p>
        </div>
        <button id="btn-toggle-sablon"
                type="button"
                onclick="toggleSablon()"
                data-active="<?= $order['has_sablon'] ? '1' : '0' ?>"
                style="width:48px;height:26px;flex-shrink:0"
                class="relative inline-flex items-center rounded-full border-0
                       transition-colors duration-200 focus:outline-none
                       focus:ring-2 focus:ring-offset-1 focus:ring-blue-400
                       <?= $order['has_sablon'] ? 'bg-blue-600' : 'bg-gray-200' ?>">
            <span id="toggle-dot"
                  style="width:20px;height:20px"
                  class="inline-block rounded-full bg-white shadow-sm transform
                         transition-transform duration-200
                         <?= $order['has_sablon'] ? 'translate-x-6' : 'translate-x-1' ?>">
            </span>
        </button>
    </div>
</div>

<!-- ══════════════════════════════════════
     TAHAPAN
══════════════════════════════════════ -->
<div class="space-y-2 mb-5">
<?php foreach ($urutanTahap as $idx => $tahap):
    $row            = $tahapMap[$tahap] ?? ['status'=>'belum','catatan'=>'','nama_ekspedisi'=>null,'kode_resi'=>null,'password_resi'=>null,'updated_at'=>null];
    $status         = $row['status'];
    $catatan        = $row['catatan'] ?? '';
    $nama_ekspedisi = $row['nama_ekspedisi'] ?? '';
    $kode_resi      = $row['kode_resi'] ?? '';
    $password_resi  = $row['password_resi'] ?? '';
    $updAt          = $row['updated_at'] ?? null;
    $info           = $labelTahap[$tahap];
    $isLast         = ($idx === count($urutanTahap) - 1);

    $bgCard   = match($status) {
        'selesai' => 'bg-emerald-50 border-emerald-200',
        'proses'  => 'bg-blue-50 border-blue-200',
        default   => 'bg-white border-gray-100',
    };
    $dotCls   = match($status) {
        'selesai' => 'bg-emerald-500',
        'proses'  => 'bg-blue-500 dot-proses',
        default   => 'bg-gray-300',
    };
    $badgeCls = match($status) {
        'selesai' => 'bg-emerald-100 text-emerald-700',
        'proses'  => 'bg-blue-100 text-blue-600',
        default   => 'bg-gray-100 text-gray-400',
    };
    $badgeLbl = match($status) { 'selesai'=>'Selesai', 'proses'=>'Proses', default=>'Belum' };
?>
<div class="step-card rounded-2xl border shadow-sm <?= $bgCard ?>">
    <div class="flex items-start gap-3 px-4 py-4">

        <!-- Dot + connector -->
        <div class="flex flex-col items-center gap-1 pt-1 flex-shrink-0" style="width:10px">
            <div class="w-2.5 h-2.5 rounded-full flex-shrink-0 <?= $dotCls ?>"></div>
            <?php if (!$isLast): ?>
            <div class="w-px flex-1" style="min-height:14px;background:<?= $status==='selesai' ? '#6ee7b7' : '#e5e7eb' ?>"></div>
            <?php endif; ?>
        </div>

        <!-- Content -->
        <div class="flex-1 min-w-0">

            <!-- Header -->
            <div class="flex items-center justify-between gap-2 mb-1 flex-wrap">
                <div class="flex items-center gap-2 flex-wrap">
                    <span class="text-sm leading-none"><?= $info['icon'] ?></span>
                    <span class="text-sm font-semibold text-gray-800"><?= $info['label'] ?></span>
                    <span class="text-xs px-2 py-0.5 rounded-full font-medium <?= $badgeCls ?>">
                        <?= $badgeLbl ?>
                    </span>
                </div>
                <?php if ($updAt): ?>
                <span class="text-xs text-gray-400 tabular-nums flex-shrink-0">
                    <?= date('d/m H:i', strtotime($updAt)) ?>
                </span>
                <?php endif; ?>
            </div>

            <!-- Catatan -->
            <?php if ($catatan): ?>
            <p class="text-xs text-gray-500 italic mb-2">"<?= e($catatan) ?>"</p>
            <?php endif; ?>

            <!-- Info pengiriman tersimpan -->
            <?php if ($tahap === 'pengiriman' && ($nama_ekspedisi || $kode_resi)): ?>
            <div class="rounded-xl border border-gray-200 bg-white/60 p-3 mb-2.5 space-y-1.5">
                <?php if ($nama_ekspedisi): ?>
                <div class="text-xs text-gray-600">
                    <span class="font-medium text-gray-700">Ekspedisi:</span>
                    <?= e($nama_ekspedisi) ?>
                </div>
                <?php endif; ?>
                <?php if ($kode_resi): ?>
                <div class="text-xs text-gray-600">
                    <span class="font-medium text-gray-700">Kode Resi:</span>
                    <code class="ml-1 bg-gray-100 text-gray-800 px-2 py-0.5 rounded-md font-mono text-xs">
                        <?= e($kode_resi) ?>
                    </code>
                </div>
                <?php endif; ?>
                <?php if ($password_resi): ?>
                <div class="text-xs text-gray-500">
                    <span class="font-medium text-gray-700">Password Resi:</span>
                    <code class="ml-1 bg-gray-100 text-gray-700 px-2 py-0.5 rounded-md font-mono text-xs">
                        ••••••••
                    </code>
                    <span class="text-gray-400 ml-1">(tersimpan)</span>
                </div>
                <?php endif; ?>
            </div>
            <?php endif; ?>

            <!-- Form input -->
            <?php if ($status !== 'selesai'): ?>

            <textarea id="catatan-<?= $tahap ?>"
                      placeholder="Catatan (opsional)..."
                      rows="2"
                      class="w-full text-xs border border-gray-200 rounded-xl px-3 py-2 mb-2
                             resize-none bg-white/80 text-gray-700 placeholder-gray-300
                             focus:outline-none focus:ring-2 focus:ring-blue-400
                             focus:border-transparent transition"><?= e($catatan) ?></textarea>

            <?php if ($tahap === 'pengiriman'): ?>
            <div class="space-y-1.5 mb-2">
                <input type="text" id="ekspedisi-<?= $tahap ?>"
                       placeholder="Nama ekspedisi (JNE, TIKI, Pos, dll)"
                       value="<?= e($nama_ekspedisi) ?>"
                       class="w-full text-xs border border-gray-200 rounded-xl px-3 py-2
                              bg-white/80 text-gray-700 placeholder-gray-300
                              focus:outline-none focus:ring-2 focus:ring-blue-400
                              focus:border-transparent transition">
                <input type="text" id="resi-<?= $tahap ?>"
                       placeholder="Kode resi pengiriman"
                       value="<?= e($kode_resi) ?>"
                       class="w-full text-xs border border-gray-200 rounded-xl px-3 py-2
                              bg-white/80 text-gray-700 placeholder-gray-300
                              focus:outline-none focus:ring-2 focus:ring-blue-400
                              focus:border-transparent transition">
                <input type="password" id="password-<?= $tahap ?>"
                       placeholder="Password resi (opsional)"
                       value="<?= e($password_resi) ?>"
                       class="w-full text-xs border border-gray-200 rounded-xl px-3 py-2
                              bg-white/80 text-gray-700 placeholder-gray-300
                              focus:outline-none focus:ring-2 focus:ring-blue-400
                              focus:border-transparent transition">
            </div>
            <?php endif; ?>

            <div class="btn-row flex gap-2">
                <?php if ($status === 'belum'): ?>
                <button type="button"
                        onclick="updateTahap('<?= $tahap ?>', 'proses')"
                        class="flex-1 py-2 rounded-xl text-xs font-semibold text-white
                               bg-blue-600 hover:bg-blue-700 active:scale-95 transition
                               shadow-sm shadow-blue-100">
                    Mulai Proses
                </button>
                <?php else: ?>
                <button type="button"
                        onclick="updateTahap('<?= $tahap ?>', 'belum')"
                        class="btn-reset px-3 py-2 rounded-xl text-xs font-semibold
                               text-gray-600 border border-gray-200
                               hover:bg-gray-50 hover:border-gray-300 active:scale-95 transition">
                    ↩ Reset
                </button>
                <button type="button"
                        onclick="updateTahap('<?= $tahap ?>', 'selesai')"
                        class="flex-1 py-2 rounded-xl text-xs font-semibold text-white
                               bg-emerald-600 hover:bg-emerald-700 active:scale-95 transition
                               shadow-sm shadow-emerald-100">
                    ✓ Tandai Selesai
                </button>
                <?php endif; ?>
            </div>

            <?php else: ?>
            <button type="button"
                    onclick="updateTahap('<?= $tahap ?>', 'proses')"
                    class="text-xs text-gray-400 hover:text-amber-600 transition mt-0.5
                           flex items-center gap-1">
                ↩ Buka kembali
            </button>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php endforeach; ?>
</div>

<!-- ══════════════════════════════════════
     LINK TRACKING
══════════════════════════════════════ -->
<div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-5">
    <div class="flex items-center gap-2 mb-1">
        <span class="text-base">🔗</span>
        <p class="text-sm font-semibold text-gray-700">Link Tracking untuk Customer</p>
    </div>
    <p class="text-xs text-gray-400 mb-3">
        Bagikan link ini agar pelanggan bisa memantau progress ordernya.
    </p>
    <div class="flex gap-2">
        <input type="text" id="track-url" value="<?= $trackUrl ?>" readonly
               class="flex-1 min-w-0 text-xs border border-gray-200 rounded-xl px-3 py-2
                      bg-gray-50 text-gray-500 focus:outline-none cursor-text">
        <button type="button" onclick="copyLink()"
                class="flex-shrink-0 px-4 py-2 bg-blue-700 hover:bg-blue-800
                       active:scale-95 text-white rounded-xl text-xs font-semibold
                       transition shadow-sm whitespace-nowrap">
            📋 Salin
        </button>
    </div>
    <a href="<?= $trackUrl ?>" target="_blank"
       class="mt-2 inline-flex items-center gap-1 text-xs text-blue-600
              hover:text-blue-800 hover:underline transition">
        Buka preview →
    </a>
</div>

<!-- ══════════════════════════════════════
     TOAST — tengah layar, NO progress bar
══════════════════════════════════════ -->
<div id="toast-overlay">
    <div id="toast-card">
        <div id="toast-icon-ring">
            <span id="toast-glyph"></span>
        </div>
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
    var cfg   = T[type] || T.ok;
    var card  = document.getElementById('toast-card');
    var ring  = document.getElementById('toast-icon-ring');
    var glyph = document.getElementById('toast-glyph');
    var lbl   = document.getElementById('toast-label');
    var det   = document.getElementById('toast-detail');

    if (_toastTimer) clearTimeout(_toastTimer);

    /* hard reset — paksa reflow */
    card.className = '';
    ring.className = '';
    void card.offsetWidth;

    glyph.textContent = cfg.glyph;
    lbl.textContent   = cfg.label;
    det.textContent   = msg;

    card.classList.add(cfg.cls, 'show');
    ring.classList.add('pop');

    _toastTimer = setTimeout(function () {
        card.classList.remove('show');
        card.classList.add('hide');
        setTimeout(function () { card.className = ''; }, 260);
    }, _TOAST_MS);
}

function updateTahap(tahap, status) {
    var el      = document.getElementById('catatan-' + tahap);
    var catatan = el ? el.value : '';

    var fd = new FormData();
    fd.append('action',     'update_tahap');
    fd.append('csrf_token', CSRF_TOKEN);
    fd.append('order_id',   ORDER_ID);
    fd.append('tahap',      tahap);
    fd.append('status',     status);
    fd.append('catatan',    catatan);

    if (tahap === 'pengiriman') {
        var eks = document.getElementById('ekspedisi-pengiriman');
        var res = document.getElementById('resi-pengiriman');
        var pwd = document.getElementById('password-pengiriman');
        if (eks) fd.append('nama_ekspedisi', eks.value);
        if (res) fd.append('kode_resi',      res.value);
        if (pwd) fd.append('password_resi',  pwd.value);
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

function toggleSablon() {
    var btn  = document.getElementById('btn-toggle-sablon');
    var next = btn.dataset.active === '1' ? 0 : 1;

    var fd = new FormData();
    fd.append('action',     'toggle_sablon');
    fd.append('csrf_token', CSRF_TOKEN);
    fd.append('order_id',   ORDER_ID);
    fd.append('has_sablon', next);

    fetch(BASE_URL + '/api/produksi', { method: 'POST', body: fd })
        .then(function (r) { return r.json(); })
        .then(function (d) {
            if (d.ok) {
                showToast(next ? 'Mode Kaos (Sablon) aktif' : 'Mode Kemeja/Jas (Bordir) aktif', 'ok');
                setTimeout(function () { location.reload(); }, 900);
            } else {
                showToast(d.msg || 'Gagal mengubah jenis produk', 'error');
            }
        })
        .catch(function () { showToast('Kesalahan koneksi', 'error'); });
}

function copyLink() {
    var inp  = document.getElementById('track-url');
    inp.select();
    inp.setSelectionRange(0, 99999);
    var ok   = function () { showToast('Link berhasil disalin!', 'success'); };
    var fail = function () { showToast('Gagal menyalin, salin manual ya', 'error'); };
    try {
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(inp.value).then(ok).catch(fail);
        } else {
            document.execCommand('copy') ? ok() : fail();
        }
    } catch (e) { fail(); }
}
</script>

<?php
$content = ob_get_clean();
require_once __DIR__ . '/../../includes/header.php';
echo $content;
require_once __DIR__ . '/../../includes/footer.php';