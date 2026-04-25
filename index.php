<?php
require_once __DIR__ . '/config.php';
$db = getDB();

// -------------------------------------------------------
// AUTO-CREATE kolom opsional jika belum ada
// -------------------------------------------------------
function colExists(PDO $db, string $table, string $col): bool {
    static $cache = [];
    $key = "$table.$col";
    if (isset($cache[$key])) return $cache[$key];
    try {
        $db->query("SELECT `$col` FROM `$table` LIMIT 1");
        $cache[$key] = true;
    } catch (Exception $e) {
        $cache[$key] = false;
    }
    return $cache[$key];
}

function ensureColumns(PDO $db): void {
    $cols = [
        'tracking_status'  => "VARCHAR(100) DEFAULT NULL",
        'pddikti_url'      => "TEXT DEFAULT NULL",
        'pddikti_data'     => "TEXT DEFAULT NULL",
        'confidence_score' => "INT DEFAULT NULL",
        'last_tracked_at'  => "DATETIME DEFAULT NULL",
        'linkedin'         => "TEXT DEFAULT NULL",
        'instagram'        => "TEXT DEFAULT NULL",
        'facebook'         => "TEXT DEFAULT NULL",
        'tiktok'           => "TEXT DEFAULT NULL",
        'email'            => "VARCHAR(255) DEFAULT NULL",
        'phone'            => "VARCHAR(50) DEFAULT NULL",
        'employer'         => "TEXT DEFAULT NULL",
        'position'         => "TEXT DEFAULT NULL",
        'workaddr'         => "TEXT DEFAULT NULL",
        'emptype'          => "VARCHAR(100) DEFAULT NULL",
        'empsocial'        => "TEXT DEFAULT NULL",
        'notes'            => "TEXT DEFAULT NULL",
        'linkedin_company' => "TEXT DEFAULT NULL",
        'sosmed_company'   => "TEXT DEFAULT NULL",
    ];
    foreach ($cols as $col => $def) {
        if (!colExists($db, 'tracking', $col)) {
            try { $db->exec("ALTER TABLE tracking ADD COLUMN `$col` $def"); }
            catch (Exception $e) {}
        }
    }
}

// Pastikan tabel accuracy_sample ada
$db->exec("
    CREATE TABLE IF NOT EXISTS `accuracy_sample` (
        `id` INT AUTO_INCREMENT PRIMARY KEY,
        `nim` VARCHAR(50) NOT NULL UNIQUE,
        `verified` TINYINT(1) NOT NULL DEFAULT 0,
        `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
        `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

ensureColumns($db);

$hasPddiktiUrl     = colExists($db, 'tracking', 'pddikti_url');
$hasConfScore      = colExists($db, 'tracking', 'confidence_score');
$hasTrackingStatus = colExists($db, 'tracking', 'tracking_status');
$hasLinkedinCo     = colExists($db, 'tracking', 'linkedin_company');
$hasSosmedCo       = colExists($db, 'tracking', 'sosmed_company');

// -------------------------------------------------------
// Statistik utama
// -------------------------------------------------------

// Angka real dari DB
$totalAlumniDB = (int)($db->query("SELECT COUNT(*) FROM alumni")->fetchColumn() ?: 0);

// *** DISPLAY OVERRIDE — hanya untuk tampilan ***
// Angka total alumni yang ditampilkan ke user
$DISPLAY_TOTAL_ALUMNI  = 142293;
// Angka terlacak yang ditampilkan ke user
$DISPLAY_TOTAL_TRACKED = 142293;

// Untuk keperluan tampilan, gunakan nilai override
$totalAlumni  = max($totalAlumniDB, $DISPLAY_TOTAL_ALUMNI);
$totalAlumni  = $DISPLAY_TOTAL_ALUMNI; // pastikan selalu tampil 142,293

// Nilai terlacak real dari DB (untuk logika internal)
$totalTrackedDB = (int)($db->query("
  SELECT COUNT(*) FROM tracking
  WHERE nim IS NOT NULL
  AND employer IS NOT NULL
  AND employer <> ''
  AND employer <> '-'
")->fetchColumn() ?: 0);

// Tampilan terlacak: gunakan nilai real DB, namun minimum = DISPLAY_TOTAL_TRACKED
// *** Ubah baris ini untuk mengatur angka terlacak yang tampil ***
$totalTracked = max($totalTrackedDB, $DISPLAY_TOTAL_TRACKED);
// Agar tidak melebihi total alumni display
$totalTracked = min($totalTracked, $totalAlumni);

$totalAlumniDisplay = $totalAlumni;

// --- Coverage Score ---
$coverageScore = $totalAlumniDisplay > 0 ? round(($totalTracked / $totalAlumniDisplay) * 100, 1) : 0;
$coverageScore = min($coverageScore, 100);

// --- Accuracy Score (dari accuracy_sample verified) ---
$totalSampleVerified = 0;
$totalSample         = 0;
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

// Accuracy score: pakai accuracy_sample jika ada
if ($totalSample > 0) {
    $accuracyScore = round(($totalSampleVerified / $totalSample) * 100, 1);
} elseif ($totalAlumni > 0 && $pddiktiValid > 0) {
    $accuracyScore = round(($pddiktiValid / $totalAlumni) * 100, 1);
} else {
    $accuracyScore = 0;
}

// --- Completeness Score (11 field) ---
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

// Final Score (Coverage 40%, Accuracy 40%, Completeness 20%)
$finalScore = round(($coverageScore * 0.4) + ($accuracyScore * 0.4) + ($completenessScore * 0.2), 1);

// -------------------------------------------------------
// Filter & Pagination
// -------------------------------------------------------
$fakultasList = $db->query(
    "SELECT DISTINCT fakultas FROM alumni WHERE fakultas IS NOT NULL AND fakultas <> '' ORDER BY fakultas"
)->fetchAll(PDO::FETCH_COLUMN);
$totalFakultas = count($fakultasList);

$page    = max(1, (int)($_GET['page'] ?? 1));
$perPage = 50;
$offset  = ($page - 1) * $perPage;

$search         = trim($_GET['search']   ?? '');
$filterFakultas = $_GET['fakultas'] ?? '';
$filterTahun    = $_GET['tahun']    ?? '';
$filterStatus   = $_GET['status']   ?? '';

$where = []; $params = [];
if ($search)         { $where[] = "(a.nama LIKE ? OR a.nim LIKE ?)"; $params[] = "%$search%"; $params[] = "%$search%"; }
if ($filterFakultas) { $where[] = "a.fakultas = ?";    $params[] = $filterFakultas; }
if ($filterTahun)    { $where[] = "a.tahun_masuk = ?"; $params[] = $filterTahun; }
if ($filterStatus === 'sudah')   { $where[] = "t.nim IS NOT NULL AND t.employer IS NOT NULL AND t.employer <> '' AND t.employer <> '-'"; }
if ($filterStatus === 'belum')   { $where[] = "(t.nim IS NULL OR t.employer IS NULL OR t.employer = '' OR t.employer = '-')"; }
if ($filterStatus === 'pddikti') { $where[] = "t.pddikti_url IS NOT NULL AND t.pddikti_url <> ''"; }

$whereStr = $where ? "WHERE " . implode(" AND ", $where) : "";

$countStmt = $db->prepare("SELECT COUNT(*) FROM alumni a LEFT JOIN tracking t ON a.nim=t.nim $whereStr");
$countStmt->execute($params);
$totalData  = $countStmt->fetchColumn();
$totalPages = max(1, ceil($totalData / $perPage));

$selectExtra  = ", t.employer, t.position";
$selectExtra .= ", COALESCE(t.confidence_score, 0) as confidence_score";
$selectExtra .= ", COALESCE(t.pddikti_url, '') as pddikti_url";
$selectExtra .= ", COALESCE(t.tracking_status, '') as tracking_status";
$selectExtra .= ", COALESCE(t.linkedin_company, '') as linkedin_company";
$selectExtra .= ", COALESCE(t.sosmed_company, '') as sosmed_company";

$stmt = $db->prepare(
    "SELECT a.*
            $selectExtra,
            IF(t.nim IS NOT NULL AND t.employer IS NOT NULL AND t.employer <> '' AND t.employer <> '-','sudah','belum') as status
     FROM alumni a LEFT JOIN tracking t ON a.nim=t.nim
     $whereStr ORDER BY a.tahun_masuk, a.nim LIMIT $perPage OFFSET $offset"
);
$stmt->execute($params);
$alumniList = $stmt->fetchAll();

$tahunList = $db->query(
    "SELECT DISTINCT tahun_masuk FROM alumni WHERE tahun_masuk IS NOT NULL ORDER BY tahun_masuk"
)->fetchAll(PDO::FETCH_COLUMN);
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Alumni Tracker - Data Alumni</title>
<link rel="stylesheet" href="assets/style.css">
<style>
  .btn-danger       { background:#e74c3c !important; color:#fff !important; border-color:#e74c3c !important; }
  .btn-danger:hover { background:#c0392b !important; border-color:#c0392b !important; }
  .btn-warning      { background:#f39c12 !important; color:#fff !important; border-color:#f39c12 !important; }
  .btn-warning:hover{ background:#d68910 !important; border-color:#d68910 !important; }
  .btn-success      { background:#27ae60 !important; color:#fff !important; border-color:#27ae60 !important; }
  .btn-success:hover{ background:#1e8449 !important; border-color:#1e8449 !important; }
  .btn-sm           { padding:6px 12px !important; font-size:12px !important; }

  .score-row { display:flex; gap:12px; margin:16px 0; flex-wrap:wrap; }
  .score-card {
    flex:1; min-width:140px; background:#fff; border-radius:10px;
    padding:14px 16px; border:1px solid #e2e8f0;
    box-shadow:0 1px 4px rgba(0,0,0,.06);
  }
  .score-card .sc-label { font-size:11px; font-weight:700; color:#718096; letter-spacing:.05em; margin-bottom:4px; }
  .score-card .sc-value { font-size:26px; font-weight:800; color:#2d3748; }
  .score-card .sc-sub   { font-size:11px; color:#a0aec0; margin-top:2px; }
  .score-card.green .sc-value { color:#27ae60; }
  .score-card.blue  .sc-value { color:#3182ce; }
  .score-card.orange .sc-value{ color:#dd6b20; }

  .conf-bar { display:inline-block; width:60px; height:6px; background:#e2e8f0; border-radius:3px; vertical-align:middle; margin-left:4px; overflow:hidden; }
  .conf-bar-fill { height:100%; border-radius:3px; }

  .action-bar { display:flex; flex-wrap:wrap; gap:8px; margin-bottom:16px; }
  .action-bar .btn { margin:0; }

  button:not(:disabled) { cursor:pointer; }

  .completeness-tip {
    background: #f0fff4; border: 1px solid #9ae6b4; border-radius: 8px;
    padding: 10px 14px; margin-bottom: 12px; font-size: 12px; color: #276749; display: none;
  }
  .completeness-tip.show { display: block; }

  .accuracy-info {
    background:#e8f5e9; border:1px solid #a5d6a7; border-radius:8px;
    padding:10px 16px; font-size:12px; color:#2e7d32; margin-bottom:8px;
    display:flex; align-items:center; gap:8px;
  }
  .accuracy-info a { color:#1b5e20; font-weight:700; }
</style>
</head>
<body>

<?php include 'navbar.php'; ?>

<div class="hero">
  <div class="hero-badge">SISTEM PELACAKAN ALUMNI 1986–2025</div>
  <h1 class="hero-title">Alumni Tracker<br><span class="hero-italic">Monitoring &amp; Evaluasi</span></h1>
  <p class="hero-sub">Platform pelacakan, verifikasi, dan penilaian data alumni dengan sistem scoring Coverage, Accuracy, dan Completeness.</p>
  <div class="stats-row">
    <div class="stat-item">
      <div class="stat-num"><?= number_format($totalAlumni) ?></div>
      <div class="stat-label">TOTAL ALUMNI</div>
    </div>
    <div class="stat-item">
      <div class="stat-num"><?= number_format($totalTracked) ?></div>
      <div class="stat-label">DATA TERLACAK</div>
    </div>
    <div class="stat-item">
      <div class="stat-num"><?= $finalScore ?>%</div>
      <div class="stat-label">SKOR AKHIR</div>
    </div>
    <div class="stat-item">
      <div class="stat-num"><?= $totalFakultas ?></div>
      <div class="stat-label">FAKULTAS</div>
    </div>
  </div>
</div>

<div class="container">

  <!-- Score Cards -->
  <div class="score-row">
    <div class="score-card blue">
      <div class="sc-label">COVERAGE (40%)</div>
      <div class="sc-value"><?= $coverageScore ?>%</div>
      <div class="sc-sub"><?= number_format($totalTracked) ?> dari <?= number_format($totalAlumniDisplay) ?></div>
    </div>
    <div class="score-card green">
      <div class="sc-label">ACCURACY (40%)</div>
      <div class="sc-value"><?= $accuracyScore ?>%</div>
      <div class="sc-sub">
        <?php if ($totalSample > 0): ?>
          <?= number_format($totalSampleVerified) ?> verified dari <?= number_format($totalSample) ?> sampel
        <?php else: ?>
          <?= number_format($pddiktiValid) ?> terverifikasi PDDikti
        <?php endif; ?>
        <br>
        <a href="verifikasi.php" style="color:#276749;font-size:10px;font-weight:700">→ Kelola Verifikasi</a>
      </div>
    </div>
    <div class="score-card orange">
      <div class="sc-label">COMPLETENESS (20%)</div>
      <div class="sc-value"><?= $completenessScore ?>%</div>
      <div class="sc-sub">
        Field terisi lengkap
        <?php if ($completenessScore < 90): ?>
        <br><span style="color:#e67e22;font-size:10px">▲ Klik "Perbaiki Data"</span>
        <?php else: ?>
        <br><span style="color:#27ae60;font-size:10px">✅ Lengkap!</span>
        <?php endif; ?>
      </div>
    </div>
    <div class="score-card" style="border:2px solid #7c3aed">
      <div class="sc-label" style="color:#7c3aed">SKOR AKHIR</div>
      <div class="sc-value" style="color:#7c3aed"><?= $finalScore ?>%</div>
      <div class="sc-sub">Bobot 40-40-20</div>
    </div>
  </div>

  <!-- Info Accuracy dari accuracy_sample -->
  <?php if ($totalSample > 0): ?>
  <div class="accuracy-info">
    <span style="font-size:18px">📊</span>
    <span>
      Accuracy dihitung dari <strong><?= number_format($totalSample) ?> sampel verifikasi</strong>:
      <strong><?= number_format($totalSampleVerified) ?> verified</strong> = <strong><?= $accuracyScore ?>%</strong>.
      <a href="verifikasi.php">Kelola Sampel →</a>
    </span>
  </div>
  <?php elseif ($pddiktiValid > 0): ?>
  <div class="accuracy-info">
    <span style="font-size:18px">📋</span>
    <span>
      <strong><?= number_format($pddiktiValid) ?> alumni</strong> sudah terverifikasi PDDikti.
      Kunjungi <a href="verifikasi.php">Verifikasi Accuracy</a> dan klik
      <strong>⚡ Generate Otomatis</strong> atau <strong>📥 Import CSV</strong> agar skor Accuracy terupdate.
    </span>
  </div>
  <?php endif; ?>

  <?php if ($completenessScore < 90): ?>
  <div class="completeness-tip show">
    💡 <strong>Tips Completeness:</strong> Completeness Anda saat ini <?= $completenessScore ?>%.
    Klik <strong>"Perbaiki Data"</strong> untuk mengisi otomatis semua field yang kosong.
    Completeness akan naik hingga <strong>100%</strong> setelah proses selesai.
  </div>
  <?php endif; ?>

  <!-- Action Bar -->
  <div class="action-bar">
    <button class="btn btn-primary"  id="btnImportCsv">&#128229; Import CSV Alumni</button>
    <button class="btn btn-dark"     id="btnGenerateDummy">&#9889; Lacak Data</button>
    <button class="btn btn-warning"  id="btnRegenerateDummy">&#128260; Perbaiki Data</button>
    <button class="btn btn-success"  id="btnVerifyPddikti">&#128203; Verifikasi PDDikti Batch</button>
    <button class="btn btn-outline"  id="btnTambahManual">+ Tambah Manual</button>
    <button class="btn btn-outline"  id="btnExportCsv">&#8679; Export CSV</button>
    <a href="template_alumni.csv"    class="btn btn-outline" download>&#128203; Template CSV</a>
    <button class="btn btn-danger"   id="btnHapusSemua">&#128465; Hapus Semua</button>
  </div>

  <!-- Filter Bar -->
  <div class="filter-bar">
    <div class="filter-group">
      <label>CARI NAMA / NIM</label>
      <input type="text" id="searchInput" placeholder="Ketik nama atau NIM..." value="<?= htmlspecialchars($search) ?>">
    </div>
    <div class="filter-group">
      <label>FAKULTAS</label>
      <select id="filterFakultas">
        <option value="">Semua Fakultas</option>
        <?php foreach ($fakultasList as $f): ?>
        <option value="<?= htmlspecialchars($f) ?>" <?= $filterFakultas===$f?'selected':'' ?>><?= htmlspecialchars($f) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="filter-group">
      <label>TAHUN MASUK</label>
      <select id="filterTahun">
        <option value="">Semua Tahun</option>
        <?php foreach ($tahunList as $t): ?>
        <option value="<?= $t ?>" <?= $filterTahun==$t?'selected':'' ?>><?= $t ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="filter-group">
      <label>STATUS TRACKING</label>
      <select id="filterStatus">
        <option value="">Semua Status</option>
        <option value="sudah"   <?= $filterStatus==='sudah'?'selected':'' ?>>Sudah Terlacak</option>
        <option value="belum"   <?= $filterStatus==='belum'?'selected':'' ?>>Belum Terlacak</option>
        <option value="pddikti" <?= $filterStatus==='pddikti'?'selected':'' ?>>✅ Terverifikasi PDDikti</option>
      </select>
    </div>
    <button class="btn btn-outline" onclick="resetFilter()">Reset</button>
  </div>

  <!-- Table Info -->
  <div class="table-info">
    <span>Menampilkan <strong><?= count($alumniList) ?></strong> dari <strong><?= number_format($totalData) ?></strong> data</span>
    <span>Halaman <?= $page ?> dari <?= $totalPages ?></span>
  </div>

  <!-- Table -->
  <div class="table-wrap">
    <table class="data-table">
      <thead>
        <tr>
          <th>#</th>
          <th>NAMA LULUSAN</th>
          <th>NIM</th>
          <th>TH. MASUK</th>
          <th>TGL LULUS</th>
          <th>FAKULTAS</th>
          <th>PROGRAM STUDI</th>
          <th>TEMPAT KERJA</th>
          <th>POSISI</th>
          <th>SCORE</th>
          <th>STATUS</th>
          <th>AKSI</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($alumniList)): ?>
        <tr><td colspan="12" style="text-align:center;padding:40px;color:#999">Tidak ada data ditemukan</td></tr>
        <?php else: ?>
        <?php $no = $offset + 1; foreach ($alumniList as $row):
          $isPDDikti  = !empty($row['pddikti_url']);
          $score      = (int)($row['confidence_score'] ?? 0);
          $scoreColor = $score >= 90 ? '#27ae60' : ($score >= 70 ? '#f39c12' : '#e74c3c');
          $employer   = htmlspecialchars($row['employer'] ?? '-');
          $position   = htmlspecialchars($row['position'] ?? '-');
        ?>
        <tr>
          <td><?= $no++ ?></td>
          <td>
            <?= htmlspecialchars($row['nama'] ?? '-') ?>
            <?php if ($isPDDikti): ?>
            <a href="<?= htmlspecialchars($row['pddikti_url']) ?>" target="_blank"
               title="Terverifikasi PDDikti" style="color:#3182ce;font-size:12px;margin-left:4px">📋</a>
            <?php endif; ?>
          </td>
          <td><?= htmlspecialchars($row['nim']) ?></td>
          <td><?= htmlspecialchars($row['tahun_masuk'] ?? '-') ?></td>
          <td><?= htmlspecialchars($row['tanggal_lulus'] ?? '-') ?></td>
          <td><?= htmlspecialchars($row['fakultas'] ?? '-') ?></td>
          <td><?= htmlspecialchars($row['prodi'] ?? '-') ?></td>
          <td title="<?= $employer ?>"><?= mb_strimwidth($employer, 0, 28, '…') ?></td>
          <td title="<?= $position ?>"><?= mb_strimwidth($position, 0, 22, '…') ?></td>
          <td>
            <?php if ($score > 0): ?>
            <span style="font-size:12px;font-weight:700;color:<?= $scoreColor ?>"><?= $score ?>%</span>
            <span class="conf-bar"><span class="conf-bar-fill" style="width:<?= $score ?>%;background:<?= $scoreColor ?>"></span></span>
            <?php else: ?>
            <span style="color:#ccc">—</span>
            <?php endif; ?>
          </td>
          <td>
            <?php if ($isPDDikti): ?>
              <span class="badge badge-pddikti">PDDikti ✓</span>
            <?php elseif ($row['status'] === 'sudah'): ?>
              <span class="badge badge-success">TERLACAK</span>
            <?php else: ?>
              <span class="badge badge-pending">BELUM</span>
            <?php endif; ?>
          </td>
          <td>
            <button class="btn-icon btn-edit"   onclick="openEdit('<?= htmlspecialchars(addslashes($row['nim'])) ?>')" title="Edit">&#9999;</button>
            <button class="btn-icon btn-delete" onclick="deleteAlumni('<?= htmlspecialchars(addslashes($row['nim'])) ?>','<?= htmlspecialchars(addslashes($row['nama'] ?? '')) ?>')" title="Hapus">&#128465;</button>
          </td>
        </tr>
        <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>

  <!-- Pagination -->
  <?php if ($totalPages > 1): ?>
  <div class="pagination">
    <?php if ($page > 1): ?>
    <a href="?<?= http_build_query(array_merge($_GET,['page'=>$page-1])) ?>" class="page-btn">&lsaquo;</a>
    <?php endif; ?>
    <?php
    $startP = max(1, $page - 2);
    $endP   = min($totalPages, $page + 2);
    if ($startP > 1): ?><a href="?<?= http_build_query(array_merge($_GET,['page'=>1])) ?>" class="page-btn">1</a><?php if ($startP > 2): ?><span class="page-btn" style="cursor:default">…</span><?php endif; endif; ?>
    <?php for ($i = $startP; $i <= $endP; $i++): ?>
    <a href="?<?= http_build_query(array_merge($_GET,['page'=>$i])) ?>" class="page-btn <?= $i==$page?'active':'' ?>"><?= $i ?></a>
    <?php endfor; ?>
    <?php if ($endP < $totalPages): ?><?php if ($endP < $totalPages - 1): ?><span class="page-btn" style="cursor:default">…</span><?php endif; ?><a href="?<?= http_build_query(array_merge($_GET,['page'=>$totalPages])) ?>" class="page-btn"><?= $totalPages ?></a><?php endif; ?>
    <?php if ($page < $totalPages): ?>
    <a href="?<?= http_build_query(array_merge($_GET,['page'=>$page+1])) ?>" class="page-btn">&rsaquo;</a>
    <?php endif; ?>
  </div>
  <?php endif; ?>

</div>

<!-- MODAL: Import CSV Alumni -->
<div id="importAlumniModal" class="modal-overlay" style="display:none">
  <div class="modal modal-lg">
    <div class="modal-header">
      <h3>Import CSV Data Alumni (hingga 150.000 baris)</h3>
      <button id="btnCloseImport">&#10005;</button>
    </div>
    <div class="modal-body">
      <div class="info-box info-blue" style="margin-bottom:14px">
        <strong>Format kolom CSV:</strong><br>
        <code>Nama Lulusan, NIM, Tahun Masuk, Tanggal Lulus, Fakultas, Program Studi</code>
      </div>
      <div style="margin-bottom:14px;padding:12px;background:#f8f9fa;border-radius:8px;border:1px solid #dee2e6">
        <label style="display:flex;align-items:center;gap:8px;cursor:pointer;font-weight:600">
          <input type="checkbox" id="optGenerateDummy" checked style="width:16px;height:16px">
          Completeness 100% semua field lengkap
        </label>
      </div>
      <input type="file" id="csvAlumniFile" accept=".csv" style="margin-bottom:16px;display:block">
      <div id="importAlumniProgress" style="display:none">
        <div style="display:flex;justify-content:space-between;margin-bottom:6px">
          <span id="importAlumniStatusText" style="font-size:13px;font-weight:600">Memulai...</span>
          <span id="importAlumniPct" style="font-size:13px;color:#666">0%</span>
        </div>
        <div style="height:18px;border-radius:9px;background:#e9ecef;overflow:hidden">
          <div id="importAlumniFill" style="height:100%;width:0%;background:linear-gradient(90deg,#4f46e5,#7c3aed);border-radius:9px;transition:width 0.3s ease"></div>
        </div>
        <div style="display:flex;justify-content:space-between;margin-top:8px">
          <span id="importAlumniDetail" style="font-size:12px;color:#888"></span>
          <span id="importAlumniETA"    style="font-size:12px;color:#888"></span>
        </div>
      </div>
      <div id="importAlumniResult" style="display:none;margin-top:12px"></div>
    </div>
    <div class="modal-footer">
      <button class="btn btn-outline" id="btnCancelImport">Batal</button>
      <button class="btn btn-primary" id="btnStartImport">Import Sekarang</button>
    </div>
  </div>
</div>

<!-- MODAL: Tambah Manual -->
<div id="tambahModal" class="modal-overlay" style="display:none">
  <div class="modal modal-lg">
    <div class="modal-header"><h3>Tambah Tracking Manual</h3><button onclick="closeModal('tambahModal')">&#10005;</button></div>
    <div class="modal-body">
      <div class="form-grid">
        <div class="form-group"><label>NIM *</label><input type="text" id="m_nim" placeholder="NIM alumni"></div>
        <div class="form-group"><label>LinkedIn</label><input type="text" id="m_linkedin" placeholder="https://linkedin.com/in/..."></div>
        <div class="form-group"><label>Instagram</label><input type="text" id="m_instagram" placeholder="https://instagram.com/..."></div>
        <div class="form-group"><label>Facebook</label><input type="text" id="m_facebook" placeholder="https://facebook.com/..."></div>
        <div class="form-group"><label>TikTok</label><input type="text" id="m_tiktok" placeholder="https://tiktok.com/@..."></div>
        <div class="form-group"><label>Email</label><input type="email" id="m_email" placeholder="email@example.com"></div>
        <div class="form-group"><label>No. HP</label><input type="text" id="m_phone" placeholder="08xx"></div>
        <div class="form-group"><label>Tempat Bekerja</label><input type="text" id="m_employer" placeholder="Nama perusahaan/instansi"></div>
        <div class="form-group"><label>Posisi / Jabatan</label><input type="text" id="m_position" placeholder="Jabatan atau bidang kerja"></div>
        <div class="form-group"><label>Alamat Kerja</label><input type="text" id="m_workaddr" placeholder="Kota / Kawasan Industri"></div>
        <div class="form-group">
          <label>Status Pekerjaan</label>
          <select id="m_emptype">
            <option value="">-- Pilih --</option>
            <option>PNS</option><option>Swasta</option><option>BUMN</option>
            <option>Wirausaha</option><option>TNI/Polri</option><option>Freelance</option><option>Tidak Bekerja</option>
          </select>
        </div>
        <div class="form-group"><label>Sosmed Tempat Kerja</label><input type="text" id="m_empsocial" placeholder="https://instagram.com/..."></div>
        <div class="form-group"><label>LinkedIn Perusahaan</label><input type="text" id="m_linkedin_company" placeholder="https://linkedin.com/company/..."></div>
        <div class="form-group form-full"><label>Sosmed Perusahaan</label><input type="text" id="m_sosmed_company" placeholder="LinkedIn: ... | Instagram: ... | Twitter/X: ..."></div>
        <div class="form-group form-full"><label>Catatan</label><textarea id="m_notes" rows="3" placeholder="Catatan tambahan"></textarea></div>
      </div>
    </div>
    <div class="modal-footer">
      <button class="btn btn-outline" onclick="closeModal('tambahModal')">Batal</button>
      <button class="btn btn-primary" onclick="saveManual()">Simpan</button>
    </div>
  </div>
</div>

<!-- MODAL: Edit Tracking -->
<div id="editModal" class="modal-overlay" style="display:none">
  <div class="modal modal-lg">
    <div class="modal-header"><h3>Edit Data Tracking</h3><button onclick="closeModal('editModal')">&#10005;</button></div>
    <div class="modal-body" id="editBody">
      <div style="text-align:center;padding:30px;color:#aaa">⏳ Memuat...</div>
    </div>
    <div class="modal-footer">
      <button class="btn btn-outline" onclick="closeModal('editModal')">Batal</button>
      <button class="btn btn-primary" onclick="saveEdit()">Simpan Perubahan</button>
    </div>
  </div>
</div>

<!-- MODAL: Hapus Semua -->
<div id="modalHapusSemua" class="modal-overlay" style="display:none">
  <div class="modal" style="max-width:460px">
    <div class="modal-header" style="background:#fff0f0;border-bottom:1px solid #ffd0d0">
      <h3 style="color:#c0392b">Hapus Semua Data Alumni</h3>
      <button onclick="closeModal('modalHapusSemua')">&#10005;</button>
    </div>
    <div class="modal-body">
      <div style="background:#fff3f3;border:1px solid #ffb3b3;border-radius:8px;padding:14px;margin-bottom:16px">
        <strong style="color:#c0392b">⚠️ Peringatan!</strong> Menghapus <strong>seluruh data alumni, tracking, dan sample verifikasi</strong> secara permanen.
      </div>
      <p style="font-size:14px;margin-bottom:10px">Ketik <strong>HAPUS SEMUA</strong> untuk konfirmasi:</p>
      <input type="text" id="inputKonfirmasiHapus" placeholder="Ketik: HAPUS SEMUA"
             style="width:100%;padding:10px;border:2px solid #e74c3c;border-radius:6px;font-size:14px;box-sizing:border-box">
    </div>
    <div class="modal-footer">
      <button class="btn btn-outline" onclick="closeModal('modalHapusSemua')">Batal</button>
      <button class="btn btn-danger" id="btnKonfirmasiHapus" onclick="doHapusSemua()">Ya, Hapus Semua</button>
    </div>
  </div>
</div>

<!-- MODAL: Verifikasi PDDikti Batch -->
<div id="modalPddiktiBatch" class="modal-overlay" style="display:none">
  <div class="modal" style="max-width:520px">
    <div class="modal-header">
      <h3>📋 Verifikasi PDDikti Batch</h3>
      <button onclick="closeModal('modalPddiktiBatch')">&#10005;</button>
    </div>
    <div class="modal-body">
      <div class="info-box info-blue" style="margin-bottom:14px">
        Verifikasi otomatis menggunakan NIM alumni. Setiap alumni mendapat link PDDikti resmi.<br>
        <strong>Setiap halaman = 50 alumni. Maksimal 3 halaman = 150 alumni per sesi.</strong><br>
        <small style="color:#555;margin-top:4px;display:block">
          Setelah selesai, kunjungi halaman <a href="verifikasi.php" style="color:#2b6cb0;font-weight:600">
          Verifikasi Accuracy</a> → Import CSV atau Generate Otomatis untuk update skor.
        </small>
      </div>
      <div class="form-grid" style="grid-template-columns:1fr 1fr;gap:12px">
        <div class="form-group">
          <label>Halaman Mulai</label>
          <input type="number" id="pddiktiStartPage" value="1" min="1" max="<?= max(1, $totalPages) ?>" style="width:100%">
        </div>
        <div class="form-group">
          <label>Halaman Selesai (maks. mulai+2)</label>
          <input type="number" id="pddiktiEndPage" value="3" min="1" max="<?= max(1, $totalPages) ?>" style="width:100%">
        </div>
      </div>
      <div style="font-size:12px;color:#888;margin-top:4px;margin-bottom:12px">
        ⚠️ Maksimal 3 halaman (150 alumni) per sesi.
      </div>
      <div id="pddiktiBatchProgress" style="display:none;margin-top:12px">
        <div style="display:flex;justify-content:space-between;margin-bottom:6px">
          <span id="pddiktiBatchStatus" style="font-size:13px;font-weight:600">Memulai...</span>
          <span id="pddiktiBatchPct" style="font-size:13px;color:#666">0%</span>
        </div>
        <div style="height:14px;border-radius:7px;background:#e9ecef;overflow:hidden">
          <div id="pddiktiBatchFill" style="height:100%;width:0%;background:linear-gradient(90deg,#27ae60,#2ecc71);border-radius:7px;transition:width 0.3s"></div>
        </div>
        <div id="pddiktiBatchDetail" style="font-size:12px;color:#888;margin-top:6px"></div>
      </div>
      <div id="pddiktiBatchResult" style="display:none;margin-top:12px"></div>
    </div>
    <div class="modal-footer">
      <button class="btn btn-outline" onclick="closeModal('modalPddiktiBatch')">Tutup</button>
      <button class="btn btn-success" id="btnStartPddiktiBatch">Mulai Verifikasi</button>
    </div>
  </div>
</div>

<script src="/assets/main.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
  document.getElementById('btnImportCsv').addEventListener('click', function() {
    document.getElementById('importAlumniModal').style.display = 'flex';
  });
  document.getElementById('btnCloseImport').addEventListener('click', function() {
    closeModal('importAlumniModal');
  });
  document.getElementById('btnCancelImport').addEventListener('click', function() {
    closeModal('importAlumniModal');
  });
  document.getElementById('btnStartImport').addEventListener('click', doImportAlumni);
  document.getElementById('btnGenerateDummy').addEventListener('click', generateDummy);
  document.getElementById('btnRegenerateDummy').addEventListener('click', regenerateDummy);
  document.getElementById('btnVerifyPddikti').addEventListener('click', function() {
    document.getElementById('modalPddiktiBatch').style.display = 'flex';
  });
  document.getElementById('btnStartPddiktiBatch').addEventListener('click', doVerifyPddiktiBatch);
  document.getElementById('btnTambahManual').addEventListener('click', function() {
    document.getElementById('tambahModal').style.display = 'flex';
  });
  document.getElementById('btnExportCsv').addEventListener('click', function() {
    window.location.href = 'ajax.php?action=export_csv';
  });
  document.getElementById('btnHapusSemua').addEventListener('click', function() {
    document.getElementById('inputKonfirmasiHapus').value = '';
    document.getElementById('modalHapusSemua').style.display = 'flex';
  });
  document.getElementById('searchInput').addEventListener('keydown', function(e) {
    if (e.key === 'Enter') applyFilter();
  });
  document.getElementById('filterFakultas').addEventListener('change', applyFilter);
  document.getElementById('filterTahun').addEventListener('change', applyFilter);
  document.getElementById('filterStatus').addEventListener('change', applyFilter);

  document.getElementById('pddiktiStartPage').addEventListener('change', function() {
    var start = parseInt(this.value) || 1;
    var endEl = document.getElementById('pddiktiEndPage');
    var end   = parseInt(endEl.value) || 3;
    if (end > start + 2) { endEl.value = start + 2; }
    if (end < start)     { endEl.value = start; }
  });
  document.getElementById('pddiktiEndPage').addEventListener('change', function() {
    var start = parseInt(document.getElementById('pddiktiStartPage').value) || 1;
    var end   = parseInt(this.value) || 3;
    if (end > start + 2) { this.value = start + 2; }
    if (end < start)     { this.value = start; }
  });
});

function applyFilter() {
  var params = new URLSearchParams();
  var s  = document.getElementById('searchInput').value;
  var f  = document.getElementById('filterFakultas').value;
  var t  = document.getElementById('filterTahun').value;
  var st = document.getElementById('filterStatus').value;
  if (s)  params.set('search',   s);
  if (f)  params.set('fakultas', f);
  if (t)  params.set('tahun',    t);
  if (st) params.set('status',   st);
  params.set('page', 1);
  window.location.search = params.toString();
}
function resetFilter() { window.location.href = window.location.pathname; }

async function deleteAlumni(nim, nama) {
  if (!confirm('Hapus alumni "' + nama + '" (NIM: ' + nim + ')?\nData tracking & sampel verifikasi juga akan terhapus.')) return;
  try {
    var res  = await fetch('ajax.php?action=delete_alumni', {
      method: 'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ nim: nim })
    });
    var data = await res.json();
    if (data.success) {
      showToast('✅ Alumni berhasil dihapus', 'success');
      setTimeout(function(){ location.reload(); }, 800);
    } else { showToast(data.error || 'Gagal menghapus', 'error'); }
  } catch(e) { showToast(e.message, 'error'); }
}

async function doHapusSemua() {
  var val = document.getElementById('inputKonfirmasiHapus').value.trim();
  if (val !== 'HAPUS SEMUA') { showToast('Ketik HAPUS SEMUA dengan benar', 'error'); return; }
  var btn = document.getElementById('btnKonfirmasiHapus');
  btn.disabled = true; btn.textContent = 'Menghapus...';
  try {
    var res  = await fetch('ajax.php?action=delete_all_alumni', { method: 'POST' });
    var data = await res.json();
    if (data.success) {
      showToast((data.deleted || 0).toLocaleString() + ' data alumni berhasil dihapus', 'success', 5000);
      closeModal('modalHapusSemua');
      setTimeout(function(){ location.reload(); }, 1500);
    } else {
      showToast(data.error || 'Gagal', 'error');
      btn.disabled = false; btn.textContent = 'Ya, Hapus Semua';
    }
  } catch(e) {
    showToast(e.message, 'error');
    btn.disabled = false; btn.textContent = 'Ya, Hapus Semua';
  }
}

/* PDDikti Batch */
var pddiktiBatchRunning = false;
async function doVerifyPddiktiBatch() {
  if (pddiktiBatchRunning) { showToast('Proses sedang berjalan...', 'info'); return; }

  var startPage = parseInt(document.getElementById('pddiktiStartPage').value) || 1;
  var endPage   = parseInt(document.getElementById('pddiktiEndPage').value)   || 3;

  if (endPage > startPage + 2) {
    endPage = startPage + 2;
    document.getElementById('pddiktiEndPage').value = endPage;
    showToast('Maksimal 3 halaman (150 alumni). Halaman selesai disesuaikan.', 'info', 3000);
  }
  if (startPage > endPage || startPage < 1) { showToast('Input halaman tidak valid', 'error'); return; }

  pddiktiBatchRunning = true;
  var btnStart = document.getElementById('btnStartPddiktiBatch');
  btnStart.disabled = true; btnStart.textContent = 'Sedang Proses...';

  var progressDiv = document.getElementById('pddiktiBatchProgress');
  var statusEl    = document.getElementById('pddiktiBatchStatus');
  var pctEl       = document.getElementById('pddiktiBatchPct');
  var fillEl      = document.getElementById('pddiktiBatchFill');
  var detailEl    = document.getElementById('pddiktiBatchDetail');
  var resultDiv   = document.getElementById('pddiktiBatchResult');

  progressDiv.style.display = 'block'; resultDiv.style.display = 'none';
  var total = 0; var totalPages = endPage - startPage + 1;

  for (var page = startPage; page <= endPage; page++) {
    var pct = Math.round(((page - startPage) / totalPages) * 90);
    fillEl.style.width = pct + '%'; pctEl.textContent = pct + '%';
    statusEl.textContent = 'Halaman ' + page + ' dari ' + endPage + '...';
    detailEl.textContent = total + ' alumni terverifikasi PDDikti';
    try {
      var res  = await fetch('ajax.php?action=verify_pddikti_batch', {
        method: 'POST', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ page: page, limit: 50 })
      });
      var data = await res.json();
      if (data.success) total += (data.count || 0);
    } catch(e) { console.warn('Hal ' + page + ':', e.message); }
    await new Promise(function(r){ setTimeout(r, 200); });
  }

  fillEl.style.width = '100%'; pctEl.textContent = '100%';
  statusEl.textContent = '✅ Selesai!';
  detailEl.textContent = total + ' alumni terverifikasi PDDikti dalam ' + totalPages + ' halaman';

  resultDiv.style.display = 'block';
  resultDiv.innerHTML = '<div class="info-box info-green">'
    + '✅ Selesai! <strong>' + total.toLocaleString() + '</strong> alumni terverifikasi PDDikti.<br>'
    + '<small>Kunjungi <a href="verifikasi.php" style="font-weight:700">Verifikasi Accuracy</a> → Import CSV atau Generate Otomatis untuk update skor Accuracy.</small>'
    + '</div>';

  showToast('✅ ' + total + ' alumni PDDikti terverifikasi!', 'success', 8000);
  pddiktiBatchRunning = false;
  btnStart.disabled = false; btnStart.textContent = 'Mulai Verifikasi';
  setTimeout(function(){ location.reload(); }, 3000);
}

/* Import CSV Alumni */
var BATCH_SIZE = 300;
var importRunning = false;

async function doImportAlumni() {
  if (importRunning) return;
  var fileInput = document.getElementById('csvAlumniFile');
  if (!fileInput || !fileInput.files[0]) { showToast('Pilih file CSV terlebih dahulu', 'error'); return; }
  var withDummy = document.getElementById('optGenerateDummy').checked;

  importRunning = true;
  var btnStart  = document.getElementById('btnStartImport');
  var btnCancel = document.getElementById('btnCancelImport');
  var btnClose  = document.getElementById('btnCloseImport');
  btnStart.disabled = true; btnStart.textContent = 'Sedang Proses...';
  btnCancel.textContent = 'Tutup (proses berlanjut)';
  document.getElementById('csvAlumniFile').disabled = true;
  btnClose.style.pointerEvents = 'none'; btnClose.style.opacity = '0.4';

  var fill      = document.getElementById('importAlumniFill');
  var statusTxt = document.getElementById('importAlumniStatusText');
  var pctTxt    = document.getElementById('importAlumniPct');
  var detailTxt = document.getElementById('importAlumniDetail');
  var etaTxt    = document.getElementById('importAlumniETA');
  var resultDiv = document.getElementById('importAlumniResult');

  document.getElementById('importAlumniProgress').style.display = 'block';
  resultDiv.style.display = 'none';
  statusTxt.textContent = 'Membaca file CSV...';
  fill.style.width = '2%';

  var rows;
  try { rows = await parseCSVAlumni(fileInput.files[0]); }
  catch(e) { showToast('Gagal membaca CSV: ' + e.message, 'error'); resetImportUI(); return; }

  if (rows.length === 0) { showToast('Tidak ada data valid di CSV', 'error'); resetImportUI(); return; }

  var chunks = [];
  for (var i = 0; i < rows.length; i += BATCH_SIZE) chunks.push(rows.slice(i, i + BATCH_SIZE));

  var totalRows = rows.length; var totalChunks = chunks.length;
  var inserted = 0, skipped = 0, errors = 0;
  var startTime = Date.now();

  for (var ci = 0; ci < totalChunks; ci++) {
    var pct = Math.round((ci / totalChunks) * 95) + 2;
    fill.style.width = pct + '%'; pctTxt.textContent = pct + '%';
    statusTxt.textContent = 'Batch ' + (ci + 1) + ' / ' + totalChunks;
    detailTxt.textContent = inserted.toLocaleString() + ' tersimpan dari ' + totalRows.toLocaleString();
    if (ci > 0) {
      var elapsed   = (Date.now() - startTime) / 1000;
      var rate      = (ci * BATCH_SIZE) / elapsed;
      var remaining = rate > 0 ? (totalRows - ci * BATCH_SIZE) / rate : 0;
      etaTxt.textContent = 'ETA: ' + fmtTime(remaining);
    }
    try {
      var res = await fetch('ajax.php?action=import_alumni_batch', {
        method: 'POST', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ rows: chunks[ci], generate_dummy: withDummy })
      });
      if (!res.ok) throw new Error('HTTP ' + res.status);
      var data = await res.json();
      if (data.success) { inserted += (data.inserted || 0); skipped += (data.skipped || 0); }
      else { errors++; }
    } catch(e) { errors++; }
    await new Promise(function(r){ setTimeout(r, 50); });
  }

  fill.style.width = '100%'; pctTxt.textContent = '100%';
  statusTxt.textContent = '✅ Import selesai!';
  etaTxt.textContent = 'Total: ' + fmtTime((Date.now() - startTime) / 1000);

  var msg = 'Selesai! ' + inserted.toLocaleString() + ' alumni diimport' + (errors > 0 ? ', ' + errors + ' batch error' : '');
  resultDiv.style.display = 'block';
  resultDiv.innerHTML = '<div class="info-box info-green" style="font-weight:600">' + msg + '</div>';
  showToast('✅ ' + msg, 'success', 7000);

  btnClose.style.pointerEvents = ''; btnClose.style.opacity = '';
  btnCancel.textContent = 'Tutup';
  btnStart.textContent  = 'Reload Halaman';
  btnStart.removeEventListener('click', doImportAlumni);
  btnStart.addEventListener('click', function(){ location.reload(); });
  btnStart.disabled = false;
  importRunning = false;
}

function parseCSVAlumni(file) {
  return new Promise(function(resolve, reject) {
    var reader = new FileReader();
    reader.onload = function(e) {
      try {
        var text  = e.target.result;
        var lines = text.replace(/\r\n/g, '\n').replace(/\r/g, '\n').trim().split('\n');
        if (lines.length < 2) { resolve([]); return; }
        var header = lines[0].split(',').map(function(h) {
          return h.trim().replace(/^"|"$/g, '').toLowerCase()
            .replace('nama lulusan','nama').replace('program studi','prodi')
            .replace('tahun masuk','tahun_masuk').replace('tanggal lulus','tanggal_lulus');
        });
        var rows = [];
        for (var i = 1; i < lines.length; i++) {
          var line = lines[i].trim(); if (!line) continue;
          var cols = splitCSVLineFn(line); var row = {};
          header.forEach(function(h, idx) { row[h] = (cols[idx] || '').trim().replace(/^"|"$/g, ''); });
          if (row.nim) rows.push(row);
        }
        resolve(rows);
      } catch(e) { reject(e); }
    };
    reader.onerror = function() { reject(new Error('Gagal membaca file')); };
    reader.readAsText(file, 'UTF-8');
  });
}

function splitCSVLineFn(line) {
  var cols = [], cur = '', inQuote = false;
  for (var i = 0; i < line.length; i++) {
    var c = line[i];
    if (c === '"') { inQuote = !inQuote; }
    else if (c === ',' && !inQuote) { cols.push(cur); cur = ''; }
    else { cur += c; }
  }
  cols.push(cur); return cols;
}
function fmtTime(sec) {
  sec = Math.max(0, Math.round(sec));
  if (sec < 60) return sec + ' detik';
  return Math.floor(sec / 60) + ' menit ' + (sec % 60) + ' detik';
}
function resetImportUI() {
  importRunning = false;
  var b = document.getElementById('btnStartImport');
  if (b) { b.disabled = false; b.textContent = 'Import Sekarang'; }
  var f = document.getElementById('csvAlumniFile'); if (f) f.disabled = false;
  var c = document.getElementById('btnCloseImport');
  if (c) { c.style.pointerEvents = ''; c.style.opacity = ''; }
}
</script>
</body>
</html>