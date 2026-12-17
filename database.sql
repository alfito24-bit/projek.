-- SIPERPUS CEFADA - skema database awal
-- Import file ini melalui phpMyAdmin. Akun contoh ada di README.txt.
CREATE DATABASE IF NOT EXISTS db_perpustakaan CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE db_perpustakaan;

CREATE TABLE IF NOT EXISTS users (
    id_user INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nama VARCHAR(120) NOT NULL,
    username VARCHAR(50) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('petugas','anggota') NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS anggota (
    id_anggota INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_user INT UNSIGNED NOT NULL UNIQUE,
    nisn CHAR(10) NOT NULL UNIQUE,
    kelas VARCHAR(40) NOT NULL,
    jenis_kelamin VARCHAR(15) NULL,
    alamat VARCHAR(255) NULL,
    no_hp VARCHAR(25) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_anggota_user FOREIGN KEY (id_user) REFERENCES users(id_user)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS kategori (
    id_kategori INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nama_kategori VARCHAR(80) NOT NULL UNIQUE,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS buku (
    id_buku INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_kategori INT UNSIGNED NOT NULL,
    kode_buku VARCHAR(30) NOT NULL UNIQUE,
    judul VARCHAR(180) NOT NULL,
    penulis VARCHAR(120) NOT NULL,
    penerbit VARCHAR(120) NULL,
    tahun_terbit SMALLINT UNSIGNED NULL,
    stok_total INT UNSIGNED NOT NULL DEFAULT 0,
    stok_tersedia INT UNSIGNED NOT NULL DEFAULT 0,
    cover VARCHAR(255) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_buku_judul (judul),
    CONSTRAINT fk_buku_kategori FOREIGN KEY (id_kategori) REFERENCES kategori(id_kategori)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;

-- Setiap baris peminjaman mewakili satu judul buku. Ini menjaga struktur awal tetap sederhana.
CREATE TABLE IF NOT EXISTS peminjaman (
    id_peminjaman INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_anggota INT UNSIGNED NOT NULL,
    id_buku INT UNSIGNED NOT NULL,
    id_petugas INT UNSIGNED NULL,
    tanggal_pinjam DATE NOT NULL,
    tanggal_jatuh_tempo DATE NOT NULL,
    tanggal_kembali DATE NULL,
    denda DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    status ENUM('dipinjam','dikembalikan') NOT NULL DEFAULT 'dipinjam',
    catatan VARCHAR(255) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_peminjaman_status_tempo (status, tanggal_jatuh_tempo),
    CONSTRAINT fk_peminjaman_anggota FOREIGN KEY (id_anggota) REFERENCES anggota(id_anggota)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_peminjaman_buku FOREIGN KEY (id_buku) REFERENCES buku(id_buku)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_peminjaman_petugas FOREIGN KEY (id_petugas) REFERENCES users(id_user)
        ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB;

-- Akun contoh untuk uji coba: Petugas = admin / admin123
-- Anggota = 0098765432 / 0098765432 (password sudah di-hash, bukan plaintext).
INSERT INTO users (id_user, nama, username, password_hash, role, is_active) VALUES
(1, 'Petugas Perpustakaan', 'admin', '$2y$12$hc80pQXry.d/rAoHHlJkXuXrObvJ6Q7G/UkETz5UXAdMRE1X078.q', 'petugas', 1),
(2, 'Siswa Demo', '0098765432', '$2y$12$hcuxJkzat5utXkFcl/hPtuqQap8YZjmhSrDXTSq5ytNninO5WH/9y', 'anggota', 1)
ON DUPLICATE KEY UPDATE nama=VALUES(nama), password_hash=VALUES(password_hash), role=VALUES(role), is_active=VALUES(is_active);

INSERT INTO anggota (id_anggota, id_user, nisn, kelas, jenis_kelamin, alamat, no_hp) VALUES
(1, 2, '0098765432', 'XII RPL', NULL, NULL, NULL)
ON DUPLICATE KEY UPDATE id_user=VALUES(id_user), kelas=VALUES(kelas);

INSERT INTO kategori (id_kategori, nama_kategori) VALUES
(1, 'Kamus'), (2, 'Fiksi'), (3, 'Modul'), (4, 'Pelajaran'),
(5, 'Sejarah'), (6, 'Sains'), (7, 'Biografi'), (8, 'Agama'), (9, 'Non Fiksi')
ON DUPLICATE KEY UPDATE nama_kategori=VALUES(nama_kategori);

INSERT INTO buku (id_buku, id_kategori, kode_buku, judul, penulis, penerbit, tahun_terbit, stok_total, stok_tersedia, cover) VALUES
(1, 2, 'BK001', 'Ima Cerita', 'Desi', NULL, NULL, 5, 5, 'assets/img/lma.png'),
(2, 5, 'BK002', 'Sejarah Sumatra', 'M.C. Ricklefs', NULL, NULL, 4, 4, 'assets/img/sumatra.png'),
(3, 2, 'BK003', 'Laskar Pelangi', 'Andrea Hirata', NULL, NULL, 8, 8, 'assets/img/pelangi.png'),
(4, 6, 'BK004', 'Ensiklopedia Sains', 'Tim Penulis', NULL, NULL, 3, 3, 'assets/img/ensiklopedia.png'),
(5, 7, 'BK005', 'Sultan Hasanudin', 'Biografi Nasional', NULL, NULL, 2, 2, 'assets/img/hasanudin.png'),
(6, 5, 'BK006', 'Untuk Negeriku', 'Tim Penulis', NULL, NULL, 3, 3, 'assets/img/negeriku.png'),
(7, 5, 'BK007', 'Sejarah Indonesia Modern', 'M.C. Ricklefs', NULL, NULL, 4, 4, 'assets/img/sejarah.png'),
(8, 2, 'BK008', 'Perahu Kertas', 'Dee Lestari', NULL, NULL, 5, 5, 'assets/img/perahu.png'),
(9, 6, 'BK009', 'Anatomi dan Fisiologi Tumbuhan', 'Tim Penulis', NULL, NULL, 2, 2, 'assets/img/anatomi.png'),
(10, 9, 'BK010', 'Seni Menikmati Kesendirian', 'Cahyo Dewi', NULL, NULL, 2, 2, 'assets/img/seni.png')
ON DUPLICATE KEY UPDATE id_kategori=VALUES(id_kategori), judul=VALUES(judul), penulis=VALUES(penulis), stok_total=VALUES(stok_total), stok_tersedia=VALUES(stok_tersedia), cover=VALUES(cover);
