<?php
declare(strict_types=1);

namespace App\Dashboard;

use App\Core\TenantContext;
use App\Services\ProductAccessService;
use App\Services\BranchService;

final class DashboardPageService
{
    /** @return array<string,mixed> */
    public function resolve(string $product, string $path, TenantContext $context): array
    {
        return $this->resolvePath($this->authorizedManifest($product, $context), $path, $context, $product);
    }

    /** @return array<string,mixed> */
    public function resolveById(string $product, string $pageId, TenantContext $context): array
    {
        $manifest = $this->authorizedManifest($product, $context);
        $page = null;

        foreach (($manifest['pages'] ?? []) as $candidate) {
            if (($candidate['id'] ?? null) === $pageId) {
                $page = $candidate;
                break;
            }
        }

        if ($page === null) {
            return $this->notFound($manifest, $context);
        }

        return $this->resolvePath($manifest, (string) $page['route'], $context, $product);
    }

    /** @return array<string,mixed> */
    private function authorizedManifest(string $product, TenantContext $context): array
    {
        $access = (new ProductAccessService())->assertOperational($context);
        $authorizedProduct = (string) ($access['product']['slug'] ?? '');
        if ($authorizedProduct === '' || $authorizedProduct !== $product) {
            throw new \DomainException('Dashboard product does not match the authorized product context.');
        }

        return (new DashboardEngine())->resolve($authorizedProduct, $context);
    }

    /** @param array<string,mixed> $manifest @return array<string,mixed> */
    private function resolvePath(array $manifest, string $path, TenantContext $context, string $product): array
    {
        $pageResult = (new PageEngine())->resolveManifest($manifest, $path);
        $branches = (new BranchService())->accessibleFor($context);
        if ($pageResult['state'] !== 'ready' || !is_array($pageResult['page'])) {
            return [
                'manifest' => $manifest,
                'page' => null,
                'layout' => $pageResult['layout'],
                'theme' => $pageResult['theme'],
                'widgets' => [],
                'branches' => $branches,
                'branch_id' => $context->branchId,
                'state' => 'not_found',
            ];
        }

        $widgetEngine = DashboardWidgetProviderRegistry::create($product);
        $widgets = [];
        foreach ($pageResult['page']['widgets'] ?? [] as $widget) {
            $resolved = $widgetEngine->resolve($widget, $context);

            // The generic record widget is backed by the versioned data-provider
            // contract. Restaurant and salon retain their specialized providers.
            if (
                in_array(($resolved['state'] ?? ''), ['ready', 'empty'], true)
                && ($widget['type'] ?? '') === 'table'
                && (
                    ($product === 'restaurant-management' && ($widget['id'] ?? '') === 'orders-table')
                    || ($product === 'salon-management' && ($widget['id'] ?? '') === 'appointments-table')
                    || (!in_array($product, ['restaurant-management', 'salon-management'], true) && ($widget['id'] ?? '') === 'records-table')
                )
            ) {
                $queryInput = is_array($widget['data_query'] ?? null) ? $widget['data_query'] : [];
                $query = DashboardDataQuery::fromArray(
                    $queryInput,
                    ['created_at', 'id', 'status'],
                    ['status']
                );
                $dataResult = DashboardDataProviderRegistry::withDefaultProviders()->fetch($product, $context, $query);
                $resolved['state'] = $dataResult->state;
                $resolved['message'] = $dataResult->message;
                $columns = match ($product) {
                    'restaurant-management' => ['code' => 'کد سفارش', 'status' => 'وضعیت', 'created_at' => 'زمان ثبت'],
                    'salon-management' => ['id' => 'شناسه', 'status' => 'وضعیت', 'created_at' => 'شروع', 'ends_at' => 'پایان'],
                    default => ['code' => 'شناسه', 'status' => 'وضعیت', 'created_at' => 'زمان ثبت'],
                };
                $resolved['data'] = [
                    'columns' => $columns,
                    'rows' => $dataResult->rows,
                    'pagination' => $dataResult->meta,
                ];
            }

            $widgets[] = $resolved;
        }

        return [
            'manifest' => $manifest,
            'page' => $pageResult['page'],
            'layout' => $pageResult['layout'],
            'theme' => $pageResult['theme'],
            'widgets' => $widgets,
            'branches' => $branches,
            'branch_id' => $context->branchId,
            'state' => 'ready',
        ];
    }

    /** @param array<string,mixed> $manifest @return array<string,mixed> */
    private function notFound(array $manifest, TenantContext $context): array
    {
        $layout = (new LayoutEngine())->resolve($manifest);
        $branches = (new BranchService())->accessibleFor($context);

        return [
            'manifest' => $manifest,
            'page' => null,
            'layout' => $layout,
            'theme' => $manifest['theme'] ?? [],
            'widgets' => [],
            'branches' => $branches,
            'branch_id' => $context->branchId,
            'state' => 'not_found',
        ];
    }
}
