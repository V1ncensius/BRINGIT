<?php
// Penjaga endpoint bertanda kunci: memastikan pemanggil adalah akun tim (SRS 1.3).
class Auth
{
    public static $user = null;
    public static $team = null;

    /** Wajib login; bila $mustBeTeam, peran harus 'team'. Mengembalikan user. */
    /** Header Authorization dari berbagai SAPI (Apache mod_php, CGI/rewrite, built-in server). */
    private static function authorizationHeader()
    {
        foreach (['HTTP_AUTHORIZATION', 'REDIRECT_HTTP_AUTHORIZATION'] as $key) {
            if (!empty($_SERVER[$key])) return (string) $_SERVER[$key];
        }
        if (function_exists('getallheaders')) {
            foreach (getallheaders() as $name => $value) {
                if (strcasecmp($name, 'Authorization') === 0) return (string) $value;
            }
        }
        return '';
    }

    public static function require($mustBeTeam = true)
    {
        $header = self::authorizationHeader();
        if (!preg_match('/^Bearer\s+(.+)$/i', trim($header), $m)) {
            Http::fail(401, 'Sesi berakhir. Silakan masuk kembali.');
        }
        $claims = Jwt::verify(trim($m[1]));
        if (!$claims) Http::fail(401, 'Sesi berakhir. Silakan masuk kembali.');
        $user = Database::one('SELECT * FROM users WHERE id = ?', [$claims['user_id']]);
        if (!$user) Http::fail(401, 'Sesi berakhir. Silakan masuk kembali.');
        if ($user['status'] === 'deleted' || !empty($user['deleted_at'])) Http::fail(401, 'Akun ini telah dihapus.');
        if (isset($user['email_verified']) && !(int) $user['email_verified']) Http::fail(403, 'Verifikasi email Anda sebelum menggunakan BRINGIT.', ['code' => 'EMAIL_UNVERIFIED']);
        if ((int) ($user['auth_token_version'] ?? 0) !== (int) $claims['version']) Http::fail(401, 'Sesi sudah diperbarui. Silakan masuk kembali.');
        if ($user['status'] === 'rejected') Http::fail(403, 'Akun ditolak dan tidak dapat menggunakan layanan.');
        if ($mustBeTeam && $user['role'] !== 'team') {
            Http::fail(403, 'Anda tidak memiliki akses ke fitur ini.');
        }
        self::$user = $user;
        return $user;
    }

    /** Tim milik pengguna yang sedang login (404 bila belum ada). */
    public static function team()
    {
        if (self::$team) return self::$team;
        $team = Database::one('SELECT * FROM teams WHERE user_id = ?', [self::$user['id']]);
        if (!$team) Http::fail(404, 'Profil tim belum dibuat.');
        self::$team = $team;
        return $team;
    }
}
