<?php
wajibLogin('admin');
wajibPost();
$aksi = masukan($_POST, 'aksi');
$id = (int) masukan($_POST, 'id');

if ($aksi === 'simpan') {
    $d = [masukan($_POST, 'nama'), masukan($_POST, 'telepon'), masukan($_POST, 'alamat')];
    $form = 'pelanggan/form' . ($id ? "?id=$id" : '');
    $e = [];
    if ($d[0] === '') $e[] = 'Nama pelanggan wajib diisi.';
    if (mb_strlen($d[0]) > 150) $e[] = 'Nama maksimal 150 karakter.';
    if (!preg_match('/^[0-9+ ()-]{0,20}$/', $d[1])) $e[] = 'Nomor telepon hanya berisi angka, maksimal 20 karakter.';
    if (mb_strlen($d[2]) > 255) $e[] = 'Alamat maksimal 255 karakter.';
    if ($e) tolak($e, $form);
    if ($id) {
        if (!q('SELECT 1 FROM customers WHERE id = ?', [$id])->fetch()) halamanGalat(404, 'Pelanggan tidak ditemukan.');
        q('UPDATE customers SET nama = ?, telepon = ?, alamat = ? WHERE id = ?', [...$d, $id]);
    } else {
        q('INSERT INTO customers (nama, telepon, alamat) VALUES (?, ?, ?)', $d);
        $id = (int) db()->lastInsertId();
    }
    berhasil('Data pelanggan tersimpan.', "pelanggan/detail?id=$id", ['id' => $id]);
}
if ($aksi === 'hapus') {
    $ke = "pelanggan/detail?id=$id";
    // Semua status order diperiksa, termasuk yang sudah selesai (BUG-02).
    $r = q("SELECT COUNT(*) semua, COALESCE(SUM(status <> 'selesai'), 0) aktif FROM orders WHERE customer_id = ?", [$id])->fetch();
    if ($r['aktif'] > 0) tolak(['Pelanggan tidak dapat dihapus karena masih memiliki pesanan aktif.'], $ke);
    if ($r['semua'] > 0) tolak(['Pelanggan tidak dapat dihapus karena memiliki riwayat pesanan.'], $ke);
    try {
        $n = q('DELETE FROM customers WHERE id = ?', [$id])->rowCount();
    } catch (PDOException $x) {
        if (($x->errorInfo[1] ?? 0) !== 1451) throw $x;
        tolak(['Pelanggan tidak dapat dihapus karena memiliki riwayat pesanan.'], $ke);
    }
    if (!$n) halamanGalat(404, 'Pelanggan tidak ditemukan.');
    berhasil('Pelanggan dihapus.', 'pelanggan');
}
halamanGalat(400, 'Aksi tidak dikenal.');
