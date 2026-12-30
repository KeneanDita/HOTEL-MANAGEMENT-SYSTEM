# Luma frontend

Native HTML, CSS and JavaScript. The PHP API and MySQL/MariaDB are the source of application data.

## Local preview

From the repository root, import Backend/database/hotel_management.sql into a fresh development database, configure Backend/.env for your local database or set DB_HOST, DB_PORT, DB_NAME, DB_USER and DB_PASS, then run:

    php -S localhost:8000 -t Frontend router.php

Open http://localhost:8000. Demo accounts are documented in Backend/docs/API.md. On Windows XAMPP, check the actual database port in its configuration.

## Verification

GitHub Actions runs PHP and JavaScript syntax checks, Chromium browser smoke tests and 58 backend integration tests against an isolated database. The smoke tests cover public browsing at 360, 768 and 1440 pixels, carousel controls, navigation hover contrast, password visibility, login, profile access, customer reservation and cancellation, administrative management lists and amenity CRUD, and manager property scope. The latest local verification passed in Chrome and Edge, and all 58 backend integration tests passed against a separate QA database.

To run the browser suite locally, install Python Playwright and Chromium, start the app against a disposable development database, and run:

    python Frontend/tests/smoke.py

The browser suite writes bookings and a temporary amenity, removing the amenity after checking CRUD. The backend integration suite also writes test records; use a disposable database for both.

## Remaining verification

- Full accessibility audit with assistive technology and automated WCAG checks.
- Firefox/Safari testing and Core Web Vitals measurements on production hosting.
- Manual review of all management forms, uploads, assignments and failure states.
- Production hosting and deployment configuration.

## Course project scope

The hotel service provider includes the public booking experience, customer account and reservation pages, and admin and manager operations backed by the documented REST API. The course-wide tourist integration page requires the other groups' tour, restaurant and taxi API contracts and agreed authentication. Visitor statistics and the repeated tour-guide registration requirement require clarification from the instructor. Production deployment and independent review are also pending.
