<?php
declare(strict_types=1);

require dirname(__DIR__, 2) . '/app/bootstrap.php';

set_exception_handler(static function (Throwable $error): void {
    fwrite(STDERR, (string) $error . PHP_EOL);
    exit(1);
});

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
$assert(count($products) === 19, 'Generic provider must cover exactly the 19 non-pilot registered products.');
$industryRegistry = require ROOT_PATH . '/config/saas/industries.php';
$expectedProducts = [];
foreach ($industryRegistry as $slug => $industry) {
    if (!in_array($slug, ['restaurant', 'salon'], true)) {
        $expectedProducts[] = $industry['product'];
    }
}
sort($products);
sort($expectedProducts);
$assert($products === $expectedProducts, 'Generic provider product map must exactly match the 19 registered non-pilot SaaS products.');
$assert(!$provider->supports('restaurant-management') && !$provider->supports('salon-management'), 'Restaurant and salon must keep their specialized providers.');
$assert($operational->supports('restaurant-management') && $operational->supports('salon-management'), 'Specialized providers must cover the restaurant and salon pilot products.');
$assert(count(array_unique(array_merge($products, ['restaurant-management', 'salon-management']))) === 21, 'Provider contracts must cover all 21 SaaS products.');


$registry = DashboardDataProviderRegistry::withGenericRecordProvider();
$context = new TenantContext(1, 1, 1, 5, 9);
$result = $registry->fetch('unsupported-product', $context, DashboardDataQuery::fromArray([]));
$assert($result->state === 'unavailable', 'Unknown products must fail closed.');

$noBranch = $registry->fetch('education-management', new TenantContext(1, 1, 1, 0, 9), DashboardDataQuery::fromArray([]));
$assert($noBranch->state === 'unavailable', 'A dashboard without an explicitly selected branch must fail closed, never aggregate all branches.');

echo "DashboardDataProviderRegistryTest: OK\n";
