<?php
declare(strict_types=1);

namespace App\Dashboard;

/** Server-side registry; manifests and requests cannot select PHP handlers. */
final class DashboardFormRegistry
{
    /** @var array<string,DashboardFormDefinition> */
    private array $definitions = [];

    public function register(DashboardFormDefinition $definition): void
    {
        $key = $definition->product . ':' . $definition->id;
        if (isset($this->definitions[$key])) {
            throw new \LogicException('Dashboard form is already registered.');
        }
        $this->definitions[$key] = $definition;
    }

    public function get(string $product, string $formId): DashboardFormDefinition
    {
        $definition = $this->definitions[$product . ':' . $formId] ?? null;
        if (!$definition instanceof DashboardFormDefinition) {
            throw new \OutOfBoundsException('Dashboard form is not registered.');
        }
        return $definition;
    }

    /** @return list<DashboardFormDefinition> */
    public function forProduct(string $product): array
    {
        return array_values(array_filter(
            $this->definitions,
            static fn (DashboardFormDefinition $definition): bool => $definition->product === $product
        ));
    }
}
