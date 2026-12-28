'use strict';

const fs = require('fs');
const path = require('path');

function toPosixPath(p) {
  return p.replace(/\\/g, '/');
}

function ensureDir(dirPath) {
  if (!fs.existsSync(dirPath)) {
    fs.mkdirSync(dirPath, { recursive: true });
  }
  return dirPath;
}

function copyDirIfMissing(srcDir, dstDir) {
  ensureDir(dstDir);
  if (!fs.existsSync(srcDir)) return;

  const entries = fs.readdirSync(srcDir, { withFileTypes: true });
  for (const entry of entries) {
    const srcPath = path.join(srcDir, entry.name);
    const dstPath = path.join(dstDir, entry.name);
    if (entry.isDirectory()) {
      copyDirIfMissing(srcPath, dstPath);
    } else if (!fs.existsSync(dstPath)) {
      fs.copyFileSync(srcPath, dstPath);
    }
  }
}

function resolveAppPaths(options = {}) {
  const isPackaged = options.isPackaged !== undefined
    ? options.isPackaged
    : Boolean(process.resourcesPath && !process.defaultApp && process.env.NODE_ENV !== 'test');

  const appDir = options.appDir || path.resolve(__dirname, '..', '..');
  const resourcesRoot = isPackaged ? process.resourcesPath : appDir;

  const baseSlimsRoot = options.slimsRootOverride
    ? path.resolve(options.slimsRootOverride)
    : (isPackaged ? path.join(resourcesRoot, 'slims') : path.resolve(appDir, '..'));

  const runtimeRoot = path.join(resourcesRoot, 'runtime');
  const migrationsRoot = path.join(resourcesRoot, 'migrations');
  const samplesRoot = path.join(resourcesRoot, 'samples');
  const seedScriptPath = isPackaged
    ? path.join(resourcesRoot, 'seed-dummy-data.php')
    : path.join(appDir, 'scripts', 'seed-dummy-data.php');
  const portableUpdateScriptPath = isPackaged
    ? path.join(resourcesRoot, 'apply-portable-update.ps1')
    : path.join(appDir, 'scripts', 'apply-portable-update.ps1');
  const uninstallScriptPath = isPackaged
    ? path.join(resourcesRoot, 'uninstall-app.ps1')
    : path.join(appDir, 'scripts', 'uninstall-app.ps1');

  const templatesRoot = path.join(appDir, 'templates');
  const assetsRoot = path.join(appDir, 'assets');

  const exeDir = path.dirname(process.execPath);
  const portableFlagPath = path.join(exeDir, 'portable.flag');
  const isPortable = Boolean(
    process.env.PORTABLE_EXECUTABLE_DIR ||
    (isPackaged && fs.existsSync(portableFlagPath))
  );

  let dataRoot;
  if (options.dataDirOverride) {
    dataRoot = path.resolve(options.dataDirOverride);
  } else if (process.env.SLIMS_DATA_DIR_OVERRIDE) {
    dataRoot = path.resolve(process.env.SLIMS_DATA_DIR_OVERRIDE);
  } else if (process.env.PORTABLE_EXECUTABLE_DIR) {
    dataRoot = path.join(process.env.PORTABLE_EXECUTABLE_DIR, 'data');
  } else if (isPortable) {
    dataRoot = path.join(exeDir, 'data');
  } else {
    const localAppData = process.env.LOCALAPPDATA || path.join(process.env.USERPROFILE || exeDir, 'AppData', 'Local');
    dataRoot = path.join(localAppData, 'SLiMS-Desktop');
  }

  const hotfixDir = path.join(dataRoot, 'hotfix');
  const hotfixStatePath = path.join(hotfixDir, 'state.json');
  const slimsLiveRoot = path.join(dataRoot, 'slims-live');
  const tempDir = path.join(dataRoot, 'temp');
  const opcacheDir = path.join(tempDir, 'opcache');

  let slimsRoot = baseSlimsRoot;
  const appVersion = options.appVersion ? String(options.appVersion).trim() : '';
  const useSlimsLive = options.enableSlimsLive !== undefined ? Boolean(options.enableSlimsLive) : isPackaged;
  if (useSlimsLive && appVersion && fs.existsSync(hotfixStatePath)) {
    try {
      const state = JSON.parse(fs.readFileSync(hotfixStatePath, 'utf8'));
      const candidateLive = path.join(slimsLiveRoot, appVersion);
      if (
        state &&
        state.baseVersion === appVersion &&
        Number(state.appliedRevision || 0) > 0 &&
        fs.existsSync(path.join(candidateLive, 'sysconfig.inc.php'))
      ) {
        slimsRoot = candidateLive;
      }
    } catch {
      // Ignore malformed hotfix state and fall back to bundled slimsRoot
    }
  }

  const dirs = {
    isPackaged,
    isPortable,
    exeDir,
    appDir,
    appVersion,
    baseSlimsRoot,
    slimsRoot,
    slimsLiveRoot,
    hotfixDir,
    hotfixStatePath,
    runtimeRoot,
    migrationsRoot,
    samplesRoot,
    seedScriptPath,
    portableUpdateScriptPath,
    uninstallScriptPath,
    phpDir: path.join(runtimeRoot, 'php'),
    apacheDir: path.join(runtimeRoot, 'apache'),
    mariadbDir: path.join(runtimeRoot, 'mariadb'),
    templatesRoot,
    assetsRoot,
    dataRoot,
    mariadbDataDir: path.join(dataRoot, 'mariadb'),
    storageDir: path.join(dataRoot, 'storage'),
    imagesDir: path.join(dataRoot, 'storage', 'images'),
    filesDir: path.join(dataRoot, 'storage', 'files'),
    repositoryDir: path.join(dataRoot, 'storage', 'repository'),
    pluginsDir: path.join(dataRoot, 'storage', 'plugins'),
    configDir: path.join(dataRoot, 'config'),
    sessionsDir: path.join(dataRoot, 'sessions'),
    logsDir: path.join(dataRoot, 'logs'),
    tempDir,
    opcacheDir,
    runtimeConfDir: path.join(dataRoot, 'runtime-conf'),
    initMarker: path.join(dataRoot, '.slims_initialized'),
    credentialHintDismissedMarker: path.join(dataRoot, '.credential_hint_dismissed')
  };

  return dirs;
}

function initializeDataDirectories(paths) {
  const toCreate = [
    paths.dataRoot,
    paths.mariadbDataDir,
    paths.storageDir,
    paths.imagesDir,
    path.join(paths.imagesDir, 'barcodes'),
    path.join(paths.imagesDir, 'docs'),
    path.join(paths.imagesDir, 'persons'),
    path.join(paths.imagesDir, 'labels'),
    path.join(paths.imagesDir, 'content'),
    path.join(paths.imagesDir, 'default'),
    path.join(paths.imagesDir, 'cache'),
    paths.filesDir,
    path.join(paths.filesDir, 'reports'),
    path.join(paths.filesDir, 'backup'),
    path.join(paths.filesDir, 'cache'),
    path.join(paths.filesDir, 'att'),
    path.join(paths.filesDir, 'temp'),
    paths.repositoryDir,
    paths.pluginsDir,
    paths.configDir,
    paths.sessionsDir,
    paths.logsDir,
    paths.tempDir,
    paths.runtimeConfDir
  ];

  toCreate.forEach(ensureDir);

  // Seed default assets into user storage without overwriting existing user data
  const seedMarker = path.join(paths.dataRoot, '.assets_seeded');
  if (!fs.existsSync(seedMarker)) {
    const srcImages = path.join(paths.slimsRoot, 'images');
    const srcFiles = path.join(paths.slimsRoot, 'files');

    if (fs.existsSync(srcImages)) {
      const entries = fs.readdirSync(srcImages, { withFileTypes: true });
      for (const entry of entries) {
        if (entry.name === 'cache') continue;
        const src = path.join(srcImages, entry.name);
        const dst = path.join(paths.imagesDir, entry.name);
        if (entry.isDirectory()) {
          copyDirIfMissing(src, dst);
        } else if (!fs.existsSync(dst)) {
          fs.copyFileSync(src, dst);
        }
      }
    }

    if (fs.existsSync(srcFiles)) {
      const entries = fs.readdirSync(srcFiles, { withFileTypes: true });
      for (const entry of entries) {
        if (entry.name === 'cache' || entry.name === 'backup' || entry.name === 'temp') continue;
        const src = path.join(srcFiles, entry.name);
        const dst = path.join(paths.filesDir, entry.name);
        if (entry.isDirectory()) {
          copyDirIfMissing(src, dst);
        } else if (!fs.existsSync(dst)) {
          fs.copyFileSync(src, dst);
        }
      }
    }

    fs.writeFileSync(seedMarker, new Date().toISOString(), 'utf8');
  }
}

function renderTemplate(templatePath, variables) {
  let content = fs.readFileSync(templatePath, 'utf8');
  for (const [key, value] of Object.entries(variables)) {
    content = content.split(`{{${key}}}`).join(String(value));
  }
  return content;
}

module.exports = {
  toPosixPath,
  ensureDir,
  copyDirIfMissing,
  resolveAppPaths,
  initializeDataDirectories,
  renderTemplate
};
