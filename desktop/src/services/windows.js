'use strict';

const fs = require('fs');
const path = require('path');
const { BrowserWindow, Menu, session, shell, dialog } = require('electron');

const OPAC_PARTITION = 'persist:slims-opac';
const VISITOR_PARTITION = 'persist:slims-visitor';

class WindowManager {
  constructor(paths) {
    this.paths = paths;
    this.baseUrl = '';
    this.splashWin = null;
    this.mainWin = null;
    this.opacWin = null;
    this.visitorWin = null;
    this.configuredPartitions = new Set();
  }

  get iconPath() {
    const ico = path.join(this.paths.assetsRoot, 'icon.ico');
    return fs.existsSync(ico) ? ico : undefined;
  }

  get preloadPath() {
    return path.join(this.paths.appDir, 'src', 'preload.js');
  }

  setBaseUrl(baseUrl) {
    this.baseUrl = baseUrl;
    this._configureSession(session.defaultSession);
    this._configureSession(session.fromPartition(OPAC_PARTITION));
    this._configureSession(session.fromPartition(VISITOR_PARTITION));
  }

  _configureSession(ses) {
    const key = ses.storagePath || 'default';
    if (this.configuredPartitions.has(key)) return;
    this.configuredPartitions.add(key);

    // Allow webcam/microphone automatically for local SLiMS loopback origin
    ses.setPermissionRequestHandler((webContents, permission, callback, details) => {
      const url = details.requestingUrl || webContents.getURL() || '';
      if (this.baseUrl && url.startsWith(this.baseUrl) && (permission === 'media' || permission === 'clipboard-read')) {
        return callback(true);
      }
      callback(false);
    });

    ses.on('will-download', (event, item) => {
      item.once('done', (e, state) => {
        if (state === 'completed') {
          const savedPath = item.getSavePath();
          const win = this.mainWin && !this.mainWin.isDestroyed() ? this.mainWin : null;
          if (win && savedPath) {
            win.webContents.executeJavaScript(
              `if (window.toastr) { window.toastr.success(${JSON.stringify('Unduhan selesai: ' + path.basename(savedPath))}); }`
            ).catch(() => {});
          }
        }
      });
    });
  }

  createSplashWindow() {
    this.splashWin = new BrowserWindow({
      width: 460,
      height: 290,
      frame: false,
      resizable: false,
      center: true,
      alwaysOnTop: true,
      transparent: false,
      backgroundColor: '#0f172a',
      icon: this.iconPath,
      webPreferences: {
        contextIsolation: true,
        nodeIntegration: false
      }
    });

    this.splashWin.loadFile(path.join(this.paths.appDir, 'src', 'splash.html'));
    return this.splashWin;
  }

  updateSplashStatus(message) {
    if (!this.splashWin || this.splashWin.isDestroyed()) return;
    const escaped = JSON.stringify(message);
    this.splashWin.webContents.executeJavaScript(
      `window.setStatus && window.setStatus(${escaped});`
    ).catch(() => {});
  }

  closeSplash() {
    if (this.splashWin && !this.splashWin.isDestroyed()) {
      this.splashWin.close();
    }
    this.splashWin = null;
  }

  _attachWindowHandlers(win, partition = undefined) {
    win.webContents.setWindowOpenHandler(({ url }) => {
      if (this.baseUrl && url.startsWith(this.baseUrl)) {
        this._openChildPrintWindow(url, win, partition);
        return { action: 'deny' };
      }
      if (/^https?:\/\//i.test(url)) {
        shell.openExternal(url).catch(() => {});
      }
      return { action: 'deny' };
    });

    win.webContents.on('will-navigate', (event, url) => {
      if (this.baseUrl && !url.startsWith(this.baseUrl) && !url.startsWith('about:blank') && /^https?:\/\//i.test(url)) {
        event.preventDefault();
        shell.openExternal(url).catch(() => {});
      }
    });
  }

  _openChildPrintWindow(url, parentWin, partition = undefined) {
    const child = new BrowserWindow({
      width: 980,
      height: 740,
      parent: parentWin && !parentWin.isDestroyed() ? parentWin : undefined,
      title: 'SLiMS Desktop — Pratinjau & Cetak',
      icon: this.iconPath,
      autoHideMenuBar: false,
      webPreferences: {
        preload: this.preloadPath,
        contextIsolation: true,
        nodeIntegration: false,
        partition
      }
    });

    const childMenu = Menu.buildFromTemplate([
      {
        label: 'Cetak Dokumen',
        submenu: [
          {
            label: 'Cetak Sekarang...',
            accelerator: 'CmdOrCtrl+P',
            click: () => child.webContents.print({ silent: false, printBackground: true })
          },
          {
            label: 'Simpan sebagai PDF...',
            click: () => this.exportWindowToPdf(child)
          },
          { type: 'separator' },
          {
            label: 'Tutup Jendela',
            accelerator: 'Esc',
            click: () => child.close()
          }
        ]
      }
    ]);
    child.setMenu(childMenu);
    this._attachWindowHandlers(child, partition);
    child.loadURL(url);
    return child;
  }

  async exportWindowToPdf(targetWin) {
    const win = targetWin || BrowserWindow.getFocusedWindow() || this.mainWin;
    if (!win || win.isDestroyed()) return;

    const result = await dialog.showSaveDialog(win, {
      title: 'Simpan Halaman sebagai PDF',
      defaultPath: path.join(this.paths.filesDir, 'reports', `SLiMS-Dokumen-${Date.now()}.pdf`),
      filters: [{ name: 'Dokumen PDF (*.pdf)', extensions: ['pdf'] }]
    });

    if (result.canceled || !result.filePath) return;
    const pdfBuffer = await win.webContents.printToPDF({
      printBackground: true,
      pageSize: 'A4'
    });
    fs.writeFileSync(result.filePath, pdfBuffer);
    shell.showItemInFolder(result.filePath);
  }

  createMainWindow({ showFirstBootHint = false, onDidLoad = null } = {}) {
    this.mainWin = new BrowserWindow({
      width: 1280,
      height: 820,
      minWidth: 1024,
      minHeight: 680,
      show: false,
      title: 'SLiMS Desktop — Admin & Pustakawan',
      icon: this.iconPath,
      webPreferences: {
        preload: this.preloadPath,
        contextIsolation: true,
        nodeIntegration: false
      }
    });

    this._attachWindowHandlers(this.mainWin);

    this.mainWin.webContents.once('did-finish-load', () => {
      this.closeSplash();
      if (!this.mainWin || this.mainWin.isDestroyed()) return;
      this.mainWin.show();
      this.mainWin.focus();

      if (showFirstBootHint && !fs.existsSync(this.paths.credentialHintDismissedMarker)) {
        dialog.showMessageBox(this.mainWin, {
          type: 'info',
          title: 'Selamat Datang di SLiMS Desktop',
          message: 'Database perpustakaan berhasil dibuat secara otomatis!',
          detail: 'Login awal pustakawan:\n\n  Username : admin\n  Password : admin\n\nDemi keamanan, segera ubah password di menu System → System Users setelah login.\n\nPintasan cepat:\n• Ctrl+2 : Buka Jendela OPAC (Katalog)\n• Ctrl+3 : Buka Jendela Buku Tamu (Visitor Counter)',
          buttons: ['Mengerti']
        }).then(() => {
          try {
            fs.writeFileSync(this.paths.credentialHintDismissedMarker, new Date().toISOString(), 'utf8');
          } catch {
            // Ignore write error
          }
        }).catch(() => {});
      }

      if (typeof onDidLoad === 'function') onDidLoad(this.mainWin);
    });

    this.mainWin.on('closed', () => {
      this.mainWin = null;
    });

    this.mainWin.loadURL(`${this.baseUrl}/index.php?p=login`);
    return this.mainWin;
  }

  focusAdminWindow() {
    if (this.mainWin && !this.mainWin.isDestroyed()) {
      if (this.mainWin.isMinimized()) this.mainWin.restore();
      this.mainWin.show();
      this.mainWin.focus();
    } else if (this.baseUrl) {
      this.createMainWindow();
    }
  }

  openOpacWindow() {
    if (this.opacWin && !this.opacWin.isDestroyed()) {
      if (this.opacWin.isMinimized()) this.opacWin.restore();
      this.opacWin.show();
      this.opacWin.focus();
      return this.opacWin;
    }

    this.opacWin = new BrowserWindow({
      width: 1200,
      height: 780,
      minWidth: 960,
      minHeight: 620,
      title: 'SLiMS Desktop — Katalog OPAC',
      icon: this.iconPath,
      webPreferences: {
        preload: this.preloadPath,
        contextIsolation: true,
        nodeIntegration: false,
        partition: OPAC_PARTITION
      }
    });

    this._attachWindowHandlers(this.opacWin, OPAC_PARTITION);
    this.opacWin.on('closed', () => { this.opacWin = null; });
    this.opacWin.loadURL(`${this.baseUrl}/index.php`);
    return this.opacWin;
  }

  openVisitorWindow() {
    if (this.visitorWin && !this.visitorWin.isDestroyed()) {
      if (this.visitorWin.isMinimized()) this.visitorWin.restore();
      this.visitorWin.show();
      this.visitorWin.focus();
      return this.visitorWin;
    }

    this.visitorWin = new BrowserWindow({
      width: 1080,
      height: 740,
      minWidth: 800,
      minHeight: 600,
      title: 'SLiMS Desktop — Buku Tamu (Visitor Counter)',
      icon: this.iconPath,
      webPreferences: {
        preload: this.preloadPath,
        contextIsolation: true,
        nodeIntegration: false,
        partition: VISITOR_PARTITION
      }
    });

    this._attachWindowHandlers(this.visitorWin, VISITOR_PARTITION);
    this.visitorWin.on('closed', () => { this.visitorWin = null; });
    this.visitorWin.loadURL(`${this.baseUrl}/index.php?p=visitor`);
    return this.visitorWin;
  }

  reloadAllWindows() {
    for (const win of [this.mainWin, this.opacWin, this.visitorWin]) {
      if (win && !win.isDestroyed()) {
        win.webContents.reload();
      }
    }
  }

  closeSecondaryWindows() {
    for (const win of [this.opacWin, this.visitorWin]) {
      if (win && !win.isDestroyed()) {
        win.close();
      }
    }
    this.opacWin = null;
    this.visitorWin = null;
  }
}

module.exports = WindowManager;
