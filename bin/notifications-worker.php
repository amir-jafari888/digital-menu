<?php
declare(strict_types=1);

use App\Core\TenantContext;
use App\Services\NotificationService;
use App\Services\NotificationWorker;
use App\Services\WebhookNotificationTransportAdapter;

if(PHP_SAPI!=='cli'){http_response_code(404);exit(1);}
require dirname(__DIR__).'/app/bootstrap.php';

$options=getopt('', ['tenant-id:','product-id:','user-id:','branch-id::','limit::']);
$tenantId=(int)($options['tenant-id']??0);
$productId=(int)($options['product-id']??0);
$userId=(int)($options['user-id']??0);
$branchId=(int)($options['branch-id']??0);
$limit=(int)($options['limit']??20);
if($tenantId<1||$productId<1||$userId<1){fwrite(STDERR,"Usage: php bin/notifications-worker.php --tenant-id=ID --product-id=ID --user-id=ID [--branch-id=ID] [--limit=20]\n");exit(2);}
try{
    $context=TenantContext::resolve($userId,$tenantId,$branchId,$productId);
    $adapter=new WebhookNotificationTransportAdapter((string)getenv('NOTIFICATION_WEBHOOK_URL'),(string)getenv('NOTIFICATION_WEBHOOK_TOKEN'));
    $result=(new NotificationWorker())->process($context,new NotificationService(),$adapter,max(1,min(100,$limit)));
    fwrite(STDOUT,json_encode($result,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)."\n");
}catch(Throwable $error){
    fwrite(STDERR,'Notification worker failed: '.get_class($error)."\n");
    exit(1);
}
