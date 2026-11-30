<?php
// Konfigurasi aplikasi Peminjaman Alat Kesehatan (XAMPP default)
const DB_HOST = 'localhost';
const DB_NAME = 'alkes_db';
const DB_USER = 'root';
const DB_PASS = '';          // XAMPP default: kosong
const APP_NAME = 'SIPA Alkes';
const ADMIN_EMAIL = 'irvanaziz898@gmail.com'; // akun khusus admin
// Akun atasan awal (dibuat otomatis jika belum ada atasan). Ganti password setelah login pertama.
const ATASAN_EMAIL = 'atasan@alkes.local';
const ATASAN_NAMA = 'Atasan';
const ATASAN_PASS_AWAL = 'Atasan12345';

// 7 kategori alat (tetap) => awalan kode otomatis, mis. DGN-001, UMM-002
const KATEGORI_ALAT = [
    'Alat Kesehatan Diagnostik'         => 'DGN',
    'Alat Kesehatan Terapi & Perawatan' => 'TRP',
    'Alat Bedah'                        => 'BDH',
    'Alat Sterilisasi & Kebersihan'     => 'STR',
    'Alat Kesehatan Laboratorium'       => 'LAB',
    'Alat Monitoring Pasien'            => 'MON',
    'Alat Kesehatan Umum'               => 'UMM',
];
// Pemetaan kategori versi lama -> kategori baru (dipakai saat migrasi otomatis)
const KATEGORI_LAMA = [
    'Diagnostik' => 'Alat Kesehatan Diagnostik',
    'Terapi'     => 'Alat Kesehatan Terapi & Perawatan',
    'Mobilitas'  => 'Alat Kesehatan Umum',
];

date_default_timezone_set('Asia/Jakarta');

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
    session_start();
}

function db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        try {
            $pdo = new PDO(
                'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
                DB_USER, DB_PASS,
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                ]
            );
        } catch (PDOException $e) {
            die('Koneksi database gagal. Pastikan MySQL di XAMPP menyala dan database.sql sudah diimport.');
        }
        if (empty($_SESSION['schema_v5'])) {
            ensure_schema($pdo);
            $_SESSION['schema_v5'] = true;
        }
    }
    return $pdo;
}

/** Koneksi untuk halaman publik: bila MySQL belum menyala, halaman tetap tampil (tanpa data stok). */
function db_opsional(): ?PDO {
    try {
        return new PDO(
            'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
            DB_USER, DB_PASS,
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
        );
    } catch (PDOException $e) {
        return null;
    }
}

// Menambah kolom baru (foto profil & gambar alat) jika database lama belum punya.
function ensure_schema(PDO $pdo): void {
    $kolom = [
        ['users', 'foto', 'VARCHAR(255) DEFAULT NULL AFTER instansi'],
        ['alat', 'gambar', 'VARCHAR(255) DEFAULT NULL AFTER keterangan'],
        ['peminjaman', 'kode_pinjam', 'VARCHAR(24) DEFAULT NULL AFTER id'],
        ['peminjaman', 'invoice_id', 'INT DEFAULT NULL AFTER kode_pinjam'],
        ['peminjaman', 'catatan_atasan', 'VARCHAR(255) DEFAULT NULL AFTER catatan_admin'],
    ];
    try {
        $cek = $pdo->prepare(
            'SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?'
        );
        foreach ($kolom as [$tabel, $nama, $def]) {
            $cek->execute([$tabel, $nama]);
            if (!$cek->fetchColumn()) {
                $pdo->exec("ALTER TABLE `$tabel` ADD COLUMN `$nama` $def");
            }
        }
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS keranjang (
                id INT AUTO_INCREMENT PRIMARY KEY,
                user_id INT NOT NULL,
                alat_id INT NOT NULL,
                jumlah INT NOT NULL DEFAULT 1,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uq_keranjang (user_id, alat_id),
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
                FOREIGN KEY (alat_id) REFERENCES alat(id) ON DELETE CASCADE
            ) ENGINE=InnoDB'
        );
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS notifikasi (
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
            ) ENGINE=InnoDB'
        );
        migrasi_kategori($pdo);
        migrasi_atasan($pdo);
    } catch (PDOException $e) {
        die('Gagal memperbarui struktur database. Import ulang database.sql lewat phpMyAdmin.');
    }
}

/**
 * Kode berikutnya untuk sebuah kategori, mis. 'DGN-003'.
 * Dihitung dari nomor terbesar yang sudah ada pada awalan yang sama.
 */
function kode_berikutnya(PDO $pdo, string $kategori): string {
    $prefix = KATEGORI_ALAT[$kategori];
    $st = $pdo->prepare('SELECT COALESCE(MAX(CAST(SUBSTRING(kode, 5) AS UNSIGNED)), 0) FROM alat WHERE kode REGEXP ?');
    $st->execute(['^' . $prefix . '-[0-9]+$']);
    return sprintf('%s-%03d', $prefix, (int)$st->fetchColumn() + 1);
}

/**
 * Menyesuaikan data lama: kategori dipetakan ke 7 kategori baru dan kode
 * diganti ke format awalan-kategori. Data yang sudah sesuai tidak diubah.
 */
function migrasi_kategori(PDO $pdo): void {
    $upd = $pdo->prepare('UPDATE alat SET kategori=?, kode=? WHERE id=?');
    foreach ($pdo->query('SELECT id, kategori, kode FROM alat ORDER BY id')->fetchAll() as $r) {
        $kat = $r['kategori'];
        if (!isset(KATEGORI_ALAT[$kat])) {
            $kat = KATEGORI_LAMA[$kat] ?? 'Alat Kesehatan Umum';
        }
        $kode = $r['kode'];
        if (!preg_match('/^' . KATEGORI_ALAT[$kat] . '-\d{3,}$/', $kode)) {
            $kode = kode_berikutnya($pdo, $kat);
        }
        if ($kat !== $r['kategori'] || $kode !== $r['kode']) {
            $upd->execute([$kat, $kode, $r['id']]);
        }
    }
}

/**
 * Fitur atasan + invoice: menambah peran 'atasan', status baru ('menunggu_atasan', 'disetujui'),
 * tabel invoice, dan satu akun atasan awal bila belum ada. Aman dijalankan berulang.
 */
function migrasi_atasan(PDO $pdo): void {
    $tipe = $pdo->prepare(
        'SELECT COLUMN_TYPE FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?'
    );
    $tipe->execute(['users', 'role']);
    if (strpos((string)$tipe->fetchColumn(), 'atasan') === false) {
        $pdo->exec("ALTER TABLE users MODIFY role ENUM('admin','atasan','peminjam') NOT NULL DEFAULT 'peminjam'");
    }
    $tipe->execute(['peminjaman', 'status']);
    if (strpos((string)$tipe->fetchColumn(), 'menunggu_atasan') === false) {
        $pdo->exec(
            "ALTER TABLE peminjaman MODIFY status
             ENUM('menunggu','menunggu_atasan','disetujui','dipinjam','ditolak','diajukan_kembali','dikembalikan')
             NOT NULL DEFAULT 'menunggu'"
        );
    }
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS invoice (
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
        ) ENGINE=InnoDB'
    );
    if ((int)$pdo->query("SELECT COUNT(*) FROM users WHERE role='atasan'")->fetchColumn() === 0) {
        $pdo->prepare("INSERT IGNORE INTO users (nama, email, password, role) VALUES (?,?,?,'atasan')")
            ->execute([ATASAN_NAMA, ATASAN_EMAIL, password_hash(ATASAN_PASS_AWAL, PASSWORD_BCRYPT)]);
    }
}
