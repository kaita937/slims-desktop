<?php
/**
 * Generate desktop/assets/icon.png (256x256) and desktop/assets/icon.ico (multi-size PNG-encoded ICO)
 * from SLiMS logo assets using PHP GD.
 */

$root = dirname(__DIR__, 2);
$assetsDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'assets';
if (!is_dir($assetsDir)) {
    mkdir($assetsDir, 0777, true);
}

$candidates = [
    $root . '/template/default/assets/images/logo-big.png',
    $root . '/admin/admin_template/default/media/logo.png',
    $root . '/images/slims-splash.png',
];

$sourcePath = null;
foreach ($candidates as $candidate) {
    if (file_exists($candidate)) {
        $sourcePath = $candidate;
        break;
    }
}

if ($sourcePath === null) {
    fwrite(STDERR, "No source logo image found.\n");
    exit(1);
}

$src = @imagecreatefrompng($sourcePath);
if (!$src) {
    fwrite(STDERR, "Failed to load PNG: {$sourcePath}\n");
    exit(1);
}

$srcW = imagesx($src);
$srcH = imagesy($src);

function renderIconSize($src, int $srcW, int $srcH, int $size): string
{
    $canvas = imagecreatetruecolor($size, $size);
    imagealphablending($canvas, false);
    imagesavealpha($canvas, true);
    $transparent = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
    imagefilledrectangle($canvas, 0, 0, $size, $size, $transparent);

    // Draw rounded square dark-slate background so the logo pops on both light and dark taskbars
    imagealphablending($canvas, true);
    $bg = imagecolorallocatealpha($canvas, 15, 23, 42, 0); // #0f172a
    $accent = imagecolorallocatealpha($canvas, 14, 165, 233, 0); // #0ea5e9
    $radius = max(2, (int)round($size * 0.18));
    $pad = 0;

    // Rounded rect helper using filled rects + ellipses
    imagefilledrectangle($canvas, $pad + $radius, $pad, $size - $pad - $radius - 1, $size - $pad - 1, $bg);
    imagefilledrectangle($canvas, $pad, $pad + $radius, $size - $pad - 1, $size - $pad - $radius - 1, $bg);
    $d = $radius * 2;
    imagefilledellipse($canvas, $pad + $radius, $pad + $radius, $d, $d, $bg);
    imagefilledellipse($canvas, $size - $pad - $radius - 1, $pad + $radius, $d, $d, $bg);
    imagefilledellipse($canvas, $pad + $radius, $size - $pad - $radius - 1, $d, $d, $bg);
    imagefilledellipse($canvas, $size - $pad - $radius - 1, $size - $pad - $radius - 1, $d, $d, $bg);

    // Thin bottom accent bar
    $barH = max(2, (int)round($size * 0.055));
    imagefilledrectangle($canvas, $pad + $radius, $size - $barH - max(1, (int)round($size * 0.04)), $size - $pad - $radius - 1, $size - max(1, (int)round($size * 0.04)), $accent);

    // Fit source logo with padding
    $inner = (int)round($size * 0.72);
    $scale = min($inner / $srcW, $inner / $srcH);
    $dstW = max(1, (int)round($srcW * $scale));
    $dstH = max(1, (int)round($srcH * $scale));
    $dstX = (int)round(($size - $dstW) / 2);
    $dstY = (int)round(($size - $dstH) / 2) - (int)round($size * 0.02);

    imagecopyresampled($canvas, $src, $dstX, $dstY, 0, 0, $dstW, $dstH, $srcW, $srcH);

    ob_start();
    imagepng($canvas, null, 9);
    $pngData = ob_get_clean();
    imagedestroy($canvas);

    return $pngData;
}

$sizes = [16, 32, 48, 256];
$pngBlobs = [];
foreach ($sizes as $s) {
    $pngBlobs[$s] = renderIconSize($src, $srcW, $srcH, $s);
}
imagedestroy($src);

$iconPngPath = $assetsDir . DIRECTORY_SEPARATOR . 'icon.png';
file_put_contents($iconPngPath, $pngBlobs[256]);

// Write valid ICO container with PNG payloads
$iconIcoPath = $assetsDir . DIRECTORY_SEPARATOR . 'icon.ico';
$count = count($sizes);
$header = pack('vvv', 0, 1, $count); // Reserved=0, Type=1 (ICO), Count
$entries = '';
$data = '';
$offset = 6 + ($count * 16);

foreach ($sizes as $s) {
    $blob = $pngBlobs[$s];
    $len = strlen($blob);
    $dim = ($s >= 256) ? 0 : $s;
    // Width, Height, ColorCount, Reserved, Planes, BitCount, BytesInRes, ImageOffset
    $entries .= pack('CCCCvvVV', $dim, $dim, 0, 0, 1, 32, $len, $offset);
    $data .= $blob;
    $offset += $len;
}

file_put_contents($iconIcoPath, $header . $entries . $data);

echo "Generated icon from: {$sourcePath}\n";
echo "PNG: {$iconPngPath} (" . filesize($iconPngPath) . " bytes)\n";
echo "ICO: {$iconIcoPath} (" . filesize($iconIcoPath) . " bytes)\n";
