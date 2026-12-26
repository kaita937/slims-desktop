'use strict';

const fs = require('fs');
const path = require('path');
const { spawn, execFileSync } = require('child_process');
const { toPosixPath, renderTemplate } = require('./paths');
const { cleanupStalePidFile, killProcessTree, sleep } = require('./process-util');
const { runPendingMigrations } = require('./migrations');

class DatabaseService {
  constructor(paths, options = {}) {
    this.paths = paths;
    this.port = options.port || 33079;
    this.dbName = options.dbName || 'slims';
    this.appVersion = options.appVersion || '9.8.0';
    this.process = null;
    this.myIniPath = path.join(paths.runtimeConfDir, 'my.ini');
    this.pidFile = path.join(paths.logsDir, 'mariadb.pid');
    this.errorLog = path.join(paths.logsDir, 'mariadb-error.log');
    this.isFirstBoot = false;
  }

  _pickBin(candidates) {
    const binDir = path.join(this.paths.mariadbDir, 'bin');
    for (const name of candidates) {
      const full = path.join(binDir, name);
      if (fs.existsSync(full)) return full;
    }
    throw new Error(`MariaDB binary not found in ${binDir} (tried: ${candidates.join(', ')})`);
  }

  get mariadbdBin() { return this._pickBin(['mariadbd.exe', 'mysqld.exe']); }
  get mysqlBin() { return this._pickBin(['mariadb.exe', 'mysql.exe']); }
  get mysqlAdminBin() { return this._pickBin(['mariadb-admin.exe', 'mysqladmin.exe']); }
  get mysqlDumpBin() { return this._pickBin(['mariadb-dump.exe', 'mysqldump.exe']); }
  get installDbBin() { return this._pickBin(['mariadb-install-db.exe', 'mysql_install_db.exe']); }
  get phpBin() { return path.join(this.paths.phpDir, 'php.exe'); }

  writeConfig() {
    const tplPath = path.join(this.paths.templatesRoot, 'my.ini.tpl');
    const content = renderTemplate(tplPath, {
      MARIADB_DIR: toPosixPath(this.paths.mariadbDir),
      DB_DATA_DIR: toPosixPath(this.paths.mariadbDataDir),
      TEMP_DIR: toPosixPath(this.paths.tempDir),
      LOGS_DIR: toPosixPath(this.paths.logsDir),
      DB_PORT: this.port
    });
    fs.writeFileSync(this.myIniPath, content, 'utf8');
  }

  ensureSystemTables(onStatus = () => {}) {
    const mysqlSystemDir = path.join(this.paths.mariadbDataDir, 'mysql');
    if (fs.existsSync(mysqlSystemDir)) return;

    onStatus('Menyiapkan struktur awal database lokal...');
    execFileSync(this.installDbBin, [
      `--datadir=${this.paths.mariadbDataDir}`,
      '--default-user'
    ], {
      cwd: this.paths.mariadbDir,
      windowsHide: true,
      stdio: 'pipe',
      timeout: 60000
    });
  }

  async start(onStatus = () => {}) {
    cleanupStalePidFile(this.pidFile, ['mariadbd.exe', 'mysqld.exe']);
    this.ensureSystemTables(onStatus);
    this.writeConfig();

    onStatus('Menjalankan server database lokal...');
    const logFd = fs.openSync(path.join(this.paths.logsDir, 'mariadb-stdout.log'), 'a');

    this.process = spawn(this.mariadbdBin, [`--defaults-file=${this.myIniPath}`], {
      cwd: this.paths.mariadbDir,
      windowsHide: true,
      stdio: ['ignore', logFd, logFd]
    });
    fs.closeSync(logFd);

    let spawnError = null;
    this.process.once('error', (err) => { spawnError = err; });
    this.process.once('exit', (code) => {
      if (this.process && this.process.exitCode === null) {
        this.process = null;
      }
      if (code && code !== 0 && !spawnError) {
        spawnError = new Error(`MariaDB berhenti dengan kode ${code}`);
      }
    });

    await this.waitUntilReady(30000, () => spawnError);
    await this.ensureSlimsDatabase(onStatus);
    await runPendingMigrations(this.paths, this, this.appVersion, onStatus);
  }

  ping() {
    try {
      execFileSync(this.mysqlAdminBin, [
        '--protocol=TCP',
        '-h', '127.0.0.1',
        '-P', String(this.port),
        '-u', 'root',
        'ping'
      ], {
        windowsHide: true,
        stdio: 'ignore',
        timeout: 3000
      });
      return true;
    } catch {
      return false;
    }
  }

  async waitUntilReady(timeoutMs = 30000, getError = () => null) {
    const start = Date.now();
    while (Date.now() - start < timeoutMs) {
      const err = getError();
      if (err) {
        const logTail = this._readLogTail();
        throw new Error(`${err.message}${logTail ? `\n${logTail}` : ''}`);
      }
      if (this.ping()) return;
      await sleep(350);
    }
    const logTail = this._readLogTail();
    throw new Error(`MariaDB tidak merespons dalam ${timeoutMs / 1000} detik.${logTail ? `\n${logTail}` : ''}`);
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

  execSql(sql, database = null) {
    const args = [
      '--protocol=TCP',
      '-h', '127.0.0.1',
      '-P', String(this.port),
      '-u', 'root',
      '--default-character-set=utf8mb4',
      '-N', '-B'
    ];
    if (database) args.push(database);
    args.push('-e', sql);

    return execFileSync(this.mysqlBin, args, {
      windowsHide: true,
      encoding: 'utf8',
      timeout: 30000
    });
  }

  importSqlFile(sqlFilePath, database = this.dbName) {
    return new Promise((resolve, reject) => {
      if (!fs.existsSync(sqlFilePath)) {
        return reject(new Error(`File SQL tidak ditemukan: ${sqlFilePath}`));
      }

      const args = [
        '--protocol=TCP',
        '-h', '127.0.0.1',
        '-P', String(this.port),
        '-u', 'root',
        '--default-character-set=utf8mb4',
        database
      ];

      const proc = spawn(this.mysqlBin, args, {
        windowsHide: true,
        stdio: ['pipe', 'ignore', 'pipe']
      });

      let stderr = '';
      proc.stderr.on('data', (chunk) => { stderr += chunk.toString('utf8'); });

      const readStream = fs.createReadStream(sqlFilePath);
      readStream.on('error', (err) => {
        proc.kill();
        reject(err);
      });
      readStream.pipe(proc.stdin);

      proc.on('error', reject);
      proc.on('close', (code) => {
        if (code !== 0) {
          return reject(new Error(`Import SQL gagal (exit ${code}): ${stderr.trim()}`));
        }
        resolve();
      });
    });
  }

  async ensureSlimsDatabase(onStatus = () => {}) {
    const dbExists = this.execSql(`SHOW DATABASES LIKE '${this.dbName}';`).trim() === this.dbName;

    if (!dbExists || !fs.existsSync(this.paths.initMarker)) {
      this.isFirstBoot = true;
      onStatus('Menginisialisasi database SLiMS pertama kali...');

      this.execSql(
        `CREATE DATABASE IF NOT EXISTS \`${this.dbName}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;`
      );

      // Import schema only if biblio table does not exist yet
      const hasTables = this.execSql('SHOW TABLES;', this.dbName).trim().length > 0;
      if (!hasTables) {
        const schemaPath = path.join(this.paths.slimsRoot, 'install', 'senayan.sql');
        await this.importSqlFile(schemaPath, this.dbName);

        // senayan.sql default hash is not 'admin' — explicitly set valid bcrypt hash for 'admin'
        onStatus('Menyiapkan akun awal pustakawan...');
        const adminHash = execFileSync(this.phpBin, [
          '-r',
          "echo password_hash('admin', PASSWORD_BCRYPT);"
        ], {
          windowsHide: true,
          encoding: 'utf8'
        }).trim();

        const escapedHash = adminHash.replace(/'/g, "\\'");
        this.execSql(
          `UPDATE \`user\` SET \`passwd\` = '${escapedHash}' WHERE \`username\` = 'admin';`,
          this.dbName
        );
      }

      fs.writeFileSync(
        this.paths.initMarker,
        JSON.stringify({
          initializedAt: new Date().toISOString(),
          version: '9.8.0',
          defaultCredentialsHint: true
        }, null, 2),
        'utf8'
      );
    }
  }

  async importSampleData() {
    const samplePath = path.join(this.paths.slimsRoot, 'install', 'sampledata.sql');
    await this.importSqlFile(samplePath, this.dbName);
  }

  dumpDatabase(targetSqlPath) {
    return new Promise((resolve, reject) => {
      const args = [
        '--protocol=TCP',
        '-h', '127.0.0.1',
        '-P', String(this.port),
        '-u', 'root',
        '--default-character-set=utf8mb4',
        '--single-transaction',
        '--routines',
        '--triggers',
        '--add-drop-table',
        '--hex-blob',
        this.dbName
      ];

      const outStream = fs.createWriteStream(targetSqlPath);
      const proc = spawn(this.mysqlDumpBin, args, {
        windowsHide: true,
        stdio: ['ignore', 'pipe', 'pipe']
      });

      let stderr = '';
      proc.stderr.on('data', (chunk) => { stderr += chunk.toString('utf8'); });
      proc.stdout.pipe(outStream);

      proc.on('error', (err) => {
        outStream.close();
        reject(err);
      });

      proc.on('close', (code) => {
        outStream.end(() => {
          if (code !== 0) {
            return reject(new Error(`Backup database gagal (exit ${code}): ${stderr.trim()}`));
          }
          resolve(targetSqlPath);
        });
      });
    });
  }

  async stop() {
    try {
      execFileSync(this.mysqlAdminBin, [
        '--protocol=TCP',
        '-h', '127.0.0.1',
        '-P', String(this.port),
        '-u', 'root',
        'shutdown'
      ], {
        windowsHide: true,
        stdio: 'ignore',
        timeout: 8000
      });
    } catch {
      // Fallback to killing spawned PID
    }

    const start = Date.now();
    while (this.process && this.process.exitCode === null && Date.now() - start < 5000) {
      await sleep(150);
    }

    if (this.process && this.process.exitCode === null && this.process.pid) {
      killProcessTree(this.process.pid);
    }
    this.process = null;
    cleanupStalePidFile(this.pidFile, ['mariadbd.exe', 'mysqld.exe']);
  }
}

module.exports = DatabaseService;
