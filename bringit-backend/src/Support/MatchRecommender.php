<?php
/**
 * AI rekomendasi lawan sparring (UC-04 / FR-28).
 *
 * Memuat model Logistic Regression hasil training (ml/train.ipynb -> ml/matchmaking_model.json),
 * menghitung fitur tiap pasangan (tim pencari, kandidat), lalu memprediksi peluang undangan
 * diterima dan pertandingannya berlangsung. Peluang itu menjadi skor kecocokan 0-100 beserta
 * alasan yang diturunkan dari kontribusi tiap fitur. Fitur di sini HARUS sama dengan dataset
 * training (ml/generate_dataset.py dan bin/export_matchmaking_dataset.php).
 */
class MatchRecommender
{
    const FEATURES = ['elo_gap', 'level_diff', 'same_city', 'schedule_overlap', 'accept_rate', 'cancel_rate', 'violations', 'activity', 'played_before'];
    const LEVELS = ['Pemula' => 0, 'Menengah' => 1, 'Mahir' => 2];
    const DAY_WORDS = ['senin' => 0, 'selasa' => 1, 'rabu' => 2, 'kamis' => 3, 'jumat' => 4, "jum'at" => 4, 'sabtu' => 5, 'minggu' => 6, 'ahad' => 6];

    private static $model = false;

    /** Model aktif, atau null bila berkas tidak ada / tidak valid (pencarian kembali ke urutan ELO). */
    public static function model()
    {
        if (self::$model !== false) return self::$model;
        $path = getenv('MATCHMAKING_MODEL') ?: __DIR__ . '/../../ml/matchmaking_model.json';
        $m = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;
        $n = count(self::FEATURES);
        $valid = is_array($m) && ($m['features'] ?? null) === self::FEATURES
            && count($m['coef'] ?? []) === $n && count($m['scaler']['mean'] ?? []) === $n
            && count($m['scaler']['scale'] ?? []) === $n && is_numeric($m['intercept'] ?? null);
        return self::$model = $valid ? $m : null;
    }

    /** Ringkasan model untuk respons API (tanpa bobot). */
    public static function info()
    {
        $m = self::model();
        return $m ? ['name' => $m['name'], 'version' => $m['version'], 'algorithm' => $m['algorithm'], 'trained_at' => $m['trained_at'], 'roc_auc' => $m['metrics']['roc_auc'] ?? null] : null;
    }

    /**
     * Statistik perilaku sekumpulan tim dalam beberapa query (bukan per kandidat).
     * @return array team_id => [accept_rate, cancel_rate, violations, activity]
     */
    public static function teamStats(array $teamIds)
    {
        $ids = array_values(array_unique(array_map('intval', $teamIds)));
        $out = [];
        foreach ($ids as $id) $out[$id] = ['received' => 0, 'accepted' => 0, 'matches' => 0, 'cancelled' => 0, 'recent' => 0, 'violations' => 0];
        if (!$ids) return [];
        $ph = implode(',', array_fill(0, count($ids), '?'));
        foreach (Database::all("SELECT to_team_id t, SUM(status='accepted') acc, SUM(status IN ('accepted','rejected','expired')) dec_
            FROM opponent_requests WHERE to_team_id IN ($ph) GROUP BY to_team_id", $ids) as $r) {
            $out[(int) $r['t']]['accepted'] = (int) $r['acc'];
            $out[(int) $r['t']]['received'] = (int) $r['dec_'];
        }
        foreach (Database::all("SELECT t, COUNT(*) total, SUM(status='cancelled') cancelled,
                SUM(status<>'cancelled' AND match_date >= DATE_SUB(CURDATE(), INTERVAL 90 DAY)) recent
            FROM (SELECT team_a_id t, status, match_date FROM matches WHERE team_a_id IN ($ph)
                  UNION ALL SELECT team_b_id t, status, match_date FROM matches WHERE team_b_id IN ($ph)) x GROUP BY t", array_merge($ids, $ids)) as $r) {
            $out[(int) $r['t']]['matches'] = (int) $r['total'];
            $out[(int) $r['t']]['cancelled'] = (int) $r['cancelled'];
            $out[(int) $r['t']]['recent'] = (int) $r['recent'];
        }
        foreach (Database::all("SELECT team_id t, COUNT(*) c FROM team_violations WHERE team_id IN ($ph) GROUP BY team_id", $ids) as $r) {
            $out[(int) $r['t']]['violations'] = (int) $r['c'];
        }
        $stats = [];
        foreach ($out as $id => $s) {
            $stats[$id] = [
                'accept_rate' => ($s['accepted'] + 1) / ($s['received'] + 2),
                'cancel_rate' => $s['cancelled'] / ($s['matches'] + 2),
                'violations' => min($s['violations'], 5),
                'activity' => min($s['recent'], 10) / 10,
            ];
        }
        return $stats;
    }

    /** ID lawan yang pernah bertanding (final) dengan tim ini. */
    public static function pastOpponents($teamId)
    {
        $rows = Database::all("SELECT IF(team_a_id = ?, team_b_id, team_a_id) o FROM matches WHERE status='final' AND (team_a_id = ? OR team_b_id = ?)", [$teamId, $teamId, $teamId]);
        return array_fill_keys(array_map('intval', array_column($rows, 'o')), true);
    }

    /**
     * Hari (0=Senin..6=Minggu) dan slot waktu (0 pagi, 1 siang, 2 sore, 3 malam) dari teks jadwal bebas.
     * Harus identik dengan bringit-frontend/src/services/mock/recommender.js (diuji WF-15..).
     */
    public static function parseSchedule($text)
    {
        $t = mb_strtolower((string) $text);
        // Normalisasi ejaan: "Jum'at" -> jumat, tanda pisah, "s/d"/"s.d."/"sd" -> sampai.
        $t = preg_replace("/jum\s*'?\s*at/u", 'jumat', $t);
        $t = str_replace(['–', '—'], '-', $t);
        $t = preg_replace('/\bs\s*[\/.]\s*d\b\.?|\bsd\b/u', ' sampai ', $t);
        // Nominal uang ("Rp 150.000", "1.50 jt") bukan jam.
        $t = preg_replace('/rp\.?\s*[\d.,]+|[\d.,]+\s*(?:jt|juta|rb|ribu|k)\b/u', ' ', $t);
        // "Malam Minggu" lazimnya berarti Sabtu malam.
        $t = preg_replace('/malam\s+minggu/u', 'sabtu malam', $t);
        // "minggu" yang berarti pekan, bukan hari Minggu.
        $t = preg_replace('/\d+\s*(?:x|kali)?\s*minggu|seminggu|per\s*minggu|minggu\s+(?:ini|depan|lalu|sekali)/u', ' ', $t);

        $days = [];
        if (preg_match('/setiap hari|tiap hari|everyday|setiap saat/', $t)) $days = range(0, 6);
        if (preg_match('/akhir pekan|weekend/', $t)) $days = array_merge($days, [5, 6]);
        if (preg_match('/hari kerja|weekday/', $t)) $days = array_merge($days, range(0, 4));
        $dayRe = '(senin|selasa|rabu|kamis|jumat|sabtu|minggu|ahad)';
        // Rentang hari "Senin-Jumat", "Senin sampai Jumat", termasuk melewati akhir pekan ("Kamis-Selasa").
        if (preg_match_all("/\\b{$dayRe}\\s*(?:-|sampai|hingga)\\s*{$dayRe}\\b/u", $t, $ranges, PREG_SET_ORDER)) {
            foreach ($ranges as $r) {
                $d = self::DAY_WORDS[$r[1]];
                $to = self::DAY_WORDS[$r[2]];
                for ($i = 0; $i < 7; $i++) { $days[] = $d; if ($d === $to) break; $d = ($d + 1) % 7; }
            }
        }
        if (preg_match_all("/\\b{$dayRe}\\b/u", $t, $words)) foreach ($words[1] as $w) $days[] = self::DAY_WORDS[$w];

        $slots = [];
        foreach (['pagi' => 0, 'siang' => 1, 'sore' => 2, 'malam' => 3] as $w => $s) if (preg_match("/\\b{$w}\\b/u", $t)) $slots[] = $s;
        $slotOf = function ($h) { return $h < 11 ? 0 : ($h < 15 ? 1 : ($h < 18 ? 2 : 3)); };
        // Rentang jam "16.00-18.00": tiap jam dari mulai sampai sebelum jam selesai; lewat tengah malam berhenti di 24.
        $t = preg_replace_callback('/\b([01]?\d|2[0-3])[.:][0-5]\d\s*(?:-|sampai|hingga)\s*([01]?\d|2[0-4])[.:][0-5]\d\b/u', function ($r) use (&$slots, $slotOf) {
            $from = (int) $r[1];
            $to = (int) $r[2] <= $from ? 24 : (int) $r[2];
            for ($h = $from; $h < $to; $h++) $slots[] = $slotOf($h);
            return ' ';
        }, $t);
        if (preg_match_all('/\b([01]?\d|2[0-3])[.:][0-5]\d\b/', $t, $hh)) {
            foreach ($hh[1] as $h) $slots[] = $slotOf((int) $h);
        }
        $days = array_values(array_unique($days));
        $slots = array_values(array_unique($slots));
        sort($days);
        sort($slots);
        return ['days' => $days, 'slots' => $slots];
    }

    /** Kecocokan jadwal 0-1 (sama dengan generate_dataset.schedule_overlap); 0.2 (≈ rata-rata data latih, netral) bila jadwal tidak diketahui. */
    public static function scheduleOverlap($a, $b)
    {
        $A = self::parseSchedule($a);
        $B = self::parseSchedule($b);
        if (!$A['days'] || !$B['days']) return 0.2;
        $inter = count(array_intersect($A['days'], $B['days']));
        $union = count(array_unique(array_merge($A['days'], $B['days'])));
        $slotHit = (!$A['slots'] || !$B['slots']) ? 0.7 : (array_intersect($A['slots'], $B['slots']) ? 1.0 : 0.3);
        return round($inter / max($union, 1) * $slotHit, 4);
    }

    /** Vektor fitur sebuah pasangan. $mine/$cand = baris tabel teams; $stats = teamStats()[cand]. */
    public static function features($mine, $cand, $myElo, $candElo, array $stats, $playedBefore)
    {
        return [
            'elo_gap' => abs((int) $candElo - (int) $myElo) / 100,
            'level_diff' => abs((self::LEVELS[$mine['level']] ?? 0) - (self::LEVELS[$cand['level']] ?? 0)),
            'same_city' => (int) (mb_strtolower(trim($mine['city'])) === mb_strtolower(trim($cand['city']))),
            'schedule_overlap' => self::scheduleOverlap($mine['schedule'], $cand['schedule']),
            'accept_rate' => round($stats['accept_rate'] ?? 0.5, 4),
            'cancel_rate' => round($stats['cancel_rate'] ?? 0, 4),
            'violations' => (int) ($stats['violations'] ?? 0),
            'activity' => $stats['activity'] ?? 0,
            'played_before' => $playedBefore ? 1 : 0,
        ];
    }

    /** Prediksi: ['score' => 0-100, 'reasons' => [...], 'concerns' => [...]] atau null tanpa model. */
    public static function predict(array $f)
    {
        $m = self::model();
        if (!$m) return null;
        $z = (float) $m['intercept'];
        $contrib = [];
        foreach (self::FEATURES as $i => $name) {
            $scale = (float) $m['scaler']['scale'][$i] ?: 1.0;
            $contrib[$name] = (float) $m['coef'][$i] * (($f[$name] - (float) $m['scaler']['mean'][$i]) / $scale);
            $z += $contrib[$name];
        }
        $p = 1 / (1 + exp(-$z));
        arsort($contrib);
        $reasons = $concerns = [];
        foreach ($contrib as $name => $c) if ($c > 0.05 && count($reasons) < 3) $reasons[] = self::explain($name, $f, true);
        asort($contrib);
        foreach ($contrib as $name => $c) if ($c < -0.15 && count($concerns) < 2) $concerns[] = self::explain($name, $f, false);
        return ['score' => (int) round($p * 100), 'probability' => round($p, 4), 'reasons' => $reasons, 'concerns' => $concerns];
    }

    private static function explain($name, array $f, $positive)
    {
        switch ($name) {
            case 'elo_gap':
                $gap = (int) round($f['elo_gap'] * 100);
                return $positive ? "ELO setara (selisih {$gap} poin)" : "Selisih ELO cukup jauh ({$gap} poin)";
            case 'level_diff': return $positive ? 'Level permainan sama' : 'Level permainan berbeda';
            case 'same_city': return $positive ? 'Berada di kota yang sama' : 'Berbeda kota';
            case 'schedule_overlap': return $positive ? 'Jadwal bermain cocok' : 'Jadwal bermain jarang cocok';
            case 'accept_rate':
                $pct = (int) round($f['accept_rate'] * 100);
                return $positive ? "Responsif terhadap undangan (~{$pct}% diterima)" : "Jarang menerima undangan (~{$pct}%)";
            case 'cancel_rate': return $positive ? 'Hampir tidak pernah membatalkan pertandingan' : 'Beberapa kali membatalkan pertandingan';
            case 'violations': return $positive ? 'Tanpa catatan pelanggaran' : "Memiliki {$f['violations']} catatan pelanggaran";
            case 'activity': return $positive ? 'Aktif bertanding belakangan ini' : 'Belum aktif bertanding belakangan ini';
            case 'played_before': return $positive ? 'Pernah bertanding dengan timmu' : 'Belum pernah bertemu timmu';
        }
        return $name;
    }
}
