<?php
require_once __DIR__ . '/functions.php';
require_login();
$u = user();
$page = $page ?? '';
$title = $title ?? APP_NAME;

// [tautan, ikon, label, peran yang boleh melihat menu]
$menu = [
    'dashboard' => ['dashboard.php', 'bi-speedometer2', 'Dashboard', ['admin', 'atasan', 'peminjam']],
    'persetujuan' => ['persetujuan.php', 'bi-patch-check', 'Persetujuan', ['atasan']],
    'pengajuan' => ['pengajuan.php', 'bi-file-earmark-plus', 'Pengajuan', ['admin', 'peminjam']],
    'stok' => ['stok.php', 'bi-box-seam', 'Stok', ['admin', 'peminjam']],
    'keranjang' => ['keranjang.php', 'bi-basket3', 'Keranjang', ['peminjam']],
    'pengembalian' => ['pengembalian.php', 'bi-arrow-return-left', 'Pengembalian', ['admin', 'peminjam']],
    'invoice' => ['invoice.php', 'bi-receipt', 'Invoice', ['admin', 'atasan', 'peminjam']],
    'database' => ['database.php', 'bi-database', 'Database', ['admin']],
    'laporan' => ['laporan.php', 'bi-file-earmark-text', 'Laporan', ['admin']],
];
$flash = flash();
$jumlahKeranjang = is_peminjam() ? keranjang_jumlah(db(), (int)$u['id']) : 0;
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> - <?= e(APP_NAME) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,500..800&family=Figtree:wght@400..700&display=swap" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<link href="assets/style.css" rel="stylesheet">
</head>
<body class="app" data-role="<?= e($u['role']) ?>" data-uid="<?= (int)$u['id'] ?>" data-csrf="<?= e(csrf_token()) ?>">
<nav class="navbar topbar fixed-top">
  <div class="container-fluid">
    <div class="d-flex align-items-center gap-2">
      <button class="btn btn-sm btn-glass d-lg-none" type="button" data-bs-toggle="offcanvas" data-bs-target="#sidebar" aria-label="Menu">
        <i class="bi bi-list fs-5"></i>
      </button>
      <a class="navbar-brand fw-semibold text-white mb-0 brand-link" href="dashboard.php"><i class="bi bi-heart-pulse-fill me-2 brand-beat"></i><?= e(APP_NAME) ?></a>
    </div>

    <div class="d-flex align-items-center gap-1 gap-sm-2">
      <?php if (is_peminjam()): ?>
        <a href="keranjang.php" class="icon-btn" id="cartBtn" aria-label="Keranjang" title="Keranjang">
          <i class="bi bi-basket3"></i>
          <span class="icon-badge <?= $jumlahKeranjang ? '' : 'd-none' ?>" id="cartBadge"><?= $jumlahKeranjang ?></span>
        </a>
      <?php endif; ?>

      <div class="dropdown">
        <button class="icon-btn" id="bellBtn" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false" aria-label="Notifikasi" title="Notifikasi">
          <i class="bi bi-bell" id="bellIcon"></i>
          <span class="icon-badge d-none" id="bellBadge">0</span>
        </button>
        <div class="dropdown-menu dropdown-menu-end notif-menu shadow">
          <div class="notif-head">
            <strong>Notifikasi</strong>
            <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none" id="notifReadAll">Tandai semua dibaca</button>
          </div>
          <ul class="notif-list list-unstyled mb-0" id="notifList">
            <li class="notif-empty">Memuat...</li>
          </ul>
        </div>
      </div>

      <div class="dropdown">
        <a href="#" class="d-flex align-items-center text-white text-decoration-none dropdown-toggle ms-1" data-bs-toggle="dropdown" aria-expanded="false">
          <span class="me-2"><?= avatar($u['foto'] ?? null, $u['nama'], 34) ?></span>
          <span class="d-none d-sm-inline text-start lh-sm">
            <span class="d-block small fw-semibold"><?= e($u['nama']) ?></span>
            <span class="d-block" style="font-size:.72rem;opacity:.8"><?= e(peran_label()) ?></span>
          </span>
        </a>
        <ul class="dropdown-menu dropdown-menu-end shadow">
          <li><a class="dropdown-item" href="profile.php"><i class="bi bi-person me-2"></i>Profil</a></li>
          <li><a class="dropdown-item" href="settings.php"><i class="bi bi-gear me-2"></i>Pengaturan</a></li>
          <li><hr class="dropdown-divider"></li>
          <li><a class="dropdown-item text-danger" href="logout.php"><i class="bi bi-box-arrow-right me-2"></i>Keluar</a></li>
        </ul>
      </div>
    </div>
  </div>
</nav>

<div class="offcanvas-lg offcanvas-start sidebar" tabindex="-1" id="sidebar">
  <div class="offcanvas-header d-lg-none">
    <h6 class="offcanvas-title"><?= e(APP_NAME) ?></h6>
    <button type="button" class="btn-close" data-bs-dismiss="offcanvas" data-bs-target="#sidebar"></button>
  </div>
  <div class="offcanvas-body flex-column p-0">
    <ul class="nav flex-column w-100 p-2">
      <?php foreach ($menu as $key => [$href, $icon, $label, $peran]):
          if (!in_array($u['role'], $peran, true)) continue; ?>
        <li class="nav-item">
          <a class="nav-link <?= $page === $key ? 'active' : '' ?>" href="<?= $href ?>" title="<?= e($label) ?>">
            <i class="bi <?= $icon ?>"></i><span class="nav-label"><?= e($label) ?></span>
            <?php if ((is_admin() && in_array($key, ['pengajuan', 'pengembalian'], true)) || (is_atasan() && $key === 'persetujuan')): ?>
              <span class="nav-badge d-none" data-badge="<?= $key ?>">0</span>
            <?php endif; ?>
          </a>
        </li>
      <?php endforeach; ?>
    </ul>
  </div>
</div>

<div class="toast-stack" id="toastStack" aria-live="polite" aria-atomic="false"></div>

<main class="content">
  <?php if ($flash): ?>
    <?php if ($flash['type'] === 'success'): ?>
      <div id="flashSukses" data-msg="<?= e($flash['msg']) ?>" hidden></div>
    <?php else: ?>
      <div class="alert alert-<?= e($flash['type']) ?> alert-dismissible fade show" role="alert">
        <?= e($flash['msg']) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
      </div>
    <?php endif; ?>
  <?php endif; ?>
