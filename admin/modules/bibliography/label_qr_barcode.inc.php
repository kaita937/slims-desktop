<?php
/**
 * Configuration, presets, DDC 000-900 automatic color palette,
 * and vector SVG label renderer for Label QRCode Special.
 */

if (!defined('INDEX_AUTH') || INDEX_AUTH != 1) {
    die('can not access this file directly');
}

require_once LIB . 'phpbarcode/barcode_helper.inc.php';

function slims_lqrs_get_presets(): array
{
    return [
        'a4_2col' => [
            'id' => 'a4_2col',
            'label' => 'Standar A4 2 Kolom',
            'desc' => '9.5 × 3.8 cm',
            'values' => [
                'width_cm' => 9.5,
                'height_cm' => 3.8,
                'per_row' => 2,
                'gap_x_cm' => 0.4,
                'gap_y_cm' => 0.3,
                'page_margin_cm' => 0.6,
                'qr_size_cm' => 2.1,
                'header_height_cm' => 0.7,
            ],
        ],
        'a4_3col' => [
            'id' => 'a4_3col',
            'label' => 'Kompak A4 3 Kolom',
            'desc' => '6.5 × 3.5 cm',
            'values' => [
                'width_cm' => 6.5,
                'height_cm' => 3.5,
                'per_row' => 3,
                'gap_x_cm' => 0.25,
                'gap_y_cm' => 0.25,
                'page_margin_cm' => 0.4,
                'qr_size_cm' => 1.75,
                'header_height_cm' => 0.6,
            ],
        ],
        'tj_121' => [
            'id' => 'tj_121',
            'label' => 'Tom & Jerry 121',
            'desc' => '7.5 × 3.8 cm',
            'values' => [
                'width_cm' => 7.5,
                'height_cm' => 3.8,
                'per_row' => 2,
                'gap_x_cm' => 0.3,
                'gap_y_cm' => 0.2,
                'page_margin_cm' => 0.5,
                'qr_size_cm' => 1.95,
                'header_height_cm' => 0.65,
            ],
        ],
        'wide' => [
            'id' => 'wide',
            'label' => 'Stiker Lebar',
            'desc' => '8.0 × 4.2 cm',
            'values' => [
                'width_cm' => 8.0,
                'height_cm' => 4.2,
                'per_row' => 2,
                'gap_x_cm' => 0.35,
                'gap_y_cm' => 0.3,
                'page_margin_cm' => 0.5,
                'qr_size_cm' => 2.1,
                'header_height_cm' => 0.7,
            ],
        ],
    ];
}

function slims_lqrs_get_default_ddc_colors(): array
{
    return [
        '000' => ['label' => '000 Ilmu Komputer & Karya Umum', 'bg' => '#1D4ED8', 'text' => '#FFFFFF'],
        '100' => ['label' => '100 Filsafat & Psikologi', 'bg' => '#7C3AED', 'text' => '#FFFFFF'],
        '200' => ['label' => '200 Agama', 'bg' => '#15803D', 'text' => '#FFFFFF'],
        '300' => ['label' => '300 Ilmu Sosial', 'bg' => '#D97706', 'text' => '#FFFFFF'],
        '400' => ['label' => '400 Bahasa', 'bg' => '#0891B2', 'text' => '#FFFFFF'],
        '500' => ['label' => '500 Sains & Matematika', 'bg' => '#047857', 'text' => '#FFFFFF'],
        '600' => ['label' => '600 Teknologi & Ilmu Terapan', 'bg' => '#B91C1C', 'text' => '#FFFFFF'],
        '700' => ['label' => '700 Kesenian & Olahraga', 'bg' => '#DB2777', 'text' => '#FFFFFF'],
        '800' => ['label' => '800 Sastra', 'bg' => '#4F46E5', 'text' => '#FFFFFF'],
        '900' => ['label' => '900 Sejarah & Geografi', 'bg' => '#78350F', 'text' => '#FFFFFF'],
        'ref' => ['label' => 'REF Koleksi Referensi', 'bg' => '#0F766E', 'text' => '#FFFFFF'],
        'other' => ['label' => 'Lainnya / Belum Ada DDC', 'bg' => '#475569', 'text' => '#FFFFFF'],
    ];
}

function slims_lqrs_get_default_config(): array
{
    return [
        // Bagian 1: Ukuran Label & Tata Letak Halaman
        'width_cm' => 8.0,
        'height_cm' => 4.2,
        'per_row' => 2,
        'gap_x_cm' => 0.35,
        'gap_y_cm' => 0.3,
        'page_margin_cm' => 0.5,
        'border_width_px' => 1,
        'border_radius_px' => 4,
        'border_color' => '#334155',
        'divider_style' => 'dashed', // dashed | solid | none
        'max_print' => 50,

        // Bagian 2: QR Code & Barcode 1D
        'code_mode' => 'mix', // qr | barcode | mix
        'code_position' => 'left', // left | right
        'qr_payload' => 'item_code', // item_code | opac_url | both
        'qr_size_cm' => 2.1,
        'qr_ecc' => 'M', // L | M | Q | H
        'barcode_encoding' => 'code128', // code128 | code39 | ean13
        'barcode_orientation' => 'vertical', // horizontal | vertical
        'barcode_height_cm' => 1.0,
        'code_color' => '#0F172A',

        // Bagian 3: Header, Logo & Teks Label
        'header_text' => '', // blank = SLiMS library_name
        'subheader_text' => '',
        'header_height_cm' => 0.7,
        'header_font_pt' => 9.5,
        'call_number_font_pt' => 12.0,
        'title_max_chars' => 44,
        'font_family' => 'Arial, Helvetica, sans-serif',
        'call_number_align' => 'center', // left | center | right
        'call_number_offset_mm' => 0,
        'show_header' => 1,
        'show_logo' => 1,
        'show_item_code' => 1,
        'show_title' => 1,
        'show_coll_type' => 0,

        // Bagian 4: Warna Klasifikasi Otomatis DDC 000-900
        'ddc_color_enabled' => 1,
        'ddc_color_placement' => 'header', // header | side_band | header_and_band | border
        'ddc_colors' => slims_lqrs_get_default_ddc_colors(),
    ];
}

function slims_lqrs_sanitize_hex(string $raw, string $fallback = '#000000'): string
{
    $clean = strtoupper(trim($raw));
    if (preg_match('/^#[0-9A-F]{6}$/', $clean)) {
        return $clean;
    }
    if (preg_match('/^[0-9A-F]{6}$/', $clean)) {
        return '#' . $clean;
    }
    if (preg_match('/^#?([0-9A-F])([0-9A-F])([0-9A-F])$/', $clean, $m)) {
        return '#' . $m[1] . $m[1] . $m[2] . $m[2] . $m[3] . $m[3];
    }
    return strtoupper($fallback);
}

function slims_lqrs_clamp_float($val, float $min, float $max, float $default): float
{
    if (!is_numeric($val)) return $default;
    $f = (float)$val;
    return max($min, min($max, round($f, 2)));
}

function slims_lqrs_sanitize_config(array $input, ?array $base = null): array
{
    $cfg = $base ?: slims_lqrs_get_default_config();
    $defColors = slims_lqrs_get_default_ddc_colors();

    $cfg['width_cm'] = slims_lqrs_clamp_float($input['width_cm'] ?? $cfg['width_cm'], 3.5, 20.0, 8.0);
    $cfg['height_cm'] = slims_lqrs_clamp_float($input['height_cm'] ?? $cfg['height_cm'], 2.0, 12.0, 4.2);
    $cfg['per_row'] = max(1, min(6, (int)($input['per_row'] ?? $cfg['per_row'])));
    $cfg['gap_x_cm'] = slims_lqrs_clamp_float($input['gap_x_cm'] ?? $cfg['gap_x_cm'], 0.0, 3.0, 0.35);
    $cfg['gap_y_cm'] = slims_lqrs_clamp_float($input['gap_y_cm'] ?? $cfg['gap_y_cm'], 0.0, 3.0, 0.3);
    $cfg['page_margin_cm'] = slims_lqrs_clamp_float($input['page_margin_cm'] ?? $cfg['page_margin_cm'], 0.0, 3.0, 0.5);
    $cfg['border_width_px'] = max(0, min(6, (int)($input['border_width_px'] ?? $cfg['border_width_px'])));
    $cfg['border_radius_px'] = max(0, min(20, (int)($input['border_radius_px'] ?? $cfg['border_radius_px'])));
    $cfg['border_color'] = slims_lqrs_sanitize_hex((string)($input['border_color'] ?? $cfg['border_color']), '#334155');
    $cfg['divider_style'] = in_array($input['divider_style'] ?? '', ['dashed', 'solid', 'none'], true)
        ? $input['divider_style']
        : $cfg['divider_style'];
    $cfg['max_print'] = max(10, min(200, (int)($input['max_print'] ?? $cfg['max_print'])));

    $cfg['code_mode'] = in_array($input['code_mode'] ?? '', ['qr', 'barcode', 'mix'], true)
        ? $input['code_mode']
        : $cfg['code_mode'];
    $cfg['code_position'] = in_array($input['code_position'] ?? '', ['left', 'right'], true)
        ? $input['code_position']
        : $cfg['code_position'];
    $cfg['qr_payload'] = in_array($input['qr_payload'] ?? '', ['item_code', 'opac_url', 'both'], true)
        ? $input['qr_payload']
        : $cfg['qr_payload'];
    $cfg['qr_size_cm'] = slims_lqrs_clamp_float($input['qr_size_cm'] ?? $cfg['qr_size_cm'], 1.0, 4.5, 2.1);
    $cfg['qr_ecc'] = in_array(strtoupper((string)($input['qr_ecc'] ?? '')), ['L', 'M', 'Q', 'H'], true)
        ? strtoupper((string)$input['qr_ecc'])
        : $cfg['qr_ecc'];
    $cfg['barcode_encoding'] = slims_normalize_barcode_encoding((string)($input['barcode_encoding'] ?? $cfg['barcode_encoding']));
    $cfg['barcode_orientation'] = in_array($input['barcode_orientation'] ?? '', ['horizontal', 'vertical'], true)
        ? $input['barcode_orientation']
        : $cfg['barcode_orientation'];
    $cfg['barcode_height_cm'] = slims_lqrs_clamp_float($input['barcode_height_cm'] ?? $cfg['barcode_height_cm'], 0.6, 3.2, 1.0);
    $cfg['code_color'] = slims_lqrs_sanitize_hex((string)($input['code_color'] ?? $cfg['code_color']), '#0F172A');

    $cfg['header_text'] = substr(trim(strip_tags((string)($input['header_text'] ?? $cfg['header_text']))), 0, 80);
    $cfg['subheader_text'] = substr(trim(strip_tags((string)($input['subheader_text'] ?? $cfg['subheader_text']))), 0, 80);
    $cfg['header_height_cm'] = slims_lqrs_clamp_float($input['header_height_cm'] ?? $cfg['header_height_cm'], 0.4, 2.0, 0.7);
    $cfg['header_font_pt'] = slims_lqrs_clamp_float($input['header_font_pt'] ?? $cfg['header_font_pt'], 6.0, 18.0, 9.5);
    $cfg['call_number_font_pt'] = slims_lqrs_clamp_float($input['call_number_font_pt'] ?? $cfg['call_number_font_pt'], 7.0, 26.0, 12.0);
    $cfg['title_max_chars'] = max(0, min(120, (int)($input['title_max_chars'] ?? $cfg['title_max_chars'])));
    $allowedFonts = [
        'Arial, Helvetica, sans-serif',
        "'Trebuchet MS', Arial, sans-serif",
        "Verdana, Geneva, sans-serif",
        "'Segoe UI', Tahoma, sans-serif",
        "'Courier New', Courier, monospace",
        "Georgia, 'Times New Roman', serif",
    ];
    $cfg['font_family'] = in_array($input['font_family'] ?? '', $allowedFonts, true)
        ? $input['font_family']
        : $cfg['font_family'];
    $cfg['call_number_align'] = in_array($input['call_number_align'] ?? '', ['left', 'center', 'right'], true)
        ? $input['call_number_align']
        : $cfg['call_number_align'];
    $cfg['call_number_offset_mm'] = max(-15, min(15, (int)($input['call_number_offset_mm'] ?? $cfg['call_number_offset_mm'])));

    foreach (['show_header', 'show_logo', 'show_item_code', 'show_title', 'show_coll_type', 'ddc_color_enabled'] as $boolKey) {
        if (array_key_exists($boolKey, $input)) {
            $cfg[$boolKey] = !empty($input[$boolKey]) ? 1 : 0;
        }
    }

    $cfg['ddc_color_placement'] = in_array($input['ddc_color_placement'] ?? '', ['header', 'side_band', 'header_and_band', 'border'], true)
        ? $input['ddc_color_placement']
        : $cfg['ddc_color_placement'];

    if (!isset($cfg['ddc_colors']) || !is_array($cfg['ddc_colors'])) {
        $cfg['ddc_colors'] = $defColors;
    }
    foreach ($defColors as $clsKey => $meta) {
        $curBg = $cfg['ddc_colors'][$clsKey]['bg'] ?? $meta['bg'];
        $curTxt = $cfg['ddc_colors'][$clsKey]['text'] ?? $meta['text'];
        if (isset($input['ddc_colors'][$clsKey]) && is_array($input['ddc_colors'][$clsKey])) {
            $curBg = $input['ddc_colors'][$clsKey]['bg'] ?? $curBg;
            $curTxt = $input['ddc_colors'][$clsKey]['text'] ?? $curTxt;
        }
        $cfg['ddc_colors'][$clsKey] = [
            'label' => $meta['label'],
            'bg' => slims_lqrs_sanitize_hex((string)$curBg, $meta['bg']),
            'text' => slims_lqrs_sanitize_hex((string)$curTxt, $meta['text']),
        ];
    }

    return $cfg;
}

function slims_lqrs_load_config($dbs): array
{
    $defaults = slims_lqrs_get_default_config();
    if (!$dbs) return $defaults;

    $q = @$dbs->query("SELECT setting_value FROM setting WHERE setting_name = 'label_qr_special_settings' LIMIT 1");
    if ($q && $q->num_rows > 0) {
        $row = $q->fetch_row();
        $raw = (string)($row[0] ?? '');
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
            return slims_lqrs_sanitize_config($decoded, $defaults);
        }
    }
    return $defaults;
}

function slims_lqrs_save_config($dbs, array $cfg): bool
{
    if (!$dbs) return false;
    $clean = slims_lqrs_sanitize_config($cfg, slims_lqrs_get_default_config());
    $json = json_encode($clean, JSON_UNESCAPED_UNICODE);
    if ($json === false) return false;

    $name = 'label_qr_special_settings';
    $sql = "INSERT INTO setting (setting_name, setting_value) VALUES (?, ?)
            ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)";
    if ($stmt = @$dbs->prepare($sql)) {
        $stmt->bind_param('ss', $name, $json);
        $ok = $stmt->execute();
        $stmt->close();
        return (bool)$ok;
    }
    return false;
}

function slims_lqrs_get_ddc_class_key(string $classification, string $callNumber = '', string $collType = ''): string
{
    $cls = trim($classification);
    $cn = trim($callNumber);
    $ct = trim($collType);
    // Prioritize REF/Reference before numeric DDC so "Ref 030" / "R 030" / Reference items use the REF color
    $refPattern = '/^(?:REFERENSI|REFERENCE|REF(?=$|[\s.\-\/\d])|R(?=$|[\s.\-\/]|\d{3}\b))/i';
    if (($cn !== '' && preg_match($refPattern, $cn))
        || ($cls !== '' && preg_match($refPattern, $cls))
        || ($ct !== '' && stripos($ct, 'ref') !== false)) {
        return 'ref';
    }
    $src = $cls !== '' ? $cls : $cn;
    if (preg_match('/(\d)\d{2}/', $src, $m)) {
        return $m[1] . '00';
    }
    return 'other';
}

function slims_lqrs_get_ddc_color(string $classification, string $callNumber, array $cfg, string $collType = ''): array
{
    $key = slims_lqrs_get_ddc_class_key($classification, $callNumber, $collType);
    $colors = $cfg['ddc_colors'] ?? slims_lqrs_get_default_ddc_colors();
    $entry = $colors[$key] ?? ($colors['other'] ?? ['bg' => '#475569', 'text' => '#FFFFFF', 'label' => 'Lainnya']);
    return [
        'class_key' => $key,
        'bg' => slims_lqrs_sanitize_hex((string)($entry['bg'] ?? '#475569'), '#475569'),
        'text' => slims_lqrs_sanitize_hex((string)($entry['text'] ?? '#FFFFFF'), '#FFFFFF'),
        'label' => (string)($entry['label'] ?? $key),
    ];
}

function slims_lqrs_split_call_number(string $callNumber): array
{
    $clean = trim($callNumber);
    if ($clean === '') return ['-'];
    $parts = preg_split('/\s+/', $clean) ?: [$clean];
    return array_values(array_filter($parts, fn($p) => $p !== ''));
}

function slims_lqrs_build_qr_payload(array $row, array $cfg, string $opacBaseUrl): string
{
    $itemCode = trim((string)($row['item_code'] ?? ''));
    $callNumber = trim((string)($row['call_number'] ?? ''));
    $biblioId = (int)($row['biblio_id'] ?? 0);
    $mode = $cfg['qr_payload'] ?? 'item_code';

    if ($mode === 'opac_url' && $biblioId > 0) {
        return rtrim($opacBaseUrl, '/') . '/index.php?p=show_detail&id=' . $biblioId;
    }
    if ($mode === 'both') {
        $parts = array_filter([$itemCode, $callNumber], fn($v) => $v !== '');
        return !empty($parts) ? implode(' | ', $parts) : ('BIB-' . $biblioId);
    }
    return $itemCode !== '' ? $itemCode : ($callNumber !== '' ? $callNumber : ('BIB-' . $biblioId));
}

function slims_lqrs_get_opac_base_url(): string
{
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || ((int)($_SERVER['SERVER_PORT'] ?? 80) === 443);
    $scheme = $isHttps ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? '127.0.0.1';
    $swb = defined('SWB') ? SWB : '/';
    return $scheme . '://' . $host . rtrim($swb, '/');
}

function slims_lqrs_get_library_logo_url(): string
{
    global $sysconf;
    $logo = trim((string)($sysconf['logo_image'] ?? ''));
    if ($logo !== '' && defined('IMGBS') && file_exists(IMGBS . 'default' . DS . $logo)) {
        return (defined('SWB') ? SWB : '/') . 'images/default/' . rawurlencode($logo);
    }
    return '';
}

function slims_lqrs_render_label_html(array $row, array $cfg, string $opacBaseUrl, string $logoUrl = ''): string
{
    global $sysconf;

    $title = trim((string)($row['title'] ?? ''));
    $callNumber = trim((string)($row['call_number'] ?? ''));
    $classification = trim((string)($row['classification'] ?? ''));
    $itemCode = trim((string)($row['item_code'] ?? ''));
    $collType = trim((string)($row['coll_type_name'] ?? ''));

    $headerTitle = trim((string)($cfg['header_text'] ?? ''));
    if ($headerTitle === '') {
        $headerTitle = trim((string)($sysconf['library_name'] ?? 'PERPUSTAKAAN'));
    }
    $subheader = trim((string)($cfg['subheader_text'] ?? ''));

    $ddcColor = slims_lqrs_get_ddc_color($classification, $callNumber, $cfg, $collType);
    $useColor = !empty($cfg['ddc_color_enabled']);
    $placement = (string)($cfg['ddc_color_placement'] ?? 'header');

    $headerBg = ($useColor && in_array($placement, ['header', 'header_and_band'], true)) ? $ddcColor['bg'] : '#1E293B';
    $headerText = ($useColor && in_array($placement, ['header', 'header_and_band'], true)) ? $ddcColor['text'] : '#FFFFFF';
    $borderColor = ($useColor && $placement === 'border') ? $ddcColor['bg'] : $cfg['border_color'];
    $borderWidth = ($useColor && $placement === 'border') ? max(2, (int)$cfg['border_width_px']) : (int)$cfg['border_width_px'];
    $showSideBand = $useColor && in_array($placement, ['side_band', 'header_and_band'], true);

    $codeMode = (string)($cfg['code_mode'] ?? 'mix');
    $codePos = (string)($cfg['code_position'] ?? 'left');
    $bcOrient = (string)($cfg['barcode_orientation'] ?? 'vertical');
    $dividerCss = ($cfg['divider_style'] === 'none')
        ? 'none'
        : ('1px ' . $cfg['divider_style'] . ' #94A3B8');

    $qrPayload = slims_lqrs_build_qr_payload($row, $cfg, $opacBaseUrl);
    $qrSizePx = max(72, (int)round(((float)$cfg['qr_size_cm']) * 44));
    $qrSvg = '';
    if (in_array($codeMode, ['qr', 'mix'], true)) {
        $qrSvg = slims_generate_qrcode_svg($qrPayload, $qrSizePx, (string)$cfg['qr_ecc'], (string)$cfg['code_color']);
    }

    $bcCode = $itemCode !== '' ? $itemCode : ($callNumber !== '' ? $callNumber : 'ITEM001');
    $bcSvg = '';
    if (in_array($codeMode, ['barcode', 'mix'], true)) {
        $bcHeightPx = max(24, (int)round(((float)$cfg['barcode_height_cm']) * 36));
        $bcSvg = slims_generate_barcode_svg($bcCode, (string)$cfg['barcode_encoding'], [
            'barHeight' => $bcHeightPx,
            'factor' => 1.35,
            'foreColor' => (string)$cfg['code_color'],
            'drawText' => true,
            'fontSize' => 9,
        ]);
    }

    $displayTitle = $title;
    $maxChars = (int)($cfg['title_max_chars'] ?? 44);
    if ($maxChars > 0 && mb_strlen($displayTitle, 'UTF-8') > $maxChars) {
        $displayTitle = mb_substr($displayTitle, 0, $maxChars, 'UTF-8') . '...';
    }

    $cnLines = slims_lqrs_split_call_number($callNumber);
    $cnHtml = '';
    foreach ($cnLines as $ln) {
        $cnHtml .= '<div>' . htmlspecialchars($ln, ENT_QUOTES, 'UTF-8') . '</div>';
    }

    $qrBlock = '';
    if ($qrSvg !== '') {
        $qrW = htmlspecialchars((string)$cfg['qr_size_cm'], ENT_QUOTES, 'UTF-8');
        $qrBlock  = '<div class="lqrs-code-cell lqrs-qr-cell" style="width:' . $qrW . 'cm;">';
        $qrBlock .= '<div class="lqrs-qr-svg">' . $qrSvg . '</div>';
        if (!empty($cfg['show_item_code']) && $itemCode !== '' && $codeMode === 'qr') {
            $qrBlock .= '<div class="lqrs-item-code">' . htmlspecialchars($itemCode, ENT_QUOTES, 'UTF-8') . '</div>';
        }
        $qrBlock .= '</div>';
    }

    $bcBlock = '';
    if ($bcSvg !== '') {
        if ($bcOrient === 'vertical') {
            $bcBlock  = '<div class="lqrs-code-cell lqrs-bc-cell lqrs-bc-vertical">';
            $bcBlock .= '<div class="lqrs-bc-rotator">' . $bcSvg . '</div>';
            $bcBlock .= '</div>';
        } else {
            $bcBlock  = '<div class="lqrs-code-cell lqrs-bc-cell lqrs-bc-horizontal">';
            $bcBlock .= '<div class="lqrs-bc-svg">' . $bcSvg . '</div>';
            $bcBlock .= '</div>';
        }
    }

    $cnStyle = sprintf(
        'text-align:%s; font-size:%spt; transform:translateX(%dmm);',
        htmlspecialchars((string)$cfg['call_number_align'], ENT_QUOTES, 'UTF-8'),
        htmlspecialchars((string)$cfg['call_number_font_pt'], ENT_QUOTES, 'UTF-8'),
        (int)$cfg['call_number_offset_mm']
    );

    $centerBlock  = '<div class="lqrs-center-cell">';
    $centerBlock .= '<div class="lqrs-cn-wrap" style="' . $cnStyle . '">' . $cnHtml . '</div>';
    if (!empty($cfg['show_coll_type']) && $collType !== '') {
        $centerBlock .= '<div class="lqrs-coll-type">' . htmlspecialchars($collType, ENT_QUOTES, 'UTF-8') . '</div>';
    }
    if (!empty($cfg['show_item_code']) && $itemCode !== '' && $codeMode === 'mix') {
        $centerBlock .= '<div class="lqrs-item-code">' . htmlspecialchars($itemCode, ENT_QUOTES, 'UTF-8') . '</div>';
    }
    $centerBlock .= '</div>';

    // Assemble body slots based on code_mode, code_position, and barcode orientation
    $bodyHtml = '';
    if ($codeMode === 'mix') {
        if ($bcOrient === 'vertical') {
            $leftSlot = $codePos === 'left' ? $qrBlock : $bcBlock;
            $rightSlot = $codePos === 'left' ? $bcBlock : $qrBlock;
            $bodyHtml = '<div class="lqrs-body-row">'
                . '<div class="lqrs-slot lqrs-slot-left" style="border-right:' . $dividerCss . ';">' . $leftSlot . '</div>'
                . $centerBlock
                . '<div class="lqrs-slot lqrs-slot-right" style="border-left:' . $dividerCss . ';">' . $rightSlot . '</div>'
                . '</div>';
        } else {
            // Horizontal barcode spans below the QR + Call Number row for clean legibility
            $qrSlot = '<div class="lqrs-slot" style="' . ($codePos === 'left' ? ('border-right:' . $dividerCss . ';') : ('border-left:' . $dividerCss . ';')) . '">' . $qrBlock . '</div>';
            $topRow = $codePos === 'left' ? ($qrSlot . $centerBlock) : ($centerBlock . $qrSlot);
            $bodyHtml = '<div class="lqrs-body-row">' . $topRow . '</div>'
                . '<div class="lqrs-bc-bottom-strip" style="border-top:' . $dividerCss . ';">' . $bcBlock . '</div>';
        }
    } elseif ($codeMode === 'qr') {
        $qrSlot = '<div class="lqrs-slot" style="' . ($codePos === 'left' ? ('border-right:' . $dividerCss . ';') : ('border-left:' . $dividerCss . ';')) . '">' . $qrBlock . '</div>';
        $bodyHtml = '<div class="lqrs-body-row">' . ($codePos === 'left' ? ($qrSlot . $centerBlock) : ($centerBlock . $qrSlot)) . '</div>';
    } else {
        // Barcode 1D only
        if ($bcOrient === 'vertical') {
            $bcSlot = '<div class="lqrs-slot" style="' . ($codePos === 'left' ? ('border-right:' . $dividerCss . ';') : ('border-left:' . $dividerCss . ';')) . '">' . $bcBlock . '</div>';
            $bodyHtml = '<div class="lqrs-body-row">' . ($codePos === 'left' ? ($bcSlot . $centerBlock) : ($centerBlock . $bcSlot)) . '</div>';
        } else {
            $bodyHtml = '<div class="lqrs-body-row">' . $centerBlock . '</div>'
                . '<div class="lqrs-bc-bottom-strip" style="border-top:' . $dividerCss . ';">' . $bcBlock . '</div>';
        }
    }

    $cardStyle = sprintf(
        'width:%scm; height:%scm; border:%dpx solid %s; border-radius:%dpx; font-family:%s;',
        $cfg['width_cm'],
        $cfg['height_cm'],
        $borderWidth,
        htmlspecialchars($borderColor, ENT_QUOTES, 'UTF-8'),
        (int)$cfg['border_radius_px'],
        htmlspecialchars((string)$cfg['font_family'], ENT_QUOTES, 'UTF-8')
    );

    $html = '<div class="lqrs-card" data-code-pos="' . htmlspecialchars($codePos, ENT_QUOTES, 'UTF-8') . '" style="' . $cardStyle . '">';
    if ($showSideBand) {
        $html .= '<div class="lqrs-side-band" style="background:' . htmlspecialchars($ddcColor['bg'], ENT_QUOTES, 'UTF-8') . ';"></div>';
    }
    $html .= '<div class="lqrs-inner">';

    if (!empty($cfg['show_header'])) {
        $html .= '<div class="lqrs-header" style="height:' . $cfg['header_height_cm'] . 'cm; background:' . htmlspecialchars($headerBg, ENT_QUOTES, 'UTF-8') . '; color:' . htmlspecialchars($headerText, ENT_QUOTES, 'UTF-8') . ';">';
        if (!empty($cfg['show_logo']) && $logoUrl !== '') {
            $html .= '<img class="lqrs-logo" src="' . htmlspecialchars($logoUrl, ENT_QUOTES, 'UTF-8') . '" alt="logo" />';
        }
        $html .= '<div class="lqrs-header-texts">';
        $html .= '<div class="lqrs-header-title" style="font-size:' . $cfg['header_font_pt'] . 'pt;">' . htmlspecialchars($headerTitle, ENT_QUOTES, 'UTF-8') . '</div>';
        if ($subheader !== '') {
            $html .= '<div class="lqrs-header-sub">' . htmlspecialchars($subheader, ENT_QUOTES, 'UTF-8') . '</div>';
        }
        $html .= '</div></div>';
    }

    $html .= $bodyHtml;

    if (!empty($cfg['show_title']) && $displayTitle !== '') {
        $html .= '<div class="lqrs-footer-title">' . htmlspecialchars($displayTitle, ENT_QUOTES, 'UTF-8') . '</div>';
    }

    $html .= '</div></div>';
    return $html;
}

function slims_lqrs_get_print_css(array $cfg): string
{
    $perRow = max(1, (int)$cfg['per_row']);
    $gapX = (float)$cfg['gap_x_cm'];
    $gapY = (float)$cfg['gap_y_cm'];
    $margin = (float)$cfg['page_margin_cm'];

    return <<<CSS
* { box-sizing: border-box; -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; color-adjust: exact !important; }
@page { margin: {$margin}cm; }
body { margin: 0; padding: {$margin}cm; background: #f1f5f9; font-family: Arial, Helvetica, sans-serif; color: #0f172a; }
.lqrs-toolbar { background: #0f172a; color: #f8fafc; padding: 10px 14px; border-radius: 8px; margin-bottom: 12px; display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px; font-size: 13px; }
.lqrs-toolbar button { border: none; border-radius: 5px; padding: 6px 12px; font-weight: 600; cursor: pointer; font-size: 12px; }
.lqrs-btn-print { background: #16a34a; color: #fff; }
.lqrs-btn-flip { background: #334155; color: #e2e8f0; }
.lqrs-btn-flip.active { background: #0284c7; color: #fff; }
.lqrs-tip { background: #fef3c7; border: 1px solid #f59e0b; color: #78350f; padding: 7px 12px; border-radius: 6px; margin-bottom: 14px; font-size: 12px; }
.lqrs-grid { display: grid; grid-template-columns: repeat({$perRow}, max-content); column-gap: {$gapX}cm; row-gap: {$gapY}cm; align-items: start; }
.lqrs-card { display: flex; background: #ffffff; overflow: hidden; break-inside: avoid; page-break-inside: avoid; }
.lqrs-side-band { width: 0.22cm; flex-shrink: 0; }
.lqrs-inner { flex: 1; min-width: 0; display: flex; flex-direction: column; height: 100%; }
.lqrs-header { display: flex; align-items: center; justify-content: center; gap: 5px; padding: 2px 6px; flex-shrink: 0; overflow: hidden; }
.lqrs-logo { max-height: 82%; max-width: 0.65cm; object-fit: contain; background: #fff; border-radius: 2px; padding: 1px; }
.lqrs-header-texts { min-width: 0; text-align: center; line-height: 1.05; }
.lqrs-header-title { font-weight: 700; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.lqrs-header-sub { font-size: 6.5pt; opacity: 0.92; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.lqrs-body-row { flex: 1; min-height: 0; display: flex; align-items: stretch; }
.lqrs-body-row.flipped { flex-direction: row-reverse; }
.lqrs-slot { display: flex; align-items: center; justify-content: center; padding: 2px; flex-shrink: 0; }
.lqrs-qr-cell { display: flex; flex-direction: column; align-items: center; justify-content: center; padding: 2px; }
.lqrs-qr-svg svg { width: 100%; height: auto; max-height: 2.1cm; display: block; }
.lqrs-bc-vertical { width: 0.95cm; display: flex; align-items: center; justify-content: center; overflow: hidden; flex-shrink: 0; }
.lqrs-bc-rotator { transform: rotate(-90deg); transform-origin: center center; display: flex; align-items: center; justify-content: center; width: 2.35cm; height: 0.75cm; flex-shrink: 0; }
.lqrs-bc-rotator svg { width: 100%; height: 100%; display: block; }
.lqrs-bc-bottom-strip { padding: 1px 4px 2px; text-align: center; flex-shrink: 0; background: #fff; }
.lqrs-bc-horizontal svg { max-width: 96%; width: auto; height: 0.72cm; display: block; margin: 0 auto; }
.lqrs-center-cell { flex: 1; min-width: 0; display: flex; flex-direction: column; align-items: center; justify-content: center; padding: 2px 4px; overflow: hidden; }
.lqrs-cn-wrap { width: 100%; font-weight: 800; line-height: 1.12; word-break: break-word; }
.lqrs-item-code { font-size: 6.5pt; font-weight: 700; color: #334155; margin-top: 2px; letter-spacing: 0.3px; text-align: center; }
.lqrs-coll-type { font-size: 6pt; color: #475569; margin-top: 1px; text-transform: uppercase; text-align: center; }
.lqrs-footer-title { font-size: 6.2pt; padding: 2px 5px; border-top: 1px solid #cbd5e1; color: #334155; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; text-align: center; flex-shrink: 0; background: #f8fafc; }
@media print {
  body { background: #fff; padding: 0; }
  .no-print { display: none !important; }
}
CSS;
}

function slims_lqrs_build_print_document(array $rows, array $cfg, string $opacBaseUrl, string $logoUrl = ''): string
{
    $css = slims_lqrs_get_print_css($cfg);
    $cards = '';
    foreach ($rows as $row) {
        $cards .= slims_lqrs_render_label_html($row, $cfg, $opacBaseUrl, $logoUrl) . "\n";
    }
    $count = count($rows);
    $w = htmlspecialchars((string)$cfg['width_cm'], ENT_QUOTES, 'UTF-8');
    $h = htmlspecialchars((string)$cfg['height_cm'], ENT_QUOTES, 'UTF-8');
    $pos = (string)($cfg['code_position'] ?? 'left');
    $leftCls = $pos === 'left' ? 'lqrs-btn-flip active' : 'lqrs-btn-flip';
    $rightCls = $pos === 'right' ? 'lqrs-btn-flip active' : 'lqrs-btn-flip';

    return <<<HTML
<!doctype html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Cetak Label QRCode Special ({$count} label)</title>
  <style>{$css}</style>
</head>
<body>
  <div class="lqrs-toolbar no-print">
    <div><strong>Label QRCode Special</strong> — {$count} label ({$w} &times; {$h} cm)</div>
    <div style="display:flex; gap:6px; flex-wrap:wrap;">
      <button type="button" id="btnFlipLeft" class="{$leftCls}" onclick="setFlip(false)">&#9664; Kode di Kiri</button>
      <button type="button" id="btnFlipRight" class="{$rightCls}" onclick="setFlip(true)">Kode di Kanan &#9654;</button>
      <button type="button" class="lqrs-btn-print" onclick="window.print()">Cetak Sekarang</button>
    </div>
  </div>
  <div class="lqrs-tip no-print">
    <strong>Tips Cetak Presisi:</strong> Di dialog print browser/Windows, centang <strong>Background graphics</strong> (Grafis latar) agar warna DDC tampil, dan atur <strong>Scale = 100%</strong> agar ukuran sentimeter akurat.
  </div>
  <div class="lqrs-grid">
    {$cards}
  </div>
  <script>
    var lqrsInitialPos = '{$pos}';
    function setFlip(flipRight) {
      var shouldFlip = flipRight !== (lqrsInitialPos === 'right');
      var rows = document.querySelectorAll('.lqrs-body-row');
      for (var i = 0; i < rows.length; i++) {
        rows[i].classList.toggle('flipped', shouldFlip);
      }
      document.getElementById('btnFlipLeft').classList.toggle('active', !flipRight);
      document.getElementById('btnFlipRight').classList.toggle('active', flipRight);
    }
  </script>
</body>
</html>
HTML;
}
