'use strict';

const http = require('http');
const https = require('https');
const { rawFs, safeRemoveFile } = require('./portable-fs');

function getTransport(urlStr) {
  return /^http:\/\//i.test(urlStr) ? http : https;
}

function fetchJsonWithMeta(urlStr, options = {}) {
  const userAgent = options.userAgent || 'SLiMS-Desktop';
  const timeoutMs = options.timeoutMs || 15000;
  const maxRedirects = options.maxRedirects || 6;
  const extraHeaders = options.headers || {};

  return new Promise((resolve, reject) => {
    const follow = (targetUrl, redirects = 0) => {
      if (redirects > maxRedirects) {
        return reject(new Error('Terlalu banyak redirect saat mengambil data pembaruan'));
      }

      const transport = getTransport(targetUrl);
      const req = transport.get(targetUrl, {
        headers: {
          'User-Agent': userAgent,
          Accept: 'application/vnd.github+json, application/json',
          ...extraHeaders
        },
        timeout: timeoutMs
      }, (res) => {
        if ([301, 302, 303, 307, 308].includes(res.statusCode) && res.headers.location) {
          res.resume();
          const nextUrl = new URL(res.headers.location, targetUrl).toString();
          return follow(nextUrl, redirects + 1);
        }
        if (res.statusCode === 304) {
          res.resume();
          return resolve({ statusCode: 304, headers: res.headers, data: null });
        }
        if (res.statusCode !== 200) {
          res.resume();
          return reject(new Error(`Server merespons HTTP ${res.statusCode}`));
        }
        const chunks = [];
        res.on('data', (c) => chunks.push(c));
        res.on('end', () => {
          try {
            const data = JSON.parse(Buffer.concat(chunks).toString('utf8'));
            resolve({ statusCode: 200, headers: res.headers, data });
          } catch (err) {
            reject(err);
          }
        });
      });

      req.on('error', reject);
      req.on('timeout', () => {
        req.destroy();
        reject(new Error('Koneksi ke server pembaruan timeout'));
      });
    };

    follow(urlStr);
  });
}

function fetchJson(urlStr, options = {}) {
  return fetchJsonWithMeta(urlStr, options).then((res) => res.data);
}

function downloadFile(urlStr, destPath, options = {}) {
  const userAgent = options.userAgent || 'SLiMS-Desktop';
  const timeoutMs = options.timeoutMs || 30000;
  const maxRedirects = options.maxRedirects || 6;
  const onProgress = options.onProgress || (() => {});
  const partPath = `${destPath}.part`;

  safeRemoveFile(destPath);
  safeRemoveFile(partPath);

  return new Promise((resolve, reject) => {
    let settled = false;
    const fail = (err) => {
      if (settled) return;
      settled = true;
      safeRemoveFile(partPath);
      reject(err);
    };

    const follow = (targetUrl, redirects = 0) => {
      if (redirects > maxRedirects) return fail(new Error('Terlalu banyak redirect unduhan'));

      const transport = getTransport(targetUrl);
      const req = transport.get(targetUrl, {
        headers: { 'User-Agent': userAgent },
        timeout: timeoutMs
      }, (res) => {
        if ([301, 302, 303, 307, 308].includes(res.statusCode) && res.headers.location) {
          res.resume();
          const nextUrl = new URL(res.headers.location, targetUrl).toString();
          return follow(nextUrl, redirects + 1);
        }
        if (res.statusCode !== 200) {
          res.resume();
          return fail(new Error(`Gagal mengunduh paket (HTTP ${res.statusCode})`));
        }

        const totalBytes = parseInt(res.headers['content-length'] || '0', 10) || 0;
        let receivedBytes = 0;
        const fileStream = rawFs.createWriteStream(partPath);

        res.on('data', (chunk) => {
          receivedBytes += chunk.length;
          onProgress(receivedBytes, totalBytes);
        });

        res.on('error', (err) => {
          fileStream.destroy();
          fail(err);
        });

        res.pipe(fileStream);

        fileStream.on('finish', () => {
          fileStream.close((closeErr) => {
            if (closeErr) return fail(closeErr);
            if (totalBytes > 0 && receivedBytes < totalBytes) {
              return fail(new Error(`Unduhan terputus (${receivedBytes} dari ${totalBytes} byte)`));
            }
            try {
              safeRemoveFile(destPath);
              rawFs.renameSync(partPath, destPath);
              settled = true;
              resolve(destPath);
            } catch (renameErr) {
              fail(renameErr);
            }
          });
        });

        fileStream.on('error', (err) => {
          res.destroy();
          fail(err);
        });
      });

      req.on('error', fail);
      req.on('timeout', () => {
        req.destroy();
        fail(new Error('Unduhan terputus karena timeout'));
      });
    };

    follow(urlStr);
  });
}

module.exports = {
  fetchJson,
  fetchJsonWithMeta,
  downloadFile
};
