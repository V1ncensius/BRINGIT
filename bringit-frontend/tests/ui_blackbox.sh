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

# ---------------- Edge UI (fitur keamanan & AI terbaru) ----------------
# UI-12 formulir masuk kosong -> validasi klien
reset; $AB open "$URL/masuk" >/dev/null 2>&1; sleep 1; $AB find role button click --name "Masuk" >/dev/null 2>&1; sleep 1; t=$(text)
result UI-12 "Kirim formulir masuk kosong" "pesan 'Masukkan email yang valid' & 'Kata sandi wajib diisi'" "$(grep -q 'Masukkan email yang valid' <<<"$t" && grep -q 'Kata sandi wajib diisi' <<<"$t" && echo 1 || echo 0)" "-"
# UI-13 lupa sandi: modal kirim kode -> halaman kode dengan email terisi
$AB find text "Lupa kata sandi?" click >/dev/null 2>&1 || $AB click 'text=Lupa kata sandi?' >/dev/null 2>&1; sleep 1
$AB fill 'div[role=dialog] input[type=email]' 'kapten@garudaunited.id' >/dev/null 2>&1; $AB find role button click --name "Kirim kode" >/dev/null 2>&1; sleep 2; u=$($AB get url)
result UI-13 "Lupa kata sandi -> Kirim kode" "pindah ke /reset-password?email=..." "$([[ $u == *reset-password?email=kapten* ]] && echo 1 || echo 0)" "$u"
# UI-14 kolom kode hanya menerima angka, maksimal 6
$AB fill 'input[autocomplete=one-time-code]' '12ab34567' >/dev/null 2>&1; v=$($AB eval "document.querySelector('input[autocomplete=one-time-code]').value" 2>/dev/null | tr -d '"')
result UI-14 "Ketik '12ab34567' di kolom kode" "tersaring menjadi '123456'" "$([ "$v" = "123456" ] && echo 1 || echo 0)" "$v"
# UI-15 kode salah -> pesan sisa percobaan / tidak valid
$AB fill 'input[autocomplete=new-password] >> nth=0' 'baru12345' >/dev/null 2>&1; $AB eval "document.querySelectorAll('input[type=password]').forEach(e=>{const s=Object.getOwnPropertyDescriptor(HTMLInputElement.prototype,'value').set;s.call(e,'baru12345');e.dispatchEvent(new Event('input',{bubbles:true}))});1" >/dev/null 2>&1
$AB find role button click --name "Simpan kata sandi" >/dev/null 2>&1; sleep 2; t=$(text)
result UI-15 "Simpan dengan kode salah" "pesan 'Kode salah. Sisa ...' atau 'tidak valid'" "$(grep -qE 'Kode salah|tidak valid' <<<"$t" && echo 1 || echo 0)" "-"
# UI-16 daftar dengan nomor HP milik akun lain
reset; $AB open "$URL/daftar" >/dev/null 2>&1; sleep 1
$AB eval "(()=>{const set=(el,v)=>{const s=Object.getOwnPropertyDescriptor(HTMLInputElement.prototype,'value').set;s.call(el,v);el.dispatchEvent(new Event('input',{bubbles:true}))};
 const by=(l)=>[...document.querySelectorAll('label')].find(x=>x.textContent.trim().startsWith(l));const inp=(l)=>document.getElementById(by(l)?.htmlFor);
 set(inp('Nama lengkap'),'Uji UI');set(inp('Nama tim'),'Tim UI '+Date.now());set(inp('Email'),'ui'+Date.now()+'@test.id');set(inp('Nomor HP'),'+62 812 0000 0002');
 set(inp('Kata sandi'),'abc12345');set(inp('Konfirmasi kata sandi'),'abc12345');const c=document.querySelector('input[type=checkbox]');if(c&&!c.checked)c.click();return 1})()" >/dev/null 2>&1
$AB eval "document.querySelector('form button[type=submit]').click();1" >/dev/null 2>&1; sleep 2; t=$(text)
result UI-16 "Daftar memakai nomor HP tim lain (format +62)" "pesan 'Nomor HP sudah terdaftar'" "$(grep -q 'Nomor HP sudah terdaftar' <<<"$t" && echo 1 || echo 0)" "-"
# UI-17 Beranda menampilkan rekomendasi lawan
login kapten@garudaunited.id bringit123; $AB wait --text "Rekomendasi lawan minggu ini" >/dev/null 2>&1; t=$(text)
result UI-17 "Beranda tim menampilkan kartu rekomendasi AI" "'Rekomendasi lawan minggu ini' + 'Peluang menang'" "$(grep -q 'Rekomendasi lawan minggu ini' <<<"$t" && grep -q 'Peluang menang' <<<"$t" && echo 1 || echo 0)" "-"
# UI-18 'Lihat & undang' membuka tim yang sama di Cari lawan
name=$($AB eval "document.querySelector('#rekomendasi-title')?.closest('section')?.querySelector('li p.truncate')?.textContent||''" 2>/dev/null | tr -d '"')
$AB find text "Lihat & undang" click >/dev/null 2>&1 || $AB click 'text=Lihat & undang' >/dev/null 2>&1; $AB wait --text "Analisis AI" >/dev/null 2>&1; sleep 1
picked=$($AB eval "document.querySelector('h2.card-title')?.textContent||''" 2>/dev/null | tr -d '"'); t=$(text)
result UI-18 "Klik 'Lihat & undang' pada rekomendasi pertama" "panel detail menampilkan tim yang sama + 'Peluang menang timmu'" "$([ -n "$name" ] && [ "$name" = "$picked" ] && grep -q 'Peluang menang timmu' <<<"$t" && echo 1 || echo 0)" "$name / $picked"
# UI-19 teks berbahaya di profil lawan tidak dieksekusi (XSS)
$AB eval "window.__xss===undefined" >/dev/null 2>&1
v=$($AB eval "String(window.__xss)" 2>/dev/null | tr -d '"'); t=$(text)
result UI-19 "Profil lawan berisi <img onerror> ditampilkan sebagai teks" "script tidak berjalan (window.__xss undefined)" "$([ "$v" = "undefined" ] && echo 1 || echo 0)" "__xss=$v"
# UI-20 rute tidak dikenal
$AB open "$URL/halaman-yang-tidak-ada" >/dev/null 2>&1; sleep 1; t=$(text)
result UI-20 "Membuka rute tidak dikenal" "halaman tidak ditemukan (tanpa layar kosong)" "$(grep -qiE 'tidak ditemukan|404' <<<"$t" && echo 1 || echo 0)" "-"
# UI-21 tampilan mobile 375px tanpa scroll horizontal
$AB set viewport 375 812 >/dev/null 2>&1; $AB open "$URL/tim" >/dev/null 2>&1; $AB wait --text "Rekomendasi lawan" >/dev/null 2>&1; sleep 1
w=$($AB eval "document.documentElement.scrollWidth+'/'+window.innerWidth" 2>/dev/null | tr -d '"')
result UI-21 "Beranda di layar 375px" "lebar konten <= lebar layar" "$(awk -F/ '{exit !($1<=$2)}' <<<"$w" && echo 1 || echo 0)" "$w"
$AB open "$URL/tim/cari-lawan" >/dev/null 2>&1; $AB wait --text "Cocok" >/dev/null 2>&1; sleep 1
w=$($AB eval "document.documentElement.scrollWidth+'/'+window.innerWidth" 2>/dev/null | tr -d '"')
result UI-22 "Cari lawan di layar 375px" "lebar konten <= lebar layar" "$(awk -F/ '{exit !($1<=$2)}' <<<"$w" && echo 1 || echo 0)" "$w"
$AB set viewport 1280 800 >/dev/null 2>&1

$AB close >/dev/null 2>&1
echo; echo "$pass/$total lulus"
[ "$pass" = "$total" ]
