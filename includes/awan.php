<?php
// Dukungan hosting tanpa server (Vercel). Di Vercel, disk hanya sementara dan tiap
// permintaan bisa dilayani mesin berbeda, sehingga sesi dan gambar desain disimpan
// di database. Di XAMPP semuanya tetap memakai berkas seperti biasa.
define('AWAN', getenv('VERCEL') !== false || getenv('KONVEKSI_AWAN') === '1');

/** Membuat tabel bila database masih kosong (pemasangan pertama di hosting). */
function pastikanSkema(): void
{
    static $sudah = false;
    if ($sudah) return;
    $sudah = true;
    $ada = db()->query("SHOW TABLES LIKE 'users'")->fetchColumn();
    if (!$ada) {
        $sql = file_get_contents(__DIR__ . '/../database/konveksi_db.sql');
        foreach (preg_split('/;\s*\n/', $sql) as $perintah) {
            $perintah = trim(preg_replace('/^--.*$/m', '', $perintah));
            if ($perintah !== '') db()->exec($perintah);
        }
    }
    db()->exec('CREATE TABLE IF NOT EXISTS sesi (
      id VARCHAR(128) NOT NULL PRIMARY KEY, data MEDIUMTEXT NOT NULL, diubah INT UNSIGNED NOT NULL, KEY ix_diubah (diubah)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    db()->exec('CREATE TABLE IF NOT EXISTS berkas (
      nama VARCHAR(50) NOT NULL PRIMARY KEY, mime VARCHAR(30) NOT NULL, isi MEDIUMBLOB NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
}

/** Sesi di database, agar login tetap berlaku di semua instans Vercel. */
class SesiDatabase implements SessionHandlerInterface
{
    public function open($path, $name): bool { return true; }
    public function close(): bool { return true; }
    public function read($id): string|false
    {
        try {
            $d = q('SELECT data FROM sesi WHERE id = ?', [$id])->fetchColumn();
        } catch (PDOException $e) {
            pastikanSkema();
            $d = q('SELECT data FROM sesi WHERE id = ?', [$id])->fetchColumn();
        }
        return $d === false ? '' : $d;
    }
    public function write($id, $data): bool
    {
        q('REPLACE INTO sesi (id, data, diubah) VALUES (?, ?, ?)', [$id, $data, time()]);
        return true;
    }
    public function destroy($id): bool { q('DELETE FROM sesi WHERE id = ?', [$id]); return true; }
    public function gc($umur): int|false { return q('DELETE FROM sesi WHERE diubah < ?', [time() - $umur])->rowCount(); }
}

/** Menyimpan gambar desain: ke folder uploads (XAMPP) atau ke tabel berkas (Vercel). */
function simpanBerkas(string $tmp, string $nama, string $mime): bool
{
    if (!AWAN) return move_uploaded_file($tmp, __DIR__ . '/../uploads/' . $nama);
    pastikanSkema();
    $s = db()->prepare('INSERT INTO berkas (nama, mime, isi) VALUES (?, ?, ?)');
    $s->bindValue(1, $nama);
    $s->bindValue(2, $mime);
    $s->bindValue(3, file_get_contents($tmp), PDO::PARAM_LOB);
    return $s->execute();
}
function hapusBerkas(string $nama): void
{
    if (!AWAN) { @unlink(__DIR__ . '/../uploads/' . $nama); return; }
    q('DELETE FROM berkas WHERE nama = ?', [$nama]);
}
/** Mengirim gambar desain dari tabel berkas (hanya di Vercel). */
function kirimBerkas(string $nama): void
{
    $b = q('SELECT mime, isi FROM berkas WHERE nama = ?', [$nama])->fetch();
    if (!$b) halamanGalat(404, 'Halaman tidak ditemukan.');
    header('Content-Type: ' . $b['mime']);
    header('Cache-Control: private, max-age=86400');
    echo $b['isi'];
    exit;
}
