# Phase 4.4 — Booking & Capacity Vertical Implementation

Branch: `phase-4.4/booking-capacity-verticals`

## Implemented in this engineering slice

### Beauty Salon and shared Staff
- New salon staff records are linked to a reusable shared `staff_profiles` record and a scheduled Staff Resource.
- Weekly shifts are written to the shared Staff Shift and Resource Availability tables; booking outside configured shifts is rejected by the shared Resource engine.
- Existing workforce profiles can be reused when tenant membership and branch scope allow it.
- Salon appointment rescheduling updates the appointment and shared Booking atomically.

### Vertical catalogs and room profiles
- Clinic and Veterinary appointments require an active service catalog item; the catalog controls appointment duration and may require a Staff skill.
- Event Venue reservations require an active package whose required Resource types must be allocated.
- Photography projects require an active package; package duration and required studio/Staff Resource types are authoritative.
- Hotel room Resources require an explicit room profile (room type, bed configuration, floor and amenities) before housekeeping or booking.
- Legacy records remain unassigned to catalogs; no inferred package/service mapping was applied.

### Shared booking adapter
- Workflow reservations for Clinic, Veterinary, Hotel, Event Venue and Photography now validate real Resource records before creating a shared Booking.
- Clinic/Veterinary appointments must allocate the exact provider Staff Resource, require an active shared Staff Workforce profile with scheduled availability, link an active CRM customer and preserve the configured appointment duration.
- Hotel reservations must allocate the exact hotel-room Resource, reserve the guest count as capacity units, and require a clean/inspected housekeeping state.
- Event Venue reservations must declare an end time, allocate the matching event-space Resource, and reserve guest count as capacity units. Resource booking buffers remain enforced by the shared engine.
- Photography sessions must allocate both a studio Resource and a photographer Staff Resource backed by a scheduled Staff Workforce profile; an active CRM customer is required, and the session duration drives the booking interval.
- Other existing workflow verticals retain the generic shared booking adapter. Travel Agency is deliberately excluded from free-text workflow creation.

### Travel Agency
- `travel_trips` is the stable trip identity.
- `travel_departures` identifies a dated departure and references one real `travel-departure` Resource.
- Capacity is enforced by the shared Resource Booking engine using passenger count as capacity units; passenger lead identity must match an active CRM customer.
- Booking creation is idempotent and stores a payload hash; reusing a key with changed payload is rejected.
- Canceling a confirmed passenger booking releases shared capacity.
- Departure lifecycle supports close/reopen, depart, cancel (only after active bookings are resolved) and complete; completion closes confirmed passenger bookings. Departure rescheduling is allowed only before confirmed/paid passenger commitments exist.
- A branch-scoped passenger manifest reports booked passenger counts and remaining capacity.
- Legacy `travel_bookings` rows remain unassigned; no `trip_name`-based backfill was attempted.

### Hotel operations
- `hotel_room_housekeeping` records explicit room readiness.
- Reservations require a clean or inspected room.
- Check-in revalidates room readiness.
- Checkout marks the linked room dirty, preserving out-of-service state.
- Dirty/out-of-service state transitions are audited.

### Education
- Education classes can be linked to one classroom Resource and one instructor Staff Resource backed by a scheduled Staff Workforce profile.
- Students must be explicitly linked to an active CRM customer before enrollment.
- Classroom capacity must cover class enrollment capacity.
- Opening/starting/completing/canceling a class follows a validated lifecycle; class completion/cancellation transitions the shared Booking.
- Enrollment requires an open class with linked Resources.
- Enrollment transfer locks source/target classes in sorted order, checks target capacity, preserves the source enrollment as canceled, and creates the target enrollment.

### Rescheduling
- Clinic, Veterinary, Hotel, Event Venue and Photography rescheduling updates the domain record and shared Booking in one transaction.
- Salon appointment rescheduling updates the salon appointment and shared Booking in one transaction.
- Appointment/session duration cannot be silently changed as part of a time move.

## API additions

- `GET|POST /tenant/products/{productId}/travel/trips`
- `GET|POST /tenant/products/{productId}/travel/trips/{tripId}/departures`
- `POST /tenant/products/{productId}/travel/departures/{departureId}/bookings`
- `POST /tenant/products/{productId}/travel/bookings/{bookingId}/cancel`
- `POST /tenant/products/{productId}/travel/departures/{departureId}/transition`
- `POST /tenant/products/{productId}/travel/departures/{departureId}/reschedule`
- `POST /tenant/products/{productId}/travel/departures/{departureId}/reschedule`
- `GET /tenant/products/{productId}/travel/departures/{departureId}/manifest`
- `GET|POST /tenant/products/{productId}/hotel/rooms/{resourceId}/housekeeping`
- `POST /tenant/products/{productId}/education/students/{studentId}/customer`
- `POST /tenant/products/{productId}/education/classes/{classId}/booking`
- `POST /tenant/products/{productId}/education/classes/{classId}/transition`
- `POST /tenant/products/{productId}/education/enrollments/{enrollmentId}/transfer`
- `POST /tenant/products/{productId}/industry-workflow/{recordId}/reschedule`
- `POST /tenant/products/{productId}/salon/appointments/{appointmentId}/reschedule`
- `POST /tenant/products/{productId}/salon/staff/{staffId}/shifts`
- `GET|POST /tenant/products/{productId}/clinic/services`
- `GET|POST /tenant/products/{productId}/veterinary/services`
- `GET|POST /tenant/products/{productId}/event-venue/packages`
- `GET|POST /tenant/products/{productId}/photography/packages`
- `GET|POST /tenant/products/{productId}/hotel/rooms/{resourceId}/profile`

Mutating routes require authentication, CSRF validation, product/branch context and domain permissions.

## Migration
- `028_booking_capacity_verticals.sql`
- `029_booking_vertical_catalogs.sql`
- Adds Trip/Departure identity, travel booking references/idempotency, hotel housekeeping and room profiles, clinic/veterinary service catalogs, event/photography packages, Education class Resource/Booking references and the Salon-to-Staff profile link. Both migrations are additive and replay-safe.
- Migration is additive and replay-safe; historical travel bookings are not auto-mapped.

## Owner / operator gates still open

These are intentionally not guessed or silently defaulted:
- Booking timezone, DST and per-product business-local timezone policy.
- Cancellation windows, penalties, deposits and prepayment/refund policy for Hotel, Clinic, Veterinary, Education, Event Venue, Photography and Salon.
- Salon commission settlement/accounting semantics and Financial Engine contract.
- Education payment/refund policy.
- Event Hall contract clauses, liabilities and penalties.
- Sensitive medical/veterinary record retention, consent, access and audit policy; no medical record/diagnosis/prescription features were added.
- Photography file retention, privacy and deletion policy; no file retention workflow was invented.
- Production notification provider credentials and delivery receipts.
- Legacy data mapping remains operator-confirmed only.

## Verification status

- PHP 8.1 syntax and policy tests: passed.
- MySQL 8.0 integration and migration replay: passed.
- MariaDB 10.11 integration and migration replay: passed.
- Canonical schema imported twice on both database engines: passed.
- Migration count and additive schema assertions for migrations 028 and 029: passed.
- Phase 4.4 integration tests cover catalog contracts, CRM/Staff links, skill and scheduled-availability enforcement, overlap protection, idempotency, hotel housekeeping/check-in/checkout, Education attendance/transfers, and atomic rescheduling.
- No-show transitions for Salon, Clinic, Veterinary and Hotel synchronize the shared Booking and release capacity; terminal no-show records cannot be rescheduled.
- Four independent connections compete for the final Travel Departure seat; exactly one passenger booking is accepted and the manifest reports zero remaining capacity.
- Archiving an active Photography project cancels its shared Booking and releases Studio/Photographer Resources.
- Latest verified HEAD: `764d2a5f806ac8cd2b072a69c6b9b04d46716b13`.
- GitHub Actions run `47136394660`: PHP 8.1 syntax/policy, MySQL 8.0 integration + migration replay + canonical schema replay twice, and MariaDB 10.11 equivalents — all passed.

The PR remains Draft and has not been merged. Owner decisions listed above remain acceptance blockers. No production migration or deployment was performed.
