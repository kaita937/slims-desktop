'use strict';

const fs = require('fs');
const path = require('path');
const AdmZip = require('adm-zip');
const { dialog, shell } = require('electron');

function formatDateTag() {
  const now = new Date();
  const y = now.getFullYear();
  const m = String(now.getMonth() + 1).padStart(2, '0');
  const d = String(now.getDate()).padStart(2, '0');
  return `${y}-${m}-${d}`;
}

async function createFullBackup(parentWin, paths, dbService) {
  const defaultName = `SLiMS-Backup-${formatDateTag()}.zip`;
  const result = await dialog.showSaveDialog(parentWin, {
    title: 'Simpan Backup Data Perpustakaan',
    defaultPath: path.join(paths.filesDir, 'backup', defaultName),
    filters: [{ name: 'Arsip Backup SLiMS (*.zip)', extensions: ['zip'] }]
  });

  if (result.canceled || !result.filePath) return false;

  const tempSqlPath = path.join(paths.tempDir, `backup-${Date.now()}.sql`);
  try {
    await dbService.dumpDatabase(tempSqlPath);

    const zip = new AdmZip();
    zip.addLocalFile(tempSqlPath, '', 'database.sql');
    if (fs.existsSync(paths.storageDir)) {
      zip.addLocalFolder(paths.storageDir, 'storage', (filename) => {
        const normalized = filename.replace(/\\/g, '/');
        if (normalized.includes('images/cache/') || normalized.includes('files/cache/')) {
          return false;
        }
        return true;
      });
    }
    zip.addFile(
      'backup-info.json',
      Buffer.from(JSON.stringify({
        app: 'SLiMS Desktop',
        version: '9.8.0',
        createdAt: new Date().toISOString()
      }, null, 2), 'utf8')
    );

    zip.writeZip(result.filePath);

    const choice = dialog.showMessageBoxSync(parentWin, {
      type: 'info',
      title: 'Backup Berhasil',
      message: 'Data perpustakaan berhasil dicadangkan.',
      detail: `Lokasi file:\n${result.filePath}`,
      buttons: ['Buka Lokasi File', 'Tutup'],
      defaultId: 1
    });

    if (choice === 0) {
      shell.showItemInFolder(result.filePath);
    }
    return true;
  } finally {
    try {
      if (fs.existsSync(tempSqlPath)) fs.unlinkSync(tempSqlPath);
    } catch {
      // Ignore temp cleanup error
    }
  }
}

async function restoreBackup(parentWin, paths, dbService, onRestored = () => {}) {
  const result = await dialog.showOpenDialog(parentWin, {
    title: 'Pilih File Backup Data Perpustakaan',
    filters: [
      { name: 'Backup SLiMS (*.zip, *.sql)', extensions: ['zip', 'sql'] },
      { name: 'Arsip Lengkap (*.zip)', extensions: ['zip'] },
      { name: 'Dump Database (*.sql)', extensions: ['sql'] }
    ],
    properties: ['openFile']
  });

  if (result.canceled || !result.filePaths.length) return false;
  const selectedFile = result.filePaths[0];

  const confirm = dialog.showMessageBoxSync(parentWin, {
    type: 'warning',
    title: 'Konfirmasi Restore Data',
    message: 'Restore akan menimpa data perpustakaan saat ini!',
    detail: `File sumber:\n${selectedFile}\n\nDisarankan membuat backup terlebih dahulu sebelum melanjutkan.`,
    buttons: ['Lanjutkan Restore', 'Batal'],
    defaultId: 1,
    cancelId: 1
  });

  if (confirm !== 0) return false;

  const ext = path.extname(selectedFile).toLowerCase();
  const extractDir = path.join(paths.tempDir, `restore-${Date.now()}`);

  try {
    if (ext === '.sql') {
      await dbService.importSqlFile(selectedFile);
    } else if (ext === '.zip') {
      const zip = new AdmZip(selectedFile);
      fs.mkdirSync(extractDir, { recursive: true });
      zip.extractAllTo(extractDir, true);

      const sqlFile = path.join(extractDir, 'database.sql');
      if (!fs.existsSync(sqlFile)) {
        throw new Error('File backup .zip tidak berisi database.sql yang valid.');
      }

      await dbService.importSqlFile(sqlFile);

      const storageBackup = path.join(extractDir, 'storage');
      if (fs.existsSync(storageBackup)) {
        fs.cpSync(storageBackup, paths.storageDir, { recursive: true, force: true });
      }
    } else {
      throw new Error('Format file tidak didukung. Gunakan file .zip atau .sql.');
    }

    await dbService.ensureBiblioIndexPopulated();
    onRestored();

    dialog.showMessageBoxSync(parentWin, {
      type: 'info',
      title: 'Restore Berhasil',
      message: 'Data perpustakaan berhasil dipulihkan dan jendela telah dimuat ulang.',
      buttons: ['OK']
    });
    return true;
  } finally {
    try {
      if (fs.existsSync(extractDir)) {
        fs.rmSync(extractDir, { recursive: true, force: true });
      }
    } catch {
      // Ignore temp cleanup error
    }
  }
}

module.exports = {
  createFullBackup,
  restoreBackup
};
