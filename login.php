<?php
require_once __DIR__ . '/includes/functions.php';
if (user()) redirect('dashboard.php');

$error = '';
$email = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $email = strtolower(trim($_POST['email'] ?? ''));
    $pass = $_POST['password'] ?? '';

    $stmt = db()->prepare('SELECT * FROM users WHERE email = ?');
    $stmt->execute([$email]);
    $row = $stmt->fetch();

    if ($row && password_verify($pass, $row['password'])) {
        session_regenerate_id(true);
        $_SESSION['user'] = [
            'id' => (int)$row['id'],
            'nama' => $row['nama'],
            'email' => $row['email'],
            'role' => $row['role'],
            'foto' => $row['foto'] ?? null,
        ];
        redirect('dashboard.php');
    }
    $error = 'Email atau password salah. Periksa lagi, lalu coba masuk.';
}

$pubTitle = 'Masuk - ' . APP_NAME;
require __DIR__ . '/includes/pub_head.php';
?>
<div class="auth">
  <aside class="auth-aside">
    <svg class="auth-ecg" viewBox="0 0 600 120" preserveAspectRatio="none" aria-hidden="true">
      <path class="pub-ecg-line" pathLength="1000" d="M0 60 H150 L175 60 L192 20 L216 100 L238 32 L252 60 H420 L444 60 L460 14 L484 104 L506 30 L520 60 H600" />
    </svg>
    <a class="pub-brand" href="index.php"><i class="bi bi-heart-pulse-fill"></i><?= e(APP_NAME) ?></a>
    <div>
      <h1>Satu pintu masuk untuk peminjam, admin, dan atasan.</h1>
      <p>Masuk dengan email Anda. Sistem mengenali peran akun dan membuka tampilan yang sesuai.</p>
    </div>
  </aside>

  <main class="auth-main">
    <div class="auth-top">
      <a class="auth-back" href="index.php"><i class="bi bi-arrow-left"></i>Kembali ke beranda</a>
      <a class="pub-brand auth-brand-m" href="index.php"><i class="bi bi-heart-pulse-fill"></i><?= e(APP_NAME) ?></a>
    </div>

    <div class="auth-card">
      <h2>Masuk</h2>
      <p class="auth-sub">Gunakan email dan password akun Anda.</p>

      <?php if ($error): ?>
        <div class="alert alert-danger py-2" role="alert"><?= e($error) ?></div>
      <?php endif; ?>
      <?php if ($f = flash()): ?>
        <div class="alert alert-<?= e($f['type']) ?> py-2" role="status"><?= e($f['msg']) ?></div>
      <?php endif; ?>

      <form method="post" autocomplete="on">
        <?= csrf_field() ?>
        <div class="mb-3">
          <label class="form-label" for="email">Email</label>
          <input type="email" id="email" name="email" class="form-control" value="<?= e($email) ?>" required autofocus autocomplete="username">
        </div>
        <div class="mb-4">
          <label class="form-label">Password</label>
          <?= pw_field('password', 'required autocomplete="current-password"') ?>
        </div>
        <button class="btn btn-brand w-100" type="submit">Masuk</button>
      </form>
      <p class="auth-alt">Belum punya akun? <a href="register.php">Daftar sebagai peminjam</a></p>
    </div>
  </main>
</div>
<script src="assets/app.js"></script>
</body>
</html>
