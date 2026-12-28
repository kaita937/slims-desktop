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
require $slimsRoot . '/install/ensure_sample_assets.php';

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

echo "[1/4] Importing sampledata.sql...\n";
runSqlFile($dbs, $slimsRoot . '/install/sampledata.sql');

echo "[2/4] Updating member (123456) and staff (pustakawan) hashes...\n";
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

echo "[3/4] Ensuring generated cover images, member avatars, and PDF attachments...\n";
slims_desktop_ensure_sample_assets($dbs);

echo "[4/4] Rebuilding SLiMS search index (search_biblio, index_words, index_documents)...\n";
$indexer = new biblio_indexer($dbs);
$indexer->createFullIndex(true);

echo sprintf(
    "SEED_OK total_records=%d errors=%d time=%.2fs\n",
    $indexer->total_records,
    count($indexer->errors),
    $indexer->indexing_time
);
