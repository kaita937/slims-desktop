# SLiMS Desktop (SLiMS 9 Bulian)

Aplikasi desktop mandiri **SLiMS (Senayan Library Management System) 9 Bulian** untuk Windows. Tinggal install atau ekstrak dan langsung pakai **tanpa perlu menginstal XAMPP, Laragon, PHP, ataupun MySQL/MariaDB secara terpisah**.

---

## Download (Windows 64-bit)

Silakan unduh versi terbaru melalui halaman **[GitHub Releases (Latest)](https://github.com/kaita937/slims-desktop/releases/latest)**:

| Pilihan Paket | Keterangan |
| :--- | :--- |
| **Installer Windows (`.exe` — Rekomendasi)** | Instalasi sekali klik dengan shortcut Desktop & Start Menu, mendukung **Auto-Update otomatis**. Data tersimpan aman di `%LOCALAPPDATA%\SLiMS-Desktop`. |
| **Versi Portable (`.zip` — Flashdisk / Tanpa Install)** | Ekstrak lalu jalankan `SLiMS Desktop.exe`, mendukung **Auto-Update Portable** tanpa menghapus folder `./data`. |

> [!NOTE]
> Saat menjalankan aplikasi pertama kali, muncul peringatan Windows SmartScreen adalah hal wajar untuk aplikasi tanpa sertifikat berbayar. Klik **More info** → **Run anyway**.

---

## Fitur Unggulan SLiMS Desktop

1. **Mode Akses WiFi / LAN + QR Code (`Ctrl + Shift + W`)**:
   - Aktifkan dari menu **Mode & Jendela → Izinkan Akses via WiFi / LAN**.
   - HP, tablet, atau laptop lain di satu jaringan WiFi dapat langsung memindai **QR Code** untuk membuka **Katalog OPAC**, **Dashboard Pustakawan (`/admin`)**, maupun **Buku Tamu (`?p=visitor`)** pada port `8089`.
   - Tersedia juga opsi checkbox apabila pustakawan ingin mengunci `/admin` hanya untuk PC utama saja.
2. **Koneksi Internet & Copy Cataloguing Penuh**:
   - Sudah membundel sertifikat SSL (`cacert.pem`) dan paket PEAR `File_MARC` murni sehingga **MARC Import/Export**, **MARC SRU**, **Z39.50 SRU (Library of Congress)**, **P2P SLiMS**, dan unduh sampul buku via URL `https://` langsung berfungsi.
3. **Auto-Update Aplikasi & Migrasi Database Otomatis**:
   - Mengecek versi baru dari GitHub Releases secara otomatis saat online (atau manual lewat **Data & Pemeliharaan → Cek Pembaruan Aplikasi...**), baik untuk pengguna **Installer `.exe`** maupun **Portable `.zip`**, tanpa menghapus koleksi/database yang sudah ada.
4. **Backup & Restore 1-Klik (`Ctrl + Shift + B`)**:
   - Mencadangkan seluruh database SQL beserta sampul buku, foto anggota, dan PDF repository ke satu file `.zip`.
5. **Uninstall Aman dari Dalam Aplikasi**:
   - Tersedia di menu **Data & Pemeliharaan → Uninstall / Hapus Aplikasi SLiMS Desktop...** (mendukung versi Installer `.exe` maupun Portable `.zip`) dengan pilihan **Simpan Data Perpustakaan** atau **Uninstall Bersih + Buat Backup `.zip` terlebih dahulu**.

---

## Login Awal & Pintasan Penting

- **Username awal**: `admin`
- **Password awal**: `admin` *(segera ganti di menu **System → System Users**, terutama sebelum membuka akses `/admin` di WiFi)*

### Pintasan Keyboard
- **`Ctrl + 1`** — Fokus ke **Dashboard Pustakawan (Admin)**
- **`Ctrl + 2`** — Buka jendela terpisah **OPAC (Katalog Pencarian)**
- **`Ctrl + 3`** — Buka jendela terpisah **Buku Tamu (Visitor Counter)** *(tekan `F11` untuk layar penuh)*
- **`Ctrl + Shift + W`** — Buka panel **Akses WiFi / LAN & QR Code**
- **`Ctrl + Shift + B`** — **Backup Data Perpustakaan (`.zip`)**
- **`Ctrl + P`** — Cetak halaman / kartu anggota / barcode / struk transaksi

---

## Rilis Versi Baru Otomatis (Pengembang)

Repository ini dilengkapi **GitHub Actions** ([release.yml](.github/workflows/release.yml)). Setiap selesai menambahkan fitur baru, cukup jalankan:

```powershell
cd desktop
npm run release -- 9.8.2 "Deskripsi fitur baru"
```

GitHub Actions akan otomatis menjalankan *smoke test* 9 tahap, membangun Installer `.exe`, `latest.yml`, dan Portable `.zip`, lalu menerbitkannya ke halaman **GitHub Releases** sehingga aplikasi pengguna langsung mendeteksi pembaruan.

---

## Lisensi
Berdasarkan **SLiMS 9 Bulian** oleh SLiMS Developer Community, dirilis di bawah lisensi **GNU General Public License v3 (GPL-3.0)** ([LICENSE](LICENSE)).
