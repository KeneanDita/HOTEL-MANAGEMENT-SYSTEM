# Luma frontend

Native HTML, CSS and JavaScript. The PHP API and MySQL/MariaDB are the source of application data.

## Local preview

From the repository root, import Backend/database/hotel_management.sql into a fresh development database, configure Backend/.env for your local database or set DB_HOST, DB_PORT, DB_NAME, DB_USER and DB_PASS, then run:

    php -S localhost:8000 -t Frontend router.php

Open http://localhost:8000. Demo accounts are documented in Backend/docs/API.md. On Windows XAMPP, check the actual database port in its configuration.

## Verification

GitHub Actions runs PHP and JavaScript syntax checks, Chromium browser smoke tests and 58 backend integration tests against an isolated database. The smoke tests cover public browsing at 360, 768 and 1440 pixels, carousel controls, login, profile access, customer reservation and cancellation, administrative management lists and amenity CRUD, and manager property scope.

To run the browser suite locally, install Python Playwright and Chromium, start the app against a disposable development database, and run:

    python Frontend/tests/smoke.py

The browser suite writes bookings and a temporary amenity, removing the amenity after checking CRUD. The backend integration suite also writes test records; use a disposable database for both.

## Remaining verification

- Full accessibility audit with assistive technology and automated WCAG checks.
- Firefox/Safari testing and Core Web Vitals measurements on production hosting.
- Manual review of all management forms, uploads, assignments and failure states.
- Production hosting and deployment configuration.
- Feliz heading font file (Fenix body font is bundled; the heading currently uses a local font or fallback).
