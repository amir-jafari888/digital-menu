<?php
declare(strict_types=1);
namespace App\Services;
use App\Core\Database;
use App\Core\TenantContext;
final class EntitlementService {
    public function value(TenantContext $c,string $feature): mixed {
        $sql="SELECT s.id,s.plan_id FROM subscriptions s WHERE s.tenant_id=? AND s.status IN ('trial','active') AND s.starts_at<=CURDATE() AND s.ends_at>=CURDATE()";
        $params=[$c->tenantId];
        if($c->productId>0){$sql.=' AND s.product_id=?';$params[]=$c->productId;}
        $rows=Database::all($sql.' ORDER BY s.id DESC LIMIT 2',$params);
        if(!$rows)return null;
        if($c->productId===0&&count($rows)>1)throw new \DomainException('Product context is required for entitlement evaluation.');
        $subscription=$rows[0];
        $snapshotted=(int)Database::scalar('SELECT COUNT(*) FROM subscription_entitlement_snapshots WHERE subscription_id=?',[(int)$subscription['id']])>0;
        $row=$snapshotted
            ? Database::one('SELECT value_json FROM subscription_entitlements WHERE subscription_id=? AND feature_key=?',[(int)$subscription['id'],$feature])
            : Database::one('SELECT value_json FROM plan_entitlements WHERE plan_id=? AND feature_key=?',[(int)$subscription['plan_id'],$feature]);
        return $row?json_decode((string)$row['value_json'],true,512,JSON_THROW_ON_ERROR):null;
    }
    public function allows(TenantContext $c,string $feature):bool{return $this->value($c,$feature)===true;}
    public function limit(TenantContext $c,string $feature):?int{$v=$this->value($c,$feature);if(is_int($v)&&$v>=0)return $v;if(is_array($v)&&isset($v['limit'])&&is_int($v['limit'])&&$v['limit']>=0)return $v['limit'];return null;}
    public function require(TenantContext $c,string $feature):void{if(!$this->allows($c,$feature))throw new \DomainException('Feature unavailable in subscription.');}
    public function assertBelowLimit(TenantContext $c,string $feature,int $usage):void{$limit=$this->limit($c,$feature);if($limit!==null&&$usage>=$limit)throw new \DomainException('Subscription limit reached.');}
}