'use strict';

const crypto = require('crypto');
const fs = require('fs');
const path = require('path');
const { execFile } = require('child_process');
const { fetchJson, fetchJsonWithMeta, downloadFile } = require('./net-util');
const { applyHotfixMigrationFiles } = require('./migrations');
const {
  rawFs,
  safeRemoveFile,
  safeRemoveDir,
  extractZipFast
} = require('./portable-fs');

const DEFAULT_HOTFIX_REPO = 'kaita937/slims-desktop';
const DEFAULT_HOTFIX_BRANCH = 'hotfix-channel';
const DEFAULT_HOTFIX_MANIFEST_URL = `https://raw.githubusercontent.com/${DEFAULT_HOTFIX_REPO}/${DEFAULT_HOTFIX_BRANCH}/hotfix-manifest.json`;
const DEFAULT_HOTFIX_BASE_URL = `https://raw.githubusercontent.com/${DEFAULT_HOTFIX_REPO}/${DEFAULT_HOTFIX_BRANCH}/`;
const DEFAULT_HOTFIX_BRANCH_API_URL = `https://api.github.com/repos/${DEFAULT_HOTFIX_REPO}/branches/${DEFAULT_HOTFIX_BRANCH}`;
const DEFAULT_HOTFIX_SHA_RAW_PREFIX = `https://raw.githubusercontent.com/${DEFAULT_HOTFIX_REPO}/`;

function computeFileSha256(filePath) {
  return new Promise((resolve, reject) => {
    const hash = crypto.createHash('sha256');
    const stream = rawFs.createReadStream(filePath);
    stream.on('data', (chunk) => hash.update(chunk));
    stream.on('error', reject);
    stream.on('end', () => resolve(hash.digest('hex').toLowerCase()));
  });
}

function copyDirFast(srcDir, dstDir) {
  return new Promise((resolve, reject) => {
    safeRemoveDir(dstDir);
    fs.mkdirSync(dstDir, { recursive: true });

    if (process.platform !== 'win32') {
      try {
        fs.cpSync(srcDir, dstDir, { recursive: true, force: true });
        return resolve();
      } catch (err) {
        return reject(err);
      }
    }

    // Robocopy mirrors large trees (6,800+ files) significantly faster than JS recursion.
    // Exit codes 0-7 indicate success; >= 8 indicate failures.
    execFile('robocopy.exe', [
      srcDir,
      dstDir,
      '/E',
      '/MT:8',
      '/R:1',
      '/W:1',
      '/NFL',
      '/NDL',
      '/NJH',
      '/NJS',
      '/NP'
    ], {
      windowsHide: true,
      timeout: 300000
    }, (err) => {
      const code = err && typeof err.code === 'number' ? err.code : 0;
      if (!err || code < 8) {
        return resolve();
      }
      try {
        safeRemoveDir(dstDir);
        fs.cpSync(srcDir, dstDir, { recursive: true, force: true });
        resolve();
      } catch (fallbackErr) {
        reject(fallbackErr);
      }
    });
  });
}

function resolveInsideRoot(rootDir, relativePath) {
  const cleanRel = String(relativePath || '').replace(/^[/\\]+/, '');
  if (!cleanRel) return null;
  const baseResolved = path.resolve(rootDir);
  const targetResolved = path.resolve(baseResolved, cleanRel);
  if (
    targetResolved !== baseResolved &&
    !targetResolved.startsWith(baseResolved + path.sep)
  ) {
    throw new Error(`Jalur file tidak aman di paket hotfix: ${relativePath}`);
  }
  return targetResolved;
}

class HotfixService {
  constructor(paths, options = {}) {
    this.paths = paths;
    this.appVersion = options.appVersion || paths.appVersion || '9.8.0';
    this.manifestUrl = options.manifestUrl || process.env.SLIMS_HOTFIX_MANIFEST_URL || DEFAULT_HOTFIX_MANIFEST_URL;
    this.baseRawUrl = options.baseRawUrl || process.env.SLIMS_HOTFIX_BASE_URL || DEFAULT_HOTFIX_BASE_URL;
    const isDefaultManifest = this.manifestUrl === DEFAULT_HOTFIX_MANIFEST_URL;
    this.branchApiUrl = options.branchApiUrl || process.env.SLIMS_HOTFIX_BRANCH_API_URL || (isDefaultManifest ? DEFAULT_HOTFIX_BRANCH_API_URL : '');
    this.shaRawPrefix = options.shaRawPrefix || process.env.SLIMS_HOTFIX_SHA_RAW_PREFIX || DEFAULT_HOTFIX_SHA_RAW_PREFIX;
    this.getMainWindow = options.getMainWindow || (() => null);
    this.getDbService = options.getDbService || (() => null);
    this.stopWebServer = options.stopWebServer || (async () => {});
    this.startWebServer = options.startWebServer || (async () => {});
    this.reloadWindows = options.reloadWindows || (() => {});
  }

  get userAgent() {
    return `SLiMS-Desktop-Hotfix/${this.appVersion}`;
  }

  get lastVersionMarkerPath() {
    return path.join(this.paths.hotfixDir, 'last-app-version.txt');
  }

  get branchCachePath() {
    return path.join(this.paths.hotfixDir, 'branch-cache.json');
  }

  _readBranchCache() {
    try {
      if (!fs.existsSync(this.branchCachePath)) return null;
      const parsed = JSON.parse(fs.readFileSync(this.branchCachePath, 'utf8'));
      if (parsed && /^[0-9a-f]{40}$/i.test(String(parsed.sha || ''))) {
        return {
          sha: String(parsed.sha).toLowerCase(),
          etag: String(parsed.etag || '')
        };
      }
    } catch {
      // Ignore corrupt cache and fetch fresh
    }
    return null;
  }

  _writeBranchCache(sha, etag = '') {
    try {
      fs.mkdirSync(this.paths.hotfixDir, { recursive: true });
      fs.writeFileSync(this.branchCachePath, JSON.stringify({
        sha: String(sha).toLowerCase(),
        etag: String(etag || ''),
        updatedAt: new Date().toISOString()
      }, null, 2), 'utf8');
    } catch {
      // Non-fatal cache write failure
    }
  }

  async _resolveFreshManifestTarget() {
    if (!this.branchApiUrl) {
      return { manifestUrl: this.manifestUrl, baseUrl: this.baseRawUrl, sha: '', notFound: false };
    }

    const cached = this._readBranchCache();
    const headers = { 'Cache-Control': 'no-cache' };
    if (cached && cached.etag) {
      headers['If-None-Match'] = cached.etag;
    }

    try {
      const res = await fetchJsonWithMeta(this.branchApiUrl, {
        userAgent: this.userAgent,
        headers,
        timeoutMs: 10000
      });

      let sha = '';
      if (res.statusCode === 304 && cached) {
        sha = cached.sha;
      } else if (res.data && res.data.commit && res.data.commit.sha) {
        const candidate = String(res.data.commit.sha).trim().toLowerCase();
        if (/^[0-9a-f]{40}$/.test(candidate)) {
          sha = candidate;
          this._writeBranchCache(sha, (res.headers && res.headers.etag) || '');
        }
      }

      if (sha) {
        const prefix = this.shaRawPrefix.endsWith('/') ? this.shaRawPrefix : `${this.shaRawPrefix}/`;
        return {
          manifestUrl: `${prefix}${sha}/hotfix-manifest.json`,
          baseUrl: `${prefix}${sha}/`,
          sha,
          notFound: false
        };
      }
    } catch (err) {
      if (/HTTP 404/i.test(String(err && err.message))) {
        return { manifestUrl: this.manifestUrl, baseUrl: this.baseRawUrl, sha: '', notFound: true };
      }
      // Fall back to raw branch URL on rate-limit (403/429), timeout, or proxy error
    }

    return { manifestUrl: this.manifestUrl, baseUrl: this.baseRawUrl, sha: '', notFound: false };
  }

  get liveDirForCurrentVersion() {
    return path.join(this.paths.slimsLiveRoot, this.appVersion);
  }

  readState() {
    const empty = {
      baseVersion: this.appVersion,
      appliedRevision: 0,
      appliedCommit: '',
      appliedAt: null,
      pending: null
    };

    if (!fs.existsSync(this.paths.hotfixStatePath)) return empty;
    try {
      const parsed = JSON.parse(fs.readFileSync(this.paths.hotfixStatePath, 'utf8'));
      if (!parsed || parsed.baseVersion !== this.appVersion) {
        return empty;
      }
      return {
        ...empty,
        ...parsed
      };
    } catch {
      return empty;
    }
  }

  writeState(state) {
    fs.mkdirSync(this.paths.hotfixDir, { recursive: true });
    fs.writeFileSync(this.paths.hotfixStatePath, JSON.stringify(state, null, 2), 'utf8');
  }

  clearOpcache() {
    safeRemoveDir(this.paths.opcacheDir);
    fs.mkdirSync(this.paths.opcacheDir, { recursive: true });
  }

  cleanupStaleHotfixes() {
    fs.mkdirSync(this.paths.hotfixDir, { recursive: true });

    // Invalidate PHP opcache file cache whenever app base version changes
    let prevVersion = '';
    if (fs.existsSync(this.lastVersionMarkerPath)) {
      try {
        prevVersion = fs.readFileSync(this.lastVersionMarkerPath, 'utf8').trim();
      } catch {
        prevVersion = '';
      }
    }
    if (prevVersion !== this.appVersion) {
      this.clearOpcache();
      fs.writeFileSync(this.lastVersionMarkerPath, this.appVersion, 'utf8');
    }

    // Remove slims-live directories belonging to older/different app versions
    if (fs.existsSync(this.paths.slimsLiveRoot)) {
      const entries = fs.readdirSync(this.paths.slimsLiveRoot, { withFileTypes: true });
      for (const entry of entries) {
        if (entry.name === this.appVersion) continue;
        safeRemoveDir(path.join(this.paths.slimsLiveRoot, entry.name));
      }
    }

    // Remove stale staged/zip leftovers not referenced by active pending state
    const state = this.readState();
    const pendingZip = state.pending && state.pending.zipPath ? path.resolve(state.pending.zipPath) : '';
    const pendingStage = state.pending && state.pending.stagedDir ? path.resolve(state.pending.stagedDir) : '';

    const hotfixEntries = fs.readdirSync(this.paths.hotfixDir, { withFileTypes: true });
    for (const entry of hotfixEntries) {
      const fullPath = path.resolve(path.join(this.paths.hotfixDir, entry.name));
      if (entry.isDirectory() && /^staged-/i.test(entry.name) && fullPath !== pendingStage) {
        safeRemoveDir(fullPath);
      } else if (entry.isFile() && /\.(zip|part)$/i.test(entry.name) && fullPath !== pendingZip) {
        safeRemoveFile(fullPath);
      }
    }

    // Reset state file on disk if it belonged to an older baseVersion
    if (fs.existsSync(this.paths.hotfixStatePath)) {
      try {
        const rawState = JSON.parse(fs.readFileSync(this.paths.hotfixStatePath, 'utf8'));
        if (!rawState || rawState.baseVersion !== this.appVersion) {
          this.writeState(state);
        }
      } catch {
        this.writeState(state);
      }
    }
  }

  async _ensureLiveSlimsCopy() {
    const liveDir = this.liveDirForCurrentVersion;
    if (fs.existsSync(path.join(liveDir, 'sysconfig.inc.php'))) {
      return liveDir;
    }

    const tmpDir = `${liveDir}.tmp-${Date.now()}`;
    try {
      await copyDirFast(this.paths.baseSlimsRoot, tmpDir);
      safeRemoveDir(liveDir);
      fs.mkdirSync(path.dirname(liveDir), { recursive: true });
      rawFs.renameSync(tmpDir, liveDir);
      return liveDir;
    } catch (err) {
      safeRemoveDir(tmpDir);
      throw err;
    }
  }

  async _applyExtractedPackage(stagedDir, meta, dbService, onStatus = () => {}) {
    onStatus('Menyiapkan direktori aplikasi untuk pembaruan ringan...');
    const liveDir = await this._ensureLiveSlimsCopy();

    const stagedSlimsDir = path.join(stagedDir, 'slims');
    if (fs.existsSync(stagedSlimsDir)) {
      const walkAndValidate = (dir, relPrefix = '') => {
        const entries = fs.readdirSync(dir, { withFileTypes: true });
        for (const entry of entries) {
          const relPath = relPrefix ? path.join(relPrefix, entry.name) : entry.name;
          const srcPath = path.join(dir, entry.name);
          const dstPath = resolveInsideRoot(liveDir, relPath);
          if (entry.isDirectory()) {
            fs.mkdirSync(dstPath, { recursive: true });
            walkAndValidate(srcPath, relPath);
          } else {
            fs.mkdirSync(path.dirname(dstPath), { recursive: true });
            fs.copyFileSync(srcPath, dstPath);
          }
        }
      };
      onStatus('Menyalin file perbaikan aplikasi...');
      walkAndValidate(stagedSlimsDir);
    }

    const deleteList = Array.isArray(meta.deleteFiles) ? meta.deleteFiles : [];
    for (const relDel of deleteList) {
      const targetDel = resolveInsideRoot(liveDir, relDel);
      if (targetDel && fs.existsSync(targetDel)) {
        safeRemoveFile(targetDel);
      }
    }

    const stagedMigrationsDir = path.join(stagedDir, 'migrations');
    if (dbService && fs.existsSync(stagedMigrationsDir)) {
      const sqlFiles = fs.readdirSync(stagedMigrationsDir)
        .filter((f) => f.toLowerCase().endsWith('.sql'))
        .sort()
        .map((f) => path.join(stagedMigrationsDir, f));
      if (sqlFiles.length > 0) {
        await applyHotfixMigrationFiles(this.paths, dbService, sqlFiles, onStatus);
      }
    }

    this.clearOpcache();
    this.paths.slimsRoot = liveDir;

    const nextState = {
      baseVersion: this.appVersion,
      appliedRevision: Number(meta.revision || 0),
      appliedCommit: String(meta.commit || ''),
      appliedMessage: String(meta.message || ''),
      appliedAt: new Date().toISOString(),
      pending: null
    };
    this.writeState(nextState);
    return nextState;
  }

  async applyPendingIfAny(dbService, onStatus = () => {}) {
    const state = this.readState();
    if (!state.pending) return false;

    const { stagedDir, zipPath, meta } = state.pending;
    let activeStage = stagedDir;

    try {
      if (!activeStage || !fs.existsSync(activeStage)) {
        if (zipPath && fs.existsSync(zipPath)) {
          activeStage = path.join(this.paths.hotfixDir, `staged-r${meta.revision}-${Date.now()}`);
          await extractZipFast(zipPath, activeStage);
        } else {
          this.writeState({ ...state, pending: null });
          return false;
        }
      }

      await this._applyExtractedPackage(activeStage, meta, dbService, onStatus);
      safeRemoveDir(activeStage);
      if (zipPath) safeRemoveFile(zipPath);
      return true;
    } catch (err) {
      safeRemoveDir(activeStage);
      if (zipPath) safeRemoveFile(zipPath);
      this.writeState({ ...state, pending: null });
      throw err;
    }
  }

  async checkManifest() {
    const state = this.readState();
    const target = await this._resolveFreshManifestTarget();
    if (target.notFound) {
      return { available: false, state, entry: null };
    }

    let manifest = null;
    let resolvedBaseUrl = target.sha ? target.baseUrl : '';

    // Primary fetch (immutable commit-SHA URL when available -> 0s CDN delay)
    try {
      const sep = target.manifestUrl.includes('?') ? '&' : '?';
      const urlToFetch = target.sha ? target.manifestUrl : `${target.manifestUrl}${sep}t=${Date.now()}`;
      manifest = await fetchJson(urlToFetch, {
        userAgent: this.userAgent,
        headers: { 'Cache-Control': 'no-cache' }
      });
    } catch (err) {
      // If commit-SHA fetch fails, fall back cleanly to the branch manifest URL
      if (target.sha) {
        resolvedBaseUrl = '';
        const sep = this.manifestUrl.includes('?') ? '&' : '?';
        try {
          manifest = await fetchJson(`${this.manifestUrl}${sep}t=${Date.now()}`, {
            userAgent: this.userAgent,
            headers: { 'Cache-Control': 'no-cache' }
          });
        } catch (fallbackErr) {
          if (/HTTP 404/i.test(String(fallbackErr && fallbackErr.message))) {
            return { available: false, state, entry: null };
          }
          throw fallbackErr;
        }
      } else {
        // Branch/channel may not exist yet before the first hotfix is published
        if (/HTTP 404/i.test(String(err && err.message))) {
          return { available: false, state, entry: null };
        }
        throw err;
      }
    }

    const rawEntry = manifest && manifest.versions && manifest.versions[this.appVersion];

    if (!rawEntry || Number(rawEntry.revision || 0) <= Number(state.appliedRevision || 0)) {
      return { available: false, state, entry: null };
    }

    const entry = resolvedBaseUrl
      ? { ...rawEntry, resolvedBaseUrl, resolvedSha: target.sha }
      : rawEntry;

    return { available: true, state, entry };
  }

  async downloadAndStage(entry, onProgress = () => {}) {
    if (!entry || !entry.file) {
      throw new Error('Metadata paket perbaikan tidak lengkap.');
    }

    fs.mkdirSync(this.paths.hotfixDir, { recursive: true });
    const zipUrl = entry.url || new URL(entry.file, entry.resolvedBaseUrl || this.baseRawUrl).toString();
    const zipPath = path.join(this.paths.hotfixDir, `hotfix-${this.appVersion}-r${entry.revision}.zip`);
    const stagedDir = path.join(this.paths.hotfixDir, `staged-r${entry.revision}-${Date.now()}`);

    await downloadFile(zipUrl, zipPath, {
      userAgent: this.userAgent,
      onProgress
    });

    if (entry.sha256) {
      const actualHash = await computeFileSha256(zipPath);
      if (actualHash !== String(entry.sha256).toLowerCase()) {
        safeRemoveFile(zipPath);
        throw new Error('Verifikasi keamanan (SHA-256) paket perbaikan gagal.');
      }
    }

    await extractZipFast(zipPath, stagedDir);

    let meta = {
      baseVersion: this.appVersion,
      revision: Number(entry.revision),
      commit: String(entry.commit || ''),
      message: String(entry.message || ''),
      deleteFiles: Array.isArray(entry.deleteFiles) ? entry.deleteFiles : []
    };

    const metaPath = path.join(stagedDir, 'hotfix-meta.json');
    if (fs.existsSync(metaPath)) {
      try {
        const parsedMeta = JSON.parse(fs.readFileSync(metaPath, 'utf8'));
        meta = { ...meta, ...parsedMeta };
      } catch {
        // Use manifest entry metadata fallback
      }
    }

    return { stagedDir, zipPath, meta };
  }

  async applyHotfixLive(stagedDir, zipPath, meta, onStatus = () => {}) {
    const dbService = this.getDbService();
    let webStopped = false;
    try {
      await this.stopWebServer();
      webStopped = true;
      await this._applyExtractedPackage(stagedDir, meta, dbService, onStatus);
    } finally {
      if (webStopped) {
        await this.startWebServer();
      }
      safeRemoveDir(stagedDir);
      if (zipPath) safeRemoveFile(zipPath);
    }
    this.reloadWindows();
  }

  async checkAndPrompt({ manual = false, onProgressWindow = null } = {}) {
    const { available, state, entry } = await this.checkManifest();
    if (!available) {
      return { available: false, appliedRevision: state.appliedRevision || 0 };
    }

    if (!manual && state.pending && Number(state.pending.revision) === Number(entry.revision)) {
      return { available: true, prompted: false, action: 'already-staged' };
    }

    const { dialog } = require('electron');
    const parent = this.getMainWindow() || undefined;
    const summaryText = entry.message ? `\nRingkasan: ${entry.message}` : '';

    const choice = dialog.showMessageBoxSync(parent, {
      type: 'info',
      title: 'Perbaikan Ringan Tersedia',
      message: `Perbaikan ringan (Hotfix #${entry.revision}) tersedia untuk v${this.appVersion}!`,
      detail:
        `Pembaruan ini hanya mengunduh file yang berubah tanpa mengunduh ulang installer penuh.${summaryText}\n\n` +
        'Seluruh database, buku, anggota, dan sampul perpustakaan Anda tetap aman.',
      buttons: [
        'Pasang & Terapkan Sekarang',
        'Unduh & Pasang Saat Buka Berikutnya',
        'Nanti Saja'
      ],
      defaultId: 0,
      cancelId: 2,
      noLink: true
    });

    if (choice === 2) {
      return { available: true, prompted: true, action: 'later' };
    }

    if (onProgressWindow) {
      onProgressWindow.open(`Mengunduh Perbaikan #${entry.revision}`);
      onProgressWindow.set(`Mengunduh Hotfix #${entry.revision}...`, 'Menghubungi saluran pembaruan...', 10);
    }

    const { stagedDir, zipPath, meta } = await this.downloadAndStage(entry, (received, total) => {
      if (!onProgressWindow) return;
      const recKB = (received / 1024).toFixed(0);
      const totKB = total ? (total / 1024).toFixed(0) : '?';
      const pct = total ? (received / total) * 70 : 40;
      onProgressWindow.set(`Mengunduh Hotfix #${entry.revision}...`, `${recKB} KB dari ${totKB} KB`, pct);
    });

    if (choice === 1) {
      if (onProgressWindow) onProgressWindow.close();
      this.writeState({
        ...state,
        pending: { stagedDir, zipPath, meta, revision: Number(entry.revision) }
      });
      dialog.showMessageBoxSync(parent, {
        type: 'info',
        title: 'Perbaikan Siap Dipasang',
        message: `Hotfix #${entry.revision} berhasil diunduh.`,
        detail: 'Perbaikan akan aktif secara otomatis saat SLiMS Desktop dibuka kembali.',
        buttons: ['OK']
      });
      return { available: true, prompted: true, action: 'staged' };
    }

    try {
      await this.applyHotfixLive(stagedDir, zipPath, meta, (statusMsg) => {
        if (onProgressWindow) onProgressWindow.set('Menerapkan perbaikan...', statusMsg, 90);
      });
      if (onProgressWindow) onProgressWindow.close();

      dialog.showMessageBoxSync(parent, {
        type: 'info',
        title: 'Perbaikan Berhasil Diterapkan',
        message: `Hotfix #${entry.revision} berhasil dipasang!`,
        detail: 'Layanan web lokal telah dimulai ulang dan jendela dimuat ulang dengan perbaikan terbaru.',
        buttons: ['OK']
      });
      return { available: true, prompted: true, action: 'applied' };
    } catch (err) {
      if (onProgressWindow) onProgressWindow.close();
      throw err;
    }
  }
}

module.exports = HotfixService;
