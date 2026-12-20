<?php
/**
 * Bootstrap aplikasi: koneksi DB (dari environment variable), sesi berbasis database
 * (wajib di Vercel karena tidak ada disk permanen), header keamanan, dan proteksi CSRF.
 */
if (defined('PERPUS_BOOT')) { return; }
define('PERPUS_BOOT', true);

date_default_timezone_set('Asia/Jakarta');
mysqli_report(MYSQLI_REPORT_OFF);

/* ---------- Koneksi database ---------- */
function env_val(string $k, string $default = ''): string {
    $v = getenv($k);
    return ($v === false || $v === '') ? $default : $v;
}

$conn = mysqli_init();
$dbSsl = in_array(strtolower(env_val('DB_SSL', '0')), ['1', 'true', 'yes', 'on'], true);
$flags = 0;
if ($dbSsl) {
    mysqli_ssl_set($conn, null, null, null, null, null);
    $flags = MYSQLI_CLIENT_SSL;
}
mysqli_options($conn, MYSQLI_OPT_CONNECT_TIMEOUT, 8);
$okConn = @mysqli_real_connect(
    $conn,
    env_val('DB_HOST', 'localhost'),
    env_val('DB_USER', 'root'),
    env_val('DB_PASS', ''),
    env_val('DB_NAME', 'latihan-1'),
    (int)env_val('DB_PORT', '3306'),
    null,
    $flags
);
if (!$okConn) {
    error_log('Koneksi database gagal: ' . mysqli_connect_error());
    http_response_code(503);
    die('Layanan sedang tidak tersedia. Silakan coba beberapa saat lagi.');
}
mysqli_set_charset($conn, 'utf8mb4');
@mysqli_query($conn, "SET time_zone = '+07:00'");

/* ---------- Helper umum ---------- */
function e($v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

function is_https(): bool {
    return !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'
        || strtolower($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
}

function client_ip(): string {
    $xff = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '';
    if ($xff !== '') {
        return substr(trim(explode(',', $xff)[0]), 0, 45);
    }
    return substr($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0', 0, 45);
}

/* ---------- Sesi berbasis database ---------- */
class DbSessionHandler implements SessionHandlerInterface {
    private mysqli $c;
    public function __construct(mysqli $c) { $this->c = $c; }
    public function open(string $path, string $name): bool { return true; }
    public function close(): bool { return true; }
    public function read(string $id): string|false {
        $st = mysqli_prepare($this->c, 'SELECT data FROM php_sessions WHERE id = ? AND updated_at > ? LIMIT 1');
        if (!$st) return '';
        $min = time() - 60 * 60 * 8; // sesi kedaluwarsa setelah 8 jam tanpa aktivitas
        mysqli_stmt_bind_param($st, 'si', $id, $min);
        mysqli_stmt_execute($st);
        $res = mysqli_stmt_get_result($st);
        $row = $res ? mysqli_fetch_assoc($res) : null;
        mysqli_stmt_close($st);
        return $row ? (string)$row['data'] : '';
    }
    public function write(string $id, string $data): bool {
        $st = mysqli_prepare($this->c, 'REPLACE INTO php_sessions (id, data, updated_at) VALUES (?, ?, ?)');
        if (!$st) return false;
        $now = time();
        mysqli_stmt_bind_param($st, 'ssi', $id, $data, $now);
        $ok = mysqli_stmt_execute($st);
        mysqli_stmt_close($st);
        return $ok;
    }
    public function destroy(string $id): bool {
        $st = mysqli_prepare($this->c, 'DELETE FROM php_sessions WHERE id = ?');
        if (!$st) return false;
        mysqli_stmt_bind_param($st, 's', $id);
        $ok = mysqli_stmt_execute($st);
        mysqli_stmt_close($st);
        return $ok;
    }
    public function gc(int $max): int|false {
        $min = time() - 60 * 60 * 8;
        mysqli_query($this->c, 'DELETE FROM php_sessions WHERE updated_at < ' . (int)$min);
        return 0;
    }
}

if (session_status() === PHP_SESSION_NONE) {
    session_set_save_handler(new DbSessionHandler($conn), true);
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_name('perpus_sid');
    ini_set('session.use_strict_mode', '1');
    session_start();
}

/* ---------- Header keamanan ---------- */
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: strict-origin-when-cross-origin');
if (is_https()) {
    header('Strict-Transport-Security: max-age=31536000');
}

/* ---------- CSRF ---------- */
function csrf_token(): string {
    if (empty($_SESSION['_csrf'])) {
        $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['_csrf'];
}
function csrf_field(): string {
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '" />';
}
function csrf_ok(): bool {
    $sent = $_POST['_csrf'] ?? '';
    return is_string($sent) && $sent !== '' && !empty($_SESSION['_csrf']) && hash_equals($_SESSION['_csrf'], $sent);
}
csrf_token();
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && !csrf_ok()) {
    http_response_code(419);
    die('Sesi formulir kedaluwarsa. Silakan kembali, muat ulang halaman, lalu coba lagi.');
}

/* ---------- Rate limit sederhana (berbasis DB) ---------- */
function throttle_count(mysqli $c, string $key, int $windowSec): int {
    $min = time() - $windowSec;
    $st = mysqli_prepare($c, 'SELECT COUNT(*) AS n FROM rate_limits WHERE k = ? AND ts > ?');
    if (!$st) return 0; // jika tabel belum ada, jangan blokir
    mysqli_stmt_bind_param($st, 'si', $key, $min);
    mysqli_stmt_execute($st);
    $res = mysqli_stmt_get_result($st);
    $row = $res ? mysqli_fetch_assoc($res) : null;
    mysqli_stmt_close($st);
    return (int)($row['n'] ?? 0);
}
function throttle_hit(mysqli $c, string $key): void {
    $st = mysqli_prepare($c, 'INSERT INTO rate_limits (k, ts) VALUES (?, ?)');
    if (!$st) return;
    $now = time();
    mysqli_stmt_bind_param($st, 'si', $key, $now);
    mysqli_stmt_execute($st);
    mysqli_stmt_close($st);
    if (random_int(1, 40) === 1) { // bersihkan data lama sesekali
        mysqli_query($c, 'DELETE FROM rate_limits WHERE ts < ' . (time() - 86400));
    }
}
function throttle_clear(mysqli $c, string $key): void {
    $st = mysqli_prepare($c, 'DELETE FROM rate_limits WHERE k = ?');
    if (!$st) return;
    mysqli_stmt_bind_param($st, 's', $key);
    mysqli_stmt_execute($st);
    mysqli_stmt_close($st);
}

/* ---------- Password ---------- */
function password_check(string $plain, string $stored): bool {
    if (str_starts_with($stored, '$2y$') || str_starts_with($stored, '$argon2')) {
        return password_verify($plain, $stored);
    }
    // Akun lama (plaintext): dibandingkan aman waktu, lalu di-hash ulang saat login berhasil.
    return $stored !== '' && hash_equals($stored, $plain);
}
function password_is_legacy(string $stored): bool {
    return !(str_starts_with($stored, '$2y$') || str_starts_with($stored, '$argon2'));
}
function password_valid_policy(string $p): ?string {
    if (strlen($p) < 8) return 'Password minimal 8 karakter.';
    if (strlen($p) > 72) return 'Password maksimal 72 karakter.';
    return null;
}

/* ---------- Helper query (melempar exception bila gagal) ---------- */
function db_run(mysqli $c, string $sql, string $types = '', ...$params): mysqli_stmt {
    $st = mysqli_prepare($c, $sql);
    if (!$st) throw new RuntimeException('prepare: ' . mysqli_error($c));
    if ($types !== '') mysqli_stmt_bind_param($st, $types, ...$params);
    if (!mysqli_stmt_execute($st)) {
        $err = mysqli_stmt_error($st);
        mysqli_stmt_close($st);
        throw new RuntimeException('execute: ' . $err);
    }
    return $st;
}
function db_row(mysqli $c, string $sql, string $types = '', ...$params): ?array {
    $st = db_run($c, $sql, $types, ...$params);
    $res = mysqli_stmt_get_result($st);
    $row = $res ? mysqli_fetch_assoc($res) : null;
    mysqli_stmt_close($st);
    return $row ?: null;
}
function db_affected(mysqli_stmt $st): int {
    $n = mysqli_stmt_affected_rows($st);
    mysqli_stmt_close($st);
    return (int)$n;
}
