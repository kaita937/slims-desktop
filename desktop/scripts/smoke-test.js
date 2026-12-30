'use strict';

const assert = require('assert');
const crypto = require('crypto');
const { execFileSync } = require('child_process');
const fs = require('fs');
const http = require('http');
const os = require('os');
const path = require('path');
const QRCode = require('qrcode');

const AdmZip = require('adm-zip');

const { resolveAppPaths, initializeDataDirectories } = require('../src/services/paths');
const { findFreePort } = require('../src/services/ports');
const DatabaseService = require('../src/services/database');
const WebServerService = require('../src/services/webserver');
const HotfixService = require('../src/services/hotfix');
const { getLanIpv4Candidates } = require('../src/services/lan-info');
const {
  safeRemoveDir,
  cleanupStalePortableTempFiles,
  extractZipFast
} = require('../src/services/portable-fs');

class CookieJar {
  constructor() {
    this.cookies = new Map();
  }
  update(setCookieHeaders) {
    if (!setCookieHeaders) return;
    const list = Array.isArray(setCookieHeaders) ? setCookieHeaders : [setCookieHeaders];
    for (const raw of list) {
      const pair = raw.split(';')[0];
      const idx = pair.indexOf('=');
      if (idx > 0) {
        this.cookies.set(pair.slice(0, idx).trim(), pair.slice(idx + 1).trim());
      }
    }
  }
  toHeader() {
    return Array.from(this.cookies.entries()).map(([k, v]) => `${k}=${v}`).join('; ');
  }
}

function httpRequest(urlStr, options = {}, body = null, jar = null) {
  return new Promise((resolve, reject) => {
    const u = new URL(urlStr);
    const headers = { ...(options.headers || {}) };
    if (jar) {
      const ch = jar.toHeader();
      if (ch) headers.Cookie = ch;
    }
    if (body !== null) {
      headers['Content-Length'] = Buffer.byteLength(body);
    }

    const req = http.request({
      hostname: u.hostname,
      port: u.port,
      path: u.pathname + u.search,
      method: options.method || 'GET',
      headers,
      timeout: 15000
    }, (res) => {
      if (jar) jar.update(res.headers['set-cookie']);
      const chunks = [];
      res.on('data', (c) => chunks.push(c));
      res.on('end', () => resolve({
        statusCode: res.statusCode,
        headers: res.headers,
        body: Buffer.concat(chunks)
      }));
    });
    req.on('error', reject);
    req.on('timeout', () => { req.destroy(); reject(new Error(`Timeout: ${urlStr}`)); });
    if (body !== null) req.write(body);
    req.end();
  });
}

async function run() {
  const desktopDir = path.resolve(__dirname, '..');
  const pkg = JSON.parse(fs.readFileSync(path.join(desktopDir, 'package.json'), 'utf8'));
  const appVersion = String(pkg.version || '9.8.4').trim();
  // Place smoke storage outside DocumentRoot (mirrors %LOCALAPPDATA%\SLiMS-Desktop) so root .htaccess
  // dot-directory rewrite rules do not block aliased /images, /files, or /repository requests.
  const tmpData = path.join(os.tmpdir(), 'slims-desktop-smoke-data');
  if (fs.existsSync(tmpData)) fs.rmSync(tmpData, { recursive: true, force: true });

  const paths = resolveAppPaths({
    isPackaged: false,
    appDir: desktopDir,
    appVersion,
    dataDirOverride: tmpData
  });
  initializeDataDirectories(paths);

  const dbPort = await findFreePort(33089);
  const httpPort = await findFreePort(18990);

  const db = new DatabaseService(paths, { port: dbPort, appVersion });
  let web = new WebServerService(paths, { httpPort, dbPort, lanAccessEnabled: false });

  try {
    console.log('[1/14] Starting MariaDB, initializing clean database, & running migrations...');
    await db.start((s) => console.log('   DB:', s));
    assert.strictEqual(db.isFirstBoot, true, 'Expected first boot database initialization');
    const migRow = db.execSql("SELECT setting_value FROM setting WHERE setting_name='slims_desktop_schema_version';", 'slims').trim();
    assert.ok(migRow.includes('9.8.1'), `Expected 9.8.1 migration applied, got: ${migRow}`);

    console.log('[2/14] Starting Apache + PHP 8.3 (local-only mode)...');
    await web.start((s) => console.log('   WEB:', s));

    console.log('[3/14] Checking login page & CSRF token...');
    const jar = new CookieJar();
    const loginPage = await httpRequest(`${web.baseUrl}/index.php?p=login`, {}, null, jar);
    assert.strictEqual(loginPage.statusCode, 200, 'Login page must return 200');
    const loginHtml = loginPage.body.toString('utf8');
    const csrfMatch = loginHtml.match(/name=["'](_csrf_token_[^"']+)["'][^>]*value=["']([^"']+)["']/i)
      || loginHtml.match(/value=["']([^"']+)["'][^>]*name=["'](_csrf_token_[^"']+)["']/i);
    assert.ok(csrfMatch, 'CSRF token must exist in login form');
    const csrfName = csrfMatch[1].startsWith('_csrf_token_') ? csrfMatch[1] : csrfMatch[2];
    const csrfToken = csrfMatch[1].startsWith('_csrf_token_') ? csrfMatch[2] : csrfMatch[1];

    console.log('[4/14] Authenticating as admin/admin...');
    const form = new URLSearchParams({
      [csrfName]: csrfToken,
      userName: 'admin',
      passWord: 'admin',
      logMeIn: 'Login'
    }).toString();

    const postLogin = await httpRequest(`${web.baseUrl}/index.php?p=login`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' }
    }, form, jar);
    assert.ok([200, 302, 303].includes(postLogin.statusCode), `Unexpected login POST status: ${postLogin.statusCode}`);

    const adminRes = await httpRequest(`${web.baseUrl}/admin/index.php`, {}, null, jar);
    assert.strictEqual(adminRes.statusCode, 200, 'Admin dashboard must return 200');
    const adminHtml = adminRes.body.toString('utf8');
    assert.ok(adminHtml.includes('logout.php'), 'Admin dashboard must contain logout.php');

    console.log('[5/14] Verifying PEAR File_MARC module inside running Apache + PHP...');
    const marcRes = await httpRequest(`${web.baseUrl}/admin/modules/bibliography/marcexport.php`, {}, null, jar);
    assert.strictEqual(marcRes.statusCode, 200, 'MARC export endpoint must return 200');
    const marcHtml = marcRes.body.toString('utf8');
    assert.ok(!marcHtml.includes('packages need to be installed'), 'PEAR File_MARC must be detected as installed');

    console.log('[6/14] Checking OPAC, Visitor Counter, and blocked /install...');
    const opacRes = await httpRequest(`${web.baseUrl}/index.php`);
    assert.strictEqual(opacRes.statusCode, 200, 'OPAC must return 200');

    const visitorRes = await httpRequest(`${web.baseUrl}/index.php?p=visitor`);
    assert.strictEqual(visitorRes.statusCode, 200, 'Visitor counter must return 200');

    const installRes = await httpRequest(`${web.baseUrl}/install/index.php`);
    assert.strictEqual(installRes.statusCode, 403, 'Direct /install access must be blocked (403)');

    console.log('[7/14] Checking Minigalnano thumbnail cache writes into SLIMS_DATA_DIR...');
    const thumbRes = await httpRequest(`${web.baseUrl}/lib/minigalnano/createthumb.php?filename=images/default/image.png&width=120`);
    assert.strictEqual(thumbRes.statusCode, 200, 'Thumbnail endpoint must return 200');
    const cacheDir = path.join(paths.imagesDir, 'cache');
    const cachedFiles = fs.readdirSync(cacheDir);
    assert.ok(cachedFiles.length > 0, 'Expected cached thumbnail inside SLIMS_DATA_DIR/storage/images/cache');

    console.log('[8/14] Verifying WiFi / LAN mode (OPAC + Visitor + /admin over LAN IP + QR Code)...');
    await web.stop();
    const lanPort = await findFreePort(18995, '0.0.0.0');
    web = new WebServerService(paths, {
      httpPort: lanPort,
      dbPort,
      lanAccessEnabled: true,
      lanAllowAdmin: true
    });
    await web.start();

    const qrDataUri = await QRCode.toDataURL(`http://127.0.0.1:${lanPort}/admin/`);
    assert.ok(qrDataUri.startsWith('data:image/png;base64,'), 'QRCode must generate PNG data URI');

    const candidates = getLanIpv4Candidates();
    const testHost = candidates.length > 0 ? candidates[0].address : '127.0.0.1';
    const lanBase = `http://${testHost}:${lanPort}`;
    console.log(`   Testing LAN host: ${lanBase}`);

    const lanOpac = await httpRequest(`${lanBase}/index.php`);
    assert.strictEqual(lanOpac.statusCode, 200, 'LAN OPAC must return 200');

    const lanVisitor = await httpRequest(`${lanBase}/index.php?p=visitor`);
    assert.strictEqual(lanVisitor.statusCode, 200, 'LAN Visitor must return 200');

    // Full /admin login over LAN IP!
    const lanJar = new CookieJar();
    const lanLoginPage = await httpRequest(`${lanBase}/index.php?p=login`, {}, null, lanJar);
    assert.strictEqual(lanLoginPage.statusCode, 200, 'LAN Admin login page must return 200');
    const lanHtml = lanLoginPage.body.toString('utf8');
    const lanCsrf = lanHtml.match(/name=["'](_csrf_token_[^"']+)["'][^>]*value=["']([^"']+)["']/i)
      || lanHtml.match(/value=["']([^"']+)["'][^>]*name=["'](_csrf_token_[^"']+)["']/i);
    assert.ok(lanCsrf, 'LAN login form CSRF token must exist');
    const lName = lanCsrf[1].startsWith('_csrf_token_') ? lanCsrf[1] : lanCsrf[2];
    const lVal = lanCsrf[1].startsWith('_csrf_token_') ? lanCsrf[2] : lanCsrf[1];

    await httpRequest(`${lanBase}/index.php?p=login`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' }
    }, new URLSearchParams({
      [lName]: lVal,
      userName: 'admin',
      passWord: 'admin',
      logMeIn: 'Login'
    }).toString(), lanJar);

    const lanAdminDash = await httpRequest(`${lanBase}/admin/index.php`, {}, null, lanJar);
    assert.strictEqual(lanAdminDash.statusCode, 200, 'LAN /admin/index.php must return 200');
    assert.ok(lanAdminDash.body.toString('utf8').includes('logout.php'), 'LAN /admin dashboard must pass session checksum and show logout.php');

    console.log('[9/14] Checking mysqldump backup...');
    const dumpPath = path.join(paths.tempDir, 'smoke-dump.sql');
    await db.dumpDatabase(dumpPath);
    const dumpStat = fs.statSync(dumpPath);
    assert.ok(dumpStat.size > 10000, `Expected non-empty SQL dump, got ${dumpStat.size} bytes`);

    console.log('[10/14] Verifying uninstall-app.ps1 sandbox (Keep-Data & Full-Delete modes)...');
    const uninstSandbox = path.join(desktopDir, '.tmp', 'uninstall-sandbox');
    if (fs.existsSync(uninstSandbox)) fs.rmSync(uninstSandbox, { recursive: true, force: true });

    // Mode A: Keep Data (program files removed, data/ preserved)
    const keepAppDir = path.join(uninstSandbox, 'keep-app');
    const keepElectronCache = path.join(uninstSandbox, 'keep-electron-cache');
    fs.mkdirSync(path.join(keepAppDir, 'resources'), { recursive: true });
    fs.mkdirSync(path.join(keepAppDir, 'data', 'mariadb'), { recursive: true });
    fs.mkdirSync(keepElectronCache, { recursive: true });
    fs.writeFileSync(path.join(keepAppDir, 'SLiMS Desktop.exe'), 'dummy-exe');
    fs.writeFileSync(path.join(keepAppDir, 'portable.flag'), 'portable');
    fs.writeFileSync(path.join(keepAppDir, 'resources', 'app.asar'), 'dummy-asar');
    fs.writeFileSync(path.join(keepAppDir, 'data', 'mariadb', 'keep.marker'), 'PRECIOUS_LIBRARY_DATA');
    fs.writeFileSync(path.join(keepElectronCache, 'Cookies'), 'cache');

    execFileSync('powershell.exe', [
      '-NoProfile',
      '-ExecutionPolicy', 'Bypass',
      '-File', paths.uninstallScriptPath,
      '-AppPid', '0',
      '-Mode', 'portable',
      '-TargetDir', keepAppDir,
      '-DataDir', path.join(keepAppDir, 'data'),
      '-ElectronAppDataDir', keepElectronCache,
      '-Silent'
    ], { windowsHide: true, timeout: 20000 });

    assert.strictEqual(fs.existsSync(path.join(keepAppDir, 'SLiMS Desktop.exe')), false, 'Keep-Data mode must remove SLiMS Desktop.exe');
    assert.strictEqual(fs.existsSync(path.join(keepAppDir, 'resources')), false, 'Keep-Data mode must remove resources/');
    assert.strictEqual(fs.existsSync(keepElectronCache), false, 'Keep-Data mode must remove Electron cache dir');
    assert.strictEqual(
      fs.readFileSync(path.join(keepAppDir, 'data', 'mariadb', 'keep.marker'), 'utf8'),
      'PRECIOUS_LIBRARY_DATA',
      'Keep-Data mode MUST preserve data/ directory untouched!'
    );

    // Mode B: Full Delete (-DeleteData removes program AND data/)
    const fullAppDir = path.join(uninstSandbox, 'full-app');
    fs.mkdirSync(path.join(fullAppDir, 'data', 'mariadb'), { recursive: true });
    fs.writeFileSync(path.join(fullAppDir, 'SLiMS Desktop.exe'), 'dummy-exe');
    fs.writeFileSync(path.join(fullAppDir, 'data', 'mariadb', 'delete.marker'), 'TO_BE_DELETED');

    execFileSync('powershell.exe', [
      '-NoProfile',
      '-ExecutionPolicy', 'Bypass',
      '-File', paths.uninstallScriptPath,
      '-AppPid', '0',
      '-Mode', 'portable',
      '-TargetDir', fullAppDir,
      '-DataDir', path.join(fullAppDir, 'data'),
      '-DeleteData',
      '-Silent'
    ], { windowsHide: true, timeout: 20000 });

    assert.strictEqual(fs.existsSync(fullAppDir), false, 'Full-Delete mode must completely remove TargetDir including data/');
    fs.rmSync(uninstSandbox, { recursive: true, force: true });

    console.log('[11/14] Verifying ASAR-safe portable staging cleanup & zip extraction...');
    const updTempDir = path.join(desktopDir, '.tmp', 'updater-sandbox');
    safeRemoveDir(updTempDir);
    fs.mkdirSync(path.join(updTempDir, 'mpdf'), { recursive: true });
    fs.writeFileSync(path.join(updTempDir, 'mpdf', 'keep.txt'), 'keep');
    const staleStage = path.join(updTempDir, 'portable-staged-9.8.2');
    fs.mkdirSync(path.join(staleStage, 'resources'), { recursive: true });
    fs.writeFileSync(path.join(staleStage, 'resources', 'app.asar'), 'stale-asar');
    const staleZip = path.join(updTempDir, 'portable-update-9.8.2.zip');
    fs.writeFileSync(staleZip, 'stale-zip');
    const stalePart = path.join(updTempDir, 'portable-update-9.8.3-1.zip.part');
    fs.writeFileSync(stalePart, 'stale-part');

    const cleanupRes = cleanupStalePortableTempFiles(updTempDir);
    assert.strictEqual(fs.existsSync(staleStage), false, 'cleanupStalePortableTempFiles must remove portable-staged-* dir with app.asar');
    assert.strictEqual(fs.existsSync(staleZip), false, 'cleanupStalePortableTempFiles must remove portable-update-*.zip');
    assert.strictEqual(fs.existsSync(stalePart), false, 'cleanupStalePortableTempFiles must remove portable-update-*.part');
    assert.strictEqual(fs.existsSync(path.join(updTempDir, 'mpdf', 'keep.txt')), true, 'cleanupStalePortableTempFiles must preserve non-updater temp files');
    assert.strictEqual(cleanupRes.failed.length, 0, 'Expected zero cleanup failures');

    // Also test extractZipFast replacing a pre-existing directory containing resources/app.asar
    const testZipPath = path.join(updTempDir, 'mock-release.zip');
    const targetStageDir = path.join(updTempDir, 'portable staged target');
    fs.mkdirSync(path.join(targetStageDir, 'resources'), { recursive: true });
    fs.writeFileSync(path.join(targetStageDir, 'resources', 'app.asar'), 'old-asar-should-be-replaced');

    const z = new AdmZip();
    z.addFile('SLiMS Desktop.exe', Buffer.from('new-exe'));
    z.addFile('resources/app.asar', Buffer.from('new-asar-content'));
    z.writeZip(testZipPath);

    await extractZipFast(testZipPath, targetStageDir);
    assert.strictEqual(
      fs.readFileSync(path.join(targetStageDir, 'resources', 'app.asar'), 'utf8'),
      'new-asar-content',
      'extractZipFast must cleanly overwrite stale staging directory containing resources/app.asar'
    );
    assert.strictEqual(safeRemoveDir(updTempDir), true, 'safeRemoveDir must remove updater sandbox cleanly');

    console.log('[12/14] Verifying System search_engine default, importSampleData auto-index, & Bibliographic List fallback...');
    const sysCfgRes = await httpRequest(`${lanBase}/admin/modules/system/index.php`, {}, null, lanJar);
    assert.strictEqual(sysCfgRes.statusCode, 200, 'System Configuration page must return 200');
    const sysCfgHtml = sysCfgRes.body.toString('utf8');
    assert.match(
      sysCfgHtml,
      /<option\s+value="SLiMS\\SearchEngine\\FuzzySearchEngine"\s+selected/i,
      'System Configuration dropdown must reflect active FuzzySearchEngine by default'
    );

    await db.importSampleData();
    const afterSample = db.execSql(
      'SELECT (SELECT COUNT(*) FROM biblio), (SELECT COUNT(*) FROM search_biblio), (SELECT COUNT(*) FROM index_words), (SELECT COUNT(*) FROM item), (SELECT COUNT(*) FROM member), (SELECT COUNT(*) FROM loan);',
      'slims'
    ).trim().split(/\s+/).map(Number);
    assert.strictEqual(afterSample[0], 21, 'importSampleData must insert 21 biblio rows');
    assert.strictEqual(afterSample[1], 21, 'importSampleData must auto-index 21 search_biblio rows');
    assert.ok(afterSample[2] > 0, 'importSampleData must auto-index index_words');
    assert.strictEqual(afterSample[3], 30, 'importSampleData must insert 30 item rows');
    assert.strictEqual(afterSample[4], 6, 'importSampleData must insert 6 member rows for OPAC');
    assert.strictEqual(afterSample[5], 8, 'importSampleData must insert 8 loan rows');
    assert.ok(fs.existsSync(path.join(paths.imagesDir, 'docs', 'laskar_pelangi.jpg')), 'importSampleData must generate cover images');
    assert.ok(fs.existsSync(path.join(paths.imagesDir, 'persons', 'member_m0001.png')), 'importSampleData must generate member avatar images');
    assert.ok(fs.existsSync(path.join(paths.repositoryDir, 'cathedral-bazaar.pdf')), 'importSampleData must generate sample PDF attachments');

    // Verify OPAC Member Area login with dummy member M0001 / 123456
    const memberJar = new CookieJar();
    const memberLoginPage = await httpRequest(`${lanBase}/index.php?p=member`, {}, null, memberJar);
    assert.strictEqual(memberLoginPage.statusCode, 200, 'OPAC Member page must return 200');
    const memberHtml = memberLoginPage.body.toString('utf8');
    const mCsrf = memberHtml.match(/name=["'](_csrf_token_[^"']+)["'][^>]*value=["']([^"']+)["']/i)
      || memberHtml.match(/value=["']([^"']+)["'][^>]*name=["'](_csrf_token_[^"']+)["']/i);
    assert.ok(mCsrf, 'OPAC Member login form CSRF token must exist');
    const mCsrfName = mCsrf[1].startsWith('_csrf_token_') ? mCsrf[1] : mCsrf[2];
    const mCsrfVal = mCsrf[1].startsWith('_csrf_token_') ? mCsrf[2] : mCsrf[1];

    const memberPost = await httpRequest(`${lanBase}/index.php?p=member`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' }
    }, new URLSearchParams({
      [mCsrfName]: mCsrfVal,
      memberID: 'M0001',
      memberPassWord: '123456',
      logMeIn: 'Login'
    }).toString(), memberJar);
    assert.ok([200, 302, 303].includes(memberPost.statusCode), `Unexpected OPAC Member login status: ${memberPost.statusCode}`);

    const memberAreaRes = await httpRequest(`${lanBase}/index.php?p=member`, {}, null, memberJar);
    assert.strictEqual(memberAreaRes.statusCode, 200, 'Authenticated OPAC Member page must return 200');
    const memberAreaHtml = memberAreaRes.body.toString('utf8');
    assert.ok(memberAreaHtml.includes('Budi Santoso') && memberAreaHtml.includes('logout=1'), 'OPAC Member Area must log in dummy member M0001 (Budi Santoso)');

    const adminBibRes = await httpRequest(`${lanBase}/admin/modules/bibliography/index.php`, {}, null, lanJar);
    assert.strictEqual(adminBibRes.statusCode, 200, 'Bibliographic List must return 200');
    const adminBibHtml = adminBibRes.body.toString('utf8');
    assert.ok(adminBibHtml.includes('PHP 5 for dummies'), 'Admin Bibliographic List must display sample books immediately');

    // Verify Hybrid Auto-Classify, Zero-Typing suggestions, & e-DDC Modal Browser UI + AJAX endpoints
    const addBibFormRes = await httpRequest(`${lanBase}/admin/modules/bibliography/index.php?action=detail`, {}, null, lanJar);
    assert.strictEqual(addBibFormRes.statusCode, 200, 'Add Bibliography form must return 200');
    const addBibFormHtml = addBibFormRes.body.toString('utf8');
    assert.ok(addBibFormHtml.includes('btnAutoCallNumber'), 'Bibliography form must include Auto Klasifikasi & Call Number button');
    assert.ok(addBibFormHtml.includes('btnOpenEddcModal') && addBibFormHtml.includes('eddcBrowserModal'), 'Bibliography form must include e-DDC modal browser');
    assert.ok(
      addBibFormHtml.includes('btnFetchIsbnMeta') &&
      addBibFormHtml.includes('btnPasteDdcClipboard') &&
      addBibFormHtml.includes('btnOpenPerpusnasKdt') &&
      addBibFormHtml.includes('btnOpenIddcAi'),
      'Bibliography form must include all 4-layer quick action controls'
    );
    assert.ok(
      sysCfgHtml.includes('auto_classify_ai_provider') && sysCfgHtml.includes('btnTestByokAi'),
      'System Configuration page must include optional BYOK AI settings & test button'
    );

    const isbnInvalidRes = await httpRequest(`${lanBase}/admin/modules/bibliography/ajax_isbn_lookup.php`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' }
    }, JSON.stringify({ isbn: '123' }), lanJar);
    assert.strictEqual(isbnInvalidRes.statusCode, 200, 'ajax_isbn_lookup.php must return 200 for validation error');
    assert.strictEqual(JSON.parse(isbnInvalidRes.body.toString('utf8')).ok, false, 'Invalid ISBN must be rejected cleanly');

    const autoClassifyPost = async (bodyObj) => {
      const res = await httpRequest(`${lanBase}/admin/modules/bibliography/ajax_auto_classify.php`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' }
      }, JSON.stringify(bodyObj), lanJar);
      assert.strictEqual(res.statusCode, 200, `ajax_auto_classify.php returned ${res.statusCode}`);
      return JSON.parse(res.body.toString('utf8'));
    };

    const eddcSearchPost = async (bodyObj) => {
      const res = await httpRequest(`${lanBase}/admin/modules/bibliography/ajax_eddc_search.php`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' }
      }, JSON.stringify(bodyObj), lanJar);
      assert.strictEqual(res.statusCode, 200, `ajax_eddc_search.php returned ${res.statusCode}`);
      return JSON.parse(res.body.toString('utf8'));
    };

    const resNovel = await autoClassifyPost({
      title: 'Laskar Pelangi',
      authors: [{ name: 'Andrea Hirata', type: 'p' }],
      skipOnline: true
    });
    assert.strictEqual(resNovel.ok, true);
    assert.strictEqual(resNovel.classification, '899.221', 'Laskar Pelangi should classify as 899.221');
    assert.strictEqual(resNovel.call_number, '899.221 Hir l', 'Laskar Pelangi call number must be 899.221 Hir l');
    assert.ok(Array.isArray(resNovel.suggestions) && resNovel.suggestions.length >= 1, 'autoClassify must return clickable zero-typing suggestions');
    assert.strictEqual(resNovel.suggestions[0].call_number, '899.221 Hir l');

    const resPython = await autoClassifyPost({
      title: 'Algoritma dan Pemrograman dengan Python',
      authors: [{ name: 'Munir, Rinaldi', type: 'p' }],
      skipOnline: true
    });
    assert.strictEqual(resPython.ok, true);
    assert.strictEqual(resPython.classification, '005.133', 'Python book should classify as 005.133');
    assert.strictEqual(resPython.call_number, '005.133 Mun a', 'Python call number must be 005.133 Mun a');

    // Expanded e-DDC catalog fallback coverage (e.g. Sejarah Indonesia 959.8 & Teknik Sipil 624)
    const resHistory = await autoClassifyPost({
      title: 'Sejarah Indonesia Modern dan Kemerdekaan Nusantara',
      authors: [{ name: 'Sartono Kartodirdjo', type: 'p' }],
      skipOnline: true
    });
    assert.strictEqual(resHistory.classification, '959.8', 'Indonesian history title must classify as 959.8');
    assert.strictEqual(resHistory.call_number, '959.8 Kar s');

    const resArticle = await autoClassifyPost({
      title: 'The Cathedral and the Bazaar',
      authors: [{ name: 'Raymond, Eric S.', type: 'p' }],
      topics: ['Linux'],
      currentClass: '005.4',
      respectManualClass: true,
      skipOnline: true
    });
    assert.strictEqual(resArticle.classification, '005.4', 'respectManualClass must keep user classification');
    assert.strictEqual(resArticle.call_number, '005.4 Ray c', 'Call number must skip English article "The"');

    // Verify e-DDC search endpoint: zero-typing recommendations + code lookup + Indonesian keyword + class filter + mst_topic custom
    const eddcByCode = await eddcSearchPost({
      q: '297',
      mainClass: 'all',
      title: 'Fikih Muamalah Kontemporer',
      authors: [{ name: 'Ash-Shiddieqy, Hasbi', type: 'p' }]
    });
    assert.strictEqual(eddcByCode.ok, true);
    assert.ok(eddcByCode.recommendations.some((r) => r.ddc === '297.4' && r.call_number === '297.4 Ash f'), 'e-DDC modal must return ready-to-click zero-typing recommendation');
    assert.ok(eddcByCode.results.some((r) => r.ddc === '297.4' && r.call_number === '297.4 Ash f'), 'e-DDC code search 297 must return 297.4 with pre-built call number');

    const eddcLaw = await eddcSearchPost({ q: 'hukum pidana', mainClass: 'all' });
    assert.ok(eddcLaw.results.some((r) => r.ddc === '345'), 'e-DDC search "hukum pidana" must find 345');

    const eddcScienceOnly = await eddcSearchPost({ q: '', mainClass: '500' });
    assert.ok(eddcScienceOnly.results.length > 5 && eddcScienceOnly.results.every((r) => r.main === '500'), 'e-DDC class filter 500 must filter strictly to 5xx');

    const eddcCustomTopics = await eddcSearchPost({ q: 'Python', mainClass: 'custom' });
    assert.ok(eddcCustomTopics.results.some((r) => r.ddc === '005.133' && r.source === 'custom'), 'e-DDC custom tab must list mst_topic entries with classification');

    // Test 4-layer PHP engine: 1,000+ e-DDC catalog, Open Library + LOC SRU, Self-Learning Memory, & mocked BYOK AI
    const phpScript4Layer = [
      "define('INDEX_AUTH', 1);",
      "require $argv[1] . '/sysconfig.inc.php';",
      "require $argv[1] . '/admin/modules/bibliography/auto_classify.inc.php';",
      // 1. Catalog coverage >= 1,000 unique classes spanning 000..900
      "$cat = slims_load_ddc_catalog();",
      "if (count($cat) < 1000) { fwrite(STDERR, 'Expected >=1000 DDC classes, got ' . count($cat)); exit(1); }",
      "$mains = array_unique(array_column($cat, 'main'));",
      "foreach (['000','100','200','300','400','500','600','700','800','900'] as $m) { if (!in_array($m, $mains, true)) { fwrite(STDERR, 'Missing main class ' . $m); exit(2); } }",
      // 2. Existing Open Library 082 test
      "$mockOnline = function($url) {",
      "  if (strpos($url, 'openlibrary.org') !== false && strpos($url, 'jscmd=details') !== false) {",
      "    return json_encode(['ISBN:9780596009304' => ['details' => ['dewey_decimal_class' => ['005.4/32 22']]]]);",
      "  }",
      "  return null;",
      "};",
      "$r1 = slims_auto_classify_and_build($dbs, ['title' => 'Linux In a Nutshell', 'isbn' => '978-0-596-00930-4', 'authors' => [['name' => 'Siever, Ellen', 'type' => 'p']]], $mockOnline);",
      "if ($r1['classification'] !== '005.432' || $r1['call_number'] !== '005.432 Sie l' || $r1['source'] !== 'online_isbn_openlibrary') { fwrite(STDERR, json_encode($r1)); exit(3); }",
      // 3. Offline Indonesian e-DDC check
      "$mockOffline = function($url) { return null; };",
      "$r2 = slims_auto_classify_and_build($dbs, ['title' => 'Pengantar Ilmu Perpustakaan', 'isbn' => '9789790118904', 'authors' => [['name' => 'Sulistyo Basuki', 'type' => 'p']]], $mockOffline);",
      "if ($r2['classification'] !== '020' || $r2['call_number'] !== '020 Bas p') { fwrite(STDERR, json_encode($r2)); exit(4); }",
      // 4. Open Library metadata + subject mapping (no 082 DDC)
      "$mockOlSubjects = function($url) {",
      "  if (strpos($url, 'openlibrary.org') !== false && strpos($url, 'jscmd=data') !== false) {",
      "    return json_encode(['ISBN:9781234567890' => [",
      "      'title' => 'Modern Nursing Practice',",
      "      'by_statement' => 'by Jane Doe',",
      "      'authors' => [['name' => 'Jane Doe']],",
      "      'publishers' => [['name' => 'MedPress']],",
      "      'publish_places' => [['name' => 'London']],",
      "      'publish_date' => 'May 2023',",
      "      'number_of_pages' => 320,",
      "      'subjects' => [['name' => 'Keperawatan'], ['name' => 'Nursing']]",
      "    ]]);",
      "  }",
      "  return null;",
      "};",
      "$mOl = slims_fetch_isbn_metadata('978-1-234-56789-0', $mockOlSubjects);",
      "if (!$mOl || $mOl['title'] !== 'Modern Nursing Practice' || $mOl['publisher'] !== 'MedPress' || $mOl['publish_year'] !== '2023' || $mOl['collation'] !== '320 hlm.') { fwrite(STDERR, 'OL meta failed: ' . json_encode($mOl)); exit(5); }",
      "$rOlMap = slims_map_isbn_meta_to_ddc($mOl);",
      "if (!$rOlMap || $rOlMap['source'] !== 'online_isbn_subjects' || strpos($rOlMap['ddc'], '610') !== 0) { fwrite(STDERR, 'OL subject map failed: ' . json_encode($rOlMap)); exit(6); }",
      // 5. Library of Congress SRU MARCXML (082 + 245 + 100 + 264 + 300 + 650)
      "$mockLoc = function($url) {",
      "  if (strpos($url, 'lx2.loc.gov') !== false) {",
      "    return '<?xml version=\"1.0\"?><searchRetrieveResponse><records><record><recordData><record xmlns=\"http://www.loc.gov/MARC21/slim\">'",
      "      . '<datafield tag=\"082\"><subfield code=\"a\">624.1/834</subfield></datafield>'",
      "      . '<datafield tag=\"245\"><subfield code=\"a\">Concrete Design /</subfield><subfield code=\"b\">Structural Basics</subfield><subfield code=\"c\">by John Builder.</subfield></datafield>'",
      "      . '<datafield tag=\"100\"><subfield code=\"a\">Builder, John,</subfield></datafield>'",
      "      . '<datafield tag=\"264\"><subfield code=\"a\">New York :</subfield><subfield code=\"b\">EngBooks,</subfield><subfield code=\"c\">2022.</subfield></datafield>'",
      "      . '<datafield tag=\"300\"><subfield code=\"a\">450 p. :</subfield><subfield code=\"c\">24 cm.</subfield></datafield>'",
      "      . '<datafield tag=\"650\"><subfield code=\"a\">Reinforced concrete.</subfield></datafield>'",
      "      . '</record></recordData></record></records></searchRetrieveResponse>';",
      "  }",
      "  return null;",
      "};",
      "$mLoc = slims_fetch_isbn_metadata('9780000000019', $mockLoc);",
      "if (!$mLoc || $mLoc['ddc'] !== '624.1834' || $mLoc['ddc_source'] !== 'online_isbn_loc' || $mLoc['publish_year'] !== '2022' || $mLoc['authors'][0]['name'] !== 'Builder, John') { fwrite(STDERR, 'LOC parse failed: ' . json_encode($mLoc)); exit(7); }",
      // 6. Self-Learning Catalog Memory (learn empty mst_topic, preserve existing, recommend high)
      "$dbs->query(\"INSERT INTO mst_topic (topic, topic_type, classification, input_date, last_update) VALUES ('ZzzSmokeAsuhanKeperawatan', 't', '', CURDATE(), CURDATE())\");",
      "$tid = (int)$dbs->insert_id;",
      "$dbs->query(\"INSERT INTO biblio (title, classification, input_date, last_update) VALUES ('Panduan Uji Memori Lokal 1', '610.73', NOW(), NOW())\");",
      "$bid = (int)$dbs->insert_id;",
      "$dbs->query(\"INSERT INTO biblio_topic (biblio_id, topic_id, level) VALUES ($bid, $tid, 1)\");",
      "slims_learn_topic_classifications($dbs, $bid, '610.73');",
      "slims_learn_topic_classifications($dbs, $bid, '999');",
      "$learned = $dbs->query(\"SELECT classification FROM mst_topic WHERE topic_id = $tid\")->fetch_row()[0];",
      "$memHit = slims_classify_offline($dbs, 'Buku Baru', ['ZzzSmokeAsuhanKeperawatan'], '');",
      "$dbs->query(\"DELETE FROM biblio_topic WHERE biblio_id = $bid\");",
      "$dbs->query(\"DELETE FROM biblio WHERE biblio_id = $bid\");",
      "$dbs->query(\"DELETE FROM mst_topic WHERE topic_id = $tid\");",
      "if ($learned !== '610.73') { fwrite(STDERR, 'Learn failed/overwrote: ' . $learned); exit(8); }",
      "if (!$memHit || $memHit['ddc'] !== '610.73' || $memHit['source'] !== 'offline_master_topic') { fwrite(STDERR, 'Memory hit failed: ' . json_encode($memHit)); exit(9); }",
      // 7. BYOK Free AI (mock Gemini response on ambiguous title + graceful error fallback)
      "$mockGemini = function($url, $opts) {",
      "  return json_encode(['candidates' => [['content' => ['parts' => [['text' => '{\"ddc\":\"155.4\",\"label\":\"Psikologi Anak\"}']]]]]] );",
      "};",
      "$aiOk = slims_auto_classify_and_build($dbs, [",
      "  'title' => 'Xyzzy Qwerty Zork',",
      "  'aiConfig' => ['provider' => 'gemini', 'api_key' => 'test-key', 'model' => 'gemini-2.5-flash'],",
      "  'httpRequester' => $mockGemini",
      "]);",
      "if ($aiOk['classification'] !== '155.4' || $aiOk['source'] !== 'byok_ai_gemini' || !$aiOk['ai_enabled']) { fwrite(STDERR, 'BYOK AI failed: ' . json_encode($aiOk)); exit(10); }",
      "$mockFail = function() { return null; };",
      "$aiFail = slims_auto_classify_and_build($dbs, [",
      "  'title' => 'Xyzzy Qwerty Zork',",
      "  'aiConfig' => ['provider' => 'groq', 'api_key' => 'test-key', 'model' => 'llama-3.3-70b-versatile'],",
      "  'httpRequester' => $mockFail",
      "]);",
      "if (!$aiFail['ok'] || $aiFail['source'] !== 'none') { fwrite(STDERR, 'BYOK AI fallback failed: ' . json_encode($aiFail)); exit(11); }",
      "echo 'PHP_CLASSIFY_4LAYER_OK count=' . count($cat);"
    ].join(' ');

    const phpClassifyTest = execFileSync(db.phpBin, [
      '-d', `extension_dir=${path.join(paths.phpDir, 'ext')}`,
      '-d', 'extension=gd',
      '-d', 'extension=mysqli',
      '-d', 'extension=pdo_mysql',
      '-d', 'extension=mbstring',
      '-d', 'extension=intl',
      '-d', 'extension=gettext',
      '-d', 'extension=fileinfo',
      '-d', 'extension=openssl',
      '-d', 'extension=curl',
      '-r', phpScript4Layer,
      paths.slimsRoot
    ], {
      cwd: paths.slimsRoot,
      env: {
        ...process.env,
        SLIMS_DESKTOP: '1',
        SLIMS_DATA_DIR: paths.dataRoot,
        SLIMS_DB_HOST: '127.0.0.1',
        SLIMS_DB_PORT: String(db.port),
        SLIMS_DB_NAME: 'slims',
        SLIMS_DB_USER: 'root',
        SLIMS_DB_PASS: ''
      },
      windowsHide: true,
      encoding: 'utf8'
    }).trim();
    assert.ok(phpClassifyTest.includes('PHP_CLASSIFY_4LAYER_OK'), `4-layer classification test failed: ${phpClassifyTest}`);
    console.log('   ' + phpClassifyTest);

    // Verify server-side barcode PNG generation fix (no manual barcode.php AJAX call!)
    const bcAddRes = await httpRequest(`${lanBase}/admin/modules/bibliography/item_barcode_generator.php`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' }
    }, new URLSearchParams({ 'itemID[]': 'B00001', itemAction: 'Add To Print Queue' }).toString(), lanJar);
    assert.strictEqual(bcAddRes.statusCode, 200, 'item_barcode_generator POST must return 200');
    const bcPrintRes = await httpRequest(`${lanBase}/admin/modules/bibliography/item_barcode_generator.php?action=print`, {}, null, lanJar);
    assert.strictEqual(bcPrintRes.statusCode, 200, 'item_barcode_generator print must return 200');
    const bcPngRes = await httpRequest(`${lanBase}/images/barcodes/B00001.png`);
    assert.strictEqual(bcPngRes.statusCode, 200, 'Generated barcode PNG /images/barcodes/B00001.png must return HTTP 200 (not 404)');
    assert.strictEqual(bcPngRes.body.slice(0, 4).toString('hex'), '89504e47', 'Barcode file must be a valid PNG image');

    // Verify Label QRCode Special (list view, settings simulation view, quick toggle, queue & print SVG output)
    const lqrsListRes = await httpRequest(`${lanBase}/admin/modules/bibliography/label_qr_barcode.php`, {}, null, lanJar);
    assert.strictEqual(lqrsListRes.statusCode, 200, 'label_qr_barcode.php must return 200');
    const lqrsListHtml = lqrsListRes.body.toString('utf8');
    assert.ok(
      lqrsListHtml.includes('Label QRCode Special') &&
      lqrsListHtml.includes('Belum Ada Klasifikasi') &&
      lqrsListHtml.includes('QR + Barcode'),
      'Label QRCode Special list view must render toolbar and classification filters'
    );

    const lqrsSetRes = await httpRequest(`${lanBase}/admin/modules/bibliography/label_qr_barcode.php?view=settings`, {}, null, lanJar);
    assert.strictEqual(lqrsSetRes.statusCode, 200, 'label_qr_barcode.php?view=settings must return 200');
    const lqrsSetHtml = lqrsSetRes.body.toString('utf8');
    assert.ok(
      lqrsSetHtml.includes('lqrsSimStage') &&
      lqrsSetHtml.includes('Standar A4 2 Kolom') &&
      lqrsSetHtml.includes('Tom &amp; Jerry 121') &&
      lqrsSetHtml.includes('ddc-bg-hex') &&
      lqrsSetHtml.includes('data-ddc-key="ref"') &&
      lqrsSetHtml.includes('REF Koleksi Referensi') &&
      !lqrsSetHtml.includes('notAJAX'),
      'Label QRCode Special settings view must include live cm simulation, presets, REF slot, DDC color controls, and AJAX back links (no notAJAX)'
    );

    const lqrsToggleRes = await httpRequest(`${lanBase}/admin/modules/bibliography/label_qr_barcode.php?action=quick_toggle`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' }
    }, JSON.stringify({ code_mode: 'mix', barcode_orientation: 'vertical', code_position: 'left' }), lanJar);
    assert.strictEqual(lqrsToggleRes.statusCode, 200);
    assert.strictEqual(JSON.parse(lqrsToggleRes.body.toString('utf8')).ok, true, 'quick_toggle must persist settings');

    const lqrsQueueRes = await httpRequest(`${lanBase}/admin/modules/bibliography/label_qr_barcode.php?action=queue_add`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' }
    }, new URLSearchParams({ 'itemID[]': '1' }).toString(), lanJar);
    assert.strictEqual(lqrsQueueRes.statusCode, 200);
    assert.strictEqual(JSON.parse(lqrsQueueRes.body.toString('utf8')).count, 1, 'queue_add must queue item #1');

    const lqrsPrintRes = await httpRequest(`${lanBase}/admin/modules/bibliography/label_qr_barcode.php?action=print`, {}, null, lanJar);
    assert.strictEqual(lqrsPrintRes.statusCode, 200, 'label_qr_barcode print must return 200');
    const lqrsPrintFile = path.join(paths.filesDir, 'label_qr_special_print_admin.html');
    assert.ok(fs.existsSync(lqrsPrintFile), 'Print HTML file must be written into SLIMS_DATA_DIR/storage/files');
    const lqrsPrintHtml = fs.readFileSync(lqrsPrintFile, 'utf8');
    const svgMatches = lqrsPrintHtml.match(/<svg[\s>]/gi) || [];
    assert.ok(svgMatches.length >= 2, `Expected at least 2 inline SVG elements (QR + 1D Barcode), got ${svgMatches.length}`);
    assert.ok(lqrsPrintHtml.includes('viewBox="0 0 '), '1D Barcode SVG must include viewBox so vertical rotation scales without clipping');
    assert.ok(lqrsPrintHtml.includes('Background graphics') && lqrsPrintHtml.includes('Scale = 100%'), 'Print preview must include browser print tips');
    // Verify REF classification color priority & non-false-positive detection
    const refCheckOut = execFileSync(db.phpBin, [
      '-d', `extension_dir=${path.join(paths.phpDir, 'ext')}`,
      '-d', 'extension=gd',
      '-d', 'extension=mbstring',
      '-r', [
        "define('INDEX_AUTH', 1); define('LIB', $argv[1] . '/lib/'); define('DS', DIRECTORY_SEPARATOR);",
        "require $argv[1] . '/lib/autoload.php';",
        "require $argv[1] . '/admin/modules/bibliography/label_qr_barcode.inc.php';",
        "$cases = [",
        "  ['030', 'Ref 030 Ens', '', 'ref'],",
        "  ['030', 'R 030 Ens', '', 'ref'],",
        "  ['R.423', 'R.423 Kam', '', 'ref'],",
        "  ['030', 'R030 Ens', '', 'ref'],",
        "  ['030', '030 Ens', 'Reference', 'ref'],",
        "  ['200', '200 Rel', 'Book', '200'],",
        "  ['', 'Ray b', 'Book', 'other'],",
        "];",
        "foreach ($cases as [$c, $cn, $ct, $exp]) {",
        "  $got = slims_lqrs_get_ddc_class_key($c, $cn, $ct);",
        "  if ($got !== $exp) { fwrite(STDERR, \"Mismatch for ($c|$cn|$ct): expected $exp got $got\"); exit(1); }",
        "}",
        "$cfg = slims_lqrs_get_default_config();",
        "$card = slims_lqrs_render_label_html(['title'=>'Kamus','call_number'=>'Ref 423 Kam','classification'=>'423','item_code'=>'REF001','coll_type_name'=>'Reference','biblio_id'=>1], $cfg, 'http://localhost');",
        "if (strpos($card, '#0F766E') === false || strpos($card, 'viewBox=\"0 0 ') === false) { fwrite(STDERR, 'REF card missing color or viewBox'); exit(2); }",
        "$css = slims_lqrs_get_print_css($cfg);",
        "if (strpos($css, 'flex-shrink: 0;') === false) { fwrite(STDERR, 'Missing flex-shrink: 0 on barcode rotator'); exit(3); }",
        "echo 'LQRS_REF_AND_BARCODE_VIEWBOX_OK';"
      ].join(' '),
      paths.slimsRoot
    ], { cwd: paths.slimsRoot, windowsHide: true, encoding: 'utf8' }).trim();
    assert.ok(refCheckOut.includes('LQRS_REF_AND_BARCODE_VIEWBOX_OK'), `REF/viewBox test failed: ${refCheckOut}`);

    // Verify Reporting modules include REF by default and across every classification range
    db.execSql("INSERT INTO loan_history (loan_id, item_code, biblio_id, title, call_number, classification, collection_type_name, member_id, member_name, member_type_name, loan_date, due_date, is_lent, is_return, input_date, last_update) VALUES (999901, 'REF-SMK-1', 1, 'Ensiklopedia Uji REF', 'Ref 030 Ens', '030', 'Reference', 'M0001', 'Budi Santoso', 'Standard', '2026-12-15', '2026-12-22', 1, 0, NOW(), NOW());", 'slims');
    try {
      const lbcFormRes = await httpRequest(`${lanBase}/admin/modules/reporting/customs/loan_by_class.php`, {}, null, lanJar);
      assert.strictEqual(lbcFormRes.statusCode, 200);
      assert.ok(lbcFormRes.body.toString('utf8').includes('value="REF"'), 'loan_by_class dropdown must include REF option');

      for (const clsParam of ['', '&class=REF', '&class=0', '&class=2X', '&class=NONDECIMAL']) {
        const lbcRes = await httpRequest(`${lanBase}/admin/modules/reporting/customs/loan_by_class.php?reportView=true${clsParam}`, {}, null, lanJar);
        assert.strictEqual(lbcRes.statusCode, 200, `loan_by_class reportView (${clsParam || 'All'}) must return 200`);
        const lbcHtml = lbcRes.body.toString('utf8');
        assert.ok(lbcHtml.includes('REF'), `loan_by_class (${clsParam || 'All'}) must include REF row`);
        if (clsParam === '' || clsParam === '&class=REF' || clsParam === '&class=0' || clsParam === '&class=NONDECIMAL') {
          assert.ok(lbcHtml.includes('<strong>1</strong>'), `loan_by_class (${clsParam || 'All'}) must count the REF loan row`);
        }
      }

      const recapRes = await httpRequest(`${lanBase}/admin/modules/reporting/customs/class_recap.php?reportView=true`, {}, null, lanJar);
      assert.strictEqual(recapRes.statusCode, 200);
      assert.ok(recapRes.body.toString('utf8').includes('REF classes'), 'class_recap must include REF classes row');

      const procRes = await httpRequest(`${lanBase}/admin/modules/reporting/customs/procurement_report.php?reportView=true`, {}, null, lanJar);
      assert.strictEqual(procRes.statusCode, 200);
      assert.ok(procRes.body.toString('utf8').includes('>REF<'), 'procurement_report must include REF column');

      const popProcRes = await httpRequest(`${lanBase}/admin/modules/reporting/customs/pop_procurement_list.php?filter=2026&classification=REF`, {}, null, lanJar);
      assert.strictEqual(popProcRes.statusCode, 200);
      assert.ok(popProcRes.body.toString('utf8').includes('value="REF"'), 'pop_procurement_list must include REF filter option');
    } finally {
      db.execSql('DELETE FROM loan_history WHERE loan_id = 999901;', 'slims');
    }
    console.log(`   BARCODE_FIX_AND_LABEL_QR_OK svgCount=${svgMatches.length} pngBytes=${bcPngRes.body.length} ${refCheckOut} REPORTING_REF_OK`);

    const opacSearchRes = await httpRequest(`${lanBase}/index.php?keywords=Linux&search=search`);
    assert.strictEqual(opacSearchRes.statusCode, 200, 'OPAC search must return 200');
    assert.ok(opacSearchRes.body.toString('utf8').includes('Linux In a Nutshell'), 'OPAC search must find indexed sample books');

    // Verify Admin Bibliographic List fallback when search_biblio is empty
    db.execSql('TRUNCATE TABLE search_biblio;', 'slims');
    const fallbackBibRes = await httpRequest(`${lanBase}/admin/modules/bibliography/index.php`, {}, null, lanJar);
    assert.strictEqual(fallbackBibRes.statusCode, 200);
    assert.ok(fallbackBibRes.body.toString('utf8').includes('PHP 5 for dummies'), 'Admin Bibliographic List must fall back to biblio when search_biblio is empty');

    const rebuilt = await db.ensureBiblioIndexPopulated();
    assert.strictEqual(rebuilt, true, 'ensureBiblioIndexPopulated must rebuild missing search_biblio rows');
    const restoredIdxCount = parseInt(db.execSql('SELECT COUNT(*) FROM search_biblio;', 'slims').trim(), 10);
    assert.strictEqual(restoredIdxCount, 21, 'ensureBiblioIndexPopulated must restore 21 search_biblio rows');

    console.log('[13/14] Verifying Hotfix OTA manifest, SHA-256 verification, slims-live patch, opcache clear, & SQL migration...');
    const hfSandbox = path.join(desktopDir, '.tmp', 'hotfix-sandbox');
    safeRemoveDir(hfSandbox);
    const hfBaseSlims = path.join(hfSandbox, 'resources-slims');
    const hfData = path.join(hfSandbox, 'data');
    const hfServeDir = path.join(hfSandbox, 'remote');
    fs.mkdirSync(path.join(hfBaseSlims, 'admin'), { recursive: true });
    fs.mkdirSync(path.join(hfServeDir, 'packages'), { recursive: true });
    fs.writeFileSync(path.join(hfBaseSlims, 'sysconfig.inc.php'), '<?php // base');
    fs.writeFileSync(path.join(hfBaseSlims, 'admin', 'buggy.php'), '<?php echo "old";');
    fs.writeFileSync(path.join(hfBaseSlims, 'obsolete.php'), 'remove-me');

    const hfPaths = resolveAppPaths({
      isPackaged: false,
      appDir: desktopDir,
      appVersion,
      slimsRootOverride: hfBaseSlims,
      dataDirOverride: hfData,
      enableSlimsLive: true
    });
    initializeDataDirectories(hfPaths);
    fs.mkdirSync(path.join(hfPaths.slimsLiveRoot, '9.8.0'), { recursive: true });
    fs.writeFileSync(path.join(hfPaths.slimsLiveRoot, '9.8.0', 'old.php'), 'stale');
    fs.mkdirSync(hfPaths.opcacheDir, { recursive: true });
    fs.writeFileSync(path.join(hfPaths.opcacheDir, 'stale.bin'), 'stale-opcache');

    // Build mock hotfix r1 zip + SQL migration
    const hfZipName = `hotfix-${appVersion}-r1.zip`;
    const hfZipPath = path.join(hfServeDir, 'packages', hfZipName);
    const hfZip = new AdmZip();
    hfZip.addFile('slims/admin/buggy.php', Buffer.from('<?php echo "patched-r1";'));
    hfZip.addFile(
      `migrations/${appVersion}-r1-smoke.sql`,
      Buffer.from("INSERT INTO setting (setting_name, setting_value) VALUES ('slims_hotfix_smoke', 's:2:\"ok\";') ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value);")
    );
    hfZip.addFile('hotfix-meta.json', Buffer.from(JSON.stringify({
      baseVersion: appVersion,
      revision: 1,
      commit: 'abc1234',
      message: 'Fix buggy.php',
      deleteFiles: ['obsolete.php']
    })));
    hfZip.writeZip(hfZipPath);
    const hfSha = crypto.createHash('sha256').update(fs.readFileSync(hfZipPath)).digest('hex');

    const hfManifest = {
      schemaVersion: 1,
      latestBaseVersion: appVersion,
      versions: {
        [appVersion]: {
          baseVersion: appVersion,
          revision: 1,
          commit: 'abc1234',
          message: 'Fix buggy.php',
          file: `packages/${hfZipName}`,
          sha256: hfSha
        }
      }
    };
    fs.writeFileSync(path.join(hfServeDir, 'hotfix-manifest.json'), JSON.stringify(hfManifest), 'utf8');

    const hfServerPort = await findFreePort(18998, '127.0.0.1');
    const hfHttpServer = http.createServer((req, res) => {
      const cleanPath = (req.url || '/').split('?')[0].replace(/^\/+/, '');
      const target = path.join(hfServeDir, cleanPath);
      if (!fs.existsSync(target) || fs.statSync(target).isDirectory()) {
        res.statusCode = 404;
        return res.end('Not found');
      }
      res.statusCode = 200;
      fs.createReadStream(target).pipe(res);
    });
    await new Promise((resolve) => hfHttpServer.listen(hfServerPort, '127.0.0.1', resolve));

    try {
      let webStoppedCount = 0;
      let webStartedCount = 0;
      let reloadedCount = 0;
      const hfService = new HotfixService(hfPaths, {
        appVersion,
        manifestUrl: `http://127.0.0.1:${hfServerPort}/hotfix-manifest.json`,
        baseRawUrl: `http://127.0.0.1:${hfServerPort}/`,
        getDbService: () => db,
        stopWebServer: async () => { webStoppedCount++; },
        startWebServer: async () => { webStartedCount++; },
        reloadWindows: () => { reloadedCount++; }
      });

      hfService.cleanupStaleHotfixes();
      assert.strictEqual(fs.existsSync(path.join(hfPaths.slimsLiveRoot, '9.8.0')), false, 'Stale slims-live version folder must be removed');
      assert.strictEqual(fs.existsSync(path.join(hfPaths.opcacheDir, 'stale.bin')), false, 'Opcache must be cleared when appVersion changes');

      // Check manifest & apply r1 live
      const check1 = await hfService.checkManifest();
      assert.strictEqual(check1.available, true, 'Hotfix r1 must be detected');
      const staged1 = await hfService.downloadAndStage(check1.entry);
      fs.writeFileSync(path.join(hfPaths.opcacheDir, 'before-r1.bin'), 'old');
      await hfService.applyHotfixLive(staged1.stagedDir, staged1.zipPath, staged1.meta);

      assert.strictEqual(webStoppedCount, 1, 'stopWebServer must be called once');
      assert.strictEqual(webStartedCount, 1, 'startWebServer must be called once');
      assert.strictEqual(reloadedCount, 1, 'reloadWindows must be called once');
      assert.strictEqual(fs.existsSync(path.join(hfPaths.opcacheDir, 'before-r1.bin')), false, 'Opcache must be cleared after live hotfix');

      const liveRoot = path.join(hfPaths.slimsLiveRoot, appVersion);
      assert.strictEqual(hfPaths.slimsRoot, liveRoot, 'paths.slimsRoot must switch to slims-live/<version>');
      assert.strictEqual(fs.readFileSync(path.join(liveRoot, 'admin', 'buggy.php'), 'utf8'), '<?php echo "patched-r1";');
      assert.strictEqual(fs.existsSync(path.join(liveRoot, 'obsolete.php')), false, 'deleteFiles entry must be deleted');

      const hfSqlCheck = db.execSql("SELECT setting_value FROM setting WHERE setting_name='slims_hotfix_smoke';", 'slims').trim();
      assert.ok(hfSqlCheck.includes('ok'), `Expected hotfix SQL migration to run, got: ${hfSqlCheck}`);

      // Verify SHA-256 tamper protection on r2
      hfManifest.versions[appVersion].revision = 2;
      hfManifest.versions[appVersion].sha256 = '0'.repeat(64);
      await assert.rejects(
        () => hfService.downloadAndStage(hfManifest.versions[appVersion]),
        /SHA-256/i,
        'Tampered/mismatched SHA-256 zip must be rejected'
      );

      // Verify next-boot pending hotfix r2 & resolveAppPaths reuse
      const hfZip2Name = `hotfix-${appVersion}-r2.zip`;
      const hfZip2Path = path.join(hfServeDir, 'packages', hfZip2Name);
      const hfZip2 = new AdmZip();
      hfZip2.addFile('slims/admin/buggy.php', Buffer.from('<?php echo "patched-r2";'));
      hfZip2.addFile('hotfix-meta.json', Buffer.from(JSON.stringify({
        baseVersion: appVersion,
        revision: 2,
        commit: 'def5678',
        message: 'Patch r2',
        deleteFiles: []
      })));
      hfZip2.writeZip(hfZip2Path);
      hfManifest.versions[appVersion].file = `packages/${hfZip2Name}`;
      hfManifest.versions[appVersion].sha256 = crypto.createHash('sha256').update(fs.readFileSync(hfZip2Path)).digest('hex');

      const staged2 = await hfService.downloadAndStage(hfManifest.versions[appVersion]);
      hfService.writeState({
        ...hfService.readState(),
        pending: { stagedDir: staged2.stagedDir, zipPath: staged2.zipPath, meta: staged2.meta, revision: 2 }
      });
      const appliedPending = await hfService.applyPendingIfAny(db);
      assert.strictEqual(appliedPending, true, 'Pending hotfix r2 must apply on startup');
      assert.strictEqual(fs.readFileSync(path.join(liveRoot, 'admin', 'buggy.php'), 'utf8'), '<?php echo "patched-r2";');

      // Re-resolving paths with enableSlimsLive must automatically pick slims-live/<version>
      const reResolved = resolveAppPaths({
        isPackaged: false,
        appDir: desktopDir,
        appVersion,
        slimsRootOverride: hfBaseSlims,
        dataDirOverride: hfData,
        enableSlimsLive: true
      });
      assert.strictEqual(reResolved.slimsRoot, liveRoot, 'resolveAppPaths must boot directly from slims-live when hotfix is active');
    } finally {
      await new Promise((resolve) => hfHttpServer.close(resolve));
      safeRemoveDir(hfSandbox);
    }

    console.log('[14/14] Verifying consistent shortcut & in-place auto-update configuration (NSIS + Portable + AUMI)...');
    const updaterSrc = fs.readFileSync(path.join(desktopDir, 'src', 'services', 'updater.js'), 'utf8');
    assert.ok(updaterSrc.includes('autoUpdater.installDirectory'), 'NSIS updater must pass running installDirectory to keep upgrades in-place');
    assert.ok(updaterSrc.includes('autoUpdater.quitAndInstall(true, true)'), 'NSIS auto-update must run silently in-place so existing shortcuts stay intact');
    const nshSrc = fs.readFileSync(path.join(desktopDir, 'build', 'installer.nsh'), 'utf8');
    assert.ok(nshSrc.includes('!macro customInit') && nshSrc.includes('setInstallModePerAllUsers') && nshSrc.includes('setInstallModePerUser'), 'installer.nsh must lock auto-update scope to the active install directory');
    const mainSrc = fs.readFileSync(path.join(desktopDir, 'src', 'main.js'), 'utf8');
    assert.ok(mainSrc.includes("app.setAppUserModelId('id.web.slims.desktop')"), 'main.js must bind Windows AppUserModelId to match installer shortcuts');

    console.log(`ALL 14 SMOKE TESTS PASSED! (lanHost=${testHost}, dump=${dumpStat.size} bytes)`);
  } finally {
    console.log('Stopping services...');
    await web.stop();
    await db.stop();
    try {
      if (fs.existsSync(tmpData)) fs.rmSync(tmpData, { recursive: true, force: true });
    } catch {
      // Ignore cleanup error
    }
  }
}

run().catch((err) => {
  console.error('SMOKE TEST FAILED:', err);
  process.exit(1);
});
