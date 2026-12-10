<?php
// Plain-text SMTP delivery without adding a runtime package dependency.
class Emailer
{
    private static function smtpRead($socket, array $expected)
    {
        $response = '';
        do {
            $line = fgets($socket, 4096);
            if ($line === false) throw new RuntimeException('Koneksi SMTP terputus.');
            $response .= $line;
        } while (isset($line[3]) && $line[3] === '-');
        $code = (int) substr($line, 0, 3);
        if (!in_array($code, $expected, true)) throw new RuntimeException('Server SMTP menolak perintah (kode ' . $code . ').');
        return $response;
    }

    private static function smtpCommand($socket, $command, array $expected)
    {
        if (fwrite($socket, $command . "\r\n") === false) throw new RuntimeException('Gagal mengirim perintah SMTP.');
        return self::smtpRead($socket, $expected);
    }

    public static function send($to, $subject, $text)
    {
        $config = require dirname(__DIR__, 2) . '/config.php';
        $appEnv = strtolower((string) ($config['app_env'] ?? getenv('APP_ENV') ?: 'local'));
        $host = trim((string) ($config['mail_host'] ?? getenv('MAIL_HOST') ?: ''));
        $driver = strtolower((string) ($config['mail_driver'] ?? getenv('MAIL_DRIVER') ?: 'smtp'));
        if ($driver === 'log') { self::sendToLog($to, $subject, $text); return; }
        if ($driver === 'brevo') { self::sendViaBrevo($config, $to, $subject, $text); return; }
        if ($host === '') {
            if ($appEnv !== 'local') throw new RuntimeException('SMTP belum dikonfigurasi.');
            $dir = dirname(__DIR__, 2) . '/storage';
            if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) throw new RuntimeException('Folder email lokal tidak dapat dibuat.');
            $entry = sprintf("[%s] To: %s\nSubject: %s\n%s\n---\n", date(DATE_ATOM), $to, $subject, $text);
            if (file_put_contents($dir . '/dev-mailbox.log', $entry, FILE_APPEND | LOCK_EX) === false) throw new RuntimeException('Email lokal tidak dapat disimpan.');
            return;
        }

        $port = (int) ($config['mail_port'] ?? getenv('MAIL_PORT') ?: 587);
        $encryption = strtolower((string) ($config['mail_encryption'] ?? getenv('MAIL_ENCRYPTION') ?: 'tls'));
        $username = (string) ($config['mail_username'] ?? getenv('MAIL_USERNAME') ?: '');
        $password = (string) ($config['mail_password'] ?? getenv('MAIL_PASSWORD') ?: '');
        $from = trim((string) ($config['mail_from_email'] ?? getenv('MAIL_FROM_EMAIL') ?: ''));
        $fromName = trim((string) ($config['mail_from_name'] ?? getenv('MAIL_FROM_NAME') ?: 'BRINGIT'));
        if (!filter_var($to, FILTER_VALIDATE_EMAIL) || !filter_var($from, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Alamat email SMTP tidak valid.');
        if (preg_match('/[\r\n]/', $fromName)) throw new RuntimeException('Nama pengirim email tidak valid.');
        if (!in_array($encryption, ['tls', 'ssl'], true)) throw new RuntimeException('Enkripsi SMTP harus tls atau ssl.');

        $transport = $encryption === 'ssl' ? 'ssl://' : 'tcp://';
        $context = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true]]);
        $socket = @stream_socket_client($transport . $host . ':' . $port, $errno, $error, 15, STREAM_CLIENT_CONNECT, $context);
        if (!$socket) throw new RuntimeException('Tidak dapat terhubung ke server SMTP.');
        stream_set_timeout($socket, 15);
        try {
            self::smtpRead($socket, [220]);
            self::smtpCommand($socket, 'EHLO bringit.local', [250]);
            if ($encryption === 'tls') {
                self::smtpCommand($socket, 'STARTTLS', [220]);
                if (!stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) throw new RuntimeException('TLS SMTP gagal diaktifkan.');
                self::smtpCommand($socket, 'EHLO bringit.local', [250]);
            }
            if ($username !== '') {
                self::smtpCommand($socket, 'AUTH LOGIN', [334]);
                self::smtpCommand($socket, base64_encode($username), [334]);
                self::smtpCommand($socket, base64_encode($password), [235]);
            }
            self::smtpCommand($socket, 'MAIL FROM:<' . $from . '>', [250]);
            self::smtpCommand($socket, 'RCPT TO:<' . $to . '>', [250, 251]);
            self::smtpCommand($socket, 'DATA', [354]);
            $body = str_replace(["\r\n", "\r"], "\n", (string) $text);
            $body = preg_replace('/(^|\n)\./', '$1..', $body);
            $headers = [
                'From: ' . '=?UTF-8?B?' . base64_encode($fromName) . '?= <' . $from . '>',
                'To: <' . $to . '>',
                'Subject: =?UTF-8?B?' . base64_encode((string) $subject) . '?=',
                'MIME-Version: 1.0',
                'Content-Type: text/plain; charset=UTF-8',
                'Content-Transfer-Encoding: 8bit',
                'Date: ' . date(DATE_RFC2822),
            ];
            if (fwrite($socket, implode("\r\n", $headers) . "\r\n\r\n" . str_replace("\n", "\r\n", $body) . "\r\n.\r\n") === false) throw new RuntimeException('Isi email gagal dikirim.');
            self::smtpRead($socket, [250]);
            self::smtpCommand($socket, 'QUIT', [221]);
        } finally {
            fclose($socket);
        }
    }

    /** Demo driver: writes the message (including verification links) to the server log instead of sending it. */
    private static function sendToLog($to, $subject, $text)
    {
        error_log(sprintf("BRINGIT MAIL (log driver) To: %s | Subject: %s\n%s", $to, $subject, $text));
    }

    /** Brevo transactional e-mail over HTTPS, for hosts that block outbound SMTP ports (e.g. Railway). */
    private static function sendViaBrevo(array $config, $to, $subject, $text)
    {
        $key = trim((string) ($config['brevo_api_key'] ?? getenv('BREVO_API_KEY') ?: ''));
        $from = trim((string) ($config['mail_from_email'] ?? getenv('MAIL_FROM_EMAIL') ?: ''));
        $fromName = trim((string) ($config['mail_from_name'] ?? getenv('MAIL_FROM_NAME') ?: 'BRINGIT'));
        if ($key === '') throw new RuntimeException('BREVO_API_KEY belum dikonfigurasi.');
        if (!filter_var($to, FILTER_VALIDATE_EMAIL) || !filter_var($from, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Alamat email tidak valid.');
        $curl = curl_init('https://api.brevo.com/v3/smtp/email');
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => ['Accept: application/json', 'Content-Type: application/json', 'api-key: ' . $key],
            CURLOPT_POSTFIELDS => json_encode([
                'sender' => ['name' => $fromName, 'email' => $from],
                'to' => [['email' => $to]],
                'subject' => (string) $subject,
                'textContent' => (string) $text,
            ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 20,
        ]);
        $body = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
        $error = curl_error($curl);
        curl_close($curl);
        if ($body === false) throw new RuntimeException('Tidak dapat terhubung ke Brevo: ' . $error);
        if ($status < 200 || $status >= 300) {
            $data = json_decode((string) $body, true);
            $detail = is_array($data) ? (string) ($data['message'] ?? '') : '';
            throw new RuntimeException('Brevo menolak email (HTTP ' . $status . '): ' . $detail);
        }
    }

    public static function sendVerification($email, $name, $token)
    {
        $config = require dirname(__DIR__, 2) . '/config.php';
        $base = rtrim((string) ($config['frontend_url'] ?? 'http://127.0.0.1:5173'), '/');
        $url = $base . '/verifikasi-email?token=' . rawurlencode((string) $token);
        self::send($email, 'Verifikasi email BRINGIT', "Halo {$name},\n\nVerifikasi email untuk mengaktifkan akun BRINGIT:\n{$url}\n\nTautan berlaku selama 24 jam. Jika Anda tidak mendaftar, abaikan email ini.");
    }

    /** Kode 6 digit untuk atur ulang kata sandi. Tautan hanya membuka formulir; kode tetap harus diketik. */
    public static function sendPasswordResetCode($email, $name, $code, $minutes)
    {
        $config = require dirname(__DIR__, 2) . '/config.php';
        $base = rtrim((string) ($config['frontend_url'] ?? 'http://127.0.0.1:5173'), '/');
        $url = $base . '/reset-password?email=' . rawurlencode((string) $email);
        self::send($email, "Kode atur ulang kata sandi BRINGIT: {$code}", "Halo {$name},\n\nKode atur ulang kata sandi BRINGIT Anda:\n\n    {$code}\n\nMasukkan kode ini di halaman atur ulang kata sandi:\n{$url}\n\nKode berlaku {$minutes} menit dan hangus setelah 5 kali salah. Jangan berikan kode ini kepada siapa pun, termasuk yang mengaku dari BRINGIT.\nJika Anda tidak meminta atur ulang kata sandi, abaikan email ini; kata sandi Anda tidak berubah.");
    }
}
