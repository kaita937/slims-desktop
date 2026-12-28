'use strict';

const fs = require('fs');
const http = require('http');
const path = require('path');
const { spawn } = require('child_process');
const { toPosixPath, renderTemplate } = require('./paths');
const { cleanupStalePidFile, killProcessTree, sleep } = require('./process-util');

class WebServerService {
  constructor(paths, options = {}) {
    this.paths = paths;
    this.httpPort = options.httpPort || 18980;
    this.dbPort = options.dbPort || 33079;
    this.dbName = options.dbName || 'slims';
    this.lanAccessEnabled = Boolean(options.lanAccessEnabled);
    this.lanAllowAdmin = options.lanAllowAdmin !== undefined ? Boolean(options.lanAllowAdmin) : true;
    this.process = null;
    this.httpdConfPath = path.join(paths.runtimeConfDir, 'httpd.conf');
    this.phpIniPath = path.join(paths.runtimeConfDir, 'php.ini');
    this.pidFile = path.join(paths.logsDir, 'httpd.pid');
    this.errorLog = path.join(paths.logsDir, 'apache-error.log');
  }

  get baseUrl() {
    return `http://127.0.0.1:${this.httpPort}`;
  }

  get listenHost() {
    return this.lanAccessEnabled ? '0.0.0.0' : '127.0.0.1';
  }

  get httpdBin() {
    return path.join(this.paths.apacheDir, 'bin', 'httpd.exe');
  }

  writeConfigs() {
    const opcacheDir = path.join(this.paths.tempDir, 'opcache');
    if (!fs.existsSync(opcacheDir)) {
      fs.mkdirSync(opcacheDir, { recursive: true });
    }

    const caBundlePath = path.join(this.paths.phpDir, 'extras', 'ssl', 'cacert.pem');
    const hasCa = fs.existsSync(caBundlePath);
    const posixCa = toPosixPath(caBundlePath);

    const phpIniContent = renderTemplate(
      path.join(this.paths.templatesRoot, 'php.ini.tpl'),
      {
        PHP_DIR: toPosixPath(this.paths.phpDir),
        LOGS_DIR: toPosixPath(this.paths.logsDir),
        TEMP_DIR: toPosixPath(this.paths.tempDir),
        SESSIONS_DIR: toPosixPath(this.paths.sessionsDir),
        DB_PORT: this.dbPort,
        CURL_CAINFO: hasCa ? `curl.cainfo = "${posixCa}"` : '',
        OPENSSL_CAFILE: hasCa ? `openssl.cafile = "${posixCa}"` : ''
      }
    );
    fs.writeFileSync(this.phpIniPath, phpIniContent, 'utf8');

    const accessPolicy = this.lanAccessEnabled ? 'Require all granted' : 'Require local';
    const adminAccessPolicy = (this.lanAccessEnabled && this.lanAllowAdmin)
      ? 'Require all granted'
      : 'Require local';

    const httpdConfContent = renderTemplate(
      path.join(this.paths.templatesRoot, 'httpd.conf.tpl'),
      {
        APACHE_DIR: toPosixPath(this.paths.apacheDir),
        PHP_DIR: toPosixPath(this.paths.phpDir),
        SLIMS_DIR: toPosixPath(this.paths.slimsRoot),
        DATA_DIR: toPosixPath(this.paths.dataRoot),
        LOGS_DIR: toPosixPath(this.paths.logsDir),
        RUNTIME_CONF_DIR: toPosixPath(this.paths.runtimeConfDir),
        LISTEN_HOST: this.listenHost,
        HTTP_PORT: this.httpPort,
        DB_PORT: this.dbPort,
        LAN_MODE: this.lanAccessEnabled ? '1' : '0',
        LAN_ALLOW_ADMIN: (this.lanAccessEnabled && this.lanAllowAdmin) ? '1' : '0',
        ACCESS_POLICY: accessPolicy,
        ADMIN_ACCESS_POLICY: adminAccessPolicy
      }
    );
    fs.writeFileSync(this.httpdConfPath, httpdConfContent, 'utf8');
  }

  async start(onStatus = () => {}) {
    cleanupStalePidFile(this.pidFile, ['httpd.exe']);
    this.writeConfigs();

    onStatus('Menjalankan layanan aplikasi SLiMS...');
    const logFd = fs.openSync(path.join(this.paths.logsDir, 'apache-stdout.log'), 'a');

    const env = {
      ...process.env,
      PATH: `${this.paths.phpDir};${path.join(this.paths.apacheDir, 'bin')};${process.env.PATH || ''}`,
      SLIMS_DESKTOP: '1',
      SLIMS_LAN_MODE: this.lanAccessEnabled ? '1' : '0',
      SLIMS_LAN_ALLOW_ADMIN: (this.lanAccessEnabled && this.lanAllowAdmin) ? '1' : '0',
      SLIMS_DATA_DIR: this.paths.dataRoot,
      SLIMS_DB_HOST: '127.0.0.1',
      SLIMS_DB_PORT: String(this.dbPort),
      SLIMS_DB_NAME: this.dbName,
      SLIMS_DB_USER: 'root',
      SLIMS_DB_PASS: ''
    };

    this.process = spawn(this.httpdBin, ['-f', this.httpdConfPath, '-DFOREGROUND'], {
      cwd: this.paths.apacheDir,
      env,
      windowsHide: true,
      stdio: ['ignore', logFd, logFd]
    });
    fs.closeSync(logFd);

    let spawnError = null;
    this.process.once('error', (err) => { spawnError = err; });
    this.process.once('exit', (code) => {
      if (code && code !== 0 && !spawnError) {
        spawnError = new Error(`Apache berhenti dengan kode ${code}`);
      }
    });

    await this.waitUntilReady(25000, () => spawnError);
  }

  _checkHttp() {
    return new Promise((resolve) => {
      const req = http.get(`${this.baseUrl}/index.php?p=login`, { timeout: 4000 }, (res) => {
        res.resume();
        resolve(res.statusCode >= 200 && res.statusCode < 400);
      });
      req.on('error', () => resolve(false));
      req.on('timeout', () => {
        req.destroy();
        resolve(false);
      });
    });
  }

  async waitUntilReady(timeoutMs = 25000, getError = () => null) {
    const start = Date.now();
    while (Date.now() - start < timeoutMs) {
      const err = getError();
      if (err) {
        const logTail = this._readLogTail();
        throw new Error(`${err.message}${logTail ? `\n${logTail}` : ''}`);
      }
      if (await this._checkHttp()) return;
      await sleep(300);
    }
    const logTail = this._readLogTail();
    throw new Error(`Layanan SLiMS tidak merespons dalam ${timeoutMs / 1000} detik.${logTail ? `\n${logTail}` : ''}`);
  }

  _readLogTail() {
    try {
      if (!fs.existsSync(this.errorLog)) return '';
      const txt = fs.readFileSync(this.errorLog, 'utf8');
      return txt.split(/\r?\n/).slice(-12).join('\n').trim();
    } catch {
      return '';
    }
  }

  async stop() {
    if (this.process && this.process.pid) {
      killProcessTree(this.process.pid);
    }
    this.process = null;
    cleanupStalePidFile(this.pidFile, ['httpd.exe']);
  }
}

module.exports = WebServerService;
