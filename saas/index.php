<?php
declare(strict_types=1);

/**
 * Shared entry point for the 21 industry preview routes.
 *
 * This is a routing/preview shell only. Operational APIs remain protected by
 * their existing authentication, tenant, branch, product and subscription
 * checks. Do not use this page to bypass those checks.
 */

require dirname(__DIR__) . '/app/bootstrap.php';

/** @var array<string, array{label:string, product:string}> $industries */
$industries = require dirname(__DIR__) . '/config/saas/industries.php';

$slug = trim((string) ($_GET['industry'] ?? ''));
$selected = $slug !== '' ? ($industries[$slug] ?? null) : null;

if ($slug !== '' && $selected === null) {
    http_response_code(404);
}

$projectRoot = dirname(__DIR__);
$manifestExists = $selected !== null
    && is_file($projectRoot . '/config/dashboard/products/' . $selected['product'] . '.json');

if ($selected !== null && $manifestExists) {
    try {
        $manifest = (new \\App\\Dashboard\\DashboardConfigLoader())->load($selected['product']);
        $pages = $manifest['pages'] ?? [];
        $requestedPage = trim((string) ($_GET['page'] ?? ''));
        $selectedPage = null;

        foreach ($pages as $page) {
            if (($page['id'] ?? null) === $requestedPage) {
                $selectedPage = $page;
                break;
            }
        }

        if ($selectedPage === null && $pages !== []) {
            $selectedPage = $pages[0];
        }

        \\App\\Core\\View::render('saas/dashboard-preview', [
            'industry' => $selected,
            'slug' => $slug,
            'manifest' => $manifest,
            'page' => $selectedPage ?? [],
        ]);
        exit;
    } catch (\\App\\Dashboard\\DashboardConfigException $exception) {
        \\App\\Core\\Logger::warning('SaaS preview manifest rejected', [
            'industry' => $slug,
            'product' => $selected['product'],
            'reason' => $exception->getMessage(),
        ]);
        $manifestExists = false;
    }
}

$pageTitle = $selected !== null
    ? $selected['label'] . ' | محیط تست منوچی'
    : 'محیط تست محصولات منوچی';

$baseUrl = static fn (string $path = ''): string => url($path);
?>
<!doctype html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title><?= e($pageTitle) ?></title>
    <style>
        :root{color-scheme:light;--ink:#18221d;--muted:#64736a;--line:#dce5de;--surface:#fff;--canvas:#f4f7f4;--brand:#245b45;--soft:#e8f0ea}
        *{box-sizing:border-box}body{margin:0;background:var(--canvas);color:var(--ink);font-family:Tahoma,Arial,sans-serif;line-height:1.8}
        a{color:inherit}.wrap{width:min(1080px,calc(100% - 32px));margin:auto}
        header{padding:22px 0;border-bottom:1px solid var(--line);background:var(--surface)}
        .top{display:flex;align-items:center;justify-content:space-between;gap:16px}.brand{font-weight:800;color:var(--brand);text-decoration:none;font-size:20px}
        .back{color:var(--muted);font-size:13px;text-decoration:none}
        main{padding:48px 0 72px}.eyebrow{color:var(--brand);font-size:12px;font-weight:700}
        h1{font-size:clamp(25px,4vw,38px);line-height:1.5;margin:8px 0 12px}
        .lead{color:var(--muted);max-width:720px;margin:0 0 28px}
        .panel{background:var(--surface);border:1px solid var(--line);border-radius:18px;padding:24px}
        .status{display:inline-flex;align-items:center;gap:8px;background:var(--soft);color:var(--brand);border-radius:999px;padding:5px 12px;font-size:12px;font-weight:700}
        .status.pending{background:#fff4df;color:#805b16}.meta{display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:12px;margin-top:22px}
        .meta div{background:var(--canvas);border-radius:12px;padding:12px 14px}.meta small{display:block;color:var(--muted);font-size:11px}.meta strong{font-size:13px;overflow-wrap:anywhere}
        .grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:14px;margin-top:26px}
        .industry{display:block;background:var(--surface);border:1px solid var(--line);border-radius:14px;padding:16px;text-decoration:none;transition:border-color .15s,transform .15s}
        .industry:hover{border-color:var(--brand);transform:translateY(-2px)}.industry strong{display:block}.industry small{color:var(--muted)}
        .note{margin-top:20px;padding:14px 16px;border-right:3px solid var(--brand);background:var(--soft);border-radius:8px;color:#344b3d;font-size:13px}
        footer{padding:20px 0;border-top:1px solid var(--line);color:var(--muted);font-size:12px}
        @media(max-width:560px){main{padding-top:30px}.panel{padding:18px}.top{align-items:flex-start}}
    </style>
</head>
<body>
<header>
    <div class="wrap top">
        <a class="brand" href="<?= e($baseUrl('saas/')) ?>">منوچی · محیط تست SaaS</a>
        <a class="back" href="<?= e($baseUrl('')) ?>">بازگشت به سایت اصلی</a>
    </div>
</header>
<main class="wrap">
<?php if ($selected !== null): ?>
    <span class="eyebrow">محیط مستقل محصول صنفی</span>
    <h1><?= e($selected['label']) ?></h1>
    <p class="lead">این آدرس ورودی اختصاصی محصول است. رابط عملیاتی این محصول در مرحله اتصال به Dashboard Engine تکمیل خواهد شد.</p>
    <section class="panel" aria-labelledby="status-title">
        <span class="status<?= $manifestExists ? '' : ' pending' ?>">
            <?= $manifestExists ? 'Manifest نمونه موجود است' : 'Manifest داشبورد هنوز ایجاد نشده است' ?>
        </span>
        <div class="meta">
            <div><small>شناسه مسیر صنف</small><strong><?= e($slug) ?></strong></div>
            <div><small>شناسه محصول</small><strong><?= e($selected['product']) ?></strong></div>
            <div><small>وضعیت رابط عملیاتی</small><strong>در انتظار اتصال به Dashboard Engine</strong></div>
        </div>
        <p class="note">این صفحه صرفاً ورودی محیط تست است و به معنی آماده بودن قابلیت‌های محصول نیست. APIهای عملیاتی همچنان احراز هویت، Tenant، Branch، مجوز و اشتراک معتبر را بررسی می‌کنند.</p>
    </section>
<?php elseif ($slug !== ''): ?>
    <span class="eyebrow">خطای مسیر</span>
    <h1>محصول موردنظر پیدا نشد</h1>
    <p class="lead">شناسه صنفی واردشده در فهرست ۲۱ محصول منوچی ثبت نشده است.</p>
    <a href="<?= e($baseUrl('saas/')) ?>">مشاهده همه محصولات</a>
<?php else: ?>
    <span class="eyebrow">۲۱ محصول · یک هسته مشترک</span>
    <h1>محیط تست محصولات منوچی</h1>
    <p class="lead">هر محصول مسیر مستقل خودش را دارد و از Front Controller مشترک استفاده می‌کند. برای ورود به محیط هر محصول، آن را انتخاب کن.</p>
    <div class="grid">
        <?php foreach ($industries as $industrySlug => $industry): ?>
            <a class="industry" href="<?= e($baseUrl('saas/' . $industrySlug)) ?>">
                <strong><?= e($industry['label']) ?></strong>
                <small><?= e($industrySlug) ?></small>
            </a>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
</main>
<footer><div class="wrap">منوچی · زیرساخت مسیرهای تست محصولات صنفی</div></footer>
</body>
</html>
