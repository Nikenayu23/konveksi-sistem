<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
requireLogin();
requireAdmin();

$pdo       = getDB();
$kodeOrder = generateKodeOrder($pdo);
$customers = $pdo->query("SELECT id, nama FROM customers ORDER BY nama ASC")->fetchAll();
$resellers = $pdo->query("SELECT id, nama FROM resellers ORDER BY nama ASC")->fetchAll();

// Auto-select customer jika ada ?customer_id= di URL
$preselectedCustomer = isset($_GET['customer_id']) ? intval($_GET['customer_id']) : 0;

$pageTitle      = 'Tambah Order Baru';
$pageBreadcrumb = 'Data Order → Tambah Baru';
ob_start();
?>

<style>
/* ═══════════════════════════════════════════════════
   RESET & BASE
═══════════════════════════════════════════════════ */
*, *::before, *::after {
  box-sizing: border-box;
}

/* ═══════════════════════════════════════════════════
   VARIABLES
═══════════════════════════════════════════════════ */
:root {
  --navy:    #1e3a8a;
  --blue:    #2563eb;
  --blue-lt: #eff6ff;
  --blue-bd: #bfdbfe;
  --gray-bd: #e2e8f0;
  --gray-bg: #f8fafc;
  --text:    #0f172a;
  --muted:   #64748b;
  --danger:  #ef4444;
  --orange:  #ea580c;
  --red:     #dc2626;
  --green:   #10b981;
  --radius:  12px;
  --shadow:  0 1px 3px rgba(0,0,0,.07), 0 4px 12px rgba(0,0,0,.05);
}

html {
  scroll-behavior: smooth;
  overflow-x: hidden;
}

body {
  overflow-x: hidden;
  max-width: 100vw;
}

/* ── Page wrapper ────────────────────────────────── */
.oc {
  max-width: 1200px;
  margin: 0 auto;
  padding: 0 16px 24px;
  overflow-x: hidden;
}

@media (max-width: 640px) {
  .oc {
    padding: 0 12px 20px;
  }
}

/* ── Top bar ────────────────────────────────────── */
.oc-topbar {
  display: flex;
  align-items: center;
  justify-content: space-between;
  flex-wrap: wrap;
  gap: 12px;
  margin-bottom: 20px;
}

.oc-topbar-left {
  display: flex;
  flex-direction: column;
  gap: 3px;
  min-width: 0;
}

.oc-topbar-left h1 {
  font-size: clamp(1rem, 5vw, 1.4rem);
  font-weight: 800;
  color: var(--navy);
  margin: 0;
  letter-spacing: -.01em;
  word-break: break-word;
}

.oc-topbar-left p {
  font-size: 0.75rem;
  color: var(--muted);
  margin: 0;
}

.oc-topbar-right {
  display: flex;
  align-items: center;
  gap: 8px;
  flex-wrap: wrap;
  justify-content: flex-end;
}

.kode-chip {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  background: var(--blue-lt);
  border: 1.5px solid var(--blue-bd);
  border-radius: 8px;
  padding: 6px 10px;
  font-size: 0.7rem;
  font-weight: 800;
  color: var(--blue);
  font-family: ui-monospace, monospace;
  letter-spacing: .04em;
  white-space: nowrap;
}

.back-btn {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  font-size: 0.75rem;
  font-weight: 600;
  color: var(--muted);
  text-decoration: none;
  border: 1.5px solid var(--gray-bd);
  border-radius: 8px;
  padding: 6px 10px;
  background: #fff;
  transition: all .15s;
  white-space: nowrap;
}

.back-btn:hover {
  color: var(--navy);
  border-color: var(--blue-bd);
  background: var(--blue-lt);
}

@media (max-width: 640px) {
  .oc-topbar { margin-bottom: 16px; }
  .oc-topbar-right { width: 100%; gap: 6px; }
  .kode-chip, .back-btn { font-size: 0.65rem; padding: 5px 8px; }
}

/* ── Main 2-col layout ──────────────────────────── */
.oc-layout {
  display: grid;
  grid-template-columns: 1fr 300px;
  gap: 16px;
  align-items: start;
  margin-bottom: 20px;
}

@media (max-width: 1024px) {
  .oc-layout {
    grid-template-columns: 1fr 260px;
    gap: 14px;
  }
}

@media (max-width: 768px) {
  .oc-layout {
    grid-template-columns: 1fr;
    gap: 12px;
  }
}

/* ── LEFT COLUMN ────────────────────────────────── */
.oc-left {
  display: flex;
  flex-direction: column;
  gap: 14px;
  min-width: 0;
  overflow: hidden;
}

/* ── RIGHT COLUMN (sidebar) ─────────────────────── */
.oc-right {
  position: sticky;
  top: 16px;
  display: flex;
  flex-direction: column;
  gap: 14px;
  max-height: calc(100vh - 32px);
  overflow-y: auto;
  min-width: 0;
}

.oc-right::-webkit-scrollbar { width: 4px; }
.oc-right::-webkit-scrollbar-track { background: transparent; }
.oc-right::-webkit-scrollbar-thumb { background: rgba(100,116,139,.3); border-radius: 2px; }

@media (max-width: 768px) {
  .oc-right {
    position: static !important;
    max-height: none !important;
    overflow-y: visible !important;
  }
}

/* ── Card base ──────────────────────────────────── */
.card {
  background: #fff;
  border: 1.5px solid var(--gray-bd);
  border-radius: var(--radius);
  box-shadow: var(--shadow);
  overflow: hidden;
  max-width: 100%;
  animation: cardIn .22s ease both;
}

.card:nth-child(1) { animation-delay: .04s; }
.card:nth-child(2) { animation-delay: .08s; }
.card:nth-child(3) { animation-delay: .12s; }
.card:nth-child(4) { animation-delay: .16s; }
.card:nth-child(5) { animation-delay: .20s; }

@keyframes cardIn {
  from { opacity: 0; transform: translateY(6px); }
  to   { opacity: 1; transform: none; }
}

.card-head {
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 14px 16px;
  background: var(--gray-bg);
  border-bottom: 1.5px solid var(--gray-bd);
}

.card-head h3 {
  font-size: 0.75rem;
  font-weight: 800;
  color: var(--navy);
  text-transform: uppercase;
  letter-spacing: .06em;
  margin: 0;
}

.card-head p {
  font-size: 0.7rem;
  color: var(--muted);
  margin: 0;
}

.card-body {
  padding: 16px;
}

@media (max-width: 640px) {
  .card-head { padding: 12px 14px; }
  .card-body { padding: 14px; }
  .card-head h3 { font-size: 0.7rem; }
  .card-head p  { font-size: 0.65rem; }
}

/* Step badge */
.s-badge {
  width: 28px;
  height: 28px;
  border-radius: 50%;
  background: var(--navy);
  color: #fff;
  font-size: 0.7rem;
  font-weight: 900;
  display: flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
}

/* ── Form elements ──────────────────────────────── */
.fl  { display: flex; flex-direction: column; gap: 14px; }

.fg2 { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; }
.fg3 { display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 14px; }
.fspan { grid-column: 1 / -1; }

@media (max-width: 768px) {
  .fg2, .fg3 { grid-template-columns: 1fr; }
}

.lbl {
  display: block;
  font-size: 0.72rem;
  font-weight: 700;
  color: #374151;
  margin-bottom: 6px;
  letter-spacing: .01em;
}
.lbl .req { color: var(--danger); margin-left: 2px; }
.lbl .opt { color: #9ca3af; font-weight: 500; }

.hint {
  font-size: 0.67rem;
  color: #94a3b8;
  margin-top: 4px;
  line-height: 1.4;
}

.inp {
  width: 100%;
  box-sizing: border-box;
  border: 1.5px solid var(--gray-bd);
  border-radius: 9px;
  padding: 9px 12px;
  font-size: 0.85rem;
  color: var(--text);
  background: #fff;
  outline: none;
  transition: border-color .15s, box-shadow .15s;
  -webkit-appearance: none;
  -moz-appearance: none;
  appearance: none;
  max-width: 100%;
}

.inp:focus {
  border-color: var(--blue);
  box-shadow: 0 0 0 3px rgba(37,99,235,.12);
}

.inp[readonly] {
  background: var(--gray-bg);
  color: #94a3b8;
  cursor: not-allowed;
}

textarea.inp {
  resize: vertical;
  min-height: 70px;
}

select.inp {
  background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 24 24' fill='none' stroke='%2364748b' stroke-width='2.5'%3E%3Cpath d='M6 9l6 6 6-6'/%3E%3C/svg%3E");
  background-repeat: no-repeat;
  background-position: right 10px center;
  padding-right: 32px;
}

@media (max-width: 640px) {
  .inp { font-size: 16px; padding: 10px 12px; }
  textarea.inp { min-height: 80px; }
}

/* prefix Rp */
.pfx-wrap { position: relative; }
.pfx-wrap .pfx {
  position: absolute;
  left: 11px;
  top: 50%;
  transform: translateY(-50%);
  font-size: 0.76rem;
  font-weight: 800;
  color: #64748b;
  pointer-events: none;
}
.pfx-wrap .inp { padding-left: 32px; }

/* ── Customer readonly chip ─────────────────────── */
.customer-readonly {
  display: flex;
  align-items: center;
  gap: 8px;
  background: var(--blue-lt);
  border: 1.5px solid var(--blue-bd);
  border-radius: 9px;
  padding: 9px 14px;
}
.customer-readonly .cr-icon {
  width: 28px;
  height: 28px;
  border-radius: 50%;
  background: var(--navy);
  color: #fff;
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 0.7rem;
  font-weight: 800;
  flex-shrink: 0;
}
.customer-readonly .cr-name {
  font-size: 0.85rem;
  font-weight: 700;
  color: var(--navy);
}
.customer-readonly .cr-sub {
  font-size: 0.67rem;
  color: var(--blue);
  margin-top: 1px;
}

/* ── Status toggle ──────────────────────────────── */
.status-row { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; }

.s-opt {
  border: 2px solid var(--gray-bd);
  border-radius: 9px;
  padding: 10px 8px;
  text-align: center;
  cursor: pointer;
  transition: all .15s;
  background: #fff;
  user-select: none;
}
.s-opt:hover { border-color: var(--blue-bd); background: var(--blue-lt); }
.s-opt.on    { border-color: var(--blue); background: var(--blue-lt); }
.s-opt .dot  { width: 8px; height: 8px; border-radius: 50%; margin: 0 auto 5px; }
.s-opt .s-lbl { font-size: 0.69rem; font-weight: 800; color: #374151; }
.s-opt.on .s-lbl { color: var(--blue); }

/* ── Payment Status toggle ──────────────────────── */
.payment-row { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; }

.p-opt {
  border: 2px solid var(--gray-bd);
  border-radius: 9px;
  padding: 10px 8px;
  text-align: center;
  cursor: pointer;
  transition: all .15s;
  background: #fff;
  user-select: none;
}
.p-opt:hover { border-color: var(--gray-bd); background: var(--gray-bg); }
.p-opt.on    { border-color: #10b981; background: #f0fdf4; }
.p-opt .dot  { width: 8px; height: 8px; border-radius: 50%; margin: 0 auto 5px; }
.p-opt .p-lbl { font-size: 0.69rem; font-weight: 800; color: #374151; }
.p-opt.on .p-lbl { color: #10b981; }

/* ── Reseller toggle ────────────────────────────── */
.reseller-row { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; }

.r-opt {
  border: 2px solid var(--gray-bd);
  border-radius: 9px;
  padding: 10px 8px;
  text-align: center;
  cursor: pointer;
  transition: all .15s;
  background: #fff;
  user-select: none;
}
.r-opt:hover { border-color: var(--gray-bd); background: var(--gray-bg); }
.r-opt.on    { border-color: #3b82f6 ; background: #f3f0ff; }
.r-opt .dot  { width: 8px; height: 8px; border-radius: 50%; margin: 0 auto 5px; }
.r-opt .r-lbl { font-size: 0.69rem; font-weight: 800; color: #374151; }
.r-opt.on .r-lbl { color: #3b82f6 ; }

/* ── Size table ─────────────────────────────────── */
.tbl-wrap {
  border: 1.5px solid var(--gray-bd);
  border-radius: 10px;
  overflow-x: auto;
  -webkit-overflow-scrolling: touch;
  max-width: 100%;
}

.sz-tbl {
  width: 100%;
  border-collapse: collapse;
  font-size: 0.8rem;
  min-width: 340px;
}

.sz-tbl thead tr { background: var(--navy); }
.sz-tbl thead th {
  padding: 10px 12px;
  color: #bfdbfe;
  font-size: 0.65rem;
  font-weight: 700;
  letter-spacing: .07em;
  text-transform: uppercase;
  white-space: nowrap;
}
.sz-tbl thead th:first-child  { text-align: left; }
.sz-tbl thead th:not(:first-child) { text-align: center; }
.sz-tbl thead th:last-child   { text-align: right; }

.sz-tbl tbody tr {
  border-bottom: 1px solid #f1f5f9;
  transition: background .1s;
}
.sz-tbl tbody tr:last-child { border-bottom: none; }
.sz-tbl tbody tr:hover      { background: #f0f9ff !important; }
.sz-tbl tbody tr.r-xl2      { background: #fff7ed; }
.sz-tbl tbody tr.r-xl5      { background: #fff1f2; }

.sz-tbl td {
  padding: 9px 12px;
  color: #334155;
  vertical-align: middle;
}
.sz-tbl td:not(:first-child) { text-align: center; }
.sz-tbl td:last-child         { text-align: right; }

.sz-tbl tfoot tr { background: var(--navy); }
.sz-tbl tfoot td {
  padding: 10px 12px;
  color: #93c5fd;
  font-size: 0.72rem;
  font-weight: 800;
}
.sz-tbl tfoot td:not(:first-child) { text-align: center; }
.sz-tbl tfoot td:last-child         { text-align: right; }

.qty-inp {
  width: 60px;
  text-align: center;
  border: 1.5px solid var(--gray-bd);
  border-radius: 7px;
  padding: 6px 4px;
  font-size: 16px;
  color: var(--text);
  background: #fff;
  outline: none;
  transition: border-color .15s, box-shadow .15s;
  box-sizing: border-box;
}
.qty-inp:focus {
  border-color: var(--blue);
  box-shadow: 0 0 0 3px rgba(37,99,235,.12);
}

input[type=number]::-webkit-outer-spin-button,
input[type=number]::-webkit-inner-spin-button {
  -webkit-appearance: none;
  margin: 0;
}
input[type=number] { -moz-appearance: textfield; }

.pill-or {
  display: inline-block;
  padding: 3px 8px;
  border-radius: 20px;
  font-size: 0.65rem;
  font-weight: 700;
  background: #fff7ed;
  color: #c2410c;
  border: 1px solid #fed7aa;
  white-space: nowrap;
}
.pill-rd {
  display: inline-block;
  padding: 3px 8px;
  border-radius: 20px;
  font-size: 0.65rem;
  font-weight: 700;
  background: #fff1f2;
  color: #be123c;
  border: 1px solid #fecdd3;
  white-space: nowrap;
}
.pill-am {
  display: inline-block;
  padding: 3px 8px;
  border-radius: 20px;
  font-size: 0.65rem;
  font-weight: 700;
  background: #fefce8;
  color: #a16207;
  border: 1px solid #fde68a;
  white-space: nowrap;
}
.sz-tbl tbody tr.r-xl1      { background: #fefce8; }
.pill-none { color: #cbd5e1; font-size: 0.75rem; }

.btn-custom-size {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  font-size: 0.7rem;
  font-weight: 700;
  color: var(--blue);
  border: 1.5px solid var(--blue-bd);
  border-radius: 8px;
  padding: 6px 12px;
  background: var(--blue-lt);
  cursor: pointer;
  transition: all .15s;
}
.btn-custom-size:hover { background: #dbeafe; border-color: #93c5fd; }

.sc-legend {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  align-items: center;
  margin-bottom: 14px;
}
.sc-legend span.lbl2 { font-size: 0.68rem; font-weight: 700; color: var(--muted); }

/* ── DP fleksibel (auto 60%, bisa diedit manual) ─── */
.dp-auto-wrap {
  position: relative;
}
.dp-auto-badge {
  position: absolute;
  right: 10px;
  top: 50%;
  transform: translateY(-50%);
  background: #dcfce7;
  color: #16a34a;
  border: 1px solid #bbf7d0;
  border-radius: 6px;
  font-size: 0.6rem;
  font-weight: 800;
  padding: 2px 6px;
  pointer-events: none;
  white-space: nowrap;
  transition: background 0.15s, color 0.15s, border-color 0.15s;
}
.dp-auto-badge.custom {
  background: #eff6ff;
  color: #1d4ed8;
  border-color: #bfdbfe;
}
.dp-auto-wrap .inp {
  padding-right: 64px;
  background: #f0fdf4;
  border-color: #bbf7d0;
  color: #15803d;
  font-weight: 700;
}

/* ── CARD Upload Design ──────────────────────────── */
.upload-zone {
  border: 2px dashed var(--blue-bd);
  border-radius: 10px;
  padding: 28px 20px;
  text-align: center;
  cursor: pointer;
  transition: all .2s;
  background: var(--blue-lt);
  position: relative;
}
.upload-zone:hover {
  border-color: var(--blue);
  background: #dbeafe;
}
.upload-zone.drag-over {
  border-color: var(--blue);
  background: #dbeafe;
  transform: scale(1.01);
}
.upload-zone .uz-icon {
  width: 44px;
  height: 44px;
  background: #fff;
  border: 1.5px solid var(--blue-bd);
  border-radius: 10px;
  display: flex;
  align-items: center;
  justify-content: center;
  margin: 0 auto 10px;
  box-shadow: 0 2px 8px rgba(37,99,235,.1);
}
.upload-zone .uz-title {
  font-size: 0.8rem;
  font-weight: 800;
  color: var(--navy);
  margin-bottom: 4px;
}
.upload-zone .uz-sub {
  font-size: 0.68rem;
  color: var(--muted);
}
.upload-zone input[type=file] {
  position: absolute;
  inset: 0;
  opacity: 0;
  cursor: pointer;
  width: 100%;
  height: 100%;
}

/* Preview grid */
.design-preview-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(100px, 1fr));
  gap: 10px;
  margin-top: 12px;
}
.design-thumb {
  position: relative;
  border-radius: 8px;
  overflow: hidden;
  border: 1.5px solid var(--gray-bd);
  aspect-ratio: 1;
  background: var(--gray-bg);
}
.design-thumb img {
  width: 100%;
  height: 100%;
  object-fit: cover;
}
.design-thumb .dt-del {
  position: absolute;
  top: 4px;
  right: 4px;
  width: 20px;
  height: 20px;
  background: rgba(220,38,38,.85);
  border: none;
  border-radius: 50%;
  cursor: pointer;
  display: flex;
  align-items: center;
  justify-content: center;
  color: #fff;
  font-size: 10px;
  transition: background .15s;
  padding: 0;
}
.design-thumb .dt-del:hover { background: #b91c1c; }
.design-thumb .dt-name {
  position: absolute;
  bottom: 0;
  left: 0;
  right: 0;
  background: rgba(15,23,42,.65);
  color: #e2e8f0;
  font-size: 0.58rem;
  padding: 3px 5px;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.upload-info-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-top: 10px;
  flex-wrap: wrap;
  gap: 6px;
}
.upload-info-row .ui-count {
  font-size: 0.7rem;
  color: var(--muted);
}
.upload-info-row .ui-count strong {
  color: var(--navy);
}
.btn-clear-design {
  font-size: 0.68rem;
  color: var(--danger);
  background: #fff1f2;
  border: 1px solid #fecdd3;
  border-radius: 6px;
  padding: 3px 8px;
  cursor: pointer;
  font-weight: 700;
  transition: all .15s;
}
.btn-clear-design:hover { background: #ffe4e6; }

/* ── RIGHT SIDEBAR ──────────────────────────────── */
.qty-widget {
  background: linear-gradient(135deg, var(--navy) 0%, #1d4ed8 100%);
  border-radius: var(--radius);
  padding: 16px;
}
.qty-widget .qw-title {
  font-size: 0.66rem;
  font-weight: 800;
  color: #93c5fd;
  letter-spacing: .07em;
  text-transform: uppercase;
  margin-bottom: 12px;
}
.qty-widget .qw-big {
  font-size: 1.8rem;
  font-weight: 900;
  color: #fff;
  line-height: 1;
}
.qty-widget .qw-sub {
  font-size: 0.7rem;
  color: #93c5fd;
  margin-top: 3px;
}
.qty-grid {
  display: grid;
  grid-template-columns: repeat(3, 1fr);
  gap: 8px;
  margin-top: 14px;
}
.qty-cell {
  background: rgba(255,255,255,.1);
  border-radius: 8px;
  padding: 8px 6px;
  text-align: center;
}
.qty-cell .qc-lbl {
  font-size: 0.6rem;
  color: #93c5fd;
  font-weight: 600;
  margin-bottom: 3px;
  word-break: break-word;
}
.qty-cell .qc-val {
  font-size: 0.85rem;
  font-weight: 800;
  color: #fff;
}

/* Kalkulasi card */
.calc-widget {
  background: #fff;
  border: 1.5px solid var(--gray-bd);
  border-radius: var(--radius);
  box-shadow: var(--shadow);
  overflow: hidden;
}
.calc-head {
  padding: 12px 16px;
  background: var(--gray-bg);
  border-bottom: 1.5px solid var(--gray-bd);
  font-size: 0.71rem;
  font-weight: 800;
  color: var(--navy);
  text-transform: uppercase;
  letter-spacing: .06em;
  display: flex;
  align-items: center;
  gap: 7px;
}
.calc-body { padding: 14px 16px; }
.calc-row {
  display: flex;
  justify-content: space-between;
  align-items: baseline;
  padding: 5px 0;
}
.calc-row .cl { font-size: 0.73rem; color: var(--muted); }
.calc-row .cv { font-size: 0.76rem; font-weight: 700; color: #334155; }

.calc-row.sep {
  border-top: 1.5px dashed var(--gray-bd);
  margin-top: 8px;
  padding-top: 10px;
}
.calc-row.sep .cl  { font-weight: 700; color: var(--navy); font-size: 0.75rem; }
.calc-row.sep .cv  { color: var(--navy); font-size: 0.83rem; font-weight: 900; }

.calc-row.profit .cl { color: var(--green); font-weight: 700; font-size: 0.75rem; }
.calc-row.profit .cv { color: var(--green); font-size: 0.88rem; font-weight: 900; }

.calc-row.cv-orange .cv { color: var(--orange); }

/* DP baris di kalkulasi */
.calc-row.dp-row .cl { color: var(--green); }
.calc-row.dp-row .cv { color: var(--green); font-weight: 800; }

/* Action bar */
.action-bar {
  background: #fff;
  border: 1.5px solid var(--gray-bd);
  border-radius: var(--radius);
  box-shadow: var(--shadow);
  padding: 14px 16px;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  margin-top: 0;
}

.action-bar .ab-info {
  font-size: 0.72rem;
  color: var(--muted);
  min-width: 0;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}
.action-bar .ab-info strong {
  color: var(--navy);
  font-family: ui-monospace, monospace;
  font-size: .75rem;
}

.ab-btns {
  display: flex;
  gap: 8px;
  align-items: center;
  flex-shrink: 0;
}

.btn-cancel {
  padding: 9px 16px;
  border: 1.5px solid var(--gray-bd);
  border-radius: 9px;
  font-size: 0.76rem;
  font-weight: 700;
  color: var(--muted);
  background: #fff;
  cursor: pointer;
  transition: all .15s;
  text-decoration: none;
  display: inline-block;
  white-space: nowrap;
}
.btn-cancel:hover {
  background: var(--gray-bg);
  border-color: #94a3b8;
  color: #374151;
}

.btn-save {
  padding: 9px 20px;
  background: linear-gradient(135deg, var(--navy) 0%, var(--blue) 100%);
  border: none;
  border-radius: 9px;
  font-size: 0.76rem;
  font-weight: 800;
  color: #fff;
  cursor: pointer;
  display: inline-flex;
  align-items: center;
  gap: 6px;
  box-shadow: 0 4px 14px rgba(29,78,216,.3);
  transition: all .15s;
  letter-spacing: .02em;
  white-space: nowrap;
}
.btn-save:hover {
  box-shadow: 0 6px 20px rgba(29,78,216,.4);
  transform: translateY(-1px);
}
.btn-save:active { transform: none; }

@media (max-width: 640px) {
  .action-bar {
    flex-direction: column;
    align-items: stretch;
    gap: 10px;
    padding: 14px;
  }
  .ab-btns { width: 100%; gap: 8px; }
  .btn-cancel, .btn-save {
    flex: 1;
    justify-content: center;
    padding: 10px 8px;
    font-size: 0.76rem;
  }
}

/* ── Validasi form ── */
.inp.err, .tbl-wrap.err {
  border-color:#e11d48 !important;
  box-shadow:0 0 0 3px rgba(225,29,72,.12) !important;
}
.tbl-wrap.err { border:1.5px solid #e11d48; border-radius:10px; }
.err-msg { color:#e11d48; font-size:.72rem; font-weight:600; margin-top:4px; }
#formToast {
  position:fixed; top:16px; left:50%; transform:translateX(-50%) translateY(-20px);
  z-index:9999; max-width:92vw; width:420px;
  background:#fff1f2; border:1.5px solid #fda4af; color:#9f1239;
  padding:12px 16px; border-radius:12px; font-size:.85rem; font-weight:600;
  box-shadow:0 10px 30px rgba(0,0,0,.15);
  opacity:0; pointer-events:none; transition:all .25s;
}
#formToast.show { opacity:1; transform:translateX(-50%) translateY(0); }
#formToast small { display:block; font-weight:500; margin-top:3px; color:#be123c; }

/* ── Nama Bahan & Kode Warna ── */
.kw-row { display:flex; gap:8px; align-items:center; margin-bottom:8px; }
.kw-row .inp { flex:1; }
.kw-del {
  flex:0 0 auto; width:38px; height:38px; border-radius:10px;
  border:1.5px solid #fecdd3; background:#fff1f2; color:#e11d48;
  font-size:18px; font-weight:700; line-height:1; cursor:pointer;
}
.kw-del:hover { background:#ffe4e6; }
.btn-kw-add {
  display:inline-flex; align-items:center; gap:6px;
  padding:7px 14px; border-radius:10px; cursor:pointer;
  border:1.5px dashed #93c5fd; background:#eff6ff; color:#1d4ed8;
  font-size:.78rem; font-weight:700;
}
.btn-kw-add:hover { background:#dbeafe; }
</style>

<div class="oc">

  <!-- ── Top bar ───────────────────────────────── -->
  <div class="oc-topbar">
    <div class="oc-topbar-left">
      <h1>Tambah Order</h1>
      <p>Lengkapi semua informasi</p>
    </div>
    <div class="oc-topbar-right">
      <div class="kode-chip">
        <svg width="12" height="12" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" d="M7 20l4-16m2 16l4-16M6 9h14M4 15h14"/>
        </svg>
        <?= e($kodeOrder) ?>
      </div>
      <a href="<?= BASE_URL ?>/orders" class="back-btn">
        <svg width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" d="M10 19l-7-7m0 0l7-7m-7 7h18"/>
        </svg>
        Kembali
      </a>
    </div>
  </div>

  <form method="POST" action="<?= BASE_URL ?>/api/order" id="formOrder" enctype="multipart/form-data" novalidate>
    <?= csrfField() ?>
    <input type="hidden" name="action"     value="create">
    <input type="hidden" name="kode_order" value="<?= e($kodeOrder) ?>">
    <input type="hidden" name="size_list"  id="size_list_json" value="[]">
    <input type="hidden" name="qty"        id="qty" value="0">
    <input type="hidden" name="payment_status" id="payment_status" value="dp">
    <input type="hidden" name="reseller_id" id="reseller_id" value="">
    <input type="hidden" name="harga_reseller" id="harga_reseller_hidden" value="">

    <div class="oc-layout">

      <!-- ════ LEFT COLUMN ════ -->
      <div class="oc-left">

        <!-- CARD 1: Informasi Order -->
        <div class="card">
          <div class="card-head">
            <span class="s-badge">1</span>
            <div>
              <h3>Informasi Order</h3>
              <p>Data pelanggan dan produk</p>
            </div>
          </div>
          <div class="card-body">
            <div class="fl">

              <!-- Toggle Tipe Order: Regular vs Reseller -->
              <div>
                <label class="lbl">Tipe Order</label>
                <div class="reseller-row" id="resellerTypeRow">
                  <label class="r-opt on" onclick="setResellerType('regular',this)">
                    <div class="dot" style="background:#3b82f6;"></div>
                    <div class="r-lbl">Order Regular</div>
                    <input type="radio" name="order_type_internal" value="regular" checked style="position:absolute;opacity:0;pointer-events:none;">
                  </label>
                  <label class="r-opt" onclick="setResellerType('reseller',this)">
                    <div class="dot" style="background:#3b82f6 ;"></div>
                    <div class="r-lbl">Order Reseller</div>
                    <input type="radio" name="order_type_internal" value="reseller" style="position:absolute;opacity:0;pointer-events:none;">
                  </label>
                </div>
              </div>

              <!-- Select Reseller (hidden by default) -->
              <div id="reseller-select-wrap" style="display:none;">
                <label class="lbl">Pilih Reseller <span class="req">*</span></label>
                <select id="reseller_select" name="reseller_select" class="inp">
                  <option value="">— Pilih Reseller —</option>
                  <?php foreach ($resellers as $r): ?>
                  <option value="<?= $r['id'] ?>"><?= e($r['nama']) ?></option>
                  <?php endforeach; ?>
                </select>
                <p class="hint">Pilih reseller yang memasukkan order ini</p>
              </div>

              <div>
                <label class="lbl">Pelanggan <span class="req">*</span></label>
                <?php
                  // Cari nama customer yang dipilih (dari URL param)
                  $selectedCustName = '';
                  $selectedCustInitial = '';
                  if ($preselectedCustomer > 0) {
                    foreach ($customers as $c) {
                      if ($c['id'] == $preselectedCustomer) {
                        $selectedCustName = $c['nama'];
                        $selectedCustInitial = mb_strtoupper(mb_substr($c['nama'], 0, 1));
                        break;
                      }
                    }
                  }
                ?>
                <?php if ($preselectedCustomer > 0 && $selectedCustName): ?>
                  <!-- Tampilkan sebagai chip readonly jika datang dari halaman detail pelanggan -->
                  <div class="customer-readonly">
                    <div class="cr-icon"><?= e($selectedCustInitial) ?></div>
                    <div>
                      <div class="cr-name"><?= e($selectedCustName) ?></div>
                    </div>
                  </div>
                  <!-- Hidden input tetap dikirim ke server -->
                  <input type="hidden" name="customer_id" value="<?= $preselectedCustomer ?>">
                <?php else: ?>
                  <!-- Fallback: tampilkan dropdown jika tidak ada customer_id di URL -->
                  <select name="customer_id" required class="inp">
                    <option value="">— Pilih Pelanggan —</option>
                    <?php foreach ($customers as $c): ?>
                    <option value="<?= $c['id'] ?>"><?= e($c['nama']) ?></option>
                    <?php endforeach; ?>
                  </select>
                  <p class="hint">Untuk pengalaman terbaik, buka halaman detail pelanggan lalu klik "Order Baru".</p>
                <?php endif; ?>
              </div>

              <div>
                <label class="lbl">Nama Produk / Jenis Order <span class="req">*</span></label>
                <input type="text" name="nama_produk" required class="inp"
                       placeholder="cth: Seragam Batik Lengan Panjang">
              </div>

              <div>
                <label class="lbl">Deskripsi / Spesifikasi <span class="opt">(opsional)</span></label>
                <textarea name="deskripsi" rows="2" class="inp"
                          placeholder="Warna, bahan, motif, catatan khusus..."></textarea>
              </div>

              <div>
                <label class="lbl">Nama Bahan <span class="opt">(opsional)</span></label>
                <input type="text" name="nama_bahan" maxlength="150" class="inp"
                       placeholder="cth: American Drill, Nagata Drill">
              </div>

              <div>
                <label class="lbl">Kode Warna <span class="opt">(opsional)</span></label>
                <div id="kodeWarnaWrap">
                  <div class="kw-row">
                    <input type="text" name="kode_warna[]" maxlength="60" class="inp"
                           placeholder="cth: Navy 12 / #1E3A8A">
                    <button type="button" class="kw-del" title="Hapus kolom" onclick="removeKodeWarna(this)">×</button>
                  </div>
                </div>
                <button type="button" class="btn-kw-add" onclick="addKodeWarna()">＋ Tambah Kode Warna</button>
                <p class="hint">Klik tambah jika bahan memakai lebih dari satu warna.</p>
              </div>

              <div class="fg3">
                <div>
                  <label class="lbl">Tanggal Masuk <span class="req">*</span></label>
                  <input type="date" name="tgl_masuk" required value="<?= date('Y-m-d') ?>" class="inp">
                </div>
                <div>
                  <label class="lbl">Deadline <span class="req">*</span></label>
                  <input type="date" name="tgl_deadline" required class="inp">
                </div>
                <div>
                  <label class="lbl">Status Awal</label>
                  <div class="status-row" id="statusRow">
                    <label class="s-opt on" onclick="setStatus('pending',this)">
                      <div class="dot" style="background:#f59e0b;"></div>
                      <div class="s-lbl">Pending</div>
                      <input type="radio" name="status" value="pending" checked style="position:absolute;opacity:0;pointer-events:none;">
                    </label>
                    <label class="s-opt" onclick="setStatus('proses',this)">
                      <div class="dot" style="background:#3b82f6;"></div>
                      <div class="s-lbl">Proses</div>
                      <input type="radio" name="status" value="proses" style="position:absolute;opacity:0;pointer-events:none;">
                    </label>
                  </div>
                </div>
              </div>

              <div>
                <label class="lbl">Status Pembayaran <span class="req">*</span></label>
                <div class="payment-row" id="paymentRow">
                  <label class="p-opt on" onclick="setPaymentStatus('dp',this)">
                    <div class="dot" style="background:#10b981;"></div>
                    <div class="p-lbl">DP</div>
                    <input type="radio" name="payment_status" value="dp" checked style="position:absolute;opacity:0;pointer-events:none;">
                  </label>
                  <label class="p-opt" onclick="setPaymentStatus('lunas',this)">
                    <div class="dot" style="background:#10b981;"></div>
                    <div class="p-lbl">Lunas</div>
                    <input type="radio" name="payment_status" value="lunas" style="position:absolute;opacity:0;pointer-events:none;">
                  </label>
                </div>
              </div>

              <div>
                <label class="lbl">Catatan Internal <span class="opt">(opsional)</span></label>
                <textarea name="catatan" rows="2" class="inp"
                          placeholder="Catatan khusus untuk order ini..."></textarea>
              </div>

            </div>
          </div>
        </div>

        <!-- CARD 2: Keuangan -->
        <div class="card">
          <div class="card-head">
            <span class="s-badge">2</span>
            <div>
              <h3>Detail Keuangan</h3>
              <p>Harga jual, HPP, dan uang muka</p>
            </div>
          </div>
          <div class="card-body">
            <div class="fl">

              <!-- Harga Reseller (tampil jika order reseller) -->
              <div id="harga-reseller-wrap" style="display:none;">
                <label class="lbl">Harga Reseller / pcs <span class="req">*</span></label>
                <div class="pfx-wrap">
                  <span class="pfx">Rp</span>
                  <input type="text" id="harga_reseller" name="harga_reseller_input" 
                        placeholder="0" inputmode="numeric" class="inp" 
                        autocomplete="off">
                </div>
                <p class="hint">Harga yang reseller jual ke customer mereka per pcs</p>
              </div>

              <div class="fg3">
                <div>
                  <label class="lbl">Harga Jual / pcs <span class="req">*</span></label>
                  <div class="pfx-wrap">
                    <span class="pfx">Rp</span>
                    <input type="text" id="harga_jual" name="harga_jual" required
                          placeholder="0" inputmode="numeric" class="inp" 
                          autocomplete="off" data-clean="harga_jual_clean">
                  </div>
                  <p class="hint">Harga S–XL, belum termasuk surcharge</p>
                </div>
                <div>
                  <label class="lbl">HPP / pcs <span class="req">*</span></label>
                  <div class="pfx-wrap">
                    <span class="pfx">Rp</span>
                    <input type="text" id="hpp" name="hpp" required
                          placeholder="0" inputmode="numeric" class="inp" 
                          autocomplete="off" data-clean="hpp_clean">
                  </div>
                  <p class="hint">Harga Pokok Produksi per satuan</p>
                </div>

                <div id="dp-field-wrap">
                  <label class="lbl">Perlu Dibayar <span id="dp-pct-label" style="color:#16a34a;font-weight:700;">(60% DP)</span></label>
                  <div class="pfx-wrap dp-auto-wrap">
                    <span class="pfx">Rp</span>
                    <input type="text" id="dp" name="dp"
                          placeholder="0" class="inp" style="padding-left:32px;"
                          inputmode="numeric" oninput="onDpManualInput()" 
                          autocomplete="off" data-clean="dp_clean">
                    <span class="dp-auto-badge" id="dp-badge">60%</span>
                  </div>
                  <p class="hint" id="dp-hint">Dihitung otomatis 60% dari total harga jual</p>
                </div>
              </div>

            </div>
          </div>
        </div>

        <!-- CARD 3: Tabel Ukuran -->
        <div class="card">
          <div class="card-head">
            <span class="s-badge">3</span>
            <div>
              <h3>Rincian Ukuran</h3>
              <p>Isi jumlah per ukuran — surcharge otomatis</p>
            </div>
          </div>
          <div class="card-body">

            <div class="sc-legend">
              <span class="lbl2">Surcharge:</span>
              <span class="pill-am">2XL – 3XL +Rp 5.000</span>
              <span class="pill-or">4XL – 5XL +Rp 10.000</span>
              <span class="pill-rd">6XL ke atas +Rp 15.000</span>
            </div>

            <div class="tbl-wrap">
              <table class="sz-tbl" id="sizeTable">
                <thead>
                  <tr>
                    <th style="text-align:left;width:80px;">Ukuran</th>
                    <th>Qty (pcs)</th>
                    <th>Surcharge</th>
                    <th>Subtotal</th>
                  </tr>
                </thead>
                <tbody id="sizeTbody"></tbody>
                <tfoot>
                  <tr>
                    <td style="text-align:left;">Total</td>
                    <td id="foot-qty">0</td>
                    <td style="color:rgba(147,197,253,.4);">—</td>
                    <td id="foot-surcharge">Rp 0</td>
                  </tr>
                </tfoot>
              </table>
            </div>

            <div style="margin-top:12px;display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
              <button type="button" onclick="tambahCustom()" class="btn-custom-size">
                <svg width="11" height="11" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/>
                </svg>
                Tambah Custom
              </button>
              <span style="font-size:0.65rem;color:#94a3b8;">misal: 7XL, 8XL</span>
            </div>

          </div>
        </div>

        <!-- CARD 4: Upload Design Fix -->
        <div class="card">
          <div class="card-head">
            <span class="s-badge">4</span>
            <div>
              <h3>Upload Design Fix</h3>
              <p>Foto desain yang sudah disetujui customer (JPG/PNG, maks. 5 file)</p>
            </div>
          </div>
          <div class="card-body">

            <div class="upload-zone" id="uploadZone">
              <div class="uz-icon">
                <svg width="20" height="20" fill="none" stroke="#2563eb" stroke-width="2" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                </svg>
              </div>
              <div class="uz-title">Klik atau seret foto desain ke sini</div>
              <div class="uz-sub">Format JPG / PNG · Maksimal 5 file · Max 5MB per file</div>
              <input type="file" name="design_files[]" id="designInput"
                     accept="image/jpeg,image/png"
                     multiple>
            </div>

            <div id="designPreviewGrid" class="design-preview-grid" style="display:none;"></div>

            <div class="upload-info-row" id="uploadInfoRow" style="display:none;">
              <span class="ui-count"><strong id="fileCountTxt">0</strong> file terpilih</span>
              <button type="button" class="btn-clear-design" onclick="clearDesign()">Hapus Semua</button>
            </div>

          </div>
        </div>

      </div><!-- /oc-left -->

      <!-- ════ RIGHT COLUMN (sticky sidebar) ════ -->
      <div class="oc-right">

        <!-- Qty Summary widget -->
        <div class="qty-widget">
          <div class="qw-title">📊 Ringkasan Qty</div>
          <div class="qw-big" id="sw-total-qty">0</div>
          <div class="qw-sub">total pcs</div>
          <div class="qty-grid" id="sw-size-grid"></div>
        </div>

        <!-- Kalkulasi -->
        <div class="calc-widget">
          <div class="calc-head">
            <svg width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" d="M9 7h6m0 10v-3m-3 3h.01M9 17h.01M9 11h.01M12 11h.01M15 11h.01M4 19h16a2 2 0 002-2V7a2 2 0 00-2-2H4a2 2 0 00-2 2v12a2 2 0 002 2z"/>
            </svg>
            Kalkulasi
          </div>
          <div class="calc-body">
            <div class="calc-row">
              <span class="cl">Total Dasar</span>
              <span class="cv" id="prev-jual">Rp 0</span>
            </div>
            <div class="calc-row cv-orange">
              <span class="cl">+ Surcharge</span>
              <span class="cv" id="prev-surcharge">Rp 0</span>
            </div>
            <div class="calc-row sep">
              <span class="cl">Total Jual</span>
              <span class="cv" id="prev-total-jual">Rp 0</span>
            </div>
            <!-- DP row hanya tampil saat payment_status = dp -->
            <div class="calc-row dp-row" id="calc-dp-row" style="margin-top:8px;">
              <span class="cl">💰 DP (60%)</span>
              <span class="cv" id="prev-dp">Rp 0</span>
            </div>
            <div class="calc-row" id="calc-sisa-row">
              <span class="cl">Sisa Bayar</span>
              <span class="cv" id="prev-sisa">Rp 0</span>
            </div>
            <div class="calc-row" style="margin-top:8px;">
              <span class="cl">Total HPP</span>
              <span class="cv" id="prev-hpp">Rp 0</span>
            </div>
            <div class="calc-row profit sep">
              <span class="cl">🟢 Profit</span>
              <span class="cv" id="prev-profit">Rp 0</span>
            </div>
          </div>
        </div>

        <!-- ACTION BAR -->
        <div class="action-bar" id="action-bar">
          <div class="ab-info">
            <strong><?= e($kodeOrder) ?></strong>
            &nbsp;·&nbsp;
            <span id="ab-qty-txt">0 pcs</span>
            &nbsp;·&nbsp;
            <strong id="ab-profit" style="color:#10b981;">Rp 0</strong>
          </div>
          <div class="ab-btns">
            <a href="<?= BASE_URL ?>/orders" class="btn-cancel">Batal</a>
            <button type="submit" class="btn-save">
              <svg width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
              </svg>
              Simpan
            </button>
          </div>
        </div>

      </div><!-- /oc-right -->
    </div><!-- /oc-layout -->

  </form>
</div>

<?php
$content = ob_get_clean();

$extraScript = <<<'SCRIPT'
<script>
// Biaya tambahan ukuran besar: 2XL-3XL = 5.000 | 4XL-5XL = 10.000 | 6XL ke atas = 15.000
function surchargeFor(label) {
  var m = String(label).toUpperCase().match(/^(\d+)XL$/);
  if (!m) return 0;
  var n = parseInt(m[1], 10);
  return n >= 6 ? 15000 : n >= 4 ? 10000 : n >= 2 ? 5000 : 0;
}
var DEFAULT_SIZES = ["XS","S","M","L","XL","2XL","3XL","4XL","5XL","6XL"];
var sizeRows = DEFAULT_SIZES.map(function(s){
  return { label:s, qty:0, surcharge:surchargeFor(s), isCustom:false };
});
var currentPaymentStatus = 'dp'; // default
var currentOrderType = 'regular'; // default

// ✅ HELPER: Format angka dengan separator ribuan Indonesia (display only)
function fmtN(n) { return Math.max(0,n).toLocaleString("id-ID"); }
function fmtRp(n) { return "Rp " + fmtN(n); }

// ✅ HELPER: Ambil nilai BERSIH dari input (hapus format, ambil hanya angka)
function getNum(id) {
  var el = document.getElementById(id);
  if (!el) return 0;
  var raw = (el.value || "0").replace(/\D/g, "");
  return parseInt(raw) || 0;
}

// ✅ PERBAIKAN: attachFmt() hanya untuk DISPLAY, value tetap angka bersih
function attachFmt(id) {
  var el = document.getElementById(id);
  if (!el || el.hasAttribute('readonly')) return;
  
  el.addEventListener("input", function() {
    // Ambil hanya angka dari input
    var raw = this.value.replace(/\D/g, "");
    
    // Format untuk display dengan separator ribuan
    var formatted = raw ? parseInt(raw).toLocaleString("id-ID") : "";
    
    // Update display
    this.value = formatted;
    
    // Trigger compute dengan nilai bersih
    compute();
  });
}

// Attach formatting ke semua input harga
attachFmt("harga_jual");
attachFmt("hpp");
attachFmt("dp");
attachFmt("harga_reseller");

// ✅ Toggle Tipe Order: Regular vs Reseller
function setResellerType(val, el) {
  document.querySelectorAll(".r-opt").forEach(function(e){ e.classList.remove("on"); });
  el.classList.add("on");
  el.querySelector("input[type=radio]").checked = true;
  
  currentOrderType = val;
  updateResellerVisibility();
  compute();
}

function updateResellerVisibility() {
  var resellerSelectWrap = document.getElementById("reseller-select-wrap");
  var hargaResellerWrap = document.getElementById("harga-reseller-wrap");
  var resellerSelect = document.getElementById("reseller_select");
  var hargaResellerInp = document.getElementById("harga_reseller");

  if (currentOrderType === 'reseller') {
    resellerSelectWrap.style.display = '';
    hargaResellerWrap.style.display = '';
    resellerSelect.required = true;
    hargaResellerInp.required = true;
  } else {
    resellerSelectWrap.style.display = 'none';
    hargaResellerWrap.style.display = 'none';
    resellerSelect.required = false;
    hargaResellerInp.required = false;
    resellerSelect.value = '';
    hargaResellerInp.value = '';
    document.getElementById("reseller_id").value = '';
  }
}

// Update reseller_id hidden input saat select berubah
document.getElementById("reseller_select").addEventListener("change", function() {
  document.getElementById("reseller_id").value = this.value;
});

function setStatus(val, el) {
  document.querySelectorAll(".s-opt").forEach(function(e){ e.classList.remove("on"); });
  el.classList.add("on");
  el.querySelector("input[type=radio]").checked = true;
}

// ✅ setPaymentStatus sekarang mengontrol visibilitas DP field
function setPaymentStatus(val, el) {
  document.querySelectorAll(".p-opt").forEach(function(e){ e.classList.remove("on"); });
  el.classList.add("on");
  el.querySelector("input[type=radio]").checked = true;
  document.getElementById("payment_status").value = val;
  currentPaymentStatus = val;
  updateDpVisibility();
  compute();
}

function updateDpVisibility() {
  var dpWrap    = document.getElementById("dp-field-wrap");
  var dpCalcRow = document.getElementById("calc-dp-row");
  var sisaRow   = document.getElementById("calc-sisa-row");
  var dpInp     = document.getElementById("dp");

  if (currentPaymentStatus === 'lunas') {
    dpWrap.style.display    = 'none';
    dpCalcRow.style.display = 'none';
    sisaRow.style.display   = 'none';
    dpInp.value = '0';
  } else {
    dpWrap.style.display    = '';
    dpCalcRow.style.display = '';
    sisaRow.style.display   = '';
  }
}

function renderTable() {
  var tbody = document.getElementById("sizeTbody");
  tbody.innerHTML = "";
  sizeRows.forEach(function(row, idx) {
    var sub = row.qty * row.surcharge;
    var sc = row.surcharge > 0
      ? '<span class="'+(row.surcharge>=15000?"pill-rd":row.surcharge>=10000?"pill-or":"pill-am")+'">+Rp '+fmtN(row.surcharge)+'</span>'
      : '<span class="pill-none">—</span>';
    var subTxt = sub > 0
      ? '<strong style="color:'+(row.surcharge>=15000?"#be123c":row.surcharge>=10000?"#c2410c":"#a16207")+'">'+fmtRp(sub)+'</strong>'
      : '<span style="color:#cbd5e1">—</span>';
    var rowCls = row.surcharge>=15000 ? "r-xl5" : row.surcharge>=10000 ? "r-xl2" : row.surcharge>0 ? "r-xl1" : "";
    var del = row.isCustom
      ? '<button type="button" onclick="delRow('+idx+')" style="margin-left:6px;background:none;border:none;cursor:pointer;color:#f87171;padding:0;line-height:1;"><svg width="12" height="12" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg></button>'
      : "";
    tbody.insertAdjacentHTML("beforeend",
      '<tr class="'+rowCls+'">'+
        '<td><span style="font-weight:800;color:#1e3a8a;">'+row.label+'</span>'+del+'</td>'+
        '<td><input type="number" min="0" value="'+row.qty+'" class="qty-inp" oninput="setQty('+idx+',this.value)" placeholder="0"></td>'+
        '<td>'+sc+'</td>'+
        '<td>'+subTxt+'</td>'+
      '</tr>'
    );
  });
  compute();
}

function setQty(idx, v) {
  sizeRows[idx].qty = parseInt(v)||0;
  compute();
  renderSideQty();
  buildJson();
}

function delRow(idx) {
  sizeRows.splice(idx,1);
  renderTable();
}

function tambahCustom() {
  var lbl = prompt("Masukkan nama ukuran (cth: 7XL):");
  if (!lbl || !lbl.trim()) return;
  var l = lbl.trim().toUpperCase();
  if (sizeRows.find(function(r){ return r.label===l; })) {
    alert("Ukuran "+l+" sudah ada!"); return;
  }
  var sc = surchargeFor(l);
  sizeRows.push({ label:l, qty:0, surcharge:sc, isCustom:true });
  renderTable();
}

function updateFoot() {
  var tq = sizeRows.reduce(function(s,r){ return s+r.qty; }, 0);
  var ts = sizeRows.reduce(function(s,r){ return s+r.qty*r.surcharge; }, 0);
  document.getElementById("foot-qty").textContent = tq+" pcs";
  document.getElementById("foot-surcharge").textContent = fmtRp(ts);
  document.getElementById("qty").value = tq;
}

function renderSideQty() {
  var grid = document.getElementById("sw-size-grid");
  var tq = sizeRows.reduce(function(s,r){ return s+r.qty; }, 0);
  document.getElementById("sw-total-qty").textContent = tq;
  document.getElementById("ab-qty-txt").textContent   = tq+" pcs";
  var filled = sizeRows.filter(function(r){ return r.qty>0; });
  if (filled.length===0) { grid.innerHTML=""; return; }
  grid.innerHTML = filled.slice(0,6).map(function(r){
    return '<div class="qty-cell"><div class="qc-lbl">'+r.label+'</div><div class="qc-val">'+r.qty+'</div></div>';
  }).join("");
}

var dpIsManual = false; // track apakah DP sudah diedit manual

// ✅ FIX: onDpManualInput() - hapus bagian yang meformat ulang
function onDpManualInput() {
  var dpInp     = document.getElementById("dp");
  var badge     = document.getElementById("dp-badge");
  var hint      = document.getElementById("dp-hint");
  var pctLabel  = document.getElementById("dp-pct-label");

  var qty       = sizeRows.reduce(function(s,r){ return s+r.qty; }, 0);
  var surcharge = sizeRows.reduce(function(s,r){ return s+r.qty*r.surcharge; }, 0);
  var harga     = getNum("harga_jual");
  var totalJual = harga * qty + surcharge;

  // ✅ Baca nilai bersih dari input
  var dpVal = getNum("dp");

  var pct   = totalJual > 0 ? (dpVal / totalJual * 100) : 0;
  var isAuto = Math.abs(pct - 60) < 0.1;

  dpIsManual = !isAuto;

  var pctStr = pct % 1 === 0 ? pct.toFixed(0) : pct.toFixed(1);
  badge.textContent = pctStr + "%";
  pctLabel.textContent = "(" + pctStr + "% DP)";

  if (isAuto) {
    badge.className = "dp-auto-badge";
    badge.style.cursor = "";
    badge.style.pointerEvents = "none";
    badge.onclick = null;
    hint.textContent = "Dihitung otomatis 60% dari total harga jual";
  } else {
    badge.className = "dp-auto-badge custom";
    badge.style.cursor = "pointer";
    badge.style.pointerEvents = "auto";
    badge.onclick = function(){ resetDpToAuto(); };
    hint.textContent = "Diubah manual — klik badge untuk reset ke 60%";
  }

  computeFromDp(dpVal);
}

function resetDpToAuto() {
  dpIsManual = false;

  var qty       = sizeRows.reduce(function(s,r){ return s+r.qty; }, 0);
  var surcharge = sizeRows.reduce(function(s,r){ return s+r.qty*r.surcharge; }, 0);
  var harga     = getNum("harga_jual");
  var totalJual = harga * qty + surcharge;
  var dpVal     = Math.round(totalJual * 0.6);

  var dpInp    = document.getElementById("dp");
  var badge    = document.getElementById("dp-badge");
  var hint     = document.getElementById("dp-hint");
  var pctLabel = document.getElementById("dp-pct-label");

  // ✅ Set display dengan format, value akan bersih saat submit
  if (dpInp) dpInp.value = dpVal > 0 ? dpVal.toLocaleString("id-ID") : "";

  badge.textContent    = "60%";
  badge.className      = "dp-auto-badge";
  badge.style.cursor   = "";
  badge.style.pointerEvents = "none";
  badge.onclick        = null;

  hint.textContent     = "Dihitung otomatis 60% dari total harga jual";
  pctLabel.textContent = "(60% DP)";

  computeFromDp(dpVal);
}

function computeFromDp(dpVal) {
  var qty       = sizeRows.reduce(function(s,r){ return s+r.qty; }, 0);
  var surcharge = sizeRows.reduce(function(s,r){ return s+r.qty*r.surcharge; }, 0);
  var harga     = getNum("harga_jual");
  var hpp       = getNum("hpp");
  var dasar     = harga * qty;
  var totalJual = dasar + surcharge;
  var totalHpp  = hpp * qty;
  var profit    = totalJual - totalHpp;
  var sisa      = totalJual - dpVal;

  document.getElementById("prev-jual").textContent       = fmtRp(dasar);
  document.getElementById("prev-surcharge").textContent  = fmtRp(surcharge);
  document.getElementById("prev-total-jual").textContent = fmtRp(totalJual);
  document.getElementById("prev-hpp").textContent        = fmtRp(totalHpp);
  document.getElementById("prev-sisa").textContent       = fmtRp(Math.max(0, sisa));
  document.getElementById("prev-profit").textContent     = fmtRp(profit);
  document.getElementById("ab-profit").textContent       = fmtRp(profit);
  document.getElementById("prev-dp").textContent         = fmtRp(dpVal);
}

function compute() {
  updateFoot();
  renderSideQty();
  var qty       = sizeRows.reduce(function(s,r){ return s+r.qty; }, 0);
  var surcharge = sizeRows.reduce(function(s,r){ return s+r.qty*r.surcharge; }, 0);
  var harga     = getNum("harga_jual");
  var hpp       = getNum("hpp");
  var dasar     = harga * qty;
  var totalJual = dasar + surcharge;
  var totalHpp  = hpp * qty;
  var profit    = totalJual - totalHpp;

  var dpVal = 0;
  if (currentPaymentStatus === 'dp') {
    if (!dpIsManual) {
      // Auto 60%: update nilai input juga
      dpVal = Math.round(totalJual * 0.6);
      var dpInp = document.getElementById("dp");
      if (dpInp) dpInp.value = dpVal > 0 ? dpVal.toLocaleString("id-ID") : "";
    } else {
      // Manual: ambil nilai yang sudah diketik user
      dpVal = getNum("dp");
    }
  }

  computeFromDp(dpVal);
}

function buildJson() {
  var d = sizeRows.filter(function(r){ return r.qty>0; }).map(function(r){
    return { size:r.label, qty:r.qty, surcharge:r.surcharge };
  });
  document.getElementById("size_list_json").value = JSON.stringify(d);
}

// ✅ PENTING: Clean number inputs sebelum submit
function cleanNumberInputs() {
  var fields = ['harga_jual', 'hpp', 'dp', 'harga_reseller'];
  fields.forEach(function(id) {
    var el = document.getElementById(id);
    if (el) {
      // Ambil hanya angka, hapus format
      var clean = parseInt((el.value || "0").replace(/\D/g, "")) || 0;
      // Buat input hidden untuk value bersih yang akan dikirim
      var hidden = document.createElement("input");
      hidden.type = "hidden";
      hidden.name = id;
      hidden.value = clean;
      el.parentElement.appendChild(hidden);
    }
  });
  
  // Set nilai harga_reseller hidden input
  var hargaResellerVal = getNum("harga_reseller");
  document.getElementById("harga_reseller_hidden").value = hargaResellerVal;
}

// ── Validasi kolom wajib: tandai merah + scroll ke kolom yang kosong ──
var formToastTimer;
function showFormToast(count, names) {
  var t = document.getElementById("formToast");
  if (!t) {
    t = document.createElement("div"); t.id = "formToast";
    document.body.appendChild(t);
  }
  t.innerHTML = "⚠️ " + count + " kolom belum terisi<small>" + names.join(", ") + "</small>";
  t.classList.add("show");
  clearTimeout(formToastTimer);
  formToastTimer = setTimeout(function(){ t.classList.remove("show"); }, 4500);
}
function clearFormErrors() {
  document.querySelectorAll(".err-msg").forEach(function(n){ n.remove(); });
  document.querySelectorAll(".err").forEach(function(n){ n.classList.remove("err"); });
}
function markError(el, msg, anchor) {
  el.classList.add("err");
  var p = document.createElement("p");
  p.className = "err-msg"; p.textContent = msg;
  var host = anchor || el.closest(".pfx-wrap") || el;
  host.insertAdjacentElement("afterend", p);
}
function validateOrderForm() {
  clearFormErrors();
  var form = document.getElementById("formOrder");
  var errs = []; // {el, label, msg, anchor}
  function empty(el){ return !el || !String(el.value || "").trim(); }
  function add(el, label, msg, anchor){ if (el) errs.push({el:el, label:label, msg:msg, anchor:anchor}); }

  var cust = form.querySelector('select[name="customer_id"]');
  if (cust && empty(cust)) add(cust, "Pelanggan", "Pilih pelanggan terlebih dahulu.");

  var nama = form.querySelector('[name="nama_produk"]');
  if (empty(nama)) add(nama, "Nama Produk", "Nama produk wajib diisi.");

  var tglM = form.querySelector('[name="tgl_masuk"]');
  if (empty(tglM)) add(tglM, "Tanggal Masuk", "Tanggal masuk wajib diisi.");

  var tglD = form.querySelector('[name="tgl_deadline"]');
  if (empty(tglD)) add(tglD, "Deadline", "Deadline wajib diisi.");

  if (currentOrderType === "reseller") {
    var rs = document.getElementById("reseller_select");
    if (empty(rs)) add(rs, "Reseller", "Pilih reseller.");
    var hr = document.getElementById("harga_reseller");
    if (!hr || getNum("harga_reseller") <= 0) add(hr, "Harga Reseller", "Harga reseller wajib diisi.");
  }

  var totalQty = sizeRows.reduce(function(a,r){ return a + (r.qty||0); }, 0);
  if (totalQty <= 0) {
    var tw = document.getElementById("sizeTable").closest(".tbl-wrap") || document.getElementById("sizeTable");
    add(tw, "Qty Ukuran", "Isi qty minimal pada satu ukuran.", tw);
  }

  var hj = document.getElementById("harga_jual");
  if (getNum("harga_jual") <= 0) add(hj, "Harga Jual", "Harga jual wajib diisi.");
  var hp = document.getElementById("hpp");
  if (empty(hp)) add(hp, "HPP", "HPP wajib diisi (isi 0 jika tidak ada).");

  if (!errs.length) return true;

  // urutkan sesuai posisi di halaman
  errs.sort(function(a,b){
    return (a.el.compareDocumentPosition(b.el) & Node.DOCUMENT_POSITION_FOLLOWING) ? -1 : 1;
  });
  errs.forEach(function(x){ markError(x.el, x.msg, x.anchor); });
  showFormToast(errs.length, errs.map(function(x){ return x.label; }));

  var first = errs[0].el;
  first.scrollIntoView({ behavior: "smooth", block: "center" });
  if (typeof first.focus === "function" && first.tagName !== "DIV") {
    setTimeout(function(){ try { first.focus({ preventScroll: true }); } catch(_) {} }, 350);
  }
  return false;
}
// Hilangkan tanda error saat kolom diisi
document.getElementById("formOrder").addEventListener("input", function(e){
  var el = e.target; if (!el.classList || !el.classList.contains("err")) return;
  el.classList.remove("err");
  var host = el.closest(".pfx-wrap") || el, n = host.nextElementSibling;
  if (n && n.classList.contains("err-msg")) n.remove();
});
document.getElementById("formOrder").addEventListener("change", function(e){
  var el = e.target; if (!el.classList || !el.classList.contains("err")) return;
  el.classList.remove("err");
  var host = el.closest(".pfx-wrap") || el, n = host.nextElementSibling;
  if (n && n.classList.contains("err-msg")) n.remove();
});
// Hapus tanda error pada tabel ukuran begitu qty terisi
document.getElementById("sizeTbody").addEventListener("input", function(){
  var w = document.querySelector(".tbl-wrap.err");
  if (!w) return;
  w.classList.remove("err");
  var n = w.nextElementSibling; if (n && n.classList.contains("err-msg")) n.remove();
});

document.getElementById("formOrder").addEventListener("submit", function(e) {
  // ── Validasi semua kolom wajib ──
  if (!validateOrderForm()) { e.preventDefault(); return; }

  // ✅ Bersihkan input sebelum submit
  cleanNumberInputs();
  
  var qty       = sizeRows.reduce(function(s,r){ return s+r.qty; }, 0);
  var surcharge = sizeRows.reduce(function(s,r){ return s+r.qty*r.surcharge; }, 0);
  var harga     = getNum("harga_jual");
  var totalJual = harga * qty + surcharge;
  var add = function(n,v){
    var i=document.createElement("input"); i.type="hidden"; i.name=n; i.value=v; this.appendChild(i);
  }.bind(this);
  add("total_harga_computed", totalJual);
  add("total_surcharge", surcharge);
  buildJson();
});

// ── Upload design handler ────────────────────────────
var selectedFiles = [];

document.getElementById("designInput").addEventListener("change", function(e) {
  handleFiles(Array.from(e.target.files));
});

var uploadZone = document.getElementById("uploadZone");
uploadZone.addEventListener("dragover", function(e) {
  e.preventDefault();
  uploadZone.classList.add("drag-over");
});
uploadZone.addEventListener("dragleave", function() {
  uploadZone.classList.remove("drag-over");
});
uploadZone.addEventListener("drop", function(e) {
  e.preventDefault();
  uploadZone.classList.remove("drag-over");
  var files = Array.from(e.dataTransfer.files).filter(function(f){
    return f.type === "image/jpeg" || f.type === "image/png";
  });
  handleFiles(files);
});

function handleFiles(newFiles) {
  var MAX_FILES = 5;
  var MAX_SIZE  = 5 * 1024 * 1024; // 5MB
  newFiles.forEach(function(f) {
    if (selectedFiles.length >= MAX_FILES) {
      alert("Maksimal 5 file design!"); return;
    }
    if (f.size > MAX_SIZE) {
      alert(f.name + " terlalu besar (maks 5MB)!"); return;
    }
    selectedFiles.push(f);
  });
  renderPreviews();
}

function renderPreviews() {
  var grid    = document.getElementById("designPreviewGrid");
  var infoRow = document.getElementById("uploadInfoRow");
  var countTx = document.getElementById("fileCountTxt");

  if (selectedFiles.length === 0) {
    grid.style.display    = "none";
    infoRow.style.display = "none";
    return;
  }

  grid.style.display    = "";
  infoRow.style.display = "";
  countTx.textContent   = selectedFiles.length;
  grid.innerHTML        = "";

  selectedFiles.forEach(function(f, idx) {
    var reader = new FileReader();
    reader.onload = function(e) {
      var thumb = document.createElement("div");
      thumb.className = "design-thumb";
      thumb.innerHTML =
        '<img src="'+e.target.result+'" alt="'+f.name+'">' +
        '<button type="button" class="dt-del" onclick="removeFile('+idx+')" title="Hapus">✕</button>' +
        '<div class="dt-name">'+f.name+'</div>';
      grid.appendChild(thumb);
    };
    reader.readAsDataURL(f);
  });
}

function removeFile(idx) {
  selectedFiles.splice(idx, 1);
  renderPreviews();
}

function clearDesign() {
  selectedFiles = [];
  document.getElementById("designInput").value = "";
  renderPreviews();
}

// Sebelum submit, isi ulang input file dengan selectedFiles
document.getElementById("formOrder").addEventListener("submit", function(e) {
  if (selectedFiles.length > 0 && window.DataTransfer) {
    var dt = new DataTransfer();
    selectedFiles.forEach(function(f){ dt.items.add(f); });
    document.getElementById("designInput").files = dt.files;
  }
}, true);

// ── Init ────────────────────────────────────────────
renderTable();
renderSideQty();
updateDpVisibility();
updateResellerVisibility();

/* Pindah action bar sesuai ukuran layar */
(function() {
  var bar      = document.getElementById('action-bar');
  var ocLeft   = document.querySelector('.oc-left');
  var ocRight  = document.querySelector('.oc-right');
  var BREAKPT  = 768;

  function moveBar() {
    if (window.innerWidth > BREAKPT) {
      if (bar.parentElement !== ocLeft) ocLeft.appendChild(bar);
    } else {
      if (bar.parentElement !== ocRight) ocRight.appendChild(bar);
    }
  }

  moveBar();
  window.addEventListener('resize', moveBar);
})();

// ── Kode Warna dinamis ──
function addKodeWarna(val) {
  var wrap = document.getElementById("kodeWarnaWrap");
  var row  = document.createElement("div");
  row.className = "kw-row";
  var inp = document.createElement("input");
  inp.type = "text"; inp.name = "kode_warna[]"; inp.maxLength = 60;
  inp.className = "inp"; inp.placeholder = "Kode warna berikutnya";
  if (val) inp.value = val;
  var del = document.createElement("button");
  del.type = "button"; del.className = "kw-del"; del.title = "Hapus kolom";
  del.textContent = "×";
  del.onclick = function(){ removeKodeWarna(del); };
  row.appendChild(inp); row.appendChild(del);
  wrap.appendChild(row);
  inp.focus();
}
function removeKodeWarna(btn) {
  var wrap = document.getElementById("kodeWarnaWrap");
  var row  = btn.closest(".kw-row");
  if (wrap.children.length <= 1) { row.querySelector("input").value = ""; return; }
  row.remove();
}
</script>
SCRIPT;

require_once __DIR__ . '/../../includes/header.php';
echo $content;
require_once __DIR__ . '/../../includes/footer.php';
?>