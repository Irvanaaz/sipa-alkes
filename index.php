<?php
// Beranda publik. Data stok hanya dibaca (tanpa data pribadi) dan halaman tetap tampil walau MySQL mati.
require_once __DIR__ . '/includes/functions.php';

$masuk = user() !== null;
$ikonKategori = [
    'Alat Kesehatan Diagnostik'         => 'bi-activity',
    'Alat Kesehatan Terapi & Perawatan' => 'bi-bandaid',
    'Alat Bedah'                        => 'bi-scissors',
    'Alat Sterilisasi & Kebersihan'     => 'bi-shield-check',
    'Alat Kesehatan Laboratorium'       => 'bi-eyedropper',
    'Alat Monitoring Pasien'            => 'bi-heart-pulse',
    'Alat Kesehatan Umum'               => 'bi-hospital',
];

$data = ['ok' => false, 'jenis' => 0, 'tersedia' => 0, 'kat' => [], 'pilihan' => [], 'baru' => []];
if ($pdo = db_opsional()) {
    try {
        $kolom = 'id, kode, nama, kategori, stok_total, stok_tersedia, kondisi, gambar';
        $tot = $pdo->query('SELECT COUNT(*) AS jenis, COALESCE(SUM(stok_tersedia),0) AS tersedia FROM alat')->fetch();
        $data['jenis'] = (int)$tot['jenis'];
        $data['tersedia'] = (int)$tot['tersedia'];
        foreach ($pdo->query('SELECT kategori, COUNT(*) AS jenis, COALESCE(SUM(stok_tersedia),0) AS tersedia FROM alat GROUP BY kategori') as $r) {
            $data['kat'][$r['kategori']] = $r;
        }
        $data['pilihan'] = $pdo->query(
            "SELECT $kolom FROM alat WHERE kondisi <> 'rusak'
             ORDER BY (gambar IS NULL OR gambar = '') ASC, stok_tersedia DESC, id DESC LIMIT 6"
        )->fetchAll();
        $data['baru'] = $pdo->query("SELECT $kolom FROM alat WHERE kondisi <> 'rusak' ORDER BY id DESC LIMIT 4")->fetchAll();
        $data['ok'] = true;
    } catch (Throwable $e) {
        $data['ok'] = false; // mis. database lama belum dimigrasi: buka dashboard sekali, lalu muat ulang
    }
}

function pub_thumb(array $a, string $kelas = 'thumb'): string {
    if (!empty($a['gambar']) && preg_match(UPLOAD_PATH_RE, $a['gambar'])) {
        return '<img class="' . $kelas . '" src="' . e($a['gambar']) . '" alt="' . e($a['nama']) . '" loading="lazy">';
    }
    return '<span class="' . $kelas . '" aria-hidden="true"><i class="bi bi-heart-pulse"></i></span>';
}

function pub_level(array $a): string {
    $t = max(1, (int)$a['stok_total']);
    $p = (int)$a['stok_tersedia'] / $t;
    return $p <= .25 ? 'rendah' : ($p <= .5 ? 'sedang' : 'aman');
}

$pubTitle = APP_NAME . ' - Peminjaman alat kesehatan';
require __DIR__ . '/includes/pub_head.php';
?>
<header class="pub-nav">
  <div class="pub-wrap pub-nav-in">
    <a class="pub-brand" href="index.php"><i class="bi bi-heart-pulse-fill"></i><?= e(APP_NAME) ?></a>
    <nav class="pub-links" aria-label="Bagian halaman">
      <a href="#kategori">Kategori</a>
      <a href="#alat">Alat tersedia</a>
      <a href="#cara">Cara meminjam</a>
    </nav>
    <div class="pub-actions">
      <?php if ($masuk): ?>
        <a class="btn btn-brand" href="dashboard.php">Buka dashboard</a>
      <?php else: ?>
        <a class="pub-daftar" href="register.php">Daftar</a>
        <a class="btn btn-brand" href="login.php">Masuk</a>
      <?php endif; ?>
    </div>
  </div>
</header>

<main class="pub-main">
  <svg class="pub-ecg" viewBox="0 0 1200 120" preserveAspectRatio="none" aria-hidden="true">
    <path class="pub-ecg-line" pathLength="1000" d="M0 60 H260 L290 60 L312 18 L340 104 L366 30 L384 60 H640 L668 60 L690 12 L720 108 L748 28 L768 60 H1200" />
  </svg>
  <section class="hero pub-wrap">
    <div class="hero-text">
      <h1>Cek stok, ajukan, dan kembalikan alat kesehatan dari satu tempat.</h1>
      <p class="hero-lead">Setiap peminjaman tercatat. Peminjam tahu alat apa yang tersedia, dan admin tahu siapa yang sedang memakainya.</p>
      <div class="hero-cta">
        <?php if ($masuk): ?>
          <a class="btn btn-brand btn-xl" href="dashboard.php">Buka dashboard</a>
          <a class="btn btn-ghost btn-xl" href="stok.php">Lihat stok</a>
        <?php else: ?>
          <a class="btn btn-brand btn-xl" href="login.php">Masuk</a>
          <a class="btn btn-ghost btn-xl" href="register.php">Daftar sebagai peminjam</a>
        <?php endif; ?>
      </div>
      <p class="hero-note">Peminjam dan admin masuk dari halaman yang sama. Sistem mengenali peran dari akunnya.</p>
    </div>

    <aside class="board" aria-label="Alat yang baru masuk ke stok">
      <div class="board-head">
        <h2>Baru masuk ke stok</h2>
        <?php if ($data['ok'] && $data['jenis'] > 0): ?>
          <span class="board-sum"><?= $data['jenis'] ?> jenis alat, <?= $data['tersedia'] ?> unit tersedia</span>
        <?php endif; ?>
      </div>
      <?php if ($data['ok'] && $data['baru']): ?>
        <ul class="board-list">
          <?php foreach ($data['baru'] as $a): $habis = (int)$a['stok_tersedia'] === 0; ?>
            <li class="board-row">
              <?= pub_thumb($a) ?>
              <div>
                <span class="board-name"><?= e($a['nama']) ?></span>
                <span class="tag"><?= e($a['kode']) ?></span>
              </div>
              <div class="board-qty <?= $habis ? 'habis' : '' ?>">
                <b data-count="<?= (int)$a['stok_tersedia'] ?>"><?= (int)$a['stok_tersedia'] ?></b>
                <small>dari <?= (int)$a['stok_total'] ?> tersedia</small>
              </div>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php else: ?>
        <p class="board-empty">
          <?= $data['ok'] ? 'Belum ada alat terdaftar. Admin dapat menambahkannya di menu Stok.' : 'Data stok belum bisa ditampilkan saat ini.' ?>
        </p>
      <?php endif; ?>
    </aside>
  </section>

  <section class="pub-sec sec-alt" id="kategori">
    <div class="pub-wrap">
      <div class="sec-head" data-reveal>
        <h2>Tujuh kategori alat</h2>
        <p>Kode setiap alat diawali singkatan kategorinya, jadi mudah dicari di sistem dan dicocokkan dengan alat di lapangan.</p>
      </div>
      <?php $katIdx = 0; ?>
      <ul class="kat-list">
        <?php foreach (KATEGORI_ALAT as $nama => $prefix):
            $k = $data['kat'][$nama] ?? null; ?>
          <li data-reveal style="--d:<?= $katIdx++ ?>">
            <a class="kat-row" href="<?= $masuk ? 'stok.php' : 'login.php' ?>">
              <i class="bi <?= e($ikonKategori[$nama] ?? 'bi-box-seam') ?>" aria-hidden="true"></i>
              <span class="kat-name">
                <?= e($nama) ?>
                <?php if ($data['ok']): ?>
                  <small><?= $k ? (int)$k['jenis'] . ' jenis, ' . (int)$k['tersedia'] . ' unit tersedia' : 'Belum ada alat' ?></small>
                <?php endif; ?>
              </span>
              <span class="tag"><?= e($prefix) ?></span>
            </a>
          </li>
        <?php endforeach; ?>
      </ul>
    </div>
  </section>

  <section class="pub-sec" id="alat">
    <div class="pub-wrap">
      <div class="sec-head" data-reveal>
        <h2>Alat yang bisa dipinjam sekarang</h2>
        <p>Stok diperbarui setiap kali pengajuan disetujui atau alat dikembalikan.</p>
      </div>
      <?php if ($data['ok'] && $data['pilihan']): ?>
        <?php $pcIdx = 0; ?>
        <div class="alat-grid">
          <?php foreach ($data['pilihan'] as $a):
              $habis = (int)$a['stok_tersedia'] === 0;
              $persen = (int)round((int)$a['stok_tersedia'] / max(1, (int)$a['stok_total']) * 100); ?>
            <article class="pcard" data-reveal style="--d:<?= $pcIdx++ ?>">
              <div class="pcard-media"><?= pub_thumb($a, 'pcard-img') ?></div>
              <div class="pcard-body">
                <span class="pcard-kat"><?= e($a['kategori']) ?></span>
                <h3><?= e($a['nama']) ?></h3>
                <span class="tag"><?= e($a['kode']) ?></span>
                <div class="avail">
                  <div class="avail-text">
                    <span><?= $habis ? 'Sedang dipinjam semua' : (int)$a['stok_tersedia'] . ' tersedia' ?></span>
                    <span>dari <?= (int)$a['stok_total'] ?></span>
                  </div>
                  <div class="bar <?= pub_level($a) ?>"><span style="width:<?= $persen ?>%"></span></div>
                </div>
                <?php if ($habis): ?>
                  <button class="btn btn-ghost w-100" disabled>Tidak tersedia</button>
                <?php elseif ($masuk): ?>
                  <a class="btn btn-ghost w-100" href="stok.php?q=<?= urlencode($a['kode']) ?>">Masukkan ke keranjang</a>
                <?php else: ?>
                  <a class="btn btn-ghost w-100" href="login.php">Masuk untuk meminjam</a>
                <?php endif; ?>
              </div>
            </article>
          <?php endforeach; ?>
        </div>
      <?php else: ?>
        <p class="board-empty"><?= $data['ok'] ? 'Belum ada alat terdaftar.' : 'Data stok belum bisa ditampilkan saat ini.' ?></p>
      <?php endif; ?>
    </div>
  </section>

  <section class="pub-sec sec-alt" id="cara">
    <div class="pub-wrap">
      <div class="sec-head" data-reveal>
        <h2>Cara meminjam</h2>
        <p>Empat langkah, semuanya dicatat sistem.</p>
      </div>
      <?php $stIdx = 0; ?>
      <ol class="steps">
        <li data-reveal style="--d:<?= $stIdx++ ?>">
          <span class="step-n">1</span>
          <h3>Daftar atau masuk</h3>
          <p>Peminjam mendaftar sekali dengan email. Admin masuk lewat halaman yang sama dengan akun khususnya.</p>
        </li>
        <li data-reveal style="--d:<?= $stIdx++ ?>">
          <span class="step-n">2</span>
          <h3>Pilih alat dan ajukan</h3>
          <p>Cari alat di menu Stok dan masukkan ke keranjang. Satu pengajuan bisa berisi banyak alat, dengan satu tanggal dan satu keperluan.</p>
        </li>
        <li data-reveal style="--d:<?= $stIdx++ ?>">
          <span class="step-n">3</span>
          <h3>Tunggu persetujuan</h3>
          <p>Admin memeriksa pengajuan. Begitu disetujui, stok alat langsung berkurang.</p>
        </li>
        <li data-reveal style="--d:<?= $stIdx++ ?>">
          <span class="step-n">4</span>
          <h3>Pakai, lalu kembalikan</h3>
          <p>Setelah selesai, tekan Kembalikan di menu Pengembalian. Admin memeriksa alatnya dan menyetujui, lalu stok bertambah lagi dan riwayat tersimpan.</p>
        </li>
      </ol>
    </div>
  </section>
</main>

<footer class="pub-foot">
  <div class="pub-wrap pub-foot-in">
    <div>
      <a class="pub-brand" href="index.php"><i class="bi bi-heart-pulse-fill"></i><?= e(APP_NAME) ?></a>
      <p>Sistem peminjaman alat kesehatan.</p>
    </div>
    <nav aria-label="Akun">
      <?php if ($masuk): ?>
        <a href="dashboard.php">Dashboard</a>
      <?php else: ?>
        <a href="login.php">Masuk</a>
        <a href="register.php">Daftar</a>
      <?php endif; ?>
    </nav>
  </div>
  <div class="pub-wrap pub-copy">&copy; <?= date('Y') ?> <?= e(APP_NAME) ?></div>
</footer>
<script src="assets/app.js"></script>
</body>
</html>
