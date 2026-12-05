<?php
declare(strict_types=1);
require dirname(__DIR__, 2) . '/app/bootstrap.php';

set_exception_handler(static function (Throwable $error): void {
    fwrite(STDERR, (string) $error . PHP_EOL);
    exit(1);
});
use App\Core\Database;
use App\Core\TenantContext;
use App\Services\AuthorizationService;
use App\Services\BranchService;
use App\Services\EntitlementService;
use App\Services\MembershipService;
use App\Services\PlanService;
use App\Services\ProductAccessService;
use App\Services\ProductRegistryAuditService;
use App\Services\QuotaService;
use App\Services\RegistryService;
use App\Services\RoleService;
use App\Services\SubscriptionService;
use App\Services\TenantService;
function assertTrue(bool $condition,string $message):void{if(!$condition)throw new RuntimeException($message);}
function expectDomainException(callable $callback,string $message):void{try{$callback();}catch(DomainException){return;}throw new RuntimeException($message);}
$tenantId=(int)Database::scalar("SELECT id FROM tenants WHERE slug='cafe-monochi' LIMIT 1");
$ownerId=(int)Database::scalar("SELECT id FROM users WHERE email='owner@monochi.ir' LIMIT 1");
$staffId=(int)Database::scalar("SELECT id FROM users WHERE email='staff@monochi.ir' LIMIT 1");
assertTrue($tenantId>0&&$ownerId>0&&$staffId>0,'Legacy fixture records missing.');
$ownerContext=TenantContext::resolve($ownerId,$tenantId);
$staffContext=TenantContext::resolve($staffId,$tenantId);
$authorization=new AuthorizationService();
assertTrue($authorization->allows($ownerContext,'members.manage'),'Owner must manage members.');
assertTrue(!$authorization->allows($staffContext,'members.manage'),'Staff must not manage members.');
$tenant2=(new TenantService())->create($ownerId,'کسب‌وکار دوم','phase-one-tenant','cafe');
expectDomainException(fn()=>TenantContext::resolve($staffId,$tenant2),'Cross-tenant membership must be denied.');
$tenant2OwnerMembership=(int)Database::scalar('SELECT id FROM tenant_memberships WHERE tenant_id=? AND user_id=?',[$tenant2,$ownerId]);
(new RoleService())->create($tenant2,'branch-viewer','مشاهده‌گر شعب',['branches.view']);
(new MembershipService())->add($tenant2,$staffId,['staff','branch-viewer'],$ownerId);
$staffTenant2=TenantContext::resolve($staffId,$tenant2);
assertTrue($authorization->allows($staffTenant2,'branches.view'),'Custom role permission must be effective.');
assertTrue(!$authorization->allows($staffTenant2,'members.manage'),'Custom role must not inherit owner permissions.');
expectDomainException(fn()=>(new MembershipService())->add($tenant2,$staffId,['platform_admin'],$ownerId),'Platform admin must never be assignable as tenant role.');
expectDomainException(fn()=>(new MembershipService())->revoke($tenant2,$tenant2OwnerMembership,$ownerId),'Last active owner must not be revocable.');
$branchService=new BranchService();
$branchA=$branchService->create($tenantId,'شعبه A','branch-a');
$branchB=$branchService->create($tenantId,'شعبه B','branch-b');
$staffMembership=(int)Database::scalar('SELECT id FROM tenant_memberships WHERE tenant_id=? AND user_id=?',[$tenantId,$staffId]);
$branchService->grantScope($tenantId,$staffMembership,[$branchA]);
TenantContext::resolve($staffId,$tenantId,$branchA);
expectDomainException(fn()=>TenantContext::resolve($staffId,$tenantId,$branchB),'Selected branch scope must reject another branch.');
$branchService->grantAll($tenantId,$staffMembership);
TenantContext::resolve($staffId,$tenantId,$branchB);
$foreignBranch=$branchService->create($tenant2,'شعبه خارجی','foreign-branch');
expectDomainException(fn()=>$branchService->grantScope($tenantId,$staffMembership,[$foreignBranch]),'Branch from another tenant must be rejected.');
$registry=new RegistryService();
$otherIndustry=(int)Database::scalar("SELECT id FROM industries WHERE slug='other' LIMIT 1");
$productId=(int)Database::scalar("SELECT id FROM saas_products WHERE slug='menuchi-core' LIMIT 1");
$registry->setStatus('industries',$otherIndustry,'published');
$registry->setStatus('products',$productId,'published');
$wrongIndustry=(int)Database::scalar("SELECT id FROM industries WHERE slug='restaurant' LIMIT 1");
$wrongProduct=$registry->saveProduct($wrongIndustry,'restaurant-only-test','محصول آزمایشی رستوران');
expectDomainException(fn()=>TenantContext::resolve($ownerId,$tenantId,0,$wrongProduct),'Product from incompatible industry must be rejected.');
Database::run('DELETE FROM saas_products WHERE id=?',[$wrongProduct]);
$plans=new PlanService();
$plans->registerFeature('core.integration-flag','Integration flag','boolean');
$plans->registerFeature('core.integration-limit','Integration limit','integer');
$planId=$plans->save(null,$productId,'integration-plan','Integration Plan','CI only',1000,10000);
$plans->setEntitlements($planId,['core.integration-flag'=>true,'core.integration-limit'=>10,'core.limits.customers'=>1]);
$plans->setStatus($planId,'published');
$subscriptionService=new SubscriptionService();
foreach(Database::all("SELECT id FROM subscriptions WHERE tenant_id=? AND product_id=? AND status IN ('trial','active')",[$tenantId,$productId]) as $existingSubscription){
    $subscriptionService->cancel($tenantId,(int)$existingSubscription['id'],$ownerId);
}
$subscriptionId=$subscriptionService->start($tenantId,$planId,'monthly',$ownerId);
$productContext=TenantContext::resolve($ownerId,$tenantId,0,$productId);
$forgedMembershipContext=new TenantContext($tenantId,$ownerId,$tenant2OwnerMembership,$branchA,$productId);
expectDomainException(fn()=>(new ProductAccessService())->assertOperational($forgedMembershipContext),'A context carrying another tenant membership ID must not pass the product access gate.');
expectDomainException(fn()=>(new \App\Dashboard\DashboardActivityQuery())->fetch($forgedMembershipContext,\App\Dashboard\DashboardDataQuery::fromArray([])),'Activity queries must revalidate the exact active membership.');
expectDomainException(fn()=>(\App\Dashboard\DashboardDataProviderRegistry::withDefaultProviders())->fetch('cafe-management',$forgedMembershipContext,\App\Dashboard\DashboardDataQuery::fromArray([])),'Data providers must revalidate the exact active membership.');
$ownerActionTenant=TenantContext::resolve($ownerId,$tenantId,$branchA,$productId);
expectDomainException(fn()=>(\App\Dashboard\DashboardDataProviderRegistry::withDefaultProviders())->fetch('cafe-management',$ownerActionTenant,\App\Dashboard\DashboardDataQuery::fromArray([])),'A data provider must not serve a different product than the active context.');
$actionContext=\App\Dashboard\DashboardActionContext::fromTenant($ownerActionTenant,'menuchi-core','security.integration.probe','security-test-request');
$idempotencyStore=new \App\Dashboard\DashboardActionIdempotencyStore();
$idempotencyKey='security-'.bin2hex(random_bytes(12));
$payloadA=hash('sha256','payload-a');
$payloadB=hash('sha256','payload-b');
assertTrue($idempotencyStore->begin($actionContext,$idempotencyKey,$payloadA)['state']==='started','First idempotent request must reserve its key.');
assertTrue($idempotencyStore->begin($actionContext,$idempotencyKey,$payloadB)['state']==='conflict','A different payload must conflict even while the first request is processing.');
assertTrue($idempotencyStore->begin($actionContext,$idempotencyKey,$payloadA)['state']==='processing','An identical concurrent request must not execute twice.');
$idempotencyStore->fail($actionContext,$idempotencyKey,$payloadA);
assertTrue($idempotencyStore->begin($actionContext,$idempotencyKey,$payloadA)['state']==='started','A known failed reservation may be retried with the same payload.');
$idempotencyStore->complete($actionContext,$idempotencyKey,$payloadA,['accepted'=>true]);
$replayed=$idempotencyStore->begin($actionContext,$idempotencyKey,$payloadA);
assertTrue($replayed['state']==='replayed'&&($replayed['result']['accepted']??false)===true,'A completed idempotent request must replay its stored result.');
$otherBranchContext=\App\Dashboard\DashboardActionContext::fromTenant(TenantContext::resolve($ownerId,$tenantId,$branchB,$productId),'menuchi-core','security.integration.probe','security-test-other-branch');
assertTrue($idempotencyStore->begin($otherBranchContext,$idempotencyKey,$payloadA)['state']==='started','Idempotency keys must be isolated by branch.');
$idempotencyStore->fail($otherBranchContext,$idempotencyKey,$payloadA);

$securityActionHandler=new class implements \App\Dashboard\DashboardActionHandlerInterface {
 public function execute(\App\Dashboard\DashboardActionContext $context,array $input):array{return ['accepted'=>true];}
};
$permissionDefinition=\App\Dashboard\DashboardActionDefinition::fromArray([
 'id'=>'security.integration.permission','product'=>'shared','title'=>'Security permission probe',
 'permission'=>'members.manage','entitlement'=>'core.integration-flag','input_schema'=>[]
]);
$permissionRegistry=new \App\Dashboard\DashboardActionRegistry();
$permissionRegistry->register($permissionDefinition,$securityActionHandler);
$permissionExecutor=new \App\Dashboard\DashboardActionExecutor($permissionRegistry);
$permissionExecutor->validate($ownerActionTenant,$permissionDefinition,[]);
$staffActionTenant=TenantContext::resolve($staffId,$tenantId,$branchA,$productId);
expectDomainException(fn()=>$permissionExecutor->validate($staffActionTenant,$permissionDefinition,[]),'Dashboard action execution must reject a membership without the required permission.');
$missingEntitlementDefinition=\App\Dashboard\DashboardActionDefinition::fromArray([
 'id'=>'security.integration.entitlement','product'=>'shared','title'=>'Security entitlement probe',
 'permission'=>'members.manage','entitlement'=>'core.feature.not.granted','input_schema'=>[]
]);
$missingEntitlementRegistry=new \App\Dashboard\DashboardActionRegistry();
$missingEntitlementRegistry->register($missingEntitlementDefinition,$securityActionHandler);
$missingEntitlementExecutor=new \App\Dashboard\DashboardActionExecutor($missingEntitlementRegistry);
expectDomainException(fn()=>$missingEntitlementExecutor->validate($ownerActionTenant,$missingEntitlementDefinition,[]),'Dashboard action execution must reject a missing entitlement.');

$confirmationDefinition=\App\Dashboard\DashboardActionDefinition::fromArray([
 'id'=>'security.integration.confirmation','product'=>'shared','title'=>'Security confirmation probe',
 'permission'=>'members.manage','entitlement'=>'core.integration-flag','sensitivity'=>'sensitive',
 'confirmation'=>true,'idempotent'=>true,'input_schema'=>[],
 'output_schema'=>[['name'=>'accepted','type'=>'boolean','required'=>true]]
]);
$confirmationRegistry=new \App\Dashboard\DashboardActionRegistry();
$confirmationRegistry->register($confirmationDefinition,$securityActionHandler);
$confirmationExecutor=new \App\Dashboard\DashboardActionExecutor($confirmationRegistry);
$confirmationKey='confirmation-retry-'.bin2hex(random_bytes(8));
$missingConfirmation=$confirmationExecutor->execute($ownerActionTenant,$confirmationDefinition,[],'confirmation-missing',$confirmationKey);
assertTrue($missingConfirmation->status==='confirmation_required','Sensitive action must reject execution without a fresh confirmation.');
$freshConfirmation=$confirmationExecutor->confirmation($ownerActionTenant,$confirmationDefinition,[],'confirmation-issue');
$confirmedResult=$confirmationExecutor->execute($ownerActionTenant,$confirmationDefinition,[],'confirmation-execute',$confirmationKey,$freshConfirmation);
assertTrue($confirmedResult->status==='success','A failed confirmation reservation must be retryable with a fresh one-time token.');
$confirmedReplay=$confirmationExecutor->execute($ownerActionTenant,$confirmationDefinition,[],'confirmation-replay',$confirmationKey,$freshConfirmation);
assertTrue($confirmedReplay->status==='success'&&$confirmedReplay->data===$confirmedResult->data,'A completed action must replay before re-consuming its one-time confirmation.');
Database::run(
 'DELETE FROM dashboard_action_idempotency WHERE tenant_id=? AND product_id=? AND branch_id=? AND user_id=? AND action_id=? AND idempotency_key=?',
 [$tenantId,$productId,$branchA,$ownerId,'security.integration.confirmation',$confirmationKey]
);

$audit=(new ProductRegistryAuditService())->auditAll();
if (!($audit['industry_products_found']===21&&$audit['composition_valid_count']===21&&$audit['errors']===[])) {
    fwrite(STDERR, json_encode([
        'industry_products_found'=>$audit['industry_products_found'],
        'composition_valid_count'=>$audit['composition_valid_count'],
        'errors'=>$audit['errors'],
        'invalid_products'=>array_values(array_filter($audit['products'], static fn(array $product): bool => !$product['composition_valid'])),
        'capabilities'=>array_values(array_filter($audit['capabilities'], static fn(array $capability): bool => $capability['delivery_status']==='available'&&(int)$capability['published_provider_count']<1)),
    ], JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT).PHP_EOL);
}
assertTrue($audit['industry_products_found']===21&&$audit['composition_valid_count']===21&&$audit['errors']===[],'All 21 industry products must have valid module composition and truthful capability providers.');
(new ProductRegistryAuditService())->assertAllCompositionsValid();
$access=(new ProductAccessService())->assertOperational($productContext);
$unpublishedProduct=$registry->saveProduct((int)Database::scalar("SELECT id FROM industries WHERE slug='cafe'"),'phase46-unpublished-probe','Unpublished product probe');
$unpublishedContext=TenantContext::resolve($ownerId,$tenantId,0,$unpublishedProduct);
expectDomainException(fn()=>(new ProductAccessService())->assertOperational($unpublishedContext),'Development products must be denied operational API access.');
Database::run('DELETE FROM saas_products WHERE id=?',[$unpublishedProduct]);
assertTrue((int)$access['subscription_id']===$subscriptionId,'Published legacy core product with an active subscription remains accessible.');
$quota=new QuotaService();
$customerId=$quota->run($productContext,'customers',static fn():int=>Database::insert('INSERT INTO customer_profiles(tenant_id,product_id,branch_id,display_name,phone,email,created_by) VALUES(?,?,0,?,?,?,?)',[$tenantId,$productId,'Quota Test Customer','09120000000','quota-test@example.test',$ownerId]));
assertTrue($customerId>0,'First customer within quota must be created.');
expectDomainException(fn()=>$quota->run($productContext,'customers',static fn():int=>Database::insert('INSERT INTO customer_profiles(tenant_id,product_id,branch_id,display_name,phone,email,created_by) VALUES(?,?,0,?,?,?,?)',[$tenantId,$productId,'Over Quota Customer','09120000001','over-quota@example.test',$ownerId])),'Customer quota must reject the first create above the configured limit.');
expectDomainException(fn()=>(new SubscriptionService())->start($tenantId,$planId,'monthly',$ownerId),'Starting a second active subscription must not silently replace the first.');
$entitlements=new EntitlementService();
assertTrue($entitlements->allows($productContext,'core.integration-flag'),'New subscription must receive boolean snapshot.');
assertTrue($entitlements->limit($productContext,'core.integration-limit')===10,'New subscription must receive integer limit snapshot.');
$plans->setEntitlements($planId,['core.integration-flag'=>false,'core.integration-limit'=>1]);
assertTrue($entitlements->allows($productContext,'core.integration-flag'),'Existing subscription snapshot must not change with plan edits.');
assertTrue($entitlements->limit($productContext,'core.integration-limit')===10,'Existing subscription limits must remain versioned.');
(new SubscriptionService())->cancel($tenantId,$subscriptionId,$ownerId);
assertTrue($entitlements->value($productContext,'core.integration-flag')===null,'Canceled subscription must no longer grant entitlements.');
$authEmail='saas-core-auth-ci@example.test';
Database::run("INSERT INTO users(tenant_id,name,email,phone,password_hash,role,status,must_change_password,email_verified_at) VALUES(NULL,'CI Auth User',?,'09129999888',?,'owner','active',0,NOW())",[$authEmail,password_hash('ci-password',PASSWORD_DEFAULT)]);
$login=App\Core\Auth::attempt($authEmail,'ci-password','127.0.0.1');
assertTrue(($login['ok']??false)===true,'Membership-aware test user must authenticate.');
$authTenantA=(new TenantService())->create(App\Core\Auth::id(),'حساب آزمایشی الف','auth-tenant-a','cafe');
$authTenantB=(new TenantService())->create(App\Core\Auth::id(),'حساب آزمایشی ب','auth-tenant-b','cafe');
$sessionBeforeTenantSwitch=session_id();
$csrfBeforeTenantSwitch=\App\Core\Csrf::token();
App\Core\Auth::selectTenant($authTenantA);
assertTrue(App\Core\Auth::tenantId()===$authTenantA,'Selected tenant context must be active.');
assertTrue(session_id()!==$sessionBeforeTenantSwitch,'Tenant switching must rotate the native session identifier.');
assertTrue(!hash_equals($csrfBeforeTenantSwitch,\App\Core\Csrf::token()),'Tenant switching must rotate the CSRF token.');
assertTrue(App\Core\Auth::role()==='owner','Role must resolve from membership roles.');
assertTrue(App\Core\Auth::can('members.manage'),'Membership permissions must be wired into Auth::can.');
(new RoleService())->create($authTenantA,'auth-custom-role','Auth custom role',['branches.view']);
(new MembershipService())->add($authTenantA,App\Core\Auth::id(),['auth-custom-role'],App\Core\Auth::id());
assertTrue(App\Core\Auth::can('branches.view'),'Auth::can must resolve custom tenant role permissions.');
assertTrue(!App\Core\Auth::can('members.manage'),'Auth::can must not retain owner permissions after role replacement.');
assertTrue(count(App\Core\Auth::memberships())===2,'One user must see both active tenant memberships.');
App\Core\Auth::clearTenantSelection();
assertTrue(App\Core\Auth::tenantId()===null,'Multi-tenant users must select a tenant explicitly.');
App\Core\Auth::selectTenant($authTenantB);
assertTrue((int)(App\Core\Auth::currentTenant()['id']??0)===$authTenantB,'Tenant switching must select the requested tenant.');
App\Core\Auth::logout(false);
echo "SaaS Core MySQL integration tests passed.\n";
