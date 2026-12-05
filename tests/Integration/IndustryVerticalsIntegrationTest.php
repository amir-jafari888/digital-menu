<?php
declare(strict_types=1);

require dirname(__DIR__,2).'/app/bootstrap.php';

set_exception_handler(static function (Throwable $error): void {
    fwrite(STDERR, (string) $error . PHP_EOL);
    exit(1);
});

use App\Core\Database;
use App\Core\TenantContext;
use App\Services\BranchService;
use App\Services\IndustryVerticalService;
use App\Services\InventoryService;
use App\Services\InventoryProductionService;
use App\Services\CustomerCRMService;
use App\Services\StaffWorkforceService;
use App\Services\ResourceBookingService;
use App\Services\BookingVerticalService;
use App\Services\IndustryMaterialConsumptionService;
use App\Services\Phase45DomainService;
use App\Services\PlanService;
use App\Services\RegistryService;
use App\Services\SubscriptionService;
use App\Services\TenantService;

function verticalAssert(bool $condition,string $message):void
{
    if(!$condition)throw new RuntimeException($message);
}
function verticalExpect(string $exception,callable $callback,string $message):void
{
    try{$callback();}catch(Throwable $error){if($error instanceof $exception)return;throw $error;}
    throw new RuntimeException($message);
}

function verticalCreateStaffProfile(TenantContext $context,int $resourceId,string $name): int
{
    return Database::insert('INSERT INTO staff_profiles(tenant_id,product_id,branch_id,resource_id,display_name,job_title,employment_type,created_by) VALUES(?,?,?,?,?,?,?,?)',[$context->tenantId,$context->productId,$context->branchId,$resourceId,$name,'Provider','contractor',$context->userId]);
}

function verticalConcurrentGymEnrollmentRace(TenantContext $context,int $sessionId,int $membershipId): array
{
    if(!function_exists('proc_open'))throw new RuntimeException('proc_open is required for gym enrollment concurrency tests.');
    Database::pdo()->exec("CREATE TABLE IF NOT EXISTS test_inventory_concurrency_barriers (barrier_id VARCHAR(64) NOT NULL PRIMARY KEY,released TINYINT(1) NOT NULL DEFAULT 0) ENGINE=InnoDB");
    Database::pdo()->exec("CREATE TABLE IF NOT EXISTS test_inventory_concurrency_workers (barrier_id VARCHAR(64) NOT NULL,worker_key VARCHAR(100) NOT NULL,PRIMARY KEY(barrier_id,worker_key)) ENGINE=InnoDB");
    $barrier=bin2hex(random_bytes(12));
    Database::run('INSERT INTO test_inventory_concurrency_barriers(barrier_id,released) VALUES(?,0)',[$barrier]);
    $processes=[];
    for($i=1;$i<=4;$i++){
        $workerKey='gym-enroll-'.$barrier.'-'.$i;$pipes=[];
        $command=[PHP_BINARY,__DIR__.'/InventoryConcurrencyWorker.php','gym-enrollment',(string)$context->tenantId,(string)$context->productId,(string)$context->userId,(string)$context->branchId,(string)$sessionId,$barrier,$workerKey,(string)$membershipId];
        $process=proc_open($command,[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,__DIR__);
        if(!is_resource($process))throw new RuntimeException('Could not start gym enrollment concurrency worker.');
        fclose($pipes[0]);$processes[]=['process'=>$process,'pipes'=>$pipes];
    }
    $deadline=microtime(true)+15;
    do{
        $started=(int)Database::scalar('SELECT COUNT(*) FROM test_inventory_concurrency_workers WHERE barrier_id=?',[$barrier]);
        if($started===4)break;
        usleep(10000);
    }while(microtime(true)<$deadline);
    Database::run('UPDATE test_inventory_concurrency_barriers SET released=1 WHERE barrier_id=?',[$barrier]);
    $results=[];
    foreach($processes as $entry){
        $stdout=stream_get_contents($entry['pipes'][1]);$stderr=stream_get_contents($entry['pipes'][2]);
        fclose($entry['pipes'][1]);fclose($entry['pipes'][2]);
        $results[]=['exit'=>proc_close($entry['process']),'stdout'=>$stdout,'stderr'=>$stderr];
    }
    Database::run('DELETE FROM test_inventory_concurrency_workers WHERE barrier_id=?',[$barrier]);
    Database::run('DELETE FROM test_inventory_concurrency_barriers WHERE barrier_id=?',[$barrier]);
    return $results;
}

function verticalConcurrentWashBayRace(TenantContext $context,int $bayId,int $queueId,int $staffId,string $startsAt,string $endsAt): array
{
    if(!function_exists('proc_open'))throw new RuntimeException('proc_open is required for wash-bay concurrency tests.');
    Database::pdo()->exec("CREATE TABLE IF NOT EXISTS test_inventory_concurrency_barriers (barrier_id VARCHAR(64) NOT NULL PRIMARY KEY,released TINYINT(1) NOT NULL DEFAULT 0) ENGINE=InnoDB");
    Database::pdo()->exec("CREATE TABLE IF NOT EXISTS test_inventory_concurrency_workers (barrier_id VARCHAR(64) NOT NULL,worker_key VARCHAR(100) NOT NULL,PRIMARY KEY(barrier_id,worker_key)) ENGINE=InnoDB");
    $barrier=bin2hex(random_bytes(12));
    Database::run('INSERT INTO test_inventory_concurrency_barriers(barrier_id,released) VALUES(?,0)',[$barrier]);
    $processes=[];
    for($i=1;$i<=4;$i++){
        $workerKey='wash-bay-'.$barrier.'-'.$i;$pipes=[];
        $command=[PHP_BINARY,__DIR__.'/InventoryConcurrencyWorker.php','wash-bay-assignment',(string)$context->tenantId,(string)$context->productId,(string)$context->userId,(string)$context->branchId,(string)$bayId,$barrier,$workerKey,(string)$queueId,(string)$staffId,$startsAt,$endsAt];
        $process=proc_open($command,[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,__DIR__);
        if(!is_resource($process))throw new RuntimeException('Could not start wash-bay concurrency worker.');
        fclose($pipes[0]);$processes[]=['process'=>$process,'pipes'=>$pipes];
    }
    $deadline=microtime(true)+15;
    do{
        $started=(int)Database::scalar('SELECT COUNT(*) FROM test_inventory_concurrency_workers WHERE barrier_id=?',[$barrier]);
        if($started===4)break;
        usleep(10000);
    }while(microtime(true)<$deadline);
    Database::run('UPDATE test_inventory_concurrency_barriers SET released=1 WHERE barrier_id=?',[$barrier]);
    $results=[];
    foreach($processes as $entry){
        $stdout=stream_get_contents($entry['pipes'][1]);$stderr=stream_get_contents($entry['pipes'][2]);
        fclose($entry['pipes'][1]);fclose($entry['pipes'][2]);
        $results[]=['exit'=>proc_close($entry['process']),'stdout'=>$stdout,'stderr'=>$stderr];
    }
    Database::run('DELETE FROM test_inventory_concurrency_workers WHERE barrier_id=?',[$barrier]);
    Database::run('DELETE FROM test_inventory_concurrency_barriers WHERE barrier_id=?',[$barrier]);
    return $results;
}

function verticalConcurrentTravelBookingRace(TenantContext $context,int $departureId,int $customerId): array
{
    if(!function_exists('proc_open'))throw new RuntimeException('proc_open is required for travel capacity concurrency tests.');
    Database::pdo()->exec("CREATE TABLE IF NOT EXISTS test_inventory_concurrency_barriers (barrier_id VARCHAR(64) NOT NULL PRIMARY KEY,released TINYINT(1) NOT NULL DEFAULT 0) ENGINE=InnoDB");
    Database::pdo()->exec("CREATE TABLE IF NOT EXISTS test_inventory_concurrency_workers (barrier_id VARCHAR(64) NOT NULL,worker_key VARCHAR(100) NOT NULL,PRIMARY KEY(barrier_id,worker_key)) ENGINE=InnoDB");
    $barrier=bin2hex(random_bytes(12));
    Database::run('INSERT INTO test_inventory_concurrency_barriers(barrier_id,released) VALUES(?,0)',[$barrier]);
    $processes=[];
    for($i=1;$i<=4;$i++){
        $workerKey='travel-race-'.$barrier.'-'.$i;
        $command=[PHP_BINARY,__DIR__.'/InventoryConcurrencyWorker.php','travel-booking',(string)$context->tenantId,(string)$context->productId,(string)$context->userId,(string)$context->branchId,(string)$departureId,$barrier,$workerKey,(string)$customerId];
        $pipes=[];
        $process=proc_open($command,[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,__DIR__);
        if(!is_resource($process))throw new RuntimeException('Could not start travel booking concurrency worker.');
        fclose($pipes[0]);
        $processes[]=['process'=>$process,'pipes'=>$pipes];
    }
    $deadline=microtime(true)+15;
    do{
        $started=(int)Database::scalar('SELECT COUNT(*) FROM test_inventory_concurrency_workers WHERE barrier_id=?',[$barrier]);
        if($started===4)break;
        usleep(10000);
    }while(microtime(true)<$deadline);
    Database::run('UPDATE test_inventory_concurrency_barriers SET released=1 WHERE barrier_id=?',[$barrier]);
    $results=[];
    foreach($processes as $entry){
        $stdout=stream_get_contents($entry['pipes'][1]);$stderr=stream_get_contents($entry['pipes'][2]);
        fclose($entry['pipes'][1]);fclose($entry['pipes'][2]);
        $results[]=['exit'=>proc_close($entry['process']),'stdout'=>$stdout,'stderr'=>$stderr];
    }
    Database::run('DELETE FROM test_inventory_concurrency_workers WHERE barrier_id=?',[$barrier]);
    Database::run('DELETE FROM test_inventory_concurrency_barriers WHERE barrier_id=?',[$barrier]);
    if($started!==4)throw new RuntimeException('All four travel booking workers did not reach the synchronized start barrier.');
    $exits=array_column($results,'exit');sort($exits);
    if($exits!==[0,10,10,10])throw new RuntimeException('Last-seat travel booking race produced an unexpected result: '.json_encode($results));
    return $results;
}

$ownerId=(int)Database::scalar("SELECT id FROM users WHERE email='owner@monochi.ir' LIMIT 1");
verticalAssert($ownerId>0,'Canonical owner fixture is missing.');

$products=[
    'gym'=>['slug'=>'gym-management','status'=>'active','next'=>'suspended','input'=>['member_name'=>'Test Member','plan_name'=>'Monthly','starts_at'=>'2027-01-01','ends_at'=>'2027-01-31']],
    'apparel'=>['slug'=>'apparel-management','status'=>'active','next'=>'inactive','input'=>['product_name'=>'T-Shirt','sku'=>'TSHIRT-M-BLACK','stock_qty'=>'4.000','unit_price'=>10000]],
    'real-estate'=>['slug'=>'real-estate-management','status'=>'draft','next'=>'active','input'=>['title'=>'Apartment 12','property_type'=>'apartment','city'=>'Tehran']],
    'travel-agency'=>['slug'=>'travel-agency-management','status'=>'pending','next'=>'confirmed','input'=>['trip_name'=>'North Tour','lead_name'=>'Test Lead','departure_at'=>'2027-01-15 08:00:00','capacity'=>20]],
    'hotel'=>['slug'=>'hotel-management','status'=>'pending','next'=>'pending','input'=>['room_code'=>'101','guest_name'=>'Test Guest','starts_at'=>'2027-01-15 14:00:00','ends_at'=>'2027-01-17 12:00:00']],
    'auto-repair'=>['slug'=>'auto-repair-management','status'=>'received','next'=>'inspecting','input'=>['vehicle_plate'=>'IR-12-345','customer_name'=>'Test Customer','problem_summary'=>'Periodic service']],
    'car-wash'=>['slug'=>'car-wash-management','status'=>'queued','next'=>'washing','input'=>['vehicle_plate'=>'IR-12-346','service_name'=>'Full wash']],
    'pet-shop'=>['slug'=>'pet-shop-management','status'=>'active','next'=>'inactive','input'=>['sku'=>'PET-FOOD-1','item_name'=>'Pet food','category'=>'food','stock_qty'=>'5.000','unit_price'=>10000]],
    'clinic'=>['slug'=>'clinic-management','status'=>'scheduled','next'=>'scheduled','input'=>['provider_name'=>'Provider A','starts_at'=>'2027-01-15 09:00:00']],
    'veterinary'=>['slug'=>'veterinary-management','status'=>'scheduled','next'=>'scheduled','input'=>['provider_name'=>'Provider B','starts_at'=>'2027-01-15 10:00:00']],
    'bakery'=>['slug'=>'bakery-management','status'=>'pending','next'=>'confirmed','input'=>['customer_name'=>'Test Customer','product_name'=>'Custom cake','quantity'=>'2.000','delivery_at'=>'2027-01-15 12:00:00']],
    'florist'=>['slug'=>'florist-management','status'=>'pending','next'=>'confirmed','input'=>['customer_name'=>'Test Customer','occasion'=>'Birthday','delivery_at'=>'2027-01-15 12:00:00']],
    'laundry'=>['slug'=>'laundry-management','status'=>'received','next'=>'sorting','input'=>['customer_name'=>'Test Customer','item_count'=>3,'service_type'=>'wash','due_at'=>'2027-01-15 12:00:00']],
    'cleaning'=>['slug'=>'cleaning-management','status'=>'requested','next'=>'scheduled','input'=>['customer_name'=>'Test Customer','service_address'=>'Test address','service_type'=>'home','scheduled_at'=>'2027-01-15 12:00:00']],
    'photography'=>['slug'=>'photography-management','status'=>'inquiry','next'=>'inquiry','input'=>['customer_name'=>'Test Customer','package_name'=>'Portrait','session_at'=>'2027-01-15 12:00:00']],
    'event-venue'=>['slug'=>'event-venue-management','status'=>'inquiry','next'=>'quoted','input'=>['customer_name'=>'Test Customer','event_type'=>'Wedding','space_name'=>'Hall A','event_at'=>'2027-01-15 18:00:00','ends_at'=>'2027-01-15 23:00:00','guest_count'=>100]],
    'service-company'=>['slug'=>'field-service-management','status'=>'requested','next'=>'scheduled','input'=>['customer_name'=>'Test Customer','service_type'=>'Installation','service_location'=>'Test location']],
];

$registry=new RegistryService();
foreach(['customer-crm-engine','staff-workforce-engine','resource-booking-engine','inventory-ledger'] as $sharedSlug) {
    $sharedId=(int)Database::scalar('SELECT id FROM modules WHERE slug=?',[$sharedSlug]);
    verticalAssert($sharedId>0,'Missing shared operational module: '.$sharedSlug);
    $registry->setStatus('modules',$sharedId,'published');
}
$inventoryModuleId=(int)Database::scalar("SELECT id FROM modules WHERE slug='inventory-ledger'");
$tenantService=new TenantService();
$planService=new PlanService();
$subscriptionService=new SubscriptionService();
$service=new IndustryVerticalService();
$bookingVerticalEngine=new BookingVerticalService();
$contexts=[];
$recordIds=[];
$planIds=[];

foreach($products as $industry=>$definition){
    $industryId=(int)Database::scalar('SELECT id FROM industries WHERE slug=?',[$industry]);
    $productId=(int)Database::scalar('SELECT id FROM saas_products WHERE slug=?',[$definition['slug']]);
    $moduleId=(int)Database::scalar('SELECT id FROM modules WHERE slug=?',[$industry.'-operations']);
    verticalAssert($industryId>0&&$productId>0&&$moduleId>0,'Missing registry/module records for '.$industry);
    $registry->setStatus('industries',$industryId,'published');
    $registry->setStatus('modules',$moduleId,'published');
    $registry->setStatus('products',$productId,'published');
    // Inventory is an optional shared module. Enable it explicitly in the isolated
    // integration fixtures that exercise inventory-backed industry workflows.
    if(in_array($industry,['apparel','pet-shop','bakery','florist','laundry','auto-repair'],true)
        && !Database::scalar('SELECT 1 FROM product_modules WHERE product_id=? AND module_id=? AND is_enabled=1',[$productId,$inventoryModuleId])) {
        $registry->attachModule($productId,$inventoryModuleId,false,'^1.0.0',true);
    }

    $tenantSlug='phase4-vertical-'.str_replace('-','',$industry).'-'.bin2hex(random_bytes(4));
    $tenantId=$tenantService->create($ownerId,'Phase 4 '.ucfirst($industry),$tenantSlug,$industry);
    $tenantService->setStatus($tenantId,'active',$ownerId);
    $planId=$planService->save(null,$productId,'phase4-vertical-'.$industry,'Phase 4 '.$industry,'Disposable integration plan',1000,10000);
    $entitlements=[$industry.'.operations.enabled'=>true];
    if(in_array($industry,['apparel','pet-shop','bakery','florist','laundry','auto-repair'],true))$entitlements['inventory.enabled']=true;
    foreach(Database::all('SELECT DISTINCT ic.entitlement_key FROM product_modules pm JOIN module_capabilities mc ON mc.module_id=pm.module_id JOIN industry_capabilities ic ON ic.id=mc.capability_id WHERE pm.product_id=? AND pm.is_enabled=1 AND ic.entitlement_key IS NOT NULL',[$productId]) as $capability){$entitlements[(string)$capability['entitlement_key']]=true;}
    $planService->setEntitlements($planId,$entitlements);
    $planService->setStatus($planId,'published');
    $subscriptionService->start($tenantId,$planId,'monthly',$ownerId);
    $context=TenantContext::resolve($ownerId,$tenantId,0,$productId);
    $input=$definition['input'];
    $input['code']='VERT-'.strtoupper(str_replace('-','',$industry));
    if($industry==='travel-agency'){
        $contexts[$industry]=$context;
        $planIds[$industry]=$planId;
        continue;
    }
    if($industry==='clinic'){
        $clinicServiceId=$bookingVerticalEngine->createClinicService($context,['code'=>'GENERAL-CONSULT','name'=>'General Consultation','duration_minutes'=>20,'required_skill_key'=>'clinic.general']);
        $input['service_id']=$clinicServiceId;
        verticalAssert(count($bookingVerticalEngine->clinicServices($context))===1,'Clinic service catalog must be product/branch scoped.');
        $invalidService=$input;$invalidService['code']='CLINIC-BAD-DURATION';$invalidService['duration_minutes']=30;
        verticalExpect(InvalidArgumentException::class,static function()use($service,$context,$invalidService):void{$service->create($context,$invalidService);},'Clinic duration must come from its service catalog.');
    }elseif($industry==='veterinary'){
        $vetServiceId=$bookingVerticalEngine->createVeterinaryService($context,['code'=>'GENERAL-VET','name'=>'General Veterinary Visit','duration_minutes'=>20,'required_skill_key'=>'veterinary.general']);
        $input['service_id']=$vetServiceId;
        verticalAssert(count($bookingVerticalEngine->veterinaryServices($context))===1,'Veterinary service catalog must be product/branch scoped.');
    }elseif($industry==='event-venue'){
        $input['package_id']=$bookingVerticalEngine->createEventVenuePackage($context,['code'=>'BASIC-HALL','name'=>'Basic Hall Package','required_resource_types'=>['event-space']]);
        verticalAssert(count($bookingVerticalEngine->eventVenuePackages($context))===1,'Event package catalog must be product/branch scoped.');
    }elseif($industry==='photography'){
        $input['package_id']=$bookingVerticalEngine->createPhotographyPackage($context,['code'=>'PORTRAIT-60','name'=>'Portrait','session_duration_minutes'=>60,'required_resource_types'=>['studio','staff']]);
        $input['package_name']='Portrait';
        verticalAssert(count($bookingVerticalEngine->photographyPackages($context))===1,'Photography package catalog must be product/branch scoped.');
        $invalidPackage=$input;$invalidPackage['code']='PHOTO-BAD-DURATION';$invalidPackage['session_duration_minutes']=30;
        verticalExpect(InvalidArgumentException::class,static function()use($service,$context,$invalidPackage):void{$service->create($context,$invalidPackage);},'Photography session duration must come from its package catalog.');
    }
    if($industry==='hotel'){
        $invalid=$input;
        $invalid['code']='VERT-HOTEL-INVALID-DATES';
        $invalid['ends_at']='2027-01-14 12:00:00';
        verticalExpect(InvalidArgumentException::class,static function()use($service,$context,$invalid):void{
            $service->create($context,$invalid);
        },'Hotel reservations must reject invalid stay dates.');
    }
    $products[$industry]['input']=$input;
    $id=$service->create($context,$input);
    $rows=$service->list($context,10,$definition['status']);
    verticalAssert(count($rows)===1&&(int)$rows[0]['id']===$id,'List/create scope failed for '.$industry);
    if(!in_array($industry,['hotel','clinic','veterinary','photography'],true))$service->transition($context,$id,$definition['next']);
    $updated=$service->list($context,10,$definition['next']);
    verticalAssert(count($updated)===1,'Workflow transition failed for '.$industry);
    $contexts[$industry]=$context;
    $recordIds[$industry]=$id;
    $planIds[$industry]=$planId;
}

$gymContext=$contexts['gym'];
$dashboardWorkflow=$service->dashboardDefinition($gymContext);
verticalAssert(
    is_array($dashboardWorkflow)
    && ($dashboardWorkflow['industry']??'')==='gym'
    && ($dashboardWorkflow['subject_type']??'')==='gym_memberships'
    && in_array('suspended',$dashboardWorkflow['transitions']['active']??[],true)
    && !empty($dashboardWorkflow['create_allowed'])
    && empty($dashboardWorkflow['update_allowed'])
    && ($dashboardWorkflow['create_form_id'] ?? '') === 'industry-record-create'
    && !empty($dashboardWorkflow['fields']['member_name']['required']),
    'Dashboard workflow metadata must expose the exact server-owned transitions for the authorized industry.'
);
$dashboardForms = \App\Dashboard\DashboardFormCatalog::build($gymContext);
$gymForms = $dashboardForms['definitions']->forProduct('gym-management');
verticalAssert(count($gymForms)===1 && $gymForms[0]->id==='industry-record-create' && $gymForms[0]->fields[0]['name']==='code',
    'Generic industry create forms must be registered through the shared Forms Engine with a server-owned schema.');
$dashboardActions = \App\Dashboard\DashboardActionCatalog::build($gymContext);
$gymTransitionAction = $dashboardActions->get('gym-management','industry.workflow.transition')['definition'];
verticalAssert($gymTransitionAction->permission==='industry.gym.manage' && in_array('suspended',$gymTransitionAction->inputSchema[1]['enum']??[],true),
    'Generic industry transitions must be exposed through the shared Actions Engine using server-owned status options.');
$gymToday=(string)Database::scalar('SELECT CURRENT_DATE');
$gymEnds=(new DateTimeImmutable($gymToday))->modify('+7 days')->format('Y-m-d');
$attendanceMembership=$service->create($gymContext,['code'=>'GYM-ATTENDANCE-01','member_name'=>'Attendance Member','plan_name'=>'Seven day pass','starts_at'=>$gymToday,'ends_at'=>$gymEnds,'session_limit'=>1,'sessions_used'=>0]);
$checkIn=$service->checkInMember($gymContext,$attendanceMembership);
verticalAssert(($checkIn['status']??'')==='checked_in'&&(int)$checkIn['sessions_used']===1,'Gym check-in must atomically consume one available session.');
verticalExpect(DomainException::class,static function()use($service,$gymContext,$attendanceMembership):void{$service->checkInMember($gymContext,$attendanceMembership);},'Duplicate gym check-in must be rejected.');
$checkOut=$service->checkOutMember($gymContext,$attendanceMembership);
verticalAssert(($checkOut['status']??'')==='checked_out','Gym check-out must close an open visit.');
verticalExpect(DomainException::class,static function()use($service,$gymContext,$attendanceMembership):void{$service->checkOutMember($gymContext,$attendanceMembership);},'Duplicate gym check-out must be rejected.');
verticalExpect(DomainException::class,static function()use($service,$gymContext,$attendanceMembership):void{$service->checkInMember($gymContext,$attendanceMembership);},'Gym check-in must reject exhausted session allowances.');

$realEstateContext=$contexts['real-estate'];
$repairContext=$contexts['auto-repair'];
$washContext=$contexts['car-wash'];
$cleaningContext=$contexts['cleaning'];
$serviceCompanyContext=$contexts['service-company'];
$phase45ResourceEngine=new ResourceBookingService();
$gymRoom=$phase45ResourceEngine->createResource($gymContext,['resource_type'=>'gym-room','code'=>'GYM-ROOM-45','name'=>'Gym Room 45','capacity_units'=>20]);
$gymStaffResource=$phase45ResourceEngine->createResource($gymContext,['resource_type'=>'staff','code'=>'GYM-STAFF-45','name'=>'Gym Instructor','capacity_units'=>1]);
$gymInstructor=verticalCreateStaffProfile($gymContext,$gymStaffResource,'Gym Instructor');
$realEstateStaffResource=$phase45ResourceEngine->createResource($realEstateContext,['resource_type'=>'staff','code'=>'RE-STAFF-45','name'=>'Property Agent','capacity_units'=>1]);
$realEstateStaff=verticalCreateStaffProfile($realEstateContext,$realEstateStaffResource,'Property Agent');
$repairStaffResource=$phase45ResourceEngine->createResource($repairContext,['resource_type'=>'staff','code'=>'REPAIR-STAFF-45','name'=>'Repair Technician','capacity_units'=>1]);
$repairStaff=verticalCreateStaffProfile($repairContext,$repairStaffResource,'Repair Technician');
$washBayResource=$phase45ResourceEngine->createResource($washContext,['resource_type'=>'wash-bay','code'=>'WASH-BAY-RESOURCE-45','name'=>'Wash Bay Resource','capacity_units'=>1]);
$washStaffResource=$phase45ResourceEngine->createResource($washContext,['resource_type'=>'staff','code'=>'WASH-STAFF-45','name'=>'Wash Operator','capacity_units'=>1]);
$washStaff=verticalCreateStaffProfile($washContext,$washStaffResource,'Wash Operator');
$cleaningStaffResource=$phase45ResourceEngine->createResource($cleaningContext,['resource_type'=>'staff','code'=>'CLEAN-STAFF-45','name'=>'Cleaning Operator','capacity_units'=>1]);
$phase45CleaningStaff=verticalCreateStaffProfile($cleaningContext,$cleaningStaffResource,'Cleaning Operator');
$serviceStaffResource=$phase45ResourceEngine->createResource($serviceCompanyContext,['resource_type'=>'staff','code'=>'SERVICE-STAFF-45','name'=>'Service Technician','capacity_units'=>1]);
$serviceCompanyStaff=verticalCreateStaffProfile($serviceCompanyContext,$serviceStaffResource,'Service Technician');
$serviceStaffResource2=$phase45ResourceEngine->createResource($serviceCompanyContext,['resource_type'=>'staff','code'=>'SERVICE-STAFF-46','name'=>'Replacement Service Technician','capacity_units'=>1]);
$serviceCompanyStaff2=verticalCreateStaffProfile($serviceCompanyContext,$serviceStaffResource2,'Replacement Service Technician');

$domainEngine=new Phase45DomainService();
$gymPlan=$domainEngine->create($gymContext,'gym','gym-membership-plan',['code'=>'GYM-PLAN-30','name'=>'30 Day / 8 Sessions','duration_days'=>30,'session_limit'=>8,'description'=>'Explicit monthly access plan']);
$plannedMembership=$service->create($gymContext,['code'=>'GYM-PLAN-MEMBER-01','member_name'=>'Plan Member','plan_name'=>'30 Day / 8 Sessions','plan_record_id'=>$gymPlan['id'],'starts_at'=>$gymToday,'ends_at'=>(new DateTimeImmutable($gymToday))->modify('+30 days')->format('Y-m-d'),'session_limit'=>8]);
verticalAssert((int)Database::scalar('SELECT plan_record_id FROM gym_memberships WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?',[$plannedMembership,$gymContext->tenantId,$gymContext->productId,$gymContext->branchId])===(int)$gymPlan['id'],'Gym memberships must reference a real scoped plan.');
$renewalStart=(new DateTimeImmutable($gymToday))->modify('+31 days')->format('Y-m-d');
$renewedMembership=$service->renewMembership($gymContext,$plannedMembership,(int)$gymPlan['id'],$renewalStart);
verticalAssert(($renewedMembership['status']??'')==='active'&&(int)$renewedMembership['sessions_used']===0&&(string)$renewedMembership['starts_at']===$renewalStart,'Membership renewal must apply the selected plan, reset session usage and preserve explicit start dates.');
verticalExpect(InvalidArgumentException::class,static function()use($service,$gymContext,$gymPlan,$gymToday):void{$service->create($gymContext,['code'=>'GYM-PLAN-MISMATCH','member_name'=>'Invalid Plan Member','plan_name'=>'30 Day / 8 Sessions','plan_record_id'=>$gymPlan['id'],'starts_at'=>$gymToday,'ends_at'=>(new DateTimeImmutable($gymToday))->modify('+7 days')->format('Y-m-d'),'session_limit'=>8]);},'Gym membership dates must match the selected plan duration.');

$gymClass=$domainEngine->create($gymContext,'gym','gym-class',['code'=>'GYM-CLASS-01','name'=>'Strength Basics','instructor_staff_id'=>$gymInstructor,'duration_minutes'=>45]);
$gymSession=$domainEngine->create($gymContext,'gym','gym-class-session',['code'=>'GYM-SESSION-01','title'=>'Strength Basics / Session 1','starts_at'=>'2027-01-15 10:00:00','ends_at'=>'2027-01-15 10:45:00','instructor_staff_id'=>$gymInstructor,'room_resource_id'=>$gymRoom,'capacity'=>1,'parent_record_id'=>$gymClass['id']]);
$secondMembership=$service->create($gymContext,['code'=>'GYM-ATTENDANCE-02','member_name'=>'Second Member','plan_name'=>'Monthly','starts_at'=>$gymToday,'ends_at'=>$gymEnds]);
$enrollment=$domainEngine->create($gymContext,'gym','gym-class-enrollment',['code'=>'GYM-ENROLL-01','membership_id'=>$attendanceMembership,'parent_record_id'=>$gymSession['id']]);
verticalAssert((int)$enrollment['parent_record_id']===(int)$gymSession['id'],'Gym class enrollment must reference a scoped session.');
verticalExpect(DomainException::class,static function()use($domainEngine,$gymContext,$secondMembership,$gymSession):void{$domainEngine->create($gymContext,'gym','gym-class-enrollment',['code'=>'GYM-ENROLL-FULL','membership_id'=>$secondMembership,'parent_record_id'=>$gymSession['id']]);},'Gym class capacity must prevent overbooking.');
$domainEngine->transition($gymContext,'gym','gym-class-enrollment',(int)$enrollment['id'],'canceled');
$secondEnrollment=$domainEngine->create($gymContext,'gym','gym-class-enrollment',['code'=>'GYM-ENROLL-02','membership_id'=>$secondMembership,'parent_record_id'=>$gymSession['id']]);
verticalAssert((int)$secondEnrollment['id']>0,'Canceling an enrollment must release class capacity.');
verticalExpect(DomainException::class,static function()use($domainEngine,$gymContext,$gymSession):void{$domainEngine->transition($gymContext,'gym','gym-class-session',(int)$gymSession['id'],'completed');},'A class session cannot complete while members remain enrolled without attendance disposition.');
$domainEngine->transition($gymContext,'gym','gym-class-session',(int)$gymSession['id'],'canceled');
$sessionAfterCancel=$domainEngine->detail($gymContext,'gym','gym-class-session',(int)$gymSession['id']);
$sessionBookingStatus=(string)Database::scalar('SELECT status FROM bookings WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?',[(int)$sessionAfterCancel['payload']['booking_id'],$gymContext->tenantId,$gymContext->productId,$gymContext->branchId]);
verticalAssert((int)$sessionAfterCancel['reserved_count']===0&&$sessionBookingStatus==='canceled'&&($domainEngine->detail($gymContext,'gym','gym-class-enrollment',(int)$secondEnrollment['id'])['status']??'')==='canceled','Canceling a class session must release capacity, close enrollments and cancel its shared booking.');
$raceSession=$domainEngine->create($gymContext,'gym','gym-class-session',['code'=>'GYM-SESSION-RACE','title'=>'Concurrency Session','starts_at'=>'2027-01-15 11:00:00','ends_at'=>'2027-01-15 11:45:00','instructor_staff_id'=>$gymInstructor,'room_resource_id'=>$gymRoom,'capacity'=>1,'parent_record_id'=>$gymClass['id']]);
$raceResults=verticalConcurrentGymEnrollmentRace($gymContext,(int)$raceSession['id'],$secondMembership);
$raceSuccess=count(array_filter($raceResults,static fn(array $result):bool=>$result['exit']===0));
$raceConflicts=count(array_filter($raceResults,static fn(array $result):bool=>$result['exit']===10));
verticalAssert($raceSuccess===1&&$raceConflicts===3&&(int)Database::scalar('SELECT reserved_count FROM industry_domain_records WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?',[(int)$raceSession['id'],$gymContext->tenantId,$gymContext->productId,$gymContext->branchId])===1,'Concurrent class enrollment must admit exactly one member into the last available seat.');

$realEstateContext=$contexts['real-estate'];
$propertyParty=$domainEngine->create($realEstateContext,'real-estate','property-party',['code'=>'PARTY-OWNER-01','name'=>'Property Owner','role'=>'owner','phone'=>'09120000001','parent_record_id'=>$recordIds['real-estate']]);
verticalAssert(($propertyParty['payload']['role']??'')==='owner','Property ownership relationships must be represented as typed scoped records.');
$lead=$domainEngine->create($realEstateContext,'real-estate','property-lead',['code'=>'LEAD-01','name'=>'Buyer Lead','phone'=>'09120000000','intent'=>'buy','budget_min'=>100000,'budget_max'=>500000,'source'=>'website']);
$viewing=$domainEngine->create($realEstateContext,'real-estate','property-viewing',['code'=>'VIEW-01','scheduled_at'=>'2027-01-16 11:00:00','ends_at'=>'2027-01-16 12:00:00','lead_record_id'=>$lead['id'],'staff_profile_id'=>$realEstateStaff]);
verticalAssert((int)$viewing['payload']['lead_record_id']===(int)$lead['id'],'Property viewing must bind to a real scoped lead.');
$domainEngine->transition($realEstateContext,'real-estate','property-viewing',(int)$viewing['id'],'confirmed');
$domainEngine->transition($realEstateContext,'real-estate','property-viewing',(int)$viewing['id'],'no_show');
$viewingBookingStatus=(string)Database::scalar('SELECT status FROM bookings WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?',[(int)$viewing['payload']['booking_id'],$realEstateContext->tenantId,$realEstateContext->productId,$realEstateContext->branchId]);
verticalAssert($viewingBookingStatus==='no_show','Property viewing no-show must synchronize its shared Resource Booking.');
$contractRecord=$domainEngine->create($realEstateContext,'real-estate','property-contract-record',['code'=>'CONTRACT-REC-01','reference'=>'LEASE-REF-01','contract_type'=>'rent','starts_on'=>'2027-02-01','ends_on'=>'2028-01-31']);
$domainEngine->transition($realEstateContext,'real-estate','property-contract-record',(int)$contractRecord['id'],'review_required');
verticalExpect(DomainException::class,static function()use($domainEngine,$realEstateContext):void{$domainEngine->create($realEstateContext,'real-estate','property-viewing',['code'=>'VIEW-BAD','scheduled_at'=>'2027-01-16 11:00:00','ends_at'=>'2027-01-16 12:00:00','lead_record_id'=>999999,'staff_profile_id'=>1]);},'Property viewing must reject a lead outside the current scope.');

$repairContext=$contexts['auto-repair'];
$repairWorkOrder=$service->detail($repairContext,$recordIds['auto-repair']);
$vehicle=$domainEngine->create($repairContext,'auto-repair','vehicle',['code'=>'VEHICLE-01','plate'=>$repairWorkOrder['vehicle_plate'],'make'=>'Test','model'=>'Model','model_year'=>2022,'parent_record_id'=>$recordIds['auto-repair']]);
$diagnostic=$domainEngine->create($repairContext,'auto-repair','repair-diagnostic',['code'=>'DIAG-01','summary'=>'Brake inspection','severity'=>'high','technician_staff_id'=>$repairStaff,'vehicle_record_id'=>$vehicle['id'],'recommendation'=>'Replace pads','parent_record_id'=>$recordIds['auto-repair']]);
$estimate=$domainEngine->create($repairContext,'auto-repair','repair-estimate',['code'=>'EST-01','reference'=>'EST-001','labor_minor'=>250000,'parts_minor'=>450000,'currency'=>'IRR','valid_until'=>'2027-01-20','diagnostic_record_id'=>$diagnostic['id'],'parent_record_id'=>$recordIds['auto-repair']]);
$domainEngine->transition($repairContext,'auto-repair','repair-estimate',(int)$estimate['id'],'submitted');
$domainEngine->transition($repairContext,'auto-repair','repair-estimate',(int)$estimate['id'],'approved');
verticalAssert(($domainEngine->detail($repairContext,'auto-repair','repair-estimate',(int)$estimate['id'])['status']??'')==='approved','An explicitly submitted estimate must be independently approvable without silently posting a financial settlement.');
$repairCostNote=$domainEngine->create($repairContext,'auto-repair','operation-cost-note',['code'=>'COST-01','reason'=>'Additional inspection','amount_minor'=>50000,'currency'=>'IRR','parent_record_id'=>$recordIds['auto-repair']]);
$domainEngine->transition($repairContext,'auto-repair','operation-cost-note',(int)$repairCostNote['id'],'submitted');
verticalAssert(($domainEngine->detail($repairContext,'auto-repair','vehicle',(int)$vehicle['id'])['payload']['plate']??'')==='IR-12-345'&&($domainEngine->detail($repairContext,'auto-repair','repair-diagnostic',(int)$diagnostic['id'])['status']??'')==='open','Repair vehicle and diagnostic records must be independently addressable.');

$washContext=$contexts['car-wash'];
$washService=$domainEngine->create($washContext,'car-wash','wash-service',['code'=>'WASH-SVC-01','name'=>'Exterior wash','duration_minutes'=>25,'price_minor'=>120000,'currency'=>'IRR']);
$washDomainQueueId=$service->create($washContext,['code'=>'WASH-DOMAIN-QUEUE','vehicle_plate'=>'DOMAIN-PLATE','service_name'=>'Exterior wash']);
$bay=$domainEngine->create($washContext,'car-wash','wash-bay',['code'=>'WASH-BAY-01','name'=>'Bay 1','resource_id'=>$washBayResource]);
$bayAssignment=$domainEngine->create($washContext,'car-wash','wash-bay-assignment',['code'=>'WASH-ASSIGN-01','reference'=>'QUEUE-01','queue_record_id'=>$washDomainQueueId,'bay_record_id'=>$bay['id'],'staff_profile_id'=>$washStaff,'starts_at'=>'2027-01-15 14:00:00','ends_at'=>'2027-01-15 14:30:00']);
verticalAssert((int)$washService['id']>0&&(int)$bayAssignment['id']>0,'Car wash catalog and bay dispatch records must be created.');
$domainEngine->transition($washContext,'car-wash','wash-bay-assignment',(int)$bayAssignment['id'],'washing');
$domainEngine->transition($washContext,'car-wash','wash-bay-assignment',(int)$bayAssignment['id'],'quality_check');
$domainEngine->transition($washContext,'car-wash','wash-bay-assignment',(int)$bayAssignment['id'],'completed');
$washQueueStatus=(string)Database::scalar('SELECT status FROM car_wash_queue WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?',[$washDomainQueueId,$washContext->tenantId,$washContext->productId,$washContext->branchId]);
verticalAssert($washQueueStatus==='completed','Wash-bay lifecycle must synchronize the queue record to completion.');
$raceWashQueue=$service->create($washContext,['code'=>'WASH-RACE-QUEUE','vehicle_plate'=>'RACE-PLATE','service_name'=>'Exterior wash']);
$washRaceResults=verticalConcurrentWashBayRace($washContext,(int)$bay['id'],(int)$raceWashQueue,$washStaff,'2027-01-15 15:00:00','2027-01-15 15:30:00');
$washRaceSuccess=count(array_filter($washRaceResults,static fn(array $result):bool=>$result['exit']===0));
$washRaceConflicts=count(array_filter($washRaceResults,static fn(array $result):bool=>$result['exit']===10));
$activeWashAssignments=(int)Database::scalar("SELECT COUNT(*) FROM industry_domain_records WHERE tenant_id=? AND product_id=? AND branch_id=? AND industry_slug='car-wash' AND record_kind='wash-bay-assignment' AND status IN ('assigned','washing','quality_check')",[$washContext->tenantId,$washContext->productId,$washContext->branchId]);
verticalAssert($washRaceSuccess===1&&$washRaceConflicts===3&&$activeWashAssignments===1,'Concurrent wash dispatch must reserve one bay and one operator exactly once.');

$cleaningTemplate=$domainEngine->create($cleaningContext,'cleaning','checklist-template',['code'=>'CLEAN-TPL-01','name'=>'Standard clean','version'=>1,'items'=>[['key'=>'floors','label'=>'Clean floors'],['key'=>'surfaces','label'=>'Wipe surfaces']]]);
$cleaningRun=$domainEngine->create($cleaningContext,'cleaning','checklist-run',['code'=>'CLEAN-RUN-01','reference'=>'CLEAN-001','template_record_id'=>$cleaningTemplate['id'],'assigned_staff_id'=>$phase45CleaningStaff,'items'=>[['key'=>'floors','label'=>'Clean floors','completed'=>false],['key'=>'surfaces','label'=>'Wipe surfaces','completed'=>false]],'parent_record_id'=>$recordIds['cleaning']]);
$domainEngine->transition($cleaningContext,'cleaning','checklist-run',(int)$cleaningRun['id'],'in_progress');
verticalExpect(DomainException::class,static function()use($domainEngine,$cleaningContext,$cleaningRun):void{$domainEngine->transition($cleaningContext,'cleaning','checklist-run',(int)$cleaningRun['id'],'submitted');},'Checklist submission must reject incomplete items.');
$domainEngine->update($cleaningContext,'cleaning','checklist-run',(int)$cleaningRun['id'],['items'=>[['key'=>'floors','label'=>'Clean floors','completed'=>true],['key'=>'surfaces','label'=>'Wipe surfaces','completed'=>true]]]);
$domainEngine->transition($cleaningContext,'cleaning','checklist-run',(int)$cleaningRun['id'],'submitted');
$domainEngine->transition($cleaningContext,'cleaning','checklist-run',(int)$cleaningRun['id'],'approved');
verticalAssert(($domainEngine->detail($cleaningContext,'cleaning','checklist-run',(int)$cleaningRun['id'])['status']??'')==='approved','Cleaning checklist execution must support its own lifecycle.');

$serviceCompanyContext=$contexts['service-company'];
$catalog=$domainEngine->create($serviceCompanyContext,'service-company','service-catalog',['code'=>'SERVICE-CAT-01','name'=>'On-site inspection','duration_minutes'=>60,'price_minor'=>300000,'currency'=>'IRR']);
$mission=$domainEngine->create($serviceCompanyContext,'service-company','service-mission',['code'=>'MISSION-01','reference'=>'MISSION-001','scheduled_at'=>'2027-01-17 09:00:00','ends_at'=>'2027-01-17 10:00:00','sla_due_at'=>'2027-01-17 12:00:00','team_staff_ids'=>[$serviceCompanyStaff],'service_catalog_id'=>$catalog['id'],'parent_record_id'=>$recordIds['service-company']]);
$serviceEstimate=$domainEngine->create($serviceCompanyContext,'service-company','service-estimate',['code'=>'SERVICE-EST-01','reference'=>'SERVICE-EST-001','labor_minor'=>180000,'materials_minor'=>45000,'currency'=>'IRR','valid_until'=>'2027-01-25','parent_record_id'=>$recordIds['service-company']]);
$domainEngine->transition($serviceCompanyContext,'service-company','service-estimate',(int)$serviceEstimate['id'],'submitted');
$domainEngine->transition($serviceCompanyContext,'service-company','service-estimate',(int)$serviceEstimate['id'],'approved');
verticalAssert((int)$mission['parent_record_id']===(int)$recordIds['service-company'],'Service mission must bind to a scoped service work order.');
$domainEngine->transition($serviceCompanyContext,'service-company','service-mission',(int)$mission['id'],'scheduled');
$domainEngine->transition($serviceCompanyContext,'service-company','service-mission',(int)$mission['id'],'assigned');
$domainEngine->transition($serviceCompanyContext,'service-company','service-mission',(int)$mission['id'],'in_progress');
$missionBookingId=(int)$mission['payload']['booking_id'];
$domainEngine->update($serviceCompanyContext,'service-company','service-mission',(int)$mission['id'],['scheduled_at'=>'2027-01-18 09:00:00','ends_at'=>'2027-01-18 10:00:00']);
$missionBookingStart=(string)Database::scalar('SELECT starts_at FROM bookings WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?',[$missionBookingId,$serviceCompanyContext->tenantId,$serviceCompanyContext->productId,$serviceCompanyContext->branchId]);
verticalAssert($missionBookingStart==='2027-01-18 09:00:00','Mission rescheduling must move the shared Resource Booking atomically.');
$reassignedMission=$domainEngine->reassignMissionStaff($serviceCompanyContext,(int)$mission['id'],[$serviceCompanyStaff2]);
$newMissionBookingId=(int)$reassignedMission['payload']['booking_id'];
$oldMissionBookingStatus=(string)Database::scalar('SELECT status FROM bookings WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?',[$missionBookingId,$serviceCompanyContext->tenantId,$serviceCompanyContext->productId,$serviceCompanyContext->branchId]);
$newMissionBookingStatus=(string)Database::scalar('SELECT status FROM bookings WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?',[$newMissionBookingId,$serviceCompanyContext->tenantId,$serviceCompanyContext->productId,$serviceCompanyContext->branchId]);
verticalAssert($oldMissionBookingStatus==='canceled'&&$newMissionBookingStatus==='confirmed'&&($reassignedMission['payload']['team_staff_ids'][0]??0)===$serviceCompanyStaff2,'Mission staff reassignment must atomically replace its shared Booking allocation.');
verticalExpect(DomainException::class,static function()use($domainEngine,$serviceCompanyContext,$mission):void{$domainEngine->transition($serviceCompanyContext,'service-company','service-mission',(int)$mission['id'],'completed');},'Service mission completion must require an explicit completion note.');
$domainEngine->update($serviceCompanyContext,'service-company','service-mission',(int)$mission['id'],['completion_note'=>'Work completed and customer handover recorded.']);
$domainEngine->transition($serviceCompanyContext,'service-company','service-mission',(int)$mission['id'],'completed');

$branchId=(new BranchService())->create((int)$gymContext->tenantId,'Vertical branch','vertical-branch');
$branchContext=TenantContext::resolve($ownerId,$gymContext->tenantId,$branchId,$gymContext->productId);
verticalExpect(DomainException::class,static function()use($domainEngine,$branchContext,$gymSession):void{$domainEngine->detail($branchContext,'gym','gym-class-session',(int)$gymSession['id']);},'Domain records must enforce branch isolation.');

$inventoryBridge=new InventoryService();
$bakeryContext=$contexts['bakery'];$bakeryRecordId=$recordIds['bakery'];
$bakeryIngredient=$inventoryBridge->createItem($bakeryContext,['sku'=>'BAKERY-FLOUR','name'=>'Bakery flour','unit'=>'kg']);
$bakerySugar=$inventoryBridge->createItem($bakeryContext,['sku'=>'BAKERY-SUGAR','name'=>'Bakery sugar','unit'=>'kg']);
$bakeryOutput=$inventoryBridge->createItem($bakeryContext,['sku'=>'BAKERY-CAKE','name'=>'Custom cake output','unit'=>'unit']);
$inventoryBridge->moveStock($bakeryContext,$bakeryIngredient,'purchase','10.000',null,'Bakery production test opening stock',null,null,'bakery-prod-open-0001');
$inventoryBridge->moveStock($bakeryContext,$bakerySugar,'purchase','4.000',null,'Bakery sugar opening stock',null,null,'bakery-prod-sugar-0001');
$bakeryProduction=new InventoryProductionService();
$bakeryRecipe=$bakeryProduction->saveRecipe($bakeryContext,['code'=>'CAKE-BASE','name'=>'Cake base','output_item_id'=>$bakeryOutput,'output_quantity'=>'1.000','lines'=>[['inventory_item_id'=>$bakeryIngredient,'quantity_per_batch'=>'1.500'],['inventory_item_id'=>$bakerySugar,'quantity_per_batch'=>'0.500']]]);
$recipeLink=$service->linkProductionRecipe($bakeryContext,$bakeryRecordId,$bakeryRecipe);
verticalAssert((int)$recipeLink['production_recipe_id']===$bakeryRecipe,'Bakery order must link to an explicit production recipe.');
$service->transition($bakeryContext,$bakeryRecordId,'in_production');
$productionLink=$service->productionLink($bakeryContext,$bakeryRecordId);
$ingredientBalance=(float)Database::scalar('SELECT quantity_on_hand FROM inventory_items WHERE id=?',[$bakeryIngredient]);
$sugarBalance=(float)Database::scalar('SELECT quantity_on_hand FROM inventory_items WHERE id=?',[$bakerySugar]);
$outputBalance=(float)Database::scalar('SELECT quantity_on_hand FROM inventory_items WHERE id=?',[$bakeryOutput]);
verticalAssert((int)($productionLink['production_batch_id']??0)>0&&abs($ingredientBalance-7.0)<0.001&&abs($sugarBalance-3.0)<0.001&&abs($outputBalance-2.0)<0.001,'Starting a bakery order must atomically consume every recipe component and produce the ordered output quantity.');
$batchCount=(int)Database::scalar('SELECT COUNT(*) FROM inventory_production_batches WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=0',[(int)$productionLink['production_batch_id'],$bakeryContext->tenantId,$bakeryContext->productId]);
verticalAssert($batchCount===1,'Bakery production must create exactly one linked production batch.');
verticalExpect(DomainException::class,static function()use($service,$bakeryContext,$bakeryRecordId):void{
    $service->update($bakeryContext,$bakeryRecordId,['quantity'=>'3.000']);
},'Bakery order details must become immutable after production starts.');
verticalExpect(DomainException::class,static function()use($service,$bakeryContext,$bakeryRecordId,$bakeryRecipe):void{
    $service->linkProductionRecipe($bakeryContext,$bakeryRecordId,$bakeryRecipe);
},'A bakery order that has started production must not be relinked.');

foreach(['apparel','pet-shop'] as $stockIndustry){
    $stockContext=$contexts[$stockIndustry];$stockRecordId=$recordIds[$stockIndustry];
    $stockRecord=$service->list($stockContext,10)[0];
    $sku=(string)$stockRecord['sku'];
    $name=$stockIndustry==='apparel'?(string)$stockRecord['product_name']:(string)$stockRecord['item_name'];
    if($stockIndustry==='apparel'){
        verticalExpect(InvalidArgumentException::class,static function()use($service,$stockContext,$stockRecordId):void{
            $service->backfillLegacyInventory($stockContext,[$stockRecordId=>'unit'],100,0,false);
        },'Legacy stock import must require explicit confirmation.');
    }
    $backfill=$service->backfillLegacyInventory($stockContext,[$stockRecordId=>'unit'],100,0,true);
    $link=$service->inventoryLink($stockContext,$stockRecordId);
    $inventoryItemId=(int)$link['inventory_item_id'];
    $expectedOpening=$stockIndustry==='apparel'?4.0:5.0;
    verticalAssert($backfill['linked']===1&&abs((float)$link['quantity_on_hand']-$expectedOpening)<0.001,'Confirmed legacy stock backfill must import the caller-supplied base unit and opening balance for '.$stockIndustry.'. Details: '.json_encode(['backfill'=>$backfill,'link'=>$link,'expected'=>$expectedOpening],JSON_UNESCAPED_UNICODE));
    $backfillReplay=$service->backfillLegacyInventory($stockContext,[$stockRecordId=>'unit'],100,0,true);
    verticalAssert($backfillReplay['linked']===0&&$backfillReplay['already_linked']===1,'Legacy stock backfill must be idempotent for an already linked vertical record.');
    $inventoryBridge->moveStock($stockContext,$inventoryItemId,'consumption','2.000',null,'Linked vertical stock consumption',null,null,'vertical-use-'.$stockIndustry.'-001');
    $updatedRecord=$service->list($stockContext,10)[0];
    $expectedStock=$stockIndustry==='apparel'?2.0:3.0;
    verticalAssert(abs((float)$updatedRecord['stock_qty']-$expectedStock)<0.001,'Vertical stock_qty projection must follow the shared inventory ledger.');
    verticalAssert((int)$service->linkInventoryItem($stockContext,$stockRecordId,$inventoryItemId)['inventory_item_id']===$inventoryItemId,'Repeating the same inventory link must be idempotent.');
$commerceOrders=new \App\Services\IndustryCommerceOrderService();
    $service->transition($stockContext,$stockRecordId,'active');
    $sale=$commerceOrders->createOrder($stockContext,'SALE-'.$stockIndustry,'sale-'.$stockIndustry.'-key-001',[['record_id'=>$stockRecordId,'quantity'=>'1.000']]);
    $saleId=(int)$sale['order']['id'];
    verticalAssert($saleId>0&&$sale['idempotent_replay']===false,'Apparel/pet-shop sale order must be created with a scoped inventory snapshot.');
    $saleReplay=$commerceOrders->createOrder($stockContext,'SALE-'.$stockIndustry,'sale-'.$stockIndustry.'-key-001',[['record_id'=>$stockRecordId,'quantity'=>'1.000']]);
    verticalAssert($saleReplay['idempotent_replay']===true,'Commerce order creation must be idempotent.');
    $commerceOrders->transition($stockContext,$saleId,'confirmed');
    $reservedAfterConfirm=(float)Database::scalar('SELECT reserved_quantity FROM inventory_items WHERE id=?',[$inventoryItemId]);
    $onHandAfterConfirm=(float)Database::scalar('SELECT quantity_on_hand FROM inventory_items WHERE id=?',[$inventoryItemId]);
    verticalAssert(abs($reservedAfterConfirm-1.0)<0.001&&abs($onHandAfterConfirm-$expectedStock)<0.001,'Confirming a commerce order must reserve stock without prematurely consuming it.');
    $commerceOrders->transition($stockContext,$saleId,'fulfilled');
    $afterSale=(float)Database::scalar('SELECT quantity_on_hand FROM inventory_items WHERE id=?',[$inventoryItemId]);
    $reservedAfterFulfillment=(float)Database::scalar('SELECT reserved_quantity FROM inventory_items WHERE id=?',[$inventoryItemId]);
    verticalAssert(abs($afterSale-($expectedStock-1.0))<0.001&&abs($reservedAfterFulfillment)<0.001,'Fulfilling a commerce order must consume its reservation atomically.');
    $firstReturn=$commerceOrders->returnItems($stockContext,$saleId,'RET-'.strtoupper($stockIndustry),'sale-return-'.$stockIndustry.'-key-01',[['order_line_id'=>(int)$sale['order']['lines'][0]['id'],'quantity'=>'0.500']]);
    verticalAssert($firstReturn['idempotent_replay']===false&&$commerceOrders->detail($stockContext,$saleId)['status']==='partially_returned','Partial commerce returns must restore stock and retain a partial-return state.');
    $returnBalance=(float)Database::scalar('SELECT quantity_on_hand FROM inventory_items WHERE id=?',[$inventoryItemId]);
    $returnReplay=$commerceOrders->returnItems($stockContext,$saleId,'RET-'.strtoupper($stockIndustry),'sale-return-'.$stockIndustry.'-key-01',[['order_line_id'=>(int)$sale['order']['lines'][0]['id'],'quantity'=>'0.500']]);
    verticalAssert($returnReplay['idempotent_replay']===true&&abs((float)Database::scalar('SELECT quantity_on_hand FROM inventory_items WHERE id=?',[$inventoryItemId])-$returnBalance)<0.001,'Commerce return replay must not add stock twice.');
    $commerceOrders->returnItems($stockContext,$saleId,'RET2-'.strtoupper($stockIndustry),'sale-return-'.$stockIndustry.'-key-02',[['order_line_id'=>(int)$sale['order']['lines'][0]['id'],'quantity'=>'0.500']]);
    verticalAssert($commerceOrders->detail($stockContext,$saleId)['status']==='returned'&&abs((float)Database::scalar('SELECT quantity_on_hand FROM inventory_items WHERE id=?',[$inventoryItemId])-$expectedStock)<0.001,'Full return must restore the original inventory balance.');
    verticalExpect(DomainException::class,static function()use($commerceOrders,$stockContext,$saleId,$sale):void{
        $commerceOrders->returnItems($stockContext,$saleId,'RET3-OVER','sale-return-over-'.$saleId,[['order_line_id'=>(int)$sale['order']['lines'][0]['id'],'quantity'=>'0.001']]);
    },'Commerce returns must never exceed the originally fulfilled quantity.');
    $cancelOrder=$commerceOrders->createOrder($stockContext,'CANCEL-'.$stockIndustry,'cancel-'.$stockIndustry.'-key-001',[['record_id'=>$stockRecordId,'quantity'=>'0.500']]);
    $cancelOrderId=(int)$cancelOrder['order']['id'];
    $commerceOrders->transition($stockContext,$cancelOrderId,'confirmed');
    verticalAssert(abs((float)Database::scalar('SELECT reserved_quantity FROM inventory_items WHERE id=?',[$inventoryItemId])-0.500)<0.001,'Confirmed commerce order must hold its requested stock.');
    $commerceOrders->transition($stockContext,$cancelOrderId,'canceled');
    verticalAssert($commerceOrders->detail($stockContext,$cancelOrderId)['status']==='canceled'&&abs((float)Database::scalar('SELECT reserved_quantity FROM inventory_items WHERE id=?',[$inventoryItemId]))<0.001,'Canceling a confirmed commerce order must release its reservation.');
    $oversell=$commerceOrders->createOrder($stockContext,'OVERSELL-'.$stockIndustry,'oversell-'.$stockIndustry.'-key-001',[['record_id'=>$stockRecordId,'quantity'=>'99.000']]);
    $oversellId=(int)$oversell['order']['id'];
    verticalExpect(DomainException::class,static function()use($commerceOrders,$stockContext,$oversellId):void{
        $commerceOrders->transition($stockContext,$oversellId,'confirmed');
    },'Commerce confirmation must reject insufficient unreserved inventory.');
    verticalAssert($commerceOrders->detail($stockContext,$oversellId)['status']==='draft'&&abs((float)Database::scalar('SELECT quantity_on_hand FROM inventory_items WHERE id=?',[$inventoryItemId])-$expectedStock)<0.001&&abs((float)Database::scalar('SELECT reserved_quantity FROM inventory_items WHERE id=?',[$inventoryItemId]))<0.001,'Failed reservation must roll back the order state and reserved-stock projection.');
    verticalAssert((int)($commerceOrders->detail($stockContext,$saleId)['lines'][0]['unit_price_snapshot']??0)===10000,'Commerce order lines must preserve the catalog price snapshot without inventing payment state.');
$priceField='unit_price';
$service->update($stockContext,$stockRecordId,[$priceField=>'12500']);
verticalAssert((int)$service->detail($stockContext,$stockRecordId)[$priceField]===12500,'Linked apparel/pet-shop records must support scoped catalog detail and safe price updates.');
verticalExpect(InvalidArgumentException::class,static function()use($service,$stockContext,$stockRecordId):void{
    $service->update($stockContext,$stockRecordId,['stock_qty'=>'999.000']);
},'Legacy stock projections must never be directly edited outside Inventory Ledger.');
verticalExpect(DomainException::class,static function()use($service,$stockContext,$stockRecordId):void{
    $service->update($stockContext,$stockRecordId,['sku'=>'CHANGED-AFTER-LINK']);
},'A linked SKU must not be changed without a controlled inventory relink.');
}
$apparelBranchId=(new BranchService())->create($contexts['apparel']->tenantId,'Apparel inventory child','apparel-inventory-child');
$apparelChildContext=TenantContext::resolve($ownerId,$contexts['apparel']->tenantId,$apparelBranchId,$contexts['apparel']->productId);
$apparelChildItem=$inventoryBridge->createItem($apparelChildContext,['sku'=>'TSHIRT-M-BLACK','name'=>'Branch-only stock','unit'=>'unit']);
verticalExpect(DomainException::class,static function()use($service,$contexts,$recordIds,$apparelChildItem):void{
    $service->linkInventoryItem($contexts['apparel'],$recordIds['apparel'],$apparelChildItem);
},'Inventory links must reject an item from another branch.');

// Travel bookings use persisted Trip/Departure identities and shared Resource capacity.
$resourceBookingEngine=new ResourceBookingService();
$bookingVerticalEngine=new BookingVerticalService();
$travelContext=$contexts['travel-agency'];
$legacyTravelInput=$products['travel-agency']['input'];$legacyTravelInput['code']='LEGACY-TRIP-TEXT';
verticalExpect(DomainException::class,static function()use($service,$travelContext,$legacyTravelInput):void{$service->create($travelContext,$legacyTravelInput);},'Travel workflow must reject trip-name-only records without a persisted Trip/Departure.');
$travelResourceId=$resourceBookingEngine->createResource($travelContext,['resource_type'=>'travel-departure','code'=>'NORTH-DEP-RESOURCE','name'=>'North tour departure seats','capacity_units'=>3]);
$travelWorkflowDefinition=$bookingVerticalEngine->dashboardDepartureWorkflowDefinition($travelContext);
$travelResources=$bookingVerticalEngine->dashboardDepartureResources($travelContext);
verticalAssert(
    in_array('departed',$travelWorkflowDefinition['transitions']['scheduled']??[],true)
        && count(array_filter($travelResources,static fn(array $resource):bool=>(int)$resource['id']===$travelResourceId))===1,
    'Travel Dashboard Engine metadata and resource choices must come from the scoped departure service.'
);
$verticalCrm=new CustomerCRMService();
$travelTripId=$bookingVerticalEngine->createTrip($travelContext,['code'=>'NORTH-TRIP','title'=>'North Tour']);
$travelDepartureId=$bookingVerticalEngine->createDeparture($travelContext,$travelTripId,['code'=>'NORTH-DEP-01','resource_id'=>$travelResourceId,'departure_at'=>'2027-01-15 08:00:00','arrival_at'=>'2027-01-15 12:00:00','capacity'=>3]);
$travelDashboardDepartures=$bookingVerticalEngine->dashboardDepartures($travelContext);
verticalAssert(
    count(array_filter($travelDashboardDepartures,static fn(array $departure):bool=>(int)$departure['id']===$travelDepartureId))===1,
    'Travel Dashboard Engine must list departures scoped to the selected tenant, product and branch.'
);
$bookingVerticalEngine->rescheduleDeparture($travelContext,$travelDepartureId,'2027-01-16 08:00:00','2027-01-16 12:00:00');
verticalAssert((string)Database::scalar('SELECT departure_at FROM travel_departures WHERE id=?',[$travelDepartureId])==='2027-01-16 08:00:00','Unbooked departure may be rescheduled safely.');
$travelCustomerId=$verticalCrm->create($travelContext,['display_name'=>'Test Lead','phone'=>'09120000001']);
$travelDashboardCustomers=$bookingVerticalEngine->dashboardCustomers($travelContext);
verticalAssert(
    count(array_filter($travelDashboardCustomers,static fn(array $customer):bool=>(int)$customer['id']===$travelCustomerId))===1,
    'Travel booking customer options must be CRM-backed and tenant/product/branch scoped.'
);
$travelPayload=['code'=>'TRAVEL-BOOK-001','lead_name'=>'Test Lead','contact_phone'=>'09120000001','customer_id'=>$travelCustomerId,'passenger_count'=>2,'idempotency_key'=>'travel-booking-001'];
$travelFirst=$bookingVerticalEngine->bookDeparture($travelContext,$travelDepartureId,$travelPayload);
$travelReplay=$bookingVerticalEngine->bookDeparture($travelContext,$travelDepartureId,$travelPayload);
verticalAssert($travelFirst['idempotent_replay']===false&&$travelReplay['idempotent_replay']===true&&(int)$travelFirst['booking_id']===(int)$travelReplay['booking_id'],'Travel booking retry must replay the same passenger booking.');
verticalExpect(DomainException::class,static function()use($bookingVerticalEngine,$travelContext,$travelDepartureId):void{$bookingVerticalEngine->rescheduleDeparture($travelContext,$travelDepartureId,'2027-01-17 08:00:00','2027-01-17 12:00:00');},'Departure cannot move after confirmed passenger commitments exist.');
$travelManifest=$bookingVerticalEngine->manifest($travelContext,$travelDepartureId);
verticalAssert((int)$travelManifest['allocated_capacity']===2&&(int)$travelManifest['remaining_capacity']===1&&count($travelManifest['passengers'])===1,'Travel departure manifest must expose scoped passenger and capacity totals.');
$travelOverflow=$travelPayload;$travelOverflow['code']='TRAVEL-BOOK-002';$travelOverflow['idempotency_key']='travel-booking-002';
verticalExpect(DomainException::class,static function()use($bookingVerticalEngine,$travelContext,$travelDepartureId,$travelOverflow):void{$bookingVerticalEngine->bookDeparture($travelContext,$travelDepartureId,$travelOverflow);},'Travel departure Resource capacity must prevent overselling.');
$bookingVerticalEngine->cancelDepartureBooking($travelContext,(int)$travelFirst['booking_id'],'test cancellation');
$travelSecond=$bookingVerticalEngine->bookDeparture($travelContext,$travelDepartureId,$travelOverflow);
verticalAssert($travelSecond['idempotent_replay']===false,'Canceling a confirmed passenger booking must release departure capacity.');
$changedTravelReplay=$travelOverflow;$changedTravelReplay['passenger_count']=1;
verticalExpect(DomainException::class,static function()use($bookingVerticalEngine,$travelContext,$travelDepartureId,$changedTravelReplay):void{$bookingVerticalEngine->bookDeparture($travelContext,$travelDepartureId,$changedTravelReplay);},'Travel booking idempotency must reject changed payloads.');
$bookingVerticalEngine->transitionDeparture($travelContext,$travelDepartureId,'closed','Sales closed before departure.');
$closedPayload=$travelPayload;$closedPayload['code']='TRAVEL-BOOK-003';$closedPayload['idempotency_key']='travel-booking-003';
verticalExpect(DomainException::class,static function()use($bookingVerticalEngine,$travelContext,$travelDepartureId,$closedPayload):void{$bookingVerticalEngine->bookDeparture($travelContext,$travelDepartureId,$closedPayload);},'Closed departures must reject new passenger bookings.');
$bookingVerticalEngine->transitionDeparture($travelContext,$travelDepartureId,'scheduled','Reopened for test.');
$bookingVerticalEngine->transitionDeparture($travelContext,$travelDepartureId,'departed','Departure left.');
$bookingVerticalEngine->transitionDeparture($travelContext,$travelDepartureId,'completed','Trip completed.');
verticalAssert((string)Database::scalar('SELECT status FROM travel_bookings WHERE id=?',[(int)$travelSecond['booking_id']])==='completed'&&(string)Database::scalar('SELECT status FROM bookings WHERE id=?',[(int)$travelSecond['shared_booking_id']])==='completed','Departure completion must close all confirmed passenger bookings in the shared engine.');

// Four independent connections compete for the final seat on one departure.
$travelRaceResourceId=$resourceBookingEngine->createResource($travelContext,['resource_type'=>'travel-departure','code'=>'NORTH-DEP-RACE-RESOURCE','name'=>'North tour final seat','capacity_units'=>1]);
$travelRaceDepartureId=$bookingVerticalEngine->createDeparture($travelContext,$travelTripId,['code'=>'NORTH-DEP-RACE','resource_id'=>$travelRaceResourceId,'departure_at'=>'2027-01-16 08:00:00','arrival_at'=>'2027-01-16 12:00:00','capacity'=>1]);
$travelRaceResults=verticalConcurrentTravelBookingRace($travelContext,$travelRaceDepartureId,$travelCustomerId);
$travelRaceStats=Database::one("SELECT COUNT(*) AS booking_count,COALESCE(SUM(passenger_count),0) AS passenger_count FROM travel_bookings WHERE departure_id=? AND tenant_id=? AND product_id=? AND branch_id=? AND status='confirmed'",[$travelRaceDepartureId,$travelContext->tenantId,$travelContext->productId,$travelContext->branchId]);
$travelRaceManifest=$bookingVerticalEngine->manifest($travelContext,$travelRaceDepartureId);
verticalAssert((int)$travelRaceStats['booking_count']===1&&(int)$travelRaceStats['passenger_count']===1&&(int)$travelRaceManifest['allocated_capacity']===1&&(int)$travelRaceManifest['remaining_capacity']===0,'Concurrent travel booking requests must allocate the final departure seat exactly once without overselling.');


// The same physical hotel room cannot have overlapping active reservations.
$hotelContext=$contexts['hotel'];
$hotelRoomResourceId=$resourceBookingEngine->createResource($hotelContext,['resource_type'=>'hotel-room','code'=>'101','name'=>'101','capacity_units'=>1]);
$hotelRoomProfileId=$bookingVerticalEngine->registerHotelRoomProfile($hotelContext,$hotelRoomResourceId,['room_type'=>'standard','bed_configuration'=>'queen','floor_label'=>'1','amenities'=>['wifi','air-conditioning']]);
verticalAssert($hotelRoomProfileId>0,'Hotel room must have an explicit room type profile.');
verticalAssert((string)$bookingVerticalEngine->hotelRoomProfile($hotelContext,$hotelRoomResourceId)['room_type']==='standard','Hotel room profile must be readable in the same product/branch scope.');
$bookingVerticalEngine->setHousekeeping($hotelContext,$hotelRoomResourceId,'clean','Initial room inspection');
$hotelCustomerId=(new CustomerCRMService())->create($hotelContext,['display_name'=>'Hotel CRM Guest','phone'=>'09129990003']);
$hotelBookingLinks=$bookingVerticalEngine->linkWorkflowBooking($hotelContext,$recordIds['hotel'],[
    'code'=>'HOTEL-RES-001','title'=>'Hotel Room 101 Stay',
    'starts_at'=>'2027-01-15 14:00:00','ends_at'=>'2027-01-17 12:00:00',
    'idempotency_key'=>'hotel-link-booking-001','customer_id'=>$hotelCustomerId,
    'resources'=>[['resource_id'=>$hotelRoomResourceId,'capacity_units'=>1]],
]);
verticalAssert((int)($hotelBookingLinks['booking_id']??0)>0&&(int)($hotelBookingLinks['customer_profile_id']??0)===$hotelCustomerId&&($hotelBookingLinks['booking_status']??'')==='confirmed','Hotel reservation records must link to a real room Resource, shared Booking and CRM guest.');
$hotelBookingReplay=$bookingVerticalEngine->linkWorkflowBooking($hotelContext,$recordIds['hotel'],[
    'code'=>'HOTEL-RES-001','title'=>'Hotel Room 101 Stay',
    'starts_at'=>'2027-01-15 14:00:00','ends_at'=>'2027-01-17 12:00:00',
    'idempotency_key'=>'hotel-link-booking-001','customer_id'=>$hotelCustomerId,
    'resources'=>[['resource_id'=>$hotelRoomResourceId,'capacity_units'=>1]],
]);
verticalAssert((int)$hotelBookingReplay['booking_id']===(int)$hotelBookingLinks['booking_id'],'Hotel vertical booking link retries must return the same shared booking.');
$service->transition($hotelContext,$recordIds['hotel'],'confirmed');
$hotelOverlap=$products['hotel']['input'];$hotelOverlap['code']='VERT-HOTEL-OVERLAP';$hotelOverlap['starts_at']='2027-01-16 10:00:00';$hotelOverlap['ends_at']='2027-01-18 12:00:00';
$hotelOverlapId=$service->create($hotelContext,$hotelOverlap);
verticalExpect(DomainException::class,static function()use($bookingVerticalEngine,$hotelContext,$hotelOverlapId,$hotelRoomResourceId,$hotelCustomerId):void{
    $bookingVerticalEngine->linkWorkflowBooking($hotelContext,$hotelOverlapId,['code'=>'HOTEL-OVERLAP-002','title'=>'Overlapping stay','starts_at'=>'2027-01-16 10:00:00','ends_at'=>'2027-01-18 12:00:00','idempotency_key'=>'hotel-overlap-002','customer_id'=>$hotelCustomerId,'resources'=>[['resource_id'=>$hotelRoomResourceId,'capacity_units'=>1]]]);
},'Hotel room Resource must reject overlapping stays.');
$service->transition($hotelContext,$recordIds['hotel'],'checked_in');
$service->transition($hotelContext,$recordIds['hotel'],'checked_out');
verticalAssert((string)Database::scalar('SELECT status FROM hotel_room_housekeeping WHERE resource_id=?',[$hotelRoomResourceId])==='dirty','Guest checkout must automatically return the room to dirty housekeeping state.');

$bookingVerticalEngine->setHousekeeping($hotelContext,$hotelRoomResourceId,'cleaning','Prepare room for next guest');
$bookingVerticalEngine->setHousekeeping($hotelContext,$hotelRoomResourceId,'inspected','Room inspection passed');
$hotelNoShowInput=$products['hotel']['input'];
$hotelNoShowInput['code']='VERT-HOTEL-NOSHOW';
$hotelNoShowInput['room_code']='101';
$hotelNoShowInput['starts_at']='2027-01-18 14:00:00';
$hotelNoShowInput['ends_at']='2027-01-19 12:00:00';
$hotelNoShowId=$service->create($hotelContext,$hotelNoShowInput);
$hotelNoShowCustomerId=$verticalCrm->create($hotelContext,['display_name'=>'Hotel No-show Guest','phone'=>'09129990004']);
$hotelNoShowBooking=$bookingVerticalEngine->linkWorkflowBooking($hotelContext,$hotelNoShowId,['code'=>'HOTEL-NOSHOW-BOOK','title'=>'Hotel no-show stay','starts_at'=>'2027-01-18 14:00:00','ends_at'=>'2027-01-19 12:00:00','idempotency_key'=>'hotel-no-show-book-01','customer_id'=>$hotelNoShowCustomerId,'resources'=>[['resource_id'=>$hotelRoomResourceId,'capacity_units'=>1]]]);
$service->transition($hotelContext,$hotelNoShowId,'confirmed');
$service->transition($hotelContext,$hotelNoShowId,'no_show');
verticalAssert((string)Database::scalar('SELECT status FROM bookings WHERE id=? AND tenant_id=? AND product_id=?',[(int)$hotelNoShowBooking['booking_id'],$hotelContext->tenantId,$hotelContext->productId])==='no_show','Hotel no-show must synchronize the shared Booking and release room capacity.');

// Clinic and veterinary conflicts are tested through their shared Staff Resource bookings.

// Verify Resource/Booking consumers across the sales, service, care and creative verticals.
$verticalCrm=new CustomerCRMService();
$linkVerticalBooking=static function(string $industry,string $resourceType,string $code,string $startsAt,string $endsAt)use($resourceBookingEngine,$verticalCrm,$contexts,$recordIds,$service):array{
    $context=$contexts[$industry];
    $resourceId=$resourceBookingEngine->createResource($context,['resource_type'=>$resourceType,'code'=>'RES-'.$code,'name'=>$code.' resource','capacity_units'=>10]);
    $customerId=$verticalCrm->create($context,['display_name'=>$code.' CRM customer','phone'=>'09129990010']);
    return $service->linkBooking($context,$recordIds[$industry],[
        'code'=>'BOOK-'.$code,'title'=>$code.' shared booking','starts_at'=>$startsAt,'ends_at'=>$endsAt,
        'idempotency_key'=>'vertical-booking-'.$industry.'-001','customer_id'=>$customerId,
        'resources'=>[['resource_id'=>$resourceId,'capacity_units'=>1]],
    ]);
};
$verticalBookingCases=[
        'auto-repair'=>['repair-bay','REPAIR','2027-01-15 11:00:00','2027-01-15 13:00:00'],
    'car-wash'=>['wash-bay','CARWASH','2027-01-15 14:00:00','2027-01-15 15:00:00'],
            'bakery'=>['production-slot','BAKERY','2027-01-15 12:00:00','2027-01-15 13:00:00'],
    'florist'=>['florist-workbench','FLORIST','2027-01-15 13:00:00','2027-01-15 14:00:00'],
    'laundry'=>['laundry-machine','LAUNDRY','2027-01-15 15:00:00','2027-01-15 16:00:00'],
        'service-company'=>['field-team','FIELD','2027-01-15 19:00:00','2027-01-15 20:00:00'],
];
$verticalBookingLinks=[];
foreach($verticalBookingCases as $industry=>$case){
    $link=$linkVerticalBooking($industry,$case[0],$case[1],$case[2],$case[3]);
    verticalAssert((int)($link['booking_id']??0)>0&&($link['booking_status']??'')==='confirmed','Vertical '.$industry.' must link its operational record to a scoped Resource and confirmed shared Booking.');
    $verticalBookingLinks[$industry]=$link;
}
$repairContext=$contexts['auto-repair'];
$repairPart=$inventoryBridge->createItem($repairContext,['sku'=>'REPAIR-BRAKE-PAD','name'=>'Brake pad','unit'=>'piece']);
$inventoryBridge->moveStock($repairContext,$repairPart,'purchase','3.000',null,'Repair parts test opening stock',null,null,'repair-parts-open-0001');
$repairMaterials=new IndustryMaterialConsumptionService();
$repairMaterials->saveRecipe($repairContext,'auto-repair',$recordIds['auto-repair'],[['inventory_item_id'=>$repairPart,'quantity_per_basis'=>'1.000']]);
$service->transition($contexts['auto-repair'],$recordIds['auto-repair'],'awaiting_approval');
$service->transition($contexts['auto-repair'],$recordIds['auto-repair'],'approved');
$service->transition($contexts['auto-repair'],$recordIds['auto-repair'],'in_progress');
$service->transition($contexts['auto-repair'],$recordIds['auto-repair'],'ready');
$repairPartBalance=(float)Database::scalar('SELECT quantity_on_hand FROM inventory_items WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=0',[$repairPart,$repairContext->tenantId,$repairContext->productId]);
verticalAssert(abs($repairPartBalance-2.0)<0.001,'Starting a repair with an explicit parts plan must atomically consume parts from the shared Inventory ledger.');
$service->transition($contexts['auto-repair'],$recordIds['auto-repair'],'delivered');
verticalAssert(($service->operationalLinks($contexts['auto-repair'],$recordIds['auto-repair'])['booking_status']??'')==='completed','Delivered repair work must complete its shared booking.');
$carWashStatus=(string)Database::scalar('SELECT status FROM car_wash_queue WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=0',[$recordIds['car-wash'],$contexts['car-wash']->tenantId,$contexts['car-wash']->productId]);
verticalAssert($carWashStatus==='washing','Car wash must remain in washing state before quality control; actual='.$carWashStatus.'.');
$service->transition($contexts['car-wash'],$recordIds['car-wash'],'quality_check');
$service->transition($contexts['car-wash'],$recordIds['car-wash'],'ready');
$service->transition($contexts['car-wash'],$recordIds['car-wash'],'completed');
verticalAssert(($service->operationalLinks($contexts['car-wash'],$recordIds['car-wash'])['booking_status']??'')==='completed','Completed car wash work must complete its shared booking.');
$clinicContext=$contexts['clinic'];
$clinicStaffResource=$resourceBookingEngine->createResource($clinicContext,['resource_type'=>'staff','code'=>'CLINIC-PROVIDER-A','name'=>'Provider A','capacity_units'=>1,'availability_mode'=>'scheduled']);
$clinicStaffProfileId=verticalCreateStaffProfile($clinicContext,$clinicStaffResource,'Provider A');
Database::insert('INSERT INTO staff_skills(tenant_id,product_id,staff_id,skill_key,proficiency) VALUES(?,?,?,?,?)',[$clinicContext->tenantId,$clinicContext->productId,$clinicStaffProfileId,'clinic.general',3]);
Database::insert('INSERT INTO resource_availability_rules(tenant_id,product_id,resource_id,weekday,opens_at,closes_at) VALUES(?,?,?,?,?,?)',[$clinicContext->tenantId,$clinicContext->productId,$clinicStaffResource,5,'08:00:00','20:00:00']);
$clinicCustomerId=$verticalCrm->create($clinicContext,['display_name'=>'Clinic CRM patient','phone'=>'09129990012']);
$clinicBooking=$bookingVerticalEngine->linkWorkflowBooking($clinicContext,$recordIds['clinic'],['code'=>'CLINIC-APPT-001','title'=>'Clinic consultation','starts_at'=>'2027-01-15 09:00:00','ends_at'=>'2027-01-15 09:20:00','idempotency_key'=>'clinic-appointment-001','customer_id'=>$clinicCustomerId,'resources'=>[['resource_id'=>$clinicStaffResource,'capacity_units'=>1]]]);
verticalAssert((int)($clinicBooking['booking_id']??0)>0,'Clinic appointment must link to its provider Staff Resource.');
$bookingVerticalEngine->rescheduleWorkflowRecord($clinicContext,$recordIds['clinic'],['starts_at'=>'2027-01-15 11:00:00','ends_at'=>'2027-01-15 11:20:00']);
$clinicOverlapInput=$products['clinic']['input'];$clinicOverlapInput['code']='CLINIC-OVERLAP-001';$clinicOverlapInput['starts_at']='2027-01-15 11:00:00';$clinicOverlapId=$service->create($clinicContext,$clinicOverlapInput);
verticalExpect(DomainException::class,static function()use($bookingVerticalEngine,$clinicContext,$clinicOverlapId,$clinicStaffResource,$clinicCustomerId):void{
    $bookingVerticalEngine->linkWorkflowBooking($clinicContext,$clinicOverlapId,['code'=>'CLINIC-OVERLAP-BOOK','title'=>'Overlapping clinic visit','starts_at'=>'2027-01-15 11:00:00','ends_at'=>'2027-01-15 11:20:00','idempotency_key'=>'clinic-overlap-book-001','customer_id'=>$clinicCustomerId,'resources'=>[['resource_id'=>$clinicStaffResource,'capacity_units'=>1]]]);
},'Clinic Staff Resource must reject overlapping appointments.');
$service->transition($clinicContext,$recordIds['clinic'],'confirmed');
$service->transition($clinicContext,$recordIds['clinic'],'no_show');
verticalAssert((string)Database::scalar('SELECT status FROM bookings WHERE id=? AND tenant_id=? AND product_id=?',[(int)$clinicBooking['booking_id'],$clinicContext->tenantId,$clinicContext->productId])==='no_show','Clinic no-show must synchronize the shared Booking and release provider capacity.');
verticalExpect(DomainException::class,static function()use($bookingVerticalEngine,$clinicContext,$recordIds):void{
    $bookingVerticalEngine->rescheduleWorkflowRecord($clinicContext,$recordIds['clinic'],['starts_at'=>'2027-01-15 12:00:00','ends_at'=>'2027-01-15 12:20:00']);
},'A clinic appointment marked no-show must not be rescheduled as an active booking.');
$veterinaryContext=$contexts['veterinary'];
$vetStaffResource=$resourceBookingEngine->createResource($veterinaryContext,['resource_type'=>'staff','code'=>'VET-PROVIDER-B','name'=>'Provider B','capacity_units'=>1,'availability_mode'=>'scheduled']);
$vetStaffProfileId=verticalCreateStaffProfile($veterinaryContext,$vetStaffResource,'Provider B');
Database::insert('INSERT INTO staff_skills(tenant_id,product_id,staff_id,skill_key,proficiency) VALUES(?,?,?,?,?)',[$veterinaryContext->tenantId,$veterinaryContext->productId,$vetStaffProfileId,'veterinary.general',3]);
Database::insert('INSERT INTO resource_availability_rules(tenant_id,product_id,resource_id,weekday,opens_at,closes_at) VALUES(?,?,?,?,?,?)',[$veterinaryContext->tenantId,$veterinaryContext->productId,$vetStaffResource,5,'08:00:00','20:00:00']);
$vetCustomerId=$verticalCrm->create($veterinaryContext,['display_name'=>'Veterinary CRM customer','phone'=>'09129990013']);
$vetBooking=$bookingVerticalEngine->linkWorkflowBooking($veterinaryContext,$recordIds['veterinary'],['code'=>'VET-APPT-001','title'=>'Veterinary visit','starts_at'=>'2027-01-15 10:00:00','ends_at'=>'2027-01-15 10:20:00','idempotency_key'=>'vet-appointment-001','customer_id'=>$vetCustomerId,'resources'=>[['resource_id'=>$vetStaffResource,'capacity_units'=>1]]]);
verticalAssert((int)($vetBooking['booking_id']??0)>0,'Veterinary appointment must link to its provider Staff Resource.');
$vetOverlapInput=$products['veterinary']['input'];$vetOverlapInput['code']='VET-OVERLAP-001';$vetOverlapId=$service->create($veterinaryContext,$vetOverlapInput);
verticalExpect(DomainException::class,static function()use($bookingVerticalEngine,$veterinaryContext,$vetOverlapId,$vetStaffResource,$vetCustomerId):void{
    $bookingVerticalEngine->linkWorkflowBooking($veterinaryContext,$vetOverlapId,['code'=>'VET-OVERLAP-BOOK','title'=>'Overlapping vet visit','starts_at'=>'2027-01-15 10:00:00','ends_at'=>'2027-01-15 10:20:00','idempotency_key'=>'vet-overlap-book-001','customer_id'=>$vetCustomerId,'resources'=>[['resource_id'=>$vetStaffResource,'capacity_units'=>1]]]);
},'Veterinary Staff Resource must reject overlapping appointments.');
$service->transition($veterinaryContext,$recordIds['veterinary'],'confirmed');
$service->transition($veterinaryContext,$recordIds['veterinary'],'no_show');
verticalAssert((string)Database::scalar('SELECT status FROM bookings WHERE id=? AND tenant_id=? AND product_id=?',[(int)$vetBooking['booking_id'],$veterinaryContext->tenantId,$veterinaryContext->productId])==='no_show','Veterinary no-show must synchronize the shared Booking and release provider capacity.');
verticalExpect(DomainException::class,static function()use($bookingVerticalEngine,$veterinaryContext,$recordIds):void{
    $bookingVerticalEngine->rescheduleWorkflowRecord($veterinaryContext,$recordIds['veterinary'],['starts_at'=>'2027-01-15 12:00:00','ends_at'=>'2027-01-15 12:20:00']);
},'A veterinary appointment marked no-show must not be rescheduled as an active booking.');
$photoContext=$contexts['photography'];
$photoStudioResource=$resourceBookingEngine->createResource($photoContext,['resource_type'=>'studio','code'=>'PHOTO-STUDIO-01','name'=>'Photo Studio','capacity_units'=>1]);
$photoStaffResource=$resourceBookingEngine->createResource($photoContext,['resource_type'=>'staff','code'=>'PHOTO-STAFF-01','name'=>'Photographer','capacity_units'=>1,'availability_mode'=>'scheduled']);
verticalCreateStaffProfile($photoContext,$photoStaffResource,'Photographer');
Database::insert('INSERT INTO resource_availability_rules(tenant_id,product_id,resource_id,weekday,opens_at,closes_at) VALUES(?,?,?,?,?,?)',[$photoContext->tenantId,$photoContext->productId,$photoStaffResource,5,'08:00:00','20:00:00']);
$photoCustomerId=$verticalCrm->create($photoContext,['display_name'=>'Photography CRM customer','phone'=>'09129990014']);
$photoBooking=$bookingVerticalEngine->linkWorkflowBooking($photoContext,$recordIds['photography'],['customer_id'=>$photoCustomerId,'code'=>'PHOTO-SESSION-001','title'=>'Portrait session','starts_at'=>'2027-01-15 12:00:00','ends_at'=>'2027-01-15 13:00:00','idempotency_key'=>'photo-session-001','resources'=>[['resource_id'=>$photoStudioResource,'capacity_units'=>1],['resource_id'=>$photoStaffResource,'capacity_units'=>1]]]);
verticalAssert((int)($photoBooking['booking_id']??0)>0,'Photography session must reserve both studio and photographer Resources.');
$service->transition($photoContext,$recordIds['photography'],'booked');
$clinicCancelInput=$products['clinic']['input'];$clinicCancelInput['code']='CLINIC-CANCEL-001';$clinicCancelInput['starts_at']='2027-01-15 13:00:00';
$clinicCancelId=$service->create($clinicContext,$clinicCancelInput);
$clinicCancelBooking=$bookingVerticalEngine->linkWorkflowBooking($clinicContext,$clinicCancelId,['code'=>'CLINIC-CANCEL-BOOK','title'=>'Clinic cancellation visit','starts_at'=>'2027-01-15 13:00:00','ends_at'=>'2027-01-15 13:20:00','idempotency_key'=>'clinic-cancel-book-001','customer_id'=>$clinicCustomerId,'resources'=>[['resource_id'=>$clinicStaffResource,'capacity_units'=>1]]]);
$service->transition($clinicContext,$clinicCancelId,'confirmed');
$service->transition($clinicContext,$clinicCancelId,'canceled');
verticalAssert(($service->operationalLinks($clinicContext,$clinicCancelId)['booking_status']??'')==='canceled','Clinic cancellation must release its shared booking.');
$vetCompletionInput=$products['veterinary']['input'];$vetCompletionInput['code']='VET-COMPLETE-001';$vetCompletionInput['starts_at']='2027-01-15 13:00:00';
$vetCompletionId=$service->create($veterinaryContext,$vetCompletionInput);
$vetCompletionBooking=$bookingVerticalEngine->linkWorkflowBooking($veterinaryContext,$vetCompletionId,['code'=>'VET-COMPLETE-BOOK','title'=>'Veterinary completion visit','starts_at'=>'2027-01-15 13:00:00','ends_at'=>'2027-01-15 13:20:00','idempotency_key'=>'vet-complete-book-001','customer_id'=>$vetCustomerId,'resources'=>[['resource_id'=>$vetStaffResource,'capacity_units'=>1]]]);
$service->transition($veterinaryContext,$vetCompletionId,'confirmed');
$service->transition($veterinaryContext,$vetCompletionId,'checked_in');
$service->transition($veterinaryContext,$vetCompletionId,'completed');
verticalAssert(($service->operationalLinks($veterinaryContext,$vetCompletionId)['booking_status']??'')==='completed','Completed veterinary appointments must complete their shared booking.');
$service->transition($contexts['bakery'],$recordIds['bakery'],'ready');
$service->transition($contexts['bakery'],$recordIds['bakery'],'delivered');
verticalAssert(($service->operationalLinks($contexts['bakery'],$recordIds['bakery'])['booking_status']??'')==='completed','Delivered bakery orders must complete their shared booking.');
$materialEngine=new \App\Services\IndustryMaterialConsumptionService();
$floristContext=$contexts['florist'];$floristRecordId=$recordIds['florist'];
$service->update($floristContext,$floristRecordId,['delivery_at'=>'2027-01-16 12:00:00']);
verticalAssert(($service->detail($floristContext,$floristRecordId)['delivery_at']??'')==='2027-01-16 12:00:00','Florist order details must be editable before preparation starts.');
$floristStem=$inventoryBridge->createItem($floristContext,['sku'=>'FLORIST-STEM','name'=>'Cut flower stems','unit'=>'unit']);
$floristWrap=$inventoryBridge->createItem($floristContext,['sku'=>'FLORIST-WRAP','name'=>'Wrapping paper','unit'=>'piece']);
$inventoryBridge->moveStock($floristContext,$floristStem,'purchase','30.000',null,'Florist opening stock',null,null,'florist-material-open-01');
$inventoryBridge->moveStock($floristContext,$floristWrap,'purchase','10.000',null,'Florist packaging opening stock',null,null,'florist-wrap-open-01');
verticalExpect(DomainException::class,static function()use($service,$floristContext,$floristRecordId):void{
    $service->transition($floristContext,$floristRecordId,'preparing');
},'Florist preparation must require an explicit material plan.');
$floristPlan=$materialEngine->saveRecipe($floristContext,'florist',$floristRecordId,[['inventory_item_id'=>$floristStem,'quantity_per_basis'=>'12.000'],['inventory_item_id'=>$floristWrap,'quantity_per_basis'=>'1.000']]);
verticalAssert($floristPlan>0,'Florist material plan must be saved with explicit per-order quantities.');
$materialEngine->saveRecipe($floristContext,'florist',$floristRecordId,[['inventory_item_id'=>$floristStem,'quantity_per_basis'=>'99.000']]);
verticalExpect(DomainException::class,static function()use($service,$floristContext,$floristRecordId):void{
    $service->transition($floristContext,$floristRecordId,'preparing');
},'Insufficient florist materials must reject preparation without partial posting.');
verticalAssert((string)Database::scalar('SELECT status FROM florist_orders WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=0',[$floristRecordId,$floristContext->tenantId,$floristContext->productId])==='confirmed','Failed florist material posting must roll back the workflow transition.');
$materialEngine->saveRecipe($floristContext,'florist',$floristRecordId,[['inventory_item_id'=>$floristStem,'quantity_per_basis'=>'12.000'],['inventory_item_id'=>$floristWrap,'quantity_per_basis'=>'1.000']]);
$service->transition($floristContext,$floristRecordId,'preparing');
$service->transition($floristContext,$floristRecordId,'preparing');
$floristStemBalance=(float)Database::scalar('SELECT quantity_on_hand FROM inventory_items WHERE id=?',[$floristStem]);
$floristWrapBalance=(float)Database::scalar('SELECT quantity_on_hand FROM inventory_items WHERE id=?',[$floristWrap]);
verticalAssert(abs($floristStemBalance-18.0)<0.001&&abs($floristWrapBalance-9.0)<0.001,'Florist recipe must consume per-order quantities once, including on repeated transitions.');
verticalAssert((int)($materialEngine->recipe($floristContext,'florist',$floristRecordId)['consumption']['id']??0)>0,'Florist material consumption must be auditable.');
verticalExpect(DomainException::class,static function()use($materialEngine,$floristContext,$floristRecordId,$floristStem):void{
    $materialEngine->saveRecipe($floristContext,'florist',$floristRecordId,[['inventory_item_id'=>$floristStem,'quantity_per_basis'=>'1.000']]);
},'Consumed florist material plans must be immutable.');
$service->transition($floristContext,$floristRecordId,'ready');
$service->transition($contexts['florist'],$recordIds['florist'],'delivered');
verticalAssert(($service->operationalLinks($contexts['florist'],$recordIds['florist'])['booking_status']??'')==='completed','Delivered florist orders must complete their shared booking.');
$laundryContext=$contexts['laundry'];$laundryRecordId=$recordIds['laundry'];
$service->update($laundryContext,$laundryRecordId,['due_at'=>'2027-01-16 12:00:00']);
verticalAssert(($service->detail($laundryContext,$laundryRecordId)['due_at']??'')==='2027-01-16 12:00:00','Laundry intake details must be editable before washing starts.');
$laundryItemEngine=new \App\Services\LaundryItemService();
verticalExpect(InvalidArgumentException::class,static function()use($laundryItemEngine,$laundryContext,$laundryRecordId):void{
    $laundryItemEngine->addItems($laundryContext,$laundryRecordId,[['label_code'=>'DUPLICATE-LABEL','item_type'=>'shirt'],['label_code'=>'DUPLICATE-LABEL','item_type'=>'jacket']]);
},'Laundry item labels must be unique within one intake request.');
$laundryItems=$laundryItemEngine->addItems($laundryContext,$laundryRecordId,[
    ['label_code'=>'LAUNDRY-ITEM-001','item_type'=>'shirt','color'=>'white','condition_notes'=>'Collar stain'],
    ['label_code'=>'LAUNDRY-ITEM-002','item_type'=>'trousers','color'=>'black'],
    ['label_code'=>'LAUNDRY-ITEM-003','item_type'=>'jacket','color'=>'navy'],
]);
verticalAssert(count($laundryItems)===3,'Laundry intake must register each accepted garment with a unique traceable label.');
foreach($laundryItems as $item)$laundryItemEngine->transitionItem($laundryContext,$laundryRecordId,(int)$item['id'],'sorted');
$laundryChem=$inventoryBridge->createItem($laundryContext,['sku'=>'LAUNDRY-DETERGENT','name'=>'Laundry detergent','unit'=>'liter']);
$inventoryBridge->moveStock($laundryContext,$laundryChem,'purchase','5.000',null,'Laundry detergent opening stock',null,null,'laundry-chem-open-01');
verticalExpect(DomainException::class,static function()use($service,$laundryContext,$laundryRecordId):void{
    $service->transition($laundryContext,$laundryRecordId,'washing');
},'Laundry washing must require an explicit chemical consumption plan.');
$laundryPlan=$materialEngine->saveRecipe($laundryContext,'laundry',$laundryRecordId,[['inventory_item_id'=>$laundryChem,'quantity_per_basis'=>'0.100']]);
verticalAssert($laundryPlan>0,'Laundry material plan must be saved with explicit per-item quantities.');
$service->transition($laundryContext,$laundryRecordId,'washing');
verticalExpect(DomainException::class,static function()use($service,$laundryContext,$laundryRecordId):void{
    $service->transition($laundryContext,$laundryRecordId,'drying');
},'Laundry parent workflow must not advance until every tagged item has completed washing.');
foreach($laundryItems as $item)$laundryItemEngine->transitionItem($laundryContext,$laundryRecordId,(int)$item['id'],'washing');
$service->transition($laundryContext,$laundryRecordId,'washing');
$laundryBalance=(float)Database::scalar('SELECT quantity_on_hand FROM inventory_items WHERE id=?',[$laundryChem]);
verticalAssert(abs($laundryBalance-4.700)<0.001,'Laundry material consumption must multiply the explicit per-item rate by the three accepted garments exactly once.');
verticalAssert((int)($materialEngine->recipe($laundryContext,'laundry',$laundryRecordId)['consumption']['id']??0)>0,'Laundry material consumption must be auditable.');
$service->transition($laundryContext,$laundryRecordId,'drying');
foreach($laundryItems as $item)$laundryItemEngine->transitionItem($laundryContext,$laundryRecordId,(int)$item['id'],'drying');
$service->transition($laundryContext,$laundryRecordId,'ironing');
foreach($laundryItems as $index=>$item){
    $laundryItemEngine->transitionItem($laundryContext,$laundryRecordId,(int)$item['id'],'ironing');
    $laundryItemEngine->transitionItem($laundryContext,$laundryRecordId,(int)$item['id'],'quality_check');
    if($index===0){
        $laundryItemEngine->transitionItem($laundryContext,$laundryRecordId,(int)$item['id'],'quality_failed');
        $laundryItemEngine->transitionItem($laundryContext,$laundryRecordId,(int)$item['id'],'ironing');
        $laundryItemEngine->transitionItem($laundryContext,$laundryRecordId,(int)$item['id'],'quality_check');
    }
    $laundryItemEngine->transitionItem($laundryContext,$laundryRecordId,(int)$item['id'],'ready');
}
$service->transition($laundryContext,$laundryRecordId,'ready');
foreach($laundryItems as $item)$laundryItemEngine->transitionItem($laundryContext,$laundryRecordId,(int)$item['id'],'delivered');
$service->transition($laundryContext,$laundryRecordId,'delivered');
verticalAssert(($service->operationalLinks($contexts['laundry'],$recordIds['laundry'])['booking_status']??'')==='completed','Delivered laundry orders must complete their shared booking.');
$service->transition($contexts['photography'],$recordIds['photography'],'shooting');
$service->transition($contexts['photography'],$recordIds['photography'],'editing');
$service->transition($contexts['photography'],$recordIds['photography'],'review');
$service->transition($contexts['photography'],$recordIds['photography'],'delivered');
verticalAssert(($service->operationalLinks($contexts['photography'],$recordIds['photography'])['booking_status']??'')==='completed','Delivered photography projects must complete their shared booking.');
$photoArchiveInput=$products['photography']['input'];
$photoArchiveInput['code']='PHOTO-ARCHIVE-ACTIVE';
$photoArchiveInput['package_id']=(int)Database::scalar('SELECT package_id FROM photography_projects WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=0',[$recordIds['photography'],$photoContext->tenantId,$photoContext->productId]);
$photoArchiveInput['package_name']='Portrait';
$photoArchiveInput['session_at']='2027-01-15 14:00:00';
$photoArchiveId=$service->create($photoContext,$photoArchiveInput);
$photoArchiveCustomerId=$verticalCrm->create($photoContext,['display_name'=>'Photography Archive Customer','phone'=>'09129990015']);
$photoArchiveBooking=$bookingVerticalEngine->linkWorkflowBooking($photoContext,$photoArchiveId,['customer_id'=>$photoArchiveCustomerId,'code'=>'PHOTO-ARCHIVE-BOOK','title'=>'Portrait session to archive','starts_at'=>'2027-01-15 14:00:00','ends_at'=>'2027-01-15 15:00:00','idempotency_key'=>'photo-archive-book-01','resources'=>[['resource_id'=>$photoStudioResource,'capacity_units'=>1],['resource_id'=>$photoStaffResource,'capacity_units'=>1]]]);
$service->transition($photoContext,$photoArchiveId,'booked');
$service->transition($photoContext,$photoArchiveId,'archived');
verticalAssert((string)Database::scalar('SELECT status FROM bookings WHERE id=? AND tenant_id=? AND product_id=?',[(int)$photoArchiveBooking['booking_id'],$photoContext->tenantId,$photoContext->productId])==='canceled','Archiving an active photography project must cancel and release its shared Resource booking.');
$service->transition($contexts['service-company'],$recordIds['service-company'],'assigned');
$service->transition($contexts['service-company'],$recordIds['service-company'],'in_progress');
$service->transition($contexts['service-company'],$recordIds['service-company'],'completed');
verticalAssert(($service->operationalLinks($contexts['service-company'],$recordIds['service-company'])['booking_status']??'')==='completed','Completed field service work must complete its shared booking.');

// A tenant-wide contractor can be dispatched to one branch; an overlapping second-branch assignment must be rejected.
$workforceEngine=new StaffWorkforceService();
$crossBranchStaffId=$workforceEngine->createProfile($contexts['service-company'],[
    'display_name'=>'Cross-branch field technician','job_title'=>'Field technician','employment_type'=>'contractor',
]);
$workforceEngine->addShift($contexts['service-company'],$crossBranchStaffId,5,'09:00','17:00');
$dispatchBranchOne=(new BranchService())->create($contexts['service-company']->tenantId,'Dispatch Branch One','dispatch-branch-one');
$dispatchBranchTwo=(new BranchService())->create($contexts['service-company']->tenantId,'Dispatch Branch Two','dispatch-branch-two');
$dispatchContextOne=TenantContext::resolve($ownerId,$contexts['service-company']->tenantId,$dispatchBranchOne,$contexts['service-company']->productId);
$dispatchContextTwo=TenantContext::resolve($ownerId,$contexts['service-company']->tenantId,$dispatchBranchTwo,$contexts['service-company']->productId);
$dispatchRecordOne=$service->create($dispatchContextOne,['code'=>'DISPATCHBRANCHONE','customer_name'=>'Branch One Customer','service_type'=>'Installation','service_location'=>'Branch One']);
$dispatchRecordTwo=$service->create($dispatchContextTwo,['code'=>'DISPATCHBRANCHTWO','customer_name'=>'Branch Two Customer','service_type'=>'Installation','service_location'=>'Branch Two']);
$dispatchCustomerOne=$verticalCrm->create($dispatchContextOne,['display_name'=>'Branch One CRM Customer','phone'=>'09129990021']);
$dispatchCustomerTwo=$verticalCrm->create($dispatchContextTwo,['display_name'=>'Branch Two CRM Customer','phone'=>'09129990022']);
$dispatchLinks=$service->linkOperationalReferences($dispatchContextOne,$dispatchRecordOne,[
    'customer_id'=>$dispatchCustomerOne,'staff_id'=>$crossBranchStaffId,
    'starts_at'=>'2027-01-15 10:00:00','ends_at'=>'2027-01-15 12:00:00',
]);
verticalAssert((int)($dispatchLinks['staff_assignment_id']??0)>0&&($dispatchLinks['booking_status']??'')==='confirmed','Tenant-wide workforce profile must be dispatchable to a permitted child branch.');
verticalExpect(DomainException::class,static function()use($service,$dispatchContextTwo,$dispatchRecordTwo,$dispatchCustomerTwo,$crossBranchStaffId):void{
    $service->linkOperationalReferences($dispatchContextTwo,$dispatchRecordTwo,[
        'customer_id'=>$dispatchCustomerTwo,'staff_id'=>$crossBranchStaffId,
        'starts_at'=>'2027-01-15 10:30:00','ends_at'=>'2027-01-15 11:30:00',
    ]);
},'Shared staff resource must not be double-booked across branches.');
verticalAssert((int)Database::scalar("SELECT COUNT(*) FROM staff_assignments WHERE tenant_id=? AND product_id=? AND staff_id=? AND status='assigned'",[$contexts['service-company']->tenantId,$contexts['service-company']->productId,$crossBranchStaffId])===1,'Cross-branch dispatch must preserve one active assignment after a conflicting request.');


// Event venue reservations require explicit duration, capacity and a real space Resource.
$venueContext=$contexts['event-venue'];
$venueResourceId=$resourceBookingEngine->createResource($venueContext,['resource_type'=>'event-space','code'=>'HALL-A','name'=>'Hall A','capacity_units'=>100]);
$venueCustomerId=$verticalCrm->create($venueContext,['display_name'=>'Event venue CRM customer','phone'=>'09129990011']);
$venueBooking=$bookingVerticalEngine->linkWorkflowBooking($venueContext,$recordIds['event-venue'],[
    'code'=>'EVENT-SPACE-BOOK-001','title'=>'Wedding Hall Reservation',
    'starts_at'=>'2027-01-15 18:00:00','ends_at'=>'2027-01-15 23:00:00',
    'idempotency_key'=>'event-venue-booking-001','customer_id'=>$venueCustomerId,
    'resources'=>[['resource_id'=>$venueResourceId,'capacity_units'=>100]],
]);
verticalAssert((int)($venueBooking['booking_id']??0)>0&&($venueBooking['booking_status']??'')==='confirmed','Event venue must reserve its actual space and all guest capacity.');
$service->transition($venueContext,$recordIds['event-venue'],'reserved');
$venueConflict=$products['event-venue']['input'];$venueConflict['code']='VERT-VENUE-CONFLICT';
$venueId=$service->create($venueContext,$venueConflict);$service->transition($venueContext,$venueId,'quoted');
verticalExpect(DomainException::class,static function()use($bookingVerticalEngine,$venueContext,$venueId,$venueResourceId,$venueCustomerId):void{
    $bookingVerticalEngine->linkWorkflowBooking($venueContext,$venueId,['code'=>'EVENT-SPACE-BOOK-002','title'=>'Conflicting event','starts_at'=>'2027-01-15 18:00:00','ends_at'=>'2027-01-15 23:00:00','idempotency_key'=>'event-venue-booking-002','customer_id'=>$venueCustomerId,'resources'=>[['resource_id'=>$venueResourceId,'capacity_units'=>100]]]);
},'Event space Resource must reject overlapping reservations.');

$gymContext=$contexts['gym'];
$otherTenant=$tenantService->create($ownerId,'Phase 4 Gym Isolation','phase4-gym-isolation','gym');
$tenantService->setStatus($otherTenant,'active',$ownerId);
$subscriptionService->start($otherTenant,$planIds['gym'],'monthly',$ownerId);
$otherContext=TenantContext::resolve($ownerId,$otherTenant,0,(int)Database::scalar("SELECT id FROM saas_products WHERE slug='gym-management'"));
$otherTenantResource=$resourceBookingEngine->createResource($otherContext,['resource_type'=>'test-room','code'=>'OTHER-ROOM-01','name'=>'Other tenant room','capacity_units'=>1]);
verticalExpect(DomainException::class,static function()use($service,$hotelContext,$recordIds,$otherTenantResource):void{
    $service->linkBooking($hotelContext,$recordIds['hotel'],[
        'code'=>'HOTEL-CROSS-TENANT','title'=>'Invalid cross tenant room',
        'starts_at'=>'2027-01-15 14:00:00','ends_at'=>'2027-01-17 12:00:00',
        'idempotency_key'=>'hotel-cross-tenant-01',
        'resources'=>[['resource_id'=>$otherTenantResource,'capacity_units'=>1]],
    ]);
},'Reservation verticals must not link Resources from another tenant or product.');
verticalExpect(DomainException::class,static function()use($service,$otherContext,$recordIds):void{
    $service->transition($otherContext,$recordIds['gym'],'active');
},'A workflow record must not cross tenant boundaries.');
verticalExpect(DomainException::class,static function()use($domainEngine,$otherContext,$gymSession):void{$domainEngine->detail($otherContext,'gym','gym-class-session',(int)$gymSession['id']);},'Domain sub-workflows must not cross tenant boundaries.');

verticalExpect(DomainException::class,static function()use($service,$branchContext,$recordIds):void{
    $service->transition($branchContext,$recordIds['gym'],'active');
},'A branch-scoped context must not access a branch-zero workflow record.');

$crmEngine=new CustomerCRMService();
$workforceEngine=new StaffWorkforceService();
$cleaningContext=$contexts['cleaning'];
$cleaningCustomerId=$crmEngine->create($cleaningContext,['display_name'=>'Cleaning CRM Contact','phone'=>'09129990001']);
$cleaningStaffId=$workforceEngine->createProfile($cleaningContext,['user_id'=>$ownerId,'display_name'=>'Cleaning Field Staff','job_title'=>'Field technician','employment_type'=>'employee']);
$workforceEngine->addShift($cleaningContext,$cleaningStaffId,(int)(new DateTimeImmutable('2027-01-15'))->format('N'),'09:00:00','17:00:00');
$links=$service->linkOperationalReferences($cleaningContext,$recordIds['cleaning'],[
    'customer_id'=>$cleaningCustomerId,'staff_id'=>$cleaningStaffId,
    'starts_at'=>'2027-01-15 12:00:00','ends_at'=>'2027-01-15 13:00:00',
]);
verticalAssert((int)($links['customer_profile_id']??0)===$cleaningCustomerId&&(int)($links['staff_profile_id']??0)===$cleaningStaffId&&(int)($links['booking_id']??0)>0,'Vertical workflow records must link to CRM customers and availability-backed staff assignments.');
verticalAssert(($links['booking_status']??'')==='confirmed','A vertical staff assignment must be represented by a confirmed shared booking.');
$service->transition($cleaningContext,$recordIds['cleaning'],'assigned');
$service->transition($cleaningContext,$recordIds['cleaning'],'in_progress');
$service->transition($cleaningContext,$recordIds['cleaning'],'completed');
$completedLinks=$service->operationalLinks($cleaningContext,$recordIds['cleaning']);
$assignmentStatus=(string)Database::scalar('SELECT status FROM staff_assignments WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=0',[(int)$completedLinks['staff_assignment_id'],$cleaningContext->tenantId,$cleaningContext->productId]);
verticalAssert(($completedLinks['booking_status']??'')==='completed'&&$assignmentStatus==='completed','Completing a linked vertical work item must complete its shared Booking and Staff assignment atomically.');
$otherCustomerId=$crmEngine->create($otherContext,['display_name'=>'Other tenant customer','phone'=>'09129990002']);
verticalExpect(DomainException::class,static function()use($service,$cleaningContext,$recordIds,$otherCustomerId):void{
    $service->linkOperationalReferences($cleaningContext,$recordIds['cleaning'],['customer_id'=>$otherCustomerId]);
},'Vertical CRM links must reject customers from another tenant.');
verticalExpect(DomainException::class,static function()use($service,$branchContext,$recordIds):void{
    $service->operationalLinks($branchContext,$recordIds['gym']);
},'Vertical CRM/workforce links must respect branch scope.');

// Prove backend permission enforcement, not only the happy-path owner permission.
$ownerRoleId=(int)Database::scalar("SELECT id FROM roles WHERE tenant_id IS NULL AND slug='owner' LIMIT 1");
$managePermissionId=(int)Database::scalar("SELECT id FROM permissions WHERE slug='industry.gym.manage' LIMIT 1");
verticalAssert($ownerRoleId>0&&$managePermissionId>0,'Vertical owner permission fixtures are missing.');
Database::run('DELETE FROM role_permissions WHERE role_id=? AND permission_id=?',[$ownerRoleId,$managePermissionId]);
verticalExpect(DomainException::class,static function()use($service,$gymContext):void{
    $service->create($gymContext,['code'=>'DENIED-GYM','member_name'=>'Denied','plan_name'=>'Monthly','starts_at'=>'2027-01-01','ends_at'=>'2027-01-31']);
},'A declared module permission must still be enforced by tenant role authorization.');
Database::run('INSERT IGNORE INTO role_permissions(role_id,permission_id) VALUES(?,?)',[$ownerRoleId,$managePermissionId]);

// A separate tenant with an explicit negative entitlement must not use the vertical.
$deniedTenant=$tenantService->create($ownerId,'Phase 4 Gym No Entitlement','phase4-gym-no-entitlement','gym');
$tenantService->setStatus($deniedTenant,'active',$ownerId);
$deniedPlan=$planService->save(null,$gymContext->productId,'phase4-gym-no-entitlement','Gym without vertical entitlement','Disposable denied plan',1000,10000);
$deniedEntitlements=[];
foreach(Database::all('SELECT DISTINCT ic.entitlement_key FROM product_modules pm JOIN module_capabilities mc ON mc.module_id=pm.module_id JOIN industry_capabilities ic ON ic.id=mc.capability_id WHERE pm.product_id=? AND pm.is_enabled=1 AND ic.entitlement_key IS NOT NULL',[$gymContext->productId]) as $capability){$deniedEntitlements[(string)$capability['entitlement_key']]=true;}
$deniedEntitlements['gym.operations.enabled']=false;
$planService->setEntitlements($deniedPlan,$deniedEntitlements);
$planService->setStatus($deniedPlan,'published');
$subscriptionService->start($deniedTenant,$deniedPlan,'monthly',$ownerId);
$deniedContext=TenantContext::resolve($ownerId,$deniedTenant,0,$gymContext->productId);
verticalExpect(DomainException::class,static function()use($service,$deniedContext):void{
    $service->list($deniedContext);
},'A product subscription without the vertical entitlement must be denied.');

echo "Industry vertical workflow integration tests passed for ".count($products)." industries.\n";
