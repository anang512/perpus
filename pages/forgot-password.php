<?php require_once __DIR__ . '/../lib/koneksi.php'; ?>
<!doctype html>
<html lang="id">
  <head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
    <title>PerpusKU | Lupa Password</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0, user-scalable=yes" />
    <script>
      (() => {
        'use strict';
        const root = document.documentElement;
        if (root.getAttribute('data-lte-color-mode') === 'off') return;
        let stored = null;
        try { stored = localStorage.getItem('lte-theme'); } catch {}
        let resolved = (stored === 'dark' || stored === 'light')
          ? stored
          : (globalThis.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
        root.setAttribute('data-bs-theme', resolved);
        root.style.colorScheme = resolved;
      })();
    </script>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@fontsource/source-sans-3@5.3.1/index.css" crossorigin="anonymous" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.2/font/bootstrap-icons.min.css" crossorigin="anonymous" />
    <link rel="stylesheet" href="/assets/css/adminlte.css" />
  </head>
  <body class="login-page bg-body-secondary">
    <main class="login-box">
      <h1 class="login-logo">
        <a href="index.php"><i class="bi bi-book-half text-primary me-1"></i><b>Perpus</b>KU</a>
      </h1>
      <div class="card shadow-sm">
        <div class="card-body login-card-body">
          <p class="login-box-msg">Reset Password Akun Anda</p>

          <div class="alert alert-info small">
            <i class="bi bi-info-circle-fill me-1"></i>
            Demi keamanan, reset password tidak bisa dilakukan sendiri tanpa verifikasi.
            Hubungi <strong>Admin / Pemilik Perpustakaan</strong> untuk dibuatkan password sementara,
            lalu segera ganti di menu <em>Profil</em> setelah login.
          </div>

          <p class="mb-1"><a href="index.php">Kembali ke halaman Login</a></p>
          <p class="mb-0"><a href="register.php" class="text-center">Daftar akun baru</a></p>
        </div>
      </div>
    </main>
    <script src="https://cdn.jsdelivr.net/npm/@popperjs/core@2.11.8/dist/umd/popper.min.js" crossorigin="anonymous"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/js/bootstrap.min.js" crossorigin="anonymous"></script>
  </body>
</html>
