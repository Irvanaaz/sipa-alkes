<?php
$page = 'stok';
$title = 'Stok Alat';
require_once __DIR__ . '/includes/functions.php';
require_login();

$pdo = db();
$kondisiList = ['baik', 'perlu perawatan', 'rusak'];

// ===== Pratinjau kode otomatis (dipanggil form Tambah/Ubah Alat) =====
if (($_GET['aksi'] ?? '') === 'kode') {
    require_admin();
    header('Content-Type: application/json; charset=utf-8');
    $kat = (string)($_GET['kategori'] ?? '');
    if (!isset(KATEGORI_ALAT[$kat])) {
        http_response_code(400);
        echo json_encode(['error' => 'Kategori tidak valid']);
        exit;
    }
    $kode = null;
    $id = (int)($_GET['id'] ?? 0);
    if ($id > 0) {
        // kategori tidak berubah -> kode lama dipertahankan
        $c = $pdo->prepare('SELECT kategori, kode FROM alat WHERE id=?');
        $c->execute([$id]);
        $lama = $c->fetch();
        if ($lama && $lama['kategori'] === $kat && preg_match('/^' . KATEGORI_ALAT[$kat] . '-\d{3,}$/', $lama['kode'])) {
            $kode = $lama['kode'];
        }
    }
    echo json_encode(['kode' => $kode ?? kode_berikutnya($pdo, $kat)]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_admin();
    csrf_check();
    $aksi = $_POST['aksi'] ?? '';

    if ($aksi === 'simpan') {
        $id = (int)($_POST['id'] ?? 0);
        $nama = trim($_POST['nama'] ?? '');
        $kategori = trim($_POST['kategori'] ?? '');
        $stok = (int)($_POST['stok_total'] ?? 0);
        $kondisi = $_POST['kondisi'] ?? 'baik';
        $ket = trim($_POST['keterangan'] ?? '');
        $hapusGambar = !empty($_POST['hapus_gambar']);

        if ($nama === '' || !isset(KATEGORI_ALAT[$kategori]) || $stok < 0 || !in_array($kondisi, $kondisiList, true)) {
            flash('danger', 'Data tidak lengkap atau tidak valid.');
            redirect('stok.php');
        }

        $gambarLama = null;
        $dipinjam = 0;
        $lama = null;
        if ($id > 0) {
            $g = $pdo->prepare('SELECT gambar, kategori, kode FROM alat WHERE id=?');
            $g->execute([$id]);
            $lama = $g->fetch();
            if (!$lama) {
                flash('danger', 'Alat tidak ditemukan.');
                redirect('stok.php');
            }
            $gambarLama = $lama['gambar'] ?: null;

            // stok_tersedia disesuaikan: total baru dikurangi unit yang sedang dipinjam
            $pakai = $pdo->prepare("SELECT COALESCE(SUM(jumlah),0) FROM peminjaman WHERE alat_id=? AND status IN ('dipinjam','diajukan_kembali')");
            $pakai->execute([$id]);
            $dipinjam = (int)$pakai->fetchColumn();
            if ($stok < $dipinjam) {
                flash('danger', "Stok total tidak boleh kurang dari jumlah yang sedang dipinjam ($dipinjam unit).");
                redirect('stok.php');
            }
        }

        [$gambarBaru, $errUp] = upload_gambar('gambar', 'alat', 'a_');
        if ($errUp) {
            flash('danger', $errUp);
            redirect('stok.php');
        }

        try {
            $tersimpan = false;
            for ($i = 0; $i < 5 && !$tersimpan; $i++) {
                try {
                    if ($id > 0) {
                        // kategori sama -> kode tetap; kategori diganti -> kode baru sesuai kategori
                        $kode = ($lama['kategori'] === $kategori && preg_match('/^' . KATEGORI_ALAT[$kategori] . '-\d{3,}$/', $lama['kode']))
                            ? $lama['kode'] : kode_berikutnya($pdo, $kategori);
                        $gambar = $gambarBaru ?? ($hapusGambar ? null : $gambarLama);
                        $up = $pdo->prepare('UPDATE alat SET kode=?, nama=?, kategori=?, stok_total=?, stok_tersedia=?, kondisi=?, keterangan=?, gambar=? WHERE id=?');
                        $up->execute([$kode, $nama, $kategori, $stok, $stok - $dipinjam, $kondisi, $ket ?: null, $gambar, $id]);
                        if ($gambar !== $gambarLama) hapus_file($gambarLama);
                        flash('success', "Data alat diperbarui (kode $kode).");
                    } else {
                        $kode = kode_berikutnya($pdo, $kategori);
                        $ins = $pdo->prepare('INSERT INTO alat (kode, nama, kategori, stok_total, stok_tersedia, kondisi, keterangan, gambar) VALUES (?,?,?,?,?,?,?,?)');
                        $ins->execute([$kode, $nama, $kategori, $stok, $stok, $kondisi, $ket ?: null, $gambarBaru]);
                        flash('success', "Alat baru ditambahkan dengan kode $kode.");
                    }
                    $tersimpan = true;
                } catch (PDOException $ex) {
                    // 23000 = kode bentrok (dua admin menyimpan bersamaan) -> hitung ulang dan coba lagi
                    if ($ex->getCode() !== '23000') throw $ex;
                }
            }
            if (!$tersimpan) throw new RuntimeException('Kode bentrok');
        } catch (Throwable $ex) {
            hapus_file($gambarBaru); // batalkan file yang sudah terunggah
            flash('danger', 'Gagal menyimpan data. Coba lagi.');
        }
        redirect('stok.php');
    }

    if ($aksi === 'hapus') {
        $id = (int)($_POST['id'] ?? 0);
        $aktif = $pdo->prepare("SELECT COUNT(*) FROM peminjaman WHERE alat_id=? AND status IN ('menunggu','menunggu_atasan','disetujui','dipinjam','diajukan_kembali')");
        $aktif->execute([$id]);
        if ($aktif->fetchColumn() > 0) {
            flash('danger', 'Alat tidak dapat dihapus karena masih ada peminjaman aktif.');
        } else {
            $g = $pdo->prepare('SELECT gambar FROM alat WHERE id=?');
            $g->execute([$id]);
            $gambar = $g->fetchColumn() ?: null;
            $pdo->prepare('DELETE FROM alat WHERE id=?')->execute([$id]);
            hapus_file($gambar);
            flash('success', 'Alat dihapus.');
        }
        redirect('stok.php');
    }
    redirect('stok.php');
}

$q = trim($_GET['q'] ?? '');
$rows = $pdo->query('SELECT * FROM alat ORDER BY nama')->fetchAll();

$extraScripts = <<<'JS'
<script>
(function () {
  const input = document.getElementById('cariAlat');
  const info = document.getElementById('cariInfo');
  const kosong = document.getElementById('alatKosong');
  const kartu = Array.from(document.querySelectorAll('[data-cari]'));

  function terapkan() {
    const kata = input.value.toLowerCase().split(/\s+/).filter(Boolean);
    let cocok = 0;
    kartu.forEach(function (k) {
      const teks = k.dataset.cari.toLowerCase();
      const ok = kata.every(function (w) { return teks.includes(w); });
      k.classList.toggle('d-none', !ok);
      if (ok) cocok++;
    });
    kosong.classList.toggle('d-none', cocok > 0);
    info.textContent = kata.length ? cocok + ' dari ' + kartu.length + ' alat' : kartu.length + ' alat';

    const url = new URL(location.href);
    if (kata.length) url.searchParams.set('q', input.value.trim()); else url.searchParams.delete('q');
    history.replaceState(null, '', url);
  }

  input.addEventListener('input', terapkan);
  input.addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });
  terapkan();
})();
</script>
JS;

require __DIR__ . '/includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
  <div>
    <h4 class="mb-0">Stok Alat Kesehatan</h4>
    <div class="small text-muted" id="cariInfo" aria-live="polite"></div>
  </div>
  <div class="d-flex gap-2">
    <div class="search-box">
      <i class="bi bi-search"></i>
      <input type="search" id="cariAlat" class="form-control form-control-sm" placeholder="Cari nama, kode, atau kategori..." value="<?= e($q) ?>" autocomplete="off" aria-label="Cari alat">
    </div>
    <?php if (is_admin()): ?>
      <button class="btn btn-brand btn-sm" data-bs-toggle="modal" data-bs-target="#modalAlat" data-mode="tambah"><i class="bi bi-plus-lg me-1"></i>Tambah Alat</button>
    <?php endif; ?>
  </div>
</div>

<div class="row row-cols-1 row-cols-sm-2 row-cols-xl-3 row-cols-xxl-4 g-3">
  <?php foreach ($rows as $idx => $r):
      $kb = ['baik' => 'success', 'perlu perawatan' => 'warning text-dark', 'rusak' => 'danger'][$r['kondisi']] ?? 'secondary';
      $tersedia = (int)$r['stok_tersedia'];
      $total = max(1, (int)$r['stok_total']);
      $persen = (int)round($tersedia / $total * 100);
      $bisaPinjam = $tersedia > 0 && $r['kondisi'] !== 'rusak';
      $ada = !empty($r['gambar']) && preg_match(UPLOAD_PATH_RE, $r['gambar']); ?>
    <div class="col" style="--i:<?= min($idx, 11) ?>" data-cari="<?= e($r['nama'] . ' ' . $r['kode'] . ' ' . $r['kategori'] . ' ' . $r['keterangan']) ?>">
      <div class="card alat-card h-100">
        <div class="position-relative">
          <?php if ($ada): ?>
            <img src="<?= e($r['gambar']) ?>" alt="<?= e($r['nama']) ?>" class="alat-img" loading="lazy">
          <?php else: ?>
            <div class="alat-ph"><i class="bi bi-heart-pulse"></i></div>
          <?php endif; ?>
          <span class="badge bg-<?= $kb ?> alat-badge"><?= e(ucfirst($r['kondisi'])) ?></span>
        </div>
        <div class="card-body d-flex flex-column">
          <h6 class="mb-0"><?= e($r['nama']) ?></h6>
          <div class="small text-muted mb-2"><code><?= e($r['kode']) ?></code> · <?= e($r['kategori']) ?></div>
          <?php if ($r['keterangan']): ?><p class="small text-muted mb-2"><?= e($r['keterangan']) ?></p><?php endif; ?>
          <div class="mt-auto">
            <div class="d-flex justify-content-between small mb-1">
              <span>Tersedia</span>
              <span class="fw-semibold <?= $tersedia === 0 ? 'text-danger' : '' ?>"><?= $tersedia ?> / <?= (int)$r['stok_total'] ?></span>
            </div>
            <div class="progress mb-3" style="height:6px">
              <div class="progress-bar <?= $persen <= 25 ? 'bg-danger' : ($persen <= 50 ? 'bg-warning' : 'bg-success') ?>" style="width:<?= $persen ?>%"></div>
            </div>
            <?php if (is_admin()): ?>
              <div class="d-flex gap-2">
                <button class="btn btn-sm btn-outline-primary flex-fill" data-bs-toggle="modal" data-bs-target="#modalAlat" data-mode="ubah"
                  data-id="<?= (int)$r['id'] ?>" data-kode="<?= e($r['kode']) ?>" data-nama="<?= e($r['nama']) ?>"
                  data-kategori="<?= e($r['kategori']) ?>" data-stok="<?= (int)$r['stok_total'] ?>"
                  data-kondisi="<?= e($r['kondisi']) ?>" data-ket="<?= e($r['keterangan']) ?>"
                  data-gambar="<?= $ada ? e($r['gambar']) : '' ?>"><i class="bi bi-pencil me-1"></i>Ubah</button>
                <form method="post" data-konfirmasi="<?= e($r['nama']) ?> akan dihapus permanen dari daftar alat." data-judul="Hapus alat ini?" data-tombol="Ya, hapus" data-bahaya>
                  <?= csrf_field() ?>
                  <input type="hidden" name="aksi" value="hapus">
                  <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                  <button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button>
                </form>
              </div>
            <?php elseif ($bisaPinjam): ?>
              <form method="post" action="keranjang.php" class="add-cart" data-add-cart data-nama="<?= e($r['nama']) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="aksi" value="tambah">
                <input type="hidden" name="alat_id" value="<?= (int)$r['id'] ?>">
                <div class="qty qty-sm" data-qty-local>
                  <button type="button" class="qty-btn" data-step="-1" aria-label="Kurangi"><i class="bi bi-dash"></i></button>
                  <input type="number" name="jumlah" value="1" min="1" max="<?= $tersedia ?>" aria-label="Jumlah">
                  <button type="button" class="qty-btn" data-step="1" aria-label="Tambah"><i class="bi bi-plus"></i></button>
                </div>
                <button class="btn btn-sm btn-brand flex-fill btn-cart"><i class="bi bi-basket3 me-1"></i>Tambah ke keranjang</button>
              </form>
            <?php else: ?>
              <button class="btn btn-sm btn-light w-100" disabled>Tidak tersedia</button>
            <?php endif; ?>
          </div>
        </div>
      </div>
    </div>
  <?php endforeach; ?>
</div>
<div class="card d-none" id="alatKosong"><div class="card-body text-center text-muted py-5">
  <i class="bi bi-search fs-2 d-block mb-2 opacity-50"></i>Alat tidak ditemukan.
</div></div>

<?php if (is_admin()): ?>
<div class="modal fade" id="modalAlat" tabindex="-1">
  <div class="modal-dialog">
    <form method="post" enctype="multipart/form-data" class="modal-content">
      <?= csrf_field() ?>
      <input type="hidden" name="aksi" value="simpan">
      <input type="hidden" name="id" id="fId" value="0">
      <div class="modal-header"><h5 class="modal-title" id="fJudul">Tambah Alat</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <div class="mb-3">
          <label class="form-label">Gambar alat</label>
          <div class="rounded overflow-hidden mb-2" style="max-width:260px">
            <img id="fPreview" class="alat-img d-none" alt="Pratinjau">
            <div id="fPlaceholder" class="alat-ph"><i class="bi bi-image"></i></div>
          </div>
          <input type="file" name="gambar" id="fGambar" class="form-control form-control-sm" accept="image/jpeg,image/png,image/webp" data-preview="#fPreview" data-placeholder="#fPlaceholder">
          <div class="form-text">JPG, PNG, atau WEBP. Maksimal 2 MB.</div>
          <div class="form-check mt-2 d-none" id="fHapusWrap">
            <input class="form-check-input" type="checkbox" name="hapus_gambar" value="1" id="fHapus">
            <label class="form-check-label small" for="fHapus">Hapus gambar saat ini</label>
          </div>
        </div>
        <div class="row">
          <div class="col-5 mb-3"><label class="form-label">Kode <span class="text-muted small">(otomatis)</span></label>
            <input id="fKode" class="form-control kode-auto" readonly tabindex="-1" placeholder="Pilih kategori"></div>
          <div class="col-7 mb-3"><label class="form-label">Kategori</label>
            <select name="kategori" id="fKategori" class="form-select" required>
              <option value="" disabled selected>Pilih kategori...</option>
              <?php foreach (KATEGORI_ALAT as $nm => $pf): ?><option value="<?= e($nm) ?>"><?= e($nm) ?></option><?php endforeach; ?>
            </select></div>
          <div class="col-12 form-text mb-3 d-none" id="fKodeInfo"></div>
        </div>
        <div class="mb-3"><label class="form-label">Nama alat</label><input name="nama" id="fNama" class="form-control" required></div>
        <div class="row">
          <div class="col-6 mb-3"><label class="form-label">Stok total</label><input type="number" min="0" name="stok_total" id="fStok" class="form-control" required></div>
          <div class="col-6 mb-3"><label class="form-label">Kondisi</label>
            <select name="kondisi" id="fKondisi" class="form-select">
              <?php foreach ($kondisiList as $k): ?><option value="<?= e($k) ?>"><?= e(ucfirst($k)) ?></option><?php endforeach; ?>
            </select>
          </div>
        </div>
        <div class="mb-0"><label class="form-label">Keterangan</label><textarea name="keterangan" id="fKet" class="form-control" rows="2"></textarea></div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
        <button class="btn btn-brand">Simpan</button>
      </div>
    </form>
  </div>
</div>
<?php
$extraScripts .= <<<'JS'
<script>
let modalKodeAsli = '', modalKategoriAsli = '', modalId = 0;
document.getElementById('fKategori').addEventListener('change', async function () {
  const kode = document.getElementById('fKode'), info = document.getElementById('fKodeInfo');
  kode.value = '...';
  try {
    const r = await fetch('stok.php?aksi=kode&kategori=' + encodeURIComponent(this.value) + '&id=' + modalId, { credentials: 'same-origin' });
    const d = await r.json();
    if (!r.ok || !d.kode) throw new Error();
    kode.value = d.kode;
    const berubah = modalId > 0 && this.value !== modalKategoriAsli;
    info.textContent = berubah ? 'Kategori diganti, kode berubah dari ' + modalKodeAsli + ' menjadi ' + d.kode + '.' : '';
    info.classList.toggle('d-none', !berubah);
  } catch (err) {
    kode.value = '';
    kode.placeholder = 'Gagal memuat kode';
  }
});
document.getElementById('modalAlat').addEventListener('show.bs.modal', function (ev) {
  const b = ev.relatedTarget, ubah = b.dataset.mode === 'ubah';
  document.getElementById('fJudul').textContent = ubah ? 'Ubah Alat' : 'Tambah Alat';
  document.getElementById('fId').value = ubah ? b.dataset.id : 0;
  document.getElementById('fNama').value = ubah ? b.dataset.nama : '';
  document.getElementById('fKategori').value = ubah ? b.dataset.kategori : '';
  document.getElementById('fKode').value = ubah ? b.dataset.kode : '';
  document.getElementById('fKode').placeholder = 'Pilih kategori';
  document.getElementById('fKodeInfo').classList.add('d-none');
  modalKodeAsli = ubah ? b.dataset.kode : '';
  modalKategoriAsli = ubah ? b.dataset.kategori : '';
  modalId = ubah ? b.dataset.id : 0;
  document.getElementById('fStok').value = ubah ? b.dataset.stok : 1;
  document.getElementById('fKondisi').value = ubah ? b.dataset.kondisi : 'baik';
  document.getElementById('fKet').value = ubah ? b.dataset.ket : '';

  const gambar = ubah ? b.dataset.gambar : '';
  const img = document.getElementById('fPreview'), ph = document.getElementById('fPlaceholder');
  document.getElementById('fGambar').value = '';
  document.getElementById('fHapus').checked = false;
  document.getElementById('fHapusWrap').classList.toggle('d-none', !gambar);
  if (gambar) { img.src = gambar; img.classList.remove('d-none'); ph.classList.add('d-none'); }
  else { img.removeAttribute('src'); img.classList.add('d-none'); ph.classList.remove('d-none'); }
});
</script>
JS;
endif;
require __DIR__ . '/includes/footer.php';
?>
