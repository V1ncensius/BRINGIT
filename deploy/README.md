# BRINGIT deployment (Docker Compose)

This stack builds the React frontend and PHP API, initializes MySQL on a new volume, applies tracked migrations, schedules match reminders, and writes daily compressed database backups. It is configured for Midtrans Sandbox only.

## Requirements

- A Linux server with Docker Engine and the Docker Compose plugin.
- A domain whose DNS A/AAAA records point to the server for public HTTPS, with inbound TCP ports 80 and 443 allowed.
- An SMTP account for verification and password-reset messages.
- The Midtrans Sandbox Server Key supplied through the deployment secret environment.

The included Caddy edge profile obtains HTTPS certificates automatically when the public domain and ports are configured. Do not expose the loopback-only port 8080 directly to the internet.

## First deployment

Quick path: on a fresh Ubuntu/Debian VPS, clone the repository and run `sudo bash deploy/setup.sh`. The script installs Docker if needed, opens ports 80/443 in ufw, asks for the domain, SMTP and Midtrans Sandbox key, generates the database and JWT secrets on the server, starts the stack, waits for the API health check, and optionally creates the first administrator. The manual steps below do the same thing.

From the repository root:

    cp deploy/.env.example deploy/.env

Edit deploy/.env. Set DOMAIN, CORS_ORIGIN, and FRONTEND_URL to the same HTTPS domain. Replace the database and JWT placeholders with unique random values. Put the Sandbox Server Key and SMTP credentials in a protected secret store or deployment environment; never commit deploy/.env.

Start the stack:

    docker compose -f deploy/compose.yaml --profile edge up -d --build
    docker compose -f deploy/compose.yaml ps
    docker compose -f deploy/compose.yaml logs --tail=100 api migrate scheduler edge

Open https://your-domain. The API health endpoint is https://your-domain/api/health. Migrations run before the API starts. The initial database/schema.sql is imported only when MySQL initializes a brand-new data volume.

Create the first administrator using a strong, unique password. Run this once from a protected shell on the server:

    docker compose -f deploy/compose.yaml exec -e ADMIN_EMAIL=admin@your-domain.example -e ADMIN_NAME="BRINGIT Admin" -e ADMIN_PASSWORD="strong-password-at-least-16-chars" api php bin/create_admin.php

Do not run development seed scripts on this database. They contain demo credentials and sample accounts.

## Existing database

Back up the database before upgrading. If the current database already has migrations 001 through 005 applied manually and has no schema_migrations table, run the backend CLI baseline command once before starting the updated API:

    docker compose -f deploy/compose.yaml run --rm migrate php bin/migrate.php --baseline=005
    docker compose -f deploy/compose.yaml run --rm migrate php bin/migrate.php

Do not use the baseline command on a new or partially migrated database. The command verifies core tables and the Midtrans payment column, but the operator remains responsible for confirming the existing schema revision.

## Operations

- Daily backups: the backup service takes a compressed MySQL dump at startup and every 24 hours; it retains 14 days by default. Set BACKUP_RETENTION_DAYS as needed. Backups use the bringit_backups Docker volume. Copy backups off the server and encrypt the storage to protect against host failure and unauthorized access.
- Match reminders: the scheduler service checks hourly and creates an idempotent in-app reminder for each team one day before a scheduled match.
- Health/restart: Docker health checks cover MySQL and the API. Services restart unless stopped. This does not provide a 99% uptime guarantee; use host monitoring and a tested recovery plan.
- Logs: inspect docker compose logs for a service. Avoid including secrets or personal data in support reports.
- Updates: take a backup, review SQL changes, rebuild with up -d --build, then check service health and logs. Migration checksums prevent editing an already-applied migration silently.
- Restore: stop the API and scheduler, decompress a selected dump, and import it into the bringit database using a protected MySQL client. Verify the restored database before restarting services.

## Release boundaries

This deployment can serve a demo or user-acceptance environment over HTTPS, but payment remains in Sandbox and never moves real funds. Do not change to a Production Server Key without implementing and reviewing a separate live-gateway release. Production readiness also depends on the operator's domain/DNS, SMTP credentials, secrets management, host monitoring, off-site backup, and approved privacy/retention policy.

## Deploy BRINGIT — Opsi A (Railway + Vercel, tanpa VPS)

| Bagian | Platform | Folder repo |
|---|---|---|
| Database MySQL | Railway (layanan MySQL) | — |
| Backend PHP (API) | Railway (Dockerfile) | `bringit-backend` |
| Scheduler (deadline, pengingat, cleanup) | Railway Cron (Dockerfile sama) | `bringit-backend` |
| Frontend React | Vercel (atau Netlify) | `bringit-frontend` |

Pembayaran tetap Midtrans **Sandbox**. Siapkan: akun GitHub (repo ini), akun Railway, akun Vercel, Gmail + App Password (SMTP), dan Server Key Midtrans dari dashboard mode **Sandbox** (`SB-Mid-server-...` atau `Mid-server-...` pada akun baru).

### 1. Railway — database

1. Railway → **New Project** → **Deploy from GitHub repo** → pilih repo BRINGIT. (Layanan pertama ini nanti dipakai sebagai backend.)
2. Di project yang sama: **+ Create** → **Database** → **MySQL**. Biarkan nama layanannya `MySQL`.

Tabel tidak perlu diimpor manual: saat backend pertama kali start, `bin/migrate.php` mengimpor `schema.sql` ke database kosong lalu menerapkan migration 001–014.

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

Setelah deploy, buka `https://<domain-railway-backend>/api/health` — harus merespons OK. Log deploy pertama menampilkan `Skema dasar (schema.sql) diimpor` dan `14 migration diterapkan`.

**Email di Railway:** paket Railway tertentu memblokir SMTP keluar (Gmail gagal dengan "Tidak dapat terhubung ke server SMTP"). Gunakan `MAIL_DRIVER`:

- `MAIL_DRIVER=log` — email (termasuk link verifikasi/reset) ditulis ke log Railway (Deploy Logs, cari `BRINGIT MAIL`). Tanpa layanan email; cocok untuk demo.
- `MAIL_DRIVER=brevo` + `BREVO_API_KEY` — kirim lewat API HTTPS Brevo (gratis), email sampai ke inbox. Alamat `MAIL_FROM_EMAIL` harus diverifikasi sebagai sender di Brevo.
- `MAIL_DRIVER=smtp` (default) — SMTP biasa, untuk VPS/Docker yang tidak memblokir port 587.

### 3. Railway — scheduler (cron)

**+ Create** → **GitHub Repo** → repo yang sama → **Settings**:

- **Root Directory**: `bringit-backend`
- **Custom Start Command**: `sh -c "php bin/process_deadlines.php; php bin/send_match_reminders.php; php bin/cleanup.php"`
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
4. **Deploy**. Catat URL produksinya (`https://<nama-proyek>.vercel.app`), lalu perbarui `CORS_ORIGIN` dan `FRONTEND_URL` di backend **dan** cron Railway bila berbeda.

Variabel `VITE_*` dibaca saat build: setiap kali mengubahnya, lakukan **Redeploy** di Vercel.

Memakai Netlify? Base directory `bringit-frontend`; `netlify.toml` sudah tersedia; isi tiga variabel yang sama.

### 5. Admin pertama

Di layanan backend Railway → **Variables**, tambahkan `ADMIN_EMAIL`, `ADMIN_NAME`, dan `ADMIN_PASSWORD` (minimal 16 karakter). Railway otomatis redeploy dan skrip start membuat akun admin (akun yang sudah ada tidak diubah). Setelah berhasil login, **hapus `ADMIN_PASSWORD`** dari Variables.

Jangan jalankan skrip seed di database ini (berisi akun demo).

### 6. Uji cepat

- Buka URL Vercel → daftar akun tim → cek email verifikasi masuk.
- Login admin → verifikasi akun tim.
- Beli Premium → halaman Midtrans Sandbox terbuka → bayar QRIS lewat QRIS Simulator.

### Kesesuaian dengan SRS/SDD

- Sesuai: MySQL, backend PHP di Apache (container), HTTPS otomatis (Railway & Vercel), SMTP, REST JSON.
- Penyimpangan kecil (catat di SDD as-built): frontend dilayani CDN Vercel, bukan Apache/Nginx.
- NFR-08 (backup harian) dan NFR-07 (uptime 99%) bergantung pada paket Railway; aktifkan fitur backup volume MySQL di Railway bila tersedia pada paket Anda, atau ekspor berkala dengan `mysqldump`.
- Fitur dan harga Railway/Vercel dapat berubah; cek dokumentasi terbaru masing-masing platform.
