<?php
declare(strict_types=1);

require dirname(__DIR__, 2) . '/app/bootstrap.php';

use App\Dashboard\DashboardConfigLoader;

$assert = static function (bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
};

$loader = new DashboardConfigLoader(ROOT_PATH . '/config/dashboard/products');
$manifest = $loader->load('salon-management');
$page = $manifest['pages'][0];
$dashboardProductId = 42;
$dashboard = [
    'manifest' => $manifest,
    'page' => ['id' => 'overview', 'title' => 'نمای کلی'],
    'layout' => ['sidebar' => 'right', 'content_width' => 'wide'],
    'theme' => $manifest['theme'],
    'branch_id' => 7,
    'branches' => [],
    'widgets' => [[
        'id' => 'recent-activity',
        'type' => 'activity',
        'title' => 'فعالیت‌های اخیر',
        'state' => 'ready',
        'data' => [
            'items' => [[
                'event_id' => 'audit:1',
                'title' => 'تغییر وضعیت نوبت',
                'subject_label' => 'نوبت',
                'subject_type' => 'salon_appointment',
                'subject_id' => 12,
                'actor_name' => 'کاربر آزمایشی',
                'created_at' => '2026-12-05 10:00:00',
                'created_at_label' => '۱۴۰۵/۰۹/۱۴ ۱۰:۰۰',
            ]],
            'pagination' => ['page' => 1, 'total_pages' => 2, 'total' => 11],
            'message' => null,
        ],
    ]],
];

$previousGet = $_GET;
$_GET['dashboard_from'] = '2026-12-01';
$_GET['dashboard_to'] = '2026-12-05';
ob_start();
require ROOT_PATH . '/app/Views/admin/dashboard-engine.php';
$html = (string) ob_get_clean();
$_GET = $previousGet;

$assert(str_contains($html, 'dashboard-engine__date-filter'), 'Dashboard must render the shared reporting period filter.');
$assert(str_contains($html, 'name="dashboard_from"') && str_contains($html, 'name="dashboard_to"'), 'Both reporting period bounds must be available in the UI.');
$assert(str_contains($html, 'dashboard-engine__activity-list'), 'Activity widget must render a timeline instead of a placeholder.');
$assert(str_contains($html, 'کاربر آزمایشی') && str_contains($html, 'تغییر وضعیت نوبت'), 'Activity timeline must show actor and event title.');
$assert(str_contains($html, 'data-workflow-detail="12"'), 'Supported activity entities must link to their workflow detail handler.');
$assert(str_contains($html, 'dashboard_from=2026%2D12%2D01') || str_contains($html, 'dashboard_from=2026-12-01'), 'Activity pagination must preserve the reporting date filter.');

$dashboard['widgets'][0]['data']['items'] = [];
$dashboard['widgets'][0]['data']['message'] = 'فعالیتی ثبت نشده است.';
ob_start();
require ROOT_PATH . '/app/Views/admin/dashboard-engine.php';
$emptyHtml = (string) ob_get_clean();
$assert(str_contains($emptyHtml, 'فعالیتی برای نمایش وجود ندارد'), 'Activity widget must render a clear empty state.');

echo "DashboardActivityViewTest: OK\n";
