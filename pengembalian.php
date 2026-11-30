<?php
$page = 'pengembalian';
$title = 'Pengembalian';
require_once __DIR__ . '/includes/functions.php';
require_login();

$pdo = db();
$uid = (int)user()['id'];

/**
 * Alur pengembalian (2 tahap, supaya admin tidak bisa mengembalikan sepihak):
 *   1. Peminjam menekan "Kembalikan"  -> status 'diajukan_kembali'
 *   2. Admin menyetujui               -> status 'dikembalikan', stok diperbarui
 */

/** Tahap 1 - hanya peminjam pemilik data. */
function ajukan_kembali(PDO $pdo, int $id, int $userId, string $kondisi, string $catatan): string {
    if (!in_array($kondisi, ['baik', 'rusak'], true)) $kondisi = 'baik';
    try {
        $pdo->beginTransaction();
        $st = $pdo->prepare(
            "SELECT p.*, a.nama AS alat FROM peminjaman p JOIN alat a ON a.id=p.alat_id
             WHERE p.id=? AND p.user_id=? AND p.status='dipinjam' FOR UPDATE"
        );
        $st->execute([$id, $userId]);
        $p = $st->fetch();
        if (!$p) throw new RuntimeException('Data peminjaman tidak ditemukan atau sudah diajukan kembali.');

        if ($catatan !== '') $catatan = 'Catatan peminjam: ' . $catatan;
        // tgl_kembali_aktual dicatat saat peminjam menekan tombol, jadi keterlambatan dihitung
        // sampai hari itu (bukan sampai admin sempat menyetujui).
        $pdo->prepare(
            "UPDATE peminjaman SET status='diajukan_kembali', tgl_kembali_aktual=CURDATE(), kondisi_kembali=?,
             catatan_admin=COALESCE(NULLIF(?, ''), catatan_admin) WHERE id=?"
        )->execute([$kondisi, mb_substr($catatan, 0, 255), $id]);

        notif_admin(
            $pdo, 'kembali_diajukan',
            user()['nama'] . ' mengembalikan alat',
            $p['alat'] . ' (' . (int)$p['jumlah'] . ' unit), kondisi ' . $kondisi . '. Menunggu persetujuan Anda.',
            'pengembalian.php'
        );
        $pdo->commit();
        return 'Pengembalian diajukan. Menunggu persetujuan admin.';
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $ex instanceof RuntimeException ? $ex : new RuntimeException('Terjadi kesalahan saat mengajukan pengembalian.');
    }
}

/** Tahap 2 - hanya admin, hanya untuk yang sudah diajukan peminjam. */
function setujui_kembali(PDO $pdo, int $id, string $kondisi, string $catatan): string {
    if (!in_array($kondisi, ['baik', 'rusak'], true)) $kondisi = 'baik';
    try {
        $pdo->beginTransaction();
        $st = $pdo->prepare(
            "SELECT p.*, a.nama AS alat FROM peminjaman p JOIN alat a ON a.id=p.alat_id
             WHERE p.id=? AND p.status='diajukan_kembali' FOR UPDATE"
        );
        $st->execute([$id]);
        $p = $st->fetch();
        if (!$p) throw new RuntimeException('Pengembalian ini belum diajukan oleh peminjam, atau sudah diproses.');

        if ($catatan !== '') $catatan = 'Catatan admin: ' . $catatan;
        $pdo->prepare(
            "UPDATE peminjaman SET status='dikembalikan', kondisi_kembali=?,
             catatan_admin=COALESCE(NULLIF(?, ''), catatan_admin) WHERE id=?"
        )->execute([$kondisi, mb_substr($catatan, 0, 255), $id]);

        if ($kondisi === 'baik') {
            $pdo->prepare('UPDATE alat SET stok_tersedia = stok_tersedia + ? WHERE id=?')->execute([$p['jumlah'], $p['alat_id']]);
            $msg = 'Pengembalian disetujui. Stok bertambah kembali.';
        } else {
            // Alat rusak: tidak kembali ke stok tersedia, total stok dikurangi, kondisi ditandai
            $pdo->prepare("UPDATE alat SET stok_total = GREATEST(stok_total - ?, 0), kondisi = 'perlu perawatan' WHERE id=?")->execute([$p['jumlah'], $p['alat_id']]);
            $msg = 'Pengembalian disetujui dan dicatat rusak. Unit dikeluarkan dari stok.';
        }
        notif_kirim($pdo, (int)$p['user_id'], 'kembali_setuju', 'Pengembalian disetujui', $p['alat'] . ' (' . (int)$p['jumlah'] . ' unit) sudah diterima admin. Terima kasih.', 'pengembalian.php');
        $pdo->commit();
        return $msg;
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $ex instanceof RuntimeException ? $ex : new RuntimeException('Terjadi kesalahan saat memproses pengembalian.');
    }
}

/** Admin belum menerima alatnya: status kembali ke 'dipinjam'. */
function tolak_kembali(PDO $pdo, int $id, string $alasan): string {
    try {
        $pdo->beginTransaction();
        $st = $pdo->prepare(
            "SELECT p.*, a.nama AS alat FROM peminjaman p JOIN alat a ON a.id=p.alat_id
             WHERE p.id=? AND p.status='diajukan_kembali' FOR UPDATE"
        );
        $st->execute([$id]);
        $p = $st->fetch();
        if (!$p) throw new RuntimeException('Pengembalian ini sudah diproses atau tidak ditemukan.');

        $pdo->prepare("UPDATE peminjaman SET status='dipinjam', tgl_kembali_aktual=NULL, kondisi_kembali=NULL, catatan_admin=? WHERE id=?")
            ->execute([$alasan !== '' ? mb_substr('Admin: ' . $alasan, 0, 255) : 'Admin: alat belum diterima.', $id]);
        notif_kirim($pdo, (int)$p['user_id'], 'kembali_tolak', 'Pengembalian belum diterima', $p['alat'] . ' masih tercatat dipinjam. ' . ($alasan !== '' ? $alasan : 'Serahkan alat ke admin, lalu ajukan lagi.'), 'pengembalian.php');
        $pdo->commit();
        return 'Pengembalian dikembalikan ke status dipinjam.';
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $ex instanceof RuntimeException ? $ex : new RuntimeException('Terjadi kesalahan saat memproses pengembalian.');
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $aksi = $_POST['aksi'] ?? '';
    $id = (int)($_POST['id'] ?? 0);
    $kondisi = $_POST['kondisi_kembali'] ?? 'baik';
    $catatan = trim($_POST['catatan'] ?? '');
    try {
        if ($aksi === 'kembalikan' && !is_admin()) {
            flash('success', ajukan_kembali($pdo, $id, $uid, $kondisi, $catatan));
        } elseif ($aksi === 'setujui_kembali' && is_admin()) {
            flash('success', setujui_kembali($pdo, $id, $kondisi, $catatan));
        } elseif ($aksi === 'tolak_kembali' && is_admin()) {
            flash('success', tolak_kembali($pdo, $id, $catatan));
        } elseif (is_admin()) {
            // Perbaikan bug: dulu admin bisa langsung menandai kembali tanpa peminjam.
            flash('danger', 'Admin tidak dapat mengembalikan langsung. Tunggu peminjam menekan Kembalikan.');
        }
    } catch (RuntimeException $ex) {
        flash('danger', $ex->getMessage());
    }
    redirect('pengembalian.php');
}

// ===== Data tampilan =====
if (is_admin()) {
    $aktif = $pdo->query(
        "SELECT p.*, u.nama AS peminjam, a.nama AS alat, a.kode FROM peminjaman p
         JOIN users u ON u.id=p.user_id JOIN alat a ON a.id=p.alat_id
         WHERE p.status IN ('dipinjam','diajukan_kembali')
         ORDER BY p.tgl_kembali_rencana ASC"
    )->fetchAll();
    $riwayat = $pdo->query(
        "SELECT p.*, u.nama AS peminjam, a.nama AS alat, a.kode FROM peminjaman p
         JOIN users u ON u.id=p.user_id JOIN alat a ON a.id=p.alat_id
         WHERE p.status='dikembalikan' ORDER BY p.updated_at DESC LIMIT 20"
    )->fetchAll();
} else {
    $s = $pdo->prepare(
        "SELECT p.*, a.nama AS alat, a.kode FROM peminjaman p JOIN alat a ON a.id=p.alat_id
         WHERE p.user_id=? AND p.status IN ('dipinjam','diajukan_kembali')
         ORDER BY (p.status='dipinjam') DESC, p.tgl_kembali_rencana ASC"
    );
    $s->execute([$uid]);
    $aktif = $s->fetchAll();
    $s = $pdo->prepare(
        "SELECT p.*, a.nama AS alat, a.kode FROM peminjaman p JOIN alat a ON a.id=p.alat_id
         WHERE p.user_id=? AND p.status='dikembalikan' ORDER BY p.updated_at DESC LIMIT 20"
    );
    $s->execute([$uid]);
    $riwayat = $s->fetchAll();
}
$menungguAdmin = array_values(array_filter($aktif, fn($r) => $r['status'] === 'diajukan_kembali'));
$berjalan = array_values(array_filter($aktif, fn($r) => $r['status'] === 'dipinjam'));

require __DIR__ . '/includes/header.php';
?>
<div class="page-head">
  <div>
    <h4 class="mb-1">Pengembalian Alat</h4>
    <p class="text-muted mb-0">
      <?= is_admin()
          ? 'Peminjam menekan Kembalikan lebih dulu, lalu admin memeriksa alatnya dan menyetujui di sini.'
          : 'Tekan Kembalikan setelah alat Anda serahkan. Stok bertambah setelah admin menyetujui.' ?>
    </p>
  </div>
</div>

<?php if (is_admin()): ?>
<div class="card mb-4 card-attn <?= $menungguAdmin ? '' : 'card-calm' ?>">
  <div class="card-header d-flex align-items-center gap-2">
    <?php if ($menungguAdmin): ?><span class="pulse-dot" aria-hidden="true"></span><?php endif; ?>
    Menunggu persetujuan Anda
    <span class="badge rounded-pill bg-warning text-dark ms-1"><?= count($menungguAdmin) ?></span>
  </div>
  <div class="table-responsive">
    <table class="table table-hover mb-0">
      <thead class="table-light">
        <tr><th>Peminjam</th><th>Alat</th><th>Jml</th><th>Dikembalikan</th><th>Kondisi (laporan peminjam)</th><th class="text-end">Aksi</th></tr>
      </thead>
      <tbody>
        <?php foreach ($menungguAdmin as $r): $telat = hari_telat($r);
            $info = $r['peminjam'] . ' - ' . $r['alat'] . ' (' . $r['jumlah'] . ' unit)'; ?>
          <tr class="row-attn">
            <td><?= e($r['peminjam']) ?></td>
            <td><?= e($r['alat']) ?><div class="small text-muted"><span class="kode-chip"><?= e($r['kode']) ?></span></div></td>
            <td><?= (int)$r['jumlah'] ?></td>
            <td><?= e(tgl($r['tgl_kembali_aktual'])) ?>
              <?php if ($telat > 0): ?><div class="small text-danger fw-semibold">Terlambat <?= $telat ?> hari</div><?php endif; ?></td>
            <td>
              <span class="badge bg-<?= $r['kondisi_kembali'] === 'rusak' ? 'danger' : 'success' ?>"><?= e(ucfirst((string)$r['kondisi_kembali'])) ?></span>
              <?php if ($r['catatan_admin']): ?><div class="small text-muted mt-1"><?= e($r['catatan_admin']) ?></div><?php endif; ?>
            </td>
            <td class="text-end text-nowrap">
              <button class="btn btn-sm btn-brand" data-bs-toggle="modal" data-bs-target="#modalSetuju"
                      data-id="<?= (int)$r['id'] ?>" data-info="<?= e($info) ?>" data-kondisi="<?= e((string)$r['kondisi_kembali']) ?>">
                <i class="bi bi-check2-circle me-1"></i>Setujui
              </button>
              <button class="btn btn-sm btn-outline-danger" data-bs-toggle="modal" data-bs-target="#modalTolakKembali"
                      data-id="<?= (int)$r['id'] ?>" data-info="<?= e($info) ?>">Belum diterima</button>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$menungguAdmin): ?>
          <tr><td colspan="6" class="text-center text-muted py-4">Belum ada pengembalian yang menunggu persetujuan.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>
<?php endif; ?>

<div class="card mb-4">
  <div class="card-header"><?= is_admin() ? 'Sedang dipinjam' : 'Alat yang sedang saya pinjam' ?></div>
  <div class="table-responsive">
    <table class="table table-hover mb-0">
      <thead class="table-light">
        <tr>
          <?php if (is_admin()): ?><th>Peminjam</th><?php endif; ?>
          <th>Alat</th><th>Jml</th><th>Dipinjam</th><th>Jatuh Tempo</th><th class="text-end">Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php $tampil = is_admin() ? $berjalan : $aktif;
        foreach ($tampil as $r):
            $telat = hari_telat($r);
            $diajukan = $r['status'] === 'diajukan_kembali'; ?>
          <tr>
            <?php if (is_admin()): ?><td><?= e($r['peminjam']) ?></td><?php endif; ?>
            <td><?= e($r['alat']) ?><div class="small text-muted"><span class="kode-chip"><?= e($r['kode']) ?></span></div></td>
            <td><?= (int)$r['jumlah'] ?></td>
            <td><?= e(tgl($r['tgl_pinjam'])) ?></td>
            <td>
              <?= e(tgl($r['tgl_kembali_rencana'])) ?>
              <?php if ($telat > 0): ?><div class="small text-danger fw-semibold">Terlambat <?= $telat ?> hari</div><?php endif; ?>
            </td>
            <td class="text-end text-nowrap">
              <?php if (is_admin()): ?>
                <span class="wait-chip" title="Tombol persetujuan muncul setelah peminjam menekan Kembalikan"><i class="bi bi-hourglass-split me-1"></i>Menunggu peminjam</span>
              <?php elseif ($diajukan): ?>
                <span class="wait-chip wait-info"><i class="bi bi-send-check me-1"></i>Menunggu persetujuan admin</span>
              <?php else: ?>
                <button class="btn btn-sm btn-brand" data-bs-toggle="modal" data-bs-target="#modalKembali"
                        data-id="<?= (int)$r['id'] ?>" data-info="<?= e($r['alat'] . ' (' . $r['jumlah'] . ' unit)') ?>">
                  <i class="bi bi-arrow-return-left me-1"></i>Kembalikan
                </button>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$tampil): ?>
          <tr><td colspan="6" class="text-center text-muted py-4">Tidak ada peminjaman yang sedang berjalan.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<div class="card">
  <div class="card-header">Riwayat Pengembalian (20 terakhir)</div>
  <div class="table-responsive">
    <table class="table table-hover mb-0">
      <thead class="table-light">
        <tr>
          <?php if (is_admin()): ?><th>Peminjam</th><?php endif; ?>
          <th>Alat</th><th>Jml</th><th>Dipinjam</th><th>Dikembalikan</th><th>Keterlambatan</th><th>Kondisi</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($riwayat as $r):
            $telat = hari_telat($r); ?>
          <tr>
            <?php if (is_admin()): ?><td><?= e($r['peminjam']) ?></td><?php endif; ?>
            <td><?= e($r['alat']) ?></td>
            <td><?= (int)$r['jumlah'] ?></td>
            <td><?= e(tgl($r['tgl_pinjam'])) ?></td>
            <td><?= e(tgl($r['tgl_kembali_aktual'])) ?></td>
            <td><?= $telat > 0 ? '<span class="text-danger">' . $telat . ' hari</span>' : '<span class="text-success">Tepat waktu</span>' ?></td>
            <td><span class="badge bg-<?= $r['kondisi_kembali'] === 'rusak' ? 'danger' : 'success' ?>"><?= e(ucfirst((string)$r['kondisi_kembali'])) ?></span></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$riwayat): ?>
          <tr><td colspan="7" class="text-center text-muted py-4">Belum ada riwayat pengembalian.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php if (!is_admin()): ?>
<!-- Peminjam: ajukan pengembalian (ada alert "Apakah Anda yakin?") -->
<div class="modal fade" id="modalKembali" tabindex="-1">
  <div class="modal-dialog">
    <form method="post" class="modal-content" id="formKembali" data-judul="Apakah Anda yakin?" data-tombol="Ya, kembalikan">
      <?= csrf_field() ?>
      <input type="hidden" name="aksi" value="kembalikan">
      <input type="hidden" name="id" id="kId">
      <div class="modal-header"><h5 class="modal-title">Kembalikan Alat</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <p class="fw-semibold" id="kInfo"></p>
        <div class="mb-3">
          <label class="form-label">Kondisi alat saat dikembalikan</label>
          <select name="kondisi_kembali" class="form-select">
            <option value="baik">Baik</option>
            <option value="rusak">Rusak</option>
          </select>
        </div>
        <div class="mb-0">
          <label class="form-label">Catatan (opsional)</label>
          <input name="catatan" class="form-control" maxlength="230">
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
        <button class="btn btn-brand">Kembalikan</button>
      </div>
    </form>
  </div>
</div>
<?php else: ?>
<!-- Admin: setujui pengembalian (ada alert "Apakah Anda yakin?") -->
<div class="modal fade" id="modalSetuju" tabindex="-1">
  <div class="modal-dialog">
    <form method="post" class="modal-content" id="formSetuju" data-judul="Apakah Anda yakin?" data-tombol="Ya, setujui">
      <?= csrf_field() ?>
      <input type="hidden" name="aksi" value="setujui_kembali">
      <input type="hidden" name="id" id="sId">
      <div class="modal-header"><h5 class="modal-title">Setujui Pengembalian</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <p class="fw-semibold" id="sInfo"></p>
        <div class="mb-3">
          <label class="form-label">Kondisi alat setelah Anda periksa</label>
          <select name="kondisi_kembali" id="sKondisi" class="form-select">
            <option value="baik">Baik</option>
            <option value="rusak">Rusak</option>
          </select>
          <div class="form-text">Sudah terisi sesuai laporan peminjam. Ubah bila hasil pemeriksaan berbeda.</div>
        </div>
        <div class="mb-0">
          <label class="form-label">Catatan (opsional)</label>
          <input name="catatan" class="form-control" maxlength="230">
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
        <button class="btn btn-brand">Setujui pengembalian</button>
      </div>
    </form>
  </div>
</div>

<div class="modal fade" id="modalTolakKembali" tabindex="-1">
  <div class="modal-dialog">
    <form method="post" class="modal-content" id="formTolakKembali" data-judul="Apakah Anda yakin?" data-tombol="Ya, belum diterima" data-bahaya>
      <?= csrf_field() ?>
      <input type="hidden" name="aksi" value="tolak_kembali">
      <input type="hidden" name="id" id="tId">
      <div class="modal-header"><h5 class="modal-title">Alat Belum Diterima</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <p class="fw-semibold" id="tInfo"></p>
        <label class="form-label">Alasan (opsional)</label>
        <input name="catatan" class="form-control" maxlength="200" placeholder="Contoh: alat belum diserahkan ke petugas">
        <div class="form-text">Status kembali menjadi Dipinjam dan peminjam mendapat pemberitahuan.</div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
        <button class="btn btn-danger">Kembalikan ke Dipinjam</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>
<?php
$extraScripts = <<<'JS'
<script>
// Pesan konfirmasi diisi dinamis dari tombol yang diklik; alert-nya sendiri ditangani app.js
document.getElementById('modalKembali')?.addEventListener('show.bs.modal', function (ev) {
  const b = ev.relatedTarget;
  document.getElementById('kId').value = b.dataset.id;
  document.getElementById('kInfo').textContent = b.dataset.info;
  document.getElementById('formKembali').dataset.konfirmasi = b.dataset.info + ' akan diajukan kembali. Admin lalu memeriksa dan menyetujuinya.';
});
document.getElementById('modalSetuju')?.addEventListener('show.bs.modal', function (ev) {
  const b = ev.relatedTarget;
  document.getElementById('sId').value = b.dataset.id;
  document.getElementById('sInfo').textContent = b.dataset.info;
  document.getElementById('sKondisi').value = b.dataset.kondisi === 'rusak' ? 'rusak' : 'baik';
  document.getElementById('formSetuju').dataset.konfirmasi = 'Pengembalian ' + b.dataset.info + ' akan disetujui dan stok diperbarui.';
});
document.getElementById('modalTolakKembali')?.addEventListener('show.bs.modal', function (ev) {
  const b = ev.relatedTarget;
  document.getElementById('tId').value = b.dataset.id;
  document.getElementById('tInfo').textContent = b.dataset.info;
  document.getElementById('formTolakKembali').dataset.konfirmasi = b.dataset.info + ' akan dikembalikan ke status Dipinjam.';
});
</script>
JS;
require __DIR__ . '/includes/footer.php';
?>
