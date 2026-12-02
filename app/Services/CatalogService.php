<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

final class CatalogService
{
    public function industries(bool $publishedOnly = true): array
    {
        $where = $publishedOnly ? "WHERE status='published'" : "WHERE status<>'disabled'";

        return Database::all(
            'SELECT id,slug,name,description,status FROM industries ' . $where . ' ORDER BY sort_order,id'
        );
    }

    public function products(?string $industrySlug = null, bool $publishedOnly = true): array
    {
        $where = $publishedOnly
            ? "pr.status='published' AND i.status='published'"
            : "pr.status<>'disabled' AND i.status<>'disabled'";
        $params = [];
        if ($industrySlug !== null) {
            $where .= ' AND i.slug=?';
            $params[] = $industrySlug;
        }

        return Database::all(
            'SELECT pr.id,pr.slug,pr.name,pr.description,pr.status,i.slug AS industry_slug
             FROM saas_products pr JOIN industries i ON i.id=pr.industry_id
             WHERE ' . $where . ' ORDER BY pr.sort_order,pr.id',
            $params
        );
    }

    public function plans(string $productSlug, bool $publishedOnly = true): array
    {
        $where = $publishedOnly
            ? "pr.status='published' AND i.status='published' AND pl.status='published'"
            : "pr.status<>'disabled' AND i.status<>'disabled' AND pl.status<>'disabled'";

        return Database::all(
            'SELECT pl.id,pl.slug,pl.name,pl.description,pl.monthly_price,pl.yearly_price,pl.product_id
             FROM plans pl JOIN saas_products pr ON pr.id=pl.product_id
             JOIN industries i ON i.id=pr.industry_id
             WHERE pr.slug=? AND ' . $where . ' ORDER BY pl.sort_order,pl.id',
            [$productSlug]
        );
    }

    public function industryCapabilities(string $industrySlug, bool $publishedOnly = false): array
    {
        $where = $publishedOnly ? " AND ic.delivery_status='available' AND i.status='published'" : '';

        return Database::all(
            'SELECT ic.capability_key,ic.name,ic.description,ic.capability_group,ic.delivery_status,
                    ic.entitlement_key,ic.metadata_json
             FROM industry_capabilities ic JOIN industries i ON i.id=ic.industry_id
             WHERE i.slug=? AND i.status<>'disabled' ' . $where . '
             ORDER BY ic.sort_order,ic.id',
            [$industrySlug]
        );
    }

    public function industryModules(string $industrySlug, bool $publishedOnly = true): array
    {
        $where = $publishedOnly ? " AND m.status='published' AND i.status='published'" : " AND m.status<>'disabled'";

        return Database::all(
            'SELECT m.id,m.slug,m.name,m.version,m.status,im.requirement,im.enabled_by_default,
                    im.config_schema_json
             FROM industry_modules im JOIN industries i ON i.id=im.industry_id
             JOIN modules m ON m.id=im.module_id
             WHERE i.slug=? AND i.status<>'disabled' ' . $where . '
             ORDER BY im.sort_order,m.slug',
            [$industrySlug]
        );
    }

    public function productModules(string $productSlug, bool $publishedOnly = true): array
    {
        $where = $publishedOnly
            ? "p.status='published' AND i.status='published' AND m.status='published'"
            : "p.status<>'disabled' AND i.status<>'disabled' AND m.status<>'disabled'";

        return Database::all(
            'SELECT m.id,m.slug,m.name,m.version,m.status,pm.is_required,pm.is_enabled,
                    pm.version_constraint,pm.config_json
             FROM saas_products p JOIN industries i ON i.id=p.industry_id
             JOIN product_modules pm ON pm.product_id=p.id
             JOIN modules m ON m.id=pm.module_id
             WHERE p.slug=? AND ' . $where . '
             ORDER BY m.slug',
            [$productSlug]
        );
    }

    public function productComposition(int $productId): array
    {
        return (new RegistryService())->validateProductComposition($productId);
    }
}
