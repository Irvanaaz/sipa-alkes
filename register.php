<?php
require_once __DIR__ . '/includes/functions.php';
if (user()) redirect('dashboard.php');

$errors = [];
$old = ['nama' => '', 'email' => '', 'telepon' => '', 'instansi' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    foreach ($old as $k => $_) $old[$k] = trim($_POST[$k] ?? '');
    $old['email'] = strtolower($old['email']);
    $pass = $_POST['password'] ?? '';
    $pass2 = $_POST['password2'] ?? '';

    if ($old['nama'] === '') $errors[] = 'Nama wajib diisi.';
    if (!filter_var($old['email'], FILTER_VALIDATE_EMAIL)) $errors[] = 'Format email tidak valid.';
    if ($old['email'] === strtolower(ADMIN_EMAIL)) $errors[] = 'Email ini tidak dapat didaftarkan sebagai peminjam.';
    if (strlen($pass) < 8) $errors[] = 'Password minimal 8 karakter.';
    if ($pass !== $pass2) $errors[] = 'Konfirmasi password tidak sama.';

    if (!$errors) {
        $cek = db()->prepare('SELECT id FROM users WHERE email = ?');
        $cek->execute([$old['email']]);
        if ($cek->fetch()) $errors[] = 'Email sudah terdaftar.';
    }

    if (!$errors) {
        $ins = db()->prepare('INSERT INTO users (nama, email, password, role, telepon, instansi) VALUES (?,?,?,?,?,?)');
        $ins->execute([
            $old['nama'], $old['email'], password_hash($pass, PASSWORD_BCRYPT),
            'peminjam', $old['telepon'] ?: null, $old['instansi'] ?: null,
        ]);
        flash('success', 'Pendaftaran berhasil. Silakan masuk.');
        redirect('login.php');
    }
}
$pubTitle = 'Daftar - ' . APP_NAME;
require __DIR__ . '/includes/pub_head.php';
?>
<div class="auth">
  <aside class="auth-aside">
    <svg class="auth-ecg" viewBox="0 0 600 120" preserveAspectRatio="none" aria-hidden="true">
      <path class="pub-ecg-line" pathLength="1000" d="M0 60 H150 L175 60 L192 20 L216 100 L238 32 L252 60 H420 L444 60 L460 14 L484 104 L506 30 L520 60 H600" />
    </svg>
    <a class="pub-brand" href="index.php"><i class="bi bi-heart-pulse-fill"></i><?= e(APP_NAME) ?></a>
    <div>
      <h1>Daftar sekali, pinjam alat kapan saja dibutuhkan.</h1>
      <p>Setelah mendaftar, Anda bisa melihat stok, mengajukan peminjaman, dan memantau statusnya.</p>
    </div>
  </aside>

  <main class="auth-main">
    <div class="auth-top">
      <a class="auth-back" href="index.php"><i class="bi bi-arrow-left"></i>Kembali ke beranda</a>
      <a class="pub-brand auth-brand-m" href="index.php"><i class="bi bi-heart-pulse-fill"></i><?= e(APP_NAME) ?></a>
    </div>

    <div class="auth-card wide">
      <h2>Daftar sebagai peminjam</h2>
      <p class="auth-sub">Isi data berikut untuk membuat akun.</p>

      <?php foreach ($errors as $er): ?>
        <div class="alert alert-danger py-2 mb-2" role="alert"><?= e($er) ?></div>
      <?php endforeach; ?>

      <form method="post" class="mt-3">
        <?= csrf_field() ?>
        <div class="mb-3">
          <label class="form-label" for="nama">Nama lengkap</label>
          <input id="nama" name="nama" class="form-control" value="<?= e($old['nama']) ?>" required autofocus autocomplete="name">
        </div>
        <div class="mb-3">
          <label class="form-label" for="email">Email</label>
          <input type="email" id="email" name="email" class="form-control" value="<?= e($old['email']) ?>" required autocomplete="email">
        </div>
        <div class="row">
          <div class="col-md-6 mb-3">
            <label class="form-label" for="telepon">No. telepon</label>
            <input id="telepon" name="telepon" class="form-control" value="<?= e($old['telepon']) ?>" autocomplete="tel">
          </div>
          <div class="col-md-6 mb-3">
            <label class="form-label" for="instansi">Instansi</label>
            <input id="instansi" name="instansi" class="form-control" value="<?= e($old['instansi']) ?>">
          </div>
        </div>
        <div class="mb-3">
          <label class="form-label">Password</label>
          <?= pw_field('password', 'minlength="8" required autocomplete="new-password"') ?>
          <div class="form-text">Minimal 8 karakter.</div>
        </div>
        <div class="mb-4">
          <label class="form-label">Ulangi password</label>
          <?= pw_field('password2', 'minlength="8" required autocomplete="new-password"') ?>
        </div>
        <button class="btn btn-brand w-100" type="submit">Daftar</button>
      </form>
      <p class="auth-alt">Sudah punya akun? <a href="login.php">Masuk</a></p>
    </div>
  </main>
</div>
<script src="assets/app.js"></script>
</body>
</html>
