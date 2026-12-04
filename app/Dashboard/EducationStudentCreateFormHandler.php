<?php
declare(strict_types=1);

namespace App\Dashboard;

use App\Core\TenantContext;
use App\Services\EducationService;

/**
 * Explicit adapter for the supported Education student-create flow.
 * Update/delete remain unavailable until EducationService exposes audited
 * domain operations for those transitions.
 */
final class EducationStudentCreateFormHandler implements DashboardFormActionHandlerInterface
{
    public function create(TenantContext $context, array $values): array
    {
        $id = (new EducationService())->createStudent($context, $values);
        return ['id' => $id];
    }

    public function update(TenantContext $context, int $recordId, array $values): array
    {
        throw new \DomainException('Student update is not exposed by the Education domain service.');
    }

    public function delete(TenantContext $context, int $recordId): void
    {
        throw new \DomainException('Student deletion is not exposed by the Education domain service.');
    }
}
