<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\TenantContext;

/**
 * Typed, tenant/product/branch-scoped sub-workflows for Phase 4.5.
 * JSON is only the storage envelope: every kind has an explicit field/type allow-list.
 * Legal clauses, payment policy and document retention are deliberately excluded.
 */
final class Phase45DomainService
{
    private const INDUSTRIES = [
        'gym'=>'gym-operations',
        'real-estate'=>'real-estate-operations',
        'auto-repair'=>'auto-repair-operations',
        'car-wash'=>'car-wash-operations',
        'cleaning'=>'cleaning-operations',
        'service-company'=>'service-company-operations',
    ];

    private const KINDS = [
        'gym'=>[
            'gym-membership-plan'=>['title'=>'name','fields'=>['name'=>'string','duration_days'=>'positive_int','session_limit'=>'positive_int','description'=>'string'],'statuses'=>['active','inactive'],'transitions'=>['active'=>['inactive'],'inactive'=>['active']]],
            'gym-class'=>['title'=>'name','fields'=>['name'=>'string','instructor_staff_id'=>'int','room_resource_id'=>'int','duration_minutes'=>'positive_int'],'statuses'=>['draft','scheduled','in_progress','completed','canceled'],'transitions'=>['draft'=>['scheduled','canceled'],'scheduled'=>['in_progress','canceled'],'in_progress'=>['completed','canceled'],'completed'=>[],'canceled'=>[]]],
            'gym-class-session'=>['title'=>'title','fields'=>['title'=>'string','starts_at'=>'datetime','ends_at'=>'datetime','instructor_staff_id'=>'int','room_resource_id'=>'int'],'statuses'=>['scheduled','in_progress','completed','canceled'],'transitions'=>['scheduled'=>['in_progress','canceled'],'in_progress'=>['completed','canceled'],'completed'=>[],'canceled'=>[]]],
            'gym-class-enrollment'=>['title'=>'membership_id','fields'=>['membership_id'=>'positive_int'],'statuses'=>['enrolled','attended','canceled'],'transitions'=>['enrolled'=>['attended','canceled'],'attended'=>[],'canceled'=>[]]],
        ],
        'real-estate'=>[
            'property-party'=>['title'=>'name','fields'=>['name'=>'string','role'=>'enum:owner,co_owner,beneficiary,representative','phone'=>'string','contact_ref'=>'string'],'statuses'=>['active','inactive'],'transitions'=>['active'=>['inactive'],'inactive'=>['active']]],
            'property-lead'=>['title'=>'name','fields'=>['name'=>'string','phone'=>'string','intent'=>'enum:sale,rent,buy,lease','budget_min'=>'nonnegative_int','budget_max'=>'nonnegative_int','source'=>'string','notes'=>'string'],'statuses'=>['new','contacted','qualified','viewing','negotiating','won','lost'],'transitions'=>['new'=>['contacted','lost'],'contacted'=>['qualified','viewing','lost'],'qualified'=>['viewing','negotiating','lost'],'viewing'=>['negotiating','lost'],'negotiating'=>['won','lost'],'won'=>[],'lost'=>[]]],
            'property-viewing'=>['title'=>'scheduled_at','fields'=>['scheduled_at'=>'datetime','ends_at'=>'datetime','lead_record_id'=>'positive_int','staff_profile_id'=>'positive_int','notes'=>'string'],'statuses'=>['requested','confirmed','completed','canceled','no_show'],'transitions'=>['requested'=>['confirmed','canceled'],'confirmed'=>['completed','canceled','no_show'],'completed'=>[],'canceled'=>[],'no_show'=>[]]],
            'property-contract-record'=>['title'=>'reference','fields'=>['reference'=>'string','document_id'=>'positive_int','contract_type'=>'enum:sale,rent,lease','starts_on'=>'date','ends_on'=>'date'],'statuses'=>['draft','document_attached','review_required','approved','archived'],'transitions'=>['draft'=>['document_attached','review_required','archived'],'document_attached'=>['review_required','archived'],'review_required'=>['approved','archived'],'approved'=>['archived'],'archived'=>[]]],
        ],
        'auto-repair'=>[
            'vehicle'=>['title'=>'plate','fields'=>['plate'=>'string','make'=>'string','model'=>'string','model_year'=>'positive_int','vin'=>'string','customer_ref'=>'string'],'statuses'=>['active','archived'],'transitions'=>['active'=>['archived'],'archived'=>['active']]],
            'repair-diagnostic'=>['title'=>'summary','fields'=>['summary'=>'string','diagnostic_code'=>'string','severity'=>'enum:low,medium,high,critical','technician_staff_id'=>'positive_int','vehicle_record_id'=>'positive_int','recommendation'=>'string'],'statuses'=>['open','reviewed','resolved'],'transitions'=>['open'=>['reviewed','resolved'],'reviewed'=>['resolved'],'resolved'=>[]]],
            'repair-estimate'=>['title'=>'reference','fields'=>['reference'=>'string','labor_minor'=>'nonnegative_int','parts_minor'=>'nonnegative_int','currency'=>'currency','valid_until'=>'date','diagnostic_record_id'=>'positive_int','notes'=>'string'],'statuses'=>['draft','submitted','approved','rejected','superseded'],'transitions'=>['draft'=>['submitted','superseded'],'submitted'=>['approved','rejected','superseded'],'approved'=>['superseded'],'rejected'=>['superseded'],'superseded'=>[]]],
            'operation-cost-note'=>['title'=>'reason','fields'=>['reason'=>'string','amount_minor'=>'nonnegative_int','currency'=>'currency','notes'=>'string'],'statuses'=>['draft','submitted','approved','rejected'],'transitions'=>['draft'=>['submitted','rejected'],'submitted'=>['approved','rejected'],'approved'=>[],'rejected'=>[]]],
        ],
        'car-wash'=>[
            'wash-service'=>['title'=>'name','fields'=>['name'=>'string','duration_minutes'=>'positive_int','price_minor'=>'nonnegative_int','currency'=>'currency','description'=>'string'],'statuses'=>['active','inactive'],'transitions'=>['active'=>['inactive'],'inactive'=>['active']]],
            'wash-bay'=>['title'=>'name','fields'=>['name'=>'string','resource_id'=>'positive_int','bay_type'=>'string'],'statuses'=>['active','maintenance','inactive'],'transitions'=>['active'=>['maintenance','inactive'],'maintenance'=>['active','inactive'],'inactive'=>['active']]],
            'wash-bay-assignment'=>['title'=>'reference','fields'=>['reference'=>'string','queue_record_id'=>'positive_int','bay_record_id'=>'positive_int','staff_profile_id'=>'positive_int','starts_at'=>'datetime','ends_at'=>'datetime'],'statuses'=>['assigned','washing','quality_check','completed','canceled'],'transitions'=>['assigned'=>['washing','canceled'],'washing'=>['quality_check','canceled'],'quality_check'=>['washing','completed'],'completed'=>[],'canceled'=>[]]],
            'operation-cost-note'=>['title'=>'reason','fields'=>['reason'=>'string','amount_minor'=>'nonnegative_int','currency'=>'currency','notes'=>'string'],'statuses'=>['draft','submitted','approved','rejected'],'transitions'=>['draft'=>['submitted','rejected'],'submitted'=>['approved','rejected'],'approved'=>[],'rejected'=>[]]],
        ],
        'cleaning'=>[
            'checklist-template'=>['title'=>'name','fields'=>['name'=>'string','items'=>'array','version'=>'positive_int'],'statuses'=>['active','inactive'],'transitions'=>['active'=>['inactive'],'inactive'=>['active']]],
            'checklist-run'=>['title'=>'reference','fields'=>['reference'=>'string','template_record_id'=>'positive_int','items'=>'array','assigned_staff_id'=>'positive_int'],'statuses'=>['open','in_progress','submitted','approved','rejected','canceled'],'transitions'=>['open'=>['in_progress','canceled'],'in_progress'=>['submitted','canceled'],'submitted'=>['approved','rejected'],'rejected'=>['in_progress'],'approved'=>[],'canceled'=>[]]],
            'operation-cost-note'=>['title'=>'reason','fields'=>['reason'=>'string','amount_minor'=>'nonnegative_int','currency'=>'currency','notes'=>'string'],'statuses'=>['draft','submitted','approved','rejected'],'transitions'=>['draft'=>['submitted','rejected'],'submitted'=>['approved','rejected'],'approved'=>[],'rejected'=>[]]],
        ],
        'service-company'=>[
            'service-catalog'=>['title'=>'name','fields'=>['name'=>'string','description'=>'string','duration_minutes'=>'positive_int','price_minor'=>'nonnegative_int','currency'=>'currency'],'statuses'=>['active','inactive'],'transitions'=>['active'=>['inactive'],'inactive'=>['active']]],
            'service-estimate'=>['title'=>'reference','fields'=>['reference'=>'string','labor_minor'=>'nonnegative_int','materials_minor'=>'nonnegative_int','currency'=>'currency','valid_until'=>'date','notes'=>'string'],'statuses'=>['draft','submitted','approved','rejected','superseded'],'transitions'=>['draft'=>['submitted','superseded'],'submitted'=>['approved','rejected','superseded'],'approved'=>['superseded'],'rejected'=>['superseded'],'superseded'=>[]]],
            'service-mission'=>['title'=>'reference','fields'=>['reference'=>'string','scheduled_at'=>'datetime','ends_at'=>'datetime','sla_due_at'=>'datetime','team_staff_ids'=>'array','service_catalog_id'=>'positive_int','completion_note'=>'string'],'statuses'=>['requested','scheduled','assigned','in_progress','blocked','completed','canceled'],'transitions'=>['requested'=>['scheduled','canceled'],'scheduled'=>['assigned','canceled'],'assigned'=>['in_progress','canceled'],'in_progress'=>['blocked','completed','canceled'],'blocked'=>['in_progress','canceled'],'completed'=>[],'canceled'=>[]]],
            'operation-cost-note'=>['title'=>'reason','fields'=>['reason'=>'string','amount_minor'=>'nonnegative_int','currency'=>'currency','notes'=>'string'],'statuses'=>['draft','submitted','approved','rejected'],'transitions'=>['draft'=>['submitted','rejected'],'submitted'=>['approved','rejected'],'approved'=>[],'rejected'=>[]]],
        ],
    ];

    public function list(TenantContext $context,string $industry,string $kind,?int $parentId=null,int $limit=100): array
    {
        $this->authorize($context,$industry,$kind,'view');
        $limit=max(1,min(200,$limit));
        $sql='SELECT id,industry_slug,record_kind,parent_record_id,code,title,status,capacity,reserved_count,payload_json,version,created_at,updated_at FROM industry_domain_records WHERE tenant_id=? AND product_id=? AND branch_id=? AND industry_slug=? AND record_kind=?';
        $params=[$context->tenantId,$context->productId,$context->branchId,$industry,$kind];
        if($parentId!==null){$sql.=' AND parent_record_id=?';$params[]=$parentId;}
        $rows=Database::all($sql.' ORDER BY created_at DESC,id DESC LIMIT '.$limit,$params);
        return array_map([$this,'decode'], $rows);
    }

    public function create(TenantContext $context,string $industry,string $kind,array $input): array
    {
        $config=$this->authorize($context,$industry,$kind,'manage');
        $code=trim((string)($input['code']??''));
        if(!preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{1,59}$/',$code))throw new \InvalidArgumentException('A unique 2-60 character code is required.');
        $titleField=$config['title'];$payload=[];
        foreach($config['fields'] as $field=>$type){
            if(!array_key_exists($field,$input)||$input[$field]===null||$input[$field]===''){
                if($field===$titleField)throw new \InvalidArgumentException('Required title field is missing: '.$field);
                continue;
            }
            $payload[$field]=$this->validateValue($field,$type,$input[$field]);
        }
        if(!array_key_exists($titleField,$payload))throw new \InvalidArgumentException('Required title field is missing: '.$titleField);
        $requiredFields=match($industry.':'.$kind){
            'gym:gym-membership-plan'=>['duration_days'],
            'gym:gym-class'=>['instructor_staff_id','duration_minutes'],
            'gym:gym-class-session'=>['starts_at','ends_at','instructor_staff_id','room_resource_id'],
            'real-estate:property-party'=>['role'],
            'real-estate:property-lead'=>['intent'],
            'real-estate:property-viewing'=>['ends_at','lead_record_id','staff_profile_id'],
            'auto-repair:vehicle'=>['plate'],
            'auto-repair:repair-diagnostic'=>['severity','technician_staff_id'],
            'auto-repair:repair-estimate'=>['labor_minor','parts_minor','currency'],
            'auto-repair:operation-cost-note'=>['amount_minor','currency'],
            'car-wash:wash-service'=>['duration_minutes','price_minor','currency'],
            'car-wash:wash-bay'=>['resource_id'],
            'car-wash:wash-bay-assignment'=>['queue_record_id','bay_record_id','staff_profile_id','starts_at','ends_at'],
            'car-wash:operation-cost-note'=>['amount_minor','currency'],
            'cleaning:checklist-template'=>['items','version'],
            'cleaning:checklist-run'=>['template_record_id','items','assigned_staff_id'],
            'cleaning:operation-cost-note'=>['amount_minor','currency'],
            'service-company:service-catalog'=>['duration_minutes','price_minor','currency'],
            'service-company:service-estimate'=>['labor_minor','materials_minor','currency'],
            'service-company:service-mission'=>['team_staff_ids','service_catalog_id'],
            'service-company:operation-cost-note'=>['amount_minor','currency'],
            default=>[],
        };
        foreach($requiredFields as $requiredField)if(!array_key_exists($requiredField,$payload))throw new \InvalidArgumentException('Required domain field is missing: '.$requiredField);
        $title=is_array($payload[$titleField])?json_encode($payload[$titleField],JSON_THROW_ON_ERROR):(string)$payload[$titleField];
        $parentId=isset($input['parent_record_id'])?(int)$input['parent_record_id']:null;
        $capacity=isset($input['capacity'])?(int)$input['capacity']:null;
        if($capacity!==null&&($capacity<1||$capacity>5000))throw new \InvalidArgumentException('Capacity must be between 1 and 5000.');
        if($kind==='gym-class-session'){
            $start=(string)($payload['starts_at']??'');$end=(string)($payload['ends_at']??'');
            if($start===''||$end<=$start)throw new \InvalidArgumentException('A class session requires a valid positive time range.');
            if($capacity===null)throw new \InvalidArgumentException('Class session capacity is required.');
        }
        if(in_array($kind,['repair-estimate','service-estimate'],true)){
            foreach(['labor_minor','currency'] as $requiredField)if(!array_key_exists($requiredField,$payload))throw new \InvalidArgumentException('Estimate requires explicit amount and currency fields.');
            if($kind==='repair-estimate'&&!array_key_exists('parts_minor',$payload))throw new \InvalidArgumentException('Repair estimate requires an explicit parts amount.');
            if($kind==='service-estimate'&&!array_key_exists('materials_minor',$payload))throw new \InvalidArgumentException('Service estimate requires an explicit materials amount.');
        }
        if($kind==='operation-cost-note'&&(!array_key_exists('amount_minor',$payload)||!array_key_exists('currency',$payload)))throw new \InvalidArgumentException('Additional-cost note requires an explicit amount and currency.');
        if($kind==='property-lead'&&isset($payload['budget_min'],$payload['budget_max'])&&(int)$payload['budget_max']<(int)$payload['budget_min'])throw new \InvalidArgumentException('Lead budget maximum cannot be lower than its minimum.');
        if($kind==='property-contract-record'&&isset($payload['starts_on'],$payload['ends_on'])&&$payload['ends_on']<=$payload['starts_on'])throw new \InvalidArgumentException('Contract metadata end date must follow its start date.');
        if($kind==='checklist-template'||$kind==='checklist-run'){
            $this->validateChecklist($payload['items']??[]);
        }
        if(in_array($kind,['property-party','property-lead','property-viewing','property-contract-record','vehicle','repair-diagnostic','repair-estimate','gym-membership-plan','gym-class','gym-class-session','gym-class-enrollment','wash-service','wash-bay','wash-bay-assignment','checklist-template','checklist-run','service-catalog','service-estimate','service-mission'],true)===false)throw new \DomainException('Unsupported domain record kind.');
        $pdo=Database::pdo();$pdo->beginTransaction();
        try{
            (new QuotaService())->assertCanCreate($context,'industry_records');
            if($parentId!==null&&in_array($kind,['gym-class-session','gym-class-enrollment'],true))$this->lockParent($context,$industry,$parentId);
            if(in_array($kind,['gym-class','gym-class-session'],true)){
                if(isset($payload['instructor_staff_id']))$this->assertScopedReference($context,'staff_profiles',(int)$payload['instructor_staff_id']);
                if(isset($payload['room_resource_id']))$this->assertScopedReference($context,'resources',(int)$payload['room_resource_id']);
            }
            if($kind==='repair-diagnostic'&&$parentId!==null&&!Database::scalar('SELECT id FROM auto_repair_work_orders WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?',[$parentId,$context->tenantId,$context->productId,$context->branchId]))throw new \DomainException('Repair diagnostic work order was not found in the current scope.');
            if($kind==='vehicle'&&$parentId!==null){
                $workOrder=Database::one('SELECT vehicle_plate FROM auto_repair_work_orders WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?',[$parentId,$context->tenantId,$context->productId,$context->branchId]);
                if(!$workOrder||strtoupper(trim((string)$workOrder['vehicle_plate']))!==strtoupper(trim((string)$payload['plate'])))throw new \DomainException('Vehicle identity must match the linked repair work order.');
            }
            if($kind==='repair-diagnostic'&&isset($payload['vehicle_record_id'])&&!Database::scalar("SELECT id FROM industry_domain_records WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? AND industry_slug='auto-repair' AND record_kind='vehicle'",[(int)$payload['vehicle_record_id'],$context->tenantId,$context->productId,$context->branchId]))throw new \DomainException('Diagnostic vehicle record was not found in the current scope.');
            if($kind==='repair-estimate'&&isset($payload['diagnostic_record_id'])&&!Database::scalar("SELECT id FROM industry_domain_records WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? AND industry_slug='auto-repair' AND record_kind='repair-diagnostic'",[(int)$payload['diagnostic_record_id'],$context->tenantId,$context->productId,$context->branchId]))throw new \DomainException('Estimate diagnostic record was not found in the current scope.');
            if($kind==='checklist-run'&&$parentId!==null&&!Database::scalar('SELECT id FROM cleaning_requests WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?',[$parentId,$context->tenantId,$context->productId,$context->branchId]))throw new \DomainException('Checklist run cleaning request was not found in the current scope.');
            if($kind==='service-mission'&&$parentId!==null&&!Database::scalar('SELECT id FROM service_work_orders WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?',[$parentId,$context->tenantId,$context->productId,$context->branchId]))throw new \DomainException('Service mission work order was not found in the current scope.');
            if(in_array($kind,['property-party','property-lead'],true)&&$parentId!==null){
                if(!Database::scalar('SELECT id FROM real_estate_listings WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?',[$parentId,$context->tenantId,$context->productId,$context->branchId]))throw new \DomainException('Property sub-record must reference a listing in the current scope.');
            }
            if($kind==='operation-cost-note'){
                if($parentId===null)throw new \InvalidArgumentException('An additional-cost note must reference its work order.');
                $table=match($industry){'auto-repair'=>'auto_repair_work_orders','car-wash'=>'car_wash_queue','cleaning'=>'cleaning_requests','service-company'=>'service_work_orders',default=>null};
                if($table===null||!Database::scalar('SELECT id FROM '.$table.' WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?',[$parentId,$context->tenantId,$context->productId,$context->branchId]))throw new \DomainException('Additional-cost work order was not found in the current scope.');
            }
            if($kind==='property-viewing'&&isset($payload['staff_profile_id']))$this->assertScopedReference($context,'staff_profiles',(int)$payload['staff_profile_id']);
            if($kind==='repair-diagnostic'&&isset($payload['technician_staff_id']))$this->assertScopedReference($context,'staff_profiles',(int)$payload['technician_staff_id']);
            if($kind==='wash-bay'&&isset($payload['resource_id']))$this->assertScopedReference($context,'resources',(int)$payload['resource_id']);
            if($kind==='wash-bay-assignment'){
                $this->assertScopedReference($context,'staff_profiles',(int)($payload['staff_profile_id']??0));
                if(!Database::scalar('SELECT id FROM car_wash_queue WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?',[(int)($payload['queue_record_id']??0),$context->tenantId,$context->productId,$context->branchId]))throw new \DomainException('Wash queue record not found in the current scope.');
            }
            if($kind==='checklist-run'){
                $template=Database::one("SELECT id,payload_json,status FROM industry_domain_records WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? AND industry_slug='cleaning' AND record_kind='checklist-template'",[(int)($payload['template_record_id']??0),$context->tenantId,$context->productId,$context->branchId]);
                if(!$template||(string)$template['status']!=='active')throw new \DomainException('An active checklist template in the current scope is required.');
                $templatePayload=json_decode((string)$template['payload_json'],true,512,JSON_THROW_ON_ERROR);
                $templateItems=$templatePayload['items']??[];$runItems=$payload['items']??[];
                if(count($templateItems)!==count($runItems))throw new \DomainException('Checklist execution must use the exact template item set.');
                foreach($templateItems as $index=>$templateItem)if(($runItems[$index]['key']??null)!==($templateItem['key']??null)||($runItems[$index]['label']??null)!==($templateItem['label']??null))throw new \DomainException('Checklist execution items must match the selected template.');
                $this->assertScopedReference($context,'staff_profiles',(int)($payload['assigned_staff_id']??0));
            }
            if($kind==='service-mission'){
                $catalog=Database::one("SELECT id,status FROM industry_domain_records WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? AND industry_slug='service-company' AND record_kind='service-catalog'",[(int)($payload['service_catalog_id']??0),$context->tenantId,$context->productId,$context->branchId]);
                if(!$catalog||(string)$catalog['status']!=='active')throw new \DomainException('An active service catalog item in the current scope is required.');
                foreach(($payload['team_staff_ids']??[]) as $staffId)$this->assertScopedReference($context,'staff_profiles',(int)$staffId);
                if(isset($payload['scheduled_at'],$payload['sla_due_at'])&&$payload['sla_due_at']<$payload['scheduled_at'])throw new \InvalidArgumentException('Mission SLA cannot precede its scheduled time.');
            }
            if($kind==='property-viewing'){
                $leadId=(int)($payload['lead_record_id']??0);
                if(!Database::scalar("SELECT id FROM industry_domain_records WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? AND industry_slug='real-estate' AND record_kind='property-lead'",[$leadId,$context->tenantId,$context->productId,$context->branchId]))throw new \DomainException('Viewing must reference a lead in the current scope.');
            }
            if($kind==='property-contract-record'&&isset($payload['document_id'])){
                (new ModuleAccessService())->requirePermission($context,'secure-document-engine','documents.view');
                if(!Database::scalar("SELECT id FROM secure_documents WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? AND status='active'",[(int)$payload['document_id'],$context->tenantId,$context->productId,$context->branchId]))throw new \DomainException('Contract document is not available in the current tenant.');
            }
            if($kind==='repair-estimate'||$kind==='service-estimate'){
                if($parentId===null)throw new \InvalidArgumentException('Estimate must be linked to its work order.');
                $expected=$industry==='auto-repair'?'auto_repair_work_orders':'service_work_orders';
                if(!Database::scalar('SELECT id FROM '.$expected.' WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?',[$parentId,$context->tenantId,$context->productId,$context->branchId]))throw new \DomainException('Estimate work order was not found in the current scope.');
            }
            if($kind==='service-mission'&&$parentId===null)throw new \InvalidArgumentException('Mission must be linked to a service work order.');
            if($kind==='gym-class-enrollment'){
                if($parentId===null)throw new \InvalidArgumentException('Class session is required for enrollment.');
                $session=Database::one('SELECT id,capacity,reserved_count,status FROM industry_domain_records WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? AND industry_slug=? AND record_kind=? FOR UPDATE',[$parentId,$context->tenantId,$context->productId,$context->branchId,'gym','gym-class-session']);
                if(!$session||(string)$session['status']!=='scheduled')throw new \DomainException('Enrollment requires a scheduled class session in the current scope.');
                if((int)$session['reserved_count'] >= (int)$session['capacity'])throw new \DomainException('Class session capacity is full.');
                $membershipId=(int)$payload['membership_id'];
                $duplicate=Database::scalar("SELECT id FROM industry_domain_records WHERE tenant_id=? AND product_id=? AND branch_id=? AND industry_slug='gym' AND record_kind='gym-class-enrollment' AND parent_record_id=? AND JSON_UNQUOTE(JSON_EXTRACT(payload_json,'$.membership_id'))=? AND status IN ('enrolled','attended') LIMIT 1",[$context->tenantId,$context->productId,$context->branchId,$parentId,(string)$membershipId]);
                if($duplicate)throw new \DomainException('This member is already enrolled in the selected class session.');
                if(!Database::scalar('SELECT id FROM gym_memberships WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? AND status=? AND starts_at<=CURRENT_DATE AND ends_at>=CURRENT_DATE',[$membershipId,$context->tenantId,$context->productId,$context->branchId,'active']))throw new \DomainException('Active membership not found for today in the current scope.');
                Database::run('UPDATE industry_domain_records SET reserved_count=reserved_count+1,version=version+1 WHERE id=? AND reserved_count<capacity',[$parentId]);
            }
            if($kind==='wash-bay-assignment'){
                $bayId=(int)($payload['bay_record_id']??0);
                $bay=Database::one('SELECT id,status FROM industry_domain_records WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? AND industry_slug=? AND record_kind=? FOR UPDATE',[$bayId,$context->tenantId,$context->productId,$context->branchId,'car-wash','wash-bay']);
                if(!$bay||(string)$bay['status']!=='active')throw new \DomainException('An active wash bay in the current scope is required.');
                $busy=Database::scalar("SELECT id FROM industry_domain_records WHERE tenant_id=? AND product_id=? AND branch_id=? AND industry_slug='car-wash' AND record_kind='wash-bay-assignment' AND JSON_UNQUOTE(JSON_EXTRACT(payload_json,'$.bay_record_id'))=? AND status IN ('assigned','washing','quality_check') LIMIT 1 FOR UPDATE",[$context->tenantId,$context->productId,$context->branchId,(string)$bayId]);
                if($busy)throw new \DomainException('Wash bay already has an active assignment.');
            }
            $bookingId=$this->createSharedBookingIfRequired($context,$industry,$kind,$code,$payload);
            if($bookingId!==null)$payload['booking_id']=$bookingId;
            $id=Database::insert('INSERT INTO industry_domain_records(tenant_id,product_id,branch_id,industry_slug,record_kind,parent_record_id,code,title,status,capacity,payload_json,created_by) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)',[$context->tenantId,$context->productId,$context->branchId,$industry,$kind,$parentId,$code,mb_substr($title,0,180),$config['statuses'][0],$capacity,json_encode($payload,JSON_THROW_ON_ERROR),$context->userId]);
            $this->audit($context,$industry,$kind,$id,'industry.domain.created',['code'=>$code,'parent_record_id'=>$parentId]);
            $pdo->commit();
            return $this->detail($context,$industry,$kind,$id);
        }catch(\Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }

    public function update(TenantContext $context,string $industry,string $kind,int $id,array $input): array
    {
        $config=$this->authorize($context,$industry,$kind,'manage');
        $editable=match($kind){
            'checklist-run'=>['items'],
            'service-mission'=>['scheduled_at','ends_at','sla_due_at','completion_note'],
            'property-lead'=>['phone','budget_min','budget_max','source','notes'],
            'repair-diagnostic'=>['summary','diagnostic_code','severity','technician_staff_id','recommendation'],
            default=>[],
        };
        if($id<1||$input===[])throw new \InvalidArgumentException('A valid record and at least one editable field are required.');
        $payload=[];
        foreach($input as $field=>$value){
            if(!is_string($field)||!in_array($field,$editable,true)||!array_key_exists($field,$config['fields']))throw new \InvalidArgumentException('Field is not editable: '.(string)$field);
            $payload[$field]=$this->validateValue($field,$config['fields'][$field],$value);
        }
        if($kind==='checklist-run')$this->validateChecklist($payload['items']??[]);
        if($kind==='service-mission'&&isset($payload['scheduled_at'],$payload['sla_due_at'])&&$payload['sla_due_at']<$payload['scheduled_at'])throw new \InvalidArgumentException('Mission SLA cannot precede its scheduled time.');
        $pdo=Database::pdo();$pdo->beginTransaction();
        try{
            $row=Database::one('SELECT * FROM industry_domain_records WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? AND industry_slug=? AND record_kind=? FOR UPDATE',[$id,$context->tenantId,$context->productId,$context->branchId,$industry,$kind]);
            if(!$row)throw new \DomainException('Domain record not found in current scope.');
            $editableStatuses=['checklist-run'=>['open','in_progress','rejected'],'service-mission'=>['requested','scheduled','assigned','in_progress','blocked'],'property-lead'=>['new','contacted','qualified','viewing','negotiating'],'repair-diagnostic'=>['open','reviewed']];
            if(!in_array((string)$row['status'],$editableStatuses[$kind]??[],true))throw new \DomainException('Domain record is no longer editable in its current state.');
            $current=json_decode((string)$row['payload_json'],true,512,JSON_THROW_ON_ERROR);
            if($kind==='checklist-run'&&isset($payload['items'])){
                $oldItems=$current['items']??[];$newItems=$payload['items'];
                $oldKeys=array_column($oldItems,'key');$newKeys=array_column($newItems,'key');
                sort($oldKeys);sort($newKeys);
                if($oldKeys!==$newKeys)throw new \DomainException('Checklist execution cannot add, remove or rename template items.');
                foreach($newItems as $item)if(!isset($item['completed'])||!is_bool($item['completed']))throw new \InvalidArgumentException('Each checklist item requires a boolean completed value.');
            }
            $merged=array_merge($current,$payload);
            if($kind==='repair-diagnostic'&&isset($payload['technician_staff_id']))$this->assertScopedReference($context,'staff_profiles',(int)$payload['technician_staff_id']);
            if($kind==='service-mission'&&(array_key_exists('scheduled_at',$payload)||array_key_exists('ends_at',$payload))){
                if(empty($merged['scheduled_at'])||empty($merged['ends_at'])||$merged['ends_at']<=$merged['scheduled_at'])throw new \InvalidArgumentException('Mission rescheduling requires a valid start and end time.');
                $bookingId=(int)($merged['booking_id']??0);
                if($bookingId>0)(new ResourceBookingService())->rescheduleBooking($context,$bookingId,(string)$merged['scheduled_at'],(string)$merged['ends_at']);
                else{
                    $bookingId=$this->createSharedBookingIfRequired($context,$industry,$kind,(string)$row['code'],$merged);
                    if($bookingId!==null)$merged['booking_id']=$bookingId;
                }
            }
            Database::run('UPDATE industry_domain_records SET payload_json=?,version=version+1 WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?', [json_encode($merged,JSON_THROW_ON_ERROR),$id,$context->tenantId,$context->productId,$context->branchId]);
            $this->audit($context,$industry,$kind,$id,'industry.domain.updated',['fields'=>array_keys($payload)]);
            $pdo->commit();
            return $this->detail($context,$industry,$kind,$id);
        }catch(\Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }

    public function transition(TenantContext $context,string $industry,string $kind,int $id,string $nextStatus): array
    {
        $config=$this->authorize($context,$industry,$kind,'manage');
        if($id<1||!in_array($nextStatus,$config['statuses'],true))throw new \InvalidArgumentException('Invalid domain record or status.');
        $pdo=Database::pdo();$pdo->beginTransaction();
        try{
            $row=Database::one('SELECT * FROM industry_domain_records WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? AND industry_slug=? AND record_kind=? FOR UPDATE',[$id,$context->tenantId,$context->productId,$context->branchId,$industry,$kind]);
            if(!$row)throw new \DomainException('Domain record not found in current scope.');
            $current=(string)$row['status'];
            if($current===$nextStatus){$pdo->commit();return $this->detail($context,$industry,$kind,$id);}
            if(!in_array($nextStatus,$config['transitions'][$current]??[],true))throw new \DomainException('Domain workflow transition is not allowed.');
            if($kind==='checklist-run'&&$nextStatus==='submitted'){
                $payload=json_decode((string)$row['payload_json'],true,512,JSON_THROW_ON_ERROR);
                foreach(($payload['items']??[]) as $item)if(($item['completed']??false)!==true)throw new \DomainException('Every checklist item must be completed before submission.');
            }
            if($kind==='service-mission'&&$nextStatus==='completed'){
                $payload=json_decode((string)$row['payload_json'],true,512,JSON_THROW_ON_ERROR);
                if(trim((string)($payload['completion_note']??''))==='')throw new \DomainException('A completion note is required before closing a service mission.');
            }
            if($kind==='repair-estimate'&&$nextStatus==='approved'){
                $parentId=(int)($row['parent_record_id']??0);
                $payload=json_decode((string)$row['payload_json'],true,512,JSON_THROW_ON_ERROR);
                $otherApproved=Database::scalar("SELECT id FROM industry_domain_records WHERE tenant_id=? AND product_id=? AND branch_id=? AND industry_slug='auto-repair' AND record_kind='repair-estimate' AND parent_record_id=? AND status='approved' AND id<>? LIMIT 1 FOR UPDATE",[$context->tenantId,$context->productId,$context->branchId,$parentId,$id]);
                if($otherApproved)throw new \DomainException('Another estimate is already approved for this repair order.');
            }
            if($kind==='wash-bay-assignment'){
                $payload=json_decode((string)$row['payload_json'],true,512,JSON_THROW_ON_ERROR);
                $queueId=(int)($payload['queue_record_id']??0);
                $queueStatus=match($nextStatus){'washing'=>'washing','quality_check'=>'quality_check','completed'=>'completed','canceled'=>'canceled',default=>null};
                if($queueStatus!==null){
                    $queue=Database::one('SELECT id,status FROM car_wash_queue WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? FOR UPDATE',[$queueId,$context->tenantId,$context->productId,$context->branchId]);
                    if(!$queue)throw new \DomainException('Assigned car-wash queue record is missing from the current scope.');
                    Database::run('UPDATE car_wash_queue SET status=? WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?',[$queueStatus,$queueId,$context->tenantId,$context->productId,$context->branchId]);
                }
            }
            if($kind==='gym-class-session'&&$nextStatus==='completed'){
                $activeEnrollments=(int)Database::scalar("SELECT COUNT(*) FROM industry_domain_records WHERE tenant_id=? AND product_id=? AND branch_id=? AND industry_slug='gym' AND record_kind='gym-class-enrollment' AND parent_record_id=? AND status='enrolled'",[$context->tenantId,$context->productId,$context->branchId,$id]);
                if($activeEnrollments>0)throw new \DomainException('Every enrolled member must be marked attended or canceled before class completion.');
            }
            if($kind==='gym-class-session'&&$nextStatus==='canceled'){
                $enrollments=Database::all("SELECT id FROM industry_domain_records WHERE tenant_id=? AND product_id=? AND branch_id=? AND industry_slug='gym' AND record_kind='gym-class-enrollment' AND parent_record_id=? AND status='enrolled' FOR UPDATE",[$context->tenantId,$context->productId,$context->branchId,$id]);
                foreach($enrollments as $enrollment){
                    Database::run("UPDATE industry_domain_records SET status='canceled',version=version+1 WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?",[(int)$enrollment['id'],$context->tenantId,$context->productId,$context->branchId]);
                    $this->audit($context,'gym','gym-class-enrollment',(int)$enrollment['id'],'industry.domain.transitioned',['from'=>'enrolled','to'=>'canceled','reason'=>'parent_session_canceled']);
                }
                Database::run('UPDATE industry_domain_records SET reserved_count=0,version=version+1 WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?',[$id,$context->tenantId,$context->productId,$context->branchId]);
            }
            if($kind==='gym-class-enrollment'&&$nextStatus==='canceled'&&$current==='enrolled'){
                $sessionId=(int)($row['parent_record_id']??0);
                if($sessionId>0){
                    Database::one('SELECT id FROM industry_domain_records WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? FOR UPDATE',[$sessionId,$context->tenantId,$context->productId,$context->branchId]);
                    Database::run('UPDATE industry_domain_records SET reserved_count=GREATEST(reserved_count-1,0),version=version+1 WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?',[$sessionId,$context->tenantId,$context->productId,$context->branchId]);
                }
            }
            $payloadForBooking=json_decode((string)$row['payload_json'],true,512,JSON_THROW_ON_ERROR);
            $bookingTarget=$this->bookingTarget($industry,$kind,$nextStatus);
            if($bookingTarget!==null&&(int)($payloadForBooking['booking_id']??0)>0)(new ResourceBookingService())->transitionBooking($context,(int)$payloadForBooking['booking_id'],$bookingTarget,'Phase 4.5 '.$kind.' '.$nextStatus);
            Database::run('UPDATE industry_domain_records SET status=?,version=version+1 WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? AND industry_slug=? AND record_kind=?',[$nextStatus,$id,$context->tenantId,$context->productId,$context->branchId,$industry,$kind]);
            $this->audit($context,$industry,$kind,$id,'industry.domain.transitioned',['from'=>$current,'to'=>$nextStatus]);
            $pdo->commit();
            return $this->detail($context,$industry,$kind,$id);
        }catch(\Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }

    public function reassignMissionStaff(TenantContext $context,int $missionId,array $staffIds): array
    {
        $config=$this->authorize($context,'service-company','service-mission','manage');
        if($missionId<1||$staffIds===[]||count($staffIds)>20)throw new \InvalidArgumentException('A mission and 1-20 replacement staff profiles are required.');
        $staffIds=array_values(array_unique(array_map('intval',$staffIds)));
        foreach($staffIds as $staffId)$this->assertScopedReference($context,'staff_profiles',$staffId);
        $pdo=Database::pdo();$pdo->beginTransaction();
        try{
            $row=Database::one("SELECT * FROM industry_domain_records WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? AND industry_slug='service-company' AND record_kind='service-mission' FOR UPDATE",[$missionId,$context->tenantId,$context->productId,$context->branchId]);
            if(!$row)throw new \DomainException('Service mission not found in current scope.');
            if(!in_array((string)$row['status'],['requested','scheduled','assigned','in_progress','blocked'],true))throw new \DomainException('A terminal mission cannot be reassigned.');
            $payload=json_decode((string)$row['payload_json'],true,512,JSON_THROW_ON_ERROR);
            $oldBookingId=(int)($payload['booking_id']??0);
            if($oldBookingId>0){
                (new ResourceBookingService())->transitionBooking($context,$oldBookingId,'canceled','Service mission staff reassignment');
                $payload['team_staff_ids']=$staffIds;
                $newBookingId=$this->createSharedBookingIfRequired($context,'service-company','service-mission',(string)$row['code'].'-R'.(int)$row['version'],$payload);
                if($newBookingId===null)throw new \DomainException('Scheduled mission could not rebuild its shared Resource Booking.');
                $payload['booking_id']=$newBookingId;
            }else{
                $payload['team_staff_ids']=$staffIds;
            }
            Database::run('UPDATE industry_domain_records SET payload_json=?,version=version+1 WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?',[json_encode($payload,JSON_THROW_ON_ERROR),$missionId,$context->tenantId,$context->productId,$context->branchId]);
            $this->audit($context,'service-company','service-mission',$missionId,'industry.domain.staff_reassigned',['staff_ids'=>$staffIds,'previous_booking_id'=>$oldBookingId,'booking_id'=>(int)($payload['booking_id']??0)]);
            $pdo->commit();
            return $this->detail($context,'service-company','service-mission',$missionId);
        }catch(\Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }

    public function detail(TenantContext $context,string $industry,string $kind,int $id): array
    {
        $this->authorize($context,$industry,$kind,'view');
        $row=Database::one('SELECT * FROM industry_domain_records WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? AND industry_slug=? AND record_kind=?',[$id,$context->tenantId,$context->productId,$context->branchId,$industry,$kind]);
        if(!$row)throw new \DomainException('Domain record not found in current scope.');
        return $this->decode($row);
    }

    private function authorize(TenantContext $context,string $industry,string $kind,string $action): array
    {
        if(!isset(self::INDUSTRIES[$industry],self::KINDS[$industry][$kind]))throw new \InvalidArgumentException('Unsupported industry or domain record kind.');
        (new ModuleAccessService())->requirePermission($context,self::INDUSTRIES[$industry],'industry.'.$industry.'.'.$action);
        return self::KINDS[$industry][$kind];
    }

    private function validateValue(string $field,string $type,mixed $value): mixed
    {
        if($type==='array'){
            if(!is_array($value))throw new \InvalidArgumentException('Field must be an array: '.$field);
            if(count($value)>100)throw new \InvalidArgumentException('Array contains too many items: '.$field);
            return $value;
        }
        if(!is_scalar($value))throw new \InvalidArgumentException('Invalid field value: '.$field);
        $v=trim((string)$value);
        if($type==='string'){
            if($v===''||mb_strlen($v)>1000)throw new \InvalidArgumentException('Invalid string field: '.$field);
            return $v;
        }
        if(str_starts_with($type,'enum:')){
            $allowed=explode(',',substr($type,5));
            if(!in_array($v,$allowed,true))throw new \InvalidArgumentException('Invalid enum value: '.$field);
            return $v;
        }
        if($type==='currency'){
            $v=strtoupper($v);
            if(!preg_match('/^[A-Z]{3}$/',$v))throw new \InvalidArgumentException('Currency must be an explicit ISO 4217 code.');
            return $v;
        }
        if($type==='date'||$type==='datetime'){
            $format=$type==='date'?'!Y-m-d':'!Y-m-d H:i:s';
            $d=\DateTimeImmutable::createFromFormat($format,$v);$errors=\DateTimeImmutable::getLastErrors();
            if(!$d||($errors!==false&&($errors['warning_count']>0||$errors['error_count']>0))||$d->format($type==='date'?'Y-m-d':'Y-m-d H:i:s')!==$v)throw new \InvalidArgumentException('Invalid date/time field: '.$field);
            return $v;
        }
        if($type==='int'||$type==='positive_int'||$type==='nonnegative_int'){
            if(!preg_match('/^\d{1,12}$/',$v))throw new \InvalidArgumentException('Invalid integer field: '.$field);
            $n=(int)$v;if($type==='positive_int'&&$n<1)throw new \InvalidArgumentException('Value must be positive: '.$field);
            return $n;
        }
        throw new \InvalidArgumentException('Unsupported field type: '.$field);
    }

    private function validateChecklist(array $items): void
    {
        if(count($items)<1||count($items)>100)throw new \InvalidArgumentException('A checklist must contain 1-100 items.');
        foreach($items as $item){
            if(!is_array($item)||!isset($item['key'],$item['label'])||!is_string($item['key'])||!is_string($item['label'])||!preg_match('/^[a-z0-9._-]{1,60}$/i',$item['key'])||trim($item['label'])===''||mb_strlen($item['label'])>180)throw new \InvalidArgumentException('Each checklist item requires a stable key and a short label.');
        }
    }

    private function lockParent(TenantContext $context,string $industry,int $parentId): void
    {
        $row=Database::one('SELECT id FROM industry_domain_records WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? AND industry_slug=? FOR UPDATE',[$parentId,$context->tenantId,$context->productId,$context->branchId,$industry]);
        if(!$row)throw new \DomainException('Parent domain record not found in the current scope.');
    }

    private function createSharedBookingIfRequired(TenantContext $context,string $industry,string $kind,string $code,array $payload): ?int
    {
        $resources=[];$start=null;$end=null;$title=$kind.' '.$code;
        if($kind==='gym-class-session'){
            $start=(string)$payload['starts_at'];$end=(string)$payload['ends_at'];
            $resources[]=['resource_id'=>(int)$payload['room_resource_id'],'capacity_units'=>1];
            $staff=(int)$payload['instructor_staff_id'];
            $resourceId=(int)Database::scalar('SELECT resource_id FROM staff_profiles WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?',[$staff,$context->tenantId,$context->productId,$context->branchId]);
            if($resourceId<1)throw new \DomainException('Gym instructor must have a linked Resource.');
            $resources[]=['resource_id'=>$resourceId,'capacity_units'=>1];
        }elseif($kind==='property-viewing'){
            $start=(string)$payload['scheduled_at'];$end=(string)($payload['ends_at']??'');
            if($end<=$start)throw new \InvalidArgumentException('Property viewing requires an end time after its start time.');
            $staff=(int)$payload['staff_profile_id'];
            $resourceId=(int)Database::scalar('SELECT resource_id FROM staff_profiles WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?',[$staff,$context->tenantId,$context->productId,$context->branchId]);
            if($resourceId<1)throw new \DomainException('Property viewing agent must have a linked Resource.');
            $resources[]=['resource_id'=>$resourceId,'capacity_units'=>1];
        }elseif($kind==='wash-bay-assignment'){
            $start=(string)($payload['starts_at']??'');$end=(string)($payload['ends_at']??'');
            if($start===''||$end<=$start)throw new \InvalidArgumentException('Wash-bay assignment requires a valid time range.');
            $bayId=(int)$payload['bay_record_id'];
            $bayPayload=json_decode((string)Database::scalar('SELECT payload_json FROM industry_domain_records WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? AND industry_slug=? AND record_kind=?',[$bayId,$context->tenantId,$context->productId,$context->branchId,'car-wash','wash-bay']),true,512,JSON_THROW_ON_ERROR);
            $resources[]=['resource_id'=>(int)$bayPayload['resource_id'],'capacity_units'=>1];
            $staffResource=(int)Database::scalar('SELECT resource_id FROM staff_profiles WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?',[(int)$payload['staff_profile_id'],$context->tenantId,$context->productId,$context->branchId]);
            if($staffResource<1)throw new \DomainException('Wash operator must have a linked Resource.');
            $resources[]=['resource_id'=>$staffResource,'capacity_units'=>1];
        }elseif($kind==='service-mission'&&isset($payload['scheduled_at'],$payload['ends_at'])){
            $start=(string)$payload['scheduled_at'];$end=(string)$payload['ends_at'];
            if($end<=$start)throw new \InvalidArgumentException('Service mission end time must follow its scheduled start.');
            foreach(($payload['team_staff_ids']??[]) as $staffId){
                $resourceId=(int)Database::scalar('SELECT resource_id FROM staff_profiles WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?',[(int)$staffId,$context->tenantId,$context->productId,$context->branchId]);
                if($resourceId<1)throw new \DomainException('Every assigned technician must have a linked Resource.');
                $resources[]=['resource_id'=>$resourceId,'capacity_units'=>1];
            }
            if($resources===[])throw new \InvalidArgumentException('A scheduled mission requires at least one assigned technician.');
        }elseif($kind==='service-mission'&&(isset($payload['scheduled_at'])||isset($payload['ends_at']))){
            throw new \InvalidArgumentException('Scheduled missions require both start and end times.');
        }else{return null;}
        $idempotency='phase45:'.substr(hash('sha256',$industry.':'.$context->tenantId.':'.$context->productId.':'.$context->branchId.':'.$kind.':'.$code),0,48);
        $bookingCode='P45-'.strtoupper(substr(hash('sha256',$industry.':'.$kind.':'.$code),0,40));
        return (new ResourceBookingService())->createBooking($context,[
            'code'=>$bookingCode,
            'title'=>mb_substr($title,0,180),'starts_at'=>$start,'ends_at'=>$end,
            'status'=>'confirmed','idempotency_key'=>$idempotency,'resources'=>$resources,
            'note'=>'Phase 4.5 domain workflow allocation',
        ]);
    }

    private function bookingTarget(string $industry,string $kind,string $status): ?string
    {
        if($kind==='gym-class-session')return match($status){'completed'=>'completed','canceled'=>'canceled',default=>null};
        if($kind==='property-viewing')return match($status){'completed'=>'completed','canceled'=>'canceled','no_show'=>'no_show',default=>null};
        if($kind==='wash-bay-assignment')return match($status){'completed'=>'completed','canceled'=>'canceled',default=>null};
        if($kind==='service-mission')return match($status){'completed'=>'completed','canceled'=>'canceled',default=>null};
        return null;
    }

    private function assertScopedReference(TenantContext $context,string $table,int $id): void
    {
        if($id<1||!in_array($table,['staff_profiles','resources'],true))throw new \InvalidArgumentException('Invalid shared resource reference.');
        if(!Database::scalar('SELECT id FROM '.$table.' WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?',[$id,$context->tenantId,$context->productId,$context->branchId]))throw new \DomainException('Referenced Staff or Resource record is not available in the current scope.');
    }

    private function audit(TenantContext $context,string $industry,string $kind,int $id,string $event,array $data): void
    {
        Database::run('INSERT INTO audit_events(tenant_id,actor_user_id,event_key,subject_type,subject_id,payload_json) VALUES(?,?,?,?,?,?)',[$context->tenantId,$context->userId,$event,'industry_domain_records',$id,json_encode(['product_id'=>$context->productId,'branch_id'=>$context->branchId,'industry'=>$industry,'kind'=>$kind]+$data,JSON_THROW_ON_ERROR)]);
    }

    private function decode(array $row): array
    {
        $row['payload']=json_decode((string)$row['payload_json'],true,512,JSON_THROW_ON_ERROR);
        unset($row['payload_json']);
        return $row;
    }
}
