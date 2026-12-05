<?php
declare(strict_types=1);

use App\Core\Database;

require dirname(__DIR__) . '/app/bootstrap.php';

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

$staleMinutes = filter_var($argv[1] ?? 15, FILTER_VALIDATE_INT);
if ($staleMinutes === false || $staleMinutes < 1 || $staleMinutes > 1440) {
    fwrite(STDERR, "Usage: php bin/dashboard-actions-audit.php [stale-minutes: 1..1440]\n");
    exit(2);
}

$counts = Database::all(
    'SELECT status,COUNT(*) AS total FROM dashboard_action_idempotency GROUP BY status ORDER BY status'
);
$staleProcessing = (int) Database::scalar(
    'SELECT COUNT(*) FROM dashboard_action_idempotency
     WHERE status=\'processing\' AND updated_at<NOW()-INTERVAL ' . (int) $staleMinutes . ' MINUTE'
);

echo json_encode([
    'status_counts' => $counts,
    'stale_processing' => [
        'threshold_minutes' => $staleMinutes,
        'count' => $staleProcessing,
        'automatic_recovery' => false,
        'reason' => 'Processing actions are not reset automatically because the domain side effect may already have committed.',
    ],
], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . PHP_EOL;
