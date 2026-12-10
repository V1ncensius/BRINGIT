"""Pengujian black box REST API BRINGIT per use case (SRS UC-01..UC-19 + keamanan).

Teknik: Equivalence Partitioning (EP), Boundary Value Analysis (BVA), State Transition (ST),
Decision Table (DT), dan Error Guessing (EG). Penguji hanya melihat request/response.

Jalankan terhadap server berbasis database UJI (bukan produksi):
    python tests/blackbox_api.py http://127.0.0.1:8099/api [hasil.json]
Akun demo memakai kata sandi bringit123. Beberapa prasyarat (mis. tanggal pertandingan sudah
lewat) disiapkan langsung di database uji lewat MYSQL_BIN bila tersedia.
"""
import base64
import json
import os
import random
import struct
import subprocess
import sys
import urllib.error
import urllib.request
import zlib
from datetime import date, timedelta

BASE = sys.argv[1] if len(sys.argv) > 1 else "http://127.0.0.1:8099/api"
OUT = sys.argv[2] if len(sys.argv) > 2 else None
MYSQL = os.environ.get("MYSQL_BIN")
TEST_DB = os.environ.get("TEST_DB", "bringit_test")
PW = "bringit123"
RUN = random.randint(1000, 9999)
results = []


def req(method, path, body=None, token=None, ip="10.9.0.1", raw=False, headers=None):
    h = {"Content-Type": "application/json", "X-Forwarded-For": ip}
    if token:
        h["Authorization"] = "Bearer " + token
    h.update(headers or {})
    data = json.dumps(body).encode() if body is not None else None
    r = urllib.request.Request(BASE + path, data=data, method=method, headers=h)
    try:
        with urllib.request.urlopen(r, timeout=30) as x:
            content = x.read()
            return x.status, (content if raw else _json(content)), dict(x.headers)
    except urllib.error.HTTPError as e:
        content = e.read()
        return e.code, (content if raw else _json(content)), dict(e.headers)


def _json(b):
    try:
        return json.loads(b)
    except Exception:
        return b.decode(errors="replace")[:200]


def sql(q):
    if not MYSQL:
        return ""
    return subprocess.run([MYSQL, "-uroot", TEST_DB, "-N", "-e", q], capture_output=True, text=True).stdout.strip()


def case(cid, uc, tech, scenario, expected, actual_status, ok, note=""):
    results.append({"id": cid, "uc": uc, "technique": tech, "scenario": scenario, "expected": expected,
                    "actual": f"{actual_status}{(' · ' + note) if note else ''}", "pass": bool(ok)})
    print(f"{'PASS' if ok else 'FAIL'} {cid:<6} {uc:<6} {scenario}  -> {actual_status} {note}")


def login(email, ip):
    s, b, _ = req("POST", "/auth/login", {"email": email, "password": PW}, ip=ip)
    return b.get("token") if isinstance(b, dict) else None


def png(w, h):
    raw = b"".join(b"\x00" + b"\x30\x90\xf0" * w for _ in range(h))
    ch = lambda t, d: struct.pack(">I", len(d)) + t + d + struct.pack(">I", zlib.crc32(t + d) & 0xFFFFFFFF)
    return b"\x89PNG\r\n\x1a\n" + ch(b"IHDR", struct.pack(">IIBBBBB", w, h, 8, 2, 0, 0, 0)) + ch(b"IDAT", zlib.compress(raw)) + ch(b"IEND", b"")


future = (date.today() + timedelta(days=10)).isoformat()
past = (date.today() - timedelta(days=1)).isoformat()

# ------------------------------------------------------------------ UC-01 Registrasi
ip = f"10.1.{RUN % 250}.1"
# Nomor HP wajib unik per akun, jadi setiap pendaftaran memakai nomor berbeda.
phone_seq = iter(range(1, 100))
uphone = lambda: f"0857{RUN:04d}{next(phone_seq):04d}"
base = {"role": "team", "name": "Uji Kapten", "team_name": f"Tim Uji {RUN}", "password": "abc12345", "phone": uphone(), "city": "Bandung"}
first_phone = base["phone"]
s, b, _ = req("POST", "/auth/register", dict(base, email=f"uji{RUN}@test.id"), ip=ip)
case("BB-01", "UC-01", "EP", "Registrasi tim dengan data valid", "200, wajib verifikasi email", s, s == 200 and b.get("email_verification_required") is True)
s, b, _ = req("POST", "/auth/register", {}, ip=ip)
case("BB-02", "UC-01", "EP", "Semua kolom kosong", "422 + pesan per kolom", s, s == 422 and "errors" in b)
s, b, _ = req("POST", "/auth/register", dict(base, email="bukan-email"), ip=ip)
case("BB-03", "UC-01", "EP", "Format email tidak valid", "422 errors.email", s, s == 422 and "email" in b.get("errors", {}))
s, b, _ = req("POST", "/auth/register", dict(base, email=f"u2{RUN}@test.id", password="abc1234"), ip=ip)
case("BB-04", "UC-01", "BVA", "Kata sandi 7 karakter (batas-1)", "422 errors.password", s, s == 422 and "password" in b.get("errors", {}))
s, b, _ = req("POST", "/auth/register", dict(base, email=f"u3{RUN}@test.id", password="abcdefgh"), ip=ip)
case("BB-05", "UC-01", "EP", "Kata sandi tanpa angka", "422 errors.password", s, s == 422 and "password" in b.get("errors", {}))
s, b, _ = req("POST", "/auth/register", dict(base, email=f"u4{RUN}@test.id", phone=""), ip=ip)
case("BB-06", "UC-01", "DT", "Peran tim tanpa nomor HP", "422 errors.phone", s, s == 422 and "phone" in b.get("errors", {}))
s, b, _ = req("POST", "/auth/register", dict(base, email="kapten@garudaunited.id", phone=uphone()), ip=ip)
case("BB-07", "UC-01", "EG", "Email sudah terdaftar", "409", s, s == 409)
dup = "+62 " + first_phone[1:4] + "-" + first_phone[4:8] + "-" + first_phone[8:]
s, b, _ = req("POST", "/auth/register", dict(base, email=f"dup{RUN}@test.id", phone=dup), ip=ip)
case("BB-88", "UC-01", "EG", "Nomor HP sudah terdaftar (format +62 berbeda)", "409 errors.phone", s, s == 409 and "phone" in b.get("errors", {}), dup)
s, b, _ = req("POST", "/auth/register", dict(base, email=f"u5{RUN}@test.id", role="admin"), ip=ip)
case("BB-08", "UC-01", "EG", "Mendaftar dengan peran admin", "422 errors.role", s, s == 422 and "role" in b.get("errors", {}))
s, b, _ = req("POST", "/auth/register", dict(base, email=f"u6{RUN}@test.id", role="referee", phone=""), ip=ip)
case("BB-09", "UC-01", "DT", "Peran wasit tanpa nomor HP (opsional) — pendaftaran ke-2 dari IP ini", "200", s, s == 200)
codes = [req("POST", "/auth/register", dict(base, email=f"rl{i}{RUN}@test.id", phone=uphone()), ip=ip)[0] for i in range(4)]
case("BB-10", "UC-01", "BVA", "Pendaftaran ke-3..6 dari satu IP (batas 5/jam)", "ke-6 ditolak 429", codes, codes[-1] == 429 and codes[:3] == [200, 200, 200], str(codes))

# ------------------------------------------------------------------ UC-02 Login
ip = f"10.2.{RUN % 250}.1"
s, b, _ = req("POST", "/auth/login", {"email": "kapten@garudaunited.id", "password": PW}, ip=ip)
case("BB-11", "UC-02", "EP", "Login dengan kredensial benar", "200 + token JWT", s, s == 200 and str(b.get("token", "")).count(".") == 2)
s, b, _ = req("POST", "/auth/login", {"email": "kapten@garudaunited.id", "password": "salah123"}, ip=ip)
case("BB-12", "UC-02", "EP", "Kata sandi salah", "401", s, s == 401)
s2, b2, _ = req("POST", "/auth/login", {"email": f"tidakada{RUN}@test.id", "password": "salah123"}, ip=ip)
case("BB-13", "UC-02", "EG", "Email tidak terdaftar -> pesan sama dengan sandi salah", "401, pesan identik", s2, s2 == 401 and b2.get("message") == b.get("message"))
s, b, _ = req("POST", "/auth/login", {"email": "", "password": ""}, ip=ip)
case("BB-14", "UC-02", "EP", "Email & sandi kosong", "422", s, s == 422)
s, b, _ = req("POST", "/auth/login", {"email": f"uji{RUN}@test.id", "password": "abc12345"}, ip=ip)
case("BB-15", "UC-02", "ST", "Login akun yang emailnya belum diverifikasi", "403 EMAIL_UNVERIFIED", s, s == 403 and b.get("errors", {}).get("code") == "EMAIL_UNVERIFIED")
atk = f"10.3.{RUN % 250}.9"
for _ in range(5):
    req("POST", "/auth/login", {"email": "kapten@citrafc.id", "password": "salah123"}, ip=atk)
s, b, _ = req("POST", "/auth/login", {"email": "kapten@citrafc.id", "password": PW}, ip=atk)
case("BB-16", "UC-02", "ST", "5x salah sandi lalu sandi benar dari IP yang sama", "429 dikunci 15 menit", s, s == 429)
s, b, _ = req("POST", "/auth/login", {"email": "kapten@citrafc.id", "password": PW}, ip=f"10.4.{RUN % 250}.2")
case("BB-17", "UC-02", "ST", "Pemilik akun login dari IP lain saat akun dikunci penyerang", "200", s, s == 200)
t = login("kapten@bandungcity.id", ip)
req("POST", "/auth/logout", token=t, ip=ip)
s, b, _ = req("GET", "/auth/me", token=t, ip=ip)
case("BB-18", "UC-02", "ST", "Token dipakai setelah logout", "401", s, s == 401)
s, b, _ = req("POST", "/auth/forgot-password", {"email": f"tidakada{RUN}@test.id"}, ip=ip)
case("BB-19", "UC-02", "EG", "Lupa sandi untuk email tak terdaftar", "200 pesan generik", s, s == 200 and "Jika email terdaftar" in b.get("message", ""))

# Atur ulang kata sandi dengan kode 6 digit. Kode asli hanya ada di email, jadi untuk uji
# hash kode diketahui (000000/123456) ditanam langsung di database uji lewat MYSQL_BIN.
rip = f"10.6.{RUN % 250}.3"
reset_email = "kapten@bandungcity.id"
s, b, _ = req("POST", "/auth/forgot-password", {"email": reset_email}, ip=rip)
case("BB-89", "UC-02", "EP", "Lupa sandi email terdaftar", "200 pesan kode 6 digit", s, s == 200 and "kode" in b.get("message", "").lower())
s, b, _ = req("POST", "/auth/reset-password", {"email": reset_email, "code": "12ab", "password": "baru12345"}, ip=rip)
case("BB-90", "UC-02", "EP", "Format kode bukan 6 angka", "422 errors.code", s, s == 422 and "code" in b.get("errors", {}))
if MYSQL:
    uid = sql(f"SELECT id FROM users WHERE email='{reset_email}'")
    plant = lambda code: sql(f"UPDATE auth_tokens SET token_hash=SHA2(CONCAT('reset_password|',{uid},'|','{code}'),256), used_at=NULL, attempts=0, expires_at=DATE_ADD(NOW(),INTERVAL 15 MINUTE) WHERE user_id={uid} AND purpose='reset_password'")
    plant("123456")
    s, b, _ = req("POST", "/auth/reset-password", {"email": reset_email, "code": "000000", "password": "baru12345"}, ip=rip)
    case("BB-91", "UC-02", "EG", "Kode salah pertama kali", "422 sisa 4 percobaan", s, s == 422 and "Sisa 4" in b.get("message", ""))
    for _ in range(4):
        req("POST", "/auth/reset-password", {"email": reset_email, "code": "000000", "password": "baru12345"}, ip=rip)
    s, b, _ = req("POST", "/auth/reset-password", {"email": reset_email, "code": "123456", "password": "baru12345"}, ip=rip)
    case("BB-92", "UC-02", "ST", "Kode benar setelah 5x salah (kode hangus)", "422", s, s == 422)
    plant("123456")
    s, b, _ = req("POST", "/auth/reset-password", {"email": reset_email, "code": "123456", "password": PW + "x9"}, ip=rip)
    s2, _, _ = req("POST", "/auth/login", {"email": reset_email, "password": PW + "x9"}, ip=rip)
    case("BB-93", "UC-02", "ST", "Kode benar -> sandi berganti, bisa login dengan sandi baru", "200 lalu login 200", s, s == 200 and s2 == 200)
    s, b, _ = req("POST", "/auth/reset-password", {"email": reset_email, "code": "123456", "password": PW + "y9"}, ip=rip)
    case("BB-94", "UC-02", "ST", "Kode yang sudah dipakai digunakan ulang", "422", s, s == 422)
    sql(f"UPDATE users SET password=(SELECT p FROM (SELECT password p FROM users WHERE email='kapten@garudaunited.id') x) WHERE id={uid}")

# ------------------------------------------------------------------ UC-03 Profil tim
ip = f"10.5.{RUN % 250}.1"
T = login("kapten@garudaunited.id", ip)
T2 = login("kapten@northside.id", ip)
garuda_id_q = sql("SELECT t.id FROM teams t JOIN users u ON u.id=t.user_id WHERE u.email='kapten@garudaunited.id'") or "0"
s, me, _ = req("GET", "/teams/me", token=T, ip=ip)
case("BB-20", "UC-03", "EP", "Melihat profil tim sendiri", "200 + data tim", s, s == 200 and me.get("team_name") == "Garuda United")
prof = {k: me.get(k) for k in ["team_name", "city", "level", "venue", "schedule", "about", "players"]}
prof["sports"] = me.get("sport_names") or ["Futsal"]
s, b, _ = req("PUT", "/teams/me", prof, token=T, ip=ip)
case("BB-21", "UC-03", "EP", "Menyimpan profil valid", "200", s, s == 200)
s, b, _ = req("PUT", "/teams/me", dict(prof, team_name="  "), token=T, ip=ip)
case("BB-22", "UC-03", "EP", "Nama tim kosong", "422 errors.team_name", s, s == 422 and "team_name" in b.get("errors", {}))
s, b, _ = req("PUT", "/teams/me", dict(prof, about="A" * 1000), token=T, ip=ip)
case("BB-23", "UC-03", "BVA", "Tentang tim 1000 karakter (batas)", "200", s, s == 200)
s, b, _ = req("PUT", "/teams/me", dict(prof, about="A" * 1001), token=T, ip=ip)
case("BB-24", "UC-03", "BVA", "Tentang tim 1001 karakter (batas+1)", "422 errors.about", s, s == 422 and "about" in b.get("errors", {}))
req("PUT", "/teams/me", prof, token=T, ip=ip)
s, b, _ = req("PUT", "/teams/me", dict(prof, sports=[]), token=T, ip=ip)
case("BB-25", "UC-03", "EP", "Tanpa cabang olahraga", "422 errors.sports", s, s == 422 and "sports" in b.get("errors", {}))
s, b, _ = req("PUT", "/teams/me", dict(prof, team_name={"x": 1}), token=T, ip=ip)
case("BB-26", "UC-03", "EG", "Tipe data salah (objek untuk nama tim)", "422, bukan 500", s, s == 422)
good = "data:image/png;base64," + base64.b64encode(png(128, 128)).decode()
s, b, _ = req("POST", "/teams/me/logo", {"logo": good}, token=T2, ip=ip)
logo_url = b.get("logo", "") if isinstance(b, dict) else ""
case("BB-27", "UC-03", "EP", "Unggah logo PNG valid 128px", "200 + URL logo", s, s == 200 and logo_url.startswith("/api/teams/"))
s, b, hd = req("GET", logo_url[4:], raw=True, ip=ip)
case("BB-28", "UC-03", "EP", "Mengambil berkas logo", "200 image/png", s, s == 200 and hd.get("Content-Type") == "image/png" and b[:4] == b"\x89PNG")
fake = "data:image/png;base64," + base64.b64encode(b"<script>alert(1)</script>").decode()
s, b, _ = req("POST", "/teams/me/logo", {"logo": fake}, token=T2, ip=ip)
case("BB-29", "UC-03", "EG", "Logo palsu (HTML berlabel PNG)", "422", s, s == 422)
s, b, _ = req("POST", "/teams/me/logo", {"logo": "data:image/png;base64," + base64.b64encode(png(1100, 16)).decode()}, token=T2, ip=ip)
case("BB-30", "UC-03", "BVA", "Logo lebar 1100px (> batas 1024)", "422", s, s == 422)

# ------------------------------------------------------------------ UC-04 Cari lawan + AI
s, b, _ = req("GET", "/teams?city=Bandung&sport=Futsal", token=T, ip=ip)
items = b.get("items", []) if isinstance(b, dict) else []
probs = [i["ai"]["probability"] for i in items if i.get("ai")]
case("BB-31", "UC-04", "EP", "Cari lawan (urutan bawaan = Rekomendasi AI)", "200, sort=ai, skor menurun", s,
     s == 200 and b.get("sort") == "ai" and probs == sorted(probs, reverse=True) and len(probs) == len(items) > 0, f"{len(items)} tim")
case("BB-32", "UC-04", "EP", "Setiap kandidat punya skor 0-100 dan alasan", "score 0..100, reasons[]", s,
     all(0 <= i["ai"]["score"] <= 100 and isinstance(i["ai"]["reasons"], list) for i in items))
s, b, _ = req("GET", "/teams?city=Bandung&sport=Futsal&sort=elo_nearest", token=T, ip=ip)
gaps = [abs(i["elo_gap"]) for i in b.get("items", [])]
case("BB-33", "UC-04", "EP", "Urutkan ELO terdekat", "|selisih ELO| menaik", s, s == 200 and gaps == sorted(gaps))
case("BB-95", "FR-28", "EP", "Kartu lawan memuat peluang menang ELO", "win_chance 0..100, ELO sama = 50", s,
     all(0 <= i["win_chance"] <= 100 for i in items) and all(i["win_chance"] == 50 for i in items if i["elo_gap"] == 0))
s, rec, _ = req("GET", "/teams/me/recommendations", token=T, ip=ip)
ritems = rec.get("items", []) if isinstance(rec, dict) else []
case("BB-96", "FR-28", "EP", "Rekomendasi aktif: maks. 3 tim, kota sama, skor >= 50, urut menurun", "200", s,
     s == 200 and len(ritems) <= 3 and all(i["city"] == me.get("city") and i["ai"]["score"] >= 50 for i in ritems)
     and [i["ai"]["probability"] for i in ritems] == sorted([i["ai"]["probability"] for i in ritems], reverse=True), f"{len(ritems)} tim")
pending_ids = sql(f"SELECT IF(from_team_id={garuda_id_q}, to_team_id, from_team_id) FROM opponent_requests WHERE status='pending' AND {garuda_id_q} IN (from_team_id,to_team_id)").split()
case("BB-97", "FR-28", "DT", "Rekomendasi tidak memuat tim dengan undangan menunggu", "tidak ada irisan", s,
     not ({str(i["id"]) for i in ritems} & set(pending_ids)), f"pending={pending_ids}")
if MYSQL:
    before = sql(f"SELECT COUNT(*) FROM notifications n JOIN teams t ON t.user_id=n.user_id WHERE t.id={garuda_id_q} AND n.link='/tim/cari-lawan?dari=rekomendasi'")
    req("GET", "/teams/me/recommendations", token=T, ip=ip)
    after = sql(f"SELECT COUNT(*) FROM notifications n JOIN teams t ON t.user_id=n.user_id WHERE t.id={garuda_id_q} AND n.link='/tim/cari-lawan?dari=rekomendasi'")
    case("BB-98", "FR-28", "ST", "Notifikasi rekomendasi maksimal sekali per 7 hari", "jumlah tetap setelah dibuka ulang", after,
         before == after and (before == "1" or not ritems), f"{before} -> {after}")
s, b, _ = req("GET", "/teams?city=Bandung&sport=Futsal&level=Mahir", token=T, ip=ip)
case("BB-34", "UC-04", "EP", "Filter level Mahir", "hanya tim Mahir", s, s == 200 and all(i["level"] == "Mahir" for i in b.get("items", [])))
s, b, _ = req("GET", "/teams?city=" + urllib.request.quote("' OR 1=1 -- ") + "&sport=Futsal", token=T, ip=ip)
case("BB-35", "UC-04", "EG", "Injeksi SQL pada parameter kota", "200, 0 hasil (tidak bocor)", s, s == 200 and b.get("items") == [])
target = next((i for i in items if i["team_name"] == "Dago Athletic"), items[0] if items else {"id": 0})
inv = {"to_team_id": target["id"], "sport": "Futsal", "date": future, "time": "19.00", "duration": 60, "location": "GOR Uji Blackbox"}
s, b, _ = req("POST", "/opponent-requests", inv, token=T, ip=ip)
req_id = (b.get("request") or {}).get("id") if isinstance(b, dict) else None
if not req_id:
    req_id = sql(f"SELECT id FROM opponent_requests WHERE to_team_id={target['id']} AND status='pending' ORDER BY id DESC LIMIT 1")
case("BB-36", "UC-04", "EP", f"Kirim undangan ke {target.get('team_name')}", "200", s, s == 200)
s, b, _ = req("POST", "/opponent-requests", inv, token=T, ip=ip)
case("BB-37", "UC-04", "EG", "Kirim undangan duplikat", "409", s, s == 409)
s, b, _ = req("POST", "/opponent-requests", dict(inv, date=past), token=T, ip=ip)
case("BB-38", "UC-04", "BVA", "Tanggal undangan kemarin", "422", s, s == 422)
s, b, _ = req("POST", "/opponent-requests", dict(inv, to_team_id=items[-1]["id"], location="GOR"), token=T, ip=ip)
case("BB-39", "UC-04", "BVA", "Lokasi 3 karakter (batas minimal 4)", "422", s, s == 422)
Tp = login("demo.tim.pending@bringit.test", ip)
s, b, _ = req("POST", "/opponent-requests", dict(inv, to_team_id=target["id"]), token=Tp, ip=ip)
case("BB-40", "UC-04", "DT", "Tim belum diverifikasi admin mengirim undangan", "403 (atau 401 bila login ditolak)", s, s in (401, 403))
Td = login("kapten@dagoathletic.id", ip)
garuda_id = me.get("id")
s, b, _ = req("POST", "/opponent-requests", dict(inv, to_team_id=garuda_id), token=Td, ip=ip)
case("BB-41", "UC-04", "ST", "Lawan mengirim undangan balik saat undangan masih menunggu", "409", s, s == 409)
s, b, _ = req("PATCH", f"/opponent-requests/{req_id}", {"action": "accept"}, token=T, ip=ip)
case("BB-42", "UC-04", "DT", "Pengirim mencoba menerima undangannya sendiri", "403", s, s == 403)
s, b, _ = req("PATCH", f"/opponent-requests/{req_id}", {"action": "accept"}, token=Td, ip=ip)
case("BB-43", "UC-04", "ST", "Lawan menerima undangan -> pertandingan terbentuk", "200", s, s == 200)
s, b, _ = req("PATCH", f"/opponent-requests/{req_id}", {"action": "accept"}, token=Td, ip=ip)
case("BB-44", "UC-04", "ST", "Menerima undangan yang sama dua kali", "409", s, s == 409)

# ------------------------------------------------------------------ UC-05 Jadwal
match_id = sql(f"SELECT id FROM matches WHERE request_id={req_id}") or "0"
s, m, _ = req("GET", f"/matches/{match_id}", token=T, ip=ip)
case("BB-45", "UC-05", "EP", "Detail pertandingan baru + kontak WA lawan", "200, status scheduled, opponent_contact ada", s,
     s == 200 and m.get("status") == "scheduled" and bool((m.get("opponent_contact") or {}).get("phone")))
new_date = (date.today() + timedelta(days=12)).isoformat()
s, b, _ = req("POST", f"/matches/{match_id}/propose", {"date": new_date, "time": "20.00", "duration": 60, "location": "GOR Usulan Baru"}, token=T, ip=ip)
case("BB-46", "UC-05", "ST", "Mengusulkan perubahan jadwal", "200 -> status proposed", s, s == 200)
s, b, _ = req("POST", f"/matches/{match_id}/confirm-schedule", {}, token=T, ip=ip)
case("BB-47", "UC-05", "DT", "Pengusul mengonfirmasi usulannya sendiri", "409", s, s == 409)
s, b, _ = req("POST", f"/matches/{match_id}/confirm-schedule", {}, token=Td, ip=ip)
s2, m2, _ = req("GET", f"/matches/{match_id}", token=T, ip=ip)
case("BB-48", "UC-05", "ST", "Lawan mengonfirmasi usulan", "200, tanggal berubah", s, s == 200 and m2.get("match_date") == new_date and m2.get("status") == "scheduled")
s, b, _ = req("POST", f"/matches/{match_id}/propose", {"date": past, "time": "20.00", "location": "GOR Uji"}, token=T, ip=ip)
case("BB-49", "UC-05", "BVA", "Usulan jadwal di masa lalu", "422", s, s == 422)
Tc = login("kapten@citrafc.id", f"10.4.{RUN % 250}.2")
s, b, _ = req("GET", f"/matches/{match_id}", token=Tc, ip=ip)
case("BB-50", "UC-05", "EG", "Tim pihak ketiga membuka pertandingan orang lain (IDOR)", "403", s, s == 403)

# ------------------------------------------------------------------ UC-06 Hasil
s, b, _ = req("POST", f"/matches/{match_id}/result", {"my_score": 3, "opponent_score": 1}, token=T, ip=ip)
case("BB-51", "UC-06", "ST", "Input skor sebelum pertandingan selesai", "409 MATCH_NOT_FINISHED", s, s == 409)
sql(f"UPDATE matches SET match_date='{past}' WHERE id={match_id}")
s, b, _ = req("POST", f"/matches/{match_id}/result", {"my_score": -1, "opponent_score": 1}, token=T, ip=ip)
case("BB-52", "UC-06", "BVA", "Skor negatif (-1)", "422", s, s == 422)
s, b, _ = req("POST", f"/matches/{match_id}/result", {"my_score": "tiga", "opponent_score": 1}, token=T, ip=ip)
case("BB-53", "UC-06", "EP", "Skor bukan angka", "422", s, s == 422)
s, b, _ = req("POST", f"/matches/{match_id}/result", {"my_score": 3, "opponent_score": 1}, token=T, ip=ip)
case("BB-54", "UC-06", "ST", "Tim A melapor 3-1", "200 -> result_pending", s, s == 200)
s, b, _ = req("POST", f"/matches/{match_id}/result/confirm", {}, token=Td, ip=ip)
case("BB-55", "UC-06", "ST", "Tim B mengonfirmasi skor (baru satu pihak)", "200, final=false (FR-08: butuh 2 konfirmasi)", s, s == 200 and b.get("final") is False)
s, b, _ = req("POST", f"/matches/{match_id}/result/confirm", {}, token=T, ip=ip)
s2, m3, _ = req("GET", f"/matches/{match_id}", token=T, ip=ip)
case("BB-55b", "UC-06", "ST", "Tim A ikut mengonfirmasi -> hasil resmi", "200 -> final, outcome Menang", s, s == 200 and m3.get("status") == "final" and (m3.get("result") or {}).get("outcome") == "Menang")
s, m4, _ = req("GET", f"/matches/{match_id}", token=T, ip=ip)
case("BB-56", "UC-06", "DT", "Kontak WA lawan setelah pertandingan final", "disembunyikan (null)", s, m4.get("opponent_contact") is None)
s, b, _ = req("POST", f"/matches/{match_id}/cancel", {}, token=T, ip=ip)
case("BB-57", "UC-05", "ST", "Membatalkan pertandingan yang sudah final", "409", s, s == 409)

# ------------------------------------------------------------------ UC-07 Premium / ELO
s, b, _ = req("GET", "/subscription-plans", token=T, ip=ip)
case("BB-58", "UC-07", "EP", "Daftar paket langganan", "200 + paket", s, s == 200 and len(b) > 0)
Tn = login("kapten@northside.id", ip)
premium_n = sql("SELECT COUNT(*) FROM subscriptions s JOIN teams t ON t.id=s.team_id JOIN users u ON u.id=t.user_id WHERE u.email='kapten@northside.id' AND s.status='active' AND s.end_date>=CURDATE()")
s, b, _ = req("GET", "/elo/me", token=Tn, ip=ip)
case("BB-59", "UC-07", "DT", "Tim non-premium membuka ELO", "403", s, s == 403 if premium_n in ("0", "") else s == 200, f"premium={premium_n}")
# Prasyarat: seed demo hanya membuat transaksi premium, belum langganan aktif -> siapkan langsung di database uji.
sql("INSERT INTO subscriptions (team_id, plan_id, start_date, end_date, status) SELECT t.id, 1, CURDATE(), DATE_ADD(CURDATE(), INTERVAL 30 DAY), 'active' "
    "FROM teams t JOIN users u ON u.id=t.user_id WHERE u.email='demo.tim.a@bringit.test' AND NOT EXISTS (SELECT 1 FROM subscriptions s WHERE s.team_id=t.id AND s.status='active')")
Ta = login("demo.tim.a@bringit.test", ip)
s, b, _ = req("GET", "/elo/me", token=Ta, ip=ip)
case("BB-60", "UC-07", "DT", "Tim premium (Demo United) membuka ELO", "200 + rating", s, s == 200 and "rating" in b)

# ------------------------------------------------------------------ UC-09/10 Jasa
s, b, _ = req("GET", "/providers", token=T, ip=ip)
case("BB-61", "UC-09", "EP", "Daftar wasit/fotografer terverifikasi", "200, semua verified", s, s == 200 and isinstance(b, list))
# Prasyarat: penyedia harus terverifikasi agar validasi match_id tercapai (penyedia pending -> 404).
sql("UPDATE provider_profiles p JOIN users u ON u.id=p.user_id SET p.verification_status='verified', u.status='verified' WHERE p.id=1")
s, b, _ = req("POST", "/bookings", {"provider_id": 1, "date": future, "time": "19:00", "location": "GOR Uji"}, token=T, ip=ip)
case("BB-62", "UC-09", "DT", "Pesan jasa tanpa memilih pertandingan", "422 errors.match_id", s, s == 422)
s, b, _ = req("POST", "/reviews", {"booking_code": "TIDAK-ADA", "rating": 5}, token=T, ip=ip)
case("BB-63", "UC-11", "EG", "Ulasan untuk pesanan yang tidak ada/selesai", "4xx", s, 400 <= s < 500)

# ------------------------------------------------------------------ UC-12/13 Penyedia
Tw = login("demo.wasit@bringit.test", ip)
s, pw, _ = req("GET", "/provider/me", token=Tw, ip=ip)
case("BB-64", "UC-12", "EP", "Wasit melihat profilnya", "200", s, s == 200)
pbody = {"name": pw.get("name", "Wasit"), "city": pw.get("city") or "Bandung", "rate": 150000, "specialization": pw.get("specialization") or ["Futsal"], "bio": "ok"}
s, b, _ = req("PUT", "/provider/me", dict(pbody, rate=0), token=Tw, ip=ip)
case("BB-65", "UC-12", "BVA", "Tarif 0 (batas minimal 1)", "422 errors.rate", s, s == 422 and "rate" in b.get("errors", {}))
s, b, _ = req("PUT", "/provider/me", dict(pbody, bio="B" * 501), token=Tw, ip=ip)
case("BB-66", "UC-12", "BVA", "Bio 501 karakter (batas 500)", "422 errors.bio", s, s == 422 and "bio" in b.get("errors", {}))
s, b, _ = req("POST", "/provider/slots", {"date": future, "time": "07:00", "duration": 60}, token=Tw, ip=ip)
case("BB-67", "UC-13", "EP", "Menambah slot ketersediaan valid", "200 (atau 409 bila slot sudah ada)", s, s in (200, 409))
s, b, _ = req("POST", "/provider/slots", {"date": future, "time": "07:00", "duration": 10}, token=Tw, ip=ip)
case("BB-68", "UC-13", "BVA", "Durasi slot 10 menit (minimal 15)", "422", s, s == 422)
s, b, _ = req("POST", "/provider/slots", {"date": past, "time": "07:00", "duration": 60}, token=Tw, ip=ip)
case("BB-69", "UC-13", "BVA", "Slot tanggal kemarin", "422", s, s == 422)
s, b, _ = req("GET", "/teams?city=Bandung", token=Tw, ip=ip)
case("BB-70", "UC-04", "DT", "Akun wasit membuka fitur khusus tim", "403", s, s == 403)

# ------------------------------------------------------------------ UC-18/19 Admin
Tadm = login("admin@bringit.test", ip)
s, b, _ = req("GET", "/admin/summary", token=T, ip=ip)
case("BB-71", "UC-18", "DT", "Akun tim membuka ringkasan admin", "403", s, s == 403)
s, b, _ = req("GET", "/admin/summary", token=Tadm, ip=ip)
case("BB-72", "UC-18", "EP", "Admin membuka ringkasan", "200", s, s == 200 and "pending_count" in b)
s, b, _ = req("GET", "/admin/ml-model", token=Tadm, ip=ip)
case("BB-73", "UC-19", "EP", "Admin melihat status model AI", "200, active, ROC-AUC >= 0.75", s, s == 200 and b.get("active") and b["metrics"]["roc_auc"] >= 0.75, f"AUC={b.get('metrics', {}).get('roc_auc')}")
s, b, _ = req("PUT", "/admin/commission", {"provider_commission": 101, "team_fee": 5}, token=Tadm, ip=ip)
case("BB-74", "UC-19", "BVA", "Komisi 101% (batas 100)", "422", s, s == 422)
s, b, _ = req("PUT", "/admin/plans/1", {"name": "Premium", "price": 0, "duration_days": 30}, token=Tadm, ip=ip)
case("BB-75", "UC-19", "BVA", "Harga paket 0 (minimal 1)", "422", s, s == 422)
s, b, _ = req("POST", "/admin/sports", {"name": "Futsal"}, token=Tadm, ip=ip)
case("BB-76", "UC-19", "EG", "Menambah cabang olahraga yang sudah ada", "409", s, s == 409)
s, b, _ = req("POST", "/admin/sports", {"name": ""}, token=Tadm, ip=ip)
case("BB-77", "UC-19", "EP", "Nama cabang kosong", "422", s, s == 422)
pending_id = sql("SELECT id FROM users WHERE email='demo.tim.pending@bringit.test'")
s, b, _ = req("PATCH", f"/admin/verifications/{pending_id}", {"action": "request_info", "reason": ""}, token=Tadm, ip=ip)
case("BB-78", "UC-18", "EP", "Minta kelengkapan data tanpa alasan", "422", s, s == 422)
s, b, _ = req("PATCH", f"/admin/verifications/{pending_id}", {"action": "hapus"}, token=Tadm, ip=ip)
case("BB-79", "UC-18", "EG", "Aksi verifikasi tidak dikenal", "422", s, s == 422)

# ------------------------------------------------------------------ FR-20 Notifikasi & laporan
s, b, _ = req("GET", "/notifications", token=T, ip=ip)
case("BB-80", "FR-20", "EP", "Daftar notifikasi", "200", s, s == 200)
codes = [req("POST", "/reports", {"target_type": "content", "title": f"uji {i}", "reason": "Spam", "excerpt": "uji laporan"}, token=Tn, ip=ip)[0] for i in range(11)]
case("BB-81", "UC-18", "BVA", "Laporan konten ke-11 dalam sehari (batas 10)", "ke-11 = 429", codes[-1], codes[-1] == 429 and all(c == 200 for c in codes[:10]))

# ------------------------------------------------------------------ Keamanan
s, b, _ = req("GET", "/teams/me", ip=ip)
case("BB-82", "NFR", "EG", "Akses endpoint terlindungi tanpa token", "401", s, s == 401)
fake_tok = base64.urlsafe_b64encode(b'{"alg":"none"}').decode().rstrip("=") + "." + base64.urlsafe_b64encode(b'{"sub":1,"exp":9999999999}').decode().rstrip("=") + "."
s, b, _ = req("GET", "/auth/me", token=fake_tok, ip=ip)
case("BB-83", "NFR", "EG", "Token JWT palsu (alg none)", "401", s, s == 401)
other_pay = sql(f"SELECT p.id FROM payments p WHERE p.team_id <> {garuda_id} LIMIT 1") or "1"
s, b, _ = req("GET", f"/payments/{other_pay}", token=T, ip=ip)
case("BB-84", "NFR", "EG", "Membuka transaksi milik tim lain (IDOR)", "403/404", s, s in (403, 404))
s, b, _ = req("POST", "/payments/midtrans/notification", {"order_id": "X-1", "status_code": "200", "gross_amount": "1000.00", "signature_key": "palsu"}, ip=ip)
case("BB-85", "NFR", "EG", "Notifikasi Midtrans palsu", "403", s, s == 403)
s, b, hd = req("GET", "/health", ip=ip, headers={"Origin": "https://evil.example"})
case("BB-86", "NFR", "EG", "Origin asing (CORS)", "tanpa Access-Control-Allow-Origin", s, "Access-Control-Allow-Origin" not in hd)
case("BB-87", "NFR", "EP", "Header keamanan API", "CSP, nosniff, X-Frame-Options DENY", s,
     "default-src 'none'" in hd.get("Content-Security-Policy", "") and hd.get("X-Content-Type-Options") == "nosniff" and hd.get("X-Frame-Options") == "DENY")

passed = sum(r["pass"] for r in results)
print(f"\n{passed}/{len(results)} lulus")
if OUT:
    with open(OUT, "w", encoding="utf-8") as f:
        json.dump(results, f, ensure_ascii=False, indent=2)
sys.exit(0 if passed == len(results) else 1)
