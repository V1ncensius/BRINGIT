# BRINGIT

BRINGIT adalah aplikasi web untuk membantu tim amatir mencari lawan sparring di kota yang sama, mengelola pertandingan dan peringkat ELO Premium, serta memesan jasa wasit dan fotografer. Aplikasi mengikuti cakupan SRS/SDD BRINGIT v1.0.

## Fitur

- Akun tim, wasit, fotografer, dan admin dengan pembatasan akses berbasis peran.
- Pencarian lawan, undangan, konfirmasi/perubahan jadwal, hasil pertandingan, sengketa, notifikasi, dan ELO.
- Paket Premium, pencarian penyedia, slot, booking, pembayaran, ulasan, dan pendapatan penyedia.
- Verifikasi dokumen wasit/fotografer, moderasi konten, laporan, pengelolaan paket/komisi/cabang olahraga, dan permintaan privasi.
- Midtrans Snap Sandbox untuk pembayaran Premium dan booking jasa.

## Teknologi

- Frontend: React 18, Vite, Tailwind CSS, React Router.
- Backend: PHP 8 tanpa framework, REST API, PDO.
- Database: MySQL/MariaDB.
- Pembayaran: Midtrans Snap Sandbox. Sandbox tidak memindahkan dana sungguhan.

## Menjalankan secara lokal (Windows/PowerShell)

Pastikan PHP 8 dengan ekstensi `pdo_mysql`, MySQL/MariaDB, Node.js, dan npm tersedia. Jalankan backend dan frontend di terminal terpisah.

### 1. Siapkan database dan backend

```powershell
cd bringit-backend
Copy-Item config.example.php config.php   # hanya jika config.php belum ada

$env:APP_ENV = 'local'
$env:DB_HOST = '127.0.0.1'
$env:DB_PORT = '3306'
$env:DB_NAME = 'bringit'
$env:DB_USER = 'root'                     # sesuaikan dengan konfigurasi MySQL lokal
$env:DB_PASSWORD = ''
$env:JWT_SECRET = 'ganti-dengan-secret-lokal-minimal-32-karakter'
$env:CORS_ORIGIN = 'http://127.0.0.1:5173'
$env:FRONTEND_URL = 'http://127.0.0.1:5173'
$env:PAYMENT_MODE = 'sandbox'
$env:MIDTRANS_SERVER_KEY = 'SB-Mid-server-...'

mysql -u root -e "CREATE DATABASE bringit CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
mysql -u root bringit < database/schema.sql
php bin/migrate.php
php -S 127.0.0.1:8000 -t public public/index.php
```

Jika perintah MySQL membutuhkan password atau nama pengguna berbeda, sesuaikan perintahnya. `schema.sql` membuat ulang tabel; jangan jalankan pada database yang berisi data. Migration menambahkan tabel/kolom untuk fitur lanjutan. Untuk database lama yang sudah menjalankan migration 001–005 secara manual, ikuti petunjuk baseline di [README backend](bringit-backend/README.md).

Untuk data demo, jalankan seed dari folder backend sebelum menyalakan server. Akun dan kata sandi demo hanya untuk pengembangan; jangan gunakan seed pada database production.

### 2. Jalankan frontend

Buka terminal kedua dari root proyek:

```powershell
cd bringit-frontend
npm install
Copy-Item .env.example .env
npm run dev
```

Buka `http://localhost:5173`. Konfigurasi `.env.example` menggunakan backend (`VITE_USE_MOCK=false`) dan Vite memproxy `/api` ke `http://127.0.0.1:8000`. Untuk pemeriksaan build frontend:

```powershell
npm run build
```

### Pembayaran Midtrans Sandbox

Frontend memulai checkout lewat backend, lalu mengarahkan browser ke hosted Snap. Server Key hanya disimpan sebagai environment backend, jangan ditaruh pada frontend atau Git. Setelah pengguna kembali ke BRINGIT, halaman pembayaran meminta backend menyegarkan status transaksi dari Midtrans. Jika sesi Snap kedaluwarsa sebelum transaksi dimulai, status ditandai `not_started` dan pengguna dapat memilih **Buka ulang checkout**. Jika transaksi QRIS yang sudah dibuat kedaluwarsa, pembayaran disinkronkan sebagai gagal; tidak dibuat subscription/booking berhasil.

Untuk menguji masa berlaku transaksi yang lebih singkat, backend menerima `MIDTRANS_EXPIRY_MINUTES` dari 5 sampai 10080 menit. Nilai default `0` mengikuti pengaturan Midtrans. Gunakan masa singkat hanya untuk pengujian Sandbox. QRIS Sandbox diuji melalui simulator Midtrans; jangan membayar QR Sandbox dengan aplikasi bank/dompet produksi.

## Dokumentasi

- [README backend: konfigurasi, migration, notifikasi, refund, dan scheduler](bringit-backend/README.md)
- [README frontend: struktur UI dan kontrak API](bringit-frontend/README.md)
- [Laporan pengujian terhadap SRS/SDD](HASIL-UJI-SRS-2026-11-23.md)
- Dokumen SRS/SDD lengkap dikelola terpisah dan tidak disertakan dalam commit ini.

Laporan QA mencatat skenario yang lulus dan batas pengukurannya. Uji performa yang tercatat menggunakan dataset lokal 50 tim; itu bukan bukti kapasitas produksi atau uptime berkelanjutan. Naskah legal resmi dan kebijakan retensi organisasi tetap perlu ditetapkan.

## Deployment

Stack Docker, Caddy/HTTPS, health check, backup, dan scheduler dijelaskan di [README deployment](deploy/README.md). Konfigurasi aplikasi saat ini mengunci pembayaran ke Midtrans Sandbox dan belum menerima pembayaran sungguhan.
