# Phase 4.6 — API Authorization Matrix

## Inventory

Static inventory on the Phase 4.6 branch:

| Item | Count |
|---|---:|
| API route declarations | 219 |
| Product-scoped route declarations containing `{productId}` | 165 |
| Product context resolver call sites | 165 |
| CSRF assertions in API front controller | 137 |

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
