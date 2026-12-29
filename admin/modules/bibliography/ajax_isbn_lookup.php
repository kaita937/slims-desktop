<?php
/**
 * AJAX endpoint: Free ISBN Quick Metadata & Auto DDC lookup
 * (Open Library Books API + Library of Congress SRU MARCXML).
 * Automatically prepares publisher/place Select2 options and optionally inserts
 * missing Authors/Subjects into the active Bibliography session or record.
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

$isbnRaw = trim((string)($payload['isbn'] ?? ''));
$isbnClean = strtoupper((string)preg_replace('/[^0-9Xx]/', '', $isbnRaw));
if (strlen($isbnClean) !== 10 && strlen($isbnClean) !== 13) {
    echo json_encode([
        'ok' => false,
        'message' => 'Masukkan ISBN 10 atau 13 digit yang valid sebelum menarik data.',
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$biblioID = (int)($payload['biblioID'] ?? 0);
$applyRelations = !isset($payload['applyRelations']) || !empty($payload['applyRelations']);
$canWrite = utility::havePrivilege('bibliography', 'w');

$currentTitle = trim((string)($payload['currentTitle'] ?? ''));
$currentSor = trim((string)($payload['currentSor'] ?? ''));
$currentNotes = trim((string)($payload['currentNotes'] ?? ''));
$rawAuthors = is_array($payload['currentAuthors'] ?? null) ? $payload['currentAuthors'] : [];
$rawTopics = is_array($payload['currentTopics'] ?? null) ? $payload['currentTopics'] : [];

$meta = slims_fetch_isbn_metadata($isbnClean);

$publisherOption = null;
$placeOption = null;
$authorsUpdated = false;
$topicsUpdated = false;

if ($meta !== null) {
    if (!empty($meta['publisher'])) {
        $pubName = trim((string)$meta['publisher']);
        $foundPub = null;
        if ($stmt = @$dbs->prepare('SELECT publisher_id, publisher_name FROM mst_publisher WHERE LOWER(publisher_name) = LOWER(?) LIMIT 1')) {
            $stmt->bind_param('s', $pubName);
            if ($stmt->execute()) {
                $res = $stmt->get_result();
                $foundPub = $res->fetch_assoc() ?: null;
            }
            $stmt->close();
        }
        $publisherOption = $foundPub
            ? ['value' => (string)$foundPub['publisher_id'], 'label' => (string)$foundPub['publisher_name']]
            : ['value' => 'NEW:' . $pubName, 'label' => $pubName];
    }

    if (!empty($meta['publish_place'])) {
        $plName = trim((string)$meta['publish_place']);
        $foundPlace = null;
        if ($stmt = @$dbs->prepare('SELECT place_id, place_name FROM mst_place WHERE LOWER(place_name) = LOWER(?) LIMIT 1')) {
            $stmt->bind_param('s', $plName);
            if ($stmt->execute()) {
                $res = $stmt->get_result();
                $foundPlace = $res->fetch_assoc() ?: null;
            }
            $stmt->close();
        }
        $placeOption = $foundPlace
            ? ['value' => (string)$foundPlace['place_id'], 'label' => (string)$foundPlace['place_name']]
            : ['value' => 'NEW:' . $plName, 'label' => $plName];
    }

    if ($applyRelations && $canWrite) {
        // Populate authors only when the form/record has none yet (non-destructive)
        if (!empty($meta['authors'])) {
            $hasExistingAuthors = false;
            if ($biblioID > 0) {
                if ($q = @$dbs->query("SELECT COUNT(*) FROM biblio_author WHERE biblio_id = {$biblioID}")) {
                    $hasExistingAuthors = ((int)$q->fetch_row()[0]) > 0;
                }
            } else {
                $hasExistingAuthors = !empty($_SESSION['biblioAuthor']) || !empty($rawAuthors);
            }

            if (!$hasExistingAuthors) {
                if ($biblioID === 0 && !isset($_SESSION['biblioAuthor'])) {
                    $_SESSION['biblioAuthor'] = [];
                }
                $level = 1;
                foreach (array_slice($meta['authors'], 0, 4) as $a) {
                    $aName = trim((string)($a['name'] ?? ''));
                    $aType = strtolower((string)($a['type'] ?? 'p')) === 'o' ? 'o' : 'p';
                    if ($aName === '') continue;
                    $aName = substr($aName, 0, 100);

                    $authorId = 0;
                    if ($stmt = @$dbs->prepare('SELECT author_id FROM mst_author WHERE LOWER(author_name) = LOWER(?) AND authority_type = ? LIMIT 1')) {
                        $stmt->bind_param('ss', $aName, $aType);
                        if ($stmt->execute()) {
                            $res = $stmt->get_result();
                            if ($row = $res->fetch_assoc()) {
                                $authorId = (int)$row['author_id'];
                            }
                        }
                        $stmt->close();
                    }
                    if ($authorId <= 0) {
                        if ($stmt = @$dbs->prepare('INSERT INTO mst_author (author_name, authority_type, input_date, last_update) VALUES (?, ?, CURDATE(), CURDATE())')) {
                            $stmt->bind_param('ss', $aName, $aType);
                            if ($stmt->execute()) {
                                $authorId = (int)$stmt->insert_id;
                            }
                            $stmt->close();
                        }
                    }

                    if ($authorId > 0) {
                        if ($biblioID > 0) {
                            @$dbs->query("INSERT IGNORE INTO biblio_author (biblio_id, author_id, level) VALUES ({$biblioID}, {$authorId}, {$level})");
                        } else {
                            $_SESSION['biblioAuthor'][$authorId] = [$authorId, $level];
                        }
                        $authorsUpdated = true;
                        $level = 2;
                    }
                }
            }
        }

        // Populate subjects/topics only when the form/record has none yet (non-destructive)
        if (!empty($meta['subjects'])) {
            $hasExistingTopics = false;
            if ($biblioID > 0) {
                if ($q = @$dbs->query("SELECT COUNT(*) FROM biblio_topic WHERE biblio_id = {$biblioID}")) {
                    $hasExistingTopics = ((int)$q->fetch_row()[0]) > 0;
                }
            } else {
                $hasExistingTopics = !empty($_SESSION['biblioTopic']) || !empty($rawTopics);
            }

            if (!$hasExistingTopics) {
                if ($biblioID === 0 && !isset($_SESSION['biblioTopic'])) {
                    $_SESSION['biblioTopic'] = [];
                }
                $level = 1;
                foreach (array_slice($meta['subjects'], 0, 5) as $sName) {
                    $topicStr = substr(trim((string)$sName), 0, 100);
                    if ($topicStr === '') continue;

                    $topicId = 0;
                    if ($stmt = @$dbs->prepare('SELECT topic_id FROM mst_topic WHERE LOWER(topic) = LOWER(?) LIMIT 1')) {
                        $stmt->bind_param('s', $topicStr);
                        if ($stmt->execute()) {
                            $res = $stmt->get_result();
                            if ($row = $res->fetch_assoc()) {
                                $topicId = (int)$row['topic_id'];
                            }
                        }
                        $stmt->close();
                    }
                    if ($topicId <= 0) {
                        $emptyClass = '';
                        $topicType = 't';
                        if ($stmt = @$dbs->prepare('INSERT INTO mst_topic (topic, topic_type, classification, input_date, last_update) VALUES (?, ?, ?, CURDATE(), CURDATE())')) {
                            $stmt->bind_param('sss', $topicStr, $topicType, $emptyClass);
                            if ($stmt->execute()) {
                                $topicId = (int)$stmt->insert_id;
                            }
                            $stmt->close();
                        }
                    }

                    if ($topicId > 0) {
                        if ($biblioID > 0) {
                            @$dbs->query("INSERT IGNORE INTO biblio_topic (biblio_id, topic_id, level) VALUES ({$biblioID}, {$topicId}, {$level})");
                        } else {
                            $_SESSION['biblioTopic'][$topicId] = [$topicId, $level];
                        }
                        $topicsUpdated = true;
                        $level = 2;
                    }
                }
            }
        }
    }
}

[$resolvedAuthors, $resolvedTopics] = slims_resolve_form_authors_and_topics(
    $dbs,
    $biblioID,
    !empty($rawAuthors) ? $rawAuthors : ($meta['authors'] ?? []),
    !empty($rawTopics) ? $rawTopics : ($meta['subjects'] ?? [])
);

$classify = slims_auto_classify_and_build($dbs, [
    'biblioID' => $biblioID,
    'title' => $currentTitle !== '' ? $currentTitle : ($meta['title'] ?? ''),
    'sor' => $currentSor !== '' ? $currentSor : ($meta['sor'] ?? ''),
    'isbn' => $isbnClean,
    'notes' => $currentNotes !== '' ? $currentNotes : ($meta['notes'] ?? ''),
    'authors' => $resolvedAuthors,
    'topics' => $resolvedTopics,
    'isbnMeta' => $meta,
    'skipOnline' => ($meta === null),
]);

echo json_encode([
    'ok' => true,
    'found' => ($meta !== null),
    'isbn' => $isbnClean,
    'metadata' => $meta,
    'publisher_option' => $publisherOption,
    'place_option' => $placeOption,
    'authors_updated' => $authorsUpdated,
    'topics_updated' => $topicsUpdated,
    'classify' => $classify,
], JSON_UNESCAPED_UNICODE);
