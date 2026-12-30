'use strict';

const fs = require('fs');
const os = require('os');
const path = require('path');
const { spawn } = require('child_process');
const { app, BrowserWindow, dialog } = require('electron');
const { compareSemver } = require('./migrations');
const { fetchJson, downloadFile } = require('./net-util');
const {
  rawFs,
  safeRemoveFile,
  safeRemoveDir,
  cleanupStalePortableTempFiles,
  extractZipFast
} = require('./portable-fs');

const GITHUB_OWNER = 'kaita937';
const GITHUB_REPO = 'slims-desktop';

class UpdaterService {
  constructor(paths, callbacks = {}) {
    this.paths = paths;
    this.getMainWindow = callbacks.getMainWindow || (() => null);
    this.prepareForInstall = callbacks.prepareForInstall || (async () => {});
    this.hotfixService = callbacks.hotfixService || null;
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

  _setIndeterminate(heading, detail) {
    if (!this.progressWin || this.progressWin.isDestroyed()) return;
    this.progressWin.webContents.executeJavaScript(
      `window.updateProgress && window.updateProgress(${JSON.stringify(heading)}, ${JSON.stringify(detail)}, 35);`
    ).catch(() => {});
  }

  _spawnNsisOverlay({ installDir, targetVer }) {
    try {
      const scriptSrc = this.paths && this.paths.portableUpdateScriptPath;
      if (!scriptSrc || !fs.existsSync(scriptSrc)) return;
      const runId = Date.now();
      const tempScriptPath = path.join(os.tmpdir(), `slims-nsis-watch-${runId}.ps1`);
      fs.copyFileSync(scriptSrc, tempScriptPath);
      const exeName = path.basename(process.execPath || 'SLiMS Desktop.exe');
      const child = spawn('powershell.exe', [
        '-NoProfile',
        '-ExecutionPolicy', 'Bypass',
        '-WindowStyle', 'Hidden',
        '-File', tempScriptPath,
        '-Mode', 'nsis-watch',
        '-AppPid', String(process.pid),
        '-TargetDir', installDir,
        '-ExeName', exeName,
        '-TargetVersion', String(targetVer || '')
      ], {
        detached: true,
        stdio: 'ignore',
        windowsHide: true
      });
      child.unref();
    } catch {
      // Never block silent NSIS install if overlay window fails to spawn
    }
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
      const allowDevTest = Boolean(
        process.env.SLIMS_FORCE_PORTABLE_UPDATER_TEST ||
        process.env.SLIMS_FORCE_HOTFIX_TEST
      );

      if (!this.paths.isPackaged && !allowDevTest) {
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

      if (manual) {
        this._openProgressWindow('Memeriksa Pembaruan...');
        this._setIndeterminate('Memeriksa pembaruan terbaru...', 'Menghubungi GitHub Releases & saluran perbaikan...');
      }

      let fullHandled = false;
      try {
        if (this.paths.isPortable || process.env.SLIMS_FORCE_PORTABLE_UPDATER_TEST) {
          fullHandled = await this._checkPortableUpdate({ manual });
        } else if (this.paths.isPackaged) {
          fullHandled = await this._checkNsisUpdate({ manual });
        }
      } finally {
        if (manual && !this._installAccepted) {
          this._closeProgressWindow();
        }
      }

      if (fullHandled) return;

      let hotfixAppliedRev = 0;
      if (this.hotfixService) {
        const hotfixResult = await this.hotfixService.checkAndPrompt({
          manual,
          onProgressWindow: {
            open: (title) => this._openProgressWindow(title),
            set: (heading, detail, pct) => this._setProgress(heading, detail, pct),
            close: () => this._closeProgressWindow()
          }
        });
        hotfixAppliedRev = hotfixResult.appliedRevision || 0;
        if (hotfixResult.available && hotfixResult.prompted) {
          return;
        }
      }

      if (manual) {
        const hotfixLabel = hotfixAppliedRev > 0 ? ` (Hotfix #${hotfixAppliedRev})` : '';
        dialog.showMessageBox(this.getMainWindow() || undefined, {
          type: 'info',
          title: 'Aplikasi Sudah Terbaru',
          message: `Anda sudah menggunakan SLiMS Desktop versi terbaru (v${app.getVersion()}${hotfixLabel}).`,
          buttons: ['OK']
        });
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
          message: 'Gagal memeriksa pembaruan dari GitHub.',
          detail: `${err.message || err}\n\nPastikan komputer terhubung ke WiFi/internet.`
        });
      }
    } finally {
      this.isChecking = false;
    }
  }

  async _checkPortableUpdate({ manual }) {
    const release = await fetchJson(`https://api.github.com/repos/${GITHUB_OWNER}/${GITHUB_REPO}/releases/latest`, {
      userAgent: `SLiMS-Desktop-Updater/${app.getVersion()}`
    });
    const latestTag = String(release.tag_name || '').trim();
    const latestVer = latestTag.replace(/^v/i, '').split('-')[0];
    const currentVer = app.getVersion();

    if (!latestVer || compareSemver(latestVer, currentVer) <= 0) {
      return false;
    }

    const zipAsset = (release.assets || []).find((a) => /\.zip$/i.test(a.name) && !/runtime/i.test(a.name));
    if (!zipAsset || !zipAsset.browser_download_url) {
      if (manual) {
        throw new Error(`Rilis v${latestVer} ditemukan tetapi paket Portable (.zip) belum tersedia.`);
      }
      return false;
    }

    this._closeProgressWindow();
    const choice = dialog.showMessageBoxSync(this.getMainWindow() || undefined, {
      type: 'info',
      title: 'Pembaruan SLiMS Desktop Tersedia',
      message: `Versi baru v${latestVer} tersedia! (Versi saat ini: v${currentVer})`,
      detail: 'Seluruh database, buku, anggota, dan gambar Anda di folder ./data akan tetap aman dan tidak terhapus.\n\nIngin mengunduh dan memasang pembaruan sekarang?',
      buttons: ['Unduh & Pasang Sekarang', 'Nanti Saja'],
      defaultId: 0,
      cancelId: 1
    });

    if (choice !== 0) return true;

    this._installAccepted = true;
    await this.applyPortableZipFromUrl(zipAsset.browser_download_url, latestVer);
    return true;
  }

  async applyPortableZipFromUrl(downloadUrl, targetVer) {
    cleanupStalePortableTempFiles(this.paths.tempDir);

    const runId = Date.now();
    const zipPath = path.join(this.paths.tempDir, `portable-update-${targetVer}-${runId}.zip`);
    const stageDir = path.join(this.paths.tempDir, `portable-staged-${targetVer}-${runId}`);

    this._openProgressWindow(`Memperbarui ke v${targetVer}`);
    this._setProgress(`Mengunduh SLiMS Desktop v${targetVer}...`, 'Menghubungi server GitHub Releases...', 1);

    try {
      await downloadFile(downloadUrl, zipPath, {
        userAgent: `SLiMS-Desktop-Updater/${app.getVersion()}`,
        onProgress: (received, total) => {
          const recMB = (received / (1024 * 1024)).toFixed(1);
          const totMB = total ? (total / (1024 * 1024)).toFixed(1) : '?';
          const pct = total ? (received / total) * 85 : 35;
          this._setProgress(
            `Mengunduh SLiMS Desktop v${targetVer}...`,
            `${recMB} MB dari ${totMB} MB`,
            pct
          );
        }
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
        '-Mode', 'portable',
        '-AppPid', String(process.pid),
        '-StageDir', stageDir,
        '-TargetDir', targetDir,
        '-ExeName', exeName,
        '-ZipPath', zipPath,
        '-TargetVersion', String(targetVer || '')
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

  resolveNsisInstallDirectory() {
    if (this.paths && this.paths.exeDir) {
      return this.paths.exeDir;
    }
    return process.execPath ? path.dirname(process.execPath) : '';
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
      return false;
    }

    this._closeProgressWindow();
    const choice = dialog.showMessageBoxSync(this.getMainWindow() || undefined, {
      type: 'info',
      title: 'Pembaruan SLiMS Desktop Tersedia',
      message: `Versi baru v${latestVer} tersedia! (Versi saat ini: v${currentVer})`,
      detail: 'Pembaruan akan dipasang otomatis ke folder aplikasi saat ini agar shortcut serta seluruh database dan koleksi di AppData tetap aman.\n\nIngin mengunduh dan memasang pembaruan sekarang?',
      buttons: ['Unduh & Pasang Sekarang', 'Nanti Saja'],
      defaultId: 0,
      cancelId: 1
    });

    if (choice !== 0) return true;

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
      const installDir = this.resolveNsisInstallDirectory();
      if (installDir) {
        autoUpdater.installDirectory = installDir;
      }
      // Keep a visible TopMost loading overlay on screen throughout the silent NSIS overwrite
      // so users know the update is still running and do not click the desktop shortcut mid-install.
      this._spawnNsisOverlay({ installDir, targetVer: latestVer });
      this._closeProgressWindow();
      // Run silently in-place so NSIS keeps the active install scope, folder, and existing shortcuts.
      autoUpdater.quitAndInstall(true, true);
    } finally {
      autoUpdater.removeListener('download-progress', onProgress);
    }
    return true;
  }
}

module.exports = UpdaterService;
