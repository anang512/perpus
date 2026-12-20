<?php
require_once __DIR__ . '/../lib/koneksi.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Location: index.php'); exit; }

$email    = mb_strtolower(trim($_POST['loginEmail'] ?? ''));
$password = (string)($_POST['loginPassword'] ?? '');

if ($email === '' || $password === '') {
    header("Location: index.php?status=kosong");
    exit;
}

// Batasi percobaan login: 5 gagal / 15 menit per email dan 20 gagal / 15 menit per IP
$kEmail = 'login_e:' . $email;
$kIp    = 'login_ip:' . client_ip();
if (throttle_count($conn, $kEmail, 900) >= 5 || throttle_count($conn, $kIp, 900) >= 20) {
    header("Location: index.php?status=terlalu_banyak");
    exit;
}

$row = db_row($conn, "SELECT * FROM table_user WHERE email = ? LIMIT 1", 's', $email);

// Pesan error sengaja sama untuk "email tidak ada" dan "password salah" (cegah enumerasi akun)
if (!$row || !password_check($password, (string)$row['password'])) {
    throttle_hit($conn, $kEmail);
    throttle_hit($conn, $kIp);
    header("Location: index.php?status=password_salah");
    exit;
}

// Upgrade otomatis password lama (plaintext) ke hash
if (password_is_legacy((string)$row['password']) || password_needs_rehash((string)$row['password'], PASSWORD_DEFAULT)) {
    $newHash = password_hash($password, PASSWORD_DEFAULT);
    try {
        db_affected(db_run($conn, "UPDATE table_user SET password = ? WHERE id_user = ?", 'si', $newHash, (int)$row['id_user']));
    } catch (Throwable $ex) { error_log('rehash: ' . $ex->getMessage()); }
}

throttle_clear($conn, $kEmail);
session_regenerate_id(true);
$rawRole = trim($row['role'] ?? '');
$role    = in_array($rawRole, ['master', 'admin', 'anggota'], true) ? $rawRole : 'anggota';

$_SESSION['id_user']       = (int)$row['id_user'];
$_SESSION['nama']          = $row['nama_lengkap'];
$_SESSION['email']         = $row['email'];
$_SESSION['foto']          = !empty($row['foto']) ? (string)$row['foto'] : '';
$_SESSION['role']          = $role;
$_SESSION['no_identitas']  = $row['no_identitas'] ?? '';
$_SESSION['prodi_kelas']   = $row['prodi_kelas'] ?? '';
$_SESSION['_role_checked'] = time();
$_SESSION['_csrf']         = bin2hex(random_bytes(32));

header("Location: dashboard.php");
exit;
