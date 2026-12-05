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
    private const MAX_LENGTHS = [
        'member_name'=>160,'phone'=>20,'plan_name'=>120,'product_name'=>160,'sku'=>80,'size_label'=>40,'color_label'=>60,
        'title'=>180,'property_type'=>40,'city'=>100,'district'=>100,'trip_name'=>160,'lead_name'=>160,'contact_phone'=>20,
        'room_code'=>40,'guest_name'=>160,'vehicle_plate'=>30,'customer_name'=>160,'problem_summary'=>500,'service_name'=>120,
        'package_name'=>120,'item_name'=>160,'category'=>100,'species'=>80,'provider_name'=>160,'visit_type'=>80,'appointment_kind'=>80,
        'occasion'=>100,'message'=>500,'service_type'=>100,'service_address'=>500,'assigned_staff'=>160,
        'event_type'=>100,'space_name'=>120,'service_location'=>500,'assigned_technician'=>160,
    ];

    private const DEFINITIONS = [
        'gym' => ['module'=>'gym-operations','table'=>'gym_memberships','fields'=>['member_name'=>'string','phone'=>'string','plan_name'=>'string','starts_at'=>'date','ends_at'=>'date','session_limit'=>'int','sessions_used'=>'int','plan_record_id'=>'int'],'required'=>['member_name','plan_name','starts_at','ends_at'],'statuses'=>['active','expired','suspended','canceled'],'transitions'=>['active'=>['suspended','expired','canceled'],'suspended'=>['active','canceled'],'expired'=>[],'canceled'=>[]]],
        'apparel' => ['module'=>'apparel-operations','table'=>'apparel_variants','fields'=>['product_name'=>'string','sku'=>'string','size_label'=>'string','color_label'=>'string','stock_qty'=>'decimal','unit_price'=>'int'],'required'=>['product_name','sku'],'statuses'=>['active','inactive','discontinued'],'transitions'=>['active'=>['inactive','discontinued'],'inactive'=>['active','discontinued'],'discontinued'=>[]]],
        'real-estate' => ['module'=>'real-estate-operations','table'=>'real_estate_listings','fields'=>['title'=>'string','property_type'=>'string','city'=>'string','district'=>'string','area_sqm'=>'decimal','bedrooms'=>'int','asking_price'=>'int'],'required'=>['title','property_type','city'],'statuses'=>['draft','active','reserved','sold','rented','archived'],'transitions'=>['draft'=>['active','archived'],'active'=>['reserved','sold','rented','archived'],'reserved'=>['active','sold','rented'],'sold'=>[],'rented'=>[],'archived'=>[]]],
        'travel-agency' => ['module'=>'travel-agency-operations','table'=>'travel_bookings','fields'=>['trip_name'=>'string','lead_name'=>'string','contact_phone'=>'string','departure_at'=>'datetime','capacity'=>'int','passenger_count'=>'int','total_price'=>'int'],'required'=>['trip_name','lead_name','departure_at','capacity'],'statuses'=>['pending','confirmed','paid','canceled','completed'],'transitions'=>['pending'=>['confirmed','canceled'],'confirmed'=>['paid','canceled'],'paid'=>['completed'],'completed'=>[],'canceled'=>[]]],
        'hotel' => ['module'=>'hotel-operations','table'=>'hotel_reservations','fields'=>['room_code'=>'string','guest_name'=>'string','starts_at'=>'datetime','ends_at'=>'datetime','guest_count'=>'int','total_price'=>'int'],'required'=>['room_code','guest_name','starts_at','ends_at'],'statuses'=>['pending','confirmed','checked_in','checked_out','canceled','no_show'],'transitions'=>['pending'=>['confirmed','canceled'],'confirmed'=>['checked_in','canceled','no_show'],'checked_in'=>['checked_out'],'checked_out'=>[],'canceled'=>[],'no_show'=>[]]],
        'auto-repair' => ['module'=>'auto-repair-operations','table'=>'auto_repair_work_orders','fields'=>['vehicle_plate'=>'string','customer_name'=>'string','contact_phone'=>'string','problem_summary'=>'string','estimated_cost'=>'int','approved_cost'=>'int'],'required'=>['vehicle_plate','customer_name','problem_summary'],'statuses'=>['received','inspecting','awaiting_approval','approved','in_progress','ready','delivered','canceled'],'transitions'=>['received'=>['inspecting','canceled'],'inspecting'=>['awaiting_approval','approved','canceled'],'awaiting_approval'=>['approved','canceled'],'approved'=>['in_progress','canceled'],'in_progress'=>['ready','canceled'],'ready'=>['delivered'],'delivered'=>[],'canceled'=>[]]],
        'car-wash' => ['module'=>'car-wash-operations','table'=>'car_wash_queue','fields'=>['vehicle_plate'=>'string','customer_name'=>'string','service_name'=>'string','package_name'=>'string','queued_at'=>'datetime','price'=>'int'],'required'=>['vehicle_plate','service_name'],'statuses'=>['queued','washing','quality_check','ready','completed','canceled'],'transitions'=>['queued'=>['washing','canceled'],'washing'=>['quality_check','canceled'],'quality_check'=>['washing','ready'],'ready'=>['completed'],'completed'=>[],'canceled'=>[]]],
        'pet-shop' => ['module'=>'pet-shop-operations','table'=>'petshop_catalog_items','fields'=>['sku'=>'string','item_name'=>'string','category'=>'string','species'=>'string','stock_qty'=>'decimal','unit_price'=>'int'],'required'=>['sku','item_name','category'],'statuses'=>['active','inactive','discontinued'],'transitions'=>['active'=>['inactive','discontinued'],'inactive'=>['active','discontinued'],'discontinued'=>[]]],
        'clinic' => ['module'=>'clinic-operations','table'=>'clinic_appointments','fields'=>['service_id'=>'int','provider_name'=>'string','starts_at'=>'datetime','duration_minutes'=>'int','visit_type'=>'string'],'required'=>['service_id','provider_name','starts_at'],'statuses'=>['scheduled','confirmed','checked_in','completed','canceled','no_show'],'transitions'=>['scheduled'=>['confirmed','canceled'],'confirmed'=>['checked_in','canceled','no_show'],'checked_in'=>['completed'],'completed'=>[],'canceled'=>[],'no_show'=>[]]],
        'veterinary' => ['module'=>'veterinary-operations','table'=>'veterinary_appointments','fields'=>['service_id'=>'int','provider_name'=>'string','starts_at'=>'datetime','duration_minutes'=>'int','appointment_kind'=>'string'],'required'=>['service_id','provider_name','starts_at'],'statuses'=>['scheduled','confirmed','checked_in','completed','canceled','no_show'],'transitions'=>['scheduled'=>['confirmed','canceled'],'confirmed'=>['checked_in','canceled','no_show'],'checked_in'=>['completed'],'completed'=>[],'canceled'=>[],'no_show'=>[]]],
        'bakery' => ['module'=>'bakery-operations','table'=>'bakery_custom_orders','fields'=>['customer_name'=>'string','contact_phone'=>'string','product_name'=>'string','quantity'=>'decimal','delivery_at'=>'datetime','price'=>'int','design_notes'=>'string'],'required'=>['customer_name','product_name','delivery_at'],'statuses'=>['pending','confirmed','in_production','ready','delivered','canceled'],'transitions'=>['pending'=>['confirmed','canceled'],'confirmed'=>['in_production','canceled'],'in_production'=>['ready','canceled'],'ready'=>['delivered'],'delivered'=>[],'canceled'=>[]]],
        'florist' => ['module'=>'florist-operations','table'=>'florist_orders','fields'=>['customer_name'=>'string','contact_phone'=>'string','occasion'=>'string','delivery_at'=>'datetime','message'=>'string','price'=>'int'],'required'=>['customer_name','occasion','delivery_at'],'statuses'=>['pending','confirmed','preparing','ready','out_for_delivery','delivered','canceled'],'transitions'=>['pending'=>['confirmed','canceled'],'confirmed'=>['preparing','canceled'],'preparing'=>['ready','canceled'],'ready'=>['out_for_delivery','delivered'],'out_for_delivery'=>['delivered'],'delivered'=>[],'canceled'=>[]]],
        'laundry' => ['module'=>'laundry-operations','table'=>'laundry_orders','fields'=>['customer_name'=>'string','contact_phone'=>'string','item_count'=>'int','service_type'=>'string','due_at'=>'datetime','total_price'=>'int'],'required'=>['customer_name','item_count','service_type','due_at'],'statuses'=>['received','sorting','washing','drying','ironing','ready','delivered','canceled'],'transitions'=>['received'=>['sorting','canceled'],'sorting'=>['washing','canceled'],'washing'=>['drying','canceled'],'drying'=>['ironing','ready'],'ironing'=>['ready'],'ready'=>['delivered'],'delivered'=>[],'canceled'=>[]]],
        'cleaning' => ['module'=>'cleaning-operations','table'=>'cleaning_requests','fields'=>['customer_name'=>'string','contact_phone'=>'string','service_address'=>'string','service_type'=>'string','scheduled_at'=>'datetime','assigned_staff'=>'string'],'required'=>['customer_name','service_address','service_type','scheduled_at'],'statuses'=>['requested','scheduled','assigned','in_progress','completed','canceled'],'transitions'=>['requested'=>['scheduled','canceled'],'scheduled'=>['assigned','canceled'],'assigned'=>['in_progress','canceled'],'in_progress'=>['completed','canceled'],'completed'=>[],'canceled'=>[]]],
        'photography' => ['module'=>'photography-operations','table'=>'photography_projects','fields'=>['package_id'=>'int','customer_name'=>'string','contact_phone'=>'string','package_name'=>'string','session_at'=>'datetime','session_duration_minutes'=>'int','delivery_due_at'=>'datetime','price'=>'int'],'required'=>['package_id','customer_name','package_name','session_at'],'statuses'=>['inquiry','booked','shooting','editing','review','delivered','archived'],'transitions'=>['inquiry'=>['booked','archived'],'booked'=>['shooting','archived'],'shooting'=>['editing'],'editing'=>['review'],'review'=>['editing','delivered'],'delivered'=>['archived'],'archived'=>[]]],
        'event-venue' => ['module'=>'event-venue-operations','table'=>'event_bookings','fields'=>['package_id'=>'int','customer_name'=>'string','contact_phone'=>'string','event_type'=>'string','space_name'=>'string','event_at'=>'datetime','ends_at'=>'datetime','guest_count'=>'int','quoted_price'=>'int'],'required'=>['package_id','customer_name','event_type','space_name','event_at','ends_at','guest_count'],'statuses'=>['inquiry','quoted','reserved','confirmed','completed','canceled'],'transitions'=>['inquiry'=>['quoted','canceled'],'quoted'=>['reserved','canceled'],'reserved'=>['confirmed','canceled'],'confirmed'=>['completed','canceled'],'completed'=>[],'canceled'=>[]]],
        'service-company' => ['module'=>'service-company-operations','table'=>'service_work_orders','fields'=>['customer_name'=>'string','contact_phone'=>'string','service_type'=>'string','service_location'=>'string','scheduled_at'=>'datetime','assigned_technician'=>'string','sla_due_at'=>'datetime'],'required'=>['customer_name','service_type','service_location'],'statuses'=>['requested','scheduled','assigned','in_progress','blocked','completed','canceled'],'transitions'=>['requested'=>['scheduled','canceled'],'scheduled'=>['assigned','canceled'],'assigned'=>['in_progress','canceled'],'in_progress'=>['blocked','completed'],'blocked'=>['in_progress','canceled'],'completed'=>[],'canceled'=>[]]],
    ];

    public function industries(): array
    {
        return array_keys(self::DEFINITIONS);
    }

    /**
     * Safe, read-only workflow metadata for the Dashboard Engine.
     * The UI consumes the same server-owned transitions enforced by transition().
     *
     * @return array{industry:string,subject_type:string,statuses:list<string>,transitions:array<string,list<string>>,status_labels:array<string,string>,fields:array<string,array{type:string,label:string,required:bool}>,can_manage:bool,create_allowed:bool}|null
     */
    public function dashboardDefinition(TenantContext $context): ?array
    {
        if ($context->productId < 1) {
            throw new \DomainException('Product context is required.');
        }

        $industry = (string) Database::scalar(
            'SELECT i.slug FROM saas_products p JOIN industries i ON i.id=p.industry_id WHERE p.id=?',
            [$context->productId]
        );
        if (!isset(self::DEFINITIONS[$industry])) {
            return null;
        }

        $definition = ['industry' => $industry] + self::DEFINITIONS[$industry];
        $this->authorize($context, $definition, 'view');
        $canManage = true;
        try {
            $this->authorize($context, $definition, 'manage');
        } catch (\DomainException) {
            $canManage = false;
        }

        $labels = [
            'draft'=>'پیش‌نویس','active'=>'فعال','inactive'=>'غیرفعال','discontinued'=>'متوقف‌شده',
            'pending'=>'در انتظار','confirmed'=>'تأییدشده','paid'=>'پرداخت‌شده','canceled'=>'لغوشده',
            'completed'=>'تکمیل‌شده','expired'=>'منقضی‌شده','suspended'=>'معلق','reserved'=>'رزروشده',
            'sold'=>'فروخته‌شده','rented'=>'اجاره‌داده‌شده','archived'=>'بایگانی‌شده',
            'checked_in'=>'پذیرش‌شده','checked_out'=>'تسویه و خروج','no_show'=>'عدم مراجعه',
            'received'=>'دریافت‌شده','inspecting'=>'در حال بررسی','awaiting_approval'=>'در انتظار تأیید',
            'approved'=>'تأییدشده','in_progress'=>'در حال انجام','ready'=>'آماده','delivered'=>'تحویل‌شده',
            'queued'=>'در صف','washing'=>'در حال شست‌وشو','quality_check'=>'کنترل کیفیت',
            'scheduled'=>'زمان‌بندی‌شده','assigned'=>'تخصیص‌یافته','requested'=>'درخواست‌شده',
            'blocked'=>'متوقف','inquiry'=>'استعلام','quoted'=>'قیمت‌گذاری‌شده','preparing'=>'در حال آماده‌سازی',
            'out_for_delivery'=>'در مسیر تحویل','sorting'=>'تفکیک','drying'=>'در حال خشک‌کردن',
            'ironing'=>'اتو','shooting'=>'در حال عکاسی','editing'=>'در حال ویرایش','review'=>'در انتظار بازبینی',
        ];
        $statusLabels = [];
        foreach ($definition['statuses'] as $status) {
            $statusLabels[$status] = $labels[$status] ?? $status;
        }
        $fieldLabels = [
            'member_name'=>'نام عضو','phone'=>'شماره تماس','plan_name'=>'نام طرح','starts_at'=>'تاریخ شروع','ends_at'=>'تاریخ پایان',
            'session_limit'=>'سقف جلسات','sessions_used'=>'جلسات مصرف‌شده','plan_record_id'=>'شناسه طرح عضویت',
            'product_name'=>'نام محصول','sku'=>'شناسه کالا','size_label'=>'اندازه','color_label'=>'رنگ','stock_qty'=>'موجودی','unit_price'=>'قیمت واحد',
            'title'=>'عنوان','property_type'=>'نوع ملک','city'=>'شهر','district'=>'منطقه','area_sqm'=>'متراژ','bedrooms'=>'تعداد اتاق','asking_price'=>'قیمت پیشنهادی',
            'trip_name'=>'نام سفر','lead_name'=>'نام مسافر','contact_phone'=>'شماره تماس','departure_at'=>'زمان حرکت','capacity'=>'ظرفیت','passenger_count'=>'تعداد مسافر','total_price'=>'مبلغ کل',
            'room_code'=>'شماره اتاق','guest_name'=>'نام مهمان','guest_count'=>'تعداد مهمان',
            'vehicle_plate'=>'پلاک خودرو','customer_name'=>'نام مشتری','problem_summary'=>'شرح مشکل','estimated_cost'=>'هزینه برآوردی','approved_cost'=>'هزینه تأییدشده',
            'service_name'=>'نام خدمت','package_name'=>'نام بسته','queued_at'=>'زمان ورود','price'=>'قیمت',
            'item_name'=>'نام کالا','category'=>'دسته‌بندی','species'=>'گونه','service_id'=>'شناسه خدمت','provider_name'=>'نام ارائه‌دهنده',
            'duration_minutes'=>'مدت‌زمان (دقیقه)','visit_type'=>'نوع مراجعه','appointment_kind'=>'نوع نوبت',
            'quantity'=>'تعداد','delivery_at'=>'زمان تحویل','design_notes'=>'توضیحات سفارش','occasion'=>'مناسبت','message'=>'پیام',
            'item_count'=>'تعداد اقلام','service_type'=>'نوع خدمت','due_at'=>'موعد تحویل','service_address'=>'نشانی خدمت','scheduled_at'=>'زمان‌بندی',
            'assigned_staff'=>'کارمند مسئول','package_id'=>'شناسه بسته','session_at'=>'زمان جلسه','session_duration_minutes'=>'مدت جلسه (دقیقه)',
            'delivery_due_at'=>'موعد تحویل فایل','event_type'=>'نوع رویداد','space_name'=>'فضا','event_at'=>'زمان رویداد',
            'ends_at'=>'زمان پایان','quoted_price'=>'قیمت پیشنهادی','service_location'=>'محل خدمت','assigned_technician'=>'تکنسین مسئول','sla_due_at'=>'مهلت SLA',
        ];
        $fields = [];
        foreach ($definition['fields'] as $field => $type) {
            $fields[$field] = [
                'type' => $type,
                'label' => $fieldLabels[$field] ?? $field,
                'required' => in_array($field, $definition['required'], true),
            ];
        }

        $editableIndustries = ['apparel', 'pet-shop', 'bakery', 'florist', 'laundry'];
        $editableFields = array_keys($definition['fields']);
        if (in_array($industry, ['apparel', 'pet-shop'], true)) {
            $editableFields = array_values(array_diff($editableFields, ['stock_qty']));
        }
        return [
            'industry' => $industry,
            'subject_type' => $definition['table'],
            'statuses' => array_values($definition['statuses']),
            'transitions' => (!$canManage || $industry === 'travel-agency') ? [] : $definition['transitions'],
            'status_labels' => $statusLabels,
            'fields' => $fields,
            'editable_fields' => in_array($industry, $editableIndustries, true) ? $editableFields : [],
            'can_manage' => $canManage,
            'create_allowed' => $canManage && $industry !== 'travel-agency',
            'update_allowed' => $canManage && in_array($industry, $editableIndustries, true),
            'create_form_id' => 'industry-record-create',
            'update_form_id' => 'industry-record-update',
            'requires_code' => true,
        ];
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
                $maxLength = self::MAX_LENGTHS[$field] ?? 500;
                if (mb_strlen($value) > $maxLength) throw new \InvalidArgumentException('Field is too long: '.$field);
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
        $this->applyCatalogDefaults($context,$definition,$values);
        $this->validateDomainRules($definition, $values);
        if($definition['industry']==='gym'&&(int)($values['plan_record_id']??0)>0){
            $plan=Database::one("SELECT title,payload_json,status FROM industry_domain_records WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? AND industry_slug='gym' AND record_kind='gym-membership-plan'",[(int)$values['plan_record_id'],$context->tenantId,$context->productId,$context->branchId]);
            if(!$plan||(string)$plan['status']!=='active')throw new \DomainException('An active gym membership plan in the current scope is required.');
            $planPayload=json_decode((string)$plan['payload_json'],true,512,JSON_THROW_ON_ERROR);
            $expectedEnd=(new \DateTimeImmutable((string)$values['starts_at']))->modify('+'.(int)$planPayload['duration_days'].' days')->format('Y-m-d');
            if((string)$values['plan_name']!==(string)$plan['title']||(string)$values['ends_at']!==$expectedEnd||(int)($values['session_limit']??0)!==(int)($planPayload['session_limit']??0))throw new \InvalidArgumentException('Membership name, dates and session allowance must match the selected plan.');
        }
        $columns = array_keys($values);
        $placeholders = implode(',', array_fill(0, count($columns), '?'));
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            (new QuotaService())->assertCanCreate($context,'industry_records');
            if ($definition['industry'] === 'travel-agency') {
                throw new \DomainException('Create a Trip and Departure first, then book against its capacity Resource.');
            }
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

    public function detail(TenantContext $context,int $recordId): array
    {
        $definition=$this->definition($context);
        $this->authorize($context,$definition,'view');
        if($recordId<1)throw new \InvalidArgumentException('Invalid workflow record identifier.');
        $record=Database::one('SELECT * FROM '.$definition['table'].' WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?',[$recordId,$context->tenantId,$context->productId,$context->branchId]);
        if(!$record)throw new \DomainException('Workflow record not found in selected scope.');
        return $record;
    }

    /**
     * Partial update for editable commerce records. Workflow status and stock
     * projections remain command/ledger-owned and cannot be mass-assigned.
     */
    public function update(TenantContext $context,int $recordId,array $input): array
    {
        $definition=$this->definition($context);
        $this->authorize($context,$definition,'manage');
        if($recordId<1||$input===[])throw new \InvalidArgumentException('A valid record and at least one editable field are required.');
        $editableStatuses=[
            'apparel'=>['active','inactive'],
            'pet-shop'=>['active','inactive'],
            'bakery'=>['pending','confirmed'],
            'florist'=>['pending','confirmed'],
            'laundry'=>['received','sorting'],
        ];
        if(!isset($editableStatuses[$definition['industry']]))throw new \DomainException('This vertical does not expose generic updates; use its domain-specific commands.');
        $allowedFields=$definition['fields'];
        if(in_array($definition['industry'],['apparel','pet-shop'],true))unset($allowedFields['stock_qty']);
        foreach($input as $field=>$value) {
            if(!is_string($field)||!array_key_exists($field,$allowedFields))throw new \InvalidArgumentException('Field is not editable: '.(string)$field);
            if(!is_scalar($value)||trim((string)$value)==='')throw new \InvalidArgumentException('Editable fields must contain non-empty scalar values: '.$field);
        }
        $pdo=Database::pdo();$pdo->beginTransaction();
        try {
            $record=Database::one('SELECT * FROM '.$definition['table'].' WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? FOR UPDATE',[$recordId,$context->tenantId,$context->productId,$context->branchId]);
            if(!$record)throw new \DomainException('Workflow record not found in selected scope.');
            if(!in_array((string)$record['status'],$editableStatuses[$definition['industry']],true))throw new \DomainException('This record can no longer be edited in its current workflow state.');
            if(in_array($definition['industry'],['apparel','pet-shop'],true)&&array_key_exists('sku',$input)&&strtoupper(trim((string)$input['sku']))!==strtoupper((string)$record['sku'])) {
                if(Database::scalar('SELECT id FROM industry_inventory_links WHERE tenant_id=? AND product_id=? AND branch_id=? AND industry_slug=? AND record_id=?',[$context->tenantId,$context->productId,$context->branchId,$definition['industry'],$recordId])) {
                    throw new \DomainException('SKU cannot change after the vertical record is linked to the inventory ledger.');
                }
            }
            $values=[];
            foreach($input as $field=>$raw) {
                $value=trim((string)$raw);$type=$allowedFields[$field];
                if($type==='string') {
                    $maxLength=self::MAX_LENGTHS[$field]??500;
                    if(mb_strlen($value)>$maxLength)throw new \InvalidArgumentException('Field is too long: '.$field);
                } elseif($type==='int') {
                    if(!preg_match('/^\d{1,12}$/',$value))throw new \InvalidArgumentException('Invalid integer field: '.$field);
                    $value=(int)$value;
                } elseif($type==='decimal') {
                    if(!preg_match('/^\d{1,12}(?:\.\d{1,3})?$/',$value))throw new \InvalidArgumentException('Invalid decimal field: '.$field);
                    $value=number_format((float)$value,3,'.','');
                } elseif($type==='date'||$type==='datetime') {
                    $format=$type==='date'?'!Y-m-d':'!Y-m-d H:i:s';
                    $date=\DateTimeImmutable::createFromFormat($format,$value);$errors=\DateTimeImmutable::getLastErrors();
                    if(!$date||($errors!==false&&($errors['warning_count']>0||$errors['error_count']>0))||$date->format($type==='date'?'Y-m-d':'Y-m-d H:i:s')!==$value)throw new \InvalidArgumentException('Invalid date/time field: '.$field);
                }
                $values[$field]=$value;
            }
            $candidate=array_merge($record,$values);
            $this->applyCatalogDefaults($context,$definition,$candidate);
            $this->validateDomainRules($definition,$candidate);
            $sets=[];$params=[];
            foreach($values as $field=>$value){$sets[]=$field.'=?';$params[]=$value;}
            $params[]=$recordId;$params[]=$context->tenantId;$params[]=$context->productId;$params[]=$context->branchId;
            Database::run('UPDATE '.$definition['table'].' SET '.implode(',',$sets).' WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?',$params);
            Database::run('INSERT INTO audit_events(tenant_id,actor_user_id,event_key,subject_type,subject_id,payload_json) VALUES(?,?,?,?,?,?)',[$context->tenantId,$context->userId,'industry.workflow.updated',$definition['table'],$recordId,json_encode(['industry'=>$definition['industry'],'product_id'=>$context->productId,'branch_id'=>$context->branchId,'fields'=>array_keys($values)],JSON_THROW_ON_ERROR)]);
            $pdo->commit();
            return array_merge($record,$values);
        } catch(\Throwable $error) {
            if($pdo->inTransaction())$pdo->rollBack();
            throw $error;
        }
    }

    public function transition(TenantContext $context, int $recordId, string $nextStatus): void
    {
        $definition = $this->definition($context);
        $this->authorize($context, $definition, 'manage');
        if($definition['industry']==='travel-agency')throw new \DomainException('Travel bookings are transitioned through their persisted Departure lifecycle.');
        if ($recordId < 1 || !in_array($nextStatus, $definition['statuses'], true)) {
            throw new \InvalidArgumentException('Invalid workflow record or status.');
        }
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            if ($definition['industry'] === 'event-venue') {
                $this->lockReservationTenant($context);
            }
            $record = Database::one(
                'SELECT * FROM '.$definition['table'].' WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? FOR UPDATE',
                [$recordId,$context->tenantId,$context->productId,$context->branchId]
            );
            if (!$record) throw new \DomainException('Workflow record not found in selected scope.');
            $current = (string)$record['status'];
            if ($current === $nextStatus) { $pdo->commit(); return; }
            if (!in_array($nextStatus, $definition['transitions'][$current] ?? [], true)) {
                throw new \DomainException('Workflow state transition is not allowed.');
            }
            if (in_array($definition['industry'], ['hotel','clinic','veterinary','photography','event-venue'], true)) {
                $requiresBooking = match ($definition['industry']) {
                    'hotel' => $nextStatus === 'confirmed',
                    'clinic','veterinary' => $nextStatus === 'confirmed',
                    'photography' => $nextStatus === 'booked',
                    'event-venue' => in_array($nextStatus, ['reserved','confirmed'], true),
                    default => false,
                };
                if ($requiresBooking) {
                    $linked = Database::one('SELECT booking_id FROM industry_record_links WHERE tenant_id=? AND product_id=? AND branch_id=? AND industry_slug=? AND record_id=? FOR UPDATE', [$context->tenantId,$context->productId,$context->branchId,$definition['industry'],$recordId]);
                    if ((int)($linked['booking_id'] ?? 0) < 1) throw new \DomainException('Create and link a shared Resource booking before confirming this record.');
                }
            }
            if($definition['industry']==='hotel'&&$nextStatus==='checked_in'){
                (new BookingVerticalService())->assertRoomReadyForCheckIn($context,$recordId);
            }
            $bookingTarget=null;
            if($nextStatus==='canceled')$bookingTarget='canceled';
            elseif($nextStatus==='no_show')$bookingTarget='no_show';
            elseif($definition['industry']==='photography'&&$nextStatus==='archived'&&$current!=='delivered')$bookingTarget='canceled';
            elseif(in_array($definition['industry'],['travel-agency','hotel','auto-repair','car-wash','clinic','veterinary','bakery','florist','laundry','cleaning','photography','event-venue','service-company'],true)){
                $terminal=[
                    'travel-agency'=>['completed'],
                    'hotel'=>['checked_out'],
                    'auto-repair'=>['delivered'],
                    'car-wash'=>['completed'],
                    'clinic'=>['completed'],
                    'veterinary'=>['completed'],
                    'bakery'=>['delivered'],
                    'florist'=>['delivered'],
                    'laundry'=>['delivered'],
                    'cleaning'=>['completed'],
                    'photography'=>['delivered'],
                    'event-venue'=>['completed'],
                    'service-company'=>['completed'],
                ];
                if(in_array($nextStatus,$terminal[$definition['industry']]??[],true))$bookingTarget='completed';
            }
            if($bookingTarget!==null){
                $link=Database::one('SELECT booking_id,staff_assignment_id FROM industry_record_links WHERE tenant_id=? AND product_id=? AND branch_id=? AND industry_slug=? AND record_id=? FOR UPDATE',[$context->tenantId,$context->productId,$context->branchId,$definition['industry'],$recordId]);
                $bookingId=(int)($link['booking_id']??0);
                if($bookingId>0){
                    $booking=Database::one('SELECT id,status FROM bookings WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? FOR UPDATE',[$bookingId,$context->tenantId,$context->productId,$context->branchId]);
                    if(!$booking)throw new \DomainException('Linked shared booking is missing from the current scope.');
                    if((string)$booking['status']!==$bookingTarget){
                        $assignmentId=(int)($link['staff_assignment_id']??0);
                        if($assignmentId>0&&in_array($bookingTarget,['completed','canceled'],true)){
                            (new StaffWorkforceService())->transitionAssignment($context,$assignmentId,$bookingTarget,'Vertical workflow '.$nextStatus);
                        }else{
                            (new ResourceBookingService())->transitionBooking($context,$bookingId,$bookingTarget,'Vertical workflow '.$nextStatus);
                        }
                    }
                }
            }
            if($definition['industry']==='bakery'&&$nextStatus==='in_production'){
                $link=Database::one('SELECT production_recipe_id FROM industry_record_links WHERE tenant_id=? AND product_id=? AND branch_id=? AND industry_slug=? AND record_id=? FOR UPDATE',[$context->tenantId,$context->productId,$context->branchId,'bakery',$recordId]);
                $recipeId=(int)($link['production_recipe_id']??0);
                if($recipeId<1)throw new \DomainException('Link an active inventory production recipe before starting bakery production.');
                if((float)($record['quantity']??0)<=0)throw new \DomainException('Bakery order quantity must be explicitly set and positive before production.');
                $batch=(new InventoryProductionService())->produce($context,$recipeId,$record['quantity'],'BAKERY-'.$recordId,'bakery-order:'.$context->productId.':'.$recordId);
                Database::run('UPDATE industry_record_links SET production_batch_id=?,updated_at=NOW() WHERE tenant_id=? AND product_id=? AND branch_id=? AND industry_slug=? AND record_id=?',[(int)$batch['batch_id'],$context->tenantId,$context->productId,$context->branchId,'bakery',$recordId]);
            }
            if($definition['industry']==='laundry'){
                (new LaundryItemService())->assertParentTransition($context,$recordId,$nextStatus);
            }
            if(($definition['industry']==='florist'&&$nextStatus==='preparing')||($definition['industry']==='laundry'&&$nextStatus==='washing')){
                (new IndustryMaterialConsumptionService())->consumeForRecord($context,$definition['industry'],$recordId);
            }
            $materialStart=(($definition['industry']==='auto-repair'&&$nextStatus==='in_progress')||($definition['industry']==='car-wash'&&$nextStatus==='washing')||($definition['industry']==='cleaning'&&$nextStatus==='in_progress')||($definition['industry']==='service-company'&&$nextStatus==='in_progress'));
            if($materialStart){
                (new IndustryMaterialConsumptionService())->consumeForRecordIfConfigured($context,$definition['industry'],$recordId);
            }
            Database::run(
                'UPDATE '.$definition['table'].' SET status=? WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?',
                [$nextStatus,$recordId,$context->tenantId,$context->productId,$context->branchId]
            );
            if($definition['industry']==='hotel'&&$nextStatus==='checked_out'){
                (new BookingVerticalService())->markRoomDirtyAfterCheckout($context,$recordId);
            }
            Database::run(
                'INSERT INTO audit_events(tenant_id,actor_user_id,event_key,subject_type,subject_id,payload_json) VALUES(?,?,?,?,?,?)',
                [$context->tenantId,$context->userId,'industry.workflow.transition',$definition['table'],$recordId,json_encode(['product_id'=>$context->productId,'branch_id'=>$context->branchId,'from'=>$current,'to'=>$nextStatus],JSON_THROW_ON_ERROR)]
            );
            (new WorkflowReportingService())->recordTransition($context,$definition['table'],$recordId,'status.changed',$current,$nextStatus,'',['industry'=>$definition['industry']]);
            $pdo->commit();
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $error;
        }
    }


    /** Link a bakery order to an explicitly configured production recipe. */
    public function linkProductionRecipe(TenantContext $context,int $recordId,int $recipeId): array
    {
        $definition=$this->definition($context);
        if($definition['industry']!=='bakery')throw new \DomainException('Production recipe links are currently supported for bakery orders only; other verticals require their own material/quantity contract.');
        $this->authorize($context,$definition,'manage');
        (new ModuleAccessService())->requirePermission($context,'inventory-ledger','inventory.manage');
        $pdo=Database::pdo();$pdo->beginTransaction();
        try{
            $record=Database::one('SELECT id,quantity,status FROM bakery_custom_orders WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? FOR UPDATE',[$recordId,$context->tenantId,$context->productId,$context->branchId]);
            if(!$record)throw new \DomainException('Bakery order not found in current scope.');
            if((float)($record['quantity']??0)<=0)throw new \DomainException('Bakery order requires an explicit positive quantity before production can be linked.');
            if(!in_array((string)$record['status'],['pending','confirmed'],true))throw new \DomainException('Production recipe must be linked before bakery production starts.');
            if(!Database::scalar('SELECT id FROM inventory_production_recipes WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? AND is_active=1',[$recipeId,$context->tenantId,$context->productId,$context->branchId]))throw new \DomainException('Production recipe is not active in the current product and branch.');
            $existing=Database::one('SELECT production_recipe_id,production_batch_id FROM industry_record_links WHERE tenant_id=? AND product_id=? AND branch_id=? AND industry_slug=? AND record_id=? FOR UPDATE',[$context->tenantId,$context->productId,$context->branchId,'bakery',$recordId]);
            if($existing&&(int)($existing['production_recipe_id']??0)>0&&(int)$existing['production_recipe_id']!==$recipeId)throw new \DomainException('Bakery order is already linked to another production recipe.');
            if($existing&&(int)($existing['production_batch_id']??0)>0)throw new \DomainException('Production has already been executed for this bakery order.');
            Database::run('INSERT INTO industry_record_links(tenant_id,product_id,branch_id,industry_slug,record_id,production_recipe_id,created_by) VALUES(?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE production_recipe_id=VALUES(production_recipe_id),updated_at=NOW()',[$context->tenantId,$context->productId,$context->branchId,'bakery',$recordId,$recipeId,$context->userId]);
            Database::run('INSERT INTO audit_events(tenant_id,actor_user_id,event_key,subject_type,subject_id,payload_json) VALUES(?,?,?,?,?,?)',[$context->tenantId,$context->userId,'industry.production.recipe.linked','bakery_custom_orders',$recordId,json_encode(['recipe_id'=>$recipeId],JSON_THROW_ON_ERROR)]);
            $pdo->commit();
            return ['production_recipe_id'=>$recipeId];
        }catch(\Throwable $error){if($pdo->inTransaction())$pdo->rollBack();throw $error;}
    }

    public function productionLink(TenantContext $context,int $recordId): ?array
    {
        $definition=$this->definition($context);
        if($definition['industry']!=='bakery')throw new \DomainException('Production recipe links are currently supported for bakery orders only.');
        $this->authorize($context,$definition,'view');
        (new ModuleAccessService())->requirePermission($context,'inventory-ledger','inventory.view');
        $this->assertScopedRecord($context,$definition,$recordId);
        return Database::one('SELECT l.production_recipe_id,r.recipe_code,r.recipe_name,l.production_batch_id,b.batch_code,b.batch_quantity FROM industry_record_links l LEFT JOIN inventory_production_recipes r ON r.id=l.production_recipe_id AND r.tenant_id=l.tenant_id AND r.product_id=l.product_id AND r.branch_id=l.branch_id LEFT JOIN inventory_production_batches b ON b.id=l.production_batch_id AND b.tenant_id=l.tenant_id AND b.product_id=l.product_id AND b.branch_id=l.branch_id WHERE l.tenant_id=? AND l.product_id=? AND l.branch_id=? AND l.industry_slug=? AND l.record_id=?',[$context->tenantId,$context->productId,$context->branchId,'bakery',$recordId]);
    }

    /**
     * Explicit legacy stock import. Each record requires a caller-supplied base unit and confirmation.
     * Existing inventory SKUs are never overwritten or silently linked.
     */
    public function backfillLegacyInventory(TenantContext $context,array $unitsByRecord,int $limit=100,int $afterId=0,bool $confirm=false): array
    {
        $definition=$this->definition($context);
        if(!in_array($definition['industry'],['apparel','pet-shop'],true))throw new \DomainException('Legacy stock backfill is supported only for apparel and pet-shop stock records.');
        $this->authorize($context,$definition,'manage');
        (new ModuleAccessService())->requirePermission($context,'inventory-ledger','inventory.manage');
        if(!$confirm)throw new \InvalidArgumentException('Explicit confirmation is required before importing legacy stock balances.');
        if($limit<1||$limit>100||$afterId<0)throw new \InvalidArgumentException('Invalid legacy stock backfill page.');
        foreach($unitsByRecord as $recordId=>$unit){
            if((int)$recordId<1||!is_string($unit)||trim($unit)==='')throw new \InvalidArgumentException('Each legacy record requires an explicit inventory base unit.');
        }
        $nameColumn=$definition['industry']==='apparel'?'product_name':'item_name';
        $rows=Database::all('SELECT id,sku,'.$nameColumn.' AS item_name,stock_qty FROM '.$definition['table'].' WHERE tenant_id=? AND product_id=? AND branch_id=? AND id>? ORDER BY id LIMIT '.$limit,[$context->tenantId,$context->productId,$context->branchId,$afterId]);
        $result=['processed'=>count($rows),'linked'=>0,'already_linked'=>0,'skipped'=>[],'next_cursor'=>count($rows)===$limit?(int)$rows[count($rows)-1]['id']:null];
        foreach($rows as $candidate){
            $recordId=(int)$candidate['id'];
            $pdo=Database::pdo();$pdo->beginTransaction();
            try{
                $record=Database::one('SELECT id,sku,'.$nameColumn.' AS item_name,stock_qty FROM '.$definition['table'].' WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? FOR UPDATE',[$recordId,$context->tenantId,$context->productId,$context->branchId]);
                if(!$record)throw new \DomainException('Legacy stock record disappeared from the selected scope.');
                $existingLink=Database::one('SELECT inventory_item_id FROM industry_inventory_links WHERE tenant_id=? AND product_id=? AND branch_id=? AND industry_slug=? AND record_id=? FOR UPDATE',[$context->tenantId,$context->productId,$context->branchId,$definition['industry'],$recordId]);
                if($existingLink){$pdo->commit();$result['already_linked']++;continue;}
                $unit=trim((string)($unitsByRecord[$recordId]??''));
                if($unit==='')throw new \DomainException('An explicit inventory base unit is required for this legacy record.');
                $sku=strtoupper(trim((string)$record['sku']));$name=trim((string)$record['item_name']);$quantity=(float)($record['stock_qty']??0);
                if(!preg_match('/^[A-Z0-9][A-Z0-9._-]{1,79}$/',$sku)||$name===''||$quantity<0||$quantity>999999999.999)throw new \DomainException('Legacy SKU, item name or stock balance is invalid.');
                $existingItem=Database::one('SELECT id FROM inventory_items WHERE tenant_id=? AND product_id=? AND branch_id=? AND sku=? LIMIT 1 FOR UPDATE',[$context->tenantId,$context->productId,$context->branchId,$sku]);
                if($existingItem)throw new \DomainException('An inventory item with this SKU already exists; reconcile it manually instead of importing a duplicate.');
                $inventory=new InventoryService();
                $itemId=$inventory->createItem($context,['sku'=>$sku,'name'=>$name,'unit'=>$unit,'unit_cost'=>'0.00']);
                if($quantity>0){
                    $inventory->moveStock($context,$itemId,'adjustment',number_format($quantity,3,'.',''),0,'Legacy stock backfill; historical unit valuation unavailable.','legacy_stock_backfill',$recordId,'legacy-backfill:'.$context->productId.':'.$definition['industry'].':'.$recordId);
                }
                $this->linkInventoryItem($context,$recordId,$itemId);
                $pdo->commit();$result['linked']++;
            }catch(\InvalidArgumentException|\DomainException $error){
                if($pdo->inTransaction())$pdo->rollBack();
                $result['skipped'][]=['record_id'=>$recordId,'reason'=>$error->getMessage()];
            }catch(\PDOException $error){
                if($pdo->inTransaction())$pdo->rollBack();
                $result['skipped'][]=['record_id'=>$recordId,'reason'=>'database_conflict'];
            }catch(\Throwable $error){
                if($pdo->inTransaction())$pdo->rollBack();
                throw $error;
            }
        }
        return $result;
    }

    public function linkInventoryItem(TenantContext $context,int $recordId,int $inventoryItemId): array
    {
        $definition=$this->definition($context);
        if(!in_array($definition['industry'],['apparel','pet-shop'],true))throw new \DomainException('Inventory links are currently supported only for apparel variants and pet-shop catalog items.');
        $this->authorize($context,$definition,'manage');
        (new ModuleAccessService())->requirePermission($context,'inventory-ledger','inventory.manage');
        $this->assertScopedRecord($context,$definition,$recordId);
        $nameColumn=$definition['industry']==='apparel'?'product_name':'item_name';
        $pdo=Database::pdo();$ownsTransaction=!$pdo->inTransaction();if($ownsTransaction)$pdo->beginTransaction();
        try{
            $record=Database::one('SELECT id,sku,'.$nameColumn.' AS item_name FROM '.$definition['table'].' WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? FOR UPDATE',[$recordId,$context->tenantId,$context->productId,$context->branchId]);
            $item=Database::one('SELECT id,sku,quantity_on_hand FROM inventory_items WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? AND is_active=1 FOR UPDATE',[$inventoryItemId,$context->tenantId,$context->productId,$context->branchId]);
            if(!$record||!$item)throw new \DomainException('Vertical record or inventory item not found in the current scope.');
            if(strtoupper((string)$record['sku'])!==strtoupper((string)$item['sku']))throw new \DomainException('Vertical SKU and inventory SKU must match before linking.');
            $existing=Database::one('SELECT id,inventory_item_id FROM industry_inventory_links WHERE tenant_id=? AND product_id=? AND branch_id=? AND industry_slug=? AND record_id=? FOR UPDATE',[$context->tenantId,$context->productId,$context->branchId,$definition['industry'],$recordId]);
            if($existing){
                if((int)$existing['inventory_item_id']!==$inventoryItemId)throw new \DomainException('This vertical record is already linked to another inventory item.');
                if($ownsTransaction)$pdo->commit();return $this->inventoryLink($context,$recordId)??[];
            }
            if(Database::scalar('SELECT id FROM industry_inventory_links WHERE inventory_item_id=?',[$inventoryItemId]))throw new \DomainException('Inventory item is already linked to another vertical record.');
            Database::insert('INSERT INTO industry_inventory_links(tenant_id,product_id,branch_id,industry_slug,record_id,inventory_item_id,created_by) VALUES(?,?,?,?,?,?,?)',[$context->tenantId,$context->productId,$context->branchId,$definition['industry'],$recordId,$inventoryItemId,$context->userId]);
            Database::run('UPDATE '.$definition['table'].' SET stock_qty=? WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?',[$item['quantity_on_hand'],$recordId,$context->tenantId,$context->productId,$context->branchId]);
            Database::run('INSERT INTO audit_events(tenant_id,actor_user_id,event_key,subject_type,subject_id,payload_json) VALUES(?,?,?,?,?,?)',[$context->tenantId,$context->userId,'industry.inventory.linked',$definition['table'],$recordId,json_encode(['inventory_item_id'=>$inventoryItemId,'branch_id'=>$context->branchId],JSON_THROW_ON_ERROR)]);
            if($ownsTransaction)$pdo->commit();
            return $this->inventoryLink($context,$recordId)??[];
        }catch(\Throwable $e){if($ownsTransaction&&$pdo->inTransaction())$pdo->rollBack();throw $e;}
    }

    public function inventoryLink(TenantContext $context,int $recordId): ?array
    {
        $definition=$this->definition($context);
        if(!in_array($definition['industry'],['apparel','pet-shop'],true))throw new \DomainException('Inventory links are currently supported only for apparel variants and pet-shop catalog items.');
        $this->authorize($context,$definition,'view');
        (new ModuleAccessService())->requirePermission($context,'inventory-ledger','inventory.view');
        $this->assertScopedRecord($context,$definition,$recordId);
        return Database::one('SELECT l.id AS link_id,l.inventory_item_id,i.sku,i.name,i.unit,i.quantity_on_hand,i.reserved_quantity,i.reorder_level,i.warehouse_id FROM industry_inventory_links l JOIN inventory_items i ON i.id=l.inventory_item_id AND i.tenant_id=l.tenant_id AND i.product_id=l.product_id AND i.branch_id=l.branch_id WHERE l.tenant_id=? AND l.product_id=? AND l.branch_id=? AND l.industry_slug=? AND l.record_id=?',[$context->tenantId,$context->productId,$context->branchId,$definition['industry'],$recordId]);
    }

    public function operationalLinks(TenantContext $context,int $recordId): array
    {
        $definition=$this->definition($context);
        $this->authorize($context,$definition,'view');
        $this->assertScopedRecord($context,$definition,$recordId);
        $row=Database::one(
            'SELECT l.customer_profile_id,c.display_name AS customer_name,l.staff_profile_id,s.display_name AS staff_name,
                    l.staff_assignment_id,l.booking_id,b.status AS booking_status,b.starts_at,b.ends_at
             FROM industry_record_links l
             LEFT JOIN customer_profiles c ON c.id=l.customer_profile_id AND c.tenant_id=l.tenant_id AND c.product_id=l.product_id
             LEFT JOIN staff_profiles s ON s.id=l.staff_profile_id AND s.tenant_id=l.tenant_id AND s.product_id=l.product_id
             LEFT JOIN bookings b ON b.id=l.booking_id AND b.tenant_id=l.tenant_id AND b.product_id=l.product_id
             WHERE l.tenant_id=? AND l.product_id=? AND l.branch_id=? AND l.industry_slug=? AND l.record_id=?',
            [$context->tenantId,$context->productId,$context->branchId,$definition['industry'],$recordId]
        );
        return $row??[
            'customer_profile_id'=>null,'customer_name'=>null,'staff_profile_id'=>null,'staff_name'=>null,
            'staff_assignment_id'=>null,'booking_id'=>null,'booking_status'=>null,'starts_at'=>null,'ends_at'=>null,
        ];
    }

    /**
     * Explicitly attach an existing CRM customer and/or assign an existing staff profile.
     * Staff assignments require an explicit business-local time range; no dates are guessed
     * from free-text vertical fields.
     */
    public function linkOperationalReferences(TenantContext $context,int $recordId,array $input): array
    {
        $definition=$this->definition($context);
        $this->authorize($context,$definition,'manage');
        $customerId=(int)($input['customer_id']??0);
        $staffId=(int)($input['staff_id']??0);
        if($customerId<1&&$staffId<1)throw new \InvalidArgumentException('At least one CRM customer or staff reference is required.');

        $pdo=Database::pdo();$pdo->beginTransaction();
        try {
            $this->assertScopedRecord($context,$definition,$recordId);
            $existing=Database::one(
                'SELECT customer_profile_id,staff_profile_id,staff_assignment_id,booking_id
                 FROM industry_record_links
                 WHERE tenant_id=? AND product_id=? AND branch_id=? AND industry_slug=? AND record_id=? FOR UPDATE',
                [$context->tenantId,$context->productId,$context->branchId,$definition['industry'],$recordId]
            );
            if($customerId>0&&!Database::scalar("SELECT id FROM customer_profiles WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? AND status='active' FOR UPDATE",[$customerId,$context->tenantId,$context->productId,$context->branchId])) {
                throw new \DomainException('CRM customer is not active in the current tenant, product and branch.');
            }

            $staffProfileId=$existing?(int)($existing['staff_profile_id']??0):0;
            $assignmentId=$existing?(int)($existing['staff_assignment_id']??0):0;
            $bookingId=$existing?(int)($existing['booking_id']??0):0;
            if($staffId>0) {
                if($staffProfileId>0&&$staffProfileId!==$staffId)throw new \DomainException('This record already has another staff assignment; cancel it before reassignment.');
                $startsAt=trim((string)($input['starts_at']??''));$endsAt=trim((string)($input['ends_at']??''));
                if($startsAt===''||$endsAt==='')throw new \InvalidArgumentException('Staff assignment requires explicit starts_at and ends_at.');
                $assignmentId=(new StaffWorkforceService())->assign(
                    $context,$staffId,'industry-'.$definition['industry'],$recordId,
                    'IND-'.$definition['industry'].'-'.$recordId.'-'.$staffId,
                    'industry-record:'.$context->productId.':'.$definition['industry'].':'.$recordId.':'.$staffId,
                    'Industry work item '.$definition['industry'].' #'.$recordId,
                    $startsAt,$endsAt
                );
                $assignment=Database::one('SELECT staff_id,booking_id FROM staff_assignments WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?',[$assignmentId,$context->tenantId,$context->productId,$context->branchId]);
                if(!$assignment||(int)$assignment['staff_id']!==$staffId)throw new \DomainException('Staff assignment could not be verified in the current scope.');
                $staffProfileId=$staffId;$bookingId=(int)$assignment['booking_id'];
            }

            Database::run(
                'INSERT INTO industry_record_links(tenant_id,product_id,branch_id,industry_slug,record_id,customer_profile_id,staff_profile_id,staff_assignment_id,booking_id,created_by)
                 VALUES(?,?,?,?,?,?,?,?,?,?)
                 ON DUPLICATE KEY UPDATE customer_profile_id=COALESCE(VALUES(customer_profile_id),customer_profile_id),
                    staff_profile_id=COALESCE(VALUES(staff_profile_id),staff_profile_id),
                    staff_assignment_id=COALESCE(VALUES(staff_assignment_id),staff_assignment_id),
                    booking_id=COALESCE(VALUES(booking_id),booking_id),updated_at=NOW()',
                [$context->tenantId,$context->productId,$context->branchId,$definition['industry'],$recordId,$customerId>0?$customerId:($existing['customer_profile_id']??null),$staffProfileId>0?$staffProfileId:null,$assignmentId>0?$assignmentId:null,$bookingId>0?$bookingId:null,$context->userId]
            );
            Database::run('INSERT INTO audit_events(tenant_id,actor_user_id,event_key,subject_type,subject_id,payload_json) VALUES(?,?,?,?,?,?)',[$context->tenantId,$context->userId,'industry.record.references.linked',$definition['industry'],$recordId,json_encode(['customer_profile_id'=>$customerId?:null,'staff_profile_id'=>$staffProfileId?:null,'booking_id'=>$bookingId?:null],JSON_THROW_ON_ERROR)]);
            $pdo->commit();
            return $this->operationalLinks($context,$recordId);
        } catch(\Throwable $error) {
            if($pdo->inTransaction())$pdo->rollBack();
            throw $error;
        }
    }

    public function linkBooking(TenantContext $context,int $recordId,array $input): array
    {
        $definition=$this->definition($context);
        $this->authorize($context,$definition,'manage');
        $resources=$input['resources']??[];
        if(!is_array($resources)||$resources===[])throw new \InvalidArgumentException('At least one shared Resource allocation is required.');
        $requestedCustomerId=(int)($input['customer_id']??0);

        $pdo=Database::pdo();$pdo->beginTransaction();
        try {
            $this->assertScopedRecord($context,$definition,$recordId);
            $existing=Database::one('SELECT booking_id,customer_profile_id,staff_assignment_id FROM industry_record_links WHERE tenant_id=? AND product_id=? AND branch_id=? AND industry_slug=? AND record_id=? FOR UPDATE',[$context->tenantId,$context->productId,$context->branchId,$definition['industry'],$recordId]);
            if((int)($existing['staff_assignment_id']??0)>0)throw new \DomainException('This record already uses a staff-assignment booking; attach additional resources to that assignment instead of creating a second booking.');
            $customerId=$requestedCustomerId>0?$requestedCustomerId:(int)($existing['customer_profile_id']??0);
            if($customerId>0&&!Database::scalar("SELECT id FROM customer_profiles WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? AND status='active' FOR UPDATE",[$customerId,$context->tenantId,$context->productId,$context->branchId])) {
                throw new \DomainException('CRM customer is not active in the current tenant, product and branch.');
            }
            $bookingInput=[
                'code'=>(string)($input['code']??''),
                'title'=>(string)($input['title']??''),
                'starts_at'=>(string)($input['starts_at']??''),
                'ends_at'=>(string)($input['ends_at']??''),
                'idempotency_key'=>(string)($input['idempotency_key']??''),
                'resources'=>$resources,
                'note'=>(string)($input['note']??''),
            ];
            if($customerId>0)$bookingInput['customer_id']=$customerId;
            $bookingId=(new ResourceBookingService())->createBooking($context,$bookingInput);
            if((int)($existing['booking_id']??0)>0&&(int)$existing['booking_id']!==$bookingId)throw new \DomainException('Industry record already references another shared booking.');
            Database::run(
                'INSERT INTO industry_record_links(tenant_id,product_id,branch_id,industry_slug,record_id,customer_profile_id,booking_id,created_by)
                 VALUES(?,?,?,?,?,?,?,?)
                 ON DUPLICATE KEY UPDATE customer_profile_id=COALESCE(VALUES(customer_profile_id),customer_profile_id),booking_id=COALESCE(VALUES(booking_id),booking_id),updated_at=NOW()',
                [$context->tenantId,$context->productId,$context->branchId,$definition['industry'],$recordId,$customerId>0?$customerId:null,$bookingId,$context->userId]
            );
            Database::run('INSERT INTO audit_events(tenant_id,actor_user_id,event_key,subject_type,subject_id,payload_json) VALUES(?,?,?,?,?,?)',[$context->tenantId,$context->userId,'industry.record.booking.linked',$definition['industry'],$recordId,json_encode(['booking_id'=>$bookingId,'customer_profile_id'=>$customerId?:null],JSON_THROW_ON_ERROR)]);
            $pdo->commit();
            return $this->operationalLinks($context,$recordId);
        } catch(\Throwable $error) {
            if($pdo->inTransaction())$pdo->rollBack();
            throw $error;
        }
    }

    /** Renew a gym membership against an active, explicitly selected plan and start date. */
    public function renewMembership(TenantContext $context,int $membershipId,int $planRecordId,string $startsAt): array
    {
        $definition=$this->definition($context);
        if($definition['industry']!=='gym')throw new \DomainException('Membership renewal is available only for gym products.');
        $this->authorize($context,$definition,'manage');
        $date=\DateTimeImmutable::createFromFormat('!Y-m-d',$startsAt);$errors=\DateTimeImmutable::getLastErrors();
        if(!$date||($errors!==false&&($errors['warning_count']>0||$errors['error_count']>0))||$date->format('Y-m-d')!==$startsAt)throw new \InvalidArgumentException('A valid explicit renewal start date is required.');
        $pdo=Database::pdo();$pdo->beginTransaction();
        try{
            $membership=Database::one('SELECT id,status FROM gym_memberships WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? FOR UPDATE',[$membershipId,$context->tenantId,$context->productId,$context->branchId]);
            if(!$membership)throw new \DomainException('Gym membership not found in current scope.');
            if(!in_array((string)$membership['status'],['active','expired'],true))throw new \DomainException('Only active or expired memberships can be renewed.');
            $plan=Database::one("SELECT title,payload_json,status FROM industry_domain_records WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? AND industry_slug='gym' AND record_kind='gym-membership-plan' FOR UPDATE",[$planRecordId,$context->tenantId,$context->productId,$context->branchId]);
            if(!$plan||(string)$plan['status']!=='active')throw new \DomainException('An active gym membership plan in the current scope is required.');
            $planPayload=json_decode((string)$plan['payload_json'],true,512,JSON_THROW_ON_ERROR);
            $endsAt=$date->modify('+'.(int)$planPayload['duration_days'].' days')->format('Y-m-d');
            $sessionLimit=isset($planPayload['session_limit'])?(int)$planPayload['session_limit']:null;
            Database::run('UPDATE gym_memberships SET plan_name=?,plan_record_id=?,starts_at=?,ends_at=?,session_limit=?,sessions_used=0,status=\'active\' WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?',[(string)$plan['title'],$planRecordId,$startsAt,$endsAt,$sessionLimit,$membershipId,$context->tenantId,$context->productId,$context->branchId]);
            Database::run('INSERT INTO audit_events(tenant_id,actor_user_id,event_key,subject_type,subject_id,payload_json) VALUES(?,?,?,?,?,?)',[$context->tenantId,$context->userId,'gym.membership.renewed','gym_memberships',$membershipId,json_encode(['product_id'=>$context->productId,'branch_id'=>$context->branchId,'plan_record_id'=>$planRecordId,'starts_at'=>$startsAt,'ends_at'=>$endsAt],JSON_THROW_ON_ERROR)]);
            $pdo->commit();
            return Database::one('SELECT * FROM gym_memberships WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?',[$membershipId,$context->tenantId,$context->productId,$context->branchId])??[];
        }catch(\Throwable $error){if($pdo->inTransaction())$pdo->rollBack();throw $error;}
    }

    /** Record a member entry using an append-only audit event and atomic session usage. */
    public function checkInMember(TenantContext $context,int $membershipId): array
    {
        $definition=$this->definition($context);
        if($definition['industry']!=='gym')throw new \DomainException('Member check-in is available only for gym products.');
        $this->authorize($context,$definition,'manage');
        $pdo=Database::pdo();$pdo->beginTransaction();
        try{
            $member=Database::one('SELECT id,member_name,status,starts_at,ends_at,session_limit,sessions_used FROM gym_memberships WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? FOR UPDATE',[$membershipId,$context->tenantId,$context->productId,$context->branchId]);
            if(!$member)throw new \DomainException('Gym membership not found in the current scope.');
            if((string)$member['status']!=='active'||(string)$member['starts_at']>date('Y-m-d')||(string)$member['ends_at']<date('Y-m-d'))throw new \DomainException('Membership is not active for today.');
            $last=Database::one("SELECT event_key FROM audit_events WHERE tenant_id=? AND subject_type='gym_memberships' AND subject_id=? AND event_key IN ('gym.member.checked_in','gym.member.checked_out') ORDER BY id DESC LIMIT 1",[$context->tenantId,$membershipId]);
            if(($last['event_key']??'')==='gym.member.checked_in')throw new \DomainException('Member already has an open gym visit.');
            if($member['session_limit']!==null){
                if((int)$member['sessions_used']>=(int)$member['session_limit'])throw new \DomainException('Membership session allowance has been exhausted.');
                Database::run('UPDATE gym_memberships SET sessions_used=sessions_used+1 WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? AND sessions_used<session_limit',[$membershipId,$context->tenantId,$context->productId,$context->branchId]);
            }
            Database::run('INSERT INTO audit_events(tenant_id,actor_user_id,event_key,subject_type,subject_id,payload_json) VALUES(?,?,?,?,?,?)',[$context->tenantId,$context->userId,'gym.member.checked_in','gym_memberships',$membershipId,json_encode(['product_id'=>$context->productId,'branch_id'=>$context->branchId],JSON_THROW_ON_ERROR)]);
            $pdo->commit();
            return ['membership_id'=>$membershipId,'status'=>'checked_in','sessions_used'=>(int)$member['sessions_used']+($member['session_limit']!==null?1:0)];
        }catch(\Throwable $error){if($pdo->inTransaction())$pdo->rollBack();throw $error;}
    }

    /** Close the latest open gym visit; duplicate check-outs are rejected. */
    public function checkOutMember(TenantContext $context,int $membershipId): array
    {
        $definition=$this->definition($context);
        if($definition['industry']!=='gym')throw new \DomainException('Member check-out is available only for gym products.');
        $this->authorize($context,$definition,'manage');
        $pdo=Database::pdo();$pdo->beginTransaction();
        try{
            $member=Database::one('SELECT id FROM gym_memberships WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? FOR UPDATE',[$membershipId,$context->tenantId,$context->productId,$context->branchId]);
            if(!$member)throw new \DomainException('Gym membership not found in the current scope.');
            $last=Database::one("SELECT event_key FROM audit_events WHERE tenant_id=? AND subject_type='gym_memberships' AND subject_id=? AND event_key IN ('gym.member.checked_in','gym.member.checked_out') ORDER BY id DESC LIMIT 1",[$context->tenantId,$membershipId]);
            if(($last['event_key']??'')!=='gym.member.checked_in')throw new \DomainException('Member has no open gym visit to check out.');
            Database::run('INSERT INTO audit_events(tenant_id,actor_user_id,event_key,subject_type,subject_id,payload_json) VALUES(?,?,?,?,?,?)',[$context->tenantId,$context->userId,'gym.member.checked_out','gym_memberships',$membershipId,json_encode(['product_id'=>$context->productId,'branch_id'=>$context->branchId],JSON_THROW_ON_ERROR)]);
            $pdo->commit();
            return ['membership_id'=>$membershipId,'status'=>'checked_out'];
        }catch(\Throwable $error){if($pdo->inTransaction())$pdo->rollBack();throw $error;}
    }

    private function assertScopedRecord(TenantContext $context,array $definition,int $recordId): void
    {
        if($recordId<1||!Database::scalar('SELECT id FROM '.$definition['table'].' WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?',[$recordId,$context->tenantId,$context->productId,$context->branchId])) {
            throw new \DomainException('Industry workflow record not found in the current tenant, product and branch.');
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
        return ['industry'=>$industry] + self::DEFINITIONS[$industry];
    }


    /**
     * Serialize reservation writes within one tenant. Coarse locking is intentional
     * until a dedicated resource/availability engine replaces it.
     */
    private function lockReservationTenant(TenantContext $context): void
    {
        if (!Database::one('SELECT id FROM tenants WHERE id=? FOR UPDATE', [$context->tenantId])) {
            throw new \DomainException('Reservation tenant no longer exists.');
        }
    }

    private function validateReservationCapacity(TenantContext $context, array $definition, array $values, ?int $excludeId = null): void
    {
        $industry = $definition['industry'];
        $scope = [$context->tenantId, $context->productId, $context->branchId];

        if ($industry === 'travel-agency') {
            $sql = "SELECT COUNT(*) AS bookings, COALESCE(SUM(passenger_count),0) AS passengers,
                           MIN(capacity) AS min_capacity, MAX(capacity) AS max_capacity
                    FROM travel_bookings
                    WHERE tenant_id=? AND product_id=? AND branch_id=? AND trip_name=? AND departure_at=?
                      AND status<>'canceled'";
            $params = [...$scope, (string)$values['trip_name'], (string)$values['departure_at']];
            if ($excludeId !== null) {
                $sql .= ' AND id<>?';
                $params[] = $excludeId;
            }
            $existing = Database::one($sql, $params) ?? [];
            $capacity = (int)$values['capacity'];
            if ((int)($existing['bookings'] ?? 0) > 0
                && ((int)$existing['min_capacity'] !== $capacity || (int)$existing['max_capacity'] !== $capacity)) {
                throw new \DomainException('All bookings for the same trip and departure must use one shared capacity.');
            }
            $requested = (int)($values['passenger_count'] ?? 1);
            if ((int)($existing['passengers'] ?? 0) + $requested > $capacity) {
                throw new \DomainException('Trip passenger capacity has been reached.');
            }
            return;
        }

        if ($industry === 'hotel') {
            $sql = "SELECT id FROM hotel_reservations
                    WHERE tenant_id=? AND product_id=? AND branch_id=? AND room_code=?
                      AND status NOT IN ('canceled','no_show','checked_out')
                      AND starts_at<? AND ends_at>?";
            $params = [...$scope, (string)$values['room_code'], (string)$values['ends_at'], (string)$values['starts_at']];
            if ($excludeId !== null) {
                $sql .= ' AND id<>?';
                $params[] = $excludeId;
            }
            if (Database::one($sql.' LIMIT 1', $params)) {
                throw new \DomainException('The selected room already has an overlapping reservation.');
            }
            return;
        }

        if ($industry === 'clinic' || $industry === 'veterinary') {
            $duration = (int)($values['duration_minutes'] ?? 20);
            $start = new \DateTimeImmutable((string)$values['starts_at']);
            $end = $start->modify('+'.$duration.' minutes')->format('Y-m-d H:i:s');
            $table = $definition['table']; // Static allow-list from DEFINITIONS.
            $sql = "SELECT id FROM ".$table."
                    WHERE tenant_id=? AND product_id=? AND branch_id=? AND provider_name=?
                      AND status NOT IN ('canceled','no_show')
                      AND starts_at<? AND DATE_ADD(starts_at, INTERVAL duration_minutes MINUTE)>?";
            $params = [...$scope, (string)$values['provider_name'], $end, $start->format('Y-m-d H:i:s')];
            if ($excludeId !== null) {
                $sql .= ' AND id<>?';
                $params[] = $excludeId;
            }
            if (Database::one($sql.' LIMIT 1', $params)) {
                throw new \DomainException('The selected provider already has an overlapping appointment.');
            }
            return;
        }

        if ($industry === 'event-venue') {
            $sql = "SELECT id FROM event_bookings
                    WHERE tenant_id=? AND product_id=? AND branch_id=? AND space_name=? AND event_at=?
                      AND status IN ('reserved','confirmed','completed')";
            $params = [...$scope, (string)$values['space_name'], (string)$values['event_at']];
            if ($excludeId !== null) {
                $sql .= ' AND id<>?';
                $params[] = $excludeId;
            }
            if (Database::one($sql.' LIMIT 1', $params)) {
                throw new \DomainException('The selected event space is already reserved at this time.');
            }
        }
    }

    private function applyCatalogDefaults(TenantContext $context,array $definition,array &$values): void
    {
        $industry=$definition['industry'];
        if(in_array($industry,['clinic','veterinary'],true)){
            $table=$industry==='clinic'?'clinic_services':'veterinary_services';
            $service=Database::one("SELECT id,duration_minutes FROM ".$table." WHERE id=? AND tenant_id=? AND product_id=? AND branch_id IN (0,?) AND status='active'",[(int)($values['service_id']??0),$context->tenantId,$context->productId,$context->branchId]);
            if(!$service)throw new \DomainException('Select an active service from the current product and branch catalog.');
            if(isset($values['duration_minutes'])&&(int)$values['duration_minutes']!==(int)$service['duration_minutes'])throw new \InvalidArgumentException('Appointment duration is controlled by the selected service catalog item.');
            $values['duration_minutes']=(int)$service['duration_minutes'];
        }elseif($industry==='photography'){
            $package=Database::one("SELECT id,name,session_duration_minutes FROM photography_packages WHERE id=? AND tenant_id=? AND product_id=? AND branch_id IN (0,?) AND status='active'",[(int)($values['package_id']??0),$context->tenantId,$context->productId,$context->branchId]);
            if(!$package)throw new \DomainException('Select an active photography package from the current product and branch catalog.');
            if(isset($values['package_name'])&&mb_strtolower(trim((string)$values['package_name']))!==mb_strtolower(trim((string)$package['name'])))throw new \InvalidArgumentException('Package name must match the selected photography package.');
            if(isset($values['session_duration_minutes'])&&(int)$values['session_duration_minutes']!==(int)$package['session_duration_minutes'])throw new \InvalidArgumentException('Session duration is controlled by the selected photography package.');
            $values['package_name']=(string)$package['name'];$values['session_duration_minutes']=(int)$package['session_duration_minutes'];
        }elseif($industry==='event-venue'){
            $package=Database::one("SELECT id FROM event_venue_packages WHERE id=? AND tenant_id=? AND product_id=? AND branch_id IN (0,?) AND status='active'",[(int)($values['package_id']??0),$context->tenantId,$context->productId,$context->branchId]);
            if(!$package)throw new \DomainException('Select an active event venue package from the current product and branch catalog.');
        }
    }

    private function validateDomainRules(array $definition, array $values): void
    {
        $industry = $definition['industry'];
        if ($industry === 'gym') {
            if (($values['ends_at'] ?? '') <= ($values['starts_at'] ?? '')) {
                throw new \InvalidArgumentException('Membership end date must be after its start date.');
            }
            if (isset($values['session_limit']) && (int)($values['sessions_used'] ?? 0) > (int)$values['session_limit']) {
                throw new \InvalidArgumentException('Sessions used cannot exceed the membership limit.');
            }
        } elseif ($industry === 'travel-agency') {
            if ((int)($values['capacity'] ?? 0) < 1 || (int)($values['passenger_count'] ?? 1) < 1
                || (int)($values['passenger_count'] ?? 1) > (int)$values['capacity']) {
                throw new \InvalidArgumentException('Passenger count must fit within the booking capacity.');
            }
        } elseif ($industry === 'hotel') {
            if (($values['ends_at'] ?? '') <= ($values['starts_at'] ?? '') || (int)($values['guest_count'] ?? 1) < 1) {
                throw new \InvalidArgumentException('Hotel stay dates or guest count are invalid.');
            }
        } elseif ($industry === 'bakery') {
            if ((float)($values['quantity'] ?? 1) <= 0) {
                throw new \InvalidArgumentException('Custom order quantity must be positive.');
            }
        } elseif ($industry === 'laundry') {
            if ((int)($values['item_count'] ?? 0) < 1) {
                throw new \InvalidArgumentException('Laundry intake must contain at least one item.');
            }
        } elseif ($industry === 'event-venue') {
            if ((int)($values['guest_count'] ?? 0) < 1 || (string)($values['ends_at'] ?? '') <= (string)($values['event_at'] ?? '')) {
                throw new \InvalidArgumentException('Event guest count must be positive.');
            }
        } elseif ($industry === 'clinic' || $industry === 'veterinary') {
            $duration = (int)($values['duration_minutes'] ?? 20);
            if ($duration < 5 || $duration > 480) {
                throw new \InvalidArgumentException('Appointment duration must be between 5 and 480 minutes.');
            }
        } elseif ($industry === 'photography') {
            $duration=(int)($values['session_duration_minutes']??60);
            if($duration<5||$duration>720)throw new \InvalidArgumentException('Photography session duration must be between 5 and 720 minutes.');
            if (isset($values['delivery_due_at']) && $values['delivery_due_at'] < $values['session_at']) {
                throw new \InvalidArgumentException('Delivery due time cannot precede the photography session.');
            }
        } elseif ($industry === 'service-company') {
            if (isset($values['scheduled_at'], $values['sla_due_at']) && $values['sla_due_at'] < $values['scheduled_at']) {
                throw new \InvalidArgumentException('SLA due time cannot precede the scheduled service.');
            }
        }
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
