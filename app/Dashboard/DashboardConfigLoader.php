<?php
declare(strict_types=1);

namespace App\Dashboard;

/**
 * Loads versioned, data-only dashboard manifests. JSON is deliberately used
 * instead of executable PHP so configuration can never run application code.
 */
final class DashboardConfigLoader
{
    private const PRODUCT_PATTERN = '/^[a-z][a-z0-9-]{1,48}[a-z0-9]$/';
    private const TOKEN_PATTERN = '/^#[0-9a-fA-F]{6}$/';

    public function __construct(private readonly ?string $configRoot = null)
    {
    }

    /** @return array<string,mixed> */
    public function load(string $product): array
    {
        if (!preg_match(self::PRODUCT_PATTERN, $product)) {
            throw new DashboardConfigException('Invalid dashboard product identifier.');
        }

        $root = $this->configRoot ?? (ROOT_PATH . '/config/dashboard/products');
        $file = rtrim($root, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $product . '.json';
        if (!is_file($file) || !is_readable($file)) {
            throw new DashboardConfigException('Dashboard configuration is unavailable.');
        }

        $raw = file_get_contents($file);
        if ($raw === false || strlen($raw) > 262144) {
            throw new DashboardConfigException('Dashboard configuration cannot be read or exceeds the size limit.');
        }

        try {
            $config = json_decode($raw, true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new DashboardConfigException('Dashboard configuration is not valid JSON.', 0, $e);
        }

        if (!is_array($config)) {
            throw new DashboardConfigException('Dashboard configuration root must be an object.');
        }

        $this->validate($config, $product);
        return $config;
    }

    /** @param array<string,mixed> $config */
    public function validate(array $config, string $expectedProduct): void
    {
        if (($config['schema_version'] ?? null) !== 1) {
            throw new DashboardConfigException('Unsupported dashboard configuration version.');
        }
        if (($config['product'] ?? null) !== $expectedProduct) {
            throw new DashboardConfigException('Dashboard product identifier mismatch.');
        }
        if (!is_string($config['name'] ?? null) || trim($config['name']) === '' || mb_strlen($config['name']) > 80) {
            throw new DashboardConfigException('Dashboard name is invalid.');
        }

        $theme = $config['theme'] ?? null;
        if (!is_array($theme) || !is_array($theme['colors'] ?? null)) {
            throw new DashboardConfigException('Dashboard theme is missing required color tokens.');
        }
        foreach ($theme['colors'] as $token => $value) {
            if (!in_array($token, ['primary','on_primary','surface','on_surface','surface_variant','outline','danger'], true)
                || !is_string($value) || !preg_match(self::TOKEN_PATTERN, $value)) {
                throw new DashboardConfigException('Dashboard theme contains an invalid token.');
            }
        }

        $navigation = $config['navigation'] ?? null;
        if (!is_array($navigation) || count($navigation) > 80) {
            throw new DashboardConfigException('Dashboard navigation is invalid.');
        }
        $ids = [];
        foreach ($navigation as $item) {
            if (!is_array($item) || !$this->validId($item['id'] ?? null)
                || !is_string($item['label'] ?? null) || trim($item['label']) === ''
                || !$this->validRoute($item['route'] ?? null)) {
                throw new DashboardConfigException('Dashboard navigation item is invalid.');
            }
            if (isset($ids[$item['id']])) {
                throw new DashboardConfigException('Dashboard navigation identifiers must be unique.');
            }
            $ids[$item['id']] = true;
            $this->validateGate($item);
        }

        $pages = $config['pages'] ?? null;
        if (!is_array($pages) || count($pages) > 100) {
            throw new DashboardConfigException('Dashboard pages are invalid.');
        }
        $pageIds = [];
        foreach ($pages as $page) {
            if (!is_array($page) || !$this->validId($page['id'] ?? null)
                || !$this->validRoute($page['route'] ?? null)
                || !is_string($page['title'] ?? null) || trim($page['title']) === '') {
                throw new DashboardConfigException('Dashboard page definition is invalid.');
            }
            if (isset($pageIds[$page['id']])) {
                throw new DashboardConfigException('Dashboard page identifiers must be unique.');
            }
            $pageIds[$page['id']] = true;
            $this->validateGate($page);
            $widgets = $page['widgets'] ?? [];
            if (!is_array($widgets) || count($widgets) > 40) {
                throw new DashboardConfigException('Dashboard page widgets are invalid.');
            }
            foreach ($widgets as $widget) {
                if (!is_array($widget) || !$this->validId($widget['id'] ?? null)
                    || !in_array($widget['type'] ?? null, ['stat','chart','activity','table'], true)) {
                    throw new DashboardConfigException('Dashboard widget definition is invalid.');
                }
                $this->validateGate($widget);
            }
        }
    }

    private function validId(mixed $id): bool
    {
        return is_string($id) && preg_match('/^[a-z][a-z0-9_-]{1,48}$/', $id) === 1;
    }

    private function validRoute(mixed $route): bool
    {
        return is_string($route) && strlen($route) <= 120
            && preg_match('#^/[a-zA-Z0-9/_-]*$#', $route) === 1
            && !str_contains($route, '//') && !str_contains($route, '..');
    }

    /** @param array<string,mixed> $item */
    private function validateGate(array $item): void
    {
        foreach (['permission','entitlement'] as $key) {
            if (isset($item[$key]) && (!is_string($item[$key])
                || preg_match('/^[a-z][a-z0-9._-]{1,119}$/', $item[$key]) !== 1)) {
                throw new DashboardConfigException('Dashboard access gate is invalid.');
            }
        }
    }
}
