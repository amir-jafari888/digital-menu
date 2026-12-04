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

The first CI run caught a namespace separator syntax issue; it was corrected. Subsequent checks must be read from the latest PR head before this stage slice is considered green.

## Known remaining work — do not mark Stage 4 complete yet

1. Complete Education workflows beyond the student lifecycle: courses, classes, enrollments, attendance and class booking operations.
2. Integrate the travel-agency departure lifecycle and any remaining specialist workflows not represented by the generic industry service, restaurant/cafe, salon or Education student adapters.
3. Connect generic workflow creation/edit forms to the shared Forms Engine contract where the contract supports the required domain fields; the current generic form renderer consumes server-owned domain metadata and is not a substitute for that integration.
4. Add workflow-specific update/edit experiences for industries whose domain services support updates.
5. Add end-to-end browser coverage for representative workflows, including the empty, loading, forbidden and failure states.
6. Complete negative tests for cross-tenant, cross-product, cross-branch, forged transitions, duplicate requests, concurrency and rollback for each specialist workflow.
7. Verify the 21 product Preview pages and the workflows in local XAMPP/browser. This environment has not been represented as locally tested.
8. Record the final capability matrix and evidence for each of the 21 products.

## Acceptance rule

This document records delivered implementation work, not final acceptance. Stage 4 is complete only when each applicable workflow has a real domain-service connection, server-side authorization and scope checks, positive and negative tests, usable UI states, and evidence. Any workflow not browser-tested must remain explicitly marked untested.


## Shared Forms/Actions Engine bridge (2026-12-05)

The generic vertical workflow dashboard now uses the existing shared engines for common commands:

- `DashboardFormCatalog::build($context)` registers a trusted create form for supported vertical workflows and an edit form only for the five verticals whose domain service explicitly supports safe partial updates (apparel, pet shop, bakery, florist, laundry).
- Form handlers delegate to `IndustryVerticalService`; they do not issue generic SQL and do not expose delete operations.
- `DashboardActionCatalog::build($context)` registers `industry.workflow.transition` with status options taken from the server-owned workflow definition. Its handler delegates to the same domain transition service.
- Dashboard create/edit submissions use the Forms Engine API. Generic vertical state transitions use the Actions Engine API, including authorization, entitlement, rate-limit, audit and idempotency checks.
- Domain services retain their own module permission, tenant/product/branch scope, transition and invariant checks.

Automated integration assertions cover the generated gym form and transition action metadata. Browser/XAMPP execution and specialist workflows for Education, restaurant/cafe, salon and other domain sub-workflows remain separate acceptance work.
