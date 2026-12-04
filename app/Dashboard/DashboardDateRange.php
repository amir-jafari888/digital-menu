<?php
declare(strict_types=1);

namespace App\Dashboard;

/** Business-local date boundaries. Stored DATETIME values remain in local time for now. */
final class DashboardDateRange
{
    public const TIMEZONE = 'Asia/Tehran';

    public static function timezone(): \DateTimeZone
    {
        return new \DateTimeZone(self::TIMEZONE);
    }

    /** @return array{start:string,end:string} Half-open [start,end) SQL DATETIME bounds. */
    public static function day(?\DateTimeImmutable $now = null): array
    {
        $local = ($now ?? new \DateTimeImmutable('now', self::timezone()))->setTimezone(self::timezone());
        $start = $local->setTime(0, 0, 0);
        return ['start' => $start->format('Y-m-d H:i:s'), 'end' => $start->modify('+1 day')->format('Y-m-d H:i:s')];
    }

    /** @return array{start:string,end:string} Includes today and the preceding days. */
    public static function trailingDays(int $days, ?\DateTimeImmutable $now = null): array
    {
        if ($days < 1 || $days > 366) {
            throw new \InvalidArgumentException('Day range must be between 1 and 366.');
        }
        $today = self::day($now);
        $start = (new \DateTimeImmutable($today['start'], self::timezone()))->modify('-' . ($days - 1) . ' days');
        return ['start' => $start->format('Y-m-d H:i:s'), 'end' => $today['end']];
    }

    /** @return array{start:string,end:string} */
    public static function forDates(string $from, string $to): array
    {
        $query = DashboardDataQuery::fromArray(['from' => $from, 'to' => $to]);
        $start = new \DateTimeImmutable($query->from . ' 00:00:00', self::timezone());
        $end = (new \DateTimeImmutable($query->to . ' 00:00:00', self::timezone()))->modify('+1 day');
        return ['start' => $start->format('Y-m-d H:i:s'), 'end' => $end->format('Y-m-d H:i:s')];
    }
}
