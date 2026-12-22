'use strict';

const assert = require('assert');
const fs = require('fs');
const http = require('http');
const path = require('path');

const { resolveAppPaths, initializeDataDirectories } = require('../src/services/paths');
const { findFreePort } = require('../src/services/ports');
const DatabaseService = require('../src/services/database');
const WebServerService = require('../src/services/webserver');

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

  const db = new DatabaseService(paths, { port: dbPort });
  const web = new WebServerService(paths, { httpPort, dbPort });

  try {
    console.log('[1/7] Starting MariaDB & initializing clean database...');
    await db.start((s) => console.log('   DB:', s));
    assert.strictEqual(db.isFirstBoot, true, 'Expected first boot database initialization');

    console.log('[2/7] Starting Apache + PHP 8.3...');
    await web.start((s) => console.log('   WEB:', s));

    console.log('[3/7] Checking login page & CSRF token...');
    const jar = new CookieJar();
    const loginPage = await httpRequest(`${web.baseUrl}/index.php?p=login`, {}, null, jar);
    assert.strictEqual(loginPage.statusCode, 200, 'Login page must return 200');
    const loginHtml = loginPage.body.toString('utf8');
    const csrfMatch = loginHtml.match(/name=["'](_csrf_token_[^"']+)["'][^>]*value=["']([^"']+)["']/i)
      || loginHtml.match(/value=["']([^"']+)["'][^>]*name=["'](_csrf_token_[^"']+)["']/i);
    assert.ok(csrfMatch, 'CSRF token must exist in login form');
    const csrfName = csrfMatch[1].startsWith('_csrf_token_') ? csrfMatch[1] : csrfMatch[2];
    const csrfToken = csrfMatch[1].startsWith('_csrf_token_') ? csrfMatch[2] : csrfMatch[1];

    console.log('[4/7] Authenticating as admin/admin...');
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
    if (postLogin.headers.location) {
      const target = new URL(postLogin.headers.location, web.baseUrl).toString();
      assert.ok(target.includes('admin'), `Expected redirect to admin, got ${target}`);
    }

    const adminRes = await httpRequest(`${web.baseUrl}/admin/index.php`, {}, null, jar);
    assert.strictEqual(adminRes.statusCode, 200, 'Admin dashboard must return 200');
    const adminHtml = adminRes.body.toString('utf8');
    assert.ok(adminHtml.includes('logout.php'), 'Admin dashboard must contain logout.php');

    console.log('[5/7] Checking OPAC, Visitor Counter, and blocked /install...');
    const opacRes = await httpRequest(`${web.baseUrl}/index.php`);
    assert.strictEqual(opacRes.statusCode, 200, 'OPAC must return 200');

    const visitorRes = await httpRequest(`${web.baseUrl}/index.php?p=visitor`);
    assert.strictEqual(visitorRes.statusCode, 200, 'Visitor counter must return 200');

    const installRes = await httpRequest(`${web.baseUrl}/install/index.php`);
    assert.strictEqual(installRes.statusCode, 403, 'Direct /install access must be blocked (403)');

    console.log('[6/7] Checking Minigalnano thumbnail cache writes into SLIMS_DATA_DIR...');
    const thumbRes = await httpRequest(`${web.baseUrl}/lib/minigalnano/createthumb.php?filename=images/default/image.png&width=120`);
    assert.strictEqual(thumbRes.statusCode, 200, 'Thumbnail endpoint must return 200');
    assert.ok((thumbRes.headers['content-type'] || '').includes('image/'), 'Thumbnail must return image content-type');
    const cacheDir = path.join(paths.imagesDir, 'cache');
    const cachedFiles = fs.readdirSync(cacheDir);
    assert.ok(cachedFiles.length > 0, 'Expected cached thumbnail inside SLIMS_DATA_DIR/storage/images/cache');

    console.log('[7/7] Checking mysqldump backup...');
    const dumpPath = path.join(paths.tempDir, 'smoke-dump.sql');
    await db.dumpDatabase(dumpPath);
    const dumpStat = fs.statSync(dumpPath);
    assert.ok(dumpStat.size > 10000, `Expected non-empty SQL dump, got ${dumpStat.size} bytes`);

    console.log(`ALL SMOKE TESTS PASSED! (dump=${dumpStat.size} bytes, cachedThumbs=${cachedFiles.length})`);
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
