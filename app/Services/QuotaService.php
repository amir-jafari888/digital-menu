<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\TenantContext;

/**
 * Atomic count-based quota enforcement.
 * The active subscription row serializes creates for the same tenant/product.
 * Missing quota values mean "not commercially configured", never an invented limit.
 */
final class QuotaService
{
    private const METRICS = [
        'branches' => ['sql' => 'SELECT COUNT(*) FROM branches WHERE tenant_id=?', 'scope' => 'tenant'],
        'members' => ['sql' => 'SELECT COUNT(*) FROM tenant_memberships WHERE tenant_id=? AND status IN (\'invited\',\'active\')', 'scope' => 'tenant'],
        'customers' => ['sql' => 'SELECT COUNT(*) FROM customer_profiles WHERE tenant_id=? AND product_id=?', 'scope' => 'product'],
        'staff' => ['sql' => 'SELECT COUNT(*) FROM staff_profiles WHERE tenant_id=? AND product_id=? AND status=\'active\'', 'scope' => 'product'],
        'resources' => ['sql' => 'SELECT COUNT(*) FROM resources WHERE tenant_id=? AND product_id=? AND status=\'active\'', 'scope' => 'product'],
        'bookings' => ['sql' => 'SELECT COUNT(*) FROM bookings WHERE tenant_id=? AND product_id=? AND status NOT IN (\'canceled\',\'no_show\')', 'scope' => 'product'],
        'documents' => ['sql' => 'SELECT COUNT(*) FROM secure_documents WHERE tenant_id=? AND product_id=? AND status=\'active\'', 'scope' => 'product'],
        'notifications_monthly' => ['sql' => 'SELECT COUNT(*) FROM notification_outbox WHERE tenant_id=? AND product_id=? AND created_at>=?', 'scope' => 'monthly'],
        'inventory_items' => ['sql' => 'SELECT COUNT(*) FROM inventory_items WHERE tenant_id=? AND product_id=? AND is_active=1', 'scope' => 'product'],
        'industry_records' => ['sql' => 'SELECT COUNT(*) FROM industry_domain_records WHERE tenant_id=? AND product_id=?', 'scope' => 'product'],
    ];

    /**
     * Run a create operation while the quota lock and count check remain in
     * the same transaction as the write.
     */
    public function run(TenantContext $context, string $metric, callable $operation): mixed
    {
        $pdo = Database::pdo();
        $ownsTransaction = !$pdo->inTransaction();
        if ($ownsTransaction) {
            $pdo->beginTransaction();
        }
        try {
            $this->assertCanCreate($context, $metric);
            $result = $operation();
            if ($ownsTransaction) {
                $pdo->commit();
            }
            return $result;
        } catch (\Throwable $error) {
            if ($ownsTransaction && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $error;
        }
    }

    /**
     * Must be called inside the same transaction as the subsequent insert.
     */
    public function assertCanCreate(TenantContext $context, string $metric): void
    {
        if (!isset(self::METRICS[$metric])) {
            throw new \InvalidArgumentException('Unsupported quota metric.');
        }
        if ($context->productId < 1) {
            throw new \DomainException('Product context is required for quota enforcement.');
        }
        $pdo = Database::pdo();
        if (!$pdo->inTransaction()) {
            throw new \LogicException('Quota enforcement must share the create transaction.');
        }

        $subscription = Database::one(
            "SELECT id FROM subscriptions
             WHERE tenant_id=? AND product_id=? AND status IN ('trial','active')
               AND starts_at<=CURRENT_DATE AND ends_at>=CURRENT_DATE
             ORDER BY id DESC LIMIT 1 FOR UPDATE",
            [$context->tenantId, $context->productId]
        );
        if (!$subscription) {
            throw new \DomainException('An active subscription is required for quota enforcement.');
        }

        $feature = 'core.limits.'.$metric;
        $limit = (new EntitlementService())->limit($context, $feature);
        if ($limit === null) {
            return;
        }

        $definition = self::METRICS[$metric];
        $params = match ($definition['scope']) {
            'tenant' => [$context->tenantId],
            'monthly' => [$context->tenantId, $context->productId, (new \DateTimeImmutable('first day of this month'))->format('Y-m-d 00:00:00')],
            default => [$context->tenantId, $context->productId],
        };
        $usage = (int) Database::scalar($definition['sql'], $params);
        if ($usage >= $limit) {
            throw new \DomainException('Subscription quota reached for '.$metric.'.');
        }
    }
}
