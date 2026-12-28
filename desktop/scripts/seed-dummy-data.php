<?php
/**
 * Seed comprehensive dummy data into a SLiMS Desktop installation:
 * - Imports install/sampledata.sql and desktop/samples/dummy_full.sql
 * - Sets valid bcrypt passwords for members (123456) and staff account (pustakawan/pustakawan)
 * - Generates book covers for biblios 16..20 and member avatars for M0001..M0006
 * - Generates 2 real PDF documents in storage/repository/ using Mpdf
 * - Rebuilds search_biblio, index_words, and index_documents via biblio_indexer
 *
 * Usage:
 *   php seed-dummy-data.php --data-dir="D:\app\slims\SLiMS.Desktop-9.8.0-win\data" --port=33079
 */

$options = getopt('', ['data-dir:', 'port:', 'slims-root::', 'dummy-sql::']);

$dataDir = $options['data-dir'] ?? getenv('SLIMS_DATA_DIR') ?: '';
$dbPort  = $options['port'] ?? getenv('SLIMS_DB_PORT') ?: '33079';
$defaultSlimsRoot = file_exists(dirname(__DIR__) . '/slims/sysconfig.inc.php')
    ? dirname(__DIR__) . '/slims'
    : dirname(__DIR__, 2);
$slimsRoot = $options['slims-root'] ?? $defaultSlimsRoot;
$defaultDummySql = file_exists(__DIR__ . '/samples/dummy_full.sql')
    ? __DIR__ . '/samples/dummy_full.sql'
    : dirname(__DIR__) . '/samples/dummy_full.sql';
$dummySqlPath = !empty($options['dummy-sql']) ? $options['dummy-sql'] : $defaultDummySql;

if ($dataDir === '' || !is_dir($dataDir)) {
    fwrite(STDERR, "Data directory not found: {$dataDir}\n");
    exit(1);
}

putenv('SLIMS_DESKTOP=1');
putenv('SLIMS_DATA_DIR=' . $dataDir);
putenv('SLIMS_DB_HOST=127.0.0.1');
putenv('SLIMS_DB_PORT=' . $dbPort);
putenv('SLIMS_DB_NAME=slims');
putenv('SLIMS_DB_USER=root');
putenv('SLIMS_DB_PASS=');
$_SERVER['SLIMS_DESKTOP'] = '1';
$_SERVER['SLIMS_DATA_DIR'] = $dataDir;
$_SERVER['SLIMS_DB_HOST'] = '127.0.0.1';
$_SERVER['SLIMS_DB_PORT'] = $dbPort;
$_SERVER['SLIMS_DB_NAME'] = 'slims';
$_SERVER['SLIMS_DB_USER'] = 'root';
$_SERVER['SLIMS_DB_PASS'] = '';
$_SERVER['PHP_SELF'] = '/index.php';

define('INDEX_AUTH', '1');
require $slimsRoot . '/sysconfig.inc.php';
require SIMBIO . 'simbio_DB/simbio_dbop.inc.php';
require MDLBS . 'system/biblio_indexer.inc.php';

function runSqlFile(mysqli $db, string $filePath): void
{
    if (!file_exists($filePath)) {
        throw new RuntimeException("SQL file not found: {$filePath}");
    }
    $sql = file_get_contents($filePath);
    if ($sql === false) {
        throw new RuntimeException("Failed to read SQL file: {$filePath}");
    }
    if (!$db->multi_query($sql)) {
        throw new RuntimeException("SQL error in {$filePath}: " . $db->error);
    }
    do {
        if ($res = $db->store_result()) {
            $res->free();
        }
        if ($db->errno) {
            throw new RuntimeException("SQL statement error in {$filePath}: " . $db->error);
        }
    } while ($db->more_results() && $db->next_result());
}

function createBookCover(string $destPath, string $title, string $author, array $bgRgb, array $accentRgb): void
{
    if (file_exists($destPath)) return;
    $w = 320;
    $h = 460;
    $img = imagecreatetruecolor($w, $h);
    $bg = imagecolorallocate($img, $bgRgb[0], $bgRgb[1], $bgRgb[2]);
    $accent = imagecolorallocate($img, $accentRgb[0], $accentRgb[1], $accentRgb[2]);
    $white = imagecolorallocate($img, 248, 250, 252);
    $muted = imagecolorallocate($img, 203, 213, 225);

    imagefilledrectangle($img, 0, 0, $w, $h, $bg);
    imagefilledrectangle($img, 0, 0, 22, $h, $accent);
    imagefilledrectangle($img, 22, 75, $w, 81, $accent);
    imagefilledrectangle($img, 40, $h - 70, $w - 28, $h - 66, $accent);

    $lines = explode("\n", wordwrap($title, 18, "\n"));
    $y = 125;
    foreach (array_slice($lines, 0, 5) as $line) {
        imagestring($img, 5, 42, $y, $line, $white);
        $y += 28;
    }

    imagestring($img, 4, 42, $h - 52, substr($author, 0, 28), $muted);
    imagestring($img, 2, 42, 36, 'KOLEKSI PERPUSTAKAAN', $muted);

    imagejpeg($img, $destPath, 90);
    imagedestroy($img);
}

function createMemberAvatar(string $destPath, string $initials, string $label, array $bgRgb): void
{
    if (file_exists($destPath)) return;
    $size = 240;
    $img = imagecreatetruecolor($size, $size);
    $bg = imagecolorallocate($img, $bgRgb[0], $bgRgb[1], $bgRgb[2]);
    $ring = imagecolorallocate($img, 255, 255, 255);
    $circleBg = imagecolorallocate($img, max(0, $bgRgb[0] - 25), max(0, $bgRgb[1] - 25), max(0, $bgRgb[2] - 25));

    imagefilledrectangle($img, 0, 0, $size, $size, $bg);
    imagefilledellipse($img, 120, 102, 130, 130, $circleBg);
    imageellipse($img, 120, 102, 130, 130, $ring);
    imagestring($img, 5, 106, 94, $initials, $ring);
    imagestring($img, 3, 24, 198, $label, $ring);

    imagepng($img, $destPath);
    imagedestroy($img);
}

function createSamplePdf(string $destPath, string $title, string $subtitle, array $sections, string $tempDir): void
{
    if (file_exists($destPath)) return;
    $mpdfTemp = rtrim($tempDir, "\\/") . DIRECTORY_SEPARATOR . 'mpdf';
    if (!is_dir($mpdfTemp)) {
        mkdir($mpdfTemp, 0777, true);
    }

    $mpdf = new \Mpdf\Mpdf(['tempDir' => $mpdfTemp]);
    $html = '<div style="font-family: sans-serif; line-height: 1.6;">'
        . '<h1 style="color:#0f172a; border-bottom:2px solid #0ea5e9; padding-bottom:8px;">' . htmlspecialchars($title) . '</h1>'
        . '<p style="color:#475569; font-size:12pt;"><em>' . htmlspecialchars($subtitle) . '</em></p>';

    foreach ($sections as $heading => $body) {
        $html .= '<h3 style="color:#0369a1; margin-top:18px;">' . htmlspecialchars($heading) . '</h3>'
            . '<p style="text-align:justify;">' . htmlspecialchars($body) . '</p>';
    }
    $html .= '<hr><p style="font-size:9pt; color:#64748b;">Dokumen sampel otomatis untuk pengujian fitur Digital Repository & PDF Viewer SLiMS Desktop 9.8.0.</p></div>';

    $mpdf->WriteHTML($html);
    $mpdf->Output($destPath, \Mpdf\Output\Destination::FILE);
}

echo "[1/5] Importing sampledata.sql and dummy_full.sql...\n";
runSqlFile($dbs, $slimsRoot . '/install/sampledata.sql');
runSqlFile($dbs, $dummySqlPath);

echo "[2/5] Setting member bcrypt passwords (123456) and staff account (pustakawan/pustakawan)...\n";
$memberPassHash = password_hash('123456', PASSWORD_BCRYPT);
$stmt = $dbs->prepare("UPDATE `member` SET `mpasswd` = ? WHERE `member_id` IN ('M0001','M0002','M0003','M0004','M0005','M0006')");
$stmt->bind_param('s', $memberPassHash);
$stmt->execute();
$stmt->close();

$staffPassHash = password_hash('pustakawan', PASSWORD_BCRYPT);
$staffStmt = $dbs->prepare("INSERT IGNORE INTO `user` (`user_id`, `username`, `realname`, `passwd`, `email`, `user_type`, `groups`, `input_date`, `last_update`) VALUES (2, 'pustakawan', 'Staf Pustakawan', ?, 'pustakawan@example.id', 1, 'a:1:{i:0;s:1:\"1\";}', CURDATE(), CURDATE())");
$staffStmt->bind_param('s', $staffPassHash);
$staffStmt->execute();
$staffStmt->close();

echo "[3/5] Generating book cover images and member avatars...\n";
$docsDir = IMGBS . 'docs' . DS;
$personsDir = IMGBS . 'persons' . DS;
$repoDir = REPOBS;
foreach ([$docsDir, $personsDir, $repoDir] as $dir) {
    if (!is_dir($dir)) mkdir($dir, 0777, true);
}

createBookCover($docsDir . 'laskar_pelangi.jpg', 'Laskar Pelangi', 'Andrea Hirata', [30, 58, 138], [245, 158, 11]);
createBookCover($docsDir . 'bumi_manusia.jpg', 'Bumi Manusia', 'Pramoedya Ananta Toer', [127, 29, 29], [251, 191, 36]);
createBookCover($docsDir . 'algoritma_python.jpg', 'Algoritma & Pemrograman Python', 'Rinaldi Munir', [15, 23, 42], [14, 165, 233]);
createBookCover($docsDir . 'ilmu_perpustakaan.jpg', 'Pengantar Ilmu Perpustakaan Modern', 'Sulistyo Basuki', [6, 78, 59], [52, 211, 153]);
createBookCover($docsDir . 'jurnal_ti.jpg', 'Jurnal Teknologi Informasi Nusantara', 'Vol. 12 No. 3 (2026)', [49, 46, 129], [167, 139, 250]);

$avatars = [
    ['member_m0001.png', 'BS', 'M0001 - Budi Santoso', [37, 99, 235]],
    ['member_m0002.png', 'SR', 'M0002 - Siti Rahmawati', [219, 39, 119]],
    ['member_m0003.png', 'AW', 'M0003 - Andi Wijaya', [5, 150, 105]],
    ['member_m0004.png', 'DL', 'M0004 - Dewi Lestari', [124, 58, 237]],
    ['member_m0005.png', 'RP', 'M0005 - Rizky Pratama', [217, 119, 6]],
    ['member_m0006.png', 'NK', 'M0006 - Nadia Kusuma', [71, 85, 105]],
];
foreach ($avatars as [$file, $init, $lbl, $rgb]) {
    createMemberAvatar($personsDir . $file, $init, $lbl, $rgb);
}

echo "[4/5] Generating sample PDF attachments in repository...\n";
$tempDir = $sysconf['temp_dir'] ?? sys_get_temp_dir();
createSamplePdf(
    $repoDir . 'cathedral-bazaar.pdf',
    'The Cathedral and the Bazaar (Ringkasan Edisi Uji)',
    'Eric S. Raymond — Lampiran Digital Koleksi SLiMS Desktop',
    [
        '1. Pendahuluan' => 'Dokumen PDF ini dibuat otomatis untuk memverifikasi fungsi PDF.js Viewer dan pengunduhan berkas digital pada modul Bibliography serta OPAC di SLiMS Desktop.',
        '2. Model Katedral vs Bazaar' => 'Dalam pengembangan perangkat lunak terbuka, rilis yang cepat dan keterlibatan komunitas pengguna membantu menemukan serta memperbaiki kutu (bug) dengan lebih efektif.',
        '3. Pengujian di SLiMS' => 'Anda dapat membuka dokumen ini langsung melalui tombol lampiran di detail judul OPAC, mencetaknya, atau mengunduhnya ke komputer.'
    ],
    $tempDir
);

createSamplePdf(
    $repoDir . 'panduan-algoritma-python.pdf',
    'Modul Praktikum: Algoritma & Pemrograman Python',
    'Rinaldi Munir — Materi Digital Pendamping Kuliah',
    [
        'Bab 1: Pengenalan Algoritma' => 'Algoritma adalah urutan langkah logis yang terstruktur untuk menyelesaikan suatu persoalan komputasi secara tepat dan efisien.',
        'Bab 2: Struktur Data Dasar' => 'Python menyediakan struktur data bawaan seperti list, tuple, dictionary, dan set yang memudahkan pengolahan koleksi data di perpustakaan digital.',
        'Bab 3: Latihan Pencarian Katalog' => 'Gunakan contoh buku ini untuk menguji pencarian kata kunci "Python" pada OPAC dan pencatatan statistik unduhan dokumen.'
    ],
    $tempDir
);

echo "[5/5] Rebuilding SLiMS search index (search_biblio, index_words, index_documents)...\n";
$indexer = new biblio_indexer($dbs);
$indexer->createFullIndex(true);

echo sprintf(
    "SEED_OK total_records=%d errors=%d time=%.2fs\n",
    $indexer->total_records,
    count($indexer->errors),
    $indexer->indexing_time
);
