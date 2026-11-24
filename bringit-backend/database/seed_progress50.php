<?php
// Development-only admin account for UC-18/UC-19 review screens.
// Change or delete this account before exposing the application to other users.
error_reporting(E_ALL & ~E_DEPRECATED);
require __DIR__ . '/../src/Core/Database.php';

$email = 'admin@bringit.test';
$existing = Database::one('SELECT id,role FROM users WHERE LOWER(email)=LOWER(?)', [$email]);
if ($existing) {
    if ($existing['role'] !== 'admin') {
        fwrite(STDERR, "Email {$email} already belongs to a non-admin user. No changes made.\n");
        exit(1);
    }
    echo "Admin demo sudah tersedia: {$email}\n";
    exit(0);
}

Database::run(
    "INSERT INTO users (name,email,password,phone,role,status) VALUES (?,?,?,'','admin','verified')",
    ['Nadia Admin', $email, password_hash('bringit123', PASSWORD_DEFAULT)]
);
echo "Admin demo dibuat: {$email} (sandi awal: bringit123). Ganti sebelum aplikasi dibuka ke jaringan publik.\n";
