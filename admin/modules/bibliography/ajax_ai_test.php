<?php
/**
 * AJAX endpoint: Tests optional BYOK Free AI API Key (Gemini Flash / Groq)
 * from System -> System Configuration.
 */

define('INDEX_AUTH', '1');
define('DB_ACCESS', 'fa');

require '../../../sysconfig.inc.php';
require LIB . 'ip_based_access.inc.php';
do_checkIP('smc');
do_checkIP('smc-system');
require SB . 'admin/default/session.inc.php';
require SB . 'admin/default/session_check.inc.php';
require MDLBS . 'bibliography/auto_classify.inc.php';

header('Content-Type: application/json; charset=utf-8');

if ((int)($_SESSION['uid'] ?? 0) !== 1) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'message' => 'Hanya administrator yang dapat menguji koneksi API Key AI.']);
    exit;
}

$raw = file_get_contents('php://input');
$payload = [];
if (is_string($raw) && trim($raw) !== '') {
    $decoded = json_decode($raw, true);
    if (is_array($decoded)) {
        $payload = $decoded;
    }
}

$provider = strtolower(trim((string)($payload['provider'] ?? '')));
$apiKey = trim((string)($payload['apiKey'] ?? ''));
$model = trim((string)($payload['model'] ?? ''));

if (!in_array($provider, ['gemini', 'groq'], true)) {
    echo json_encode(['ok' => false, 'message' => 'Pilih provider Gemini Flash atau Groq terlebih dahulu.']);
    exit;
}

if ($apiKey === '' || $apiKey === '__KEEP__') {
    $savedCfg = slims_get_byok_ai_config($dbs);
    $apiKey = $savedCfg['api_key'];
}

if ($apiKey === '') {
    echo json_encode(['ok' => false, 'message' => 'Masukkan API Key gratis Gemini atau Groq terlebih dahulu.']);
    exit;
}

$sampleBook = [
    'title' => 'Psikologi Pendidikan dan Perkembangan Kognitif Anak Sekolah Dasar',
    'topics' => ['Psikologi pendidikan', 'Perkembangan anak'],
    'notes' => 'Buku teks mengenai teori belajar dan perkembangan kognitif siswa SD.',
];
$shortlist = slims_rank_ddc_candidates($sampleBook['title'], $sampleBook['topics'], $sampleBook['notes'], 20);
$res = slims_classify_with_byok_ai($sampleBook, $shortlist, [
    'provider' => $provider,
    'api_key' => $apiKey,
    'model' => $model,
]);

if ($res === null) {
    echo json_encode([
        'ok' => false,
        'message' => 'Koneksi AI gagal. Periksa API Key, nama model, kuota gratis harian, atau koneksi internet.',
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

echo json_encode([
    'ok' => true,
    'ddc' => $res['ddc'],
    'label' => $res['label'],
    'model_used' => $res['model_used'] ?? $model,
    'message' => 'Koneksi ' . strtoupper($provider) . ' berhasil! Uji buku contoh → DDC ' . $res['ddc'] . ' (' . $res['label'] . ').',
], JSON_UNESCAPED_UNICODE);
