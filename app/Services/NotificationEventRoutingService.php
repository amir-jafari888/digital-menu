<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\TenantContext;
use DomainException;
use Throwable;

final class NotificationEventRoutingService
{
    public function saveRoute(TenantContext $context,array $input): int
    {
        $this->authorize($context);
        $eventKey=strtolower(trim((string)($input['event_key']??'')));
        $aggregateType=strtolower(trim((string)($input['aggregate_type']??'')));
        $actionKey=strtolower(trim((string)($input['action_key']??'*')));
        $templateKey=strtolower(trim((string)($input['template_key']??'')));
        if(!preg_match('/^[a-z][a-z0-9._-]{1,99}$/',$eventKey)||$eventKey!=='workflow.transitioned'||$aggregateType!=='booking'||(!preg_match('/^[a-z][a-z0-9._-]{1,79}$/',$actionKey)&&$actionKey!=='*')||!preg_match('/^[a-z][a-z0-9._-]{1,79}$/',$templateKey))throw new \InvalidArgumentException('Only scoped booking workflow event routes are currently supported.');
        if(!Database::scalar("SELECT id FROM notification_templates WHERE tenant_id=? AND product_id=? AND template_key=? AND is_active=1",[$context->tenantId,$context->productId,$templateKey]))throw new DomainException('An active notification template is required before creating an event route.');
        Database::run('INSERT INTO notification_event_routes(tenant_id,product_id,branch_id,event_key,aggregate_type,action_key,template_key,created_by) VALUES(?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE template_key=VALUES(template_key),is_active=1,updated_at=NOW()',[$context->tenantId,$context->productId,$context->branchId,$eventKey,$aggregateType,$actionKey,$templateKey,$context->userId]);
        return (int)Database::scalar('SELECT id FROM notification_event_routes WHERE tenant_id=? AND product_id=? AND branch_id=? AND event_key=? AND aggregate_type=? AND action_key=?',[$context->tenantId,$context->productId,$context->branchId,$eventKey,$aggregateType,$actionKey]);
    }

    public function routes(TenantContext $context): array
    {
        $this->authorize($context);
        return Database::all('SELECT id,event_key,aggregate_type,action_key,template_key,is_active,created_at,updated_at FROM notification_event_routes WHERE tenant_id=? AND product_id=? AND branch_id=? ORDER BY event_key,aggregate_type,action_key,id',[$context->tenantId,$context->productId,$context->branchId]);
    }

    /** @return array{claimed:int,published:int,notifications_enqueued:int,skipped:int,failed:int} */
    public function process(TenantContext $context,int $limit=20): array
    {
        $this->authorize($context);
        if($limit<1||$limit>100)throw new \InvalidArgumentException('Domain notification worker limit must be between 1 and 100.');
        $result=['claimed'=>0,'published'=>0,'notifications_enqueued'=>0,'skipped'=>0,'failed'=>0];
        $workflow=new WorkflowReportingService();$notifications=new NotificationService();$crm=new CustomerCRMService();
        for($i=0;$i<$limit;$i++){
            $event=$workflow->claimDomainEvent($context);if($event===null)break;
            $result['claimed']++;$eventId=(int)$event['id'];
            try{
                $payload=json_decode((string)$event['payload_json'],true,32,JSON_THROW_ON_ERROR);
                $action=(string)($payload['action']??'');
                $route=Database::one("SELECT template_key FROM notification_event_routes WHERE tenant_id=? AND product_id=? AND branch_id=? AND event_key=? AND aggregate_type=? AND action_key IN (?, '*') AND is_active=1 ORDER BY (action_key=?) DESC,id DESC LIMIT 1",[$context->tenantId,$context->productId,$context->branchId,(string)$event['event_key'],(string)$event['aggregate_type'],$action,$action]);
                if(!$route){$workflow->markDomainEventPublished($context,$eventId);$result['published']++;$result['skipped']++;continue;}
                if((string)$event['aggregate_type']!=='booking')throw new DomainException('Unsupported notification event aggregate.');
                $booking=Database::one('SELECT id,customer_id,title,starts_at,ends_at,status FROM bookings WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?',[(int)$event['aggregate_id'],$context->tenantId,$context->productId,$context->branchId]);
                if(!$booking||(int)($booking['customer_id']??0)<1){$workflow->markDomainEventPublished($context,$eventId);$result['published']++;$result['skipped']++;continue;}
                $template=Database::one('SELECT channel,purpose FROM notification_templates WHERE tenant_id=? AND product_id=? AND template_key=? AND is_active=1 ORDER BY id DESC LIMIT 1',[$context->tenantId,$context->productId,(string)$route['template_key']]);
                if(!$template)throw new DomainException('Notification route template is no longer active.');
                if(!$crm->canContact($context,(int)$booking['customer_id'],(string)$template['channel'],(string)$template['purpose'])){$workflow->markDomainEventPublished($context,$eventId);$result['published']++;$result['skipped']++;continue;}
                $customer=$crm->get($context,(int)$booking['customer_id']);
                $variables=[
                    'customer_name'=>(string)$customer['display_name'],
                    'booking_title'=>(string)$booking['title'],
                    'starts_at'=>(string)$booking['starts_at'],
                    'ends_at'=>(string)$booking['ends_at'],
                    'booking_status'=>(string)$booking['status'],
                    'event_action'=>$action,
                    'reason'=>(string)($payload['reason']??''),
                ];
                $notifications->enqueue($context,(int)$booking['customer_id'],(string)$route['template_key'],$variables,'domain-event:'.$eventId);
                $workflow->markDomainEventPublished($context,$eventId);
                $result['published']++;$result['notifications_enqueued']++;
            }catch(Throwable $error){
                try{$workflow->markDomainEventFailed($context,$eventId,get_class($error).': '.$error->getMessage());}catch(Throwable){}
                $result['failed']++;
            }
        }
        return $result;
    }

    private function authorize(TenantContext $context): void
    {
        (new ModuleAccessService())->requirePermission($context,'workflow-reporting-engine','workflow.manage');
        (new ModuleAccessService())->requirePermission($context,'notification-engine','notifications.manage');
    }
}
