'use strict';

const fs = require('fs');
const os = require('os');
const path = require('path');
const { spawn } = require('child_process');
const { app, dialog } = require('electron');

class UninstallerService {
  constructor(paths, callbacks = {}) {
    this.paths = paths;
    this.getMainWindow = callbacks.getMainWindow || (() => null);
    this.onBackupFirst = callbacks.onBackupFirst || (async () => false);
    this.prepareForUninstall = callbacks.prepareForUninstall || (async () => {});
    this.isRunning = false;
  }

  async promptAndUninstall() {
    if (this.isRunning) return;
    const win = this.getMainWindow();

    if (!this.paths.isPackaged && !process.env.SLIMS_ALLOW_DEV_UNINSTALL_TEST) {
      dialog.showMessageBox(win || undefined, {
        type: 'info',
        title: 'Mode Pengembangan',
        message: 'Fitur Uninstall dinonaktifkan saat menjalankan dari source code proyek.',
        detail: 'Hal ini melindungi folder kode sumber pengembangan Anda agar tidak ikut terhapus. Fitur Uninstall aktif penuh pada aplikasi hasil instalasi (.exe) maupun paket Portable (.zip).',
        buttons: ['Mengerti']
      });
      return;
    }

    const modeChoice = dialog.showMessageBoxSync(win || undefined, {
      type: 'warning',
      title: 'Uninstall SLiMS Desktop',
      message: 'Bagaimana Anda ingin menghapus SLiMS Desktop dari komputer ini?',
      detail:
        `Lokasi data perpustakaan saat ini:\n${this.paths.dataRoot}\n\n` +
        '• Simpan Data (Rekomendasi): Hanya menghapus program aplikasi & shortcut. Database buku, anggota, transaksi, sampul, dan PDF tetap tersimpan aman.\n' +
        '• Uninstall Bersih: Menghapus aplikasi beserta seluruh database & koleksi perpustakaan secara permanen.',
      buttons: [
        'Uninstall Aplikasi (Simpan Data Perpustakaan)',
        'Uninstall Bersih (Hapus Aplikasi + Semua Data)',
        'Batal'
      ],
      defaultId: 0,
      cancelId: 2,
      noLink: true
    });

    if (modeChoice === 2) return;

    const deleteData = (modeChoice === 1);

    if (deleteData) {
      const safetyChoice = dialog.showMessageBoxSync(win || undefined, {
        type: 'error',
        title: 'Konfirmasi Penghapusan Seluruh Data Perpustakaan',
        message: 'PERINGATAN: Seluruh database buku, anggota, sirkulasi, sampul, dan PDF akan dihapus permanen!',
        detail: 'Tindakan ini tidak dapat dibatalkan. Sangat disarankan membuat file Backup (.zip) terlebih dahulu sebelum menghapus semuanya.',
        buttons: [
          'Buat Backup (.zip) Terlebih Dahulu',
          'Ya, Hapus Semuanya Sekarang',
          'Batal'
        ],
        defaultId: 0,
        cancelId: 2,
        noLink: true
      });

      if (safetyChoice === 2) return;

      if (safetyChoice === 0) {
        const backupSaved = await this.onBackupFirst(win);
        if (!backupSaved) return;

        const afterBackupConfirm = dialog.showMessageBoxSync(win || undefined, {
          type: 'warning',
          title: 'Lanjutkan Uninstall Bersih',
          message: 'Backup telah disimpan. Lanjutkan menghapus SLiMS Desktop beserta data lokal sekarang?',
          buttons: ['Ya, Uninstall Sekarang', 'Batal'],
          defaultId: 0,
          cancelId: 1
        });
        if (afterBackupConfirm !== 0) return;
      }
    } else {
      const confirmKeep = dialog.showMessageBoxSync(win || undefined, {
        type: 'question',
        title: 'Konfirmasi Uninstall SLiMS Desktop',
        message: 'Aplikasi SLiMS Desktop akan ditutup dan dihapus dari komputer ini.',
        detail: `Data perpustakaan Anda TIDAK akan dihapus dan tetap tersimpan di:\n${this.paths.dataRoot}`,
        buttons: ['Lanjutkan Uninstall', 'Batal'],
        defaultId: 0,
        cancelId: 1
      });
      if (confirmKeep !== 0) return;
    }

    this.isRunning = true;
    try {
      await this._executeDetachedUninstall(deleteData);
    } catch (err) {
      this.isRunning = false;
      dialog.showErrorBox('Gagal Menjalankan Uninstaller', err.message || String(err));
    }
  }

  async _executeDetachedUninstall(deleteData) {
    if (!fs.existsSync(this.paths.uninstallScriptPath)) {
      throw new Error(`Skrip uninstaller tidak ditemukan: ${this.paths.uninstallScriptPath}`);
    }

    const tempScriptPath = path.join(os.tmpdir(), `slims-uninstall-${Date.now()}.ps1`);
    fs.copyFileSync(this.paths.uninstallScriptPath, tempScriptPath);

    const targetDir = process.env.PORTABLE_EXECUTABLE_DIR || this.paths.exeDir;
    const nsisUninstaller = path.join(targetDir, 'Uninstall SLiMS Desktop.exe');
    const mode = (!this.paths.isPortable && fs.existsSync(nsisUninstaller)) ? 'nsis' : 'portable';
    const electronUserData = app.getPath('userData');

    await this.prepareForUninstall();

    const args = [
      '-NoProfile',
      '-ExecutionPolicy', 'Bypass',
      '-WindowStyle', 'Hidden',
      '-File', tempScriptPath,
      '-AppPid', String(process.pid),
      '-Mode', mode,
      '-TargetDir', targetDir,
      '-DataDir', this.paths.dataRoot,
      '-ElectronAppDataDir', electronUserData
    ];

    if (deleteData) {
      args.push('-DeleteData');
    }

    const child = spawn('powershell.exe', args, {
      cwd: os.tmpdir(),
      detached: true,
      stdio: 'ignore',
      windowsHide: true
    });
    child.unref();

    app.exit(0);
  }
}

module.exports = UninstallerService;
