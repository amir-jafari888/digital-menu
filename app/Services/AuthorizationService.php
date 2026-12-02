<?php
declare(strict_types=1);
namespace App\Services;
use App\Core\Database;
use App\Core\TenantContext;
final class AuthorizationService {
    public function allows(TenantContext $c,string $permission): bool {
        if ($permission==='' || strlen($permission)>120) return false;
        return (int)Database::scalar("SELECT COUNT(*) FROM membership_roles mr JOIN roles r ON r.id=mr.role_id AND (r.tenant_id=? OR r.tenant_id IS NULL) JOIN role_permissions rp ON rp.role_id=r.id JOIN permissions p ON p.id=rp.permission_id WHERE mr.membership_id=? AND p.slug=? AND r.status='active'",[$c->tenantId,$c->membershipId,$permission])>0;
    }
    public function require(TenantContext $c,string $permission): void {
        if (!$this->allows($c,$permission)) throw new \DomainException('Permission denied.');
    }
}