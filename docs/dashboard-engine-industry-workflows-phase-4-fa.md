# Dashboard Engine — Stage 4 Industry Workflows

Status: implementation in progress  
Implementation branch: `feat/dashboard-industry-workflows-phase-4`  
Base: `feat/dashboard-actions-engine-phase-3`  
Pull request: #21 (draft)

## Delivered in this implementation slice

### Shared industry workflows
- Exposes read-only workflow metadata from the same server-owned definitions used by `IndustryVerticalService::transition()`.
- The Dashboard Engine record table consumes allowed transitions and Persian status labels from the backend; the browser does not define its own state machine.
- Adds a schema-driven create form using field type, label and required metadata from the domain definition.
- Adds record detail and scoped workflow history views.
- Keeps the record list and create form available for empty states when the relevant provider is healthy.
- Hides transition controls unless the current membership has the relevant manage permission.
- Keeps the travel-agency generic lifecycle read-only because departures/bookings use a dedicated lifecycle.

### Restaurant and cafe
- Adds order detail and workflow-history endpoints.
- Uses the order service's shared transition definition for dashboard actions.
- Records product-scoped order status changes in workflow history within the same database transaction.
- Detects kitchen-ticket ownership per tenant, product and branch. Once an order has a kitchen ticket, generic order transitions are hidden.
- Adds dashboard controls to create a kitchen ticket, move it through the server-owned queue/preparing/ready/served/canceled lifecycle, and inspect ticket events.

### Salon
- Adds appointment detail and history endpoints.
- Uses the salon service's shared appointment transition definition.
- Adds a booking form whose service and staff options are loaded from the existing branch-scoped catalog endpoints.
- Keeps the booking form hidden if the user lacks appointment-manage or service/staff-view permissions.

### Travel agency
- Adds branch-scoped trip and departure resource catalogs and CRM-backed customer options.
- Adds trip/departure creation and passenger booking entry points.
- Displays departure capacity allocation and passenger details in the workflow dialog.
- Adds passenger cancellation and departure rescheduling through the dedicated booking/departure domain service.
- Uses the dedicated departure lifecycle; it does not expose generic IndustryVerticalService transitions for travel bookings.

### Education
- Connects student creation to the Forms Engine and student update/archive to the Actions Engine; archive requires confirmation and idempotency.
- Registers Forms Engine workflows for course creation/publication/archive, class creation/lifecycle, classroom and instructor Resource linking, enrollment, attendance marking and enrollment transfer.
- Builds select options from the selected branch's courses, classes, active students, Resources and enrollments; domain services revalidate every submitted identifier and invariant.
- Uses the shared Resource Booking engine to reserve classroom and instructor availability before opening a class.
- Lists courses, classes and enrollments through Education dashboard widgets.
- Adds a branch-scoped attendance history table with localized attendance statuses; attendance marking and reading both use EducationService permission checks.

### Shared generic workflow engines
- Generic vertical create forms and supported partial-edit forms are registered through the Forms Engine.
- Generic vertical transitions are registered through the Actions Engine using server-owned status options.
- Both adapters delegate to IndustryVerticalService; module permissions and domain invariants are rechecked by the domain service.

### Security and scope
- Every command sends the selected branch in the request body; GET requests also carry the branch in the query string.
- Domain services re-check permissions and validate transitions. UI visibility is not treated as authorization.
- Detail, history, order and kitchen-ticket queries are tenant/product/branch scoped.
- Kitchen-owned orders cannot be transitioned through the generic order endpoint.

## Automated validation

The PR's GitHub Actions pipeline runs:
- PHP 8.1 syntax checks and Dashboard Engine unit tests.
- Integration tests against MySQL 8.0 and MariaDB 10.11.
- Industry product and vertical integration suites.

An initial CI run caught a namespace separator syntax issue; it was corrected. The latest code head `6f5b6b01028c308a8fba3d2cbe0ed140e2dc6fa8` passed all three workflow jobs: PHP 8.1 syntax/unit checks, MySQL 8.0 integration, and MariaDB 10.11 integration.

## Remaining work — implementation vs acceptance

1. Complete a final 21-product capability/evidence matrix and confirm no additional specialist workflow is omitted. The current implementation covers the 16 generic vertical workflows plus restaurant, cafe, salon, travel agency and education adapters.
2. Add browser-level end-to-end coverage for representative workflows, including empty, loading, forbidden and failure states. The repository currently has no Playwright/Cypress/Puppeteer browser-test harness; PHP integration and JavaScript syntax checks are not a substitute for browser acceptance.
3. Run local XAMPP/browser acceptance for all 21 product Preview pages and representative workflow paths. This environment has not been represented as locally tested.
4. Record screenshots or other reproducible evidence for the 21 Preview pages and explicitly mark any workflow that was not browser-tested.

Backend workflow implementations and service-level integration tests should not be treated as blocked by these user-environment acceptance items.

## Acceptance rule

This document records delivered implementation work, not final acceptance. Stage 4 is complete only when each applicable workflow has a real domain-service connection, server-side authorization and scope checks, positive and negative tests, usable UI states, and evidence. Any workflow not browser-tested must remain explicitly marked untested.




## Shared Forms/Actions Engine bridge (2026-12-05)

The generic vertical dashboard now uses the existing shared engines for common commands:

- `DashboardFormCatalog::build($context)` registers a trusted create form for supported vertical workflows and an edit form only for the five verticals whose domain service explicitly supports safe partial updates (apparel, pet shop, bakery, florist, laundry).
- Form handlers delegate to `IndustryVerticalService`; they do not issue generic SQL and do not expose delete operations.
- `DashboardActionCatalog::build($context)` registers `industry.workflow.transition` with status options taken from the server-owned workflow definition. Its handler delegates to the same domain transition service.
- Dashboard create/edit submissions use the Forms Engine API. Generic vertical state transitions use the Actions Engine API, including authorization, rate-limit, audit and idempotency checks.
- Domain services retain their own module permission, tenant/product/branch scope, transition and invariant checks. Module entitlements are enforced by the domain module-access boundary rather than an invented generic entitlement key.

The shared-engine, Education, restaurant/cafe, salon and travel workflow changes are included in this branch. Latest changes also add Education attendance history to the operations dashboard and tighten Forms Engine dropdown validation so required selects cannot silently submit their first option. CI results for the current head must be read before this implementation slice is considered green. Browser/XAMPP acceptance remains untested.
