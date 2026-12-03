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
        'industry_records' => ['sql' => '', 'scope' => 'vertical'],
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
     * Public menu ordering has no signed-in Membership context. Enforce the same
     * product subscription and order quota while the order transaction is open.
     * The generic legacy "other" product remains outside industry quota billing.
     */
    public function assertPublicOrderCanBePlaced(int $tenantId,int $productId): void
    {
        if (!Database::pdo()->inTransaction()) {
            throw new \\LogicException('Public order quota enforcement must share the order transaction.');
        }
        $industry=(string)Database::scalar('SELECT i.slug FROM saas_products p JOIN industries i ON i.id=p.industry_id WHERE p.id=?',[$productId]);
        if($industry==='other') {
            return;
        }
        $subscription=Database::one(
            "SELECT id FROM subscriptions
             WHERE tenant_id=? AND product_id=? AND status IN ('trial','active')
               AND starts_at<=CURRENT_DATE AND ends_at>=CURRENT_DATE
             ORDER BY id DESC LIMIT 1 FOR UPDATE",
            [$tenantId,$productId]
        );
        if(!$subscription) {
            throw new \\DomainException('An active subscription is required to accept product orders.');
        }
        $entitlement=Database::one(
            "SELECT value_json FROM subscription_entitlements WHERE subscription_id=? AND feature_key='core.limits.industry_records'",
            [(int)$subscription['id']]
        );
        if(!$entitlement) {
            return;
        }
        $limit=json_decode((string)$entitlement['value_json'],true,512,JSON_THROW_ON_ERROR);
        if(!is_int($limit)||$limit<0) {
            throw new \\DomainException('The product order quota entitlement is invalid.');
        }
        $usage=(int)Database::scalar('SELECT COUNT(*) FROM orders WHERE tenant_id=? AND saas_product_id=?',[$tenantId,$productId]);
        if($usage>=$limit) {
            throw new \\DomainException('Subscription quota reached for industry_records.');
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
        if ($definition['scope'] === 'vertical') {
            $industry = (string) Database::scalar('SELECT i.slug FROM saas_products p JOIN industries i ON i.id=p.industry_id WHERE p.id=?', [$context->productId]);
            $table = [
                'restaurant'=>'orders','cafe'=>'orders','education'=>'education_students','salon'=>'salon_appointments',
                'gym'=>'gym_memberships','clinic'=>'clinic_appointments','apparel'=>'apparel_variants','real-estate'=>'real_estate_listings',
                'travel-agency'=>'travel_bookings','hotel'=>'hotel_reservations','auto-repair'=>'auto_repair_work_orders','car-wash'=>'car_wash_queue',
                'pet-shop'=>'petshop_catalog_items','veterinary'=>'veterinary_appointments','bakery'=>'bakery_custom_orders','florist'=>'florist_orders',
                'laundry'=>'laundry_orders','cleaning'=>'cleaning_requests','photography'=>'photography_projects','event-venue'=>'event_bookings',
                'service-company'=>'service_work_orders',
            ][$industry] ?? null;
            if ($table === null) {
                throw new \DomainException('No quota metric is defined for this product industry.');
            }
            $usage = (int) Database::scalar('SELECT COUNT(*) FROM '.$table.' WHERE tenant_id=? AND product_id=?', [$context->tenantId,$context->productId]);
            if ($table !== 'orders') {
                $usage += (int) Database::scalar('SELECT COUNT(*) FROM industry_domain_records WHERE tenant_id=? AND product_id=?', [$context->tenantId,$context->productId]);
            }
        } else {
            $params = match ($definition['scope']) {
                'tenant' => [$context->tenantId],
                'monthly' => [$context->tenantId, $context->productId, (new \DateTimeImmutable('first day of this month'))->format('Y-m-d 00:00:00')],
                default => [$context->tenantId, $context->productId],
            };
            $usage = (int) Database::scalar($definition['sql'], $params);
        }
        if ($usage >= $limit) {
            throw new \DomainException('Subscription quota reached for '.$metric.'.');
        }
    }
}
