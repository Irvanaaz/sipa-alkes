<?php
$page = 'invoice';
$title = 'Invoice';
require_once __DIR__ . '/includes/functions.php';
require_login();

$pdo = db();
$uid = (int)user()['id'];
$id = (int)($_GET['id'] ?? 0);

// Admin dan atasan melihat semua invoice; peminjam hanya miliknya sendiri.
$batasPemilik = is_peminjam() ? ' AND i.user_id = ' . $uid : '';

// ===== Detail satu invoice =====
if ($id > 0) {
    $st = $pdo->prepare(
        "SELECT i.*, u.nama AS peminjam, u.email, u.telepon, u.instansi, t.nama AS penerbit
         FROM invoice i JOIN users u ON u.id=i.user_id LEFT JOIN users t ON t.id=i.diterbitkan_oleh
         WHERE i.id=?" . $batasPemilik
    );
    $st->execute([$id]);
    $inv = $st->fetch();
    if (!$inv) {
        flash('danger', 'Invoice tidak ditemukan.');
        redirect('invoice.php');
    }
    $it = $pdo->prepare(
        'SELECT p.*, a.nama AS alat, a.kode, a.kategori FROM peminjaman p JOIN alat a ON a.id=p.alat_id
         WHERE p.invoice_id=? ORDER BY p.id'
    );
    $it->execute([$id]);
    $item = $it->fetchAll();
    $total = array_sum(array_map(fn($r) => (int)$r['jumlah'], $item));

    $title = 'Invoice ' . $inv['nomor'];
    require __DIR__ . '/includes/header.php';
    ?>
<style>
  .inv-paper { max-width: 860px; margin: 0 auto; background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 2rem 2.25rem; }
  .inv-title { letter-spacing: .08em; font-weight: 700; }
  .inv-meta dt { font-weight: 500; color: #64748b; font-size: .85rem; }
  .inv-meta dd { margin-bottom: .5rem; }
  .inv-sign { display: flex; justify-content: space-between; gap: 2rem; margin-top: 2.5rem; text-align: center; }
  .inv-sign > div { flex: 1; }
  .inv-sign .ttd { height: 70px; }
  @media print {
    body.app { background: #fff !important; }
    .content { margin: 0 !important; padding: 0 !important; }
    .inv-paper { border: 0; padding: 0; max-width: none; }
  }
</style>

<div class="d-flex justify-content-between align-items-center mb-3 no-print">
  <a href="invoice.php" class="btn btn-sm btn-light"><i class="bi bi-arrow-left me-1"></i>Semua invoice</a>
  <button class="btn btn-sm btn-brand" onclick="window.print()"><i class="bi bi-printer me-1"></i>Cetak</button>
</div>

<div class="inv-paper">
  <div class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-4">
    <div>
      <div class="d-flex align-items-center gap-2 mb-1"><i class="bi bi-heart-pulse-fill fs-4" style="color:#0f766e"></i><strong class="fs-5"><?= e(APP_NAME) ?></strong></div>
      <div class="text-muted small">Sistem Peminjaman Alat Kesehatan</div>
    </div>
    <div class="text-end">
      <div class="inv-title fs-4">INVOICE</div>
      <div class="fw-semibold"><?= e($inv['nomor']) ?></div>
    </div>
  </div>

  <div class="row g-4 mb-4">
    <div class="col-sm-6">
      <div class="text-muted small mb-1">Peminjam</div>
      <div class="fw-semibold"><?= e($inv['peminjam']) ?></div>
      <?php if ($inv['instansi']): ?><div><?= e($inv['instansi']) ?></div><?php endif; ?>
      <div class="small text-muted"><?= e($inv['email']) ?><?= $inv['telepon'] ? ' · ' . e($inv['telepon']) : '' ?></div>
    </div>
    <div class="col-sm-6">
      <dl class="inv-meta mb-0">
        <dt>Tanggal terbit</dt><dd><?= e(tgl($inv['tgl_terbit'])) ?></dd>
        <?php if ($inv['kode_pinjam']): ?><dt>Kode pengajuan</dt><dd><?= e($inv['kode_pinjam']) ?></dd><?php endif; ?>
        <?php if ($item): ?>
          <dt>Masa peminjaman</dt><dd><?= e(tgl($item[0]['tgl_pinjam'])) ?> s/d <?= e(tgl($item[0]['tgl_kembali_rencana'])) ?></dd>
        <?php endif; ?>
      </dl>
    </div>
  </div>

  <div class="table-responsive">
    <table class="table table-bordered align-middle mb-3">
      <thead class="table-light">
        <tr><th style="width:48px">No</th><th>Kode</th><th>Nama alat</th><th>Kategori</th><th class="text-center">Jumlah</th></tr>
      </thead>
      <tbody>
        <?php foreach ($item as $n => $r): ?>
          <tr>
            <td><?= $n + 1 ?></td>
            <td><?= e($r['kode']) ?></td>
            <td><?= e($r['alat']) ?></td>
            <td><?= e($r['kategori']) ?></td>
            <td class="text-center"><?= (int)$r['jumlah'] ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
      <tfoot>
        <tr><th colspan="4" class="text-end">Total unit</th><th class="text-center"><?= $total ?></th></tr>
      </tfoot>
    </table>
  </div>

  <?php if ($item && $item[0]['keperluan']): ?>
    <p class="mb-1"><span class="text-muted">Keperluan:</span> <?= e($item[0]['keperluan']) ?></p>
  <?php endif; ?>
  <?php if ($inv['catatan']): ?>
    <p class="mb-1"><span class="text-muted">Catatan atasan:</span> <?= e($inv['catatan']) ?></p>
  <?php endif; ?>
  <p class="small text-muted mt-3 mb-0">
    Dokumen ini adalah bukti peminjaman resmi dan tidak memuat nominal biaya.
    Alat wajib dikembalikan paling lambat pada tanggal rencana pengembalian.
  </p>

  <div class="inv-sign">
    <div><div>Peminjam</div><div class="ttd"></div><div class="fw-semibold"><?= e($inv['peminjam']) ?></div></div>
    <div><div>Atasan</div><div class="ttd"></div><div class="fw-semibold"><?= e($inv['penerbit'] ?? '-') ?></div></div>
  </div>
</div>
    <?php
    require __DIR__ . '/includes/footer.php';
    exit;
}

// ===== Daftar invoice =====
$lihatPeminjam = !is_peminjam();
$daftar = $pdo->query(
    "SELECT i.*, u.nama AS peminjam, t.nama AS penerbit,
            (SELECT COUNT(*) FROM peminjaman p WHERE p.invoice_id=i.id) AS jml_alat
     FROM invoice i JOIN users u ON u.id=i.user_id LEFT JOIN users t ON t.id=i.diterbitkan_oleh
     WHERE 1=1" . $batasPemilik . " ORDER BY i.id DESC"
)->fetchAll();

require __DIR__ . '/includes/header.php';
?>
<div class="page-head mb-3">
  <h4 class="mb-1">Invoice</h4>
  <p class="text-muted mb-0">Bukti peminjaman resmi yang diterbitkan atasan. Tidak memuat nominal biaya.</p>
</div>

<div class="card">
  <div class="table-responsive">
    <table class="table table-hover mb-0 align-middle">
      <thead class="table-light">
        <tr>
          <th>Nomor</th><th>Tanggal terbit</th>
          <?php if ($lihatPeminjam): ?><th>Peminjam</th><?php endif; ?>
          <th>Kode pengajuan</th><th>Jumlah alat</th><th>Diterbitkan oleh</th><th class="text-end">Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($daftar as $i): ?>
          <tr>
            <td class="fw-semibold"><?= e($i['nomor']) ?></td>
            <td><?= e(tgl($i['tgl_terbit'])) ?></td>
            <?php if ($lihatPeminjam): ?><td><?= e($i['peminjam']) ?></td><?php endif; ?>
            <td><?= $i['kode_pinjam'] ? '<span class="kode-chip">' . e($i['kode_pinjam']) . '</span>' : '-' ?></td>
            <td><?= (int)$i['jml_alat'] ?></td>
            <td><?= e($i['penerbit'] ?? '-') ?></td>
            <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="invoice.php?id=<?= (int)$i['id'] ?>"><i class="bi bi-receipt me-1"></i>Lihat</a></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$daftar): ?>
          <tr><td colspan="7" class="text-center text-muted py-4">Belum ada invoice.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
