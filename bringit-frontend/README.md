`# BRINGIT â€” Frontend

Frontend **Sistem Informasi Pencarian Lawan Sparring BRINGIT**, dibangun dari desain UI
(desktop + mobile) dan mengikuti dokumen SRS & SDD v1.0.

- **Stack:** React 18 + Vite 5 + Tailwind CSS 3 + React Router 6 + lucide-react
- **Arsitektur:** SPA yang memanggil REST API (JSON) dengan autentikasi token/JWT (SRS 3.4, NFR-05)
- **Responsif:** sidebar di desktop, header + bottom navigation + drawer di mobile (NFR-09)
- **Mode backend:** konfigurasi contoh menghubungkan UI ke REST API PHP/MySQL (`VITE_USE_MOCK=false`). Mock API tersedia untuk pengembangan UI melalui `VITE_USE_MOCK=true`.

---

## Menjalankan

```powershell
npm install
Copy-Item .env.example .env
npm run dev                # http://localhost:5173
npm run build              # hasil produksi di folder dist/
```

### Akun demo (mode mock) â€” kata sandi semua: `bringit123`

| Peran      | Email                    | Halaman awal |
|------------|--------------------------|--------------|
| Tim        | kapten@garudaunited.id   | `/tim`       |
| Wasit      | andi@bringit.id          | `/penyedia`  |
| Fotografer | bima@bringit.id          | `/penyedia`  |
| Admin      | admin@bringit.id         | `/admin`     |

Data mock disimpan di `localStorage` (`bringit.mockdb.v1`). Hapus key tersebut untuk mengulang data awal.

---

## Struktur folder

```
src/
â”œâ”€â”€ config/          constants.js (peran, cabang, level, status), navigation.js (menu per peran)
â”œâ”€â”€ context/         AuthContext (sesi & token), ToastContext (notifikasi singkat)
â”œâ”€â”€ hooks/           useAsync / useAction (loading, error, reload)
â”œâ”€â”€ lib/             format.js (Rupiah, tanggal Indonesia), elo.js (rumus ELO)
â”œâ”€â”€ services/        satu modul per domain (NFR-11: matchmaking, ELO, payment, booking terpisah)
â”‚   â”œâ”€â”€ apiClient.js         fetch wrapper + JWT + ApiError + saklar mock
â”‚   â”œâ”€â”€ authService.js       teamService.js       matchmakingService.js   matchService.js
â”‚   â”œâ”€â”€ eloService.js        paymentService.js    bookingService.js       providerService.js
â”‚   â”œâ”€â”€ adminService.js      notificationService.js  sportService.js
â”‚   â””â”€â”€ mock/                db.js (seed data mengikuti ERD) + router.js (handler endpoint)
â”œâ”€â”€ components/
â”‚   â”œâ”€â”€ layout/      AppShell (sidebar/topbar/bottom-nav), AuthLayout, NotificationBell
â”‚   â”œâ”€â”€ routing/     ProtectedRoute (hak akses per peran), GuestRoute
â”‚   â”œâ”€â”€ ui/          Button, Field, Tabs, Avatar, StatCard, Modal, LineChart, StarRating, â€¦
â”‚   â””â”€â”€ PaymentModal.jsx     langkah payment gateway (redirect / sandbox)
â””â”€â”€ pages/
    â”œâ”€â”€ auth/        Login, Register
    â”œâ”€â”€ team/        Dashboard, TeamProfile, FindOpponent, Matches, PremiumElo, Services
    â”œâ”€â”€ provider/    ProviderDashboard, ProviderProfile, ProviderSchedule, ProviderOrders, ProviderEarnings
    â””â”€â”€ admin/       AdminDashboard, AdminPages (verifikasi, moderasi, paket, cabang, transaksi)
```

---

## Pemetaan desain â†’ halaman â†’ kebutuhan

| Desain                      | Route                                   | Use case / FR |
|-----------------------------|-----------------------------------------|---------------|
| Masuk                       | `/masuk`                                | UC-02 Â· FR-01 |
| Daftar                      | `/daftar`                               | UC-01, UC-12, UC-15 Â· FR-01 |
| Beranda tim                 | `/tim`                                  | FR-09, FR-20 |
| Profil akun dan tim         | `/tim/profil`                           | UC-03 Â· FR-02 |
| Cari lawan sparring         | `/tim/cari-lawan` (+ `?tab=masuk/terkirim`) | UC-04 Â· FR-04, FR-05 |
| Pertandingan                | `/tim/pertandingan` (+ `?tab=undangan/riwayat`) | UC-05, UC-06 Â· FR-06â€“FR-09 |
| Premium dan ranking ELO     | `/tim/premium`                          | UC-07, UC-08 Â· FR-10â€“FR-13 |
| Jasa wasit dan fotografer   | `/tim/jasa` (+ `?tab=pesanan`)          | UC-09â€“UC-11 Â· FR-14, FR-15, FR-17, FR-18, FR-27 |
| Dashboard penyedia jasa     | `/penyedia`, `/penyedia/profil`, `/penyedia/jadwal`, `/penyedia/pesanan`, `/penyedia/riwayat` | UC-12â€“UC-17 Â· FR-03, FR-16, FR-19 |
| Admin Bringit               | `/admin`, `/admin/verifikasi`, `/admin/moderasi`, `/admin/paket`, `/admin/cabang`, `/admin/transaksi` | UC-18, UC-19 Â· FR-21â€“FR-26 |

Aturan bisnis yang ditegakkan di UI dan mock API:

- Undangan sparring hanya untuk tim dengan cabang olahraga yang sama (FR-05).
- Hasil resmi setelah **kedua tim** mengonfirmasi; skor berbeda â†’ â€œLaporkan selisihâ€ â†’ sengketa admin (FR-07, FR-08, FR-25).
- ELO dihitung otomatis per cabang (K = 32) **hanya untuk tim Premium** (FR-11); rumus di `src/lib/elo.js`.
- Wasit hanya tampil bila spesialisasinya cocok dengan cabang yang dicari (FR-27).
- Pembayaran gagal â†’ pesanan batal dan tidak dikirim ke penyedia; penyedia menolak â†’ dana dikembalikan (UC-09/10/13/16).
- Wasit/fotografer belum terverifikasi tidak tampil di pencarian dan tidak bisa menerima pesanan (UC-12/15).
- Validasi: format email, kata sandi â‰¥ 8 karakter huruf+angka, skor bilangan bulat â‰¥ 0, logo PNG/JPG/WEBP â‰¤ 2 MB.

---

## Menghubungkan ke backend PHP

1. Ubah `.env`:
   ```
   VITE_API_BASE_URL=http://localhost:8000/api
   VITE_USE_MOCK=false
   ```
2. Saat `npm run dev`, request ke `/api` juga bisa diproxy ke backend (lihat `vite.config.js`).
3. Backend mengembalikan JSON â€” boleh langsung objek atau dibungkus `{ "data": ... }`.
   Error: status HTTP 4xx/5xx dengan `{ "message": "...", "errors": { "field": "pesan" } }`.
4. Token dikirim sebagai `Authorization: Bearer <token>`; respons 401 otomatis mengeluarkan pengguna.
5. Pembayaran: `POST /payments/checkout` dan `POST /bookings` mengembalikan `redirect_url` Midtrans Snap Sandbox. Browser diarahkan ke hosted checkout Midtrans, lalu halaman selesai meminta backend menyegarkan status transaksi. Jika sesi Snap habis sebelum transaksi dimulai, pengguna dapat membuka ulang checkout; transaksi yang kedaluwarsa setelah QRIS dibuat berstatus gagal. Server Key hanya disimpan pada environment backend. Konfigurasi, notifikasi status, dan batasan refund dijelaskan di README backend.

### Kontrak API (dipakai oleh `src/services`)

| Modul | Endpoint |
|-------|----------|
| Auth | `POST /auth/login` · `POST /auth/register` · `POST /auth/verify-email` · `POST /auth/reset-password {email, code, password}` · `GET /auth/me` · `POST /auth/logout` · `POST /auth/forgot-password {email}` (kirim kode 6 digit) · `POST /auth/resend-verification` · `POST /auth/change-password` |
| Master | `GET /sports` (`?all=1` untuk admin) |
| Tim | `GET/PUT /teams/me` Â· `POST /teams/me/logo` Â· `GET /teams/me/stats?sport=` Â· `GET /teams/me/activities` Â· `PUT /users/me` |
| Matchmaking | `GET /teams?city=&sport=&level=&sort=elo_nearest\|elo_desc\|wins` Â· `GET /teams/:id` Â· `GET /teams/me/recommendations` (3 lawan minggu ini + `win_chance`) Â· `POST /opponent-requests` Â· `GET /opponent-requests?box=incoming\|outgoing` Â· `PATCH /opponent-requests/:id {action: accept\|reject\|cancel}` |
| Pertandingan | `GET /matches?scope=active\|history` Â· `GET /matches/:id` Â· `POST /matches/:id/confirm-schedule` Â· `POST /matches/:id/propose` Â· `POST /matches/:id/cancel` Â· `POST /matches/:id/result {my_score, opponent_score, note}` Â· `POST /matches/:id/result/confirm` Â· `POST /matches/:id/result/dispute {reason}` |
| ELO & Premium | `GET /elo/me?sport=` Â· `GET /elo/leaderboard?sport=&city=` Â· `GET /subscription-plans` Â· `GET /subscriptions/me` Â· `POST /payments/checkout {type, plan_id}` Â· `GET /payments/:id` Â· `GET /payments/:id/refresh` Â· `POST /payments/:id/reopen` Â· `GET /settings/commission` |
| Booking jasa | `GET /providers?type=&city=&sport=&date=` Â· `GET /providers/:id` Â· `POST /bookings` Â· `GET /bookings/me` Â· `POST /reviews` Â· `GET /reviews?provider_id=` |
| Penyedia | `GET/PUT /provider/me` Â· `GET /provider/summary` Â· `GET /provider/bookings?status=` Â· `PATCH /provider/bookings/:id {action: accept\|reject\|complete}` Â· `GET/POST /provider/slots` Â· `DELETE /provider/slots/:id` Â· `GET /provider/earnings?period=` |
| Admin | `GET /admin/summary` Â· `GET /admin/verifications` Â· `PATCH /admin/verifications/:userId {action, reason}` Â· `GET /admin/reports` Â· `PATCH /admin/reports/:id {action: remove\|dismiss}` Â· `GET /admin/disputes` Â· `PATCH /admin/disputes/:id` Â· `GET /admin/plans` Â· `PUT /admin/plans/:id` Â· `PUT /admin/commission` Â· `POST /admin/sports` Â· `PATCH /admin/sports/:id {active}` Â· `GET /admin/transactions?type=&status=` |
| Notifikasi | `GET /notifications` Â· `PATCH /notifications/:id/read` Â· `POST /notifications/read-all` |

`POST /payments/:id/simulate` hanya berlaku untuk transaksi internal lama pada mode sandbox. Transaksi Midtrans diverifikasi melalui Status API dan tidak dapat diselesaikan lewat endpoint simulasi.

---

## Catatan penyesuaian terhadap desain

- Nama cabang mengikuti SRS 1.3 (Futsal, Basket, Tenis, Padel, **Bulu Tangkis**, Mini Soccer); desain memakai â€œBadmintonâ€.
- Desain dashboard penyedia menampilkan tab wasit & fotografer sekaligus sebagai contoh. Di aplikasi,
  satu akun memiliki satu peran, sehingga form profil menyesuaikan peran yang login (wasit: spesialisasi
  & lisensi; fotografer: paket, waktu kirim, portofolio).
- Ditambahkan elemen yang dibutuhkan SRS tetapi belum tergambar: tab undangan masuk/terkirim, form daftar
  pemain, ubah kata sandi, panel sengketa admin, notifikasi, modal pembayaran, dan state kosong/error.
- Font Inter di-*bundle* lewat `@fontsource/inter` (tidak bergantung ke Google Fonts)
