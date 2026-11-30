<?php
$page = 'pengajuan';
$title = 'Pengajuan';
require_once __DIR__ . '/includes/functions.php';
require_login();

$pdo = db();
$uid = user()['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $aksi = $_POST['aksi'] ?? '';

    // Pengajuan baru kini lewat keranjang (keranjang.php), jadi bisa lebih dari satu alat.
    if ($aksi === 'ajukan') redirect('keranjang.php');

    // ===== Peminjam: batalkan pengajuan yang masih menunggu =====
    if ($aksi === 'batal' && is_peminjam()) {
        $id = (int)($_POST['id'] ?? 0);
        $del = $pdo->prepare("DELETE FROM peminjaman WHERE id=? AND user_id=? AND status IN ('menunggu','menunggu_atasan')");
        $del->execute([$id, $uid]);
        flash($del->rowCount() ? 'success' : 'danger', $del->rowCount() ? 'Pengajuan dibatalkan.' : 'Pengajuan tidak dapat dibatalkan.');
        redirect('pengajuan.php');
    }

    // ===== Admin: verifikasi (teruskan ke atasan) / tolak =====
    if (is_admin() && in_array($aksi, ['setuju', 'tolak'], true)) {
        $id = (int)($_POST['id'] ?? 0);
        $catatan = trim($_POST['catatan'] ?? '');
        try {
            $pdo->beginTransaction();
            $st = $pdo->prepare("SELECT * FROM peminjaman WHERE id=? AND status='menunggu' FOR UPDATE");
            $st->execute([$id]);
            $p = $st->fetch();
            if (!$p) throw new RuntimeException('Pengajuan sudah diproses atau tidak ditemukan.');

            if ($aksi === 'setuju') {
                $sa = $pdo->prepare('SELECT stok_tersedia FROM alat WHERE id=? FOR UPDATE');
                $sa->execute([$p['alat_id']]);
                $sisa = (int)$sa->fetchColumn();
                if ($sisa < (int)$p['jumlah']) {
                    throw new RuntimeException("Stok tidak cukup. Tersedia $sisa unit, diminta {$p['jumlah']} unit.");
                }
                // Stok baru berkurang saat atasan menyetujui (persetujuan.php).
                $pdo->prepare("UPDATE peminjaman SET status='menunggu_atasan', catatan_admin=? WHERE id=?")->execute([$catatan ?: null, $id]);
                $nm = $pdo->prepare('SELECT a.nama, u.nama AS peminjam FROM alat a, users u WHERE a.id=? AND u.id=?');
                $nm->execute([$p['alat_id'], $p['user_id']]);
                $info = $nm->fetch();
                notif_role(
                    $pdo, 'atasan', 'butuh_persetujuan',
                    'Pengajuan menunggu persetujuan Anda',
                    $info['peminjam'] . ': ' . $info['nama'] . ' (' . (int)$p['jumlah'] . ' unit)',
                    'persetujuan.php'
                );
                $msg = 'Pengajuan diverifikasi dan diteruskan ke atasan.';
                $notif = ['setuju', 'Pengajuan diteruskan ke atasan', 'Admin sudah memeriksa pengajuan Anda. Menunggu persetujuan atasan.'];
            } else {
                $pdo->prepare("UPDATE peminjaman SET status='ditolak', catatan_admin=? WHERE id=?")->execute([$catatan ?: null, $id]);
                $msg = 'Pengajuan ditolak.';
                $notif = ['tolak', 'Pengajuan ditolak', $catatan !== '' ? 'Catatan admin: ' . $catatan : 'Silakan hubungi admin untuk keterangan lebih lanjut.'];
            }
            notif_kirim($pdo, (int)$p['user_id'], $notif[0], $notif[1], $notif[2], 'pengajuan.php');
            $pdo->commit();
            flash('success', $msg);
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            flash('danger', $ex instanceof RuntimeException ? $ex->getMessage() : 'Terjadi kesalahan saat memproses pengajuan.');
        }
        redirect('pengajuan.php');
    }
    redirect('pengajuan.php');
}

// ===== Data tampilan =====
$filter = $_GET['status'] ?? '';
$valid = array_keys(status_label_map());

if (is_admin()) {
    $sql = 'SELECT p.*, u.nama AS peminjam, u.instansi, a.nama AS alat, a.kode, i.nomor AS no_invoice FROM peminjaman p
            JOIN users u ON u.id=p.user_id JOIN alat a ON a.id=p.alat_id LEFT JOIN invoice i ON i.id=p.invoice_id';
    $params = [];
    if (in_array($filter, $valid, true)) { $sql .= ' WHERE p.status=?'; $params[] = $filter; }
    $sql .= ' ORDER BY (p.status="menunggu") DESC, p.created_at DESC';
    $st = $pdo->prepare($sql);
    $st->execute($params);
} else {
    $sql = 'SELECT p.*, a.nama AS alat, a.kode, i.nomor AS no_invoice FROM peminjaman p JOIN alat a ON a.id=p.alat_id
            LEFT JOIN invoice i ON i.id=p.invoice_id WHERE p.user_id=?';
    $params = [$uid];
    if (in_array($filter, $valid, true)) { $sql .= ' AND p.status=?'; $params[] = $filter; }
    $sql .= ' ORDER BY p.created_at DESC';
    $st = $pdo->prepare($sql);
    $st->execute($params);
}
$rows = $st->fetchAll();


require __DIR__ . '/includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
  <h4 class="mb-0"><?= is_admin() ? 'Pengajuan Peminjaman' : 'Pengajuan Saya' ?></h4>
  <div class="d-flex gap-2">
    <form method="get">
      <select name="status" class="form-select form-select-sm" onchange="this.form.submit()">
        <option value="">Semua status</option>
        <?php foreach ($valid as $v): ?>
          <option value="<?= $v ?>" <?= $filter === $v ? 'selected' : '' ?>><?= e(status_label_map()[$v]) ?></option>
        <?php endforeach; ?>
      </select>
    </form>
    <?php if (is_peminjam()): ?>
      <a class="btn btn-brand btn-sm" href="keranjang.php"><i class="bi bi-basket3 me-1"></i>Buka keranjang</a>
    <?php endif; ?>
  </div>
</div>

<div class="card">
  <div class="table-responsive">
    <table class="table table-hover mb-0">
      <thead class="table-light">
        <tr>
          <th>#</th>
          <?php if (is_admin()): ?><th>Peminjam</th><?php endif; ?>
          <th>Alat</th><th>Jml</th><th>Pinjam</th><th>Kembali (rencana)</th><th>Keperluan</th><th>Status</th><th class="text-end">Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($rows as $r): ?>
          <tr>
            <td><?= (int)$r['id'] ?></td>
            <?php if (is_admin()): ?>
              <td><?= e($r['peminjam']) ?><?php if ($r['instansi']): ?><div class="small text-muted"><?= e($r['instansi']) ?></div><?php endif; ?></td>
            <?php endif; ?>
            <td><?= e($r['alat']) ?><div class="small text-muted"><span class="kode-chip"><?= e($r['kode']) ?></span></div></td>
            <td><?= (int)$r['jumlah'] ?></td>
            <td><?= e(tgl($r['tgl_pinjam'])) ?></td>
            <td><?= e(tgl($r['tgl_kembali_rencana'])) ?></td>
            <td style="max-width:220px"><?php if (!empty($r['kode_pinjam'])): ?><div class="small text-muted mb-1"><i class="bi bi-bag-check me-1"></i><?= e($r['kode_pinjam']) ?></div><?php endif; ?><?= e($r['keperluan']) ?>
              <?php if ($r['catatan_admin']): ?><div class="small text-muted">Catatan admin: <?= e($r['catatan_admin']) ?></div><?php endif; ?>
              <?php if (!empty($r['catatan_atasan'])): ?><div class="small text-muted">Catatan atasan: <?= e($r['catatan_atasan']) ?></div><?php endif; ?>
            </td>
            <td><?= status_badge($r['status']) ?></td>
            <td class="text-end text-nowrap">
              <?php if ($r['status'] === 'menunggu' && is_admin()): ?>
                <button class="btn btn-sm btn-success" data-bs-toggle="modal" data-bs-target="#modalProses"
                        data-id="<?= (int)$r['id'] ?>" data-aksi="setuju" data-info="<?= e($r['peminjam'] . ' - ' . $r['alat'] . ' (' . $r['jumlah'] . ' unit)') ?>">Teruskan</button>
                <button class="btn btn-sm btn-outline-danger" data-bs-toggle="modal" data-bs-target="#modalProses"
                        data-id="<?= (int)$r['id'] ?>" data-aksi="tolak" data-info="<?= e($r['peminjam'] . ' - ' . $r['alat'] . ' (' . $r['jumlah'] . ' unit)') ?>">Tolak</button>
              <?php elseif (in_array($r['status'], ['menunggu', 'menunggu_atasan'], true) && is_peminjam()): ?>
                <form method="post" class="d-inline" data-konfirmasi="Pengajuan ini akan dihapus dari daftar." data-judul="Batalkan pengajuan?" data-tombol="Ya, batalkan" data-bahaya>
                  <?= csrf_field() ?>
                  <input type="hidden" name="aksi" value="batal">
                  <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                  <button class="btn btn-sm btn-outline-danger">Batalkan</button>
                </form>
              <?php elseif (!empty($r['no_invoice'])): ?>
                <a class="btn btn-sm btn-outline-primary" href="invoice.php?id=<?= (int)$r['invoice_id'] ?>"><i class="bi bi-receipt me-1"></i><?= e($r['no_invoice']) ?></a>
              <?php else: ?>
                <span class="text-muted">-</span>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$rows): ?>
          <tr><td colspan="9" class="text-center text-muted py-4">Tidak ada data.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php if (is_admin()): ?>
<!-- Modal proses admin -->
<div class="modal fade" id="modalProses" tabindex="-1">
  <div class="modal-dialog">
    <form method="post" class="modal-content">
      <?= csrf_field() ?>
      <input type="hidden" name="id" id="prosesId">
      <input type="hidden" name="aksi" id="prosesAksi">
      <div class="modal-header"><h5 class="modal-title" id="prosesJudul"></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <p id="prosesInfo" class="fw-semibold"></p>
        <label class="form-label">Catatan (opsional)</label>
        <input name="catatan" class="form-control" maxlength="255">
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
        <button class="btn" id="prosesBtn">Konfirmasi</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<?php
$extraScripts = <<<'JS'
<script>
document.getElementById('modalProses')?.addEventListener('show.bs.modal', function (ev) {
  const b = ev.relatedTarget, setuju = b.dataset.aksi === 'setuju';
  document.getElementById('prosesId').value = b.dataset.id;
  document.getElementById('prosesAksi').value = b.dataset.aksi;
  document.getElementById('prosesInfo').textContent = b.dataset.info;
  document.getElementById('prosesJudul').textContent = setuju ? 'Teruskan ke Atasan' : 'Tolak Pengajuan';
  const btn = document.getElementById('prosesBtn');
  btn.className = 'btn ' + (setuju ? 'btn-success' : 'btn-danger');
  btn.textContent = setuju ? 'Teruskan' : 'Tolak';
});
</script>
JS;
require __DIR__ . '/includes/footer.php';
?>
