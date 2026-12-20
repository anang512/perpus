<?php
// Menyajikan foto profil / banner yang disimpan di database (Vercel tidak punya disk permanen).
require_once __DIR__ . '/../lib/auth_check.php';

$kind = ($_GET['k'] ?? '') === 'banner' ? 'banner' : 'foto';
$id   = (int)($_SESSION['id_user'] ?? 0);
if (isset($_GET['id']) && isAdmin()) { $id = (int)$_GET['id']; } // admin boleh melihat foto user lain

$row = db_row($conn, "SELECT mime, data FROM user_media WHERE id_user = ? AND kind = ? LIMIT 1", 'is', $id, $kind);
if (!$row) {
    http_response_code(404);
    exit;
}
header('Content-Type: ' . $row['mime']);
header('Content-Length: ' . strlen($row['data']));
header('Cache-Control: private, max-age=86400'); // parameter ?v= berubah saat foto diganti
header("Content-Security-Policy: default-src 'none'; sandbox");
echo $row['data'];
