# KasFlow 💚

**Aplikasi pencatatan keuangan pribadi berbasis PHP** dengan fitur scan nota otomatis (OCR), dashboard interaktif, analisis pengeluaran, dan manajemen anggaran bulanan.

---

## Fitur Utama

- **📸 Scan Nota OCR** — Upload foto struk belanja, Tesseract.js membaca teks secara otomatis di browser (tidak ada data yang dikirim ke server eksternal)
- **📊 Dashboard** — Saldo, pemasukan & pengeluaran bulan ini, tren 6 bulan, distribusi kategori
- **📋 Manajemen Transaksi** — Tambah, edit, hapus transaksi; filter berdasarkan kategori, tipe, bulan, atau pencarian teks
- **📈 Analisis** — Tren 12 bulan, top kategori pengeluaran, top toko, insight otomatis
- **🎯 Anggaran** — Set batas pengeluaran per kategori per bulan dengan progress bar real-time
- **🌙 Tema Glass Console** — Glassmorphism dark-mode dengan accent hijau emerald

---

## Teknologi

| Layer | Teknologi |
|---|---|
| Backend | PHP (prosedural, tanpa framework) |
| Database | MySQL / MariaDB via MySQLi |
| Frontend | Vanilla JS + CSS kustom (tanpa Bootstrap/Tailwind) |
| OCR | [Tesseract.js](https://github.com/naptha/tesseract.js) — dijalankan sepenuhnya di browser |
| Font | Google Fonts: Inter, Space Grotesk, JetBrains Mono |
| Chart | SVG yang di-generate server-side (PHP) — tanpa library JS chart |
| Auth | Session PHP (`$_SESSION`) + `password_hash` / `password_verify` |

---

## Persyaratan

- **XAMPP** (atau stack PHP serupa) dengan:
  - PHP ≥ 7.4
  - MySQL / MariaDB
  - Apache dengan `mod_rewrite` aktif
- Browser modern (Chrome, Edge, Firefox)
- Koneksi internet saat pertama kali menggunakan fitur Scan Nota (untuk mengunduh model Tesseract.js — ±10 MB, lalu di-cache browser)

---

## Instalasi

### 1. Import Database

Buka **phpMyAdmin** → pilih tab **SQL** → paste dan jalankan isi file `database.sql`.

Atau via command line:

```bash
mysql -u root -p < database.sql
```

### 2. Salin Folder ke XAMPP

```
C:\xampp\htdocs\kasflow\
```

Pastikan struktur foldernya seperti ini:

```
kasflow/
├── assets/
│   ├── css/style.css
│   └── js/app.js
├── config/
│   └── database.php
├── includes/
│   ├── functions.php
│   ├── header.php
│   └── footer.php
├── database.sql
├── index.php
├── login.php
├── logout.php
├── dashboard.php
├── transactions.php
├── transaction_form.php
├── transaction_delete.php
├── scan.php
├── analisis.php
├── anggaran.php
└── profile.php
```

### 3. Konfigurasi Database

Buka `config/database.php` dan sesuaikan jika perlu:

```php
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');        // isi password MySQL kamu
define('DB_NAME', 'kasflow');
define('BASE_URL', '/kasflow/');
```

### 4. Jalankan Aplikasi

Pastikan Apache & MySQL di XAMPP sudah berjalan, lalu buka:

```
http://localhost/kasflow/
```

---

## Akun Demo

| Field | Value |
|---|---|
| Email | `manuel@kasflow.id` |
| Password | `kasflow123` |

---

## Struktur File

```
config/
  database.php          # Koneksi DB (singleton getConnection())

includes/
  functions.php         # Helper: auth, format Rupiah, flash, SVG chart, query
  header.php            # Layout shell: sidebar, topbar, mobile nav
  footer.php            # Penutup HTML + modal konfirmasi global

assets/
  css/style.css         # Tema Glass Console (glassmorphism hijau)
  js/app.js             # Sidebar off-canvas, ripple, modal, OCR, counter animasi

index.php               # Redirect otomatis ke dashboard / login
login.php               # Halaman login
logout.php              # Hancurkan sesi, redirect ke login
dashboard.php           # Ringkasan keuangan + chart + transaksi terbaru
transactions.php        # Daftar transaksi (paginated, filter, hapus)
transaction_form.php    # Form tambah / edit transaksi + item belanja
transaction_delete.php  # Handler POST hapus transaksi
scan.php                # Upload nota → OCR Tesseract.js → form verifikasi
analisis.php            # Analisis mendalam + tren + insight otomatis
anggaran.php            # Set & monitor anggaran per kategori per bulan
profile.php             # Edit nama & password
```

---

## Kategori Transaksi

| ID | Label |
|---|---|
| `makanan` | 🍜 Makanan & Minuman |
| `belanja` | 🛒 Belanja |
| `transportasi` | 🚗 Transportasi |
| `kesehatan` | 💊 Kesehatan |
| `hiburan` | 🎮 Hiburan |
| `pendidikan` | 📚 Pendidikan |
| `tagihan` | 🧾 Tagihan & Utilitas |
| `fashion` | 👗 Fashion |
| `rumah` | 🏠 Rumah & Perabot |
| `lainnya` | 📦 Lainnya |

---

## Cara Menggunakan Scan Nota

1. Buka halaman **Scan Nota** dari sidebar
2. Klik area upload atau seret foto nota ke dalamnya (bisa juga langsung kamera di HP)
3. Tesseract.js akan membaca teks — progress ditampilkan di layar
4. Form verifikasi muncul otomatis dengan hasil parsing (tanggal, nama toko, total, kategori)
5. Koreksi jika ada yang kurang tepat, lalu klik **Simpan Transaksi**

> **Tips:** Hasil OCR paling akurat dengan foto tegak lurus, pencahayaan merata, dan teks tidak buram.

---

## Catatan Keamanan

Aplikasi ini dirancang untuk penggunaan **lokal / personal** di XAMPP. Sebelum deploy ke server publik, lakukan:

- Ganti password default akun demo
- Set `display_errors = Off` di `php.ini`
- Gunakan HTTPS
- Tambahkan CSRF token pada semua form POST
- Batasi akses database hanya dari localhost

---

## Lisensi

Dibuat untuk keperluan pribadi. Bebas dimodifikasi sesuai kebutuhan.
