<?php
// Nilai bawaan cocok untuk XAMPP. Untuk mengubahnya, salin local.example.php
// menjadi local.php (tidak ikut Git) dan isi nilainya di sana.
$cfg = [
    'host' => getenv('KONVEKSI_DB_HOST') ?: '127.0.0.1',
    'port' => getenv('KONVEKSI_DB_PORT') ?: '3306',
    'name' => getenv('KONVEKSI_DB_NAME') ?: 'konveksi_db',
    'user' => getenv('KONVEKSI_DB_USER') ?: 'root',
    'pass' => getenv('KONVEKSI_DB_PASS') ?: '',
    'ssl' => getenv('KONVEKSI_DB_SSL') === '1',
];
$lokal = __DIR__ . '/local.php';
return is_file($lokal) && !getenv('KONVEKSI_DB_NAME') ? array_merge($cfg, require $lokal) : $cfg;
