<?php
declare(strict_types=1);
require_once __DIR__.'/../../app/Core/TenantContext.php';
use App\Core\TenantContext;
function expect(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
$c=new TenantContext(10,20,30);
expect($c->tenantId===10&&$c->userId===20&&$c->membershipId===30,'context values');
foreach([[0,20,30],[10,0,30],[10,20,0]] as $v){try{new TenantContext(...$v);throw new RuntimeException('invalid context accepted');}catch(InvalidArgumentException){}}
echo "SaaS Core policy smoke tests passed.\n";
