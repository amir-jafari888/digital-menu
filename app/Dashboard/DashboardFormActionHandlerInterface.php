<?php
declare(strict_types=1);

namespace App\Dashboard;

use App\Core\TenantContext;

/**
 * Explicit domain adapter for a registered form.
 *
 * Implementations MUST scope every read/write by tenant, product and the exact
 * selected branch in TenantContext, and MUST re-check domain invariants.
 */
interface DashboardFormActionHandlerInterface
{
    /** @return array<string,mixed> Created domain record summary. */
    public function create(TenantContext $context, array $values): array;

    /** @return array<string,mixed> Updated domain record summary. */
    public function update(TenantContext $context, int $recordId, array $values): array;

    public function delete(TenantContext $context, int $recordId): void;
}
