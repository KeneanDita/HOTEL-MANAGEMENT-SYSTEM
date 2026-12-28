# HOTEL MANAGEMENT SYSTEM
## Project Development Instructions for GitHub Copilot

### 1. Project Objective

Develop a complete, functional, web-based Hotel Management System using PHP and RESTful Web Services.

The system must allow hotel administrators and managers to manage hotels, rooms, amenities, users, and reservations through a web-based interface.

The application must also expose REST API endpoints that allow client applications to communicate with the Hotel Management System.

**For this development stage, focus exclusively on the Hotel Management System.**

Do not implement or integrate Tour Management, Restaurant Management, Taxi Management, or any other external services.

The architecture should be designed so that external integrations can be added in the future without restructuring the entire application.

---

### 2. Mandatory Technologies

Use only the following technologies:

**Frontend**
- HTML5
- CSS3
- Vanilla JavaScript
- Fetch API for communicating with REST endpoints

**Backend**
- Plain PHP (preferably PHP 8.2 or newer).
- Object-oriented PHP.
- Native PHP sessions where appropriate.
- PHP PDO for database connectivity.

**Database**
- MySQL.

**Communication**
- RESTful Web Services.
- HTTP methods: GET, POST, PUT, PATCH, DELETE.
- JSON for API request and response data.

### Strict Restrictions

Do NOT use:
- Laravel.
- Symfony.
- CodeIgniter.
- Slim.
- Any PHP framework.
- React.
- Angular.
- Vue.js.
- Bootstrap or other CSS frameworks.
- Any ORM.

Implement the application using native PHP, HTML, CSS, JavaScript, and custom classes and methods.

---

### 3. System Architecture

Implement a client-server architecture.

The system should have three primary layers:

**A. Presentation Layer**
- HTML pages.
- CSS styling.
- JavaScript interactions.
- Dashboard interfaces.
- Forms and tables.
- Fetch API requests.

**B. Application and REST API Layer**
- PHP controllers.
- PHP models.
- Authentication and authorization.
- Business logic.
- REST API endpoints.
- JSON response handling.

**C. Database Layer**
- MySQL database.
- PDO database connection.
- SQL queries.
- Data validation.
- Relational database operations.

The frontend must communicate with the backend through REST API endpoints rather than directly accessing the database.

---

### 4. User Management and Authentication

Implement a complete authentication and user management module.

#### User Roles

The system must support three roles:

1. Admin
2. Manager
3. Customer

#### Functionalities

**Registration**
- Register users.
- Collect name, email, password, and other necessary profile information.
- Validate email addresses.
- Prevent duplicate email registrations.
- Hash passwords securely using PHP password_hash().

**Login**
- Authenticate users using email and password.
- Verify credentials using password_verify().
- Create secure PHP sessions.
- Redirect users according to their roles.

**Logout**
- Destroy the active session.
- Clear authentication data.

**Profile Management**
- View user profiles.
- Update profile information.
- Change passwords.
- View account details.

**Role-Based Access Control**

Admin:
- Full system access.
- Manage users.
- Manage hotels.
- Manage rooms.
- Manage amenities.
- View all bookings.
- View system statistics.

Manager:
- Manage assigned hotel information.
- Manage rooms and amenities.
- View and manage bookings for assigned hotels.
- View hotel statistics.

Customer:
- Browse hotels.
- View hotel details.
- View available rooms.
- Make reservations.
- View personal booking history.
- Cancel eligible reservations.

The backend must enforce authorization. Hiding dashboard buttons alone is not sufficient.

---

### 5. Hotel Management Module

This is the core module of the application.

Implement complete CRUD functionality.

#### A. Hotel Management

**Create Hotel**
- Hotel name.
- Description.
- Location.
- Address.
- City.
- Country.
- Contact number.
- Email.
- Hotel category or star rating.
- Hotel image.
- Status.

**View Hotels**
- Display all hotels.
- View individual hotel details.
- Search hotels by name.
- Filter by location.
- Filter by hotel category.

**Update Hotel**
- Edit hotel information.
- Update contact details.
- Update descriptions.
- Update hotel images.
- Change hotel status.

**Delete Hotel**
- Delete or deactivate hotels.
- Prevent deletion when existing bookings or dependent records would be affected.

#### B. Room Management

Each hotel can have multiple rooms.

Implement:

**Create Rooms**
- Hotel ID.
- Room number.
- Room type.
- Description.
- Maximum occupancy.
- Bed configuration.
- Price per night.
- Room status.

**Room Types**
- Single Room.
- Double Room.
- Twin Room.
- Deluxe Room.
- Suite.
- Other configurable types.

**Room Operations**
- Create rooms.
- View rooms.
- Update room information.
- Delete or deactivate rooms.
- Search rooms.
- Filter rooms by hotel.
- Filter by room type.
- Filter by price.

#### C. Room Availability Management

Implement a room availability system.

The system must:
- Check whether a room is available for selected dates.
- Consider existing confirmed bookings.
- Prevent overlapping reservations.
- Calculate the number of nights.
- Calculate the total reservation price.
- Prevent reservations when a room is unavailable.

Availability must be calculated using reservation dates, not simply by checking whether a room's status is marked available.

#### D. Hotel Amenities Management

Implement the ability to:

- Create amenities.
- View amenities.
- Update amenities.
- Delete amenities.
- Associate amenities with specific hotels.

Examples:
- Wi-Fi.
- Swimming pool.
- Restaurant.
- Gym.
- Parking.
- Spa.
- Conference room.
- Air conditioning.

A hotel can have multiple amenities, and an amenity can belong to multiple hotels.

Use a many-to-many relationship in the database.

---

### 6. Booking and Reservation Management

Develop a complete hotel room reservation system.

#### A. Create Reservation

Customers should be able to:

1. Select a hotel.
2. Select an available room.
3. Select check-in date.
4. Select check-out date.
5. Specify the number of guests.
6. View the price calculation.
7. Confirm their reservation.

The system must calculate:

Total Price = Price Per Night × Number of Nights.

#### B. Booking Information

Each reservation should contain:

- Booking ID.
- Customer ID.
- Hotel ID.
- Room ID.
- Check-in date.
- Check-out date.
- Number of guests.
- Number of nights.
- Total price.
- Booking status.
- Booking date.

#### C. Booking Status

Support the following statuses:

- Pending.
- Confirmed.
- Cancelled.
- Completed.

#### D. Booking Operations

Admin:
- View all reservations.
- Confirm reservations.
- Cancel reservations.
- View booking details.
- View booking history.

Manager:
- View reservations for assigned hotels.
- Confirm or cancel eligible reservations.
- View reservation details.

Customer:
- Create reservations.
- View personal reservations.
- View reservation details.
- Cancel eligible reservations.

#### E. Booking Validation

Implement server-side validation to:

- Ensure check-out is after check-in.
- Prevent bookings for past dates.
- Ensure guest count does not exceed room capacity.
- Prevent overlapping active reservations.
- Prevent booking unavailable rooms.
- Calculate prices on the server rather than trusting frontend calculations.

Use database transactions and appropriate locking to prevent double bookings when multiple customers attempt to reserve the same room.

---

### 7. Dashboard and Statistics

Develop dashboards based on user roles.

#### Admin Dashboard

Display:
- Total registered users.
- Total hotels.
- Total rooms.
- Total bookings.
- Confirmed bookings.
- Pending bookings.
- Cancelled bookings.
- Total booking revenue.

Provide management access to all system modules.

#### Manager Dashboard

Display:
- Assigned hotels.
- Total rooms.
- Available rooms.
- Total reservations.
- Pending reservations.
- Confirmed reservations.
- Booking revenue for assigned hotels.

#### Customer Dashboard

Display:
- Profile information.
- Total reservations.
- Upcoming reservations.
- Completed reservations.
- Cancelled reservations.
- Recent booking history.

Statistics must come from actual database records.

---

### 8. RESTful Web Services API

Implement REST API endpoints for all major system functionalities.

Use a consistent JSON response structure.

Example successful response:

{
  "success": true,
  "message": "Hotel retrieved successfully",
  "data": {
    "id": 1,
    "name": "Example Hotel"
  }
}

Example error response:

{
  "success": false,
  "message": "Hotel not found",
  "data": null
}

#### A. Authentication API

| HTTP Method | Endpoint | Function |
|---|---|---|
| POST | /api/auth/register | Register user |
| POST | /api/auth/login | Login |
| POST | /api/auth/logout | Logout |
| GET | /api/auth/me | Get authenticated user |
| PUT | /api/users/profile | Update profile |
| PUT | /api/users/password | Change password |

#### B. Hotel API

| HTTP Method | Endpoint | Function |
|---|---|---|
| GET | /api/hotels | Get all hotels |
| GET | /api/hotels/{id} | Get hotel details |
| POST | /api/hotels | Create hotel |
| PUT | /api/hotels/{id} | Update hotel |
| DELETE | /api/hotels/{id} | Delete/deactivate hotel |

#### C. Room API

| HTTP Method | Endpoint | Function |
|---|---|---|
| GET | /api/rooms | Get all rooms |
| GET | /api/rooms/{id} | Get room details |
| POST | /api/rooms | Create room |
| PUT | /api/rooms/{id} | Update room |
| DELETE | /api/rooms/{id} | Delete/deactivate room |
| GET | /api/hotels/{id}/rooms | Get rooms belonging to a hotel |

#### D. Availability API

| HTTP Method | Endpoint | Function |
|---|---|---|
| GET | /api/availability | Check room availability |
| GET | /api/hotels/{id}/available-rooms | Get available rooms for a date range |

Availability requests must support check-in and check-out dates.

#### E. Amenities API

| HTTP Method | Endpoint | Function |
|---|---|---|
| GET | /api/amenities | Get amenities |
| POST | /api/amenities | Create amenity |
| PUT | /api/amenities/{id} | Update amenity |
| DELETE | /api/amenities/{id} | Delete amenity |
| GET | /api/hotels/{id}/amenities | Get hotel amenities |

#### F. Booking API

| HTTP Method | Endpoint | Function |
|---|---|---|
| GET | /api/bookings | Get bookings (authorized roles) |
| GET | /api/bookings/{id} | Get booking details |
| POST | /api/bookings | Create booking |
| PUT | /api/bookings/{id} | Update eligible booking information |
| PATCH | /api/bookings/{id}/status | Update booking status |
| DELETE | /api/bookings/{id} | Cancel eligible booking |

Implement authorization and ownership checks for every protected endpoint.

---

### 9. MySQL Database Design

Create a relational MySQL database.

At minimum, consider the following tables:

1. users
2. hotels
3. rooms
4. amenities
5. hotel_amenities
6. bookings

Suggested relationships:

- One user can create multiple bookings.
- One hotel can contain multiple rooms.
- One hotel can have multiple amenities.
- One amenity can belong to multiple hotels.
- One room can have multiple bookings over different date ranges.
- One manager can manage one or multiple assigned hotels.

Add the necessary primary keys, foreign keys, indexes, unique constraints, and timestamps.

Use appropriate database constraints and indexes for booking availability queries.

Generate a complete SQL file that creates the database and tables and inserts sample data for testing.

---

### 10. Frontend Pages

Create the following pages using HTML, CSS, and vanilla JavaScript.

**Public Pages**
- Home page.
- Hotel listings.
- Hotel details.
- Room listings.
- Login.
- Registration.

**Admin Pages**
- Admin dashboard.
- User management.
- Hotel management.
- Room management.
- Amenity management.
- Booking management.
- Statistics.

**Manager Pages**
- Manager dashboard.
- Assigned hotel management.
- Room management.
- Amenity management.
- Booking management.

**Customer Pages**
- Customer dashboard.
- Hotel browsing.
- Room browsing.
- Room reservation.
- My bookings.
- Profile management.

The frontend must communicate with PHP REST API endpoints using JavaScript Fetch API.

Do not access MySQL directly from JavaScript.

---

### 11. Security Requirements

Implement:

- Password hashing.
- Prepared SQL statements using PDO.
- Server-side input validation.
- Role-based access control.
- Session security.
- CSRF protection for session-authenticated state-changing requests.
- Protection against SQL injection.
- Protection against XSS.
- Secure file upload validation for hotel images.
- Booking ownership validation.
- Proper error handling.

Never expose database credentials or sensitive server information in API responses.

---

### 12. Project Development Structure

Use a clean, modular folder structure.

Suggested structure:

hotel-management/
│
├── config/
│   └── Database.php
│
├── app/
│   ├── controllers/
│   │   ├── AuthController.php
│   │   ├── UserController.php
│   │   ├── HotelController.php
│   │   ├── RoomController.php
│   │   ├── AmenityController.php
│   │   └── BookingController.php
│   │
│   ├── models/
│   │   ├── User.php
│   │   ├── Hotel.php
│   │   ├── Room.php
│   │   ├── Amenity.php
│   │   └── Booking.php
│   │
│   ├── services/
│   │   ├── AuthService.php
│   │   ├── HotelService.php
│   │   ├── RoomService.php
│   │   ├── AvailabilityService.php
│   │   └── BookingService.php
│   │
│   ├── middleware/
│   │   ├── AuthMiddleware.php
│   │   └── RoleMiddleware.php
│   │
│   └── helpers/
│       └── Response.php
│
├── api/
│   └── index.php
│
├── public/
│   ├── index.html
│   ├── hotels.html
│   ├── hotel-details.html
│   ├── login.html
│   ├── register.html
│   │
│   ├── admin/
│   ├── manager/
│   ├── customer/
│   │
│   ├── css/
│   ├── js/
│   └── uploads/
│
├── database/
│   └── hotel_management.sql
│
└── README.md

This is a suggested structure. Adjust it when necessary while maintaining separation of responsibilities.

---

### 13. Development Workflow

Do not generate the entire project at once.

Follow this development order:

**Phase 1: Architecture and Database**
- Finalize architecture.
- Create folder structure.
- Design ER diagram.
- Create MySQL database.
- Create database tables.
- Insert sample records.

**Phase 2: Backend Foundation**
- Implement PDO connection.
- Create reusable response handler.
- Implement REST API routing.
- Implement request validation.
- Implement error handling.

**Phase 3: Authentication**
- Registration.
- Login.
- Logout.
- User roles.
- Profile management.
- Authorization middleware.

**Phase 4: Hotel Management**
- Hotel CRUD.
- Hotel search.
- Hotel filtering.

**Phase 5: Room Management**
- Room CRUD.
- Room types.
- Room capacity.
- Room pricing.

**Phase 6: Amenities**
- Amenity CRUD.
- Hotel-amenity relationships.

**Phase 7: Availability and Booking**
- Availability checking.
- Reservation creation.
- Booking validation.
- Booking status management.
- Booking history.

**Phase 8: Frontend**
- Build dashboards.
- Build management interfaces.
- Connect frontend pages to REST APIs.
- Implement user interactions.

**Phase 9: Testing**
- Test every REST endpoint.
- Test database operations.
- Test user permissions.
- Test room availability.
- Test double-booking prevention.
- Test the complete application.

---

### 14. Instructions for Copilot

Before writing any code:

1. Analyze these requirements.
2. Propose the complete architecture.
3. Design the database schema and relationships.
4. Create the project folder structure.
5. Define all REST API endpoints.
6. Identify the responsibilities of each PHP class.

Then wait for instructions before proceeding with implementation.

When implementing:

- Generate complete, functional code.
- Specify the exact filename for each code file.
- Explain where each file belongs.
- Avoid unnecessary code duplication.
- Follow object-oriented programming principles.
- Keep controllers, models, services, and database logic separate.
- Make sure all API endpoints work with the actual MySQL database.
- Test each module before moving to the next.

