// Mode mock: cermin dari bringit-backend/src/Support/MatchRecommender.php (FR-28).
// Model yang sama (hasil ml/train.ipynb) dipakai agar skor di demo tanpa backend identik.
import model from './matchmakingModel.json';

const FEATURES = ['elo_gap', 'level_diff', 'same_city', 'schedule_overlap', 'accept_rate', 'cancel_rate', 'violations', 'activity', 'played_before'];
const LEVELS = { Pemula: 0, Menengah: 1, Mahir: 2 };
const DAY_WORDS = { senin: 0, selasa: 1, rabu: 2, kamis: 3, jumat: 4, "jum'at": 4, sabtu: 5, minggu: 6, ahad: 6 };
const slotOf = (h) => (h < 11 ? 0 : h < 15 ? 1 : h < 18 ? 2 : 3);

export const aiModelInfo = () => ({ name: model.name, version: model.version, algorithm: model.algorithm, trained_at: model.trained_at, roc_auc: model.metrics?.roc_auc ?? null });

/** Cermin MatchRecommender::parseSchedule (PHP); hasil keduanya harus identik. */
export function parseSchedule(text) {
  let t = String(text || '').toLowerCase();
  // Normalisasi ejaan: "Jum'at" -> jumat, tanda pisah, "s/d"/"s.d."/"sd" -> sampai.
  t = t.replace(/jum\s*'?\s*at/g, 'jumat').replace(/[–—]/g, '-').replace(/\bs\s*[/.]\s*d\b\.?|\bsd\b/g, ' sampai ');
  // Nominal uang ("Rp 150.000", "1.50 jt") bukan jam.
  t = t.replace(/rp\.?\s*[\d.,]+|[\d.,]+\s*(?:jt|juta|rb|ribu|k)\b/g, ' ');
  // "Malam Minggu" lazimnya berarti Sabtu malam.
  t = t.replace(/malam\s+minggu/g, 'sabtu malam');
  // "minggu" yang berarti pekan, bukan hari Minggu.
  t = t.replace(/\d+\s*(?:x|kali)?\s*minggu|seminggu|per\s*minggu|minggu\s+(?:ini|depan|lalu|sekali)/g, ' ');

  const days = new Set();
  const slots = new Set();
  if (/setiap hari|tiap hari|everyday|setiap saat/.test(t)) [0, 1, 2, 3, 4, 5, 6].forEach((d) => days.add(d));
  if (/akhir pekan|weekend/.test(t)) [5, 6].forEach((d) => days.add(d));
  if (/hari kerja|weekday/.test(t)) [0, 1, 2, 3, 4].forEach((d) => days.add(d));
  const dayRe = '(senin|selasa|rabu|kamis|jumat|sabtu|minggu|ahad)';
  // Rentang hari "Senin-Jumat", "Senin sampai Jumat", termasuk melewati akhir pekan ("Kamis-Selasa").
  for (const r of t.matchAll(new RegExp(`\\b${dayRe}\\s*(?:-|sampai|hingga)\\s*${dayRe}\\b`, 'g'))) {
    let d = DAY_WORDS[r[1]];
    const to = DAY_WORDS[r[2]];
    for (let i = 0; i < 7; i++) { days.add(d); if (d === to) break; d = (d + 1) % 7; }
  }
  for (const w of t.matchAll(new RegExp(`\\b${dayRe}\\b`, 'g'))) days.add(DAY_WORDS[w[1]]);

  ['pagi', 'siang', 'sore', 'malam'].forEach((w, i) => new RegExp(`\\b${w}\\b`).test(t) && slots.add(i));
  // Rentang jam "16.00-18.00": tiap jam dari mulai sampai sebelum jam selesai; lewat tengah malam berhenti di 24.
  t = t.replace(/\b([01]?\d|2[0-3])[.:][0-5]\d\s*(?:-|sampai|hingga)\s*([01]?\d|2[0-4])[.:][0-5]\d\b/g, (_, a, b) => {
    const from = Number(a);
    const to = Number(b) <= from ? 24 : Number(b);
    for (let h = from; h < to; h++) slots.add(slotOf(h));
    return ' ';
  });
  for (const m of t.matchAll(/\b([01]?\d|2[0-3])[.:][0-5]\d\b/g)) slots.add(slotOf(Number(m[1])));
  const num = (a, b) => a - b;
  return { days: [...days].sort(num), slots: [...slots].sort(num) };
}

export function scheduleOverlap(a, b) {
  const A = parseSchedule(a);
  const B = parseSchedule(b);
  if (!A.days.length || !B.days.length) return 0.2;
  const inter = A.days.filter((d) => B.days.includes(d)).length;
  const union = new Set([...A.days, ...B.days]).size;
  const slotHit = !A.slots.length || !B.slots.length ? 0.7 : A.slots.some((s) => B.slots.includes(s)) ? 1 : 0.3;
  return Math.round((inter / Math.max(union, 1)) * slotHit * 1e4) / 1e4;
}

/** Statistik perilaku kandidat dari data mock. */
export function teamStats(teamId, { opponentRequests = [], matches = [] }) {
  const received = opponentRequests.filter((r) => r.to_team_id === teamId && ['accepted', 'rejected', 'expired'].includes(r.status));
  const accepted = received.filter((r) => r.status === 'accepted').length;
  const mine = matches.filter((m) => m.team_a_id === teamId || m.team_b_id === teamId);
  const cancelled = mine.filter((m) => m.status === 'cancelled').length;
  const since = new Date(Date.now() - 90 * 864e5).toISOString().slice(0, 10);
  const recent = mine.filter((m) => m.status !== 'cancelled' && m.match_date >= since).length;
  return { accept_rate: (accepted + 1) / (received.length + 2), cancel_rate: cancelled / (mine.length + 2), violations: 0, activity: Math.min(recent, 10) / 10 };
}

export function features(mine, cand, myElo, candElo, stats, playedBefore) {
  return {
    elo_gap: Math.abs(candElo - myElo) / 100,
    level_diff: Math.abs((LEVELS[mine.level] ?? 0) - (LEVELS[cand.level] ?? 0)),
    same_city: Number(String(mine.city).trim().toLowerCase() === String(cand.city).trim().toLowerCase()),
    schedule_overlap: scheduleOverlap(mine.schedule, cand.schedule),
    accept_rate: stats.accept_rate ?? 0.5,
    cancel_rate: stats.cancel_rate ?? 0,
    violations: stats.violations ?? 0,
    activity: stats.activity ?? 0,
    played_before: playedBefore ? 1 : 0,
  };
}

const EXPLAIN = {
  elo_gap: (f, pos) => (pos ? `ELO setara (selisih ${Math.round(f.elo_gap * 100)} poin)` : `Selisih ELO cukup jauh (${Math.round(f.elo_gap * 100)} poin)`),
  level_diff: (f, pos) => (pos ? 'Level permainan sama' : 'Level permainan berbeda'),
  same_city: (f, pos) => (pos ? 'Berada di kota yang sama' : 'Berbeda kota'),
  schedule_overlap: (f, pos) => (pos ? 'Jadwal bermain cocok' : 'Jadwal bermain jarang cocok'),
  accept_rate: (f, pos) => (pos ? `Responsif terhadap undangan (~${Math.round(f.accept_rate * 100)}% diterima)` : `Jarang menerima undangan (~${Math.round(f.accept_rate * 100)}%)`),
  cancel_rate: (f, pos) => (pos ? 'Hampir tidak pernah membatalkan pertandingan' : 'Beberapa kali membatalkan pertandingan'),
  violations: (f, pos) => (pos ? 'Tanpa catatan pelanggaran' : `Memiliki ${f.violations} catatan pelanggaran`),
  activity: (f, pos) => (pos ? 'Aktif bertanding belakangan ini' : 'Belum aktif bertanding belakangan ini'),
  played_before: (f, pos) => (pos ? 'Pernah bertanding dengan timmu' : 'Belum pernah bertemu timmu'),
};

export function predict(f) {
  let z = model.intercept;
  const contrib = FEATURES.map((name, i) => {
    // Fitur hilang dianggap 0, sama dengan PHP (null - mean) agar skor tidak NaN.
    const c = model.coef[i] * (((f[name] ?? 0) - model.scaler.mean[i]) / (model.scaler.scale[i] || 1));
    z += c;
    return [name, c];
  });
  const p = 1 / (1 + Math.exp(-z));
  const reasons = [...contrib].sort((a, b) => b[1] - a[1]).filter(([, c]) => c > 0.05).slice(0, 3).map(([n]) => EXPLAIN[n](f, true));
  const concerns = [...contrib].sort((a, b) => a[1] - b[1]).filter(([, c]) => c < -0.15).slice(0, 2).map(([n]) => EXPLAIN[n](f, false));
  return { score: Math.round(p * 100), probability: Math.round(p * 1e4) / 1e4, reasons, concerns };
}

export function mlModelAdmin({ opponentRequests = [] }) {
  const decided = opponentRequests.filter((r) => ['accepted', 'rejected', 'expired'].includes(r.status));
  const weights = FEATURES.map((feature, i) => ({ feature, weight: model.coef[i] })).sort((a, b) => Math.abs(b.weight) - Math.abs(a.weight));
  return {
    real_labeled: decided.length, real_accepted: decided.filter((r) => r.status === 'accepted').length, active: true,
    name: model.name, version: model.version, algorithm: model.algorithm, library: model.library, trained_at: model.trained_at,
    metrics: model.metrics, comparison: model.comparison, training: model.training, weights,
  };
}
