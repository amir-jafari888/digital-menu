# Dashboard Engine — Stage 5: Activity Stream & KPI Engine

Status: implementation delivered; automated verification pending on this branch  
Implementation branch: `feat/dashboard-industry-workflows-phase-4`  
Scope freeze: approved 2026-12-05

## 1. Approved decisions

1. **Financial KPIs:** implement the contracts and extension points only. Financial values remain unavailable until the product owner approves definitions, source-of-truth tables, accounting semantics, tax/discount/refund treatment and units.
2. **Period comparison:** show comparisons only for metrics whose meaning is comparable across equal-length periods.
3. **Activity Feed:** include important events from active modules and operational sources, not only dashboard button clicks.
4. **Scope:** frozen. New industry workflows, accounting, BI and predictive analytics are outside this stage.

## 2. Implemented scope

### Activity event sources and contract

- Activity reads from three existing first-party sources:
  - `audit_events` for audited operational changes.
  - `workflow_event_history` for canonical workflow transitions.
  - `domain_event_outbox` for scoped domain events that are not already represented by workflow history.
- The query suppresses legacy audit/outbox duplicates when a matching workflow-history event exists for the same scoped subject and timestamp window.
- Migration `036_dashboard_activity_scope.sql` adds indexed, generated `product_id` and `branch_id` columns to `audit_events`, derived from its JSON payload. Existing event writers were updated to include those scope values wherever the owning product and branch are known.
- Events are selected by exact `tenant_id + product_id + branch_id`. No client-provided scope is trusted.
- Legacy events without provable product and branch metadata remain excluded. Their ownership cannot safely be inferred after the fact.
- Event output is normalized to event title, subject type/id, actor and localized timestamp. Raw payload JSON is never sent to the browser.

### Activity Query Engine

- Validated date range, page and page-size inputs.
- Stable ordering by event time and event identifier.
- Exact Tenant/Product/Branch isolation across all three sources.
- Date filtering uses business-local half-open ranges in `Asia/Tehran`.
- Pagination metadata includes current page, page size, total rows and total pages.
- Empty, invalid-filter and provider-error states fail closed.

### Activity Feed UI

- All 21 product Overview manifests already register the shared `recent-activity` widget; they now consume the live scoped provider rather than the placeholder.
- RTL responsive timeline with event title, related subject, actor and timestamp.
- Related-detail controls are emitted only for entity types supported by the active product workflow endpoint.
- Shared date-range controls apply to Activity, KPI cards and operational charts.
- Branch selection remains the existing server-validated branch context and is preserved when changing date filters or activity pages.
- Empty state and pagination are available without inventing sample activity.

### KPI Engine

- Added versioned `DashboardKpiDefinition`, injectable `DashboardKpiRegistry` and `DashboardKpiEngine` contracts. New KPI definitions can be registered with a higher version while existing identifiers remain stable.
- Every wired operational KPI has a stable identifier, unit, source and formula; the calculation basis is visible below the KPI card and the source is available as its tooltip.
- Current operational KPI coverage:
  - Restaurant: non-canceled orders.
  - Salon: non-canceled appointments.
  - Other 19 products: record counts from their source-controlled table/column whitelist.
- KPI queries use exact Tenant/Product/Branch filters.
- The shared date filter supports today by default or a selected range up to 366 days.
- Comparable count KPIs compare the selected period with the immediately preceding period of equal duration. The UI shows the prior value, delta and percentage when mathematically defined.
- Operational charts use the same selected date range; without a filter they retain the existing trailing seven-day view.
- Financial definitions are explicitly marked financial and the engine returns unavailable instead of displaying a value until approved.
- Existing `today-sales`, `today-revenue` and `sales-trend` remain unavailable by design.

## 3. Security and data integrity

- Product and branch scope for legacy audit events is materialized by generated columns and indexed for the feed query.
- Workflow history and outbox already carry explicit tenant/product/branch columns.
- Queries use bound values; table and column identifiers remain source-controlled.
- A record from another tenant, product or branch cannot enter the feed by changing URL parameters.
- Unknown or incomplete event metadata is excluded instead of guessed.
- KPI comparisons are not generated for definitions that do not explicitly support them.
- No financial amount is derived from operational order totals and presented as revenue.

## 4. Automated tests added

- KPI definition and validation tests.
- Prior-period comparison, zero-baseline percentage and non-comparable KPI tests.
- Financial KPI disabled-state test.
- Activity integration test covering audit events, workflow history, outbox, duplicate suppression, foreign product/branch exclusion and pagination.
- CI migration checks verify the generated scope columns and their index.
- PHP syntax, Dashboard Engine unit tests and MySQL/MariaDB migration integration are configured for this implementation branch.

## 5. Acceptance boundaries that require product-owner environment/input

These are deliberately not fabricated or marked complete:

1. **Financial KPI activation:** requires the product owner to approve the actual financial definitions and source-of-truth contract. Until then, financial widgets stay unavailable.
2. **Local browser acceptance:** the local XAMPP environment and the user's browser are not accessible to this GitHub implementation process. The 21 Preview pages and representative Activity/KPI interactions still need real browser acceptance.
3. **Unscoped historical events:** old audit rows that never stored product/branch identity cannot be reliably assigned to a product or branch. They remain hidden. New/updated event writers must continue to follow the scope contract.

These are explicit acceptance/data boundaries, not reasons to fabricate values or weaken isolation.

## 6. Out of scope

- Accounting ledger, reconciliation, tax policy, revenue recognition, profit calculation and refund accounting.
- Independent BI/data warehouse or arbitrary report builder.
- New industry workflows or changes to the Stage 4 domain contracts.
- Predictive/AI analytics.
- Third-party event/analytics services without a proven requirement.

## 7. Definition of done

Stage 5 implementation is considered delivered when the branch passes PHP 8.1 lint, Dashboard Engine unit tests, Activity integration tests and both MySQL 8.0 and MariaDB 10.11 migration/integration jobs. Final product acceptance remains separate and must be evidenced in the local browser; financial activation remains gated by the approved financial contract.
