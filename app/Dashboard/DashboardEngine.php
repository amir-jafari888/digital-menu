<?php
declare(strict_types=1);

namespace App\Dashboard;

use App\Core\TenantContext;
use App\Services\AuthorizationService;
use App\Services\EntitlementService;

/**
 * Resolves a dashboard manifest into the safe, tenant-authorized UI contract.
 * It never executes route handlers, SQL, templates, or code from JSON.
 */
final class DashboardEngine
{
    public function __construct(
        private readonly DashboardConfigLoader $loader = new DashboardConfigLoader(),
        private readonly AuthorizationService $authorization = new AuthorizationService(),
        private readonly EntitlementService $entitlements = new EntitlementService()
    ) {
    }

    /** @return array<string,mixed> */
    public function resolve(string $product, TenantContext $context): array
    {
        $config = $this->loader->load($product);
        $navigation = array_values(array_filter(
            $config['navigation'],
            fn (array $item): bool => $this->allowed($item, $context)
        ));

        $pages = [];
        foreach ($config['pages'] as $page) {
            if (!$this->allowed($page, $context)) {
                continue;
            }
            $page['widgets'] = array_values(array_filter(
                $page['widgets'] ?? [],
                fn (array $widget): bool => $this->allowed($widget, $context)
            ));
            $pages[] = $page;
        }

        return [
            'schema_version' => $config['schema_version'],
            'product' => $config['product'],
            'name' => $config['name'],
            'layout' => (new LayoutEngine())->resolve($config),
            'theme' => $config['theme'],
            'navigation' => $navigation,
            'pages' => $pages,
        ];
    }

    /** @param array<string,mixed> $item */
    private function allowed(array $item, TenantContext $context): bool
    {
        if (isset($item['permission']) && !$this->authorization->allows($context, $item['permission'])) {
            return false;
        }
        if (isset($item['entitlement']) && !$this->entitlements->allows($context, $item['entitlement'])) {
            return false;
        }
        return true;
    }
}
