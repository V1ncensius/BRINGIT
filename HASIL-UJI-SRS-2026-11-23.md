# Hasil uji SRS/SDD BRINGIT — 23 November 2026

## Lingkungan

- Backend PHP 8.0.30, MariaDB 10.4.32, API `127.0.0.1:8000`, frontend Vite `127.0.0.1:5173`.
- Midtrans terhubung ke Sandbox. Semua pembayaran yang dibuat dalam pengujian adalah transaksi uji.
- Akun, pertandingan, provider, booking, dan dataset 50 tim sementara dibuat khusus untuk QA lalu dihapus dari database lokal. Satu order Virtual Account yang sengaja dibiarkan pending dibatalkan di Sandbox sebelum data lokal dibersihkan.
- Sebanyak 19 berkas PHP lolos lint; migration sampai `013` diterapkan; production build frontend berhasil.

## Ringkasan hasil

| Area | Status | Ringkasan |
|---|---|---|
| Alur sparring, jadwal, hasil, notifikasi, ELO | Lulus | Dua tim uji menyelesaikan alur sampai final. ELO +16/−16 tercatat satu kali per tim. |
| Pencarian dan pemesanan wasit/fotografer | Lulus | Kedua tipe ditemukan sesuai filter; pembayaran, respons, penyelesaian, ulasan, dan pendapatan diuji. |
| Midtrans Sandbox | Lulus untuk skenario yang diuji | Pembayaran sukses/pending/deny, transaksi QRIS expire, notifikasi duplikat, cancel, dan refund setelah settlement diuji. |
| Administrasi dan otorisasi | Lulus | Ringkasan, verifikasi, moderasi, sengketa, paket/komisi, cabang, laporan transaksi, dan penolakan akses lintas peran diuji. |
| Performa | Lulus untuk ukuran yang diuji | Pencarian 50 kandidat rata-rata 183 ms, maksimum 297 ms. Finalisasi hasil/ELO 59 ms. Belum ada uji beban/concurrency. |
| Privasi | Lulus untuk alur aplikasi | Ekspor JSON, review/approval penghapusan, anonimisasi, dan pencabutan token diuji. Naskah legal resmi masih belum tersedia. |
| Backup/restore lokal | Lulus manual | Dump database dipulihkan ke database sementara dan jumlah tabel data cocok. Scheduler Docker/off-site backup belum diuji. |
| Mobile | Lulus terbatas | Dashboard tim, pencarian sparring, pusat privasi, dan dashboard admin tidak overflow horizontal pada lebar 320/390 px. Tidak semua halaman/perangkat diuji. |

## 1. FR: alur fungsional

### Tim, jadwal, hasil, dan ELO

- Tim QA A mengirim undangan ke Tim QA B; undangan tampil pada kotak masuk dan notifikasi penerima.
- Tim B menerima undangan. Tim B lalu mengusulkan perubahan jadwal; Tim A menyetujuinya. Status laga `scheduled` dan tanggal/lokasi baru tersimpan.
- Tim B melaporkan skor 3–1. Konfirmasi satu pihak saja tetap `result_pending`; setelah pihak kedua mengonfirmasi, laga menjadi `final`.
- Finalisasi menjalankan ELO dalam **59 ms**. Selisih tersimpan `+16` dan `−16` sesuai skor dan rating awal 1000. Satu baris riwayat tercatat per tim; konfirmasi ulang ditolak karena laga sudah final.
- Notifikasi permintaan, penerimaan, jadwal, laporan hasil, dan finalisasi muncul untuk pihak yang sesuai.
- Form sparring juga dikirim melalui UI pada viewport 390 px; undangan terlihat di tab “Undangan terkirim” dan diterima API.

### Penyedia, booking, ulasan, pendapatan

- Pencarian fotografer menemukan provider yang terverifikasi dan tersedia. Pencarian wasit menemukan wasit Futsal; filter cabang Basket tidak menampilkan wasit yang tidak memiliki spesialisasi tersebut.
- Fotografer: booking Rp100.000 dikenai biaya tim 5% (total Rp105.000); setelah pembayaran, provider menerima dan menyelesaikan pesanan; tim memberi rating 5. Booking/pembayaran berakhir `done`, ulasan tersimpan, pendapatan bersih provider Rp90.000, rating rata-rata 5.
- Wasit: booking Rp350.000 dengan biaya tim 5% (total Rp367.500); provider menerima/menyelesaikan; ulasan rating 5 tersimpan; pendapatan bersih Rp315.000 sesuai komisi 10%.
- Konflik slot booking tidak diuji paralel/concurrent.

## 2. Midtrans Sandbox

- Checkout Premium berhasil membuka hosted Snap Sandbox. Kartu uji sukses menghasilkan status gateway `capture`; refresh backend menyinkronkan pembayaran menjadi `success` dan membuat tepat satu langganan.
- Notifikasi untuk order sukses yang sama dikirim dua kali. Endpoint menerima keduanya; jumlah langganan tetap satu dan status tetap sukses.
- Kartu ditolak mengembalikan `deny`. Setelah perbaikan, transaksi lokal tetap `pending` dan booking tetap `awaiting_payment`. Percobaan ulang dengan kartu uji sukses pada order yang sama menghasilkan pembayaran `held` dan booking `pending`. Perilaku retry ini sesuai alur Snap yang mengizinkan percobaan ulang selama transaksi belum terminal ([panduan percobaan pembayaran Sandbox](https://docs.midtrans.com/docs/testing-payment-on-sandbox), [fitur Snap dan percobaan ulang](https://docs.midtrans.com/docs/snap-advanced-feature)).
- BCA Virtual Account menghasilkan status `pending` di Midtrans dan database; booking belum masuk inbox provider. Order QA dibatalkan sebelum cleanup; status gateway akhirnya `cancel`.
- Penolakan booking yang telah dibayar diuji: transaksi kartu `capture` dibatalkan di Midtrans; setelah sinkronisasi, booking `rejected`, pembayaran lokal `failed` dengan gateway `cancel`, dan slot dilepas. Midtrans mendukung cancel untuk transaksi kartu `capture` yang belum settlement ([panduan cancel transaksi](https://docs.midtrans.com/docs/how-can-i-cancel-a-transaction)).
- Kedaluwarsa transaksi QRIS diuji secara nyata di Sandbox dengan expiry 5 menit: Midtrans mengembalikan `expire`, pembayaran lokal menjadi `failed`, dan tidak ada subscription aktif. Expiry Virtual Account dengan tenggat default sekitar 24 jam belum ditunggu sampai habis.
- Refund untuk transaksi `settlement` juga diuji saat provider menolak booking: Midtrans dan database lokal berakhir `refund`/`refunded`, booking `rejected`, dan slot tersedia kembali.

## 3. Admin dan hak akses

- Admin memperoleh HTTP 200 untuk ringkasan, verifikasi, laporan moderasi, sengketa, paket, transaksi, permintaan privasi, dan master cabang.
- Akun tim, wasit, dan fotografer menerima HTTP 403 pada endpoint admin yang diuji. Percobaan tulis tim ke verifikasi, moderasi, sengketa, privasi, paket, komisi, dan cabang juga ditolak HTTP 403.
- Penyimpanan paket dan komisi diuji dengan nilai yang sama seperti konfigurasi aktif. Cabang QA sementara ditambah lalu dinonaktifkan dan dibersihkan.
- Laporan konten QA yang terhubung ke profil tim menyembunyikan target dan mencatat keputusan. Sengketa QA ditetapkan admin menjadi hasil final.
- Verifikasi akun fotografer tanpa portofolio serta wasit tanpa sertifikat cabang ditolak HTTP 409. Tidak ada persetujuan tanpa dokumen wajib.
- Filter transaksi admin untuk `subscription` + `success` hanya mengembalikan transaksi yang cocok.

## 4. Performa, indeks, dan pertumbuhan data

- Dataset QA berisi tepat 50 tim kandidat dengan cabang sama. Sepuluh permintaan pencarian memerlukan **107–297 ms**, rata-rata **182,6 ms**; batas SRS ≤3 detik tercapai pada dataset ini.
- Finalisasi hasil beserta perhitungan ELO memerlukan **59 ms**; batas <5 detik tercapai pada dataset ini.
- `EXPLAIN` awal menunjukkan filter kota pada `teams` melakukan full scan. Migration `013_team_city_index.sql` menambah indeks `(city, verified)`. Setelah migration, `EXPLAIN` menggunakan `idx_teams_city_verified` dengan estimasi 17 baris pada dataset lokal; query leaderboard memakai indeks cabang `team_sports`, PK tim, dan PK rating ELO.
- Indeks pertandingan per tim/status, booking per provider/status/tanggal, dan slot provider/tanggal juga tersedia dan dipakai oleh query yang diperiksa.
- **Batas:** hanya 50 kandidat dan pemanggilan serial dari localhost; belum ada uji ratusan ribu data, concurrent users, throughput, atau profil query jangka panjang. Hasil ini tidak membuktikan skala produksi.

## 5. Privasi dan dokumen legal

- Ekspor JSON menghasilkan profil tim, pembayaran, dan permintaan ekspor berstatus selesai.
- Akun QA mengajukan penghapusan dengan konfirmasi kata sandi. Admin menandai permintaan ditinjau lalu menyetujui. Pengenal akun disamarkan, label transaksi dianonimkan, status permintaan selesai, dan JWT lama ditolak HTTP 401.
- Link UI Privasi dan Ketentuan membuka halaman, tetapi keduanya menyatakan **naskah resmi sedang disiapkan**. Tanpa naskah resmi, kepatuhan legal tidak dapat dinyatakan selesai.
- Retensi transaksi/dokumen dan tinjauan kepatuhan UU PDP belum dibuktikan oleh tes ini.

## 6. Backup, keamanan, stabilitas

- `mysqldump --single-transaction` menghasilkan dump 242.621 byte. Dump dipulihkan ke database scratch; jumlah baris users/teams/payments/matches cocok (79/72/17/11 pada saat dump). Database scratch dan dump uji dihapus setelah verifikasi.
- Uji ini membuktikan restore manual lokal, bukan job backup Docker, enkripsi/off-site, atau prosedur pemulihan server.
- Kontrol role diuji seperti bagian admin. Tidak ada uji penetrasi, TLS publik, secret rotation, pemeriksaan malware dokumen, stress test, atau pemantauan uptime.
- Target uptime 99% membutuhkan pemantauan berperiode; tidak dapat dibuktikan dari satu sesi QA. Docker tidak tersedia/berjalan pada host ini.
- Browser QA berjalan pada Chrome 157 dan memberi peringatan bahwa Chrome 158 lebih baru. Pemeriksaan UI berhasil, tetapi hasil ini bukan audit keamanan browser terkini.

## 7. Mobile dan alur 3–4 langkah

- Dashboard tim, halaman pencarian lawan, pusat privasi, dan ringkasan admin diperiksa pada lebar 390 px; dashboard tim, pencarian, dan privasi juga diperiksa pada 320 px. `documentElement.scrollWidth` sama dengan viewport; tidak terlihat overflow horizontal.
- Alur sparring UI berhasil melalui pencarian, jadwal/lokasi, dan pengiriman undangan. Pengisian tanggal/waktu/lokasi merupakan input di dalam form, sehingga jumlah “langkah” bergantung cara SRS menghitung input versus aksi; belum ada pencatat langkah formal untuk memastikan batas 3–4.
- Belum seluruh halaman diuji pada perangkat fisik, orientasi landscape, pembesaran teks, atau audit aksesibilitas.

## Bug yang ditemukan dan diperbaiki

1. **Ringkasan admin HTTP 500.** Alias SQL `high_priority` bentrok dengan keyword MariaDB. Alias dikutip; endpoint sekarang mengembalikan ringkasan 200.
2. **Penolakan kartu mematikan order yang masih dapat dicoba ulang.** `deny` sebelumnya menandai pembayaran gagal dan membatalkan booking, sehingga percobaan sukses berikutnya menjadi tidak konsisten. `deny` sekarang mempertahankan status lokal pending; transaksi terminal `cancel`/`expire`/`failure` tetap diperlakukan gagal. Percobaan deny lalu sukses pada order sama lulus setelah perbaikan.
3. **Cancel Midtrans mengirim `[]` dan gagal HTTP 500.** Endpoint memerlukan objek JSON kosong `{}`. Payload cancel diperbaiki; pengujian booking berbayar yang ditolak kini menyinkronkan `cancel` di Midtrans dan melepas slot setelah penolakan lokal.
4. **Filter kota belum memiliki indeks.** Ditambahkan migration 013 dan `EXPLAIN` sesudahnya menggunakan indeks baru.

## Pengujian lanjutan butir 1–5 — 23 November 2026

Pengujian ini melanjutkan alur yang belum lengkap pada laporan sebelumnya. Transaksi Midtrans dibuat di Sandbox. Fixture QA sementara menggunakan akun dan data khusus, lalu dibersihkan setelah pengujian.

| Butir | Hasil | Bukti terbaru |
|---|---|---|
| 1. Alur inti FR | Lulus | Dua tim menyelesaikan pencarian, validasi cabang olahraga, undangan, revisi jadwal, konfirmasi skor dua pihak, riwayat, notifikasi, dan ELO. Pencarian provider dan alur jasa juga diuji sampai review/pendapatan. |
| 2. Midtrans Sandbox | Lulus untuk skenario yang diuji | QRIS sukses dan expire; notifikasi duplikat; pembayaran booking dan ulasan; refund sesudah provider menolak booking yang sudah settlement; sesi Snap tanpa transaksi dipulihkan. Pending VA, deny/retry, serta cancel juga diuji. |
| 3. Admin dan hak akses | Lulus | Tujuh endpoint baca admin mengembalikan 200 untuk admin dan 403 untuk tim, wasit, serta fotografer. Pengujian tindakan tulis admin tercatat pada laporan sebelumnya. |
| 4. Performa | Lulus untuk batas NFR-01/02 pada dataset lokal | 50 hasil pencarian: rata-rata 194,9 ms, maksimum 275,6 ms, p95 242,7 ms. `EXPLAIN` menggunakan `idx_teams_city_verified`. Finalisasi ELO 28,8 ms. |
| 5. Privasi | Lulus untuk alur aplikasi | Ekspor hanya memuat akun sendiri; permintaan hapus diverifikasi dengan kata sandi, masuk tahap review, disetujui admin, dianonimkan, dan JWT lama mendapat 401. |

### Rincian transaksi dan bug yang ditemukan

- QRIS Sandbox ditampilkan oleh Snap dan berhasil dikenali QRIS Simulator Midtrans pada alamat `/v2/qris/index`. Status remote `settlement` tersinkron ke BRINGIT; booking menjadi `held`/menunggu provider, lalu berakhir `done` setelah diterima dan diselesaikan. Review tersimpan. Notifikasi QRIS yang sama dikirim dua kali dan kedua respons 200 tanpa menggandakan booking.
- Booking QRIS kedua diselesaikan di simulator. Saat provider menolak pesanan setelah settlement, BRINGIT berhasil meminta refund Midtrans; hasil akhir lokal `payment=refunded`, `gateway_status=refund`, `booking=rejected`.
- Sesi Snap yang kedaluwarsa sebelum pengguna memilih metode tidak memiliki transaksi Core API. Midtrans mengembalikan HTTP 200 dengan `status_code=404`. Sebelum perbaikan, refresh BRINGIT salah mengembalikan 422 karena menganggap `order_id` hilang sebagai respons tidak valid.
- Transaksi QRIS terpisah dibiarkan tidak dibayar sampai timer Sandbox 5 menit habis. Refresh berikutnya mengembalikan `status=failed`, `gateway_status=expire`; database menunjukkan nol subscription aktif untuk tim tersebut. Akun dan transaksi fixture dihapus sesudah pencatatan.
- **Perbaikan:** `MidtransGateway::status` kini mengenali respons `status_code=404` sebagai sesi yang belum menghasilkan transaksi. Refresh menyimpan penanda `not_started`; halaman status menampilkan aksi **Buka ulang checkout**. Endpoint baru memeriksa status Midtrans dan membuat ulang token dengan order ID yang sama hanya jika transaksi memang belum dimulai. Checkout yang sudah berjalan tidak dapat dibuka ulang, dan pembayaran milik tim lain ditolak.
- Pengujian UI menjalankan aksi pemulihan tersebut sampai kembali ke hosted Snap Sandbox. Callback `error` juga diarahkan ke halaman status BRINGIT agar kegagalan/expiry tidak mengirim pengguna ke alamat default.
- Tautan QRIS Simulator yang semula memakai jalur lama menghasilkan 404; tautan pada Premium dan pemesanan jasa sudah diperbaiki ke URL simulator Midtrans saat ini.

### Batas bukti

- NFR-01 diuji pada 50 tim yang diminta SRS; hasil ini tidak membuktikan kapasitas saat konkurensi tinggi atau skala produksi.
- Naskah legal Privasi/Ketentuan resmi serta retensi data berdasarkan kebijakan organisasi tetap memerlukan tinjauan terpisah; kelulusan butir 5 di sini hanya untuk alur ekspor, review, penghapusan/anonymisasi aplikasi, dan pencabutan sesi.
- Pembayaran yang diuji berada di Sandbox dan tidak memindahkan dana sungguhan. QR Sandbox sukses diuji memakai simulator Midtrans, sedangkan transaksi expiry sengaja tidak dibayar.
- PHP lint untuk berkas yang berubah dan production build Vite berhasil setelah perbaikan.
