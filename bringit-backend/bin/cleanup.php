<?php
// Daily maintenance of short-lived security records (safe to run repeatedly).
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
foreach (glob(__DIR__ . '/../src/Core/*.php') as $file) require_once $file;
Database::run('DELETE FROM auth_tokens WHERE expires_at < DATE_SUB(NOW(),INTERVAL 30 DAY) OR used_at < DATE_SUB(NOW(),INTERVAL 30 DAY)');
Database::run('DELETE FROM auth_token_requests WHERE requested_at < DATE_SUB(NOW(),INTERVAL 30 DAY)');
Database::run('DELETE FROM auth_login_attempts WHERE updated_at < DATE_SUB(NOW(),INTERVAL 30 DAY)');
Database::run('DELETE FROM rate_limits WHERE window_started_at < DATE_SUB(NOW(),INTERVAL 2 DAY)');
fwrite(STDOUT, "Pembersihan data autentikasi lama selesai.\n");
