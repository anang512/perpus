<?php
require_once __DIR__ . '/../lib/auth_check.php';
requireAdmin(); // laporan berisi data seluruh pengunjung

// Default rentang: Bulan Ini (lebih ramah untuk demo UAS), dengan tombol cepat Hari Ini / Minggu Ini / Semua
$today        = date('Y-m-d');
$weekStart    = date('Y-m-d', strtotime('monday this week'));
$weekEnd      = date('Y-m-d', strtotime('sunday this week'));
$monthStart   = date('Y-m-01');
$monthEnd     = date('Y-m-t');

$isAll        = (isset($_GET['semua']) && $_GET['semua'] === '1');
$start        = trim($_GET['dari'] ?? $monthStart);
$end          = trim($_GET['sampai'] ?? $monthEnd);
$prodiFilter  = trim($_GET['prodi'] ?? '');
$statusFilter = trim($_GET['status'] ?? '');
$searchQuery  = trim($_GET['q'] ?? '');

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $start)) $start = $monthStart;
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $end))   $end   = $monthEnd;
if ($start > $end) {
    $tmp = $start; $start = $end; $end = $tmp;
}

foreach (['start', 'end'] as $__k) {
    $__d = DateTime::createFromFormat('Y-m-d', $$__k);
    if (!$__d || $__d->format('Y-m-d') !== $$__k) { $$__k = ($__k === 'start') ? $monthStart : $monthEnd; }
}
$escStart  = mysqli_real_escape_string($conn, $start);
$escEnd    = mysqli_real_escape_string($conn, $end);
$escProdi  = mysqli_real_escape_string($conn, $prodiFilter);
$escSearch = mysqli_real_escape_string($conn, $searchQuery);

// Ambil daftar Program Studi untuk dropdown filter
$prodiOptions = [];
$prRes = @mysqli_query($conn, "SELECT DISTINCT prodi FROM tb_anggota WHERE prodi IS NOT NULL AND TRIM(prodi) <> '' ORDER BY prodi ASC");
if ($prRes) {
    while ($p = mysqli_fetch_assoc($prRes)) {
        $prodiOptions[] = $p['prodi'];
    }
}

// Bangun kondisi filter (Admin & Anggota sama-sama melihat SEMUA log pengunjung)
$whereParts = [];
if (!$isAll) {
    $whereParts[] = "k.tanggal BETWEEN '$escStart' AND '$escEnd'";
}
if ($prodiFilter !== '') {
    $whereParts[] = "a.prodi = '$escProdi'";
}
if ($statusFilter === 'aktif') {
    $whereParts[] = "k.jam_keluar IS NULL";
} elseif ($statusFilter === 'selesai') {
    $whereParts[] = "k.jam_keluar IS NOT NULL";
}
if ($searchQuery !== '') {
    $whereParts[] = "(a.nama LIKE '%$escSearch%' OR a.nim LIKE '%$escSearch%' OR k.nama_tamu LIKE '%$escSearch%' OR b.judul_buku LIKE '%$escSearch%' OR b.kode_buku LIKE '%$escSearch%' OR k.detail_tugas LIKE '%$escSearch%')";
}
$whereSql = $whereParts ? ('WHERE ' . implode(' AND ', $whereParts)) : '';

// Query utama TANPA join u.id_user yang sebelumnya menyebabkan query gagal diam-diam
$logs = [];
$queryError = '';
$sqlMain = "
    SELECT k.*,
           a.nim,
           a.nama AS nama_anggota,
           a.prodi AS prodi_anggota,
           b.judul_buku,
           b.kode_buku,
           b.penulis,
           b.kategori AS kategori_buku,
           b.stok AS stok_buku
    FROM tb_kunjungan k
    LEFT JOIN tb_anggota a ON k.id_anggota = a.id_anggota
    LEFT JOIN tb_buku b ON k.id_buku = b.id_buku
    $whereSql
    ORDER BY k.tanggal DESC, k.jam_masuk DESC, k.id_kunjungan DESC
";
// Peta lookup nama -> NIM & Prodi agar kunjungan akun anggota yang tersimpan lewat nama_tamu tetap terbaca sebagai Anggota
$anggotaByName = [];
$abnRes = @mysqli_query($conn, "SELECT id_anggota, nim, nama, prodi FROM tb_anggota");
if ($abnRes) {
    while ($ar = mysqli_fetch_assoc($abnRes)) {
        $key = strtolower(trim($ar['nama'] ?? ''));
        if ($key !== '' && !isset($anggotaByName[$key])) {
            $anggotaByName[$key] = $ar;
        }
    }
}
$userByName = [];
$ubnRes = @mysqli_query($conn, "SELECT nama_lengkap, no_identitas, prodi_kelas, role FROM table_user");
if ($ubnRes) {
    while ($ur = mysqli_fetch_assoc($ubnRes)) {
        $key = strtolower(trim($ur['nama_lengkap'] ?? ''));
        if ($key !== '' && !isset($userByName[$key])) {
            $userByName[$key] = $ur;
        }
    }
}

$res = mysqli_query($conn, $sqlMain);
if ($res) {
    while ($row = mysqli_fetch_assoc($res)) {
        // Lengkapi NIM / Prodi / Status Anggota jika id_anggota NULL namun nama cocok dengan tb_anggota atau table_user
        $rowNamaKey = strtolower(trim($row['nama_anggota'] ?: ($row['nama_tamu'] ?? '')));
        $row['_is_anggota'] = !empty($row['id_anggota']);
        if (!$row['_is_anggota'] && $rowNamaKey !== '') {
            if (isset($anggotaByName[$rowNamaKey])) {
                $match = $anggotaByName[$rowNamaKey];
                $row['nim']           = $match['nim'];
                $row['prodi_anggota'] = $match['prodi'];
                $row['_is_anggota']   = true;
            } elseif (isset($userByName[$rowNamaKey])) {
                $match = $userByName[$rowNamaKey];
                $row['nim']           = !empty($match['no_identitas']) ? $match['no_identitas'] : 'ANGGOTA';
                $row['prodi_anggota'] = !empty($match['prodi_kelas']) ? $match['prodi_kelas'] : 'Anggota';
                $row['_is_anggota']   = true;
            }
        }
        $logs[] = $row;
    }
} else {
    $queryError = mysqli_error($conn);
}

// Export Excel (CSV UTF-8 BOM) mengikuti filter aktif
if (isset($_GET['export']) && $_GET['export'] === 'excel') {
    $fileLabel = $isAll ? 'semua_data' : preg_replace('/[^0-9A-Za-z_-]/', '', $start . '_sd_' . $end);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="log_kunjungan_' . $fileLabel . '.csv"');
    $out = fopen('php://output', 'w');
    fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));
    $safe = function ($v) {  // cegah CSV/formula injection di Excel
        $v = (string)$v;
        return ($v !== '' && strpos("=+-@\t\r", $v[0]) !== false) ? "'" . $v : $v;
    };
    fputcsv($out, ['No', 'Tanggal', 'Jam Masuk', 'Jam Keluar', 'NIM / ID', 'Nama Pengunjung', 'Tipe', 'Program Studi', 'Kegiatan', 'Detail (Buku / Tugas)', 'Status']);
    $no = 1;
    foreach ($logs as $v) {
        $isAng  = !empty($v['_is_anggota']);
        $nama   = $v['nama_anggota'] ?: ($v['nama_tamu'] ?: 'Tamu Umum');
        $nim    = $v['nim'] ?: ($isAng ? 'ANGGOTA' : 'UMUM');
        $tipe   = $isAng ? 'Anggota' : 'Tamu Luar';
        $prodi  = $v['prodi_anggota'] ?: '-';
        $detail = !empty($v['judul_buku']) ? $v['judul_buku'] : (!empty($v['detail_tugas']) ? $v['detail_tugas'] : '-');
        $status = empty($v['jam_keluar']) ? 'Di Dalam' : 'Selesai';
        fputcsv($out, [
            $no++,
            $v['tanggal'],
            substr($v['jam_masuk'], 0, 5),
            $v['jam_keluar'] ? substr($v['jam_keluar'], 0, 5) : '-',
            $safe($nim),
            $safe($nama),
            $tipe,
            $safe($prodi),
            $v['keperluan'],
            $safe($detail),
            $status
        ]);
    }
    fclose($out);
    exit;
}

// Hitung KPI, Rekap Buku Terpopuler (Opsi B), Kegiatan, & Kunjungan per Tanggal
$totalTransaksi  = count($logs);
$uniqueVisitDays = [];
$uniqueVisitors  = [];
$kegiatanCount   = [];
$dailyUnique     = [];
$bookStats       = [];

foreach ($logs as $v) {
    $tgl = $v['tanggal'];
    if (!empty($v['id_anggota'])) {
        $vKey = 'A:' . $v['id_anggota'];
    } else {
        $vKey = 'G:' . strtolower(trim($v['nama_tamu'] ?: 'tamu umum'));
    }

    $uniqueVisitDays[$vKey . '|' . $tgl] = true;
    $uniqueVisitors[$vKey] = true;

    $keg = trim($v['keperluan'] ?: 'Lainnya');
    $kegiatanCount[$keg] = ($kegiatanCount[$keg] ?? 0) + 1;
    $dailyUnique[$tgl][$vKey] = true;

    if (!empty($v['id_buku']) && !empty($v['judul_buku'])) {
        $bid = (int)$v['id_buku'];
        if (!isset($bookStats[$bid])) {
            $bookStats[$bid] = [
                'kode'     => $v['kode_buku'] ?? '',
                'judul'    => $v['judul_buku'],
                'penulis'  => $v['penulis'] ?? '',
                'kategori' => $v['kategori_buku'] ?? '-',
                'stok'     => (int)($v['stok_buku'] ?? 0),
                'total'    => 0,
                'pinjam'   => 0,
                'baca'     => 0,
                'kembali'  => 0,
            ];
        }
        $bookStats[$bid]['total']++;
        if ($keg === 'Meminjam Buku')      $bookStats[$bid]['pinjam']++;
        if ($keg === 'Membaca Buku')       $bookStats[$bid]['baca']++;
        if ($keg === 'Mengembalikan Buku') $bookStats[$bid]['kembali']++;
    }
}

$totalKunjunganUnik = count($uniqueVisitDays);
$totalPengunjung    = count($uniqueVisitors);
arsort($kegiatanCount);
ksort($dailyUnique);

usort($bookStats, function ($a, $b) {
    return $b['total'] <=> $a['total'];
});
$topBooks = array_slice($bookStats, 0, 10);

// Total database anggota sesuai filter Prodi
$totalDbAnggota = 0;
$prodiWhere = $prodiFilter !== '' ? "WHERE prodi = '$escProdi'" : '';
$angRes = @mysqli_query($conn, "SELECT COUNT(*) AS jml FROM tb_anggota $prodiWhere");
if ($angRes && ($ar = mysqli_fetch_assoc($angRes))) {
    $totalDbAnggota = (int)$ar['jml'];
}

// Ringkasan & daftar pinjaman aktif dari tb_peminjaman (Opsi B)
$cntPinjamAktif = 0;
$cntTerlambat   = 0;
$cntDikembali   = 0;
$activeLoans    = [];

$pSumRes = @mysqli_query($conn, "SELECT status, COUNT(*) AS jml FROM tb_peminjaman GROUP BY status");
if ($pSumRes) {
    while ($ps = mysqli_fetch_assoc($pSumRes)) {
        if ($ps['status'] === 'Dipinjam')     $cntPinjamAktif = (int)$ps['jml'];
        if ($ps['status'] === 'Dikembalikan') $cntDikembali   = (int)$ps['jml'];
    }
}
$lateRes = @mysqli_query($conn, "SELECT COUNT(*) AS jml FROM tb_peminjaman WHERE status = 'Dipinjam' AND tgl_jatuh_tempo < CURDATE()");
if ($lateRes && ($lr = mysqli_fetch_assoc($lateRes))) {
    $cntTerlambat = (int)$lr['jml'];
}
$alRes = @mysqli_query($conn, "
    SELECT p.*, b.judul_buku, b.kode_buku
    FROM tb_peminjaman p
    LEFT JOIN tb_buku b ON p.id_buku = b.id_buku
    WHERE p.status = 'Dipinjam'
    ORDER BY p.tgl_jatuh_tempo ASC, p.id_pinjam DESC
    LIMIT 10
");
if ($alRes) {
    while ($al = mysqli_fetch_assoc($alRes)) {
        $activeLoans[] = $al;
    }
}

$exportParams = [
    'dari'   => $start,
    'sampai' => $end,
    'prodi'  => $prodiFilter,
    'status' => $statusFilter,
    'q'      => $searchQuery,
    'export' => 'excel'
];
if ($isAll) $exportParams['semua'] = '1';
$exportQuery = http_build_query($exportParams);

$pageTitle = 'PerpusKU | Rekapitulasi & Log Pengunjung';
include __DIR__ . '/../lib/layout_head.php';
?>
<style>
  .kpi-accent         { border-left: 4px solid var(--bs-primary) !important; }
  .kpi-accent-success { border-left: 4px solid var(--bs-success) !important; }
  .kpi-accent-warning { border-left: 4px solid #fd7e14 !important; }
  .log-scroll-wrap {
    max-height: 500px;
    overflow: auto;
  }
  .log-scroll-wrap thead th {
    position: sticky;
    top: 0;
    z-index: 2;
    background-color: var(--bs-tertiary-bg);
    box-shadow: inset 0 -1px 0 var(--bs-border-color);
  }
  .nav-pill-bar .btn { font-weight: 500; }
  @media print {
    .log-scroll-wrap { max-height: none !important; overflow: visible !important; }
    .no-print { display: none !important; }
  }
</style>
<body class="layout-fixed sidebar-expand-lg bg-body-tertiary">
  <div class="app-wrapper">
    <?php include __DIR__ . '/../lib/header.php'; ?>
    <?php include __DIR__ . '/../lib/sidebar.php'; ?>

    <main class="app-main">
      <div class="app-content-header no-print">
        <div class="container-fluid">
          <div class="row">
            <div class="col-sm-6">
              <h3 class="mb-0">Rekapitulasi &amp; Log Pengunjung</h3>
            </div>
            <div class="col-sm-6">
              <ol class="breadcrumb float-sm-end">
                <li class="breadcrumb-item"><a href="dashboard.php">Home</a></li>
                <li class="breadcrumb-item active">Laporan &amp; Log</li>
              </ol>
            </div>
          </div>
        </div>
      </div>

      <div class="app-content">
        <div class="container-fluid">

          <?php if ($queryError !== ''): ?>
            <div class="alert alert-danger">
              <i class="bi bi-exclamation-triangle-fill me-2"></i>
              <strong>Query error:</strong> <?= htmlspecialchars($queryError) ?>
            </div>
          <?php endif; ?>

          <!-- Bar Navigasi Cepat -->
          <div class="card shadow-sm mb-3 no-print">
            <div class="card-body py-2">
              <div class="row g-2 nav-pill-bar">
                <div class="col-md-4">
                  <a href="kunjungan.php" class="btn btn-outline-primary w-100">
                    <i class="bi bi-pencil-square me-1"></i>Form Kunjungan Pengunjung
                  </a>
                </div>
                <div class="col-md-4">
                  <a href="buku.php" class="btn btn-outline-primary w-100">
                    <i class="bi bi-book me-1"></i>Katalog Buku Perpustakaan
                  </a>
                </div>
                <div class="col-md-4">
                  <a href="laporan.php" class="btn btn-primary w-100">
                    <i class="bi bi-bar-chart-line me-1"></i>Rekapitulasi &amp; Log Kunjungan
                  </a>
                </div>
              </div>
            </div>
          </div>

          <!-- Bar Filter -->
          <div class="card shadow-sm mb-3 no-print">
            <div class="card-body">
              <form method="get" class="row g-2 align-items-end">
                <div class="col-md-2">
                  <label class="form-label small fw-semibold mb-1">Tanggal Mulai</label>
                  <input type="date" name="dari" value="<?= htmlspecialchars($start) ?>" class="form-control form-control-sm" />
                </div>
                <div class="col-md-2">
                  <label class="form-label small fw-semibold mb-1">Tanggal Akhir</label>
                  <input type="date" name="sampai" value="<?= htmlspecialchars($end) ?>" class="form-control form-control-sm" />
                </div>
                <div class="col-md-3">
                  <label class="form-label small fw-semibold mb-1">Program Studi</label>
                  <select name="prodi" class="form-select form-select-sm">
                    <option value="">Semua Program Studi</option>
                    <?php foreach ($prodiOptions as $opt): ?>
                      <option value="<?= htmlspecialchars($opt) ?>" <?= $prodiFilter === $opt ? 'selected' : '' ?>>
                        <?= htmlspecialchars($opt) ?>
                      </option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <div class="col-md-2">
                  <label class="form-label small fw-semibold mb-1">Status</label>
                  <select name="status" class="form-select form-select-sm">
                    <option value="">Semua Status</option>
                    <option value="aktif" <?= $statusFilter === 'aktif' ? 'selected' : '' ?>>Di Dalam</option>
                    <option value="selesai" <?= $statusFilter === 'selesai' ? 'selected' : '' ?>>Selesai</option>
                  </select>
                </div>
                <div class="col-md-3 d-flex gap-1 flex-wrap">
                  <button type="submit" class="btn btn-primary btn-sm flex-fill">
                    <i class="bi bi-funnel-fill me-1"></i>Tampilkan
                  </button>
                  <a href="laporan.php?<?= htmlspecialchars($exportQuery) ?>" class="btn btn-success btn-sm" title="Export Excel (CSV)">
                    <i class="bi bi-file-earmark-excel me-1"></i>Excel
                  </a>
                  <button type="button" onclick="window.print()" class="btn btn-outline-secondary btn-sm" title="Cetak Laporan">
                    <i class="bi bi-printer"></i>
                  </button>
                </div>

                <!-- Cari cepat & tombol rentang waktu -->
                <div class="col-md-5 mt-2">
                  <input type="text" name="q" value="<?= htmlspecialchars($searchQuery) ?>" class="form-control form-control-sm" placeholder="Cari nama, NIM, judul buku, atau tugas..." />
                </div>
                <div class="col-md-7 mt-2 d-flex flex-wrap gap-1 align-items-center">
                  <span class="small text-body-secondary me-1">Rentang cepat:</span>
                  <a href="laporan.php?dari=<?= $today ?>&sampai=<?= $today ?>" class="btn btn-outline-secondary btn-sm py-0 px-2 <?= (!$isAll && $start === $today && $end === $today) ? 'active' : '' ?>">Hari Ini</a>
                  <a href="laporan.php?dari=<?= $weekStart ?>&sampai=<?= $weekEnd ?>" class="btn btn-outline-secondary btn-sm py-0 px-2 <?= (!$isAll && $start === $weekStart && $end === $weekEnd) ? 'active' : '' ?>">Minggu Ini</a>
                  <a href="laporan.php?dari=<?= $monthStart ?>&sampai=<?= $monthEnd ?>" class="btn btn-outline-secondary btn-sm py-0 px-2 <?= (!$isAll && $start === $monthStart && $end === $monthEnd) ? 'active' : '' ?>">Bulan Ini</a>
                  <a href="laporan.php?semua=1" class="btn btn-outline-primary btn-sm py-0 px-2 <?= $isAll ? 'active' : '' ?>">Semua Data</a>
                </div>
              </form>
            </div>
          </div>

          <!-- Header Khusus Cetak -->
          <div class="d-none d-print-block text-center border-bottom pb-2 mb-3">
            <h4 class="fw-bold mb-1">REKAPITULASI &amp; LOG KUNJUNGAN PERPUSTAKAAN</h4>
            <div class="small">
              Periode: <?= $isAll ? 'Semua Data' : (date('d/m/Y', strtotime($start)) . ' s/d ' . date('d/m/Y', strtotime($end))) ?>
              <?= $prodiFilter !== '' ? ' | Program Studi: ' . htmlspecialchars($prodiFilter) : ' | Semua Program Studi' ?>
            </div>
          </div>

          <!-- 3 Kartu KPI -->
          <div class="row g-3 mb-3">
            <div class="col-md-4">
              <div class="card shadow-sm h-100 kpi-accent">
                <div class="card-body">
                  <div class="small fw-semibold text-body-secondary text-uppercase mb-1">Total Kunjungan Unik (Hari)</div>
                  <div class="display-6 fw-bold text-primary mb-1"><?= number_format($totalKunjunganUnik, 0, ',', '.') ?></div>
                  <div class="small text-body-secondary">1 pengunjung dihitung maks. 1x per hari</div>
                </div>
              </div>
            </div>
            <div class="col-md-4">
              <div class="card shadow-sm h-100 kpi-accent-success">
                <div class="card-body">
                  <div class="small fw-semibold text-body-secondary text-uppercase mb-1">Jumlah Pengunjung Berkunjung</div>
                  <div class="display-6 fw-bold text-success mb-1"><?= number_format($totalPengunjung, 0, ',', '.') ?></div>
                  <div class="small text-body-secondary">Pengunjung aktif pada filter terpilih</div>
                </div>
              </div>
            </div>
            <div class="col-md-4">
              <div class="card shadow-sm h-100 kpi-accent-warning">
                <div class="card-body">
                  <div class="small fw-semibold text-body-secondary text-uppercase mb-1">Total Database Anggota</div>
                  <div class="display-6 fw-bold mb-1" style="color:#fd7e14;"><?= number_format($totalDbAnggota, 0, ',', '.') ?></div>
                  <div class="small text-body-secondary"><?= $prodiFilter !== '' ? htmlspecialchars($prodiFilter) : 'Semua Program Studi' ?></div>
                </div>
              </div>
            </div>
          </div>

          <!-- OPSI B: Rekap Buku Terpopuler & Status Peminjaman -->
          <div class="card shadow-sm mb-3">
            <div class="card-header bg-transparent py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
              <div>
                <h6 class="mb-0 fw-semibold text-primary">
                  <i class="bi bi-trophy-fill text-warning me-1"></i>Buku Terpopuler &amp; Status Peminjaman
                </h6>
                <div class="small text-body-secondary">
                  Daftar buku yang paling sering dibaca/dipinjam pada periode terpilih beserta ringkasan status dari <strong>tb_peminjaman</strong>.
                </div>
              </div>
              <div class="d-flex flex-wrap gap-2">
                <span class="badge text-bg-primary px-2 py-2"><?= $cntPinjamAktif ?> Sedang Dipinjam</span>
                <span class="badge <?= $cntTerlambat > 0 ? 'text-bg-danger' : 'bg-secondary-subtle text-secondary-emphasis' ?> px-2 py-2"><?= $cntTerlambat ?> Terlambat</span>
                <span class="badge text-bg-success px-2 py-2"><?= $cntDikembali ?> Dikembalikan</span>
              </div>
            </div>
            <div class="card-body p-0">
              <div class="table-responsive">
                <table class="table table-bordered table-hover align-middle mb-0">
                  <thead>
                    <tr>
                      <th class="text-center" style="width:50px;">No</th>
                      <th>Judul Buku &amp; Penulis</th>
                      <th>Kategori</th>
                      <th class="text-center" style="width:120px;">Total Aktivitas</th>
                      <th class="text-center" style="width:95px;">Dipinjam</th>
                      <th class="text-center" style="width:95px;">Dibaca</th>
                      <th class="text-center" style="width:110px;">Stok Saat Ini</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php if (!empty($topBooks)): $no = 1; ?>
                      <?php foreach ($topBooks as $bk): ?>
                        <tr>
                          <td class="text-center fw-bold"><?= $no++ ?></td>
                          <td>
                            <div class="fw-semibold"><?= htmlspecialchars($bk['judul']) ?></div>
                            <div class="small text-body-secondary">
                              <?= htmlspecialchars(($bk['kode'] ? $bk['kode'] . ' · ' : '') . ($bk['penulis'] ?: '-')) ?>
                            </div>
                          </td>
                          <td>
                            <span class="badge rounded-pill bg-info-subtle text-info-emphasis"><?= htmlspecialchars($bk['kategori']) ?></span>
                          </td>
                          <td class="text-center fw-bold text-primary"><?= $bk['total'] ?>x</td>
                          <td class="text-center"><?= $bk['pinjam'] ?></td>
                          <td class="text-center"><?= $bk['baca'] ?></td>
                          <td class="text-center">
                            <span class="badge <?= $bk['stok'] > 0 ? 'text-bg-success' : 'text-bg-danger' ?>"><?= $bk['stok'] ?></span>
                          </td>
                        </tr>
                      <?php endforeach; ?>
                    <?php else: ?>
                      <tr>
                        <td colspan="7" class="text-center py-3 text-body-secondary">Belum ada aktivitas buku pada periode ini.</td>
                      </tr>
                    <?php endif; ?>
                  </tbody>
                </table>
              </div>

              <?php if (!empty($activeLoans)): ?>
                <div class="border-top p-3">
                  <div class="small fw-semibold text-uppercase text-body-secondary mb-2">
                    <i class="bi bi-journal-bookmark me-1"></i>Daftar Pinjaman Aktif (Terbaru / Paling Dekat Jatuh Tempo)
                  </div>
                  <div class="table-responsive">
                    <table class="table table-sm table-hover align-middle mb-0">
                      <thead>
                        <tr>
                          <th>Peminjam</th>
                          <th>Judul Buku</th>
                          <th>Tgl Pinjam</th>
                          <th>Jatuh Tempo</th>
                          <th class="text-center">Status</th>
                        </tr>
                      </thead>
                      <tbody>
                        <?php foreach ($activeLoans as $al): ?>
                          <?php $late = (date('Y-m-d') > $al['tgl_jatuh_tempo']); ?>
                          <tr>
                            <td class="fw-medium"><?= htmlspecialchars($al['nama_peminjam']) ?></td>
                            <td><?= htmlspecialchars($al['judul_buku'] ?: ('Buku #' . $al['id_buku'])) ?></td>
                            <td class="small"><?= date('d/m/Y', strtotime($al['tgl_pinjam'])) ?></td>
                            <td class="small <?= $late ? 'text-danger fw-semibold' : '' ?>"><?= date('d/m/Y', strtotime($al['tgl_jatuh_tempo'])) ?></td>
                            <td class="text-center">
                              <span class="badge <?= $late ? 'text-bg-danger' : 'text-bg-warning' ?>"><?= $late ? 'Terlambat' : 'Dipinjam' ?></span>
                            </td>
                          </tr>
                        <?php endforeach; ?>
                      </tbody>
                    </table>
                  </div>
                </div>
              <?php endif; ?>
            </div>
          </div>

          <!-- Rekap Frekuensi Kegiatan & Jumlah Kunjungan per Tanggal -->
          <div class="row g-3 mb-3">
            <div class="col-lg-7">
              <div class="card shadow-sm h-100">
                <div class="card-header bg-transparent py-2">
                  <h6 class="mb-0 fw-semibold text-primary">
                    <i class="bi bi-list-check me-1"></i>Rekap Frekuensi Kegiatan Perpustakaan
                  </h6>
                </div>
                <div class="card-body p-0">
                  <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                      <thead>
                        <tr>
                          <th class="ps-3">Jenis Kegiatan</th>
                          <th class="text-center pe-3" style="width:120px;">Jumlah</th>
                        </tr>
                      </thead>
                      <tbody>
                        <?php if (!empty($kegiatanCount)): ?>
                          <?php foreach ($kegiatanCount as $keg => $jml): ?>
                            <tr>
                              <td class="ps-3"><?= htmlspecialchars($keg) ?></td>
                              <td class="text-center pe-3 fw-bold"><?= $jml ?></td>
                            </tr>
                          <?php endforeach; ?>
                        <?php else: ?>
                          <tr><td colspan="2" class="text-center py-3 text-body-secondary">Belum ada aktivitas pada periode ini.</td></tr>
                        <?php endif; ?>
                      </tbody>
                    </table>
                  </div>
                </div>
              </div>
            </div>

            <div class="col-lg-5">
              <div class="card shadow-sm h-100">
                <div class="card-header bg-transparent py-2">
                  <h6 class="mb-0 fw-semibold text-primary">
                    <i class="bi bi-calendar-check me-1"></i>Jumlah Kunjungan per Tanggal
                  </h6>
                </div>
                <div class="card-body p-0">
                  <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                      <thead>
                        <tr>
                          <th class="ps-3">Tanggal</th>
                          <th class="text-center pe-3" style="width:150px;">Pengunjung Unik</th>
                        </tr>
                      </thead>
                      <tbody>
                        <?php if (!empty($dailyUnique)): ?>
                          <?php foreach ($dailyUnique as $tgl => $visitors): ?>
                            <tr>
                              <td class="ps-3"><?= date('d/m/Y', strtotime($tgl)) ?></td>
                              <td class="text-center pe-3 fw-bold text-primary"><?= count($visitors) ?></td>
                            </tr>
                          <?php endforeach; ?>
                        <?php else: ?>
                          <tr><td colspan="2" class="text-center py-3 text-body-secondary">Tidak ada kunjungan pada periode ini.</td></tr>
                        <?php endif; ?>
                      </tbody>
                    </table>
                  </div>
                </div>
              </div>
            </div>
          </div>

          <!-- Log Rincian Data Kunjungan (Read-Only untuk Semua Role) -->
          <div class="card shadow-sm mb-3">
            <div class="card-header bg-transparent py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
              <div>
                <h6 class="mb-0 fw-semibold text-primary">
                  <i class="bi bi-clock-history me-1"></i>Log Rincian Data Kunjungan
                </h6>
                <div class="small text-body-secondary">
                  Menampilkan seluruh riwayat transaksi kunjungan semua pengunjung sesuai filter aktif.
                </div>
              </div>
              <span class="badge text-bg-primary fs-6 px-3 py-2"><?= number_format($totalTransaksi, 0, ',', '.') ?> Transaksi</span>
            </div>
            <div class="card-body p-0">
              <div class="log-scroll-wrap">
                <table class="table table-bordered table-hover align-middle mb-0 text-nowrap">
                  <thead>
                    <tr>
                      <th class="text-center ps-3" style="width:50px;">No</th>
                      <th>Timestamp</th>
                      <th>NIM / ID</th>
                      <th>Nama Pengunjung</th>
                      <th>Tipe / Prodi</th>
                      <th>Kegiatan</th>
                      <th>Detail (Buku / Tugas)</th>
                      <th>Masuk - Keluar</th>
                      <th class="text-center pe-3">Status</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php if ($totalTransaksi > 0): $no = 1; ?>
                      <?php foreach ($logs as $v): ?>
                        <?php
                          $isAng    = !empty($v['_is_anggota']);
                          $nama     = $v['nama_anggota'] ?: ($v['nama_tamu'] ?: 'Tamu Umum');
                          $nim      = $v['nim'] ?: ($isAng ? 'ANGGOTA' : 'UMUM');
                          $tipeLbl  = $v['prodi_anggota'] ?: ($isAng ? 'Anggota' : 'Tamu Luar');
                          $isInside = empty($v['jam_keluar']);
                        ?>
                        <tr>
                          <td class="text-center ps-3"><?= $no++ ?></td>
                          <td class="small">
                            <?= date('d/m/Y', strtotime($v['tanggal'])) ?>
                            <span class="text-body-secondary"><?= htmlspecialchars(substr($v['jam_masuk'], 0, 8)) ?></span>
                          </td>
                          <td class="font-monospace small"><?= htmlspecialchars($nim) ?></td>
                          <td class="fw-semibold"><?= htmlspecialchars($nama) ?></td>
                          <td>
                            <span class="badge rounded-pill <?= $isAng ? 'bg-info-subtle text-info-emphasis' : 'bg-secondary-subtle text-secondary-emphasis' ?>">
                              <?= htmlspecialchars($tipeLbl) ?>
                            </span>
                          </td>
                          <td><?= htmlspecialchars($v['keperluan']) ?></td>
                          <td class="text-wrap" style="min-width:180px;">
                            <?php if (!empty($v['judul_buku'])): ?>
                              <i class="bi bi-book me-1 text-primary"></i><?= htmlspecialchars($v['judul_buku']) ?>
                            <?php elseif (!empty($v['detail_tugas'])): ?>
                              <i class="bi bi-pencil me-1 text-warning"></i><?= htmlspecialchars($v['detail_tugas']) ?>
                            <?php else: ?>
                              <span class="text-body-secondary">-</span>
                            <?php endif; ?>
                          </td>
                          <td class="small">
                            <?= substr($v['jam_masuk'], 0, 5) ?> &ndash; <?= $isInside ? '<span class="text-warning fw-semibold">Aktif</span>' : substr($v['jam_keluar'], 0, 5) ?>
                          </td>
                          <td class="text-center pe-3">
                            <?php if ($isInside): ?>
                              <span class="badge text-bg-warning">Di Dalam</span>
                            <?php else: ?>
                              <span class="badge text-bg-success">Selesai</span>
                            <?php endif; ?>
                          </td>
                        </tr>
                      <?php endforeach; ?>
                    <?php else: ?>
                      <tr>
                        <td colspan="9" class="text-center py-4 text-body-secondary">Tidak ada kunjungan pada periode ini.</td>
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