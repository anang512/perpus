<?php
require_once __DIR__ . '/../lib/koneksi.php';
header('Content-Type: application/json; charset=utf-8');
if (empty($_SESSION['nama']) && throttle_count($conn, 'cari:' . client_ip(), 60) >= 40) { http_response_code(429); echo '[]'; exit; }
if (empty($_SESSION['nama'])) { throttle_hit($conn, 'cari:' . client_ip()); }

$q        = mb_substr(trim($_GET['q'] ?? ''), 0, 100);
$jenis    = mb_substr(trim($_GET['jenis'] ?? ''), 0, 100);
$kategori = mb_substr(trim($_GET['kategori'] ?? ''), 0, 100);
$limit    = 20;

$where  = ["stok > 0"];
$params = [];
$types  = "";

if ($q !== '') {
    $like = '%' . $q . '%';
    $where[] = "(judul_buku LIKE ? OR penulis LIKE ? OR kode_buku LIKE ? OR kategori LIKE ?)";
    array_push($params, $like, $like, $like, $like);
    $types .= "ssss";
}
if ($jenis !== '') {
    $where[] = "jenis_buku = ?";
    $params[] = $jenis;
    $types .= "s";
}
if ($kategori !== '') {
    $where[] = "kategori = ?";
    $params[] = $kategori;
    $types .= "s";
}

$sql = "SELECT id_buku, kode_buku, judul_buku, penulis, jenis_buku, kategori, lokasi_rak, stok, status
        FROM tb_buku
        WHERE " . implode(" AND ", $where) . "
        ORDER BY judul_buku ASC
        LIMIT $limit";

$stmt = mysqli_prepare($conn, $sql);
if (!$stmt) { error_log('cari_buku: ' . mysqli_error($conn)); http_response_code(500); echo '[]'; exit; }
if ($params) {
    mysqli_stmt_bind_param($stmt, $types, ...$params);
}
mysqli_stmt_execute($stmt);
$res = mysqli_stmt_get_result($stmt);

$rows = [];
while ($r = mysqli_fetch_assoc($res)) {
    $rows[] = $r;
}
echo json_encode($rows, JSON_UNESCAPED_UNICODE);
