<?php
// FR-28: ekspor riwayat undangan sparring nyata sebagai data latih model AI rekomendasi lawan.
// Fitur dihitung oleh MatchRecommender (sama dengan saat inferensi). Label 1 = undangan diterima
// dan pertandingannya tidak dibatalkan; 0 = ditolak, kedaluwarsa, atau pertandingan batal.
// Catatan: statistik perilaku memakai kondisi saat ekspor, bukan saat undangan dikirim.
//   php bin/export_matchmaking_dataset.php                 -> ../ml/data/real.csv (bila folder ada) atau stdout
//   php bin/export_matchmaking_dataset.php path/real.csv
//   php bin/export_matchmaking_dataset.php -               -> stdout
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
date_default_timezone_set('Asia/Jakarta');
foreach (glob(__DIR__ . '/../src/Core/*.php') as $file) require_once $file;
foreach (glob(__DIR__ . '/../src/Support/*.php') as $file) require_once $file;

$default = __DIR__ . '/../../ml/data';
$target = $argv[1] ?? (is_dir($default) ? $default . '/real.csv' : '-');
$rows = Database::all("SELECT r.id, r.from_team_id, r.to_team_id, r.sport_category_id, r.status, m.status match_status
    FROM opponent_requests r LEFT JOIN matches m ON m.request_id = r.id
    WHERE r.status IN ('accepted','rejected','expired') ORDER BY r.id");

$teams = [];
foreach (Database::all('SELECT * FROM teams') as $t) $teams[(int) $t['id']] = $t;
$stats = MatchRecommender::teamStats(array_keys($teams));
$out = $target === '-' ? STDOUT : fopen($target, 'w');
if (!$out) { fwrite(STDERR, "Berkas {$target} tidak dapat ditulis.\n"); exit(1); }
fputcsv($out, array_merge(MatchRecommender::FEATURES, ['label']), ',', '"', '');
$written = 0;
$pastCache = [];
foreach ($rows as $r) {
    $from = $teams[(int) $r['from_team_id']] ?? null;
    $to = $teams[(int) $r['to_team_id']] ?? null;
    if (!$from || !$to) continue;
    $pastCache[$from['id']] ??= MatchRecommender::pastOpponents($from['id']);
    $sid = (int) $r['sport_category_id'];
    $f = MatchRecommender::features($from, $to, P::elo($from['id'], $sid), P::elo($to['id'], $sid), $stats[(int) $to['id']] ?? [], isset($pastCache[$from['id']][(int) $to['id']]));
    $label = (int) ($r['status'] === 'accepted' && $r['match_status'] !== null && $r['match_status'] !== 'cancelled');
    fputcsv($out, array_merge(array_values($f), [$label]), ',', '"', '');
    $written++;
}
if ($out !== STDOUT) fclose($out);
fwrite(STDERR, "{$written} baris data nyata diekspor" . ($target === '-' ? '' : " ke {$target}") . ".\n");
