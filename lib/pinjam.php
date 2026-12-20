<?php
/**
 * Logika kunjungan + peminjaman/pengembalian buku dalam SATU transaksi database.
 * Satu implementasi dipakai oleh kunjungan.php dan profile.php (sebelumnya disalin di 3 tempat).
 */
require_once __DIR__ . '/koneksi.php';

/** Exception dengan pesan yang aman ditampilkan ke pengguna. */
class PerpusException extends RuntimeException {}

/** Jalankan $fn dalam transaksi. Mengembalikan [bool ok, string pesan]. */
function perpus_tx(mysqli $c, callable $fn): array {
    mysqli_begin_transaction($c);
    try {
        $msg = (string)$fn();
        mysqli_commit($c);
        return [true, $msg];
    } catch (PerpusException $ex) {
        mysqli_rollback($c);
        return [false, $ex->getMessage()];
    } catch (Throwable $ex) {
        mysqli_rollback($c);
        error_log('perpus_tx: ' . $ex->getMessage());
        return [false, 'Terjadi kesalahan pada server. Data tidak diubah.'];
    }
}

/** Kurangi stok secara atomik. Gagal bila stok 0 (aman dari balapan dua peminjam). */
function stok_kurangi(mysqli $c, int $idBuku): void {
    // status dihitung dari stok LAMA (urutan kolom SET penting)
    $st = db_run($c, "UPDATE tb_buku SET status = IF(stok - 1 <= 0 AND status = 'Tersedia', 'Dipinjam', status), stok = stok - 1 WHERE id_buku = ? AND stok > 0", 'i', $idBuku);
    if (db_affected($st) !== 1) {
        throw new PerpusException('Stok buku ini sedang habis (0), tidak dapat dipinjam saat ini.');
    }
}

function stok_tambah(mysqli $c, int $idBuku): void {
    db_affected(db_run($c, "UPDATE tb_buku SET stok = stok + 1, status = IF(status = 'Dipinjam', 'Tersedia', status) WHERE id_buku = ?", 'i', $idBuku));
}

/**
 * Cari 1 pinjaman aktif milik peminjam (dikunci FOR UPDATE).
 * Pencocokan HANYA lewat id_user / id_anggota / email akun. Nama dipakai hanya untuk tamu tanpa akun.
 */
function cari_pinjaman_aktif(mysqli $c, int $idBuku, ?int $idUser, ?int $idAnggota, ?string $email, ?string $namaTamu): ?array {
    $conds = []; $types = 'i'; $params = [$idBuku];
    if ($idUser)    { $conds[] = 'id_user = ?';    $types .= 'i'; $params[] = $idUser; }
    if ($idAnggota) { $conds[] = 'id_anggota = ?'; $types .= 'i'; $params[] = $idAnggota; }
    if ($email)     { $conds[] = 'LOWER(email_peminjam) = LOWER(?)'; $types .= 's'; $params[] = $email; }
    if (!$conds) {
        if ($namaTamu === null || trim($namaTamu) === '') return null;
        $conds[] = '(id_user IS NULL AND id_anggota IS NULL AND LOWER(TRIM(nama_peminjam)) = LOWER(TRIM(?)))';
        $types .= 's'; $params[] = $namaTamu;
    }
    $sql = "SELECT id_pinjam FROM tb_peminjaman WHERE id_buku = ? AND status = 'Dipinjam' AND (" . implode(' OR ', $conds) . ")
            ORDER BY tgl_pinjam ASC, id_pinjam ASC LIMIT 1 FOR UPDATE";
    return db_row($c, $sql, $types, ...$params);
}

function tutup_pinjaman(mysqli $c, int $idPinjam, int $idBuku, string $tanggal): void {
    $st = db_run($c, "UPDATE tb_peminjaman SET status = 'Dikembalikan', tgl_kembali = ? WHERE id_pinjam = ? AND status = 'Dipinjam'", 'si', $tanggal, $idPinjam);
    if (db_affected($st) !== 1) {
        throw new PerpusException('Peminjaman ini sudah dikembalikan sebelumnya.');
    }
    stok_tambah($c, $idBuku);
}

/**
 * Catat kunjungan; bila keperluannya Meminjam/Mengembalikan, stok & tb_peminjaman ikut diperbarui.
 * $v: id_anggota, id_user, nama_tamu, tanggal, jam_masuk, jam_keluar, keperluan, id_buku, detail_tugas,
 *     nama_peminjam, email_peminjam
 * Mengembalikan pesan tambahan untuk ditampilkan. Melempar PerpusException bila ditolak.
 */
function catat_kunjungan(mysqli $c, array $v): string {
    $kep    = $v['keperluan'];
    $idBuku = $v['id_buku'] ?? null;
    $extra  = '';

    if ($kep === 'Meminjam Buku' && $idBuku !== null) {
        stok_kurangi($c, (int)$idBuku);
    }
    if ($kep === 'Mengembalikan Buku' && $idBuku !== null) {
        $p = cari_pinjaman_aktif($c, (int)$idBuku, $v['id_user'] ?? null, $v['id_anggota'] ?? null, $v['email_peminjam'] ?? null, $v['nama_peminjam'] ?? null);
        if (!$p) {
            throw new PerpusException('Tidak ditemukan pinjaman aktif untuk buku ini atas nama peminjam tersebut, jadi pengembalian tidak dicatat.');
        }
        tutup_pinjaman($c, (int)$p['id_pinjam'], (int)$idBuku, $v['tanggal']);
        $extra = ' Stok buku bertambah 1.';
    }

    $st = db_run(
        $c,
        "INSERT INTO tb_kunjungan (id_anggota, id_user, nama_tamu, tanggal, jam_masuk, jam_keluar, keperluan, id_buku, detail_tugas) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)",
        'iisssssis',
        $v['id_anggota'] ?? null, $v['id_user'] ?? null, $v['nama_tamu'] ?? null,
        $v['tanggal'], $v['jam_masuk'], $v['jam_keluar'] ?? null, $kep, $idBuku, $v['detail_tugas'] ?? null
    );
    $newId = (int)mysqli_stmt_insert_id($st);
    mysqli_stmt_close($st);

    if ($kep === 'Meminjam Buku' && $idBuku !== null) {
        $nama = trim((string)($v['nama_peminjam'] ?? '')) ?: 'Tamu Umum';
        $tempo = date('Y-m-d', strtotime($v['tanggal'] . ' +7 days'));
        db_affected(db_run(
            $c,
            "INSERT INTO tb_peminjaman (id_kunjungan, id_anggota, id_user, nama_peminjam, email_peminjam, id_buku, tgl_pinjam, tgl_jatuh_tempo, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'Dipinjam')",
            'iiississ',
            $newId, $v['id_anggota'] ?? null, $v['id_user'] ?? null, $nama, $v['email_peminjam'] ?? null, (int)$idBuku, $v['tanggal'], $tempo
        ));
        $extra = ' Stok buku berkurang 1 & tercatat sebagai pinjaman.';
    }
    return $extra;
}

/** Hapus kunjungan; bila itu peminjaman yang MASIH aktif, stok dikembalikan. */
function hapus_kunjungan(mysqli $c, int $idKunjungan): void {
    $old = db_row($c, "SELECT keperluan, id_buku FROM tb_kunjungan WHERE id_kunjungan = ? LIMIT 1 FOR UPDATE", 'i', $idKunjungan);
    if (!$old) throw new PerpusException('Data kunjungan tidak ditemukan.');

    if ($old['keperluan'] === 'Meminjam Buku' && !empty($old['id_buku'])) {
        $loan = db_row($c, "SELECT id_pinjam, status FROM tb_peminjaman WHERE id_kunjungan = ? LIMIT 1 FOR UPDATE", 'i', $idKunjungan);
        if ($loan) {
            if ($loan['status'] === 'Dipinjam') {
                stok_tambah($c, (int)$old['id_buku']); // hanya bila buku belum kembali (hindari stok ganda)
            }
            db_affected(db_run($c, "DELETE FROM tb_peminjaman WHERE id_pinjam = ?", 'i', (int)$loan['id_pinjam']));
        }
    }
    db_affected(db_run($c, "DELETE FROM tb_kunjungan WHERE id_kunjungan = ?", 'i', $idKunjungan));
}
