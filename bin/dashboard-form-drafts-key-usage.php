<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Database;

$rows = Database::all('SELECT key_id,COUNT(*) AS total FROM dashboard_form_drafts GROUP BY key_id');
if ($rows === []) {
    fwrite(STDOUT, "No dashboard form drafts are stored.\n");
    exit(0);
}
foreach ($rows as $row) {
    fwrite(STDOUT, (string) $row['key_id'] . ': ' . (int) $row['total'] . PHP_EOL);
}
