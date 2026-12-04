# Industry SaaS preview routes

The `saas/{industry-slug}` URLs are routed through one shared PHP front
controller. Industry-specific business logic is not copied into these folders.

## Local URLs

When the repository is served from `http://localhost/digital-menu-latest`:

- `/saas/` lists the 21 registered industry routes.
- `/saas/restaurant`, `/saas/cafe`, ... resolve through `saas/index.php`.

The stable industry-to-product mapping lives in
`config/saas/industries.php`.

## Preview behavior and boundaries

All 21 registered products now have a dashboard manifest consumed by the shared DashboardConfigLoader. The preview renders the manifest's navigation, page titles and widget types through one shared responsive shell.

Every displayed number, chart, activity item and table row is a deterministic demo fixture. The preview does not query tenant, branch, order, appointment or other operational tables, and it does not call external services.

A manifest and a visible preview are not evidence that a product is published, commercially ready, or connected to live workflows. Product permissions, entitlements, operational providers, forms and mutations remain separate implementation and acceptance work.

The existing API authorization remains unchanged. Operational API calls must continue to pass authentication, tenant, branch, product, permission and subscription checks. Preview routing must never bypass those controls.

## Apache

`saas/.htaccess` rewrites a single industry segment to the shared
`saas/index.php` front controller. Apache `mod_rewrite` and
`AllowOverride FileInfo Options` (or an equivalent host configuration) are
required for clean extensionless routes.
