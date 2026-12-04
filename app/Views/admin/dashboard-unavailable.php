<?php
declare(strict_types=1);

/** @var string $reason */
$messages = [
    'config' => ['title' => 'داشبورد این محصول هنوز پیکربندی نشده است', 'description' => 'برای این محصول Manifest معتبر و کامل در Dashboard Engine ثبت نشده است.'],
    'access' => ['title' => 'دسترسی عملیاتی داشبورد فعال نیست', 'description' => 'انتشار محصول، عضویت معتبر، دسترسی شعبه و اشتراک فعال باید در سمت سرور تأیید شوند.'],
    'page' => ['title' => 'صفحه اصلی داشبورد تعریف نشده است', 'description' => 'Manifest این محصول هنوز صفحه اصلی قابل دسترسی با مسیر / ندارد.'],
];
$message = $messages[$reason] ?? $messages['config'];
?>
<section class="card" style="max-width:760px;margin:24px auto">
    <div class="card__body">
        <span class="muted small">Dashboard Engine</span>
        <h2><?= e($message['title']) ?></h2>
        <p class="muted"><?= e($message['description']) ?></p>
        <p class="small">هیچ داده عملیاتی تا زمان تکمیل این پیش‌نیازها نمایش داده نمی‌شود.</p>
    </div>
</section>
