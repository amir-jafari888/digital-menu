<?php
declare(strict_types=1);
namespace App\Dashboard;
use App\Core\TenantContext;
/** Execution identity is constructed from authenticated server context only. */
final class DashboardActionContext
{
 public function __construct(public readonly int $tenantId,public readonly int $userId,public readonly int $membershipId,public readonly int $productId,public readonly int $branchId,public readonly string $product,public readonly string $actionId,public readonly string $requestId,public readonly int $startedAt)
 { if(min($tenantId,$userId,$membershipId,$productId,$branchId)<1||$product===''||$actionId===''||$requestId==='') throw new \DomainException('Incomplete action execution context.'); }
 public static function fromTenant(TenantContext $t,string $product,string $action,string $requestId):self { if($t->branchId<1||$t->productId<1)throw new \DomainException('A selected branch and product are required.'); return new self($t->tenantId,$t->userId,$t->membershipId,$t->productId,$t->branchId,$product,$action,$requestId,time()); }
}