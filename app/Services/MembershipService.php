<?php
declare(strict_types=1);
namespace App\Services;
use App\Core\Database;
final class MembershipService {
 public function add(int $tenantId,int $userId,array $roleSlugs,int $actorUserId):int{
  if($tenantId<1||$userId<1||!$roleSlugs)throw new \InvalidArgumentException('Tenant, user and role required.');
  foreach($roleSlugs as $slug)if(!is_string($slug)||!preg_match('/^[a-z][a-z0-9_.-]{1,78}$/',$slug))throw new \InvalidArgumentException('Invalid role list.');
  if(in_array('platform_admin',$roleSlugs,true))throw new \DomainException('Platform administrator cannot be assigned as a tenant role.');
  if(!Database::scalar("SELECT id FROM users WHERE id=? AND status='active' AND role<>'super_admin'",[$userId]))throw new \DomainException('Active non-platform user not found.');
  $pdo=Database::pdo();$pdo->beginTransaction();
  try{
   Database::run("INSERT INTO tenant_memberships(tenant_id,user_id,status,joined_at) VALUES(?,?,'active',NOW()) ON DUPLICATE KEY UPDATE status='active',revoked_at=NULL",[$tenantId,$userId]);
   $mid=(int)Database::scalar('SELECT id FROM tenant_memberships WHERE tenant_id=? AND user_id=?',[$tenantId,$userId]);
   Database::run('DELETE FROM membership_roles WHERE membership_id=?',[$mid]);
   foreach(array_unique($roleSlugs) as $slug){
    $rid=Database::scalar("SELECT id FROM roles WHERE slug=? AND status='active' AND (tenant_id=? OR (tenant_id IS NULL AND slug IN ('owner','manager','staff'))) ORDER BY tenant_id IS NULL ASC LIMIT 1",[$slug,$tenantId]);
    if(!$rid)throw new \DomainException('Unknown role: '.$slug);
    Database::run('INSERT INTO membership_roles(membership_id,role_id) VALUES(?,?)',[$mid,(int)$rid]);
   }
   Database::run("INSERT INTO audit_events(tenant_id,actor_user_id,event_key,subject_type,subject_id,payload_json) VALUES(?,?,'membership.added','membership',?,?)",[$tenantId,$actorUserId,$mid,json_encode(['user_id'=>$userId,'roles'=>$roleSlugs],JSON_THROW_ON_ERROR)]);
   $pdo->commit();return $mid;
  }catch(\Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
 }
 public function revoke(int $tenantId,int $membershipId,int $actorUserId):void{
  $pdo=Database::pdo();$pdo->beginTransaction();
  try{
   $target=Database::one("SELECT tm.id FROM tenant_memberships tm WHERE tm.id=? AND tm.tenant_id=? AND tm.status='active' FOR UPDATE",[$membershipId,$tenantId]);
   if(!$target)throw new \DomainException('Active membership not found.');
   $isOwner=(int)Database::scalar("SELECT COUNT(*) FROM membership_roles mr JOIN roles r ON r.id=mr.role_id WHERE mr.membership_id=? AND r.slug='owner'",[$membershipId])>0;
   if($isOwner){
    $owners=Database::all("SELECT tm.id FROM tenant_memberships tm JOIN membership_roles mr ON mr.membership_id=tm.id JOIN roles r ON r.id=mr.role_id WHERE tm.tenant_id=? AND tm.status='active' AND r.slug='owner' FOR UPDATE",[$tenantId]);
    if(count($owners)<=1)throw new \DomainException('The last active owner cannot be revoked.');
   }
   Database::run("UPDATE tenant_memberships SET status='revoked',revoked_at=NOW() WHERE id=? AND tenant_id=?",[$membershipId,$tenantId]);
   Database::run('DELETE FROM membership_branch_scopes WHERE membership_id=?',[$membershipId]);
   Database::run("INSERT INTO audit_events(tenant_id,actor_user_id,event_key,subject_type,subject_id) VALUES(?,?,'membership.revoked','membership',?)",[$tenantId,$actorUserId,$membershipId]);
   $pdo->commit();
  }catch(\Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
 }
}