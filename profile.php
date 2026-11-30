<?php
$page = 'profile';
$title = 'Profil';
require_once __DIR__ . '/includes/functions.php';
require_login();

$uid = user()['id'];
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $aksi = $_POST['aksi'] ?? 'data';

    $st = $pdo->prepare('SELECT foto FROM users WHERE id=?');
    $st->execute([$uid]);
    $fotoLama = $st->fetchColumn() ?: null;

    if ($aksi === 'data') {
        $nama = trim($_POST['nama'] ?? '');
        $telepon = trim($_POST['telepon'] ?? '');
        $instansi = trim($_POST['instansi'] ?? '');
        if ($nama === '') {
            flash('danger', 'Nama wajib diisi.');
        } else {
            $pdo->prepare('UPDATE users SET nama=?, telepon=?, instansi=? WHERE id=?')
                ->execute([$nama, $telepon ?: null, $instansi ?: null, $uid]);
            $_SESSION['user']['nama'] = $nama;
            flash('success', 'Profil berhasil diperbarui.');
        }
    } elseif ($aksi === 'foto') {
        [$path, $err] = upload_gambar('foto', 'foto', 'u' . $uid . '_');
        if ($err) {
            flash('danger', $err);
        } elseif (!$path) {
            flash('danger', 'Pilih gambar terlebih dahulu.');
        } else {
            $pdo->prepare('UPDATE users SET foto=? WHERE id=?')->execute([$path, $uid]);
            hapus_file($fotoLama);
            $_SESSION['user']['foto'] = $path;
            flash('success', 'Foto profil berhasil diperbarui.');
        }
    } elseif ($aksi === 'hapus_foto') {
        $pdo->prepare('UPDATE users SET foto=NULL WHERE id=?')->execute([$uid]);
        hapus_file($fotoLama);
        $_SESSION['user']['foto'] = null;
        flash('success', 'Foto profil dihapus.');
    }
    redirect('profile.php');
}

$st = $pdo->prepare('SELECT * FROM users WHERE id=?');
$st->execute([$uid]);
$me = $st->fetch();

require __DIR__ . '/includes/header.php';
?>
<h4 class="mb-4">Profil Saya</h4>
<div class="row g-4">
  <div class="col-lg-4">
    <div class="card text-center">
      <div class="card-body py-4">
        <div class="mb-3 d-flex justify-content-center"><?= avatar($me['foto'], $me['nama'], 110, true) ?></div>
        <h5 class="mb-1"><?= e($me['nama']) ?></h5>
        <p class="text-muted mb-2"><?= e($me['email']) ?></p>
        <span class="badge bg-<?= ['admin' => 'danger', 'atasan' => 'success'][$me['role']] ?? 'primary' ?>"><?= e(peran_label($me['role'])) ?></span>
        <p class="small text-muted mt-3 mb-3">Terdaftar sejak <?= e(tgl($me['created_at'])) ?></p>

        <hr>
        <form method="post" enctype="multipart/form-data" class="text-start">
          <?= csrf_field() ?>
          <input type="hidden" name="aksi" value="foto">
          <label class="form-label small mb-1">Ganti foto profil</label>
          <input type="file" name="foto" class="form-control form-control-sm mb-2" accept="image/jpeg,image/png,image/webp" data-preview="#fotoPreview" required>
          <img id="fotoPreview" class="d-none rounded mb-2" alt="Pratinjau" style="max-width:100%;max-height:160px;object-fit:cover">
          <div class="form-text mb-2">JPG, PNG, atau WEBP. Maksimal 2 MB.</div>
          <button class="btn btn-brand btn-sm w-100"><i class="bi bi-upload me-1"></i>Unggah Foto</button>
        </form>
        <?php if ($me['foto']): ?>
          <form method="post" class="mt-2" data-konfirmasi="Foto profil akan dihapus." data-judul="Hapus foto profil?" data-tombol="Ya, hapus" data-bahaya>
            <?= csrf_field() ?>
            <input type="hidden" name="aksi" value="hapus_foto">
            <button class="btn btn-outline-danger btn-sm w-100"><i class="bi bi-trash me-1"></i>Hapus Foto</button>
          </form>
        <?php endif; ?>
      </div>
    </div>
  </div>
  <div class="col-lg-8">
    <div class="card">
      <div class="card-header">Ubah Data Profil</div>
      <div class="card-body">
        <form method="post">
          <?= csrf_field() ?>
          <input type="hidden" name="aksi" value="data">
          <div class="mb-3">
            <label class="form-label">Email</label>
            <input class="form-control" value="<?= e($me['email']) ?>" disabled>
          </div>
          <div class="mb-3">
            <label class="form-label">Nama lengkap</label>
            <input name="nama" class="form-control" value="<?= e($me['nama']) ?>" required>
          </div>
          <div class="row">
            <div class="col-md-6 mb-3">
              <label class="form-label">No. telepon</label>
              <input name="telepon" class="form-control" value="<?= e($me['telepon']) ?>">
            </div>
            <div class="col-md-6 mb-3">
              <label class="form-label">Instansi</label>
              <input name="instansi" class="form-control" value="<?= e($me['instansi']) ?>">
            </div>
          </div>
          <button class="btn btn-brand">Simpan Perubahan</button>
        </form>
      </div>
    </div>
  </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
