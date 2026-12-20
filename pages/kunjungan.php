<?php
require_once __DIR__ . '/../lib/auth_check.php';
require_once __DIR__ . '/../lib/pinjam.php';

$uid     = (int)($_SESSION['id_user'] ?? 0);
$admin   = isAdmin();
$msg     = $_SESSION['flash_kunjungan_msg'] ?? '';
$msgType = $_SESSION['flash_kunjungan_type'] ?? 'success';
unset($_SESSION['flash_kunjungan_msg'], $_SESSION['flash_kunjungan_type']);

$keperluanOptions = ['Membaca Buku', 'Meminjam Buku', 'Mengembalikan Buku', 'Mengerjakan Tugas', 'Akses Komputer / Wi-Fi'];
$bookRequiredOps  = ['Membaca Buku', 'Meminjam Buku', 'Mengembalikan Buku'];

function valid_date(string $d): bool {
    $x = DateTime::createFromFormat('Y-m-d', $d);
    return $x && $x->format('Y-m-d') === $d;
}
function valid_time(string $t): bool {
    return (bool)preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $t);
}

// Handle POST Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = $_POST['aksi'] ?? '';

    if ($aksi === 'tambah' || ($aksi === 'edit' && $admin)) {
        $keperluan    = trim($_POST['keperluan'] ?? 'Membaca Buku');
        $id_buku      = !empty($_POST['id_buku']) ? (int)$_POST['id_buku'] : null;
        $detail_tugas = mb_substr(trim($_POST['detail_tugas'] ?? ''), 0, 255) ?: null;
        $tanggal      = $_POST['tanggal'] ?? date('Y-m-d');
        $jam_masuk    = $_POST['jam_masuk'] ?? date('H:i');
        $jam_keluar   = trim($_POST['jam_keluar'] ?? '') ?: null;

        if (!in_array($keperluan, $keperluanOptions, true)) {
            $msg = 'Keperluan tidak valid.'; $msgType = 'warning';
        } elseif (in_array($keperluan, $bookRequiredOps, true) && $id_buku === null) {
            $msg = 'Silakan pilih buku dari katalog untuk keperluan ' . $keperluan . '.';
            $msgType = 'warning';
        } elseif ($keperluan === 'Mengerjakan Tugas' && empty($detail_tugas)) {
            $msg = 'Kolom Tugas yang Dikerjakan wajib diisi.';
            $msgType = 'warning';
        } elseif ($admin && (!valid_date($tanggal) || !valid_time($jam_masuk) || ($jam_keluar !== null && !valid_time($jam_keluar)))) {
            $msg = 'Format tanggal atau jam tidak valid.';
            $msgType = 'warning';
        } elseif ($admin && $jam_keluar !== null && substr($jam_keluar, 0, 5) < substr($jam_masuk, 0, 5)) {
            $msg = 'Jam keluar tidak boleh lebih awal dari jam masuk.';
            $msgType = 'warning';
        } else {
            if (!in_array($keperluan, $bookRequiredOps, true)) $id_buku = null;
            if ($keperluan !== 'Mengerjakan Tugas') $detail_tugas = null;

            $emailPinjam = null;
            if ($admin) {
                $memberVal  = $_POST['member_val'] ?? 'guest';
                $id_anggota = ($memberVal !== 'guest' && $memberVal !== '') ? (int)$memberVal : null;
                $nama_tamu  = ($id_anggota === null) ? (mb_substr(trim($_POST['nama_tamu'] ?? ''), 0, 100) ?: 'Tamu Umum') : null;
                $targetUser = null;
                $namaPinjam = $nama_tamu ?? '';
                if ($id_anggota !== null) {
                    $ra = db_row($conn, "SELECT nim, nama FROM tb_anggota WHERE id_anggota = ? LIMIT 1", 'i', $id_anggota);
                    if ($ra) {
                        $namaPinjam = $ra['nama'];
                        $ru = db_row($conn, "SELECT id_user, email FROM table_user WHERE no_identitas = ? LIMIT 1", 's', $ra['nim']);
                        if ($ru) { $emailPinjam = $ru['email']; $targetUser = (int)$ru['id_user']; }
                    }
                }
            } else {
                $id_anggota = null;
                $nama_tamu  = $_SESSION['nama'];
                $namaPinjam = $_SESSION['nama'];
                $targetUser = $uid;
                $emailPinjam = trim($_SESSION['email'] ?? '') ?: null;
                $tanggal    = date('Y-m-d');
                $jam_masuk  = date('H:i:s');
                $jam_keluar = null;
            }

            if ($aksi === 'tambah') {
                [$ok, $hasil] = perpus_tx($conn, function () use ($conn, $id_anggota, $targetUser, $nama_tamu, $tanggal, $jam_masuk, $jam_keluar, $keperluan, $id_buku, $detail_tugas, $namaPinjam, $emailPinjam) {
                    return catat_kunjungan($conn, [
                        'id_anggota' => $id_anggota, 'id_user' => $targetUser, 'nama_tamu' => $nama_tamu,
                        'tanggal' => $tanggal, 'jam_masuk' => $jam_masuk, 'jam_keluar' => $jam_keluar,
                        'keperluan' => $keperluan, 'id_buku' => $id_buku, 'detail_tugas' => $detail_tugas,
                        'nama_peminjam' => $namaPinjam, 'email_peminjam' => $emailPinjam,
                    ]);
                });
                if ($ok) {
                    $msg = ($admin ? 'Kunjungan baru berhasil ditambahkan.' : 'Absen masuk berhasil dicatat!') . $hasil;
                } else {
                    $msg = $hasil; $msgType = 'warning';
                }
            } else {
                $id_kunjungan = (int)($_POST['id_kunjungan'] ?? 0);
                $stmt = mysqli_prepare($conn, "UPDATE tb_kunjungan SET id_anggota=?, nama_tamu=?, tanggal=?, jam_masuk=?, jam_keluar=?, keperluan=?, id_buku=?, detail_tugas=? WHERE id_kunjungan=?");
                mysqli_stmt_bind_param($stmt, "isssssisi", $id_anggota, $nama_tamu, $tanggal, $jam_masuk, $jam_keluar, $keperluan, $id_buku, $detail_tugas, $id_kunjungan);
                if (mysqli_stmt_execute($stmt)) {
                    $msg = 'Data kunjungan berhasil diperbarui.';
                } else {
                    error_log('edit kunjungan: ' . mysqli_stmt_error($stmt));
                    $msg = 'Gagal memperbarui kunjungan.';
                    $msgType = 'danger';
                }
            }
        }
    } elseif ($aksi === 'checkout') {
        $id_kunjungan = (int)($_POST['id_kunjungan'] ?? 0);
        $nowTime = date('H:i:s');
        if ($admin) {
            $stmt = mysqli_prepare($conn, "UPDATE tb_kunjungan SET jam_keluar=? WHERE id_kunjungan=?");
            mysqli_stmt_bind_param($stmt, "si", $nowTime, $id_kunjungan);
        } else {
            // Anggota hanya boleh checkout kunjungan miliknya sendiri (berdasarkan id akun, bukan nama)
            $stmt = mysqli_prepare($conn, "UPDATE tb_kunjungan SET jam_keluar=? WHERE id_kunjungan=? AND id_user=? AND jam_keluar IS NULL");
            mysqli_stmt_bind_param($stmt, "sii", $nowTime, $id_kunjungan, $uid);
        }
        mysqli_stmt_execute($stmt);
        $msg = 'Jam keluar berhasil dicatat.';
    } elseif ($aksi === 'hapus' && $admin) {
        $id_kunjungan = (int)($_POST['id_kunjungan'] ?? 0);
        [$ok, $hasil] = perpus_tx($conn, function () use ($conn, $id_kunjungan) {
            hapus_kunjungan($conn, $id_kunjungan);
            return 'Data kunjungan berhasil dihapus.';
        });
        $msg = $hasil;
        if (!$ok) $msgType = 'danger';
    } elseif (!$admin && in_array($aksi, ['edit', 'hapus'], true)) {
        $msg = 'Akses ditolak: akun anggota hanya memiliki akses Create & Read.';
        $msgType = 'danger';
    }

    // PRG (Post/Redirect/Get): cegah input double saat halaman di-refresh
    if ($msg !== '') {
        $_SESSION['flash_kunjungan_msg']  = $msg;
        $_SESSION['flash_kunjungan_type'] = $msgType;
    }
    header("Location: kunjungan.php");
    exit;
}

// Filters
$search          = trim($_GET['q'] ?? '');
$keperluanFilter = trim($_GET['keperluan'] ?? '');
$statusFilter    = trim($_GET['status'] ?? '');

$where = [];
// Admin & anggota sama-sama dapat melihat semua log pengunjung
if ($search !== '') {
    $esc = mysqli_real_escape_string($conn, $search);
    $where[] = "(a.nama LIKE '%$esc%' OR a.nim LIKE '%$esc%' OR k.nama_tamu LIKE '%$esc%' OR b.judul_buku LIKE '%$esc%' OR k.detail_tugas LIKE '%$esc%')";
}
if ($keperluanFilter !== '') {
    $esc = mysqli_real_escape_string($conn, $keperluanFilter);
    $where[] = "k.keperluan = '$esc'";
}
if ($statusFilter === 'aktif') {
    $where[] = "k.jam_keluar IS NULL";
} elseif ($statusFilter === 'selesai') {
    $where[] = "k.jam_keluar IS NOT NULL";
}
$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

$visitsRes = @mysqli_query($conn, "
    SELECT k.*, a.nim, a.nama AS nama_anggota, b.judul_buku
    FROM tb_kunjungan k
    LEFT JOIN tb_anggota a ON k.id_anggota = a.id_anggota
    LEFT JOIN tb_buku b ON k.id_buku = b.id_buku
    $whereSql
    ORDER BY k.id_kunjungan DESC
");

$anggotaList = [];
if ($admin) {
    $ar = @mysqli_query($conn, "SELECT id_anggota, nim, nama FROM tb_anggota ORDER BY nama ASC");
    if ($ar) {
        while ($row = mysqli_fetch_assoc($ar)) $anggotaList[] = $row;
    }
}

$pageTitle = $admin ? 'PerpusKU | Data Kunjungan' : 'PerpusKU | Absen & Riwayat';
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
            <div class="col-sm-6"><h3 class="mb-0"><?= $admin ? 'Data Kunjungan' : 'Absen &amp; Riwayat Kunjungan' ?></h3></div>
            <div class="col-sm-6">
              <ol class="breadcrumb float-sm-end">
                <li class="breadcrumb-item"><a href="dashboard.php">Home</a></li>
                <li class="breadcrumb-item active">Data Kunjungan</li>
              </ol>
            </div>
          </div>
        </div>
      </div>

      <div class="app-content">
        <div class="container-fluid">
          <?php if ($msg): ?>
            <div class="alert alert-<?= $msgType ?> alert-dismissible fade show" role="alert">
              <?= htmlspecialchars($msg) ?>
              <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
          <?php endif; ?>

          <div class="card shadow-sm">
            <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
              <h5 class="card-title mb-0"><?= $admin ? 'Daftar Data Kunjungan (CRUD)' : 'Riwayat Kunjungan Saya (Create &amp; Read Only)' ?></h5>
              <button type="button" class="btn btn-primary btn-sm" id="btnOpenAddVisit">
                <i class="bi bi-plus-circle me-1"></i><?= $admin ? 'Tambah Kunjungan' : 'Absen Masuk Baru' ?>
              </button>
            </div>

            <div class="card-body border-bottom bg-body-tertiary">
              <form method="get" class="row g-2 align-items-end">
                <div class="col-md-4">
                  <label class="form-label small mb-1">Cari Nama / NIM / Buku / Tugas</label>
                  <input type="text" name="q" value="<?= htmlspecialchars($search) ?>" class="form-control form-control-sm" placeholder="Ketik kata kunci..." />
                </div>
                <div class="col-md-3">
                  <label class="form-label small mb-1">Filter Keperluan</label>
                  <select name="keperluan" class="form-select form-select-sm">
                    <option value="">Semua Keperluan</option>
                    <?php foreach ($keperluanOptions as $opt): ?>
                      <option value="<?= $opt ?>" <?= $keperluanFilter === $opt ? 'selected' : '' ?>><?= $opt ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <div class="col-md-3">
                  <label class="form-label small mb-1">Filter Status</label>
                  <select name="status" class="form-select form-select-sm">
                    <option value="">Semua Status</option>
                    <option value="aktif" <?= $statusFilter === 'aktif' ? 'selected' : '' ?>>Sedang di Dalam</option>
                    <option value="selesai" <?= $statusFilter === 'selesai' ? 'selected' : '' ?>>Selesai</option>
                  </select>
                </div>
                <div class="col-md-2 d-flex gap-1">
                  <button type="submit" class="btn btn-primary btn-sm w-100"><i class="bi bi-search"></i> Filter</button>
                  <a href="kunjungan.php" class="btn btn-outline-secondary btn-sm">Reset</a>
                </div>
              </form>
            </div>

            <div class="card-body p-0 table-responsive">
              <table class="table table-hover table-striped align-middle mb-0">
                <thead>
                  <tr>
                    <th class="ps-3">No</th>
                    <th>NIM / ID</th>
                    <th>Nama Pengunjung</th>
                    <th>Tanggal</th>
                    <th>Masuk - Keluar</th>
                    <th>Keperluan &amp; Detail</th>
                    <th>Status</th>
                    <th class="text-end pe-3">Aksi</th>
                  </tr>
                </thead>
                <tbody>
                  <?php if ($visitsRes && mysqli_num_rows($visitsRes) > 0): $no = 1; ?>
                    <?php while ($v = mysqli_fetch_assoc($visitsRes)): ?>
                      <?php
                        $nama     = $v['nama_anggota'] ?: ($v['nama_tamu'] ?: 'Tamu Umum');
                        $nim      = $v['nim'] ?: ($v['id_user'] ? 'ANGGOTA' : 'UMUM');
                        $isInside = empty($v['jam_keluar']);
                        $isOwner  = ($uid > 0 && (int)($v['id_user'] ?? 0) === $uid);
                      ?>
                      <tr>
                        <td class="ps-3"><?= $no++ ?></td>
                        <td class="font-monospace small"><?= htmlspecialchars($nim) ?></td>
                        <td class="fw-semibold"><?= htmlspecialchars($nama) ?></td>
                        <td><?= htmlspecialchars($v['tanggal']) ?></td>
                        <td><?= substr($v['jam_masuk'], 0, 5) ?> – <?= $isInside ? '<span class="text-warning fw-semibold">Aktif</span>' : substr($v['jam_keluar'], 0, 5) ?></td>
                        <td>
                          <div><?= htmlspecialchars($v['keperluan']) ?></div>
                          <?php if (!empty($v['judul_buku'])): ?>
                            <div class="small text-body-secondary"><i class="bi bi-book me-1"></i><?= htmlspecialchars($v['judul_buku']) ?></div>
                          <?php elseif (!empty($v['detail_tugas'])): ?>
                            <div class="small text-body-secondary"><i class="bi bi-pencil me-1"></i><?= htmlspecialchars($v['detail_tugas']) ?></div>
                          <?php endif; ?>
                        </td>
                        <td>
                          <?php if ($isInside): ?>
                            <span class="badge text-bg-warning">Di Dalam</span>
                          <?php else: ?>
                            <span class="badge text-bg-success">Selesai</span>
                          <?php endif; ?>
                        </td>
                        <td class="text-end pe-3 text-nowrap">
                          <?php if ($isInside && ($admin || $isOwner)): ?>
                            <form method="post" class="d-inline">
<?= csrf_field() ?>
                              <input type="hidden" name="aksi" value="checkout" />
                              <input type="hidden" name="id_kunjungan" value="<?= $v['id_kunjungan'] ?>" />
                              <button type="submit" class="btn btn-success btn-sm">Keluar</button>
                            </form>
                          <?php endif; ?>
                          <?php if ($admin): ?>
                            <button type="button" class="btn btn-warning btn-sm btn-edit-visit"
                              data-id="<?= $v['id_kunjungan'] ?>"
                              data-member="<?= $v['id_anggota'] ?: 'guest' ?>"
                              data-tamu="<?= htmlspecialchars($v['nama_tamu'] ?? '', ENT_QUOTES) ?>"
                              data-tanggal="<?= $v['tanggal'] ?>"
                              data-masuk="<?= substr($v['jam_masuk'], 0, 5) ?>"
                              data-keluar="<?= $v['jam_keluar'] ? substr($v['jam_keluar'], 0, 5) : '' ?>"
                              data-keperluan="<?= htmlspecialchars($v['keperluan'], ENT_QUOTES) ?>"
                              data-idbuku="<?= htmlspecialchars($v['id_buku'] ?? '', ENT_QUOTES) ?>"
                              data-judulbuku="<?= htmlspecialchars($v['judul_buku'] ?? '', ENT_QUOTES) ?>"
                              data-tugas="<?= htmlspecialchars($v['detail_tugas'] ?? '', ENT_QUOTES) ?>">
                              Edit
                            </button>
                            <form method="post" class="d-inline" onsubmit="return confirm('Yakin ingin menghapus data kunjungan ini?');">
<?= csrf_field() ?>
                              <input type="hidden" name="aksi" value="hapus" />
                              <input type="hidden" name="id_kunjungan" value="<?= $v['id_kunjungan'] ?>" />
                              <button type="submit" class="btn btn-danger btn-sm">Hapus</button>
                            </form>
                          <?php elseif (!$isInside): ?>
                            <span class="text-body-secondary small">Selesai</span>
                          <?php elseif (!$isOwner): ?>
                            <span class="text-body-secondary small">Hanya Baca</span>
                          <?php endif; ?>
                        </td>
                      </tr>
                    <?php endwhile; ?>
                  <?php else: ?>
                    <tr><td colspan="8" class="text-center py-4 text-body-secondary">Tidak ada data kunjungan.</td></tr>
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

  <!-- Modal Tambah/Edit Kunjungan -->
  <div class="modal fade" id="visitModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <form method="post" class="modal-content" id="visitForm">
<?= csrf_field() ?>
        <div class="modal-header">
          <h5 class="modal-title" id="visitModalTitle"><?= $admin ? 'Tambah Data Kunjungan' : 'Absen Masuk Perpustakaan' ?></h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <input type="hidden" name="aksi" id="visitAksi" value="tambah" />
          <input type="hidden" name="id_kunjungan" id="visitId" value="" />

          <?php if ($admin): ?>
          <div class="mb-3">
            <label class="form-label small fw-semibold">Pengunjung (Anggota / Tamu)</label>
            <select name="member_val" id="visitMemberSelect" class="form-select">
              <?php foreach ($anggotaList as $ag): ?>
                <option value="<?= $ag['id_anggota'] ?>"><?= htmlspecialchars($ag['nim'] . ' — ' . $ag['nama']) ?></option>
              <?php endforeach; ?>
              <option value="guest">+ Tamu Umum (Non-Anggota)</option>
            </select>
          </div>
          <div class="mb-3 d-none" id="visitGuestWrap">
            <label class="form-label small fw-semibold">Nama Tamu</label>
            <input type="text" name="nama_tamu" id="visitGuestInput" class="form-control" placeholder="Masukkan nama tamu..." />
          </div>
          <div class="row g-2 mb-3">
            <div class="col-6">
              <label class="form-label small fw-semibold">Tanggal</label>
              <input type="date" name="tanggal" id="visitDate" class="form-control" value="<?= date('Y-m-d') ?>" required />
            </div>
            <div class="col-6">
              <label class="form-label small fw-semibold">Jam Masuk</label>
              <input type="time" name="jam_masuk" id="visitIn" class="form-control" value="<?= date('H:i') ?>" required />
            </div>
          </div>
          <div class="mb-3">
            <label class="form-label small fw-semibold">Jam Keluar (Opsional)</label>
            <input type="time" name="jam_keluar" id="visitOut" class="form-control" />
          </div>
          <?php else: ?>
          <div class="alert alert-info py-2 small mb-3">
            Absen otomatis tercatat atas nama <strong><?= htmlspecialchars($_SESSION['nama']) ?></strong> pukul <strong><?= date('H:i') ?></strong>.
          </div>
          <?php endif; ?>

          <div class="mb-3">
            <label class="form-label small fw-semibold">Keperluan</label>
            <select name="keperluan" id="visitPurpose" class="form-select">
              <?php foreach ($keperluanOptions as $opt): ?>
                <option value="<?= $opt ?>"><?= $opt ?></option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="mb-3 d-none position-relative" id="bookPickerWrap">
            <label class="form-label small fw-semibold">Pilih Buku dari Katalog <span class="text-danger">*</span></label>
            <input type="hidden" name="id_buku" id="selectedBookId" value="" />
            <div class="input-group">
              <span class="input-group-text"><i class="bi bi-search"></i></span>
              <input type="text" id="bookSearchInput" class="form-control" placeholder="Ketik judul, penulis, atau kategori..." autocomplete="off" />
            </div>
            <div id="bookSearchResults" class="list-group position-absolute w-100 shadow mt-1 d-none" style="z-index: 1060; max-height: 220px; overflow-y: auto;"></div>
            <div id="selectedBookInfo" class="small text-success mt-1 d-none"></div>
          </div>

          <div class="mb-2 d-none" id="taskInputWrap">
            <label class="form-label small fw-semibold">Tugas yang Dikerjakan <span class="text-danger">*</span></label>
            <input type="text" name="detail_tugas" id="detailTugasInput" class="form-control" placeholder="Contoh: Laporan Praktikum Sistem Operasi" />
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
          <button type="submit" class="btn btn-primary">Simpan</button>
        </div>
      </form>
    </div>
  </div>

  <?php include __DIR__ . '/../lib/layout_scripts.php'; ?>
  <script>
    const visitModal   = new bootstrap.Modal(document.getElementById('visitModal'));
    const memberSelect = document.getElementById('visitMemberSelect');
    const guestWrap    = document.getElementById('visitGuestWrap');
    const purposeSel   = document.getElementById('visitPurpose');
    const bookWrap     = document.getElementById('bookPickerWrap');
    const taskWrap     = document.getElementById('taskInputWrap');
    const taskInput    = document.getElementById('detailTugasInput');
    const bookInput    = document.getElementById('bookSearchInput');
    const bookIdInp    = document.getElementById('selectedBookId');
    const bookResBox   = document.getElementById('bookSearchResults');
    const bookInfo     = document.getElementById('selectedBookInfo');
    const bookOps      = ['Membaca Buku', 'Meminjam Buku', 'Mengembalikan Buku'];

    function toggleGuest() {
      if (!memberSelect || !guestWrap) return;
      guestWrap.classList.toggle('d-none', memberSelect.value !== 'guest');
    }
    memberSelect?.addEventListener('change', toggleGuest);

    function togglePurposeFields() {
      const val = purposeSel.value;
      const needBook = bookOps.includes(val);
      const needTask = (val === 'Mengerjakan Tugas');
      bookWrap.classList.toggle('d-none', !needBook);
      taskWrap.classList.toggle('d-none', !needTask);
      taskInput.required = needTask;
    }
    purposeSel.addEventListener('change', togglePurposeFields);

    let searchTimer = null;
    bookInput?.addEventListener('input', function () {
      const q = this.value.trim();
      bookIdInp.value = '';
      bookInfo.classList.add('d-none');
      clearTimeout(searchTimer);
      if (q.length < 2) {
        bookResBox.classList.add('d-none');
        return;
      }
      searchTimer = setTimeout(() => {
        fetch('api_cari_buku.php?q=' + encodeURIComponent(q))
          .then(r => r.json())
          .then(items => {
            if (!items.length) {
              bookResBox.innerHTML = '<div class="list-group-item small text-body-secondary">Buku tidak ditemukan.</div>';
            } else {
              bookResBox.innerHTML = items.map(b => `
                <button type="button" class="list-group-item list-group-item-action py-2"
                  data-id="${esc(b.id_buku)}" data-label="${esc(b.judul_buku)}">
                  <div class="fw-semibold small">${esc(b.judul_buku)}</div>
                  <div class="text-body-secondary" style="font-size: 0.75rem;">${esc(b.kode_buku)} • ${esc(b.penulis)} • ${esc(b.kategori)} (Stok: ${esc(b.stok)})</div>
                </button>
              `).join('');
            }
            bookResBox.classList.remove('d-none');
          })
          .catch(() => bookResBox.classList.add('d-none'));
      }, 220);
    });

    bookResBox?.addEventListener('click', (e) => {
      const btn = e.target.closest('button[data-id]');
      if (!btn) return;
      bookIdInp.value = btn.dataset.id;
      bookInput.value = btn.dataset.label;
      bookInfo.innerHTML = '<i class="bi bi-check-circle me-1"></i>Buku terpilih: <strong>' + esc(btn.dataset.label) + '</strong>';
      bookInfo.classList.remove('d-none');
      bookResBox.classList.add('d-none');
    });

    document.getElementById('visitForm')?.addEventListener('submit', (e) => {
      if (bookOps.includes(purposeSel.value) && !bookIdInp.value) {
        e.preventDefault();
        bookInput.focus();
        bookInfo.innerHTML = '<span class="text-danger"><i class="bi bi-exclamation-circle me-1"></i>Pilih salah satu buku dari daftar pencarian.</span>';
        bookInfo.classList.remove('d-none');
      }
    });

    document.getElementById('btnOpenAddVisit').addEventListener('click', () => {
      document.getElementById('visitModalTitle').textContent = '<?= $admin ? 'Tambah Data Kunjungan' : 'Absen Masuk Perpustakaan' ?>';
      document.getElementById('visitAksi').value = 'tambah';
      document.getElementById('visitId').value = '';
      const vd = document.getElementById('visitDate');
      if (vd) vd.value = '<?= date('Y-m-d') ?>';
      const vi = document.getElementById('visitIn');
      if (vi) vi.value = '<?= date('H:i') ?>';
      const vo = document.getElementById('visitOut');
      if (vo) vo.value = '';
      const gi = document.getElementById('visitGuestInput');
      if (gi) gi.value = '';
      bookIdInp.value = '';
      bookInput.value = '';
      bookInfo.classList.add('d-none');
      taskInput.value = '';
      toggleGuest();
      togglePurposeFields();
      visitModal.show();
    });

    document.querySelectorAll('.btn-edit-visit').forEach(btn => {
      btn.addEventListener('click', () => {
        document.getElementById('visitModalTitle').textContent = 'Edit Data Kunjungan';
        document.getElementById('visitAksi').value = 'edit';
        document.getElementById('visitId').value = btn.dataset.id;
        if (memberSelect) memberSelect.value = btn.dataset.member;
        const gi = document.getElementById('visitGuestInput');
        if (gi) gi.value = btn.dataset.tamu;
        const vd = document.getElementById('visitDate');
        if (vd) vd.value = btn.dataset.tanggal;
        const vi = document.getElementById('visitIn');
        if (vi) vi.value = btn.dataset.masuk;
        const vo = document.getElementById('visitOut');
        if (vo) vo.value = btn.dataset.keluar;
        purposeSel.value = btn.dataset.keperluan;
        bookIdInp.value = btn.dataset.idbuku;
        bookInput.value = btn.dataset.judulbuku;
        taskInput.value = btn.dataset.tugas;
        if (btn.dataset.judulbuku) {
          bookInfo.innerHTML = '<i class="bi bi-check-circle me-1"></i>Buku terpilih: <strong>' + esc(btn.dataset.judulbuku) + '</strong>';
          bookInfo.classList.remove('d-none');
        } else {
          bookInfo.classList.add('d-none');
        }
        toggleGuest();
        togglePurposeFields();
        visitModal.show();
      });
    });

    <?php if (isset($_GET['tambah'])): ?>
      document.getElementById('btnOpenAddVisit').click();
    <?php endif; ?>
  </script>
</body>
</html>