<div align="center">

# BRINGIT

**Platform Pencarian Lawan Sparring, Peringkat ELO, dan Pemesanan Wasit & Fotografer untuk Tim Olahraga Amatir**

[![Live Demo](https://img.shields.io/badge/Live%20Demo-bringit--phi.vercel.app-000000?logo=vercel&logoColor=white)](https://bringit-phi.vercel.app)
[![API Status](https://img.shields.io/badge/API-Railway-0B0D0E?logo=railway&logoColor=white)](https://api-production-b3833395.up.railway.app/api/health)
[![Tests Passing](https://img.shields.io/badge/Tests-779%20Passing%20(100%25)-brightgreen.svg)](#-pengujian--quality-assurance)
[![React](https://img.shields.io/badge/React-18-61DAFB?logo=react&logoColor=black)](https://react.dev)
[![Vite](https://img.shields.io/badge/Vite-5-646CFF?logo=vite&logoColor=white)](https://vitejs.dev)
[![Tailwind CSS](https://img.shields.io/badge/Tailwind%20CSS-3-06B6D4?logo=tailwindcss&logoColor=white)](https://tailwindcss.com)
[![PHP](https://img.shields.io/badge/PHP-8.3-777BB4?logo=php&logoColor=white)](https://www.php.net)
[![MySQL](https://img.shields.io/badge/MySQL-8-4479A1?logo=mysql&logoColor=white)](https://www.mysql.com)
[![scikit-learn](https://img.shields.io/badge/scikit--learn-Logistic%20Regression-F7931E?logo=scikitlearn&logoColor=white)](ml/README.md)
[![Midtrans](https://img.shields.io/badge/Midtrans-Snap%20Sandbox-002855)](https://midtrans.com)

<p align="center">
  <a href="#-apa-itu-bringit">Ringkasan</a> •
  <a href="#-fitur-utama">Fitur</a> •
  <a href="#-arsitektur-sistem">Arsitektur</a> •
  <a href="#-akses-aplikasi">Akses Aplikasi</a> •
  <a href="#-pengujian--quality-assurance">Pengujian</a> •
  <a href="#-dokumentasi">Dokumentasi</a> •
  <a href="#-deployment">Deployment</a>
</p>

</div>

---

## ⚽ Apa itu BRINGIT?

**BRINGIT** adalah aplikasi web untuk membantu tim olahraga amatir mencari lawan sparring di kota yang sama, mengelola pertandingan dan peringkat ELO Premium, serta memesan jasa wasit dan fotografer. Aplikasi mengikuti cakupan dokumen **SRS/SDD BRINGIT v1.0**.

Tim amatir biasanya mencari lawan lewat grup chat: tidak jelas levelnya, jadwal sering bentrok, dan hasil pertandingan tidak tercatat. BRINGIT merapikan seluruh alurnya:

1. **Tim mendaftar** lalu diverifikasi (email + admin), dengan nomor HP yang unik.
2. **Mencari lawan** di kota dan cabang yang sama, diurutkan oleh **AI rekomendasi** yang memberi skor kecocokan, alasan, dan peluang menang.
3. **Mengirim undangan sparring**, menyepakati jadwal, lalu bertanding.
4. **Melaporkan skor**; hasil resmi setelah kedua tim mengonfirmasi, skor berbeda diteruskan menjadi sengketa ke admin.
5. **Peringkat ELO** diperbarui otomatis untuk tim Premium.
6. **Memesan wasit atau fotografer** terverifikasi dan membayar lewat **Midtrans Snap Sandbox**.

---

## ✨ Fitur Utama

### 👥 Akun & Keamanan
- **Empat peran**: tim, wasit, fotografer, dan admin, dengan pembatasan akses berbasis peran (JWT).
- **Nomor HP unik**: `0812…`, `+62 812…`, `0062 812…`, dan `62812…` dianggap nomor yang sama, baik saat daftar maupun saat mengubah akun.
- **Lupa kata sandi dengan kode 6 digit** lewat email: berlaku 15 menit, batal setelah 5 kali salah, dan bisa dikirim ulang.
- **Pengamanan**: rate limit, penguncian login per IP, validasi logo, dan Content-Security-Policy.

### 🤝 Matchmaking & Pertandingan
- **Pencarian lawan**, undangan masuk/terkirim, konfirmasi dan perubahan jadwal, serta kontak WhatsApp lawan pada pertandingan aktif.
- **Hasil pertandingan** dengan konfirmasi dua pihak, sengketa ke admin, pengingat H-1, dan notifikasi.
- **Peringkat ELO per cabang** (K = 32) khusus tim Premium, lengkap dengan leaderboard.

### 🤖 AI Rekomendasi Lawan (FR-28)
- **Model Logistic Regression** (ROC-AUC 0,811) memberi skor kecocokan dan alasan untuk setiap kandidat lawan. Lihat [ml/README.md](ml/README.md).
- **Peluang menang** (ELO expected score) tim Anda melawan setiap kandidat, tampil di detail lawan.
- **Rekomendasi lawan minggu ini** di dashboard tim: 3 lawan terbaik di kota dan cabang utama tim (skor AI ≥ 50); notifikasi rekomendasi dibuat paling banyak sekali per 7 hari.

### 📸 Jasa Wasit & Fotografer
- **Pencarian penyedia** berdasarkan kota, cabang, dan tanggal; wasit hanya tampil bila spesialisasinya cocok.
- **Slot jadwal, booking, ulasan**, dan ringkasan pendapatan penyedia.
- **Verifikasi dokumen** (sertifikat/portofolio PDF/JPG/PNG maksimal 5 MB) oleh admin.

### 💳 Premium & Pembayaran
- **Paket Premium** dan booking jasa dibayar lewat **Midtrans Snap Sandbox** (tidak memindahkan dana sungguhan).
- Status transaksi disegarkan dari Midtrans saat pengguna kembali. Jika sesi Snap kedaluwarsa sebelum transaksi dimulai, pengguna dapat memilih **Buka ulang checkout**; QRIS yang kedaluwarsa disinkronkan sebagai gagal.
- QRIS Sandbox diuji melalui simulator Midtrans; jangan membayar QR Sandbox dengan aplikasi bank/dompet produksi.

### 🔐 Administrasi
- Verifikasi akun, moderasi konten dan laporan, penanganan sengketa, pengelolaan paket/komisi/cabang olahraga, transaksi, dan permintaan privasi.
- Halaman **Model AI matchmaking** menampilkan versi model, metrik, dan bobot fitur.

---

## 🧱 Arsitektur Sistem

Frontend dilayani CDN Vercel, sedangkan REST API PHP dan database MySQL berjalan di Railway.

```
                         ┌───────────────────────────────┐
                         │           Browser             │
                         │  React 18 · Vite · Tailwind   │
                         │      (Vercel, SPA + CDN)      │
                         └───────────────┬───────────────┘
                                         │ HTTPS · REST JSON · JWT
                                         ▼
┌────────────────────────────────────────────────────────────────────────┐
│                 REST API PHP 8.3 + Apache (Railway)                    │
│  - Auth, rate limit, CSP     - Matchmaking + MatchRecommender (AI)     │
│  - Pertandingan & ELO        - Booking, pembayaran, admin, privasi     │
└──────────┬──────────────────────────┬──────────────────────┬───────────┘
           │                          │                      │
           ▼                          ▼                      ▼
  ┌─────────────────┐       ┌──────────────────┐    ┌──────────────────┐
  │    MySQL 8      │       │  Midtrans Snap   │    │   Brevo (email)  │
  │   (Railway)     │       │    (Sandbox)     │    │ verifikasi, kode │
  └────────▲────────┘       └──────────────────┘    └──────────────────┘
           │
  ┌────────┴──────────────────────────────┐   ┌──────────────────────────┐
  │      Railway Cron (setiap jam)        │   │ ml/train.ipynb           │
  │ deadline, pengingat, cleanup, backup  │   │ → matchmaking_model.json │
  └───────────────────────────────────────┘   └──────────────────────────┘
```

| Lapisan | Teknologi |
|---|---|
| Frontend | React 18, Vite 5, Tailwind CSS 3, React Router |
| Backend | PHP 8.3 tanpa framework, REST API, PDO |
| Database | MySQL 8 |
| AI | scikit-learn (training), inferensi Logistic Regression langsung di PHP |
| Pembayaran | Midtrans Snap Sandbox |
| Email | Brevo (API HTTPS) |
| Hosting | Vercel (frontend), Railway (API, MySQL, cron) |

---

## 🚀 Akses Aplikasi

BRINGIT sudah dideploy dan dapat langsung dibuka di browser, tanpa instalasi.

| Bagian | URL |
|---|---|
| 🌐 **Aplikasi web** (Vercel) | **[bringit-phi.vercel.app](https://bringit-phi.vercel.app)** |
| ⚙️ REST API (Railway) | https://api-production-b3833395.up.railway.app/api |
| 💚 Status API | https://api-production-b3833395.up.railway.app/api/health |

> [!TIP]
> Akun tim demo (108 tim terverifikasi, kata sandi `bringit123`) tercantum di **[AKUN-DUMMY-DEMO.md](AKUN-DUMMY-DEMO.md)**. Akun baru juga bisa dibuat lewat halaman **Daftar**.

### Struktur Repositori

```
BRINGIT/
├── bringit-frontend/      React + Vite (di-deploy ke Vercel)          → bringit-frontend/README.md
├── bringit-backend/       REST API PHP + MySQL (di-deploy ke Railway)  → bringit-backend/README.md
├── ml/                    dataset, notebook training, model AI         → ml/README.md
├── test-results/          hasil mentah pengujian (sebelum & sesudah perbaikan)
├── qa-progress85/         hasil QA progres 85% (fixture, performa, screenshot)
├── LAPORAN-PENGUJIAN.md   laporan pengujian lengkap
└── AKUN-DUMMY-DEMO.md     daftar akun tim demo
```

---

## 🧪 Pengujian & Quality Assurance

BRINGIT diuji dengan 7 suite otomatis: **779 kasus**, ditambah **1.872 permintaan fuzzing** dan lebih dari **10.000 input acak**. Pengujian menemukan **12 bug** (7 backend, 5 frontend) yang semuanya sudah diperbaiki.

| Suite | Cakupan | Kasus | Hasil |
|---|---|---:|---:|
| White box backend | Unit PHP: basis path & cabang (JWT, validasi, rate limit, AI, kode reset) | 74 | ✅ 74/74 |
| Edge unit backend | Nilai ekstrem, tipe salah, uji properti pada ribuan input acak | 143 | ✅ 143/143 |
| Black box API | REST API per use case: EP, BVA, state transition, decision table | 99 | ✅ 99/99 |
| Edge API | Protokol, token, hak akses, fuzzing body/path/query, race, latensi | 314 | ✅ 314/314 |
| White box frontend | Rumus ELO & kesetaraan modul AI JS dengan PHP | 35 | ✅ 35/35 |
| Edge frontend | Pustaka format/ELO, AI mock, kesetaraan JS = PHP, mock API | 92 | ✅ 92/92 |
| Black box UI | Browser sungguhan (agent-browser): login, cari lawan, reset sandi, XSS, layar 375 px | 22 | ✅ 22/22 |
| **Total** | | **779** | ✅ **779/779** |

Rincian kasus, bug, dan perbaikannya ada di **[LAPORAN-PENGUJIAN.md](LAPORAN-PENGUJIAN.md)**.

### Menjalankan Pengujian

> [!IMPORTANT]
> Pengujian dijalankan pada server dan database uji terpisah (`bringit_test`, hasil migrate + `seed.php` + `seed_progress50_demo.php`), **bukan** pada aplikasi production, karena suite API membuat data uji.

```bash
# Backend (PHP)
TEST_DB=bringit_test php bringit-backend/tests/whitebox.php
TEST_DB=bringit_test php bringit-backend/tests/edge_unit.php hasil.json

# REST API (Python)
MYSQL_BIN=mysql python bringit-backend/tests/blackbox_api.py <URL-API-uji>
python bringit-backend/tests/edge_api.py <URL-API-uji> hasil.json

# Frontend (Node.js)
cd bringit-frontend
PHP_BIN=php node tests/run-whitebox.mjs
PHP_BIN=php node tests/run.mjs edge.test.mjs hasil.json

# UI (agent-browser)
bash bringit-frontend/tests/ui_blackbox.sh <URL-web-uji>
```

Laporan disusun ulang dari berkas hasil di `test-results/sebelum` dan `test-results/sesudah`:

```bash
python bringit-backend/tests/build_report.py test-results LAPORAN-PENGUJIAN.md
```

---

## 📖 Dokumentasi

- ⚙️ **[README Backend](bringit-backend/README.md)**: aturan akun, rekomendasi lawan, Midtrans Sandbox, scheduler, pengujian, dan struktur folder.
- 🎨 **[README Frontend](bringit-frontend/README.md)**: struktur UI, pemetaan desain ke halaman dan kebutuhan, serta kontrak API.
- 🤖 **[README ML](ml/README.md)**: dataset, training, perbandingan algoritma, dan model AI matchmaking.
- 🧪 **[Laporan Pengujian](LAPORAN-PENGUJIAN.md)**: 779 kasus uji, 12 bug, dan perbaikannya.
- 👥 **[Akun Dummy Demo](AKUN-DUMMY-DEMO.md)**: 108 akun tim untuk mencoba aplikasi.
- 📋 Dokumen SRS/SDD lengkap dikelola terpisah dan tidak disertakan dalam repositori ini.

> [!NOTE]
> Uji performa yang tercatat menggunakan dataset uji 50 tim; itu bukan bukti kapasitas produksi atau uptime berkelanjutan. Naskah legal resmi dan kebijakan retensi organisasi tetap perlu ditetapkan.

---

## 📦 Deployment

<details>
<summary><b>Panduan deploy ke Railway (backend + MySQL + cron) dan Vercel (frontend)</b></summary>

Backend PHP dan database MySQL berjalan di **Railway**, frontend React di **Vercel**. Anda tidak perlu memasang Docker: Railway membangun backend dari `bringit-backend/Dockerfile` di servernya sendiri (PHP 8.3 + Apache, port `$PORT`, migration otomatis).

| Bagian | Platform | Folder repo |
|---|---|---|
| Database MySQL | Railway (layanan MySQL) | — |
| Backend PHP (API) | Railway (Dockerfile) | `bringit-backend` |
| Scheduler (deadline, pengingat, cleanup) | Railway Cron (Dockerfile sama) | `bringit-backend` |
| Frontend React | Vercel | `bringit-frontend` |

Pembayaran tetap Midtrans **Sandbox**. Siapkan: akun GitHub (repo ini), akun Railway, akun Vercel, Gmail + App Password (SMTP), dan Server Key Midtrans dari dashboard mode **Sandbox** (`SB-Mid-server-...` atau `Mid-server-...` pada akun baru).

#### 1. Railway — database

1. Railway → **New Project** → **Deploy from GitHub repo** → pilih repo BRINGIT. (Layanan pertama ini nanti dipakai sebagai backend.)
2. Di project yang sama: **+ Create** → **Database** → **MySQL**. Biarkan nama layanannya `MySQL`.

Tabel tidak perlu diimpor manual: saat backend pertama kali start, `bin/migrate.php` mengimpor `schema.sql` ke database kosong lalu menerapkan migration 001–016.

#### 2. Railway — backend API

Buka layanan backend (dari repo) → **Settings**:

- **Root Directory**: `bringit-backend` (Railway otomatis memakai `Dockerfile` di folder itu).
- **Healthcheck Path**: `/api/health`.
- **Networking** → **Generate Domain**. Catat URL-nya, misalnya `https://bringit-api.up.railway.app`.

Tab **Variables** (format `${{MySQL.X}}` adalah referensi otomatis ke layanan MySQL):

```
APP_ENV=production
APP_DEBUG=0
RUN_MIGRATIONS_ON_START=1
DB_HOST=${{MySQL.MYSQLHOST}}
DB_PORT=${{MySQL.MYSQLPORT}}
DB_NAME=${{MySQL.MYSQLDATABASE}}
DB_USER=${{MySQL.MYSQLUSER}}
DB_PASSWORD=${{MySQL.MYSQLPASSWORD}}
JWT_SECRET=<64+ karakter acak>
CORS_ORIGIN=https://<nama-proyek>.vercel.app
FRONTEND_URL=https://<nama-proyek>.vercel.app
PAYMENT_MODE=sandbox
MIDTRANS_SERVER_KEY=SB-Mid-server-...
MIDTRANS_NOTIFICATION_URL=https://<domain-railway-backend>/api/payments/midtrans/notification
MAIL_HOST=smtp.gmail.com
MAIL_PORT=587
MAIL_ENCRYPTION=tls
MAIL_USERNAME=<gmail Anda>
MAIL_PASSWORD=<App Password Gmail>
MAIL_FROM_EMAIL=<gmail Anda>
MAIL_FROM_NAME=BRINGIT
```

`JWT_SECRET` dapat dibuat dengan `openssl rand -hex 32` (Git Bash). URL Vercel baru diketahui di langkah 4; isi sementara lalu perbarui setelahnya (backend menolak start bila `CORS_ORIGIN`/`FRONTEND_URL` bukan `https://`).

Setelah deploy, buka `https://<domain-railway-backend>/api/health` — harus merespons OK. Log deploy pertama menampilkan `Skema dasar (schema.sql) diimpor` dan `16 migration diterapkan`.

**Email di Railway:** paket Railway tertentu memblokir SMTP keluar (Gmail gagal dengan "Tidak dapat terhubung ke server SMTP"). Gunakan `MAIL_DRIVER`:

- `MAIL_DRIVER=log` — email (termasuk link verifikasi dan kode reset sandi) ditulis ke log Railway (Deploy Logs, cari `BRINGIT MAIL`). Tanpa layanan email; cocok untuk demo.
- `MAIL_DRIVER=brevo` + `BREVO_API_KEY` — kirim lewat API HTTPS Brevo (gratis), email sampai ke inbox. Alamat `MAIL_FROM_EMAIL` harus diverifikasi sebagai sender di Brevo.
- `MAIL_DRIVER=smtp` (default) — SMTP biasa, bila paket Railway Anda tidak memblokir port 587.

#### 3. Railway — scheduler (cron)

**+ Create** → **GitHub Repo** → repo yang sama → **Settings**:

- **Root Directory**: `bringit-backend`
- **Custom Start Command**: `sh -c "php bin/process_deadlines.php; php bin/send_match_reminders.php; php bin/cleanup.php; php bin/backup.php"`
- **Volume** (untuk backup NFR-08): pasang volume, misalnya di `/data`, lalu set `BACKUP_DIR=/data/backups` (opsional `BACKUP_KEEP=7`). Tanpa volume, berkas backup hilang saat container cron selesai.
- **Cron Schedule**: `0 * * * *` (setiap jam)
- **Variables**: salin semua variabel backend **kecuali** `RUN_MIGRATIONS_ON_START`.

#### 4. Vercel — frontend

1. Vercel → **Add New… → Project** → import repo BRINGIT.
2. **Root Directory**: `bringit-frontend` (framework Vite terdeteksi; `vercel.json` sudah mengatur routing SPA).
3. **Environment Variables**:
   ```
   VITE_API_BASE_URL=https://<domain-railway-backend>/api
   VITE_USE_MOCK=false
   VITE_SCOPE=full
   ```
   `vercel.json` memasang Content-Security-Policy yang hanya mengizinkan API di `https://*.up.railway.app`. Bila backend memakai domain kustom, tambahkan domain itu ke `connect-src` dan `img-src`.
4. **Deploy**. Catat URL produksinya (`https://<nama-proyek>.vercel.app`), lalu perbarui `CORS_ORIGIN` dan `FRONTEND_URL` di backend **dan** cron Railway bila berbeda.

Variabel `VITE_*` dibaca saat build: setiap kali mengubahnya, lakukan **Redeploy** di Vercel.

#### 5. Admin pertama

Di layanan backend Railway → **Variables**, tambahkan `ADMIN_EMAIL`, `ADMIN_NAME`, dan `ADMIN_PASSWORD` (minimal 16 karakter). Railway otomatis redeploy dan skrip start membuat akun admin (akun yang sudah ada tidak diubah). Setelah berhasil login, **hapus `ADMIN_PASSWORD`** dari Variables.

Jangan jalankan skrip seed di database ini (berisi akun demo).

#### 6. Uji cepat

- Buka URL Vercel → daftar akun tim → cek email verifikasi masuk.
- Halaman masuk → **Lupa kata sandi** → cek kode 6 digit di email → atur sandi baru.
- Login admin → verifikasi akun tim.
- Beli Premium → halaman Midtrans Sandbox terbuka → bayar QRIS lewat QRIS Simulator.

#### Kesesuaian dengan SRS/SDD

- Sesuai SRS 3.3/3.4: backend PHP di web server Apache (container Linux di Railway), database MySQL, REST API JSON, HTTPS otomatis (Railway dan Vercel), SMTP, payment gateway Midtrans (NFR-13), token JWT (NFR-05).
- Berbeda dengan SDD 3.2: frontend dilayani CDN Vercel dan tidak ada Nginx sebagai reverse proxy; servernya dikelola Railway, bukan Ubuntu Server sendiri. Catat sebagai *as-built* di SDD.
- NFR-08 (backup harian): `bin/backup.php` membuat dump SQL ter-gzip sekali sehari dari cron dan menyimpan `BACKUP_KEEP` berkas terbaru di `BACKUP_DIR` (pulihkan dengan `gunzip -c bringit-YYYY-MM-DD.sql.gz | mysql ...`). Pasang volume Railway pada layanan cron agar berkasnya persisten. NFR-07 (uptime 99%) tetap bergantung pada paket Railway.
- Fitur dan harga Railway/Vercel dapat berubah; cek dokumentasi terbaru masing-masing platform.

</details>

---

## 👤 Maintainer

- **Vincensius Frodo Siregar** ([@V1ncensius](https://github.com/V1ncensius))
  - *NIM*: 11241088
  - *Institut Teknologi Kalimantan (ITK)*
  - *Mata kuliah*: Implementasi dan Pengujian Perangkat Lunak (IPPL)
