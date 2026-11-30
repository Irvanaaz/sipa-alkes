<?php
$page = 'laporan';
$title = 'Laporan';
require_once __DIR__ . '/includes/functions.php';
require_admin();

$pdo = db();
$valid = array_keys(status_label_map());

$dari = $_GET['dari'] ?? date('Y-m-01');
$sampai = $_GET['sampai'] ?? date('Y-m-d');
$status = $_GET['status'] ?? '';
if (!DateTime::createFromFormat('Y-m-d', $dari)) $dari = date('Y-m-01');
if (!DateTime::createFromFormat('Y-m-d', $sampai)) $sampai = date('Y-m-d');

$sql = 'SELECT p.*, u.nama AS peminjam, u.instansi, a.nama AS alat, a.kode FROM peminjaman p
        JOIN users u ON u.id=p.user_id JOIN alat a ON a.id=p.alat_id
        WHERE p.tgl_pinjam BETWEEN ? AND ?';
$params = [$dari, $sampai];
if (in_array($status, $valid, true)) { $sql .= ' AND p.status=?'; $params[] = $status; }
$sql .= ' ORDER BY p.tgl_pinjam DESC, p.id DESC';
$st = $pdo->prepare($sql);
$st->execute($params);
$rows = $st->fetchAll();

// ===== Ekspor CSV =====
if (($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="laporan_peminjaman_' . $dari . '_' . $sampai . '.csv"');
    $f = fopen('php://output', 'w');
    fwrite($f, "\xEF\xBB\xBF"); // BOM agar Excel membaca UTF-8
    fputcsv($f, ['No', 'Peminjam', 'Instansi', 'Kode Alat', 'Alat', 'Jumlah', 'Tgl Pinjam', 'Kembali (Rencana)', 'Kembali (Aktual)', 'Terlambat (hari)', 'Status', 'Kondisi Kembali', 'Keperluan']);
    foreach ($rows as $i => $r) {
        // cegah formula injection di Excel
        $safe = fn($v) => (is_string($v) && $v !== '' && strpbrk($v[0], "=+-@\t\r") !== false) ? "'" . $v : $v;
        fputcsv($f, [
            $i + 1, $safe($r['peminjam']), $safe($r['instansi']), $r['kode'], $safe($r['alat']), $r['jumlah'],
            $r['tgl_pinjam'], $r['tgl_kembali_rencana'], $r['tgl_kembali_aktual'], hari_telat($r),
            $r['status'], $r['kondisi_kembali'], $safe($r['keperluan']),
        ]);
    }
    fclose($f);
    exit;
}

$ringkas = ['total' => count($rows), 'unit' => 0, 'telat' => 0, 'selesai' => 0];
foreach ($rows as $r) {
    $ringkas['unit'] += (int)$r['jumlah'];
    if ($r['status'] === 'dikembalikan') $ringkas['selesai']++;
    if (hari_telat($r) > 0 && in_array($r['status'], ['dipinjam', 'diajukan_kembali', 'dikembalikan'], true)) $ringkas['telat']++;
}

require __DIR__ . '/includes/header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-3 no-print">
  <h4 class="mb-0">Laporan Peminjaman</h4>
  <div class="d-flex gap-2">
    <a class="btn btn-sm btn-outline-success" href="?<?= e(http_build_query(['dari' => $dari, 'sampai' => $sampai, 'status' => $status, 'export' => 'csv'])) ?>"><i class="bi bi-filetype-csv me-1"></i>Ekspor CSV</a>
    <button class="btn btn-sm btn-brand" onclick="window.print()"><i class="bi bi-printer me-1"></i>Cetak</button>
  </div>
</div>

<div class="card mb-3 no-print">
  <div class="card-body">
    <form method="get" class="row g-2 align-items-end">
      <div class="col-6 col-md-3"><label class="form-label small mb-1">Dari tanggal</label><input type="date" name="dari" class="form-control" value="<?= e($dari) ?>"></div>
      <div class="col-6 col-md-3"><label class="form-label small mb-1">Sampai tanggal</label><input type="date" name="sampai" class="form-control" value="<?= e($sampai) ?>"></div>
      <div class="col-md-3">
        <label class="form-label small mb-1">Status</label>
        <select name="status" class="form-select">
          <option value="">Semua</option>
          <?php foreach ($valid as $v): ?><option value="<?= $v ?>" <?= $status === $v ? 'selected' : '' ?>><?= e(status_label_map()[$v]) ?></option><?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-3"><button class="btn btn-brand w-100">Tampilkan</button></div>
    </form>
  </div>
</div>

<div class="card">
  <div class="card-body">
    <div class="text-center mb-3">
      <h5 class="mb-0">LAPORAN PEMINJAMAN ALAT KESEHATAN</h5>
      <div class="text-muted small">Periode <?= e(tgl($dari)) ?> s/d <?= e(tgl($sampai)) ?><?= in_array($status, $valid, true) ? ' · Status: ' . e(status_label_map()[$status]) : '' ?></div>
    </div>
    <div class="row text-center g-2 mb-3">
      <div class="col-3"><div class="fs-4 fw-bold"><?= $ringkas['total'] ?></div><div class="small text-muted">Transaksi</div></div>
      <div class="col-3"><div class="fs-4 fw-bold"><?= $ringkas['unit'] ?></div><div class="small text-muted">Total Unit</div></div>
      <div class="col-3"><div class="fs-4 fw-bold"><?= $ringkas['selesai'] ?></div><div class="small text-muted">Dikembalikan</div></div>
      <div class="col-3"><div class="fs-4 fw-bold"><?= $ringkas['telat'] ?></div><div class="small text-muted">Terlambat</div></div>
    </div>
    <div class="table-responsive">
      <table class="table table-bordered table-sm mb-0">
        <thead class="table-light">
          <tr><th>No</th><th>Peminjam</th><th>Alat</th><th>Jml</th><th>Pinjam</th><th>Kembali (rencana)</th><th>Kembali (aktual)</th><th>Status</th></tr>
        </thead>
        <tbody>
          <?php foreach ($rows as $i => $r): ?>
            <tr>
              <td><?= $i + 1 ?></td>
              <td><?= e($r['peminjam']) ?></td>
              <td><?= e($r['alat']) ?></td>
              <td><?= (int)$r['jumlah'] ?></td>
              <td><?= e(tgl($r['tgl_pinjam'])) ?></td>
              <td><?= e(tgl($r['tgl_kembali_rencana'])) ?></td>
              <td><?= e(tgl($r['tgl_kembali_aktual'])) ?></td>
              <td><?= status_badge($r['status']) ?></td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$rows): ?>
            <tr><td colspan="8" class="text-center text-muted py-4">Tidak ada data pada periode ini.</td></tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
    <div class="small text-muted mt-3">Dicetak pada <?= e(tgl(date('Y-m-d'))) ?> oleh <?= e(user()['nama']) ?></div>
  </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
