# BRINGIT Backend

REST API PHP 8 + MySQL untuk alur tim, Premium/ELO, penyedia jasa, booking, pembayaran sandbox, dan administrasi sesuai SRS/SDD BRINGIT v1.0. Tanpa framework dan Composer.

## Akses

API production berjalan di Railway: **https://api-production-b3833395.up.railway.app/api** (cek status di `https://api-production-b3833395.up.railway.app/api/health`).

Setiap deploy menjalankan `bin/migrate.php` otomatis (`RUN_MIGRATIONS_ON_START=1`).

`bin/migrate.php` menjalankan migration `001`–`016` dan mencatat checksum agar tidak terulang tanpa sengaja. Jangan impor ulang `schema.sql` pada database berisi data karena file tersebut menghapus tabel.

Tim dummy matchmaking (`database/seed_dummy_teams.php`) membuat tim terverifikasi untuk setiap kota × cabang aktif × level, minimal 3 tim per kombinasi, dengan email `<kota>.<level>.<n>@dummy.bringit.test`. Skrip ini idempoten. Set `DUMMY_TEAM_PASSWORD` (minimal 8 karakter) agar akun dummy bisa dipakai login. Di Railway, set `SEED_DUMMY_TEAMS=1` (dan opsional `DUMMY_TEAM_PASSWORD`), deploy sekali, lalu hapus variabelnya.

Email (verifikasi akun dan kode reset sandi) dikirim lewat API HTTPS Brevo (`MAIL_DRIVER=brevo`). Server menolak start jika secret, HTTPS origin, Server Key Sandbox, atau konfigurasi email tidak valid.

Nomor HP disimpan juga dalam bentuk kanonis `62…` (`users.phone_normalized`, migration `016`), sehingga `0812…`, `+62 812…`, `0062 812…`, dan `62812…` dianggap sama dan ditolak bila sudah dipakai, baik saat registrasi maupun saat mengubah akun. Nomor maksimal 15 digit (E.164) dan tidak boleh berisi tab/baris baru.

Lupa kata sandi (`POST /api/auth/forgot-password`) mengirim kode 6 digit lewat email. Kode disimpan dalam bentuk hash, berlaku 15 menit, dan batal setelah 5 kali salah (`auth_tokens.attempts`). Reset dilakukan dengan `POST /api/auth/reset-password {email, code, password}`. Kata sandi dibatasi 72 byte karena bcrypt mengabaikan sisanya.

Wasit mengunggah sertifikat PDF/JPG/PNG maksimal 5 MB untuk setiap cabang spesialisasi; fotografer mengunggah satu berkas portofolio dengan format/batas yang sama. Isi disimpan privat di database dan hanya dapat diunduh melalui endpoint admin terautentikasi. Backup database mencakup dokumen ini; atur retensi/enkripsi backup dan kebijakan penyimpanan data sebelum deployment publik.

## Midtrans Sandbox

Pembayaran Premium dan booking jasa memakai Midtrans Snap dengan hosted checkout. Server Key hanya dibaca backend; jangan menaruhnya di frontend, `.env` Vite, atau Git. `PAYMENT_MODE=sandbox` dan Server Key Sandbox diberikan lewat variabel Railway `MIDTRANS_SERVER_KEY`. Ambil Server Key dari dashboard Midtrans mode Sandbox (akun lama berawalan `SB-Mid-server-`, akun baru bisa `Mid-server-`). Backend hanya menghubungi endpoint sandbox, sehingga tidak ada dana sungguhan yang diproses. `FRONTEND_URL` diarahkan ke https://bringit-phi.vercel.app agar pengguna kembali ke aplikasi setelah membayar.

Checkout membuat Snap transaction dari backend lalu mengarahkan pengguna ke `redirect_url` Midtrans. Saat pengguna kembali ke halaman pembayaran, frontend meminta backend menyegarkan status melalui Status API; backend juga menyediakan `POST /api/payments/midtrans/notification`. Untuk notifikasi otomatis, atur Notification URL HTTPS pada dashboard Midtrans (atau `MIDTRANS_NOTIFICATION_URL` untuk header override). Handler notifikasi mengambil Status API langsung dan tidak mempercayai payload notifikasi sebagai status pembayaran.

Jika halaman Snap kedaluwarsa sebelum pengguna memilih metode bayar, transaksi Core API belum ada. Status pembayaran di BRINGIT menjadi `not_started`; halaman selesai menampilkan tombol **Buka ulang checkout**. `POST /api/payments/:id/reopen` hanya membuat sesi Snap baru jika backend memastikan transaksi Midtrans memang belum dimulai. Endpoint menolak transaksi yang sudah berjalan/terminal serta transaksi milik tim lain. Jika transaksi QRIS sudah dibuat lalu timer habis, refresh menyinkronkan `expire` menjadi pembayaran `failed`; transaksi ini tidak dapat dibuka ulang.

Untuk pengujian kedaluwarsa Sandbox, `MIDTRANS_EXPIRY_MINUTES` dapat diatur ke 5–10080 menit; nilai `0` (default) memakai konfigurasi expiry akun Midtrans. Jangan set masa singkat ini untuk transaksi pelanggan. Masa berlaku transaksi diatur memakai field `expiry` Snap Midtrans.

Uji di Sandbox menggunakan metode dan data uji resmi Midtrans. Skenario yang telah diperiksa mencakup sukses, pending, deny dan retry, notifikasi duplikat, QRIS expire dengan expiry uji 5 menit, cancel, serta refund setelah settlement. Penolakan booking akan membatalkan transaksi yang belum settlement atau meminta refund jika sudah settlement. Refund API hanya tersedia untuk metode pembayaran tertentu dan dapat memerlukan aktivasi kemampuan refund di akun Midtrans; jika Midtrans menolak permintaan, booking tidak ditandai ditolak/refunded sehingga admin dapat menangani pengembalian melalui dashboard. Sandbox tidak memindahkan uang sungguhan; sebelum produksi, sediakan Production Server Key, ubah endpoint dan konfigurasi secara eksplisit, HTTPS, serta uji callback dan refund di akun production.

Admin pertama dibuat dari variabel Railway `ADMIN_EMAIL`, `ADMIN_NAME`, dan `ADMIN_PASSWORD` (minimal 16 karakter) saat start; hapus `ADMIN_PASSWORD` setelah berhasil login.

## Pengingat pertandingan (FR-20)

Layanan cron Railway menjalankan `bin/send_match_reminders.php`, `bin/process_deadlines.php`, `bin/cleanup.php`, dan `bin/backup.php` setiap jam.

`process_deadlines.php` mengakhiri undangan sparring setelah 7 hari, memfinalkan laporan skor yang tidak disanggah setelah 48 jam, meneruskan skor berbeda menjadi sengketa, dan membatalkan booking yang tidak direspons penyedia setelah 24 jam (termasuk pembatalan/refund Midtrans Sandbox). Pengingat pertandingan dikirim sehari sebelumnya dan aman dijalankan berulang kali.

## Rekomendasi lawan

`GET /api/teams` menyertakan skor AI, alasan, dan `win_chance` (ELO expected score tim Anda melawan kandidat). `GET /api/teams/me/recommendations` mengembalikan 3 lawan terbaik di kota dan cabang utama tim (skor AI ≥ 50), melewati tim yang sudah punya undangan tertunda atau pertandingan berjalan. Saat dashboard dibuka, notifikasi rekomendasi dibuat paling banyak sekali per 7 hari, jadi tidak bergantung pada layanan cron. Penjelasan model ada di [README ML](../ml/README.md).

## Pengujian

```powershell
$env:TEST_DB = 'bringit_test'
php tests/whitebox.php                                   # white box unit
php tests/edge_unit.php hasil.json                       # nilai ekstrem + uji properti
python tests/blackbox_api.py <URL-API-uji>   # black box REST API
python tests/edge_api.py <URL-API-uji> hasil.json   # fuzzing, hak akses, race
```

Pengujian dijalankan pada server dan database uji terpisah, bukan pada API production. Ringkasan hasil dan daftar bug ada di [LAPORAN-PENGUJIAN.md](../LAPORAN-PENGUJIAN.md), disusun oleh `tests/build_report.py`.

## Deployment

Backend dideploy ke Railway bersama database MySQL; langkahnya ada di [README utama](../README.md#deployment-railway--vercel). `Dockerfile` dan `docker-entrypoint.sh` dipakai Railway untuk membangun PHP + Apache, menyesuaikan port `$PORT`, menjalankan migration (`RUN_MIGRATIONS_ON_START=1`), dan membuat admin pertama. Rilis ini sengaja mengunci pembayaran pada Midtrans Sandbox; ini cocok untuk demo/UAT, bukan menerima pembayaran uang sungguhan.

## Struktur

```
bringit-backend/
├── Dockerfile, docker-entrypoint.sh   image PHP 8.3 + Apache untuk Railway (migration + admin pertama saat start)
├── config.example.php                 contoh konfigurasi (config.php tidak di-commit)
├── public/index.php                   pendaftaran semua rute API
├── src/
│   ├── Core/                          Database, Jwt, Auth, Router, Http
│   ├── Controllers/                   Auth, Team, Matchmaking, Match, Commerce, Provider, Admin, Privacy, Misc
│   └── Support/                       Presenter, Notifier, Emailer, MatchRecommender, MidtransGateway, RateLimit, WorkflowDeadlines
├── database/
│   ├── schema.sql                     skema inti + master cabang
│   ├── migrations/                    001–016
│   └── seed*.php                      data demo (jangan dijalankan di production)
├── bin/                               migrate, create_admin, process_deadlines, send_match_reminders, cleanup, backup, export_matchmaking_dataset
├── ml/                                model AI matchmaking (JSON)
└── tests/                             whitebox, edge_unit, blackbox_api, edge_api, build_report.py
```
