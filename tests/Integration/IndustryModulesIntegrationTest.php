<?php
declare(strict_types=1);

require dirname(__DIR__, 2) . '/app/bootstrap.php';

set_exception_handler(static function (Throwable $error): void {
    fwrite(STDERR, (string) $error . PHP_EOL);
    exit(1);
});

use App\Core\Database;
use App\Core\TenantContext;
use App\Services\ModuleAccessService;
use App\Services\PlanService;
use App\Services\RegistryService;
use App\Services\SubscriptionService;
use App\Services\TenantService;
use App\Services\TenantModuleSettingsService;

function phase3Assert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function phase3Expect(string $exception, callable $callback, string $message): void
{
    try {
        $callback();
    } catch (Throwable $error) {
        if ($error instanceof $exception) {
            return;
        }
        throw $error;
    }
    throw new RuntimeException($message);
}

$registry = new RegistryService();
$salonIndustryId = (int) Database::scalar("SELECT id FROM industries WHERE slug='salon'");
$salonProductId = (int) Database::scalar("SELECT id FROM saas_products WHERE slug='salon-management'");
$apparelProductId = (int) Database::scalar("SELECT id FROM saas_products WHERE slug='apparel-management'");
$ownerId = (int) Database::scalar("SELECT id FROM users WHERE email='owner@monochi.ir' LIMIT 1");
phase3Assert($salonIndustryId > 0 && $salonProductId > 0 && $apparelProductId > 0 && $ownerId > 0, 'Phase 3 seed fixtures are missing.');

$registry->registerModule('shared-calendar', 'Shared Calendar', '1.0.0', [
    'schema_version' => 1,
    'type' => 'shared',
    'core_constraint' => '^1.0.0',
    'permissions' => ['calendar.view'],
    'entitlements' => ['calendar.enabled'],
    'dependencies' => [],
    'industries' => [],
    'routes' => ['calendar.read'],
    'pages' => ['calendar.index'],
    'widgets' => ['calendar.upcoming'],
    'events' => ['calendar.event.created.v1'],
    'capabilities' => [],
    'data' => ['tables' => ['calendar_events'], 'tenant_scoped' => true, 'branch_scoped' => true],
]);

$registry->registerModule('pending-shared-dependency', 'Pending Shared Dependency', '1.0.0', [
    'type' => 'shared',
]);
$registry->registerModule('requires-pending-dependency', 'Requires Pending Dependency', '1.0.0', [
    'type' => 'shared',
    'dependencies' => [
        ['module' => 'pending-shared-dependency', 'constraint' => '*', 'type' => 'required'],
    ],
]);
$pendingModuleId = (int) Database::scalar("SELECT id FROM modules WHERE slug='requires-pending-dependency'");
phase3Expect(DomainException::class, static function () use ($registry, $pendingModuleId): void {
    $registry->setStatus('modules', $pendingModuleId, 'published');
}, 'A module cannot be published before its required dependency is published.');

$registry->registerModule('salon-basic-tools', 'Salon Basic Tools', '1.0.0', [
    'type' => 'industry',
    'industries' => ['salon'],
]);

$registry->registerModule('salon-reports', 'Salon Reports', '1.0.0', [
    'type' => 'industry',
    'industries' => ['salon'],
    'entitlements' => ['salon.reports.enabled'],
]);

$registry->registerModule('salon-appointments', 'Salon Appointments', '1.2.0', [
    'schema_version' => 1,
    'type' => 'industry',
    'core_constraint' => '^1.0.0',
    'industries' => ['salon'],
    'dependencies' => [
        ['module' => 'shared-calendar', 'constraint' => '^1.0.0', 'type' => 'required'],
    ],
    'permissions' => ['salon.appointments.manage'],
    'entitlements' => ['salon.appointments.enabled'],
    'routes' => ['salon.appointments.list', 'salon.appointments.create'],
    'pages' => ['salon.appointments.index'],
    'widgets' => ['salon.appointments.today'],
    'events' => ['salon.appointment.booked.v1'],
    'settings_schema' => [
        'type' => 'object',
        'properties' => [
            'reminder_minutes' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 1440],
        ],
        'required' => ['reminder_minutes'],
        'additionalProperties' => false,
    ],
    'capabilities' => [
        ['industry' => 'salon', 'key' => 'salon.appointments', 'mode' => 'provides'],
    ],
    'data' => ['tables' => ['salon_appointments'], 'tenant_scoped' => true, 'branch_scoped' => true],
]);

phase3Expect(DomainException::class, static function () use ($registry): void {
    $registry->registerModule('salon-appointments', 'Salon Appointments', '1.2.0', [
        'type' => 'industry',
        'industries' => ['salon'],
        'pages' => ['salon.appointments.changed'],
    ]);
}, 'A module manifest must not change without a version increment.');
phase3Expect(DomainException::class, static function () use ($registry): void {
    $registry->registerModule('shared-calendar', 'Shared Calendar', '0.9.0', ['type' => 'shared']);
}, 'Module version must not move backwards.');

$salonModuleId = (int) Database::scalar("SELECT id FROM modules WHERE slug='salon-appointments'");
$calendarModuleId = (int) Database::scalar("SELECT id FROM modules WHERE slug='shared-calendar'");
$reportsModuleId = (int) Database::scalar("SELECT id FROM modules WHERE slug='salon-reports'");
$basicToolsModuleId = (int) Database::scalar("SELECT id FROM modules WHERE slug='salon-basic-tools'");
phase3Assert($salonModuleId > 0 && $calendarModuleId > 0 && $reportsModuleId > 0 && $basicToolsModuleId > 0, 'Modules must be registered.');
phase3Assert((int) Database::scalar(
    "SELECT COUNT(*) FROM module_dependencies md JOIN module_versions mv ON mv.id=md.module_version_id
     WHERE mv.module_id=? AND md.dependency_module_id=? AND md.dependency_type='required'",
    [$salonModuleId, $calendarModuleId]
) === 1, 'Required dependency must be persisted against an immutable module version.');
phase3Assert((int) Database::scalar(
    'SELECT COUNT(*) FROM module_permissions mp JOIN permissions p ON p.id=mp.permission_id WHERE mp.module_id=? AND p.slug=?',
    [$salonModuleId, 'salon.appointments.manage']
) === 1, 'Manifest permissions must be normalized.');
phase3Assert((int) Database::scalar(
    'SELECT COUNT(*) FROM module_entitlements WHERE module_id=? AND feature_key=?',
    [$salonModuleId, 'salon.appointments.enabled']
) === 1, 'Manifest entitlements must be normalized.');

$registry->registerIndustryModule($salonIndustryId, $salonModuleId, 'required', true);
$registry->attachModule($salonProductId, $salonModuleId, true, '^1.0.0', true, ['reminder_minutes' => 30]);
$registry->attachModule($salonProductId, $reportsModuleId, false);
$registry->attachModule($salonProductId, $basicToolsModuleId, false);
phase3Expect(InvalidArgumentException::class, static function () use ($registry, $salonProductId, $salonModuleId): void {
    $registry->attachModule($salonProductId, $salonModuleId, true, '^1.0.0', true, ['untrusted_key' => 'ignored']);
}, 'Unknown module settings must be rejected by the manifest schema.');
$composition = $registry->validateProductComposition($salonProductId);
phase3Assert($composition['valid'] === true, 'Valid product composition must resolve.');
$resolvedSlugs = array_column($composition['modules'], 'slug');
phase3Assert(in_array('salon-appointments', $resolvedSlugs, true), 'Industry module must resolve.');
phase3Assert(in_array('shared-calendar', $resolvedSlugs, true), 'Required shared dependency must resolve transitively.');

phase3Expect(DomainException::class, static function () use ($registry, $apparelProductId, $salonModuleId): void {
    $registry->attachModule($apparelProductId, $salonModuleId, false);
}, 'Industry-specific module must not attach to an incompatible product.');

phase3Expect(InvalidArgumentException::class, static function () use ($registry): void {
    $registry->registerModule('unsafe-manifest', 'Unsafe Manifest', '1.0.0', [
        'handler' => '../../arbitrary.php',
    ]);
}, 'Unknown executable manifest keys must be rejected.');

$registry->attachModule($salonProductId, $salonModuleId, true, '^2.0.0');
$badVersion = $registry->validateProductComposition($salonProductId);
phase3Assert($badVersion['valid'] === false, 'Incompatible module version must fail composition validation.');
$registry->attachModule($salonProductId, $salonModuleId, true, '^1.0.0', true, ['reminder_minutes' => 15]);

$registry->registerModule('salon-conflict-addon', 'Salon Conflict Addon', '1.0.0', [
    'type' => 'industry',
    'industries' => ['salon'],
    'dependencies' => [
        ['module' => 'shared-calendar', 'constraint' => '*', 'type' => 'conflicts'],
    ],
]);
$conflictId = (int) Database::scalar("SELECT id FROM modules WHERE slug='salon-conflict-addon'");
$registry->attachModule($salonProductId, $conflictId, false);
$conflicted = $registry->validateProductComposition($salonProductId);
phase3Assert($conflicted['valid'] === false, 'Conflicts with transitive dependencies must be detected.');
Database::run('DELETE FROM product_modules WHERE product_id=? AND module_id=?', [$salonProductId, $conflictId]);

$registry->registerModule('cycle-beta', 'Cycle Beta', '1.0.0', ['type' => 'shared']);
$registry->registerModule('cycle-alpha', 'Cycle Alpha', '1.0.0', [
    'type' => 'shared',
    'dependencies' => [['module' => 'cycle-beta', 'constraint' => '*', 'type' => 'required']],
]);
$registry->registerModule('cycle-beta', 'Cycle Beta', '1.0.1', [
    'type' => 'shared',
    'dependencies' => [['module' => 'cycle-alpha', 'constraint' => '*', 'type' => 'required']],
]);
$alphaId = (int) Database::scalar("SELECT id FROM modules WHERE slug='cycle-alpha'");
$registry->attachModule($salonProductId, $alphaId, false);
$cyclic = $registry->validateProductComposition($salonProductId);
phase3Assert($cyclic['valid'] === false, 'Circular dependencies must be rejected.');
phase3Expect(DomainException::class, static function () use ($registry, $alphaId): void {
    $registry->setStatus('modules', $alphaId, 'published');
}, 'A module with a circular required dependency graph must not be published.');
Database::run('DELETE FROM product_modules WHERE product_id=? AND module_id=?', [$salonProductId, $alphaId]);

$registry->registerModule('core-incompatible', 'Core Incompatible', '1.0.0', [
    'type' => 'shared',
    'core_constraint' => '^2.0.0',
]);
$coreModuleId = (int) Database::scalar("SELECT id FROM modules WHERE slug='core-incompatible'");
$registry->attachModule($salonProductId, $coreModuleId, false);
$coreMismatch = $registry->validateProductComposition($salonProductId);
phase3Assert($coreMismatch['valid'] === false, 'Module incompatible with Core must be rejected.');
Database::run('DELETE FROM product_modules WHERE product_id=? AND module_id=?', [$salonProductId, $coreModuleId]);

phase3Expect(DomainException::class, static function () use ($registry, $salonIndustryId): void {
    $registry->syncIndustryCapabilities($salonIndustryId, ['salon.appointments' => 'available']);
}, 'A capability cannot be marked available before its provider module is published.');
$registry->setStatus('modules', $calendarModuleId, 'published');
$registry->setStatus('modules', $salonModuleId, 'published');
$registry->setStatus('modules', $reportsModuleId, 'published');
$registry->setStatus('modules', $basicToolsModuleId, 'published');
$readyComposition = $registry->validateProductComposition($salonProductId);
phase3Assert($readyComposition['valid'] === true, 'The final salon composition must remain valid before publishing its remaining default modules.');
foreach ($readyComposition['modules'] as $resolvedModule) {
    if ($resolvedModule['status'] !== 'published') {
        $registry->setStatus('modules', (int) $resolvedModule['module_id'], 'published');
    }
}
Database::run(
    "INSERT IGNORE INTO features(feature_key,name,value_type) VALUES(?,'Salon Appointment Capability','boolean')",
    ['salon.appointments.capability']
);
$registry->bindCapabilityEntitlement($salonIndustryId, 'salon.appointments', 'salon.appointments.capability');
$registry->syncIndustryCapabilities($salonIndustryId, ['salon.appointments' => 'available']);
phase3Assert((string) Database::scalar(
    "SELECT delivery_status FROM industry_capabilities WHERE industry_id=? AND capability_key='salon.appointments'",
    [$salonIndustryId]
) === 'available', 'Capability can only become available with a published provider.');
$registry->setStatus('industries', $salonIndustryId, 'published');
$registry->setStatus('products', $salonProductId, 'published');
phase3Expect(DomainException::class, static function () use ($registry, $salonProductId, $salonModuleId): void {
    $registry->detachModule($salonProductId, $salonModuleId);
}, 'Required modules cannot be detached from a published product.');
phase3Expect(DomainException::class, static function () use ($registry, $salonProductId, $coreModuleId): void {
    $registry->attachModule($salonProductId, $coreModuleId, false);
}, 'Invalid module composition must not be committed to a published product.');
phase3Assert((int) Database::scalar(
    'SELECT COUNT(*) FROM product_modules WHERE product_id=? AND module_id=?',
    [$salonProductId, $coreModuleId]
) === 0, 'Rejected module changes must roll back.');
phase3Expect(DomainException::class, static function () use ($registry, $salonIndustryId): void {
    $registry->setStatus('industries', $salonIndustryId, 'testing');
}, 'An industry with published products cannot be downgraded.');
phase3Expect(DomainException::class, static function () use ($registry): void {
    $registry->registerModule('salon-appointments', 'Salon Appointments', '1.3.0', [
        'type' => 'industry',
        'industries' => ['salon'],
    ]);
}, 'A live module version must not change while a published product uses it.');
phase3Expect(DomainException::class, static function () use ($registry, $salonModuleId): void {
    $registry->setStatus('modules', $salonModuleId, 'testing');
}, 'A module used by a published product must not be downgraded.');

$tenantService = new TenantService();
$tenantId = $tenantService->create($ownerId, 'Phase Three Salon', 'phase-three-salon', 'salon');
$tenantService->setStatus($tenantId, 'active', $ownerId);
$context = TenantContext::resolve($ownerId, $tenantId, 0, $salonProductId);
$planId = (new PlanService())->save(null, $salonProductId, 'phase-three-salon-plan', 'Phase Three Salon Plan', 'CI only', 1000, 10000);
$capabilityEntitlements=[];
foreach(Database::all('SELECT DISTINCT ic.entitlement_key FROM product_modules pm JOIN module_capabilities mc ON mc.module_id=pm.module_id JOIN industry_capabilities ic ON ic.id=mc.capability_id WHERE pm.product_id=? AND pm.is_enabled=1 AND ic.entitlement_key IS NOT NULL',[$salonProductId]) as $capability){$capabilityEntitlements[(string)$capability['entitlement_key']]=true;}
(new PlanService())->setEntitlements($planId, array_merge($capabilityEntitlements, [
    'salon.operations.enabled' => true,
    'salon.appointments.enabled' => true,
    'calendar.enabled' => false,
    'salon.appointments.capability' => false,
    'salon.reports.enabled' => false,
]));
(new PlanService())->setStatus($planId, 'published');
$subscriptionService = new SubscriptionService();
$subscriptionId = $subscriptionService->start($tenantId, $planId, 'monthly', $ownerId);
$access = new ModuleAccessService();
phase3Expect(DomainException::class, static function () use ($access, $context): void {
    $access->assertEnabled($context, 'salon-appointments');
}, 'Disabled entitlement on a transitive dependency must block module access.');
$subscriptionService->cancel($tenantId, $subscriptionId, $ownerId);
phase3Expect(DomainException::class, static function () use ($access, $context): void {
    $access->assertEnabled($context, 'salon-basic-tools');
}, 'A module without explicit feature gates must still require an active product subscription.');
(new PlanService())->setEntitlements($planId, array_merge($capabilityEntitlements, [
    'salon.operations.enabled' => true,
    'salon.appointments.enabled' => true,
    'calendar.enabled' => true,
    'salon.appointments.capability' => false,
    'salon.reports.enabled' => false,
]));
$subscriptionId = $subscriptionService->start($tenantId, $planId, 'monthly', $ownerId);
phase3Expect(DomainException::class, static function () use ($access, $context): void {
    $access->assertEnabled($context, 'salon-appointments');
}, 'A capability-level entitlement must be enforced independently from module entitlements.');
$subscriptionService->cancel($tenantId, $subscriptionId, $ownerId);
(new PlanService())->setEntitlements($planId, array_merge($capabilityEntitlements, [
    'salon.operations.enabled' => true,
    'salon.appointments.enabled' => true,
    'calendar.enabled' => true,
    'salon.appointments.capability' => true,
    'salon.reports.enabled' => false,
]));
$subscriptionId = $subscriptionService->start($tenantId, $planId, 'monthly', $ownerId);
$access->assertEnabled($context, 'salon-appointments');
phase3Expect(DomainException::class, static function () use ($access, $context): void {
    $access->assertEnabled($context, 'salon-reports');
}, 'An unrelated optional module must enforce its own entitlement without blocking other modules.');

$ownerRoleId = (int) Database::scalar("SELECT id FROM roles WHERE tenant_id IS NULL AND slug='owner'");
$permissionId = (int) Database::scalar("SELECT id FROM permissions WHERE slug='salon.appointments.manage'");
Database::run('DELETE FROM role_permissions WHERE role_id=? AND permission_id=?', [$ownerRoleId, $permissionId]);
phase3Expect(DomainException::class, static function () use ($access, $context): void {
    $access->requirePermission($context, 'salon-appointments', 'salon.appointments.manage');
}, 'A module permission must be granted to the current role before access.');
Database::run('INSERT IGNORE INTO role_permissions(role_id,permission_id) VALUES(?,?)', [$ownerRoleId, $permissionId]);
$access->requirePermission($context, 'salon-appointments', 'salon.appointments.manage');

$settingsService = new TenantModuleSettingsService();
$productDefaults = $settingsService->get($context, 'salon-appointments');
phase3Assert($productDefaults['scope'] === 'product' && $productDefaults['settings']['reminder_minutes'] === 15, 'Product config must be the initial module settings default.');
$settingsService->save($context, 'salon-appointments', ['reminder_minutes' => 30]);
$branchId = Database::insert(
    "INSERT INTO branches(tenant_id,name,slug,status) VALUES(?,?,?,'active')",
    [$tenantId, 'Main Branch', 'main-branch']
);
$branchContext = TenantContext::resolve($ownerId, $tenantId, $branchId, $salonProductId);
$branchFallback = $settingsService->get($branchContext, 'salon-appointments');
phase3Assert($branchFallback['scope'] === 'tenant' && $branchFallback['settings']['reminder_minutes'] === 30, 'Branch without an override must inherit tenant settings.');
$settingsService->save($branchContext, 'salon-appointments', ['reminder_minutes' => 45]);
$branchSettings = $settingsService->get($branchContext, 'salon-appointments');
$tenantSettings = $settingsService->get($context, 'salon-appointments');
phase3Assert($branchSettings['scope'] === 'branch' && $branchSettings['settings']['reminder_minutes'] === 45, 'Branch settings must override tenant defaults.');
phase3Assert($tenantSettings['scope'] === 'tenant' && $tenantSettings['settings']['reminder_minutes'] === 30, 'Tenant settings must remain isolated from branch overrides.');

$secondTenantId = $tenantService->create($ownerId, 'Second Phase Three Salon', 'phase-three-salon-two', 'salon');
$tenantService->setStatus($secondTenantId, 'active', $ownerId);
$secondContext = TenantContext::resolve($ownerId, $secondTenantId, 0, $salonProductId);
$subscriptionService->start($secondTenantId, $planId, 'monthly', $ownerId);
$secondTenantSettings = $settingsService->get($secondContext, 'salon-appointments');
phase3Assert(
    $secondTenantSettings['scope'] === 'product' && $secondTenantSettings['settings']['reminder_minutes'] === 15,
    'One tenant must never read another tenant module settings.'
);

echo "Industry Modules integration tests passed.\n";
