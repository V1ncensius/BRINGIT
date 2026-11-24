<?php
// Jalankan harian untuk mengirim pengingat in-app satu hari sebelum pertandingan (FR-20).
// Aman dijalankan berulang kali: satu pengingat per tim dan pertandingan.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

date_default_timezone_set('Asia/Jakarta');
foreach (glob(__DIR__ . '/../src/Core/*.php') as $file) require_once $file;
require_once __DIR__ . '/../src/Support/Notifier.php';

$matches = Database::all(
    "SELECT m.id,m.code,m.match_date,m.match_time,m.location,m.team_a_id,m.team_b_id,
            a.team_name team_a,b.team_name team_b,s.name sport
     FROM matches m
     JOIN teams a ON a.id=m.team_a_id
     JOIN teams b ON b.id=m.team_b_id
     JOIN sport_categories s ON s.id=m.sport_category_id
     WHERE m.status='scheduled' AND m.match_date=DATE_ADD(CURDATE(), INTERVAL 1 DAY)
     ORDER BY m.id"
);

$sent = 0;
foreach ($matches as $match) {
    foreach ([
        [(int) $match['team_a_id'], $match['team_b']],
        [(int) $match['team_b_id'], $match['team_a']],
    ] as [$teamId, $opponent]) {
        $db = Database::pdo();
        $db->beginTransaction();
        try {
            $insert = Database::run(
                "INSERT IGNORE INTO match_reminders (match_id,team_id,reminder_type) VALUES (?,?,'day_before')",
                [(int) $match['id'], $teamId]
            );
            if ($insert->rowCount() === 1) {
                $message = sprintf(
                    'Pengingat: besok pertandingan %s melawan %s pukul %s di %s (%s).',
                    $match['code'],
                    $opponent,
                    substr((string) $match['match_time'], 0, 5),
                    $match['location'],
                    $match['sport']
                );
                Notifier::toTeam($teamId, $message, '/tim/pertandingan');
                $sent++;
            }
            $db->commit();
        } catch (Throwable $error) {
            if ($db->inTransaction()) $db->rollBack();
            fwrite(STDERR, "Gagal membuat pengingat untuk pertandingan {$match['code']}: {$error->getMessage()}\n");
            exit(1);
        }
    }
}

fwrite(STDOUT, "{$sent} pengingat pertandingan dibuat.\n");
