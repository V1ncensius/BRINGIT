<?php
// Operasi administrasi UC-18/19 (FR-21..FR-26).
class AdminController
{
    private static function user()
    {
        $u = Auth::require(false);
        if ($u['role'] !== 'admin' || $u['status'] !== 'verified') Http::fail(403, 'Khusus admin.');
        return $u;
    }

    public static function summary()
    {
        self::user();
        $pending = Database::one("SELECT COUNT(*) total FROM users WHERE status='pending'");
        $breakdown = Database::one("SELECT
            SUM(role='team') team, SUM(role='referee') referee, SUM(role='photographer') photographer
            FROM users WHERE status='pending'");
        $reports = Database::one("SELECT COUNT(*) total, SUM(priority='high') AS `high_priority` FROM content_reports WHERE status='open'");
        $disputes = Database::one("SELECT COUNT(*) total FROM disputes WHERE status='open'");
        $volume = Database::one("SELECT COALESCE(SUM(amount),0) total FROM payments
            WHERE DATE_FORMAT(created_at,'%Y-%m')=DATE_FORMAT(CURDATE(),'%Y-%m')
              AND status NOT IN ('failed','pending','refunded')");
        return [
            'pending_count' => (int) $pending['total'],
            'pending_breakdown' => [
                'team' => (int) ($breakdown['team'] ?? 0),
                'referee' => (int) ($breakdown['referee'] ?? 0),
                'photographer' => (int) ($breakdown['photographer'] ?? 0),
            ],
            'report_count' => (int) $reports['total'],
            'high_priority' => (int) ($reports['high_priority'] ?? 0),
            'dispute_count' => (int) $disputes['total'],
            'volume_month' => (int) $volume['total'],
        ];
    }

    public static function verifications()
    {
        self::user();
        $rows = Database::all(
            "SELECT u.id,u.name person,u.email,u.role,u.email_verified,u.created_at,u.verification_note,
                    t.team_name,t.city team_city,p.city provider_city,p.license,p.portfolio,d.file_name document_file_name
             FROM users u
             LEFT JOIN teams t ON t.user_id=u.id
             LEFT JOIN provider_profiles p ON p.user_id=u.id
             LEFT JOIN provider_documents d ON d.user_id=u.id
             WHERE u.status='pending' ORDER BY u.created_at ASC,u.id ASC"
        );
        return array_map(function ($u) {
            $isTeam = $u['role'] === 'team';
            $files = [];
            $requirements = [];
            if (in_array($u['role'], ['referee','photographer'], true)) {
                $profile = Database::one('SELECT id,specialization,portfolio FROM provider_profiles WHERE user_id=?', [(int) $u['id']]);
                $files = Database::all('SELECT f.id,f.file_kind,f.sport_category_id,s.name sport_name,f.file_name,f.file_size,f.created_at FROM provider_verification_files f LEFT JOIN sport_categories s ON s.id=f.sport_category_id WHERE f.user_id=? ORDER BY f.file_kind,s.name', [(int) $u['id']]);
                if ($u['role'] === 'referee') {
                    $selected = json_decode($profile['specialization'] ?? '[]', true);
                    if (!is_array($selected)) $selected = [];
                    $uploaded = array_column(array_filter($files, fn($f) => $f['file_kind'] === 'referee_certificate'), 'sport_name');
                    $requirements = array_map(fn($sport) => ['sport' => $sport,'submitted' => in_array($sport, $uploaded, true)], $selected);
                } else {
                    $requirements = [['sport' => null,'submitted' => (bool) array_filter($files, fn($f) => $f['file_kind'] === 'photographer_portfolio')]];
                }
            }
            $legacyDocument = (bool) $u['document_file_name'];
            $document = $isTeam ? 'Identitas kapten' : ($u['role'] === 'referee' ? ($u['license'] ?: 'Sertifikat per cabang') : ($u['portfolio'] ?: 'Portofolio fotografer'));
            return [
                'id' => (int) $u['id'],
                'name' => $isTeam && $u['team_name'] ? $u['team_name'] : $u['person'],
                'person' => $u['person'],
                'email' => $u['email'],
                'role' => $u['role'],
                'email_verified' => (bool) $u['email_verified'],
                'document' => $document,
                'document_file' => (bool) $files || $legacyDocument,
                'document_file_name' => $u['document_file_name'],
                'verification_files' => $files,
                'verification_requirements' => $requirements,
                'note' => (string) ($u['verification_note'] ?? ''),
                'city' => $isTeam ? ($u['team_city'] ?: '-') : ($u['provider_city'] ?: '-'),
                'created_at' => $u['created_at'],
            ];
        }, $rows);
    }

    public static function verify($params)
    {
        $admin = self::user();
        $body = Http::body();
        $target = Database::one('SELECT id,role,status,email_verified FROM users WHERE id=?', [(int) $params['id']]);
        if (!$target) Http::fail(404, 'Akun tidak ditemukan.');
        if ($target['status'] !== 'pending') Http::fail(409, 'Akun ini sudah ditinjau.');
        if (!in_array($target['role'], ['team','referee','photographer'], true)) Http::fail(422, 'Peran akun tidak dapat diverifikasi.');
        $action = (string) ($body['action'] ?? '');
        // UC-12/15/18: data belum cukup -> minta pengguna melengkapi, status tetap menunggu verifikasi.
        if ($action === 'request_info') {
            $note = trim(is_string($body['reason'] ?? null) ? $body['reason'] : '');
            if ($note === '') Http::fail(422, 'Tuliskan data yang perlu dilengkapi.', ['reason' => 'Tuliskan data yang perlu dilengkapi.']);
            $note = mb_substr($note, 0, 500);
            Database::run('UPDATE users SET verification_note=? WHERE id=?', [$note, $target['id']]);
            if ($target['role'] !== 'team') Database::run('UPDATE provider_profiles SET verification_note=? WHERE user_id=?', [$note, $target['id']]);
            Notifier::toUser($target['id'], 'Admin meminta data tambahan untuk verifikasi: ' . mb_substr($note, 0, 150), $target['role'] === 'team' ? '/tim/profil' : '/penyedia/profil');
            return ['message' => 'Permintaan kelengkapan data dikirim ke pengguna.', 'admin_id' => (int) $admin['id']];
        }
        $approve = $action === 'approve';
        if (!$approve && $action !== 'reject') Http::fail(422, 'Aksi verifikasi tidak dikenal.');
        if ($approve && !(int) $target['email_verified']) Http::fail(409, 'Email akun belum diverifikasi oleh pemiliknya.');
        if ($approve && $target['role'] === 'referee') {
            $profile = Database::one('SELECT specialization FROM provider_profiles WHERE user_id=?', [$target['id']]);
            $selected = json_decode($profile['specialization'] ?? '[]', true);
            if (!is_array($selected) || !$selected) Http::fail(409, 'Wasit belum memilih cabang olahraga spesialisasi.');
            $uploaded = Database::all("SELECT s.name FROM provider_verification_files f JOIN sport_categories s ON s.id=f.sport_category_id WHERE f.user_id=? AND f.file_kind='referee_certificate'", [$target['id']]);
            $uploadedNames = array_column($uploaded, 'name');
            $missing = array_values(array_diff($selected, $uploadedNames));
            if ($missing) Http::fail(409, 'Sertifikat belum tersedia untuk semua cabang spesialisasi.', ['missing_sports' => $missing]);
        }
        if ($approve && $target['role'] === 'photographer' && !Database::one("SELECT id FROM provider_verification_files WHERE user_id=? AND file_kind='photographer_portfolio'", [$target['id']])) {
            Http::fail(409, 'Portofolio fotografer belum diunggah.');
        }
        $reason = trim(is_string($body['reason'] ?? null) ? $body['reason'] : '');
        if (!$approve && $reason === '') Http::fail(422, 'Alasan penolakan wajib diisi.', ['reason' => 'Tuliskan alasan penolakan.']);
        $status = $approve ? 'verified' : 'rejected';
        Database::run('UPDATE users SET status=?,verification_note=? WHERE id=?', [$status, $approve ? '' : mb_substr($reason, 0, 500), $target['id']]);
        if ($target['role'] === 'team') {
            Database::run('UPDATE teams SET verified=? WHERE user_id=?', [$approve ? 1 : 0, $target['id']]);
        } else {
            Database::run('UPDATE provider_profiles SET verification_status=?, verification_note=? WHERE user_id=?', [$status, $approve ? '' : $reason, $target['id']]);
        }
        $link = $target['role'] === 'team' ? '/tim/profil' : '/penyedia/profil';
        Notifier::toUser($target['id'], $approve ? 'Akun Anda telah diverifikasi. Selamat bergabung di BRINGIT!' : "Verifikasi ditolak: {$reason}", $link);
        return ['message' => $approve ? 'Akun diverifikasi.' : 'Verifikasi ditolak dan alasan dikirim ke pengguna.', 'admin_id' => (int) $admin['id']];
    }

    public static function verificationDocument($params)
    {
        self::user();
        $document = Database::one('SELECT d.file_name,d.mime_type,d.file_size,d.file_data FROM provider_documents d JOIN users u ON u.id=d.user_id WHERE d.user_id=? AND u.role IN (\'referee\',\'photographer\')', [(int) $params['id']]);
        if (!$document) Http::fail(404, 'Dokumen verifikasi tidak ditemukan.');
        if (!in_array($document['mime_type'], ['application/pdf','image/jpeg','image/png'], true)) Http::fail(415, 'Jenis dokumen tidak didukung.');
        header('Content-Type: ' . $document['mime_type']);
        header('Content-Length: ' . (int) $document['file_size']);
        header('Content-Disposition: attachment; filename="' . str_replace('"', '', $document['file_name']) . '"');
        header('Cache-Control: no-store, private');
        header('X-Content-Type-Options: nosniff');
        header("Content-Security-Policy: sandbox");
        echo $document['file_data'];
        exit;
    }

    public static function verificationFile($params)
    {
        self::user();
        $file = Database::one('SELECT f.file_name,f.mime_type,f.file_size,f.file_data FROM provider_verification_files f JOIN users u ON u.id=f.user_id WHERE f.id=? AND u.role IN (\'referee\',\'photographer\')', [(int) $params['id']]);
        if (!$file) Http::fail(404, 'Berkas verifikasi tidak ditemukan.');
        if (!in_array($file['mime_type'], ['application/pdf','image/jpeg','image/png'], true)) Http::fail(415, 'Jenis berkas tidak didukung.');
        header('Content-Type: ' . $file['mime_type']);
        header('Content-Length: ' . (int) $file['file_size']);
        header('Content-Disposition: attachment; filename="' . str_replace('"', '', $file['file_name']) . '"');
        header('Cache-Control: no-store, private');
        header('X-Content-Type-Options: nosniff');
        header('Content-Security-Policy: sandbox');
        echo $file['file_data'];
        exit;
    }

    public static function privacyRequests()
    {
        self::user();
        return Database::all("SELECT r.id,r.code,r.user_id,r.request_type,r.status,r.requested_at,r.updated_at,r.admin_note,u.name,u.email,u.role FROM privacy_requests r JOIN users u ON u.id=r.user_id WHERE r.request_type='deletion' AND r.status IN ('received','reviewing') ORDER BY r.requested_at ASC");
    }

    public static function reviewPrivacyRequest($params)
    {
        $admin = self::user();
        $body = Http::body();
        $action = (string) ($body['action'] ?? '');
        if (!in_array($action, ['review','approve','reject'], true)) Http::fail(422, 'Aksi permintaan privasi tidak dikenal.');
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $request = Database::one("SELECT * FROM privacy_requests WHERE id=? AND request_type='deletion' AND status IN ('received','reviewing') FOR UPDATE", [(int) $params['id']]);
            if (!$request) Http::fail(404, 'Permintaan penghapusan terbuka tidak ditemukan.');
            $account = Database::one('SELECT * FROM users WHERE id=? FOR UPDATE', [(int) $request['user_id']]);
            if (!$account || $account['status'] === 'deleted') Http::fail(409, 'Akun sudah dihapus atau tidak tersedia.');
            if ($action === 'review') {
                Database::run("UPDATE privacy_requests SET status='reviewing',admin_note=? WHERE id=?", [trim((string) ($body['note'] ?? '')),$request['id']]);
                Notifier::toUser($account['id'], 'Permintaan penghapusan akun sedang ditinjau admin.', '/akun/privasi');
                $pdo->commit();
                return ['message' => 'Permintaan ditandai sedang ditinjau.'];
            }
            if ($action === 'reject') {
                $reason = trim((string) ($body['reason'] ?? ''));
                if ($reason === '') Http::fail(422, 'Alasan penolakan wajib diisi.', ['reason' => 'Tuliskan alasan.']);
                Database::run("UPDATE privacy_requests SET status='rejected',admin_note=?,completed_at=NOW() WHERE id=?", [$reason,$request['id']]);
                Notifier::toUser($account['id'], 'Permintaan penghapusan ditolak setelah ditinjau: ' . mb_substr($reason, 0, 150), '/akun/privasi');
                $pdo->commit();
                return ['message' => 'Permintaan penghapusan ditolak dan pemilik akun diberi tahu.'];
            }

            $userId = (int) $account['id'];
            if (in_array($account['role'], ['referee','photographer'], true)) {
                $provider = Database::one('SELECT id FROM provider_profiles WHERE user_id=?', [$userId]);
                if ($provider) {
                    $activeBooking = Database::one("SELECT code FROM service_bookings WHERE provider_id=? AND status IN ('awaiting_payment','pending','accepted') LIMIT 1", [(int) $provider['id']]);
                    if ($activeBooking) Http::fail(409, 'Selesaikan atau batalkan pesanan aktif sebelum penghapusan akun.', ['booking_code' => $activeBooking['code']]);
                }
            }
            if ($account['role'] === 'team') {
                $team = Database::one('SELECT id FROM teams WHERE user_id=?', [$userId]);
                if ($team) {
                    $activeBooking = Database::one("SELECT code FROM service_bookings WHERE team_id=? AND status IN ('awaiting_payment','pending','accepted') LIMIT 1", [(int) $team['id']]);
                    if ($activeBooking) Http::fail(409, 'Selesaikan atau batalkan pesanan aktif sebelum penghapusan akun.', ['booking_code' => $activeBooking['code']]);
                    $openDispute = Database::one("SELECT d.code FROM disputes d JOIN matches m ON m.id=d.match_id WHERE d.status='open' AND (m.team_a_id=? OR m.team_b_id=?) LIMIT 1", [(int) $team['id'],(int) $team['id']]);
                    if ($openDispute) Http::fail(409, 'Selesaikan sengketa pertandingan sebelum penghapusan akun.', ['dispute_code' => $openDispute['code']]);
                    Database::run('DELETE FROM team_players WHERE team_id=?', [(int) $team['id']]);
                    Database::run("UPDATE service_reviews SET comment='[Ulasan dihapus oleh pengguna]' WHERE team_id=?", [(int) $team['id']]);
                    Database::run('UPDATE teams SET team_name=?,logo=NULL,area=\'\',venue=\'\',schedule=\'\',about=\'\' WHERE id=?', ['Tim dihapus #' . $team['id'],(int) $team['id']]);
                }
            }
            if (in_array($account['role'], ['referee','photographer'], true)) {
                Database::run('DELETE FROM provider_documents WHERE user_id=?', [$userId]);
                Database::run('DELETE FROM provider_verification_files WHERE user_id=?', [$userId]);
                Database::run("UPDATE provider_profiles SET rate=0,license='',experience_years=0,package_description='',delivery='',portfolio='',bio='',verification_status='rejected',verification_note='Akun dihapus' WHERE user_id=?", [$userId]);
            }
            if ($account['role'] === 'team') {
                $teamForLedger = Database::one('SELECT id FROM teams WHERE user_id=?', [$userId]);
                if ($teamForLedger) Database::run('UPDATE payments SET user_label=? WHERE team_id=?', ['Akun dihapus #' . $userId,(int) $teamForLedger['id']]);
            } elseif (in_array($account['role'], ['referee','photographer'], true)) {
                $providerForLedger = Database::one('SELECT id FROM provider_profiles WHERE user_id=?', [$userId]);
                if ($providerForLedger) Database::run('UPDATE payments p JOIN service_bookings b ON b.code=p.booking_code SET p.user_label=? WHERE b.provider_id=?', ['Akun dihapus #' . $userId,(int) $providerForLedger['id']]);
            }
            Database::run('DELETE FROM notifications WHERE user_id=?', [$userId]);
            Database::run('DELETE FROM auth_login_attempts WHERE email_ref=?', [hash('sha256', strtolower($account['email']))]);
            Database::run('DELETE FROM auth_tokens WHERE user_id=?', [$userId]);
            Database::run('DELETE FROM auth_token_requests WHERE user_id=?', [$userId]);
            $deletedEmail = 'deleted+' . $userId . '@privacy.invalid';
            Database::run("UPDATE users SET name='Akun dihapus',email=?,phone='',phone_normalized=NULL,password=?,email_verified=0,status='deleted',deleted_at=NOW(),auth_token_version=auth_token_version+1 WHERE id=?", [$deletedEmail,password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT),$userId]);
            Database::run("UPDATE privacy_requests SET status='completed',admin_note=?,completed_at=NOW() WHERE id=?", ['Identitas akun dihapus/disamarkan; transaksi dan catatan sengketa yang wajib diaudit dipertahankan tanpa identitas langsung. Admin #' . $admin['id'],$request['id']]);
            $pdo->commit();
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $error;
        }
        return ['message' => 'Identitas akun dihapus, sesi dicabut, dan catatan transaksi wajib audit dipertahankan secara tersamarkan.'];
    }

    public static function reports()
    {
        self::user();
        return Database::all("SELECT id,code,title,reason,excerpt,reporter_label AS reporter,priority,target_type,target_id,
                evidence_file_name,evidence_mime_type,evidence_file_size,created_at
            FROM content_reports WHERE status='open' ORDER BY priority='high' DESC,created_at ASC");
    }

    public static function reportEvidence($params)
    {
        self::user();
        $file = Database::one("SELECT evidence_file_name,evidence_mime_type,evidence_file_size,evidence_file_data FROM content_reports WHERE id=? AND evidence_file_data IS NOT NULL", [(int) $params['id']]);
        if (!$file) Http::fail(404, 'Bukti laporan tidak ditemukan.');
        if (!in_array($file['evidence_mime_type'], ['application/pdf','image/jpeg','image/png'], true)) Http::fail(415, 'Jenis bukti tidak didukung.');
        header('Content-Type: ' . $file['evidence_mime_type']);
        header('Content-Length: ' . (int) $file['evidence_file_size']);
        header('Content-Disposition: attachment; filename="' . str_replace('"', '', $file['evidence_file_name']) . '"');
        header('Cache-Control: no-store, private');
        header('X-Content-Type-Options: nosniff');
        header('Content-Security-Policy: sandbox');
        echo $file['evidence_file_data'];
        exit;
    }

    public static function moderate($params)
    {
        $admin = self::user();
        $body = Http::body();
        $status = ($body['action'] ?? '') === 'remove' ? 'removed' : (($body['action'] ?? '') === 'dismiss' ? 'dismissed' : null);
        if (!$status) Http::fail(422, 'Aksi moderasi tidak dikenal.');
        $report = Database::one("SELECT id,target_type,target_id FROM content_reports WHERE id=? AND status='open'", [(int) $params['id']]);
        if (!$report) Http::fail(404, 'Laporan terbuka tidak ditemukan.');
        $db = Database::pdo();
        $db->beginTransaction();
        try {
            if ($status === 'removed') {
                $tables = ['team' => 'teams', 'provider' => 'provider_profiles', 'match' => 'matches', 'review' => 'service_reviews'];
                $type = (string) ($report['target_type'] ?? '');
                $targetId = (int) ($report['target_id'] ?? 0);
                if (!isset($tables[$type]) || $targetId < 1) Http::fail(409, 'Laporan ini tidak terhubung ke konten yang dapat disembunyikan.');
                $target = Database::one("SELECT id FROM {$tables[$type]} WHERE id=? FOR UPDATE", [$targetId]);
                if (!$target) Http::fail(409, 'Konten sasaran sudah tidak tersedia.');
                Database::run("UPDATE {$tables[$type]} SET moderation_hidden=1 WHERE id=?", [$targetId]);
            }
            Database::run('UPDATE content_reports SET status=?,decided_by_admin_id=? WHERE id=?', [$status, $admin['id'], $report['id']]);
            $db->commit();
        } catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); throw $e; }
        return ['message' => $status === 'removed' ? 'Konten disembunyikan dan keputusan dicatat.' : 'Laporan diabaikan.'];
    }

    public static function disputes()
    {
        self::user();
        $rows = Database::all("SELECT d.*,m.code match_code,m.match_date,m.sport_category_id,m.team_a_id,m.team_b_id,
                    a.team_name team_a,b.team_name team_b,r.report_a_score_a,r.report_a_score_b,r.report_b_score_a,r.report_b_score_b
             FROM disputes d JOIN matches m ON m.id=d.match_id
             JOIN teams a ON a.id=m.team_a_id JOIN teams b ON b.id=m.team_b_id
             LEFT JOIN match_results r ON r.match_id=m.id
             WHERE d.status='open' ORDER BY d.created_at ASC");
        return array_map(function ($d) {
            $reportA = $d['report_a_score_a'] === null ? null : ['score_a' => (int) $d['report_a_score_a'], 'score_b' => (int) $d['report_a_score_b']];
            $reportB = $d['report_b_score_a'] === null ? null : ['score_a' => (int) $d['report_b_score_a'], 'score_b' => (int) $d['report_b_score_b']];
            return [
                'id' => (int) $d['id'], 'code' => $d['code'], 'match_id' => (int) $d['match_id'],
                'description' => $d['description'], 'status' => $d['status'], 'created_at' => $d['created_at'],
                'match' => ['code' => $d['match_code'], 'date' => $d['match_date'], 'sport' => P::sportName($d['sport_category_id']), 'team_a' => $d['team_a'], 'team_b' => $d['team_b'], 'team_a_id' => (int) $d['team_a_id'], 'team_b_id' => (int) $d['team_b_id']],
                'report_a' => $reportA, 'report_b' => $reportB,
            ];
        }, $rows);
    }

    public static function resolveDispute($params)
    {
        self::user();
        $body = Http::body();
        $d = Database::one("SELECT * FROM disputes WHERE id=? AND status='open'", [(int) $params['id']]);
        if (!$d) Http::fail(404, 'Sengketa terbuka tidak ditemukan.');
        $m = Database::one('SELECT * FROM matches WHERE id=?', [$d['match_id']]);
        if (($body['action'] ?? '') === 'request_info') {
            Notifier::toTeam($m['team_a_id'], "Admin meminta bukti tambahan untuk sengketa {$m['code']}.", '/tim/pertandingan');
            Notifier::toTeam($m['team_b_id'], "Admin meminta bukti tambahan untuk sengketa {$m['code']}.", '/tim/pertandingan');
            return ['message' => 'Permintaan data tambahan dikirim ke kedua tim.'];
        }
        $scoreA = filter_var($body['score_a'] ?? null, FILTER_VALIDATE_INT);
        $scoreB = filter_var($body['score_b'] ?? null, FILTER_VALIDATE_INT);
        if ($scoreA === false || $scoreB === false || $scoreA < 0 || $scoreB < 0) Http::fail(422, 'Skor keputusan tidak valid.');
        // UC-18: tim yang tetap tidak menerima keputusan admin dicatat sebagai pelanggaran pada profilnya.
        $violators = array_values(array_unique(array_map('intval', is_array($body['violation_team_ids'] ?? null) ? $body['violation_team_ids'] : [])));
        foreach ($violators as $teamId) {
            if ($teamId !== (int) $m['team_a_id'] && $teamId !== (int) $m['team_b_id']) Http::fail(422, 'Catatan pelanggaran hanya untuk tim yang bertanding.');
        }
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            foreach ($violators as $teamId) {
                Database::run('INSERT INTO team_violations (team_id,dispute_id,note,recorded_by_admin_id) VALUES (?,?,?,?)', [$teamId, $d['id'], "Tidak menerima keputusan admin atas sengketa {$d['code']} ({$m['code']}).", Auth::$user['id']]);
            }
            $result = P::getResult($m['id']);
            if (!$result) Database::run("INSERT INTO match_results (match_id,status) VALUES (?,'final')", [$m['id']]);
            Database::run("UPDATE match_results SET score_a=?,score_b=?,status='final',confirmed_by_a=1,confirmed_by_b=1 WHERE match_id=?", [$scoreA, $scoreB, $m['id']]);
            Database::run("UPDATE matches SET status='final' WHERE id=?", [$m['id']]);
            Database::run("UPDATE disputes SET status='resolved',resolved_by_admin_id=? WHERE id=?", [Auth::$user['id'], $d['id']]);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
        CommerceController::applyElo($m['id']);
        Notifier::toTeam($m['team_a_id'], "Admin menetapkan hasil sengketa {$m['code']}: {$scoreA}–{$scoreB}.", '/tim/pertandingan?tab=riwayat');
        Notifier::toTeam($m['team_b_id'], "Admin menetapkan hasil sengketa {$m['code']}: {$scoreA}–{$scoreB}.", '/tim/pertandingan?tab=riwayat');
        foreach ($violators as $teamId) Notifier::toTeam($teamId, "Catatan pelanggaran ditambahkan ke profil tim terkait sengketa {$d['code']}.", '/tim/profil');
        return ['message' => "Sengketa {$d['code']} diputuskan {$scoreA}–{$scoreB}."];
    }

    public static function plans()
    {
        self::user();
        return Database::all('SELECT id,name,price,duration_days,active,features FROM subscription_plans ORDER BY id');
    }

    public static function savePlan($params)
    {
        self::user();
        $body = Http::body();
        $name = trim(is_string($body['name'] ?? null) ? $body['name'] : '');
        $price = filter_var($body['price'] ?? null, FILTER_VALIDATE_INT);
        $days = filter_var($body['duration_days'] ?? null, FILTER_VALIDATE_INT);
        if ($name === '' || $price === false || $price < 1 || $days === false || $days < 1) Http::fail(422, 'Nama, harga, dan durasi paket wajib valid.');
        if (mb_strlen($name) > 100) Http::fail(422, 'Nama paket maksimal 100 karakter.', ['name' => 'Maksimal 100 karakter.']);
        if (mb_strlen(trim(Http::text($body, 'features'))) > 255) Http::fail(422, 'Daftar fitur maksimal 255 karakter.', ['features' => 'Maksimal 255 karakter.']);
        $id = (int) $params['id'];
        $exists = Database::one('SELECT id FROM subscription_plans WHERE id=?', [$id]);
        if (!$exists) Http::fail(404, 'Paket tidak ditemukan.');
        Database::run('UPDATE subscription_plans SET name=?,price=?,duration_days=?,active=?,features=? WHERE id=?', [$name, $price, $days, empty($body['active']) ? 0 : 1, trim(Http::text($body, 'features')), $id]);
        return ['message' => 'Paket langganan disimpan.'];
    }

    public static function commission()
    {
        self::user();
        $rows = Database::all('SELECT setting_key,setting_value FROM app_settings WHERE setting_key IN (?,?)', ['provider_commission','team_fee']);
        $out = ['provider_commission' => 10, 'team_fee' => 5];
        foreach ($rows as $row) $out[$row['setting_key']] = (float) $row['setting_value'];
        return $out;
    }

    public static function saveCommission()
    {
        self::user();
        $body = Http::body();
        foreach (['provider_commission','team_fee'] as $key) {
            if (!isset($body[$key]) || !is_numeric($body[$key]) || (float) $body[$key] < 0 || (float) $body[$key] > 100) {
                Http::fail(422, 'Komisi dan biaya harus bernilai antara 0 dan 100.', [$key => 'Masukkan persentase 0–100.']);
            }
        }
        Database::run('INSERT INTO app_settings (setting_key,setting_value) VALUES (?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)', ['provider_commission', $body['provider_commission']]);
        Database::run('INSERT INTO app_settings (setting_key,setting_value) VALUES (?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)', ['team_fee', $body['team_fee']]);
        return ['message' => 'Komisi dan biaya layanan disimpan.'];
    }

    public static function addSport()
    {
        self::user();
        $body = Http::body();
        $name = trim(is_string($body['name'] ?? null) ? $body['name'] : '');
        if ($name === '') Http::fail(422, 'Nama cabang wajib diisi.', ['name' => 'Nama cabang wajib diisi.']);
        if (mb_strlen($name) > 50) Http::fail(422, 'Nama cabang maksimal 50 karakter.', ['name' => 'Maksimal 50 karakter.']);
        try {
            Database::run('INSERT INTO sport_categories (name,active) VALUES (?,1)', [$name]);
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') Http::fail(409, 'Cabang olahraga sudah ada.', ['name' => 'Gunakan nama cabang yang berbeda.']);
            throw $e;
        }
        return ['id' => Database::lastId(), 'name' => $name, 'active' => true];
    }

    public static function toggleSport($params)
    {
        self::user();
        $body = Http::body();
        $active = filter_var($body['active'] ?? null, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        if ($active === null) Http::fail(422, 'Status aktif tidak valid.');
        $sport = Database::one('SELECT id FROM sport_categories WHERE id=?', [(int) $params['id']]);
        if (!$sport) Http::fail(404, 'Cabang olahraga tidak ditemukan.');
        Database::run('UPDATE sport_categories SET active=? WHERE id=?', [$active ? 1 : 0, $sport['id']]);
        return ['message' => $active ? 'Cabang olahraga diaktifkan.' : 'Cabang olahraga dinonaktifkan.'];
    }

    /** FR-28: status model AI rekomendasi lawan (dipantau admin). */
    public static function mlModel()
    {
        self::user();
        $real = Database::one("SELECT COUNT(*) total, SUM(status='accepted') accepted FROM opponent_requests WHERE status IN ('accepted','rejected','expired')");
        $m = MatchRecommender::model();
        $base = ['real_labeled' => (int) $real['total'], 'real_accepted' => (int) ($real['accepted'] ?? 0)];
        if (!$m) return $base + ['active' => false];
        $weights = [];
        foreach (MatchRecommender::FEATURES as $i => $f) $weights[] = ['feature' => $f, 'weight' => (float) $m['coef'][$i]];
        usort($weights, function ($a, $b) { return abs($b['weight']) <=> abs($a['weight']); });
        return $base + [
            'active' => true,
            'name' => $m['name'], 'version' => $m['version'], 'algorithm' => $m['algorithm'],
            'library' => $m['library'] ?? null, 'trained_at' => $m['trained_at'],
            'metrics' => $m['metrics'] ?? [], 'comparison' => $m['comparison'] ?? [],
            'training' => $m['training'] ?? [], 'weights' => $weights,
        ];
    }

    public static function transactions()
    {
        self::user();
        $where = [];
        $params = [];
        if (!empty($_GET['type'])) {
            if ($_GET['type'] === 'subscription') $where[] = "booking_type='subscription'";
            elseif ($_GET['type'] === 'booking') $where[] = "booking_type<>'subscription'";
        }
        if (!empty($_GET['status']) && is_string($_GET['status'])) { $where[] = 'status=?'; $params[] = $_GET['status']; }
        $sql = 'SELECT * FROM payments' . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY created_at DESC,id DESC LIMIT 500';
        $rows = Database::all($sql, $params);
        $labels = ['held' => 'Dana ditahan','success' => 'Berhasil','done' => 'Selesai','paid_out' => 'Dibayarkan','refunded' => 'Dikembalikan','failed' => 'Gagal','pending' => 'Menunggu'];
        return array_map(function ($p) use ($labels) {
            $kind = $p['booking_type'] === 'subscription' ? 'Langganan premium' : 'Pemesanan jasa';
            if ($p['booking_type'] === 'referee') $kind = 'Jasa wasit';
            if ($p['booking_type'] === 'photographer') $kind = 'Jasa fotografer';
            return ['id' => (int) $p['id'],'code' => $p['code'],'booking_code' => $p['booking_code'],'user_label' => $p['user_label'],'type' => $p['booking_type'] === 'subscription' ? 'subscription' : 'booking','type_label' => $kind . ($p['booking_code'] ? ' · ' . $p['booking_code'] : ''),'amount' => (int) $p['amount'],'method' => $p['method'],'status' => $p['status'],'status_label' => $labels[$p['status']] ?? $p['status'],'created_at' => $p['created_at']];
        }, $rows);
    }
}
