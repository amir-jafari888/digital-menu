<?php
declare(strict_types=1);

require dirname(__DIR__, 2) . '/app/bootstrap.php';

use App\Dashboard\DashboardDataQuery;
use App\Dashboard\DashboardDataResult;
use App\Dashboard\DashboardDateRange;

$assert = static function (bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
};
$throws = static function (callable $callback, string $message): void {
    try { $callback(); } catch (InvalidArgumentException) { return; }
    throw new RuntimeException($message);
};

$query = DashboardDataQuery::fromArray([
    'from' => '2026-12-01', 'to' => '2026-12-04', 'page' => 3, 'per_page' => 50,
    'sort' => 'created_at', 'direction' => 'asc', 'filters' => ['status' => 'active'],
], ['created_at'], ['status']);
$assert($query->offset() === 100 && $query->direction === 'ASC', 'Pagination and sort normalization failed.');
$assert($query->filters['status'] === 'active', 'Allowed filters were not retained.');
$throws(static fn () => DashboardDataQuery::fromArray(['per_page' => 101]), 'Per-page cap must be enforced.');
$throws(static fn () => DashboardDataQuery::fromArray(['sort' => 'DROP TABLE'], ['created_at']), 'Sort allow-list must be enforced.');
$throws(static fn () => DashboardDataQuery::fromArray(['filters' => ['tenant_id' => 9]], [], ['status']), 'Filter allow-list must be enforced.');
$throws(static fn () => DashboardDataQuery::fromArray(['from' => '2026-02-30']), 'Invalid calendar dates must be rejected.');\n$throws(static fn () => DashboardDataQuery::fromArray(['from' => '2026-12-01']), 'Partial date ranges must be rejected.');

$now = new DateTimeImmutable('2026-12-04 14:25:00', new DateTimeZone('UTC'));
$day = DashboardDateRange::day($now);
$assert($day['start'] === '2026-12-04 00:00:00' && $day['end'] === '2026-12-05 00:00:00', 'Tehran-local day boundaries are incorrect.');
$range = DashboardDateRange::trailingDays(7, $now);
$assert($range['start'] === '2026-11-28 00:00:00' && $range['end'] === '2026-12-05 00:00:00', 'Trailing date range must use half-open Tehran-local bounds.');
$explicit = DashboardDateRange::forDates('2026-12-01', '2026-12-03');
$assert($explicit['end'] === '2026-12-04 00:00:00', 'Explicit date range must include the full final day.');

$result = DashboardDataResult::ready([['id' => 1]], ['total' => 1]);
$assert($result->state === 'ready' && $result->toArray()['meta']['total'] === 1, 'Result envelope failed.');
$assert(DashboardDataResult::ready([])->state === 'empty', 'Empty results must have a distinct state.');

echo "DashboardDataContractTest: OK\n";
