<?php
declare(strict_types=1);

namespace App\Dashboard;

use App\Core\TenantContext;
use App\Services\EducationService;

/**
 * Explicit adapter for the Education student lifecycle form.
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
        (new EducationService())->updateStudent($context, $recordId, $values);
        return ['id' => $recordId];
    }

    public function delete(TenantContext $context, int $recordId): void
    {
        (new EducationService())->archiveStudent($context, $recordId);
    }
}
