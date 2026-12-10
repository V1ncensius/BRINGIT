<?php
// Master cabang olahraga + notifikasi (FR-20).
class MiscController
{
    public static function sports()
    {
        $all = isset($_GET['all']) && $_GET['all'];
        if ($all) {
            $user = Auth::require(false);
            if ($user['role'] !== 'admin' || $user['status'] !== 'verified') Http::fail(403, 'Khusus admin.');
        }
        $rows = Database::all(
            $all ? 'SELECT * FROM sport_categories ORDER BY id' : 'SELECT * FROM sport_categories WHERE active = 1 ORDER BY id'
        );
        return array_map(function ($s) {
            return ['id' => (int) $s['id'], 'name' => $s['name'], 'active' => (bool) $s['active']];
        }, $rows);
    }

    /** Laporan dari tim untuk antrean moderasi admin (FR-22). */
    public static function report()
    {
        $u = Auth::require();
        $team = Auth::team();
        $contentType = strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? ''));
        $b = strpos($contentType, 'multipart/form-data') !== false ? $_POST : Http::body();
        $type = (string) ($b['target_type'] ?? 'content');
        if (!in_array($type, ['content', 'team', 'provider', 'match', 'review'], true)) Http::fail(422, 'Target laporan tidak dikenal.');
        $targetId = isset($b['target_id']) && filter_var($b['target_id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 4294967295]]) ? (int) $b['target_id'] : null;
        if ($type !== 'content' && !$targetId) Http::fail(422, 'Target laporan tidak valid.');
        $target = null;
        if ($type === 'team') $target = Database::one('SELECT team_name title,about excerpt FROM teams WHERE id=? AND moderation_hidden=0', [$targetId]);
        if ($type === 'provider') $target = Database::one("SELECT u.name title,p.bio excerpt FROM provider_profiles p JOIN users u ON u.id=p.user_id WHERE p.id=? AND p.moderation_hidden=0", [$targetId]);
        if ($type === 'match') $target = Database::one("SELECT code title,CONCAT(a.team_name,' vs ',z.team_name) excerpt FROM matches m JOIN teams a ON a.id=m.team_a_id JOIN teams z ON z.id=m.team_b_id WHERE m.id=? AND m.moderation_hidden=0", [$targetId]);
        if ($type === 'review') $target = Database::one("SELECT CONCAT('Ulasan ',u.name,' · ',t.team_name) title,r.comment excerpt FROM service_reviews r JOIN provider_profiles p ON p.id=r.provider_id JOIN users u ON u.id=p.user_id JOIN teams t ON t.id=r.team_id WHERE r.id=? AND r.moderation_hidden=0", [$targetId]);
        if ($type !== 'content' && !$target) Http::fail(404, 'Konten yang dilaporkan tidak ditemukan.');
        $title = trim((string) ($b['title'] ?? ''));
        if ($title === '' && $target) $title = 'Laporan ' . $target['title'];
        $reason = trim((string) ($b['reason'] ?? ''));
        $excerpt = trim((string) ($b['excerpt'] ?? $b['description'] ?? ''));
        if ($title === '' || $reason === '' || $excerpt === '') {
            Http::fail(422, 'Judul, alasan, dan detail laporan wajib diisi.', [
                'title' => $title === '' ? 'Judul laporan wajib diisi.' : null,
                'reason' => $reason === '' ? 'Pilih alasan laporan.' : null,
                'excerpt' => $excerpt === '' ? 'Jelaskan laporan secara singkat.' : null,
            ]);
        }
        if (mb_strlen($title) > 150 || mb_strlen($reason) > 150 || mb_strlen($excerpt) > 1000) Http::fail(422, 'Laporan terlalu panjang.');
        $evidence = $_FILES['evidence'] ?? null;
        $fileName = $mime = null; $fileSize = null; $fileData = null;
        if ($evidence && ($evidence['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            if (($evidence['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($evidence['tmp_name']) || (int) $evidence['size'] < 1 || (int) $evidence['size'] > 5 * 1024 * 1024) {
                Http::fail(422, 'Bukti harus berukuran maksimal 5 MB.', ['evidence' => 'Berkas tidak valid atau terlalu besar.']);
            }
            $mime = (new finfo(FILEINFO_MIME_TYPE))->file($evidence['tmp_name']);
            if (!in_array($mime, ['application/pdf', 'image/jpeg', 'image/png'], true)) Http::fail(422, 'Bukti harus berupa PDF, JPG, atau PNG.');
            $fileData = file_get_contents($evidence['tmp_name']);
            if ($fileData === false) Http::fail(422, 'Bukti tidak dapat dibaca.');
            $fileName = basename(str_replace('\\', '/', (string) ($evidence['name'] ?? 'bukti')));
            $fileName = substr(preg_replace('/[^A-Za-z0-9._ -]/', '_', $fileName) ?: 'bukti', 0, 180);
            $fileSize = strlen($fileData);
        }
        // Anti-spam: maksimal 10 laporan per tim per 24 jam.
        RateLimit::hit('report_team', $team['id'], 10, 86400, 'Batas 10 laporan per hari tercapai. Coba lagi besok.');
        $code = 'MD-' . strtoupper(bin2hex(random_bytes(4)));
        $priority = ($b['priority'] ?? '') === 'high' ? 'high' : 'normal';
        $pdo = Database::pdo();
        $st = $pdo->prepare("INSERT INTO content_reports (code,title,reason,excerpt,reporter_label,priority,status,target_type,target_id,evidence_file_name,evidence_mime_type,evidence_file_size,evidence_file_data) VALUES (?,?,?,?,?,?,'open',?,?,?,?,?,?)");
        foreach ([$code,$title,$reason,$excerpt,$team['team_name'],$priority,$type,$targetId,$fileName,$mime,$fileSize] as $i => $value) $st->bindValue($i + 1, $value, is_int($value) ? PDO::PARAM_INT : ($value === null ? PDO::PARAM_NULL : PDO::PARAM_STR));
        $st->bindValue(12, $fileData, $fileData === null ? PDO::PARAM_NULL : PDO::PARAM_LOB);
        $st->execute();
        foreach (Database::all("SELECT id FROM users WHERE role='admin' AND status='verified'") as $admin) Notifier::toUser($admin['id'], "Laporan baru {$code} dari {$team['team_name']}.", '/admin/moderasi');
        return ['message' => 'Laporan dikirim ke admin untuk ditinjau.', 'code' => $code, 'target_context' => $target];
    }

    public static function notifications()
    {
        // FR-20: notifikasi untuk semua peran (tim, wasit, fotografer, admin).
        $u = Auth::require(false);
        $rows = Database::all(
            'SELECT * FROM notifications WHERE user_id = ? ORDER BY id DESC LIMIT 20',
            [$u['id']]
        );
        return array_map(function ($n) {
            return [
                'id' => (int) $n['id'],
                'user_id' => (int) $n['user_id'],
                'message' => $n['message'],
                'link' => $n['link'],
                'is_read' => (bool) $n['is_read'],
                'created_at' => $n['created_at'],
            ];
        }, $rows);
    }

    public static function readNotification($params)
    {
        // FR-20: notifikasi untuk semua peran (tim, wasit, fotografer, admin).
        $u = Auth::require(false);
        Database::run('UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?', [(int) $params['id'], $u['id']]);
        return ['ok' => true];
    }

    public static function readAll()
    {
        // FR-20: notifikasi untuk semua peran (tim, wasit, fotografer, admin).
        $u = Auth::require(false);
        Database::run('UPDATE notifications SET is_read = 1 WHERE user_id = ?', [$u['id']]);
        return ['ok' => true];
    }
}
