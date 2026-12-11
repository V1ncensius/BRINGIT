# BRINGIT Backend

REST API PHP 8 + MySQL untuk alur tim, Premium/ELO, penyedia jasa, booking, pembayaran sandbox, dan administrasi sesuai SRS/SDD BRINGIT v1.0. Tanpa framework dan Composer.

## Menjalankan

```powershell
Copy-Item config.example.php config.php
# Atur environment lokal: DB_USER=root, DB_PASSWORD kosong, APP_ENV=local,
# JWT_SECRET berupa nilai acak minimal 32 karakter, PAYMENT_MODE=sandbox.
mysql -u root -e "CREATE DATABASE bringit CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
mysql -u root bringit < database/schema.sql
php bin/migrate.php
php database/seed.php                    # data tim demo (opsional)
php database/seed_progress50.php         # admin + data moderasi demo (opsional)
php database/seed_progress50_demo.php    # akun tim/penyedia dan skenario demo (opsional)
php database/seed_dummy_teams.php        # 108 tim dummy untuk matchmaking (opsional)
php -S 127.0.0.1:8000 -t public public/index.php
```

`bin/migrate.php` menjalankan migration `001`–`016` dan mencatat checksum agar tidak terulang tanpa sengaja. Untuk database lama yang sudah menjalankan migration `001`–`005` secara manual, catat baseline satu kali dengan `php bin/migrate.php --baseline=005`, lalu jalankan `php bin/migrate.php` untuk migration baru. Jangan impor ulang `schema.sql` pada database berisi data karena file tersebut menghapus tabel.

Tim dummy matchmaking (`database/seed_dummy_teams.php`) membuat tim terverifikasi untuk setiap kota × cabang aktif × level, minimal 3 tim per kombinasi, dengan email `<kota>.<level>.<n>@dummy.bringit.test`. Skrip ini idempoten. Set `DUMMY_TEAM_PASSWORD` (minimal 8 karakter) agar akun dummy bisa dipakai login. Di Railway, set `SEED_DUMMY_TEAMS=1` (dan opsional `DUMMY_TEAM_PASSWORD`), deploy sekali, lalu hapus variabelnya.

Mode lokal tanpa SMTP menyimpan tautan verifikasi dan kode reset sandi di `storage/dev-mailbox.log` yang hanya untuk development dan diabaikan Git. Pada production, SMTP wajib dikonfigurasi; server menolak start jika secret, HTTPS origin, Server Key Sandbox, atau email tidak valid.

Nomor HP disimpan juga dalam bentuk kanonis `62…` (`users.phone_normalized`, migration `016`), sehingga `0812…`, `+62 812…`, `0062 812…`, dan `62812…` dianggap sama dan ditolak bila sudah dipakai, baik saat registrasi maupun saat mengubah akun. Nomor maksimal 15 digit (E.164) dan tidak boleh berisi tab/baris baru.

Lupa kata sandi (`POST /api/auth/forgot-password`) mengirim kode 6 digit lewat email. Kode disimpan dalam bentuk hash, berlaku 15 menit, dan batal setelah 5 kali salah (`auth_tokens.attempts`). Reset dilakukan dengan `POST /api/auth/reset-password {email, code, password}`. Kata sandi dibatasi 72 byte karena bcrypt mengabaikan sisanya.

Wasit mengunggah sertifikat PDF/JPG/PNG maksimal 5 MB untuk setiap cabang spesialisasi; fotografer mengunggah satu berkas portofolio dengan format/batas yang sama. Isi disimpan privat di database dan hanya dapat diunduh melalui endpoint admin terautentikasi. Backup database mencakup dokumen ini; atur retensi/enkripsi backup dan kebijakan penyimpanan data sebelum deployment publik.

## Midtrans Sandbox

Pembayaran Premium dan booking jasa memakai Midtrans Snap dengan hosted checkout. Server Key hanya dibaca backend; jangan menaruhnya di frontend, `.env` Vite, atau Git. Atur `payment_mode` menjadi `sandbox` di `config.php`, lalu berikan sandbox Server Key melalui environment proses backend sebagai `MIDTRANS_SERVER_KEY`. Ambil Server Key dari dashboard Midtrans mode Sandbox (akun lama berawalan `SB-Mid-server-`, akun baru bisa `Mid-server-`). Backend hanya menghubungi endpoint sandbox, sehingga tidak ada dana sungguhan yang diproses. Konfigurasi `frontend_url` ke alamat Vite lokal (default `http://127.0.0.1:5173`).

Contoh PowerShell untuk menjalankan API:

```powershell
$env:MIDTRANS_SERVER_KEY = 'SB-Mid-server-...'
php -S 127.0.0.1:8000 -t public public/index.php
```

Checkout membuat Snap transaction dari backend lalu mengarahkan pengguna ke `redirect_url` Midtrans. Saat pengguna kembali ke halaman pembayaran, frontend meminta backend menyegarkan status melalui Status API; backend juga menyediakan `POST /api/payments/midtrans/notification`. Untuk notifikasi otomatis di luar localhost, atur Notification URL HTTPS pada dashboard Midtrans (atau `MIDTRANS_NOTIFICATION_URL` untuk header override). Handler notifikasi mengambil Status API langsung dan tidak mempercayai payload notifikasi sebagai status pembayaran.

Jika halaman Snap kedaluwarsa sebelum pengguna memilih metode bayar, transaksi Core API belum ada. Status refresh lokal menjadi `not_started`; halaman selesai menampilkan tombol **Buka ulang checkout**. `POST /api/payments/:id/reopen` hanya membuat sesi Snap baru jika backend memastikan transaksi Midtrans memang belum dimulai. Endpoint menolak transaksi yang sudah berjalan/terminal serta transaksi milik tim lain. Jika transaksi QRIS sudah dibuat lalu timer habis, refresh menyinkronkan `expire` menjadi pembayaran `failed`; transaksi ini tidak dapat dibuka ulang.

Untuk pengujian kedaluwarsa Sandbox, `MIDTRANS_EXPIRY_MINUTES` dapat diatur ke 5–10080 menit; nilai `0` (default) memakai konfigurasi expiry akun Midtrans. Jangan set masa singkat ini untuk transaksi pelanggan. Masa berlaku transaksi diatur memakai field `expiry` Snap Midtrans.

Uji di Sandbox menggunakan metode dan data uji resmi Midtrans. Skenario yang telah diperiksa mencakup sukses, pending, deny dan retry, notifikasi duplikat, QRIS expire dengan expiry uji 5 menit, cancel, serta refund setelah settlement. Penolakan booking akan membatalkan transaksi yang belum settlement atau meminta refund jika sudah settlement. Refund API hanya tersedia untuk metode pembayaran tertentu dan dapat memerlukan aktivasi kemampuan refund di akun Midtrans; jika Midtrans menolak permintaan, booking tidak ditandai ditolak/refunded sehingga admin dapat menangani pengembalian melalui dashboard. Sandbox tidak memindahkan uang sungguhan; sebelum produksi, sediakan Production Server Key, ubah endpoint dan konfigurasi secara eksplisit, HTTPS, serta uji callback dan refund di akun production.

Fixture lokal dari `seed_progress50_demo.php` menggunakan sandi `bringit123`; contoh akun mencakup `admin@bringit.test`, `demo.tim.a@bringit.test`, `demo.tim.b@bringit.test`, `demo.wasit@bringit.test`, dan `demo.fotografer@bringit.test`. Akun provider dimulai menunggu verifikasi, sehingga verifikasi melalui akun admin sebelum mengujinya pada pencarian jasa. Seed dan sandi ini hanya untuk pengembangan lokal; jangan jalankan seed demo pada database production.

Untuk membuat admin pertama di production, set environment proses `ADMIN_EMAIL`, `ADMIN_NAME`, dan `ADMIN_PASSWORD` (minimal 16 karakter), lalu jalankan `php bin/create_admin.php` satu kali. Jangan memakai akun seed demo.

## Pengingat pertandingan (FR-20)

Setelah migration `004_match_reminders.sql`, jalankan perintah berikut sekali sehari dari root `bringit-backend`:

```powershell
php bin/send_match_reminders.php
php bin/process_deadlines.php --dry-run
```

`process_deadlines.php` mengakhiri undangan sparring setelah 7 hari, memfinalkan laporan skor yang tidak disanggah setelah 48 jam, meneruskan skor berbeda menjadi sengketa, dan membatalkan booking yang tidak direspons penyedia setelah 24 jam (termasuk pembatalan/refund Midtrans Sandbox). `--dry-run` hanya menampilkan jumlah kandidat. Jalankan tanpa flag melalui scheduler setelah konfigurasi gateway siap. Pengingat pertandingan dikirim sehari sebelumnya dan aman dijalankan berulang kali. Di Railway, ketiga pekerjaan ini dijalankan layanan cron setiap jam.

## Rekomendasi lawan

`GET /api/teams` menyertakan skor AI, alasan, dan `win_chance` (ELO expected score tim Anda melawan kandidat). `GET /api/teams/me/recommendations` mengembalikan 3 lawan terbaik di kota dan cabang utama tim (skor AI ≥ 50), melewati tim yang sudah punya undangan tertunda atau pertandingan berjalan. Saat dashboard dibuka, notifikasi rekomendasi dibuat paling banyak sekali per 7 hari, jadi tidak bergantung pada layanan cron. Penjelasan model ada di [README ML](../ml/README.md).

## Pengujian

```powershell
$env:TEST_DB = 'bringit_test'
php tests/whitebox.php                                   # white box unit
php tests/edge_unit.php hasil.json                       # nilai ekstrem + uji properti
python tests/blackbox_api.py http://127.0.0.1:8099/api   # black box REST API
python tests/edge_api.py http://127.0.0.1:8099/api hasil.json   # fuzzing, hak akses, race
```

Gunakan database uji, bukan produksi. Ringkasan hasil dan daftar bug ada di [LAPORAN-PENGUJIAN.md](../LAPORAN-PENGUJIAN.md), disusun oleh `tests/build_report.py`.

## Deployment

Backend dideploy ke Railway bersama database MySQL; langkahnya ada di [README utama](../README.md#deployment-railway--vercel). `Dockerfile` dan `docker-entrypoint.sh` dipakai Railway untuk membangun PHP + Apache, menyesuaikan port `$PORT`, menjalankan migration (`RUN_MIGRATIONS_ON_START=1`), dan membuat admin pertama. Rilis ini sengaja mengunci pembayaran pada Midtrans Sandbox; ini cocok untuk demo/UAT, bukan menerima pembayaran uang sungguhan.

## Struktur

```
config.example.php          contoh konfigurasi (config.php tidak di-commit)
database/schema.sql         skema inti + master cabang
database/migrations/        perubahan skema hingga alur privasi dan verifikasi penyedia
database/seed.php           data tim demo
public/index.php             pendaftaran rute API
src/Core/                    Database, Jwt, Auth, Router, Http
src/Support/                 Presenter, Notifier, Emailer, MatchRecommender
tests/                       white box, edge unit, black box API, edge API, build_report.py
src/Controllers/             Auth, Team, Matchmaking, Match, Commerce, Provider, Admin, Misc
```
