'use strict';

const fs = require('fs');
const os = require('os');
const path = require('path');
const { execFile } = require('child_process');
const { BrowserWindow, clipboard, dialog, ipcMain } = require('electron');
const QRCode = require('qrcode');

function getLanIpv4Candidates() {
  const interfaces = os.networkInterfaces();
  const list = [];

  for (const [name, entries] of Object.entries(interfaces)) {
    if (!Array.isArray(entries)) continue;
    for (const entry of entries) {
      const family = typeof entry.family === 'string' ? entry.family : (entry.family === 4 ? 'IPv4' : '');
      if (family !== 'IPv4' || entry.internal) continue;
      if (entry.address.startsWith('169.254.')) continue;

      const lower = name.toLowerCase();
      const isVirtual = /vethernet|wsl|docker|vmware|virtualbox|vbox|hyper-v|loopback|tailscale|zerotier/.test(lower);
      const isWifi = /wi-fi|wifi|wlan|wireless/.test(lower);
      const priority = isVirtual ? 3 : (isWifi ? 1 : 2);

      list.push({
        name,
        address: entry.address,
        isVirtual,
        isWifi,
        priority
      });
    }
  }

  list.sort((a, b) => a.priority - b.priority || a.name.localeCompare(b.name));
  return list;
}

class LanInfoService {
  constructor(paths, settingsService, callbacks = {}) {
    this.paths = paths;
    this.settingsService = settingsService;
    this.getHttpPort = callbacks.getHttpPort || (() => 8089);
    this.onToggleLan = callbacks.onToggleLan || (async () => {});
    this.onToggleLanAdmin = callbacks.onToggleLanAdmin || (async () => {});
    this.modalWin = null;
    this._ipcRegistered = false;
  }

  registerIpc() {
    if (this._ipcRegistered) return;
    this._ipcRegistered = true;

    ipcMain.handle('lan:get-state', async () => this._buildPayload());
    ipcMain.handle('lan:copy', async (_e, text) => {
      clipboard.writeText(String(text || ''));
      return true;
    });
    ipcMain.handle('lan:toggle-enabled', async (_e, enabled) => {
      await this.onToggleLan(Boolean(enabled));
      return this._buildPayload();
    });
    ipcMain.handle('lan:toggle-admin', async (_e, allowAdmin) => {
      await this.onToggleLanAdmin(Boolean(allowAdmin));
      return this._buildPayload();
    });
    ipcMain.handle('lan:allow-firewall', async () => {
      return this._addWindowsFirewallRule();
    });
  }

  async _buildPayload() {
    const settings = this.settingsService.get();
    const port = this.getHttpPort();
    const ips = getLanIpv4Candidates();
    const items = [];

    for (const ipObj of ips) {
      const base = `http://${ipObj.address}:${port}`;
      const opacUrl = `${base}/`;
      const adminUrl = `${base}/admin/`;
      const visitorUrl = `${base}/?p=visitor`;

      const [opacQr, adminQr, visitorQr] = await Promise.all([
        QRCode.toDataURL(opacUrl, { margin: 1, width: 176 }),
        QRCode.toDataURL(adminUrl, { margin: 1, width: 176 }),
        QRCode.toDataURL(visitorUrl, { margin: 1, width: 176 })
      ]);

      items.push({
        label: `${ipObj.name} (${ipObj.address})${ipObj.isWifi ? ' — WiFi' : ''}`,
        address: ipObj.address,
        opacUrl,
        adminUrl,
        visitorUrl,
        opacQr,
        adminQr,
        visitorQr
      });
    }

    return {
      lanAccessEnabled: Boolean(settings.lanAccessEnabled),
      lanAllowAdmin: Boolean(settings.lanAllowAdmin),
      port,
      interfaces: items
    };
  }

  _addWindowsFirewallRule() {
    return new Promise((resolve) => {
      const httpdPath = path.join(this.paths.apacheDir, 'bin', 'httpd.exe');
      const ruleName = 'SLiMS Desktop WiFi HTTP';
      const cmd = `netsh advfirewall firewall delete rule name="${ruleName}" >nul 2>&1 & netsh advfirewall firewall add rule name="${ruleName}" dir=in action=allow program="${httpdPath}" enable=yes profile=private,domain,public`;
      const psArgs = [
        '-NoProfile',
        '-Command',
        `Start-Process cmd.exe -Verb RunAs -Wait -WindowStyle Hidden -ArgumentList '/c ${cmd.replace(/'/g, "''")}'`
      ];

      execFile('powershell.exe', psArgs, { windowsHide: true }, (err) => {
        if (err) {
          resolve({ ok: false, message: 'Izin Administrator dibatalkan atau gagal dijalankan.' });
        } else {
          resolve({ ok: true, message: 'Aturan Windows Firewall untuk SLiMS Desktop berhasil ditambahkan!' });
        }
      });
    });
  }

  async openModal(parentWin) {
    this.registerIpc();

    if (this.modalWin && !this.modalWin.isDestroyed()) {
      this.modalWin.show();
      this.modalWin.focus();
      this.modalWin.webContents.send('lan:refresh');
      return this.modalWin;
    }

    const iconPath = path.join(this.paths.assetsRoot, 'icon.ico');
    const preloadPath = path.join(this.paths.tempDir, 'lan-modal-preload.js');
    const htmlPath = path.join(this.paths.tempDir, 'lan-modal.html');

    fs.writeFileSync(preloadPath, `'use strict';
const { contextBridge, ipcRenderer } = require('electron');
contextBridge.exposeInMainWorld('lanApi', {
  getState: () => ipcRenderer.invoke('lan:get-state'),
  copy: (text) => ipcRenderer.invoke('lan:copy', text),
  toggleEnabled: (val) => ipcRenderer.invoke('lan:toggle-enabled', val),
  toggleAdmin: (val) => ipcRenderer.invoke('lan:toggle-admin', val),
  allowFirewall: () => ipcRenderer.invoke('lan:allow-firewall'),
  onRefresh: (cb) => ipcRenderer.on('lan:refresh', () => cb())
});
`, 'utf8');

    fs.writeFileSync(htmlPath, this._renderHtml(), 'utf8');

    this.modalWin = new BrowserWindow({
      width: 820,
      height: 640,
      resizable: false,
      minimizable: false,
      maximizable: false,
      parent: parentWin && !parentWin.isDestroyed() ? parentWin : undefined,
      title: 'Akses WiFi / LAN & QR Code — SLiMS Desktop',
      backgroundColor: '#0f172a',
      autoHideMenuBar: true,
      icon: fs.existsSync(iconPath) ? iconPath : undefined,
      webPreferences: {
        preload: preloadPath,
        contextIsolation: true,
        nodeIntegration: false
      }
    });

    this.modalWin.setMenuBarVisibility(false);
    this.modalWin.on('closed', () => { this.modalWin = null; });
    await this.modalWin.loadFile(htmlPath);
    return this.modalWin;
  }

  refreshIfOpen() {
    if (this.modalWin && !this.modalWin.isDestroyed()) {
      this.modalWin.webContents.send('lan:refresh');
    }
  }

  _renderHtml() {
    return `<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8" />
<title>Akses WiFi / LAN & QR Code</title>
<style>
  * { box-sizing: border-box; margin: 0; padding: 0; }
  body {
    font-family: 'Segoe UI', system-ui, sans-serif;
    background: #0f172a;
    color: #f8fafc;
    padding: 20px 24px;
    user-select: none;
  }
  .top-bar {
    display: flex; align-items: center; justify-content: space-between;
    background: #1e293b; border: 1px solid #334155; border-radius: 12px;
    padding: 14px 18px; margin-bottom: 14px;
  }
  .status-group h2 { font-size: 16px; margin-bottom: 4px; display: flex; align-items: center; gap: 8px; }
  .badge {
    font-size: 11px; font-weight: 700; padding: 2px 9px; border-radius: 999px;
  }
  .badge.on { background: rgba(16, 185, 129, 0.2); color: #34d399; border: 1px solid #059669; }
  .badge.off { background: rgba(239, 68, 68, 0.2); color: #f87171; border: 1px solid #b91c1c; }
  .status-group p { font-size: 12px; color: #94a3b8; }
  .controls { display: flex; flex-direction: column; align-items: flex-end; gap: 8px; }
  .btn {
    cursor: pointer; border: none; border-radius: 8px; padding: 8px 14px;
    font-size: 12px; font-weight: 600; transition: opacity 0.15s;
  }
  .btn:hover { opacity: 0.9; }
  .btn-primary { background: #0ea5e9; color: #fff; }
  .btn-danger { background: #ef4444; color: #fff; }
  .btn-secondary { background: #334155; color: #e2e8f0; }
  .toolbar {
    display: flex; align-items: center; justify-content: space-between; gap: 12px;
    margin-bottom: 14px; font-size: 12px; color: #cbd5e1;
  }
  select {
    background: #1e293b; color: #f8fafc; border: 1px solid #475569;
    border-radius: 6px; padding: 6px 10px; font-size: 12px; min-width: 250px;
  }
  label.chk { display: flex; align-items: center; gap: 6px; cursor: pointer; }
  .cards {
    display: grid; grid-template-columns: repeat(3, 1fr); gap: 14px;
    margin-bottom: 14px;
  }
  .card {
    background: #1e293b; border: 1px solid #334155; border-radius: 12px;
    padding: 14px; display: flex; flex-direction: column; align-items: center; text-align: center;
  }
  .card.disabled { opacity: 0.42; }
  .card h3 { font-size: 13px; margin-bottom: 4px; color: #38bdf8; }
  .card .desc { font-size: 11px; color: #94a3b8; margin-bottom: 10px; min-height: 28px; }
  .qr-box {
    background: #fff; padding: 8px; border-radius: 10px; margin-bottom: 10px;
    width: 172px; height: 172px; display: flex; align-items: center; justify-content: center;
  }
  .qr-box img { width: 156px; height: 156px; }
  .url-box {
    width: 100%; background: #0f172a; border: 1px solid #334155; border-radius: 6px;
    padding: 6px 8px; font-family: Consolas, monospace; font-size: 11px;
    color: #e2e8f0; word-break: break-all; margin-bottom: 8px; user-select: text;
  }
  .footer {
    background: rgba(14, 165, 233, 0.1); border: 1px solid rgba(56, 189, 248, 0.25);
    border-radius: 10px; padding: 10px 14px; display: flex; align-items: center;
    justify-content: space-between; gap: 12px; font-size: 11.5px; color: #cbd5e1;
  }
  #toast {
    position: fixed; bottom: 14px; right: 18px; background: #10b981; color: #fff;
    padding: 7px 14px; border-radius: 8px; font-size: 12px; font-weight: 600;
    display: none; box-shadow: 0 6px 18px rgba(0,0,0,0.35);
  }
</style>
</head>
<body>
  <div class="top-bar">
    <div class="status-group">
      <h2>Mode Akses WiFi / LAN <span id="badge" class="badge off">NONAKTIF</span></h2>
      <p id="subtitle">Memuat informasi jaringan...</p>
    </div>
    <div class="controls">
      <button id="toggleBtn" class="btn btn-primary">Aktifkan Akses WiFi</button>
    </div>
  </div>

  <div class="toolbar">
    <div>
      Adaptor Jaringan:
      <select id="ipSelect"></select>
    </div>
    <label class="chk">
      <input type="checkbox" id="chkAdmin" checked />
      Izinkan buka <strong>/admin</strong> dari perangkat lain di WiFi
    </label>
  </div>

  <div id="cards" class="cards"></div>

  <div class="footer">
    <div>
      <strong>Tips Koneksi HP / Laptop Lain:</strong> Pastikan perangkat terhubung ke WiFi yang sama. Jika tidak bisa dibuka dari HP, klik tombol di kanan untuk mengizinkan port Apache di Windows Firewall, dan pastikan password <code>admin</code> sudah diganti jika membuka akses <code>/admin</code>.
    </div>
    <button id="fwBtn" class="btn btn-secondary" style="white-space:nowrap;">Izinkan di Windows Firewall</button>
  </div>

  <div id="toast">Tersalin!</div>

<script>
  let state = null;
  let selectedIdx = 0;

  function showToast(msg, isErr) {
    const t = document.getElementById('toast');
    t.textContent = msg;
    t.style.background = isErr ? '#ef4444' : '#10b981';
    t.style.display = 'block';
    clearTimeout(window.__toastTimer);
    window.__toastTimer = setTimeout(() => { t.style.display = 'none'; }, 2400);
  }

  function render() {
    if (!state) return;
    const badge = document.getElementById('badge');
    const toggleBtn = document.getElementById('toggleBtn');
    const subtitle = document.getElementById('subtitle');
    const chkAdmin = document.getElementById('chkAdmin');
    const select = document.getElementById('ipSelect');
    const cardsEl = document.getElementById('cards');

    chkAdmin.checked = state.lanAllowAdmin;

    if (state.lanAccessEnabled) {
      badge.textContent = 'AKTIF (Port ' + state.port + ')';
      badge.className = 'badge on';
      toggleBtn.textContent = 'Matikan Akses WiFi';
      toggleBtn.className = 'btn btn-danger';
      subtitle.textContent = 'Perangkat di jaringan WiFi/LAN yang sama dapat mengakses SLiMS melalui QR Code atau URL di bawah.';
    } else {
      badge.textContent = 'NONAKTIF (Hanya Lokal)';
      badge.className = 'badge off';
      toggleBtn.textContent = 'Aktifkan Akses WiFi Sekarang';
      toggleBtn.className = 'btn btn-primary';
      subtitle.textContent = 'Saat ini SLiMS hanya bisa diakses di komputer ini (127.0.0.1). Aktifkan untuk membuka akses WiFi.';
    }

    select.innerHTML = '';
    if (!state.interfaces.length) {
      const opt = document.createElement('option');
      opt.textContent = 'Tidak ada WiFi / LAN aktif terdeteksi';
      select.appendChild(opt);
      cardsEl.innerHTML = '<div style="grid-column:1/-1;text-align:center;padding:48px;color:#94a3b8;">Hubungkan komputer ke jaringan WiFi atau kabel LAN terlebih dahulu.</div>';
      return;
    }

    if (selectedIdx >= state.interfaces.length) selectedIdx = 0;
    state.interfaces.forEach((item, idx) => {
      const opt = document.createElement('option');
      opt.value = String(idx);
      opt.textContent = item.label;
      if (idx === selectedIdx) opt.selected = true;
      select.appendChild(opt);
    });

    const cur = state.interfaces[selectedIdx];
    const items = [
      { title: '1. Katalog OPAC', desc: 'Pencarian buku, baca PDF & Member Area', url: cur.opacUrl, qr: cur.opacQr, enabled: state.lanAccessEnabled },
      { title: '2. Dashboard Admin', desc: state.lanAllowAdmin ? 'Halaman Pustakawan (/admin)' : 'Terkunci hanya di PC utama', url: cur.adminUrl, qr: cur.adminQr, enabled: state.lanAccessEnabled && state.lanAllowAdmin },
      { title: '3. Buku Tamu', desc: 'Layar absensi pengunjung (?p=visitor)', url: cur.visitorUrl, qr: cur.visitorQr, enabled: state.lanAccessEnabled }
    ];

    cardsEl.innerHTML = '';
    items.forEach((c) => {
      const div = document.createElement('div');
      div.className = 'card' + (c.enabled ? '' : ' disabled');
      div.innerHTML =
        '<h3>' + c.title + '</h3>' +
        '<div class="desc">' + c.desc + '</div>' +
        '<div class="qr-box"><img src="' + c.qr + '" alt="QR" /></div>' +
        '<div class="url-box">' + c.url + '</div>' +
        '<button class="btn btn-secondary" style="width:100%;">Salin Link</button>';
      div.querySelector('button').addEventListener('click', async () => {
        await window.lanApi.copy(c.url);
        showToast('Link berhasil disalin: ' + c.url);
      });
      cardsEl.appendChild(div);
    });
  }

  async function load() {
    state = await window.lanApi.getState();
    render();
  }

  document.getElementById('ipSelect').addEventListener('change', (e) => {
    selectedIdx = parseInt(e.target.value, 10) || 0;
    render();
  });

  document.getElementById('toggleBtn').addEventListener('click', async () => {
    const btn = document.getElementById('toggleBtn');
    btn.disabled = true;
    btn.textContent = 'Menyesuaikan Apache...';
    state = await window.lanApi.toggleEnabled(!state.lanAccessEnabled);
    btn.disabled = false;
    render();
    showToast(state.lanAccessEnabled ? 'Akses WiFi diaktifkan!' : 'Akses WiFi dimatikan.');
  });

  document.getElementById('chkAdmin').addEventListener('change', async (e) => {
    state = await window.lanApi.toggleAdmin(e.target.checked);
    render();
    showToast(state.lanAllowAdmin ? 'Akses /admin via WiFi diizinkan' : 'Akses /admin dikunci lokal');
  });

  document.getElementById('fwBtn').addEventListener('click', async () => {
    const res = await window.lanApi.allowFirewall();
    showToast(res.message, !res.ok);
  });

  window.lanApi.onRefresh(load);
  load();
</script>
</body>
</html>`;
  }
}

module.exports = {
  LanInfoService,
  getLanIpv4Candidates
};
