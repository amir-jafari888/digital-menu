<?php
declare(strict_types=1);

namespace App\Dashboard;

/**
 * Validates KPI output against a stable definition and prevents unapproved
 * financial values or semantically invalid period comparisons from rendering.
 */
final class DashboardKpiEngine
{
    /** @param array<string,mixed> $value @return array<string,mixed> */
    public function present(DashboardKpiDefinition $definition, array $value, ?array $previous = null, string $period = ''): array
    {
        if ($definition->financial) {
            return ['_state' => 'unavailable', 'message' => 'شاخص مالی تا تصویب قرارداد مالی منوچی غیرفعال است.'];
        }

        $current = $value['value'] ?? null;
        if (!is_int($current) && !is_float($current)) {
            return ['_state' => 'error', 'message' => 'مقدار شاخص با قرارداد تعریف‌شده سازگار نیست.'];
        }
        if (!is_finite((float) $current)) {
            return ['_state' => 'error', 'message' => 'مقدار شاخص معتبر نیست.'];
        }

        $result = [
            'value' => $current,
            'unit' => $definition->unit,
            'period' => $period,
            'definition' => $definition->toArray(),
        ];

        if ($definition->comparisonSupported && $previous !== null) {
            $prior = $previous['value'] ?? null;
            if ((is_int($prior) || is_float($prior)) && is_finite((float) $prior)) {
                $delta = $current - $prior;
                $result['comparison'] = [
                    'previous_value' => $prior,
                    'delta' => $delta,
                    'direction' => $delta > 0 ? 'up' : ($delta < 0 ? 'down' : 'flat'),
                    'percentage' => (float) $prior === 0.0 ? null : round(($delta / $prior) * 100, 1),
                ];
            }
        }

        return $result;
    }
}
