// Pengujian white box frontend: rumus ELO (lib/elo.js) dan kesetaraan modul AI mock
// (services/mock/recommender.js) dengan backend PHP (MatchRecommender).
//   node tests/run-whitebox.mjs [hasil.json]   (dibundel dengan esbuild agar import JSON berjalan di Node)
import { calcElo, eloGapLabel, expectedScore } from '../src/lib/elo.js';
import { parseSchedule, predict, scheduleOverlap } from '../src/services/mock/recommender.js';
import { execFileSync } from 'node:child_process';
import { writeFileSync } from 'node:fs';

const results = [];
const same = (a, b) => JSON.stringify(a) === JSON.stringify(b);
function check(id, unit, path, expected, actual) {
  const pass = same(expected, actual);
  results.push({ id, unit, path, expected, actual, pass });
  console.log(`${pass ? 'PASS' : 'FAIL'} ${id.padEnd(7)} ${unit.padEnd(28)} ${path}`);
}

/* ---------- ELO (FR-11) ---------- */
check('WF-01', 'expectedScore', 'rating sama -> 0.5', 0.5, expectedScore(1200, 1200));
check('WF-02', 'calcElo', 'menang vs rating sama -> +16', { newA: 1216, newB: 1184, deltaA: 16, deltaB: -16 }, calcElo(1200, 1200, 3, 1));
check('WF-03', 'calcElo', 'seri vs rating sama -> 0', 0, calcElo(1200, 1200, 2, 2).deltaA);
check('WF-04', 'calcElo', 'kalah vs rating sama -> -16', -16, calcElo(1200, 1200, 0, 1).deltaA);
check('WF-05', 'calcElo', 'kejutan: 1000 mengalahkan 1400 -> +29', 29, calcElo(1000, 1400, 1, 0).deltaA);
check('WF-06', 'calcElo', 'favorit menang: 1400 vs 1000 -> +3', 3, calcElo(1400, 1000, 1, 0).deltaA);
check('WF-07', 'calcElo', 'zero-sum: deltaA = -deltaB', true, [[1100, 1350, 2, 1], [1500, 900, 0, 0]].every(([a, b, x, y]) => { const r = calcElo(a, b, x, y); return r.deltaA === -r.deltaB; }));
check('WF-08', 'eloGapLabel', 'batas 50 -> Seimbang', 'Seimbang', eloGapLabel(50).text);
check('WF-09', 'eloGapLabel', 'batas 51 -> Menantang', 'Menantang', eloGapLabel(-51).text);
check('WF-10', 'eloGapLabel', 'batas 120 -> Menantang', 'Menantang', eloGapLabel(120).text);
check('WF-11', 'eloGapLabel', 'batas 121 -> Jauh berbeda', 'Jauh berbeda', eloGapLabel(121).text);

/* ---------- Kesetaraan AI mock (JS) dengan backend (PHP) ---------- */
const vectors = [
  { elo_gap: 0.3, level_diff: 0, same_city: 1, schedule_overlap: 0.8, accept_rate: 0.7, cancel_rate: 0, violations: 0, activity: 0.4, played_before: 0 },
  { elo_gap: 2.5, level_diff: 2, same_city: 0, schedule_overlap: 0, accept_rate: 0.3, cancel_rate: 0.4, violations: 3, activity: 0, played_before: 0 },
  { elo_gap: 1.1, level_diff: 1, same_city: 1, schedule_overlap: 0.35, accept_rate: 0.5, cancel_rate: 0.1, violations: 1, activity: 0.2, played_before: 1 },
];
const schedules = [
  ['Sabtu, 16.00–18.00', 'Sabtu & Minggu · 18.00–21.00 WIB'], ['Senin-Jumat malam', 'Rabu 19.00'], ['', 'Sabtu'],
  ['Senin s/d Jumat sore', 'Kamis-Selasa malam'], ["Jum'at-Minggu", 'Malam minggu'], ['Main 2 minggu sekali, Sabtu', 'Weekend, sewa 1.50 jt'],
  ['Sabtu 22.00-01.00', 'Minggu pagi 07.00 - 09.00'],
];
const php = process.env.PHP_BIN || 'php';
const backend = new URL('../../bringit-backend/', import.meta.url).pathname.replace(/^\/([A-Za-z]:)/, '$1');
const code = `require '${backend}src/Support/MatchRecommender.php'; $in = json_decode(stream_get_contents(STDIN), true);
echo json_encode(['p' => array_map(fn($v) => MatchRecommender::predict($v), $in['v']), 's' => array_map(fn($x) => MatchRecommender::scheduleOverlap($x[0], $x[1]), $in['s']), 'k' => array_map(fn($x) => MatchRecommender::parseSchedule($x[0]), $in['s']), 'k2' => array_map(fn($x) => MatchRecommender::parseSchedule($x[1]), $in['s'])], JSON_UNESCAPED_UNICODE);`;
const out = JSON.parse(execFileSync(php, ['-r', code], { input: JSON.stringify({ v: vectors, s: schedules }) }).toString());
vectors.forEach((v, i) => check(`WF-${12 + i}`, 'predict JS = PHP', `vektor #${i + 1}`, out.p[i], predict(v)));
const n = schedules.length;
schedules.forEach((s, i) => check(`WF-${15 + i}`, 'scheduleOverlap JS = PHP', `"${s[0] || '(kosong)'}" vs "${s[1]}"`, out.s[i], scheduleOverlap(s[0], s[1])));
schedules.forEach((s, i) => check(`WF-${15 + n + i}`, 'parseSchedule JS = PHP', `"${s[0] || '(kosong)'}"`, out.k[i], parseSchedule(s[0])));
schedules.forEach((s, i) => check(`WF-${15 + 2 * n + i}`, 'parseSchedule JS = PHP', `"${s[1]}"`, out.k2[i], parseSchedule(s[1])));

const pass = results.filter((r) => r.pass).length;
console.log(`\n${pass}/${results.length} lulus`);
if (process.argv[2]) writeFileSync(process.argv[2], JSON.stringify(results, null, 2));
process.exit(pass === results.length ? 0 : 1);
