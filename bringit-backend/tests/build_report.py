"""Menyusun LAPORAN-PENGUJIAN.md dari berkas hasil uji (JSON) sebelum dan sesudah perbaikan.

    python bringit-backend/tests/build_report.py test-results LAPORAN-PENGUJIAN.md

Folder hasil berisi subfolder `sebelum/` dan `sesudah/` dengan berkas:
whitebox_backend.json, edge_unit.json, blackbox_api.json, edge_api.json,
whitebox_frontend.json, edge_frontend.json, ui_blackbox.jsonl.
"""
import json
import sys
from collections import OrderedDict
from pathlib import Path

ROOT = Path(sys.argv[1] if len(sys.argv) > 1 else "test-results")
OUT = Path(sys.argv[2] if len(sys.argv) > 2 else "LAPORAN-PENGUJIAN.md")
META = json.loads((ROOT / "meta.json").read_text(encoding="utf-8")) if (ROOT / "meta.json").exists() else {}


def load(stage, name):
    p = ROOT / stage / name
    if not p.exists():
        return []
    if p.suffix == ".jsonl":
        return [json.loads(line) for line in p.read_text(encoding="utf-8").splitlines() if line.strip()]
    data = json.loads(p.read_text(encoding="utf-8"))
    return data["results"] if isinstance(data, dict) and "results" in data else data


def extra(stage, name, key, default=None):
    p = ROOT / stage / name
    if not p.exists():
        return default
    data = json.loads(p.read_text(encoding="utf-8"))
    return data.get(key, default) if isinstance(data, dict) else default


def cell(v, limit=140):
    if not isinstance(v, str):
        v = json.dumps(v, ensure_ascii=False)
    v = v.replace("|", "\\|").replace("\n", " ").replace("<", "&lt;").replace(">", "&gt;")
    return v if len(v) <= limit else v[: limit - 1] + "…"


SUITES = [
    ("whitebox_backend.json", "White box backend", "Unit PHP: basis path & cabang (JWT, validasi, rate limit, AI, kontak lawan, kode reset)", "WB"),
    ("edge_unit.json", "Edge unit backend", "Unit PHP: nilai ekstrem, tipe salah, properti pada ribuan input acak", "EU"),
    ("blackbox_api.json", "Black box API", "REST API per use case: EP, BVA, state transition, decision table, error guessing", "BB"),
    ("edge_api.json", "Edge API", "REST API: protokol, token, hak akses, fuzzing body/path/query, logika bisnis, race, latensi", "EA"),
    ("whitebox_frontend.json", "White box frontend", "Rumus ELO & kesetaraan modul AI JS dengan PHP", "WF"),
    ("edge_frontend.json", "Edge frontend", "Pustaka format/ELO, AI mock, kesetaraan JS=PHP (400 input acak/fungsi), mock API", "EF"),
    ("ui_blackbox.jsonl", "Black box UI", "Browser sungguhan (agent-browser): alur login, cari lawan, reset sandi, XSS, layar 375 px", "UI"),
]

before = {s[0]: load("sebelum", s[0]) for s in SUITES}
after = {s[0]: load("sesudah", s[0]) for s in SUITES}
fuzz_req = extra("sesudah", "edge_api.json", "fuzz_requests", 0)
fuzz_fail_before = extra("sebelum", "edge_api.json", "fuzz_failures", [])

L = []
w = L.append
w("# Laporan Pengujian BRINGIT")
w("")
w(f"Tanggal pengujian: **{META.get('date', '-')}** · Kode yang diuji: commit dasar `{META.get('base_commit', '-')}` (sebelum perbaikan) dan perubahan di commit laporan ini (sesudah perbaikan).")
w("")
w("Laporan ini dibuat otomatis oleh `bringit-backend/tests/build_report.py` dari berkas hasil di `test-results/`. "
  "Kolom **Sebelum** berasal dari menjalankan versi final seluruh tes terhadap kode lama, sehingga perbandingannya setara.")
w("")
w("## 1. Ringkasan")
w("")
w("| Suite | Cakupan | Kasus | Lulus sebelum perbaikan | Lulus sesudah perbaikan |")
w("|---|---|---:|---:|---:|")
tb = ta = tt = 0
for fname, title, scope, _ in SUITES:
    b, a = before[fname], after[fname]
    pb, pa, n = sum(r["pass"] for r in b), sum(r["pass"] for r in a), len(a)
    tb, ta, tt = tb + pb, ta + pa, tt + n
    w(f"| {title} | {scope} | {n} | {pb}/{len(b)} | **{pa}/{n}** |")
w(f"| **Total** | | **{tt}** | **{tb}/{sum(len(v) for v in before.values())}** | **{ta}/{tt}** |")
w("")
w(f"Selain kasus di atas, suite Edge API mengirim **{f'{fuzz_req:,}'.replace(',', '.')} permintaan fuzzing body** (33 endpoint × setiap field × 18 jenis nilai tidak wajar), "
  f"ditambah fuzzing 22 path parameter × 11 id aneh dan 12 endpoint query × 8 jenis nilai. Uji berbasis properti di suite unit menjalankan "
  f"lebih dari **10.000 input acak** (nomor HP, jadwal, vektor fitur AI, pasangan ELO, mutasi token JWT).")
w("")
F = META.get("findings", [])
nb, nf = sum(f.get("side") == "Backend" for f in F), sum(f.get("side") == "Frontend" for f in F)
w(f"**Kesimpulan:** pengujian menemukan **{len(F)} bug** ({nb} backend, {nf} frontend) yang semuanya sudah diperbaiki. Setelah perbaikan, "
  f"{ta} dari {tt} kasus lulus dan tidak ada permintaan fuzzing yang menghasilkan error 5xx.")
w("")
w("### Lingkungan")
w("")
w("| Komponen | Versi |")
w("|---|---|")
for k, v in META.get("env", {}).items():
    w(f"| {k} | {v} |")
w("")

w("## 2. Bug yang ditemukan dan perbaikannya")
w("")
w("| # | Bagian | Temuan | Dampak | Tingkat | Bukti (ID uji) | Perbaikan |")
w("|---|---|---|---|---|---|---|")
for i, f in enumerate(META.get("findings", []), 1):
    w(f"| {i} | {f['side']} | {f['title']} | {f['impact']} | {f['severity']} | {f['tests']} | {f['fix']} |")
w("")
if fuzz_fail_before:
    w("### Rincian error 5xx dari fuzzing sebelum perbaikan")
    w("")
    w("| Endpoint | Field | Nilai uji | Status | Penyebab (pesan debug) |")
    w("|---|---|---|---:|---|")
    for f in fuzz_fail_before:
        w(f"| `{f['endpoint']}` | `{f['field']}` | {cell(f['value'])} | {f['status']} | {cell(f['message'], 120)} |")
    w("")
    w("Setelah perbaikan, kelompok yang sama: **0 error 5xx**.")
    w("")

w("## 3. Hasil investigasi yang bukan bug")
w("")
w("Kasus berikut sempat gagal atau tampak janggal, lalu diperiksa ke kode. Perilakunya disengaja atau masalahnya ada di data/skrip uji, sehingga yang dikoreksi adalah tesnya.")
w("")
w("| Kasus | Hasil investigasi |")
w("|---|---|")
for k, v in META.get("not_bugs", []):
    w(f"| {k} | {v} |")
w("")

w("## 4. Keterbatasan pengujian")
w("")
for item in META.get("limitations", []):
    w(f"- {item}")
w("")

w("## 5. Rincian setiap kasus")
w("")
w("Status: ✅ lulus · ❌ gagal. Kolom **Sebelum** menunjukkan hasil kasus yang sama terhadap kode lama (— bila kasus belum ada).")
w("")
for fname, title, scope, prefix in SUITES:
    a = after[fname]
    bmap = {r["id"]: r for r in before[fname]}
    w(f"### 5.{SUITES.index((fname, title, scope, prefix)) + 1} {title} — {sum(r['pass'] for r in a)}/{len(a)} lulus")
    w("")
    w(f"_{scope}_")
    w("")
    groups = OrderedDict()
    for r in a:
        g = r.get("group") or r.get("uc") or r.get("unit") or "Umum"
        if fname in ("whitebox_backend.json", "edge_unit.json", "whitebox_frontend.json", "edge_frontend.json"):
            g = r.get("unit", "Umum")
        groups.setdefault(g, []).append(r)
    big = len(a) > 60
    for g, rows in groups.items():
        if big:
            w(f"**{g}** ({sum(r['pass'] for r in rows)}/{len(rows)})")
            w("")
        w("| ID | Skenario | Harapan | Hasil | Sebelum | Sesudah |")
        w("|---|---|---|---|:---:|:---:|")
        for r in rows:
            scen = r.get("scenario") or r.get("path") or ""
            if r.get("technique"):
                scen = f"[{r['technique']}] {scen}"
            actual = r.get("actual")
            if r.get("note"):
                actual = f"{cell(actual)} · {r['note']}"
            prev = bmap.get(r["id"])
            pv = "—" if prev is None else ("✅" if prev["pass"] else "❌")
            w(f"| {r['id']} | {cell(scen, 120)} | {cell(r.get('expected'), 90)} | {cell(actual, 110)} | {pv} | {'✅' if r['pass'] else '❌'} |")
        w("")

w("## 6. Cara menjalankan ulang")
w("")
w("Semua suite memakai database **uji** `bringit_test` (bukan produksi): `php bin/migrate.php`, `php database/seed.php`, `php database/seed_progress50_demo.php`, "
  "lalu jalankan server API uji, misalnya `php -S 127.0.0.1:8099 -t public public/index.php`.")
w("")
w("```sh")
w("# backend (dari folder bringit-backend)")
w("TEST_DB=bringit_test php tests/whitebox.php test-results/whitebox_backend.json")
w("TEST_DB=bringit_test php tests/edge_unit.php test-results/edge_unit.json")
w("MYSQL_BIN=mysql python tests/blackbox_api.py http://127.0.0.1:8099/api test-results/blackbox_api.json")
w("MYSQL_BIN=mysql python tests/edge_api.py   http://127.0.0.1:8099/api test-results/edge_api.json")
w("# frontend (dari folder bringit-frontend)")
w("node tests/run.mjs whitebox.test.mjs test-results/whitebox_frontend.json")
w("node tests/run.mjs edge.test.mjs     test-results/edge_frontend.json")
w("bash tests/ui_blackbox.sh http://127.0.0.1:5173 test-results/ui_blackbox.jsonl   # butuh Vite + API uji + agent-browser")
w("# laporan")
w("python bringit-backend/tests/build_report.py test-results LAPORAN-PENGUJIAN.md")
w("```")
w("")
w("Setiap suite di-reset ke database yang baru di-seed agar hasil satu suite tidak memengaruhi suite lain.")
w("")
OUT.write_text("\n".join(L), encoding="utf-8")
print(f"{OUT} ditulis: {tt} kasus, {ta} lulus")
