'use strict';

const fs = require('fs');
const { execFileSync } = require('child_process');

function getProcessImageName(pid) {
  if (!pid || !Number.isInteger(pid) || pid <= 0) return null;
  try {
    const out = execFileSync('tasklist', ['/FI', `PID eq ${pid}`, '/FO', 'CSV', '/NH'], {
      encoding: 'utf8',
      windowsHide: true,
      timeout: 5000
    }).trim();
    if (!out || out.startsWith('INFO:')) return null;
    const match = out.match(/^"([^"]+)"/);
    return match ? match[1].toLowerCase() : null;
  } catch {
    return null;
  }
}

function killProcessTree(pid) {
  if (!pid || !Number.isInteger(pid) || pid <= 0) return;
  try {
    execFileSync('taskkill', ['/PID', String(pid), '/T', '/F'], {
      windowsHide: true,
      stdio: 'ignore',
      timeout: 10000
    });
  } catch {
    // Process may already have exited
  }
}

function cleanupStalePidFile(pidFilePath, expectedExeNames) {
  if (!fs.existsSync(pidFilePath)) return;
  const expected = expectedExeNames.map((n) => n.toLowerCase());
  try {
    const raw = fs.readFileSync(pidFilePath, 'utf8').trim();
    const pid = parseInt(raw, 10);
    if (Number.isInteger(pid) && pid > 0) {
      const imageName = getProcessImageName(pid);
      if (imageName && expected.includes(imageName)) {
        killProcessTree(pid);
      }
    }
  } catch {
    // Ignore stale pid read error
  }
  try {
    fs.unlinkSync(pidFilePath);
  } catch {
    // Ignore unlink error
  }
}

function sleep(ms) {
  return new Promise((resolve) => setTimeout(resolve, ms));
}

module.exports = {
  getProcessImageName,
  killProcessTree,
  cleanupStalePidFile,
  sleep
};
