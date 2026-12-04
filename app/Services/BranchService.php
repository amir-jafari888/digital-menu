<?php
declare(strict_types=1);
namespace App\Services;
use App\Core\Database;
use App\Core\TenantContext;
final class BranchService {
 public function accessibleFor(TenantContext $context):array{
  $membership=Database::one("SELECT branch_scope_mode FROM tenant_memberships WHERE id=? AND tenant_id=? AND user_id=? AND status='active' LIMIT 1",[$context->membershipId,$context->tenantId,$context->userId]);
  if(!$membership)throw new \DomainException('Active tenant membership required.');
  if($membership['branch_scope_mode']==='all'){
   $rows=Database::all("SELECT id,name FROM branches WHERE tenant_id=? AND status='active' ORDER BY name ASC,id ASC",[$context->tenantId]);
  }else{
   $rows=Database::all("SELECT b.id,b.name FROM branches b JOIN membership_branch_scopes s ON s.branch_id=b.id WHERE b.tenant_id=? AND s.membership_id=? AND b.status='active' ORDER BY b.name ASC,b.id ASC",[$context->tenantId,$context->membershipId]);
  }
  $branches=[['id'=>0,'name'=>'بدون تخصیص به شعبه']];
  foreach($rows as $row)$branches[]=['id'=>(int)$row['id'],'name'=>(string)$row['name']];
  return $branches;
 }
 public function create(int $tenantId,string $name,string $slug):int{$slug=strtolower(trim($slug));$name=trim($name);if($tenantId<1||$name===''||!preg_match('/^[a-z0-9][a-z0-9-]{1,58}[a-z0-9]$/',$slug))throw new \InvalidArgumentException('Invalid branch.');return Database::insert("INSERT INTO branches(tenant_id,name,slug,status) VALUES(?,?,?,'active')",[$tenantId,$name,$slug]);}
 public function grantScope(int $tenantId,int $membershipId,array $branchIds):void{$ids=array_values(array_unique(array_map('intval',$branchIds)));$m=Database::one("SELECT id FROM tenant_memberships WHERE id=? AND tenant_id=? AND status='active'",[$membershipId,$tenantId]);if(!$m)throw new \DomainException('Membership outside tenant.');if($ids){$found=Database::all('SELECT id FROM branches WHERE tenant_id=? AND id IN ('.implode(',',array_fill(0,count($ids),'?')).')',[$tenantId,...$ids]);if(count($found)!==count($ids))throw new \DomainException('Branch outside tenant.');}$pdo=Database::pdo();$pdo->beginTransaction();try{Database::run("UPDATE tenant_memberships SET branch_scope_mode='selected' WHERE id=? AND tenant_id=?",[$membershipId,$tenantId]);Database::run('DELETE FROM membership_branch_scopes WHERE membership_id=?',[$membershipId]);foreach($ids as $id)Database::run('INSERT INTO membership_branch_scopes(membership_id,branch_id) VALUES(?,?)',[$membershipId,$id]);$pdo->commit();}catch(\Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}}
 public function grantAll(int $tenantId,int $membershipId):void{if(!Database::scalar("SELECT id FROM tenant_memberships WHERE id=? AND tenant_id=? AND status='active'",[$membershipId,$tenantId]))throw new \DomainException('Active membership not found.');Database::run("UPDATE tenant_memberships SET branch_scope_mode='all' WHERE id=? AND tenant_id=?",[$membershipId,$tenantId]);Database::run('DELETE FROM membership_branch_scopes WHERE membership_id=?',[$membershipId]);}
}