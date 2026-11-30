<?php
$page = 'database';
$title = 'Database';
require_once __DIR__ . '/includes/functions.php';
require_admin();

$pdo = db();
$tables = ['users', 'alat', 'invoice', 'peminjaman'];
const STATUS_PINJAM = "'dipinjam','diajukan_kembali','dikembalikan'"; // pengajuan yang benar-benar dipinjam

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $aksi = $_POST['aksi'] ?? '';

    // ===== Backup: unduh dump SQL =====
    if ($aksi === 'backup') {
        $out = "-- Backup " . DB_NAME . " (" . date('Y-m-d H:i:s') . ")\nSET FOREIGN_KEY_CHECKS=0;\n\n";
        foreach (array_reverse($tables) as $t) $out .= "DROP TABLE IF EXISTS `$t`;\n";
        $out .= "\n";
        foreach ($tables as $t) {
            $create = $pdo->query("SHOW CREATE TABLE `$t`")->fetch(PDO::FETCH_NUM)[1];
            $out .= $create . ";\n\n";
            foreach ($pdo->query("SELECT * FROM `$t`") as $row) {
                $vals = array_map(fn($v) => $v === null ? 'NULL' : $pdo->quote((string)$v), array_values($row));
                $cols = '`' . implode('`,`', array_keys($row)) . '`';
                $out .= "INSERT INTO `$t` ($cols) VALUES (" . implode(',', $vals) . ");\n";
            }
            $out .= "\n";
        }
        $out .= "SET FOREIGN_KEY_CHECKS=1;\n";
        header('Content-Type: application/sql; charset=utf-8');
        header('Content-Disposition: attachment; filename="backup_alkes_' . date('Ymd_His') . '.sql"');
        echo $out;
        exit;
    }

    // ===== Hapus pengguna peminjam =====
    if ($aksi === 'hapus_user') {
        $id = (int)($_POST['id'] ?? 0);
        $st = $pdo->prepare('SELECT role, foto FROM users WHERE id=?');
        $st->execute([$id]);
        $u = $st->fetch();

        if (!$u) {
            flash('danger', 'Pengguna tidak ditemukan.');
        } elseif ($u['role'] === 'admin' || $id === user()['id']) {
            flash('danger', 'Akun admin tidak dapat dihapus.');
        } else {
            $aktif = $pdo->prepare("SELECT COUNT(*) FROM peminjaman WHERE user_id=? AND status IN ('disetujui','dipinjam','diajukan_kembali')");
            $aktif->execute([$id]);
            if ($aktif->fetchColumn() > 0) {
                flash('danger', 'Pengguna masih memiliki alat yang belum dikembalikan.');
            } else {
                $pdo->prepare('DELETE FROM users WHERE id=?')->execute([$id]);
                hapus_file($u['foto']);
                flash('success', 'Pengguna dihapus beserta riwayat peminjamannya.');
            }
        }
        redirect('database.php');
    }
    redirect('database.php');
}

// ===== Halaman detail satu peminjam =====
$detailId = (int)($_GET['user'] ?? 0);
if ($detailId > 0) {
    $st = $pdo->prepare("SELECT * FROM users WHERE id=? AND role='peminjam'");
    $st->execute([$detailId]);
    $peminjam = $st->fetch();
    if (!$peminjam) {
        flash('danger', 'Peminjam tidak ditemukan.');
        redirect('database.php');
    }

    $st = $pdo->prepare(
        'SELECT p.*, a.nama AS alat, a.kode FROM peminjaman p JOIN alat a ON a.id=p.alat_id
         WHERE p.user_id=? ORDER BY p.created_at DESC'
    );
    $st->execute([$detailId]);
    $riwayat = $st->fetchAll();

    $sum = ['kali' => 0, 'unit' => 0, 'aktif' => 0, 'telat_kali' => 0, 'telat_hari' => 0];
    foreach ($riwayat as $r) {
        if (!in_array($r['status'], ['dipinjam', 'diajukan_kembali', 'dikembalikan'], true)) continue;
        $sum['kali']++;
        $sum['unit'] += (int)$r['jumlah'];
        if ($r['status'] !== 'dikembalikan') $sum['aktif']++;
        $h = hari_telat($r);
        if ($h > 0) { $sum['telat_kali']++; $sum['telat_hari'] += $h; }
    }
    $title = $peminjam['nama'];
    require __DIR__ . '/includes/header.php';
    ?>
    <a href="database.php" class="btn btn-sm btn-outline-secondary mb-3"><i class="bi bi-arrow-left me-1"></i>Kembali ke daftar</a>

    <div class="card mb-3">
      <div class="card-body d-flex flex-wrap align-items-center gap-3">
        <?= avatar($peminjam['foto'], $peminjam['nama'], 64, true) ?>
        <div>
          <h5 class="mb-0"><?= e($peminjam['nama']) ?></h5>
          <div class="text-muted small"><?= e($peminjam['email']) ?><?= $peminjam['telepon'] ? ' · ' . e($peminjam['telepon']) : '' ?></div>
          <div class="text-muted small"><?= e($peminjam['instansi'] ?: 'Instansi tidak diisi') ?> · terdaftar <?= e(tgl($peminjam['created_at'])) ?></div>
        </div>
      </div>
    </div>

    <div class="row g-3 mb-3">
      <?php foreach ([
          ['Kali meminjam', $sum['kali'], 'bi-journal-check', '#0f766e'],
          ['Total unit dipinjam', $sum['unit'], 'bi-box-seam', '#2563eb'],
          ['Sedang dipinjam', $sum['aktif'], 'bi-box-arrow-up-right', '#7c3aed'],
          ['Kali terlambat', $sum['telat_kali'], 'bi-exclamation-triangle', '#d97706'],
          ['Total hari terlambat', $sum['telat_hari'], 'bi-calendar-x', '#dc2626'],
      ] as [$label, $val, $icon, $color]): ?>
        <div class="col-6 col-lg">
          <div class="card stat-card h-100">
            <div class="card-body d-flex align-items-center gap-3">
              <div class="icon" style="background:<?= $color ?>1a;color:<?= $color ?>"><i class="bi <?= $icon ?>"></i></div>
              <div>
                <div class="fs-3 fw-bold lh-1"><?= $val ?></div>
                <div class="small text-muted"><?= e($label) ?></div>
              </div>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
    <p class="small text-muted">"Kali meminjam" hanya menghitung pengajuan yang disetujui (pengajuan menunggu atau ditolak tidak dihitung).</p>

    <div class="card">
      <div class="card-header">Riwayat Peminjaman</div>
      <div class="table-responsive">
        <table class="table table-hover mb-0">
          <thead class="table-light">
            <tr><th>Alat</th><th>Jml</th><th>Pinjam</th><th>Kembali (rencana)</th><th>Kembali (aktual)</th><th>Keterlambatan</th><th>Status</th></tr>
          </thead>
          <tbody>
            <?php foreach ($riwayat as $r):
                $dihitung = in_array($r['status'], ['dipinjam', 'diajukan_kembali', 'dikembalikan'], true);
                $h = $dihitung ? hari_telat($r) : 0; ?>
              <tr>
                <td><?= e($r['alat']) ?><div class="small text-muted"><?= e($r['kode']) ?></div></td>
                <td><?= (int)$r['jumlah'] ?></td>
                <td><?= e(tgl($r['tgl_pinjam'])) ?></td>
                <td><?= e(tgl($r['tgl_kembali_rencana'])) ?></td>
                <td><?= e(tgl($r['tgl_kembali_aktual'])) ?></td>
                <td>
                  <?php if (!$dihitung): ?><span class="text-muted">-</span>
                  <?php elseif ($h > 0): ?><span class="text-danger fw-semibold"><?= $h ?> hari</span><?= $r['status'] !== 'dikembalikan' ? ' <span class="small text-muted">(berjalan)</span>' : '' ?>
                  <?php else: ?><span class="text-success">Tepat waktu</span><?php endif; ?>
                </td>
                <td><?= status_badge($r['status']) ?></td>
              </tr>
            <?php endforeach; ?>
            <?php if (!$riwayat): ?>
              <tr><td colspan="7" class="text-center text-muted py-4">Peminjam ini belum pernah mengajukan peminjaman.</td></tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
    <?php
    require __DIR__ . '/includes/footer.php';
    exit;
}

// ===== Daftar semua peminjam =====
$S = STATUS_PINJAM;
$peminjamList = $pdo->query(
    "SELECT u.id, u.nama, u.email, u.instansi, u.foto,
            SUM(p.status IN ($S)) AS kali,
            SUM(p.status IN ('dipinjam','diajukan_kembali')) AS aktif,
            SUM(p.status IN ($S) AND DATEDIFF(COALESCE(p.tgl_kembali_aktual, CURDATE()), p.tgl_kembali_rencana) > 0) AS telat_kali,
            SUM(CASE WHEN p.status IN ($S) THEN GREATEST(DATEDIFF(COALESCE(p.tgl_kembali_aktual, CURDATE()), p.tgl_kembali_rencana), 0) ELSE 0 END) AS telat_hari
     FROM users u LEFT JOIN peminjaman p ON p.user_id = u.id
     WHERE u.role = 'peminjam' GROUP BY u.id ORDER BY u.nama"
)->fetchAll();

require __DIR__ . '/includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
  <div>
    <h4 class="mb-0">Database Peminjam</h4>
    <div class="text-muted small">Klik nama peminjam untuk melihat riwayat dan keterlambatannya.</div>
  </div>
  <form method="post">
    <?= csrf_field() ?>
    <input type="hidden" name="aksi" value="backup">
    <button class="btn btn-brand btn-sm"><i class="bi bi-download me-1"></i>Backup Database (.sql)</button>
  </form>
</div>

<div class="card">
  <div class="table-responsive">
    <table class="table table-hover mb-0">
      <thead class="table-light">
        <tr><th>Nama</th><th>Instansi</th><th class="text-center">Kali Meminjam</th><th class="text-center">Sedang Dipinjam</th><th class="text-center">Kali Terlambat</th><th class="text-center">Total Hari Terlambat</th><th class="text-end">Aksi</th></tr>
      </thead>
      <tbody>
        <?php foreach ($peminjamList as $r):
            $telatKali = (int)$r['telat_kali']; ?>
          <tr>
            <td>
              <a href="database.php?user=<?= (int)$r['id'] ?>" class="d-flex align-items-center gap-2 text-decoration-none">
                <?= avatar($r['foto'], $r['nama'], 36, true) ?>
                <span>
                  <span class="d-block fw-semibold"><?= e($r['nama']) ?></span>
                  <span class="d-block small text-muted"><?= e($r['email']) ?></span>
                </span>
              </a>
            </td>
            <td><?= e($r['instansi'] ?: '-') ?></td>
            <td class="text-center"><?= (int)$r['kali'] ?></td>
            <td class="text-center"><?= (int)$r['aktif'] ?></td>
            <td class="text-center"><?= $telatKali > 0 ? '<span class="badge bg-warning text-dark">' . $telatKali . '</span>' : '0' ?></td>
            <td class="text-center"><?= (int)$r['telat_hari'] > 0 ? '<span class="text-danger fw-semibold">' . (int)$r['telat_hari'] . '</span>' : '0' ?></td>
            <td class="text-end text-nowrap">
              <a href="database.php?user=<?= (int)$r['id'] ?>" class="btn btn-sm btn-outline-primary"><i class="bi bi-eye"></i></a>
              <form method="post" class="d-inline" data-konfirmasi="Pengguna dan seluruh riwayat peminjamannya akan dihapus permanen." data-judul="Hapus pengguna ini?" data-tombol="Ya, hapus" data-bahaya>
                <?= csrf_field() ?>
                <input type="hidden" name="aksi" value="hapus_user">
                <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                <button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$peminjamList): ?>
          <tr><td colspan="7" class="text-center text-muted py-4">Belum ada peminjam yang terdaftar.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
