<?php
/**
 * 4-Layer Auto Classification & Call Number Engine for SLiMS Bibliography:
 *  - Layer 1: Free ISBN Metadata + DDC lookup (Open Library + Library of Congress SRU)
 *  - Layer 2: 1,000+ Class Bilingual e-DDC Catalog (000..999 + Indonesian subdivisions)
 *             & Self-Learning Local Catalog Memory (mst_topic + biblio consensus)
 *  - Layer 3: Browser shortcuts (Perpusnas / iDDC) + clipboard DDC paste (handled in UI)
 *  - Layer 4: Optional BYOK Free AI (Gemini Flash / Groq) constrained to official e-DDC shortlist
 */

if (!defined('INDEX_AUTH') || INDEX_AUTH != 1) {
    die('can not access this file directly');
}

/**
 * Normalizes a candidate DDC string extracted from MARC/API/Database/Clipboard.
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
 * Loads the unified e-DDC catalog (1,000+ entries):
 *   1) ddc_full_1000.php (complete 3-digit DDC 000..999 base)
 *   2) ddc_catalog.php   (curated bilingual classes & Indonesian decimal subdivisions)
 *   3) ddc_dictionary.php (legacy/custom Indonesian phrases & synonyms)
 */
function slims_load_ddc_catalog(): array
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }

    $byCode = [];

    $mergeEntries = static function (array $entries, bool $overrideLabels = false) use (&$byCode): void {
        foreach ($entries as $row) {
            $ddc = trim((string)($row['ddc'] ?? ''));
            if ($ddc === '') continue;

            $labelId = trim((string)($row['label_id'] ?? ($row['label'] ?? '')));
            $labelEn = trim((string)($row['label_en'] ?? ''));
            $phrases = array_values(array_filter(array_map('strval', (array)($row['phrases'] ?? [])), fn($v) => trim($v) !== ''));
            $keywords = array_values(array_filter(array_map('strval', (array)($row['keywords'] ?? [])), fn($v) => trim($v) !== ''));

            if (!isset($byCode[$ddc])) {
                $byCode[$ddc] = [
                    'ddc' => $ddc,
                    'main' => (string)($row['main'] ?? (substr($ddc, 0, 1) . '00')),
                    'label_id' => $labelId !== '' ? $labelId : $ddc,
                    'label_en' => $labelEn,
                    'phrases' => $phrases,
                    'keywords' => $keywords,
                    'source' => 'eddc',
                ];
            } else {
                if ($overrideLabels && $labelId !== '') {
                    $byCode[$ddc]['label_id'] = $labelId;
                }
                if ($overrideLabels && $labelEn !== '') {
                    $byCode[$ddc]['label_en'] = $labelEn;
                }
                $byCode[$ddc]['phrases'] = array_values(array_unique(array_merge(
                    $byCode[$ddc]['phrases'],
                    $phrases
                )));
                $byCode[$ddc]['keywords'] = array_values(array_unique(array_merge(
                    $byCode[$ddc]['keywords'],
                    $keywords
                )));
            }
        }
    };

    $fullPath = __DIR__ . '/ddc_full_1000.php';
    if (file_exists($fullPath)) {
        $full = require $fullPath;
        if (is_array($full)) {
            $mergeEntries($full, false);
        }
    }

    $catalogPath = __DIR__ . '/ddc_catalog.php';
    if (file_exists($catalogPath)) {
        $cat = require $catalogPath;
        if (is_array($cat)) {
            $mergeEntries($cat, true);
        }
    }

    $dictPath = __DIR__ . '/ddc_dictionary.php';
    if (file_exists($dictPath)) {
        $dict = require $dictPath;
        if (is_array($dict)) {
            $mergeEntries($dict, false);
        }
    }

    $cache = array_values($byCode);
    return $cache;
}

/**
 * Returns a lookup map keyed by DDC code (for fast anti-hallucination validation).
 */
function slims_get_ddc_catalog_map(): array
{
    static $map = null;
    if ($map !== null) {
        return $map;
    }
    $map = [];
    foreach (slims_load_ddc_catalog() as $entry) {
        $map[$entry['ddc']] = $entry;
    }
    return $map;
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
        $sorParts = preg_split('/\s*[;\/&]\s*|\s+\bdan\b\s+/iu', trim($sor));
        $chosenName = trim((string)($sorParts[0] ?? ''));
    }

    $candidateWord = '';
    if ($chosenName !== '') {
        $cleaned = preg_replace(
            '/\s*,\s*(?:S\.?[A-Za-z\.]{1,10}|M\.?[A-Za-z\.]{1,10}|Ph\.?D\.?|Dr\.?|Prof\.?|Ir\.?|MBA|SE|SH|ST|MM|MA|MS|Drs\.?|Dra\.?)\b.*/iu',
            '',
            $chosenName
        );
        $cleaned = trim((string)$cleaned);

        if ($authorityType === 'p' && strpos($cleaned, ',') !== false) {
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
 * Performs an HTTP GET or POST safely via PHP cURL (or stream fallback).
 */
function slims_default_http_request(string $url, array $options = []): ?string
{
    $method = strtoupper((string)($options['method'] ?? 'GET'));
    $timeoutSec = max(1, (int)($options['timeout'] ?? 4));
    $headers = is_array($options['headers'] ?? null) ? $options['headers'] : [];
    $body = $options['body'] ?? null;

    $hasAccept = false;
    foreach ($headers as $h) {
        if (stripos($h, 'Accept:') === 0) {
            $hasAccept = true;
            break;
        }
    }
    if (!$hasAccept) {
        $headers[] = 'Accept: application/json, application/xml, text/xml;q=0.9, */*;q=0.8';
    }

    if (!function_exists('curl_init')) {
        $httpOpts = [
            'method' => $method,
            'timeout' => $timeoutSec,
            'ignore_errors' => true,
            'header' => implode("\r\n", $headers),
        ];
        if ($body !== null) {
            $httpOpts['content'] = (string)$body;
        }
        $ctx = stream_context_create([
            'http' => $httpOpts,
            'ssl' => ['verify_peer' => true, 'verify_peer_name' => true],
        ]);
        $res = @file_get_contents($url, false, $ctx);
        return ($res === false || $res === '') ? null : $res;
    }

    $ch = curl_init($url);
    if ($ch === false) return null;

    $curlOpts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS => 3,
        CURLOPT_CONNECTTIMEOUT => min(3, $timeoutSec),
        CURLOPT_TIMEOUT => $timeoutSec,
        CURLOPT_USERAGENT => 'SLiMS-Desktop-AutoClassify/2.0',
        CURLOPT_HTTPHEADER => $headers,
    ];

    if ($method === 'POST') {
        $curlOpts[CURLOPT_POST] = true;
        $curlOpts[CURLOPT_POSTFIELDS] = (string)($body ?? '');
    }

    curl_setopt_array($ch, $curlOpts);
    $respBody = curl_exec($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if (!is_string($respBody) || $respBody === '' || $httpCode < 200 || $httpCode >= 400) {
        return null;
    }
    return $respBody;
}

/**
 * Fetches URL text safely via PHP cURL GET with short timeout.
 */
function slims_default_http_get(string $url, int $timeoutSec = 3): ?string
{
    return slims_default_http_request($url, ['method' => 'GET', 'timeout' => $timeoutSec]);
}

/**
 * Extracts a 4-digit publication year from free-form date strings (e.g. "[2021]", "c2019", "May 2024").
 */
function slims_extract_year(string $raw): string
{
    if (preg_match('/\b(1[5-9]\d{2}|20\d{2})\b/', $raw, $m)) {
        return $m[1];
    }
    return '';
}

/**
 * Parses Library of Congress SRU MARCXML into normalized bibliographic metadata.
 */
function slims_parse_loc_marcxml(string $xmlRaw): ?array
{
    if (stripos($xmlRaw, '<') === false) {
        return null;
    }

    $prevErr = libxml_use_internal_errors(true);
    $xml = @simplexml_load_string($xmlRaw);
    libxml_clear_errors();
    libxml_use_internal_errors($prevErr);

    if (!($xml instanceof SimpleXMLElement)) {
        return null;
    }

    $records = $xml->xpath('//*[local-name()="record"]');
    if (!is_array($records) || empty($records)) {
        return null;
    }

    $rec = $records[0];
    $getSubfields = static function (SimpleXMLElement $node, string $tag, string $code): array {
        $nodes = $node->xpath('.//*[local-name()="datafield" and @tag="' . $tag . '"]/*[local-name()="subfield" and @code="' . $code . '"]');
        if (!is_array($nodes)) return [];
        $vals = [];
        foreach ($nodes as $n) {
            $v = trim((string)$n);
            if ($v !== '') $vals[] = $v;
        }
        return $vals;
    };

    $ddc = '';
    foreach (['082', '084'] as $tag) {
        foreach ($getSubfields($rec, $tag, 'a') as $cand) {
            $norm = slims_normalize_ddc($cand);
            if ($norm !== '') {
                $ddc = $norm;
                break 2;
            }
        }
    }

    $titleA = trim((string)($getSubfields($rec, '245', 'a')[0] ?? ''), " \t\n\r/:;,.");
    $titleB = trim((string)($getSubfields($rec, '245', 'b')[0] ?? ''), " \t\n\r/:;,.");
    $title = $titleA;
    if ($titleB !== '') {
        $title = ($title !== '' ? ($title . ' : ') : '') . $titleB;
    }
    $sor = trim((string)($getSubfields($rec, '245', 'c')[0] ?? ''), " \t\n\r.");

    $authors = [];
    $seenAuthors = [];
    foreach ([['100', 'p'], ['110', 'o'], ['700', 'p'], ['710', 'o']] as [$tag, $type]) {
        foreach ($getSubfields($rec, $tag, 'a') as $aRaw) {
            $name = trim($aRaw, " \t\n\r,.");
            if ($name === '' || isset($seenAuthors[strtolower($name)])) continue;
            $seenAuthors[strtolower($name)] = true;
            $authors[] = ['name' => $name, 'type' => $type];
            if (count($authors) >= 5) break 2;
        }
    }

    $pubPlace = trim((string)($getSubfields($rec, '264', 'a')[0] ?? ($getSubfields($rec, '260', 'a')[0] ?? '')), " \t\n\r:;,[]");
    $publisher = trim((string)($getSubfields($rec, '264', 'b')[0] ?? ($getSubfields($rec, '260', 'b')[0] ?? '')), " \t\n\r,.;");
    $yearRaw = (string)($getSubfields($rec, '264', 'c')[0] ?? ($getSubfields($rec, '260', 'c')[0] ?? ''));
    $pubYear = slims_extract_year($yearRaw);

    $colA = trim((string)($getSubfields($rec, '300', 'a')[0] ?? ''), " \t\n\r:;,");
    $colC = trim((string)($getSubfields($rec, '300', 'c')[0] ?? ''), " \t\n\r.");
    $collation = trim($colA . ($colC !== '' ? (' ; ' . $colC) : ''));

    $notes = trim((string)($getSubfields($rec, '520', 'a')[0] ?? ''));

    $subjects = [];
    $seenSubj = [];
    foreach (['650', '651'] as $tag) {
        foreach ($getSubfields($rec, $tag, 'a') as $sRaw) {
            $s = trim($sRaw, " \t\n\r.");
            if ($s === '' || isset($seenSubj[strtolower($s)])) continue;
            $seenSubj[strtolower($s)] = true;
            $subjects[] = $s;
            if (count($subjects) >= 8) break 2;
        }
    }

    if ($title === '' && $ddc === '' && empty($subjects) && empty($authors)) {
        return null;
    }

    return [
        'ddc' => $ddc,
        'title' => $title,
        'sor' => $sor,
        'authors' => $authors,
        'publisher' => $publisher,
        'publish_place' => $pubPlace,
        'publish_year' => $pubYear,
        'collation' => $collation,
        'subjects' => $subjects,
        'notes' => $notes,
        'cover_url' => '',
    ];
}

/**
 * Layer 1: Fetches full free bibliographic metadata + DDC by ISBN from:
 *   1. Open Library Books API (jscmd=data + jscmd=details)
 *   2. Library of Congress SRU (lx2.loc.gov, MARCXML)
 * Never scrapes Cloudflare-protected sites such as opac.perpusnas.go.id.
 */
function slims_fetch_isbn_metadata(string $isbnRaw, ?callable $httpFetcher = null): ?array
{
    $isbn = strtoupper((string)preg_replace('/[^0-9Xx]/', '', $isbnRaw));
    $len = strlen($isbn);
    if ($len !== 10 && $len !== 13) {
        return null;
    }

    $fetch = $httpFetcher ?: 'slims_default_http_get';
    $sourcesUsed = [];
    $meta = [
        'found' => false,
        'isbn' => $isbn,
        'ddc' => '',
        'ddc_source' => '',
        'ddc_source_label' => '',
        'title' => '',
        'sor' => '',
        'authors' => [],
        'publisher' => '',
        'publish_place' => '',
        'publish_year' => '',
        'collation' => '',
        'subjects' => [],
        'notes' => '',
        'cover_url' => '',
        'sources_used' => [],
    ];

    $seenSubjects = [];
    $pushSubject = static function (string $s) use (&$meta, &$seenSubjects): void {
        $clean = trim(strip_tags($s), " \t\n\r.,;");
        if ($clean === '' || strlen($clean) > 100) return;
        $k = strtolower($clean);
        if (isset($seenSubjects[$k])) return;
        $seenSubjects[$k] = true;
        if (count($meta['subjects']) < 8) {
            $meta['subjects'][] = $clean;
        }
    };

    $seenAuthors = [];
    $pushAuthor = static function (string $name, string $type = 'p') use (&$meta, &$seenAuthors): void {
        $clean = trim(strip_tags($name), " \t\n\r,.");
        if ($clean === '') return;
        $k = strtolower($clean);
        if (isset($seenAuthors[$k])) return;
        $seenAuthors[$k] = true;
        if (count($meta['authors']) < 5) {
            $meta['authors'][] = ['name' => $clean, 'type' => $type === 'o' ? 'o' : 'p'];
        }
    };

    // 1a. Open Library (jscmd=data — rich metadata, authors, publishers, subjects, cover)
    $olDataUrl = 'https://openlibrary.org/api/books?bibkeys=ISBN:' . rawurlencode($isbn) . '&jscmd=data&format=json';
    $olDataRaw = @$fetch($olDataUrl, 4);
    if (is_string($olDataRaw) && $olDataRaw !== '') {
        $olJson = json_decode($olDataRaw, true);
        if (is_array($olJson) && !empty($olJson)) {
            $entry = $olJson['ISBN:' . $isbn] ?? reset($olJson);
            if (is_array($entry) && !empty($entry)) {
                $meta['found'] = true;
                $sourcesUsed['Open Library'] = true;

                $t = trim((string)($entry['title'] ?? ''));
                $sub = trim((string)($entry['subtitle'] ?? ''));
                if ($sub !== '' && $t !== '' && stripos($t, $sub) === false) {
                    $t .= ' : ' . $sub;
                }
                if ($t !== '' && $meta['title'] === '') {
                    $meta['title'] = $t;
                }
                if (!empty($entry['by_statement']) && $meta['sor'] === '') {
                    $meta['sor'] = trim((string)$entry['by_statement'], " \t\n\r.");
                }
                foreach ((array)($entry['authors'] ?? []) as $a) {
                    if (is_array($a) && !empty($a['name'])) {
                        $pushAuthor((string)$a['name'], 'p');
                    } elseif (is_string($a)) {
                        $pushAuthor($a, 'p');
                    }
                }
                if (!empty($entry['publishers'][0]['name']) && $meta['publisher'] === '') {
                    $meta['publisher'] = trim((string)$entry['publishers'][0]['name']);
                }
                if (!empty($entry['publish_places'][0]['name']) && $meta['publish_place'] === '') {
                    $meta['publish_place'] = trim((string)$entry['publish_places'][0]['name']);
                }
                if (!empty($entry['publish_date']) && $meta['publish_year'] === '') {
                    $meta['publish_year'] = slims_extract_year((string)$entry['publish_date']);
                }
                if (!empty($entry['number_of_pages']) && $meta['collation'] === '') {
                    $meta['collation'] = (int)$entry['number_of_pages'] . ' hlm.';
                }
                foreach ((array)($entry['subjects'] ?? []) as $s) {
                    $sName = is_array($s) ? (string)($s['name'] ?? '') : (string)$s;
                    $pushSubject($sName);
                }
                if (!empty($entry['notes']) && $meta['notes'] === '') {
                    $meta['notes'] = is_array($entry['notes'])
                        ? trim((string)($entry['notes']['value'] ?? ''))
                        : trim((string)$entry['notes']);
                } elseif (!empty($entry['excerpts'][0]['text']) && $meta['notes'] === '') {
                    $meta['notes'] = trim((string)$entry['excerpts'][0]['text']);
                }
                if (!empty($entry['cover']['large'])) {
                    $meta['cover_url'] = (string)$entry['cover']['large'];
                } elseif (!empty($entry['cover']['medium'])) {
                    $meta['cover_url'] = (string)$entry['cover']['medium'];
                }

                if (!empty($entry['classifications']['dewey_decimal_class'])) {
                    foreach ((array)$entry['classifications']['dewey_decimal_class'] as $cand) {
                        $norm = slims_normalize_ddc((string)$cand);
                        if ($norm !== '') {
                            $meta['ddc'] = $norm;
                            $meta['ddc_source'] = 'online_isbn_openlibrary';
                            $meta['ddc_source_label'] = 'ISBN Online (Open Library)';
                            break;
                        }
                    }
                }
            }
        }
    }

    // 1b. Open Library (jscmd=details — often carries dewey_decimal_class, pagination, description)
    if ($meta['ddc'] === '' || $meta['title'] === '' || empty($meta['subjects'])) {
        $olDetUrl = 'https://openlibrary.org/api/books?bibkeys=ISBN:' . rawurlencode($isbn) . '&jscmd=details&format=json';
        $olDetRaw = @$fetch($olDetUrl, 4);
        if (is_string($olDetRaw) && $olDetRaw !== '') {
            $olJson = json_decode($olDetRaw, true);
            if (is_array($olJson) && !empty($olJson)) {
                $entry = $olJson['ISBN:' . $isbn] ?? reset($olJson);
                $details = is_array($entry) ? ($entry['details'] ?? []) : [];
                if (is_array($details) && !empty($details)) {
                    $meta['found'] = true;
                    $sourcesUsed['Open Library'] = true;

                    if ($meta['ddc'] === '') {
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
                                $meta['ddc'] = $norm;
                                $meta['ddc_source'] = 'online_isbn_openlibrary';
                                $meta['ddc_source_label'] = 'ISBN Online (Open Library)';
                                break;
                            }
                        }
                    }

                    if ($meta['title'] === '' && !empty($details['title'])) {
                        $meta['title'] = trim((string)$details['title']);
                    }
                    if ($meta['sor'] === '' && !empty($details['by_statement'])) {
                        $meta['sor'] = trim((string)$details['by_statement'], " \t\n\r.");
                    }
                    if (empty($meta['authors']) && !empty($details['authors'])) {
                        foreach ((array)$details['authors'] as $a) {
                            if (is_array($a) && !empty($a['name'])) $pushAuthor((string)$a['name'], 'p');
                        }
                    }
                    if ($meta['publisher'] === '' && !empty($details['publishers'][0])) {
                        $meta['publisher'] = trim((string)$details['publishers'][0]);
                    }
                    if ($meta['publish_place'] === '' && !empty($details['publish_places'][0])) {
                        $meta['publish_place'] = trim((string)$details['publish_places'][0]);
                    }
                    if ($meta['publish_year'] === '' && !empty($details['publish_date'])) {
                        $meta['publish_year'] = slims_extract_year((string)$details['publish_date']);
                    }
                    if ($meta['collation'] === '' && !empty($details['pagination'])) {
                        $meta['collation'] = trim((string)$details['pagination']);
                    } elseif ($meta['collation'] === '' && !empty($details['number_of_pages'])) {
                        $meta['collation'] = (int)$details['number_of_pages'] . ' hlm.';
                    }
                    foreach ((array)($details['subjects'] ?? []) as $s) {
                        $pushSubject((string)$s);
                    }
                    if ($meta['notes'] === '' && !empty($details['description'])) {
                        $meta['notes'] = is_array($details['description'])
                            ? trim((string)($details['description']['value'] ?? ''))
                            : trim((string)$details['description']);
                    }
                }
            }
        }
    }

    // 2. Library of Congress SRU (free MARCXML, no API key, no Cloudflare)
    $needLoc = !$meta['found'] || $meta['ddc'] === '' || $meta['title'] === '' || empty($meta['subjects']);
    if ($needLoc) {
        $locQuery = 'version=1.1&operation=searchRetrieve&query=' . rawurlencode('bath.isbn="' . $isbn . '"') . '&maximumRecords=2&recordSchema=marcxml';
        $locUrls = [
            'https://lx2.loc.gov/sru/lcdb?' . $locQuery,
            'http://lx2.loc.gov:210/lcdb?' . $locQuery,
        ];
        $locParsed = null;
        foreach ($locUrls as $locUrl) {
            $locRaw = @$fetch($locUrl, 4);
            if (is_string($locRaw) && $locRaw !== '') {
                $parsed = slims_parse_loc_marcxml($locRaw);
                if ($parsed !== null) {
                    $locParsed = $parsed;
                    break;
                }
            }
        }

        if ($locParsed !== null) {
            $meta['found'] = true;
            $sourcesUsed['Library of Congress'] = true;

            if ($meta['ddc'] === '' && $locParsed['ddc'] !== '') {
                $meta['ddc'] = $locParsed['ddc'];
                $meta['ddc_source'] = 'online_isbn_loc';
                $meta['ddc_source_label'] = 'ISBN Online (Library of Congress SRU)';
            }
            if ($meta['title'] === '' && $locParsed['title'] !== '') {
                $meta['title'] = $locParsed['title'];
            }
            if ($meta['sor'] === '' && $locParsed['sor'] !== '') {
                $meta['sor'] = $locParsed['sor'];
            }
            if (empty($meta['authors']) && !empty($locParsed['authors'])) {
                foreach ($locParsed['authors'] as $a) {
                    $pushAuthor($a['name'], $a['type']);
                }
            }
            if ($meta['publisher'] === '' && $locParsed['publisher'] !== '') {
                $meta['publisher'] = $locParsed['publisher'];
            }
            if ($meta['publish_place'] === '' && $locParsed['publish_place'] !== '') {
                $meta['publish_place'] = $locParsed['publish_place'];
            }
            if ($meta['publish_year'] === '' && $locParsed['publish_year'] !== '') {
                $meta['publish_year'] = $locParsed['publish_year'];
            }
            if ($meta['collation'] === '' && $locParsed['collation'] !== '') {
                $meta['collation'] = $locParsed['collation'];
            }
            if ($meta['notes'] === '' && $locParsed['notes'] !== '') {
                $meta['notes'] = $locParsed['notes'];
            }
            foreach ($locParsed['subjects'] as $s) {
                $pushSubject($s);
            }
        }
    }

    if (!$meta['found']) {
        return null;
    }

    $meta['sources_used'] = array_keys($sourcesUsed);
    return $meta;
}

/**
 * Converts a fetched ISBN metadata object into a DDC classification result (082 or mapped subjects).
 */
function slims_map_isbn_meta_to_ddc(array $meta, ?array $catalog = null): ?array
{
    if (!empty($meta['ddc'])) {
        return [
            'ddc' => (string)$meta['ddc'],
            'label' => (string)($meta['ddc_source_label'] ?: 'ISBN Online'),
            'source' => (string)($meta['ddc_source'] ?: 'online_isbn_openlibrary'),
            'source_label' => (string)($meta['ddc_source_label'] ?: 'ISBN Online'),
            'confidence' => 'high',
            'isbn_meta' => $meta,
        ];
    }

    $subjects = (array)($meta['subjects'] ?? []);
    $title = (string)($meta['title'] ?? '');
    $notes = (string)($meta['notes'] ?? '');
    if (!empty($subjects) || $title !== '') {
        $ranked = slims_rank_ddc_candidates($title, $subjects, $notes, 3, $catalog);
        if (!empty($ranked) && $ranked[0]['score'] >= 14) {
            $top = $ranked[0];
            $srcText = !empty($meta['sources_used']) ? implode(' + ', $meta['sources_used']) : 'ISBN';
            return [
                'ddc' => (string)$top['ddc'],
                'label' => (string)$top['label'],
                'source' => 'online_isbn_subjects',
                'source_label' => 'Subjek ' . $srcText . ' → e-DDC (' . $top['label'] . ')',
                'confidence' => $top['score'] >= 35 ? 'high' : 'medium',
                'isbn_meta' => $meta,
            ];
        }
    }

    return null;
}

/**
 * Queries Open Library & Library of Congress SRU for a book's DDC (or subject-mapped e-DDC) by ISBN.
 */
function slims_lookup_online_ddc_by_isbn(string $isbnRaw, ?callable $httpFetcher = null): ?array
{
    $meta = slims_fetch_isbn_metadata($isbnRaw, $httpFetcher);
    if ($meta === null) {
        return null;
    }
    return slims_map_isbn_meta_to_ddc($meta);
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
 * Layer 2b: Self-learning hook called after biblio Save/Update.
 * Populates mst_topic.classification ONLY for linked subjects that are currently empty,
 * preserving any librarian-curated classifications.
 */
function slims_learn_topic_classifications($dbs, int $biblioId, string $classification): int
{
    if (!$dbs || $biblioId <= 0) {
        return 0;
    }
    $cleanClass = trim(str_ireplace('NEW:', '', $classification));
    if ($cleanClass === '' || strcasecmp($cleanClass, 'NONE') === 0) {
        return 0;
    }
    $norm = slims_normalize_ddc($cleanClass);
    $valueToStore = $norm !== '' ? $norm : $cleanClass;

    $sql = "UPDATE mst_topic AS t
            INNER JOIN biblio_topic AS bt ON bt.topic_id = t.topic_id
            SET t.classification = ?, t.last_update = CURDATE()
            WHERE bt.biblio_id = ? AND TRIM(COALESCE(t.classification, '')) = ''";

    if ($stmt = @$dbs->prepare($sql)) {
        $stmt->bind_param('si', $valueToStore, $biblioId);
        $ok = $stmt->execute();
        $affected = $ok ? (int)$stmt->affected_rows : 0;
        $stmt->close();
        return $affected;
    }

    return 0;
}

/**
 * Layer 2b: Queries THIS library's own verified catalog memory:
 *  1) mst_topic.classification matching selected/typed subjects
 *  2) Consensus from biblio + biblio_topic history for the same subjects
 *  3) Multi-token title consensus from existing classified biblio records
 */
function slims_lookup_catalog_memory($dbs, string $title, array $topics = [], int $excludeBiblioId = 0): array
{
    if (!$dbs) {
        return [];
    }

    $cleanTopics = array_values(array_filter(array_map('trim', $topics), fn($t) => $t !== ''));
    $results = [];
    $seenDdc = [];
    $push = static function (array $item) use (&$results, &$seenDdc): void {
        $ddc = (string)($item['ddc'] ?? '');
        if ($ddc === '' || isset($seenDdc[$ddc])) return;
        $seenDdc[$ddc] = true;
        $results[] = $item;
    };

    // 1. Exact subject classification stored in mst_topic
    if (!empty($cleanTopics)) {
        $placeholders = implode(',', array_fill(0, count($cleanTopics), '?'));
        $sql = "SELECT topic, classification FROM mst_topic
                WHERE topic IN ($placeholders) AND TRIM(COALESCE(classification, '')) <> ''
                ORDER BY last_update DESC LIMIT 5";
        if ($stmt = @$dbs->prepare($sql)) {
            $types = str_repeat('s', count($cleanTopics));
            $stmt->bind_param($types, ...$cleanTopics);
            if ($stmt->execute()) {
                $res = $stmt->get_result();
                while ($row = $res->fetch_assoc()) {
                    $norm = slims_normalize_ddc((string)$row['classification']);
                    if ($norm !== '') {
                        $push([
                            'ddc' => $norm,
                            'label' => $row['topic'],
                            'source' => 'offline_master_topic',
                            'source_label' => 'Memori Subjek Perpustakaan (' . $row['topic'] . ')',
                            'confidence' => 'high',
                        ]);
                    }
                }
            }
            $stmt->close();
        }

        // 2. Consensus from previously saved biblio records sharing the same subject(s)
        $excludeSql = $excludeBiblioId > 0 ? ' AND b.biblio_id <> ' . (int)$excludeBiblioId : '';
        $sqlHist = "SELECT b.classification, COUNT(DISTINCT b.biblio_id) AS cnt, MAX(t.topic) AS sample_topic, MAX(b.title) AS sample_title
                    FROM biblio AS b
                    INNER JOIN biblio_topic AS bt ON bt.biblio_id = b.biblio_id
                    INNER JOIN mst_topic AS t ON t.topic_id = bt.topic_id
                    WHERE t.topic IN ($placeholders)
                      AND TRIM(COALESCE(b.classification, '')) <> ''{$excludeSql}
                    GROUP BY b.classification
                    ORDER BY cnt DESC, MAX(b.last_update) DESC
                    LIMIT 3";
        if ($stmt = @$dbs->prepare($sqlHist)) {
            $types = str_repeat('s', count($cleanTopics));
            $stmt->bind_param($types, ...$cleanTopics);
            if ($stmt->execute()) {
                $res = $stmt->get_result();
                while ($row = $res->fetch_assoc()) {
                    $norm = slims_normalize_ddc((string)$row['classification']);
                    if ($norm !== '') {
                        $cnt = (int)$row['cnt'];
                        $push([
                            'ddc' => $norm,
                            'label' => $row['sample_topic'] . ($cnt > 1 ? " ({$cnt} buku)" : ''),
                            'source' => 'offline_catalog_memory',
                            'source_label' => "Memori Katalog Anda ({$cnt} buku bertopik " . $row['sample_topic'] . ')',
                            'confidence' => 'high',
                        ]);
                    }
                }
            }
            $stmt->close();
        }
    }

    // 3. Multi-token title consensus from local classified biblio rows
    $titleHay = slims_normalize_search_text($title);
    $stopwords = [
        'dan', 'atau', 'yang', 'untuk', 'dengan', 'dari', 'pada', 'dalam', 'sebagai', 'tentang',
        'pengantar', 'dasar', 'dasar2', 'teori', 'praktik', 'modul', 'buku', 'panduan', 'ilmu',
        'studi', 'kajian', 'analisis', 'pendekatan', 'pengenalan', 'serta', 'secara', 'modern',
        'the', 'and', 'for', 'with', 'from', 'into', 'guide', 'introduction', 'principles'
    ];
    $titleTokens = array_values(array_unique(array_filter(
        explode(' ', trim($titleHay)),
        fn($w) => strlen($w) >= 4 && !in_array($w, $stopwords, true)
    )));

    if (!empty($titleTokens)) {
        $checkTokens = array_slice($titleTokens, 0, 5);
        $likeClauses = [];
        $params = [];
        $types = '';
        foreach ($checkTokens as $tok) {
            $likeClauses[] = 'LOWER(title) LIKE ?';
            $params[] = '%' . $tok . '%';
            $types .= 's';
        }
        $excludeSql = $excludeBiblioId > 0 ? ' AND biblio_id <> ' . (int)$excludeBiblioId : '';
        $sql = "SELECT title, classification FROM biblio
                WHERE TRIM(COALESCE(classification, '')) <> ''{$excludeSql}
                  AND (" . implode(' OR ', $likeClauses) . ')
                LIMIT 40';
        if ($stmt = @$dbs->prepare($sql)) {
            $stmt->bind_param($types, ...$params);
            if ($stmt->execute()) {
                $res = $stmt->get_result();
                $neededOverlap = count($checkTokens) >= 2 ? 2 : 1;
                $ddcStats = [];
                while ($row = $res->fetch_assoc()) {
                    $normDdc = slims_normalize_ddc((string)$row['classification']);
                    if ($normDdc === '') continue;
                    $rowHay = slims_normalize_search_text((string)$row['title']);
                    $hits = 0;
                    foreach ($checkTokens as $tok) {
                        if (strpos($rowHay, ' ' . $tok . ' ') !== false) $hits++;
                    }
                    if ($hits >= $neededOverlap) {
                        if (!isset($ddcStats[$normDdc])) {
                            $ddcStats[$normDdc] = ['ddc' => $normDdc, 'hits' => $hits, 'freq' => 1, 'title' => $row['title']];
                        } else {
                            $ddcStats[$normDdc]['freq']++;
                            if ($hits > $ddcStats[$normDdc]['hits']) {
                                $ddcStats[$normDdc]['hits'] = $hits;
                                $ddcStats[$normDdc]['title'] = $row['title'];
                            }
                        }
                    }
                }
                if (!empty($ddcStats)) {
                    usort($ddcStats, static function ($a, $b) {
                        if ($a['hits'] !== $b['hits']) return $b['hits'] <=> $a['hits'];
                        return $b['freq'] <=> $a['freq'];
                    });
                    $best = $ddcStats[0];
                    // Require strong evidence for single-token titles so unrelated titles aren't hijacked
                    if (count($checkTokens) >= 2 || $best['freq'] >= 2) {
                        $push([
                            'ddc' => $best['ddc'],
                            'label' => $best['title'],
                            'source' => 'offline_catalog_memory',
                            'source_label' => 'Memori Katalog Anda (' . $best['title'] . ')',
                            'confidence' => ($best['hits'] >= 2 && $best['freq'] >= 2) ? 'high' : 'medium',
                        ]);
                    }
                }
            }
            $stmt->close();
        }
    }

    return $results;
}

/**
 * Classifies a bibliographic entry offline (Local Memory + 1,000+ Class e-DDC Catalog).
 */
function slims_classify_offline($dbs, string $title, array $topics = [], string $notes = '', ?array $catalog = null, int $excludeBiblioId = 0): ?array
{
    $cleanTopics = array_values(array_filter(array_map('trim', $topics), fn($t) => $t !== ''));
    $suggestions = [];
    $seenDdc = [];

    $pushSuggestion = static function (array $item) use (&$suggestions, &$seenDdc): void {
        $ddc = (string)($item['ddc'] ?? '');
        if ($ddc === '' || isset($seenDdc[$ddc])) return;
        $seenDdc[$ddc] = true;
        $suggestions[] = $item;
    };

    // 1. Self-Learning Local Catalog Memory (mst_topic + biblio consensus)
    $memoryHits = slims_lookup_catalog_memory($dbs, $title, $cleanTopics, $excludeBiblioId);
    foreach ($memoryHits as $mem) {
        if ($mem['confidence'] === 'high') {
            $pushSuggestion($mem);
        }
    }

    // 2. Rank unified 1,000+ class bilingual e-DDC catalog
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

    // 3. Medium-confidence local title memory hits
    foreach ($memoryHits as $mem) {
        if ($mem['confidence'] !== 'high') {
            $pushSuggestion($mem);
        }
    }

    // 4. Lower-score e-DDC candidates if still empty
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
 * Reads optional BYOK Free AI settings from $sysconf or database setting table.
 */
function slims_get_byok_ai_config($dbs = null): array
{
    $cfg = [
        'provider' => 'disabled',
        'api_key' => '',
        'model' => '',
    ];

    $sys = $GLOBALS['sysconf'] ?? [];
    if (isset($sys['auto_classify_ai_provider'])) {
        $cfg['provider'] = strtolower(trim((string)$sys['auto_classify_ai_provider']));
    }
    if (isset($sys['auto_classify_ai_api_key'])) {
        $cfg['api_key'] = trim((string)$sys['auto_classify_ai_api_key']);
    }
    if (isset($sys['auto_classify_ai_model'])) {
        $cfg['model'] = trim((string)$sys['auto_classify_ai_model']);
    }

    // Fallback DB read when invoked outside full utility::loadSettings() bootstrap
    if ($dbs && ($cfg['provider'] === 'disabled' || $cfg['api_key'] === '')) {
        if ($res = @$dbs->query("SELECT setting_name, setting_value FROM setting WHERE setting_name IN ('auto_classify_ai_provider','auto_classify_ai_api_key','auto_classify_ai_model')")) {
            while ($row = $res->fetch_assoc()) {
                $val = @unserialize((string)$row['setting_value']);
                if ($val === false && $row['setting_value'] !== 'b:0;') {
                    $val = (string)$row['setting_value'];
                }
                if ($row['setting_name'] === 'auto_classify_ai_provider') {
                    $cfg['provider'] = strtolower(trim((string)$val));
                } elseif ($row['setting_name'] === 'auto_classify_ai_api_key') {
                    $cfg['api_key'] = trim((string)$val);
                } elseif ($row['setting_name'] === 'auto_classify_ai_model') {
                    $cfg['model'] = trim((string)$val);
                }
            }
            $res->free();
        }
    }

    if (!in_array($cfg['provider'], ['gemini', 'groq'], true)) {
        $cfg['provider'] = 'disabled';
    }
    if ($cfg['model'] === '') {
        $cfg['model'] = $cfg['provider'] === 'gemini' ? 'gemini-2.5-flash' : 'llama-3.3-70b-versatile';
    }

    return $cfg;
}

/**
 * Returns true if the library configured an optional free AI API key (Gemini/Groq).
 */
function slims_is_byok_ai_configured($dbs = null, ?array $overrideConfig = null): bool
{
    $cfg = $overrideConfig ?: slims_get_byok_ai_config($dbs);
    return in_array($cfg['provider'] ?? 'disabled', ['gemini', 'groq'], true)
        && trim((string)($cfg['api_key'] ?? '')) !== '';
}

/**
 * Layer 4: Calls optional BYOK Free AI (Gemini Flash or Groq) constrained strictly
 * to valid DDC codes present in the local 1,000+ class catalog to eliminate hallucinations.
 */
function slims_classify_with_byok_ai(array $bookMeta, array $shortlistCandidates, array $aiConfig = [], ?callable $httpRequester = null): ?array
{
    $provider = strtolower(trim((string)($aiConfig['provider'] ?? 'disabled')));
    $apiKey = trim((string)($aiConfig['api_key'] ?? ''));
    if (!in_array($provider, ['gemini', 'groq'], true) || $apiKey === '') {
        return null;
    }

    $model = trim((string)($aiConfig['model'] ?? ''));
    if ($model === '') {
        $model = $provider === 'gemini' ? 'gemini-2.5-flash' : 'llama-3.3-70b-versatile';
    }

    $title = trim((string)($bookMeta['title'] ?? ''));
    if ($title === '') {
        return null;
    }
    $topics = implode(', ', array_filter(array_map('trim', (array)($bookMeta['topics'] ?? []))));
    $notes = substr(trim(strip_tags((string)($bookMeta['notes'] ?? ''))), 0, 500);

    $shortlistLines = [];
    foreach (array_slice($shortlistCandidates, 0, 25) as $c) {
        $shortlistLines[] = ($c['ddc'] ?? '') . ' - ' . ($c['label'] ?? ($c['label_id'] ?? ''));
    }
    $shortlistText = !empty($shortlistLines)
        ? implode("\n", $shortlistLines)
        : "000 Komputer & Informasi\n100 Filsafat & Psikologi\n200 Agama\n300 Ilmu Sosial\n400 Bahasa\n500 Sains & Matematika\n600 Teknologi & Terapan\n700 Seni & Olahraga\n800 Sastra\n900 Sejarah & Geografi";

    $prompt = "Classify this library book into the single most accurate Dewey Decimal Classification (DDC) code.\n"
        . "Title: {$title}\n"
        . ($topics !== '' ? "Subjects: {$topics}\n" : '')
        . ($notes !== '' ? "Abstract/Notes: {$notes}\n" : '')
        . "\nPrefer an exact code from this official e-DDC shortlist if suitable, otherwise choose a valid standard 3-digit DDC code (000-999):\n"
        . $shortlistText
        . "\n\nRespond ONLY with compact valid JSON: {\"ddc\":\"XXX\",\"label\":\"Short Indonesian label\"}";

    $requester = $httpRequester ?: 'slims_default_http_request';
    $rawResp = null;

    if ($provider === 'gemini') {
        $url = 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode($model) . ':generateContent?key=' . rawurlencode($apiKey);
        $body = json_encode([
            'contents' => [['parts' => [['text' => $prompt]]]],
            'generationConfig' => [
                'temperature' => 0.1,
                'maxOutputTokens' => 180,
                'responseMimeType' => 'application/json',
            ],
        ]);
        $rawResp = @$requester($url, [
            'method' => 'POST',
            'timeout' => 8,
            'headers' => ['Content-Type: application/json'],
            'body' => $body,
        ]);
    } else {
        $url = 'https://api.groq.com/openai/v1/chat/completions';
        $body = json_encode([
            'model' => $model,
            'temperature' => 0.1,
            'max_tokens' => 180,
            'response_format' => ['type' => 'json_object'],
            'messages' => [
                ['role' => 'system', 'content' => 'You are an expert Dewey Decimal Classification librarian. Respond with valid JSON only.'],
                ['role' => 'user', 'content' => $prompt],
            ],
        ]);
        $rawResp = @$requester($url, [
            'method' => 'POST',
            'timeout' => 8,
            'headers' => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $apiKey,
            ],
            'body' => $body,
        ]);
    }

    if (!is_string($rawResp) || $rawResp === '') {
        return null;
    }

    $envelope = json_decode($rawResp, true);
    if (!is_array($envelope)) {
        return null;
    }

    $textOut = '';
    if ($provider === 'gemini') {
        $textOut = (string)($envelope['candidates'][0]['content']['parts'][0]['text'] ?? '');
    } else {
        $textOut = (string)($envelope['choices'][0]['message']['content'] ?? '');
    }
    $textOut = trim((string)preg_replace('/^```(?:json)?\s*|\s*```$/is', '', trim($textOut)));
    $parsed = json_decode($textOut, true);
    if (!is_array($parsed)) {
        if (preg_match('/\{[^}]+\}/s', $textOut, $jm)) {
            $parsed = json_decode($jm[0], true);
        }
    }
    if (!is_array($parsed) || empty($parsed['ddc'])) {
        return null;
    }

    $candidateDdc = slims_normalize_ddc((string)$parsed['ddc']);
    if ($candidateDdc === '') {
        return null;
    }

    // Anti-hallucination check against official e-DDC catalog map
    $catalogMap = slims_get_ddc_catalog_map();
    $verifiedDdc = '';
    $officialLabel = '';
    if (isset($catalogMap[$candidateDdc])) {
        $verifiedDdc = $candidateDdc;
        $officialLabel = (string)($catalogMap[$candidateDdc]['label_id'] ?: $parsed['label'] ?? $candidateDdc);
    } else {
        $base3 = substr($candidateDdc, 0, 3);
        if (isset($catalogMap[$base3])) {
            $verifiedDdc = $base3;
            $officialLabel = (string)($catalogMap[$base3]['label_id'] ?: $parsed['label'] ?? $base3);
        }
    }

    if ($verifiedDdc === '') {
        return null;
    }

    $providerLabel = $provider === 'gemini' ? 'AI Gemini' : 'AI Groq';
    return [
        'ddc' => $verifiedDdc,
        'label' => $officialLabel,
        'source' => 'byok_ai_' . $provider,
        'source_label' => "{$providerLabel} ({$officialLabel})",
        'confidence' => 'high',
        'model_used' => $model,
    ];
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
 * Full 4-layer classification pipeline returning DDC, Call Number, and clickable e-DDC suggestions.
 */
function slims_auto_classify_and_build($dbs, array $input, ?callable $httpFetcher = null): array
{
    $biblioID = (int)($input['biblioID'] ?? 0);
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
    $forceAi = !empty($input['forceAi']);
    $preFetchedIsbnMeta = is_array($input['isbnMeta'] ?? null) ? $input['isbnMeta'] : null;

    $aiConfig = is_array($input['aiConfig'] ?? null)
        ? $input['aiConfig']
        : slims_get_byok_ai_config($dbs);
    $aiEnabled = slims_is_byok_ai_configured($dbs, $aiConfig);
    $httpRequester = is_callable($input['httpRequester'] ?? null)
        ? $input['httpRequester']
        : null;

    $authorCutter = slims_extract_author_cutter($authors, $sor, $title);
    $titleMark = slims_extract_title_mark($title);

    $onlineMatch = null;
    $offlineResult = slims_classify_offline($dbs, $title, $topics, $notes, null, $biblioID);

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
        // Explicit "Tanya AI" button trigger
        if ($forceAi && $aiEnabled) {
            $shortlist = slims_rank_ddc_candidates($title, $topics, $notes, 25);
            $aiHit = slims_classify_with_byok_ai(
                ['title' => $title, 'topics' => $topics, 'notes' => $notes],
                $shortlist,
                $aiConfig,
                $httpRequester
            );
            if ($aiHit !== null) {
                $classResult = $aiHit;
            }
        }

        // Lookup free online ISBN metadata/DDC (Open Library + LOC SRU)
        if ($classResult === null && !$skipOnline) {
            if ($preFetchedIsbnMeta !== null) {
                $onlineMatch = slims_map_isbn_meta_to_ddc($preFetchedIsbnMeta);
            } elseif ($isbn !== '') {
                $onlineMatch = slims_lookup_online_ddc_by_isbn($isbn, $httpFetcher);
            }
        }

        // Authoritative ISBN 082 tag wins when ISBN is explicitly supplied
        if ($classResult === null && $onlineMatch !== null && in_array($onlineMatch['source'], ['online_isbn_openlibrary', 'online_isbn_loc'], true)) {
            $classResult = $onlineMatch;
        }

        // High-confidence Local Catalog Memory (mst_topic + biblio consensus)
        if ($classResult === null && $offlineResult !== null && in_array($offlineResult['source'], ['offline_master_topic', 'offline_catalog_memory'], true) && $offlineResult['confidence'] === 'high') {
            $classResult = $offlineResult;
        }

        // Mapped ISBN subjects -> e-DDC
        if ($classResult === null && $onlineMatch !== null) {
            $classResult = $onlineMatch;
        }

        // High/medium confidence 1,000+ class e-DDC catalog or title memory
        if ($classResult === null && $offlineResult !== null && in_array($offlineResult['confidence'], ['high', 'medium'], true)) {
            $classResult = $offlineResult;
        }

        // Quota-saving Layer 4: auto-call BYOK AI ONLY when local + ISBN confidence is low/none
        if ($classResult === null && !$skipOnline && $aiEnabled) {
            $shortlist = slims_rank_ddc_candidates($title, $topics, $notes, 25);
            $aiHit = slims_classify_with_byok_ai(
                ['title' => $title, 'topics' => $topics, 'notes' => $notes],
                $shortlist,
                $aiConfig,
                $httpRequester
            );
            if ($aiHit !== null) {
                $classResult = $aiHit;
            }
        }

        // Fallback to low-confidence offline match or current value
        if ($classResult === null && $offlineResult !== null) {
            $classResult = $offlineResult;
        } elseif ($classResult === null && $currentClass !== '') {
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
        'source_label' => $classResult ? $classResult['source_label'] : 'Topik belum dikenali otomatis — klik "Cari Bagan e-DDC..." atau pintasan Perpusnas/iDDC.',
        'confidence' => $classResult ? $classResult['confidence'] : 'none',
        'ai_enabled' => $aiEnabled,
        'suggestions' => $suggestions,
    ];
}
