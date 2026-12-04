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
            $isRecordTable = ($widget['type'] ?? '') === 'table' && (
                ($product === 'restaurant-management' && ($widget['id'] ?? '') === 'orders-table')
                || ($product === 'salon-management' && ($widget['id'] ?? '') === 'appointments-table')
                || (!in_array($product, ['restaurant-management', 'salon-management'], true) && ($widget['id'] ?? '') === 'records-table')
            );

            if ($isRecordTable) {
                $blocked = $widgetEngine->preflight($widget, $context);
                if ($blocked !== null) {
                    $resolved = $blocked;
                } else {
                    $queryInput = is_array($widget['data_query'] ?? null) ? $widget['data_query'] : [];
                    $query = DashboardDataQuery::fromArray(
                        $queryInput,
                        ['created_at', 'id', 'status'],
                        ['status']
                    );
                    $dataResult = DashboardDataProviderRegistry::withDefaultProviders()->fetch($product, $context, $query);
                    $columns = match ($product) {
                        'restaurant-management' => ['code' => 'کد سفارش', 'status' => 'وضعیت', 'created_at' => 'زمان ثبت'],
                        'salon-management' => ['id' => 'شناسه', 'status' => 'وضعیت', 'created_at' => 'شروع', 'ends_at' => 'پایان'],
                        'education-management' => ['code' => 'کد هنرجو', 'full_name' => 'نام هنرجو', 'status' => 'وضعیت', 'created_at' => 'تاریخ ثبت'],
                        'travel-agency-management' => ['code' => 'کد حرکت', 'trip_title' => 'عنوان سفر', 'departure_at' => 'زمان حرکت', 'arrival_at' => 'زمان رسیدن', 'capacity' => 'ظرفیت', 'allocated_capacity' => 'ظرفیت تخصیص‌یافته', 'status' => 'وضعیت'],
                        default => ['code' => 'شناسه', 'status' => 'وضعیت', 'created_at' => 'زمان ثبت'],
                    };
                    $resolved = [
                        'id' => (string) ($widget['id'] ?? ''),
                        'type' => 'table',
                        'title' => (string) ($widget['title'] ?? ''),
                        'state' => $dataResult->state,
                        'data' => [
                            'columns' => $columns,
                            'rows' => $dataResult->rows,
                            'pagination' => $dataResult->meta,
                        ],
                        'message' => $dataResult->message,
                    ];
                    if (in_array($dataResult->state, ['ready', 'empty'], true)) {
                        if ($product === 'education-management') {
                            $resolved['education_actions'] = (new \App\Services\AuthorizationService())->allows($context, 'education.students.manage');
                        }
                        try {
                            if ($product === 'travel-agency-management') {
                                $workflowDefinition = (new \App\Services\BookingVerticalService())->dashboardDepartureWorkflowDefinition($context);
                            } elseif (in_array($product, ['restaurant-management', 'cafe-management'], true)) {
                                $workflowDefinition = \App\Services\OrderService::dashboardWorkflowDefinition($context);
                                try {
                                    $workflowDefinition['kitchen'] = (new \App\Services\HospitalityService())->dashboardTicketWorkflowDefinition($context);
                                } catch (\DomainException) {
                                    // The order workflow remains available when kitchen permissions are not granted.
                                }
                            } elseif ($product === 'salon-management') {
                                $workflowDefinition = (new \App\Services\SalonService())->dashboardWorkflowDefinition($context);
                            } else {
                                $workflowDefinition = (new \App\Services\IndustryVerticalService())->dashboardDefinition($context);
                            }
                            if ($workflowDefinition !== null) {
                                $resolved['workflow'] = $workflowDefinition;
                            }
                        } catch (\DomainException) {
                            // Keep the record table read-only when the industry module is not available.
                        }
                    }
                }
            } else {
                $resolved = $widgetEngine->resolve($widget, $context);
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
