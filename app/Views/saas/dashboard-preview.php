<?php
declare(strict_types=1);

/** @var array{label:string,product:string} $industry */
/** @var string $slug */
/** @var array<string,mixed> $manifest */
/** @var array<string,mixed> $page */
$colors = $manifest['theme']['colors'] ?? [];
$pages = $manifest['pages'] ?? [];
$navigation = $manifest['navigation'] ?? [];
$activePageId = (string) ($page['id'] ?? '');
$stats = [
    'today-orders' => ['value' => '۱۲۸', 'delta' => '۱۲٪ بیشتر از دیروز', 'tone' => 'positive'],
    'today-appointments' => ['value' => '۲۶', 'delta' => '۴ نوبت در انتظار تأیید', 'tone' => 'neutral'],
];
$chartBars = [38, 54, 47, 72, 61, 84, 68];
$activities = [
    ['title' => 'ثبت مورد جدید', 'detail' => 'یک رکورد آزمایشی ایجاد شد', 'time' => '۱۰ دقیقه پیش'],
    ['title' => 'به‌روزرسانی وضعیت', 'detail' => 'یک مورد نمونه به مرحله بعد منتقل شد', 'time' => '۳۵ دقیقه پیش'],
    ['title' => 'ثبت فعالیت جدید', 'detail' => 'یک رویداد نمایشی ثبت شد', 'time' => '۱ ساعت پیش'],
];
$tableRows = [
    ['1048', 'مورد نمونه اول', 'در حال بررسی', 'امروز، ۱۰:۳۰'],
    ['1047', 'مورد نمونه دوم', 'تکمیل‌شده', 'امروز، ۰۹:۱۵'],
    ['1046', 'مورد نمونه سوم', 'در انتظار', 'دیروز، ۱۶:۴۰'],
];
$basePath = 'saas/' . $slug;
?>
<!doctype html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <meta name="theme-color" content="<?= e((string) ($colors['primary'] ?? '#245B45')) ?>">
    <title><?= e((string) ($manifest['name'] ?? $industry['label'])) ?> | پیش‌نمایش منوچی</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Vazirmatn:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= e(asset('css/dashboard-preview.css')) ?>">
    <style>
        .dashboard-preview{--preview-primary:<?= e((string)($colors['primary']??'#245B45')) ?>;--preview-on-primary:<?= e((string)($colors['on_primary']??'#fff')) ?>;--preview-surface:<?= e((string)($colors['surface']??'#f7f8f4')) ?>;--preview-on-surface:<?= e((string)($colors['on_surface']??'#202520')) ?>;--preview-variant:<?= e((string)($colors['surface_variant']??'#e8eee7')) ?>;--preview-outline:<?= e((string)($colors['outline']??'#7a857b')) ?>}
    </style>
</head>
<body class="dashboard-preview">
<div class="preview-frame">
    <aside class="preview-sidebar">
        <a class="preview-brand" href="<?= e(url('saas/')) ?>">
            <span class="preview-brand__mark">م</span>
            <span><strong>منوچی</strong><small>محیط آزمایشی محصول</small></span>
        </a>
        <div class="preview-business">
            <span>محصول انتخاب‌شده</span>
            <strong><?= e($industry['label']) ?></strong>
            <small><?= e($manifest['product']) ?></small>
        </div>
        <nav class="preview-nav" aria-label="منوی پیش‌نمایش">
            <p>صفحات داشبورد</p>
            <?php foreach ($navigation as $item): ?>
                <?php
                $targetPage = null;
                foreach ($pages as $candidate) {
                    if (($candidate['route'] ?? null) === ($item['route'] ?? null)) {
                        $targetPage = $candidate;
                        break;
                    }
                }
                if ($targetPage === null) continue;
                $targetId = (string) $targetPage['id'];
                ?>
                <a class="preview-nav__link<?= $targetId === $activePageId ? ' is-active' : '' ?>"
                   href="<?= e(url($basePath . '?page=' . rawurlencode($targetId))) ?>"
                   <?= $targetId === $activePageId ? 'aria-current="page"' : '' ?>>
                    <span class="preview-nav__dot" aria-hidden="true"></span>
                    <?= e((string) $item['label']) ?>
                </a>
            <?php endforeach; ?>
        </nav>
        <div class="preview-sidebar__foot">
            <span class="preview-demo-dot"></span>
            فقط داده آزمایشی
        </div>
    </aside>

    <main class="preview-main">
        <header class="preview-topbar">
            <div>
                <span class="preview-eyebrow">پیش‌نمایش رابط کاربری</span>
                <h1><?= e((string) ($page['title'] ?? $manifest['name'])) ?></h1>
            </div>
            <a class="preview-back" href="<?= e(url('saas/')) ?>">فهرست محصولات</a>
        </header>

        <section class="preview-notice" role="note">
            <strong>محیط تست مستقل</strong>
            <span>تمام اعداد، سفارش‌ها و فعالیت‌های این صفحه ساختگی هستند؛ هیچ داده‌ای از کسب‌وکارها یا محیط عملیاتی خوانده نمی‌شود.</span>
        </section>

        <?php if (($page['widgets'] ?? []) === []): ?>
            <section class="preview-empty">
                <span aria-hidden="true">◫</span>
                <h2>این صفحه هنوز Widget ندارد</h2>
                <p>ساختار صفحه از Manifest خوانده شده، اما برای نمایش محتوای آن باید Widget تعریف شود.</p>
            </section>
        <?php else: ?>
            <div class="preview-widget-grid">
                <?php foreach ($page['widgets'] as $widget): ?>
                    <article class="preview-widget preview-widget--<?= e((string) $widget['type']) ?>">
                        <div class="preview-widget__head">
                            <h2><?= e((string) ($widget['title'] ?? '')) ?></h2>
                            <span class="preview-widget__demo">نمونه</span>
                        </div>

                        <?php if (in_array($widget['id'], ['today-sales', 'today-revenue', 'sales-trend'], true)): ?>
                            <div class="preview-empty">
                                <span aria-hidden="true">◷</span>
                                <strong>شاخص مالی در این پیش‌نمایش فعال نیست</strong>
                                <p>نمایش این شاخص به قرارداد مالی و تعریف KPI معتبر وابسته است.</p>
                            </div>
                        <?php elseif ($widget['type'] === 'stat'): ?>
                            <?php $stat = $stats[(string) $widget['id']] ?? ['value' => '۱٬۲۴۰', 'delta' => 'مقدار نمایشی', 'tone' => 'neutral']; ?>
                            <strong class="preview-stat__value"><?= e($stat['value']) ?></strong>
                            <span class="preview-stat__delta preview-stat__delta--<?= e($stat['tone']) ?>"><?= e($stat['delta']) ?></span>
                        <?php elseif ($widget['type'] === 'chart'): ?>
                            <div class="preview-chart" role="img" aria-label="نمودار نمونه هفت روز گذشته">
                                <?php foreach ($chartBars as $index => $height): ?>
                                    <div class="preview-chart__column">
                                        <span style="height:<?= (int) $height ?>%"></span>
                                        <small><?= e(['ش','ی','د','س','چ','پ','ج'][$index]) ?></small>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php elseif ($widget['type'] === 'activity'): ?>
                            <ul class="preview-activity">
                                <?php foreach ($activities as $activity): ?>
                                    <li><span class="preview-activity__marker"></span><div><strong><?= e($activity['title']) ?></strong><small><?= e($activity['detail']) ?></small></div><time><?= e($activity['time']) ?></time></li>
                                <?php endforeach; ?>
                            </ul>
                        <?php elseif ($widget['type'] === 'table'): ?>
                            <div class="preview-table-wrap">
                                <table class="preview-table">
                                    <thead><tr><th>شناسه</th><th>عنوان نمونه</th><th>وضعیت</th><th>زمان ثبت</th></tr></thead>
                                    <tbody>
                                    <?php foreach ($tableRows as $row): ?>
                                        <tr><?php foreach ($row as $cell): ?><td><?= e($cell) ?></td><?php endforeach; ?></tr>
                                    <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        <footer class="preview-footer">منوچی · Dashboard Engine · نسخه آزمایشی</footer>
    </main>
</div>
</body>
</html>
