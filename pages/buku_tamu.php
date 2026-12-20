<?php
require_once __DIR__ . '/../lib/koneksi.php';

$msg     = $_SESSION['flash_tamu_msg'] ?? '';
$msgType = $_SESSION['flash_tamu_type'] ?? 'success';
unset($_SESSION['flash_tamu_msg'], $_SESSION['flash_tamu_type']);

// Halaman PUBLIK (tanpa login): hanya mencatat kunjungan. Pinjam/kembali buku wajib login
// (lewat menu Kunjungan / Profil) agar stok dan data peminjaman tidak bisa dimanipulasi anonim.
$keperluanOptions = ['Membaca Buku', 'Mengerjakan Tugas', 'Akses Komputer / Wi-Fi'];
$bookRequiredOps  = ['Membaca Buku'];

function tamu_flash(string $m, string $t): void {
    $_SESSION['flash_tamu_msg']  = $m;
    $_SESSION['flash_tamu_type'] = $t;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $ip = client_ip();
    $tipe         = ($_POST['tipe_pengunjung'] ?? 'tamu') === 'anggota' ? 'anggota' : 'tamu';
    $keperluan    = trim($_POST['keperluan'] ?? 'Membaca Buku');
    $id_buku      = !empty($_POST['id_buku']) ? (int)$_POST['id_buku'] : null;
    $detail_tugas = mb_substr(trim($_POST['detail_tugas'] ?? ''), 0, 255) ?: null;
    $tanggal      = date('Y-m-d');
    $jam_masuk    = date('H:i:s');
    $id_anggota   = null;
    $nama_tamu    = null;
    $valid        = true;

    if (trim($_POST['website'] ?? '') !== '') {
        // honeypot terisi => bot; pura-pura sukses
        tamu_flash('Check-in berhasil dicatat!', 'success');
        header('Location: buku_tamu.php'); exit;
    }
    if (throttle_count($conn, 'tamu:' . $ip, 600) >= 10) {
        tamu_flash('Terlalu banyak check-in dari perangkat ini. Coba lagi beberapa menit lagi.', 'warning');
        header('Location: buku_tamu.php'); exit;
    }
    if (!in_array($keperluan, $keperluanOptions, true)) {
        tamu_flash('Keperluan tidak valid.', 'warning'); $valid = false;
    }

    if ($valid && $tipe === 'anggota') {
        $nim = mb_substr(trim($_POST['nim'] ?? ''), 0, 30);
        $row = $nim !== '' ? db_row($conn, "SELECT id_anggota FROM tb_anggota WHERE nim = ? LIMIT 1", 's', $nim) : null;
        if (!$row) {
            throttle_hit($conn, 'tamu:' . $ip);
            tamu_flash('NIM tidak ditemukan. Periksa kembali, atau pilih "Tamu Luar".', 'warning');
            $valid = false;
        } else {
            $id_anggota = (int)$row['id_anggota'];
        }
    } elseif ($valid) {
        $nama_tamu = mb_substr(trim($_POST['nama_tamu'] ?? ''), 0, 100);
        if ($nama_tamu === '') {
            tamu_flash('Nama lengkap tamu wajib diisi.', 'warning'); $valid = false;
        }
    }

    if ($valid && in_array($keperluan, $bookRequiredOps, true)) {
        if ($id_buku === null || !db_row($conn, "SELECT id_buku FROM tb_buku WHERE id_buku = ? LIMIT 1", 'i', $id_buku)) {
            tamu_flash('Silakan cari dan pilih buku dari katalog untuk keperluan ' . $keperluan . '.', 'warning'); $valid = false;
        }
    } elseif ($valid && $keperluan === 'Mengerjakan Tugas' && empty($detail_tugas)) {
        tamu_flash('Kolom Tugas yang Dikerjakan wajib diisi.', 'warning'); $valid = false;
    }

    if ($valid) {
        if (!in_array($keperluan, $bookRequiredOps, true)) $id_buku = null;
        if ($keperluan !== 'Mengerjakan Tugas') $detail_tugas = null;
        try {
            $st = db_run($conn, "INSERT INTO tb_kunjungan (id_anggota, id_user, nama_tamu, tanggal, jam_masuk, jam_keluar, keperluan, id_buku, detail_tugas) VALUES (?, NULL, ?, ?, ?, NULL, ?, ?, ?)",
                'issssis', $id_anggota, $nama_tamu, $tanggal, $jam_masuk, $keperluan, $id_buku, $detail_tugas);
            mysqli_stmt_close($st);
            throttle_hit($conn, 'tamu:' . $ip);
            tamu_flash($tipe === 'anggota' ? 'Check-in anggota berhasil dicatat!' : ('Selamat datang, ' . $nama_tamu . '! Kehadiran tamu berhasil dicatat.'), 'success');
        } catch (Throwable $ex) {
            error_log('buku_tamu: ' . $ex->getMessage());
            tamu_flash('Gagal mencatat kunjungan. Silakan coba lagi.', 'danger');
        }
    }
    header('Location: buku_tamu.php');
    exit;
}

$pageTitle = 'PerpusKU | Buku Tamu Mandiri';
include __DIR__ . '/../lib/layout_head.php';
?>
<body class="bg-body-tertiary d-flex align-items-center justify-content-center min-vh-100 py-4 px-3">
  <div class="w-100" style="max-width: 480px;">
    <div class="card shadow-lg border-0" style="overflow: visible; border-radius: 0.75rem;">
      <div class="card-header bg-primary text-white p-4 border-0" style="border-radius: 0.75rem 0.75rem 0 0;">
        <div class="d-flex align-items-center gap-2 mb-1">
          <i class="bi bi-book-half fs-4"></i>
          <h5 class="mb-0 fw-bold">Buku Tamu Mandiri Perpustakaan</h5>
        </div>
        <div class="small opacity-75">Isi form ini tanpa perlu login — data langsung masuk ke laporan kunjungan.</div>
      </div>

      <div class="card-body p-4">
        <?php if ($msg): ?>
          <div class="alert alert-<?= $msgType ?> alert-dismissible fade show d-flex align-items-center gap-2" role="alert">
            <i class="bi <?= $msgType === 'success' ? 'bi-check-circle-fill' : ($msgType === 'warning' ? 'bi-exclamation-triangle-fill' : 'bi-x-circle-fill') ?>"></i>
            <span><?= htmlspecialchars($msg) ?></span>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
          </div>
        <?php endif; ?>

        <form method="post" id="formBukuTamu" autocomplete="off">
<?= csrf_field() ?>
          <div style="position:absolute;left:-9999px;" aria-hidden="true"><input type="text" name="website" tabindex="-1" autocomplete="off" /></div>
          <!-- Pilihan Mode: Tamu Luar vs Anggota -->
          <div class="btn-group w-100 mb-3" role="group" aria-label="Tipe Pengunjung">
            <input type="radio" class="btn-check" name="tipe_pengunjung" id="tipeTamu" value="tamu" checked />
            <label class="btn btn-outline-primary" for="tipeTamu"><i class="bi bi-person-badge me-1"></i>Tamu Luar</label>
            <input type="radio" class="btn-check" name="tipe_pengunjung" id="tipeAnggota" value="anggota" />
            <label class="btn btn-outline-primary" for="tipeAnggota"><i class="bi bi-people me-1"></i>Anggota Terdaftar</label>
          </div>

          <div class="mb-3" id="wrapTamu">
            <label class="form-label small fw-semibold">Nama Lengkap Tamu <span class="text-danger">*</span></label>
            <input type="text" name="nama_tamu" id="inputNamaTamu" maxlength="100" class="form-control" placeholder="Ketik nama lengkap Anda..." required />
            <div class="form-text">Untuk pengunjung sementara dari luar perpustakaan (tanpa akun).</div>
          </div>

          <div class="mb-3 d-none" id="wrapAnggota">
            <label class="form-label small fw-semibold">NIM / NIS Anggota <span class="text-danger">*</span></label>
            <input type="text" name="nim" id="inputNim" maxlength="30" class="form-control" placeholder="Ketik NIM / NIS Anda..." />
            <div class="form-text">Daftar anggota tidak ditampilkan demi privasi. Masukkan NIM Anda langsung.</div>
          </div>

          <div class="mb-3">
            <label class="form-label small fw-semibold">Keperluan Berkunjung <span class="text-danger">*</span></label>
            <select name="keperluan" id="selectKeperluan" class="form-select" required>
              <?php foreach ($keperluanOptions as $opt): ?>
                <option value="<?= e($opt) ?>"><?= e($opt) ?></option>
              <?php endforeach; ?>
            </select>
            <div class="form-text">Ingin meminjam atau mengembalikan buku? <a href="index.php">Login</a> terlebih dahulu.</div>
          </div>

          <div class="mb-3 position-relative" id="wrapBuku">
            <label class="form-label small fw-semibold">Pilih Buku yang Dibaca <span class="text-danger">*</span></label>
            <input type="hidden" name="id_buku" id="inputIdBuku" value="" />
            <input type="text" id="inputCariBuku" class="form-control" placeholder="Ketik judul, penulis, atau kode buku..." autocomplete="off" />
            <div id="hasilCariBuku" class="list-group position-absolute w-100 shadow-lg border mt-1 d-none" style="z-index: 1060; max-height: 240px; overflow-y: auto;"></div>
            <div id="bukuTerpilih" class="small text-success mt-1 d-none">
              <i class="bi bi-check-circle-fill me-1"></i>Buku terpilih: <strong id="judulBukuTerpilih"></strong>
              <button type="button" class="btn btn-link btn-sm text-danger p-0 ms-2" id="btnResetBuku">Ganti</button>
            </div>
          </div>

          <div class="mb-3 d-none" id="wrapTugas">
            <label class="form-label small fw-semibold">Tugas yang Dikerjakan <span class="text-danger">*</span></label>
            <input type="text" name="detail_tugas" id="inputDetailTugas" maxlength="255" class="form-control" placeholder="Contoh: Makalah Sistem Operasi / Skripsi Bab 2..." />
          </div>

          <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold" id="btnSubmitTamu">
            <i class="bi bi-check-circle me-1"></i>Check-In Sekarang
          </button>
        </form>

        <div class="text-center border-top mt-3 pt-3">
          <a href="index.php" class="text-decoration-none small">
            <i class="bi bi-arrow-left me-1"></i>Kembali ke Halaman Login
          </a>
        </div>
      </div>
    </div>
  </div>

  <?php include __DIR__ . '/../lib/layout_scripts.php'; ?>
  <script>
    const tipeTamu = document.getElementById('tipeTamu');
    const tipeAnggota = document.getElementById('tipeAnggota');
    const wrapTamu = document.getElementById('wrapTamu');
    const wrapAnggota = document.getElementById('wrapAnggota');
    const inputNama = document.getElementById('inputNamaTamu');
    const inputNim = document.getElementById('inputNim');

    function syncTipe() {
      const isTamu = tipeTamu.checked;
      wrapTamu.classList.toggle('d-none', !isTamu);
      wrapAnggota.classList.toggle('d-none', isTamu);
      inputNama.required = isTamu;
      inputNim.required = !isTamu;
    }
    tipeTamu.addEventListener('change', syncTipe);
    tipeAnggota.addEventListener('change', syncTipe);
    syncTipe();

    const selectKep = document.getElementById('selectKeperluan');
    const wrapBuku = document.getElementById('wrapBuku');
    const wrapTugas = document.getElementById('wrapTugas');
    const inputTugas = document.getElementById('inputDetailTugas');
    const bookOps = ['Membaca Buku'];

    function syncKeperluan() {
      const val = selectKep.value;
      wrapBuku.classList.toggle('d-none', !bookOps.includes(val));
      wrapTugas.classList.toggle('d-none', val !== 'Mengerjakan Tugas');
      inputTugas.required = (val === 'Mengerjakan Tugas');
    }
    selectKep.addEventListener('change', syncKeperluan);
    syncKeperluan();

    // Autocomplete katalog (semua teks dimasukkan lewat textContent => aman dari XSS)
    const inputCari = document.getElementById('inputCariBuku');
    const hasilCari = document.getElementById('hasilCariBuku');
    const inputIdBuku = document.getElementById('inputIdBuku');
    const boxTerpilih = document.getElementById('bukuTerpilih');
    const lblJudul = document.getElementById('judulBukuTerpilih');
    const btnReset = document.getElementById('btnResetBuku');
    let timer = null;

    inputCari.addEventListener('input', () => {
      clearTimeout(timer);
      const q = inputCari.value.trim();
      inputIdBuku.value = '';
      boxTerpilih.classList.add('d-none');
      if (q.length < 2) { hasilCari.classList.add('d-none'); hasilCari.textContent = ''; return; }
      timer = setTimeout(async () => {
        try {
          const res = await fetch('api_cari_buku.php?q=' + encodeURIComponent(q));
          const data = await res.json();
          hasilCari.textContent = '';
          if (!data || data.length === 0) {
            const d = document.createElement('div');
            d.className = 'list-group-item small text-body-secondary';
            d.textContent = 'Buku tidak ditemukan.';
            hasilCari.appendChild(d);
          } else {
            data.forEach(item => {
              const a = document.createElement('button');
              a.type = 'button';
              a.className = 'list-group-item list-group-item-action py-2 small';
              a.textContent = (item.kode_buku ? item.kode_buku + ' — ' : '') + item.judul_buku + (item.penulis ? ' (' + item.penulis + ')' : '');
              a.addEventListener('click', () => {
                inputIdBuku.value = item.id_buku;
                inputCari.value = item.judul_buku;
                lblJudul.textContent = item.judul_buku;
                boxTerpilih.classList.remove('d-none');
                hasilCari.classList.add('d-none');
              });
              hasilCari.appendChild(a);
            });
          }
          hasilCari.classList.remove('d-none');
        } catch (err) { hasilCari.classList.add('d-none'); }
      }, 250);
    });
    btnReset.addEventListener('click', () => {
      inputIdBuku.value = ''; inputCari.value = ''; boxTerpilih.classList.add('d-none'); inputCari.focus();
    });
    document.addEventListener('click', (e) => { if (!wrapBuku.contains(e.target)) hasilCari.classList.add('d-none'); });

    document.getElementById('formBukuTamu').addEventListener('submit', function (e) {
      if (bookOps.includes(selectKep.value) && !inputIdBuku.value) {
        e.preventDefault();
        alert('Silakan pilih buku dari daftar hasil pencarian terlebih dahulu.');
        inputCari.focus();
        return;
      }
      const btn = document.getElementById('btnSubmitTamu');
      btn.disabled = true;
      btn.textContent = 'Menyimpan...';
    });
  </script>
</body>
</html>
