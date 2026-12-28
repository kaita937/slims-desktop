'use strict';

const fs = require('fs');
const https = require('https');
const os = require('os');
const path = require('path');
const { spawn } = require('child_process');
const { app, BrowserWindow, dialog } = require('electron');
const { compareSemver } = require('./migrations');
const {
  rawFs,
  safeRemoveFile,
  safeRemoveDir,
  cleanupStalePortableTempFiles,
  extractZipFast
} = require('./portable-fs');

const GITHUB_OWNER = 'kaita937';
const GITHUB_REPO = 'slims-desktop';

function httpsGetJson(urlStr) {
  return new Promise((resolve, reject) => {
    const req = https.get(urlStr, {
      headers: {
        'User-Agent': `SLiMS-Desktop-Updater/${app.getVersion()}`,
        Accept: 'application/vnd.github+json'
      },
      timeout: 15000
    }, (res) => {
      if ([301, 302, 307, 308].includes(res.statusCode) && res.headers.location) {
        res.resume();
        return resolve(httpsGetJson(res.headers.location));
      }
      if (res.statusCode !== 200) {
        res.resume();
        return reject(new Error(`GitHub API merespons HTTP ${res.statusCode}`));
      }
      const chunks = [];
      res.on('data', (c) => chunks.push(c));
      res.on('end', () => {
        try {
          resolve(JSON.parse(Buffer.concat(chunks).toString('utf8')));
        } catch (err) {
          reject(err);
        }
      });
    });
    req.on('error', reject);
    req.on('timeout', () => {
      req.destroy();
      reject(new Error('Koneksi ke GitHub timeout'));
    });
  });
}

function downloadFileWithProgress(urlStr, destPath, onProgress = () => {}) {
  const partPath = `${destPath}.part`;
  safeRemoveFile(destPath);
  safeRemoveFile(partPath);

  return new Promise((resolve, reject) => {
    let settled = false;
    const fail = (err) => {
      if (settled) return;
      settled = true;
      safeRemoveFile(partPath);
      reject(err);
    };

    const follow = (targetUrl, redirects = 0) => {
      if (redirects > 6) return fail(new Error('Terlalu banyak redirect unduhan'));

      const req = https.get(targetUrl, {
        headers: { 'User-Agent': `SLiMS-Desktop-Updater/${app.getVersion()}` },
        timeout: 30000
      }, (res) => {
        if ([301, 302, 303, 307, 308].includes(res.statusCode) && res.headers.location) {
          res.resume();
          const nextUrl = new URL(res.headers.location, targetUrl).toString();
          return follow(nextUrl, redirects + 1);
        }
        if (res.statusCode !== 200) {
          res.resume();
          return fail(new Error(`Gagal mengunduh paket (HTTP ${res.statusCode})`));
        }

        const totalBytes = parseInt(res.headers['content-length'] || '0', 10) || 0;
        let receivedBytes = 0;
        const fileStream = rawFs.createWriteStream(partPath);

        res.on('data', (chunk) => {
          receivedBytes += chunk.length;
          onProgress(receivedBytes, totalBytes);
        });

        res.on('error', (err) => {
          fileStream.destroy();
          fail(err);
        });

        res.pipe(fileStream);

        fileStream.on('finish', () => {
          fileStream.close((closeErr) => {
            if (closeErr) return fail(closeErr);
            if (totalBytes > 0 && receivedBytes < totalBytes) {
              return fail(new Error(`Unduhan terputus (${receivedBytes} dari ${totalBytes} byte)`));
            }
            try {
              safeRemoveFile(destPath);
              rawFs.renameSync(partPath, destPath);
              settled = true;
              resolve(destPath);
            } catch (renameErr) {
              fail(renameErr);
            }
          });
        });

        fileStream.on('error', (err) => {
          res.destroy();
          fail(err);
        });
      });

      req.on('error', fail);
      req.on('timeout', () => {
        req.destroy();
        fail(new Error('Unduhan terputus karena timeout'));
      });
    };

    follow(urlStr);
  });
}

class UpdaterService {
  constructor(paths, callbacks = {}) {
    this.paths = paths;
    this.getMainWindow = callbacks.getMainWindow || (() => null);
    this.prepareForInstall = callbacks.prepareForInstall || (async () => {});
    this.progressWin = null;
    this.isChecking = false;
    this._installAccepted = false;
  }

  cleanupStaleTemp() {
    return cleanupStalePortableTempFiles(this.paths.tempDir);
  }

  _openProgressWindow(titleText) {
    if (this.progressWin && !this.progressWin.isDestroyed()) {
      return this.progressWin;
    }
    const parent = this.getMainWindow();
    const iconPath = path.join(this.paths.assetsRoot, 'icon.ico');

    this.progressWin = new BrowserWindow({
      width: 440,
      height: 190,
      resizable: false,
      minimizable: false,
      maximizable: false,
      closable: false,
      parent: parent && !parent.isDestroyed() ? parent : undefined,
      title: titleText || 'Memperbarui SLiMS Desktop...',
      backgroundColor: '#0f172a',
      autoHideMenuBar: true,
      icon: fs.existsSync(iconPath) ? iconPath : undefined,
      webPreferences: {
        contextIsolation: true,
        nodeIntegration: false
      }
    });

    const html = `<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8"><style>
      body{margin:0;padding:22px 26px;font-family:'Segoe UI',sans-serif;background:#0f172a;color:#f8fafc;user-select:none;}
      h3{margin:0 0 8px;font-size:15px;}
      #detail{font-size:12px;color:#94a3b8;margin-bottom:14px;}
      .track{width:100%;height:10px;background:#1e293b;border-radius:999px;overflow:hidden;border:1px solid #334155;}
      #bar{width:2%;height:100%;background:linear-gradient(90deg,#0ea5e9,#38bdf8);transition:width 0.15s;}
      #pct{margin-top:8px;font-size:11.5px;color:#cbd5e1;text-align:right;}
    </style></head><body>
      <h3 id="heading">Mengunduh Pembaruan SLiMS Desktop...</h3>
      <div id="detail">Menyiapkan koneksi unduhan...</div>
      <div class="track"><div id="bar"></div></div>
      <div id="pct">0%</div>
      <script>
        window.updateProgress = function(heading, detail, percent) {
          if (heading) document.getElementById('heading').textContent = heading;
          if (detail) document.getElementById('detail').textContent = detail;
          if (typeof percent === 'number') {
            var p = Math.max(0, Math.min(100, percent));
            document.getElementById('bar').style.width = p.toFixed(1) + '%';
            document.getElementById('pct').textContent = p.toFixed(0) + '%';
          }
        };
      </script>
    </body></html>`;

    this.progressWin.setMenuBarVisibility(false);
    this.progressWin.loadURL(`data:text/html;charset=utf-8,${encodeURIComponent(html)}`);
    return this.progressWin;
  }

  _setProgress(heading, detail, percent) {
    if (!this.progressWin || this.progressWin.isDestroyed()) return;
    this.progressWin.webContents.executeJavaScript(
      `window.updateProgress && window.updateProgress(${JSON.stringify(heading)}, ${JSON.stringify(detail)}, ${Number(percent) || 0});`
    ).catch(() => {});
  }

  _closeProgressWindow() {
    if (this.progressWin && !this.progressWin.isDestroyed()) {
      this.progressWin.destroy();
    }
    this.progressWin = null;
  }

  async checkForUpdates({ manual = false } = {}) {
    if (this.isChecking) return;
    this.isChecking = true;
    this._installAccepted = false;

    try {
      if (!this.paths.isPackaged && !process.env.SLIMS_FORCE_PORTABLE_UPDATER_TEST) {
        if (manual) {
          dialog.showMessageBox(this.getMainWindow() || undefined, {
            type: 'info',
            title: 'Mode Pengembangan',
            message: `SLiMS Desktop v${app.getVersion()} sedang berjalan dari source code.`,
            detail: 'Fitur Auto-Update berjalan otomatis pada aplikasi terinstal (.exe) maupun versi Portable (.zip).'
          });
        }
        return;
      }

      if (this.paths.isPortable || process.env.SLIMS_FORCE_PORTABLE_UPDATER_TEST) {
        await this._checkPortableUpdate({ manual });
      } else {
        await this._checkNsisUpdate({ manual });
      }
    } catch (err) {
      this._closeProgressWindow();
      if (this._installAccepted) {
        dialog.showMessageBox(this.getMainWindow() || undefined, {
          type: 'warning',
          title: 'Gagal Memasang Pembaruan',
          message: 'Pembaruan gagal diunduh atau diekstrak.',
          detail: `${err.message || err}\n\nData perpustakaan Anda tetap aman. Silakan coba periksa pembaruan kembali.`
        });
      } else if (manual) {
        dialog.showMessageBox(this.getMainWindow() || undefined, {
          type: 'warning',
          title: 'Tidak Dapat Mengecek Pembaruan',
          message: 'Gagal memeriksa versi terbaru dari GitHub.',
          detail: `${err.message || err}\n\nPastikan komputer terhubung ke WiFi/internet.`
        });
      }
    } finally {
      this.isChecking = false;
    }
  }

  async _checkPortableUpdate({ manual }) {
    const release = await httpsGetJson(`https://api.github.com/repos/${GITHUB_OWNER}/${GITHUB_REPO}/releases/latest`);
    const latestTag = String(release.tag_name || '').trim();
    const latestVer = latestTag.replace(/^v/i, '').split('-')[0];
    const currentVer = app.getVersion();

    if (!latestVer || compareSemver(latestVer, currentVer) <= 0) {
      if (manual) {
        dialog.showMessageBox(this.getMainWindow() || undefined, {
          type: 'info',
          title: 'Aplikasi Sudah Terbaru',
          message: `Anda sudah menggunakan SLiMS Desktop versi terbaru (v${currentVer}).`,
          buttons: ['OK']
        });
      }
      return;
    }

    const zipAsset = (release.assets || []).find((a) => /\.zip$/i.test(a.name) && !/runtime/i.test(a.name));
    if (!zipAsset || !zipAsset.browser_download_url) {
      if (manual) {
        throw new Error(`Rilis v${latestVer} ditemukan tetapi paket Portable (.zip) belum tersedia.`);
      }
      return;
    }

    const choice = dialog.showMessageBoxSync(this.getMainWindow() || undefined, {
      type: 'info',
      title: 'Pembaruan SLiMS Desktop Tersedia',
      message: `Versi baru v${latestVer} tersedia! (Versi saat ini: v${currentVer})`,
      detail: 'Seluruh database, buku, anggota, dan gambar Anda di folder ./data akan tetap aman dan tidak terhapus.\n\nIngin mengunduh dan memasang pembaruan sekarang?',
      buttons: ['Unduh & Pasang Sekarang', 'Nanti Saja'],
      defaultId: 0,
      cancelId: 1
    });

    if (choice !== 0) return;

    this._installAccepted = true;
    await this.applyPortableZipFromUrl(zipAsset.browser_download_url, latestVer);
  }

  async applyPortableZipFromUrl(downloadUrl, targetVer) {
    cleanupStalePortableTempFiles(this.paths.tempDir);

    const runId = Date.now();
    const zipPath = path.join(this.paths.tempDir, `portable-update-${targetVer}-${runId}.zip`);
    const stageDir = path.join(this.paths.tempDir, `portable-staged-${targetVer}-${runId}`);

    this._openProgressWindow(`Memperbarui ke v${targetVer}`);
    this._setProgress(`Mengunduh SLiMS Desktop v${targetVer}...`, 'Menghubungi server GitHub Releases...', 1);

    try {
      await downloadFileWithProgress(downloadUrl, zipPath, (received, total) => {
        const recMB = (received / (1024 * 1024)).toFixed(1);
        const totMB = total ? (total / (1024 * 1024)).toFixed(1) : '?';
        const pct = total ? (received / total) * 85 : 35;
        this._setProgress(
          `Mengunduh SLiMS Desktop v${targetVer}...`,
          `${recMB} MB dari ${totMB} MB`,
          pct
        );
      });

      this._setProgress(
        'Mengekstrak paket aplikasi baru...',
        'Mohon tunggu & jangan tutup aplikasi. Folder ./data tetap aman...',
        90
      );
      await extractZipFast(zipPath, stageDir);

      this._setProgress('Menyelesaikan pembaruan...', 'Menutup layanan database lokal dengan aman...', 98);

      const tempScriptPath = path.join(os.tmpdir(), `slims-apply-portable-update-${runId}.ps1`);
      fs.copyFileSync(this.paths.portableUpdateScriptPath, tempScriptPath);

      await this.prepareForInstall();
      this._closeProgressWindow();

      const targetDir = process.env.PORTABLE_EXECUTABLE_DIR || this.paths.exeDir;
      const exeName = path.basename(process.execPath);

      const child = spawn('powershell.exe', [
        '-NoProfile',
        '-ExecutionPolicy', 'Bypass',
        '-WindowStyle', 'Hidden',
        '-File', tempScriptPath,
        '-AppPid', String(process.pid),
        '-StageDir', stageDir,
        '-TargetDir', targetDir,
        '-ExeName', exeName,
        '-ZipPath', zipPath
      ], {
        detached: true,
        stdio: 'ignore',
        windowsHide: true
      });
      child.unref();

      app.exit(0);
    } catch (err) {
      safeRemoveDir(stageDir);
      safeRemoveFile(zipPath);
      throw err;
    }
  }

  async _checkNsisUpdate({ manual }) {
    const { autoUpdater } = require('electron-updater');
    autoUpdater.autoDownload = false;
    autoUpdater.autoInstallOnAppQuit = false;
    autoUpdater.verifyUpdateCodeSignature = false;

    const result = await autoUpdater.checkForUpdates();
    const updateInfo = result && result.updateInfo;
    const latestVer = updateInfo && updateInfo.version;
    const currentVer = app.getVersion();

    if (!latestVer || compareSemver(latestVer, currentVer) <= 0) {
      if (manual) {
        dialog.showMessageBox(this.getMainWindow() || undefined, {
          type: 'info',
          title: 'Aplikasi Sudah Terbaru',
          message: `Anda sudah menggunakan SLiMS Desktop versi terbaru (v${currentVer}).`,
          buttons: ['OK']
        });
      }
      return;
    }

    const choice = dialog.showMessageBoxSync(this.getMainWindow() || undefined, {
      type: 'info',
      title: 'Pembaruan SLiMS Desktop Tersedia',
      message: `Versi baru v${latestVer} tersedia! (Versi saat ini: v${currentVer})`,
      detail: 'Seluruh database dan koleksi perpustakaan Anda di AppData tetap aman.\n\nIngin mengunduh dan memasang pembaruan sekarang?',
      buttons: ['Unduh & Pasang Sekarang', 'Nanti Saja'],
      defaultId: 0,
      cancelId: 1
    });

    if (choice !== 0) return;

    this._installAccepted = true;
    this._openProgressWindow(`Memperbarui ke v${latestVer}`);

    const onProgress = (prog) => {
      const recMB = ((prog.transferred || 0) / (1024 * 1024)).toFixed(1);
      const totMB = ((prog.total || 0) / (1024 * 1024)).toFixed(1);
      this._setProgress(
        `Mengunduh SLiMS Desktop v${latestVer}...`,
        `${recMB} MB dari ${totMB} MB`,
        prog.percent || 0
      );
    };

    autoUpdater.on('download-progress', onProgress);
    try {
      await autoUpdater.downloadUpdate();
      this._setProgress('Memasang pembaruan...', 'Menutup layanan lokal dan menjalankan installer...', 100);
      await this.prepareForInstall();
      this._closeProgressWindow();
      autoUpdater.quitAndInstall(false, true);
    } finally {
      autoUpdater.removeListener('download-progress', onProgress);
    }
  }
}

module.exports = UpdaterService;
