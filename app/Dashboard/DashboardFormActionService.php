<?php
declare(strict_types=1);

namespace App\Dashboard;

use App\Core\TenantContext;
use App\Services\AuthorizationService;
use App\Services\EntitlementService;
use App\Services\ProductAccessService;

/** Authorization, validation and dispatch boundary for form-driven CRUD. */
final class DashboardFormActionService
{
    public function __construct(
        private readonly DashboardFormActionRegistry $handlers,
        private readonly DashboardFormValidator $validator = new DashboardFormValidator(),
        private readonly ProductAccessService $productAccess = new ProductAccessService(),
        private readonly AuthorizationService $authorization = new AuthorizationService(),
        private readonly EntitlementService $entitlements = new EntitlementService()
    ) {
    }

    /** @return array{state:string,values:array<string,mixed>,errors:array<string,string>} */
    public function validate(TenantContext $context, DashboardFormDefinition $definition, array $input, ?string $step = null): array
    {
        $this->authorize($context, $definition);
        $result = $this->validator->validate($definition, $input, $step);
        return ['state' => $result['valid'] ? 'valid' : 'invalid', 'values' => $result['values'], 'errors' => $result['errors']];
    }

    /** @return array<string,mixed> */
    public function create(TenantContext $context, DashboardFormDefinition $definition, array $input): array
    {
        $handler = $this->authorize($context, $definition);
        $validated = $this->validator->validate($definition, $input);
        if (!$validated['valid']) return ['state' => 'invalid', 'errors' => $validated['errors']];
        return ['state' => 'created', 'record' => $handler->create($context, $validated['values'])];
    }

    /** @return array<string,mixed> */
    public function update(TenantContext $context, DashboardFormDefinition $definition, int $recordId, array $input): array
    {
        if ($recordId < 1) throw new \InvalidArgumentException('A valid record identifier is required.');
        $handler = $this->authorize($context, $definition);
        $validated = $this->validator->validate($definition, $input);
        if (!$validated['valid']) return ['state' => 'invalid', 'errors' => $validated['errors']];
        return ['state' => 'updated', 'record' => $handler->update($context, $recordId, $validated['values'])];
    }

    public function delete(TenantContext $context, DashboardFormDefinition $definition, int $recordId): void
    {
        if ($recordId < 1) throw new \InvalidArgumentException('A valid record identifier is required.');
        $this->authorize($context, $definition)->delete($context, $recordId);
    }

    private function authorize(TenantContext $context, DashboardFormDefinition $definition): DashboardFormActionHandlerInterface
    {
        if ($context->branchId < 1 || $context->productId < 1) {
            throw new \DomainException('A selected branch and product context are required.');
        }
        $access = $this->productAccess->assertOperational($context);
        if (($access['product']['slug'] ?? null) !== $definition->product) {
            throw new \DomainException('Form does not belong to the authorized product context.');
        }
        $this->authorization->require($context, $definition->permission);
        if ($definition->entitlement !== null) $this->entitlements->require($context, $definition->entitlement);
        return $this->handlers->get($definition->product, $definition->id);
    }
}
