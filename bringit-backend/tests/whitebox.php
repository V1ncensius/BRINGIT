<?php
// Pengujian white box (basis path / branch coverage) untuk unit logika inti backend.
//   TEST_DB=bringit_test php tests/whitebox.php [hasil.json]
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/bootstrap.php';
test_pdo();

$results = [];
function check($id, $unit, $path, $expected, $actual)
{
    global $results;
    $pass = $expected === $actual;
    $results[] = ['id' => $id, 'unit' => $unit, 'path' => $path, 'expected' => $expected, 'actual' => $actual, 'pass' => $pass];
    fwrite(STDOUT, sprintf("%s %-7s %-34s %s\n", $pass ? 'PASS' : 'FAIL', $id, $unit, $path));
}
function b64url($s) { return rtrim(strtr(base64_encode($s), '+/', '-_'), '='); }
function signed($payload)
{
    $secret = call_private('Jwt', 'secret');
    $h = b64url(json_encode(['alg' => 'HS256', 'typ' => 'JWT']));
    $b = b64url(json_encode($payload));
    return "$h.$b." . b64url(hash_hmac('sha256', "$h.$b", $secret, true));
}

/* ---------- Jwt::verify (V(G) = 5) ---------- */
$tok = Jwt::issue(7, 3);
check('WB-01', 'Jwt::issue/verify', 'P1 token valid -> klaim', ['user_id' => 7, 'version' => 3], Jwt::verify($tok));
check('WB-02', 'Jwt::verify', 'P2 jumlah bagian != 3 -> null', null, Jwt::verify('abc.def'));
[$h, $b, $s] = explode('.', $tok);
check('WB-03', 'Jwt::verify', 'P3 payload diubah -> signature salah', null, Jwt::verify($h . '.' . b64url(json_encode(['sub' => 1, 'ver' => 3, 'exp' => time() + 99])) . '.' . $s));
check('WB-04', 'Jwt::verify', 'P3 signature diubah -> null', null, Jwt::verify("$h.$b." . strrev($s)));
check('WB-05', 'Jwt::verify', 'P4 payload tanpa sub -> null', null, Jwt::verify(signed(['exp' => time() + 60])));
check('WB-06', 'Jwt::verify', 'P5 token kedaluwarsa -> null', null, Jwt::verify(signed(['sub' => 7, 'ver' => 0, 'exp' => time() - 1])));

/* ---------- AuthController::validPassword / validPhone ---------- */
check('WB-07', 'validPassword', '8 karakter huruf+angka (batas bawah)', true, (bool) call_private('AuthController', 'validPassword', 'abcdef12'));
check('WB-08', 'validPassword', '7 karakter (di bawah batas)', false, (bool) call_private('AuthController', 'validPassword', 'abcde12'));
check('WB-09', 'validPassword', 'tanpa angka', false, (bool) call_private('AuthController', 'validPassword', 'abcdefgh'));
check('WB-10', 'validPassword', 'tanpa huruf', false, (bool) call_private('AuthController', 'validPassword', '12345678'));
check('WB-11', 'validPassword', 'bukan string (array)', false, (bool) call_private('AuthController', 'validPassword', ['x']));
check('WB-12', 'validPhone', 'format lokal 08xx', true, AuthController::validPhone('081234567890'));
check('WB-13', 'validPhone', 'format +62 dengan spasi/strip', true, AuthController::validPhone('+62 812-3456-7890'));
check('WB-14', 'validPhone', 'terlalu pendek', false, AuthController::validPhone('0812'));
check('WB-15', 'validPhone', 'mengandung huruf', false, AuthController::validPhone('0812abc4567'));
check('WB-16', 'validPhone', 'terlalu panjang (>16 karakter)', false, AuthController::validPhone('08123456789012345678'));

/* ---------- RateLimit::clientIp (V(G) = 4, + cabang CGNAT) ---------- */
$_SERVER['REMOTE_ADDR'] = '203.0.113.9'; $_SERVER['HTTP_X_FORWARDED_FOR'] = '1.1.1.1';
check('WB-17', 'RateLimit::clientIp', 'P1 REMOTE_ADDR publik, XFF diabaikan', '203.0.113.9', RateLimit::clientIp());
$_SERVER['REMOTE_ADDR'] = '10.0.0.5'; $_SERVER['HTTP_X_FORWARDED_FOR'] = '6.6.6.6, 8.8.8.8';
check('WB-18', 'RateLimit::clientIp', 'P2 proxy privat -> XFF paling kanan', '8.8.8.8', RateLimit::clientIp());
$_SERVER['REMOTE_ADDR'] = '100.64.1.2'; $_SERVER['HTTP_X_FORWARDED_FOR'] = '9.9.9.9';
check('WB-19', 'RateLimit::clientIp', 'P3 proxy CGNAT 100.64/10 -> XFF', '9.9.9.9', RateLimit::clientIp());
$_SERVER['REMOTE_ADDR'] = '10.0.0.5'; $_SERVER['HTTP_X_FORWARDED_FOR'] = 'bukan-ip';
check('WB-20', 'RateLimit::clientIp', 'P4 XFF tidak valid -> REMOTE_ADDR', '10.0.0.5', RateLimit::clientIp());
$_SERVER['REMOTE_ADDR'] = ''; unset($_SERVER['HTTP_X_FORWARDED_FOR']);
check('WB-21', 'RateLimit::clientIp', 'P5 tanpa alamat -> unknown', 'unknown', RateLimit::clientIp());

/* ---------- RateLimit::record/count (jendela waktu) ---------- */
$subject = 'wb-' . bin2hex(random_bytes(4));
$seq = [RateLimit::record('wb_test', $subject, 60), RateLimit::record('wb_test', $subject, 60), RateLimit::record('wb_test', $subject, 60)];
check('WB-22', 'RateLimit::record', 'hit bertambah dalam satu jendela', [1, 2, 3], $seq);
check('WB-23', 'RateLimit::count', 'subjek lain terpisah', 0, RateLimit::count('wb_test', $subject . 'x', 60));
Database::run("UPDATE rate_limits SET window_started_at = DATE_SUB(NOW(), INTERVAL 2 MINUTE) WHERE bucket='wb_test' AND subject_hash=?", [hash('sha256', $subject)]);
check('WB-24', 'RateLimit::count', 'jendela kedaluwarsa -> 0', 0, RateLimit::count('wb_test', $subject, 60));
check('WB-25', 'RateLimit::record', 'jendela kedaluwarsa -> reset ke 1', 1, RateLimit::record('wb_test', $subject, 60));
Database::run("DELETE FROM rate_limits WHERE bucket='wb_test'");

/* ---------- MatchRecommender::parseSchedule / scheduleOverlap ---------- */
check('WB-26', 'parseSchedule', 'rentang jam 16.00–18.00 -> slot sore', ['days' => [5], 'slots' => [2]], MatchRecommender::parseSchedule('Sabtu, 16.00–18.00'));
check('WB-27', 'parseSchedule', 'kata "akhir pekan" + "pagi"', ['days' => [5, 6], 'slots' => [0]], MatchRecommender::parseSchedule('akhir pekan pagi'));
$range = MatchRecommender::parseSchedule('Senin-Jumat malam'); sort($range['days']);
check('WB-28', 'parseSchedule', 'rentang hari Senin-Jumat', ['days' => [0, 1, 2, 3, 4], 'slots' => [3]], $range);
check('WB-29', 'parseSchedule', 'jam tunggal 19.00', ['days' => [4], 'slots' => [3]], MatchRecommender::parseSchedule('Jumat 19.00'));
check('WB-30', 'parseSchedule', 'teks kosong', ['days' => [], 'slots' => []], MatchRecommender::parseSchedule(''));
check('WB-31', 'scheduleOverlap', 'P1 jadwal tidak diketahui -> 0.2 (netral)', 0.2, MatchRecommender::scheduleOverlap('', 'Sabtu 19.00'));
check('WB-32', 'scheduleOverlap', 'P2 hari & jam sama -> 1.0', 1.0, MatchRecommender::scheduleOverlap('Sabtu, 19.00–21.00', 'Sabtu, 18.00–21.00'));
check('WB-33', 'scheduleOverlap', 'P3 hari sama, jam beda -> 0.3', 0.3, MatchRecommender::scheduleOverlap('Sabtu pagi', 'Sabtu malam'));
check('WB-34', 'scheduleOverlap', 'P4 slot tidak diketahui -> faktor 0.7', 0.35, MatchRecommender::scheduleOverlap('Sabtu', 'Sabtu & Minggu'));
check('WB-35', 'scheduleOverlap', 'P5 tidak ada hari yang sama -> 0', 0.0, MatchRecommender::scheduleOverlap('Senin malam', 'Sabtu malam'));

$ps = fn($t) => MatchRecommender::parseSchedule($t);
check('WB-64', 'parseSchedule', '"s/d" sebagai rentang hari', ['days' => [0, 1, 2, 3, 4], 'slots' => [2]], $ps('Senin s/d Jumat sore'));
check('WB-65', 'parseSchedule', 'rentang melewati akhir pekan', ['days' => [0, 1, 3, 4, 5, 6], 'slots' => [3]], $ps('Kamis-Selasa malam'));
check('WB-66', 'parseSchedule', "ejaan Jum'at dalam rentang", ['days' => [4, 5, 6], 'slots' => []], $ps("Jum'at-Minggu"));
check('WB-67', 'parseSchedule', '"malam minggu" = Sabtu malam', ['days' => [5], 'slots' => [3]], $ps('Malam minggu'));
check('WB-68', 'parseSchedule', '"2 minggu sekali" bukan hari Minggu', ['days' => [5], 'slots' => []], $ps('Main 2 minggu sekali, Sabtu'));
check('WB-69', 'parseSchedule', 'nominal uang bukan jam', ['days' => [5, 6], 'slots' => []], $ps('Weekend, sewa 1.50 jt'));
check('WB-70', 'parseSchedule', 'jam lewat tengah malam', ['days' => [5], 'slots' => [3]], $ps('Sabtu 22.00-01.00'));

/* ---------- MatchmakingController::winChance (rumus ELO) ---------- */
check('WB-71', 'winChance', 'ELO sama -> 50%', 50, MatchmakingController::winChance(1200, 1200));
check('WB-72', 'winChance', 'unggul 400 poin -> 91%', 91, MatchmakingController::winChance(1400, 1000));
check('WB-73', 'winChance', 'tertinggal 400 poin -> 9%', 9, MatchmakingController::winChance(1000, 1400));
check('WB-74', 'winChance', 'simetris: A + B = 100', true, MatchmakingController::winChance(1310, 1185) + MatchmakingController::winChance(1185, 1310) === 100);

/* ---------- MatchRecommender::predict ---------- */
$ideal = ['elo_gap' => 0.3, 'level_diff' => 0, 'same_city' => 1, 'schedule_overlap' => 0.8, 'accept_rate' => 0.7, 'cancel_rate' => 0.0, 'violations' => 0, 'activity' => 0.4, 'played_before' => 0];
$bad = ['elo_gap' => 2.5, 'level_diff' => 2, 'same_city' => 0, 'schedule_overlap' => 0.0, 'accept_rate' => 0.3, 'cancel_rate' => 0.4, 'violations' => 3, 'activity' => 0.0, 'played_before' => 0];
$pi = MatchRecommender::predict($ideal); $pb = MatchRecommender::predict($bad);
check('WB-36', 'MatchRecommender::predict', 'pasangan ideal -> skor >= 80', true, $pi['score'] >= 80);
check('WB-37', 'MatchRecommender::predict', 'pasangan buruk -> skor <= 10', true, $pb['score'] <= 10);
$m = MatchRecommender::model(); $z = $m['intercept'];
foreach (MatchRecommender::FEATURES as $i => $f) $z += $m['coef'][$i] * (($ideal[$f] - $m['scaler']['mean'][$i]) / $m['scaler']['scale'][$i]);
check('WB-38', 'MatchRecommender::predict', 'sama dengan rumus sigmoid(w·x+b)', round(1 / (1 + exp(-$z)), 4), $pi['probability']);
$scores = array_map(fn($g) => MatchRecommender::predict(array_merge($ideal, ['elo_gap' => $g]))['probability'], [0, 1, 2, 3]);
$sorted = $scores; rsort($sorted);
check('WB-39', 'MatchRecommender::predict', 'monoton: selisih ELO naik -> skor turun', $sorted, $scores);
check('WB-40', 'MatchRecommender::predict', 'alasan maks. 3, catatan maks. 2', true, count($pi['reasons']) <= 3 && count($pb['concerns']) <= 2 && count($pb['concerns']) >= 1);
set_static('MatchRecommender', 'model', false); putenv('MATCHMAKING_MODEL=' . __DIR__ . '/tidak-ada.json');
check('WB-41', 'MatchRecommender::model', 'berkas model tidak ada -> null (fallback ELO)', null, MatchRecommender::predict($ideal));
$badModel = sys_get_temp_dir() . '/bringit-bad-model.json';
file_put_contents($badModel, json_encode(['features' => ['x'], 'coef' => [1], 'scaler' => ['mean' => [0], 'scale' => [1]], 'intercept' => 0]));
set_static('MatchRecommender', 'model', false); putenv('MATCHMAKING_MODEL=' . $badModel);
check('WB-42', 'MatchRecommender::model', 'fitur model tidak cocok -> null', null, MatchRecommender::model());
unlink($badModel); putenv('MATCHMAKING_MODEL'); set_static('MatchRecommender', 'model', false);

/* ---------- Presenter ---------- */
check('WB-43', 'P::logoUrl', 'logo kosong -> null', null, P::logoUrl(5, null));
check('WB-44', 'P::logoUrl', 'logo ada -> URL + versi', true, (bool) preg_match('#^/api/teams/5/logo\?v=[a-f0-9]{10}$#', P::logoUrl(5, 'data:image/png;base64,AAA')));
check('WB-45', 'P::logoUrl', 'logo berubah -> versi berubah', true, P::logoUrl(5, 'a') !== P::logoUrl(5, 'b'));
check('WB-46', 'P::initials', 'dua kata pertama', 'GU', P::initials('Garuda United FC'));
$opp = Database::one('SELECT t.*, u.phone FROM teams t JOIN users u ON u.id=t.user_id ORDER BY t.id LIMIT 1');
$orig = $opp['phone'];
$contact = function ($phone, $status) use ($opp) {
    Database::run('UPDATE users SET phone=? WHERE id=?', [$phone, $opp['user_id']]);
    return call_private('P', 'opponentContact', ['status' => $status], $opp);
};
check('WB-47', 'P::opponentContact', 'P1 status final -> kontak disembunyikan', null, $contact('081234567890', 'final'));
check('WB-48', 'P::opponentContact', 'P2 awalan 0 -> 62', '6281234567890', $contact('081234567890', 'scheduled')['whatsapp']);
check('WB-49', 'P::opponentContact', 'P3 awalan 8 -> 62', '6281234567890', $contact('81234567890', 'scheduled')['whatsapp']);
check('WB-50', 'P::opponentContact', 'P4 +62 dengan spasi', '6281234567890', $contact('+62 812 3456 7890', 'proposed')['whatsapp']);
check('WB-51', 'P::opponentContact', 'P5 nomor terlalu pendek -> tanpa link WA', null, $contact('0812', 'scheduled')['whatsapp']);
check('WB-52', 'P::opponentContact', 'P6 nomor kosong -> null', null, $contact('', 'scheduled'));
Database::run('UPDATE users SET phone=? WHERE id=?', [$orig, $opp['user_id']]);

/* ---------- AuthController::normalizePhone (V(G) = 4) / phoneTaken (V(G) = 3) ---------- */
check('WB-53', 'normalizePhone', 'P1 kosong / tanpa angka -> null', null, AuthController::normalizePhone(' - '));
check('WB-54', 'normalizePhone', 'P2 awalan 0 -> 62', '6281234567890', AuthController::normalizePhone('0812-3456-7890'));
check('WB-55', 'normalizePhone', 'P3 awalan 8 -> 62', '6281234567890', AuthController::normalizePhone('812 3456 7890'));
check('WB-56', 'normalizePhone', 'P4 +62 dipertahankan', '6281234567890', AuthController::normalizePhone('+62 812 3456 7890'));
$owner = Database::one("SELECT id, phone FROM users WHERE phone_normalized IS NOT NULL AND status<>'deleted' ORDER BY id LIMIT 1");
$ownerPlus = '+' . AuthController::normalizePhone($owner['phone']);
check('WB-57', 'phoneTaken', 'P1 nomor kosong -> false', false, AuthController::phoneTaken(''));
check('WB-58', 'phoneTaken', 'P2 nomor akun lain (format beda) -> true', true, AuthController::phoneTaken($ownerPlus));
check('WB-59', 'phoneTaken', 'P3 nomor milik sendiri -> false', false, AuthController::phoneTaken($ownerPlus, $owner['id']));

/* ---------- AuthController::resetPassword kode 6 digit (cabang hash/attempt) ---------- */
$code = call_private('AuthController', 'issueResetCode', $owner['id']);
$row = Database::one("SELECT * FROM auth_tokens WHERE user_id=? AND purpose='reset_password'", [$owner['id']]);
check('WB-60', 'issueResetCode', 'kode 6 angka', 1, preg_match('/^\d{6}$/', $code));
check('WB-61', 'issueResetCode', 'kode disimpan sebagai hash SHA-256', true, $row['token_hash'] !== $code && $row['token_hash'] === call_private('AuthController', 'resetCodeHash', $owner['id'], $code));
check('WB-62', 'issueResetCode', 'berlaku 15 menit', true, abs(strtotime($row['expires_at']) - time() - 900) <= 5);
check('WB-63', 'resetCodeHash', 'kode sama, akun beda -> hash beda', true, call_private('AuthController', 'resetCodeHash', 1, '123456') !== call_private('AuthController', 'resetCodeHash', 2, '123456'));
Database::run("DELETE FROM auth_tokens WHERE user_id=? AND purpose='reset_password'", [$owner['id']]);

$pass = count(array_filter($results, fn($r) => $r['pass']));
fwrite(STDOUT, sprintf("\n%d/%d lulus\n", $pass, count($results)));
if (!empty($argv[1])) file_put_contents($argv[1], json_encode($results, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
exit($pass === count($results) ? 0 : 1);
