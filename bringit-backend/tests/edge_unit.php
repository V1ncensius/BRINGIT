<?php
// Edge test unit backend: nilai ekstrem, tipe data salah, dan pengujian berbasis properti (ribuan input acak).
//   TEST_DB=bringit_test php tests/edge_unit.php [hasil.json]
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/bootstrap.php';
test_pdo();
mt_srand(20261211);

$results = [];
function check($id, $unit, $scenario, $expected, $actual, $note = '')
{
    global $results;
    $pass = $expected === $actual;
    $results[] = ['id' => $id, 'unit' => $unit, 'scenario' => $scenario, 'expected' => $expected, 'actual' => $actual, 'pass' => $pass, 'note' => $note];
    fwrite(STDOUT, sprintf("%s %-8s %-30s %s\n", $pass ? 'PASS' : 'FAIL', $id, $unit, $scenario));
}
/** Menjalankan $fn; mengembalikan 'ok' atau nama kelas exception/error. */
function safely(callable $fn)
{
    try { $fn(); return 'ok'; } catch (Throwable $e) { return get_class($e) . ': ' . $e->getMessage(); }
}
function rand_str($len, $alphabet)
{
    $s = '';
    for ($i = 0; $i < $len; $i++) $s .= $alphabet[mt_rand(0, count($alphabet) - 1)];
    return $s;
}

/* ================= AuthController::validPhone / normalizePhone ================= */
$n = 0;
$id = function () use (&$n) { return sprintf('EU-PH-%02d', ++$n); };
foreach ([
    ['081234567', true, '9 digit (batas bawah)'], ['08123456', false, '8 digit'], ['+628123456789012', true, '+ dan 15 digit'],
    ['0812345678901234', false, '16 digit lokal (17 digit setelah 62, > E.164)'], ['08123456789012', true, '14 digit lokal = 15 digit setelah 62 (batas E.164)'], ['081234567890123', false, '15 digit lokal = 16 digit setelah 62'], ['08123456789012345', false, '17 digit'], ['', false, 'string kosong'],
    ['         ', false, 'spasi saja'], ['----------', false, 'strip saja'], ['+', false, 'hanya +'], ['++6281234567', false, '++ ganda'],
    ["0812\n34567890", false, 'baris baru di tengah'], ['٠٨١٢٣٤٥٦٧٨٩', false, 'angka Arab-Indic'], ['０８１２３４５６７８９', false, 'angka lebar penuh'],
    [' 081234567890 ', true, 'spasi di tepi (dipangkas)'], ['0812 3456 7890', true, 'spasi pemisah'], ['62-812-3456-7890', true, 'strip pemisah'],
] as [$in, $exp, $label]) {
    check($id(), 'validPhone', "$label: " . json_encode($in, JSON_UNESCAPED_UNICODE), $exp, (bool) AuthController::validPhone($in));
}
foreach ([[null, 'null'], [12345678901, 'integer'], [['0812'], 'array'], [1.5, 'float']] as [$in, $label]) {
    check($id(), 'validPhone', "tipe $label tidak menimbulkan error", 'ok', safely(fn() => AuthController::validPhone($in)));
}
foreach ([
    ['0812-3456-7890', '6281234567890'], ['+62 812 3456 7890', '6281234567890'], ['6281234567890', '6281234567890'], ['812 3456 7890', '6281234567890'],
    ['(0812) 3456.7890', '6281234567890'], ['00628123456789', '628123456789'], ['abc', null], ['', null], ['0', '62'], ['+1 202 555 0100', '12025550100'],
] as [$in, $exp]) {
    check($id(), 'normalizePhone', json_encode($in) . ' -> ' . json_encode($exp), $exp, AuthController::normalizePhone($in));
}
// Properti: semua variasi penulisan nomor yang sama menghasilkan bentuk kanonik yang sama
$okVariants = 0; $trials = 500;
for ($i = 0; $i < $trials; $i++) {
    $core = '8' . rand_str(mt_rand(8, 11), str_split('0123456789'));
    $variants = ['0' . $core, '+62' . $core, '62' . $core, $core, '+62 ' . chunk_split($core, 3, ' '), '0' . implode('-', str_split($core, 4))];
    $canon = array_unique(array_map([AuthController::class, 'normalizePhone'], $variants));
    if (count($canon) === 1 && reset($canon) === '62' . $core) $okVariants++;
}
check($id(), 'normalizePhone', "properti: $trials nomor acak x 6 variasi penulisan -> 1 bentuk kanonik", $trials, $okVariants);
check($id(), 'normalizePhone', 'array tidak menimbulkan fatal error', true, str_starts_with(safely(fn() => AuthController::normalizePhone(['x'])), 'ok') || str_contains(safely(fn() => AuthController::normalizePhone(['x'])), 'Array'));

/* ================= AuthController::validPassword ================= */
$n = 0;
$id = function () use (&$n) { return sprintf('EU-PW-%02d', ++$n); };
foreach ([
    ['abcdef12', true, '8 karakter huruf+angka'], ['abcde12', false, '7 karakter'], [str_repeat('a', 999) . '1', false, '1.000 karakter (> 72)'], [str_repeat('a', 71) . '1', true, 'tepat 72 karakter'], [str_repeat('a', 72) . '1', false, '73 karakter'],
    ['ABCDEFG1', true, 'huruf besar + angka'], ['        1a', true, 'spasi + huruf + angka'], ['пароль123', false, 'huruf Kiril (non-ASCII)'],
    ['12345678', false, 'angka saja'], ['abcdefgh', false, 'huruf saja'], ["abc\x00def1", true, 'mengandung byte null'],
] as [$in, $exp, $label]) {
    check($id(), 'validPassword', $label, $exp, (bool) call_private('AuthController', 'validPassword', $in));
}
foreach ([[null, 'null'], [12345678, 'integer'], [['abc12345'], 'array'], [true, 'boolean']] as [$in, $label]) {
    check($id(), 'validPassword', "tipe $label -> false", false, (bool) call_private('AuthController', 'validPassword', $in));
}
check($id(), 'password_hash', 'sifat bcrypt: byte setelah ke-72 diabaikan (karena itu sandi dibatasi 72)', true,
    password_verify(str_repeat('a', 72) . 'TAMBAHAN', password_hash(str_repeat('a', 72) . 'BEDA', PASSWORD_DEFAULT)), 'sandi > 72 byte dipotong diam-diam');

/* ================= Kode atur ulang kata sandi ================= */
$n = 0;
$id = function () use (&$n) { return sprintf('EU-RC-%02d', ++$n); };
$uid = (int) Database::one('SELECT id FROM users ORDER BY id LIMIT 1')['id'];
$codes = [];
for ($i = 0; $i < 300; $i++) $codes[] = call_private('AuthController', 'issueResetCode', $uid);
check($id(), 'issueResetCode', '300 kode: semuanya 6 angka (termasuk awalan 0)', 300, count(array_filter($codes, fn($c) => preg_match('/^\d{6}$/', $c))));
check($id(), 'issueResetCode', '300 kode: >= 295 unik (acak kriptografis)', true, count(array_unique($codes)) >= 295, count(array_unique($codes)) . ' unik');
$row = Database::one("SELECT * FROM auth_tokens WHERE user_id=? AND purpose='reset_password'", [$uid]);
check($id(), 'issueResetCode', 'hanya kode terakhir yang berlaku (baris tunggal per akun)', 1, (int) Database::one("SELECT COUNT(*) c FROM auth_tokens WHERE user_id=? AND purpose='reset_password'", [$uid])['c']);
check($id(), 'issueResetCode', 'kode terbit ulang mereset hitungan salah ke 0', 0, (int) $row['attempts']);
check($id(), 'resetCodeHash', 'hash deterministik', call_private('AuthController', 'resetCodeHash', 5, '000123'), call_private('AuthController', 'resetCodeHash', 5, '000123'));
check($id(), 'resetCodeHash', "'000123' berbeda dengan '123'", true, call_private('AuthController', 'resetCodeHash', 5, '000123') !== call_private('AuthController', 'resetCodeHash', 5, '123'));
Database::run("DELETE FROM auth_tokens WHERE user_id=? AND purpose='reset_password'", [$uid]);
Database::run("DELETE FROM auth_token_requests WHERE user_id=? AND purpose='reset_password'", [$uid]);

/* ================= MatchRecommender::parseSchedule ================= */
$n = 0;
$id = function () use (&$n) { return sprintf('EU-SC-%02d', ++$n); };
$ps = fn($t) => MatchRecommender::parseSchedule($t);
foreach ([
    ['SENIN-JUMAT MALAM', [0, 1, 2, 3, 4], [3], 'huruf besar semua'],
    ['senin - minggu', [0, 1, 2, 3, 4, 5, 6], [], 'rentang satu minggu penuh'],
    ['Minggu-Senin', [0, 6], [], 'rentang melewati akhir pekan 2 hari'],
    ['Sabtu-Sabtu', [5], [], 'rentang hari yang sama'],
    ['Senin-Rabu & Jumat-Minggu 19.00', [0, 1, 2, 4, 5, 6], [3], 'dua rentang sekaligus'],
    ['setiap hari pagi', [0, 1, 2, 3, 4, 5, 6], [0], 'setiap hari'],
    ['hari kerja malam', [0, 1, 2, 3, 4], [3], 'hari kerja'],
    ['Ahad pagi', [6], [0], 'Ahad = Minggu'],
    ['Seninan', [], [], 'kata mirip hari (bukan kata utuh)'],
    ['Rabuk', [], [], "'rabu' di dalam kata lain"],
    ['persiangan', [], [], "'siang' di dalam kata lain"],
    ['Sabtu 00.00-23.59', [5], [0, 1, 2, 3], 'rentang jam hampir 24 jam'],
    ['Sabtu 23.00-23.30', [5], [3], 'rentang < 1 jam'],
    ['Sabtu 25.00', [5], [], 'jam tidak valid 25.00'],
    ['Sabtu 19.75', [5], [], 'menit tidak valid 19.75'],
    ['Rp 150.000 per jam, Sabtu', [5], [], 'harga Rupiah bukan jam'],
    ['Sabtu 19.00 s.d. 21.00', [5], [3], "'s.d.' pada rentang jam"],
    ['Senin hingga Kamis', [0, 1, 2, 3], [], "kata 'hingga'"],
    ['🏆⚽ Sabtu 19.00 🔥', [5], [3], 'emoji di sekitar teks'],
    ["Sabtu\n19.00", [5], [3], 'baris baru'],
    ['Minggu ini libur, main Sabtu', [5], [], "'minggu ini' = pekan"],
    ['seminggu 2x, Rabu', [2], [], "'seminggu' = pekan"],
    ['Minggu depan Sabtu', [5], [], "'minggu depan' = pekan"],
    ['setiap Minggu pagi', [6], [0], "'setiap Minggu' = hari Minggu"],
] as [$text, $days, $slots, $label]) {
    check($id(), 'parseSchedule', $label . ': ' . json_encode($text, JSON_UNESCAPED_UNICODE), ['days' => $days, 'slots' => $slots], $ps($text));
}
foreach ([[null, 'null'], [123, 'angka'], [['Sabtu'], 'array']] as [$in, $label]) {
    check($id(), 'parseSchedule', "masukan $label tidak fatal", true, str_starts_with(safely(fn() => $ps($in)), 'ok') || str_contains(safely(fn() => $ps($in)), 'Array'));
}
$big = str_repeat('Sabtu 19.00-21.00, Senin s/d Jumat sore. ', 2500);
$t0 = microtime(true); $r = $ps($big); $ms = (microtime(true) - $t0) * 1000;
check($id(), 'parseSchedule', 'teks 100 KB selesai < 500 ms', true, $ms < 500, sprintf('%.1f ms', $ms));
// Properti: hasil selalu terurut, unik, hari 0..6, slot 0..3, untuk 2.000 teks acak
$tokens = ['senin', 'Selasa', 'RABU', 'kamis', "jum'at", 'sabtu', 'minggu', 'ahad', 'pagi', 'siang', 'sore', 'malam', '-', 's/d', 'sampai', '19.00', '07.30-09.00',
    '22.00-01.00', 'weekend', 'setiap hari', 'hari kerja', 'malam minggu', '2 minggu sekali', 'rp 150.000', '1.5 jt', ',', '&', '🏆', 'dan', 'jam', ' '];
$okProp = 0; $trials = 2000;
for ($i = 0; $i < $trials; $i++) {
    $text = '';
    for ($k = 0, $m = mt_rand(1, 10); $k < $m; $k++) $text .= $tokens[mt_rand(0, count($tokens) - 1)] . ' ';
    $r = $ps($text);
    $sortedD = $r['days']; sort($sortedD); $sortedS = $r['slots']; sort($sortedS);
    $valid = $r['days'] === $sortedD && $r['slots'] === $sortedS && count($r['days']) === count(array_unique($r['days'])) && count($r['slots']) === count(array_unique($r['slots']))
        && !array_filter($r['days'], fn($d) => !is_int($d) || $d < 0 || $d > 6) && !array_filter($r['slots'], fn($s) => !is_int($s) || $s < 0 || $s > 3);
    if ($valid) $okProp++;
}
check($id(), 'parseSchedule', "properti: $trials teks acak -> hari 0..6 & slot 0..3, terurut, unik", $trials, $okProp);

/* ================= MatchRecommender::scheduleOverlap ================= */
$n = 0;
$id = function () use (&$n) { return sprintf('EU-OV-%02d', ++$n); };
$texts = [];
for ($i = 0; $i < 400; $i++) { $t = ''; for ($k = 0, $m = mt_rand(0, 6); $k < $m; $k++) $t .= $tokens[mt_rand(0, count($tokens) - 1)] . ' '; $texts[] = $t; }
$sym = $range = $self = 0;
for ($i = 0; $i < 1000; $i++) {
    $a = $texts[mt_rand(0, 399)]; $b = $texts[mt_rand(0, 399)];
    $x = MatchRecommender::scheduleOverlap($a, $b); $y = MatchRecommender::scheduleOverlap($b, $a);
    if ($x === $y) $sym++;
    if ($x >= 0 && $x <= 1) $range++;
}
foreach ($texts as $t) {
    $p = $ps($t);
    $o = MatchRecommender::scheduleOverlap($t, $t);
    $expect = !$p['days'] ? 0.2 : (!$p['slots'] ? 0.7 : 1.0);
    if ($o == $expect) $self++;
}
check($id(), 'scheduleOverlap', 'properti: simetris overlap(a,b) = overlap(b,a) untuk 1.000 pasangan', 1000, $sym);
check($id(), 'scheduleOverlap', 'properti: nilai selalu 0..1 untuk 1.000 pasangan', 1000, $range);
check($id(), 'scheduleOverlap', 'properti: jadwal dengan dirinya sendiri = 1 (atau 0.7 tanpa jam, 0.2 tanpa hari)', 400, $self);
check($id(), 'scheduleOverlap', 'dua jadwal kosong -> 0.2 (netral)', 0.2, MatchRecommender::scheduleOverlap('', ''));

/* ================= MatchRecommender::predict / features ================= */
$n = 0;
$id = function () use (&$n) { return sprintf('EU-AI-%02d', ++$n); };
$base = ['elo_gap' => 1, 'level_diff' => 0, 'same_city' => 1, 'schedule_overlap' => 0.3, 'accept_rate' => 0.5, 'cancel_rate' => 0.1, 'violations' => 0, 'activity' => 0.2, 'played_before' => 0];
$extreme = ['elo_gap' => 1e6, 'level_diff' => 2, 'same_city' => 0, 'schedule_overlap' => 0, 'accept_rate' => 0, 'cancel_rate' => 1, 'violations' => 5, 'activity' => 0, 'played_before' => 0];
$pe = MatchRecommender::predict($extreme);
check($id(), 'predict', 'selisih ELO 100 juta poin -> skor 0, tanpa overflow/NaN', true, $pe['score'] === 0 && is_finite($pe['probability']));
$pn = MatchRecommender::predict(array_merge($base, ['elo_gap' => -1e6]));
check($id(), 'predict', 'fitur negatif ekstrem (elo_gap -1e6) -> probabilitas tetap 0..1', true, $pn['probability'] >= 0 && $pn['probability'] <= 1 && is_finite($pn['probability']));
check($id(), 'predict', 'fitur hilang (array kosong) tidak fatal', true, !str_starts_with(safely(fn() => MatchRecommender::predict([])), 'TypeError'), safely(fn() => MatchRecommender::predict([])));
// Properti: monoton pada tiap fitur sesuai tanda bobot model
$m = MatchRecommender::model();
$mono = 0; $monoTotal = 0;
foreach (MatchRecommender::FEATURES as $i => $f) {
    $w = $m['coef'][$i];
    for ($t = 0; $t < 100; $t++) {
        $v = []; foreach (MatchRecommender::FEATURES as $g) $v[$g] = mt_rand(0, 100) / 50;
        $lo = MatchRecommender::predict($v)['probability'];
        $v[$f] += 0.5;
        $hi = MatchRecommender::predict($v)['probability'];
        $monoTotal++;
        if (($w > 0 && $hi >= $lo) || ($w < 0 && $hi <= $lo) || $w == 0) $mono++;
    }
}
check($id(), 'predict', "properti: monoton sesuai tanda bobot (9 fitur x 100 vektor acak)", $monoTotal, $mono);
$okShape = 0;
for ($t = 0; $t < 1000; $t++) {
    $v = []; foreach (MatchRecommender::FEATURES as $g) $v[$g] = mt_rand(-200, 600) / 100;
    $p = MatchRecommender::predict($v);
    if ($p['score'] >= 0 && $p['score'] <= 100 && count($p['reasons']) <= 3 && count($p['concerns']) <= 2 && abs($p['score'] - $p['probability'] * 100) <= 0.5 + 1e-9
        && !array_intersect($p['reasons'], $p['concerns'])) $okShape++;
}
check($id(), 'predict', 'properti: 1.000 vektor acak -> skor 0..100, alasan <= 3, catatan <= 2, tidak tumpang tindih', 1000, $okShape);
$f = MatchRecommender::features(['level' => 'Legenda', 'city' => ' bandung ', 'schedule' => null], ['level' => null, 'city' => 'BANDUNG', 'schedule' => ''], 1000, 1000, [], false);
check($id(), 'features', "level tak dikenal & kota beda huruf/spasi -> level_diff 0, same_city 1", [0, 1], [$f['level_diff'], $f['same_city']]);
check($id(), 'features', 'statistik kosong memakai nilai netral (accept 0.5, cancel 0)', [0.5, 0.0], [$f['accept_rate'], $f['cancel_rate']]);
$st = MatchRecommender::teamStats([]);
check($id(), 'teamStats', 'daftar tim kosong -> []', [], $st);
$st = MatchRecommender::teamStats([99999999]);
check($id(), 'teamStats', 'tim tidak ada -> nilai awal Laplace (accept 0.5)', 0.5, $st[99999999]['accept_rate'] ?? null);
check($id(), 'teamStats', 'id duplikat & string dinormalisasi', 1, count(MatchRecommender::teamStats(['5', 5, '05'])));

/* ================= MatchmakingController::winChance ================= */
$n = 0;
$id = function () use (&$n) { return sprintf('EU-WC-%02d', ++$n); };
foreach ([[1000, 1000, 50], [1000, 1001, 50], [2000, 0, 100], [0, 2000, 0], [100000, -100000, 100], [-500, -500, 50], [1200, 1000, 76], [1000, 1200, 24]] as [$a, $b, $exp]) {
    check($id(), 'winChance', "ELO $a vs $b -> $exp%", $exp, MatchmakingController::winChance($a, $b));
}
check($id(), 'winChance', "ELO berupa string '1200' vs '1000'", 76, MatchmakingController::winChance('1200', '1000'));
$okWc = 0;
for ($t = 0; $t < 1000; $t++) {
    $a = mt_rand(0, 3000); $b = mt_rand(0, 3000);
    $x = MatchmakingController::winChance($a, $b); $y = MatchmakingController::winChance($b, $a);
    if ($x + $y >= 99 && $x + $y <= 101 && $x >= 0 && $x <= 100 && (($a >= $b) === ($x >= $y) || $x === $y)) $okWc++;
}
check($id(), 'winChance', 'properti: 1.000 pasangan acak -> 0..100, A+B≈100, ELO lebih tinggi tidak pernah lebih kecil peluangnya', 1000, $okWc);

/* ================= Jwt ================= */
$n = 0;
$id = function () use (&$n) { return sprintf('EU-JW-%02d', ++$n); };
$tok = Jwt::issue(42, 7);
[$h, $p, $s] = explode('.', $tok);
foreach ([
    ['', 'string kosong'], ['..', 'dua titik'], ['a.b.c.d', 'empat bagian'], [$tok . ' ', 'spasi di akhir'], [" $tok", 'spasi di awal'],
    [$h . '.' . $p . '.' . strtoupper($s), 'signature huruf besar'], [$h . '.' . $p . '=.' . $s, 'padding = ditambahkan'],
    [str_repeat('A', 100000), 'token 100 KB'], [null, 'null'], [$h . '.' . $p . '.' . strtr($s, '-_', '+/') . (strpbrk($s, '-_') ? '' : '+'), 'signature base64 standar (+/) bukan url-safe'],
] as [$in, $label]) {
    check($id(), 'Jwt::verify', "$label -> null", null, Jwt::verify($in));
}
check($id(), 'Jwt::verify', 'token sah -> klaim benar', ['user_id' => 42, 'version' => 7], Jwt::verify($tok));
check($id(), 'Jwt::issue', 'user id 0 -> token ditolak saat verifikasi (sub kosong)', null, Jwt::verify(Jwt::issue(0)));
check($id(), 'Jwt::issue', 'user id string "42abc" -> sub 42', 42, Jwt::verify(Jwt::issue('42abc'))['user_id'] ?? null);
$okJw = 0;
for ($t = 0; $t < 500; $t++) {
    $mut = $tok; $pos = mt_rand(0, strlen($mut) - 1);
    $c = $mut[$pos]; $alt = $c === 'A' ? 'B' : 'A';
    if ($c === '.') { $okJw++; continue; }
    $mut[$pos] = $alt;
    if (Jwt::verify($mut) === null) $okJw++;
}
check($id(), 'Jwt::verify', 'properti: 500 mutasi 1 karakter acak -> semuanya ditolak', 500, $okJw);

/* ================= RateLimit::clientIp ================= */
$n = 0;
$id = function () use (&$n) { return sprintf('EU-IP-%02d', ++$n); };
foreach ([
    ['127.0.0.1', '203.0.113.5', '203.0.113.5', 'proxy lokal + XFF publik'],
    ['127.0.0.1', '1.1.1.1, 203.0.113.5', '203.0.113.5', 'XFF berantai -> entri terakhir'],
    ['127.0.0.1', 'bukan-ip', '127.0.0.1', 'XFF bukan IP -> REMOTE_ADDR'],
    ['127.0.0.1', '', '127.0.0.1', 'XFF kosong'],
    ['127.0.0.1', '2001:db8::1', '2001:db8::1', 'XFF IPv6'],
    ['8.8.8.8', '9.9.9.9', '8.8.8.8', 'REMOTE_ADDR publik -> XFF diabaikan (anti spoof)'],
    ['100.64.1.2', '203.0.113.9', '203.0.113.9', 'proxy CGNAT 100.64/10 dipercaya'],
    ['', '203.0.113.9', '203.0.113.9', 'REMOTE_ADDR kosong'],
    ['', '', 'unknown', 'semua kosong -> unknown'],
    ['127.0.0.1', '203.0.113.5, ', '127.0.0.1', 'XFF diakhiri koma'],
] as [$remote, $xff, $exp, $label]) {
    $_SERVER['REMOTE_ADDR'] = $remote; $_SERVER['HTTP_X_FORWARDED_FOR'] = $xff;
    check($id(), 'RateLimit::clientIp', $label, $exp, RateLimit::clientIp());
}
unset($_SERVER['HTTP_X_FORWARDED_FOR']);

/* ================= Presenter ================= */
$n = 0;
$id = function () use (&$n) { return sprintf('EU-PR-%02d', ++$n); };
foreach ([['Garuda United FC', 'GU'], ['', ''], ['   ', ''], ['é', 'É'], ['ʕ•ᴥ•ʔ tim', null], ['🏆 Juara', null], ['a', 'A']] as [$in, $exp]) {
    $res = safely(fn() => P::initials($in));
    if ($exp === null) check($id(), 'P::initials', 'nama ' . json_encode($in, JSON_UNESCAPED_UNICODE) . ' tidak fatal & UTF-8 valid', true, $res === 'ok' && mb_check_encoding(P::initials($in), 'UTF-8'));
    else check($id(), 'P::initials', json_encode($in, JSON_UNESCAPED_UNICODE) . " -> '$exp'", $exp, P::initials($in));
}
check($id(), 'P::sportId', 'nama cabang tidak ada -> 0/null', true, !P::sportId('Quidditch'));
check($id(), 'P::sportId', 'id numerik string -> sama', 1, (int) P::sportId('1'));
check($id(), 'P::logoUrl', 'tanpa logo -> null', null, P::logoUrl(1, null));

$pass = count(array_filter($results, fn($r) => $r['pass']));
fwrite(STDOUT, sprintf("\n%d/%d lulus\n", $pass, count($results)));
if (!empty($argv[1])) file_put_contents($argv[1], json_encode($results, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
exit($pass === count($results) ? 0 : 1);
