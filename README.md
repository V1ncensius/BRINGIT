# BRINGIT

BRINGIT adalah aplikasi web untuk membantu tim amatir mencari lawan sparring di kota yang sama, mengelola pertandingan dan peringkat ELO Premium, serta memesan jasa wasit dan fotografer. Aplikasi mengikuti cakupan SRS/SDD BRINGIT v1.0.

## Fitur

- Akun tim, wasit, fotografer, dan admin dengan pembatasan akses berbasis peran.
- Nomor HP unik: `0812…`, `+62 812…`, `0062 812…`, dan `62812…` dianggap nomor yang sama, baik saat daftar maupun saat mengubah akun.
- Lupa kata sandi memakai **kode 6 digit** yang dikirim lewat email (berlaku 15 menit, batal setelah 5 kali salah, bisa dikirim ulang).
- Pencarian lawan, undangan, konfirmasi/perubahan jadwal, hasil pertandingan, sengketa, notifikasi, dan ELO.
- Paket Premium, pencarian penyedia, slot, booking, pembayaran, ulasan, dan pendapatan penyedia.
- Verifikasi dokumen wasit/fotografer, moderasi konten, laporan, pengelolaan paket/komisi/cabang olahraga, dan permintaan privasi.
- Midtrans Snap Sandbox untuk pembayaran Premium dan booking jasa.
- **AI rekomendasi lawan sparring** (FR-28): model machine learning (Logistic Regression) memberi skor kecocokan dan alasan untuk setiap kandidat lawan. Lihat [ml/README.md](ml/README.md).
- **Peluang menang** (ELO expected score) tim Anda melawan setiap kandidat lawan, tampil di detail lawan.
- **Rekomendasi lawan minggu ini** di dashboard tim: 3 lawan terbaik di kota dan cabang utama tim (skor AI ≥ 50), lengkap dengan skor kecocokan, peluang menang, dan alasan; notifikasi rekomendasi dibuat paling banyak sekali per 7 hari.

## Teknologi

- Frontend: React 18, Vite, Tailwind CSS, React Router.
- Backend: PHP 8 tanpa framework, REST API, PDO.
- Database: MySQL/MariaDB.
- Pembayaran: Midtrans Snap Sandbox. Sandbox tidak memindahkan dana sungguhan.

## Akses aplikasi

BRINGIT sudah dideploy dan dapat langsung dibuka di browser, tanpa instalasi.

| Bagian | URL |
|---|---|
| Aplikasi web (Vercel) | **https://bringit-phi.vercel.app** |
| REST API (Railway) | https://api-production-b3833395.up.railway.app/api |
| Status API | https://api-production-b3833395.up.railway.app/api/health |

Akun tim demo (108 tim terverifikasi, kata sandi `bringit123`) tercantum di [AKUN-DUMMY-DEMO.md](AKUN-DUMMY-DEMO.md). Akun baru juga bisa dibuat lewat halaman **Daftar**.

### Pembayaran Midtrans Sandbox

Frontend memulai checkout lewat backend, lalu mengarahkan browser ke hosted Snap. Server Key hanya disimpan sebagai environment backend, jangan ditaruh pada frontend atau Git. Setelah pengguna kembali ke BRINGIT, halaman pembayaran meminta backend menyegarkan status transaksi dari Midtrans. Jika sesi Snap kedaluwarsa sebelum transaksi dimulai, status ditandai `not_started` dan pengguna dapat memilih **Buka ulang checkout**. Jika transaksi QRIS yang sudah dibuat kedaluwarsa, pembayaran disinkronkan sebagai gagal; tidak dibuat subscription/booking berhasil.

QRIS Sandbox diuji melalui simulator Midtrans; jangan membayar QR Sandbox dengan aplikasi bank/dompet produksi.

## Struktur repositori

```
IPPL/
├── bringit-frontend/      React + Vite (di-deploy ke Vercel)          → bringit-frontend/README.md
├── bringit-backend/       REST API PHP + MySQL (di-deploy ke Railway)  → bringit-backend/README.md
├── ml/                    dataset, notebook training, model AI         → ml/README.md
├── test-results/          hasil mentah pengujian (sebelum & sesudah perbaikan)
├── qa-progress85/         hasil QA progres 85% (fixture, performa, screenshot)
├── LAPORAN-PENGUJIAN.md   laporan pengujian lengkap
└── AKUN-DUMMY-DEMO.md     daftar akun tim demo
```

## Pengujian

Ada 7 suite dengan total **779 kasus** (ditambah 1.872 permintaan fuzzing dan lebih dari 10.000 input acak). Hasil terakhir: 779/779 lulus setelah 12 bug yang ditemukan diperbaiki. Rincian kasus, bug, dan perbaikannya ada di [LAPORAN-PENGUJIAN.md](LAPORAN-PENGUJIAN.md).

| Suite | Perintah |
|---|---|
| White box backend | `TEST_DB=bringit_test php bringit-backend/tests/whitebox.php` |
| Edge unit backend | `TEST_DB=bringit_test php bringit-backend/tests/edge_unit.php [hasil.json]` |
| Black box API | `MYSQL_BIN=mysql python bringit-backend/tests/blackbox_api.py <URL-API-uji>` |
| Edge API (protokol, hak akses, fuzzing, race) | `python bringit-backend/tests/edge_api.py <URL-API-uji> [hasil.json]` |
| White box frontend (ELO + kesetaraan AI JS↔PHP) | `cd bringit-frontend && PHP_BIN=php node tests/run-whitebox.mjs` |
| Edge frontend | `cd bringit-frontend && PHP_BIN=php node tests/run.mjs edge.test.mjs [hasil.json]` |
| Black box UI (agent-browser) | `bash bringit-frontend/tests/ui_blackbox.sh <URL-web-uji>` |

Pengujian dijalankan pada server dan database uji terpisah (`bringit_test`, hasil migrate + `seed.php` + `seed_progress50_demo.php`), bukan pada aplikasi production, karena suite API membuat data uji. Laporan disusun ulang dari berkas hasil di `test-results/sebelum` dan `test-results/sesudah` dengan:

```bash
python bringit-backend/tests/build_report.py test-results LAPORAN-PENGUJIAN.md
```

## Dokumentasi

- [README backend: konfigurasi, migration, notifikasi, refund, dan scheduler](bringit-backend/README.md)
- [README frontend: struktur UI dan kontrak API](bringit-frontend/README.md)
- [README ML: dataset, training, dan model AI matchmaking](ml/README.md)
- [Laporan pengujian: 779 kasus, 12 bug dan perbaikannya](LAPORAN-PENGUJIAN.md)
- [Akun dummy untuk demo](AKUN-DUMMY-DEMO.md)
- Dokumen SRS/SDD lengkap dikelola terpisah dan tidak disertakan dalam commit ini.

Uji performa yang tercatat menggunakan dataset uji 50 tim; itu bukan bukti kapasitas produksi atau uptime berkelanjutan. Naskah legal resmi dan kebijakan retensi organisasi tetap perlu ditetapkan.

## Deployment (Railway + Vercel)

Backend PHP dan database MySQL berjalan di **Railway**, frontend React di **Vercel**. Anda tidak perlu memasang Docker: Railway membangun backend dari `bringit-backend/Dockerfile` di servernya sendiri (PHP 8.3 + Apache, port `$PORT`, migration otomatis).

| Bagian | Platform | Folder repo |
|---|---|---|
| Database MySQL | Railway (layanan MySQL) | — |
| Backend PHP (API) | Railway (Dockerfile) | `bringit-backend` |
| Scheduler (deadline, pengingat, cleanup) | Railway Cron (Dockerfile sama) | `bringit-backend` |
| Frontend React | Vercel | `bringit-frontend` |

Pembayaran tetap Midtrans **Sandbox**. Siapkan: akun GitHub (repo ini), akun Railway, akun Vercel, Gmail + App Password (SMTP), dan Server Key Midtrans dari dashboard mode **Sandbox** (`SB-Mid-server-...` atau `Mid-server-...` pada akun baru).

### 1. Railway — database

1. Railway → **New Project** → **Deploy from GitHub repo** → pilih repo BRINGIT. (Layanan pertama ini nanti dipakai sebagai backend.)
2. Di project yang sama: **+ Create** → **Database** → **MySQL**. Biarkan nama layanannya `MySQL`.

Tabel tidak perlu diimpor manual: saat backend pertama kali start, `bin/migrate.php` mengimpor `schema.sql` ke database kosong lalu menerapkan migration 001–016.

### 2. Railway — backend API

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

### 3. Railway — scheduler (cron)

**+ Create** → **GitHub Repo** → repo yang sama → **Settings**:

- **Root Directory**: `bringit-backend`
- **Custom Start Command**: `sh -c "php bin/process_deadlines.php; php bin/send_match_reminders.php; php bin/cleanup.php; php bin/backup.php"`
- **Volume** (untuk backup NFR-08): pasang volume, misalnya di `/data`, lalu set `BACKUP_DIR=/data/backups` (opsional `BACKUP_KEEP=7`). Tanpa volume, berkas backup hilang saat container cron selesai.
- **Cron Schedule**: `0 * * * *` (setiap jam)
- **Variables**: salin semua variabel backend **kecuali** `RUN_MIGRATIONS_ON_START`.

### 4. Vercel — frontend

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

### 5. Admin pertama

Di layanan backend Railway → **Variables**, tambahkan `ADMIN_EMAIL`, `ADMIN_NAME`, dan `ADMIN_PASSWORD` (minimal 16 karakter). Railway otomatis redeploy dan skrip start membuat akun admin (akun yang sudah ada tidak diubah). Setelah berhasil login, **hapus `ADMIN_PASSWORD`** dari Variables.

Jangan jalankan skrip seed di database ini (berisi akun demo).

### 6. Uji cepat

- Buka URL Vercel → daftar akun tim → cek email verifikasi masuk.
- Halaman masuk → **Lupa kata sandi** → cek kode 6 digit di email → atur sandi baru.
- Login admin → verifikasi akun tim.
- Beli Premium → halaman Midtrans Sandbox terbuka → bayar QRIS lewat QRIS Simulator.

### Kesesuaian dengan SRS/SDD

- Sesuai SRS 3.3/3.4: backend PHP di web server Apache (container Linux di Railway), database MySQL, REST API JSON, HTTPS otomatis (Railway dan Vercel), SMTP, payment gateway Midtrans (NFR-13), token JWT (NFR-05).
- Berbeda dengan SDD 3.2: frontend dilayani CDN Vercel dan tidak ada Nginx sebagai reverse proxy; servernya dikelola Railway, bukan Ubuntu Server sendiri. Catat sebagai *as-built* di SDD.
- NFR-08 (backup harian): `bin/backup.php` membuat dump SQL ter-gzip sekali sehari dari cron dan menyimpan `BACKUP_KEEP` berkas terbaru di `BACKUP_DIR` (pulihkan dengan `gunzip -c bringit-YYYY-MM-DD.sql.gz | mysql ...`). Pasang volume Railway pada layanan cron agar berkasnya persisten. NFR-07 (uptime 99%) tetap bergantung pada paket Railway.
- Fitur dan harga Railway/Vercel dapat berubah; cek dokumentasi terbaru masing-masing platform.
