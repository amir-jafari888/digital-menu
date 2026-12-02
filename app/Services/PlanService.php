<?php
declare(strict_types=1);
namespace App\Services;
use App\Core\Database;
final class PlanService {
 public function save(?int $id,int $productId,string $slug,string $name,string $description,int $monthlyPrice,int $yearlyPrice,int $sortOrder=0):int {
  if($productId<1||!preg_match('/^[a-z0-9][a-z0-9-]{1,38}[a-z0-9]$/',$slug)||trim($name)===''||$monthlyPrice<0||$yearlyPrice<0)throw new \InvalidArgumentException('Invalid plan data.');
  if(!Database::scalar('SELECT id FROM saas_products WHERE id=?',[$productId]))throw new \DomainException('Product not found.');
  if($id===null)$id=Database::insert("INSERT INTO plans(product_id,slug,name,description,monthly_price,yearly_price,sort_order,is_active,status) VALUES(?,?,?,?,?,?,?,1,'development')",[$productId,$slug,$name,$description,$monthlyPrice,$yearlyPrice,$sortOrder]);
  else {if(!Database::scalar('SELECT id FROM plans WHERE id=?',[$id]))throw new \\DomainException('Plan not found.');Database::run('UPDATE plans SET product_id=?,slug=?,name=?,description=?,monthly_price=?,yearly_price=?,sort_order=?,version=version+1 WHERE id=?',[$productId,$slug,$name,$description,$monthlyPrice,$yearlyPrice,$sortOrder,$id]);}
  return $id;
 }
 public function setEntitlements(int $planId,array $entitlements):void {
  if(!Database::scalar('SELECT id FROM plans WHERE id=?',[$planId]))throw new \DomainException('Plan not found.');
  $pdo=Database::pdo();$pdo->beginTransaction();
  try{
   Database::run('DELETE FROM plan_entitlements WHERE plan_id=?',[$planId]);
   foreach($entitlements as $key=>$value){
    if(!is_string($key)||!preg_match('/^[a-z][a-z0-9_.-]{1,118}$/',$key))throw new \InvalidArgumentException('Invalid feature key.');
    $feature=Database::one('SELECT value_type FROM features WHERE feature_key=?',[$key]);
    if(!$feature)throw new \DomainException('Feature not registered: '.$key);
    if($feature['value_type']==='boolean'&&!is_bool($value))throw new \InvalidArgumentException('Boolean entitlement requires a boolean value.');
    if($feature['value_type']==='integer'&&(!is_int($value)||$value<0))throw new \InvalidArgumentException('Integer entitlement requires a non-negative integer.');
    Database::run('INSERT INTO plan_entitlements(plan_id,feature_key,value_json) VALUES(?,?,?)',[$planId,$key,json_encode($value,JSON_THROW_ON_ERROR)]);
   }
   Database::run('UPDATE plans SET version=version+1 WHERE id=?',[$planId]);$pdo->commit();
  }catch(\Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
 }
 public function setStatus(int $planId,string $status,bool $active=true):void {
  if(!in_array($status,['development','testing','published','disabled'],true))throw new \InvalidArgumentException('Invalid plan status.');
  if(!Database::scalar('SELECT id FROM plans WHERE id=?',[$planId]))throw new \DomainException('Plan not found.');
  Database::run('UPDATE plans SET status=?,is_active=?,version=version+1 WHERE id=?',[$status,$active?1:0,$planId]);
 }
 public function registerFeature(string $key,string $name,string $type='boolean'):void {
  if(!preg_match('/^[a-z][a-z0-9_.-]{1,118}$/',$key)||trim($name)===''||!in_array($type,['boolean','integer','json'],true))throw new \InvalidArgumentException('Invalid feature.');
  Database::run('INSERT INTO features(feature_key,name,value_type) VALUES(?,?,?) ON DUPLICATE KEY UPDATE name=VALUES(name),value_type=VALUES(value_type)',[$key,$name,$type]);
 }
}