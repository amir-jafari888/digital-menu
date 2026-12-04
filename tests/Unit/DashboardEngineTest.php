<?php
declare(strict_types=1);

require dirname(__DIR__, 2) . '/app/bootstrap.php';

use App\Dashboard\DashboardConfigException;
use App\Dashboard\DashboardConfigLoader;
use App\Dashboard\DashboardTheme;
use App\Dashboard\LayoutEngine;
use App\Dashboard\WidgetEngine;
use App\Core\TenantContext;

$root = ROOT_PATH . '/config/dashboard/products';
$loader = new DashboardConfigLoader($root);
$assert = static function (bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
};

foreach (['restaurant-management', 'salon-management'] as $product) {
    $config = $loader->load($product);
    $assert($config['product'] === $product, 'Product config mismatch: ' . $product);
    $assert(count($config['pages']) > 0, 'Product must expose at least one page.');
    $css = (new DashboardTheme())->cssVariables($config['theme']);
    $assert(str_starts_with($css, ':root{') && str_ends_with($css, '}'), 'Theme CSS wrapper is invalid.');
    $layout = (new LayoutEngine())->resolve($config);
    $assert($layout['direction'] === 'rtl' && $layout['responsive'] === true, 'RTL/responsive defaults must be enabled.');
}

$invalid = $loader->load('restaurant-management');
$invalid['navigation'][0]['route'] = 'javascript:alert(1)';
$thrown = false;
try { $loader->validate($invalid, 'restaurant-management'); }
catch (DashboardConfigException) { $thrown = true; }
$assert($thrown, 'Unsafe routes must be rejected.');

$invalid = $loader->load('restaurant-management');
$invalid['theme']['colors']['primary'] = 'red; background:url(https://example.test)';
$thrown = false;
try { $loader->validate($invalid, 'restaurant-management'); }
catch (DashboardConfigException) { $thrown = true; }
$assert($thrown, 'Unsafe theme values must be rejected.');

$widgetEngine = new WidgetEngine();
$widgetEngine->register('stat', static fn (TenantContext $context, array $widget): array => ['value' => 7]);
$fakeContext = new TenantContext(1, 1, 1);
$resolved = $widgetEngine->resolve(['id' => 'orders-total', 'type' => 'stat', 'title' => 'Orders'], $fakeContext);
$assert($resolved['state'] === 'ready' && $resolved['data']['value'] === 7, 'Registered widget provider should resolve.');
$unavailable = $widgetEngine->resolve(['id' => 'unknown', 'type' => 'chart'], $fakeContext);
$assert($unavailable['state'] === 'unavailable', 'Unregistered providers must fail closed.');


$widgetEngine->register('activity', static fn (TenantContext $context, array $widget): array => [
    '_state' => 'unavailable',
    'message' => 'Provider is not configured.',
]);
$explicitUnavailable = $widgetEngine->resolve(['id' => 'recent-activity', 'type' => 'activity'], $fakeContext);
$assert(
    $explicitUnavailable['state'] === 'unavailable'
        && $explicitUnavailable['message'] === 'Provider is not configured.'
        && $explicitUnavailable['data'] === [],
    'Providers must be able to report explicit unavailable states without exposing raw provider metadata.'
);

$config = $loader->load('restaurant-management');
$page = (new \App\Dashboard\PageEngine())->resolveManifest($config, '/');
$assert($page['state'] === 'ready' && $page['page']['id'] === 'overview', 'PageEngine must resolve a page from an already loaded manifest.');
$missingPage = (new \App\Dashboard\PageEngine())->resolveManifest($config, '/missing');
$assert($missingPage['state'] === 'not_found', 'PageEngine must reject routes absent from the manifest.');


$industryRegistry = require ROOT_PATH . '/config/saas/industries.php';
$expectedRecordProducts = [];
foreach ($industryRegistry as $slug => $industry) {
    if (!in_array($slug, ['restaurant', 'salon'], true)) {
        $expectedRecordProducts[] = $industry['product'];
    }
}
$recordProducts = \App\Dashboard\DashboardWidgetProviderRegistry::supportedRecordProducts();
$assert(
    count($recordProducts) === 19
        && array_diff($expectedRecordProducts, $recordProducts) === []
        && array_diff($recordProducts, $expectedRecordProducts) === [],
    'The generic record provider whitelist must cover exactly the other 19 registered products.'
);

echo "DashboardEngineTest: OK\n";
