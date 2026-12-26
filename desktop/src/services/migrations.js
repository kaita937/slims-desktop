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

async function runPendingMigrations(paths, dbService, targetAppVersion, onStatus = () => {}) {
  const migrationsDir = paths.migrationsRoot;
  let meta = {
    initializedAt: new Date().toISOString(),
    version: '9.8.0',
    appliedMigrations: []
  };

  if (fs.existsSync(paths.initMarker)) {
    try {
      const parsed = JSON.parse(fs.readFileSync(paths.initMarker, 'utf8'));
      meta = {
        ...meta,
        ...parsed,
        appliedMigrations: Array.isArray(parsed.appliedMigrations) ? parsed.appliedMigrations : []
      };
    } catch {
      // Keep default metadata if corrupted
    }
  }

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
  }

  if (newlyApplied.length > 0 || (targetAppVersion && compareSemver(targetAppVersion, currentDbVersion) > 0)) {
    meta.version = targetAppVersion || currentDbVersion;
    meta.appliedMigrations = Array.from(appliedSet);
    meta.lastMigratedAt = new Date().toISOString();
    fs.writeFileSync(paths.initMarker, JSON.stringify(meta, null, 2), 'utf8');
  }

  return newlyApplied;
}

module.exports = {
  normalizeVersion,
  compareSemver,
  runPendingMigrations
};
