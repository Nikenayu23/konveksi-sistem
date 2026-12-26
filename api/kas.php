<?php
$u = wajibLogin('admin');
wajibPost();
$aksi = masukan($_POST, 'aksi');
if ($aksi === 'simpan') {
    $tanggal = masukan($_POST, 'tanggal'); $kategori = masukan($_POST, 'kategori');
    $ket = masukan($_POST, 'keterangan'); $jumlah = uang(masukan($_POST, 'jumlah'));
    $e = [];
    if (!tanggalSah($tanggal)) $e[] = 'Tanggal tidak valid.';
    if ($kategori === '') $e[] = 'Kategori wajib diisi.';
    if (mb_strlen($kategori) > 100) $e[] = 'Kategori maksimal 100 karakter.'; // BUG-09
    if (mb_strlen($ket) > 255) $e[] = 'Keterangan maksimal 255 karakter.';
    if ($jumlah === null || $jumlah <= 0 || $jumlah > MAKS_UANG) $e[] = 'Jumlah harus angka lebih dari 0.';
    if ($e) tolak($e, 'kas/form');
    q("INSERT INTO kas (jenis, kategori, keterangan, jumlah, tanggal, dibuat_oleh) VALUES ('keluar', ?, ?, ?, ?, ?)", [$kategori, $ket, $jumlah, $tanggal, $u['id']]);
    berhasil('Kas keluar tersimpan.', 'kas', ['id' => (int) db()->lastInsertId()]);
}
if ($aksi === 'hapus') {
    $k = q('SELECT * FROM kas WHERE id = ?', [(int) masukan($_POST, 'id')])->fetch();
    if (!$k) halamanGalat(404, 'Catatan kas tidak ditemukan.');
    if ($k['order_id']) tolak(['Catatan kas otomatis dari pesanan tidak dapat dihapus.'], 'kas');
    q('DELETE FROM kas WHERE id = ?', [$k['id']]);
    berhasil('Catatan kas dihapus.', 'kas');
}
halamanGalat(400, 'Aksi tidak dikenal.');
