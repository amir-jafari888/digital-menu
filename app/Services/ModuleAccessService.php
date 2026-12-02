<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\TenantContext;

final class ModuleAccessService
{
    /**
     * Enforce module composition and commercial feature gates in the backend.
     * A visible navigation item is never treated as authorization.
     */
    public function assertEnabled(TenantContext $context, string $moduleSlug): void
    {
        if ($context->productId < 1) {
            throw new \DomainException('Product context is required for module access.');
        }
        TenantContext::resolve($context->userId, $context->tenantId, $context->branchId, $context->productId);
        if (!preg_match('/^[a-z][a-z0-9-]{1,98}[a-z0-9]$/', $moduleSlug)) {
            throw new \InvalidArgumentException('Invalid module identifier.');
        }

        $composition = (new RegistryService())->validateProductComposition($context->productId);
        if ($composition['product']['status'] !== 'published' || $composition['product']['industry_status'] !== 'published') {
            throw new \DomainException('Only published products and industries can be accessed by tenants.');
        }
        if (!$composition['valid']) {
            throw new \DomainException('Product module composition is invalid.');
        }

        $module = null;
        foreach ($composition['modules'] as $candidate) {
            if ($candidate['slug'] === $moduleSlug) {
                $module = $candidate;
                break;
            }
        }
        if ($module === null) {
            throw new \DomainException('Module is not enabled for this product.');
        }

        $entitlementService = new EntitlementService();
        foreach ($composition['modules'] as $resolvedModule) {
            $entitlements = Database::all(
                'SELECT feature_key,is_required FROM module_entitlements WHERE module_id=?',
                [(int) $resolvedModule['module_id']]
            );
            foreach ($entitlements as $entitlement) {
                if ((int) $entitlement['is_required'] === 1) {
                    $entitlementService->require($context, (string) $entitlement['feature_key']);
                }
            }
        }
    }

    public function requirePermission(TenantContext $context, string $moduleSlug, string $permission): void
    {
        $this->assertEnabled($context, $moduleSlug);
        $declared = (int) Database::scalar(
            'SELECT COUNT(*) FROM module_permissions mp
             JOIN modules m ON m.id=mp.module_id
             JOIN permissions p ON p.id=mp.permission_id
             WHERE m.slug=? AND p.slug=?',
            [$moduleSlug, $permission]
        );
        if ($declared !== 1) {
            throw new \DomainException('Permission is not declared by this module.');
        }

        (new AuthorizationService())->require($context, $permission);
    }
}
