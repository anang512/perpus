<?php
require_once __DIR__ . '/../lib/auth_check.php';
requireMaster(); // HANYA Pemilik Perpustakaan (master) yang bisa mengakses
require_once __DIR__ . '/../lib/koneksi.php';

$msg     = '';
$msgType = 'success';
$myEmail = strtolower(trim($_SESSION['email'] ?? ''));

// Proses ubah role / hapus akun (menggunakan email sebagai kunci utama table_user)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi        = $_POST['aksi'] ?? '';
    $targetEmail = trim($_POST['email'] ?? '');

    if ($targetEmail === '') {
        $msg = 'Email akun tidak valid.';
        $msgType = 'danger';
    } elseif (strtolower($targetEmail) === $myEmail) {
        $msg = 'Akun Pemilik Perpustakaan utama tidak dapat diubah role atau dihapus dari sini.';
        $msgType = 'warning';
    } elseif ($aksi === 'ubah_role') {
        $newRole = $_POST['role'] ?? '';
        if (!in_array($newRole, ['admin', 'anggota'], true)) {
            $msg = 'Role tujuan tidak valid (hanya Admin atau Anggota).';
            $msgType = 'danger';
        } else {
            $stmt = mysqli_prepare($conn, "UPDATE table_user SET role = ? WHERE email = ? AND role <> 'master'");
            mysqli_stmt_bind_param($stmt, "ss", $newRole, $targetEmail);
            if (mysqli_stmt_execute($stmt)) {
                $label = $newRole === 'admin' ? 'Admin Perpustakaan' : 'Anggota / Pengunjung';
                $msg = "Role akun <strong>" . htmlspecialchars($targetEmail) . "</strong> berhasil diubah menjadi <strong>$label</strong>.";
            } else {
                $msg = 'Gagal mengubah role akun.';
                $msgType = 'danger';
            }
        }
    } elseif ($aksi === 'reset_password') {
        // Pengganti "lupa password" yang aman: Master membuat password sementara, user wajib menggantinya.
        $abc = 'abcdefghijkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $tmp = '';
        for ($i = 0; $i < 10; $i++) { $tmp .= $abc[random_int(0, strlen($abc) - 1)]; }
        $hash = password_hash($tmp, PASSWORD_DEFAULT);
        $stmt = mysqli_prepare($conn, "UPDATE table_user SET password = ? WHERE email = ? AND role <> 'master'");
        mysqli_stmt_bind_param($stmt, "ss", $hash, $targetEmail);
        if (mysqli_stmt_execute($stmt) && mysqli_stmt_affected_rows($stmt) === 1) {
            $msg = "Password sementara untuk <strong>" . htmlspecialchars($targetEmail) . "</strong>: <code class=\"user-select-all fs-6\">$tmp</code> &mdash; catat sekarang, tidak akan ditampilkan lagi. Minta pengguna segera menggantinya di menu Profil.";
            $msgType = 'warning';
        } else {
            $msg = 'Gagal mereset password akun.';
            $msgType = 'danger';
        }
    } elseif ($aksi === 'hapus') {
        $stmt = mysqli_prepare($conn, "DELETE FROM table_user WHERE email = ? AND role <> 'master'");
        mysqli_stmt_bind_param($stmt, "s", $targetEmail);
        if (mysqli_stmt_execute($stmt)) {
            $msg = "Akun <strong>" . htmlspecialchars($targetEmail) . "</strong> berhasil dihapus dari sistem.";
        } else {
            $msg = 'Gagal menghapus akun.';
            $msgType = 'danger';
        }
    }
}

// Filter & pencarian
$q          = trim($_GET['q'] ?? '');
$roleFilter = trim($_GET['role'] ?? '');
$where      = [];

if ($q !== '') {
    $esc = mysqli_real_escape_string($conn, $q);
    $where[] = "(nama_lengkap LIKE '%$esc%' OR email LIKE '%$esc%')";
}
if (in_array($roleFilter, ['master', 'admin', 'anggota'], true)) {
    $esc = mysqli_real_escape_string($conn, $roleFilter);
    $where[] = "role = '$esc'";
}
$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

$usersRes = mysqli_query($conn, "
    SELECT *
    FROM table_user
    $whereSql
    ORDER BY FIELD(role, 'master', 'admin', 'anggota'), nama_lengkap ASC
");

// Ringkasan jumlah per role
$cntMaster = $cntAdmin = $cntAnggota = 0;
$cr = @mysqli_query($conn, "SELECT role, COUNT(*) AS jml FROM table_user GROUP BY role");
if ($cr) {
    while ($r = mysqli_fetch_assoc($cr)) {
        if ($r['role'] === 'master')  $cntMaster  = (int)$r['jml'];
        if ($r['role'] === 'admin')   $cntAdmin   = (int)$r['jml'];
        if ($r['role'] === 'anggota') $cntAnggota = (int)$r['jml'];
    }
}

$pageTitle = 'PerpusKU | Kelola Akun & Role';
include __DIR__ . '/../lib/layout_head.php';
?>
<body class="layout-fixed sidebar-expand-lg bg-body-tertiary">
  <div class="app-wrapper">
    <?php include __DIR__ . '/../lib/header.php'; ?>
    <?php include __DIR__ . '/../lib/sidebar.php'; ?>

    <main class="app-main">
      <div class="app-content-header">
        <div class="container-fluid">
          <div class="row">
            <div class="col-sm-6">
              <h3 class="mb-0"><i class="bi bi-shield-lock-fill text-warning me-2"></i>Kelola Akun &amp; Role</h3>
            </div>
            <div class="col-sm-6">
              <ol class="breadcrumb float-sm-end">
                <li class="breadcrumb-item"><a href="dashboard.php">Home</a></li>
                <li class="breadcrumb-item active">Kelola Akun &amp; Role</li>
              </ol>
            </div>
          </div>
        </div>
      </div>

      <div class="app-content">
        <div class="container-fluid">

          <?php if ($msg): ?>
            <div class="alert alert-<?= $msgType ?> alert-dismissible fade show" role="alert">
              <?= $msg ?>
              <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
          <?php endif; ?>

          <!-- Ringkasan Role -->
          <div class="row g-3 mb-3">
            <div class="col-md-4">
              <div class="card shadow-sm border-start border-4 border-warning h-100">
                <div class="card-body py-3">
                  <div class="small text-body-secondary text-uppercase fw-semibold">Pemilik Perpustakaan</div>
                  <div class="fs-2 fw-bold text-warning"><?= $cntMaster ?></div>
                  <div class="small text-body-secondary">Kontrol utama seluruh akun &amp; role</div>
                </div>
              </div>
            </div>
            <div class="col-md-4">
              <div class="card shadow-sm border-start border-4 border-primary h-100">
                <div class="card-body py-3">
                  <div class="small text-body-secondary text-uppercase fw-semibold">Admin Perpustakaan</div>
                  <div class="fs-2 fw-bold text-primary"><?= $cntAdmin ?></div>
                  <div class="small text-body-secondary">Akses CRUD buku, anggota &amp; kunjungan</div>
                </div>
              </div>
            </div>
            <div class="col-md-4">
              <div class="card shadow-sm border-start border-4 border-secondary h-100">
                <div class="card-body py-3">
                  <div class="small text-body-secondary text-uppercase fw-semibold">Anggota / Pengunjung</div>
                  <div class="fs-2 fw-bold"><?= $cntAnggota ?></div>
                  <div class="small text-body-secondary">Role default dari pendaftaran mandiri</div>
                </div>
              </div>
            </div>
          </div>

          <div class="card shadow-sm">
            <div class="card-header py-3">
              <form method="get" class="row g-2 align-items-end">
                <div class="col-md-5">
                  <label class="form-label small mb-1">Cari Nama / Email / NIM</label>
                  <input type="text" name="q" value="<?= htmlspecialchars($q) ?>" class="form-control form-control-sm" placeholder="Ketik nama atau email akun..." />
                </div>
                <div class="col-md-3">
                  <label class="form-label small mb-1">Filter Role</label>
                  <select name="role" class="form-select form-select-sm">
                    <option value="">Semua Role</option>
                    <option value="master" <?= $roleFilter === 'master' ? 'selected' : '' ?>>Pemilik Perpustakaan</option>
                    <option value="admin" <?= $roleFilter === 'admin' ? 'selected' : '' ?>>Admin Perpustakaan</option>
                    <option value="anggota" <?= $roleFilter === 'anggota' ? 'selected' : '' ?>>Anggota / Pengunjung</option>
                  </select>
                </div>
                <div class="col-md-4 d-flex gap-2">
                  <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-funnel me-1"></i>Filter</button>
                  <a href="kelola_user.php" class="btn btn-outline-secondary btn-sm">Reset</a>
                </div>
              </form>
            </div>

            <div class="card-body p-0">
              <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                  <thead>
                    <tr>
                      <th class="ps-3" style="width:50px;">No</th>
                      <th>Nama Lengkap</th>
                      <th>Email</th>
                      <th>NIM / Prodi</th>
                      <th>Role Saat Ini</th>
                      <th class="text-end pe-3">Kontrol Role</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php if ($usersRes && mysqli_num_rows($usersRes) > 0): $no = 1; ?>
                      <?php while ($u = mysqli_fetch_assoc($usersRes)): ?>
                        <?php
                          $r = $u['role'] ?? 'anggota';
                          $isRowMaster = ($r === 'master');
                        ?>
                        <tr>
                          <td class="ps-3"><?= $no++ ?></td>
                          <td class="fw-semibold"><?= htmlspecialchars($u['nama_lengkap']) ?></td>
                          <td class="small"><?= htmlspecialchars($u['email']) ?></td>
                          <td class="small text-body-secondary">
                            <?= htmlspecialchars($u['no_identitas'] ?: '-') ?>
                            <?= !empty($u['prodi_kelas']) ? ' / ' . htmlspecialchars($u['prodi_kelas']) : '' ?>
                          </td>
                          <td>
                            <?php if ($r === 'master'): ?>
                              <span class="badge text-bg-warning"><i class="bi bi-crown-fill me-1"></i>Pemilik Perpustakaan</span>
                            <?php elseif ($r === 'admin'): ?>
                              <span class="badge text-bg-primary"><i class="bi bi-shield-check me-1"></i>Admin Perpustakaan</span>
                            <?php else: ?>
                              <span class="badge bg-secondary-subtle text-secondary-emphasis">Anggota / Pengunjung</span>
                            <?php endif; ?>
                          </td>
                          <td class="text-end pe-3 text-nowrap">
                            <?php if ($isRowMaster): ?>
                              <span class="small text-body-secondary fst-italic">Akun Utama</span>
                            <?php else: ?>
                              <form method="post" class="d-inline-flex align-items-center gap-1">
<?= csrf_field() ?>
                                <input type="hidden" name="aksi" value="ubah_role" />
                                <input type="hidden" name="email" value="<?= htmlspecialchars($u['email'], ENT_QUOTES) ?>" />
                                <select name="role" class="form-select form-select-sm" style="width:auto;">
                                  <option value="anggota" <?= $r === 'anggota' ? 'selected' : '' ?>>Anggota</option>
                                  <option value="admin" <?= $r === 'admin' ? 'selected' : '' ?>>Admin Perpus</option>
                                </select>
                                <button type="submit" class="btn btn-primary btn-sm">Simpan</button>
                              </form>
                              <form method="post" class="d-inline ms-1" onsubmit="return confirm('Buat password sementara baru untuk akun ini?');">
<?= csrf_field() ?>
                                <input type="hidden" name="aksi" value="reset_password" />
                                <input type="hidden" name="email" value="<?= htmlspecialchars($u['email'], ENT_QUOTES) ?>" />
                                <button type="submit" class="btn btn-outline-warning btn-sm" title="Reset Password"><i class="bi bi-key"></i></button>
                              </form>
                              <form method="post" class="d-inline ms-1" onsubmit="return confirm('Yakin ingin menghapus akun ini?');">
<?= csrf_field() ?>
                                <input type="hidden" name="aksi" value="hapus" />
                                <input type="hidden" name="email" value="<?= htmlspecialchars($u['email'], ENT_QUOTES) ?>" />
                                <button type="submit" class="btn btn-outline-danger btn-sm" title="Hapus Akun"><i class="bi bi-trash"></i></button>
                              </form>
                            <?php endif; ?>
                          </td>
                        </tr>
                      <?php endwhile; ?>
                    <?php else: ?>
                      <tr>
                        <td colspan="6" class="text-center py-4 text-body-secondary">Tidak ada akun yang cocok.</td>
                      </tr>
                    <?php endif; ?>
                  </tbody>
                </table>
              </div>
            </div>
          </div>

        </div>
      </div>
    </main>

    <?php include __DIR__ . '/../lib/footer.php'; ?>
  </div>

  <?php include __DIR__ . '/../lib/layout_scripts.php'; ?>
</body>
</html>