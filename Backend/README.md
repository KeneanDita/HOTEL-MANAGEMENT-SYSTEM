# Hotel Management System — Backend REST API

Plain **PHP 8.2+** object-oriented backend and **MySQL** RESTful API for the Hotel Management System. Zero frameworks, zero ORMs, zero Composer dependencies.

> **Scope note:** The `Backend/` directory contains the complete backend (API, business logic, authentication/RBAC, MySQL schema & seed data, upload handling, integration tests, and API contract docs). The frontend lives separately at the repository root and communicates over JSON REST endpoints.

## Stack
- **Language:** Plain PHP 8.2+ (OOP, strict types, custom PSR-4-style autoloader)
- **Database:** MySQL 8.0+ / MariaDB 10.6+ via **PDO** (prepared statements, `ATTR_EMULATE_PREPARES = false`)
- **Auth:** Native PHP sessions (`HttpOnly`, `SameSite`, strict mode, idle timeout) + `password_hash()` / `password_verify()` + CSRF protection
- **Communication:** RESTful JSON API (`GET`, `POST`, `PUT`, `PATCH`, `DELETE`)

## Folder Structure
```
Backend/
├── .env.example                 # Environment configuration template
├── .htaccess                    # Blocks direct Apache access to internal folders
├── router.php                   # Router for PHP built-in dev server
├── config/
│   ├── config.php               # Loads .env and central settings
│   └── Database.php             # PDO MySQL connection manager
├── app/
│   ├── autoload.php             # Namespace autoloader
│   ├── core/                    # Router, Request, AppException
│   ├── helpers/                 # Response, Validator, Csrf, FileUploader
│   ├── middleware/              # AuthMiddleware, RoleMiddleware, CsrfMiddleware
│   ├── models/                  # BaseModel, User, Hotel, Room, Amenity, Booking, Dashboard
│   ├── services/                # Auth, User, Hotel, Room, Amenity, Availability, Booking, Dashboard
│   └── controllers/             # Thin HTTP controllers matching each module
├── api/
│   ├── .htaccess                # Apache rewrite to index.php
│   └── index.php                # Single front controller & route table
├── database/
│   └── hotel_management.sql     # Complete MySQL schema + constraints + sample data
├── storage/
│   └── uploads/hotels/          # Secure hotel image upload directory (exec disabled)
├── tests/
│   └── test_api.py              # End-to-end REST API integration test suite
├── docs/
│   ├── API.md                   # Complete REST API contract for frontend developer
│   └── TEST_RESULTS.md          # Verification & integration test results
└── README.md
```

## Setup Instructions

All commands below assume you are in the `Backend/` directory (`cd Backend`).

### 1. Import the Database
Create the database and load tables + sample data:
```bash
mysql -u root -p < database/hotel_management.sql
```

### 2. Configure Environment
Copy `.env.example` to `.env` and update your MySQL credentials and allowed frontend origins:
```bash
cp .env.example .env
```

### 3. Run Locally
**Option A — PHP built-in server (quickest):**
```bash
php -S localhost:8000 router.php
```
*(Or from the repository root: `php -S localhost:8000 -t Backend Backend/router.php`.)*

**Option B — Apache / XAMPP:**
Place the `Backend/` folder in your web root (e.g. `htdocs/hotel-management/Backend`) with `mod_rewrite` enabled. The API will be accessible at:
`http://localhost/hotel-management/Backend/api/...`

### 4. Verify API Health
```bash
curl http://localhost:8000/api/health
```

### 5. Run the Integration Test Suite
```bash
python3 tests/test_api.py http://localhost:8000
```
*(Or from the repository root: `python3 Backend/tests/test_api.py http://localhost:8000`.)*

### 6. Quick Manual Smoke Test (curl)
```bash
# Login as customer and save cookies + extract CSRF token
curl -i -c cookies.txt -X POST http://localhost:8000/api/auth/login \
  -H "Content-Type: application/json" \
  -d '{"email":"customer1@hotelms.com","password":"Customer@123"}'

# Browse hotels (public)
curl http://localhost:8000/api/hotels

# Check availability for a hotel & date range
curl "http://localhost:8000/api/hotels/1/available-rooms?check_in=2027-01-10&check_out=2027-01-13&guests=2"

# Create a booking (replace YOUR_CSRF_TOKEN with csrf_token from login)
curl -b cookies.txt -X POST http://localhost:8000/api/bookings \
  -H "Content-Type: application/json" \
  -H "X-CSRF-Token: YOUR_CSRF_TOKEN" \
  -d '{"room_id":2,"check_in_date":"2027-01-10","check_out_date":"2027-01-13","guests_count":2}'
```

## Key Security & Integrity Features
- **Double-booking prevention:** `BookingService` wraps creation, updates, and confirmations in PDO transactions using `SELECT ... FOR UPDATE` row locking on the room and overlapping active bookings (`pending`, `confirmed`) over half-open intervals `[check_in_date, check_out_date)`.
- **Database integrity:** Composite foreign key `(room_id, hotel_id) -> rooms(id, hotel_id)` ensures a booking's room always belongs to its hotel at the DB level; `CHECK` constraints enforce valid dates, occupancy, prices, and ratings.
- **Server-side pricing:** `nights` and `total_price` are always computed server-side from the room's DB rate; client-submitted prices are ignored.
- **RBAC & Ownership:** Enforced on the backend for Admin, Manager (scoped to assigned hotels via `hotel_managers`), and Customer (scoped to own bookings). Self-registration always assigns `customer`.
- **CSRF protection:** Required via `X-CSRF-Token` on all session-authenticated state-changing requests (`POST`, `PUT`, `PATCH`, `DELETE`).
- **Secure uploads:** Hotel images are validated via `finfo` real MIME type + `getimagesize()`, renamed randomly, capped in size, and stored with script execution disabled.

## API Reference & Test Results
- [Backend/docs/API.md](docs/API.md) — Every endpoint, parameter, request/response format, and frontend `fetch()` example.
- [Backend/docs/TEST_RESULTS.md](docs/TEST_RESULTS.md) — Latest syntax, schema, and end-to-end integration test results.
