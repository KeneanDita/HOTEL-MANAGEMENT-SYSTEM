import os
from datetime import date, timedelta
from playwright.sync_api import sync_playwright

BASE = "http://localhost:8000"

with sync_playwright() as playwright:
    browser = playwright.chromium.launch(executable_path=os.environ.get("BROWSER_EXECUTABLE"))
    page = browser.new_page(viewport={"width": 390, "height": 844})
    errors = []
    page.on("pageerror", lambda error: errors.append(str(error)))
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
    assert not errors, errors
    browser.close()
print("Browser smoke tests passed")


