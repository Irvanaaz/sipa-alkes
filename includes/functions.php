<?php
require_once __DIR__ . '/../config.php';

// Cadangan jika ekstensi mbstring belum aktif di PHP (mis. saat `php -S` tanpa php.ini)
if (!function_exists('mb_substr')) {
    function mb_substr(string $s, int $start, ?int $length = null, ?string $encoding = null): string {
        $chars = preg_split('//u', $s, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        return implode('', array_slice($chars, $start, $length));
    }
}

function e($v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

const UPLOAD_PATH_RE = '#^uploads/(alat|foto)/[a-z0-9_]+\.(jpg|png|webp)$#';
const UPLOAD_MAX_BYTES = 2 * 1024 * 1024; // 2 MB

/**
 * Simpan gambar upload dengan aman.
 * @return array [path relatif|null, pesan error|null]. Tanpa file => [null, null].
 */
function upload_gambar(string $field, string $subdir, string $prefix): array {
    $f = $_FILES[$field] ?? null;
    if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return [null, null];

    if (in_array($f['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || $f['size'] > UPLOAD_MAX_BYTES) {
        return [null, 'Ukuran gambar terlalu besar (maksimal 2 MB).'];
    }
    if ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
        return [null, 'Upload gambar gagal. Coba lagi.'];
    }

    $info = @getimagesize($f['tmp_name']);
    $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$info['mime'] ?? ''] ?? null;
    if (!$info || !$ext) return [null, 'File harus berupa gambar JPG, PNG, atau WEBP.'];
    if ($info[0] * $info[1] > 40_000_000) return [null, 'Dimensi gambar terlalu besar.'];

    $dir = __DIR__ . '/../uploads/' . $subdir;
    if (!is_dir($dir) && !mkdir($dir, 0755, true)) return [null, 'Folder uploads tidak dapat dibuat.'];

    $nama = $prefix . bin2hex(random_bytes(8)) . '.' . $ext;
    if (!move_uploaded_file($f['tmp_name'], $dir . '/' . $nama)) {
        return [null, 'Gagal menyimpan gambar. Periksa izin folder uploads.'];
    }
    return ['uploads/' . $subdir . '/' . $nama, null];
}

function hapus_file(?string $path): void {
    if ($path && preg_match(UPLOAD_PATH_RE, $path)) {
        $full = __DIR__ . '/../' . $path;
        if (is_file($full)) @unlink($full);
    }
}

function avatar(?string $foto, string $nama, int $size = 34, bool $brand = false): string {
    $ukuran = "width:{$size}px;height:{$size}px;";
    $kelas = $brand ? ' avatar-brand' : '';
    if ($foto && preg_match(UPLOAD_PATH_RE, $foto)) {
        return '<img src="' . e($foto) . '" alt="" class="avatar-img' . $kelas . '" style="' . $ukuran . '">';
    }
    return '<span class="avatar' . $kelas . '" style="' . $ukuran . 'font-size:' . round($size * 0.42) . 'px">'
        . e(strtoupper(mb_substr($nama, 0, 1))) . '</span>';
}

function pw_field(string $name, string $extra = ''): string {
    return '<div class="input-group"><input type="password" name="' . e($name) . '" class="form-control" ' . $extra . '>'
        . '<button type="button" class="btn btn-outline-secondary pw-toggle" tabindex="-1" aria-label="Lihat password">'
        . '<i class="bi bi-eye"></i></button></div>';
}

function redirect(string $url): never {
    header('Location: ' . $url);
    exit;
}

function csrf_token(): string {
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string {
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function csrf_check(): void {
    if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) {
        http_response_code(419);
        die('Sesi tidak valid. Muat ulang halaman lalu coba lagi.');
    }
}

function flash(?string $type = null, ?string $msg = null): ?array {
    if ($type !== null) {
        $_SESSION['flash'] = ['type' => $type, 'msg' => $msg];
        return null;
    }
    $f = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $f;
}

function user(): ?array {
    return $_SESSION['user'] ?? null;
}

function is_admin(): bool {
    return (user()['role'] ?? '') === 'admin';
}

function is_atasan(): bool {
    return (user()['role'] ?? '') === 'atasan';
}

function is_peminjam(): bool {
    return (user()['role'] ?? '') === 'peminjam';
}

// Halaman yang boleh dibuka atasan. Halaman lain (stok, keranjang, dst.) dialihkan ke Persetujuan.
const ATASAN_HALAMAN = ['dashboard.php', 'persetujuan.php', 'invoice.php', 'profile.php', 'settings.php'];

function require_login(): void {
    if (!user()) redirect('login.php');
    if (is_atasan() && !in_array(basename($_SERVER['SCRIPT_NAME'] ?? ''), ATASAN_HALAMAN, true)) {
        redirect('persetujuan.php');
    }
}

function require_atasan(): void {
    require_login();
    if (!is_atasan()) {
        flash('danger', 'Halaman ini hanya untuk atasan.');
        redirect('dashboard.php');
    }
}

function peran_label(?string $role = null): string {
    return ['admin' => 'Admin', 'atasan' => 'Atasan', 'peminjam' => 'Peminjam'][$role ?? (user()['role'] ?? '')] ?? '-';
}

function require_admin(): void {
    require_login();
    if (!is_admin()) {
        flash('danger', 'Halaman ini hanya untuk admin.');
        redirect('dashboard.php');
    }
}

function tgl(?string $d): string {
    if (!$d) return '-';
    $bulan = ['', 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    $t = strtotime($d);
    return date('d', $t) . ' ' . $bulan[(int)date('n', $t)] . ' ' . date('Y', $t);
}

/** Daftar status peminjaman beserta labelnya (urutan = urutan alur). */
function status_label_map(): array {
    return [
        'menunggu' => 'Menunggu Admin',
        'menunggu_atasan' => 'Menunggu Atasan',
        'disetujui' => 'Disetujui, Menunggu Invoice',
        'dipinjam' => 'Dipinjam',
        'diajukan_kembali' => 'Pengembalian Diajukan',
        'dikembalikan' => 'Dikembalikan',
        'ditolak' => 'Ditolak',
    ];
}

function status_badge(string $s): string {
    $cls = [
        'menunggu' => 'warning text-dark',
        'menunggu_atasan' => 'warning-subtle text-warning-emphasis',
        'disetujui' => 'primary-subtle text-primary-emphasis',
        'dipinjam' => 'primary',
        'ditolak' => 'danger',
        'diajukan_kembali' => 'info text-dark',
        'dikembalikan' => 'success',
    ][$s] ?? 'secondary';
    return '<span class="badge bg-' . $cls . '">' . e(status_label_map()[$s] ?? $s) . '</span>';
}

function hari_telat(array $row): int {
    $akhir = $row['tgl_kembali_aktual'] ?: date('Y-m-d');
    $selisih = (strtotime($akhir) - strtotime($row['tgl_kembali_rencana'])) / 86400;
    return max(0, (int)floor($selisih));
}

/** Kirim notifikasi ke satu pengguna. */
function notif_kirim(PDO $pdo, int $userId, string $tipe, string $judul, string $pesan, ?string $tautan = null): void {
    $pdo->prepare('INSERT INTO notifikasi (user_id, tipe, judul, pesan, tautan) VALUES (?,?,?,?,?)')
        ->execute([$userId, $tipe, mb_substr($judul, 0, 120), mb_substr($pesan, 0, 255), $tautan]);
}

/** Kirim notifikasi ke semua pengguna dengan peran tertentu ('admin' atau 'atasan'). */
function notif_role(PDO $pdo, string $role, string $tipe, string $judul, string $pesan, ?string $tautan = null): void {
    $st = $pdo->prepare('SELECT id FROM users WHERE role=?');
    $st->execute([$role]);
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $id) {
        notif_kirim($pdo, (int)$id, $tipe, $judul, $pesan, $tautan);
    }
}

/** Kirim notifikasi ke semua admin. */
function notif_admin(PDO $pdo, string $tipe, string $judul, string $pesan, ?string $tautan = null): void {
    notif_role($pdo, 'admin', $tipe, $judul, $pesan, $tautan);
}

/** Nomor invoice berikutnya, mis. INV-2611-0001 (urut per bulan). Panggil di dalam transaksi. */
function nomor_invoice(PDO $pdo): string {
    $pref = 'INV-' . date('ym') . '-';
    $st = $pdo->prepare('SELECT COALESCE(MAX(CAST(SUBSTRING(nomor, 10) AS UNSIGNED)), 0) FROM invoice WHERE nomor LIKE ?');
    $st->execute([$pref . '%']);
    return sprintf('%s%04d', $pref, (int)$st->fetchColumn() + 1);
}

/** Jumlah jenis alat di keranjang peminjam (untuk lencana ikon keranjang). */
function keranjang_jumlah(PDO $pdo, int $userId): int {
    $s = $pdo->prepare('SELECT COUNT(*) FROM keranjang WHERE user_id=?');
    $s->execute([$userId]);
    return (int)$s->fetchColumn();
}
