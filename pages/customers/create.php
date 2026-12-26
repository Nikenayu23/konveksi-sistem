<?php
// pages/customers/create.php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
requireLogin();
requireAdmin();

$back = $_GET['back'] ?? '';

$pageTitle      = 'Tambah Pelanggan';
$pageBreadcrumb = 'Pelanggan → Tambah Baru';
ob_start();
?>

<style>
  .field-group { position: relative; }
  .field-icon {
    position: absolute;
    left: 14px;
    top: 50%;
    transform: translateY(-50%);
    color: #9ca3af;
    pointer-events: none;
  }
  .field-icon-top {
    position: absolute;
    left: 14px;
    top: 14px;
    color: #9ca3af;
    pointer-events: none;
  }
  .input-with-icon { padding-left: 2.75rem !important; }
  .form-input {
    width: 100%;
    font-size: 0.875rem;
    border: 1.5px solid #e5e7eb;
    border-radius: 0.75rem;
    padding: 0.65rem 1rem;
    color: #1f2937;
    background: #f9fafb;
    transition: border-color 0.15s, background 0.15s, box-shadow 0.15s;
    outline: none;
  }
  .form-input:focus {
    border-color: #3b82f6;
    background: #fff;
    box-shadow: 0 0 0 3px rgba(59,130,246,0.12);
  }
  .form-input::placeholder { color: #c4c7ce; }

  .section-card {
    background: #fff;
    border-radius: 1.25rem;
    border: 1.5px solid #f1f5f9;
    box-shadow: 0 1px 6px 0 rgba(0,0,0,0.04);
    overflow: hidden;
  }
  .section-header {
    padding: 1rem 1.5rem;
    border-bottom: 1.5px solid #f1f5f9;
    display: flex;
    align-items: center;
    gap: 0.625rem;
  }
  .section-dot {
    width: 8px; height: 8px;
    border-radius: 50%;
    background: #3b82f6;
    flex-shrink: 0;
  }
  .section-body { padding: 1.5rem; }

  .btn-primary {
    display: inline-flex; align-items: center; justify-content: center;
    gap: 0.5rem;
    padding: 0.7rem 1.75rem;
    background: #1d4ed8;
    color: #fff;
    border-radius: 0.875rem;
    font-size: 0.875rem;
    font-weight: 700;
    border: none;
    cursor: pointer;
    transition: background 0.15s, transform 0.1s, box-shadow 0.15s;
    box-shadow: 0 2px 8px rgba(29,78,216,0.25);
  }
  .btn-primary:hover { background: #1e40af; box-shadow: 0 4px 16px rgba(29,78,216,0.3); }
  .btn-primary:active { transform: scale(0.97); }

  .btn-ghost {
    display: inline-flex; align-items: center; justify-content: center;
    gap: 0.5rem;
    padding: 0.7rem 1.5rem;
    background: transparent;
    color: #6b7280;
    border-radius: 0.875rem;
    font-size: 0.875rem;
    font-weight: 600;
    border: 1.5px solid #e5e7eb;
    cursor: pointer;
    text-decoration: none;
    transition: background 0.15s, border-color 0.15s, color 0.15s;
  }
  .btn-ghost:hover { background: #f3f4f6; border-color: #d1d5db; color: #374151; }

  /* Avatar animasi ketik */
  .avatar-ring {
    width: 52px; height: 52px;
    border-radius: 50%;
    background: linear-gradient(135deg, #3b82f6 0%, #6366f1 100%);
    display: flex; align-items: center; justify-content: center;
    font-size: 1.25rem; font-weight: 800; color: #fff;
    flex-shrink: 0;
    box-shadow: 0 4px 12px rgba(99,102,241,0.3);
    transition: all 0.2s;
    user-select: none;
  }
  .avatar-ring.empty {
    background: linear-gradient(135deg, #e5e7eb 0%, #d1d5db 100%);
    box-shadow: none;
  }
</style>

<!-- Back link -->
<div class="mb-5">
  <a href="<?=BASE_URL?>/pages/customers/index.php"
     class="inline-flex items-center gap-1.5 text-sm text-gray-400 hover:text-gray-700 transition">
    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/>
    </svg>
    Kembali ke Daftar Pelanggan
  </a>
</div>

<div class="max-w-xl mx-auto space-y-4">

  <!-- Identity Header (dinamis saat ketik) -->
  <div class="section-card">
    <div class="section-body">
      <div class="flex items-center gap-4">
        <div class="avatar-ring empty" id="avatar-preview">
          <svg class="w-5 h-5 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                  d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>
          </svg>
        </div>
        <div>
          <p class="text-xs font-semibold text-gray-400 uppercase tracking-wider mb-0.5">Pelanggan Baru</p>
          <h2 class="text-lg font-extrabold text-gray-800 leading-tight" id="nama-preview">Belum diisi</h2>
          <p class="text-xs text-gray-400 mt-0.5">Isi form di bawah untuk menyimpan data</p>
        </div>
      </div>
    </div>
  </div>

  <!-- Form -->
  <form method="POST" action="<?=BASE_URL?>/api/customer">
    <?= csrfField() ?>
    <input type="hidden" name="action" value="create">
    <input type="hidden" name="back"   value="<?=e($back)?>">

    <!-- Data Utama -->
    <div class="section-card mb-4">
      <div class="section-header">
        <span class="section-dot"></span>
        <span class="text-xs font-bold text-gray-600 uppercase tracking-wider">Data Utama</span>
      </div>
      <div class="section-body space-y-4">

        <!-- Nama -->
        <div>
          <label class="block text-xs font-semibold text-gray-500 mb-1.5">
            Nama Pelanggan <span class="text-red-500">*</span>
          </label>
          <div class="field-group">
            <svg class="field-icon w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>
            </svg>
            <input type="text" name="nama" id="input-nama" required autofocus
                   placeholder="cth: Budi Santoso / CV Maju Jaya"
                   class="form-input input-with-icon">
          </div>
        </div>

        <!-- Telepon -->
        <div>
          <label class="block text-xs font-semibold text-gray-500 mb-1.5">Nomor Telepon / WA</label>
          <div class="field-group">
            <svg class="field-icon w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z"/>
            </svg>
            <input type="text" name="telp"
                   placeholder="cth: 08123456789"
                   class="form-input input-with-icon">
          </div>
        </div>

      </div>
    </div>

    <!-- Alamat & Catatan -->
    <div class="section-card mb-5">
      <div class="section-header">
        <span class="section-dot" style="background:#10b981"></span>
        <span class="text-xs font-bold text-gray-600 uppercase tracking-wider">Alamat & Catatan</span>
      </div>
      <div class="section-body space-y-4">

        <!-- Alamat -->
        <div>
          <label class="block text-xs font-semibold text-gray-500 mb-1.5">Alamat</label>
          <div class="field-group">
            <svg class="field-icon-top w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/>
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/>
            </svg>
            <textarea name="alamat" rows="3"
                      placeholder="Jl. Contoh No. 1, Kota..."
                      class="form-input input-with-icon resize-none"
                      style="padding-top: 0.65rem"></textarea>
          </div>
        </div>

        <!-- Catatan -->
        <div>
          <label class="block text-xs font-semibold text-gray-500 mb-1.5">Catatan <span class="text-gray-300">(opsional)</span></label>
          <div class="field-group">
            <svg class="field-icon-top w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
            </svg>
            <textarea name="catatan" rows="2"
                      placeholder="Catatan tambahan tentang pelanggan ini…"
                      class="form-input input-with-icon resize-none"
                      style="padding-top: 0.65rem"></textarea>
          </div>
        </div>

      </div>
    </div>

    <!-- Action Buttons -->
     <div class="grid grid-cols-2 gap-3">

      <!-- Batal -->
      <a href="<?=BASE_URL?>/customers" class="btn-ghost">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                d="M6 18L18 6M6 6l12 12"/>
        </svg>
        Batal
      </a>

      <!-- Simpan -->
      <button type="submit" class="btn-primary">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/>
        </svg>
        Simpan
      </button>

  </form>
</div>

<script>
// Avatar & nama preview real-time saat mengetik nama
(function () {
  const input   = document.getElementById('input-nama');
  const avatar  = document.getElementById('avatar-preview');
  const preview = document.getElementById('nama-preview');

  input.addEventListener('input', function () {
    const val = this.value.trim();
    if (val) {
      const initial = val.charAt(0).toUpperCase();
      avatar.innerHTML = initial;
      avatar.classList.remove('empty');
      preview.textContent = val;
      preview.style.color = '#1f2937';
    } else {
      avatar.innerHTML = `<svg class="w-5 h-5" style="color:#9ca3af" fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
              d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>
      </svg>`;
      avatar.classList.add('empty');
      preview.textContent = 'Belum diisi';
      preview.style.color = '#9ca3af';
    }
  });
})();
</script>

<?php
$content = ob_get_clean();
require_once __DIR__ . '/../../includes/header.php';
echo $content;
require_once __DIR__ . '/../../includes/footer.php';