<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\TenantContext;

final class TenantModuleSettingsService
{
    public function get(TenantContext $context, string $moduleSlug): array
    {
        $this->assertContext($context);
        (new ModuleAccessService())->assertEnabled($context, $moduleSlug);
        $module = Database::one('SELECT id,manifest_json FROM modules WHERE slug=?', [$moduleSlug]);
        if (!$module) {
            throw new \DomainException('Module not found.');
        }
        $manifest = json_decode((string) $module['manifest_json'], true, 512, JSON_THROW_ON_ERROR);
        $branchScoped = (bool) ($manifest['data']['branch_scoped'] ?? false);
        $branchId = $branchScoped ? $context->branchId : 0;

        $row = null;
        if ($branchId > 0) {
            $row = Database::one(
                'SELECT settings_json,version,branch_id FROM tenant_module_settings
                 WHERE tenant_id=? AND product_id=? AND module_id=? AND branch_id=?',
                [$context->tenantId, $context->productId, (int) $module['id'], $branchId]
            );
        }
        if (!$row) {
            $row = Database::one(
                'SELECT settings_json,version,branch_id FROM tenant_module_settings
                 WHERE tenant_id=? AND product_id=? AND module_id=? AND branch_id=0',
                [$context->tenantId, $context->productId, (int) $module['id']]
            );
        }
        if ($row) {
            return [
                'module' => $moduleSlug,
                'scope' => (int) $row['branch_id'] > 0 ? 'branch' : 'tenant',
                'settings' => json_decode((string) $row['settings_json'], true, 512, JSON_THROW_ON_ERROR),
                'version' => (int) $row['version'],
            ];
        }

        $productDefaults = Database::scalar(
            'SELECT config_json FROM product_modules WHERE product_id=? AND module_id=? AND is_enabled=1',
            [$context->productId, (int) $module['id']]
        );

        return [
            'module' => $moduleSlug,
            'scope' => 'product',
            'settings' => $productDefaults
                ? json_decode((string) $productDefaults, true, 512, JSON_THROW_ON_ERROR)
                : [],
            'version' => 0,
        ];
    }

    /**
     * The caller must enforce the module's settings-management permission before saving.
     *
     * @param array<string,mixed> $settings
     */
    public function save(TenantContext $context, string $moduleSlug, array $settings): array
    {
        $this->assertContext($context);
        (new ModuleAccessService())->assertEnabled($context, $moduleSlug);
        $module = Database::one('SELECT id,manifest_json FROM modules WHERE slug=?', [$moduleSlug]);
        if (!$module) {
            throw new \DomainException('Module not found.');
        }
        $manifest = json_decode((string) $module['manifest_json'], true, 512, JSON_THROW_ON_ERROR);
        $branchScoped = (bool) ($manifest['data']['branch_scoped'] ?? false);
        $branchId = $branchScoped ? $context->branchId : 0;
        if ($branchId > 0 && !Database::scalar(
            "SELECT id FROM branches WHERE id=? AND tenant_id=? AND status='active'",
            [$branchId, $context->tenantId]
        )) {
            throw new \DomainException('Branch is outside tenant.');
        }

        $settingsJson = (new RegistryService())->validateProductModuleConfig(
            $context->productId,
            (int) $module['id'],
            $settings
        );
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            Database::run(
                'INSERT INTO tenant_module_settings(tenant_id,product_id,module_id,branch_id,settings_json,version,updated_by)
                 VALUES(?,?,?,?,?,1,?)
                 ON DUPLICATE KEY UPDATE settings_json=VALUES(settings_json),version=version+1,updated_by=VALUES(updated_by)',
                [
                    $context->tenantId,
                    $context->productId,
                    (int) $module['id'],
                    $branchId,
                    $settingsJson,
                    $context->userId,
                ]
            );
            $version = (int) Database::scalar(
                'SELECT version FROM tenant_module_settings
                 WHERE tenant_id=? AND product_id=? AND module_id=? AND branch_id=?',
                [$context->tenantId, $context->productId, (int) $module['id'], $branchId]
            );
            Database::run(
                "INSERT INTO audit_events(tenant_id,actor_user_id,event_key,subject_type,subject_id,payload_json)
                 VALUES(?,?,'module.settings.updated','module',?,?)",
                [
                    $context->tenantId,
                    $context->userId,
                    (int) $module['id'],
                    json_encode(['product_id' => $context->productId, 'branch_id' => $branchId, 'version' => $version], JSON_THROW_ON_ERROR),
                ]
            );
            $pdo->commit();
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $error;
        }

        return $this->get($context, $moduleSlug);
    }

    private function assertContext(TenantContext $context): void
    {
        if ($context->tenantId < 1 || $context->productId < 1) {
            throw new \DomainException('Tenant and product context are required.');
        }
    }
}
