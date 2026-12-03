# Phase 4.5 — Service & Field Operations Implementation Notes

Branch: phase-4.5/service-field-operations

## Implemented in this slice

### Shared foundation
- Generic vertical workflow records remain tenant/product/branch scoped and reuse the existing CRM, Staff, Resource, Booking, Inventory and audit services.
- New typed sub-domain records use a server-side kind/field/type/status allow-list; JSON is only the storage envelope, not an unvalidated free-form API.
- New API surface supports scoped list/create/update/transition operations with authentication, CSRF on writes, ModuleAccess/Permission enforcement and consistent conflict/validation responses.
- Additive migration 030_phase_4_5_domain_workflows.sql adds the typed domain store and gym membership-plan relation; canonical database.sql includes the same schema and replay-safe constraints.

### Gym
- Typed membership plans define name, duration and session allowance; memberships can reference a real active plan and must match its name, dates and session allowance.
- Class and class-session records support instructor/room references, explicit time range and capacity.
- Enrollment is capacity-checked under a row lock, rejects duplicate member enrollment, and releases capacity on cancellation.
- Canceling a class session closes active enrollments and its shared Resource Booking atomically; completing a class with unresolved enrollments is rejected.
- Explicit renewal applies an active selected plan and caller-supplied start date, recalculates expiry, resets session allowance and audits the change. Existing member check-in/out validates membership status/date, prevents duplicate open visits and consumes a configured visit allowance atomically.

### Real estate
- Typed owner/co-owner/beneficiary/representative relationship records can reference a scoped property listing.
- Lead pipeline records support sale/rent/buy/lease intent, budget range and lifecycle.
- Viewings must reference a real scoped lead and Staff profile; their time range is allocated through shared Resource Booking, with completion/cancellation/no-show synchronization.
- Contract records can reference an active Secure Document in the same tenant/product/branch and enforce document-view permission. This is metadata/document linkage only; it does not create or approve legally binding contract clauses.

### Auto repair
- Vehicle identity/history records and structured diagnostics are available as scoped domain records.
- Repair estimates record explicit labor/parts minor-unit amounts and currency, and have submit/approve/reject lifecycle.
- Only one estimate per work order may be approved at a time. Approval is an internal workflow state, not customer e-signature or financial settlement.
- Explicit additional-cost notes can be recorded against a scoped repair order without posting a payment or ledger transaction.
- Explicit Inventory material plans for repair work orders consume through the shared Inventory ledger atomically when work starts.

### Car wash
- Service catalog records carry explicit duration and price/currency metadata.
- Wash-bay records must reference real shared Resources.
- Bay assignments require a scoped queue record, active bay, Staff profile and time range. Bay and operator Resources are reserved through shared Booking; assignment lifecycle synchronizes the queue and Booking.
- Additional-cost notes are recorded without inferring tax, settlement or payment rules.
- Explicit Inventory material plans are supported where configured.

### Cleaning
- Checklist templates have stable item keys and labels; checklist runs must use the exact active template item set.
- Checklist execution updates only completion flags; template items cannot be added, removed or renamed in a run.
- Submission is rejected until every item is complete; approval is a tenant-side operational approval, not a customer portal signature.
- Runs bind to a real cleaning request and Staff profile. Optional material plans post through shared Inventory at work start.

### Service company
- Typed service catalog, estimates and mission records are available.
- Estimates have explicit currency and minor-unit values with submit/approve/reject lifecycle; this does not post payments or ledger entries.
- Missions bind to a scoped service work order, active catalog item and real Staff profiles.
- Scheduled missions reserve Staff Resources through shared Booking; rescheduling updates the shared Booking, staff reassignment atomically cancels/replaces the allocation, and completion/cancellation synchronizes its terminal state.
- Completion requires an explicit completion note.
- Additional-cost notes are recorded without inventing settlement policy; explicit material plans use shared Inventory.

## Verification added
- Gym plan-to-membership validation, explicit renewal, class capacity, duplicate enrollment, cancellation cascade, Booking synchronization and a four-worker last-seat enrollment race proving only one admission succeeds.
- A four-worker wash-bay dispatch race proves that one bay and operator cannot be double-assigned.
- Real-estate party/lead/viewing/contract metadata, lead scope and viewing no-show synchronization.
- Repair vehicle/diagnostic/estimate and additional-cost records.
- Car-wash catalog/bay dispatch and Booking/queue completion synchronization, plus a four-worker same-bay race proving exclusive bay/operator allocation.
- Cleaning template/run exact-item validation, incomplete-submission rejection and approval lifecycle.
- Service catalog/estimate/mission lifecycle, required completion note, shared Booking reschedule and Staff reassignment.
- Tenant and Branch isolation assertions for domain records; membership date validation is enforced before class enrollment.
- CI migration-count and canonical-schema checks updated for migration 030.

## Explicitly not accepted / owner and environment gates
- Legal contract clauses, signatures and binding approval policy.
- Customer-authenticated approval/signature for repair and service estimates or cleaning completion; current approvals are internal authorized workflow states.
- Currency policy, tax, discount, payment, refund, commission, settlement and financial-ledger posting.
- Document retention/deletion schedule and external provider credentials.
- True customer-facing portals/notifications for these approvals.
- Final cross-vertical stress/concurrency and complete end-to-end acceptance beyond the specific new assertions above.

## Verification status
- PHP 8.1 lint and MySQL 8.0/MariaDB 10.11 integration runs are required on the final HEAD. Results are recorded in PR #9; a green syntax job alone is not stage acceptance.
- No merge, production migration or deployment is performed by this branch.
