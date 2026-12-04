<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\TenantContext;

final class HospitalityService
{
    /** @return array<string,mixed> */
    public function dashboardTicketWorkflowDefinition(TenantContext $context): array
    {
        $this->authorize($context, 'hospitality.kitchen.view');
        $canManage = true;
        try {
            $this->authorize($context, 'hospitality.kitchen.manage');
        } catch (\\DomainException) {
            $canManage = false;
        }
        $transitions = [
            'queued'=>['preparing','canceled'],
            'preparing'=>['ready','canceled'],
            'ready'=>['served','canceled'],
            'served'=>[],
            'canceled'=>[],
        ];
        return [
            'statuses'=>array_keys($transitions),
            'transitions'=>$canManage ? $transitions : [],
            'status_labels'=>[
                'queued'=>'در صف','preparing'=>'در حال آماده‌سازی','ready'=>'آماده',
                'served'=>'تحویل‌شده','canceled'=>'لغوشده',
            ],
            'can_manage'=>$canManage,
        ];
    }

    public function queue(TenantContext $context, string $status = 'active', int $limit = 50): array
    {
        $this->authorize($context, 'hospitality.kitchen.view');
        $where = '';
        $params = [$context->tenantId,$context->productId,$context->branchId];
        if ($status !== 'active') {
            if (!in_array($status, ['queued','preparing','ready','served','canceled'], true)) {
                throw new \InvalidArgumentException('Invalid kitchen ticket status.');
            }
            $where = ' AND k.status=?';
            $params[] = $status;
        } else {
            $where = " AND k.status IN ('queued','preparing','ready')";
        }
        $limit = max(1,min(100,$limit));

        return Database::all(
            'SELECT k.id,k.order_id,k.station,k.status,k.priority,k.queued_at,k.started_at,k.ready_at,k.served_at,
                    o.code AS order_code,o.type AS order_type,o.note AS order_note,o.total AS order_total
             FROM hospitality_kitchen_tickets k
             JOIN orders o ON o.id=k.order_id AND o.tenant_id=k.tenant_id AND o.branch_id=k.branch_id AND o.saas_product_id=k.product_id
             WHERE k.tenant_id=? AND k.product_id=? AND k.branch_id=?' . $where . '
             ORDER BY k.priority DESC,k.queued_at ASC,k.id ASC LIMIT ' . $limit,
            $params
        );
    }

    public function createTicket(TenantContext $context, int $orderId, string $station = 'main', int $priority = 0): int
    {
        $this->authorize($context, 'hospitality.kitchen.manage');
        $this->assertHospitalityProduct($context);
        if ($orderId < 1 || !preg_match('/^[a-z][a-z0-9_-]{1,59}$/', $station) || $priority < 0 || $priority > 9) {
            throw new \InvalidArgumentException('Invalid kitchen ticket details.');
        }
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            // Order row is the common lock for ticket creation and direct order transitions.
            $order = Database::one(
                'SELECT id,status,saas_product_id FROM orders WHERE id=? AND tenant_id=? AND branch_id=? FOR UPDATE',
                [$orderId,$context->tenantId,$context->branchId]
            );
            if (!$order) {
                throw new \DomainException('Order not found in the selected tenant and branch.');
            }
            if ($order['saas_product_id'] === null || (int)$order['saas_product_id'] !== $context->productId) {
                throw new \DomainException('Order is not explicitly owned by the selected SaaS product.');
            }
            if (in_array($order['status'],['completed','canceled'],true)) {
                throw new \DomainException('Completed or canceled orders cannot enter the kitchen queue.');
            }

            $existing = Database::one(
                'SELECT id FROM hospitality_kitchen_tickets WHERE tenant_id=? AND product_id=? AND order_id=? FOR UPDATE',
                [$context->tenantId,$context->productId,$orderId]
            );
            if ($existing) {
                $pdo->commit();
                return (int) $existing['id'];
            }

            $ticketId = Database::insert(
                "INSERT INTO hospitality_kitchen_tickets
                    (tenant_id,product_id,branch_id,order_id,station,status,priority,created_by)
                 VALUES(?,?,?,?,?,'queued',?,?)",
                [$context->tenantId,$context->productId,$context->branchId,$orderId,$station,$priority,$context->userId]
            );
            $pdo->commit();
            return $ticketId;
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $error;
        }
    }

    public function transition(TenantContext $context, int $ticketId, string $nextStatus, string $note = ''): void
    {
        $this->authorize($context, 'hospitality.kitchen.manage');
        if (!in_array($nextStatus, ['preparing','ready','served','canceled'], true)) {
            throw new \InvalidArgumentException('Invalid kitchen transition.');
        }
        $note = mb_substr(trim($note),0,255);
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $ticketPreview = Database::one(
                'SELECT order_id FROM hospitality_kitchen_tickets
                 WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? LIMIT 1',
                [$ticketId,$context->tenantId,$context->productId,$context->branchId]
            );
            if (!$ticketPreview) {
                throw new \DomainException('Kitchen ticket not found in the selected scope.');
            }
            $lockedOrder = Database::one(
                'SELECT id FROM orders WHERE id=? AND tenant_id=? AND saas_product_id=? AND branch_id=? FOR UPDATE',
                [(int)$ticketPreview['order_id'],$context->tenantId,$context->productId,$context->branchId]
            );
            if (!$lockedOrder) {
                throw new \DomainException('Kitchen ticket order is not owned by the selected product and branch.');
            }
            $ticket = Database::one(
                'SELECT id,status,order_id FROM hospitality_kitchen_tickets
                 WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? FOR UPDATE',
                [$ticketId,$context->tenantId,$context->productId,$context->branchId]
            );
            if (!$ticket) {
                throw new \DomainException('Kitchen ticket not found in the selected scope.');
            }
            $current = (string) $ticket['status'];
            $allowed = [
                'queued'=>['preparing','canceled'],
                'preparing'=>['ready','canceled'],
                'ready'=>['served','canceled'],
                'served'=>[],
                'canceled'=>[],
            ];
            if ($current === $nextStatus) {
                $pdo->commit();
                return;
            }
            if (!in_array($nextStatus,$allowed[$current] ?? [],true)) {
                throw new \DomainException('Kitchen ticket transition is not allowed.');
            }
            if ($current === 'queued' && $nextStatus === 'preparing') {
                (new InventoryRecipeService())->consumeForKitchenTicket($context,$ticketId);
            }
            $this->syncOrderStatus($context,(int)$ticket['order_id'],$nextStatus);
            Database::run(
                "UPDATE hospitality_kitchen_tickets
                 SET status=?,
                     started_at=CASE WHEN ?='preparing' THEN COALESCE(started_at,NOW()) ELSE started_at END,
                     ready_at=CASE WHEN ?='ready' THEN NOW() ELSE ready_at END,
                     served_at=CASE WHEN ?='served' THEN NOW() ELSE served_at END
                 WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?",
                [$nextStatus,$nextStatus,$nextStatus,$nextStatus,$ticketId,$context->tenantId,$context->productId,$context->branchId]
            );
            Database::run(
                'INSERT INTO hospitality_kitchen_ticket_events(ticket_id,from_status,to_status,note,actor_user_id)
                 VALUES(?,?,?,?,?)',
                [$ticketId,$current,$nextStatus,$note,$context->userId]
            );
            Database::run(
                "INSERT INTO audit_events(tenant_id,actor_user_id,event_key,subject_type,subject_id,payload_json)
                 VALUES(?,?,'hospitality.kitchen.transition','kitchen_ticket',?,?)",
                [$context->tenantId,$context->userId,$ticketId,json_encode(['product_id'=>$context->productId,'branch_id'=>$context->branchId,'from'=>$current,'to'=>$nextStatus],JSON_THROW_ON_ERROR)]
            );
                        (new WorkflowReportingService())->recordTransition($context,'kitchen_ticket',$ticketId,'status.changed',$current,$nextStatus,$note);
$pdo->commit();
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $error;
        }
    }

    /**
     * Keep the customer order and kitchen ticket in one transaction.
     * A kitchen transition cannot silently operate on an incompatible order state.
     */
    private function syncOrderStatus(TenantContext $context,int $orderId,string $ticketStatus): void
    {
        $order=Database::one(
            'SELECT id,status,customer_id,points_earned,total FROM orders
             WHERE id=? AND tenant_id=? AND saas_product_id=? AND branch_id=? FOR UPDATE',
            [$orderId,$context->tenantId,$context->productId,$context->branchId]
        );
        if(!$order)throw new \DomainException('Kitchen ticket order is not owned by the selected product and branch.');
        $current=(string)$order['status'];
        $target=match($ticketStatus){
            'preparing'=>'preparing',
            'ready'=>'ready',
            'served'=>'completed',
            'canceled'=>'canceled',
            default=>null,
        };
        if($target===null)return;
        if($current===$target)return;
        if($ticketStatus==='preparing'&&$current==='pending')$steps=['confirmed','preparing'];
        elseif($ticketStatus==='preparing'&&$current==='confirmed')$steps=['preparing'];
        elseif($ticketStatus==='ready'&&$current==='preparing')$steps=['ready'];
        elseif($ticketStatus==='served'&&$current==='ready')$steps=['completed'];
        elseif($ticketStatus==='canceled'&&in_array($current,['pending','confirmed','preparing','ready'],true))$steps=['canceled'];
        else throw new \DomainException('Order status is not compatible with the requested kitchen transition.');

        foreach($steps as $next){
            $changed=Database::run(
                'UPDATE orders SET status=?,completed_at=? WHERE id=? AND tenant_id=? AND saas_product_id=? AND branch_id=? AND status=?',
                [$next,$next==='completed'?date('Y-m-d H:i:s'):null,$orderId,$context->tenantId,$context->productId,$context->branchId,$current]
            )->rowCount();
            if($changed!==1)throw new \DomainException('Order changed concurrently while its kitchen ticket was transitioning.');
            Database::run(
                'INSERT INTO audit_events(tenant_id,actor_user_id,event_key,subject_type,subject_id,payload_json) VALUES(?,?,?,?,?,?)',
                [$context->tenantId,$context->userId,'order.status.changed','order',$orderId,json_encode(['product_id'=>$context->productId,'branch_id'=>$context->branchId,'from'=>$current,'to'=>$next,'source'=>'kitchen_ticket'],JSON_THROW_ON_ERROR)]
            );
            $current=$next;
        }
        if($current==='completed'&&(int)($order['customer_id']??0)>0&&(int)$order['points_earned']===0){
            $points=LoyaltyService::awardForOrder($context->tenantId,(int)$order['customer_id'],$orderId,(int)$order['total']);
            if($points>0)Database::run('UPDATE orders SET points_earned=? WHERE id=? AND tenant_id=? AND saas_product_id=? AND branch_id=?',[$points,$orderId,$context->tenantId,$context->productId,$context->branchId]);
        }
    }

    public function events(TenantContext $context, int $ticketId): array
    {
        $this->authorize($context, 'hospitality.kitchen.view');
        if (!Database::scalar(
            'SELECT id FROM hospitality_kitchen_tickets WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?',
            [$ticketId,$context->tenantId,$context->productId,$context->branchId]
        )) {
            throw new \DomainException('Kitchen ticket not found in the selected scope.');
        }

        return Database::all(
            'SELECT id,from_status,to_status,note,actor_user_id,created_at
             FROM hospitality_kitchen_ticket_events WHERE ticket_id=? ORDER BY id',
            [$ticketId]
        );
    }

    private function authorize(TenantContext $context, string $permission): void
    {
        $industry = (string) Database::scalar(
            'SELECT i.slug FROM saas_products p JOIN industries i ON i.id=p.industry_id WHERE p.id=?',
            [$context->productId]
        );
        if ($industry === 'restaurant') {
            (new ModuleAccessService())->requirePermission($context,'restaurant-operations',$permission);
            return;
        }
        if ($industry === 'cafe') {
            $cafePermission = $permission === 'hospitality.kitchen.view' ? 'cafe.orders.view' : 'cafe.orders.manage';
            (new ModuleAccessService())->requirePermission($context,'cafe-operations',$cafePermission);
            return;
        }
        throw new \DomainException('Hospitality operations are only available to restaurant and cafe products.');
    }

    private function assertHospitalityProduct(TenantContext $context): void
    {
        $industry = (string) Database::scalar(
            'SELECT i.slug FROM saas_products p JOIN industries i ON i.id=p.industry_id WHERE p.id=?',
            [$context->productId]
        );
        if (!in_array($industry,['restaurant','cafe'],true)) {
            throw new \DomainException('Kitchen operations are only available to restaurant and cafe products.');
        }
    }
}
