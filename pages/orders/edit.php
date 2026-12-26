<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);
// pages/orders/edit.php — Edit Order
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
requireLogin();
requireAdmin();

$pdo = getDB();
$id  = sanitizeInt($_GET['id'] ?? 0);

if (!$id) redirect(BASE_URL . '/orders', 'error', 'ID tidak valid.');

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

if (!$order) redirect(BASE_URL . '/orders', 'error', 'Order tidak ditemukan.');

$errors = [];

// ── Parse existing design files ────────────────────────────────────────
$existingDesignFiles = [];
if (!empty($order['design_files'])) {
    $decoded = json_decode($order['design_files'], true);
    if (is_array($decoded)) {
        $existingDesignFiles = $decoded;
    }
}

// ── Parse kode warna untuk form ────────────────────────────────────────
// (dijalankan lagi setelah POST gagal, lihat bawah)
function parseKodeWarna($raw): array {
    if (is_array($raw)) return array_values($raw);
    if (!empty($raw)) {
        $d = json_decode($raw, true);
        if (is_array($d)) return array_values($d);
    }
    return [];
}

// ── Proses POST ──────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $nama_produk    = trim($_POST['nama_produk']  ?? '');
    $deskripsi      = trim($_POST['deskripsi']    ?? '');
    $qty            = sanitizeInt($_POST['qty']   ?? 0);
    $harga_jual     = (float) str_replace(['.', ','], ['', '.'], $_POST['harga_jual']  ?? 0);
    $hpp            = (float) str_replace(['.', ','], ['', '.'], $_POST['hpp']         ?? 0);
    $dp             = (float) str_replace(['.', ','], ['', '.'], $_POST['dp']          ?? 0);
    $harga_reseller = $order['reseller_id'] ? (float) str_replace(['.', ','], ['', '.'], $_POST['harga_reseller'] ?? 0) : null;
    $dp_reseller    = $order['reseller_id'] ? (float) str_replace(['.', ','], ['', '.'], $_POST['dp_reseller']    ?? 0) : null;
    $tgl_masuk      = $_POST['tgl_masuk']   ?? '';
    $tgl_deadline   = $_POST['tgl_deadline'] ?? '';
    $tgl_selesai    = $_POST['tgl_selesai'] ?? '' ?: null;
    $status         = $_POST['status']      ?? 'pending';
    $paymentStatus  = $_POST['payment_status'] ?? 'dp';
    $catatan        = trim($_POST['catatan'] ?? '');
    $size_list      = $_POST['size_list']   ?? '[]';

    // Nama bahan & kode warna
    $nama_bahan     = trim($_POST['nama_bahan'] ?? '');
    $nama_bahan     = $nama_bahan !== '' ? mb_substr($nama_bahan, 0, 150) : null;
    $kodeWarnaArr   = [];
    foreach ((array)($_POST['kode_warna'] ?? []) as $w) {
        $w = trim((string)$w);
        if ($w !== '') $kodeWarnaArr[] = mb_substr($w, 0, 60);
    }
    $kodeWarnaJson  = $kodeWarnaArr ? json_encode($kodeWarnaArr, JSON_UNESCAPED_UNICODE) : null;

    // Validasi size_list JSON
    $sizeDecoded = json_decode($size_list, true);
    if (!is_array($sizeDecoded)) {
        $size_list   = '[]';
        $sizeDecoded = [];
    }

    // Hitung total surcharge dari size list
    $totalSurcharge = 0;
    foreach ($sizeDecoded as $s) {
        $totalSurcharge += ($s['qty'] ?? 0) * ($s['surcharge'] ?? 0);
    }

    $total_harga_computed = ($harga_jual * $qty) + $totalSurcharge;

    if (!$nama_produk)    $errors[] = 'Nama produk wajib diisi.';
    if ($qty <= 0)        $errors[] = 'Qty harus lebih dari 0.';
    if ($harga_jual <= 0) $errors[] = 'Harga jual harus lebih dari 0.';
    if ($order['reseller_id'] && $harga_reseller <= 0) $errors[] = 'Harga reseller wajib diisi untuk order reseller.';
    if (!$tgl_masuk)      $errors[] = 'Tanggal masuk wajib diisi.';
    if (!$tgl_deadline)   $errors[] = 'Tanggal deadline wajib diisi.';
    if (!in_array($paymentStatus, ['dp', 'lunas'])) {
        $paymentStatus = 'dp';
    }

    if (empty($errors)) {
        $oldPaymentStatus = $order['payment_status'] ?? 'dp';
        
        // ── Handle Design Files ────────────────────────────────
        $uploadDir = __DIR__ . '/../../uploads/designs/';
        if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);
        
        // 1. Proses file yang akan dihapus
        $filesToDelete = isset($_POST['delete_design_files']) && !empty($_POST['delete_design_files']) 
                       ? array_filter(explode(',', $_POST['delete_design_files']))
                       : [];
        
        foreach ($filesToDelete as $filename) {
            $filepath = $uploadDir . basename($filename);
            if (file_exists($filepath)) {
                @unlink($filepath);
            }
        }
        
        // 2. Ambil file existing yang TIDAK dihapus
        $remainingFiles = array_diff($existingDesignFiles, $filesToDelete);
        
        // 3. Upload file baru
        $newFiles = [];
        if (!empty($_FILES['design_files']['name'][0])) {
            $allowedMime = ['image/jpeg', 'image/png'];
            $allowedExt  = ['jpg', 'jpeg', 'png'];
            $maxSize     = 5 * 1024 * 1024;
            $maxFiles    = 5;
            $kodeOrder   = $order['kode_order'];
            
            foreach ($_FILES['design_files']['name'] as $key => $filename) {
                if (empty($filename)) continue;
                if (count($remainingFiles) + count($newFiles) >= $maxFiles) {
                    $errors[] = 'Maksimal 5 file design total.';
                    break;
                }
                
                $tmpFile   = $_FILES['design_files']['tmp_name'][$key];
                $fileSize  = $_FILES['design_files']['size'][$key];
                $fileError = $_FILES['design_files']['error'][$key];
                
                if ($fileError !== UPLOAD_ERR_OK) { $errors[] = 'Error upload file: ' . basename($filename); continue; }
                if (!is_uploaded_file($tmpFile))   { $errors[] = 'File tidak valid: ' . basename($filename); continue; }
                if ($fileSize > $maxSize)           { $errors[] = basename($filename) . ' terlalu besar (maks 5MB)'; continue; }
                
                $finfo = finfo_open(FILEINFO_MIME_TYPE);
                $mime  = finfo_file($finfo, $tmpFile);
                finfo_close($finfo);
                if (!in_array($mime, $allowedMime, true)) { $errors[] = basename($filename) . ' harus JPG atau PNG'; continue; }
                
                $ext         = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
                $safeKode    = preg_replace('/[^A-Za-z0-9\-]/', '_', $kodeOrder);
                $newFilename = $safeKode . '_' . time() . '_' . uniqid() . '.' . $ext;
                $newPath     = $uploadDir . $newFilename;
                
                if (move_uploaded_file($tmpFile, $newPath)) {
                    $newFiles[] = $newFilename;
                } else {
                    $errors[] = 'Gagal upload file: ' . basename($filename);
                }
            }
        }
        
        $finalDesignFiles = array_merge($remainingFiles, $newFiles);
        $designFilesJson  = !empty($finalDesignFiles) ? json_encode($finalDesignFiles, JSON_UNESCAPED_UNICODE) : null;
        
        // ── Update Database ────────────────────────────────────────
        if (empty($errors)) {
            $upd = $pdo->prepare("
              UPDATE orders SET
                  nama_produk       = ?,
                  deskripsi         = ?,
                  qty               = ?,
                  harga_jual        = ?,
                  hpp               = ?,
                  dp                = ?,
                  dp_reseller       = ?,
                  harga_reseller    = ?,
                  tgl_masuk         = ?,
                  tgl_deadline      = ?,
                  tgl_selesai       = ?,
                  status            = ?,
                  payment_status    = ?,
                  catatan           = ?,
                  size_list         = ?,
                  total_surcharge   = ?,
                  design_files      = ?,
                  nama_bahan        = ?,
                  kode_warna        = ?,
                  updated_at        = NOW()
              WHERE id = ?
          ");
          $upd->execute([
              $nama_produk, $deskripsi, $qty,
              $harga_jual, $hpp, $dp, $dp_reseller, $harga_reseller,
              $tgl_masuk, $tgl_deadline, $tgl_selesai,
              $status, $paymentStatus, $catatan,
              $size_list, $totalSurcharge,
              $designFilesJson,
              $nama_bahan, $kodeWarnaJson,
              $id
          ]); 

            // ── Auto kas masuk 10% profit saat payment_status → lunas ────
            if ($paymentStatus === 'lunas' && $oldPaymentStatus !== 'lunas') {
                $stmtOrder = $pdo->prepare("SELECT id, kode_order, profit FROM orders WHERE id = ?");
                $stmtOrder->execute([$id]);
                $dataOrder = $stmtOrder->fetch();

                if ($dataOrder && (float)$dataOrder['profit'] > 0) {
                    $kasProfit = round((float)$dataOrder['profit'] * 0.10, 2);

                    $cekDuplikat = $pdo->prepare("SELECT id FROM kas WHERE order_id = ? AND kategori = 'Profit Order'");
                    $cekDuplikat->execute([$id]);

                    if (!$cekDuplikat->fetch()) {
                        $user = currentUser();
                        $pdo->prepare("
                            INSERT INTO kas (tipe, kategori, keterangan, jumlah, order_id, tgl, created_by)
                            VALUES ('masuk', 'Profit Order', ?, ?, ?, ?, ?)
                        ")->execute([
                            '10% profit dari order ' . $dataOrder['kode_order'],
                            $kasProfit,
                            $id,
                            date('Y-m-d'),
                            $user['id'],
                        ]);
                    }
                }
            }

            redirect(BASE_URL . '/orders/detail?id=' . $id, 'success', 'Order berhasil diperbarui.');
        }
    }

    // Jika error, kembalikan ke form
    $order = array_merge($order, [
        'nama_produk'    => $nama_produk,
        'deskripsi'      => $deskripsi,
        'qty'            => $qty,
        'harga_jual'     => $harga_jual,
        'hpp'            => $hpp,
        'dp'             => $dp,
        'harga_reseller' => $harga_reseller,
        'tgl_masuk'      => $tgl_masuk,
        'tgl_deadline'   => $tgl_deadline,
        'tgl_selesai'    => $tgl_selesai,
        'status'         => $status,
        'payment_status' => $paymentStatus,
        'catatan'        => $catatan,
        'size_list'      => $size_list,
        'nama_bahan'     => $nama_bahan,
        'kode_warna'     => $kodeWarnaJson,
    ]);
}

// Parse size_list yang ada di DB untuk pre-fill tabel
$existingSizeList = [];
if (!empty($order['size_list'])) {
    $dec = json_decode($order['size_list'], true);
    if (is_array($dec)) $existingSizeList = $dec;
}
$existingSizeListJson = json_encode($existingSizeList, JSON_UNESCAPED_UNICODE);

$isReseller    = !empty($order['reseller_id']) && !empty($order['reseller_nama']);
$hargaReseller = !empty($order['harga_reseller']) ? (float)$order['harga_reseller'] : null;

$pageTitle      = 'Edit Order ' . $order['kode_order'];
$pageBreadcrumb = 'Data Order → Edit';
ob_start();
?>

<style>
/* ═══════════════════════════════════════════════════════════
   GLOBAL EDIT PAGE STYLES
═══════════════════════════════════════════════════════════ */

/* ── Tab Keuangan ───────────────────────────────────────── */
.fin-tab-bar {
  display: flex;
  gap: 4px;
  padding: 4px;
  background: #f1f5f9;
  border-radius: 12px;
  margin-bottom: 20px;
}
.fin-tab-btn {
  flex: 1;
  padding: 8px 12px;
  border-radius: 9px;
  border: none;
  font-size: 0.75rem;
  font-weight: 700;
  cursor: pointer;
  transition: all 0.2s;
  background: transparent;
  color: #64748b;
  white-space: nowrap;
}
.fin-tab-btn:hover { color: #374151; background: rgba(255,255,255,0.6); }
.fin-tab-btn.active-reseller { background: #fff; color: #4338ca; box-shadow: 0 1px 4px rgba(67,56,202,.15); }
.fin-tab-btn.active-internal { background: #fff; color: #1d4ed8; box-shadow: 0 1px 4px rgba(29,78,216,.15); }
.fin-panel { display: none; }
.fin-panel.active { display: block; }

/* ── Input styles ───────────────────────────────────────── */
.inp-base {
  width: 100%;
  border-radius: 10px;
  border: 1.5px solid #e2e8f0;
  padding: 10px 14px;
  font-size: 0.875rem;
  color: #1e293b;
  background: #fff;
  transition: border-color .2s, box-shadow .2s;
  outline: none;
}
.inp-base:focus { border-color: #3b82f6; box-shadow: 0 0 0 3px rgba(59,130,246,.12); }
.inp-rp { padding-left: 36px; }
.inp-wrap { position: relative; }
.inp-prefix {
  position: absolute;
  left: 12px;
  top: 50%;
  transform: translateY(-50%);
  font-size: 0.8rem;
  font-weight: 700;
  color: #94a3b8;
  pointer-events: none;
}

/* ── DP field ───────────────────────────────────────────── */
.dp-badge {
  position: absolute;
  right: 10px;
  top: 50%;
  transform: translateY(-50%);
  font-size: 0.6rem;
  font-weight: 800;
  padding: 2px 7px;
  border-radius: 6px;
  pointer-events: none;
  white-space: nowrap;
  transition: all .15s;
}
.dp-badge.auto   { background:#dcfce7; color:#16a34a; border:1px solid #bbf7d0; }
.dp-badge.manual { background:#eff6ff; color:#1d4ed8; border:1px solid #bfdbfe; pointer-events:auto; cursor:pointer; }
.inp-dp { padding-left: 36px; padding-right: 60px; background:#f0fdf4; border-color:#bbf7d0; color:#15803d; font-weight:700; }
.inp-dp-reseller { padding-left: 36px; padding-right: 60px; background:#eef2ff; border-color:#c7d2fe; color:#3730a3; font-weight:700; }

/* ── Kalkulasi preview card ─────────────────────────────── */
.calc-card {
  border-radius: 10px;
  padding: 10px 14px;
  text-align: center;
}
.calc-card .cc-label { font-size: 0.68rem; margin-bottom: 3px; }
.calc-card .cc-val   { font-size: 0.85rem; font-weight: 800; }

/* ── Reseller input highlight ──────────────────────────── */
.inp-reseller { border-color: #c7d2fe; background: #eef2ff; }
.inp-reseller:focus { border-color: #6366f1; box-shadow: 0 0 0 3px rgba(99,102,241,.12); }

/* ── Upload Design ──────────────────────────────────────── */
.upload-zone {
  border: 2px dashed #bfdbfe;
  border-radius: 10px;
  padding: 24px 20px;
  text-align: center;
  cursor: pointer;
  transition: all .2s;
  background: #eff6ff;
  position: relative;
}
.upload-zone:hover, .upload-zone.drag-over {
  border-color: #2563eb;
  background: #dbeafe;
}
.upload-zone input[type=file] {
  position: absolute; inset: 0; opacity: 0; cursor: pointer; width: 100%; height: 100%;
}
.design-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(88px, 1fr));
  gap: 8px;
  margin-top: 10px;
}
.d-thumb {
  position: relative; border-radius: 8px; overflow: hidden;
  border: 1.5px solid #e2e8f0; aspect-ratio: 1; background: #f8fafc;
}
.d-thumb img { width: 100%; height: 100%; object-fit: cover; }
.d-thumb.marked { opacity: .4; border-color: #fca5a5; }
.d-thumb .d-del {
  position: absolute; top: 3px; right: 3px; width: 22px; height: 22px;
  background: rgba(220,38,38,.9); border: none; border-radius: 50%;
  cursor: pointer; display: flex; align-items: center; justify-content: center;
  color: #fff; font-size: 13px; font-weight: bold; transition: all .15s;
}
.d-thumb .d-del:hover { background: #b91c1c; transform: scale(1.1); }
.d-thumb .d-del.undo  { background: rgba(34,197,94,.9); }
.d-thumb .d-del.undo:hover { background: #16a34a; }
.d-thumb .d-name {
  position: absolute; bottom: 0; left: 0; right: 0;
  background: rgba(15,23,42,.65); color: #e2e8f0;
  font-size: 0.56rem; padding: 2px 4px;
  white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
}
.d-thumb-new { border-color: #93c5fd; background: #eff6ff; }

/* ── Responsive helpers ─────────────────────────────────── */
@media (max-width: 640px) {
  .fin-tab-btn { font-size: 0.7rem; padding: 7px 8px; }
  .calc-grid-4 { grid-template-columns: repeat(2, 1fr) !important; }
  .calc-grid-2 { grid-template-columns: 1fr !important; }
}

/* ── Section labels ─────────────────────────────────────── */
.section-lbl {
  font-size: 0.8rem; font-weight: 700; color: #059669;
  display: flex; align-items: center; gap: 5px; margin-bottom: 8px;
}
.info-note {
  font-size: 0.68rem; color: #64748b;
  background: #f8fafc; border: 1px solid #e2e8f0;
  border-radius: 8px; padding: 8px 12px; margin-top: 10px; line-height: 1.5;
}
</style>

<!-- ── HEADER ─────────────────────────────────────────────────────────────── -->
<div class="flex flex-wrap items-center justify-between gap-3 mb-5">
  <a href="<?=BASE_URL?>/orders/detail?id=<?=$order['id']?>"
     class="flex items-center gap-1 text-sm text-gray-500 hover:text-gray-700">
    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/>
    </svg>
    Kembali ke Detail
  </a>
  <span class="text-sm font-semibold text-gray-700"><?=e($order['kode_order'])?></span>
</div>

<!-- ── ERROR BLOCK ────────────────────────────────────────────────────────── -->
<?php if (!empty($errors)): ?>
<div class="mb-5 bg-red-50 border border-red-200 rounded-2xl p-4">
  <p class="text-sm font-semibold text-red-700 mb-2">⚠️ Terdapat kesalahan:</p>
  <ul class="list-disc list-inside space-y-1">
    <?php foreach ($errors as $err): ?>
      <li class="text-sm text-red-600"><?=e($err)?></li>
    <?php endforeach; ?>
  </ul>
</div>
<?php endif; ?>

<!-- ══════════════════════════════════════════════════════════════════════════
     FORM
══════════════════════════════════════════════════════════════════════════ -->
<form method="POST" action="<?=BASE_URL?>/orders/edit?id=<?=$id?>" id="formEdit" enctype="multipart/form-data">
  <input type="hidden" name="size_list"           id="size_list_json"      value="<?=e($existingSizeListJson)?>">
  <input type="hidden" name="delete_design_files" id="delete_design_files" value="">

  <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">

    <!-- ════════════════════════════════════════════════════════
         KOLOM UTAMA (2/3)
    ═════════════════════════════════════════════════════════ -->
    <div class="lg:col-span-2 space-y-5">

      <!-- ── 1. INFORMASI PRODUK ───────────────────────────── -->
      <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-5 sm:p-6">
        <h3 class="font-bold text-gray-700 text-sm mb-4">Informasi Produk</h3>
        <div class="space-y-4">

          <div>
            <label class="block text-xs font-semibold text-gray-500 mb-1">Nama Produk <span class="text-red-500">*</span></label>
            <input type="text" name="nama_produk" value="<?=e($order['nama_produk'])?>"
                   class="inp-base" required>
          </div>

          <div>
            <label class="block text-xs font-semibold text-gray-500 mb-1">Deskripsi</label>
            <textarea name="deskripsi" rows="2"
                      class="inp-base resize-none"><?=e($order['deskripsi'])?></textarea>
          </div>

          <div>
            <label class="block text-xs font-semibold text-gray-500 mb-1">Nama Bahan</label>
            <input type="text" name="nama_bahan" maxlength="150"
                   value="<?=e($order['nama_bahan'] ?? '')?>"
                   placeholder="cth: American Drill, Nagata Drill"
                   class="inp-base">
          </div>

          <div>
            <label class="block text-xs font-semibold text-gray-500 mb-1">Kode Warna</label>
            <div id="kodeWarnaWrap">
              <?php $kwRows = parseKodeWarna($order['kode_warna'] ?? null); if (!$kwRows) $kwRows = ['']; ?>
              <?php foreach ($kwRows as $kw): ?>
              <div class="kw-row flex items-center gap-2 mb-2">
                <input type="text" name="kode_warna[]" maxlength="60" value="<?=e($kw)?>"
                       placeholder="cth: Navy 12 / #1E3A8A" class="inp-base flex-1">
                <button type="button" onclick="removeKodeWarna(this)" title="Hapus kolom"
                        class="w-10 h-10 flex-shrink-0 rounded-lg border border-red-200 bg-red-50 text-red-600 font-bold hover:bg-red-100">×</button>
              </div>
              <?php endforeach; ?>
            </div>
            <button type="button" onclick="addKodeWarna()"
                    class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg border border-dashed border-blue-300 bg-blue-50 text-blue-700 text-xs font-bold hover:bg-blue-100">
              ＋ Tambah Kode Warna
            </button>
          </div>

          <div class="grid grid-cols-2 gap-4">
            <div>
              <label class="block text-xs font-semibold text-gray-500 mb-1">Total Qty (pcs)</label>
              <input type="number" name="qty" id="qty" min="1"
                     value="<?=e($order['qty'])?>" readonly
                     class="inp-base bg-gray-50 text-gray-400 cursor-not-allowed"
                     title="Terisi otomatis dari tabel ukuran">
              <p class="text-xs text-gray-400 mt-1">Terisi otomatis dari tabel ukuran ↓</p>
            </div>
            <div>
              <label class="block text-xs font-semibold text-gray-500 mb-1">Status <span class="text-red-500">*</span></label>
              <select name="status" class="inp-base bg-white">
                <?php foreach (['pending','proses','selesai','batal'] as $s): ?>
                  <option value="<?=$s?>" <?=$order['status']===$s?'selected':''?>><?=ucfirst($s)?></option>
                <?php endforeach; ?>
              </select>
            </div>
          </div>

          <?php if ($isReseller): ?>
          <div class="pt-3 border-t border-gray-100">
            <div class="flex items-center gap-2 bg-indigo-50 border border-indigo-200 rounded-xl px-4 py-3">
              <span class="text-lg">📤</span>
              <div>
                <p class="text-xs font-bold text-indigo-700">Order dari Reseller: <?=e($order['reseller_nama'])?></p>
                <?php if ($order['reseller_telp']): ?>
                  <p class="text-xs text-indigo-600 mt-0.5">📞 <?=e($order['reseller_telp'])?></p>
                <?php endif; ?>
              </div>
            </div>
          </div>
          <?php endif; ?>
        </div>
      </div>

      <!-- ── 2. TABEL UKURAN ──────────────────────────────── -->
      <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-5 sm:p-6">
        <div class="flex items-start justify-between gap-3 mb-1 flex-wrap">
          <div>
            <h3 class="font-bold text-gray-700 text-sm">Tabel Ukuran</h3>
            <p class="text-xs text-gray-400 mt-0.5">
              Surcharge: <span class="font-semibold text-amber-600">2XL–3XL +Rp5.000</span>,
              <span class="font-semibold text-orange-600">4XL–5XL +Rp10.000</span>,
              <span class="font-semibold text-red-600">6XL ke atas +Rp15.000</span>
            </p>
          </div>
          <button type="button" onclick="tambahUkuranCustom()"
                  class="flex-shrink-0 text-xs font-semibold text-blue-700 flex items-center gap-1 border border-blue-200 rounded-lg px-3 py-1.5 hover:bg-blue-50 transition">
            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"/>
            </svg>
            Ukuran Custom
          </button>
        </div>

        <div class="overflow-x-auto rounded-xl border border-gray-200 mt-3">
          <table class="w-full text-sm min-w-[400px]" id="sizeTable">
            <thead>
              <tr class="bg-gray-800 text-white">
                <th class="px-4 py-3 text-left font-semibold text-xs tracking-wide w-24">Ukuran</th>
                <th class="px-4 py-3 text-center font-semibold text-xs tracking-wide">Jumlah (pcs)</th>
                <th class="px-4 py-3 text-center font-semibold text-xs tracking-wide">Surcharge/pcs</th>
                <th class="px-4 py-3 text-right font-semibold text-xs tracking-wide">Subtotal</th>
              </tr>
            </thead>
            <tbody id="sizeTbody"></tbody>
            <tfoot>
              <tr class="bg-gray-50 border-t-2 border-gray-200 font-bold">
                <td class="px-4 py-3 text-xs text-gray-700">TOTAL</td>
                <td class="px-4 py-3 text-center text-gray-800 text-xs" id="foot-total-qty">0 pcs</td>
                <td class="px-4 py-3 text-center text-gray-400 text-xs">—</td>
                <td class="px-4 py-3 text-right text-orange-700 text-xs" id="foot-total-surcharge">Rp 0</td>
              </tr>
            </tfoot>
          </table>
        </div>

        <div id="size-diff-banner" class="hidden mt-3 bg-amber-50 border border-amber-200 rounded-xl px-4 py-3 text-xs text-amber-800 flex items-center gap-2">
          <svg class="w-4 h-4 flex-shrink-0 text-amber-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
          </svg>
          <span id="size-diff-text">Ukuran telah diubah.</span>
        </div>
      </div>

      <!-- ── 3. RINCIAN KEUANGAN ──────────────────────────── -->
      <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-5 sm:p-6">
        <h3 class="font-bold text-gray-700 text-sm mb-4">Rincian Keuangan</h3>

        <?php if ($isReseller): ?>
        <!-- ════ TAB BAR (order reseller) ════ -->
        <div class="fin-tab-bar" role="tablist">
          <button type="button" onclick="switchFinTab('reseller')" id="ftab-reseller"
                  class="fin-tab-btn active-reseller" role="tab">
            📤 Keuangan Reseller
          </button>
          <button type="button" onclick="switchFinTab('internal')" id="ftab-internal"
                  class="fin-tab-btn" role="tab">
            🏭 Keuangan Internal
          </button>
        </div>

        <!-- ════ PANEL: RESELLER ════ -->
        <div id="fpanel-reseller" class="fin-panel active" role="tabpanel">

          <!-- Harga Reseller /pcs -->
          <div class="mb-4">
            <label class="block text-xs font-semibold text-gray-500 mb-1">
              Harga Reseller / pcs <span class="text-red-500">*</span>
              <span style="display:inline-block;background:#e0e7ff;color:#4338ca;font-size:0.65rem;font-weight:700;padding:2px 7px;border-radius:20px;border:1px solid #c7d2fe;margin-left:5px;">📤 Reseller</span>
            </label>
            <p class="text-xs text-gray-400 mb-2">Harga jual reseller ke pelanggan per pcs (belum termasuk surcharge)</p>
            <div class="inp-wrap">
              <span class="inp-prefix">Rp</span>
              <input type="text" name="harga_reseller" id="harga_reseller"
                     value="<?=(int)($order['harga_reseller'] ?? 0) > 0 ? number_format((int)$order['harga_reseller'], 0, ',', '.') : ''?>"
                     inputmode="numeric"
                     class="inp-base inp-rp inp-reseller"
                     required>
            </div>
          </div>

          <!-- DP Reseller -->
          <div class="mb-4">
            <label class="block text-xs font-semibold text-indigo-600 mb-1">
              DP Reseller
              <span id="dp-res-pct-label" style="font-weight:700;margin-left:4px;">(60%)</span>
            </label>
            <p class="text-xs text-gray-400 mb-2">Uang muka yang dibayar reseller (default 60% dari total tagihan reseller)</p>
            <div class="inp-wrap">
              <span class="inp-prefix" style="color:#4338ca;">Rp</span>
              <input type="text" name="dp_reseller" id="dp_reseller"
                     placeholder="0"
                     inputmode="numeric"
                     oninput="onDpResellerInput()"
                     class="inp-base inp-dp-reseller">
              <span class="dp-badge auto" id="dp-res-badge">60%</span>
            </div>
          </div>

          <!-- Preview kalkulasi reseller -->
          <div class="p-4 bg-indigo-50 border border-indigo-200 rounded-xl mb-4">
            <p class="text-xs font-semibold text-indigo-700 mb-3">📊 Rincian Total Tagihan Reseller:</p>
            <div class="space-y-2">
              <div class="flex items-center justify-between text-sm">
                <span class="text-gray-600">Harga Reseller × Qty</span>
                <span class="font-semibold text-indigo-700" id="prev-res-dasar">–</span>
              </div>
              <div class="flex items-center justify-between text-sm" id="res-surcharge-row" style="display:none!important;">
                <span class="text-gray-600">+ Surcharge</span>
                <span class="font-semibold text-orange-700" id="prev-res-surcharge">+ Rp 0</span>
              </div>
              <div class="flex items-center justify-between border-t border-indigo-200 pt-2 mt-1">
                <span class="text-sm font-bold text-gray-800">= Total Tagihan Reseller</span>
                <span class="text-base font-extrabold text-indigo-700" id="prev-res-total">–</span>
              </div>
            </div>
          </div>

          <div class="grid grid-cols-2 gap-3 calc-grid-2">
            <div class="calc-card bg-blue-50">
              <p class="cc-label text-blue-500">DP Reseller</p>
              <p class="cc-val text-blue-700" id="prev-res-dp">–</p>
            </div>
            <div class="calc-card bg-gray-50">
              <p class="cc-label text-gray-500">Sisa Tagihan</p>
              <p class="cc-val text-gray-800" id="prev-res-sisa">–</p>
            </div>
          </div>

          <div class="info-note">
            ⚠️ Rincian ini khusus tagihan ke reseller. HPP &amp; profit internal ada di tab <strong>Keuangan Internal</strong>.
          </div>
        </div>

        <!-- ════ PANEL: INTERNAL ════ -->
        <div id="fpanel-internal" class="fin-panel" role="tabpanel">
        <?php endif; ?>

          <!-- Input fields: Harga Jual, HPP, DP -->
          <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-4">

            <!-- Harga Jual -->
            <div>
              <label class="block text-xs font-semibold text-gray-500 mb-1">
                Harga Jual Dasar / pcs <span class="text-red-500">*</span>
              </label>
              <p class="text-xs text-gray-400 mb-1">S–XL sebelum surcharge</p>
              <div class="inp-wrap">
                <span class="inp-prefix">Rp</span>
                <input type="text" name="harga_jual" id="harga_jual"
                       value="<?=(int)$order['harga_jual'] > 0 ? number_format((int)$order['harga_jual'], 0, ',', '.') : ''?>"
                       inputmode="numeric"
                       class="inp-base inp-rp"
                       required>
              </div>
            </div>

            <!-- HPP -->
            <div>
              <label class="block text-xs font-semibold text-gray-500 mb-1">HPP / pcs</label>
              <p class="text-xs text-gray-400 mb-1">Harga Pokok Produksi</p>
              <div class="inp-wrap">
                <span class="inp-prefix">Rp</span>
                <input type="text" name="hpp" id="hpp"
                       value="<?=(int)$order['hpp'] > 0 ? number_format((int)$order['hpp'], 0, ',', '.') : ''?>"
                       inputmode="numeric"
                       class="inp-base inp-rp">
              </div>
            </div>

            <!-- DP Internal -->
            <div id="dp-field-wrap">
              <label class="block text-xs font-semibold text-gray-500 mb-1">
                Uang Muka (DP)
                <span id="dp-pct-label" style="color:#16a34a;font-weight:700;margin-left:4px;">(60%)</span>
              </label>
              <p class="text-xs text-gray-400 mb-1">&nbsp;</p>
              <div class="inp-wrap">
                <span class="inp-prefix">Rp</span>
                <input type="text" name="dp" id="dp"
                       placeholder="0"
                       inputmode="numeric"
                       oninput="onDpManualInput()"
                       class="inp-base inp-dp">
                <span class="dp-badge auto" id="dp-badge">60%</span>
              </div>
            </div>
          </div>

          <!-- Preview kalkulasi internal -->
          <div class="p-4 bg-blue-50 border border-blue-200 rounded-xl mb-4">
            <p class="text-xs font-semibold text-blue-700 mb-3">📊 Rincian Total Harga Jual<?= $isReseller ? ' Internal' : '' ?>:</p>
            <div class="space-y-2">
              <div class="flex items-center justify-between text-sm">
                <span class="text-gray-600">Harga Jual × Qty</span>
                <span class="font-semibold text-blue-700" id="prev-jual-dasar">–</span>
              </div>
              <div class="flex items-center justify-between text-sm" id="int-surcharge-row" style="display:none!important;">
                <span class="text-gray-600">+ Surcharge</span>
                <span class="font-semibold text-orange-700" id="prev-surcharge">+ Rp 0</span>
              </div>
              <div class="flex items-center justify-between border-t border-blue-200 pt-2 mt-1">
                <span class="text-sm font-bold text-gray-800">= Total Harga Jual</span>
                <span class="text-base font-extrabold text-blue-700" id="prev-total">–</span>
              </div>
            </div>
          </div>

          <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 calc-grid-4">
            <div class="calc-card bg-emerald-50 col-span-2 sm:col-span-2">
              <p class="cc-label text-emerald-500">💰 Profit</p>
              <p class="cc-val text-emerald-700" id="prev-profit">–</p>
            </div>
            <div class="calc-card bg-green-50">
              <p class="cc-label text-green-600">DP</p>
              <p class="cc-val text-green-700" id="prev-dp">–</p>
            </div>
            <div class="calc-card bg-gray-50">
              <p class="cc-label text-gray-500">Sisa Bayar</p>
              <p class="cc-val text-gray-800" id="prev-sisa">–</p>
            </div>
          </div>

          <?php if ($isReseller): ?>
          <div class="info-note mt-4">
            💡 Data HPP &amp; profit ini hanya untuk internal. Tagihan ke reseller dikelola di tab <strong>Keuangan Reseller</strong>.
          </div>
          <?php endif; ?>

        <?php if ($isReseller): ?>
        </div><!-- end panel-internal -->
        <?php else: ?>
        <!-- hidden field untuk order non-reseller -->
        <input type="hidden" name="harga_reseller" value="">
        <?php endif; ?>
      </div>
      <!-- END RINCIAN KEUANGAN -->

      <!-- ── 4. UPLOAD DESIGN FIX ──────────────────────────── -->
      <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-5 sm:p-6">
        <div class="flex items-center gap-3 mb-4">
          <div class="w-7 h-7 rounded-full bg-gray-800 text-white flex items-center justify-center text-xs font-black flex-shrink-0">4</div>
          <div>
            <h3 class="font-bold text-gray-700 text-sm">Upload Design Fix</h3>
            <p class="text-xs text-gray-400">Foto desain yang sudah disetujui customer (JPG/PNG, maks. 5 file, max 5MB/file)</p>
          </div>
        </div>

        <!-- Existing files -->
        <?php if (!empty($existingDesignFiles)): ?>
        <div class="mb-4 pb-4 border-b border-gray-100">
          <div class="section-lbl">
            <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 20 20">
              <path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"/>
            </svg>
            Design yang sudah ada (<?=count($existingDesignFiles)?> foto)
          </div>
          <div class="design-grid">
            <?php foreach ($existingDesignFiles as $filename): ?>
            <div class="d-thumb" data-filename="<?=e($filename)?>">
              <img src="<?=BASE_URL?>/uploads/designs/<?=rawurlencode($filename)?>" alt="<?=e($filename)?>">
              <button type="button" class="d-del"
                      onclick="toggleDeleteDesign(this,'<?=e($filename)?>');return false;"
                      title="Hapus">×</button>
              <div class="d-name"><?=e($filename)?></div>
            </div>
            <?php endforeach; ?>
          </div>
          <p class="text-xs text-gray-400 mt-2">💡 Klik × untuk menandai hapus. Klik lagi untuk membatalkan.</p>
        </div>
        <?php endif; ?>

        <!-- Upload zone -->
        <div class="upload-zone" id="uploadZone">
          <div style="width:40px;height:40px;background:#fff;border:1.5px solid #bfdbfe;border-radius:10px;display:flex;align-items:center;justify-content:center;margin:0 auto 10px;box-shadow:0 2px 8px rgba(37,99,235,.1);">
            <svg width="20" height="20" fill="none" stroke="#2563eb" stroke-width="2" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/>
            </svg>
          </div>
          <p style="font-size:.8rem;font-weight:800;color:#1e3a8a;margin-bottom:4px;">Klik atau seret foto ke sini</p>
          <p style="font-size:.68rem;color:#64748b;">JPG / PNG · Maks 5 file · Max 5MB per file</p>
          <input type="file" name="design_files[]" id="designInput" accept="image/jpeg,image/png" multiple>
        </div>

        <div class="design-grid" id="newDesignGrid" style="display:none;"></div>

        <div id="uploadInfoRow" style="display:none;margin-top:10px;display:none;flex-wrap:wrap;gap:6px;align-items:center;justify-content:space-between;">
          <span style="font-size:.7rem;color:#64748b;"><strong id="fileCountTxt">0</strong> file baru terpilih</span>
          <button type="button"
                  onclick="clearDesign()"
                  style="font-size:.68rem;color:#ef4444;background:#fff1f2;border:1px solid #fecdd3;border-radius:6px;padding:3px 8px;cursor:pointer;font-weight:700;">
            Hapus Semua
          </button>
        </div>
      </div>

      <!-- ── 5. CATATAN ────────────────────────────────────── -->
      <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-5 sm:p-6">
        <h3 class="font-bold text-gray-700 text-sm mb-4">Catatan</h3>
        <textarea name="catatan" rows="3"
                  placeholder="Catatan tambahan untuk order ini…"
                  class="inp-base resize-none"><?=e($order['catatan'])?></textarea>
      </div>
    </div>

    <!-- ════════════════════════════════════════════════════════
         SIDEBAR (1/3)
    ═════════════════════════════════════════════════════════ -->
    <div class="space-y-5">

      <!-- Info Customer -->
      <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-5">
        <h3 class="font-bold text-gray-700 text-sm mb-3">
          <?= $isReseller ? '📤 Penerima Pesanan' : '👤 Pelanggan' ?>
        </h3>
        <p class="font-semibold text-gray-800"><?=e($order['customer_nama'])?></p>
        <?php if ($order['customer_telp']): ?>
          <p class="text-sm text-gray-500 mt-1">📞 <?=e($order['customer_telp'])?></p>
        <?php endif; ?>
        <?php if ($order['customer_alamat']): ?>
          <p class="text-sm text-gray-500 mt-1">📍 <?=e($order['customer_alamat'])?></p>
        <?php endif; ?>
        <p class="text-xs text-gray-300 mt-3 italic">* Info pelanggan diubah dari menu Pelanggan.</p>
      </div>

      <!-- Info Reseller sidebar -->
      <?php if ($isReseller): ?>
      <div class="bg-indigo-50 border border-indigo-200 rounded-2xl p-5">
        <h3 class="font-bold text-indigo-700 text-sm mb-3">📤 Info Reseller</h3>
        <p class="font-semibold text-gray-800"><?=e($order['reseller_nama'])?></p>
        <?php if ($order['reseller_telp']): ?>
          <p class="text-sm text-gray-600 mt-1">📞 <?=e($order['reseller_telp'])?></p>
        <?php endif; ?>
        <p class="text-xs text-gray-500 mt-3 italic">* Info reseller diubah dari menu Reseller.</p>
      </div>
      <?php endif; ?>

      <!-- Status Pembayaran -->
      <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-5">
        <h3 class="font-bold text-gray-700 text-sm mb-3">Status Pembayaran</h3>
        <div class="space-y-3">
          <label class="flex items-center gap-3 p-3 border border-gray-200 rounded-xl cursor-pointer hover:bg-gray-50 transition"
                 onclick="updatePaymentStatusUI('dp')">
            <input type="radio" name="payment_status" value="dp"
                   <?=$order['payment_status']==='dp'?'checked':''?>
                   class="w-4 h-4 accent-orange-500">
            <div class="flex-1 min-w-0">
              <p class="text-sm font-semibold text-gray-800">Sudah DP</p>
              <p class="text-xs text-gray-500 mt-0.5">Pembayaran DP sudah diterima</p>
            </div>
            <span class="flex-shrink-0 text-orange-500">⏳</span>
          </label>

          <label class="flex items-center gap-3 p-3 border border-gray-200 rounded-xl cursor-pointer hover:bg-gray-50 transition"
                 onclick="updatePaymentStatusUI('lunas')">
            <input type="radio" name="payment_status" value="lunas"
                   <?=$order['payment_status']==='lunas'?'checked':''?>
                   class="w-4 h-4 accent-green-500">
            <div class="flex-1 min-w-0">
              <p class="text-sm font-semibold text-gray-800">Lunas</p>
              <p class="text-xs text-gray-500 mt-0.5">Pembayaran sudah diterima penuh</p>
            </div>
            <span class="flex-shrink-0 text-green-500">✓</span>
          </label>
        </div>

        <div class="mt-4 bg-blue-50 border border-blue-200 rounded-xl px-3 py-2.5">
          <p class="text-xs text-blue-700 font-semibold mb-1">💡 Catatan:</p>
          <p class="text-xs text-blue-600 leading-relaxed">
            Saat diubah ke <strong>Lunas</strong>, sistem otomatis memasukkan
            <strong>10% profit</strong> ke kas.
          </p>
        </div>
      </div>

      <!-- Timeline -->
      <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-5">
        <h3 class="font-bold text-gray-700 text-sm mb-4">Timeline</h3>
        <div class="space-y-4">
          <div>
            <label class="block text-xs font-semibold text-gray-500 mb-1">Tanggal Masuk <span class="text-red-500">*</span></label>
            <input type="date" name="tgl_masuk" value="<?=e($order['tgl_masuk'])?>"
                   class="inp-base" required>
          </div>
          <div>
            <label class="block text-xs font-semibold text-gray-500 mb-1">Deadline <span class="text-red-500">*</span></label>
            <input type="date" name="tgl_deadline" value="<?=e($order['tgl_deadline'])?>"
                   class="inp-base" required>
          </div>
          <div>
            <label class="block text-xs font-semibold text-gray-500 mb-1">Tanggal Selesai <span class="text-gray-300">(opsional)</span></label>
            <input type="date" name="tgl_selesai" value="<?=e($order['tgl_selesai'] ?? '')?>"
                   class="inp-base">
          </div>
        </div>
      </div>

      <!-- Tombol Aksi -->
      <div class="flex flex-col gap-2">
        <button type="submit"
                class="w-full inline-flex items-center justify-center gap-2 px-4 py-3 bg-blue-700 text-white rounded-xl text-sm font-semibold hover:bg-blue-800 active:scale-95 transition shadow-sm">
          <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
          </svg>
          Simpan Perubahan
        </button>
        <a href="<?=BASE_URL?>/orders/detail?id=<?=$id?>"
           class="w-full inline-flex items-center justify-center gap-2 px-4 py-3 border border-gray-200 text-gray-600 rounded-xl text-sm font-semibold hover:bg-gray-50 transition">
          Batal
        </a>
      </div>

      <!-- Meta -->
      <div class="bg-gray-50 rounded-2xl border border-gray-100 p-4">
        <p class="text-xs text-gray-400 mb-1">Dibuat: <?=tglIndonesia(substr($order['created_at'],0,10))?></p>
        <p class="text-xs text-gray-400">Update: <?=tglIndonesia(substr($order['updated_at'],0,10))?></p>
      </div>
    </div>

  </div>
</form>

<!-- ══════════════════════════════════════════════════════════════════════════
     JAVASCRIPT
══════════════════════════════════════════════════════════════════════════ -->
<script>
// ── Kode Warna dinamis ──
function addKodeWarna() {
  var wrap = document.getElementById('kodeWarnaWrap');
  var row  = document.createElement('div');
  row.className = 'kw-row flex items-center gap-2 mb-2';
  var inp = document.createElement('input');
  inp.type = 'text'; inp.name = 'kode_warna[]'; inp.maxLength = 60;
  inp.className = 'inp-base flex-1'; inp.placeholder = 'Kode warna berikutnya';
  var del = document.createElement('button');
  del.type = 'button'; del.title = 'Hapus kolom'; del.textContent = '×';
  del.className = 'w-10 h-10 flex-shrink-0 rounded-lg border border-red-200 bg-red-50 text-red-600 font-bold hover:bg-red-100';
  del.onclick = function(){ removeKodeWarna(del); };
  row.appendChild(inp); row.appendChild(del);
  wrap.appendChild(row);
  inp.focus();
}
function removeKodeWarna(btn) {
  var wrap = document.getElementById('kodeWarnaWrap');
  var row  = btn.closest('.kw-row');
  if (wrap.children.length <= 1) { row.querySelector('input').value = ''; return; }
  row.remove();
}
/* ─── CONFIG ────────────────────────────────────────────────────────────── */
// Biaya tambahan ukuran besar: 2XL-3XL = 5.000 | 4XL-5XL = 10.000 | 6XL ke atas = 15.000
function surchargeFor(label) {
  var m = String(label).toUpperCase().match(/^(\d+)XL$/);
  if (!m) return 0;
  var n = parseInt(m[1], 10);
  return n >= 6 ? 15000 : n >= 4 ? 10000 : n >= 2 ? 5000 : 0;
}
function schBadge(sc) {
  var st = sc>=15000 ? 'background:#fee2e2;color:#dc2626;border:1px solid #fecdd3;'
         : sc>=10000 ? 'background:#fff7ed;color:#c2410c;border:1px solid #fed7aa;'
         : 'background:#fefce8;color:#a16207;border:1px solid #fde68a;';
  return '<span style="display:inline-block;'+st+'font-size:.65rem;font-weight:700;padding:2px 8px;border-radius:20px;">+Rp '+sc.toLocaleString('id-ID')+'</span>';
}
const DEFAULT_SIZES  = ['XS','S','M','L','XL','2XL','3XL','4XL','5XL','6XL'];
const ORIGINAL_SL    = <?= $existingSizeListJson ?>;
const ORIGINAL_DP    = <?= (int)$order['dp'] ?>;
const ORIGINAL_DPRES = <?= (int)($order['dp_reseller'] ?? 0) ?>;
const ORIGINAL_PAY   = <?= json_encode($order['payment_status'] ?? 'dp') ?>;
const IS_RESELLER    = <?= $isReseller ? 'true' : 'false' ?>;

/* ─── HELPERS ───────────────────────────────────────────────────────────── */
function fmtRp(n) { return 'Rp ' + Math.max(0, Math.round(n)).toLocaleString('id-ID'); }
function getNum(id) {
  var el = document.getElementById(id);
  return el ? (parseInt((el.value||'0').replace(/\D/g,'')) || 0) : 0;
}
function fmtInput(id) {
  var el = document.getElementById(id); if (!el) return;
  var pos = el.selectionStart, old = el.value.length;
  var raw = el.value.replace(/\D/g,'');
  el.value = raw ? parseInt(raw).toLocaleString('id-ID') : '';
  try { el.setSelectionRange(pos+(el.value.length-old), pos+(el.value.length-old)); } catch(e) {}
}

/* ─── STATE ─────────────────────────────────────────────────────────────── */
var sizeRows    = [];
var dpManual    = false;
var dpResManual = false;
var payStatus   = ORIGINAL_PAY;
var filesToDel  = [];
var newFiles    = [];

/* ─── SIZE TABLE ─────────────────────────────────────────────────────────── */
function initSizeRows() {
  sizeRows = DEFAULT_SIZES.map(function(s) {
    return { label:s, qty:0, surcharge:surchargeFor(s), isCustom:false };
  });
  ORIGINAL_SL.forEach(function(ex) {
    var found = sizeRows.find(function(r){ return r.label === ex.size; });
    if (found) { found.qty = parseInt(ex.qty)||0; }
    else { sizeRows.push({ label:ex.size, qty:parseInt(ex.qty)||0, surcharge:parseInt(ex.surcharge)||0, isCustom:true }); }
  });
}

function renderSizeTable() {
  var tbody = document.getElementById('sizeTbody');
  tbody.innerHTML = '';
  sizeRows.forEach(function(row, idx) {
    var sub = row.qty * row.surcharge;
    var schLabel = row.surcharge>0 ? schBadge(row.surcharge) : '<span style="color:#d1d5db;font-size:.75rem;">—</span>';
    var subLabel = sub > 0 ? '<span style="font-weight:700;color:#c2410c;">Rp '+sub.toLocaleString('id-ID')+'</span>' : '<span style="color:#d1d5db;">—</span>';
    var rowBg = idx%2===0 ? '' : 'background:#f9fafb;';
    if (row.surcharge>=15000) rowBg='background:#fff1f2;';
    else if (row.surcharge>=10000) rowBg='background:#fff7ed;';
    else if (row.surcharge>0) rowBg='background:#fefce8;';
    var origEntry = ORIGINAL_SL.find(function(o){return o.size===row.label;});
    var origQty   = origEntry ? parseInt(origEntry.qty) : 0;
    var changed   = row.qty !== origQty;
    var dot = changed ? '<span style="display:inline-block;width:6px;height:6px;border-radius:50%;background:#3b82f6;margin-left:4px;vertical-align:middle;" title="Diubah"></span>' : '';
    var delBtn = row.isCustom ? '<button type="button" onclick="hapusUkuran('+idx+')" style="margin-left:5px;background:none;border:none;cursor:pointer;color:#f87171;padding:0;"><svg width="11" height="11" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg></button>' : '';
    tbody.insertAdjacentHTML('beforeend',
      '<tr style="border-bottom:1px solid #f1f5f9;'+rowBg+'">' +
        '<td style="padding:10px 16px;"><span style="font-weight:700;color:#374151;">'+row.label+'</span>'+dot+delBtn+'</td>' +
        '<td style="padding:10px 16px;text-align:center;">' +
          '<input type="number" min="0" value="'+row.qty+'" '+
                 'style="width:78px;text-align:center;border:1.5px solid '+(changed?'#93c5fd':'#e2e8f0')+';border-radius:8px;padding:6px 4px;font-size:.85rem;background:'+(changed?'#eff6ff':'#fff')+';outline:none;" '+
                 'oninput="updateQty('+idx+',this.value)" placeholder="0">' +
        '</td>' +
        '<td style="padding:10px 16px;text-align:center;">'+schLabel+'</td>' +
        '<td style="padding:10px 16px;text-align:right;">'+subLabel+'</td>' +
      '</tr>'
    );
  });
  updateFooter();
  checkDiffBanner();
}

function updateQty(idx, val) {
  sizeRows[idx].qty = parseInt(val)||0;
  updateFooter();
  checkDiffBanner();
  computeAll();
  buildSizeJson();
  var inputs = document.querySelectorAll('#sizeTbody input[type=number]');
  if (inputs[idx]) {
    var orig = ORIGINAL_SL.find(function(o){return o.size===sizeRows[idx].label;});
    var oq   = orig ? parseInt(orig.qty) : 0;
    var ch   = sizeRows[idx].qty !== oq;
    inputs[idx].style.borderColor = ch ? '#93c5fd' : '#e2e8f0';
    inputs[idx].style.background  = ch ? '#eff6ff' : '#fff';
  }
}

function updateFooter() {
  var tq = sizeRows.reduce(function(s,r){return s+r.qty;},0);
  var ts = sizeRows.reduce(function(s,r){return s+r.qty*r.surcharge;},0);
  document.getElementById('foot-total-qty').textContent       = tq + ' pcs';
  document.getElementById('foot-total-surcharge').textContent = 'Rp ' + ts.toLocaleString('id-ID');
  document.getElementById('qty').value = tq;
}

function checkDiffBanner() {
  var banner = document.getElementById('size-diff-banner');
  var text   = document.getElementById('size-diff-text');
  var changed = sizeRows.filter(function(r){
    var o = ORIGINAL_SL.find(function(x){return x.size===r.label;});
    return r.qty !== (o ? parseInt(o.qty) : 0);
  });
  if (changed.length) {
    var labels = changed.map(function(r){
      var o = ORIGINAL_SL.find(function(x){return x.size===r.label;});
      return r.label+': '+(o?parseInt(o.qty):0)+' → '+r.qty;
    }).join(', ');
    text.textContent = 'Perubahan: ' + labels;
    banner.classList.remove('hidden');
  } else {
    banner.classList.add('hidden');
  }
}

function hapusUkuran(idx) { sizeRows.splice(idx,1); renderSizeTable(); computeAll(); buildSizeJson(); }

function tambahUkuranCustom() {
  var label = prompt('Masukkan nama ukuran (cth: 7XL):');
  if (!label || !label.trim()) return;
  var lt = label.trim().toUpperCase();
  if (sizeRows.find(function(r){return r.label===lt;})) { alert('Ukuran '+lt+' sudah ada!'); return; }
  var sc = surchargeFor(lt);
  sizeRows.push({label:lt, qty:0, surcharge:sc, isCustom:true});
  renderSizeTable();
}

function buildSizeJson() {
  var data = sizeRows.filter(function(r){return r.qty>0;}).map(function(r){return{size:r.label,qty:r.qty,surcharge:r.surcharge};});
  document.getElementById('size_list_json').value = JSON.stringify(data);
}

/* ─── KALKULASI ──────────────────────────────────────────────────────────── */
function totals() {
  var qty       = sizeRows.reduce(function(s,r){return s+r.qty;},0);
  var surcharge = sizeRows.reduce(function(s,r){return s+r.qty*r.surcharge;},0);
  var harga     = getNum('harga_jual');
  var hpp       = getNum('hpp');
  var dasar     = harga * qty;
  var total     = dasar + surcharge;
  var profit    = total - (hpp * qty);
  return { qty:qty, surcharge:surcharge, harga:harga, hpp:hpp, dasar:dasar, total:total, profit:profit };
}

function totalsReseller() {
  var t         = totals();
  var hrRes     = getNum('harga_reseller');
  var dasarRes  = hrRes * t.qty;
  var totalRes  = dasarRes + t.surcharge;
  return { dasarRes:dasarRes, totalRes:totalRes, surcharge:t.surcharge, qty:t.qty };
}

function computeAll() {
  computeInternal();
  if (IS_RESELLER) computeReseller();
}

/* INTERNAL */
function computeInternal() {
  var t = totals();

  // Surcharge row
  var sr = document.getElementById('int-surcharge-row');
  if (sr) sr.style.setProperty('display', t.surcharge > 0 ? 'flex' : 'none', 'important');
  var prevSur = document.getElementById('prev-surcharge');
  if (prevSur) prevSur.textContent = '+ ' + fmtRp(t.surcharge);

  var el = function(id){ return document.getElementById(id); };
  if (el('prev-jual-dasar')) el('prev-jual-dasar').textContent = fmtRp(t.dasar);
  if (el('prev-total'))      el('prev-total').textContent      = fmtRp(t.total);
  if (el('prev-profit'))     el('prev-profit').textContent     = fmtRp(t.profit);

  var dpVal = 0;
  if (payStatus === 'lunas') {
    dpVal = t.total;
    if (el('prev-dp'))   el('prev-dp').textContent   = fmtRp(t.total);
    if (el('prev-sisa')) el('prev-sisa').textContent = fmtRp(0);
  } else {
    if (!dpManual) {
      dpVal = Math.round(t.total * 0.6);
      var dpInp = document.getElementById('dp');
      if (dpInp) dpInp.value = dpVal > 0 ? dpVal.toLocaleString('id-ID') : '';
      setBadge('dp-badge','dp-pct-label',60,'auto',null);
    } else {
      dpVal = getNum('dp');
      var pct = t.total > 0 ? (dpVal / t.total * 100) : 0;
      setBadge('dp-badge','dp-pct-label',pct,'manual',function(){resetDpToAuto();});
    }
    if (el('prev-dp'))   el('prev-dp').textContent   = fmtRp(dpVal);
    if (el('prev-sisa')) el('prev-sisa').textContent = fmtRp(Math.max(0, t.total - dpVal));
  }
}

/* RESELLER */
function computeReseller() {
  var t   = totals();
  var tr  = totalsReseller();

  // Surcharge row
  var sr = document.getElementById('res-surcharge-row');
  if (sr) sr.style.setProperty('display', tr.surcharge > 0 ? 'flex' : 'none', 'important');
  var prevResSur = document.getElementById('prev-res-surcharge');
  if (prevResSur) prevResSur.textContent = '+ ' + fmtRp(tr.surcharge);

  var el = function(id){ return document.getElementById(id); };
  if (el('prev-res-dasar')) el('prev-res-dasar').textContent = fmtRp(tr.dasarRes);
  if (el('prev-res-total')) el('prev-res-total').textContent = fmtRp(tr.totalRes);

  var dpResVal = 0;
  if (!dpResManual) {
    dpResVal = Math.round(tr.totalRes * 0.6);
    var dpResInp = document.getElementById('dp_reseller');
    if (dpResInp) dpResInp.value = dpResVal > 0 ? dpResVal.toLocaleString('id-ID') : '';
    setBadge('dp-res-badge','dp-res-pct-label',60,'auto',null);
  } else {
    dpResVal = getNum('dp_reseller');
    var pctR = tr.totalRes > 0 ? (dpResVal / tr.totalRes * 100) : 0;
    setBadge('dp-res-badge','dp-res-pct-label',pctR,'manual',function(){resetDpResToAuto();});
  }
  if (el('prev-res-dp'))   el('prev-res-dp').textContent   = fmtRp(dpResVal);
  if (el('prev-res-sisa')) el('prev-res-sisa').textContent = fmtRp(Math.max(0, tr.totalRes - dpResVal));
}

function setBadge(badgeId, labelId, pct, mode, onclickFn) {
  var badge = document.getElementById(badgeId);
  var label = document.getElementById(labelId);
  if (!badge) return;
  var pctStr = (pct%1===0) ? pct.toFixed(0) : pct.toFixed(1);
  badge.textContent = pctStr + '%';
  if (label) label.textContent = '(' + pctStr + '%)';
  if (mode === 'auto') {
    badge.className = 'dp-badge auto';
    badge.style.pointerEvents = 'none'; badge.onclick = null;
  } else {
    badge.className = 'dp-badge manual';
    badge.style.pointerEvents = 'auto'; badge.onclick = onclickFn;
  }
}

/* ─── DP INTERNAL handlers ──────────────────────────────────────────────── */
function onDpManualInput() {
  fmtInput('dp');
  dpManual = true;
  computeInternal();
}
function resetDpToAuto() {
  dpManual = false;
  computeInternal();
}

/* ─── DP RESELLER handlers ──────────────────────────────────────────────── */
function onDpResellerInput() {
  fmtInput('dp_reseller');
  dpResManual = true;
  computeReseller();
}
function resetDpResToAuto() {
  dpResManual = false;
  computeReseller();
}

/* ─── PAYMENT STATUS ─────────────────────────────────────────────────────── */
function updatePaymentStatusUI(status) {
  payStatus = status;
  var wrap  = document.getElementById('dp-field-wrap');
  if (!wrap) return;
  if (status === 'lunas') {
    wrap.style.opacity       = '0.4';
    wrap.style.pointerEvents = 'none';
  } else {
    wrap.style.opacity       = '';
    wrap.style.pointerEvents = '';
    dpManual = false;
  }
  computeInternal();
}

/* ─── FORMAT INPUT ───────────────────────────────────────────────────────── */
function attachFmt(id, onchange) {
  var el = document.getElementById(id); if (!el) return;
  el.addEventListener('input', function() { fmtInput(id); if (onchange) onchange(); });
}
attachFmt('harga_jual',     computeAll);
attachFmt('hpp',            computeInternal);
attachFmt('harga_reseller', computeReseller);

/* ─── TAB KEUANGAN ───────────────────────────────────────────────────────── */
function switchFinTab(tab) {
  ['reseller','internal'].forEach(function(t) {
    var panel = document.getElementById('fpanel-'+t);
    var btn   = document.getElementById('ftab-'+t);
    if (!panel || !btn) return;
    if (t === tab) {
      panel.classList.add('active');
      btn.classList.add('active-'+t);
    } else {
      panel.classList.remove('active');
      btn.classList.remove('active-reseller');
      btn.classList.remove('active-internal');
    }
  });
}

/* ─── DESIGN FILE HANDLERS ───────────────────────────────────────────────── */
function toggleDeleteDesign(btn, filename) {
  var thumb = btn.closest('.d-thumb');
  var idx   = filesToDel.indexOf(filename);
  if (idx === -1) {
    filesToDel.push(filename);
    thumb.classList.add('marked');
    btn.textContent = '✓'; btn.classList.add('undo'); btn.title = 'Batalkan hapus';
  } else {
    filesToDel.splice(idx,1);
    thumb.classList.remove('marked');
    btn.textContent = '×'; btn.classList.remove('undo'); btn.title = 'Hapus';
  }
  document.getElementById('delete_design_files').value = filesToDel.join(',');
}

document.getElementById('designInput').addEventListener('change', function(e) {
  handleDesignFiles(Array.from(e.target.files));
});

var uz = document.getElementById('uploadZone');
uz.addEventListener('dragover',  function(e){ e.preventDefault(); uz.classList.add('drag-over'); });
uz.addEventListener('dragleave', function()  { uz.classList.remove('drag-over'); });
uz.addEventListener('drop', function(e) {
  e.preventDefault(); uz.classList.remove('drag-over');
  var files = Array.from(e.dataTransfer.files).filter(function(f){return f.type==='image/jpeg'||f.type==='image/png';});
  handleDesignFiles(files);
});

function handleDesignFiles(files) {
  files.forEach(function(f){
    if (newFiles.length >= 5) { alert('Maksimal 5 file design!'); return; }
    if (f.size > 5*1024*1024) { alert(f.name+' terlalu besar (maks 5MB)!'); return; }
    newFiles.push(f);
  });
  renderNewPreviews();
}

function renderNewPreviews() {
  var grid    = document.getElementById('newDesignGrid');
  var infoRow = document.getElementById('uploadInfoRow');
  var count   = document.getElementById('fileCountTxt');
  if (newFiles.length === 0) {
    grid.style.display    = 'none';
    infoRow.style.display = 'none';
    return;
  }
  grid.style.display    = '';
  infoRow.style.display = 'flex';
  count.textContent     = newFiles.length;
  grid.innerHTML        = '';
  newFiles.forEach(function(f,idx){
    var reader = new FileReader();
    reader.onload = function(e) {
      var thumb = document.createElement('div');
      thumb.className = 'd-thumb d-thumb-new';
      thumb.innerHTML = '<img src="'+e.target.result+'" alt="'+f.name+'">'+
        '<button type="button" class="d-del" onclick="removeNewFile('+idx+');return false;" title="Hapus">×</button>'+
        '<div class="d-name">'+f.name+'</div>';
      grid.appendChild(thumb);
    };
    reader.readAsDataURL(f);
  });
}

function removeNewFile(idx) { newFiles.splice(idx,1); renderNewPreviews(); }
function clearDesign()      { newFiles=[]; document.getElementById('designInput').value=''; renderNewPreviews(); }

/* ─── FORM SUBMIT ────────────────────────────────────────────────────────── */
document.getElementById('formEdit').addEventListener('submit', function() {
  buildSizeJson();
  if (newFiles.length > 0 && window.DataTransfer) {
    var dt = new DataTransfer();
    newFiles.forEach(function(f){ dt.items.add(f); });
    document.getElementById('designInput').files = dt.files;
  }
}, true);

/* ─── INIT ───────────────────────────────────────────────────────────────── */
(function init() {
  initSizeRows();
  renderSizeTable();
  buildSizeJson();

  // DP reseller init
  if (IS_RESELLER) {
    var dpResInp = document.getElementById('dp_reseller');
    if (ORIGINAL_DPRES > 0) {
      if (dpResInp) dpResInp.value = ORIGINAL_DPRES.toLocaleString('id-ID');
      dpResManual = true;
    }
  }

  // DP internal + payment status
  if (ORIGINAL_PAY === 'lunas') {
    updatePaymentStatusUI('lunas');
  } else {
    var qty       = sizeRows.reduce(function(s,r){return s+r.qty;},0);
    var surcharge = sizeRows.reduce(function(s,r){return s+r.qty*r.surcharge;},0);
    var harga     = getNum('harga_jual');
    var totalJual = harga*qty+surcharge;
    var auto60    = Math.round(totalJual*0.6);

    if (ORIGINAL_DP > 0 && Math.abs(ORIGINAL_DP - auto60) > 1) {
      dpManual = true;
      var dpInp = document.getElementById('dp');
      if (dpInp) dpInp.value = ORIGINAL_DP.toLocaleString('id-ID');
    } else {
      var dpInp2 = document.getElementById('dp');
      if (dpInp2) dpInp2.value = (ORIGINAL_DP > 0 ? ORIGINAL_DP : auto60).toLocaleString('id-ID');
    }
  }

  computeAll();
})();
</script>

<?php
$content = ob_get_clean();
require_once __DIR__ . '/../../includes/header.php';
echo $content;
require_once __DIR__ . '/../../includes/footer.php';
?>