// Edge test frontend: pustaka format & ELO, modul AI mock (kesetaraan dengan PHP pada ratusan input acak),
// dan mock API (alur login, registrasi, lupa sandi, pencarian, rekomendasi) dengan masukan tidak wajar.
//   node tests/run.mjs edge.test.mjs [hasil.json]   (PHP_BIN menunjuk php untuk uji kesetaraan)
import { cx, dateDay, dateLong, dateShort, dayMonth, initials, num, rupiah, timeRange } from '../src/lib/format.js';
import { calcElo, eloGapLabel, expectedScore } from '../src/lib/elo.js';
import { features, parseSchedule, predict, scheduleOverlap } from '../src/services/mock/recommender.js';
import { mockRequest } from '../src/services/mock/router.js';
import { execFileSync } from 'node:child_process';
import { writeFileSync } from 'node:fs';

const results = [];
const same = (a, b) => JSON.stringify(a) === JSON.stringify(b);
let counter = {};
function check(group, unit, scenario, expected, actual, note = '') {
  counter[group] = (counter[group] || 0) + 1;
  const id = `EF-${group}-${String(counter[group]).padStart(2, '0')}`;
  const pass = same(expected, actual);
  results.push({ id, unit, scenario, expected, actual, pass, note });
  console.log(`${pass ? 'PASS' : 'FAIL'} ${id.padEnd(10)} ${unit.padEnd(22)} ${scenario}`);
}
const safely = (fn) => { try { fn(); return 'ok'; } catch (e) { return `${e.constructor.name}: ${e.message}`; } };
let seed = 20261211;
const rnd = () => ((seed = (seed * 1103515245 + 12345) % 2147483648) / 2147483648);
const ri = (a, b) => a + Math.floor(rnd() * (b - a + 1));

/* ---------------- lib/format.js ---------------- */
const nbsp = (s) => s.replace(/ /g, ' ');
check('FMT', 'num', 'NaN -> "0"', '0', num(NaN));
check('FMT', 'num', 'undefined -> "0"', '0', num(undefined));
check('FMT', 'num', "string 'abc' -> \"0\"", '0', num('abc'));
check('FMT', 'num', "string '1234' -> \"1.234\"", '1.234', num('1234'));
check('FMT', 'num', '-0.4 dibulatkan -> "-0" atau "0"', true, ['0', '-0'].includes(num(-0.4)));
check('FMT', 'num', '1e21 tidak melempar error', 'ok', safely(() => num(1e21)));
check('FMT', 'num', 'Infinity -> "∞" (bukan error)', true, safely(() => num(Infinity)) === 'ok');
check('FMT', 'rupiah', '-49000 -> "Rp-49.000"', 'Rp-49.000', rupiah(-49000));
check('FMT', 'rupiah', 'null -> "Rp0"', 'Rp0', rupiah(null));
check('FMT', 'rupiah', '49999.5 dibulatkan -> "Rp50.000"', 'Rp50.000', rupiah(49999.5));
check('FMT', 'dateLong', "'2026-10-17' -> '17 Oktober 2026'", '17 Oktober 2026', dateLong('2026-10-17'));
check('FMT', 'dateLong', 'tahun kabisat 2028-02-29', '29 Februari 2028', dateLong('2028-02-29'));
check('FMT', 'dateLong', "tanggal mustahil '2026-02-30' tidak ditampilkan sebagai 2 Maret", false, dateLong('2026-02-30') === '2 Maret 2026', dateLong('2026-02-30'));
check('FMT', 'dateLong', "string kosong tidak menampilkan 'NaN'", false, String(safely(() => dateLong(''))) === 'ok' && dateLong('').includes('NaN'), String(safely(() => dateLong(''))) === 'ok' ? dateLong('') : 'error');
check('FMT', 'dateLong', "null tidak menampilkan 'NaN'", false, safely(() => dateLong(null)) === 'ok' && dateLong(null).includes('NaN'), safely(() => dateLong(null)) === 'ok' ? dateLong(null) : 'error');
check('FMT', 'dateLong', 'objek Date diterima', '1 Januari 2027', dateLong(new Date(2027, 0, 1)));
check('FMT', 'dateLong', 'tanggal-waktu ISO lengkap', '17 Oktober 2026', dateLong('2026-10-17T10:00:00'));
check('FMT', 'dateDay', "'2026-10-17' -> Sabtu", 'Sabtu, 17 Oktober 2026', dateDay('2026-10-17'));
check('FMT', 'dateShort', "'2026-12-31' -> '31 Des 2026'", '31 Des 2026', dateShort('2026-12-31'));
check('FMT', 'dayMonth', "'2026-01-01' -> '1 Jan'", '1 Jan', dayMonth('2026-01-01'));
check('FMT', 'timeRange', "'19.00'+60 -> '19.00–20.00'", '19.00–20.00', timeRange('19.00', 60));
check('FMT', 'timeRange', "melewati tengah malam '23.30'+60 -> '23.30–00.30'", '23.30–00.30', timeRange('23.30', 60));
check('FMT', 'timeRange', "format titik dua '19:00'+90", '19:00–20.30', timeRange('19:00', 90));
check('FMT', 'timeRange', "durasi string '45'", '19.00–19.45', timeRange('19.00', '45'));
check('FMT', 'timeRange', 'durasi 0 -> jam sama', '19.00–19.00', timeRange('19.00', 0));
check('FMT', 'timeRange', "jam kosong tidak menampilkan 'NaN'", false, timeRange('', 60).includes('NaN'), timeRange('', 60));
check('FMT', 'timeRange', "durasi bukan angka tidak menampilkan 'NaN'", false, timeRange('19.00', 'abc').includes('NaN'), timeRange('19.00', 'abc'));
check('FMT', 'timeRange', 'durasi negatif tidak menghasilkan jam negatif', false, /-\d/.test(timeRange('00.15', -30)), timeRange('00.15', -30));
check('FMT', 'initials', "'Garuda United FC' -> 'GU'", 'GU', initials('Garuda United FC'));
check('FMT', 'initials', "spasi berlebih '  a   b  ' -> 'AB'", 'AB', initials('  a   b  '));
check('FMT', 'initials', "string kosong -> ''", '', initials(''));
check('FMT', 'initials', 'null tidak melempar error', 'ok', safely(() => initials(null)));
check('FMT', 'initials', 'nama diawali emoji tidak menghasilkan karakter rusak', false, /[\uD800-\uDFFF]/.test(initials('🏆 Juara').replace(/[\uD800-\uDBFF][\uDC00-\uDFFF]/g, '')), JSON.stringify(initials('🏆 Juara')));
check('FMT', 'initials', "huruf beraksen 'émile ödegaard' -> 'ÉÖ'", 'ÉÖ', initials('émile ödegaard'));
check('FMT', 'cx', 'nilai falsy dibuang', 'a c', cx('a', false, null, undefined, '', 0, 'c'));

/* ---------------- lib/elo.js ---------------- */
check('ELO', 'expectedScore', 'rating sama -> 0.5', 0.5, expectedScore(1200, 1200));
check('ELO', 'expectedScore', 'selisih 400 -> 0.909', 0.909, Math.round(expectedScore(1400, 1000) * 1000) / 1000);
check('ELO', 'expectedScore', 'selisih ekstrem 100.000 -> 1 (tanpa NaN)', 1, expectedScore(100000, 0));
check('ELO', 'expectedScore', 'selisih ekstrem -100.000 -> mendekati 0 (tanpa NaN)', true, expectedScore(0, 100000) >= 0 && expectedScore(0, 100000) < 1e-9);
let sym = 0;
for (let i = 0; i < 2000; i++) { const a = ri(0, 3000), b = ri(0, 3000); if (Math.abs(expectedScore(a, b) + expectedScore(b, a) - 1) < 1e-12) sym++; }
check('ELO', 'expectedScore', 'properti: E(a,b) + E(b,a) = 1 untuk 2.000 pasangan', 2000, sym);
let zs = 0;
for (let i = 0; i < 2000; i++) { const r = calcElo(ri(0, 3000), ri(0, 3000), ri(0, 20), ri(0, 20)); if (r.deltaA === -r.deltaB && Math.abs(r.deltaA) <= 32) zs++; }
check('ELO', 'calcElo', 'properti: zero-sum & |delta| <= K untuk 2.000 laga acak', 2000, zs);
check('ELO', 'calcElo', 'K = 0 -> rating tidak berubah', 0, calcElo(1200, 1000, 5, 0, 0).deltaA);
check('ELO', 'calcElo', 'seri antar rating sama -> 0', 0, calcElo(1500, 1500, 3, 3).deltaA);
check('ELO', 'calcElo', 'favorit 3000 menang lawan 0 -> +0', 0, calcElo(3000, 0, 1, 0).deltaA);
check('ELO', 'calcElo', 'underdog 0 menang lawan 3000 -> +32', 32, calcElo(0, 3000, 1, 0).deltaA);
check('ELO', 'calcElo', 'skor NaN tidak menghasilkan rating NaN', false, Number.isNaN(calcElo(1000, 1000, NaN, 1).newA));
for (const [g, label] of [[50, 'Seimbang'], [-50, 'Seimbang'], [51, 'Menantang'], [-120, 'Menantang'], [121, 'Jauh berbeda'], [0, 'Seimbang'], [1e9, 'Jauh berbeda']]) {
  check('ELO', 'eloGapLabel', `selisih ${g} -> ${label}`, label, eloGapLabel(g).text);
}
check('ELO', 'eloGapLabel', 'NaN tidak melempar error', 'ok', safely(() => eloGapLabel(NaN)));

/* ---------------- recommender.js: kasus tepi ---------------- */
check('AI', 'parseSchedule', 'null -> kosong', { days: [], slots: [] }, parseSchedule(null));
check('AI', 'parseSchedule', 'angka 123 -> kosong', { days: [], slots: [] }, parseSchedule(123));
check('AI', 'parseSchedule', "'malam minggu' = Sabtu malam", { days: [5], slots: [3] }, parseSchedule('Malam minggu'));
check('AI', 'parseSchedule', "'Kamis-Selasa' melewati akhir pekan", { days: [0, 1, 3, 4, 5, 6], slots: [] }, parseSchedule('Kamis-Selasa'));
const big = 'Sabtu 19.00-21.00, Senin s/d Jumat sore. '.repeat(2500);
let t0 = performance.now(); parseSchedule(big); const msBig = performance.now() - t0;
check('AI', 'parseSchedule', 'teks 100 KB selesai < 500 ms', true, msBig < 500, `${msBig.toFixed(1)} ms`);
check('AI', 'scheduleOverlap', 'dua jadwal kosong -> 0.2', 0.2, scheduleOverlap('', ''));
const p = predict({ elo_gap: 1e9, level_diff: 2, same_city: 0, schedule_overlap: 0, accept_rate: 0, cancel_rate: 1, violations: 5, activity: 0, played_before: 0 });
check('AI', 'predict', 'fitur ekstrem -> skor 0, probabilitas terhingga', true, p.score === 0 && Number.isFinite(p.probability));
check('AI', 'predict', 'fitur kosong {} tidak menghasilkan skor NaN', false, Number.isNaN(predict({}).score), String(predict({}).score));
const f = features({ level: 'X', city: ' Bandung ', schedule: null }, { level: undefined, city: 'BANDUNG', schedule: '' }, 1000, 1000, {}, false);
check('AI', 'features', 'level tak dikenal & kota beda huruf -> level_diff 0, same_city 1', [0, 1], [f.level_diff, f.same_city]);

/* ---------------- Kesetaraan JS = PHP pada input acak ---------------- */
const tokens = ['senin', 'Selasa', 'RABU', 'kamis', "jum'at", 'sabtu', 'minggu', 'ahad', 'pagi', 'siang', 'sore', 'malam', '-', 's/d', 'sampai', '19.00', '07.30-09.00',
  '22.00-01.00', 'weekend', 'setiap hari', 'hari kerja', 'malam minggu', '2 minggu sekali', 'rp 150.000', '1.5 jt', ',', '&', '🏆', 'dan', 'jam', 'Seninan', 'minggu ini'];
const schedules = Array.from({ length: 400 }, () => Array.from({ length: ri(0, 8) }, () => tokens[ri(0, tokens.length - 1)]).join(' '));
const pairs = Array.from({ length: 400 }, () => [schedules[ri(0, 399)], schedules[ri(0, 399)]]);
const FEATS = ['elo_gap', 'level_diff', 'same_city', 'schedule_overlap', 'accept_rate', 'cancel_rate', 'violations', 'activity', 'played_before'];
const vectors = Array.from({ length: 400 }, () => Object.fromEntries(FEATS.map((k) => [k, ri(-100, 500) / 100])));
const elos = Array.from({ length: 400 }, () => [ri(0, 3000), ri(0, 3000)]);
const php = process.env.PHP_BIN || 'php';
const backend = new URL('../../bringit-backend/', import.meta.url).pathname.replace(/^\/([A-Za-z]:)/, '$1');
const code = `require '${backend}src/Support/MatchRecommender.php';
class P {} class Database {} class Auth {} class Http {} class RateLimit {} class Notifier {} class WorkflowDeadlines { const OPPONENT_REQUEST_DAYS = 7; }
require '${backend}src/Controllers/MatchmakingController.php';
$in = json_decode(stream_get_contents(STDIN), true);
echo json_encode([
  'k' => array_map(fn($t) => MatchRecommender::parseSchedule($t), $in['s']),
  'o' => array_map(fn($x) => MatchRecommender::scheduleOverlap($x[0], $x[1]), $in['p']),
  'p' => array_map(fn($v) => MatchRecommender::predict($v), $in['v']),
  'w' => array_map(fn($e) => MatchmakingController::winChance($e[0], $e[1]), $in['e']),
], JSON_UNESCAPED_UNICODE);`;
const out = JSON.parse(execFileSync(php, ['-r', code], { input: JSON.stringify({ s: schedules, p: pairs, v: vectors, e: elos }), maxBuffer: 64 * 1024 * 1024 }).toString());
const diff = (xs, fn) => xs.map((x, i) => (same(fn(x), out.__k[i]) ? null : i)).filter((i) => i !== null);
out.__k = out.k; const dk = diff(schedules, parseSchedule);
check('PAR', 'parseSchedule', `JS = PHP untuk ${schedules.length} teks jadwal acak`, 0, dk.length, dk.length ? `contoh beda: ${JSON.stringify(schedules[dk[0]])}` : '');
out.__k = out.o; const dov = diff(pairs, ([a, b]) => scheduleOverlap(a, b));
check('PAR', 'scheduleOverlap', `JS = PHP untuk ${pairs.length} pasangan jadwal acak`, 0, dov.length, dov.length ? `contoh beda: ${JSON.stringify(pairs[dov[0]])}` : '');
out.__k = out.p; const dp = diff(vectors, predict);
check('PAR', 'predict', `JS = PHP untuk ${vectors.length} vektor fitur acak (skor, alasan, catatan)`, 0, dp.length);
out.__k = out.w; const dw = diff(elos, ([a, b]) => Math.round(expectedScore(a, b) * 100));
check('PAR', 'winChance', `JS (lib/elo) = PHP (winChance) untuk ${elos.length} pasangan ELO acak`, 0, dw.length, dw.length ? `contoh beda: ${JSON.stringify(elos[dw[0]])}` : '');

/* ---------------- Mock API (mode demo tanpa backend) ---------------- */
const call = async (method, url, body, token) => {
  try { return { s: 200, b: await mockRequest(method, url, body, token) }; } catch (e) { return { s: e.status || 0, b: { message: e.message, errors: e.errors } }; }
};
let r = await call('GET', '/tidak-ada');
check('API', 'mockRequest', 'endpoint tidak dikenal -> 404', 404, r.s);
r = await call('GET', '/teams/me');
check('API', 'mockRequest', 'endpoint terlindungi tanpa token -> 401', 401, r.s);
r = await call('GET', '/teams/me', null, 'mock.99999');
check('API', 'mockRequest', 'token mock untuk pengguna tidak ada -> 401', 401, r.s);
r = await call('GET', '/teams/me', null, 'bukan-token');
check('API', 'mockRequest', 'token acak -> 401', 401, r.s);
r = await call('POST', '/auth/login', { email: 'kapten@garudaunited.id', password: 'salah' });
check('API', 'login', 'sandi salah -> 401', 401, r.s);
r = await call('POST', '/auth/login', { email: 'KAPTEN@GARUDAUNITED.ID', password: 'bringit123' });
check('API', 'login', 'email huruf besar -> 200', 200, r.s);
const T = r.b?.token;
r = await call('POST', '/auth/login', { email: null, password: null });
check('API', 'login', 'email & sandi null -> 4xx (bukan crash)', true, r.s >= 400 && r.s < 500, `status ${r.s}`);
const reg = (over) => call('POST', '/auth/register', { role: 'team', name: 'Uji', team_name: 'Tim Uji', email: `u${ri(1, 1e9)}@t.id`, password: 'abc12345', phone: `0813${ri(1e7, 1e8 - 1)}`, ...over });
r = await reg({ phone: '+62 812 3456 7890' });
check('API', 'register', 'nomor HP sama dengan akun demo (format +62) -> 409', 409, r.s);
r = await reg({ email: 'Kapten@GarudaUnited.id' });
check('API', 'register', 'email terdaftar beda huruf -> 409', 409, r.s);
r = await reg({ role: 'admin' });
check('API', 'register', 'peran admin -> 422', 422, r.s);
r = await reg({ password: 'abcdefgh' });
check('API', 'register', 'sandi tanpa angka -> 422', 422, r.s);
r = await reg({ name: '🏆 Kapten' });
check('API', 'register', 'nama dengan emoji -> 200', 200, r.s);
r = await reg({ email: { $ne: '' } });
check('API', 'register', 'email berupa objek -> 422 (bukan crash)', 422, r.s);
r = await call('POST', '/auth/forgot-password', { email: 'kapten@garudaunited.id' });
const code6 = (r.b?.message || '').match(/(\d{6})/)?.[1];
check('API', 'forgot-password', 'kode 6 digit dibuat (mode demo menampilkan kode)', true, r.s === 200 && !!code6);
r = await call('POST', '/auth/reset-password', { email: 'kapten@garudaunited.id', code: '12 34', password: 'baru12345' });
check('API', 'reset-password', 'kode 4 digit -> 422 errors.code', [422, true], [r.s, !!r.b.errors?.code]);
const wrong = code6 === '000000' ? '111111' : '000000';
const msgs = [];
for (let i = 0; i < 5; i++) msgs.push((await call('POST', '/auth/reset-password', { email: 'kapten@garudaunited.id', code: wrong, password: 'baru12345' })).b.message);
check('API', 'reset-password', '5x kode salah -> pesan sisa percobaan menurun', true, msgs[0].includes('Sisa 4') && msgs[3].includes('Sisa 1') && !msgs[4].includes('Sisa'), msgs.join(' | '));
r = await call('POST', '/auth/reset-password', { email: 'kapten@garudaunited.id', code: code6, password: 'baru12345' });
check('API', 'reset-password', 'kode benar setelah 5x salah -> 422 (kode hangus)', 422, r.s);
r = await call('POST', '/auth/forgot-password', { email: 'kapten@garudaunited.id' });
const code2 = (r.b?.message || '').match(/(\d{6})/)?.[1];
r = await call('POST', '/auth/reset-password', { email: 'kapten@garudaunited.id', code: ` ${code2.slice(0, 3)} ${code2.slice(3)} `, password: 'bringit123' });
check('API', 'reset-password', 'kode baru dengan spasi di dalam -> 200', 200, r.s);
r = await call('POST', '/auth/reset-password', { email: 'kapten@garudaunited.id', code: code2, password: 'bringit123' });
check('API', 'reset-password', 'kode dipakai ulang -> 422', 422, r.s);
r = await call('GET', '/teams?city=Bandung&sport=Futsal', null, T);
const items = r.b?.items || [];
check('API', 'teams', 'pencarian: semua kartu punya win_chance 0..100 dan skor AI', true, r.s === 200 && items.length > 0 && items.every((i) => i.win_chance >= 0 && i.win_chance <= 100 && i.ai));
check('API', 'teams', 'pencarian: peluang menang konsisten dengan selisih ELO', true, items.every((i) => i.win_chance === Math.round(expectedScore(i.elo - i.elo_gap, i.elo) * 100)));
r = await call('GET', "/teams?city=' OR 1=1 --", null, T);
check('API', 'teams', 'filter kota berisi injeksi -> daftar kosong', [200, 0], [r.s, (r.b?.items || []).length]);
r = await call('GET', '/teams/me/recommendations', null, T);
const rec = r.b?.items || [];
check('API', 'recommendations', 'maks. 3 tim, skor >= 50, kota sama, urut menurun', true,
  r.s === 200 && rec.length <= 3 && rec.every((i) => i.ai.score >= 50 && i.city === 'Bandung') && same(rec.map((i) => i.ai.probability), [...rec.map((i) => i.ai.probability)].sort((a, b) => b - a)));
r = await call('PUT', '/users/me', { name: 'Rizky', email: 'kapten@garudaunited.id', phone: '0813-2222-1111' }, T);
check('API', 'users/me', 'ubah nomor HP ke nomor akun lain (format strip) -> 409', 409, r.s);
r = await call('PUT', '/users/me', { name: '', email: 'kapten@garudaunited.id', phone: '0812 3456 7890' }, T);
check('API', 'users/me', 'nama kosong -> 422', 422, r.s);

const pass = results.filter((x) => x.pass).length;
console.log(`\n${pass}/${results.length} lulus`);
if (process.argv[2]) writeFileSync(process.argv[2], JSON.stringify(results, null, 2));
process.exit(pass === results.length ? 0 : 1);
