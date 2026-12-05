<?php
declare(strict_types=1);

namespace App\Dashboard;

/** Server-owned registry of versioned KPI definitions. */
final class DashboardKpiRegistry
{
    /** @var array<string,DashboardKpiDefinition> */
    private array $definitions = [];

    /** @param list<DashboardKpiDefinition> $definitions */
    public function __construct(array $definitions = [])
    {
        $this->register(new DashboardKpiDefinition(
            'today-orders', 'سفارش‌های امروز', 'سفارش',
            'orders.tenant_product_branch',
            'COUNT(non-canceled orders within the selected business-local period)',
            true
        ));
        $this->register(new DashboardKpiDefinition(
            'today-appointments', 'نوبت‌های امروز', 'نوبت',
            'salon_appointments.tenant_product_branch',
            'COUNT(non-canceled appointments within the selected business-local period)',
            true
        ));
        $this->register(new DashboardKpiDefinition(
            'today-records', 'رکوردهای امروز', 'رکورد',
            'product_record_provider.whitelisted_table',
            'COUNT(records created within the selected business-local period)',
            true
        ));
        foreach ($definitions as $definition) $this->register($definition);
    }

    public function register(DashboardKpiDefinition $definition): void
    {
        $existing = $this->definitions[$definition->id] ?? null;
        if ($existing !== null && $definition->version <= $existing->version) {
            throw new \DomainException('A KPI definition update must use a higher version.');
        }
        $this->definitions[$definition->id] = $definition;
    }

    public function get(string $id, ?string $unitOverride = null): ?DashboardKpiDefinition
    {
        $definition = $this->definitions[$id] ?? null;
        if ($definition === null) return null;
        if ($id !== 'today-records' || $unitOverride === null || $unitOverride === $definition->unit) {
            return $definition;
        }

        return new DashboardKpiDefinition(
            $definition->id,
            $definition->label,
            $unitOverride,
            $definition->source,
            $definition->formula,
            $definition->comparisonSupported,
            $definition->financial,
            $definition->version
        );
    }
}
