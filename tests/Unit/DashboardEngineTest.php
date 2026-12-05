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
foreach ($industryRegistry as $industry) {
    $product = (string) ($industry['product'] ?? '');
    if ($product === '') continue;
    $manifest = $loader->load($product);
    $overview = null;
    foreach ($manifest['pages'] as $candidate) {
        if (($candidate['id'] ?? '') === 'overview') { $overview = $candidate; break; }
    }
    $widgetTypes = array_column($overview['widgets'] ?? [], 'type');
    $widgetIds = array_column($overview['widgets'] ?? [], 'id');
    $assert(in_array('activity', $widgetTypes, true), 'Every industry Overview must register the shared Activity Feed: ' . $product);
    $assert(
        count(array_intersect(['today-records', 'today-orders', 'today-appointments'], $widgetIds)) === 1,
        'Every industry Overview must expose exactly one operational KPI card: ' . $product
    );
}

$recordProducts = \App\Dashboard\DashboardWidgetProviderRegistry::supportedRecordProducts();
$assert(
    count($recordProducts) === 19
        && array_diff($expectedRecordProducts, $recordProducts) === []
        && array_diff($recordProducts, $expectedRecordProducts) === [],
    'The generic record provider whitelist must cover exactly the other 19 registered products.'
);

$kpiEngine = new \App\Dashboard\DashboardKpiEngine();
$countKpi = new \App\Dashboard\DashboardKpiDefinition(
    'today-records', 'رکوردهای امروز', 'رکورد',
    'product_record_provider.whitelisted_table',
    'COUNT(records created in the business-local day)',
    true
);
$countResult = $kpiEngine->present($countKpi, ['value' => 12], ['value' => 10], 'today');
$assert(
    $countResult['value'] === 12
        && $countResult['comparison']['delta'] === 2
        && $countResult['comparison']['direction'] === 'up'
        && $countResult['comparison']['percentage'] === 20.0,
    'Comparable operational KPIs must expose a validated previous-period delta.'
);
$financialKpi = new \App\Dashboard\DashboardKpiDefinition(
    'gross-revenue', 'درآمد ناخالص', 'ریال',
    'finance.ledger', 'SUM(posted revenue)', false, true
);
$financialResult = $kpiEngine->present($financialKpi, ['value' => 900000], null, 'today');
$assert(
    ($financialResult['_state'] ?? '') === 'unavailable',
    'Financial KPI values must remain disabled until the financial contract is approved.'
);

$financialRegistry = new \\App\\Dashboard\\DashboardKpiRegistry([$financialKpi]);
$financialWidgetEngine = new WidgetEngine(kpis: $financialRegistry);
$financialWidgetEngine->register('stat', static fn (TenantContext $context, array $widget): array => [
    'value' => 900000, 'unit' => 'ریال',
]);
$financialWidget = $financialWidgetEngine->resolve(
    ['id' => 'gross-revenue', 'type' => 'stat', 'title' => 'درآمد ناخالص'],
    $fakeContext
);
$assert(
    $financialWidget['state'] === 'unavailable',
    'A registered financial KPI must remain unavailable through the real WidgetEngine until approved.'
);
$nonComparableKpi = new \App\Dashboard\DashboardKpiDefinition(
    'conversion-rate', 'نرخ تبدیل', 'درصد',
    'crm.pipeline', 'converted / eligible', false
);
$nonComparableResult = $kpiEngine->present($nonComparableKpi, ['value' => 25], ['value' => 20], 'month');
$assert(
    !isset($nonComparableResult['comparison']),
    'KPIs without approved comparison semantics must not show a period comparison.'
);

$widgetEngine->register('stat', static fn (TenantContext $context, array $widget): array => [
    'value' => 12, 'unit' => 'رکورد', 'previous_value' => 10,
]);
$kpiWidget = $widgetEngine->resolve(
    ['id' => 'today-records', 'type' => 'stat', 'title' => 'رکوردهای امروز'],
    $fakeContext
);
$assert(
    $kpiWidget['state'] === 'ready'
        && $kpiWidget['data']['definition']['id'] === 'today-records'
        && $kpiWidget['data']['comparison']['delta'] === 2,
    'WidgetEngine must apply the stable KPI contract and its supported comparison.'
);

echo "DashboardEngineTest: OK\n";
