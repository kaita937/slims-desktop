'use strict';

const fs = require('fs');
const path = require('path');
const { app, BrowserWindow, Menu, dialog, ipcMain, shell } = require('electron');

const { resolveAppPaths, initializeDataDirectories } = require('./services/paths');
const { findFreePort } = require('./services/ports');
const DatabaseService = require('./services/database');
const WebServerService = require('./services/webserver');
const WindowManager = require('./services/windows');
const { createFullBackup, restoreBackup } = require('./services/backup');

const isSmokeExit = process.argv.includes('--auto-smoke-exit');

let paths = null;
let dbService = null;
let webService = null;
let windowManager = null;
let isShuttingDown = false;
let isRestarting = false;

const gotLock = app.requestSingleInstanceLock();
if (!gotLock) {
  app.quit();
  process.exit(0);
}

app.on('second-instance', () => {
  if (windowManager) {
    windowManager.focusAdminWindow();
  }
});

function setupIpcHandlers() {
  ipcMain.on('dialog:alert', (event, message) => {
    const win = BrowserWindow.fromWebContents(event.sender);
    dialog.showMessageBoxSync(win || undefined, {
      type: 'info',
      title: 'SLiMS Desktop',
      message: String(message || ''),
      buttons: ['OK']
    });
    if (win && !win.isDestroyed()) win.webContents.focus();
    event.returnValue = undefined;
  });

  ipcMain.on('dialog:confirm', (event, message) => {
    const win = BrowserWindow.fromWebContents(event.sender);
    const idx = dialog.showMessageBoxSync(win || undefined, {
      type: 'question',
      title: 'Konfirmasi — SLiMS Desktop',
      message: String(message || ''),
      buttons: ['OK', 'Batal'],
      defaultId: 0,
      cancelId: 1
    });
    if (win && !win.isDestroyed()) win.webContents.focus();
    event.returnValue = idx === 0;
  });

  ipcMain.on('window:print', (event) => {
    const win = BrowserWindow.fromWebContents(event.sender);
    if (win && !win.isDestroyed()) {
      win.webContents.print({ silent: false, printBackground: true });
    }
  });
}

function buildAppMenu() {
  const template = [
    {
      label: 'Mode & Jendela',
      submenu: [
        {
          label: 'Dashboard Pustakawan (Admin)',
          accelerator: 'CmdOrCtrl+1',
          click: () => windowManager.focusAdminWindow()
        },
        {
          label: 'Buka Jendela OPAC (Katalog)',
          accelerator: 'CmdOrCtrl+2',
          click: () => windowManager.openOpacWindow()
        },
        {
          label: 'Buka Jendela Buku Tamu (Visitor Counter)',
          accelerator: 'CmdOrCtrl+3',
          click: () => windowManager.openVisitorWindow()
        },
        { type: 'separator' },
        {
          label: 'Keluar',
          accelerator: 'Alt+F4',
          click: () => app.quit()
        }
      ]
    },
    {
      label: 'Data & Pemeliharaan',
      submenu: [
        {
          label: 'Backup Data Perpustakaan (.zip)...',
          accelerator: 'CmdOrCtrl+Shift+B',
          click: async () => {
            const parent = BrowserWindow.getFocusedWindow() || windowManager.mainWin;
            try {
              await createFullBackup(parent, paths, dbService);
            } catch (err) {
              dialog.showErrorBox('Gagal Membuat Backup', err.message || String(err));
            }
          }
        },
        {
          label: 'Restore Data Perpustakaan (.zip / .sql)...',
          click: async () => {
            const parent = BrowserWindow.getFocusedWindow() || windowManager.mainWin;
            try {
              await restoreBackup(parent, paths, dbService, () => windowManager.reloadAllWindows());
            } catch (err) {
              dialog.showErrorBox('Gagal Restore Data', err.message || String(err));
            }
          }
        },
        { type: 'separator' },
        {
          label: 'Muat Data Contoh (Sample Data)...',
          click: async () => {
            const parent = BrowserWindow.getFocusedWindow() || windowManager.mainWin;
            const confirm = dialog.showMessageBoxSync(parent, {
              type: 'question',
              title: 'Muat Data Contoh SLiMS',
              message: 'Masukkan data contoh buku & anggota ke database?',
              detail: 'Gunakan fitur ini hanya untuk mencoba SLiMS pada database baru.',
              buttons: ['Ya, Muat Data Contoh', 'Batal'],
              defaultId: 1,
              cancelId: 1
            });
            if (confirm !== 0) return;
            try {
              await dbService.importSampleData();
              windowManager.reloadAllWindows();
              dialog.showMessageBoxSync(parent, {
                type: 'info',
                title: 'Berhasil',
                message: 'Data contoh berhasil dimasukkan ke database.',
                buttons: ['OK']
              });
            } catch (err) {
              dialog.showErrorBox('Gagal Memuat Data Contoh', err.message || String(err));
            }
          }
        },
        {
          label: 'Buka Folder Penyimpanan Data',
          click: () => shell.openPath(paths.dataRoot)
        },
        {
          label: 'Buka Folder Log',
          click: () => shell.openPath(paths.logsDir)
        },
        { type: 'separator' },
        {
          label: 'Mulai Ulang Layanan Lokal',
          click: () => restartServices()
        }
      ]
    },
    {
      label: 'Tampilan & Cetak',
      submenu: [
        {
          label: 'Cetak Halaman...',
          accelerator: 'CmdOrCtrl+P',
          click: () => {
            const win = BrowserWindow.getFocusedWindow() || windowManager.mainWin;
            if (win && !win.isDestroyed()) {
              win.webContents.print({ silent: false, printBackground: true });
            }
          }
        },
        {
          label: 'Simpan Halaman sebagai PDF...',
          click: () => {
            const win = BrowserWindow.getFocusedWindow() || windowManager.mainWin;
            windowManager.exportWindowToPdf(win).catch((err) => {
              dialog.showErrorBox('Gagal Ekspor PDF', err.message || String(err));
            });
          }
        },
        { type: 'separator' },
        { role: 'reload', label: 'Muat Ulang', accelerator: 'CmdOrCtrl+R' },
        { role: 'zoomIn', label: 'Perbesar', accelerator: 'CmdOrCtrl+=' },
        { role: 'zoomOut', label: 'Perkecil', accelerator: 'CmdOrCtrl+-' },
        { role: 'resetZoom', label: 'Ukuran Normal', accelerator: 'CmdOrCtrl+0' },
        { role: 'togglefullscreen', label: 'Layar Penuh', accelerator: 'F11' },
        { type: 'separator' },
        { role: 'toggleDevTools', label: 'Developer Tools', accelerator: 'CmdOrCtrl+Shift+I' }
      ]
    }
  ];

  Menu.setApplicationMenu(Menu.buildFromTemplate(template));
}

async function startServices(onStatus) {
  const dbPort = await findFreePort(33079);
  const httpPort = await findFreePort(18980);

  dbService = new DatabaseService(paths, { port: dbPort });
  webService = new WebServerService(paths, { httpPort, dbPort });

  await dbService.start(onStatus);
  await webService.start(onStatus);

  windowManager.setBaseUrl(webService.baseUrl);
}

async function stopServices() {
  if (webService) {
    await webService.stop();
    webService = null;
  }
  if (dbService) {
    await dbService.stop();
    dbService = null;
  }
}

async function restartServices() {
  if (isRestarting) return;
  isRestarting = true;
  try {
    await stopServices();
    await startServices(() => {});
    windowManager.reloadAllWindows();
    if (windowManager.mainWin && !windowManager.mainWin.isDestroyed()) {
      dialog.showMessageBox(windowManager.mainWin, {
        type: 'info',
        title: 'Layanan Dimulai Ulang',
        message: 'Layanan database dan web lokal berhasil dijalankan ulang.',
        buttons: ['OK']
      }).catch(() => {});
    }
  } catch (err) {
    dialog.showErrorBox('Gagal Memulai Ulang Layanan', err.message || String(err));
  } finally {
    isRestarting = false;
  }
}

async function writeStartupLog(err) {
  try {
    if (paths && paths.logsDir) {
      fs.appendFileSync(
        path.join(paths.logsDir, 'desktop-startup.log'),
        `[${new Date().toISOString()}] ${err.stack || err.message || err}\n`,
        'utf8'
      );
    }
  } catch {
    // Ignore log failure
  }
}

app.whenReady().then(async () => {
  paths = resolveAppPaths({
    isPackaged: app.isPackaged,
    appDir: app.getAppPath()
  });
  initializeDataDirectories(paths);

  windowManager = new WindowManager(paths);
  setupIpcHandlers();
  buildAppMenu();

  windowManager.createSplashWindow();

  try {
    windowManager.updateSplashStatus('Menyiapkan direktori data perpustakaan...');
    await startServices((status) => windowManager.updateSplashStatus(status));

    windowManager.updateSplashStatus('Membuka antarmuka pustakawan...');
    windowManager.createMainWindow({
      showFirstBootHint: !isSmokeExit && dbService.isFirstBoot,
      onDidLoad: () => {
        if (isSmokeExit) {
          console.log(`SMOKE_OK baseUrl=${webService.baseUrl} dataRoot=${paths.dataRoot}`);
          setTimeout(() => app.quit(), 400);
        }
      }
    });
  } catch (err) {
    await writeStartupLog(err);
    windowManager.closeSplash();
    if (!isSmokeExit) {
      dialog.showErrorBox(
        'SLiMS Desktop Gagal Memulai',
        `Terjadi kendala saat menjalankan layanan lokal:\n\n${err.message || err}\n\nLog: ${paths.logsDir}`
      );
    } else {
      console.error('SMOKE_FAILED:', err);
    }
    await stopServices();
    app.exit(1);
  }
});

app.on('window-all-closed', () => {
  app.quit();
});

app.on('before-quit', async (event) => {
  if (isShuttingDown) return;
  event.preventDefault();
  isShuttingDown = true;
  if (windowManager) {
    windowManager.closeSecondaryWindows();
  }
  try {
    await stopServices();
  } catch {
    // Ignore shutdown errors
  }
  app.quit();
});
