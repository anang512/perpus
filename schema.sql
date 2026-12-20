-- ============================================================================
-- PerpusKU - skema lengkap (MySQL 8 / MariaDB / TiDB). Jalankan SEKALI pada database kosong.
-- Aman dijalankan ulang (CREATE TABLE IF NOT EXISTS / INSERT IGNORE).
-- ============================================================================
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS table_user (
  id_user       INT AUTO_INCREMENT PRIMARY KEY,
  nama_lengkap  VARCHAR(100) NOT NULL,
  email         VARCHAR(100) NOT NULL UNIQUE,
  password      VARCHAR(255) NOT NULL,            -- hash bcrypt (password_hash)
  tgl_lahir     DATE NULL,
  no_telp       VARCHAR(20) NULL,
  alamat        TEXT NULL,
  role          ENUM('master','admin','anggota') NOT NULL DEFAULT 'anggota',
  no_identitas  VARCHAR(30) NULL,
  prodi_kelas   VARCHAR(100) NULL,
  foto          VARCHAR(40) NULL,                 -- penanda; gambar ada di user_media
  banner        VARCHAR(40) NULL,
  KEY idx_role (role),
  KEY idx_identitas (no_identitas)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS user_media (            -- pengganti folder upload (Vercel read-only)
  id_user INT NOT NULL,
  kind    ENUM('foto','banner') NOT NULL,
  mime    VARCHAR(50) NOT NULL,
  data    MEDIUMBLOB NOT NULL,
  PRIMARY KEY (id_user, kind)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS php_sessions (          -- sesi login (serverless tidak punya disk bersama)
  id         VARCHAR(128) NOT NULL PRIMARY KEY,
  data       MEDIUMTEXT NOT NULL,
  updated_at INT NOT NULL,
  KEY idx_updated (updated_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS rate_limits (           -- pembatas percobaan login/pendaftaran/check-in
  id INT AUTO_INCREMENT PRIMARY KEY,
  k  VARCHAR(120) NOT NULL,
  ts INT NOT NULL,
  KEY idx_k_ts (k, ts)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS tb_anggota (
  id_anggota INT AUTO_INCREMENT PRIMARY KEY,
  nim        VARCHAR(30) NOT NULL UNIQUE,
  nama       VARCHAR(100) NOT NULL,
  prodi      VARCHAR(100) NOT NULL,
  no_hp      VARCHAR(20) NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS tb_buku (
  id_buku    INT AUTO_INCREMENT PRIMARY KEY,
  kode_buku  VARCHAR(30) NOT NULL UNIQUE,
  judul_buku VARCHAR(255) NOT NULL,
  penulis    VARCHAR(150) NOT NULL DEFAULT '',
  jenis_buku VARCHAR(100) NOT NULL DEFAULT '',
  kategori   VARCHAR(100) NOT NULL DEFAULT '',
  lokasi_rak VARCHAR(50)  NOT NULL DEFAULT '',
  stok       INT NOT NULL DEFAULT 1,
  status     VARCHAR(30) NOT NULL DEFAULT 'Tersedia',
  KEY idx_judul (judul_buku),
  KEY idx_kategori (kategori)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS tb_kunjungan (
  id_kunjungan INT AUTO_INCREMENT PRIMARY KEY,
  id_anggota   INT NULL,
  id_user      INT NULL,
  nama_tamu    VARCHAR(100) NULL,
  tanggal      DATE NOT NULL,
  jam_masuk    TIME NOT NULL,
  jam_keluar   TIME NULL,
  keperluan    VARCHAR(100) NOT NULL,
  id_buku      INT NULL,
  detail_tugas VARCHAR(255) NULL,
  created_at   TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY idx_tanggal (tanggal),
  KEY idx_user (id_user),
  KEY idx_anggota (id_anggota),
  KEY idx_buku_k (id_buku)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS tb_peminjaman (
  id_pinjam       INT AUTO_INCREMENT PRIMARY KEY,
  id_kunjungan    INT NULL,
  id_anggota      INT NULL,
  id_user         INT NULL,
  nama_peminjam   VARCHAR(120) NOT NULL,
  email_peminjam  VARCHAR(120) NULL,
  id_buku         INT NOT NULL,
  tgl_pinjam      DATE NOT NULL,
  tgl_jatuh_tempo DATE NOT NULL,
  tgl_kembali     DATE NULL,
  status          ENUM('Dipinjam','Dikembalikan') NOT NULL DEFAULT 'Dipinjam',
  created_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_status (status),
  KEY idx_buku (id_buku),
  KEY idx_email (email_peminjam),
  KEY idx_pinjam_user (id_user),
  KEY idx_pinjam_anggota (id_anggota),
  KEY idx_pinjam_kunj (id_kunjungan)
) ENGINE=InnoDB;

-- Akun Pemilik Perpustakaan (master) awal.
-- Password awal ada di pesan Claude; SEGERA ganti lewat menu Profil setelah login pertama.
INSERT IGNORE INTO table_user (nama_lengkap, email, password, role)
VALUES ('Pemilik Perpustakaan', 'dandiriku@wiskelangan.com', '$2y$10$SD9DLKZ0M9pHp4EyD1Pe1u8LdZfk9HArQdDHQqCrAcAOouH.7cIY6', 'master');

-- Contoh data (boleh dihapus)
INSERT IGNORE INTO tb_buku (kode_buku, judul_buku, penulis, jenis_buku, kategori, lokasi_rak, stok, status) VALUES
('BK-1001','Pemrograman PHP Dasar','Budi Santoso','Buku Teks','Pemrograman','A-01',3,'Tersedia'),
('BK-1002','Kalkulus Jilid 1','Purcell','Buku Teks','Matematika','B-02',2,'Tersedia'),
('BK-1003','One Piece Vol. 1','Eiichiro Oda','Buku Fiksi','Manga','C-03',4,'Tersedia');
INSERT IGNORE INTO tb_anggota (nim, nama, prodi, no_hp) VALUES
('202501003','Anang Eko Firmansah','Teknik Informatika','081288901122'),
('202501014','Siti Nurhaliza','Sistem Informasi','085712345678');
