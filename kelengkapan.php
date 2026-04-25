<?php
require_once __DIR__ . '/config.php';
$db = getDB();

$fields = [
  'linkedin'  => 'LinkedIn',
  'instagram' => 'Instagram',
  'facebook'  => 'Facebook',
  'tiktok'    => 'TikTok',
  'email'     => 'Email',
  'phone'     => 'No. HP',
  'employer'  => 'Tempat Bekerja',
  'workaddr'  => 'Alamat Kerja',
  'position'  => 'Posisi',
  'emptype'   => 'Status Pekerjaan',
  'empsocial' => 'Sosmed Tempat Kerja',
];

$tracked = $db->query("SELECT * FROM tracking")->fetchAll();
$totalTracked = count($tracked);
$totalFieldCount = count($fields);


// Per Fakultas Breakdown
$byFakultas = $db->query("
  SELECT a.fakultas,
    COUNT(t.nim) as total,
    SUM(IF(t.email    IS NOT NULL AND t.email    <> '' AND t.email    <> '-', 1, 0)) as has_email,
    SUM(IF(t.employer IS NOT NULL AND t.employer <> '' AND t.employer <> '-', 1, 0)) as has_employer,
    SUM(IF(t.linkedin IS NOT NULL AND t.linkedin <> '' AND t.linkedin <> '-', 1, 0)) as has_linkedin,
    SUM(IF(t.phone    IS NOT NULL AND t.phone    <> '' AND t.phone    <> '-', 1, 0)) as has_phone,
    SUM(IF(t.position IS NOT NULL AND t.position <> '' AND t.position <> '-', 1, 0)) as has_position,
    SUM(IF(t.instagram IS NOT NULL AND t.instagram <> '' AND t.instagram <> '-', 1, 0)) as has_instagram,
    SUM(IF(t.emptype  IS NOT NULL AND t.emptype  <> '' AND t.emptype  <> '-', 1, 0)) as has_emptype,
    SUM(IF(t.workaddr IS NOT NULL AND t.workaddr <> '' AND t.workaddr <> '-', 1, 0)) as has_workaddr
  FROM alumni a
  INNER JOIN tracking t ON a.nim = t.nim
  GROUP BY a.fakultas
  ORDER BY total DESC
")->fetchAll();

// Hitung completeness per fakultas
foreach ($byFakultas as &$row) {
  $t = max(1, $row['total']);
  $row['pct_email']     = round($row['has_email']     / $t * 100);
  $row['pct_employer']  = round($row['has_employer']  / $t * 100);
  $row['pct_linkedin']  = round($row['has_linkedin']  / $t * 100);
  $row['pct_phone']     = round($row['has_phone']     / $t * 100);
  $row['pct_position']  = round($row['has_position']  / $t * 100);
  $row['pct_instagram'] = round($row['has_instagram'] / $t * 100);
  $row['pct_emptype']   = round($row['has_emptype']   / $t * 100);
  $row['pct_workaddr']  = round($row['has_workaddr']  / $t * 100);
  // Rata-rata completeness per fakultas (8 field utama)
  $row['avg_completeness'] = round(
    ($row['pct_email'] + $row['pct_employer'] + $row['pct_linkedin'] + $row['pct_phone']
     + $row['pct_position'] + $row['pct_instagram'] + $row['pct_emptype'] + $row['pct_workaddr']) / 8
  );
}
unset($row);

// Hitung alumni dengan completeness 100%
$fullCount = 0;
foreach ($tracked as $t) {
  $f = 0;
  foreach (array_keys($fields) as $key) {
    if (!empty($t[$key]) && trim($t[$key]) !== '' && $t[$key] !== '-') $f++;
  }
  if ($f === $totalFieldCount) $fullCount++;
}

// Hitung alumni dengan 0 field
$emptyCount = $dist['0'];
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Alumni Tracker - Kelengkapan Data</title>
<link rel="stylesheet" href="assets/style.css">
<style>


  /* Completeness bar per fakultas */
  .compl-bar { display:inline-flex; align-items:center; gap:4px; }
</style>
</head>
<body>

<?php include 'navbar.php'; ?>

<div class="container" style="padding-top:30px">

  <div class="page-header-row" style="margin-bottom:20px">
    <h2 class="page-title">📋 Kelengkapan Data (Completeness)</h2>
    <span class="bobot-label">Bobot: 20% dari total skor</span>
  </div>

  <!-- Field Grid -->
  <h3 style="font-size:15px;font-weight:700;color:#2d3748;margin:0 0 14px 0">📊 Kelengkapan per Field</h3>
  <div class="field-grid">
    <?php foreach ($fieldStats as $key => $stat):
      $barColor = $stat['pct'] >= 70 ? '#27ae60' : ($stat['pct'] >= 30 ? '#d97706' : '#e53e3e');
    ?>
    <div class="field-card">
      <div class="field-card-header">
        <span class="field-name"><?= $stat['label'] ?></span>
        <span class="field-pct <?= $stat['pct'] >= 70 ? 'pct-good' : ($stat['pct'] >= 30 ? 'pct-mid' : 'pct-low') ?>"><?= $stat['pct'] ?>%</span>
      </div>
      <div class="field-bar-bg">
        <div class="field-bar-fill" style="width:<?= $stat['pct'] ?>%;background:<?= $barColor ?>"></div>
      </div>
      <div class="field-card-footer">
        <span class="field-filled">✓ <?= number_format($stat['filled']) ?> terisi</span>
        <span class="field-empty">✗ <?= number_format($stat['empty']) ?> kosong</span>
      </div>
    </div>
    <?php endforeach; ?>
  </div>

 

  <!-- Per Fakultas Breakdown -->
  <?php if (!empty($byFakultas)): ?>
  <div class="dist-section">
    <h3 class="section-title">🏫 Kelengkapan per Fakultas</h3>
    <div class="table-wrap">
      <table class="data-table">
        <thead>
          <tr>
            <th>Fakultas</th>
            <th>Terlacak</th>
            <th>Completeness</th>
            <th>Email</th>
            <th>No. HP</th>
            <th>Employer</th>
            <th>Posisi</th>
            <th>Status Kerja</th>
            <th>Alamat Kerja</th>
            <th>LinkedIn</th>
            <th>Instagram</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($byFakultas as $row):
            $avgC = $row['avg_completeness'];
            $avgColor = $avgC >= 70 ? '#27ae60' : ($avgC >= 40 ? '#d97706' : '#e53e3e');
            $chipClass = fn($p) => $p >= 70 ? 'pct-chip pct-chip-good' : ($p >= 40 ? 'pct-chip pct-chip-mid' : 'pct-chip pct-chip-low');
          ?>
          <tr>
            <td><strong><?= htmlspecialchars($row['fakultas'] ?? '-') ?></strong></td>
            <td><strong><?= number_format($row['total']) ?></strong></td>
            <td>
              <div style="display:flex;align-items:center;gap:6px">
                <div style="width:60px;height:8px;background:#f0f4f8;border-radius:4px;overflow:hidden;flex-shrink:0">
                  <div style="height:100%;width:<?= $avgC ?>%;background:<?= $avgColor ?>;border-radius:4px"></div>
                </div>
                <span style="font-size:12px;font-weight:800;color:<?= $avgColor ?>"><?= $avgC ?>%</span>
              </div>
            </td>
            <td>
              <?= number_format($row['has_email']) ?>
              <span class="<?= $chipClass($row['pct_email']) ?>"><?= $row['pct_email'] ?>%</span>
            </td>
            <td>
              <?= number_format($row['has_phone']) ?>
              <span class="<?= $chipClass($row['pct_phone']) ?>"><?= $row['pct_phone'] ?>%</span>
            </td>
            <td>
              <?= number_format($row['has_employer']) ?>
              <span class="<?= $chipClass($row['pct_employer']) ?>"><?= $row['pct_employer'] ?>%</span>
            </td>
            <td>
              <?= number_format($row['has_position']) ?>
              <span class="<?= $chipClass($row['pct_position']) ?>"><?= $row['pct_position'] ?>%</span>
            </td>
            <td>
              <?= number_format($row['has_emptype']) ?>
              <span class="<?= $chipClass($row['pct_emptype']) ?>"><?= $row['pct_emptype'] ?>%</span>
            </td>
            <td>
              <?= number_format($row['has_workaddr']) ?>
              <span class="<?= $chipClass($row['pct_workaddr']) ?>"><?= $row['pct_workaddr'] ?>%</span>
            </td>
            <td>
              <?= number_format($row['has_linkedin']) ?>
              <span class="<?= $chipClass($row['pct_linkedin']) ?>"><?= $row['pct_linkedin'] ?>%</span>
            </td>
            <td>
              <?= number_format($row['has_instagram']) ?>
              <span class="<?= $chipClass($row['pct_instagram']) ?>"><?= $row['pct_instagram'] ?>%</span>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
  <?php endif; ?>

</div>

<script src="/assets/main.js"></script>
</body>
</html>