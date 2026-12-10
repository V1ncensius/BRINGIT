<?php
// Matchmaking — UC-04 (FR-04 daftar tim, FR-05 sparring sesama cabang).
class MatchmakingController
{
    public static function search()
    {
        Auth::require();
        $mine = Database::one('SELECT * FROM teams WHERE user_id = ?', [Auth::$user['id']]);
        if (!$mine) Http::fail(404, 'Profil tim belum dibuat.');
        $q = $_GET;
        $sid = P::sportId($q['sport'] ?? null) ?: (int) $mine['primary_sport_id'];
        // UC-09: cabang yang dinonaktifkan admin disembunyikan dari pencarian baru.
        if (!P::sportActive($sid)) {
            return ['items' => [], 'my_elo' => P::elo($mine['id'], $sid), 'my_sports' => array_map([P::class, 'sportName'], P::teamSports($mine['id'])), 'sport_inactive' => true];
        }
        $myElo = P::elo($mine['id'], $sid);
        $model = MatchRecommender::info();
        $cards = self::scoredCards($mine, $sid, $myElo, $q['city'] ?? null, $q['level'] ?? null);
        $sort = $q['sort'] ?? ($model ? 'ai' : 'elo_nearest');
        if ($sort === 'ai' && !$model) $sort = 'elo_nearest';
        $nearest = function ($a, $b) { return abs($a['elo_gap']) <=> abs($b['elo_gap']); };
        if ($sort === 'elo_desc') usort($cards, function ($a, $b) { return $b['elo'] <=> $a['elo']; });
        elseif ($sort === 'wins') usort($cards, function ($a, $b) { return $b['wins'] <=> $a['wins']; });
        elseif ($sort === 'ai') usort($cards, function ($a, $b) use ($nearest) { return ($b['ai']['probability'] <=> $a['ai']['probability']) ?: $nearest($a, $b); });
        else usort($cards, $nearest);

        return [
            'items' => $cards,
            'my_elo' => $myElo,
            'my_sports' => array_map([P::class, 'sportName'], P::teamSports($mine['id'])),
            'sort' => $sort,
            'ai_model' => $model,
        ];
    }

    /** Peluang menang tim sendiri (0-100) menurut rumus ELO: 1 / (1 + 10^((ELO lawan - ELO sendiri) / 400)). */
    public static function winChance($myElo, $oppElo)
    {
        return (int) round(100 / (1 + pow(10, ((int) $oppElo - (int) $myElo) / 400)));
    }

    /** Kandidat lawan satu cabang beserta selisih ELO, peluang menang, dan skor AI (FR-28). */
    private static function scoredCards($mine, $sid, $myElo, $city = null, $level = null)
    {
        $ids = array_column(Database::all('SELECT team_id FROM team_sports WHERE sport_category_id = ?', [$sid]), 'team_id');
        $list = [];
        if ($ids) {
            $ph = implode(',', array_fill(0, count($ids), '?'));
            $params = $ids;
            $sql = "SELECT * FROM teams WHERE id IN ($ph) AND id <> ? AND verified = 1 AND moderation_hidden = 0";
            $params[] = $mine['id'];
            if (!empty($city)) { $sql .= ' AND city = ?'; $params[] = $city; }
            if (!empty($level)) { $sql .= ' AND level = ?'; $params[] = $level; }
            $list = Database::all($sql, $params);
        }
        $model = MatchRecommender::info();
        $stats = $model ? MatchRecommender::teamStats(array_column($list, 'id')) : [];
        $past = $model ? MatchRecommender::pastOpponents($mine['id']) : [];
        $cards = [];
        foreach ($list as $t) {
            $card = P::teamCard($t, $sid);
            $card['elo_gap'] = $card['elo'] - $myElo;
            $card['win_chance'] = self::winChance($myElo, $card['elo']);
            $card['ai'] = $model ? MatchRecommender::predict(MatchRecommender::features($mine, $t, $myElo, $card['elo'], $stats[(int) $t['id']] ?? [], isset($past[(int) $t['id']]))) : null;
            $cards[] = $card;
        }
        return $cards;
    }

    /** Skor minimal agar tim masuk rekomendasi aktif. */
    const RECOMMEND_MIN_SCORE = 50;
    const RECOMMEND_LINK = '/tim/cari-lawan?dari=rekomendasi';

    /**
     * Rekomendasi aktif: 3 lawan paling cocok di kota dan cabang utama tim, tanpa tim yang sedang
     * punya undangan menunggu atau pertandingan berjalan dengan tim ini. Sekali per 7 hari
     * rekomendasi juga dikirim sebagai notifikasi (tanpa cron: dibuat saat Beranda dibuka).
     */
    public static function recommendations()
    {
        Auth::require();
        $mine = Auth::team();
        $sid = (int) $mine['primary_sport_id'];
        $empty = ['items' => [], 'sport' => P::sportName($sid), 'city' => $mine['city'], 'ai_model' => MatchRecommender::info()];
        if (!(int) $mine['verified'] || !P::sportActive($sid)) return $empty;
        $myElo = P::elo($mine['id'], $sid);
        $busy = array_fill_keys(array_map('intval', array_column(Database::all(
            "SELECT IF(from_team_id = ?, to_team_id, from_team_id) t FROM opponent_requests WHERE status = 'pending' AND (from_team_id = ? OR to_team_id = ?)
             UNION SELECT IF(team_a_id = ?, team_b_id, team_a_id) t FROM matches WHERE status IN ('proposed','scheduled','result_pending','disputed') AND (team_a_id = ? OR team_b_id = ?)",
            array_fill(0, 6, $mine['id'])
        ), 't')), true);
        $cards = array_values(array_filter(self::scoredCards($mine, $sid, $myElo, $mine['city']), function ($c) use ($busy) {
            return !isset($busy[(int) $c['id']]) && (!$c['ai'] || $c['ai']['score'] >= self::RECOMMEND_MIN_SCORE);
        }));
        usort($cards, function ($a, $b) {
            return (($b['ai']['probability'] ?? 0) <=> ($a['ai']['probability'] ?? 0)) ?: (abs($a['elo_gap']) <=> abs($b['elo_gap']));
        });
        $picks = array_slice($cards, 0, 3);
        if ($picks) {
            $recent = Database::one('SELECT id FROM notifications WHERE user_id = ? AND link = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) LIMIT 1', [Auth::$user['id'], self::RECOMMEND_LINK]);
            if (!$recent) {
                $names = implode(', ', array_column($picks, 'team_name'));
                Notifier::toUser(Auth::$user['id'], 'Rekomendasi lawan minggu ini: ' . $names . '. Lihat skor kecocokan dan kirim undangan.', self::RECOMMEND_LINK);
            }
        }
        return array_merge($empty, ['items' => $picks]);
    }

    public static function detail($params)
    {
        Auth::require();
        $t = Database::one('SELECT * FROM teams WHERE id = ? AND moderation_hidden = 0', [(int) $params['id']]);
        if (!$t) Http::fail(404, 'Tim tidak ditemukan.');
        return P::teamCard($t);
    }

    public static function send()
    {
        Auth::require();
        $mine = Auth::team();
        // FR-21: tim yang belum diverifikasi admin belum dapat mengirim undangan sparring.
        if (!(int) $mine['verified']) Http::fail(403, 'Tim Anda masih menunggu verifikasi admin. Lengkapi profil tim sambil menunggu.', ['code' => 'TEAM_UNVERIFIED']);
        // Anti-spam: maksimal 20 undangan sparring per tim per 24 jam.
        $sentToday = Database::one('SELECT COUNT(*) c FROM opponent_requests WHERE from_team_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 1 DAY)', [$mine['id']]);
        if ((int) $sentToday['c'] >= 20) RateLimit::tooMany(3600, 'Batas 20 undangan sparring per hari tercapai. Coba lagi besok.');
        $b = Http::body();
        $target = Database::one('SELECT * FROM teams WHERE id = ?', [(int) ($b['to_team_id'] ?? 0)]);
        if (!$target) Http::fail(404, 'Tim lawan tidak ditemukan.');
        if ((int) $target['id'] === (int) $mine['id']) Http::fail(422, 'Pilih tim lain sebagai lawan sparring.');
        if (!(int) $target['verified'] || (int) ($target['moderation_hidden'] ?? 0)) Http::fail(404, 'Tim lawan tidak tersedia.');
        $sid = P::sportId($b['sport'] ?? null) ?: (int) $mine['primary_sport_id'];
        // FR-05: permintaan hanya untuk tim dengan cabang olahraga yang sama
        if (!in_array($sid, P::teamSports($mine['id']), true) || !in_array($sid, P::teamSports($target['id']), true)) {
            Http::fail(422, 'Permintaan sparring hanya bisa dikirim ke tim dengan cabang olahraga yang sama.');
        }
        if (!P::sportActive($sid)) Http::fail(422, 'Cabang olahraga ' . P::sportName($sid) . ' sedang tidak tersedia.');
        if (empty($b['date']) || empty($b['time'])) {
            Http::fail(422, 'Tanggal dan waktu wajib diisi.', ['date' => empty($b['date']) ? 'Pilih tanggal.' : null]);
        }
        $date = Http::date($b['date']);
        $time = is_string($b['time']) ? str_replace(':', '.', $b['time']) : '';
        if (!$date || !preg_match('/^(?:[01]\d|2[0-3])\.[0-5]\d$/', $time)) {
            Http::fail(422, 'Tanggal atau waktu tidak valid.', ['date' => 'Pilih tanggal dan waktu yang valid.']);
        }
        $duration = filter_var($b['duration'] ?? 60, FILTER_VALIDATE_INT);
        if ($duration === false || $duration < 1 || $duration > 480) Http::fail(422, 'Durasi harus antara 1 dan 480 menit.');
        $b['location'] = trim(Http::text($b, 'location'));
        $b['note'] = trim(Http::text($b, 'note'));
        if ($b['location'] === '' || mb_strlen($b['location']) < 4) {
            Http::fail(422, 'Lokasi belum jelas. Lengkapi nama lapangan.', ['location' => 'Lengkapi lokasi pertandingan.']);
        }
        if (mb_strlen($b['location']) > 200) Http::fail(422, 'Lokasi maksimal 200 karakter.', ['location' => 'Maksimal 200 karakter.']);
        if (mb_strlen($b['note']) > 255) Http::fail(422, 'Catatan maksimal 255 karakter.', ['note' => 'Maksimal 255 karakter.']);
        $requestedAt = DateTimeImmutable::createFromFormat('!Y-m-d H.i', $date->format('Y-m-d') . ' ' . $time);
        if ($requestedAt < new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta'))) {
            Http::fail(422, 'Tanggal dan waktu tidak boleh di masa lalu.', ['date' => 'Pilih waktu mendatang.']);
        }
        $dup = Database::one(
            "SELECT id FROM opponent_requests WHERE from_team_id = ? AND to_team_id = ? AND status = 'pending'",
            [$mine['id'], $target['id']]
        );
        if ($dup) Http::fail(409, "Anda sudah mengirim undangan ke {$target['team_name']}. Tunggu tanggapannya.");
        $reverse = Database::one(
            "SELECT id FROM opponent_requests WHERE from_team_id = ? AND to_team_id = ? AND status = 'pending'",
            [$target['id'], $mine['id']]
        );
        if ($reverse) Http::fail(409, "{$target['team_name']} sudah mengirim undangan ke tim Anda. Tanggapi undangan itu di tab Undangan masuk.");

        Database::run(
            'INSERT INTO opponent_requests (from_team_id, to_team_id, sport_category_id, proposed_date, proposed_time, duration, location, note)
             VALUES (?,?,?,?,?,?,?,?)',
            [$mine['id'], $target['id'], $sid, $date->format('Y-m-d'), $time, $duration, $b['location'], $b['note']]
        );
        $id = Database::lastId();
        Notifier::toTeam($target['id'], "Undangan sparring baru dari {$mine['team_name']}.", '/tim/cari-lawan?tab=masuk');
        $req = Database::one('SELECT * FROM opponent_requests WHERE id = ?', [$id]);
        return ['message' => "Undangan terkirim ke {$target['team_name']}.", 'request' => self::view($req, $mine['id'])];
    }

    /** box=incoming (masuk) atau outgoing (terkirim). */
    public static function list()
    {
        Auth::require();
        $mine = Auth::team();
        $box = $_GET['box'] ?? 'incoming';
        $incoming = $box !== 'outgoing';
        $rows = Database::all(
            $incoming
                ? 'SELECT * FROM opponent_requests WHERE to_team_id = ? ORDER BY created_at DESC'
                : 'SELECT * FROM opponent_requests WHERE from_team_id = ? ORDER BY created_at DESC',
            [$mine['id']]
        );
        $out = [];
        foreach ($rows as $r) {
            if ($incoming && $r['status'] === 'accepted') continue;
            $out[] = self::view($r, $mine['id'], $incoming);
        }
        return $out;
    }

    public static function respond($params)
    {
        Auth::require();
        $mine = Auth::team();
        $b = Http::body();
        $r = Database::one('SELECT * FROM opponent_requests WHERE id = ?', [(int) $params['id']]);
        if (!$r) Http::fail(404, 'Permintaan tidak ditemukan.');
        $action = $b['action'] ?? '';

        if ($action === 'cancel') {
            if ((int) $r['from_team_id'] !== (int) $mine['id']) Http::fail(403, 'Tidak diizinkan.');
            if ($r['status'] !== 'pending') Http::fail(409, 'Undangan tidak lagi menunggu tanggapan.');
            Database::run("UPDATE opponent_requests SET status = 'cancelled' WHERE id = ?", [$r['id']]);
            return ['message' => 'Undangan dibatalkan.'];
        }
        if ((int) $r['to_team_id'] !== (int) $mine['id']) Http::fail(403, 'Tidak diizinkan.');
        if ($r['status'] !== 'pending') Http::fail(409, 'Permintaan ini sudah ditanggapi.');
        $from = Database::one('SELECT * FROM teams WHERE id = ?', [$r['from_team_id']]);

        if ($action === 'reject') {
            Database::run("UPDATE opponent_requests SET status = 'rejected' WHERE id = ?", [$r['id']]);
            Notifier::toTeam($from['id'], "{$mine['team_name']} menolak undangan sparring Anda.", '/tim/cari-lawan?tab=terkirim');
            return ['message' => 'Undangan ditolak.'];
        }
        if ($action !== 'accept') Http::fail(422, 'Aksi tidak dikenal.');
        // Undangan yang jadwalnya sudah lewat tidak bisa diterima menjadi pertandingan terjadwal.
        $tz = new DateTimeZone('Asia/Jakarta');
        $startsAt = DateTimeImmutable::createFromFormat('!Y-m-d H.i', $r['proposed_date'] . ' ' . str_replace(':', '.', substr((string) $r['proposed_time'], 0, 5)), $tz);
        if ($startsAt && $startsAt < new DateTimeImmutable('now', $tz)) {
            Database::run("UPDATE opponent_requests SET status = 'expired' WHERE id = ? AND status = 'pending'", [$r['id']]);
            Notifier::toTeam($from['id'], "Undangan sparring ke {$mine['team_name']} kedaluwarsa karena jadwalnya sudah lewat.", '/tim/cari-lawan?tab=terkirim');
            Http::fail(409, 'Jadwal undangan ini sudah lewat sehingga undangan kedaluwarsa. Kirim undangan baru dengan jadwal lain.');
        }
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            // Hanya satu penerimaan yang berhasil walau tombol terima ditekan bersamaan.
            if (Database::run("UPDATE opponent_requests SET status = 'accepted' WHERE id = ? AND status = 'pending'", [$r['id']])->rowCount() !== 1) {
                $pdo->rollBack();
                Http::fail(409, 'Permintaan ini sudah ditanggapi.');
            }
            Database::run(
                "INSERT INTO matches (code, request_id, team_a_id, team_b_id, sport_category_id, level, match_date, match_time, duration, location, status)
                 VALUES ('TMP',?,?,?,?,?,?,?,?,?,'scheduled')",
                [$r['id'], $mine['id'], $from['id'], $r['sport_category_id'], $mine['level'], $r['proposed_date'], $r['proposed_time'], $r['duration'], $r['location']]
            );
            $mid = Database::lastId();
            $code = 'SP-' . (1000 + $mid);
            Database::run('UPDATE matches SET code = ? WHERE id = ?', [$code, $mid]);
            $pdo->commit();
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $error;
        }
        Notifier::toTeam($from['id'], "{$mine['team_name']} menerima undangan. Jadwal {$r['proposed_date']} {$r['proposed_time']} terkonfirmasi.", '/tim/pertandingan');
        return ['message' => 'Undangan diterima. Jadwal pertandingan tersimpan.', 'match_id' => $mid];
    }

    private static function view($r, $myTeamId, $incoming = null)
    {
        if ($incoming === null) $incoming = ((int) $r['to_team_id'] === (int) $myTeamId);
        $other = Database::one('SELECT * FROM teams WHERE id = ?', [$incoming ? $r['from_team_id'] : $r['to_team_id']]);
        return [
            'id' => (int) $r['id'],
            'from_team_id' => (int) $r['from_team_id'],
            'to_team_id' => (int) $r['to_team_id'],
            'sport_id' => (int) $r['sport_category_id'],
            'sport' => P::sportName($r['sport_category_id']),
            'status' => $r['status'],
            'date' => $r['proposed_date'],
            'time' => $r['proposed_time'],
            'duration' => (int) $r['duration'],
            'location' => $r['location'],
            'note' => $r['note'],
            'created_at' => $r['created_at'],
            'expires_at' => (new DateTimeImmutable($r['created_at']))->modify('+' . WorkflowDeadlines::OPPONENT_REQUEST_DAYS . ' days')->format(DateTimeInterface::ATOM),
            'team' => $other ? P::teamCard($other, $r['sport_category_id']) : null,
        ];
    }
}
