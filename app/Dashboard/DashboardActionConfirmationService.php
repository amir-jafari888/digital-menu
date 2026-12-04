<?php
declare(strict_types=1);
namespace App\Dashboard;
use App\Core\Database;
/** One-time, short-lived confirmation tokens bound to the full execution scope and payload. */
final class DashboardActionConfirmationService
{
 public function issue(DashboardActionContext $c,string $payloadHash,int $ttl=300):string{
  if($ttl<30||$ttl>600)throw new \InvalidArgumentException('Invalid confirmation lifetime.');
  $token=bin2hex(random_bytes(32));$hash=hash('sha256',$token);
  Database::run("INSERT INTO dashboard_action_confirmations(token_hash,tenant_id,user_id,product_id,branch_id,action_id,payload_hash,expires_at) VALUES(?,?,?,?,?,?,?,DATE_ADD(NOW(), INTERVAL {$ttl} SECOND))",[$hash,$c->tenantId,$c->userId,$c->productId,$c->branchId,$c->actionId,$payloadHash]);
  return $token;
 }
 public function consume(DashboardActionContext $c,string $token,string $payloadHash):bool{
  if($token===''||strlen($token)>128)return false;$pdo=Database::pdo();$pdo->beginTransaction();
  try{$row=Database::one('SELECT id FROM dashboard_action_confirmations WHERE token_hash=? AND tenant_id=? AND user_id=? AND product_id=? AND branch_id=? AND action_id=? AND payload_hash=? AND consumed_at IS NULL AND expires_at>NOW() FOR UPDATE',[hash('sha256',$token),$c->tenantId,$c->userId,$c->productId,$c->branchId,$c->actionId,$payloadHash]);
   if(!$row){$pdo->rollBack();return false;}Database::run('UPDATE dashboard_action_confirmations SET consumed_at=NOW() WHERE id=? AND consumed_at IS NULL',[(int)$row['id']]);$pdo->commit();return true;
  }catch(\Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
 }
}