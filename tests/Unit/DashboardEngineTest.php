<?php
declare(strict_types=1);

require dirname(__DIR__, 2) . '/app/bootstrap.php';

use App\Dashboard\DashboardConfigException;
use App\Dashboard\DashboardConfigLoader;
use App\Dashboard\DashboardTheme;

$root = ROOT_PATH . '/config/dashboard/products';
$loader = new DashboardConfigLoader($root);
$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

foreach (['restaurant', 'salon'] as $product) {
    $config = $loader->load($product);
    $assert($config['product'] === $product, 'Product config mismatch: ' . $product);
    $assert(count($config['pages']) > 0, 'Product must expose at least one page.');
    $css = (new DashboardTheme())->cssVariables($config['theme']);
    $assert(str_starts_with($css, ':root{') && str_ends_with($css, '}'), 'Theme CSS wrapper is invalid.');
}

$invalid = $loader->load('restaurant');
$invalid['navigation'][0]['route'] = 'javascript:alert(1)';
$thrown = false;
try {
    $loader->validate($invalid, 'restaurant');
} catch (DashboardConfigException) {
    $thrown = true;
}
$assert($thrown, 'Unsafe routes must be rejected.');

$invalid = $loader->load('restaurant');
$invalid['theme']['colors']['primary'] = 'red; background:url(https://example.test)';
$thrown = false;
try {
    $loader->validate($invalid, 'restaurant');
} catch (DashboardConfigException) {
    $thrown = true;
}
$assert($thrown, 'Unsafe theme values must be rejected.');

echo "DashboardEngineTest: OK\n";
