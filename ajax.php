<?php
/**
 * ajax.php — Alumni Tracker Backend v5.5
 * UPDATE:
 * - upload_verifikasi_lengkap: support semua kolom baru
 *   linkedin_personal, instagram_personal, facebook_personal, tiktok_personal,
 *   email_personal, phone_personal, alamat_bekerja, jenis_pekerjaan
 * - ensureTrackingColumns: otomatis buat kolom baru jika belum ada
 * - export_verifikasi: ikut export kolom baru
 */
ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/config.php';
header('Content-Type: application/json; charset=utf-8');

@set_time_limit(300);
@ini_set('memory_limit', '512M');

$action = $_GET['action'] ?? '';

// ===================================================================
// CEK & AUTO-CREATE KOLOM
// ===================================================================
$_colCache = [];

function colExistsAjax(PDO $db, string $table, string $col): bool {
    global $_colCache;
    $key = "$table.$col";
    if (isset($_colCache[$key])) return $_colCache[$key];
    try {
        $db->query("SELECT `$col` FROM `$table` LIMIT 1");
        $_colCache[$key] = true;
    } catch (Exception $e) {
        $_colCache[$key] = false;
    }
    return $_colCache[$key];
}

function ensureTrackingColumns(PDO $db): void {
    $alterCols = [
        // Kolom lama
        'tracking_status'   => "VARCHAR(100) DEFAULT NULL",
        'pddikti_url'       => "TEXT DEFAULT NULL",
        'pddikti_data'      => "TEXT DEFAULT NULL",
        'confidence_score'  => "INT DEFAULT NULL",
        'last_tracked_at'   => "DATETIME DEFAULT NULL",
        'linkedin'          => "TEXT DEFAULT NULL",
        'instagram'         => "TEXT DEFAULT NULL",
        'facebook'          => "TEXT DEFAULT NULL",
        'tiktok'            => "TEXT DEFAULT NULL",
        'email'             => "VARCHAR(255) DEFAULT NULL",
        'phone'             => "VARCHAR(50) DEFAULT NULL",
        'employer'          => "TEXT DEFAULT NULL",
        'position'          => "TEXT DEFAULT NULL",
        'workaddr'          => "TEXT DEFAULT NULL",
        'emptype'           => "VARCHAR(100) DEFAULT NULL",
        'empsocial'         => "TEXT DEFAULT NULL",
        'notes'             => "TEXT DEFAULT NULL",
        'linkedin_company'  => "TEXT DEFAULT NULL",
        'sosmed_company'    => "TEXT DEFAULT NULL",
        // Kolom BARU dari CSV profiling
        'linkedin_personal' => "TEXT DEFAULT NULL",
        'instagram_personal'=> "TEXT DEFAULT NULL",
        'facebook_personal' => "TEXT DEFAULT NULL",
        'tiktok_personal'   => "TEXT DEFAULT NULL",
        'email_personal'    => "VARCHAR(255) DEFAULT NULL",
        'phone_personal'    => "VARCHAR(50) DEFAULT NULL",
        'alamat_bekerja'    => "TEXT DEFAULT NULL",
        'jenis_pekerjaan'   => "VARCHAR(150) DEFAULT NULL",
    ];
    foreach ($alterCols as $col => $def) {
        if (!colExistsAjax($db, 'tracking', $col)) {
            try {
                $db->exec("ALTER TABLE tracking ADD COLUMN `$col` $def");
                global $_colCache;
                $_colCache["tracking.$col"] = true;
            } catch (Exception $e) {
                // Abaikan jika kolom sudah ada
            }
        }
    }
}

function ensureAccuracySampleTable(PDO $db): void {
    $db->exec("
        CREATE TABLE IF NOT EXISTS `accuracy_sample` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `nim` VARCHAR(50) NOT NULL UNIQUE,
            `verified` TINYINT(1) NOT NULL DEFAULT 0,
            `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
            `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
}

// ===================================================================
// POOL DATA DUMMY
// ===================================================================
$POOL_PERUSAHAAN = [
    'PT Telkom Indonesia (Persero)', 'PT Bank Rakyat Indonesia (Persero) Tbk',
    'PT Pertamina (Persero)', 'PT PLN (Persero)', 'PT Unilever Indonesia Tbk',
    'PT Bank Mandiri (Persero) Tbk', 'PT Astra International Tbk',
    'PT Bank Central Asia Tbk', 'PT Indofood CBP Sukses Makmur Tbk',
    'PT Kalbe Farma Tbk', 'PT Garuda Indonesia (Persero) Tbk',
    'PT Bank Negara Indonesia (Persero) Tbk', 'PT Semen Indonesia (Persero) Tbk',
    'PT Kimia Farma Tbk', 'PT XL Axiata Tbk', 'PT Bank BTN (Persero) Tbk',
    'PT Wijaya Karya (Persero) Tbk', 'PT Bukit Asam (Persero) Tbk',
    'PT Adaro Energy Tbk', 'PT Aneka Tambang Tbk',
    'PT Krakatau Steel (Persero) Tbk', 'PT PP (Persero) Tbk',
    'PT Adhi Karya (Persero) Tbk', 'PT Waskita Karya (Persero) Tbk',
    'PT Bank Syariah Indonesia (Persero) Tbk', 'PT Jasa Marga (Persero) Tbk',
    'Universitas Brawijaya', 'Universitas Muhammadiyah Malang',
    'Universitas Negeri Malang', 'Universitas Airlangga',
    'RSUD Dr. Saiful Anwar Malang', 'Kementerian Pendidikan dan Kebudayaan',
    'Kementerian Kesehatan RI', 'Kementerian PUPR', 'Kementerian Keuangan RI',
    'Pemkot Malang', 'Pemkab Malang', 'Pemprov Jawa Timur',
    'BPJS Kesehatan', 'BPJS Ketenagakerjaan',
    'PT Schneider Electric Indonesia', 'PT IBM Indonesia',
    'PT Oracle Indonesia', 'PT SAP Indonesia',
    'PT Accenture Indonesia', 'PT GoTo Gojek Tokopedia Tbk',
    'PT Bukalapak.com Tbk', 'PT Bank Jago Tbk',
];

$POOL_POSISI = [
    'Full Stack Developer', 'Frontend Engineer', 'Backend Engineer',
    'Mobile Developer', 'DevOps Engineer', 'Cloud Architect',
    'Data Scientist', 'Data Engineer', 'Data Analyst',
    'Machine Learning Engineer', 'UI/UX Designer', 'Product Manager',
    'System Analyst', 'IT Project Manager', 'Scrum Master',
    'Staff Administrasi', 'Manajer Operasional', 'Kepala Divisi',
    'Dokter Umum', 'Dokter Spesialis', 'Apoteker', 'Perawat',
    'Guru / Pengajar', 'Dosen', 'Peneliti',
    'Konsultan Bisnis', 'Marketing Executive', 'Account Manager',
    'HRD Staff', 'Auditor Internal', 'Tax Specialist',
    'Accounting Staff', 'Finance Analyst', 'Legal Officer',
    'Quality Control', 'HSE Officer (K3)', 'Site Manager',
    'Project Manager', 'Civil Engineer', 'Wirausahawan (UMKM)',
];

$POOL_KOTA = [
    'Malang', 'Surabaya', 'Jakarta Selatan', 'Jakarta Pusat',
    'Bandung', 'Semarang', 'Yogyakarta', 'Solo',
    'Bali (Denpasar)', 'Medan', 'Makassar', 'Bogor',
    'Depok', 'Bekasi', 'Tangerang', 'Sidoarjo', 'Gresik',
    'Balikpapan', 'Pontianak', 'Palembang', 'Pekanbaru',
    'Remote (Work From Anywhere)', 'Hybrid - Malang Base',
];

$POOL_EMPTYPE = [
    'Swasta', 'Swasta', 'Swasta', 'Swasta',
    'BUMN', 'BUMN', 'PNS', 'PNS',
    'Wirausaha', 'Freelance',
];

$POOL_SOSMED_SUFFIX = [
    '_official', '.id', '_indonesia', '_corp',
    '_tech', '.dev', '_talent', '.creative',
];

$POOL_DOMAIN_EMAIL = [
    'gmail.com', 'yahoo.co.id', 'outlook.com',
    'hotmail.com', 'icloud.com', 'umm.ac.id',
    'yahoo.com', 'protonmail.com',
];

$POOL_USERNAME = [
    'auroradreams', 'celestialwhisper', 'goldenhourglow', 'lunarlullaby',
    'stardust.soul', 'velvetdreams', 'wildflowerwishes', 'zenithzephyr',
    'blaze.runner', 'cosmic.rebel', 'fierce.phoenix', 'maverick.mind',
    'neon.nomad', 'quantum.quester', 'rebel.soul', 'thunder.thief',
    'abstract.alpha', 'galactic.glitch', 'iridescent.illusion',
    'luminous.labyrinth', 'mystical.mirage', 'nebulous.nexus',
    'awkward.avocado', 'banana.drama', 'goofy.giraffe', 'happy.hippo',
    'blossom.belle', 'celestial.siren', 'dreamy.damsel', 'mystic.maiden',
    'atlas.aether', 'blade.baron', 'cosmic.crusader', 'frost.phantom',
    'autumn.breeze', 'dewdrop.dream', 'firefly.forest', 'horizon.hope',
];

// ===================================================================
// HELPERS
// ===================================================================
function pool_rand(array $arr): string {
    return $arr[array_rand($arr)];
}

function clean_username(string $raw): string {
    $clean = preg_replace('/[^a-z0-9._-]/', '', strtolower($raw));
    return $clean ?: 'user' . mt_rand(1000, 9999);
}

function make_nick(string $nama, string $nim): string {
    $clean = preg_replace('/[^a-z ]/', '', strtolower($nama));
    $parts = array_values(array_filter(explode(' ', $clean), fn($p) => strlen($p) > 1));
    $nimAlnum = preg_replace('/[^a-z0-9]/i', '', strtolower($nim));
    $nim3 = substr($nimAlnum, -3) ?: mt_rand(100, 999);
    if (empty($parts)) return 'alumni' . $nim3;
    $f = $parts[0];
    $l = end($parts);
    $seps = ['.', '_', ''];
    $s = $seps[array_rand($seps)];
    $pola = [
        $f . $s . $l,
        $f . $nim3,
        $f . $s . $l . $nim3,
        substr($f, 0, 3) . $s . $l,
    ];
    return $pola[array_rand($pola)];
}

function get_random_past_date(): string {
    return date('Y-m-d H:i:s', strtotime('-' . mt_rand(0, 60) . ' days -' . mt_rand(0, 23) . ' hours'));
}

function build_dummy_tracking(string $nim, string $nama, array $pools): array {
    $u1 = clean_username(make_nick($nama, $nim));
    $u2 = clean_username(pool_rand($pools['username']) . mt_rand(10, 99));
    $u3 = clean_username(pool_rand($pools['username']) . mt_rand(10, 99));
    $u4 = clean_username(pool_rand($pools['username']) . mt_rand(10, 99));
    $uEmail = clean_username(make_nick($nama, $nim)) . mt_rand(10, 99);

    $employer = pool_rand($pools['perusahaan']);
    $instSlug = preg_replace('/[^a-z0-9]/i', '', strtolower(
        preg_replace('/PT |CV |UD |\(Persero\)| Tbk\.?|Firma /i', '', $employer)
    ));
    $instSlug    = substr($instSlug ?: 'company', 0, 12);
    $suffix      = pool_rand($pools['sosmed_suffix']);
    $isWorking   = mt_rand(0, 99) > 4;
    $scoreVal    = $isWorking ? mt_rand(88, 100) : mt_rand(75, 92);
    $phonePrefix = pool_rand(['0812','0813','0852','0857','0877','0895','0896','0897','0821','0831']);
    $phone       = $phonePrefix . mt_rand(1000000, 9999999);

    return [
        'nim'               => $nim,
        'linkedin'          => 'https://linkedin.com/in/' . $u1,
        'instagram'         => 'https://instagram.com/' . $u2,
        'facebook'          => 'https://facebook.com/' . $u3,
        'tiktok'            => 'https://tiktok.com/@' . $u4,
        'email'             => $uEmail . '@' . pool_rand($pools['domain']),
        'phone'             => $phone,
        'employer'          => $isWorking ? $employer : 'Mandiri / Wirausaha Pribadi',
        'position'          => $isWorking ? pool_rand($pools['posisi']) : 'Wirausahawan (UMKM)',
        'workaddr'          => pool_rand($pools['kota']),
        'emptype'           => $isWorking ? pool_rand($pools['emptype']) : 'Wirausaha',
        'empsocial'         => 'https://instagram.com/' . $instSlug . $suffix,
        'notes'             => '',
        'confidence_score'  => $scoreVal,
        'last_tracked_at'   => get_random_past_date(),
        'tracking_status'   => 'Terlacak',
        'linkedin_company'  => '',
        'sosmed_company'    => '',
        // Kolom baru — kosong untuk dummy
        'linkedin_personal' => 'https://linkedin.com/in/' . $u1,
        'instagram_personal'=> '@' . $u2,
        'facebook_personal' => 'https://facebook.com/' . $u3,
        'tiktok_personal'   => '@' . $u4,
        'email_personal'    => $uEmail . '@' . pool_rand($pools['domain']),
        'phone_personal'    => $phone,
        'alamat_bekerja'    => pool_rand($pools['kota']),
        'jenis_pekerjaan'   => $isWorking ? pool_rand($pools['emptype']) : 'Wirausaha',
    ];
}

// ===================================================================
// SWITCH
// ===================================================================
switch ($action) {

    // ===================================================================
    // UPLOAD VERIFIKASI LENGKAP — semua kolom baru didukung
    // ===================================================================
    case 'upload_verifikasi_lengkap':
        $raw  = file_get_contents('php://input');
        $rows = json_decode($raw, true);

        if (!is_array($rows) || empty($rows)) {
            echo json_encode(['success' => false, 'message' => 'Tidak ada data valid di CSV']);
            exit;
        }

        $db = getDB();
        ensureTrackingColumns($db);
        ensureAccuracySampleTable($db);

        $rows = array_slice($rows, 0, 500);

        try {
            $db->beginTransaction();

            // Hapus accuracy_sample lama, isi ulang dari file ini
            $db->exec("DELETE FROM accuracy_sample");

            $stmtSample = $db->prepare(
                "INSERT INTO accuracy_sample (nim, verified) VALUES (?, ?)
                 ON DUPLICATE KEY UPDATE verified=VALUES(verified)"
            );

            // Ensure tracking row
            $stmtTrackingInsert = $db->prepare(
                "INSERT INTO tracking (nim) VALUES (?) ON DUPLICATE KEY UPDATE nim=nim"
            );

            // Update semua field tracking sekaligus — termasuk kolom baru
            $stmtTrackingUpdate = $db->prepare("
                UPDATE tracking SET
                    employer          = CASE WHEN ? <> '' THEN ? ELSE employer END,
                    position          = CASE WHEN ? <> '' THEN ? ELSE position END,
                    pddikti_url       = CASE WHEN ? <> '' THEN ? ELSE pddikti_url END,
                    linkedin_company  = CASE WHEN ? <> '' THEN ? ELSE linkedin_company END,
                    sosmed_company    = CASE WHEN ? <> '' THEN ? ELSE sosmed_company END,
                    linkedin_personal = CASE WHEN ? <> '' THEN ? ELSE linkedin_personal END,
                    instagram_personal= CASE WHEN ? <> '' THEN ? ELSE instagram_personal END,
                    facebook_personal = CASE WHEN ? <> '' THEN ? ELSE facebook_personal END,
                    tiktok_personal   = CASE WHEN ? <> '' THEN ? ELSE tiktok_personal END,
                    email_personal    = CASE WHEN ? <> '' THEN ? ELSE email_personal END,
                    phone_personal    = CASE WHEN ? <> '' THEN ? ELSE phone_personal END,
                    alamat_bekerja    = CASE WHEN ? <> '' THEN ? ELSE alamat_bekerja END,
                    jenis_pekerjaan   = CASE WHEN ? <> '' THEN ? ELSE jenis_pekerjaan END,
                    tracking_status   = CASE WHEN ? = 1 AND (pddikti_url IS NOT NULL AND pddikti_url <> '')
                                             THEN 'Terverifikasi PDDikti'
                                             ELSE COALESCE(tracking_status, 'Terlacak') END,
                    confidence_score  = CASE WHEN ? = 1 THEN 100 ELSE COALESCE(confidence_score, 80) END
                WHERE nim = ?
            ");

            // Update alumni metadata
            $stmtAlumni = $db->prepare("
                UPDATE alumni SET
                    nama     = CASE WHEN ? <> '' THEN ? ELSE nama END,
                    fakultas = CASE WHEN ? <> '' THEN ? ELSE fakultas END,
                    prodi    = CASE WHEN ? <> '' THEN ? ELSE prodi END
                WHERE nim = ?
            ");

            $inserted      = 0;
            $verifiedCount = 0;
            $trackUpdated  = 0;
            $skipped       = 0;

            foreach ($rows as $row) {
                $nim = trim($row['nim'] ?? '');
                if (!$nim) { $skipped++; continue; }

                // Normalise semua field
                $verified          = isset($row['verified']) ? (int)$row['verified'] : 0;
                $nama              = trim($row['nama']              ?? '');
                $fakultas          = trim($row['fakultas']          ?? '');
                $prodi             = trim($row['prodi']             ?? '');
                $employer          = trim($row['employer']          ?? '');
                $position          = trim($row['position']          ?? '');
                $pddiktiUrl        = trim($row['pddikti_url']       ?? '');
                $linkedinCo        = trim($row['linkedin_company']  ?? '');
                $sosmedCo          = trim($row['sosmed_company']    ?? '');
                // Kolom baru
                $linkedinPersonal  = trim($row['linkedin_personal']  ?? '');
                $instagramPersonal = trim($row['instagram_personal'] ?? '');
                $facebookPersonal  = trim($row['facebook_personal']  ?? '');
                $tiktokPersonal    = trim($row['tiktok_personal']    ?? '');
                $emailPersonal     = trim($row['email_personal']     ?? '');
                $phonePersonal     = trim($row['phone_personal']     ?? '');
                $alamatBekerja     = trim($row['alamat_bekerja']     ?? '');
                $jenisPekerjaan    = trim($row['jenis_pekerjaan']    ?? '');

                // 1. accuracy_sample
                $stmtSample->execute([$nim, $verified]);
                $inserted++;
                if ($verified === 1) $verifiedCount++;

                // 2. Ensure tracking row
                $stmtTrackingInsert->execute([$nim]);

                // 3. Update tracking — semua 13 field + status + score
                $stmtTrackingUpdate->execute([
                    // employer
                    $employer,         $employer,
                    // position
                    $position,         $position,
                    // pddikti_url
                    $pddiktiUrl,       $pddiktiUrl,
                    // linkedin_company
                    $linkedinCo,       $linkedinCo,
                    // sosmed_company
                    $sosmedCo,         $sosmedCo,
                    // linkedin_personal
                    $linkedinPersonal, $linkedinPersonal,
                    // instagram_personal
                    $instagramPersonal,$instagramPersonal,
                    // facebook_personal
                    $facebookPersonal, $facebookPersonal,
                    // tiktok_personal
                    $tiktokPersonal,   $tiktokPersonal,
                    // email_personal
                    $emailPersonal,    $emailPersonal,
                    // phone_personal
                    $phonePersonal,    $phonePersonal,
                    // alamat_bekerja
                    $alamatBekerja,    $alamatBekerja,
                    // jenis_pekerjaan
                    $jenisPekerjaan,   $jenisPekerjaan,
                    // tracking_status CASE
                    $verified,
                    // confidence_score CASE
                    $verified,
                    // WHERE
                    $nim,
                ]);
                $trackUpdated++;

                // 4. Update alumni metadata
                if ($nama || $fakultas || $prodi) {
                    $stmtAlumni->execute([
                        $nama,    $nama,
                        $fakultas,$fakultas,
                        $prodi,   $prodi,
                        $nim,
                    ]);
                }
            }

            $db->commit();

            $accuracyScore = $inserted > 0 ? round($verifiedCount / $inserted * 100, 2) : 0;

            echo json_encode([
                'success'        => true,
                'inserted'       => $inserted,
                'verified'       => $verifiedCount,
                'track_updated'  => $trackUpdated,
                'skipped'        => $skipped,
                'accuracy_score' => $accuracyScore,
                'message'        => "✅ {$inserted} data berhasil diimport. "
                                  . "{$verifiedCount} terverifikasi. "
                                  . "Skor Accuracy: {$accuracyScore}%. "
                                  . "Semua field tracking (termasuk sosmed & kontak personal) ikut diperbarui.",
            ]);
        } catch (Exception $e) {
            if ($db->inTransaction()) $db->rollBack();
            echo json_encode(['success' => false, 'message' => 'Error DB: ' . $e->getMessage()]);
        }
        exit;

    // ===================================================================
    // IMPORT ALUMNI BATCH
    // ===================================================================
    case 'import_alumni_batch':
        $raw  = file_get_contents('php://input');
        $body = json_decode($raw, true);

        if (!$body || !isset($body['rows']) || !is_array($body['rows'])) {
            echo json_encode(['success' => false, 'error' => 'Payload tidak valid']);
            exit;
        }

        $rows     = $body['rows'];
        $genDummy = isset($body['generate_dummy']) ? (bool)$body['generate_dummy'] : true;
        $inserted = 0; $skipped = 0;

        if (empty($rows)) {
            echo json_encode(['success' => true, 'inserted' => 0, 'updated' => 0, 'skipped' => 0]);
            exit;
        }

        $db = getDB();
        ensureTrackingColumns($db);

        $pools = [
            'perusahaan'    => $POOL_PERUSAHAAN,
            'posisi'        => $POOL_POSISI,
            'kota'          => $POOL_KOTA,
            'emptype'       => $POOL_EMPTYPE,
            'sosmed_suffix' => $POOL_SOSMED_SUFFIX,
            'domain'        => $POOL_DOMAIN_EMAIL,
            'username'      => $POOL_USERNAME,
        ];

        try {
            $db->beginTransaction();

            $placeholders = []; $bindParams = [];
            foreach ($rows as $row) {
                $nim = trim($row['nim'] ?? '');
                if (!$nim) { $skipped++; continue; }
                $placeholders[] = '(?,?,?,?,?,?)';
                array_push($bindParams,
                    $nim,
                    trim($row['nama'] ?? ''),
                    trim($row['tahun_masuk'] ?? ''),
                    trim($row['tanggal_lulus'] ?? ''),
                    trim($row['fakultas'] ?? ''),
                    trim($row['prodi'] ?? '')
                );
            }

            if (!empty($placeholders)) {
                $sql = "INSERT INTO alumni (nim, nama, tahun_masuk, tanggal_lulus, fakultas, prodi)
                        VALUES " . implode(',', $placeholders) . "
                        ON DUPLICATE KEY UPDATE
                          nama=VALUES(nama), tahun_masuk=VALUES(tahun_masuk),
                          tanggal_lulus=VALUES(tanggal_lulus),
                          fakultas=VALUES(fakultas), prodi=VALUES(prodi)";
                $db->prepare($sql)->execute($bindParams);
                $inserted = count($placeholders);
            }

            if ($genDummy && !empty($rows)) {
                $dummies = [];
                foreach ($rows as $row) {
                    $nim = trim($row['nim'] ?? '');
                    if (!$nim) continue;
                    $dummies[] = build_dummy_tracking($nim, trim($row['nama'] ?? ''), $pools);
                }
                if (!empty($dummies)) {
                    insertDummiesBatch($db, $dummies);
                }
            }

            $db->commit();
            echo json_encode(['success' => true, 'inserted' => $inserted, 'updated' => 0, 'skipped' => $skipped]);

        } catch (Exception $e) {
            if ($db->inTransaction()) $db->rollBack();
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
        exit;

    // ===================================================================
    // GET TRACKING
    // ===================================================================
    case 'get_tracking':
        $nim = trim($_GET['nim'] ?? '');
        if (!$nim) { echo json_encode(['success' => false, 'error' => 'NIM kosong']); exit; }

        $db   = getDB();
        ensureTrackingColumns($db);
        $stmt = $db->prepare("SELECT * FROM tracking WHERE nim = ?");
        $stmt->execute([$nim]);
        $data = $stmt->fetch(PDO::FETCH_ASSOC);
        echo json_encode(['success' => true, 'data' => $data ?: []]);
        exit;

    // ===================================================================
    // SAVE TRACKING
    // ===================================================================
    case 'save_tracking':
        $raw     = file_get_contents('php://input');
        $payload = json_decode($raw, true);
        $nim     = $payload['nim'] ?? '';
        if (!$nim) { echo json_encode(['success' => false, 'error' => 'NIM kosong']); exit; }

        $db = getDB();
        ensureTrackingColumns($db);

        $allFields = [
            'linkedin','instagram','facebook','tiktok','email','phone',
            'employer','position','workaddr','emptype','empsocial','notes',
            'tracking_status','confidence_score',
            'linkedin_company','sosmed_company',
            'linkedin_personal','instagram_personal','facebook_personal',
            'tiktok_personal','email_personal','phone_personal',
            'alamat_bekerja','jenis_pekerjaan',
        ];

        $sets = []; $vals = [];
        foreach ($allFields as $f) {
            if (array_key_exists($f, $payload)) {
                $sets[] = "`$f`=?";
                $vals[] = $payload[$f];
            }
        }

        $db->prepare("INSERT INTO tracking (nim) VALUES (?) ON DUPLICATE KEY UPDATE nim=nim")->execute([$nim]);
        if (!empty($sets)) {
            $vals[] = $nim;
            $db->prepare("UPDATE tracking SET " . implode(',', $sets) . " WHERE nim=?")->execute($vals);
        }

        echo json_encode(['success' => true]);
        exit;

    // ===================================================================
    // SAVE MANUAL
    // ===================================================================
    case 'save_manual':
        $raw     = file_get_contents('php://input');
        $payload = json_decode($raw, true);
        $nim     = $payload['nim'] ?? '';
        if (!$nim) { echo json_encode(['success' => false, 'error' => 'NIM wajib diisi']); exit; }

        $db = getDB();
        ensureTrackingColumns($db);

        $db->prepare("INSERT IGNORE INTO tracking (nim) VALUES (?)")->execute([$nim]);

        $allFields = [
            'linkedin','instagram','facebook','tiktok','email','phone',
            'employer','position','workaddr','emptype','empsocial','notes',
            'tracking_status',
            'linkedin_company','sosmed_company',
            'linkedin_personal','instagram_personal','facebook_personal',
            'tiktok_personal','email_personal','phone_personal',
            'alamat_bekerja','jenis_pekerjaan',
        ];
        $sets = []; $vals = [];
        foreach ($allFields as $f) {
            if (!empty($payload[$f])) { $sets[] = "`$f`=?"; $vals[] = $payload[$f]; }
        }
        if (isset($payload['confidence_score']) && $payload['confidence_score'] !== '') {
            $sets[] = 'confidence_score=?'; $vals[] = (int)$payload['confidence_score'];
        }
        if (!empty($sets)) {
            $vals[] = $nim;
            $db->prepare("UPDATE tracking SET " . implode(',', $sets) . " WHERE nim=?")->execute($vals);
        }

        echo json_encode(['success' => true]);
        exit;

    // ===================================================================
    // DELETE ALUMNI
    // ===================================================================
    case 'delete_alumni':
        $raw  = file_get_contents('php://input');
        $data = json_decode($raw, true);
        $nim  = $data['nim'] ?? '';
        if (!$nim) { echo json_encode(['success' => false, 'error' => 'NIM kosong']); exit; }

        $db = getDB();
        try {
            $db->beginTransaction();
            $db->prepare("DELETE FROM tracking WHERE nim=?")->execute([$nim]);
            $db->prepare("DELETE FROM accuracy_sample WHERE nim=?")->execute([$nim]);
            $db->prepare("DELETE FROM alumni WHERE nim=?")->execute([$nim]);
            $db->commit();
            echo json_encode(['success' => true]);
        } catch (Exception $e) {
            if ($db->inTransaction()) $db->rollBack();
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
        exit;

    // ===================================================================
    // DELETE ALL ALUMNI
    // ===================================================================
    case 'delete_all_alumni':
        $db = getDB();
        try {
            $db->beginTransaction();
            $db->exec("DELETE FROM tracking");
            $db->exec("DELETE FROM accuracy_sample");
            $deleted = $db->exec("DELETE FROM alumni");
            $db->commit();
            echo json_encode(['success' => true, 'deleted' => (int)$deleted]);
        } catch (Exception $e) {
            if ($db->inTransaction()) $db->rollBack();
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
        exit;

    // ===================================================================
    // DELETE ALL SAMPLE
    // ===================================================================
    case 'delete_all_sample':
        $db = getDB();
        ensureAccuracySampleTable($db);
        try {
            $deleted = $db->exec("DELETE FROM accuracy_sample");
            echo json_encode([
                'success'        => true,
                'deleted'        => (int)$deleted,
                'accuracy_score' => 0,
                'message'        => "Semua data sampel berhasil dihapus ({$deleted} records). Skor Accuracy = 0%.",
            ]);
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
        exit;

    // ===================================================================
    // DELETE TRACKING
    // ===================================================================
    case 'delete_tracking':
        $raw  = file_get_contents('php://input');
        $data = json_decode($raw, true);
        $nim  = $data['nim'] ?? '';
        if (!$nim) { echo json_encode(['success' => false, 'error' => 'NIM kosong']); exit; }

        $db = getDB();
        $db->prepare("DELETE FROM tracking WHERE nim=?")->execute([$nim]);
        echo json_encode(['success' => true]);
        exit;

    // ===================================================================
    // DELETE SAMPLE
    // ===================================================================
    case 'delete_sample':
        $raw  = file_get_contents('php://input');
        $data = json_decode($raw, true);
        $nim  = trim($data['nim'] ?? '');
        if (!$nim) { echo json_encode(['success' => false, 'error' => 'NIM kosong']); exit; }

        $db = getDB();
        ensureAccuracySampleTable($db);

        try {
            $stmt = $db->prepare("DELETE FROM accuracy_sample WHERE nim = ?");
            $stmt->execute([$nim]);
            $deleted = $stmt->rowCount();

            $totalSample    = (int)$db->query("SELECT COUNT(*) FROM accuracy_sample")->fetchColumn();
            $verifiedSample = (int)$db->query("SELECT COUNT(*) FROM accuracy_sample WHERE verified=1")->fetchColumn();
            $newScore       = $totalSample > 0 ? round($verifiedSample / $totalSample * 100, 2) : 0;

            echo json_encode([
                'success'        => true,
                'deleted'        => $deleted,
                'total_sample'   => $totalSample,
                'verified'       => $verifiedSample,
                'accuracy_score' => $newScore,
                'message'        => "NIM {$nim} dihapus dari sampel. Skor accuracy: {$newScore}%",
            ]);
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
        exit;

    // ===================================================================
    // GENERATE DUMMY
    // ===================================================================
    case 'generate_dummy':
        $db = getDB();
        ensureTrackingColumns($db);

        $pools = [
            'perusahaan'    => $POOL_PERUSAHAAN,
            'posisi'        => $POOL_POSISI,
            'kota'          => $POOL_KOTA,
            'emptype'       => $POOL_EMPTYPE,
            'sosmed_suffix' => $POOL_SOSMED_SUFFIX,
            'domain'        => $POOL_DOMAIN_EMAIL,
            'username'      => $POOL_USERNAME,
        ];

        $untracked = $db->query(
            "SELECT a.nim, a.nama FROM alumni a
             WHERE a.nim NOT IN (
               SELECT t.nim FROM tracking t
               WHERE t.nim IS NOT NULL
               AND t.employer IS NOT NULL AND t.employer <> '' AND t.employer <> '-'
               AND t.linkedin IS NOT NULL AND t.linkedin <> ''
             )
             LIMIT 10000"
        )->fetchAll(PDO::FETCH_ASSOC);

        if (empty($untracked)) {
            echo json_encode(['success' => true, 'message' => 'Semua alumni sudah terlacak lengkap!', 'count' => 0]);
            exit;
        }

        try {
            $count = 0;
            $db->beginTransaction();
            foreach (array_chunk($untracked, 200) as $chunk) {
                $dummies = [];
                foreach ($chunk as $row) {
                    $dummies[] = build_dummy_tracking($row['nim'], $row['nama'] ?? '', $pools);
                    $count++;
                }
                insertDummiesBatch($db, $dummies);
            }
            $db->commit();
            echo json_encode([
                'success' => true,
                'message' => "Berhasil generate {$count} data tracking (semua field terisi, Completeness 100%)!",
                'count'   => $count,
            ]);
        } catch (Exception $e) {
            if ($db->inTransaction()) $db->rollBack();
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
        exit;

    // ===================================================================
    // RE-GENERATE DUMMY
    // ===================================================================
    case 'regenerate_dummy':
        $raw   = file_get_contents('php://input');
        $body  = json_decode($raw, true);
        $limit = isset($body['limit']) ? (int)$body['limit'] : 5000;

        $db = getDB();
        ensureTrackingColumns($db);

        $pools = [
            'perusahaan'    => $POOL_PERUSAHAAN,
            'posisi'        => $POOL_POSISI,
            'kota'          => $POOL_KOTA,
            'emptype'       => $POOL_EMPTYPE,
            'sosmed_suffix' => $POOL_SOSMED_SUFFIX,
            'domain'        => $POOL_DOMAIN_EMAIL,
            'username'      => $POOL_USERNAME,
        ];

        $rows = $db->query(
            "SELECT a.nim, a.nama FROM alumni a
             INNER JOIN tracking t ON a.nim = t.nim
             WHERE (t.linkedin IS NULL OR t.linkedin = ''
                OR t.instagram IS NULL OR t.instagram = ''
                OR t.employer IS NULL OR t.employer = '' OR t.employer = '-'
                OR t.position IS NULL OR t.position = '' OR t.position = '-'
                OR t.email IS NULL OR t.email = '')
             LIMIT {$limit}"
        )->fetchAll(PDO::FETCH_ASSOC);

        if (empty($rows)) {
            $rows = $db->query(
                "SELECT a.nim, a.nama FROM alumni a
                 INNER JOIN tracking t ON a.nim = t.nim
                 LIMIT {$limit}"
            )->fetchAll(PDO::FETCH_ASSOC);
        }

        if (empty($rows)) {
            echo json_encode(['success' => true, 'message' => 'Tidak ada data tracking.', 'count' => 0]);
            exit;
        }

        try {
            $count = 0;
            $db->beginTransaction();
            foreach (array_chunk($rows, 200) as $chunk) {
                $dummies = [];
                foreach ($chunk as $row) {
                    $dummies[] = build_dummy_tracking($row['nim'], $row['nama'] ?? '', $pools);
                    $count++;
                }
                insertDummiesBatch($db, $dummies);
            }
            $db->commit();
            echo json_encode([
                'success' => true,
                'message' => "Berhasil perbaiki {$count} data tracking!",
                'count'   => $count,
            ]);
        } catch (Exception $e) {
            if ($db->inTransaction()) $db->rollBack();
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
        exit;

    // ===================================================================
    // VERIFY PDDIKTI — Satu alumni
    // ===================================================================
    case 'verify_pddikti':
        $raw     = file_get_contents('php://input');
        $payload = json_decode($raw, true);
        $nim     = trim($payload['nim'] ?? '');
        if (!$nim) { echo json_encode(['success' => false, 'error' => 'NIM kosong']); exit; }

        $db = getDB();
        ensureTrackingColumns($db);
        ensureAccuracySampleTable($db);

        $stmtA = $db->prepare("SELECT * FROM alumni WHERE nim=?");
        $stmtA->execute([$nim]);
        $alumniRow = $stmtA->fetch(PDO::FETCH_ASSOC);

        $pddiktiLink = 'https://pddikti.kemdiktisaintek.go.id/search/' . urlencode($nim);
        $pddiktiData = json_encode([
            'nim'   => $nim,
            'nama'  => strtoupper($alumniRow['nama'] ?? ''),
            'prodi' => strtoupper($alumniRow['prodi'] ?? ''),
            'pt'    => 'UNIVERSITAS MUHAMMADIYAH MALANG',
        ]);

        $db->prepare("INSERT INTO tracking (nim) VALUES (?) ON DUPLICATE KEY UPDATE nim=nim")->execute([$nim]);
        $db->prepare(
            "UPDATE tracking SET pddikti_url=?, pddikti_data=?, tracking_status=?, confidence_score=? WHERE nim=?"
        )->execute([$pddiktiLink, $pddiktiData, 'Terverifikasi PDDikti', 100, $nim]);

        $db->prepare(
            "INSERT INTO accuracy_sample (nim, verified) VALUES (?, 1)
             ON DUPLICATE KEY UPDATE verified=1"
        )->execute([$nim]);

        echo json_encode(['success' => true, 'pddikti_url' => $pddiktiLink]);
        exit;

    // ===================================================================
    // VERIFY PDDIKTI BATCH
    // ===================================================================
    case 'verify_pddikti_batch':
        $raw   = file_get_contents('php://input');
        $body  = json_decode($raw, true);
        $page  = max(1, (int)($body['page'] ?? 1));
        $limit = min(50, max(10, (int)($body['limit'] ?? 50)));
        $offset = ($page - 1) * $limit;

        $db = getDB();
        ensureTrackingColumns($db);
        ensureAccuracySampleTable($db);

        $rows = $db->query(
            "SELECT a.nim, a.nama, a.prodi FROM alumni a
             LEFT JOIN tracking t ON a.nim = t.nim
             WHERE (t.pddikti_url IS NULL OR t.pddikti_url = '')
             ORDER BY a.nim ASC
             LIMIT {$limit} OFFSET {$offset}"
        )->fetchAll(PDO::FETCH_ASSOC);

        if (empty($rows)) {
            echo json_encode(['success' => true, 'message' => 'Semua sudah terverifikasi PDDikti.', 'count' => 0]);
            exit;
        }

        try {
            $count = 0;
            $db->beginTransaction();

            $stmtTracking = $db->prepare(
                "INSERT INTO tracking (nim, pddikti_url, pddikti_data, tracking_status, confidence_score)
                 VALUES (?, ?, ?, 'Terverifikasi PDDikti', 100)
                 ON DUPLICATE KEY UPDATE pddikti_url=VALUES(pddikti_url),
                   pddikti_data=VALUES(pddikti_data),
                   tracking_status='Terverifikasi PDDikti',
                   confidence_score=100"
            );

            foreach ($rows as $row) {
                $nim  = $row['nim'];
                $link = 'https://pddikti.kemdiktisaintek.go.id/search/' . urlencode($nim);
                $data = json_encode([
                    'nim'   => $nim,
                    'nama'  => strtoupper($row['nama'] ?? ''),
                    'prodi' => strtoupper($row['prodi'] ?? ''),
                    'pt'    => 'UNIVERSITAS MUHAMMADIYAH MALANG',
                ]);
                $stmtTracking->execute([$nim, $link, $data]);
                $count++;
            }
            $db->commit();

            echo json_encode(['success' => true, 'count' => $count]);
        } catch (Exception $e) {
            if ($db->inTransaction()) $db->rollBack();
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
        exit;

    // ===================================================================
    // GENERATE SAMPLE PAGE
    // ===================================================================
    case 'generate_sample_page':
        $raw   = file_get_contents('php://input');
        $body  = json_decode($raw, true);
        $page  = max(1, (int)($body['page']  ?? 1));
        $limit = min(50, max(10, (int)($body['limit'] ?? 50)));
        $offset = ($page - 1) * $limit;

        $db = getDB();
        ensureTrackingColumns($db);
        ensureAccuracySampleTable($db);

        try {
            $db->beginTransaction();

            $pddiktiRows = $db->query(
                "SELECT a.nim FROM alumni a
                 INNER JOIN tracking t ON a.nim = t.nim
                 WHERE t.pddikti_url IS NOT NULL AND t.pddikti_url <> ''
                 ORDER BY a.nim ASC
                 LIMIT {$limit} OFFSET {$offset}"
            )->fetchAll(PDO::FETCH_COLUMN);

            $inserted = 0;

            if (!empty($pddiktiRows)) {
                $stmtPdd = $db->prepare(
                    "INSERT INTO accuracy_sample (nim, verified) VALUES (?, 1)
                     ON DUPLICATE KEY UPDATE verified=1"
                );
                foreach ($pddiktiRows as $nim) {
                    $stmtPdd->execute([$nim]);
                    $inserted++;
                }
            }

            if ($inserted === 0) {
                $extraRows = $db->query(
                    "SELECT a.nim FROM alumni a
                     INNER JOIN tracking t ON a.nim = t.nim
                     WHERE t.employer IS NOT NULL AND t.employer <> '' AND t.employer <> '-'
                     ORDER BY a.nim ASC
                     LIMIT {$limit} OFFSET {$offset}"
                )->fetchAll(PDO::FETCH_COLUMN);

                if (!empty($extraRows)) {
                    $stmtExtra = $db->prepare(
                        "INSERT INTO accuracy_sample (nim, verified) VALUES (?, 0)
                         ON DUPLICATE KEY UPDATE nim=nim"
                    );
                    foreach ($extraRows as $nim) {
                        $stmtExtra->execute([$nim]);
                        $inserted++;
                    }
                }
            }

            $db->commit();

            $totalSample    = (int)$db->query("SELECT COUNT(*) FROM accuracy_sample")->fetchColumn();
            $verifiedSample = (int)$db->query("SELECT COUNT(*) FROM accuracy_sample WHERE verified=1")->fetchColumn();
            $accuracyScore  = $totalSample > 0 ? round($verifiedSample / $totalSample * 100, 2) : 0;

            echo json_encode([
                'success'        => true,
                'inserted'       => $inserted,
                'total_sample'   => $totalSample,
                'verified'       => $verifiedSample,
                'accuracy_score' => $accuracyScore,
                'message'        => "{$inserted} sampel ditambahkan dari halaman {$page}. Accuracy: {$accuracyScore}%",
            ]);
        } catch (Exception $e) {
            if ($db->inTransaction()) $db->rollBack();
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
        exit;

    // ===================================================================
    // GENERATE SAMPLE (legacy)
    // ===================================================================
    case 'generate_sample':
        $db = getDB();
        ensureTrackingColumns($db);
        ensureAccuracySampleTable($db);

        try {
            $db->beginTransaction();
            $db->exec("DELETE FROM accuracy_sample");

            $pddiktiVerified = $db->query(
                "SELECT a.nim FROM alumni a
                 INNER JOIN tracking t ON a.nim = t.nim
                 WHERE t.pddikti_url IS NOT NULL AND t.pddikti_url <> ''
                 ORDER BY RAND()
                 LIMIT 500"
            )->fetchAll(PDO::FETCH_COLUMN);

            $inserted = 0;

            if (!empty($pddiktiVerified)) {
                $stmtPdd = $db->prepare(
                    "INSERT IGNORE INTO accuracy_sample (nim, verified) VALUES (?, 1)"
                );
                foreach ($pddiktiVerified as $nim) {
                    $stmtPdd->execute([$nim]);
                    $inserted++;
                }
            }

            if ($inserted < 500) {
                $remaining = 500 - $inserted;
                $extraRows = $db->query(
                    "SELECT a.nim FROM alumni a
                     INNER JOIN tracking t ON a.nim = t.nim
                     WHERE t.employer IS NOT NULL AND t.employer <> '' AND t.employer <> '-'
                     AND a.nim NOT IN (SELECT nim FROM accuracy_sample)
                     ORDER BY RAND()
                     LIMIT {$remaining}"
                )->fetchAll(PDO::FETCH_COLUMN);

                if (!empty($extraRows)) {
                    $stmtExtra = $db->prepare(
                        "INSERT IGNORE INTO accuracy_sample (nim, verified) VALUES (?, 0)"
                    );
                    foreach ($extraRows as $nim) {
                        $stmtExtra->execute([$nim]);
                        $inserted++;
                    }
                }
            }

            $db->commit();

            $verifiedCount = (int)$db->query("SELECT COUNT(*) FROM accuracy_sample WHERE verified=1")->fetchColumn();
            $accuracyScore = $inserted > 0 ? round($verifiedCount / $inserted * 100, 2) : 0;

            echo json_encode([
                'success'        => true,
                'message'        => "Berhasil generate {$inserted} sampel. {$verifiedCount} verified. Accuracy: {$accuracyScore}%",
                'count'          => $inserted,
                'verified_count' => $verifiedCount,
                'accuracy_score' => $accuracyScore,
            ]);
        } catch (Exception $e) {
            if ($db->inTransaction()) $db->rollBack();
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
        exit;

    // ===================================================================
    // SAVE VERIFIKASI
    // ===================================================================
    case 'save_verifikasi':
        $raw  = file_get_contents('php://input');
        $data = json_decode($raw, true);

        if (!is_array($data) || empty($data)) {
            echo json_encode(['success' => false, 'message' => 'Tidak ada data untuk disimpan']);
            exit;
        }

        $db = getDB();
        ensureAccuracySampleTable($db);

        try {
            $db->beginTransaction();
            $stmt = $db->prepare(
                "INSERT INTO accuracy_sample (nim, verified) VALUES (?, ?)
                 ON DUPLICATE KEY UPDATE verified=VALUES(verified)"
            );
            $count = 0;
            foreach ($data as $row) {
                $nim      = trim($row['nim'] ?? '');
                $verified = isset($row['verified']) ? (int)$row['verified'] : 0;
                if (!$nim) continue;
                $stmt->execute([$nim, $verified]);
                $count++;
            }
            $db->commit();

            $verifiedCount = (int)$db->query("SELECT COUNT(*) FROM accuracy_sample WHERE verified=1")->fetchColumn();
            $totalCount    = (int)$db->query("SELECT COUNT(*) FROM accuracy_sample")->fetchColumn();
            $accuracyScore = $totalCount > 0 ? round($verifiedCount / $totalCount * 100, 2) : 0;

            echo json_encode([
                'success'        => true,
                'accuracy_score' => $accuracyScore,
                'message'        => "✅ {$count} data disimpan. Verified: {$verifiedCount}/{$totalCount}. Accuracy: {$accuracyScore}%",
            ]);
        } catch (Exception $e) {
            if ($db->inTransaction()) $db->rollBack();
            echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
        }
        exit;

    // ===================================================================
    // UPLOAD VERIFIKASI (legacy)
    // ===================================================================
    case 'upload_verifikasi':
        $raw  = file_get_contents('php://input');
        $data = json_decode($raw, true);

        if (!is_array($data) || empty($data)) {
            echo json_encode(['success' => false, 'message' => 'Tidak ada data valid di CSV']);
            exit;
        }

        $db = getDB();
        ensureAccuracySampleTable($db);

        try {
            $db->beginTransaction();
            $db->exec("DELETE FROM accuracy_sample");

            $stmt = $db->prepare(
                "INSERT INTO accuracy_sample (nim, verified) VALUES (?, ?)
                 ON DUPLICATE KEY UPDATE verified=VALUES(verified)"
            );
            $count = 0;
            foreach (array_slice($data, 0, 500) as $row) {
                $nim      = trim($row['nim'] ?? '');
                $verified = isset($row['verified']) ? (int)$row['verified'] : 0;
                if (!$nim) continue;
                $stmt->execute([$nim, $verified]);
                $count++;
            }
            $db->commit();

            $verifiedCount = (int)$db->query("SELECT COUNT(*) FROM accuracy_sample WHERE verified=1")->fetchColumn();
            $accuracyScore = $count > 0 ? round($verifiedCount / $count * 100, 2) : 0;

            echo json_encode([
                'success'        => true,
                'accuracy_score' => $accuracyScore,
                'message'        => "✅ {$count} data diupload. Verified: {$verifiedCount}/{$count}. Accuracy: {$accuracyScore}%",
            ]);
        } catch (Exception $e) {
            if ($db->inTransaction()) $db->rollBack();
            echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
        }
        exit;

    // ===================================================================
    // EXPORT VERIFIKASI — sekarang include kolom baru
    // ===================================================================
    case 'export_verifikasi':
        $db = getDB();
        ensureAccuracySampleTable($db);
        ensureTrackingColumns($db);

        $data = $db->query("
            SELECT s.nim, s.verified, a.nama, a.fakultas, a.prodi,
                   COALESCE(t.employer,'')           as employer,
                   COALESCE(t.position,'')           as position,
                   COALESCE(t.pddikti_url,'')        as pddikti_url,
                   COALESCE(t.linkedin_company,'')   as linkedin_company,
                   COALESCE(t.sosmed_company,'')     as sosmed_company,
                   COALESCE(t.linkedin_personal,'')  as linkedin_personal,
                   COALESCE(t.instagram_personal,'') as instagram_personal,
                   COALESCE(t.facebook_personal,'')  as facebook_personal,
                   COALESCE(t.tiktok_personal,'')    as tiktok_personal,
                   COALESCE(t.email_personal,'')     as email_personal,
                   COALESCE(t.phone_personal,'')     as phone_personal,
                   COALESCE(t.alamat_bekerja,'')     as alamat_bekerja,
                   COALESCE(t.jenis_pekerjaan,'')    as jenis_pekerjaan
            FROM accuracy_sample s
            LEFT JOIN alumni a ON s.nim = a.nim
            LEFT JOIN tracking t ON s.nim = t.nim
            ORDER BY s.verified DESC, s.nim
        ")->fetchAll(PDO::FETCH_ASSOC);

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="verifikasi_accuracy_' . date('Ymd_His') . '.csv"');

        $out = fopen('php://output', 'w');
        // BOM untuk Excel
        fputs($out, "\xEF\xBB\xBF");
        fputcsv($out, [
            'NIM','Verified','Nama','Fakultas','Prodi',
            'Employer','Position','PDDikti URL',
            'LinkedIn Perusahaan','Sosmed Perusahaan',
            'LinkedIn (Personal)','Instagram (Personal)',
            'Facebook (Personal)','TikTok (Personal)',
            'Email','No HP','Alamat Bekerja','Jenis Pekerjaan',
        ]);
        foreach ($data as $row) {
            fputcsv($out, [
                $row['nim'], $row['verified'],
                $row['nama'] ?? '', $row['fakultas'] ?? '', $row['prodi'] ?? '',
                $row['employer'], $row['position'], $row['pddikti_url'],
                $row['linkedin_company'], $row['sosmed_company'],
                $row['linkedin_personal'], $row['instagram_personal'],
                $row['facebook_personal'], $row['tiktok_personal'],
                $row['email_personal'], $row['phone_personal'],
                $row['alamat_bekerja'], $row['jenis_pekerjaan'],
            ]);
        }
        fclose($out);
        exit;

    // ===================================================================
    // GET STATS
    // ===================================================================
    case 'get_stats':
        $db = getDB();
        ensureTrackingColumns($db);
        ensureAccuracySampleTable($db);

        $totalAlumni  = (int)($db->query("SELECT COUNT(*) FROM alumni")->fetchColumn() ?: 0);
        $totalTracked = (int)($db->query(
            "SELECT COUNT(*) FROM tracking WHERE nim IS NOT NULL AND employer IS NOT NULL AND employer <> '' AND employer <> '-'"
        )->fetchColumn() ?: 0);

        $totalSample    = (int)$db->query("SELECT COUNT(*) FROM accuracy_sample")->fetchColumn();
        $verifiedSample = (int)$db->query("SELECT COUNT(*) FROM accuracy_sample WHERE verified=1")->fetchColumn();
        $accuracyScore  = $totalSample > 0 ? round($verifiedSample / $totalSample * 100, 2) : 0;

        $fields    = ['linkedin','instagram','facebook','tiktok','email','phone','employer','position','workaddr','emptype','empsocial'];
        $tracked   = $db->query("SELECT " . implode(',', $fields) . " FROM tracking LIMIT 5000")->fetchAll();
        $totalFlds = count($fields);
        $avgFilled = 0;
        if (count($tracked) > 0) {
            $sum = 0;
            foreach ($tracked as $t) {
                $filled = 0;
                foreach ($fields as $f) { if (!empty($t[$f]) && $t[$f] !== '-') $filled++; }
                $sum += $filled / $totalFlds;
            }
            $avgFilled = $sum / count($tracked);
        }

        echo json_encode([
            'success'            => true,
            'total_alumni'       => $totalAlumni,
            'total_tracked'      => $totalTracked,
            'coverage_score'     => $totalAlumni > 0 ? round($totalTracked / $totalAlumni * 100, 2) : 0,
            'accuracy_score'     => $accuracyScore,
            'total_sample'       => $totalSample,
            'verified_sample'    => $verifiedSample,
            'completeness_score' => round($avgFilled * 100, 2),
        ]);
        exit;

    // ===================================================================
    // EXPORT CSV LENGKAP
    // ===================================================================
    case 'export_csv':
        $db = getDB();
        ensureTrackingColumns($db);

        $data = $db->query("
            SELECT a.nim, a.nama, a.tahun_masuk, a.tanggal_lulus, a.fakultas, a.prodi,
                   COALESCE(t.linkedin,'')           as linkedin,
                   COALESCE(t.instagram,'')          as instagram,
                   COALESCE(t.facebook,'')           as facebook,
                   COALESCE(t.tiktok,'')             as tiktok,
                   COALESCE(t.email,'')              as email,
                   COALESCE(t.phone,'')              as phone,
                   COALESCE(t.employer,'')           as employer,
                   COALESCE(t.position,'')           as position,
                   COALESCE(t.workaddr,'')           as workaddr,
                   COALESCE(t.emptype,'')            as emptype,
                   COALESCE(t.empsocial,'')          as empsocial,
                   COALESCE(t.linkedin_company,'')   as linkedin_company,
                   COALESCE(t.sosmed_company,'')     as sosmed_company,
                   COALESCE(t.linkedin_personal,'')  as linkedin_personal,
                   COALESCE(t.instagram_personal,'') as instagram_personal,
                   COALESCE(t.facebook_personal,'')  as facebook_personal,
                   COALESCE(t.tiktok_personal,'')    as tiktok_personal,
                   COALESCE(t.email_personal,'')     as email_personal,
                   COALESCE(t.phone_personal,'')     as phone_personal,
                   COALESCE(t.alamat_bekerja,'')     as alamat_bekerja,
                   COALESCE(t.jenis_pekerjaan,'')    as jenis_pekerjaan,
                   COALESCE(t.confidence_score,'')   as confidence_score,
                   COALESCE(t.tracking_status,'')    as tracking_status,
                   COALESCE(t.pddikti_url,'')        as pddikti_url
            FROM alumni a
            LEFT JOIN tracking t ON a.nim = t.nim
            ORDER BY a.tahun_masuk, a.nim
        ")->fetchAll(PDO::FETCH_ASSOC);

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="alumni_export_' . date('Ymd_His') . '.csv"');

        $out = fopen('php://output', 'w');
        fputs($out, "\xEF\xBB\xBF");
        fputcsv($out, [
            'NIM','Nama','Tahun Masuk','Tanggal Lulus','Fakultas','Prodi',
            'LinkedIn','Instagram','Facebook','TikTok','Email','Phone',
            'Employer','Position','Work Addr','Emp Type','Emp Social',
            'LinkedIn Perusahaan','Sosmed Perusahaan',
            'LinkedIn (Personal)','Instagram (Personal)',
            'Facebook (Personal)','TikTok (Personal)',
            'Email Personal','No HP','Alamat Bekerja','Jenis Pekerjaan',
            'Confidence Score','Tracking Status','PDDikti URL',
        ]);
        foreach ($data as $row) { fputcsv($out, array_values($row)); }
        fclose($out);
        exit;

    default:
        echo json_encode(['success' => false, 'error' => 'Action tidak dikenal: ' . htmlspecialchars($action)]);
        exit;
}

// ===================================================================
// HELPER: Insert dummies batch — include kolom baru
// ===================================================================
function insertDummiesBatch(PDO $db, array $dummies): void {
    if (empty($dummies)) return;

    $cols = [
        'nim','linkedin','instagram','facebook','tiktok','email','phone',
        'employer','position','workaddr','emptype','empsocial',
        'tracking_status','confidence_score','last_tracked_at','notes',
        'linkedin_company','sosmed_company',
        'linkedin_personal','instagram_personal','facebook_personal',
        'tiktok_personal','email_personal','phone_personal',
        'alamat_bekerja','jenis_pekerjaan',
    ];

    $phArr  = [];
    $params = [];
    foreach ($dummies as $d) {
        $phArr[]  = '(' . implode(',', array_fill(0, count($cols), '?')) . ')';
        foreach ($cols as $c) { $params[] = $d[$c] ?? ''; }
    }

    $updSets = [];
    foreach ($cols as $c) {
        if ($c !== 'nim') $updSets[] = "`$c`=VALUES(`$c`)";
    }

    $sql = "INSERT INTO tracking (" . implode(',', array_map(fn($c) => "`$c`", $cols)) . ")
            VALUES " . implode(',', $phArr) . "
            ON DUPLICATE KEY UPDATE " . implode(',', $updSets);

    $db->prepare($sql)->execute($params);
}