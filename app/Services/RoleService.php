<?php
declare(strict_types=1);
namespace App\Services;
use App\Core\Database;
final class RoleService {
    public function create(int $tenantId,string $slug,string $name,array $permissionSlugs):int {
        if($tenantId<1||!preg_match('/^[a-z][a-z0-9_.-]{1,78}$/',$slug)||trim($name)==='')throw new \InvalidArgumentException('Invalid role.');
        $pdo=Database::pdo();$pdo->beginTransaction();
        try{
            $id=Database::insert('INSERT INTO roles(tenant_id,slug,name,is_system) VALUES(?,?,?,0)',[$tenantId,$slug,$name]);
            $this->sync($id,$tenantId,$permissionSlugs);
            $pdo->commit();return $id;
        }catch(\Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }
    public function sync(int $roleId,int $tenantId,array $permissionSlugs):void {
        $role=Database::one('SELECT id FROM roles WHERE id=? AND tenant_id=? AND is_system=0',[$roleId,$tenantId]);
        if(!$role)throw new \DomainException('Custom role not found in tenant.');
        $permissions=array_values(array_unique($permissionSlugs));
        if($permissions){
            $found=Database::all('SELECT id,slug FROM permissions WHERE slug IN ('.implode(',',array_fill(0,count($permissions),'?')).')',$permissions);
            if(count($found)!==count($permissions))throw new \DomainException('Unknown permission in role definition.');
        }
        $pdo=Database::pdo();$pdo->beginTransaction();
        try{Database::run('DELETE FROM role_permissions WHERE role_id=?',[$roleId]);foreach($found??[] as $p)Database::run('INSERT INTO role_permissions(role_id,permission_id) VALUES(?,?)',[$roleId,(int)$p['id']]);$pdo->commit();}
        catch(\Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }
}