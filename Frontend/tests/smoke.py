import os
from datetime import date, timedelta
from playwright.sync_api import sync_playwright

BASE = "http://localhost:8000"

with sync_playwright() as playwright:
    browser = playwright.chromium.launch(executable_path=os.environ.get("BROWSER_EXECUTABLE"))
    page = browser.new_page(viewport={"width": 390, "height": 844})
    errors = []
    page.on("pageerror", lambda error: errors.append(str(error)))
    for width in (360, 768, 1440):
        page.set_viewport_size({"width": width, "height": 900})
        page.goto(BASE + "/")
        page.get_by_role("heading", level=1).wait_for()
        page.get_by_role("button", name="Next slide").click()
        page.get_by_role("heading", name="Arrive. Unwind. Belong.").wait_for()
        assert page.evaluate("document.documentElement.scrollWidth <= window.innerWidth"), f"Homepage overflows at {width}px"
        page.goto(BASE + "/hotels.html")
        page.get_by_role("heading", name="Grand Horizon Hotel").wait_for()
        assert page.evaluate("document.documentElement.scrollWidth <= window.innerWidth"), f"Hotels overflow at {width}px"
        page.goto(BASE + "/hotel-details.html?id=1")
        page.get_by_role("heading", name="Grand Horizon Hotel").wait_for()
        assert page.evaluate("document.documentElement.scrollWidth <= window.innerWidth"), f"Hotel details overflow at {width}px"
    page.set_viewport_size({"width": 390, "height": 844})
    page.goto(BASE + "/login.html")
    page.get_by_label("Email address").fill("customer1@hotelms.com")
    page.locator('input[name="password"]').fill("Customer@123")
    page.get_by_role("button", name="Sign in", exact=True).click()
    page.wait_for_url("**/customer/dashboard.html")
    page.goto(BASE + "/customer/profile.html")
    page.get_by_label("Full name").wait_for()
    assert page.get_by_label("Full name").input_value()
    check_in = (date.today() + timedelta(days=60)).isoformat()
    check_out = (date.today() + timedelta(days=62)).isoformat()
    page.goto(BASE + f"/customer/reservation.html?room_id=2&check_in={check_in}&check_out={check_out}&guests=1")
    page.get_by_role("button", name="Submit reservation").click()
    page.wait_for_url("**/customer/confirmation.html?id=*")
    page.get_by_role("heading", name="Reservation submitted").wait_for()
    page.get_by_role("button", name="Cancel reservation").click()
    page.get_by_role("button", name="Confirm", exact=True).click()
    page.get_by_text("Cancelled", exact=True).wait_for()
    page.goto(BASE + "/admin/dashboard.html")
    page.wait_for_url("**/403.html")
    page.get_by_role("heading", name="Access denied").wait_for()
    page.goto(BASE + "/customer/profile.html")
    page.get_by_role("button", name="Sign out").click()
    page.wait_for_url("**/index.html")
    page.goto(BASE + "/customer/profile.html")
    page.wait_for_url("**/login.html?next=*")
    page.goto(BASE + "/login.html")
    page.get_by_label("Email address").fill("admin@hotelms.com")
    page.locator('input[name="password"]').fill("Admin@123")
    page.get_by_role("button", name="Sign in", exact=True).click()
    page.wait_for_url("**/admin/dashboard.html")
    page.get_by_role("heading", name="Reservation status").wait_for()
    for module in ("hotels", "rooms", "users", "bookings", "amenities"):
        page.goto(BASE + f"/admin/{module}.html")
        page.get_by_role("table").wait_for()
    page.get_by_role("button", name="Create amenity").click()
    dialog = page.get_by_role("dialog")
    dialog.get_by_label("Name", exact=False).fill("Preview test amenity")
    dialog.get_by_role("button", name="Create amenity").click()
    row = page.get_by_role("row").filter(has_text="Preview test amenity")
    row.wait_for()
    row.get_by_role("button", name="Edit", exact=True).click()
    dialog.get_by_label("Name", exact=False).fill("Preview edited amenity")
    dialog.get_by_role("button", name="Save changes").click()
    row = page.get_by_role("row").filter(has_text="Preview edited amenity")
    row.get_by_role("button", name="Delete", exact=True).click()
    page.get_by_role("button", name="Confirm", exact=True).click()
    row.wait_for(state="detached")
    page.get_by_role("button", name="Sign out").click()
    page.wait_for_url("**/index.html")
    page.goto(BASE + "/login.html")
    page.get_by_label("Email address").fill("manager1@hotelms.com")
    page.locator('input[name="password"]').fill("Manager@123")
    page.get_by_role("button", name="Sign in", exact=True).click()
    page.wait_for_url("**/manager/dashboard.html")
    page.get_by_role("heading", name="Assigned hotels").wait_for()
    page.goto(BASE + "/manager/hotels.html")
    table = page.get_by_role("table")
    table.wait_for()
    assert "Rift Valley Resort" not in table.inner_text()
    assert page.get_by_role("button", name="Create hotel").count() == 0
    page.goto(BASE + "/manager/rooms.html")
    table = page.get_by_role("table")
    table.wait_for()
    assert "Rift Valley Resort" not in table.inner_text()
    page.goto(BASE + "/manager/bookings.html")
    table = page.get_by_role("table")
    table.wait_for()
    assert "Rift Valley Resort" not in table.inner_text()
    page.goto(BASE + "/manager/amenities.html")
    table = page.get_by_role("table")
    table.wait_for()
    assert table.get_by_role("button", name="Delete", exact=True).count() == 0
    assert not errors, errors
    browser.close()
print("Browser smoke tests passed")




