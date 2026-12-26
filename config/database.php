<?php
// ============================================================
//  config/database.php — Koneksi Database
// ============================================================

define('DB_HOST', 'localhost');
define('DB_USER', 'root');          // ganti sesuai user MySQL Anda
define('DB_PASS', '');              // ganti sesuai password MySQL Anda
define('DB_NAME', 'konveksi_db');
define('DB_CHARSET', 'utf8mb4');

/**
 * Membuat koneksi PDO ke database.
 * Dipanggil sekali, disimpan sebagai variabel $pdo di tiap halaman.
 */
function getDB(): PDO {
    static $pdo = null;

    if ($pdo === null) {
        $dsn = sprintf(
            'mysql:host=%s;dbname=%s;charset=%s',
            DB_HOST, DB_NAME, DB_CHARSET
        );

        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ];

        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        } catch (PDOException $e) {
            // Jangan tampilkan detail error di production
            error_log('DB Error: ' . $e->getMessage());
            die(json_encode(['error' => 'Koneksi database gagal. Cek konfigurasi.']));
        }
    }

    return $pdo;
}
