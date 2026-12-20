<?php
require_once __DIR__ . '/../lib/auth_check.php';
require_once __DIR__ . '/../lib/pinjam.php';

$sessionEmail = $_SESSION['email'] ?? '';
$msg     = $_SESSION['flash_profile_msg'] ?? '';
$msgType = $_SESSION['flash_profile_type'] ?? 'success';
unset($_SESSION['flash_profile_msg'], $_SESSION['flash_profile_type']);

// Ambil data user saat ini berdasarkan email di session
$sessionUid = (int)($_SESSION['id_user'] ?? 0);
$user = db_row($conn, "SELECT * FROM table_user WHERE id_user = ? LIMIT 1", 'i', $sessionUid);

if (!$user) {
    header("Location: logout.php");
    exit;
}

// Helper flash + PRG redirect
function redirectProfile(string $msg, string $type = 'success'): void {
    $_SESSION['flash_profile_msg']  = $msg;
    $_SESSION['flash_profile_type'] = $type;
    header("Location: profile.php");
    exit;
}

// Proses form POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = $_POST['aksi'] ?? '';

    if ($aksi === 'ganti_foto' || $aksi === 'ganti_banner') {
        $isBanner  = ($aksi === 'ganti_banner');
        $fieldName = $isBanner ? 'banner' : 'foto';
        $label     = $isBanner ? 'Foto background' : 'Foto profil';

        if (!isset($_FILES[$fieldName]) || $_FILES[$fieldName]['error'] !== UPLOAD_ERR_OK) {
            redirectProfile("Silakan pilih file gambar $label terlebih dahulu (maks. 3 MB).", 'warning');
        }
        $fileTmp  = $_FILES[$fieldName]['tmp_name'];
        $fileSize = (int)$_FILES[$fieldName]['size'];
        $maxBytes = 3 * 1024 * 1024; // batas body request Vercel ~4,5 MB
        if ($fileSize > $maxBytes) {
            redirectProfile("Ukuran $label maksimal 3 MB.", 'warning');
        }
        // Validasi dari ISI file (bukan nama/ekstensi)
        $info = @getimagesize($fileTmp);
        $allowedMime = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
        if ($info === false || !in_array($info['mime'], $allowedMime, true)) {
            redirectProfile('Format file tidak valid. Gunakan JPG, PNG, WEBP, atau GIF.', 'danger');
        }
        $bin = file_get_contents($fileTmp);
        if ($bin === false) {
            redirectProfile('Gagal membaca file yang diunggah.', 'danger');
        }
        try {
            $st = db_run($conn, "REPLACE INTO user_media (id_user, kind, mime, data) VALUES (?, ?, ?, ?)", 'isss', $sessionUid, $fieldName, $info['mime'], $bin);
            mysqli_stmt_close($st);
            $marker = (string)time();
            $col = $isBanner ? 'banner' : 'foto';
            db_affected(db_run($conn, "UPDATE table_user SET $col = ? WHERE id_user = ?", 'si', $marker, $sessionUid));
            if (!$isBanner) { $_SESSION['foto'] = $marker; }
            redirectProfile("$label berhasil diperbarui.");
        } catch (Throwable $ex) {
            error_log('upload media: ' . $ex->getMessage());
            redirectProfile("Gagal menyimpan $label. Pastikan skema database terbaru sudah dijalankan.", 'danger');
        }
    } elseif ($aksi === 'hapus_foto' || $aksi === 'hapus_banner') {
        $isBanner  = ($aksi === 'hapus_banner');
        $fieldName = $isBanner ? 'banner' : 'foto';
        try {
            db_affected(db_run($conn, "DELETE FROM user_media WHERE id_user = ? AND kind = ?", 'is', $sessionUid, $fieldName));
            $col = $isBanner ? 'banner' : 'foto';
            db_affected(db_run($conn, "UPDATE table_user SET $col = NULL WHERE id_user = ?", 'i', $sessionUid));
        } catch (Throwable $ex) { error_log('hapus media: ' . $ex->getMessage()); }
        if (!$isBanner) { $_SESSION['foto'] = ''; }
        redirectProfile(($isBanner ? 'Foto background' : 'Foto profil') . ' dikembalikan ke default.');
    } elseif ($aksi === 'update_profil') {
        $nama      = trim($_POST['nama_lengkap'] ?? '');
        $emailBaru = trim($_POST['email'] ?? '');
        $tgl_lahir = $_POST['tgl_lahir'] ?? null;
        $no_telp   = trim($_POST['no_telp'] ?? '');
        $alamat    = trim($_POST['alamat'] ?? '');

        if ($tgl_lahir === '') $tgl_lahir = null;

        $nama = mb_substr($nama, 0, 100); $no_telp = mb_substr($no_telp, 0, 20); $alamat = mb_substr($alamat, 0, 500);
        $emailBaru = mb_strtolower($emailBaru);
        if ($nama === '' || $emailBaru === '') {
            redirectProfile('Nama lengkap dan email wajib diisi.', 'warning');
        }
        if (!filter_var($emailBaru, FILTER_VALIDATE_EMAIL) || strlen($emailBaru) > 100) {
            redirectProfile('Format email tidak valid.', 'warning');
        }
        if ($tgl_lahir !== null) {
            $dtl = DateTime::createFromFormat('Y-m-d', (string)$tgl_lahir);
            if (!$dtl || $dtl->format('Y-m-d') !== $tgl_lahir) $tgl_lahir = null;
        }

        if ($emailBaru !== $sessionEmail) {
            $stmtCek = mysqli_prepare($conn, "SELECT email FROM table_user WHERE email = ? LIMIT 1");
            mysqli_stmt_bind_param($stmtCek, "s", $emailBaru);
            mysqli_stmt_execute($stmtCek);
            if (mysqli_num_rows(mysqli_stmt_get_result($stmtCek)) > 0) {
                redirectProfile('Email baru sudah digunakan akun lain.', 'danger');
            }
        }

        $stmtUpd = mysqli_prepare($conn, "UPDATE table_user SET nama_lengkap = ?, email = ?, tgl_lahir = ?, no_telp = ?, alamat = ? WHERE id_user = ?");
        mysqli_stmt_bind_param($stmtUpd, "sssssi", $nama, $emailBaru, $tgl_lahir, $no_telp, $alamat, $sessionUid);
        if (mysqli_stmt_execute($stmtUpd)) {
            $_SESSION['nama']  = $nama;
            $_SESSION['email'] = $emailBaru;
            redirectProfile('Profil berhasil diperbarui.');
        } else {
            error_log('update profil: ' . mysqli_error($conn));
            redirectProfile('Gagal memperbarui profil.', 'danger');
        }
    } elseif ($aksi === 'ganti_password') {
        $passLama = (string)($_POST['password_lama'] ?? '');
        $passBaru = (string)($_POST['password_baru'] ?? '');
        $passKonf = (string)($_POST['konfirmasi_password'] ?? '');

        if ($passLama === '' || $passBaru === '' || $passKonf === '') {
            redirectProfile('Semua kolom password wajib diisi.', 'warning');
        } elseif (!password_check($passLama, (string)$user['password'])) {
            redirectProfile('Password lama tidak sesuai.', 'danger');
        } elseif ($passBaru !== $passKonf) {
            redirectProfile('Konfirmasi password baru tidak cocok.', 'warning');
        } elseif (($pol = password_valid_policy($passBaru)) !== null) {
            redirectProfile($pol, 'warning');
        } else {
            $hash = password_hash($passBaru, PASSWORD_DEFAULT);
            $stmtPass = mysqli_prepare($conn, "UPDATE table_user SET password = ? WHERE id_user = ?");
            mysqli_stmt_bind_param($stmtPass, "si", $hash, $sessionUid);
            if (mysqli_stmt_execute($stmtPass)) {
                session_regenerate_id(true);
                redirectProfile('Password berhasil diubah.');
            } else {
                redirectProfile('Gagal mengubah password.', 'danger');
            }
        }
    } elseif ($aksi === 'kembalikan_buku') {
        $idPinjam = (int)($_POST['id_pinjam'] ?? 0);
        if ($idPinjam <= 0) {
            redirectProfile('Data peminjaman tidak valid.', 'danger');
        }
        $myEmail = trim($sessionEmail);
        [$ok, $hasil] = perpus_tx($conn, function () use ($conn, $idPinjam, $sessionUid, $myEmail, $user) {
            $rowP = db_row($conn,
                "SELECT * FROM tb_peminjaman WHERE id_pinjam = ? AND status = 'Dipinjam' AND (id_user = ? OR LOWER(email_peminjam) = LOWER(?)) LIMIT 1 FOR UPDATE",
                'iis', $idPinjam, $sessionUid, $myEmail);
            if (!$rowP) {
                throw new PerpusException('Data peminjaman aktif tidak ditemukan atau sudah dikembalikan.');
            }
            $today = date('Y-m-d'); $nowJam = date('H:i:s'); $idBuku = (int)$rowP['id_buku'];
            tutup_pinjaman($conn, $idPinjam, $idBuku, $today);
            $idAngP = !empty($rowP['id_anggota']) ? (int)$rowP['id_anggota'] : null;
            $kegKemb = 'Mengembalikan Buku'; $namaTamu = $user['nama_lengkap'];
            $st = db_run($conn, "INSERT INTO tb_kunjungan (id_anggota, id_user, nama_tamu, tanggal, jam_masuk, jam_keluar, keperluan, id_buku, detail_tugas) VALUES (?, ?, ?, ?, ?, ?, ?, ?, NULL)",
                'iisssssi', $idAngP, $sessionUid, $namaTamu, $today, $nowJam, $nowJam, $kegKemb, $idBuku);
            mysqli_stmt_close($st);
            return 'Buku berhasil dikembalikan! Stok buku otomatis bertambah 1.';
        });
        redirectProfile($hasil, $ok ? 'success' : 'warning');
    }
}

$hasCustomFoto   = !empty($user['foto']);
$currentFoto     = $hasCustomFoto ? ('media.php?k=foto&v=' . urlencode((string)$user['foto'])) : '/assets/img/default-guest.svg';
$hasCustomBanner = !empty($user['banner']);
$currentBanner   = $hasCustomBanner ? ('media.php?k=banner&v=' . urlencode((string)$user['banner'])) : '';

// Ambil riwayat kunjungan milik akun ini
$uid        = (int)($_SESSION['id_user'] ?? 0);
$myNama     = trim($user['nama_lengkap'] ?? '');
$escNama    = mysqli_real_escape_string($conn, $myNama);
$ownerWhere = "k.id_user = " . (int)$uid;   // hanya berdasarkan ID akun, bukan nama

$historyItems = [];
$activeVisit  = null;
$cntTotal     = 0;
$cntActive    = 0;
$cntBuku      = 0;

$histRes = @mysqli_query($conn, "
    SELECT k.*, b.judul_buku, b.kategori AS kategori_buku
    FROM tb_kunjungan k
    LEFT JOIN tb_buku b ON k.id_buku = b.id_buku
    WHERE $ownerWhere
    ORDER BY k.tanggal DESC, k.jam_masuk DESC, k.id_kunjungan DESC
    LIMIT 60
");
if ($histRes) {
    while ($h = mysqli_fetch_assoc($histRes)) {
        $cntTotal++;
        $isInside = empty($h['jam_keluar']);
        if ($isInside) {
            $cntActive++;
            if ($activeVisit === null) $activeVisit = $h;
        }
        if (!empty($h['id_buku']) || in_array($h['keperluan'], ['Membaca Buku', 'Meminjam Buku', 'Mengembalikan Buku'], true)) {
            $cntBuku++;
        }
        $historyItems[] = $h;
    }
}

// Kelompokkan riwayat berdasarkan tanggal (gaya timeline)
$bulanMap = [
    '01' => 'JAN', '02' => 'FEB', '03' => 'MAR', '04' => 'APR',
    '05' => 'MEI', '06' => 'JUN', '07' => 'JUL', '08' => 'AGU',
    '09' => 'SEP', '10' => 'OKT', '11' => 'NOV', '12' => 'DES'
];
function formatIndoHeaderDate(string $ymd, array $bulanMap): string {
    $ts = strtotime($ymd);
    if (!$ts) return strtoupper($ymd);
    $d = date('d', $ts);
    $m = $bulanMap[date('m', $ts)] ?? date('M', $ts);
    $y = date('Y', $ts);
    return "$d $m $y";
}
function getKeperluanStyle(string $keg): array {
    switch ($keg) {
        case 'Membaca Buku':
            return ['icon' => 'bi-book-half', 'bg' => 'linear-gradient(135deg,#0d6efd,#4f46e5)'];
        case 'Meminjam Buku':
            return ['icon' => 'bi-journal-arrow-up', 'bg' => 'linear-gradient(135deg,#0ea5e9,#0284c7)'];
        case 'Mengembalikan Buku':
            return ['icon' => 'bi-journal-check', 'bg' => 'linear-gradient(135deg,#10b981,#059669)'];
        case 'Mengerjakan Tugas':
            return ['icon' => 'bi-pencil-square', 'bg' => 'linear-gradient(135deg,#f59e0b,#d97706)'];
        default:
            return ['icon' => 'bi-pc-display', 'bg' => 'linear-gradient(135deg,#8b5cf6,#6d28d9)'];
    }
}

$groupedHistory = [];
foreach ($historyItems as $item) {
    $groupedHistory[$item['tanggal']][] = $item;
}

// Ambil daftar pinjaman terintegrasi untuk akun ini
$pinjamanAktif   = [];
$pinjamanSelesai = [];
$escEmailP = mysqli_real_escape_string($conn, trim($sessionEmail));
$pConds = ["p.id_user = " . (int)$uid];
if ($escEmailP !== '') $pConds[] = "LOWER(TRIM(p.email_peminjam)) = LOWER('$escEmailP')";

$pinjRes = @mysqli_query($conn, "
    SELECT p.*, b.judul_buku, b.kode_buku, b.penulis
    FROM tb_peminjaman p
    LEFT JOIN tb_buku b ON p.id_buku = b.id_buku
    WHERE " . implode(' OR ', $pConds) . "
    ORDER BY FIELD(p.status, 'Dipinjam', 'Dikembalikan'), p.tgl_pinjam DESC, p.id_pinjam DESC
");
if ($pinjRes) {
    while ($pr = mysqli_fetch_assoc($pinjRes)) {
        if ($pr['status'] === 'Dipinjam') {
            $pinjamanAktif[] = $pr;
        } else {
            $pinjamanSelesai[] = $pr;
        }
    }
}
$cntPinjamAktif = count($pinjamanAktif);

$pageTitle = 'PerpusKU | Akun Saya';
include __DIR__ . '/../lib/layout_head.php';
?>
<style>
  /* === X-Style Profile Shell === */
  .x-profile-card {
    overflow: hidden;
    border-radius: 1rem;
  }
  .x-banner {
    position: relative;
    width: 100%;
    aspect-ratio: 3 / 1;
    min-height: 220px;
    max-height: 360px;
    background: linear-gradient(125deg, #0d6efd 0%, #2563eb 40%, #1e293b 100%);
    background-size: cover;
    background-position: center 30%;
    transition: background-image 0.35s ease, opacity 0.3s ease;
  }
  .smooth-alert {
    overflow: hidden;
    max-height: 160px;
    opacity: 1;
    transform: translateY(0) scale(1);
    transition:
      opacity 0.32s cubic-bezier(0.22, 1, 0.36, 1),
      transform 0.32s cubic-bezier(0.22, 1, 0.36, 1),
      max-height 0.38s cubic-bezier(0.22, 1, 0.36, 1),
      margin 0.35s ease,
      padding 0.35s ease;
  }
  .smooth-alert.is-hidden {
    opacity: 0;
    transform: translateY(-10px) scale(0.98);
    max-height: 0 !important;
    margin-top: 0 !important;
    margin-bottom: 0 !important;
    padding-top: 0 !important;
    padding-bottom: 0 !important;
    border-width: 0 !important;
    pointer-events: none;
  }
  .smooth-alert .btn:active {
    transform: scale(0.96);
  }
  @keyframes alertSlideDown {
    from { opacity: 0; transform: translateY(-12px) scale(0.98); }
    to   { opacity: 1; transform: translateY(0) scale(1); }
  }
  .smooth-alert.show-anim {
    animation: alertSlideDown 0.32s cubic-bezier(0.22, 1, 0.36, 1) both;
  }
  .x-banner-overlay {
    position: absolute;
    inset: 0;
    background: linear-gradient(to top, rgba(0, 0, 0, 0.45), rgba(0, 0, 0, 0.08));
  }
  .x-banner-actions {
    position: absolute;
    top: 12px;
    right: 12px;
    z-index: 2;
    display: flex;
    gap: 8px;
  }
  .x-avatar-row {
    display: flex;
    justify-content: space-between;
    align-items: flex-end;
    margin-top: -66px;
    margin-bottom: 12px;
    position: relative;
    z-index: 3;
  }
  .x-avatar-wrap {
    position: relative;
    width: 128px;
    height: 128px;
  }
  .x-avatar-wrap img {
    width: 128px;
    height: 128px;
    object-fit: cover;
    border: 4px solid var(--bs-body-bg);
    background-color: var(--bs-body-bg);
  }
  .x-avatar-cam {
    position: absolute;
    bottom: 4px;
    right: 4px;
    width: 34px;
    height: 34px;
    border-radius: 50%;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    border: 2px solid var(--bs-body-bg);
  }
  .x-tabs .nav-link {
    border: 0;
    border-bottom: 3px solid transparent;
    border-radius: 0;
    font-weight: 600;
    color: var(--bs-secondary-color);
    padding: 0.75rem 1.25rem;
  }
  .x-tabs .nav-link.active {
    background: transparent;
    color: var(--bs-body-color);
    border-bottom-color: var(--bs-primary);
  }

  /* === History UI (Terinspirasi Konsep Timeline & Hero Card) === */
  .hist-hero {
    position: relative;
    border-radius: 1rem;
    overflow: hidden;
    min-height: 170px;
    display: flex;
    flex-direction: column;
    justify-content: flex-end;
    padding: 1.25rem;
    color: #fff;
    background: linear-gradient(125deg, #1d4ed8 0%, #3b82f6 50%, #0f172a 100%);
  }
  .hist-hero-badge {
    position: absolute;
    top: 14px;
    left: 14px;
    background: rgba(0, 0, 0, 0.55);
    backdrop-filter: blur(4px);
    color: #fff;
    font-size: 0.7rem;
    font-weight: 700;
    letter-spacing: 0.06em;
    padding: 0.25rem 0.65rem;
    border-radius: 0.4rem;
    text-transform: uppercase;
  }
  .hist-hero-progress {
    position: absolute;
    left: 0;
    right: 0;
    bottom: 0;
    height: 4px;
    background: rgba(255, 255, 255, 0.25);
  }
  .hist-hero-progress > span {
    display: block;
    height: 100%;
    width: 48%;
    background: #ef4444;
  }
  .hist-date-header {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    font-size: 0.85rem;
    font-weight: 700;
    letter-spacing: 0.04em;
    text-transform: uppercase;
    margin: 1.25rem 0 0.75rem;
  }
  .hist-date-header::before {
    content: "";
    width: 3px;
    height: 16px;
    border-radius: 2px;
    background: #ef4444;
    display: inline-block;
  }
  .hist-item-card {
    display: flex;
    align-items: center;
    gap: 0.9rem;
    padding: 0.75rem;
    border-radius: 0.9rem;
    background-color: var(--bs-tertiary-bg);
    border: 1px solid var(--bs-border-color);
    margin-bottom: 0.65rem;
    transition: transform 0.18s ease, border-color 0.18s ease;
  }
  .hist-item-card:hover {
    transform: translateY(-1px);
    border-color: var(--bs-primary);
  }
  .hist-thumb {
    width: 68px;
    height: 76px;
    border-radius: 0.75rem;
    flex-shrink: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    color: #fff;
    font-size: 1.75rem;
    position: relative;
  }
  .hist-thumb-dot {
    position: absolute;
    top: 6px;
    right: 6px;
    width: 18px;
    height: 18px;
    border-radius: 50%;
    background: rgba(255, 255, 255, 0.9);
    color: #0d6efd;
    font-size: 0.65rem;
    display: inline-flex;
    align-items: center;
    justify-content: center;
  }
  .hist-meta-box {
    background-color: var(--bs-body-bg);
    border: 1px solid var(--bs-border-color);
    border-radius: 0.55rem;
    padding: 0.45rem 0.65rem;
    margin-top: 0.45rem;
  }
  .hist-bar {
    height: 3px;
    width: 100%;
    border-radius: 2px;
    background: var(--bs-border-color);
    margin-top: 0.4rem;
    overflow: hidden;
  }
  .hist-bar > span {
    display: block;
    height: 100%;
    background: #ef4444;
  }
  @media (max-width: 576px) {
    .x-banner { min-height: 145px; aspect-ratio: 2.5 / 1; }
    .x-avatar-wrap, .x-avatar-wrap img { width: 96px; height: 96px; }
    .x-avatar-row { margin-top: -48px; }
  }
</style>

<body class="layout-fixed sidebar-expand-lg bg-body-tertiary">
  <div class="app-wrapper">
    <?php include __DIR__ . '/../lib/header.php'; ?>
    <?php include __DIR__ . '/../lib/sidebar.php'; ?>

    <main class="app-main">
      <div class="app-content-header">
        <div class="container-fluid">
          <div class="row">
            <div class="col-sm-6">
              <h3 class="mb-0">Akun Saya</h3>
            </div>
            <div class="col-sm-6">
              <ol class="breadcrumb float-sm-end">
                <li class="breadcrumb-item"><a href="dashboard.php">Home</a></li>
                <li class="breadcrumb-item active">Akun Saya</li>
              </ol>
            </div>
          </div>
        </div>
      </div>

      <div class="app-content">
        <div class="container-fluid">

          <?php if ($msg): ?>
            <div class="alert alert-<?= $msgType ?> smooth-alert show-anim d-flex align-items-center justify-content-between gap-2" role="alert">
              <i class="bi <?= $msgType === 'success' ? 'bi-check-circle-fill' : ($msgType === 'warning' ? 'bi-info-circle-fill' : 'bi-exclamation-triangle-fill') ?>"></i>
              <span><?= htmlspecialchars($msg) ?></span>
              <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
          <?php endif; ?>

          <?php if (!$hasCustomFoto): ?>
            <div class="alert alert-warning smooth-alert show-anim d-flex align-items-center justify-content-between gap-2" role="alert">
              <div>
                <i class="bi bi-exclamation-triangle-fill me-2"></i>
                <strong>Foto profil belum diatur!</strong> Silakan upload foto profil Anda dengan menekan ikon kamera pada avatar.
              </div>
              <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
          <?php endif; ?>

          <!-- Kartu Utama Profil Gaya X -->
          <div class="card shadow-sm x-profile-card mb-3">
            <!-- Foto Background / Banner -->
            <div class="x-banner" id="bannerPreview" <?= $hasCustomBanner ? 'style="background-image: url(\'' . htmlspecialchars($currentBanner, ENT_QUOTES) . '\');"' : '' ?>>
              <div class="x-banner-overlay"></div>
              <div class="x-banner-actions">
                <label for="bannerInput" class="btn btn-dark btn-sm bg-opacity-75 border-0" style="cursor:pointer;" title="Ganti Foto Background">
                  <i class="bi bi-image me-1"></i>Ganti Banner
                </label>
                <?php if ($hasCustomBanner): ?>
                  <form method="post" onsubmit="return confirm('Hapus foto background dan kembali ke default?');">
<?= csrf_field() ?>
                    <input type="hidden" name="aksi" value="hapus_banner" />
                    <button type="submit" class="btn btn-danger btn-sm bg-opacity-75 border-0" title="Hapus Banner">
                      <i class="bi bi-trash"></i>
                    </button>
                  </form>
                <?php endif; ?>
              </div>
            </div>

            <div class="card-body px-4 pt-0 pb-0">
              <!-- Baris Avatar Overlapping + Tombol Edit Profil -->
              <div class="x-avatar-row">
                <div class="x-avatar-wrap">
                  <img id="profilePreview" src="<?= htmlspecialchars($currentFoto) ?>" alt="Foto Profil" class="rounded-circle shadow" />
                  <label for="fotoInput" class="btn btn-primary btn-sm x-avatar-cam shadow" title="Pilih Foto Profil Baru">
                    <i class="bi bi-camera-fill"></i>
                  </label>
                </div>

                <div class="d-flex align-items-center gap-2 flex-wrap pb-2">
                  <?php if ($hasCustomFoto): ?>
                    <form method="post" onsubmit="return confirm('Kembalikan foto profil ke default?');">
<?= csrf_field() ?>
                      <input type="hidden" name="aksi" value="hapus_foto" />
                      <button type="submit" class="btn btn-outline-danger btn-sm rounded-pill px-3">
                        <i class="bi bi-trash me-1"></i>Hapus Foto
                      </button>
                    </form>
                  <?php endif; ?>
                  <button type="button" class="btn btn-outline-secondary btn-sm rounded-pill px-3 fw-semibold" onclick="document.getElementById('tab-edit').click();">
                    Edit Profil
                  </button>
                </div>
              </div>

              <!-- Form Upload Avatar (di bawah baris avatar agar tidak tertimpa) -->
              <form method="post" enctype="multipart/form-data" class="mb-2">
<?= csrf_field() ?>
                <input type="hidden" name="aksi" value="ganti_foto" />
                <input type="file" name="foto" id="fotoInput" accept="image/jpeg,image/png,image/webp,image/gif" class="d-none" />
                <div id="uploadActions" class="smooth-alert is-hidden alert alert-info d-flex flex-wrap align-items-center gap-2 py-2 px-3 mb-2">
                  <span class="small flex-grow-1"><i class="bi bi-camera me-1"></i>Preview foto profil baru siap disimpan (maks. 3 MB).</span>
                  <button type="submit" class="btn btn-primary btn-sm px-3">Simpan Foto</button>
                  <button type="button" class="btn btn-outline-secondary btn-sm px-3" id="btnBatalFoto">Batal</button>
                </div>
              </form>

              <!-- Form Upload Banner (di bawah baris avatar agar rapi & mudah diklik) -->
              <form method="post" enctype="multipart/form-data" id="bannerForm" class="mb-2">
<?= csrf_field() ?>
                <input type="hidden" name="aksi" value="ganti_banner" />
                <input type="file" name="banner" id="bannerInput" accept="image/jpeg,image/png,image/webp,image/gif" class="d-none" />
                <div id="bannerActions" class="smooth-alert is-hidden alert alert-info d-flex flex-wrap align-items-center gap-2 py-2 px-3 mb-2">
                  <span class="small flex-grow-1"><i class="bi bi-image me-1"></i>Preview banner baru siap disimpan (maks. 3 MB).</span>
                  <button type="submit" class="btn btn-primary btn-sm px-3">Simpan Banner</button>
                  <button type="button" class="btn btn-outline-secondary btn-sm px-3" id="btnBatalBanner">Batal</button>
                </div>
              </form>

              <!-- Identitas Utama Gaya X -->
              <div class="d-flex align-items-center flex-wrap gap-2 mb-1">
                <h4 class="fw-bold mb-0"><?= htmlspecialchars($user['nama_lengkap']) ?></h4>
                <?php if (isMaster()): ?>
                  <span class="badge rounded-pill text-bg-warning"><i class="bi bi-crown-fill me-1"></i>Pemilik Perpustakaan</span>
                <?php elseif (isAdmin()): ?>
                  <span class="badge rounded-pill text-bg-primary"><i class="bi bi-shield-check me-1"></i>Admin Perpustakaan</span>
                <?php else: ?>
                  <span class="badge rounded-pill bg-secondary-subtle text-secondary-emphasis">Anggota / Pengunjung</span>
                <?php endif; ?>
              </div>
              <div class="text-body-secondary small mb-2"><?= htmlspecialchars($user['email']) ?></div>

              <?php if (!empty($user['alamat'])): ?>
                <p class="mb-2"><?= htmlspecialchars($user['alamat']) ?></p>
              <?php endif; ?>

              <!-- Baris Metadata (NIM, Prodi, Telp, Tgl Lahir) -->
              <div class="d-flex flex-wrap gap-3 small text-body-secondary mb-3">
                <?php if (!empty($user['no_identitas'])): ?>
                  <span><i class="bi bi-card-text me-1"></i><?= htmlspecialchars($user['no_identitas']) ?></span>
                <?php endif; ?>
                <?php if (!empty($user['prodi_kelas'])): ?>
                  <span><i class="bi bi-mortarboard me-1"></i><?= htmlspecialchars($user['prodi_kelas']) ?></span>
                <?php endif; ?>
                <?php if (!empty($user['no_telp'])): ?>
                  <span><i class="bi bi-telephone me-1"></i><?= htmlspecialchars($user['no_telp']) ?></span>
                <?php endif; ?>
                <?php if (!empty($user['tgl_lahir'])): ?>
                  <span><i class="bi bi-calendar3 me-1"></i>Lahir <?= htmlspecialchars($user['tgl_lahir']) ?></span>
                <?php endif; ?>
              </div>

              <!-- Baris Statistik Gaya Followers/Following X -->
              <div class="d-flex flex-wrap gap-4 small mb-2">
                <span><strong class="text-body"><?= $cntTotal ?></strong> <span class="text-body-secondary">Kunjungan</span></span>
                <span><strong class="text-body"><?= $cntBuku ?></strong> <span class="text-body-secondary">Aktivitas Buku</span></span>
                <span><strong class="<?= $cntPinjamAktif > 0 ? 'text-primary' : 'text-body' ?>"><?= $cntPinjamAktif ?></strong> <span class="text-body-secondary">Buku Dipinjam</span></span>
                <span><strong class="<?= $cntActive > 0 ? 'text-warning' : 'text-body' ?>"><?= $cntActive ?></strong> <span class="text-body-secondary">Sedang Aktif</span></span>
              </div>

              <!-- Tabs ala X -->
              <ul class="nav x-tabs border-top mt-2" id="profileTabs" role="tablist">
                <li class="nav-item" role="presentation">
                  <button class="nav-link active" id="tab-history" data-bs-toggle="tab" data-bs-target="#pane-history" type="button" role="tab">
                    <i class="bi bi-clock-history me-1"></i>Riwayat
                  </button>
                </li>
                <li class="nav-item" role="presentation">
                  <button class="nav-link" id="tab-pinjam" data-bs-toggle="tab" data-bs-target="#pane-pinjam" type="button" role="tab">
                    <i class="bi bi-journal-bookmark me-1"></i>Pinjaman
                    <?php if ($cntPinjamAktif > 0): ?>
                      <span class="badge rounded-pill text-bg-primary ms-1"><?= $cntPinjamAktif ?></span>
                    <?php endif; ?>
                  </button>
                </li>
                <li class="nav-item" role="presentation">
                  <button class="nav-link" id="tab-edit" data-bs-toggle="tab" data-bs-target="#pane-edit" type="button" role="tab">
                    <i class="bi bi-pencil-square me-1"></i>Edit Profil
                  </button>
                </li>
                <li class="nav-item" role="presentation">
                  <button class="nav-link" id="tab-pass" data-bs-toggle="tab" data-bs-target="#pane-pass" type="button" role="tab">
                    <i class="bi bi-shield-lock me-1"></i>Ubah Password
                  </button>
                </li>
              </ul>
            </div>
          </div>

          <!-- Konten Tab -->
          <div class="tab-content">
            <!-- TAB 1: RIWAYAT (Konsep Visual Timeline + Hero Card) -->
            <div class="tab-pane fade show active" id="pane-history" role="tabpanel">
              <div class="card shadow-sm">
                <div class="card-body p-3 p-md-4">
                  <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                    <h4 class="fw-bold mb-0">Riwayat</h4>
                    <div class="d-flex align-items-center gap-2">
                      <span class="badge rounded-pill text-bg-primary px-3 py-2"><?= $cntTotal ?> Aktivitas</span>
                      <a href="kunjungan.php?tambah=1" class="btn btn-outline-primary btn-sm rounded-pill px-3">
                        <i class="bi bi-plus-lg me-1"></i>Absen Baru
                      </a>
                    </div>
                  </div>

                  <?php if ($activeVisit): ?>
                    <?php
                      $heroTitle = !empty($activeVisit['judul_buku'])
                          ? $activeVisit['judul_buku']
                          : (!empty($activeVisit['detail_tugas']) ? $activeVisit['detail_tugas'] : $activeVisit['keperluan']);
                      $heroStyle = getKeperluanStyle($activeVisit['keperluan']);
                    ?>
                    <div class="hist-hero mb-3" style="background: <?= $heroStyle['bg'] ?>;">
                      <span class="hist-hero-badge">Lanjutkan</span>
                      <div class="d-flex justify-content-between align-items-end gap-3 flex-wrap">
                        <div>
                          <div class="h4 fw-bold mb-1"><?= htmlspecialchars($heroTitle) ?></div>
                          <div class="small opacity-75">
                            <i class="bi bi-clock me-1"></i><?= date('d M Y', strtotime($activeVisit['tanggal'])) ?>
                            &middot; <?= htmlspecialchars($activeVisit['keperluan']) ?>
                            &middot; Masuk <?= substr($activeVisit['jam_masuk'], 0, 5) ?>
                          </div>
                        </div>
                        <form method="post" action="kunjungan.php">
<?= csrf_field() ?>
                          <input type="hidden" name="aksi" value="checkout" />
                          <input type="hidden" name="id_kunjungan" value="<?= (int)$activeVisit['id_kunjungan'] ?>" />
                          <button type="submit" class="btn btn-light rounded-pill px-3 fw-semibold shadow-sm" title="Catat Jam Keluar">
                            <i class="bi bi-check2-circle me-1 text-success"></i>Selesai
                          </button>
                        </form>
                      </div>
                      <div class="hist-hero-progress"><span></span></div>
                    </div>
                  <?php endif; ?>

                  <?php if (!empty($groupedHistory)): ?>
                    <?php foreach ($groupedHistory as $tgl => $rows): ?>
                      <div class="hist-date-header"><?= formatIndoHeaderDate($tgl, $bulanMap) ?></div>

                      <?php foreach ($rows as $h): ?>
                        <?php
                          $isInside = empty($h['jam_keluar']);
                          $title    = !empty($h['judul_buku'])
                              ? $h['judul_buku']
                              : (!empty($h['detail_tugas']) ? $h['detail_tugas'] : $h['keperluan']);
                          $st       = getKeperluanStyle($h['keperluan']);
                          $pct      = $isInside ? 55 : 100;
                        ?>
                        <div class="hist-item-card">
                          <div class="hist-thumb" style="background: <?= $st['bg'] ?>;">
                            <i class="bi <?= $st['icon'] ?>"></i>
                            <span class="hist-thumb-dot">
                              <i class="bi <?= $isInside ? 'bi-play-fill' : 'bi-check-lg' ?>"></i>
                            </span>
                          </div>
                          <div class="flex-grow-1 min-w-0">
                            <div class="d-flex justify-content-between align-items-start gap-2">
                              <div class="fw-bold text-truncate"><?= htmlspecialchars($title) ?></div>
                              <span class="small text-body-secondary text-nowrap">
                                <i class="bi bi-clock me-1"></i><?= substr($h['jam_masuk'], 0, 5) ?>
                              </span>
                            </div>
                            <div class="hist-meta-box">
                              <div class="d-flex justify-content-between align-items-center small gap-2">
                                <span class="fw-medium"><?= htmlspecialchars($h['keperluan']) ?></span>
                                <span class="text-body-secondary text-nowrap">
                                  <?= substr($h['jam_masuk'], 0, 5) ?> / <?= $isInside ? '<span class="text-warning fw-semibold">Aktif</span>' : substr($h['jam_keluar'], 0, 5) ?>
                                </span>
                              </div>
                              <div class="hist-bar"><span style="width: <?= $pct ?>%; background: <?= $isInside ? '#ef4444' : '#10b981' ?>;"></span></div>
                            </div>
                          </div>
                        </div>
                      <?php endforeach; ?>
                    <?php endforeach; ?>
                  <?php else: ?>
                    <div class="text-center py-5 text-body-secondary">
                      <i class="bi bi-clock-history fs-1 d-block mb-2 opacity-50"></i>
                      <div class="fw-semibold mb-1">Belum ada riwayat kunjungan</div>
                      <div class="small mb-3">Riwayat absen masuk, buku yang dibaca, dan tugas Anda akan tampil di sini.</div>
                      <a href="kunjungan.php?tambah=1" class="btn btn-primary btn-sm rounded-pill px-4">Absen Masuk Sekarang</a>
                    </div>
                  <?php endif; ?>
                </div>
              </div>
            </div>

            <!-- TAB PINJAMAN: TERINTEGRASI DENGAN STOK BUKU -->
            <div class="tab-pane fade" id="pane-pinjam" role="tabpanel">
              <div class="card shadow-sm">
                <div class="card-body p-3 p-md-4">
                  <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                    <h4 class="fw-bold mb-0">Pinjaman Buku Saya</h4>
                    <span class="badge rounded-pill text-bg-primary px-3 py-2"><?= $cntPinjamAktif ?> Sedang Dipinjam</span>
                  </div>

                  <?php if (!empty($pinjamanAktif)): ?>
                    <div class="mb-4">
                      <div class="hist-date-header">Sedang Dipinjam</div>
                      <?php foreach ($pinjamanAktif as $pj): ?>
                        <?php
                          $isLate = (date('Y-m-d') > $pj['tgl_jatuh_tempo']);
                        ?>
                        <div class="hist-item-card">
                          <div class="hist-thumb" style="background: linear-gradient(135deg,#0ea5e9,#2563eb);">
                            <i class="bi bi-journal-bookmark-fill"></i>
                          </div>
                          <div class="flex-grow-1 min-w-0">
                            <div class="d-flex justify-content-between align-items-start gap-2 flex-wrap">
                              <div>
                                <div class="fw-bold"><?= htmlspecialchars($pj['judul_buku'] ?: 'Buku #' . $pj['id_buku']) ?></div>
                                <div class="small text-body-secondary">
                                  <?= htmlspecialchars(($pj['kode_buku'] ? $pj['kode_buku'] . ' · ' : '') . ($pj['penulis'] ?? '')) ?>
                                </div>
                              </div>
                              <form method="post" onsubmit="return confirm('Kembalikan buku ini sekarang?');">
<?= csrf_field() ?>
                                <input type="hidden" name="aksi" value="kembalikan_buku" />
                                <input type="hidden" name="id_pinjam" value="<?= (int)$pj['id_pinjam'] ?>" />
                                <button type="submit" class="btn btn-success btn-sm rounded-pill px-3">
                                  <i class="bi bi-box-arrow-in-down-left me-1"></i>Kembalikan Buku
                                </button>
                              </form>
                            </div>
                            <div class="hist-meta-box d-flex flex-wrap justify-content-between align-items-center small gap-2">
                              <span>Pinjam: <strong><?= date('d/m/Y', strtotime($pj['tgl_pinjam'])) ?></strong></span>
                              <span class="<?= $isLate ? 'text-danger fw-semibold' : 'text-body-secondary' ?>">
                                Jatuh Tempo: <?= date('d/m/Y', strtotime($pj['tgl_jatuh_tempo'])) ?>
                                <?= $isLate ? ' (Terlambat)' : '' ?>
                              </span>
                            </div>
                          </div>
                        </div>
                      <?php endforeach; ?>
                    </div>
                  <?php else: ?>
                    <div class="alert alert-secondary py-3 small mb-4">
                      <i class="bi bi-info-circle me-1"></i>Tidak ada buku yang sedang Anda pinjam saat ini.
                    </div>
                  <?php endif; ?>

                  <?php if (!empty($pinjamanSelesai)): ?>
                    <div class="hist-date-header">Riwayat Pengembalian</div>
                    <?php foreach ($pinjamanSelesai as $pj): ?>
                      <div class="hist-item-card opacity-75">
                        <div class="hist-thumb" style="background: linear-gradient(135deg,#10b981,#059669);">
                          <i class="bi bi-journal-check"></i>
                        </div>
                        <div class="flex-grow-1 min-w-0">
                          <div class="fw-bold text-truncate"><?= htmlspecialchars($pj['judul_buku'] ?: 'Buku #' . $pj['id_buku']) ?></div>
                          <div class="small text-body-secondary">
                            Pinjam <?= date('d/m/Y', strtotime($pj['tgl_pinjam'])) ?> &middot;
                            Kembali <?= $pj['tgl_kembali'] ? date('d/m/Y', strtotime($pj['tgl_kembali'])) : '-' ?>
                          </div>
                        </div>
                        <span class="badge text-bg-success">Dikembalikan</span>
                      </div>
                    <?php endforeach; ?>
                  <?php endif; ?>
                </div>
              </div>
            </div>

            <!-- TAB 2: EDIT PROFIL -->
            <div class="tab-pane fade" id="pane-edit" role="tabpanel">
              <div class="card shadow-sm">
                <div class="card-body p-4">
                  <form method="post">
<?= csrf_field() ?>
                    <input type="hidden" name="aksi" value="update_profil" />
                    <div class="row g-3">
                      <div class="col-md-6">
                        <label class="form-label small fw-semibold">Nama Lengkap</label>
                        <input type="text" name="nama_lengkap" class="form-control" value="<?= htmlspecialchars($user['nama_lengkap']) ?>" required />
                      </div>
                      <div class="col-md-6">
                        <label class="form-label small fw-semibold">Email</label>
                        <input type="email" name="email" class="form-control" value="<?= htmlspecialchars($user['email']) ?>" required />
                      </div>
                      <div class="col-md-6">
                        <label class="form-label small fw-semibold">Tanggal Lahir</label>
                        <input type="date" name="tgl_lahir" class="form-control" value="<?= htmlspecialchars($user['tgl_lahir'] ?? '') ?>" />
                      </div>
                      <div class="col-md-6">
                        <label class="form-label small fw-semibold">No. Telepon</label>
                        <input type="text" name="no_telp" class="form-control" value="<?= htmlspecialchars($user['no_telp'] ?? '') ?>" placeholder="08xxxxxxxxxx" />
                      </div>
                      <div class="col-12">
                        <label class="form-label small fw-semibold">Bio / Alamat</label>
                        <textarea name="alamat" class="form-control" rows="3" placeholder="Alamat atau bio singkat..."><?= htmlspecialchars($user['alamat'] ?? '') ?></textarea>
                      </div>
                      <div class="col-12 d-flex justify-content-end">
                        <button type="submit" class="btn btn-primary rounded-pill px-4">
                          <i class="bi bi-save me-1"></i>Simpan Perubahan
                        </button>
                      </div>
                    </div>
                  </form>
                </div>
              </div>
            </div>

            <!-- TAB 3: UBAH PASSWORD -->
            <div class="tab-pane fade" id="pane-pass" role="tabpanel">
              <div class="card shadow-sm">
                <div class="card-body p-4">
                  <form method="post">
<?= csrf_field() ?>
                    <input type="hidden" name="aksi" value="ganti_password" />
                    <div class="mb-3">
                      <label class="form-label small fw-semibold">Password Lama</label>
                      <input type="password" name="password_lama" class="form-control" required />
                    </div>
                    <div class="mb-3">
                      <label class="form-label small fw-semibold">Password Baru</label>
                      <input type="password" name="password_baru" class="form-control" required />
                    </div>
                    <div class="mb-3">
                      <label class="form-label small fw-semibold">Konfirmasi Password Baru</label>
                      <input type="password" name="konfirmasi_password" class="form-control" required />
                    </div>
                    <div class="d-flex justify-content-end">
                      <button type="submit" class="btn btn-warning rounded-pill px-4">
                        <i class="bi bi-key me-1"></i>Perbarui Password
                      </button>
                    </div>
                  </form>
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
  <script>
    // Live preview avatar + transisi halus
    const fotoInput     = document.getElementById('fotoInput');
    const previewImg    = document.getElementById('profilePreview');
    const origFotoSrc   = previewImg ? previewImg.src : '';
    const uploadActions = document.getElementById('uploadActions');
    const btnBatalFoto  = document.getElementById('btnBatalFoto');

    fotoInput?.addEventListener('change', function () {
      const file = this.files[0];
      if (!file) return;
      const reader = new FileReader();
      reader.onload = function (e) {
        previewImg.src = e.target.result;
        uploadActions.classList.remove('is-hidden');
        uploadActions.classList.add('show-anim');
      };
      reader.readAsDataURL(file);
    });

    btnBatalFoto?.addEventListener('click', function () {
      uploadActions.classList.remove('show-anim');
      uploadActions.classList.add('is-hidden');
      previewImg.src = origFotoSrc;
      fotoInput.value = '';
    });

    // Live preview foto background / banner + transisi halus
    const bannerInput   = document.getElementById('bannerInput');
    const bannerPreview = document.getElementById('bannerPreview');
    const origBannerBg  = bannerPreview ? bannerPreview.style.backgroundImage : '';
    const bannerActions = document.getElementById('bannerActions');
    const btnBatalBan   = document.getElementById('btnBatalBanner');

    bannerInput?.addEventListener('change', function () {
      const file = this.files[0];
      if (!file) return;
      const reader = new FileReader();
      reader.onload = function (e) {
        bannerPreview.style.backgroundImage = `url('${e.target.result}')`;
        bannerActions.classList.remove('is-hidden');
        bannerActions.classList.add('show-anim');
      };
      reader.readAsDataURL(file);
    });

    btnBatalBan?.addEventListener('click', function () {
      bannerActions.classList.remove('show-anim');
      bannerActions.classList.add('is-hidden');
      bannerPreview.style.backgroundImage = origBannerBg;
      bannerInput.value = '';
    });

    // Transisi halus saat klik tombol close (×) pada alert
    document.querySelectorAll('.smooth-alert .btn-close').forEach(btn => {
      btn.removeAttribute('data-bs-dismiss');
      btn.addEventListener('click', function () {
        const alertEl = this.closest('.smooth-alert');
        if (!alertEl) return;
        alertEl.classList.remove('show-anim');
        alertEl.classList.add('is-hidden');
        setTimeout(() => alertEl.remove(), 420);
      });
    });
  </script>
</body>
</html>