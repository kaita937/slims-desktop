<?php
/**
 * Shared SQL helpers for including REF / Reference items consistently across
 * SLiMS reporting classification ranges (MariaDB/MySQL compatible).
 */

if (!defined('INDEX_AUTH') || INDEX_AUTH != 1) {
    die('can not access this file directly');
}

function slims_report_ref_regex(): string
{
    return '^(referensi|reference|ref($|[[:space:]./-]|[0-9])|r($|[[:space:]./-]|[0-9]{3}($|[^0-9])))';
}

function slims_report_ref_sql(
    string $classCol = 'classification',
    string $callCol = 'call_number',
    string $collTypeCol = 'collection_type_name'
): string {
    $re = slims_report_ref_regex();
    $parts = [
        "LOWER(TRIM(COALESCE({$classCol}, ''))) REGEXP '{$re}'",
    ];
    if ($callCol !== '') {
        $parts[] = "LOWER(TRIM(COALESCE({$callCol}, ''))) REGEXP '{$re}'";
    }
    if ($collTypeCol !== '') {
        $parts[] = "LOWER(COALESCE({$collTypeCol}, '')) LIKE '%ref%'";
    }
    return '(' . implode(' OR ', $parts) . ')';
}

function slims_report_class_in_prefix_sql(
    string $prefix,
    string $classCol = 'classification',
    string $callCol = 'call_number'
): string {
    $safe = strtolower(preg_replace('/[^0-9A-Za-z]/', '', $prefix));
    if ($safe === '') {
        return '1=1';
    }
    $prefixedRe = '^(referensi|reference|ref|r)[[:space:]./-]*' . $safe;
    $parts = [
        "LOWER(TRIM(COALESCE({$classCol}, ''))) LIKE '{$safe}%'",
        "LOWER(TRIM(COALESCE({$classCol}, ''))) REGEXP '{$prefixedRe}'",
    ];
    if ($callCol !== '') {
        $parts[] = "LOWER(TRIM(COALESCE({$callCol}, ''))) REGEXP '{$prefixedRe}'";
    }
    return '(' . implode(' OR ', $parts) . ')';
}
