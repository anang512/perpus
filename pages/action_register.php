<?php
require_once __DIR__ . '/../lib/koneksi.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Location: register.php'); exit; }

$nama      = mb_substr(trim($_POST['registerNama'] ?? ''), 0, 100);
$email     = mb_strtolower(trim($_POST['registerEmail'] ?? ''));
$password  = (string)($_POST['registerPassword'] ?? '');
$nim       = mb_substr(trim($_POST['registerNim'] ?? ''), 0, 30);
$prodi     = mb_substr(trim($_POST['registerProdi'] ?? ''), 0, 100);
$tgl_lahir = trim($_POST['registerDate'] ?? '');
$telepon   = mb_substr(trim($_POST['registerTelp'] ?? ''), 0, 20);
$alamat    = mb_substr(trim($_POST['registerAlamat'] ?? ''), 0, 500);

if ($nama === '' || $email === '' || $password === '') {
    header("Location: register.php?status=kosong");
    exit;
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 100 || password_valid_policy($password) !== null) {
    header("Location: register.php?status=invalid");
    exit;
}
$dt = $tgl_lahir !== '' ? DateTime::createFromFormat('Y-m-d', $tgl_lahir) : null;
$tgl_lahir = ($dt && $dt->format('Y-m-d') === $tgl_lahir) ? $tgl_lahir : null;

$ipKey = 'reg:' . client_ip();
if (throttle_count($conn, $ipKey, 3600) >= 10) {
    header("Location: register.php?status=terlalu_banyak");
    exit;
}
throttle_hit($conn, $ipKey);

try {
    if (db_row($conn, "SELECT email FROM table_user WHERE email = ? LIMIT 1", 's', $email)) {
        header("Location: register.php?status=gagal");
        exit;
    }
    $hash = password_hash($password, PASSWORD_DEFAULT);
    $role = 'anggota'; // pendaftaran publik SELALU anggota
    $st = db_run($conn,
        "INSERT INTO table_user (nama_lengkap, email, password, tgl_lahir, no_telp, alamat, role, no_identitas, prodi_kelas) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)",
        'sssssssss', $nama, $email, $hash, $tgl_lahir, $telepon, $alamat, $role, $nim, $prodi);
    mysqli_stmt_close($st);

    // Catatan: sengaja TIDAK lagi otomatis membuat baris tb_anggota dari pendaftaran publik.
    // Keanggotaan perpustakaan (tb_anggota) didaftarkan/diverifikasi oleh admin.
    header("Location: index.php?status=register_sukses");
} catch (Throwable $ex) {
    error_log('register: ' . $ex->getMessage());
    header("Location: register.php?status=gagal");
}
exit;
