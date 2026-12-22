# SLiMS Desktop (SLiMS 9 Bulian v9.8.0)

Aplikasi desktop mandiri **SLiMS (Senayan Library Management System) 9 Bulian v9.8.0** untuk Windows. Tinggal install atau ekstrak dan langsung pakai **tanpa perlu menginstal XAMPP, Laragon, PHP, ataupun MySQL/MariaDB secara terpisah**.

---

## Download (Windows 64-bit)

Silakan unduh versi siap pakai melalui halaman **[GitHub Releases (Latest)](https://github.com/kaita937/slims-desktop/releases/latest)**:

| Pilihan Paket | Link Download Langsung | Keterangan |
| :--- | :--- | :--- |
| **Installer Windows (Rekomendasi)** | [Download SLiMS.Desktop.Setup.9.8.0.exe](https://github.com/kaita937/slims-desktop/releases/latest/download/SLiMS.Desktop.Setup.9.8.0.exe) | Instalasi sekali klik dengan shortcut Desktop & Start Menu (`181,8 MB`). Data tersimpan aman di `%LOCALAPPDATA%\SLiMS-Desktop`. |
| **Versi Portable (Flashdisk / Tanpa Install)** | [Download SLiMS.Desktop-9.8.0-win.zip](https://github.com/kaita937/slims-desktop/releases/latest/download/SLiMS.Desktop-9.8.0-win.zip) | Ekstrak lalu jalankan `SLiMS Desktop.exe` (`232,8 MB`). Data tersimpan di folder `./data` di samping `.exe`. |

> [!NOTE]
> Saat menjalankan aplikasi pertama kali, muncul peringatan Windows SmartScreen adalah hal wajar untuk aplikasi tanpa sertifikat berbayar. Klik **More info** → **Run anyway**.

---

## Login Awal & Pintasan Penting

Saat pertama kali dijalankan, aplikasi otomatis membuat database lokal yang bersih (`127.0.0.1` pada port dinamis agar tidak bentrok dengan server lokal lain):

- **Username awal**: `admin`
- **Password awal**: `admin` *(segera ganti di menu **System → System Users** setelah login)*

### Pintasan Keyboard & Menu Desktop
- **`Ctrl + 1`** — Fokus ke **Dashboard Pustakawan (Admin)**
- **`Ctrl + 2`** — Buka jendela terpisah **OPAC (Katalog Pencarian)** *(sesi login terisolasi dari Admin)*
- **`Ctrl + 3`** — Buka jendela terpisah **Buku Tamu (Visitor Counter)** *(tekan `F11` untuk layar penuh)*
- **`Ctrl + Shift + B`** — **Backup Data Perpustakaan (`.zip`)** berisi dump SQL + seluruh sampul buku, foto anggota, dan lampiran repository
- **`Ctrl + P`** — Cetak halaman / kartu anggota / barcode / struk transaksi

---

## Arsitektur Teknis
- **Desktop Shell**: Electron (`desktop/`) dengan pemisahan folder program (*read-only*) dan folder data pengguna (*mutable*).
- **Web & PHP Engine**: Apache 2.4 (`mpm_winnt`) + PHP 8.3 Thread-Safe berjalan tersembunyi di `127.0.0.1`.
- **Database**: MariaDB 10.11 Portable berjalan tersembunyi di `127.0.0.1`.
- **Kompatibilitas Web Klasik**: Perubahan core SLiMS hanya aktif saat environment `SLIMS_DESKTOP=1` dikirim oleh aplikasi desktop, sehingga tetap bisa berjalan normal di Laragon/Apache/Docker.

---

## Build dari Source Code (Pengembang)

Prasyarat di Windows: **Node.js 20+** dan **PHP 8.3 Thread-Safe + Apache 2.4** (default diarahkan ke `C:\laragon\bin`, dapat diubah lewat parameter skrip `prepare-runtime.ps1`).

```powershell
# 1. Masuk ke folder desktop
cd desktop

# 2. Instal dependensi Electron
npm install

# 3. Buat ikon & siapkan runtime Apache + PHP 8.3 + MariaDB 10.11
npm run prepare:icon
npm run prepare:runtime

# 4. Uji otomatis (inisialisasi DB, login, OPAC, visitor, thumbnail, backup)
npm run test:smoke

# 5. Jalankan langsung atau build Installer .exe & Portable .zip
npm start
npm run dist
```

---

## Lisensi
Berdasarkan **SLiMS 9 Bulian (`v9.8.0`)** oleh SLiMS Developer Community, dirilis di bawah lisensi **GNU General Public License v3 (GPL-3.0)** ([LICENSE](LICENSE)).
