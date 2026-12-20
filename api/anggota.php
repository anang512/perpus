<?php
require_once __DIR__ . '/../lib/auth_check.php';
requireAdmin();
require_once __DIR__ . '/../lib/koneksi.php';

$msg = '';
$msgType = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = $_POST['aksi'] ?? '';
    if ($aksi === 'tambah' || $aksi === 'edit') {
        $nim   = trim($_POST['nim'] ?? '');
        $nama  = trim($_POST['nama'] ?? '');
        $prodi = trim($_POST['prodi'] ?? '');
        $no_hp = trim($_POST['no_hp'] ?? '');
        $nim = mb_substr($nim, 0, 30); $nama = mb_substr($nama, 0, 100); $prodi = mb_substr($prodi, 0, 100); $no_hp = mb_substr($no_hp, 0, 20);

        if ($aksi === 'tambah') {
            $stmt = mysqli_prepare($conn, "INSERT INTO tb_anggota (nim, nama, prodi, no_hp) VALUES (?, ?, ?, ?)");
            mysqli_stmt_bind_param($stmt, "ssss", $nim, $nama, $prodi, $no_hp);
            if (mysqli_stmt_execute($stmt)) {
                $msg = 'Anggota baru berhasil ditambahkan.';
            } else {
                $msg = 'Gagal menambahkan anggota (NIM mungkin sudah ada).';
                $msgType = 'danger';
            }
        } else {
            $id = (int)($_POST['id_anggota'] ?? 0);
            $stmt = mysqli_prepare($conn, "UPDATE tb_anggota SET nim=?, nama=?, prodi=?, no_hp=? WHERE id_anggota=?");
            mysqli_stmt_bind_param($stmt, "ssssi", $nim, $nama, $prodi, $no_hp, $id);
            if (mysqli_stmt_execute($stmt)) {
                $msg = 'Data anggota berhasil diperbarui.';
            } else {
                $msg = 'Gagal memperbarui data anggota.';
                $msgType = 'danger';
            }
        }
    } elseif ($aksi === 'hapus') {
        $id = (int)($_POST['id_anggota'] ?? 0);
        $aktif = db_row($conn, "SELECT COUNT(*) AS n FROM tb_peminjaman WHERE id_anggota = ? AND status = 'Dipinjam'", 'i', $id);
        if ($aktif && (int)$aktif['n'] > 0) {
            $msg = 'Anggota tidak bisa dihapus: masih memiliki ' . (int)$aktif['n'] . ' buku yang belum dikembalikan.';
            $msgType = 'warning';
        } else {
            $stmt = mysqli_prepare($conn, "DELETE FROM tb_anggota WHERE id_anggota=?");
            mysqli_stmt_bind_param($stmt, "i", $id);
            mysqli_stmt_execute($stmt);
            $msg = 'Data anggota berhasil dihapus.';
        }
    }
}

$q = trim($_GET['q'] ?? '');
$where = '';
if ($q !== '') {
    $esc = mysqli_real_escape_string($conn, $q);
    $where = "WHERE nim LIKE '%$esc%' OR nama LIKE '%$esc%' OR prodi LIKE '%$esc%'";
}
$membersRes = @mysqli_query($conn, "SELECT * FROM tb_anggota $where ORDER BY id_anggota DESC");

$pageTitle = 'PerpusKU | Data Anggota';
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
            <div class="col-sm-6"><h3 class="mb-0">Data Anggota</h3></div>
            <div class="col-sm-6">
              <ol class="breadcrumb float-sm-end">
                <li class="breadcrumb-item"><a href="dashboard.php">Home</a></li>
                <li class="breadcrumb-item active">Data Anggota</li>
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
              <h5 class="card-title mb-0">Master Data Anggota Perpustakaan</h5>
              <button type="button" class="btn btn-success btn-sm" id="btnOpenAddMember">
                <i class="bi bi-person-plus-fill me-1"></i>Tambah Anggota
              </button>
            </div>

            <div class="card-body border-bottom bg-body-tertiary">
              <form method="get" class="row g-2">
                <div class="col-md-5">
                  <input type="text" name="q" value="<?= htmlspecialchars($q) ?>" class="form-control form-control-sm" placeholder="Cari NIM, nama, atau jurusan..." />
                </div>
                <div class="col-auto">
                  <button type="submit" class="btn btn-success btn-sm">Cari</button>
                  <a href="anggota.php" class="btn btn-outline-secondary btn-sm">Reset</a>
                </div>
              </form>
            </div>

            <div class="card-body p-0 table-responsive">
              <table class="table table-hover table-striped align-middle mb-0">
                <thead>
                  <tr>
                    <th class="ps-3">No</th>
                    <th>NIM / NIS</th>
                    <th>Nama Lengkap</th>
                    <th>Prodi / Kelas</th>
                    <th>No. HP</th>
                    <th class="text-end pe-3">Aksi</th>
                  </tr>
                </thead>
                <tbody>
                  <?php if ($membersRes && mysqli_num_rows($membersRes) > 0): $no = 1; ?>
                    <?php while ($m = mysqli_fetch_assoc($membersRes)): ?>
                      <tr>
                        <td class="ps-3"><?= $no++ ?></td>
                        <td class="font-monospace small"><?= htmlspecialchars($m['nim']) ?></td>
                        <td class="fw-semibold"><?= htmlspecialchars($m['nama']) ?></td>
                        <td><?= htmlspecialchars($m['prodi']) ?></td>
                        <td><?= htmlspecialchars($m['no_hp']) ?></td>
                        <td class="text-end pe-3 text-nowrap">
                          <button type="button" class="btn btn-warning btn-sm btn-edit-member"
                            data-id="<?= $m['id_anggota'] ?>"
                            data-nim="<?= htmlspecialchars($m['nim'], ENT_QUOTES) ?>"
                            data-nama="<?= htmlspecialchars($m['nama'], ENT_QUOTES) ?>"
                            data-prodi="<?= htmlspecialchars($m['prodi'], ENT_QUOTES) ?>"
                            data-hp="<?= htmlspecialchars($m['no_hp'], ENT_QUOTES) ?>">
                            Edit
                          </button>
                          <form method="post" class="d-inline" onsubmit="return confirm('Yakin ingin menghapus anggota ini?');">
<?= csrf_field() ?>
                            <input type="hidden" name="aksi" value="hapus" />
                            <input type="hidden" name="id_anggota" value="<?= $m['id_anggota'] ?>" />
                            <button type="submit" class="btn btn-danger btn-sm">Hapus</button>
                          </form>
                        </td>
                      </tr>
                    <?php endwhile; ?>
                  <?php else: ?>
                    <tr><td colspan="6" class="text-center py-4 text-body-secondary">Belum ada data anggota.</td></tr>
                  <?php endif; ?>
                </tbody>
              </table>
            </div>
          </div>
        </div>
      </div>
    </main>

    <?php include __DIR__ . '/../lib/footer.php'; ?>
  </div>

  <!-- Modal Tambah/Edit Anggota -->
  <div class="modal fade" id="memberModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <form method="post" class="modal-content">
<?= csrf_field() ?>
        <div class="modal-header">
          <h5 class="modal-title" id="memberModalTitle">Tambah Anggota</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <input type="hidden" name="aksi" id="memberAksi" value="tambah" />
          <input type="hidden" name="id_anggota" id="memberId" value="" />
          <div class="mb-3">
            <label class="form-label small fw-semibold">NIM / NIS / ID Anggota</label>
            <input type="text" name="nim" id="memberNim" class="form-control" required />
          </div>
          <div class="mb-3">
            <label class="form-label small fw-semibold">Nama Lengkap</label>
            <input type="text" name="nama" id="memberNama" class="form-control" required />
          </div>
          <div class="mb-3">
            <label class="form-label small fw-semibold">Program Studi / Kelas</label>
            <input type="text" name="prodi" id="memberProdi" class="form-control" required />
          </div>
          <div>
            <label class="form-label small fw-semibold">No. HP</label>
            <input type="text" name="no_hp" id="memberHp" class="form-control" required />
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
          <button type="submit" class="btn btn-success">Simpan</button>
        </div>
      </form>
    </div>
  </div>

  <?php include __DIR__ . '/../lib/layout_scripts.php'; ?>
  <script>
    const memberModal = new bootstrap.Modal(document.getElementById('memberModal'));
    document.getElementById('btnOpenAddMember').addEventListener('click', () => {
      document.getElementById('memberModalTitle').textContent = 'Tambah Anggota Baru';
      document.getElementById('memberAksi').value = 'tambah';
      document.getElementById('memberId').value = '';
      document.getElementById('memberNim').value = '';
      document.getElementById('memberNama').value = '';
      document.getElementById('memberProdi').value = '';
      document.getElementById('memberHp').value = '';
      memberModal.show();
    });

    document.querySelectorAll('.btn-edit-member').forEach(btn => {
      btn.addEventListener('click', () => {
        document.getElementById('memberModalTitle').textContent = 'Edit Data Anggota';
        document.getElementById('memberAksi').value = 'edit';
        document.getElementById('memberId').value = btn.dataset.id;
        document.getElementById('memberNim').value = btn.dataset.nim;
        document.getElementById('memberNama').value = btn.dataset.nama;
        document.getElementById('memberProdi').value = btn.dataset.prodi;
        document.getElementById('memberHp').value = btn.dataset.hp;
        memberModal.show();
      });
    });
  </script>
</body>
</html>
