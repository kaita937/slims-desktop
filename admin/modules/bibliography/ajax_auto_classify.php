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

// Resolve authors (combine DB/session authoritative authority_type with JS DOM payload)
$dbAuthors = [];
if ($biblioID > 0) {
    $q = $dbs->query(
        "SELECT a.author_name, a.authority_type FROM biblio_author AS ba
         INNER JOIN mst_author AS a ON ba.author_id = a.author_id
         WHERE ba.biblio_id = {$biblioID} ORDER BY ba.level ASC LIMIT 5"
    );
    if ($q) {
        while ($row = $q->fetch_assoc()) {
            $dbAuthors[] = ['name' => trim((string)$row['author_name']), 'type' => strtolower((string)($row['authority_type'] ?: 'p'))];
        }
    }
} elseif (!empty($_SESSION['biblioAuthor'])) {
    foreach ($_SESSION['biblioAuthor'] as $sessAuthor) {
        $aid = (int)($sessAuthor[0] ?? 0);
        if ($aid <= 0) continue;
        $q = $dbs->query("SELECT author_name, authority_type FROM mst_author WHERE author_id = {$aid} LIMIT 1");
        if ($q && ($row = $q->fetch_assoc())) {
            $dbAuthors[] = ['name' => trim((string)$row['author_name']), 'type' => strtolower((string)($row['authority_type'] ?: 'p'))];
        }
    }
}

$authors = [];
$rawAuthors = is_array($payload['authors'] ?? null) ? $payload['authors'] : [];
$typeByName = [];
foreach ($dbAuthors as $dba) {
    $typeByName[strtolower($dba['name'])] = $dba['type'];
}
foreach ($rawAuthors as $a) {
    if (is_array($a) && !empty($a['name'])) {
        $name = trim((string)$a['name']);
        $type = strtolower((string)($a['type'] ?? ($typeByName[strtolower($name)] ?? 'p')));
        $authors[] = ['name' => $name, 'type' => $type];
    } elseif (is_string($a) && trim($a) !== '') {
        $name = trim($a);
        $authors[] = ['name' => $name, 'type' => $typeByName[strtolower($name)] ?? 'p'];
    }
}
if (empty($authors)) {
    $authors = $dbAuthors;
}

// Resolve topics (merge JS DOM list + DB/session)
$topics = [];
if (is_array($payload['topics'] ?? null)) {
    foreach ($payload['topics'] as $t) {
        $val = trim((string)$t);
        if ($val !== '') $topics[] = $val;
    }
}
if (empty($topics)) {
    if ($biblioID > 0) {
        $q = $dbs->query(
            "SELECT t.topic FROM biblio_topic AS bt
             INNER JOIN mst_topic AS t ON bt.topic_id = t.topic_id
             WHERE bt.biblio_id = {$biblioID} ORDER BY bt.level ASC"
        );
        if ($q) {
            while ($row = $q->fetch_assoc()) {
                $topics[] = $row['topic'];
            }
        }
    } elseif (!empty($_SESSION['biblioTopic'])) {
        foreach ($_SESSION['biblioTopic'] as $sessTopic) {
            $tid = (int)($sessTopic[0] ?? 0);
            if ($tid <= 0) continue;
            $q = $dbs->query("SELECT topic FROM mst_topic WHERE topic_id = {$tid} LIMIT 1");
            if ($q && ($row = $q->fetch_assoc())) {
                $topics[] = $row['topic'];
            }
        }
    }
}

$result = slims_auto_classify_and_build($dbs, [
    'title' => (string)($payload['title'] ?? ''),
    'sor' => (string)($payload['sor'] ?? ''),
    'isbn' => (string)($payload['isbn'] ?? ''),
    'notes' => (string)($payload['notes'] ?? ''),
    'currentClass' => (string)($payload['currentClass'] ?? ''),
    'respectManualClass' => !empty($payload['respectManualClass']),
    'skipOnline' => !empty($payload['skipOnline']),
    'authors' => $authors,
    'topics' => $topics,
]);

echo json_encode($result, JSON_UNESCAPED_UNICODE);
