<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\TenantContext;

final class ModuleAccessService
{
    /**
     * Enforce product composition and commercial feature gates in the backend.
     * Only the requested module and its required dependency closure are gated;
     * unrelated optional modules must not disable each other.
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
        $activeSubscriptionId = Database::scalar(
            "SELECT id FROM subscriptions
             WHERE tenant_id=? AND product_id=? AND status IN ('trial','active')
               AND starts_at<=CURDATE() AND ends_at>=CURDATE()
             ORDER BY id DESC LIMIT 1",
            [$context->tenantId, $context->productId]
        );
        if (!$activeSubscriptionId) {
            throw new \DomainException('An active subscription is required for this product.');
        }

        $modulesById = [];
        $target = null;
        foreach ($composition['modules'] as $candidate) {
            $moduleId = (int) $candidate['module_id'];
            $modulesById[$moduleId] = $candidate;
            if ($candidate['slug'] === $moduleSlug) {
                $target = $candidate;
            }
        }
        if ($target === null) {
            throw new \DomainException('Module is not enabled for this product.');
        }

        $requiredModuleIds = $this->requiredDependencyClosure((int) $target['module_id'], $modulesById);
        $entitlementKeys = [];
        foreach ($requiredModuleIds as $moduleId) {
            foreach (Database::all(
                'SELECT feature_key FROM module_entitlements WHERE module_id=? AND is_required=1',
                [$moduleId]
            ) as $entitlement) {
                $entitlementKeys[(string) $entitlement['feature_key']] = true;
            }

            // Capability-level commercial gates are independent from module metadata.
            foreach (Database::all(
                'SELECT ic.entitlement_key
                 FROM module_capabilities mc
                 JOIN industry_capabilities ic ON ic.id=mc.capability_id
                 WHERE mc.module_id=? AND ic.industry_id=? AND ic.entitlement_key IS NOT NULL',
                [$moduleId, (int) $composition['product']['industry_id']]
            ) as $capability) {
                $entitlementKeys[(string) $capability['entitlement_key']] = true;
            }
        }

        $entitlementService = new EntitlementService();
        foreach (array_keys($entitlementKeys) as $featureKey) {
            $entitlementService->require($context, $featureKey);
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

    /**
     * Resolve the requested module plus required dependencies from immutable
     * version snapshots. Optional and conflict declarations are not activated.
     *
     * @param array<int,array<string,mixed>> $modulesById
     * @return array<int,int>
     */
    private function requiredDependencyClosure(int $rootModuleId, array $modulesById): array
    {
        $queue = [$rootModuleId];
        $resolved = [];
        while ($queue !== []) {
            $moduleId = array_shift($queue);
            if (isset($resolved[$moduleId])) {
                continue;
            }
            if (!isset($modulesById[$moduleId])) {
                throw new \DomainException('Required module dependency is missing from product composition.');
            }
            $resolved[$moduleId] = true;

            $versionId = (int) Database::scalar(
                'SELECT id FROM module_versions WHERE module_id=? AND version=?',
                [$moduleId, (string) $modulesById[$moduleId]['version']]
            );
            if ($versionId < 1) {
                throw new \DomainException('Module version snapshot is missing.');
            }
            foreach (Database::all(
                "SELECT dependency_module_id FROM module_dependencies
                 WHERE module_version_id=? AND dependency_type='required'",
                [$versionId]
            ) as $dependency) {
                $queue[] = (int) $dependency['dependency_module_id'];
            }
        }

        return array_map('intval', array_keys($resolved));
    }
}
