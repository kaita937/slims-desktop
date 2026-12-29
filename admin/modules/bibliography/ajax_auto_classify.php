<?php
/**
 * AJAX endpoint: Hybrid auto-classification (ISBN online + offline DDC fallback)
 * and Call Number generator for Bibliography add/edit form.
 */

define('INDEX_AUTH', '1');
define('DB_ACCESS', 'fa');

require '../../../sysconfig.inc.php';
require LIB . 'ip_based_access.inc.php';
do_checkIP('smc');
do_checkIP('smc-bibliography');
require SB . 'admin/default/session.inc.php';
require SB . 'admin/default/session_check.inc.php';
require MDLBS . 'bibliography/auto_classify.inc.php';

header('Content-Type: application/json; charset=utf-8');

if (!utility::havePrivilege('bibliography', 'r')) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'message' => __('You are not authorized to view this section')]);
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
if (empty($payload) && !empty($_POST)) {
    $payload = $_POST;
}

$biblioID = (int)($payload['biblioID'] ?? 0);
[$authors, $topics] = slims_resolve_form_authors_and_topics(
    $dbs,
    $biblioID,
    is_array($payload['authors'] ?? null) ? $payload['authors'] : [],
    is_array($payload['topics'] ?? null) ? $payload['topics'] : []
);

$result = slims_auto_classify_and_build($dbs, [
    'biblioID' => $biblioID,
    'title' => (string)($payload['title'] ?? ''),
    'sor' => (string)($payload['sor'] ?? ''),
    'isbn' => (string)($payload['isbn'] ?? ''),
    'notes' => (string)($payload['notes'] ?? ''),
    'currentClass' => (string)($payload['currentClass'] ?? ''),
    'respectManualClass' => !empty($payload['respectManualClass']),
    'skipOnline' => !empty($payload['skipOnline']),
    'forceAi' => !empty($payload['forceAi']),
    'manualLabel' => (string)($payload['manualLabel'] ?? ''),
    'authors' => $authors,
    'topics' => $topics,
]);

echo json_encode($result, JSON_UNESCAPED_UNICODE);
