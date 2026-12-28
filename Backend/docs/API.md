# Hotel Management System — REST API Contract

This document is the integration contract for the frontend developer. All endpoints return JSON in a consistent envelope:

### Success Response
```json
{
  "success": true,
  "message": "Hotel retrieved successfully.",
  "data": { ... }
}
```

### Error Response
```json
{
  "success": false,
  "message": "Validation failed.",
  "data": {
    "errors": {
      "email": "Please provide a valid email address."
    }
  }
}
```

### Paginated Response (`data` shape)
```json
{
  "items": [ ... ],
  "pagination": {
    "total": 42,
    "page": 1,
    "per_page": 15,
    "total_pages": 3
  }
}
```
Pagination query params on list endpoints: `?page=1&per_page=15` (max `per_page` is `100`).

---

## Authentication, Sessions & CSRF (Important for `fetch()`)

- Authentication uses **native PHP sessions** stored in an `HttpOnly` cookie (`HMS_SESSION`).
- **Every `fetch()` call to authenticated endpoints MUST include `credentials: 'include'`.**
- State-changing authenticated requests (`POST`, `PUT`, `PATCH`, `DELETE`) require the **`X-CSRF-Token`** header.
- Obtain the token from:
  - `POST /api/auth/login` → `data.csrf_token` (also returned in `X-CSRF-Token` response header)
  - `POST /api/auth/register` → `data.csrf_token`
  - `GET /api/auth/me` → `data.csrf_token`
  - `GET /api/auth/csrf` → `data.csrf_token`
- When password is changed (`PUT /api/users/password`), the CSRF token is rotated — update your stored token with the new `data.csrf_token`.

Example Fetch helper:
```js
const response = await fetch('http://localhost:8000/api/bookings', {
  method: 'POST',
  credentials: 'include',
  headers: {
    'Content-Type': 'application/json',
    'X-CSRF-Token': csrfToken,
  },
  body: JSON.stringify({
    room_id: 2,
    check_in_date: '2026-06-10',
    check_out_date: '2026-06-13',
    guests_count: 2,
    special_requests: 'Early check-in if possible',
  }),
});
const result = await response.json();
```

---

## Seeded Demo Accounts

| Role | Email | Password | Assigned Hotels |
|---|---|---|---|
| Admin | `admin@hotelms.com` | `Admin@123` | All |
| Manager | `manager1@hotelms.com` | `Manager@123` | Hotels 1, 3 |
| Manager | `manager2@hotelms.com` | `Manager@123` | Hotel 2 |
| Customer | `customer1@hotelms.com` | `Customer@123` | — |
| Customer | `customer2@hotelms.com` | `Customer@123` | — |

---

## Endpoints

### System
| Method | Endpoint | Auth | Notes |
|---|---|---|---|
| GET | `/api/health` | Public | API & MySQL connectivity check |
| GET | `/api/uploads/hotels/{filename}` | Public | Serves validated uploaded hotel image |

### A. Authentication & Profile
| Method | Endpoint | Auth | CSRF | Request Body / Notes |
|---|---|---|---|---|
| POST | `/api/auth/register` | Public | No | `{ full_name, email, password, password_confirmation?, phone?, address? }` (always assigns `customer` role) |
| POST | `/api/auth/login` | Public | No | `{ email, password }` |
| POST | `/api/auth/logout` | Any auth | Yes | Destroys session & clears cookie |
| GET | `/api/auth/me` | Any auth | No | Returns `{ user, csrf_token }` (`assigned_hotel_ids` included for managers) |
| GET | `/api/auth/csrf` | Public | No | Returns `{ csrf_token }` |
| GET | `/api/users/profile` | Any auth | No | Returns current user's profile |
| PUT | `/api/users/profile` | Any auth | Yes | `{ full_name?, phone?, address? }` |
| PUT | `/api/users/password` | Any auth | Yes | `{ current_password, new_password, new_password_confirmation? }` (returns new `csrf_token`) |

### Admin User Management
| Method | Endpoint | Auth | CSRF | Notes |
|---|---|---|---|---|
| GET | `/api/users` | Admin | No | Query: `role`, `status`, `q`/`search`, `page`, `per_page` |
| GET | `/api/users/{id}` | Admin | No | Includes `assigned_hotels` for managers |
| POST | `/api/users` | Admin | Yes | `{ full_name, email, password, role, phone?, address?, status? }` |
| PUT | `/api/users/{id}` | Admin | Yes | Update user fields, role, status |
| DELETE | `/api/users/{id}` | Admin | Yes | Deletes user, or deactivates if user has bookings (or `?mode=deactivate`) |
| GET | `/api/users/{id}/hotels` | Admin | No | Hotels assigned to a manager |
| PUT | `/api/users/{id}/hotels` | Admin | Yes | `{ hotel_ids: [1, 3] }` |

### B. Hotels
| Method | Endpoint | Auth | CSRF | Notes |
|---|---|---|---|---|
| GET | `/api/hotels` | Public* | No | Query: `q`/`name`, `location`, `city`, `country`, `category`, `star_rating`, `min_rating`, `status`*, `assigned` (manager), `sort` (`name_asc`, `name_desc`, `rating_desc`, `rating_asc`, `newest`), `page`, `per_page` |
| GET | `/api/hotels/{id}` | Public* | No | Includes `amenities`, `total_rooms`, `min_price`, `max_price`, `image_url` |
| POST | `/api/hotels` | Admin | Yes | JSON or `multipart/form-data` (optional `image` file: JPEG/PNG/WebP ≤ 5 MB) |
| PUT | `/api/hotels/{id}` | Admin / Assigned Manager | Yes | JSON update (for multipart image updates use `POST /api/hotels/{id}` with `_method=PUT` or `POST /api/hotels/{id}/image`) |
| POST | `/api/hotels/{id}/image` | Admin / Assigned Manager | Yes | `multipart/form-data` with field name `image` |
| DELETE | `/api/hotels/{id}` | Admin | Yes | Blocks deletion when rooms/bookings exist; use `?mode=deactivate` |
| GET | `/api/hotels/{id}/managers` | Admin | No | List managers assigned to hotel |
| PUT | `/api/hotels/{id}/managers` | Admin | Yes | `{ manager_ids: [2] }` |

\* Public/customer callers only see `active` hotels.

### C. Rooms
| Method | Endpoint | Auth | CSRF | Notes |
|---|---|---|---|---|
| GET | `/api/rooms` | Public* | No | Query: `hotel_id`, `room_type`, `min_price`, `max_price`, `min_occupancy`/`guests`, `status`*, `q`, `sort` (`price_asc`, `price_desc`, `occupancy_desc`, `room_number_asc`, `newest`), `page`, `per_page` |
| GET | `/api/rooms/{id}` | Public* | No | Room details + hotel summary |
| GET | `/api/hotels/{id}/rooms` | Public* | No | Rooms belonging to hotel (supports same filters) |
| POST | `/api/rooms` | Admin / Assigned Manager | Yes | `{ hotel_id, room_number, room_type, description?, max_occupancy, bed_configuration, price_per_night, status? }` |
| PUT | `/api/rooms/{id}` | Admin / Assigned Manager | Yes | Partial or full update |
| DELETE | `/api/rooms/{id}` | Admin / Assigned Manager | Yes | Blocks delete if bookings exist; use `?mode=deactivate` |

### D. Availability
| Method | Endpoint | Auth | Notes |
|---|---|---|---|
| GET | `/api/availability` | Public | Query: `check_in`, `check_out` (YYYY-MM-DD), plus either `room_id` or `hotel_id`, optional `guests`, `room_type`, `min_price`, `max_price` |
| GET | `/api/hotels/{id}/available-rooms` | Public | Query: `check_in`, `check_out`, optional `guests`, `room_type`, `min_price`, `max_price` |

Also accepts `check_in_date` / `check_out_date` aliases.
Returns server-calculated `nights`, `price_per_night`, `total_price`, and `available` (+ `reason` when false).

### E. Amenities
| Method | Endpoint | Auth | CSRF | Notes |
|---|---|---|---|---|
| GET | `/api/amenities` | Public | No | Query: `q`/`search` |
| GET | `/api/amenities/{id}` | Public | No | Single amenity + `hotels_count` |
| POST | `/api/amenities` | Admin / Manager | Yes | `{ name, description?, icon? }` |
| PUT | `/api/amenities/{id}` | Admin / Manager | Yes | `{ name?, description?, icon? }` |
| DELETE | `/api/amenities/{id}` | Admin | Yes | Deletes global amenity & removes associations |
| GET | `/api/hotels/{id}/amenities` | Public* | No | Amenities attached to hotel |
| POST | `/api/hotels/{id}/amenities` | Admin / Assigned Manager | Yes | `{ amenity_id }` |
| PUT | `/api/hotels/{id}/amenities` | Admin / Assigned Manager | Yes | `{ amenity_ids: [1, 2, 5] }` (replaces list) |
| DELETE | `/api/hotels/{id}/amenities/{amenityId}` | Admin / Assigned Manager | Yes | Detaches amenity from hotel |

### F. Bookings
| Method | Endpoint | Auth | CSRF | Notes |
|---|---|---|---|---|
| GET | `/api/bookings` | Any auth | No | Scoped by role (Admin: all; Manager: assigned hotels; Customer: own). Query: `status`, `hotel_id`, `room_id`, `customer_id` (admin), `from_date`, `to_date`, `page`, `per_page` |
| GET | `/api/bookings/{id}` | Owner / Assigned Manager / Admin | No | Booking details |
| POST | `/api/bookings` | Customer / Admin | Yes | `{ room_id, hotel_id?, check_in_date, check_out_date, guests_count, special_requests?, customer_id? (admin only) }`. Prices are ALWAYS calculated on the server. Uses row-level locks (`FOR UPDATE`) to prevent double bookings. |
| PUT | `/api/bookings/{id}` | Owner / Assigned Manager / Admin | Yes | Updates pending/confirmed booking (rechecks availability & recalculates price transactionally) |
| PATCH | `/api/bookings/{id}/status` | Owner* / Assigned Manager / Admin | Yes | `{ status }`. Valid transitions: `pending -> confirmed \| cancelled`, `confirmed -> completed \| cancelled`. \*Customers may only transition eligible future bookings to `cancelled`. |
| DELETE | `/api/bookings/{id}` | Owner* / Assigned Manager / Admin | Yes | Cancels eligible booking |

### G. Dashboard & Statistics
| Method | Endpoint | Auth | Notes |
|---|---|---|---|
| GET | `/api/dashboard` | Any auth | Auto-dispatches to the current user's role dashboard |
| GET | `/api/dashboard/admin` | Admin | Users, role breakdown, hotels, rooms, booking counts, total revenue |
| GET | `/api/dashboard/manager` | Manager / Admin | Assigned hotels, rooms, available rooms, reservations by status, revenue (admin may pass `?manager_id=X`; optional `?hotel_id=Y`) |
| GET | `/api/dashboard/customer` | Customer | Profile summary, reservation counts, recent 10 bookings |

---

## Common HTTP Status Codes
- `200 OK` — Successful read/update/delete
- `201 Created` — Resource created
- `204 No Content` — CORS preflight
- `400 Bad Request` — Malformed JSON, invalid route ID, invalid business input
- `401 Unauthorized` — Not logged in or session expired
- `403 Forbidden` — Insufficient role/ownership or missing/invalid CSRF token
- `404 Not Found` — Resource or endpoint not found
- `405 Method Not Allowed` — Wrong HTTP method for route
- `409 Conflict` — Duplicate record, overlapping booking, invalid status transition, delete blocked by dependent records
- `422 Unprocessable Entity` — Field-level validation errors (`data.errors`)
- `500 Internal Server Error` — Unexpected server error (details logged server-side, never leaked)
