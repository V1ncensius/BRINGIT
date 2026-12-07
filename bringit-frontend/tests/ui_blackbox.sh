#!/usr/bin/env bash
# Pengujian black box antarmuka (UI) dengan agent-browser.
#   bash tests/ui_blackbox.sh [http://localhost:5173] [hasil.jsonl]
# Prasyarat: frontend (vite) dan backend berbasis database UJI sudah berjalan; akun demo bersandi bringit123.
URL=${1:-http://localhost:5173}
OUT=${2:-/dev/null}
S=${AB_SESSION:-bringit-ui-test}
AB="agent-browser --session $S"
: > "$OUT"
pass=0; total=0

result() { # id, skenario, harapan, ok(0/1), catatan
  total=$((total+1)); [ "$4" = 1 ] && pass=$((pass+1))
  printf '%s %-6s %s -> %s\n' "$([ "$4" = 1 ] && echo PASS || echo FAIL)" "$1" "$2" "$5"
  python -c "import json,sys;print(json.dumps({'id':sys.argv[1],'scenario':sys.argv[2],'expected':sys.argv[3],'pass':sys.argv[4]=='1','actual':sys.argv[5]},ensure_ascii=False))" "$1" "$2" "$3" "$4" "$5" >> "$OUT"
}
text() { $AB snapshot 2>/dev/null; }
reset() { $AB eval "localStorage.clear(); sessionStorage.clear(); 1" >/dev/null 2>&1; }
login() { reset; $AB open "$URL/masuk" >/dev/null 2>&1; $AB fill 'input[type=email]' "$1" >/dev/null; $AB fill 'input[type=password]' "$2" >/dev/null; $AB press Enter >/dev/null; sleep 2; }

$AB open "$URL/masuk" >/dev/null 2>&1; reset
# UI-01 rute terlindungi tanpa login
$AB open "$URL/tim/cari-lawan" >/dev/null 2>&1; sleep 1; u=$($AB get url)
result UI-01 "Membuka /tim/cari-lawan tanpa login" "dialihkan ke /masuk" "$([[ $u == */masuk* ]] && echo 1 || echo 0)" "$u"
# UI-02 login gagal
login kapten@garudaunited.id salahsandi1
t=$(text); result UI-02 "Login dengan sandi salah" "pesan 'Email atau kata sandi salah'" "$(grep -q 'Email atau kata sandi salah' <<<"$t" && echo 1 || echo 0)" "$($AB get url)"
# UI-03 validasi formulir daftar (tim wajib nomor HP)
reset; $AB open "$URL/daftar" >/dev/null 2>&1; sleep 1
t=$(text); result UI-03 "Halaman daftar menampilkan kolom nomor HP/WhatsApp untuk tim" "kolom HP tampil" "$(grep -qiE 'WhatsApp|Nomor HP' <<<"$t" && echo 1 || echo 0)" "-"
# UI-04 login berhasil -> dashboard tim
login kapten@garudaunited.id bringit123; u=$($AB get url)
result UI-04 "Login kapten tim dengan sandi benar" "masuk ke /tim" "$([[ $u == */tim* ]] && echo 1 || echo 0)" "$u"
# UI-05 Cari lawan + AI
$AB open "$URL/tim/cari-lawan" >/dev/null 2>&1; $AB wait --text "Cocok" >/dev/null 2>&1; t=$(text)
n=$(grep -c 'Cocok [0-9]*%' <<<"$t")
result UI-05 "Cari lawan menampilkan urutan Rekomendasi AI dan badge skor" "'Rekomendasi AI' terpilih + badge 'Cocok xx%'" "$(grep -q 'Rekomendasi AI' <<<"$t" && [ "$n" -gt 0 ] && echo 1 || echo 0)" "$n badge"
result UI-06 "Panel detail lawan menampilkan Analisis AI" "teks 'Analisis AI' + alasan" "$(grep -q 'Analisis AI' <<<"$t" && echo 1 || echo 0)" "-"
# UI-07 kirim undangan dengan lokasi kosong -> validasi klien
$AB fill 'input[placeholder*="GOR"]' "" >/dev/null 2>&1; $AB find role button click --name "Kirim undangan" >/dev/null 2>&1 || $AB click 'text=Kirim undangan' >/dev/null 2>&1; sleep 1; t=$(text)
result UI-07 "Kirim undangan tanpa lokasi" "pesan 'Lengkapi nama lapangan / lokasi.'" "$(grep -q 'Lengkapi nama lapangan' <<<"$t" && echo 1 || echo 0)" "-"
# UI-08 kontak WhatsApp di pertandingan aktif
$AB open "$URL/tim/pertandingan" >/dev/null 2>&1; sleep 2; t=$(text)
result UI-08 "Pertandingan aktif menampilkan tombol WhatsApp lawan" "link 'Hubungi via WhatsApp'" "$(grep -q 'Hubungi via WhatsApp' <<<"$t" && echo 1 || echo 0)" "-"
# UI-09 tim tidak bisa membuka halaman admin
$AB open "$URL/admin" >/dev/null 2>&1; sleep 1; u=$($AB get url); t=$(text)
result UI-09 "Akun tim membuka /admin" "ditolak (dialihkan / tidak ditemukan)" "$(! grep -q 'Ringkasan admin' <<<"$t" && echo 1 || echo 0)" "$u"
# UI-10 admin melihat model AI
login admin@bringit.test bringit123
$AB open "$URL/admin/model-ai" >/dev/null 2>&1; $AB wait --text "Bobot fitur" >/dev/null 2>&1; t=$(text)
result UI-10 "Admin membuka halaman Model AI matchmaking" "ROC-AUC, bobot fitur, perbandingan algoritma" "$(grep -q 'ROC-AUC' <<<"$t" && grep -q 'Perbandingan algoritma' <<<"$t" && echo 1 || echo 0)" "-"
# UI-11 logout
reset; $AB open "$URL/admin" >/dev/null 2>&1; sleep 1; u=$($AB get url)
result UI-11 "Membuka /admin setelah sesi dihapus" "dialihkan ke /masuk" "$([[ $u == */masuk* ]] && echo 1 || echo 0)" "$u"

$AB close >/dev/null 2>&1
echo; echo "$pass/$total lulus"
[ "$pass" = "$total" ]
