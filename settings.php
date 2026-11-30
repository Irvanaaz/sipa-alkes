<?php
$page = 'settings';
$title = 'Pengaturan';
require_once __DIR__ . '/includes/functions.php';
require_login();

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $lama = $_POST['password_lama'] ?? '';
    $baru = $_POST['password_baru'] ?? '';
    $baru2 = $_POST['password_baru2'] ?? '';

    $st = db()->prepare('SELECT password FROM users WHERE id=?');
    $st->execute([user()['id']]);
    $hash = $st->fetchColumn();

    if (!password_verify($lama, $hash)) $errors[] = 'Password lama salah.';
    if (strlen($baru) < 8) $errors[] = 'Password baru minimal 8 karakter.';
    if ($baru !== $baru2) $errors[] = 'Konfirmasi password baru tidak sama.';
    if ($lama !== '' && $lama === $baru) $errors[] = 'Password baru harus berbeda dari password lama.';

    if (!$errors) {
        $up = db()->prepare('UPDATE users SET password=? WHERE id=?');
        $up->execute([password_hash($baru, PASSWORD_BCRYPT), user()['id']]);
        session_regenerate_id(true);
        flash('success', 'Password berhasil diubah.');
        redirect('settings.php');
    }
}

require __DIR__ . '/includes/header.php';
?>
<h4 class="mb-4">Pengaturan</h4>
<div class="row">
  <div class="col-lg-6">
    <div class="card">
      <div class="card-header"><i class="bi bi-key me-2"></i>Ubah Password</div>
      <div class="card-body">
        <?php foreach ($errors as $er): ?>
          <div class="alert alert-danger py-2 mb-2"><?= e($er) ?></div>
        <?php endforeach; ?>
        <form method="post" autocomplete="off">
          <?= csrf_field() ?>
          <div class="mb-3">
            <label class="form-label">Password lama</label>
            <?= pw_field('password_lama', 'required autocomplete="current-password"') ?>
          </div>
          <div class="mb-3">
            <label class="form-label">Password baru</label>
            <?= pw_field('password_baru', 'minlength="8" required autocomplete="new-password"') ?>
            <div class="form-text">Minimal 8 karakter.</div>
          </div>
          <div class="mb-3">
            <label class="form-label">Ulangi password baru</label>
            <?= pw_field('password_baru2', 'minlength="8" required autocomplete="new-password"') ?>
          </div>
          <button class="btn btn-brand">Simpan Password</button>
        </form>
      </div>
    </div>
  </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
