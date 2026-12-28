'use strict';

const assert = require('assert');
const { execFileSync } = require('child_process');
const fs = require('fs');
const http = require('http');
const path = require('path');
const QRCode = require('qrcode');

const AdmZip = require('adm-zip');

const { resolveAppPaths, initializeDataDirectories } = require('../src/services/paths');
const { findFreePort } = require('../src/services/ports');
const DatabaseService = require('../src/services/database');
const WebServerService = require('../src/services/webserver');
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
  const tmpData = path.join(desktopDir, '.tmp', 'smoke-data');
  if (fs.existsSync(tmpData)) fs.rmSync(tmpData, { recursive: true, force: true });

  const paths = resolveAppPaths({
    isPackaged: false,
    appDir: desktopDir,
    dataDirOverride: tmpData
  });
  initializeDataDirectories(paths);

  const dbPort = await findFreePort(33089);
  const httpPort = await findFreePort(18990);

  const db = new DatabaseService(paths, { port: dbPort, appVersion: '9.8.1' });
  let web = new WebServerService(paths, { httpPort, dbPort, lanAccessEnabled: false });

  try {
    console.log('[1/12] Starting MariaDB, initializing clean database, & running migrations...');
    await db.start((s) => console.log('   DB:', s));
    assert.strictEqual(db.isFirstBoot, true, 'Expected first boot database initialization');
    const migRow = db.execSql("SELECT setting_value FROM setting WHERE setting_name='slims_desktop_schema_version';", 'slims').trim();
    assert.ok(migRow.includes('9.8.1'), `Expected 9.8.1 migration applied, got: ${migRow}`);

    console.log('[2/12] Starting Apache + PHP 8.3 (local-only mode)...');
    await web.start((s) => console.log('   WEB:', s));

    console.log('[3/12] Checking login page & CSRF token...');
    const jar = new CookieJar();
    const loginPage = await httpRequest(`${web.baseUrl}/index.php?p=login`, {}, null, jar);
    assert.strictEqual(loginPage.statusCode, 200, 'Login page must return 200');
    const loginHtml = loginPage.body.toString('utf8');
    const csrfMatch = loginHtml.match(/name=["'](_csrf_token_[^"']+)["'][^>]*value=["']([^"']+)["']/i)
      || loginHtml.match(/value=["']([^"']+)["'][^>]*name=["'](_csrf_token_[^"']+)["']/i);
    assert.ok(csrfMatch, 'CSRF token must exist in login form');
    const csrfName = csrfMatch[1].startsWith('_csrf_token_') ? csrfMatch[1] : csrfMatch[2];
    const csrfToken = csrfMatch[1].startsWith('_csrf_token_') ? csrfMatch[2] : csrfMatch[1];

    console.log('[4/12] Authenticating as admin/admin...');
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

    console.log('[5/12] Verifying PEAR File_MARC module inside running Apache + PHP...');
    const marcRes = await httpRequest(`${web.baseUrl}/admin/modules/bibliography/marcexport.php`, {}, null, jar);
    assert.strictEqual(marcRes.statusCode, 200, 'MARC export endpoint must return 200');
    const marcHtml = marcRes.body.toString('utf8');
    assert.ok(!marcHtml.includes('packages need to be installed'), 'PEAR File_MARC must be detected as installed');

    console.log('[6/12] Checking OPAC, Visitor Counter, and blocked /install...');
    const opacRes = await httpRequest(`${web.baseUrl}/index.php`);
    assert.strictEqual(opacRes.statusCode, 200, 'OPAC must return 200');

    const visitorRes = await httpRequest(`${web.baseUrl}/index.php?p=visitor`);
    assert.strictEqual(visitorRes.statusCode, 200, 'Visitor counter must return 200');

    const installRes = await httpRequest(`${web.baseUrl}/install/index.php`);
    assert.strictEqual(installRes.statusCode, 403, 'Direct /install access must be blocked (403)');

    console.log('[7/12] Checking Minigalnano thumbnail cache writes into SLIMS_DATA_DIR...');
    const thumbRes = await httpRequest(`${web.baseUrl}/lib/minigalnano/createthumb.php?filename=images/default/image.png&width=120`);
    assert.strictEqual(thumbRes.statusCode, 200, 'Thumbnail endpoint must return 200');
    const cacheDir = path.join(paths.imagesDir, 'cache');
    const cachedFiles = fs.readdirSync(cacheDir);
    assert.ok(cachedFiles.length > 0, 'Expected cached thumbnail inside SLIMS_DATA_DIR/storage/images/cache');

    console.log('[8/12] Verifying WiFi / LAN mode (OPAC + Visitor + /admin over LAN IP + QR Code)...');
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

    console.log('[9/12] Checking mysqldump backup...');
    const dumpPath = path.join(paths.tempDir, 'smoke-dump.sql');
    await db.dumpDatabase(dumpPath);
    const dumpStat = fs.statSync(dumpPath);
    assert.ok(dumpStat.size > 10000, `Expected non-empty SQL dump, got ${dumpStat.size} bytes`);

    console.log('[10/12] Verifying uninstall-app.ps1 sandbox (Keep-Data & Full-Delete modes)...');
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

    console.log('[11/12] Verifying ASAR-safe portable staging cleanup & zip extraction...');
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

    console.log('[12/12] Verifying System search_engine default, importSampleData auto-index, & Bibliographic List fallback...');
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
      'SELECT (SELECT COUNT(*) FROM biblio), (SELECT COUNT(*) FROM search_biblio), (SELECT COUNT(*) FROM index_words), (SELECT COUNT(*) FROM item);',
      'slims'
    ).trim().split(/\s+/).map(Number);
    assert.strictEqual(afterSample[0], 15, 'importSampleData must insert 15 biblio rows');
    assert.strictEqual(afterSample[1], 15, 'importSampleData must auto-index 15 search_biblio rows');
    assert.ok(afterSample[2] > 0, 'importSampleData must auto-index index_words');
    assert.strictEqual(afterSample[3], 10, 'importSampleData must insert 10 item rows');

    const adminBibRes = await httpRequest(`${lanBase}/admin/modules/bibliography/index.php`, {}, null, lanJar);
    assert.strictEqual(adminBibRes.statusCode, 200, 'Bibliographic List must return 200');
    const adminBibHtml = adminBibRes.body.toString('utf8');
    assert.ok(adminBibHtml.includes('PHP 5 for dummies'), 'Admin Bibliographic List must display sample books immediately');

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
    assert.strictEqual(restoredIdxCount, 15, 'ensureBiblioIndexPopulated must restore 15 search_biblio rows');

    console.log(`ALL 12 SMOKE TESTS PASSED! (lanHost=${testHost}, dump=${dumpStat.size} bytes)`);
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
