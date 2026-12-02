<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\TenantContext;

/**
 * API-first vertical workflows for the 17 non-pilot industries.
 * Table/column identifiers are static allow-lists; values are always bound.
 * Clinic and veterinary records deliberately contain scheduling metadata only.
 */
final class IndustryVerticalService
{
    private const DEFINITIONS = [
        'gym' => ['module'=>'gym-operations','table'=>'gym_memberships','fields'=>['member_name'=>'string','phone'=>'string','plan_name'=>'string','starts_at'=>'date','ends_at'=>'date','session_limit'=>'int','sessions_used'=>'int'],'required'=>['member_name','plan_name','starts_at','ends_at'],'statuses'=>['active','expired','suspended','canceled'],'transitions'=>['active'=>['suspended','expired','canceled'],'suspended'=>['active','canceled'],'expired'=>[],'canceled'=>[]]],
        'apparel' => ['module'=>'apparel-operations','table'=>'apparel_variants','fields'=>['product_name'=>'string','sku'=>'string','size_label'=>'string','color_label'=>'string','stock_qty'=>'decimal','unit_price'=>'int'],'required'=>['product_name','sku'],'statuses'=>['active','inactive','discontinued'],'transitions'=>['active'=>['inactive','discontinued'],'inactive'=>['active','discontinued'],'discontinued'=>[]]],
        'real-estate' => ['module'=>'real-estate-operations','table'=>'real_estate_listings','fields'=>['title'=>'string','property_type'=>'string','city'=>'string','district'=>'string','area_sqm'=>'decimal','bedrooms'=>'int','asking_price'=>'int'],'required'=>['title','property_type','city'],'statuses'=>['draft','active','reserved','sold','rented','archived'],'transitions'=>['draft'=>['active','archived'],'active'=>['reserved','sold','rented','archived'],'reserved'=>['active','sold','rented'],'sold'=>[],'rented'=>[],'archived'=>[]]],
        'travel-agency' => ['module'=>'travel-agency-operations','table'=>'travel_bookings','fields'=>['trip_name'=>'string','lead_name'=>'string','contact_phone'=>'string','departure_at'=>'datetime','capacity'=>'int','passenger_count'=>'int','total_price'=>'int'],'required'=>['trip_name','lead_name','departure_at','capacity'],'statuses'=>['pending','confirmed','paid','canceled','completed'],'transitions'=>['pending'=>['confirmed','canceled'],'confirmed'=>['paid','canceled'],'paid'=>['completed'],'completed'=>[],'canceled'=>[]]],
        'hotel' => ['module'=>'hotel-operations','table'=>'hotel_reservations','fields'=>['room_code'=>'string','guest_name'=>'string','starts_at'=>'datetime','ends_at'=>'datetime','guest_count'=>'int','total_price'=>'int'],'required'=>['room_code','guest_name','starts_at','ends_at'],'statuses'=>['pending','confirmed','checked_in','checked_out','canceled','no_show'],'transitions'=>['pending'=>['confirmed','canceled'],'confirmed'=>['checked_in','canceled','no_show'],'checked_in'=>['checked_out'],'checked_out'=>[],'canceled'=>[],'no_show'=>[]]],
        'auto-repair' => ['module'=>'auto-repair-operations','table'=>'auto_repair_work_orders','fields'=>['vehicle_plate'=>'string','customer_name'=>'string','contact_phone'=>'string','problem_summary'=>'string','estimated_cost'=>'int','approved_cost'=>'int'],'required'=>['vehicle_plate','customer_name','problem_summary'],'statuses'=>['received','inspecting','awaiting_approval','approved','in_progress','ready','delivered','canceled'],'transitions'=>['received'=>['inspecting','canceled'],'inspecting'=>['awaiting_approval','approved','canceled'],'awaiting_approval'=>['approved','canceled'],'approved'=>['in_progress','canceled'],'in_progress'=>['ready','canceled'],'ready'=>['delivered'],'delivered'=>[],'canceled'=>[]]],
        'car-wash' => ['module'=>'car-wash-operations','table'=>'car_wash_queue','fields'=>['vehicle_plate'=>'string','customer_name'=>'string','service_name'=>'string','package_name'=>'string','queued_at'=>'datetime','price'=>'int'],'required'=>['vehicle_plate','service_name'],'statuses'=>['queued','washing','quality_check','ready','completed','canceled'],'transitions'=>['queued'=>['washing','canceled'],'washing'=>['quality_check','canceled'],'quality_check'=>['washing','ready'],'ready'=>['completed'],'completed'=>[],'canceled'=>[]]],
        'pet-shop' => ['module'=>'pet-shop-operations','table'=>'petshop_catalog_items','fields'=>['sku'=>'string','item_name'=>'string','category'=>'string','species'=>'string','stock_qty'=>'decimal','unit_price'=>'int'],'required'=>['sku','item_name','category'],'statuses'=>['active','inactive','discontinued'],'transitions'=>['active'=>['inactive','discontinued'],'inactive'=>['active','discontinued'],'discontinued'=>[]]],
        'clinic' => ['module'=>'clinic-operations','table'=>'clinic_appointments','fields'=>['provider_name'=>'string','starts_at'=>'datetime','duration_minutes'=>'int','visit_type'=>'string'],'required'=>['provider_name','starts_at'],'statuses'=>['scheduled','confirmed','checked_in','completed','canceled','no_show'],'transitions'=>['scheduled'=>['confirmed','canceled'],'confirmed'=>['checked_in','canceled','no_show'],'checked_in'=>['completed'],'completed'=>[],'canceled'=>[],'no_show'=>[]]],
        'veterinary' => ['module'=>'veterinary-operations','table'=>'veterinary_appointments','fields'=>['provider_name'=>'string','starts_at'=>'datetime','duration_minutes'=>'int','appointment_kind'=>'string'],'required'=>['provider_name','starts_at'],'statuses'=>['scheduled','confirmed','checked_in','completed','canceled','no_show'],'transitions'=>['scheduled'=>['confirmed','canceled'],'confirmed'=>['checked_in','canceled','no_show'],'checked_in'=>['completed'],'completed'=>[],'canceled'=>[],'no_show'=>[]]],
        'bakery' => ['module'=>'bakery-operations','table'=>'bakery_custom_orders','fields'=>['customer_name'=>'string','contact_phone'=>'string','product_name'=>'string','quantity'=>'decimal','delivery_at'=>'datetime','price'=>'int','design_notes'=>'string'],'required'=>['customer_name','product_name','delivery_at'],'statuses'=>['pending','confirmed','in_production','ready','delivered','canceled'],'transitions'=>['pending'=>['confirmed','canceled'],'confirmed'=>['in_production','canceled'],'in_production'=>['ready','canceled'],'ready'=>['delivered'],'delivered'=>[],'canceled'=>[]]],
        'florist' => ['module'=>'florist-operations','table'=>'florist_orders','fields'=>['customer_name'=>'string','contact_phone'=>'string','occasion'=>'string','delivery_at'=>'datetime','message'=>'string','price'=>'int'],'required'=>['customer_name','occasion','delivery_at'],'statuses'=>['pending','confirmed','preparing','ready','out_for_delivery','delivered','canceled'],'transitions'=>['pending'=>['confirmed','canceled'],'confirmed'=>['preparing','canceled'],'preparing'=>['ready','canceled'],'ready'=>['out_for_delivery','delivered'],'out_for_delivery'=>['delivered'],'delivered'=>[],'canceled'=>[]]],
        'laundry' => ['module'=>'laundry-operations','table'=>'laundry_orders','fields'=>['customer_name'=>'string','contact_phone'=>'string','item_count'=>'int','service_type'=>'string','due_at'=>'datetime','total_price'=>'int'],'required'=>['customer_name','item_count','service_type','due_at'],'statuses'=>['received','sorting','washing','drying','ironing','ready','delivered','canceled'],'transitions'=>['received'=>['sorting','canceled'],'sorting'=>['washing','canceled'],'washing'=>['drying','canceled'],'drying'=>['ironing','ready'],'ironing'=>['ready'],'ready'=>['delivered'],'delivered'=>[],'canceled'=>[]]],
        'cleaning' => ['module'=>'cleaning-operations','table'=>'cleaning_requests','fields'=>['customer_name'=>'string','contact_phone'=>'string','service_address'=>'string','service_type'=>'string','scheduled_at'=>'datetime','assigned_staff'=>'string'],'required'=>['customer_name','service_address','service_type','scheduled_at'],'statuses'=>['requested','scheduled','assigned','in_progress','completed','canceled'],'transitions'=>['requested'=>['scheduled','canceled'],'scheduled'=>['assigned','canceled'],'assigned'=>['in_progress','canceled'],'in_progress'=>['completed','canceled'],'completed'=>[],'canceled'=>[]]],
        'photography' => ['module'=>'photography-operations','table'=>'photography_projects','fields'=>['customer_name'=>'string','contact_phone'=>'string','package_name'=>'string','session_at'=>'datetime','delivery_due_at'=>'datetime','price'=>'int'],'required'=>['customer_name','package_name','session_at'],'statuses'=>['inquiry','booked','shooting','editing','review','delivered','archived'],'transitions'=>['inquiry'=>['booked','archived'],'booked'=>['shooting','archived'],'shooting'=>['editing'],'editing'=>['review'],'review'=>['editing','delivered'],'delivered'=>['archived'],'archived'=>[]]],
        'event-venue' => ['module'=>'event-venue-operations','table'=>'event_bookings','fields'=>['customer_name'=>'string','contact_phone'=>'string','event_type'=>'string','space_name'=>'string','event_at'=>'datetime','guest_count'=>'int','quoted_price'=>'int'],'required'=>['customer_name','event_type','space_name','event_at','guest_count'],'statuses'=>['inquiry','quoted','reserved','confirmed','completed','canceled'],'transitions'=>['inquiry'=>['quoted','canceled'],'quoted'=>['reserved','canceled'],'reserved'=>['confirmed','canceled'],'confirmed'=>['completed','canceled'],'completed'=>[],'canceled'=>[]]],
        'service-company' => ['module'=>'service-company-operations','table'=>'service_work_orders','fields'=>['customer_name'=>'string','contact_phone'=>'string','service_type'=>'string','service_location'=>'string','scheduled_at'=>'datetime','assigned_technician'=>'string','sla_due_at'=>'datetime'],'required'=>['customer_name','service_type','service_location'],'statuses'=>['requested','scheduled','assigned','in_progress','blocked','completed','canceled'],'transitions'=>['requested'=>['scheduled','canceled'],'scheduled'=>['assigned','canceled'],'assigned'=>['in_progress','canceled'],'in_progress'=>['blocked','completed'],'blocked'=>['in_progress','canceled'],'completed'=>[],'canceled'=>[]]],
    ];

    public function industries(): array
    {
        return array_keys(self::DEFINITIONS);
    }

    public function list(TenantContext $context, int $limit = 50, ?string $status = null): array
    {
        $definition = $this->definition($context);
        $this->authorize($context, $definition, 'view');
        if ($status !== null && !in_array($status, $definition['statuses'], true)) {
            throw new \InvalidArgumentException('Invalid workflow status.');
        }
        $limit = max(1, min(100, $limit));
        $sql = 'SELECT * FROM '.$definition['table'].' WHERE tenant_id=? AND product_id=? AND branch_id=?';
        $params = [$context->tenantId, $context->productId, $context->branchId];
        if ($status !== null) {
            $sql .= ' AND status=?';
            $params[] = $status;
        }
        return Database::all($sql.' ORDER BY created_at DESC,id DESC LIMIT '.$limit, $params);
    }

    public function create(TenantContext $context, array $input): int
    {
        $definition = $this->definition($context);
        $this->authorize($context, $definition, 'manage');
        $code = trim((string)($input['code'] ?? ''));
        if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{1,59}$/', $code)) {
            throw new \InvalidArgumentException('A unique 2-60 character code is required.');
        }
        $values = ['tenant_id'=>$context->tenantId,'product_id'=>$context->productId,'branch_id'=>$context->branchId,'code'=>$code,'created_by'=>$context->userId];
        foreach ($definition['fields'] as $field=>$type) {
            if (!array_key_exists($field, $input) || $input[$field] === '' || $input[$field] === null) {
                if (in_array($field, $definition['required'], true)) {
                    throw new \InvalidArgumentException('Required field is missing: '.$field);
                }
                continue;
            }
            $value = $input[$field];
            if (!is_scalar($value)) {
                throw new \InvalidArgumentException('Invalid field value: '.$field);
            }
            $value = trim((string)$value);
            if ($type === 'string') {
                if (mb_strlen($value) > 500) throw new \InvalidArgumentException('Field is too long: '.$field);
            } elseif ($type === 'int') {
                if (!preg_match('/^\d{1,12}$/', $value)) throw new \InvalidArgumentException('Invalid integer field: '.$field);
                $value = (int)$value;
            } elseif ($type === 'decimal') {
                if (!preg_match('/^\d{1,12}(?:\.\d{1,3})?$/', $value)) throw new \InvalidArgumentException('Invalid decimal field: '.$field);
                $value = number_format((float)$value, 3, '.', '');
            } elseif ($type === 'date' || $type === 'datetime') {
                $format = $type === 'date' ? '!Y-m-d' : '!Y-m-d H:i:s';
                $date = \DateTimeImmutable::createFromFormat($format, $value);
                $errors = \DateTimeImmutable::getLastErrors();
                if (!$date || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0)) || $date->format($type === 'date' ? 'Y-m-d' : 'Y-m-d H:i:s') !== $value) {
                    throw new \InvalidArgumentException('Invalid date/time field: '.$field);
                }
            }
            $values[$field] = $value;
        }
        $columns = array_keys($values);
        $placeholders = implode(',', array_fill(0, count($columns), '?'));
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $id = Database::insert('INSERT INTO '.$definition['table'].' ('.implode(',', $columns).') VALUES('.$placeholders.')', array_values($values));
            Database::run(
                'INSERT INTO audit_events(tenant_id,actor_user_id,event_key,subject_type,subject_id,payload_json) VALUES(?,?,?,?,?,?)',
                [$context->tenantId,$context->userId,'industry.workflow.created',$definition['table'],$id,json_encode(['product_id'=>$context->productId,'branch_id'=>$context->branchId,'code'=>$code],JSON_THROW_ON_ERROR)]
            );
            $pdo->commit();
            return $id;
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $error;
        }
    }

    public function transition(TenantContext $context, int $recordId, string $nextStatus): void
    {
        $definition = $this->definition($context);
        $this->authorize($context, $definition, 'manage');
        if ($recordId < 1 || !in_array($nextStatus, $definition['statuses'], true)) {
            throw new \InvalidArgumentException('Invalid workflow record or status.');
        }
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $record = Database::one(
                'SELECT id,status FROM '.$definition['table'].' WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? FOR UPDATE',
                [$recordId,$context->tenantId,$context->productId,$context->branchId]
            );
            if (!$record) throw new \DomainException('Workflow record not found in selected scope.');
            $current = (string)$record['status'];
            if ($current === $nextStatus) { $pdo->commit(); return; }
            if (!in_array($nextStatus, $definition['transitions'][$current] ?? [], true)) {
                throw new \DomainException('Workflow state transition is not allowed.');
            }
            Database::run(
                'UPDATE '.$definition['table'].' SET status=? WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?',
                [$nextStatus,$recordId,$context->tenantId,$context->productId,$context->branchId]
            );
            Database::run(
                'INSERT INTO audit_events(tenant_id,actor_user_id,event_key,subject_type,subject_id,payload_json) VALUES(?,?,?,?,?,?)',
                [$context->tenantId,$context->userId,'industry.workflow.transition',$definition['table'],$recordId,json_encode(['product_id'=>$context->productId,'branch_id'=>$context->branchId,'from'=>$current,'to'=>$nextStatus],JSON_THROW_ON_ERROR)]
            );
            $pdo->commit();
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $error;
        }
    }

    private function definition(TenantContext $context): array
    {
        if ($context->productId < 1) throw new \DomainException('Product context is required.');
        $industry = (string)Database::scalar(
            'SELECT i.slug FROM saas_products p JOIN industries i ON i.id=p.industry_id WHERE p.id=?',
            [$context->productId]
        );
        if (!isset(self::DEFINITIONS[$industry])) {
            throw new \DomainException('No additional vertical workflow is registered for this product.');
        }
        return self::DEFINITIONS[$industry];
    }

    private function authorize(TenantContext $context, array $definition, string $action): void
    {
        $industry = (string)Database::scalar(
            'SELECT i.slug FROM saas_products p JOIN industries i ON i.id=p.industry_id WHERE p.id=?',
            [$context->productId]
        );
        (new ModuleAccessService())->requirePermission($context, $definition['module'], 'industry.'.$industry.'.'.$action);
    }
}
