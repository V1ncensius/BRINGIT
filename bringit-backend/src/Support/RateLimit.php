<?php
/**
 * Pembatasan laju (rate limit) berbasis tabel rate_limits: jendela tetap per (bucket, subjek).
 * Subjek disimpan sebagai hash SHA-256 sehingga IP/email tidak tersimpan mentah.
 */
class RateLimit
{
    /** Alamat IP klien. Di belakang proxy Railway, REMOTE_ADDR adalah IP internal: pakai entri X-Forwarded-For terakhir (ditambahkan proxy tepercaya). */
    public static function clientIp()
    {
        $remote = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        $isInternal = $remote === '' || !filter_var($remote, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)
            || self::inCgnat($remote);
        if ($isInternal && !empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            $parts = array_map('trim', explode(',', (string) $_SERVER['HTTP_X_FORWARDED_FOR']));
            $last = end($parts);
            if (filter_var($last, FILTER_VALIDATE_IP)) return $last;
        }
        return $remote !== '' ? $remote : 'unknown';
    }

    private static function inCgnat($ip)
    {
        $long = ip2long($ip);
        return $long !== false && ($long & 0xFFC00000) === (ip2long('100.64.0.0') & 0xFFC00000);
    }

    private static function key($subject)
    {
        return hash('sha256', (string) $subject);
    }

    /** Jumlah hit pada jendela aktif (0 bila jendela sudah lewat). */
    public static function count($bucket, $subject, $seconds)
    {
        $row = Database::one('SELECT hits FROM rate_limits WHERE bucket=? AND subject_hash=? AND window_started_at >= DATE_SUB(NOW(), INTERVAL ? SECOND)',
            [$bucket, self::key($subject), (int) $seconds]);
        return $row ? (int) $row['hits'] : 0;
    }

    /** Tambah satu hit dan kembalikan jumlah hit pada jendela aktif. */
    public static function record($bucket, $subject, $seconds)
    {
        $s = (int) $seconds;
        Database::run("INSERT INTO rate_limits (bucket, subject_hash, hits, window_started_at) VALUES (?,?,1,NOW())
            ON DUPLICATE KEY UPDATE
              hits = IF(window_started_at < DATE_SUB(NOW(), INTERVAL {$s} SECOND), 1, hits + 1),
              window_started_at = IF(window_started_at < DATE_SUB(NOW(), INTERVAL {$s} SECOND), NOW(), window_started_at)",
            [$bucket, self::key($subject)]);
        return self::count($bucket, $subject, $s);
    }

    /** Catat hit; tolak dengan 429 bila melebihi $max dalam $seconds. */
    public static function hit($bucket, $subject, $max, $seconds, $message)
    {
        if (self::record($bucket, $subject, $seconds) > $max) self::tooMany($seconds, $message);
    }

    /** Tolak dengan 429 bila sudah mencapai $max (tanpa menambah hit). */
    public static function guard($bucket, $subject, $max, $seconds, $message)
    {
        if (self::count($bucket, $subject, $seconds) >= $max) self::tooMany($seconds, $message);
    }

    public static function tooMany($seconds, $message)
    {
        header('Retry-After: ' . (int) $seconds);
        Http::fail(429, $message, ['code' => 'RATE_LIMITED']);
    }
}
