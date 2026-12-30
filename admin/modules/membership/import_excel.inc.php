<?php
/**
 * Flexible Excel/Spreadsheet Student & Member Import Helper for SLiMS.
 * Supports .xlsx, .xlsm, .xls (incl. HTML/XML-disguised Dapodik/EMIS exports),
 * .ods, .csv, .tsv, .xml, .slk, and .gnumeric via bundled PhpOffice\PhpSpreadsheet.
 */

if (!defined('INDEX_AUTH') || INDEX_AUTH != 1) {
    die('can not access this file directly');
}

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\Csv as CsvReader;
use PhpOffice\PhpSpreadsheet\Reader\Html as HtmlReader;
use PhpOffice\PhpSpreadsheet\Reader\Xml as XmlReader;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

function slims_mxls_allowed_extensions(): array
{
    return ['xlsx', 'xlsm', 'xls', 'ods', 'csv', 'tsv', 'xml', 'slk', 'gnumeric'];
}

function slims_mxls_get_target_fields(): array
{
    return [
        'member_id'         => ['label' => 'ID Anggota (Wajib — NIS / NISN)', 'group' => 'Utama', 'required' => true],
        'nis_password'      => ['label' => 'NIS (Khusus Password Default)', 'group' => 'Utama', 'virtual' => true],
        'member_name'       => ['label' => 'Nama Lengkap / Depan (Wajib)', 'group' => 'Utama', 'required' => true],
        'member_name_last'  => ['label' => 'Nama Belakang (Gabung)', 'group' => 'Utama', 'virtual' => true],
        'gender'            => ['label' => 'Jenis Kelamin (L/P)', 'group' => 'Utama'],
        'inst_name'         => ['label' => 'Kelas / Rombel / Instansi', 'group' => 'Sekolah'],
        'inst_name_extra'   => ['label' => 'Rombel / Jurusan (Gabung Kelas)', 'group' => 'Sekolah', 'virtual' => true],
        'member_type_name'  => ['label' => 'Tipe Anggota', 'group' => 'Sekolah'],
        'pin'               => ['label' => 'PIN / NISN Tambahan', 'group' => 'Sekolah'],
        'birth_date'        => ['label' => 'Tanggal Lahir / TTL', 'group' => 'Biodata'],
        'member_phone'      => ['label' => 'No. HP / Telepon / WA', 'group' => 'Kontak'],
        'member_email'      => ['label' => 'Email', 'group' => 'Kontak'],
        'member_address'    => ['label' => 'Alamat', 'group' => 'Kontak'],
        'postal_code'       => ['label' => 'Kode Pos', 'group' => 'Kontak'],
        'member_since_date' => ['label' => 'Anggota Sejak', 'group' => 'Keanggotaan'],
        'register_date'     => ['label' => 'Tanggal Daftar', 'group' => 'Keanggotaan'],
        'expire_date'       => ['label' => 'Berlaku Sampai', 'group' => 'Keanggotaan'],
        'mpasswd'           => ['label' => 'Password (dari Kolom Excel)', 'group' => 'Akun OPAC'],
        'member_notes'      => ['label' => 'Catatan / Keterangan', 'group' => 'Lainnya'],
    ];
}

function slims_mxls_get_field_aliases(): array
{
    return [
        'member_id' => [
            'member_id', 'member id', 'id anggota', 'kode anggota', 'nomor anggota', 'no anggota',
            'nis', 'nipd', 'no induk', 'nomor induk', 'no induk siswa', 'nomor induk siswa',
            'kode siswa', 'nisn', 'id siswa', 'nim', 'nip', 'nik',
        ],
        'nis_password' => [
            'nis', 'nipd', 'no induk', 'nomor induk', 'no induk siswa', 'nomor induk siswa', 'kode siswa',
        ],
        'member_name' => [
            'member_name', 'member name', 'nama', 'nama lengkap', 'nama siswa', 'nama peserta didik',
            'nama anggota', 'peserta didik', 'nama depan', 'first name', 'full name', 'name',
        ],
        'member_name_last' => [
            'nama belakang', 'last name', 'surname', 'marga',
        ],
        'gender' => [
            'gender', 'jk', 'l p', 'lp', 'jenis kelamin', 'kelamin', 'sex', 'jns kelamin', 'l / p',
        ],
        'birth_date' => [
            'birth_date', 'birth date', 'tanggal lahir', 'tgl lahir', 'tgllahir', 'tgl_lahir',
            'ttl', 'tempat tanggal lahir', 'tempat tgl lahir', 'dob', 'date of birth', 'lahir',
        ],
        'inst_name' => [
            'inst_name', 'kelas', 'rombel', 'rombongan belajar', 'rombel saat ini', 'kelas saat ini',
            'tingkat', 'tingkat kelas', 'grade', 'class', 'instansi', 'sekolah', 'jurusan',
            'program keahlian', 'asal sekolah', 'unit', 'institution',
        ],
        'inst_name_extra' => [
            'rombel', 'rombongan belajar', 'nama rombel', 'sub kelas', 'subkelas', 'jurusan',
            'program keahlian', 'kelas rombel',
        ],
        'member_type_name' => [
            'member_type_name', 'member type', 'tipe anggota', 'jenis anggota', 'kategori anggota',
            'kategori', 'group', 'status anggota', 'type',
        ],
        'pin' => [
            'pin', 'nisn', 'no identitas', 'no kartu', 'id card', 'barcode', 'rfid', 'no ujian',
        ],
        'member_phone' => [
            'member_phone', 'no hp', 'hp', 'nomor hp', 'no hp wa', 'no wa', 'wa', 'whatsapp',
            'telepon', 'no telepon', 'telp', 'no telp', 'phone', 'mobile', 'kontak', 'handphone', 'no hp ortu',
        ],
        'member_email' => [
            'member_email', 'email', 'e mail', 'surel', 'alamat email', 'mail',
        ],
        'member_address' => [
            'member_address', 'alamat', 'alamat jalan', 'alamat rumah', 'alamat lengkap',
            'domisili', 'address', 'jalan',
        ],
        'postal_code' => [
            'postal_code', 'kode pos', 'kodepos', 'zip', 'zip code', 'pos',
        ],
        'member_since_date' => [
            'member_since_date', 'anggota sejak', 'sejak', 'tgl bergabung', 'since date', 'member since',
        ],
        'register_date' => [
            'register_date', 'tanggal daftar', 'tgl daftar', 'tgl pendaftaran', 'register date', 'registered',
        ],
        'expire_date' => [
            'expire_date', 'berlaku sampai', 'tanggal expired', 'tgl expired', 'masa berlaku',
            'expired', 'expiry date', 'berlaku hingga', 'expire date', 'akhir berlaku',
        ],
        'mpasswd' => [
            'mpasswd', 'password', 'kata sandi', 'sandi', 'pass', 'pwd', 'password opac',
        ],
        'member_notes' => [
            'member_notes', 'catatan', 'keterangan', 'ket', 'notes', 'note', 'deskripsi',
        ],
    ];
}

function slims_mxls_normalize_header(string $raw): string
{
    $s = preg_replace('/^\xEF\xBB\xBF/', '', $raw) ?? $raw;
    $s = str_replace(["\xC2\xA0", "\r", "\n", "\t"], ' ', $s);
    $s = mb_strtolower($s, 'UTF-8');
    $s = preg_replace('/[_\.\,\(\)\[\]\{\}\/\-\\\\:;!?\*\'"]+/u', ' ', $s) ?? $s;
    $s = preg_replace('/\s+/u', ' ', trim($s)) ?? trim($s);
    return $s;
}

function slims_mxls_clean_text($val): string
{
    if ($val === null) {
        return '';
    }
    if (is_bool($val)) {
        return $val ? '1' : '0';
    }
    if (is_int($val)) {
        return (string)$val;
    }
    if (is_float($val)) {
        if (!is_finite($val)) {
            return '';
        }
        if (floor($val) == $val && abs($val) < 1e15) {
            return sprintf('%.0f', $val);
        }
        $s = rtrim(rtrim(sprintf('%.6F', $val), '0'), '.');
        return $s;
    }
    $s = (string)$val;
    $s = preg_replace('/^\xEF\xBB\xBF/', '', $s) ?? $s;
    $s = str_replace(["\xC2\xA0", "\u{200B}"], ' ', $s);
    $s = trim($s);

    // Fix Excel scientific notation saved as string (e.g. "1.23456789E+9")
    if (preg_match('/^\d+(\.\d+)?E\+(\d+)$/i', $s)) {
        $f = (float)$s;
        if (is_finite($f) && abs($f) < 1e15) {
            return sprintf('%.0f', $f);
        }
    }
    return $s;
}

function slims_mxls_read_cell(Worksheet $sheet, int $colIdx, int $rowIdx): array
{
    $coord = Coordinate::stringFromColumnIndex($colIdx) . $rowIdx;
    if (!$sheet->cellExists($coord)) {
        return ['raw' => null, 'text' => '', 'is_formula' => false, 'formula_fallback' => false];
    }

    $cell = $sheet->getCell($coord);
    $isFormula = ($cell->getDataType() === DataType::TYPE_FORMULA);
    $fallback = false;
    $raw = null;

    if ($isFormula) {
        try {
            $raw = $cell->getCalculatedValue();
        } catch (\Throwable $e) {
            // Guards against lib/autoload.php typo ("comples" vs "complex") or unsupported Excel formulas
            $fallback = true;
            $raw = $cell->getOldCalculatedValue();
            if ($raw === null) {
                $raw = '';
            }
        }
    } else {
        $raw = $cell->getValue();
    }

    if ($raw instanceof \PhpOffice\PhpSpreadsheet\RichText\RichText) {
        $raw = $raw->getPlainText();
    }

    return [
        'raw' => $raw,
        'text' => slims_mxls_clean_text($raw),
        'is_formula' => $isFormula,
        'formula_fallback' => $fallback,
    ];
}

function slims_mxls_detect_csv_delimiter(string $filePath): string
{
    $handle = @fopen($filePath, 'rb');
    if (!$handle) {
        return ',';
    }
    $sample = (string)@fread($handle, 4096);
    @fclose($handle);
    $sample = preg_replace('/^\xEF\xBB\xBF/', '', $sample) ?? $sample;
    $lines = preg_split('/\r\n|\r|\n/', $sample);
    $firstLines = array_slice(array_filter($lines ?: [], fn($l) => trim($l) !== ''), 0, 5);
    if (empty($firstLines)) {
        return ',';
    }

    $candidates = [',', ';', "\t", '|'];
    $best = ',';
    $bestScore = -1;
    foreach ($candidates as $delim) {
        $counts = array_map(fn($l) => count(str_getcsv($l, $delim)), $firstLines);
        $avg = array_sum($counts) / count($counts);
        if ($avg <= 1) {
            continue;
        }
        $consistency = (max($counts) === min($counts)) ? 2.0 : 0.0;
        $score = $avg + $consistency;
        if ($score > $bestScore) {
            $bestScore = $score;
            $best = $delim;
        }
    }
    return $best;
}

function slims_mxls_detect_text_encoding(string $filePath): string
{
    $sample = (string)@file_get_contents($filePath, false, null, 0, 8192);
    if ($sample === '') {
        return 'UTF-8';
    }
    if (str_starts_with($sample, "\xEF\xBB\xBF") || mb_check_encoding($sample, 'UTF-8')) {
        return 'UTF-8';
    }
    return 'Windows-1252';
}

function slims_mxls_load_spreadsheet(string $filePath, string $origExt = ''): array
{
    if (!is_file($filePath) || !is_readable($filePath)) {
        throw new \RuntimeException('File upload tidak ditemukan atau tidak bisa dibaca.');
    }

    $ext = strtolower(ltrim(trim($origExt ?: pathinfo($filePath, PATHINFO_EXTENSION)), '.'));
    if ($ext !== '' && !in_array($ext, slims_mxls_allowed_extensions(), true)) {
        throw new \RuntimeException("Ekstensi .{$ext} tidak didukung.");
    }

    // Sniff first bytes for Dapodik/EMIS HTML or XML files disguised as .xls
    $head = (string)@file_get_contents($filePath, false, null, 0, 2048);
    $headTrim = ltrim(preg_replace('/^\xEF\xBB\xBF/', '', $head) ?? $head);
    $headLower = strtolower(substr($headTrim, 0, 512));

    $tryCsv = function () use ($filePath): array {
        $reader = new CsvReader();
        $reader->setReadDataOnly(true);
        $reader->setInputEncoding(slims_mxls_detect_text_encoding($filePath));
        $reader->setDelimiter(slims_mxls_detect_csv_delimiter($filePath));
        $reader->setEnclosure('"');
        $reader->setSheetIndex(0);
        return ['spreadsheet' => $reader->load($filePath), 'format' => 'Csv'];
    };

    if (in_array($ext, ['csv', 'tsv'], true)) {
        if ($ext === 'tsv') {
            $reader = new CsvReader();
            $reader->setReadDataOnly(true);
            $reader->setInputEncoding(slims_mxls_detect_text_encoding($filePath));
            $reader->setDelimiter("\t");
            return ['spreadsheet' => $reader->load($filePath), 'format' => 'Tsv'];
        }
        return $tryCsv();
    }

    // HTML-table disguised as .xls
    if (preg_match('/<(?:html|table|thead|tbody|tr|meta)\b/i', $headLower)) {
        try {
            $reader = new HtmlReader();
            $reader->setReadDataOnly(true);
            return ['spreadsheet' => $reader->load($filePath), 'format' => 'Html (xls)'];
        } catch (\Throwable $e) {
            // Continue to normal IOFactory identification
        }
    }

    // SpreadsheetML XML disguised as .xls or .xml
    if (strpos($headLower, '<?xml') === 0 || strpos($headLower, '<workbook') !== false || $ext === 'xml') {
        try {
            $reader = new XmlReader();
            $reader->setReadDataOnly(true);
            return ['spreadsheet' => $reader->load($filePath), 'format' => 'Xml'];
        } catch (\Throwable $e) {
            // Continue to normal IOFactory identification
        }
    }

    try {
        $readerType = IOFactory::identify($filePath);
        if ($readerType === IOFactory::READER_CSV) {
            return $tryCsv();
        }
        $reader = IOFactory::createReader($readerType);
        $reader->setReadDataOnly(true);
        return ['spreadsheet' => $reader->load($filePath), 'format' => $readerType];
    } catch (\Throwable $e) {
        // Last-resort fallbacks for misnamed files
        if ($ext === 'xls') {
            try {
                $reader = new HtmlReader();
                $reader->setReadDataOnly(true);
                return ['spreadsheet' => $reader->load($filePath), 'format' => 'Html (fallback)'];
            } catch (\Throwable $ignored) {}
            try {
                $reader = new XmlReader();
                $reader->setReadDataOnly(true);
                return ['spreadsheet' => $reader->load($filePath), 'format' => 'Xml (fallback)'];
            } catch (\Throwable $ignored) {}
        }
        if (strpos($e->getMessage(), 'encrypt') !== false || strpos(strtolower($e->getMessage()), 'password') !== false) {
            throw new \RuntimeException('File Excel dikunci dengan password enkripsi. Hapus password file terlebih dahulu.');
        }
        throw new \RuntimeException('Gagal membaca file spreadsheet: ' . $e->getMessage());
    }
}

function slims_mxls_get_sheet_info(Spreadsheet $ss): array
{
    $sheets = [];
    $count = $ss->getSheetCount();
    for ($i = 0; $i < $count; $i++) {
        $sh = $ss->getSheet($i);
        $highestColStr = $sh->getHighestDataColumn();
        $highestCol = 1;
        try {
            $highestCol = max(1, Coordinate::columnIndexFromString($highestColStr));
        } catch (\Throwable $e) {
            $highestCol = 1;
        }
        $sheets[] = [
            'index' => $i,
            'name' => $sh->getTitle(),
            'rows' => (int)$sh->getHighestDataRow(),
            'cols' => $highestCol,
        ];
    }
    return $sheets;
}

function slims_mxls_score_alias(string $normHeader, array $aliases): int
{
    if ($normHeader === '') {
        return 0;
    }
    $best = 0;
    foreach ($aliases as $idx => $alias) {
        $normAlias = slims_mxls_normalize_header($alias);
        if ($normAlias === '') {
            continue;
        }
        if ($normHeader === $normAlias) {
            return 100 - min(20, $idx);
        }
        // Whole-word substring match
        if (strlen($normAlias) >= 3 && preg_match('/\b' . preg_quote($normAlias, '/') . '\b/u', $normHeader)) {
            $score = 65 - min(20, $idx);
            if ($score > $best) {
                $best = $score;
            }
        }
    }
    return $best;
}

function slims_mxls_get_merged_value_map(Worksheet $sheet, int $maxRow = 20): array
{
    $map = [];
    foreach ($sheet->getMergeCells() as $range) {
        $parts = explode(':', $range);
        if (count($parts) !== 2) {
            continue;
        }
        try {
            [$startCol, $startRow] = Coordinate::coordinateFromString($parts[0]);
            [$endCol, $endRow] = Coordinate::coordinateFromString($parts[1]);
            $startRow = (int)$startRow;
            $endRow = (int)$endRow;
            if ($startRow > $maxRow) {
                continue;
            }
            $c1 = Coordinate::columnIndexFromString($startCol);
            $c2 = Coordinate::columnIndexFromString($endCol);
            $val = slims_mxls_read_cell($sheet, $c1, $startRow)['text'];
            if ($val === '') {
                continue;
            }
            $rCap = min($endRow, $maxRow);
            for ($r = $startRow; $r <= $rCap; $r++) {
                for ($c = $c1; $c <= $c2; $c++) {
                    $map[$r][$c] = $val;
                }
            }
        } catch (\Throwable $e) {
            continue;
        }
    }
    return $map;
}

function slims_mxls_detect_header_row(Worksheet $sheet, int $maxScan = 20): array
{
    $highestRow = max(1, (int)$sheet->getHighestDataRow());
    $highestCol = 1;
    try {
        $highestCol = max(1, min(60, Coordinate::columnIndexFromString($sheet->getHighestDataColumn())));
    } catch (\Throwable $e) {
        $highestCol = 1;
    }

    $scanLimit = min($highestRow, $maxScan);
    $aliases = slims_mxls_get_field_aliases();
    $mergedMap = slims_mxls_get_merged_value_map($sheet, $scanLimit);

    $bestRow = 1;
    $bestScore = -1;
    $rowScores = [];

    for ($r = 1; $r <= $scanLimit; $r++) {
        $score = 0;
        $nonEmpty = 0;
        $matchedFields = [];
        for ($c = 1; $c <= $highestCol; $c++) {
            $txt = slims_mxls_read_cell($sheet, $c, $r)['text'];
            if ($txt === '') {
                continue;
            }
            $nonEmpty++;
            $norm = slims_mxls_normalize_header($txt);
            // Penalize obvious data rows containing only long numbers
            if (preg_match('/^\d{5,}$/', $norm)) {
                $score -= 3;
                continue;
            }
            $cellBest = 0;
            $cellField = '';
            foreach ($aliases as $fKey => $fAliases) {
                if (in_array($fKey, ['nis_password', 'inst_name_extra', 'member_name_last'], true)) {
                    continue;
                }
                $s = slims_mxls_score_alias($norm, $fAliases);
                if ($s > $cellBest) {
                    $cellBest = $s;
                    $cellField = $fKey;
                }
            }
            if ($cellBest >= 50 && $cellField !== '') {
                $matchedFields[$cellField] = true;
                $score += in_array($cellField, ['member_id', 'member_name'], true) ? 12 : 6;
            } elseif (mb_strlen($txt, 'UTF-8') <= 35 && !is_numeric($txt)) {
                $score += 1;
            }
        }
        $rowScores[$r] = ['score' => $score, 'nonEmpty' => $nonEmpty, 'matches' => count($matchedFields)];
        if ($score > $bestScore || ($score === $bestScore && $nonEmpty > ($rowScores[$bestRow]['nonEmpty'] ?? 0))) {
            $bestScore = $score;
            $bestRow = $r;
        }
    }

    // Check 2-level merged header (e.g. bestRow has grouped header and bestRow+1 has sub-headers)
    $headerStart = $bestRow;
    $headerEnd = $bestRow;
    if ($bestRow < $scanLimit) {
        $nextInfo = $rowScores[$bestRow + 1] ?? null;
        if ($nextInfo && $nextInfo['matches'] >= 1 && isset($mergedMap[$bestRow]) && count($mergedMap[$bestRow]) >= 2) {
            $headerEnd = $bestRow + 1;
        }
    }
    if ($bestRow > 1 && isset($mergedMap[$bestRow - 1]) && count($mergedMap[$bestRow - 1]) >= 2) {
        $prevInfo = $rowScores[$bestRow - 1] ?? null;
        if ($prevInfo && $prevInfo['nonEmpty'] >= 2) {
            $headerStart = $bestRow - 1;
        }
    }

    return [
        'header_row' => $headerEnd,
        'header_parent_row' => ($headerStart < $headerEnd) ? $headerStart : 0,
        'data_start_row' => $headerEnd + 1,
        'highest_col' => $highestCol,
        'highest_row' => $highestRow,
    ];
}

function slims_mxls_extract_columns(Worksheet $sheet, int $headerRow, int $parentRow = 0, int $dataStartRow = 0): array
{
    $highestCol = 1;
    try {
        $highestCol = max(1, min(60, Coordinate::columnIndexFromString($sheet->getHighestDataColumn())));
    } catch (\Throwable $e) {
        $highestCol = 1;
    }
    $highestRow = max(1, (int)$sheet->getHighestDataRow());
    if ($dataStartRow <= 0) {
        $dataStartRow = $headerRow + 1;
    }
    $mergedMap = ($parentRow > 0) ? slims_mxls_get_merged_value_map($sheet, max($headerRow, $parentRow)) : [];

    $columns = [];
    for ($c = 1; $c <= $highestCol; $c++) {
        $letter = Coordinate::stringFromColumnIndex($c);
        $childLabel = slims_mxls_read_cell($sheet, $c, $headerRow)['text'];
        $parentLabel = '';
        if ($parentRow > 0) {
            $parentLabel = $mergedMap[$parentRow][$c] ?? slims_mxls_read_cell($sheet, $c, $parentRow)['text'];
        }

        $displayLabel = $childLabel;
        if ($parentLabel !== '' && $childLabel === '') {
            $displayLabel = $parentLabel;
        } elseif ($parentLabel !== '' && strcasecmp($parentLabel, $childLabel) !== 0 && !str_contains(strtolower($childLabel), strtolower($parentLabel))) {
            $displayLabel = $parentLabel . ' - ' . $childLabel;
        }

        $samples = [];
        $sampleEnd = min($highestRow, $dataStartRow + 4);
        for ($r = $dataStartRow; $r <= $sampleEnd; $r++) {
            $val = slims_mxls_read_cell($sheet, $c, $r)['text'];
            if ($val !== '' && count($samples) < 3) {
                $samples[] = mb_substr($val, 0, 32, 'UTF-8');
            }
        }

        // Skip completely empty trailing columns
        if ($displayLabel === '' && empty($samples)) {
            continue;
        }

        $columns[] = [
            'index' => $c,
            'letter' => $letter,
            'header' => $displayLabel !== '' ? $displayLabel : "(Kolom {$letter})",
            'child_header' => $childLabel,
            'parent_header' => $parentLabel,
            'samples' => $samples,
        ];
    }

    return $columns;
}

function slims_mxls_auto_map_columns(array $columns): array
{
    $aliases = slims_mxls_get_field_aliases();
    $map = [];
    foreach (array_keys(slims_mxls_get_target_fields()) as $fKey) {
        $map[$fKey] = 0;
    }

    // Track exact NIS vs NISN columns so NIS wins member_id & nis_password cleanly!
    $nisCol = 0;
    $nisnCol = 0;
    $tingkatCol = 0;
    $rombelCol = 0;

    foreach ($columns as $col) {
        $normChild = slims_mxls_normalize_header($col['child_header'] !== '' ? $col['child_header'] : $col['header']);
        if (in_array($normChild, ['nis', 'nipd', 'no induk', 'nomor induk', 'no induk siswa', 'nomor induk siswa', 'kode siswa'], true)) {
            if ($nisCol === 0) $nisCol = $col['index'];
        }
        if ($normChild === 'nisn') {
            if ($nisnCol === 0) $nisnCol = $col['index'];
        }
        if (in_array($normChild, ['tingkat', 'tingkat kelas', 'grade'], true)) {
            if ($tingkatCol === 0) $tingkatCol = $col['index'];
        }
        if (in_array($normChild, ['rombel', 'rombongan belajar', 'rombel saat ini', 'nama rombel', 'sub kelas', 'subkelas'], true)) {
            if ($rombelCol === 0) $rombelCol = $col['index'];
        }
    }

    $usedCols = [];
    // First lock NIS / NISN / Tingkat / Rombel smartly
    if ($nisCol > 0) {
        $map['member_id'] = $nisCol;
        $map['nis_password'] = $nisCol;
        $usedCols[$nisCol] = true;
    } elseif ($nisnCol > 0) {
        $map['member_id'] = $nisnCol;
        $usedCols[$nisnCol] = true;
    }
    if ($nisCol > 0 && $nisnCol > 0) {
        $map['pin'] = $nisnCol;
        $usedCols[$nisnCol] = true;
    }
    if ($tingkatCol > 0 && $rombelCol > 0) {
        $map['inst_name'] = $tingkatCol;
        $map['inst_name_extra'] = $rombelCol;
        $usedCols[$tingkatCol] = true;
        $usedCols[$rombelCol] = true;
    }

    // Score remaining fields greedily
    $fieldOrder = [
        'member_id', 'member_name', 'gender', 'birth_date', 'inst_name',
        'member_type_name', 'member_phone', 'member_email', 'member_address',
        'postal_code', 'pin', 'expire_date', 'register_date', 'member_since_date',
        'mpasswd', 'member_notes', 'member_name_last', 'inst_name_extra',
    ];

    foreach ($fieldOrder as $fKey) {
        if ($map[$fKey] > 0) {
            continue;
        }
        $bestCol = 0;
        $bestScore = 0;
        foreach ($columns as $col) {
            if (isset($usedCols[$col['index']])) {
                continue;
            }
            $normChild = slims_mxls_normalize_header($col['child_header'] !== '' ? $col['child_header'] : $col['header']);
            $normFull = slims_mxls_normalize_header($col['header']);
            $s = max(
                slims_mxls_score_alias($normChild, $aliases[$fKey] ?? []),
                slims_mxls_score_alias($normFull, $aliases[$fKey] ?? [])
            );
            // Only auto-map extra concat columns if exact alias matches
            if (in_array($fKey, ['member_name_last', 'inst_name_extra'], true) && $s < 85) {
                continue;
            }
            if ($fKey === 'inst_name_extra' && $map['inst_name'] === 0) {
                continue;
            }
            if ($fKey === 'member_name_last' && $map['member_name'] === 0) {
                continue;
            }
            if ($s >= 55 && $s > $bestScore) {
                $bestScore = $s;
                $bestCol = $col['index'];
            }
        }
        if ($bestCol > 0) {
            $map[$fKey] = $bestCol;
            $usedCols[$bestCol] = true;
        }
    }

    return $map;
}

function slims_mxls_parse_date(string $raw, bool $allowExcelSerial = true): ?string
{
    $s = slims_mxls_clean_text($raw);
    if ($s === '' || $s === '-' || strtolower($s) === 'null') {
        return null;
    }

    // Excel serial number (e.g. 45321 or 39821.0)
    if ($allowExcelSerial && is_numeric($s)) {
        $num = (float)$s;
        if ($num >= 1000 && $num <= 80000) {
            try {
                $dt = ExcelDate::excelToDateTimeObject($num);
                return $dt->format('Y-m-d');
            } catch (\Throwable $e) {
                return null;
            }
        }
    }

    // Strip place prefix from combined TTL like "Palembang, 15 Januari 2009" or "Jakarta / 03-05-2010"
    if (preg_match('/[,\|\/]\s*(\d{1,2}\s+[A-Za-z]+\s+\d{4}|\d{1,4}[\-\/\.]\d{1,2}[\-\/\.]\d{1,4})\s*$/u', $s, $pm)) {
        $s = trim($pm[1]);
    } elseif (preg_match('/(\d{1,2}\s+[A-Za-z]+\s+\d{4})/u', $s, $pm)) {
        $s = trim($pm[1]);
    }

    // ISO YYYY-MM-DD or YYYY/MM/DD
    if (preg_match('/^(\d{4})[\-\/\.](\d{1,2})[\-\/\.](\d{1,2})(?:\s.*)?$/', $s, $m)) {
        $y = (int)$m[1];
        $mo = (int)$m[2];
        $d = (int)$m[3];
        return checkdate($mo, $d, $y) ? sprintf('%04d-%02d-%02d', $y, $mo, $d) : null;
    }

    // DD/MM/YYYY or DD-MM-YYYY or DD.MM.YY
    if (preg_match('/^(\d{1,2})[\-\/\.](\d{1,2})[\-\/\.](\d{2,4})$/', $s, $m)) {
        $d = (int)$m[1];
        $mo = (int)$m[2];
        $y = (int)$m[3];
        if ($y < 100) {
            $y += ($y >= 40 ? 1900 : 2000);
        }
        // Swap if obviously MM/DD/YYYY (month > 12)
        if ($mo > 12 && $d <= 12) {
            [$d, $mo] = [$mo, $d];
        }
        return checkdate($mo, $d, $y) ? sprintf('%04d-%02d-%02d', $y, $mo, $d) : null;
    }

    // Indonesian & English month names: "15 Januari 2009", "2 Agu 2008"
    $months = [
        'jan' => 1, 'januari' => 1, 'january' => 1,
        'feb' => 2, 'peb' => 2, 'februari' => 2, 'pebruari' => 2, 'february' => 2,
        'mar' => 3, 'maret' => 3, 'march' => 3,
        'apr' => 4, 'april' => 4,
        'mei' => 5, 'may' => 5,
        'jun' => 6, 'juni' => 6, 'june' => 6,
        'jul' => 7, 'juli' => 7, 'july' => 7,
        'agu' => 8, 'agt' => 8, 'aug' => 8, 'agustus' => 8, 'august' => 8,
        'sep' => 9, 'sept' => 9, 'september' => 9,
        'okt' => 10, 'oct' => 10, 'oktober' => 10, 'october' => 10,
        'nov' => 11, 'nop' => 11, 'november' => 11, 'nopember' => 11,
        'des' => 12, 'dec' => 12, 'desember' => 12, 'december' => 12,
    ];
    if (preg_match('/^(\d{1,2})\s+([A-Za-z\.]+)\s+(\d{2,4})$/u', $s, $m)) {
        $d = (int)$m[1];
        $mKey = strtolower(rtrim($m[2], '.'));
        $y = (int)$m[3];
        if ($y < 100) {
            $y += ($y >= 40 ? 1900 : 2000);
        }
        $mo = $months[$mKey] ?? 0;
        if ($mo > 0 && checkdate($mo, $d, $y)) {
            return sprintf('%04d-%02d-%02d', $y, $mo, $d);
        }
    }

    $ts = strtotime($s);
    if ($ts !== false) {
        return date('Y-m-d', $ts);
    }
    return null;
}

function slims_mxls_parse_gender(string $raw, bool &$recognized = true): int
{
    $s = strtolower(trim($raw));
    $recognized = true;
    if ($s === '') {
        return 1;
    }
    if (in_array($s, ['1', 'l', 'lk', 'laki', 'laki-laki', 'laki laki', 'pria', 'm', 'male', 'cowok', 'putra'], true)) {
        return 1;
    }
    if (in_array($s, ['0', '2', 'p', 'pr', 'perempuan', 'wanita', 'f', 'female', 'cewek', 'putri'], true)) {
        return 0;
    }
    if (str_starts_with($s, 'laki') || str_starts_with($s, 'pria')) {
        return 1;
    }
    if (str_starts_with($s, 'perem') || str_starts_with($s, 'wanita')) {
        return 0;
    }
    $recognized = false;
    return 1;
}

function slims_mxls_truncate(string $val, int $maxLen, array &$warnings, string $label): string
{
    if ($maxLen <= 0 || mb_strlen($val, 'UTF-8') <= $maxLen) {
        return $val;
    }
    $warnings[] = "{$label} dipotong ke {$maxLen} karakter";
    return mb_substr($val, 0, $maxLen, 'UTF-8');
}

function slims_mxls_load_member_types($dbs): array
{
    $types = [];
    if (!$dbs) {
        return $types;
    }
    $q = @$dbs->query('SELECT member_type_id, member_type_name FROM mst_member_type ORDER BY member_type_name ASC');
    if ($q) {
        while ($row = $q->fetch_assoc()) {
            $types[] = [
                'id' => (int)$row['member_type_id'],
                'name' => (string)$row['member_type_name'],
            ];
        }
        $q->free();
    }
    return $types;
}

function slims_mxls_resolve_member_type_id(
    $dbs,
    string $typeName,
    int $defaultTypeId,
    bool $autoCreate,
    array &$cache
): int {
    $clean = trim($typeName);
    if ($clean === '') {
        return $defaultTypeId > 0 ? $defaultTypeId : 1;
    }
    $key = strtolower($clean);
    if (isset($cache[$key])) {
        return $cache[$key];
    }

    if ($dbs && ($stmt = @$dbs->prepare('SELECT member_type_id FROM mst_member_type WHERE LOWER(member_type_name) = ? LIMIT 1'))) {
        $stmt->bind_param('s', $key);
        if ($stmt->execute()) {
            $res = $stmt->get_result();
            if ($row = $res->fetch_row()) {
                $stmt->close();
                return $cache[$key] = (int)$row[0];
            }
        }
        $stmt->close();
    }

    if ($autoCreate && $dbs) {
        $safeName = mb_substr($clean, 0, 50, 'UTF-8');
        $today = date('Y-m-d');
        $sql = 'INSERT IGNORE INTO mst_member_type
                (member_type_name, loan_limit, loan_periode, enable_reserve, reserve_limit, member_periode, reborrow_limit, fine_each_day, grace_periode, input_date, last_update)
                VALUES (?, 2, 7, 0, 0, 365, 1, 1000, 0, ?, ?)';
        if ($stmt = @$dbs->prepare($sql)) {
            $stmt->bind_param('sss', $safeName, $today, $today);
            $stmt->execute();
            $newId = (int)$dbs->insert_id;
            $stmt->close();
            if ($newId > 0) {
                return $cache[$key] = $newId;
            }
        }
    }

    return $cache[$key] = ($defaultTypeId > 0 ? $defaultTypeId : 1);
}

function slims_mxls_load_presets($dbs): array
{
    if (!$dbs) {
        return [];
    }
    $q = @$dbs->query("SELECT setting_value FROM setting WHERE setting_name = 'member_excel_import_presets' LIMIT 1");
    if ($q && $q->num_rows > 0) {
        $raw = (string)($q->fetch_row()[0] ?? '');
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            $unser = @unserialize($raw);
            if (is_string($unser)) {
                $decoded = json_decode($unser, true);
            } elseif (is_array($unser)) {
                $decoded = $unser;
            }
        }
        if (is_array($decoded)) {
            return $decoded;
        }
    }
    return [];
}

function slims_mxls_save_presets($dbs, array $presets): bool
{
    if (!$dbs) {
        return false;
    }
    $json = json_encode($presets, JSON_UNESCAPED_UNICODE);
    if ($json === false) {
        return false;
    }
    $name = 'member_excel_import_presets';
    $sql = 'INSERT INTO setting (setting_name, setting_value) VALUES (?, ?)
            ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)';
    if ($stmt = @$dbs->prepare($sql)) {
        $stmt->bind_param('ss', $name, $json);
        $ok = $stmt->execute();
        $stmt->close();
        return (bool)$ok;
    }
    return false;
}

function slims_mxls_resolve_password_plain(array $row, array $opts): ?string
{
    $mode = (string)($opts['password_mode'] ?? 'nis');
    $fallbackId = !empty($opts['fallback_member_id']);

    if ($mode === 'none') {
        return null;
    }
    if ($mode === 'fixed') {
        $fixed = (string)($opts['fixed_password'] ?? '');
        return $fixed !== '' ? $fixed : null;
    }
    if ($mode === 'column') {
        $colPw = trim((string)($row['mpasswd_raw'] ?? ''));
        return $colPw !== '' ? $colPw : null;
    }
    if ($mode === 'birth_date') {
        $bd = (string)($row['birth_date'] ?? '');
        if ($bd !== '' && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $bd, $m)) {
            return $m[3] . $m[2] . $m[1]; // DDMMYYYY
        }
        return $fallbackId && ($row['member_id'] ?? '') !== '' ? (string)$row['member_id'] : null;
    }
    if ($mode === 'member_id') {
        $id = trim((string)($row['member_id'] ?? ''));
        return $id !== '' ? $id : null;
    }
    // Default: 'nis'
    $nis = trim((string)($row['nis_password'] ?? ''));
    if ($nis !== '') {
        return $nis;
    }
    if ($fallbackId && trim((string)($row['member_id'] ?? '')) !== '') {
        return trim((string)$row['member_id']);
    }
    return null;
}

function slims_mxls_build_rows_from_spreadsheet(Spreadsheet $ss, array $opts): array
{
    $sheetMode = (string)($opts['sheet_mode'] ?? 'single');
    $sheetIndex = max(0, min($ss->getSheetCount() - 1, (int)($opts['sheet_index'] ?? 0)));
    $dataStartRow = max(1, (int)($opts['data_start_row'] ?? 2));
    $colMap = is_array($opts['col_map'] ?? null) ? $opts['col_map'] : [];
    $useSheetAsClass = !empty($opts['use_sheet_as_class']);
    $copyClassToNotes = !empty($opts['copy_class_to_notes']);
    $saveNisnToPin = !empty($opts['save_nisn_to_pin']);
    $defaultRegDate = slims_mxls_parse_date((string)($opts['default_register_date'] ?? ''), false) ?: date('Y-m-d');
    $defaultExpDate = slims_mxls_parse_date((string)($opts['default_expire_date'] ?? ''), false) ?: date('Y-m-d', strtotime('+1 year'));
    $maxRows = max(1, min(10000, (int)($opts['max_rows'] ?? 5000)));

    $indices = ($sheetMode === 'all') ? range(0, $ss->getSheetCount() - 1) : [$sheetIndex];
    $parsed = [];
    $seenIds = [];

    $readMapped = function (Worksheet $sheet, int $r, string $field) use ($colMap): array {
        $colIdx = (int)($colMap[$field] ?? 0);
        if ($colIdx <= 0) {
            return ['text' => '', 'formula_fallback' => false];
        }
        return slims_mxls_read_cell($sheet, $colIdx, $r);
    };

    foreach ($indices as $si) {
        $sheet = $ss->getSheet($si);
        $sheetName = trim($sheet->getTitle());
        $highestRow = (int)$sheet->getHighestDataRow();
        $startR = ($sheetMode === 'all') ? (int)($opts['sheet_data_starts'][$si] ?? $dataStartRow) : $dataStartRow;

        for ($r = $startR; $r <= $highestRow; $r++) {
            if (count($parsed) >= $maxRows) {
                break 2;
            }

            $warnings = [];
            $errors = [];

            $idCell = $readMapped($sheet, $r, 'member_id');
            $nameCell = $readMapped($sheet, $r, 'member_name');
            $lastNameCell = $readMapped($sheet, $r, 'member_name_last');
            $nisPwCell = $readMapped($sheet, $r, 'nis_password');
            $genderCell = $readMapped($sheet, $r, 'gender');
            $birthCell = $readMapped($sheet, $r, 'birth_date');
            $instCell = $readMapped($sheet, $r, 'inst_name');
            $instExtraCell = $readMapped($sheet, $r, 'inst_name_extra');
            $typeCell = $readMapped($sheet, $r, 'member_type_name');
            $phoneCell = $readMapped($sheet, $r, 'member_phone');
            $emailCell = $readMapped($sheet, $r, 'member_email');
            $addrCell = $readMapped($sheet, $r, 'member_address');
            $postCell = $readMapped($sheet, $r, 'postal_code');
            $pinCell = $readMapped($sheet, $r, 'pin');
            $sinceCell = $readMapped($sheet, $r, 'member_since_date');
            $regCell = $readMapped($sheet, $r, 'register_date');
            $expCell = $readMapped($sheet, $r, 'expire_date');
            $pwCell = $readMapped($sheet, $r, 'mpasswd');
            $notesCell = $readMapped($sheet, $r, 'member_notes');

            // Skip completely blank trailing rows
            $combinedCheck = $idCell['text'] . $nameCell['text'] . $instCell['text'] . $phoneCell['text'] . $emailCell['text'];
            if (trim($combinedCheck) === '') {
                continue;
            }

            foreach ([$idCell, $nameCell, $instCell, $instExtraCell, $pwCell] as $cc) {
                if (!empty($cc['formula_fallback'])) {
                    $warnings[] = 'Ada rumus Excel memakai cache nilai terakhir';
                    break;
                }
            }

            $memberId = preg_replace('/\s+/', '', $idCell['text']) ?? $idCell['text'];
            $memberId = slims_mxls_truncate($memberId, 20, $warnings, 'ID Anggota');

            $memberName = trim($nameCell['text'] . ($lastNameCell['text'] !== '' ? ' ' . $lastNameCell['text'] : ''));
            $memberName = slims_mxls_truncate($memberName, 100, $warnings, 'Nama');

            if ($memberId === '') {
                $errors[] = 'ID Anggota / NIS kosong';
            }
            if ($memberName === '') {
                $errors[] = 'Nama siswa kosong';
            }
            if ($memberId !== '' && isset($seenIds[strtolower($memberId)])) {
                $errors[] = "ID ganda di dalam file (sudah muncul di baris {$seenIds[strtolower($memberId)]})";
            } elseif ($memberId !== '') {
                $seenIds[strtolower($memberId)] = $r;
            }

            $genderRecognized = true;
            $gender = slims_mxls_parse_gender($genderCell['text'], $genderRecognized);
            if ($genderCell['text'] !== '' && !$genderRecognized) {
                $warnings[] = "Gender '{$genderCell['text']}' tidak dikenali (default L)";
            }

            $birthDate = null;
            if ($birthCell['text'] !== '') {
                $birthDate = slims_mxls_parse_date($birthCell['text'], true);
                if ($birthDate === null) {
                    $warnings[] = "Tanggal lahir '{$birthCell['text']}' tidak valid (dikosongkan)";
                }
            }

            $instName = trim($instCell['text'] . ($instExtraCell['text'] !== '' ? ' ' . $instExtraCell['text'] : ''));
            if ($instName === '' && $useSheetAsClass && $sheetName !== '') {
                $instName = $sheetName;
            }
            $instName = slims_mxls_truncate($instName, 100, $warnings, 'Kelas/Instansi');

            $phone = slims_mxls_truncate($phoneCell['text'], 50, $warnings, 'No. HP');
            $email = slims_mxls_truncate($emailCell['text'], 100, $warnings, 'Email');
            if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $warnings[] = "Format email '{$email}' kurang valid";
            }
            $address = slims_mxls_truncate($addrCell['text'], 255, $warnings, 'Alamat');
            $postal = slims_mxls_truncate($postCell['text'], 20, $warnings, 'Kode Pos');

            $pinVal = $saveNisnToPin ? $pinCell['text'] : '';
            $pinVal = slims_mxls_truncate($pinVal, 50, $warnings, 'PIN/NISN');

            $regDate = ($regCell['text'] !== '') ? (slims_mxls_parse_date($regCell['text'], true) ?: $defaultRegDate) : $defaultRegDate;
            $sinceDate = ($sinceCell['text'] !== '') ? (slims_mxls_parse_date($sinceCell['text'], true) ?: $regDate) : $regDate;
            $expDate = ($expCell['text'] !== '') ? (slims_mxls_parse_date($expCell['text'], true) ?: $defaultExpDate) : $defaultExpDate;

            $notes = $notesCell['text'];
            if ($copyClassToNotes && $instName !== '' && stripos($notes, $instName) === false) {
                $notes = trim(($notes !== '' ? $notes . ' | ' : '') . 'Kelas: ' . $instName);
            }

            $row = [
                'row' => $r,
                'sheet' => $sheetName,
                'member_id' => $memberId,
                'member_name' => $memberName,
                'nis_password' => preg_replace('/\s+/', '', $nisPwCell['text']) ?? $nisPwCell['text'],
                'gender' => $gender,
                'birth_date' => $birthDate,
                'inst_name' => $instName,
                'member_type_name' => $typeCell['text'],
                'member_phone' => $phone,
                'member_email' => $email,
                'member_address' => $address,
                'postal_code' => $postal,
                'pin' => $pinVal,
                'member_since_date' => $sinceDate,
                'register_date' => $regDate,
                'expire_date' => $expDate,
                'mpasswd_raw' => $pwCell['text'],
                'member_notes' => $notes,
                'warnings' => $warnings,
                'errors' => $errors,
            ];
            $row['password_preview'] = slims_mxls_resolve_password_plain($row, $opts);
            $parsed[] = $row;
        }
    }

    return $parsed;
}

function slims_mxls_fetch_existing_ids(\PDO $pdo, array $ids): array
{
    $existing = [];
    $clean = array_values(array_unique(array_filter($ids, fn($v) => $v !== '')));
    if (empty($clean)) {
        return $existing;
    }
    foreach (array_chunk($clean, 500) as $chunk) {
        $placeholders = implode(',', array_fill(0, count($chunk), '?'));
        $stmt = $pdo->prepare("SELECT member_id FROM member WHERE member_id IN ({$placeholders})");
        $stmt->execute($chunk);
        while ($row = $stmt->fetch(\PDO::FETCH_NUM)) {
            $existing[strtolower((string)$row[0])] = true;
        }
    }
    return $existing;
}

function slims_mxls_preview_rows(\PDO $pdo, array $parsedRows, array $opts, int $limit = 20): array
{
    $dupMode = (($opts['duplicate_mode'] ?? 'skip') === 'update') ? 'update' : 'skip';
    $existing = slims_mxls_fetch_existing_ids($pdo, array_column($parsedRows, 'member_id'));

    $summary = ['total' => count($parsedRows), 'insert' => 0, 'update' => 0, 'skip' => 0, 'error' => 0];
    $sample = [];

    foreach ($parsedRows as $row) {
        $isDup = ($row['member_id'] !== '') && isset($existing[strtolower($row['member_id'])]);
        if (!empty($row['errors'])) {
            $status = 'error';
            $summary['error']++;
        } elseif ($isDup) {
            if ($dupMode === 'update') {
                $status = 'update';
                $summary['update']++;
            } else {
                $status = 'skip';
                $summary['skip']++;
            }
        } else {
            $status = 'insert';
            $summary['insert']++;
        }

        if (count($sample) < $limit) {
            $pwDisp = ($row['password_preview'] !== null && $row['password_preview'] !== '')
                ? '••• (' . mb_strlen($row['password_preview'], 'UTF-8') . ' kar.)'
                : '(kosong)';
            if ($status === 'update' && empty($opts['update_password'])) {
                $pwDisp = 'Tetap (tidak diubah)';
            }
            $sample[] = [
                'row' => $row['row'],
                'sheet' => $row['sheet'],
                'member_id' => $row['member_id'],
                'member_name' => $row['member_name'],
                'gender' => $row['gender'] === 1 ? 'L' : 'P',
                'inst_name' => $row['inst_name'],
                'birth_date' => $row['birth_date'] ?: '-',
                'member_phone' => $row['member_phone'] ?: '-',
                'password_info' => $pwDisp,
                'status' => $status,
                'warnings' => $row['warnings'],
                'errors' => $row['errors'],
            ];
        }
    }

    return ['summary' => $summary, 'rows' => $sample];
}

function slims_mxls_execute_import($dbs, \PDO $pdo, array $parsedRows, array $opts): array
{
    @set_time_limit(180);
    $dupMode = (($opts['duplicate_mode'] ?? 'skip') === 'update') ? 'update' : 'skip';
    $defaultTypeId = max(1, (int)($opts['default_member_type_id'] ?? 1));
    $autoCreateType = !empty($opts['auto_create_member_type']);
    $updatePassword = !empty($opts['update_password']);
    $today = date('Y-m-d');

    $existing = slims_mxls_fetch_existing_ids($pdo, array_column($parsedRows, 'member_id'));
    $typeCache = [];

    $insertSql = 'INSERT IGNORE INTO member
        (member_id, member_name, gender, birth_date, member_type_id, member_address,
         member_email, postal_code, inst_name, is_new, pin, member_phone,
         member_since_date, register_date, expire_date, member_notes, mpasswd,
         is_pending, input_date, last_update)
        VALUES (?,?,?,?,?,?,?,?,?,1,?,?,?,?,?,?,?,0,?,?)';
    $insertStmt = $pdo->prepare($insertSql);

    $updateSqlNoPw = 'UPDATE member SET
        member_name = ?, gender = ?, birth_date = COALESCE(?, birth_date),
        member_type_id = ?, member_address = COALESCE(NULLIF(?, \'\'), member_address),
        member_email = COALESCE(NULLIF(?, \'\'), member_email),
        postal_code = COALESCE(NULLIF(?, \'\'), postal_code),
        inst_name = COALESCE(NULLIF(?, \'\'), inst_name),
        pin = COALESCE(NULLIF(?, \'\'), pin),
        member_phone = COALESCE(NULLIF(?, \'\'), member_phone),
        expire_date = ?,
        member_notes = COALESCE(NULLIF(?, \'\'), member_notes),
        last_update = ?
        WHERE member_id = ?';
    $updateStmtNoPw = $pdo->prepare($updateSqlNoPw);

    $updateSqlPw = 'UPDATE member SET
        member_name = ?, gender = ?, birth_date = COALESCE(?, birth_date),
        member_type_id = ?, member_address = COALESCE(NULLIF(?, \'\'), member_address),
        member_email = COALESCE(NULLIF(?, \'\'), member_email),
        postal_code = COALESCE(NULLIF(?, \'\'), postal_code),
        inst_name = COALESCE(NULLIF(?, \'\'), inst_name),
        pin = COALESCE(NULLIF(?, \'\'), pin),
        member_phone = COALESCE(NULLIF(?, \'\'), member_phone),
        expire_date = ?,
        member_notes = COALESCE(NULLIF(?, \'\'), member_notes),
        mpasswd = ?,
        last_update = ?
        WHERE member_id = ?';
    $updateStmtPw = $pdo->prepare($updateSqlPw);

    $counts = ['total' => count($parsedRows), 'inserted' => 0, 'updated' => 0, 'skipped' => 0, 'errors' => 0];
    $errorRows = [];

    foreach ($parsedRows as $row) {
        if (!empty($row['errors'])) {
            $counts['errors']++;
            $errorRows[] = [
                'row' => $row['row'],
                'sheet' => $row['sheet'],
                'member_id' => $row['member_id'],
                'member_name' => $row['member_name'],
                'reason' => implode('; ', $row['errors']),
            ];
            continue;
        }

        $typeId = slims_mxls_resolve_member_type_id($dbs, (string)$row['member_type_name'], $defaultTypeId, $autoCreateType, $typeCache);
        $isDup = isset($existing[strtolower($row['member_id'])]);

        try {
            if ($isDup) {
                if ($dupMode === 'skip') {
                    $counts['skipped']++;
                    continue;
                }
                $pwPlain = slims_mxls_resolve_password_plain($row, $opts);
                if ($updatePassword && $pwPlain !== null && $pwPlain !== '') {
                    $pwHash = password_hash($pwPlain, PASSWORD_BCRYPT);
                    $updateStmtPw->execute([
                        $row['member_name'],
                        $row['gender'],
                        $row['birth_date'],
                        $typeId,
                        $row['member_address'],
                        $row['member_email'],
                        $row['postal_code'],
                        $row['inst_name'],
                        $row['pin'],
                        $row['member_phone'],
                        $row['expire_date'],
                        $row['member_notes'],
                        $pwHash,
                        $today,
                        $row['member_id'],
                    ]);
                } else {
                    $updateStmtNoPw->execute([
                        $row['member_name'],
                        $row['gender'],
                        $row['birth_date'],
                        $typeId,
                        $row['member_address'],
                        $row['member_email'],
                        $row['postal_code'],
                        $row['inst_name'],
                        $row['pin'],
                        $row['member_phone'],
                        $row['expire_date'],
                        $row['member_notes'],
                        $today,
                        $row['member_id'],
                    ]);
                }
                $counts['updated']++;
            } else {
                $pwPlain = slims_mxls_resolve_password_plain($row, $opts);
                $pwHash = ($pwPlain !== null && $pwPlain !== '') ? password_hash($pwPlain, PASSWORD_BCRYPT) : null;
                $insertStmt->execute([
                    $row['member_id'],
                    $row['member_name'],
                    $row['gender'],
                    $row['birth_date'],
                    $typeId,
                    $row['member_address'] !== '' ? $row['member_address'] : null,
                    $row['member_email'] !== '' ? $row['member_email'] : null,
                    $row['postal_code'] !== '' ? $row['postal_code'] : null,
                    $row['inst_name'] !== '' ? $row['inst_name'] : null,
                    $row['pin'] !== '' ? $row['pin'] : null,
                    $row['member_phone'] !== '' ? $row['member_phone'] : null,
                    $row['member_since_date'],
                    $row['register_date'],
                    $row['expire_date'],
                    $row['member_notes'] !== '' ? $row['member_notes'] : null,
                    $pwHash,
                    $today,
                    $today,
                ]);
                if ($insertStmt->rowCount() > 0) {
                    $counts['inserted']++;
                    $existing[strtolower($row['member_id'])] = true;
                } else {
                    $counts['skipped']++;
                }
            }
        } catch (\Throwable $e) {
            $counts['errors']++;
            $errorRows[] = [
                'row' => $row['row'],
                'sheet' => $row['sheet'],
                'member_id' => $row['member_id'],
                'member_name' => $row['member_name'],
                'reason' => 'DB Error: ' . $e->getMessage(),
            ];
        }
    }

    return ['counts' => $counts, 'error_rows' => $errorRows];
}

function slims_mxls_generate_template_xlsx($dbs, string $outPath): bool
{
    $ss = new Spreadsheet();
    $sheet = $ss->getActiveSheet();
    $sheet->setTitle('Data Siswa');

    $headers = [
        'NIS',
        'NISN',
        'Nama Lengkap',
        'L/P',
        'Tanggal Lahir',
        'Kelas',
        'Tipe Anggota',
        'No HP',
        'Email',
        'Alamat',
        'Kode Pos',
        'Catatan',
    ];
    foreach ($headers as $idx => $h) {
        $col = Coordinate::stringFromColumnIndex($idx + 1);
        $sheet->setCellValue("{$col}1", $h);
        $sheet->getColumnDimension($col)->setAutoSize(true);
    }

    $headerStyle = [
        'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1D4ED8']],
        'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
    ];
    $sheet->getStyle('A1:L1')->applyFromArray($headerStyle);
    $sheet->getRowDimension(1)->setRowHeight(24);

    // Format ID, NISN, Phone, Postal Code as Text so Excel keeps leading zeros
    foreach (['A', 'B', 'H', 'K'] as $txtCol) {
        $sheet->getStyle("{$txtCol}2:{$txtCol}500")->getNumberFormat()->setFormatCode('@');
    }

    $types = slims_mxls_load_member_types($dbs);
    $defaultTypeName = !empty($types) ? $types[0]['name'] : 'Standard';

    $samples = [
        ['001234', '0081234567', 'Ahmad Fauzi', 'L', '2009-05-14', 'X IPA 1', $defaultTypeName, '081234567890', 'ahmad@contoh.sch.id', 'Jl. Merdeka No. 10', '30111', 'Contoh siswa 1'],
        ['001235', '0087654321', 'Siti Rahma', 'P', '2009-08-21', 'X IPA 2', $defaultTypeName, '085612345678', 'siti@contoh.sch.id', 'Jl. Diponegoro No. 5', '30112', 'Contoh siswa 2'],
    ];
    foreach ($samples as $rOff => $vals) {
        $rNum = $rOff + 2;
        foreach ($vals as $cOff => $v) {
            $col = Coordinate::stringFromColumnIndex($cOff + 1);
            $sheet->setCellValueExplicit("{$col}{$rNum}", (string)$v, DataType::TYPE_STRING);
        }
    }

    // Data validation dropdown for L/P
    $genderDv = $sheet->getCell('D2')->getDataValidation();
    $genderDv->setType(DataValidation::TYPE_LIST);
    $genderDv->setAllowBlank(true);
    $genderDv->setShowDropDown(true);
    $genderDv->setFormula1('"L,P"');
    $sheet->setDataValidation('D2:D500', $genderDv);

    // Data validation dropdown for Tipe Anggota from database
    if (!empty($types)) {
        $typeNames = array_slice(array_map(fn($t) => str_replace('"', '', $t['name']), $types), 0, 20);
        $listStr = implode(',', $typeNames);
        if (strlen($listStr) < 240) {
            $typeDv = $sheet->getCell('G2')->getDataValidation();
            $typeDv->setType(DataValidation::TYPE_LIST);
            $typeDv->setAllowBlank(true);
            $typeDv->setShowDropDown(true);
            $typeDv->setFormula1('"' . $listStr . '"');
            $sheet->setDataValidation('G2:G500', $typeDv);
        }
    }

    // Second sheet: Petunjuk
    $guide = $ss->createSheet();
    $guide->setTitle('Petunjuk');
    $guideLines = [
        ['Panduan Import Excel Siswa SLiMS Desktop'],
        ['1. Kolom wajib minimal: NIS (atau NISN / ID Anggota) dan Nama Lengkap.'],
        ['2. Urutan kolom bebas! Anda bahkan bisa mengupload file Excel Dapodik / Tata Usaha langsung tanpa mengubah template.'],
        ['3. Password login OPAC default siswa otomatis memakai NIS (dapat diubah siswa di OPAC → My Account → Change Password).'],
        ['4. Format tanggal yang didukung: YYYY-MM-DD, DD/MM/YYYY, DD-MM-YYYY, serial tanggal Excel, maupun "15 Januari 2009".'],
        ['5. Kolom NIS, NISN, No HP, dan Kode Pos sudah diformat Text agar angka 0 di depan tidak terpotong Excel.'],
        ['6. Jenis kelamin mendukung L / P / Laki-laki / Perempuan / 1 / 0 / 2.'],
        ['7. Hapus 2 baris contoh pada sheet "Data Siswa" sebelum mengisi data asli.'],
    ];
    foreach ($guideLines as $i => $ln) {
        $guide->setCellValue('A' . ($i + 1), $ln[0]);
    }
    $guide->getStyle('A1')->getFont()->setBold(true)->setSize(13);
    $guide->getColumnDimension('A')->setWidth(95);
    $ss->setActiveSheetIndex(0);

    $writer = IOFactory::createWriter($ss, 'Xlsx');
    $writer->save($outPath);
    return is_file($outPath) && filesize($outPath) > 0;
}

function slims_mxls_generate_error_report(array $errorRows, string $format, string $outPath): bool
{
    $fmt = strtolower($format) === 'csv' ? 'csv' : 'xlsx';
    if ($fmt === 'csv') {
        $fh = @fopen($outPath, 'wb');
        if (!$fh) {
            return false;
        }
        fwrite($fh, "\xEF\xBB\xBF");
        fputcsv($fh, ['Sheet', 'Baris', 'ID Anggota / NIS', 'Nama Siswa', 'Alasan Gagal']);
        foreach ($errorRows as $er) {
            fputcsv($fh, [
                (string)($er['sheet'] ?? ''),
                (string)($er['row'] ?? ''),
                (string)($er['member_id'] ?? ''),
                (string)($er['member_name'] ?? ''),
                (string)($er['reason'] ?? ''),
            ]);
        }
        fclose($fh);
        return is_file($outPath);
    }

    $ss = new Spreadsheet();
    $sh = $ss->getActiveSheet();
    $sh->setTitle('Laporan Error');
    $headers = ['Sheet', 'Baris', 'ID Anggota / NIS', 'Nama Siswa', 'Alasan Gagal'];
    foreach ($headers as $i => $h) {
        $col = Coordinate::stringFromColumnIndex($i + 1);
        $sh->setCellValue("{$col}1", $h);
        $sh->getColumnDimension($col)->setAutoSize(true);
    }
    $sh->getStyle('A1:E1')->getFont()->setBold(true);
    foreach ($errorRows as $rOff => $er) {
        $r = $rOff + 2;
        $sh->setCellValueExplicit("A{$r}", (string)($er['sheet'] ?? ''), DataType::TYPE_STRING);
        $sh->setCellValue("B{$r}", (int)($er['row'] ?? 0));
        $sh->setCellValueExplicit("C{$r}", (string)($er['member_id'] ?? ''), DataType::TYPE_STRING);
        $sh->setCellValueExplicit("D{$r}", (string)($er['member_name'] ?? ''), DataType::TYPE_STRING);
        $sh->setCellValueExplicit("E{$r}", (string)($er['reason'] ?? ''), DataType::TYPE_STRING);
    }
    IOFactory::createWriter($ss, 'Xlsx')->save($outPath);
    return is_file($outPath) && filesize($outPath) > 0;
}
