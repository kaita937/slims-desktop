<?php
/**
 * Label QRCode Special — Combined Label, QR Code (Vector SVG), 1D Barcode (Vector SVG),
 * Automatic DDC 000-900 Color Coding, Real-Time cm Simulation & Sticker Presets.
 */

define('INDEX_AUTH', '1');
define('DB_ACCESS', 'fa');

require '../../../sysconfig.inc.php';
require LIB . 'ip_based_access.inc.php';
do_checkIP('smc');
do_checkIP('smc-bibliography');
require SB . 'admin/default/session.inc.php';
require SB . 'admin/default/session_check.inc.php';
require MDLBS . 'bibliography/label_qr_barcode.inc.php';

$can_read = utility::havePrivilege('bibliography', 'r');
$can_write = utility::havePrivilege('bibliography', 'w');
if (!$can_read) {
    die('<div class="errorBox">' . __('You are not authorized to view this section') . '</div>');
}

if (!isset($_SESSION['lqrs_queue']) || !is_array($_SESSION['lqrs_queue'])) {
    $_SESSION['lqrs_queue'] = [];
}

$cfg = slims_lqrs_load_config($dbs);
$presets = slims_lqrs_get_presets();
$selfUrl = MWB . 'bibliography/label_qr_barcode.php';
$maxPrint = max(10, (int)($cfg['max_print'] ?? 50));

// -----------------------------------------------------------------------------
// JSON / Action Handlers
// -----------------------------------------------------------------------------
$action = strtolower(trim((string)($_REQUEST['action'] ?? '')));

if ($action === 'quick_toggle' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json; charset=utf-8');
    $raw = file_get_contents('php://input');
    $payload = json_decode((string)$raw, true);
    if (!is_array($payload)) $payload = $_POST;

    $allowedPatch = [];
    foreach (['code_mode', 'code_position', 'barcode_orientation'] as $k) {
        if (isset($payload[$k])) $allowedPatch[$k] = $payload[$k];
    }
    $nextCfg = slims_lqrs_sanitize_config($allowedPatch, $cfg);
    $ok = slims_lqrs_save_config($dbs, $nextCfg);
    echo json_encode(['ok' => $ok, 'config' => $nextCfg], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($action === 'save_settings' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json; charset=utf-8');
    $raw = file_get_contents('php://input');
    $payload = json_decode((string)$raw, true);
    if (!is_array($payload)) $payload = $_POST;

    // Normalize checkboxes (explicit 0/1 from JSON or form)
    $nextCfg = slims_lqrs_sanitize_config($payload, $cfg);
    $ok = slims_lqrs_save_config($dbs, $nextCfg);
    echo json_encode([
        'ok' => $ok,
        'message' => $ok ? 'Pengaturan Label QRCode Special berhasil disimpan.' : 'Gagal menyimpan pengaturan.',
        'config' => $nextCfg,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($action === 'reset_settings' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json; charset=utf-8');
    $defCfg = slims_lqrs_get_default_config();
    $ok = slims_lqrs_save_config($dbs, $defCfg);
    echo json_encode([
        'ok' => $ok,
        'message' => $ok ? 'Pengaturan dikembalikan ke standar awal.' : 'Gagal mereset pengaturan.',
        'config' => $defCfg,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($action === 'queue_add' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json; charset=utf-8');
    $ids = $_POST['itemID'] ?? [];
    if (!is_array($ids)) $ids = [$ids];
    $added = 0;
    $limitReached = false;
    foreach ($ids as $idRaw) {
        $id = (int)$idRaw;
        if ($id <= 0) continue;
        if (isset($_SESSION['lqrs_queue'][$id])) continue;
        if (count($_SESSION['lqrs_queue']) >= $maxPrint) {
            $limitReached = true;
            break;
        }
        $_SESSION['lqrs_queue'][$id] = $id;
        $added++;
    }
    $count = count($_SESSION['lqrs_queue']);
    echo json_encode([
        'ok' => true,
        'added' => $added,
        'count' => $count,
        'limit_reached' => $limitReached,
        'message' => $limitReached
            ? "Batas maksimum {$maxPrint} label tercapai ({$added} ditambahkan)."
            : "{$added} eksemplar ditambahkan ke antrian cetak (total: {$count}).",
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($action === 'clear') {
    $_SESSION['lqrs_queue'] = [];
    if (!empty($_GET['ajax'])) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => true, 'count' => 0]);
        exit;
    }
    echo '<script type="text/javascript">top.$(\'#lqrsQueueCount\').text(\'0\');</script>';
    utility::jsToastr('Label QRCode Special', 'Antrian cetak berhasil dikosongkan.', 'success');
    exit;
}

if ($action === 'print') {
    $queueIds = array_values(array_filter(array_map('intval', $_SESSION['lqrs_queue']), fn($v) => $v > 0));
    if (empty($queueIds)) {
        utility::jsToastr('Label QRCode Special', 'Belum ada eksemplar dalam antrian cetak.', 'error');
        exit;
    }

    $idList = implode(',', $queueIds);
    $sql = "SELECT i.item_id, i.item_code, i.biblio_id,
                   IF(TRIM(COALESCE(i.call_number, '')) <> '', i.call_number, b.call_number) AS call_number,
                   b.title, b.classification, ct.coll_type_name
            FROM item AS i
            INNER JOIN biblio AS b ON b.biblio_id = i.biblio_id
            LEFT JOIN mst_coll_type AS ct ON ct.coll_type_id = i.coll_type_id
            WHERE i.item_id IN ({$idList})
            ORDER BY FIELD(i.item_id, {$idList})";

    $rows = [];
    if ($res = $dbs->query($sql)) {
        while ($r = $res->fetch_assoc()) {
            $rows[] = $r;
        }
        $res->free();
    }

    if (empty($rows)) {
        utility::jsToastr('Label QRCode Special', 'Data eksemplar tidak ditemukan untuk dicetak.', 'error');
        exit;
    }

    $opacBase = slims_lqrs_get_opac_base_url();
    $logoUrl = slims_lqrs_get_library_logo_url();
    $html = slims_lqrs_build_print_document($rows, $cfg, $opacBase, $logoUrl);

    $unameSafe = strtolower(preg_replace('/[^a-zA-Z0-9_-]/', '_', (string)($_SESSION['uname'] ?? 'admin')));
    $printFileName = 'label_qr_special_print_' . $unameSafe . '.html';
    $written = @file_put_contents(UPLOAD . $printFileName, $html);

    if ($written !== false) {
        $_SESSION['lqrs_queue'] = [];
        $printUrl = SWB . FLS . '/' . $printFileName . '?v=' . date('YmdHis');
        echo '<script type="text/javascript">
          if (parent && parent.$) { parent.$("#lqrsQueueCount").text("0"); }
          if (top && top.$ && top.$.colorbox) {
            top.$.colorbox({href: ' . json_encode($printUrl) . ', iframe: true, width: "92%", height: (top.window.innerHeight - 100), title: "Cetak Label QRCode Special"});
          } else {
            window.open(' . json_encode($printUrl) . ', "_blank");
          }
        </script>';
    } else {
        utility::jsToastr('Label QRCode Special', 'Gagal menulis file pratinjau cetak di folder storage/files.', 'error');
    }
    exit;
}

// -----------------------------------------------------------------------------
// VIEW: SETTINGS + REAL-TIME SIMULATION
// -----------------------------------------------------------------------------
$view = strtolower(trim((string)($_GET['view'] ?? 'list')));
if ($view === 'settings') {
    $libName = trim((string)($sysconf['library_name'] ?? 'Perpustakaan'));
    $logoUrl = slims_lqrs_get_library_logo_url();
    $opacBase = slims_lqrs_get_opac_base_url();

    // Generate crisp real sample SVGs for the live preview simulation
    $sampleQr1 = slims_generate_qrcode_svg('SLM000101', 160, (string)$cfg['qr_ecc'], (string)$cfg['code_color']);
    $sampleQr2 = slims_generate_qrcode_svg('SLM000102', 160, (string)$cfg['qr_ecc'], (string)$cfg['code_color']);
    $sampleBc1 = slims_generate_barcode_svg('SLM000101', (string)$cfg['barcode_encoding'], ['barHeight' => 42, 'factor' => 1.3, 'foreColor' => (string)$cfg['code_color'], 'drawText' => true, 'fontSize' => 9]);
    $sampleBc2 = slims_generate_barcode_svg('SLM000102', (string)$cfg['barcode_encoding'], ['barHeight' => 42, 'factor' => 1.3, 'foreColor' => (string)$cfg['code_color'], 'drawText' => true, 'fontSize' => 9]);
    ?>
    <style>
      .lqrs-sim-stage { background:#f8fafc; border:1px solid #cbd5e1; border-radius:8px; padding:26px 18px 20px; overflow-x:auto; }
      .lqrs-sim-pair { display:flex; flex-wrap:nowrap; align-items:flex-start; justify-content:center; position:relative; padding-top:16px; padding-bottom:14px; }
      .lqrs-sim-card { display:flex; background:#fff; position:relative; overflow:visible; box-shadow:0 2px 6px rgba(15,23,42,.08); }
      .lqrs-sim-inner { flex:1; min-width:0; display:flex; flex-direction:column; height:100%; overflow:hidden; }
      .lqrs-sim-header { display:flex; align-items:center; justify-content:center; gap:5px; padding:2px 6px; overflow:hidden; flex-shrink:0; }
      .lqrs-sim-logo { max-height:80%; max-width:0.6cm; object-fit:contain; background:#fff; border-radius:2px; padding:1px; }
      .lqrs-sim-body { flex:1; min-height:0; display:flex; align-items:stretch; }
      .lqrs-sim-slot { display:flex; align-items:center; justify-content:center; padding:2px; flex-shrink:0; }
      .lqrs-sim-qr svg { width:100%; height:auto; max-height:2.1cm; display:block; }
      .lqrs-sim-bc-vert { width:0.95cm; display:flex; align-items:center; justify-content:center; overflow:hidden; flex-shrink:0; }
      .lqrs-sim-bc-vert .rot { transform:rotate(-90deg); transform-origin:center center; width:2.35cm; height:0.75cm; display:flex; align-items:center; justify-content:center; flex-shrink:0; }
      .lqrs-sim-bc-vert svg { width:100%; height:100%; display:block; }
      .lqrs-sim-bc-horiz { padding:2px 4px; text-align:center; background:#fff; }
      .lqrs-sim-bc-horiz svg { max-width:95%; width:auto; height:0.68cm; display:block; margin:0 auto; }
      .lqrs-sim-center { flex:1; min-width:0; display:flex; flex-direction:column; align-items:center; justify-content:center; padding:2px 4px; }
      .lqrs-sim-cn { width:100%; font-weight:800; line-height:1.12; }
      .lqrs-sim-footer { font-size:6pt; text-align:center; border-top:1px solid #cbd5e1; padding:2px 4px; background:#f8fafc; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; flex-shrink:0; }
      .lqrs-dim-tag { display:none; position:absolute; font-size:10px; font-weight:700; padding:1px 4px; border-radius:3px; color:#fff; white-space:nowrap; z-index:20; pointer-events:none; }
      .show-dims .lqrs-dim-tag { display:block; }
      .show-dims .lqrs-dim-w { top:-18px; left:50%; transform:translateX(-50%); background:#dc2626; }
      .show-dims .lqrs-dim-h { top:50%; left:-44px; transform:translateY(-50%); background:#dc2626; }
      .show-dims .lqrs-dim-hdr { top:2px; right:-54px; background:#2563eb; }
      .show-dims .lqrs-dim-code { bottom:-18px; left:4px; background:#0d9488; }
      .show-dims .lqrs-dim-cn { bottom:-18px; left:50%; transform:translateX(-50%); background:#7c3aed; }
      .show-dims .lqrs-dim-gap { top:50%; left:50%; transform:translate(-50%,-50%); background:#ea580c; }
      .lqrs-sim-gapbox { position:relative; flex-shrink:0; align-self:stretch; }
      .lqrs-ddc-row td { vertical-align:middle; padding:5px 8px; }
    </style>

    <div class="menuBox">
      <div class="menuBoxInner printIcon">
        <div class="per_title d-flex flex-wrap align-items-center justify-content-between">
          <h2>Pengaturan Label QRCode Special</h2>
          <a href="<?php echo $selfUrl; ?>" class="btn btn-sm btn-outline-secondary">&larr; Kembali ke Daftar Cetak Label</a>
        </div>
      </div>
    </div>

    <div class="container-fluid px-3 pb-4">
      <!-- Real-Time Simulation Card -->
      <div class="card mb-3 shadow-sm">
        <div class="card-header bg-white d-flex flex-wrap align-items-center justify-content-between" style="gap:8px;">
          <div>
            <strong>Pratinjau &amp; Simulasi Ukuran Label (Real-Time)</strong>
            <div class="small text-muted" id="simSummaryBadges"></div>
          </div>
          <div class="d-flex flex-wrap align-items-center" style="gap:6px;">
            <label class="mb-0 small mr-2"><input type="checkbox" id="toggleDimLines" checked> Garis &amp; Angka Ukuran</label>
            <button type="button" class="btn btn-sm btn-outline-primary" id="simFlipLeft">&#9664; Kode di Kiri</button>
            <button type="button" class="btn btn-sm btn-outline-primary" id="simFlipRight">Kode di Kanan &#9654;</button>
          </div>
        </div>
        <div class="card-body">
          <div class="lqrs-sim-stage show-dims" id="lqrsSimStage">
            <div class="lqrs-sim-pair" id="lqrsSimPair"></div>
            <div class="d-flex flex-wrap justify-content-center mt-2 small" style="gap:10px;">
              <span><span class="badge" style="background:#dc2626;color:#fff;">&nbsp;&nbsp;</span> Total Label (cm)</span>
              <span><span class="badge" style="background:#0d9488;color:#fff;">&nbsp;&nbsp;</span> Kolom Kode</span>
              <span><span class="badge" style="background:#7c3aed;color:#fff;">&nbsp;&nbsp;</span> Call Number</span>
              <span><span class="badge" style="background:#ea580c;color:#fff;">&nbsp;&nbsp;</span> Jarak Antar Label</span>
              <span><span class="badge" style="background:#2563eb;color:#fff;">&nbsp;&nbsp;</span> Tinggi Header</span>
            </div>
          </div>

          <div class="mt-3">
            <div class="small font-weight-bold text-secondary mb-1">Preset Cepat Ukuran Kertas / Stiker:</div>
            <div class="d-flex flex-wrap" style="gap:6px;">
              <?php foreach ($presets as $p): ?>
                <button type="button" class="btn btn-sm btn-outline-dark lqrs-preset-btn"
                        data-preset='<?php echo htmlspecialchars(json_encode($p['values']), ENT_QUOTES, 'UTF-8'); ?>'>
                  <?php echo htmlspecialchars($p['label'], ENT_QUOTES, 'UTF-8'); ?>
                  <span class="text-muted">(<?php echo htmlspecialchars($p['desc'], ENT_QUOTES, 'UTF-8'); ?>)</span>
                </button>
              <?php endforeach; ?>
            </div>
          </div>
        </div>
      </div>

      <form id="lqrsSettingsForm">
        <!-- Bagian 1 -->
        <div class="card mb-3">
          <div class="card-header font-weight-bold">Bagian 1 — Ukuran Label &amp; Tata Letak Halaman</div>
          <div class="card-body row">
            <div class="col-md-2 mb-2"><label class="small mb-0">Lebar Label (cm)</label><input type="number" step="0.1" min="3.5" max="20" name="width_cm" class="form-control form-control-sm lqrs-in" value="<?php echo $cfg['width_cm']; ?>"></div>
            <div class="col-md-2 mb-2"><label class="small mb-0">Tinggi Label (cm)</label><input type="number" step="0.1" min="2.0" max="12" name="height_cm" class="form-control form-control-sm lqrs-in" value="<?php echo $cfg['height_cm']; ?>"></div>
            <div class="col-md-2 mb-2"><label class="small mb-0">Label / Baris</label><input type="number" min="1" max="6" name="per_row" class="form-control form-control-sm lqrs-in" value="<?php echo $cfg['per_row']; ?>"></div>
            <div class="col-md-2 mb-2"><label class="small mb-0">Jarak Kanan (cm)</label><input type="number" step="0.05" min="0" max="3" name="gap_x_cm" class="form-control form-control-sm lqrs-in" value="<?php echo $cfg['gap_x_cm']; ?>"></div>
            <div class="col-md-2 mb-2"><label class="small mb-0">Jarak Bawah (cm)</label><input type="number" step="0.05" min="0" max="3" name="gap_y_cm" class="form-control form-control-sm lqrs-in" value="<?php echo $cfg['gap_y_cm']; ?>"></div>
            <div class="col-md-2 mb-2"><label class="small mb-0">Margin Kertas (cm)</label><input type="number" step="0.1" min="0" max="3" name="page_margin_cm" class="form-control form-control-sm lqrs-in" value="<?php echo $cfg['page_margin_cm']; ?>"></div>
            <div class="col-md-2 mb-2"><label class="small mb-0">Tebal Garis Tepi (px)</label><input type="number" min="0" max="6" name="border_width_px" class="form-control form-control-sm lqrs-in" value="<?php echo $cfg['border_width_px']; ?>"></div>
            <div class="col-md-2 mb-2"><label class="small mb-0">Sudut Membulat (px)</label><input type="number" min="0" max="20" name="border_radius_px" class="form-control form-control-sm lqrs-in" value="<?php echo $cfg['border_radius_px']; ?>"></div>
            <div class="col-md-2 mb-2"><label class="small mb-0">Warna Garis Tepi</label><input type="color" name="border_color" class="form-control form-control-sm lqrs-in p-1" value="<?php echo htmlspecialchars($cfg['border_color']); ?>"></div>
            <div class="col-md-3 mb-2">
              <label class="small mb-0">Garis Pemisah Kode</label>
              <select name="divider_style" class="form-control form-control-sm lqrs-in">
                <option value="dashed" <?php echo $cfg['divider_style'] === 'dashed' ? 'selected' : ''; ?>>Putus-putus (Dashed)</option>
                <option value="solid" <?php echo $cfg['divider_style'] === 'solid' ? 'selected' : ''; ?>>Lurus (Solid)</option>
                <option value="none" <?php echo $cfg['divider_style'] === 'none' ? 'selected' : ''; ?>>Tanpa Garis</option>
              </select>
            </div>
            <div class="col-md-3 mb-2"><label class="small mb-0">Maks. Antrian Cetak</label><input type="number" min="10" max="200" name="max_print" class="form-control form-control-sm lqrs-in" value="<?php echo $cfg['max_print']; ?>"></div>
          </div>
        </div>

        <!-- Bagian 2 -->
        <div class="card mb-3">
          <div class="card-header font-weight-bold">Bagian 2 — Pengaturan QR Code &amp; Barcode 1D</div>
          <div class="card-body row">
            <div class="col-md-3 mb-2">
              <label class="small mb-0">Jenis Kode</label>
              <select name="code_mode" class="form-control form-control-sm lqrs-in">
                <option value="mix" <?php echo $cfg['code_mode'] === 'mix' ? 'selected' : ''; ?>>Mix (QR Code + Barcode 1D)</option>
                <option value="qr" <?php echo $cfg['code_mode'] === 'qr' ? 'selected' : ''; ?>>QR Code Saja</option>
                <option value="barcode" <?php echo $cfg['code_mode'] === 'barcode' ? 'selected' : ''; ?>>Barcode 1D Saja</option>
              </select>
            </div>
            <div class="col-md-2 mb-2">
              <label class="small mb-0">Posisi Kode</label>
              <select name="code_position" class="form-control form-control-sm lqrs-in">
                <option value="left" <?php echo $cfg['code_position'] === 'left' ? 'selected' : ''; ?>>Kiri</option>
                <option value="right" <?php echo $cfg['code_position'] === 'right' ? 'selected' : ''; ?>>Kanan</option>
              </select>
            </div>
            <div class="col-md-3 mb-2">
              <label class="small mb-0">Isi Data QR Code</label>
              <select name="qr_payload" class="form-control form-control-sm lqrs-in">
                <option value="item_code" <?php echo $cfg['qr_payload'] === 'item_code' ? 'selected' : ''; ?>>Kode Eksemplar (Scan Sirkulasi)</option>
                <option value="opac_url" <?php echo $cfg['qr_payload'] === 'opac_url' ? 'selected' : ''; ?>>Link OPAC Detail Buku</option>
                <option value="both" <?php echo $cfg['qr_payload'] === 'both' ? 'selected' : ''; ?>>Kode Eksemplar + Call Number</option>
              </select>
            </div>
            <div class="col-md-2 mb-2"><label class="small mb-0">Ukuran QR (cm)</label><input type="number" step="0.05" min="1.0" max="4.5" name="qr_size_cm" class="form-control form-control-sm lqrs-in" value="<?php echo $cfg['qr_size_cm']; ?>"></div>
            <div class="col-md-2 mb-2">
              <label class="small mb-0">ECC Koreksi QR</label>
              <select name="qr_ecc" class="form-control form-control-sm lqrs-in">
                <?php foreach (['L' => 'L (7%)', 'M' => 'M (15%)', 'Q' => 'Q (25%)', 'H' => 'H (30%)'] as $k => $lbl): ?>
                  <option value="<?php echo $k; ?>" <?php echo $cfg['qr_ecc'] === $k ? 'selected' : ''; ?>><?php echo $lbl; ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-md-3 mb-2">
              <label class="small mb-0">Orientasi Barcode 1D</label>
              <select name="barcode_orientation" class="form-control form-control-sm lqrs-in">
                <option value="vertical" <?php echo $cfg['barcode_orientation'] === 'vertical' ? 'selected' : ''; ?>>Vertikal 90&deg; (Hemat Ruang)</option>
                <option value="horizontal" <?php echo $cfg['barcode_orientation'] === 'horizontal' ? 'selected' : ''; ?>>Mendatar (Horizontal)</option>
              </select>
            </div>
            <div class="col-md-3 mb-2">
              <label class="small mb-0">Format Barcode 1D</label>
              <select name="barcode_encoding" class="form-control form-control-sm lqrs-in">
                <option value="code128" <?php echo $cfg['barcode_encoding'] === 'code128' ? 'selected' : ''; ?>>Code 128 (Standar SLiMS)</option>
                <option value="code39" <?php echo $cfg['barcode_encoding'] === 'code39' ? 'selected' : ''; ?>>Code 39</option>
                <option value="ean13" <?php echo $cfg['barcode_encoding'] === 'ean13' ? 'selected' : ''; ?>>EAN-13 (Angka saja)</option>
              </select>
            </div>
            <div class="col-md-3 mb-2"><label class="small mb-0">Tinggi Batang Barcode (cm)</label><input type="number" step="0.1" min="0.6" max="3.2" name="barcode_height_cm" class="form-control form-control-sm lqrs-in" value="<?php echo $cfg['barcode_height_cm']; ?>"></div>
            <div class="col-md-3 mb-2"><label class="small mb-0">Warna QR &amp; Barcode</label><input type="color" name="code_color" class="form-control form-control-sm lqrs-in p-1" value="<?php echo htmlspecialchars($cfg['code_color']); ?>"></div>
          </div>
        </div>

        <!-- Bagian 3 -->
        <div class="card mb-3">
          <div class="card-header font-weight-bold">Bagian 3 — Header, Logo &amp; Teks Label</div>
          <div class="card-body">
            <div class="row">
              <div class="col-md-4 mb-2"><label class="small mb-0">Teks Header (kosong = nama perpustakaan)</label><input type="text" name="header_text" class="form-control form-control-sm lqrs-in" placeholder="<?php echo htmlspecialchars($libName); ?>" value="<?php echo htmlspecialchars($cfg['header_text']); ?>"></div>
              <div class="col-md-4 mb-2"><label class="small mb-0">Subheader (opsional)</label><input type="text" name="subheader_text" class="form-control form-control-sm lqrs-in" placeholder="Mis. Perpustakaan Sekolah / Kota" value="<?php echo htmlspecialchars($cfg['subheader_text']); ?>"></div>
              <div class="col-md-2 mb-2"><label class="small mb-0">Tinggi Header (cm)</label><input type="number" step="0.05" min="0.4" max="2" name="header_height_cm" class="form-control form-control-sm lqrs-in" value="<?php echo $cfg['header_height_cm']; ?>"></div>
              <div class="col-md-2 mb-2"><label class="small mb-0">Font Header (pt)</label><input type="number" step="0.5" min="6" max="18" name="header_font_pt" class="form-control form-control-sm lqrs-in" value="<?php echo $cfg['header_font_pt']; ?>"></div>
              <div class="col-md-3 mb-2">
                <label class="small mb-0">Jenis Font</label>
                <select name="font_family" class="form-control form-control-sm lqrs-in">
                  <?php foreach ([
                    'Arial, Helvetica, sans-serif' => 'Arial',
                    "'Trebuchet MS', Arial, sans-serif" => 'Trebuchet MS',
                    'Verdana, Geneva, sans-serif' => 'Verdana',
                    "'Segoe UI', Tahoma, sans-serif" => 'Segoe UI',
                    "'Courier New', Courier, monospace" => 'Courier New',
                    "Georgia, 'Times New Roman', serif" => 'Georgia',
                  ] as $val => $lbl): ?>
                    <option value="<?php echo htmlspecialchars($val); ?>" <?php echo $cfg['font_family'] === $val ? 'selected' : ''; ?>><?php echo $lbl; ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="col-md-2 mb-2"><label class="small mb-0">Font Call No (pt)</label><input type="number" step="0.5" min="7" max="26" name="call_number_font_pt" class="form-control form-control-sm lqrs-in" value="<?php echo $cfg['call_number_font_pt']; ?>"></div>
              <div class="col-md-2 mb-2"><label class="small mb-0">Potong Judul (hrf)</label><input type="number" min="0" max="120" name="title_max_chars" class="form-control form-control-sm lqrs-in" value="<?php echo $cfg['title_max_chars']; ?>"></div>
              <div class="col-md-2 mb-2">
                <label class="small mb-0">Perataan Call No</label>
                <select name="call_number_align" class="form-control form-control-sm lqrs-in">
                  <option value="left" <?php echo $cfg['call_number_align'] === 'left' ? 'selected' : ''; ?>>Kiri</option>
                  <option value="center" <?php echo $cfg['call_number_align'] === 'center' ? 'selected' : ''; ?>>Tengah</option>
                  <option value="right" <?php echo $cfg['call_number_align'] === 'right' ? 'selected' : ''; ?>>Kanan</option>
                </select>
              </div>
              <div class="col-md-3 mb-2">
                <label class="small mb-0">Geser Posisi Call No (mm)</label>
                <div class="input-group input-group-sm">
                  <div class="input-group-prepend"><button type="button" class="btn btn-outline-secondary" id="nudgeLeft">&larr;</button></div>
                  <input type="number" min="-15" max="15" name="call_number_offset_mm" id="cnOffsetInput" class="form-control text-center lqrs-in" value="<?php echo $cfg['call_number_offset_mm']; ?>">
                  <div class="input-group-append"><button type="button" class="btn btn-outline-secondary" id="nudgeCenter">0</button><button type="button" class="btn btn-outline-secondary" id="nudgeRight">&rarr;</button></div>
                </div>
              </div>
            </div>
            <div class="d-flex flex-wrap mt-2" style="gap:16px;">
              <label class="small mb-0"><input type="checkbox" name="show_header" class="lqrs-in" <?php echo !empty($cfg['show_header']) ? 'checked' : ''; ?>> Tampilkan Header</label>
              <label class="small mb-0"><input type="checkbox" name="show_logo" class="lqrs-in" <?php echo !empty($cfg['show_logo']) ? 'checked' : ''; ?>> Tampilkan Logo Perpustakaan</label>
              <label class="small mb-0"><input type="checkbox" name="show_item_code" class="lqrs-in" <?php echo !empty($cfg['show_item_code']) ? 'checked' : ''; ?>> Tampilkan Kode Eksemplar</label>
              <label class="small mb-0"><input type="checkbox" name="show_title" class="lqrs-in" <?php echo !empty($cfg['show_title']) ? 'checked' : ''; ?>> Tampilkan Judul di Bawah</label>
              <label class="small mb-0"><input type="checkbox" name="show_coll_type" class="lqrs-in" <?php echo !empty($cfg['show_coll_type']) ? 'checked' : ''; ?>> Tampilkan Tipe Koleksi</label>
            </div>
          </div>
        </div>

        <!-- Bagian 4 -->
        <div class="card mb-3">
          <div class="card-header font-weight-bold d-flex flex-wrap align-items-center justify-content-between" style="gap:8px;">
            <span>Bagian 4 — Warna Klasifikasi Otomatis DDC 000–900 &amp; REF</span>
            <div class="d-flex align-items-center" style="gap:12px;">
              <label class="small font-weight-normal mb-0"><input type="checkbox" name="ddc_color_enabled" class="lqrs-in" <?php echo !empty($cfg['ddc_color_enabled']) ? 'checked' : ''; ?>> Aktifkan Warna Otomatis</label>
              <select name="ddc_color_placement" class="form-control form-control-sm lqrs-in" style="width:auto;">
                <option value="header" <?php echo $cfg['ddc_color_placement'] === 'header' ? 'selected' : ''; ?>>Header Berwarna</option>
                <option value="side_band" <?php echo $cfg['ddc_color_placement'] === 'side_band' ? 'selected' : ''; ?>>Pita Warna di Samping</option>
                <option value="header_and_band" <?php echo $cfg['ddc_color_placement'] === 'header_and_band' ? 'selected' : ''; ?>>Header + Pita Samping</option>
                <option value="border" <?php echo $cfg['ddc_color_placement'] === 'border' ? 'selected' : ''; ?>>Garis Tepi Berwarna</option>
              </select>
            </div>
          </div>
          <div class="card-body p-2">
            <div class="table-responsive">
              <table class="table table-sm table-bordered mb-0">
                <thead class="thead-light">
                  <tr>
                    <th>Kelas DDC / Koleksi</th>
                    <th style="width:70px;">Pilih</th>
                    <th style="width:120px;">HEX Latar</th>
                    <th style="width:160px;">RGB Latar</th>
                    <th style="width:110px;">Warna Teks</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($cfg['ddc_colors'] as $k => $c):
                    $badgeLabel = $k === 'other' ? 'Lain' : ($k === 'ref' ? 'REF' : $k);
                  ?>
                    <tr class="lqrs-ddc-row" data-ddc-key="<?php echo htmlspecialchars($k); ?>">
                      <td><span class="badge mr-1" style="background:<?php echo htmlspecialchars($c['bg']); ?>; color:<?php echo htmlspecialchars($c['text']); ?>; width:46px;"><?php echo htmlspecialchars($badgeLabel); ?></span> <?php echo htmlspecialchars($c['label']); ?></td>
                      <td><input type="color" class="form-control form-control-sm p-0 ddc-bg-picker" style="height:28px;" value="<?php echo htmlspecialchars($c['bg']); ?>"></td>
                      <td><input type="text" class="form-control form-control-sm ddc-bg-hex" maxlength="7" value="<?php echo htmlspecialchars($c['bg']); ?>"></td>
                      <td><input type="text" class="form-control form-control-sm ddc-bg-rgb" placeholder="R, G, B"></td>
                      <td><input type="color" class="form-control form-control-sm p-0 ddc-txt-picker" style="height:28px;" value="<?php echo htmlspecialchars($c['text']); ?>"></td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          </div>
        </div>

        <div class="d-flex flex-wrap align-items-center justify-content-between" style="gap:10px;">
          <div class="d-flex align-items-center" style="gap:8px;">
            <button type="submit" class="btn btn-primary" id="btnSaveLqrs">Simpan Pengaturan</button>
            <button type="button" class="btn btn-outline-danger" id="btnResetLqrs">Reset ke Default</button>
            <span id="lqrsSaveStatus" class="small text-muted"></span>
          </div>
          <a href="<?php echo $selfUrl; ?>" class="btn btn-secondary">&larr; Kembali ke Daftar</a>
        </div>
      </form>
    </div>

    <script type="text/javascript">
      (function () {
        var selfUrl = <?php echo json_encode($selfUrl); ?>;
        var defaultLibName = <?php echo json_encode($libName); ?>;
        var logoUrl = <?php echo json_encode($logoUrl); ?>;
        var sampleQr1 = <?php echo json_encode($sampleQr1); ?>;
        var sampleQr2 = <?php echo json_encode($sampleQr2); ?>;
        var sampleBc1 = <?php echo json_encode($sampleBc1); ?>;
        var sampleBc2 = <?php echo json_encode($sampleBc2); ?>;

        function hexToRgbStr(hex) {
          var m = /^#?([0-9a-f]{2})([0-9a-f]{2})([0-9a-f]{2})$/i.exec($.trim(hex || ''));
          if (!m) return '0, 0, 0';
          return parseInt(m[1], 16) + ', ' + parseInt(m[2], 16) + ', ' + parseInt(m[3], 16);
        }
        function rgbStrToHex(str) {
          var parts = (str || '').split(/[^0-9]+/).filter(Boolean);
          if (parts.length !== 3) return null;
          var h = '#';
          for (var i = 0; i < 3; i++) {
            var n = Math.max(0, Math.min(255, parseInt(parts[i], 10) || 0));
            h += (n < 16 ? '0' : '') + n.toString(16);
          }
          return h.toUpperCase();
        }
        function readFormConfig() {
          var $f = $('#lqrsSettingsForm');
          var obj = { ddc_colors: {} };
          $f.find('[name]').each(function () {
            var el = this;
            if (el.type === 'checkbox') obj[el.name] = el.checked ? 1 : 0;
            else obj[el.name] = $(el).val();
          });
          $f.find('.lqrs-ddc-row').each(function () {
            var k = $(this).attr('data-ddc-key');
            obj.ddc_colors[k] = {
              bg: $(this).find('.ddc-bg-hex').val().toUpperCase(),
              text: $(this).find('.ddc-txt-picker').val().toUpperCase()
            };
          });
          return obj;
        }
        function syncAllRgbInputs() {
          $('.lqrs-ddc-row').each(function () {
            var hex = $(this).find('.ddc-bg-hex').val();
            $(this).find('.ddc-bg-rgb').val(hexToRgbStr(hex));
          });
        }
        function buildSimCard(sample, cfg, isFirst) {
          var ddc = (cfg.ddc_colors && cfg.ddc_colors[sample.ddcKey]) ? cfg.ddc_colors[sample.ddcKey] : { bg: '#1D4ED8', text: '#FFFFFF' };
          var useCol = Boolean(cfg.ddc_color_enabled);
          var place = cfg.ddc_color_placement;
          var hdrBg = (useCol && (place === 'header' || place === 'header_and_band')) ? ddc.bg : '#1E293B';
          var hdrTxt = (useCol && (place === 'header' || place === 'header_and_band')) ? ddc.text : '#FFFFFF';
          var bColor = (useCol && place === 'border') ? ddc.bg : cfg.border_color;
          var bWidth = (useCol && place === 'border') ? Math.max(2, parseInt(cfg.border_width_px, 10) || 1) : (parseInt(cfg.border_width_px, 10) || 0);
          var divCss = cfg.divider_style === 'none' ? 'none' : ('1px ' + cfg.divider_style + ' #94A3B8');
          var hdrTitle = $.trim(cfg.header_text || '') || defaultLibName;

          var qrHtml = '<div class="lqrs-sim-slot" style="width:' + cfg.qr_size_cm + 'cm; flex-direction:column;">' +
            '<div class="lqrs-sim-qr">' + sample.qr + '</div>' +
            (cfg.show_item_code && cfg.code_mode === 'qr' ? '<div style="font-size:6pt;font-weight:700;">' + sample.code + '</div>' : '') + '</div>';
          var bcHtml = cfg.barcode_orientation === 'vertical'
            ? '<div class="lqrs-sim-slot lqrs-sim-bc-vert"><div class="rot">' + sample.bc + '</div></div>'
            : '<div class="lqrs-sim-bc-horiz" style="border-top:' + divCss + ';">' + sample.bc + '</div>';
          var centerHtml = '<div class="lqrs-sim-center">' +
            '<div class="lqrs-sim-cn" style="text-align:' + cfg.call_number_align + ';font-size:' + cfg.call_number_font_pt + 'pt;transform:translateX(' + (parseInt(cfg.call_number_offset_mm, 10) || 0) + 'mm);">' +
            sample.cn.split(' ').map(function (p) { return '<div>' + p + '</div>'; }).join('') + '</div>' +
            (cfg.show_coll_type ? '<div style="font-size:5.5pt;color:#475569;text-transform:uppercase;">Referensi</div>' : '') +
            (cfg.show_item_code && cfg.code_mode === 'mix' ? '<div style="font-size:6pt;font-weight:700;color:#334155;">' + sample.code + '</div>' : '') +
            '</div>';

          var body = '';
          if (cfg.code_mode === 'mix') {
            if (cfg.barcode_orientation === 'vertical') {
              var l = cfg.code_position === 'left' ? qrHtml : bcHtml;
              var r = cfg.code_position === 'left' ? bcHtml : qrHtml;
              body = '<div class="lqrs-sim-body"><div style="display:flex;border-right:' + divCss + ';">' + l + '</div>' + centerHtml + '<div style="display:flex;border-left:' + divCss + ';">' + r + '</div></div>';
            } else {
              var qSlot = '<div style="display:flex;' + (cfg.code_position === 'left' ? 'border-right:' : 'border-left:') + divCss + ';">' + qrHtml + '</div>';
              body = '<div class="lqrs-sim-body">' + (cfg.code_position === 'left' ? (qSlot + centerHtml) : (centerHtml + qSlot)) + '</div>' + bcHtml;
            }
          } else if (cfg.code_mode === 'qr') {
            var qOnly = '<div style="display:flex;' + (cfg.code_position === 'left' ? 'border-right:' : 'border-left:') + divCss + ';">' + qrHtml + '</div>';
            body = '<div class="lqrs-sim-body">' + (cfg.code_position === 'left' ? (qOnly + centerHtml) : (centerHtml + qOnly)) + '</div>';
          } else {
            if (cfg.barcode_orientation === 'vertical') {
              var bOnly = '<div style="display:flex;' + (cfg.code_position === 'left' ? 'border-right:' : 'border-left:') + divCss + ';">' + bcHtml + '</div>';
              body = '<div class="lqrs-sim-body">' + (cfg.code_position === 'left' ? (bOnly + centerHtml) : (centerHtml + bOnly)) + '</div>';
            } else {
              body = '<div class="lqrs-sim-body">' + centerHtml + '</div>' + bcHtml;
            }
          }

          var sideBand = (useCol && (place === 'side_band' || place === 'header_and_band'))
            ? '<div style="width:0.22cm;flex-shrink:0;background:' + ddc.bg + ';"></div>' : '';
          var hdr = cfg.show_header
            ? '<div class="lqrs-sim-header" style="height:' + cfg.header_height_cm + 'cm;background:' + hdrBg + ';color:' + hdrTxt + ';">' +
              (cfg.show_logo && logoUrl ? '<img class="lqrs-sim-logo" src="' + logoUrl + '" />' : '') +
              '<div style="text-align:center;line-height:1.05;min-width:0;">' +
                '<div style="font-weight:700;font-size:' + cfg.header_font_pt + 'pt;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">' + $('<div>').text(hdrTitle).html() + '</div>' +
                (cfg.subheader_text ? '<div style="font-size:6pt;opacity:.92;">' + $('<div>').text(cfg.subheader_text).html() + '</div>' : '') +
              '</div></div>' : '';
          var ftr = cfg.show_title
            ? '<div class="lqrs-sim-footer">' + $('<div>').text(sample.title.slice(0, parseInt(cfg.title_max_chars, 10) || 44)).html() + '</div>' : '';

          var dims = isFirst
            ? '<span class="lqrs-dim-tag lqrs-dim-w">' + cfg.width_cm + ' cm</span>' +
              '<span class="lqrs-dim-tag lqrs-dim-h">' + cfg.height_cm + ' cm</span>' +
              '<span class="lqrs-dim-tag lqrs-dim-hdr">' + cfg.header_height_cm + ' cm</span>' +
              '<span class="lqrs-dim-tag lqrs-dim-code">' + (cfg.code_mode === 'barcode' ? 'Barcode' : 'QR ' + cfg.qr_size_cm + ' cm') + '</span>' +
              '<span class="lqrs-dim-tag lqrs-dim-cn">Call No</span>'
            : '';

          return '<div class="lqrs-sim-card" style="width:' + cfg.width_cm + 'cm;height:' + cfg.height_cm + 'cm;border:' + bWidth + 'px solid ' + bColor + ';border-radius:' + cfg.border_radius_px + 'px;font-family:' + cfg.font_family + ';">' +
            dims + '<div class="lqrs-sim-inner" style="border-radius:' + Math.max(0, (parseInt(cfg.border_radius_px, 10) || 0) - 1) + 'px;">' +
            '<div style="display:flex;flex:1;min-height:0;flex-direction:row;">' + sideBand +
            '<div style="flex:1;min-width:0;display:flex;flex-direction:column;">' + hdr + body + ftr + '</div></div></div></div>';
        }
        function renderSimulation() {
          var cfg = readFormConfig();
          var s1 = { ddcKey: '200', cn: '297.122 ABD a', code: 'SLM000101', title: 'Tafsir Al-Quran Modern Nusantara', qr: sampleQr1, bc: sampleBc1 };
          var s2 = { ddcKey: '000', cn: '005.155 PRA p', code: 'SLM000102', title: 'Pemrograman Web & Basis Data', qr: sampleQr2, bc: sampleBc2 };
          var gapHtml = '<div class="lqrs-sim-gapbox" style="width:' + cfg.gap_x_cm + 'cm;min-width:0.25cm;"><span class="lqrs-dim-tag lqrs-dim-gap">' + cfg.gap_x_cm + '</span></div>';
          $('#lqrsSimPair').html(buildSimCard(s1, cfg, true) + gapHtml + buildSimCard(s2, cfg, false));
          var modeText = cfg.code_mode === 'mix' ? 'QR + Barcode' : (cfg.code_mode === 'qr' ? 'QR Code' : 'Barcode 1D');
          $('#simSummaryBadges').text('Ukuran: ' + cfg.width_cm + ' × ' + cfg.height_cm + ' cm (' + cfg.per_row + '/baris) | QR: ' + cfg.qr_size_cm + ' cm | Header: ' + cfg.header_height_cm + ' cm | Mode: ' + modeText);
        }

        syncAllRgbInputs();
        renderSimulation();

        $(document).off('.lqrsCfg')
          .on('change.lqrsCfg input.lqrsCfg', '.lqrs-in', renderSimulation)
          .on('change.lqrsCfg', '#toggleDimLines', function () {
            $('#lqrsSimStage').toggleClass('show-dims', this.checked);
          })
          .on('click.lqrsCfg', '#simFlipLeft', function () {
            $('[name="code_position"]').val('left'); renderSimulation();
          })
          .on('click.lqrsCfg', '#simFlipRight', function () {
            $('[name="code_position"]').val('right'); renderSimulation();
          })
          .on('click.lqrsCfg', '#nudgeLeft', function () {
            $('#cnOffsetInput').val(Math.max(-15, (parseInt($('#cnOffsetInput').val(), 10) || 0) - 1)); renderSimulation();
          })
          .on('click.lqrsCfg', '#nudgeRight', function () {
            $('#cnOffsetInput').val(Math.min(15, (parseInt($('#cnOffsetInput').val(), 10) || 0) + 1)); renderSimulation();
          })
          .on('click.lqrsCfg', '#nudgeCenter', function () {
            $('#cnOffsetInput').val(0); renderSimulation();
          })
          .on('click.lqrsCfg', '.lqrs-preset-btn', function () {
            var vals = JSON.parse($(this).attr('data-preset'));
            $.each(vals, function (k, v) { $('[name="' + k + '"]').val(v); });
            renderSimulation();
          })
          .on('input.lqrsCfg change.lqrsCfg', '.ddc-bg-picker', function () {
            var hex = $(this).val().toUpperCase();
            var $tr = $(this).closest('.lqrs-ddc-row');
            $tr.find('.ddc-bg-hex').val(hex);
            $tr.find('.ddc-bg-rgb').val(hexToRgbStr(hex));
            $tr.find('.badge').css('background', hex);
            renderSimulation();
          })
          .on('input.lqrsCfg change.lqrsCfg', '.ddc-bg-hex', function () {
            var val = $.trim($(this).val()).toUpperCase();
            if (/^#[0-9A-F]{6}$/.test(val)) {
              var $tr = $(this).closest('.lqrs-ddc-row');
              $tr.find('.ddc-bg-picker').val(val);
              $tr.find('.ddc-bg-rgb').val(hexToRgbStr(val));
              $tr.find('.badge').css('background', val);
              renderSimulation();
            }
          })
          .on('change.lqrsCfg blur.lqrsCfg', '.ddc-bg-rgb', function () {
            var hex = rgbStrToHex($(this).val());
            if (hex) {
              var $tr = $(this).closest('.lqrs-ddc-row');
              $tr.find('.ddc-bg-picker').val(hex);
              $tr.find('.ddc-bg-hex').val(hex);
              $tr.find('.badge').css('background', hex);
              renderSimulation();
            }
          })
          .on('input.lqrsCfg change.lqrsCfg', '.ddc-txt-picker', function () {
            $(this).closest('.lqrs-ddc-row').find('.badge').css('color', $(this).val());
            renderSimulation();
          })
          .on('submit.lqrsCfg', '#lqrsSettingsForm', function (ev) {
            ev.preventDefault();
            var $st = $('#lqrsSaveStatus').removeClass('text-danger text-success').addClass('text-muted').text('Menyimpan...');
            $.ajax({
              url: selfUrl + '?action=save_settings',
              method: 'POST',
              contentType: 'application/json; charset=utf-8',
              dataType: 'json',
              data: JSON.stringify(readFormConfig())
            }).done(function (res) {
              if (res && res.ok) {
                $st.removeClass('text-muted text-danger').addClass('text-success').text('✓ ' + res.message);
                if (top.toastr) top.toastr.success(res.message);
              } else {
                $st.removeClass('text-muted text-success').addClass('text-danger').text((res && res.message) || 'Gagal menyimpan.');
              }
            }).fail(function () {
              $st.removeClass('text-muted text-success').addClass('text-danger').text('Gagal menghubungi server.');
            });
          })
          .on('click.lqrsCfg', '#btnResetLqrs', function () {
            if (!confirm('Kembalikan seluruh pengaturan Label QRCode Special ke nilai default?')) return;
            $.post(selfUrl + '?action=reset_settings', {}, function (res) {
              if (res && res.ok) {
                $('#mainContent').simbioAJAX(selfUrl + '?view=settings');
              }
            }, 'json');
          });
      })();
    </script>
    <?php
    exit;
}

// -----------------------------------------------------------------------------
// VIEW: COLLECTION LIST + 1-CLICK TOOLBAR + FILTERS + QUEUE
// -----------------------------------------------------------------------------
$keywords = trim((string)($_GET['keywords'] ?? ''));
$filter = trim((string)($_GET['filter'] ?? 'all'));
if (!in_array($filter, ['all', 'missing_class', 'missing_call', 'complete'], true)) {
    $filter = 'all';
}
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 20;
$offset = ($page - 1) * $perPage;

$whereParts = ["i.item_code IS NOT NULL AND TRIM(i.item_code) <> ''"];
$params = [];
$types = '';

if ($keywords !== '') {
    $kwLike = '%' . $keywords . '%';
    $whereParts[] = '(b.title LIKE ? OR i.item_code LIKE ? OR i.call_number LIKE ? OR b.call_number LIKE ? OR b.classification LIKE ?)';
    array_push($params, $kwLike, $kwLike, $kwLike, $kwLike, $kwLike);
    $types .= 'sssss';
}
if ($filter === 'missing_class') {
    $whereParts[] = "TRIM(COALESCE(b.classification, '')) = ''";
} elseif ($filter === 'missing_call') {
    $whereParts[] = "TRIM(COALESCE(NULLIF(TRIM(i.call_number), ''), COALESCE(b.call_number, ''))) = ''";
} elseif ($filter === 'complete') {
    $whereParts[] = "TRIM(COALESCE(b.classification, '')) <> '' AND TRIM(COALESCE(NULLIF(TRIM(i.call_number), ''), COALESCE(b.call_number, ''))) <> ''";
}

$whereSql = implode(' AND ', $whereParts);
$totalRows = 0;
$countSql = "SELECT COUNT(*) FROM item AS i INNER JOIN biblio AS b ON b.biblio_id = i.biblio_id WHERE {$whereSql}";
if ($stmt = $dbs->prepare($countSql)) {
    if ($types !== '') $stmt->bind_param($types, ...$params);
    if ($stmt->execute()) {
        $totalRows = (int)$stmt->get_result()->fetch_row()[0];
    }
    $stmt->close();
}

$totalPages = max(1, (int)ceil($totalRows / $perPage));
if ($page > $totalPages) {
    $page = $totalPages;
    $offset = ($page - 1) * $perPage;
}

$items = [];
$dataSql = "SELECT i.item_id, i.item_code, i.biblio_id, b.title, b.classification,
                   IF(TRIM(COALESCE(i.call_number, '')) <> '', i.call_number, b.call_number) AS call_number,
                   ct.coll_type_name
            FROM item AS i
            INNER JOIN biblio AS b ON b.biblio_id = i.biblio_id
            LEFT JOIN mst_coll_type AS ct ON ct.coll_type_id = i.coll_type_id
            WHERE {$whereSql}
            ORDER BY i.last_update DESC, i.item_id DESC
            LIMIT {$perPage} OFFSET {$offset}";
if ($stmt = $dbs->prepare($dataSql)) {
    if ($types !== '') $stmt->bind_param($types, ...$params);
    if ($stmt->execute()) {
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $items[] = $row;
        }
    }
    $stmt->close();
}

$filterLabels = [
    'all' => 'Semua Data',
    'missing_class' => 'Belum Ada No. Klasifikasi',
    'missing_call' => 'Belum Ada No. Panggil',
    'complete' => 'Sudah Lengkap',
];
$queueCount = count($_SESSION['lqrs_queue']);
$modeLabels = ['qr' => 'QR Code', 'barcode' => 'Barcode 1D', 'mix' => 'QR + Barcode'];
?>
<div class="menuBox">
  <div class="menuBoxInner printIcon">
    <div class="per_title d-flex flex-wrap align-items-center justify-content-between" style="gap:8px;">
      <h2>Label QRCode Special</h2>
      <div class="d-flex flex-wrap" style="gap:6px;">
        <a target="blindSubmit" href="<?php echo $selfUrl; ?>?action=clear" class="btn btn-sm btn-outline-secondary notAJAX">Batalkan Antrian Cetak</a>
        <a target="blindSubmit" href="<?php echo $selfUrl; ?>?action=print" class="btn btn-sm btn-success notAJAX">Cetak Label dari Data Terpilih</a>
        <a href="<?php echo $selfUrl; ?>?view=settings" class="btn btn-sm btn-dark">Pengaturan Label QRCode</a>
      </div>
    </div>

    <div class="sub_section">
      <form id="lqrsSearchForm" class="form-inline" style="gap:6px;">
        <input type="text" id="lqrsKeywords" class="form-control form-control-sm" style="width:280px;" placeholder="Judul, Call Number, Klasifikasi, Kode Eksemplar..." value="<?php echo htmlspecialchars($keywords, ENT_QUOTES, 'UTF-8'); ?>" />
        <select id="lqrsFilterSelect" class="form-control form-control-sm">
          <?php foreach ($filterLabels as $fKey => $fLbl): ?>
            <option value="<?php echo $fKey; ?>" <?php echo $filter === $fKey ? 'selected' : ''; ?>><?php echo $fLbl; ?></option>
          <?php endforeach; ?>
        </select>
        <button type="submit" class="btn btn-sm btn-secondary">Cari</button>
      </form>
    </div>

    <div class="infoBox small">
      Maksimum <strong class="text-danger"><?php echo $maxPrint; ?></strong> cantuman bisa dicetak bersamaan. Saat ini terdapat
      <strong id="lqrsQueueCount" class="text-danger"><?php echo $queueCount; ?></strong> dalam antrian cetak.
      | Ukuran: <strong><?php echo $cfg['width_cm']; ?> &times; <?php echo $cfg['height_cm']; ?> cm</strong> (<?php echo $cfg['per_row']; ?>/baris)
      | Warna DDC: <strong><?php echo !empty($cfg['ddc_color_enabled']) ? 'Aktif' : 'Nonaktif'; ?></strong>
    </div>

    <!-- Quick 1-Click Toolbar -->
    <div class="px-3 py-2 border-top bg-light d-flex flex-wrap align-items-center" style="gap:12px; font-size:12px;">
      <div class="d-flex align-items-center" style="gap:4px;">
        <span class="text-muted">Jenis Kode: <strong id="lblCurMode"><?php echo $modeLabels[$cfg['code_mode']] ?? 'QR + Barcode'; ?></strong></span>
        <div class="btn-group btn-group-sm ml-1">
          <?php foreach (['qr' => 'QR Code', 'barcode' => 'Barcode 1D', 'mix' => 'QR + Barcode'] as $m => $lbl): ?>
            <button type="button" class="btn lqrs-qt-btn <?php echo $cfg['code_mode'] === $m ? 'btn-primary' : 'btn-outline-secondary'; ?>" data-key="code_mode" data-val="<?php echo $m; ?>"><?php echo $lbl; ?></button>
          <?php endforeach; ?>
        </div>
      </div>

      <div class="d-flex align-items-center" style="gap:4px;">
        <span class="text-muted">Posisi:</span>
        <div class="btn-group btn-group-sm">
          <button type="button" class="btn lqrs-qt-btn <?php echo $cfg['code_position'] === 'left' ? 'btn-info' : 'btn-outline-secondary'; ?>" data-key="code_position" data-val="left">&#9664; Kiri</button>
          <button type="button" class="btn lqrs-qt-btn <?php echo $cfg['code_position'] === 'right' ? 'btn-info' : 'btn-outline-secondary'; ?>" data-key="code_position" data-val="right">Kanan &#9654;</button>
        </div>
      </div>

      <div class="d-flex align-items-center" style="gap:4px;">
        <span class="text-muted">Arah Barcode:</span>
        <div class="btn-group btn-group-sm">
          <button type="button" class="btn lqrs-qt-btn <?php echo $cfg['barcode_orientation'] === 'horizontal' ? 'btn-info' : 'btn-outline-secondary'; ?>" data-key="barcode_orientation" data-val="horizontal">Mendatar</button>
          <button type="button" class="btn lqrs-qt-btn <?php echo $cfg['barcode_orientation'] === 'vertical' ? 'btn-info' : 'btn-outline-secondary'; ?>" data-key="barcode_orientation" data-val="vertical">Vertikal</button>
        </div>
      </div>

      <div class="d-flex align-items-center" style="gap:4px;">
        <span class="text-muted">Filter Klasifikasi:</span>
        <div class="btn-group btn-group-sm">
          <?php foreach (['all' => 'Semua', 'missing_class' => 'Belum Ada Klasifikasi', 'missing_call' => 'Belum Ada No. Panggil', 'complete' => 'Sudah Lengkap'] as $fk => $fl): ?>
            <button type="button" class="btn lqrs-filter-btn <?php echo $filter === $fk ? 'btn-dark' : 'btn-outline-secondary'; ?>" data-filter="<?php echo $fk; ?>"><?php echo $fl; ?></button>
          <?php endforeach; ?>
        </div>
      </div>
    </div>
  </div>
</div>

<?php if ($filter !== 'all' || $keywords !== ''): ?>
  <div class="alert alert-info py-2 px-3 mx-3 mt-2 mb-2 d-flex align-items-center justify-content-between small">
    <span>
      Filter aktif: <strong><?php echo htmlspecialchars($filterLabels[$filter] ?? $filter); ?></strong>
      <?php if ($keywords !== ''): ?> | Kata kunci: <strong><?php echo htmlspecialchars($keywords); ?></strong><?php endif; ?>
      — ditemukan <strong><?php echo $totalRows; ?></strong> data.
    </span>
    <button type="button" class="btn btn-sm btn-outline-info lqrs-filter-btn" data-filter="all" data-clear-kw="1">Tampilkan Semua</button>
  </div>
<?php endif; ?>

<div class="px-3 py-2 d-flex flex-wrap align-items-center justify-content-between" style="gap:8px;">
  <div class="d-flex flex-wrap" style="gap:6px;">
    <button type="button" class="btn btn-sm btn-success" id="btnLqrsAddQueue">Tambahkan Dalam Antrian</button>
    <button type="button" class="btn btn-sm btn-outline-secondary" id="btnLqrsCheckAll">Tandai Semua</button>
    <button type="button" class="btn btn-sm btn-outline-secondary" id="btnLqrsUncheckAll">Hilangkan Semua Tanda</button>
  </div>
  <div class="small text-muted">Menampilkan <?php echo count($items); ?> dari <?php echo $totalRows; ?> eksemplar (Hal. <?php echo $page; ?>/<?php echo $totalPages; ?>)</div>
</div>

<div class="table-responsive px-3 pb-3">
  <table class="table table-sm table-hover s-table" id="lqrsTable">
    <thead class="dataListHeader" style="font-weight:bold;">
      <tr>
        <th style="width:70px;">TAMBAH</th>
        <th>JUDUL</th>
        <th style="width:140px;">KLASIFIKASI</th>
        <th style="width:170px;">NO. PANGGIL</th>
        <th style="width:140px;">KODE EKSEMPLAR</th>
        <th style="width:140px;">TIPE KOLEKSI</th>
      </tr>
    </thead>
    <tbody>
      <?php if (empty($items)): ?>
        <tr><td colspan="6" class="text-center text-muted py-4">Tidak ada eksemplar yang cocok dengan filter ini.</td></tr>
      <?php else: ?>
        <?php foreach ($items as $it):
          $id = (int)$it['item_id'];
          $cls = trim((string)($it['classification'] ?? ''));
          $cn = trim((string)($it['call_number'] ?? ''));
          $ddcCol = slims_lqrs_get_ddc_color($cls, $cn, $cfg, (string)($it['coll_type_name'] ?? ''));
          $inQueue = isset($_SESSION['lqrs_queue'][$id]);
        ?>
          <tr>
            <td>
              <input type="checkbox" class="lqrs-row-cb" value="<?php echo $id; ?>" <?php echo $inQueue ? 'checked' : ''; ?> />
              <?php if ($inQueue): ?><span class="badge badge-success ml-1" title="Sudah di antrian">&#10003;</span><?php endif; ?>
            </td>
            <td><?php echo htmlspecialchars((string)$it['title'], ENT_QUOTES, 'UTF-8'); ?></td>
            <td>
              <?php if ($cls === ''): ?>
                <span class="badge badge-warning text-dark">Belum Ada</span>
              <?php else: ?>
                <span class="font-weight-bold"><?php echo htmlspecialchars($cls, ENT_QUOTES, 'UTF-8'); ?></span>
              <?php endif; ?>
            </td>
            <td>
              <?php if ($cn === ''): ?>
                <span class="badge badge-danger">Kosong</span>
              <?php else: ?>
                <span style="display:inline-block;width:10px;height:10px;border-radius:50%;background:<?php echo htmlspecialchars($ddcCol['bg']); ?>;margin-right:5px;vertical-align:middle;" title="<?php echo htmlspecialchars($ddcCol['label']); ?>"></span>
                <span><?php echo htmlspecialchars($cn, ENT_QUOTES, 'UTF-8'); ?></span>
              <?php endif; ?>
            </td>
            <td><code><?php echo htmlspecialchars((string)$it['item_code'], ENT_QUOTES, 'UTF-8'); ?></code></td>
            <td><?php echo htmlspecialchars((string)($it['coll_type_name'] ?? '-'), ENT_QUOTES, 'UTF-8'); ?></td>
          </tr>
        <?php endforeach; ?>
      <?php endif; ?>
    </tbody>
  </table>

  <?php if ($totalPages > 1): ?>
    <nav class="mt-2">
      <ul class="pagination pagination-sm mb-0">
        <?php for ($p = 1; $p <= $totalPages; $p++):
          $pUrl = $selfUrl . '?' . http_build_query(['keywords' => $keywords, 'filter' => $filter, 'page' => $p]);
        ?>
          <li class="page-item <?php echo $p === $page ? 'active' : ''; ?>">
            <a class="page-link lqrs-page-link" href="<?php echo $pUrl; ?>" data-url="<?php echo htmlspecialchars($pUrl, ENT_QUOTES, 'UTF-8'); ?>"><?php echo $p; ?></a>
          </li>
        <?php endfor; ?>
      </ul>
    </nav>
  <?php endif; ?>
</div>

<script type="text/javascript">
  (function () {
    var selfUrl = <?php echo json_encode($selfUrl); ?>;
    var modeMap = { qr: 'QR Code', barcode: 'Barcode 1D', mix: 'QR + Barcode' };

    function reloadList(opts) {
      var kw = (opts && opts.clearKw) ? '' : $.trim($('#lqrsKeywords').val() || '');
      var flt = (opts && opts.filter) ? opts.filter : ($('#lqrsFilterSelect').val() || 'all');
      var url = selfUrl + '?keywords=' + encodeURIComponent(kw) + '&filter=' + encodeURIComponent(flt) + '&page=1';
      $('#mainContent').simbioAJAX(url);
    }

    $(document).off('.lqrsList')
      .on('submit.lqrsList', '#lqrsSearchForm', function (ev) {
        ev.preventDefault();
        reloadList();
      })
      .on('click.lqrsList', '.lqrs-filter-btn', function () {
        reloadList({ filter: $(this).attr('data-filter') || 'all', clearKw: $(this).attr('data-clear-kw') === '1' });
      })
      .on('click.lqrsList', '.lqrs-page-link', function (ev) {
        ev.preventDefault();
        $('#mainContent').simbioAJAX($(this).attr('data-url'));
      })
      .on('click.lqrsList', '#btnLqrsCheckAll', function () {
        $('.lqrs-row-cb').prop('checked', true);
      })
      .on('click.lqrsList', '#btnLqrsUncheckAll', function () {
        $('.lqrs-row-cb').prop('checked', false);
      })
      .on('click.lqrsList', '#btnLqrsAddQueue', function () {
        var ids = [];
        $('.lqrs-row-cb:checked').each(function () { ids.push($(this).val()); });
        if (!ids.length) {
          if (top.toastr) top.toastr.warning('Centang minimal 1 eksemplar terlebih dahulu.');
          else alert('Centang minimal 1 eksemplar terlebih dahulu.');
          return;
        }
        $.post(selfUrl + '?action=queue_add', { itemID: ids }, function (res) {
          if (res && res.ok) {
            $('#lqrsQueueCount').text(res.count);
            if (top.toastr) top.toastr.success(res.message);
            reloadList();
          }
        }, 'json');
      })
      .on('click.lqrsList', '.lqrs-qt-btn', function () {
        var $b = $(this);
        var key = $b.attr('data-key');
        var val = $b.attr('data-val');
        var payload = {};
        payload[key] = val;
        $.ajax({
          url: selfUrl + '?action=quick_toggle',
          method: 'POST',
          contentType: 'application/json; charset=utf-8',
          dataType: 'json',
          data: JSON.stringify(payload)
        }).done(function (res) {
          if (res && res.ok) {
            $b.closest('.btn-group').find('.lqrs-qt-btn').removeClass('btn-primary btn-info').addClass('btn-outline-secondary');
            $b.removeClass('btn-outline-secondary').addClass(key === 'code_mode' ? 'btn-primary' : 'btn-info');
            if (key === 'code_mode') $('#lblCurMode').text(modeMap[val] || val);
            if (top.toastr) top.toastr.info('Pengaturan cepat diperbarui.');
          }
        });
      });
  })();
</script>
