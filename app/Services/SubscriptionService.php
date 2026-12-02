<?php
declare(strict_types=1);
namespace App\Services;
use App\Core\Database;
final class SubscriptionService {
    public function start(int $tenantId,int $planId,string $billing,int $actorUserId,?string $startsAt=null): int {
        if(!in_array($billing,['monthly','yearly'],true))throw new \InvalidArgumentException('Invalid billing cycle.');
        $plan=Database::one('SELECT * FROM plans WHERE id=? AND is_active=1',[$planId]);if(!$plan)throw new \DomainException('Plan unavailable.');
        $start=$startsAt??date('Y-m-d');$date=new \DateTimeImmutable($start);$end=$date->modify($billing==='yearly'?'+1 year':'+1 month')->modify('-1 day')->format('Y-m-d');
        $price=(int)$plan[$billing==='yearly'?'yearly_price':'monthly_price'];$pdo=Database::pdo();$pdo->beginTransaction();
        try{
            Database::run("UPDATE subscriptions SET status='canceled',canceled_at=NOW() WHERE tenant_id=? AND status IN ('trial','active')",[$tenantId]);
            $sid=Database::insert("INSERT INTO subscriptions (tenant_id,product_id,plan_id,billing,price,starts_at,ends_at,status) VALUES (?,?,?,?,?,?,?,'active')",[$tenantId,$plan['product_id']?:null,$planId,$billing,$price,$start,$end]);
            foreach(Database::all('SELECT feature_key,value_json FROM plan_entitlements WHERE plan_id=?',[$planId]) as $e)Database::run('INSERT INTO subscription_entitlements (subscription_id,feature_key,value_json,source_version) VALUES (?,?,?,1)',[$sid,$e['feature_key'],$e['value_json']]);
            Database::run("INSERT INTO subscription_history (subscription_id,tenant_id,actor_user_id,action,snapshot_json) VALUES (?,?,?,'started',?)",[$sid,$tenantId,$actorUserId,json_encode(['plan_id'=>$planId,'billing'=>$billing,'price'=>$price],JSON_THROW_ON_ERROR)]);
            $pdo->commit();return $sid;
        }catch(\Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }
    public function cancel(int $tenantId,int $subscriptionId,int $actorUserId): void {
        $pdo=Database::pdo();$pdo->beginTransaction();
        try{$row=Database::one('SELECT id,plan_id,status FROM subscriptions WHERE id=? AND tenant_id=? FOR UPDATE',[$subscriptionId,$tenantId]);
            if(!$row||!in_array($row['status'],['trial','active'],true))throw new \DomainException('Active subscription not found.');
            Database::run("UPDATE subscriptions SET status='canceled',canceled_at=NOW() WHERE id=?",[$subscriptionId]);
            Database::run("INSERT INTO subscription_history (subscription_id,tenant_id,actor_user_id,action,snapshot_json) VALUES (?,?,?,'canceled',?)",[$subscriptionId,$tenantId,$actorUserId,json_encode($row,JSON_THROW_ON_ERROR)]);
            $pdo->commit();
        }catch(\Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }
}