<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\TenantContext;

final class NotificationWorker
{
    /** @return array{claimed:int,sent:int,failed:int} */
    public function process(TenantContext $context,NotificationService $notifications,NotificationTransportAdapter $adapter,int $limit=20): array
    {
        if($limit<1||$limit>100)throw new \InvalidArgumentException('Notification worker limit must be between 1 and 100.');
        $result=['claimed'=>0,'sent'=>0,'failed'=>0];
        for($i=0;$i<$limit;$i++){
            $message=$notifications->claimNext($context);
            if($message===null)break;
            $result['claimed']++;
            try{$adapter->send($message);}
            catch(\Throwable $error){
                $notifications->markFailed($context,(int)$message['id'],'Transport failure: '.get_class($error));
                $result['failed']++;
                continue;
            }
            $notifications->markSent($context,(int)$message['id']);
            $result['sent']++;
        }
        return $result;
    }
}
