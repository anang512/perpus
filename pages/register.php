<?php require_once __DIR__ . '/../lib/koneksi.php'; ?>
<!doctype html>
<html lang="id">
  <!--begin::Head-->
  <head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
    <title>PerpusKU | Daftar Akun</title>

    <!--begin::Theme Init (prevents flash of incorrect theme on load, #6043)-->
    <script>
      (() => {
        'use strict';
        const root = document.documentElement;

        // Applications with their own theming opt out of AdminLTE's color mode
        // entirely, here as well as in the bundle.
        if (root.getAttribute('data-lte-color-mode') === 'off') {
          return;
        }

        const STORAGE_KEY = 'lte-theme';
        let stored = null;
        try {
          stored = localStorage.getItem(STORAGE_KEY);
        } catch {
          // localStorage may be unavailable (private mode, sandboxed iframe).
        }
        // Mirror the precedence in color-mode.ts: the visitor's stored choice
        // wins, then a theme this page declared itself, then the OS preference.
        const authored = root.getAttribute('data-bs-theme');
        let resolved = 'light';
        if (stored === 'dark' || stored === 'light') {
          resolved = stored;
        } else if (authored === 'dark' || authored === 'light') {
          resolved = authored;
        } else if (globalThis.matchMedia('(prefers-color-scheme: dark)').matches) {
          resolved = 'dark';
        }
        root.setAttribute('data-bs-theme', resolved);
        root.style.colorScheme = resolved;
        // Flag values computed here, so the bundle does not mistake them for a
        // theme the page declared and stop following the OS preference.
        if (resolved !== authored) {
          root.setAttribute('data-lte-theme-resolved', '');
        }
      })();
    </script>
    <!--end::Theme Init-->

    <!--begin::Accessibility Meta Tags-->
    <meta name="viewport" content="width=device-width, initial-scale=1.0, user-scalable=yes" />
    <meta name="color-scheme" content="light dark" />
    <meta name="theme-color" content="#007bff" media="(prefers-color-scheme: light)" />
    <meta name="theme-color" content="#1a1a1a" media="(prefers-color-scheme: dark)" />
    <!--end::Accessibility Meta Tags-->

    <!--begin::Primary Meta Tags-->
    <meta name="title" content="PerpusKU | Daftar Akun" />
    <meta name="author" content="ColorlibHQ" />
    <meta
      name="description"
      content="AdminLTE is a free Bootstrap 5 admin dashboard template with almost 50 example pages, built with vanilla JS and designed with accessibility in mind."
    />
    <meta
      name="keywords"
      content="bootstrap 5, bootstrap, bootstrap 5 admin dashboard, bootstrap 5 dashboard, bootstrap 5 charts, bootstrap 5 calendar, bootstrap 5 datepicker, bootstrap 5 tables, bootstrap 5 datatable, vanilla js datatable, colorlibhq, colorlibhq dashboard, colorlibhq admin dashboard, accessible admin panel"
    />
    <!--end::Primary Meta Tags-->

    <!--begin::Accessibility Features-->
    <!-- Skip links will be dynamically added by accessibility.js -->
    <meta name="supported-color-schemes" content="light dark" />
    <link rel="preload" href="/assets/css/adminlte.css" as="style" />
    <!--end::Accessibility Features-->

    <!--begin::Fonts-->
    <link
      rel="stylesheet"
      href="https://cdn.jsdelivr.net/npm/@fontsource/source-sans-3@5.3.1/index.css"
      integrity="sha256-VzMk9RVNVApO0cXfOO7il3dD8OPyu0aDyyLDd8EEGk8="
      crossorigin="anonymous"
      media="print"
      onload="this.media = 'all'"
    />
    <!--end::Fonts-->

    <!--begin::Third Party Plugin(OverlayScrollbars)-->
    <link
      rel="stylesheet"
      href="https://cdn.jsdelivr.net/npm/overlayscrollbars@2.17.1/styles/overlayscrollbars.min.css"
      crossorigin="anonymous"
    />
    <!--end::Third Party Plugin(OverlayScrollbars)-->

    <!--begin::Third Party Plugin(Bootstrap Icons)-->
    <link
      rel="stylesheet"
      href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.2/font/bootstrap-icons.min.css"
      crossorigin="anonymous"
    />
    <!--end::Third Party Plugin(Bootstrap Icons)-->

    <!--begin::Required Plugin(AdminLTE)-->
    <link rel="stylesheet" href="/assets/css/adminlte.css" />
    <!--end::Required Plugin(AdminLTE)-->
  </head>
  <!--end::Head-->
  <!--begin::Body-->
  <body class="register-page bg-body-secondary">
    <main class="register-box">
      <h1 class="register-logo">
<a href="index.php"><i class="bi bi-book-half text-primary me-1"></i><b>Perpus</b>KU</a>
      </h1>
      <!-- /.register-logo -->
      <div class="card">
        <div class="card-body register-card-body">
          <p class="register-box-msg">Daftar akun anggota baru</p>

          <?php if (isset($_GET['status'])): ?>
  <?php if ($_GET['status'] === 'kosong'): ?>
    <div class="alert alert-warning alert-dismissible fade show py-2 small d-flex align-items-center gap-2" role="alert">
      <i class="bi bi-info-circle-fill flex-shrink-0"></i>
      <span>Nama, email, dan kata sandi wajib diisi!</span>
      <button type="button" class="btn-close py-2" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
  <?php elseif ($_GET['status'] === 'invalid'): ?>
    <div class="alert alert-warning alert-dismissible fade show py-2 small d-flex align-items-center gap-2" role="alert">
      <i class="bi bi-info-circle-fill flex-shrink-0"></i>
      <span>Periksa kembali isian Anda: email harus valid dan kata sandi minimal 8 karakter.</span>
      <button type="button" class="btn-close py-2" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
  <?php elseif ($_GET['status'] === 'terlalu_banyak'): ?>
    <div class="alert alert-danger alert-dismissible fade show py-2 small" role="alert">Terlalu banyak pendaftaran dari perangkat ini. Coba lagi nanti.</div>
  <?php elseif ($_GET['status'] === 'gagal'): ?>
    <div class="alert alert-danger alert-dismissible fade show py-2 small d-flex align-items-center gap-2" role="alert">
      <i class="bi bi-exclamation-triangle-fill flex-shrink-0"></i>
      <span>Pendaftaran gagal (email mungkin sudah terdaftar).</span>
      <button type="button" class="btn-close py-2" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
  <?php endif; ?>
<?php endif; ?>

          <form action="action_register.php" method="post">
<?= csrf_field() ?>
            <label class="visually-hidden" for="registerNama">Nama Lengkap</label>
            <div class="input-group mb-3">
              <input name="registerNama" type="text" class="form-control" placeholder="Nama Lengkap" />
              <div class="input-group-text">
                <span class="bi bi-person"></span>
              </div>
            </div>
            <label class="visually-hidden" for="registerEmail">Email</label>
            <div class="input-group mb-3">
              <input name="registerEmail" type="email" class="form-control" placeholder="Email" />
              <div class="input-group-text">
                <span class="bi bi-envelope"></span>
              </div>
            </div>
            <label class="visually-hidden" for="registerPassword">Kata Sandi</label>
            <div class="input-group mb-3">
              <input
                name="registerPassword"
                type="password" minlength="8" maxlength="72"
                class="form-control"
                placeholder="Kata Sandi"
              />
              <div class="input-group-text">
                <span class="bi bi-lock-fill"></span>
              </div>
            </div>
            <label class="visually-hidden" for="registerDate">Tanggal Lahir</label>
            <div class="input-group mb-3">
              <input name="registerDate" type="date" class="form-control" placeholder="Tanggal Lahir" />
              <div class="input-group-text">
                <span class="bi bi-calendar"></span>
              </div>
            </div>
            <label class="visually-hidden" for="registerTelp">No.Telp</label>
            <div class="input-group mb-3">
              <input name="registerTelp" type="number" class="form-control" placeholder="No.Telp" />
              <div class="input-group-text">
                <span class="bi bi-telephone"></span>
              </div>
            </div>
            <label class="visually-hidden" for="registerAlamat">Alamat</label>
            <div class="input-group mb-3">
              <input name="registerAlamat" type="text" class="form-control" placeholder="Alamat" />
              <div class="input-group-text">
                <span class="bi bi-geo-alt-fill"></span>
              </div>
            </div>
            <div class="input-group mb-3">
              <input name="registerNim" type="text" class="form-control" placeholder="NIM / NIS / ID Anggota (opsional)" />
              <div class="input-group-text"><span class="bi bi-card-text"></span></div>
            </div>
            <div class="input-group mb-3">
              <input name="registerProdi" type="text" class="form-control" placeholder="Prodi / Kelas (opsional)" />
              <div class="input-group-text"><span class="bi bi-mortarboard"></span></div>
            </div>
            <!--begin::Row-->
            <div class="row align-items-center mb-2">
              <div class="col-8">
                <div class="form-check">
                  <input class="form-check-input" type="checkbox" name="agreeTerms" value="1" id="flexCheckDefault" required />
                  <label class="form-check-label small" for="flexCheckDefault">
                    Saya setuju dengan <a href="#" data-bs-toggle="modal" data-bs-target="#termsModal">syarat &amp; ketentuan</a>
                  </label>
                </div>
              </div>
              <!-- /.col -->
              <div class="col-4">
                <div class="d-grid gap-2">
                  <button type="submit" class="btn btn-primary">Daftar</button>
                </div>
              </div>
              <!-- /.col -->
            </div>
            <!--end::Row-->
          </form>

          <!-- <div class="social-auth-links text-center mb-3 d-grid gap-2">
            <p>- OR -</p>
            <a href="#" class="btn btn-primary">
              <i class="bi bi-facebook me-2"></i> Sign up using Facebook
            </a>
            <a href="#" class="btn btn-danger">
              <i class="bi bi-google me-2"></i> Sign up using Google
            </a>
          </div> -->
          <!-- /.social-auth-links -->

          <p class="mb-0">
            <a href="index.php" class="text-center">Sudah punya akun? Masuk</a>
          </p>
        </div>
        <!-- /.register-card-body -->
      </div>
    </main>
    <!-- /.register-box -->

    <!--begin::Third Party Plugin(OverlayScrollbars)-->
    <script
      src="https://cdn.jsdelivr.net/npm/overlayscrollbars@2.17.1/browser/overlayscrollbars.browser.es6.min.js"
      crossorigin="anonymous"
    ></script>
    <!--end::Third Party Plugin(OverlayScrollbars)--><!--begin::Required Plugin(popperjs for Bootstrap 5)-->
    <script
      src="https://cdn.jsdelivr.net/npm/@popperjs/core@2.11.8/dist/umd/popper.min.js"
      crossorigin="anonymous"
    ></script>
    <!--end::Required Plugin(popperjs for Bootstrap 5)--><!--begin::Required Plugin(Bootstrap 5)-->
    <script
      src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/js/bootstrap.min.js"
      crossorigin="anonymous"
    ></script>
    <!--end::Required Plugin(Bootstrap 5)--><!--begin::Required Plugin(AdminLTE)-->
    <script src="/assets/js/adminlte.js"></script>
    <!--end::Required Plugin(AdminLTE)-->
    <!--begin::OverlayScrollbars Configure-->
    <script>
      const SELECTOR_SIDEBAR_WRAPPER = '.sidebar-wrapper';
      const Default = {
        scrollbarTheme: 'os-theme-light',
        scrollbarAutoHide: 'leave',
        scrollbarClickScroll: true,
      };
      document.addEventListener('DOMContentLoaded', function () {
        const sidebarWrapper = document.querySelector(SELECTOR_SIDEBAR_WRAPPER);

        // Disable OverlayScrollbars on mobile devices to prevent touch interference
        const isMobile = window.innerWidth <= 992;

        if (
          sidebarWrapper &&
          globalThis.OverlayScrollbarsGlobal?.OverlayScrollbars !== undefined &&
          !isMobile
        ) {
          OverlayScrollbarsGlobal.OverlayScrollbars(sidebarWrapper, {
            scrollbars: {
              theme: Default.scrollbarTheme,
              autoHide: Default.scrollbarAutoHide,
              clickScroll: Default.scrollbarClickScroll,
            },
          });
        }
      });
    </script>
    <!--end::OverlayScrollbars Configure-->

    <!--begin::Color Mode Toggle-->
    <!-- The light/dark/auto switcher ships in adminlte.js as the ColorMode
     module (since 4.1) — no page script needed. Only the no-flash snippet
     in <head> stays inline, because it must run before first paint. -->
    <!--end::Color Mode Toggle-->

    <!--end::Script-->

    <!-- Modal Syarat & Ketentuan -->
    <div class="modal fade" id="termsModal" tabindex="-1" aria-labelledby="termsModalLabel" aria-hidden="true">
      <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title" id="termsModalLabel">Syarat &amp; Ketentuan</h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
          </div>
          <div class="modal-body">
            <p class="mb-2">Dengan mendaftar di sistem ini, Anda menyetujui ketentuan berikut:</p>
            <ul class="mb-0">
              <li>Data yang diisikan (nama, email, tanggal lahir, dan nomor telepon) adalah benar.</li>
              <li>Akun digunakan sesuai hak akses pengelolaan data kunjungan perpustakaan.</li>
              <li>Menjaga kerahasiaan kata sandi akun masing-masing.</li>
            </ul>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Tutup</button>
            <button type="button" class="btn btn-primary" id="btnAcceptTerms" data-bs-dismiss="modal">Saya Setuju</button>
          </div>
        </div>
      </div>
    </div>
    <script>
      document.getElementById('btnAcceptTerms')?.addEventListener('click', function () {
        var cb = document.getElementById('flexCheckDefault');
        if (cb) cb.checked = true;
      });
    </script>
  </body>
  <!--end::Body-->
</html>
