<?php
declare(strict_types=1);
namespace App\Core;
final class TenantContext {
 public function __construct(public readonly int $tenantId,public readonly int $userId,public readonly int $membershipId,public readonly int $branchId=0,public readonly int $productId=0){if($tenantId<1||$userId<1||$membershipId<1||$branchId<0||$productId<0)throw new \InvalidArgumentException('Invalid tenant context.');}
 public static function resolve(int $userId,int $tenantId,int $branchId=0,int $productId=0):self{
  $m=Database::one("SELECT tm.id,tm.branch_scope_mode FROM tenant_memberships tm JOIN tenants t ON t.id=tm.tenant_id WHERE tm.user_id=? AND tm.tenant_id=? AND tm.status='active' AND t.status IN ('pending','active') LIMIT 1",[$userId,$tenantId]);
  if(!$m)throw new \DomainException('Active tenant membership required.');
  if($branchId>0){$b=Database::one("SELECT id FROM branches WHERE id=? AND tenant_id=? AND status='active' LIMIT 1",[$branchId,$tenantId]);if(!$b)throw new \DomainException('Branch is outside tenant.');if($m['branch_scope_mode']==='selected'&&!(int)Database::scalar('SELECT COUNT(*) FROM membership_branch_scopes WHERE membership_id=? AND branch_id=?',[(int)$m['id'],$branchId]))throw new \DomainException('Branch scope denied.');}
  if($productId>0){$p=Database::one("SELECT p.id FROM saas_products p JOIN industries i ON i.id=p.industry_id JOIN tenants t ON t.id=? WHERE p.id=? AND (p.industry_id=t.industry_id OR i.slug='other') AND p.status<>'disabled' AND i.status<>'disabled' LIMIT 1",[$tenantId,$productId]);if(!$p)throw new \DomainException('Product is not compatible with tenant industry.');}
  return new self($tenantId,$userId,(int)$m['id'],$branchId,$productId);
 }
 public function assertCurrent():void{
  $resolved=self::resolve($this->userId,$this->tenantId,$this->branchId,$this->productId);
  if($resolved->membershipId!==$this->membershipId)throw new \\DomainException('Tenant context membership does not match the active authenticated membership.');
 }
}