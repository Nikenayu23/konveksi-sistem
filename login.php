<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);
// ============================================================
//  login.php — Halaman Login
// ============================================================
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/config/database.php';

startSession();

// Pemasangan pertama: buat tabel (di hosting) dan arahkan ke pembuatan akun bila belum ada akun.
pastikanSkema();   // buat tabel bila basis data masih kosong
if ((int) getDB()->query('SELECT COUNT(*) FROM users')->fetchColumn() === 0) {
    header('Location: ' . BASE_URL . '/pasang');
    exit;
}

if (isLoggedIn()) {
    header('Location: ' . BASE_URL . (isStaff() ? '/produksi' : '/dashboard'));
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = trim($_POST['password'] ?? '');

    if ($username === '' || $password === '') {
        $error = 'Username dan password wajib diisi.';
    } else {
        $pdo  = getDB();
        $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ? LIMIT 1");
        $stmt->execute([$username]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password'])) {
            $_SESSION['user_id']   = $user['id'];
            $_SESSION['user_nama'] = $user['nama'];
            $_SESSION['username']  = $user['username'];
            $_SESSION['role']      = $user['role'];

            $landing = $user['role'] === 'staff' ? '/produksi' : '/dashboard';
            redirect(BASE_URL . $landing, 'success', 'Selamat datang, ' . $user['nama'] . '!');
        } else {
            $error = 'Username atau password salah.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Login — <?= e(TOKO_NAMA) ?></title>

  <!-- Bootstrap 5 -->
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <!-- Bootstrap Icons -->
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <!-- Google Fonts -->
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Sora:wght@300;400;500;600;700&family=Inter:wght@400;500&display=swap" rel="stylesheet">

  <style>
    :root {
      --blue-50:  #eff6ff;
      --blue-100: #dbeafe;
      --blue-200: #bfdbfe;
      --blue-400: #60a5fa;
      --blue-500: #3b82f6;
      --blue-600: #2563eb;
      --blue-700: #1d4ed8;
      --blue-800: #1e40af;
      --blue-900: #1e3a8a;
      --blue-950: #0c1e54;
    }

    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

    /* ── Kunci utama: tidak ada scroll ── */
    html, body {
      height: 100%;
      width: 100%;
      overflow: hidden;
      font-family: 'Inter', sans-serif;
      background: #f0f5ff;
    }

    .page-wrapper {
      display: flex;
      width: 100%;
      height: 100vh; /* tepat setinggi viewport */
      overflow: hidden;
    }

    /* ══════════════════
       LEFT PANEL
       ══════════════════ */
    .left-panel {
      width: 48%;
      flex-shrink: 0;
      background: var(--blue-900);
      position: relative;
      overflow: hidden;
      display: flex;
      flex-direction: column;
      align-items: center;
      justify-content: center;
      padding: 40px 48px;
    }

    .left-panel::before {
      content: '';
      position: absolute;
      inset: 0;
      background:
        radial-gradient(ellipse 80% 60% at 20% 10%, rgba(59,130,246,0.35) 0%, transparent 60%),
        radial-gradient(ellipse 60% 80% at 85% 80%, rgba(37,99,235,0.4)  0%, transparent 55%),
        radial-gradient(ellipse 50% 50% at 60% 40%, rgba(96,165,250,0.12) 0%, transparent 50%);
      pointer-events: none;
    }

    .left-panel::after {
      content: '';
      position: absolute;
      inset: 0;
      background-image: radial-gradient(rgba(255,255,255,0.055) 1px, transparent 1px);
      background-size: 28px 28px;
      pointer-events: none;
    }

    .ring {
      position: absolute;
      border-radius: 50%;
      border: 1px solid rgba(255,255,255,0.07);
      pointer-events: none;
    }

    .left-content {
      position: relative;
      z-index: 2;
      text-align: center;
      width: 100%;
      max-width: 380px;
    }

    .logo-box {
      display: inline-flex;
      background: rgba(255,255,255,0.1);
      border: 1.5px solid rgba(255,255,255,0.2);
      border-radius: 20px;
      padding: 8px;
      margin-bottom: 20px;
      backdrop-filter: blur(8px);
      box-shadow: 0 16px 48px rgba(0,0,0,0.2);
      transition: transform 0.3s ease;
    }
    .logo-box:hover { transform: scale(1.04); }
    .logo-box img {
      width: 80px;
      height: 80px;
      border-radius: 14px;
      object-fit: cover;
      display: block;
    }

    .left-brand {
      font-family: 'Sora', sans-serif;
      font-size: clamp(20px, 2.2vw, 26px);
      font-weight: 700;
      color: #fff;
      letter-spacing: -0.5px;
      line-height: 1.2;
      margin-bottom: 8px;
    }

    .left-subtitle {
      font-size: 11px;
      color: rgba(191,219,254,0.6);
      letter-spacing: 2px;
      text-transform: uppercase;
      font-weight: 500;
      margin-bottom: 28px;
    }

    .feature-list {
      display: flex;
      flex-direction: column;
      gap: 10px;
      text-align: left;
      width: 100%;
    }
    .feature-item {
      display: flex;
      align-items: center;
      gap: 12px;
      padding: 11px 14px;
      background: rgba(255,255,255,0.06);
      border: 1px solid rgba(255,255,255,0.09);
      border-radius: 12px;
      backdrop-filter: blur(4px);
      transition: background 0.2s;
    }
    .feature-item:hover { background: rgba(255,255,255,0.1); }
    .feature-icon {
      width: 34px;
      height: 34px;
      border-radius: 9px;
      background: rgba(59,130,246,0.28);
      display: flex;
      align-items: center;
      justify-content: center;
      flex-shrink: 0;
      font-size: 15px;
      color: var(--blue-200);
    }
    .feature-text strong {
      display: block;
      font-size: 12.5px;
      font-weight: 600;
      color: #fff;
      margin-bottom: 1px;
    }
    .feature-text span {
      font-size: 11px;
      color: rgba(191,219,254,0.5);
    }

    .left-tagline {
      margin-top: 28px;
      font-size: 10px;
      color: rgba(147,197,253,0.3);
      letter-spacing: 2.5px;
      text-transform: uppercase;
      font-weight: 500;
    }

    /* ══════════════════
       RIGHT PANEL
       ══════════════════ */
    .right-panel {
      flex: 1;
      background: #fff;
      display: flex;
      flex-direction: column;
      align-items: center;
      justify-content: center;
      padding: 40px 56px;
      position: relative;
      overflow: hidden; /* cegah scroll di kanan */
    }

    .right-panel::before {
      content: '';
      position: absolute;
      top: -80px; right: -80px;
      width: 260px; height: 260px;
      border-radius: 50%;
      background: radial-gradient(circle, rgba(219,234,254,0.5) 0%, transparent 70%);
      pointer-events: none;
    }
    .right-panel::after {
      content: '';
      position: absolute;
      bottom: -60px; left: -60px;
      width: 200px; height: 200px;
      border-radius: 50%;
      background: radial-gradient(circle, rgba(239,246,255,0.7) 0%, transparent 70%);
      pointer-events: none;
    }

    .right-inner {
      position: relative;
      z-index: 1;
      width: 100%;
      max-width: 360px;
    }

    /* Step badge */
    .step-badge {
      display: inline-flex;
      align-items: center;
      gap: 7px;
      background: var(--blue-50);
      border: 1px solid var(--blue-100);
      border-radius: 100px;
      padding: 5px 12px;
      font-size: 11.5px;
      font-weight: 600;
      color: var(--blue-600);
      margin-bottom: 14px;
    }
    .badge-dot {
      width: 7px; height: 7px;
      border-radius: 50%;
      background: var(--blue-500);
      animation: pulseDot 1.8s ease-in-out infinite;
    }
    @keyframes pulseDot {
      0%,100% { opacity:1; transform:scale(1); }
      50%      { opacity:0.4; transform:scale(0.7); }
    }

    .right-heading {
      font-family: 'Sora', sans-serif;
      font-size: clamp(22px, 2.5vw, 28px);
      font-weight: 700;
      color: #0f172a;
      letter-spacing: -0.6px;
      line-height: 1.2;
      margin-bottom: 5px;
    }
    .right-sub {
      font-size: 13.5px;
      color: #94a3b8;
      margin-bottom: 22px;
    }

    /* Input */
    .field-label {
      display: block;
      font-size: 12.5px;
      font-weight: 600;
      color: #374151;
      margin-bottom: 6px;
    }

    .inp-group {
      position: relative;
    }
    .inp-icon {
      position: absolute;
      left: 13px;
      top: 50%;
      transform: translateY(-50%);
      color: #9ca3af;
      font-size: 14px;
      pointer-events: none;
    }
    .inp {
      width: 100%;
      padding: 11px 14px 11px 38px;
      border: 1.5px solid #e2e8f0;
      border-radius: 11px;
      font-family: 'Inter', sans-serif;
      font-size: 13.5px;
      color: #1e293b;
      background: #f8fafc;
      outline: none;
      transition: all 0.2s ease;
    }
    .inp:focus {
      border-color: var(--blue-500);
      background: #fff;
      box-shadow: 0 0 0 4px rgba(59,130,246,0.1);
    }
    .inp::placeholder { color: #c0cde0; font-size: 12.5px; }

    .eye-btn {
      position: absolute;
      right: 0; top: 0; bottom: 0;
      width: 42px;
      display: flex; align-items: center; justify-content: center;
      background: none; border: none; cursor: pointer;
      color: #9ca3af; font-size: 14px;
      transition: color 0.15s;
    }
    .eye-btn:hover { color: var(--blue-500); }

    /* Submit button */
    .btn-submit {
      width: 100%;
      padding: 12px;
      border: none;
      border-radius: 11px;
      background: linear-gradient(135deg, var(--blue-700) 0%, var(--blue-500) 100%);
      color: #fff;
      font-family: 'Sora', sans-serif;
      font-size: 14.5px;
      font-weight: 600;
      cursor: pointer;
      display: flex;
      align-items: center;
      justify-content: center;
      gap: 8px;
      position: relative;
      overflow: hidden;
      transition: all 0.22s ease;
      box-shadow: 0 6px 20px rgba(37,99,235,0.35);
    }
    .btn-submit:hover {
      background: linear-gradient(135deg, var(--blue-800) 0%, var(--blue-600) 100%);
      box-shadow: 0 8px 28px rgba(37,99,235,0.45);
      transform: translateY(-1px);
    }
    .btn-submit:active { transform: scale(0.99); }

    .ripple {
      position: absolute; border-radius: 50%;
      background: rgba(255,255,255,0.25);
      transform: scale(0);
      animation: rippleAnim 0.6s linear forwards;
      pointer-events: none;
    }
    @keyframes rippleAnim { to { transform: scale(4.5); opacity: 0; } }

    /* Alert error */
    .alert-err {
      display: flex;
      align-items: flex-start;
      gap: 10px;
      background: #fff1f2;
      border: 1.5px solid #fecdd3;
      border-radius: 11px;
      padding: 10px 14px;
      font-size: 13px;
      color: #be123c;
      margin-bottom: 16px;
      animation: shake 0.4s ease;
    }
    @keyframes shake {
      0%,100% { transform: translateX(0); }
      20%,60%  { transform: translateX(-5px); }
      40%,80%  { transform: translateX(5px); }
    }

    .copyright {
      text-align: center;
      font-size: 11px;
      color: #c9d5e0;
      margin-top: 16px;
    }

    /* Animations */
    .anim-left  { animation: slideLeft  0.7s cubic-bezier(.22,1,.36,1) both; }
    .anim-right { animation: slideRight 0.7s cubic-bezier(.22,1,.36,1) both; }
    .anim-up    { animation: slideUp    0.6s cubic-bezier(.22,1,.36,1) both; }

    @keyframes slideLeft  { from { opacity:0; transform:translateX(-30px); } to { opacity:1; transform:none; } }
    @keyframes slideRight { from { opacity:0; transform:translateX(30px);  } to { opacity:1; transform:none; } }
    @keyframes slideUp    { from { opacity:0; transform:translateY(20px);  } to { opacity:1; transform:none; } }

    .d1 { animation-delay: 80ms;  animation-fill-mode: both; }
    .d2 { animation-delay: 160ms; animation-fill-mode: both; }
    .d3 { animation-delay: 240ms; animation-fill-mode: both; }
    .d4 { animation-delay: 320ms; animation-fill-mode: both; }
    .d5 { animation-delay: 400ms; animation-fill-mode: both; }

    /* Page transition */
    #pt-overlay {
      position: fixed; inset: 0; z-index: 9999;
      background: var(--blue-900);
      display: flex; flex-direction: column;
      align-items: center; justify-content: center; gap: 16px;
      opacity: 0; pointer-events: none;
      transition: opacity 0.3s ease;
    }
    #pt-overlay.show { opacity:1; pointer-events:all; }
    .pt-spin {
      width: 40px; height: 40px;
      border: 3px solid rgba(255,255,255,0.15);
      border-top-color: #fff;
      border-radius: 50%;
      animation: spin 0.75s linear infinite;
    }
    @keyframes spin { to { transform: rotate(360deg); } }

    /* ══════════════════
       LAYAR KECIL (≤ 768px)
       Tidak ada scroll, tepat di tengah
       ══════════════════ */
    @media (max-width: 768px) {
      html, body {
        background: #1e3a8a; /* biru gelap sebagai backdrop */
      }

      .left-panel { display: none !important; }

      .right-panel {
        /* Full viewport, tengah secara vertikal */
        width: 100%;
        height: 100vh;
        padding: 20px 16px;
        background: transparent;
        justify-content: center;
        align-items: center;
        overflow: hidden;
      }
      .right-panel::before,
      .right-panel::after { display: none; }

      /* Seluruh konten dalam satu kartu putih terpusat */
      .right-inner {
        max-width: 100%;
        width: 100%;
        background: #fff;
        border-radius: 22px;
        padding: 28px 22px 22px;
        box-shadow: 0 24px 64px rgba(0,0,0,0.25);
      }

      /* Mobile: header kecil dengan logo + nama di atas form */
      .mobile-header {
        display: flex !important;
        align-items: center;
        gap: 12px;
        margin-bottom: 20px;
        padding-bottom: 18px;
        border-bottom: 1px solid #f0f4f8;
      }
      .mobile-header img {
        width: 44px; height: 44px;
        border-radius: 10px;
        object-fit: cover;
        border: 2px solid #bfdbfe;
        flex-shrink: 0;
      }
      .mobile-header-text h1 {
        font-family: 'Sora', sans-serif;
        font-size: 14px;
        font-weight: 700;
        color: #1e3a8a;
        margin: 0;
        line-height: 1.3;
      }
      .mobile-header-text p {
        font-size: 10.5px;
        color: #93c5fd;
        margin: 2px 0 0;
      }

      .right-heading { font-size: 20px; }
      .right-sub { font-size: 12.5px; margin-bottom: 16px; }
      .step-badge { margin-bottom: 10px; }

      /* Kurangi gap field pada mobile */
      .field-wrapper { margin-bottom: 14px !important; }
      .field-wrapper-last { margin-bottom: 18px !important; }
    }

    /* Layar sangat kecil (< 360px) */
    @media (max-width: 360px) {
      .right-inner { padding: 22px 16px 18px; }
      .right-heading { font-size: 18px; }
    }

    /* Layar tinggi pendek / landscape HP */
    @media (max-height: 600px) and (max-width: 768px) {
      .right-inner { padding: 18px 20px 16px; }
      .step-badge { display: none; } /* sembunyikan badge jika space terbatas */
      .right-heading { font-size: 18px; margin-bottom: 2px; }
      .right-sub { margin-bottom: 12px; }
      .field-wrapper { margin-bottom: 10px !important; }
      .field-wrapper-last { margin-bottom: 14px !important; }
      .copyright { margin-top: 10px; }
    }

    /* Desktop layar besar (≥ 1400px) */
    @media (min-width: 1400px) {
      .left-panel { padding: 48px 64px; }
      .right-panel { padding: 48px 72px; }
    }

    /* Desktop layar kecil / laptop (768px–1024px) */
    @media (min-width: 768px) and (max-width: 1100px) {
      .left-panel { padding: 32px 32px; }
      .right-panel { padding: 32px 36px; }
      .logo-box img { width: 64px; height: 64px; }
      .left-brand { font-size: 20px; }
    }

    /* Sembunyikan mobile-header di desktop */
    .mobile-header { display: none; }
  </style>
</head>
<body>

<!-- Page Transition Overlay -->
<div id="pt-overlay">
  <div class="pt-spin"></div>
  <p style="color:rgba(191,219,254,0.7);font-size:13px;font-family:'Inter',sans-serif;font-weight:500;letter-spacing:0.5px;">
    Memuat dashboard...
  </p>
</div>

<div class="page-wrapper">

  <!-- ════════════════════
       LEFT PANEL (desktop only)
       ════════════════════ -->
  <div class="left-panel anim-left">
    <div class="ring" style="width:500px;height:500px;top:-200px;left:-200px;"></div>
    <div class="ring" style="width:360px;height:360px;bottom:-150px;right:-150px;opacity:0.5;"></div>
    <div class="ring" style="width:180px;height:180px;top:52%;left:56%;transform:translate(-50%,-50%);opacity:0.35;"></div>

    <div class="left-content">
      <div class="anim-left d1">
        <div class="logo-box">
          <img src="<?= BASE_URL ?>/assets/images/logo.jpeg" alt="Logo Affortebel Konveksi">
        </div>
      </div>

      <div class="anim-left d2">
        <div class="left-brand">Affortebel<br>Konveksi</div>
        <div class="left-subtitle">Sistem Manajemen Konveksi</div>
      </div>

      <div class="feature-list anim-left d3">
        <div class="feature-item">
          <div class="feature-icon"><i class="bi bi-clipboard2-data-fill"></i></div>
          <div class="feature-text">
            <strong>Manajemen Pesanan</strong>
            <span>Kelola pesanan konveksi dengan mudah</span>
          </div>
        </div>
        <div class="feature-item">
          <div class="feature-icon"><i class="bi bi-people-fill"></i></div>
          <div class="feature-text">
            <strong>Data Pelanggan</strong>
            <span>Pantau dan kelola data pelanggan</span>
          </div>
        </div>
        <div class="feature-item">
          <div class="feature-icon"><i class="bi bi-graph-up-arrow"></i></div>
          <div class="feature-text">
            <strong>Laporan & Analitik</strong>
            <span>Laporan penjualan secara real-time</span>
          </div>
        </div>
      </div>

      <div class="left-tagline anim-left d4">
        Kualitas · Kecepatan · Kepercayaan
      </div>
    </div>
  </div>

  <!-- ════════════════════
       RIGHT PANEL
       ════════════════════ -->
  <div class="right-panel anim-right">
    <div class="right-inner">

      <!-- Header logo hanya tampil di mobile -->
      <div class="mobile-header anim-up">
        <img src="<?= BASE_URL ?>/assets/images/logo.jpeg" alt="Logo Affortebel Konveksi">
        <div class="mobile-header-text">
          <h1>Affortebel Konveksi</h1>
          <p>Sistem Manajemen Konveksi</p>
        </div>
      </div>

      <div class="anim-up d1">
        <div class="step-badge">
          <span class="badge-dot"></span>
          Portal Masuk Sistem
        </div>
      </div>

      <div class="anim-up d2">
        <h2 class="right-heading">Selamat Datang!</h2>
        <p class="right-sub">Masuk untuk mengelola sistem Affortebel</p>
      </div>

      <?php if ($error): ?>
      <div class="alert-err anim-up">
        <i class="bi bi-exclamation-circle-fill" style="font-size:15px;flex-shrink:0;margin-top:1px;"></i>
        <span><?= e($error) ?></span>
      </div>
      <?php endif; ?>

      <form method="POST" action="" id="login-form">
        <?= csrfField() ?>

        <div class="field-wrapper anim-up d3" style="margin-bottom:16px;">
          <label class="field-label" for="username">Username</label>
          <div class="inp-group">
            <i class="bi bi-person inp-icon"></i>
            <input type="text" id="username" name="username"
              value="<?= e($_POST['username'] ?? '') ?>"
              placeholder="Masukkan username"
              class="inp" required autofocus>
          </div>
        </div>

        <div class="field-wrapper field-wrapper-last anim-up d3" style="margin-bottom:20px;">
          <label class="field-label" for="password">Password</label>
          <div class="inp-group" style="position:relative;">
            <i class="bi bi-lock inp-icon"></i>
            <input type="password" id="password" name="password"
              placeholder="Masukkan password"
              class="inp" style="padding-right:42px;" required>
            <button type="button" class="eye-btn" onclick="togglePassword()" aria-label="Tampilkan password">
              <i class="bi bi-eye" id="eye-icon"></i>
            </button>
          </div>
        </div>

        <div class="anim-up d4">
          <button type="submit" class="btn-submit" id="btn-submit">
            <i class="bi bi-box-arrow-in-right" style="font-size:16px;"></i>
            <span id="btn-text">Masuk ke Sistem</span>
          </button>
        </div>
      </form>

      <div class="copyright anim-up d5">
        &copy; <?= date('Y') ?> Affortebel Konveksi &nbsp;&middot;&nbsp; v<?= APP_VERSION ?>
      </div>

    </div><!-- end right-inner -->
  </div><!-- end right-panel -->

</div><!-- end page-wrapper -->

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
  // Toggle password visibility
  function togglePassword() {
    const input = document.getElementById('password');
    const icon  = document.getElementById('eye-icon');
    if (input.type === 'password') {
      input.type = 'text';
      icon.className = 'bi bi-eye-slash';
    } else {
      input.type = 'password';
      icon.className = 'bi bi-eye';
    }
  }

  // Ripple on submit button
  document.getElementById('btn-submit').addEventListener('click', function(e) {
    const rect = this.getBoundingClientRect();
    const el   = document.createElement('span');
    const size = Math.max(rect.width, rect.height);
    el.className = 'ripple';
    el.style.cssText = `width:${size}px;height:${size}px;left:${e.clientX-rect.left-size/2}px;top:${e.clientY-rect.top-size/2}px`;
    this.appendChild(el);
    setTimeout(() => el.remove(), 700);
  });

  // Loading state on submit
  document.getElementById('login-form').addEventListener('submit', function() {
    const btn  = document.getElementById('btn-submit');
    const text = document.getElementById('btn-text');
    btn.disabled = true;
    btn.style.opacity = '0.75';
    btn.style.cursor  = 'not-allowed';
    text.textContent  = 'Memproses...';
  });

  // Page transition overlay
  <?php if (!empty($_SESSION['user_id'])): ?>
  document.getElementById('pt-overlay').classList.add('show');
  <?php endif; ?>
</script>
</body>
</html>