<?php
declare(strict_types=1);

namespace App\Dashboard;

/** Versioned, auditable definition for a dashboard KPI. */
final class DashboardKpiDefinition
{
    public function __construct(
        public readonly string $id,
        public readonly string $label,
        public readonly string $unit,
        public readonly string $source,
        public readonly string $formula,
        public readonly bool $comparisonSupported = false,
        public readonly bool $financial = false,
        public readonly int $version = 1
    ) {
        if (!preg_match('/^[a-z][a-z0-9._-]{1,79}$/', $id)
            || trim($label) === '' || trim($unit) === ''
            || trim($source) === '' || trim($formula) === ''
            || $version < 1) {
            throw new \InvalidArgumentException('Invalid dashboard KPI definition.');
        }
    }

    /** @return array<string,mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'version' => $this->version,
            'label' => $this->label,
            'unit' => $this->unit,
            'source' => $this->source,
            'formula' => $this->formula,
            'comparison_supported' => $this->comparisonSupported,
            'financial' => $this->financial,
        ];
    }
}
