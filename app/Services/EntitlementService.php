<?php
declare(strict_types=1);
namespace App\Services;
use App\Core\Database;
use App\Core\TenantContext;
final class EntitlementService {
    public function value(TenantContext $c,string $feature): mixed {
        $row=Database::one("SELECT se.value_json FROM subscriptions s JOIN subscription_entitlements se ON se.subscription_id=s.id WHERE s.tenant_id=? AND s.status IN ('trial','active') AND s.starts_at<=CURDATE() AND s.ends_at>=CURDATE() AND se.feature_key=? ORDER BY s.id DESC LIMIT 1",[$c->tenantId,$feature]);
        if (!$row) $row=Database::one("SELECT pe.value_json FROM subscriptions s JOIN plan_entitlements pe ON pe.plan_id=s.plan_id WHERE s.tenant_id=? AND s.status IN ('trial','active') AND s.starts_at<=CURDATE() AND s.ends_at>=CURDATE() AND pe.feature_key=? ORDER BY s.id DESC LIMIT 1",[$c->tenantId,$feature]);
        return $row ? json_decode((string)$row['value_json'],true,512,JSON_THROW_ON_ERROR) : null;
    }
    public function allows(TenantContext $c,string $feature): bool { return $this->value($c,$feature)===true; }
    public function limit(TenantContext $c,string $feature): ?int {
        $v=$this->value($c,$feature);
        if (is_int($v)&&$v>=0) return $v;
        if (is_array($v)&&isset($v['limit'])&&is_int($v['limit'])&&$v['limit']>=0) return $v['limit'];
        return null;
    }
    public function require(TenantContext $c,string $feature): void { if (!$this->allows($c,$feature)) throw new \DomainException('Feature unavailable in subscription.'); }
    public function assertBelowLimit(TenantContext $c,string $feature,int $usage): void { $limit=$this->limit($c,$feature); if ($limit!==null&&$usage >= $limit) throw new \DomainException('Subscription limit reached.'); }
}