<?php
declare(strict_types=1);

namespace App\Core;

use App\Models\AuditLog;

/**
 * Authentication + authorisation.
 *
 * Failed logins are limited on three axes: per IP, per identifier and a hard
 * identifier lockout read from `login_attempts`. Missing accounts still run a
 * dummy password_verify() so response time does not reveal whether the account
 * exists.
 */
final class Auth
{
    private const SESSION_KEY = 'user_id';
    private const MAX_IDENTIFIER_FAILURES = 5;
    private const LOCK_MINUTES = 15;

    /** bcrypt hash of a random throwaway string; only used for timing parity. */
    private const DUMMY_HASH = '$2y$12$ilTekJKY9l4JJ8SyBXUzXeMAZlMzxCjA.JUIukbodyR/IDYle.3u.';

    private static ?array $user = null;
    private static bool $resolved = false;

    /** role => abilities ('*' means everything, 'orders.*' is a prefix). */
    private const ABILITIES = [
        'super_admin' => ['*'],
        'owner'       => [
            'menu.*', 'categories.*', 'products.*', 'orders.*', 'customers.*',
            'rewards.*', 'campaigns.*', 'settings.*', 'uploads.*', 'reports.view',
            'tables.*', 'users.*', 'subscription.view',
        ],
        'staff'       => ['orders.view', 'orders.update', 'menu.view', 'reports.view'],
    ];

    /** @return array<string, mixed>|null */
    public static function user(): ?array
    {
        if (self::$resolved) {
            return self::$user;
        }
        self::$resolved = true;

        Session::start();
        $id = (int) Session::get(self::SESSION_KEY, 0);
        if ($id <= 0) {
            return null;
        }

        $row = Database::one(
            'SELECT u.*, t.name AS tenant_name, t.slug AS tenant_slug, t.status AS tenant_status
             FROM users u
             LEFT JOIN tenants t ON t.id = u.tenant_id
             WHERE u.id = ? AND u.status = \'active\'
             LIMIT 1',
            [$id]
        );

        if ($row === null) {
            self::logout(false);

            return null;
        }

        if (in_array(($row['tenant_status'] ?? null), ['suspended', 'archived'], true)) {
            $hasOtherActiveMembership = false;
            try {
                $hasOtherActiveMembership = (int) Database::scalar(
                    "SELECT COUNT(*) FROM tenant_memberships tm JOIN tenants t ON t.id = tm.tenant_id
                     WHERE tm.user_id = ? AND tm.status = 'active' AND t.status IN ('pending','active')",
                    [$id]
                ) > 0;
            } catch (\Throwable) {
                $hasOtherActiveMembership = false;
            }
            if (!$hasOtherActiveMembership) {
                self::logout(false);
                return null;
            }
        }

        return self::$user = $row;
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function guest(): bool
    {
        return !self::check();
    }

    public static function id(): int
    {
        return (int) (self::user()['id'] ?? 0);
    }

    /** @return array<int, array<string, mixed>> */
    public static function memberships(): array
    {
        if (!self::check() || (self::user()['role'] ?? '') === 'super_admin') return [];
        try {
            return Database::all(
                "SELECT tm.id AS membership_id, tm.tenant_id, t.name AS tenant_name, t.slug AS tenant_slug,
                        t.status AS tenant_status, tm.joined_at
                 FROM tenant_memberships tm JOIN tenants t ON t.id = tm.tenant_id
                 WHERE tm.user_id = ? AND tm.status = 'active' AND t.status IN ('pending','active')
                 ORDER BY t.name ASC",
                [self::id()]
            );
        } catch (\Throwable) {
            $user = self::user() ?? [];
            if (!empty($user['tenant_id'])) return [[
                'membership_id' => 0, 'tenant_id' => (int) $user['tenant_id'],
                'tenant_name' => (string) ($user['tenant_name'] ?? ''),
                'tenant_slug' => (string) ($user['tenant_slug'] ?? ''),
                'tenant_status' => (string) ($user['tenant_status'] ?? ''),
            ]];
            return [];
        }
    }

    public static function selectTenant(int $tenantId): void
    {
        if (!self::check() || (self::user()['role'] ?? '') === 'super_admin') {
            throw new \DomainException('Tenant selection is unavailable for this account.');
        }
        $membership = Database::one(
            "SELECT tm.id AS membership_id, t.id AS tenant_id, t.name, t.slug
             FROM tenant_memberships tm JOIN tenants t ON t.id = tm.tenant_id
             WHERE tm.user_id = ? AND tm.tenant_id = ? AND tm.status = 'active' AND t.status IN ('pending','active') LIMIT 1",
            [self::id(), $tenantId]
        );
        if ($membership === null) throw new \DomainException('You are not an active member of this tenant.');
        // Tenant switching changes the active security context; rotate both
        // the session identifier and CSRF secret before storing the new scope.
        Session::regenerate();
        Csrf::rotate();
        Session::set('active_tenant_id', $tenantId);
        if (self::$user !== null) {
            self::$user['tenant_id'] = $tenantId;
            self::$user['tenant_name'] = $membership['name'];
            self::$user['tenant_slug'] = $membership['slug'];
            self::$user['membership_id'] = (int) $membership['membership_id'];
            self::$user['tenant_status'] = 'active';
        }
    }

    public static function clearTenantSelection(): void
    {
        Session::forget('active_tenant_id');
        if (self::$user !== null && (self::$user['role'] ?? '') !== 'super_admin') {
            self::$user['tenant_id'] = null;
            self::$user['tenant_name'] = null;
            self::$user['tenant_slug'] = null;
            self::$user['membership_id'] = null;
        }
    }

    /** @return array<string, mixed>|null */
    public static function currentTenant(): ?array
    {
        $tenantId = self::tenantId();
        if ($tenantId === null) return null;
        return Database::one('SELECT id, name, slug, status, industry_id FROM tenants WHERE id = ? LIMIT 1', [$tenantId]);
    }

    public static function tenantId(): ?int
    {
        $user = self::user();
        if ($user === null || ($user['role'] ?? '') === 'super_admin') return null;
        $selected = (int) Session::get('active_tenant_id', 0);
        if ($selected > 0) {
            foreach (self::memberships() as $membership) {
                if ((int) $membership['tenant_id'] === $selected) return $selected;
            }
            Session::forget('active_tenant_id');
        }
        $memberships = self::memberships();
        if (count($memberships) === 1) {
            $tenantId = (int) $memberships[0]['tenant_id'];
            Session::set('active_tenant_id', $tenantId);
            return $tenantId;
        }
        return null;
    }

    /** @return array<int, string> */
    public static function roles(): array
    {
        $user = self::user();
        if ($user === null) return [];
        if (($user['role'] ?? '') === 'super_admin') return ['super_admin'];
        $tenantId = self::tenantId();
        if ($tenantId === null) return [];
        try {
            $rows = Database::all(
                "SELECT DISTINCT r.slug FROM tenant_memberships tm
                 JOIN membership_roles mr ON mr.membership_id = tm.id
                 JOIN roles r ON r.id = mr.role_id
                 WHERE tm.user_id = ? AND tm.tenant_id = ? AND tm.status = 'active' AND r.status = 'active' AND r.slug <> 'platform_admin'
                 ORDER BY r.id ASC",
                [self::id(), $tenantId]
            );
            if ($rows !== []) return array_values(array_map(static fn(array $row): string => (string) $row['slug'], $rows));
        } catch (\Throwable) {
            // Before migration, keep the legacy role behavior.
        }
        return (int) ($user['tenant_id'] ?? 0) === $tenantId ? [(string) ($user['role'] ?? '')] : [];
    }

    public static function role(): string
    {
        return self::roles()[0] ?? '';
    }

    public static function isSuperAdmin(): bool
    {
        return in_array('super_admin', self::roles(), true);
    }

    public static function is(string ...$roles): bool
    {
        return count(array_intersect(self::roles(), $roles)) > 0;
    }

    public static function can(string $ability): bool
    {
        $role = self::role();
        if ($role === '') return false;

        $tenantId = self::tenantId();
        if ($tenantId !== null) {
            try {
                return (int) Database::scalar(
                    "SELECT COUNT(*) FROM tenant_memberships tm
                     JOIN membership_roles mr ON mr.membership_id = tm.id
                     JOIN roles r ON r.id = mr.role_id AND (r.tenant_id = ? OR r.tenant_id IS NULL)
                     JOIN role_permissions rp ON rp.role_id = r.id
                     JOIN permissions p ON p.id = rp.permission_id
                     WHERE tm.user_id = ? AND tm.tenant_id = ? AND tm.status = 'active'
                       AND r.status = 'active' AND r.slug <> 'platform_admin' AND p.slug = ?",
                    [$tenantId, self::id(), $tenantId, $ability]
                ) > 0;
            } catch (\Throwable) {
                // A failed permission lookup must never fall back to a cached role.
                return false;
            }
        }

        // Only non-tenant legacy/platform contexts may use the static fallback.
        foreach (self::ABILITIES[$role] ?? [] as $granted) {
            if ($granted === '*' || $granted === $ability) return true;
            if (str_ends_with($granted, '.*') && str_starts_with($ability, substr($granted, 0, -1))) return true;
        }
        return false;
    }

    public static function requireAbility(string $ability): void
    {
        if (!self::check()) {
            self::redirectToLogin();
        }
        if (!self::can($ability)) {
            self::forbidden();
        }
    }

    public static function requireLogin(): void
    {
        if (!self::check()) {
            self::redirectToLogin();
        }
    }

    /**
     * @param array<int, string> $roles
     */
    public static function requireRole(array $roles): void
    {
        if (!self::check()) {
            self::redirectToLogin();
        }
        if (!self::is(...$roles)) {
            self::forbidden();
        }
    }

    /**
     * @return array{ok: bool, user?: array, message?: string, retry_after?: int}
     */
    public static function attempt(string $identifier, string $password, ?string $ip = null): array
    {
        $identifier = trim(Validator::normaliseDigits($identifier));
        $ip         = $ip ?? Security::clientIp();
        $ipHash     = Security::ipHash($ip);
        $idHash     = Security::hashIdentifier($identifier);

        $ipLimit = RateLimiter::attempt('login:ip:' . $ipHash, 12, 900, 900);
        if (!$ipLimit['allowed']) {
            return [
                'ok'          => false,
                'message'     => 'تلاش‌های ورود از این شبکه زیاد بود. تا ' . RateLimiter::humanRetry($ipLimit['retry_after']) . ' دیگر صبر کن.',
                'retry_after' => $ipLimit['retry_after'],
            ];
        }

        $idLimit = RateLimiter::attempt('login:id:' . $idHash, 6, 900, 900);
        if (!$idLimit['allowed']) {
            return [
                'ok'          => false,
                'message'     => 'برای این حساب تلاش‌های ناموفق زیادی ثبت شد. تا ' . RateLimiter::humanRetry($idLimit['retry_after']) . ' دیگر صبر کن.',
                'retry_after' => $idLimit['retry_after'],
            ];
        }

        $failures = (int) Database::scalar(
            'SELECT COUNT(*) FROM login_attempts
             WHERE identifier_hash = ? AND success = 0 AND created_at > NOW() - INTERVAL ' . self::LOCK_MINUTES . ' MINUTE',
            [$idHash]
        );

        if ($failures >= self::MAX_IDENTIFIER_FAILURES) {
            self::recordAttempt($idHash, $ipHash, false);

            return [
                'ok'          => false,
                'message'     => 'این حساب موقتاً قفل شده است. تا ' . fa_digits((string) self::LOCK_MINUTES) . ' دقیقهٔ دیگر دوباره تلاش کن.',
                'retry_after' => self::LOCK_MINUTES * 60,
            ];
        }

        if ($identifier === '' || $password === '') {
            return ['ok' => false, 'message' => 'ایمیل/موبایل و رمز عبور را وارد کن.'];
        }

        $user = Database::one(
            'SELECT * FROM users WHERE email = ? OR phone = ? LIMIT 1',
            [$identifier, $identifier]
        );

        if ($user === null) {
            // Equalise timing so account existence cannot be probed.
            password_verify($password, self::DUMMY_HASH);
            self::recordAttempt($idHash, $ipHash, false);
            self::audit('auth.login_failed', null, null, ['identifier' => $idHash]);

            return ['ok' => false, 'message' => 'ایمیل/موبایل یا رمز عبور درست نیست.'];
        }

        if (!password_verify($password, (string) $user['password_hash'])) {
            self::recordAttempt($idHash, $ipHash, false);
            self::audit('auth.login_failed', (int) $user['id'], $user['tenant_id'] ? (int) $user['tenant_id'] : null, []);

            return ['ok' => false, 'message' => 'ایمیل/موبایل یا رمز عبور درست نیست.'];
        }

        if (($user['status'] ?? '') !== 'active') {
            self::recordAttempt($idHash, $ipHash, false);

            return ['ok' => false, 'message' => 'این حساب غیرفعال شده است. با پشتیبانی تماس بگیر.'];
        }

        if ($user['tenant_id'] !== null) {
            $tenantStatus = Database::scalar('SELECT status FROM tenants WHERE id = ?', [(int) $user['tenant_id']]);
            if (in_array($tenantStatus, ['suspended', 'archived'], true)) {
                $hasOtherActiveMembership = false;
                try {
                    $hasOtherActiveMembership = (int) Database::scalar(
                        "SELECT COUNT(*) FROM tenant_memberships tm JOIN tenants t ON t.id = tm.tenant_id
                         WHERE tm.user_id = ? AND tm.status = 'active' AND t.status IN ('pending','active')",
                        [(int) $user['id']]
                    ) > 0;
                } catch (\Throwable) {
                    $hasOtherActiveMembership = false;
                }
                if (!$hasOtherActiveMembership) {
                    self::recordAttempt($idHash, $ipHash, false);
                    return ['ok' => false, 'message' => 'دسترسی این کسب‌وکار موقتاً غیرفعال شده است.'];
                }
            }
        }

        if (password_needs_rehash((string) $user['password_hash'], PASSWORD_DEFAULT)) {
            Database::run('UPDATE users SET password_hash = ? WHERE id = ?', [
                password_hash($password, PASSWORD_DEFAULT),
                (int) $user['id'],
            ]);
        }

        self::recordAttempt($idHash, $ipHash, true);
        Database::run(
            'UPDATE users SET last_login_at = NOW(), last_login_ip_hash = ? WHERE id = ?',
            [$ipHash, (int) $user['id']]
        );

        RateLimiter::clear('login:id:' . $idHash);

        self::establish($user);
        self::audit('auth.login', (int) $user['id'], $user['tenant_id'] ? (int) $user['tenant_id'] : null, []);

        return ['ok' => true, 'user' => $user];
    }

    /** Put a verified user into the session. */
    public static function establish(array $user): void
    {
        Session::start();
        Session::regenerate();
        Csrf::rotate();

        Session::forget('active_tenant_id');
        Session::set(self::SESSION_KEY, (int) $user['id']);
        self::$user     = $user;
        self::$resolved = true;
    }

    public static function logout(bool $audit = true): void
    {
        Session::start();

        if ($audit && self::$resolved && self::$user !== null) {
            self::audit('auth.logout', (int) self::$user['id'], self::$user['tenant_id'] ? (int) self::$user['tenant_id'] : null, []);
        }

        self::$user     = null;
        self::$resolved = true;

        Session::destroy();
    }

    public static function redirectToLogin(): never
    {
        $target = $_SERVER['REQUEST_URI'] ?? '';
        $next   = '/';
        if (is_string($target) && str_starts_with($target, '/') && !str_starts_with($target, '//')) {
            $next = $target;
        }

        Session::flash('intended', $next);

        Response::redirect(url('login.php') . '?next=' . rawurlencode($next));
    }

    private static function forbidden(): never
    {
        if (Request::wantsJson()) {
            Response::error('برای این کار دسترسی نداری.', 403);
        }

        http_response_code(403);
        header('Content-Type: text/html; charset=UTF-8');
        echo '<!doctype html><html lang="fa" dir="rtl"><meta charset="utf-8">';
        echo '<title>دسترسی غیرمجاز</title><body style="font-family:sans-serif;padding:40px;line-height:2">';
        echo '<h1>دسترسی غیرمجاز</h1><p>این بخش برای نقش شما مجاز نیست.</p>';
        echo '<p><a href="' . e(admin_url()) . '">بازگشت به پنل</a></p></body></html>';
        exit;
    }

    private static function recordAttempt(string $idHash, string $ipHash, bool $success): void
    {
        try {
            Database::run(
                'INSERT INTO login_attempts (identifier_hash, ip_hash, success) VALUES (?, ?, ?)',
                [$idHash, $ipHash, $success ? 1 : 0]
            );
        } catch (\Throwable $e) {
            Logger::warning('Could not record login attempt', ['message' => $e->getMessage()]);
        }
    }

    private static function audit(string $action, ?int $userId, ?int $tenantId, array $meta): void
    {
        try {
            AuditLog::record($action, $userId, $tenantId, $meta);
        } catch (\Throwable $e) {
            Logger::warning('Could not write audit log', ['message' => $e->getMessage()]);
        }
    }
}
