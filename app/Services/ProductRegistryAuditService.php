<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

/**
 * Read-only audit of the 21 industry product registry.
 * It never changes lifecycle state or publishes a product/module/capability.
 */
final class ProductRegistryAuditService
{
    public const INDUSTRY_PRODUCT_COUNT = 21;

    /** @return array<string,mixed> */
    public function auditAll(): array
    {
        $registry = new RegistryService();
        $products = Database::all(
            "SELECT p.id,p.slug,p.name,p.status,i.slug AS industry_slug,i.status AS industry_status
             FROM saas_products p
             JOIN industries i ON i.id=p.industry_id
             WHERE i.slug<>'other'
             ORDER BY p.sort_order,p.id"
        );

        $productRows = [];
        $errors = [];
        foreach ($products as $product) {
            $composition = $registry->validateProductComposition((int) $product['id']);
            $modules = [];
            foreach ($composition['modules'] as $module) {
                $modules[] = [
                    'slug' => (string) $module['slug'],
                    'version' => (string) $module['version'],
                    'status' => (string) $module['status'],
                    'required' => (bool) ($module['is_required'] ?? false),
                ];
            }
            $rowErrors = $composition['errors'];
            if ($product['status'] !== 'published' || $product['industry_status'] !== 'published') {
                // Development is a valid catalog state, but blocks tenant operation.
                $releaseState = 'owner_release_required';
            } else {
                $releaseState = 'published';
            }
            if (!$composition['valid']) {
                $errors[] = $product['slug'].': '.implode('; ', $rowErrors);
            }
            $productRows[] = [
                'product_id' => (int) $product['id'],
                'product_slug' => (string) $product['slug'],
                'industry_slug' => (string) $product['industry_slug'],
                'product_status' => (string) $product['status'],
                'industry_status' => (string) $product['industry_status'],
                'composition_valid' => (bool) $composition['valid'],
                'release_state' => $releaseState,
                'modules' => $modules,
                'errors' => $rowErrors,
            ];
        }

        $capabilities = Database::all(
            "SELECT i.slug AS industry_slug,ic.capability_key,ic.delivery_status,ic.entitlement_key,f.value_type AS entitlement_type,
                    COUNT(DISTINCT CASE WHEN mc.capability_mode IN ('provides','extends') THEN m.id END) AS provider_count,
                    COUNT(DISTINCT CASE WHEN mc.capability_mode IN ('provides','extends') AND m.status='published' THEN m.id END) AS published_provider_count
             FROM industry_capabilities ic
             JOIN industries i ON i.id=ic.industry_id
             LEFT JOIN module_capabilities mc ON mc.capability_id=ic.id
             LEFT JOIN modules m ON m.id=mc.module_id
             LEFT JOIN features f ON f.feature_key=ic.entitlement_key
             WHERE i.slug<>'other'
             GROUP BY i.slug,i.sort_order,ic.id,ic.sort_order,ic.capability_key,ic.delivery_status,ic.entitlement_key
             ORDER BY i.sort_order,ic.sort_order,ic.id"
        );

        $capabilityErrors = [];
        foreach ($capabilities as $capability) {
            if ($capability['delivery_status'] === 'available' && (int) $capability['published_provider_count'] < 1) {
                $capabilityErrors[] = $capability['industry_slug'].':'.$capability['capability_key'].' claims availability without a published provider';
            }
            if ($capability['entitlement_key'] === null) {
                $capabilityErrors[] = $capability['industry_slug'].':'.$capability['capability_key'].' has no capability entitlement gate';
            } elseif ($capability['entitlement_type'] !== 'boolean') {
                $capabilityErrors[] = $capability['industry_slug'].':'.$capability['capability_key'].' must use a boolean entitlement gate';
            }
        }

        $moduleCount = (int) Database::scalar('SELECT COUNT(*) FROM modules');
        $unmappedModules = Database::all(
            "SELECT m.slug FROM modules m
             WHERE NOT EXISTS (SELECT 1 FROM module_capabilities mc WHERE mc.module_id=m.id)
               AND JSON_UNQUOTE(JSON_EXTRACT(m.manifest_json,'$.type'))='industry'
             ORDER BY m.slug"
        );

        return [
            'expected_industry_products' => self::INDUSTRY_PRODUCT_COUNT,
            'industry_products_found' => count($productRows),
            'product_count_matches' => count($productRows) === self::INDUSTRY_PRODUCT_COUNT,
            'composition_valid_count' => count(array_filter($productRows, static fn(array $p): bool => $p['composition_valid'])),
            'products' => $productRows,
            'module_count' => $moduleCount,
            'industry_modules_without_capability_links' => array_column($unmappedModules, 'slug'),
            'capability_count' => count($capabilities),
            'capabilities' => $capabilities,
            'errors' => array_merge($errors, $capabilityErrors),
            'release_policy' => 'No product, module, plan or industry is published by this audit.',
        ];
    }

    public function assertAllCompositionsValid(): void
    {
        $report = $this->auditAll();
        if (!$report['product_count_matches'] || $report['composition_valid_count'] !== self::INDUSTRY_PRODUCT_COUNT || $report['errors'] !== []) {
            throw new \DomainException('Product registry audit failed: '.implode('; ', $report['errors']));
        }
    }
}
