<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Dashboard\DashboardFormDraftService;

$usage = (new DashboardFormDraftService())->keyUsage();
if ($usage === []) {
    fwrite(STDOUT, "No dashboard form drafts are stored.\n");
    exit(0);
}
foreach ($usage as $keyId => $count) {
    fwrite(STDOUT, $keyId . ': ' . $count . PHP_EOL);
}
