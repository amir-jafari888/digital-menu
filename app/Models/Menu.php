<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Core\Model;
use App\Core\Security;

final class Menu extends Model
{
    protected string $table = 'menus';
    protected array $fillable = ['tenant_id', 'name', 'is_default', 'is_published'];

    /** @return array<int, array<string, mixed>> */
    public function forTenant(int $tenantId): array
    {
        return Database::all(
            'SELECT m.*,
                    (SELECT COUNT(*) FROM categories c WHERE c.menu_id = m.id) AS categories_count,
                    (SELECT COUNT(*) FROM products p WHERE p.tenant_id = m.tenant_id
                        AND p.category_id IN (SELECT id FROM categories WHERE menu_id = m.id)) AS products_count
             FROM menus m WHERE m.tenant_id = ? ORDER BY m.is_default DESC, m.id ASC',
            [$tenantId]
        );
    }

    /** @return array<int,array<string,mixed>> */
    public function forTenantProduct(int $tenantId,int $productId): array
    {
        return Database::all(
            'SELECT m.*,
                    (SELECT COUNT(*) FROM categories c WHERE c.menu_id=m.id AND c.tenant_id=m.tenant_id) AS categories_count,
                    (SELECT COUNT(*) FROM products p WHERE p.tenant_id=m.tenant_id AND p.category_id IN (SELECT id FROM categories WHERE menu_id=m.id AND tenant_id=m.tenant_id)) AS products_count
             FROM menus m WHERE m.tenant_id=? AND m.saas_product_id=? ORDER BY m.is_default DESC,m.id ASC',
            [$tenantId,$productId]
        );
    }

    public function createForTenantProduct(int $tenantId,int $productId,string $name): int
    {
        $name=trim($name);
        if($name===''||mb_strlen($name)>100)throw new \InvalidArgumentException('Menu name must contain 1 to 100 characters.');
        $pdo=Database::pdo();$pdo->beginTransaction();
        try {
            $product=Database::one(
                'SELECT p.id FROM saas_products p JOIN industries i ON i.id=p.industry_id JOIN tenants t ON t.id=?
                 WHERE p.id=? AND (p.industry_id=t.industry_id OR i.slug=\'other\') AND p.status<>\'disabled\' AND i.status<>\'disabled\' LIMIT 1 FOR UPDATE',
                [$tenantId,$productId]
            );
            if(!$product)throw new \DomainException('Product is not available to this tenant.');
            $isDefault=(int)Database::scalar('SELECT COUNT(*) FROM menus WHERE tenant_id=? AND saas_product_id=?',[$tenantId,$productId])===0?1:0;
            $id=Database::insert('INSERT INTO menus(tenant_id,saas_product_id,name,is_default,is_published,qr_token) VALUES(?,?,?,?,1,?)',[$tenantId,$productId,$name,$isDefault,Security::randomToken(16)]);
            $pdo->commit();return $id;
        } catch(\Throwable $error) { if($pdo->inTransaction())$pdo->rollBack();throw $error; }
    }

    /** @return array<string,mixed>|null */
    public function findForTenantProduct(int $menuId,int $tenantId,int $productId): ?array
    {
        return Database::one('SELECT * FROM menus WHERE id=? AND tenant_id=? AND saas_product_id=? LIMIT 1',[$menuId,$tenantId,$productId]);
    }

    public function belongsToTenantProduct(int $menuId,int $tenantId,int $productId): bool
    {
        return (int)Database::scalar('SELECT COUNT(*) FROM menus WHERE id=? AND tenant_id=? AND saas_product_id=?',[$menuId,$tenantId,$productId])>0;
    }

    public function makeDefaultForProduct(int $tenantId,int $productId,int $menuId): void
    {
        $pdo=Database::pdo();$pdo->beginTransaction();
        try {
            $menu=Database::one('SELECT id FROM menus WHERE id=? AND tenant_id=? AND saas_product_id=? FOR UPDATE',[$menuId,$tenantId,$productId]);
            if(!$menu)throw new \DomainException('Menu is outside the selected product scope.');
            Database::run('UPDATE menus SET is_default=0 WHERE tenant_id=? AND saas_product_id=?',[$tenantId,$productId]);
            Database::run('UPDATE menus SET is_default=1 WHERE id=? AND tenant_id=? AND saas_product_id=?',[$menuId,$tenantId,$productId]);
            $pdo->commit();
        } catch(\Throwable $error) { if($pdo->inTransaction())$pdo->rollBack();throw $error; }
    }

    /** @return array<string, mixed>|null */
    public function defaultFor(int $tenantId): ?array
    {
        return Database::one(
            'SELECT * FROM menus WHERE tenant_id = ? ORDER BY is_default DESC, id ASC LIMIT 1',
            [$tenantId]
        );
    }

    /** @return array<string, mixed>|null */
    public function publishedByQr(string $token): ?array
    {
        if (!preg_match('/^[a-f0-9]{32}$/i', $token)) {
            return null;
        }

        return Database::one(
            'SELECT m.*, t.name AS tenant_name, t.slug AS tenant_slug, t.description AS tenant_description,
                    t.logo AS tenant_logo, t.phone AS tenant_phone, t.address AS tenant_address
             FROM menus m JOIN tenants t ON t.id = m.tenant_id
             JOIN saas_products p ON p.id=m.saas_product_id AND (p.industry_id=t.industry_id OR EXISTS(SELECT 1 FROM industries io WHERE io.id=p.industry_id AND io.slug=\'other\')) AND p.status<>\'disabled\'
             JOIN industries i ON i.id=p.industry_id AND i.status<>\'disabled\'
             WHERE m.qr_token = ? AND m.is_published = 1 AND t.status = \'active\'
             LIMIT 1',
            [$token]
        );
    }

    /** @return array<string, mixed>|null */
    public function publishedDefaultForTenant(int $tenantId): ?array
    {
        return Database::one(
            'SELECT m.*, t.name AS tenant_name, t.slug AS tenant_slug, t.description AS tenant_description,
                    t.logo AS tenant_logo, t.phone AS tenant_phone, t.address AS tenant_address
             FROM menus m JOIN tenants t ON t.id = m.tenant_id
             JOIN saas_products p ON p.id=m.saas_product_id AND (p.industry_id=t.industry_id OR EXISTS(SELECT 1 FROM industries io WHERE io.id=p.industry_id AND io.slug=\'other\')) AND p.status<>\'disabled\'
             JOIN industries i ON i.id=p.industry_id AND i.status<>\'disabled\'
             WHERE m.tenant_id = ? AND m.is_published = 1 AND t.status = \'active\'
             ORDER BY m.is_default DESC, m.id ASC LIMIT 1',
            [$tenantId]
        );
    }

    public function createForTenant(int $tenantId, string $name, bool $isDefault = false): int
    {
        return $this->create([
            'tenant_id'    => $tenantId,
            'name'         => $name,
            'is_default'   => $isDefault ? 1 : 0,
            'is_published' => 1,
            'qr_token'     => Security::randomToken(16),
        ]);
    }

    public function makeDefault(int $tenantId, int $menuId): void
    {
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            Database::run('UPDATE menus SET is_default = 0 WHERE tenant_id = ?', [$tenantId]);
            Database::run('UPDATE menus SET is_default = 1 WHERE id = ? AND tenant_id = ?', [$menuId, $tenantId]);
            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    public function belongsToTenant(int $menuId, int $tenantId): bool
    {
        return (int) Database::scalar(
            'SELECT COUNT(*) FROM menus WHERE id = ? AND tenant_id = ?',
            [$menuId, $tenantId]
        ) > 0;
    }
}
