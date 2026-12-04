<?php
declare(strict_types=1);

namespace App\Dashboard;

/**
 * Validated, transport-independent query contract for dashboard data providers.
 * SQL identifiers are never accepted here; providers own their server-side allow-lists.
 */
final class DashboardDataQuery
{
    /** @param array<string, scalar|null> $filters */
    private function __construct(
        public readonly ?string $from,
        public readonly ?string $to,
        public readonly int $page,
        public readonly int $perPage,
        public readonly ?string $sort,
        public readonly string $direction,
        public readonly array $filters
    ) {
    }

    /**
     * @param array<string,mixed> $input
     * @param list<string> $allowedSorts
     * @param list<string> $allowedFilters
     */
    public static function fromArray(array $input, array $allowedSorts = [], array $allowedFilters = []): self
    {
        $from = self::date($input['from'] ?? null, 'from');
        $to = self::date($input['to'] ?? null, 'to');
        if (($from === null) !== ($to === null)) {
            throw new \\InvalidArgumentException('Both from and to dates must be provided together.');
        }
        if ($from !== null && $to !== null && $from > $to) {
            throw new \InvalidArgumentException('The from date must not be after the to date.');
        }

        $page = filter_var($input['page'] ?? 1, FILTER_VALIDATE_INT);
        $perPage = filter_var($input['per_page'] ?? 20, FILTER_VALIDATE_INT);
        if ($page === false || $page < 1) {
            throw new \InvalidArgumentException('Page must be a positive integer.');
        }
        if ($perPage === false || $perPage < 1 || $perPage > 100) {
            throw new \InvalidArgumentException('Per-page must be between 1 and 100.');
        }

        $sort = isset($input['sort']) && $input['sort'] !== '' ? (string) $input['sort'] : null;
        if ($sort !== null && !in_array($sort, $allowedSorts, true)) {
            throw new \InvalidArgumentException('Unsupported sort field.');
        }

        $direction = strtoupper((string) ($input['direction'] ?? 'DESC'));
        if (!in_array($direction, ['ASC', 'DESC'], true)) {
            throw new \InvalidArgumentException('Sort direction must be ASC or DESC.');
        }

        $filters = [];
        $rawFilters = $input['filters'] ?? [];
        if (!is_array($rawFilters)) {
            throw new \InvalidArgumentException('Filters must be an object-like array.');
        }
        foreach ($rawFilters as $key => $value) {
            if (!is_string($key) || !in_array($key, $allowedFilters, true)) {
                throw new \InvalidArgumentException('Unsupported filter.');
            }
            if (!is_scalar($value) && $value !== null) {
                throw new \InvalidArgumentException('Filter values must be scalar.');
            }
            $filters[$key] = $value;
        }

        return new self($from, $to, (int) $page, (int) $perPage, $sort, $direction, $filters);
    }

    public function offset(): int
    {
        return ($this->page - 1) * $this->perPage;
    }

    private static function date(mixed $value, string $field): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            throw new \InvalidArgumentException(ucfirst($field) . ' must use YYYY-MM-DD.');
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value, new \DateTimeZone(DashboardDateRange::TIMEZONE));
        $errors = \DateTimeImmutable::getLastErrors();
        if (!$date || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0)) || $date->format('Y-m-d') !== $value) {
            throw new \InvalidArgumentException('Invalid ' . $field . ' date.');
        }
        return $value;
    }
}
