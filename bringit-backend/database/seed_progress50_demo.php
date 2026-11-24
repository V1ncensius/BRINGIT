<?php
// Seed idempoten untuk demo UC-12, UC-15, UC-18, dan UC-19.
// Tidak menghapus atau mengubah data yang sudah ada.
error_reporting(E_ALL & ~E_DEPRECATED);
date_default_timezone_set('Asia/Jakarta');
require __DIR__ . '/../src/Core/Database.php';

function demoUser($name, $email, $role, $status = 'verified')
{
    $u = Database::one('SELECT id,role FROM users WHERE LOWER(email)=LOWER(?)', [$email]);
    if ($u) {
        if ($u['role'] !== $role) throw new RuntimeException("Email {$email} sudah dipakai untuk peran lain.");
        return (int) $u['id'];
    }
    Database::run(
        'INSERT INTO users (name,email,password,phone,role,status) VALUES (?,?,?,\'\',?,?)',
        [$name, $email, password_hash('bringit123', PASSWORD_DEFAULT), $role, $status]
    );
    return Database::lastId();
}

function demoTeam($userId, $name, $status, $verified)
{
    $t = Database::one('SELECT id FROM teams WHERE user_id=?', [$userId]);
    if ($t) return (int) $t['id'];
    Database::run(
        "INSERT INTO teams (user_id,team_name,city,area,level,players,venue,schedule,about,primary_sport_id,verified,joined)
         VALUES (?,?, 'Bandung','Demo','Menengah',10,'GOR Demo','Sabtu 19.00','Tim untuk demo progres 50%',1,?,CURDATE())",
        [$userId, $name, $verified]
    );
    $teamId = Database::lastId();
    Database::run('INSERT IGNORE INTO team_sports (team_id,sport_category_id) VALUES (?,1)', [$teamId]);
    Database::run('INSERT IGNORE INTO elo_ratings (team_id,sport_category_id,rating,updated_at) VALUES (?,1,1000,CURDATE())', [$teamId]);
    return $teamId;
}

$pdo = Database::pdo();
$pdo->beginTransaction();
try {
    // Admin login for local demos. The separate seed is also safe to rerun.
    $adminId = demoUser('Nadia Admin', 'admin@bringit.test', 'admin');
    Database::run("UPDATE users SET status='verified' WHERE id=? AND role='admin'", [$adminId]);

    $refereeId = demoUser('Raka Saputra', 'demo.wasit@bringit.test', 'referee', 'pending');
    Database::run(
        "INSERT IGNORE INTO provider_profiles
         (user_id,service_type,city,rate,specialization,license,experience_years,duration,bio,verification_status)
         VALUES (?,'referee','Bandung',350000,?,'Lisensi futsal level 2',5,'60 menit / pertandingan','Wasit demo untuk verifikasi UC-12.','pending')",
        [$refereeId, '["Futsal","Mini Soccer"]']
    );

    $photographerId = demoUser('Naufal Akbar', 'demo.fotografer@bringit.test', 'photographer', 'pending');
    Database::run(
        "INSERT IGNORE INTO provider_profiles
         (user_id,service_type,city,rate,specialization,package_description,delivery,portfolio,bio,verification_status)
         VALUES (?,'photographer','Bandung',450000,'[\"Futsal\",\"Basket\"]','60 menit · 50 foto edit','3 hari setelah pertandingan','https://example.test/portofolio','Fotografer demo untuk verifikasi UC-15.','pending')",
        [$photographerId]
    );

    $pendingTeamUser = demoUser('Cimahi Rangers', 'demo.tim.pending@bringit.test', 'team', 'pending');
    demoTeam($pendingTeamUser, 'Cimahi Rangers Demo', 'pending', 0);

    $teamAUser = demoUser('Dina Demo', 'demo.tim.a@bringit.test', 'team');
    $teamBUser = demoUser('Bima Demo', 'demo.tim.b@bringit.test', 'team');
    $teamA = demoTeam($teamAUser, 'Demo United', 'verified', 1);
    $teamB = demoTeam($teamBUser, 'Demo Athletic', 'verified', 1);

    Database::run(
        "INSERT IGNORE INTO content_reports (code,title,reason,excerpt,reporter_label,priority,status)
         VALUES ('MD-050','Ulasan pertandingan dilaporkan','Bahasa tidak pantas','Komentar contoh untuk demonstrasi moderasi konten.','Citra FC','high','open')"
    );

    $match = Database::one('SELECT id FROM matches WHERE code=?', ['SP-DEMO50']);
    if (!$match) {
        Database::run(
            "INSERT INTO matches (code,team_a_id,team_b_id,sport_category_id,level,match_date,match_time,duration,location,status)
             VALUES ('SP-DEMO50',?,?,1,'Menengah',DATE_SUB(CURDATE(),INTERVAL 2 DAY),'19.00',60,'GOR Demo','disputed')",
            [$teamA, $teamB]
        );
        $matchId = Database::lastId();
        Database::run(
            "INSERT INTO match_results (match_id,status,report_a_score_a,report_a_score_b,report_a_note,report_a_at,
             report_b_score_a,report_b_score_b,report_b_note,report_b_at) VALUES (?,'disputed',3,2,'Laporan tim A',NOW(),2,2,'Laporan tim B',NOW())",
            [$matchId]
        );
        Database::run(
            "INSERT IGNORE INTO disputes (code,match_id,description,status) VALUES ('DP-050',?,'Skor demo berbeda antara kedua tim.','open')",
            [$matchId]
        );
    } else {
        $matchId = (int) $match['id'];
    }

    $transactions = [
        ['TX-DEMO-501','referee','JS-DEMO-501',$teamA,'Demo United',367500,'QRIS','held'],
        ['TX-DEMO-502','subscription','Premium Bulanan',$teamB,'Demo Athletic',49000,'Virtual Account BCA','success'],
        ['TX-DEMO-503','photographer','JS-DEMO-503',$teamB,'Demo Athletic',472500,'GoPay','done'],
        ['TX-DEMO-504','subscription','Premium Musiman',$teamA,'Demo United',129000,'QRIS','failed'],
    ];
    foreach ($transactions as $tx) {
        Database::run(
            'INSERT IGNORE INTO payments (code,booking_type,booking_code,team_id,user_label,amount,method,status) VALUES (?,?,?,?,?,?,?,?)',
            $tx
        );
    }

    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}

echo "Seed demo progres 50% selesai.\n";
echo "Admin: admin@bringit.test / bringit123\n";
echo "Penyedia pending: demo.wasit@bringit.test dan demo.fotografer@bringit.test / bringit123\n";
echo "Tim pending: demo.tim.pending@bringit.test / bringit123\n";
echo "Sengketa contoh: SP-DEMO50 / DP-050; laporan moderasi: MD-050.\n";
