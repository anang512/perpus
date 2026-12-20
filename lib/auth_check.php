<?php
require_once __DIR__ . '/koneksi.php'; // memulai sesi (handler DB), CSRF, dll.

if (empty($_SESSION['nama'])) {
    header("Location: index.php");
    exit;
}

function getRole(): string {
    $r = $_SESSION['role'] ?? 'anggota';
    return in_array($r, ['master', 'admin', 'anggota'], true) ? $r : 'anggota';
}

/**
 * Role dibaca ulang dari database (maks. sekali per 60 detik) supaya perubahan role
 * atau penghapusan akun langsung berlaku tanpa menunggu logout.
 */
(function () {
    global $conn;
    $now = time();
    if (($now - (int)($_SESSION['_role_checked'] ?? 0)) < 60) return;
    $uid = (int)($_SESSION['id_user'] ?? 0);
    $st = mysqli_prepare($conn, "SELECT role, nama_lengkap, email, (foto IS NOT NULL AND foto <> '') AS has_foto FROM table_user WHERE id_user = ? LIMIT 1");
    if (!$st) return;
    mysqli_stmt_bind_param($st, 'i', $uid);
    mysqli_stmt_execute($st);
    $res = mysqli_stmt_get_result($st);
    $row = $res ? mysqli_fetch_assoc($res) : null;
    mysqli_stmt_close($st);
    if (!$row) {            // akun sudah dihapus
        session_unset();
        session_destroy();
        header("Location: index.php");
        exit;
    }
    $r = in_array($row['role'], ['master', 'admin', 'anggota'], true) ? $row['role'] : 'anggota';
    $_SESSION['role']  = $r;
    $_SESSION['nama']  = $row['nama_lengkap'];
    $_SESSION['email'] = $row['email'];
    $_SESSION['_role_checked'] = $now;
})();

function getRoleLabel(?string $role = null): string {
    $r = $role ?? getRole();
    if ($r === 'master') return 'Pemilik Perpustakaan';
    if ($r === 'admin')  return 'Admin Perpustakaan';
    return 'Anggota / Pengunjung';
}

function isMaster(): bool {
    return getRole() === 'master';
}

function isAdmin(): bool {
    return in_array(getRole(), ['master', 'admin'], true);
}

function requireMaster(): void {
    if (!isMaster()) {
        header("Location: dashboard.php?akses=ditolak");
        exit;
    }
}

function requireAdmin(): void {
    if (!isAdmin()) {
        header("Location: dashboard.php?akses=ditolak");
        exit;
    }
}
