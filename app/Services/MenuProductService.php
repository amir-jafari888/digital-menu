<?php
declare(strict_types=1);
namespace App\Services;
use App\Core\Database;
use App\Core\TenantContext;
use App\Models\Menu;

final class MenuProductService
{
    public function list(TenantContext $context): array
    {
        return (new Menu())->forTenantProduct($context->tenantId,$context->productId);
    }

    public function create(TenantContext $context,string $name): int
    {
        return (new Menu())->createForTenantProduct($context->tenantId,$context->productId,$name);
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
