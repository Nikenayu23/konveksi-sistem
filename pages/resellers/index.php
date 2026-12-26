<?php
// pages/resellers/index.php — Daftar Reseller (card grid)
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
requireLogin();
requireAdmin();

$pdo = getDB();

// ── Pencarian & Pagination ──
$search = trim($_GET['q'] ?? '');
$page   = max(1, (int)($_GET['page'] ?? 1));
$limit  = 12;
$offset = ($page - 1) * $limit;

$where  = $search
    ? "WHERE r.nama LIKE ? OR r.telepon LIKE ?"
    : "";
$params = $search ? ["%$search%", "%$search%"] : [];

// Hitung total
$stmtTotal = $pdo->prepare("SELECT COUNT(*) FROM resellers r $where");
$stmtTotal->execute($params);
$totalRows  = (int)$stmtTotal->fetchColumn();
$totalPages = max(1, ceil($totalRows / $limit));

// Ambil data reseller + statistik order
$stmt = $pdo->prepare("
    SELECT
        r.id,
        r.nama,
        r.telepon,
        r.pic_nama,
        r.catatan,
        r.created_at,
        r.updated_at,
        COUNT(DISTINCT o.id) AS total_order,
        COALESCE(SUM(o.total_harga), 0) AS total_nilai,
        COALESCE(SUM(
            CASE 
                WHEN o.harga_reseller IS NOT NULL 
                THEN (o.harga_reseller - o.harga_jual) * o.qty
                ELSE 0
            END
        ), 0) AS total_profit_reseller
    FROM resellers r
    LEFT JOIN orders o ON o.reseller_id = r.id AND o.status != 'batal'
    $where
    GROUP BY r.id, r.nama, r.telepon, r.pic_nama, r.catatan, r.created_at, r.updated_at
    ORDER BY r.nama ASC
    LIMIT $limit OFFSET $offset
");
$stmt->execute($params);
$resellers = $stmt->fetchAll(PDO::FETCH_ASSOC);

$pageTitle      = 'Data Reseller';
$pageBreadcrumb = 'Manajemen Reseller';
ob_start();
?>

<style>
/* ── Reset & Base ── */
*, *::before, *::after { box-sizing: border-box; }

/* ── Header ── */
.res-header {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 12px;
  margin-bottom: 1.25rem;
  flex-wrap: wrap;
}
.res-header-text h2 {
  font-size: clamp(14px, 3.5vw, 16px);
  font-weight: 700;
  color: #1e293b;
  margin: 0 0 2px;
}
.res-header-text p {
  font-size: clamp(11px, 2.5vw, 13px);
  color: #94a3b8;
  margin: 0;
}
.btn-tambah {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  background: #1d4ed8;
  color: #fff;
  font-size: clamp(12px, 3vw, 13px);
  font-weight: 600;
  padding: 0 14px;
  height: 38px;
  border-radius: 10px;
  border: none;
  cursor: pointer;
  font-family: inherit;
  white-space: nowrap;
  transition: background 0.18s;
  flex-shrink: 0;
  text-decoration: none;
}
.btn-tambah:hover { background: #1e40af; }
.btn-tambah svg { width: 15px; height: 15px; flex-shrink: 0; }

/* ── Search ── */
.search-bar {
  background: #fff;
  border: 1px solid #e8edf4;
  border-radius: 14px;
  padding: 10px 12px;
  margin-bottom: 1rem;
}
.search-form {
  display: flex;
  gap: 8px;
  width: 100%;
  flex-wrap: wrap;
}
.search-input-wrap {
  flex: 1;
  min-width: 160px;
}
.search-bar input {
  width: 100%;
  font-size: clamp(12px, 3vw, 13.5px);
  border: 1px solid #e2e8f0;
  border-radius: 8px;
  padding: 9px 12px;
  outline: none;
  color: #1e293b;
  font-family: inherit;
  transition: border-color 0.15s, box-shadow 0.15s;
}
.search-bar input:focus {
  border-color: #3b82f6;
  box-shadow: 0 0 0 3px rgba(59,130,246,0.12);
}
.search-actions {
  display: flex;
  gap: 6px;
  flex-shrink: 0;
}
.btn-cari {
  background: #1d4ed8;
  color: #fff;
  border: none;
  border-radius: 8px;
  padding: 0 14px;
  font-size: clamp(12px, 3vw, 13px);
  font-weight: 600;
  cursor: pointer;
  font-family: inherit;
  transition: background 0.15s;
  white-space: nowrap;
  height: 38px;
}
.btn-cari:hover { background: #1e40af; }
.btn-reset {
  background: #f8fafc;
  color: #64748b;
  border: 1px solid #e2e8f0;
  border-radius: 8px;
  padding: 0 12px;
  font-size: clamp(12px, 3vw, 13px);
  font-weight: 600;
  cursor: pointer;
  font-family: inherit;
  text-decoration: none;
  display: inline-flex;
  align-items: center;
  transition: background 0.15s;
  white-space: nowrap;
  height: 38px;
}
.btn-reset:hover { background: #f1f5f9; }

/* ── Card Grid ── */
.res-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(min(100%, 280px), 1fr));
  gap: 14px;
  margin-bottom: 1rem;
}
.res-card {
  background: #fff;
  border: 1px solid #e8edf4;
  border-radius: 16px;
  padding: 16px;
  display: flex;
  flex-direction: column;
  gap: 12px;
  cursor: pointer;
  transition: box-shadow 0.18s, border-color 0.18s, transform 0.15s;
  text-decoration: none;
  color: inherit;
  -webkit-tap-highlight-color: transparent;
}
.res-card:hover {
  box-shadow: 0 4px 20px rgba(29,78,216,0.10);
  border-color: #93c5fd;
  transform: translateY(-2px);
}
.res-card:active { transform: translateY(0); }

/* Top: avatar + nama + PIC */
.res-card-top {
  display: flex;
  align-items: center;
  gap: 10px;
}
.res-avatar {
  width: 42px;
  height: 42px;
  border-radius: 50%;
  background: linear-gradient(135deg, #dbeafe, #bfdbfe);
  color: #1d4ed8;
  font-size: 15px;
  font-weight: 800;
  display: flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
}
.res-info { min-width: 0; flex: 1; }
.res-nama {
  font-size: clamp(13px, 3.5vw, 14px);
  font-weight: 700;
  color: #1e293b;
  line-height: 1.3;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}
.res-telp {
  font-size: clamp(11px, 2.5vw, 12px);
  color: #64748b;
  margin-top: 2px;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}
.res-telp a {
  color: #16a34a;
  text-decoration: none;
  display: inline-flex;
  align-items: center;
  gap: 3px;
}
.res-telp a svg { width: 11px; height: 11px; flex-shrink: 0; }
.res-pic-badge {
  flex-shrink: 0;
  background: #f0fdf4;
  color: #16a34a;
  font-size: clamp(9px, 2vw, 10.5px);
  font-weight: 700;
  padding: 3px 8px;
  border-radius: 999px;
  white-space: nowrap;
  max-width: 90px;
  overflow: hidden;
  text-overflow: ellipsis;
}

/* Stats */
.res-stats {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 8px;
}
.res-stat-box {
  background: #f8fafc;
  border-radius: 10px;
  padding: 9px 10px;
}
.res-stat-label {
  font-size: clamp(9px, 2vw, 10px);
  color: #94a3b8;
  font-weight: 600;
  text-transform: uppercase;
  letter-spacing: 0.04em;
  margin-bottom: 3px;
}
.res-stat-value {
  font-size: clamp(12px, 3vw, 13px);
  font-weight: 700;
  color: #1e293b;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}
.res-stat-value.blue  { color: #1d4ed8; }
.res-stat-value.green { color: #16a34a; }
.res-stat-value.red   { color: #dc2626; }

/* Footer aksi */
.res-card-footer {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding-top: 10px;
  border-top: 1px solid #f1f5f9;
  gap: 8px;
}
.link-detail {
  font-size: clamp(11px, 2.5vw, 12.5px);
  font-weight: 600;
  color: #2563eb;
  display: inline-flex;
  align-items: center;
  gap: 4px;
  text-decoration: none;
  white-space: nowrap;
}
.link-detail:hover { text-decoration: underline; }
.link-detail svg { width: 13px; height: 13px; }
.res-card-actions { display: flex; gap: 4px; flex-shrink: 0; }
.res-card-actions button,
.res-card-actions a {
  width: 32px;
  height: 32px;
  border-radius: 8px;
  border: none;
  background: transparent;
  cursor: pointer;
  color: #94a3b8;
  display: flex;
  align-items: center;
  justify-content: center;
  text-decoration: none;
  transition: color 0.15s, background 0.15s;
  -webkit-tap-highlight-color: transparent;
}
.res-card-actions .btn-edit:hover,
.res-card-actions .btn-edit:focus { color: #d97706; background: #fffbeb; }
.res-card-actions .btn-del:hover,
.res-card-actions .btn-del:focus  { color: #dc2626; background: #fef2f2; }
.res-card-actions svg { width: 15px; height: 15px; }

/* Empty */
.empty-state { text-align: center; padding: 4rem 1rem; }
.empty-state svg { width: 52px; height: 52px; margin: 0 auto 14px; display: block; color: #cbd5e1; }
.empty-state p   { font-size: 14px; font-weight: 600; color: #64748b; margin: 0 0 4px; }
.empty-state span { font-size: 13px; color: #94a3b8; }

/* Pagination */
.pagination {
  background: #fff;
  border: 1px solid #e8edf4;
  border-radius: 14px;
  padding: 10px 14px;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
  flex-wrap: wrap;
}
.page-info {
  font-size: clamp(11px, 2.5vw, 12px);
  color: #94a3b8;
}
.page-nums { display: flex; gap: 4px; flex-wrap: wrap; }
.page-nums a {
  width: 32px;
  height: 32px;
  display: flex;
  align-items: center;
  justify-content: center;
  border-radius: 7px;
  font-size: clamp(11px, 2.5vw, 12.5px);
  font-weight: 600;
  text-decoration: none;
  color: #475569;
  transition: background 0.12s, color 0.12s;
}
.page-nums a:hover  { background: #f1f5f9; }
.page-nums a.active { background: #1d4ed8; color: #fff; }

/* ── Modal ── */
.modal-overlay {
  display: none;
  position: fixed;
  inset: 0;
  z-index: 50;
  align-items: center;
  justify-content: center;
  background: rgba(0,0,0,0.45);
  backdrop-filter: blur(2px);
  padding: 16px;
}
.modal-box {
  background: #fff;
  border-radius: 18px;
  padding: 24px;
  max-width: 380px;
  width: 100%;
  margin: auto;
  max-height: calc(100vh - 32px);
  overflow-y: auto;
}
.modal-box h3 { font-size: 16px; font-weight: 700; color: #1e293b; margin: 0 0 18px; }
.form-group { margin-bottom: 14px; }
.form-group label {
  display: block;
  font-size: 12.5px;
  font-weight: 600;
  color: #374151;
  margin-bottom: 5px;
}
.form-group label .req { color: #dc2626; }
.form-control {
  width: 100%;
  border: 1.5px solid #e2e8f0;
  border-radius: 9px;
  padding: 9px 12px;
  font-size: clamp(13px, 3.5vw, 13.5px);
  color: #1e293b;
  font-family: inherit;
  outline: none;
  transition: border-color 0.15s, box-shadow 0.15s;
}
.form-control:focus {
  border-color: #3b82f6;
  box-shadow: 0 0 0 3px rgba(59,130,246,0.12);
}
.form-hint { font-size: 11.5px; color: #94a3b8; margin-top: 4px; }
.modal-footer { display: flex; gap: 10px; margin-top: 20px; }
.btn-batal {
  flex: 1;
  padding: 11px;
  border: 1.5px solid #e2e8f0;
  border-radius: 10px;
  font-size: clamp(13px, 3.5vw, 13.5px);
  font-weight: 600;
  color: #475569;
  background: #fff;
  cursor: pointer;
  font-family: inherit;
}
.btn-simpan {
  flex: 1;
  padding: 11px;
  background: #1d4ed8;
  color: #fff;
  border: none;
  border-radius: 10px;
  font-size: clamp(13px, 3.5vw, 13.5px);
  font-weight: 600;
  cursor: pointer;
  font-family: inherit;
  transition: background 0.15s;
}
.btn-simpan:hover { background: #1e40af; }
.btn-hapus-confirm {
  flex: 1;
  padding: 11px;
  background: #dc2626;
  color: #fff;
  border: none;
  border-radius: 10px;
  font-size: clamp(13px, 3.5vw, 13.5px);
  font-weight: 600;
  cursor: pointer;
  font-family: inherit;
  width: 100%;
}

/* ── Responsive Breakpoints ── */

/* Tablet (641px – 1023px): 2 kolom */
@media (min-width: 641px) and (max-width: 1023px) {
  .res-grid {
    grid-template-columns: repeat(2, 1fr);
  }
}

/* Desktop (1024px+): 3 kolom atau lebih via auto-fill */
@media (min-width: 1024px) {
  .res-grid {
    grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
  }
}

/* Mobile (≤ 640px) */
@media (max-width: 640px) {
  .res-grid {
    grid-template-columns: 1fr;
  }

  .res-header {
    flex-direction: column;
    align-items: stretch;
  }
  .btn-tambah {
    width: 100%;
    justify-content: center;
    height: 42px;
    font-size: 14px;
  }

  .search-form {
    flex-direction: column;
  }
  .search-actions {
    width: 100%;
  }
  .btn-cari {
    flex: 1;
    height: 42px;
    font-size: 14px;
  }
  .btn-reset {
    height: 42px;
    font-size: 14px;
    justify-content: center;
    flex: 1;
  }

  .pagination {
    flex-direction: column;
    align-items: center;
    text-align: center;
  }
  .page-nums {
    justify-content: center;
  }

  .res-card { padding: 14px; }

  .modal-box { padding: 20px; }
  .modal-footer { flex-direction: column; }
  .btn-batal, .btn-simpan, .btn-hapus-confirm { width: 100%; }
}

/* Extra small (≤ 360px) */
@media (max-width: 360px) {
  .res-card-top { gap: 8px; }
  .res-avatar { width: 36px; height: 36px; font-size: 13px; }
  .res-pic-badge { display: none; }
  .res-stats { grid-template-columns: 1fr; }
  .res-stat-box[style*="grid-column"] { grid-column: 1; }
}
</style>

<!-- Header -->
<div class="res-header">
  <div class="res-header-text">
    <h2>Data Reseller</h2>
    <p>Total <?= $totalRows ?> reseller terdaftar</p>
  </div>
  <a href="<?=BASE_URL?>/resellers/create" class="btn-tambah">
    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24">
      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"/>
    </svg>
    Tambah Reseller
  </a>
</div>

<!-- Search -->
<div class="search-bar">
  <form method="GET" class="search-form">
    <div class="search-input-wrap">
      <input type="text" name="q" value="<?=e($search)?>" placeholder="Cari nama atau nomor HP reseller...">
    </div>
    <div class="search-actions">
      <button type="submit" class="btn-cari">Cari</button>
      <?php if ($search): ?>
      <a href="<?=BASE_URL?>/resellers" class="btn-reset">Reset</a>
      <?php endif; ?>
    </div>
  </form>
</div>

<?php if (empty($resellers)): ?>
<!-- Empty State -->
<div class="empty-state">
  <svg fill="none" stroke="currentColor" viewBox="0 0 24 24">
    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.4"
      d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"/>
  </svg>
  <p><?= $search ? 'Reseller tidak ditemukan' : 'Belum ada reseller' ?></p>
  <span><?= $search ? "Coba kata kunci lain" : "Tambahkan reseller pertama kamu" ?></span>
</div>

<?php else: ?>

<!-- Card Grid -->
<div class="res-grid">
  <?php foreach ($resellers as $r): ?>
  <div class="res-card" onclick="window.location='<?=BASE_URL?>/resellers/view?id=<?=$r['id']?>'">

    <!-- Top -->
    <div class="res-card-top">
      <div class="res-avatar"><?= strtoupper(mb_substr($r['nama'], 0, 1)) ?></div>
      <div class="res-info">
        <div class="res-nama"><?=e($r['nama'])?></div>
        <div class="res-telp">
          <?php if ($r['telepon']): ?>
            <a href="https://wa.me/<?= preg_replace('/\D/', '', $r['telepon']) ?>"
               target="_blank"
               onclick="event.stopPropagation()">
              <svg fill="currentColor" viewBox="0 0 24 24">
                <path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347z"/>
                <path d="M12 0C5.373 0 0 5.373 0 12c0 2.115.553 4.103 1.522 5.836L.057 23.25c-.077.307.214.583.517.498l5.549-1.455A11.944 11.944 0 0012 24c6.627 0 12-5.373 12-12S18.627 0 12 0zm0 21.75a9.734 9.734 0 01-4.964-1.357l-.356-.212-3.694.969.987-3.608-.232-.371A9.722 9.722 0 012.25 12C2.25 6.615 6.615 2.25 12 2.25S21.75 6.615 21.75 12 17.385 21.75 12 21.75z"/>
              </svg>
              <?=e($r['telepon'])?>
            </a>
          <?php else: ?>
            <span style="color:#cbd5e1;">Belum ada nomor</span>
          <?php endif; ?>
        </div>
      </div>
      <?php if ($r['pic_nama']): ?>
      <span class="res-pic-badge"><?=e($r['pic_nama'])?></span>
      <?php endif; ?>
    </div>

    <!-- Stats -->
    <div class="res-stats">
      <div class="res-stat-box">
        <div class="res-stat-label">Total Order</div>
        <div class="res-stat-value blue"><?= $r['total_order'] ?> order</div>
      </div>
      <div class="res-stat-box">
        <div class="res-stat-label">Nilai Order</div>
        <div class="res-stat-value"><?= rupiah((float)$r['total_nilai']) ?></div>
      </div>
      <div class="res-stat-box" style="grid-column:1/-1;">
        <div class="res-stat-label">Profit Reseller</div>
        <?php $profit = (float)$r['total_profit_reseller']; ?>
        <div class="res-stat-value <?= $profit >= 0 ? 'green' : 'red' ?>">
          <?= rupiah($profit) ?>
        </div>
      </div>
    </div>

    <!-- Footer -->
    <div class="res-card-footer">
      <a href="<?=BASE_URL?>/resellers/view?id=<?=$r['id']?>"
         class="link-detail" onclick="event.stopPropagation()">
        Lihat Detail
        <svg fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7"/>
        </svg>
      </a>
      <div class="res-card-actions">
        <a href="<?=BASE_URL?>/resellers/edit?id=<?=$r['id']?>"
           class="btn-edit" title="Edit" onclick="event.stopPropagation()">
          <svg fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
              d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
          </svg>
        </a>
        <button class="btn-del" title="Hapus"
                onclick="event.stopPropagation();bukaModalHapus(<?=$r['id']?>, '<?=e($r['nama'])?>', <?=$r['total_order']?>)">
          <svg fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
              d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
          </svg>
        </button>
      </div>
    </div>

  </div>
  <?php endforeach; ?>
</div>

<?php if ($totalPages > 1): ?>
<div class="pagination">
  <span class="page-info">
    Menampilkan <?= $offset + 1 ?>–<?= min($offset + $limit, $totalRows) ?> dari <?= $totalRows ?> reseller
  </span>
  <div class="page-nums">
    <?php for ($p = 1; $p <= $totalPages; $p++): ?>
    <a href="?page=<?=$p?>&q=<?=urlencode($search)?>"
       class="<?= $p === $page ? 'active' : '' ?>"><?= $p ?></a>
    <?php endfor; ?>
  </div>
</div>
<?php endif; ?>

<?php endif; ?>

<!-- ══════════════════════════════════════
     MODAL: Konfirmasi Hapus
════════════════════════════════════════ -->
<div id="modal-hapus" class="modal-overlay">
  <div class="modal-box" style="max-width:360px;">
    <div style="width:48px;height:48px;background:#fef2f2;border-radius:50%;
                display:flex;align-items:center;justify-content:center;margin:0 auto 16px;">
      <svg style="width:24px;height:24px;color:#dc2626;" fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
          d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/>
      </svg>
    </div>
    <p style="text-align:center;font-size:15px;font-weight:700;color:#1e293b;margin:0 0 6px;">Hapus Reseller?</p>
    <p style="text-align:center;font-size:13px;color:#64748b;margin:0 0 4px;line-height:1.5;">
      Reseller <strong id="nama-hapus"></strong> akan dihapus.
    </p>
    <p id="info-order-hapus"
       style="text-align:center;font-size:12.5px;color:#94a3b8;margin:0 0 20px;line-height:1.5;"></p>

    <div style="display:flex;gap:10px;flex-wrap:wrap;">
      <button class="btn-batal" onclick="tutupModalHapus()">Batal</button>
      <form id="form-hapus" method="POST" action="<?=BASE_URL?>/api/reseller" style="flex:1;min-width:120px;">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="delete">
        <input type="hidden" name="id" id="id-hapus">
        <button type="submit" class="btn-hapus-confirm">Ya, Hapus</button>
      </form>
    </div>
  </div>
</div>

<?php
$content = ob_get_clean();

$extraScript = '<script>
// ── Modal Hapus ──
function bukaModalHapus(id, nama, totalOrder) {
  document.getElementById("nama-hapus").textContent = nama;
  document.getElementById("id-hapus").value = id;
  var info = totalOrder > 0
    ? "Reseller ini memiliki " + totalOrder + " order. Order yang sudah selesai/lunas tidak ikut terhapus, tapi data reseller-nya akan dilepas."
    : "Reseller ini belum memiliki order.";
  document.getElementById("info-order-hapus").textContent = info;
  document.getElementById("modal-hapus").style.display = "flex";
  document.body.style.overflow = "hidden";
}
function tutupModalHapus() {
  document.getElementById("modal-hapus").style.display = "none";
  document.body.style.overflow = "";
}
document.getElementById("modal-hapus").addEventListener("click", function(e) {
  if (e.target === this) tutupModalHapus();
});
// Tutup modal dengan tombol Escape
document.addEventListener("keydown", function(e) {
  if (e.key === "Escape") tutupModalHapus();
});
</script>';

require_once __DIR__ . '/../../includes/header.php';
echo $content;
require_once __DIR__ . '/../../includes/footer.php';
?>