'use strict';

const fs = require('fs');
const path = require('path');
const { execFile, execFileSync } = require('child_process');

// Electron patches `fs` so `.asar` files act as virtual read-only directories,
// causing `fs.rmSync` to fail with ENOTEMPTY on folders containing `app.asar`.
let rawFs = fs;
try {
  rawFs = require('original-fs');
} catch {
  // Plain Node.js runtime has no Electron ASAR patch; standard `fs` is already raw.
}

function safeRemoveFile(filePath) {
  if (!filePath || !rawFs.existsSync(filePath)) return true;
  try {
    rawFs.rmSync(filePath, { force: true, maxRetries: 3, retryDelay: 200 });
  } catch {
    // Fall back to OS command below if Windows attributes or transient locks remain
  }
  if (rawFs.existsSync(filePath) && process.platform === 'win32') {
    try {
      execFileSync('cmd.exe', ['/d', '/c', 'del', '/f', '/q', filePath], {
        windowsHide: true,
        stdio: 'ignore',
        timeout: 15000
      });
    } catch {
      // Ignore if still locked by another process
    }
  }
  return !rawFs.existsSync(filePath);
}

function safeRemoveDir(dirPath) {
  if (!dirPath || !rawFs.existsSync(dirPath)) return true;
  try {
    rawFs.rmSync(dirPath, { recursive: true, force: true, maxRetries: 4, retryDelay: 250 });
  } catch {
    // Fall back to OS rmdir below (handles read-only/ASAR edge cases)
  }
  if (rawFs.existsSync(dirPath) && process.platform === 'win32') {
    try {
      execFileSync('cmd.exe', ['/d', '/c', 'rmdir', '/s', '/q', dirPath], {
        windowsHide: true,
        stdio: 'ignore',
        timeout: 30000
      });
    } catch {
      // Ignore if still locked by another process
    }
  }
  return !rawFs.existsSync(dirPath);
}

function cleanupStalePortableTempFiles(tempDir) {
  const cleaned = [];
  const failed = [];
  if (!tempDir || !rawFs.existsSync(tempDir)) return { cleaned, failed };

  let entries = [];
  try {
    entries = rawFs.readdirSync(tempDir, { withFileTypes: true });
  } catch {
    return { cleaned, failed };
  }

  for (const entry of entries) {
    const isStagedDir = /^portable-staged-/i.test(entry.name);
    const isUpdateArchive = /^portable-update-.*\.(zip|part)$/i.test(entry.name);
    if (!isStagedDir && !isUpdateArchive) continue;

    const fullPath = path.join(tempDir, entry.name);
    const ok = entry.isDirectory() ? safeRemoveDir(fullPath) : safeRemoveFile(fullPath);
    if (ok) {
      cleaned.push(entry.name);
    } else {
      failed.push(entry.name);
    }
  }

  return { cleaned, failed };
}

function extractZipFast(zipPath, destDir) {
  return new Promise((resolve, reject) => {
    if (!safeRemoveDir(destDir)) {
      return reject(new Error(`Tidak dapat membersihkan folder staging sementara: ${destDir}`));
    }
    rawFs.mkdirSync(destDir, { recursive: true });

    const psCmd = `Add-Type -AssemblyName System.IO.Compression.FileSystem; [System.IO.Compression.ZipFile]::ExtractToDirectory('${zipPath.replace(/'/g, "''")}', '${destDir.replace(/'/g, "''")}')`;
    execFile('powershell.exe', ['-NoProfile', '-ExecutionPolicy', 'Bypass', '-Command', psCmd], {
      windowsHide: true,
      timeout: 600000
    }, (err, _stdout, stderr) => {
      if (err) {
        safeRemoveDir(destDir);
        return reject(new Error(`Gagal mengekstrak paket pembaruan: ${(stderr || err.message).trim()}`));
      }
      resolve(destDir);
    });
  });
}

module.exports = {
  rawFs,
  safeRemoveFile,
  safeRemoveDir,
  cleanupStalePortableTempFiles,
  extractZipFast
};
