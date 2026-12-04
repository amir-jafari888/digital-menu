<?php
declare(strict_types=1);

namespace App\Dashboard;

use App\Core\TenantContext;
use App\Services\ProductAccessService;

final class DashboardPageService
{
    /** @return array<string,mixed> */
    public function resolve(string $product, string $path, TenantContext $context): array
    {
        $access = (new ProductAccessService())->assertOperational($context);
        $authorizedProduct = (string) ($access['product']['slug'] ?? '');
        if ($authorizedProduct === '' || $authorizedProduct !== $product) {
            throw new \DomainException('Dashboard product does not match the authorized product context.');
        }

        $manifest = (new DashboardEngine())->resolve($authorizedProduct, $context);
        $pageResult = (new PageEngine())->resolveManifest($manifest, $path);

        if ($pageResult['state'] !== 'ready' || !is_array($pageResult['page'])) {
            return [
                'manifest' => $manifest,
                'page' => null,
                'layout' => $pageResult['layout'],
                'theme' => $pageResult['theme'],
                'widgets' => [],
                'state' => 'not_found',
            ];
        }

        $widgetEngine = DashboardWidgetProviderRegistry::create();
        $widgets = [];
        foreach ($pageResult['page']['widgets'] ?? [] as $widget) {
            $widgets[] = $widgetEngine->resolve($widget, $context);
        }

        return [
            'manifest' => $manifest,
            'page' => $pageResult['page'],
            'layout' => $pageResult['layout'],
            'theme' => $pageResult['theme'],
            'widgets' => $widgets,
            'state' => 'ready',
        ];
    }
}
