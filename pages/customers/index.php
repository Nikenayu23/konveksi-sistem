<?php
// pages/customers/index.php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
requireLogin();
requireAdmin();

$pdo = getDB();

// ── Pencarian & pagination ──
$search = trim($_GET['q'] ?? '');
$page   = max(1, (int)($_GET['page'] ?? 1));
$limit  = 15;
$offset = ($page - 1) * $limit;

$where  = $search ? "WHERE nama LIKE ? OR telepon LIKE ? OR alamat LIKE ?" : "";
$params = $search ? ["%$search%", "%$search%", "%$search%"] : [];

$total = $pdo->prepare("SELECT COUNT(*) FROM customers $where");
$total->execute($params);
$totalRows  = (int)$total->fetchColumn();
$totalPages = max(1, ceil($totalRows / $limit));

$stmt = $pdo->prepare("
    SELECT c.*,
           COUNT(o.id)                    AS total_order,
           COALESCE(SUM(o.total_harga),0) AS total_nilai
    FROM customers c
    LEFT JOIN orders o ON o.customer_id = c.id AND o.status != 'batal'
    $where
    GROUP BY c.id
    ORDER BY c.nama ASC
    LIMIT $limit OFFSET $offset
");
$stmt->execute($params);
$customers = $stmt->fetchAll();

$pageTitle      = 'Data Pelanggan';
$pageBreadcrumb = 'Manajemen Pelanggan';
ob_start();
?>

<style>
/* ── Header ── */
.cust-header {
  display: flex; align-items: flex-start; justify-content: space-between;
  gap: 12px; margin-bottom: 1.25rem;
}
.cust-header h2 { font-size: 15px; font-weight: 700; color: #1e293b; margin: 0 0 2px; line-height: 1.3; }
.cust-header p  { font-size: 12.5px; color: #94a3b8; margin: 0; }

.btn-tambah {
  display: inline-flex; align-items: center; gap: 6px;
  background: #1d4ed8; color: #fff; font-size: 13px; font-weight: 600;
  padding: 0 16px; height: 38px; border-radius: 10px;
  text-decoration: none; white-space: nowrap; transition: background 0.18s; flex-shrink: 0;
}
.btn-tambah:hover { background: #1e40af; }
.btn-tambah svg   { width: 15px; height: 15px; }

/* ── Search ── */
.search-bar {
  background: #fff; border: 1px solid #e8edf4; border-radius: 14px;
  padding: 12px 14px; margin-bottom: 1rem; display: flex; gap: 8px;
}
.search-bar input {
  flex: 1; font-size: 13.5px; border: 1px solid #e2e8f0; border-radius: 8px;
  padding: 8px 12px; outline: none; color: #1e293b; font-family: inherit;
  transition: border-color 0.15s, box-shadow 0.15s; min-width: 0;
}
.search-bar input:focus { border-color: #3b82f6; box-shadow: 0 0 0 3px rgba(59,130,246,0.12); }
.btn-cari {
  background: #1d4ed8; color: #fff; border: none; border-radius: 8px;
  padding: 0 16px; font-size: 13px; font-weight: 600; cursor: pointer;
  font-family: inherit; transition: background 0.15s; white-space: nowrap;
}
.btn-cari:hover { background: #1e40af; }
.btn-reset {
  background: #f8fafc; color: #64748b; border: 1px solid #e2e8f0; border-radius: 8px;
  padding: 0 14px; font-size: 13px; font-weight: 600; cursor: pointer; font-family: inherit;
  text-decoration: none; display: inline-flex; align-items: center;
  transition: background 0.15s; white-space: nowrap;
}
.btn-reset:hover { background: #f1f5f9; }

/* ── DESKTOP Table ── */
.table-wrap { background: #fff; border: 1px solid #e8edf4; border-radius: 14px; overflow: hidden; }

.cust-table { width: 100%; border-collapse: collapse; font-size: 13.5px; }

.cust-table thead tr { background: #f8fafc; border-bottom: 1px solid #e8edf4; }

/* Semua th dan td: rata tengah, konten vertikal center */
.cust-table th,
.cust-table td {
  padding: 12px 14px;
  text-align: center;
  vertical-align: middle;
}

.cust-table th {
  padding-top: 11px; padding-bottom: 11px;
  font-size: 11px; font-weight: 700; letter-spacing: 0.06em;
  text-transform: uppercase; color: #94a3b8; white-space: nowrap;
}

.cust-table tbody tr { border-bottom: 1px solid #f1f5f9; transition: background 0.12s; }
.cust-table tbody tr:last-child { border-bottom: none; }
.cust-table tbody tr:hover { background: #f8fafc; }
.cust-table td { color: #374151; }

/* Nama: flex dengan justify-content center agar avatar+teks ikut center di dalam td */
.cell-nama {
  display: flex;
  align-items: center;
  justify-content: center;   /* ← kunci rata tengah */
  gap: 10px;
}

.avatar {
  width: 32px; height: 32px; border-radius: 50%;
  background: #dbeafe; color: #1d4ed8;
  font-size: 12px; font-weight: 700;
  display: flex; align-items: center; justify-content: center; flex-shrink: 0;
}
.nama-text { font-weight: 600; color: #1e293b; white-space: nowrap; }

/* Alamat: tetap center seperti kolom lain, teks di-truncate satu baris */
.td-alamat { max-width: 160px; }
.td-alamat span {
  display: block;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
  color: #64748b;
  font-size: 13px;
}

.badge-order {
  display: inline-flex; align-items: center;
  background: #eff6ff; color: #1d4ed8;
  font-size: 11px; font-weight: 700; padding: 3px 10px; border-radius: 999px;
}

.action-btns { display: inline-flex; align-items: center; gap: 2px; }
.action-btns a,
.action-btns button {
  display: flex; align-items: center; justify-content: center;
  width: 30px; height: 30px; border-radius: 7px; border: none;
  background: transparent; cursor: pointer; color: #94a3b8;
  transition: color 0.15s, background 0.15s;
}
.action-btns a:hover { text-decoration: none; }
.action-btns .btn-view:hover { color: #2563eb; background: #eff6ff; }
.action-btns .btn-edit:hover { color: #d97706; background: #fffbeb; }
.action-btns .btn-del:hover  { color: #dc2626; background: #fef2f2; }
.action-btns svg { width: 15px; height: 15px; }

/* ── MOBILE Card ── */
.card-list { display: none; }
.cust-card { background: #fff; border: 1px solid #e8edf4; border-radius: 14px; padding: 14px 16px; margin-bottom: 10px; }
.cust-card-top { display: flex; align-items: center; gap: 12px; margin-bottom: 10px; }
.avatar-lg {
  width: 42px; height: 42px; border-radius: 50%;
  background: #dbeafe; color: #1d4ed8;
  font-size: 15px; font-weight: 700;
  display: flex; align-items: center; justify-content: center; flex-shrink: 0;
}
.card-nama  { font-size: 14.5px; font-weight: 700; color: #1e293b; line-height: 1.25; }
.card-telp  { font-size: 12.5px; color: #64748b; margin-top: 2px; }
.card-status-badge { margin-left: auto; flex-shrink: 0; }

.cust-card-stats { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; margin-bottom: 12px; }
.stat-box  { background: #f8fafc; border-radius: 9px; padding: 8px 10px; }
.stat-label { font-size: 10.5px; color: #94a3b8; font-weight: 600; text-transform: uppercase; letter-spacing: 0.04em; margin-bottom: 3px; }
.stat-value { font-size: 13px; font-weight: 700; color: #1e293b; }
.stat-value.blue { color: #1d4ed8; }

.cust-card-alamat { font-size: 12.5px; color: #64748b; margin-bottom: 12px; line-height: 1.5; display: flex; align-items: flex-start; gap: 6px; }
.cust-card-alamat svg { width: 13px; height: 13px; flex-shrink: 0; margin-top: 1px; color: #94a3b8; }

.cust-card-footer { display: flex; align-items: center; justify-content: flex-end; gap: 12px; padding-top: 10px; border-top: 1px solid #f1f5f9; }
.cust-card-footer a,
.cust-card-footer button { font-size: 13px; font-weight: 600; background: none; border: none; cursor: pointer; font-family: inherit; text-decoration: none; transition: opacity 0.15s; }
.cust-card-footer a:hover, .cust-card-footer button:hover { opacity: 0.7; }
.link-detail { color: #2563eb; }
.link-edit   { color: #d97706; }
.link-hapus  { color: #dc2626; }

/* ── Empty ── */
.empty-state { text-align: center; padding: 4rem 1rem; color: #94a3b8; }
.empty-state svg  { width: 48px; height: 48px; margin: 0 auto 12px; display: block; color: #cbd5e1; }
.empty-state p    { font-size: 14px; font-weight: 600; color: #64748b; margin: 0 0 4px; }
.empty-state span { font-size: 13px; }

/* ── Pagination ── */
.pagination { padding: 12px 16px; border-top: 1px solid #f1f5f9; display: flex; align-items: center; justify-content: space-between; gap: 8px; flex-wrap: wrap; }
.page-info  { font-size: 12px; color: #94a3b8; }
.page-nums  { display: flex; gap: 4px; }
.page-nums a {
  width: 30px; height: 30px; display: flex; align-items: center; justify-content: center;
  border-radius: 7px; font-size: 12.5px; font-weight: 600;
  text-decoration: none; color: #475569; transition: background 0.12s, color 0.12s;
}
.page-nums a:hover  { background: #f1f5f9; }
.page-nums a.active { background: #1d4ed8; color: #fff; }

/* ── Responsive ── */
@media (max-width: 767px) {
  .table-wrap { display: none; }
  .card-list { display: flex !important; }
  .cust-header h2 { font-size: 14px; }
  .pagination { justify-content: center; flex-direction: column; align-items: center; gap: 8px; }
}
</style>

<!-- Header -->
<div class="cust-header">
  <div>
    <h2>Data Pelanggan</h2>
    <p>Total <?= $totalRows ?> pelanggan terdaftar</p>
  </div>
  <a href="<?=BASE_URL?>/customers/create" class="btn-tambah">
    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24">
      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"/>
    </svg>
    Tambah Pelanggan
  </a>
</div>

<!-- Search -->
<div class="search-bar">
  <form method="GET" style="display:flex;gap:8px;width:100%;">
    <input type="text" name="q" value="<?=e($search)?>" placeholder="Cari nama, telepon, atau alamat...">
    <button type="submit" class="btn-cari">Cari</button>
    <?php if ($search): ?>
    <a href="<?=BASE_URL?>/customers" class="btn-reset">Reset</a>
    <?php endif; ?>
  </form>
</div>

<?php if (empty($customers)): ?>
<div class="empty-state">
  <svg fill="none" stroke="currentColor" viewBox="0 0 24 24">
    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.4"
      d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/>
  </svg>
  <p>Belum ada pelanggan</p>
  <span>Tambahkan pelanggan pertama kamu</span>
</div>

<?php else: ?>

<!-- ══ DESKTOP: Table ══ -->
<div class="table-wrap">
  <div style="overflow-x:auto;">
    <table class="cust-table">
      <thead>
        <tr>
          <th style="width:52px;">No</th>
          <th>Nama</th>
          <th>Telepon</th>
          <th class="col-alamat">Alamat</th>
          <th>Order</th>
          <th class="col-nilai">Total Nilai</th>
          <th>Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($customers as $i => $c): ?>
        <tr>

          <!-- No -->
          <td style="color:#94a3b8;font-size:12px;"><?= $offset + $i + 1 ?></td>

          <!-- Nama: flex center -->
          <td>
            <div class="cell-nama">
              <div class="avatar"><?= strtoupper(substr($c['nama'], 0, 1)) ?></div>
              <span class="nama-text"><?=e($c['nama'])?></span>
            </div>
          </td>

          <!-- Telepon -->
          <td style="color:#475569;"><?=e($c['telepon'] ?? '-')?></td>

          <!-- Alamat -->
          <td class="td-alamat col-alamat">
            <span title="<?=e($c['alamat'] ?? '')?>">
              <?=e($c['alamat'] ?? '-')?>
            </span>
          </td>

          <!-- Order -->
          <td><span class="badge-order"><?= $c['total_order'] ?></span></td>

          <!-- Total Nilai -->
          <td class="col-nilai" style="font-weight:600;color:#1e293b;">
            <?= rupiah((float)$c['total_nilai']) ?>
          </td>

          <!-- Aksi -->
          <td>
            <div class="action-btns">
              <a href="<?=BASE_URL?>/customers/view?id=<?=$c['id']?>" class="btn-view" title="Detail">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                </svg>
              </a>
              <a href="<?=BASE_URL?>/customers/edit?id=<?=$c['id']?>" class="btn-edit" title="Edit">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                </svg>
              </a>
              <button onclick="hapusCustomer(<?=$c['id']?>, '<?=e($c['nama'])?>')" class="btn-del" title="Hapus">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                </svg>
              </button>
            </div>
          </td>

        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <?php if ($totalPages > 1): ?>
  <div class="pagination">
    <span class="page-info">Menampilkan <?= $offset + 1 ?>–<?= min($offset + $limit, $totalRows) ?> dari <?= $totalRows ?> pelanggan</span>
    <div class="page-nums">
      <?php for ($p = 1; $p <= $totalPages; $p++): ?>
      <a href="?page=<?=$p?>&q=<?=urlencode($search)?>" class="<?= $p === $page ? 'active' : '' ?>"><?= $p ?></a>
      <?php endfor; ?>
    </div>
  </div>
  <?php endif; ?>
</div>

<!-- ══ MOBILE: Card List ══ -->
<!-- ══ MOBILE: Card List ══ -->
<div class="card-list" style="display:none;padding:4px 0;gap:10px;flex-direction:column;">
  <?php foreach ($customers as $i => $c): ?>
  <a href="<?=BASE_URL?>/customers/view?id=<?=$c['id']?>" 
     class="customer-card"
     style="display:block;text-decoration:none;color:inherit;
            background:#fff;border:1px solid #e8edf4;border-radius:16px;
            padding:16px;transition:all 0.15s;user-select:none;">

    <!-- Baris atas: Avatar + Nama + Badge -->
    <div style="display:flex;align-items:center;gap:12px;margin-bottom:12px;">
      <div class="avatar-lg"><?= strtoupper(substr($c['nama'], 0, 1)) ?></div>
      <div style="min-width:0;flex:1;">
        <div style="font-size:14.5px;font-weight:700;color:#1e293b;line-height:1.3;">
          <?=e($c['nama'])?>
        </div>
        <div style="font-size:12.5px;color:#64748b;margin-top:2px;">
          <?=e($c['telepon'] ?? '-')?>
        </div>
      </div>
      <span class="badge-order" style="flex-shrink:0;"><?= $c['total_order'] ?> order</span>
    </div>

    <!-- Stats: Total Nilai & Jumlah Order -->
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-bottom:<?= !empty($c['alamat']) ? '10px' : '12px' ?>;">
      <div style="background:#f8fafc;border-radius:10px;padding:10px 12px;">
        <div style="font-size:10px;color:#94a3b8;font-weight:600;text-transform:uppercase;letter-spacing:0.04em;margin-bottom:4px;">Total Nilai</div>
        <div style="font-size:13px;font-weight:700;color:#1d4ed8;"><?= rupiah((float)$c['total_nilai']) ?></div>
      </div>
      <div style="background:#f8fafc;border-radius:10px;padding:10px 12px;">
        <div style="font-size:10px;color:#94a3b8;font-weight:600;text-transform:uppercase;letter-spacing:0.04em;margin-bottom:4px;">Jumlah Order</div>
        <div style="font-size:13px;font-weight:700;color:#1e293b;"><?= $c['total_order'] ?> order</div>
      </div>
    </div>

    <!-- Alamat -->
    <?php if (!empty($c['alamat'])): ?>
    <div style="display:flex;align-items:flex-start;gap:6px;font-size:12.5px;color:#64748b;margin-bottom:12px;line-height:1.5;">
      <svg style="width:13px;height:13px;flex-shrink:0;margin-top:2px;color:#94a3b8;" fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
          d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/>
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/>
      </svg>
      <span><?=e($c['alamat'])?></span>
    </div>
    <?php endif; ?>

    <!-- Footer: hanya tombol Hapus -->
    <div style="display:flex;align-items:center;justify-content:flex-end;padding-top:10px;border-top:1px solid #f1f5f9;">
      <button onclick="event.preventDefault();hapusCustomer(<?=$c['id']?>, '<?=e($c['nama'])?>')"
              style="font-size:13px;font-weight:600;color:#dc2626;background:none;border:none;
                     cursor:pointer;font-family:inherit;padding:4px 8px;border-radius:6px;
                     transition:background 0.15s;"
              onmouseenter="this.style.background='#fef2f2'"
              onmouseleave="this.style.background='none'">
        Hapus
      </button>
    </div>

  </a>
  <?php endforeach; ?>

  <?php if ($totalPages > 1): ?>
  <div class="pagination" style="background:#fff;border:1px solid #e8edf4;border-radius:14px;margin-top:4px;">
    <span class="page-info"><?= $offset + 1 ?>–<?= min($offset + $limit, $totalRows) ?> dari <?= $totalRows ?> pelanggan</span>
    <div class="page-nums">
      <?php for ($p = 1; $p <= $totalPages; $p++): ?>
      <a href="?page=<?=$p?>&q=<?=urlencode($search)?>" class="<?= $p === $page ? 'active' : '' ?>"><?= $p ?></a>
      <?php endfor; ?>
    </div>
  </div>
  <?php endif; ?>
</div>

<?php endif; ?>

<!-- Modal Hapus -->
<div id="modal-hapus"
     style="display:none;position:fixed;inset:0;z-index:50;align-items:center;justify-content:center;background:rgba(0,0,0,0.45);backdrop-filter:blur(2px);">
  <div style="background:#fff;border-radius:18px;padding:24px;max-width:340px;width:calc(100% - 32px);margin:auto;">
    <div style="width:48px;height:48px;background:#fef2f2;border-radius:50%;display:flex;align-items:center;justify-content:center;margin:0 auto 16px;">
      <svg style="width:24px;height:24px;color:#dc2626;" fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
          d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/>
      </svg>
    </div>
    <p style="text-align:center;font-size:15px;font-weight:700;color:#1e293b;margin:0 0 6px;">Hapus Pelanggan?</p>
    <p style="text-align:center;font-size:13px;color:#64748b;margin:0 0 20px;line-height:1.5;">
      Pelanggan <strong id="nama-hapus"></strong> akan dihapus beserta seluruh riwayat order-nya.
    </p>
    <div style="display:flex;gap:10px;">
      <button onclick="tutupModal()"
              style="flex:1;padding:10px;border:1.5px solid #e2e8f0;border-radius:10px;font-size:13.5px;font-weight:600;color:#475569;background:#fff;cursor:pointer;font-family:inherit;">
        Batal
      </button>
      <form id="form-hapus" method="POST" action="<?=BASE_URL?>/api/customer" style="flex:1;">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="delete">
        <input type="hidden" name="id" id="id-hapus">
        <button type="submit"
                style="width:100%;padding:10px;background:#dc2626;color:#fff;border:none;border-radius:10px;font-size:13.5px;font-weight:600;cursor:pointer;font-family:inherit;">
          Ya, Hapus
        </button>
      </form>
    </div>
  </div>
</div>

<?php
$content = ob_get_clean();

$extraScript  = '<script>' . "\n";

// Toggle kolom tabel desktop
$extraScript .= '(function () {' . "\n";
$extraScript .= '  function toggleCols() {' . "\n";
$extraScript .= '    var show = window.innerWidth >= 1024;' . "\n";
$extraScript .= '    document.querySelectorAll(".col-alamat,.col-nilai").forEach(function(el){' . "\n";
$extraScript .= '      el.style.display = show ? "table-cell" : "none";' . "\n";
$extraScript .= '    });' . "\n";
$extraScript .= '  }' . "\n";
$extraScript .= '  toggleCols();' . "\n";
$extraScript .= '  window.addEventListener("resize", toggleCols);' . "\n";
$extraScript .= '})();' . "\n";

// Modal hapus
$extraScript .= 'function hapusCustomer(id, nama) {' . "\n";
$extraScript .= '  document.getElementById("nama-hapus").textContent = nama;' . "\n";
$extraScript .= '  document.getElementById("id-hapus").value = id;' . "\n";
$extraScript .= '  document.getElementById("modal-hapus").style.display = "flex";' . "\n";
$extraScript .= '}' . "\n";
$extraScript .= 'function tutupModal() {' . "\n";
$extraScript .= '  document.getElementById("modal-hapus").style.display = "none";' . "\n";
$extraScript .= '}' . "\n";
$extraScript .= 'document.getElementById("modal-hapus").addEventListener("click", function(e) {' . "\n";
$extraScript .= '  if (e.target === this) tutupModal();' . "\n";
$extraScript .= '});' . "\n";

// Touch effect untuk customer cards (iOS & Android)
$extraScript .= 'document.querySelectorAll(".customer-card").forEach(function(card) {' . "\n";
$extraScript .= '  card.addEventListener("touchstart", function() {' . "\n";
$extraScript .= '    this.style.transform = "scale(0.98)";' . "\n";
$extraScript .= '    this.style.backgroundColor = "#eff6ff";' . "\n";
$extraScript .= '    this.style.borderColor = "#93c5fd";' . "\n";
$extraScript .= '  }, { passive: true });' . "\n";
$extraScript .= '  card.addEventListener("touchend", function() {' . "\n";
$extraScript .= '    this.style.transform = "";' . "\n";
$extraScript .= '    this.style.backgroundColor = "";' . "\n";
$extraScript .= '    this.style.borderColor = "";' . "\n";
$extraScript .= '  }, { passive: true });' . "\n";
$extraScript .= '  card.addEventListener("touchcancel", function() {' . "\n";
$extraScript .= '    this.style.transform = "";' . "\n";
$extraScript .= '    this.style.backgroundColor = "";' . "\n";
$extraScript .= '    this.style.borderColor = "";' . "\n";
$extraScript .= '  }, { passive: true });' . "\n";
$extraScript .= '});' . "\n";

$extraScript .= '</script>' . "\n";

require_once __DIR__ . '/../../includes/header.php';
echo $content;
require_once __DIR__ . '/../../includes/footer.php';