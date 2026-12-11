# BRINGIT — Frontend

Frontend **Sistem Informasi Pencarian Lawan Sparring BRINGIT**, dibangun dari desain UI
(desktop + mobile) dan mengikuti dokumen SRS & SDD v1.0.

- **Stack:** React 18 + Vite 5 + Tailwind CSS 3 + React Router 6 + lucide-react
- **Arsitektur:** SPA yang memanggil REST API (JSON) dengan autentikasi token/JWT (SRS 3.4, NFR-05)
- **Responsif:** sidebar di desktop, header + bottom navigation + drawer di mobile (NFR-09)
- **Deploy:** Vercel, terhubung ke REST API PHP/MySQL di Railway (`VITE_USE_MOCK=false`).

---

## Akses

Aplikasi: **https://bringit-phi.vercel.app**

Akun tim demo ada di [AKUN-DUMMY-DEMO.md](../AKUN-DUMMY-DEMO.md).

---

## Struktur folder

```
src/
├── main.jsx, App.jsx           titik masuk aplikasi dan daftar route
├── config/                     constants.js (peran, cabang, level, status), features.js, navigation.js (menu per peran)
├── context/                    AuthContext (sesi & token), ToastContext (notifikasi singkat)
├── hooks/                      useAsync.js (loading, error, reload)
├── lib/                        format.js (Rupiah, tanggal Indonesia), elo.js (rumus ELO)
├── services/                   satu modul per domain (NFR-11)
│   ├── apiClient.js            fetch wrapper + JWT + ApiError
│   ├── authService.js          login, daftar, verifikasi email, kode reset sandi
│   ├── teamService.js          profil tim, statistik, rekomendasi lawan
│   ├── matchmakingService.js   cari lawan dan undangan sparring
│   ├── matchService.js         jadwal, hasil, dan sengketa pertandingan
│   ├── eloService.js           ELO dan leaderboard
│   ├── paymentService.js       Premium dan pembayaran Midtrans
│   ├── bookingService.js       booking wasit/fotografer dan ulasan
│   ├── providerService.js      profil, slot, pesanan, dan pendapatan penyedia
│   ├── adminService.js         verifikasi, moderasi, paket, cabang, transaksi
│   ├── notificationService.js  notifikasi
│   ├── privacyService.js       permintaan privasi dan hapus akun
│   ├── sportService.js         master cabang olahraga
│   └── mock/                   db.js, router.js, recommender.js, matchmakingModel.json
├── components/
│   ├── layout/                 AppShell, AuthLayout, NotificationBell
│   ├── routing/                ProtectedRoute, GuestRoute
│   ├── ui/                     Button, Field, Tabs, Modal, Avatar, StatCard, LineChart, StarRating, …
│   ├── PaymentModal.jsx        langkah pembayaran (redirect Midtrans)
│   ├── SandboxQrisGuide.jsx    panduan QRIS Simulator Sandbox
│   └── ErrorBoundary.jsx       penanganan error tampilan
└── pages/
    ├── auth/                   Login, Register, VerifyEmail, ResetPassword
    ├── team/                   Dashboard, TeamProfile, FindOpponent, Matches, PremiumElo, PaymentFinish, Services, ReportContent
    ├── provider/               ProviderDashboard, ProviderProfile, ProviderSchedule, ProviderOrders, ProviderEarnings
    ├── admin/                  AdminDashboard, AdminPages (verifikasi, moderasi, paket, cabang, transaksi)
    ├── privacy/                PrivacyCenter, DeleteAccount
    ├── legal/                  LegalPage
    └── NotFound.jsx            halaman 404

tests/
├── whitebox.test.mjs           white box ELO + kesetaraan AI JS↔PHP
├── edge.test.mjs               edge test pustaka, AI mock, dan mock API
├── run.mjs, run-whitebox.mjs   runner (bundel esbuild lalu jalankan di Node)
└── ui_blackbox.sh              black box UI dengan agent-browser
```

---

## Pemetaan desain → halaman → kebutuhan

| Desain                      | Route                                   | Use case / FR |
|-----------------------------|-----------------------------------------|---------------|
| Masuk                       | `/masuk`                                | UC-02 · FR-01 |
| Daftar                      | `/daftar`                               | UC-01, UC-12, UC-15 · FR-01 |
| Beranda tim                 | `/tim`                                  | FR-09, FR-20 |
| Profil akun dan tim         | `/tim/profil`                           | UC-03 · FR-02 |
| Cari lawan sparring         | `/tim/cari-lawan` (+ `?tab=masuk/terkirim`) | UC-04 · FR-04, FR-05 |
| Pertandingan                | `/tim/pertandingan` (+ `?tab=undangan/riwayat`) | UC-05, UC-06 · FR-06–FR-09 |
| Premium dan ranking ELO     | `/tim/premium`                          | UC-07, UC-08 · FR-10–FR-13 |
| Jasa wasit dan fotografer   | `/tim/jasa` (+ `?tab=pesanan`)          | UC-09–UC-11 · FR-14, FR-15, FR-17, FR-18, FR-27 |
| Dashboard penyedia jasa     | `/penyedia`, `/penyedia/profil`, `/penyedia/jadwal`, `/penyedia/pesanan`, `/penyedia/riwayat` | UC-12–UC-17 · FR-03, FR-16, FR-19 |
| Admin Bringit               | `/admin`, `/admin/verifikasi`, `/admin/moderasi`, `/admin/paket`, `/admin/cabang`, `/admin/transaksi` | UC-18, UC-19 · FR-21–FR-26 |

Aturan bisnis yang ditegakkan di UI dan mock API:

- Undangan sparring hanya untuk tim dengan cabang olahraga yang sama (FR-05).
- Hasil resmi setelah **kedua tim** mengonfirmasi; skor berbeda → “Laporkan selisih” → sengketa admin (FR-07, FR-08, FR-25).
- ELO dihitung otomatis per cabang (K = 32) **hanya untuk tim Premium** (FR-11); rumus di `src/lib/elo.js`.
- Wasit hanya tampil bila spesialisasinya cocok dengan cabang yang dicari (FR-27).
- Pembayaran gagal → pesanan batal dan tidak dikirim ke penyedia; penyedia menolak → dana dikembalikan (UC-09/10/13/16).
- Wasit/fotografer belum terverifikasi tidak tampil di pencarian dan tidak bisa menerima pesanan (UC-12/15).
- Validasi: format email, kata sandi ≥ 8 karakter huruf+angka, skor bilangan bulat ≥ 0, logo PNG/JPG/WEBP ≤ 2 MB.

---

## Koneksi ke backend

1. Di Vercel, environment variable build:
   ```
   VITE_API_BASE_URL=https://api-production-b3833395.up.railway.app/api
   VITE_USE_MOCK=false
   VITE_SCOPE=full
   ```
   Variabel `VITE_*` dibaca saat build, jadi setiap perubahan perlu **Redeploy** di Vercel.
2. Backend mengembalikan JSON — boleh langsung objek atau dibungkus `{ "data": ... }`.
   Error: status HTTP 4xx/5xx dengan `{ "message": "...", "errors": { "field": "pesan" } }`.
3. Token dikirim sebagai `Authorization: Bearer <token>`; respons 401 otomatis mengeluarkan pengguna.
4. Pembayaran: `POST /payments/checkout` dan `POST /bookings` mengembalikan `redirect_url` Midtrans Snap Sandbox. Browser diarahkan ke hosted checkout Midtrans, lalu halaman selesai meminta backend menyegarkan status transaksi. Jika sesi Snap habis sebelum transaksi dimulai, pengguna dapat membuka ulang checkout; transaksi yang kedaluwarsa setelah QRIS dibuat berstatus gagal. Server Key hanya disimpan pada environment backend. Konfigurasi, notifikasi status, dan batasan refund dijelaskan di README backend.

### Kontrak API (dipakai oleh `src/services`)

| Modul | Endpoint |
|-------|----------|
| Auth | `POST /auth/login` · `POST /auth/register` · `POST /auth/verify-email` · `POST /auth/reset-password {email, code, password}` · `GET /auth/me` · `POST /auth/logout` · `POST /auth/forgot-password {email}` (kirim kode 6 digit) · `POST /auth/resend-verification` · `POST /auth/change-password` |
| Master | `GET /sports` (`?all=1` untuk admin) |
| Tim | `GET/PUT /teams/me` · `POST /teams/me/logo` · `GET /teams/me/stats?sport=` · `GET /teams/me/activities` · `PUT /users/me` |
| Matchmaking | `GET /teams?city=&sport=&level=&sort=elo_nearest\|elo_desc\|wins` · `GET /teams/:id` · `GET /teams/me/recommendations` (3 lawan minggu ini + `win_chance`) · `POST /opponent-requests` · `GET /opponent-requests?box=incoming\|outgoing` · `PATCH /opponent-requests/:id {action: accept\|reject\|cancel}` |
| Pertandingan | `GET /matches?scope=active\|history` · `GET /matches/:id` · `POST /matches/:id/confirm-schedule` · `POST /matches/:id/propose` · `POST /matches/:id/cancel` · `POST /matches/:id/result {my_score, opponent_score, note}` · `POST /matches/:id/result/confirm` · `POST /matches/:id/result/dispute {reason}` |
| ELO & Premium | `GET /elo/me?sport=` · `GET /elo/leaderboard?sport=&city=` · `GET /subscription-plans` · `GET /subscriptions/me` · `POST /payments/checkout {type, plan_id}` · `GET /payments/:id` · `GET /payments/:id/refresh` · `POST /payments/:id/reopen` · `GET /settings/commission` |
| Booking jasa | `GET /providers?type=&city=&sport=&date=` · `GET /providers/:id` · `POST /bookings` · `GET /bookings/me` · `POST /reviews` · `GET /reviews?provider_id=` |
| Penyedia | `GET/PUT /provider/me` · `GET /provider/summary` · `GET /provider/bookings?status=` · `PATCH /provider/bookings/:id {action: accept\|reject\|complete}` · `GET/POST /provider/slots` · `DELETE /provider/slots/:id` · `GET /provider/earnings?period=` |
| Admin | `GET /admin/summary` · `GET /admin/verifications` · `PATCH /admin/verifications/:userId {action, reason}` · `GET /admin/reports` · `PATCH /admin/reports/:id {action: remove\|dismiss}` · `GET /admin/disputes` · `PATCH /admin/disputes/:id` · `GET /admin/plans` · `PUT /admin/plans/:id` · `PUT /admin/commission` · `POST /admin/sports` · `PATCH /admin/sports/:id {active}` · `GET /admin/transactions?type=&status=` |
| Notifikasi | `GET /notifications` · `PATCH /notifications/:id/read` · `POST /notifications/read-all` |

`POST /payments/:id/simulate` hanya berlaku untuk transaksi internal lama pada mode sandbox. Transaksi Midtrans diverifikasi melalui Status API dan tidak dapat diselesaikan lewat endpoint simulasi.

---

## Catatan penyesuaian terhadap desain

- Nama cabang mengikuti SRS 1.3 (Futsal, Basket, Tenis, Padel, **Bulu Tangkis**, Mini Soccer); desain memakai “Badminton”.
- Desain dashboard penyedia menampilkan tab wasit & fotografer sekaligus sebagai contoh. Di aplikasi,
  satu akun memiliki satu peran, sehingga form profil menyesuaikan peran yang login (wasit: spesialisasi
  & lisensi; fotografer: paket, waktu kirim, portofolio).
- Ditambahkan elemen yang dibutuhkan SRS tetapi belum tergambar: tab undangan masuk/terkirim, form daftar
  pemain, ubah kata sandi, panel sengketa admin, notifikasi, modal pembayaran, dan state kosong/error.
- Font Inter di-*bundle* lewat `@fontsource/inter` (tidak bergantung ke Google Fonts)
