<?php
// API bootstrap. Production errors are logged and returned as a generic JSON response.
error_reporting(E_ALL & ~E_DEPRECATED);
ini_set('display_errors', '0');
date_default_timezone_set('Asia/Jakarta');

$cfg = [];
try { $cfg = require __DIR__ . '/../config.php'; }
catch (Throwable $error) { error_log('BRINGIT configuration could not be loaded: ' . $error->getMessage()); }

$allowedOrigin = rtrim((string) ($cfg['cors_origin'] ?? ''), '/');
$requestOrigin = rtrim((string) ($_SERVER['HTTP_ORIGIN'] ?? ''), '/');
if ($requestOrigin !== '' && $allowedOrigin !== '' && hash_equals($allowedOrigin, $requestOrigin)) {
    header('Access-Control-Allow-Origin: ' . $allowedOrigin);
    header('Vary: Origin');
    header('Access-Control-Allow-Headers: Authorization, Content-Type');
    header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
}
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Cache-Control: no-store');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
header('Cross-Origin-Opener-Policy: same-origin');
header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
if ((($_SERVER['HTTPS'] ?? '') !== '' && $_SERVER['HTTPS'] !== 'off') || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https') {
    header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
}
header_remove('X-Powered-By');

foreach (glob(__DIR__ . '/../src/Core/*.php') as $f) require_once $f;
foreach (glob(__DIR__ . '/../src/Support/*.php') as $f) require_once $f;
foreach (glob(__DIR__ . '/../src/Controllers/*.php') as $f) require_once $f;

$router = new Router();

$router->on('GET', '/api/health', function () { Database::one('SELECT 1 healthy'); return ['status' => 'ok']; });


// --- Auth (UC-01, UC-02) ---
$router->on('POST', '/api/auth/register', function () { return AuthController::register(); });
$router->on('POST', '/api/auth/verify-email', function () { return AuthController::verifyEmail(); });
$router->on('POST', '/api/auth/reset-password', function () { return AuthController::resetPassword(); });
$router->on('POST', '/api/auth/login', function () { return AuthController::login(); });
$router->on('GET', '/api/auth/me', function () { return AuthController::me(); });
$router->on('POST', '/api/auth/logout', function () { return AuthController::logout(); });
$router->on('POST', '/api/auth/forgot-password', function () { return AuthController::forgotPassword(); });
$router->on('POST', '/api/auth/resend-verification', function () { return AuthController::resendVerification(); });
$router->on('POST', '/api/auth/change-password', function () { return AuthController::changePassword(); });
$router->on('GET', '/api/privacy/requests', function () { return PrivacyController::requests(); });
$router->on('POST', '/api/privacy/requests', function () { return PrivacyController::createRequest(); });
$router->on('GET', '/api/privacy/export', function () { return PrivacyController::export(); });

// --- Profil penyedia (UC-12, UC-15) ---
$router->on('GET', '/api/provider/me', function () { return ProviderController::me(); });
$router->on('PUT', '/api/provider/me', function () { return ProviderController::update(); });
$router->on('POST', '/api/provider/document', function () { return ProviderController::uploadDocument(); });
$router->on('POST', '/api/provider/verification-files', function () { return ProviderController::uploadVerificationFile(); });

// --- Premium, ELO, booking jasa, jadwal, ulasan, dan pendapatan (UC-07..UC-17) ---
$router->on('GET', '/api/subscription-plans', function () { return CommerceController::plans(); });
$router->on('GET', '/api/subscriptions/me', function () { return CommerceController::subscription(); });
$router->on('POST', '/api/payments/checkout', function () { return CommerceController::checkout(); });
$router->on('POST', '/api/payments/midtrans/notification', function () { return CommerceController::midtransNotification(); });
$router->on('GET', '/api/payments/:id', function ($p) { return CommerceController::paymentForTeam($p); });
$router->on('GET', '/api/payments/:id/refresh', function ($p) { return CommerceController::refreshMidtransPayment($p); });
$router->on('POST', '/api/payments/:id/reopen', function ($p) { return CommerceController::reopenMidtransPayment($p); });
$router->on('POST', '/api/payments/:id/simulate', function ($p) { return CommerceController::simulate($p); });
$router->on('GET', '/api/settings/commission', function () { return CommerceController::commission(); });
$router->on('GET', '/api/elo/me', function () { return CommerceController::eloMine(); });
$router->on('GET', '/api/elo/leaderboard', function () { return CommerceController::leaderboard(); });
$router->on('GET', '/api/providers', function () { return CommerceController::providers(); });
$router->on('GET', '/api/providers/:id', function ($p) { return CommerceController::provider($p); });
$router->on('POST', '/api/bookings', function () { return CommerceController::createBooking(); });
$router->on('GET', '/api/bookings/me', function () { return CommerceController::myBookings(); });
$router->on('POST', '/api/reviews', function () { return CommerceController::reviews(); });
$router->on('GET', '/api/reviews', function () { return CommerceController::reviews(); });
$router->on('GET', '/api/provider/summary', function () { return CommerceController::providerSummary(); });
$router->on('GET', '/api/provider/bookings', function () { return CommerceController::providerBookings(); });
$router->on('PATCH', '/api/provider/bookings/:id', function ($p) { return CommerceController::respondBooking($p); });
$router->on('GET', '/api/provider/slots', function () { return CommerceController::slots(); });
$router->on('POST', '/api/provider/slots', function () { return CommerceController::addSlot(); });
$router->on('DELETE', '/api/provider/slots/:id', function ($p) { return CommerceController::removeSlot($p); });
$router->on('GET', '/api/provider/earnings', function () { return CommerceController::earnings(); });

// --- Administrasi (UC-18, UC-19) ---
$router->on('GET', '/api/admin/summary', function () { return AdminController::summary(); });
$router->on('GET', '/api/admin/verifications', function () { return AdminController::verifications(); });
$router->on('PATCH', '/api/admin/verifications/:id', function ($p) { return AdminController::verify($p); });
$router->on('GET', '/api/admin/verifications/:id/document', function ($p) { return AdminController::verificationDocument($p); });
$router->on('GET', '/api/admin/verification-files/:id', function ($p) { return AdminController::verificationFile($p); });
$router->on('GET', '/api/admin/privacy-requests', function () { return AdminController::privacyRequests(); });
$router->on('PATCH', '/api/admin/privacy-requests/:id', function ($p) { return AdminController::reviewPrivacyRequest($p); });
$router->on('GET', '/api/admin/reports', function () { return AdminController::reports(); });
$router->on('GET', '/api/admin/reports/:id/evidence', function ($p) { return AdminController::reportEvidence($p); });
$router->on('PATCH', '/api/admin/reports/:id', function ($p) { return AdminController::moderate($p); });
$router->on('GET', '/api/admin/disputes', function () { return AdminController::disputes(); });
$router->on('PATCH', '/api/admin/disputes/:id', function ($p) { return AdminController::resolveDispute($p); });
$router->on('GET', '/api/admin/plans', function () { return AdminController::plans(); });
$router->on('PUT', '/api/admin/plans/:id', function ($p) { return AdminController::savePlan($p); });
$router->on('PUT', '/api/admin/commission', function () { return AdminController::saveCommission(); });
$router->on('POST', '/api/admin/sports', function () { return AdminController::addSport(); });
$router->on('PATCH', '/api/admin/sports/:id', function ($p) { return AdminController::toggleSport($p); });
$router->on('GET', '/api/admin/ml-model', function () { return AdminController::mlModel(); });
$router->on('GET', '/api/admin/transactions', function () { return AdminController::transactions(); });

// --- Master cabang (publik) ---
$router->on('GET', '/api/sports', function () { return MiscController::sports(); });

// --- Profil tim (UC-03) ---
$router->on('GET', '/api/teams/me', function () { return TeamController::me(); });
$router->on('PUT', '/api/teams/me', function () { return TeamController::update(); });
$router->on('POST', '/api/teams/me/logo', function () { return TeamController::logo(); });
$router->on('GET', '/api/teams/:id/logo', function ($p) { return TeamController::logoFile($p); });
$router->on('PUT', '/api/users/me', function () { return TeamController::updateAccount(); });
$router->on('GET', '/api/teams/me/stats', function () { return TeamController::stats(); });
$router->on('GET', '/api/teams/me/activities', function () { return TeamController::activities(); });
$router->on('GET', '/api/teams/me/recommendations', function () { return MatchmakingController::recommendations(); });

// --- Matchmaking (UC-04) ---
$router->on('GET', '/api/teams', function () { return MatchmakingController::search(); });
$router->on('GET', '/api/teams/:id', function ($p) { return MatchmakingController::detail($p); });
$router->on('POST', '/api/opponent-requests', function () { return MatchmakingController::send(); });
$router->on('GET', '/api/opponent-requests', function () { return MatchmakingController::list(); });
$router->on('PATCH', '/api/opponent-requests/:id', function ($p) { return MatchmakingController::respond($p); });

// --- Pertandingan (UC-05, UC-06) ---
$router->on('GET', '/api/matches', function () { return MatchController::list(); });
$router->on('GET', '/api/matches/:id', function ($p) { return MatchController::detail($p); });
$router->on('POST', '/api/matches/:id/confirm-schedule', function ($p) { return MatchController::confirmSchedule($p); });
$router->on('POST', '/api/matches/:id/propose', function ($p) { return MatchController::propose($p); });
$router->on('POST', '/api/matches/:id/cancel', function ($p) { return MatchController::cancel($p); });
$router->on('POST', '/api/matches/:id/result', function ($p) { return MatchController::submitResult($p); });
$router->on('POST', '/api/matches/:id/result/confirm', function ($p) { return MatchController::confirmResult($p); });
$router->on('POST', '/api/matches/:id/result/dispute', function ($p) { return MatchController::disputeResult($p); });

// --- Notifikasi (FR-20) ---
$router->on('GET', '/api/notifications', function () { return MiscController::notifications(); });
$router->on('POST', '/api/reports', function () { return MiscController::report(); });
$router->on('PATCH', '/api/notifications/:id/read', function ($p) { return MiscController::readNotification($p); });
$router->on('POST', '/api/notifications/read-all', function () { return MiscController::readAll(); });

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
try {
    $router->dispatch($method, $uri);
} catch (Throwable $error) {
    error_log('BRINGIT API exception: ' . $error->getMessage());
    $debug = !empty($cfg['app_debug']) && ($cfg['app_env'] ?? 'local') !== 'production';
    Http::fail(500, $debug ? $error->getMessage() : 'Terjadi kesalahan internal. Silakan coba lagi.');
}
