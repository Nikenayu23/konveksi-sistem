<?php
// includes/header.php — Layout utama (sidebar + topbar)
$currentUser = currentUser();
$flash       = getFlash();

function isActive(string $page, string $dir = ''): string {
    $path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
    $path = '/' . trim(str_replace(BASE_URL, '', $path), '/');

    if ($dir && $page) {
        $target = '/' . $dir . '/' . str_replace('.php', '', $page);
        return $path === $target ? 'bg-blue-700 text-white' : 'text-blue-100 hover:bg-blue-700 hover:text-white';
    } elseif ($dir) {
        return str_starts_with($path, '/' . $dir) ? 'bg-blue-700 text-white' : 'text-blue-100 hover:bg-blue-700 hover:text-white';
    } else {
        $target = '/' . str_replace('.php', '', $page);
        return $path === $target ? 'bg-blue-700 text-white' : 'text-blue-100 hover:bg-blue-700 hover:text-white';
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= $pageTitle ?? 'Dashboard' ?> - <?= TOKO_NAMA ?></title>

  <link rel="icon" type="image/x-icon"  href="<?=BASE_URL?>/assets/images/favicon.ico">
  <link rel="icon" type="image/png" sizes="32x32" href="<?=BASE_URL?>/assets/images/favicon-32x32.png">
  <link rel="icon" type="image/png" sizes="16x16" href="<?=BASE_URL?>/assets/images/favicon-16x16.png">

  <script src="https://cdn.tailwindcss.com"></script>
  <script>
    tailwind.config = {
      theme: {
        extend: {
          fontFamily: { sans: ['"Plus Jakarta Sans"', 'sans-serif'] },
          colors: {
            primary: {
              50:'#eff6ff',100:'#dbeafe',200:'#bfdbfe',
              500:'#3b82f6',600:'#2563eb',700:'#1d4ed8',
              800:'#1e40af',900:'#1e3a8a'
            }
          }
        }
      }
    }
  </script>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>

  <style>
    body {
      font-family: 'Plus Jakarta Sans', sans-serif;
    }

    /* ── Sidebar ── */
    .sidebar {
      display: flex;
      flex-direction: column;
      position: fixed;
      top: 0;
      left: 0;
      height: 100dvh;
      width: 16rem;
      z-index: 40;
      /* Tidak ada transition dulu — ditambah via class agar tidak blocking */
      transform: translateX(-100%);
      transition: transform 0.25s ease;
    }

    @media (min-width: 1024px) {
      .sidebar {
        transform: translateX(0) !important;
        pointer-events: auto !important;
      }
    }

    .sidebar.open {
      transform: translateX(0);
    }

    /* Overlay — default tersembunyi, muncul via class */
    #sidebar-overlay {
      display: none;
      position: fixed;
      inset: 0;
      background: rgba(0, 0, 0, 0.5);
      z-index: 30;
      pointer-events: none;
    }
    #sidebar-overlay.active {
      display: block;
      pointer-events: auto;
    }
    @media (min-width: 1024px) {
      #sidebar-overlay {
        display: none !important;
        pointer-events: none !important;
      }
    }

    /* Sidebar nav scroll */
    .sidebar-nav {
      flex: 1;
      overflow-y: auto;
      scrollbar-width: thin;
      scrollbar-color: rgba(255,255,255,0.15) transparent;
    }
    .sidebar-nav::-webkit-scrollbar { width: 4px; }
    .sidebar-nav::-webkit-scrollbar-track { background: transparent; }
    .sidebar-nav::-webkit-scrollbar-thumb {
      background: rgba(255,255,255,0.2);
      border-radius: 4px;
    }

    /* Sidebar footer */
    .sidebar-footer {
      flex-shrink: 0;
      padding-bottom: max(1rem, env(safe-area-inset-bottom));
    }
  </style>

  <?= $extraHead ?? '' ?>
</head>
<body class="bg-gray-50 min-h-screen">

<!-- ============ OVERLAY ============ -->
<div id="sidebar-overlay"></div>

<!-- ============ SIDEBAR ============ -->
<aside class="sidebar bg-primary-900">

  <!-- Logo -->
  <div class="flex-shrink-0 px-5 py-5 border-b border-blue-800">
    <div class="flex items-center gap-3">
      <img
        src="<?= BASE_URL ?>/assets/images/logo.jpeg"
        alt="<?= e(TOKO_NAMA) ?>"
        class="w-9 h-9 object-contain rounded-xl flex-shrink-0"
        onerror="this.style.display='none';this.nextElementSibling.style.display='flex';"
      >
      <div class="w-9 h-9 bg-blue-500 rounded-xl items-center justify-center flex-shrink-0" style="display:none;">
        <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
            d="M19.428 15.428a2 2 0 00-1.022-.547l-2.387-.477a6 6 0 00-3.86.517l-.318.158a6 6 0 01-3.86.517L6.05 15.21a2 2 0 00-1.806.547M8 4h8l-1 1v5.172a2 2 0 00.586 1.414l5 5c1.26 1.26.367 3.414-1.415 3.414H4.828c-1.782 0-2.674-2.154-1.414-3.414l5-5A2 2 0 009 10.172V5L8 4z"/>
        </svg>
      </div>
      <div>
        <p class="text-white font-bold text-sm leading-tight"><?= e(TOKO_NAMA) ?></p>
        <p class="text-blue-300 text-xs">Manajemen Konveksi</p>
      </div>
    </div>
  </div>

  <!-- User Info -->
  <div class="flex-shrink-0 px-5 py-3 border-b border-blue-800">
    <div class="flex items-center gap-2.5">
      <div class="w-8 h-8 rounded-full bg-blue-600 flex items-center justify-center text-white text-sm font-bold flex-shrink-0">
        <?= strtoupper(substr($currentUser['nama'], 0, 1)) ?>
      </div>
      <div class="min-w-0">
        <p class="text-white text-xs font-semibold truncate"><?= e($currentUser['nama']) ?></p>
        <p class="text-blue-300 text-xs capitalize"><?= e($currentUser['role']) ?></p>
      </div>
    </div>
  </div>

  <!-- Navigation -->
  <nav class="sidebar-nav px-3 py-4 space-y-0.5">
    <?php if ($currentUser['role'] === 'staff'): ?>

    <p class="text-blue-400 text-xs font-semibold uppercase tracking-wider px-2 mb-2">Menu Utama</p>

    <a href="<?= BASE_URL ?>/produksi"
       class="flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm font-medium transition-colors <?= isActive('', 'produksi') ?>">
      <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
          d="M19.428 15.428a2 2 0 00-1.022-.547l-2.387-.477a6 6 0 00-3.86.517l-.318.158a6 6 0 01-3.86.517L6.05 15.21a2 2 0 00-1.806.547M8 4h8l-1 1v5.172a2 2 0 00.586 1.414l5 5c1.26 1.26.367 3.414-1.415 3.414H4.828c-1.782 0-2.674-2.154-1.414-3.414l5-5A2 2 0 009 10.172V5L8 4z"/>
      </svg>
      Produksi
    </a>

    <?php else: ?>

    <p class="text-blue-400 text-xs font-semibold uppercase tracking-wider px-2 mb-2">Menu Utama</p>

    <a href="<?= BASE_URL ?>/dashboard"
       class="flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm font-medium transition-colors <?= isActive('dashboard.php') ?>">
      <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
          d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/>
      </svg>
      Dashboard
    </a>

    <a href="<?= BASE_URL ?>/orders"
       class="flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm font-medium transition-colors <?= isActive('', 'orders') ?>">
      <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
          d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/>
      </svg>
      Data Order
    </a>

    <a href="<?= BASE_URL ?>/customers"
       class="flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm font-medium transition-colors <?= isActive('', 'customers') ?>">
      <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
          d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/>
      </svg>
      Pelanggan
    </a>

    <a href="<?= BASE_URL ?>/resellers"
       class="flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm font-medium transition-colors <?= isActive('', 'resellers') ?>">
      <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
          d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"/>
      </svg>
      Reseller
    </a>

    <a href="<?= BASE_URL ?>/calendar"
       class="flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm font-medium transition-colors <?= isActive('', 'calendar') ?>">
      <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
          d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
      </svg>
      Kalender Deadline
    </a>

    <div class="pt-3 mt-3 border-t border-blue-800 space-y-0.5">
      <p class="text-blue-400 text-xs font-semibold uppercase tracking-wider px-2 mb-2">Keuangan</p>

      <a href="<?= BASE_URL ?>/reports"
         class="flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm font-medium transition-colors <?= isActive('', 'reports') ?>">
        <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
            d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/>
        </svg>
        Laporan Keuangan
      </a>

      <a href="<?= BASE_URL ?>/keuangan/kas"
         class="flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm font-medium transition-colors <?= isActive('kas.php', 'keuangan') ?>">
        <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
            d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"/>
        </svg>
        Kas Masuk & Keluar
      </a>

      <a href="<?= BASE_URL ?>/keuangan/gaji"
         class="flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm font-medium transition-colors <?= isActive('gaji.php', 'keuangan') ?>">
        <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
            d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"/>
        </svg>
        Manajemen Gaji
      </a>
    </div>

    <?php endif; ?>
  </nav>

  <!-- Logout -->
  <div class="sidebar-footer px-3 pt-3 border-t border-blue-800">
    <a href="<?= BASE_URL ?>/logout"
       class="flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm font-medium text-blue-200 hover:bg-red-600 hover:text-white transition-colors">
      <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
          d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/>
      </svg>
      Keluar
    </a>
  </div>

</aside>

<!-- ============ MAIN CONTENT ============ -->
<div class="lg:ml-64 flex flex-col min-h-screen">

  <!-- Topbar -->
  <header class="bg-white border-b border-gray-200 px-4 py-3 flex items-center justify-between sticky top-0 z-20">
    <div class="flex items-center gap-3">
      <button id="sidebar-toggle"
              class="lg:hidden p-2 rounded-lg text-gray-500 hover:bg-gray-100"
              aria-label="Buka menu">
        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/>
        </svg>
      </button>
      <div>
        <h1 class="text-base font-bold text-gray-800"><?= $pageTitle ?? 'Dashboard' ?></h1>
        <?php if (!empty($pageBreadcrumb)): ?>
        <p class="text-xs text-gray-400"><?= $pageBreadcrumb ?></p>
        <?php endif; ?>
      </div>
    </div>
    <div class="flex items-center gap-2">
      <span class="text-xs text-gray-500 hidden sm:block"><?= tglPanjang(date('Y-m-d')) ?></span>
    </div>
  </header>

  <!-- Flash Message -->
  <?php if ($flash): ?>
  <div class="mx-4 mt-4" id="flash-msg">
    <?php
    $flashColors = [
      'success' => 'bg-green-50 border-green-200 text-green-800',
      'error'   => 'bg-red-50 border-red-200 text-red-700',
      'info'    => 'bg-blue-50 border-blue-200 text-blue-800',
      'warning' => 'bg-amber-50 border-amber-200 text-amber-800',
    ];
    $cls = $flashColors[$flash['type']] ?? $flashColors['info'];
    ?>
    <div class="flex items-center gap-2 border rounded-lg px-4 py-3 text-sm <?= $cls ?>">
      <svg class="w-4 h-4 flex-shrink-0" fill="currentColor" viewBox="0 0 20 20">
        <path fill-rule="evenodd"
          d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z"
          clip-rule="evenodd"/>
      </svg>
      <?= e($flash['msg']) ?>
      <button onclick="document.getElementById('flash-msg').remove()"
              class="ml-auto opacity-60 hover:opacity-100">✕</button>
    </div>
  </div>
  <?php endif; ?>

  <!-- Page Content -->
  <main class="flex-1 p-4 md:p-6">

  <!-- ============ SIDEBAR SCRIPT ============ -->
  <!-- Diletakkan di sini agar DOM sidebar sudah ada saat script jalan -->
  <script>
  (function () {
    var sidebar  = document.querySelector('.sidebar');
    var overlay  = document.getElementById('sidebar-overlay');
    var toggleBtn = document.getElementById('sidebar-toggle');

    function openSidebar() {
      sidebar.classList.add('open');
      overlay.classList.add('active');
    }

    function closeSidebar() {
      sidebar.classList.remove('open');
      overlay.classList.remove('active');
    }

    // Tombol hamburger
    if (toggleBtn) {
      toggleBtn.addEventListener('click', function () {
        if (sidebar.classList.contains('open')) {
          closeSidebar();
        } else {
          openSidebar();
        }
      });
    }

    // Klik overlay menutup sidebar
    overlay.addEventListener('click', closeSidebar);

    // ✅ Tutup sidebar saat klik link navigasi
    var navLinks = sidebar.querySelectorAll('a[href]');
    navLinks.forEach(function (link) {
      link.addEventListener('click', function () {
        closeSidebar();
      });
    });

    // Resize ke desktop: pastikan sidebar tidak stuck di state open
    window.addEventListener('resize', function () {
      if (window.innerWidth >= 1024) {
        sidebar.classList.remove('open');
        overlay.classList.remove('active');
      }
    });
  })();
  </script>
