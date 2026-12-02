<?php
declare(strict_types=1);

namespace App\Services;

interface NotificationTransportAdapter
{
    /** @param array{id:int,channel:string,destination:string,subject:string,body:string} $message */
    public function send(array $message): void;
}
