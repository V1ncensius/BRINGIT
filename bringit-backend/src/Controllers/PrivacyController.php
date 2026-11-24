<?php
// Self-service data access and account deletion requests (NFR-12).
class PrivacyController
{
    public static function requests()
    {
        $user = Auth::require(false);
        return Database::all(
            'SELECT code,request_type,status,requested_at,updated_at,completed_at,admin_note FROM privacy_requests WHERE user_id=? ORDER BY requested_at DESC',
            [(int) $user['id']]
        );
    }

    public static function createRequest()
    {
        $user = Auth::require(false);
        $body = Http::body();
        $type = (string) ($body['request_type'] ?? '');
        if (!in_array($type, ['export','deletion'], true)) Http::fail(422, 'Jenis permintaan privasi tidak dikenal.');
        if ($type === 'deletion' && !password_verify((string) ($body['password'] ?? ''), $user['password'])) {
            Http::fail(422, 'Kata sandi tidak sesuai.', ['password' => 'Konfirmasi identitas gagal.']);
        }
        $existing = Database::one(
            "SELECT code,status FROM privacy_requests WHERE user_id=? AND request_type=? AND status IN ('received','reviewing') ORDER BY id DESC LIMIT 1",
            [(int) $user['id'], $type]
        );
        if ($existing) return ['message' => 'Permintaan serupa masih diproses.', 'request' => $existing];

        $code = 'PR-' . strtoupper(bin2hex(random_bytes(4)));
        $status = $type === 'export' ? 'completed' : 'received';
        Database::run(
            'INSERT INTO privacy_requests (code,user_id,request_type,status,completed_at) VALUES (?,?,?,?,?)',
            [$code,(int) $user['id'],$type,$status,$type === 'export' ? date('Y-m-d H:i:s') : null]
        );
        return [
            'message' => $type === 'export' ? 'Permintaan ekspor siap diunduh.' : 'Permintaan penghapusan diterima untuk ditinjau.',
            'request' => ['code' => $code,'request_type' => $type,'status' => $status],
        ];
    }

    public static function export()
    {
        $user = Auth::require(false);
        $id = (int) $user['id'];
        $data = [
            'generated_at' => date(DATE_ATOM),
            'format' => 'bringit-personal-data-v1',
            'account' => [
                'name' => $user['name'], 'email' => $user['email'], 'phone' => $user['phone'],
                'role' => $user['role'], 'status' => $user['status'], 'created_at' => $user['created_at'] ?? null,
            ],
            'notifications' => Database::all('SELECT message,link,is_read,created_at FROM notifications WHERE user_id=? ORDER BY id DESC', [$id]),
        ];

        if ($user['role'] === 'team') {
            $team = Database::one('SELECT id,team_name,city,area,level,players,venue,schedule,about,joined FROM teams WHERE user_id=?', [$id]);
            $data['team'] = $team;
            if ($team) {
                $data['sports'] = Database::all('SELECT s.name FROM team_sports ts JOIN sport_categories s ON s.id=ts.sport_category_id WHERE ts.team_id=?', [(int) $team['id']]);
                $data['ratings'] = Database::all('SELECT s.name sport,r.rating,r.updated_at FROM elo_ratings r JOIN sport_categories s ON s.id=r.sport_category_id WHERE r.team_id=?', [(int) $team['id']]);
                $data['bookings'] = Database::all('SELECT code,match_label,booking_date,booking_time,duration,location,status,price,created_at FROM service_bookings WHERE team_id=? ORDER BY id DESC', [(int) $team['id']]);
                $data['reviews'] = Database::all('SELECT rating,comment,created_at FROM service_reviews WHERE team_id=? ORDER BY id DESC', [(int) $team['id']]);
                $data['matches'] = Database::all('SELECT m.code,m.match_date,m.match_time,m.duration,m.location,m.status,r.score_a,r.score_b FROM matches m LEFT JOIN match_results r ON r.match_id=m.id WHERE m.team_a_id=? OR m.team_b_id=? ORDER BY m.match_date DESC', [(int) $team['id'],(int) $team['id']]);
                $data['payments'] = Database::all('SELECT code,booking_type,booking_code,amount,method,status,created_at FROM payments WHERE team_id=? ORDER BY id DESC', [(int) $team['id']]);
            }
        } elseif (in_array($user['role'], ['referee','photographer'], true)) {
            $provider = Database::one('SELECT id,service_type,city,rate,specialization,license,experience_years,duration,package_description,delivery,portfolio,bio,verification_status FROM provider_profiles WHERE user_id=?', [$id]);
            $data['provider'] = $provider;
            if ($provider) {
                $data['bookings'] = Database::all('SELECT code,match_label,booking_date,booking_time,duration,location,status,price,created_at FROM service_bookings WHERE provider_id=? ORDER BY id DESC', [(int) $provider['id']]);
                $data['reviews'] = Database::all('SELECT rating,comment,created_at FROM service_reviews WHERE provider_id=? ORDER BY id DESC', [(int) $provider['id']]);
                $data['payments'] = Database::all('SELECT p.code,p.booking_type,p.booking_code,p.amount,p.method,p.status,p.created_at FROM payments p JOIN service_bookings b ON b.code=p.booking_code WHERE b.provider_id=? ORDER BY p.id DESC', [(int) $provider['id']]);
            }
            $data['verification_files'] = Database::all('SELECT f.file_kind,s.name sport,f.file_name,f.mime_type,f.file_size,f.created_at FROM provider_verification_files f LEFT JOIN sport_categories s ON s.id=f.sport_category_id WHERE f.user_id=? ORDER BY f.created_at', [$id]);
        }
        return $data;
    }
}
