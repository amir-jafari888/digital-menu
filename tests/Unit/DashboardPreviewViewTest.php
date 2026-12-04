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

foreach (['restaurant-management', 'salon-management'] as $product) {
    $manifest = $loader->load($product);
    $page = $manifest['pages'][0] ?? [];
    $industry = [
        'label' => $manifest['name'],
        'product' => $product,
    ];

    $html = View::capture('saas/dashboard-preview', [
        'industry' => $industry,
        'slug' => $product === 'restaurant-management' ? 'restaurant' : 'salon',
        'manifest' => $manifest,
        'page' => $page,
    ]);

    $assert(str_contains($html, '<html lang="fa" dir="rtl">'), 'Preview must render an RTL Persian document.');
    $assert(str_contains($html, 'فقط داده آزمایشی'), 'Preview must disclose that all data is demo-only.');
    $assert(str_contains($html, (string) $page['title']), 'Preview must render the selected manifest page title.');
    $assert(str_contains($html, 'نمونه'), 'Preview widgets must be visibly marked as samples.');
    $assert(str_contains($html, 'dashboard-preview.css'), 'Preview stylesheet must be loaded.');
}

echo "DashboardPreviewViewTest: OK\n";
