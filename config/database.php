<?php
// ============================================================
//  config/database.php — Koneksi Database
//  Nilai bawaan cocok untuk XAMPP (root tanpa kata sandi).
//  Di hosting (Vercel) nilai diambil dari variabel lingkungan:
//  KONVEKSI_DB_HOST, _PORT, _USER, _PASS, _SSL, dan
//  KONVEKSI_DB_NAME_APP (bawaan: affortebel_konveksi, dibuat otomatis).
// ============================================================
require_once __DIR__ . '/../includes/awan.php';

define('DB_HOST', getenv('KONVEKSI_DB_HOST') ?: 'localhost');
define('DB_PORT', getenv('KONVEKSI_DB_PORT') ?: '3306');
define('DB_USER', getenv('KONVEKSI_DB_USER') ?: 'root');      // ganti sesuai user MySQL Anda
define('DB_PASS', getenv('KONVEKSI_DB_PASS') ?: '');          // ganti sesuai password MySQL Anda
define('DB_NAME', getenv('KONVEKSI_DB_NAME_APP') ?: 'affortebel_konveksi');   // sama di XAMPP dan Vercel
define('DB_SSL',  getenv('KONVEKSI_DB_SSL') === '1');
define('DB_CHARSET', 'utf8mb4');

/**
 * Membuat koneksi PDO ke database.
 * Dipanggil sekali, disimpan sebagai variabel $pdo di tiap halaman.
 */
function getDB(): PDO {
    static $pdo = null;

    if ($pdo === null) {
        $dsn = sprintf('mysql:host=%s;port=%s;charset=%s', DB_HOST, DB_PORT, DB_CHARSET);
        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ];
        // Database online (TiDB Cloud, Aiven, dll.) mewajibkan koneksi TLS.
        if (DB_SSL) {
            $ca = class_exists('Pdo\\Mysql') ? Pdo\Mysql::ATTR_SSL_CA : PDO::MYSQL_ATTR_SSL_CA;
            foreach (['/etc/pki/tls/certs/ca-bundle.crt', '/etc/ssl/certs/ca-certificates.crt', '/etc/ssl/cert.pem'] as $f) {
                if (is_file($f)) { $options[$ca] = $f; break; }
            }
        }

        try {
            try {
                $pdo = new PDO("$dsn;dbname=" . DB_NAME, DB_USER, DB_PASS, $options);
            } catch (PDOException $e) {
                // Database belum ada (galat 1049) → buat otomatis, baik di XAMPP maupun di hosting.
                if (($e->errorInfo[1] ?? 0) != 1049 || !preg_match('/^[A-Za-z0-9_]+$/', DB_NAME)) throw $e;
                (new PDO($dsn, DB_USER, DB_PASS, $options))->exec('CREATE DATABASE IF NOT EXISTS `' . DB_NAME . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
                $pdo = new PDO("$dsn;dbname=" . DB_NAME, DB_USER, DB_PASS, $options);
            }
        } catch (PDOException $e) {
            // Jangan tampilkan detail error di production
            error_log('DB Error: ' . $e->getMessage());
            http_response_code(500);
            die(json_encode(['error' => 'Koneksi database gagal. Cek konfigurasi.']));
        }
        if (AWAN) {
            $pdo->exec("SET time_zone = '+07:00'");
        }
    }

    return $pdo;
}
