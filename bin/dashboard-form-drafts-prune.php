<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Dashboard\DashboardFormDraftService;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

$limit = isset($argv[1]) ? (int) $argv[1] : 500;
$deleted = (new DashboardFormDraftService())->purgeExpired($limit);
fwrite(STDOUT, 'Expired dashboard form drafts deleted: ' . $deleted . PHP_EOL);
