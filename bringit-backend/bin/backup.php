<?php
// NFR-08: backup database otomatis. Membuat dump SQL (gzip) seluruh tabel ke BACKUP_DIR
// dan menyimpan BACKUP_KEEP berkas terbaru. Aman dijalankan berulang; cron menjalankannya
// tiap jam, tetapi dump hanya dibuat sekali per hari. Pulihkan dengan:
//   gunzip -c bringit-YYYY-MM-DD.sql.gz | mysql -u USER -p NAMA_DB
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
date_default_timezone_set('Asia/Jakarta');
require_once __DIR__ . '/../src/Core/Database.php';

$dir = rtrim(getenv('BACKUP_DIR') ?: __DIR__ . '/../storage/backups', '/\\');
$keep = max(1, (int) (getenv('BACKUP_KEEP') ?: 7));
if (!is_dir($dir) && !mkdir($dir, 0700, true)) { fwrite(STDERR, "Folder backup {$dir} tidak dapat dibuat.\n"); exit(1); }

$pdo = Database::pdo();
$file = $dir . '/bringit-' . date('Y-m-d') . '.sql.gz';
// Cron berjalan tiap jam: cukup satu backup per hari kecuali dipaksa dengan --force.
if (is_file($file) && !in_array('--force', $argv, true)) { fwrite(STDOUT, 'Backup ' . basename($file) . " sudah ada, dilewati.\n"); exit(0); }
$tmp = $file . '.tmp';
$gz = gzopen($tmp, 'wb6');
if (!$gz) { fwrite(STDERR, "Berkas {$tmp} tidak dapat ditulis.\n"); exit(1); }

gzwrite($gz, "-- BRINGIT backup " . date('c') . "\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n\n");
// Snapshot konsisten tanpa mengunci tabel (InnoDB).
$pdo->exec('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
$pdo->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT');
$tables = $pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_NUM);
$rowsTotal = 0;
foreach ($tables as [$table]) {
    $create = $pdo->query("SHOW CREATE TABLE `{$table}`")->fetch(PDO::FETCH_NUM)[1];
    gzwrite($gz, "DROP TABLE IF EXISTS `{$table}`;\n{$create};\n");
    $stmt = $pdo->query("SELECT * FROM `{$table}`", PDO::FETCH_NUM);
    $batch = [];
    while (($row = $stmt->fetch(PDO::FETCH_NUM)) !== false) {
        $batch[] = '(' . implode(',', array_map(fn($v) => $v === null ? 'NULL' : $pdo->quote((string) $v), $row)) . ')';
        $rowsTotal++;
        if (count($batch) === 200) { gzwrite($gz, "INSERT INTO `{$table}` VALUES\n" . implode(",\n", $batch) . ";\n"); $batch = []; }
    }
    if ($batch) gzwrite($gz, "INSERT INTO `{$table}` VALUES\n" . implode(",\n", $batch) . ";\n");
    gzwrite($gz, "\n");
}
$pdo->exec('COMMIT');
gzwrite($gz, "SET FOREIGN_KEY_CHECKS=1;\n");
gzclose($gz);
rename($tmp, $file);

$old = glob($dir . '/bringit-*.sql.gz') ?: [];
rsort($old);
foreach (array_slice($old, $keep) as $stale) unlink($stale);

fwrite(STDOUT, sprintf("Backup %s selesai: %d tabel, %d baris, %.1f KB.\n", basename($file), count($tables), $rowsTotal, filesize($file) / 1024));
