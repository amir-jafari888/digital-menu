<?php
declare(strict_types=1);

/** @var array<string,mixed> $dashboard */
$manifest = $dashboard['manifest'];
$page = $dashboard['page'];
$widgets = $dashboard['widgets'];
$themeCss = (new \App\Dashboard\DashboardTheme())->cssVariables($dashboard['theme']);
$layout = $dashboard['layout'];
$workflowResource = match ((string) ($manifest['product'] ?? '')) {
    'restaurant-management', 'cafe-management' => 'orders',
    'salon-management' => 'salon/appointments',
    'travel-agency-management' => 'travel/departures',
    default => 'industry-workflow',
};
?>
<style><?= $themeCss ?></style>
<section class="dashboard-engine"
         data-sidebar="<?= e((string) $layout['sidebar']) ?>"
         data-content-width="<?= e((string) $layout['content_width']) ?>"
         data-dashboard-page="<?= e((string) ($page['id'] ?? 'overview')) ?>"
         <?php if (!empty($dashboardProductId)): ?>
         data-workflow-api="<?= e(url('api/index.php/tenant/products/' . (int) $dashboardProductId . '/' . $workflowResource)) ?>"
         data-workflow-branch="<?= (int) ($dashboard['branch_id'] ?? 0) ?>"
         <?php if (in_array((string) ($manifest['product'] ?? ''), ['restaurant-management', 'cafe-management'], true)): ?>
         data-kitchen-api="<?= e(url('api/index.php/tenant/products/' . (int) $dashboardProductId . '/kitchen')) ?>"
         <?php endif; ?>
         <?php endif; ?>
         <?php if (($manifest['product'] ?? '') === 'travel-agency-management' && !empty($dashboardProductId)): ?>
         data-travel-api="<?= e(url('api/index.php/tenant/products/' . (int) $dashboardProductId . '/travel')) ?>"
         <?php endif; ?>
         <?php if (!empty($dashboardProductId)): ?>
         data-dashboard-actions-api="<?= e(url('api/index.php/tenant/products/' . (int) $dashboardProductId . '/actions')) ?>"
         data-dashboard-forms-api="<?= e(url('api/index.php/tenant/products/' . (int) $dashboardProductId . '/forms')) ?>"
         data-shared-workflow-forms-api="<?= e(url('api/index.php/tenant/products/' . (int) $dashboardProductId . '/forms')) ?>"
         data-shared-workflow-actions-api="<?= e(url('api/index.php/tenant/products/' . (int) $dashboardProductId . '/actions')) ?>"
         <?php if (!in_array((string) ($manifest['product'] ?? ''), ['restaurant-management', 'cafe-management', 'salon-management', 'travel-agency-management', 'education-management'], true)): ?>
         data-shared-workflow-action-engine="1"
         <?php endif; ?>
         <?php endif; ?>
         <?php if (($manifest['product'] ?? '') === 'education-management' && !empty($dashboardProductId)): ?>
         data-education-actions-api="<?= e(url('api/index.php/tenant/products/' . (int) $dashboardProductId . '/actions')) ?>"
         data-education-forms-api="<?= e(url('api/index.php/tenant/products/' . (int) $dashboardProductId . '/forms')) ?>"
         <?php endif; ?>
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
                <input type="hidden" name="dashboard_from" value="<?= e(is_scalar($_GET['dashboard_from'] ?? null) ? (string) $_GET['dashboard_from'] : '') ?>">
                <input type="hidden" name="dashboard_to" value="<?= e(is_scalar($_GET['dashboard_to'] ?? null) ? (string) $_GET['dashboard_to'] : '') ?>">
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
        <?php
        $dashboardFrom = is_scalar($_GET['dashboard_from'] ?? null) ? (string) $_GET['dashboard_from'] : '';
        $dashboardTo = is_scalar($_GET['dashboard_to'] ?? null) ? (string) $_GET['dashboard_to'] : '';
        ?>
        <form class="dashboard-engine__date-filter" method="get" action="<?= e(admin_url('dashboard/' . rawurlencode((string) $page['id']))) ?>">
            <input type="hidden" name="branch_id" value="<?= $selectedBranchId ?>">
            <label>از تاریخ<input type="date" name="dashboard_from" value="<?= e($dashboardFrom) ?>" required></label>
            <label>تا تاریخ<input type="date" name="dashboard_to" value="<?= e($dashboardTo) ?>" required></label>
            <button type="submit">اعمال بازه</button>
            <?php if ($dashboardFrom !== '' || $dashboardTo !== ''): ?>
                <a href="<?= e(admin_url('dashboard/' . rawurlencode((string) $page['id'])) . '?branch_id=' . $selectedBranchId) ?>">حذف فیلتر</a>
            <?php endif; ?>
        </form>
    </header>
    <div class="dashboard-engine__education-forms" data-dashboard-forms></div>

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
                        <h3><?= e(($widget['type'] === 'stat' && ($widget['data']['period'] ?? 'today') === 'selected_range') ? str_replace('امروز', 'در بازه انتخابی', (string) $widget['title']) : (string) $widget['title']) ?></h3>
                        <?php if ($widget['state'] === 'ready'): ?>
                            <span class="dashboard-engine__live">داده عملیاتی</span>
                        <?php endif; ?>
                    </div>
                    <?php $workflow = $widget['workflow'] ?? null; ?>
                    <?php if ($widget['type'] === 'table' && is_array($workflow) && ($workflow['industry'] ?? '') === 'salon' && !empty($workflow['create_allowed']) && is_array($workflow['fields'] ?? null)): ?>
                        <details class="dashboard-engine__workflow-create">
                            <summary>ثبت رکورد جدید</summary>
                            <form data-workflow-create-form data-workflow-direct-endpoint="1" data-workflow-form-id="<?= e((string) ($workflow['create_form_id'] ?? 'industry-record-create')) ?>">
                                <?php if (!empty($workflow['requires_code'])): ?>
                                    <label>کد یکتا
                                        <input type="text" name="code" minlength="2" maxlength="60" pattern="[A-Za-z0-9][A-Za-z0-9._-]{1,59}" required>
                                    </label>
                                <?php endif; ?>
                                <div class="dashboard-engine__workflow-form-grid">
                                    <?php foreach ($workflow['fields'] as $fieldName => $field): ?>
                                        <?php
                                        $fieldInputType = match ($field['type'] ?? 'string') {
                                            'int', 'decimal' => 'number',
                                            'date' => 'date',
                                            'datetime' => 'datetime-local',
                                            'select' => 'select',
                                            default => 'text',
                                        };
                                        ?>
                                        <label><?= e((string) ($field['label'] ?? $fieldName)) ?>
                                            <?php if (($field['type'] ?? '') === 'select'): ?>
                                                <select
                                                    name="<?= e((string) $fieldName) ?>"
                                                    data-workflow-field-type="select"
                                                    data-workflow-options-path="<?= e(url('api/index.php/tenant/products/' . (int) $dashboardProductId . '/' . (string) $field['options_resource'])) ?>"
                                                    data-workflow-options-key="<?= e((string) $field['options_key']) ?>"
                                                    data-workflow-option-label="<?= e((string) $field['option_label']) ?>"
                                                    <?= !empty($field['required']) ? 'required' : '' ?>
                                                >
                                                    <option value="">در حال دریافت فهرست…</option>
                                                </select>
                                            <?php else: ?>
                                                <input
                                                    type="<?= e($fieldInputType) ?>"
                                                    name="<?= e((string) $fieldName) ?>"
                                                    data-workflow-field-type="<?= e((string) ($field['type'] ?? 'string')) ?>"
                                                    <?= !empty($field['required']) ? 'required' : '' ?>
                                                    <?= ($field['type'] ?? '') === 'int' ? 'step="1"' : '' ?>
                                                    <?= ($field['type'] ?? '') === 'decimal' ? 'step="0.001"' : '' ?>
                                                    <?= ($field['type'] ?? '') === 'string' ? 'maxlength="500"' : '' ?>
                                                >
                                            <?php endif; ?>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                                <p class="dashboard-engine__workflow-form-error" data-workflow-create-error role="alert"></p>
                                <button type="submit">ثبت رکورد</button>
                            </form>
                        </details>
                    <?php endif; ?>

                    <?php if (($manifest['product'] ?? '') === 'travel-agency-management' && is_array($workflow) && !empty($workflow['can_manage'])): ?>
                        <details class="dashboard-engine__workflow-create">
                            <summary>تعریف سفر جدید</summary>
                            <form data-travel-trip-form>
                                <label>کد سفر<input name="code" type="text" minlength="2" maxlength="60" required></label>
                                <label>عنوان سفر<input name="title" type="text" maxlength="160" required></label>
                                <label>توضیحات<textarea name="description" rows="2"></textarea></label>
                                <p class="dashboard-engine__workflow-form-error" data-travel-form-error role="alert"></p>
                                <button type="submit">ثبت سفر</button>
                            </form>
                        </details>
                        <details class="dashboard-engine__workflow-create">
                            <summary>تعریف حرکت جدید</summary>
                            <form data-travel-departure-form>
                                <label>سفر
                                    <select name="trip_id" data-travel-trips required><option value="">در حال دریافت سفرها…</option></select>
                                </label>
                                <label>منبع ظرفیت
                                    <select name="resource_id" data-travel-resources required><option value="">در حال دریافت منابع…</option></select>
                                </label>
                                <label>کد حرکت<input name="code" type="text" minlength="2" maxlength="60" required></label>
                                <label>زمان حرکت<input name="departure_at" type="datetime-local" required></label>
                                <label>زمان رسیدن<input name="arrival_at" type="datetime-local" required></label>
                                <label>ظرفیت<input name="capacity" type="number" min="1" step="1" data-travel-capacity readonly required></label>
                                <p class="dashboard-engine__workflow-form-error" data-travel-form-error role="alert"></p>
                                <button type="submit">ثبت حرکت</button>
                            </form>
                        </details>
                    <?php endif; ?>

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
                        <?php if (is_array($widget['data']['definition'] ?? null)): ?>
                            <p class="dashboard-engine__kpi-formula" title="<?= e('منبع داده: ' . (string) ($widget['data']['definition']['source'] ?? '')) ?>">
                                مبنای محاسبه: <?= e((string) ($widget['data']['definition']['formula'] ?? '')) ?>
                            </p>
                        <?php endif; ?>
                        <?php if (is_array($widget['data']['comparison'] ?? null)): ?>
                            <?php $comparison = $widget['data']['comparison']; ?>
                            <p class="dashboard-engine__kpi-comparison">
                                تغییر نسبت به <?= ($widget['data']['period'] ?? 'today') === 'today' ? 'روز قبل' : 'بازه قبلی' ?>:
                                <strong><?= $comparison['direction'] === 'up' ? 'افزایش' : ($comparison['direction'] === 'down' ? 'کاهش' : 'بدون تغییر') ?></strong>
                                <?= e(fa_digits((string) abs((int) $comparison['delta']))) ?> <?= e((string) ($widget['data']['unit'] ?? '')) ?>
                                <?php if ($comparison['percentage'] !== null): ?>
                                    (<?= $comparison['percentage'] > 0 ? '+' : '' ?><?= e(fa_digits((string) $comparison['percentage'])) ?>٪)
                                <?php endif; ?>
                                <span>مقدار روز قبل: <?= e(fa_digits((string) $comparison['previous_value'])) ?></span>
                            </p>
                        <?php endif; ?>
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
                                <thead><tr><?php foreach ($columns as $label): ?><th><?= e((string) $label) ?></th><?php endforeach; ?><?php if (is_array($workflow) || !empty($widget['education_actions'])): ?><th>عملیات</th><?php endif; ?></tr></thead>
                                <tbody>
                                <?php foreach ($rows as $row): ?>
                                    <tr>
                                        <?php foreach (array_keys($columns) as $key): ?>
                                            <td><?= e((string) ($row[$key] ?? '')) ?></td>
                                        <?php endforeach; ?>
                                        <?php if (is_array($workflow) || !empty($widget['education_actions'])): ?>
                                            <td class="dashboard-engine__workflow-actions">
                                                <?php if (is_array($workflow)): ?>
                                                    <?php
                                                    $recordStatus = (string) ($row['status'] ?? '');
                                                    $availableTransitions = !empty($row['has_kitchen_ticket']) ? [] : ($workflow['transitions'][$recordStatus] ?? []);
                                                    $statusLabels = $workflow['status_labels'] ?? [];
                                                    $kitchen = $workflow['kitchen'] ?? null;
                                                    $ticketId = (int) ($row['kitchen_ticket_id'] ?? 0);
                                                    $ticketStatus = (string) ($row['kitchen_ticket_status'] ?? '');
                                                    $kitchenTransitions = is_array($kitchen) ? ($kitchen['transitions'][$ticketStatus] ?? []) : [];
                                                    $kitchenLabels = is_array($kitchen) ? ($kitchen['status_labels'] ?? []) : [];
                                                    ?>
                                                    <button type="button" class="dashboard-engine__workflow-detail" data-workflow-detail="<?= (int) ($row['id'] ?? 0) ?>" data-travel-manage="<?= (($workflow['industry'] ?? '') === 'travel-agency' && !empty($workflow['can_manage'])) ? '1' : '0' ?>">جزئیات</button>
                                                    <?php if (!empty($workflow['update_allowed'])): ?>
                                                        <button type="button" hidden data-workflow-edit="<?= (int) ($row['id'] ?? 0) ?>"
                                                            data-workflow-record="<?= e((string) json_encode($row, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT)) ?>">ویرایش</button>
                                                    <?php endif; ?>
                                                    <?php if ($availableTransitions !== []): ?>
                                                        <select aria-label="وضعیت بعدی رکورد <?= (int) ($row['id'] ?? 0) ?>" data-workflow-next>
                                                            <option value="">تغییر وضعیت…</option>
                                                            <?php foreach ($availableTransitions as $nextStatus): ?>
                                                                <option value="<?= e((string) $nextStatus) ?>"><?= e((string) ($statusLabels[$nextStatus] ?? $nextStatus)) ?></option>
                                                            <?php endforeach; ?>
                                                        </select>
                                                        <button type="button" data-workflow-transition="<?= (int) ($row['id'] ?? 0) ?>"
                                                            <?php if (!in_array((string) ($workflow['industry'] ?? ''), ['restaurant', 'salon', 'travel-agency'], true)): ?>
                                                                data-workflow-action-engine="industry.workflow.transition"
                                                            <?php endif; ?>>ثبت</button>
                                                    <?php elseif (empty($row['has_kitchen_ticket'])): ?>
                                                        <span class="dashboard-engine__workflow-terminal">بدون اقدام بعدی</span>
                                                    <?php else: ?>
                                                        <span class="dashboard-engine__workflow-terminal">در گردش آشپزخانه</span>
                                                    <?php endif; ?>
                                                    <?php if (($workflow['industry'] ?? '') === 'travel-agency' && !empty($workflow['can_manage'])): ?>
                                                        <button type="button" data-travel-booking="<?= (int) ($row['id'] ?? 0) ?>">رزرو مسافر</button>
                                                        <button type="button" data-travel-reschedule="<?= (int) ($row['id'] ?? 0) ?>"
                                                            data-departure-at="<?= e((string) ($row['departure_at'] ?? '')) ?>"
                                                            data-arrival-at="<?= e((string) ($row['arrival_at'] ?? '')) ?>">تغییر زمان</button>
                                                    <?php endif; ?>
                                                    <?php if (is_array($kitchen)): ?>
                                                        <?php if ($ticketId > 0): ?>
                                                            <span class="dashboard-engine__workflow-ticket-status"><?= e((string) ($kitchenLabels[$ticketStatus] ?? $ticketStatus)) ?></span>
                                                            <button type="button" data-workflow-kitchen-detail="<?= $ticketId ?>">رویدادهای آشپزخانه</button>
                                                            <?php if (!empty($kitchen['can_manage']) && $kitchenTransitions !== []): ?>
                                                                <select aria-label="وضعیت بعدی تیکت آشپزخانه <?= $ticketId ?>" data-workflow-kitchen-next>
                                                                    <option value="">مرحله بعد…</option>
                                                                    <?php foreach ($kitchenTransitions as $nextStatus): ?>
                                                                        <option value="<?= e((string) $nextStatus) ?>"><?= e((string) ($kitchenLabels[$nextStatus] ?? $nextStatus)) ?></option>
                                                                    <?php endforeach; ?>
                                                                </select>
                                                                <button type="button" data-workflow-kitchen-transition="<?= $ticketId ?>">ثبت مرحله</button>
                                                            <?php endif; ?>
                                                        <?php elseif (!empty($kitchen['can_manage'])): ?>
                                                            <button type="button" data-workflow-kitchen-create="<?= (int) ($row['id'] ?? 0) ?>">ارسال به آشپزخانه</button>
                                                        <?php endif; ?>
                                                    <?php endif; ?>
                                                <?php endif; ?>
                                                <?php if (!empty($widget['education_actions'])): ?>
                                                    <button type="button" data-education-action="student.update"
                                                        data-student-id="<?= (int) ($row['id'] ?? 0) ?>"
                                                        data-student-name="<?= e((string) ($row['full_name'] ?? '')) ?>"
                                                        data-student-code="<?= e((string) ($row['student_code'] ?? '')) ?>"
                                                        data-student-phone="<?= e((string) ($row['phone'] ?? '')) ?>"
                                                        data-student-email="<?= e((string) ($row['email'] ?? '')) ?>">ویرایش هنرجو</button>
                                                    <button type="button" data-education-action="student.archive"
                                                        data-student-id="<?= (int) ($row['id'] ?? 0) ?>">بایگانی هنرجو</button>
                                                <?php endif; ?>
                                            </td>
                                        <?php endif; ?>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php elseif ($widget['type'] === 'activity'): ?>
                        <?php
                        $activityItems = $widget['data']['items'] ?? [];
                        $activityPagination = $widget['data']['pagination'] ?? [];
                        $activityFrom = $dashboardFrom;
                        $activityTo = $dashboardTo;
                        $activityPage = max(1, (int) ($activityPagination['page'] ?? 1));
                        $activityPages = max(1, (int) ($activityPagination['total_pages'] ?? 1));
                        ?>
                        <?php if ($activityItems === []): ?>
                            <div class="dashboard-engine__state"><strong>فعالیتی برای نمایش وجود ندارد</strong><span><?= e((string) ($widget['data']['message'] ?? 'در این بازه رویداد قابل انتسابی ثبت نشده است.')) ?></span></div>
                        <?php else: ?>
                            <ol class="dashboard-engine__activity-list">
                                <?php foreach ($activityItems as $activity): ?>
                                    <li>
                                        <div class="dashboard-engine__activity-main">
                                            <strong><?= e((string) ($activity['title'] ?? 'رویداد عملیاتی')) ?></strong>
                                            <span><?= e((string) ($activity['subject_label'] ?? 'رویداد')) ?><?= !empty($activity['subject_id']) ? ' #' . fa_digits((string) $activity['subject_id']) : '' ?></span>
                                        </div>
                                        <div class="dashboard-engine__activity-meta">
                                            <span><?= e((string) ($activity['actor_name'] ?? 'کاربر سیستم')) ?></span>
                                            <time datetime="<?= e((string) ($activity['created_at'] ?? '')) ?>"><?= e(fa_digits((string) ($activity['created_at_label'] ?? ''))) ?></time>
                                            <?php if (!empty($activity['subject_id']) && in_array((string) ($activity['subject_type'] ?? ''), ['order', 'salon_appointment', 'travel_departure'], true)): ?>
                                                <button type="button" data-workflow-detail="<?= (int) $activity['subject_id'] ?>">جزئیات</button>
                                            <?php elseif (!empty($activity['subject_id']) && ($activity['subject_type'] ?? '') === 'kitchen_ticket' && !empty($dashboardProductId) && in_array((string) ($manifest['product'] ?? ''), ['restaurant-management', 'cafe-management'], true)): ?>
                                                <button type="button" data-workflow-kitchen-detail="<?= (int) $activity['subject_id'] ?>">رویدادهای آشپزخانه</button>
                                            <?php endif; ?>
                                        </div>
                                    </li>
                                <?php endforeach; ?>
                            </ol>
                            <?php if ($activityPages > 1): ?>
                                <nav class="dashboard-engine__activity-pagination" aria-label="صفحه‌بندی فعالیت‌ها">
                                    <?php if ($activityPage > 1): ?>
                                        <a href="?branch_id=<?= (int) ($dashboard['branch_id'] ?? 0) ?>&amp;dashboard_from=<?= e(rawurlencode($dashboardFrom)) ?>&amp;dashboard_to=<?= e(rawurlencode($dashboardTo)) ?>&amp;activity_page=<?= $activityPage - 1 ?>">جدیدتر</a>
                                    <?php endif; ?>
                                    <span>صفحه <?= fa_digits((string) $activityPage) ?> از <?= fa_digits((string) $activityPages) ?></span>
                                    <?php if ($activityPage < $activityPages): ?>
                                        <a href="?branch_id=<?= (int) ($dashboard['branch_id'] ?? 0) ?>&amp;dashboard_from=<?= e(rawurlencode($dashboardFrom)) ?>&amp;dashboard_to=<?= e(rawurlencode($dashboardTo)) ?>&amp;activity_page=<?= $activityPage + 1 ?>">قدیمی‌تر</a>
                                    <?php endif; ?>
                                </nav>
                            <?php endif; ?>
                        <?php endif; ?>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
    </div>
    <dialog class="dashboard-engine__workflow-dialog" data-workflow-dialog aria-labelledby="dashboard-workflow-dialog-title">
        <div class="dashboard-engine__workflow-dialog-head">
            <h3 id="dashboard-workflow-dialog-title">جزئیات جریان عملیاتی</h3>
            <button type="button" data-workflow-close aria-label="بستن">بستن</button>
        </div>
        <div data-workflow-detail-content aria-live="polite">
            <p>برای مشاهده جزئیات، یک رکورد را انتخاب کنید.</p>
        </div>
    </dialog>
</section>
