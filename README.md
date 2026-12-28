# Hotel Management System

Web-based Hotel Management System with a separated backend and frontend workspace.

## Repository Structure

```
.
├── Backend/                 # Plain PHP 8.2+ OOP & MySQL RESTful API
├── Project Description.md   # Overall project specification
├── LICENSE
└── README.md
```

> The frontend can be added in its own directory (e.g. `Frontend/`) alongside `Backend/`, communicating with the backend over the JSON REST API.

## Backend Quick Links

- [Backend Setup & Overview](Backend/README.md)
- [REST API Contract](Backend/docs/API.md)
- [Backend Test Results](Backend/docs/TEST_RESULTS.md)

## Quick Start (Backend)

```bash
cd Backend
cp .env.example .env
mysql -u root -p < database/hotel_management.sql
php -S localhost:8000 router.php
```
