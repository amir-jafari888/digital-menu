# Industry SaaS preview routes

The `saas/{industry-slug}` URLs are routed through one shared PHP front
controller. Industry-specific business logic is not copied into these folders.

## Local URLs

When the repository is served from `http://localhost/digital-menu-latest`:

- `/saas/` lists the 21 registered industry routes.
- `/saas/restaurant`, `/saas/cafe`, ... resolve through `saas/index.php`.

The stable industry-to-product mapping lives in
`config/saas/industries.php`.

## Scope of this change

This adds the route structure and a truthful preview shell. It does not claim
that the 21 dashboards or their workflows are implemented. The shell reports
whether a dashboard manifest file exists, but does not expose operational data.

The existing API authorization remains unchanged. Operational API calls must
continue to pass authentication, tenant, branch, product, permission and
subscription checks. Preview routing must never bypass those controls.

## Apache

`saas/.htaccess` rewrites a single industry segment to the shared
`saas/index.php` front controller. Apache `mod_rewrite` and
`AllowOverride FileInfo Options` (or an equivalent host configuration) are
required for clean extensionless routes.
