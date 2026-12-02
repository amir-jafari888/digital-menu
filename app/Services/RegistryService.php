<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use PDO;

final class RegistryService
{
    private const STATES = ['development', 'testing', 'published', 'disabled'];
    private const CORE_VERSION = '1.0.0';
    private const MANIFEST_KEYS = [
        'schema_version', 'type', 'core_constraint', 'industries', 'dependencies',
        'permissions', 'entitlements', 'routes', 'pages', 'widgets', 'events',
        'capabilities', 'data', 'settings_schema',
    ];

    public function saveIndustry(string $slug, string $name, string $description = ''): int
    {
        $this->identity($slug, $name);
        Database::run(
            "INSERT INTO industries(slug,name,description,status) VALUES(?,?,?,'development')
             ON DUPLICATE KEY UPDATE name=VALUES(name),description=VALUES(description)",
            [$slug, $name, $description]
        );

        return (int) Database::scalar('SELECT id FROM industries WHERE slug=?', [$slug]);
    }

    public function saveProduct(int $industryId, string $slug, string $name, string $description = ''): int
    {
        $this->identity($slug, $name);
        $industry = Database::one("SELECT id,status FROM industries WHERE id=? AND status<>'disabled'", [$industryId]);
        if ($industryId < 1 || !$industry) {
            throw new \DomainException('Industry not found or disabled.');
        }
        $existing = Database::one('SELECT id,industry_id,status FROM saas_products WHERE slug=?', [$slug]);
        if ($existing && $existing['status'] === 'published' && (int) $existing['industry_id'] !== $industryId) {
            throw new \DomainException('A published product cannot change its industry.');
        }
        Database::run(
            "INSERT INTO saas_products(industry_id,slug,name,description,status) VALUES(?,?,?,?,'development')
             ON DUPLICATE KEY UPDATE industry_id=VALUES(industry_id),name=VALUES(name),description=VALUES(description)",
            [$industryId, $slug, $name, $description]
        );

        return (int) Database::scalar('SELECT id FROM saas_products WHERE slug=?', [$slug]);
    }

    /**
     * Register metadata only. This method never includes or executes PHP from a manifest.
     *
     * @param array<string,mixed> $manifest
     */
    public function registerModule(string $slug, string $name, string $version, array $manifest): int
    {
        $this->identity($slug, $name);
        $this->assertSemver($version);
        $manifest = $this->validateManifest($slug, $manifest);
        $current = Database::one('SELECT id,version,status FROM modules WHERE slug=?', [$slug]);
        if ($current && version_compare($version, (string) $current['version'], '<')) {
            throw new \DomainException('Module version cannot move backwards.');
        }
        if ($current && $version !== (string) $current['version']) {
            $this->assertModuleNotUsedByPublishedProducts((int) $current['id']);
        }
        $json = json_encode($manifest, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $checksum = hash('sha256', $this->canonicalJson($manifest));
        $pdo = Database::pdo();

        $pdo->beginTransaction();
        try {
            Database::run(
                "INSERT INTO modules(slug,name,version,status,manifest_json) VALUES(?,?,?,'development',?)
                 ON DUPLICATE KEY UPDATE name=VALUES(name),version=VALUES(version),manifest_json=VALUES(manifest_json)",
                [$slug, $name, $version, $json]
            );
            $moduleId = (int) Database::scalar('SELECT id FROM modules WHERE slug=?', [$slug]);
            $newVersionStatus = $current && $current['status'] === 'disabled' ? 'disabled' : 'development';
            if ($current && $version !== (string) $current['version']) {
                Database::run('UPDATE modules SET status=? WHERE id=?', [$newVersionStatus, $moduleId]);
            }

            $existingVersion = Database::one(
                'SELECT id,manifest_checksum FROM module_versions WHERE module_id=? AND version=? FOR UPDATE',
                [$moduleId, $version]
            );
            if ($existingVersion && !hash_equals((string) $existingVersion['manifest_checksum'], $checksum)) {
                $storedManifestJson = (string) Database::scalar(
                    'SELECT manifest_json FROM module_versions WHERE id=?',
                    [(int) $existingVersion['id']]
                );
                $storedManifest = json_decode($storedManifestJson, true, 512, JSON_THROW_ON_ERROR);
                if ($this->canonicalJson($storedManifest) !== $this->canonicalJson($manifest)) {
                    throw new \DomainException('Module version metadata is immutable; increment the version.');
                }
            }
            if (!$existingVersion) {
                Database::run(
                    'INSERT INTO module_versions(module_id,version,core_constraint,manifest_json,manifest_checksum,status)
                     VALUES(?,?,?,?,?,?)',
                    [$moduleId, $version, $manifest['core_constraint'], $json, $checksum, $newVersionStatus]
                );
            }
            $versionId = (int) Database::scalar(
                'SELECT id FROM module_versions WHERE module_id=? AND version=?',
                [$moduleId, $version]
            );

            if (!$existingVersion) {
                foreach ($manifest['dependencies'] as $dependency) {
                $dependencyId = Database::scalar('SELECT id FROM modules WHERE slug=?', [$dependency['module']]);
                if (!$dependencyId) {
                    throw new \DomainException('Unknown module dependency: ' . $dependency['module']);
                }
                if ((int) $dependencyId === $moduleId) {
                    throw new \InvalidArgumentException('A module cannot depend on itself.');
                }
                Database::run(
                    'INSERT INTO module_dependencies(module_version_id,dependency_module_id,version_constraint,dependency_type) VALUES(?,?,?,?)',
                    [$versionId, (int) $dependencyId, $dependency['constraint'], $dependency['type']]
                );
                }
            }

            foreach ($manifest['permissions'] as $permission) {
                Database::run('INSERT IGNORE INTO permissions(slug,name) VALUES(?,?)', [$permission, $permission]);
            }
            foreach ($manifest['entitlements'] as $feature) {
                Database::run(
                    "INSERT IGNORE INTO features(feature_key,name,value_type) VALUES(?,?,'boolean')",
                    [$feature, $feature]
                );
                if (Database::scalar('SELECT value_type FROM features WHERE feature_key=?', [$feature]) !== 'boolean') {
                    throw new \InvalidArgumentException('Module activation entitlements must be boolean features.');
                }
            }
            Database::run('DELETE FROM module_permissions WHERE module_id=?', [$moduleId]);
            foreach ($manifest['permissions'] as $permission) {
                $permissionId = (int) Database::scalar('SELECT id FROM permissions WHERE slug=?', [$permission]);
                Database::run('INSERT INTO module_permissions(module_id,permission_id) VALUES(?,?)', [$moduleId, $permissionId]);
            }
            Database::run('DELETE FROM module_entitlements WHERE module_id=?', [$moduleId]);
            foreach ($manifest['entitlements'] as $feature) {
                Database::run('INSERT INTO module_entitlements(module_id,feature_key,is_required) VALUES(?,?,1)', [$moduleId, $feature]);
            }

            Database::run('DELETE FROM module_capabilities WHERE module_id=?', [$moduleId]);
            foreach ($manifest['capabilities'] as $capability) {
                $industryId = (int) Database::scalar('SELECT id FROM industries WHERE slug=?', [$capability['industry']]);
                if ($industryId < 1) {
                    throw new \DomainException('Unknown capability industry: ' . $capability['industry']);
                }
                $capabilityId = (int) Database::scalar(
                    'SELECT id FROM industry_capabilities WHERE industry_id=? AND capability_key=?',
                    [$industryId, $capability['key']]
                );
                if ($capabilityId < 1) {
                    throw new \DomainException('Unknown industry capability: ' . $capability['key']);
                }
                Database::run(
                    'INSERT INTO module_capabilities(module_id,capability_id,capability_mode) VALUES(?,?,?)',
                    [$moduleId, $capabilityId, $capability['mode']]
                );
            }

            foreach ($manifest['industries'] as $industrySlug) {
                $industryId = (int) Database::scalar('SELECT id FROM industries WHERE slug=?', [$industrySlug]);
                if ($industryId < 1) {
                    throw new \DomainException('Unknown supported industry: ' . $industrySlug);
                }
                if ($manifest['type'] === 'industry') {
                    Database::run(
                        "INSERT INTO industry_modules(industry_id,module_id,requirement,enabled_by_default)
                         VALUES(?,?, 'optional',0)
                         ON DUPLICATE KEY UPDATE module_id=VALUES(module_id)",
                        [$industryId, $moduleId]
                    );
                }
            }

            $pdo->commit();

            return $moduleId;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public function attachModule(
        int $productId,
        int $moduleId,
        bool $required = false,
        string $versionConstraint = '*',
        bool $enabled = true,
        ?array $config = null
    ): void {
        $this->assertConstraint($versionConstraint);
        $product = Database::one('SELECT industry_id,status FROM saas_products WHERE id=?', [$productId]);
        $module = Database::one('SELECT slug,manifest_json,status FROM modules WHERE id=?', [$moduleId]);
        if (!$product || !$module) {
            throw new \DomainException('Product or module not found.');
        }
        if ($module['status'] === 'disabled') {
            throw new \DomainException('Disabled modules cannot be attached.');
        }
        $manifest = json_decode((string) $module['manifest_json'], true, 512, JSON_THROW_ON_ERROR);
        $industrySchemaJson = Database::scalar(
            'SELECT config_schema_json FROM industry_modules WHERE industry_id=? AND module_id=?',
            [(int) $product['industry_id'], $moduleId]
        );
        $settingsSchema = $industrySchemaJson
            ? json_decode((string) $industrySchemaJson, true, 512, JSON_THROW_ON_ERROR)
            : ($manifest['settings_schema'] ?? []);
        $configJson = $this->encodeModuleConfig($config, $settingsSchema);
        if (($manifest['type'] ?? 'shared') === 'industry') {
            $industrySlug = (string) Database::scalar('SELECT slug FROM industries WHERE id=?', [(int) $product['industry_id']]);
            if (!in_array($industrySlug, $manifest['industries'] ?? [], true)) {
                throw new \DomainException('Industry module is not compatible with this product industry.');
            }
        }

        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            Database::run(
                'INSERT INTO product_modules(product_id,module_id,is_required,version_constraint,is_enabled,config_json)
                 VALUES(?,?,?,?,?,?)
                 ON DUPLICATE KEY UPDATE is_required=VALUES(is_required),version_constraint=VALUES(version_constraint),
                    is_enabled=VALUES(is_enabled),config_json=VALUES(config_json)',
                [
                    $productId,
                    $moduleId,
                    $required ? 1 : 0,
                    $versionConstraint,
                    $enabled ? 1 : 0,
                    $configJson,
                ]
            );
            if ($product['status'] === 'published') {
                $composition = $this->validateProductComposition($productId);
                if (!$composition['valid']) {
                    throw new \DomainException('Cannot change a published product to an invalid module composition: ' . implode('; ', $composition['errors']));
                }
                foreach ($composition['modules'] as $resolvedModule) {
                    if ($resolvedModule['status'] !== 'published') {
                        throw new \DomainException('Published products can only use published modules.');
                    }
                }
            }
            $pdo->commit();
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $error;
        }
    }

    public function detachModule(int $productId, int $moduleId): void
    {
        $product = Database::one('SELECT status,industry_id FROM saas_products WHERE id=?', [$productId]);
        $module = Database::one('SELECT id FROM modules WHERE id=?', [$moduleId]);
        if (!$product || !$module) {
            throw new \DomainException('Product or module not found.');
        }
        $assignment = Database::one(
            'SELECT is_required FROM product_modules WHERE product_id=? AND module_id=?',
            [$productId, $moduleId]
        );
        if (!$assignment) {
            throw new \DomainException('Module is not directly attached to this product.');
        }
        if ((int) $assignment['is_required'] === 1) {
            throw new \DomainException('Required product modules cannot be detached.');
        }
        $industryAssignment = Database::one(
            'SELECT requirement,enabled_by_default FROM industry_modules WHERE industry_id=? AND module_id=?',
            [(int) $product['industry_id'], $moduleId]
        );
        if ($industryAssignment && $industryAssignment['requirement'] === 'required') {
            throw new \DomainException('Required industry modules cannot be detached.');
        }

        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            if ($industryAssignment && (int) $industryAssignment['enabled_by_default'] === 1) {
                Database::run(
                    'UPDATE product_modules SET is_enabled=0 WHERE product_id=? AND module_id=?',
                    [$productId, $moduleId]
                );
            } else {
                Database::run('DELETE FROM product_modules WHERE product_id=? AND module_id=?', [$productId, $moduleId]);
            }
            if ($product['status'] === 'published') {
                $composition = $this->validateProductComposition($productId);
                if (!$composition['valid']) {
                    throw new \DomainException('Cannot detach this module from a published product: ' . implode('; ', $composition['errors']));
                }
            }
            $pdo->commit();
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $error;
        }
    }

    public function validateProductModuleConfig(int $productId, int $moduleId, array $config): string
    {
        $product = Database::one('SELECT industry_id FROM saas_products WHERE id=?', [$productId]);
        $module = Database::one('SELECT manifest_json FROM modules WHERE id=?', [$moduleId]);
        if (!$product || !$module) {
            throw new \DomainException('Product or module not found.');
        }
        $manifest = json_decode((string) $module['manifest_json'], true, 512, JSON_THROW_ON_ERROR);
        $industrySchemaJson = Database::scalar(
            'SELECT config_schema_json FROM industry_modules WHERE industry_id=? AND module_id=?',
            [(int) $product['industry_id'], $moduleId]
        );
        $schema = $industrySchemaJson
            ? json_decode((string) $industrySchemaJson, true, 512, JSON_THROW_ON_ERROR)
            : ($manifest['settings_schema'] ?? []);

        return $this->encodeModuleConfig($config, $schema) ?? '{}';
    }

    public function registerIndustryModule(
        int $industryId,
        int $moduleId,
        string $requirement = 'optional',
        bool $enabledByDefault = false,
        ?array $configSchema = null
    ): void {
        if (!in_array($requirement, ['required', 'recommended', 'optional'], true)) {
            throw new \InvalidArgumentException('Invalid industry module requirement.');
        }
        if ($configSchema !== null) {
            $this->validateSettingsSchema($configSchema);
        }
        $module = Database::one('SELECT status,manifest_json FROM modules WHERE id=?', [$moduleId]);
        if (!$module || !Database::scalar('SELECT id FROM industries WHERE id=?', [$industryId])) {
            throw new \DomainException('Industry or module not found.');
        }
        if ($module['status'] === 'disabled') {
            throw new \DomainException('Disabled modules cannot be assigned to an industry.');
        }
        $manifest = json_decode((string) $module['manifest_json'], true, 512, JSON_THROW_ON_ERROR);
        $industrySlug = (string) Database::scalar('SELECT slug FROM industries WHERE id=?', [$industryId]);
        if (($manifest['type'] ?? 'shared') === 'industry' && !in_array($industrySlug, $manifest['industries'] ?? [], true)) {
            throw new \DomainException('Module manifest does not support this industry.');
        }

        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            Database::run(
                'INSERT INTO industry_modules(industry_id,module_id,requirement,enabled_by_default,config_schema_json)
                 VALUES(?,?,?,?,?)
                 ON DUPLICATE KEY UPDATE requirement=VALUES(requirement),enabled_by_default=VALUES(enabled_by_default),
                    config_schema_json=VALUES(config_schema_json)',
                [
                    $industryId,
                    $moduleId,
                    $requirement,
                    $enabledByDefault ? 1 : 0,
                    $configSchema === null ? null : json_encode((object) $configSchema, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                ]
            );

            foreach (Database::all("SELECT id FROM saas_products WHERE industry_id=? AND status='published'", [$industryId]) as $product) {
                $composition = $this->validateProductComposition((int) $product['id']);
                if (!$composition['valid']) {
                    throw new \DomainException('Industry module change would invalidate a published product: ' . implode('; ', $composition['errors']));
                }
                foreach ($composition['modules'] as $resolvedModule) {
                    if ($resolvedModule['status'] !== 'published') {
                        throw new \DomainException('Published products can only use published modules.');
                    }
                }
            }
            $pdo->commit();
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $error;
        }
    }

    public function syncIndustryCapabilities(int $industryId, array $capabilities): void
    {
        if (!Database::scalar('SELECT id FROM industries WHERE id=?', [$industryId])) {
            throw new \DomainException('Industry not found.');
        }
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            foreach ($capabilities as $key => $status) {
                if (!is_string($key) || !preg_match('/^[a-z][a-z0-9._-]{2,119}$/', $key)
                    || !in_array($status, ['planned', 'available', 'deprecated'], true)) {
                    throw new \InvalidArgumentException('Invalid industry capability map.');
                }
                $capabilityId = (int) Database::scalar(
                    'SELECT id FROM industry_capabilities WHERE industry_id=? AND capability_key=?',
                    [$industryId, $key]
                );
                if ($capabilityId < 1) {
                    throw new \DomainException('Unknown capability key: ' . $key);
                }
                if ($status === 'available') {
                    $providers = (int) Database::scalar(
                        "SELECT COUNT(*) FROM module_capabilities mc
                         JOIN modules m ON m.id=mc.module_id
                         WHERE mc.capability_id=? AND mc.capability_mode IN ('provides','extends')
                           AND m.status='published'",
                        [$capabilityId]
                    );
                    if ($providers < 1) {
                        throw new \DomainException('Capability cannot be marked available without a published provider module.');
                    }
                }
                Database::run(
                    'UPDATE industry_capabilities SET delivery_status=? WHERE industry_id=? AND capability_key=?',
                    [$status, $industryId, $key]
                );
            }
            $pdo->commit();
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $error;
        }
    }

    public function bindCapabilityEntitlement(int $industryId, string $capabilityKey, string $featureKey): void
    {
        if (!Database::scalar('SELECT id FROM features WHERE feature_key=?', [$featureKey])) {
            throw new \DomainException('Entitlement feature not found.');
        }
        $updated = Database::run(
            'UPDATE industry_capabilities SET entitlement_key=? WHERE industry_id=? AND capability_key=?',
            [$featureKey, $industryId, $capabilityKey]
        );
        if ($updated->rowCount() < 1 && !Database::scalar(
            'SELECT id FROM industry_capabilities WHERE industry_id=? AND capability_key=? AND entitlement_key=?',
            [$industryId, $capabilityKey, $featureKey]
        )) {
            throw new \DomainException('Industry capability not found.');
        }
    }

    public function setStatus(string $entity, int $id, string $status): void
    {
        $tables = ['industries' => 'industries', 'products' => 'saas_products', 'modules' => 'modules'];
        if (!in_array($status, self::STATES, true) || !isset($tables[$entity])) {
            throw new \InvalidArgumentException('Invalid registry state.');
        }
        $table = $tables[$entity];
        if (!Database::scalar('SELECT id FROM ' . $table . ' WHERE id=?', [$id])) {
            throw new \DomainException('Registry entity not found.');
        }

        if ($entity === 'modules' && $status !== 'published') {
            $this->assertModuleNotUsedByPublishedProducts($id);
        }
        if ($entity === 'industries' && $status !== 'published') {
            if (Database::scalar("SELECT COUNT(*) FROM saas_products WHERE industry_id=? AND status='published'", [$id]) > 0) {
                throw new \DomainException('An industry with published products cannot be moved out of published state.');
            }
        }
        if ($entity === 'modules' && $status === 'published') {
            $this->assertModulePublishable($id);
        }
        if ($entity === 'products' && $status === 'published') {
            $composition = $this->validateProductComposition($id);
            if (!$composition['valid']) {
                throw new \DomainException('Product module composition is invalid: ' . implode('; ', $composition['errors']));
            }
            $industryStatus = (string) Database::scalar(
                'SELECT i.status FROM saas_products p JOIN industries i ON i.id=p.industry_id WHERE p.id=?',
                [$id]
            );
            if ($industryStatus !== 'published') {
                throw new \DomainException('Industry must be published before its product.');
            }
            foreach ($composition['modules'] as $module) {
                if ($module['status'] !== 'published') {
                    throw new \DomainException('Every resolved module must be published before the product.');
                }
            }
        }

        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            Database::run('UPDATE ' . $table . ' SET status=? WHERE id=?', [$status, $id]);
            if ($entity === 'modules') {
                if ($status === 'disabled') {
                    Database::run('UPDATE module_versions SET status=? WHERE module_id=?', [$status, $id]);
                } else {
                    $currentVersion = (string) Database::scalar('SELECT version FROM modules WHERE id=?', [$id]);
                    Database::run(
                        'UPDATE module_versions SET status=? WHERE module_id=? AND version=?',
                        [$status, $id, $currentVersion]
                    );
                }
            }
            $pdo->commit();
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $error;
        }
    }

    /** @return array<int,array<string,mixed>> */
    public function validateProductComposition(int $productId): array
    {
        $product = Database::one(
            'SELECT p.id,p.slug,p.status,i.id AS industry_id,i.slug AS industry_slug,i.status AS industry_status
             FROM saas_products p JOIN industries i ON i.id=p.industry_id WHERE p.id=?',
            [$productId]
        );
        if (!$product) {
            throw new \DomainException('Product not found.');
        }

        $selected = [];
        $disabledProductModules = [];
        foreach (Database::all(
            'SELECT pm.module_id,pm.is_required,pm.is_enabled,pm.version_constraint,m.slug,m.version,m.status,m.manifest_json
             FROM product_modules pm JOIN modules m ON m.id=pm.module_id
             WHERE pm.product_id=?',
            [$productId]
        ) as $row) {
            if ((int) $row['is_enabled'] === 1) {
                $selected[(int) $row['module_id']] = $row;
            } else {
                $disabledProductModules[(int) $row['module_id']] = $row;
            }
        }

        $errors = [];
        foreach (Database::all(
            "SELECT im.module_id,im.requirement,m.slug,m.version,m.status,m.manifest_json
             FROM industry_modules im JOIN modules m ON m.id=im.module_id
             WHERE im.industry_id=? AND (im.requirement='required' OR im.enabled_by_default=1)",
            [(int) $product['industry_id']]
        ) as $row) {
            $moduleId = (int) $row['module_id'];
            if (isset($disabledProductModules[$moduleId]) && $row['requirement'] !== 'required') {
                continue;
            }
            if (isset($disabledProductModules[$moduleId]) && $row['requirement'] === 'required') {
                $errors[] = 'A required industry module is disabled by product configuration.';
            }
            if (isset($selected[$moduleId])) {
                $selected[$moduleId]['is_required'] = ((int) $selected[$moduleId]['is_required'] === 1 || $row['requirement'] === 'required') ? 1 : 0;
            } else {
                $selected[$moduleId] = $row + [
                    'is_required' => $row['requirement'] === 'required' ? 1 : 0,
                    'version_constraint' => '*',
                ];
            }
        }

        if ($selected === []) {
            $errors[] = 'Product must include at least one enabled module.';
        }
        $disabledRequired = (int) Database::scalar(
            'SELECT COUNT(*) FROM product_modules WHERE product_id=? AND is_required=1 AND is_enabled=0',
            [$productId]
        );
        if ($disabledRequired > 0) {
            $errors[] = 'A required product module is disabled.';
        }
        $resolved = [];
        $visiting = [];
        $visit = function (int $moduleId, ?string $constraint = '*') use (&$visit, &$selected, &$errors, &$resolved, &$visiting, $product): void {
            if (isset($resolved[$moduleId])) {
                if ($constraint !== null && !$this->versionSatisfies((string) $resolved[$moduleId]['version'], $constraint)) {
                    $errors[] = 'Conflicting version constraints for module ' . $resolved[$moduleId]['slug'];
                }
                return;
            }
            if (isset($visiting[$moduleId])) {
                $errors[] = 'Circular module dependency detected.';
                return;
            }
            $row = $selected[$moduleId] ?? Database::one(
                'SELECT id AS module_id,slug,version,status,manifest_json FROM modules WHERE id=?',
                [$moduleId]
            );
            if (!$row) {
                $errors[] = 'A required module is missing.';
                return;
            }
            if ($row['status'] === 'disabled') {
                $errors[] = 'Disabled module cannot be activated: ' . $row['slug'];
                return;
            }
            if ($product['status'] === 'published' && $row['status'] !== 'published') {
                $errors[] = 'Published product depends on an unpublished module: ' . $row['slug'];
            }
            if ($constraint !== null && !$this->versionSatisfies((string) $row['version'], $constraint)) {
                $errors[] = 'Module version constraint is not satisfied: ' . $row['slug'];
            }
            $manifest = json_decode((string) $row['manifest_json'], true, 512, JSON_THROW_ON_ERROR);
            if (($manifest['type'] ?? 'shared') === 'industry'
                && !in_array((string) $product['industry_slug'], $manifest['industries'] ?? [], true)) {
                $errors[] = 'Industry module is incompatible with product industry: ' . $row['slug'];
            }
            if (!$this->versionSatisfies(self::CORE_VERSION, (string) ($manifest['core_constraint'] ?? '*'))) {
                $errors[] = 'Module is incompatible with the SaaS Core version: ' . $row['slug'];
            }

            $visiting[$moduleId] = true;
            $versionId = (int) Database::scalar(
                'SELECT id FROM module_versions WHERE module_id=? AND version=?',
                [$moduleId, (string) $row['version']]
            );
            if ($versionId < 1) {
                $errors[] = 'Module version snapshot is missing: ' . $row['slug'];
            } else {
                foreach (Database::all(
                    'SELECT md.dependency_module_id,md.version_constraint,md.dependency_type,m.slug,m.version
                     FROM module_dependencies md JOIN modules m ON m.id=md.dependency_module_id
                     WHERE md.module_version_id=?',
                    [$versionId]
                ) as $dependency) {
                    if ($dependency['dependency_type'] === 'conflicts') {
                        if (isset($selected[(int) $dependency['dependency_module_id']])
                            || isset($resolved[(int) $dependency['dependency_module_id']])
                            || isset($visiting[(int) $dependency['dependency_module_id']])) {
                            $errors[] = 'Conflicting modules: ' . $row['slug'] . ' and ' . $dependency['slug'];
                        }
                        continue;
                    }
                    if ($dependency['dependency_type'] === 'optional') {
                        continue;
                    }
                    $visit((int) $dependency['dependency_module_id'], (string) $dependency['version_constraint']);
                }
            }
            unset($visiting[$moduleId]);
            $resolved[$moduleId] = $row;
        };

        foreach ($selected as $moduleId => $row) {
            $visit((int) $moduleId, (string) ($row['version_constraint'] ?? '*'));
        }

        foreach ($selected as $moduleId => $row) {
            if (($row['is_required'] ?? 0) && !isset($resolved[$moduleId])) {
                $errors[] = 'A required product module could not be resolved: ' . $row['slug'];
            }
        }

        return [
            'valid' => $errors === [],
            'product' => $product,
            'modules' => array_values($resolved),
            'errors' => array_values(array_unique($errors)),
        ];
    }

    /** @return array<string,mixed> */
    private function validateManifest(string $slug, array $manifest): array
    {
        $unknown = array_diff(array_keys($manifest), self::MANIFEST_KEYS);
        if ($unknown) {
            throw new \InvalidArgumentException('Manifest contains unsupported keys: ' . implode(', ', $unknown));
        }
        $schemaVersion = $manifest['schema_version'] ?? 1;
        if ($schemaVersion !== 1) {
            throw new \InvalidArgumentException('Unsupported module manifest schema version.');
        }
        $type = $manifest['type'] ?? 'shared';
        if (!in_array($type, ['shared', 'industry'], true)) {
            throw new \InvalidArgumentException('Module type must be shared or industry.');
        }
        $coreConstraint = $manifest['core_constraint'] ?? '*';
        if (!is_string($coreConstraint)) {
            throw new \InvalidArgumentException('Core constraint must be a string.');
        }
        $this->assertConstraint($coreConstraint);

        $lists = ['industries', 'permissions', 'entitlements', 'routes', 'pages', 'widgets', 'events'];
        foreach ($lists as $key) {
            $value = $manifest[$key] ?? [];
            if (!is_array($value) || !array_is_list($value)) {
                throw new \InvalidArgumentException('Manifest field must be a list: ' . $key);
            }
            foreach ($value as $entry) {
                if (!is_string($entry) || $entry === '' || strlen($entry) > 190) {
                    throw new \InvalidArgumentException('Invalid manifest entry in ' . $key);
                }
                if (in_array($key, ['routes', 'pages', 'widgets', 'events'], true)
                    && !preg_match('/^[a-z][a-z0-9._:-]{1,189}$/', $entry)) {
                    throw new \InvalidArgumentException('Invalid registry reference in ' . $key);
                }
                if (in_array($key, ['routes', 'pages', 'widgets', 'events'], true)
                    && !preg_match('/^[a-z][a-z0-9._:-]{1,189}$/', $entry)) {
                    throw new \InvalidArgumentException('Invalid registry reference in ' . $key);
                }
            }
            $manifest[$key] = array_values(array_unique($value));
        }

        foreach ($manifest['permissions'] as $permission) {
            if (!preg_match('/^[a-z][a-z0-9._-]{2,119}$/', $permission)) {
                throw new \InvalidArgumentException('Invalid permission identifier.');
            }
        }
        foreach ($manifest['entitlements'] as $feature) {
            if (!preg_match('/^[a-z][a-z0-9._-]{2,119}$/', $feature)) {
                throw new \InvalidArgumentException('Invalid entitlement identifier.');
            }
        }
        foreach ($manifest['industries'] as $industry) {
            if (!preg_match('/^[a-z][a-z0-9-]{1,78}[a-z0-9]$/', $industry)) {
                throw new \InvalidArgumentException('Invalid industry identifier.');
            }
        }

        $dependencies = $manifest['dependencies'] ?? [];
        if (!is_array($dependencies) || !array_is_list($dependencies)) {
            throw new \InvalidArgumentException('Manifest dependencies must be a list.');
        }
        $normalizedDependencies = [];
        foreach ($dependencies as $dependency) {
            if (!is_array($dependency) || !isset($dependency['module'])) {
                throw new \InvalidArgumentException('Invalid module dependency declaration.');
            }
            if (array_diff(array_keys($dependency), ['module', 'constraint', 'type'])
                || !is_string($dependency['module'])) {
                throw new \InvalidArgumentException('Unsupported dependency declaration fields.');
            }
            $dependencySlug = $dependency['module'];
            if (!preg_match('/^[a-z][a-z0-9-]{1,98}[a-z0-9]$/', $dependencySlug)) {
                throw new \InvalidArgumentException('Invalid dependency module identifier.');
            }
            $constraint = (string) ($dependency['constraint'] ?? '*');
            $this->assertConstraint($constraint);
            $dependencyType = (string) ($dependency['type'] ?? 'required');
            if (!in_array($dependencyType, ['required', 'optional', 'conflicts'], true)) {
                throw new \InvalidArgumentException('Invalid dependency type.');
            }
            $normalizedDependencies[] = [
                'module' => $dependencySlug,
                'constraint' => $constraint,
                'type' => $dependencyType,
            ];
        }

        $capabilities = $manifest['capabilities'] ?? [];
        if (!is_array($capabilities) || !array_is_list($capabilities)) {
            throw new \InvalidArgumentException('Manifest capabilities must be a list.');
        }
        $normalizedCapabilities = [];
        foreach ($capabilities as $capability) {
            if (!is_array($capability) || !isset($capability['industry'], $capability['key'])
                || !preg_match('/^[a-z][a-z0-9-]{1,78}[a-z0-9]$/', (string) $capability['industry'])
                || !preg_match('/^[a-z][a-z0-9._-]{2,119}$/', (string) $capability['key'])) {
                throw new \InvalidArgumentException('Invalid module capability declaration.');
            }
            if (array_diff(array_keys($capability), ['industry', 'key', 'mode'])) {
                throw new \InvalidArgumentException('Unsupported capability declaration fields.');
            }
            $mode = (string) ($capability['mode'] ?? 'provides');
            if (!in_array($mode, ['provides', 'extends', 'requires'], true)) {
                throw new \InvalidArgumentException('Invalid capability mode.');
            }
            $normalizedCapabilities[] = [
                'industry' => (string) $capability['industry'],
                'key' => (string) $capability['key'],
                'mode' => $mode,
            ];
        }

        $data = $manifest['data'] ?? [];
        if (!is_array($data) || ($data !== [] && array_is_list($data))) {
            throw new \InvalidArgumentException('Manifest data metadata must be an object.');
        }
        $dataKeys = array_diff(array_keys($data), ['tables', 'tenant_scoped', 'branch_scoped', 'sensitive']);
        if ($dataKeys) {
            throw new \InvalidArgumentException('Unsupported module data metadata.');
        }
        if (isset($data['tables']) && (!is_array($data['tables']) || !array_is_list($data['tables']))) {
            throw new \InvalidArgumentException('Module data tables must be a list.');
        }
        foreach (['tenant_scoped', 'branch_scoped', 'sensitive'] as $flag) {
            if (isset($data[$flag]) && !is_bool($data[$flag])) {
                throw new \InvalidArgumentException('Module data flags must be boolean.');
            }
        }
        foreach (($data['tables'] ?? []) as $table) {
            if (!is_string($table) || !preg_match('/^[a-z][a-z0-9_]{1,63}$/', $table)) {
                throw new \InvalidArgumentException('Invalid module-owned table name.');
            }
        }
        foreach (['tenant_scoped', 'branch_scoped', 'sensitive'] as $flag) {
            if (isset($data[$flag]) && !is_bool($data[$flag])) {
                throw new \InvalidArgumentException('Module data flags must be boolean.');
            }
        }
        foreach (($data['tables'] ?? []) as $table) {
            if (!is_string($table) || !preg_match('/^[a-z][a-z0-9_]{1,63}$/', $table)) {
                throw new \InvalidArgumentException('Invalid module-owned table name.');
            }
        }
        if (isset($manifest['settings_schema']) && (!is_array($manifest['settings_schema']) || ($manifest['settings_schema'] !== [] && array_is_list($manifest['settings_schema'])))) {
            throw new \InvalidArgumentException('Settings schema must be a JSON object.');
        }

        if (isset($manifest['settings_schema'])) {
            $this->validateSettingsSchema($manifest['settings_schema']);
        }
        if ($type === 'industry' && $manifest['industries'] === []) {
            throw new \InvalidArgumentException('Industry modules must declare at least one supported industry.');
        }
        foreach ($normalizedCapabilities as $capability) {
            if (!in_array($capability['industry'], $manifest['industries'], true)) {
                throw new \InvalidArgumentException('Module capability industry must be listed in industries.');
            }
        }
        if ($data === []) {
            $data = ['tables' => []];
        }
        $manifest['schema_version'] = 1;
        $manifest['type'] = $type;
        $manifest['core_constraint'] = $coreConstraint;
        $manifest['dependencies'] = $normalizedDependencies;
        $manifest['capabilities'] = $normalizedCapabilities;
        $manifest['data'] = $data;

        return $manifest;
    }

    /**
     * A module cannot be published until its complete required dependency
     * graph is acyclic, Core-compatible, version-compatible and published.
     */
    private function assertModulePublishable(int $moduleId): void
    {
        $visiting = [];
        $visited = [];
        $visit = function (int $currentId, bool $root = false) use (&$visit, &$visiting, &$visited): void {
            if (isset($visiting[$currentId])) {
                throw new \DomainException('Circular required module dependency detected.');
            }
            if (isset($visited[$currentId])) {
                return;
            }

            $module = Database::one(
                'SELECT id,slug,version,status,manifest_json FROM modules WHERE id=?',
                [$currentId]
            );
            if (!$module) {
                throw new \DomainException('Required module dependency does not exist.');
            }
            $manifest = json_decode((string) $module['manifest_json'], true, 512, JSON_THROW_ON_ERROR);
            if (!$this->versionSatisfies(self::CORE_VERSION, (string) ($manifest['core_constraint'] ?? '*'))) {
                throw new \DomainException('Module is incompatible with the current SaaS Core version: ' . $module['slug']);
            }

            $versionId = (int) Database::scalar(
                'SELECT id FROM module_versions WHERE module_id=? AND version=?',
                [$currentId, (string) $module['version']]
            );
            if ($versionId < 1) {
                throw new \DomainException('Module version snapshot is missing: ' . $module['slug']);
            }

            $visiting[$currentId] = true;
            foreach (Database::all(
                "SELECT dependency_module_id,version_constraint
                 FROM module_dependencies
                 WHERE module_version_id=? AND dependency_type='required'",
                [$versionId]
            ) as $dependency) {
                $dependencyId = (int) $dependency['dependency_module_id'];
                $dependencyModule = Database::one(
                    'SELECT slug,version,status FROM modules WHERE id=?',
                    [$dependencyId]
                );
                if (!$dependencyModule) {
                    throw new \DomainException('Required module dependency does not exist.');
                }
                if (!$this->versionSatisfies(
                    (string) $dependencyModule['version'],
                    (string) $dependency['version_constraint']
                )) {
                    throw new \DomainException('Required module dependency version is incompatible: ' . $dependencyModule['slug']);
                }

                $visit($dependencyId);
                if ($dependencyModule['status'] !== 'published') {
                    throw new \DomainException('Required module dependency must be published first: ' . $dependencyModule['slug']);
                }
            }
            unset($visiting[$currentId]);
            $visited[$currentId] = true;

            if (!$root && $module['status'] !== 'published') {
                throw new \DomainException('Required module dependency must be published first: ' . $module['slug']);
            }
        };

        $visit($moduleId, true);
    }

    private function assertModuleNotUsedByPublishedProducts(int $moduleId): void
    {
        foreach (Database::all("SELECT id FROM saas_products WHERE status='published'") as $product) {
            $composition = $this->validateProductComposition((int) $product['id']);
            foreach ($composition['modules'] as $module) {
                if ((int) $module['module_id'] === $moduleId) {
                    throw new \DomainException(
                        'A module used by a published product cannot be changed or disabled before that product enters maintenance.'
                    );
                }
            }
        }
    }

    private function canonicalJson(array $value): string
    {
        $normalize = static function (mixed $item) use (&$normalize): mixed {
            if (!is_array($item)) {
                return $item;
            }
            if (array_is_list($item)) {
                return array_map($normalize, $item);
            }
            ksort($item, SORT_STRING);
            foreach ($item as $key => $child) {
                $item[$key] = $normalize($child);
            }

            return $item;
        };

        return json_encode($normalize($value), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private function validateSettingsSchema(array $schema): void
    {
        if ($schema === []) {
            return;
        }
        $allowedSchemaKeys = ['type', 'properties', 'required', 'additionalProperties'];
        if (array_is_list($schema) || array_diff(array_keys($schema), $allowedSchemaKeys)
            || ($schema['type'] ?? 'object') !== 'object') {
            throw new \InvalidArgumentException('Settings schema must be a supported object schema.');
        }
        $properties = $schema['properties'] ?? [];
        if (!is_array($properties) || ($properties !== [] && array_is_list($properties))) {
            throw new \InvalidArgumentException('Settings schema properties must be an object.');
        }
        $required = $schema['required'] ?? [];
        if (!is_array($required) || !array_is_list($required)) {
            throw new \InvalidArgumentException('Settings schema required must be a list.');
        }
        foreach ($required as $key) {
            if (!is_string($key) || !array_key_exists($key, $properties)) {
                throw new \InvalidArgumentException('Required setting must be declared in properties.');
            }
        }
        foreach ($properties as $key => $definition) {
            if (!is_string($key) || !preg_match('/^[a-z][a-z0-9_]{0,63}$/', $key)
                || !is_array($definition) || array_is_list($definition)) {
                throw new \InvalidArgumentException('Invalid setting property definition.');
            }
            $allowedDefinitionKeys = ['type', 'enum', 'minimum', 'maximum', 'minLength', 'maxLength'];
            if (array_diff(array_keys($definition), $allowedDefinitionKeys)
                || !in_array($definition['type'] ?? null, ['string', 'integer', 'number', 'boolean', 'array', 'object'], true)) {
                throw new \InvalidArgumentException('Unsupported setting property schema.');
            }
            if (isset($definition['enum']) && (!is_array($definition['enum']) || !array_is_list($definition['enum']))) {
                throw new \InvalidArgumentException('Setting enum must be a list.');
            }
        }
        if (isset($schema['additionalProperties']) && !is_bool($schema['additionalProperties'])) {
            throw new \InvalidArgumentException('additionalProperties must be boolean.');
        }
    }

    private function encodeModuleConfig(?array $config, array $schema): ?string
    {
        if ($config === null) {
            return null;
        }
        if ($config !== [] && array_is_list($config)) {
            throw new \InvalidArgumentException('Module config must be a JSON object.');
        }
        $this->validateSettingsSchema($schema);
        $properties = $schema['properties'] ?? [];
        foreach (($schema['required'] ?? []) as $key) {
            if (!array_key_exists($key, $config)) {
                throw new \InvalidArgumentException('Missing required module setting: ' . $key);
            }
        }
        foreach ($config as $key => $value) {
            if (!isset($properties[$key])) {
                if (($schema['additionalProperties'] ?? false) !== true) {
                    throw new \InvalidArgumentException('Unknown module setting: ' . $key);
                }
                continue;
            }
            $definition = $properties[$key];
            $valid = match ($definition['type']) {
                'string' => is_string($value),
                'integer' => is_int($value),
                'number' => is_int($value) || is_float($value),
                'boolean' => is_bool($value),
                'array' => is_array($value) && array_is_list($value),
                'object' => is_array($value) && ($value === [] || !array_is_list($value)),
                default => false,
            };
            if (!$valid) {
                throw new \InvalidArgumentException('Invalid type for module setting: ' . $key);
            }
            if (isset($definition['enum']) && !in_array($value, $definition['enum'], true)) {
                throw new \InvalidArgumentException('Invalid enum value for module setting: ' . $key);
            }
            if ((is_int($value) || is_float($value)) && isset($definition['minimum']) && $value < $definition['minimum']) {
                throw new \InvalidArgumentException('Module setting is below minimum: ' . $key);
            }
            if ((is_int($value) || is_float($value)) && isset($definition['maximum']) && $value > $definition['maximum']) {
                throw new \InvalidArgumentException('Module setting exceeds maximum: ' . $key);
            }
            if (is_string($value) && isset($definition['minLength']) && mb_strlen($value) < $definition['minLength']) {
                throw new \InvalidArgumentException('Module setting is shorter than minimum: ' . $key);
            }
            if (is_string($value) && isset($definition['maxLength']) && mb_strlen($value) > $definition['maxLength']) {
                throw new \InvalidArgumentException('Module setting exceeds maximum length: ' . $key);
            }
        }
        $json = json_encode((object) $config, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        if (strlen($json) > 16384) {
            throw new \InvalidArgumentException('Module config exceeds the 16 KB limit.');
        }

        return $json;
    }

    private function identity(string $slug, string $name): void
    {
        if (!preg_match('/^[a-z][a-z0-9-]{1,78}[a-z0-9]$/', $slug)
            || trim($name) === '' || mb_strlen($name) > 120) {
            throw new \InvalidArgumentException('Invalid registry identity.');
        }
    }

    private function assertSemver(string $version): void
    {
        if (!preg_match('/^(0|[1-9]\d*)\.(0|[1-9]\d*)\.(0|[1-9]\d*)$/', $version)) {
            throw new \InvalidArgumentException('Module version must be semantic x.y.z without prerelease tags.');
        }
    }

    private function assertConstraint(string $constraint): void
    {
        if ($constraint !== '*' && !preg_match('/^(?:\^|~|>=)?(0|[1-9]\d*)\.(0|[1-9]\d*)\.(0|[1-9]\d*)$/', $constraint)) {
            throw new \InvalidArgumentException('Unsupported version constraint. Use *, exact, ^x.y.z, ~x.y.z or >=x.y.z.');
        }
    }

    private function versionSatisfies(string $version, string $constraint): bool
    {
        $this->assertSemver($version);
        $this->assertConstraint($constraint);
        if ($constraint === '*') {
            return true;
        }
        if (str_starts_with($constraint, '>=')) {
            return version_compare($version, substr($constraint, 2), '>=');
        }
        if (str_starts_with($constraint, '^')) {
            $base = substr($constraint, 1);
            [$major, $minor] = array_map('intval', explode('.', $base));
            if ($major > 0) {
                return version_compare($version, $base, '>=') && version_compare($version, ($major + 1) . '.0.0', '<');
            }
            if ($minor > 0) {
                return version_compare($version, $base, '>=') && version_compare($version, '0.' . ($minor + 1) . '.0', '<');
            }
            return version_compare($version, $base, '>=') && version_compare($version, '0.0.' . ((int) explode('.', $base)[2] + 1), '<');
        }
        if (str_starts_with($constraint, '~')) {
            $base = substr($constraint, 1);
            [$major, $minor] = array_map('intval', array_slice(explode('.', $base), 0, 2));
            return version_compare($version, $base, '>=') && version_compare($version, $major . '.' . ($minor + 1) . '.0', '<');
        }

        return version_compare($version, $constraint, '==');
    }
}
