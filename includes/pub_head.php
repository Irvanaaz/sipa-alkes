<?php
// Kepala halaman publik (beranda, masuk, daftar). Isi $pubTitle sebelum memanggil file ini.
$pubTitle = $pubTitle ?? APP_NAME;
$pubDesc = $pubDesc ?? 'Sistem peminjaman alat kesehatan: cek stok, ajukan peminjaman, dan kembalikan alat dari satu tempat.';
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<script>document.documentElement.classList.add('js')</script>
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($pubTitle) ?></title>
<meta name="description" content="<?= e($pubDesc) ?>">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,500..800&family=Figtree:wght@400..700&display=swap" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<link href="assets/style.css" rel="stylesheet">
<link href="assets/landing.css" rel="stylesheet">
</head>
<body class="pub">
