<?php
// Profil tim — UC-03 (FR-02, FR-09).
class TeamController
{
    private static function fullTeam($teamId)
    {
        $t = Database::one('SELECT * FROM teams WHERE id = ?', [$teamId]);
        $t['sports'] = P::teamSports($teamId);
        $t['players_list'] = Database::all('SELECT name, position, number FROM team_players WHERE team_id = ? ORDER BY id', [$teamId]);
        return $t;
    }

    public static function me()
    {
        Auth::require();
        $t = self::fullTeam(Auth::team()['id']);
        $u = Database::one('SELECT name, email, phone FROM users WHERE id = ?', [Auth::$user['id']]);
        $premium = (bool) Database::one("SELECT id FROM subscriptions WHERE team_id=? AND status='active' AND end_date>=CURDATE() LIMIT 1", [$t['id']]);
        $summaries = [];
        foreach ($t['sports'] as $sid) {
            [$w, $d, $l] = P::record($t['id'], $sid);
            $played = $w + $d + $l;
            $summaries[] = [
                'sport' => P::sportName($sid),
                'elo' => $premium ? P::elo($t['id'], $sid) : null,
                'played' => $played,
                'win_rate' => $played ? (int) round($w / $played * 100) : 0,
            ];
        }
        return [
            'id' => (int) $t['id'],
            'team_name' => $t['team_name'],
            'logo' => P::logoUrl($t['id'], $t['logo']),
            'city' => $t['city'],
            'area' => $t['area'],
            'level' => $t['level'],
            'players' => (int) $t['players'],
            'venue' => $t['venue'],
            'schedule' => $t['schedule'],
            'about' => $t['about'],
            'sports' => array_map('intval', $t['sports']),
            'sport_names' => array_map([P::class, 'sportName'], $t['sports']),
            'primary_sport' => (int) $t['primary_sport_id'],
            'primary_sport_name' => P::sportName($t['primary_sport_id']),
            'captain' => $u['name'],
            'email' => $u['email'],
            'phone' => $u['phone'],
            'roster' => array_map(function ($p) {
                return ['name' => $p['name'], 'position' => $p['position'], 'number' => $p['number'] !== null ? (int) $p['number'] : ''];
            }, $t['players_list']),
            'joined' => $t['joined'],
            'verified' => (bool) $t['verified'],
            'is_premium' => $premium,
            'violations' => P::violations($t['id']),
            'summary' => $summaries,
        ];
    }

    public static function update()
    {
        Auth::require();
        $mine = Auth::team();
        $b = Http::body();
        foreach (['team_name', 'city', 'level', 'venue', 'schedule', 'about', 'players', 'primary_sport'] as $field) {
            if (isset($b[$field]) && !is_scalar($b[$field])) Http::fail(422, 'Format data tidak valid.', [$field => 'Format tidak valid.']);
        }
        $errors = [];
        if (trim($b['team_name'] ?? '') === '') $errors['team_name'] = 'Nama tim wajib diisi.';
        if (empty($b['city'])) $errors['city'] = 'Kota wajib dipilih.';
        if (empty($b['sports']) || !is_array($b['sports'])) $errors['sports'] = 'Pilih minimal satu cabang olahraga.';
        // Batas panjang sesuai kolom database (mencegah payload raksasa / error 500 pada MySQL strict).
        foreach (['team_name' => 100, 'city' => 50, 'venue' => 150, 'schedule' => 150, 'about' => 1000] as $field => $max) {
            if (mb_strlen(trim((string) ($b[$field] ?? ''))) > $max) $errors[$field] = "Maksimal {$max} karakter.";
        }
        if (isset($b['players']) && ((int) $b['players'] < 0 || (int) $b['players'] > 100)) $errors['players'] = 'Jumlah pemain 0–100.';
        if (is_array($b['roster'] ?? null) && count($b['roster']) > 60) $errors['roster'] = 'Maksimal 60 pemain.';
        if ($errors) Http::fail(422, 'Periksa kembali data yang diisi.', $errors);

        $sports = [];
        $current = P::teamSports($mine['id']);
        foreach ((array) $b['sports'] as $s) {
            $sid = P::sportId($s);
            if (!$sid || in_array($sid, $sports, true)) continue;
            // UC-09: cabang nonaktif tidak bisa dipilih baru; cabang lama yang sudah dipakai tetap tersimpan.
            if (!in_array($sid, $current, true) && !P::sportActive($sid)) {
                Http::fail(422, 'Cabang olahraga ' . P::sportName($sid) . ' sedang tidak tersedia.', ['sports' => 'Pilih cabang olahraga yang aktif.']);
            }
            $sports[] = $sid;
        }
        if (!$sports) Http::fail(422, 'Data wajib belum lengkap.', ['sports' => 'Pilih minimal satu cabang olahraga.']);
        $roster = [];
        foreach (is_array($b['roster'] ?? null) ? $b['roster'] : [] as $p) {
            if (!is_array($p) || trim((string) ($p['name'] ?? '')) === '') continue;
            $number = $p['number'] ?? null;
            $roster[] = [mb_substr(trim((string) $p['name']), 0, 100), mb_substr((string) ($p['position'] ?? ''), 0, 50), $number === '' || $number === null ? null : (int) $number];
        }
        $primary = P::sportId($b['primary_sport'] ?? null);
        if (!$primary || !in_array($primary, $sports, true)) $primary = $sports[0];

        // UC-03: simpan atomik agar data tetap seperti semula bila penyimpanan gagal di tengah jalan.
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            Database::run(
                'UPDATE teams SET team_name=?, city=?, level=?, players=?, venue=?, schedule=?, about=?, primary_sport_id=? WHERE id=?',
                [
                    mb_substr(trim($b['team_name']), 0, 100), $b['city'],
                    in_array($b['level'] ?? '', ['Pemula', 'Menengah', 'Mahir'], true) ? $b['level'] : $mine['level'],
                    max(0, (int) ($b['players'] ?? 0)),
                    (string) ($b['venue'] ?? ''), (string) ($b['schedule'] ?? ''),
                    (string) ($b['about'] ?? ''), $primary, $mine['id'],
                ]
            );
            Database::run('DELETE FROM team_sports WHERE team_id = ?', [$mine['id']]);
            foreach ($sports as $sid) {
                Database::run('INSERT INTO team_sports (team_id, sport_category_id) VALUES (?,?)', [$mine['id'], $sid]);
                P::elo($mine['id'], $sid);
            }
            Database::run('DELETE FROM team_players WHERE team_id = ?', [$mine['id']]);
            foreach ($roster as $player) {
                Database::run('INSERT INTO team_players (team_id, name, position, number) VALUES (?,?,?,?)', [$mine['id'], ...$player]);
            }
            $pdo->commit();
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $error;
        }
        return ['message' => 'Profil tim berhasil diperbarui.'];
    }

    public static function logo()
    {
        Auth::require();
        $mine = Auth::team();
        $b = Http::body();
        $logo = is_string($b['logo'] ?? null) ? $b['logo'] : '';
        if (!preg_match('#^data:image/(png|jpe?g|webp);base64,([A-Za-z0-9+/=]+)$#i', $logo, $m)) {
            Http::fail(422, 'Format logo harus PNG, JPG, atau WEBP.');
        }
        // Logo dikecilkan di browser (maks. 256 px); batas 300 KB mencegah respons API membengkak.
        if (strlen($m[2]) > 400000) Http::fail(422, 'Ukuran logo maksimal 300 KB setelah dikompres.');
        $bin = base64_decode($m[2], true);
        // Pastikan isinya benar-benar gambar dengan tipe yang sama seperti yang diklaim.
        $info = $bin !== false ? @getimagesizefromstring($bin) : false;
        $allowed = ['image/png', 'image/jpeg', 'image/webp'];
        $claimed = strtolower($m[1]) === 'jpg' ? 'image/jpeg' : 'image/' . strtolower($m[1]);
        if (!$info || !in_array($info['mime'], $allowed, true) || $info['mime'] !== $claimed || $info[0] < 16 || $info[1] < 16 || $info[0] > 1024 || $info[1] > 1024) {
            Http::fail(422, 'Berkas logo bukan gambar PNG/JPG/WEBP yang valid (16–1024 piksel).');
        }
        $clean = 'data:' . $info['mime'] . ';base64,' . base64_encode($bin);
        Database::run('UPDATE teams SET logo = ? WHERE id = ?', [$clean, $mine['id']]);
        return ['logo' => P::logoUrl($mine['id'], $clean)];
    }

    /** Logo tim sebagai berkas gambar (publik, dapat di-cache) agar daftar tim cukup memuat URL-nya. */
    public static function logoFile($params)
    {
        $t = Database::one('SELECT logo FROM teams WHERE id = ? AND moderation_hidden = 0', [(int) $params['id']]);
        if (!$t || !preg_match('#^data:(image/(?:png|jpeg|webp));base64,(.+)$#s', (string) $t['logo'], $m)) {
            http_response_code(404);
            exit;
        }
        $bin = base64_decode($m[2]);
        header_remove('Cache-Control');
        header('Content-Type: ' . $m[1]);
        header('Content-Length: ' . strlen($bin));
        header('Cache-Control: public, max-age=86400');
        header("Content-Security-Policy: default-src 'none'; sandbox");
        header('Cross-Origin-Resource-Policy: cross-origin');
        echo $bin;
        exit;
    }

    public static function updateAccount()
    {
        $u = Auth::require();
        $b = Http::body();
        $b['name'] = trim(Http::text($b, 'name'));
        $b['email'] = trim(Http::text($b, 'email'));
        if ($b['name'] === '') Http::fail(422, 'Nama wajib diisi.', ['name' => 'Nama wajib diisi.']);
        if (mb_strlen($b['name']) > 100) Http::fail(422, 'Nama maksimal 100 karakter.', ['name' => 'Maksimal 100 karakter.']);
        if (!preg_match('/^\S+@\S+\.\S+$/', $b['email']) || mb_strlen($b['email']) > 150) Http::fail(422, 'Format email tidak valid.', ['email' => 'Format email tidak valid.']);
        $dup = Database::one('SELECT id FROM users WHERE LOWER(email) = LOWER(?) AND id <> ?', [$b['email'], $u['id']]);
        if ($dup) Http::fail(409, 'Email sudah dipakai akun lain.', ['email' => 'Email sudah dipakai akun lain.']);
        $phone = trim(Http::text($b, 'phone'));
        if ($u['role'] === 'team' && $phone === '') Http::fail(422, 'Nomor WhatsApp wajib diisi.', ['phone' => 'Nomor WhatsApp wajib diisi.']);
        if ($phone !== '' && !AuthController::validPhone($phone)) Http::fail(422, 'Nomor HP tidak valid.', ['phone' => 'Nomor HP tidak valid.']);
        if ($phone !== '' && AuthController::phoneTaken($phone, $u['id'])) Http::fail(409, 'Nomor HP sudah dipakai akun lain.', ['phone' => 'Nomor HP sudah dipakai akun lain.']);
        Database::run('UPDATE users SET name=?, email=?, phone=?, phone_normalized=? WHERE id=?', [trim($b['name']), trim($b['email']), $phone, AuthController::normalizePhone($phone), $u['id']]);
        return P::publicUser(Database::one('SELECT * FROM users WHERE id = ?', [$u['id']]));
    }

    /** Statistik Beranda (FR-09): ikut pola mock — dihitung per cabang utama. */
    public static function stats()
    {
        Auth::require();
        $mine = Auth::team();
        $q = $_GET;
        $sid = P::sportId($q['sport'] ?? null) ?: (int) $mine['primary_sport_id'];
        [$w, $d, $l] = P::record($mine['id'], $sid);
        $board = Database::all(
            'SELECT t.id FROM teams t JOIN team_sports ts ON ts.team_id = t.id
             WHERE t.verified = 1 AND t.city = ? AND ts.sport_category_id = ?',
            [$mine['city'], $sid]
        );
        $rows = [];
        foreach ($board as $row) $rows[] = ['id' => (int) $row['id'], 'elo' => P::elo($row['id'], $sid)];
        usort($rows, function ($a, $b) { return $b['elo'] <=> $a['elo']; });
        $rank = 0;
        foreach ($rows as $i => $r) {
            if ($r['id'] === (int) $mine['id']) { $rank = $i + 1; break; }
        }
        $history = Database::all('SELECT delta FROM elo_history WHERE team_id=? AND sport_category_id=? ORDER BY created_at DESC,id DESC LIMIT 1', [$mine['id'], $sid]);
        $premium = Database::one("SELECT id FROM subscriptions WHERE team_id=? AND status='active' AND end_date>=CURDATE() LIMIT 1", [$mine['id']]);
        // SRS 1.3: rating dan ranking ELO hanya untuk tim Premium.
        return [
            'sport' => P::sportName($sid),
            'played' => $w + $d + $l,
            'wins' => $w, 'draws' => $d, 'losses' => $l,
            'elo' => $premium ? P::elo($mine['id'], $sid) : null,
            'elo_last_delta' => $premium ? (int) ($history[0]['delta'] ?? 0) : 0,
            'rank' => $premium ? $rank : null,
            'total_teams' => count($rows),
            'city' => $mine['city'],
            'is_premium' => (bool) $premium,
        ];
    }

    /** Aktivitas terbaru untuk Beranda (maksimal 5). */
    public static function activities()
    {
        Auth::require();
        $mine = Auth::team();
        $matches = Database::all(
            'SELECT * FROM matches WHERE team_a_id = ? OR team_b_id = ? ORDER BY match_date DESC LIMIT 20',
            [$mine['id'], $mine['id']]
        );
        $items = [];
        foreach ($matches as $m) {
            $v = P::matchView($m, $mine['id']);
            if ($m['status'] === 'proposed' && $v['proposal_from_opponent']) {
                $items[] = ['text' => $v['opponent']['name'] . ' mengirim usulan jadwal', 'date' => $m['proposal_date'] ?? $m['match_date'], 'status' => 'Tinjau jadwal', 'link' => '/tim/pertandingan'];
            } elseif ($m['status'] === 'result_pending' && $v['result']) {
                $items[] = ['text' => "Hasil {$v['result']['score_a']}–{$v['result']['score_b']} vs {$v['opponent']['name']} dikirim", 'date' => $m['match_date'], 'status' => 'Perlu konfirmasi', 'link' => '/tim/pertandingan'];
            } elseif ($m['status'] === 'final' && $v['result']) {
                $my = $v['i_am_a'] ? $v['result']['score_a'] : $v['result']['score_b'];
                $op = $v['i_am_a'] ? $v['result']['score_b'] : $v['result']['score_a'];
                $items[] = ['text' => "{$v['result']['outcome']} {$my}–{$op} vs {$v['opponent']['name']}", 'date' => $m['match_date'], 'status' => 'Terkonfirmasi', 'link' => '/tim/pertandingan?tab=riwayat'];
            } elseif ($m['status'] === 'disputed') {
                $items[] = ['text' => "Sengketa hasil vs {$v['opponent']['name']}", 'date' => $m['match_date'], 'status' => 'Ditinjau admin', 'link' => '/tim/pertandingan'];
            }
        }
        usort($items, function ($a, $b) { return strcmp($b['date'], $a['date']); });
        return array_slice($items, 0, 5);
    }
}
