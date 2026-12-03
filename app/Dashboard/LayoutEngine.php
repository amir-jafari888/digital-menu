<?php
declare(strict_types=1);

namespace App\Dashboard;

/** Resolves a manifest layout into a small allow-listed shell contract. */
final class LayoutEngine
{
    /** @param array<string,mixed> $manifest @return array<string,mixed> */
    public function resolve(array $manifest): array
    {
        $layout = $manifest['layout'] ?? [];
        if (!is_array($layout)) {
            throw new DashboardConfigException('Dashboard layout must be an object.');
        }

        $sidebar = $layout['sidebar'] ?? 'right';
        $width = $layout['content_width'] ?? 'wide';
        if (!in_array($sidebar, ['right','left'], true)
            || !in_array($width, ['normal','wide','full'], true)) {
            throw new DashboardConfigException('Unsupported dashboard layout option.');
        }

        return [
            'sidebar' => $sidebar,
            'content_width' => $width,
            'header' => ($layout['header'] ?? true) === true,
            'responsive' => ($layout['responsive'] ?? true) === true,
            'direction' => 'rtl',
        ];
    }
}
