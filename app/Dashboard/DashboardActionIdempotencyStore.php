<?php
declare(strict_types=1);
namespace App\Dashboard;
use App\Core\Database;
final class DashboardActionIdempotencyStore
{
 public function begin(DashboardActionContext $c,string $key,string $payloadHash):array{
  if(!preg_match('/^[A-Za-z0-9._:-]{16,128}$/',$key))throw new \InvalidArgumentException('A valid Idempotency-Key header is required.');
  $pdo=Database::pdo();$pdo->beginTransaction();
  try{$row=Database::one('SELECT id,payload_hash,status,result_json FROM dashboard_action_idempotency WHERE tenant_id=? AND product_id=? AND branch_id=? AND user_id=? AND action_id=? AND idempotency_key=? FOR UPDATE',[$c->tenantId,$c->productId,$c->branchId,$c->userId,$c->actionId,$key]);
   if($row){if(!hash_equals((string)$row['payload_hash'],$payloadHash)){$pdo->commit();return ['state'=>'conflict'];}if($row['status']==='completed'){$data=json_decode((string)$row['result_json'],true);$pdo->commit();return ['state'=>'replayed','result'=>is_array($data)?$data:[]];}if($row['status']==='processing'){$pdo->commit();return ['state'=>'processing'];}Database::run("UPDATE dashboard_action_idempotency SET status='processing',result_json=NULL,updated_at=NOW(),expires_at=DATE_ADD(NOW(),INTERVAL 7 DAY) WHERE id=?",[(int)$row['id']]);$pdo->commit();return ['state'=>'started'];}
   Database::run("INSERT INTO dashboard_action_idempotency(tenant_id,product_id,branch_id,user_id,action_id,idempotency_key,payload_hash,status,expires_at) VALUES(?,?,?,?,?,?,?,'processing',DATE_ADD(NOW(),INTERVAL 7 DAY))",[$c->tenantId,$c->productId,$c->branchId,$c->userId,$c->actionId,$key,$payloadHash]);$pdo->commit();return ['state'=>'started'];
  }catch(\PDOException $e){if($pdo->inTransaction())$pdo->rollBack();if((string)$e->getCode()==='23000')return ['state'=>'processing'];throw $e;}catch(\Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
 }
 public function complete(DashboardActionContext $c,string $key,string $payloadHash,array $result):void{Database::run("UPDATE dashboard_action_idempotency SET status='completed',result_json=?,updated_at=NOW() WHERE tenant_id=? AND product_id=? AND branch_id=? AND user_id=? AND action_id=? AND idempotency_key=? AND payload_hash=? AND status='processing'",[json_encode($result,JSON_THROW_ON_ERROR),$c->tenantId,$c->productId,$c->branchId,$c->userId,$c->actionId,$key,$payloadHash]);}
 public function fail(DashboardActionContext $c,string $key,string $payloadHash):void{Database::run("UPDATE dashboard_action_idempotency SET status='failed',updated_at=NOW() WHERE tenant_id=? AND product_id=? AND branch_id=? AND user_id=? AND action_id=? AND idempotency_key=? AND payload_hash=? AND status='processing'",[$c->tenantId,$c->productId,$c->branchId,$c->userId,$c->actionId,$key,$payloadHash]);}
}