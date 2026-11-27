<?php
// Apply additive migrations once and record their checksums.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
foreach (glob(__DIR__ . '/../src/Core/*.php') as $file) require_once $file;

// Checksum is line-ending neutral so Windows (CRLF) and Linux (LF) checkouts match.
function migration_checksum($file) { return hash('sha256', str_replace("\r\n", "\n", file_get_contents($file))); }

// `ALTER TABLE t ADD COLUMN IF NOT EXISTS c ...` is MariaDB-only. Run it portably on MySQL 8 too
// (Railway, Docker mysql:8.4) by checking information_schema, without editing applied migration files.
function migration_exec(PDO $db, $statement) {
    if (preg_match('/^ALTER\s+TABLE\s+`?(\w+)`?\s+ADD\s+COLUMN\s+IF\s+NOT\s+EXISTS\s+`?(\w+)`?\s+(.*)$/is', $statement, $m)) {
        $exists = Database::one('SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=? AND column_name=?', [$m[1], $m[2]]);
        if ($exists) return;
        $statement = "ALTER TABLE `{$m[1]}` ADD COLUMN `{$m[2]}` {$m[3]}";
    }
    $db->exec($statement);
}

$db = Database::pdo();
// Fresh managed database (e.g. Railway MySQL): import the base schema once before migrations.
// Only runs when the core `users` table is absent, so existing data is never reset.
$hasUsers = Database::one("SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='users'");
if (!$hasUsers && !(isset($argv[1]) && strpos($argv[1], '--baseline=') === 0)) {
    $schema = preg_replace('/^\s*--.*$/m', '', file_get_contents(dirname(__DIR__) . '/database/schema.sql'));
    try {
        foreach (array_filter(array_map('trim', explode(';', $schema))) as $statement) $db->exec($statement);
        fwrite(STDOUT, "Skema dasar (schema.sql) diimpor ke database kosong.\n");
    } catch (Throwable $error) {
        fwrite(STDERR, "Impor schema.sql gagal: {$error->getMessage()}\n");
        exit(1);
    }
}

$db->exec("CREATE TABLE IF NOT EXISTS schema_migrations (
    migration VARCHAR(120) PRIMARY KEY,
    checksum CHAR(64) NOT NULL,
    applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
$migrationDir = dirname(__DIR__) . '/database/migrations';
$files = glob($migrationDir . '/*.sql');
sort($files, SORT_STRING);

if (isset($argv[1]) && preg_match('/^--baseline=(\d{3})$/', $argv[1], $baseline)) {
    $required = [
        ['table' => 'users'], ['table' => 'teams'], ['table' => 'sport_categories'],
        ['table' => 'provider_profiles'], ['table' => 'payments'], ['table' => 'content_reports'],
        ['table' => 'match_reminders'],
    ];
    foreach ($required as $check) {
        $exists = Database::one('SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?', [$check['table']]);
        if (!$exists) { fwrite(STDERR, "Schema tidak lengkap: tabel {$check['table']} tidak ditemukan.\n"); exit(1); }
    }
    $gateway = Database::one("SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='payments' AND column_name='gateway'");
    if ((int) $baseline[1] >= 5 && !$gateway) { fwrite(STDERR, "Schema pembayaran belum mencapai migration 005.\n"); exit(1); }
    foreach ($files as $file) {
        $name = basename($file, '.sql');
        if ((int) substr($name, 0, 3) > (int) $baseline[1]) continue;
        Database::run('INSERT INTO schema_migrations (migration,checksum) VALUES (?,?) ON DUPLICATE KEY UPDATE checksum=VALUES(checksum)', [$name, migration_checksum($file)]);
    }
    fwrite(STDOUT, "Baseline migration sampai {$baseline[1]} dicatat.\n");
    exit(0);
}

$applied = Database::all('SELECT migration,checksum FROM schema_migrations');
$checksums = [];
foreach ($applied as $row) $checksums[$row['migration']] = $row['checksum'];
$count = 0;
foreach ($files as $file) {
    $name = basename($file, '.sql');
    $checksum = migration_checksum($file);
    if (isset($checksums[$name])) {
        if (!hash_equals($checksums[$name], $checksum)) { fwrite(STDERR, "Migration {$name} berubah setelah diterapkan; hentikan dan tinjau manual.\n"); exit(1); }
        continue;
    }
    $sql = preg_replace('/^\s*--.*$/m', '', file_get_contents($file));
    $statements = array_filter(array_map('trim', explode(';', $sql)));
    try {
        foreach ($statements as $statement) migration_exec($db, $statement);
        Database::run('INSERT INTO schema_migrations (migration,checksum) VALUES (?,?)', [$name,$checksum]);
        fwrite(STDOUT, "Applied {$name}\n");
        $count++;
    } catch (Throwable $error) {
        fwrite(STDERR, "Migration {$name} gagal: {$error->getMessage()}\n");
        exit(1);
    }
}
fwrite(STDOUT, $count ? "{$count} migration diterapkan.\n" : "Skema sudah mutakhir.\n");
