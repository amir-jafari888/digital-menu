<?php
declare(strict_types=1);
require dirname(__DIR__,2).'/app/bootstrap.php';
set_exception_handler(static function(Throwable $error):void{fwrite(STDERR,(string)$error.PHP_EOL);exit(1);});
if($argc!==11){fwrite(STDERR,"Invalid worker arguments.\n");exit(2);}
[, $tenantId,$userId,$membershipId,$productId,$branchId,$actionId,$key,$payloadHash,$barrierId,$workerKey]=$argv;
\App\Core\Database::run('INSERT INTO test_dashboard_action_barrier_workers(barrier_id,worker_key) VALUES(?,?)',[$barrierId,$workerKey]);
$deadline=microtime(true)+15;
do{$released=(int)\App\Core\Database::scalar('SELECT released FROM test_dashboard_action_barriers WHERE barrier_id=?',[$barrierId]);if($released===1)break;usleep(10000);}while(microtime(true)<$deadline);
if($released!==1){fwrite(STDERR,"Action concurrency barrier timed out.\n");exit(3);}
$context=new \App\Dashboard\DashboardActionContext((int)$tenantId,(int)$userId,(int)$membershipId,(int)$productId,(int)$branchId,'education-management',$actionId,'worker-'.$workerKey,time());
$store=new \App\Dashboard\DashboardActionIdempotencyStore();
$state=$store->begin($context,$key,$payloadHash);
if($state['state']==='started'){usleep(750000);$store->complete($context,$key,$payloadHash,['worker'=>$workerKey]);}
echo $state['state']."\n";
