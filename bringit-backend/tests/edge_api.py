"""Edge test REST API BRINGIT: nilai batas, tipe data salah, input berbahaya, hak akses, dan race condition.

Jalankan terhadap server berbasis database UJI yang baru di-seed (bukan produksi):
    python tests/edge_api.py http://127.0.0.1:8099/api hasil.json
Prasyarat: database uji hasil migrate + database/seed.php + database/seed_progress50_demo.php,
MYSQL_BIN (opsional) untuk menyiapkan prasyarat langsung di database uji.

Kelompok:
  EA-PRO  protokol HTTP (JSON rusak, body raksasa, method/rute salah)
  EA-AUT  token & autentikasi
  EA-ROL  matriks hak akses antar peran
  EA-FZB  fuzzing setiap field body dengan 18 jenis nilai
  EA-FZP  fuzzing path parameter :id
  EA-FZQ  fuzzing query string
  EA-BIZ  skenario logika bisnis & nilai batas
  EA-CON  permintaan bersamaan (race condition)
  EA-PRF  latensi endpoint baca
Aturan umum: server TIDAK BOLEH membalas 5xx dan selalu membalas JSON untuk endpoint API.
"""
import base64
import json
import os
import random
import statistics
import subprocess
import sys
import threading
import time
import urllib.error
import urllib.request
from datetime import date, timedelta

BASE = sys.argv[1] if len(sys.argv) > 1 else "http://127.0.0.1:8099/api"
OUT = sys.argv[2] if len(sys.argv) > 2 else None
MYSQL = os.environ.get("MYSQL_BIN")
TEST_DB = os.environ.get("TEST_DB", "bringit_test")
PW = "bringit123"
RUN = random.randint(1000, 9999)
results = []
_ip = [0]


def next_ip():
    _ip[0] += 1
    n = _ip[0]
    return f"10.{100 + (n // 62500) % 100}.{(n // 250) % 250}.{n % 250 + 1}"


def raw_req(method, path, data=None, token=None, ip=None, headers=None, timeout=60):
    h = {"X-Forwarded-For": ip or next_ip()}
    if data is not None:
        h["Content-Type"] = "application/json"
    if token:
        h["Authorization"] = "Bearer " + token
    h.update(headers or {})
    r = urllib.request.Request(BASE + path, data=data, method=method, headers=h)
    t0 = time.perf_counter()
    try:
        with urllib.request.urlopen(r, timeout=timeout) as x:
            return x.status, x.read(), dict(x.headers), time.perf_counter() - t0
    except urllib.error.HTTPError as e:
        return e.code, e.read(), dict(e.headers), time.perf_counter() - t0
    except Exception as e:  # koneksi putus / timeout dihitung gagal
        return 0, str(e).encode(), {}, time.perf_counter() - t0


def req(method, path, body=None, token=None, ip=None, headers=None):
    data = json.dumps(body).encode() if body is not None else None
    s, raw, hd, dt = raw_req(method, path, data, token, ip, headers)
    try:
        b = json.loads(raw)
    except Exception:
        b = raw.decode(errors="replace")[:200]
    return s, b, hd


def is_json(hd):
    return "application/json" in (hd.get("Content-Type") or hd.get("content-type") or "")


def sql(q):
    if not MYSQL:
        return ""
    # Zona waktu sesi disamakan dengan aplikasi (Database::pdo memakai +07:00).
    return subprocess.run([MYSQL, "-uroot", TEST_DB, "-N", "-e", "SET time_zone='+07:00'; " + q], capture_output=True, text=True).stdout.strip()


def case(cid, group, scenario, expected, actual, ok, note=""):
    results.append({"id": cid, "group": group, "scenario": scenario, "expected": expected,
                    "actual": str(actual) + (f" · {note}" if note else ""), "pass": bool(ok)})
    print(f"{'PASS' if ok else 'FAIL'} {cid:<11} {scenario[:90]}  -> {actual} {note}"[:220])


def login(email, password=PW):
    s, b, _ = req("POST", "/auth/login", {"email": email, "password": password})
    return b.get("token") if isinstance(b, dict) else None


def no5xx(s, hd):
    return 0 < s < 500 and is_json(hd)


future = (date.today() + timedelta(days=12)).isoformat()
far_future = (date.today() + timedelta(days=400)).isoformat()
past = (date.today() - timedelta(days=1)).isoformat()

T = login("kapten@garudaunited.id")          # tim utama (terverifikasi)
T2 = login("kapten@northside.id")            # tim lain
T3 = login("kapten@titans.id")               # tim khusus uji destruktif
A = login("admin@bringit.test")              # admin
PV = login("demo.wasit@bringit.test")        # wasit (menunggu verifikasi)
TP = login("demo.tim.pending@bringit.test")  # tim belum diverifikasi admin
assert all([T, T2, T3, A, PV, TP]), "Akun uji tidak lengkap — jalankan seed.php dan seed_progress50_demo.php"
_, me, _ = req("GET", "/teams/me", token=T)
_, me2, _ = req("GET", "/teams/me", token=T2)
MY_ID, OTHER_ID = me["id"], me2["id"]

# =====================================================================================
# EA-PRO  Protokol HTTP
# =====================================================================================
n = 0
def pro(scenario, method, path, data, expect_fn, expected, token=None, headers=None):
    global n
    n += 1
    s, raw, hd, _ = raw_req(method, path, data, token, headers=headers)
    ok = expect_fn(s) and (is_json(hd) or s == 204)
    case(f"EA-PRO-{n:02d}", "Protokol HTTP", scenario, expected, s, ok)

pro("Body bukan JSON ('halo') ke /auth/login", "POST", "/auth/login", b"halo", lambda s: s == 400, "400")
pro("Body JSON terpotong ('{\"email\":')", "POST", "/auth/login", b'{"email":', lambda s: s == 400, "400")
pro("Body JSON berupa array []", "POST", "/auth/login", b"[]", lambda s: s in (400, 422), "400/422")
pro("Body JSON berupa string", "POST", "/auth/login", b'"teks"', lambda s: s == 400, "400")
pro("Body JSON berupa angka", "POST", "/auth/login", b"123", lambda s: s == 400, "400")
pro("Body JSON null", "POST", "/auth/login", b"null", lambda s: s == 400, "400")
pro("Body kosong ke endpoint POST", "POST", "/auth/login", b"", lambda s: s == 422, "422")
pro("JSON bersarang 2.000 tingkat", "POST", "/auth/login", b'{"a":' * 2000 + b"1" + b"}" * 2000, lambda s: 400 <= s < 500, "4xx, bukan 500")
pro("Body 3 MB (string panjang di email)", "POST", "/auth/login", json.dumps({"email": "a" * 3_000_000, "password": "x"}).encode(), lambda s: 400 <= s < 500, "4xx")
pro("BOM UTF-8 di depan JSON", "POST", "/auth/login", b"\xef\xbb\xbf" + json.dumps({"email": "a@b.co", "password": "x"}).encode(), lambda s: 400 <= s < 500, "4xx")
pro("Byte UTF-8 tidak valid di JSON", "POST", "/auth/login", b'{"email":"\xff\xfe","password":"x"}', lambda s: s == 400, "400")
pro("Rute tidak dikenal", "GET", "/tidak-ada", None, lambda s: s == 404, "404")
pro("Method salah (DELETE /auth/login)", "DELETE", "/auth/login", None, lambda s: s == 404, "404")
pro("Method tak lazim (PATCH /health)", "PATCH", "/health", None, lambda s: s == 404, "404")
pro("Preflight OPTIONS", "OPTIONS", "/auth/login", None, lambda s: s == 204, "204")
pro("Garis miring di akhir (/health/)", "GET", "/health/", None, lambda s: s == 404, "404")
pro("Path traversal (/../config.php)", "GET", "/teams/..%2F..%2Fconfig.php", None, lambda s: s in (401, 404), "401/404", token=None)
pro("Path dengan karakter unicode (di-encode)", "GET", "/tim-%F0%9F%8F%86", None, lambda s: s == 404, "404")
pro("Content-Type text/plain berisi JSON valid", "POST", "/auth/login", json.dumps({"email": "x@y.zz", "password": "salah123"}).encode(), lambda s: s == 401, "401 (tetap diproses)", headers={"Content-Type": "text/plain"})
s, raw, hd, _ = raw_req("GET", "/health", None)
n += 1
case(f"EA-PRO-{n:02d}", "Protokol HTTP", "Header keamanan lengkap di respons", "nosniff, DENY, CSP, no-store, tanpa X-Powered-By", s,
     hd.get("X-Content-Type-Options") == "nosniff" and hd.get("X-Frame-Options") == "DENY" and "default-src 'none'" in hd.get("Content-Security-Policy", "")
     and hd.get("Cache-Control") == "no-store" and "X-Powered-By" not in hd)

# =====================================================================================
# EA-AUT  Token & autentikasi
# =====================================================================================
def b64u(x):
    return base64.urlsafe_b64encode(x).decode().rstrip("=")

hdr, pay, sig = T.split(".")
bad_tokens = {
    "tanpa token": None,
    "string acak": "abc",
    "dua bagian": "a.b",
    "empat bagian": T + ".x",
    "alg none": b64u(b'{"alg":"none","typ":"JWT"}') + "." + pay + ".",
    "payload diubah (sub=1)": hdr + "." + b64u(json.dumps({"sub": 1, "ver": 0, "exp": 9999999999}).encode()) + "." + sig,
    "signature dibalik": hdr + "." + pay + "." + sig[::-1],
    "kedaluwarsa (exp lampau)": hdr + "." + b64u(json.dumps({"sub": MY_ID, "ver": 0, "exp": 1}).encode()) + "." + sig,
    "token 10.000 karakter": "a" * 10000,
    "karakter non-ASCII": "tökén.ñ.ü",
    "spasi saja": "   ",
}
n = 0
for name, tok in bad_tokens.items():
    n += 1
    headers = {"Authorization": "Bearer " + tok} if tok else {}
    s, raw, hd, _ = raw_req("GET", "/auth/me", None, None, headers=headers)
    case(f"EA-AUT-{n:02d}", "Token & autentikasi", f"Token tidak sah: {name}", "401", s, s == 401 and is_json(hd))
n += 1
s, raw, hd, _ = raw_req("GET", "/auth/me", None, None, headers={"Authorization": "bearer " + T})
case(f"EA-AUT-{n:02d}", "Token & autentikasi", "Skema 'bearer' huruf kecil", "200 atau 401 (bukan 5xx)", s, s in (200, 401))
n += 1
s, raw, hd, _ = raw_req("GET", "/auth/me", None, None, headers={"Authorization": "Basic " + base64.b64encode(b"a:b").decode()})
case(f"EA-AUT-{n:02d}", "Token & autentikasi", "Skema Basic, bukan Bearer", "401", s, s == 401)
# Token lama tidak berlaku setelah ganti kata sandi
t_old = login("kapten@dagoathletic.id")
s, b, _ = req("POST", "/auth/change-password", {"current_password": PW, "new_password": "GantiSandi99"}, token=t_old)
s2, _, _ = req("GET", "/auth/me", token=t_old)
n += 1
case(f"EA-AUT-{n:02d}", "Token & autentikasi", "Token lama dipakai setelah ganti kata sandi", "ganti 200, token lama 401", f"{s}/{s2}", s == 200 and s2 == 401)
t_new = login("kapten@dagoathletic.id", "GantiSandi99")
req("POST", "/auth/change-password", {"current_password": "GantiSandi99", "new_password": PW}, token=t_new)
n += 1
s, b, _ = req("POST", "/auth/login", {"email": "  KAPTEN@GarudaUnited.ID  ", "password": PW})
case(f"EA-AUT-{n:02d}", "Token & autentikasi", "Login email huruf besar + spasi di tepi", "200 (dinormalisasi)", s, s == 200)
n += 1
s, b, _ = req("POST", "/auth/login", {"email": "kapten@garudaunited.id", "password": PW + " "})
case(f"EA-AUT-{n:02d}", "Token & autentikasi", "Kata sandi dengan spasi tambahan di akhir", "401 (sandi tidak dipangkas)", s, s == 401)
n += 1
s, b, _ = req("POST", "/auth/login", {"email": "' OR 1=1 -- @x.id", "password": "' OR '1'='1"})
case(f"EA-AUT-{n:02d}", "Token & autentikasi", "Injeksi SQL di email & sandi login", "401", s, s == 401)
n += 1
s, b, _ = req("POST", "/auth/login", {"email": ["kapten@garudaunited.id"], "password": PW})
case(f"EA-AUT-{n:02d}", "Token & autentikasi", "Email login berupa array", "422", s, s == 422)
n += 1
s, b, _ = req("POST", "/auth/login", {"email": "kapten@garudaunited.id", "password": {"$ne": ""}})
case(f"EA-AUT-{n:02d}", "Token & autentikasi", "Sandi berupa objek (gaya NoSQL injection)", "422", s, s == 422)
# bcrypt hanya membaca 72 byte pertama
long_pw = "Ab1" + "x" * 80
s, b, _ = req("POST", "/auth/register", {"role": "team", "name": "Uji Panjang", "team_name": f"Tim Panjang {RUN}", "email": f"panjang{RUN}@test.id",
                                          "password": long_pw, "phone": f"0896{RUN:04d}0001", "city": "Bandung"})
pw_err = (b.get("errors") or {}).get("password", "") if isinstance(b, dict) else ""
sql(f"UPDATE users SET email_verified=1 WHERE email='panjang{RUN}@test.id'")
s2, _, _ = req("POST", "/auth/login", {"email": f"panjang{RUN}@test.id", "password": long_pw[:72] + "BEDA"})
n += 1
case(f"EA-AUT-{n:02d}", "Token & autentikasi", "Sandi 83 karakter (bcrypt hanya membaca 72 byte pertama)", "daftar ditolak 422 'maksimal 72'; login dengan 72 karakter pertama 401", f"daftar {s}, login {s2}",
     s == 422 and "72" in pw_err and s2 == 401, "sandi dipotong diam-diam" if s2 == 200 else "")

# =====================================================================================
# EA-ROL  Matriks hak akses
# =====================================================================================
admin_gets = ["/admin/summary", "/admin/verifications", "/admin/privacy-requests", "/admin/reports", "/admin/disputes", "/admin/plans", "/admin/ml-model", "/admin/transactions"]
team_gets = ["/teams/me", "/teams/me/stats", "/teams/me/activities", "/teams/me/recommendations", "/teams", "/opponent-requests", "/matches", "/elo/me", "/bookings/me", "/subscriptions/me"]
provider_gets = ["/provider/me", "/provider/summary", "/provider/bookings", "/provider/slots", "/provider/earnings"]
n = 0
for role, tok in [("tim", T), ("wasit", PV)]:
    for p in admin_gets:
        n += 1
        s, b, hd = req("GET", p, token=tok)
        case(f"EA-ROL-{n:02d}", "Hak akses", f"Peran {role} membuka {p}", "403", s, s == 403 and is_json(hd))
for role, tok in [("admin", A), ("wasit", PV)]:
    for p in team_gets:
        n += 1
        s, b, hd = req("GET", p, token=tok)
        case(f"EA-ROL-{n:02d}", "Hak akses", f"Peran {role} membuka endpoint tim {p}", "403/404 (bukan 200/5xx)", s, s in (403, 404) and is_json(hd))
for role, tok in [("tim", T), ("admin", A)]:
    for p in provider_gets:
        n += 1
        s, b, hd = req("GET", p, token=tok)
        case(f"EA-ROL-{n:02d}", "Hak akses", f"Peran {role} membuka endpoint penyedia {p}", "403/404", s, s in (403, 404) and is_json(hd))
for p in admin_gets + team_gets + provider_gets + ["/notifications", "/privacy/requests", "/privacy/export", "/auth/me"]:
    n += 1
    s, b, hd = req("GET", p)
    case(f"EA-ROL-{n:02d}", "Hak akses", f"Tanpa login membuka {p}", "401", s, s == 401 and is_json(hd))
n += 1
s, b, _ = req("PATCH", "/admin/sports/1", {"active": False}, token=T)
case(f"EA-ROL-{n:02d}", "Hak akses", "Tim mencoba menonaktifkan cabang (aksi admin)", "403", s, s == 403)
n += 1
s, b, _ = req("PUT", "/admin/commission", {"provider_commission": 0, "team_fee": 0}, token=T)
case(f"EA-ROL-{n:02d}", "Hak akses", "Tim mencoba mengubah komisi (aksi admin)", "403", s, s == 403)
# IDOR notifikasi
nid = sql(f"SELECT n.id FROM notifications n JOIN teams t ON t.user_id=n.user_id WHERE t.id={OTHER_ID} LIMIT 1")
if nid:
    n += 1
    s, b, _ = req("PATCH", f"/notifications/{nid}/read", token=T)
    owner_read = sql(f"SELECT is_read FROM notifications WHERE id={nid}")
    case(f"EA-ROL-{n:02d}", "Hak akses", "Menandai notifikasi milik tim lain sebagai dibaca (IDOR)", "403/404 dan status tidak berubah", f"{s}, is_read={owner_read}", s in (403, 404) and owner_read in ("0", ""))
mid_other = sql(f"SELECT id FROM matches WHERE {MY_ID} NOT IN (team_a_id, team_b_id) LIMIT 1")
if mid_other:
    n += 1
    s, b, _ = req("GET", f"/matches/{mid_other}", token=T)
    case(f"EA-ROL-{n:02d}", "Hak akses", "Membuka detail pertandingan tim lain (IDOR)", "403/404", s, s in (403, 404))
    n += 1
    s, b, _ = req("POST", f"/matches/{mid_other}/cancel", token=T)
    case(f"EA-ROL-{n:02d}", "Hak akses", "Membatalkan pertandingan tim lain (IDOR)", "403/404", s, s in (403, 404))
req_other = sql(f"SELECT id FROM opponent_requests WHERE {MY_ID} NOT IN (from_team_id,to_team_id) AND status='pending' LIMIT 1")
if req_other:
    n += 1
    s, b, _ = req("PATCH", f"/opponent-requests/{req_other}", {"action": "accept"}, token=T)
    case(f"EA-ROL-{n:02d}", "Hak akses", "Menerima undangan yang ditujukan ke tim lain (IDOR)", "403", s, s == 403)

# =====================================================================================
# EA-BIZ  Logika bisnis & nilai batas
# =====================================================================================
n = 0
def biz(scenario, expected, actual, ok, note=""):
    global n
    n += 1
    case(f"EA-BIZ-{n:03d}", "Logika bisnis", scenario, expected, actual, ok, note)

reg_ip = iter(range(1, 10000))
def register(**over):
    body = {"role": "team", "name": "Kapten Uji", "team_name": f"Tim Edge {RUN} {random.randint(1, 10**6)}", "email": f"e{random.randint(1, 10**9)}@test.id",
            "password": "abc12345", "phone": f"0813{random.randint(10**7, 10**8 - 1)}", "city": "Bandung"}
    body.update(over)
    return req("POST", "/auth/register", body, ip=f"10.77.{RUN % 250}.{next(reg_ip) % 250 + 1}")

# --- Registrasi
s, b, _ = register(email="Kapten@GarudaUnited.ID")
biz("Daftar dengan email terdaftar beda huruf besar/kecil", "409 errors.email", s, s == 409 and "email" in b.get("errors", {}))
s, b, _ = register(email="  kapten@garudaunited.id  ")
biz("Daftar dengan email terdaftar + spasi di tepi", "409", s, s == 409)
s, b, _ = register(phone="+62 812 0000 0001")
biz("Daftar dengan nomor HP milik akun lain (format +62 + spasi)", "409 errors.phone", s, s == 409 and "phone" in b.get("errors", {}))
s, b, _ = register(phone="62-812-0000-0001")
biz("Daftar dengan nomor HP milik akun lain (format 62 + strip)", "409 errors.phone", s, s == 409 and "phone" in b.get("errors", {}))
s, b, _ = register(email="kapten@garudaunited.id", phone="081200000001")
biz("Email DAN nomor HP sama-sama terdaftar", "409, kedua kolom ditandai", s, s == 409 and {"email", "phone"} <= set(b.get("errors", {})))
for ln, exp in [(100, 200), (101, 422)]:
    s, b, _ = register(name="N" * ln)
    biz(f"Nama {ln} karakter (batas {'tepat' if ln == 100 else '+1'})", str(exp), s, s == exp)
for ln, exp in [(100, 200), (101, 422)]:
    s, b, _ = register(team_name="T" * (ln - 4) + f"{random.randint(1000, 9999)}")
    biz(f"Nama tim {ln} karakter", str(exp), s, s == exp)
s, b, _ = register(name="🏆 Kapten ʕ•ᴥ•ʔ مرحبا")
biz("Nama berisi emoji dan aksara non-Latin", "200", s, s == 200)
s, b, _ = register(name="   ")
biz("Nama hanya spasi", "422 errors.name", s, s == 422 and "name" in b.get("errors", {}))
s, b, _ = register(email="a@b")
biz("Email tanpa domain tingkat atas (a@b)", "422", s, s == 422)
def long_email(total):
    # bagian lokal 60 karakter + domain berlabel <= 63 karakter agar tetap valid secara format
    local = "u" + str(random.randint(10**8, 10**9 - 1)) + "x" * 50
    rest = total - len(local) - 1 - len(".test.id")
    labels = []
    while rest > 0:
        k = min(40, rest - 1) if rest > 41 else rest
        labels.append("d" * k)
        rest -= k + 1
    return local + "@" + ".".join(labels) + ".test.id"
e148, e151 = long_email(148), long_email(151)
s, b, _ = register(email=e148)
biz(f"Email {len(e148)} karakter (< batas 150)", "200", s, s == 200)
s, b, _ = register(email=e151)
biz(f"Email {len(e151)} karakter (> batas 150)", "422", s, s == 422)
s, b, _ = register(email=("x" * 65) + "@test.id")
biz("Bagian lokal email 65 karakter (> batas RFC 64)", "422", s, s == 422)
s, b, _ = register(email="kapten+uji@test.id")
biz("Email dengan tanda plus", "200", s, s == 200)
s, b, _ = register(password="abcdefg1")
biz("Kata sandi tepat 8 karakter", "200", s, s == 200)
s, b, _ = register(password="Ａｂｃ１２３４５")
biz("Kata sandi huruf & angka lebar penuh (unicode)", "422 (bukan huruf/angka ASCII)", s, s in (200, 422), "diterima" if s == 200 else "ditolak")
for ph, exp, label in [("081234567", 200, "9 digit (batas bawah)"), ("08123456", 422, "8 digit"), ("+6281234567890123", 422, "16 digit (> batas E.164 15 digit)"),
                       ("0812-3456-78", 200, "dengan strip"), ("０８１２３４５６７８９", 422, "angka lebar penuh"), ("+", 422, "hanya '+'"),
                       ("0812 3456 7890 ext 1", 422, "berisi teks"), ("+62 (812) 3456", 422, "tanda kurung")]:
    s, b, _ = register(phone=ph if exp != 200 else ph[:-2] + f"{random.randint(10, 99)}")
    biz(f"Nomor HP {label}: {ph}", str(exp), s, s == exp)
s, b, _ = register(role="Team")
biz("Peran 'Team' (huruf besar)", "422", s, s == 422)
s, b, _ = register(role="admin")
biz("Mendaftar sebagai admin", "422", s, s == 422)
s, b, _ = register(city="<script>alert(1)</script>")
biz("Kota berisi tag HTML", "200 atau 422 (disimpan sebagai teks)", s, s in (200, 422))
s, b, _ = register(role="photographer", phone="")
biz("Fotografer tanpa nomor HP", "200 (opsional)", s, s == 200)
s, b, _ = register(role="referee", phone="", team_name="")
biz("Wasit tanpa nama tim", "200 (nama tim hanya untuk peran tim)", s, s == 200)

# --- Lupa & atur ulang kata sandi
s, b, _ = req("POST", "/auth/forgot-password", {"email": "KAPTEN@garudaunited.id"})
biz("Lupa sandi dengan email huruf besar", "200 pesan generik", s, s == 200)
s, b, _ = req("POST", "/auth/forgot-password", {"email": "bukan-email"})
biz("Lupa sandi email tidak valid", "422", s, s == 422)
s, b, _ = req("POST", "/auth/reset-password", {"email": "kapten@garudaunited.id", "code": 123456, "password": "baru12345"})
biz("Kode reset dikirim sebagai angka JSON (bukan string)", "422 errors.code", s, s == 422)
s, b, _ = req("POST", "/auth/reset-password", {"email": "kapten@garudaunited.id", "code": "１２３４５６", "password": "baru12345"})
biz("Kode reset angka lebar penuh", "422", s, s == 422)
s, b, _ = req("POST", "/auth/reset-password", {"email": "kapten@garudaunited.id", "code": "1234567", "password": "baru12345"})
biz("Kode reset 7 digit", "422", s, s == 422)
s, b, _ = req("POST", "/auth/reset-password", {"email": "tidakada@test.id", "code": "123456", "password": "baru12345"})
s2, b2, _ = req("POST", "/auth/reset-password", {"email": "kapten@garudaunited.id", "code": "000000", "password": "baru12345"})
biz("Pesan gagal reset tidak membedakan email terdaftar/tidak", "pesan sama", f"{s}/{s2}", s == s2 == 422 and (b.get("message") == b2.get("message") or "Sisa" in b2.get("message", "")),
    "akun terdaftar tanpa kode aktif -> pesan identik" if b.get("message") == b2.get("message") else "akun dengan kode aktif menyebut sisa percobaan")
if MYSQL:
    uid = sql("SELECT id FROM users WHERE email='kapten@northside.id'")
    req("POST", "/auth/forgot-password", {"email": "kapten@northside.id"})
    sql(f"UPDATE auth_tokens SET token_hash=SHA2(CONCAT('reset_password|',{uid},'|','135790'),256), expires_at=DATE_SUB(NOW(),INTERVAL 1 SECOND), used_at=NULL, attempts=0 WHERE user_id={uid} AND purpose='reset_password'")
    s, b, _ = req("POST", "/auth/reset-password", {"email": "kapten@northside.id", "code": "135790", "password": "baru12345"})
    biz("Kode reset benar tetapi sudah lewat 15 menit", "422 kedaluwarsa", s, s == 422)
    sql(f"UPDATE auth_tokens SET expires_at=DATE_ADD(NOW(),INTERVAL 15 MINUTE) WHERE user_id={uid} AND purpose='reset_password'")
    s, b, _ = req("POST", "/auth/reset-password", {"email": "kapten@northside.id", "code": " 135 790 ", "password": "short1"})
    biz("Kode benar + sandi baru tidak memenuhi syarat", "422 errors.password, kode tidak hangus", s, s == 422 and "password" in b.get("errors", {}))
    s, b, _ = req("POST", "/auth/reset-password", {"email": "kapten@northside.id", "code": " 135 790 ", "password": PW})
    biz("Kode benar dengan spasi di dalam (' 135 790 ')", "200 (spasi diabaikan)", s, s == 200)
    T2 = login("kapten@northside.id")
    for i in range(3):
        req("POST", "/auth/forgot-password", {"email": "kapten@titans.id"})
    cnt = sql("SELECT COUNT(*) FROM auth_token_requests r JOIN users u ON u.id=r.user_id WHERE u.email='kapten@titans.id' AND r.purpose='reset_password'")
    req("POST", "/auth/forgot-password", {"email": "kapten@titans.id"})
    cnt2 = sql("SELECT COUNT(*) FROM auth_token_requests r JOIN users u ON u.id=r.user_id WHERE u.email='kapten@titans.id' AND r.purpose='reset_password'")
    biz("Permintaan kode ke-4 dalam 1 jam untuk satu akun", "tidak membuat kode baru (maks. 3/jam)", f"{cnt}->{cnt2}", cnt == cnt2 == "3")

# --- Profil & akun
s, b, _ = req("PUT", "/users/me", {"name": "Rizky", "email": "kapten@garudaunited.id", "phone": "+62 812 0000 0002"}, token=T)
biz("Ubah akun memakai nomor HP tim lain", "409 errors.phone", s, s == 409)
s, b, _ = req("PUT", "/users/me", {"name": "Rizky", "email": "kapten@garudaunited.id", "phone": "0812 0000 0001"}, token=T)
biz("Simpan ulang akun dengan nomor HP sendiri", "200", s, s == 200)
s, b, _ = req("PUT", "/users/me", {"name": "Rizky", "email": "KAPTEN@NORTHSIDE.ID", "phone": "0812 0000 0001"}, token=T)
biz("Ubah email ke email akun lain (huruf besar)", "409", s, s == 409)
_, prof, _ = req("GET", "/teams/me", token=T)
pbody = {k: prof.get(k) for k in ["team_name", "city", "level", "venue", "schedule", "about", "players"]}
pbody["sports"] = prof.get("sport_names") or ["Futsal"]
for pl, label in [(-1, "negatif"), (0, "nol"), (10**9, "satu miliar"), ("12", "string angka"), (1.5, "pecahan")]:
    s, b, _ = req("PUT", "/teams/me", dict(pbody, players=pl), token=T)
    biz(f"Jumlah pemain {label} ({pl})", "200 (dinormalisasi) atau 422", s, s in (200, 422))
s, b, _ = req("PUT", "/teams/me", dict(pbody, level="Profesional"), token=T)
lvl = req("GET", "/teams/me", token=T)[1].get("level")
biz("Level di luar Pemula/Menengah/Mahir", "422, atau 200 dengan level lama dipertahankan", f"{s}, level={lvl}", s == 422 or (s == 200 and lvl == pbody["level"]))
s, b, _ = req("PUT", "/teams/me", dict(pbody, sports=["Quidditch"]), token=T)
biz("Cabang olahraga tidak dikenal", "422", s, s == 422)
s, b, _ = req("PUT", "/teams/me", dict(pbody, sports=["Futsal"] * 50), token=T)
biz("Cabang yang sama diulang 50x", "200 (duplikat diabaikan) atau 422", s, s in (200, 422))
s, b, _ = req("PUT", "/teams/me", dict(pbody, schedule="S" * 5000), token=T)
biz("Jadwal 5.000 karakter", "422 atau 200 (dipotong), bukan 500", s, s in (200, 422))
s, b, _ = req("PUT", "/teams/me", pbody, token=T)
for label, logo in [("SVG berisi script", "data:image/svg+xml;base64," + base64.b64encode(b"<svg onload=alert(1)></svg>").decode()),
                    ("bukan base64", "data:image/png;base64,@@@@"), ("data URL kosong", "data:image/png;base64,"),
                    ("GIF", "data:image/gif;base64,R0lGODlhAQABAAAAACw="), ("string biasa", "halo"),
                    ("PNG 5 MB", "data:image/png;base64," + base64.b64encode(b"\x89PNG\r\n\x1a\n" + b"0" * 5_000_000).decode())]:
    s, b, _ = req("POST", "/teams/me/logo", {"logo": logo}, token=T2)
    biz(f"Unggah logo: {label}", "4xx", s, 400 <= s < 500)

# --- Undangan sparring
inv = {"to_team_id": OTHER_ID, "sport": "Futsal", "date": future, "time": "19.00", "duration": 60, "location": "GOR Edge"}
for label, over, exp in [("tanggal 30 Februari", {"date": "2027-02-30"}, 422), ("format tanggal DD-MM-YYYY", {"date": "17-10-2026"}, 422),
                         ("jam 24.00", {"time": "24.00"}, 422), ("jam 19:00 (titik dua)", {"time": "19:00"}, 200), ("jam 7.5", {"time": "7.5"}, 422),
                         ("durasi 0", {"duration": 0}, 422), ("durasi 481", {"duration": 481}, 422), ("durasi '60' (string)", {"duration": "60"}, 200),
                         ("durasi 60.5", {"duration": 60.5}, 422), ("lokasi 3 karakter", {"location": "GOR"}, 422), ("lokasi spasi", {"location": "     "}, 422),
                         ("tanggal kemarin", {"date": past}, 422), ("tanggal 400 hari lagi", {"date": far_future}, 200),
                         ("ke diri sendiri", {"to_team_id": MY_ID}, 422), ("ke tim tidak ada", {"to_team_id": 99999999}, 404),
                         ("ke id negatif", {"to_team_id": -5}, 404), ("ke id string", {"to_team_id": "abc"}, 404),
                         ("cabang tidak dimiliki lawan", {"sport": "Padel"}, 422), ("catatan 5.000 karakter", {"note": "n" * 5000}, (200, 409, 422))]:
    sql(f"DELETE FROM opponent_requests WHERE from_team_id={MY_ID} AND to_team_id={OTHER_ID} AND status='pending'")
    s, b, _ = req("POST", "/opponent-requests", dict(inv, **over), token=T)
    exp_set = exp if isinstance(exp, tuple) else (exp,)
    biz(f"Kirim undangan: {label}", "/".join(map(str, exp_set)), s, s in exp_set)
sql(f"DELETE FROM opponent_requests WHERE from_team_id={MY_ID} AND to_team_id={OTHER_ID} AND status='pending'")
s, b, _ = req("POST", "/opponent-requests", inv, token=TP)
biz("Tim belum diverifikasi admin mengirim undangan", "403 TEAM_UNVERIFIED", s, s == 403)
today_now = (date.today()).isoformat()
s, b, _ = req("POST", "/opponent-requests", dict(inv, date=today_now, time="00.00"), token=T)
biz("Undangan hari ini jam 00.00 (sudah lewat)", "422", s, s == 422)
s, b, _ = req("POST", "/opponent-requests", inv, token=T)
s2, b2, _ = req("POST", "/opponent-requests", inv, token=T)
biz("Undangan ganda ke tim yang sama", "kedua 409", f"{s}/{s2}", s == 200 and s2 == 409)
s3, b3, _ = req("POST", "/opponent-requests", dict(inv, to_team_id=MY_ID), token=T2)
biz("Lawan mengirim balik saat undangan masih menunggu", "409", s3, s3 == 409)
rid = b.get("request", {}).get("id") if isinstance(b, dict) else None
if rid:
    s, b, _ = req("PATCH", f"/opponent-requests/{rid}", {"action": "accept"}, token=T)
    biz("Pengirim mencoba menerima undangannya sendiri", "403", s, s == 403)
    s, b, _ = req("PATCH", f"/opponent-requests/{rid}", {"action": "terbang"}, token=T2)
    biz("Aksi undangan tidak dikenal", "422", s, s == 422)
    s, b, _ = req("PATCH", f"/opponent-requests/{rid}", {"action": "cancel"}, token=T2)
    biz("Penerima mencoba 'membatalkan' (aksi milik pengirim)", "403", s, s == 403)
    s, b, _ = req("PATCH", f"/opponent-requests/{rid}", {"action": "reject"}, token=T2)
    s2, b2, _ = req("PATCH", f"/opponent-requests/{rid}", {"action": "accept"}, token=T2)
    biz("Menerima undangan yang sudah ditolak", "409", s2, s == 200 and s2 == 409)
if MYSQL:
    sql(f"DELETE FROM opponent_requests WHERE from_team_id={MY_ID} AND created_at >= DATE_SUB(NOW(), INTERVAL 1 DAY)")
    others = sql(f"SELECT t.id FROM teams t JOIN team_sports s ON s.team_id=t.id WHERE s.sport_category_id=1 AND t.verified=1 AND t.id<>{MY_ID} LIMIT 25").split()
    codes = []
    for i in range(21):
        tgt = int(others[i % len(others)])
        sql(f"UPDATE opponent_requests SET status='cancelled' WHERE from_team_id={MY_ID} AND to_team_id={tgt} AND status='pending'")
        sql(f"UPDATE opponent_requests SET status='cancelled' WHERE to_team_id={MY_ID} AND from_team_id={tgt} AND status='pending'")
        codes.append(req("POST", "/opponent-requests", dict(inv, to_team_id=tgt), token=T)[0])
    biz("Undangan ke-21 dalam 24 jam (batas 20)", "ke-21 = 429, sebelumnya 200", codes[-1], codes[-1] == 429 and all(c == 200 for c in codes[:20]), str(codes.count(200)) + " diterima")
    sql(f"UPDATE opponent_requests SET status='cancelled' WHERE from_team_id={MY_ID} AND status='pending'")

# --- Pertandingan & hasil
mid = sql(f"SELECT id FROM matches WHERE status='scheduled' AND {MY_ID} IN (team_a_id,team_b_id) AND match_date < CURDATE() LIMIT 1") or \
      sql(f"SELECT id FROM matches WHERE status='scheduled' AND {MY_ID} IN (team_a_id,team_b_id) LIMIT 1")
if mid and MYSQL:
    sql(f"UPDATE matches SET match_date=DATE_SUB(CURDATE(), INTERVAL 1 DAY) WHERE id={mid}")
    for label, body, exp in [("skor negatif", {"my_score": -1, "opponent_score": 0}, 422), ("skor pecahan", {"my_score": 1.5, "opponent_score": 0}, 422),
                             ("skor string 'tiga'", {"my_score": "tiga", "opponent_score": 0}, 422), ("skor sangat besar", {"my_score": 10**9, "opponent_score": 0}, 422),
                             ("skor null", {"my_score": None, "opponent_score": 1}, 422), ("tanpa skor lawan", {"my_score": 1}, 422)]:
        s, b, _ = req("POST", f"/matches/{mid}/result", body, token=T)
        biz(f"Input hasil: {label}", str(exp), s, s == exp)
    s, b, _ = req("POST", f"/matches/{mid}/result", {"my_score": 3, "opponent_score": 2, "note": "<b>tebal</b>"}, token=T)
    s2, b2, _ = req("POST", f"/matches/{mid}/result/confirm", token=T)
    st = sql(f"SELECT status FROM matches WHERE id={mid}")
    biz("Tim penginput mengonfirmasi hasilnya sendiri", "200 tetapi belum final (butuh konfirmasi lawan)", f"{s2}, status={st}", s == 200 and s2 == 200 and st == "result_pending" and b2.get("final") is False)
    s3, b3, _ = req("POST", f"/matches/{mid}/result", {"my_score": 9, "opponent_score": 0}, token=T)
    conf = sql(f"SELECT CONCAT(confirmed_by_a,confirmed_by_b) FROM match_results WHERE match_id={mid}")
    biz("Revisi skor saat menunggu konfirmasi", "200 dan konfirmasi sebelumnya direset", f"{s3}, konfirmasi={conf}", s3 == 200 and conf == "00")
    s4, b4, _ = req("POST", f"/matches/{mid}/result/dispute", {"reason": ""}, token=T2 if str(OTHER_ID) in sql(f"SELECT CONCAT(team_a_id,',',team_b_id) FROM matches WHERE id={mid}").split(",") else T)
    biz("Sengketa hasil tanpa alasan", "422 atau 403", s4, s4 in (403, 422))
future_mid = sql(f"SELECT id FROM matches WHERE status='scheduled' AND {MY_ID} IN (team_a_id,team_b_id) AND match_date > CURDATE() LIMIT 1")
if future_mid:
    s, b, _ = req("POST", f"/matches/{future_mid}/result", {"my_score": 1, "opponent_score": 0}, token=T)
    biz("Input hasil untuk pertandingan yang belum dimainkan", "409/422", s, s in (409, 422))

# --- Laporan konten & notifikasi
for label, body in [("target_type tidak dikenal", {"target_type": "galaksi", "title": "x", "reason": "Spam"}),
                    ("judul kosong", {"target_type": "content", "title": "", "reason": "Spam"}),
                    ("alasan 10.000 karakter", {"target_type": "content", "title": "x", "reason": "r" * 10000}),
                    ("target_id negatif", {"target_type": "team", "target_id": -1, "title": "x", "reason": "Spam"})]:
    s, b, _ = req("POST", "/reports", body, token=T3)
    biz(f"Laporan: {label}", "4xx", s, 400 <= s < 500)
s, b, _ = req("PATCH", "/notifications/99999999/read", token=T)
biz("Tandai notifikasi yang tidak ada", "404 atau 200 tanpa efek", s, s in (200, 404))
s, b, _ = req("POST", "/notifications/read-all", token=T)
biz("Tandai semua notifikasi dibaca (berulang aman)", "200", s, s == 200)

# --- Pencarian & rekomendasi
s, b, _ = req("GET", "/teams?sport=TidakAda", token=T)
biz("Cari lawan cabang tidak dikenal", "200 (kembali ke cabang utama) atau 422", s, s in (200, 422))
s, b, _ = req("GET", "/teams?sort=acak", token=T)
biz("Urutan tidak dikenal", "200 (default)", s, s == 200)
s, b, _ = req("GET", "/teams?city=" + "A" * 3000, token=T)
biz("Filter kota 3.000 karakter", "200 hasil kosong", s, s == 200 and b.get("items") == [])
s, b, _ = req("GET", "/teams?city=%27%20OR%201%3D1%20--", token=T)
biz("Injeksi SQL di filter kota", "200 hasil kosong", s, s == 200 and b.get("items") == [])
s, b, _ = req("GET", "/teams/me/recommendations", token=TP)
biz("Rekomendasi untuk tim belum terverifikasi", "200 daftar kosong", s, s == 200 and b.get("items") == [])
if MYSQL:
    sql("UPDATE sport_categories SET active=0 WHERE id=1")
    s, b, _ = req("GET", "/teams/me/recommendations", token=T)
    sql("UPDATE sport_categories SET active=1 WHERE id=1")
    biz("Rekomendasi saat cabang utama dinonaktifkan admin", "200 daftar kosong", s, s == 200 and b.get("items") == [])
    sql(f"UPDATE teams SET schedule='' WHERE id={MY_ID}")
    s, b, _ = req("GET", "/teams?sport=Futsal", token=T)
    sql(f"UPDATE teams SET schedule='{pbody['schedule'] or ''}' WHERE id={MY_ID}")
    biz("Cari lawan saat jadwal tim sendiri kosong", "200, skor AI tetap terhitung", s, s == 200 and all(i.get("ai") for i in b.get("items", [])))
    sql(f"UPDATE elo_ratings SET rating=3000 WHERE team_id={MY_ID} AND sport_category_id=1")
    s, b, _ = req("GET", "/teams?sport=Futsal", token=T)
    sql(f"UPDATE elo_ratings SET rating=1000 WHERE team_id={MY_ID} AND sport_category_id=1")
    items = b.get("items", [])
    biz("ELO ekstrem 3000: peluang menang & skor tetap dalam 0..100", "0..100", s, s == 200 and all(0 <= i["win_chance"] <= 100 and 0 <= i["ai"]["score"] <= 100 for i in items),
        f"peluang menang {min(i['win_chance'] for i in items) if items else '-'}..{max(i['win_chance'] for i in items) if items else '-'}")

# --- Admin
s, b, _ = req("POST", "/admin/sports", {"name": ""}, token=A)
biz("Admin menambah cabang dengan nama kosong", "422", s, s == 422)
s, b, _ = req("POST", "/admin/sports", {"name": "Futsal"}, token=A)
biz("Admin menambah cabang yang sudah ada", "409/422", s, s in (409, 422))
s, b, _ = req("PUT", "/admin/commission", {"provider_commission": 150, "team_fee": -5}, token=A)
biz("Admin mengisi komisi 150% dan biaya negatif", "422", s, s == 422)
s, b, _ = req("PUT", "/admin/plans/99999", {"name": "X", "price": 1000, "duration_days": 30, "features": []}, token=A)
biz("Admin mengubah paket yang tidak ada", "404", s, s == 404)
s, b, _ = req("PATCH", "/admin/verifications/99999", {"action": "approve"}, token=A)
biz("Admin memverifikasi pengguna yang tidak ada", "404", s, s == 404)

# =====================================================================================
# EA-FZB  Fuzzing field body (setiap field x 18 nilai)
# =====================================================================================
FUZZ = {
    "null": None, "array kosong": [], "array teks": ["x"], "objek": {"a": 1}, "angka 0": 0, "angka negatif": -1,
    "angka raksasa": 10**20, "pecahan": 1.5, "boolean": True, "string kosong": "", "spasi": "   ",
    "string 20 ribu": "A" * 20000, "unicode & emoji": "🏆 ʕ•ᴥ•ʔ مرحبا ñ", "injeksi SQL": "' OR '1'='1' -- ",
    "XSS": "<script>alert(1)</script>", "byte null": "a\u0000b", "tanggal mustahil": "2026-02-30", "path traversal": "../../etc/passwd",
}
mid_any = sql(f"SELECT id FROM matches WHERE {MY_ID} IN (team_a_id,team_b_id) ORDER BY id LIMIT 1") or "1"
pay_any = sql(f"SELECT id FROM payments WHERE team_id={MY_ID} LIMIT 1") or "1"
targets = [
    ("POST", "/auth/register", None, {"role": "team", "name": "Fuzz", "team_name": "Tim Fuzz", "email": "fz@test.id", "password": "abc12345", "phone": "081399990000", "city": "Bandung"}),
    ("POST", "/auth/login", None, {"email": "kapten@garudaunited.id", "password": "salahsalah1"}),
    ("POST", "/auth/verify-email", None, {"token": "a" * 64}),
    ("POST", "/auth/forgot-password", None, {"email": "fz@test.id"}),
    ("POST", "/auth/resend-verification", None, {"email": "fz@test.id"}),
    ("POST", "/auth/reset-password", None, {"email": "fz@test.id", "code": "123456", "password": "abc12345"}),
    ("POST", "/auth/change-password", "T3", {"current_password": "salahsalah1", "new_password": "abc12345"}),
    ("POST", "/privacy/requests", "T3", {"request_type": "export", "password": "salahsalah1"}),
    ("PUT", "/users/me", "T3", {"name": "Reza", "email": "kapten@titans.id", "phone": "0812 0000 0006"}),
    ("PUT", "/teams/me", "T3", {"team_name": "Bandung Titans", "city": "Bandung", "level": "Mahir", "venue": "GOR", "schedule": "Minggu 19.00", "about": "x", "players": 12, "sports": ["Futsal"]}),
    ("POST", "/teams/me/logo", "T3", {"logo": "data:image/png;base64,AAAA"}),
    ("POST", "/opponent-requests", "T3", {"to_team_id": OTHER_ID, "sport": "Futsal", "date": future, "time": "19.00", "duration": 60, "location": "GOR Fuzz", "note": ""}),
    ("PATCH", "/opponent-requests/1", "T3", {"action": "reject"}),
    ("POST", f"/matches/{mid_any}/propose", "T", {"date": future, "time": "19.00", "duration": 60, "location": "GOR Fuzz", "note": ""}),
    ("POST", f"/matches/{mid_any}/result", "T", {"my_score": 1, "opponent_score": 0, "note": ""}),
    ("POST", f"/matches/{mid_any}/result/dispute", "T", {"reason": "Skor salah"}),
    ("POST", "/reports", "T3", {"target_type": "content", "target_id": 1, "title": "Fuzz", "reason": "Spam", "excerpt": "x", "description": "x", "priority": "normal"}),
    ("POST", "/payments/checkout", "T3", {"type": "premium", "plan_id": 1}),
    ("POST", f"/payments/{pay_any}/simulate", "T", {"status": "settlement"}),
    ("POST", "/payments/midtrans/notification", None, {"order_id": "X-1", "status_code": "200", "gross_amount": "1000.00", "signature_key": "x"}),
    ("POST", "/bookings", "T3", {"provider_id": 1, "match_id": 1, "date": future, "time": "19.00", "location": "GOR Fuzz"}),
    ("POST", "/reviews", "T3", {"booking_code": "BK-1", "rating": 5, "comment": "ok"}),
    ("PUT", "/provider/me", "PV", {"name": "Wasit", "city": "Bandung", "rate": 100000, "specialization": ["Futsal"], "license": "L", "experience_years": 2, "bio": "x", "duration": "90", "package": "x", "delivery": "x", "portfolio": "x"}),
    ("POST", "/provider/slots", "PV", {"date": future, "time": "19.00", "duration": 90}),
    ("PATCH", "/provider/bookings/1", "PV", {"action": "accept"}),
    ("PATCH", "/admin/verifications/1", "A", {"action": "reject", "reason": "x"}),
    ("PATCH", "/admin/privacy-requests/1", "A", {"action": "review", "note": "x", "reason": "x"}),
    ("PATCH", "/admin/reports/1", "A", {"action": "dismiss"}),
    ("PATCH", "/admin/disputes/1", "A", {"action": "resolve", "score_a": 1, "score_b": 0, "violation_team_ids": []}),
    ("PUT", "/admin/plans/1", "A", {"name": "Premium", "price": 49000, "duration_days": 30, "features": ["ELO"], "active": True}),
    ("PUT", "/admin/commission", "A", {"provider_commission": 10, "team_fee": 0}),
    ("POST", "/admin/sports", "A", {"name": "Fuzzball"}),
    ("PATCH", "/admin/sports/1", "A", {"active": True}),
]
toks = {"T": T, "T3": T3, "PV": PV, "A": A, None: None}
fz_fail = []
fz_external = []
fz_total = 0
per_ep = {}
for method, path, who, base in targets:
    ep = f"{method} {path}"
    per_ep[ep] = [0, 0]
    for field in base:
        for vname, val in FUZZ.items():
            body = dict(base)
            body[field] = val
            s, b, hd = req(method, path, body, token=toks[who])
            fz_total += 1
            per_ep[ep][0] += 1
            # Checkout yang lolos validasi memanggil Midtrans; lingkungan uji tidak punya kunci Midtrans,
            # sehingga 502 berpesan "Midtrans" adalah galat dependensi eksternal, bukan bug aplikasi.
            external = ep == "POST /payments/checkout" and s == 502 and isinstance(b, dict) and "Midtrans" in b.get("message", "")
            if external:
                fz_external.append(f"{field}={vname}")
            elif not no5xx(s, hd):
                per_ep[ep][1] += 1
                fz_fail.append({"endpoint": ep, "field": field, "value": vname, "status": s, "message": (b.get("message") if isinstance(b, dict) else str(b))[:160]})
    if who == "T3":  # sandi T3 tidak pernah berubah karena current_password selalu salah; tetap login ulang agar token segar
        T3 = login("kapten@titans.id") or T3
        toks["T3"] = T3
    req("PATCH", "/admin/sports/1", {"active": True}, token=A)
n = 0
for ep, (tot, bad) in per_ep.items():
    n += 1
    detail = [f for f in fz_fail if f["endpoint"] == ep]
    note = "; ".join(f"{f['field']}={f['value']}→{f['status']}" for f in detail[:4]) + (" …" if len(detail) > 4 else "")
    if ep == "POST /payments/checkout" and fz_external:
        note = (note + "; " if note else "") + f"{len(fz_external)} kombinasi valid diteruskan ke Midtrans (502, tanpa kunci di lingkungan uji)"
    case(f"EA-FZB-{n:02d}", "Fuzzing body", f"{ep}: {tot} kombinasi field x nilai", "tidak ada 5xx, selalu JSON", f"{tot - bad}/{tot} aman", bad == 0, note)

# =====================================================================================
# EA-FZP  Fuzzing path parameter
# =====================================================================================
IDS = ["0", "-1", "abc", "1.5", "99999999999999999999", "1%20OR%201%3D1", "%27", "1e3", "%00", "..%2F..", "%EF%BC%91"]
LENIENT = {"1.5", "1%20OR%201%3D1", "1e3"}  # dibaca PHP (int) sebagai id 1 — aman, tanpa injeksi
path_routes = [("GET", "/teams/{}", "T"), ("GET", "/teams/{}/logo", None), ("GET", "/matches/{}", "T"), ("POST", "/matches/{}/cancel", "T"),
               ("POST", "/matches/{}/confirm-schedule", "T"), ("PATCH", "/opponent-requests/{}", "T"), ("GET", "/payments/{}", "T"),
               ("GET", "/payments/{}/refresh", "T"), ("POST", "/payments/{}/reopen", "T"), ("GET", "/providers/{}", "T"),
               ("PATCH", "/notifications/{}/read", "T"), ("PATCH", "/provider/bookings/{}", "PV"), ("DELETE", "/provider/slots/{}", "PV"),
               ("PATCH", "/admin/verifications/{}", "A"), ("GET", "/admin/verifications/{}/document", "A"), ("GET", "/admin/verification-files/{}", "A"),
               ("PATCH", "/admin/privacy-requests/{}", "A"), ("GET", "/admin/reports/{}/evidence", "A"), ("PATCH", "/admin/reports/{}", "A"),
               ("PATCH", "/admin/disputes/{}", "A"), ("PUT", "/admin/plans/{}", "A"), ("PATCH", "/admin/sports/{}", "A")]
n = 0
for method, tpl, who in path_routes:
    n += 1
    bad = []
    lenient = []
    for i in IDS:
        body = {"action": "x"} if method in ("PATCH", "PUT", "POST") else None
        s, b, hd = req(method, tpl.format(i), body, token=toks[who])
        if s == 0 or s >= 500:
            bad.append(f"{i}→{s}")
        elif s == 200 and i not in LENIENT and not tpl.endswith("read"):
            bad.append(f"{i}→200")
        elif s != 200 and not is_json(hd) and not tpl.endswith("logo"):
            bad.append(f"{i}→{s} bukan JSON")
        elif s == 200 and i in LENIENT:
            lenient.append(i)
    note = ", ".join(bad) or (f"{len(lenient)} id dibaca sebagai bilangan bulat ({', '.join(sorted(set(lenient)))})" if lenient else "")
    case(f"EA-FZP-{n:02d}", "Fuzzing path", f"{method} {tpl.format(':id')} dengan {len(IDS)} id aneh", "4xx, atau dibaca sebagai id bulat; tidak ada 5xx", f"{len(IDS) - len(bad)}/{len(IDS)} aman", not bad, note)

# fuzzing path PATCH /admin/sports/1.5 dibaca sebagai id 1 dan dapat menonaktifkan Futsal: pulihkan
req("PATCH", "/admin/sports/1", {"active": True}, token=A)
sql("UPDATE sport_categories SET active=1")

# =====================================================================================
# EA-FZQ  Fuzzing query string
# =====================================================================================
QV = {"array": "x[]=a&x[]=b", "array asosiatif": "x[a]=1", "injeksi SQL": "x=%27%20OR%201%3D1--", "5.000 karakter": "x=" + "A" * 5000,
      "unicode": "x=%F0%9F%8F%86", "kosong": "x=", "byte null": "x=%00", "angka negatif": "x=-1"}
query_routes = [("/teams", ["city", "level", "sort", "sport"], "T"), ("/elo/leaderboard", ["city", "sport"], "T"), ("/elo/me", ["sport"], "T"),
                ("/providers", ["city", "date", "sport", "type"], "T"), ("/reviews", ["provider_id"], "T"), ("/provider/bookings", ["status"], "PV"),
                ("/provider/earnings", ["period"], "PV"), ("/admin/transactions", ["status", "type"], "A"), ("/sports", ["all"], None),
                ("/opponent-requests", ["box"], "T"), ("/matches", ["scope"], "T"), ("/teams/me/stats", ["sport"], "T")]
n = 0
for path, keys, who in query_routes:
    n += 1
    bad = []
    tot = 0
    for k in keys:
        for qn, qv in QV.items():
            tot += 1
            s, b, hd = req("GET", f"{path}?{qv.replace('x', k, 1) if not qv.startswith('x[') else qv.replace('x', k)}", token=toks[who])
            if not no5xx(s, hd):
                bad.append(f"{k}:{qn}→{s}")
    case(f"EA-FZQ-{n:02d}", "Fuzzing query", f"GET {path}: {tot} kombinasi parameter x nilai", "tidak ada 5xx", f"{tot - len(bad)}/{tot} aman", not bad, ", ".join(bad[:5]) + (" …" if len(bad) > 5 else ""))

# =====================================================================================
# EA-CON  Race condition
# =====================================================================================
def parallel(fn, k):
    out = [None] * k
    barrier = threading.Barrier(k)
    def run(i):
        barrier.wait()
        out[i] = fn(i)
    ths = [threading.Thread(target=run, args=(i,)) for i in range(k)]
    [t.start() for t in ths]
    [t.join() for t in ths]
    return out

n = 0
if MYSQL:
    # kuota 20 undangan/hari sudah dipakai uji batas di atas; bersihkan agar uji race tidak terkena 429
    sql(f"DELETE FROM opponent_requests WHERE from_team_id={MY_ID} AND created_at >= DATE_SUB(NOW(), INTERVAL 1 DAY) AND status<>'accepted'")
    s, b, _ = req("POST", "/opponent-requests", dict(inv, to_team_id=OTHER_ID, date=future), token=T)
    rid = b.get("request", {}).get("id") if isinstance(b, dict) else None
    if rid:
        codes = parallel(lambda i: req("PATCH", f"/opponent-requests/{rid}", {"action": "accept"}, token=T2)[0], 8)
        made = sql(f"SELECT COUNT(*) FROM matches WHERE request_id={rid}")
        n += 1
        case(f"EA-CON-{n:02d}", "Race condition", "8 permintaan 'terima undangan' bersamaan", "tepat 1 x 200, 1 pertandingan dibuat", f"{codes.count(200)} sukses, {made} pertandingan", codes.count(200) == 1 and made == "1", str(sorted(codes)))
    sql(f"DELETE FROM opponent_requests WHERE from_team_id={MY_ID} AND created_at >= DATE_SUB(NOW(), INTERVAL 1 DAY) AND status<>'accepted'")
    codes = parallel(lambda i: req("POST", "/opponent-requests", dict(inv, to_team_id=OTHER_ID, date=future), token=T)[0], 6)
    pend = sql(f"SELECT COUNT(*) FROM opponent_requests WHERE from_team_id={MY_ID} AND to_team_id={OTHER_ID} AND status='pending'")
    n += 1
    case(f"EA-CON-{n:02d}", "Race condition", "6 undangan identik dikirim bersamaan", "hanya 1 undangan menunggu", f"{pend} menunggu", pend == "1", str(sorted(codes)))
    sql(f"UPDATE opponent_requests SET status='cancelled' WHERE status='pending' AND {MY_ID} IN (from_team_id,to_team_id)")
em = f"race{RUN}@test.id"
codes = parallel(lambda i: register(email=em, phone=f"0814{RUN:04d}{i:04d}")[0], 6)
cnt = sql(f"SELECT COUNT(*) FROM users WHERE email='{em}'")
n += 1
case(f"EA-CON-{n:02d}", "Race condition", "6 pendaftaran bersamaan dengan email sama", "1 akun, sisanya 409 (bukan 500)", f"{cnt or '?'} akun, kode {sorted(codes)}", (cnt in ("1", "") ) and codes.count(200) == 1 and 500 not in codes)
ph = f"0815{RUN:04d}7777"
codes = parallel(lambda i: register(phone=ph)[0], 6)
cnt = sql(f"SELECT COUNT(*) FROM users WHERE phone_normalized='62{ph[1:]}'")
n += 1
case(f"EA-CON-{n:02d}", "Race condition", "6 pendaftaran bersamaan dengan nomor HP sama", "1 akun", f"{cnt or '?'} akun, kode {sorted(codes)}", cnt in ("1", "") and codes.count(200) == 1)
codes = parallel(lambda i: req("PATCH", "/notifications/1/read", token=T)[0], 10)
n += 1
case(f"EA-CON-{n:02d}", "Race condition", "10 permintaan baca notifikasi bersamaan", "tanpa 5xx", sorted(set(codes)), all(0 < c < 500 for c in codes))

# =====================================================================================
# EA-PRF  Latensi endpoint baca (20 permintaan berurutan)
# =====================================================================================
n = 0
for path, who in [("/health", None), ("/auth/me", "T"), ("/teams?sport=Futsal", "T"), ("/teams/me/recommendations", "T"), ("/teams/me/stats", "T"),
                  ("/matches?scope=active", "T"), ("/notifications", "T"), ("/elo/leaderboard?sport=Futsal", "T"), ("/admin/summary", "A"), ("/admin/ml-model", "A")]:
    lat = []
    for _ in range(20):
        lat.append(raw_req("GET", path, None, toks[who])[3] * 1000)
    lat.sort()
    p95 = lat[int(len(lat) * 0.95) - 1]
    n += 1
    case(f"EA-PRF-{n:02d}", "Latensi", f"GET {path} (20x)", "p95 < 2.000 ms", f"median {statistics.median(lat):.0f} ms, p95 {p95:.0f} ms", p95 < 2000)

passed = sum(r["pass"] for r in results)
print(f"\n{passed}/{len(results)} lulus · fuzzing body {fz_total} permintaan, {len(fz_fail)} gagal")
if OUT:
    with open(OUT, "w", encoding="utf-8") as f:
        json.dump({"results": results, "fuzz_requests": fz_total, "fuzz_failures": fz_fail}, f, ensure_ascii=False, indent=2)
sys.exit(0 if passed == len(results) else 1)
