<!doctype html>
<html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($judul) ?> | Affortebel Konveksi</title><link rel="stylesheet" href="<?= url('assets/style.css') ?>"></head><body>
<?php $u = pengguna(); if ($u): ?>
<div class="berlogin"><header class="atas"><a class="merek" href="<?= url() ?>">Affortebel<small>Konveksi</small></a><nav>
<?php $menu = ['' => 'Dasbor'] + ($u['role'] === 'admin' ? ['pelanggan' => 'Pelanggan', 'pesanan' => 'Pesanan'] : []) + ['produksi' => 'Produksi'] + ($u['role'] === 'admin' ? ['kas' => 'Kas'] : []);
foreach ($menu as $m => $n): ?><a href="<?= url($m) ?>"<?= $aktif === $m ? ' class="aktif" aria-current="page"' : '' ?>><?= $n ?></a><?php endforeach ?></nav>
<form method="post" action="<?= url('logout') ?>" class="keluar"><?= inputCsrf() ?><span><?= e($u['nama']) ?><br><?= e($u['role']) ?></span><button class="tipis">Keluar</button></form></header>
<?php endif ?><main<?= $aktif === 'gerbang' ? ' class="gerbang"' : '' ?>>
<?php if ($f = $_SESSION['flash'] ?? null): unset($_SESSION['flash']); ?><div class="pesan <?= $f[0] ?>" role="status"><?php foreach ($f[1] as $p): ?><p><?= e($p) ?></p><?php endforeach ?></div><?php endif ?>
