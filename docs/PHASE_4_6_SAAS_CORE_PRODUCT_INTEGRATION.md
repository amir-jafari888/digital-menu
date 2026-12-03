# Phase 4.6 — SaaS Core / Product Integration

**Branch:** `phase-4.6/saas-core-product-integration`  
**Base:** `phase-4.5/service-field-operations`  
**Status:** In Progress — independent integration work implemented; owner gates and final-head CI remain open.  
**Release policy:** No product, industry, module or plan is automatically published. No production migration or deployment is performed by this change.

## Scope and execution

The work is delivered as one integrated change set across the eight planned sub-stages:

1. Registry and composition audit.
2. Capability and entitlement mapping.
3. Central product/API authorization.
4. Plan quota enforcement.
5. Product/module/plan/subscription lifecycle.
6. Branch context enforcement at the product API boundary.
7. Product API and setup documentation.
8. Integration verification and release gates.

## 4.6.1 — Registry and Composition

The read-only `ProductRegistryAuditService` audits all 21 industry products, resolves their current composition through `RegistryService`, reports required modules and versions, and verifies capability providers. It does not publish or mutate products.

| Product slug | Industry | Required vertical module |
|---|---|---|
| `restaurant-management` | restaurant | `restaurant-operations` |
| `cafe-management` | cafe | `cafe-operations` |
| `education-management` | education | `education-operations` |
| `salon-management` | salon | `salon-operations` |
| `gym-management` | gym | `gym-operations` |
| `clinic-management` | clinic | `clinic-operations` |
| `apparel-management` | apparel | `apparel-operations` |
| `real-estate-management` | real-estate | `real-estate-operations` |
| `travel-agency-management` | travel-agency | `travel-agency-operations` |
| `hotel-management` | hotel | `hotel-operations` |
| `auto-repair-management` | auto-repair | `auto-repair-operations` |
| `car-wash-management` | car-wash | `car-wash-operations` |
| `pet-shop-management` | pet-shop | `pet-shop-operations` |
| `veterinary-management` | veterinary | `veterinary-operations` |
| `bakery-management` | bakery | `bakery-operations` |
| `florist-management` | florist | `florist-operations` |
| `laundry-management` | laundry | `laundry-operations` |
| `cleaning-management` | cleaning | `cleaning-operations` |
| `photography-management` | photography | `photography-operations` |
| `event-venue-management` | event-venue | `event-venue-operations` |
| `field-service-management` | service-company | `service-company-operations` |

Restaurant and cafe additionally have the existing recommended `inventory-ledger` module. Salon and education retain their existing industry modules. Shared engines are not duplicated per product.

## 4.6.2 — Capability and Entitlement

- Module manifests continue to declare module entitlements and capabilities.
- Every registered industry capability now has its own boolean `capability.<industry>.<capability-key>.enabled` feature and `industry_capabilities.entitlement_key` reference. Plan values remain unset until commercial packaging is approved.
- `module_entitlements` remains the required module activation gate.
- Feature types are boolean, integer or JSON. A feature type cannot be changed after a plan or subscription snapshot has used it.
- JSON entitlement values are validated as object-shaped arrays.
- The 10 quota feature keys are registered as integer features; no commercial numbers are seeded.
- Migration 031 downgrades any `available` capability with no published provider back to `planned`. A capability is not represented as available merely because a development module is linked.

Capability-to-module links are sourced from migrations 002 and 004 and are audited from the live Registry tables; they are not re-created in application code.

## 4.6.3 — Product/API Authorization

The API front controller currently declares 219 routes. 165 product-scoped route declarations include `{productId}`; all 165 route handlers resolve context through `current_tenant_product_context()`.

That shared resolver now enforces:
- active Tenant Membership and tenant ownership;
- Product/Tenant industry compatibility;
- requested Branch ownership and membership branch scope;
- Product and Industry explicitly published;
- valid product composition and published modules;
- an active, in-date Subscription for the same Tenant + Product.

Service-level `ModuleAccessService` and `AuthorizationService` checks remain responsible for the requested module, its required dependencies, entitlement gates and operation permission. Public menu routes and authentication routes do not use the tenant product context and remain outside this paid operational gate by design.

The route inventory and authorization boundaries are documented in [API Authorization Matrix](PHASE_4_6_API_AUTHORIZATION_MATRIX.md).

## 4.6.4 — Quota Contract

Migration 031 registers these integer entitlement keys:

- `core.limits.branches`
- `core.limits.members`
- `core.limits.customers`
- `core.limits.staff`
- `core.limits.resources`
- `core.limits.bookings`
- `core.limits.documents`
- `core.limits.notifications_monthly`
- `core.limits.inventory_items`
- `core.limits.industry_records`

Atomic enforcement is wired into CRM customer creation, workforce profile creation, resource creation, booking creation, secure document upload, inventory item creation on transfer receipt, notification enqueue and industry/Phase 4.5 record creation. It locks the active subscription row and performs the count check in the same transaction as the write. Idempotent booking replays are resolved before consuming quota.

If a plan has no value for a quota key, no numeric limit is invented and that metric remains unlimited/unconfigured. Tenant-wide Branch and Membership quota application is not wired to a product subscription because the current subscription contract is Product-scoped; doing so requires a product/commercial decision. No plan numbers are assumed.

Full contract: [Quota Contract](PHASE_4_6_QUOTA_CONTRACT.md).

## 4.6.5 — Lifecycle

- Product, Industry, Module and Plan states remain separate.
- Product publishing already validates composition, industry publication and module publication.
- Plan publishing now also requires a published Product and Industry and a valid, fully published composition.
- Subscription start validates the Product composition and refuses a second active/trial subscription for the same Tenant + Product.
- Starting a new subscription no longer silently cancels/replaces the previous subscription. Explicit cancellation is required first.
- Existing subscription entitlement snapshots remain immutable when the plan is edited.
- The generic legacy `menuchi-core` product remains compatible and is excluded from the 21-industry composition audit.

Proration, refunds, scheduled plan changes and downgrade policy remain owner-gated; no financial behavior is inferred.

## 4.6.6 — Branch Context

All product-scoped API handlers pass through `TenantContext::resolve` using the selected branch ID. The resolver checks that the Branch belongs to the Tenant and that selected-branch Memberships have an explicit scope grant. Services continue to query by Tenant + Product + Branch; tenant-wide profile records are included only where their existing contract explicitly permits it. Branch ID zero is not treated as a wildcard for every branch.

A full data-store-by-data-store Branch isolation acceptance matrix remains part of 4.7.

## 4.6.7 — Product Setup

See [Product Setup Guide](PHASE_4_6_PRODUCT_SETUP_GUIDE.md). It lists the 21 products, required module, shared dependencies, release prerequisites and known owner/environment gates.

## 4.6.8 — Verification and Release Gates

CI workflow now triggers on `phase-4.6/**` and verifies:
- PHP 8.1 lint and SaaS Core policy checks;
- MySQL 8.0 and MariaDB 10.11 integration suites;
- migration replay/resumability through migration 031;
- canonical schema replay twice;
- 21 industry product rows;
- the 10 integer quota feature definitions;
- no capability marked available without a published provider.

The SaaS Core integration test additionally audits all 21 product compositions, validates the legacy generic product gate, checks the first quota boundary and verifies that a second subscription cannot implicitly replace an active one.

## Owner / Environment gates

- Commercial values for every plan quota.
- Tenant-wide billing scope for Branch and Membership quotas.
- Currency, tax, discount, proration, refund, payment, commission and settlement rules.
- Approval to publish any Industry, Product, Module or Plan.
- Provider credentials and production rollout approval.

## Explicitly not claimed

This work does not claim the exhaustive 4.7 security acceptance, IDOR fuzzing, full multi-tenant/branch stress suite, all route-by-route service authorization review, production migration, deployment, or owner approval. These remain separate release gates.
