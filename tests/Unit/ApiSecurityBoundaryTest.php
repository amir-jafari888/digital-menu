<?php
declare(strict_types=1);

if (!function_exists('config')) {
    function config(?string $key = null, mixed $default = null): mixed
    {
        if ($key === 'app.url') return (string) (getenv('TEST_APP_URL') ?: '');
        if ($key === 'security.trusted_proxies') return [];
        return $default;
    }
}

spl_autoload_register(static function (string $class): void {
    $prefix = 'App\\\\';
    if (!str_starts_with($class, $prefix)) return;
    $file = dirname(__DIR__, 2) . '/app/' . str_replace('\\\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) require $file;
});

$assert = static function (bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
};

$_SERVER['HTTPS'] = 'on';
$_SERVER['HTTP_HOST'] = 'dashboard.example.test';
$_SERVER['SERVER_NAME'] = 'dashboard.example.test';
$_SERVER['HTTP_ORIGIN'] = 'https://dashboard.example.test';
putenv('TEST_APP_URL=');
$assert(\\App\\Core\\Csrf::sameOrigin(), 'Same scheme/host/default port must be accepted.');

$_SERVER['HTTP_ORIGIN'] = 'https://dashboard.example.test:8443';
$assert(!\\App\\Core\\Csrf::sameOrigin(), 'A different port must be rejected.');
$_SERVER['HTTP_ORIGIN'] = 'http://dashboard.example.test';
$assert(!\\App\\Core\\Csrf::sameOrigin(), 'A different scheme must be rejected.');
$_SERVER['HTTP_ORIGIN'] = 'https://attacker.example.test';
$assert(!\\App\\Core\\Csrf::sameOrigin(), 'A different host must be rejected.');
unset($_SERVER['HTTP_ORIGIN'], $_SERVER['HTTP_REFERER']);
$assert(\\App\\Core\\Csrf::sameOrigin(), 'Missing Origin/Referer remains compatible with token-only clients.');

putenv('TEST_APP_URL=https://dashboard.example.test/app');
$_SERVER['HTTP_ORIGIN'] = 'https://dashboard.example.test';
$assert(\\App\\Core\\Csrf::sameOrigin(), 'Configured application URL must compare by origin, not path.');
$_SERVER['HTTP_ORIGIN'] = 'https://alias.example.test';
$assert(!\\App\\Core\\Csrf::sameOrigin(), 'Configured APP_URL must not be broadened by an arbitrary Host header.');
putenv('TEST_APP_URL=');

$api = file_get_contents(dirname(__DIR__, 2) . '/api/index.php');
$assert(is_string($api), 'API front controller must be readable.');
preg_match_all('/\\$router->(post|put|delete|any)\\(\\'([^\\']+)\\'/i', $api, $matches, PREG_OFFSET_CAPTURE);
$writeRoutes = $matches[0] ?? [];
$assert(count($writeRoutes) > 0, 'API write routes must be inventoried.');
foreach ($writeRoutes as $route) {
    $start = $route[1];
    $next = strpos($api, '$router->', $start + strlen($route[0]));
    $handler = substr($api, $start, $next === false ? null : $next - $start);
    $path = $matches[2][array_search($route, $writeRoutes, true)][0] ?? '';
    $assert(
        str_contains($handler, 'Csrf::assert()') || str_contains($handler, 'require_csrf_when_cookie()'),
        'Write route is missing CSRF enforcement: ' . $path
    );
}
$assert(str_contains($api, "RateLimiter::attempt('api:global:'"), 'Every API request must pass through the shared global rate limit.');

$tenantContext = file_get_contents(dirname(__DIR__, 2) . '/app/Core/TenantContext.php');
$assert(is_string($tenantContext) && str_contains($tenantContext, 'tm.user_id=? AND tm.tenant_id=?') && str_contains($tenantContext, 'membership_branch_scopes'), 'Tenant context must bind membership and selected branch to the authenticated tenant.');

$idempotency = file_get_contents(dirname(__DIR__, 2) . '/app/Dashboard/DashboardActionIdempotencyStore.php');
$assert(is_string($idempotency) && str_contains($idempotency, 'tenant_id=? AND product_id=? AND branch_id=? AND user_id=? AND action_id=? AND idempotency_key=?'), 'Idempotency lookup must be scoped by tenant, product, branch, user and action.');

echo "API security boundary tests passed.\\n";
