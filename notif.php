<?php
// Endpoint JSON untuk lonceng notifikasi (dipanggil app.js setiap beberapa detik).
require_once __DIR__ . '/includes/functions.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if (!user()) {
    http_response_code(401);
    echo json_encode(['error' => 'Belum masuk']);
    exit;
}

$pdo = db();
$uid = (int)user()['id'];
$aksi = $_GET['aksi'] ?? $_POST['aksi'] ?? 'cek';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) {
        http_response_code(419);
        echo json_encode(['error' => 'Sesi tidak valid']);
        exit;
    }
    if ($aksi === 'baca_semua') {
        $pdo->prepare('UPDATE notifikasi SET dibaca=1 WHERE user_id=? AND dibaca=0')->execute([$uid]);
    } elseif ($aksi === 'baca') {
        $pdo->prepare('UPDATE notifikasi SET dibaca=1 WHERE user_id=? AND id=?')->execute([$uid, (int)($_POST['id'] ?? 0)]);
    }
}

$belum = $pdo->prepare('SELECT COUNT(*) FROM notifikasi WHERE user_id=? AND dibaca=0');
$belum->execute([$uid]);

$daftar = $pdo->prepare('SELECT id, tipe, judul, pesan, tautan, dibaca, created_at FROM notifikasi WHERE user_id=? ORDER BY id DESC LIMIT 12');
$daftar->execute([$uid]);

$items = [];
foreach ($daftar->fetchAll() as $r) {
    $selisih = max(0, time() - strtotime($r['created_at']));
    if ($selisih < 60) $waktu = 'baru saja';
    elseif ($selisih < 3600) $waktu = floor($selisih / 60) . ' menit lalu';
    elseif ($selisih < 86400) $waktu = floor($selisih / 3600) . ' jam lalu';
    else $waktu = tgl($r['created_at']);
    $items[] = [
        'id' => (int)$r['id'],
        'tipe' => $r['tipe'],
        'judul' => $r['judul'],
        'pesan' => $r['pesan'],
        'tautan' => $r['tautan'],
        'dibaca' => (bool)$r['dibaca'],
        'waktu' => $waktu,
    ];
}

// Hitungan lencana untuk menu sidebar
$lencana = [];
if (is_atasan()) {
    // jumlah pengajuan yang menunggu keputusan + kelompok yang siap diterbitkan invoice-nya
    $lencana['persetujuan'] =
        (int)$pdo->query("SELECT COUNT(*) FROM peminjaman WHERE status='menunggu_atasan'")->fetchColumn()
        + (int)$pdo->query("SELECT COUNT(DISTINCT COALESCE(kode_pinjam, CONCAT('r', id))) FROM peminjaman WHERE status='disetujui' AND invoice_id IS NULL")->fetchColumn();
}
if (is_admin()) {
    $lencana['pengajuan'] = (int)$pdo->query("SELECT COUNT(*) FROM peminjaman WHERE status='menunggu'")->fetchColumn();
    $lencana['pengembalian'] = (int)$pdo->query("SELECT COUNT(*) FROM peminjaman WHERE status='diajukan_kembali'")->fetchColumn();
}

echo json_encode([
    'belum' => (int)$belum->fetchColumn(),
    'items' => $items,
    'lencana' => $lencana,
], JSON_UNESCAPED_UNICODE);
