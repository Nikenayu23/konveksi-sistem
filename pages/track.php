<?php
// ✅ Semua PHP logic di paling atas, sebelum HTML apapun
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';

$token = trim($_GET['token'] ?? '');

if (!$token) {
    http_response_code(404);
    echo '<!DOCTYPE html><html><body><div class="flex items-center justify-center min-h-screen"><p class="text-gray-400">Link tidak valid.</p></div></body></html>';
    exit;
}

$pdo = getDB();

$stmt = $pdo->prepare("SELECT o.*, c.nama as customer_nama FROM orders o JOIN customers c ON o.customer_id=c.id WHERE o.track_token=?");
$stmt->execute([$token]);
$order = $stmt->fetch();

if (!$order) {
    http_response_code(404);
    echo '<!DOCTYPE html><html><body><div class="flex items-center justify-center min-h-screen"><p class="text-gray-400">Order tidak ditemukan.</p></div></body></html>';
    exit;
}

$stmtT = $pdo->prepare("SELECT * FROM order_produksi WHERE order_id=? ORDER BY FIELD(tahap,'potong','jahit','sablon','bordir','finishing','qc','packing','pengiriman')");
$stmtT->execute([$order['id']]);
$tahapMap = [];
foreach ($stmtT->fetchAll() as $r) {
    $tahapMap[$r['tahap']] = $r;
}

$urutanTahap = $order['has_sablon']
    ? ['potong','jahit','sablon','finishing','qc','packing','pengiriman']
    : ['potong','jahit','bordir','finishing','qc','packing','pengiriman'];

$labelTahap = [
    'potong'    => ['label' => 'Potong Bahan',   'icon' => '✂️',  'desc' => 'Kain dipotong sesuai pola'],
    'jahit'     => ['label' => 'Jahit',           'icon' => '🧵',  'desc' => 'Potongan dijahit menjadi produk'],
    'sablon'    => ['label' => 'Sablon / Print',  'icon' => '🖨️', 'desc' => 'Desain dicetak pada produk'],
    'bordir'    => ['label' => 'Bordir',          'icon' => '🪡',  'desc' => 'Motif dibordir pada produk'],
    'finishing' => ['label' => 'Finishing',        'icon' => '✨',  'desc' => 'Rapikan, gunting benang, setrika'],
    'qc'        => ['label' => 'Quality Control', 'icon' => '🔍',  'desc' => 'Pemeriksaan kualitas produk'],
    'packing'   => ['label' => 'Packing',          'icon' => '📦',  'desc' => 'Dikemas dan siap dikirim'],
    'pengiriman'=> ['label' => 'Pengiriman',       'icon' => '🚚',  'desc' => 'Dalam perjalanan ke alamat Anda'],
];

$total    = count($urutanTahap);
$selesai  = 0;
$aktifIdx = -1;
foreach ($urutanTahap as $idx => $t) {
    if (($tahapMap[$t]['status'] ?? 'belum') === 'selesai') $selesai++;
    if ($aktifIdx === -1 && ($tahapMap[$t]['status'] ?? 'belum') === 'proses') $aktifIdx = $idx;
}
$persen  = $total > 0 ? round(($selesai / $total) * 100) : 0;
$allDone = $persen === 100;

$badgeMap = [
    'pending' => ['text' => 'Menunggu',   'cls' => 'bg-amber-100 text-amber-700'],
    'proses'  => ['text' => 'Diproses',   'cls' => 'bg-blue-100 text-blue-700'],
    'selesai' => ['text' => 'Selesai',    'cls' => 'bg-emerald-100 text-emerald-700'],
    'lunas'   => ['text' => 'Lunas',      'cls' => 'bg-emerald-100 text-emerald-700'],
    'batal'   => ['text' => 'Dibatalkan', 'cls' => 'bg-red-100 text-red-700'],
];
$badge = $badgeMap[$order['status']] ?? ['text' => ucfirst($order['status']), 'cls' => 'bg-gray-100 text-gray-600'];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Track Order - <?= TOKO_NAMA ?></title>
    <!-- ✅ Favicon pakai BASE_URL, aman karena config sudah di-load -->
    <link rel="icon" type="image/x-icon"  href="<?= BASE_URL ?>/assets/images/favicon.ico">
    <link rel="icon" type="image/png" sizes="32x32" href="<?= BASE_URL ?>/assets/images/favicon-32x32.png">
    <link rel="icon" type="image/png" sizes="16x16" href="<?= BASE_URL ?>/assets/images/favicon-16x16.png">
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap');
        body { font-family: 'Plus Jakarta Sans', sans-serif; }
        @keyframes pulse-ring {
            0%, 100% { box-shadow: 0 0 0 0 rgba(59,130,246,0.4); }
            50%       { box-shadow: 0 0 0 8px rgba(59,130,246,0); }
        }
        .pulse-ring { animation: pulse-ring 2s infinite; }

        /* Toast notification */
        @keyframes slideUp {
            from {
                opacity: 0;
                transform: translateY(20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        .toast {
            animation: slideUp 0.3s ease;
        }
    </style>
</head>
<body class="bg-gray-50 min-h-screen">

<div class="max-w-md mx-auto px-4 py-8">

    <!-- Header Brand -->
    <div class="text-center mb-6">
        <div class="inline-flex items-center justify-center w-16 h-16 rounded-2xl mb-3 overflow-hidden shadow-sm border border-gray-100">
            <img src="<?= BASE_URL ?>/assets/images/logo.jpeg"
                 alt="<?= TOKO_NAMA ?>"
                 class="w-full h-full object-contain">
        </div>
        <h1 class="text-lg font-extrabold text-gray-800"><?= TOKO_NAMA ?></h1>
        <p class="text-xs text-gray-400">Tracking Progress Produksi</p>
    </div>

    <!-- Order Info Card -->
    <div class="bg-white rounded-3xl border border-gray-100 shadow-sm p-5 mb-5">
        <div class="flex items-start justify-between mb-3">
            <div>
                <p class="text-xs text-gray-400 mb-0.5">Kode Order</p>
                <p class="font-extrabold text-gray-800 text-lg"><?= e($order['kode_order']) ?></p>
            </div>
            <span class="px-3 py-1 rounded-full text-xs font-semibold <?= $badge['cls'] ?>">
                <?= $badge['text'] ?>
            </span>
        </div>
        <div class="grid grid-cols-2 gap-3 text-sm">
            <div>
                <p class="text-xs text-gray-400">Pelanggan</p>
                <p class="font-semibold text-gray-700"><?= e($order['customer_nama']) ?></p>
            </div>
            <div>
                <p class="text-xs text-gray-400">Produk</p>
                <p class="font-semibold text-gray-700"><?= e($order['nama_produk']) ?></p>
            </div>
            <div>
                <p class="text-xs text-gray-400">Jumlah</p>
                <p class="font-semibold text-gray-700"><?= $order['qty'] ?> pcs</p>
            </div>
            <div>
                <p class="text-xs text-gray-400">Deadline</p>
                <p class="font-semibold text-gray-700"><?= tglIndonesia($order['tgl_deadline']) ?></p>
            </div>
        </div>
    </div>

    <!-- Progress Bar -->
    <div class="bg-white rounded-3xl border border-gray-100 shadow-sm p-5 mb-5">
        <div class="flex items-center justify-between mb-2">
            <p class="text-sm font-bold text-gray-700">Progress Keseluruhan</p>
            <p class="text-sm font-extrabold <?= $allDone ? 'text-emerald-600' : 'text-blue-700' ?>"><?= $persen ?>%</p>
        </div>
        <div class="w-full bg-gray-100 rounded-full h-3 overflow-hidden">
            <div class="h-3 rounded-full transition-all duration-700 <?= $allDone ? 'bg-emerald-500' : 'bg-blue-600' ?>"
                 style="width: <?= $persen ?>%"></div>
        </div>
        <?php if ($allDone): ?>
            <p class="text-xs text-emerald-600 font-semibold mt-2">🎉 Produksi selesai! Order siap dikirim.</p>
        <?php else: ?>
            <p class="text-xs text-gray-400 mt-2"><?= $selesai ?> dari <?= $total ?> tahap telah selesai</p>
        <?php endif; ?>
    </div>

    <!-- Timeline Tahapan -->
    <div class="bg-white rounded-3xl border border-gray-100 shadow-sm p-5 mb-6">
        <p class="text-sm font-bold text-gray-700 mb-5">Tahapan Produksi</p>

        <div class="relative">
            <div class="absolute left-5 top-3 bottom-3 w-0.5 bg-gray-100 z-0"></div>

            <div class="space-y-3">
            <?php foreach ($urutanTahap as $idx => $tahap):
                $row    = $tahapMap[$tahap] ?? ['status' => 'belum', 'catatan' => '', 'nama_ekspedisi' => null, 'kode_resi' => null, 'password_resi' => null, 'updated_at' => null];
                $status = $row['status'];
                $info   = $labelTahap[$tahap];
                $updAt  = $row['updated_at'] ?? null;
                $cat    = $row['catatan'] ?? '';
                $nama_ekspedisi = $row['nama_ekspedisi'] ?? '';
                $kode_resi = $row['kode_resi'] ?? '';
                $password_resi = $row['password_resi'] ?? '';
            ?>
            <div class="relative flex items-start gap-4 z-10">
                <!-- Icon circle -->
                <div class="flex-shrink-0 w-10 h-10 rounded-full flex items-center justify-center text-base
                    <?= $status === 'selesai' ? 'bg-emerald-500 shadow-md'
                      : ($status === 'proses'  ? 'bg-blue-600 shadow-md pulse-ring'
                      : 'bg-gray-100') ?>">
                    <?php if ($status === 'selesai'): ?>
                        <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/>
                        </svg>
                    <?php elseif ($status === 'proses'): ?>
                        <span class="text-white text-sm"><?= $info['icon'] ?></span>
                    <?php else: ?>
                        <span class="text-gray-400 text-sm"><?= $info['icon'] ?></span>
                    <?php endif; ?>
                </div>

                <!-- Content -->
                <div class="flex-1 pt-1">
                    <div class="flex items-center justify-between">
                        <p class="font-semibold text-sm
                            <?= $status === 'selesai' ? 'text-emerald-700'
                              : ($status === 'proses'  ? 'text-blue-700'
                              : 'text-gray-400') ?>">
                            <?= $info['label'] ?>
                        </p>
                        <?php if ($status === 'proses'): ?>
                            <span class="text-xs bg-blue-100 text-blue-700 px-2 py-0.5 rounded-full font-semibold">Sedang dikerjakan</span>
                        <?php elseif ($status === 'selesai' && $updAt): ?>
                            <span class="text-xs text-gray-400"><?= date('d/m H:i', strtotime($updAt)) ?></span>
                        <?php endif; ?>
                    </div>
                    <p class="text-xs text-gray-400 mt-0.5"><?= $info['desc'] ?></p>
                    
                    <!-- Catatan tahapan -->
                    <?php if ($cat): ?>
                        <p class="text-xs text-gray-500 mt-1 bg-gray-50 rounded-lg px-3 py-1.5 italic">"<?= e($cat) ?>"</p>
                    <?php endif; ?>

                    <!-- Info Pengiriman (Hanya tampil di tahap pengiriman jika ada data) -->
                    <?php if ($tahap === 'pengiriman' && ($status === 'selesai' || $status === 'proses') && ($nama_ekspedisi || $kode_resi)): ?>
                    <div class="mt-2 bg-gradient-to-r from-blue-50 to-cyan-50 rounded-lg p-3 border border-blue-100">
                        <p class="text-xs font-semibold text-blue-900 mb-2">📍 Detail Pengiriman</p>
                        
                        <?php if ($nama_ekspedisi): ?>
                        <div class="mb-2">
                            <p class="text-xs text-gray-500">Ekspedisi</p>
                            <p class="text-sm font-semibold text-gray-800"><?= e($nama_ekspedisi) ?></p>
                        </div>
                        <?php endif; ?>

                        <?php if ($kode_resi): ?>
                        <div class="mb-2">
                            <p class="text-xs text-gray-500">Nomor Resi</p>
                            <p class="text-sm font-mono font-bold text-blue-700 bg-white rounded px-2 py-1 border border-blue-200"><?= e($kode_resi) ?></p>
                        </div>
                        <?php endif; ?>

                        <?php if ($password_resi): ?>
                        <div class="mb-2">
                            <p class="text-xs text-gray-500">Password Resi</p>
                            <p class="text-sm font-mono text-gray-600">
                                <span class="inline-block bg-white rounded px-2 py-1 border border-gray-200">••••••••</span>
                            </p>
                            <p class="text-xs text-gray-400 mt-1">Password tersimpan di sistem kami</p>
                        </div>
                        <?php endif; ?>
                    </div>
                    <?php elseif ($tahap === 'pengiriman' && $status === 'belum'): ?>
                    <p class="text-xs text-gray-400 mt-1 italic">Menunggu tahap sebelumnya selesai...</p>
                    <?php endif; ?>
                </div>
            </div>
            <?php endforeach; ?>
            </div>
        </div>
    </div>

    <!-- Shipping Info Card (Jika ada data pengiriman) -->
    <?php 
    $pengirimanRow = $tahapMap['pengiriman'] ?? null;
    if ($pengirimanRow && ($pengirimanRow['nama_ekspedisi'] || $pengirimanRow['kode_resi'])): 
    ?>
    <div class="bg-gradient-to-r from-emerald-50 to-teal-50 rounded-3xl border border-emerald-200 shadow-sm p-5 mb-5">
        <div class="flex items-start gap-3">
            <div class="text-2xl">🚚</div>
            <div class="flex-1">
                <p class="font-bold text-emerald-900 text-sm mb-1">Status Pengiriman</p>
                <p class="text-xs text-emerald-700 mb-2">Order Anda sedang dalam perjalanan</p>
                
                <?php if ($pengirimanRow['nama_ekspedisi']): ?>
                <p class="text-xs text-emerald-600 mb-1">
                    <strong>Kurir:</strong> <?= e($pengirimanRow['nama_ekspedisi']) ?>
                </p>
                <?php endif; ?>
                
                <?php if ($pengirimanRow['kode_resi']): ?>
                <p class="text-xs text-emerald-600 mb-3">
                    <strong>Resi:</strong> 
                    <code class="bg-white rounded px-1.5 py-0.5"><?= e($pengirimanRow['kode_resi']) ?></code>
                </p>

                <button onclick="salinResi('<?= e($pengirimanRow['kode_resi']) ?>')"
                        class="text-xs bg-emerald-600 hover:bg-emerald-700 text-white px-3 py-2 rounded-lg font-semibold transition">
                    📋 Salin Kode Resi
                </button>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- Footer -->
    <div class="text-center">
        <p class="text-xs text-gray-300 mt-1">Affortebel Konveksi &copy; <?= date('Y') ?></p>
    </div>

</div>

<!-- Toast Notification -->
<div id="toast" class="fixed bottom-4 left-4 right-4 max-w-sm mx-auto bg-gray-900 text-white px-4 py-3 rounded-lg shadow-lg hidden toast">
    <div class="flex items-center gap-2">
        <span id="toastIcon">✓</span>
        <span id="toastMessage">Berhasil</span>
    </div>
</div>

<!-- Script untuk salin resi -->
<script>
function salinResi(resi) {
    // Copy ke clipboard
    navigator.clipboard.writeText(resi).then(function() {
        // Tampilkan toast
        showToast('📋 Kode resi berhasil disalin');
    }).catch(function(err) {
        // Fallback untuk browser lama
        var textarea = document.createElement('textarea');
        textarea.value = resi;
        document.body.appendChild(textarea);
        textarea.select();
        document.execCommand('copy');
        document.body.removeChild(textarea);
        showToast('📋 Kode resi berhasil disalin');
    });
}

function showToast(message) {
    var toast = document.getElementById('toast');
    document.getElementById('toastMessage').textContent = message;
    
    toast.classList.remove('hidden');
    
    setTimeout(function() {
        toast.classList.add('hidden');
    }, 2000);
}

function cekResi(ekspedisi, resi) {
    const tracking_urls = {
        'JNE': 'https://www.jne.co.id/tracking/trace.html?number=' + resi,
        'TIKI': 'https://www.tiki.id/tracking/?awb=' + resi,
        'POS': 'https://www.posindonesia.co.id/en/tracking?number=' + resi,
        'GOJEK': 'https://www.goshipx.com/track?waybill_id=' + resi,
        'GRAB': 'https://grabexpress.com/id/en/tracking?tracking_id=' + resi,
        'SAP': 'https://www.sapexpress.co.id/tracking/?waybill=' + resi,
        'ANTERAJA': 'https://www.anteraja.id/tracking?no_resi=' + resi,
    };

    const url = tracking_urls[ekspedisi.toUpperCase()];
    
    if (url) {
        window.open(url, '_blank');
    } else {
        alert('Ekspedisi: ' + ekspedisi + '\nNomor Resi: ' + resi + '\n\nSilakan cek langsung ke website ekspedisi.');
    }
}
</script>

</body>
</html>