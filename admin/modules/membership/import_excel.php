<?php
/**
 * Import Excel Siswa — Flexible 3-Step Spreadsheet Importer for SLiMS Membership.
 * Default OPAC password uses NIS (bcrypt), changeable by student (OPAC) or admin.
 */

use SLiMS\DB;

define('INDEX_AUTH', '1');
define('DB_ACCESS', 'fa');

require '../../../sysconfig.inc.php';
require LIB . 'ip_based_access.inc.php';
do_checkIP('smc');
do_checkIP('smc-membership');
require SB . 'admin/default/session.inc.php';
require SB . 'admin/default/session_check.inc.php';
require MDLBS . 'membership/import_excel.inc.php';

$can_read = utility::havePrivilege('membership', 'r');
$can_write = utility::havePrivilege('membership', 'w');
if (!$can_read) {
    die('<div class="errorBox">' . __('You don\'t have enough privileges to access this area!') . '</div>');
}

$selfUrl = MWB . 'membership/import_excel.php';
$tempDir = rtrim(UPLOAD, "\\/") . DS . 'temp' . DS;
if (!is_dir($tempDir)) {
    @mkdir($tempDir, 0777, true);
}

$cleanupSessionFile = function () {
    $sess = $_SESSION['mxls_import'] ?? null;
    if (is_array($sess) && !empty($sess['path']) && is_file($sess['path'])) {
        @unlink($sess['path']);
    }
    unset($_SESSION['mxls_import']);
};

$readJsonBody = function (): array {
    $raw = file_get_contents('php://input');
    $parsed = json_decode((string)$raw, true);
    return is_array($parsed) ? $parsed : $_POST;
};

$jsonOut = function (array $payload, int $code = 200) {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
};

$action = strtolower(trim((string)($_REQUEST['action'] ?? '')));

// -----------------------------------------------------------------------------
// Downloads & Actions
// -----------------------------------------------------------------------------
if ($action === 'download_template') {
    $tmpFile = $tempDir . 'template_siswa_' . uniqid() . '.xlsx';
    try {
        slims_mxls_generate_template_xlsx($dbs, $tmpFile);
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="template_import_siswa_slims.xlsx"');
        header('Content-Length: ' . filesize($tmpFile));
        header('Cache-Control: no-store, no-cache, must-revalidate');
        readfile($tmpFile);
        @unlink($tmpFile);
    } catch (\Throwable $e) {
        @unlink($tmpFile);
        http_response_code(500);
        echo 'Gagal membuat template Excel: ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8');
    }
    exit;
}

if ($action === 'download_errors') {
    $errRows = $_SESSION['mxls_last_errors'] ?? [];
    if (empty($errRows)) {
        http_response_code(404);
        echo 'Tidak ada laporan error untuk diunduh.';
        exit;
    }
    $fmt = (strtolower((string)($_GET['format'] ?? 'xlsx')) === 'csv') ? 'csv' : 'xlsx';
    $tmpFile = $tempDir . 'error_import_siswa_' . uniqid() . '.' . $fmt;
    try {
        slims_mxls_generate_error_report($errRows, $fmt, $tmpFile);
        $mime = ($fmt === 'csv')
            ? 'text/csv; charset=utf-8'
            : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
        header('Content-Type: ' . $mime);
        header('Content-Disposition: attachment; filename="laporan_error_import_siswa.' . $fmt . '"');
        header('Content-Length: ' . filesize($tmpFile));
        readfile($tmpFile);
        @unlink($tmpFile);
    } catch (\Throwable $e) {
        @unlink($tmpFile);
        http_response_code(500);
        echo 'Gagal membuat laporan error: ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8');
    }
    exit;
}

if ($action === 'cancel') {
    $cleanupSessionFile();
    $jsonOut(['ok' => true]);
}

if ($action === 'upload' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$can_write) {
        $jsonOut(['ok' => false, 'message' => 'Anda tidak memiliki izin menambah/mengubah data anggota.'], 403);
    }
    if (empty($_FILES['excelFile']['tmp_name']) || !is_uploaded_file($_FILES['excelFile']['tmp_name'])) {
        $jsonOut(['ok' => false, 'message' => 'Pilih file Excel/CSV terlebih dahulu.']);
    }

    $origName = (string)($_FILES['excelFile']['name'] ?? 'import.xlsx');
    $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
    if (!in_array($ext, slims_mxls_allowed_extensions(), true)) {
        $jsonOut(['ok' => false, 'message' => 'Format file .' . $ext . ' tidak didukung. Gunakan .xlsx, .xls, .ods, .csv, atau .tsv.']);
    }
    $maxBytes = max(1024 * 1024, ((int)($sysconf['max_upload'] ?? 4096)) * 1024);
    if ((int)($_FILES['excelFile']['size'] ?? 0) > $maxBytes) {
        $jsonOut(['ok' => false, 'message' => 'Ukuran file melebihi batas upload (' . round($maxBytes / 1048576, 1) . ' MB).']);
    }

    $cleanupSessionFile();
    $token = bin2hex(random_bytes(8));
    $destPath = $tempDir . 'mxls_' . $token . '.' . $ext;
    if (!@move_uploaded_file($_FILES['excelFile']['tmp_name'], $destPath)) {
        $jsonOut(['ok' => false, 'message' => 'Gagal menyimpan file sementara di storage/files/temp.']);
    }

    try {
        $loaded = slims_mxls_load_spreadsheet($destPath, $ext);
        $sheets = slims_mxls_get_sheet_info($loaded['spreadsheet']);
        $firstSheet = $loaded['spreadsheet']->getSheet(0);
        $det = slims_mxls_detect_header_row($firstSheet, 20);
        $_SESSION['mxls_import'] = [
            'path' => $destPath,
            'orig_name' => $origName,
            'ext' => $ext,
            'format' => $loaded['format'],
            'sheet_index' => 0,
            'sheet_mode' => 'single',
            'header_row' => $det['header_row'],
            'header_parent_row' => $det['header_parent_row'],
            'data_start_row' => $det['data_start_row'],
        ];
        $jsonOut([
            'ok' => true,
            'format' => $loaded['format'],
            'sheets' => $sheets,
            'detected' => $det,
        ]);
    } catch (\Throwable $e) {
        @unlink($destPath);
        $jsonOut(['ok' => false, 'message' => $e->getMessage()]);
    }
}

if ($action === 'reparse' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $sess = $_SESSION['mxls_import'] ?? null;
    if (!is_array($sess) || empty($sess['path']) || !is_file($sess['path'])) {
        $jsonOut(['ok' => false, 'message' => 'Sesi upload tidak ditemukan. Silakan upload ulang file Excel.']);
    }
    $in = $readJsonBody();
    try {
        $loaded = slims_mxls_load_spreadsheet($sess['path'], (string)$sess['ext']);
        $ss = $loaded['spreadsheet'];
        $sheetMode = (($in['sheet_mode'] ?? 'single') === 'all') ? 'all' : 'single';
        $sheetIdx = max(0, min($ss->getSheetCount() - 1, (int)($in['sheet_index'] ?? 0)));
        $sheet = $ss->getSheet($sheetIdx);
        $autoHeader = !empty($in['auto_header']);

        if ($autoHeader) {
            $det = slims_mxls_detect_header_row($sheet, 20);
            $headerRow = $det['header_row'];
            $parentRow = $det['header_parent_row'];
            $dataStartRow = $det['data_start_row'];
        } else {
            $headerRow = max(1, (int)($in['header_row'] ?? $sess['header_row'] ?? 1));
            $parentRow = ($headerRow > 1 && !empty($in['use_parent_header'])) ? ($headerRow - 1) : 0;
            $dataStartRow = max($headerRow + 1, (int)($in['data_start_row'] ?? ($headerRow + 1)));
        }

        $columns = slims_mxls_extract_columns($sheet, $headerRow, $parentRow, $dataStartRow);
        $autoMap = slims_mxls_auto_map_columns($columns);

        $_SESSION['mxls_import']['sheet_mode'] = $sheetMode;
        $_SESSION['mxls_import']['sheet_index'] = $sheetIdx;
        $_SESSION['mxls_import']['header_row'] = $headerRow;
        $_SESSION['mxls_import']['header_parent_row'] = $parentRow;
        $_SESSION['mxls_import']['data_start_row'] = $dataStartRow;

        $jsonOut([
            'ok' => true,
            'sheet_mode' => $sheetMode,
            'sheet_index' => $sheetIdx,
            'header_row' => $headerRow,
            'header_parent_row' => $parentRow,
            'data_start_row' => $dataStartRow,
            'columns' => $columns,
            'auto_map' => $autoMap,
        ]);
    } catch (\Throwable $e) {
        $jsonOut(['ok' => false, 'message' => $e->getMessage()]);
    }
}

if ($action === 'preview' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $sess = $_SESSION['mxls_import'] ?? null;
    if (!is_array($sess) || empty($sess['path']) || !is_file($sess['path'])) {
        $jsonOut(['ok' => false, 'message' => 'Sesi upload tidak ditemukan. Silakan upload ulang file.']);
    }
    $in = $readJsonBody();
    try {
        $loaded = slims_mxls_load_spreadsheet($sess['path'], (string)$sess['ext']);
        $ss = $loaded['spreadsheet'];
        $opts = [
            'sheet_mode' => (($in['sheet_mode'] ?? 'single') === 'all') ? 'all' : 'single',
            'sheet_index' => (int)($in['sheet_index'] ?? 0),
            'data_start_row' => max(1, (int)($in['data_start_row'] ?? 2)),
            'col_map' => is_array($in['col_map'] ?? null) ? $in['col_map'] : [],
            'password_mode' => (string)($in['password_mode'] ?? 'nis'),
            'fixed_password' => (string)($in['fixed_password'] ?? ''),
            'fallback_member_id' => !empty($in['fallback_member_id']),
            'update_password' => !empty($in['update_password']),
            'duplicate_mode' => (($in['duplicate_mode'] ?? 'skip') === 'update') ? 'update' : 'skip',
            'use_sheet_as_class' => !empty($in['use_sheet_as_class']),
            'copy_class_to_notes' => !empty($in['copy_class_to_notes']),
            'save_nisn_to_pin' => !empty($in['save_nisn_to_pin']),
            'default_register_date' => (string)($in['default_register_date'] ?? date('Y-m-d')),
            'default_expire_date' => (string)($in['default_expire_date'] ?? date('Y-m-d', strtotime('+1 year'))),
            'default_member_type_id' => (int)($in['default_member_type_id'] ?? 1),
            'auto_create_member_type' => !empty($in['auto_create_member_type']),
        ];

        // Per-sheet data_start auto detection when importing all sheets
        if ($opts['sheet_mode'] === 'all') {
            $starts = [];
            for ($i = 0; $i < $ss->getSheetCount(); $i++) {
                $det = slims_mxls_detect_header_row($ss->getSheet($i), 20);
                $starts[$i] = $det['data_start_row'];
            }
            $opts['sheet_data_starts'] = $starts;
        }

        $parsed = slims_mxls_build_rows_from_spreadsheet($ss, $opts);
        $pdo = DB::getInstance();
        $preview = slims_mxls_preview_rows($pdo, $parsed, $opts, 20);
        $jsonOut(['ok' => true, 'summary' => $preview['summary'], 'rows' => $preview['rows']]);
    } catch (\Throwable $e) {
        $jsonOut(['ok' => false, 'message' => $e->getMessage()]);
    }
}

if ($action === 'save_preset' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $in = $readJsonBody();
    $name = trim(strip_tags((string)($in['name'] ?? '')));
    if ($name === '' || mb_strlen($name, 'UTF-8') > 60) {
        $jsonOut(['ok' => false, 'message' => 'Nama preset harus 1–60 karakter.']);
    }
    $presets = slims_mxls_load_presets($dbs);
    $presets[$name] = [
        'col_map' => is_array($in['col_map'] ?? null) ? $in['col_map'] : [],
        'password_mode' => (string)($in['password_mode'] ?? 'nis'),
        'use_sheet_as_class' => !empty($in['use_sheet_as_class']),
        'copy_class_to_notes' => !empty($in['copy_class_to_notes']),
        'save_nisn_to_pin' => !empty($in['save_nisn_to_pin']),
        'saved_at' => date('Y-m-d H:i:s'),
    ];
    $ok = slims_mxls_save_presets($dbs, $presets);
    $jsonOut(['ok' => $ok, 'presets' => $presets, 'message' => $ok ? "Preset \"{$name}\" tersimpan." : 'Gagal menyimpan preset.']);
}

if ($action === 'delete_preset' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $in = $readJsonBody();
    $name = trim((string)($in['name'] ?? ''));
    $presets = slims_mxls_load_presets($dbs);
    unset($presets[$name]);
    $ok = slims_mxls_save_presets($dbs, $presets);
    $jsonOut(['ok' => $ok, 'presets' => $presets]);
}

if ($action === 'execute' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$can_write) {
        $jsonOut(['ok' => false, 'message' => 'Anda tidak memiliki izin menulis data anggota.'], 403);
    }
    $sess = $_SESSION['mxls_import'] ?? null;
    if (!is_array($sess) || empty($sess['path']) || !is_file($sess['path'])) {
        $jsonOut(['ok' => false, 'message' => 'Sesi upload sudah berakhir. Silakan upload ulang file Excel.']);
    }
    $in = $readJsonBody();
    $tStart = microtime(true);
    try {
        $loaded = slims_mxls_load_spreadsheet($sess['path'], (string)$sess['ext']);
        $ss = $loaded['spreadsheet'];
        $opts = [
            'sheet_mode' => (($in['sheet_mode'] ?? 'single') === 'all') ? 'all' : 'single',
            'sheet_index' => (int)($in['sheet_index'] ?? 0),
            'data_start_row' => max(1, (int)($in['data_start_row'] ?? 2)),
            'col_map' => is_array($in['col_map'] ?? null) ? $in['col_map'] : [],
            'password_mode' => (string)($in['password_mode'] ?? 'nis'),
            'fixed_password' => (string)($in['fixed_password'] ?? ''),
            'fallback_member_id' => !empty($in['fallback_member_id']),
            'update_password' => !empty($in['update_password']),
            'duplicate_mode' => (($in['duplicate_mode'] ?? 'skip') === 'update') ? 'update' : 'skip',
            'use_sheet_as_class' => !empty($in['use_sheet_as_class']),
            'copy_class_to_notes' => !empty($in['copy_class_to_notes']),
            'save_nisn_to_pin' => !empty($in['save_nisn_to_pin']),
            'default_register_date' => (string)($in['default_register_date'] ?? date('Y-m-d')),
            'default_expire_date' => (string)($in['default_expire_date'] ?? date('Y-m-d', strtotime('+1 year'))),
            'default_member_type_id' => (int)($in['default_member_type_id'] ?? 1),
            'auto_create_member_type' => !empty($in['auto_create_member_type']),
        ];
        if ((int)($opts['col_map']['member_id'] ?? 0) <= 0 || (int)($opts['col_map']['member_name'] ?? 0) <= 0) {
            $jsonOut(['ok' => false, 'message' => 'Kolom wajib ID Anggota / NIS dan Nama Lengkap harus dipetakan terlebih dahulu.']);
        }

        if ($opts['sheet_mode'] === 'all') {
            $starts = [];
            for ($i = 0; $i < $ss->getSheetCount(); $i++) {
                $det = slims_mxls_detect_header_row($ss->getSheet($i), 20);
                $starts[$i] = $det['data_start_row'];
            }
            $opts['sheet_data_starts'] = $starts;
        }

        $parsed = slims_mxls_build_rows_from_spreadsheet($ss, $opts);
        $pdo = DB::getInstance();
        $result = slims_mxls_execute_import($dbs, $pdo, $parsed, $opts);
        $elapsed = round(microtime(true) - $tStart, 2);

        $_SESSION['mxls_last_errors'] = $result['error_rows'];
        $origName = (string)($sess['orig_name'] ?? 'excel');
        $cleanupSessionFile();

        $c = $result['counts'];
        writeLog('staff', $_SESSION['uid'], 'membership', "Import Excel Siswa ({$origName}): +{$c['inserted']} baru, ~{$c['updated']} update, {$c['skipped']} lewati, {$c['errors']} error", 'Import', 'Add');

        $jsonOut([
            'ok' => true,
            'counts' => $c,
            'elapsed_sec' => $elapsed,
            'error_rows' => array_slice($result['error_rows'], 0, 30),
            'has_errors' => !empty($result['error_rows']),
            'file_name' => $origName,
        ]);
    } catch (\Throwable $e) {
        $jsonOut(['ok' => false, 'message' => $e->getMessage()]);
    }
}

// -----------------------------------------------------------------------------
// VIEW: STEP 2 (MAPPING + OPTIONS + PREVIEW)
// -----------------------------------------------------------------------------
$step = strtolower(trim((string)($_GET['step'] ?? 'upload')));
$memberTypes = slims_mxls_load_member_types($dbs);
$targetFields = slims_mxls_get_target_fields();
$presets = slims_mxls_load_presets($dbs);

if ($step === 'map' && !empty($_SESSION['mxls_import']['path']) && is_file($_SESSION['mxls_import']['path'])) {
    $sess = $_SESSION['mxls_import'];
    $loaded = slims_mxls_load_spreadsheet($sess['path'], (string)$sess['ext']);
    $ss = $loaded['spreadsheet'];
    $sheets = slims_mxls_get_sheet_info($ss);
    $sheetIdx = max(0, min(count($sheets) - 1, (int)($sess['sheet_index'] ?? 0)));
    $sheet = $ss->getSheet($sheetIdx);
    $headerRow = (int)($sess['header_row'] ?? 1);
    $parentRow = (int)($sess['header_parent_row'] ?? 0);
    $dataStartRow = (int)($sess['data_start_row'] ?? ($headerRow + 1));
    $columns = slims_mxls_extract_columns($sheet, $headerRow, $parentRow, $dataStartRow);
    $autoMap = slims_mxls_auto_map_columns($columns);
    $defaultReg = date('Y-m-d');
    $defaultExp = date('Y-m-d', strtotime('+1 year'));
    ?>
    <div class="menuBox">
      <div class="menuBoxInner importIcon">
        <div class="per_title d-flex flex-wrap align-items-center justify-content-between" style="gap:8px;">
          <h2>Import Excel Siswa — Langkah 2: Pemetaan &amp; Pratinjau</h2>
          <div class="d-flex flex-wrap" style="gap:6px;">
            <button type="button" class="btn btn-sm btn-outline-secondary" id="btnMxlsCancel">&larr; Ganti File</button>
            <a href="<?php echo MWB; ?>membership/index.php" class="btn btn-sm btn-outline-primary">Daftar Anggota</a>
          </div>
        </div>
        <div class="infoBox small">
          File: <strong><?php echo htmlspecialchars((string)$sess['orig_name'], ENT_QUOTES, 'UTF-8'); ?></strong>
          <span class="badge badge-info ml-1"><?php echo htmlspecialchars((string)$sess['format'], ENT_QUOTES, 'UTF-8'); ?></span>
          | Sheet ditemukan: <strong><?php echo count($sheets); ?></strong>
          | Header terdeteksi otomatis di baris <strong><?php echo $headerRow; ?></strong>
          <?php if ($parentRow > 0): ?>(+ grup baris <?php echo $parentRow; ?>)<?php endif; ?>
        </div>
      </div>
    </div>

    <div class="container-fluid px-3 pb-4" id="mxlsMapWrap">
      <!-- Baris Sheet & Header & Preset -->
      <div class="card mb-3 shadow-sm">
        <div class="card-header font-weight-bold d-flex flex-wrap align-items-center justify-content-between" style="gap:8px;">
          <span>1. Pengaturan Sheet, Baris Header &amp; Preset</span>
          <div class="d-flex flex-wrap align-items-center" style="gap:6px;">
            <select id="mxlsPresetSelect" class="form-control form-control-sm" style="width:auto;">
              <option value="">-- Muat Preset Tersimpan --</option>
              <?php foreach (array_keys($presets) as $pName): ?>
                <option value="<?php echo htmlspecialchars($pName, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($pName, ENT_QUOTES, 'UTF-8'); ?></option>
              <?php endforeach; ?>
            </select>
            <button type="button" class="btn btn-sm btn-outline-dark" id="btnSavePreset">Simpan Preset</button>
            <button type="button" class="btn btn-sm btn-outline-danger" id="btnDeletePreset">Hapus</button>
          </div>
        </div>
        <div class="card-body row align-items-end">
          <div class="col-md-3 mb-2">
            <label class="small mb-0">Mode Sheet</label>
            <select id="mxlsSheetMode" class="form-control form-control-sm">
              <option value="single">1 Sheet Dipilih</option>
              <?php if (count($sheets) > 1): ?>
                <option value="all">Semua Sheet Sekaligus (<?php echo count($sheets); ?> sheet)</option>
              <?php endif; ?>
            </select>
          </div>
          <div class="col-md-3 mb-2">
            <label class="small mb-0">Pilih Sheet</label>
            <select id="mxlsSheetIndex" class="form-control form-control-sm">
              <?php foreach ($sheets as $sh): ?>
                <option value="<?php echo $sh['index']; ?>" <?php echo $sh['index'] === $sheetIdx ? 'selected' : ''; ?>>
                  <?php echo htmlspecialchars($sh['name'], ENT_QUOTES, 'UTF-8'); ?> (<?php echo $sh['rows']; ?> brs)
                </option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-2 mb-2">
            <label class="small mb-0">Baris Header</label>
            <input type="number" min="1" max="50" id="mxlsHeaderRow" class="form-control form-control-sm" value="<?php echo $headerRow; ?>">
          </div>
          <div class="col-md-2 mb-2">
            <label class="small mb-0">Mulai Data Baris</label>
            <input type="number" min="2" max="60" id="mxlsDataStartRow" class="form-control form-control-sm" value="<?php echo $dataStartRow; ?>">
          </div>
          <div class="col-md-2 mb-2">
            <button type="button" class="btn btn-sm btn-primary btn-block" id="btnMxlsReparse">Baca Ulang Header</button>
          </div>
        </div>
      </div>

      <!-- Pemetaan Kolom -->
      <div class="card mb-3 shadow-sm">
        <div class="card-header font-weight-bold">2. Pemetaan Kolom Excel &rarr; Data Anggota SLiMS</div>
        <div class="card-body p-2">
          <div class="row" id="mxlsMappingGrid"></div>
          <div class="small text-muted px-2 pt-1">
            Tip: Jika Excel memisahkan <strong>Tingkat</strong> &amp; <strong>Rombel</strong>, petakan Tingkat ke <em>Kelas / Rombel</em> dan Rombel ke <em>Rombel / Jurusan (Gabung Kelas)</em>.
            Jika ada kolom <strong>NIS</strong> dan <strong>NISN</strong> sekaligus, NIS otomatis dipakai untuk <em>ID Anggota</em> &amp; <em>Password Default</em>, sedangkan NISN masuk ke <em>PIN</em>.
          </div>
        </div>
      </div>

      <!-- Opsi Password, Kelas & Duplikat -->
      <div class="card mb-3 shadow-sm">
        <div class="card-header font-weight-bold">3. Opsi Password Login OPAC, Kelas &amp; Duplikat</div>
        <div class="card-body row">
          <div class="col-md-3 mb-2">
            <label class="small mb-0 font-weight-bold">Default Password Login OPAC</label>
            <select id="mxlsPasswordMode" class="form-control form-control-sm">
              <option value="nis" selected>Sama dengan NIS (Default)</option>
              <option value="member_id">Sama dengan ID Anggota / NISN</option>
              <option value="birth_date">Tanggal Lahir (DDMMYYYY)</option>
              <option value="fixed">Password Tetap</option>
              <option value="column">Dari Kolom Excel (Password)</option>
              <option value="none">Kosongkan (Tanpa Password)</option>
            </select>
          </div>
          <div class="col-md-3 mb-2" id="mxlsFixedPwWrap" style="display:none;">
            <label class="small mb-0">Password Tetap</label>
            <input type="text" id="mxlsFixedPassword" class="form-control form-control-sm" placeholder="Contoh: 123456">
          </div>
          <div class="col-md-3 mb-2">
            <label class="small mb-0 font-weight-bold">Tipe Anggota Default</label>
            <select id="mxlsDefaultType" class="form-control form-control-sm">
              <?php foreach ($memberTypes as $mt): ?>
                <option value="<?php echo $mt['id']; ?>"><?php echo htmlspecialchars($mt['name'], ENT_QUOTES, 'UTF-8'); ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-3 mb-2">
            <label class="small mb-0 font-weight-bold">Jika ID Anggota Sudah Ada</label>
            <select id="mxlsDupMode" class="form-control form-control-sm">
              <option value="skip" selected>Lewati / Skip (Aman)</option>
              <option value="update">Perbarui / Update (Naik Kelas)</option>
            </select>
          </div>
          <div class="col-md-3 mb-2">
            <label class="small mb-0">Tanggal Daftar Default</label>
            <input type="date" id="mxlsRegDate" class="form-control form-control-sm" value="<?php echo $defaultReg; ?>">
          </div>
          <div class="col-md-3 mb-2">
            <label class="small mb-0">Berlaku Sampai Default</label>
            <input type="date" id="mxlsExpDate" class="form-control form-control-sm" value="<?php echo $defaultExp; ?>">
          </div>
          <div class="col-md-12 mt-2 d-flex flex-wrap" style="gap:16px; font-size:12px;">
            <label class="mb-0"><input type="checkbox" id="mxlsFallbackId" checked> Pakai ID Anggota jika kolom NIS kosong</label>
            <label class="mb-0"><input type="checkbox" id="mxlsUpdatePw"> Perbarui password saat mode Update</label>
            <label class="mb-0"><input type="checkbox" id="mxlsAutoCreateType"> Buat otomatis Tipe Anggota baru jika belum ada</label>
            <label class="mb-0"><input type="checkbox" id="mxlsSheetAsClass" checked> Pakai nama sheet sebagai Kelas jika kolom kosong</label>
            <label class="mb-0"><input type="checkbox" id="mxlsCopyClassNotes"> Salin Kelas juga ke Catatan (<code>member_notes</code>)</label>
            <label class="mb-0"><input type="checkbox" id="mxlsSaveNisnPin" checked> Simpan kolom PIN / NISN</label>
          </div>
          <div class="col-md-12 mt-2 small text-muted">
            Password disimpan ter-hash (<code>bcrypt</code>). Siswa dapat menggantinya sendiri nanti melalui
            <strong>OPAC Member Area &rarr; My Account &rarr; Change Password</strong>, atau diubah admin di daftar anggota / re-import mode Update.
          </div>
        </div>
      </div>

      <!-- Pratinjau 20 Baris -->
      <div class="card mb-3 shadow-sm">
        <div class="card-header d-flex flex-wrap align-items-center justify-content-between" style="gap:8px;">
          <strong>4. Pratinjau 20 Baris Pertama</strong>
          <div class="d-flex flex-wrap align-items-center" style="gap:8px;">
            <span id="mxlsPreviewBadges" class="small"></span>
            <button type="button" class="btn btn-sm btn-outline-primary" id="btnMxlsPreview">Perbarui Pratinjau</button>
          </div>
        </div>
        <div class="card-body p-2">
          <div id="mxlsPreviewTableWrap" class="table-responsive">
            <div class="text-muted small p-3">Memuat pratinjau...</div>
          </div>
        </div>
      </div>

      <div class="d-flex flex-wrap align-items-center justify-content-between" style="gap:10px;">
        <div id="mxlsExecStatus" class="small text-muted"></div>
        <button type="button" class="btn btn-success btn-lg" id="btnMxlsExecute">Konfirmasi &amp; Import Semua</button>
      </div>

      <div id="mxlsResultWrap" class="mt-3" style="display:none;"></div>
    </div>

    <script type="text/javascript">
      (function () {
        var selfUrl = <?php echo json_encode($selfUrl); ?>;
        var memberListUrl = <?php echo json_encode(MWB . 'membership/index.php'); ?>;
        var targetFields = <?php echo json_encode($targetFields); ?>;
        var columns = <?php echo json_encode($columns); ?>;
        var curMap = <?php echo json_encode($autoMap); ?>;
        var presets = <?php echo json_encode($presets); ?>;

        function esc(s) {
          return $('<div>').text(s == null ? '' : String(s)).html();
        }

        function renderMappingGrid() {
          var $g = $('#mxlsMappingGrid').empty();
          var optBase = '<option value="0">-- Tidak dipetakan --</option>';
          $.each(columns, function (_, c) {
            var samp = c.samples && c.samples.length ? ' (cth: ' + c.samples[0] + ')' : '';
            optBase += '<option value="' + c.index + '">[' + esc(c.letter) + '] ' + esc(c.header + samp) + '</option>';
          });
          $.each(targetFields, function (fKey, meta) {
            var reqMark = meta.required ? ' <span class="text-danger">*</span>' : '';
            var html = '<div class="col-md-4 mb-2 px-2">' +
              '<label class="small mb-0 font-weight-bold">' + esc(meta.label) + reqMark + '</label>' +
              '<select class="form-control form-control-sm mxls-map-sel" data-field="' + esc(fKey) + '">' + optBase + '</select>' +
              '</div>';
            var $el = $(html);
            $el.find('select').val(String(curMap[fKey] || 0));
            $g.append($el);
          });
        }

        function collectOptions() {
          var colMap = {};
          $('.mxls-map-sel').each(function () {
            colMap[$(this).attr('data-field')] = parseInt($(this).val(), 10) || 0;
          });
          return {
            sheet_mode: $('#mxlsSheetMode').val(),
            sheet_index: parseInt($('#mxlsSheetIndex').val(), 10) || 0,
            header_row: parseInt($('#mxlsHeaderRow').val(), 10) || 1,
            data_start_row: parseInt($('#mxlsDataStartRow').val(), 10) || 2,
            col_map: colMap,
            password_mode: $('#mxlsPasswordMode').val(),
            fixed_password: $('#mxlsFixedPassword').val(),
            fallback_member_id: $('#mxlsFallbackId').is(':checked') ? 1 : 0,
            update_password: $('#mxlsUpdatePw').is(':checked') ? 1 : 0,
            default_member_type_id: parseInt($('#mxlsDefaultType').val(), 10) || 1,
            auto_create_member_type: $('#mxlsAutoCreateType').is(':checked') ? 1 : 0,
            duplicate_mode: $('#mxlsDupMode').val(),
            use_sheet_as_class: $('#mxlsSheetAsClass').is(':checked') ? 1 : 0,
            copy_class_to_notes: $('#mxlsCopyClassNotes').is(':checked') ? 1 : 0,
            save_nisn_to_pin: $('#mxlsSaveNisnPin').is(':checked') ? 1 : 0,
            default_register_date: $('#mxlsRegDate').val(),
            default_expire_date: $('#mxlsExpDate').val()
          };
        }

        function runPreview() {
          $('#mxlsPreviewTableWrap').html('<div class="text-muted small p-3">Memvalidasi pratinjau...</div>');
          $.ajax({
            url: selfUrl + '?action=preview',
            method: 'POST',
            contentType: 'application/json; charset=utf-8',
            dataType: 'json',
            data: JSON.stringify(collectOptions())
          }).done(function (res) {
            if (!res || !res.ok) {
              $('#mxlsPreviewTableWrap').html('<div class="alert alert-danger m-2 small">' + esc((res && res.message) || 'Gagal membuat pratinjau.') + '</div>');
              return;
            }
            var s = res.summary;
            $('#mxlsPreviewBadges').html(
              '<span class="badge badge-secondary mr-1">Total: ' + s.total + '</span>' +
              '<span class="badge badge-success mr-1">Tambah: ' + s.insert + '</span>' +
              '<span class="badge badge-info mr-1">Update: ' + s.update + '</span>' +
              '<span class="badge badge-warning mr-1">Skip: ' + s.skip + '</span>' +
              '<span class="badge badge-danger">Error: ' + s.error + '</span>'
            );
            if (!res.rows || !res.rows.length) {
              $('#mxlsPreviewTableWrap').html('<div class="text-muted small p-3">Tidak ada baris data yang ditemukan pada sheet/baris ini.</div>');
              return;
            }
            var tbl = '<table class="table table-sm table-bordered mb-0" style="font-size:12px;">' +
              '<thead class="thead-light"><tr><th>Sheet</th><th>Brs</th><th>ID/NIS</th><th>Nama</th><th>L/P</th><th>Kelas</th><th>Tgl Lahir</th><th>HP</th><th>Password</th><th>Status</th></tr></thead><tbody>';
            $.each(res.rows, function (_, r) {
              var badgeCls = r.status === 'insert' ? 'badge-success' : (r.status === 'update' ? 'badge-info' : (r.status === 'skip' ? 'badge-warning' : 'badge-danger'));
              var badgeTxt = r.status === 'insert' ? 'Siap Tambah' : (r.status === 'update' ? 'Update' : (r.status === 'skip' ? 'Dilewati' : 'Error'));
              var notes = [].concat(r.errors || [], r.warnings || []).join('; ');
              tbl += '<tr>' +
                '<td>' + esc(r.sheet) + '</td>' +
                '<td>' + esc(r.row) + '</td>' +
                '<td><code>' + esc(r.member_id) + '</code></td>' +
                '<td>' + esc(r.member_name) + '</td>' +
                '<td>' + esc(r.gender) + '</td>' +
                '<td>' + esc(r.inst_name) + '</td>' +
                '<td>' + esc(r.birth_date) + '</td>' +
                '<td>' + esc(r.member_phone) + '</td>' +
                '<td class="text-muted">' + esc(r.password_info) + '</td>' +
                '<td><span class="badge ' + badgeCls + '">' + badgeTxt + '</span>' + (notes ? '<div class="small text-muted">' + esc(notes) + '</div>' : '') + '</td>' +
                '</tr>';
            });
            tbl += '</tbody></table>';
            $('#mxlsPreviewTableWrap').html(tbl);
          }).fail(function () {
            $('#mxlsPreviewTableWrap').html('<div class="alert alert-danger m-2 small">Gagal menghubungi server untuk pratinjau.</div>');
          });
        }

        function refreshPresetSelect() {
          var $sel = $('#mxlsPresetSelect').empty().append('<option value="">-- Muat Preset Tersimpan --</option>');
          $.each(presets, function (name) {
            $sel.append($('<option>').val(name).text(name));
          });
        }

        renderMappingGrid();
        runPreview();

        $(document).off('.mxlsMap')
          .on('change.mxlsMap', '#mxlsPasswordMode', function () {
            $('#mxlsFixedPwWrap').toggle($(this).val() === 'fixed');
            runPreview();
          })
          .on('change.mxlsMap', '.mxls-map-sel, #mxlsDupMode, #mxlsFallbackId, #mxlsUpdatePw, #mxlsSheetAsClass, #mxlsCopyClassNotes, #mxlsSaveNisnPin, #mxlsSheetMode', runPreview)
          .on('click.mxlsMap', '#btnMxlsPreview', runPreview)
          .on('click.mxlsMap', '#btnMxlsReparse', function () {
            $.ajax({
              url: selfUrl + '?action=reparse',
              method: 'POST',
              contentType: 'application/json; charset=utf-8',
              dataType: 'json',
              data: JSON.stringify({
                sheet_mode: $('#mxlsSheetMode').val(),
                sheet_index: parseInt($('#mxlsSheetIndex').val(), 10) || 0,
                header_row: parseInt($('#mxlsHeaderRow').val(), 10) || 1,
                data_start_row: parseInt($('#mxlsDataStartRow').val(), 10) || 2
              })
            }).done(function (res) {
              if (res && res.ok) {
                columns = res.columns;
                curMap = res.auto_map;
                $('#mxlsHeaderRow').val(res.header_row);
                $('#mxlsDataStartRow').val(res.data_start_row);
                renderMappingGrid();
                runPreview();
              } else if (top.toastr) {
                top.toastr.error((res && res.message) || 'Gagal membaca ulang header.');
              }
            });
          })
          .on('change.mxlsMap', '#mxlsPresetSelect', function () {
            var name = $(this).val();
            if (!name || !presets[name]) return;
            var p = presets[name];
            if (p.col_map) {
              curMap = p.col_map;
              $('.mxls-map-sel').each(function () {
                var fk = $(this).attr('data-field');
                $(this).val(String(curMap[fk] || 0));
              });
            }
            if (p.password_mode) $('#mxlsPasswordMode').val(p.password_mode).trigger('change');
            $('#mxlsSheetAsClass').prop('checked', Boolean(p.use_sheet_as_class));
            $('#mxlsCopyClassNotes').prop('checked', Boolean(p.copy_class_to_notes));
            $('#mxlsSaveNisnPin').prop('checked', Boolean(p.save_nisn_to_pin));
            runPreview();
          })
          .on('click.mxlsMap', '#btnSavePreset', function () {
            var name = prompt('Nama preset pemetaan (contoh: Dapodik SD 2026):');
            if (!name) return;
            var opts = collectOptions();
            $.ajax({
              url: selfUrl + '?action=save_preset',
              method: 'POST',
              contentType: 'application/json; charset=utf-8',
              dataType: 'json',
              data: JSON.stringify({
                name: name,
                col_map: opts.col_map,
                password_mode: opts.password_mode,
                use_sheet_as_class: opts.use_sheet_as_class,
                copy_class_to_notes: opts.copy_class_to_notes,
                save_nisn_to_pin: opts.save_nisn_to_pin
              })
            }).done(function (res) {
              if (res && res.ok) {
                presets = res.presets;
                refreshPresetSelect();
                if (top.toastr) top.toastr.success(res.message);
              }
            });
          })
          .on('click.mxlsMap', '#btnDeletePreset', function () {
            var name = $('#mxlsPresetSelect').val();
            if (!name) return;
            if (!confirm('Hapus preset "' + name + '"?')) return;
            $.ajax({
              url: selfUrl + '?action=delete_preset',
              method: 'POST',
              contentType: 'application/json; charset=utf-8',
              dataType: 'json',
              data: JSON.stringify({ name: name })
            }).done(function (res) {
              if (res && res.ok) {
                presets = res.presets;
                refreshPresetSelect();
              }
            });
          })
          .on('click.mxlsMap', '#btnMxlsCancel', function () {
            $.get(selfUrl + '?action=cancel', function () {
              $('#mainContent').simbioAJAX(selfUrl);
            });
          })
          .on('click.mxlsMap', '#btnMxlsExecute', function () {
            var opts = collectOptions();
            if (!opts.col_map.member_id || !opts.col_map.member_name) {
              alert('Kolom wajib ID Anggota / NIS dan Nama Lengkap harus dipetakan terlebih dahulu.');
              return;
            }
            var $btn = $(this).prop('disabled', true).text('Memproses Import...');
            $('#mxlsExecStatus').text('Sedang menyimpan data siswa ke database...');
            $.ajax({
              url: selfUrl + '?action=execute',
              method: 'POST',
              contentType: 'application/json; charset=utf-8',
              dataType: 'json',
              data: JSON.stringify(opts)
            }).done(function (res) {
              if (!res || !res.ok) {
                $btn.prop('disabled', false).text('Konfirmasi & Import Semua');
                $('#mxlsExecStatus').html('<span class="text-danger">' + esc((res && res.message) || 'Import gagal.') + '</span>');
                return;
              }
              var c = res.counts;
              var errHtml = '';
              if (res.has_errors) {
                errHtml += '<div class="mt-2"><a href="' + selfUrl + '?action=download_errors&format=xlsx" class="btn btn-sm btn-outline-danger notAJAX mr-1">Unduh Laporan Error (.xlsx)</a>' +
                  '<a href="' + selfUrl + '?action=download_errors&format=csv" class="btn btn-sm btn-outline-secondary notAJAX">Unduh Laporan Error (.csv)</a></div>';
              }
              var card = '<div class="card border-success shadow-sm">' +
                '<div class="card-header bg-success text-white font-weight-bold">Import Selesai (' + esc(res.elapsed_sec) + ' detik) — ' + esc(res.file_name) + '</div>' +
                '<div class="card-body">' +
                '<div class="row text-center mb-2">' +
                '<div class="col"><div class="h4 mb-0">' + c.total + '</div><div class="small text-muted">Total Dibaca</div></div>' +
                '<div class="col"><div class="h4 mb-0 text-success">' + c.inserted + '</div><div class="small text-muted">Ditambahkan</div></div>' +
                '<div class="col"><div class="h4 mb-0 text-info">' + c.updated + '</div><div class="small text-muted">Diperbarui</div></div>' +
                '<div class="col"><div class="h4 mb-0 text-warning">' + c.skipped + '</div><div class="small text-muted">Dilewati</div></div>' +
                '<div class="col"><div class="h4 mb-0 text-danger">' + c.errors + '</div><div class="small text-muted">Gagal</div></div>' +
                '</div>' + errHtml +
                '<div class="mt-3 d-flex flex-wrap" style="gap:8px;">' +
                '<a href="' + selfUrl + '" class="btn btn-sm btn-primary">Import File Lain</a>' +
                '<a href="' + memberListUrl + '" class="btn btn-sm btn-outline-dark">Lihat Daftar Anggota</a>' +
                '</div></div></div>';
              $('#mxlsResultWrap').html(card).show();
              $('#mxlsExecStatus').text('✓ Import selesai.');
              $btn.hide();
              if (top.toastr) top.toastr.success('Import selesai: ' + c.inserted + ' ditambah, ' + c.updated + ' diperbarui.');
            }).fail(function () {
              $btn.prop('disabled', false).text('Konfirmasi & Import Semua');
              $('#mxlsExecStatus').html('<span class="text-danger">Gagal menghubungi server.</span>');
            });
          });
      })();
    </script>
    <?php
    exit;
}

// -----------------------------------------------------------------------------
// VIEW: STEP 1 (UPLOAD & TEMPLATE DOWNLOAD)
// -----------------------------------------------------------------------------
?>
<div class="menuBox">
  <div class="menuBoxInner importIcon">
    <div class="per_title d-flex flex-wrap align-items-center justify-content-between" style="gap:8px;">
      <h2>Import Excel Siswa</h2>
      <div class="d-flex flex-wrap" style="gap:6px;">
        <a href="<?php echo $selfUrl; ?>?action=download_template" class="btn btn-sm btn-success notAJAX">Download Template Excel (.xlsx)</a>
        <a href="<?php echo MWB; ?>membership/import.php" class="btn btn-sm btn-outline-secondary">Import CSV Lama</a>
        <a href="<?php echo MWB; ?>membership/index.php" class="btn btn-sm btn-outline-primary">Daftar Anggota</a>
      </div>
    </div>
    <div class="infoBox small">
      Mendukung berbagai format spreadsheet: <strong>.xlsx</strong>, <strong>.xls</strong> (termasuk ekspor <strong>Dapodik/EMIS</strong>), <strong>.ods</strong>, <strong>.csv</strong> (auto-detect <code>,</code> / <code>;</code> / Tab), <strong>.tsv</strong>, <strong>.xml</strong>, <strong>.slk</strong>, <strong>.gnumeric</strong>.
      Default password login OPAC siswa adalah <strong>NIS</strong> (bisa diganti di langkah berikutnya, atau oleh siswa sendiri di OPAC).
    </div>
  </div>
</div>

<div class="container-fluid px-3 pb-4">
  <div class="card shadow-sm mb-3">
    <div class="card-header font-weight-bold">Langkah 1 — Upload File Excel / Spreadsheet Siswa</div>
    <div class="card-body">
      <form id="mxlsUploadForm" enctype="multipart/form-data">
        <div class="form-group">
          <div class="custom-file" style="max-width:560px;">
            <input type="file" class="custom-file-input" id="mxlsFileInput" name="excelFile" accept=".xlsx,.xlsm,.xls,.ods,.csv,.tsv,.xml,.slk,.gnumeric" required>
            <label class="custom-file-label" for="mxlsFileInput">Pilih file Excel / CSV siswa...</label>
          </div>
          <small class="form-text text-muted">
            Maksimum <?php echo round(max(1024 * 1024, ((int)($sysconf['max_upload'] ?? 4096)) * 1024) / 1048576, 1); ?> MB.
            Urutan kolom bebas — sistem otomatis mendeteksi sheet, baris header (1–20), nama kolom, tanggal Indonesia, &amp; angka 0 di depan.
          </small>
        </div>
        <button type="submit" class="btn btn-primary" id="btnMxlsUpload" <?php echo !$can_write ? 'disabled' : ''; ?>>
          Upload &amp; Lanjut ke Pratinjau &rarr;
        </button>
        <span id="mxlsUploadStatus" class="small text-muted ml-2"></span>
      </form>
    </div>
  </div>

  <div class="card bg-light border-0">
    <div class="card-body small py-3">
      <strong>Fleksibilitas &amp; Batasan Format:</strong>
      <ul class="mb-0 mt-1 pl-3">
        <li>Tidak wajib memakai template — file Excel sekolah dengan kop judul di baris atas, multi-sheet per kelas, atau header 2 tingkat tetap bisa dipetakan otomatis.</li>
        <li><strong>Default Password OPAC:</strong> otomatis menggunakan <strong>NIS</strong> (di-hash <code>bcrypt</code>). Siswa bisa menggantinya sendiri di <em>OPAC Member Area &rarr; My Account &rarr; Change Password</em>.</li>
        <li>Kelas/Rombel disimpan di kolom <code>inst_name</code> (sudah tampil di daftar &amp; kartu anggota SLiMS).</li>
        <li>Batasan: file PDF/gambar hasil scan, file Excel yang dikunci password enkripsi, serta layout kartu biodata menyamping (non-tabel) tidak dapat dibaca otomatis.</li>
      </ul>
    </div>
  </div>
</div>

<script type="text/javascript">
  (function () {
    var selfUrl = <?php echo json_encode($selfUrl); ?>;
    $(document).off('.mxlsUp')
      .on('change.mxlsUp', '#mxlsFileInput', function () {
        var name = ($(this).val() || '').replace(/\\/g, '/').replace(/.*\//, '');
        $(this).siblings('.custom-file-label').text(name || 'Pilih file Excel / CSV siswa...');
      })
      .on('submit.mxlsUp', '#mxlsUploadForm', function (ev) {
        ev.preventDefault();
        var input = document.getElementById('mxlsFileInput');
        if (!input || !input.files || !input.files.length) {
          alert('Pilih file Excel/CSV terlebih dahulu.');
          return;
        }
        var fd = new FormData();
        fd.append('excelFile', input.files[0]);
        var $btn = $('#btnMxlsUpload').prop('disabled', true);
        $('#mxlsUploadStatus').removeClass('text-danger').addClass('text-muted').text('Membaca file spreadsheet...');
        $.ajax({
          url: selfUrl + '?action=upload',
          method: 'POST',
          data: fd,
          processData: false,
          contentType: false,
          dataType: 'json'
        }).done(function (res) {
          $btn.prop('disabled', false);
          if (res && res.ok) {
            $('#mainContent').simbioAJAX(selfUrl + '?step=map');
          } else {
            $('#mxlsUploadStatus').removeClass('text-muted').addClass('text-danger').text((res && res.message) || 'Upload gagal.');
          }
        }).fail(function () {
          $btn.prop('disabled', false);
          $('#mxlsUploadStatus').removeClass('text-muted').addClass('text-danger').text('Gagal mengunggah file ke server.');
        });
      });
  })();
</script>
