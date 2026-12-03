<?php
declare(strict_types=1);
namespace App\Services;
use App\Core\Database;
final class SubscriptionService {
    public function start(int $tenantId,int $planId,string $billing,int $actorUserId,?string $startsAt=null):int {
        if(!in_array($billing,['monthly','yearly'],true))throw new \InvalidArgumentException('Invalid billing cycle.');
        $plan=Database::one(
            'SELECT pl.*,pr.status AS product_status,pr.industry_id AS product_industry_id,
                    i.slug AS product_industry_slug,i.status AS industry_status,t.status AS tenant_status,t.industry_id AS tenant_industry_id
             FROM plans pl JOIN saas_products pr ON pr.id=pl.product_id
             JOIN industries i ON i.id=pr.industry_id JOIN tenants t ON t.id=?
             WHERE pl.id=? AND pl.is_active=1',
            [$tenantId,$planId]
        );
        if(!$plan||$plan['tenant_status']!=='active')throw new \DomainException('Tenant or plan unavailable.');
        if($plan['status']!=='published'||$plan['product_status']!=='published'||$plan['industry_status']!=='published')throw new \DomainException('Only published products and plans can be subscribed to.');
        if((int)$plan['product_industry_id']!==(int)$plan['tenant_industry_id']&&$plan['product_industry_slug']!=='other')throw new \DomainException('Product is not compatible with tenant industry.');
        $start=$startsAt??date('Y-m-d');
        $date=\DateTimeImmutable::createFromFormat('!Y-m-d',$start);
        if(!$date||$date->format('Y-m-d')!==$start||$date>new \DateTimeImmutable('today'))throw new \InvalidArgumentException('Invalid subscription start date.');
        $next=$billing==='yearly'?$date->modify('first day of this month')->modify('+1 year'):$date->modify('first day of next month');
        $day=min((int)$date->format('d'),(int)$next->modify('last day of this month')->format('d'));
        $renewal=$next->setDate((int)$next->format('Y'),(int)$next->format('m'),$day);
        $end=$renewal->modify('-1 day')->format('Y-m-d');
        $price=(int)$plan[$billing==='yearly'?'yearly_price':'monthly_price'];
        $pdo=Database::pdo();$pdo->beginTransaction();
        try{
            Database::one('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$tenantId]);
            (new PlanService())->assertEntitlementsComplete($planId);
            if($plan['product_industry_slug']!=='other') {
                $composition=(new RegistryService())->validateProductComposition((int)$plan['product_id']);
                if(!$composition['valid'])throw new \DomainException('Product composition is invalid: '.implode('; ',$composition['errors']));
                foreach($composition['modules'] as $module)if($module['status']!=='published')throw new \DomainException('Every product module must be published before subscription start.');
            }
            $current=Database::all("SELECT id,plan_id,status FROM subscriptions WHERE tenant_id=? AND product_id=? AND status IN ('trial','active') AND starts_at<=? AND ends_at>=? FOR UPDATE",[$tenantId,(int)$plan['product_id'],$end,$start]);
            if($current!==[])throw new \DomainException('An active subscription already exists for this product. Cancel it explicitly before starting another subscription; automatic replacement is disabled.');
            $sid=Database::insert("INSERT INTO subscriptions(tenant_id,product_id,plan_id,billing,price,starts_at,ends_at,status) VALUES(?,?,?,?,?,?,?,'active')",[$tenantId,(int)$plan['product_id'],$planId,$billing,$price,$start,$end]);
            Database::run('INSERT INTO subscription_entitlement_snapshots(subscription_id,plan_version) VALUES(?,?)',[$sid,(int)$plan['version']]);
            foreach(Database::all('SELECT feature_key,value_json FROM plan_entitlements WHERE plan_id=?',[$planId]) as $item){
                Database::run('INSERT INTO subscription_entitlements(subscription_id,feature_key,value_json,source_version) VALUES(?,?,?,?)',[$sid,$item['feature_key'],$item['value_json'],(int)$plan['version']]);
            }
            Database::run("INSERT INTO subscription_history(subscription_id,tenant_id,actor_user_id,action,snapshot_json) VALUES(?,?,?,'started',?)",[$sid,$tenantId,$actorUserId,json_encode(['plan_id'=>$planId,'product_id'=>(int)$plan['product_id'],'billing'=>$billing,'price'=>$price,'plan_version'=>(int)$plan['version']],JSON_THROW_ON_ERROR)]);
            $pdo->commit();return $sid;
        }catch(\Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }
    public function cancel(int $tenantId,int $subscriptionId,int $actorUserId):void {
        $pdo=Database::pdo();$pdo->beginTransaction();
        try{
            $row=Database::one('SELECT id,product_id,plan_id,status FROM subscriptions WHERE id=? AND tenant_id=? FOR UPDATE',[$subscriptionId,$tenantId]);
            if(!$row||!in_array($row['status'],['trial','active'],true))throw new \DomainException('Active subscription not found.');
            Database::run("UPDATE subscriptions SET status='canceled',canceled_at=NOW() WHERE id=?",[$subscriptionId]);
            Database::run("INSERT INTO subscription_history(subscription_id,tenant_id,actor_user_id,action,snapshot_json) VALUES(?,?,?,'canceled',?)",[$subscriptionId,$tenantId,$actorUserId,json_encode($row,JSON_THROW_ON_ERROR)]);
            $pdo->commit();
        }catch(\Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }
}