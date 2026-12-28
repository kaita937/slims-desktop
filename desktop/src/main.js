'use strict';

const fs = require('fs');
const path = require('path');
const { app, BrowserWindow, Menu, dialog, ipcMain, shell } = require('electron');

const { resolveAppPaths, initializeDataDirectories } = require('./services/paths');
const { findFreePort } = require('./services/ports');
const SettingsService = require('./services/settings');
const DatabaseService = require('./services/database');
const WebServerService = require('./services/webserver');
const WindowManager = require('./services/windows');
const { LanInfoService } = require('./services/lan-info');
const UpdaterService = require('./services/updater');
const HotfixService = require('./services/hotfix');
const UninstallerService = require('./services/uninstaller');
const { createFullBackup, restoreBackup } = require('./services/backup');

const isSmokeExit = process.argv.includes('--auto-smoke-exit');

let paths = null;
let settingsService = null;
let dbService = null;
let webService = null;
let windowManager = null;
let lanInfoService = null;
let hotfixService = null;
let updaterService = null;
let uninstallerService = null;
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
  const settings = settingsService.get();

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
          label: 'Izinkan Akses via WiFi / LAN (OPAC, Admin & Buku Tamu)',
          type: 'checkbox',
          checked: Boolean(settings.lanAccessEnabled),
          click: async (menuItem) => {
            await applyLanModeChange({ lanAccessEnabled: menuItem.checked }, true);
          }
        },
        {
          label: 'Izinkan Buka /admin dari Perangkat Lain di WiFi',
          type: 'checkbox',
          checked: Boolean(settings.lanAllowAdmin),
          click: async (menuItem) => {
            await applyLanModeChange({ lanAllowAdmin: menuItem.checked }, false);
          }
        },
        {
          label: 'Lihat Alamat WiFi & QR Code...',
          accelerator: 'CmdOrCtrl+Shift+W',
          click: () => {
            const parent = BrowserWindow.getFocusedWindow() || windowManager.mainWin;
            lanInfoService.openModal(parent);
          }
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
          label: 'Cek Pembaruan Aplikasi...',
          click: () => updaterService.checkForUpdates({ manual: true })
        },
        {
          label: 'Cek Pembaruan Otomatis Saat Mulai',
          type: 'checkbox',
          checked: Boolean(settings.autoCheckUpdates),
          click: (menuItem) => {
            settingsService.update({ autoCheckUpdates: menuItem.checked });
            buildAppMenu();
          }
        },
        { type: 'separator' },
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
              message: 'Masukkan data contoh lengkap (buku, anggota OPAC, sirkulasi, & PDF) ke database?',
              detail: 'Akan memuat 21 judul buku, 30 eksemplar, 6 anggota OPAC (M0001-M0006, kata sandi: 123456), peminjaman/denda/reservasi, statistik pengunjung, sampul, dan 2 PDF contoh.\n\nIndeks pencarian katalog akan dibuat otomatis setelah impor.',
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
                message: 'Data contoh lengkap berhasil dimasukkan dan diindeks!',
                detail: '21 judul buku, 30 eksemplar, 2 PDF, data sirkulasi/kunjungan, dan 6 akun anggota OPAC sudah siap diuji.\n\nLogin Member Area OPAC:\n• ID Anggota: M0001 s.d. M0006 (contoh: M0001)\n• Kata Sandi: 123456',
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
        },
        { type: 'separator' },
        {
          label: 'Uninstall / Hapus Aplikasi SLiMS Desktop...',
          click: () => uninstallerService.promptAndUninstall()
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

async function resolveHttpPortForSettings(settings) {
  if (settings.lanAccessEnabled) {
    return findFreePort(settings.lanHttpPort || 8089, '0.0.0.0');
  }
  return findFreePort(18980, '127.0.0.1');
}

async function startWebServerOnly(onStatus = () => {}) {
  const settings = settingsService.get();
  const httpPort = await resolveHttpPortForSettings(settings);

  webService = new WebServerService(paths, {
    httpPort,
    dbPort: dbService.port,
    lanAccessEnabled: settings.lanAccessEnabled,
    lanAllowAdmin: settings.lanAllowAdmin
  });

  await webService.start(onStatus);
  windowManager.setBaseUrl(webService.baseUrl);
}

async function startServices(onStatus) {
  const dbPort = await findFreePort(33079, '127.0.0.1');
  dbService = new DatabaseService(paths, {
    port: dbPort,
    appVersion: app.getVersion()
  });
  await dbService.start(onStatus);
  if (hotfixService) {
    try {
      await hotfixService.applyPendingIfAny(dbService, onStatus);
    } catch (err) {
      await writeStartupLog(err);
    }
  }
  await startWebServerOnly(onStatus);
}

async function applyLanModeChange(partialSettings, openQrOnEnable = false) {
  if (isRestarting) return;
  isRestarting = true;

  const prevUrl = webService ? webService.baseUrl : '';
  settingsService.update(partialSettings);
  buildAppMenu();

  try {
    if (webService) {
      await webService.stop();
      webService = null;
    }
    await startWebServerOnly(() => {});

    // Navigate open windows if port changed (e.g., 18980 <-> 8089)
    if (prevUrl && webService.baseUrl !== prevUrl) {
      for (const win of [windowManager.mainWin, windowManager.opacWin, windowManager.visitorWin]) {
        if (win && !win.isDestroyed()) {
          const currentUrl = win.webContents.getURL() || '';
          const nextUrl = currentUrl.startsWith(prevUrl)
            ? webService.baseUrl + currentUrl.slice(prevUrl.length)
            : `${webService.baseUrl}/index.php?p=login`;
          win.loadURL(nextUrl);
        }
      }
    }

    lanInfoService.refreshIfOpen();

    if (openQrOnEnable && settingsService.get('lanAccessEnabled')) {
      const parent = BrowserWindow.getFocusedWindow() || windowManager.mainWin;
      await lanInfoService.openModal(parent);
    }
  } catch (err) {
    dialog.showErrorBox('Gagal Mengubah Mode WiFi / LAN', err.message || String(err));
  } finally {
    isRestarting = false;
  }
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
    lanInfoService.refreshIfOpen();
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
    appDir: app.getAppPath(),
    appVersion: app.getVersion()
  });
  initializeDataDirectories(paths);

  settingsService = new SettingsService(paths);
  windowManager = new WindowManager(paths);

  lanInfoService = new LanInfoService(paths, settingsService, {
    getHttpPort: () => (webService ? webService.httpPort : (settingsService.get('lanHttpPort') || 8089)),
    onToggleLan: async (enabled) => applyLanModeChange({ lanAccessEnabled: enabled }, false),
    onToggleLanAdmin: async (allowAdmin) => applyLanModeChange({ lanAllowAdmin: allowAdmin }, false)
  });
  lanInfoService.registerIpc();

  let hotfixPrevUrl = '';
  hotfixService = new HotfixService(paths, {
    appVersion: app.getVersion(),
    getMainWindow: () => BrowserWindow.getFocusedWindow() || windowManager.mainWin,
    getDbService: () => dbService,
    stopWebServer: async () => {
      hotfixPrevUrl = webService ? webService.baseUrl : '';
      if (webService) {
        await webService.stop();
        webService = null;
      }
    },
    startWebServer: async () => {
      await startWebServerOnly(() => {});
      if (hotfixPrevUrl && webService && webService.baseUrl !== hotfixPrevUrl) {
        for (const win of [windowManager.mainWin, windowManager.opacWin, windowManager.visitorWin]) {
          if (win && !win.isDestroyed()) {
            const currentUrl = win.webContents.getURL() || '';
            const nextUrl = currentUrl.startsWith(hotfixPrevUrl)
              ? webService.baseUrl + currentUrl.slice(hotfixPrevUrl.length)
              : `${webService.baseUrl}/index.php?p=login`;
            win.loadURL(nextUrl);
          }
        }
      }
    },
    reloadWindows: () => {
      if (windowManager) {
        if (!hotfixPrevUrl || (webService && webService.baseUrl === hotfixPrevUrl)) {
          windowManager.reloadAllWindows();
        }
        lanInfoService.refreshIfOpen();
      }
    }
  });
  hotfixService.cleanupStaleHotfixes();

  updaterService = new UpdaterService(paths, {
    getMainWindow: () => BrowserWindow.getFocusedWindow() || windowManager.mainWin,
    hotfixService,
    prepareForInstall: async () => {
      isShuttingDown = true;
      if (windowManager) windowManager.closeSecondaryWindows();
      await stopServices();
    }
  });
  updaterService.cleanupStaleTemp();

  uninstallerService = new UninstallerService(paths, {
    getMainWindow: () => BrowserWindow.getFocusedWindow() || windowManager.mainWin,
    onBackupFirst: async (parentWin) => createFullBackup(parentWin, paths, dbService),
    prepareForUninstall: async () => {
      isShuttingDown = true;
      if (windowManager) windowManager.closeSecondaryWindows();
      await stopServices();
    }
  });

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
          return;
        }

        if (settingsService.get('autoCheckUpdates')) {
          setTimeout(() => {
            updaterService.checkForUpdates({ manual: false }).catch(() => {});
          }, 6000);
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
