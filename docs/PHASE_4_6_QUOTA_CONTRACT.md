# Phase 4.6 — Plan Quota Contract

## Principles

- Quota values belong to published Plan Entitlements; no plan numbers are guessed or seeded.
- A missing quota entitlement means the limit is not configured, not an implicit zero.
- The write path locks the active subscription row for the exact Tenant + Product and checks current usage in the same transaction as the insert.
- A create operation must call quota enforcement within its own write transaction.
- Idempotent replay must be resolved before counting a new unit.
- Product-scoped quotas do not silently become tenant-wide quotas.

## Registered quota keys

| Feature key | Metric scope | Enforcement integration |
|---|---|---|
| `core.limits.customers` | Product | CRM customer creation |
| `core.limits.staff` | Product | Workforce profile creation |
| `core.limits.resources` | Product | Resource creation |
| `core.limits.bookings` | Product | Booking creation; replay is checked first |
| `core.limits.documents` | Product | Secure document upload |
| `core.limits.inventory_items` | Product | New inventory item created when receiving a transfer |
| `core.limits.notifications_monthly` | Product / calendar month | Notification enqueue |
| `core.limits.industry_records` | Product | Industry vertical records, Phase 4.5 domain records and public restaurant/cafe orders |
| `core.limits.branches` | Tenant | Registered; enforcement awaits tenant-level commercial scope |
| `core.limits.members` | Tenant | Registered; enforcement awaits tenant-level commercial scope |

## Supported service API

`QuotaService::run($context, $metric, $operation)` wraps a write in a transaction when necessary. `QuotaService::assertCanCreate($context, $metric)` is for callers already inside the write transaction. Both serialize same-product quota decisions by locking the active Subscription row.

The metric-to-table mapping is a server-side allow-list. No table name, SQL fragment or metric scope is accepted from the client.

## Upgrade / downgrade behavior

- Existing records are never deleted when a plan limit is reduced.
- New creates are rejected once usage is at or above the current subscription's snapshotted limit.
- Read operations are not blocked by a create quota.
- Reschedule, update, completion and cancellation do not consume another create unit unless the relevant service explicitly models them as a new billable object.
- Existing subscriptions keep their entitlement snapshots when the source plan is edited.

## Owner decisions still required

- Numeric quota values and plan tiers.
- Whether Branch and Membership quotas should attach to a Tenant contract or a designated primary Product subscription.
- Whether storage quota is based on bytes, active document versions or retained historical bytes.
- Whether notification quota counts queued, attempted, delivered or billable messages. Current implementation counts Outbox rows created in the calendar month.
- Whether booking quota is total active bookings, monthly bookings or concurrent future bookings. Current implementation counts non-canceled/non-no-show booking rows for the Product.

No financial, tax, refund or proration policy is inferred by this contract.
