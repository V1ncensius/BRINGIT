<?php
// Create the first production administrator without demo credentials.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
foreach (glob(__DIR__ . '/../src/Core/*.php') as $file) require_once $file;
$email = strtolower(trim((string) getenv('ADMIN_EMAIL')));
$name = trim((string) (getenv('ADMIN_NAME') ?: 'BRINGIT Administrator'));
$password = (string) getenv('ADMIN_PASSWORD');
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 16) {
    fwrite(STDERR, "Set ADMIN_EMAIL and ADMIN_PASSWORD (minimum 16 characters) in the process environment.\n");
    exit(2);
}
if (Database::one('SELECT id FROM users WHERE email=?', [$email])) {
    fwrite(STDERR, "Email admin sudah digunakan; perintah tidak mengubah akun yang ada.\n");
    exit(1);
}
Database::run(
    "INSERT INTO users (name,email,password,role,status,email_verified) VALUES (?,?,?,'admin','verified',1)",
    [$name,$email,password_hash($password,PASSWORD_DEFAULT)]
);
fwrite(STDOUT, "Admin production berhasil dibuat: {$email}\n");
