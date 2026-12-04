<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\TenantContext;

final class WorkflowReportingService
{
    /** Caller must already have authorized the domain transition; this method joins the caller's transaction. */
    public function recordTransition(TenantContext $context,string $subjectType,int $subjectId,string $action,string $from,string $to,string $reason='',array $metadata=[]): int
    {
        if(!preg_match('/^[a-z][a-z0-9._-]{1,79}$/',$subjectType)||$subjectId<1||!preg_match('/^[a-z][a-z0-9._-]{1,79}$/',$action)||mb_strlen($from)>40||mb_strlen($to)>40||mb_strlen($reason)>500)throw new \InvalidArgumentException('Invalid workflow history event.');
        $historyId=Database::insert('INSERT INTO workflow_event_history(tenant_id,product_id,branch_id,subject_type,subject_id,action_key,from_state,to_state,reason,metadata_json,actor_user_id) VALUES(?,?,?,?,?,?,?,?,?,?,?)',[$context->tenantId,$context->productId,$context->branchId,$subjectType,$subjectId,$action,$from,$to,$reason,$metadata===[]?null:json_encode($metadata,JSON_THROW_ON_ERROR),$context->userId]);
$payload=['history_id'=>$historyId,'action'=>$action,'from_state'=>$from,'to_state'=>$to,'reason'=>$reason,'metadata'=>$metadata,'actor_user_id'=>$context->userId];
Database::insert('INSERT INTO domain_event_outbox(tenant_id,product_id,branch_id,event_key,aggregate_type,aggregate_id,idempotency_key,payload_json) VALUES(?,?,?,?,?,?,?,?)',[$context->tenantId,$context->productId,$context->branchId,'workflow.transitioned',$subjectType,$subjectId,'workflow-history-'.$historyId,json_encode($payload,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]);
return $historyId;
    }

    public function history(TenantContext $context,string $subjectType,int $subjectId,int $limit=50): array
    {
        $this->authorize($context,'workflow.view');
        if(!preg_match('/^[a-z][a-z0-9._-]{1,79}$/',$subjectType)||$subjectId<1)throw new \InvalidArgumentException('Invalid workflow subject.');
        $limit=max(1,min(100,$limit));
        return Database::all('SELECT id,subject_type,subject_id,action_key,from_state,to_state,reason,metadata_json,actor_user_id,created_at FROM workflow_event_history WHERE tenant_id=? AND product_id=? AND branch_id=? AND subject_type=? AND subject_id=? ORDER BY id DESC LIMIT '.$limit,[$context->tenantId,$context->productId,$context->branchId,$subjectType,$subjectId]);
    }


    /** @return array{events:array<int,array<string,mixed>>,next_cursor:?int,has_more:bool} */
    public function historyPage(TenantContext $context,string $subjectType,int $subjectId,int $limit=50,int $beforeId=0): array
    {
        $this->authorize($context,'workflow.view');
        if(!preg_match('/^[a-z][a-z0-9._-]{1,79}$/',$subjectType)||$subjectId<1||$beforeId<0)throw new \InvalidArgumentException('Invalid workflow history cursor.');
        $limit=max(1,min(100,$limit));
        $sql='SELECT id,subject_type,subject_id,action_key,from_state,to_state,reason,metadata_json,actor_user_id,created_at FROM workflow_event_history WHERE tenant_id=? AND product_id=? AND branch_id=? AND subject_type=? AND subject_id=?';
        $params=[$context->tenantId,$context->productId,$context->branchId,$subjectType,$subjectId];
        if($beforeId>0){$sql.=' AND id<?';$params[]=$beforeId;}
        $rows=Database::all($sql.' ORDER BY id DESC LIMIT '.($limit+1),$params);
        $hasMore=count($rows)>$limit;
        if($hasMore)array_pop($rows);
        return ['events'=>$rows,'next_cursor'=>$hasMore?(int)$rows[count($rows)-1]['id']:null,'has_more'=>$hasMore];
    }

    public function enqueueDomainEvent(TenantContext $context,string $eventKey,string $aggregateType,int $aggregateId,string $idempotencyKey,array $payload): int
    {
        $this->authorize($context,'workflow.manage');
        if(!preg_match('/^[a-z][a-z0-9._-]{1,99}$/',$eventKey)||!preg_match('/^[a-z][a-z0-9._-]{1,79}$/',$aggregateType)||$aggregateId<1||!preg_match('/^[A-Za-z0-9._:-]{8,120}$/',$idempotencyKey))throw new \InvalidArgumentException('Invalid domain event.');
        $aggregateTable=match($aggregateType){'booking'=>'bookings',default=>throw new \InvalidArgumentException('Unsupported domain event aggregate type.')};
        $aggregate=Database::one('SELECT id FROM '.$aggregateTable.' WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?',[$aggregateId,$context->tenantId,$context->productId,$context->branchId]);
        if(!$aggregate)throw new \DomainException('Domain event aggregate not found in the current tenant, product and branch.');
        $json=json_encode($payload,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
        $canonicalize=function($value)use(&$canonicalize){
            if(!is_array($value))return $value;
            if(array_is_list($value))return array_map($canonicalize,$value);
            ksort($value,SORT_STRING);
            foreach($value as $key=>$child)$value[$key]=$canonicalize($child);
            return $value;
        };
        $existing=Database::one('SELECT id,event_key,aggregate_type,aggregate_id,payload_json FROM domain_event_outbox WHERE tenant_id=? AND product_id=? AND idempotency_key=?',[$context->tenantId,$context->productId,$idempotencyKey]);
        if($existing){
            $storedPayload=json_decode((string)$existing['payload_json'],true,512,JSON_THROW_ON_ERROR);
            if($existing['event_key']!==$eventKey||$existing['aggregate_type']!==$aggregateType||(int)$existing['aggregate_id']!==$aggregateId||$canonicalize($storedPayload)!==$canonicalize($payload))throw new \DomainException('Domain event idempotency key was reused with different content.');
            return (int)$existing['id'];
        }
        return Database::insert('INSERT INTO domain_event_outbox(tenant_id,product_id,branch_id,event_key,aggregate_type,aggregate_id,idempotency_key,payload_json) VALUES(?,?,?,?,?,?,?,?)',[$context->tenantId,$context->productId,$context->branchId,$eventKey,$aggregateType,$aggregateId,$idempotencyKey,$json]);
    }

    public function claimDomainEvent(TenantContext $context): ?array
    {
        $this->authorize($context,'workflow.manage');
        $pdo=Database::pdo();$pdo->beginTransaction();
        try{
            Database::run("UPDATE domain_event_outbox SET status='retry',locked_at=NULL,next_attempt_at=NOW() WHERE tenant_id=? AND product_id=? AND branch_id=? AND status='processing' AND locked_at<NOW()-INTERVAL 5 MINUTE",[$context->tenantId,$context->productId,$context->branchId]);
            $row=Database::one("SELECT id,event_key,aggregate_type,aggregate_id,payload_json FROM domain_event_outbox WHERE tenant_id=? AND product_id=? AND branch_id=? AND status IN ('pending','retry') AND next_attempt_at<=NOW() ORDER BY id LIMIT 1 FOR UPDATE SKIP LOCKED",[$context->tenantId,$context->productId,$context->branchId]);
            if(!$row){$pdo->commit();return null;}
            Database::run("UPDATE domain_event_outbox SET status='processing',attempts=attempts+1,locked_at=NOW() WHERE id=?",[(int)$row['id']]);
            $pdo->commit();
            return $row;
        }catch(\Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }

    public function markDomainEventPublished(TenantContext $context,int $eventId): void
    {
        $this->authorize($context,'workflow.manage');
        $changed=Database::run("UPDATE domain_event_outbox SET status='published',published_at=NOW(),locked_at=NULL,last_error='' WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? AND status='processing'",[$eventId,$context->tenantId,$context->productId,$context->branchId])->rowCount();
        if($changed!==1)throw new \DomainException('Processing domain event not found in current scope.');
    }

    public function markDomainEventFailed(TenantContext $context,int $eventId,string $error,int $maxAttempts=5): void
    {
        $this->authorize($context,'workflow.manage');
        if($maxAttempts<1||$maxAttempts>20||trim($error)==='')throw new \InvalidArgumentException('Invalid domain event failure details.');
        $pdo=Database::pdo();$pdo->beginTransaction();
        try{
            $row=Database::one("SELECT attempts FROM domain_event_outbox WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? AND status='processing' FOR UPDATE",[$eventId,$context->tenantId,$context->productId,$context->branchId]);
            if(!$row)throw new \DomainException('Processing domain event not found in current scope.');
            $attempts=(int)$row['attempts'];$dead=$attempts>=$maxAttempts;$delay=min(3600,30*(2**min(7,max(0,$attempts-1))));
            $next=(new \DateTimeImmutable())->modify('+'.$delay.' seconds')->format('Y-m-d H:i:s');
            $changed=Database::run("UPDATE domain_event_outbox SET status=?,locked_at=NULL,next_attempt_at=?,last_error=? WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? AND status='processing'",[$dead?'dead':'retry',$next,mb_substr(trim($error),0,500),$eventId,$context->tenantId,$context->productId,$context->branchId])->rowCount();
            if($changed!==1)throw new \DomainException('Processing domain event not found in current scope.');
            $pdo->commit();
        }catch(\Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }
    public function operationalSummary(TenantContext $context,string $from,string $to): array
    {
        $this->authorize($context,'reports.view');
        [$start,$end]=$this->range($from,$to);
        $bookings=Database::all('SELECT status,COUNT(*) AS total FROM bookings WHERE tenant_id=? AND product_id=? AND branch_id=? AND starts_at>=? AND starts_at<? GROUP BY status',[$context->tenantId,$context->productId,$context->branchId,$start,$end]);
        $bookingCounts=[];foreach($bookings as $row)$bookingCounts[(string)$row['status']]=(int)$row['total'];
        $inventory=Database::one('SELECT COUNT(*) AS item_count,COALESCE(SUM(quantity_on_hand),0) AS quantity_total,SUM(CASE WHEN quantity_on_hand<=reorder_level THEN 1 ELSE 0 END) AS low_stock_count FROM inventory_items WHERE tenant_id=? AND product_id=? AND branch_id=? AND is_active=1',[$context->tenantId,$context->productId,$context->branchId])??[];
        $customers=(int)Database::scalar("SELECT COUNT(*) FROM customer_profiles WHERE tenant_id=? AND product_id=? AND branch_id=? AND status='active'",[$context->tenantId,$context->productId,$context->branchId]);
        $staff=(int)Database::scalar("SELECT COUNT(*) FROM staff_profiles WHERE tenant_id=? AND product_id=? AND branch_id=? AND status='active'",[$context->tenantId,$context->productId,$context->branchId]);
        $notifications=Database::all('SELECT status,COUNT(*) AS total FROM notification_outbox WHERE tenant_id=? AND product_id=? AND branch_id=? GROUP BY status',[$context->tenantId,$context->productId,$context->branchId]);
        $notificationCounts=[];foreach($notifications as $row)$notificationCounts[(string)$row['status']]=(int)$row['total'];
        return [
            'period'=>['from'=>$start,'to'=>$end],
            'bookings_by_status'=>$bookingCounts,
            'inventory'=>['active_items'=>(int)($inventory['item_count']??0),'quantity_total'=>(float)($inventory['quantity_total']??0),'low_stock_items'=>(int)($inventory['low_stock_count']??0)],
            'active_customers'=>$customers,
            'active_staff'=>$staff,
            'notifications_by_status'=>$notificationCounts,
            'financial_metrics'=>null,
        ];
    }

    private function range(string $from,string $to): array
    {
        foreach([$from,$to] as $v)if(!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/',$v))throw new \InvalidArgumentException('Reporting period uses YYYY-MM-DD HH:MM:SS business-local timestamps.');
        $a=new \DateTimeImmutable($from);$b=new \DateTimeImmutable($to);if($b<=$a||$b->getTimestamp()-$a->getTimestamp()>366*86400)throw new \InvalidArgumentException('Reporting period must be positive and no longer than one year.');
        return [$a->format('Y-m-d H:i:s'),$b->format('Y-m-d H:i:s')];
    }
    private function authorize(TenantContext $context,string $permission): void {(new ModuleAccessService())->requirePermission($context,'workflow-reporting-engine',$permission);}
}
