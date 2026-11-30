<?php
$page = 'grafik';
$title = 'Grafik';
require_once __DIR__ . '/includes/functions.php';
require_admin();

$pdo = db();
$bulanNama = ['', 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

// 1) Peminjaman per bulan (6 bulan terakhir)
$perBulan = [];
for ($i = 5; $i >= 0; $i--) {
    $k = date('Y-m', strtotime("first day of -$i month"));
    $perBulan[$k] = 0;
}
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

$data = [
    'bulan' => ['labels' => $bulanLabel, 'values' => array_values($perBulan)],
    'status' => ['labels' => array_values($statusLabel), 'values' => array_values($statusCount)],
    'top' => ['labels' => array_column($top, 'nama'), 'values' => array_map('intval', array_column($top, 'unit'))],
    'stok' => [
        'labels' => array_column($stok, 'nama'),
        'tersedia' => array_map('intval', array_column($stok, 'stok_tersedia')),
        'dipinjam' => array_map('intval', array_column($stok, 'dipinjam')),
    ],
];
$json = json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);

require __DIR__ . '/includes/header.php';
?>
<h4 class="mb-3">Grafik Peminjaman</h4>
<div class="row g-3">
  <div class="col-lg-8">
    <div class="card h-100"><div class="card-header">Peminjaman per Bulan (6 bulan terakhir)</div>
      <div class="card-body"><div style="position:relative;height:280px"><canvas id="cBulan"></canvas></div></div></div>
  </div>
  <div class="col-lg-4">
    <div class="card h-100"><div class="card-header">Distribusi Status</div>
      <div class="card-body"><div style="position:relative;height:280px"><canvas id="cStatus"></canvas></div></div></div>
  </div>
  <div class="col-lg-6">
    <div class="card h-100"><div class="card-header">Alat Paling Sering Dipinjam (unit)</div>
      <div class="card-body"><div style="position:relative;height:280px"><canvas id="cTop"></canvas></div>
        <?php if (!$top): ?><p class="text-muted text-center mt-3 mb-0">Belum ada data peminjaman.</p><?php endif; ?></div></div>
  </div>
  <div class="col-lg-6">
    <div class="card h-100"><div class="card-header">Stok Alat: Tersedia vs Dipinjam</div>
      <div class="card-body"><div style="position:relative;height:280px"><canvas id="cStok"></canvas></div></div></div>
  </div>
</div>

<?php
$extraScripts = '<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script>
const D = ' . $json . ';
const teal = "#0f766e", blue = "#2563eb", amber = "#d97706", green = "#16a34a", red = "#dc2626", slate = "#94a3b8";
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
require __DIR__ . '/includes/footer.php';
?>
