<?php
declare(strict_types=1);

require dirname(__DIR__, 2) . '/app/bootstrap.php';

set_exception_handler(static function (Throwable $error): void {
    fwrite(STDERR, (string) $error . PHP_EOL);
    exit(1);
});

use App\Core\Database;
use App\Core\TenantContext;
use App\Dashboard\DashboardActionContext;
use App\Dashboard\DashboardActionIdempotencyStore;
use App\Services\BranchService;

$assert = static function (bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
};

$tenantId = (int) Database::scalar("SELECT id FROM tenants WHERE slug='cafe-monochi' LIMIT 1");
$userId = (int) Database::scalar("SELECT id FROM users WHERE email='owner@monochi.ir' LIMIT 1");
$productId = (int) Database::scalar("SELECT id FROM saas_products WHERE slug='menuchi-core' LIMIT 1");
$assert($tenantId > 0 && $userId > 0 && $productId > 0, 'Idempotency concurrency fixtures are missing.');

$branchId = (int) Database::scalar("SELECT id FROM branches WHERE tenant_id=? AND slug='branch-a' LIMIT 1", [$tenantId]);
if ($branchId < 1) $branchId = (new BranchService())->create($tenantId, 'Idempotency CI Branch', 'idempotency-ci-branch');
$tenantContext = TenantContext::resolve($userId, $tenantId, $branchId, $productId);
$membershipId = $tenantContext->membershipId;
$actionId = 'security.concurrent.probe';
$key = 'parallel-' . bin2hex(random_bytes(12));
$payloadHash = hash('sha256', 'parallel-payload');
$barrierId = bin2hex(random_bytes(16));
$workerKeys = ['worker-a-' . bin2hex(random_bytes(4)), 'worker-b-' . bin2hex(random_bytes(4))];

Database::run("CREATE TABLE IF NOT EXISTS test_dashboard_action_barriers (
    barrier_id CHAR(32) NOT NULL PRIMARY KEY,
    released TINYINT(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB");
Database::run("CREATE TABLE IF NOT EXISTS test_dashboard_action_barrier_workers (
    barrier_id CHAR(32) NOT NULL,
    worker_key VARCHAR(64) NOT NULL,
    PRIMARY KEY (barrier_id, worker_key)
) ENGINE=InnoDB");
Database::run('INSERT INTO test_dashboard_action_barriers(barrier_id,released) VALUES(?,0)', [$barrierId]);

$processes = [];
foreach ($workerKeys as $workerKey) {
    $command = [
        PHP_BINARY,
        __DIR__ . '/DashboardActionIdempotencyWorker.php',
        (string) $tenantId,
        (string) $userId,
        (string) $membershipId,
        (string) $productId,
        (string) $branchId,
        $actionId,
        $key,
        $payloadHash,
        $barrierId,
        $workerKey,
    ];
    $pipes = [];
    $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    if (!is_resource($process)) throw new RuntimeException('Could not start idempotency worker.');
    fclose($pipes[0]);
    $processes[] = ['process' => $process, 'pipes' => $pipes];
}

$deadline = microtime(true) + 10;
do {
    $ready = (int) Database::scalar('SELECT COUNT(*) FROM test_dashboard_action_barrier_workers WHERE barrier_id=?', [$barrierId]);
    if ($ready === 2) break;
    usleep(10000);
} while (microtime(true) < $deadline);

$assert($ready === 2, 'Concurrent workers did not reach the synchronization barrier.');
Database::run('UPDATE test_dashboard_action_barriers SET released=1 WHERE barrier_id=?', [$barrierId]);

$states = [];
foreach ($processes as $entry) {
    $stdout = stream_get_contents($entry['pipes'][1]);
    $stderr = stream_get_contents($entry['pipes'][2]);
    fclose($entry['pipes'][1]);
    fclose($entry['pipes'][2]);
    $exitCode = proc_close($entry['process']);
    $assert($exitCode === 0, 'Idempotency worker failed: ' . trim((string) $stderr));
    $states[] = trim((string) $stdout);
}
sort($states);
$assert($states === ['processing', 'started'], 'Exactly one concurrent worker must start; the other must observe processing.');

$store = new DashboardActionIdempotencyStore();
$actionContext = DashboardActionContext::fromTenant($tenantContext, 'menuchi-core', $actionId, 'concurrency-test');
$replayed = $store->begin($actionContext, $key, $payloadHash);
$assert($replayed['state'] === 'replayed', 'Concurrent execution must leave one completed replayable result.');

$conflict = $store->begin($actionContext, $key, hash('sha256', 'different-payload'));
$assert($conflict['state'] === 'conflict', 'A different payload must conflict after completion too.');

Database::run(
    'DELETE FROM dashboard_action_idempotency WHERE tenant_id=? AND product_id=? AND branch_id=? AND user_id=? AND action_id=? AND idempotency_key=?',
    [$tenantId, $productId, $branchId, $userId, $actionId, $key]
);
Database::run('DELETE FROM test_dashboard_action_barrier_workers WHERE barrier_id=?', [$barrierId]);
Database::run('DELETE FROM test_dashboard_action_barriers WHERE barrier_id=?', [$barrierId]);

echo "DashboardActionIdempotencyIntegrationTest: OK\n";
