<?php
/**
 * Ensures generated cover images, member avatars, and sample PDF attachments exist
 * inside SLIMS_DATA_DIR/storage when the expanded dummy dataset has been loaded.
 */

if (!defined('INDEX_AUTH') || INDEX_AUTH != 1) {
    die('can not access this file directly');
}

function slims_desktop_create_book_cover(string $destPath, string $title, string $author, array $bgRgb, array $accentRgb): void
{
    if (file_exists($destPath) || !function_exists('imagecreatetruecolor')) {
        return;
    }

    $w = 320;
    $h = 460;
    $img = imagecreatetruecolor($w, $h);
    $bg = imagecolorallocate($img, $bgRgb[0], $bgRgb[1], $bgRgb[2]);
    $accent = imagecolorallocate($img, $accentRgb[0], $accentRgb[1], $accentRgb[2]);
    $white = imagecolorallocate($img, 248, 250, 252);
    $muted = imagecolorallocate($img, 203, 213, 225);

    imagefilledrectangle($img, 0, 0, $w, $h, $bg);
    imagefilledrectangle($img, 0, 0, 22, $h, $accent);
    imagefilledrectangle($img, 22, 75, $w, 81, $accent);
    imagefilledrectangle($img, 40, $h - 70, $w - 28, $h - 66, $accent);

    $lines = explode("\n", wordwrap($title, 18, "\n"));
    $y = 125;
    foreach (array_slice($lines, 0, 5) as $line) {
        imagestring($img, 5, 42, $y, $line, $white);
        $y += 28;
    }

    imagestring($img, 4, 42, $h - 52, substr($author, 0, 28), $muted);
    imagestring($img, 2, 42, 36, 'KOLEKSI PERPUSTAKAAN', $muted);

    imagejpeg($img, $destPath, 90);
    imagedestroy($img);
}

function slims_desktop_create_member_avatar(string $destPath, string $initials, string $label, array $bgRgb): void
{
    if (file_exists($destPath) || !function_exists('imagecreatetruecolor')) {
        return;
    }

    $size = 240;
    $img = imagecreatetruecolor($size, $size);
    $bg = imagecolorallocate($img, $bgRgb[0], $bgRgb[1], $bgRgb[2]);
    $ring = imagecolorallocate($img, 255, 255, 255);
    $circleBg = imagecolorallocate($img, max(0, $bgRgb[0] - 25), max(0, $bgRgb[1] - 25), max(0, $bgRgb[2] - 25));

    imagefilledrectangle($img, 0, 0, $size, $size, $bg);
    imagefilledellipse($img, 120, 102, 130, 130, $circleBg);
    imageellipse($img, 120, 102, 130, 130, $ring);
    imagestring($img, 5, 106, 94, $initials, $ring);
    imagestring($img, 3, 24, 198, $label, $ring);

    imagepng($img, $destPath);
    imagedestroy($img);
}

function slims_desktop_create_sample_pdf(string $destPath, string $title, string $subtitle, array $sections, string $tempDir): void
{
    if (file_exists($destPath) || !class_exists('\\Mpdf\\Mpdf')) {
        return;
    }

    $mpdfTemp = rtrim($tempDir, "\\/") . DIRECTORY_SEPARATOR . 'mpdf';
    if (!is_dir($mpdfTemp)) {
        @mkdir($mpdfTemp, 0777, true);
    }

    $mpdf = new \Mpdf\Mpdf(['tempDir' => $mpdfTemp]);
    $html = '<div style="font-family: sans-serif; line-height: 1.6;">'
        . '<h1 style="color:#0f172a; border-bottom:2px solid #0ea5e9; padding-bottom:8px;">' . htmlspecialchars($title) . '</h1>'
        . '<p style="color:#475569; font-size:12pt;"><em>' . htmlspecialchars($subtitle) . '</em></p>';

    foreach ($sections as $heading => $body) {
        $html .= '<h3 style="color:#0369a1; margin-top:18px;">' . htmlspecialchars($heading) . '</h3>'
            . '<p style="text-align:justify;">' . htmlspecialchars($body) . '</p>';
    }
    $html .= '<hr><p style="font-size:9pt; color:#64748b;">Dokumen sampel otomatis untuk pengujian fitur Digital Repository & PDF Viewer SLiMS Desktop.</p></div>';

    $mpdf->WriteHTML($html);
    $mpdf->Output($destPath, \Mpdf\Output\Destination::FILE);
}

function slims_desktop_ensure_sample_assets($db): void
{
    global $sysconf;
    if (!$db || !defined('IMGBS') || !defined('REPOBS') || !defined('DS')) {
        return;
    }

    try {
        $hasSampleDocs = false;
        $hasSampleMembers = false;
        $hasSampleFiles = false;

        if ($res = @$db->query("SELECT 1 FROM `biblio` WHERE `biblio_id` = 16 AND `image` = 'laskar_pelangi.jpg' LIMIT 1")) {
            $hasSampleDocs = $res->num_rows > 0;
            $res->free();
        }
        if ($res = @$db->query("SELECT 1 FROM `member` WHERE `member_id` = 'M0001' AND `member_image` = 'member_m0001.png' LIMIT 1")) {
            $hasSampleMembers = $res->num_rows > 0;
            $res->free();
        }
        if ($res = @$db->query("SELECT 1 FROM `files` WHERE `file_id` IN (1, 2) AND `file_name` IN ('cathedral-bazaar.pdf', 'panduan-algoritma-python.pdf') LIMIT 1")) {
            $hasSampleFiles = $res->num_rows > 0;
            $res->free();
        }

        if ($hasSampleDocs) {
            $docsDir = IMGBS . 'docs' . DS;
            if (!is_dir($docsDir)) @mkdir($docsDir, 0777, true);
            slims_desktop_create_book_cover($docsDir . 'laskar_pelangi.jpg', 'Laskar Pelangi', 'Andrea Hirata', [30, 58, 138], [245, 158, 11]);
            slims_desktop_create_book_cover($docsDir . 'bumi_manusia.jpg', 'Bumi Manusia', 'Pramoedya Ananta Toer', [127, 29, 29], [251, 191, 36]);
            slims_desktop_create_book_cover($docsDir . 'algoritma_python.jpg', 'Algoritma & Pemrograman Python', 'Rinaldi Munir', [15, 23, 42], [14, 165, 233]);
            slims_desktop_create_book_cover($docsDir . 'ilmu_perpustakaan.jpg', 'Pengantar Ilmu Perpustakaan Modern', 'Sulistyo Basuki', [6, 78, 59], [52, 211, 153]);
            slims_desktop_create_book_cover($docsDir . 'jurnal_ti.jpg', 'Jurnal Teknologi Informasi Nusantara', 'Vol. 12 No. 3 (2026)', [49, 46, 129], [167, 139, 250]);
        }

        if ($hasSampleMembers) {
            $personsDir = IMGBS . 'persons' . DS;
            if (!is_dir($personsDir)) @mkdir($personsDir, 0777, true);
            $avatars = [
                ['member_m0001.png', 'BS', 'M0001 - Budi Santoso', [37, 99, 235]],
                ['member_m0002.png', 'SR', 'M0002 - Siti Rahmawati', [219, 39, 119]],
                ['member_m0003.png', 'AW', 'M0003 - Andi Wijaya', [5, 150, 105]],
                ['member_m0004.png', 'DL', 'M0004 - Dewi Lestari', [124, 58, 237]],
                ['member_m0005.png', 'RP', 'M0005 - Rizky Pratama', [217, 119, 6]],
                ['member_m0006.png', 'NK', 'M0006 - Nadia Kusuma', [71, 85, 105]],
            ];
            foreach ($avatars as [$file, $init, $lbl, $rgb]) {
                slims_desktop_create_member_avatar($personsDir . $file, $init, $lbl, $rgb);
            }
        }

        if ($hasSampleFiles) {
            $repoDir = REPOBS;
            if (!is_dir($repoDir)) @mkdir($repoDir, 0777, true);
            $tempDir = $sysconf['temp_dir'] ?? sys_get_temp_dir();

            slims_desktop_create_sample_pdf(
                $repoDir . 'cathedral-bazaar.pdf',
                'The Cathedral and the Bazaar (Ringkasan Edisi Uji)',
                'Eric S. Raymond — Lampiran Digital Koleksi SLiMS Desktop',
                [
                    '1. Pendahuluan' => 'Dokumen PDF ini dibuat otomatis untuk memverifikasi fungsi PDF.js Viewer dan pengunduhan berkas digital pada modul Bibliography serta OPAC di SLiMS Desktop.',
                    '2. Model Katedral vs Bazaar' => 'Dalam pengembangan perangkat lunak terbuka, rilis yang cepat dan keterlibatan komunitas pengguna membantu menemukan serta memperbaiki kutu (bug) dengan lebih efektif.',
                    '3. Pengujian di SLiMS' => 'Anda dapat membuka dokumen ini langsung melalui tombol lampiran di detail judul OPAC, mencetaknya, atau mengunduhnya ke komputer.'
                ],
                $tempDir
            );

            slims_desktop_create_sample_pdf(
                $repoDir . 'panduan-algoritma-python.pdf',
                'Modul Praktikum: Algoritma & Pemrograman Python',
                'Rinaldi Munir — Materi Digital Pendamping Kuliah',
                [
                    'Bab 1: Pengenalan Algoritma' => 'Algoritma adalah urutan langkah logis yang terstruktur untuk menyelesaikan suatu persoalan komputasi secara tepat dan efisien.',
                    'Bab 2: Struktur Data Dasar' => 'Python menyediakan struktur data bawaan seperti list, tuple, dictionary, dan set yang memudahkan pengolahan koleksi data di perpustakaan digital.',
                    'Bab 3: Latihan Pencarian Katalog' => 'Gunakan contoh buku ini untuk menguji pencarian kata kunci "Python" pada OPAC dan pencatatan statistik unduhan dokumen.'
                ],
                $tempDir
            );
        }
    } catch (\Throwable $e) {
        // Keep full indexing resilient even if image/PDF generation fails
    }
}
