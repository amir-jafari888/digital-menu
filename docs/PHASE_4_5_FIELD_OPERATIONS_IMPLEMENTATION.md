# Phase 4.5 — Service & Field Operations Implementation Notes

Branch: `phase-4.5/service-field-operations`

## Implemented in this engineering slice

### Shared operational links already available on the phase base
- Generic vertical workflow records for Gym, Real Estate, Auto Repair, Car Wash, Cleaning and Service Company remain scoped by tenant/product/branch.
- The existing operational-reference API can link a workflow record to an explicit CRM customer and Staff profile/assignment.
- The existing booking-link API can allocate one or more real Resources through the shared Booking engine.
- Workflow transitions synchronize linked Booking/Staff assignment terminal states and write audit/workflow history.

### Gym member attendance
- Dedicated check-in/check-out commands now use the membership row lock and append-only audit events.
- Check-in validates active status and membership dates, rejects duplicate open visits, and atomically consumes a configured session allowance.
- Check-out requires an open visit and rejects duplicate close operations.
- HTTP endpoints are protected by authentication, CSRF and the existing product/branch context.

### New Phase 4.5 Inventory integration
- Explicit material plans are now supported for Auto Repair, Car Wash, Cleaning and Service Company in addition to the previously supported Florist and Laundry flows.
- Every material line references an active Inventory item in the exact tenant/product/branch and declares quantity in that item's base unit.
- Recipe changes are rejected after processing starts or after consumption has been posted.
- Starting Auto Repair (`in_progress`), Car Wash (`washing`), Cleaning (`in_progress`) or Service Company (`in_progress`) consumes the configured plan in the same transaction as the workflow transition.
- Jobs without a configured material plan remain usable; no part quantity is inferred from free text.
- Stock availability, reserved quantity, ledger movement, consumption snapshot and audit event are checked/posted atomically. Repeated transitions cannot consume the same recipe twice.
- The existing material-plan GET/POST API routes now accept the four additional industry slugs through the service allow-list.

## Explicitly not accepted yet

This slice does **not** complete the whole Stage 4.5 scope. The following domain capabilities still require implementation and dedicated acceptance tests:
- Gym class/session capacity, instructor assignment, member check-in/out and attendance.
- Real-estate owner/beneficiary relationships, lead pipeline, viewing lifecycle and controlled contract/document workflow.
- Auto-repair vehicle identity/history, structured diagnostics, customer estimate approval and technician workflow beyond generic work-order transitions.
- Car-wash service catalog, wash-bay lifecycle/queue dispatch and operational closeout.
- Cleaning team/checklist templates, checklist execution and customer completion approval.
- Service-company service catalog, estimate approval and explicit mission lifecycle.
- Stage-wide tests for reschedule, cancellation, no-show, reassignment, additional cost, completion, Tenant/Product/Branch isolation and concurrency.

## Owner/environment gates

Financial settlement, pricing/tax/refund rules, legally binding contract terms, document retention and external provider credentials remain blocked until their policy/environment inputs are approved. This implementation does not invent those rules.

## Verification status

- Integration assertions cover gym attendance/session limits and Auto Repair material consumption through the shared Inventory ledger.
- CI is configured to run on pushes and pull requests targeting `phase-4.5/**`.
- Final acceptance depends on the resulting PHP 8.1, MySQL 8.0 and MariaDB 10.11 workflow runs. No merge, production migration or deployment is performed by this change.
