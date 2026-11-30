<?php
$page = 'persetujuan';
$title = 'Persetujuan';
require_once __DIR__ . '/includes/functions.php';
require_atasan();

$pdo = db();
$uid = (int)user()['id'];

/**
 * Alur atasan:
 *   1. Setujui / tolak pengajuan yang sudah diverifikasi admin (status 'menunggu_atasan').
 *      Saat disetujui stok berkurang dan status menjadi 'disetujui'.
 *   2. Terbitkan invoice untuk satu pengajuan (kelompok kode PJ-...) yang seluruh alatnya sudah diputuskan.
 *      Invoice bersifat administratif (tanpa nominal). Status menjadi 'dipinjam'.
 */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $aksi = $_POST['aksi'] ?? '';
    $id = (int)($_POST['id'] ?? 0);
    $catatan = mb_substr(trim($_POST['catatan'] ?? ''), 0, 255);

    // ===== Setujui / tolak =====
    if (in_array($aksi, ['setuju', 'tolak'], true)) {
        try {
            $pdo->beginTransaction();
            $st = $pdo->prepare(
                "SELECT p.*, a.nama AS alat FROM peminjaman p JOIN alat a ON a.id=p.alat_id
                 WHERE p.id=? AND p.status='menunggu_atasan' FOR UPDATE"
            );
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
                $pdo->prepare('UPDATE alat SET stok_tersedia = stok_tersedia - ? WHERE id=?')->execute([$p['jumlah'], $p['alat_id']]);
                $pdo->prepare("UPDATE peminjaman SET status='disetujui', catatan_atasan=? WHERE id=?")->execute([$catatan ?: null, $id]);
                $msg = 'Pengajuan disetujui. Stok berkurang. Lanjutkan dengan menerbitkan invoice.';
                $judul = 'Pengajuan disetujui atasan';
                $isi = $p['alat'] . ' disetujui. Menunggu penerbitan invoice.';
            } else {
                $pdo->prepare("UPDATE peminjaman SET status='ditolak', catatan_atasan=? WHERE id=?")->execute([$catatan ?: null, $id]);
                $msg = 'Pengajuan ditolak.';
                $judul = 'Pengajuan ditolak atasan';
                $isi = $catatan !== '' ? $p['alat'] . ' ditolak. Catatan atasan: ' . $catatan : $p['alat'] . ' ditolak oleh atasan.';
            }
            notif_kirim($pdo, (int)$p['user_id'], $aksi === 'setuju' ? 'setuju' : 'tolak', $judul, $isi, 'pengajuan.php');
            notif_admin($pdo, 'putusan_atasan', $judul, $isi, 'pengajuan.php');
            $pdo->commit();
            flash('success', $msg);
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            flash('danger', $ex instanceof RuntimeException ? $ex->getMessage() : 'Terjadi kesalahan saat memproses pengajuan.');
        }
        redirect('persetujuan.php');
    }

    // ===== Terbitkan invoice =====
    if ($aksi === 'terbit') {
        try {
            $pdo->beginTransaction();
            $st = $pdo->prepare("SELECT * FROM peminjaman WHERE id=? AND status='disetujui' AND invoice_id IS NULL FOR UPDATE");
            $st->execute([$id]);
            $rep = $st->fetch();
            if (!$rep) throw new RuntimeException('Pengajuan tidak ditemukan atau invoice sudah diterbitkan.');

            if ($rep['kode_pinjam'] !== null && $rep['kode_pinjam'] !== '') {
                // seluruh alat dalam satu pengajuan (kode PJ yang sama) masuk ke satu invoice
                $cek = $pdo->prepare(
                    "SELECT COUNT(*) FROM peminjaman WHERE user_id=? AND kode_pinjam=? AND status IN ('menunggu','menunggu_atasan')"
                );
                $cek->execute([$rep['user_id'], $rep['kode_pinjam']]);
                if ($cek->fetchColumn() > 0) {
                    throw new RuntimeException('Masih ada alat dalam pengajuan ini yang belum diputuskan. Selesaikan dulu sebelum menerbitkan invoice.');
                }
                $sel = $pdo->prepare(
                    "SELECT id FROM peminjaman WHERE user_id=? AND kode_pinjam=? AND status='disetujui' AND invoice_id IS NULL FOR UPDATE"
                );
                $sel->execute([$rep['user_id'], $rep['kode_pinjam']]);
                $ids = array_map('intval', $sel->fetchAll(PDO::FETCH_COLUMN));
            } else {
                $ids = [(int)$rep['id']];
            }

            $nomor = nomor_invoice($pdo);
            $pdo->prepare('INSERT INTO invoice (nomor, kode_pinjam, user_id, diterbitkan_oleh, tgl_terbit, catatan) VALUES (?,?,?,?,CURDATE(),?)')
                ->execute([$nomor, $rep['kode_pinjam'] ?: null, $rep['user_id'], $uid, $catatan ?: null]);
            $invId = (int)$pdo->lastInsertId();

            $in = implode(',', array_fill(0, count($ids), '?'));
            $pdo->prepare("UPDATE peminjaman SET invoice_id=?, status='dipinjam' WHERE id IN ($in)")
                ->execute(array_merge([$invId], $ids));

            $tautan = 'invoice.php?id=' . $invId;
            notif_kirim(
                $pdo, (int)$rep['user_id'], 'invoice', 'Invoice terbit: ' . $nomor,
                count($ids) . ' alat sudah bisa diambil. Jangan lupa kembalikan sebelum ' . tgl($rep['tgl_kembali_rencana']) . '.', $tautan
            );
            notif_admin($pdo, 'invoice', 'Invoice ' . $nomor . ' diterbitkan', user()['nama'] . ' menerbitkan invoice untuk ' . count($ids) . ' alat.', $tautan);
            $pdo->commit();
            flash('success', 'Invoice ' . $nomor . ' berhasil diterbitkan.');
            redirect($tautan);
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            flash('danger', $ex instanceof RuntimeException ? $ex->getMessage() : 'Invoice gagal diterbitkan. Coba lagi.');
            redirect('persetujuan.php');
        }
    }
    redirect('persetujuan.php');
}

// ===== Data tampilan =====
$menunggu = $pdo->query(
    "SELECT p.*, u.nama AS peminjam, u.instansi, a.nama AS alat, a.kode, a.stok_tersedia
     FROM peminjaman p JOIN users u ON u.id=p.user_id JOIN alat a ON a.id=p.alat_id
     WHERE p.status='menunggu_atasan' ORDER BY p.created_at ASC"
)->fetchAll();

// Alat yang sudah disetujui dan belum berinvoice, hanya dari pengajuan yang semua alatnya sudah diputuskan.
$siap = $pdo->query(
    "SELECT p.*, u.nama AS peminjam, u.instansi, a.nama AS alat, a.kode
     FROM peminjaman p JOIN users u ON u.id=p.user_id JOIN alat a ON a.id=p.alat_id
     WHERE p.status='disetujui' AND p.invoice_id IS NULL
       AND NOT EXISTS (SELECT 1 FROM peminjaman q WHERE q.kode_pinjam = p.kode_pinjam AND q.status IN ('menunggu','menunggu_atasan'))
     ORDER BY p.created_at ASC, p.id ASC"
)->fetchAll();
$kelompok = [];
foreach ($siap as $r) {
    $k = ($r['kode_pinjam'] !== null && $r['kode_pinjam'] !== '') ? $r['kode_pinjam'] : 'r' . $r['id'];
    $kelompok[$k][] = $r;
}

$invoiceBaru = $pdo->query(
    "SELECT i.*, u.nama AS peminjam, (SELECT COUNT(*) FROM peminjaman p WHERE p.invoice_id=i.id) AS jml_alat
     FROM invoice i JOIN users u ON u.id=i.user_id ORDER BY i.id DESC LIMIT 8"
)->fetchAll();

require __DIR__ . '/includes/header.php';
?>
<div class="page-head mb-3">
  <h4 class="mb-1">Persetujuan &amp; Invoice</h4>
  <p class="text-muted mb-0">Setujui pengajuan yang sudah diverifikasi admin, lalu terbitkan invoice sebagai bukti peminjaman resmi.</p>
</div>

<!-- 1. Menunggu persetujuan -->
<div class="card mb-4">
  <div class="card-header d-flex align-items-center gap-2">
    <span>1. Menunggu persetujuan</span>
    <span class="badge rounded-pill bg-warning text-dark"><?= count($menunggu) ?></span>
  </div>
  <div class="table-responsive">
    <table class="table table-hover mb-0 align-middle">
      <thead class="table-light">
        <tr><th>Peminjam</th><th>Alat</th><th>Jml</th><th>Pinjam</th><th>Kembali (rencana)</th><th>Keperluan</th><th class="text-end">Aksi</th></tr>
      </thead>
      <tbody>
        <?php foreach ($menunggu as $r): $info = $r['peminjam'] . ' - ' . $r['alat'] . ' (' . $r['jumlah'] . ' unit)'; ?>
          <tr>
            <td><?= e($r['peminjam']) ?><?php if ($r['instansi']): ?><div class="small text-muted"><?= e($r['instansi']) ?></div><?php endif; ?></td>
            <td><?= e($r['alat']) ?><div class="small text-muted"><span class="kode-chip"><?= e($r['kode']) ?></span> · stok <?= (int)$r['stok_tersedia'] ?></div></td>
            <td><?= (int)$r['jumlah'] ?></td>
            <td><?= e(tgl($r['tgl_pinjam'])) ?></td>
            <td><?= e(tgl($r['tgl_kembali_rencana'])) ?></td>
            <td style="max-width:220px">
              <?php if (!empty($r['kode_pinjam'])): ?><div class="small text-muted mb-1"><i class="bi bi-bag-check me-1"></i><?= e($r['kode_pinjam']) ?></div><?php endif; ?>
              <?= e($r['keperluan']) ?>
              <?php if ($r['catatan_admin']): ?><div class="small text-muted">Catatan admin: <?= e($r['catatan_admin']) ?></div><?php endif; ?>
            </td>
            <td class="text-end text-nowrap">
              <button class="btn btn-sm btn-success" data-bs-toggle="modal" data-bs-target="#modalProses"
                      data-id="<?= (int)$r['id'] ?>" data-aksi="setuju" data-info="<?= e($info) ?>">Setujui</button>
              <button class="btn btn-sm btn-outline-danger" data-bs-toggle="modal" data-bs-target="#modalProses"
                      data-id="<?= (int)$r['id'] ?>" data-aksi="tolak" data-info="<?= e($info) ?>">Tolak</button>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$menunggu): ?>
          <tr><td colspan="7" class="text-center text-muted py-4">Tidak ada pengajuan yang menunggu persetujuan.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- 2. Siap diterbitkan invoice -->
<div class="card mb-4">
  <div class="card-header d-flex align-items-center gap-2">
    <span>2. Siap diterbitkan invoice</span>
    <span class="badge rounded-pill bg-primary"><?= count($kelompok) ?></span>
  </div>
  <div class="table-responsive">
    <table class="table table-hover mb-0 align-middle">
      <thead class="table-light">
        <tr><th>Pengajuan</th><th>Peminjam</th><th>Alat yang disetujui</th><th>Pinjam</th><th>Kembali (rencana)</th><th class="text-end">Aksi</th></tr>
      </thead>
      <tbody>
        <?php foreach ($kelompok as $k => $baris): $r0 = $baris[0]; ?>
          <tr>
            <td><span class="kode-chip"><?= e(strpos($k, 'r') === 0 && $r0['kode_pinjam'] === null ? 'Pengajuan #' . $r0['id'] : $k) ?></span></td>
            <td><?= e($r0['peminjam']) ?><?php if ($r0['instansi']): ?><div class="small text-muted"><?= e($r0['instansi']) ?></div><?php endif; ?></td>
            <td>
              <?php foreach ($baris as $r): ?>
                <div><?= e($r['alat']) ?> <span class="text-muted">(<?= (int)$r['jumlah'] ?> unit)</span></div>
              <?php endforeach; ?>
            </td>
            <td><?= e(tgl($r0['tgl_pinjam'])) ?></td>
            <td><?= e(tgl($r0['tgl_kembali_rencana'])) ?></td>
            <td class="text-end text-nowrap">
              <form method="post" class="d-inline" data-konfirmasi="Invoice akan diterbitkan untuk <?= count($baris) ?> alat. Status berubah menjadi Dipinjam dan peminjam bisa mengambil alat." data-judul="Terbitkan invoice?" data-tombol="Ya, terbitkan">
                <?= csrf_field() ?>
                <input type="hidden" name="aksi" value="terbit">
                <input type="hidden" name="id" value="<?= (int)$r0['id'] ?>">
                <button class="btn btn-sm btn-brand"><i class="bi bi-receipt me-1"></i>Terbitkan Invoice</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$kelompok): ?>
          <tr><td colspan="6" class="text-center text-muted py-4">Belum ada pengajuan yang siap diterbitkan invoice-nya.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- 3. Invoice terbaru -->
<div class="card">
  <div class="card-header d-flex justify-content-between align-items-center">
    <span>3. Invoice terbaru</span>
    <a href="invoice.php" class="btn btn-sm btn-outline-secondary">Lihat semua</a>
  </div>
  <div class="table-responsive">
    <table class="table table-hover mb-0 align-middle">
      <thead class="table-light"><tr><th>Nomor</th><th>Tanggal</th><th>Peminjam</th><th>Jumlah alat</th><th class="text-end">Aksi</th></tr></thead>
      <tbody>
        <?php foreach ($invoiceBaru as $i): ?>
          <tr>
            <td class="fw-semibold"><?= e($i['nomor']) ?></td>
            <td><?= e(tgl($i['tgl_terbit'])) ?></td>
            <td><?= e($i['peminjam']) ?></td>
            <td><?= (int)$i['jml_alat'] ?></td>
            <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="invoice.php?id=<?= (int)$i['id'] ?>">Lihat</a></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$invoiceBaru): ?>
          <tr><td colspan="5" class="text-center text-muted py-4">Belum ada invoice diterbitkan.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- Modal setujui / tolak -->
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

<?php
$extraScripts = <<<'JS'
<script>
document.getElementById('modalProses')?.addEventListener('show.bs.modal', function (ev) {
  const b = ev.relatedTarget, setuju = b.dataset.aksi === 'setuju';
  document.getElementById('prosesId').value = b.dataset.id;
  document.getElementById('prosesAksi').value = b.dataset.aksi;
  document.getElementById('prosesInfo').textContent = b.dataset.info;
  document.getElementById('prosesJudul').textContent = setuju ? 'Setujui Pengajuan' : 'Tolak Pengajuan';
  const btn = document.getElementById('prosesBtn');
  btn.className = 'btn ' + (setuju ? 'btn-success' : 'btn-danger');
  btn.textContent = setuju ? 'Setujui' : 'Tolak';
});
</script>
JS;
require __DIR__ . '/includes/footer.php';
?>
