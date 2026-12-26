<?php
// Admin dan staff. Hanya tahap dan status yang dibaca; data lain, termasuk
// password resi, diabaikan walaupun ikut dikirim.
$u = wajibLogin('admin', 'staff');
wajibPost();
$id = (int) masukan($_POST, 'order_id');
$tahap = masukan($_POST, 'tahap');
$status = masukan($_POST, 'status');
$ke = "produksi/detail?id=$id";
if (!isset(TAHAP[$tahap])) tolak(['Tahap produksi tidak dikenal.'], $ke);
if (!isset(STATUS_TAHAP[$status])) tolak(['Status tahap tidak dikenal.'], $ke);

db()->beginTransaction();
$o = q('SELECT id, tgl_selesai FROM orders WHERE id = ? FOR UPDATE', [$id])->fetch();
if (!$o) halamanGalat(404, 'Pesanan tidak ditemukan.');
q('INSERT INTO order_stages (order_id, tahap, status, diubah_oleh) VALUES (?, ?, ?, ?)
   ON DUPLICATE KEY UPDATE status = VALUES(status), diubah_oleh = VALUES(diubah_oleh)', [$id, $tahap, $status, $u['id']]);
$baru = statusDariTahap(q('SELECT tahap, status FROM order_stages WHERE order_id = ?', [$id])->fetchAll(PDO::FETCH_KEY_PAIR));
q('UPDATE orders SET status = ?, tgl_selesai = ? WHERE id = ?', [$baru, $baru === 'selesai' ? ($o['tgl_selesai'] ?: date('Y-m-d')) : null, $id]);
db()->commit();
berhasil('Tahap ' . TAHAP[$tahap] . ' diperbarui.', $ke, ['status_order' => $baru]);
