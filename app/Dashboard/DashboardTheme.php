<?php
declare(strict_types=1);

namespace App\Dashboard;

/** Converts validated theme tokens into CSS custom properties. */
final class DashboardTheme
{
    /** @param array<string,mixed> $theme */
    public function cssVariables(array $theme): string
    {
        $colors = $theme['colors'] ?? [];
        if (!is_array($colors)) {
            throw new DashboardConfigException('Theme colors must be an object.');
        }

        $allowed = ['primary','on_primary','surface','on_surface','surface_variant','outline','danger'];
        $declarations = [];
        foreach ($colors as $name => $value) {
            if (!in_array($name, $allowed, true) || !is_string($value)
                || preg_match('/^#[0-9a-fA-F]{6}$/', $value) !== 1) {
                throw new DashboardConfigException('Unsafe CSS theme token.');
            }
            $declarations[] = '--dashboard-' . str_replace('_', '-', $name) . ':' . $value;
        }
        return ':root{' . implode(';', $declarations) . '}';
    }
}
