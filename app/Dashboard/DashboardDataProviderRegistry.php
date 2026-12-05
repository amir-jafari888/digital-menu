<?php
declare(strict_types=1);

namespace App\Dashboard;

use App\Core\TenantContext;
use App\Core\Logger;

/** Resolves server-registered data providers; manifests never name PHP classes. */
final class DashboardDataProviderRegistry
{
    /** @var list<DashboardDataProviderInterface> */
    private array $providers = [];

    public function register(DashboardDataProviderInterface $provider): void
    {
        $this->providers[] = $provider;
    }

    public function fetch(string $product, TenantContext $context, DashboardDataQuery $query): DashboardDataResult
    {
        if ($context->productId < 1 || $context->tenantId < 1) {
            throw new \DomainException('Dashboard data requires an authenticated tenant and product.');
        }
        if ($context->branchId < 1) {
            return DashboardDataResult::unavailable('Select an accessible branch to view its dashboard data.');
        }
        $supported = false;
        foreach ($this->providers as $provider) {
            if ($provider->supports($product)) {
                $supported = true;
                break;
            }
        }
        if (!$supported) {
            return DashboardDataResult::unavailable('No dashboard data provider is registered for this product.');
        }

        $productAccess = (new \App\Services\ProductAccessService())->assertOperational($context);
        if (($productAccess['product']['slug'] ?? '') !== $product) {
            throw new \DomainException('Dashboard data provider does not match the active product context.');
        }
        foreach ($this->providers as $provider) {
            if ($provider->supports($product)) {
                try {
                    return $provider->fetch($product, $context, $query);
                } catch (\InvalidArgumentException|\DomainException $error) {
                    throw $error;
                } catch (\Throwable $error) {
                    Logger::error('Dashboard data provider failed', [
                        'product' => $product,
                        'exception' => $error::class,
                    ]);
                    return DashboardDataResult::error();
                }
            }
        }
        return DashboardDataResult::unavailable('No dashboard data provider is registered for this product.');
    }

    public static function withGenericRecordProvider(): self
    {
        $registry = new self();
        $registry->register(new DashboardRecordDataProvider());
        return $registry;
    }

    public static function withDefaultProviders(): self
    {
        $registry = new self();
        $registry->register(new DashboardOperationalRecordProvider());
        $registry->register(new DashboardRecordDataProvider());
        return $registry;
    }
}
