<?php
require_once __DIR__ . '/../lib/auth_check.php';
require_once __DIR__ . '/../lib/koneksi.php';

$today = date('Y-m-d');
$monthPrefix = date('Y-m');

$statToday = 0;
$statMonth = 0;
$statInside = 0;
$statMembers = 0;

$r1 = @mysqli_query($conn, "SELECT COUNT(*) AS c FROM tb_kunjungan WHERE tanggal = '$today'");
if ($r1) $statToday = (int)mysqli_fetch_assoc($r1)['c'];

$r2 = @mysqli_query($conn, "SELECT COUNT(*) AS c FROM tb_kunjungan WHERE DATE_FORMAT(tanggal, '%Y-%m') = '$monthPrefix'");
if ($r2) $statMonth = (int)mysqli_fetch_assoc($r2)['c'];

$r3 = @mysqli_query($conn, "SELECT COUNT(*) AS c FROM tb_kunjungan WHERE jam_keluar IS NULL");
if ($r3) $statInside = (int)mysqli_fetch_assoc($r3)['c'];

$r4 = @mysqli_query($conn, "SELECT COUNT(*) AS c FROM tb_anggota");
if ($r4) $statMembers = (int)mysqli_fetch_assoc($r4)['c'];

// Chart data 7 hari terakhir
$chartLabels = [];
$chartValues = [];
for ($i = 6; $i >= 0; $i--) {
    $d = date('Y-m-d', strtotime("-$i days"));
    $chartLabels[] = date('d M', strtotime($d));
    $rc = @mysqli_query($conn, "SELECT COUNT(*) AS c FROM tb_kunjungan WHERE tanggal = '$d'");
    $chartValues[] = $rc ? (int)mysqli_fetch_assoc($rc)['c'] : 0;
}

// Kunjungan terbaru
$recentVisits = @mysqli_query($conn, "
    SELECT k.*, a.nim, a.nama AS nama_anggota
    FROM tb_kunjungan k
    LEFT JOIN tb_anggota a ON k.id_anggota = a.id_anggota
    ORDER BY k.id_kunjungan DESC
    LIMIT 6
");

$pageTitle = 'PerpusKU | Dashboard';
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
              <h3 class="mb-0">Dashboard</h3>
            </div>
            <div class="col-sm-6">
              <ol class="breadcrumb float-sm-end">
                <li class="breadcrumb-item"><a href="dashboard.php">Home</a></li>
                <li class="breadcrumb-item active">Dashboard</li>
              </ol>
            </div>
          </div>
        </div>
      </div>

      <div class="app-content">
        <div class="container-fluid">
          <!-- 4 Small Boxes -->
          <div class="row g-3 mb-4">
            <div class="col-lg-3 col-6">
              <div class="small-box text-bg-primary">
                <div class="inner">
                  <h3><?= $statToday ?></h3>
                  <p>Kunjungan Hari Ini</p>
                </div>
                <i class="small-box-icon bi bi-person-check-fill"></i>
                <a href="kunjungan.php" class="small-box-footer link-light link-underline-opacity-0">
                  Lihat detail <i class="bi bi-arrow-right-circle ms-1"></i>
                </a>
              </div>
            </div>

            <div class="col-lg-3 col-6">
              <div class="small-box text-bg-success">
                <div class="inner">
                  <h3><?= $statMonth ?></h3>
                  <p>Total Bulan Ini</p>
                </div>
                <i class="small-box-icon bi bi-calendar-check-fill"></i>
                <a href="laporan.php" class="small-box-footer link-light link-underline-opacity-0">
                  Buka laporan <i class="bi bi-arrow-right-circle ms-1"></i>
                </a>
              </div>
            </div>

            <div class="col-lg-3 col-6">
              <div class="small-box text-bg-warning">
                <div class="inner">
                  <h3><?= $statInside ?></h3>
                  <p>Sedang di Dalam</p>
                </div>
                <i class="small-box-icon bi bi-clock-fill"></i>
                <a href="kunjungan.php?status=aktif" class="small-box-footer link-dark link-underline-opacity-0">
                  Catat jam keluar <i class="bi bi-arrow-right-circle ms-1"></i>
                </a>
              </div>
            </div>

            <div class="col-lg-3 col-6">
              <div class="small-box text-bg-info">
                <div class="inner">
                  <h3><?= $statMembers ?></h3>
                  <p>Anggota Terdaftar</p>
                </div>
                <i class="small-box-icon bi bi-people-fill"></i>
                <a href="anggota.php" class="small-box-footer link-dark link-underline-opacity-0">
                  Kelola anggota <i class="bi bi-arrow-right-circle ms-1"></i>
                </a>
              </div>
            </div>
          </div>

          <!-- Chart & Recent Visits -->
          <div class="row g-3">
            <div class="col-lg-7">
              <div class="card shadow-sm h-100">
                <div class="card-header d-flex justify-content-between align-items-center">
                  <h5 class="card-title mb-0">
                    <i class="bi bi-bar-chart-fill text-primary me-2"></i>Grafik Kunjungan 7 Hari Terakhir
                  </h5>
                  <span class="badge text-bg-secondary"><?= date('M Y') ?></span>
                </div>
                <div class="card-body">
                  <div style="position: relative; height: 280px;">
                    <canvas id="visitsChart"></canvas>
                  </div>
                </div>
              </div>
            </div>

            <div class="col-lg-5">
              <div class="card shadow-sm h-100">
                <div class="card-header d-flex justify-content-between align-items-center">
                  <h5 class="card-title mb-0">
                    <i class="bi bi-clock-history text-success me-2"></i>Kunjungan Terbaru
                  </h5>
                  <a href="kunjungan.php" class="btn btn-sm btn-outline-primary">Semua</a>
                </div>
                <div class="card-body p-0 table-responsive">
                  <table class="table table-hover align-middle mb-0">
                    <thead>
                      <tr>
                        <th>Pengunjung</th>
                        <th>Keperluan</th>
                        <th class="text-end">Status</th>
                      </tr>
                    </thead>
                    <tbody>
                      <?php if ($recentVisits && mysqli_num_rows($recentVisits) > 0): ?>
                        <?php while ($v = mysqli_fetch_assoc($recentVisits)): ?>
                          <?php
                            $nama = $v['nama_anggota'] ?: ($v['nama_tamu'] ?: 'Tamu Umum');
                            $idLabel = $v['nim'] ?: 'UMUM';
                            $isInside = empty($v['jam_keluar']);
                          ?>
                          <tr>
                            <td>
                              <div class="fw-semibold"><?= htmlspecialchars($nama) ?></div>
                              <div class="small text-body-secondary"><?= htmlspecialchars($idLabel) ?> • <?= substr($v['jam_masuk'], 0, 5) ?></div>
                            </td>
                            <td class="small"><?= htmlspecialchars($v['keperluan']) ?></td>
                            <td class="text-end">
                              <?php if ($isInside): ?>
                                <span class="badge text-bg-warning">Di Dalam</span>
                              <?php else: ?>
                                <span class="badge text-bg-success">Selesai</span>
                              <?php endif; ?>
                            </td>
                          </tr>
                        <?php endwhile; ?>
                      <?php else: ?>
                        <tr>
                          <td colspan="3" class="text-center text-body-secondary py-4">Belum ada data kunjungan. Import <code>database_perpus.sql</code> terlebih dahulu.</td>
                        </tr>
                      <?php endif; ?>
                    </tbody>
                  </table>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
    </main>

    <?php include __DIR__ . '/../lib/footer.php'; ?>
  </div>

  <?php include __DIR__ . '/../lib/layout_scripts.php'; ?>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
  const ctx = document.getElementById('visitsChart');
  let visitsChart = null;

  function getChartColors() {
    const isDark = document.documentElement.getAttribute('data-bs-theme') === 'dark';
    return {
      tick: isDark ? '#ced4da' : '#495057',
      grid: isDark ? 'rgba(255, 255, 255, 0.12)' : 'rgba(0, 0, 0, 0.08)'
    };
  }

  if (ctx) {
    const c = getChartColors();
    visitsChart = new Chart(ctx, {
      type: 'bar',
      data: {
        labels: <?= json_encode($chartLabels) ?>,
        datasets: [{
          label: 'Jumlah Pengunjung',
          data: <?= json_encode($chartValues) ?>,
          backgroundColor: 'rgba(13, 110, 253, 0.85)',
          borderRadius: 5
        }]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: { legend: { display: false } },
        scales: {
          x: {
            ticks: { color: c.tick },
            grid: { color: c.grid }
          },
          y: {
            beginAtZero: true,
            ticks: { precision: 0, color: c.tick },
            grid: { color: c.grid }
          }
        }
      }
    });

    // Update warna grafik otomatis saat tombol ganti tema diklik
    document.getElementById('themeToggleBtn')?.addEventListener('click', function () {
      setTimeout(() => {
        const nc = getChartColors();
        visitsChart.options.scales.x.ticks.color = nc.tick;
        visitsChart.options.scales.x.grid.color = nc.grid;
        visitsChart.options.scales.y.ticks.color = nc.tick;
        visitsChart.options.scales.y.grid.color = nc.grid;
        visitsChart.update();
      }, 20);
    });
  }
</script>

  <script>
    const ctx = document.getElementById('visitsChart');
    if (ctx) {
      new Chart(ctx, {
        type: 'bar',
        data: {
          labels: <?= json_encode($chartLabels) ?>,
          datasets: [{
            label: 'Jumlah Pengunjung',
            data: <?= json_encode($chartValues) ?>,
            backgroundColor: 'rgba(13, 110, 253, 0.85)',
            borderRadius: 5
          }]
        },
        options: {
          responsive: true,
          maintainAspectRatio: false,
          plugins: { legend: { display: false } },
          scales: {
            y: { beginAtZero: true, ticks: { precision: 0 } }
          }
        }
      });
    }
  </script>
</body>
</html>
