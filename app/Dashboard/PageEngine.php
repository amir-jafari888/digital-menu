<?php
declare(strict_types=1);

namespace App\Dashboard;

use App\Core\TenantContext;

/** Maps a requested path to a manifest page without executing config content. */
final class PageEngine
{
    public function __construct(private readonly DashboardEngine $dashboard = new DashboardEngine())
    {
    }

    /** @return array{state:string,page:?array,layout:array,theme:array} */
    public function resolve(string $product, string $path, TenantContext $context): array
    {
        return $this->resolveManifest($this->dashboard->resolve($product, $context), $path);
    }

    /**
     * Resolve a page from an already-authorized manifest to avoid loading and
     * authorizing the same configuration twice in a single request.
     *
     * @param array<string,mixed> $manifest
     * @return array{state:string,page:?array,layout:array,theme:array}
     */
    public function resolveManifest(array $manifest, string $path): array
    {
        if ($path === '' || $path[0] !== '/' || str_contains($path, '..') || str_contains($path, '?')) {
            return ['state' => 'not_found', 'page' => null, 'layout' => [], 'theme' => []];
        }

        $layout = (new LayoutEngine())->resolve($manifest);
        foreach (($manifest['pages'] ?? []) as $page) {
            if (($page['route'] ?? null) === $path) {
                return [
                    'state' => 'ready',
                    'page' => $page,
                    'layout' => $layout,
                    'theme' => $manifest['theme'] ?? [],
                ];
            }
        }

        return ['state' => 'not_found', 'page' => null, 'layout' => $layout, 'theme' => $manifest['theme'] ?? []];
    }
}
