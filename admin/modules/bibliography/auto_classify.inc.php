<?php
/**
 * Hybrid (Online ISBN + Offline DDC Dictionary & Master Subject) Auto Classifier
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
        // Take first contributor from Statement of Responsibility (split on ; / , / & / dan)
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
                // Personal author uses surname (last word); organizational entry uses first significant word
                $candidateWord = ($authorityType === 'p') ? end($words) : reset($words);
            }
        }
    }

    // Fallback: use first significant word of title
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
    // Strip leading quotes, brackets, or punctuation
    $clean = preg_replace('/^[^a-zA-Z0-9]+/u', '', $clean);
    // Skip leading English articles followed by whitespace ("The Cathedral..." -> "Cathedral...")
    $clean = preg_replace('/\A(?:the|an|a)\s+/iu', '', (string)$clean);
    if (preg_match('/([a-zA-Z0-9])/', (string)$clean, $m)) {
        return strtolower($m[1]);
    }
    return '';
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

    // 1. Open Library ISBN API (fast JSON with classifications / dewey_decimal_class)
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
 * Classifies a bibliographic entry offline using mst_topic, local biblio consistency,
 * and the weighted bilingual DDC keyword dictionary.
 */
function slims_classify_offline($dbs, string $title, array $topics = [], string $notes = '', ?array $dictionary = null): ?array
{
    $cleanTopics = array_values(array_filter(array_map('trim', $topics), fn($t) => $t !== ''));

    // Priority 1: Check mst_topic.classification for selected / typed Subject(s)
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
                        $stmt->close();
                        return [
                            'ddc' => $norm,
                            'source' => 'offline_master_topic',
                            'source_label' => 'Master Subject SLiMS (' . $row['topic'] . ')',
                            'confidence' => 'high',
                        ];
                    }
                }
            }
            $stmt->close();
        }
    }

    // Load dictionary once
    if ($dictionary === null) {
        $dictionary = require __DIR__ . '/ddc_dictionary.php';
    }

    $normalizeHaystack = static function (string $text): string {
        $stripped = strip_tags($text);
        $lower = strtolower($stripped);
        $asciiOnly = preg_replace('/[^a-z0-9]+/', ' ', $lower);
        return ' ' . trim((string)$asciiOnly) . ' ';
    };

    $titleHay = $normalizeHaystack($title);
    $topicHay = $normalizeHaystack(implode(' ', $cleanTopics));
    $notesHay = $normalizeHaystack($notes);

    // Priority 2: Curated weighted bilingual DDC dictionary
    $bestEntry = null;
    $bestScore = 0;

    foreach ($dictionary as $entry) {
        $score = 0;
        foreach ($entry['phrases'] ?? [] as $phrase) {
            $needle = ' ' . trim((string)preg_replace('/[^a-z0-9]+/', ' ', strtolower((string)$phrase))) . ' ';
            if (trim($needle) === '') continue;
            $wordBoost = max(1, substr_count(trim($needle), ' ') + 1);
            if (strpos($topicHay, $needle) !== false) $score += 48 * $wordBoost;
            if (strpos($titleHay, $needle) !== false) $score += 36 * $wordBoost;
            if (strpos($notesHay, $needle) !== false) $score += 12 * $wordBoost;
        }
        foreach ($entry['keywords'] ?? [] as $kw) {
            $needle = ' ' . trim((string)preg_replace('/[^a-z0-9]+/', ' ', strtolower((string)$kw))) . ' ';
            if (trim($needle) === '') continue;
            if (strpos($topicHay, $needle) !== false) $score += 20;
            if (strpos($titleHay, $needle) !== false) $score += 15;
            if (strpos($notesHay, $needle) !== false) $score += 5;
        }

        if ($score > $bestScore) {
            $bestScore = $score;
            $bestEntry = $entry;
        }
    }

    if ($bestEntry !== null && $bestScore >= 15) {
        return [
            'ddc' => $bestEntry['ddc'],
            'source' => 'offline_dictionary',
            'source_label' => 'Kamus DDC Offline (' . $bestEntry['label'] . ')',
            'confidence' => $bestScore >= 40 ? 'medium' : 'low',
        ];
    }

    // Priority 3: Local catalog consistency fallback (match significant non-stopword title words in biblio)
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
                    $rowHay = $normalizeHaystack((string)$row['title']);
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
                    $stmt->close();
                    return [
                        'ddc' => $bestLocal['ddc'],
                        'source' => 'offline_catalog_match',
                        'source_label' => 'Katalog Lokal Serupa (' . $bestLocal['matched_title'] . ')',
                        'confidence' => 'medium',
                    ];
                }
            }
            $stmt->close();
        }
    }

    // If low dictionary score (<15, e.g. only matched in notes), still surface it cleanly
    if ($bestEntry !== null && $bestScore > 0) {
        return [
            'ddc' => $bestEntry['ddc'],
            'source' => 'offline_dictionary',
            'source_label' => 'Kamus DDC Offline (' . $bestEntry['label'] . ')',
            'confidence' => 'low',
        ];
    }

    return null;
}

/**
 * Full hybrid pipeline returning classification + composed Call Number.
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

    $classResult = null;
    if ($respectManual && $currentClass !== '') {
        $cleanCur = preg_replace('/^NEW:/i', '', $currentClass);
        $classResult = [
            'ddc' => trim((string)$cleanCur),
            'source' => 'manual_class',
            'source_label' => 'Menggunakan Klasifikasi pilihan Anda',
            'confidence' => 'high',
        ];
    } else {
        if (!$skipOnline && $isbn !== '') {
            $classResult = slims_lookup_online_ddc_by_isbn($isbn, $httpFetcher);
        }
        if ($classResult === null) {
            $classResult = slims_classify_offline($dbs, $title, $topics, $notes);
        }
        if ($classResult === null && $currentClass !== '') {
            $cleanCur = preg_replace('/^NEW:/i', '', $currentClass);
            $classResult = [
                'ddc' => trim((string)$cleanCur),
                'source' => 'manual_class',
                'source_label' => 'Klasifikasi tidak terdeteksi otomatis; memakai nilai saat ini',
                'confidence' => 'low',
            ];
        }
    }

    $ddc = $classResult ? (string)$classResult['ddc'] : '';
    $parts = array_values(array_filter([$ddc, $authorCutter, $titleMark], fn($p) => $p !== ''));
    $callNumber = implode(' ', $parts);

    return [
        'ok' => true,
        'classification' => $ddc,
        'call_number' => $callNumber,
        'author_cutter' => $authorCutter,
        'title_mark' => $titleMark,
        'source' => $classResult ? $classResult['source'] : 'none',
        'source_label' => $classResult ? $classResult['source_label'] : 'Topik belum dikenali otomatis — silakan pilih Classification manual lalu klik lagi.',
        'confidence' => $classResult ? $classResult['confidence'] : 'none',
    ];
}
