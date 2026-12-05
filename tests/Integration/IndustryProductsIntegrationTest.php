<?php
declare(strict_types=1);

require dirname(__DIR__,2).'/app/bootstrap.php';
set_exception_handler(static function(Throwable $error):void{fwrite(STDERR,(string)$error.PHP_EOL);exit(1);});

use App\Core\Database;
use App\Core\TenantContext;
use App\Dashboard\DashboardPageService;
use App\Dashboard\EducationStudentCreateFormHandler;
use App\Dashboard\DashboardFormCatalog;
use App\Dashboard\DashboardFormActionService;
use App\Dashboard\DashboardDataProviderRegistry;
use App\Dashboard\DashboardDataQuery;
use App\Dashboard\DashboardWidgetProviderRegistry;
use App\Models\Tenant;
use App\Models\Menu;
use App\Services\BranchService;
use App\Services\EducationService;
use App\Services\HospitalityService;
use App\Services\InventoryService;
use App\Services\InventoryEngineService;
use App\Services\InventoryProductionService;
use App\Services\InventoryRecipeService;
use App\Services\ResourceBookingService;
use App\Services\CustomerCRMService;
use App\Services\StaffWorkforceService;
use App\Services\NotificationService;
use App\Services\NotificationWorker;
use App\Services\NotificationEventRoutingService;
use App\Services\NotificationTransportAdapter;
use App\Services\WorkflowReportingService;
use App\Services\SecureDocumentService;
use App\Services\PlanService;
use App\Services\RegistryService;
use App\Services\RestaurantService;
use App\Services\SalonService;
use App\Services\SubscriptionService;
use App\Services\TenantService;
use App\Services\MenuProductService;
use App\Services\OrderService;

function phase4Assert(bool $condition,string $message):void
{
    if(!$condition)throw new RuntimeException($message);
}
function phase4Expect(string $exception,callable $callback,string $message):void
{
    try{$callback();}catch(Throwable $error){if($error instanceof $exception)return;throw $error;}
    throw new RuntimeException($message);
}

function phase4ConcurrentRace(string $action,TenantContext $context,int $targetId,?string $startsAt=null,?string $endsAt=null,?int $secondaryId=null): array
{
    if(!function_exists('proc_open'))throw new RuntimeException('proc_open is required for independent-connection concurrency tests.');
    Database::pdo()->exec("CREATE TABLE IF NOT EXISTS test_inventory_concurrency_barriers (barrier_id VARCHAR(64) NOT NULL PRIMARY KEY,released TINYINT(1) NOT NULL DEFAULT 0) ENGINE=InnoDB");
    Database::pdo()->exec("CREATE TABLE IF NOT EXISTS test_inventory_concurrency_workers (barrier_id VARCHAR(64) NOT NULL,worker_key VARCHAR(100) NOT NULL,PRIMARY KEY(barrier_id,worker_key)) ENGINE=InnoDB");
    $barrier=bin2hex(random_bytes(12));
    Database::run('INSERT INTO test_inventory_concurrency_barriers(barrier_id,released) VALUES(?,0)',[$barrier]);
    $processes=[];
    for($i=1;$i<=4;$i++) {
        $key='race-'.$barrier.'-'.$i;
        $command=[PHP_BINARY,__DIR__.'/InventoryConcurrencyWorker.php',$action,(string)$context->tenantId,(string)$context->productId,(string)$context->userId,(string)$context->branchId,(string)$targetId,$barrier,$key];
        if($action==='booking') {
            $command[]=(string)$startsAt;$command[]=(string)$endsAt;$command[]='RACE-'.strtoupper(substr($barrier,0,12)).'-'.$i;
        }
        if($action==='order') {
            if($secondaryId===null||$secondaryId<1)throw new InvalidArgumentException('Order concurrency requires a catalog product ID.');
            $command[]=(string)$secondaryId;
            $command[]='order-idempotency-'.$barrier;
        }
        $pipes=[];
        $process=proc_open($command,[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,__DIR__);
        if(!is_resource($process))throw new RuntimeException('Could not start concurrency worker.');
        fclose($pipes[0]);
        $processes[]=['process'=>$process,'pipes'=>$pipes];
    }
    $deadline=microtime(true)+15;
    do {
        $started=(int)Database::scalar('SELECT COUNT(*) FROM test_inventory_concurrency_workers WHERE barrier_id=?',[$barrier]);
        if($started===4)break;
        usleep(10000);
    } while(microtime(true)<$deadline);
    Database::run('UPDATE test_inventory_concurrency_barriers SET released=1 WHERE barrier_id=?',[$barrier]);
    $results=[];
    foreach($processes as $entry) {
        $stdout=stream_get_contents($entry['pipes'][1]);$stderr=stream_get_contents($entry['pipes'][2]);
        fclose($entry['pipes'][1]);fclose($entry['pipes'][2]);
        $code=proc_close($entry['process']);
        $results[]=['exit'=>$code,'stdout'=>$stdout,'stderr'=>$stderr];
    }
    Database::run('DELETE FROM test_inventory_concurrency_workers WHERE barrier_id=?',[$barrier]);
    Database::run('DELETE FROM test_inventory_concurrency_barriers WHERE barrier_id=?',[$barrier]);
    if($started!==4)throw new RuntimeException('All four independent concurrency workers did not reach the synchronized start barrier.');
    $exits=array_column($results,'exit');sort($exits);
    $expectedExits=$action==='order'?[0,0,0,0]:[0,10,10,10];
    if($exits!==$expectedExits)throw new RuntimeException('Unexpected independent-worker concurrency outcome: '.json_encode($results));
    return $results;
}

$ownerId=(int)Database::scalar("SELECT id FROM users WHERE email='owner@monochi.ir' LIMIT 1");
phase4Assert($ownerId>0,'Canonical owner fixture is missing.');

$registry=new RegistryService();
// New tenant creation must resolve an industry and create product-owned menus.
$probeSlug='phase43-probe-'.bin2hex(random_bytes(5));
$probeTenantId=(new Tenant())->create([
    'name'=>'Phase 4.3 registration probe','slug'=>$probeSlug,'category'=>'restaurant','status'=>'active'
]);
$probeIndustryId=(int)Database::scalar('SELECT industry_id FROM tenants WHERE id=?',[$probeTenantId]);
phase4Assert($probeIndustryId===(int)Database::scalar("SELECT id FROM industries WHERE slug='restaurant'"),'New tenants must receive an explicit industry registry reference.');
$probeProductId=(int)Database::scalar("SELECT id FROM saas_products WHERE industry_id=? AND status<>'disabled' ORDER BY sort_order,id LIMIT 1",[$probeIndustryId]);
phase4Assert($probeProductId>0,'A registered industry must expose a non-disabled SaaS Product.');
$probeMenuId=(new Menu())->createForTenantProduct($probeTenantId,$probeProductId,'Registration ownership probe');
phase4Assert((int)Database::scalar('SELECT saas_product_id FROM menus WHERE id=? AND tenant_id=?',[$probeMenuId,$probeTenantId])===$probeProductId,'New tenant menus must be owned by their SaaS Product.');
Database::run('DELETE FROM menus WHERE id=? AND tenant_id=?',[$probeMenuId,$probeTenantId]);
(new Tenant())->delete($probeTenantId);

$industryIds=[];
foreach(['restaurant','cafe','salon','education'] as $slug){
    $id=(int)Database::scalar('SELECT id FROM industries WHERE slug=?',[$slug]);
    phase4Assert($id>0,'Missing pilot industry: '.$slug);
    $industryIds[$slug]=$id;
    $registry->setStatus('industries',$id,'published');
}

$moduleIds=[];
foreach(['inventory-ledger','restaurant-operations','cafe-operations','salon-operations','education-operations'] as $slug){
    $moduleIds[$slug]=(int)Database::scalar('SELECT id FROM modules WHERE slug=?',[$slug]);
    phase4Assert($moduleIds[$slug]>0,'Missing phase-four module: '.$slug);
}
$registry->setStatus('modules',$moduleIds['inventory-ledger'],'published');
$workflowModuleId=(int)Database::scalar("SELECT id FROM modules WHERE slug='workflow-reporting-engine'");
phase4Assert($workflowModuleId>0,'Shared workflow/reporting module seed is missing.');
$registry->setStatus('modules',$workflowModuleId,'published');
$notificationModuleId=(int)Database::scalar("SELECT id FROM modules WHERE slug='notification-engine'");
phase4Assert($notificationModuleId>0,'Shared notification module seed is missing.');
$registry->setStatus('modules',$notificationModuleId,'published');
$staffModuleId=(int)Database::scalar("SELECT id FROM modules WHERE slug='staff-workforce-engine'");
phase4Assert($staffModuleId>0,'Shared staff workforce module seed is missing.');
$registry->setStatus('modules',$staffModuleId,'published');
$customerModuleId=(int)Database::scalar("SELECT id FROM modules WHERE slug='customer-crm-engine'");
phase4Assert($customerModuleId>0,'Shared customer CRM module seed is missing.');
$registry->setStatus('modules',$customerModuleId,'published');
$secureDocumentModuleId=(int)Database::scalar("SELECT id FROM modules WHERE slug='secure-document-engine'");
phase4Assert($secureDocumentModuleId>0,'Shared secure-document module seed is missing.');
$registry->setStatus('modules',$secureDocumentModuleId,'published');
$resourceModuleId=(int)Database::scalar("SELECT id FROM modules WHERE slug='resource-booking-engine'");
phase4Assert($resourceModuleId>0,'Shared resource-booking module seed is missing.');
$registry->setStatus('modules',$resourceModuleId,'published');
foreach(['restaurant-operations','cafe-operations','salon-operations','education-operations'] as $slug){
    $registry->setStatus('modules',$moduleIds[$slug],'published');
}

$productSlugs=[
    'restaurant'=>'restaurant-management',
    'cafe'=>'cafe-management',
    'salon'=>'salon-management',
    'education'=>'education-management',
];
$productIds=[];
foreach($productSlugs as $industry=>$slug){
    $productIds[$industry]=(int)Database::scalar('SELECT id FROM saas_products WHERE slug=?',[$slug]);
    phase4Assert($productIds[$industry]>0,'Missing pilot product: '.$slug);
    $registry->setStatus('products',$productIds[$industry],'published');
}

$tenantService=new TenantService();
$planService=new PlanService();
$subscriptionService=new SubscriptionService();
$tenantIds=[];
$contexts=[];
foreach($productIds as $industry=>$productId){
    $slug='phase-four-'.$industry.'-'.substr(hash('sha256',$industry.'-phase4-ci'),0,8);
    $tenantId=$tenantService->create($ownerId,'Phase Four '.ucfirst($industry),$slug,$industry);
    $tenantService->setStatus($tenantId,'active',$ownerId);
    $tenantIds[$industry]=$tenantId;
    $planId=$planService->save(null,$productId,'phase-four-'.$industry,'Phase Four '.$industry,'Disposable CI integration plan',1000,10000);
    $entitlements=match($industry){
        'restaurant'=>['restaurant.operations.enabled'=>true],
        'cafe'=>['cafe.operations.enabled'=>true,'inventory.enabled'=>true],
        'salon'=>['salon.operations.enabled'=>true],
        'education'=>['education.operations.enabled'=>true],
    };
    if($industry==='restaurant')$entitlements['inventory.enabled']=true;
    if($industry==='salon')$entitlements['secure_documents.enabled']=true;
    foreach(Database::all('SELECT DISTINCT ic.entitlement_key FROM industry_capabilities ic WHERE ic.industry_id=? AND ic.entitlement_key IS NOT NULL',[$industryIds[$industry]]) as $capability){$entitlements[(string)$capability['entitlement_key']]=true;}
    foreach(Database::all('SELECT DISTINCT feature_key FROM module_entitlements WHERE is_required=1',[]) as $required){$entitlements[(string)$required['feature_key']]=true;}
    $planService->setEntitlements($planId,$entitlements);
    $planService->setStatus($planId,'published');
    $subscriptionService->start($tenantId,$planId,'monthly',$ownerId);
    $contexts[$industry]=TenantContext::resolve($ownerId,$tenantId,0,$productId);
}

$dashboardService=new DashboardPageService();
$restaurantDashboard=$dashboardService->resolve('restaurant-management','/',$contexts['restaurant']);
phase4Assert(
    $restaurantDashboard['state']==='ready'
        && ($restaurantDashboard['page']['id']??'')==='overview'
        && count($restaurantDashboard['widgets']??[])>=1,
    'Authenticated Dashboard Page Service must resolve the restaurant manifest and its registered widgets.'
);
phase4Expect(DomainException::class,static function()use($dashboardService,$contexts):void{
    $dashboardService->resolve('salon-management','/',$contexts['restaurant']);
},'Dashboard Page Service must reject a product slug that does not match the authorized product context.');
$salonAppointmentsPage=$dashboardService->resolveById('salon-management','appointments',$contexts['salon']);
phase4Assert(
    $salonAppointmentsPage['state']==='ready'
        && ($salonAppointmentsPage['page']['id']??'')==='appointments'
        && count($salonAppointmentsPage['widgets']??[])===1,
    'Dashboard Page Service must resolve non-home pages only when their manifest page id is authorized.'
);
$missingDashboardPage=$dashboardService->resolveById('salon-management','not-a-page',$contexts['salon']);
phase4Assert($missingDashboardPage['state']==='not_found','Dashboard Page Service must reject page ids absent from the authorized manifest.');

$inventory=new InventoryService();
$itemId=$inventory->createItem($contexts['restaurant'],[
    'sku'=>'COFFEE-BEAN','name'=>'Coffee beans','unit'=>'kg','reorder_level'=>'2.000','unit_cost'=>'12.50'
]);
$inventoryItemId=$itemId;
$purchaseMovement=$inventory->moveStock($contexts['restaurant'],$itemId,'purchase','10.000','12.50','Opening stock',null,null,'stock-move-0001');
$purchaseReplay=$inventory->moveStock($contexts['restaurant'],$itemId,'purchase','10.000','12.50','Opening stock',null,null,'stock-move-0001');
phase4Assert(($purchaseReplay['idempotent_replay']??false)===true,'Stock movement idempotency must prevent duplicate posting.');
$inventory->moveStock($contexts['restaurant'],$itemId,'consumption','3.000',null,'Recipe usage',null,null,'stock-move-0002');
$items=$inventory->items($contexts['restaurant']);
$stock=(float)($items[0]['quantity_on_hand']??-1);
phase4Assert(abs($stock-7.0)<0.001,'Inventory ledger must maintain the correct stock balance.');
$inventoryEngineForConversion=new InventoryEngineService();
$inventoryEngineForConversion->setUnitConversion($contexts['restaurant'],$itemId,'kg','g','1000');
$converted=$inventoryEngineForConversion->convertQuantity($contexts['restaurant'],$itemId,'kg','g','2.500');
phase4Assert(abs((float)$converted['quantity']-2500.0)<0.001,'Item-specific unit conversion must use the configured factor.');

$outputItemId=$inventory->createItem($contexts['restaurant'],['sku'=>'ROASTED-COFFEE','name'=>'Roasted coffee packs','unit'=>'pack','unit_cost'=>'0.00']);
$production=new InventoryProductionService();
$productionRecipeId=$production->saveRecipe($contexts['restaurant'],['code'=>'ROAST-COFFEE','name'=>'Roasted coffee pack production','output_item_id'=>$outputItemId,'output_quantity'=>'1.000','lines'=>[['inventory_item_id'=>$itemId,'quantity_per_batch'=>'1.000']]]);
$productionResult=$production->produce($contexts['restaurant'],$productionRecipeId,'2.000','BATCH-ROAST-001','production-batch-0001');
phase4Assert(($productionResult['idempotent_replay']??true)===false&&abs((float)$inventory->items($contexts['restaurant'])[0]['quantity_on_hand']-5.0)<0.001,'Production batch must consume component inventory atomically.');
$productionOutput=(float)Database::scalar('SELECT quantity_on_hand FROM inventory_items WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=0',[$outputItemId,$tenantIds['restaurant'],$productIds['restaurant']]);

$productionBatch=$production->batch($contexts['restaurant'],(int)$productionResult['batch_id']);
phase4Assert(count($productionBatch['lines'])===2&&count(array_filter($productionBatch['lines'],static fn(array $line):bool=>$line['movement_type']==='consumption'))===1,'Production batch must preserve an immutable component/output snapshot.');
phase4Assert($inventory->reconcileItem($contexts['restaurant'],$itemId)['balanced']===true&&$inventory->reconcileItem($contexts['restaurant'],$outputItemId)['balanced']===true,'Production ledger entries must reconcile for inputs and finished goods.');

phase4Assert(abs($productionOutput-2.0)<0.001,'Production batch must add finished output stock.');
$productionReplay=$production->produce($contexts['restaurant'],$productionRecipeId,'2.000','BATCH-ROAST-001','production-batch-0001');
phase4Assert(($productionReplay['idempotent_replay']??false)===true&&abs((float)Database::scalar('SELECT quantity_on_hand FROM inventory_items WHERE id=?',[$outputItemId])-2.0)<0.001,'Production batch idempotency must prevent duplicate component consumption and output.');

// Four independent workers compete to consume the same single component unit.
// The test proves production batches cannot over-consume shared ingredients.
$productionRaceComponentId=$inventory->createItem($contexts['restaurant'],['sku'=>'RACE-PRODUCTION-COMPONENT','name'=>'Concurrent production component','unit'=>'unit']);
$productionRaceOutputId=$inventory->createItem($contexts['restaurant'],['sku'=>'RACE-PRODUCTION-OUTPUT','name'=>'Concurrent production output','unit'=>'unit']);
$inventory->moveStock($contexts['restaurant'],$productionRaceComponentId,'purchase','1.000',null,'Concurrent production opening stock',null,null,'race-production-open-01');
$productionRaceRecipeId=$production->saveRecipe($contexts['restaurant'],[
    'code'=>'RACE-PRODUCTION-RECIPE','name'=>'Concurrent production recipe',
    'output_item_id'=>$productionRaceOutputId,'output_quantity'=>'1.000',
    'lines'=>[['inventory_item_id'=>$productionRaceComponentId,'quantity_per_batch'=>'1.000']],
]);
phase4ConcurrentRace('production',$contexts['restaurant'],$productionRaceRecipeId);
$productionRaceComponentBalance=(float)Database::scalar('SELECT quantity_on_hand FROM inventory_items WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=0',[$productionRaceComponentId,$tenantIds['restaurant'],$productIds['restaurant']]);
$productionRaceOutputBalance=(float)Database::scalar('SELECT quantity_on_hand FROM inventory_items WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=0',[$productionRaceOutputId,$tenantIds['restaurant'],$productIds['restaurant']]);
$productionRaceBatchCount=(int)Database::scalar('SELECT COUNT(*) FROM inventory_production_batches WHERE recipe_id=? AND tenant_id=? AND product_id=? AND branch_id=0',[$productionRaceRecipeId,$tenantIds['restaurant'],$productIds['restaurant']]);
phase4Assert(abs($productionRaceComponentBalance)<0.001&&abs($productionRaceOutputBalance-1.0)<0.001&&$productionRaceBatchCount===1,'Four concurrent production batches must consume one available component and produce exactly one output batch.');
phase4Assert($inventory->reconcileItem($contexts['restaurant'],$productionRaceComponentId)['balanced']===true&&$inventory->reconcileItem($contexts['restaurant'],$productionRaceOutputId)['balanced']===true,'Concurrent production batch ledger movements must reconcile for both components and output.');
$otherContext=$contexts['education'];
phase4Expect(DomainException::class,static function()use($production,$otherContext,$productionRecipeId):void{$production->produce($otherContext,$productionRecipeId,'1.000','BATCH-OTHER-001','production-other-0001');},'Production recipes must not cross tenant/product scope.');

$reconciliation=$inventory->reconcileItem($contexts['restaurant'],$itemId);
phase4Assert($reconciliation['balanced']===true,'Inventory ledger and cached balance must reconcile.');
phase4Expect(DomainException::class,static function()use($inventory,$contexts,$itemId):void{
    $inventory->moveStock($contexts['restaurant'],$itemId,'sale','8.000');
},'Negative stock must be rejected.');
$raceItemId=$inventory->createItem($contexts['restaurant'],['sku'=>'RACE-STOCK','name'=>'Concurrency stock','unit'=>'unit']);
$inventory->moveStock($contexts['restaurant'],$raceItemId,'purchase','1.000',null,'Concurrency fixture',null,null,'race-stock-open-01');
phase4ConcurrentRace('inventory',$contexts['restaurant'],$raceItemId);
$raceBalance=(float)Database::scalar('SELECT quantity_on_hand FROM inventory_items WHERE id=?',[$raceItemId]);
$raceMovements=(int)Database::scalar("SELECT COUNT(*) FROM inventory_movements WHERE item_id=? AND movement_type='consumption'",[$raceItemId]);
phase4Assert(abs($raceBalance)<0.001&&$raceMovements===1,'Two independent concurrent stock consumers must not oversell one available unit.');
$otherRestaurant=$tenantService->create($ownerId,'Phase Four Isolation','phase-four-isolation','restaurant');
$tenantService->setStatus($otherRestaurant,'active',$ownerId);
$subscriptionService->start($otherRestaurant,(int)Database::scalar("SELECT id FROM plans WHERE slug='phase-four-restaurant'"),'monthly',$ownerId);
$otherContext=TenantContext::resolve($ownerId,$otherRestaurant,0,$productIds['restaurant']);
phase4Expect(DomainException::class,static function()use($inventory,$otherContext,$itemId):void{
    $inventory->moveStock($otherContext,$itemId,'consumption','1.000');
},'Inventory item identifiers must not cross tenant boundaries.');

$branchId=(new BranchService())->create($tenantIds['restaurant'],'Branch scoped stock','branch-scoped-stock');
$branchContext=TenantContext::resolve($ownerId,$tenantIds['restaurant'],$branchId,$productIds['restaurant']);
$branchDashboard=$dashboardService->resolve('restaurant-management','/',$branchContext);

// The shared provider registry must execute a real read for the selected
// education branch and reject a mismatched product context.
$educationBranchId=(new BranchService())->create($tenantIds['education'],'Education provider branch','education-provider-branch');
$educationBranchContext=TenantContext::resolve($ownerId,$tenantIds['education'],$educationBranchId,$productIds['education']);
$formCatalog=DashboardFormCatalog::build();
$studentFormDefinition=$formCatalog['definitions']->get('education-management','student-create');
$formActions=new DashboardFormActionService($formCatalog['actions']);
phase4Expect(DomainException::class,static function()use($formActions,$studentFormDefinition,$contexts):void{
    $formActions->create($contexts['education'],$studentFormDefinition,['full_name'=>'Missing branch context']);
},'Forms Engine mutations must require an explicitly selected branch.');
$formCreated=$formActions->create($educationBranchContext,$studentFormDefinition,[
    'student_code'=>'FORM-STU-01','full_name'=>'Forms Engine Student','phone'=>'09123334444','email'=>'forms@example.test'
]);
$formStudentId=(int)($formCreated['record']['id']??0);
phase4Assert(($formCreated['state']??'')==='created'&&$formStudentId>0,'Forms Engine must dispatch create through the registered Education domain adapter.');
$formUpdated=$formActions->update($educationBranchContext,$studentFormDefinition,$formStudentId,[
    'student_code'=>'FORM-STU-01','full_name'=>'Forms Engine Student Updated','phone'=>'09123334445','email'=>'forms@example.test'
]);
phase4Assert(($formUpdated['state']??'')==='updated'&&(string)Database::scalar('SELECT full_name FROM education_students WHERE id=? AND branch_id=?',[$formStudentId,$educationBranchId])==='Forms Engine Student Updated','Forms Engine must dispatch update through the scoped Education domain service.');
$formActions->delete($educationBranchContext,$studentFormDefinition,$formStudentId);
phase4Assert((string)Database::scalar('SELECT status FROM education_students WHERE id=? AND branch_id=?',[$formStudentId,$educationBranchId])==='archived','Forms Engine delete must map to the Education soft-archive domain operation.');

$educationProviderResult=DashboardDataProviderRegistry::withDefaultProviders()->fetch(
    'education-management',
    $educationBranchContext,
    DashboardDataQuery::fromArray([])
);
phase4Assert(
    $educationProviderResult->state==='ready'
        && (int)($educationProviderResult->meta['branch_id']??0)===$educationBranchId
        && (int)($educationProviderResult->meta['total']??0)===1,
    'Generic Dashboard Data Provider must query only the explicitly selected education branch.'
);
phase4Expect(DomainException::class,static function()use($educationBranchContext):void{
    \App\Dashboard\DashboardDataProviderRegistry::withDefaultProviders()->fetch(
        'cafe-management',
        $educationBranchContext,
        \App\Dashboard\DashboardDataQuery::fromArray([])
    );
},'Dashboard Data Provider must reject a product slug that does not match the authorized TenantContext.');
$branchOptionIds=array_map(static fn(array $branch):int=>(int)$branch['id'],$branchDashboard['branches']??[]);
phase4Assert(
    (int)($branchDashboard['branch_id']??0)===$branchId
        && in_array(0,$branchOptionIds,true)
        && in_array($branchId,$branchOptionIds,true),
    'Dashboard branch options must include the default scope and only accessible active branches while retaining the selected branch.'
);
$branchItem=$inventory->createItem($branchContext,['sku'=>'BRANCH-ITEM','name'=>'Branch item','unit'=>'unit']);
$tenantWideBranchItemCount=(int)Database::scalar('SELECT COUNT(*) FROM inventory_items WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=0',[$branchItem,$tenantIds['restaurant'],$productIds['restaurant']]);
$selectedBranchItemCount=(int)Database::scalar('SELECT COUNT(*) FROM inventory_items WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?',[$branchItem,$tenantIds['restaurant'],$productIds['restaurant'],$branchId]);
phase4Assert($tenantWideBranchItemCount===0,'Branch-specific inventory must not leak into tenant-wide inventory scope.');
phase4Assert($selectedBranchItemCount===1,'Branch-specific inventory must be visible in its own branch.');

$inventoryEngine=new InventoryEngineService();
$unitItem=$inventory->createItem($contexts['restaurant'],['sku'=>'UNIT-CONVERT','name'=>'Unit conversion item','unit'=>'kg']);
$inventoryEngine->setUnitConversion($contexts['restaurant'],$unitItem,'g','kg','0.001');
$inventory->moveStock($contexts['restaurant'],$unitItem,'purchase','1000',null,'Gram receipt',null,null,'unit-conv-key-0001','g');
$unitBalance=(float)Database::scalar('SELECT quantity_on_hand FROM inventory_items WHERE id=?',[$unitItem]);
phase4Assert(abs($unitBalance-1.0)<0.001,'Inventory movement quantities must normalize into the item base unit.');
phase4Assert($inventory->reconcileItem($contexts['restaurant'],$unitItem)['balanced']===true,'Inventory ledger reconciliation must match the cached balance.');
$mainWarehouses=$inventoryEngine->warehouses($contexts['restaurant']);
$branchWarehouses=$inventoryEngine->warehouses($branchContext);
phase4Assert(count($mainWarehouses)===1&&count($branchWarehouses)===1,'Each branch must have its own default warehouse.');
$secondaryWarehouseId=$inventoryEngine->createWarehouse($branchContext,['code'=>'secondary','name'=>'Secondary warehouse']);
$secondaryItemId=$inventory->createItem($branchContext,['sku'=>'COFFEE-BEAN','name'=>'Coffee beans in secondary warehouse','unit'=>'kg','warehouse_id'=>$secondaryWarehouseId]);
phase4Expect(DomainException::class,static function()use($inventory,$contexts,$secondaryWarehouseId):void{
    $inventory->createItem($contexts['restaurant'],['sku'=>'CROSS-SCOPE','name'=>'Invalid cross scope','unit'=>'unit','warehouse_id'=>$secondaryWarehouseId]);
},'An inventory item cannot be attached to another branch warehouse.');
phase4Assert($secondaryItemId>0,'The same SKU must be allowed in a second warehouse within one branch.');
$transferSecondItemId=$inventory->createItem($contexts['restaurant'],['sku'=>'COFFEE-SUGAR','name'=>'Coffee sugar','unit'=>'kg']);
$inventory->moveStock($contexts['restaurant'],$transferSecondItemId,'purchase','4.000',null,'Opening multi-item transfer stock',null,null,'transfer-sugar-open-01');
$reservationId=$inventoryEngine->reserve($contexts['restaurant'],(int)$mainWarehouses[0]['id'],'test_order',9001,'reservation-key-0001',[
    ['item_id'=>$inventoryItemId,'quantity'=>'2.000'],
    ['item_id'=>$transferSecondItemId,'quantity'=>'1.000'],
]);
phase4Expect(DomainException::class,static function()use($inventoryEngine,$contexts,$mainWarehouses,$inventoryItemId):void{
    $inventoryEngine->reserve($contexts['restaurant'],(int)$mainWarehouses[0]['id'],'test_order',9001,'reservation-key-0001',[
        ['item_id'=>$inventoryItemId,'quantity'=>'1.000'],
    ]);
},'Reservation idempotency must reject a replay with changed line quantities.');
phase4Expect(DomainException::class,static function()use($inventory,$contexts,$inventoryItemId):void{
    $inventory->moveStock($contexts['restaurant'],$inventoryItemId,'sale','6.000');
},'Direct stock movements must not consume quantities reserved by open reservations.');
phase4Expect(DomainException::class,static function()use($inventoryEngine,$contexts,$mainWarehouses,$inventoryItemId):void{
    $inventoryEngine->reserve($contexts['restaurant'],(int)$mainWarehouses[0]['id'],'test_order',9002,'reservation-key-0002',[
        ['item_id'=>$inventoryItemId,'quantity'=>'6.000'],
    ]);
},'Reservations must not exceed unreserved available stock.');
$inventoryEngine->releaseReservation($contexts['restaurant'],$reservationId,'test release');
$reservationId2=$inventoryEngine->reserve($contexts['restaurant'],(int)$mainWarehouses[0]['id'],'test_order',9003,'reservation-key-0003',[
    ['item_id'=>$inventoryItemId,'quantity'=>'1.000'],
]);
$inventoryEngine->consumeReservation($contexts['restaurant'],$reservationId2,'test consumption');
$consumedReplay=$inventoryEngine->reserve($contexts['restaurant'],(int)$mainWarehouses[0]['id'],'test_order',9003,'reservation-key-0003',[
    ['item_id'=>$inventoryItemId,'quantity'=>'1.000'],
]);
phase4Assert($consumedReplay===$reservationId2,'A finalized reservation idempotency replay must return the original reservation without reserving stock again.');
$reservationToExpire=$inventoryEngine->reserve($contexts['restaurant'],(int)$mainWarehouses[0]['id'],'test_order',9004,'reservation-key-0004',[
    ['item_id'=>$inventoryItemId,'quantity'=>'1.000'],
],(new DateTimeImmutable('+1 hour'))->format('Y-m-d H:i:s'));
Database::run('UPDATE inventory_reservations SET expires_at=DATE_SUB(NOW(),INTERVAL 1 MINUTE) WHERE id=?',[$reservationToExpire]);
$expiredCount=$inventoryEngine->expireDueReservations($contexts['restaurant']);
$expiredStatus=(string)Database::scalar('SELECT status FROM inventory_reservations WHERE id=?',[$reservationToExpire]);
$expiredReserved=(float)Database::scalar('SELECT reserved_quantity FROM inventory_items WHERE id=?',[$inventoryItemId]);
phase4Assert($expiredCount===1&&$expiredStatus==='expired'&&abs($expiredReserved)<0.001,'Expired reservations must release their reserved quantity exactly once.');
$stockAfterReservation=(float)Database::scalar('SELECT quantity_on_hand FROM inventory_items WHERE id=?',[$inventoryItemId]);
phase4Assert(abs($stockAfterReservation-4.0)<0.001,'Consuming a reservation must decrement physical stock exactly once; observed='.$stockAfterReservation);
$transferId=$inventoryEngine->createTransfer($contexts['restaurant'],$branchId,(int)$mainWarehouses[0]['id'],$secondaryWarehouseId,'P4-TRANSFER-001','transfer-key-0001',[
    ['item_id'=>$inventoryItemId,'quantity'=>'2.000'],
    ['item_id'=>$transferSecondItemId,'quantity'=>'1.000'],
]);
phase4Expect(DomainException::class,static function()use($inventoryEngine,$contexts,$branchId,$mainWarehouses,$branchWarehouses,$inventoryItemId):void{
    $inventoryEngine->createTransfer($contexts['restaurant'],$branchId,(int)$mainWarehouses[0]['id'],(int)$branchWarehouses[0]['id'],'P4-TRANSFER-001','transfer-key-0001',[
        ['item_id'=>$inventoryItemId,'quantity'=>'1.000'],
    ]);
},'Transfer idempotency must reject a replay with changed quantities.');
$inventoryEngine->shipTransfer($contexts['restaurant'],$transferId);
phase4Expect(DomainException::class,static function()use($inventoryEngine,$contexts,$transferId):void{
    $inventoryEngine->shipTransfer($contexts['restaurant'],$transferId);
},'A transfer cannot be shipped twice.');
$inventoryEngine->receiveTransfer($branchContext,$transferId);
$sourceAfterTransfer=(float)Database::scalar('SELECT quantity_on_hand FROM inventory_items WHERE id=?',[$inventoryItemId]);
$destinationAfterTransfer=(float)Database::scalar("SELECT quantity_on_hand FROM inventory_items WHERE tenant_id=? AND product_id=? AND branch_id=? AND warehouse_id=? AND sku='COFFEE-BEAN'",[$tenantIds['restaurant'],$productIds['restaurant'],$branchId,$secondaryWarehouseId]);
$sourceSugarAfterTransfer=(float)Database::scalar('SELECT quantity_on_hand FROM inventory_items WHERE id=?',[$transferSecondItemId]);
$destinationSugarAfterTransfer=(float)Database::scalar("SELECT quantity_on_hand FROM inventory_items WHERE tenant_id=? AND product_id=? AND branch_id=? AND warehouse_id=? AND sku='COFFEE-SUGAR'",[$tenantIds['restaurant'],$productIds['restaurant'],$branchId,$secondaryWarehouseId]);
phase4Assert(abs($sourceAfterTransfer-2.0)<0.001&&abs($destinationAfterTransfer-2.0)<0.001&&abs($sourceSugarAfterTransfer-3.0)<0.001&&abs($destinationSugarAfterTransfer-1.0)<0.001,'Multi-item inter-branch transfer must debit and credit every line exactly once.');
phase4Assert($inventory->reconcileItem($contexts['restaurant'],$transferSecondItemId)['balanced']===true&&$inventory->reconcileItem($branchContext,(int)Database::scalar("SELECT id FROM inventory_items WHERE tenant_id=? AND product_id=? AND branch_id=? AND warehouse_id=? AND sku='COFFEE-SUGAR'",[$tenantIds['restaurant'],$productIds['restaurant'],$branchId,$secondaryWarehouseId]))['balanced']===true,'Both sides of a multi-item transfer must reconcile to the movement ledger.');
phase4Expect(DomainException::class,static function()use($inventoryEngine,$branchContext,$transferId):void{
    $inventoryEngine->receiveTransfer($branchContext,$transferId);
},'A transfer cannot be received twice.');
$raceTransferItemId=$inventory->createItem($contexts['restaurant'],['sku'=>'RACE-TRANSFER-ITEM','name'=>'Concurrent transfer item','unit'=>'unit']);
$inventory->moveStock($contexts['restaurant'],$raceTransferItemId,'purchase','1.000',null,'Concurrent transfer opening stock',null,null,'race-transfer-open-01');
$raceTransferId=$inventoryEngine->createTransfer($contexts['restaurant'],$branchId,(int)$mainWarehouses[0]['id'],$secondaryWarehouseId,'P4-RACE-TRANSFER','race-transfer-key-0001',[
    ['item_id'=>$raceTransferItemId,'quantity'=>'1.000'],
]);
phase4ConcurrentRace('ship-transfer',$contexts['restaurant'],$raceTransferId);
phase4Assert((string)Database::scalar('SELECT status FROM inventory_transfers WHERE id=?',[$raceTransferId])==='shipped','Concurrent transfer shipment must commit exactly once.');
phase4ConcurrentRace('receive-transfer',$branchContext,$raceTransferId);
$raceTransferDestination=(float)Database::scalar('SELECT quantity_on_hand FROM inventory_items WHERE tenant_id=? AND product_id=? AND branch_id=? AND warehouse_id=? AND sku=?',[$tenantIds['restaurant'],$productIds['restaurant'],$branchId,$secondaryWarehouseId,'RACE-TRANSFER-ITEM']);
phase4Assert(abs($raceTransferDestination-1.0)<0.001&&(string)Database::scalar('SELECT status FROM inventory_transfers WHERE id=?',[$raceTransferId])==='received','Concurrent transfer receipt must credit the destination exactly once.');

$supplierId=$inventoryEngine->createSupplier($contexts['restaurant'],['name'=>'Test Supplier','phone'=>'02100000000']);
phase4Assert($supplierId>0,'Inventory supplier must be creatable in product scope.');
$purchaseId=$inventoryEngine->createPurchaseReceipt($contexts['restaurant'],(int)$mainWarehouses[0]['id'],$supplierId,'P4-PURCHASE-001','purchase-key-0001',[
    ['item_id'=>$inventoryItemId,'quantity'=>'3.000','unit_cost'=>'14.50'],
],'CI purchase receipt');
$purchaseReplay=$inventoryEngine->createPurchaseReceipt($contexts['restaurant'],(int)$mainWarehouses[0]['id'],$supplierId,'P4-PURCHASE-001','purchase-key-0001',[
    ['item_id'=>$inventoryItemId,'quantity'=>'3.000','unit_cost'=>'14.50'],
],'CI purchase receipt');
phase4Assert($purchaseReplay===$purchaseId,'Purchase receipt idempotency must return the original draft.');
phase4Expect(DomainException::class,static function()use($inventoryEngine,$contexts,$mainWarehouses,$supplierId,$inventoryItemId):void{
    $inventoryEngine->createPurchaseReceipt($contexts['restaurant'],(int)$mainWarehouses[0]['id'],$supplierId,'P4-PURCHASE-001','purchase-key-0001',[
        ['item_id'=>$inventoryItemId,'quantity'=>'4.000','unit_cost'=>'14.50'],
    ],'CI purchase receipt');
},'Purchase receipt idempotency must reject a replay with changed line quantities.');
$inventoryEngine->receivePurchaseReceipt($contexts['restaurant'],$purchaseId);
$stockAfterPurchase=(float)Database::scalar('SELECT quantity_on_hand FROM inventory_items WHERE id=?',[$inventoryItemId]);
phase4Assert(abs($stockAfterPurchase-5.0)<0.001,'Receiving a purchase receipt must increase stock from its line quantities.');

$returnItemId=$inventory->createItem($contexts['restaurant'],['sku'=>'RETURN-FLOW-ITEM','name'=>'Return flow test item','unit'=>'unit']);
$inventory->moveStock($contexts['restaurant'],$returnItemId,'purchase','10.000',null,'Opening stock for return workflow',null,null,'return-flow-open-0001');
$customerReturnId=$inventoryEngine->createReturn($contexts['restaurant'],(int)$mainWarehouses[0]['id'],'customer_return','P4-CUSTOMER-RETURN','customer-return-key-0001',[
    ['item_id'=>$returnItemId,'quantity'=>'2.000'],
],'Customer returned goods');
phase4Assert($customerReturnId===$inventoryEngine->createReturn($contexts['restaurant'],(int)$mainWarehouses[0]['id'],'customer_return','P4-CUSTOMER-RETURN','customer-return-key-0001',[
    ['item_id'=>$returnItemId,'quantity'=>'2.000'],
],'Customer returned goods'),'Customer return creation must be idempotent.');
phase4Expect(DomainException::class,static function()use($inventoryEngine,$contexts,$mainWarehouses,$returnItemId):void{
    $inventoryEngine->createReturn($contexts['restaurant'],(int)$mainWarehouses[0]['id'],'customer_return','P4-CUSTOMER-RETURN','customer-return-key-0001',[
        ['item_id'=>$returnItemId,'quantity'=>'3.000'],
    ]);
},'Return idempotency must reject changed line quantities.');
$inventoryEngine->postReturn($contexts['restaurant'],$customerReturnId);
phase4Assert(abs((float)Database::scalar('SELECT quantity_on_hand FROM inventory_items WHERE id=?',[$returnItemId])-12.0)<0.001,'Posting a customer return must increase available stock.');
phase4Expect(DomainException::class,static function()use($inventoryEngine,$contexts,$customerReturnId):void{
    $inventoryEngine->postReturn($contexts['restaurant'],$customerReturnId);
},'A posted customer return must not be posted twice.');
$supplierReturnId=$inventoryEngine->createReturn($contexts['restaurant'],(int)$mainWarehouses[0]['id'],'supplier_return','P4-SUPPLIER-RETURN','supplier-return-key-0001',[
    ['item_id'=>$returnItemId,'quantity'=>'2.000'],
],'Return damaged goods to supplier');
$inventoryEngine->postReturn($contexts['restaurant'],$supplierReturnId);
phase4Assert(abs((float)Database::scalar('SELECT quantity_on_hand FROM inventory_items WHERE id=?',[$returnItemId])-10.0)<0.001,'Posting a supplier return must debit physical stock.');
$excessReturnId=$inventoryEngine->createReturn($contexts['restaurant'],(int)$mainWarehouses[0]['id'],'supplier_return','P4-EXCESS-RETURN','excess-return-key-0001',[
    ['item_id'=>$returnItemId,'quantity'=>'99.000'],
]);
phase4Expect(DomainException::class,static function()use($inventoryEngine,$contexts,$excessReturnId):void{
    $inventoryEngine->postReturn($contexts['restaurant'],$excessReturnId);
},'Supplier returns must not consume more than unreserved stock.');
phase4Assert((string)Database::scalar('SELECT status FROM inventory_returns WHERE id=?',[$excessReturnId])==='draft','A failed supplier return must remain an unposted draft.');
$inventoryEngine->cancelReturn($contexts['restaurant'],$excessReturnId);
phase4Assert($inventory->reconcileItem($contexts['restaurant'],$returnItemId)['balanced']===true,'Customer and supplier returns must reconcile to the inventory movement ledger.');

phase4Expect(DomainException::class,static function()use($inventoryEngine,$contexts,$purchaseId):void{
    $inventoryEngine->receivePurchaseReceipt($contexts['restaurant'],$purchaseId);
},'A purchase receipt cannot be received twice.');
$raceReceiptItemId=$inventory->createItem($contexts['restaurant'],['sku'=>'RACE-RECEIPT-ITEM','name'=>'Concurrent receipt item','unit'=>'unit']);
$raceReceiptId=$inventoryEngine->createPurchaseReceipt($contexts['restaurant'],(int)$mainWarehouses[0]['id'],$supplierId,'P4-RACE-RECEIPT','race-receipt-key-0001',[
    ['item_id'=>$raceReceiptItemId,'quantity'=>'1.000','unit_cost'=>'2.00'],
]);
phase4ConcurrentRace('purchase-receipt',$contexts['restaurant'],$raceReceiptId);
$raceReceiptBalance=(float)Database::scalar('SELECT quantity_on_hand FROM inventory_items WHERE id=?',[$raceReceiptItemId]);
$raceReceiptMovements=(int)Database::scalar("SELECT COUNT(*) FROM inventory_movements WHERE item_id=? AND movement_type='purchase'",[$raceReceiptItemId]);
phase4Assert(abs($raceReceiptBalance-1.0)<0.001&&$raceReceiptMovements===1&&(string)Database::scalar('SELECT status FROM inventory_purchase_receipts WHERE id=?',[$raceReceiptId])==='received','Concurrent purchase receipt delivery must post exactly once.');
$expiringReservationId=$inventoryEngine->reserve($contexts['restaurant'],(int)$mainWarehouses[0]['id'],'test_order',9010,'reservation-expire-0001',[
    ['item_id'=>$inventoryItemId,'quantity'=>'2.000'],
],(new DateTimeImmutable('+1 hour'))->format('Y-m-d H:i:s'));
Database::run('UPDATE inventory_reservations SET expires_at=DATE_SUB(NOW(),INTERVAL 1 MINUTE) WHERE id=?',[$expiringReservationId]);
phase4Assert($inventoryEngine->expireDueReservations($contexts['restaurant'],50)===1,'Expired reservations must be swept exactly once.');
$expiredReservation=Database::one('SELECT status FROM inventory_reservations WHERE id=?',[$expiringReservationId]);
$afterExpiry=(float)Database::scalar('SELECT reserved_quantity FROM inventory_items WHERE id=?',[$inventoryItemId]);
phase4Assert(($expiredReservation['status']??'')==='expired'&&abs($afterExpiry)<0.001,'Expiring a reservation must release its reserved stock projection.');
phase4Expect(DomainException::class,static function()use($inventoryEngine,$contexts,$mainWarehouses,$inventoryItemId):void{
    $inventoryEngine->reserve($contexts['restaurant'],(int)$mainWarehouses[0]['id'],'test_order',9010,'reservation-expire-0001',[
        ['item_id'=>$inventoryItemId,'quantity'=>'2.000'],
    ]);
},'An expired reservation idempotency key must not create a new reservation.');

$customerEngine=new CustomerCRMService();
$customerId=$customerEngine->create($contexts['salon'],['display_name'=>'CRM Test Customer','phone'=>'09120000001','email'=>'crm@example.test']);
phase4Assert($customerId>0,'Product-scoped customer profile must be created.');
phase4Assert($customerEngine->canContact($contexts['salon'],$customerId,'sms','marketing')===false,'Marketing contact must be denied by default.');
$customerEngine->setPreference($contexts['salon'],$customerId,'sms','marketing',true,'signed_form');
phase4Assert($customerEngine->canContact($contexts['salon'],$customerId,'sms','marketing')===true,'Explicitly granted marketing consent must be recorded.');
$customerEngine->setPreference($contexts['salon'],$customerId,'sms','marketing',false,'withdrawal');
phase4Assert($customerEngine->canContact($contexts['salon'],$customerId,'sms','marketing')===false,'Revoked marketing consent must block contact.');
phase4Expect(DomainException::class,static function()use($customerEngine,$otherContext,$customerId):void{
    $customerEngine->get($otherContext,$customerId);
},'Customer identifiers must not cross tenant and product boundaries.');


$staffEngine=new StaffWorkforceService();
$staffId=$staffEngine->createProfile($contexts['salon'],['user_id'=>$ownerId,'display_name'=>'Workforce Stylist','job_title'=>'Stylist','employment_type'=>'employee']);
$staffEngine->addSkill($contexts['salon'],$staffId,'hair.styling',4);
$staffStart=(new DateTimeImmutable('+4 days'))->setTime(10,0,0);
$staffEnd=$staffStart->modify('+60 minutes');
$staffEngine->addShift($contexts['salon'],$staffId,(int)$staffStart->format('N'),'09:00:00','17:00:00');

phase4Expect(DomainException::class,static function()use($staffEngine,$contexts,$staffId,$staffStart):void{$staffEngine->addShift($contexts['salon'],$staffId,(int)$staffStart->format('N'),'16:00:00','18:00:00');},'Overlapping recurring shifts for the same staff member must be rejected.');

phase4Expect(InvalidArgumentException::class,static function()use($staffEngine,$contexts,$staffId):void{$staffEngine->addShift($contexts['salon'],$staffId,1,'22:00:00','06:00:00');},'Overnight staff shifts must be rejected until timezone and DST policy is approved.');
$assignmentId=$staffEngine->assign($contexts['salon'],$staffId,'salon_appointment',88001,'P4-STAFF-ASSIGN-001','staff-assign-key-0001','Stylist appointment',$staffStart->format('Y-m-d H:i:s'),$staffEnd->format('Y-m-d H:i:s'));
phase4Assert($assignmentId>0,'Staff assignment must create an availability-backed booking.');
phase4Assert($assignmentId===$staffEngine->assign($contexts['salon'],$staffId,'salon_appointment',88001,'P4-STAFF-ASSIGN-001','staff-assign-key-0001','Stylist appointment',$staffStart->format('Y-m-d H:i:s'),$staffEnd->format('Y-m-d H:i:s')),'Staff assignment replay must return the original assignment.');
phase4Expect(DomainException::class,static function()use($staffEngine,$contexts,$staffId,$staffStart,$staffEnd):void{
    $staffEngine->assign($contexts['salon'],$staffId,'salon_appointment',88001,'P4-STAFF-ASSIGN-001','staff-assign-key-0001','Changed appointment title',$staffStart->format('Y-m-d H:i:s'),$staffEnd->format('Y-m-d H:i:s'));
},'Staff assignment idempotency must reject changed booking details.');
phase4Expect(DomainException::class,static function()use($staffEngine,$contexts,$staffId,$staffStart,$staffEnd):void{
    $staffEngine->assign($contexts['salon'],$staffId,'salon_appointment',88002,'P4-STAFF-ASSIGN-002','staff-assign-key-0002','Conflicting stylist appointment',$staffStart->format('Y-m-d H:i:s'),$staffEnd->format('Y-m-d H:i:s'));
},'One staff resource cannot receive overlapping assignments.');
$staffEngine->transitionAssignment($contexts['salon'],$assignmentId,'completed','work done');
$staffTimeOffStart=$staffStart->modify('+7 days')->setTime(10,0,0);$staffTimeOffEnd=$staffTimeOffStart->modify('+60 minutes');
$staffTimeOffId=$staffEngine->addTimeOff($contexts['salon'],$staffId,$staffTimeOffStart->format('Y-m-d H:i:s'),$staffTimeOffEnd->format('Y-m-d H:i:s'),'Approved leave');
$staffResourceId=(int)Database::scalar('SELECT resource_id FROM staff_profiles WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=0',[$staffId,$tenantIds['salon'],$productIds['salon']]);
$staffTimeOffAvailability=(new ResourceBookingService())->availability($contexts['salon'],$staffResourceId,$staffTimeOffStart->format('Y-m-d H:i:s'),$staffTimeOffEnd->format('Y-m-d H:i:s'));
phase4Assert($staffTimeOffId>0&&$staffTimeOffAvailability['available']===false,'Staff time-off must create a Resource blackout and block availability.');
$busyStaffStart=$staffTimeOffStart->modify('+7 days');$busyStaffEnd=$busyStaffStart->modify('+60 minutes');
$busyAssignmentId=$staffEngine->assign($contexts['salon'],$staffId,'salon_appointment',88003,'P4-STAFF-BUSY-001','staff-busy-key-0001','Busy staff appointment',$busyStaffStart->format('Y-m-d H:i:s'),$busyStaffEnd->format('Y-m-d H:i:s'));
phase4Expect(DomainException::class,static function()use($staffEngine,$contexts,$staffId,$busyStaffStart,$busyStaffEnd):void{
    $staffEngine->addTimeOff($contexts['salon'],$staffId,$busyStaffStart->format('Y-m-d H:i:s'),$busyStaffEnd->format('Y-m-d H:i:s'),'Conflicting leave');
},'Staff time-off must be rejected when it overlaps an active assignment.');
$staffEngine->transitionAssignment($contexts['salon'],$busyAssignmentId,'canceled','release test booking');
$customerEngine->setPreference($contexts['salon'],$customerId,'sms','marketing',true,'notification_test');
$notificationEngine=new NotificationService();
$templateId=$notificationEngine->createTemplate($contexts['salon'],[
    'template_key'=>'appointment.reminder','channel'=>'sms','purpose'=>'marketing',
    'body_template'=>'Reminder for {{customer_name}}',
]);
phase4Assert($templateId>0,'Notification template must be created.');
$notificationId=$notificationEngine->enqueue($contexts['salon'],$customerId,'appointment.reminder',['customer_name'=>'CRM Test Customer'],'notification-key-0001');
phase4Assert($notificationId===$notificationEngine->enqueue($contexts['salon'],$customerId,'appointment.reminder',['customer_name'=>'CRM Test Customer'],'notification-key-0001'),'Notification enqueue must be idempotent.');
$claimedNotification=$notificationEngine->claimNext($contexts['salon']);
phase4Assert((int)($claimedNotification['id']??0)===$notificationId&&$claimedNotification['destination']==='09120000001'&&$claimedNotification['body']==='Reminder for CRM Test Customer','Notification worker must claim a rendered message only with current consent.');
$notificationEngine->markSent($contexts['salon'],$notificationId);
$notificationRows=$notificationEngine->list($contexts['salon']);
phase4Assert(($notificationRows[0]['status']??'')==='sent','Notification delivery result must be tracked.');
$retryNotificationId=$notificationEngine->enqueue($contexts['salon'],$customerId,'appointment.reminder',['customer_name'=>'CRM Test Customer'],'notification-key-0002');
$notificationEngine->claimNext($contexts['salon']);
$notificationEngine->markFailed($contexts['salon'],$retryNotificationId,'temporary provider failure',5);
$retryRows=$notificationEngine->list($contexts['salon']);
phase4Assert(($retryRows[0]['status']??'')==='retry'&&(int)($retryRows[0]['attempts']??0)===1,'Notification provider failures must schedule an observable retry.');
$deadNotificationId=$notificationEngine->enqueue($contexts['salon'],$customerId,'appointment.reminder',['customer_name'=>'CRM Test Customer'],'notification-key-0003');
$notificationEngine->claimNext($contexts['salon']);
$notificationEngine->markFailed($contexts['salon'],$deadNotificationId,'permanent provider failure',1);
$deadRows=$notificationEngine->list($contexts['salon']);
phase4Assert(($deadRows[0]['status']??'')==='dead','Notifications reaching their retry limit must enter the dead state.');
$revokedNotificationId=$notificationEngine->enqueue($contexts['salon'],$customerId,'appointment.reminder',['customer_name'=>'CRM Test Customer'],'notification-key-0004');
$customerEngine->setPreference($contexts['salon'],$customerId,'sms','marketing',false,'withdrawal_before_delivery');
phase4Assert($notificationEngine->claimNext($contexts['salon'])===null,'A notification must not be claimed after customer consent is revoked.');
$revokedNotification=(string)Database::scalar('SELECT status FROM notification_outbox WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=0',[$revokedNotificationId,$tenantIds['salon'],$productIds['salon']]);
phase4Assert($revokedNotification==='dead','Revoked notification consent must move the outbox item to dead before delivery.');

$customerEngine->setPreference($contexts['salon'],$customerId,'sms','marketing',true,'worker_test_opt_in');
$workerNotificationId=$notificationEngine->enqueue($contexts['salon'],$customerId,'appointment.reminder',['customer_name'=>'CRM Test Customer'],'notification-key-0005');
$testAdapter=new class implements NotificationTransportAdapter {
    public array $messages=[];
    public function send(array $message): void {$this->messages[]=$message;}
};
$workerResult=(new NotificationWorker())->process($contexts['salon'],$notificationEngine,$testAdapter,5);
$workerStatus=(string)Database::scalar('SELECT status FROM notification_outbox WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=0',[$workerNotificationId,$tenantIds['salon'],$productIds['salon']]);
phase4Assert($workerResult['sent']===1&&$workerResult['failed']===0&&$workerStatus==='sent'&&(int)$testAdapter->messages[0]['id']===$workerNotificationId,'Notification worker must deliver through an adapter and persist the result.');


$resourceEngine=new ResourceBookingService();
$resourceId=$resourceEngine->createResource($contexts['salon'],[
    'resource_type'=>'treatment-room','code'=>'ROOM-01','name'=>'Treatment Room 01','capacity_units'=>1
]);
$raceBookingStart=(new DateTimeImmutable('+8 days'))->setTime(16,0,0);
$raceBookingEnd=$raceBookingStart->modify('+60 minutes');
phase4ConcurrentRace('booking',$contexts['salon'],$resourceId,$raceBookingStart->format('Y-m-d H:i:s'),$raceBookingEnd->format('Y-m-d H:i:s'));
$raceBookingCount=(int)Database::scalar("SELECT COUNT(*) FROM booking_resources br JOIN bookings b ON b.id=br.booking_id WHERE br.resource_id=? AND b.tenant_id=? AND b.product_id=? AND b.starts_at=? AND b.status IN ('pending','confirmed')",[$resourceId,$tenantIds['salon'],$productIds['salon'],$raceBookingStart->format('Y-m-d H:i:s')]);
phase4Assert($raceBookingCount===1,'Two independent concurrent booking requests must not oversubscribe an exclusive resource.');
$bookingStart=(new DateTimeImmutable('+3 days'))->setTime(11,0,0);
$bookingEnd=$bookingStart->modify('+60 minutes');
$availability=$resourceEngine->availability($contexts['salon'],$resourceId,$bookingStart->format('Y-m-d H:i:s'),$bookingEnd->format('Y-m-d H:i:s'));
phase4Assert($availability['available']===true,'An unallocated active resource must be available.');
$bookingInput=[
    'code'=>'P4-BOOKING-001','title'=>'Resource booking',
    'starts_at'=>$bookingStart->format('Y-m-d H:i:s'),'ends_at'=>$bookingEnd->format('Y-m-d H:i:s'),
    'idempotency_key'=>'booking-key-0001','customer_id'=>$customerId,'resources'=>[['resource_id'=>$resourceId,'capacity_units'=>1]],
];
$bookingId=$resourceEngine->createBooking($contexts['salon'],$bookingInput);

$customerEngine->setPreference($contexts['salon'],$customerId,'sms','marketing',true,'event_route_test_opt_in');
$eventRouting=new NotificationEventRoutingService();
$eventRouting->saveRoute($contexts['salon'],['event_key'=>'workflow.transitioned','aggregate_type'=>'booking','action_key'=>'created','template_key'=>'appointment.reminder']);
$eventDispatch=$eventRouting->process($contexts['salon'],20);
$bookingEventId=(int)Database::scalar("SELECT id FROM domain_event_outbox WHERE tenant_id=? AND product_id=? AND branch_id=0 AND event_key='workflow.transitioned' AND aggregate_type='booking' AND aggregate_id=? ORDER BY id DESC LIMIT 1",[$tenantIds['salon'],$productIds['salon'],$bookingId]);
phase4Assert($bookingEventId>0&&(int)Database::scalar('SELECT COUNT(*) FROM notification_outbox WHERE tenant_id=? AND product_id=? AND idempotency_key=?',[$tenantIds['salon'],$productIds['salon'],'domain-event:'.$bookingEventId])===1,'Configured booking workflow events must enqueue consent-checked notifications exactly once.');
phase4Assert($eventDispatch['notifications_enqueued']>=1,'Domain event consumer must route configured booking events to Notification outbox.');


$bufferedResourceId=$resourceEngine->createResource($contexts['salon'],[
 'resource_type'=>'consultation-room','code'=>'ROOM-BUF-01','name'=>'Buffered Room','capacity_units'=>1,'buffer_before_minutes'=>15,'buffer_after_minutes'=>10
]);
$bufferedStart=$bookingStart->modify('+1 day');$bufferedEnd=$bufferedStart->modify('+60 minutes');
$bufferedInput=['code'=>'P4-BUFFER-001','title'=>'Buffered booking','starts_at'=>$bufferedStart->format('Y-m-d H:i:s'),'ends_at'=>$bufferedEnd->format('Y-m-d H:i:s'),'idempotency_key'=>'buffer-booking-0001','resources'=>[['resource_id'=>$bufferedResourceId]]];
$resourceEngine->createBooking($contexts['salon'],$bufferedInput);
$bufferConflict=$resourceEngine->availability($contexts['salon'],$bufferedResourceId,$bufferedEnd->modify('+5 minutes')->format('Y-m-d H:i:s'),$bufferedEnd->modify('+45 minutes')->format('Y-m-d H:i:s'));
phase4Assert($bufferConflict['available']===false,'Resource post-booking buffer must prevent an immediately adjacent booking.');
$recurringStart=$bookingStart->modify('+15 days')->setTime(10,0);
$recurringInput=['frequency'=>'weekly','interval'=>1,'occurrences'=>3,'series_key'=>'series-salon-0001','booking'=>[
 'code'=>'P4-SERIES','title'=>'Weekly recurring booking','starts_at'=>$recurringStart->format('Y-m-d H:i:s'),'ends_at'=>$recurringStart->modify('+60 minutes')->format('Y-m-d H:i:s'),
 'idempotency_key'=>'series-booking-0001','resources'=>[['resource_id'=>$resourceId]]
]];
$series=$resourceEngine->createRecurringBookings($contexts['salon'],$recurringInput);
phase4Assert(count($series['booking_ids'])===3,'Recurring booking must create every requested occurrence.');
$seriesReplay=$resourceEngine->createRecurringBookings($contexts['salon'],$recurringInput);
phase4Assert($seriesReplay['group_id']===$series['group_id']&&$seriesReplay['booking_ids']===$series['booking_ids'],'Recurring booking series creation must be idempotent.');
$changedSeries=$recurringInput;$changedSeries['occurrences']=4;
phase4Expect(DomainException::class,static function()use($resourceEngine,$contexts,$changedSeries):void{$resourceEngine->createRecurringBookings($contexts['salon'],$changedSeries);},'Recurring series key must reject a changed payload.');

$secureDocumentService=new SecureDocumentService();
$privateRoot=sys_get_temp_dir().'/menuchi-secure-doc-'.bin2hex(random_bytes(8));
putenv('PRIVATE_STORAGE_PATH='.$privateRoot);
$privateDirectory=$privateRoot.'/tenant-'.$tenantIds['salon'].'/product-'.$productIds['salon'].'/branch-0';
phase4Assert(mkdir($privateDirectory,0700,true),'Private document test directory must be created outside the web root.');
$privateBytes='Menuchi private document integration fixture';
$storageKey=bin2hex(random_bytes(32));
$privatePath=$privateDirectory.'/'.$storageKey.'.txt';
phase4Assert(file_put_contents($privatePath,$privateBytes)!==false,'Private document test bytes must be written.');
$privateDocumentId=Database::insert('INSERT INTO secure_documents(tenant_id,product_id,branch_id,subject_type,subject_id,storage_key,original_name,mime_type,byte_size,sha256,created_by) VALUES(?,?,0,?,?,?,?,?,?,?,?)',[$tenantIds['salon'],$productIds['salon'],'booking',$bookingId,$storageKey,'private-fixture.txt','text/plain',strlen($privateBytes),hash('sha256',$privateBytes),$ownerId]);
$resolvedDocument=$secureDocumentService->resolveForDownload($contexts['salon'],$privateDocumentId);
phase4Assert($resolvedDocument['path']===$privatePath&&$resolvedDocument['name']==='private-fixture.txt'&&hash_file('sha256',$resolvedDocument['path'])===hash('sha256',$privateBytes),'Private document download must authorize scope and verify stored content integrity.');

// Exercise real multipart HTTP upload and authenticated HTTP download against a private root.
$httpDocRoot=sys_get_temp_dir().'/menuchi-http-public-'.bin2hex(random_bytes(6));
$httpUploadPath=sys_get_temp_dir().'/menuchi-http-upload-'.bin2hex(random_bytes(6)).'.txt';
$httpDownloadPath=sys_get_temp_dir().'/menuchi-http-download-'.bin2hex(random_bytes(6)).'.txt';
phase4Assert(mkdir($httpDocRoot,0700,true),'HTTP test document root must be created.');
$httpBytes='Real HTTP multipart upload and private download fixture';
phase4Assert(file_put_contents($httpUploadPath,$httpBytes)!==false,'HTTP upload fixture must be written.');
$httpPort=random_int(18000,28000);
putenv('SECURE_TEST_USER_ID='.$ownerId);
putenv('SECURE_TEST_TENANT_ID='.$tenantIds['salon']);
putenv('SECURE_TEST_PRODUCT_ID='.$productIds['salon']);
putenv('SECURE_TEST_BRANCH_ID=0');
putenv('SECURE_TEST_SUBJECT_ID='.$bookingId);
$serverPipes=[];
$server=proc_open([PHP_BINARY,'-S','127.0.0.1:'.$httpPort,'-t',$httpDocRoot,__DIR__.'/SecureDocumentHttpRouter.php'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$serverPipes,__DIR__);
if(!is_resource($server))throw new RuntimeException('Secure document HTTP test server could not start.');
fclose($serverPipes[0]);
$serverReady=false;
for($attempt=0;$attempt<40;$attempt++){
    $socket=@fsockopen('127.0.0.1',$httpPort,$socketError,$socketMessage,0.1);
    if(is_resource($socket)){fclose($socket);$serverReady=true;break;}
    usleep(100000);
}
if(!$serverReady){proc_terminate($server);proc_close($server);throw new RuntimeException('Secure document HTTP test server did not become ready.');}
$uploadPipes=[];
$uploadProcess=proc_open(['curl','--fail','--silent','--show-error','-F','document=@'.$httpUploadPath.';type=text/plain','http://127.0.0.1:'.$httpPort.'/upload'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$uploadPipes,__DIR__);
fclose($uploadPipes[0]);$uploadJson=stream_get_contents($uploadPipes[1]);$uploadError=stream_get_contents($uploadPipes[2]);fclose($uploadPipes[1]);fclose($uploadPipes[2]);$uploadExit=proc_close($uploadProcess);
if($uploadExit!==0){proc_terminate($server);proc_close($server);throw new RuntimeException('Real HTTP document upload failed: '.$uploadError.' '.$uploadJson);}
$uploadResult=json_decode($uploadJson,true);
$httpDocumentId=(int)($uploadResult['document_id']??0);
phase4Assert($httpDocumentId>0,'Real HTTP upload must persist a secure document record.');
$downloadProcess=proc_open(['curl','--fail','--silent','--show-error','--output',$httpDownloadPath,'http://127.0.0.1:'.$httpPort.'/download?document_id='.$httpDocumentId],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$downloadPipes,__DIR__);
fclose($downloadPipes[0]);$downloadStdout=stream_get_contents($downloadPipes[1]);$downloadError=stream_get_contents($downloadPipes[2]);fclose($downloadPipes[1]);fclose($downloadPipes[2]);$downloadExit=proc_close($downloadProcess);
proc_terminate($server);$serverStdout=stream_get_contents($serverPipes[1]);$serverStderr=stream_get_contents($serverPipes[2]);fclose($serverPipes[1]);fclose($serverPipes[2]);proc_close($server);
if($downloadExit!==0)throw new RuntimeException('Real HTTP private document download failed: '.$downloadError.' '.$downloadStdout.' '.$serverStderr);
phase4Assert(file_get_contents($httpDownloadPath)===$httpBytes,'HTTP download must return the exact uploaded bytes after private storage integrity verification.');
$httpDocument=$secureDocumentService->resolveForDownload($contexts['salon'],$httpDocumentId);
phase4Assert($httpDocument['mime']==='text/plain'&&$httpDocument['size']===strlen($httpBytes),'HTTP-uploaded document metadata must match the detected content.');
$secureDocumentService->softDelete($contexts['salon'],$httpDocumentId);
@unlink($httpDocument['path']);@unlink($httpUploadPath);@unlink($httpDownloadPath);@rmdir($httpDocRoot);
putenv('SECURE_TEST_USER_ID');putenv('SECURE_TEST_TENANT_ID');putenv('SECURE_TEST_PRODUCT_ID');putenv('SECURE_TEST_BRANCH_ID');putenv('SECURE_TEST_SUBJECT_ID');


$signedLink=$secureDocumentService->createSignedDownload($contexts['salon'],$privateDocumentId,120);
phase4Assert(strlen($signedLink['token'])===64&&str_contains($signedLink['download_path'],$signedLink['token']),'Signed document link must return a strong opaque token and relative download path.');
$signedDocument=$secureDocumentService->resolveSignedDownload($signedLink['token']);
phase4Assert($signedDocument['path']===$privatePath&&$signedDocument['size']===strlen($privateBytes),'Single-use signed document link must resolve and verify private bytes.');
phase4Expect(DomainException::class,static function()use($secureDocumentService,$signedLink):void{$secureDocumentService->resolveSignedDownload($signedLink['token']);},'Signed document links must be single-use.');

phase4Expect(DomainException::class,static function()use($secureDocumentService,$otherContext,$privateDocumentId):void{$secureDocumentService->resolveForDownload($otherContext,$privateDocumentId);},'Private document identifiers must not cross tenant and product boundaries.');
$secureDocumentService->softDelete($contexts['salon'],$privateDocumentId);
phase4Assert($secureDocumentService->listForSubject($contexts['salon'],'booking',$bookingId)===[],'Soft-deleted documents must not appear in active subject listings.');
phase4Expect(DomainException::class,static function()use($secureDocumentService,$contexts,$privateDocumentId):void{$secureDocumentService->resolveForDownload($contexts['salon'],$privateDocumentId);},'Soft-deleted private documents must not be downloadable.');
phase4Assert((int)Database::scalar("SELECT COUNT(*) FROM secure_document_access_events WHERE document_id=? AND action IN ('downloaded','deleted')",[$privateDocumentId])===2,'Private document download and deletion must be audited.');
@unlink($privatePath);@rmdir($privateDirectory);@rmdir(dirname($privateDirectory));@rmdir(dirname(dirname($privateDirectory)));@rmdir($privateRoot);
putenv('PRIVATE_STORAGE_PATH');

phase4Expect(DomainException::class,static function()use($resourceEngine,$contexts,$resourceId,$bookingStart,$bookingEnd):void{
    $resourceEngine->addBlackout($contexts['salon'],$resourceId,$bookingStart->format('Y-m-d H:i:s'),$bookingEnd->format('Y-m-d H:i:s'),'blocked by test');
},'A resource blackout cannot overlap an active booking.');
phase4Assert($bookingId===$resourceEngine->createBooking($contexts['salon'],$bookingInput),'Booking creation must be idempotent for the same payload.');
$changedBookingReplay=$bookingInput;$changedBookingReplay['title']='Changed title';
phase4Expect(DomainException::class,static function()use($resourceEngine,$contexts,$changedBookingReplay):void{
    $resourceEngine->createBooking($contexts['salon'],$changedBookingReplay);
},'Booking idempotency must reject a replay with a changed title.');
$conflictingBooking=$bookingInput;
$conflictingBooking['code']='P4-BOOKING-002';
$conflictingBooking['idempotency_key']='booking-key-0002';
phase4Expect(DomainException::class,static function()use($resourceEngine,$contexts,$conflictingBooking):void{
    $resourceEngine->createBooking($contexts['salon'],$conflictingBooking);
},'Exclusive resources must reject overlapping bookings.');
$resourceEngine->transitionBooking($contexts['salon'],$bookingId,'canceled','test cancellation');
$secondBookingId=$resourceEngine->createBooking($contexts['salon'],$conflictingBooking);
phase4Expect(DomainException::class,static function()use($resourceEngine,$contexts,$resourceId,$bookingStart,$bookingEnd):void{
    $resourceEngine->addBlackout($contexts['salon'],$resourceId,$bookingStart->format('Y-m-d H:i:s'),$bookingEnd->format('Y-m-d H:i:s'),'Maintenance conflict');
},'A resource blackout must not overlap an active booking.');
$blackoutStart=$bookingStart->modify('+3 hours');$blackoutEnd=$blackoutStart->modify('+1 hour');
$resourceEngine->addBlackout($contexts['salon'],$resourceId,$blackoutStart->format('Y-m-d H:i:s'),$blackoutEnd->format('Y-m-d H:i:s'),'Maintenance window');

phase4Expect(DomainException::class,static function()use($resourceEngine,$contexts,$secondBookingId,$blackoutStart,$blackoutEnd):void{
    $resourceEngine->rescheduleBooking($contexts['salon'],$secondBookingId,$blackoutStart->format('Y-m-d H:i:s'),$blackoutEnd->format('Y-m-d H:i:s'));
},'Booking rescheduling must reject a resource blackout.');
$rescheduledStart=$bookingStart->modify('+5 hours');$rescheduledEnd=$rescheduledStart->modify('+1 hour');
$resourceEngine->rescheduleBooking($contexts['salon'],$secondBookingId,$rescheduledStart->format('Y-m-d H:i:s'),$rescheduledEnd->format('Y-m-d H:i:s'));
$rescheduledRow=Database::one('SELECT starts_at,ends_at FROM bookings WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?',[$secondBookingId,$tenantIds['salon'],$productIds['salon'],0]);
phase4Assert($rescheduledRow['starts_at']===$rescheduledStart->format('Y-m-d H:i:s')&&$rescheduledRow['ends_at']===$rescheduledEnd->format('Y-m-d H:i:s'),'Rescheduled booking must persist its new window.');

$blockedAvailability=$resourceEngine->availability($contexts['salon'],$resourceId,$blackoutStart->format('Y-m-d H:i:s'),$blackoutEnd->format('Y-m-d H:i:s'));
phase4Assert($blockedAvailability['available']===false,'Resource blackouts must block availability.');
phase4Assert($secondBookingId>0,'Canceled bookings must release resource capacity.');
$workflowEngine=new WorkflowReportingService();
$bookingHistory=$workflowEngine->history($contexts['salon'],'booking',$bookingId);

$historyPageOne=$workflowEngine->historyPage($contexts['salon'],'booking',$bookingId,1);
phase4Assert(count($historyPageOne['events'])===1&&$historyPageOne['has_more']===true&&is_int($historyPageOne['next_cursor']),'Workflow history pagination must return a stable next cursor.');
$historyPageTwo=$workflowEngine->historyPage($contexts['salon'],'booking',$bookingId,1,$historyPageOne['next_cursor']);
phase4Assert(count($historyPageTwo['events'])===1&&(int)$historyPageTwo['events'][0]['id']!==(int)$historyPageOne['events'][0]['id'],'Workflow history cursor must not repeat an event.');

phase4Assert(count($bookingHistory)>=2,'Booking creation and cancellation must be present in shared workflow history.');
$summaryFrom=$bookingStart->modify('-1 hour')->format('Y-m-d H:i:s');
$summaryTo=$bookingStart->modify('+4 days')->format('Y-m-d H:i:s');
$operationalSummary=$workflowEngine->operationalSummary($contexts['salon'],$summaryFrom,$summaryTo);
phase4Assert(array_sum($operationalSummary['bookings_by_status'])>=1&&$operationalSummary['financial_metrics']===null,'Operational reporting must be scoped and must not invent financial metrics.');

// Reporting must obey the same tenant/product/branch boundary as write services.
$otherTenantSummary=$workflowEngine->operationalSummary($otherContext,$summaryFrom,$summaryTo);
phase4Assert(array_sum($otherTenantSummary['bookings_by_status'])===0&&$otherTenantSummary['financial_metrics']===null,'Operational reporting must return only the selected tenant and product data, not another tenant or product records.');
$salonReportBranchId=(new BranchService())->create($contexts['salon']->tenantId,'Reporting isolation branch','reporting-isolation-branch');
$salonReportBranch=TenantContext::resolve($ownerId,$contexts['salon']->tenantId,$salonReportBranchId,$contexts['salon']->productId);
$branchSummary=$workflowEngine->operationalSummary($salonReportBranch,$summaryFrom,$summaryTo);
phase4Assert(array_sum($branchSummary['bookings_by_status'])===0&&$branchSummary['inventory']['active_items']===0&&$branchSummary['active_customers']===0&&$branchSummary['active_staff']===0,'Operational reporting must not leak parent-branch bookings, inventory, customers or staff into a child branch.');
$automaticEvent=Database::one("SELECT id,payload_json FROM domain_event_outbox WHERE tenant_id=? AND product_id=? AND branch_id=0 AND event_key='workflow.transitioned' AND aggregate_type='booking' AND aggregate_id=? ORDER BY id LIMIT 1",[$tenantIds['salon'],$productIds['salon'],$bookingId]);
phase4Assert((int)($automaticEvent['id']??0)>0,'Every committed workflow transition must atomically enqueue a domain event.');
$domainEventId=$workflowEngine->enqueueDomainEvent($contexts['salon'],'booking.created','booking',$bookingId,'booking-event-key-0001',['status'=>'pending']);
phase4Assert($domainEventId===$workflowEngine->enqueueDomainEvent($contexts['salon'],'booking.created','booking',$bookingId,'booking-event-key-0001',['status'=>'pending']),'Domain event outbox must be idempotent for the same payload.');
$canonicalEventId=$workflowEngine->enqueueDomainEvent($contexts['salon'],'booking.metadata.updated','booking',$bookingId,'booking-event-key-0003',['metadata'=>['z'=>1,'a'=>2]]);
phase4Assert($canonicalEventId===$workflowEngine->enqueueDomainEvent($contexts['salon'],'booking.metadata.updated','booking',$bookingId,'booking-event-key-0003',['metadata'=>['a'=>2,'z'=>1]]),'Domain event idempotency must compare JSON object payloads independent of key order and database JSON formatting.');
phase4Expect(DomainException::class,static function()use($workflowEngine,$contexts,$bookingId):void{
    $workflowEngine->enqueueDomainEvent($contexts['salon'],'booking.created','booking',$bookingId,'booking-event-key-0001',['status'=>'confirmed']);
},'Domain event idempotency must reject changed payloads.');
phase4Expect(DomainException::class,static function()use($workflowEngine,$otherContext,$bookingId):void{
    $workflowEngine->enqueueDomainEvent($otherContext,'booking.created','booking',$bookingId,'booking-event-key-0002',['status'=>'pending']);
},'Domain events must not cross tenant and product boundaries.');
$deadManual=false;
for($eventAttempt=0;$eventAttempt<50;$eventAttempt++){
    $claimedDomainEvent=$workflowEngine->claimDomainEvent($contexts['salon']);
    if(!$claimedDomainEvent)break;
    $claimedId=(int)$claimedDomainEvent['id'];
    if($claimedId===$domainEventId){$workflowEngine->markDomainEventFailed($contexts['salon'],$claimedId,'CI permanent handler failure',1);$deadManual=true;break;}
    $workflowEngine->markDomainEventPublished($contexts['salon'],$claimedId);
}
$automaticEventStatus=(string)Database::scalar('SELECT status FROM domain_event_outbox WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=0',[(int)$automaticEvent['id'],$tenantIds['salon'],$productIds['salon']]);
phase4Assert($automaticEventStatus==='published','The event publisher must persist automatically emitted workflow events as published.');
phase4Assert($deadManual&&(string)Database::scalar('SELECT status FROM domain_event_outbox WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=0',[$domainEventId,$tenantIds['salon'],$productIds['salon']])==='dead','Failed domain event delivery must reach the dead state at its retry limit.');

$scheduledResourceId=$resourceEngine->createResource($contexts['salon'],[
    'resource_type'=>'staff-calendar','code'=>'STAFF-CALENDAR-01','name'=>'Scheduled staff calendar','capacity_units'=>1,'availability_mode'=>'scheduled'
]);
$weekday=(int)$bookingStart->format('N');
$resourceEngine->addAvailabilityRule($contexts['salon'],$scheduledResourceId,$weekday,'10:00:00','13:00:00');
phase4Expect(InvalidArgumentException::class,static function()use($resourceEngine,$contexts,$scheduledResourceId,$weekday):void{$resourceEngine->addAvailabilityRule($contexts['salon'],$scheduledResourceId,$weekday,'22:00:00','06:00:00');},'Overnight resource availability must be rejected until timezone and DST policy is approved.');
$insideSchedule=$resourceEngine->availability($contexts['salon'],$scheduledResourceId,$bookingStart->format('Y-m-d 11:00:00'),$bookingStart->format('Y-m-d 12:00:00'));
$outsideSchedule=$resourceEngine->availability($contexts['salon'],$scheduledResourceId,$bookingStart->format('Y-m-d 14:00:00'),$bookingStart->format('Y-m-d 15:00:00'));
phase4Assert($insideSchedule['available']===true&&!$outsideSchedule['available'],'Scheduled resources must enforce configured weekly availability.');
phase4Expect(DomainException::class,static function()use($resourceEngine,$otherContext,$resourceId,$bookingStart,$bookingEnd):void{
    $resourceEngine->availability($otherContext,$resourceId,$bookingStart->format('Y-m-d H:i:s'),$bookingEnd->format('Y-m-d H:i:s'));
},'Resource identifiers must not cross tenant boundaries.');

$restaurant=new RestaurantService();
$mainTableId=$restaurant->createTable($contexts['restaurant'],'Table 01');
$branchTableId=$restaurant->createTable($branchContext,'Table 01');
phase4Assert(count($restaurant->tables($contexts['restaurant']))===1,'Branch-specific dining tables must not leak into the main branch.');
phase4Assert(count($restaurant->tables($branchContext))===1,'A branch may reuse a table label from another branch.');
$restaurant->setTableActive($branchContext,$branchTableId,false);
$branchTables=$restaurant->tables($branchContext);
phase4Assert(count($branchTables)===1&&(int)$branchTables[0]['is_active']===0,'Inactive dining tables must remain visible to managers with their state.');

$restaurantMenuId=(new MenuProductService())->create($contexts['restaurant'],'Restaurant kitchen menu');
$restaurantMenuCategoryId=Database::insert('INSERT INTO categories(tenant_id,menu_id,name,is_active) VALUES(?,?,?,1)',[$tenantIds['restaurant'],$restaurantMenuId,'Hot drinks']);
$catalogProductId=Database::insert('INSERT INTO products(tenant_id,category_id,name,price,is_available) VALUES(?,?,?,?,1)',[$tenantIds['restaurant'],$restaurantMenuCategoryId,'Espresso CI Product',90000]);
$recipeItemId=$inventory->createItem($contexts['restaurant'],['sku'=>'ESPRESSO-BEAN-CI','name'=>'Espresso beans CI','unit'=>'g','unit_cost'=>'0.50']);
$inventory->moveStock($contexts['restaurant'],$recipeItemId,'purchase','1000','0.50','Recipe test opening stock',null,null,'recipe-stock-0001');
$recipeService=new InventoryRecipeService();
$recipeId=$recipeService->saveRecipe($contexts['restaurant'],$catalogProductId,['code'=>'ESPRESSO-CI','name'=>'Espresso recipe','lines'=>[['inventory_item_id'=>$recipeItemId,'quantity_per_unit'=>'18.000']]]);
phase4Assert($recipeId>0&&count($recipeService->listRecipes($contexts['restaurant']))===1,'Menu product recipes must be saved and listed in the current scope.');
phase4Expect(DomainException::class,static function()use($recipeService,$otherContext,$catalogProductId,$recipeItemId):void{
    $recipeService->saveRecipe($otherContext,$catalogProductId,['code'=>'CROSS-TENANT','name'=>'Invalid recipe','lines'=>[['inventory_item_id'=>$recipeItemId,'quantity_per_unit'=>'1.000']]]);
},'Recipe mappings must reject catalog products and ingredients from another tenant.');
phase4Expect(DomainException::class,static function()use($recipeService,$branchContext,$catalogProductId,$recipeItemId):void{
    $recipeService->saveRecipe($branchContext,$catalogProductId,['code'=>'CROSS-BRANCH','name'=>'Invalid branch recipe','lines'=>[['inventory_item_id'=>$recipeItemId,'quantity_per_unit'=>'1.000']]]);
},'Recipe mappings must reject ingredients outside the current branch.');
$placedKitchenOrder=OrderService::place($tenantIds['restaurant'],['items'=>[['id'=>$catalogProductId,'qty'=>2]]],$restaurantMenuId);
phase4Assert(($placedKitchenOrder['ok']??false)===true,'Restaurant menu order must be created through the public order service.');
$orderId=(int)$placedKitchenOrder['order']['id'];
$hospitality=new HospitalityService();
$kitchenWorkflowDefinition=$hospitality->dashboardTicketWorkflowDefinition($contexts['restaurant']);
phase4Assert(
    in_array('preparing',$kitchenWorkflowDefinition['transitions']['queued']??[],true),
    'Dashboard kitchen controls must reuse the server-owned ticket transition definition.'
);
$ticketId=$hospitality->createTicket($contexts['restaurant'],$orderId);
$kitchenOrderDetail=OrderService::dashboardDetail($contexts['restaurant'],$orderId);
phase4Assert(
    (int)($kitchenOrderDetail['kitchen_ticket_id']??0)===$ticketId
        && ($kitchenOrderDetail['kitchen_ticket_status']??'')==='queued',
    'Restaurant order details must expose only the selected branch kitchen ticket.'
);
$directKitchenOrderUpdate=OrderService::updateStatus($orderId,$tenantIds['restaurant'],'confirmed',$ownerId,$productIds['restaurant'],0);
phase4Assert(($directKitchenOrderUpdate['ok']??true)===false,'Direct order status changes must be blocked after a Kitchen Ticket exists.');
$queuedEdit=OrderService::updateItems($orderId,$tenantIds['restaurant'],$productIds['restaurant'],0,[['id'=>$catalogProductId,'qty'=>1]],$ownerId);
phase4Assert(($queuedEdit['ok']??true)===false,'Order items must be frozen after a kitchen ticket is created.');
$foreignProductOrderId=Database::insert(
    "INSERT INTO orders(tenant_id,saas_product_id,code,type,status,subtotal,total,note,placed_at)
     VALUES(?,?,'P4-KITCHEN-FOREIGN','takeaway','pending',1000,1000,'Cross-product isolation test',NOW())",
    [$tenantIds['restaurant'],$productIds['cafe']]
);
phase4Expect(DomainException::class,static function()use($hospitality,$contexts,$foreignProductOrderId):void{
    $hospitality->createTicket($contexts['restaurant'],$foreignProductOrderId);
},'Kitchen tickets must reject orders owned by another SaaS product.');
phase4Assert((int)Database::scalar('SELECT COUNT(*) FROM hospitality_kitchen_tickets WHERE tenant_id=? AND product_id=? AND order_id=?',[$tenantIds['restaurant'],$productIds['restaurant'],$foreignProductOrderId])===0,'Cross-product order must not create a kitchen ticket.');
phase4Assert($ticketId===$hospitality->createTicket($contexts['restaurant'],$orderId),'Kitchen ticket creation must be idempotent per order.');
phase4Assert(count($hospitality->queue($contexts['restaurant']))===1,'Kitchen queue must return the created ticket.');
$hospitality->transition($contexts['restaurant'],$ticketId,'preparing');
phase4Assert((string)Database::scalar('SELECT status FROM orders WHERE id=? AND tenant_id=? AND saas_product_id=? AND branch_id=0',[$orderId,$tenantIds['restaurant'],$productIds['restaurant']])==='preparing','Starting kitchen preparation must advance the linked order.');
$hospitality->transition($contexts['restaurant'],$ticketId,'preparing');
$recipeBalance=(float)Database::scalar('SELECT quantity_on_hand FROM inventory_items WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?',[$recipeItemId,$tenantIds['restaurant'],$productIds['restaurant'],0]);
$recipeConsumptionCount=(int)Database::scalar('SELECT COUNT(*) FROM inventory_recipe_consumptions WHERE tenant_id=? AND product_id=? AND branch_id=0 AND kitchen_ticket_id=?',[$tenantIds['restaurant'],$productIds['restaurant'],$ticketId]);
phase4Assert(abs($recipeBalance-964.0)<0.001&&$recipeConsumptionCount===1,'Starting kitchen preparation must consume recipe ingredients exactly once.');
phase4Assert($inventory->reconcileItem($contexts['restaurant'],$recipeItemId)['balanced']===true,'Recipe consumption must remain balanced against the inventory movement ledger.');
$hospitality->transition($contexts['restaurant'],$ticketId,'ready');
phase4Assert((string)Database::scalar('SELECT status FROM orders WHERE id=? AND tenant_id=? AND saas_product_id=? AND branch_id=0',[$orderId,$tenantIds['restaurant'],$productIds['restaurant']])==='ready','Kitchen readiness must advance the linked order.');
$hospitality->transition($contexts['restaurant'],$ticketId,'served');
phase4Assert((string)Database::scalar('SELECT status FROM orders WHERE id=? AND tenant_id=? AND saas_product_id=? AND branch_id=0',[$orderId,$tenantIds['restaurant'],$productIds['restaurant']])==='completed','Serving a kitchen ticket must complete its product-owned order.');
$cancelPlaced=OrderService::place($tenantIds['restaurant'],['items'=>[['id'=>$catalogProductId,'qty'=>1]]],$restaurantMenuId);
phase4Assert(($cancelPlaced['ok']??false)===true,'Cancellation fixture order must be created.');
$cancelOrderId=(int)$cancelPlaced['order']['id'];
$cancelTicketId=$hospitality->createTicket($contexts['restaurant'],$cancelOrderId,'main',0);
$hospitality->transition($contexts['restaurant'],$cancelTicketId,'canceled');
phase4Assert((string)Database::scalar('SELECT status FROM orders WHERE id=? AND tenant_id=? AND saas_product_id=? AND branch_id=0',[$cancelOrderId,$tenantIds['restaurant'],$productIds['restaurant']])==='canceled','Canceling a kitchen ticket must cancel the linked order atomically.');
phase4Assert(count($hospitality->events($contexts['restaurant'],$ticketId))===3,'Kitchen transitions must be audited.');
phase4Expect(DomainException::class,static function()use($hospitality,$contexts,$ticketId):void{
    $hospitality->transition($contexts['restaurant'],$ticketId,'preparing');
},'Kitchen ticket state machine must reject backwards transitions.');

$insufficientCatalogId=Database::insert('INSERT INTO products(tenant_id,category_id,name,price,is_available) VALUES(?,?,?,?,1)',[$tenantIds['restaurant'],$restaurantMenuCategoryId,'Insufficient stock CI product',50000]);
$recipeService->saveRecipe($contexts['restaurant'],$insufficientCatalogId,['code'=>'INSUFFICIENT-CI','name'=>'Insufficient stock recipe','lines'=>[['inventory_item_id'=>$recipeItemId,'quantity_per_unit'=>'1000.000']]]);
$insufficientPlaced=OrderService::place($tenantIds['restaurant'],['items'=>[['id'=>$insufficientCatalogId,'qty'=>1]]],$restaurantMenuId);
phase4Assert(($insufficientPlaced['ok']??true)===true,'Insufficient-stock order must still be accepted before kitchen preparation.');
$insufficientOrderId=(int)$insufficientPlaced['order']['id'];
Database::run('INSERT INTO order_items(order_id,product_id,name,unit_price,quantity,total) VALUES(?,?,?,?,?,?)',[$insufficientOrderId,$insufficientCatalogId,'Insufficient stock CI product',50000,1,50000]);
$insufficientTicketId=$hospitality->createTicket($contexts['restaurant'],$insufficientOrderId,'main',2);
$beforeFailedConsume=(float)Database::scalar('SELECT quantity_on_hand FROM inventory_items WHERE id=?',[$recipeItemId]);
phase4Expect(DomainException::class,static function()use($hospitality,$contexts,$insufficientTicketId):void{
    $hospitality->transition($contexts['restaurant'],$insufficientTicketId,'preparing');
},'Kitchen preparation must fail atomically when recipe ingredients are insufficient.');
$failedTicketStatus=(string)Database::scalar('SELECT status FROM hospitality_kitchen_tickets WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=0',[$insufficientTicketId,$tenantIds['restaurant'],$productIds['restaurant']]);
$afterFailedConsume=(float)Database::scalar('SELECT quantity_on_hand FROM inventory_items WHERE id=?',[$recipeItemId]);
phase4Assert($failedTicketStatus==='queued'&&abs($beforeFailedConsume-$afterFailedConsume)<0.001,'Failed recipe consumption must roll back both ticket state and stock.');
$inventory->moveStock($contexts['restaurant'],$recipeItemId,'purchase','2000','0.50','Restock for retry',null,null,'recipe-stock-0002');
$hospitality->transition($contexts['restaurant'],$insufficientTicketId,'preparing');
phase4Assert((int)Database::scalar('SELECT COUNT(*) FROM inventory_recipe_consumptions WHERE kitchen_ticket_id=?',[$insufficientTicketId])===1,'A retried kitchen preparation must post one recipe consumption.');
phase4Assert($inventory->reconcileItem($contexts['restaurant'],$recipeItemId)['balanced']===true,'Recipe shortage rollback and retry must preserve ledger reconciliation.');

$cafeMenuId=(new MenuProductService())->create($contexts['cafe'],'Cafe kitchen menu');
$cafeCategoryId=Database::insert('INSERT INTO categories(tenant_id,menu_id,name,is_active) VALUES(?,?,?,1)',[$tenantIds['cafe'],$cafeMenuId,'Coffee']);
$cafeCatalogProductId=Database::insert('INSERT INTO products(tenant_id,category_id,name,price,is_available) VALUES(?,?,?,?,1)',[$tenantIds['cafe'],$cafeCategoryId,'Cafe latte CI',180000]);
$cafePlacedOrder=OrderService::place($tenantIds['cafe'],['items'=>[['id'=>$cafeCatalogProductId,'qty'=>1]]],$cafeMenuId);
phase4Assert(($cafePlacedOrder['ok']??false)===true,'Cafe menu order must be created through the shared order service.');
$cafeDashboardProviders=DashboardWidgetProviderRegistry::create('cafe-management');
$cafeTodayRecords=$cafeDashboardProviders->resolve(
    ['id'=>'today-records','type'=>'stat','title'=>'Cafe orders today'],
    $contexts['cafe']
);
$cafeRecordsTable=$cafeDashboardProviders->resolve(
    ['id'=>'records-table','type'=>'table','title'=>'Cafe orders'],
    $contexts['cafe']
);
$cafeRecordsTrend=$cafeDashboardProviders->resolve(
    ['id'=>'records-trend','type'=>'chart','title'=>'Cafe order trend'],
    $contexts['cafe']
);
phase4Assert(
    $cafeTodayRecords['state']==='ready' && (int)$cafeTodayRecords['data']['value']>=1,
    'Cafe generic dashboard provider must count orders scoped to the cafe product and branch.'
);
phase4Assert(
    $cafeRecordsTable['state']==='ready'
        && count($cafeRecordsTable['data']['rows']??[])>=1
        && isset($cafeRecordsTable['data']['rows'][0]['code']),
    'Cafe generic dashboard table must expose only a safe order reference and status.'
);
phase4Assert(
    $cafeRecordsTrend['state']==='ready' && count($cafeRecordsTrend['data']['points']??[])>=1,
    'Cafe generic dashboard chart must aggregate the product-scoped order timestamps.'
);
$cafeOrderId=(int)$cafePlacedOrder['order']['id'];
$cafeTicketId=$hospitality->createTicket($contexts['cafe'],$cafeOrderId,'coffee-bar',1);
phase4Assert(count($hospitality->queue($contexts['cafe']))===1,'Cafe products must use the shared hospitality kitchen workflow.');
$hospitality->transition($contexts['cafe'],$cafeTicketId,'preparing');
$hospitality->transition($contexts['cafe'],$cafeTicketId,'ready');

$salon=new SalonService();
$serviceId=$salon->createService($contexts['salon'],['code'=>'haircut','name'=>'Haircut','duration_minutes'=>45,'price'=>500000]);
$staffId=$salon->createStaff($contexts['salon'],['display_name'=>'Stylist One','commission_percent'=>'30.00']);
for($weekday=1;$weekday<=7;$weekday++)$salon->addStaffShift($contexts['salon'],$staffId,$weekday,'08:00','20:00');
$salonShiftId=(int)Database::scalar('SELECT id FROM staff_shifts WHERE tenant_id=? AND product_id=? AND staff_id=(SELECT staff_profile_id FROM salon_staff WHERE id=?) AND weekday=1',[$tenantIds['salon'],$productIds['salon'],$staffId]);
phase4Assert($salon->addStaffShift($contexts['salon'],$staffId,1,'08:00','20:00')===$salonShiftId,'Salon shift creation must be idempotent.');
phase4Expect(DomainException::class,static function()use($salon,$contexts,$staffId):void{$salon->addStaffShift($contexts['salon'],$staffId,1,'09:00','10:00');},'Overlapping salon staff shifts must be rejected.');

$salonStaffProfileId=(int)Database::scalar('SELECT staff_profile_id FROM salon_staff WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=0',[$staffId,$tenantIds['salon'],$productIds['salon']]);
phase4Assert($salonStaffProfileId>0,'Salon staff must have a shared Staff Workforce profile.');
$starts=(new DateTimeImmutable('+2 days'))->setTime(10,0,0);
$appointmentInput=[
    'service_id'=>$serviceId,'staff_id'=>$staffId,'customer_name'=>'Test Customer',
    'customer_phone'=>'09120000000','customer_id'=>$customerId,'idempotency_key'=>'salon-appt-key-0001',
    'starts_at'=>$starts->format('Y-m-d H:i:s'),'note'=>'CI appointment'
];
$appointmentId=$salon->bookAppointment($contexts['salon'],$appointmentInput);
$salonWorkflowDefinition=$salon->dashboardWorkflowDefinition($contexts['salon']);
$salonWorkflowDetail=$salon->appointmentDetail($contexts['salon'],$appointmentId);
phase4Assert(
    in_array('completed',$salonWorkflowDefinition['transitions']['confirmed']??[],true)
        && !empty($salonWorkflowDefinition['create_allowed'])
        && ($salonWorkflowDefinition['fields']['service_id']['options_resource']??'')==='salon/services'
        && (int)($salonWorkflowDetail['id']??0)===$appointmentId,
    'Salon Dashboard Engine metadata and detail reads must use the domain-owned appointment lifecycle.'
);
$salonDashboardProviders=DashboardWidgetProviderRegistry::create('salon-management');
$appointmentTableWidget=$salonDashboardProviders->resolve(
    ['id'=>'appointments-table','type'=>'table','title'=>'Appointments'],
    $contexts['salon']
);
phase4Assert(
    $appointmentTableWidget['state']==='ready'
        && count($appointmentTableWidget['data']['rows']??[])>=1
        && (int)($appointmentTableWidget['data']['rows'][0]['id']??0)>0,
    'Salon dashboard table provider must read appointments only from the selected tenant/product/branch.'
);
phase4Assert($appointmentId===$salon->bookAppointment($contexts['salon'],$appointmentInput),'Salon appointment retries must be idempotent.');
$salonLinks=Database::one('SELECT booking_id,customer_profile_id FROM salon_appointments WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=0',[$appointmentId,$tenantIds['salon'],$productIds['salon']]);
$salonResourceId=(int)Database::scalar('SELECT resource_id FROM salon_staff WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=0',[$staffId,$tenantIds['salon'],$productIds['salon']]);
phase4Assert((int)($salonLinks['booking_id']??0)>0&&(int)($salonLinks['customer_profile_id']??0)===$customerId,'Salon appointments must link to shared Booking and explicit CRM customer records.');
phase4Assert((int)Database::scalar('SELECT COUNT(*) FROM booking_resources WHERE booking_id=? AND resource_id=?',[(int)$salonLinks['booking_id'],$salonResourceId])===1,'Salon staff must be allocated as a shared Resource.');
$conflictingSalonInput=$appointmentInput;$conflictingSalonInput['idempotency_key']='salon-appt-key-0002';
phase4Expect(DomainException::class,static function()use($salon,$contexts,$conflictingSalonInput):void{
    $salon->bookAppointment($contexts['salon'],$conflictingSalonInput);
},'A distinct salon appointment must not overlap an already booked shared staff resource.');
$salonRescheduledStart=$starts->modify('+2 hours');
$salon->rescheduleAppointment($contexts['salon'],$appointmentId,$salonRescheduledStart->format('Y-m-d H:i:s'));
$rescheduledRow=Database::one('SELECT starts_at,ends_at FROM salon_appointments WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=0',[$appointmentId,$tenantIds['salon'],$productIds['salon']]);
phase4Assert($rescheduledRow['starts_at']===$salonRescheduledStart->format('Y-m-d H:i:s'),'Salon rescheduling must update the domain appointment.');
phase4Assert((string)Database::scalar('SELECT starts_at FROM bookings WHERE id=?',[(int)$salonLinks['booking_id']])===$rescheduledRow['starts_at'],'Salon rescheduling must atomically update the shared Booking.');
$conflictAfterReschedule=$appointmentInput;$conflictAfterReschedule['idempotency_key']='salon-appt-key-0003';$conflictAfterReschedule['starts_at']=$salonRescheduledStart->format('Y-m-d H:i:s');
phase4Expect(DomainException::class,static function()use($salon,$contexts,$conflictAfterReschedule):void{$salon->bookAppointment($contexts['salon'],$conflictAfterReschedule);},'The rescheduled slot must remain protected by the shared Resource engine.');

$salon->transitionAppointment($contexts['salon'],$appointmentId,'completed');
$eventRouting->saveRoute($contexts['salon'],['event_key'=>'workflow.transitioned','aggregate_type'=>'salon_appointment','action_key'=>'status.changed','template_key'=>'appointment.reminder']);
$salonEventDispatch=$eventRouting->process($contexts['salon'],100);
$salonWorkflowEventId=(int)Database::scalar("SELECT id FROM domain_event_outbox WHERE tenant_id=? AND product_id=? AND branch_id=0 AND event_key='workflow.transitioned' AND aggregate_type='salon_appointment' AND aggregate_id=? ORDER BY id DESC LIMIT 1",[$tenantIds['salon'],$productIds['salon'],$appointmentId]);
phase4Assert($salonWorkflowEventId>0&&(int)Database::scalar('SELECT COUNT(*) FROM notification_outbox WHERE tenant_id=? AND product_id=? AND idempotency_key=?',[$tenantIds['salon'],$productIds['salon'],'domain-event:'.$salonWorkflowEventId])===1&&$salonEventDispatch['notifications_enqueued']>=1,'Salon appointment workflow events must route through the shared notification outbox using the explicit CRM link and consent.');

$sharedSalonBookingStatus=(string)Database::scalar('SELECT b.status FROM bookings b JOIN salon_appointments a ON a.booking_id=b.id WHERE a.id=? AND a.tenant_id=? AND a.product_id=? AND a.branch_id=0',[$appointmentId,$tenantIds['salon'],$productIds['salon']]);
phase4Assert($sharedSalonBookingStatus==='completed','Salon completion must transition the shared Booking in the same transaction.');
$commissions=$salon->commissions($contexts['salon']);
phase4Assert(count($commissions)===1&&(int)$commissions[0]['commission_amount']===150000,'Completed salon appointments must create the expected commission.');
$salon->transitionAppointment($contexts['salon'],$appointmentId,'completed');
phase4Assert(count($salon->commissions($contexts['salon']))===1,'Completing an appointment twice must not duplicate commission.');
$noShowAppointmentInput=$appointmentInput;
$noShowAppointmentInput['idempotency_key']='salon-no-show-0001';
$noShowAppointmentInput['starts_at']=$starts->modify('+4 hours')->format('Y-m-d H:i:s');
$noShowAppointmentId=$salon->bookAppointment($contexts['salon'],$noShowAppointmentInput);
$salon->transitionAppointment($contexts['salon'],$noShowAppointmentId,'no_show');
$noShowBookingId=(int)Database::scalar('SELECT booking_id FROM salon_appointments WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=0',[$noShowAppointmentId,$tenantIds['salon'],$productIds['salon']]);
phase4Assert($noShowBookingId>0&&(string)Database::scalar('SELECT status FROM bookings WHERE id=? AND tenant_id=? AND product_id=?',[$noShowBookingId,$tenantIds['salon'],$productIds['salon']])==='no_show','Salon no-show must synchronize the shared Booking and release staff capacity.');
phase4Expect(DomainException::class,static function()use($salon,$contexts,$noShowAppointmentId,$starts):void{$salon->rescheduleAppointment($contexts['salon'],$noShowAppointmentId,$starts->modify('+5 hours')->format('Y-m-d H:i:s'));},'A salon appointment marked no-show must not be rescheduled as active.');
$salonBranchId=(new BranchService())->create($tenantIds['salon'],'Salon Branch','salon-branch');
$salonBranchContext=TenantContext::resolve($ownerId,$tenantIds['salon'],$salonBranchId,$productIds['salon']);
phase4Expect(DomainException::class,static function()use($customerEngine,$salonBranchContext,$customerId):void{
    $customerEngine->get($salonBranchContext,$customerId);
},'Branch-scoped customer profiles must not leak into another branch.');
$branchServiceId=$salon->createService($salonBranchContext,['code'=>'branch-service','name'=>'Branch Service','duration_minutes'=>30,'price'=>100000]);
$branchStaffId=$salon->createStaff($salonBranchContext,['display_name'=>'Branch Stylist','commission_percent'=>'10.00']);
for($weekday=1;$weekday<=7;$weekday++)$salon->addStaffShift($salonBranchContext,$branchStaffId,$weekday,'08:00','20:00');
$crossBranchStart=$staffStart->modify('+7 days');
$crossBranchEnd=$crossBranchStart->modify('+60 minutes');
$crossBranchAssignment=$staffEngine->assign($salonBranchContext,$salonStaffProfileId,'salon_appointment',99001,'P4-MULTIBRANCH-001','staff-branch-key-0001','Tenant-wide stylist in child branch',$crossBranchStart->format('Y-m-d H:i:s'),$crossBranchEnd->format('Y-m-d H:i:s'));
$crossBranchBooking=(int)Database::scalar('SELECT booking_id FROM staff_assignments WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?',[$crossBranchAssignment,$tenantIds['salon'],$productIds['salon'],$salonBranchId]);
phase4Assert($crossBranchBooking>0&&(int)Database::scalar('SELECT COUNT(*) FROM booking_resources WHERE booking_id=? AND resource_id=(SELECT resource_id FROM staff_profiles WHERE id=?)',[$crossBranchBooking,$salonStaffProfileId])===1,'Tenant-wide workforce profiles must be schedulable from authorized child branches through shared Resource booking.');
$branchStart=(new DateTimeImmutable('+4 days'))->setTime(11,0,0);
$branchAppointmentId=$salon->bookAppointment($salonBranchContext,[
    'service_id'=>$branchServiceId,'staff_id'=>$branchStaffId,'customer_name'=>'Branch Customer',
    'starts_at'=>$branchStart->format('Y-m-d H:i:s')
]);
$salon->transitionAppointment($salonBranchContext,$branchAppointmentId,'completed');
phase4Assert(count($salon->commissions($contexts['salon']))===1,'Branch commissions must not leak into tenant-wide branch-zero scope.');
phase4Assert(count($salon->commissions($salonBranchContext))===1,'Branch commission must be visible in its own branch.');

// A tenant-wide staff member (branch_id=0) must not be double-booked
// by creating one appointment from the default branch and another from a child branch.
$sharedStaffStart=(new DateTimeImmutable('+6 days'))->setTime(14,0,0);
$salon->bookAppointment($contexts['salon'],[
    'service_id'=>$serviceId,'staff_id'=>$staffId,'customer_name'=>'Shared Staff Main Branch',
    'starts_at'=>$sharedStaffStart->format('Y-m-d H:i:s')
]);
phase4Expect(DomainException::class,static function()use($salon,$salonBranchContext,$serviceId,$staffId,$sharedStaffStart):void{
    $salon->bookAppointment($salonBranchContext,[
        'service_id'=>$serviceId,'staff_id'=>$staffId,'customer_name'=>'Shared Staff Child Branch',
        'starts_at'=>$sharedStaffStart->format('Y-m-d H:i:s')
    ]);
},'Tenant-wide salon staff must not receive overlapping appointments across branches.');

$education=new EducationService();
$studentFormHandler=new EducationStudentCreateFormHandler();
$studentId=(int)$studentFormHandler->create($contexts['education'],['student_code'=>'STU-001','full_name'=>'Student One','phone'=>'09121111111'])['id'];
phase4Assert(
    (int)Database::scalar("SELECT COUNT(*) FROM audit_events WHERE tenant_id=? AND actor_user_id=? AND event_key='education.student.created' AND subject_id=?",[$tenantIds['education'],$ownerId,$studentId])===1,
    'Education student creation must be atomically audited.'
);

$studentFormHandler->update($contexts['education'],$studentId,[
    'student_code'=>'STU-001','full_name'=>'Student One Updated','phone'=>'09122222222','email'=>'student@example.test'
]);
phase4Assert(
    (string)Database::scalar('SELECT full_name FROM education_students WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?',[$studentId,$tenantIds['education'],$productIds['education'],0])==='Student One Updated'
        && (int)Database::scalar("SELECT COUNT(*) FROM audit_events WHERE tenant_id=? AND actor_user_id=? AND event_key='education.student.updated' AND subject_id=?",[$tenantIds['education'],$ownerId,$studentId])===1,
    'Education student update must be branch-scoped and atomically audited.'
);
phase4Expect(DomainException::class,static function()use($education,$educationBranchContext,$studentId):void{
    $education->updateStudent($educationBranchContext,$studentId,['full_name'=>'Cross Branch','student_code'=>'STU-001','phone'=>'','email'=>'']);
},'Education student update must reject records from another branch.');

$educationDashboardProviders=DashboardWidgetProviderRegistry::create('education-management');
$educationRecordsTable=$educationDashboardProviders->resolve(
    ['id'=>'records-table','type'=>'table','title'=>'Students'],
    $contexts['education']
);
$educationTodayRecords=$educationDashboardProviders->resolve(
    ['id'=>'today-records','type'=>'stat','title'=>'Students created today'],
    $contexts['education']
);
phase4Assert(
    $educationRecordsTable['state']==='ready'
        && ($educationRecordsTable['data']['rows'][0]['code']??'')==='STU-001'
        && !array_key_exists('phone',$educationRecordsTable['data']['rows'][0]??[])
        && !array_key_exists('full_name',$educationRecordsTable['data']['rows'][0]??[]),
    'Education dashboard must expose student reference/status without personal contact details.'
);
phase4Assert(
    $educationTodayRecords['state']==='ready' && (int)$educationTodayRecords['data']['value']>=1,
    'Education dashboard must count newly created students only within the selected tenant/product/branch.'
);
$educationCustomerId=$customerEngine->create($contexts['education'],['display_name'=>'Student One','phone'=>'09121111111']);
$education->linkStudentCustomer($contexts['education'],$studentId,$educationCustomerId);
$courseId=$education->createCourse($contexts['education'],['code'=>'php-basics','title'=>'PHP Basics','duration_weeks'=>4,'price'=>2000000]);
$education->setCourseStatus($contexts['education'],$courseId,'published');
$classStart=(new DateTimeImmutable('+3 days'))->setTime(9,0,0);
$classEnd=$classStart->modify('+60 minutes');
$classId=$education->createClass($contexts['education'],[
    'course_id'=>$courseId,'title'=>'PHP Basics - Group A','instructor_name'=>'Instructor',
    'starts_at'=>$classStart->format('Y-m-d H:i:s'),'ends_at'=>$classEnd->format('Y-m-d H:i:s'),'capacity'=>1
]);
$classroomResourceId=$resourceEngine->createResource($contexts['education'],['resource_type'=>'classroom','code'=>'EDU-ROOM-01','name'=>'Classroom 01','capacity_units'=>10,'availability_mode'=>'scheduled']);
$instructorResourceId=$resourceEngine->createResource($contexts['education'],['resource_type'=>'staff','code'=>'EDU-INSTRUCTOR-01','name'=>'Instructor','capacity_units'=>1,'availability_mode'=>'scheduled']);
Database::insert('INSERT INTO staff_profiles(tenant_id,product_id,branch_id,resource_id,display_name,job_title,employment_type,created_by) VALUES(?,?,?,?,?,?,?,?)',[$tenantIds['education'],$productIds['education'],0,$instructorResourceId,'Instructor','Teacher','contractor',$ownerId]);
for($weekday=1;$weekday<=7;$weekday++){
    Database::insert('INSERT INTO resource_availability_rules(tenant_id,product_id,resource_id,weekday,opens_at,closes_at) VALUES(?,?,?,?,?,?)',[$tenantIds['education'],$productIds['education'],$classroomResourceId,$weekday,'08:00:00','20:00:00']);
    Database::insert('INSERT INTO resource_availability_rules(tenant_id,product_id,resource_id,weekday,opens_at,closes_at) VALUES(?,?,?,?,?,?)',[$tenantIds['education'],$productIds['education'],$instructorResourceId,$weekday,'08:00:00','20:00:00']);
}
$educationFormsBeforeLink=\App\Dashboard\DashboardFormCatalog::build($contexts['education']);
$educationFormIdsBeforeLink=array_map(static fn($form):string=>$form->id,$educationFormsBeforeLink['definitions']->forProduct('education-management'));
phase4Assert(
    in_array('course-create',$educationFormIdsBeforeLink,true)
    && in_array('course-status',$educationFormIdsBeforeLink,true)
    && in_array('class-create',$educationFormIdsBeforeLink,true)
    && in_array('class-transition',$educationFormIdsBeforeLink,true)
    && in_array('class-resource-link',$educationFormIdsBeforeLink,true)
    && in_array('attendance-mark',$educationFormIdsBeforeLink,true),
    'Education Forms Engine must expose course, class, resource-link and attendance operations using scoped server-generated options. Found: '.implode(',', $educationFormIdsBeforeLink)
);
$classBooking=$education->linkClassBooking($contexts['education'],$classId,['classroom_resource_id'=>$classroomResourceId,'instructor_resource_id'=>$instructorResourceId]);
phase4Assert((int)$classBooking['booking_id']>0,'Education class must reserve an actual classroom and instructor.');
$educationClassesTable=$educationDashboardProviders->resolve(['id'=>'classes-table','type'=>'table','title'=>'Classes'],$contexts['education']);
phase4Assert($educationClassesTable['state']==='ready'&&($educationClassesTable['data']['rows'][0]['title']??'')==='PHP Basics - Group A','Education operations page must load tenant/product/branch-scoped classes.');
$enrollmentId=$education->enroll($contexts['education'],$classId,$studentId);
$educationFormsAfterEnrollment=\App\Dashboard\DashboardFormCatalog::build($contexts['education']);
$educationFormIdsAfterEnrollment=array_map(static fn($form):string=>$form->id,$educationFormsAfterEnrollment['definitions']->forProduct('education-management'));
phase4Assert(in_array('class-enroll',$educationFormIdsAfterEnrollment,true)&&in_array('enrollment-transfer',$educationFormIdsAfterEnrollment,true),'Education Forms Engine must expose enrollment and transfer only when scoped class/student records exist.');
$educationEnrollmentsTable=$educationDashboardProviders->resolve(['id'=>'enrollments-table','type'=>'table','title'=>'Enrollments'],$contexts['education']);
phase4Assert($educationEnrollmentsTable['state']==='ready'&&count($educationEnrollmentsTable['data']['rows'])===1,'Education operations page must list enrollments through the selected class branch only.');
$secondStudent=$education->createStudent($contexts['education'],['student_code'=>'STU-002','full_name'=>'Student Two']);
$secondCustomerId=$customerEngine->create($contexts['education'],['display_name'=>'Student Two','phone'=>'09122222222']);
$unlinkedStudentForms=\App\Dashboard\DashboardFormCatalog::build($contexts['education']);
$unlinkedStudentFormIds=array_map(static fn($form):string=>$form->id,$unlinkedStudentForms['definitions']->forProduct('education-management'));
phase4Assert(in_array('student-link-customer',$unlinkedStudentFormIds,true),'Education must expose a CRM-link form for active students that are not yet linked.');
(new \App\Dashboard\EducationWorkflowFormHandler('student.link-customer'))->create($contexts['education'],['student_id'=>$secondStudent,'customer_id'=>$secondCustomerId]);
phase4Assert((int)Database::scalar("SELECT COUNT(*) FROM industry_record_links WHERE tenant_id=? AND product_id=? AND branch_id=0 AND industry_slug='education-student' AND record_id=? AND customer_profile_id=?",[$tenantIds['education'],$productIds['education'],$secondStudent,$secondCustomerId])===1,'Education student CRM linking must use the domain service and scoped aggregate link.');
$education->archiveStudent($contexts['education'],$secondStudent);
phase4Assert(
    (string)Database::scalar('SELECT status FROM education_students WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?',[$secondStudent,$tenantIds['education'],$productIds['education'],0])==='archived'
        && (int)Database::scalar("SELECT COUNT(*) FROM audit_events WHERE tenant_id=? AND actor_user_id=? AND event_key='education.student.archived' AND subject_id=?",[$tenantIds['education'],$ownerId,$secondStudent])===1,
    'Education student archive must preserve the row and create an audit event.'
);

phase4Expect(DomainException::class,static function()use($education,$contexts,$classId,$secondStudent):void{
    $education->enroll($contexts['education'],$classId,$secondStudent);
},'Class capacity must be enforced under a row lock.');
$education->markAttendance($contexts['education'],$classId,$studentId,$classStart->format('Y-m-d'),'present','First session');
$attendance=$education->attendance($contexts['education'],$classId,$classStart->format('Y-m-d'));
phase4Assert(count($attendance)===1&&$attendance[0]['status']==='present','Attendance must be recorded and readable within the class scope.');
$educationAttendanceTable=$educationDashboardProviders->resolve(
    ['id'=>'attendance-table','type'=>'table','title'=>'Attendance'],
    $contexts['education']
);
phase4Assert(
    $educationAttendanceTable['state']==='ready'
        && ($educationAttendanceTable['data']['rows'][0]['full_name']??'')==='Student One Updated'
        && ($educationAttendanceTable['data']['rows'][0]['status']??'')==='حاضر'
        && ($educationAttendanceTable['data']['rows'][0]['class_title']??'')==='PHP Basics - Group A',
    'Education dashboard attendance history must expose only scoped attendance with localized status labels.'
);
$classTwoStart=$classStart->modify('+30 days');$classTwoEnd=$classTwoStart->modify('+60 minutes');
$classTwoId=$education->createClass($contexts['education'],['course_id'=>$courseId,'title'=>'PHP Basics - Group B','instructor_name'=>'Instructor','starts_at'=>$classTwoStart->format('Y-m-d H:i:s'),'ends_at'=>$classTwoEnd->format('Y-m-d H:i:s'),'capacity'=>2]);
$classTwoBooking=$education->linkClassBooking($contexts['education'],$classTwoId,['classroom_resource_id'=>$classroomResourceId,'instructor_resource_id'=>$instructorResourceId]);
$transferredEnrollmentId=$education->transferEnrollment($contexts['education'],$enrollmentId,$classTwoId);
phase4Assert($transferredEnrollmentId>0&&(string)Database::scalar('SELECT status FROM education_enrollments WHERE id=?',[$enrollmentId])==='canceled'&&(int)Database::scalar("SELECT COUNT(*) FROM education_enrollments WHERE class_id=? AND student_id=? AND status='active'",[$classTwoId,$studentId])===1,'Education transfer must preserve the source enrollment and atomically create the target enrollment.');
$education->transitionClass($contexts['education'],$classTwoId,'in_progress');
$education->transitionClass($contexts['education'],$classTwoId,'completed','Class completed');


$crmEngine=new CustomerCRMService();
$crmCustomerId=$crmEngine->create($contexts['restaurant'],['display_name'=>'CRM Timeline Customer','phone'=>'09120000001']);
$notificationService=new NotificationService();
$notificationService->createTemplate($contexts['restaurant'],['template_key'=>'kitchen.status','channel'=>'sms','purpose'=>'transactional','body_template'=>'Kitchen ticket {{record_reference}}: {{record_status}}']);
$crmEngine->setPreference($contexts['restaurant'],$crmCustomerId,'sms','transactional',true,'kitchen_event_test_opt_in');
$crmEngine->linkOperationalAggregate($contexts['restaurant'],'kitchen_ticket',$ticketId,$crmCustomerId);
$eventRouting->saveRoute($contexts['restaurant'],['event_key'=>'workflow.transitioned','aggregate_type'=>'kitchen_ticket','action_key'=>'status.changed','template_key'=>'kitchen.status']);
$kitchenDispatch=$eventRouting->process($contexts['restaurant'],50);
$kitchenEventId=(int)Database::scalar("SELECT id FROM domain_event_outbox WHERE tenant_id=? AND product_id=? AND branch_id=0 AND event_key='workflow.transitioned' AND aggregate_type='kitchen_ticket' AND aggregate_id=? ORDER BY id DESC LIMIT 1",[$tenantIds['restaurant'],$productIds['restaurant'],$ticketId]);
phase4Assert($kitchenEventId>0&&(int)Database::scalar('SELECT COUNT(*) FROM notification_outbox WHERE tenant_id=? AND product_id=? AND idempotency_key=?',[$tenantIds['restaurant'],$productIds['restaurant'],'domain-event:'.$kitchenEventId])===1,'Kitchen ticket events must route through an explicit CRM link and consent exactly once.');
phase4Assert($kitchenDispatch['notifications_enqueued']>=1,'Kitchen ticket consumer must enqueue a consent-checked notification.');

$notificationService->createTemplate($contexts['education'],['template_key'=>'education.enrollment','channel'=>'sms','purpose'=>'transactional','body_template'=>'Enrollment {{record_reference}}: {{record_status}}']);
$crmEngine->setPreference($contexts['education'],$educationCustomerId,'sms','transactional',true,'education_event_test_opt_in');
$crmEngine->linkOperationalAggregate($contexts['education'],'education_student',$studentId,$educationCustomerId);
$eventRouting->saveRoute($contexts['education'],['event_key'=>'workflow.transitioned','aggregate_type'=>'education_enrollment','action_key'=>'status.changed','template_key'=>'education.enrollment']);
$educationDispatch=$eventRouting->process($contexts['education'],50);
$educationEventId=(int)Database::scalar("SELECT id FROM domain_event_outbox WHERE tenant_id=? AND product_id=? AND branch_id=0 AND event_key='workflow.transitioned' AND aggregate_type='education_enrollment' AND aggregate_id=? ORDER BY id DESC LIMIT 1",[$tenantIds['education'],$productIds['education'],$enrollmentId]);
phase4Assert($educationEventId>0&&(int)Database::scalar('SELECT COUNT(*) FROM notification_outbox WHERE tenant_id=? AND product_id=? AND idempotency_key=?',[$tenantIds['education'],$productIds['education'],'domain-event:'.$educationEventId])===1,'Education enrollment events must route through the student CRM link and consent exactly once.');
phase4Assert($educationDispatch['notifications_enqueued']>=1,'Education enrollment consumer must enqueue a consent-checked notification.');

$vipTagId=$crmEngine->createTag($contexts['restaurant'],'vip','VIP');
$tagAssignmentId=$crmEngine->assignTag($contexts['restaurant'],$crmCustomerId,$vipTagId);
phase4Assert($tagAssignmentId===$crmEngine->assignTag($contexts['restaurant'],$crmCustomerId,$vipTagId),'Customer tag assignment must be idempotent.');
phase4Assert(count($crmEngine->customerTags($contexts['restaurant'],$crmCustomerId))===1,'Assigned customer tag must be visible in the same product and branch.');
$interactionId=$crmEngine->recordInteraction($contexts['restaurant'],$crmCustomerId,['interaction_type'=>'call','summary'=>'Follow-up call completed','idempotency_key'=>'crm-call-key-0001']);
$interactionReplay=$crmEngine->recordInteraction($contexts['restaurant'],$crmCustomerId,['interaction_type'=>'call','summary'=>'Follow-up call completed','idempotency_key'=>'crm-call-key-0001']);
phase4Assert($interactionId===$interactionReplay&&count($crmEngine->interactions($contexts['restaurant'],$crmCustomerId))===1,'Customer interaction timeline must be append-only and idempotent.');
phase4Expect(DomainException::class,static function()use($crmEngine,$branchContext,$crmCustomerId,$vipTagId):void{
    $crmEngine->assignTag($branchContext,$crmCustomerId,$vipTagId);
},'Customer tags must not cross branch scope.');
phase4Expect(DomainException::class,static function()use($crmEngine,$otherContext,$crmCustomerId):void{
    $crmEngine->interactions($otherContext,$crmCustomerId);
},'Customer interaction timeline must not cross tenant scope.');
$crmEngine->removeTag($contexts['restaurant'],$crmCustomerId,$vipTagId);
phase4Assert(count($crmEngine->customerTags($contexts['restaurant'],$crmCustomerId))===0,'Customer tag removal must affect only the scoped assignment.');

// Product-owned menu/order isolation. Legacy ownership is never inferred.
$menuService=new MenuProductService();
$menuId=$menuService->create($contexts['restaurant'],'Restaurant primary menu');
$catId=Database::insert('INSERT INTO categories(tenant_id,menu_id,name,is_active) VALUES(?,?,?,1)',[$tenantIds['restaurant'],$menuId,'Hot drinks']);
$itemId=Database::insert('INSERT INTO products(tenant_id,category_id,name,price,is_available) VALUES(?,?,?,?,1)',[$tenantIds['restaurant'],$catId,'Menu-owned espresso',250]);
$placed=OrderService::place($tenantIds['restaurant'],['items'=>[['id'=>$itemId,'qty'=>1]]],$menuId);
$restaurantDashboardProviders=DashboardWidgetProviderRegistry::create('restaurant-management');
$todayOrdersWidget=$restaurantDashboardProviders->resolve(
    ['id'=>'today-orders','type'=>'stat','title'=>'Today orders'],
    $contexts['restaurant']
);
phase4Assert(
    $todayOrdersWidget['state']==='ready' && (int)$todayOrdersWidget['data']['value']>=1,
    'Restaurant dashboard stat provider must count product-owned orders in the current branch.'
);
$branchOrdersWidget=$restaurantDashboardProviders->resolve(
    ['id'=>'today-orders','type'=>'stat','title'=>'Today orders'],
    $branchContext
);
phase4Assert(
    $branchOrdersWidget['state']==='ready' && (int)$branchOrdersWidget['data']['value']===0,
    'Dashboard stat provider must not leak tenant-wide orders into a different branch.'
);
$orderTableWidget=$restaurantDashboardProviders->resolve(
    ['id'=>'orders-table','type'=>'table','title'=>'Orders'],
    $contexts['restaurant']
);
phase4Assert(
    $orderTableWidget['state']==='ready' && count($orderTableWidget['data']['rows']??[])>=1,
    'Restaurant dashboard table provider must resolve product-owned orders.'
);
phase4Assert(($placed['ok']??false)===true,'Product-owned menu must accept its own items.');
$retryInput=['items'=>[['id'=>$itemId,'qty'=>1]],'idempotency_key'=>'order-retry-0001'];
$retryFirst=OrderService::place($tenantIds['restaurant'],$retryInput,$menuId);
$retrySecond=OrderService::place($tenantIds['restaurant'],$retryInput,$menuId);
phase4Assert(($retryFirst['ok']??false)===true&&($retryFirst['idempotent_replay']??true)===false&&($retrySecond['idempotent_replay']??false)===true&&(int)$retryFirst['order']['id']===(int)$retrySecond['order']['id'],'Public order retries with the same product-scoped idempotency key must return the original order.');
$orderRaceResults=phase4ConcurrentRace('order',$contexts['restaurant'],$menuId,null,null,$itemId);
$orderRacePayloads=array_map(static fn(array $result):array=>json_decode((string)$result['stdout'],true)??[],$orderRaceResults);
$orderRaceIds=array_values(array_unique(array_map(static fn(array $result):int=>(int)($result['order_id']??0),$orderRacePayloads)));
phase4Assert(count($orderRaceIds)===1&&$orderRaceIds[0]>0&&count(array_filter($orderRacePayloads,static fn(array $result):bool=>(bool)($result['idempotent_replay']??false)))===3,'Four concurrent identical public order requests must converge on one order with three safe replays.');
phase4Assert((int)Database::scalar('SELECT COUNT(*) FROM order_items WHERE order_id=?',[$orderRaceIds[0]])===1,'Concurrent idempotent order retries must not duplicate order lines.');
$changedRetryInput=$retryInput;$changedRetryInput['items']=[['id'=>$itemId,'qty'=>2]];
$changedRetry=OrderService::place($tenantIds['restaurant'],$changedRetryInput,$menuId);
phase4Assert(($changedRetry['ok']??true)===false,'An idempotency key must reject a changed order payload.');
$partialCart=OrderService::place($tenantIds['restaurant'],['items'=>[['id'=>$itemId,'qty'=>1],['id'=>0,'qty'=>1]]],$menuId);
phase4Assert(($partialCart['ok']??true)===false,'Malformed cart lines must reject the whole order instead of being silently skipped.');
$duplicateOverLimit=OrderService::place($tenantIds['restaurant'],['items'=>[['id'=>$itemId,'qty'=>60],['id'=>$itemId,'qty'=>40]]],$menuId);
phase4Assert(($duplicateOverLimit['ok']??true)===false,'Duplicate lines must not bypass per-item quantity limits.');
$stored=Database::one('SELECT saas_product_id,menu_id FROM orders WHERE id=?',[(int)$placed['order']['id']]);
phase4Assert((int)$stored['saas_product_id']===$productIds['restaurant']&&(int)$stored['menu_id']===$menuId,'New order must inherit SaaS product ownership from its menu.');
$editItem=Database::insert('INSERT INTO products(tenant_id,category_id,name,price,is_available) VALUES(?,?,?,?,1)',[$tenantIds['restaurant'],$catId,'Menu-owned tea',400]);
$edited=OrderService::updateItems((int)$placed['order']['id'],$tenantIds['restaurant'],$productIds['restaurant'],0,[['id'=>$itemId,'qty'=>2],['id'=>$editItem,'qty'=>1]],$ownerId);
phase4Assert(($edited['ok']??false)===true&&($edited['idempotent_replay']??true)===false&&(int)$edited['order']['total']===900,'Pending product-owned orders must support atomic item correction using database prices.');
$editedReplay=OrderService::updateItems((int)$placed['order']['id'],$tenantIds['restaurant'],$productIds['restaurant'],0,[['id'=>$itemId,'qty'=>2],['id'=>$editItem,'qty'=>1]],$ownerId);
phase4Assert(($editedReplay['ok']??false)===true&&($editedReplay['idempotent_replay']??false)===true&&(int)$editedReplay['order']['total']===900,'Replaying the same order correction must not rewrite price snapshots or duplicate audit events.');
$correctionAudit=json_decode((string)Database::scalar("SELECT payload_json FROM audit_events WHERE tenant_id=? AND event_key='order.items.corrected' AND subject_id=? ORDER BY id DESC LIMIT 1",[$tenantIds['restaurant'],(int)$placed['order']['id']]),true);
phase4Assert(is_array($correctionAudit)&&count($correctionAudit['before']??[])===1&&count($correctionAudit['after']??[])===2,'Order correction audit must preserve before/after item snapshots.');
$editedLines=Database::all('SELECT product_id,quantity FROM order_items WHERE order_id=? ORDER BY product_id',[(int)$placed['order']['id']]);
phase4Assert(count($editedLines)===2,'Order correction must replace the item set atomically.');
$otherMenu=$menuService->create($contexts['restaurant'],'Restaurant second menu');
$otherCat=Database::insert('INSERT INTO categories(tenant_id,menu_id,name,is_active) VALUES(?,?,?,1)',[$tenantIds['restaurant'],$otherMenu,'Desserts']);
$otherItem=Database::insert('INSERT INTO products(tenant_id,category_id,name,price,is_available) VALUES(?,?,?,?,1)',[$tenantIds['restaurant'],$otherCat,'Menu-owned cake',300]);
$badEdit=OrderService::updateItems((int)$placed['order']['id'],$tenantIds['restaurant'],$productIds['restaurant'],0,[['id'=>$itemId,'qty'=>1],['id'=>$otherItem,'qty'=>1]],$ownerId);
phase4Assert(($badEdit['ok']??true)===false,'Order correction must reject items from another menu.');
$orderWorkflowDefinition=OrderService::dashboardWorkflowDefinition($contexts['restaurant']);
$orderWorkflowDetail=OrderService::dashboardDetail($contexts['restaurant'],(int)$placed['order']['id']);
phase4Assert(
    in_array('confirmed',$orderWorkflowDefinition['transitions']['pending']??[],true)
        && (int)($orderWorkflowDetail['id']??0)===(int)$placed['order']['id'],
    'Restaurant Dashboard Engine metadata and detail reads must reuse the order service lifecycle.'
);
$confirmedEdit=OrderService::updateStatus((int)$placed['order']['id'],$tenantIds['restaurant'],'confirmed',$ownerId,$productIds['restaurant'],0,$contexts['restaurant']);
phase4Assert(($confirmedEdit['ok']??false)===true,'Product-scoped order status transition must succeed.');
phase4Assert(
    (int)Database::scalar("SELECT COUNT(*) FROM workflow_event_history WHERE tenant_id=? AND product_id=? AND branch_id=0 AND subject_type='order' AND subject_id=?",[$tenantIds['restaurant'],$productIds['restaurant'],(int)$placed['order']['id']])===1,
    'Product-scoped order status changes must write workflow history inside the transition transaction.'
);
$lateEdit=OrderService::updateItems((int)$placed['order']['id'],$tenantIds['restaurant'],$productIds['restaurant'],0,[['id'=>$itemId,'qty'=>1]],$ownerId);
phase4Assert(($lateEdit['ok']??true)===false,'Order items must become immutable after confirmation.');
$cross=OrderService::place($tenantIds['restaurant'],['items'=>[['id'=>$otherItem,'qty'=>1]]],$menuId);
phase4Assert(($cross['ok']??true)===false,'Product-owned menu must reject another menu items.');
$menuModel=new \App\Models\Menu();
$adminMenuId=$menuModel->createForTenantProduct($tenantIds['restaurant'],$productIds['restaurant'],'Admin product menu');
phase4Assert($menuModel->findForTenantProduct($adminMenuId,$tenantIds['restaurant'],$productIds['restaurant'])!==null,'Admin-created menus must retain explicit SaaS product ownership.');
$ownedMenus=$menuModel->forTenantProduct($tenantIds['restaurant'],$productIds['restaurant']);
phase4Assert(count($ownedMenus)>=3,'Product menu listing must include only menus owned by the selected product.');
$publicMenu=$menuModel->publishedByQr((string)Database::scalar('SELECT qr_token FROM menus WHERE id=?',[$menuId]));
phase4Assert($publicMenu!==null&&(int)$publicMenu['saas_product_id']===$productIds['restaurant'],'Public QR lookup must resolve an explicitly product-owned menu.');
$legacyQr=bin2hex(random_bytes(16));
$legacy=Database::insert('INSERT INTO menus(tenant_id,name,is_default,is_published,qr_token) VALUES(?,?,0,1,?)',[$tenantIds['restaurant'],'Legacy unassigned menu',$legacyQr]);
phase4Assert($menuModel->publishedByQr($legacyQr)===null,'Unassigned legacy menus must not remain publicly orderable.');
$legacyOrder=OrderService::place($tenantIds['restaurant'],['items'=>[['id'=>$itemId,'qty'=>1]]],$legacy);
phase4Assert(($legacyOrder['ok']??true)===false,'New orders must not be created against unassigned legacy menus.');

$menuService->assignExisting($contexts['restaurant'],$legacy);
phase4Assert((int)Database::scalar('SELECT saas_product_id FROM menus WHERE id=?',[$legacy])===$productIds['restaurant'],'Explicit legacy assignment must persist selected product.');
phase4Expect(DomainException::class,static function()use($menuService,$contexts,$legacy):void{$menuService->assignExisting($contexts['cafe'],$legacy);},'Menu ownership cannot move across SaaS products.');

$otherBranchId=(new BranchService())->create($tenantIds['restaurant'],'Restricted branch','restricted-branch');
$branchService=new BranchService();
$branchService->grantScope($tenantIds['restaurant'],$contexts['restaurant']->membershipId,[$branchId]);
$restrictedBranchContext=TenantContext::resolve($ownerId,$tenantIds['restaurant'],$branchId,$productIds['restaurant']);
$restrictedBranchOptions=$branchService->accessibleFor($restrictedBranchContext);
$restrictedBranchIds=array_map(static fn(array $branch):int=>(int)$branch['id'],$restrictedBranchOptions);
phase4Assert(
    in_array(0,$restrictedBranchIds,true)
        && in_array($branchId,$restrictedBranchIds,true)
        && !in_array($otherBranchId,$restrictedBranchIds,true),
    'Branch selector options must respect selected membership scopes and never expose another branch.'
);
phase4Expect(DomainException::class,static function()use($ownerId,$tenantIds,$otherBranchId,$productIds):void{
    TenantContext::resolve($ownerId,$tenantIds['restaurant'],$otherBranchId,$productIds['restaurant']);
},'Selected branch scope must be enforced again when the submitted branch id is resolved.');

phase4Expect(DomainException::class,static function()use($studentFormHandler,$educationBranchContext,$studentId):void{
    $studentFormHandler->delete($educationBranchContext,$studentId);
},'Education form archive must reject records from another branch.');
phase4Assert(
    (string)Database::scalar('SELECT status FROM education_students WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?',[$studentId,$tenantIds['education'],$productIds['education'],0])!=='archived',
    'A rejected cross-branch archive must leave the source student unchanged.'
);
$studentFormHandler->delete($contexts['education'],$studentId);
phase4Assert(
    (string)Database::scalar('SELECT status FROM education_students WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?',[$studentId,$tenantIds['education'],$productIds['education'],0])==='archived'
        && (int)Database::scalar("SELECT COUNT(*) FROM audit_events WHERE tenant_id=? AND actor_user_id=? AND event_key='education.student.archived' AND subject_id=?",[$tenantIds['education'],$ownerId,$studentId])===1,
    'Education form archive must soft-delete and audit the record after all linked workflows are complete.'
);

$actionRegistry=\App\Dashboard\DashboardActionCatalog::build();
$actionExecutor=new \App\Dashboard\DashboardActionExecutor($actionRegistry);
$createAction=$actionRegistry->get('education-management','student.create')['definition'];
$spoofedArchiveDefinition=\App\Dashboard\DashboardActionDefinition::fromArray(['id'=>'student.archive','product'=>'education-management','title'=>'Spoofed archive','permission'=>'education.students.view','input_schema'=>[],'sensitivity'=>'normal','confirmation'=>false]);
phase4Expect(DomainException::class,static function()use($actionExecutor,$educationBranchContext,$spoofedArchiveDefinition):void{$actionExecutor->execute($educationBranchContext,$spoofedArchiveDefinition,[],bin2hex(random_bytes(16)),'spoofed-action-key-0001');},'Action executor must reject caller-created definitions that do not match the canonical server registry entry.');
$createInput=['full_name'=>'Actions Engine Student','student_code'=>'ACT-STU-01','phone'=>'09120001122','email'=>'actions@example.test'];
$createKey='actions-create-'.bin2hex(random_bytes(12));
$createResult=$actionExecutor->execute($educationBranchContext,$createAction,$createInput,bin2hex(random_bytes(16)),$createKey);
phase4Assert($createResult->status==='success'&&(int)($createResult->data['student_id']??0)>0,'Actions Engine must create a real Education student through its domain service.');
$createdByAction=(int)$createResult->data['student_id'];
$updateAction=$actionRegistry->get('education-management','student.update')['definition'];
$updateResult=$actionExecutor->execute($educationBranchContext,$updateAction,['student_id'=>$createdByAction,'full_name'=>'Actions Engine Student Updated','student_code'=>'ACT-STU-01','phone'=>'09120001123','email'=>'updated-actions@example.test'],bin2hex(random_bytes(16)),'actions-update-'.bin2hex(random_bytes(12)));
phase4Assert($updateResult->status==='success'&&($updateResult->data['updated']??false)===true,'Actions Engine must update a real Education student through its domain service and output contract.');
phase4Assert((string)Database::scalar('SELECT full_name FROM education_students WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?',[$createdByAction,$tenantIds['education'],$productIds['education'],$educationBranchId])==='Actions Engine Student Updated','Education action update must persist only in the selected branch.');
$otherActionBranchId=(new BranchService())->create($tenantIds['education'],'Actions isolation branch','actions-isolation-branch');
$otherActionBranchContext=TenantContext::resolve($ownerId,$tenantIds['education'],$otherActionBranchId,$productIds['education']);
$crossBranchAction=$actionExecutor->execute($otherActionBranchContext,$updateAction,['student_id'=>$createdByAction,'full_name'=>'Cross-branch action tamper','student_code'=>'ACT-STU-01','phone'=>'09120001123','email'=>'updated-actions@example.test'],bin2hex(random_bytes(16)),'actions-cross-branch-0001');
phase4Assert($crossBranchAction->status==='conflict'&&(string)Database::scalar('SELECT full_name FROM education_students WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?',[$createdByAction,$tenantIds['education'],$productIds['education'],$educationBranchId])==='Actions Engine Student Updated','Actions Engine must reject cross-branch record mutation without changing the source record.');

$createReplay=$actionExecutor->execute($educationBranchContext,$createAction,$createInput,bin2hex(random_bytes(16)),$createKey);
phase4Assert($createReplay->status==='success'&&(int)$createReplay->data['student_id']===$createdByAction,'Idempotent replay must return the original operation result without creating a duplicate.');
$payloadConflict=$actionExecutor->execute($educationBranchContext,$createAction,array_merge($createInput,['full_name'=>'Different valid payload']),bin2hex(random_bytes(16)),$createKey);
phase4Assert($payloadConflict->status==='conflict','A reused idempotency key must reject a different valid payload.');
$archiveAction=$actionRegistry->get('education-management','student.archive')['definition'];
$archiveInput=['student_id'=>$createdByAction];$archiveKey='actions-archive-'.bin2hex(random_bytes(12));
$missingConfirmation=$actionExecutor->execute($educationBranchContext,$archiveAction,$archiveInput,bin2hex(random_bytes(16)),$archiveKey);
phase4Assert($missingConfirmation->status==='confirmation_required','Destructive actions must require a fresh confirmation token.');
$confirmation=$actionExecutor->confirmation($educationBranchContext,$archiveAction,$archiveInput,bin2hex(random_bytes(16)));
$archived=$actionExecutor->execute($educationBranchContext,$archiveAction,$archiveInput,bin2hex(random_bytes(16)),$archiveKey,$confirmation);
phase4Assert($archived->status==='success'&&($archived->data['archived']??false)===true,'A confirmed destructive action must dispatch to the domain archive service.');
$replayConfirmation=$actionExecutor->confirmation($educationBranchContext,$archiveAction,$archiveInput,bin2hex(random_bytes(16)));
$archiveReplay=$actionExecutor->execute($educationBranchContext,$archiveAction,$archiveInput,bin2hex(random_bytes(16)),$archiveKey,$replayConfirmation);
phase4Assert($archiveReplay->status==='success'&&(int)$archiveReplay->data['student_id']===$createdByAction,'A confirmed idempotent destructive replay must not repeat the domain mutation.');
phase4Assert((string)Database::scalar('SELECT status FROM education_students WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?',[$createdByAction,$tenantIds['education'],$productIds['education'],$educationBranchId])==='archived','Confirmed student archive must be branch-scoped and persisted.');
$reusedConfirmation=$actionExecutor->execute($educationBranchContext,$archiveAction,$archiveInput,bin2hex(random_bytes(16)),'archive-replay-with-consumed-token-'.bin2hex(random_bytes(6)),$replayConfirmation);
phase4Assert($reusedConfirmation->status==='confirmation_required','A consumed confirmation token must not be replayable under a different idempotency key.');

$educationOtherBranchId=(new BranchService())->create($tenantIds['education'],'Education action isolation branch','education-action-isolation');
$educationOtherBranch=TenantContext::resolve($ownerId,$tenantIds['education'],$educationOtherBranchId,$productIds['education']);
$crossBranchUpdate=$actionExecutor->execute($educationOtherBranch,$updateAction,['student_id'=>$createdByAction,'full_name'=>'Cross Branch Attempt'],bin2hex(random_bytes(16)),'cross-branch-action-'.bin2hex(random_bytes(8)));
phase4Assert($crossBranchUpdate->status==='conflict','Action handlers must preserve exact selected-branch isolation.');
phase4Assert((string)Database::scalar('SELECT status FROM education_students WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?',[$createdByAction,$tenantIds['education'],$productIds['education'],$educationBranchId])==='archived','A cross-branch action attempt must not mutate the source record.');

Database::pdo()->exec("CREATE TABLE IF NOT EXISTS test_dashboard_action_barriers (barrier_id VARCHAR(64) NOT NULL PRIMARY KEY,released TINYINT(1) NOT NULL DEFAULT 0) ENGINE=InnoDB");
Database::pdo()->exec("CREATE TABLE IF NOT EXISTS test_dashboard_action_barrier_workers (barrier_id VARCHAR(64) NOT NULL,worker_key VARCHAR(100) NOT NULL,PRIMARY KEY(barrier_id,worker_key)) ENGINE=InnoDB");
$actionBarrier=bin2hex(random_bytes(12));$concurrentActionId='test.concurrent';$concurrentKey='concurrent-action-'.$actionBarrier;$concurrentPayloadHash=hash('sha256','same-payload');
Database::run('INSERT INTO test_dashboard_action_barriers(barrier_id,released) VALUES(?,0)',[$actionBarrier]);
$actionProcesses=[];
for($workerIndex=1;$workerIndex<=2;$workerIndex++){
    $workerKey='worker-'.$workerIndex;
    $command=[PHP_BINARY,__DIR__.'/DashboardActionIdempotencyWorker.php',(string)$educationBranchContext->tenantId,(string)$educationBranchContext->userId,(string)$educationBranchContext->membershipId,(string)$educationBranchContext->productId,(string)$educationBranchContext->branchId,$concurrentActionId,$concurrentKey,$concurrentPayloadHash,$actionBarrier,$workerKey];
    $pipes=[];$process=proc_open($command,[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,__DIR__);
    if(!is_resource($process))throw new RuntimeException('Could not start Dashboard Action idempotency worker.');
    fclose($pipes[0]);$actionProcesses[]=['process'=>$process,'pipes'=>$pipes];
}
$workerDeadline=microtime(true)+15;
do{$ready=(int)Database::scalar('SELECT COUNT(*) FROM test_dashboard_action_barrier_workers WHERE barrier_id=?',[$actionBarrier]);if($ready===2)break;usleep(10000);}while(microtime(true)<$workerDeadline);
phase4Assert($ready===2,'Both action idempotency workers must reach the synchronization barrier.');
Database::run('UPDATE test_dashboard_action_barriers SET released=1 WHERE barrier_id=?',[$actionBarrier]);
$workerStates=[];
foreach($actionProcesses as $worker){$stdout=trim(stream_get_contents($worker['pipes'][1]));$stderr=trim(stream_get_contents($worker['pipes'][2]));fclose($worker['pipes'][1]);fclose($worker['pipes'][2]);$exitCode=proc_close($worker['process']);phase4Assert($exitCode===0&&$stderr==='','Action idempotency worker failed: '.$stderr);$workerStates[]=$stdout;}
phase4Assert(count(array_filter($workerStates,static fn(string $state):bool=>$state==='started'))===1&&count(array_intersect($workerStates,['processing','replayed']))===1,'Concurrent requests sharing one idempotency key must produce exactly one execution owner.');
phase4Assert((string)Database::scalar("SELECT status FROM dashboard_action_idempotency WHERE tenant_id=? AND product_id=? AND branch_id=? AND user_id=? AND action_id=? AND idempotency_key=?",[$educationBranchContext->tenantId,$educationBranchContext->productId,$educationBranchContext->branchId,$educationBranchContext->userId,$concurrentActionId,$concurrentKey])==='completed','The winning concurrent idempotency operation must persist its completed result.');
Database::run('DELETE FROM dashboard_action_idempotency WHERE tenant_id=? AND product_id=? AND branch_id=? AND user_id=? AND action_id=? AND idempotency_key=?',[$educationBranchContext->tenantId,$educationBranchContext->productId,$educationBranchContext->branchId,$educationBranchContext->userId,$concurrentActionId,$concurrentKey]);
Database::run('DELETE FROM test_dashboard_action_barrier_workers WHERE barrier_id=?',[$actionBarrier]);
Database::run('DELETE FROM test_dashboard_action_barriers WHERE barrier_id=?',[$actionBarrier]);



Database::pdo()->exec('DROP TABLE IF EXISTS test_inventory_concurrency_workers');
Database::pdo()->exec('DROP TABLE IF EXISTS test_inventory_concurrency_barriers');

echo "Industry Products integration tests passed.\n";