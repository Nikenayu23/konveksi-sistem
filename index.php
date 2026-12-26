<?php
// index.php — Redirect ke dashboard atau login
require_once __DIR__ . '/config/config.php';
startSession();

if (isLoggedIn()) {
    header('Location: ' . BASE_URL . (isStaff() ? '/produksi' : '/dashboard'));
} else {
    header('Location: ' . BASE_URL . '/login');
}
exit;