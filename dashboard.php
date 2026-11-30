<?php
$page = 'dashboard';
$title = 'Dashboard';
require_once __DIR__ . '/includes/functions.php';
require_login();

$pdo = db();
$uid = user()['id'];
$json = null;

if (is_admin()) {
    $stat = [
        ['Jenis Alat', (int)$pdo->query('SELECT COUNT(*) FROM alat')->fetchColumn(), 'bi-box-seam', '#0f766e'],
        ['Menunggu Persetujuan', (int)$pdo->query("SELECT COUNT(*) FROM peminjaman WHERE status='menunggu'")->fetchColumn(), 'bi-hourglass-split', '#d97706'],
        ['Sedang Dipinjam', (int)$pdo->query("SELECT COUNT(*) FROM peminjaman WHERE status IN ('dipinjam','diajukan_kembali')")->fetchColumn(), 'bi-box-arrow-up-right', '#2563eb'],
        ['Total Peminjam', (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role='peminjam'")->fetchColumn(), 'bi-people', '#7c3aed'],
    ];
    $kembaliMenunggu = (int)$pdo->query("SELECT COUNT(*) FROM peminjaman WHERE status='diajukan_kembali'")->fetchColumn();
    $terbaru = $pdo->query(
        'SELECT p.*, u.nama AS peminjam, a.nama AS alat FROM peminjaman p
         JOIN users u ON u.id=p.user_id JOIN alat a ON a.id=p.alat_id
         ORDER BY p.created_at DESC LIMIT 8'
    )->fetchAll();
    $telat = $pdo->query(
        "SELECT p.*, u.nama AS peminjam, a.nama AS alat FROM peminjaman p
         JOIN users u ON u.id=p.user_id JOIN alat a ON a.id=p.alat_id
         WHERE p.status='dipinjam' AND p.tgl_kembali_rencana < CURDATE()
         ORDER BY p.tgl_kembali_rencana ASC LIMIT 5"
    )->fetchAll();

    // ===== Data grafik =====
    $bulanNama = ['', 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

    // 1) Peminjaman per bulan (6 bulan terakhir)
    $perBulan = [];
    for ($i = 5; $i >= 0; $i--) $perBulan[date('Y-m', strtotime("first day of -$i month"))] = 0;
    $st = $pdo->prepare(
        "SELECT DATE_FORMAT(tgl_pinjam, '%Y-%m') AS bln, COUNT(*) AS n FROM peminjaman
         WHERE status <> 'ditolak' AND tgl_pinjam >= ? GROUP BY bln"
    );
    $st->execute([date('Y-m-01', strtotime('first day of -5 month'))]);
    foreach ($st->fetchAll() as $r) if (isset($perBulan[$r['bln']])) $perBulan[$r['bln']] = (int)$r['n'];
    $bulanLabel = array_map(fn($k) => $bulanNama[(int)substr($k, 5, 2)] . ' ' . substr($k, 0, 4), array_keys($perBulan));

    // 2) Distribusi status
    $statusLabel = status_label_map();
    $statusCount = array_fill_keys(array_keys($statusLabel), 0);
    foreach ($pdo->query('SELECT status, COUNT(*) AS n FROM peminjaman GROUP BY status')->fetchAll() as $r) $statusCount[$r['status']] = (int)$r['n'];

    // 3) Alat paling sering dipinjam (top 5, total unit)
    $top = $pdo->query(
        "SELECT a.nama, SUM(p.jumlah) AS unit FROM peminjaman p JOIN alat a ON a.id=p.alat_id
         WHERE p.status IN ('dipinjam','diajukan_kembali','dikembalikan')
         GROUP BY a.id, a.nama ORDER BY unit DESC LIMIT 5"
    )->fetchAll();

    // 4) Stok per alat
    $stok = $pdo->query('SELECT nama, stok_tersedia, stok_total - stok_tersedia AS dipinjam FROM alat ORDER BY nama')->fetchAll();

    $json = json_encode([
        'bulan' => ['labels' => $bulanLabel, 'values' => array_values($perBulan)],
        'status' => ['labels' => array_values($statusLabel), 'values' => array_values($statusCount)],
        'top' => ['labels' => array_column($top, 'nama'), 'values' => array_map('intval', array_column($top, 'unit'))],
        'stok' => [
            'labels' => array_column($stok, 'nama'),
            'tersedia' => array_map('intval', array_column($stok, 'stok_tersedia')),
            'dipinjam' => array_map('intval', array_column($stok, 'dipinjam')),
        ],
    ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
} elseif (is_atasan()) {
    $menungguAtasan = (int)$pdo->query("SELECT COUNT(*) FROM peminjaman WHERE status='menunggu_atasan'")->fetchColumn();
    $siapInvoice = (int)$pdo->query("SELECT COUNT(DISTINCT COALESCE(kode_pinjam, CONCAT('r', id))) FROM peminjaman WHERE status='disetujui' AND invoice_id IS NULL")->fetchColumn();
    $stat = [
        ['Menunggu Persetujuan', $menungguAtasan, 'bi-hourglass-split', '#d97706'],
        ['Siap Terbit Invoice', $siapInvoice, 'bi-receipt-cutoff', '#7c3aed'],
        ['Invoice Terbit', (int)$pdo->query('SELECT COUNT(*) FROM invoice')->fetchColumn(), 'bi-receipt', '#0f766e'],
        ['Sedang Dipinjam', (int)$pdo->query("SELECT COUNT(*) FROM peminjaman WHERE status IN ('dipinjam','diajukan_kembali')")->fetchColumn(), 'bi-box-arrow-up-right', '#2563eb'],
    ];
    $terbaru = $pdo->query(
        "SELECT p.*, u.nama AS peminjam, a.nama AS alat FROM peminjaman p
         JOIN users u ON u.id=p.user_id JOIN alat a ON a.id=p.alat_id
         WHERE p.status <> 'menunggu' ORDER BY p.updated_at DESC, p.id DESC LIMIT 8"
    )->fetchAll();
    $telat = [];
} else {
    $cnt = function (string $where) use ($pdo, $uid): int {
        $s = $pdo->prepare("SELECT COUNT(*) FROM peminjaman WHERE user_id=? AND $where");
        $s->execute([$uid]);
        return (int)$s->fetchColumn();
    };
    $stat = [
        ['Menunggu Persetujuan', $cnt("status IN ('menunggu','menunggu_atasan','disetujui')"), 'bi-hourglass-split', '#d97706'],
        ['Sedang Dipinjam', $cnt("status IN ('dipinjam','diajukan_kembali')"), 'bi-box-arrow-up-right', '#2563eb'],
        ['Sudah Dikembalikan', $cnt("status='dikembalikan'"), 'bi-check-circle', '#16a34a'],
        ['Ditolak', $cnt("status='ditolak'"), 'bi-x-circle', '#dc2626'],
    ];
    $s = $pdo->prepare(
        'SELECT p.*, a.nama AS alat FROM peminjaman p JOIN alat a ON a.id=p.alat_id
         WHERE p.user_id=? ORDER BY p.created_at DESC LIMIT 8'
    );
    $s->execute([$uid]);
    $terbaru = $s->fetchAll();
    $telat = [];
}

require __DIR__ . '/includes/header.php';
?>
<section class="hello">
  <svg class="hello-ecg" viewBox="0 0 600 80" preserveAspectRatio="none" aria-hidden="true">
    <path class="ecg-line" pathLength="1000" d="M0 40 H120 L140 40 L155 12 L175 68 L192 22 L204 40 H330 L350 40 L365 8 L385 72 L402 24 L414 40 H600" />
  </svg>
  <div class="hello-body">
    <h4 class="mb-1">Halo, <?= e(user()['nama']) ?> 👋</h4>
    <p class="mb-0 hello-sub"><?= is_admin() ? 'Ringkasan aktivitas peminjaman alat kesehatan.' : (is_atasan() ? 'Setujui pengajuan dan terbitkan invoice peminjaman.' : 'Pantau status peminjaman Anda di sini.') ?></p>
  </div>
  <div class="hello-actions">
    <?php if (is_admin()): ?>
      <?php if ($stat[1][1] > 0): ?><a href="pengajuan.php?status=menunggu" class="hello-chip"><span class="pulse-dot"></span><?= $stat[1][1] ?> pengajuan menunggu</a><?php endif; ?>
      <?php if ($kembaliMenunggu > 0): ?><a href="pengembalian.php" class="hello-chip"><span class="pulse-dot"></span><?= $kembaliMenunggu ?> pengembalian perlu disetujui</a><?php endif; ?>
      <?php if ($stat[1][1] === 0 && $kembaliMenunggu === 0): ?><span class="hello-chip is-calm"><i class="bi bi-check2-circle"></i>Semua sudah ditangani</span><?php endif; ?>
    <?php elseif (is_atasan()): ?>
      <?php if ($menungguAtasan > 0): ?><a href="persetujuan.php" class="hello-chip"><span class="pulse-dot"></span><?= $menungguAtasan ?> pengajuan perlu disetujui</a><?php endif; ?>
      <?php if ($siapInvoice > 0): ?><a href="persetujuan.php" class="hello-chip"><span class="pulse-dot"></span><?= $siapInvoice ?> invoice siap diterbitkan</a><?php endif; ?>
      <?php if ($menungguAtasan === 0 && $siapInvoice === 0): ?><span class="hello-chip is-calm"><i class="bi bi-check2-circle"></i>Semua sudah ditangani</span><?php endif; ?>
    <?php else: ?>
      <a href="stok.php" class="btn btn-light btn-sm fw-semibold"><i class="bi bi-basket3 me-1"></i>Pinjam alat</a>
    <?php endif; ?>
  </div>
</section>

<div class="row g-3 mb-4">
  <?php foreach ($stat as $i => [$label, $val, $icon, $color]): ?>
    <div class="col-6 col-xl-3" style="--i:<?= $i ?>">
      <div class="card stat-card enter">
        <div class="card-body d-flex align-items-center gap-3">
          <div class="icon" style="background:<?= $color ?>1a;color:<?= $color ?>"><i class="bi <?= $icon ?>"></i></div>
          <div>
            <div class="stat-num" data-count="<?= (int)$val ?>"><?= (int)$val ?></div>
            <div class="small text-muted"><?= e($label) ?></div>
          </div>
        </div>
      </div>
    </div>
  <?php endforeach; ?>
</div>

<?php if (is_admin() && $telat): ?>
  <div class="alert alert-warning">
    <strong><i class="bi bi-exclamation-triangle me-1"></i>Peminjaman terlambat:</strong>
    <ul class="mb-0 mt-1">
      <?php foreach ($telat as $t): ?>
        <li><?= e($t['peminjam']) ?> — <?= e($t['alat']) ?> (<?= (int)$t['jumlah'] ?> unit), jatuh tempo <?= e(tgl($t['tgl_kembali_rencana'])) ?> (<?= hari_telat($t) ?> hari)</li>
      <?php endforeach; ?>
    </ul>
  </div>
<?php endif; ?>

<?php if (is_admin()): ?>
<div class="row g-3 mb-4">
  <div class="col-lg-8">
    <div class="card h-100"><div class="card-header">Peminjaman per Bulan (6 bulan terakhir)</div>
      <div class="card-body"><div style="position:relative;height:260px"><canvas id="cBulan"></canvas></div></div></div>
  </div>
  <div class="col-lg-4">
    <div class="card h-100"><div class="card-header">Distribusi Status</div>
      <div class="card-body"><div style="position:relative;height:260px"><canvas id="cStatus"></canvas></div></div></div>
  </div>
  <div class="col-lg-6">
    <div class="card h-100"><div class="card-header">Alat Paling Sering Dipinjam (unit)</div>
      <div class="card-body"><div style="position:relative;height:260px"><canvas id="cTop"></canvas></div>
        <?php if (!$top): ?><p class="text-muted text-center mt-3 mb-0">Belum ada data peminjaman.</p><?php endif; ?></div></div>
  </div>
  <div class="col-lg-6">
    <div class="card h-100"><div class="card-header">Stok Alat: Tersedia vs Dipinjam</div>
      <div class="card-body"><div style="position:relative;height:260px"><canvas id="cStok"></canvas></div></div></div>
  </div>
</div>
<?php endif; ?>

<div class="card">
  <div class="card-header d-flex justify-content-between align-items-center">
    <span>Pengajuan Terbaru</span>
    <a href="<?= is_atasan() ? 'persetujuan.php' : 'pengajuan.php' ?>" class="btn btn-sm btn-outline-secondary">Lihat semua</a>
  </div>
  <div class="table-responsive">
    <table class="table table-hover mb-0">
      <thead class="table-light">
        <tr>
          <th>Tanggal</th>
          <?php if (!is_peminjam()): ?><th>Peminjam</th><?php endif; ?>
          <th>Alat</th><th>Jumlah</th><th>Kembali (rencana)</th><th>Status</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($terbaru as $r): ?>
          <tr>
            <td><?= e(tgl($r['created_at'])) ?></td>
            <?php if (!is_peminjam()): ?><td><?= e($r['peminjam']) ?></td><?php endif; ?>
            <td><?= e($r['alat']) ?></td>
            <td><?= (int)$r['jumlah'] ?></td>
            <td><?= e(tgl($r['tgl_kembali_rencana'])) ?></td>
            <td><?= status_badge($r['status']) ?></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$terbaru): ?>
          <tr><td colspan="6" class="text-center text-muted py-4">Belum ada data peminjaman.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>
<?php
if ($json !== null) {
    $extraScripts = '<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script>
const D = ' . $json . ';
const teal = "#0f766e", blue = "#2563eb", amber = "#d97706", green = "#16a34a", red = "#dc2626";
const base = { responsive: true, maintainAspectRatio: false };
const intAxis = { beginAtZero: true, ticks: { precision: 0 } };

new Chart(document.getElementById("cBulan"), {
  type: "bar",
  data: { labels: D.bulan.labels, datasets: [{ label: "Jumlah peminjaman", data: D.bulan.values, backgroundColor: teal, borderRadius: 6 }] },
  options: { ...base, plugins: { legend: { display: false } }, scales: { y: intAxis } }
});
new Chart(document.getElementById("cStatus"), {
  type: "doughnut",
  data: { labels: D.status.labels, datasets: [{ data: D.status.values, backgroundColor: [amber, "#f97316", "#8b5cf6", blue, "#0891b2", green, red] }] },
  options: { ...base, plugins: { legend: { position: "bottom" } } }
});
new Chart(document.getElementById("cTop"), {
  type: "bar",
  data: { labels: D.top.labels, datasets: [{ label: "Unit dipinjam", data: D.top.values, backgroundColor: blue, borderRadius: 6 }] },
  options: { ...base, indexAxis: "y", plugins: { legend: { display: false } }, scales: { x: intAxis } }
});
new Chart(document.getElementById("cStok"), {
  type: "bar",
  data: { labels: D.stok.labels, datasets: [
    { label: "Tersedia", data: D.stok.tersedia, backgroundColor: green },
    { label: "Dipinjam", data: D.stok.dipinjam, backgroundColor: amber }
  ] },
  options: { ...base, plugins: { legend: { position: "bottom" } }, scales: { x: { stacked: true }, y: { stacked: true, ...intAxis } } }
});
</script>';
}
require __DIR__ . '/includes/footer.php';
?>
