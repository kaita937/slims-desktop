'use strict';

const crypto = require('crypto');
const fs = require('fs');
const path = require('path');
const { execFileSync } = require('child_process');
const AdmZip = require('adm-zip');

function parseArgs(argv) {
  const args = {
    dryRun: false,
    outDir: '',
    manifestPath: '',
    baseTag: '',
    githubOutput: process.env.GITHUB_OUTPUT || ''
  };

  for (let i = 0; i < argv.length; i++) {
    const a = argv[i];
    if (a === '--dry-run') args.dryRun = true;
    else if (a === '--out-dir') args.outDir = argv[++i] || '';
    else if (a === '--manifest') args.manifestPath = argv[++i] || '';
    else if (a === '--base-tag') args.baseTag = argv[++i] || '';
    else if (a === '--github-output') args.githubOutput = argv[++i] || '';
  }

  return args;
}

function git(repoRoot, gitArgs, encoding = 'utf8') {
  return execFileSync('git', gitArgs, {
    cwd: repoRoot,
    encoding,
    windowsHide: true,
    maxBuffer: 32 * 1024 * 1024
  });
}

function tryGit(repoRoot, gitArgs) {
  try {
    return git(repoRoot, gitArgs).trim();
  } catch {
    return '';
  }
}

function isWrapperFileRequiringFullRelease(posixPath) {
  if (
    posixPath.startsWith('desktop/src/') ||
    posixPath.startsWith('desktop/templates/') ||
    posixPath.startsWith('desktop/assets/') ||
    posixPath.startsWith('desktop/build/')
  ) {
    return true;
  }

  const exactFiles = new Set([
    'desktop/package.json',
    'desktop/package-lock.json',
    'desktop/scripts/apply-portable-update.ps1',
    'desktop/scripts/uninstall-app.ps1',
    'desktop/scripts/prepare-runtime.ps1',
    'desktop/scripts/generate-icon.php'
  ]);
  return exactFiles.has(posixPath);
}

function isHotfixMigrationFile(posixPath) {
  return /^desktop\/migrations\/hotfixes\/[^/]+\.sql$/i.test(posixPath);
}

function isExcludedFromSlimsBundle(posixPath) {
  if (
    posixPath.startsWith('desktop/') ||
    posixPath.startsWith('.git/') ||
    posixPath.startsWith('.github/') ||
    posixPath.startsWith('node_modules/') ||
    posixPath.startsWith('files/backup/') ||
    posixPath.startsWith('files/cache/') ||
    posixPath.startsWith('images/cache/')
  ) {
    return true;
  }

  const excludedExact = new Set([
    '.gitignore',
    '.dockerignore',
    '.env',
    'README.md',
    'Dockerfile',
    'docker-compose.yml',
    'entrypoint.sh',
    'config/database.php',
    'config/env.php',
    'config/auth.php',
    'config/csp.php',
    'config/captcha.php',
    'config/mail.php',
    'config/sysconfig.local.inc.php',
    'sysconfig.local.inc.php'
  ]);
  return excludedExact.has(posixPath);
}

function writeGithubOutput(outputPath, values) {
  if (!outputPath) return;
  const lines = Object.entries(values).map(([k, v]) => {
    const clean = String(v ?? '').replace(/\r?\n/g, ' ');
    return `${k}=${clean}`;
  });
  fs.appendFileSync(outputPath, lines.join('\n') + '\n', 'utf8');
}

function loadExistingManifest(manifestPath) {
  if (!manifestPath || !fs.existsSync(manifestPath)) {
    return { schemaVersion: 1, versions: {} };
  }
  try {
    const parsed = JSON.parse(fs.readFileSync(manifestPath, 'utf8'));
    return {
      schemaVersion: 1,
      ...parsed,
      versions: parsed && typeof parsed.versions === 'object' && parsed.versions ? parsed.versions : {}
    };
  } catch {
    return { schemaVersion: 1, versions: {} };
  }
}

function addFileToZip(zip, fullPath, zipEntryPath) {
  const dir = path.posix.dirname(zipEntryPath);
  const name = path.posix.basename(zipEntryPath);
  zip.addLocalFile(fullPath, dir === '.' ? '' : dir, name);
}

function run() {
  const args = parseArgs(process.argv.slice(2));
  const desktopDir = path.resolve(__dirname, '..');
  const repoRoot = path.resolve(desktopDir, '..');
  const pkg = JSON.parse(fs.readFileSync(path.join(desktopDir, 'package.json'), 'utf8'));
  const baseVersion = String(pkg.version || '').trim();
  const baseTag = args.baseTag || `v${baseVersion}`;

  const headSha = git(repoRoot, ['rev-parse', 'HEAD']).trim();
  const headMsg = git(repoRoot, ['log', '-1', '--pretty=%s']).trim();
  const headTags = tryGit(repoRoot, ['tag', '--points-at', 'HEAD']).split(/\r?\n/).filter(Boolean);

  let result = {
    shouldPublish: false,
    status: 'unknown',
    reason: '',
    baseVersion,
    baseTag,
    headSha,
    revision: 0,
    zipFile: '',
    zipRelPath: '',
    changedCount: 0,
    requiresFullRelease: false,
    blockingFiles: []
  };

  if (headTags.some((t) => /^v\d+\.\d+\.\d+/.test(t)) || /^release:\s*v\d+/i.test(headMsg)) {
    result.status = 'skipped_release_commit';
    result.reason = `Commit HEAD (${headSha.slice(0, 7)}) adalah commit rilis (${headTags.join(', ') || headMsg}).`;
  } else {
    const baseTagSha = tryGit(repoRoot, ['rev-parse', '--verify', `${baseTag}^{commit}`]);
    if (!baseTagSha) {
      result.status = 'skipped_unreleased_version';
      result.reason = `Tag dasar ${baseTag} belum ada di Git; versi ${baseVersion} belum dirilis sehingga hotfix OTA belum berlaku.`;
    } else if (baseTagSha === headSha) {
      result.status = 'skipped_no_diff';
      result.reason = `HEAD sama persis dengan ${baseTag}; belum ada perubahan baru.`;
    } else {
      const existingManifest = loadExistingManifest(args.manifestPath);
      const prevEntry = existingManifest.versions[baseVersion];

      const rawDiff = git(repoRoot, ['diff', '--name-status', '--no-renames', '-z', `${baseTag}..HEAD`], 'buffer');
      const tokens = rawDiff.toString('utf8').split('\0');

      const blockingFiles = [];
      const slimsFiles = [];
      const deleteFiles = [];
      const migrationFiles = [];

      for (let i = 0; i + 1 < tokens.length; i += 2) {
        const statusCode = tokens[i].trim();
        const filePath = tokens[i + 1].replace(/\\/g, '/').trim();
        if (!statusCode || !filePath) continue;

        if (isWrapperFileRequiringFullRelease(filePath)) {
          blockingFiles.push(filePath);
          continue;
        }

        if (isHotfixMigrationFile(filePath)) {
          if (!statusCode.startsWith('D') && fs.existsSync(path.join(repoRoot, filePath))) {
            migrationFiles.push(filePath);
          }
          continue;
        }

        if (isExcludedFromSlimsBundle(filePath)) {
          continue;
        }

        if (statusCode.startsWith('D')) {
          deleteFiles.push(filePath);
        } else if (fs.existsSync(path.join(repoRoot, filePath))) {
          slimsFiles.push(filePath);
        }
      }

      if (blockingFiles.length > 0) {
        result.status = 'requires_full_release';
        result.requiresFullRelease = true;
        result.blockingFiles = blockingFiles;
        result.reason = `Terdapat perubahan pada lapisan Electron/Installer (${blockingFiles.slice(0, 5).join(', ')}). Gunakan npm run release untuk menerbitkan versi penuh.`;
      } else if (slimsFiles.length === 0 && deleteFiles.length === 0 && migrationFiles.length === 0) {
        result.status = 'skipped_no_slims_changes';
        result.reason = 'Hanya file dokumentasi/CI/skrip uji yang berubah; tidak ada patch aplikasi SLiMS untuk dikirim.';
      } else if (prevEntry && prevEntry.commit === headSha) {
        result.status = 'skipped_already_published';
        result.revision = Number(prevEntry.revision || 0);
        result.reason = `Hotfix untuk commit ${headSha.slice(0, 7)} sudah dipublikasikan (rev ${result.revision}).`;
      } else {
        const nextRevision = Number(prevEntry ? prevEntry.revision : 0) + 1;
        const zipFile = `hotfix-${baseVersion}-r${nextRevision}.zip`;
        const zipRelPath = `packages/${zipFile}`;
        const changedCount = slimsFiles.length + deleteFiles.length + migrationFiles.length;

        result.shouldPublish = true;
        result.status = 'ready';
        result.revision = nextRevision;
        result.zipFile = zipFile;
        result.zipRelPath = zipRelPath;
        result.changedCount = changedCount;
        result.reason = `Siap menerbitkan hotfix ${baseVersion} revisi #${nextRevision} (${changedCount} item berubah).`;

        if (!args.dryRun) {
          const outDir = path.resolve(args.outDir || path.join(desktopDir, '.tmp', 'hotfix-out'));
          const pkgOutDir = path.join(outDir, 'packages');
          fs.mkdirSync(pkgOutDir, { recursive: true });

          const zip = new AdmZip();
          for (const rel of slimsFiles) {
            addFileToZip(zip, path.join(repoRoot, rel), `slims/${rel}`);
          }
          for (const rel of migrationFiles) {
            addFileToZip(zip, path.join(repoRoot, rel), `migrations/${path.posix.basename(rel)}`);
          }

          const meta = {
            baseVersion,
            revision: nextRevision,
            commit: headSha,
            message: headMsg,
            deleteFiles,
            migrations: migrationFiles.map((m) => path.posix.basename(m)),
            createdAt: new Date().toISOString()
          };
          zip.addFile('hotfix-meta.json', Buffer.from(JSON.stringify(meta, null, 2), 'utf8'));

          const zipOutPath = path.join(pkgOutDir, zipFile);
          zip.writeZip(zipOutPath);

          const sha256 = crypto
            .createHash('sha256')
            .update(fs.readFileSync(zipOutPath))
            .digest('hex')
            .toLowerCase();
          const sizeBytes = fs.statSync(zipOutPath).size;

          const updatedManifest = {
            ...existingManifest,
            schemaVersion: 1,
            latestBaseVersion: baseVersion,
            updatedAt: new Date().toISOString(),
            versions: {
              ...existingManifest.versions,
              [baseVersion]: {
                baseVersion,
                revision: nextRevision,
                commit: headSha,
                message: headMsg,
                file: zipRelPath,
                sha256,
                sizeBytes,
                changedCount,
                deleteFiles,
                migrations: meta.migrations,
                publishedAt: meta.createdAt
              }
            }
          };

          fs.writeFileSync(
            path.join(outDir, 'hotfix-manifest.json'),
            JSON.stringify(updatedManifest, null, 2),
            'utf8'
          );
        }
      }
    }
  }

  writeGithubOutput(args.githubOutput, {
    should_publish: result.shouldPublish ? 'true' : 'false',
    status: result.status,
    reason: result.reason,
    base_version: result.baseVersion,
    base_tag: result.baseTag,
    head_sha: result.headSha,
    revision: result.revision,
    zip_file: result.zipFile,
    zip_rel_path: result.zipRelPath,
    changed_count: result.changedCount
  });

  console.log(JSON.stringify(result, null, 2));
}

run();
