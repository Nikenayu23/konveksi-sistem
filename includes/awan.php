<?php
// ============================================================
//  includes/awan.php — Dukungan hosting tanpa server (Vercel)
//  Di Vercel disk hanya sementara dan tiap permintaan bisa dilayani
//  mesin berbeda, sehingga sesi login dan file desain disimpan di
//  database. Di XAMPP semuanya tetap memakai file seperti biasa.
// ============================================================

if (!defined('AWAN')) {
    define('AWAN', getenv('VERCEL') !== false || getenv('KONVEKSI_AWAN') === '1');
}

/** Membuat tabel bila database masih kosong (pemasangan pertama di hosting). */
function pastikanSkema(): void {
    static $sudah = false;
    if ($sudah) return;
    $sudah = true;
    $pdo = getDB();
    if (!$pdo->query("SHOW TABLES LIKE 'users'")->fetchColumn()) {
        $sql = file_get_contents(__DIR__ . '/../database/konveksi_db.sql');
        $sql = preg_replace('/^\s*--.*$/m', '', $sql);
        foreach (preg_split('/;\s*\n/', $sql) as $perintah) {
            $perintah = trim($perintah);
            if ($perintah !== '') $pdo->exec($perintah);
        }
    }
    // Pembaruan satu kali untuk basis data versi sebelumnya (belum punya customers.catatan).
    if (!$pdo->query("SHOW COLUMNS FROM customers LIKE 'catatan'")->fetchColumn()) {
        $pdo->exec('ALTER TABLE customers ADD COLUMN catatan TEXT NULL AFTER alamat');
        // Rapikan data awal fiktif versi lama (dikenali dari nomor telepon fiktif 0800-...).
        $ubahNama = $pdo->prepare('UPDATE customers SET nama = ? WHERE telepon = ?');
        foreach (['0800-1111-0002' => 'Himpunan Mahasiswa Teknik Mesin', '0800-1111-0003' => 'OSIS SMA Nusantara'] as $telp => $nama) {
            $ubahNama->execute([$nama, $telp]);
        }
        $pdo->exec("UPDATE resellers SET nama = 'CV Sinar Sejahtera', pic_nama = 'Budi Santoso', catatan = 'Reseller wilayah Bekasi'
                    WHERE telepon = '0800-2222-0001'");
        $pdo->exec("UPDATE orders SET deskripsi = nama_produk WHERE deskripsi LIKE 'Data % fiktif'");
        $pdo->exec("UPDATE orders SET catatan = NULL WHERE catatan LIKE 'Data % fiktif'");
        $pdo->exec("UPDATE kas SET keterangan = 'Benang dan jarum' WHERE keterangan LIKE 'Benang dan jarum (%)'");
    }
    $pdo->exec('CREATE TABLE IF NOT EXISTS sesi (
        id VARCHAR(128) NOT NULL PRIMARY KEY, data MEDIUMTEXT NOT NULL, diubah INT UNSIGNED NOT NULL, KEY ix_diubah (diubah)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    $pdo->exec('CREATE TABLE IF NOT EXISTS berkas (
        nama VARCHAR(120) NOT NULL PRIMARY KEY, mime VARCHAR(30) NOT NULL, isi MEDIUMBLOB NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
}

/** Sesi di database agar login tetap berlaku di semua instans Vercel. */
class SesiDatabase implements SessionHandlerInterface {
    public function open($path, $name): bool { return true; }
    public function close(): bool { return true; }
    public function read($id): string|false {
        try {
            $s = getDB()->prepare('SELECT data FROM sesi WHERE id = ?');
            $s->execute([$id]);
        } catch (PDOException $e) {
            pastikanSkema();
            $s = getDB()->prepare('SELECT data FROM sesi WHERE id = ?');
            $s->execute([$id]);
        }
        $d = $s->fetchColumn();
        return $d === false ? '' : $d;
    }
    public function write($id, $data): bool {
        getDB()->prepare('REPLACE INTO sesi (id, data, diubah) VALUES (?, ?, ?)')->execute([$id, $data, time()]);
        return true;
    }
    public function destroy($id): bool {
        getDB()->prepare('DELETE FROM sesi WHERE id = ?')->execute([$id]);
        return true;
    }
    public function gc($umur): int|false {
        $s = getDB()->prepare('DELETE FROM sesi WHERE diubah < ?');
        $s->execute([time() - $umur]);
        return $s->rowCount();
    }
}

/** Menyimpan file desain: ke uploads/designs (XAMPP) atau ke tabel berkas (Vercel). */
function desainSimpan(string $tmp, string $namaBaru): bool {
    if (!AWAN) {
        $dir = __DIR__ . '/../uploads/designs/';
        if (!is_dir($dir)) mkdir($dir, 0755, true);
        return move_uploaded_file($tmp, $dir . $namaBaru);
    }
    pastikanSkema();
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmp);
    $s = getDB()->prepare('INSERT INTO berkas (nama, mime, isi) VALUES (?, ?, ?)');
    $s->bindValue(1, $namaBaru);
    $s->bindValue(2, $mime);
    $s->bindValue(3, file_get_contents($tmp), PDO::PARAM_LOB);
    return $s->execute();
}

/** Menghapus file desain dari folder atau tabel berkas. */
function desainHapus(string $nama): void {
    $nama = basename($nama);
    if (!AWAN) {
        $path = __DIR__ . '/../uploads/designs/' . $nama;
        if (file_exists($path)) @unlink($path);
        return;
    }
    getDB()->prepare('DELETE FROM berkas WHERE nama = ?')->execute([$nama]);
}

/** Mengirim file desain dari tabel berkas (hanya di Vercel, wajib login). */
function desainKirim(string $nama): never {
    $s = getDB()->prepare('SELECT mime, isi FROM berkas WHERE nama = ?');
    $s->execute([basename($nama)]);
    $b = $s->fetch();
    if (!$b) {
        http_response_code(404);
        exit('File tidak ditemukan.');
    }
    header('Content-Type: ' . $b['mime']);
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, max-age=86400');
    echo $b['isi'];
    exit;
}
