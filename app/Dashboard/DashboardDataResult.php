<?php
declare(strict_types=1);

namespace App\Dashboard;

/** Stable result envelope shared by dashboard data providers. */
final class DashboardDataResult
{
    /** @param list<array<string,mixed>> $rows @param array<string,mixed> $meta */
    private function __construct(
        public readonly string $state,
        public readonly array $rows,
        public readonly array $meta,
        public readonly ?string $message = null
    ) {
    }

    /** @param list<array<string,mixed>> $rows */
    public static function ready(array $rows, array $meta = []): self
    {
        return new self($rows === [] ? 'empty' : 'ready', array_values($rows), $meta);
    }

    public static function unavailable(string $message): self
    {
        return new self('unavailable', [], [], $message);
    }

    public static function error(?string $message = null): self
    {
        return new self('error', [], [], $message);
    }

    public function toArray(): array
    {
        return [
            'state' => $this->state,
            'rows' => $this->rows,
            'meta' => $this->meta,
            'message' => $this->message,
        ];
    }
}
