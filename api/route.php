<?php
$page = $_GET['__p'] ?? '';
unset($_GET['__p']);

if ($page === '') {
    $uriPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    $base = basename($uriPath);
    $page = ($base === '' || $base === '/') ? 'index' : preg_replace('/\.php$/i', '', $base);
}

// Validasi nama file agar aman dari path traversal
if (!preg_match('/^[A-Za-z0-9_-]+$/', $page)) {
    http_response_code(404);
    exit('Halaman tidak ditemukan.');
}

$target = __DIR__ . '/../pages/' . $page . '.php';
if (!is_file($target)) {
    http_response_code(404);
    exit('Halaman tidak ditemukan.');
}

chdir(dirname($target));
require $target;