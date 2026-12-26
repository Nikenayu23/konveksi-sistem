<?php
// pages/resellers/create.php — Form Tambah Reseller (halaman penuh)
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
requireLogin();
requireAdmin();

$pdo = getDB();

// Tangkap nilai lama jika ada redirect balik (misal validasi gagal)
$old = [
    'nama'     => trim($_GET['nama']     ?? ''),
    'telepon'  => trim($_GET['telepon']  ?? ''),
    'pic_nama' => trim($_GET['pic_nama'] ?? ''),
    'catatan'  => trim($_GET['catatan']  ?? ''),
];

// Apakah form ini dipanggil dari halaman order? (untuk tombol "Batal" dan redirect setelah simpan)
$back = trim($_GET['back'] ?? '');

$pageTitle      = 'Tambah Reseller';
$pageBreadcrumb = 'Manajemen Reseller';
ob_start();
?>

<style>
/* ── Wrapper ── */
.create-wrapper {
  max-width: 680px;
  margin: 0 auto;
}

/* ── Back link ── */
.back-link {
  display: inline-flex; align-items: center; gap: 6px;
  font-size: 13px; font-weight: 600; color: #64748b;
  text-decoration: none; margin-bottom: 1.25rem;
  transition: color 0.15s;
}
.back-link:hover { color: #1d4ed8; }
.back-link svg { width: 15px; height: 15px; }

/* ── Page Header ── */
.page-header { margin-bottom: 1.5rem; }
.page-header h2 {
  font-size: 18px; font-weight: 800; color: #1e293b; margin: 0 0 4px;
}
.page-header p {
  font-size: 13px; color: #94a3b8; margin: 0;
}

/* ── Card ── */
.form-card {
  background: #fff;
  border: 1px solid #e8edf4;
  border-radius: 18px;
  padding: 28px 28px 24px;
  margin-bottom: 16px;
}
.form-card-title {
  font-size: 13px; font-weight: 700; color: #1e293b;
  text-transform: uppercase; letter-spacing: 0.05em;
  margin: 0 0 20px; padding-bottom: 12px;
  border-bottom: 1px solid #f1f5f9;
  display: flex; align-items: center; gap: 8px;
}
.form-card-title svg { width: 16px; height: 16px; color: #1d4ed8; }

/* ── Form Elements ── */
.form-group { margin-bottom: 18px; }
.form-group:last-child { margin-bottom: 0; }

.form-label {
  display: block;
  font-size: 13px; font-weight: 600; color: #374151;
  margin-bottom: 6px;
}
.form-label .req { color: #dc2626; margin-left: 2px; }
.form-label .opt {
  font-size: 11px; font-weight: 500; color: #94a3b8;
  margin-left: 6px;
}

.form-control {
  width: 100%; box-sizing: border-box;
  border: 1.5px solid #e2e8f0; border-radius: 10px;
  padding: 10px 13px; font-size: 13.5px; color: #1e293b;
  font-family: inherit; outline: none; background: #fff;
  transition: border-color 0.15s, box-shadow 0.15s;
}
.form-control:focus {
  border-color: #3b82f6;
  box-shadow: 0 0 0 3px rgba(59,130,246,0.12);
}
.form-control::placeholder { color: #cbd5e1; }
.form-control.is-error {
  border-color: #fca5a5;
  box-shadow: 0 0 0 3px rgba(239,68,68,0.10);
}

textarea.form-control { resize: vertical; min-height: 96px; line-height: 1.55; }

/* Input dengan ikon kiri */
.input-with-icon { position: relative; }
.input-with-icon .input-icon {
  position: absolute; left: 12px; top: 50%; transform: translateY(-50%);
  color: #94a3b8; pointer-events: none;
  width: 16px; height: 16px;
}
.input-with-icon .form-control { padding-left: 38px; }

/* Hint */
.form-hint {
  font-size: 11.5px; color: #94a3b8; margin-top: 5px; line-height: 1.5;
}
.form-hint a { color: #2563eb; text-decoration: none; }
.form-hint a:hover { text-decoration: underline; }

/* Divider antar section */
.form-divider {
  border: none; border-top: 1px solid #f1f5f9; margin: 20px 0;
}

/* ── Footer Aksi ── */
.form-actions {
  display: flex; align-items: center; justify-content: flex-end;
  gap: 10px; padding-top: 4px;
}
.btn-batal {
  padding: 10px 20px; border: 1.5px solid #e2e8f0; border-radius: 10px;
  font-size: 13.5px; font-weight: 600; color: #475569; background: #fff;
  cursor: pointer; font-family: inherit; text-decoration: none;
  display: inline-flex; align-items: center; gap: 6px;
  transition: background 0.15s, border-color 0.15s;
}
.btn-batal:hover { background: #f8fafc; border-color: #cbd5e1; }

.btn-simpan {
  padding: 10px 24px; background: #1d4ed8; color: #fff;
  border: none; border-radius: 10px; font-size: 13.5px; font-weight: 700;
  cursor: pointer; font-family: inherit;
  display: inline-flex; align-items: center; gap: 6px;
  transition: background 0.15s, box-shadow 0.15s;
}
.btn-simpan:hover { background: #1e40af; box-shadow: 0 4px 12px rgba(29,78,216,0.25); }
.btn-simpan svg, .btn-batal svg { width: 15px; height: 15px; }

/* ── Info box ── */
.info-box {
  background: #eff6ff; border: 1px solid #bfdbfe; border-radius: 12px;
  padding: 12px 16px; display: flex; gap: 10px; margin-bottom: 20px;
}
.info-box svg { width: 18px; height: 18px; color: #1d4ed8; flex-shrink: 0; margin-top: 1px; }
.info-box p { font-size: 12.5px; color: #1e40af; margin: 0; line-height: 1.55; }

/* ── Responsive ── */
@media (max-width: 640px) {
  .form-card { padding: 20px 16px; }
  .form-actions { flex-direction: column-reverse; }
  .form-actions .btn-batal,
  .form-actions .btn-simpan { width: 100%; justify-content: center; }
}
</style>

<div class="create-wrapper">

  <!-- Back link -->
 <a href="<?=BASE_URL?>/resellers" class="flex items-center gap-1 text-sm text-gray-500 hover:text-gray-700">
    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
    Kembali
  </a>

  <!-- Page Header -->
  <div class="page-header">
    <h2>Tambah Reseller Baru</h2>
    <p>Isi data reseller dengan lengkap. Field bertanda <span style="color:#dc2626;">*</span> wajib diisi.</p>
  </div>

  <?php if ($back === 'order'): ?>
  <!-- Info konteks dari halaman order -->
  <div class="info-box">
    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24">
      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
        d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
    </svg>
    <p>Kamu sedang menambah reseller dari halaman buat order. Setelah disimpan, kamu akan kembali ke halaman order.</p>
  </div>
  <?php endif; ?>

  <!-- Form -->
  <form method="POST" action="<?= BASE_URL ?>/api/reseller" id="form-create-reseller">
    <?= csrfField() ?>
    <input type="hidden" name="action" value="create">
    <?php if ($back): ?>
    <input type="hidden" name="back" value="<?= e($back) ?>">
    <?php endif; ?>

    <!-- ── Informasi Utama ── -->
    <div class="form-card">
      <div class="form-card-title">
        <svg fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
            d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>
        </svg>
        Informasi Reseller
      </div>

      <!-- Nama -->
      <div class="form-group">
        <label class="form-label" for="nama">
          Nama Reseller <span class="req">*</span>
        </label>
        <input
          type="text"
          id="nama"
          name="nama"
          class="form-control"
          value="<?= e($old['nama']) ?>"
          placeholder="Contoh: Budi Santoso"
          required
          autofocus
          maxlength="150"
        >
        <div class="form-hint">Nama lengkap atau nama toko/usaha reseller.</div>
      </div>

      <!-- Telepon -->
      <div class="form-group">
        <label class="form-label" for="telepon">
          Nomor HP / WhatsApp
          <span class="opt">(opsional)</span>
        </label>
        <div class="input-with-icon">
          <svg class="input-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
              d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z"/>
          </svg>
          <input
            type="text"
            id="telepon"
            name="telepon"
            class="form-control"
            value="<?= e($old['telepon']) ?>"
            placeholder="Contoh: 08123456789"
            maxlength="20"
          >
        </div>
        <div class="form-hint">
          Nomor ini dipakai untuk membuat link WhatsApp langsung di kartu reseller.
          Format: <strong>08xxx</strong> atau <strong>628xxx</strong>.
        </div>
      </div>

      <hr class="form-divider">

      <!-- PIC Nama -->
      <div class="form-group">
        <label class="form-label" for="pic_nama">
          PIC (Penanggung Jawab) <span class="req">*</span>
        </label>
        <input
          type="text"
          id="pic_nama"
          name="pic_nama"
          class="form-control"
          value="<?= e($old['pic_nama']) ?>"
          placeholder="Contoh: Heri Setiawan"
          required
          maxlength="100"
        >
        <div class="form-hint">Nama staff yang bertanggung jawab atas reseller ini.</div>
      </div>
    </div>

    <!-- ── Catatan ── -->
    <div class="form-card">
      <div class="form-card-title">
        <svg fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
            d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
        </svg>
        Catatan Tambahan
      </div>

      <div class="form-group">
        <label class="form-label" for="catatan">
          Catatan
          <span class="opt">(opsional)</span>
        </label>
        <textarea
          id="catatan"
          name="catatan"
          class="form-control"
          rows="4"
          placeholder="Contoh: Reseller aktif di wilayah Jabodetabek, biasanya pesan PDH..."
          maxlength="1000"
        ><?= e($old['catatan']) ?></textarea>
        <div class="form-hint">Informasi tambahan yang membantu tim mengenali reseller ini.</div>
      </div>
    </div>

    <!-- ── Actions ── -->
    <div class="form-actions">
      <a href="<?= BASE_URL ?>/resellers" class="btn-batal">
        <svg fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M6 18L18 6M6 6l12 12"/>
        </svg>
        Batal
      </a>
      <button type="submit" class="btn-simpan" id="btn-simpan">
        <svg fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5"
            d="M5 13l4 4L19 7"/>
        </svg>
        Simpan Reseller
      </button>
    </div>

  </form>
</div>

<?php
$content = ob_get_clean();

$extraScript = '<script>
// Validasi ringan di sisi klien sebelum submit
document.getElementById("form-create-reseller").addEventListener("submit", function(e) {
  var nama     = document.getElementById("nama").value.trim();
  var pic_nama = document.getElementById("pic_nama").value.trim();

  if (!nama) {
    e.preventDefault();
    document.getElementById("nama").classList.add("is-error");
    document.getElementById("nama").focus();
    return;
  }
  if (!pic_nama) {
    e.preventDefault();
    document.getElementById("pic_nama").classList.add("is-error");
    document.getElementById("pic_nama").focus();
    return;
  }

  // Disable tombol supaya tidak double-submit
  var btn = document.getElementById("btn-simpan");
  btn.disabled = true;
  btn.innerHTML = \'<svg style="width:15px;height:15px;animation:spin 1s linear infinite;" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg> Menyimpan...\';
});

// Hapus state error saat input berubah
["nama","telepon","pic_nama","catatan"].forEach(function(id) {
  var el = document.getElementById(id);
  if (el) el.addEventListener("input", function() { this.classList.remove("is-error"); });
});
</script>
<style>
@keyframes spin { to { transform: rotate(360deg); } }
</style>';

require_once __DIR__ . '/../../includes/header.php';
echo $content;
require_once __DIR__ . '/../../includes/footer.php';
?>
