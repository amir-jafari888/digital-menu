<?php
declare(strict_types=1);

require dirname(__DIR__, 2) . '/app/bootstrap.php';

set_exception_handler(static function (Throwable $error): void {
    fwrite(STDERR, (string) $error . PHP_EOL);
    exit(1);
});

use App\Core\Database;
use App\Core\TenantContext;
use App\Dashboard\DashboardActivityQuery;
use App\Dashboard\DashboardDataQuery;

$assert = static function (bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
};

$tenantId = (int) Database::scalar("SELECT id FROM tenants WHERE slug='cafe-monochi' LIMIT 1");
$userId = (int) Database::scalar("SELECT id FROM users WHERE email='owner@monochi.ir' LIMIT 1");
$productId = (int) Database::scalar("SELECT id FROM saas_products WHERE slug='menuchi-core' LIMIT 1");
$assert($tenantId > 0 && $userId > 0 && $productId > 0, 'Dashboard activity integration fixtures are missing.');
$context = TenantContext::resolve($userId, $tenantId, 0, $productId);

$pdo = Database::pdo();
$pdo->beginTransaction();
try {
    Database::insert(
        'INSERT INTO audit_events(tenant_id,actor_user_id,event_key,subject_type,subject_id,payload_json)
         VALUES(?,?,?,?,?,?)',
        [$tenantId, $userId, 'dashboard.activity.audit.test', 'dashboard_action', null,
            json_encode(['product_id' => $productId, 'branch_id' => 0], JSON_THROW_ON_ERROR)]
    );

    $subjectId = 987654321;
    Database::insert(
        'INSERT INTO audit_events(tenant_id,actor_user_id,event_key,subject_type,subject_id,payload_json)
         VALUES(?,?,?,?,?,?)',
        [$tenantId, $userId, 'salon.appointment.transition', 'salon_appointment', $subjectId,
            json_encode(['product_id' => $productId, 'branch_id' => 0], JSON_THROW_ON_ERROR)]
    );
    Database::insert(
        'INSERT INTO workflow_event_history(tenant_id,product_id,branch_id,subject_type,subject_id,action_key,from_state,to_state,actor_user_id)
         VALUES(?,?,?,?,?,?,?,?,?)',
        [$tenantId, $productId, 0, 'salon_appointment', $subjectId, 'status.changed', 'pending', 'active', $userId]
    );

    Database::insert(
        'INSERT INTO domain_event_outbox(tenant_id,product_id,branch_id,event_key,aggregate_type,aggregate_id,idempotency_key,payload_json)
         VALUES(?,?,?,?,?,?,?,?)',
        [$tenantId, $productId, 0, 'activity.test.created', 'activity_test_outbox', 987654322,
            'activity-query-ci-0001', json_encode(['actor_user_id' => $userId], JSON_THROW_ON_ERROR)]
    );

    Database::insert(
        'INSERT INTO audit_events(tenant_id,actor_user_id,event_key,subject_type,subject_id,payload_json)
         VALUES(?,?,?,?,?,?)',
        [$tenantId, $userId, 'dashboard.activity.foreign.product', 'dashboard_action', null,
            json_encode(['product_id' => $productId + 999, 'branch_id' => 0], JSON_THROW_ON_ERROR)]
    );
    Database::insert(
        'INSERT INTO audit_events(tenant_id,actor_user_id,event_key,subject_type,subject_id,payload_json)
         VALUES(?,?,?,?,?,?)',
        [$tenantId, $userId, 'dashboard.activity.foreign.branch', 'dashboard_action', null,
            json_encode(['product_id' => $productId, 'branch_id' => 999999], JSON_THROW_ON_ERROR)]
    );

    $foreignTenantId = (int) Database::scalar('SELECT id FROM tenants WHERE id<>? ORDER BY id LIMIT 1', [$tenantId]);
    if ($foreignTenantId > 0) {
        Database::insert(
            'INSERT INTO audit_events(tenant_id,actor_user_id,event_key,subject_type,subject_id,payload_json)
             VALUES(?,?,?,?,?,?)',
            [$foreignTenantId, $userId, 'dashboard.activity.foreign.tenant', 'dashboard_action', null,
                json_encode(['product_id' => $productId, 'branch_id' => 0], JSON_THROW_ON_ERROR)]
        );
    }

    $query = new DashboardActivityQuery();
    $result = $query->fetch($context, DashboardDataQuery::fromArray(['page' => 1, 'per_page' => 10]));
    $assert($result['state'] === 'ready' && $result['meta']['total'] === 3, 'Activity query must combine scoped audit, workflow and outbox events while excluding foreign scope.');
    $eventIds = array_column($result['rows'], 'event_id');
    $assert(count(array_filter($eventIds, static fn (string $id): bool => str_starts_with($id, 'audit:'))) === 1, 'Audit event duplicate of workflow history must be suppressed.');
    $assert(count(array_filter($eventIds, static fn (string $id): bool => str_starts_with($id, 'workflow:'))) === 1, 'Workflow history event must be included exactly once.');
    $assert(count(array_filter($eventIds, static fn (string $id): bool => str_starts_with($id, 'outbox:'))) === 1, 'Standalone outbox event must be included.');

    $filtered = $query->fetch($context, DashboardDataQuery::fromArray([
        'from' => '2020-01-01', 'to' => '2099-12-31', 'page' => 1, 'per_page' => 10,
    ]));
    $assert($filtered['meta']['total'] === 3, 'Activity date filters must include the complete requested date interval.');

    $page = $query->fetch($context, DashboardDataQuery::fromArray(['page' => 2, 'per_page' => 2]));
    $assert(count($page['rows']) === 1 && $page['meta']['total_pages'] === 2, 'Activity pagination metadata and page boundaries are incorrect.');
    $assert($page['rows'][0]['actor_name'] !== '', 'Activity actor fallback must always be present.');
    $pdo->rollBack();
} catch (Throwable $error) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    throw $error;
}

echo "DashboardActivityQueryTest: OK\n";
