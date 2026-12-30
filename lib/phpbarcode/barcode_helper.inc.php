<?php
/**
 * Shared server-side Barcode (PNG/SVG via Zend_Barcode) & QR Code (SVG via BaconQrCode)
 * helper for SLiMS Desktop & Web. Generates PNG files synchronously into IMGBS/barcodes
 * to eliminate iframe AJAX race conditions and broken 404 barcode images.
 */

if (!defined('INDEX_AUTH') || INDEX_AUTH != 1) {
    die('can not access this file directly');
}

function slims_ensure_zend_include_path(): void
{
    if (!defined('LIB')) return;
    $current = get_include_path();
    $libPath = rtrim(LIB, "\\/");
    $parts = explode(PATH_SEPARATOR, $current);
    if (!in_array($libPath, $parts, true)) {
        set_include_path($libPath . PATH_SEPARATOR . $current);
    }
    require_once LIB . 'Zend/Barcode.php';
}

function slims_sanitize_barcode_code(string $raw): string
{
    $code = trim($raw);
    $code = str_replace([' ', '/', '\/', '\\'], '_', $code);
    $code = str_replace([':', ',', '*', '@'], '', $code);
    return $code;
}

function slims_get_barcode_dir(): string
{
    $base = defined('IMGBS') ? IMGBS : (dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'images' . DIRECTORY_SEPARATOR);
    $ds = defined('DS') ? DS : DIRECTORY_SEPARATOR;
    $dir = rtrim($base, "\\/") . $ds . 'barcodes' . $ds;
    if (!is_dir($dir)) {
        @mkdir($dir, 0777, true);
    }
    return $dir;
}

function slims_hex_to_rgb(string $hex, array $fallback = [0, 0, 0]): array
{
    $clean = ltrim(trim($hex), '#');
    if (strlen($clean) === 3) {
        $clean = $clean[0] . $clean[0] . $clean[1] . $clean[1] . $clean[2] . $clean[2];
    }
    if (!preg_match('/^[0-9a-fA-F]{6}$/', $clean)) {
        return $fallback;
    }
    return [
        hexdec(substr($clean, 0, 2)),
        hexdec(substr($clean, 2, 2)),
        hexdec(substr($clean, 4, 2)),
    ];
}

function slims_normalize_barcode_encoding(string $encoding): string
{
    $enc = strtolower(trim($encoding));
    $allowed = ['code128', 'code39', 'code25', 'code25interleaved', 'ean13', 'ean8', 'ean5', 'ean2', 'upca', 'upce', 'identcode', 'leitcode', 'itf14'];
    return in_array($enc, $allowed, true) ? $enc : 'code128';
}

/**
 * Generates a PNG barcode file synchronously into IMGBS/barcodes/{code}.png.
 * Returns the full output path on success, or null on failure.
 */
function slims_generate_barcode_png(
    string $rawCode,
    string $encoding = 'code128',
    int $scale = 2,
    bool $force = false,
    string $mode = 'png'
): ?string {
    $code = slims_sanitize_barcode_code($rawCode);
    if ($code === '') {
        return null;
    }

    $safeMode = strtolower(trim($mode));
    if (!in_array($safeMode, ['png', 'jpeg', 'gif'], true)) {
        $safeMode = 'png';
    }
    $scale = max(1, min(6, $scale));
    $barcodeDir = slims_get_barcode_dir();
    $fileName = $barcodeDir . $code . '.' . $safeMode;

    if (!$force && file_exists($fileName) && filesize($fileName) > 0) {
        return $fileName;
    }

    try {
        slims_ensure_zend_include_path();
        $fontPath = realpath(__DIR__ . '/DejaVuSans.ttf');
        $options = [
            'text' => urldecode($code),
            'factor' => $scale,
            'fontSize' => 8,
        ];
        if ($fontPath !== false) {
            $options['font'] = $fontPath;
        }

        $safeEncoding = slims_normalize_barcode_encoding($encoding);
        // Fall back to code128 if the requested encoding rejects the code format (e.g. non-numeric for ean13)
        try {
            $renderer = Zend_Barcode::factory($safeEncoding, 'image', $options, []);
            $imgResource = $renderer->draw();
        } catch (\Throwable $inner) {
            if ($safeEncoding === 'code128') {
                throw $inner;
            }
            $renderer = Zend_Barcode::factory('code128', 'image', $options, []);
            $imgResource = $renderer->draw();
        }

        $fn = 'image' . $safeMode;
        if (!function_exists($fn)) {
            return null;
        }
        $saved = @$fn($imgResource, $fileName);
        if ($imgResource && (is_resource($imgResource) || $imgResource instanceof \GdImage)) {
            @imagedestroy($imgResource);
        }

        return ($saved && file_exists($fileName) && filesize($fileName) > 0) ? $fileName : null;
    } catch (\Throwable $e) {
        return null;
    }
}

/**
 * Generates an inline vector SVG 1D barcode via Zend_Barcode SVG renderer.
 */
function slims_generate_barcode_svg(string $rawCode, string $encoding = 'code128', array $opts = []): string
{
    $code = trim($rawCode);
    if ($code === '') {
        return '';
    }

    try {
        slims_ensure_zend_include_path();
        $barHeight = max(20, min(140, (int)($opts['barHeight'] ?? 52)));
        $factor = max(1, min(4, (float)($opts['factor'] ?? 1.5)));
        $drawText = array_key_exists('drawText', $opts) ? (bool)$opts['drawText'] : true;
        $foreColor = trim((string)($opts['foreColor'] ?? '#000000'));
        [$fr, $fg, $fb] = slims_hex_to_rgb($foreColor, [0, 0, 0]);
        // Zend_Barcode ObjectAbstract accepts int 0..16777125 (typo in Zend for 0xFFFFFF) and avoids PHP 8.3 hexdec('#...') deprecation
        $foreColorInt = min(16777125, max(0, ($fr << 16) | ($fg << 8) | $fb));
        $fontPath = realpath(__DIR__ . '/DejaVuSans.ttf');

        $barcodeOpts = [
            'text' => $code,
            'barHeight' => $barHeight,
            'factor' => $factor,
            'foreColor' => $foreColorInt,
            'drawText' => $drawText,
            'fontSize' => max(6, min(16, (int)($opts['fontSize'] ?? 9))),
            'withQuietZones' => true,
        ];
        if ($fontPath !== false) {
            $barcodeOpts['font'] = $fontPath;
        }

        $safeEncoding = slims_normalize_barcode_encoding($encoding);
        try {
            $renderer = Zend_Barcode::factory($safeEncoding, 'svg', $barcodeOpts, ['drawText' => $drawText]);
            $dom = $renderer->draw();
        } catch (\Throwable $inner) {
            if ($safeEncoding === 'code128') {
                throw $inner;
            }
            $renderer = Zend_Barcode::factory('code128', 'svg', $barcodeOpts, ['drawText' => $drawText]);
            $dom = $renderer->draw();
        }

        if ($dom instanceof \DOMDocument && $dom->documentElement) {
            $root = $dom->documentElement;
            if (!$root->hasAttribute('viewBox')) {
                $w = (float)$root->getAttribute('width');
                $h = (float)$root->getAttribute('height');
                if ($w > 0 && $h > 0) {
                    $root->setAttribute('viewBox', '0 0 ' . $w . ' ' . $h);
                    $root->setAttribute('preserveAspectRatio', 'xMidYMid meet');
                }
            }
            $svg = $dom->saveXML($root);
            return is_string($svg) ? $svg : '';
        }
    } catch (\Throwable $e) {
        return '';
    }

    return '';
}

/**
 * Generates an inline vector SVG QR Code via bundled BaconQrCode SvgImageBackEnd.
 */
function slims_generate_qrcode_svg(
    string $payload,
    int $sizePx = 180,
    string $eccLevel = 'M',
    string $hexColor = '#000000'
): string {
    $content = trim($payload);
    if ($content === '') {
        return '';
    }

    try {
        if (!class_exists(\BaconQrCode\Writer::class)) {
            return '';
        }

        $sizePx = max(60, min(600, $sizePx));
        [$r, $g, $b] = slims_hex_to_rgb($hexColor, [0, 0, 0]);
        $eccMap = [
            'L' => \BaconQrCode\Common\ErrorCorrectionLevel::L(),
            'M' => \BaconQrCode\Common\ErrorCorrectionLevel::M(),
            'Q' => \BaconQrCode\Common\ErrorCorrectionLevel::Q(),
            'H' => \BaconQrCode\Common\ErrorCorrectionLevel::H(),
        ];
        $eccKey = strtoupper(trim($eccLevel));
        $ecc = $eccMap[$eccKey] ?? \BaconQrCode\Common\ErrorCorrectionLevel::M();

        $fill = \BaconQrCode\Renderer\RendererStyle\Fill::uniformColor(
            new \BaconQrCode\Renderer\Color\Rgb(255, 255, 255),
            new \BaconQrCode\Renderer\Color\Rgb($r, $g, $b)
        );
        $renderer = new \BaconQrCode\Renderer\ImageRenderer(
            new \BaconQrCode\Renderer\RendererStyle\RendererStyle($sizePx, 1, null, null, $fill),
            new \BaconQrCode\Renderer\Image\SvgImageBackEnd()
        );
        $writer = new \BaconQrCode\Writer($renderer);
        $svg = $writer->writeString($content, 'UTF-8', $ecc);
        $svg = preg_replace('/^\s*<\?xml[^>]*\?>\s*/i', '', $svg);
        return is_string($svg) ? trim($svg) : '';
    } catch (\Throwable $e) {
        return '';
    }
}
