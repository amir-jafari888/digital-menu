# Dashboard Actions Engine — Phase 3

## Scope and trust boundary
Actions are immutable, versioned, server-registered definitions paired with server-owned handlers. The registry supports shared actions (scope `shared`) and product-specific overrides; exact product registrations win when IDs collide. Client payloads contain only action IDs and data. They cannot select PHP classes, callbacks, SQL identifiers, or tables.

## Contracts
- `DashboardActionDefinition`: product/action identity, version, input/output metadata, permission, optional entitlement, sensitivity, confirmation, idempotency, retry policy, timeout metadata, rate limit and active state.
- `DashboardActionRegistry`: duplicate-safe exact Product + Action lookup.
- `DashboardActionContext`: immutable identity derived from the authenticated `TenantContext`, including exact selected branch and request ID.
- `DashboardActionValidator`: strict allow-listed input/output fields, bounded payload and recursive bounded array/object schemas, with type/range/enum/date checks.
- `DashboardActionExecutor`: rechecks published product/subscription, permission and entitlement at execution; applies rate limiting, confirmation and idempotency; standardizes results and logs failures without exposing exceptions.

- ورودی هر Action حداکثر ۶۴ کیلوبایت است؛ آرایه‌های تو‌در‌تو باید ساختار لیستی JSON داشته باشند. Executor فقط همان شیء Canonical ثبت‌شده برای Product/Action را می‌پذیرد.
- Retry خودکار در این نسخه هم‌زمان غیرفعال است؛ تا زمان وجود Worker پایدار و قرارداد Retry ایمن، مقدار `retryable` باید `false` بماند.

## HTTP API
All routes are under `/api/tenant/products/{productId}/actions`:
- `GET /`: actions visible to the current membership and entitlement.
- `GET /{actionId}`: action metadata.
- `POST /{actionId}/validate`: validate input.
- `POST /{actionId}/confirm`: issue a 5-minute, one-time token bound to tenant/user/product/branch/action and canonical payload.
- `POST /{actionId}/execute`: execute; idempotent actions require `Idempotency-Key`. Cookie-authenticated writes require CSRF.

## Persistence and safety
Migration `034_dashboard_actions_engine.sql` creates scoped idempotency and confirmation stores. A follow-up migration narrows idempotency uniqueness to tenant/product/branch/user/action/key so cached responses cannot cross branches or actors. Confirmation tokens are stored only as SHA-256 hashes, expire, are payload-bound and consumed under a row lock. An unexpected failure after handler dispatch deliberately leaves the idempotency row in `processing` rather than reopening a possibly committed mutation; investigate such rows before any manual recovery. The prune command removes expired completed/failed keys and expired/consumed confirmations, never in-flight keys. Rate limiting is evaluated before confirmation consumption, so a throttled request does not burn its one-time token; its bucket is isolated by tenant, user, product, branch and action. The idempotency row is marked completed only after the execution audit record is written, keeping unexpected post-dispatch failures in `processing`.

## Real product adapter
Idempotency and confirmation payload hashes include the action schema version so a changed contract cannot silently replay a result from an older version. The initial catalog intentionally exposes only Education student create/update/archive, each calling `EducationService`. No generic SQL action exists. Archive is destructive and requires confirmation. The domain service continues to enforce its own tenant/product/branch and permission rules and records domain audit events.

## Operational limits and extension
Definitions carry timeout and retry metadata; handlers are synchronous and no queue is implied. PHP request execution limits remain controlled by hosting configuration; the executor does not pretend to provide hard preemption. A future asynchronous action must add a real durable worker before enabling async status or retry semantics. Add product actions only with a real domain service and matching integration tests.

## Verification
Run `php tests/Unit/DashboardActionEngineTest.php` and the existing Dashboard/Form suites. The industry integration suite also exercises real Education create/archive dispatch, replay and payload-mismatch handling, one-time confirmation, cross-branch rejection and a two-process idempotency race. Full database integration must apply migrations on MySQL 8 and MariaDB 10.11. Browser/XAMPP acceptance is environment-specific and must be performed against the local deployment.
\n## Housekeeping\n\nRun `php bin/dashboard-actions-prune.php 500` periodically to remove expired idempotency results and stale confirmation tokens. Rows left in `processing` are intentionally excluded because the engine cannot prove whether an external/domain mutation committed before an unexpected failure.\n