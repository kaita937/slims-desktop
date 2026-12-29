<?php
/**
 * AJAX endpoint: Searchable e-DDC catalog + custom mst_topic classifications
 * with zero-typing recommendations based on current form metadata.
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
if (empty($payload)) {
    $payload = array_merge($_GET, $_POST);
}

$query = trim((string)($payload['q'] ?? ''));
$mainClass = trim((string)($payload['mainClass'] ?? 'all'));
if ($mainClass === '') $mainClass = 'all';

$title = trim((string)($payload['title'] ?? ''));
$sor = trim((string)($payload['sor'] ?? ''));
$notes = trim((string)($payload['notes'] ?? ''));
$biblioID = (int)($payload['biblioID'] ?? 0);
[$authors, $topics] = slims_resolve_form_authors_and_topics(
    $dbs,
    $biblioID,
    is_array($payload['authors'] ?? null) ? $payload['authors'] : [],
    is_array($payload['topics'] ?? null) ? $payload['topics'] : []
);

$authorCutter = slims_extract_author_cutter($authors, $sor, $title);
$titleMark = slims_extract_title_mark($title);

// Build top zero-typing recommendations directly from local memory + form title/topics/notes
$recommendations = [];
$seenRec = [];
if ($title !== '' || !empty($topics) || $notes !== '') {
    $offlineRec = slims_classify_offline($dbs, $title, $topics, $notes, null, $biblioID);
    if ($offlineRec && !empty($offlineRec['suggestions'])) {
        foreach ($offlineRec['suggestions'] as $sug) {
            $ddc = (string)($sug['ddc'] ?? '');
            if ($ddc === '' || isset($seenRec[$ddc])) continue;
            $seenRec[$ddc] = true;
            $badge = 'Rekomendasi';
            if ($sug['source'] === 'offline_master_topic') {
                $badge = 'Subject SLiMS';
            } elseif ($sug['source'] === 'offline_catalog_memory') {
                $badge = 'Memori Katalog';
            }
            $recommendations[] = [
                'ddc' => $ddc,
                'label_id' => (string)($sug['label'] ?? $ddc),
                'label_en' => '',
                'source' => 'recommended',
                'source_badge' => $badge,
                'call_number' => slims_format_call_number($ddc, $authorCutter, $titleMark),
            ];
            if (count($recommendations) >= 5) break;
        }
    }
}

// Merge custom classifications stored in mst_topic + local biblio history + unified 1,000+ e-DDC catalog
$combined = [];
$customRows = [];
if ($qTopic = @$dbs->query("SELECT topic, classification FROM mst_topic WHERE TRIM(COALESCE(classification, '')) <> '' ORDER BY last_update DESC, topic ASC LIMIT 300")) {
    while ($row = $qTopic->fetch_assoc()) {
        $norm = slims_normalize_ddc((string)$row['classification']);
        $ddc = $norm !== '' ? $norm : trim((string)$row['classification']);
        if ($ddc === '') continue;
        $customRows[] = [
            'ddc' => $ddc,
            'main' => preg_match('/^\d/', $ddc) ? (substr($ddc, 0, 1) . '00') : 'custom',
            'label_id' => trim((string)$row['topic']),
            'label_en' => '',
            'phrases' => [trim((string)$row['topic'])],
            'keywords' => [],
            'source' => 'custom',
            'source_badge' => 'Subject SLiMS Saya',
        ];
    }
}
if ($qBibMem = @$dbs->query("SELECT classification, COUNT(*) AS cnt, MAX(title) AS sample_title FROM biblio WHERE TRIM(COALESCE(classification, '')) <> '' GROUP BY classification ORDER BY cnt DESC, MAX(last_update) DESC LIMIT 120")) {
    while ($row = $qBibMem->fetch_assoc()) {
        $norm = slims_normalize_ddc((string)$row['classification']);
        $ddc = $norm !== '' ? $norm : trim((string)$row['classification']);
        if ($ddc === '') continue;
        $cnt = (int)$row['cnt'];
        $sampleTitle = trim((string)$row['sample_title']);
        $customRows[] = [
            'ddc' => $ddc,
            'main' => preg_match('/^\d/', $ddc) ? (substr($ddc, 0, 1) . '00') : 'custom',
            'label_id' => $sampleTitle !== '' ? $sampleTitle : $ddc,
            'label_en' => "Dipakai pada {$cnt} buku di katalog perpustakaan Anda",
            'phrases' => [$sampleTitle],
            'keywords' => [],
            'source' => 'custom',
            'source_badge' => "Memori Katalog ({$cnt})",
        ];
    }
}

if ($mainClass === 'custom') {
    $combined = $customRows;
} else {
    $catalog = slims_load_ddc_catalog();
    foreach ($catalog as $entry) {
        $entry['source'] = 'eddc';
        $entry['source_badge'] = 'e-DDC';
        $combined[] = $entry;
    }
    foreach ($customRows as $cr) {
        $combined[] = $cr;
    }
}

$qLower = strtolower($query);
$qNorm = trim(slims_normalize_search_text($query));
$qTokens = $qNorm !== '' ? array_values(array_filter(explode(' ', $qNorm), fn($t) => $t !== '')) : [];

$matches = [];
foreach ($combined as $entry) {
    if ($mainClass !== 'all' && $mainClass !== 'custom' && $entry['main'] !== $mainClass) {
        continue;
    }

    $ddc = (string)$entry['ddc'];
    $labelId = (string)$entry['label_id'];
    $labelEn = (string)$entry['label_en'];
    $searchBlob = slims_normalize_search_text(
        $ddc . ' ' . $labelId . ' ' . $labelEn . ' ' . implode(' ', $entry['phrases'] ?? []) . ' ' . implode(' ', $entry['keywords'] ?? [])
    );

    $score = 0;
    if ($qLower === '' && empty($qTokens)) {
        $score = ($entry['source'] === 'custom') ? 20 : 10;
    } else {
        if (strtolower($ddc) === $qLower) {
            $score += 500;
        } elseif ($qLower !== '' && strpos(strtolower($ddc), $qLower) === 0) {
            $score += 320;
        } elseif ($qLower !== '' && strpos(strtolower($ddc), $qLower) !== false) {
            $score += 180;
        }

        if ($qNorm !== '') {
            if (strpos(' ' . strtolower(trim($labelId)) . ' ', ' ' . $qNorm . ' ') !== false) {
                $score += 220;
            }
            if ($labelEn !== '' && strpos(' ' . strtolower(trim($labelEn)) . ' ', ' ' . $qNorm . ' ') !== false) {
                $score += 180;
            }
            $allTokensMatch = !empty($qTokens);
            $matchedCount = 0;
            foreach ($qTokens as $tok) {
                if (strpos($searchBlob, ' ' . $tok) !== false || strpos($searchBlob, $tok) !== false) {
                    $matchedCount++;
                } else {
                    $allTokensMatch = false;
                }
            }
            if ($matchedCount > 0) {
                $score += $matchedCount * 40 + ($allTokensMatch ? 60 : 0);
            }
        }
    }

    if ($score > 0) {
        $matches[] = [
            'ddc' => $ddc,
            'main' => $entry['main'],
            'label_id' => $labelId,
            'label_en' => $labelEn,
            'source' => $entry['source'],
            'source_badge' => $entry['source_badge'],
            'call_number' => slims_format_call_number($ddc, $authorCutter, $titleMark),
            'score' => $score,
        ];
    }
}

usort($matches, static function ($a, $b) use ($query) {
    if ($query === '') {
        $cmp = strcmp($a['ddc'], $b['ddc']);
        if ($cmp !== 0) return $cmp;
        return strcmp($a['label_id'], $b['label_id']);
    }
    if ($a['score'] !== $b['score']) {
        return $b['score'] <=> $a['score'];
    }
    return strcmp($a['ddc'], $b['ddc']);
});

// Deduplicate identical (ddc + label_id) pairs cleanly
$results = [];
$seenKeys = [];
foreach ($matches as $m) {
    $k = strtolower($m['ddc'] . '|' . $m['label_id']);
    if (isset($seenKeys[$k])) continue;
    $seenKeys[$k] = true;
    unset($m['score']);
    $results[] = $m;
    if (count($results) >= 60) break;
}

echo json_encode([
    'ok' => true,
    'query' => $query,
    'mainClass' => $mainClass,
    'author_cutter' => $authorCutter,
    'title_mark' => $titleMark,
    'recommendations' => $recommendations,
    'results' => $results,
], JSON_UNESCAPED_UNICODE);
