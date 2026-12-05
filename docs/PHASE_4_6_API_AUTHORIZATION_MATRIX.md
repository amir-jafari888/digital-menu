# Phase 4.6 — API Authorization Matrix

## Inventory

Static inventory on the Phase 4.6 branch:

| Item | Count |
|---|---:|
| API route declarations | 240 |
| Product-scoped route declarations containing `{productId}` | 186 |
| Product context resolver call sites | 186 |
| Write routes with explicit CSRF enforcement | 149 / 149 |

The context call-site count excludes the helper function declaration itself. Product-scoped route declarations are resolved centrally through `current_tenant_product_context()`.

## Shared product gate

Every authenticated product-scoped API handler resolves a `TenantContext` and then invokes `ProductAccessService::assertOperational()`.

The gate checks:
1. Active tenant membership.
2. Tenant ownership and industry compatibility for the selected product.
3. Branch existence, tenant ownership and explicit selected-branch membership scope.
4. Product and Industry publication state.
5. Registry composition validity.
6. Publication state of all modules in the resolved composition.
7. Active, date-valid subscription for the exact Tenant + Product pair.

The legacy generic `menuchi-core` product is retained as a compatibility exception to the 21-industry module-composition requirement. It still requires publication and an active product subscription.

## Service-level module and permission gate

Product-level access is not a substitute for module-level authorization. Service methods retain their explicit authorization boundaries:
- `ModuleAccessService::assertEnabled` resolves the requested module and its required dependency closure and checks module/capability entitlements.
- `ModuleAccessService::requirePermission` additionally verifies that the permission is declared by the module and granted to the current Membership role.
- Shared Engine and vertical services call these guards before domain operations.
- `AuthorizationService` remains the role/membership permission source.

The 4.6 shared resolver is a product/industry/subscription boundary; it does not guess the module from a URL string. Module authorization remains owned by the service that understands the operation.

## Route categories intentionally outside the product gate

- Login, logout, registration and session-selection routes.
- Public menu/catalog read routes.
- Public signed-download endpoints that validate a one-time token and its document scope.
- Health/status or other explicitly public routes.

These routes must retain their own authentication, token, rate-limit, consent and resource-specific policies. They are not treated as paid product operations merely because they share the API front controller.

## Branch semantics

A requested nonzero Branch ID is validated against the Tenant and Membership branch grants before service access. Product services continue to filter reads/writes by Tenant + Product + Branch. A branch ID of zero selects branch-zero records; it is not a wildcard that grants access to every branch.

## Remaining 4.7 audit work

This matrix is not a substitute for the exhaustive 4.7 review. Still required:
- inspect every non-product/public route for its own intended authentication and rate limit;
- verify every route's service method performs the expected operation permission;
- test IDOR and cross-product/branch references for every resource type;
- fuzz malformed and stale tokens, signed URLs and CSRF boundaries;
- run full concurrency and isolation suites on MySQL and MariaDB.

## Stage 6 security audit snapshot

Static inventory refreshed on `feat/dashboard-industry-workflows-phase-4`:

| Control | Current finding |
|---|---:|
| Total API route declarations | 240 |
| Product-scoped routes | 186 |
| Product-scoped routes using `current_tenant_product_context()` | 186 |
| Mutating routes | 149 |
| Mutating routes with CSRF enforcement | 149 |
| Explicitly unauthenticated write routes | 5 (login, logout, public order creation, ad event tracking, contact form) |
| Explicitly unauthenticated GET routes | 10 (public catalog, landing, ads, menu/QR and signed document access) |

A shared API front-controller rate limit is now applied to all routes at 600 requests per IP-hash per 60 seconds. Existing endpoint/service-specific limits remain in place. The shared limiter fails closed if its backing store is unavailable.

CSRF origin validation now compares the complete origin tuple (scheme, normalized host and effective port). When `APP_URL` is configured, it is authoritative and is not broadened by an arbitrary Host header. HTTPS forwarded-proto is trusted only when the direct peer is listed in `TRUSTED_PROXIES`.

Automated policy tests were added for:
- same-origin acceptance and cross-host, cross-scheme and cross-port rejection;
- configured application-origin enforcement;
- trusted versus untrusted reverse-proxy scheme headers;
- explicit allowlisting of public API routes;
- Product route use of the shared tenant/product/branch context gate;
- CSRF enforcement on every mutating API route;
- shared API rate limiting and idempotency scope.

These are static and unit-level policy checks. They do not replace database-backed cross-tenant/branch IDOR tests, permission-by-permission service verification, or concurrency tests on both supported database engines. Those remain acceptance requirements for Stage 6.
