<?php
// SRS workflow deadlines: expire invitations, settle silent score reports, and cancel unanswered bookings.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
date_default_timezone_set('Asia/Jakarta');
foreach (glob(__DIR__ . '/../src/Core/*.php') as $file) require_once $file;
foreach (glob(__DIR__ . '/../src/Support/*.php') as $file) require_once $file;
foreach (glob(__DIR__ . '/../src/Controllers/*.php') as $file) require_once $file;

$dryRun = in_array('--dry-run', $argv, true);
$limit = 200;
$counts = ['requests' => 0, 'results_finalized' => 0, 'disputes_opened' => 0, 'bookings_cancelled' => 0];
$age = WorkflowDeadlines::OPPONENT_REQUEST_DAYS;
$rows = Database::all("SELECT id FROM opponent_requests WHERE status='pending' AND created_at < DATE_SUB(NOW(), INTERVAL {$age} DAY) ORDER BY id LIMIT {$limit}");
$counts['requests'] = count($rows);
$age = WorkflowDeadlines::PROVIDER_RESPONSE_HOURS;
$bookingRows = Database::all("SELECT id FROM service_bookings WHERE status='pending' AND created_at < DATE_SUB(NOW(), INTERVAL {$age} HOUR) ORDER BY id LIMIT {$limit}");
$counts['bookings_cancelled'] = count($bookingRows);
$hours = WorkflowDeadlines::RESULT_CONFIRMATION_HOURS;
$resultRows = Database::all("SELECT m.id,r.report_a_score_a,r.report_a_score_b,r.report_b_score_a,r.report_b_score_b,
    r.report_a_at,r.report_b_at,r.auto_finalized,m.team_a_id,m.team_b_id,m.code
    FROM matches m JOIN match_results r ON r.match_id=m.id
    WHERE m.status='result_pending' AND r.status='pending'
      AND ((r.report_a_at IS NOT NULL AND r.report_a_at < DATE_SUB(NOW(), INTERVAL {$hours} HOUR))
        OR (r.report_b_at IS NOT NULL AND r.report_b_at < DATE_SUB(NOW(), INTERVAL {$hours} HOUR)))
    ORDER BY m.id LIMIT {$limit}");
$counts['results_finalized'] = count(array_filter($resultRows, fn($r) =>
    !empty($r['report_a_at']) && !empty($r['report_b_at'])
        ? ((int)$r['report_a_score_a'] === (int)$r['report_b_score_a'] && (int)$r['report_a_score_b'] === (int)$r['report_b_score_b'])
        : true
));
$counts['disputes_opened'] = count(array_filter($resultRows, fn($r) =>
    !empty($r['report_a_at']) && !empty($r['report_b_at'])
        && ((int)$r['report_a_score_a'] !== (int)$r['report_b_score_a'] || (int)$r['report_a_score_b'] !== (int)$r['report_b_score_b'])
));

if (!$dryRun) {
    foreach ($rows as $item) {
        $db = Database::pdo(); $db->beginTransaction();
        try {
            $r = Database::one("SELECT * FROM opponent_requests WHERE id=? FOR UPDATE", [(int)$item['id']]);
            if (!$r || $r['status'] !== 'pending' || strtotime($r['created_at']) >= strtotime('-'.WorkflowDeadlines::OPPONENT_REQUEST_DAYS.' days')) { $db->commit(); continue; }
            Database::run("UPDATE opponent_requests SET status='expired' WHERE id=?", [$r['id']]);
            Notifier::toTeam($r['from_team_id'], 'Undangan sparring kedaluwarsa karena belum mendapat tanggapan dalam 7 hari.', '/tim/cari-lawan?tab=terkirim');
            Notifier::toTeam($r['to_team_id'], 'Undangan sparring telah kedaluwarsa.', '/tim/cari-lawan?tab=masuk');
            $db->commit();
        } catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); fwrite(STDERR, "Undangan {$item['id']}: {$e->getMessage()}\n"); }
    }
    foreach ($resultRows as $item) {
        $db = Database::pdo(); $db->beginTransaction();
        try {
            $m = Database::one('SELECT * FROM matches WHERE id=? FOR UPDATE', [(int)$item['id']]);
            $r = Database::one('SELECT * FROM match_results WHERE match_id=? FOR UPDATE', [(int)$item['id']]);
            if (!$m || !$r || $m['status'] !== 'result_pending' || $r['status'] !== 'pending' || (int)$r['auto_finalized']) { $db->commit(); continue; }
            $aOld = $r['report_a_at'] && strtotime($r['report_a_at']) < strtotime('-'.WorkflowDeadlines::RESULT_CONFIRMATION_HOURS.' hours');
            $bOld = $r['report_b_at'] && strtotime($r['report_b_at']) < strtotime('-'.WorkflowDeadlines::RESULT_CONFIRMATION_HOURS.' hours');
            if (!$aOld && !$bOld) { $db->commit(); continue; }
            $hasA = $r['report_a_score_a'] !== null; $hasB = $r['report_b_score_a'] !== null;
            $conflict = $hasA && $hasB && ((int)$r['report_a_score_a'] !== (int)$r['report_b_score_a'] || (int)$r['report_a_score_b'] !== (int)$r['report_b_score_b']);
            if ($conflict) {
                $open = Database::one("SELECT id FROM disputes WHERE match_id=? AND status='open'", [$m['id']]);
                if (!$open) {
                    $code = 'DP-' . strtoupper(bin2hex(random_bytes(5)));
                    Database::run("INSERT INTO disputes (code,match_id,description,status) VALUES (?,?,?,'open')", [$code,$m['id'],'Sengketa otomatis: laporan skor kedua tim berbeda dan tidak dikonfirmasi dalam 48 jam.']);
                }
                Database::run("UPDATE matches SET status='disputed' WHERE id=?", [$m['id']]);
                Database::run("UPDATE match_results SET status='disputed' WHERE match_id=?", [$m['id']]);
                foreach (Database::all("SELECT id FROM users WHERE role='admin' AND status='verified'") as $admin) Notifier::toUser($admin['id'], "Sengketa otomatis untuk pertandingan {$m['code']} memerlukan keputusan.", '/admin?tab=sengketa');
                Notifier::toTeam($m['team_a_id'], 'Laporan skor berbeda; pertandingan diteruskan ke admin sebagai sengketa.', '/tim/pertandingan');
                Notifier::toTeam($m['team_b_id'], 'Laporan skor berbeda; pertandingan diteruskan ke admin sebagai sengketa.', '/tim/pertandingan');
                $db->commit(); continue;
            }
            if (!$hasA && !$hasB) { $db->commit(); continue; }
            $scoreA = $hasA ? (int)$r['report_a_score_a'] : (int)$r['report_b_score_a'];
            $scoreB = $hasA ? (int)$r['report_a_score_b'] : (int)$r['report_b_score_b'];
            Database::run("UPDATE match_results SET score_a=?,score_b=?,status='final',auto_finalized=1 WHERE match_id=?", [$scoreA,$scoreB,$m['id']]);
            Database::run("UPDATE matches SET status='final' WHERE id=?", [$m['id']]);
            CommerceController::applyElo($m['id']);
            Notifier::toTeam($m['team_a_id'], "Hasil {$m['code']} resmi otomatis dikunci setelah 48 jam tanpa keberatan.", '/tim/pertandingan?tab=riwayat');
            Notifier::toTeam($m['team_b_id'], "Hasil {$m['code']} resmi otomatis dikunci setelah 48 jam tanpa keberatan.", '/tim/pertandingan?tab=riwayat');
            $db->commit();
        } catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); fwrite(STDERR, "Hasil pertandingan {$item['id']}: {$e->getMessage()}\n"); }
    }
    foreach ($bookingRows as $item) {
        $db = Database::pdo(); $db->beginTransaction();
        try {
            $bookingHint = Database::one('SELECT payment_id FROM service_bookings WHERE id=?', [(int)$item['id']]);
            if (!$bookingHint) { $db->commit(); continue; }
            $payment = $bookingHint['payment_id'] ? Database::one('SELECT * FROM payments WHERE id=? FOR UPDATE', [$bookingHint['payment_id']]) : null;
            $b = Database::one("SELECT * FROM service_bookings WHERE id=? FOR UPDATE", [(int)$item['id']]);
            if (!$b || $b['status'] !== 'pending' || strtotime($b['created_at']) >= strtotime('-'.WorkflowDeadlines::PROVIDER_RESPONSE_HOURS.' hours')) { $db->commit(); continue; }
            $reversal = CommerceController::reverseBookingPayment($payment, 'Penyedia tidak merespons dalam 24 jam');
            Database::run("UPDATE service_bookings SET status='cancelled' WHERE id=?", [$b['id']]);
            Database::run('UPDATE provider_slots SET booking_id=NULL WHERE booking_id=?', [$b['id']]);
            Notifier::toTeam($b['team_id'], "Pesanan {$b['code']} dibatalkan otomatis karena belum direspons dalam 24 jam. Status dana: {$reversal['status']}.", '/tim/jasa?tab=pesanan');
            $provider = Database::one('SELECT user_id FROM provider_profiles WHERE id=?', [$b['provider_id']]);
            if ($provider) Notifier::toUser($provider['user_id'], "Pesanan {$b['code']} kedaluwarsa karena belum direspons.", '/penyedia?tab=pesanan');
            $db->commit();
        } catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); fwrite(STDERR, "Booking {$item['id']} ditunda untuk dicoba ulang: {$e->getMessage()}\n"); }
    }
}

// UC-07/09/10: rekonsiliasi transaksi Midtrans yang masih pending (webhook gagal / halaman ditutup).
$counts['payments'] = CommerceController::reconcilePendingPayments($limit, $dryRun);

fwrite(STDOUT, ($dryRun ? '[DRY RUN] ' : '') . json_encode($counts, JSON_UNESCAPED_UNICODE) . "\n");
