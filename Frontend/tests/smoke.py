from playwright.sync_api import sync_playwright

BASE = "http://localhost:8000"

with sync_playwright() as playwright:
    browser = playwright.chromium.launch()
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
    page.goto(BASE + "/admin/dashboard.html")
    page.wait_for_url("**/403.html")
    page.get_by_role("heading", name="Access denied").wait_for()
    page.goto(BASE + "/customer/profile.html")
    page.get_by_role("button", name="Sign out").click()
    page.wait_for_url("**/index.html")
    page.goto(BASE + "/customer/profile.html")
    page.wait_for_url("**/login.html?next=*")
    assert not errors, errors
    browser.close()
print("Browser smoke tests passed")
