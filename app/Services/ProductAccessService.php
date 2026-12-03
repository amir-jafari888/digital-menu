<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\TenantContext;

/**
 * Product-wide gate shared by every authenticated product-scoped API route.
 * Module-specific services must still enforce their own ModuleAccess + Permission.
 */
final class ProductAccessService
{
    /** @return array<string,mixed> */
    public function assertOperational(TenantContext $context): array
    {
        if ($context->productId < 1) {
            throw new \DomainException('Product context is required.');
        }

        TenantContext::resolve(
            $context->userId,
            $context->tenantId,
            $context->branchId,
            $context->productId
        );

        $product = Database::one(
            'SELECT p.id,p.slug,p.name,p.status,i.id AS industry_id,i.slug AS industry_slug,i.status AS industry_status
             FROM saas_products p
             JOIN industries i ON i.id=p.industry_id
             WHERE p.id=?',
            [$context->productId]
        );
        if (!$product) {
            throw new \DomainException('Product not found.');
        }
        if ($product['status'] !== 'published' || $product['industry_status'] !== 'published') {
            throw new \DomainException('Product and industry must be explicitly published before operational access.');
        }

        if ($product['industry_slug'] === 'other') {
            // Legacy generic core product is retained for compatibility.
            $composition = ['valid' => true, 'modules' => [], 'errors' => []];
        } else {
            $composition = (new RegistryService())->validateProductComposition($context->productId);
            if (!$composition['valid']) {
                throw new \\DomainException('Product composition is invalid: '.implode('; ', $composition['errors']));
            }
            foreach ($composition['modules'] as $module) {
                if ($module['status'] !== 'published') {
                    throw new \\DomainException('Every module in a published product composition must be published.');
                }
            }
        }

        $subscription = Database::one(
            "SELECT id,plan_id,status,starts_at,ends_at
             FROM subscriptions
             WHERE tenant_id=? AND product_id=?
               AND status IN ('trial','active')
               AND starts_at<=CURRENT_DATE AND ends_at>=CURRENT_DATE
             ORDER BY id DESC LIMIT 1",
            [$context->tenantId, $context->productId]
        );
        if (!$subscription) {
            throw new \DomainException('An active subscription is required for this product.');
        }

        return [
            'product' => $product,
            'subscription_id' => (int) $subscription['id'],
            'composition' => $composition,
        ];
    }

    public function assertModule(TenantContext $context, string $moduleSlug): void
    {
        $this->assertOperational($context);
        (new ModuleAccessService())->assertEnabled($context, $moduleSlug);
    }
}
