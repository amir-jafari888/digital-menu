<?php
declare(strict_types=1);
namespace App\Core;
final class TenantContext {
    public function __construct(
        public readonly int $tenantId,
        public readonly int $userId,
        public readonly int $membershipId,
        public readonly int $branchId = 0,
        public readonly int $productId = 0
    ) {
        if ($tenantId < 1 || $userId < 1 || $membershipId < 1 || $branchId < 0 || $productId < 0) {
            throw new \InvalidArgumentException('Invalid tenant context.');
        }
    }
    public static function resolve(int $userId,int $tenantId,int $branchId=0,int $productId=0): self {
        $m=Database::one("SELECT id FROM tenant_memberships WHERE user_id=? AND tenant_id=? AND status='active' LIMIT 1",[$userId,$tenantId]);
        if(!$m)throw new \DomainException('Active tenant membership required.');
        if($branchId>0){
            $b=Database::one("SELECT id FROM branches WHERE id=? AND tenant_id=? AND status='active' LIMIT 1",[$branchId,$tenantId]);
            if(!$b)throw new \DomainException('Branch is outside tenant.');
            $scoped=(int)Database::scalar('SELECT COUNT(*) FROM membership_branch_scopes WHERE membership_id=?',[(int)$m['id']]);
            if($scoped>0&&!(int)Database::scalar('SELECT COUNT(*) FROM membership_branch_scopes WHERE membership_id=? AND branch_id=?',[(int)$m['id'],$branchId]))throw new \DomainException('Branch scope denied.');
        }
        if($productId>0){
            $p=Database::one("SELECT p.id FROM products p JOIN industries i ON i.id=p.industry_id JOIN tenants t ON t.id=? WHERE p.id=? AND (p.industry_id=t.industry_id OR i.slug='other') LIMIT 1",[$tenantId,$productId]);
            if(!$p)throw new \DomainException('Product is not compatible with tenant industry.');
        }
        return new self($tenantId,$userId,(int)$m['id'],$branchId,$productId);
    }
}