<?php
// Environment-driven configuration. Never commit deployment secrets.
$env = static function ($name, $default = '') {
    $value = getenv($name);
    return $value === false ? $default : $value;
};
$appEnv = strtolower((string) $env('APP_ENV', 'local'));
$jwtSecret = (string) $env('JWT_SECRET', '');
if ($appEnv === 'production' && strlen($jwtSecret) < 32) {
    throw new RuntimeException('JWT_SECRET wajib diisi dengan minimal 32 karakter pada production.');
}
$paymentMode = strtolower((string) $env('PAYMENT_MODE', 'sandbox'));
if ($appEnv === 'production') {
    if ($env('DB_PASSWORD') === '') throw new RuntimeException('DB_PASSWORD wajib diisi pada production.');
    $mailDriver = strtolower((string) $env('MAIL_DRIVER', 'smtp'));
    if (!in_array($mailDriver, ['smtp', 'brevo', 'log'], true)) throw new RuntimeException('MAIL_DRIVER harus smtp, brevo, atau log.');
    if ($mailDriver === 'smtp' && ($env('MAIL_HOST') === '' || !filter_var($env('MAIL_FROM_EMAIL'), FILTER_VALIDATE_EMAIL))) throw new RuntimeException('MAIL_HOST dan MAIL_FROM_EMAIL wajib dikonfigurasi pada production.');
    if ($mailDriver === 'brevo' && ($env('BREVO_API_KEY') === '' || !filter_var($env('MAIL_FROM_EMAIL'), FILTER_VALIDATE_EMAIL))) throw new RuntimeException('BREVO_API_KEY dan MAIL_FROM_EMAIL wajib dikonfigurasi untuk MAIL_DRIVER=brevo.');
    if (strpos((string) $env('CORS_ORIGIN'), 'https://') !== 0 || strpos((string) $env('FRONTEND_URL'), 'https://') !== 0) throw new RuntimeException('CORS_ORIGIN dan FRONTEND_URL wajib memakai HTTPS pada production.');
    if ($paymentMode !== 'sandbox' || !preg_match('/^(SB-)?Mid-server-/', (string) $env('MIDTRANS_SERVER_KEY'))) throw new RuntimeException('Rilis ini hanya mendukung Midtrans Sandbox; konfigurasi Server Key sandbox wajib diisi.');
}

return [
    'app_env' => $appEnv,
    'app_debug' => filter_var($env('APP_DEBUG', $appEnv === 'local' ? '1' : '0'), FILTER_VALIDATE_BOOLEAN),
    'db' => [
        'host' => $env('DB_HOST', '127.0.0.1'),
        'port' => (int) $env('DB_PORT', '3306'),
        'name' => $env('DB_NAME', 'bringit'),
        'user' => $env('DB_USER', 'bringit'),
        'pass' => $env('DB_PASSWORD', ''),
    ],
    'jwt_secret' => $jwtSecret,
    'cors_origin' => rtrim((string) $env('CORS_ORIGIN', 'http://127.0.0.1:5173'), '/'),
    'payment_mode' => $paymentMode,
    'midtrans_server_key' => $env('MIDTRANS_SERVER_KEY', ''),
    'midtrans_notification_url' => $env('MIDTRANS_NOTIFICATION_URL', ''),
    // 0 mengikuti masa berlaku default Midtrans. Nilai 5-10080 hanya untuk pengujian Sandbox.
    'midtrans_expiry_minutes' => (int) $env('MIDTRANS_EXPIRY_MINUTES', '0'),
    'frontend_url' => rtrim((string) $env('FRONTEND_URL', 'http://127.0.0.1:5173'), '/'),
    'mail_driver' => strtolower((string) $env('MAIL_DRIVER', 'smtp')),
    'brevo_api_key' => $env('BREVO_API_KEY', ''),
    'mail_host' => $env('MAIL_HOST', ''),
    'mail_port' => (int) $env('MAIL_PORT', '587'),
    'mail_encryption' => strtolower((string) $env('MAIL_ENCRYPTION', 'tls')),
    'mail_username' => $env('MAIL_USERNAME', ''),
    'mail_password' => $env('MAIL_PASSWORD', ''),
    'mail_from_email' => $env('MAIL_FROM_EMAIL', ''),
    'mail_from_name' => $env('MAIL_FROM_NAME', 'BRINGIT'),
];
