<?php
$activePage = basename($_SERVER['PHP_SELF']);
$activeVisitorBadge = 0;
if (isset($conn) && $conn) {
    $resBadge = @mysqli_query($conn, "SELECT COUNT(*) AS jml FROM tb_kunjungan WHERE jam_keluar IS NULL");
    if ($resBadge && ($rowBadge = mysqli_fetch_assoc($resBadge))) {
        $activeVisitorBadge = (int)$rowBadge['jml'];
    }
}
?>
<aside class="app-sidebar bg-body-secondary shadow no-print">
  <div class="sidebar-brand">
    <a href="dashboard.php" class="brand-link text-decoration-none">
      <span class="brand-icon-box me-2 shadow-sm"><i class="bi bi-book-half"></i></span>
      <span class="brand-text fw-semibold">PerpusKU</span>
    </a>
  </div>

  <div class="sidebar-wrapper">
    <nav class="mt-2">
      <ul class="nav sidebar-menu flex-column" data-lte-toggle="treeview" role="menu">
        <li class="nav-header text-uppercase small text-secondary">Menu Utama</li>
        <li class="nav-item">
          <a href="dashboard.php" class="nav-link <?= $activePage === 'dashboard.php' ? 'active' : '' ?>">
            <i class="nav-icon bi bi-speedometer2"></i>
            <p>Dashboard</p>
          </a>
        </li>
        <li class="nav-item">
          <a href="kunjungan.php" class="nav-link <?= $activePage === 'kunjungan.php' ? 'active' : '' ?>">
            <i class="nav-icon bi bi-clipboard-check"></i>
            <p>
              Data Kunjungan
              <span class="nav-badge badge text-bg-warning ms-auto"><?= $activeVisitorBadge ?></span>
            </p>
          </a>
        </li>
        <li class="nav-item">
          <a href="buku.php" class="nav-link <?= $activePage === 'buku.php' ? 'active' : '' ?>">
            <i class="nav-icon bi bi-journals"></i>
            <p>Katalog Buku</p>
          </a>
        </li>
        <?php if (isAdmin()): ?>
        <li class="nav-item">
          <a href="anggota.php" class="nav-link <?= $activePage === 'anggota.php' ? 'active' : '' ?>">
            <i class="nav-icon bi bi-people-fill"></i>
            <p>Data Anggota</p>
          </a>
        </li>
        <?php endif; ?>
        <li class="nav-item">
          <a href="laporan.php" class="nav-link <?= $activePage === 'laporan.php' ? 'active' : '' ?>">
            <i class="nav-icon bi bi-file-earmark-bar-graph"></i>
            <p>Laporan &amp; Log</p>
          </a>
        </li>

        <?php if (isMaster()): ?>
        <li class="nav-header text-uppercase small text-secondary mt-2">Kontrol Utama</li>
        <li class="nav-item">
          <a href="kelola_user.php" class="nav-link <?= $activePage === 'kelola_user.php' ? 'active' : '' ?>">
            <i class="nav-icon bi bi-shield-lock-fill text-warning"></i>
            <p>Kelola Akun &amp; Role</p>
          </a>
        </li>
        <?php endif; ?>

        <li class="nav-header text-uppercase small text-secondary mt-2">Halaman Publik</li>
        <li class="nav-item">
          <a href="buku_tamu.php" class="nav-link" target="_blank">
            <i class="nav-icon bi bi-tablet"></i>
            <p>Buku Tamu Mandiri</p>
          </a>
        </li>

        <li class="nav-header text-uppercase small text-secondary mt-2">Akun</li>
        <li class="nav-item">
          <a href="profile.php" class="nav-link <?= $activePage === 'profile.php' ? 'active' : '' ?>">
            <i class="nav-icon bi bi-person-circle"></i>
            <p>Profile</p>
          </a>
        </li>
        <li class="nav-item">
          <a href="logout.php" class="nav-link text-danger">
            <i class="nav-icon bi bi-box-arrow-right"></i>
            <p>Log Out</p>
          </a>
        </li>
      </ul>
    </nav>
  </div>
</aside>
