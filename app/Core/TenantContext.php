<?php
declare(strict_types=1);
namespace App\Core;
final class TenantContext {
    public function __construct(public readonly int $tenantId, public readonly int $userId, public readonly int $membershipId, public readonly int $branchId = 0) {
        if ($tenantId < 1 || $userId < 1 || $membershipId < 1) throw new \InvalidArgumentException('Invalid tenant context.');
    }
    public static function resolve(int $userId, int $tenantId, int $branchId = 0): self {
        $m = Database::one("SELECT id FROM tenant_memberships WHERE user_id=? AND tenant_id=? AND status='active' LIMIT 1", [$userId,$tenantId]);
        if (!$m) throw new \DomainException('Active tenant membership required.');
        if ($branchId > 0) {
            $b = Database::one("SELECT id FROM branches WHERE id=? AND tenant_id=? AND status='active' LIMIT 1",[$branchId,$tenantId]);
            if (!$b) throw new \DomainException('Branch is outside tenant.');
            $count=(int)Database::scalar('SELECT COUNT(*) FROM membership_branch_scopes WHERE membership_id=?',[(int)$m['id']]);
            if ($count && !(int)Database::scalar('SELECT COUNT(*) FROM membership_branch_scopes WHERE membership_id=? AND branch_id=?',[(int)$m['id'],$branchId])) throw new \DomainException('Branch scope denied.');
        }
        return new self($tenantId,$userId,(int)$m['id'],$branchId);
    }
}