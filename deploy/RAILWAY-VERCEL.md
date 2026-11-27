# Deploy BRINGIT — Opsi A (Railway + Vercel, tanpa VPS)

| Bagian | Platform | Folder repo |
|---|---|---|
| Database MySQL | Railway (layanan MySQL) | — |
| Backend PHP (API) | Railway (Dockerfile) | `bringit-backend` |
| Scheduler (deadline, pengingat, cleanup) | Railway Cron (Dockerfile sama) | `bringit-backend` |
| Frontend React | Vercel (atau Netlify) | `bringit-frontend` |

Pembayaran tetap Midtrans **Sandbox**. Siapkan: akun GitHub (repo ini), akun Railway, akun Vercel, Gmail + App Password (SMTP), dan Server Key Midtrans Sandbox (`SB-Mid-server-...`).

## 1. Railway — database

1. Railway → **New Project** → **Deploy from GitHub repo** → pilih repo BRINGIT. (Layanan pertama ini nanti dipakai sebagai backend.)
2. Di project yang sama: **+ Create** → **Database** → **MySQL**. Biarkan nama layanannya `MySQL`.

Tabel tidak perlu diimpor manual: saat backend pertama kali start, `bin/migrate.php` mengimpor `schema.sql` ke database kosong lalu menerapkan migration 001–014.

## 2. Railway — backend API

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

Setelah deploy, buka `https://<domain-railway-backend>/api/health` — harus merespons OK. Log deploy pertama menampilkan `Skema dasar (schema.sql) diimpor` dan `14 migration diterapkan`.

## 3. Railway — scheduler (cron)

**+ Create** → **GitHub Repo** → repo yang sama → **Settings**:

- **Root Directory**: `bringit-backend`
- **Custom Start Command**: `sh -c "php bin/process_deadlines.php; php bin/send_match_reminders.php; php bin/cleanup.php"`
- **Cron Schedule**: `0 * * * *` (setiap jam)
- **Variables**: salin semua variabel backend **kecuali** `RUN_MIGRATIONS_ON_START`.

## 4. Vercel — frontend

1. Vercel → **Add New… → Project** → import repo BRINGIT.
2. **Root Directory**: `bringit-frontend` (framework Vite terdeteksi; `vercel.json` sudah mengatur routing SPA).
3. **Environment Variables**:
   ```
   VITE_API_BASE_URL=https://<domain-railway-backend>/api
   VITE_USE_MOCK=false
   VITE_SCOPE=full
   ```
4. **Deploy**. Catat URL produksinya (`https://<nama-proyek>.vercel.app`), lalu perbarui `CORS_ORIGIN` dan `FRONTEND_URL` di backend **dan** cron Railway bila berbeda.

Variabel `VITE_*` dibaca saat build: setiap kali mengubahnya, lakukan **Redeploy** di Vercel.

Memakai Netlify? Base directory `bringit-frontend`; `netlify.toml` sudah tersedia; isi tiga variabel yang sama.

## 5. Admin pertama

Install Railway CLI (`npm i -g @railway/cli`), lalu dari folder repo:

```
railway login
railway link            # pilih project & layanan backend
railway ssh -- env ADMIN_EMAIL=admin@contoh.com ADMIN_NAME="BRINGIT Admin" ADMIN_PASSWORD="password-minimal-16-karakter" php bin/create_admin.php
```

Jangan jalankan skrip seed di database ini (berisi akun demo).

## 6. Uji cepat

- Buka URL Vercel → daftar akun tim → cek email verifikasi masuk.
- Login admin → verifikasi akun tim.
- Beli Premium → halaman Midtrans Sandbox terbuka → bayar QRIS lewat QRIS Simulator.

## Kesesuaian dengan SRS/SDD

- Sesuai: MySQL, backend PHP di Apache (container), HTTPS otomatis (Railway & Vercel), SMTP, REST JSON.
- Penyimpangan kecil (catat di SDD as-built): frontend dilayani CDN Vercel, bukan Apache/Nginx.
- NFR-08 (backup harian) dan NFR-07 (uptime 99%) bergantung pada paket Railway; aktifkan fitur backup volume MySQL di Railway bila tersedia pada paket Anda, atau ekspor berkala dengan `mysqldump`.
- Fitur dan harga Railway/Vercel dapat berubah; cek dokumentasi terbaru masing-masing platform.
