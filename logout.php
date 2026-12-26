<?php
// logout.php
require_once __DIR__ . '/config/config.php';
startSession();
session_destroy();
header('Location: ' . BASE_URL . '/login');
exit;
