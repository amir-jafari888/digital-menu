<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\TenantContext;
use DomainException;
use Throwable;

final class NotificationEventRoutingService
{
    /** Static allow-list: table names are never accepted from event payloads. */
    private const VERTICAL_AGGREGATES = [
        'gym_memberships'=>'gym',
        'apparel_variants'=>'apparel',
        'real_estate_listings'=>'real-estate',
        'travel_bookings'=>'travel-agency',
        'hotel_reservations'=>'hotel',
        'auto_repair_work_orders'=>'auto-repair',
        'car_wash_queue'=>'car-wash',
        'petshop_catalog_items'=>'pet-shop',
        'clinic_appointments'=>'clinic',
        'veterinary_appointments'=>'veterinary',
        'bakery_custom_orders'=>'bakery',
        'florist_orders'=>'florist',
        'laundry_orders'=>'laundry',
        'cleaning_requests'=>'cleaning',
        'photography_projects'=>'photography',
        'event_bookings'=>'event-venue',
        'service_work_orders'=>'service-company',
    ];
    public function saveRoute(TenantContext $context,array $input): int
    {
        $this->authorize($context);
        $eventKey=strtolower(trim((string)($input['event_key']??'')));
        $aggregateType=strtolower(trim((string)($input['aggregate_type']??'')));
        $actionKey=strtolower(trim((string)($input['action_key']??'*')));
        $templateKey=strtolower(trim((string)($input['template_key']??'')));
        if(!preg_match('/^[a-z][a-z0-9._-]{1,99}$/',$eventKey)||$eventKey!=='workflow.transitioned'||!in_array($aggregateType,['booking','salon_appointment','kitchen_ticket','education_enrollment',...array_keys(self::VERTICAL_AGGREGATES)],true)||(!preg_match('/^[a-z][a-z0-9._-]{1,79}$/',$actionKey)&&$actionKey!=='*')||!preg_match('/^[a-z][a-z0-9._-]{1,79}$/',$templateKey))throw new \InvalidArgumentException('Unsupported workflow notification aggregate or route.');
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
                $aggregateType=(string)$event['aggregate_type'];
                $aggregateId=(int)$event['aggregate_id'];
                $customerId=0;
                $variables=[
                    'event_action'=>$action,
                    'reason'=>(string)($payload['reason']??''),
                    'record_type'=>$aggregateType,
                    'record_reference'=>(string)$aggregateId,
                ];
                if($aggregateType==='booking'){
                    $record=Database::one('SELECT id,customer_id,title,starts_at,ends_at,status FROM bookings WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?',[$aggregateId,$context->tenantId,$context->productId,$context->branchId]);
                    if($record){
                        $customerId=(int)($record['customer_id']??0);
                        $variables['booking_title']=(string)$record['title'];
                        $variables['starts_at']=(string)$record['starts_at'];
                        $variables['ends_at']=(string)$record['ends_at'];
                        $variables['booking_status']=(string)$record['status'];
                        $variables['record_status']=(string)$record['status'];
                    }
                }elseif($aggregateType==='salon_appointment'){
                    $record=Database::one('SELECT id,customer_profile_id,status FROM salon_appointments WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?',[$aggregateId,$context->tenantId,$context->productId,$context->branchId]);
                    if($record){$customerId=(int)($record['customer_profile_id']??0);$variables['record_status']=(string)$record['status'];}
                }elseif($aggregateType==='kitchen_ticket'){
                    $record=Database::one(
                        'SELECT t.id,t.status,l.customer_profile_id FROM hospitality_kitchen_tickets t
                         JOIN industry_record_links l ON l.record_id=t.id AND l.industry_slug=\'kitchen-ticket\' AND l.tenant_id=t.tenant_id AND l.product_id=t.product_id AND l.branch_id=t.branch_id
                         WHERE t.id=? AND t.tenant_id=? AND t.product_id=? AND t.branch_id=?',
                        [$aggregateId,$context->tenantId,$context->productId,$context->branchId]
                    );
                    if($record){$customerId=(int)($record['customer_profile_id']??0);$variables['record_status']=(string)$record['status'];}
                }elseif($aggregateType==='education_enrollment'){
                    $record=Database::one(
                        'SELECT e.id,e.status,l.customer_profile_id FROM education_enrollments e
                         JOIN education_students s ON s.id=e.student_id AND s.tenant_id=e.tenant_id AND s.product_id=e.product_id
                         JOIN industry_record_links l ON l.record_id=s.id AND l.industry_slug=\'education-student\' AND l.tenant_id=e.tenant_id AND l.product_id=e.product_id AND l.branch_id=?
                         WHERE e.id=? AND e.tenant_id=? AND e.product_id=?',
                        [$context->branchId,$aggregateId,$context->tenantId,$context->productId]
                    );
                    if($record){$customerId=(int)($record['customer_profile_id']??0);$variables['record_status']=(string)$record['status'];}
                }elseif(isset(self::VERTICAL_AGGREGATES[$aggregateType])){
                    $industry=self::VERTICAL_AGGREGATES[$aggregateType];
                    $record=Database::one(
                        'SELECT r.id,r.status,l.customer_profile_id FROM '.$aggregateType.' r
                         JOIN industry_record_links l ON l.record_id=r.id AND l.industry_slug=? AND l.tenant_id=r.tenant_id AND l.product_id=r.product_id AND l.branch_id=r.branch_id
                         WHERE r.id=? AND r.tenant_id=? AND r.product_id=? AND r.branch_id=?',
                        [$industry,$aggregateId,$context->tenantId,$context->productId,$context->branchId]
                    );
                    if($record){$customerId=(int)($record['customer_profile_id']??0);$variables['record_status']=(string)$record['status'];}
                }else{
                    throw new DomainException('Unsupported notification event aggregate.');
                }
                if($customerId<1){$workflow->markDomainEventPublished($context,$eventId);$result['published']++;$result['skipped']++;continue;}
                $template=Database::one('SELECT channel,purpose FROM notification_templates WHERE tenant_id=? AND product_id=? AND template_key=? AND is_active=1 ORDER BY id DESC LIMIT 1',[$context->tenantId,$context->productId,(string)$route['template_key']]);
                if(!$template)throw new DomainException('Notification route template is no longer active.');
                if(!$crm->canContact($context,$customerId,(string)$template['channel'],(string)$template['purpose'])){$workflow->markDomainEventPublished($context,$eventId);$result['published']++;$result['skipped']++;continue;}
                $customer=$crm->get($context,$customerId);
                $variables['customer_name']=(string)$customer['display_name'];
                $notifications->enqueue($context,$customerId,(string)$route['template_key'],$variables,'domain-event:'.$eventId);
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
