<?php
wajibPost();
$_SESSION = [];
session_destroy();
setcookie(session_name(), '', ['expires' => 1, 'path' => BASE . '/', 'httponly' => true, 'samesite' => 'Lax']);
alihkan('login');
