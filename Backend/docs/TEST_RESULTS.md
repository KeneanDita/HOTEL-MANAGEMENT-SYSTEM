# Hotel Management System — Backend Test Results

- **Date:** 2026-12-28
- **Backend Directory:** `Backend/`
- **Environment:** Arch Linux
- **Runtime:** `PHP 8.5.14 (cli)` (`PHP_CLI_SERVER_WORKERS=6`, `-d extension=pdo_mysql`)
- **Database:** `MariaDB 13.1.2` (isolated temporary instance)
- **Test Suite:** [Backend/tests/test_api.py](../tests/test_api.py)
- **Result:** **58 passed, 0 failed**

---

## 1. PHP Syntax Check (`php -l`)

- **Files checked:** 38 `.php` files
- **Result:** Passed (0 syntax errors)

---

## 2. Database Schema & Seed Verification

Imported [Backend/database/hotel_management.sql](../database/hotel_management.sql) cleanly with zero errors, including all foreign keys, composite FK `(room_id, hotel_id) → rooms(id, hotel_id)`, `CHECK` constraints, and indexes.

| Table | Seeded Rows |
|---|---:|
| `users` | 5 |
| `hotels` | 3 |
| `hotel_managers` | 3 |
| `rooms` | 11 |
| `amenities` | 8 |
| `hotel_amenities` | 19 |
| `bookings` | 5 |

---

## 3. End-to-End Integration Tests (`58/58` Passed)

### 1. Health & Public Browsing (10/10)
- [x] `GET /api/health returns 200 & connected`
- [x] `GET /api/hotels paginated`
- [x] `GET /api/hotels search & filter`
- [x] `GET /api/hotels/1 includes amenities`
- [x] `GET /api/hotels/1/rooms`
- [x] `GET /api/rooms filter by type & price`
- [x] `GET /api/amenities`
- [x] `GET /api/hotels/1/amenities`
- [x] `404 on unknown endpoint`
- [x] `405 on disallowed method`

### 2. Availability Validation (5/5)
- [x] `Reject past check-in date (422)`
- [x] `Reject checkout <= checkin (422)`
- [x] `Room 2 available for 3 nights with server price`
- [x] `Maintenance room 5 reports unavailable`
- [x] `Room 3 (booked days 5..8) excluded from available rooms`

### 3. Authentication, Privilege Escalation & CSRF (9/9)
- [x] `GET /api/auth/me unauthenticated -> 401`
- [x] `Register succeeds & forces customer role`
- [x] `Duplicate email registration -> 409`
- [x] `Authenticated PUT without CSRF token -> 403`
- [x] `Profile update succeeds with CSRF`
- [x] `Password change succeeds & rotates CSRF token`
- [x] `Logout succeeds`
- [x] `Wrong password -> 401`
- [x] `All demo accounts logged in`

### 4. Role-Based Access Control (8/8)
- [x] `Customer cannot list users (403)`
- [x] `Customer cannot create hotel (403)`
- [x] `Manager1 cannot edit unassigned Hotel 2 (403)`
- [x] `Manager1 cannot add room to unassigned Hotel 2 (403)`
- [x] `Manager cannot delete global amenity (403)`
- [x] `Manager cannot create customer booking (403)`
- [x] `Customer2 cannot view Customer1's booking (403)`
- [x] `Manager1 cannot view unassigned Hotel 2 booking (403)`

### 5. Hotel, Room, Amenity CRUD & Image Upload (10/10)
- [x] `Admin creates hotel (201)`
- [x] `Reject fake PHP upload (400)`
- [x] `Accept valid PNG upload (200)`
- [x] `Serve uploaded PNG image`
- [x] `Prevent deleting hotel with bookings/rooms (409)`
- [x] `Admin creates room (201)`
- [x] `Duplicate room number in same hotel -> 409`
- [x] `Manager creates amenity (201)`
- [x] `Sync hotel amenities`
- [x] `Detach hotel amenity`

### 6. Bookings, Server-Side Pricing & Double-Booking Prevention (10/10)
- [x] `Create booking calculates price server-side (3 * 100 = 300)`
- [x] `Reject overlapping booking (409)`
- [x] `Allow back-to-back booking on checkout day (201)`
- [x] `Reject guests > max_occupancy (422)`
- [x] `Customer cannot confirm own booking (403)`
- [x] `Admin confirms booking (pending -> confirmed)`
- [x] `Admin completes booking (confirmed -> completed)`
- [x] `Reject invalid transition (completed -> pending -> 409)`
- [x] `Customer2 cancels eligible booking (200)`
- [x] `Concurrent double-booking race (exactly 1x 201 and 4x 409)`

### 7. Dashboards & Statistics (6/6)
- [x] `Admin dashboard returns live stats`
- [x] `Manager dashboard scoped to assigned hotels`
- [x] `Customer dashboard returns profile & history`
- [x] `Auto-dispatch /api/dashboard works for customer`
- [x] `Customer blocked from admin dashboard (403)`
- [x] `Admin deletes global amenity (200)`

---

## 4. Notes & Cleanup

- Temporary MariaDB data directory and the test PNG uploaded to `Backend/storage/uploads/hotels/` were deleted after test completion.
- On Arch Linux, `extension=pdo_mysql` is disabled by default in `/etc/php/php.ini`; pass `-d extension=pdo_mysql` to `php` or enable it in `php.ini` when running locally.
- Note: MariaDB 13.1.2 was used for live testing; MySQL 8.0+ compatibility was ensured by using standard InnoDB SQL (`CHECK` constraints, composite FK, `SELECT ... FOR UPDATE`, `ATTR_EMULATE_PREPARES => false`).
