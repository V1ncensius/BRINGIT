<?php
// Registrasi, verifikasi email, autentikasi, dan pemulihan akun (UC-01/02).
class AuthController
{
    /** Hash bcrypt acak untuk menyamakan waktu respons login saat email tidak terdaftar. */
    const DUMMY_HASH = '$2y$10$047SZJeRNpWUGouBkBkqK.vdkrXB3OJGfwN/kd7TUuIicn6zrslVW';

    /** Nomor HP/WhatsApp Indonesia: 9-16 karakter angka, spasi, tanda hubung, atau awalan +. */
    public static function validPhone($value)
    {
        return is_string($value) && preg_match('/^\+?[0-9][0-9\s-]{7,15}$/', trim($value)) && strlen(preg_replace('/\D+/', '', $value)) >= 9;
    }

    private static function validPassword($value)
    {
        return is_string($value) && preg_match('/^(?=.*[A-Za-z])(?=.*\d).{8,}$/', $value);
    }

    private static function issueToken($userId, $purpose, $hours)
    {
        $token = bin2hex(random_bytes(32));
        Database::run(
            'INSERT INTO auth_tokens (user_id,purpose,token_hash,expires_at,created_at,used_at) VALUES (?,?,?,?,NOW(),NULL)
             ON DUPLICATE KEY UPDATE token_hash=VALUES(token_hash),expires_at=VALUES(expires_at),created_at=NOW(),used_at=NULL',
            [(int) $userId, $purpose, hash('sha256', $token), date('Y-m-d H:i:s', time() + $hours * 3600)]
        );
        Database::run('INSERT INTO auth_token_requests (user_id,purpose,requested_at) VALUES (?,?,NOW())', [(int) $userId,$purpose]);
        return $token;
    }

    private static function tokenLimitReached($userId, $purpose)
    {
        return (int) (Database::one(
            'SELECT COUNT(*) total FROM auth_token_requests WHERE user_id=? AND purpose=? AND requested_at >= DATE_SUB(NOW(),INTERVAL 1 HOUR)',
            [(int) $userId, $purpose]
        )['total'] ?? 0) >= 3;
    }

    private static function validToken($token)
    {
        if (!is_string($token) || !preg_match('/^[a-f0-9]{64}$/i', $token)) return null;
        return Database::one('SELECT * FROM auth_tokens WHERE token_hash=? AND used_at IS NULL AND expires_at>NOW()', [hash('sha256', strtolower($token))]);
    }

    /** Hash untuk penguncian login per kombinasi email + IP (penyerang dari IP lain tidak bisa mengunci pemilik akun). */
    private static function attemptKey($email)
    {
        return hash('sha256', $email . '|' . RateLimit::clientIp());
    }

    private static function loginFailure($emailHash, $emailRef)
    {
        Database::run(
            "INSERT INTO auth_login_attempts (email_hash,email_ref,failed_attempts,window_started_at) VALUES (?,?,1,NOW())
             ON DUPLICATE KEY UPDATE
                failed_attempts=IF(window_started_at < DATE_SUB(NOW(),INTERVAL 15 MINUTE),1,LEAST(failed_attempts+1,5)),
                locked_until=IF(window_started_at < DATE_SUB(NOW(),INTERVAL 15 MINUTE),NULL,locked_until),
                window_started_at=IF(window_started_at < DATE_SUB(NOW(),INTERVAL 15 MINUTE),NOW(),window_started_at)",
            [$emailHash, $emailRef]
        );
        Database::run('UPDATE auth_login_attempts SET locked_until=DATE_ADD(NOW(),INTERVAL 15 MINUTE) WHERE email_hash=? AND failed_attempts>=5 AND (locked_until IS NULL OR locked_until<NOW())', [$emailHash]);
        if (random_int(1, 50) === 1) Database::run('DELETE FROM auth_login_attempts WHERE updated_at < DATE_SUB(NOW(),INTERVAL 30 DAY)');
    }

    public static function register()
    {
        // Cegah pembuatan akun massal dari satu alamat IP. Hanya akun yang berhasil dibuat yang dihitung,
        // sehingga pengguna yang salah mengisi formulir tidak ikut terblokir.
        RateLimit::guard('register_ip', RateLimit::clientIp(), 5, 3600, 'Terlalu banyak pendaftaran dari jaringan ini. Coba lagi dalam 1 jam.');
        $body = Http::body();
        $errors = [];
        $role = is_string($body['role'] ?? null) ? $body['role'] : '';
        $name = is_string($body['name'] ?? null) ? trim($body['name']) : '';
        $teamName = is_string($body['team_name'] ?? null) ? trim($body['team_name']) : '';
        $email = strtolower(trim(is_string($body['email'] ?? null) ? $body['email'] : ''));
        $password = is_string($body['password'] ?? null) ? $body['password'] : '';
        if (!in_array($role, ['team', 'referee', 'photographer'], true)) $errors['role'] = 'Pilih peran.';
        if ($name === '' || mb_strlen($name) > 100) $errors['name'] = 'Nama wajib diisi (maksimal 100 karakter).';
        if ($role === 'team' && ($teamName === '' || mb_strlen($teamName) > 100)) $errors['team_name'] = 'Nama tim wajib diisi (maksimal 100 karakter).';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 150) $errors['email'] = 'Format email tidak valid.';
        if (!self::validPassword($password)) $errors['password'] = 'Minimal 8 karakter, termasuk huruf dan angka.';
        // UC-01: nomor HP wajib untuk tim karena dipakai lawan untuk koordinasi via WhatsApp.
        $phoneInput = is_string($body['phone'] ?? null) ? trim($body['phone']) : '';
        if ($role === 'team' && $phoneInput === '') $errors['phone'] = 'Nomor HP/WhatsApp wajib diisi.';
        elseif ($phoneInput !== '' && !self::validPhone($phoneInput)) $errors['phone'] = 'Nomor HP tidak valid.';
        if ($errors) Http::fail(422, 'Periksa kembali data yang diisi.', $errors);
        if (Database::one('SELECT id FROM users WHERE email=?', [$email])) Http::fail(409, 'Email sudah terdaftar. Silakan masuk atau gunakan email lain.', ['email' => 'Email sudah terdaftar.']);

        $city = is_string($body['city'] ?? null) && trim($body['city']) !== '' ? trim($body['city']) : 'Bandung';
        $phone = is_string($body['phone'] ?? null) ? trim($body['phone']) : '';
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            Database::run('INSERT INTO users (name,email,password,phone,role,status,email_verified) VALUES (?,?,?,?,?,\'pending\',0)', [$name,$email,password_hash($password,PASSWORD_DEFAULT),$phone,$role]);
            $userId = Database::lastId();
            if ($role === 'team') {
                Database::run("INSERT INTO teams (user_id,team_name,city,level,players,verified,joined) VALUES (?,?,?,'Pemula',0,0,?)", [$userId,$teamName,$city,P::today()]);
                $teamId = Database::lastId();
                Database::run('INSERT INTO team_sports (team_id,sport_category_id) VALUES (?,1)', [$teamId]);
                Database::run('INSERT INTO elo_ratings (team_id,sport_category_id,rating,updated_at) VALUES (?,?,1000,?)', [$teamId,1,P::today()]);
            } else {
                Database::run("INSERT INTO provider_profiles (user_id,service_type,city,rate,specialization,verification_status) VALUES (?,?,?,0,?,'pending')", [$userId,$role,$city,'[]']);
            }
            $token = self::issueToken($userId, 'verify_email', 24);
            if ($role !== 'team') {
                foreach (Database::all("SELECT id FROM users WHERE role='admin' AND status='verified'") as $admin) Notifier::toUser($admin['id'], "Pendaftar baru menunggu verifikasi: {$name}.", '/admin/verifikasi');
            }
            $pdo->commit();
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $error;
        }
        RateLimit::record('register_ip', RateLimit::clientIp(), 3600);
        try {
            Emailer::sendVerification($email, $name, $token);
        } catch (Throwable $error) {
            error_log('BRINGIT verification email delivery failed: ' . $error->getMessage());
            Http::fail(503, 'Akun tersimpan, tetapi email verifikasi belum dapat dikirim. Coba kirim ulang setelah email server tersedia.');
        }
        return ['message' => 'Akun dibuat. Buka tautan verifikasi yang dikirim ke email Anda.', 'email_verification_required' => true];
    }

    public static function verifyEmail()
    {
        $body = Http::body();
        $token = $body['token'] ?? '';
        $record = self::validToken($token);
        if (!$record || $record['purpose'] !== 'verify_email') Http::fail(422, 'Tautan verifikasi tidak valid atau sudah kedaluwarsa.');
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $locked = Database::one('SELECT * FROM auth_tokens WHERE id=? FOR UPDATE', [$record['id']]);
            if (!$locked || $locked['used_at'] || strtotime($locked['expires_at']) <= time()) Http::fail(422, 'Tautan verifikasi tidak valid atau sudah kedaluwarsa.');
            Database::run('UPDATE users SET email_verified=1 WHERE id=?', [$record['user_id']]);
            Database::run('UPDATE auth_tokens SET used_at=NOW() WHERE id=?', [$record['id']]);
            $pdo->commit();
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $error;
        }
        return ['message' => 'Email berhasil diverifikasi. Silakan masuk dan lengkapi profil Anda; akun tampil di pencarian setelah diverifikasi admin.'];
    }

    public static function login()
    {
        $body = Http::body();
        $email = strtolower(trim(is_string($body['email'] ?? null) ? $body['email'] : ''));
        $password = is_string($body['password'] ?? null) ? $body['password'] : '';
        if ($email === '' || $password === '') Http::fail(422, 'Email dan kata sandi wajib diisi.');
        $ip = RateLimit::clientIp();
        $emailRef = hash('sha256', $email);
        $emailHash = self::attemptKey($email);
        // Batas per IP mencegah tebak kata sandi ke banyak akun; batas global per email mencegah serangan terdistribusi.
        RateLimit::guard('login_fail_ip', $ip, 30, 900, 'Terlalu banyak percobaan masuk dari jaringan ini. Coba lagi dalam 15 menit.');
        RateLimit::guard('login_fail_email', $emailRef, 100, 3600, 'Terlalu banyak percobaan masuk ke akun ini. Coba lagi nanti atau atur ulang kata sandi.');
        $lock = Database::one('SELECT locked_until FROM auth_login_attempts WHERE email_hash=? AND locked_until>NOW()', [$emailHash]);
        // UC-02: akun dikunci sementara dan pengguna diarahkan mengatur ulang kata sandi.
        if ($lock) Http::fail(429, 'Terlalu banyak percobaan masuk. Akun dikunci sementara selama 15 menit. Atur ulang kata sandi melalui "Lupa kata sandi" untuk membuka akses.', ['code' => 'LOGIN_LOCKED']);
        $user = Database::one('SELECT * FROM users WHERE email=?', [$email]);
        // Tetap jalankan password_verify walau email tidak ada agar waktu respons tidak membocorkan email terdaftar.
        $valid = password_verify($password, $user ? $user['password'] : self::DUMMY_HASH);
        if (!$user || !$valid) {
            self::loginFailure($emailHash, $emailRef);
            RateLimit::record('login_fail_ip', $ip, 900);
            RateLimit::record('login_fail_email', $emailRef, 3600);
            Http::fail(401, 'Email atau kata sandi salah.');
        }
        Database::run('DELETE FROM auth_login_attempts WHERE email_hash=?', [$emailHash]);
        if (isset($user['email_verified']) && !(int) $user['email_verified']) Http::fail(403, 'Verifikasi email Anda terlebih dahulu.', ['code' => 'EMAIL_UNVERIFIED']);
        if ($user['status'] === 'deleted' || !empty($user['deleted_at'])) Http::fail(403, 'Akun ini telah dihapus.', ['code' => 'ACCOUNT_DELETED']);
        // UC-01 langkah 7: setelah email diverifikasi, akun dapat masuk. Verifikasi admin (FR-21)
        // membatasi visibilitas dan aksi utama (tampil di pencarian, mengirim undangan, menerima pesanan).
        if ($user['status'] === 'rejected') {
            $note = trim((string) ($user['verification_note'] ?? ''));
            Http::fail(403, 'Verifikasi akun ditolak admin.' . ($note !== '' ? " Alasan: {$note}" : '') . ' Hubungi bantuan BRINGIT untuk informasi lebih lanjut.', ['code' => 'ACCOUNT_REJECTED']);
        }
        return ['token' => Jwt::issue($user['id'], $user['auth_token_version'] ?? 0), 'user' => P::publicUser($user)];
    }

    public static function me()
    {
        return P::publicUser(Auth::require(false));
    }

    public static function logout()
    {
        $user = Auth::require(false);
        Database::run('UPDATE users SET auth_token_version=auth_token_version+1 WHERE id=?', [$user['id']]);
        return ['ok' => true];
    }

    public static function resendVerification()
    {
        RateLimit::hit('email_ip', RateLimit::clientIp(), 10, 3600, 'Terlalu banyak permintaan email dari jaringan ini. Coba lagi dalam 1 jam.');
        $body = Http::body();
        $email = strtolower(trim(is_string($body['email'] ?? null) ? $body['email'] : ''));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) Http::fail(422, 'Masukkan email yang valid.');
        $user = Database::one('SELECT id,name,email,email_verified FROM users WHERE email=?', [$email]);
        if ($user && !(int) $user['email_verified'] && !self::tokenLimitReached($user['id'], 'verify_email')) {
            $token = self::issueToken($user['id'], 'verify_email', 24);
            try { Emailer::sendVerification($email, $user['name'], $token); }
            catch (Throwable $error) { error_log('BRINGIT verification email delivery failed: ' . $error->getMessage()); }
        }
        return ['message' => 'Jika akun memerlukan verifikasi, tautan akan dikirim ke email terdaftar.'];
    }

    public static function forgotPassword()
    {
        RateLimit::hit('email_ip', RateLimit::clientIp(), 10, 3600, 'Terlalu banyak permintaan email dari jaringan ini. Coba lagi dalam 1 jam.');
        $body = Http::body();
        $email = strtolower(trim(is_string($body['email'] ?? null) ? $body['email'] : ''));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) Http::fail(422, 'Masukkan email yang valid.');
        $user = Database::one('SELECT id,name,email,email_verified FROM users WHERE email=?', [$email]);
        if ($user && (int) $user['email_verified'] && !self::tokenLimitReached($user['id'], 'reset_password')) {
            $token = self::issueToken($user['id'], 'reset_password', 1);
            try { Emailer::sendPasswordReset($email, $user['name'], $token); }
            catch (Throwable $error) { error_log('BRINGIT password reset email delivery failed: ' . $error->getMessage()); }
        }
        return ['message' => 'Jika email terdaftar, tautan atur ulang kata sandi akan dikirim.'];
    }

    public static function resetPassword()
    {
        $body = Http::body();
        $token = $body['token'] ?? '';
        $password = $body['password'] ?? '';
        if (!self::validPassword($password)) Http::fail(422, 'Kata sandi baru tidak memenuhi syarat.', ['password' => 'Minimal 8 karakter, termasuk huruf dan angka.']);
        $record = self::validToken($token);
        if (!$record || $record['purpose'] !== 'reset_password') Http::fail(422, 'Tautan atur ulang tidak valid atau sudah kedaluwarsa.');
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $locked = Database::one('SELECT * FROM auth_tokens WHERE id=? FOR UPDATE', [$record['id']]);
            if (!$locked || $locked['used_at'] || strtotime($locked['expires_at']) <= time()) Http::fail(422, 'Tautan atur ulang tidak valid atau sudah kedaluwarsa.');
            Database::run('UPDATE users SET password=?,auth_token_version=auth_token_version+1 WHERE id=?', [password_hash($password,PASSWORD_DEFAULT),$record['user_id']]);
            $account = Database::one('SELECT email FROM users WHERE id=?', [$record['user_id']]);
            if ($account) Database::run('DELETE FROM auth_login_attempts WHERE email_ref=?', [hash('sha256', strtolower($account['email']))]);
            Database::run('UPDATE auth_tokens SET used_at=NOW() WHERE user_id=? AND used_at IS NULL', [$record['user_id']]);
            $pdo->commit();
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $error;
        }
        return ['message' => 'Kata sandi berhasil diatur ulang. Silakan masuk kembali.'];
    }

    public static function changePassword()
    {
        $user = Auth::require(false);
        $body = Http::body();
        if (!password_verify($body['current_password'] ?? '', $user['password'])) Http::fail(422, 'Kata sandi saat ini salah.', ['current_password' => 'Kata sandi saat ini salah.']);
        if (!self::validPassword($body['new_password'] ?? null)) Http::fail(422, 'Kata sandi baru tidak memenuhi syarat.', ['new_password' => 'Minimal 8 karakter, termasuk huruf dan angka.']);
        Database::run('UPDATE users SET password=?,auth_token_version=auth_token_version+1 WHERE id=?', [password_hash($body['new_password'],PASSWORD_DEFAULT),$user['id']]);
        Database::run('UPDATE auth_tokens SET used_at=NOW() WHERE user_id=? AND used_at IS NULL', [$user['id']]);
        return ['message' => 'Kata sandi diperbarui. Silakan masuk kembali.'];
    }
}
