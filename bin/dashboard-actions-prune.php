<?php
declare(strict_types=1);
use App\Core\Database;
require dirname(__DIR__).'/app/bootstrap.php';
$limit=filter_var($argv[1]??500,FILTER_VALIDATE_INT);
if($limit===false||$limit<1||$limit>5000){fwrite(STDERR,"Usage: php bin/dashboard-actions-prune.php [1..5000]\n");exit(2);}
$a=Database::run("DELETE FROM dashboard_action_idempotency WHERE expires_at<NOW() AND status<>'processing' LIMIT ".(int)$limit)->rowCount();
$b=Database::run("DELETE FROM dashboard_action_confirmations WHERE expires_at<NOW() OR consumed_at<NOW()-INTERVAL 1 DAY LIMIT ".(int)$limit)->rowCount();
echo "Deleted idempotency records: {$a}\nDeleted confirmation records: {$b}\n";
