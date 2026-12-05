<?php
declare(strict_types=1);

/**
 * JSON API front controller.
 *
 *   /api/index.php/auth/login
 *   /api/index.php/menu/{slug}
 *   /api/index.php/orders
 *
 * PATH_INFO is used so the routes work on the PHP built-in server and on
 * Apache without any rewrite rules.
 */

require __DIR__ . '/../app/bootstrap.php';

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\RateLimiter;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;
use App\Core\Security;
use App\Core\Session;
use App\Core\Validator;
use App\Dashboard\DashboardConfigException;
use App\Dashboard\DashboardEngine;
use App\Dashboard\DashboardFormCatalog;
use App\Dashboard\DashboardFormActionService;
use App\Models\Campaign;
use App\Models\Category;
use App\Models\ContactMessage;
use App\Models\Menu;
use App\Models\Product;
use App\Models\Tenant;
use App\Services\OrderService;
use App\Services\CatalogService;
use App\Services\TenantService;
use App\Services\AuthorizationService;
use App\Services\MembershipService;
use App\Services\BranchService;
use App\Services\RoleService;
use App\Services\RegistryService;
use App\Services\PlanService;
use App\Services\SubscriptionService;
use App\Services\TenantModuleSettingsService;
use App\Services\InventoryService;
use App\Services\InventoryEngineService;
use App\Services\InventoryProductionService;
use App\Services\ResourceBookingService;
use App\Services\CustomerCRMService;
use App\Services\StaffWorkforceService;
use App\Services\NotificationService;
use App\Services\NotificationEventRoutingService;
use App\Services\WorkflowReportingService;
use App\Services\SecureDocumentService;
use App\Services\HospitalityService;
use App\Services\RestaurantService;
use App\Services\SalonService;
use App\Services\EducationService;
use App\Services\IndustryVerticalService;
use App\Services\Phase45DomainService;
use App\Services\BookingVerticalService;
use App\Services\ProductAccessService;

Security::headers(true);
Session::start();
RateLimiter::prune();

// A bounded front-controller limit covers every API route, including public
// and legacy handlers that do not yet define a route-specific throttle.
$apiGlobalLimit = RateLimiter::attempt('api:global:' . Security::ipHash(), 600, 60);
if (!$apiGlobalLimit['allowed']) {
    header('Retry-After: ' . $apiGlobalLimit['retry_after']);
    Response::error('تعداد درخواست‌های API بیش از حد مجاز است.', 429, [
        'retry_after' => $apiGlobalLimit['retry_after'],
    ]);
}

function current_tenant_context(): \App\Core\TenantContext
{
    $tenantId = Auth::tenantId();
    if ($tenantId === null) Response::error('ابتدا یک کسب‌وکار را انتخاب کن.', 409);
    try {
        return \App\Core\TenantContext::resolve(Auth::id(), $tenantId);
    } catch (DomainException $e) {
        Response::error($e->getMessage(), 403);
    }
}
function current_tenant_product_context(int $productId, int $branchId = 0): \App\Core\TenantContext
{
    $tenantId = Auth::tenantId();
    if ($tenantId === null) Response::error('ابتدا یک کسب‌وکار را انتخاب کن.', 409);
    try {
        $context = \App\Core\TenantContext::resolve(Auth::id(), $tenantId, $branchId, $productId);
        (new ProductAccessService())->assertOperational($context);
        return $context;
    } catch (DomainException $e) {
        Response::error($e->getMessage(), 403);
    }
}

/**
 * CSRF is only meaningful for requests authenticated by a session cookie. A
 * client without a session (or with an anonymous one) has no ambient
 * credentials to abuse, so it may call the public endpoints directly — still
 * rate limited. Authenticated cookie requests always need a token.
 */
/**
 * Parse a path identifier without PHP's permissive integer coercion (e.g. "12abc" -> 12).
 * All resource IDs in API route parameters are positive decimal identifiers.
 */
function route_int(array $params, string $key): int
{
    try {
        return \App\Core\RouteParam::positiveInt($params[$key] ?? null);
    } catch (InvalidArgumentException) {
        Response::error('شناسه مسیر معتبر نیست.', 422);
    }
}

function require_csrf_when_cookie(): void
{
    if (isset($_COOKIE[session_name()]) && Auth::check()) {
        Csrf::assert();
        return;
    }

    // Public write endpoints have no authenticated synchroniser token, but
    // must still reject browser requests carrying a foreign Origin/Referer.
    if (!Csrf::sameOrigin()) {
        Response::error('درخواست از مبدأ نامعتبر ارسال شده است.', 419);
    }
}

function client_rate_limit(string $bucket, int $max, int $window, int $block = 0): void
{
    $result = RateLimiter::attempt('api:' . $bucket . ':' . Security::ipHash(), $max, $window, $block);
    if (!$result['allowed']) {
        header('Retry-After: ' . $result['retry_after']);
        Response::error(
            'تعداد درخواست‌ها زیاد بود. تا ' . RateLimiter::humanRetry($result['retry_after']) . ' دیگر صبر کن.',
            429,
            ['retry_after' => $result['retry_after']]
        );
    }
}

/** @return array<string, mixed> */
function public_user(): array
{
    $user = Auth::user() ?? [];

    return [
        'id'                   => (int) ($user['id'] ?? 0),
        'name'                 => (string) ($user['name'] ?? ''),
        'role'                 => Auth::role(),
        'tenant_id'            => Auth::tenantId(),
        'tenant_name'          => (string) (Auth::currentTenant()['name'] ?? ''),
        'must_change_password' => (int) ($user['must_change_password'] ?? 0) === 1,
    ];
}

$router = new Router();

// Dashboard manifest: authorization is resolved from the authenticated
// tenant/product/branch context; clients cannot choose another tenant.
$router->get('/tenant/products/{productId}/dashboard', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.', 401);
    $productId = route_int($params, 'productId');
    if ($productId < 1) Response::error('شناسه محصول معتبر نیست.', 422);

    $context = current_tenant_product_context($productId, Request::queryNonNegativeInt('branch_id', 0));
    $productSlug = Database::scalar(
        "SELECT slug FROM saas_products WHERE id=? AND status='published' LIMIT 1",
        [$productId]
    );
    if (!is_string($productSlug) || $productSlug === '') {
        Response::error('محصول منتشرشده‌ای پیدا نشد.', 404);
    }

    try {
        $manifest = (new DashboardEngine())->resolve($productSlug, $context);
    } catch (DashboardConfigException $e) {
        \App\Core\Logger::error('Dashboard manifest unavailable', [
            'product_id' => $productId,
            'reason' => $e->getMessage(),
        ]);
        Response::error('پیکربندی داشبورد در دسترس نیست.', 503);
    } catch (DomainException $e) {
        Response::error($e->getMessage(), 403);
    }

    Response::ok(['dashboard' => $manifest]);
});


// Dashboard Actions Engine: server-owned action definitions and handlers only.
$router->get('/tenant/products/{productId}/actions', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401); client_rate_limit('dashboard-actions-list',60,60);
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::queryNonNegativeInt('branch_id', 0));
    if($context->branchId<1) Response::error('ابتدا شعبه فعال را انتخاب کن.',409);
    $slug=(string)Database::scalar('SELECT slug FROM saas_products WHERE id=?',[$context->productId]);
    $registry=\App\Dashboard\DashboardActionCatalog::build($context); $items=[];
    foreach($registry->forProduct($slug) as $definition){
        try{(new AuthorizationService())->require($context,$definition->permission);if($definition->entitlement!==null)(new \App\Services\EntitlementService())->require($context,$definition->entitlement);}
        catch(DomainException){continue;}
        if($definition->active)$items[]=$definition->toArray();
    }
    Response::ok(['actions'=>$items]);
});

$router->get('/tenant/products/{productId}/actions/{actionId}', static function (array $params): void {
    if(!Auth::check()) Response::error('وارد نشده‌ای.',401); client_rate_limit('dashboard-actions-metadata',60,60);
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::queryNonNegativeInt('branch_id', 0));
    $slug=(string)Database::scalar('SELECT slug FROM saas_products WHERE id=?',[$context->productId]);
    try{$registry=\App\Dashboard\DashboardActionCatalog::build($context);$entry=$registry->get($slug,(string)$params['actionId']);$definition=$entry['definition'];
        (new \App\Dashboard\DashboardActionExecutor($registry))->validate($context,$definition,[]);
        Response::ok(['action'=>$definition->toArray()]);
    }catch(OutOfBoundsException $e){Response::error('عملیات پیدا نشد.',404);}
    catch(DomainException $e){Response::error('دسترسی به عملیات مجاز نیست.',403);}
});

$router->post('/tenant/products/{productId}/actions/{actionId}/validate', static function (array $params): void {
    if(!Auth::check()) Response::error('وارد نشده‌ای.',401); Csrf::assert(); client_rate_limit('dashboard-action-validate',60,60);
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
    $slug=(string)Database::scalar('SELECT slug FROM saas_products WHERE id=?',[$context->productId]);
    $input=Request::input('input',[]);if(!is_array($input))Response::error('ساختار ورودی عملیات معتبر نیست.',422);
    try{$registry=\App\Dashboard\DashboardActionCatalog::build($context);$entry=$registry->get($slug,(string)$params['actionId']);$result=(new \App\Dashboard\DashboardActionExecutor($registry))->validate($context,$entry['definition'],$input);Response::ok(['validation'=>$result],$result['valid']?200:422);}
    catch(InvalidArgumentException $e){Response::error('ورودی عملیات معتبر نیست.',422);}
    catch(OutOfBoundsException $e){Response::error('عملیات پیدا نشد.',404);}
    catch(DomainException $e){Response::error('دسترسی به عملیات مجاز نیست.',403);}
});

$router->post('/tenant/products/{productId}/actions/{actionId}/confirm', static function (array $params): void {
    if(!Auth::check()) Response::error('وارد نشده‌ای.',401); Csrf::assert(); client_rate_limit('dashboard-action-confirm',10,60);
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
    $slug=(string)Database::scalar('SELECT slug FROM saas_products WHERE id=?',[$context->productId]);
    $input=Request::input('input',[]);if(!is_array($input))Response::error('ساختار ورودی عملیات معتبر نیست.',422);
    try{$registry=\App\Dashboard\DashboardActionCatalog::build($context);$entry=$registry->get($slug,(string)$params['actionId']);$requestId=bin2hex(random_bytes(16));$token=(new \App\Dashboard\DashboardActionExecutor($registry))->confirmation($context,$entry['definition'],$input,$requestId);Response::ok(['confirmation_token'=>$token,'expires_in'=>300,'request_id'=>$requestId]);}
    catch(InvalidArgumentException $e){Response::error('ورودی عملیات معتبر نیست.',422);}
    catch(OutOfBoundsException $e){Response::error('عملیات پیدا نشد.',404);}
    catch(DomainException $e){Response::error('تأیید این عملیات مجاز نیست.',403);}
});

$router->post('/tenant/products/{productId}/actions/{actionId}/execute', static function (array $params): void {
    if(!Auth::check()) Response::error('وارد نشده‌ای.',401); Csrf::assert(); client_rate_limit('dashboard-action-execute',30,60);
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
    $slug=(string)Database::scalar('SELECT slug FROM saas_products WHERE id=?',[$context->productId]);
    $input=Request::input('input',[]);if(!is_array($input))Response::error('ساختار ورودی عملیات معتبر نیست.',422);
    try{$registry=\App\Dashboard\DashboardActionCatalog::build($context);$entry=$registry->get($slug,(string)$params['actionId']);$requestId=bin2hex(random_bytes(16));$key=(string)(Request::header('Idempotency-Key')??Request::input('idempotency_key',''));$token=(string)Request::input('confirmation_token','');
        $result=(new \App\Dashboard\DashboardActionExecutor($registry))->execute($context,$entry['definition'],$input,$requestId,$key,$token);if($result->status==='rate_limited'&&isset($result->errors['retry_after']))header('Retry-After: '.(int)$result->errors['retry_after']);$status=match($result->status){'success'=>200,'invalid'=>422,'confirmation_required'=>409,'processing'=>409,'conflict'=>409,'rate_limited'=>429,default=>500};Response::json(['ok'=>$result->status==='success','result'=>$result->toArray()],$status);
    }catch(InvalidArgumentException $e){Response::error('ورودی عملیات معتبر نیست.',422);}
    catch(OutOfBoundsException $e){Response::error('عملیات پیدا نشد.',404);}
    catch(DomainException $e){Response::error('دسترسی به اجرای عملیات مجاز نیست.',403);}
});

// Schema-driven Dashboard Forms: only trusted server catalog entries are exposed.
$router->get('/tenant/products/{productId}/forms', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    $productId = route_int($params, 'productId');
    $context = current_tenant_product_context($productId, Request::queryNonNegativeInt('branch_id', 0));
    if ($context->branchId < 1) Response::error('ابتدا شعبه فعال را انتخاب کن.',409);
    $productSlug = (string) Database::scalar('SELECT slug FROM saas_products WHERE id=?', [$productId]);
    $catalog = DashboardFormCatalog::build($context);
    $forms = [];
    foreach ($catalog['definitions']->forProduct($productSlug) as $definition) {
        if (!(new AuthorizationService())->allows($context, $definition->permission)) continue;
        if ($definition->entitlement !== null && !(new \App\Services\EntitlementService())->allows($context, $definition->entitlement)) continue;
        $forms[] = $definition->toArray();
    }
    Response::ok(['forms' => $forms]);
});

$router->post('/tenant/products/{productId}/forms/{formId}/records', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    $productId = route_int($params, 'productId');
    $context = current_tenant_product_context($productId, Request::nonNegativeInt('branch_id'));
    if ($context->branchId < 1) Response::error('ابتدا شعبه فعال را انتخاب کن.',409);
    $productSlug = (string) Database::scalar('SELECT slug FROM saas_products WHERE id=?', [$productId]);
    $catalog = DashboardFormCatalog::build($context);
    try {
        $definition = $catalog['definitions']->get($productSlug, (string) $params['formId']);
        $result = (new DashboardFormActionService($catalog['actions']))->create($context, $definition, Request::all());
        if (($result['state'] ?? null) === 'invalid') Response::error('اطلاعات فرم معتبر نیست.',422,['errors'=>$result['errors']]);
        Response::ok(['result'=>$result],201);
    } catch (InvalidArgumentException $e) {
        Response::error($e->getMessage(),422);
    } catch (OutOfBoundsException $e) {
        Response::error('فرم مورد نظر پیدا نشد.',404);
    } catch (DomainException $e) {
        Response::error($e->getMessage(),403);
    } catch (PDOException $e) {
        Response::error('ثبت اطلاعات با محدودیت داده مواجه شد.',409);
    }
});


$router->put('/tenant/products/{productId}/forms/{formId}/records/{recordId}', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    $context = current_tenant_product_context(route_int($params, 'productId'), Request::nonNegativeInt('branch_id'));
    $catalog = DashboardFormCatalog::build($context);
    $productSlug = (string) Database::scalar('SELECT slug FROM saas_products WHERE id=?', [$context->productId]);
    try {
        $definition = $catalog['definitions']->get($productSlug, (string) $params['formId']);
        $result = (new DashboardFormActionService($catalog['actions']))->update($context, $definition, route_int($params, 'recordId'), Request::all());
        if (($result['state'] ?? null) === 'invalid') Response::error('اطلاعات فرم معتبر نیست.',422,['errors'=>$result['errors']]);
        Response::ok(['result'=>$result]);
    } catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (OutOfBoundsException $e) { Response::error('فرم مورد نظر پیدا نشد.',404); }
    catch (DomainException $e) { Response::error($e->getMessage(),403); }
    catch (PDOException $e) { Response::error('ویرایش اطلاعات با محدودیت داده مواجه شد.',409); }
});

$router->delete('/tenant/products/{productId}/forms/{formId}/records/{recordId}', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    $context = current_tenant_product_context(route_int($params, 'productId'), Request::nonNegativeInt('branch_id'));
    $catalog = DashboardFormCatalog::build($context);
    $productSlug = (string) Database::scalar('SELECT slug FROM saas_products WHERE id=?', [$context->productId]);
    try {
        $definition = $catalog['definitions']->get($productSlug, (string) $params['formId']);
        (new DashboardFormActionService($catalog['actions']))->delete($context, $definition, route_int($params, 'recordId'));
        Response::ok(['deleted'=>true,'archived'=>true]);
    } catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (OutOfBoundsException $e) { Response::error('فرم مورد نظر پیدا نشد.',404); }
    catch (DomainException $e) { Response::error($e->getMessage(),403); }
});


$router->post('/tenant/products/{productId}/forms/{formId}/validate', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    $context = current_tenant_product_context(route_int($params, 'productId'), Request::nonNegativeInt('branch_id'));
    $productSlug = (string) Database::scalar('SELECT slug FROM saas_products WHERE id=?', [$context->productId]);
    $catalog = DashboardFormCatalog::build($context);
    try {
        $definition = $catalog['definitions']->get($productSlug, (string) $params['formId']);
        $step = Request::string('step');
        $values = Request::input('values', []);
        if (!is_array($values)) Response::error('ساختار داده‌های فرم معتبر نیست.',422);
        $result = (new DashboardFormActionService($catalog['actions']))->validate($context, $definition, $values, $step !== '' ? $step : null);
        Response::ok(['validation'=>$result], ($result['state'] ?? '') === 'invalid' ? 422 : 200);
    } catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (OutOfBoundsException $e) { Response::error('فرم مورد نظر پیدا نشد.',404); }
    catch (DomainException $e) { Response::error($e->getMessage(),403); }
});

$router->post('/tenant/products/{productId}/forms/{formId}/drafts', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    $context = current_tenant_product_context(route_int($params, 'productId'), Request::nonNegativeInt('branch_id'));
    $productSlug = (string) Database::scalar('SELECT slug FROM saas_products WHERE id=?', [$context->productId]);
    $catalog = DashboardFormCatalog::build($context);
    try {
        $definition = $catalog['definitions']->get($productSlug, (string) $params['formId']);
        $values = Request::input('values', []);
        if (!is_array($values)) Response::error('ساختار پیش‌نویس معتبر نیست.',422);
        $draftId = (new \App\Dashboard\DashboardFormDraftService())->save($context, $definition, $values, Request::string('draft_id') ?: null);
        Response::ok(['draft_id'=>$draftId],201);
    } catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (OutOfBoundsException $e) { Response::error('فرم مورد نظر پیدا نشد.',404); }
    catch (DomainException $e) { Response::error($e->getMessage(),403); }
    catch (RuntimeException $e) { Response::error('ذخیره پیش‌نویس در این محیط پیکربندی نشده است.',503); }
});

$router->get('/tenant/products/{productId}/forms/{formId}/drafts/{draftId}', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    $context = current_tenant_product_context(route_int($params, 'productId'), Request::queryNonNegativeInt('branch_id', 0));
    $productSlug = (string) Database::scalar('SELECT slug FROM saas_products WHERE id=?', [$context->productId]);
    $catalog = DashboardFormCatalog::build($context);
    try {
        $definition = $catalog['definitions']->get($productSlug, (string) $params['formId']);
        $values = (new \App\Dashboard\DashboardFormDraftService())->load($context, $definition, (string) $params['draftId']);
        Response::ok(['values'=>$values]);
    } catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (OutOfBoundsException $e) { Response::error('پیش‌نویس پیدا نشد یا منقضی شده است.',404); }
    catch (DomainException $e) { Response::error($e->getMessage(),403); }
    catch (RuntimeException $e) { Response::error('بازیابی پیش‌نویس در این محیط پیکربندی نشده است.',503); }
});

$router->delete('/tenant/products/{productId}/forms/{formId}/drafts/{draftId}', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    $context = current_tenant_product_context(route_int($params, 'productId'), Request::nonNegativeInt('branch_id'));
    $productSlug = (string) Database::scalar('SELECT slug FROM saas_products WHERE id=?', [$context->productId]);
    $catalog = DashboardFormCatalog::build($context);
    try {
        $definition = $catalog['definitions']->get($productSlug, (string) $params['formId']);
        (new \App\Dashboard\DashboardFormDraftService())->delete($context, $definition, (string) $params['draftId']);
        Response::ok(['deleted'=>true]);
    } catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (OutOfBoundsException $e) { Response::error('فرم مورد نظر پیدا نشد.',404); }
    catch (DomainException $e) { Response::error($e->getMessage(),403); }
    catch (RuntimeException $e) { Response::error('مدیریت پیش‌نویس در این محیط پیکربندی نشده است.',503); }
});


// Module settings use an explicit product context to keep tenant/product
// boundaries unambiguous when subscriptions become product-specific.
$router->get('/tenant/products/{productId}/modules/{slug}/settings', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.', 401);
    $context = current_tenant_product_context(route_int($params, 'productId'), Request::queryNonNegativeInt('branch_id', 0));
    try {
        (new AuthorizationService())->require($context, 'settings.manage');
        $settings = (new TenantModuleSettingsService())->get($context, (string) $params['slug']);
    } catch (DomainException $e) {
        Response::error($e->getMessage(), 403);
    }
    Response::ok(['settings' => $settings]);
});

$router->put('/tenant/products/{productId}/modules/{slug}/settings', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.', 401);
    Csrf::assert();
    $context = current_tenant_product_context(route_int($params, 'productId'), Request::nonNegativeInt('branch_id'));
    $settings = Request::input('settings', []);
    if (!is_array($settings)) Response::error('تنظیمات ماژول معتبر نیست.', 422);
    try {
        (new AuthorizationService())->require($context, 'settings.manage');
        $saved = (new TenantModuleSettingsService())->save($context, (string) $params['slug'], $settings);
    } catch (InvalidArgumentException $e) {
        Response::error($e->getMessage(), 422);
    } catch (DomainException $e) {
        Response::error($e->getMessage(), 403);
    }
    Response::ok(['settings' => $saved]);
});

// ---------------------------------------------------------------------------
// Phase 4: product-scoped operational APIs. The dashboard UI remains deferred.
// ---------------------------------------------------------------------------

// Product-owned menus; legacy tenant menus are never auto-assigned.
$router->get('/tenant/products/{productId}/menus', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
    try {(new AuthorizationService())->require($context,'menu.view');Response::ok(['menus'=>(new \App\Services\MenuProductService())->list($context)]);}
    catch(DomainException $e){Response::error($e->getMessage(),403);}
});
$router->post('/tenant/products/{productId}/menus', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();$context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
    try {(new AuthorizationService())->require($context,'menu.manage');$id=(new \App\Services\MenuProductService())->create($context,Request::string('name'));Response::ok(['menu_id'=>$id],201);}
    catch(InvalidArgumentException $e){Response::error($e->getMessage(),422);}
    catch(DomainException $e){Response::error($e->getMessage(),403);}
});
$router->put('/tenant/products/{productId}/menus/{menuId}/ownership', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();$context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
    try {(new AuthorizationService())->require($context,'menu.manage');(new \App\Services\MenuProductService())->assignExisting($context,route_int($params, 'menuId'));Response::ok(['assigned'=>true]);}
    catch(InvalidArgumentException $e){Response::error($e->getMessage(),422);}
    catch(DomainException $e){Response::error($e->getMessage(),409);}
});

// Inventory ledger

$router->get('/tenant/products/{productId}/inventory/production-recipes', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
    try { Response::ok(['recipes'=>(new InventoryProductionService())->recipes($context,(int)Request::query('limit','100'))]); }
    catch (DomainException $e) { Response::error($e->getMessage(),403); }
});
$router->post('/tenant/products/{productId}/inventory/production-recipes', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();$context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
    try { Response::ok(['recipe_id'=>(new InventoryProductionService())->saveRecipe($context,Request::all())],201); }
    catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),409); }
    catch (PDOException $e) { Response::error('Production recipe conflicts with an existing inventory record.',409); }
});

$router->get('/tenant/products/{productId}/inventory/production-batches/{batchId}', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
    try { Response::ok(['batch'=>(new InventoryProductionService())->batch($context,route_int($params, 'batchId'))]); }
    catch (DomainException $e) { Response::error($e->getMessage(),404); }
});

$router->post('/tenant/products/{productId}/inventory/production-recipes/{recipeId}/produce', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();$context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
    try {
        $result=(new InventoryProductionService())->produce($context,route_int($params, 'recipeId'),Request::input('batch_quantity','1'),Request::string('batch_code'),Request::string('idempotency_key'));
        Response::ok($result,201);
    } catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),409); }
    catch (PDOException $e) { Response::error('Production batch conflicts with existing stock operations.',409); }
});

$router->get('/tenant/products/{productId}/inventory/items', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::queryNonNegativeInt('branch_id', 0));
    try { Response::ok(['items'=>(new InventoryService())->items($context)]); }
    catch (DomainException $e) { Response::error($e->getMessage(),403); }
});
$router->post('/tenant/products/{productId}/inventory/items', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
    try { $id=(new InventoryService())->createItem($context,Request::all()); }
    catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),403); }
    catch (PDOException $e) { Response::error('شناسه کالا تکراری است یا اطلاعات با محدودیت داده مواجه شد.',409); }
    Response::ok(['item_id'=>$id],201);
});
$router->post('/tenant/products/{productId}/inventory/items/{itemId}/movements', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
    try {
        $result=(new InventoryService())->moveStock($context,route_int($params, 'itemId'),Request::string('movement_type'),Request::input('quantity'),Request::input('unit_cost'),Request::string('note'),Request::string('reference_type')?:null,Request::input('reference_id')!==null?(int)Request::input('reference_id'):null,Request::string('idempotency_key')?:null,Request::string('unit')?:null);
    } catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),403); }
    Response::ok(['movement'=>$result],201);
});
$router->get('/tenant/products/{productId}/inventory/items/{itemId}/movements', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::queryNonNegativeInt('branch_id', 0));
    try { Response::ok(['movements'=>(new InventoryService())->movements($context,route_int($params, 'itemId'),(int)Request::query('limit','50'))]); }
    catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),403); }
});

$router->get('/tenant/products/{productId}/inventory/recipes', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::queryNonNegativeInt('branch_id', 0));
    try { Response::ok(['recipes'=>(new InventoryRecipeService())->listRecipes($context,(int)Request::query('limit','100'))]); }
    catch (DomainException $e) { Response::error($e->getMessage(),403); }
});
$router->post('/tenant/products/{productId}/inventory/recipes/{catalogProductId}', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
    try {
        $id=(new InventoryRecipeService())->saveRecipe($context,route_int($params, 'catalogProductId'),Request::all());
        Response::ok(['recipe_id'=>$id],201);
    } catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),409); }
    catch (PDOException $e) { Response::error('Recipe conflicts with an existing catalog mapping.',409); }
});

// Shared inventory engine: warehouses, reservations and inter-branch transfers.
$router->get('/tenant/products/{productId}/inventory/warehouses', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::queryNonNegativeInt('branch_id', 0));
    try { Response::ok(['warehouses'=>(new InventoryEngineService())->warehouses($context)]); }
    catch (DomainException $e) { Response::error($e->getMessage(),403); }
});
$router->post('/tenant/products/{productId}/inventory/warehouses', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
    try { $id=(new InventoryEngineService())->createWarehouse($context,Request::all()); Response::ok(['warehouse_id'=>$id],201); }
    catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),403); }
    catch (PDOException $e) { Response::error('کد انبار در این شعبه تکراری است.',409); }
});
$router->post('/tenant/products/{productId}/inventory/reservations/expire-due', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
    try { $count=(new InventoryEngineService())->expireDueReservations($context,(int)Request::input('limit',100)); Response::ok(['expired_count'=>$count]); }
    catch (DomainException $e) { Response::error($e->getMessage(),403); }
});
$router->post('/tenant/products/{productId}/inventory/reservations', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
    try {
        $id=(new InventoryEngineService())->reserve($context,Request::int('warehouse_id'),Request::string('reference_type'),Request::int('reference_id'),Request::string('idempotency_key'),Request::input('lines',[]),Request::string('expires_at')?:null,Request::string('note'));
        Response::ok(['reservation_id'=>$id],201);
    } catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),409); }
    catch (PDOException $e) { Response::error('رزرو موجودی با محدودیت داده مواجه شد.',409); }
});
$router->post('/tenant/products/{productId}/inventory/reservations/{reservationId}/release', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
    try { (new InventoryEngineService())->releaseReservation($context,route_int($params, 'reservationId'),Request::string('reason')); Response::ok(['released'=>true]); }
    catch (DomainException $e) { Response::error($e->getMessage(),409); }
});
$router->post('/tenant/products/{productId}/inventory/reservations/{reservationId}/consume', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
    try { (new InventoryEngineService())->consumeReservation($context,route_int($params, 'reservationId'),Request::string('reason')); Response::ok(['consumed'=>true]); }
    catch (DomainException $e) { Response::error($e->getMessage(),409); }
});
$router->post('/tenant/products/{productId}/inventory/reservations/expire', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
    try {
        $count=(new InventoryEngineService())->expireDueReservations($context,(int)Request::input('limit',100));
        Response::ok(['expired_count'=>$count]);
    } catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),409); }
});
$router->get('/tenant/products/{productId}/inventory/returns', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::queryNonNegativeInt('branch_id', 0));
    try { Response::ok(['returns'=>(new InventoryEngineService())->returns($context,(int)Request::query('limit','50'))]); }
    catch (DomainException $e) { Response::error($e->getMessage(),403); }
});
$router->post('/tenant/products/{productId}/inventory/returns', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
    try {
        $id=(new InventoryEngineService())->createReturn($context,Request::int('warehouse_id'),Request::string('return_type'),Request::string('code'),Request::string('idempotency_key'),Request::input('lines',[]),Request::string('note'));
        Response::ok(['return_id'=>$id],201);
    } catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),409); }
    catch (PDOException $e) { Response::error('کد یا کلید مرجوعی تکراری است.',409); }
});
$router->post('/tenant/products/{productId}/inventory/returns/{returnId}/post', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
    try { (new InventoryEngineService())->postReturn($context,route_int($params, 'returnId')); Response::ok(['posted'=>true]); }
    catch (DomainException $e) { Response::error($e->getMessage(),409); }
});
$router->post('/tenant/products/{productId}/inventory/returns/{returnId}/cancel', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
    try { (new InventoryEngineService())->cancelReturn($context,route_int($params, 'returnId')); Response::ok(['canceled'=>true]); }
    catch (DomainException $e) { Response::error($e->getMessage(),409); }
});

$router->get('/tenant/products/{productId}/inventory/transfers', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::queryNonNegativeInt('branch_id', 0));
    try { Response::ok(['transfers'=>(new InventoryEngineService())->transfers($context,(int)Request::query('limit','50'))]); }
    catch (DomainException $e) { Response::error($e->getMessage(),403); }
});
$router->post('/tenant/products/{productId}/inventory/transfers', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
    try {
        $id=(new InventoryEngineService())->createTransfer($context,Request::int('to_branch_id'),Request::int('from_warehouse_id'),Request::int('to_warehouse_id'),Request::string('code'),Request::string('idempotency_key'),Request::input('lines',[]),Request::string('note'));
        Response::ok(['transfer_id'=>$id],201);
    } catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),409); }
    catch (PDOException $e) { Response::error('کد انتقال یا کلید تکراری است.',409); }
});
$router->post('/tenant/products/{productId}/inventory/transfers/{transferId}/ship', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
    try { (new InventoryEngineService())->shipTransfer($context,route_int($params, 'transferId')); Response::ok(['shipped'=>true]); }
    catch (DomainException $e) { Response::error($e->getMessage(),409); }
});
$router->post('/tenant/products/{productId}/inventory/transfers/{transferId}/receive', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
    try { (new InventoryEngineService())->receiveTransfer($context,route_int($params, 'transferId')); Response::ok(['received'=>true]); }
    catch (DomainException $e) { Response::error($e->getMessage(),409); }
});

$router->get('/tenant/products/{productId}/inventory/items/{itemId}/reconciliation', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::queryNonNegativeInt('branch_id', 0));
    try { Response::ok(['reconciliation'=>(new InventoryService())->reconcileItem($context,route_int($params, 'itemId'))]); }
    catch (DomainException $e) { Response::error($e->getMessage(),404); }
});
$router->post('/tenant/products/{productId}/inventory/items/{itemId}/unit-conversions', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
    try {
        (new InventoryEngineService())->setUnitConversion($context,route_int($params, 'itemId'),Request::string('from_unit'),Request::string('to_unit'),Request::input('factor'));
        Response::ok(['updated'=>true]);
    } catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),404); }
});
$router->get('/tenant/products/{productId}/inventory/items/{itemId}/convert', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::queryNonNegativeInt('branch_id', 0));
    try {
        $result=(new InventoryEngineService())->convertQuantity($context,route_int($params, 'itemId'),Request::query('from_unit',''),Request::query('to_unit',''),Request::query('quantity',''));
        Response::ok(['conversion'=>$result]);
    } catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),404); }
});

// Inventory suppliers and receiving workflow.
$router->get('/tenant/products/{productId}/inventory/suppliers', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::queryNonNegativeInt('branch_id', 0));
    try { Response::ok(['suppliers'=>(new InventoryEngineService())->suppliers($context)]); }
    catch (DomainException $e) { Response::error($e->getMessage(),403); }
});
$router->post('/tenant/products/{productId}/inventory/suppliers', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
    try { $id=(new InventoryEngineService())->createSupplier($context,Request::all()); Response::ok(['supplier_id'=>$id],201); }
    catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),403); }
});
$router->post('/tenant/products/{productId}/inventory/purchase-receipts', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
    try {
        $supplier=Request::input('supplier_id');
        $id=(new InventoryEngineService())->createPurchaseReceipt($context,Request::int('warehouse_id'),$supplier!==null?(int)$supplier:null,Request::string('code'),Request::string('idempotency_key'),Request::input('lines',[]),Request::string('note'));
        Response::ok(['receipt_id'=>$id],201);
    } catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),409); }
    catch (PDOException $e) { Response::error('کد رسید خرید یا کلید تکراری است.',409); }
});
$router->post('/tenant/products/{productId}/inventory/purchase-receipts/{receiptId}/receive', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
    try { (new InventoryEngineService())->receivePurchaseReceipt($context,route_int($params, 'receiptId')); Response::ok(['received'=>true]); }
    catch (DomainException $e) { Response::error($e->getMessage(),409); }
});
$router->post('/tenant/products/{productId}/inventory/purchase-receipts/{receiptId}/cancel', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
    try { (new InventoryEngineService())->cancelPurchaseReceipt($context,route_int($params, 'receiptId')); Response::ok(['canceled'=>true]); }
    catch (DomainException $e) { Response::error($e->getMessage(),409); }
});

// Shared Resource & Booking Engine.
$router->get('/tenant/products/{productId}/resources', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::queryNonNegativeInt('branch_id', 0));
    try { Response::ok(['resources'=>(new ResourceBookingService())->resources($context)]); }
    catch (DomainException $e) { Response::error($e->getMessage(),403); }
});
$router->post('/tenant/products/{productId}/resources', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
    try { $id=(new ResourceBookingService())->createResource($context,Request::all()); Response::ok(['resource_id'=>$id],201); }
    catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),403); }
    catch (PDOException $e) { Response::error('کد منبع در این محدوده تکراری است.',409); }
});
$router->post('/tenant/products/{productId}/resources/{resourceId}/availability-rules', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
    try {
        $id=(new ResourceBookingService())->addAvailabilityRule($context,route_int($params, 'resourceId'),Request::int('weekday'),Request::string('opens_at'),Request::string('closes_at'));
        Response::ok(['rule_id'=>$id],201);
    } catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),403); }
    catch (PDOException $e) { Response::error('این بازه زمانی قبلاً ثبت شده است.',409); }
});
$router->post('/tenant/products/{productId}/resources/{resourceId}/blackouts', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
    try {
        $id=(new ResourceBookingService())->addBlackout($context,route_int($params, 'resourceId'),Request::string('starts_at'),Request::string('ends_at'),Request::string('reason'));
        Response::ok(['blackout_id'=>$id],201);
    } catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),409); }
    catch (PDOException $e) { Response::error('ثبت بازه مسدود با محدودیت داده مواجه شد.',409); }
});
$router->get('/tenant/products/{productId}/resources/{resourceId}/availability', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::queryNonNegativeInt('branch_id', 0));
    try {
        $result=(new ResourceBookingService())->availability($context,route_int($params, 'resourceId'),Request::query('starts_at',''),Request::query('ends_at',''),(int)Request::query('capacity_units','1'));
        Response::ok($result);
    } catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),403); }
});
$router->get('/tenant/products/{productId}/bookings', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::queryNonNegativeInt('branch_id', 0));
    try { Response::ok(['bookings'=>(new ResourceBookingService())->bookings($context,Request::query('from',''),Request::query('to',''),(int)Request::query('limit','50'))]); }
    catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),403); }
});
$router->post('/tenant/products/{productId}/bookings', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
    try { $id=(new ResourceBookingService())->createBooking($context,Request::all()); Response::ok(['booking_id'=>$id],201); }
    catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),409); }
    catch (PDOException $e) { Response::error('کد رزرو یا کلید تکراری است.',409); }
});

$router->post('/tenant/products/{productId}/bookings/recurring', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
    try { Response::ok((new ResourceBookingService())->createRecurringBookings($context,Request::all()),201); }
    catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),409); }
    catch (PDOException $e) { Response::error('Recurring booking conflicts with an existing reservation.',409); }
});

$router->post('/tenant/products/{productId}/bookings/{bookingId}/transition', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
    try { (new ResourceBookingService())->transitionBooking($context,route_int($params, 'bookingId'),Request::string('status'),Request::string('reason')); Response::ok(['updated'=>true]); }
    catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),409); }
});


$router->post('/tenant/products/{productId}/bookings/{bookingId}/reschedule', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
    try { (new ResourceBookingService())->rescheduleBooking($context,route_int($params, 'bookingId'),Request::string('starts_at'),Request::string('ends_at')); Response::ok(['rescheduled'=>true]); }
    catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),409); }
});

// Product-scoped Customer & CRM Engine. Cross-product matching and merge are intentionally disabled.
$router->get('/tenant/products/{productId}/customers', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::queryNonNegativeInt('branch_id', 0));
    try { Response::ok(['customers'=>(new CustomerCRMService())->list($context,(int)Request::query('limit','50'),Request::query('q',''))]); }
    catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),403); }
});
$router->post('/tenant/products/{productId}/customers', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
    try { $id=(new CustomerCRMService())->create($context,Request::all()); Response::ok(['customer_id'=>$id],201); }
    catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),403); }
});
$router->get('/tenant/products/{productId}/customers/{customerId}', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::queryNonNegativeInt('branch_id', 0));
    try { Response::ok(['customer'=>(new CustomerCRMService())->get($context,route_int($params, 'customerId'))]); }
    catch (DomainException $e) { Response::error($e->getMessage(),404); }
});
$router->post('/tenant/products/{productId}/customers/{customerId}/status', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
    try { (new CustomerCRMService())->setStatus($context,route_int($params, 'customerId'),Request::string('status')); Response::ok(['updated'=>true]); }
    catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),404); }
});
$router->post('/tenant/products/{productId}/customers/{customerId}/contact-preferences', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
    try {
        (new CustomerCRMService())->setPreference($context,route_int($params, 'customerId'),Request::string('channel'),Request::string('purpose'),Request::bool('is_allowed'),Request::string('evidence_source','operator'));
        Response::ok(['updated'=>true]);
    } catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),404); }
});


$router->get('/tenant/products/{productId}/customer-tags', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::queryNonNegativeInt('branch_id', 0));
    try { Response::ok(['tags'=>(new CustomerCRMService())->tags($context)]); }
    catch (DomainException $e) { Response::error($e->getMessage(),403); }
});
$router->post('/tenant/products/{productId}/customer-tags', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
    try { $id=(new CustomerCRMService())->createTag($context,Request::string('slug'),Request::string('label')); Response::ok(['tag_id'=>$id],201); }
    catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (PDOException $e) { Response::error('شناسه این برچسب در این محدوده تکراری است.',409); }
    catch (DomainException $e) { Response::error($e->getMessage(),403); }
});
$router->get('/tenant/products/{productId}/customers/{customerId}/tags', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::queryNonNegativeInt('branch_id', 0));
    try { Response::ok(['tags'=>(new CustomerCRMService())->customerTags($context,route_int($params, 'customerId'))]); }
    catch (DomainException $e) { Response::error($e->getMessage(),404); }
});
$router->post('/tenant/products/{productId}/customers/{customerId}/tags', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
    try { $id=(new CustomerCRMService())->assignTag($context,route_int($params, 'customerId'),Request::int('tag_id')); Response::ok(['assignment_id'=>$id],201); }
    catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),404); }
});
$router->delete('/tenant/products/{productId}/customers/{customerId}/tags/{tagId}', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
    try { (new CustomerCRMService())->removeTag($context,route_int($params, 'customerId'),route_int($params, 'tagId')); Response::ok(['removed'=>true]); }
    catch (DomainException $e) { Response::error($e->getMessage(),404); }
});
$router->get('/tenant/products/{productId}/customers/{customerId}/interactions', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::queryNonNegativeInt('branch_id', 0));
    try { Response::ok(['interactions'=>(new CustomerCRMService())->interactions($context,route_int($params, 'customerId'),(int)Request::query('limit','50'))]); }
    catch (DomainException $e) { Response::error($e->getMessage(),404); }
});
$router->post('/tenant/products/{productId}/customers/{customerId}/interactions', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
    try { $id=(new CustomerCRMService())->recordInteraction($context,route_int($params, 'customerId'),Request::all()); Response::ok(['interaction_id'=>$id],201); }
    catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),409); }
});

// Shared staff and workforce scheduling.
$router->get('/tenant/products/{productId}/staff', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::queryNonNegativeInt('branch_id', 0));
    try { Response::ok(['staff'=>(new StaffWorkforceService())->list($context)]); }
    catch (DomainException $e) { Response::error($e->getMessage(),403); }
});
$router->post('/tenant/products/{productId}/staff', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
    try { $id=(new StaffWorkforceService())->createProfile($context,Request::all()); Response::ok(['staff_id'=>$id],201); }
    catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),403); }
    catch (PDOException $e) { Response::error('این عضو قبلاً در این محصول ثبت شده یا داده نامعتبر است.',409); }
});
$router->post('/tenant/products/{productId}/staff/{staffId}/skills', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
    try { $id=(new StaffWorkforceService())->addSkill($context,route_int($params, 'staffId'),Request::string('skill_key'),Request::int('proficiency',1)); Response::ok(['skill_id'=>$id],201); }
    catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),404); }
});
$router->post('/tenant/products/{productId}/staff/{staffId}/shifts', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
    try { $id=(new StaffWorkforceService())->addShift($context,route_int($params, 'staffId'),Request::int('weekday'),Request::string('opens_at'),Request::string('closes_at')); Response::ok(['shift_id'=>$id],201); }
    catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),404); }
    catch (PDOException $e) { Response::error('این شیفت قبلاً ثبت شده است.',409); }
});
$router->post('/tenant/products/{productId}/staff/{staffId}/time-off', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
    try { $id=(new StaffWorkforceService())->addTimeOff($context,route_int($params, 'staffId'),Request::string('starts_at'),Request::string('ends_at'),Request::string('reason')); Response::ok(['time_off_id'=>$id],201); }
    catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),404); }
});
$router->post('/tenant/products/{productId}/staff/{staffId}/assignments', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
    try {
        $id=(new StaffWorkforceService())->assign($context,route_int($params, 'staffId'),Request::string('reference_type'),Request::int('reference_id'),Request::string('code'),Request::string('idempotency_key'),Request::string('title'),Request::string('starts_at'),Request::string('ends_at'));
        Response::ok(['assignment_id'=>$id],201);
    } catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),409); }
    catch (PDOException $e) { Response::error('تخصیص تکراری یا نامعتبر است.',409); }
});
$router->post('/tenant/products/{productId}/staff-assignments/{assignmentId}/transition', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
    try { (new StaffWorkforceService())->transitionAssignment($context,route_int($params, 'assignmentId'),Request::string('status'),Request::string('reason')); Response::ok(['updated'=>true]); }
    catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),409); }
});

// Consent-gated Notification Engine. Provider delivery is delegated to a configured worker adapter.

$router->get('/tenant/products/{productId}/notification-event-routes', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
    try { Response::ok(['routes'=>(new NotificationEventRoutingService())->routes($context)]); }
    catch (DomainException $e) { Response::error($e->getMessage(),403); }
});
$router->post('/tenant/products/{productId}/notification-event-routes', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();$context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
    try { Response::ok(['route_id'=>(new NotificationEventRoutingService())->saveRoute($context,Request::all())],201); }
    catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),409); }
});

$router->get('/tenant/products/{productId}/notifications', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::queryNonNegativeInt('branch_id', 0));
    try { Response::ok(['notifications'=>(new NotificationService())->list($context,(int)Request::query('limit','50'))]); }
    catch (DomainException $e) { Response::error($e->getMessage(),403); }
});
$router->post('/tenant/products/{productId}/notification-templates', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
    try { $id=(new NotificationService())->createTemplate($context,Request::all()); Response::ok(['template_id'=>$id],201); }
    catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),403); }
    catch (PDOException $e) { Response::error('کلید قالب اعلان تکراری است.',409); }
});
$router->post('/tenant/products/{productId}/notifications', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
    $payload=Request::input('payload',[]);
    if(!is_array($payload))Response::error('محتوای اعلان معتبر نیست.',422);
    try {
        $id=(new NotificationService())->enqueue($context,Request::int('customer_id'),Request::string('template_key'),$payload,Request::string('idempotency_key'));
        Response::ok(['notification_id'=>$id,'queued'=>true],201);
    } catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),409); }
    catch (PDOException $e) { Response::error('کلید اعلان تکراری یا داده نامعتبر است.',409); }
});

// Shared workflow history and scoped operational reporting (financial metrics intentionally excluded).
$router->get('/tenant/products/{productId}/workflow/{subjectType}/{subjectId}/history', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::queryNonNegativeInt('branch_id', 0));
    try { $page=(new WorkflowReportingService())->historyPage($context,(string)$params['subjectType'],route_int($params, 'subjectId'),(int)Request::query('limit','50'),(int)Request::query('before_id','0'));
        Response::ok($page); }
    catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),403); }
});
$router->get('/tenant/products/{productId}/reports/operational-summary', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::queryNonNegativeInt('branch_id', 0));
    try { Response::ok(['summary'=>(new WorkflowReportingService())->operationalSummary($context,Request::query('from',''),Request::query('to',''))]); }
    catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),403); }
});

// Private Document Engine. Bytes never receive a public URL; downloads are re-authorized.
$router->get('/tenant/products/{productId}/documents/{subjectType}/{subjectId}', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::queryNonNegativeInt('branch_id', 0));
    try { Response::ok(['documents'=>(new SecureDocumentService())->listForSubject($context,(string)$params['subjectType'],route_int($params, 'subjectId'))]); }
    catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),403); }
});
$router->post('/tenant/products/{productId}/documents/{subjectType}/{subjectId}', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
    try {
        $id=(new SecureDocumentService())->upload($context,(string)$params['subjectType'],route_int($params, 'subjectId'),$_FILES['file']??[]);
        Response::ok(['document_id'=>$id],201);
    } catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),403); }
    catch (RuntimeException $e) { Response::error($e->getMessage(),503); }
    catch (PDOException $e) { Response::error('ثبت سند با محدودیت داده مواجه شد.',409); }
});
$router->get('/tenant/products/{productId}/documents/{documentId}/download', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::queryNonNegativeInt('branch_id', 0));
    try {
        $document=(new SecureDocumentService())->resolveForDownload($context,route_int($params, 'documentId'));
        header('Content-Type: '.$document['mime']);
        header('Content-Length: '.(string)$document['size']);
        header('Content-Disposition: attachment; filename="document"; filename*=UTF-8\'\''.rawurlencode($document['name']));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store, max-age=0');
        readfile($document['path']);
        exit;
    } catch (DomainException $e) { Response::error($e->getMessage(),404); }
    catch (RuntimeException $e) { Response::error('سند خصوصی در دسترس نیست.',503); }
});

$router->post('/tenant/products/{productId}/documents/{documentId}/signed-link', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();$context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
    try { Response::ok((new SecureDocumentService())->createSignedDownload($context,route_int($params, 'documentId'),Request::int('ttl_seconds',300)),201); }
    catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),404); }
});
$router->get('/public/documents/{token}', static function (array $params): void {
    client_rate_limit('secure-document-signed-download',30,60,60);
    try {
        $document=(new SecureDocumentService())->resolveSignedDownload((string)$params['token']);
        header('Content-Type: '.$document['mime']);header('Content-Length: '.(string)$document['size']);
        header('Content-Disposition: attachment; filename="document"; filename*=UTF-8\'\''.rawurlencode($document['name']));
        header('X-Content-Type-Options: nosniff');header('Cache-Control: private, no-store, max-age=0');
        readfile($document['path']);exit;
    } catch (DomainException $e) { Response::error($e->getMessage(),404); }
    catch (RuntimeException $e) { Response::error('سند خصوصی در دسترس نیست.',503); }
});

$router->delete('/tenant/products/{productId}/documents/{documentId}', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
    try { (new SecureDocumentService())->softDelete($context,route_int($params, 'documentId')); Response::ok(['deleted'=>true]); }
    catch (DomainException $e) { Response::error($e->getMessage(),404); }
});

// Restaurant dining tables (branch-aware)
$router->get('/tenant/products/{productId}/restaurant/tables', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::queryNonNegativeInt('branch_id', 0));
    try { Response::ok(['tables'=>(new RestaurantService())->tables($context)]); }
    catch (DomainException $e) { Response::error($e->getMessage(),403); }
});
$router->post('/tenant/products/{productId}/restaurant/tables', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
    try { $id=(new RestaurantService())->createTable($context,Request::string('label')); }
    catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),403); }
    catch (PDOException $e) { Response::error('نام میز در این شعبه قبلاً استفاده شده است.',409); }
    Response::ok(['table_id'=>$id],201);
});
$router->post('/tenant/products/{productId}/restaurant/tables/{tableId}/status', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
    try { (new RestaurantService())->setTableActive($context,route_int($params, 'tableId'),Request::bool('is_active')); }
    catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),404); }
    Response::ok(['updated'=>true]);
});

// Restaurant / cafe kitchen queue
$router->get('/tenant/products/{productId}/kitchen/tickets', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::queryNonNegativeInt('branch_id', 0));
    try { Response::ok(['tickets'=>(new HospitalityService())->queue($context,Request::query('status','active'),(int)Request::query('limit','50'))]); }
    catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),403); }
});
$router->post('/tenant/products/{productId}/kitchen/orders/{orderId}/ticket', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
    try { $id=(new HospitalityService())->createTicket($context,route_int($params, 'orderId'),Request::string('station','main'),Request::int('priority')); }
    catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),403); }
    Response::ok(['ticket_id'=>$id],201);
});
$router->post('/tenant/products/{productId}/kitchen/tickets/{ticketId}/transition', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
    try { (new HospitalityService())->transition($context,route_int($params, 'ticketId'),Request::string('status'),Request::string('note')); }
    catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),403); }
    Response::ok(['updated'=>true]);
});
$router->get('/tenant/products/{productId}/kitchen/tickets/{ticketId}/events', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::queryNonNegativeInt('branch_id', 0));
    try { Response::ok(['events'=>(new HospitalityService())->events($context,route_int($params, 'ticketId'))]); }
    catch (DomainException $e) { Response::error($e->getMessage(),403); }
});

// Product-scoped restaurant/cafe order correction and lifecycle.
$router->put('/tenant/products/{productId}/orders/{orderId}/items', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
    $items=Request::input('items',[]);
    if(!is_array($items))Response::error('فهرست اقلام سفارش معتبر نیست.',422);
    try {
        (new AuthorizationService())->require($context,'orders.update');
        $result=OrderService::updateItems(route_int($params, 'orderId'),$context->tenantId,$context->productId,$context->branchId,$items,Auth::id());
        if(!($result['ok']??false))Response::error((string)($result['error']??'اصلاح سفارش انجام نشد.'),422);
        Response::ok(['order'=>$result['order']??null]);
    } catch (DomainException $e) { Response::error($e->getMessage(),409); }
});

$router->get('/tenant/products/{productId}/orders/{orderId}', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    try {
        $context=current_tenant_product_context(route_int($params, 'productId'),Request::queryNonNegativeInt('branch_id', 0));
        Response::ok(['record'=>OrderService::dashboardDetail($context,route_int($params, 'orderId'))]);
    } catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),403); }
});
$router->get('/tenant/products/{productId}/orders/{orderId}/history', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    try {
        $context=current_tenant_product_context(route_int($params, 'productId'),Request::queryNonNegativeInt('branch_id', 0));
        $history=(new \App\Services\WorkflowReportingService())->historyPage($context,'order',route_int($params, 'orderId'),25,Request::int('before_id',0));
        Response::ok(['history'=>$history]);
    } catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error('دسترسی به تاریخچه مجاز نیست.',403); }
});

$router->post('/tenant/products/{productId}/orders/{orderId}/transition', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
    try {
        (new AuthorizationService())->require($context,'orders.update');
        $result=OrderService::updateStatus(route_int($params, 'orderId'),$context->tenantId,Request::string('status'),Auth::id(),$context->productId,$context->branchId,$context);
        if(!($result['ok']??false))Response::error((string)($result['error']??'تغییر وضعیت سفارش انجام نشد.'),409);
        Response::ok(['updated'=>true]);
    } catch (DomainException $e) { Response::error($e->getMessage(),403); }
});

// Salon services, staff, appointments and commissions
$router->get('/tenant/products/{productId}/salon/services', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::queryNonNegativeInt('branch_id', 0));
    try { Response::ok(['services'=>(new SalonService())->services($context)]); }
    catch (DomainException $e) { Response::error($e->getMessage(),403); }
});
$router->post('/tenant/products/{productId}/salon/services', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
    try { $id=(new SalonService())->createService($context,Request::all()); }
    catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),403); }
    catch (PDOException $e) { Response::error('کد خدمت تکراری است.',409); }
    Response::ok(['service_id'=>$id],201);
});
$router->get('/tenant/products/{productId}/salon/staff', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::queryNonNegativeInt('branch_id', 0));
    try { Response::ok(['staff'=>(new SalonService())->staff($context)]); }
    catch (DomainException $e) { Response::error($e->getMessage(),403); }
});
$router->post('/tenant/products/{productId}/salon/staff', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
    try { $id=(new SalonService())->createStaff($context,Request::all()); }
    catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),403); }
    Response::ok(['staff_id'=>$id],201);
});
$router->get('/tenant/products/{productId}/salon/appointments', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::queryNonNegativeInt('branch_id', 0));
    try { Response::ok(['appointments'=>(new SalonService())->appointments($context,Request::query('from'),Request::query('to'))]); }
    catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),403); }
});
$router->get('/tenant/products/{productId}/salon/appointments/{appointmentId}', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    try {
        $context=current_tenant_product_context(route_int($params, 'productId'),Request::queryNonNegativeInt('branch_id', 0));
        Response::ok(['record'=>(new SalonService())->appointmentDetail($context,route_int($params, 'appointmentId'))]);
    } catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),403); }
});
$router->get('/tenant/products/{productId}/salon/appointments/{appointmentId}/history', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    try {
        $context=current_tenant_product_context(route_int($params, 'productId'),Request::queryNonNegativeInt('branch_id', 0));
        $history=(new \App\Services\WorkflowReportingService())->historyPage($context,'salon_appointment',route_int($params, 'appointmentId'),25,Request::int('before_id',0));
        Response::ok(['history'=>$history]);
    } catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error('دسترسی به تاریخچه مجاز نیست.',403); }
});
$router->post('/tenant/products/{productId}/salon/appointments', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
    try { $id=(new SalonService())->bookAppointment($context,Request::all()); }
    catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),409); }
    Response::ok(['appointment_id'=>$id],201);
});
$router->post('/tenant/products/{productId}/salon/appointments/{appointmentId}/transition', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
    try { (new SalonService())->transitionAppointment($context,route_int($params, 'appointmentId'),Request::string('status')); }
    catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),409); }
    Response::ok(['updated'=>true]);
});
$router->get('/tenant/products/{productId}/salon/commissions', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::queryNonNegativeInt('branch_id', 0));
    try { Response::ok(['commissions'=>(new SalonService())->commissions($context,(int)Request::query('limit','50'))]); }
    catch (DomainException $e) { Response::error($e->getMessage(),403); }
});

// Education students, courses, classes, enrollment and attendance
$router->get('/tenant/products/{productId}/education/students', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::queryNonNegativeInt('branch_id', 0));
    try { Response::ok(['students'=>(new EducationService())->students($context,Request::query('q'))]); }
    catch (DomainException $e) { Response::error($e->getMessage(),403); }
});
$router->post('/tenant/products/{productId}/education/students', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
    try { $id=(new EducationService())->createStudent($context,Request::all()); }
    catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),403); }
    catch (PDOException $e) { Response::error('کد هنرجو تکراری است.',409); }
    Response::ok(['student_id'=>$id],201);
});
$router->get('/tenant/products/{productId}/education/courses', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::queryNonNegativeInt('branch_id', 0));
    try { Response::ok(['courses'=>(new EducationService())->courses($context)]); }
    catch (DomainException $e) { Response::error($e->getMessage(),403); }
});
$router->post('/tenant/products/{productId}/education/courses', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
    try { $id=(new EducationService())->createCourse($context,Request::all()); }
    catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),403); }
    catch (PDOException $e) { Response::error('کد دوره تکراری است.',409); }
    Response::ok(['course_id'=>$id],201);
});
$router->post('/tenant/products/{productId}/education/courses/{courseId}/status', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
    try { (new EducationService())->setCourseStatus($context,route_int($params, 'courseId'),Request::string('status')); }
    catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),409); }
    Response::ok(['updated'=>true]);
});
$router->get('/tenant/products/{productId}/education/classes', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::queryNonNegativeInt('branch_id', 0));
    try { Response::ok(['classes'=>(new EducationService())->classes($context)]); }
    catch (DomainException $e) { Response::error($e->getMessage(),403); }
});
$router->post('/tenant/products/{productId}/education/classes', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
    try { $id=(new EducationService())->createClass($context,Request::all()); }
    catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),403); }
    Response::ok(['class_id'=>$id],201);
});
$router->post('/tenant/products/{productId}/education/classes/{classId}/enrollments', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
    try { $id=(new EducationService())->enroll($context,route_int($params, 'classId'),Request::int('student_id')); }
    catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),409); }
    Response::ok(['enrollment_id'=>$id],201);
});
$router->get('/tenant/products/{productId}/education/classes/{classId}/attendance', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::queryNonNegativeInt('branch_id', 0));
    try { Response::ok(['attendance'=>(new EducationService())->attendance($context,route_int($params, 'classId'),Request::query('date'))]); }
    catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),403); }
});
$router->post('/tenant/products/{productId}/education/classes/{classId}/attendance', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
    try { (new EducationService())->markAttendance($context,route_int($params, 'classId'),Request::int('student_id'),Request::string('date'),Request::string('status'),Request::string('note')); }
    catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),409); }
    Response::ok(['recorded'=>true]);
});

// ---------------------------------------------------------------------------
// Health
// ---------------------------------------------------------------------------
$router->get('/', static function (): void {
    Response::ok(['service' => 'monochi-api', 'version' => 1]);
});

$router->get('/health', static function (): void {
    $db = false;
    try {
        $db = Database::scalar('SELECT 1') === 1 || Database::scalar('SELECT 1') === '1';
    } catch (Throwable) {
        $db = false;
    }

    Response::json(['ok' => $db, 'database' => $db ? 'up' : 'down']);
});

// ---------------------------------------------------------------------------
// Authentication
// ---------------------------------------------------------------------------
$router->post('/auth/login', static function (): void {
    require_csrf_when_cookie();
    client_rate_limit('login', 20, 600, 600);

    $identifier = Request::string('identifier');
    $password   = (string) Request::input('password', '');

    if ($identifier === '' || $password === '') {
        Response::error('ایمیل/موبایل و رمز عبور را وارد کن.', 422);
    }

    $result = Auth::attempt($identifier, $password);
    if (!$result['ok']) {
        $status = isset($result['retry_after']) ? 429 : 401;
        Response::error((string) $result['message'], $status, array_filter([
            'retry_after' => $result['retry_after'] ?? null,
        ]));
    }

    Response::ok([
        'user'       => public_user(),
        'csrf_token' => Csrf::token(),
    ]);
});

$router->post('/auth/logout', static function (): void {
    Csrf::assert();
    Auth::logout();
    Response::ok(['message' => 'خارج شدی.']);
});

$router->get('/auth/me', static function (): void {
    if (!Auth::check()) {
        Response::error('وارد نشده‌ای.', 401);
    }

    Response::ok([
        'user'       => public_user(),
        'csrf_token' => Csrf::token(),
    ]);
});

$router->get('/auth/tenants', static function (): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.', 401);
    Response::ok(['tenants' => Auth::memberships(), 'active_tenant_id' => Auth::tenantId()]);
});

$router->post('/auth/tenant-context', static function (): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.', 401);
    Csrf::assert();
    $tenantId = (int) Request::input('tenant_id', 0);
    if ($tenantId < 1) Response::error('شناسه کسب‌وکار معتبر نیست.', 422);
    try {
        Auth::selectTenant($tenantId);
    } catch (DomainException $e) {
        Response::error($e->getMessage(), 403);
    }
    Response::ok(['user' => public_user(), 'active_tenant_id' => Auth::tenantId(), 'csrf_token' => Csrf::token()]);
});

$router->get('/tenant/members', static function (): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.', 401);
    $context = current_tenant_context();
    (new AuthorizationService())->require($context, 'members.view');
    $members = Database::all(
        "SELECT tm.id AS membership_id, u.id AS user_id, u.name, u.email, u.phone, tm.status, tm.joined_at,
                GROUP_CONCAT(r.slug ORDER BY r.slug SEPARATOR ',') AS roles
         FROM tenant_memberships tm JOIN users u ON u.id=tm.user_id
         LEFT JOIN membership_roles mr ON mr.membership_id=tm.id
         LEFT JOIN roles r ON r.id=mr.role_id
         WHERE tm.tenant_id=? GROUP BY tm.id,u.id ORDER BY tm.id DESC",
        [$context->tenantId]
    );
    Response::ok(['members' => $members]);
});
$router->post('/tenant/members', static function (): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.', 401);
    Csrf::assert();
    $context = current_tenant_context();
    (new AuthorizationService())->require($context, 'members.manage');
    $userId = (int) Request::input('user_id', 0);
    $roles = Request::input('roles', []);
    if ($userId < 1 || !is_array($roles) || !$roles) Response::error('کاربر و حداقل یک نقش الزامی است.', 422);
    try {
        $id = (new MembershipService())->add($context->tenantId, $userId, $roles, Auth::id());
    } catch (InvalidArgumentException|DomainException $e) {
        Response::error($e->getMessage(), 422);
    }
    Response::ok(['membership_id' => $id], 201);
});
$router->post('/tenant/members/{id}/revoke', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.', 401);
    Csrf::assert();
    $context = current_tenant_context();
    (new AuthorizationService())->require($context, 'members.manage');
    try {
        (new MembershipService())->revoke($context->tenantId, route_int($params, 'id'), Auth::id());
    } catch (DomainException $e) {
        Response::error($e->getMessage(), 404);
    }
    Response::ok(['revoked' => true]);
});
$router->get('/tenant/branches', static function (): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.', 401);
    $context = current_tenant_context();
    (new AuthorizationService())->require($context, 'branches.view');
    Response::ok(['branches' => Database::all('SELECT id,name,slug,status,address,phone FROM branches WHERE tenant_id=? ORDER BY id DESC',[$context->tenantId])]);
});
$router->post('/tenant/branches', static function (): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.', 401);
    Csrf::assert();
    $context = current_tenant_context();
    (new AuthorizationService())->require($context, 'branches.manage');
    try {
        $id=(new BranchService())->create($context->tenantId,Request::string('name'),Request::string('slug'));
    } catch (InvalidArgumentException|PDOException $e) {
        Response::error('اطلاعات شعبه معتبر نیست یا شناسه تکراری است.',422);
    }
    Response::ok(['branch_id'=>$id],201);
});
$router->post('/tenant/members/{id}/branch-scopes/all', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.', 401);
    Csrf::assert();
    $context=current_tenant_context();
    (new AuthorizationService())->require($context,'branches.manage');
    try{(new BranchService())->grantAll($context->tenantId,route_int($params, 'id'));}
    catch(DomainException $e){Response::error($e->getMessage(),404);}
    Response::ok(['updated'=>true,'scope'=>'all']);
});
$router->post('/tenant/members/{id}/branch-scopes', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.', 401);
    Csrf::assert();
    $context=current_tenant_context();
    (new AuthorizationService())->require($context,'branches.manage');
    $ids=Request::input('branch_ids',[]);
    if(!is_array($ids))Response::error('فهرست شعب معتبر نیست.',422);
    try{(new BranchService())->grantScope($context->tenantId,route_int($params, 'id'),$ids);}
    catch(InvalidArgumentException|DomainException $e){Response::error($e->getMessage(),422);}
    Response::ok(['updated'=>true]);
});
$router->post('/tenant/roles/{id}/permissions', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.', 401);
    Csrf::assert();
    $context=current_tenant_context();
    (new AuthorizationService())->require($context,'members.manage');
    $permissions=Request::input('permissions',[]);
    if(!is_array($permissions))Response::error('مجوزهای نقش معتبر نیستند.',422);
    try{(new RoleService())->sync(route_int($params, 'id'),$context->tenantId,$permissions);}
    catch(InvalidArgumentException|DomainException $e){Response::error($e->getMessage(),422);}
    Response::ok(['updated'=>true]);
});
$router->post('/tenant/roles', static function (): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.', 401);
    Csrf::assert();
    $context=current_tenant_context();
    (new AuthorizationService())->require($context,'members.manage');
    $permissions=Request::input('permissions',[]);
    if(!is_array($permissions))Response::error('مجوزهای نقش معتبر نیستند.',422);
    try{$id=(new RoleService())->create($context->tenantId,Request::string('slug'),Request::string('name'),$permissions);}
    catch(InvalidArgumentException|DomainException $e){Response::error($e->getMessage(),422);}
    Response::ok(['role_id'=>$id],201);
});
$router->get('/tenant/subscription', static function (): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.', 401);
    $context=current_tenant_context();
    (new AuthorizationService())->require($context,'subscription.view');
    Response::ok(['subscriptions'=>Database::all('SELECT s.*,p.name AS plan_name,pr.slug AS product_slug FROM subscriptions s JOIN plans p ON p.id=s.plan_id LEFT JOIN products pr ON pr.id=s.product_id WHERE s.tenant_id=? ORDER BY s.id DESC',[$context->tenantId])]);
});
$router->post('/tenant/subscription', static function (): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.', 401);
    Csrf::assert();
    $context=current_tenant_context();
    (new AuthorizationService())->require($context,'subscription.manage');
    try{$id=(new SubscriptionService())->start($context->tenantId,(int)Request::input('plan_id',0),Request::string('billing','monthly'),Auth::id());}
    catch(InvalidArgumentException|DomainException $e){Response::error($e->getMessage(),422);}
    Response::ok(['subscription_id'=>$id],201);
});
$router->post('/tenant/subscription/{id}/cancel', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.', 401);
    Csrf::assert();
    $context=current_tenant_context();
    (new AuthorizationService())->require($context,'subscription.manage');
    try{(new SubscriptionService())->cancel($context->tenantId,route_int($params, 'id'),Auth::id());}
    catch(DomainException $e){Response::error($e->getMessage(),404);}
    Response::ok(['canceled'=>true]);
});

$router->post('/platform/tenants/{id}/status', static function (array $params): void {
    if (!Auth::check() || !Auth::isSuperAdmin()) Response::error('دسترسی مدیر پلتفرم لازم است.',403);
    Csrf::assert();
    try{(new TenantService())->setStatus(route_int($params, 'id'),Request::string('status'),Auth::id());}
    catch(InvalidArgumentException $e){Response::error($e->getMessage(),422);}
    Response::ok(['updated'=>true]);
});
$router->get('/platform/industries', static function (): void {
    if (!Auth::check() || !Auth::isSuperAdmin()) Response::error('دسترسی مدیر پلتفرم لازم است.', 403);
    Response::ok(['industries' => (new CatalogService())->industries(false)]);
});

$router->get('/platform/products', static function (): void {
    if (!Auth::check() || !Auth::isSuperAdmin()) Response::error('دسترسی مدیر پلتفرم لازم است.', 403);
    $industry = Request::query('industry');
    Response::ok(['products' => (new CatalogService())->products($industry !== '' ? $industry : null, false)]);
});

$router->get('/platform/modules', static function (): void {
    if (!Auth::check() || !Auth::isSuperAdmin()) Response::error('دسترسی مدیر پلتفرم لازم است.', 403);
    Response::ok(['modules' => Database::all(
        'SELECT id,slug,name,version,status,manifest_json,created_at,updated_at FROM modules ORDER BY slug'
    )]);
});

$router->get('/platform/modules/{id}/versions', static function (array $params): void {
    if (!Auth::check() || !Auth::isSuperAdmin()) Response::error('دسترسی مدیر پلتفرم لازم است.', 403);
    $moduleId = route_int($params, 'id');
    if (!Database::scalar('SELECT id FROM modules WHERE id=?', [$moduleId])) {
        Response::error('ماژول پیدا نشد.', 404);
    }
    Response::ok(['versions' => Database::all(
        'SELECT version,core_constraint,status,manifest_checksum,created_at
         FROM module_versions WHERE module_id=? ORDER BY created_at DESC,id DESC',
        [$moduleId]
    )]);
});

$router->post('/platform/industries', static function (): void {
    if (!Auth::check() || !Auth::isSuperAdmin()) Response::error('دسترسی مدیر پلتفرم لازم است.',403);
    Csrf::assert();
    try{$id=(new RegistryService())->saveIndustry(Request::string('slug'),Request::string('name'),Request::string('description'));}
    catch(InvalidArgumentException $e){Response::error($e->getMessage(),422);}
    Response::ok(['industry_id'=>$id],201);
});
$router->post('/platform/products', static function (): void {
    if (!Auth::check() || !Auth::isSuperAdmin()) Response::error('دسترسی مدیر پلتفرم لازم است.',403);
    Csrf::assert();
    try{$id=(new RegistryService())->saveProduct((int)Request::input('industry_id',0),Request::string('slug'),Request::string('name'),Request::string('description'));}
    catch(InvalidArgumentException|DomainException $e){Response::error($e->getMessage(),422);}
    Response::ok(['product_id'=>$id],201);
});
$router->post('/platform/products/{id}/modules', static function (array $params): void {
    if (!Auth::check() || !Auth::isSuperAdmin()) Response::error('دسترسی مدیر پلتفرم لازم است.',403);
    Csrf::assert();
    try {
        (new RegistryService())->attachModule(
            route_int($params, 'id'),
            (int) Request::input('module_id', 0),
            Request::input('required', false) === true,
            Request::string('version_constraint', '*'),
            Request::input('enabled', true) === true,
            is_array(Request::input('config', null)) ? Request::input('config') : null
        );
    } catch (InvalidArgumentException|DomainException|PDOException $e) {
        Response::error($e->getMessage(), 422);
    }
    Response::ok(['attached'=>true],201);
});
$router->post('/platform/products/{id}/modules/{moduleId}/detach', static function (array $params): void {
    if (!Auth::check() || !Auth::isSuperAdmin()) Response::error('دسترسی مدیر پلتفرم لازم است.',403);
    Csrf::assert();
    try {
        (new RegistryService())->detachModule(route_int($params, 'id'), route_int($params, 'moduleId'));
    } catch (InvalidArgumentException|DomainException|PDOException $e) {
        Response::error($e->getMessage(),422);
    }
    Response::ok(['detached'=>true]);
});
$router->post('/platform/industries/{id}/modules', static function (array $params): void {
    if (!Auth::check() || !Auth::isSuperAdmin()) Response::error('دسترسی مدیر پلتفرم لازم است.',403);
    Csrf::assert();
    $configSchema = Request::input('config_schema', null);
    if ($configSchema !== null && !is_array($configSchema)) Response::error('Schema تنظیمات معتبر نیست.',422);
    try {
        (new RegistryService())->registerIndustryModule(
            route_int($params, 'id'),
            (int) Request::input('module_id', 0),
            Request::string('requirement', 'optional'),
            Request::input('enabled_by_default', false) === true,
            $configSchema
        );
    } catch (InvalidArgumentException|DomainException|PDOException $e) {
        Response::error($e->getMessage(),422);
    }
    Response::ok(['attached'=>true],201);
});
$router->post('/platform/industries/{id}/capabilities', static function (array $params): void {
    if (!Auth::check() || !Auth::isSuperAdmin()) Response::error('دسترسی مدیر پلتفرم لازم است.',403);
    Csrf::assert();
    $capabilities = Request::input('capabilities', []);
    if (!is_array($capabilities)) Response::error('نقشه قابلیت‌ها معتبر نیست.',422);
    try {
        (new RegistryService())->syncIndustryCapabilities(route_int($params, 'id'), $capabilities);
    } catch (InvalidArgumentException|DomainException $e) {
        Response::error($e->getMessage(),422);
    }
    Response::ok(['updated'=>true]);
});
$router->post('/platform/industries/{id}/capability-entitlement', static function (array $params): void {
    if (!Auth::check() || !Auth::isSuperAdmin()) Response::error('دسترسی مدیر پلتفرم لازم است.',403);
    Csrf::assert();
    try {
        (new RegistryService())->bindCapabilityEntitlement(
            route_int($params, 'id'),
            Request::string('capability_key'),
            Request::string('entitlement_key')
        );
    } catch (InvalidArgumentException|DomainException $e) {
        Response::error($e->getMessage(),422);
    }
    Response::ok(['updated'=>true]);
});
$router->get('/platform/products/{id}/modules/validate', static function (array $params): void {
    if (!Auth::check() || !Auth::isSuperAdmin()) Response::error('دسترسی مدیر پلتفرم لازم است.',403);
    try {
        Response::ok(['composition'=>(new RegistryService())->validateProductComposition(route_int($params, 'id'))]);
    } catch (DomainException $e) {
        Response::error($e->getMessage(),404);
    }
});
$router->get('/platform/industries/{id}/modules', static function (array $params): void {
    if (!Auth::check() || !Auth::isSuperAdmin()) Response::error('دسترسی مدیر پلتفرم لازم است.',403);
    $industrySlug = (string) Database::scalar('SELECT slug FROM industries WHERE id=?', [route_int($params, 'id')]);
    if ($industrySlug === '') Response::error('صنف پیدا نشد.',404);
    Response::ok(['modules'=>(new CatalogService())->industryModules($industrySlug,false)]);
});
$router->get('/platform/industries/{id}/capabilities', static function (array $params): void {
    if (!Auth::check() || !Auth::isSuperAdmin()) Response::error('دسترسی مدیر پلتفرم لازم است.',403);
    $industrySlug = (string) Database::scalar('SELECT slug FROM industries WHERE id=?', [route_int($params, 'id')]);
    if ($industrySlug === '') Response::error('صنف پیدا نشد.',404);
    Response::ok(['capabilities'=>(new CatalogService())->industryCapabilities($industrySlug,false)]);
});
$router->post('/platform/modules', static function (): void {
    if (!Auth::check() || !Auth::isSuperAdmin()) Response::error('دسترسی مدیر پلتفرم لازم است.',403);
    Csrf::assert();
    $manifest=Request::input('manifest',[]);
    if(!is_array($manifest))Response::error('Manifest معتبر نیست.',422);
    try{$id=(new RegistryService())->registerModule(Request::string('slug'),Request::string('name'),Request::string('version','1.0.0'),$manifest);}
    catch(InvalidArgumentException $e){Response::error($e->getMessage(),422);}
    Response::ok(['module_id'=>$id],201);
});
$router->post('/platform/plans/{id}', static function (array $params): void {
    if (!Auth::check() || !Auth::isSuperAdmin()) Response::error('دسترسی مدیر پلتفرم لازم است.',403);
    Csrf::assert();
    try{$id=(new PlanService())->save(route_int($params, 'id'),(int)Request::input('product_id',0),Request::string('slug'),Request::string('name'),Request::string('description'),(int)Request::input('monthly_price',0),(int)Request::input('yearly_price',0),(int)Request::input('sort_order',0));}
    catch(InvalidArgumentException|DomainException $e){Response::error($e->getMessage(),422);}
    Response::ok(['plan_id'=>$id]);
});
$router->post('/platform/plans', static function (): void {
    if (!Auth::check() || !Auth::isSuperAdmin()) Response::error('دسترسی مدیر پلتفرم لازم است.',403);
    Csrf::assert();
    try{$id=(new PlanService())->save(null,(int)Request::input('product_id',0),Request::string('slug'),Request::string('name'),Request::string('description'),(int)Request::input('monthly_price',0),(int)Request::input('yearly_price',0));}
    catch(InvalidArgumentException|DomainException $e){Response::error($e->getMessage(),422);}
    Response::ok(['plan_id'=>$id],201);
});
$router->post('/platform/features', static function (): void {
    if (!Auth::check() || !Auth::isSuperAdmin()) Response::error('دسترسی مدیر پلتفرم لازم است.',403);
    Csrf::assert();
    try{(new PlanService())->registerFeature(Request::string('key'),Request::string('name'),Request::string('type','boolean'));}
    catch(InvalidArgumentException $e){Response::error($e->getMessage(),422);}
    Response::ok(['registered'=>true],201);
});
$router->post('/platform/plans/{id}/entitlements', static function (array $params): void {
    if (!Auth::check() || !Auth::isSuperAdmin()) Response::error('دسترسی مدیر پلتفرم لازم است.',403);
    Csrf::assert();
    $values=Request::input('entitlements',[]);
    if(!is_array($values))Response::error('Entitlements معتبر نیستند.',422);
    try{(new PlanService())->setEntitlements(route_int($params, 'id'),$values);}
    catch(InvalidArgumentException|DomainException $e){Response::error($e->getMessage(),422);}
    Response::ok(['updated'=>true]);
});
$router->post('/platform/plans/{id}/status', static function (array $params): void {
    if (!Auth::check() || !Auth::isSuperAdmin()) Response::error('دسترسی مدیر پلتفرم لازم است.',403);
    Csrf::assert();
    try{(new PlanService())->setStatus(route_int($params, 'id'),Request::string('status'),Request::input('active',true)===true);}
    catch(InvalidArgumentException|DomainException $e){Response::error($e->getMessage(),422);}
    Response::ok(['updated'=>true]);
});
$router->post('/platform/registry/{entity}/{id}/status', static function (array $params): void {
    if (!Auth::check() || !Auth::isSuperAdmin()) Response::error('دسترسی مدیر پلتفرم لازم است.',403);
    Csrf::assert();
    try{(new RegistryService())->setStatus((string)$params['entity'],route_int($params, 'id'),Request::string('status'));}
    catch(InvalidArgumentException|DomainException $e){Response::error($e->getMessage(),422);}
    Response::ok(['updated'=>true]);
});
$router->get('/catalog/industries', static function (): void {
    Response::ok(['industries' => (new CatalogService())->industries(true)]);
});
$router->get('/catalog/products', static function (): void {
    $industry = Request::query('industry');
    Response::ok(['products' => (new CatalogService())->products($industry !== '' ? $industry : null, true)]);
});
$router->get('/catalog/industries/{slug}/capabilities', static function (array $params): void {
    Response::ok(['capabilities'=>(new CatalogService())->industryCapabilities((string) $params['slug'],true)]);
});
$router->get('/catalog/plans', static function (): void {
    $product = Request::query('product');
    if ($product === '') Response::error('شناسه محصول الزامی است.', 422);
    Response::ok(['plans' => (new CatalogService())->plans($product, true)]);
});
$router->post('/tenants', static function (): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.', 401);
    Csrf::assert();
    if (Auth::isSuperAdmin()) Response::error('مدیر پلتفرم از مسیر مدیریت پلتفرم کسب‌وکار ایجاد می‌کند.', 403);
    $name = Request::string('name');
    $slug = Request::string('slug');
    $industry = Request::string('industry_slug');
    if ($name === '' || $slug === '' || $industry === '') Response::error('نام، شناسه و صنف الزامی است.', 422);
    try {
        $tenantId = (new TenantService())->create(Auth::id(), $name, $slug, $industry);
        Auth::selectTenant($tenantId);
    } catch (InvalidArgumentException $e) {
        Response::error($e->getMessage(), 422);
    } catch (DomainException $e) {
        Response::error($e->getMessage(), 422);
    } catch (PDOException $e) {
        Response::error('شناسه کسب‌وکار تکراری است یا ایجاد آن با محدودیت داده مواجه شد.', 409);
    }
    Response::ok(['user' => public_user(), 'tenant' => Auth::currentTenant(), 'csrf_token' => Csrf::token()], 201);
});

$router->post('/auth/tenant-context/clear', static function (): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.', 401);
    Csrf::assert();
    Auth::clearTenantSelection();
    Response::ok(['active_tenant_id' => Auth::tenantId(), 'csrf_token' => Csrf::token()]);
});

// ---------------------------------------------------------------------------
// Public menu
// ---------------------------------------------------------------------------
$renderMenu = static function (array $menu, ?int $tableId = null): void {
    $categories = (new Category())->forMenu((int) $menu['id'], true);
    $products   = (new Product())->forMenu((int) $menu['id']);

    $grouped = [];
    foreach ($products as $product) {
        $grouped[(int) $product['category_id']][] = [
            'id'               => (int) $product['id'],
            'name'             => (string) $product['name'],
            'description'      => (string) ($product['description'] ?? ''),
            'price'            => (int) $product['price'],
            'compare_at_price' => $product['compare_at_price'] === null ? null : (int) $product['compare_at_price'],
            'image'            => Product::imageUrl($product['image'] ?? null),
            'is_featured'      => (int) $product['is_featured'] === 1,
            'calories'         => $product['calories'] === null ? null : (int) $product['calories'],
            'allergens'        => (string) ($product['allergens'] ?? ''),
        ];
    }

    $categoryPayload = [];
    foreach ($categories as $category) {
        $id = (int) $category['id'];
        $categoryPayload[] = [
            'id'          => $id,
            'name'        => (string) $category['name'],
            'description' => (string) ($category['description'] ?? ''),
            'products'    => $grouped[$id] ?? [],
        ];
    }

    Response::ok([
        'tenant' => [
            'name'        => (string) $menu['tenant_name'],
            'slug'        => (string) $menu['tenant_slug'],
            'description' => (string) ($menu['tenant_description'] ?? ''),
            'phone'       => (string) ($menu['tenant_phone'] ?? ''),
            'address'     => (string) ($menu['tenant_address'] ?? ''),
            'logo'        => Product::imageUrl($menu['tenant_logo'] ?? null),
        ],
        'menu' => [
            'id'        => (int) $menu['id'],
            'name'      => (string) $menu['name'],
            'token'     => (string) $menu['qr_token'],
            'table_id'  => $tableId,
        ],
        'categories' => $categoryPayload,
    ]);
};

$router->get('/menu/{slug}', static function (array $params) use ($renderMenu): void {
    client_rate_limit('menu', 120, 60);

    $slug = (string) $params['slug'];
    $tenant = (new Tenant())->findBySlug($slug);
    if ($tenant === null || $tenant['status'] !== 'active') {
        Response::error('این منو در دسترس نیست.', 404);
    }

    $menu = (new Menu())->publishedDefaultForTenant((int) $tenant['id']);
    if ($menu === null) {
        Response::error('منوی منتشرشده‌ای برای این کسب‌وکار وجود ندارد.', 404);
    }

    $renderMenu($menu);
});

$router->get('/menu/qr/{token}', static function (array $params) use ($renderMenu): void {
    client_rate_limit('menu', 120, 60);

    $menu = (new Menu())->publishedByQr((string) $params['token']);
    if ($menu === null) {
        Response::error('این منو در دسترس نیست.', 404);
    }

    $renderMenu($menu);
});

// ---------------------------------------------------------------------------
// Orders (public)
// ---------------------------------------------------------------------------
$router->post('/orders', static function (): void {
    require_csrf_when_cookie();
    client_rate_limit('order', 8, 600, 1800);

    $slug = Request::string('tenant');
    $menuToken = Request::string('menu_token');
    $tableToken = Request::string('table_token');

    $menu = null;
    if ($menuToken !== '') {
        $menu = (new Menu())->publishedByQr($menuToken);
    } elseif ($slug !== '') {
        $tenant = (new Tenant())->findBySlug($slug);
        if ($tenant !== null && $tenant['status'] === 'active') {
            $menu = (new Menu())->publishedDefaultForTenant((int) $tenant['id']);
        }
    }

    if ($menu === null) {
        Response::error('منوی انتخابی معتبر نیست.', 404);
    }

    $tableId = null;
    if ($tableToken !== '') {
        $table = (new App\Models\DiningTable())->findByQr($tableToken, (int) $menu['tenant_id']);
        if ($table === null) {
            Response::error('میز انتخابی معتبر نیست.', 422);
        }
        $tableId = (int) $table['id'];
    }

    $result = OrderService::place(
        (int) $menu['tenant_id'],
        [
            'items'          => Request::input('items', []),
            'type'           => Request::string('type', 'dine_in'),
            'note'           => Request::string('note'),
            'customer_phone' => Request::string('customer_phone'),
            'customer_name'  => Request::string('customer_name'),
            'idempotency_key' => Request::string('idempotency_key'),
        ],
        (int) $menu['id'],
        $tableId
    );

    if (!$result['ok']) {
        Response::error((string) ($result['error'] ?? 'ثبت سفارش انجام نشد.'), 422);
    }

    $order = $result['order'];

    Response::ok([
        'order' => [
            'code'  => (string) $order['code'],
            'total' => (int) $order['total'],
            'type'  => (string) $order['type'],
        ],
    ], 201);
});

// ---------------------------------------------------------------------------
// Ads
// ---------------------------------------------------------------------------
$router->get('/ads', static function (): void {
    client_rate_limit('ads', 60, 60);

    $placement = Request::query('placement', 'app_home');
    if (!in_array($placement, Campaign::PLACEMENTS, true)) {
        Response::error('جایگاه تبلیغ نامعتبر است.', 422);
    }

    $ads = [];
    foreach ((new Campaign())->serving($placement, 5) as $campaign) {
        $ads[] = [
            'id'          => (int) $campaign['id'],
            'title'       => (string) $campaign['title'],
            'description' => (string) $campaign['description'],
            'image'       => Product::imageUrl($campaign['image'] ?? null),
            'cta_url'     => Security::safeUrl($campaign['cta_url'] ?? null),
            'tenant'      => (string) $campaign['tenant_name'],
            'tenant_slug' => (string) $campaign['tenant_slug'],
        ];
    }

    Response::ok(['ads' => $ads]);
});

$router->post('/ads/{id}/{event}', static function (array $params): void {
    require_csrf_when_cookie();
    client_rate_limit('ad-event', 60, 60);

    $id    = route_int($params, 'id');
    $event = (string) $params['event'];
    if ($id <= 0 || !in_array($event, ['impression', 'click'], true)) {
        Response::error('درخواست نامعتبر است.', 422);
    }

    $ipHash = Security::ipHash();

    // Deduplicate: one event per IP per campaign per hour.
    $duplicate = (int) Database::scalar(
        'SELECT COUNT(*) FROM ad_events
         WHERE campaign_id = ? AND type = ? AND ip_hash = ? AND created_at > NOW() - INTERVAL 1 HOUR',
        [$id, $event, $ipHash]
    );
    if ($duplicate > 0) {
        Response::ok(['tracked' => false]);
    }

    $tracked = Campaign::track($id, $event, $ipHash);
    Response::ok(['tracked' => $tracked]);
});

// ---------------------------------------------------------------------------
// Contact
// ---------------------------------------------------------------------------
$router->post('/contact', static function (): void {
    require_csrf_when_cookie();
    client_rate_limit('contact', 3, 3600, 3600);

    // Honeypot: real users never fill this hidden field.
    if (Request::string('website') !== '') {
        Response::ok(['message' => 'پیام دریافت شد.']);
    }

    $validated = Validator::validate(Request::all(), [
        'name'    => 'required|string|max:120',
        'contact' => 'required|string|max:190',
        'subject' => 'nullable|string|max:120',
        'message' => 'required|string|min:10|max:4000',
    ], [
        'name'    => 'نام',
        'contact' => 'ایمیل یا شماره تماس',
        'subject' => 'موضوع',
        'message' => 'متن پیام',
    ]);

    if (!$validated['valid']) {
        Response::error((string) reset($validated['errors']), 422, ['errors' => $validated['errors']]);
    }

    $contact = (string) $validated['data']['contact'];
    if (!filter_var($contact, FILTER_VALIDATE_EMAIL) && !preg_match('/^(?:0|\+?98)?9\d{9}$/', preg_replace('/[\s\-()]/', '', Validator::normaliseDigits($contact)) ?? '')) {
        Response::error('ایمیل یا شماره تماس معتبر نیست.', 422);
    }

    (new ContactMessage())->store($validated['data'], Security::ipHash(), Request::userAgent());

    Response::ok(['message' => 'پیامت رسید. به‌زودی پاسخ می‌دهیم.'], 201);
});


// Explicit CRM links for pilot operational records that do not use the vertical workflow sidecar endpoint.
$router->post('/tenant/products/{productId}/customer-crm/operational-links', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    try {
        $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
        $link=(new CustomerCRMService())->linkOperationalAggregate($context,Request::string('aggregate_type'),Request::int('record_id'),Request::int('customer_id'));
        Response::ok(['link'=>$link],201);
    } catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),409); }
    catch (PDOException $e) { Response::error('ارتباط CRM با محدودیت داده مواجه شد.',409); }
});

// Remaining industry vertical workflows (API-first; no Dashboard Engine dependency).
$router->get('/tenant/products/{productId}/industry-workflow', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    try {
        $context=current_tenant_product_context(route_int($params, 'productId'),Request::queryNonNegativeInt('branch_id', 0));
        Response::ok(['records'=>(new IndustryVerticalService())->list($context,(int)Request::query('limit','50'),Request::query('status')?:null)]);
    } catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),403); }
});
$router->post('/tenant/products/{productId}/industry-workflow', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    try {
        $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
        $id=(new IndustryVerticalService())->create($context,Request::all());
        Response::ok(['record_id'=>$id],201);
    } catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),403); }
    catch (PDOException $e) { Response::error('کد رکورد تکراری است یا داده با محدودیت پایگاه داده مواجه شد.',409); }
});
$router->get('/tenant/products/{productId}/industry-workflow/laundry/{recordId}/items', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    try {
        $context=current_tenant_product_context(route_int($params, 'productId'),Request::queryNonNegativeInt('branch_id', 0));
        Response::ok(['items'=>(new LaundryItemService())->listItems($context,route_int($params, 'recordId'))]);
    } catch (DomainException $e) { Response::error($e->getMessage(),404); }
});
$router->post('/tenant/products/{productId}/industry-workflow/laundry/{recordId}/items', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    try {
        $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
        Response::ok(['items'=>(new LaundryItemService())->addItems($context,route_int($params, 'recordId'),Request::input('items',[]))],201);
    } catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),409); }
    catch (PDOException $e) { Response::error('Laundry item label conflicts with existing intake data.',409); }
});
$router->post('/tenant/products/{productId}/industry-workflow/laundry/{recordId}/items/{itemId}/transition', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    try {
        $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
        Response::ok(['items'=>(new LaundryItemService())->transitionItem($context,route_int($params, 'recordId'),route_int($params, 'itemId'),Request::string('status'))]);
    } catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),409); }
});

$router->get('/tenant/products/{productId}/industry-workflow/{industry}/{recordId}/materials', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    try {
        $context=current_tenant_product_context(route_int($params, 'productId'),Request::queryNonNegativeInt('branch_id', 0));
        Response::ok(['material_plan'=>(new IndustryMaterialConsumptionService())->recipe($context,(string)$params['industry'],route_int($params, 'recordId'))]);
    } catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),403); }
});
$router->post('/tenant/products/{productId}/industry-workflow/{industry}/{recordId}/materials', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    try {
        $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
        $id=(new IndustryMaterialConsumptionService())->saveRecipe($context,(string)$params['industry'],route_int($params, 'recordId'),Request::input('lines',[]));
        Response::ok(['material_plan_id'=>$id],201);
    } catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),409); }
    catch (PDOException $e) { Response::error('Material plan conflicts with existing inventory data.',409); }
});

// Inventory-backed commerce orders for Apparel and Pet Shop. No payment state is exposed here.
$router->post('/tenant/products/{productId}/commerce/orders', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    try {
        $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
        $result=(new IndustryCommerceOrderService())->createOrder($context,Request::string('code'),Request::string('idempotency_key'),Request::input('lines',[]));
        Response::ok($result,201);
    } catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),409); }
    catch (PDOException $e) { Response::error('Commerce order conflicts with existing product or inventory data.',409); }
});
$router->get('/tenant/products/{productId}/commerce/orders/{orderId}', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    try {
        $context=current_tenant_product_context(route_int($params, 'productId'),Request::queryNonNegativeInt('branch_id', 0));
        Response::ok(['order'=>(new IndustryCommerceOrderService())->detail($context,route_int($params, 'orderId'))]);
    } catch (DomainException $e) { Response::error($e->getMessage(),404); }
});
$router->post('/tenant/products/{productId}/commerce/orders/{orderId}/transition', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    try {
        $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
        Response::ok(['order'=>(new IndustryCommerceOrderService())->transition($context,route_int($params, 'orderId'),Request::string('status'))]);
    } catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),409); }
});
$router->post('/tenant/products/{productId}/commerce/orders/{orderId}/returns', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    try {
        $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
        $result=(new IndustryCommerceOrderService())->returnItems($context,route_int($params, 'orderId'),Request::string('code'),Request::string('idempotency_key'),Request::input('lines',[]));
        Response::ok($result,201);
    } catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),409); }
    catch (PDOException $e) { Response::error('Commerce return conflicts with existing order or inventory data.',409); }
});

// Phase 4.5 typed sub-domain workflows. Kind schemas and transitions are server allow-listed.
$router->get('/tenant/products/{productId}/industry-domain/{industry}/{kind}', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    try {
        $context=current_tenant_product_context(route_int($params, 'productId'),Request::queryNonNegativeInt('branch_id', 0));
        $parent=Request::query('parent_record_id',null);
        Response::ok(['records'=>(new Phase45DomainService())->list($context,(string)$params['industry'],(string)$params['kind'],$parent===null?null:(int)$parent,Request::int('limit',100))]);
    } catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),403); }
});
$router->put('/tenant/products/{productId}/industry-domain/{industry}/{kind}/{recordId}', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    try {
        $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
        Response::ok(['record'=>(new Phase45DomainService())->update($context,(string)$params['industry'],(string)$params['kind'],route_int($params, 'recordId'),Request::all())]);
    } catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),409); }
    catch (PDOException $e) { Response::error('ویرایش رکورد دامنه‌ای با محدودیت داده مواجه شد.',409); }
});
$router->post('/tenant/products/{productId}/industry-domain/{industry}/{kind}', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    try {
        $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
        Response::ok(['record'=>(new Phase45DomainService())->create($context,(string)$params['industry'],(string)$params['kind'],Request::all())],201);
    } catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),409); }
    catch (PDOException $e) { Response::error('ثبت رکورد دامنه‌ای با محدودیت داده مواجه شد.',409); }
});
$router->post('/tenant/products/{productId}/industry-domain/service-company/service-mission/{recordId}/reassign', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    try {
        $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
        Response::ok(['record'=>(new Phase45DomainService())->reassignMissionStaff($context,route_int($params, 'recordId'),Request::input('staff_ids',[]))]);
    } catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),409); }
    catch (PDOException $e) { Response::error('تخصیص مجدد نیرو با محدودیت داده مواجه شد.',409); }
});
$router->post('/tenant/products/{productId}/industry-domain/{industry}/{kind}/{recordId}/transition', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    try {
        $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
        Response::ok(['record'=>(new Phase45DomainService())->transition($context,(string)$params['industry'],(string)$params['kind'],route_int($params, 'recordId'),Request::string('status'))]);
    } catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),409); }
    catch (PDOException $e) { Response::error('تغییر وضعیت رکورد با محدودیت داده مواجه شد.',409); }
});

$router->post('/tenant/products/{productId}/gym/memberships/{membershipId}/renew', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    try {
        $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
        Response::ok(['membership'=>(new IndustryVerticalService())->renewMembership($context,route_int($params, 'membershipId'),Request::int('plan_record_id'),Request::string('starts_at'))]);
    } catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),409); }
    catch (PDOException $e) { Response::error('تمدید عضویت با محدودیت داده مواجه شد.',409); }
});

// Phase 4.5: atomic gym member entry/exit backed by the append-only audit stream.
$router->post('/tenant/products/{productId}/gym/memberships/{membershipId}/check-in', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    try {
        $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
        Response::ok(['attendance'=>(new IndustryVerticalService())->checkInMember($context,route_int($params, 'membershipId'))],201);
    } catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),409); }
    catch (PDOException $e) { Response::error('Gym check-in conflicts with current membership state.',409); }
});
$router->post('/tenant/products/{productId}/gym/memberships/{membershipId}/check-out', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    try {
        $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
        Response::ok(['attendance'=>(new IndustryVerticalService())->checkOutMember($context,route_int($params, 'membershipId'))]);
    } catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),409); }
    catch (PDOException $e) { Response::error('Gym check-out conflicts with current membership state.',409); }
});

$router->get('/tenant/products/{productId}/industry-workflow/{recordId}/history', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    try {
        $context=current_tenant_product_context(route_int($params, 'productId'),Request::queryNonNegativeInt('branch_id', 0));
        $definition=(new IndustryVerticalService())->dashboardDefinition($context);
        if ($definition === null) {
            Response::error('جریان عملیاتی برای این محصول تعریف نشده است.',404);
            return;
        }
        $history=(new \App\Services\WorkflowReportingService())->historyPage(
            $context,
            (string)$definition['subject_type'],
            route_int($params, 'recordId'),
            25,
            Request::int('before_id',0)
        );
        Response::ok(['history'=>$history]);
    } catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error('دسترسی به تاریخچه مجاز نیست.',403); }
});

$router->get('/tenant/products/{productId}/industry-workflow/{recordId}', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    try {
        $context=current_tenant_product_context(route_int($params, 'productId'),Request::queryNonNegativeInt('branch_id', 0));
        Response::ok(['record'=>(new IndustryVerticalService())->detail($context,route_int($params, 'recordId'))]);
    } catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),404); }
});
$router->put('/tenant/products/{productId}/industry-workflow/{recordId}', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    try {
        $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
        Response::ok(['record'=>(new IndustryVerticalService())->update($context,route_int($params, 'recordId'),Request::all())]);
    } catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),409); }
    catch (PDOException $e) { Response::error('ویرایش رکورد با محدودیت داده مواجه شد.',409); }
});

$router->post('/tenant/products/{productId}/industry-workflow/{recordId}/transition', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    try {
        $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
        (new IndustryVerticalService())->transition($context,route_int($params, 'recordId'),Request::string('status'));
        Response::ok(['updated'=>true]);
    } catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),403); }
});

$router->get('/tenant/products/{productId}/industry-workflow/{recordId}/links', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    try {
        $context=current_tenant_product_context(route_int($params, 'productId'),Request::queryNonNegativeInt('branch_id', 0));
        Response::ok(['links'=>(new IndustryVerticalService())->operationalLinks($context,route_int($params, 'recordId'))]);
    } catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),403); }
});
$router->post('/tenant/products/{productId}/industry-workflow/{recordId}/links', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    try {
        $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
        $links=(new IndustryVerticalService())->linkOperationalReferences($context,route_int($params, 'recordId'),Request::all());
        Response::ok(['links'=>$links]);
    } catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),409); }
    catch (PDOException $e) { Response::error('ارتباط عملیاتی با محدودیت داده مواجه شد.',409); }
});

$router->post('/tenant/products/{productId}/industry-workflow/{recordId}/links/booking', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    try {
        $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
        $links=(new BookingVerticalService())->linkWorkflowBooking($context,route_int($params, 'recordId'),Request::all());
        Response::ok(['links'=>$links],201);
    } catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),409); }
    catch (PDOException $e) { Response::error('رزرو با محدودیت داده مواجه شد.',409); }
});


$router->get('/tenant/products/{productId}/industry-workflow/{recordId}/links/production', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    try {
        $context=current_tenant_product_context(route_int($params, 'productId'),Request::queryNonNegativeInt('branch_id', 0));
        Response::ok(['production_link'=>(new IndustryVerticalService())->productionLink($context,route_int($params, 'recordId'))]);
    } catch (DomainException $e) { Response::error($e->getMessage(),403); }
});
$router->post('/tenant/products/{productId}/industry-workflow/{recordId}/links/production', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    try {
        $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
        $link=(new IndustryVerticalService())->linkProductionRecipe($context,route_int($params, 'recordId'),Request::int('recipe_id'));
        Response::ok(['production_link'=>$link],201);
    } catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),409); }
    catch (PDOException $e) { Response::error('Production recipe link conflicts with an existing record.',409); }
});

$router->post('/tenant/products/{productId}/industry-workflow/inventory/backfill', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    try {
        $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
        $confirmation=Request::input('confirm',false);
        $confirmed=$confirmation===true||$confirmation===1||$confirmation==='1';
        $result=(new IndustryVerticalService())->backfillLegacyInventory($context,Request::input('units_by_record',[]),(int)Request::input('limit',100),(int)Request::input('after_id',0),$confirmed);
        Response::ok(['backfill'=>$result]);
    } catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),409); }
});

$router->get('/tenant/products/{productId}/industry-workflow/{recordId}/links/inventory', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    try {
        $context=current_tenant_product_context(route_int($params, 'productId'),Request::queryNonNegativeInt('branch_id', 0));
        Response::ok(['inventory_link'=>(new IndustryVerticalService())->inventoryLink($context,route_int($params, 'recordId'))]);
    } catch (DomainException $e) { Response::error($e->getMessage(),403); }
});
$router->post('/tenant/products/{productId}/industry-workflow/{recordId}/links/inventory', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    try {
        $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
        $link=(new IndustryVerticalService())->linkInventoryItem($context,route_int($params, 'recordId'),Request::int('inventory_item_id'));
        Response::ok(['inventory_link'=>$link],201);
    } catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),409); }
    catch (PDOException $e) { Response::error('Inventory link conflicts with an existing record.',409); }
});

// Phase 4.4: explicit Trip/Departure capacity and Hotel room operations.
$router->get('/tenant/products/{productId}/travel/resources', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    try {
        $context=current_tenant_product_context(route_int($params, 'productId'),Request::queryNonNegativeInt('branch_id', 0));
        Response::ok(['resources'=>(new BookingVerticalService())->dashboardDepartureResources($context)]);
    } catch (DomainException $e) { Response::error($e->getMessage(),403); }
});
$router->get('/tenant/products/{productId}/travel/customers', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    try {
        $context=current_tenant_product_context(route_int($params, 'productId'),Request::queryNonNegativeInt('branch_id', 0));
        Response::ok(['customers'=>(new BookingVerticalService())->dashboardCustomers($context)]);
    } catch (DomainException $e) { Response::error($e->getMessage(),403); }
});
$router->get('/tenant/products/{productId}/travel/trips', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    try {
        $context=current_tenant_product_context(route_int($params, 'productId'),Request::queryNonNegativeInt('branch_id', 0));
        Response::ok(['trips'=>(new BookingVerticalService())->trips($context)]);
    } catch (DomainException $e) { Response::error($e->getMessage(),403); }
});
$router->post('/tenant/products/{productId}/travel/trips', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    try {
        $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
        Response::ok(['trip_id'=>(new BookingVerticalService())->createTrip($context,Request::all())],201);
    } catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),403); }
    catch (PDOException $e) { Response::error('Trip code conflicts with an existing record.',409); }
});
$router->get('/tenant/products/{productId}/travel/trips/{tripId}/departures', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    try {
        $context=current_tenant_product_context(route_int($params, 'productId'),Request::queryNonNegativeInt('branch_id', 0));
        Response::ok(['departures'=>(new BookingVerticalService())->departures($context,route_int($params, 'tripId'))]);
    } catch (DomainException $e) { Response::error($e->getMessage(),404); }
});
$router->post('/tenant/products/{productId}/travel/trips/{tripId}/departures', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    try {
        $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
        Response::ok(['departure_id'=>(new BookingVerticalService())->createDeparture($context,route_int($params, 'tripId'),Request::all())],201);
    } catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),409); }
    catch (PDOException $e) { Response::error('Departure conflicts with an existing trip or Resource.',409); }
});
$router->post('/tenant/products/{productId}/travel/departures/{departureId}/bookings', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    try {
        $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
        Response::ok((new BookingVerticalService())->bookDeparture($context,route_int($params, 'departureId'),Request::all()),201);
    } catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),409); }
    catch (PDOException $e) { Response::error('Departure capacity or idempotency constraint rejected the booking.',409); }
});
$router->post('/tenant/products/{productId}/travel/bookings/{bookingId}/cancel', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    try {
        $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
        (new BookingVerticalService())->cancelDepartureBooking($context,route_int($params, 'bookingId'),Request::string('reason'));
        Response::ok(['canceled'=>true]);
    } catch (DomainException $e) { Response::error($e->getMessage(),409); }
});
$router->get('/tenant/products/{productId}/hotel/rooms/{resourceId}/housekeeping', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    try {
        $context=current_tenant_product_context(route_int($params, 'productId'),Request::queryNonNegativeInt('branch_id', 0));
        Response::ok(['housekeeping'=>(new BookingVerticalService())->housekeeping($context,route_int($params, 'resourceId'))]);
    } catch (DomainException $e) { Response::error($e->getMessage(),404); }
});
$router->post('/tenant/products/{productId}/hotel/rooms/{resourceId}/housekeeping', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    try {
        $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
        (new BookingVerticalService())->setHousekeeping($context,route_int($params, 'resourceId'),Request::string('status'),Request::string('note'));
        Response::ok(['updated'=>true]);
    } catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),409); }
});

// Education: bind class sessions to actual classroom/instructor Resources.
$router->post('/tenant/products/{productId}/education/classes/{classId}/booking', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    try {
        $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
        Response::ok(['booking'=>(new EducationService())->linkClassBooking($context,route_int($params, 'classId'),Request::all())],201);
    } catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),409); }
    catch (PDOException $e) { Response::error('Class resource allocation conflicts with an existing booking.',409); }
});
$router->post('/tenant/products/{productId}/education/classes/{classId}/transition', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    try {
        $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
        (new EducationService())->transitionClass($context,route_int($params, 'classId'),Request::string('status'),Request::string('reason'));
        Response::ok(['updated'=>true]);
    } catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),409); }
});
$router->post('/tenant/products/{productId}/education/enrollments/{enrollmentId}/transfer', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    try {
        $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
        $id=(new EducationService())->transferEnrollment($context,route_int($params, 'enrollmentId'),Request::int('target_class_id'));
        Response::ok(['enrollment_id'=>$id]);
    } catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),409); }
    catch (PDOException $e) { Response::error('Enrollment transfer conflicts with an existing class enrollment.',409); }
});

$router->post('/tenant/products/{productId}/industry-workflow/{recordId}/reschedule', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    try {
        $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
        (new BookingVerticalService())->rescheduleWorkflowRecord($context,route_int($params, 'recordId'),Request::all());
        Response::ok(['rescheduled'=>true]);
    } catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),409); }
});

$router->post('/tenant/products/{productId}/salon/appointments/{appointmentId}/reschedule', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    try {
        $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
        (new SalonService())->rescheduleAppointment($context,route_int($params, 'appointmentId'),Request::string('starts_at'));
        Response::ok(['rescheduled'=>true]);
    } catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),409); }
});

$router->post('/tenant/products/{productId}/salon/staff/{staffId}/shifts', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    try {
        $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
        $id=(new SalonService())->addStaffShift($context,route_int($params, 'staffId'),Request::int('weekday'),Request::string('opens_at'),Request::string('closes_at'));
        Response::ok(['shift_id'=>$id],201);
    } catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),409); }
});

$router->post('/tenant/products/{productId}/travel/departures/{departureId}/transition', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    try {
        $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
        (new BookingVerticalService())->transitionDeparture($context,route_int($params, 'departureId'),Request::string('status'),Request::string('reason'));
        Response::ok(['updated'=>true]);
    } catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),409); }
});

$router->get('/tenant/products/{productId}/travel/departures/{departureId}/manifest', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    try {
        $context=current_tenant_product_context(route_int($params, 'productId'),Request::queryNonNegativeInt('branch_id', 0));
        Response::ok((new BookingVerticalService())->manifest($context,route_int($params, 'departureId')));
    } catch (DomainException $e) { Response::error($e->getMessage(),404); }
});

$router->post('/tenant/products/{productId}/education/students/{studentId}/customer', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    Csrf::assert();
    try {
        $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
        Response::ok((new EducationService())->linkStudentCustomer($context,route_int($params, 'studentId'),Request::int('customer_id')));
    } catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),409); }
});

$router->get('/tenant/products/{productId}/clinic/services', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    try {$context=current_tenant_product_context(route_int($params, 'productId'),Request::queryNonNegativeInt('branch_id', 0));Response::ok(['services'=>(new BookingVerticalService())->clinicServices($context)]);}
    catch (DomainException $e) { Response::error($e->getMessage(),403); }
});
$router->post('/tenant/products/{productId}/clinic/services', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);Csrf::assert();
    try {$context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));Response::ok(['service_id'=>(new BookingVerticalService())->createClinicService($context,Request::all())],201);}
    catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),403); }
    catch (PDOException $e) { Response::error('Clinic service code already exists.',409); }
});
$router->get('/tenant/products/{productId}/veterinary/services', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    try {$context=current_tenant_product_context(route_int($params, 'productId'),Request::queryNonNegativeInt('branch_id', 0));Response::ok(['services'=>(new BookingVerticalService())->veterinaryServices($context)]);}
    catch (DomainException $e) { Response::error($e->getMessage(),403); }
});
$router->post('/tenant/products/{productId}/veterinary/services', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);Csrf::assert();
    try {$context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));Response::ok(['service_id'=>(new BookingVerticalService())->createVeterinaryService($context,Request::all())],201);}
    catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),403); }
    catch (PDOException $e) { Response::error('Veterinary service code already exists.',409); }
});
$router->get('/tenant/products/{productId}/event-venue/packages', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    try {$context=current_tenant_product_context(route_int($params, 'productId'),Request::queryNonNegativeInt('branch_id', 0));Response::ok(['packages'=>(new BookingVerticalService())->eventVenuePackages($context)]);}
    catch (DomainException $e) { Response::error($e->getMessage(),403); }
});
$router->post('/tenant/products/{productId}/event-venue/packages', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);Csrf::assert();
    try {$context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));Response::ok(['package_id'=>(new BookingVerticalService())->createEventVenuePackage($context,Request::all())],201);}
    catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),403); }
    catch (PDOException $e) { Response::error('Event package code already exists.',409); }
});
$router->get('/tenant/products/{productId}/photography/packages', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    try {$context=current_tenant_product_context(route_int($params, 'productId'),Request::queryNonNegativeInt('branch_id', 0));Response::ok(['packages'=>(new BookingVerticalService())->photographyPackages($context)]);}
    catch (DomainException $e) { Response::error($e->getMessage(),403); }
});
$router->post('/tenant/products/{productId}/photography/packages', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);Csrf::assert();
    try {$context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));Response::ok(['package_id'=>(new BookingVerticalService())->createPhotographyPackage($context,Request::all())],201);}
    catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),403); }
    catch (PDOException $e) { Response::error('Photography package code already exists.',409); }
});
$router->get('/tenant/products/{productId}/hotel/rooms/{resourceId}/profile', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);
    try {$context=current_tenant_product_context(route_int($params, 'productId'),Request::queryNonNegativeInt('branch_id', 0));Response::ok(['profile'=>(new BookingVerticalService())->hotelRoomProfile($context,route_int($params, 'resourceId'))]);}
    catch (DomainException $e) { Response::error($e->getMessage(),404); }
});
$router->post('/tenant/products/{productId}/hotel/rooms/{resourceId}/profile', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);Csrf::assert();
    try {$context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));Response::ok(['profile_id'=>(new BookingVerticalService())->registerHotelRoomProfile($context,route_int($params, 'resourceId'),Request::all())],201);}
    catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),409); }
    catch (PDOException $e) { Response::error('Hotel room profile already exists.',409); }
});

$router->post('/tenant/products/{productId}/travel/departures/{departureId}/reschedule', static function (array $params): void {
    if (!Auth::check()) Response::error('وارد نشده‌ای.',401);Csrf::assert();
    try {
        $context=current_tenant_product_context(route_int($params, 'productId'),Request::nonNegativeInt('branch_id'));
        (new BookingVerticalService())->rescheduleDeparture($context,route_int($params, 'departureId'),Request::string('departure_at'),Request::string('arrival_at'));
        Response::ok(['rescheduled'=>true]);
    } catch (InvalidArgumentException $e) { Response::error($e->getMessage(),422); }
    catch (DomainException $e) { Response::error($e->getMessage(),409); }
});

$router->fallback(static function (): void {
    Response::error('مسیر API پیدا نشد.', 404);
});

$router->dispatch(Request::method(), Request::path());
