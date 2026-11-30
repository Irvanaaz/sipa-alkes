-- Database Peminjaman Alat Kesehatan
-- Cara pakai: buka phpMyAdmin (http://localhost/phpmyadmin) > tab "Import" > pilih file ini > Go

CREATE DATABASE IF NOT EXISTS alkes_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE alkes_db;

DROP TABLE IF EXISTS notifikasi;
DROP TABLE IF EXISTS invoice;
DROP TABLE IF EXISTS keranjang;
DROP TABLE IF EXISTS peminjaman;
DROP TABLE IF EXISTS alat;
DROP TABLE IF EXISTS users;

CREATE TABLE users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nama VARCHAR(100) NOT NULL,
  email VARCHAR(150) NOT NULL UNIQUE,
  password VARCHAR(255) NOT NULL,
  role ENUM('admin','atasan','peminjam') NOT NULL DEFAULT 'peminjam',
  telepon VARCHAR(20) DEFAULT NULL,
  instansi VARCHAR(150) DEFAULT NULL,
  foto VARCHAR(255) DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE alat (
  id INT AUTO_INCREMENT PRIMARY KEY,
  kode VARCHAR(30) NOT NULL UNIQUE,
  nama VARCHAR(150) NOT NULL,
  kategori VARCHAR(80) NOT NULL,
  stok_total INT NOT NULL DEFAULT 0,
  stok_tersedia INT NOT NULL DEFAULT 0,
  kondisi ENUM('baik','perlu perawatan','rusak') NOT NULL DEFAULT 'baik',
  keterangan TEXT DEFAULT NULL,
  gambar VARCHAR(255) DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE peminjaman (
  id INT AUTO_INCREMENT PRIMARY KEY,
  kode_pinjam VARCHAR(24) DEFAULT NULL,
  invoice_id INT DEFAULT NULL,
  user_id INT NOT NULL,
  alat_id INT NOT NULL,
  jumlah INT NOT NULL,
  tgl_pinjam DATE NOT NULL,
  tgl_kembali_rencana DATE NOT NULL,
  tgl_kembali_aktual DATE DEFAULT NULL,
  keperluan VARCHAR(255) NOT NULL,
  status ENUM('menunggu','menunggu_atasan','disetujui','dipinjam','ditolak','diajukan_kembali','dikembalikan') NOT NULL DEFAULT 'menunggu',
  kondisi_kembali ENUM('baik','rusak') DEFAULT NULL,
  catatan_admin VARCHAR(255) DEFAULT NULL,
  catatan_atasan VARCHAR(255) DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (alat_id) REFERENCES alat(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE invoice (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nomor VARCHAR(24) NOT NULL UNIQUE,
  kode_pinjam VARCHAR(24) DEFAULT NULL,
  user_id INT NOT NULL,
  diterbitkan_oleh INT DEFAULT NULL,
  tgl_terbit DATE NOT NULL,
  catatan VARCHAR(255) DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY idx_invoice_user (user_id),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (diterbitkan_oleh) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE keranjang (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  alat_id INT NOT NULL,
  jumlah INT NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_keranjang (user_id, alat_id),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (alat_id) REFERENCES alat(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE notifikasi (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  tipe VARCHAR(30) NOT NULL,
  judul VARCHAR(120) NOT NULL,
  pesan VARCHAR(255) NOT NULL,
  tautan VARCHAR(120) DEFAULT NULL,
  dibaca TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY idx_notif_user (user_id, dibaca, id),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Akun admin (password awal: Admin12345 -> segera ganti lewat Profil > Pengaturan)
INSERT INTO users (nama, email, password, role) VALUES
('Administrator', 'irvanaziz898@gmail.com', '$2y$10$.IKlwUatInPDbbEzNO/wOu4lE.XHPRLLbbSiM7GfczQlOfgut298O', 'admin');

-- Akun atasan (password awal: Atasan12345 -> segera ganti lewat Profil > Pengaturan)
INSERT INTO users (nama, email, password, role) VALUES
('Atasan', 'atasan@alkes.local', '$2y$10$.CK9PBU25mwS8lMF9kknXeKQ/n.mk4gNA9ANViqXfuwxpZy3.xEfK', 'atasan');

-- Data contoh alat kesehatan
-- Kategori ada 7 (tetap) dan kode dibuat otomatis oleh aplikasi: DGN, TRP, BDH, STR, LAB, MON, UMM
INSERT INTO alat (kode, nama, kategori, stok_total, stok_tersedia, kondisi, keterangan) VALUES
('DGN-001', 'Tensimeter Digital', 'Alat Kesehatan Diagnostik', 10, 10, 'baik', 'Pengukur tekanan darah digital'),
('DGN-002', 'Stetoskop', 'Alat Kesehatan Diagnostik', 15, 15, 'baik', 'Stetoskop dewasa'),
('DGN-003', 'Termometer Infrared', 'Alat Kesehatan Diagnostik', 12, 12, 'baik', 'Termometer non-kontak'),
('UMM-001', 'Kursi Roda', 'Alat Kesehatan Umum', 6, 6, 'baik', 'Kursi roda lipat standar'),
('UMM-002', 'Tongkat Penyangga', 'Alat Kesehatan Umum', 8, 8, 'baik', 'Tongkat aluminium adjustable'),
('TRP-001', 'Nebulizer', 'Alat Kesehatan Terapi & Perawatan', 5, 5, 'baik', 'Alat terapi uap pernapasan'),
('MON-001', 'Oksimeter Jari', 'Alat Monitoring Pasien', 10, 10, 'baik', 'Pengukur saturasi oksigen'),
('TRP-002', 'Tabung Oksigen Portabel', 'Alat Kesehatan Terapi & Perawatan', 4, 4, 'perlu perawatan', 'Perlu pengecekan tekanan berkala');
