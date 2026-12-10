# Laporan Pengujian BRINGIT

Tanggal pengujian: **11 Desember 2026** · Kode yang diuji: commit dasar `a98e588` (sebelum perbaikan) dan perubahan di commit laporan ini (sesudah perbaikan).

Laporan ini dibuat otomatis oleh `bringit-backend/tests/build_report.py` dari berkas hasil di `test-results/`. Kolom **Sebelum** berasal dari menjalankan versi final seluruh tes terhadap kode lama, sehingga perbandingannya setara.

## 1. Ringkasan

| Suite | Cakupan | Kasus | Lulus sebelum perbaikan | Lulus sesudah perbaikan |
|---|---|---:|---:|---:|
| White box backend | Unit PHP: basis path & cabang (JWT, validasi, rate limit, AI, kontak lawan, kode reset) | 74 | 74/74 | **74/74** |
| Edge unit backend | Unit PHP: nilai ekstrem, tipe salah, properti pada ribuan input acak | 143 | 137/143 | **143/143** |
| Black box API | REST API per use case: EP, BVA, state transition, decision table, error guessing | 99 | 99/99 | **99/99** |
| Edge API | REST API: protokol, token, hak akses, fuzzing body/path/query, logika bisnis, race, latensi | 314 | 302/314 | **314/314** |
| White box frontend | Rumus ELO & kesetaraan modul AI JS dengan PHP | 35 | 35/35 | **35/35** |
| Edge frontend | Pustaka format/ELO, AI mock, kesetaraan JS=PHP (400 input acak/fungsi), mock API | 92 | 85/92 | **92/92** |
| Black box UI | Browser sungguhan (agent-browser): alur login, cari lawan, reset sandi, XSS, layar 375 px | 22 | 20/22 | **22/22** |
| **Total** | | **779** | **752/779** | **779/779** |

Selain kasus di atas, suite Edge API mengirim **1.872 permintaan fuzzing body** (33 endpoint × setiap field × 18 jenis nilai tidak wajar), ditambah fuzzing 22 path parameter × 11 id aneh dan 12 endpoint query × 8 jenis nilai. Uji berbasis properti di suite unit menjalankan lebih dari **10.000 input acak** (nomor HP, jadwal, vektor fitur AI, pasangan ELO, mutasi token JWT).

**Kesimpulan:** pengujian menemukan **12 bug** (7 backend, 5 frontend) yang semuanya sudah diperbaiki. Setelah perbaikan, 779 dari 779 kasus lulus dan tidak ada permintaan fuzzing yang menghasilkan error 5xx.

### Lingkungan

| Komponen | Versi |
|---|---|
| Sistem operasi | Windows 11 (lokal) |
| PHP | 8.3.30 (server bawaan `php -S`) |
| MySQL | 8.4.3, database uji `bringit_test` (di-reset sebelum setiap suite) |
| Node.js | 24.19.0 (bundel uji dengan esbuild) |
| Python | 3.12.10 (pengirim permintaan HTTP) |
| Browser otomatis | agent-browser 0.45.0 (Chromium), Vite dev server |
| Konfigurasi uji | app_env=local, app_debug=true (pesan error 500 menampilkan penyebab), MAIL_DRIVER=log, tanpa kunci Midtrans |

## 2. Bug yang ditemukan dan perbaikannya

| # | Bagian | Temuan | Dampak | Tingkat | Bukti (ID uji) | Perbaikan |
|---|---|---|---|---|---|---|
| 1 | Backend | Field teks yang dikirim sebagai array/objek membuat server error 500 (`trim()`, `password_verify()`, `preg_match()` menerima non-string) | Siapa pun dapat memicu error 500 di 4 endpoint: ganti sandi, ubah akun, kirim undangan, usul jadwal. Pesan produksi tetap generik (tidak membocorkan data) | Sedang | EA-FZB-07, EA-FZB-09, EA-FZB-12, EA-FZB-14 | Helper `Http::text()` mengubah nilai non-string menjadi teks kosong sehingga validasi membalas 422 |
| 2 | Backend | Teks yang melebihi panjang kolom database membuat error 500 (nama akun, catatan undangan/usulan jadwal, nama & fitur paket, nama cabang) | Catatan undangan > 255 karakter (mudah terjadi lewat formulir) gagal dengan error 500, bukan pesan yang jelas | Sedang | EA-BIZ-078, EA-FZB-09, EA-FZB-14, EA-FZB-30, EA-FZB-32 | Validasi panjang maksimal sesuai kolom (nama 100, catatan 255, nama paket 100, fitur 255, nama cabang 50) dengan pesan 422 |
| 3 | Backend | Byte null pada tanggal/jam membuat `DateTimeImmutable::createFromFormat()` melempar ValueError (500) | Error 500 di kirim undangan dan usul jadwal | Rendah | EA-FZB-12, EA-FZB-14 | Helper `Http::date()` memeriksa pola YYYY-MM-DD dan keberadaan tanggal di kalender sebelum diproses |
| 4 | Backend | Angka di luar rentang kolom membuat error 500: `target_id` laporan negatif, pengalaman penyedia 10^20 tahun | Error 500 di kirim laporan dan ubah profil penyedia | Rendah | EA-FZB-17, EA-FZB-23 | Validasi rentang: target_id >= 1, pengalaman 0-80 tahun |
| 5 | Backend | Parameter query berbentuk array (`?status[]=x`) membuat error 500 | Error 500 di daftar pesanan penyedia (dan berpotensi di daftar transaksi admin) | Rendah | EA-FZQ-06 | Parameter `status` hanya dipakai bila bertipe string |
| 6 | Backend | Kata sandi lebih dari 72 byte dipotong diam-diam oleh bcrypt: sandi 83 karakter bisa dibuka dengan 72 karakter pertama + akhiran apa pun | Bagian sandi setelah karakter ke-72 tidak pernah diperiksa, sehingga kekuatan sandi panjang lebih rendah daripada yang dikira pengguna | Sedang (keamanan) | EA-AUT-20, EU-PW-03, EU-PW-05 | Sandi dibatasi 8-72 karakter di backend (registrasi, atur ulang, ganti sandi) dan di formulir frontend |
| 7 | Backend | Validasi nomor HP terlalu longgar: baris baru/tab diterima, nomor > 15 digit (batas E.164) diterima, awalan internasional `00` tidak dinormalisasi | Nomor `0062812...` lolos cek nomor ganda karena dianggap berbeda dari `0812...`; nomor berisi baris baru tersimpan di database | Sedang | EU-PH-04, EU-PH-06, EU-PH-13, EU-PH-28, EA-BIZ-021 | Pemisah hanya spasi/tanda hubung, maksimal 15 digit setelah dinormalisasi ke 62, awalan 00 dibuang saat normalisasi |
| 8 | Frontend | Kolom kode atur ulang sandi memakai `maxLength=6`, sehingga browser memotong teks tempelan sebelum huruf/spasi disaring | Menempel kode dari email seperti "123 456" menghasilkan "12345"; pengguna mengira kodenya salah | Sedang | UI-14, UI-15 | `maxLength` dihapus; penyaringan angka dan batas 6 digit dilakukan di handler |
| 9 | Frontend | Inisial avatar: nama `null` membuat komponen crash, nama diawali emoji menghasilkan karakter rusak (setengah surrogate UTF-16) | Avatar tim bernama emoji (nama emoji diterima saat registrasi) tampil sebagai kotak rusak | Rendah | EF-FMT-32, EF-FMT-33 | `initials()` aman untuk null dan mengambil huruf pertama per code point (`Array.from`) |
| 10 | Frontend | Tanggal tidak valid tampil sebagai "NaN undefined NaN" atau bergulir diam-diam (2026-02-30 menjadi 2 Maret 2026) | Tampilan tanggal salah tanpa peringatan bila data tanggal rusak | Rendah | EF-FMT-13, EF-FMT-14 | Tanggal mustahil/kosong ditampilkan sebagai "—" |
| 11 | Frontend | Rentang jam (`timeRange`) menampilkan "NaN" untuk durasi bukan angka dan jam negatif untuk durasi negatif | Teks jadwal rusak di kartu pertandingan bila data durasi tidak wajar | Rendah | EF-FMT-27, EF-FMT-28 | Durasi tidak valid menampilkan jam mulai saja; jam akhir dihitung modulo 24 jam |
| 12 | Frontend | Skor AI di mode demo (mock) menjadi NaN bila ada fitur yang hilang, berbeda dengan backend PHP yang menganggapnya 0 | Hanya mode demo tanpa backend; kartu lawan menampilkan "Cocok NaN%" | Rendah | EF-AI-08 | Fitur hilang dianggap 0, sama dengan PHP |

### Rincian error 5xx dari fuzzing sebelum perbaikan

| Endpoint | Field | Nilai uji | Status | Penyebab (pesan debug) |
|---|---|---|---:|---|
| `POST /auth/change-password` | `current_password` | array kosong | 500 | password_verify(): Argument #1 ($password) must be of type string, array given |
| `POST /auth/change-password` | `current_password` | array teks | 500 | password_verify(): Argument #1 ($password) must be of type string, array given |
| `POST /auth/change-password` | `current_password` | objek | 500 | password_verify(): Argument #1 ($password) must be of type string, array given |
| `PUT /users/me` | `name` | array kosong | 500 | trim(): Argument #1 ($string) must be of type string, array given |
| `PUT /users/me` | `name` | array teks | 500 | trim(): Argument #1 ($string) must be of type string, array given |
| `PUT /users/me` | `name` | objek | 500 | trim(): Argument #1 ($string) must be of type string, array given |
| `PUT /users/me` | `name` | string 20 ribu | 500 | SQLSTATE[22001]: String data, right truncated: 1406 Data too long for column 'name' at row 1 |
| `PUT /users/me` | `email` | array kosong | 500 | preg_match(): Argument #2 ($subject) must be of type string, array given |
| `PUT /users/me` | `email` | array teks | 500 | preg_match(): Argument #2 ($subject) must be of type string, array given |
| `PUT /users/me` | `email` | objek | 500 | preg_match(): Argument #2 ($subject) must be of type string, array given |
| `POST /opponent-requests` | `date` | byte null | 500 | DateTimeImmutable::createFromFormat(): Argument #2 ($datetime) must not contain any null bytes |
| `POST /opponent-requests` | `location` | array kosong | 500 | trim(): Argument #1 ($string) must be of type string, array given |
| `POST /opponent-requests` | `location` | array teks | 500 | trim(): Argument #1 ($string) must be of type string, array given |
| `POST /opponent-requests` | `location` | objek | 500 | trim(): Argument #1 ($string) must be of type string, array given |
| `POST /matches/1/propose` | `date` | byte null | 500 | DateTimeImmutable::createFromFormat(): Argument #2 ($datetime) must not contain any null bytes |
| `POST /matches/1/propose` | `time` | byte null | 500 | DateTimeImmutable::createFromFormat(): Argument #2 ($datetime) must not contain any null bytes |
| `POST /matches/1/propose` | `location` | array kosong | 500 | trim(): Argument #1 ($string) must be of type string, array given |
| `POST /matches/1/propose` | `location` | array teks | 500 | trim(): Argument #1 ($string) must be of type string, array given |
| `POST /matches/1/propose` | `location` | objek | 500 | trim(): Argument #1 ($string) must be of type string, array given |
| `POST /matches/1/propose` | `note` | string 20 ribu | 500 | SQLSTATE[22001]: String data, right truncated: 1406 Data too long for column 'proposal_note' at row 1 |
| `POST /reports` | `target_id` | angka negatif | 500 | SQLSTATE[22003]: Numeric value out of range: 1264 Out of range value for column 'target_id' at row 1 |
| `PUT /provider/me` | `experience_years` | angka raksasa | 500 | SQLSTATE[22003]: Numeric value out of range: 1264 Out of range value for column 'experience_years' at row 1 |
| `PUT /admin/plans/1` | `name` | string 20 ribu | 500 | SQLSTATE[22001]: String data, right truncated: 1406 Data too long for column 'name' at row 1 |
| `PUT /admin/plans/1` | `features` | string 20 ribu | 500 | SQLSTATE[22001]: String data, right truncated: 1406 Data too long for column 'features' at row 1 |
| `POST /admin/sports` | `name` | string 20 ribu | 500 | SQLSTATE[22001]: String data, right truncated: 1406 Data too long for column 'name' at row 1 |

Setelah perbaikan, kelompok yang sama: **0 error 5xx**.

## 3. Hasil investigasi yang bukan bug

Kasus berikut sempat gagal atau tampak janggal, lalu diperiksa ke kode. Perilakunya disengaja atau masalahnya ada di data/skrip uji, sehingga yang dikoreksi adalah tesnya.

| Kasus | Hasil investigasi |
|---|---|
| Tim penginput hasil mengonfirmasi hasilnya sendiri (EA-BIZ) | Disengaja: hasil final butuh konfirmasi kedua tim. Konfirmasi penginput hanya mencatat persetujuannya sendiri; status tetap `result_pending` sampai lawan mengonfirmasi. |
| Revisi skor saat menunggu konfirmasi diterima (EA-BIZ) | Disengaja (FR-08): skor boleh diperbarui, dan konfirmasi sebelumnya otomatis direset. |
| Level tim tidak dikenal ("Profesional") membalas 200 (EA-BIZ) | Disengaja: nilai tidak valid diabaikan dan level lama dipertahankan. |
| Path `/teams/1.5`, `/teams/1 OR 1=1` membalas 200 (EA-FZP) | PHP `(int)` membaca awalan angka sebagai id 1. Tidak ada injeksi SQL (prepared statement) dan hak akses tetap diperiksa. Dicatat sebagai parsing longgar, bukan celah. |
| `GET /teams/:id/logo` membalas 404 tanpa JSON (EA-FZP) | Endpoint berkas gambar, bukan JSON API; 404 kosong sudah tepat. |
| Checkout premium yang valid membalas 502 (EA-FZB-18) | Lingkungan uji tidak punya kunci Midtrans sehingga gateway menolak (HTTP 405). Galat dependensi eksternal, bukan bug aplikasi; validasi sebelum memanggil Midtrans berjalan benar. |
| BB-60 (ELO tim premium) dan BB-62 (pesan jasa tanpa pertandingan) gagal di awal | Data uji: seed demo hanya membuat transaksi premium (tanpa langganan aktif) dan penyedia masih berstatus pending. Tes kini menyiapkan prasyaratnya sendiri dan lulus; perilaku aplikasi (403 non-premium, 404 penyedia belum terverifikasi) sudah benar. |
| Selisih 1 poin antara `score` dan `probability` AI (EU-AI) | Pembulatan: skor dihitung dari probabilitas penuh, sedangkan probabilitas ditampilkan 4 desimal. |
| Artefak skrip uji yang diperbaiki | Zona waktu klien MySQL (+08:00) berbeda dengan aplikasi (+07:00); kuota 20 undangan/hari habis oleh uji sebelumnya; fuzzing path menonaktifkan cabang Futsal; karakter unicode belum di-encode di URL. Semuanya diperbaiki di skrip uji, bukan di aplikasi. |

## 4. Keterbatasan pengujian

- **Uji race condition belum konklusif.** Server bawaan PHP di Windows memproses permintaan satu per satu, sehingga 6-10 permintaan "bersamaan" di EA-CON sebenarnya diproses berurutan. Hasil lulus di sana belum membuktikan tidak ada race. Secara kode, penerimaan undangan sudah aman (UPDATE bersyarat dalam transaksi), tetapi cek email/nomor HP ganda saat registrasi bersifat cek-lalu-simpan: email terlindungi indeks UNIQUE di database, sedangkan nomor HP hanya dicek aplikasi (indeks biasa), sehingga dua pendaftaran yang benar-benar bersamaan dengan nomor sama secara teori masih bisa lolos. Sebaiknya diuji ulang di server multi-proses (Apache/Railway).
- Pengujian dilakukan di database uji lokal, bukan di produksi Railway/Vercel. Produksi hanya diuji baca (health check dan endpoint yang sudah diverifikasi pada sesi sebelumnya).
- Pembayaran Midtrans tidak diuji ujung ke ujung karena lingkungan uji tidak punya kunci sandbox.
- Pengiriman email Brevo tidak diuji (driver `log`); isi email dan alurnya diuji lewat log dan database.
- Latensi (EA-PRF) diukur di mesin lokal dengan server satu proses; angkanya hanya pembanding kasar, bukan uji beban.
- Model AI dilatih dari data sintetis; pengujian memastikan kode inferensinya benar dan konsisten (monoton, terbatas 0-100, JS = PHP), bukan akurasi prediksinya terhadap perilaku tim sungguhan.

## 5. Rincian setiap kasus

Status: ✅ lulus · ❌ gagal. Kolom **Sebelum** menunjukkan hasil kasus yang sama terhadap kode lama (— bila kasus belum ada).

### 5.1 White box backend — 74/74 lulus

_Unit PHP: basis path & cabang (JWT, validasi, rate limit, AI, kontak lawan, kode reset)_

**Jwt::issue/verify** (1/1)

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| WB-01 | P1 token valid -&gt; klaim | {"user_id": 7, "version": 3} | {"user_id": 7, "version": 3} | ✅ | ✅ |

**Jwt::verify** (5/5)

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| WB-02 | P2 jumlah bagian != 3 -&gt; null | null | null | ✅ | ✅ |
| WB-03 | P3 payload diubah -&gt; signature salah | null | null | ✅ | ✅ |
| WB-04 | P3 signature diubah -&gt; null | null | null | ✅ | ✅ |
| WB-05 | P4 payload tanpa sub -&gt; null | null | null | ✅ | ✅ |
| WB-06 | P5 token kedaluwarsa -&gt; null | null | null | ✅ | ✅ |

**validPassword** (5/5)

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| WB-07 | 8 karakter huruf+angka (batas bawah) | true | true | ✅ | ✅ |
| WB-08 | 7 karakter (di bawah batas) | false | false | ✅ | ✅ |
| WB-09 | tanpa angka | false | false | ✅ | ✅ |
| WB-10 | tanpa huruf | false | false | ✅ | ✅ |
| WB-11 | bukan string (array) | false | false | ✅ | ✅ |

**validPhone** (5/5)

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| WB-12 | format lokal 08xx | true | true | ✅ | ✅ |
| WB-13 | format +62 dengan spasi/strip | true | true | ✅ | ✅ |
| WB-14 | terlalu pendek | false | false | ✅ | ✅ |
| WB-15 | mengandung huruf | false | false | ✅ | ✅ |
| WB-16 | terlalu panjang (&gt;16 karakter) | false | false | ✅ | ✅ |

**RateLimit::clientIp** (5/5)

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| WB-17 | P1 REMOTE_ADDR publik, XFF diabaikan | 203.0.113.9 | 203.0.113.9 | ✅ | ✅ |
| WB-18 | P2 proxy privat -&gt; XFF paling kanan | 8.8.8.8 | 8.8.8.8 | ✅ | ✅ |
| WB-19 | P3 proxy CGNAT 100.64/10 -&gt; XFF | 9.9.9.9 | 9.9.9.9 | ✅ | ✅ |
| WB-20 | P4 XFF tidak valid -&gt; REMOTE_ADDR | 10.0.0.5 | 10.0.0.5 | ✅ | ✅ |
| WB-21 | P5 tanpa alamat -&gt; unknown | unknown | unknown | ✅ | ✅ |

**RateLimit::record** (2/2)

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| WB-22 | hit bertambah dalam satu jendela | [1, 2, 3] | [1, 2, 3] | ✅ | ✅ |
| WB-25 | jendela kedaluwarsa -&gt; reset ke 1 | 1 | 1 | ✅ | ✅ |

**RateLimit::count** (2/2)

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| WB-23 | subjek lain terpisah | 0 | 0 | ✅ | ✅ |
| WB-24 | jendela kedaluwarsa -&gt; 0 | 0 | 0 | ✅ | ✅ |

**parseSchedule** (12/12)

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| WB-26 | rentang jam 16.00–18.00 -&gt; slot sore | {"days": [5], "slots": [2]} | {"days": [5], "slots": [2]} | ✅ | ✅ |
| WB-27 | kata "akhir pekan" + "pagi" | {"days": [5, 6], "slots": [0]} | {"days": [5, 6], "slots": [0]} | ✅ | ✅ |
| WB-28 | rentang hari Senin-Jumat | {"days": [0, 1, 2, 3, 4], "slots": [3]} | {"days": [0, 1, 2, 3, 4], "slots": [3]} | ✅ | ✅ |
| WB-29 | jam tunggal 19.00 | {"days": [4], "slots": [3]} | {"days": [4], "slots": [3]} | ✅ | ✅ |
| WB-30 | teks kosong | {"days": [], "slots": []} | {"days": [], "slots": []} | ✅ | ✅ |
| WB-64 | "s/d" sebagai rentang hari | {"days": [0, 1, 2, 3, 4], "slots": [2]} | {"days": [0, 1, 2, 3, 4], "slots": [2]} | ✅ | ✅ |
| WB-65 | rentang melewati akhir pekan | {"days": [0, 1, 3, 4, 5, 6], "slots": [3]} | {"days": [0, 1, 3, 4, 5, 6], "slots": [3]} | ✅ | ✅ |
| WB-66 | ejaan Jum'at dalam rentang | {"days": [4, 5, 6], "slots": []} | {"days": [4, 5, 6], "slots": []} | ✅ | ✅ |
| WB-67 | "malam minggu" = Sabtu malam | {"days": [5], "slots": [3]} | {"days": [5], "slots": [3]} | ✅ | ✅ |
| WB-68 | "2 minggu sekali" bukan hari Minggu | {"days": [5], "slots": []} | {"days": [5], "slots": []} | ✅ | ✅ |
| WB-69 | nominal uang bukan jam | {"days": [5, 6], "slots": []} | {"days": [5, 6], "slots": []} | ✅ | ✅ |
| WB-70 | jam lewat tengah malam | {"days": [5], "slots": [3]} | {"days": [5], "slots": [3]} | ✅ | ✅ |

**scheduleOverlap** (5/5)

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| WB-31 | P1 jadwal tidak diketahui -&gt; 0.2 (netral) | 0.2 | 0.2 | ✅ | ✅ |
| WB-32 | P2 hari & jam sama -&gt; 1.0 | 1 | 1 | ✅ | ✅ |
| WB-33 | P3 hari sama, jam beda -&gt; 0.3 | 0.3 | 0.3 | ✅ | ✅ |
| WB-34 | P4 slot tidak diketahui -&gt; faktor 0.7 | 0.35 | 0.35 | ✅ | ✅ |
| WB-35 | P5 tidak ada hari yang sama -&gt; 0 | 0 | 0 | ✅ | ✅ |

**winChance** (4/4)

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| WB-71 | ELO sama -&gt; 50% | 50 | 50 | ✅ | ✅ |
| WB-72 | unggul 400 poin -&gt; 91% | 91 | 91 | ✅ | ✅ |
| WB-73 | tertinggal 400 poin -&gt; 9% | 9 | 9 | ✅ | ✅ |
| WB-74 | simetris: A + B = 100 | true | true | ✅ | ✅ |

**MatchRecommender::predict** (5/5)

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| WB-36 | pasangan ideal -&gt; skor &gt;= 80 | true | true | ✅ | ✅ |
| WB-37 | pasangan buruk -&gt; skor &lt;= 10 | true | true | ✅ | ✅ |
| WB-38 | sama dengan rumus sigmoid(w·x+b) | 0.9318 | 0.9318 | ✅ | ✅ |
| WB-39 | monoton: selisih ELO naik -&gt; skor turun | [0.9447, 0.8902, 0.7936, 0.6458] | [0.9447, 0.8902, 0.7936, 0.6458] | ✅ | ✅ |
| WB-40 | alasan maks. 3, catatan maks. 2 | true | true | ✅ | ✅ |

**MatchRecommender::model** (2/2)

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| WB-41 | berkas model tidak ada -&gt; null (fallback ELO) | null | null | ✅ | ✅ |
| WB-42 | fitur model tidak cocok -&gt; null | null | null | ✅ | ✅ |

**P::logoUrl** (3/3)

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| WB-43 | logo kosong -&gt; null | null | null | ✅ | ✅ |
| WB-44 | logo ada -&gt; URL + versi | true | true | ✅ | ✅ |
| WB-45 | logo berubah -&gt; versi berubah | true | true | ✅ | ✅ |

**P::initials** (1/1)

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| WB-46 | dua kata pertama | GU | GU | ✅ | ✅ |

**P::opponentContact** (6/6)

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| WB-47 | P1 status final -&gt; kontak disembunyikan | null | null | ✅ | ✅ |
| WB-48 | P2 awalan 0 -&gt; 62 | 6281234567890 | 6281234567890 | ✅ | ✅ |
| WB-49 | P3 awalan 8 -&gt; 62 | 6281234567890 | 6281234567890 | ✅ | ✅ |
| WB-50 | P4 +62 dengan spasi | 6281234567890 | 6281234567890 | ✅ | ✅ |
| WB-51 | P5 nomor terlalu pendek -&gt; tanpa link WA | null | null | ✅ | ✅ |
| WB-52 | P6 nomor kosong -&gt; null | null | null | ✅ | ✅ |

**normalizePhone** (4/4)

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| WB-53 | P1 kosong / tanpa angka -&gt; null | null | null | ✅ | ✅ |
| WB-54 | P2 awalan 0 -&gt; 62 | 6281234567890 | 6281234567890 | ✅ | ✅ |
| WB-55 | P3 awalan 8 -&gt; 62 | 6281234567890 | 6281234567890 | ✅ | ✅ |
| WB-56 | P4 +62 dipertahankan | 6281234567890 | 6281234567890 | ✅ | ✅ |

**phoneTaken** (3/3)

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| WB-57 | P1 nomor kosong -&gt; false | false | false | ✅ | ✅ |
| WB-58 | P2 nomor akun lain (format beda) -&gt; true | true | true | ✅ | ✅ |
| WB-59 | P3 nomor milik sendiri -&gt; false | false | false | ✅ | ✅ |

**issueResetCode** (3/3)

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| WB-60 | kode 6 angka | 1 | 1 | ✅ | ✅ |
| WB-61 | kode disimpan sebagai hash SHA-256 | true | true | ✅ | ✅ |
| WB-62 | berlaku 15 menit | true | true | ✅ | ✅ |

**resetCodeHash** (1/1)

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| WB-63 | kode sama, akun beda -&gt; hash beda | true | true | ✅ | ✅ |

### 5.2 Edge unit backend — 143/143 lulus

_Unit PHP: nilai ekstrem, tipe salah, properti pada ribuan input acak_

**validPhone** (22/22)

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| EU-PH-01 | 9 digit (batas bawah): "081234567" | true | true | ✅ | ✅ |
| EU-PH-02 | 8 digit: "08123456" | false | false | ✅ | ✅ |
| EU-PH-03 | + dan 15 digit: "+628123456789012" | true | true | ✅ | ✅ |
| EU-PH-04 | 16 digit lokal (17 digit setelah 62, &gt; E.164): "0812345678901234" | false | false | ❌ | ✅ |
| EU-PH-05 | 14 digit lokal = 15 digit setelah 62 (batas E.164): "08123456789012" | true | true | ✅ | ✅ |
| EU-PH-06 | 15 digit lokal = 16 digit setelah 62: "081234567890123" | false | false | ❌ | ✅ |
| EU-PH-07 | 17 digit: "08123456789012345" | false | false | ✅ | ✅ |
| EU-PH-08 | string kosong: "" | false | false | ✅ | ✅ |
| EU-PH-09 | spasi saja: "         " | false | false | ✅ | ✅ |
| EU-PH-10 | strip saja: "----------" | false | false | ✅ | ✅ |
| EU-PH-11 | hanya +: "+" | false | false | ✅ | ✅ |
| EU-PH-12 | ++ ganda: "++6281234567" | false | false | ✅ | ✅ |
| EU-PH-13 | baris baru di tengah: "0812\n34567890" | false | false | ❌ | ✅ |
| EU-PH-14 | angka Arab-Indic: "٠٨١٢٣٤٥٦٧٨٩" | false | false | ✅ | ✅ |
| EU-PH-15 | angka lebar penuh: "０８１２３４５６７８９" | false | false | ✅ | ✅ |
| EU-PH-16 | spasi di tepi (dipangkas): " 081234567890 " | true | true | ✅ | ✅ |
| EU-PH-17 | spasi pemisah: "0812 3456 7890" | true | true | ✅ | ✅ |
| EU-PH-18 | strip pemisah: "62-812-3456-7890" | true | true | ✅ | ✅ |
| EU-PH-19 | tipe null tidak menimbulkan error | ok | ok | ✅ | ✅ |
| EU-PH-20 | tipe integer tidak menimbulkan error | ok | ok | ✅ | ✅ |
| EU-PH-21 | tipe array tidak menimbulkan error | ok | ok | ✅ | ✅ |
| EU-PH-22 | tipe float tidak menimbulkan error | ok | ok | ✅ | ✅ |

**normalizePhone** (12/12)

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| EU-PH-23 | "0812-3456-7890" -&gt; "6281234567890" | 6281234567890 | 6281234567890 | ✅ | ✅ |
| EU-PH-24 | "+62 812 3456 7890" -&gt; "6281234567890" | 6281234567890 | 6281234567890 | ✅ | ✅ |
| EU-PH-25 | "6281234567890" -&gt; "6281234567890" | 6281234567890 | 6281234567890 | ✅ | ✅ |
| EU-PH-26 | "812 3456 7890" -&gt; "6281234567890" | 6281234567890 | 6281234567890 | ✅ | ✅ |
| EU-PH-27 | "(0812) 3456.7890" -&gt; "6281234567890" | 6281234567890 | 6281234567890 | ✅ | ✅ |
| EU-PH-28 | "00628123456789" -&gt; "628123456789" | 628123456789 | 628123456789 | ❌ | ✅ |
| EU-PH-29 | "abc" -&gt; null | null | null | ✅ | ✅ |
| EU-PH-30 | "" -&gt; null | null | null | ✅ | ✅ |
| EU-PH-31 | "0" -&gt; "62" | 62 | 62 | ✅ | ✅ |
| EU-PH-32 | "+1 202 555 0100" -&gt; "12025550100" | 12025550100 | 12025550100 | ✅ | ✅ |
| EU-PH-33 | properti: 500 nomor acak x 6 variasi penulisan -&gt; 1 bentuk kanonik | 500 | 500 | ✅ | ✅ |
| EU-PH-34 | array tidak menimbulkan fatal error | true | true | ✅ | ✅ |

**validPassword** (15/15)

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| EU-PW-01 | 8 karakter huruf+angka | true | true | ✅ | ✅ |
| EU-PW-02 | 7 karakter | false | false | ✅ | ✅ |
| EU-PW-03 | 1.000 karakter (&gt; 72) | false | false | ❌ | ✅ |
| EU-PW-04 | tepat 72 karakter | true | true | ✅ | ✅ |
| EU-PW-05 | 73 karakter | false | false | ❌ | ✅ |
| EU-PW-06 | huruf besar + angka | true | true | ✅ | ✅ |
| EU-PW-07 | spasi + huruf + angka | true | true | ✅ | ✅ |
| EU-PW-08 | huruf Kiril (non-ASCII) | false | false | ✅ | ✅ |
| EU-PW-09 | angka saja | false | false | ✅ | ✅ |
| EU-PW-10 | huruf saja | false | false | ✅ | ✅ |
| EU-PW-11 | mengandung byte null | true | true | ✅ | ✅ |
| EU-PW-12 | tipe null -&gt; false | false | false | ✅ | ✅ |
| EU-PW-13 | tipe integer -&gt; false | false | false | ✅ | ✅ |
| EU-PW-14 | tipe array -&gt; false | false | false | ✅ | ✅ |
| EU-PW-15 | tipe boolean -&gt; false | false | false | ✅ | ✅ |

**password_hash** (1/1)

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| EU-PW-16 | sifat bcrypt: byte setelah ke-72 diabaikan (karena itu sandi dibatasi 72) | true | true · sandi &gt; 72 byte dipotong diam-diam | ✅ | ✅ |

**issueResetCode** (4/4)

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| EU-RC-01 | 300 kode: semuanya 6 angka (termasuk awalan 0) | 300 | 300 | ✅ | ✅ |
| EU-RC-02 | 300 kode: &gt;= 295 unik (acak kriptografis) | true | true · 300 unik | ✅ | ✅ |
| EU-RC-03 | hanya kode terakhir yang berlaku (baris tunggal per akun) | 1 | 1 | ✅ | ✅ |
| EU-RC-04 | kode terbit ulang mereset hitungan salah ke 0 | 0 | 0 | ✅ | ✅ |

**resetCodeHash** (2/2)

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| EU-RC-05 | hash deterministik | 8ebfecb8af0ab429ebf5ca00a9946944d87885c9c38525210a4fcbd57d13a156 | 8ebfecb8af0ab429ebf5ca00a9946944d87885c9c38525210a4fcbd57d13a156 | ✅ | ✅ |
| EU-RC-06 | '000123' berbeda dengan '123' | true | true | ✅ | ✅ |

**parseSchedule** (29/29)

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| EU-SC-01 | huruf besar semua: "SENIN-JUMAT MALAM" | {"days": [0, 1, 2, 3, 4], "slots": [3]} | {"days": [0, 1, 2, 3, 4], "slots": [3]} | ✅ | ✅ |
| EU-SC-02 | rentang satu minggu penuh: "senin - minggu" | {"days": [0, 1, 2, 3, 4, 5, 6], "slots": []} | {"days": [0, 1, 2, 3, 4, 5, 6], "slots": []} | ✅ | ✅ |
| EU-SC-03 | rentang melewati akhir pekan 2 hari: "Minggu-Senin" | {"days": [0, 6], "slots": []} | {"days": [0, 6], "slots": []} | ✅ | ✅ |
| EU-SC-04 | rentang hari yang sama: "Sabtu-Sabtu" | {"days": [5], "slots": []} | {"days": [5], "slots": []} | ✅ | ✅ |
| EU-SC-05 | dua rentang sekaligus: "Senin-Rabu & Jumat-Minggu 19.00" | {"days": [0, 1, 2, 4, 5, 6], "slots": [3]} | {"days": [0, 1, 2, 4, 5, 6], "slots": [3]} | ✅ | ✅ |
| EU-SC-06 | setiap hari: "setiap hari pagi" | {"days": [0, 1, 2, 3, 4, 5, 6], "slots": [0]} | {"days": [0, 1, 2, 3, 4, 5, 6], "slots": [0]} | ✅ | ✅ |
| EU-SC-07 | hari kerja: "hari kerja malam" | {"days": [0, 1, 2, 3, 4], "slots": [3]} | {"days": [0, 1, 2, 3, 4], "slots": [3]} | ✅ | ✅ |
| EU-SC-08 | Ahad = Minggu: "Ahad pagi" | {"days": [6], "slots": [0]} | {"days": [6], "slots": [0]} | ✅ | ✅ |
| EU-SC-09 | kata mirip hari (bukan kata utuh): "Seninan" | {"days": [], "slots": []} | {"days": [], "slots": []} | ✅ | ✅ |
| EU-SC-10 | 'rabu' di dalam kata lain: "Rabuk" | {"days": [], "slots": []} | {"days": [], "slots": []} | ✅ | ✅ |
| EU-SC-11 | 'siang' di dalam kata lain: "persiangan" | {"days": [], "slots": []} | {"days": [], "slots": []} | ✅ | ✅ |
| EU-SC-12 | rentang jam hampir 24 jam: "Sabtu 00.00-23.59" | {"days": [5], "slots": [0, 1, 2, 3]} | {"days": [5], "slots": [0, 1, 2, 3]} | ✅ | ✅ |
| EU-SC-13 | rentang &lt; 1 jam: "Sabtu 23.00-23.30" | {"days": [5], "slots": [3]} | {"days": [5], "slots": [3]} | ✅ | ✅ |
| EU-SC-14 | jam tidak valid 25.00: "Sabtu 25.00" | {"days": [5], "slots": []} | {"days": [5], "slots": []} | ✅ | ✅ |
| EU-SC-15 | menit tidak valid 19.75: "Sabtu 19.75" | {"days": [5], "slots": []} | {"days": [5], "slots": []} | ✅ | ✅ |
| EU-SC-16 | harga Rupiah bukan jam: "Rp 150.000 per jam, Sabtu" | {"days": [5], "slots": []} | {"days": [5], "slots": []} | ✅ | ✅ |
| EU-SC-17 | 's.d.' pada rentang jam: "Sabtu 19.00 s.d. 21.00" | {"days": [5], "slots": [3]} | {"days": [5], "slots": [3]} | ✅ | ✅ |
| EU-SC-18 | kata 'hingga': "Senin hingga Kamis" | {"days": [0, 1, 2, 3], "slots": []} | {"days": [0, 1, 2, 3], "slots": []} | ✅ | ✅ |
| EU-SC-19 | emoji di sekitar teks: "🏆⚽ Sabtu 19.00 🔥" | {"days": [5], "slots": [3]} | {"days": [5], "slots": [3]} | ✅ | ✅ |
| EU-SC-20 | baris baru: "Sabtu\n19.00" | {"days": [5], "slots": [3]} | {"days": [5], "slots": [3]} | ✅ | ✅ |
| EU-SC-21 | 'minggu ini' = pekan: "Minggu ini libur, main Sabtu" | {"days": [5], "slots": []} | {"days": [5], "slots": []} | ✅ | ✅ |
| EU-SC-22 | 'seminggu' = pekan: "seminggu 2x, Rabu" | {"days": [2], "slots": []} | {"days": [2], "slots": []} | ✅ | ✅ |
| EU-SC-23 | 'minggu depan' = pekan: "Minggu depan Sabtu" | {"days": [5], "slots": []} | {"days": [5], "slots": []} | ✅ | ✅ |
| EU-SC-24 | 'setiap Minggu' = hari Minggu: "setiap Minggu pagi" | {"days": [6], "slots": [0]} | {"days": [6], "slots": [0]} | ✅ | ✅ |
| EU-SC-25 | masukan null tidak fatal | true | true | ✅ | ✅ |
| EU-SC-26 | masukan angka tidak fatal | true | true | ✅ | ✅ |
| EU-SC-27 | masukan array tidak fatal | true | true | ✅ | ✅ |
| EU-SC-28 | teks 100 KB selesai &lt; 500 ms | true | true · 6.0 ms | ✅ | ✅ |
| EU-SC-29 | properti: 2000 teks acak -&gt; hari 0..6 & slot 0..3, terurut, unik | 2000 | 2000 | ✅ | ✅ |

**scheduleOverlap** (4/4)

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| EU-OV-01 | properti: simetris overlap(a,b) = overlap(b,a) untuk 1.000 pasangan | 1000 | 1000 | ✅ | ✅ |
| EU-OV-02 | properti: nilai selalu 0..1 untuk 1.000 pasangan | 1000 | 1000 | ✅ | ✅ |
| EU-OV-03 | properti: jadwal dengan dirinya sendiri = 1 (atau 0.7 tanpa jam, 0.2 tanpa hari) | 400 | 400 | ✅ | ✅ |
| EU-OV-04 | dua jadwal kosong -&gt; 0.2 (netral) | 0.2 | 0.2 | ✅ | ✅ |

**predict** (5/5)

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| EU-AI-01 | selisih ELO 100 juta poin -&gt; skor 0, tanpa overflow/NaN | true | true | ✅ | ✅ |
| EU-AI-02 | fitur negatif ekstrem (elo_gap -1e6) -&gt; probabilitas tetap 0..1 | true | true | ✅ | ✅ |
| EU-AI-03 | fitur hilang (array kosong) tidak fatal | true | true · ok | ✅ | ✅ |
| EU-AI-04 | properti: monoton sesuai tanda bobot (9 fitur x 100 vektor acak) | 900 | 900 | ✅ | ✅ |
| EU-AI-05 | properti: 1.000 vektor acak -&gt; skor 0..100, alasan &lt;= 3, catatan &lt;= 2, tidak tumpang tindih | 1000 | 1000 | ✅ | ✅ |

**features** (2/2)

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| EU-AI-06 | level tak dikenal & kota beda huruf/spasi -&gt; level_diff 0, same_city 1 | [0, 1] | [0, 1] | ✅ | ✅ |
| EU-AI-07 | statistik kosong memakai nilai netral (accept 0.5, cancel 0) | [0.5, 0] | [0.5, 0] | ✅ | ✅ |

**teamStats** (3/3)

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| EU-AI-08 | daftar tim kosong -&gt; [] | [] | [] | ✅ | ✅ |
| EU-AI-09 | tim tidak ada -&gt; nilai awal Laplace (accept 0.5) | 0.5 | 0.5 | ✅ | ✅ |
| EU-AI-10 | id duplikat & string dinormalisasi | 1 | 1 | ✅ | ✅ |

**winChance** (10/10)

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| EU-WC-01 | ELO 1000 vs 1000 -&gt; 50% | 50 | 50 | ✅ | ✅ |
| EU-WC-02 | ELO 1000 vs 1001 -&gt; 50% | 50 | 50 | ✅ | ✅ |
| EU-WC-03 | ELO 2000 vs 0 -&gt; 100% | 100 | 100 | ✅ | ✅ |
| EU-WC-04 | ELO 0 vs 2000 -&gt; 0% | 0 | 0 | ✅ | ✅ |
| EU-WC-05 | ELO 100000 vs -100000 -&gt; 100% | 100 | 100 | ✅ | ✅ |
| EU-WC-06 | ELO -500 vs -500 -&gt; 50% | 50 | 50 | ✅ | ✅ |
| EU-WC-07 | ELO 1200 vs 1000 -&gt; 76% | 76 | 76 | ✅ | ✅ |
| EU-WC-08 | ELO 1000 vs 1200 -&gt; 24% | 24 | 24 | ✅ | ✅ |
| EU-WC-09 | ELO berupa string '1200' vs '1000' | 76 | 76 | ✅ | ✅ |
| EU-WC-10 | properti: 1.000 pasangan acak -&gt; 0..100, A+B≈100, ELO lebih tinggi tidak pernah lebih kecil peluangnya | 1000 | 1000 | ✅ | ✅ |

**Jwt::verify** (12/12)

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| EU-JW-01 | string kosong -&gt; null | null | null | ✅ | ✅ |
| EU-JW-02 | dua titik -&gt; null | null | null | ✅ | ✅ |
| EU-JW-03 | empat bagian -&gt; null | null | null | ✅ | ✅ |
| EU-JW-04 | spasi di akhir -&gt; null | null | null | ✅ | ✅ |
| EU-JW-05 | spasi di awal -&gt; null | null | null | ✅ | ✅ |
| EU-JW-06 | signature huruf besar -&gt; null | null | null | ✅ | ✅ |
| EU-JW-07 | padding = ditambahkan -&gt; null | null | null | ✅ | ✅ |
| EU-JW-08 | token 100 KB -&gt; null | null | null | ✅ | ✅ |
| EU-JW-09 | null -&gt; null | null | null | ✅ | ✅ |
| EU-JW-10 | signature base64 standar (+/) bukan url-safe -&gt; null | null | null | ✅ | ✅ |
| EU-JW-11 | token sah -&gt; klaim benar | {"user_id": 42, "version": 7} | {"user_id": 42, "version": 7} | ✅ | ✅ |
| EU-JW-14 | properti: 500 mutasi 1 karakter acak -&gt; semuanya ditolak | 500 | 500 | ✅ | ✅ |

**Jwt::issue** (2/2)

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| EU-JW-12 | user id 0 -&gt; token ditolak saat verifikasi (sub kosong) | null | null | ✅ | ✅ |
| EU-JW-13 | user id string "42abc" -&gt; sub 42 | 42 | 42 | ✅ | ✅ |

**RateLimit::clientIp** (10/10)

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| EU-IP-01 | proxy lokal + XFF publik | 203.0.113.5 | 203.0.113.5 | ✅ | ✅ |
| EU-IP-02 | XFF berantai -&gt; entri terakhir | 203.0.113.5 | 203.0.113.5 | ✅ | ✅ |
| EU-IP-03 | XFF bukan IP -&gt; REMOTE_ADDR | 127.0.0.1 | 127.0.0.1 | ✅ | ✅ |
| EU-IP-04 | XFF kosong | 127.0.0.1 | 127.0.0.1 | ✅ | ✅ |
| EU-IP-05 | XFF IPv6 | 2001:db8::1 | 2001:db8::1 | ✅ | ✅ |
| EU-IP-06 | REMOTE_ADDR publik -&gt; XFF diabaikan (anti spoof) | 8.8.8.8 | 8.8.8.8 | ✅ | ✅ |
| EU-IP-07 | proxy CGNAT 100.64/10 dipercaya | 203.0.113.9 | 203.0.113.9 | ✅ | ✅ |
| EU-IP-08 | REMOTE_ADDR kosong | 203.0.113.9 | 203.0.113.9 | ✅ | ✅ |
| EU-IP-09 | semua kosong -&gt; unknown | unknown | unknown | ✅ | ✅ |
| EU-IP-10 | XFF diakhiri koma | 127.0.0.1 | 127.0.0.1 | ✅ | ✅ |

**P::initials** (7/7)

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| EU-PR-01 | "Garuda United FC" -&gt; 'GU' | GU | GU | ✅ | ✅ |
| EU-PR-02 | "" -&gt; '' |  |  | ✅ | ✅ |
| EU-PR-03 | "   " -&gt; '' |  |  | ✅ | ✅ |
| EU-PR-04 | "é" -&gt; 'É' | É | É | ✅ | ✅ |
| EU-PR-05 | nama "ʕ•ᴥ•ʔ tim" tidak fatal & UTF-8 valid | true | true | ✅ | ✅ |
| EU-PR-06 | nama "🏆 Juara" tidak fatal & UTF-8 valid | true | true | ✅ | ✅ |
| EU-PR-07 | "a" -&gt; 'A' | A | A | ✅ | ✅ |

**P::sportId** (2/2)

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| EU-PR-08 | nama cabang tidak ada -&gt; 0/null | true | true | ✅ | ✅ |
| EU-PR-09 | id numerik string -&gt; sama | 1 | 1 | ✅ | ✅ |

**P::logoUrl** (1/1)

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| EU-PR-10 | tanpa logo -&gt; null | null | null | ✅ | ✅ |

### 5.3 Black box API — 99/99 lulus

_REST API per use case: EP, BVA, state transition, decision table, error guessing_

**UC-01** (11/11)

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| BB-01 | [EP] Registrasi tim dengan data valid | 200, wajib verifikasi email | 200 | ✅ | ✅ |
| BB-02 | [EP] Semua kolom kosong | 422 + pesan per kolom | 422 | ✅ | ✅ |
| BB-03 | [EP] Format email tidak valid | 422 errors.email | 422 | ✅ | ✅ |
| BB-04 | [BVA] Kata sandi 7 karakter (batas-1) | 422 errors.password | 422 | ✅ | ✅ |
| BB-05 | [EP] Kata sandi tanpa angka | 422 errors.password | 422 | ✅ | ✅ |
| BB-06 | [DT] Peran tim tanpa nomor HP | 422 errors.phone | 422 | ✅ | ✅ |
| BB-07 | [EG] Email sudah terdaftar | 409 | 409 | ✅ | ✅ |
| BB-88 | [EG] Nomor HP sudah terdaftar (format +62 berbeda) | 409 errors.phone | 409 · +62 857-2105-0001 | ✅ | ✅ |
| BB-08 | [EG] Mendaftar dengan peran admin | 422 errors.role | 422 | ✅ | ✅ |
| BB-09 | [DT] Peran wasit tanpa nomor HP (opsional) — pendaftaran ke-2 dari IP ini | 200 | 200 | ✅ | ✅ |
| BB-10 | [BVA] Pendaftaran ke-3..6 dari satu IP (batas 5/jam) | ke-6 ditolak 429 | [200, 200, 200, 429] · [200, 200, 200, 429] | ✅ | ✅ |

**UC-02** (15/15)

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| BB-11 | [EP] Login dengan kredensial benar | 200 + token JWT | 200 | ✅ | ✅ |
| BB-12 | [EP] Kata sandi salah | 401 | 401 | ✅ | ✅ |
| BB-13 | [EG] Email tidak terdaftar -&gt; pesan sama dengan sandi salah | 401, pesan identik | 401 | ✅ | ✅ |
| BB-14 | [EP] Email & sandi kosong | 422 | 422 | ✅ | ✅ |
| BB-15 | [ST] Login akun yang emailnya belum diverifikasi | 403 EMAIL_UNVERIFIED | 403 | ✅ | ✅ |
| BB-16 | [ST] 5x salah sandi lalu sandi benar dari IP yang sama | 429 dikunci 15 menit | 429 | ✅ | ✅ |
| BB-17 | [ST] Pemilik akun login dari IP lain saat akun dikunci penyerang | 200 | 200 | ✅ | ✅ |
| BB-18 | [ST] Token dipakai setelah logout | 401 | 401 | ✅ | ✅ |
| BB-19 | [EG] Lupa sandi untuk email tak terdaftar | 200 pesan generik | 200 | ✅ | ✅ |
| BB-89 | [EP] Lupa sandi email terdaftar | 200 pesan kode 6 digit | 200 | ✅ | ✅ |
| BB-90 | [EP] Format kode bukan 6 angka | 422 errors.code | 422 | ✅ | ✅ |
| BB-91 | [EG] Kode salah pertama kali | 422 sisa 4 percobaan | 422 | ✅ | ✅ |
| BB-92 | [ST] Kode benar setelah 5x salah (kode hangus) | 422 | 422 | ✅ | ✅ |
| BB-93 | [ST] Kode benar -&gt; sandi berganti, bisa login dengan sandi baru | 200 lalu login 200 | 200 | ✅ | ✅ |
| BB-94 | [ST] Kode yang sudah dipakai digunakan ulang | 422 | 422 | ✅ | ✅ |

**UC-03** (11/11)

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| BB-20 | [EP] Melihat profil tim sendiri | 200 + data tim | 200 | ✅ | ✅ |
| BB-21 | [EP] Menyimpan profil valid | 200 | 200 | ✅ | ✅ |
| BB-22 | [EP] Nama tim kosong | 422 errors.team_name | 422 | ✅ | ✅ |
| BB-23 | [BVA] Tentang tim 1000 karakter (batas) | 200 | 200 | ✅ | ✅ |
| BB-24 | [BVA] Tentang tim 1001 karakter (batas+1) | 422 errors.about | 422 | ✅ | ✅ |
| BB-25 | [EP] Tanpa cabang olahraga | 422 errors.sports | 422 | ✅ | ✅ |
| BB-26 | [EG] Tipe data salah (objek untuk nama tim) | 422, bukan 500 | 422 | ✅ | ✅ |
| BB-27 | [EP] Unggah logo PNG valid 128px | 200 + URL logo | 200 | ✅ | ✅ |
| BB-28 | [EP] Mengambil berkas logo | 200 image/png | 200 | ✅ | ✅ |
| BB-29 | [EG] Logo palsu (HTML berlabel PNG) | 422 | 422 | ✅ | ✅ |
| BB-30 | [BVA] Logo lebar 1100px (&gt; batas 1024) | 422 | 422 | ✅ | ✅ |

**UC-04** (15/15)

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| BB-31 | [EP] Cari lawan (urutan bawaan = Rekomendasi AI) | 200, sort=ai, skor menurun | 200 · 7 tim | ✅ | ✅ |
| BB-32 | [EP] Setiap kandidat punya skor 0-100 dan alasan | score 0..100, reasons[] | 200 | ✅ | ✅ |
| BB-33 | [EP] Urutkan ELO terdekat | \|selisih ELO\| menaik | 200 | ✅ | ✅ |
| BB-34 | [EP] Filter level Mahir | hanya tim Mahir | 200 | ✅ | ✅ |
| BB-35 | [EG] Injeksi SQL pada parameter kota | 200, 0 hasil (tidak bocor) | 200 | ✅ | ✅ |
| BB-36 | [EP] Kirim undangan ke Dago Athletic | 200 | 200 | ✅ | ✅ |
| BB-37 | [EG] Kirim undangan duplikat | 409 | 409 | ✅ | ✅ |
| BB-38 | [BVA] Tanggal undangan kemarin | 422 | 422 | ✅ | ✅ |
| BB-39 | [BVA] Lokasi 3 karakter (batas minimal 4) | 422 | 422 | ✅ | ✅ |
| BB-40 | [DT] Tim belum diverifikasi admin mengirim undangan | 403 (atau 401 bila login ditolak) | 403 | ✅ | ✅ |
| BB-41 | [ST] Lawan mengirim undangan balik saat undangan masih menunggu | 409 | 409 | ✅ | ✅ |
| BB-42 | [DT] Pengirim mencoba menerima undangannya sendiri | 403 | 403 | ✅ | ✅ |
| BB-43 | [ST] Lawan menerima undangan -&gt; pertandingan terbentuk | 200 | 200 | ✅ | ✅ |
| BB-44 | [ST] Menerima undangan yang sama dua kali | 409 | 409 | ✅ | ✅ |
| BB-70 | [DT] Akun wasit membuka fitur khusus tim | 403 | 403 | ✅ | ✅ |

**FR-28** (4/4)

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| BB-95 | [EP] Kartu lawan memuat peluang menang ELO | win_chance 0..100, ELO sama = 50 | 200 | ✅ | ✅ |
| BB-96 | [EP] Rekomendasi aktif: maks. 3 tim, kota sama, skor &gt;= 50, urut menurun | 200 | 200 · 3 tim | ✅ | ✅ |
| BB-97 | [DT] Rekomendasi tidak memuat tim dengan undangan menunggu | tidak ada irisan | 200 · pending=['3'] | ✅ | ✅ |
| BB-98 | [ST] Notifikasi rekomendasi maksimal sekali per 7 hari | jumlah tetap setelah dibuka ulang | 1 · 1 -&gt; 1 | ✅ | ✅ |

**UC-05** (7/7)

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| BB-45 | [EP] Detail pertandingan baru + kontak WA lawan | 200, status scheduled, opponent_contact ada | 200 | ✅ | ✅ |
| BB-46 | [ST] Mengusulkan perubahan jadwal | 200 -&gt; status proposed | 200 | ✅ | ✅ |
| BB-47 | [DT] Pengusul mengonfirmasi usulannya sendiri | 409 | 409 | ✅ | ✅ |
| BB-48 | [ST] Lawan mengonfirmasi usulan | 200, tanggal berubah | 200 | ✅ | ✅ |
| BB-49 | [BVA] Usulan jadwal di masa lalu | 422 | 422 | ✅ | ✅ |
| BB-50 | [EG] Tim pihak ketiga membuka pertandingan orang lain (IDOR) | 403 | 403 | ✅ | ✅ |
| BB-57 | [ST] Membatalkan pertandingan yang sudah final | 409 | 409 | ✅ | ✅ |

**UC-06** (7/7)

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| BB-51 | [ST] Input skor sebelum pertandingan selesai | 409 MATCH_NOT_FINISHED | 409 | ✅ | ✅ |
| BB-52 | [BVA] Skor negatif (-1) | 422 | 422 | ✅ | ✅ |
| BB-53 | [EP] Skor bukan angka | 422 | 422 | ✅ | ✅ |
| BB-54 | [ST] Tim A melapor 3-1 | 200 -&gt; result_pending | 200 | ✅ | ✅ |
| BB-55 | [ST] Tim B mengonfirmasi skor (baru satu pihak) | 200, final=false (FR-08: butuh 2 konfirmasi) | 200 | ✅ | ✅ |
| BB-55b | [ST] Tim A ikut mengonfirmasi -&gt; hasil resmi | 200 -&gt; final, outcome Menang | 200 | ✅ | ✅ |
| BB-56 | [DT] Kontak WA lawan setelah pertandingan final | disembunyikan (null) | 200 | ✅ | ✅ |

**UC-07** (3/3)

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| BB-58 | [EP] Daftar paket langganan | 200 + paket | 200 | ✅ | ✅ |
| BB-59 | [DT] Tim non-premium membuka ELO | 403 | 403 · premium=0 | ✅ | ✅ |
| BB-60 | [DT] Tim premium (Demo United) membuka ELO | 200 + rating | 200 | ✅ | ✅ |

**UC-09** (2/2)

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| BB-61 | [EP] Daftar wasit/fotografer terverifikasi | 200, semua verified | 200 | ✅ | ✅ |
| BB-62 | [DT] Pesan jasa tanpa memilih pertandingan | 422 errors.match_id | 422 | ✅ | ✅ |

**UC-11** (1/1)

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| BB-63 | [EG] Ulasan untuk pesanan yang tidak ada/selesai | 4xx | 422 | ✅ | ✅ |

**UC-12** (3/3)

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| BB-64 | [EP] Wasit melihat profilnya | 200 | 200 | ✅ | ✅ |
| BB-65 | [BVA] Tarif 0 (batas minimal 1) | 422 errors.rate | 422 | ✅ | ✅ |
| BB-66 | [BVA] Bio 501 karakter (batas 500) | 422 errors.bio | 422 | ✅ | ✅ |

**UC-13** (3/3)

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| BB-67 | [EP] Menambah slot ketersediaan valid | 200 (atau 409 bila slot sudah ada) | 200 | ✅ | ✅ |
| BB-68 | [BVA] Durasi slot 10 menit (minimal 15) | 422 | 422 | ✅ | ✅ |
| BB-69 | [BVA] Slot tanggal kemarin | 422 | 422 | ✅ | ✅ |

**UC-18** (5/5)

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| BB-71 | [DT] Akun tim membuka ringkasan admin | 403 | 403 | ✅ | ✅ |
| BB-72 | [EP] Admin membuka ringkasan | 200 | 200 | ✅ | ✅ |
| BB-78 | [EP] Minta kelengkapan data tanpa alasan | 422 | 422 | ✅ | ✅ |
| BB-79 | [EG] Aksi verifikasi tidak dikenal | 422 | 422 | ✅ | ✅ |
| BB-81 | [BVA] Laporan konten ke-11 dalam sehari (batas 10) | ke-11 = 429 | 429 | ✅ | ✅ |

**UC-19** (5/5)

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| BB-73 | [EP] Admin melihat status model AI | 200, active, ROC-AUC &gt;= 0.75 | 200 · AUC=0.811 | ✅ | ✅ |
| BB-74 | [BVA] Komisi 101% (batas 100) | 422 | 422 | ✅ | ✅ |
| BB-75 | [BVA] Harga paket 0 (minimal 1) | 422 | 422 | ✅ | ✅ |
| BB-76 | [EG] Menambah cabang olahraga yang sudah ada | 409 | 409 | ✅ | ✅ |
| BB-77 | [EP] Nama cabang kosong | 422 | 422 | ✅ | ✅ |

**FR-20** (1/1)

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| BB-80 | [EP] Daftar notifikasi | 200 | 200 | ✅ | ✅ |

**NFR** (6/6)

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| BB-82 | [EG] Akses endpoint terlindungi tanpa token | 401 | 401 | ✅ | ✅ |
| BB-83 | [EG] Token JWT palsu (alg none) | 401 | 401 | ✅ | ✅ |
| BB-84 | [EG] Membuka transaksi milik tim lain (IDOR) | 403/404 | 403 | ✅ | ✅ |
| BB-85 | [EG] Notifikasi Midtrans palsu | 403 | 403 | ✅ | ✅ |
| BB-86 | [EG] Origin asing (CORS) | tanpa Access-Control-Allow-Origin | 200 | ✅ | ✅ |
| BB-87 | [EP] Header keamanan API | CSP, nosniff, X-Frame-Options DENY | 200 | ✅ | ✅ |

### 5.4 Edge API — 314/314 lulus

_REST API: protokol, token, hak akses, fuzzing body/path/query, logika bisnis, race, latensi_

**Protokol HTTP** (20/20)

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| EA-PRO-01 | Body bukan JSON ('halo') ke /auth/login | 400 | 400 | ✅ | ✅ |
| EA-PRO-02 | Body JSON terpotong ('{"email":') | 400 | 400 | ✅ | ✅ |
| EA-PRO-03 | Body JSON berupa array [] | 400/422 | 422 | ✅ | ✅ |
| EA-PRO-04 | Body JSON berupa string | 400 | 400 | ✅ | ✅ |
| EA-PRO-05 | Body JSON berupa angka | 400 | 400 | ✅ | ✅ |
| EA-PRO-06 | Body JSON null | 400 | 400 | ✅ | ✅ |
| EA-PRO-07 | Body kosong ke endpoint POST | 422 | 422 | ✅ | ✅ |
| EA-PRO-08 | JSON bersarang 2.000 tingkat | 4xx, bukan 500 | 400 | ✅ | ✅ |
| EA-PRO-09 | Body 3 MB (string panjang di email) | 4xx | 401 | ✅ | ✅ |
| EA-PRO-10 | BOM UTF-8 di depan JSON | 4xx | 400 | ✅ | ✅ |
| EA-PRO-11 | Byte UTF-8 tidak valid di JSON | 400 | 400 | ✅ | ✅ |
| EA-PRO-12 | Rute tidak dikenal | 404 | 404 | ✅ | ✅ |
| EA-PRO-13 | Method salah (DELETE /auth/login) | 404 | 404 | ✅ | ✅ |
| EA-PRO-14 | Method tak lazim (PATCH /health) | 404 | 404 | ✅ | ✅ |
| EA-PRO-15 | Preflight OPTIONS | 204 | 204 | ✅ | ✅ |
| EA-PRO-16 | Garis miring di akhir (/health/) | 404 | 404 | ✅ | ✅ |
| EA-PRO-17 | Path traversal (/../config.php) | 401/404 | 401 | ✅ | ✅ |
| EA-PRO-18 | Path dengan karakter unicode (di-encode) | 404 | 404 | ✅ | ✅ |
| EA-PRO-19 | Content-Type text/plain berisi JSON valid | 401 (tetap diproses) | 401 | ✅ | ✅ |
| EA-PRO-20 | Header keamanan lengkap di respons | nosniff, DENY, CSP, no-store, tanpa X-Powered-By | 200 | ✅ | ✅ |

**Token & autentikasi** (20/20)

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| EA-AUT-01 | Token tidak sah: tanpa token | 401 | 401 | ✅ | ✅ |
| EA-AUT-02 | Token tidak sah: string acak | 401 | 401 | ✅ | ✅ |
| EA-AUT-03 | Token tidak sah: dua bagian | 401 | 401 | ✅ | ✅ |
| EA-AUT-04 | Token tidak sah: empat bagian | 401 | 401 | ✅ | ✅ |
| EA-AUT-05 | Token tidak sah: alg none | 401 | 401 | ✅ | ✅ |
| EA-AUT-06 | Token tidak sah: payload diubah (sub=1) | 401 | 401 | ✅ | ✅ |
| EA-AUT-07 | Token tidak sah: signature dibalik | 401 | 401 | ✅ | ✅ |
| EA-AUT-08 | Token tidak sah: kedaluwarsa (exp lampau) | 401 | 401 | ✅ | ✅ |
| EA-AUT-09 | Token tidak sah: token 10.000 karakter | 401 | 401 | ✅ | ✅ |
| EA-AUT-10 | Token tidak sah: karakter non-ASCII | 401 | 401 | ✅ | ✅ |
| EA-AUT-11 | Token tidak sah: spasi saja | 401 | 401 | ✅ | ✅ |
| EA-AUT-12 | Skema 'bearer' huruf kecil | 200 atau 401 (bukan 5xx) | 200 | ✅ | ✅ |
| EA-AUT-13 | Skema Basic, bukan Bearer | 401 | 401 | ✅ | ✅ |
| EA-AUT-14 | Token lama dipakai setelah ganti kata sandi | ganti 200, token lama 401 | 200/401 | ✅ | ✅ |
| EA-AUT-15 | Login email huruf besar + spasi di tepi | 200 (dinormalisasi) | 200 | ✅ | ✅ |
| EA-AUT-16 | Kata sandi dengan spasi tambahan di akhir | 401 (sandi tidak dipangkas) | 401 | ✅ | ✅ |
| EA-AUT-17 | Injeksi SQL di email & sandi login | 401 | 401 | ✅ | ✅ |
| EA-AUT-18 | Email login berupa array | 422 | 422 | ✅ | ✅ |
| EA-AUT-19 | Sandi berupa objek (gaya NoSQL injection) | 422 | 422 | ✅ | ✅ |
| EA-AUT-20 | Sandi 83 karakter (bcrypt hanya membaca 72 byte pertama) | daftar ditolak 422 'maksimal 72'; login dengan 72 karakter pertama 401 | daftar 422, login 401 | ❌ | ✅ |

**Hak akses** (77/77)

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| EA-ROL-01 | Peran tim membuka /admin/summary | 403 | 403 | ✅ | ✅ |
| EA-ROL-02 | Peran tim membuka /admin/verifications | 403 | 403 | ✅ | ✅ |
| EA-ROL-03 | Peran tim membuka /admin/privacy-requests | 403 | 403 | ✅ | ✅ |
| EA-ROL-04 | Peran tim membuka /admin/reports | 403 | 403 | ✅ | ✅ |
| EA-ROL-05 | Peran tim membuka /admin/disputes | 403 | 403 | ✅ | ✅ |
| EA-ROL-06 | Peran tim membuka /admin/plans | 403 | 403 | ✅ | ✅ |
| EA-ROL-07 | Peran tim membuka /admin/ml-model | 403 | 403 | ✅ | ✅ |
| EA-ROL-08 | Peran tim membuka /admin/transactions | 403 | 403 | ✅ | ✅ |
| EA-ROL-09 | Peran wasit membuka /admin/summary | 403 | 403 | ✅ | ✅ |
| EA-ROL-10 | Peran wasit membuka /admin/verifications | 403 | 403 | ✅ | ✅ |
| EA-ROL-11 | Peran wasit membuka /admin/privacy-requests | 403 | 403 | ✅ | ✅ |
| EA-ROL-12 | Peran wasit membuka /admin/reports | 403 | 403 | ✅ | ✅ |
| EA-ROL-13 | Peran wasit membuka /admin/disputes | 403 | 403 | ✅ | ✅ |
| EA-ROL-14 | Peran wasit membuka /admin/plans | 403 | 403 | ✅ | ✅ |
| EA-ROL-15 | Peran wasit membuka /admin/ml-model | 403 | 403 | ✅ | ✅ |
| EA-ROL-16 | Peran wasit membuka /admin/transactions | 403 | 403 | ✅ | ✅ |
| EA-ROL-17 | Peran admin membuka endpoint tim /teams/me | 403/404 (bukan 200/5xx) | 403 | ✅ | ✅ |
| EA-ROL-18 | Peran admin membuka endpoint tim /teams/me/stats | 403/404 (bukan 200/5xx) | 403 | ✅ | ✅ |
| EA-ROL-19 | Peran admin membuka endpoint tim /teams/me/activities | 403/404 (bukan 200/5xx) | 403 | ✅ | ✅ |
| EA-ROL-20 | Peran admin membuka endpoint tim /teams/me/recommendations | 403/404 (bukan 200/5xx) | 403 | ✅ | ✅ |
| EA-ROL-21 | Peran admin membuka endpoint tim /teams | 403/404 (bukan 200/5xx) | 403 | ✅ | ✅ |
| EA-ROL-22 | Peran admin membuka endpoint tim /opponent-requests | 403/404 (bukan 200/5xx) | 403 | ✅ | ✅ |
| EA-ROL-23 | Peran admin membuka endpoint tim /matches | 403/404 (bukan 200/5xx) | 403 | ✅ | ✅ |
| EA-ROL-24 | Peran admin membuka endpoint tim /elo/me | 403/404 (bukan 200/5xx) | 403 | ✅ | ✅ |
| EA-ROL-25 | Peran admin membuka endpoint tim /bookings/me | 403/404 (bukan 200/5xx) | 403 | ✅ | ✅ |
| EA-ROL-26 | Peran admin membuka endpoint tim /subscriptions/me | 403/404 (bukan 200/5xx) | 403 | ✅ | ✅ |
| EA-ROL-27 | Peran wasit membuka endpoint tim /teams/me | 403/404 (bukan 200/5xx) | 403 | ✅ | ✅ |
| EA-ROL-28 | Peran wasit membuka endpoint tim /teams/me/stats | 403/404 (bukan 200/5xx) | 403 | ✅ | ✅ |
| EA-ROL-29 | Peran wasit membuka endpoint tim /teams/me/activities | 403/404 (bukan 200/5xx) | 403 | ✅ | ✅ |
| EA-ROL-30 | Peran wasit membuka endpoint tim /teams/me/recommendations | 403/404 (bukan 200/5xx) | 403 | ✅ | ✅ |
| EA-ROL-31 | Peran wasit membuka endpoint tim /teams | 403/404 (bukan 200/5xx) | 403 | ✅ | ✅ |
| EA-ROL-32 | Peran wasit membuka endpoint tim /opponent-requests | 403/404 (bukan 200/5xx) | 403 | ✅ | ✅ |
| EA-ROL-33 | Peran wasit membuka endpoint tim /matches | 403/404 (bukan 200/5xx) | 403 | ✅ | ✅ |
| EA-ROL-34 | Peran wasit membuka endpoint tim /elo/me | 403/404 (bukan 200/5xx) | 403 | ✅ | ✅ |
| EA-ROL-35 | Peran wasit membuka endpoint tim /bookings/me | 403/404 (bukan 200/5xx) | 403 | ✅ | ✅ |
| EA-ROL-36 | Peran wasit membuka endpoint tim /subscriptions/me | 403/404 (bukan 200/5xx) | 403 | ✅ | ✅ |
| EA-ROL-37 | Peran tim membuka endpoint penyedia /provider/me | 403/404 | 403 | ✅ | ✅ |
| EA-ROL-38 | Peran tim membuka endpoint penyedia /provider/summary | 403/404 | 403 | ✅ | ✅ |
| EA-ROL-39 | Peran tim membuka endpoint penyedia /provider/bookings | 403/404 | 403 | ✅ | ✅ |
| EA-ROL-40 | Peran tim membuka endpoint penyedia /provider/slots | 403/404 | 403 | ✅ | ✅ |
| EA-ROL-41 | Peran tim membuka endpoint penyedia /provider/earnings | 403/404 | 403 | ✅ | ✅ |
| EA-ROL-42 | Peran admin membuka endpoint penyedia /provider/me | 403/404 | 403 | ✅ | ✅ |
| EA-ROL-43 | Peran admin membuka endpoint penyedia /provider/summary | 403/404 | 403 | ✅ | ✅ |
| EA-ROL-44 | Peran admin membuka endpoint penyedia /provider/bookings | 403/404 | 403 | ✅ | ✅ |
| EA-ROL-45 | Peran admin membuka endpoint penyedia /provider/slots | 403/404 | 403 | ✅ | ✅ |
| EA-ROL-46 | Peran admin membuka endpoint penyedia /provider/earnings | 403/404 | 403 | ✅ | ✅ |
| EA-ROL-47 | Tanpa login membuka /admin/summary | 401 | 401 | ✅ | ✅ |
| EA-ROL-48 | Tanpa login membuka /admin/verifications | 401 | 401 | ✅ | ✅ |
| EA-ROL-49 | Tanpa login membuka /admin/privacy-requests | 401 | 401 | ✅ | ✅ |
| EA-ROL-50 | Tanpa login membuka /admin/reports | 401 | 401 | ✅ | ✅ |
| EA-ROL-51 | Tanpa login membuka /admin/disputes | 401 | 401 | ✅ | ✅ |
| EA-ROL-52 | Tanpa login membuka /admin/plans | 401 | 401 | ✅ | ✅ |
| EA-ROL-53 | Tanpa login membuka /admin/ml-model | 401 | 401 | ✅ | ✅ |
| EA-ROL-54 | Tanpa login membuka /admin/transactions | 401 | 401 | ✅ | ✅ |
| EA-ROL-55 | Tanpa login membuka /teams/me | 401 | 401 | ✅ | ✅ |
| EA-ROL-56 | Tanpa login membuka /teams/me/stats | 401 | 401 | ✅ | ✅ |
| EA-ROL-57 | Tanpa login membuka /teams/me/activities | 401 | 401 | ✅ | ✅ |
| EA-ROL-58 | Tanpa login membuka /teams/me/recommendations | 401 | 401 | ✅ | ✅ |
| EA-ROL-59 | Tanpa login membuka /teams | 401 | 401 | ✅ | ✅ |
| EA-ROL-60 | Tanpa login membuka /opponent-requests | 401 | 401 | ✅ | ✅ |
| EA-ROL-61 | Tanpa login membuka /matches | 401 | 401 | ✅ | ✅ |
| EA-ROL-62 | Tanpa login membuka /elo/me | 401 | 401 | ✅ | ✅ |
| EA-ROL-63 | Tanpa login membuka /bookings/me | 401 | 401 | ✅ | ✅ |
| EA-ROL-64 | Tanpa login membuka /subscriptions/me | 401 | 401 | ✅ | ✅ |
| EA-ROL-65 | Tanpa login membuka /provider/me | 401 | 401 | ✅ | ✅ |
| EA-ROL-66 | Tanpa login membuka /provider/summary | 401 | 401 | ✅ | ✅ |
| EA-ROL-67 | Tanpa login membuka /provider/bookings | 401 | 401 | ✅ | ✅ |
| EA-ROL-68 | Tanpa login membuka /provider/slots | 401 | 401 | ✅ | ✅ |
| EA-ROL-69 | Tanpa login membuka /provider/earnings | 401 | 401 | ✅ | ✅ |
| EA-ROL-70 | Tanpa login membuka /notifications | 401 | 401 | ✅ | ✅ |
| EA-ROL-71 | Tanpa login membuka /privacy/requests | 401 | 401 | ✅ | ✅ |
| EA-ROL-72 | Tanpa login membuka /privacy/export | 401 | 401 | ✅ | ✅ |
| EA-ROL-73 | Tanpa login membuka /auth/me | 401 | 401 | ✅ | ✅ |
| EA-ROL-74 | Tim mencoba menonaktifkan cabang (aksi admin) | 403 | 403 | ✅ | ✅ |
| EA-ROL-75 | Tim mencoba mengubah komisi (aksi admin) | 403 | 403 | ✅ | ✅ |
| EA-ROL-76 | Membuka detail pertandingan tim lain (IDOR) | 403/404 | 403 | ✅ | ✅ |
| EA-ROL-77 | Membatalkan pertandingan tim lain (IDOR) | 403/404 | 403 | ✅ | ✅ |

**Logika bisnis** (115/115)

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| EA-BIZ-001 | Daftar dengan email terdaftar beda huruf besar/kecil | 409 errors.email | 409 | ✅ | ✅ |
| EA-BIZ-002 | Daftar dengan email terdaftar + spasi di tepi | 409 | 409 | ✅ | ✅ |
| EA-BIZ-003 | Daftar dengan nomor HP milik akun lain (format +62 + spasi) | 409 errors.phone | 409 | ✅ | ✅ |
| EA-BIZ-004 | Daftar dengan nomor HP milik akun lain (format 62 + strip) | 409 errors.phone | 409 | ✅ | ✅ |
| EA-BIZ-005 | Email DAN nomor HP sama-sama terdaftar | 409, kedua kolom ditandai | 409 | ✅ | ✅ |
| EA-BIZ-006 | Nama 100 karakter (batas tepat) | 200 | 200 | ✅ | ✅ |
| EA-BIZ-007 | Nama 101 karakter (batas +1) | 422 | 422 | ✅ | ✅ |
| EA-BIZ-008 | Nama tim 100 karakter | 200 | 200 | ✅ | ✅ |
| EA-BIZ-009 | Nama tim 101 karakter | 422 | 422 | ✅ | ✅ |
| EA-BIZ-010 | Nama berisi emoji dan aksara non-Latin | 200 | 200 | ✅ | ✅ |
| EA-BIZ-011 | Nama hanya spasi | 422 errors.name | 422 | ✅ | ✅ |
| EA-BIZ-012 | Email tanpa domain tingkat atas (a@b) | 422 | 422 | ✅ | ✅ |
| EA-BIZ-013 | Email 148 karakter (&lt; batas 150) | 200 | 200 | ✅ | ✅ |
| EA-BIZ-014 | Email 151 karakter (&gt; batas 150) | 422 | 422 | ✅ | ✅ |
| EA-BIZ-015 | Bagian lokal email 65 karakter (&gt; batas RFC 64) | 422 | 422 | ✅ | ✅ |
| EA-BIZ-016 | Email dengan tanda plus | 200 | 200 | ✅ | ✅ |
| EA-BIZ-017 | Kata sandi tepat 8 karakter | 200 | 200 | ✅ | ✅ |
| EA-BIZ-018 | Kata sandi huruf & angka lebar penuh (unicode) | 422 (bukan huruf/angka ASCII) | 422 · ditolak | ✅ | ✅ |
| EA-BIZ-019 | Nomor HP 9 digit (batas bawah): 081234567 | 200 | 200 | ✅ | ✅ |
| EA-BIZ-020 | Nomor HP 8 digit: 08123456 | 422 | 422 | ✅ | ✅ |
| EA-BIZ-021 | Nomor HP 16 digit (&gt; batas E.164 15 digit): +6281234567890123 | 422 | 422 | ❌ | ✅ |
| EA-BIZ-022 | Nomor HP dengan strip: 0812-3456-78 | 200 | 200 | ✅ | ✅ |
| EA-BIZ-023 | Nomor HP angka lebar penuh: ０８１２３４５６７８９ | 422 | 422 | ✅ | ✅ |
| EA-BIZ-024 | Nomor HP hanya '+': + | 422 | 422 | ✅ | ✅ |
| EA-BIZ-025 | Nomor HP berisi teks: 0812 3456 7890 ext 1 | 422 | 422 | ✅ | ✅ |
| EA-BIZ-026 | Nomor HP tanda kurung: +62 (812) 3456 | 422 | 422 | ✅ | ✅ |
| EA-BIZ-027 | Peran 'Team' (huruf besar) | 422 | 422 | ✅ | ✅ |
| EA-BIZ-028 | Mendaftar sebagai admin | 422 | 422 | ✅ | ✅ |
| EA-BIZ-029 | Kota berisi tag HTML | 200 atau 422 (disimpan sebagai teks) | 200 | ✅ | ✅ |
| EA-BIZ-030 | Fotografer tanpa nomor HP | 200 (opsional) | 200 | ✅ | ✅ |
| EA-BIZ-031 | Wasit tanpa nama tim | 200 (nama tim hanya untuk peran tim) | 200 | ✅ | ✅ |
| EA-BIZ-032 | Lupa sandi dengan email huruf besar | 200 pesan generik | 200 | ✅ | ✅ |
| EA-BIZ-033 | Lupa sandi email tidak valid | 422 | 422 | ✅ | ✅ |
| EA-BIZ-034 | Kode reset dikirim sebagai angka JSON (bukan string) | 422 errors.code | 422 | ✅ | ✅ |
| EA-BIZ-035 | Kode reset angka lebar penuh | 422 | 422 | ✅ | ✅ |
| EA-BIZ-036 | Kode reset 7 digit | 422 | 422 | ✅ | ✅ |
| EA-BIZ-037 | Pesan gagal reset tidak membedakan email terdaftar/tidak | pesan sama | 422/422 · akun dengan kode aktif menyebut sisa percobaan | ✅ | ✅ |
| EA-BIZ-038 | Kode reset benar tetapi sudah lewat 15 menit | 422 kedaluwarsa | 422 | ✅ | ✅ |
| EA-BIZ-039 | Kode benar + sandi baru tidak memenuhi syarat | 422 errors.password, kode tidak hangus | 422 | ✅ | ✅ |
| EA-BIZ-040 | Kode benar dengan spasi di dalam (' 135 790 ') | 200 (spasi diabaikan) | 200 | ✅ | ✅ |
| EA-BIZ-041 | Permintaan kode ke-4 dalam 1 jam untuk satu akun | tidak membuat kode baru (maks. 3/jam) | 3-&gt;3 | ✅ | ✅ |
| EA-BIZ-042 | Ubah akun memakai nomor HP tim lain | 409 errors.phone | 409 | ✅ | ✅ |
| EA-BIZ-043 | Simpan ulang akun dengan nomor HP sendiri | 200 | 200 | ✅ | ✅ |
| EA-BIZ-044 | Ubah email ke email akun lain (huruf besar) | 409 | 409 | ✅ | ✅ |
| EA-BIZ-045 | Jumlah pemain negatif (-1) | 200 (dinormalisasi) atau 422 | 422 | ✅ | ✅ |
| EA-BIZ-046 | Jumlah pemain nol (0) | 200 (dinormalisasi) atau 422 | 200 | ✅ | ✅ |
| EA-BIZ-047 | Jumlah pemain satu miliar (1000000000) | 200 (dinormalisasi) atau 422 | 422 | ✅ | ✅ |
| EA-BIZ-048 | Jumlah pemain string angka (12) | 200 (dinormalisasi) atau 422 | 200 | ✅ | ✅ |
| EA-BIZ-049 | Jumlah pemain pecahan (1.5) | 200 (dinormalisasi) atau 422 | 200 | ✅ | ✅ |
| EA-BIZ-050 | Level di luar Pemula/Menengah/Mahir | 422, atau 200 dengan level lama dipertahankan | 200, level=Menengah | ✅ | ✅ |
| EA-BIZ-051 | Cabang olahraga tidak dikenal | 422 | 422 | ✅ | ✅ |
| EA-BIZ-052 | Cabang yang sama diulang 50x | 200 (duplikat diabaikan) atau 422 | 200 | ✅ | ✅ |
| EA-BIZ-053 | Jadwal 5.000 karakter | 422 atau 200 (dipotong), bukan 500 | 422 | ✅ | ✅ |
| EA-BIZ-054 | Unggah logo: SVG berisi script | 4xx | 422 | ✅ | ✅ |
| EA-BIZ-055 | Unggah logo: bukan base64 | 4xx | 422 | ✅ | ✅ |
| EA-BIZ-056 | Unggah logo: data URL kosong | 4xx | 422 | ✅ | ✅ |
| EA-BIZ-057 | Unggah logo: GIF | 4xx | 422 | ✅ | ✅ |
| EA-BIZ-058 | Unggah logo: string biasa | 4xx | 422 | ✅ | ✅ |
| EA-BIZ-059 | Unggah logo: PNG 5 MB | 4xx | 422 | ✅ | ✅ |
| EA-BIZ-060 | Kirim undangan: tanggal 30 Februari | 422 | 422 | ✅ | ✅ |
| EA-BIZ-061 | Kirim undangan: format tanggal DD-MM-YYYY | 422 | 422 | ✅ | ✅ |
| EA-BIZ-062 | Kirim undangan: jam 24.00 | 422 | 422 | ✅ | ✅ |
| EA-BIZ-063 | Kirim undangan: jam 19:00 (titik dua) | 200 | 200 | ✅ | ✅ |
| EA-BIZ-064 | Kirim undangan: jam 7.5 | 422 | 422 | ✅ | ✅ |
| EA-BIZ-065 | Kirim undangan: durasi 0 | 422 | 422 | ✅ | ✅ |
| EA-BIZ-066 | Kirim undangan: durasi 481 | 422 | 422 | ✅ | ✅ |
| EA-BIZ-067 | Kirim undangan: durasi '60' (string) | 200 | 200 | ✅ | ✅ |
| EA-BIZ-068 | Kirim undangan: durasi 60.5 | 422 | 422 | ✅ | ✅ |
| EA-BIZ-069 | Kirim undangan: lokasi 3 karakter | 422 | 422 | ✅ | ✅ |
| EA-BIZ-070 | Kirim undangan: lokasi spasi | 422 | 422 | ✅ | ✅ |
| EA-BIZ-071 | Kirim undangan: tanggal kemarin | 422 | 422 | ✅ | ✅ |
| EA-BIZ-072 | Kirim undangan: tanggal 400 hari lagi | 200 | 200 | ✅ | ✅ |
| EA-BIZ-073 | Kirim undangan: ke diri sendiri | 422 | 422 | ✅ | ✅ |
| EA-BIZ-074 | Kirim undangan: ke tim tidak ada | 404 | 404 | ✅ | ✅ |
| EA-BIZ-075 | Kirim undangan: ke id negatif | 404 | 404 | ✅ | ✅ |
| EA-BIZ-076 | Kirim undangan: ke id string | 404 | 404 | ✅ | ✅ |
| EA-BIZ-077 | Kirim undangan: cabang tidak dimiliki lawan | 422 | 422 | ✅ | ✅ |
| EA-BIZ-078 | Kirim undangan: catatan 5.000 karakter | 200/409/422 | 422 | ❌ | ✅ |
| EA-BIZ-079 | Tim belum diverifikasi admin mengirim undangan | 403 TEAM_UNVERIFIED | 403 | ✅ | ✅ |
| EA-BIZ-080 | Undangan hari ini jam 00.00 (sudah lewat) | 422 | 422 | ✅ | ✅ |
| EA-BIZ-081 | Undangan ganda ke tim yang sama | kedua 409 | 200/409 | ✅ | ✅ |
| EA-BIZ-082 | Lawan mengirim balik saat undangan masih menunggu | 409 | 409 | ✅ | ✅ |
| EA-BIZ-083 | Pengirim mencoba menerima undangannya sendiri | 403 | 403 | ✅ | ✅ |
| EA-BIZ-084 | Aksi undangan tidak dikenal | 422 | 422 | ✅ | ✅ |
| EA-BIZ-085 | Penerima mencoba 'membatalkan' (aksi milik pengirim) | 403 | 403 | ✅ | ✅ |
| EA-BIZ-086 | Menerima undangan yang sudah ditolak | 409 | 409 | ✅ | ✅ |
| EA-BIZ-087 | Undangan ke-21 dalam 24 jam (batas 20) | ke-21 = 429, sebelumnya 200 | 429 · 20 diterima | ✅ | ✅ |
| EA-BIZ-088 | Input hasil: skor negatif | 422 | 422 | ✅ | ✅ |
| EA-BIZ-089 | Input hasil: skor pecahan | 422 | 422 | ✅ | ✅ |
| EA-BIZ-090 | Input hasil: skor string 'tiga' | 422 | 422 | ✅ | ✅ |
| EA-BIZ-091 | Input hasil: skor sangat besar | 422 | 422 | ✅ | ✅ |
| EA-BIZ-092 | Input hasil: skor null | 422 | 422 | ✅ | ✅ |
| EA-BIZ-093 | Input hasil: tanpa skor lawan | 422 | 422 | ✅ | ✅ |
| EA-BIZ-094 | Tim penginput mengonfirmasi hasilnya sendiri | 200 tetapi belum final (butuh konfirmasi lawan) | 200, status=result_pending | ✅ | ✅ |
| EA-BIZ-095 | Revisi skor saat menunggu konfirmasi | 200 dan konfirmasi sebelumnya direset | 200, konfirmasi=00 | ✅ | ✅ |
| EA-BIZ-096 | Sengketa hasil tanpa alasan | 422 atau 403 | 422 | ✅ | ✅ |
| EA-BIZ-097 | Laporan: target_type tidak dikenal | 4xx | 422 | ✅ | ✅ |
| EA-BIZ-098 | Laporan: judul kosong | 4xx | 422 | ✅ | ✅ |
| EA-BIZ-099 | Laporan: alasan 10.000 karakter | 4xx | 422 | ✅ | ✅ |
| EA-BIZ-100 | Laporan: target_id negatif | 4xx | 422 | ✅ | ✅ |
| EA-BIZ-101 | Tandai notifikasi yang tidak ada | 404 atau 200 tanpa efek | 200 | ✅ | ✅ |
| EA-BIZ-102 | Tandai semua notifikasi dibaca (berulang aman) | 200 | 200 | ✅ | ✅ |
| EA-BIZ-103 | Cari lawan cabang tidak dikenal | 200 (kembali ke cabang utama) atau 422 | 200 | ✅ | ✅ |
| EA-BIZ-104 | Urutan tidak dikenal | 200 (default) | 200 | ✅ | ✅ |
| EA-BIZ-105 | Filter kota 3.000 karakter | 200 hasil kosong | 200 | ✅ | ✅ |
| EA-BIZ-106 | Injeksi SQL di filter kota | 200 hasil kosong | 200 | ✅ | ✅ |
| EA-BIZ-107 | Rekomendasi untuk tim belum terverifikasi | 200 daftar kosong | 200 | ✅ | ✅ |
| EA-BIZ-108 | Rekomendasi saat cabang utama dinonaktifkan admin | 200 daftar kosong | 200 | ✅ | ✅ |
| EA-BIZ-109 | Cari lawan saat jadwal tim sendiri kosong | 200, skor AI tetap terhitung | 200 | ✅ | ✅ |
| EA-BIZ-110 | ELO ekstrem 3000: peluang menang & skor tetap dalam 0..100 | 0..100 | 200 · peluang menang 100..100 | ✅ | ✅ |
| EA-BIZ-111 | Admin menambah cabang dengan nama kosong | 422 | 422 | ✅ | ✅ |
| EA-BIZ-112 | Admin menambah cabang yang sudah ada | 409/422 | 409 | ✅ | ✅ |
| EA-BIZ-113 | Admin mengisi komisi 150% dan biaya negatif | 422 | 422 | ✅ | ✅ |
| EA-BIZ-114 | Admin mengubah paket yang tidak ada | 404 | 404 | ✅ | ✅ |
| EA-BIZ-115 | Admin memverifikasi pengguna yang tidak ada | 404 | 404 | ✅ | ✅ |

**Fuzzing body** (33/33)

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| EA-FZB-01 | POST /auth/register: 126 kombinasi field x nilai | tidak ada 5xx, selalu JSON | 126/126 aman | ✅ | ✅ |
| EA-FZB-02 | POST /auth/login: 36 kombinasi field x nilai | tidak ada 5xx, selalu JSON | 36/36 aman | ✅ | ✅ |
| EA-FZB-03 | POST /auth/verify-email: 18 kombinasi field x nilai | tidak ada 5xx, selalu JSON | 18/18 aman | ✅ | ✅ |
| EA-FZB-04 | POST /auth/forgot-password: 18 kombinasi field x nilai | tidak ada 5xx, selalu JSON | 18/18 aman | ✅ | ✅ |
| EA-FZB-05 | POST /auth/resend-verification: 18 kombinasi field x nilai | tidak ada 5xx, selalu JSON | 18/18 aman | ✅ | ✅ |
| EA-FZB-06 | POST /auth/reset-password: 54 kombinasi field x nilai | tidak ada 5xx, selalu JSON | 54/54 aman | ✅ | ✅ |
| EA-FZB-07 | POST /auth/change-password: 36 kombinasi field x nilai | tidak ada 5xx, selalu JSON | 36/36 aman | ❌ | ✅ |
| EA-FZB-08 | POST /privacy/requests: 36 kombinasi field x nilai | tidak ada 5xx, selalu JSON | 36/36 aman | ✅ | ✅ |
| EA-FZB-09 | PUT /users/me: 54 kombinasi field x nilai | tidak ada 5xx, selalu JSON | 54/54 aman | ❌ | ✅ |
| EA-FZB-10 | PUT /teams/me: 144 kombinasi field x nilai | tidak ada 5xx, selalu JSON | 144/144 aman | ✅ | ✅ |
| EA-FZB-11 | POST /teams/me/logo: 18 kombinasi field x nilai | tidak ada 5xx, selalu JSON | 18/18 aman | ✅ | ✅ |
| EA-FZB-12 | POST /opponent-requests: 126 kombinasi field x nilai | tidak ada 5xx, selalu JSON | 126/126 aman | ❌ | ✅ |
| EA-FZB-13 | PATCH /opponent-requests/1: 18 kombinasi field x nilai | tidak ada 5xx, selalu JSON | 18/18 aman | ✅ | ✅ |
| EA-FZB-14 | POST /matches/1/propose: 90 kombinasi field x nilai | tidak ada 5xx, selalu JSON | 90/90 aman | ❌ | ✅ |
| EA-FZB-15 | POST /matches/1/result: 54 kombinasi field x nilai | tidak ada 5xx, selalu JSON | 54/54 aman | ✅ | ✅ |
| EA-FZB-16 | POST /matches/1/result/dispute: 18 kombinasi field x nilai | tidak ada 5xx, selalu JSON | 18/18 aman | ✅ | ✅ |
| EA-FZB-17 | POST /reports: 126 kombinasi field x nilai | tidak ada 5xx, selalu JSON | 126/126 aman | ❌ | ✅ |
| EA-FZB-18 | POST /payments/checkout: 36 kombinasi field x nilai | tidak ada 5xx, selalu JSON | 36/36 aman · 1 kombinasi valid diteruskan ke Midtrans (502, tanpa kunci di lingkungan uji) | ✅ | ✅ |
| EA-FZB-19 | POST /payments/1/simulate: 18 kombinasi field x nilai | tidak ada 5xx, selalu JSON | 18/18 aman | ✅ | ✅ |
| EA-FZB-20 | POST /payments/midtrans/notification: 72 kombinasi field x nilai | tidak ada 5xx, selalu JSON | 72/72 aman | ✅ | ✅ |
| EA-FZB-21 | POST /bookings: 90 kombinasi field x nilai | tidak ada 5xx, selalu JSON | 90/90 aman | ✅ | ✅ |
| EA-FZB-22 | POST /reviews: 54 kombinasi field x nilai | tidak ada 5xx, selalu JSON | 54/54 aman | ✅ | ✅ |
| EA-FZB-23 | PUT /provider/me: 198 kombinasi field x nilai | tidak ada 5xx, selalu JSON | 198/198 aman | ❌ | ✅ |
| EA-FZB-24 | POST /provider/slots: 54 kombinasi field x nilai | tidak ada 5xx, selalu JSON | 54/54 aman | ✅ | ✅ |
| EA-FZB-25 | PATCH /provider/bookings/1: 18 kombinasi field x nilai | tidak ada 5xx, selalu JSON | 18/18 aman | ✅ | ✅ |
| EA-FZB-26 | PATCH /admin/verifications/1: 36 kombinasi field x nilai | tidak ada 5xx, selalu JSON | 36/36 aman | ✅ | ✅ |
| EA-FZB-27 | PATCH /admin/privacy-requests/1: 54 kombinasi field x nilai | tidak ada 5xx, selalu JSON | 54/54 aman | ✅ | ✅ |
| EA-FZB-28 | PATCH /admin/reports/1: 18 kombinasi field x nilai | tidak ada 5xx, selalu JSON | 18/18 aman | ✅ | ✅ |
| EA-FZB-29 | PATCH /admin/disputes/1: 72 kombinasi field x nilai | tidak ada 5xx, selalu JSON | 72/72 aman | ✅ | ✅ |
| EA-FZB-30 | PUT /admin/plans/1: 90 kombinasi field x nilai | tidak ada 5xx, selalu JSON | 90/90 aman | ❌ | ✅ |
| EA-FZB-31 | PUT /admin/commission: 36 kombinasi field x nilai | tidak ada 5xx, selalu JSON | 36/36 aman | ✅ | ✅ |
| EA-FZB-32 | POST /admin/sports: 18 kombinasi field x nilai | tidak ada 5xx, selalu JSON | 18/18 aman | ❌ | ✅ |
| EA-FZB-33 | PATCH /admin/sports/1: 18 kombinasi field x nilai | tidak ada 5xx, selalu JSON | 18/18 aman | ✅ | ✅ |

**Fuzzing path** (22/22)

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| EA-FZP-01 | GET /teams/:id dengan 11 id aneh | 4xx, atau dibaca sebagai id bulat; tidak ada 5xx | 11/11 aman · 2 id dibaca sebagai bilangan bulat (1%20OR%201%3D1, 1.5) | ✅ | ✅ |
| EA-FZP-02 | GET /teams/:id/logo dengan 11 id aneh | 4xx, atau dibaca sebagai id bulat; tidak ada 5xx | 11/11 aman | ✅ | ✅ |
| EA-FZP-03 | GET /matches/:id dengan 11 id aneh | 4xx, atau dibaca sebagai id bulat; tidak ada 5xx | 11/11 aman · 2 id dibaca sebagai bilangan bulat (1%20OR%201%3D1, 1.5) | ✅ | ✅ |
| EA-FZP-04 | POST /matches/:id/cancel dengan 11 id aneh | 4xx, atau dibaca sebagai id bulat; tidak ada 5xx | 11/11 aman · 1 id dibaca sebagai bilangan bulat (1.5) | ✅ | ✅ |
| EA-FZP-05 | POST /matches/:id/confirm-schedule dengan 11 id aneh | 4xx, atau dibaca sebagai id bulat; tidak ada 5xx | 11/11 aman | ✅ | ✅ |
| EA-FZP-06 | PATCH /opponent-requests/:id dengan 11 id aneh | 4xx, atau dibaca sebagai id bulat; tidak ada 5xx | 11/11 aman | ✅ | ✅ |
| EA-FZP-07 | GET /payments/:id dengan 11 id aneh | 4xx, atau dibaca sebagai id bulat; tidak ada 5xx | 11/11 aman | ✅ | ✅ |
| EA-FZP-08 | GET /payments/:id/refresh dengan 11 id aneh | 4xx, atau dibaca sebagai id bulat; tidak ada 5xx | 11/11 aman | ✅ | ✅ |
| EA-FZP-09 | POST /payments/:id/reopen dengan 11 id aneh | 4xx, atau dibaca sebagai id bulat; tidak ada 5xx | 11/11 aman | ✅ | ✅ |
| EA-FZP-10 | GET /providers/:id dengan 11 id aneh | 4xx, atau dibaca sebagai id bulat; tidak ada 5xx | 11/11 aman | ✅ | ✅ |
| EA-FZP-11 | PATCH /notifications/:id/read dengan 11 id aneh | 4xx, atau dibaca sebagai id bulat; tidak ada 5xx | 11/11 aman · 3 id dibaca sebagai bilangan bulat (1%20OR%201%3D1, 1.5, 1e3) | ✅ | ✅ |
| EA-FZP-12 | PATCH /provider/bookings/:id dengan 11 id aneh | 4xx, atau dibaca sebagai id bulat; tidak ada 5xx | 11/11 aman | ✅ | ✅ |
| EA-FZP-13 | DELETE /provider/slots/:id dengan 11 id aneh | 4xx, atau dibaca sebagai id bulat; tidak ada 5xx | 11/11 aman | ✅ | ✅ |
| EA-FZP-14 | PATCH /admin/verifications/:id dengan 11 id aneh | 4xx, atau dibaca sebagai id bulat; tidak ada 5xx | 11/11 aman | ✅ | ✅ |
| EA-FZP-15 | GET /admin/verifications/:id/document dengan 11 id aneh | 4xx, atau dibaca sebagai id bulat; tidak ada 5xx | 11/11 aman | ✅ | ✅ |
| EA-FZP-16 | GET /admin/verification-files/:id dengan 11 id aneh | 4xx, atau dibaca sebagai id bulat; tidak ada 5xx | 11/11 aman | ✅ | ✅ |
| EA-FZP-17 | PATCH /admin/privacy-requests/:id dengan 11 id aneh | 4xx, atau dibaca sebagai id bulat; tidak ada 5xx | 11/11 aman | ✅ | ✅ |
| EA-FZP-18 | GET /admin/reports/:id/evidence dengan 11 id aneh | 4xx, atau dibaca sebagai id bulat; tidak ada 5xx | 11/11 aman | ✅ | ✅ |
| EA-FZP-19 | PATCH /admin/reports/:id dengan 11 id aneh | 4xx, atau dibaca sebagai id bulat; tidak ada 5xx | 11/11 aman | ✅ | ✅ |
| EA-FZP-20 | PATCH /admin/disputes/:id dengan 11 id aneh | 4xx, atau dibaca sebagai id bulat; tidak ada 5xx | 11/11 aman | ✅ | ✅ |
| EA-FZP-21 | PUT /admin/plans/:id dengan 11 id aneh | 4xx, atau dibaca sebagai id bulat; tidak ada 5xx | 11/11 aman | ✅ | ✅ |
| EA-FZP-22 | PATCH /admin/sports/:id dengan 11 id aneh | 4xx, atau dibaca sebagai id bulat; tidak ada 5xx | 11/11 aman · 2 id dibaca sebagai bilangan bulat (1%20OR%201%3D1, 1.5) | ✅ | ✅ |

**Fuzzing query** (12/12)

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| EA-FZQ-01 | GET /teams: 32 kombinasi parameter x nilai | tidak ada 5xx | 32/32 aman | ✅ | ✅ |
| EA-FZQ-02 | GET /elo/leaderboard: 16 kombinasi parameter x nilai | tidak ada 5xx | 16/16 aman | ✅ | ✅ |
| EA-FZQ-03 | GET /elo/me: 8 kombinasi parameter x nilai | tidak ada 5xx | 8/8 aman | ✅ | ✅ |
| EA-FZQ-04 | GET /providers: 32 kombinasi parameter x nilai | tidak ada 5xx | 32/32 aman | ✅ | ✅ |
| EA-FZQ-05 | GET /reviews: 8 kombinasi parameter x nilai | tidak ada 5xx | 8/8 aman | ✅ | ✅ |
| EA-FZQ-06 | GET /provider/bookings: 8 kombinasi parameter x nilai | tidak ada 5xx | 8/8 aman | ❌ | ✅ |
| EA-FZQ-07 | GET /provider/earnings: 8 kombinasi parameter x nilai | tidak ada 5xx | 8/8 aman | ✅ | ✅ |
| EA-FZQ-08 | GET /admin/transactions: 16 kombinasi parameter x nilai | tidak ada 5xx | 16/16 aman | ✅ | ✅ |
| EA-FZQ-09 | GET /sports: 8 kombinasi parameter x nilai | tidak ada 5xx | 8/8 aman | ✅ | ✅ |
| EA-FZQ-10 | GET /opponent-requests: 8 kombinasi parameter x nilai | tidak ada 5xx | 8/8 aman | ✅ | ✅ |
| EA-FZQ-11 | GET /matches: 8 kombinasi parameter x nilai | tidak ada 5xx | 8/8 aman | ✅ | ✅ |
| EA-FZQ-12 | GET /teams/me/stats: 8 kombinasi parameter x nilai | tidak ada 5xx | 8/8 aman | ✅ | ✅ |

**Race condition** (5/5)

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| EA-CON-01 | 8 permintaan 'terima undangan' bersamaan | tepat 1 x 200, 1 pertandingan dibuat | 1 sukses, 1 pertandingan · [200, 409, 409, 409, 409, 409, 409, 409] | ✅ | ✅ |
| EA-CON-02 | 6 undangan identik dikirim bersamaan | hanya 1 undangan menunggu | 1 menunggu · [200, 409, 409, 409, 409, 409] | ✅ | ✅ |
| EA-CON-03 | 6 pendaftaran bersamaan dengan email sama | 1 akun, sisanya 409 (bukan 500) | 1 akun, kode [200, 409, 409, 409, 409, 409] | ✅ | ✅ |
| EA-CON-04 | 6 pendaftaran bersamaan dengan nomor HP sama | 1 akun | 1 akun, kode [200, 409, 409, 409, 409, 409] | ✅ | ✅ |
| EA-CON-05 | 10 permintaan baca notifikasi bersamaan | tanpa 5xx | [200] | ✅ | ✅ |

**Latensi** (10/10)

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| EA-PRF-01 | GET /health (20x) | p95 &lt; 2.000 ms | median 60 ms, p95 65 ms | ✅ | ✅ |
| EA-PRF-02 | GET /auth/me (20x) | p95 &lt; 2.000 ms | median 59 ms, p95 78 ms | ✅ | ✅ |
| EA-PRF-03 | GET /teams?sport=Futsal (20x) | p95 &lt; 2.000 ms | median 115 ms, p95 137 ms | ✅ | ✅ |
| EA-PRF-04 | GET /teams/me/recommendations (20x) | p95 &lt; 2.000 ms | median 95 ms, p95 126 ms | ✅ | ✅ |
| EA-PRF-05 | GET /teams/me/stats (20x) | p95 &lt; 2.000 ms | median 68 ms, p95 84 ms | ✅ | ✅ |
| EA-PRF-06 | GET /matches?scope=active (20x) | p95 &lt; 2.000 ms | median 63 ms, p95 82 ms | ✅ | ✅ |
| EA-PRF-07 | GET /notifications (20x) | p95 &lt; 2.000 ms | median 73 ms, p95 92 ms | ✅ | ✅ |
| EA-PRF-08 | GET /elo/leaderboard?sport=Futsal (20x) | p95 &lt; 2.000 ms | median 63 ms, p95 77 ms | ✅ | ✅ |
| EA-PRF-09 | GET /admin/summary (20x) | p95 &lt; 2.000 ms | median 65 ms, p95 93 ms | ✅ | ✅ |
| EA-PRF-10 | GET /admin/ml-model (20x) | p95 &lt; 2.000 ms | median 78 ms, p95 139 ms | ✅ | ✅ |

### 5.5 White box frontend — 35/35 lulus

_Rumus ELO & kesetaraan modul AI JS dengan PHP_

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| WF-01 | rating sama -&gt; 0.5 | 0.5 | 0.5 | ✅ | ✅ |

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| WF-02 | menang vs rating sama -&gt; +16 | {"newA": 1216, "newB": 1184, "deltaA": 16, "deltaB": -16} | {"newA": 1216, "newB": 1184, "deltaA": 16, "deltaB": -16} | ✅ | ✅ |
| WF-03 | seri vs rating sama -&gt; 0 | 0 | 0 | ✅ | ✅ |
| WF-04 | kalah vs rating sama -&gt; -16 | -16 | -16 | ✅ | ✅ |
| WF-05 | kejutan: 1000 mengalahkan 1400 -&gt; +29 | 29 | 29 | ✅ | ✅ |
| WF-06 | favorit menang: 1400 vs 1000 -&gt; +3 | 3 | 3 | ✅ | ✅ |
| WF-07 | zero-sum: deltaA = -deltaB | true | true | ✅ | ✅ |

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| WF-08 | batas 50 -&gt; Seimbang | Seimbang | Seimbang | ✅ | ✅ |
| WF-09 | batas 51 -&gt; Menantang | Menantang | Menantang | ✅ | ✅ |
| WF-10 | batas 120 -&gt; Menantang | Menantang | Menantang | ✅ | ✅ |
| WF-11 | batas 121 -&gt; Jauh berbeda | Jauh berbeda | Jauh berbeda | ✅ | ✅ |

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| WF-12 | vektor #1 | {"score": 93, "probability": 0.9318, "reasons": ["ELO setara (selisih 30 poin)", "Jadwal … | {"score": 93, "probability": 0.9318, "reasons": ["ELO setara (selisih 30 poin)", "Jadwal bermain cocok", "Lev… | ✅ | ✅ |
| WF-13 | vektor #2 | {"score": 0, "probability": 0.0039, "reasons": [], "concerns": ["Memiliki 3 catatan pelan… | {"score": 0, "probability": 0.0039, "reasons": [], "concerns": ["Memiliki 3 catatan pelanggaran", "Level perm… | ✅ | ✅ |
| WF-14 | vektor #3 | {"score": 52, "probability": 0.5186, "reasons": ["Berada di kota yang sama", "Pernah bert… | {"score": 52, "probability": 0.5186, "reasons": ["Berada di kota yang sama", "Pernah bertanding dengan timmu"… | ✅ | ✅ |

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| WF-15 | "Sabtu, 16.00–18.00" vs "Sabtu & Minggu · 18.00–21.00 WIB" | 0.15 | 0.15 | ✅ | ✅ |
| WF-16 | "Senin-Jumat malam" vs "Rabu 19.00" | 0.2 | 0.2 | ✅ | ✅ |
| WF-17 | "(kosong)" vs "Sabtu" | 0.2 | 0.2 | ✅ | ✅ |
| WF-18 | "Senin s/d Jumat sore" vs "Kamis-Selasa malam" | 0.1714 | 0.1714 | ✅ | ✅ |
| WF-19 | "Jum'at-Minggu" vs "Malam minggu" | 0.2333 | 0.2333 | ✅ | ✅ |
| WF-20 | "Main 2 minggu sekali, Sabtu" vs "Weekend, sewa 1.50 jt" | 0.35 | 0.35 | ✅ | ✅ |
| WF-21 | "Sabtu 22.00-01.00" vs "Minggu pagi 07.00 - 09.00" | 0 | 0 | ✅ | ✅ |

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| WF-22 | "Sabtu, 16.00–18.00" | {"days": [5], "slots": [2]} | {"days": [5], "slots": [2]} | ✅ | ✅ |
| WF-23 | "Senin-Jumat malam" | {"days": [0, 1, 2, 3, 4], "slots": [3]} | {"days": [0, 1, 2, 3, 4], "slots": [3]} | ✅ | ✅ |
| WF-24 | "(kosong)" | {"days": [], "slots": []} | {"days": [], "slots": []} | ✅ | ✅ |
| WF-25 | "Senin s/d Jumat sore" | {"days": [0, 1, 2, 3, 4], "slots": [2]} | {"days": [0, 1, 2, 3, 4], "slots": [2]} | ✅ | ✅ |
| WF-26 | "Jum'at-Minggu" | {"days": [4, 5, 6], "slots": []} | {"days": [4, 5, 6], "slots": []} | ✅ | ✅ |
| WF-27 | "Main 2 minggu sekali, Sabtu" | {"days": [5], "slots": []} | {"days": [5], "slots": []} | ✅ | ✅ |
| WF-28 | "Sabtu 22.00-01.00" | {"days": [5], "slots": [3]} | {"days": [5], "slots": [3]} | ✅ | ✅ |
| WF-29 | "Sabtu & Minggu · 18.00–21.00 WIB" | {"days": [5, 6], "slots": [3]} | {"days": [5, 6], "slots": [3]} | ✅ | ✅ |
| WF-30 | "Rabu 19.00" | {"days": [2], "slots": [3]} | {"days": [2], "slots": [3]} | ✅ | ✅ |
| WF-31 | "Sabtu" | {"days": [5], "slots": []} | {"days": [5], "slots": []} | ✅ | ✅ |
| WF-32 | "Kamis-Selasa malam" | {"days": [0, 1, 3, 4, 5, 6], "slots": [3]} | {"days": [0, 1, 3, 4, 5, 6], "slots": [3]} | ✅ | ✅ |
| WF-33 | "Malam minggu" | {"days": [5], "slots": [3]} | {"days": [5], "slots": [3]} | ✅ | ✅ |
| WF-34 | "Weekend, sewa 1.50 jt" | {"days": [5, 6], "slots": []} | {"days": [5, 6], "slots": []} | ✅ | ✅ |
| WF-35 | "Minggu pagi 07.00 - 09.00" | {"days": [6], "slots": [0]} | {"days": [6], "slots": [0]} | ✅ | ✅ |

### 5.6 Edge frontend — 92/92 lulus

_Pustaka format/ELO, AI mock, kesetaraan JS=PHP (400 input acak/fungsi), mock API_

**num** (7/7)

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| EF-FMT-01 | NaN -&gt; "0" | 0 | 0 | ✅ | ✅ |
| EF-FMT-02 | undefined -&gt; "0" | 0 | 0 | ✅ | ✅ |
| EF-FMT-03 | string 'abc' -&gt; "0" | 0 | 0 | ✅ | ✅ |
| EF-FMT-04 | string '1234' -&gt; "1.234" | 1.234 | 1.234 | ✅ | ✅ |
| EF-FMT-05 | -0.4 dibulatkan -&gt; "-0" atau "0" | true | true | ✅ | ✅ |
| EF-FMT-06 | 1e21 tidak melempar error | ok | ok | ✅ | ✅ |
| EF-FMT-07 | Infinity -&gt; "∞" (bukan error) | true | true | ✅ | ✅ |

**rupiah** (3/3)

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| EF-FMT-08 | -49000 -&gt; "Rp-49.000" | Rp-49.000 | Rp-49.000 | ✅ | ✅ |
| EF-FMT-09 | null -&gt; "Rp0" | Rp0 | Rp0 | ✅ | ✅ |
| EF-FMT-10 | 49999.5 dibulatkan -&gt; "Rp50.000" | Rp50.000 | Rp50.000 | ✅ | ✅ |

**dateLong** (7/7)

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| EF-FMT-11 | '2026-10-17' -&gt; '17 Oktober 2026' | 17 Oktober 2026 | 17 Oktober 2026 | ✅ | ✅ |
| EF-FMT-12 | tahun kabisat 2028-02-29 | 29 Februari 2028 | 29 Februari 2028 | ✅ | ✅ |
| EF-FMT-13 | tanggal mustahil '2026-02-30' tidak ditampilkan sebagai 2 Maret | false | false · — | ❌ | ✅ |
| EF-FMT-14 | string kosong tidak menampilkan 'NaN' | false | false · — | ❌ | ✅ |
| EF-FMT-15 | null tidak menampilkan 'NaN' | false | false · — | ✅ | ✅ |
| EF-FMT-16 | objek Date diterima | 1 Januari 2027 | 1 Januari 2027 | ✅ | ✅ |
| EF-FMT-17 | tanggal-waktu ISO lengkap | 17 Oktober 2026 | 17 Oktober 2026 | ✅ | ✅ |

**dateDay** (1/1)

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| EF-FMT-18 | '2026-10-17' -&gt; Sabtu | Sabtu, 17 Oktober 2026 | Sabtu, 17 Oktober 2026 | ✅ | ✅ |

**dateShort** (1/1)

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| EF-FMT-19 | '2026-12-31' -&gt; '31 Des 2026' | 31 Des 2026 | 31 Des 2026 | ✅ | ✅ |

**dayMonth** (1/1)

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| EF-FMT-20 | '2026-01-01' -&gt; '1 Jan' | 1 Jan | 1 Jan | ✅ | ✅ |

**timeRange** (8/8)

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| EF-FMT-21 | '19.00'+60 -&gt; '19.00–20.00' | 19.00–20.00 | 19.00–20.00 | ✅ | ✅ |
| EF-FMT-22 | melewati tengah malam '23.30'+60 -&gt; '23.30–00.30' | 23.30–00.30 | 23.30–00.30 | ✅ | ✅ |
| EF-FMT-23 | format titik dua '19:00'+90 | 19:00–20.30 | 19:00–20.30 | ✅ | ✅ |
| EF-FMT-24 | durasi string '45' | 19.00–19.45 | 19.00–19.45 | ✅ | ✅ |
| EF-FMT-25 | durasi 0 -&gt; jam sama | 19.00–19.00 | 19.00–19.00 | ✅ | ✅ |
| EF-FMT-26 | jam kosong tidak menampilkan 'NaN' | false | false | ✅ | ✅ |
| EF-FMT-27 | durasi bukan angka tidak menampilkan 'NaN' | false | false · 19.00 | ❌ | ✅ |
| EF-FMT-28 | durasi negatif tidak menghasilkan jam negatif | false | false · 00.15–23.45 | ❌ | ✅ |

**initials** (6/6)

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| EF-FMT-29 | 'Garuda United FC' -&gt; 'GU' | GU | GU | ✅ | ✅ |
| EF-FMT-30 | spasi berlebih '  a   b  ' -&gt; 'AB' | AB | AB | ✅ | ✅ |
| EF-FMT-31 | string kosong -&gt; '' |  |  | ✅ | ✅ |
| EF-FMT-32 | null tidak melempar error | ok | ok | ❌ | ✅ |
| EF-FMT-33 | nama diawali emoji tidak menghasilkan karakter rusak | false | false · "🏆J" | ❌ | ✅ |
| EF-FMT-34 | huruf beraksen 'émile ödegaard' -&gt; 'ÉÖ' | ÉÖ | ÉÖ | ✅ | ✅ |

**cx** (1/1)

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| EF-FMT-35 | nilai falsy dibuang | a c | a c | ✅ | ✅ |

**expectedScore** (5/5)

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| EF-ELO-01 | rating sama -&gt; 0.5 | 0.5 | 0.5 | ✅ | ✅ |
| EF-ELO-02 | selisih 400 -&gt; 0.909 | 0.909 | 0.909 | ✅ | ✅ |
| EF-ELO-03 | selisih ekstrem 100.000 -&gt; 1 (tanpa NaN) | 1 | 1 | ✅ | ✅ |
| EF-ELO-04 | selisih ekstrem -100.000 -&gt; mendekati 0 (tanpa NaN) | true | true | ✅ | ✅ |
| EF-ELO-05 | properti: E(a,b) + E(b,a) = 1 untuk 2.000 pasangan | 2000 | 2000 | ✅ | ✅ |

**calcElo** (6/6)

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| EF-ELO-06 | properti: zero-sum & \|delta\| &lt;= K untuk 2.000 laga acak | 2000 | 2000 | ✅ | ✅ |
| EF-ELO-07 | K = 0 -&gt; rating tidak berubah | 0 | 0 | ✅ | ✅ |
| EF-ELO-08 | seri antar rating sama -&gt; 0 | 0 | 0 | ✅ | ✅ |
| EF-ELO-09 | favorit 3000 menang lawan 0 -&gt; +0 | 0 | 0 | ✅ | ✅ |
| EF-ELO-10 | underdog 0 menang lawan 3000 -&gt; +32 | 32 | 32 | ✅ | ✅ |
| EF-ELO-11 | skor NaN tidak menghasilkan rating NaN | false | false | ✅ | ✅ |

**eloGapLabel** (8/8)

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| EF-ELO-12 | selisih 50 -&gt; Seimbang | Seimbang | Seimbang | ✅ | ✅ |
| EF-ELO-13 | selisih -50 -&gt; Seimbang | Seimbang | Seimbang | ✅ | ✅ |
| EF-ELO-14 | selisih 51 -&gt; Menantang | Menantang | Menantang | ✅ | ✅ |
| EF-ELO-15 | selisih -120 -&gt; Menantang | Menantang | Menantang | ✅ | ✅ |
| EF-ELO-16 | selisih 121 -&gt; Jauh berbeda | Jauh berbeda | Jauh berbeda | ✅ | ✅ |
| EF-ELO-17 | selisih 0 -&gt; Seimbang | Seimbang | Seimbang | ✅ | ✅ |
| EF-ELO-18 | selisih 1000000000 -&gt; Jauh berbeda | Jauh berbeda | Jauh berbeda | ✅ | ✅ |
| EF-ELO-19 | NaN tidak melempar error | ok | ok | ✅ | ✅ |

**parseSchedule** (6/6)

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| EF-AI-01 | null -&gt; kosong | {"days": [], "slots": []} | {"days": [], "slots": []} | ✅ | ✅ |
| EF-AI-02 | angka 123 -&gt; kosong | {"days": [], "slots": []} | {"days": [], "slots": []} | ✅ | ✅ |
| EF-AI-03 | 'malam minggu' = Sabtu malam | {"days": [5], "slots": [3]} | {"days": [5], "slots": [3]} | ✅ | ✅ |
| EF-AI-04 | 'Kamis-Selasa' melewati akhir pekan | {"days": [0, 1, 3, 4, 5, 6], "slots": []} | {"days": [0, 1, 3, 4, 5, 6], "slots": []} | ✅ | ✅ |
| EF-AI-05 | teks 100 KB selesai &lt; 500 ms | true | true · 9.8 ms | ✅ | ✅ |
| EF-PAR-01 | JS = PHP untuk 400 teks jadwal acak | 0 | 0 | ✅ | ✅ |

**scheduleOverlap** (2/2)

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| EF-AI-06 | dua jadwal kosong -&gt; 0.2 | 0.2 | 0.2 | ✅ | ✅ |
| EF-PAR-02 | JS = PHP untuk 400 pasangan jadwal acak | 0 | 0 | ✅ | ✅ |

**predict** (3/3)

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| EF-AI-07 | fitur ekstrem -&gt; skor 0, probabilitas terhingga | true | true | ✅ | ✅ |
| EF-AI-08 | fitur kosong {} tidak menghasilkan skor NaN | false | false · 56 | ❌ | ✅ |
| EF-PAR-03 | JS = PHP untuk 400 vektor fitur acak (skor, alasan, catatan) | 0 | 0 | ✅ | ✅ |

**features** (1/1)

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| EF-AI-09 | level tak dikenal & kota beda huruf -&gt; level_diff 0, same_city 1 | [0, 1] | [0, 1] | ✅ | ✅ |

**winChance** (1/1)

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| EF-PAR-04 | JS (lib/elo) = PHP (winChance) untuk 400 pasangan ELO acak | 0 | 0 | ✅ | ✅ |

**mockRequest** (4/4)

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| EF-API-01 | endpoint tidak dikenal -&gt; 404 | 404 | 404 | ✅ | ✅ |
| EF-API-02 | endpoint terlindungi tanpa token -&gt; 401 | 401 | 401 | ✅ | ✅ |
| EF-API-03 | token mock untuk pengguna tidak ada -&gt; 401 | 401 | 401 | ✅ | ✅ |
| EF-API-04 | token acak -&gt; 401 | 401 | 401 | ✅ | ✅ |

**login** (3/3)

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| EF-API-05 | sandi salah -&gt; 401 | 401 | 401 | ✅ | ✅ |
| EF-API-06 | email huruf besar -&gt; 200 | 200 | 200 | ✅ | ✅ |
| EF-API-07 | email & sandi null -&gt; 4xx (bukan crash) | true | true · status 422 | ✅ | ✅ |

**register** (6/6)

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| EF-API-08 | nomor HP sama dengan akun demo (format +62) -&gt; 409 | 409 | 409 | ✅ | ✅ |
| EF-API-09 | email terdaftar beda huruf -&gt; 409 | 409 | 409 | ✅ | ✅ |
| EF-API-10 | peran admin -&gt; 422 | 422 | 422 | ✅ | ✅ |
| EF-API-11 | sandi tanpa angka -&gt; 422 | 422 | 422 | ✅ | ✅ |
| EF-API-12 | nama dengan emoji -&gt; 200 | 200 | 200 | ✅ | ✅ |
| EF-API-13 | email berupa objek -&gt; 422 (bukan crash) | 422 | 422 | ✅ | ✅ |

**forgot-password** (1/1)

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| EF-API-14 | kode 6 digit dibuat (mode demo menampilkan kode) | true | true | ✅ | ✅ |

**reset-password** (5/5)

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| EF-API-15 | kode 4 digit -&gt; 422 errors.code | [422, true] | [422, true] | ✅ | ✅ |
| EF-API-16 | 5x kode salah -&gt; pesan sisa percobaan menurun | true | true · Kode salah. Sisa 4 percobaan. \| Kode salah. Sisa 3 percobaan. \| Kode salah. Sisa 2 percobaan. \| Kod… | ✅ | ✅ |
| EF-API-17 | kode benar setelah 5x salah -&gt; 422 (kode hangus) | 422 | 422 | ✅ | ✅ |
| EF-API-18 | kode baru dengan spasi di dalam -&gt; 200 | 200 | 200 | ✅ | ✅ |
| EF-API-19 | kode dipakai ulang -&gt; 422 | 422 | 422 | ✅ | ✅ |

**teams** (3/3)

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| EF-API-20 | pencarian: semua kartu punya win_chance 0..100 dan skor AI | true | true | ✅ | ✅ |
| EF-API-21 | pencarian: peluang menang konsisten dengan selisih ELO | true | true | ✅ | ✅ |
| EF-API-22 | filter kota berisi injeksi -&gt; daftar kosong | [200, 0] | [200, 0] | ✅ | ✅ |

**recommendations** (1/1)

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| EF-API-23 | maks. 3 tim, skor &gt;= 50, kota sama, urut menurun | true | true | ✅ | ✅ |

**users/me** (2/2)

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| EF-API-24 | ubah nomor HP ke nomor akun lain (format strip) -&gt; 409 | 409 | 409 | ✅ | ✅ |
| EF-API-25 | nama kosong -&gt; 422 | 422 | 422 | ✅ | ✅ |

### 5.7 Black box UI — 22/22 lulus

_Browser sungguhan (agent-browser): alur login, cari lawan, reset sandi, XSS, layar 375 px_

| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |
|---|---|---|---|:---:|:---:|
| UI-01 | Membuka /tim/cari-lawan tanpa login | dialihkan ke /masuk | http://127.0.0.1:5180/masuk | ✅ | ✅ |
| UI-02 | Login dengan sandi salah | pesan 'Email atau kata sandi salah' | http://127.0.0.1:5180/masuk | ✅ | ✅ |
| UI-03 | Halaman daftar menampilkan kolom nomor HP/WhatsApp untuk tim | kolom HP tampil | - | ✅ | ✅ |
| UI-04 | Login kapten tim dengan sandi benar | masuk ke /tim | http://127.0.0.1:5180/tim | ✅ | ✅ |
| UI-05 | Cari lawan menampilkan urutan Rekomendasi AI dan badge skor | 'Rekomendasi AI' terpilih + badge 'Cocok xx%' | 7 badge | ✅ | ✅ |
| UI-06 | Panel detail lawan menampilkan Analisis AI | teks 'Analisis AI' + alasan | - | ✅ | ✅ |
| UI-07 | Kirim undangan tanpa lokasi | pesan 'Lengkapi nama lapangan / lokasi.' | - | ✅ | ✅ |
| UI-08 | Pertandingan aktif menampilkan tombol WhatsApp lawan | link 'Hubungi via WhatsApp' | - | ✅ | ✅ |
| UI-09 | Akun tim membuka /admin | ditolak (dialihkan / tidak ditemukan) | http://127.0.0.1:5180/tim | ✅ | ✅ |
| UI-10 | Admin membuka halaman Model AI matchmaking | ROC-AUC, bobot fitur, perbandingan algoritma | - | ✅ | ✅ |
| UI-11 | Membuka /admin setelah sesi dihapus | dialihkan ke /masuk | http://127.0.0.1:5180/masuk | ✅ | ✅ |
| UI-12 | Kirim formulir masuk kosong | pesan 'Masukkan email yang valid' & 'Kata sandi wajib diisi' | - | ✅ | ✅ |
| UI-13 | Lupa kata sandi -&gt; Kirim kode | pindah ke /reset-password?email=... | http://127.0.0.1:5180/reset-password?email=kapten%40garudaunited.id | ✅ | ✅ |
| UI-14 | Ketik '12ab34567' di kolom kode | tersaring menjadi '123456' | 123456 | ❌ | ✅ |
| UI-15 | Simpan dengan kode salah | pesan 'Kode salah. Sisa ...' atau 'tidak valid' | - | ❌ | ✅ |
| UI-16 | Daftar memakai nomor HP tim lain (format +62) | pesan 'Nomor HP sudah terdaftar' | - | ✅ | ✅ |
| UI-17 | Beranda tim menampilkan kartu rekomendasi AI | 'Rekomendasi lawan minggu ini' + 'Peluang menang' | - | ✅ | ✅ |
| UI-18 | Klik 'Lihat & undang' pada rekomendasi pertama | panel detail menampilkan tim yang sama + 'Peluang menang timmu' | Dago Athletic / Dago Athletic | ✅ | ✅ |
| UI-19 | Profil lawan berisi &lt;img onerror&gt; ditampilkan sebagai teks | script tidak berjalan (window.__xss undefined) | __xss=undefined | ✅ | ✅ |
| UI-20 | Membuka rute tidak dikenal | halaman tidak ditemukan (tanpa layar kosong) | - | ✅ | ✅ |
| UI-21 | Beranda di layar 375px | lebar konten &lt;= lebar layar | 375/375 | ✅ | ✅ |
| UI-22 | Cari lawan di layar 375px | lebar konten &lt;= lebar layar | 375/375 | ✅ | ✅ |

## 6. Cara menjalankan ulang

Semua suite memakai database **uji** `bringit_test` (bukan produksi): `php bin/migrate.php`, `php database/seed.php`, `php database/seed_progress50_demo.php`, lalu jalankan server API uji, misalnya `php -S 127.0.0.1:8099 -t public public/index.php`.

```sh
# backend (dari folder bringit-backend)
TEST_DB=bringit_test php tests/whitebox.php test-results/whitebox_backend.json
TEST_DB=bringit_test php tests/edge_unit.php test-results/edge_unit.json
MYSQL_BIN=mysql python tests/blackbox_api.py http://127.0.0.1:8099/api test-results/blackbox_api.json
MYSQL_BIN=mysql python tests/edge_api.py   http://127.0.0.1:8099/api test-results/edge_api.json
# frontend (dari folder bringit-frontend)
node tests/run.mjs whitebox.test.mjs test-results/whitebox_frontend.json
node tests/run.mjs edge.test.mjs     test-results/edge_frontend.json
bash tests/ui_blackbox.sh http://127.0.0.1:5173 test-results/ui_blackbox.jsonl   # butuh Vite + API uji + agent-browser
# laporan
python bringit-backend/tests/build_report.py test-results LAPORAN-PENGUJIAN.md
```

Setiap suite di-reset ke database yang baru di-seed agar hasil satu suite tidak memengaruhi suite lain.
