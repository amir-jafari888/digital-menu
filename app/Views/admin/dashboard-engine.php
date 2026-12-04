<?php
declare(strict_types=1);

/** @var array<string,mixed> $dashboard */
$manifest = $dashboard['manifest'];
$page = $dashboard['page'];
$widgets = $dashboard['widgets'];
$themeCss = (new \App\Dashboard\DashboardTheme())->cssVariables($dashboard['theme']);
$layout = $dashboard['layout'];
?>
<style><?= $themeCss ?></style>
<section class="dashboard-engine"
         data-sidebar="<?= e((string) $layout['sidebar']) ?>"
         data-content-width="<?= e((string) $layout['content_width']) ?>"
         dir="rtl">
    <div class="dashboard-engine__content">
    <header class="dashboard-engine__heading">
        <div>
            <p class="dashboard-engine__eyebrow">داشبورد محصول</p>
            <h2><?= e((string) $page['title']) ?></h2>
            <p class="dashboard-engine__description"><?= e((string) $manifest['name']) ?></p>
        </div>
        <span class="dashboard-engine__scope">داده‌های همین محصول و شعبه</span>
        <?php $branches = $dashboard['branches'] ?? []; ?>
        <?php $selectedBranchId = (int) ($dashboard['branch_id'] ?? 0); ?>
        <?php if (count($branches) > 1): ?>
            <form class="dashboard-engine__branch-switcher" method="get"
                  action="<?= e(admin_url('dashboard/' . rawurlencode((string) $page['id']))) ?>">
                <label for="dashboard-branch">شعبه</label>
                <select id="dashboard-branch" name="branch_id">
                    <?php foreach ($branches as $branch): ?>
                        <option value="<?= (int) $branch['id'] ?>" <?= (int) $branch['id'] === $selectedBranchId ? 'selected' : '' ?>>
                            <?= e((string) $branch['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <button type="submit">اعمال</button>
            </form>
        <?php endif; ?>
    </header>

    <?php if ($widgets === []): ?>
        <section class="dashboard-engine__state">
            <strong>ویجت قابل نمایشی برای این صفحه وجود ندارد.</strong>
            <span>دسترسی صفحه بررسی شده، اما هنوز Widget مجاز و فعالی در Manifest ثبت نشده است.</span>
        </section>
    <?php else: ?>
        <div class="dashboard-engine__grid">
            <?php foreach ($widgets as $widget): ?>
                <article class="dashboard-engine__widget dashboard-engine__widget--<?= e((string) $widget['type']) ?>">
                    <div class="dashboard-engine__widget-head">
                        <h3><?= e((string) $widget['title']) ?></h3>
                        <?php if ($widget['state'] === 'ready'): ?>
                            <span class="dashboard-engine__live">داده عملیاتی</span>
                        <?php endif; ?>
                    </div>

                    <?php if ($widget['state'] !== 'ready'): ?>
                        <div class="dashboard-engine__state dashboard-engine__state--<?= e((string) $widget['state']) ?>">
                            <strong>
                                <?= $widget['state'] === 'empty' ? 'داده‌ای برای نمایش وجود ندارد' : ($widget['state'] === 'unavailable' ? 'این ویجت هنوز فعال نیست' : 'بارگذاری ویجت ناموفق بود') ?>
                            </strong>
                            <span><?= e((string) ($widget['message'] ?? 'در حال حاضر داده‌ای برای این بخش در دسترس نیست.')) ?></span>
                        </div>
                    <?php elseif ($widget['type'] === 'stat'): ?>
                        <div class="dashboard-engine__stat">
                            <strong><?= e(fa_digits((string) ($widget['data']['value'] ?? 0))) ?></strong>
                            <span><?= e((string) ($widget['data']['unit'] ?? '')) ?></span>
                        </div>
                    <?php elseif ($widget['type'] === 'chart'): ?>
                        <?php
                        $points = $widget['data']['points'] ?? [];
                        $maxValue = max(1, ...array_map(static fn (array $point): int => (int) ($point['value'] ?? 0), $points));
                        ?>
                        <div class="dashboard-engine__chart" role="img" aria-label="<?= e((string) $widget['title']) ?>">
                            <?php foreach ($points as $point): ?>
                                <?php $height = max(4, (int) round(((int) $point['value'] / $maxValue) * 100)); ?>
                                <div class="dashboard-engine__chart-column">
                                    <span style="height:<?= $height ?>%"></span>
                                    <small><?= e((string) $point['label']) ?></small>
                                    <b><?= e(fa_digits((string) $point['value'])) ?></b>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php elseif ($widget['type'] === 'table'): ?>
                        <?php $columns = $widget['data']['columns'] ?? []; ?>
                        <?php $rows = $widget['data']['rows'] ?? []; ?>
                        <div class="dashboard-engine__table-wrap">
                            <table class="dashboard-engine__table">
                                <thead><tr><?php foreach ($columns as $label): ?><th><?= e((string) $label) ?></th><?php endforeach; ?></tr></thead>
                                <tbody>
                                <?php foreach ($rows as $row): ?>
                                    <tr>
                                        <?php foreach (array_keys($columns) as $key): ?>
                                            <td><?= e((string) ($row[$key] ?? '')) ?></td>
                                        <?php endforeach; ?>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php elseif ($widget['type'] === 'activity'): ?>
                        <div class="dashboard-engine__state">فعالیت‌های اخیر</div>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
    </div>
</section>
