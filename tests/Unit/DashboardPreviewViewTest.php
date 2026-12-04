<?php
declare(strict_types=1);

require dirname(__DIR__, 2) . '/app/bootstrap.php';

use App\Core\View;
use App\Dashboard\DashboardConfigLoader;

$loader = new DashboardConfigLoader();
$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

$industries = require ROOT_PATH . '/config/saas/industries.php';
$assert(count($industries) === 21, 'The preview registry must contain all 21 industries.');

foreach ($industries as $slug => $industry) {
    $product = (string) $industry['product'];
    $manifest = $loader->load($product);
    $page = $manifest['pages'][0] ?? [];

    $assert(($manifest['product'] ?? null) === $product, 'Manifest product id must match the central industry registry.');

    $html = View::capture('saas/dashboard-preview', [
        'industry' => $industry,
        'slug' => (string) $slug,
        'manifest' => $manifest,
        'page' => $page,
    ]);

    $assert(str_contains($html, '<html lang="fa" dir="rtl">'), 'Preview must render an RTL Persian document.');
    $assert(str_contains($html, 'فقط داده آزمایشی'), 'Preview must disclose that all data is demo-only.');
    $assert(str_contains($html, (string) $page['title']), 'Preview must render the selected manifest page title.');
    $assert(str_contains($html, 'نمونه'), 'Preview widgets must be visibly marked as samples.');
    $assert(str_contains($html, 'dashboard-preview.css'), 'Preview stylesheet must be loaded.');
    $assert(!str_contains($html, '۲۴٬۸۵۰٬۰۰۰') && !str_contains($html, '۱۸٬۴۲۰٬۰۰۰'), 'Preview must not fabricate financial KPIs.');
    if (in_array($product, ['restaurant-management', 'salon-management'], true)) {
        $assert(str_contains($html, 'شاخص مالی در این پیش‌نمایش فعال نیست'), 'Financial widgets must remain visibly disabled in preview.');
    }
}


$restaurantManifest = $loader->load('restaurant-management');
$dashboardHtml = View::capture('admin/dashboard-engine', [
    'dashboard' => [
        'manifest' => $restaurantManifest,
        'page' => $restaurantManifest['pages'][0],
        'widgets' => [],
        'layout' => $restaurantManifest['layout'],
        'theme' => $restaurantManifest['theme'],
        'branches' => [
            ['id' => 0, 'name' => 'بدون تخصیص به شعبه'],
            ['id' => 7, 'name' => 'شعبه آزمایشی'],
        ],
        'branch_id' => 7,
    ],
]);
$assert(str_contains($dashboardHtml, 'name="branch_id"'), 'Operational dashboard must expose a branch selector when multiple branches are accessible.');
$assert(str_contains($dashboardHtml, 'value="7" selected'), 'Branch selector must retain the current authorized branch.');
echo "DashboardPreviewViewTest: OK\n";
