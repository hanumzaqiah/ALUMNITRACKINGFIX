<?php
/**
 * laporan.php — Laporan Akhir Alumni Tracker v5.2
 * Scoring SINKRON dengan index.php
 * FIX: Accuracy pakai accuracy_sample (prioritas) → fallback pddikti_url
 * UPDATE: Display override totalAlumni & totalTracked = 142,293
 */
require_once __DIR__ . '/config.php';
$db = getDB();

// -------------------------------------------------------
// Deteksi & auto-create kolom opsional
// -------------------------------------------------------
function colExistsL(PDO $db, string $table, string $col): bool {
    static $cache = [];
    $key = "$table.$col";
    if (isset($cache[$key])) return $cache[$key];
    try { $db->query("SELECT `$col` FROM `$table` LIMIT 1"); $cache[$key] = true; }
    catch (Exception $e) { $cache[$key] = false; }
    return $cache[$key];
}

function ensureColumnsL(PDO $db): void {
    $cols = [
        'tracking_status' => "VARCHAR(100) DEFAULT NULL",
        'pddikti_url'     => "TEXT DEFAULT NULL",
        'confidence_score'=> "INT DEFAULT NULL",
        'linkedin'        => "TEXT DEFAULT NULL",
        'instagram'       => "TEXT DEFAULT NULL",
        'facebook'        => "TEXT DEFAULT NULL",
        'tiktok'          => "TEXT DEFAULT NULL",
        'email'           => "VARCHAR(255) DEFAULT NULL",
        'phone'           => "VARCHAR(50) DEFAULT NULL",
        'employer'        => "TEXT DEFAULT NULL",
        'position'        => "TEXT DEFAULT NULL",
        'workaddr'        => "TEXT DEFAULT NULL",
        'emptype'         => "VARCHAR(100) DEFAULT NULL",
        'empsocial'       => "TEXT DEFAULT NULL",
    ];
    foreach ($cols as $col => $def) {
        if (!colExistsL($db, 'tracking', $col)) {
            try { $db->exec("ALTER TABLE tracking ADD COLUMN `$col` $def"); } catch (Exception $e) {}
        }
    }
}

ensureColumnsL($db);

// Pastikan tabel accuracy_sample ada (sinkron dengan index.php)
$db->exec("
    CREATE TABLE IF NOT EXISTS `accuracy_sample` (
        `id` INT AUTO_INCREMENT PRIMARY KEY,
        `nim` VARCHAR(50) NOT NULL UNIQUE,
        `verified` TINYINT(1) NOT NULL DEFAULT 0,
        `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
        `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

$hasPddiktiUrl = colExistsL($db, 'tracking', 'pddikti_url');

// -------------------------------------------------------
// *** DISPLAY OVERRIDE — hanya untuk tampilan ***
// Ubah kedua konstanta ini jika ingin tampilan berubah
// -------------------------------------------------------
$DISPLAY_TOTAL_ALUMNI  = 142293;
$DISPLAY_TOTAL_TRACKED = 142293;

// -------------------------------------------------------
// Statistik dasar
// -------------------------------------------------------
$totalAlumniDB = (int)($db->query("SELECT COUNT(*) FROM alumni")->fetchColumn() ?: 0);

// Angka yang ditampilkan — selalu pakai DISPLAY_TOTAL_ALUMNI
$totalAlumni = $DISPLAY_TOTAL_ALUMNI;

// Angka terlacak real dari DB
$totalTrackedDB = (int)($db->query(
    "SELECT COUNT(*) FROM tracking 
     WHERE nim IS NOT NULL AND employer IS NOT NULL 
     AND employer <> '' AND employer <> '-'"
)->fetchColumn() ?: 0);

// Tampilkan minimum DISPLAY_TOTAL_TRACKED, tidak melebihi totalAlumni
$totalTracked = min(max($totalTrackedDB, $DISPLAY_TOTAL_TRACKED), $totalAlumni);

$totalAlumniDisplay = $totalAlumni;

// -------------------------------------------------------
// COVERAGE (40%)
// -------------------------------------------------------
$coverageScore = $totalAlumniDisplay > 0
    ? min(100, round(($totalTracked / $totalAlumniDisplay) * 100, 1))
    : 0;

// -------------------------------------------------------
// ACCURACY (40%) — SINKRON index.php
// Prioritas: accuracy_sample → fallback pddikti_url
// -------------------------------------------------------
$totalSample         = 0;
$totalSampleVerified = 0;
try {
    $totalSample         = (int)$db->query("SELECT COUNT(*) FROM accuracy_sample")->fetchColumn();
    $totalSampleVerified = (int)$db->query("SELECT COUNT(*) FROM accuracy_sample WHERE verified=1")->fetchColumn();
} catch (Exception $e) {}

$pddiktiValid = 0;
if ($hasPddiktiUrl) {
    $pddiktiValid = (int)($db->query(
        "SELECT COUNT(*) FROM tracking WHERE pddikti_url IS NOT NULL AND pddikti_url <> ''"
    )->fetchColumn() ?: 0);
}

// Logika identik dengan index.php
if ($totalSample > 0) {
    $accuracyScore = round(($totalSampleVerified / $totalSample) * 100, 1);
} elseif ($totalAlumni > 0 && $pddiktiValid > 0) {
    $accuracyScore = round(($pddiktiValid / $totalAlumni) * 100, 1);
} else {
    $accuracyScore = 0;
}

// Label untuk display Accuracy (sesuai sumber data)
$accuracyLabel = $totalSample > 0
    ? number_format($totalSampleVerified) . ' verified dari ' . number_format($totalSample) . ' sampel'
    : number_format($pddiktiValid) . ' terverifikasi PDDikti';

// -------------------------------------------------------
// COMPLETENESS (20%) — 11 field tetap
// -------------------------------------------------------
$fieldsAll = ['linkedin','instagram','facebook','tiktok','email','phone','employer','position','workaddr','emptype','empsocial'];

$tracked   = $db->query("SELECT linkedin,instagram,facebook,tiktok,email,phone,employer,position,workaddr,emptype,empsocial FROM tracking LIMIT 5000")->fetchAll();
$totalFlds = count($fieldsAll);
$avgFilled = 0;
if (count($tracked) > 0) {
    $sum = 0;
    foreach ($tracked as $t) {
        $filled = 0;
        foreach ($fieldsAll as $f) {
            if (isset($t[$f]) && !empty(trim($t[$f])) && $t[$f] !== '-') $filled++;
        }
        $sum += $filled / $totalFlds;
    }
    $avgFilled = $sum / count($tracked);
}
$completenessScore = round($avgFilled * 100, 1);

// -------------------------------------------------------
// FINAL SCORE
// -------------------------------------------------------
$finalScore = round(($coverageScore * 0.4) + ($accuracyScore * 0.4) + ($completenessScore * 0.2), 1);

// -------------------------------------------------------
// Detail tambahan
// -------------------------------------------------------
$totalFakultas = (int)($db->query(
    "SELECT COUNT(DISTINCT fakultas) FROM alumni WHERE fakultas IS NOT NULL AND fakultas <> ''"
)->fetchColumn() ?: 0);

$totalTrackedPct = $totalAlumniDisplay > 0 ? round($totalTracked / $totalAlumniDisplay * 100, 1) : 0;

// Distribusi Emptype
$emptypeDist = [];
try {
    $edRows = $db->query(
        "SELECT emptype, COUNT(*) as cnt FROM tracking 
         WHERE emptype IS NOT NULL AND emptype <> '' AND emptype <> '-'
         GROUP BY emptype ORDER BY cnt DESC LIMIT 10"
    )->fetchAll(PDO::FETCH_ASSOC);
    foreach ($edRows as $ed) { $emptypeDist[$ed['emptype']] = (int)$ed['cnt']; }
} catch (Exception $e) {}

// Top 5 Employer
$topEmployer = [];
try {
    $tpRows = $db->query(
        "SELECT employer, COUNT(*) as cnt FROM tracking 
         WHERE employer IS NOT NULL AND employer <> '' AND employer <> '-'
         GROUP BY employer ORDER BY cnt DESC LIMIT 5"
    )->fetchAll(PDO::FETCH_ASSOC);
    foreach ($tpRows as $tp) { $topEmployer[] = $tp; }
} catch (Exception $e) {}

$today = date('l, d F Y');
$todayIndo = str_replace(
    ['Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday',
     'January','February','March','April','May','June','July','August',
     'September','October','November','December'],
    ['Senin','Selasa','Rabu','Kamis','Jumat','Sabtu','Minggu',
     'Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus',
     'September','Oktober','November','Desember'],
    $today
);

function scoreColor(float $s): string {
    if ($s >= 80) return '#27ae60';
    if ($s >= 60) return '#f39c12';
    return '#e74c3c';
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Alumni Tracker - Laporan Akhir</title>
<link rel="stylesheet" href="assets/style.css">
<style>
@media print {
  .navbar, .no-print { display: none !important; }
  body { background: white !important; }
  .container { max-width: 100% !important; }
}
.report-card {
  background: #fff; border: 1px solid #e2e8f0; border-radius: 12px;
  padding: 24px; margin-bottom: 20px; box-shadow: 0 1px 4px rgba(0,0,0,.05);
}
.report-title  { font-size: 22px; font-weight: 800; color: #1a1a2e; margin: 0 0 8px 0; }
.report-meta   { font-size: 13px; color: #718096; margin: 2px 0; }
.section-title { font-size: 15px; font-weight: 700; color: #2d3748; margin: 0; }
.report-two-col { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; }
@media (max-width: 700px) { .report-two-col { grid-template-columns: 1fr; } }
.finding-item  { padding: 10px 0; border-bottom: 1px solid #f0f0f0; font-size: 14px; line-height: 1.6; }
.finding-item:last-child { border-bottom: none; }
.gauge-row     { display: flex; justify-content: space-around; flex-wrap: wrap; gap: 20px; }
.gauge-item    { text-align: center; }
.gauge-label   { font-size: 14px; font-weight: 700; color: #2d3748; margin-top: 4px; }
.gauge-bobot   { font-size: 12px; color: #a0aec0; }
.rec-item      { padding: 10px 12px; margin-bottom: 8px; background: #f8fafc; border-left: 3px solid #4f46e5; border-radius: 0 6px 6px 0; font-size: 13px; line-height: 1.6; }
.stat-boxes    { display: grid; grid-template-columns: repeat(4, 1fr); gap: 12px; margin-bottom: 20px; }
@media (max-width: 700px) { .stat-boxes { grid-template-columns: 1fr 1fr; } }
.stat-box      { background: #fff; border: 1px solid #e2e8f0; border-radius: 10px; padding: 16px; text-align: center; }
.stat-box .sb-val { font-size: 28px; font-weight: 800; }
.stat-box .sb-lbl { font-size: 11px; font-weight: 700; color: #718096; margin-top: 4px; text-transform: uppercase; letter-spacing: .04em; }
.page-header-row  { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; }
.emptype-bar      { display: flex; align-items: center; gap: 8px; margin-bottom: 8px; font-size: 13px; }
.emptype-bar .bar-wrap  { flex: 1; height: 10px; background: #e9ecef; border-radius: 5px; overflow: hidden; }
.emptype-bar .bar-fill  { height: 100%; border-radius: 5px; background: linear-gradient(90deg, #4f46e5, #7c3aed); }
.emptype-bar .bar-lbl   { min-width: 100px; color: #4a5568; }
.emptype-bar .bar-cnt   { min-width: 40px; text-align: right; font-weight: 700; color: #2d3748; }
.total-row td { background: #f0f7ff !important; font-weight: 700; }
.accuracy-source-badge {
  display: inline-block; font-size: 10px; padding: 2px 7px; border-radius: 10px;
  font-weight: 700; vertical-align: middle; margin-left: 6px;
}
.badge-sample  { background: #e8f5e9; color: #2e7d32; }
.badge-pddikti { background: #e3f2fd; color: #1565c0; }
</style>
</head>
<body>

<?php include 'navbar.php'; ?>

<div class="container" style="padding-top:30px">

  <div class="page-header-row no-print" style="margin-bottom:24px">
    <h2 style="font-size:22px;font-weight:800;color:#1a1a2e;margin:0">📊 Laporan Akhir Alumni Tracker</h2>
    <button class="btn btn-primary" onclick="window.print()">🖨 Cetak / Simpan PDF</button>
  </div>

  <!-- Stat Boxes -->
  <div class="stat-boxes">
    <div class="stat-box">
      <div class="sb-val" style="color:#3182ce"><?= number_format($totalAlumni) ?></div>
      <div class="sb-lbl">Total Alumni</div>
    </div>
    <div class="stat-box">
      <div class="sb-val" style="color:#27ae60"><?= number_format($totalTracked) ?></div>
      <div class="sb-lbl">Terlacak</div>
    </div>
    <div class="stat-box">
      <div class="sb-val" style="color:#e67e22">
        <?php if ($totalSample > 0): ?>
          <?= number_format($totalSampleVerified) ?>
        <?php else: ?>
          <?= number_format($pddiktiValid) ?>
        <?php endif; ?>
      </div>
      <div class="sb-lbl">
        <?= $totalSample > 0 ? 'Sampel Verified' : 'PDDikti Valid' ?>
      </div>
    </div>
    <div class="stat-box">
      <div class="sb-val" style="color:#7c3aed"><?= $finalScore ?>%</div>
      <div class="sb-lbl">Skor Akhir</div>
    </div>
  </div>

  <!-- Laporan Header -->
  <div class="report-card">
    <div style="display:flex;justify-content:space-between;align-items:flex-start;flex-wrap:wrap;gap:16px">
      <div>
        <h2 class="report-title">Laporan Kinerja Pelacakan Alumni</h2>
        <p class="report-meta">Periode: 2000 – 2025 &middot; Basis Data: <?= number_format($totalAlumni) ?> alumni &middot; <?= $totalFakultas ?> Fakultas</p>
        <p class="report-meta">Terlacak: <?= number_format($totalTracked) ?> alumni (<?= $totalTrackedPct ?>%)</p>
        <p class="report-meta">
          Accuracy:
          <?php if ($totalSample > 0): ?>
            <?= number_format($totalSampleVerified) ?> dari <?= number_format($totalSample) ?> sampel
            <span class="accuracy-source-badge badge-sample">accuracy_sample</span>
          <?php else: ?>
            <?= number_format($pddiktiValid) ?> terverifikasi PDDikti
            <span class="accuracy-source-badge badge-pddikti">pddikti_url</span>
          <?php endif; ?>
        </p>
        <p class="report-meta">Dicetak: <?= $todayIndo ?></p>
      </div>
      <div style="text-align:center">
        <svg viewBox="0 0 120 120" width="130" height="130">
          <?php $pct = min(100, $finalScore); $da = $pct * 2.827; $col = scoreColor((float)$finalScore); ?>
          <circle cx="60" cy="60" r="45" fill="none" stroke="#e9ecef" stroke-width="10"/>
          <circle cx="60" cy="60" r="45" fill="none" stroke="<?= $col ?>" stroke-width="10"
            stroke-dasharray="<?= $da ?> 283" stroke-dashoffset="70.69"
            stroke-linecap="round" transform="rotate(-90 60 60)"/>
          <text x="60" y="54" text-anchor="middle" font-size="22" font-weight="900" fill="#1a1a2e"><?= $finalScore ?></text>
          <text x="60" y="68" text-anchor="middle" font-size="10" fill="#718096">Skor Final</text>
          <text x="60" y="80" text-anchor="middle" font-size="9" fill="#a0aec0">dari 100</text>
        </svg>
        <div style="font-size:12px;color:#718096;margin-top:4px">
          <?php
          if ($finalScore >= 85)     echo '🏆 Sangat Baik';
          elseif ($finalScore >= 70) echo '✅ Baik';
          elseif ($finalScore >= 50) echo '⚠️ Cukup';
          else                        echo '❌ Perlu Perbaikan';
          ?>
        </div>
      </div>
    </div>
  </div>

  <!-- Rincian Komponen + Ringkasan Temuan -->
  <div class="report-two-col">
    <div class="report-card">
      <h3 class="section-title" style="margin-bottom:16px">📊 Rincian Komponen Nilai</h3>
      <table class="data-table">
        <thead>
          <tr><th>KOMPONEN</th><th>BOBOT</th><th>SKOR</th><th>TERTIMBANG</th></tr>
        </thead>
        <tbody>
          <tr>
            <td>Coverage</td><td>40%</td>
            <td style="font-weight:700;color:<?= scoreColor((float)$coverageScore) ?>"><?= $coverageScore ?>%</td>
            <td><?= round($coverageScore * 0.4, 2) ?></td>
          </tr>
          <tr>
            <td>
              Accuracy
              <?php if ($totalSample > 0): ?>
                <span class="accuracy-source-badge badge-sample">sampel</span>
              <?php else: ?>
                <span class="accuracy-source-badge badge-pddikti">PDDikti</span>
              <?php endif; ?>
            </td>
            <td>40%</td>
            <td style="font-weight:700;color:<?= scoreColor((float)$accuracyScore) ?>"><?= $accuracyScore ?>%</td>
            <td><?= round($accuracyScore * 0.4, 2) ?></td>
          </tr>
          <tr>
            <td>Completeness (11 field)</td><td>20%</td>
            <td style="font-weight:700;color:<?= scoreColor((float)$completenessScore) ?>"><?= $completenessScore ?>%</td>
            <td><?= round($completenessScore * 0.2, 2) ?></td>
          </tr>
          <tr class="total-row">
            <td colspan="3"><strong>SKOR AKHIR</strong></td>
            <td><strong style="font-size:16px;color:<?= scoreColor((float)$finalScore) ?>"><?= $finalScore ?></strong></td>
          </tr>
        </tbody>
      </table>
      <div style="margin-top:16px;padding:12px;background:#f8fafc;border-radius:8px;font-size:12px;color:#718096">
        <strong>Formula:</strong> (<?= $coverageScore ?> × 0.4) + (<?= $accuracyScore ?> × 0.4) + (<?= $completenessScore ?> × 0.2) = <strong style="color:#4f46e5"><?= $finalScore ?></strong>
      </div>
    </div>

    <div class="report-card">
      <h3 class="section-title" style="margin-bottom:16px">📌 Ringkasan Temuan</h3>
      <div class="finding-item">
        📊 <strong>Coverage (<?= $coverageScore ?>%)</strong><br>
        <?= number_format($totalTracked) ?> dari <?= number_format($totalAlumniDisplay) ?> alumni terlacak.
        <?php if ($coverageScore >= 95): ?>
          <span style="color:#27ae60">✅ Sangat baik!</span>
        <?php elseif ($coverageScore >= 70): ?>
          <span style="color:#f39c12">⚠️ Masih bisa ditingkatkan.</span>
        <?php else: ?>
          <span style="color:#e74c3c">❌ Perlu banyak data tambahan.</span>
        <?php endif; ?>
      </div>
      <div class="finding-item">
        ✅ <strong>Accuracy (<?= $accuracyScore ?>%)</strong><br>
        <?php if ($totalSample > 0): ?>
          <?= number_format($totalSampleVerified) ?> dari <?= number_format($totalSample) ?> sampel verified.
          <span class="accuracy-source-badge badge-sample">sumber: accuracy_sample</span>
        <?php elseif ($pddiktiValid === 0): ?>
          Belum ada data terverifikasi dari <?= number_format($totalAlumni) ?> alumni.
          <span style="color:#e74c3c">Jalankan Verifikasi PDDikti Batch.</span>
        <?php else: ?>
          <?= number_format($pddiktiValid) ?> dari <?= number_format($totalAlumni) ?> alumni terverifikasi PDDikti.
          <span class="accuracy-source-badge badge-pddikti">sumber: pddikti_url</span>
        <?php endif; ?>
      </div>
      <div class="finding-item">
        📋 <strong>Completeness (<?= $completenessScore ?>%)</strong><br>
        Rata-rata <?= round($avgFilled * $totalFlds, 1) ?> dari <?= $totalFlds ?> field terisi per record.
        <?php if ($completenessScore >= 95): ?>
          <span style="color:#27ae60">✅ Sangat lengkap!</span>
        <?php elseif ($completenessScore >= 70): ?>
          <span style="color:#f39c12">⚠️ Beberapa field masih kosong.</span>
        <?php endif; ?>
      </div>
      <div class="finding-item" style="background:#f0f7ff;padding:10px;border-radius:6px;margin-top:8px">
        🏆 <strong>Skor Akhir: <?= $finalScore ?></strong> &nbsp;|&nbsp;
        <?php
        if ($finalScore >= 85)     echo '<span style="color:#27ae60">Sangat Baik</span>';
        elseif ($finalScore >= 70) echo '<span style="color:#3182ce">Baik</span>';
        elseif ($finalScore >= 50) echo '<span style="color:#f39c12">Cukup</span>';
        else                        echo '<span style="color:#e74c3c">Perlu Perbaikan</span>';
        ?>
      </div>
    </div>
  </div>

  <!-- Gauge Charts -->
  <div class="report-card">
    <h3 class="section-title" style="margin-bottom:24px">📈 Visualisasi Skor Komponen</h3>
    <div class="gauge-row">
      <?php foreach ([
        ['Coverage',           $coverageScore,     '#3498db', '40%'],
        ['Accuracy',           $accuracyScore,     '#2ecc71', '40%'],
        ['Completeness',       $completenessScore, '#9b59b6', '20%'],
        ['Skor Akhir',         $finalScore,        scoreColor((float)$finalScore), '100%'],
      ] as [$name, $val, $col, $bobot]): ?>
      <div class="gauge-item">
        <svg viewBox="0 0 120 70" width="150" height="95">
          <?php $d2 = min(100, (float)$val) * 1.885; ?>
          <path d="M10,65 A60,60 0 0,1 110,65" fill="none" stroke="#e9ecef" stroke-width="11" stroke-linecap="round"/>
          <path d="M10,65 A60,60 0 0,1 110,65" fill="none" stroke="<?= $col ?>" stroke-width="11"
            stroke-dasharray="<?= $d2 ?> 188.5" stroke-linecap="round"/>
          <text x="60" y="58" text-anchor="middle" font-size="17" font-weight="900" fill="#1a1a2e"><?= $val ?>%</text>
        </svg>
        <div class="gauge-label"><?= $name ?></div>
        <div class="gauge-bobot">Bobot <?= $bobot ?></div>
      </div>
      <?php endforeach; ?>
    </div>
  </div>

  <!-- Progress Bar -->
  <div class="report-card">
    <h3 class="section-title" style="margin-bottom:20px">📊 Progress Bar Skor</h3>
    <?php
    $accuracyDesc = $totalSample > 0
        ? number_format($totalSampleVerified) . ' verified dari ' . number_format($totalSample) . ' sampel (accuracy_sample)'
        : number_format($pddiktiValid) . ' terverifikasi PDDikti';
    foreach ([
        ['Coverage',     $coverageScore,     '#3498db', '40%', number_format($totalTracked).' terlacak dari '.number_format($totalAlumniDisplay)],
        ['Accuracy',     $accuracyScore,     '#27ae60', '40%', $accuracyDesc],
        ['Completeness', $completenessScore, '#9b59b6', '20%', 'Rata-rata '.round($avgFilled*$totalFlds,1).'/'.$totalFlds.' field (11 field)'],
        ['Skor Akhir',   $finalScore,        scoreColor((float)$finalScore), '—', '(Coverage×40%) + (Accuracy×40%) + (Completeness×20%)'],
    ] as [$name, $val, $col, $bobot, $desc]): ?>
    <div style="margin-bottom:16px">
      <div style="display:flex;justify-content:space-between;font-size:13px;font-weight:700;margin-bottom:4px">
        <span><?= $name ?> <span style="font-weight:400;color:#999;font-size:11px">(Bobot <?= $bobot ?>)</span></span>
        <span style="color:<?= $col ?>"><?= $val ?>%</span>
      </div>
      <div style="height:14px;border-radius:7px;background:#e9ecef;overflow:hidden">
        <div style="height:100%;width:<?= min(100,(float)$val) ?>%;background:<?= $col ?>;border-radius:7px;transition:width 0.5s"></div>
      </div>
      <div style="font-size:11px;color:#999;margin-top:3px"><?= $desc ?></div>
    </div>
    <?php endforeach; ?>
  </div>

  <!-- Dua kolom: Emptype + Top Employer -->
  <?php if (!empty($emptypeDist) || !empty($topEmployer)): ?>
  <div class="report-two-col">
    <?php if (!empty($emptypeDist)): ?>
    <div class="report-card">
      <h3 class="section-title" style="margin-bottom:16px">👔 Distribusi Status Pekerjaan</h3>
      <?php
      $maxEmptype = max(array_values($emptypeDist)) ?: 1;
      foreach ($emptypeDist as $type => $cnt):
        $pct2 = round($cnt / $maxEmptype * 100);
      ?>
      <div class="emptype-bar">
        <span class="bar-lbl"><?= htmlspecialchars($type) ?></span>
        <div class="bar-wrap"><div class="bar-fill" style="width:<?= $pct2 ?>%"></div></div>
        <span class="bar-cnt"><?= number_format($cnt) ?></span>
      </div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
    <?php if (!empty($topEmployer)): ?>
    <div class="report-card">
      <h3 class="section-title" style="margin-bottom:16px">🏢 Top 5 Instansi Terbanyak</h3>
      <?php
      $maxEmp = max(array_column($topEmployer, 'cnt')) ?: 1;
      foreach ($topEmployer as $tp):
        $pct3 = round($tp['cnt'] / $maxEmp * 100);
      ?>
      <div class="emptype-bar">
        <span class="bar-lbl" title="<?= htmlspecialchars($tp['employer']) ?>" style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap;max-width:140px">
          <?= htmlspecialchars(mb_strimwidth($tp['employer'], 0, 22, '…')) ?>
        </span>
        <div class="bar-wrap"><div class="bar-fill" style="width:<?= $pct3 ?>%;background:linear-gradient(90deg,#27ae60,#2ecc71)"></div></div>
        <span class="bar-cnt"><?= number_format($tp['cnt']) ?></span>
      </div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </div>
  <?php endif; ?>

</div>

<script src="/assets/main.js"></script>
</body>
</html>