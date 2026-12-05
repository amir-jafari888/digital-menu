<?php
declare(strict_types=1);

if (!function_exists('config')) {
    function config(?string $key = null, mixed $default = null): mixed
    {
        if ($key === 'app.url') return (string) (getenv('TEST_APP_URL') ?: '');
        if ($key === 'app.key') return str_repeat('k', 32);
        if ($key === 'security.trusted_proxies') return getenv('TEST_TRUSTED_PROXY') ? [getenv('TEST_TRUSTED_PROXY')] : [];
        if ($key === 'session') return ['name'=>'MENUCHI_TEST_SESSION','idle'=>300,'absolute'=>600];
        return $default;
    }
}

spl_autoload_register(static function (string $class): void {
    $prefix = 'App\\';
    if (!str_starts_with($class, $prefix)) return;
    $file = dirname(__DIR__, 2) . '/app/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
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
$assert(\App\Core\Csrf::sameOrigin(), 'Same scheme/host/default port must be accepted.');

$_SERVER['HTTP_ORIGIN'] = 'https://dashboard.example.test:8443';
$assert(!\App\Core\Csrf::sameOrigin(), 'A different port must be rejected.');
$_SERVER['HTTP_ORIGIN'] = 'http://dashboard.example.test';
$assert(!\App\Core\Csrf::sameOrigin(), 'A different scheme must be rejected.');
$_SERVER['HTTP_ORIGIN'] = 'https://attacker.example.test';
$assert(!\App\Core\Csrf::sameOrigin(), 'A different host must be rejected.');
unset($_SERVER['HTTP_ORIGIN'], $_SERVER['HTTP_REFERER']);
$assert(\App\Core\Csrf::sameOrigin(), 'Missing Origin/Referer remains compatible with token-only clients.');
$_SERVER['HTTP_REFERER'] = 'https://attacker.example.test/form';
$assert(!\App\Core\Csrf::sameOrigin(), 'A foreign Referer must be rejected when Origin is absent.');
$_SERVER['HTTP_ORIGIN'] = '';
$assert(!\App\Core\Csrf::sameOrigin(), 'An empty Origin must not bypass a foreign Referer.');
$_SERVER['HTTP_REFERER'] = 'https://dashboard.example.test/form';
$assert(\App\Core\Csrf::sameOrigin(), 'A same-origin Referer must be accepted when Origin is absent.');
unset($_SERVER['HTTP_REFERER'], $_SERVER['HTTP_ORIGIN']);


putenv('TEST_APP_URL=https://dashboard.example.test/app');
$_SERVER['HTTP_ORIGIN'] = 'https://dashboard.example.test';
$assert(\App\Core\Csrf::sameOrigin(), 'Configured application URL must compare by origin, not path.');
$_SERVER['HTTPS'] = 'off';
$_SERVER['SERVER_PORT'] = '80';
$_SERVER['REMOTE_ADDR'] = '10.0.0.1';
$_SERVER['HTTP_X_FORWARDED_PROTO'] = 'https';
putenv('TEST_TRUSTED_PROXY=10.0.0.1');
$assert(\App\Core\Security::isHttps(), 'HTTPS from a configured reverse proxy must be trusted.');
$_SERVER['REMOTE_ADDR'] = '203.0.113.20';
$assert(!\App\Core\Security::isHttps(), 'Forwarded HTTPS from an untrusted peer must be ignored.');
unset($_SERVER['HTTP_X_FORWARDED_PROTO'], $_SERVER['REMOTE_ADDR'], $_SERVER['SERVER_PORT']);
putenv('TEST_TRUSTED_PROXY=');
$_SERVER['HTTPS'] = 'on';
$_SERVER['HTTP_ORIGIN'] = 'https://alias.example.test';
$assert(!\App\Core\Csrf::sameOrigin(), 'Configured APP_URL must not be broadened by an arbitrary Host header.');
putenv('TEST_APP_URL=');

$api = file_get_contents(dirname(__DIR__, 2) . '/api/index.php');
$assert(is_string($api), 'API front controller must be readable.');
$assert(!preg_match('/\\(int\\)\\s*\\$params\\[/', $api), 'API route IDs must not use permissive integer casts.');
$assert(str_contains($api, 'RouteParam::positiveInt'), 'API route IDs must use the strict shared parser.');
$assert(\App\Core\Request::parseIntValue('123') === 123, 'Canonical integer request values must parse.');
$assert(\App\Core\Request::parseIntValue('۱۲۳') === 123, 'Persian digit integer values must normalize safely.');
foreach (['1abc', '1.5', '00', '99999999999999999999', true, []] as $invalidInteger) {
    try {
        \App\Core\Request::parseIntValue($invalidInteger);
        throw new RuntimeException('Invalid integer request value was accepted.');
    } catch (\App\Core\InvalidRequestException) {
        // Expected: integer request values must be canonical and bounded.
    }
}
$_GET['branch_id'] = '12abc';
try {
    \App\Core\Request::queryInt('branch_id', 0);
    throw new RuntimeException('Malformed branch_id query value was accepted.');
} catch (\App\Core\InvalidRequestException) {
    // Expected: branch identifiers must not be permissively cast.
}
unset($_GET['branch_id']);
$_GET['branch_id'] = '-1';
try {
    \App\Core\Request::queryNonNegativeInt('branch_id', 0);
    throw new RuntimeException('Negative branch_id query value was accepted.');
} catch (\App\Core\InvalidRequestException) {
    // Expected: branch identifiers cannot be negative.
}
unset($_GET['branch_id']);
$_POST['branch_id'] = '-1';
try {
    \App\Core\Request::nonNegativeInt('branch_id', 0);
    throw new RuntimeException('Negative branch_id body value was accepted.');
} catch (\App\Core\InvalidRequestException) {
    // Expected: branch identifiers cannot be negative.
}
unset($_POST['branch_id']);
$assert(\App\Core\Request::decodeJsonBody('{"name":"test","enabled":true}') === ['name' => 'test', 'enabled' => true], 'Valid JSON objects must be decoded.');
foreach (['{invalid', 'true', 'null', '"scalar"'] as $invalidJson) {
    try {
        \App\Core\Request::decodeJsonBody($invalidJson);
        throw new RuntimeException('Invalid JSON body was accepted.');
    } catch (\App\Core\InvalidRequestException) {
        // Expected: malformed and scalar JSON bodies are not object-like payloads.
    }
}
try {
    \App\Core\Request::decodeJsonBody(str_repeat('x', 262145));
    throw new RuntimeException('Oversized JSON body was accepted.');
} catch (\App\Core\PayloadTooLargeException) {
    // Expected: request body size is bounded.
}
$assert(\App\Core\RouteParam::positiveInt('123') === 123, 'A valid positive route ID must parse.');
foreach (['0', '-1', '12abc', '1.5', '99999999999999999999', ''] as $invalidRouteId) {
    try {
        \App\Core\RouteParam::positiveInt($invalidRouteId);
        throw new RuntimeException('Invalid route ID was accepted: ' . $invalidRouteId);
    } catch (InvalidArgumentException) {
        // Expected: path identifiers must be canonical positive integers.
    }
}
preg_match_all('~\$router->(post|put|delete|any)\(\'([^\']+)\'~i', $api, $matches, PREG_OFFSET_CAPTURE);
$writeRoutes = $matches[0] ?? [];
$assert(count($writeRoutes) > 0, 'API write routes must be inventoried.');
$allRouteCount = preg_match_all('~\$router->(get|post|put|delete|any)\(\'([^\']+)\'~i', $api, $routeMatches, PREG_OFFSET_CAPTURE);
$assert($allRouteCount > 0, 'All API routes must be inventoried.');
$allowedPublicReads = ['/', '/catalog/industries', '/catalog/products', '/catalog/industries/{slug}/capabilities', '/catalog/plans', '/ads', '/health', '/menu/{slug}', '/menu/qr/{token}', '/public/documents/{token}'];
$allowedPublicWrites = ['/auth/login', '/auth/logout', '/orders', '/ads/{id}/{event}', '/contact'];
foreach ($routeMatches[0] as $index => $route) {
    $start = $route[1];
    $next = strpos($api, '$router->', $start + strlen($route[0]));
    $handler = substr($api, $start, $next === false ? null : $next - $start);
    $path = $routeMatches[2][$index][0] ?? '';
    $method = $routeMatches[1][$index][0] ?? '';
    if (str_contains($path, '{productId}')) {
        $assert(str_contains($handler, 'current_tenant_product_context('), 'Product route bypasses the shared tenant/product/branch gate: ' . $path);
    }
    if ($method === 'get' && !str_contains($handler, 'Auth::check()')) {
        $assert(in_array($path, $allowedPublicReads, true), 'Unexpected unauthenticated GET route: ' . $path);
    }
    if (in_array($method, ['post', 'put', 'delete', 'any'], true) && !str_contains($handler, 'Auth::check()')) {
        $assert(in_array($path, $allowedPublicWrites, true), 'Unexpected unauthenticated write route: ' . $path);
    }
}
foreach ($writeRoutes as $index => $route) {
    $start = $route[1];
    $next = strpos($api, '$router->', $start + strlen($route[0]));
    $handler = substr($api, $start, $next === false ? null : $next - $start);
    $path = $matches[2][$index][0] ?? '';
    $assert(
        str_contains($handler, 'Csrf::assert()') || str_contains($handler, 'require_csrf_when_cookie()'),
        'Write route is missing CSRF enforcement: ' . $path
    );
}
$assert(str_contains($api, "RateLimiter::attempt('api:global:'"), 'Every API request must pass through the shared global rate limit.');
$assert(str_contains($api, 'if (!Csrf::sameOrigin())'), 'Unauthenticated public write routes must still reject foreign browser origins.');
$rateLimiter = file_get_contents(dirname(__DIR__, 2) . '/app/Core/RateLimiter.php');
$assert(is_string($rateLimiter) && str_contains($rateLimiter, 'api:global:'), 'The shared API limiter must fail closed if its store fails.');
$bootstrap = file_get_contents(dirname(__DIR__, 2) . '/app/bootstrap.php');
$assert(is_string($bootstrap) && str_contains($bootstrap, "X-Request-ID") && str_contains($bootstrap, 'MENUCHI_REQUEST_ID'), 'Unhandled API errors must expose a server-owned correlation ID.');
$_SERVER['MENUCHI_REQUEST_ID'] = str_repeat('a', 32);
$assert(\App\Core\Request::id() === str_repeat('a', 32), 'Request ID accessor must accept only the server-generated hexadecimal format.');
$response = file_get_contents(dirname(__DIR__, 2) . '/app/Core/Response.php');
$assert(is_string($response) && str_contains($response, "Request::id()") && str_contains($response, "request_id"), 'All JSON responses must include the request correlation ID.');
unset($_SERVER['MENUCHI_REQUEST_ID']);

$tenantContext = file_get_contents(dirname(__DIR__, 2) . '/app/Core/TenantContext.php');
$assert(is_string($tenantContext) && str_contains($tenantContext, 'tm.user_id=? AND tm.tenant_id=?') && str_contains($tenantContext, 'membership_branch_scopes') && str_contains($tenantContext, 'assertCurrent'), 'Tenant context must bind membership and selected branch to the authenticated tenant and expose current-context verification.');

$idempotency = file_get_contents(dirname(__DIR__, 2) . '/app/Dashboard/DashboardActionIdempotencyStore.php');
$assert(is_string($idempotency) && str_contains($idempotency, 'tenant_id=? AND product_id=? AND branch_id=? AND user_id=? AND action_id=? AND idempotency_key=?'), 'Idempotency lookup must be scoped by tenant, product, branch, user and action.');

// Native session idle and absolute expiry must invalidate the old identity and rotate its ID.
$_SERVER['HTTPS'] = 'on';
$_SERVER['HTTP_USER_AGENT'] = 'menu-chi-session-boundary-test';
$runSessionExpiryCase = static function (string $mode) use ($assert): void {
    $session = \App\Core\Session::class;
    $session::destroy();
    $session::start();
    $oldId = session_id();
    $assert((bool) session_get_cookie_params()['secure'], 'Session cookies must be Secure when HTTPS is active.');
    $session::set('user_id', 123);
    $now = time();
    $session::set('_created', $mode === 'absolute' ? $now - 700 : $now);
    $session::set('_seen', $mode === 'idle' ? $now - 400 : $now);
    session_write_close();

    $started = new \ReflectionProperty($session, 'started');
    $started->setAccessible(true);
    $started->setValue(null, false);
    session_id($oldId);
    $session::start();

    $assert(session_id() !== $oldId, 'Expired sessions must receive a fresh session ID (' . $mode . ').');
    $assert(!$session::has('user_id'), 'Expired sessions must not retain authenticated identity (' . $mode . ').');
    $nextFlash = $session::get('_flash_next', []);
    $assert(($nextFlash['auth_notice'] ?? '') !== '', 'Expired authenticated sessions must receive a re-authentication notice (' . $mode . ').');
    $session::destroy();
};
$runSessionExpiryCase('idle');
$runSessionExpiryCase('absolute');
\App\Core\Session::start();
$oldCsrfToken=\App\Core\Csrf::token();
$assert(\App\Core\Csrf::check($oldCsrfToken),'The current CSRF token must be accepted.');
\App\Core\Csrf::rotate();
$newCsrfToken=\App\Core\Csrf::token();
$assert($newCsrfToken!==$oldCsrfToken&&!\App\Core\Csrf::check($oldCsrfToken)&&\App\Core\Csrf::check($newCsrfToken),'Rotated CSRF tokens must reject stale values and accept only the new token.');
\App\Core\Session::destroy();
unset($_SERVER['HTTP_USER_AGENT']);

echo "API security boundary tests passed.\n";
