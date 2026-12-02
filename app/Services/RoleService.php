<?php
declare(strict_types=1);
namespace App\Services;
use App\Core\Database;
final class RoleService {
    public function create(int $tenantId,string $slug,string $name,array $permissionSlugs):int {
        if($tenantId<1||$slug==='platform_admin'||!preg_match('/^[a-z][a-z0-9_.-]{1,78}$/',$slug)||trim($name)==='')throw new \InvalidArgumentException('Invalid role.');
        $permissions=$this->resolvePermissions($permissionSlugs);
        $pdo=Database::pdo();$pdo->beginTransaction();
        try{$id=Database::insert('INSERT INTO roles(tenant_id,slug,name,is_system) VALUES(?,?,?,0)',[$tenantId,$slug,$name]);foreach($permissions as $permissionId)Database::run('INSERT INTO role_permissions(role_id,permission_id) VALUES(?,?)',[$id,$permissionId]);$pdo->commit();return $id;}
        catch(\Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }
    public function sync(int $roleId,int $tenantId,array $permissionSlugs):void {
        if(!Database::scalar('SELECT id FROM roles WHERE id=? AND tenant_id=? AND is_system=0',[$roleId,$tenantId]))throw new \DomainException('Custom role not found in tenant.');
        $permissions=$this->resolvePermissions($permissionSlugs);$pdo=Database::pdo();$pdo->beginTransaction();
        try{Database::run('DELETE FROM role_permissions WHERE role_id=?',[$roleId]);foreach($permissions as $permissionId)Database::run('INSERT INTO role_permissions(role_id,permission_id) VALUES(?,?)',[$roleId,$permissionId]);$pdo->commit();}
        catch(\Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }
    public function registerPermission(string $slug,string $name):void {
        if(!preg_match('/^[a-z][a-z0-9_.-]{1,118}$/',$slug)||trim($name)==='')throw new \InvalidArgumentException('Invalid permission.');
        Database::run('INSERT INTO permissions(slug,name) VALUES(?,?) ON DUPLICATE KEY UPDATE name=VALUES(name)',[$slug,$name]);
    }
    private function resolvePermissions(array $slugs):array {
        $slugs=array_values(array_unique($slugs));if(!$slugs)return [];
        foreach($slugs as $slug)if(!is_string($slug))throw new \InvalidArgumentException('Invalid permission list.');
        $rows=Database::all('SELECT id,slug FROM permissions WHERE slug IN ('.implode(',',array_fill(0,count($slugs),'?')).')',$slugs);
        if(count($rows)!==count($slugs))throw new \DomainException('Unknown permission in role definition.');
        return array_map(static fn(array $r):int=>(int)$r['id'],$rows);
    }
}