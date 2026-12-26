<?php
// pages/customers/edit.php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
requireLogin();
requireAdmin();

$pdo = getDB();
$id  = (int)($_GET['id'] ?? 0);

$customer = $pdo->prepare("SELECT * FROM customers WHERE id = ?");
$customer->execute([$id]);
$c = $customer->fetch();

if (!$c) {
    header('Location: ' . BASE_URL . '/customers');
    exit;
}

$pageTitle      = 'Edit Pelanggan';
$pageBreadcrumb = 'Pelanggan → Edit';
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

  .avatar-ring {
    width: 52px; height: 52px;
    border-radius: 50%;
    background: linear-gradient(135deg, #3b82f6 0%, #6366f1 100%);
    display: flex; align-items: center; justify-content: center;
    font-size: 1.25rem; font-weight: 800; color: #fff;
    flex-shrink: 0;
    box-shadow: 0 4px 12px rgba(99,102,241,0.3);
  }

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

  /* ── Tombol full-width ── */
  .btn-primary {
    display: flex; align-items: center; justify-content: center;
    gap: 0.5rem;
    width: 100%;
    padding: 0.75rem 1.75rem;
    background: #1d4ed8;
    color: #fff;
    border-radius: 0.875rem;
    font-size: 0.9rem;
    font-weight: 700;
    border: none;
    cursor: pointer;
    transition: background 0.15s, transform 0.1s, box-shadow 0.15s;
    box-shadow: 0 2px 8px rgba(29,78,216,0.25);
  }
  .btn-primary:hover  { background: #1e40af; box-shadow: 0 4px 16px rgba(29,78,216,0.3); }
  .btn-primary:active { transform: scale(0.98); }

  .btn-ghost {
    display: flex; align-items: center; justify-content: center;
    gap: 0.5rem;
    width: 100%;
    padding: 0.75rem 1.5rem;
    background: transparent;
    color: #6b7280;
    border-radius: 0.875rem;
    font-size: 0.9rem;
    font-weight: 600;
    border: 1.5px solid #e5e7eb;
    cursor: pointer;
    text-decoration: none;
    transition: background 0.15s, border-color 0.15s, color 0.15s;
  }
  .btn-ghost:hover { background: #f3f4f6; border-color: #d1d5db; color: #374151; }
</style>

<!-- Back link -->
<div class="mb-5">
  <a href="<?=BASE_URL?>/customers"
     class="inline-flex items-center gap-1.5 text-sm text-gray-400 hover:text-gray-700 transition">
    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/>
    </svg>
    Kembali ke Daftar Pelanggan
  </a>
</div>

<div class="max-w-xl mx-auto space-y-4">

  <!-- Identity Header -->
  <div class="section-card">
    <div class="section-body">
      <div class="flex items-center gap-4">
        <div class="avatar-ring">
          <?= strtoupper(mb_substr($c['nama'], 0, 1)) ?>
        </div>
        <div>
          <p class="text-xs font-semibold text-gray-400 uppercase tracking-wider mb-0.5">Sedang diedit</p>
          <h2 class="text-lg font-extrabold text-gray-800 leading-tight"><?=e($c['nama'])?></h2>
          <p class="text-xs text-gray-400 mt-0.5">ID #<?=$c['id']?></p>
        </div>
      </div>
    </div>
  </div>

  <!-- Form -->
  <form method="POST" action="<?=BASE_URL?>/api/customer">
    <?= csrfField() ?>
    <input type="hidden" name="action" value="update">
    <input type="hidden" name="id"     value="<?=$c['id']?>">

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
            <input type="text" name="nama" required
                   value="<?=e($c['nama'])?>"
                   placeholder="Nama lengkap pelanggan"
                   class="form-input input-with-icon">
          </div>
        </div>

        <!-- Telepon -->
        <div>
          <label class="block text-xs font-semibold text-gray-500 mb-1.5">Nomor Telepon / WA</label>
          <div class="field-group">
            <svg class="field-icon w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21
                       l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502
                       l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z"/>
            </svg>
            <input type="text" name="telp"
                   value="<?=e($c['telepon'] ?? '')?>"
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
        <span class="text-xs font-bold text-gray-600 uppercase tracking-wider">Alamat &amp; Catatan</span>
      </div>
      <div class="section-body space-y-4">

        <!-- Alamat -->
        <div>
          <label class="block text-xs font-semibold text-gray-500 mb-1.5">Alamat</label>
          <div class="field-group">
            <svg class="field-icon-top w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/>
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/>
            </svg>
            <textarea name="alamat" rows="3"
                      placeholder="Jl. Contoh No. 1, Kota..."
                      class="form-input input-with-icon resize-none"
                      style="padding-top:0.65rem"><?=e($c['alamat'] ?? '')?></textarea>
          </div>
        </div>

        <!-- Catatan -->
        <div>
          <label class="block text-xs font-semibold text-gray-500 mb-1.5">Catatan</label>
          <div class="field-group">
            <svg class="field-icon-top w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5
                       m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
            </svg>
            <textarea name="catatan" rows="2"
                      placeholder="Catatan tambahan tentang pelanggan ini…"
                      class="form-input input-with-icon resize-none"
                      style="padding-top:0.65rem"><?=e($c['catatan'] ?? '')?></textarea>
          </div>
        </div>

      </div>
    </div>

    <!-- ══════════════════════════════════════
         ACTION BUTTONS — full width, rata card
    ══════════════════════════════════════ -->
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

    </div>

  </form>
</div>

<?php
$content = ob_get_clean();
require_once __DIR__ . '/../../includes/header.php';
echo $content;
require_once __DIR__ . '/../../includes/footer.php';