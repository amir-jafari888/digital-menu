<?php
declare(strict_types=1);

use App\Core\Database;
use App\Core\Env;

if (PHP_SAPI !== 'cli') { http_response_code(404); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

$apply = in_array('--apply', $argv, true);
if (!$apply) {
    fwrite(STDOUT, "DRY RUN: no database changes will be made.\n");
}
if ($apply && getenv('MIGRATIONS_ENABLED') !== '1') {
    fwrite(STDERR, "Blocked: set MIGRATIONS_ENABLED=1 explicitly.\n"); exit(2);
}
if ($apply && getenv('MIGRATIONS_BACKUP_CONFIRMED') !== '1') {
    fwrite(STDERR, "Blocked: confirm a verified backup with MIGRATIONS_BACKUP_CONFIRMED=1.\n"); exit(2);
}
if ($apply && Env::get('APP_ENV', 'development') === 'production' && getenv('MIGRATIONS_ALLOW_PRODUCTION') !== '1') {
    fwrite(STDERR, "Blocked on production unless MIGRATIONS_ALLOW_PRODUCTION=1 is explicitly set.\n"); exit(2);
}

$directory = dirname(__DIR__) . '/database/migrations';
$files = glob($directory . '/*.sql') ?: [];
sort($files, SORT_STRING);
$pdo = Database::pdo();
$pdo->exec("CREATE TABLE IF NOT EXISTS schema_migrations (
    migration VARCHAR(190) NOT NULL PRIMARY KEY,
    applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

$lock = (int) $pdo->query("SELECT GET_LOCK('menuchi_schema_migrations', 10)")->fetchColumn();
if ($lock !== 1) { fwrite(STDERR, "Could not acquire migration lock.\n"); exit(3); }

try {
    foreach ($files as $file) {
        $name = basename($file);
        $done = $pdo->prepare('SELECT 1 FROM schema_migrations WHERE migration = ?');
        $done->execute([$name]);
        if ($done->fetchColumn()) { fwrite(STDOUT, "SKIP {$name}\n"); continue; }

        $sql = file_get_contents($file);
        if (!is_string($sql)) throw new RuntimeException("Cannot read {$name}");
        $statements = preg_split('/;\\s*(?:\\r?\\n|$)/', $sql) ?: [];
        $statements = array_values(array_filter(array_map('trim', $statements), static fn(string $v): bool => $v !== ''));
        fwrite(STDOUT, ($apply ? 'APPLY ' : 'PLAN ') . $name . ' (' . count($statements) . " statements)\n");
        if (!$apply) continue;

        // MySQL/MariaDB DDL implicitly commits. A failure may leave a partial
        // migration; repair it manually before retrying. Never auto-drop data.
        foreach ($statements as $statement) $pdo->exec($statement);
        $insert = $pdo->prepare('INSERT INTO schema_migrations (migration) VALUES (?)');
        $insert->execute([$name]);
        fwrite(STDOUT, "DONE {$name}\n");
    }
} finally {
    $pdo->query("SELECT RELEASE_LOCK('menuchi_schema_migrations')");
}
