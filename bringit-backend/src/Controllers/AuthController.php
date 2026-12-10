<?php
// Registrasi, verifikasi email, autentikasi, dan pemulihan akun (UC-01/02).
class AuthController
{
    /** Hash bcrypt acak untuk menyamakan waktu respons login saat email tidak terdaftar. */
    const DUMMY_HASH = '$2y$10$047SZJeRNpWUGouBkBkqK.vdkrXB3OJGfwN/kd7TUuIicn6zrslVW';

    /**
     * Nomor HP/WhatsApp: angka dengan pemisah spasi atau tanda hubung (bukan tab/baris baru), awalan + opsional,
     * minimal 9 digit, dan maksimal 15 digit setelah dinormalisasi ke kode negara (batas E.164).
     */
    public static function validPhone($value)
    {
        if (!is_string($value) || !preg_match('/^\+?[0-9][0-9 -]{7,18}$/', trim($value))) return false;
        $digits = strlen(preg_replace('/\D+/', '', $value));
        return $digits >= 9 && strlen((string) self::normalizePhone($value)) <= 15;
    }

    /**
     * Bentuk kanonik nomor HP untuk cek duplikat: hanya angka, awalan internasional 00 dibuang,
     * awalan 0 atau 8 menjadi 62. "0812-3456-7890", "+62 812 3456 7890", "0062 812..." dianggap sama.
     */
    public static function normalizePhone($value)
    {
        $digits = preg_replace('/\D+/', '', is_scalar($value) ? (string) $value : '');
        if (str_starts_with($digits, '00')) $digits = substr($digits, 2);
        if ($digits === '') return null;
        if ($digits[0] === '0') return '62' . substr($digits, 1);
        if ($digits[0] === '8') return '62' . $digits;
        return $digits;
    }

    /** True bila nomor HP sudah dipakai akun lain yang belum dihapus. */
    public static function phoneTaken($phone, $exceptUserId = 0)
    {
        $normalized = self::normalizePhone($phone);
        if ($normalized === null) return false;
        return (bool) Database::one("SELECT id FROM users WHERE phone_normalized=? AND id<>? AND status<>'deleted' LIMIT 1", [$normalized, (int) $exceptUserId]);
    }

    /** Pesan aturan kata sandi (dipakai registrasi, atur ulang, dan ganti sandi). */
    const PASSWORD_RULE = 'Minimal 8 dan maksimal 72 karakter, termasuk huruf dan angka.';

    /**
     * 8-72 byte, berisi huruf dan angka. Batas 72 karena bcrypt (password_hash) diam-diam
     * mengabaikan byte setelah ke-72, sehingga sandi lebih panjang tidak benar-benar diperiksa utuh.
     */
    private static function validPassword($value)
    {
        return is_string($value) && strlen($value) <= 72 && preg_match('/^(?=.*[A-Za-z])(?=.*\d).{8,}$/', $value);
    }

    /** Masa berlaku dan batas salah input kode atur ulang kata sandi. */
    const RESET_CODE_MINUTES = 15;
    const RESET_CODE_MAX_ATTEMPTS = 5;

    private static function storeToken($userId, $purpose, $hash, $seconds)
    {
        Database::run(
            'INSERT INTO auth_tokens (user_id,purpose,token_hash,expires_at,created_at,used_at,attempts) VALUES (?,?,?,?,NOW(),NULL,0)
             ON DUPLICATE KEY UPDATE token_hash=VALUES(token_hash),expires_at=VALUES(expires_at),created_at=NOW(),used_at=NULL,attempts=0',
            [(int) $userId, $purpose, $hash, date('Y-m-d H:i:s', time() + $seconds)]
        );
        Database::run('INSERT INTO auth_token_requests (user_id,purpose,requested_at) VALUES (?,?,NOW())', [(int) $userId,$purpose]);
    }

    private static function issueToken($userId, $purpose, $hours)
    {
        $token = bin2hex(random_bytes(32));
        self::storeToken($userId, $purpose, hash('sha256', $token), $hours * 3600);
        return $token;
    }

    /** Hash kode atur ulang; id pengguna ikut di-hash agar kode yang sama milik akun lain tidak bertabrakan. */
    private static function resetCodeHash($userId, $code)
    {
        return hash('sha256', 'reset_password|' . (int) $userId . '|' . $code);
    }

    private static function issueResetCode($userId)
    {
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        self::storeToken($userId, 'reset_password', self::resetCodeHash($userId, $code), self::RESET_CODE_MINUTES * 60);
        return $code;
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
        // Batasi percobaan dengan email/nomor yang sudah terdaftar agar tidak dipakai untuk menebak data akun lain.
        RateLimit::guard('register_dup_ip', RateLimit::clientIp(), 20, 3600, 'Terlalu banyak percobaan pendaftaran dari jaringan ini. Coba lagi dalam 1 jam.');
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
        if (!self::validPassword($password)) $errors['password'] = self::PASSWORD_RULE;
        // UC-01: nomor HP wajib untuk tim karena dipakai lawan untuk koordinasi via WhatsApp.
        $phoneInput = is_string($body['phone'] ?? null) ? trim($body['phone']) : '';
        if ($role === 'team' && $phoneInput === '') $errors['phone'] = 'Nomor HP/WhatsApp wajib diisi.';
        elseif ($phoneInput !== '' && !self::validPhone($phoneInput)) $errors['phone'] = 'Nomor HP tidak valid.';
        if ($errors) Http::fail(422, 'Periksa kembali data yang diisi.', $errors);
        $duplicates = [];
        if (Database::one('SELECT id FROM users WHERE email=?', [$email])) $duplicates['email'] = 'Email sudah terdaftar.';
        if ($phoneInput !== '' && self::phoneTaken($phoneInput)) $duplicates['phone'] = 'Nomor HP sudah terdaftar di akun lain.';
        if ($duplicates) {
            RateLimit::record('register_dup_ip', RateLimit::clientIp(), 3600);
            $message = isset($duplicates['email'])
                ? 'Email sudah terdaftar. Silakan masuk atau gunakan email lain.'
                : 'Nomor HP sudah terdaftar di akun lain. Gunakan nomor lain atau masuk ke akun Anda.';
            Http::fail(409, $message, $duplicates);
        }

        $city = is_string($body['city'] ?? null) && trim($body['city']) !== '' ? trim($body['city']) : 'Bandung';
        $phone = $phoneInput;
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            Database::run('INSERT INTO users (name,email,password,phone,phone_normalized,role,status,email_verified) VALUES (?,?,?,?,?,?,\'pending\',0)', [$name,$email,password_hash($password,PASSWORD_DEFAULT),$phone,self::normalizePhone($phone),$role]);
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
            $code = self::issueResetCode($user['id']);
            try { Emailer::sendPasswordResetCode($email, $user['name'], $code, self::RESET_CODE_MINUTES); }
            catch (Throwable $error) { error_log('BRINGIT password reset email delivery failed: ' . $error->getMessage()); }
        }
        return ['message' => 'Jika email terdaftar, kode atur ulang kata sandi 6 digit akan dikirim ke email tersebut.'];
    }

    /**
     * UC-02 atur ulang kata sandi dengan kode 6 digit dari email. Kode berlaku 15 menit,
     * hangus setelah 5 kali salah, dan pesan gagal tidak membedakan email tak terdaftar.
     */
    public static function resetPassword()
    {
        $ip = RateLimit::clientIp();
        RateLimit::guard('reset_fail_ip', $ip, 20, 3600, 'Terlalu banyak percobaan kode dari jaringan ini. Coba lagi dalam 1 jam.');
        $body = Http::body();
        $email = strtolower(trim(is_string($body['email'] ?? null) ? $body['email'] : ''));
        $code = is_string($body['code'] ?? null) ? preg_replace('/\s+/', '', $body['code']) : '';
        $password = $body['password'] ?? '';
        $errors = [];
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors['email'] = 'Masukkan email yang valid.';
        if (!preg_match('/^\d{6}$/', $code)) $errors['code'] = 'Kode terdiri dari 6 angka.';
        if (!self::validPassword($password)) $errors['password'] = self::PASSWORD_RULE;
        if ($errors) Http::fail(422, 'Periksa kembali data yang diisi.', $errors);

        $invalid = 'Kode tidak valid atau sudah kedaluwarsa. Minta kode baru.';
        $user = Database::one("SELECT id,email FROM users WHERE email=? AND status<>'deleted'", [$email]);
        if (!$user) {
            RateLimit::record('reset_fail_ip', $ip, 3600);
            Http::fail(422, $invalid, ['code' => $invalid]);
        }
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $row = Database::one("SELECT * FROM auth_tokens WHERE user_id=? AND purpose='reset_password' FOR UPDATE", [$user['id']]);
            $usable = $row && !$row['used_at'] && strtotime($row['expires_at']) > time() && (int) $row['attempts'] < self::RESET_CODE_MAX_ATTEMPTS;
            if (!$usable || !hash_equals($row['token_hash'], self::resetCodeHash($user['id'], $code))) {
                $left = 0;
                if ($usable) {
                    $attempts = (int) $row['attempts'] + 1;
                    $left = self::RESET_CODE_MAX_ATTEMPTS - $attempts;
                    Database::run('UPDATE auth_tokens SET attempts=?, used_at=IF(?<=0,NOW(),NULL) WHERE id=?', [$attempts, $left, $row['id']]);
                }
                $pdo->commit();
                RateLimit::record('reset_fail_ip', $ip, 3600);
                $message = $left > 0 ? "Kode salah. Sisa {$left} percobaan." : $invalid;
                Http::fail(422, $message, ['code' => $message]);
            }
            Database::run('UPDATE users SET password=?,auth_token_version=auth_token_version+1 WHERE id=?', [password_hash($password,PASSWORD_DEFAULT),$user['id']]);
            Database::run('DELETE FROM auth_login_attempts WHERE email_ref=?', [hash('sha256', strtolower($user['email']))]);
            Database::run('UPDATE auth_tokens SET used_at=NOW() WHERE user_id=? AND used_at IS NULL', [$user['id']]);
            $pdo->commit();
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $error;
        }
        return ['message' => 'Kata sandi berhasil diatur ulang. Silakan masuk dengan kata sandi baru.'];
    }

    public static function changePassword()
    {
        $user = Auth::require(false);
        $body = Http::body();
        if (!password_verify(Http::text($body, 'current_password'), $user['password'])) Http::fail(422, 'Kata sandi saat ini salah.', ['current_password' => 'Kata sandi saat ini salah.']);
        if (!self::validPassword($body['new_password'] ?? null)) Http::fail(422, 'Kata sandi baru tidak memenuhi syarat.', ['new_password' => self::PASSWORD_RULE]);
        Database::run('UPDATE users SET password=?,auth_token_version=auth_token_version+1 WHERE id=?', [password_hash($body['new_password'],PASSWORD_DEFAULT),$user['id']]);
        Database::run('UPDATE auth_tokens SET used_at=NOW() WHERE user_id=? AND used_at IS NULL', [$user['id']]);
        return ['message' => 'Kata sandi diperbarui. Silakan masuk kembali.'];
    }
}
