'use strict';

const fs = require('fs');
const path = require('path');

function normalizeVersion(ver) {
  const clean = String(ver || '0.0.0').trim().replace(/^v/i, '').split('-')[0];
  const parts = clean.split('.').map((n) => parseInt(n, 10) || 0);
  while (parts.length < 3) parts.push(0);
  return parts.slice(0, 3);
}

function compareSemver(a, b) {
  const pa = normalizeVersion(a);
  const pb = normalizeVersion(b);
  for (let i = 0; i < 3; i++) {
    if (pa[i] > pb[i]) return 1;
    if (pa[i] < pb[i]) return -1;
  }
  return 0;
}

function readInitMeta(initMarkerPath) {
  let meta = {
    initializedAt: new Date().toISOString(),
    version: '9.8.0',
    appliedMigrations: []
  };

  if (fs.existsSync(initMarkerPath)) {
    try {
      const parsed = JSON.parse(fs.readFileSync(initMarkerPath, 'utf8'));
      meta = {
        ...meta,
        ...parsed,
        appliedMigrations: Array.isArray(parsed.appliedMigrations) ? parsed.appliedMigrations : []
      };
    } catch {
      // Keep default metadata if corrupted
    }
  }

  return meta;
}

function writeInitMeta(initMarkerPath, meta) {
  fs.writeFileSync(initMarkerPath, JSON.stringify(meta, null, 2), 'utf8');
}

async function runPendingMigrations(paths, dbService, targetAppVersion, onStatus = () => {}) {
  const migrationsDir = paths.migrationsRoot;
  const meta = readInitMeta(paths.initMarker);

  const currentDbVersion = meta.version || '9.8.0';
  const appliedSet = new Set(meta.appliedMigrations);
  const newlyApplied = [];

  if (fs.existsSync(migrationsDir)) {
    const files = fs.readdirSync(migrationsDir)
      .filter((f) => f.toLowerCase().endsWith('.sql'))
      .map((f) => ({
        file: f,
        ver: f.replace(/\.sql$/i, ''),
        fullPath: path.join(migrationsDir, f)
      }))
      .filter((item) => /^\d+\.\d+\.\d+/.test(item.ver))
      .sort((x, y) => compareSemver(x.ver, y.ver));

    for (const item of files) {
      const isNewerThanDb = compareSemver(item.ver, currentDbVersion) > 0;
      const isWithinAppTarget = !targetAppVersion || compareSemver(item.ver, targetAppVersion) <= 0;
      if (!appliedSet.has(item.file) && isNewerThanDb && isWithinAppTarget) {
        onStatus(`Menjalankan pembaruan struktur database (v${item.ver})...`);
        await dbService.importSqlFile(item.fullPath);
        appliedSet.add(item.file);
        newlyApplied.push(item.file);
      }
    }

    const hotfixesDir = path.join(migrationsDir, 'hotfixes');
    if (fs.existsSync(hotfixesDir)) {
      const hotfixFiles = fs.readdirSync(hotfixesDir)
        .filter((f) => f.toLowerCase().endsWith('.sql'))
        .sort()
        .map((f) => ({
          key: `hotfixes/${f}`,
          verMatch: f.match(/^(\d+\.\d+\.\d+)/),
          fullPath: path.join(hotfixesDir, f)
        }));

      for (const item of hotfixFiles) {
        const ver = item.verMatch ? item.verMatch[1] : null;
        const isWithinAppTarget = !ver || !targetAppVersion || compareSemver(ver, targetAppVersion) <= 0;
        if (!appliedSet.has(item.key) && isWithinAppTarget) {
          onStatus(`Menjalankan migrasi hotfix database (${path.basename(item.fullPath)})...`);
          await dbService.importSqlFile(item.fullPath);
          appliedSet.add(item.key);
          newlyApplied.push(item.key);
        }
      }
    }
  }

  if (newlyApplied.length > 0 || (targetAppVersion && compareSemver(targetAppVersion, currentDbVersion) > 0)) {
    meta.version = targetAppVersion || currentDbVersion;
    meta.appliedMigrations = Array.from(appliedSet);
    meta.lastMigratedAt = new Date().toISOString();
    writeInitMeta(paths.initMarker, meta);
  }

  return newlyApplied;
}

async function applyHotfixMigrationFiles(paths, dbService, sqlFiles, onStatus = () => {}) {
  if (!Array.isArray(sqlFiles) || sqlFiles.length === 0) return [];

  const meta = readInitMeta(paths.initMarker);
  const appliedSet = new Set(meta.appliedMigrations);
  const newlyApplied = [];

  for (const sqlPath of sqlFiles) {
    if (!sqlPath || !fs.existsSync(sqlPath)) continue;
    const key = `hotfixes/${path.basename(sqlPath)}`;
    if (appliedSet.has(key)) continue;

    onStatus(`Menjalankan migrasi database (${path.basename(sqlPath)})...`);
    await dbService.importSqlFile(sqlPath);
    appliedSet.add(key);
    newlyApplied.push(key);
  }

  if (newlyApplied.length > 0) {
    meta.appliedMigrations = Array.from(appliedSet);
    meta.lastMigratedAt = new Date().toISOString();
    writeInitMeta(paths.initMarker, meta);
  }

  return newlyApplied;
}

module.exports = {
  normalizeVersion,
  compareSemver,
  runPendingMigrations,
  applyHotfixMigrationFiles
};
