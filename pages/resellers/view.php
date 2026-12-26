<?php
// pages/resellers/view.php — Detail Reseller
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
requireLogin();
requireAdmin();

$pdo = getDB();
$id  = (int)($_GET['id'] ?? 0);

if (!$id) {
    redirectWithMsg('error', 'ID reseller tidak valid.', BASE_URL . '/resellers');
}

$stmt = $pdo->prepare("SELECT * FROM resellers WHERE id = ?");
$stmt->execute([$id]);
$reseller = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$reseller) {
    redirectWithMsg('error', 'Reseller tidak ditemukan.', BASE_URL . '/resellers');
}

// Statistik order
$stmtStat = $pdo->prepare("
    SELECT
        COUNT(*)                        AS total_order,
        COALESCE(SUM(o.total_harga), 0) AS total_nilai,
        COALESCE(SUM(o.qty), 0)         AS total_qty,
        COALESCE(SUM(
            CASE WHEN o.harga_reseller IS NOT NULL
                 THEN (o.harga_reseller - o.harga_jual) * o.qty
                 ELSE 0 END
        ), 0)                           AS total_profit_reseller,
        SUM(CASE WHEN o.status = 'pending' THEN 1 ELSE 0 END) AS jml_pending,
        SUM(CASE WHEN o.status = 'proses'  THEN 1 ELSE 0 END) AS jml_proses,
        SUM(CASE WHEN o.status = 'selesai' THEN 1 ELSE 0 END) AS jml_selesai,
        SUM(CASE WHEN o.status = 'lunas'   THEN 1 ELSE 0 END) AS jml_lunas,
        SUM(CASE WHEN o.status = 'batal'   THEN 1 ELSE 0 END) AS jml_batal
    FROM orders o
    WHERE o.reseller_id = ?
");
$stmtStat->execute([$id]);
$stat = $stmtStat->fetch(PDO::FETCH_ASSOC);

// Daftar order terbaru
$stmtOrders = $pdo->prepare("
    SELECT
        o.id, o.kode_order, o.nama_produk, o.qty,
        o.harga_jual, o.harga_reseller, o.total_harga,
        o.status, o.payment_status,
        o.tgl_masuk, o.tgl_deadline, o.tgl_selesai,
        c.nama AS customer_nama
    FROM orders o
    LEFT JOIN customers c ON c.id = o.customer_id
    WHERE o.reseller_id = ?
    ORDER BY o.created_at DESC
    LIMIT 20
");
$stmtOrders->execute([$id]);
$orders = $stmtOrders->fetchAll(PDO::FETCH_ASSOC);

$statusBadge = function(string $status): string {
    $map = [
        'pending' => ['#fef9c3', '#854d0e', 'Pending'],
        'proses'  => ['#dbeafe', '#1d4ed8', 'Proses'],
        'selesai' => ['#dcfce7', '#15803d', 'Selesai'],
        'lunas'   => ['#f0fdf4', '#16a34a', 'Lunas'],
        'batal'   => ['#fef2f2', '#dc2626', 'Batal'],
    ];
    [$bg, $color, $label] = $map[$status] ?? ['#f1f5f9', '#64748b', ucfirst($status)];
    return "<span style=\"background:{$bg};color:{$color};font-size:11px;font-weight:700;
            padding:3px 9px;border-radius:999px;white-space:nowrap;display:inline-block;\">{$label}</span>";
};

$pageTitle      = 'Detail Reseller: ' . $reseller['nama'];
$pageBreadcrumb = 'Detail Reseller';
ob_start();
?>

<style>
*, *::before, *::after { box-sizing: border-box; }

/* ── Back link ── */
.vw-back {
    display: inline-flex; align-items: center; gap: 6px;
    font-size: 13px; font-weight: 600; color: #94a3b8;
    text-decoration: none; margin-bottom: 16px;
    transition: color 0.15s;
}
.vw-back:hover { color: #1e293b; }
.vw-back svg { width: 16px; height: 16px; flex-shrink: 0; }

/* ── Flash ── */
.vw-flash {
    border-radius: 10px; padding: 11px 14px;
    font-size: 13px; font-weight: 600; margin-bottom: 16px;
}
.vw-flash.error   { background: #fef2f2; color: #dc2626; border: 1px solid #fecaca; }
.vw-flash.success { background: #f0fdf4; color: #16a34a; border: 1px solid #bbf7d0; }

/* ── Layout utama: 2 kolom atas, full-width bawah ── */
.vw-top-row {
    display: grid;
    grid-template-columns: 290px 1fr;
    gap: 16px;
    align-items: start;
    margin-bottom: 16px;
}

/* ── Card ── */
.vw-card {
    background: #fff;
    border: 1px solid #e8edf4;
    border-radius: 16px;
    padding: 20px;
}

/* ── Sidebar profil ── */
.vw-profile-top {
    text-align: center;
    padding-bottom: 16px;
    border-bottom: 1px solid #f1f5f9;
    margin-bottom: 14px;
}
.vw-avatar {
    width: 64px; height: 64px; border-radius: 50%;
    margin: 0 auto 10px;
    background: linear-gradient(135deg, #dbeafe, #bfdbfe);
    color: #1d4ed8; font-size: 24px; font-weight: 800;
    display: flex; align-items: center; justify-content: center;
}
.vw-nama { font-size: clamp(14px, 3.5vw, 16px); font-weight: 800; color: #1e293b; margin: 0 0 6px; }
.vw-telp {
    display: inline-flex; align-items: center; gap: 5px;
    font-size: 12.5px; color: #16a34a; text-decoration: none; font-weight: 600;
}
.vw-telp svg { width: 13px; height: 13px; flex-shrink: 0; }
.vw-telp:hover { text-decoration: underline; }
.vw-no-telp { font-size: 12.5px; color: #cbd5e1; }

/* ── Info rows ── */
.vw-info-row {
    display: flex; gap: 10px; align-items: flex-start;
    padding: 9px 0; border-bottom: 1px solid #f1f5f9;
}
.vw-info-row:last-child { border-bottom: none; padding-bottom: 0; }
.vw-info-label {
    font-size: 12px; color: #94a3b8; font-weight: 600;
    width: 84px; flex-shrink: 0; padding-top: 1px;
}
.vw-info-value {
    font-size: 13px; color: #1e293b; font-weight: 600;
    flex: 1; word-break: break-word; line-height: 1.4;
}

/* ── Aksi tombol ── */
.vw-actions { display: flex; gap: 8px; margin-top: 16px; }
.vw-btn-edit {
    flex: 1; display: flex; align-items: center; justify-content: center; gap: 6px;
    background: #1d4ed8; color: #fff; border: none; border-radius: 10px;
    height: 40px; font-size: 13px; font-weight: 600;
    text-decoration: none; cursor: pointer; font-family: inherit;
    transition: background 0.15s;
}
.vw-btn-edit:hover { background: #1e40af; }
.vw-btn-edit svg { width: 14px; height: 14px; flex-shrink: 0; }
.vw-btn-del {
    width: 40px; height: 40px; flex-shrink: 0;
    border-radius: 10px; border: 1.5px solid #fecaca;
    background: #fef2f2; color: #dc2626; cursor: pointer;
    display: flex; align-items: center; justify-content: center;
    transition: background 0.15s, border-color 0.15s;
}
.vw-btn-del:hover { background: #fee2e2; border-color: #fca5a5; }
.vw-btn-del svg { width: 16px; height: 16px; flex-shrink: 0; }

/* ── Section title ── */
.vw-section-title {
    font-size: 14px; font-weight: 700; color: #1e293b;
    margin: 0 0 14px; display: flex; align-items: center; gap: 8px;
}
.vw-section-title svg { width: 16px; height: 16px; flex-shrink: 0; color: #1d4ed8; }

/* ── Stat grid: 4 kolom di kanan ── */
.vw-stat-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 10px; margin-bottom: 14px;
}
.vw-stat-box {
    background: #f8fafc; border: 1px solid #e8edf4;
    border-radius: 12px; padding: 12px 14px;
}
.vw-stat-label {
    font-size: 10.5px; color: #94a3b8; font-weight: 700;
    text-transform: uppercase; letter-spacing: 0.05em; margin-bottom: 5px;
}
.vw-stat-value {
    font-size: clamp(14px, 2.5vw, 18px); font-weight: 800;
    color: #1e293b; line-height: 1;
}
.vw-stat-value.blue  { color: #1d4ed8; }
.vw-stat-value.green { color: #16a34a; }
.vw-stat-value.red   { color: #dc2626; }
.vw-stat-sub { font-size: 11px; color: #94a3b8; margin-top: 4px; }

/* ── Status pills ── */
.vw-status-bar {
    display: flex; gap: 6px; flex-wrap: wrap;
    background: #f8fafc; border: 1px solid #e8edf4;
    border-radius: 12px; padding: 10px 12px;
}
.vw-status-pill {
    display: flex; align-items: center; gap: 5px;
    font-size: 12px; font-weight: 600; padding: 4px 10px; border-radius: 8px;
}

/* ── Card riwayat order: full width ── */
.vw-card-order {
    background: #fff;
    border: 1px solid #e8edf4;
    border-radius: 16px;
    padding: 20px 20px 0;
}

/* ── Riwayat Order header ── */
.vw-order-header {
    display: flex; align-items: center;
    justify-content: space-between; margin-bottom: 14px; gap: 8px;
    flex-wrap: wrap;
}
.vw-order-header .vw-section-title { margin: 0; }
.vw-lihat-semua {
    font-size: 12.5px; font-weight: 600; color: #2563eb;
    text-decoration: none; white-space: nowrap;
}
.vw-lihat-semua:hover { text-decoration: underline; }

/* ── Tabel order ── */
.vw-table-wrap {
    overflow-x: auto;
    border-radius: 0 0 16px 16px;
    border-top: 1px solid #e8edf4;
    -webkit-overflow-scrolling: touch;
}
.vw-table {
    width: 100%; border-collapse: collapse;
    font-size: clamp(11.5px, 2.5vw, 13px);
    min-width: 640px;
}
.vw-table thead tr { background: #f8fafc; }
.vw-table th {
    padding: 10px 12px;
    font-size: clamp(9.5px, 2vw, 11px);
    font-weight: 700; color: #94a3b8;
    text-transform: uppercase; letter-spacing: 0.04em;
    text-align: center; white-space: nowrap;
    border-bottom: 1px solid #e8edf4;
}
.vw-table td {
    padding: 10px 12px; border-bottom: 1px solid #f1f5f9;
    color: #1e293b; vertical-align: middle;
    text-align: center;
}
.vw-table tbody tr:last-child td { border-bottom: none; }
.vw-table tbody tr:hover td { background: #f8fafc; }
.vw-kode-link {
    font-weight: 700; color: #1d4ed8; text-decoration: none;
    font-family: monospace; font-size: clamp(11px, 2.5vw, 12.5px);
}
.vw-kode-link:hover { text-decoration: underline; }
.profit-positive { color: #16a34a; font-weight: 700; }
.profit-negative { color: #dc2626; font-weight: 700; }
.profit-none     { color: #94a3b8; }

/* ── Produk cell ── */
.td-produk { min-width: 130px; text-align: center !important; }
.td-produk .produk-nama {
    font-weight: 600;
    font-size: clamp(11.5px, 2.5vw, 13px);
    line-height: 1.3;
}
.td-produk .produk-customer { font-size: 11px; color: #94a3b8; margin-top: 2px; }

/* ── Empty state ── */
.vw-empty {
    text-align: center; padding: 3rem 1rem 3.5rem;
    color: #94a3b8; font-size: 13px;
}
.vw-empty svg {
    width: 42px; height: 42px; margin: 0 auto 10px;
    display: block; color: #cbd5e1;
}

/* ── Modal ── */
.vw-modal-overlay {
    display: none; position: fixed; inset: 0; z-index: 50;
    align-items: center; justify-content: center;
    background: rgba(0,0,0,0.45); backdrop-filter: blur(2px);
    padding: 16px;
}
.vw-modal-box {
    background: #fff; border-radius: 18px; padding: 24px;
    max-width: 340px; width: 100%; margin: auto;
    max-height: calc(100vh - 32px); overflow-y: auto;
}
.vw-modal-btn-batal {
    flex: 1; padding: 11px;
    border: 1.5px solid #e2e8f0; border-radius: 10px;
    font-size: clamp(13px, 3.5vw, 13.5px); font-weight: 600;
    color: #475569; background: #fff; cursor: pointer; font-family: inherit;
}
.vw-modal-btn-hapus {
    flex: 1; padding: 11px;
    background: #dc2626; color: #fff; border: none; border-radius: 10px;
    font-size: clamp(13px, 3.5vw, 13.5px); font-weight: 600;
    cursor: pointer; font-family: inherit; width: 100%;
}

/* ── Desktop/Mobile visibility ── */
/* ── Desktop/Mobile visibility ── */
.vw-desktop-only { display: block !important; }
.vw-mobile-only  { display: none !important; }

/* ── Mobile Card List ── */
.vw-card-list {
    padding: 12px 16px 16px;
    display: flex;
    flex-direction: column;
    gap: 12px;
}

.mob-order-card {
    border: 1px solid #e8edf4;
    border-radius: 14px;
    padding: 14px 14px 10px;
    background: #fff;
    display: flex;
    flex-direction: column;
    gap: 6px;
}

a.mob-order-card {
    text-decoration: none;
    color: inherit;
    cursor: pointer;
    transition: box-shadow 0.15s, transform 0.1s;
    -webkit-tap-highlight-color: transparent;
}
a.mob-order-card:hover {
    box-shadow: 0 4px 16px rgba(0,0,0,0.08);
}
a.mob-order-card:active {
    transform: scale(0.985);
    box-shadow: 0 2px 8px rgba(0,0,0,0.1);
    background: #f8fafc;
}

.mob-card-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    flex-wrap: wrap;
}

.mob-kode {
    font-family: monospace;
    font-size: 14px;
    font-weight: 800;
    color: #1e293b;
    text-decoration: none;
    letter-spacing: 0.02em;
}
.mob-kode:hover { color: #1d4ed8; }

.mob-badges {
    display: flex;
    align-items: center;
    gap: 5px;
    flex-wrap: wrap;
}
.mob-badge-lunas {
    background: #dcfce7; color: #15803d;
    font-size: 11px; font-weight: 700;
    padding: 3px 9px; border-radius: 999px;
    display: inline-block; white-space: nowrap;
}
.mob-badge-dp {
    background: #fef9c3; color: #854d0e;
    font-size: 11px; font-weight: 700;
    padding: 3px 9px; border-radius: 999px;
    display: inline-block;
}

.mob-sub {
    font-size: 12px;
    color: #94a3b8;
    font-weight: 500;
    line-height: 1.4;
}
.mob-dot { margin: 0 4px; }

.mob-produk {
    font-size: 14px;
    font-weight: 700;
    color: #1e293b;
    line-height: 1.3;
}
.mob-qty {
    font-size: 13px;
    font-weight: 600;
    color: #64748b;
    margin-left: 3px;
}

/* 3 kotak angka */
.mob-nums {
    display: grid;
    grid-template-columns: 1fr 1.2fr 1fr;
    gap: 6px;
    margin-top: 4px;
}
.mob-num-box {
    background: #f8fafc;
    border: 1px solid #e8edf4;
    border-radius: 10px;
    padding: 9px 10px;
    display: flex;
    flex-direction: column;
    gap: 4px;
    min-width: 0;
}
.mob-num-orange { background: #fff7ed; border-color: #fed7aa; }
.mob-num-green  { background: #f0fdf4; border-color: #bbf7d0; }

.mob-num-label {
    font-size: 9px;
    font-weight: 700;
    color: #94a3b8;
    text-transform: uppercase;
    letter-spacing: 0.03em;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}
.mob-num-val {
    font-size: 13px;
    font-weight: 800;
    color: #1e293b;
    line-height: 1.25;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.mob-card-footer {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-top: 4px;
    padding-top: 8px;
    border-top: 1px solid #f1f5f9;
}
.mob-deadline {
    font-size: 12px;
    color: #94a3b8;
    font-weight: 500;
}
.mob-detail-link {
    font-size: 12.5px;
    font-weight: 700;
    color: #2563eb;
    text-decoration: none;
}
.mob-detail-link:hover { text-decoration: underline; }

/* Tambahkan di <style> atau file CSS kamu */
.mob-order-card-tw {
  -webkit-tap-highlight-color: transparent;
  touch-action: manipulation;
}

.mob-order-card-tw:active {
  transform: scale(0.98);
  background-color: #f9fafb;
  border-color: #d1d5db;
  box-shadow: 0 1px 3px rgba(0,0,0,0.08);
  transition: none;
}
/* ════════════════════════════
   RESPONSIVE BREAKPOINTS
════════════════════════════ */

/* Tablet (≤ 900px): stack vertikal */
@media (max-width: 900px) {
    .vw-top-row { grid-template-columns: 1fr; }
    .vw-stat-grid { grid-template-columns: repeat(4, 1fr); }
}

/* Mobile (≤ 640px) */
@media (max-width: 640px) {
    .vw-desktop-only { display: none !important; }
    .vw-mobile-only  { display: block !important; }

    .vw-card { padding: 16px; }
    .vw-card-order { padding: 16px 0 0; }
    .vw-order-header { padding: 0 16px; }

    .vw-stat-grid { grid-template-columns: 1fr 1fr; }

    .vw-actions { flex-direction: row; }

    .vw-modal-box { padding: 20px; }
    .vw-modal-box > div:last-child { flex-direction: column; }
    .vw-modal-btn-batal,
    .vw-modal-btn-hapus { width: 100%; }

    .vw-table { min-width: 560px; }

    .mob-num-val   { font-size: 9px; }
    .mob-num-label { font-size: 8.5px; }
}

/* Extra small (≤ 380px) */
@media (max-width: 380px) {
    .vw-stat-grid  { grid-template-columns: 1fr 1fr; gap: 8px; }
    .vw-stat-value { font-size: 13px; }
    .vw-avatar     { width: 54px; height: 54px; font-size: 20px; }
    .mob-nums      { gap: 4px; grid-template-columns: 1fr 1.2fr 1fr; }
    .mob-num-box   { padding: 7px 8px; }
    .mob-num-val   { font-size: 11px; }
    .mob-num-label { font-size: 8px; }
}
</style>

<!-- Back link -->
<a href="<?= BASE_URL ?>/resellers/" class="vw-back">
    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/>
    </svg>
    Kembali ke Daftar Reseller
</a>

<?php
$flash = getFlash();
if ($flash):
?>
<div class="vw-flash <?= e($flash['type']) ?>">
    <?= e($flash['msg']) ?>
</div>
<?php endif; ?>

<!-- ── Baris atas: sidebar + statistik ── -->
<div class="vw-top-row">

    <!-- Sidebar Profil -->
    <div>
        <div class="vw-card">
            <div class="vw-profile-top">
                <div class="vw-avatar">
                    <?= strtoupper(mb_substr($reseller['nama'], 0, 1)) ?>
                </div>
                <p class="vw-nama"><?= e($reseller['nama']) ?></p>
                <?php if ($reseller['telepon']): ?>
                    <a href="https://wa.me/<?= preg_replace('/\D/', '', $reseller['telepon']) ?>"
                       target="_blank" class="vw-telp">
                        <svg fill="currentColor" viewBox="0 0 24 24">
                            <path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347z"/>
                            <path d="M12 0C5.373 0 0 5.373 0 12c0 2.115.553 4.103 1.522 5.836L.057 23.25c-.077.307.214.583.517.498l5.549-1.455A11.944 11.944 0 0012 24c6.627 0 12-5.373 12-12S18.627 0 12 0zm0 21.75a9.734 9.734 0 01-4.964-1.357l-.356-.212-3.694.969.987-3.608-.232-.371A9.722 9.722 0 012.25 12C2.25 6.615 6.615 2.25 12 2.25S21.75 6.615 21.75 12 17.385 21.75 12 21.75z"/>
                        </svg>
                        <?= e($reseller['telepon']) ?>
                    </a>
                <?php else: ?>
                    <span class="vw-no-telp">Belum ada nomor HP</span>
                <?php endif; ?>
            </div>

            <div class="vw-info-row">
                <span class="vw-info-label">PIC</span>
                <span class="vw-info-value">
                    <span style="background:#f0fdf4;color:#16a34a;font-size:11px;
                                 font-weight:700;padding:3px 9px;border-radius:999px;display:inline-block;">
                        <?= e($reseller['pic_nama']) ?>
                    </span>
                </span>
            </div>
            <div class="vw-info-row">
                <span class="vw-info-label">Bergabung</span>
                <span class="vw-info-value"><?= date('d M Y', strtotime($reseller['created_at'])) ?></span>
            </div>
            <?php if (!empty($reseller['catatan'])): ?>
            <div class="vw-info-row">
                <span class="vw-info-label">Catatan</span>
                <span class="vw-info-value" style="font-weight:400;color:#475569;font-size:12.5px;line-height:1.5;">
                    <?= nl2br(e($reseller['catatan'])) ?>
                </span>
            </div>
            <?php endif; ?>

            <div class="vw-actions">
                <a href="<?= BASE_URL ?>/resellers/edit?id=<?= $reseller['id'] ?>" class="vw-btn-edit">
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5
                               m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                    </svg>
                    Edit
                </a>
                <button type="button" class="vw-btn-del" title="Hapus Reseller"
                        onclick="vwBukaModal(<?= $reseller['id'] ?>, '<?= e($reseller['nama']) ?>', <?= (int)$stat['total_order'] ?>)">
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7
                               m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                    </svg>
                </button>
            </div>
        </div>
    </div>

    <!-- Statistik -->
    <div>
        <div class="vw-card" style="height:100%;">
            <p class="vw-section-title">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9
                           a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5
                           a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/>
                </svg>
                Statistik Order
            </p>

            <div class="vw-stat-grid">
                <div class="vw-stat-box">
                    <div class="vw-stat-label">Total Order</div>
                    <div class="vw-stat-value blue"><?= (int)$stat['total_order'] ?></div>
                    <div class="vw-stat-sub">order masuk</div>
                </div>
                <div class="vw-stat-box">
                    <div class="vw-stat-label">Total Qty</div>
                    <div class="vw-stat-value"><?= number_format((int)$stat['total_qty']) ?></div>
                    <div class="vw-stat-sub">pcs</div>
                </div>
                <div class="vw-stat-box">
                    <div class="vw-stat-label">Nilai Order</div>
                    <div class="vw-stat-value" style="font-size:clamp(12px,2vw,14px);">
                        <?= rupiah((float)$stat['total_nilai']) ?>
                    </div>
                    <div class="vw-stat-sub">total transaksi</div>
                </div>
                <div class="vw-stat-box">
                    <div class="vw-stat-label">Profit Reseller</div>
                    <?php $profit = (float)$stat['total_profit_reseller']; ?>
                    <div class="vw-stat-value <?= $profit >= 0 ? 'green' : 'red' ?>"
                         style="font-size:clamp(12px,2vw,14px);">
                        <?= rupiah($profit) ?>
                    </div>
                    <div class="vw-stat-sub">selisih harga</div>
                </div>
            </div>

            <?php if ((int)$stat['total_order'] > 0): ?>
            <div class="vw-status-bar">
                <?php
                $statusList = [
                    ['jml_pending', '#fef9c3', '#854d0e', 'Pending'],
                    ['jml_proses',  '#dbeafe', '#1d4ed8', 'Proses'],
                    ['jml_selesai', '#dcfce7', '#15803d', 'Selesai'],
                    ['jml_lunas',   '#f0fdf4', '#16a34a', 'Lunas'],
                    ['jml_batal',   '#fef2f2', '#dc2626', 'Batal'],
                ];
                foreach ($statusList as [$key, $bg, $color, $label]):
                    if ((int)$stat[$key] > 0): ?>
                    <span class="vw-status-pill" style="background:<?= $bg ?>;color:<?= $color ?>;">
                        <?= $label ?>: <strong><?= $stat[$key] ?></strong>
                    </span>
                <?php endif; endforeach; ?>
            </div>
            <?php endif; ?>
        </div>
    </div>

</div>

<!-- ── Baris bawah: Riwayat Order full width ── -->
<div class="vw-card-order">
    <div class="vw-order-header">
        <p class="vw-section-title">
            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2
                       M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/>
            </svg>
            Riwayat Order
        </p>
        <a href="<?= BASE_URL ?>/orders?reseller_id=<?= $reseller['id'] ?>" class="vw-lihat-semua">
            Lihat Semua →
        </a>
    </div>

   <?php if (empty($orders)): ?>
<div class="vw-empty">
    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.4"
            d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2
               M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/>
    </svg>
    Belum ada order dari reseller ini.
</div>
<?php else: ?>

<!-- ── Tabel: tampil di ≥ 641px ── -->
<div class="vw-table-wrap vw-desktop-only">
    <table class="vw-table">
        <thead>
            <tr>
                <th>Kode Order</th>
                <th>Produk</th>
                <th>Qty</th>
                <th>Harga Jual</th>
                <th>Harga Reseller</th>
                <th>Profit / Order</th>
                <th>Status</th>
                <th>Tgl Masuk</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($orders as $o):
                $profitOrder = (!empty($o['harga_reseller']))
                    ? ((float)$o['harga_reseller'] - (float)$o['harga_jual']) * (int)$o['qty']
                    : null;
            ?>
            <tr>
                <td>
                    <a href="<?= BASE_URL ?>/orders/detail?id=<?= $o['id'] ?>" class="vw-kode-link">
                        <?= e($o['kode_order']) ?>
                    </a>
                </td>
                <td class="td-produk">
                    <div class="produk-nama"><?= e($o['nama_produk']) ?></div>
                    <?php if (!empty($o['customer_nama'])): ?>
                    <div class="produk-customer"><?= e($o['customer_nama']) ?></div>
                    <?php endif; ?>
                </td>
                <td style="font-weight:600;white-space:nowrap;">
                    <?= number_format((int)$o['qty']) ?> pcs
                </td>
                <td style="font-size:12px;white-space:nowrap;">
                    <?= rupiah((float)$o['harga_jual']) ?>
                </td>
                <td style="white-space:nowrap;">
                    <?php if (!empty($o['harga_reseller'])): ?>
                        <span style="color:#1d4ed8;font-weight:700;font-size:12px;">
                            <?= rupiah((float)$o['harga_reseller']) ?>
                        </span>
                    <?php else: ?>
                        <span class="profit-none">—</span>
                    <?php endif; ?>
                </td>
                <td style="white-space:nowrap;">
                    <?php if ($profitOrder !== null): ?>
                        <span class="<?= $profitOrder >= 0 ? 'profit-positive' : 'profit-negative' ?>"
                              style="font-size:12px;">
                            <?= rupiah($profitOrder) ?>
                        </span>
                    <?php else: ?>
                        <span class="profit-none">—</span>
                    <?php endif; ?>
                </td>
                <td><?= $statusBadge($o['status']) ?></td>
                <td style="font-size:11.5px;color:#64748b;white-space:nowrap;">
                    <?= date('d M Y', strtotime($o['tgl_masuk'])) ?>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<!-- ── Card list: tampil di ≤ 640px ── -->
<div class="md:hidden flex flex-col gap-3 p-3">
    <?php foreach ($orders as $o): ?>
    <a href="<?= BASE_URL ?>/orders/detail?id=<?= $o['id'] ?>" 
   class="mob-order-card-tw block p-4 bg-white rounded-2xl border border-gray-200 shadow-sm transition-all duration-150 select-none active:scale-[0.98] active:bg-gray-50 active:border-gray-300"
   style="-webkit-tap-highlight-color: transparent; touch-action: manipulation;">
      
      <!-- Baris 1: kode order + badges -->
      <div class="flex items-start justify-between mb-2">
        <div class="flex-1 min-w-0">
          <p class="font-bold text-gray-800 text-sm truncate"><?= e($o['kode_order']) ?></p>
          <p class="text-xs text-gray-500">
            <?php if (!empty($o['customer_nama'])): ?>
              <?= e($o['customer_nama']) ?>
              <?php if (!empty($reseller['nama'])): ?>
                • <?= e($reseller['nama']) ?>
              <?php endif; ?>
            <?php endif; ?>
          </p>
        </div>
        <div class="flex gap-2 flex-wrap justify-end flex-shrink-0 ml-2">
          <?= $statusBadge($o['status']) ?>
          <?php if ($o['payment_status'] === 'lunas'): ?>
            <span class="inline-flex items-center px-2 py-1 rounded-full text-xs font-semibold bg-green-100 text-green-700 whitespace-nowrap">
                Lunas
            </span>
            <?php elseif ($o['payment_status'] === 'dp'): ?>
            <span class="inline-flex items-center gap-1 px-2 py-1 rounded-full text-xs font-semibold bg-orange-100 text-orange-700 whitespace-nowrap">
                <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                Sudah DP
            </span>
            <?php endif; ?>
        </div>
      </div>

      <!-- Baris 2: nama produk + qty -->
      <p class="text-sm text-gray-700 mb-2 line-clamp-2">
        <?= e($o['nama_produk']) ?>
        <span class="text-gray-400">(<?= number_format((int)$o['qty']) ?> pcs)</span>
      </p>

      <!-- Baris 3: 3 kotak angka -->
      <?php
        $profitOrder = (!empty($o['harga_reseller']))
            ? ((float)$o['harga_reseller'] - (float)$o['harga_jual']) * (int)$o['qty']
            : null;
        $hargaJual = (float)$o['harga_jual'];
      ?>
      <div class="grid grid-cols-3 gap-2 text-xs mb-3">
        <div class="bg-gray-50 rounded-lg p-2 text-center">
          <p class="text-gray-400" style="font-size:10px;">Harga Jual</p>
          <p class="font-bold text-gray-800"><?= rupiah($hargaJual) ?></p>
        </div>
        <div class="bg-orange-50 rounded-lg p-2 text-center">
          <p class="text-orange-400" style="font-size:10px;">Harga Reseller</p>
          <?php if (!empty($o['harga_reseller'])): ?>
            <p class="font-bold text-orange-700"><?= rupiah((float)$o['harga_reseller']) ?></p>
          <?php else: ?>
            <p class="font-bold text-gray-300">—</p>
          <?php endif; ?>
        </div>
        <div class="bg-emerald-50 rounded-lg p-2 text-center">
          <p class="text-emerald-400" style="font-size:10px;">Profit</p>
          <?php if ($profitOrder !== null): ?>
            <p class="font-bold text-emerald-700"><?= rupiah($profitOrder) ?></p>
          <?php else: ?>
            <p class="font-bold text-gray-300">—</p>
          <?php endif; ?>
        </div>
      </div>

      <!-- Baris 4: deadline / tgl masuk -->
      <div class="flex items-center justify-between border-t border-gray-100 pt-2">
        <p class="text-xs text-gray-400">
          <?php if ($o['tgl_deadline']): ?>
            Deadline: <span class="font-medium text-gray-600"><?= date('d M Y', strtotime($o['tgl_deadline'])) ?></span>
          <?php else: ?>
            Masuk: <span class="font-medium text-gray-600"><?= date('d M Y', strtotime($o['tgl_masuk'])) ?></span>
          <?php endif; ?>
        </p>
      </div>

    </a>
    <?php endforeach; ?>
</div>

<?php endif; ?>
</div>

<!-- Modal Konfirmasi Hapus -->
<div id="vw-modal-hapus" class="vw-modal-overlay">
    <div class="vw-modal-box">
        <div style="width:48px;height:48px;background:#fef2f2;border-radius:50%;
                    display:flex;align-items:center;justify-content:center;margin:0 auto 16px;">
            <svg style="width:24px;height:24px;flex-shrink:0;color:#dc2626;"
                 fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94
                       a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/>
            </svg>
        </div>
        <p style="text-align:center;font-size:15px;font-weight:700;color:#1e293b;margin:0 0 6px;">
            Hapus Reseller?
        </p>
        <p style="text-align:center;font-size:13px;color:#64748b;margin:0 0 4px;line-height:1.5;">
            Reseller <strong id="vw-nama-hapus"></strong> akan dihapus.
        </p>
        <p id="vw-info-order"
           style="text-align:center;font-size:12.5px;color:#94a3b8;margin:0 0 20px;line-height:1.5;"></p>

        <div style="display:flex;gap:10px;flex-wrap:wrap;">
            <button type="button" class="vw-modal-btn-batal" onclick="vwTutupModal()">Batal</button>
            <form id="vw-form-hapus" method="POST" action="<?= BASE_URL ?>/api/reseller"
                  style="flex:1;min-width:120px;">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" id="vw-id-hapus">
                <button type="submit" class="vw-modal-btn-hapus">Ya, Hapus</button>
            </form>
        </div>
    </div>
</div>

<?php
$content = ob_get_clean();

$extraScript = '<script>
function vwBukaModal(id, nama, totalOrder) {
    document.getElementById("vw-nama-hapus").textContent = nama;
    document.getElementById("vw-id-hapus").value = id;
    document.getElementById("vw-info-order").textContent = totalOrder > 0
        ? "Reseller ini memiliki " + totalOrder + " order. Order yang sudah selesai/lunas tidak ikut terhapus, tapi data reseller-nya akan dilepas."
        : "Reseller ini belum memiliki order.";
    document.getElementById("vw-modal-hapus").style.display = "flex";
    document.body.style.overflow = "hidden";
}
function vwTutupModal() {
    document.getElementById("vw-modal-hapus").style.display = "none";
    document.body.style.overflow = "";
}
document.getElementById("vw-modal-hapus").addEventListener("click", function(e) {
    if (e.target === this) vwTutupModal();
});
document.addEventListener("keydown", function(e) {
    if (e.key === "Escape") vwTutupModal();
});
</script>';

require_once __DIR__ . '/../../includes/header.php';
echo $content;
require_once __DIR__ . '/../../includes/footer.php';
?>