<?php
/**
 * Hybrid (Online ISBN + Offline DDC Catalog & Master Subject) Auto Classifier
 * and Call Number Builder for SLiMS Bibliography form.
 */

if (!defined('INDEX_AUTH') || INDEX_AUTH != 1) {
    die('can not access this file directly');
}

/**
 * Normalizes a candidate DDC string extracted from MARC/API/Database.
 */
function slims_normalize_ddc(string $raw): string
{
    $clean = trim(str_replace(['[', ']'], '', $raw));
    if (preg_match('/(\d{3}(?:\.\d+(?:\/\d+)*)?(?:\/\d+)?)/', $clean, $m)) {
        // Remove Dewey prime segmentation slashes (e.g. 005.13/3 -> 005.133)
        return str_replace('/', '', $m[1]);
    }
    return '';
}

/**
 * Normalizes plain text into space-padded ASCII lowercase words for fast scoring.
 */
function slims_normalize_search_text(string $text): string
{
    $stripped = strip_tags($text);
    $lower = strtolower($stripped);
    $asciiOnly = preg_replace('/[^a-z0-9]+/', ' ', $lower);
    return ' ' . trim((string)$asciiOnly) . ' ';
}

/**
 * Loads the unified curated e-DDC catalog merged with custom entries from ddc_dictionary.php.
 */
function slims_load_ddc_catalog(): array
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }

    $byCode = [];
    $catalogPath = __DIR__ . '/ddc_catalog.php';
    if (file_exists($catalogPath)) {
        $cat = require $catalogPath;
        if (is_array($cat)) {
            foreach ($cat as $row) {
                $ddc = (string)($row['ddc'] ?? '');
                if ($ddc === '') continue;
                $byCode[$ddc] = [
                    'ddc' => $ddc,
                    'main' => (string)($row['main'] ?? (substr($ddc, 0, 1) . '00')),
                    'label_id' => (string)($row['label_id'] ?? ($row['label'] ?? $ddc)),
                    'label_en' => (string)($row['label_en'] ?? ''),
                    'phrases' => array_values((array)($row['phrases'] ?? [])),
                    'keywords' => array_values((array)($row['keywords'] ?? [])),
                    'source' => 'eddc',
                ];
            }
        }
    }

    $dictPath = __DIR__ . '/ddc_dictionary.php';
    if (file_exists($dictPath)) {
        $dict = require $dictPath;
        if (is_array($dict)) {
            foreach ($dict as $row) {
                $ddc = (string)($row['ddc'] ?? '');
                if ($ddc === '') continue;
                if (!isset($byCode[$ddc])) {
                    $byCode[$ddc] = [
                        'ddc' => $ddc,
                        'main' => substr($ddc, 0, 1) . '00',
                        'label_id' => (string)($row['label'] ?? $ddc),
                        'label_en' => '',
                        'phrases' => array_values((array)($row['phrases'] ?? [])),
                        'keywords' => array_values((array)($row['keywords'] ?? [])),
                        'source' => 'eddc',
                    ];
                } else {
                    $byCode[$ddc]['phrases'] = array_values(array_unique(array_merge(
                        $byCode[$ddc]['phrases'],
                        (array)($row['phrases'] ?? [])
                    )));
                    $byCode[$ddc]['keywords'] = array_values(array_unique(array_merge(
                        $byCode[$ddc]['keywords'],
                        (array)($row['keywords'] ?? [])
                    )));
                }
            }
        }
    }

    $cache = array_values($byCode);
    return $cache;
}

/**
 * Extracts a 3-letter author / main-entry cutter (e.g., "Andrea Hirata" -> "Hir").
 */
function slims_extract_author_cutter(array $authors, string $sor = '', string $title = ''): string
{
    $ignoreTitles = [
        'prof', 'dr', 'drs', 'dra', 'ir', 'h', 'hj', 'kh', 'ust', 'ustadz',
        'sir', 'mr', 'mrs', 'ms', 'miss', 'tuan', 'ibu', 'bapak'
    ];
    $articles = ['the', 'an', 'a'];

    $chosenName = '';
    $authorityType = 'p';

    foreach ($authors as $item) {
        if (is_array($item)) {
            $name = trim((string)($item['name'] ?? ''));
            if ($name !== '') {
                $chosenName = $name;
                $authorityType = strtolower((string)($item['type'] ?? 'p'));
                break;
            }
        } else {
            $name = trim((string)$item);
            if ($name !== '') {
                $chosenName = $name;
                break;
            }
        }
    }

    if ($chosenName === '' && trim($sor) !== '') {
        // Take first contributor from Statement of Responsibility
        $sorParts = preg_split('/\s*[;\/&]\s*|\s+\bdan\b\s+/iu', trim($sor));
        $chosenName = trim((string)($sorParts[0] ?? ''));
    }

    $candidateWord = '';
    if ($chosenName !== '') {
        // Strip trailing academic credentials following a comma (e.g., "Budi Santoso, S.Kom., M.T.")
        $cleaned = preg_replace(
            '/\s*,\s*(?:S\.?[A-Za-z\.]{1,10}|M\.?[A-Za-z\.]{1,10}|Ph\.?D\.?|Dr\.?|Prof\.?|Ir\.?|MBA|SE|SH|ST|MM|MA|MS|Drs\.?|Dra\.?)\b.*/iu',
            '',
            $chosenName
        );
        $cleaned = trim((string)$cleaned);

        if ($authorityType === 'p' && strpos($cleaned, ',') !== false) {
            // Inverted authority name: "Hirata, Andrea" -> "Hirata"
            $beforeComma = trim(explode(',', $cleaned, 2)[0]);
            $parts = preg_split('/\s+/u', $beforeComma) ?: [];
            foreach ($parts as $p) {
                $lettersOnly = preg_replace('/[^a-zA-Z]/', '', $p);
                if ($lettersOnly !== '' && !in_array(strtolower($lettersOnly), $ignoreTitles, true)) {
                    $candidateWord = $lettersOnly;
                    break;
                }
            }
        } else {
            // Split into meaningful alphabetic words, ignoring honorific prefixes
            $rawWords = preg_split('/\s+/u', $cleaned) ?: [];
            $words = [];
            foreach ($rawWords as $w) {
                $lettersOnly = preg_replace('/[^a-zA-Z]/', '', $w);
                if ($lettersOnly === '') continue;
                if (in_array(strtolower($lettersOnly), $ignoreTitles, true)) continue;
                $words[] = $lettersOnly;
            }
            if (!empty($words)) {
                $candidateWord = ($authorityType === 'p') ? end($words) : reset($words);
            }
        }
    }

    if ($candidateWord === '' && trim($title) !== '') {
        $titleWords = preg_split('/\s+/u', trim($title)) ?: [];
        foreach ($titleWords as $tw) {
            $lettersOnly = preg_replace('/[^a-zA-Z]/', '', $tw);
            if ($lettersOnly === '') continue;
            if (in_array(strtolower($lettersOnly), $articles, true)) continue;
            $candidateWord = $lettersOnly;
            break;
        }
    }

    $letters = preg_replace('/[^a-zA-Z]/', '', $candidateWord);
    if ($letters === '') {
        return '';
    }
    return ucfirst(strtolower(substr($letters, 0, 3)));
}

/**
 * Extracts the lowercase 1-letter title filing mark (skipping leading English articles a/an/the).
 */
function slims_extract_title_mark(string $title): string
{
    $clean = trim($title);
    $clean = preg_replace('/^[^a-zA-Z0-9]+/u', '', $clean);
    $clean = preg_replace('/\A(?:the|an|a)\s+/iu', '', (string)$clean);
    if (preg_match('/([a-zA-Z0-9])/', (string)$clean, $m)) {
        return strtolower($m[1]);
    }
    return '';
}

/**
 * Composes the spaced Call Number string cleanly for SLiMS label printing.
 */
function slims_format_call_number(string $ddc, string $authorCutter, string $titleMark): string
{
    $parts = array_values(array_filter([$ddc, $authorCutter, $titleMark], fn($p) => $p !== ''));
    return implode(' ', $parts);
}

/**
 * Fetches URL text safely via PHP cURL with short timeout (safe fallback on offline).
 */
function slims_default_http_get(string $url, int $timeoutSec = 3): ?string
{
    if (!function_exists('curl_init')) {
        $ctx = stream_context_create([
            'http' => ['timeout' => $timeoutSec, 'ignore_errors' => true],
            'ssl' => ['verify_peer' => true, 'verify_peer_name' => true],
        ]);
        $res = @file_get_contents($url, false, $ctx);
        return ($res === false || $res === '') ? null : $res;
    }

    $ch = curl_init($url);
    if ($ch === false) return null;

    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS => 3,
        CURLOPT_CONNECTTIMEOUT => min(2, $timeoutSec),
        CURLOPT_TIMEOUT => $timeoutSec,
        CURLOPT_USERAGENT => 'SLiMS-Desktop-AutoClassify/1.0',
        CURLOPT_HTTPHEADER => ['Accept: application/json, application/xml, text/xml;q=0.9, */*;q=0.8'],
    ]);

    $body = curl_exec($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if (!is_string($body) || $body === '' || $httpCode < 200 || $httpCode >= 400) {
        return null;
    }
    return $body;
}

/**
 * Queries Open Library Books API and Perpusnas RI SRU for a book's DDC by ISBN.
 */
function slims_lookup_online_ddc_by_isbn(string $isbnRaw, ?callable $httpFetcher = null): ?array
{
    $isbn = preg_replace('/[^0-9Xx]/', '', $isbnRaw);
    $len = strlen($isbn);
    if ($len !== 10 && $len !== 13) {
        return null;
    }

    $fetch = $httpFetcher ?: 'slims_default_http_get';

    // 1. Open Library ISBN API
    $olUrl = 'https://openlibrary.org/api/books?bibkeys=ISBN:' . rawurlencode($isbn) . '&jscmd=details&format=json';
    $olRaw = @$fetch($olUrl, 3);
    if (is_string($olRaw) && $olRaw !== '') {
        $olJson = json_decode($olRaw, true);
        if (is_array($olJson)) {
            $entry = $olJson['ISBN:' . $isbn] ?? reset($olJson);
            $details = is_array($entry) ? ($entry['details'] ?? []) : [];
            $candidates = [];
            if (!empty($details['dewey_decimal_class'])) {
                $candidates = array_merge($candidates, (array)$details['dewey_decimal_class']);
            }
            if (!empty($details['classifications']['dewey_decimal_class'])) {
                $candidates = array_merge($candidates, (array)$details['classifications']['dewey_decimal_class']);
            }
            foreach ($candidates as $cand) {
                $norm = slims_normalize_ddc((string)$cand);
                if ($norm !== '') {
                    return [
                        'ddc' => $norm,
                        'label' => 'ISBN Online (Open Library)',
                        'source' => 'online_isbn_openlibrary',
                        'source_label' => 'ISBN Online (Open Library)',
                        'confidence' => 'high',
                    ];
                }
            }
        }
    }

    // 2. Perpustakaan Nasional RI MARC SRU (tags 082$a / 084$a)
    $sruUrl = 'https://opac.perpusnas.go.id/sru.aspx?operation=searchRetrieve&query=' . rawurlencode('bath.isbn="' . $isbn . '"') . '&startRecord=1&maximumRecords=3';
    $xmlRaw = @$fetch($sruUrl, 3);
    if (is_string($xmlRaw) && stripos($xmlRaw, '<') !== false) {
        $prevErr = libxml_use_internal_errors(true);
        $xml = @simplexml_load_string($xmlRaw);
        libxml_clear_errors();
        libxml_use_internal_errors($prevErr);

        if ($xml instanceof SimpleXMLElement) {
            foreach (['082', '084'] as $tag) {
                $nodes = $xml->xpath('//*[local-name()="datafield" and @tag="' . $tag . '"]/*[local-name()="subfield" and @code="a"]');
                if (is_array($nodes)) {
                    foreach ($nodes as $n) {
                        $norm = slims_normalize_ddc((string)$n);
                        if ($norm !== '') {
                            return [
                                'ddc' => $norm,
                                'label' => 'ISBN Online (Perpusnas RI)',
                                'source' => 'online_isbn_perpusnas',
                                'source_label' => 'ISBN Online (Perpusnas RI)',
                                'confidence' => 'high',
                            ];
                        }
                    }
                }
            }
        }
    }

    return null;
}

/**
 * Scores unified e-DDC entries against title, topics, and notes, returning top matches sorted descending.
 */
function slims_rank_ddc_candidates(string $title, array $topics = [], string $notes = '', int $limit = 5, ?array $catalog = null): array
{
    if ($catalog === null) {
        $catalog = slims_load_ddc_catalog();
    }

    $titleHay = slims_normalize_search_text($title);
    $topicHay = slims_normalize_search_text(implode(' ', $topics));
    $notesHay = slims_normalize_search_text($notes);

    $ranked = [];
    foreach ($catalog as $entry) {
        $score = 0;

        foreach ($entry['phrases'] ?? [] as $phrase) {
            $needle = slims_normalize_search_text((string)$phrase);
            if (trim($needle) === '') continue;
            $wordBoost = max(1, substr_count(trim($needle), ' ') + 1);
            if (strpos($topicHay, $needle) !== false) $score += 48 * $wordBoost;
            if (strpos($titleHay, $needle) !== false) $score += 36 * $wordBoost;
            if (strpos($notesHay, $needle) !== false) $score += 12 * $wordBoost;
        }

        foreach ($entry['keywords'] ?? [] as $kw) {
            $needle = slims_normalize_search_text((string)$kw);
            if (trim($needle) === '') continue;
            if (strpos($topicHay, $needle) !== false) $score += 20;
            if (strpos($titleHay, $needle) !== false) $score += 15;
            if (strpos($notesHay, $needle) !== false) $score += 5;
        }

        // Also match meaningful words from bilingual labels if not explicitly listed in keywords
        $labelText = ($entry['label_id'] ?? '') . ' ' . ($entry['label_en'] ?? '');
        $labelWords = array_unique(array_filter(
            explode(' ', trim(slims_normalize_search_text($labelText))),
            fn($w) => strlen($w) >= 4
        ));
        foreach ($labelWords as $lw) {
            $needle = ' ' . $lw . ' ';
            if (strpos($topicHay, $needle) !== false) $score += 14;
            if (strpos($titleHay, $needle) !== false) $score += 10;
            if (strpos($notesHay, $needle) !== false) $score += 3;
        }

        if ($score > 0) {
            $ranked[] = [
                'ddc' => $entry['ddc'],
                'label' => $entry['label_id'] ?: ($entry['label_en'] ?: $entry['ddc']),
                'label_en' => $entry['label_en'] ?? '',
                'score' => $score,
            ];
        }
    }

    usort($ranked, static function ($a, $b) {
        if ($a['score'] !== $b['score']) {
            return $b['score'] <=> $a['score'];
        }
        return strlen($b['ddc']) <=> strlen($a['ddc']);
    });

    return array_slice($ranked, 0, max(1, $limit));
}

/**
 * Classifies a bibliographic entry offline and returns top match + ordered suggestions.
 */
function slims_classify_offline($dbs, string $title, array $topics = [], string $notes = '', ?array $catalog = null): ?array
{
    $cleanTopics = array_values(array_filter(array_map('trim', $topics), fn($t) => $t !== ''));
    $suggestions = [];
    $seenDdc = [];

    $pushSuggestion = static function (array $item) use (&$suggestions, &$seenDdc) {
        $ddc = (string)($item['ddc'] ?? '');
        if ($ddc === '' || isset($seenDdc[$ddc])) return;
        $seenDdc[$ddc] = true;
        $suggestions[] = $item;
    };

    // 1. Check mst_topic.classification for selected / typed Subject(s)
    if ($dbs && !empty($cleanTopics)) {
        $placeholders = implode(',', array_fill(0, count($cleanTopics), '?'));
        $sql = "SELECT topic, classification FROM mst_topic WHERE topic IN ($placeholders) AND TRIM(COALESCE(classification, '')) <> '' ORDER BY last_update DESC LIMIT 5";
        if ($stmt = @$dbs->prepare($sql)) {
            $types = str_repeat('s', count($cleanTopics));
            $stmt->bind_param($types, ...$cleanTopics);
            if ($stmt->execute()) {
                $res = $stmt->get_result();
                while ($row = $res->fetch_assoc()) {
                    $norm = slims_normalize_ddc((string)$row['classification']);
                    if ($norm !== '') {
                        $pushSuggestion([
                            'ddc' => $norm,
                            'label' => $row['topic'],
                            'source' => 'offline_master_topic',
                            'source_label' => 'Master Subject SLiMS (' . $row['topic'] . ')',
                            'confidence' => 'high',
                        ]);
                    }
                }
            }
            $stmt->close();
        }
    }

    // 2. Rank curated e-DDC catalog (covers all 000..999 + Indonesian subdivisions)
    $rankedDict = slims_rank_ddc_candidates($title, $cleanTopics, $notes, 6, $catalog);
    foreach ($rankedDict as $cand) {
        if ($cand['score'] >= 10) {
            $pushSuggestion([
                'ddc' => $cand['ddc'],
                'label' => $cand['label'],
                'source' => 'offline_dictionary',
                'source_label' => 'Kamus e-DDC Offline (' . $cand['label'] . ')',
                'confidence' => $cand['score'] >= 40 ? 'medium' : 'low',
            ]);
        }
    }

    // 3. Local catalog consistency fallback (match significant title words in existing biblio)
    $titleHay = slims_normalize_search_text($title);
    $stopwords = [
        'dan', 'atau', 'yang', 'untuk', 'dengan', 'dari', 'pada', 'dalam', 'sebagai', 'tentang',
        'pengantar', 'dasar', 'dasar2', 'teori', 'praktik', 'modul', 'buku', 'panduan', 'ilmu',
        'studi', 'kajian', 'analisis', 'pendekatan', 'pengenalan', 'serta', 'secara',
        'the', 'and', 'for', 'with', 'from', 'into', 'guide', 'introduction', 'modern', 'principles'
    ];
    $titleTokens = array_values(array_unique(array_filter(
        explode(' ', trim($titleHay)),
        fn($w) => strlen($w) >= 4 && !in_array($w, $stopwords, true)
    )));

    if ($dbs && !empty($titleTokens)) {
        $checkTokens = array_slice($titleTokens, 0, 5);
        $likeClauses = [];
        $params = [];
        $types = '';
        foreach ($checkTokens as $tok) {
            $likeClauses[] = 'LOWER(title) LIKE ?';
            $params[] = '%' . $tok . '%';
            $types .= 's';
        }
        $sql = "SELECT title, classification FROM biblio WHERE TRIM(COALESCE(classification, '')) <> '' AND (" . implode(' OR ', $likeClauses) . ") LIMIT 25";
        if ($stmt = @$dbs->prepare($sql)) {
            $stmt->bind_param($types, ...$params);
            if ($stmt->execute()) {
                $res = $stmt->get_result();
                $bestLocal = null;
                $bestOverlap = 0;
                $neededOverlap = count($checkTokens) >= 2 ? 2 : 1;
                while ($row = $res->fetch_assoc()) {
                    $normDdc = slims_normalize_ddc((string)$row['classification']);
                    if ($normDdc === '') continue;
                    $rowHay = slims_normalize_search_text((string)$row['title']);
                    $hits = 0;
                    foreach ($checkTokens as $tok) {
                        if (strpos($rowHay, ' ' . $tok . ' ') !== false) $hits++;
                    }
                    if ($hits >= $neededOverlap && $hits > $bestOverlap) {
                        $bestOverlap = $hits;
                        $bestLocal = ['ddc' => $normDdc, 'matched_title' => $row['title']];
                    }
                }
                if ($bestLocal !== null) {
                    $pushSuggestion([
                        'ddc' => $bestLocal['ddc'],
                        'label' => $bestLocal['matched_title'],
                        'source' => 'offline_catalog_match',
                        'source_label' => 'Katalog Lokal Serupa (' . $bestLocal['matched_title'] . ')',
                        'confidence' => 'medium',
                    ]);
                }
            }
            $stmt->close();
        }
    }

    // 4. Include lower-score e-DDC candidates if still empty
    if (empty($suggestions) && !empty($rankedDict)) {
        foreach ($rankedDict as $cand) {
            $pushSuggestion([
                'ddc' => $cand['ddc'],
                'label' => $cand['label'],
                'source' => 'offline_dictionary',
                'source_label' => 'Kamus e-DDC Offline (' . $cand['label'] . ')',
                'confidence' => 'low',
            ]);
        }
    }

    if (empty($suggestions)) {
        return null;
    }

    $primary = $suggestions[0];
    $primary['suggestions'] = array_slice($suggestions, 0, 5);
    return $primary;
}

/**
 * Resolves authors (preserving authority_type from DB/session) and topics for form endpoints.
 */
function slims_resolve_form_authors_and_topics($dbs, int $biblioID, array $rawAuthors, array $rawTopics): array
{
    $dbAuthors = [];
    if ($dbs && $biblioID > 0) {
        $q = @$dbs->query(
            "SELECT a.author_name, a.authority_type FROM biblio_author AS ba
             INNER JOIN mst_author AS a ON ba.author_id = a.author_id
             WHERE ba.biblio_id = {$biblioID} ORDER BY ba.level ASC LIMIT 5"
        );
        if ($q) {
            while ($row = $q->fetch_assoc()) {
                $dbAuthors[] = [
                    'name' => trim((string)$row['author_name']),
                    'type' => strtolower((string)($row['authority_type'] ?: 'p')),
                ];
            }
        }
    } elseif ($dbs && !empty($_SESSION['biblioAuthor'])) {
        foreach ($_SESSION['biblioAuthor'] as $sessAuthor) {
            $aid = (int)($sessAuthor[0] ?? 0);
            if ($aid <= 0) continue;
            $q = @$dbs->query("SELECT author_name, authority_type FROM mst_author WHERE author_id = {$aid} LIMIT 1");
            if ($q && ($row = $q->fetch_assoc())) {
                $dbAuthors[] = [
                    'name' => trim((string)$row['author_name']),
                    'type' => strtolower((string)($row['authority_type'] ?: 'p')),
                ];
            }
        }
    }

    $typeByName = [];
    foreach ($dbAuthors as $dba) {
        $typeByName[strtolower($dba['name'])] = $dba['type'];
    }

    $authors = [];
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

    $topics = [];
    foreach ($rawTopics as $t) {
        $val = trim((string)$t);
        if ($val !== '') $topics[] = $val;
    }
    if (empty($topics)) {
        if ($dbs && $biblioID > 0) {
            $q = @$dbs->query(
                "SELECT t.topic FROM biblio_topic AS bt
                 INNER JOIN mst_topic AS t ON bt.topic_id = t.topic_id
                 WHERE bt.biblio_id = {$biblioID} ORDER BY bt.level ASC"
            );
            if ($q) {
                while ($row = $q->fetch_assoc()) {
                    $topics[] = trim((string)$row['topic']);
                }
            }
        } elseif ($dbs && !empty($_SESSION['biblioTopic'])) {
            foreach ($_SESSION['biblioTopic'] as $sessTopic) {
                $tid = (int)($sessTopic[0] ?? 0);
                if ($tid <= 0) continue;
                $q = @$dbs->query("SELECT topic FROM mst_topic WHERE topic_id = {$tid} LIMIT 1");
                if ($q && ($row = $q->fetch_assoc())) {
                    $topics[] = trim((string)$row['topic']);
                }
            }
        }
    }

    return [$authors, array_values(array_filter(array_unique($topics), fn($v) => $v !== ''))];
}

/**
 * Full hybrid pipeline returning classification, Call Number, and clickable e-DDC suggestions.
 */
function slims_auto_classify_and_build($dbs, array $input, ?callable $httpFetcher = null): array
{
    $title = trim((string)($input['title'] ?? ''));
    $sor = trim((string)($input['sor'] ?? ''));
    $isbn = trim((string)($input['isbn'] ?? ''));
    $notes = trim((string)($input['notes'] ?? ''));
    $authors = is_array($input['authors'] ?? null) ? $input['authors'] : [];
    $topics = is_array($input['topics'] ?? null) ? $input['topics'] : [];
    $currentClass = trim((string)($input['currentClass'] ?? ''));
    if (strcasecmp($currentClass, 'NONE') === 0) {
        $currentClass = '';
    }
    $respectManual = !empty($input['respectManualClass']);
    $skipOnline = !empty($input['skipOnline']);

    $authorCutter = slims_extract_author_cutter($authors, $sor, $title);
    $titleMark = slims_extract_title_mark($title);

    $onlineMatch = null;
    $offlineResult = slims_classify_offline($dbs, $title, $topics, $notes);

    $classResult = null;
    if ($respectManual && $currentClass !== '') {
        $cleanCur = trim((string)preg_replace('/^NEW:/i', '', $currentClass));
        $customLabel = trim((string)($input['manualLabel'] ?? ''));
        $classResult = [
            'ddc' => $cleanCur,
            'label' => $customLabel !== '' ? $customLabel : 'Pilihan Manual / e-DDC',
            'source' => 'manual_class',
            'source_label' => $customLabel !== ''
                ? 'e-DDC / Pilihan Anda (' . $customLabel . ')'
                : 'Menggunakan Klasifikasi pilihan Anda',
            'confidence' => 'high',
        ];
    } else {
        if (!$skipOnline && $isbn !== '') {
            $onlineMatch = slims_lookup_online_ddc_by_isbn($isbn, $httpFetcher);
        }
        if ($onlineMatch !== null) {
            $classResult = $onlineMatch;
        } elseif ($offlineResult !== null) {
            $classResult = $offlineResult;
        } elseif ($currentClass !== '') {
            $cleanCur = trim((string)preg_replace('/^NEW:/i', '', $currentClass));
            $classResult = [
                'ddc' => $cleanCur,
                'label' => 'Nilai Saat Ini',
                'source' => 'manual_class',
                'source_label' => 'Klasifikasi tidak terdeteksi otomatis; memakai nilai saat ini',
                'confidence' => 'low',
            ];
        }
    }

    $ddc = $classResult ? (string)$classResult['ddc'] : '';
    $callNumber = slims_format_call_number($ddc, $authorCutter, $titleMark);

    // Build clickable zero-typing suggestion buttons (combining online/manual primary + offline e-DDC alternatives)
    $rawSuggestions = [];
    if ($classResult && $ddc !== '') {
        $rawSuggestions[] = [
            'ddc' => $ddc,
            'label' => $classResult['label'] ?? $ddc,
            'source' => $classResult['source'],
            'source_label' => $classResult['source_label'],
        ];
    }
    if ($offlineResult && !empty($offlineResult['suggestions'])) {
        foreach ($offlineResult['suggestions'] as $s) {
            $rawSuggestions[] = $s;
        }
    }

    $suggestions = [];
    $seenDdc = [];
    foreach ($rawSuggestions as $s) {
        $sDdc = (string)($s['ddc'] ?? '');
        if ($sDdc === '' || isset($seenDdc[$sDdc])) continue;
        $seenDdc[$sDdc] = true;
        $suggestions[] = [
            'ddc' => $sDdc,
            'label' => (string)($s['label'] ?? $sDdc),
            'call_number' => slims_format_call_number($sDdc, $authorCutter, $titleMark),
            'source' => (string)($s['source'] ?? 'offline_dictionary'),
            'source_label' => (string)($s['source_label'] ?? ''),
        ];
        if (count($suggestions) >= 5) break;
    }

    return [
        'ok' => true,
        'classification' => $ddc,
        'call_number' => $callNumber,
        'author_cutter' => $authorCutter,
        'title_mark' => $titleMark,
        'source' => $classResult ? $classResult['source'] : 'none',
        'source_label' => $classResult ? $classResult['source_label'] : 'Topik belum dikenali otomatis — klik "Cari Bagan e-DDC..." untuk memilih.',
        'confidence' => $classResult ? $classResult['confidence'] : 'none',
        'suggestions' => $suggestions,
    ];
}
