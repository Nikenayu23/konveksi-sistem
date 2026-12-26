<?php
// pages/resellers/edit.php — Edit Reseller
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
requireLogin();
requireAdmin();

$pdo = getDB();
$id  = (int)($_GET['id'] ?? 0);

if (!$id) {
    redirectWithMsg('error', 'ID reseller tidak valid.', BASE_URL . '/resellers');
}

// Ambil data reseller
$stmt = $pdo->prepare("SELECT * FROM resellers WHERE id = ?");
$stmt->execute([$id]);
$reseller = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$reseller) {
    redirectWithMsg('error', 'Reseller tidak ditemukan.', BASE_URL . '/resellers');
}

$pageTitle      = 'Edit Reseller';
$pageBreadcrumb = 'Edit Reseller';
ob_start();
?>

<style>
/* ── Breadcrumb ── */
.edit-breadcrumb {
  display: flex; align-items: center; gap: 6px;
  font-size: 12.5px; color: #94a3b8; margin-bottom: 1.25rem;
}
.edit-breadcrumb a { color: #64748b; text-decoration: none; font-weight: 500; }
.edit-breadcrumb a:hover { color: #1d4ed8; text-decoration: underline; }
.edit-breadcrumb svg { width: 13px; height: 13px; flex-shrink: 0; }

/* ── Layout ── */
.edit-wrapper {
  display: grid;
  grid-template-columns: 1fr 320px;
  gap: 16px;
  align-items: start;
}
@media (max-width: 768px) {
  .edit-wrapper { grid-template-columns: 1fr; }
}

/* ── Card ── */
.edit-card {
  background: #fff; border: 1px solid #e8edf4; border-radius: 16px; padding: 24px;
}
.edit-card-title {
  font-size: 15px; font-weight: 700; color: #1e293b;
  margin: 0 0 20px; padding-bottom: 14px; border-bottom: 1px solid #f1f5f9;
  display: flex; align-items: center; gap: 8px;
}
.edit-card-title svg { width: 18px; height: 18px; color: #1d4ed8; }

/* ── Form ── */
.form-group { margin-bottom: 16px; }
.form-group label {
  display: block; font-size: 12.5px; font-weight: 600; color: #374151; margin-bottom: 5px;
}
.form-group label .req { color: #dc2626; }
.form-control {
  width: 100%; box-sizing: border-box;
  border: 1.5px solid #e2e8f0; border-radius: 9px;
  padding: 9px 12px; font-size: 13.5px; color: #1e293b;
  font-family: inherit; outline: none;
  transition: border-color 0.15s, box-shadow 0.15s;
  background: #fff;
}
.form-control:focus {
  border-color: #3b82f6;
  box-shadow: 0 0 0 3px rgba(59,130,246,0.12);
}
.form-hint { font-size: 11.5px; color: #94a3b8; margin-top: 4px; }

/* ── Tombol aksi ── */
.edit-footer {
  display: flex; gap: 10px; margin-top: 24px;
  padding-top: 20px; border-top: 1px solid #f1f5f9;
}
.btn-simpan {
  display: inline-flex; align-items: center; gap: 6px;
  background: #1d4ed8; color: #fff; border: none; border-radius: 10px;
  padding: 0 20px; height: 40px; font-size: 13.5px; font-weight: 600;
  cursor: pointer; font-family: inherit; transition: background 0.15s;
}
.btn-simpan:hover { background: #1e40af; }
.btn-simpan svg { width: 15px; height: 15px; }
.btn-batal {
  display: inline-flex; align-items: center; gap: 6px;
  background: #fff; color: #475569; border: 1.5px solid #e2e8f0; border-radius: 10px;
  padding: 0 18px; height: 40px; font-size: 13.5px; font-weight: 600;
  cursor: pointer; font-family: inherit; text-decoration: none;
  transition: background 0.15s;
}
.btn-batal:hover { background: #f8fafc; }

/* ── Sidebar info ── */
.info-card {
  background: #f8fafc; border: 1px solid #e8edf4; border-radius: 16px; padding: 20px;
}
.info-card-title {
  font-size: 12px; font-weight: 700; color: #94a3b8; text-transform: uppercase;
  letter-spacing: 0.05em; margin: 0 0 14px;
}
.info-row {
  display: flex; align-items: flex-start; gap: 8px;
  padding: 10px 0; border-bottom: 1px solid #e8edf4;
}
.info-row:last-child { border-bottom: none; padding-bottom: 0; }
.info-label { font-size: 12px; color: #94a3b8; font-weight: 600; flex-shrink: 0; width: 90px; }
.info-value { font-size: 12.5px; color: #1e293b; font-weight: 600; word-break: break-word; }

/* ── Avatar ── */
.edit-avatar-wrap {
  display: flex; align-items: center; gap: 14px; margin-bottom: 20px;
  padding-bottom: 20px; border-bottom: 1px solid #f1f5f9;
}
.edit-avatar {
  width: 56px; height: 56px; border-radius: 50%;
  background: linear-gradient(135deg, #dbeafe, #bfdbfe);
  color: #1d4ed8; font-size: 22px; font-weight: 800;
  display: flex; align-items: center; justify-content: center; flex-shrink: 0;
}
.edit-avatar-info p { margin: 0; font-size: 13px; font-weight: 700; color: #1e293b; }
.edit-avatar-info span { font-size: 12px; color: #94a3b8; }

/* ── Flash message ── */
.flash { border-radius: 10px; padding: 11px 14px; font-size: 13px; font-weight: 600; margin-bottom: 16px; }
.flash-error   { background: #fef2f2; color: #dc2626; border: 1px solid #fecaca; }
.flash-success { background: #f0fdf4; color: #16a34a; border: 1px solid #bbf7d0; }
</style>

<!-- Breadcrumb -->
<!-- Back link -->
<div class="mb-5">
  <a href="<?=BASE_URL?>/resellers/view?id=<?=$reseller['id']?>"
     class="inline-flex items-center gap-1.5 text-sm text-gray-400 hover:text-gray-700 transition">
    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/>
    </svg>
    Kembali
  </a>
</div>

<?php
// Tampilkan flash message jika ada
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);
if ($flash): ?>
<div class="flash flash-<?=e($flash['type'])?>">
  <?=e($flash['message'])?>
</div>
<?php endif; ?>

<div class="edit-wrapper">

  <!-- ── Form Utama ── -->
  <div class="edit-card">
    <div class="edit-card-title">
      <svg fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
          d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5
             m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
      </svg>
      Edit Data Reseller
    </div>

    <!-- Avatar info -->
  

    <form method="POST" action="<?=BASE_URL?>/api/reseller">
      <?= csrfField() ?>
      <input type="hidden" name="action" value="update">
      <input type="hidden" name="id" value="<?=$reseller['id']?>">

      <div class="form-group">
        <label for="nama">Nama Reseller <span class="req">*</span></label>
        <input type="text" id="nama" name="nama" class="form-control"
               value="<?=e($reseller['nama'])?>"
               placeholder="Contoh: Budi Santoso" required autofocus
               maxlength="150"
               oninput="updatePreview(this.value)">
      </div>

      <div class="form-group">
        <label for="telepon">Nomor HP / WhatsApp</label>
        <input type="text" id="telepon" name="telepon" class="form-control"
               value="<?=e($reseller['telepon'] ?? '')?>"
               placeholder="Contoh: 08123456789"
               maxlength="20">
        <div class="form-hint">Opsional. Dipakai untuk link WhatsApp langsung.</div>
      </div>

      <div class="form-group">
        <label for="pic_nama">PIC (Penanggung Jawab) <span class="req">*</span></label>
        <input type="text" id="pic_nama" name="pic_nama" class="form-control"
               value="<?=e($reseller['pic_nama'] ?? '')?>"
               placeholder="Contoh: Heri Setiawan" required
               maxlength="100">
        <div class="form-hint">Nama staff yang bertanggung jawab atas reseller ini.</div>
      </div>

      <div class="form-group">
        <label for="catatan">Catatan</label>
        <textarea id="catatan" name="catatan" class="form-control" rows="4"
                  placeholder="Catatan tambahan tentang reseller ini (opsional)..."
                  maxlength="1000"
                  style="resize:vertical;"><?=e($reseller['catatan'] ?? '')?></textarea>
      </div>

      <div class="edit-footer">
        <a href="<?=BASE_URL?>/resellers/view?id=<?=$reseller['id']?>" class="btn-batal">
          <svg fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M15 19l-7-7 7-7"/>
          </svg>
          Batal
        </a>
        <button type="submit" class="btn-simpan">
          <svg fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5"
              d="M5 13l4 4L19 7"/>
          </svg>
          Simpan Perubahan
        </button>
      </div>
    </form>
  </div>

  <!-- ── Sidebar Info ── -->
  <div>
    <div class="info-card">
      <p class="info-card-title">Informasi Reseller</p>

      <div class="info-row">
        <span class="info-label">ID</span>
        <span class="info-value">#<?=$reseller['id']?></span>
      </div>
      <div class="info-row">
        <span class="info-label">Dibuat</span>
        <span class="info-value">
          <?= date('d M Y', strtotime($reseller['created_at'])) ?>
        </span>
      </div>
      <?php if ($reseller['updated_at']): ?>
      <div class="info-row">
        <span class="info-label">Diperbarui</span>
        <span class="info-value">
          <?= date('d M Y H:i', strtotime($reseller['updated_at'])) ?>
        </span>
      </div>
      <?php endif; ?>
      <?php if ($reseller['telepon']): ?>
      <div class="info-row">
        <span class="info-label">WhatsApp</span>
        <span class="info-value">
          <a href="https://wa.me/<?= preg_replace('/\D/', '', $reseller['telepon']) ?>"
             target="_blank"
             style="color:#16a34a;text-decoration:none;display:inline-flex;align-items:center;gap:4px;">
            <svg style="width:12px;height:12px;flex-shrink:0;" fill="currentColor" viewBox="0 0 24 24">
              <path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347z"/>
              <path d="M12 0C5.373 0 0 5.373 0 12c0 2.115.553 4.103 1.522 5.836L.057 23.25c-.077.307.214.583.517.498l5.549-1.455A11.944 11.944 0 0012 24c6.627 0 12-5.373 12-12S18.627 0 12 0zm0 21.75a9.734 9.734 0 01-4.964-1.357l-.356-.212-3.694.969.987-3.608-.232-.371A9.722 9.722 0 012.25 12C2.25 6.615 6.615 2.25 12 2.25S21.75 6.615 21.75 12 17.385 21.75 12 21.75z"/>
            </svg>
            Chat WA
          </a>
        </span>
      </div>
      <?php endif; ?>

      <div style="margin-top:16px;">
        <a href="<?=BASE_URL?>/resellers/view?id=<?=$reseller['id']?>"
           style="display:block;text-align:center;font-size:12.5px;font-weight:600;
                  color:#2563eb;text-decoration:none;padding:10px;border-radius:9px;
                  background:#eff6ff;transition:background 0.15s;"
           onmouseover="this.style.background='#dbeafe'"
           onmouseout="this.style.background='#eff6ff'">
          Lihat Halaman Detail →
        </a>
      </div>
    </div>
  </div>

</div>

<?php
$content = ob_get_clean();

$extraScript = '<script>
function updatePreview(val) {
  var nama = val.trim();
  document.getElementById("preview-nama").textContent = nama || "—";
  document.getElementById("preview-avatar").textContent =
    nama ? nama.charAt(0).toUpperCase() : "?";
}
</script>';

require_once __DIR__ . '/../../includes/header.php';
echo $content;
require_once __DIR__ . '/../../includes/footer.php';
?>
