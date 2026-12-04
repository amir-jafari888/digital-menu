<?php
declare(strict_types=1);

namespace App\Dashboard;

use App\Core\TenantContext;

/** A provider reads data only for the authenticated tenant/product/selected branch. */
interface DashboardDataProviderInterface
{
    public function supports(string $product): bool;

    public function fetch(string $product, TenantContext $context, DashboardDataQuery $query): DashboardDataResult;
}
