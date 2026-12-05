<?php
declare(strict_types=1);
namespace App\Dashboard;
use App\Core\Database;
use PDOException;
/** Unique insert is the concurrency gate; it avoids a missing-row gap-lock race. */
final class DashboardActionIdempotencyStore
{
 public function begin(DashboardActionContext $c,string $key,string $payloadHash):array{
  if(!preg_match('/^[A-Za-z0-9._:-]{16,128}$/',$key))throw new \InvalidArgumentException('A valid Idempotency-Key header is required.');
  $pdo=Database::pdo();$pdo->beginTransaction();
  try{
   $inserted=false;
   try{
    Database::run("INSERT INTO dashboard_action_idempotency(tenant_id,product_id,branch_id,user_id,action_id,idempotency_key,payload_hash,status,expires_at) VALUES(?,?,?,?,?,?,?,'processing',DATE_ADD(NOW(),INTERVAL 7 DAY))",[$c->tenantId,$c->productId,$c->branchId,$c->userId,$c->actionId,$key,$payloadHash]);
    $inserted=true;
   }catch(PDOException $e){if((int)($e->errorInfo[1]??0)!==1062)throw $e;}
   $row=Database::one('SELECT id,payload_hash,status,result_json,(expires_at<=NOW()) AS is_expired FROM dashboard_action_idempotency WHERE tenant_id=? AND product_id=? AND branch_id=? AND user_id=? AND action_id=? AND idempotency_key=? FOR UPDATE',[$c->tenantId,$c->productId,$c->branchId,$c->userId,$c->actionId,$key]);
   if(!$row)throw new \RuntimeException('Idempotency reservation could not be resolved.');
   if($inserted){$pdo->commit();return ['state'=>'started'];}
   $expired=(bool)$row['is_expired'];
   // A key is permanently bound to its first payload during its lifetime,
   // including while the first execution is still processing.
   if(!$expired&&!hash_equals((string)$row['payload_hash'],$payloadHash)){$pdo->commit();return ['state'=>'conflict'];}
   if($row['status']==='processing'){$pdo->commit();return ['state'=>'processing'];}
   if($row['status']==='completed'&&!$expired){
    $data=json_decode((string)$row['result_json'],true);$pdo->commit();return ['state'=>'replayed','result'=>is_array($data)?$data:[]];
   }
   Database::run("UPDATE dashboard_action_idempotency SET payload_hash=?,status='processing',result_json=NULL,expires_at=DATE_ADD(NOW(),INTERVAL 7 DAY),updated_at=NOW() WHERE id=?",[$payloadHash,(int)$row['id']]);
   $pdo->commit();return ['state'=>'started'];
  }catch(\Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
 }
 public function complete(DashboardActionContext $c,string $key,string $payloadHash,array $result):void{Database::run("UPDATE dashboard_action_idempotency SET status='completed',result_json=?,updated_at=NOW() WHERE tenant_id=? AND product_id=? AND branch_id=? AND user_id=? AND action_id=? AND idempotency_key=? AND payload_hash=? AND status='processing'",[json_encode($result,JSON_THROW_ON_ERROR),$c->tenantId,$c->productId,$c->branchId,$c->userId,$c->actionId,$key,$payloadHash]);}
 public function fail(DashboardActionContext $c,string $key,string $payloadHash):void{Database::run("UPDATE dashboard_action_idempotency SET status='failed',updated_at=NOW() WHERE tenant_id=? AND product_id=? AND branch_id=? AND user_id=? AND action_id=? AND idempotency_key=? AND payload_hash=? AND status='processing'",[$c->tenantId,$c->productId,$c->branchId,$c->userId,$c->actionId,$key,$payloadHash]);}
}