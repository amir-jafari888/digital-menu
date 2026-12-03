# Phase 4.6 — Product Setup Guide (21 Industry Products)

## Standard provisioning sequence

For each industry product:
1. Confirm the matching Industry exists and remains in Development until explicitly approved.
2. Confirm the Product catalog row maps to that Industry.
3. Attach the Required vertical module and any already-approved shared/recommended modules.
4. Validate module version constraints, required dependencies and conflicts through Registry.
5. Verify each required capability has a module provider and that its delivery status reflects the provider's real publication state.
6. Register and publish a Plan only after Product, Industry and all resolved Modules are explicitly published.
7. Start a Subscription only for a published Product/Plan and an active compatible Tenant.
8. Verify API access through ProductAccessService and module/permission checks.
9. Set only owner-approved Entitlement values; quota numbers are not defaults.

## Industry product catalog

| Product | Industry | Required module | Additional composition |
|---|---|---|---|
| Restaurant | `restaurant` | `restaurant-operations` | Existing recommended `inventory-ledger` |
| Cafe | `cafe` | `cafe-operations` | Existing recommended `inventory-ledger` |
| Education | `education` | `education-operations` | Existing education module |
| Salon | `salon` | `salon-operations` | Existing salon module |
| Gym | `gym` | `gym-operations` | — |
| Clinic | `clinic` | `clinic-operations` | Clinical data remains excluded pending sensitive-data policy |
| Apparel | `apparel` | `apparel-operations` | — |
| Real Estate | `real-estate` | `real-estate-operations` | — |
| Travel Agency | `travel-agency` | `travel-agency-operations` | — |
| Hotel | `hotel` | `hotel-operations` | — |
| Auto Repair | `auto-repair` | `auto-repair-operations` | — |
| Car Wash | `car-wash` | `car-wash-operations` | — |
| Pet Shop | `pet-shop` | `pet-shop-operations` | — |
| Veterinary | `veterinary` | `veterinary-operations` | Clinical data remains excluded pending sensitive-data policy |
| Bakery | `bakery` | `bakery-operations` | — |
| Florist | `florist` | `florist-operations` | — |
| Laundry | `laundry` | `laundry-operations` | — |
| Cleaning | `cleaning` | `cleaning-operations` | — |
| Photography | `photography` | `photography-operations` | — |
| Event Venue | `event-venue` | `event-venue-operations` | — |
| Service Company | `service-company` | `service-company-operations` | — |

## Release state

All products and modules remain governed by the Registry lifecycle. This guide does not publish any catalog entry, module, plan or product. The generic legacy `menuchi-core` entry is not one of the 21 industry products and is handled as a compatibility product.

## Branch and tenant setup

- A Tenant must match the Product Industry, except the explicitly retained generic `other` product.
- Every product-scoped API request resolves a Tenant Membership and Product context.
- A nonzero Branch ID must belong to the Tenant and be granted to selected-branch Memberships.
- Tenant-wide staff/resource records are visible only through service methods whose contract explicitly permits Branch 0 records.
- Branch ID 0 is not an all-branches wildcard.
