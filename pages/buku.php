<?php
require_once __DIR__ . '/../lib/auth_check.php';
require_once __DIR__ . '/../lib/koneksi.php';

$admin   = isAdmin();
$msg     = '';
$msgType = 'success';

// Proses CRUD POST (hanya admin)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$admin) {
        $msg = 'Akses ditolak: hanya admin yang dapat mengelola katalog buku.';
        $msgType = 'danger';
    } else {
    $aksi = $_POST['aksi'] ?? '';
    if ($aksi === 'tambah' || $aksi === 'edit') {
        $kode     = trim($_POST['kode_buku'] ?? '');
        $judul    = trim($_POST['judul_buku'] ?? '');
        $penulis  = trim($_POST['penulis'] ?? '');
        $jenis    = trim($_POST['jenis_buku'] ?? '');
        $kategori = trim($_POST['kategori'] ?? '');
        $rak      = trim($_POST['lokasi_rak'] ?? '');
        $stok     = min(100000, max(0, (int)($_POST['stok'] ?? 1)));
        $status   = $_POST['status'] ?? 'Tersedia';
        if (!in_array($status, ['Tersedia', 'Hanya Baca di Tempat', 'Dipinjam'], true)) $status = 'Tersedia';
        $kode = mb_substr($kode, 0, 30); $judul = mb_substr($judul, 0, 255); $penulis = mb_substr($penulis, 0, 150);
        $jenis = mb_substr($jenis, 0, 100); $kategori = mb_substr($kategori, 0, 100); $rak = mb_substr($rak, 0, 50);
        if ($kode === '' || $judul === '') { $msg = 'Kode dan judul buku wajib diisi.'; $msgType = 'warning'; $aksi = 'batal'; }

        if ($aksi === 'batal') {
            // validasi gagal; pesan sudah diisi
        } elseif ($aksi === 'tambah') {
            $stmt = mysqli_prepare($conn, "INSERT INTO tb_buku (kode_buku, judul_buku, penulis, jenis_buku, kategori, lokasi_rak, stok, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
            mysqli_stmt_bind_param($stmt, "ssssssis", $kode, $judul, $penulis, $jenis, $kategori, $rak, $stok, $status);
            if (mysqli_stmt_execute($stmt)) {
                $msg = 'Buku baru berhasil ditambahkan.';
            } else {
                $msg = 'Gagal menambahkan buku (kode buku mungkin sudah ada).';
                $msgType = 'danger';
            }
        } else {
            $id = (int)($_POST['id_buku'] ?? 0);
            $stmt = mysqli_prepare($conn, "UPDATE tb_buku SET kode_buku=?, judul_buku=?, penulis=?, jenis_buku=?, kategori=?, lokasi_rak=?, stok=?, status=? WHERE id_buku=?");
            mysqli_stmt_bind_param($stmt, "ssssssisi", $kode, $judul, $penulis, $jenis, $kategori, $rak, $stok, $status, $id);
            if (mysqli_stmt_execute($stmt)) {
                $msg = 'Data buku berhasil diperbarui.';
            } else {
                $msg = 'Gagal memperbarui data buku.';
                $msgType = 'danger';
            }
        }
    } elseif ($aksi === 'hapus') {
        $id = (int)($_POST['id_buku'] ?? 0);
        $aktif = db_row($conn, "SELECT COUNT(*) AS n FROM tb_peminjaman WHERE id_buku = ? AND status = 'Dipinjam'", 'i', $id);
        if ($aktif && (int)$aktif['n'] > 0) {
            $msg = 'Buku tidak bisa dihapus: masih ada ' . (int)$aktif['n'] . ' eksemplar yang sedang dipinjam.';
            $msgType = 'warning';
        } else {
            $stmt = mysqli_prepare($conn, "DELETE FROM tb_buku WHERE id_buku=?");
            mysqli_stmt_bind_param($stmt, "i", $id);
            mysqli_stmt_execute($stmt);
            $msg = 'Data buku berhasil dihapus.';
        }
    }
    }
}

// Ambil daftar jenis & kategori untuk filter dropdown
$jenisList = [];
$jr = @mysqli_query($conn, "SELECT DISTINCT jenis_buku FROM tb_buku ORDER BY jenis_buku ASC");
if ($jr) { while ($row = mysqli_fetch_assoc($jr)) $jenisList[] = $row['jenis_buku']; }

$katList = [];
$filterJenis = trim($_GET['jenis'] ?? '');
$katWhere = $filterJenis !== '' ? "WHERE jenis_buku = '" . mysqli_real_escape_string($conn, $filterJenis) . "'" : "";
$kr = @mysqli_query($conn, "SELECT DISTINCT kategori FROM tb_buku $katWhere ORDER BY kategori ASC");
if ($kr) { while ($row = mysqli_fetch_assoc($kr)) $katList[] = $row['kategori']; }

// Filter pencarian & pagination
$q              = trim($_GET['q'] ?? '');
$filterKategori = trim($_GET['kategori'] ?? '');
$page           = max(1, (int)($_GET['page'] ?? 1));
$perPage        = 25;
$offset         = ($page - 1) * $perPage;

$where = [];
if ($q !== '') {
    $esc = mysqli_real_escape_string($conn, $q);
    $where[] = "(judul_buku LIKE '%$esc%' OR penulis LIKE '%$esc%' OR kode_buku LIKE '%$esc%' OR kategori LIKE '%$esc%')";
}
if ($filterJenis !== '') {
    $esc = mysqli_real_escape_string($conn, $filterJenis);
    $where[] = "jenis_buku = '$esc'";
}
if ($filterKategori !== '') {
    $esc = mysqli_real_escape_string($conn, $filterKategori);
    $where[] = "kategori = '$esc'";
}
$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

$totalRows = 0;
$tr = @mysqli_query($conn, "SELECT COUNT(*) AS jml FROM tb_buku $whereSql");
if ($tr) $totalRows = (int)mysqli_fetch_assoc($tr)['jml'];
$totalPages = max(1, (int)ceil($totalRows / $perPage));

$booksRes = @mysqli_query($conn, "SELECT * FROM tb_buku $whereSql ORDER BY id_buku ASC LIMIT $perPage OFFSET $offset");

$pageTitle = 'PerpusKU | Katalog Buku';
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
            <div class="col-sm-6"><h3 class="mb-0">Katalog Buku</h3></div>
            <div class="col-sm-6">
              <ol class="breadcrumb float-sm-end">
                <li class="breadcrumb-item"><a href="dashboard.php">Home</a></li>
                <li class="breadcrumb-item active">Katalog Buku</li>
              </ol>
            </div>
          </div>
        </div>
      </div>

      <div class="app-content">
        <div class="container-fluid">
          <?php if ($msg): ?>
            <div class="alert alert-<?= $msgType ?> alert-dismissible fade show">
              <?= htmlspecialchars($msg) ?>
              <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
          <?php endif; ?>

          <div class="card shadow-sm">
            <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
              <h5 class="card-title mb-0">
                <i class="bi bi-journals text-primary me-2"></i>Daftar Koleksi Buku
                <span class="badge text-bg-secondary ms-1"><?= number_format($totalRows) ?> judul</span>
              </h5>
              <?php if ($admin): ?>
                <button type="button" class="btn btn-primary btn-sm" id="btnAddBook">
                  <i class="bi bi-plus-circle me-1"></i>Tambah Buku
                </button>
              <?php endif; ?>
            </div>

            <!-- Searchbar & Filter -->
            <div class="card-body border-bottom bg-body-tertiary">
              <form method="get" class="row g-2 align-items-end">
                <div class="col-md-4">
                  <label class="form-label small mb-1">Cari Judul / Penulis / Kode</label>
                  <div class="input-group input-group-sm">
                    <span class="input-group-text"><i class="bi bi-search"></i></span>
                    <input type="text" name="q" value="<?= htmlspecialchars($q) ?>" class="form-control" placeholder="Contoh: One Piece, Kalkulus, PHP..." />
                  </div>
                </div>
                <div class="col-md-3">
                  <label class="form-label small mb-1">Jenis Buku</label>
                  <select name="jenis" class="form-select form-select-sm" onchange="this.form.submit()">
                    <option value="">Semua Jenis</option>
                    <?php foreach ($jenisList as $j): ?>
                      <option value="<?= htmlspecialchars($j) ?>" <?= $filterJenis === $j ? 'selected' : '' ?>><?= htmlspecialchars($j) ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <div class="col-md-3">
                  <label class="form-label small mb-1">Kategori</label>
                  <select name="kategori" class="form-select form-select-sm">
                    <option value="">Semua Kategori</option>
                    <?php foreach ($katList as $k): ?>
                      <option value="<?= htmlspecialchars($k) ?>" <?= $filterKategori === $k ? 'selected' : '' ?>><?= htmlspecialchars($k) ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <div class="col-md-2 d-flex gap-1">
                  <button type="submit" class="btn btn-primary btn-sm w-100">Cari</button>
                  <a href="buku.php" class="btn btn-outline-secondary btn-sm">Reset</a>
                </div>
              </form>
            </div>

            <div class="card-body p-0 table-responsive">
              <table class="table table-hover table-striped align-middle mb-0">
                <thead>
                  <tr>
                    <th class="ps-3">Kode</th>
                    <th>Judul Buku</th>
                    <th>Penulis</th>
                    <th>Jenis / Kategori</th>
                    <th>Rak</th>
                    <th>Stok</th>
                    <th>Status</th>
                    <?php if ($admin): ?>
                      <th class="text-end pe-3">Aksi</th>
                    <?php endif; ?>
                  </tr>
                </thead>
                <tbody>
                  <?php if ($booksRes && mysqli_num_rows($booksRes) > 0): ?>
                    <?php while ($b = mysqli_fetch_assoc($booksRes)): ?>
                      <tr>
                        <td class="ps-3 font-monospace small"><?= htmlspecialchars($b['kode_buku']) ?></td>
                        <td class="fw-semibold"><?= htmlspecialchars($b['judul_buku']) ?></td>
                        <td class="small"><?= htmlspecialchars($b['penulis']) ?></td>
                        <td>
                          <span class="badge text-bg-info"><?= htmlspecialchars($b['jenis_buku']) ?></span>
                          <div class="small text-body-secondary mt-1"><?= htmlspecialchars($b['kategori']) ?></div>
                        </td>
                        <td class="small"><?= htmlspecialchars($b['lokasi_rak'] ?: '-') ?></td>
                        <td><?= (int)$b['stok'] ?></td>
                        <td>
                          <?php if ($b['status'] === 'Tersedia'): ?>
                            <span class="badge text-bg-success">Tersedia</span>
                          <?php elseif ($b['status'] === 'Hanya Baca di Tempat'): ?>
                            <span class="badge text-bg-warning">Baca di Tempat</span>
                          <?php else: ?>
                            <span class="badge text-bg-secondary">Dipinjam</span>
                          <?php endif; ?>
                        </td>
                        <?php if ($admin): ?>
                        <td class="text-end pe-3 text-nowrap">
                          <button type="button" class="btn btn-warning btn-sm btn-edit-book"
                            data-id="<?= $b['id_buku'] ?>"
                            data-kode="<?= htmlspecialchars($b['kode_buku'], ENT_QUOTES) ?>"
                            data-judul="<?= htmlspecialchars($b['judul_buku'], ENT_QUOTES) ?>"
                            data-penulis="<?= htmlspecialchars($b['penulis'], ENT_QUOTES) ?>"
                            data-jenis="<?= htmlspecialchars($b['jenis_buku'], ENT_QUOTES) ?>"
                            data-kategori="<?= htmlspecialchars($b['kategori'], ENT_QUOTES) ?>"
                            data-rak="<?= htmlspecialchars($b['lokasi_rak'] ?? '', ENT_QUOTES) ?>"
                            data-stok="<?= (int)$b['stok'] ?>"
                            data-status="<?= htmlspecialchars($b['status'], ENT_QUOTES) ?>">
                            Edit
                          </button>
                          <form method="post" class="d-inline" onsubmit="return confirm('Hapus buku ini?');">
<?= csrf_field() ?>
                            <input type="hidden" name="aksi" value="hapus" />
                            <input type="hidden" name="id_buku" value="<?= $b['id_buku'] ?>" />
                            <button type="submit" class="btn btn-danger btn-sm">Hapus</button>
                          </form>
                        </td>
                        <?php endif; ?>
                      </tr>
                    <?php endwhile; ?>
                  <?php else: ?>
                    <tr><td colspan="<?= $admin ? 8 : 7 ?>" class="text-center py-4 text-body-secondary">Buku tidak ditemukan. Import <code>database_buku_1000.sql</code> jika tabel masih kosong.</td></tr>
                  <?php endif; ?>
                </tbody>
              </table>
            </div>

            <!-- Pagination -->
            <?php if ($totalPages > 1): ?>
              <div class="card-footer d-flex flex-wrap justify-content-between align-items-center gap-2">
                <span class="small text-body-secondary">Halaman <?= $page ?> dari <?= $totalPages ?> (Total <?= number_format($totalRows) ?> buku)</span>
                <ul class="pagination pagination-sm mb-0">
                  <?php
                    $qs = $_GET;
                    $startP = max(1, $page - 2);
                    $endP   = min($totalPages, $page + 2);
                    if ($page > 1): $qs['page'] = $page - 1; ?>
                      <li class="page-item"><a class="page-link" href="?<?= http_build_query($qs) ?>">&laquo;</a></li>
                    <?php endif;
                    for ($p = $startP; $p <= $endP; $p++): $qs['page'] = $p; ?>
                      <li class="page-item <?= $p === $page ? 'active' : '' ?>"><a class="page-link" href="?<?= http_build_query($qs) ?>"><?= $p ?></a></li>
                    <?php endfor;
                    if ($page < $totalPages): $qs['page'] = $page + 1; ?>
                      <li class="page-item"><a class="page-link" href="?<?= http_build_query($qs) ?>">&raquo;</a></li>
                    <?php endif; ?>
                </ul>
              </div>
            <?php endif; ?>
          </div>
        </div>
      </div>
    </main>

    <?php include __DIR__ . '/../lib/footer.php'; ?>
  </div>

  <?php if ($admin): ?>
  <!-- Modal Tambah/Edit Buku -->
  <div class="modal fade" id="bookModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <form method="post" class="modal-content">
<?= csrf_field() ?>
        <div class="modal-header">
          <h5 class="modal-title" id="bookModalTitle">Tambah Buku</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <input type="hidden" name="aksi" id="bookAksi" value="tambah" />
          <input type="hidden" name="id_buku" id="bookId" value="" />
          <div class="row g-2 mb-3">
            <div class="col-5">
              <label class="form-label small fw-semibold">Kode Buku</label>
              <input type="text" name="kode_buku" id="bookKode" class="form-control" placeholder="BK-1001" required />
            </div>
            <div class="col-7">
              <label class="form-label small fw-semibold">Lokasi Rak</label>
              <input type="text" name="lokasi_rak" id="bookRak" class="form-control" placeholder="Rak A1 / Digital" />
            </div>
          </div>
          <div class="mb-3">
            <label class="form-label small fw-semibold">Judul Buku</label>
            <input type="text" name="judul_buku" id="bookJudul" class="form-control" required />
          </div>
          <div class="mb-3">
            <label class="form-label small fw-semibold">Penulis</label>
            <input type="text" name="penulis" id="bookPenulis" class="form-control" required />
          </div>
          <div class="row g-2 mb-3">
            <div class="col-6">
              <label class="form-label small fw-semibold">Jenis Buku</label>
              <input type="text" name="jenis_buku" id="bookJenis" list="jenisDatalist" class="form-control" placeholder="Buku Fiksi" required />
              <datalist id="jenisDatalist">
                <?php foreach ($jenisList as $j): ?><option value="<?= htmlspecialchars($j) ?>"><?php endforeach; ?>
              </datalist>
            </div>
            <div class="col-6">
              <label class="form-label small fw-semibold">Kategori</label>
              <input type="text" name="kategori" id="bookKategori" class="form-control" placeholder="Novel / Manga / Matematika" required />
            </div>
          </div>
          <div class="row g-2">
            <div class="col-4">
              <label class="form-label small fw-semibold">Stok</label>
              <input type="number" name="stok" id="bookStok" class="form-control" min="0" value="3" required />
            </div>
            <div class="col-8">
              <label class="form-label small fw-semibold">Status</label>
              <select name="status" id="bookStatus" class="form-select">
                <option value="Tersedia">Tersedia</option>
                <option value="Hanya Baca di Tempat">Hanya Baca di Tempat</option>
                <option value="Dipinjam">Dipinjam</option>
              </select>
            </div>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
          <button type="submit" class="btn btn-primary">Simpan</button>
        </div>
      </form>
    </div>
  </div>

  <?php endif; ?>

  <?php include __DIR__ . '/../lib/layout_scripts.php'; ?>
  <?php if ($admin): ?>
  <script>
    const bookModal = new bootstrap.Modal(document.getElementById('bookModal'));
    document.getElementById('btnAddBook').addEventListener('click', () => {
      document.getElementById('bookModalTitle').textContent = 'Tambah Buku Baru';
      document.getElementById('bookAksi').value = 'tambah';
      document.getElementById('bookId').value = '';
      document.getElementById('bookKode').value = '';
      document.getElementById('bookJudul').value = '';
      document.getElementById('bookPenulis').value = '';
      document.getElementById('bookJenis').value = '';
      document.getElementById('bookKategori').value = '';
      document.getElementById('bookRak').value = '';
      document.getElementById('bookStok').value = '3';
      document.getElementById('bookStatus').value = 'Tersedia';
      bookModal.show();
    });
    document.querySelectorAll('.btn-edit-book').forEach(btn => {
      btn.addEventListener('click', () => {
        document.getElementById('bookModalTitle').textContent = 'Edit Data Buku';
        document.getElementById('bookAksi').value = 'edit';
        document.getElementById('bookId').value = btn.dataset.id;
        document.getElementById('bookKode').value = btn.dataset.kode;
        document.getElementById('bookJudul').value = btn.dataset.judul;
        document.getElementById('bookPenulis').value = btn.dataset.penulis;
        document.getElementById('bookJenis').value = btn.dataset.jenis;
        document.getElementById('bookKategori').value = btn.dataset.kategori;
        document.getElementById('bookRak').value = btn.dataset.rak;
        document.getElementById('bookStok').value = btn.dataset.stok;
        document.getElementById('bookStatus').value = btn.dataset.status;
        bookModal.show();
      });
    });
  </script>
  <?php endif; ?>
</body>
</html>