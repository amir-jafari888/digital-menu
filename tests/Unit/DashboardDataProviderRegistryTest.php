<?php
declare(strict_types=1);

require dirname(__DIR__, 2) . '/app/bootstrap.php';

use App\Core\TenantContext;
use App\Dashboard\DashboardDataProviderRegistry;
use App\Dashboard\DashboardDataQuery;
use App\Dashboard\DashboardRecordDataProvider;
use App\Dashboard\DashboardOperationalRecordProvider;

$assert = static function (bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
};
$provider = new DashboardRecordDataProvider();
$products = $provider::supportedProducts();
$operational = new DashboardOperationalRecordProvider();
$operational = new DashboardOperationalRecordProvider();
$assert(count($products) === 19, 'Generic provider must cover exactly the 19 non-pilot registered products.');
$assert(!$provider->supports('restaurant-management') && !$provider->supports('salon-management'), 'Restaurant and salon must keep their specialized providers.');
$assert($operational->supports('restaurant-management') && $operational->supports('salon-management'), 'Specialized providers must cover the restaurant and salon pilot products.');
$assert(count(array_unique(array_merge($products, ['restaurant-management', 'salon-management']))) === 21, 'Provider contracts must cover all 21 SaaS products.');
$assert($operational->supports('restaurant-management') && $operational->supports('salon-management'), 'Specialized providers must cover the restaurant and salon pilot products.');
$assert(count(array_unique(array_merge($products, ['restaurant-management', 'salon-management']))) === 21, 'Provider contracts must cover all 21 SaaS products.');

$registry = DashboardDataProviderRegistry::withGenericRecordProvider();
$context = new TenantContext(1, 1, 1, 5, 9);
$result = $registry->fetch('unsupported-product', $context, DashboardDataQuery::fromArray([]));
$assert($result->state === 'unavailable', 'Unknown products must fail closed.');

try {
    $registry->fetch('education-management', new TenantContext(1, 1, 1, 0, 9), DashboardDataQuery::fromArray([]));
    throw new RuntimeException('A dashboard query without an explicitly selected branch must be rejected.');
} catch (DomainException) {
    // Expected: the provider must never silently aggregate branch 0/all branches.
}

echo "DashboardDataProviderRegistryTest: OK
";
