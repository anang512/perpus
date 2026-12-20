<?php
$headerFoto = '/assets/img/default-guest.svg';
if (!empty($_SESSION['foto'])) {
    $headerFoto = 'media.php?k=foto&v=' . urlencode((string)$_SESSION['foto']);
}
?>
<nav class="app-header navbar navbar-expand bg-body no-print">
  <div class="container-fluid">
    <ul class="navbar-nav align-items-center">
      <li class="nav-item">
        <a class="nav-link" data-lte-toggle="sidebar" href="#" role="button" aria-label="Toggle Sidebar">
          <i class="bi bi-list fs-5"></i>
        </a>
      </li>
      <li class="nav-item d-none d-md-block">
        <span class="nav-link text-body-secondary small">Sistem Informasi Kunjungan Perpustakaan</span>
      </li>
    </ul>

    <ul class="navbar-nav ms-auto align-items-center gap-2">
      <li class="nav-item d-none d-sm-block">
        <a href="kunjungan.php?tambah=1" class="btn btn-primary btn-sm">
          <i class="bi bi-plus-lg me-1"></i>Catat Kunjungan
        </a>
      </li>
     <li class="nav-item">
  <button type="button" class="theme-switch" id="themeToggleBtn" aria-label="Ganti Tema" title="Ganti Tema Terang/Gelap">
    <span class="theme-switch-track">
      <i class="bi bi-sun-fill icon-sun"></i>
      <i class="bi bi-moon-stars-fill icon-moon"></i>
      <span class="theme-switch-thumb">
        <i class="bi bi-sun-fill thumb-icon" id="themeThumbIcon"></i>
      </span>
    </span>
  </button>
</li>
      <li class="nav-item dropdown user-menu">
        <a href="#" class="nav-link dropdown-toggle" data-bs-toggle="dropdown">
          <img
            src="<?= htmlspecialchars($headerFoto) ?>"
            class="user-image rounded-circle shadow"
            style="object-fit: cover;"
            alt="User Avatar"
          />
          <span class="d-none d-md-inline"><?= htmlspecialchars($_SESSION['nama'] ?? 'Pustakawan') ?></span>
        </a>
        <ul class="dropdown-menu dropdown-menu-lg dropdown-menu-end">
          <li class="user-header text-bg-primary">
            <img
              src="<?= htmlspecialchars($headerFoto) ?>"
              class="rounded-circle shadow"
              style="object-fit: cover;"
              alt="User Avatar"
            />
            <p>
              <?= htmlspecialchars($_SESSION['nama'] ?? 'Pustakawan') ?>
              <small><?= htmlspecialchars($_SESSION['email'] ?? (function_exists('getRoleLabel') ? getRoleLabel() : 'Anggota / Pengunjung')) ?></small>
            </p>
          </li>
          <li class="user-footer d-flex justify-content-between">
            <a href="profile.php" class="btn btn-outline-secondary btn-sm">Profile</a>
            <a href="logout.php" class="btn btn-outline-danger btn-sm">Log Out</a>
          </li>
        </ul>
      </li>
    </ul>
  </div>
</nav>
