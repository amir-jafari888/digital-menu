<?php
declare(strict_types=1);

require dirname(__DIR__,2).'/app/bootstrap.php';

use App\Core\Database;
use App\Core\TenantContext;
use App\Services\InventoryService;
use App\Services\InventoryEngineService;
use App\Services\ResourceBookingService;
use App\Services\InventoryProductionService;
use App\Services\OrderService;
use App\Services\BookingVerticalService;
use App\Services\Phase45DomainService;

[$script,$action,$tenantId,$productId,$userId,$branchId,$targetId,$barrierId,$workerKey]=$argv+array_fill(0,9,'');
try {
    $context=TenantContext::resolve((int)$userId,(int)$tenantId,(int)$branchId,(int)$productId);
    Database::run('INSERT INTO test_inventory_concurrency_workers(barrier_id,worker_key) VALUES(?,?)',[$barrierId,$workerKey]);
    $deadline=microtime(true)+15;
    do {
        $released=(int)Database::scalar('SELECT released FROM test_inventory_concurrency_barriers WHERE barrier_id=?',[$barrierId]);
        if($released===1)break;
        usleep(10000);
    } while(microtime(true)<$deadline);
    if($released!==1)exit(20);

    if($action==='inventory') {
        (new InventoryService())->moveStock($context,(int)$targetId,'consumption','1.000',null,'Concurrent inventory integration test','concurrency_test',(int)$targetId,$workerKey);
        exit(0);
    }
    if($action==='purchase-receipt') {
        (new InventoryEngineService())->receivePurchaseReceipt($context,(int)$targetId);
        exit(0);
    }
    if($action==='ship-transfer') {
        (new InventoryEngineService())->shipTransfer($context,(int)$targetId);
        exit(0);
    }
    if($action==='receive-transfer') {
        (new InventoryEngineService())->receiveTransfer($context,(int)$targetId);
        exit(0);
    }
    if($action==='production') {
        $recipeId=(int)$targetId;
        $batchCode='RACE-'.strtoupper(substr(hash('sha256',$workerKey),0,16));
        $service=new InventoryProductionService();
        for($attempt=1;$attempt<=4;$attempt++){
            try{$service->produce($context,$recipeId,'1.000',$batchCode,$workerKey);exit(0);}
            catch(PDOException $error){
                $deadlock=(string)$error->getCode()==='40001'||(int)($error->errorInfo[1]??0)===1213;
                if(!$deadlock||$attempt===4)throw $error;
                usleep(50000*$attempt);
            }
        }
        exit(1);
    }
    if($action==='booking') {
        $startsAt=(string)($argv[9]??'');
        $endsAt=(string)($argv[10]??'');
        $code=(string)($argv[11]??'');
        $service=new ResourceBookingService();
        for($attempt=1;$attempt<=4;$attempt++){
            try{
                $service->createBooking($context,[
                    'code'=>$code,'title'=>'Concurrent booking integration test',
                    'starts_at'=>$startsAt,'ends_at'=>$endsAt,'idempotency_key'=>$workerKey,
                    'resources'=>[['resource_id'=>(int)$targetId,'capacity_units'=>1]],
                ]);
                exit(0);
            }catch(PDOException $error){
                $deadlock=(string)$error->getCode()==='40001'||(int)($error->errorInfo[1]??0)===1213;
                if(!$deadlock||$attempt===4)throw $error;
                usleep(50000*$attempt);
            }
        }
        exit(1);
    }
    if($action==='wash-bay-assignment') {
        $queueId=(int)($argv[9]??0);$staffId=(int)($argv[10]??0);
        $startsAt=(string)($argv[11]??'');$endsAt=(string)($argv[12]??'');
        (new Phase45DomainService())->create($context,'car-wash','wash-bay-assignment',[
            'code'=>strtoupper($workerKey),'reference'=>'RACE-'.$workerKey,
            'queue_record_id'=>$queueId,'bay_record_id'=>(int)$targetId,'staff_profile_id'=>$staffId,
            'starts_at'=>$startsAt,'ends_at'=>$endsAt,
        ]);
        exit(0);
    }
    if($action==='gym-enrollment') {
        $membershipId=(int)($argv[9]??0);
        (new Phase45DomainService())->create($context,'gym','gym-class-enrollment',[
            'code'=>strtoupper($workerKey),'membership_id'=>$membershipId,'parent_record_id'=>(int)$targetId,
        ]);
        exit(0);
    }
    if($action==='travel-booking') {
        $customerId=(int)($argv[9]??0);
        $customer=Database::one("SELECT id,display_name,phone FROM customer_profiles WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? AND status='active'",[$customerId,$context->tenantId,$context->productId,$context->branchId]);
        if(!$customer)throw new DomainException('Concurrent travel booking customer is outside the current scope.');
        (new BookingVerticalService())->bookDeparture($context,(int)$targetId,[
            'code'=>strtoupper($workerKey),'lead_name'=>(string)$customer['display_name'],
            'contact_phone'=>(string)$customer['phone'],'customer_id'=>$customerId,
            'passenger_count'=>1,'idempotency_key'=>$workerKey,
        ]);
        exit(0);
    }
    if($action==='order') {
        $catalogProductId=(int)($argv[9]??0);
        $idempotencyKey=(string)($argv[10]??'');
        $result=OrderService::place((int)$tenantId,[
            'items'=>[['id'=>$catalogProductId,'qty'=>1]],
            'idempotency_key'=>$idempotencyKey,
        ],(int)$targetId,null,(int)$userId);
        if(!($result['ok']??false))throw new DomainException((string)($result['error']??'Concurrent order placement failed.'));
        fwrite(STDOUT,json_encode([
            'order_id'=>(int)($result['order']['id']??0),
            'idempotent_replay'=>(bool)($result['idempotent_replay']??false),
        ],JSON_THROW_ON_ERROR));
        exit(0);
    }
    fwrite(STDERR,"Unknown concurrency action.\n");
    exit(2);
} catch (DomainException $error) {
    fwrite(STDOUT,"EXPECTED_CONFLICT: ".$error->getMessage()."\n");
    exit(10);
} catch (Throwable $error) {
    fwrite(STDERR,$error::class.': '.$error->getMessage()."\n");
    exit(1);
}
