<?php
declare(strict_types=1);
namespace App\Services;
use App\Core\Database;
use App\Core\Security;
use App\Core\TenantContext;

final class MenuProductService
{
    public function list(TenantContext $context): array
    {
        return Database::all('SELECT id,tenant_id,saas_product_id,name,is_default,is_published,qr_token,created_at FROM menus WHERE tenant_id=? AND saas_product_id=? ORDER BY is_default DESC,id ASC',[$context->tenantId,$context->productId]);
    }
    public function create(TenantContext $context,string $name): int
    {
        $name=trim($name);
        if($name===''||mb_strlen($name)>100)throw new \InvalidArgumentException('Menu name must contain 1 to 100 characters.');
        $pdo=Database::pdo();
        $pdo->beginTransaction();
        try {
            $product=Database::one('SELECT p.id FROM saas_products p JOIN industries i ON i.id=p.industry_id JOIN tenants t ON t.id=? WHERE p.id=? AND (p.industry_id=t.industry_id OR i.slug=\'other\') AND p.status<>\'disabled\' AND i.status<>\'disabled\' LIMIT 1 FOR UPDATE',[$context->tenantId,$context->productId]);
            if(!$product)throw new \DomainException('Product is not available to this tenant.');
            $default=(int)Database::scalar('SELECT COUNT(*) FROM menus WHERE tenant_id=? AND saas_product_id=?',[$context->tenantId,$context->productId])===0?1:0;
            $id=Database::insert('INSERT INTO menus(tenant_id,saas_product_id,name,is_default,is_published,qr_token) VALUES(?,?,?,?,1,?)',[$context->tenantId,$context->productId,$name,$default,Security::randomToken(16)]);
            $pdo->commit();
            return $id;
        } catch(\Throwable $error) {
            if($pdo->inTransaction())$pdo->rollBack();
            throw $error;
        }
    }
    public function assignExisting(TenantContext $context,int $menuId): void
    {
        if($menuId<1)throw new \InvalidArgumentException('Invalid menu id.');
        $pdo=Database::pdo();
        $pdo->beginTransaction();
        try {
            $menu=Database::one('SELECT id,saas_product_id FROM menus WHERE id=? AND tenant_id=? FOR UPDATE',[$menuId,$context->tenantId]);
            if(!$menu)throw new \DomainException('Menu is outside tenant scope.');
            if($menu['saas_product_id']!==null&&(int)$menu['saas_product_id']!==$context->productId)throw new \DomainException('Menu already belongs to another SaaS product.');
            if((int)Database::scalar('SELECT COUNT(*) FROM orders WHERE tenant_id=? AND menu_id=?',[$context->tenantId,$menuId])>0)throw new \DomainException('A menu with historical orders cannot be reassigned automatically.');
            Database::run('UPDATE menus SET saas_product_id=? WHERE id=? AND tenant_id=? AND (saas_product_id IS NULL OR saas_product_id=?)',[$context->productId,$menuId,$context->tenantId,$context->productId]);
            $pdo->commit();
        } catch(\Throwable $error) {
            if($pdo->inTransaction())$pdo->rollBack();
            throw $error;
        }
    }
}
