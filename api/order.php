<?php
$u = wajibLogin('admin');
wajibPost();
$aksi = masukan($_POST, 'aksi');
$id = (int) masukan($_POST, 'id');

/** Kas otomatis: keuntungan dicatat satu kali saat order lunas. */
function sinkronKas(int $id, int $oleh): void
{
    $o = q('SELECT * FROM orders WHERE id = ?', [$id])->fetch();
    $ada = q('SELECT id FROM kas WHERE order_id = ?', [$id])->fetch();
    $untung = $o['total_harga'] - $o['hpp'] * $o['qty'];
    if ($o['payment_status'] !== 'lunas' || $untung == 0) {
        q('DELETE FROM kas WHERE order_id = ?', [$id]);
        return;
    }
    $isi = [$untung > 0 ? 'masuk' : 'keluar', $untung > 0 ? 'Profit Order' : 'Rugi Order', 'Order ' . $o['kode_order'], abs($untung)];
    if ($ada) q('UPDATE kas SET jenis = ?, kategori = ?, keterangan = ?, jumlah = ? WHERE id = ?', [...$isi, $ada['id']]);
    else q('INSERT INTO kas (jenis, kategori, keterangan, jumlah, tanggal, order_id, dibuat_oleh) VALUES (?, ?, ?, ?, ?, ?, ?)', [...$isi, date('Y-m-d'), $id, $oleh]);
}
function kodeBaru(): string
{
    $awal = 'ORD-' . date('Y') . '-';
    $n = (int) q("SELECT COALESCE(MAX(CAST(SUBSTRING(kode_order, 10) AS UNSIGNED)), 0) FROM orders WHERE kode_order LIKE ?", [$awal . '%'])->fetchColumn();
    return $awal . str_pad((string) ($n + 1), 3, '0', STR_PAD_LEFT);
}
/** Menyimpan gambar desain dengan nama acak. Jenis berkas dilihat dari isinya. */
function simpanDesain(array &$e): ?string
{
    $f = $_FILES['desain'] ?? null;
    if (!$f || is_array($f['error']) || $f['error'] === UPLOAD_ERR_NO_FILE) return null;
    if ($f['error'] !== UPLOAD_ERR_OK || $f['size'] > 2 * 1024 * 1024) { $e[] = 'Gambar desain gagal diunggah. Ukuran maksimal 2 MB.'; return null; }
    $jenis = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'];
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    $akhiran = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
    if (!isset($jenis[$mime]) || !in_array($akhiran, ['png', 'jpg', 'jpeg', 'webp'], true) || !@getimagesize($f['tmp_name'])) { $e[] = 'Desain harus berupa gambar PNG, JPG, atau WebP.'; return null; }
    if ($e) return null;
    $nama = bin2hex(random_bytes(16)) . '.' . $jenis[$mime];
    if (!move_uploaded_file($f['tmp_name'], __DIR__ . '/../uploads/' . $nama)) throw new RuntimeException('Folder uploads tidak dapat ditulisi');
    return $nama;
}

if ($aksi === 'simpan') {
    $form = 'pesanan/form' . ($id ? "?id=$id" : '');
    $lama = $id ? q('SELECT * FROM orders WHERE id = ?', [$id])->fetch() : null;
    if ($id && !$lama) halamanGalat(404, 'Pesanan tidak ditemukan.');
    $angka = fn($k) => uang(masukan($_POST, $k) === '' ? '0' : masukan($_POST, $k));
    $d = [
        'customer_id' => (int) masukan($_POST, 'customer_id'), 'nama_produk' => masukan($_POST, 'nama_produk'),
        'nama_bahan' => masukan($_POST, 'nama_bahan'), 'kode_warna' => masukan($_POST, 'kode_warna'),
        'qty' => ctype_digit(masukan($_POST, 'qty')) ? (int) masukan($_POST, 'qty') : 0,
        'hpp' => $angka('hpp'), 'harga_jual' => $angka('harga_jual'), 'dp' => $angka('dp'),
        'is_reseller' => masukan($_POST, 'is_reseller') === '1' ? 1 : 0, 'harga_reseller' => $angka('harga_reseller'),
        'status' => $id ? ($lama['status'] === 'selesai' ? 'proses' : $lama['status']) : (masukan($_POST, 'status') ?: 'pending'),
        'tgl_masuk' => masukan($_POST, 'tgl_masuk'), 'tgl_deadline' => masukan($_POST, 'tgl_deadline'),
    ];
    if (!$d['is_reseller']) $d['harga_reseller'] = null;
    // Biaya tambahan ukuran: satu baris per ukuran.
    $e = []; $ukuran = []; $surcharge = 0; $jumlahUkuran = 0;
    $kolom = fn($k) => is_array($_POST[$k] ?? null) ? array_values($_POST[$k]) : [];
    [$uN, $uQ, $uB] = [$kolom('ukuran'), $kolom('ukuran_qty'), $kolom('ukuran_biaya')];
    foreach (array_slice($uN, 0, 20) as $i => $n) {
        $n = is_string($n) ? trim($n) : '';
        if ($n === '') continue;
        $jq = is_string($uQ[$i] ?? null) && ctype_digit($uQ[$i]) ? (int) $uQ[$i] : 0;
        $b = is_string($uB[$i] ?? null) ? uang(trim($uB[$i])) : null;
        if (mb_strlen($n) > 10 || $jq < 1 || $jq > 100000 || $b === null || $b < 0 || $b > MAKS_UANG) { $e[] = 'Biaya tambahan ukuran belum lengkap atau tidak valid.'; continue; }
        $ukuran[] = [$n, $jq, $b];
        $surcharge += $jq * $b; $jumlahUkuran += $jq;
    }
    if ($jumlahUkuran > $d['qty']) $e[] = 'Jumlah pada biaya tambahan ukuran melebihi jumlah pesanan.';
    $harga = $d['is_reseller'] ? $d['harga_reseller'] : $d['harga_jual'];
    $total = (int) $harga * $d['qty'] + $surcharge;
    $e = array_merge(validasiOrder($d, $total), $e);
    if (!q('SELECT 1 FROM customers WHERE id = ?', [$d['customer_id']])->fetch()) $e[] = 'Pilih pelanggan yang terdaftar.';
    $desain = simpanDesain($e);
    if ($e) tolak($e, $form);

    $d['status'] = $id ? $lama['status'] : 'pending';
    $d += ['total_surcharge' => $surcharge, 'total_harga' => $total, 'payment_status' => statusBayar($d['dp'], $total)];
    if ($desain) $d['desain'] = $desain;
    $resi = masukan($_POST, 'password_resi');
    if ($resi !== '') $d['password_resi'] = password_hash($resi, PASSWORD_DEFAULT);
    elseif (masukan($_POST, 'hapus_password_resi') === '1') $d['password_resi'] = null;

    if (!$id) {
        $d['token'] = bin2hex(random_bytes(16));
        $minta = masukan($_POST, 'kode_order');
        $d['kode_order'] = preg_match('/^ORD-\d{4}-\d{3,6}$/', $minta) && !q('SELECT 1 FROM orders WHERE kode_order = ?', [$minta])->fetch() ? $minta : kodeBaru();
    }
    for ($coba = 1; ; $coba++) {
        db()->beginTransaction();
        try {
            $k = array_keys($d);
            if ($id) {
                q('UPDATE orders SET ' . implode(', ', array_map(fn($x) => "$x = ?", $k)) . ' WHERE id = ?', [...array_values($d), $id]);
                q('DELETE FROM order_sizes WHERE order_id = ?', [$id]);
            } else {
                q('INSERT INTO orders (' . implode(', ', $k) . ') VALUES (' . implode(', ', array_fill(0, count($k), '?')) . ')', array_values($d));
                $baru = (int) db()->lastInsertId();
                // Semua tahap wajib dibuat sejak awal (BUG-08).
                foreach (array_keys(TAHAP) as $t) q('INSERT INTO order_stages (order_id, tahap) VALUES (?, ?)', [$baru, $t]);
            }
            foreach ($ukuran as $x) q('INSERT INTO order_sizes (order_id, ukuran, qty, biaya) VALUES (?, ?, ?, ?)', [$id ?: $baru, ...$x]);
            sinkronKas($id ?: $baru, $u['id']);
            db()->commit();
            break;
        } catch (PDOException $x) {
            db()->rollBack();
            // Dua admin menyimpan bersamaan: kode sama, buat kode berikutnya.
            if (!$id && $coba < 5 && ($x->errorInfo[1] ?? 0) === 1062) { $d['kode_order'] = kodeBaru(); continue; }
            if ($desain) @unlink(__DIR__ . '/../uploads/' . $desain);
            throw $x;
        }
    }
    if ($desain && $id && $lama['desain']) @unlink(__DIR__ . '/../uploads/' . $lama['desain']);
    $id = $id ?: $baru;
    berhasil('Pesanan tersimpan.', "pesanan/detail?id=$id", ['id' => $id]);
}
if ($aksi === 'lunasi') {
    db()->beginTransaction();
    $o = q('SELECT * FROM orders WHERE id = ? FOR UPDATE', [$id])->fetch();
    if (!$o) halamanGalat(404, 'Pesanan tidak ditemukan.');
    q("UPDATE orders SET dp = total_harga, payment_status = 'lunas' WHERE id = ?", [$id]);
    sinkronKas($id, $u['id']);
    db()->commit();
    berhasil('Pelunasan dicatat.', "pesanan/detail?id=$id");
}
if ($aksi === 'hapus') {
    $o = q('SELECT * FROM orders WHERE id = ?', [$id])->fetch();
    if (!$o) halamanGalat(404, 'Pesanan tidak ditemukan.');
    if ($o['payment_status'] !== 'belum') tolak(['Pesanan yang sudah dibayar tidak dapat dihapus.'], "pesanan/detail?id=$id");
    q('DELETE FROM orders WHERE id = ?', [$id]);
    if ($o['desain']) @unlink(__DIR__ . '/../uploads/' . $o['desain']);
    berhasil('Pesanan dihapus.', 'pesanan');
}
halamanGalat(400, 'Aksi tidak dikenal.');
