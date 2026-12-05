<?php
declare(strict_types=1);

namespace App\Dashboard;

use App\Core\TenantContext;
use App\Services\AuthorizationService;
use App\Services\EntitlementService;

/**
 * Executes only server-registered providers. A manifest can select a widget
 * type and display metadata, but cannot supply a class, SQL, URL or callback.
 */
final class WidgetEngine
{
    /** @var array<string,callable(TenantContext,array<string,mixed>):array<string,mixed>> */
    private array $providers = [];

    public function __construct(
        private readonly AuthorizationService $authorization = new AuthorizationService(),
        private readonly EntitlementService $entitlements = new EntitlementService()
    ) {
    }

    public function register(string $type, callable $provider): void
    {
        if (!in_array($type, ['stat','chart','activity','table'], true)) {
            throw new \InvalidArgumentException('Unsupported widget type.');
        }
        $this->providers[$type] = $provider;
    }

    /**
     * Returns an authorization/entitlement state without executing a provider.
     * This allows alternate provider engines to share the exact same gate.
     *
     * @param array<string,mixed> $widget
     * @return array<string,mixed>|null
     */
    public function preflight(array $widget, TenantContext $context): ?array
    {
        if (isset($widget['permission']) && !$this->authorization->allows($context, (string) $widget['permission'])) {
            return $this->state($widget, 'forbidden');
        }
        if (isset($widget['entitlement']) && !$this->entitlements->allows($context, (string) $widget['entitlement'])) {
            return $this->state($widget, 'unavailable');
        }
        return null;
    }

    /**
     * @param array<string,mixed> $widget
     * @return array<string,mixed>
     */
    public function resolve(array $widget, TenantContext $context): array
    {
        $blocked = $this->preflight($widget, $context);
        if ($blocked !== null) {
            return $blocked;
        }

        $type = $widget['type'] ?? '';
        if (!is_string($type) || !isset($this->providers[$type])) {
            return $this->state($widget, 'unavailable');
        }

        try {
            $data = ($this->providers[$type])($context, $widget);
            if (!is_array($data)) {
                return $this->state($widget, 'error');
            }

            if ($type === 'stat' && !isset($data['_state'])) {
                $definition = match ((string) ($widget['id'] ?? '')) {
                    'today-orders' => new DashboardKpiDefinition('today-orders', 'سفارش‌های امروز', 'سفارش', 'orders.tenant_product_branch', 'COUNT(non-canceled orders within the selected business-local period)', true),
                    'today-appointments' => new DashboardKpiDefinition('today-appointments', 'نوبت‌های امروز', 'نوبت', 'salon_appointments.tenant_product_branch', 'COUNT(non-canceled appointments within the selected business-local period)', true),
                    'today-records' => new DashboardKpiDefinition('today-records', 'رکوردهای امروز', (string) ($data['unit'] ?? 'رکورد'), 'product_record_provider.whitelisted_table', 'COUNT(records created within the selected business-local period)', true),
                    default => null,
                };
                if ($definition !== null && (is_int($data['value'] ?? null) || is_float($data['value'] ?? null))) {
                    $previous = array_key_exists('previous_value', $data)
                        ? ['value' => $data['previous_value']]
                        : null;
                    $period = (string) ($data['period'] ?? 'today');
                    unset($data['previous_value'], $data['period']);
                    $data = (new DashboardKpiEngine())->present($definition, $data, $previous, $period);
                }
            }

            $providerState = $data['_state'] ?? null;
            if ($providerState !== null) {
                if (!in_array($providerState, ['empty', 'unavailable'], true)) {
                    return $this->state($widget, 'error');
                }
                $message = isset($data['message']) && is_string($data['message'])
                    ? $data['message']
                    : null;
                unset($data['_state'], $data['message']);

                return [
                    'id' => (string) ($widget['id'] ?? ''),
                    'type' => $type,
                    'title' => (string) ($widget['title'] ?? ''),
                    'state' => $providerState,
                    'data' => $data,
                    'message' => $message,
                ];
            }

            return [
                'id' => (string) ($widget['id'] ?? ''),
                'type' => $type,
                'title' => (string) ($widget['title'] ?? ''),
                'state' => empty($data) ? 'empty' : 'ready',
                'data' => $data,
            ];
        } catch (\Throwable) {
            // Provider details belong in server logs, never in a tenant response.
            return $this->state($widget, 'error');
        }
    }

    /** @param array<string,mixed> $widget @return array<string,mixed> */
    private function state(array $widget, string $state): array
    {
        return [
            'id' => (string) ($widget['id'] ?? ''),
            'type' => (string) ($widget['type'] ?? ''),
            'title' => (string) ($widget['title'] ?? ''),
            'state' => $state,
            'data' => [],
        ];
    }
}
