<?php
$page = 'keranjang';
$title = 'Keranjang';
require_once __DIR__ . '/includes/functions.php';
require_login();

// Keranjang hanya untuk peminjam; admin tidak meminjam.
if (is_admin()) {
    flash('danger', 'Keranjang hanya untuk peminjam.');
    redirect('dashboard.php');
}

$pdo = db();
$uid = (int)user()['id'];

/** Balasan JSON untuk permintaan dari tombol "Tambah ke keranjang" di halaman Stok. */
function json_balas(array $d, int $kode = 200): never {
    http_response_code($kode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($d, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $aksi = $_POST['aksi'] ?? '';
    $ajax = ($_POST['ajax'] ?? '') === '1';

    // ===== Tambah alat ke keranjang =====
    if ($aksi === 'tambah') {
        $alatId = (int)($_POST['alat_id'] ?? 0);
        $jumlah = max(1, (int)($_POST['jumlah'] ?? 1));
        $st = $pdo->prepare('SELECT * FROM alat WHERE id=?');
        $st->execute([$alatId]);
        $alat = $st->fetch();

        $err = null;
        if (!$alat) $err = 'Alat tidak ditemukan.';
        elseif ($alat['kondisi'] === 'rusak') $err = 'Alat ini sedang rusak dan tidak dapat dipinjam.';
        elseif ((int)$alat['stok_tersedia'] < 1) $err = 'Stok alat ini sedang habis.';

        if (!$err) {
            $ada = $pdo->prepare('SELECT jumlah FROM keranjang WHERE user_id=? AND alat_id=?');
            $ada->execute([$uid, $alatId]);
            $sudah = (int)($ada->fetchColumn() ?: 0);
            $baru = min($sudah + $jumlah, (int)$alat['stok_tersedia']);
            $dipotong = ($sudah + $jumlah) > (int)$alat['stok_tersedia'];
            $pdo->prepare(
                'INSERT INTO keranjang (user_id, alat_id, jumlah) VALUES (?,?,?)
                 ON DUPLICATE KEY UPDATE jumlah = VALUES(jumlah)'
            )->execute([$uid, $alatId, $baru]);
            $msg = $dipotong
                ? $alat['nama'] . ' dimasukkan ke keranjang (maksimal ' . (int)$alat['stok_tersedia'] . ' unit sesuai stok).'
                : $alat['nama'] . ' ditambahkan ke keranjang.';
        }

        if ($ajax) {
            if ($err) json_balas(['ok' => false, 'pesan' => $err], 422);
            json_balas(['ok' => true, 'pesan' => $msg, 'jumlah' => keranjang_jumlah($pdo, $uid)]);
        }
        flash($err ? 'danger' : 'success', $err ?? $msg);
        redirect($err ? 'stok.php' : 'keranjang.php');
    }

    // ===== Ubah jumlah =====
    if ($aksi === 'ubah') {
        $alatId = (int)($_POST['alat_id'] ?? 0);
        $jumlah = (int)($_POST['jumlah'] ?? 1);
        $st = $pdo->prepare('SELECT stok_tersedia FROM alat WHERE id=?');
        $st->execute([$alatId]);
        $stok = (int)($st->fetchColumn() ?: 0);
        if ($jumlah < 1) $jumlah = 1;
        if ($jumlah > $stok) {
            $jumlah = max(1, $stok);
            flash('warning', 'Jumlah disesuaikan dengan stok tersedia (' . $stok . ' unit).');
        }
        $pdo->prepare('UPDATE keranjang SET jumlah=? WHERE user_id=? AND alat_id=?')->execute([$jumlah, $uid, $alatId]);
        redirect('keranjang.php');
    }

    // ===== Hapus satu alat / kosongkan =====
    if ($aksi === 'hapus') {
        $pdo->prepare('DELETE FROM keranjang WHERE user_id=? AND alat_id=?')->execute([$uid, (int)($_POST['alat_id'] ?? 0)]);
        flash('success', 'Alat dikeluarkan dari keranjang.');
        redirect('keranjang.php');
    }
    if ($aksi === 'kosongkan') {
        $pdo->prepare('DELETE FROM keranjang WHERE user_id=?')->execute([$uid]);
        flash('success', 'Keranjang dikosongkan.');
        redirect('keranjang.php');
    }

    // ===== Ajukan semua isi keranjang sekaligus =====
    if ($aksi === 'ajukan') {
        $pinjam = $_POST['tgl_pinjam'] ?? '';
        $kembali = $_POST['tgl_kembali_rencana'] ?? '';
        $perlu = trim($_POST['keperluan'] ?? '');
        $d1 = DateTime::createFromFormat('Y-m-d', $pinjam);
        $d2 = DateTime::createFromFormat('Y-m-d', $kembali);

        $isi = $pdo->prepare(
            'SELECT k.alat_id, k.jumlah, a.nama, a.kondisi, a.stok_tersedia
             FROM keranjang k JOIN alat a ON a.id=k.alat_id WHERE k.user_id=? ORDER BY k.id'
        );
        $isi->execute([$uid]);
        $item = $isi->fetchAll();

        $err = null;
        if (!$item) $err = 'Keranjang masih kosong.';
        elseif (!$d1 || !$d2 || $d2 < $d1) $err = 'Tanggal tidak valid. Tanggal kembali tidak boleh sebelum tanggal pinjam.';
        elseif ($d1 < new DateTime('today')) $err = 'Tanggal pinjam tidak boleh di masa lalu.';
        elseif ($perlu === '') $err = 'Keperluan wajib diisi.';
        else {
            foreach ($item as $it) {
                if ($it['kondisi'] === 'rusak') { $err = $it['nama'] . ' sedang rusak. Keluarkan dari keranjang lalu coba lagi.'; break; }
                if ((int)$it['jumlah'] > (int)$it['stok_tersedia']) {
                    $err = 'Stok ' . $it['nama'] . ' tersisa ' . (int)$it['stok_tersedia'] . ' unit. Kurangi jumlahnya di keranjang.';
                    break;
                }
            }
        }

        if ($err) {
            flash('danger', $err);
            redirect('keranjang.php');
        }

        try {
            $pdo->beginTransaction();
            $kode = 'PJ-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(2)));
            $ins = $pdo->prepare(
                'INSERT INTO peminjaman (kode_pinjam, user_id, alat_id, jumlah, tgl_pinjam, tgl_kembali_rencana, keperluan)
                 VALUES (?,?,?,?,?,?,?)'
            );
            $ringkas = [];
            foreach ($item as $it) {
                $ins->execute([$kode, $uid, $it['alat_id'], $it['jumlah'], $pinjam, $kembali, mb_substr($perlu, 0, 255)]);
                $ringkas[] = $it['nama'] . ' (' . (int)$it['jumlah'] . ')';
            }
            $pdo->prepare('DELETE FROM keranjang WHERE user_id=?')->execute([$uid]);

            // Beri tahu admin ada pengajuan baru
            notif_admin(
                $pdo, 'pinjam_baru',
                user()['nama'] . ' mengajukan peminjaman',
                count($item) . ' alat: ' . implode(', ', $ringkas),
                'pengajuan.php?status=menunggu'
            );
            $pdo->commit();
            flash('success', 'Pengajuan ' . $kode . ' berhasil dikirim (' . count($item) . ' alat). Menunggu verifikasi admin, lalu persetujuan atasan.');
            redirect('pengajuan.php');
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            flash('danger', 'Pengajuan gagal dikirim. Coba lagi.');
            redirect('keranjang.php');
        }
    }
    redirect('keranjang.php');
}

// ===== Data tampilan =====
$st = $pdo->prepare(
    'SELECT k.alat_id, k.jumlah, a.nama, a.kode, a.kategori, a.gambar, a.kondisi, a.stok_tersedia, a.stok_total
     FROM keranjang k JOIN alat a ON a.id=k.alat_id WHERE k.user_id=? ORDER BY k.id'
);
$st->execute([$uid]);
$item = $st->fetchAll();
$totalUnit = array_sum(array_map(fn($r) => (int)$r['jumlah'], $item));
$bermasalah = false;
foreach ($item as $it) {
    if ($it['kondisi'] === 'rusak' || (int)$it['jumlah'] > (int)$it['stok_tersedia']) $bermasalah = true;
}

require __DIR__ . '/includes/header.php';
?>
<div class="page-head">
  <div>
    <h4 class="mb-1">Keranjang Peminjaman</h4>
    <p class="text-muted mb-0">Kumpulkan beberapa alat, lalu ajukan sekaligus dengan satu tanggal dan satu keperluan.</p>
  </div>
  <a href="stok.php" class="btn btn-ghost-app btn-sm"><i class="bi bi-plus-lg me-1"></i>Tambah alat lain</a>
</div>

<?php if (!$item): ?>
  <div class="card empty-state">
    <div class="card-body text-center py-5">
      <div class="empty-icon"><i class="bi bi-basket3"></i></div>
      <h5 class="mb-1">Keranjang masih kosong</h5>
      <p class="text-muted mb-3">Pilih alat di menu Stok, lalu tekan Tambah ke keranjang.</p>
      <a href="stok.php" class="btn btn-brand"><i class="bi bi-box-seam me-1"></i>Lihat stok alat</a>
    </div>
  </div>
<?php else: ?>
<div class="row g-4 align-items-start">
  <div class="col-lg-7">
    <div class="card">
      <div class="card-header d-flex justify-content-between align-items-center">
        <span><?= count($item) ?> jenis alat, <?= $totalUnit ?> unit</span>
        <form method="post" data-konfirmasi="Semua alat di keranjang akan dikeluarkan." data-judul="Kosongkan keranjang?" data-tombol="Ya, kosongkan" data-bahaya>
          <?= csrf_field() ?><input type="hidden" name="aksi" value="kosongkan">
          <button class="btn btn-sm btn-link text-danger p-0 text-decoration-none"><i class="bi bi-trash3 me-1"></i>Kosongkan</button>
        </form>
      </div>
      <ul class="cart-list list-unstyled mb-0">
        <?php foreach ($item as $i => $r):
            $ada = !empty($r['gambar']) && preg_match(UPLOAD_PATH_RE, $r['gambar']);
            $masalah = $r['kondisi'] === 'rusak' || (int)$r['jumlah'] > (int)$r['stok_tersedia']; ?>
          <li class="cart-item <?= $masalah ? 'is-problem' : '' ?>" style="--i:<?= $i ?>">
            <div class="cart-thumb">
              <?php if ($ada): ?><img src="<?= e($r['gambar']) ?>" alt=""><?php else: ?><i class="bi bi-heart-pulse"></i><?php endif; ?>
            </div>
            <div class="cart-info">
              <div class="fw-semibold"><?= e($r['nama']) ?></div>
              <div class="small text-muted"><span class="kode-chip"><?= e($r['kode']) ?></span> <?= e($r['kategori']) ?></div>
              <?php if ($masalah): ?>
                <div class="small text-danger mt-1"><i class="bi bi-exclamation-circle me-1"></i><?= $r['kondisi'] === 'rusak' ? 'Alat sedang rusak.' : 'Stok tersisa ' . (int)$r['stok_tersedia'] . ' unit.' ?></div>
              <?php else: ?>
                <div class="small text-muted mt-1">Tersedia <?= (int)$r['stok_tersedia'] ?> unit</div>
              <?php endif; ?>
            </div>
            <form method="post" class="qty" data-qty>
              <?= csrf_field() ?><input type="hidden" name="aksi" value="ubah"><input type="hidden" name="alat_id" value="<?= (int)$r['alat_id'] ?>">
              <button type="button" class="qty-btn" data-step="-1" aria-label="Kurangi"><i class="bi bi-dash"></i></button>
              <input type="number" name="jumlah" value="<?= (int)$r['jumlah'] ?>" min="1" max="<?= max(1, (int)$r['stok_tersedia']) ?>" aria-label="Jumlah">
              <button type="button" class="qty-btn" data-step="1" aria-label="Tambah"><i class="bi bi-plus"></i></button>
            </form>
            <form method="post">
              <?= csrf_field() ?><input type="hidden" name="aksi" value="hapus"><input type="hidden" name="alat_id" value="<?= (int)$r['alat_id'] ?>">
              <button class="btn btn-sm btn-icon-danger" aria-label="Hapus <?= e($r['nama']) ?>"><i class="bi bi-x-lg"></i></button>
            </form>
          </li>
        <?php endforeach; ?>
      </ul>
    </div>
  </div>

  <div class="col-lg-5">
    <form method="post" class="card checkout-card" data-konfirmasi="<?= $totalUnit ?> unit dari <?= count($item) ?> jenis alat akan dikirim ke admin untuk disetujui." data-judul="Ajukan peminjaman?" data-tombol="Ya, ajukan">
      <?= csrf_field() ?>
      <input type="hidden" name="aksi" value="ajukan">
      <div class="card-header">Detail peminjaman</div>
      <div class="card-body">
        <div class="row">
          <div class="col-6 mb-3">
            <label class="form-label" for="tp">Tanggal pinjam</label>
            <input type="date" id="tp" name="tgl_pinjam" class="form-control" min="<?= date('Y-m-d') ?>" value="<?= date('Y-m-d') ?>" required>
          </div>
          <div class="col-6 mb-3">
            <label class="form-label" for="tk">Tanggal kembali</label>
            <input type="date" id="tk" name="tgl_kembali_rencana" class="form-control" min="<?= date('Y-m-d') ?>" value="<?= date('Y-m-d', strtotime('+3 days')) ?>" required>
          </div>
        </div>
        <div class="mb-3">
          <label class="form-label" for="kp">Keperluan</label>
          <textarea id="kp" name="keperluan" class="form-control" rows="3" maxlength="255" placeholder="Contoh: kegiatan cek kesehatan warga" required></textarea>
        </div>
        <div class="summary-line"><span>Jenis alat</span><b><?= count($item) ?></b></div>
        <div class="summary-line"><span>Total unit</span><b><?= $totalUnit ?></b></div>
        <button class="btn btn-brand w-100 mt-3 btn-lg-app" <?= $bermasalah ? 'disabled' : '' ?>>
          <i class="bi bi-send me-1"></i>Ajukan <?= $totalUnit ?> unit
        </button>
        <?php if ($bermasalah): ?>
          <div class="form-text text-danger mt-2">Ada alat yang bermasalah. Perbaiki jumlahnya atau keluarkan dari keranjang.</div>
        <?php endif; ?>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>
<?php
$extraScripts = <<<'JS'
<script>
// Tombol +/- jumlah: kirim otomatis setelah berubah
document.querySelectorAll('[data-qty]').forEach(function (f) {
  const inp = f.querySelector('input[name=jumlah]');
  f.querySelectorAll('[data-step]').forEach(function (b) {
    b.addEventListener('click', function () {
      const baru = Math.min(+inp.max, Math.max(1, (+inp.value || 1) + (+b.dataset.step)));
      if (baru === +inp.value) { f.classList.remove('shake'); void f.offsetWidth; f.classList.add('shake'); return; }
      inp.value = baru; f.submit();
    });
  });
  inp.addEventListener('change', function () { f.submit(); });
});
// Tanggal kembali ikut maju bila tanggal pinjam digeser
const tp = document.getElementById('tp'), tk = document.getElementById('tk');
tp?.addEventListener('change', function () { tk.min = tp.value; if (tk.value < tp.value) tk.value = tp.value; });
</script>
JS;
require __DIR__ . '/includes/footer.php';
?>
