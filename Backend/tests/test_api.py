#!/usr/bin/env python3
"""
End-to-end REST API integration test suite for the Hotel Management System backend.
Uses only Python standard library modules.

Usage:
    python3 Backend/tests/test_api.py http://localhost:8000
    # or from inside Backend/:
    python3 tests/test_api.py http://localhost:8000
"""

import base64
import concurrent.futures
import datetime
import http.cookiejar
import json
import sys
import urllib.error
import urllib.request
import uuid

BASE_URL = (sys.argv[1] if len(sys.argv) > 1 else "http://localhost:8000").rstrip("/")

# Minimal valid 1x1 PNG bytes
TINY_PNG = base64.b64decode(
    "iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII="
)

passed = 0
failed = []


class ApiClient:
    def __init__(self, base_url: str):
        self.base_url = base_url
        self.jar = http.cookiejar.CookieJar()
        self.opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(self.jar))
        self.csrf_token = None

    def request(self, method: str, path: str, body=None, csrf=True, headers=None):
        url = self.base_url + path
        req_headers = {"Accept": "application/json"}
        data = None

        if body is not None:
            data = json.dumps(body).encode("utf-8")
            req_headers["Content-Type"] = "application/json"

        if csrf and self.csrf_token and method in ("POST", "PUT", "PATCH", "DELETE"):
            req_headers["X-CSRF-Token"] = self.csrf_token

        if headers:
            req_headers.update(headers)

        req = urllib.request.Request(url, data=data, headers=req_headers, method=method)
        try:
            with self.opener.open(req, timeout=15) as resp:
                raw = resp.read()
                header_csrf = resp.headers.get("X-CSRF-Token")
                if header_csrf:
                    self.csrf_token = header_csrf
                ctype = resp.headers.get("Content-Type", "")
                if "application/json" in ctype:
                    return resp.status, json.loads(raw.decode("utf-8")), dict(resp.headers)
                return resp.status, raw, dict(resp.headers)
        except urllib.error.HTTPError as e:
            raw = e.read()
            ctype = e.headers.get("Content-Type", "") if e.headers else ""
            if "application/json" in ctype:
                return e.code, json.loads(raw.decode("utf-8")), dict(e.headers or {})
            return e.code, raw.decode("utf-8", errors="replace"), dict(e.headers or {})

    def upload(self, path: str, field_name: str, filename: str, content: bytes, content_type: str, csrf=True):
        boundary = "----HMSBoundary" + uuid.uuid4().hex
        parts = [
            f"--{boundary}\r\n".encode(),
            f'Content-Disposition: form-data; name="{field_name}"; filename="{filename}"\r\n'.encode(),
            f"Content-Type: {content_type}\r\n\r\n".encode(),
            content,
            f"\r\n--{boundary}--\r\n".encode(),
        ]
        data = b"".join(parts)
        headers = {"Content-Type": f"multipart/form-data; boundary={boundary}", "Accept": "application/json"}
        if csrf and self.csrf_token:
            headers["X-CSRF-Token"] = self.csrf_token
        req = urllib.request.Request(self.base_url + path, data=data, headers=headers, method="POST")
        try:
            with self.opener.open(req, timeout=15) as resp:
                return resp.status, json.loads(resp.read().decode("utf-8"))
        except urllib.error.HTTPError as e:
            return e.code, json.loads(e.read().decode("utf-8"))

    def login(self, email: str, password: str):
        status, payload, _ = self.request("POST", "/api/auth/login", {"email": email, "password": password}, csrf=False)
        assert status == 200 and payload.get("success"), f"Login failed for {email}: {status} {payload}"
        self.csrf_token = payload["data"]["csrf_token"]
        return payload["data"]["user"]


def check(name: str, condition: bool, detail=""):
    global passed
    if condition:
        passed += 1
        print(f"  [PASS] {name}")
    else:
        failed.append(f"{name}: {detail}")
        print(f"  [FAIL] {name} -> {detail}")


def future_date(days_ahead: int) -> str:
    return (datetime.date.today() + datetime.timedelta(days=days_ahead)).isoformat()


def past_date(days_ago: int) -> str:
    return (datetime.date.today() - datetime.timedelta(days=days_ago)).isoformat()


def main():
    print(f"Running Hotel Management API tests against {BASE_URL}\n")

    anon = ApiClient(BASE_URL)
    admin = ApiClient(BASE_URL)
    manager1 = ApiClient(BASE_URL)
    customer1 = ApiClient(BASE_URL)
    customer2 = ApiClient(BASE_URL)

    # 1. Health & Public Endpoints
    print("1. Health & Public Browsing")
    s, p, _ = anon.request("GET", "/api/health")
    check("GET /api/health returns 200 & connected", s == 200 and p["data"]["database"] == "connected", (s, p))

    s, p, _ = anon.request("GET", "/api/hotels?per_page=10")
    check("GET /api/hotels paginated", s == 200 and p["data"]["pagination"]["total"] >= 3, (s, p))

    s, p, _ = anon.request("GET", "/api/hotels?q=Horizon&location=Bole&star_rating=5")
    check("GET /api/hotels search & filter", s == 200 and len(p["data"]["items"]) == 1, (s, p))

    s, p, _ = anon.request("GET", "/api/hotels/1")
    check("GET /api/hotels/1 includes amenities", s == 200 and len(p["data"]["amenities"]) >= 1, (s, p))

    s, p, _ = anon.request("GET", "/api/hotels/1/rooms")
    check("GET /api/hotels/1/rooms", s == 200 and p["data"]["pagination"]["total"] >= 4, (s, p))

    s, p, _ = anon.request("GET", "/api/rooms?room_type=Suite&min_price=200")
    check("GET /api/rooms filter by type & price", s == 200 and len(p["data"]["items"]) >= 1, (s, p))

    s, p, _ = anon.request("GET", "/api/amenities")
    check("GET /api/amenities", s == 200 and len(p["data"]) >= 8, (s, p))

    s, p, _ = anon.request("GET", "/api/hotels/1/amenities")
    check("GET /api/hotels/1/amenities", s == 200 and len(p["data"]) >= 5, (s, p))

    # Unknown endpoint / wrong method
    s, p, _ = anon.request("GET", "/api/nonexistent")
    check("404 on unknown endpoint", s == 404 and p["success"] is False, (s, p))

    s, p, _ = anon.request("PATCH", "/api/health")
    check("405 on disallowed method", s == 405 and p["success"] is False, (s, p))

    # 2. Availability validation
    print("\n2. Availability Validation")
    s, p, _ = anon.request("GET", f"/api/availability?room_id=2&check_in={past_date(2)}&check_out={future_date(2)}")
    check("Reject past check-in date (422)", s == 422, (s, p))

    s, p, _ = anon.request("GET", f"/api/availability?room_id=2&check_in={future_date(10)}&check_out={future_date(10)}")
    check("Reject checkout <= checkin (422)", s == 422, (s, p))

    s, p, _ = anon.request("GET", f"/api/availability?room_id=2&check_in={future_date(40)}&check_out={future_date(43)}&guests=2")
    check("Room 2 available for 3 nights with server price", s == 200 and p["data"]["available"] is True and p["data"]["nights"] == 3 and p["data"]["total_price"] == 435.0, (s, p))

    s, p, _ = anon.request("GET", f"/api/availability?room_id=5&check_in={future_date(40)}&check_out={future_date(42)}")
    check("Maintenance room 5 reports unavailable", s == 200 and p["data"]["available"] is False, (s, p))

    s, p, _ = anon.request("GET", f"/api/hotels/1/available-rooms?check_in={future_date(5)}&check_out={future_date(8)}")
    room_ids_blocked = [r["id"] for r in p["data"]["rooms"]] if s == 200 else []
    check("Room 3 (booked days 5..8) excluded from available rooms", s == 200 and 3 not in room_ids_blocked and 2 in room_ids_blocked, (s, room_ids_blocked))

    # 3. Authentication & Security
    print("\n3. Authentication, Privilege Escalation & CSRF")
    s, p, _ = anon.request("GET", "/api/auth/me")
    check("GET /api/auth/me unauthenticated -> 401", s == 401, (s, p))

    new_email = f"test_{uuid.uuid4().hex[:8]}@example.com"
    new_user = ApiClient(BASE_URL)
    s, p, _ = new_user.request("POST", "/api/auth/register", {
        "full_name": "Test Guest",
        "email": new_email,
        "password": "Password123!",
        "password_confirmation": "Password123!",
        "role": "admin",  # MUST be ignored
    }, csrf=False)
    check("Register succeeds & forces customer role", s == 201 and p["data"]["user"]["role"] == "customer", (s, p))

    s, p, _ = anon.request("POST", "/api/auth/register", {
        "full_name": "Dup Guest",
        "email": new_email,
        "password": "Password123!",
    }, csrf=False)
    check("Duplicate email registration -> 409", s == 409, (s, p))

    # CSRF check
    s, p, _ = new_user.request("PUT", "/api/users/profile", {"full_name": "No CSRF"}, csrf=False)
    check("Authenticated PUT without CSRF token -> 403", s == 403, (s, p))

    # Profile update & password change
    s, p, _ = new_user.request("PUT", "/api/users/profile", {"full_name": "Updated Guest", "phone": "+251-911-999999"})
    check("Profile update succeeds with CSRF", s == 200 and p["data"]["full_name"] == "Updated Guest", (s, p))

    old_csrf = new_user.csrf_token
    s, p, _ = new_user.request("PUT", "/api/users/password", {
        "current_password": "Password123!",
        "new_password": "NewPassword456!",
        "new_password_confirmation": "NewPassword456!",
    })
    check("Password change succeeds & rotates CSRF token", s == 200 and p["data"]["csrf_token"] != old_csrf, (s, p))

    s, p, _ = new_user.request("POST", "/api/auth/logout")
    check("Logout succeeds", s == 200, (s, p))

    # Login seeded accounts
    s, p, _ = anon.request("POST", "/api/auth/login", {"email": "admin@hotelms.com", "password": "wrong"}, csrf=False)
    check("Wrong password -> 401", s == 401, (s, p))

    admin.login("admin@hotelms.com", "Admin@123")
    manager1.login("manager1@hotelms.com", "Manager@123")
    customer1.login("customer1@hotelms.com", "Customer@123")
    customer2.login("customer2@hotelms.com", "Customer@123")
    check("All demo accounts logged in", True)

    # 4. RBAC Enforcement
    print("\n4. Role-Based Access Control")
    s, p, _ = customer1.request("GET", "/api/users")
    check("Customer cannot list users (403)", s == 403, (s, p))

    s, p, _ = customer1.request("POST", "/api/hotels", {"name": "Hack"})
    check("Customer cannot create hotel (403)", s == 403, (s, p))

    s, p, _ = manager1.request("PUT", "/api/hotels/2", {"name": "Unauthorized Edit"})
    check("Manager1 cannot edit unassigned Hotel 2 (403)", s == 403, (s, p))

    s, p, _ = manager1.request("POST", "/api/rooms", {
        "hotel_id": 2, "room_number": "X99", "room_type": "Single Room",
        "max_occupancy": 1, "bed_configuration": "1 Single", "price_per_night": 50,
    })
    check("Manager1 cannot add room to unassigned Hotel 2 (403)", s == 403, (s, p))

    s, p, _ = manager1.request("DELETE", "/api/amenities/1")
    check("Manager cannot delete global amenity (403)", s == 403, (s, p))

    s, p, _ = manager1.request("POST", "/api/bookings", {
        "room_id": 1, "check_in_date": future_date(60), "check_out_date": future_date(62), "guests_count": 1,
    })
    check("Manager cannot create customer booking (403)", s == 403, (s, p))

    s, p, _ = customer2.request("GET", "/api/bookings/2")
    check("Customer2 cannot view Customer1's booking (403)", s == 403, (s, p))

    s, p, _ = manager1.request("GET", "/api/bookings/3")
    check("Manager1 cannot view unassigned Hotel 2 booking (403)", s == 403, (s, p))

    # 5. Hotel, Room, Amenity CRUD & Image Upload
    print("\n5. Hotel, Room, Amenity CRUD & Image Upload")
    s, p, _ = admin.request("POST", "/api/hotels", {
        "name": "Temp Test Hotel",
        "description": "Integration test hotel",
        "location": "Downtown",
        "address": "Test Street 1",
        "city": "Addis Ababa",
        "country": "Ethiopia",
        "contact_number": "+251-111-222333",
        "email": "temp@hotelms.com",
        "category": "Boutique",
        "star_rating": 4,
    })
    check("Admin creates hotel (201)", s == 201 and p["data"]["id"] > 0, (s, p))
    temp_hotel_id = p["data"]["id"]

    # Reject fake PHP image
    s, p = admin.upload(f"/api/hotels/{temp_hotel_id}/image", "image", "evil.php", b"<?php echo 1; ?>", "image/png")
    check("Reject fake PHP upload (400)", s == 400, (s, p))

    # Accept valid PNG image
    s, p = admin.upload(f"/api/hotels/{temp_hotel_id}/image", "image", "hotel.png", TINY_PNG, "image/png")
    image_url = p["data"]["image_url"] if s == 200 else None
    check("Accept valid PNG upload (200)", s == 200 and image_url and image_url.startswith("/api/uploads/hotels/"), (s, p))

    if image_url:
        s, raw, hdrs = anon.request("GET", image_url)
        check("Serve uploaded PNG image", s == 200 and raw == TINY_PNG, (s, hdrs.get("Content-Type")))

    # Safe delete check on hotel 1 (has rooms & bookings)
    s, p, _ = admin.request("DELETE", "/api/hotels/1")
    check("Prevent deleting hotel with bookings/rooms (409)", s == 409, (s, p))

    # Room CRUD on temp hotel
    s, p, _ = admin.request("POST", "/api/rooms", {
        "hotel_id": temp_hotel_id,
        "room_number": "T101",
        "room_type": "Deluxe Room",
        "max_occupancy": 2,
        "bed_configuration": "1 King Bed",
        "price_per_night": 100.00,
    })
    check("Admin creates room (201)", s == 201, (s, p))
    temp_room_id = p["data"]["id"]

    s, p, _ = admin.request("POST", "/api/rooms", {
        "hotel_id": temp_hotel_id,
        "room_number": "T101",
        "room_type": "Single Room",
        "max_occupancy": 1,
        "bed_configuration": "1 Single Bed",
        "price_per_night": 50.00,
    })
    check("Duplicate room number in same hotel -> 409", s == 409, (s, p))

    # Amenity CRUD & hotel sync
    s, p, _ = manager1.request("POST", "/api/amenities", {"name": f"Sauna {uuid.uuid4().hex[:5]}", "description": "Hot sauna"})
    check("Manager creates amenity (201)", s == 201, (s, p))
    temp_amenity_id = p["data"]["id"]

    s, p, _ = admin.request("PUT", f"/api/hotels/{temp_hotel_id}/amenities", {"amenity_ids": [1, temp_amenity_id]})
    check("Sync hotel amenities", s == 200 and len(p["data"]) == 2, (s, p))

    s, p, _ = admin.request("DELETE", f"/api/hotels/{temp_hotel_id}/amenities/{temp_amenity_id}")
    check("Detach hotel amenity", s == 200 and len(p["data"]) == 1, (s, p))

    # 6. Bookings, Pricing, Transitions & Concurrency Race Test
    print("\n6. Bookings, Server-Side Pricing & Double-Booking Prevention")
    ci = future_date(80)
    co = future_date(83)
    s, p, _ = customer1.request("POST", "/api/bookings", {
        "room_id": temp_room_id,
        "check_in_date": ci,
        "check_out_date": co,
        "guests_count": 2,
        "price_per_night": 0.01,  # MUST be ignored
        "total_price": 0.01,      # MUST be ignored
    })
    check("Create booking calculates price server-side (3 * 100 = 300)", s == 201 and p["data"]["nights"] == 3 and p["data"]["total_price"] == 300.0, (s, p))
    b1_id = p["data"]["id"]

    s, p, _ = customer1.request("POST", "/api/bookings", {
        "room_id": temp_room_id,
        "check_in_date": future_date(81),
        "check_out_date": future_date(84),
        "guests_count": 1,
    })
    check("Reject overlapping booking (409)", s == 409, (s, p))

    s, p, _ = customer2.request("POST", "/api/bookings", {
        "room_id": temp_room_id,
        "check_in_date": co,  # back-to-back check-in == previous check-out
        "check_out_date": future_date(85),
        "guests_count": 2,
    })
    check("Allow back-to-back booking on checkout day (201)", s == 201, (s, p))
    b2_id = p["data"]["id"]

    s, p, _ = customer1.request("POST", "/api/bookings", {
        "room_id": temp_room_id,
        "check_in_date": future_date(90),
        "check_out_date": future_date(92),
        "guests_count": 99,
    })
    check("Reject guests > max_occupancy (422)", s == 422, (s, p))

    # Status transitions
    s, p, _ = customer1.request("PATCH", f"/api/bookings/{b1_id}/status", {"status": "confirmed"})
    check("Customer cannot confirm own booking (403)", s == 403, (s, p))

    s, p, _ = admin.request("PATCH", f"/api/bookings/{b1_id}/status", {"status": "confirmed"})
    check("Admin confirms booking (pending -> confirmed)", s == 200 and p["data"]["status"] == "confirmed", (s, p))

    s, p, _ = admin.request("PATCH", f"/api/bookings/{b1_id}/status", {"status": "completed"})
    check("Admin completes booking (confirmed -> completed)", s == 200 and p["data"]["status"] == "completed", (s, p))

    s, p, _ = admin.request("PATCH", f"/api/bookings/{b1_id}/status", {"status": "pending"})
    check("Reject invalid transition (completed -> pending -> 409)", s == 409, (s, p))

    s, p, _ = customer2.request("DELETE", f"/api/bookings/{b2_id}")
    check("Customer2 cancels eligible booking (200)", s == 200 and p["data"]["status"] == "cancelled", (s, p))

    # Concurrent double-booking race test (5 simultaneous requests!)
    race_ci = future_date(120)
    race_co = future_date(123)
    def race_attempt(_):
        c = ApiClient(BASE_URL)
        c.login("customer1@hotelms.com", "Customer@123")
        st, pl, _ = c.request("POST", "/api/bookings", {
            "room_id": temp_room_id,
            "check_in_date": race_ci,
            "check_out_date": race_co,
            "guests_count": 1,
        })
        return st

    with concurrent.futures.ThreadPoolExecutor(max_workers=5) as ex:
        race_statuses = list(ex.map(race_attempt, range(5)))

    check(
        "Concurrent double-booking race (exactly 1x 201 and 4x 409)",
        race_statuses.count(201) == 1 and race_statuses.count(409) == 4,
        race_statuses,
    )

    # 7. Dashboards
    print("\n7. Dashboards & Statistics")
    s, p, _ = admin.request("GET", "/api/dashboard/admin")
    check("Admin dashboard returns live stats", s == 200 and p["data"]["total_hotels"] >= 4 and p["data"]["total_booking_revenue"] > 0, (s, p))

    s, p, _ = manager1.request("GET", "/api/dashboard/manager")
    check("Manager dashboard scoped to assigned hotels", s == 200 and p["data"]["assigned_hotels_count"] == 2, (s, p))

    s, p, _ = customer1.request("GET", "/api/dashboard/customer")
    check("Customer dashboard returns profile & history", s == 200 and p["data"]["stats"]["total_reservations"] >= 3, (s, p))

    s, p, _ = customer1.request("GET", "/api/dashboard")
    check("Auto-dispatch /api/dashboard works for customer", s == 200 and "stats" in p["data"], (s, p))

    s, p, _ = customer1.request("GET", "/api/dashboard/admin")
    check("Customer blocked from admin dashboard (403)", s == 403, (s, p))

    # Cleanup test amenity (temp hotel/room/bookings left in throwaway DB)
    s, p, _ = admin.request("DELETE", f"/api/amenities/{temp_amenity_id}")
    check("Admin deletes global amenity (200)", s == 200, (s, p))

    print(f"\n{'=' * 50}")
    print(f"Results: {passed} passed, {len(failed)} failed")
    if failed:
        print("Failures:")
        for f in failed:
            print("  -", f)
        sys.exit(1)


if __name__ == "__main__":
    main()
