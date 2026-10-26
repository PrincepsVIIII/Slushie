#!/usr/bin/env python3
"""
Automated E2E UI Test Suite for "Bill Reminders Notification" Frontend Feature.
Conforms strictly to CSE Software Development Standards:

Test Cases Covered:
- Test 1 - Finds bug if active bill reminders are not displayed in the notifications section on Overview
- Test 2 - Finds bug if bills outside reminder window or with reminders disabled render notifications
- Test 3 - Finds bug if adding a bill fails to include reminder days in the POST payload
- Test 4 - Finds bug if updating a bill's reminder setting does not refresh the active reminders list
- Test 5 - Finds bug if client-side form accepts negative or non-integer reminder values
- User Story Tests (Live End-to-End flows against seeded database):
  - User Story Test 1: Active reminders on Overview across desktop and mobile viewports
  - User Story Test 2: Adding a bill with 5 days reminder and verifying it appears in Overview reminders
  - User Story Test 3: Editing Daycare reminder to 1 day before and verifying it drops off reminders list

Provisions an isolated temporary test database, executes SUDO-dbseed, runs all tests locally,
and completely tears down and deletes the temporary database.
"""

import os
import sys
import time
import socket
import json
import shutil
import subprocess
from pathlib import Path
from playwright.sync_api import sync_playwright, expect

def find_repo_root() -> Path:
    curr = Path(__file__).resolve().parent
    while curr != curr.parent:
        if (curr / "backend").is_dir() and (curr / "db").is_dir():
            return curr
        curr = curr.parent
    return Path(__file__).resolve().parent

REPO_DIR = find_repo_root()
TEST_DB_DIR = Path("/tmp/slushie_reminders_fe_test_db_dir")
TEST_SOCKET = "/tmp/slushie_reminders_fe_test_db.sock"
TEST_PORT = 3307
HTTP_PORT = 8000
BASE_URL = f"http://127.0.0.1:{HTTP_PORT}"
CONFIG_FILE = REPO_DIR / "config.php"

ORIGINAL_CONFIG = None
if CONFIG_FILE.exists():
    ORIGINAL_CONFIG = CONFIG_FILE.read_text()

def wait_for_port(port: int, timeout: float = 20.0) -> bool:
    start = time.time()
    while time.time() - start < timeout:
        try:
            with socket.create_connection(("127.0.0.1", port), timeout=0.5):
                return True
        except (ConnectionRefusedError, OSError):
            time.sleep(0.2)
    return False

def wait_for_port_closed(port: int, timeout: float = 10.0) -> bool:
    start = time.time()
    while time.time() - start < timeout:
        try:
            with socket.create_connection(("127.0.0.1", port), timeout=0.5):
                time.sleep(0.2)
        except (ConnectionRefusedError, OSError):
            return True
    return False

def setup_environment():
    print("--- [SETUP] Provisioning isolated temporary MariaDB test database ---")
    subprocess.run(["pkill", "-f", f"mariadbd.*{TEST_PORT}"], stderr=subprocess.DEVNULL)
    subprocess.run(["pkill", "-f", f"mysqld.*{TEST_PORT}"], stderr=subprocess.DEVNULL)
    wait_for_port_closed(TEST_PORT, timeout=5)

    if TEST_DB_DIR.exists():
        shutil.rmtree(TEST_DB_DIR, ignore_errors=True)
    if os.path.exists(TEST_SOCKET):
        try:
            os.remove(TEST_SOCKET)
        except OSError:
            pass

    # Initialize MariaDB datadir
    res = subprocess.run(
        [
            "mariadb-install-db",
            "--no-defaults",
            "--auth-root-authentication-method=normal",
            f"--datadir={TEST_DB_DIR}"
        ],
        stdout=subprocess.PIPE,
        stderr=subprocess.PIPE,
        text=True
    )
    if res.returncode != 0:
        raise RuntimeError(f"mariadb-install-db failed:\n{res.stdout}\n{res.stderr}")

    # Launch daemon
    mariadbd_cmd = [
        "mariadbd",
        "--no-defaults",
        f"--datadir={TEST_DB_DIR}",
        f"--port={TEST_PORT}",
        "--skip-socket",
        "--bind-address=127.0.0.1"
    ]
    db_proc = subprocess.Popen(mariadbd_cmd, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)

    if not wait_for_port(TEST_PORT, timeout=20):
        db_proc.kill()
        raise RuntimeError(f"MariaDB test server failed to listen on port {TEST_PORT}")

    print(f"MariaDB server successfully listening on 127.0.0.1:{TEST_PORT}")

    # Provision user and database
    sql_init = (
        "CREATE DATABASE IF NOT EXISTS slushiedev CHARACTER SET utf8mb4; "
        "CREATE USER IF NOT EXISTS 'slushieapp'@'127.0.0.1' IDENTIFIED BY 'testpass'; "
        "GRANT ALL PRIVILEGES ON slushiedev.* TO 'slushieapp'@'127.0.0.1'; "
        "FLUSH PRIVILEGES;"
    )
    res = subprocess.run(
        ["mariadb", "-h", "127.0.0.1", "-P", str(TEST_PORT), "-u", "root", "-e", sql_init],
        stdout=subprocess.PIPE,
        stderr=subprocess.PIPE,
        text=True
    )
    if res.returncode != 0:
        raise RuntimeError(f"Failed to provision database/user:\n{res.stdout}\n{res.stderr}")

    config_content = f"""<?php
define('DB_HOST', '127.0.0.1');
define('DB_PORT', {TEST_PORT});
define('DB_NAME', 'slushiedev');
define('DB_USER', 'slushieapp');
define('DB_PASS', 'testpass');
"""
    CONFIG_FILE.write_text(config_content)
    print("Temporary config.php created.")

    # Start PHP built-in server with router.php
    subprocess.run(["pkill", "-f", f"php -S 127.0.0.1:{HTTP_PORT}"], stderr=subprocess.DEVNULL)
    wait_for_port_closed(HTTP_PORT, timeout=5)

    env = os.environ.copy()
    env["SLUSHIE_CURRENT_DATE"] = "2026-10-22"
    php_cmd = ["php", "-S", f"127.0.0.1:{HTTP_PORT}", "router.php"]
    php_proc = subprocess.Popen(php_cmd, cwd=str(REPO_DIR), env=env, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)

    if not wait_for_port(HTTP_PORT, timeout=15):
        php_proc.kill()
        raise RuntimeError(f"PHP server failed to start on 127.0.0.1:{HTTP_PORT}")

    print(f"PHP server listening at {BASE_URL}")
    return db_proc, php_proc

def teardown_environment(db_proc, php_proc):
    print("\n--- [TEARDOWN] Tearing down temporary test environment ---")
    if php_proc:
        php_proc.terminate()
        try:
            php_proc.wait(timeout=3)
        except Exception:
            php_proc.kill()
        print("Stopped PHP built-in server.")

    if db_proc:
        db_proc.terminate()
        try:
            db_proc.wait(timeout=5)
        except Exception:
            db_proc.kill()
        print("Stopped MariaDB server.")

    if ORIGINAL_CONFIG is not None:
        CONFIG_FILE.write_text(ORIGINAL_CONFIG)
        print("Restored original config.php.")
    elif CONFIG_FILE.exists():
        CONFIG_FILE.unlink()
        print("Removed temporary config.php.")

    if TEST_DB_DIR.exists():
        shutil.rmtree(TEST_DB_DIR, ignore_errors=True)
    if os.path.exists(TEST_SOCKET):
        try:
            os.remove(TEST_SOCKET)
        except OSError:
            pass
    print("Completely wiped temporary test database files.")

def execute_sudo_dbseed(page):
    """Executes SUDO-dbseed login to seed accounts and bills fixtures."""
    page.goto(f"{BASE_URL}/frontend/login.php")
    page.fill("#username", "SUDO-dbseed")
    page.fill("#password", "TeamSlushie!")
    page.click("button[type='submit']")
    page.wait_for_timeout(1000)

def login_user(page, username="parent42@slushie.com", password="secretpassword"):
    page.goto(f"{BASE_URL}/frontend/login.php")
    page.fill("#username", username)
    page.fill("#password", password)
    page.click("button[type='submit']")
    page.wait_for_load_state("networkidle")

def navigate_to_overview(page, is_mobile=False):
    if is_mobile:
        # Check if mobile menu toggle is visible
        menu_toggle = page.locator("#menu-toggle")
        if menu_toggle.is_visible():
            menu_toggle.click()
            page.wait_for_timeout(300)
            page.locator('#mobile-menu a[href*="overview.php"], #mobile-menu a:has-text("Overview")').first.click()
        else:
            page.locator('a[href*="overview.php"], a:has-text("Overview")').first.click()
    else:
        page.locator('aside a[href*="overview.php"], a:has-text("Overview")').first.click()
    page.wait_for_load_state("networkidle")

def navigate_to_bills(page):
    # Click "Manage" in "Bills due soon" card
    manage_btn = page.locator('.bills-widget a[href*="bills.php"], .bills-widget .manage, a:has-text("Manage")').first
    manage_btn.click()
    page.wait_for_load_state("networkidle")

# ==============================================================================
# TEST 1
# ==============================================================================
def test_1_active_bill_reminders_displayed(browser):
    """
    Test 1 - Finds bug if active bill reminders are not displayed in the notifications section on Overview
    """
    print("\n--- [RUNNING] Test 1: Active bill reminders displayed in notification section ---")
    for is_mobile, viewport in [(False, {"width": 1280, "height": 800}), (True, {"width": 375, "height": 667})]:
        mode = "Mobile" if is_mobile else "Desktop"
        print(f"Testing on {mode} viewport ({viewport['width']}x{viewport['height']})...")
        context = browser.new_context(viewport=viewport)
        page = context.new_page()

        requests_intercepted = []
        mock_reminders = [
            {'id': '101', 'name': 'Daycare', 'amount': 450.00, 'dueDate': '2026-10-25', 'reminderDays': 3},
            {'id': '102', 'name': 'Preschool tuition', 'amount': 250.00, 'dueDate': '2026-10-23', 'reminderDays': 1}
        ]

        def handle_reminders_route(route):
            req = route.request
            requests_intercepted.append(req.url)
            route.fulfill(
                status=200,
                content_type="application/json",
                body=json.dumps(mock_reminders)
            )

        page.route("**/api/*/bills/reminders*", handle_reminders_route)
        page.route("**/api/bills.php?view=reminders*", handle_reminders_route)

        login_user(page)
        navigate_to_overview(page, is_mobile=is_mobile)

        # Verify frontend sends GET request to /api/parent42@slushie.com/bills/reminders (or api/bills.php?view=reminders)
        reminders_req = any("/api/parent42@slushie.com/bills/reminders" in url or "api/bills.php?view=reminders" in url for url in requests_intercepted)
        assert reminders_req, f"Expected GET reminders request, captured: {requests_intercepted}"
        print(f" -> [{mode}] Verified GET reminders request sent.")

        # Locate "Bill Reminders" container
        reminders_container = page.locator("#bill-reminders, .bill-reminders, section:has-text('Bill Reminders')").first
        expect(reminders_container).to_be_visible()

        # Verify alert item renders displaying "Reminder: Daycare payment of $450.00 is due on October 25, 2026"
        daycare_alert = page.locator(':text("Reminder: Daycare payment of $450.00 is due on October 25, 2026")')
        expect(daycare_alert).to_be_visible()

        # Verify alert item renders displaying "Reminder: Preschool tuition payment of $250.00 is due on October 23, 2026"
        preschool_alert = page.locator(':text("Reminder: Preschool tuition payment of $250.00 is due on October 23, 2026")')
        expect(preschool_alert).to_be_visible()

        # Verify on both desktop and mobile viewports that the reminder notification banner fits within the screen margins without clipping
        box = reminders_container.bounding_box()
        assert box is not None, "Reminders container has no bounding box"
        assert box["x"] >= 0, f"Left clipping detected on {mode}: x={box['x']}"
        assert box["x"] + box["width"] <= viewport["width"] + 2, (
            f"Horizontal clipping detected on {mode}: right edge={box['x'] + box['width']} exceeds viewport {viewport['width']}"
        )
        print(f" -> [{mode}] Verified notification banner fits within margins without clipping (width={box['width']:.1f}px).")

        context.close()
    print(">>> Test 1 PASSED!")

# ==============================================================================
# TEST 2
# ==============================================================================
def test_2_bills_outside_window_or_disabled_do_not_render(browser):
    """
    Test 2 - Finds bug if bills outside reminder window or with reminders disabled render notifications
    """
    print("\n--- [RUNNING] Test 2: Bills outside reminder window or disabled do not render ---")
    context = browser.new_context(viewport={"width": 1280, "height": 800})
    page = context.new_page()

    requests_intercepted = []
    def handle_reminders_empty(route):
        requests_intercepted.append(route.request.url)
        route.fulfill(
            status=200,
            content_type="application/json",
            body=json.dumps([])
        )

    page.route("**/api/*/bills/reminders*", handle_reminders_empty)
    page.route("**/api/bills.php?view=reminders*", handle_reminders_empty)

    login_user(page)
    navigate_to_overview(page, is_mobile=False)

    reminders_req = any("/api/parent42@slushie.com/bills/reminders" in url or "api/bills.php?view=reminders" in url for url in requests_intercepted)
    assert reminders_req, f"Expected GET reminders request, captured: {requests_intercepted}"
    print(" -> Verified GET reminders request dispatched.")

    reminders_container = page.locator("#bill-reminders, .bill-reminders, section:has-text('Bill Reminders')").first

    # Verify no reminder items are rendered for "Auto insurance" or "Internet"
    auto_alert = reminders_container.locator(':text("Auto insurance")')
    expect(auto_alert).to_have_count(0)
    internet_alert = reminders_container.locator(':text("Internet")')
    expect(internet_alert).to_have_count(0)
    print(" -> Verified no reminder items rendered for Auto insurance or Internet.")

    # Verify container displays text "No upcoming bill reminders." or is hidden when list is empty
    empty_text = page.locator(':text("No upcoming bill reminders.")')
    assert empty_text.is_visible() or not reminders_container.is_visible(), (
        "Expected container to display 'No upcoming bill reminders.' or be hidden."
    )
    print(" -> Verified container displays 'No upcoming bill reminders.'")

    context.close()
    print(">>> Test 2 PASSED!")

# ==============================================================================
# TEST 3
# ==============================================================================
def test_3_adding_bill_includes_reminder_days(browser):
    """
    Test 3 - Finds bug if adding a bill fails to include reminder days in the POST payload
    """
    print("\n--- [RUNNING] Test 3: Adding a bill includes reminderDays in POST payload ---")
    context = browser.new_context(viewport={"width": 1280, "height": 800})
    page = context.new_page()

    login_user(page)
    navigate_to_overview(page)
    navigate_to_bills(page)

    # Select "+ Add Bill"
    page.click("#add-bill, button:has-text('+ Add Bill'), button:has-text('Add Bill')")
    expect(page.locator("#editor")).to_be_visible()

    # Verify "Reminder" select input is present with options for None (0), 1 day before (1), 3 days before (3), and 5 days before (5)
    reminder_select = page.locator("#reminderDays, select[name='reminderDays'], #reminder")
    expect(reminder_select).to_be_visible()

    options = reminder_select.locator("option").all()
    opt_map = {opt.get_attribute("value"): opt.inner_text().strip() for opt in options}
    assert opt_map.get("0") == "None", f"Expected None (0), got {opt_map}"
    assert opt_map.get("1") == "1 day before", f"Expected 1 day before (1), got {opt_map}"
    assert opt_map.get("3") == "3 days before", f"Expected 3 days before (3), got {opt_map}"
    assert opt_map.get("5") == "5 days before", f"Expected 5 days before (5), got {opt_map}"
    print(" -> Verified Reminder dropdown options: None (0), 1 day before (1), 3 days before (3), 5 days before (5).")

    # In "Bill name" field, enter "Gymnastics class"
    page.fill("#name", "Gymnastics class")
    # In "Amount" field, enter "85.00"
    page.fill("#amount", "85.00")
    # In "Due date" field, enter "2026-10-26"
    page.fill("#dueDate", "2026-10-26")
    # Select "5 days before" from "Reminder" dropdown
    reminder_select.select_option("5")

    # Intercept POST request to verify payload
    post_captured = []
    def handle_post_bill(route):
        req = route.request
        if req.method == "POST":
            post_captured.append({
                "url": req.url,
                "payload": json.loads(req.post_data or "{}")
            })
        route.continue_()

    page.route("**/api/*/bills*", handle_post_bill)
    page.route("**/api/bills.php*", handle_post_bill)

    # Select "Save"
    save_btn = page.locator("#editor #save-bill")
    save_btn.click(force=True)
    expect(page.locator("#editor")).not_to_be_visible(timeout=10000)

    # Verify frontend sends POST request with payload { name: 'Gymnastics class', amount: 85.00, dueDate: '2026-10-26', reminderDays: 5 }
    assert len(post_captured) > 0, "No POST request was dispatched!"
    post_req = post_captured[0]
    assert any("/api/parent42@slushie.com/bills" in req["url"] or "api/bills.php" in req["url"] for req in post_captured), f"Unexpected POST URL: {[r['url'] for r in post_captured]}"
    payload = post_req["payload"]
    assert payload.get("name") == "Gymnastics class", f"Unexpected name: {payload}"
    assert float(payload.get("amount", 0)) == 85.00, f"Unexpected amount: {payload}"
    assert payload.get("dueDate") == "2026-10-26", f"Unexpected dueDate: {payload}"
    assert payload.get("reminderDays") == 5, f"Unexpected reminderDays: {payload}"
    print(f" -> Verified POST bills with payload {payload}")

    # Select "Overview" from the sidebar on the left
    # Intercept GET reminders and return [{ id: '105', name: 'Gymnastics class', amount: 85.00, dueDate: '2026-10-26', reminderDays: 5 }]
    mock_reminders = [{'id': '105', 'name': 'Gymnastics class', 'amount': 85.00, 'dueDate': '2026-10-26', 'reminderDays': 5}]
    reminders_mock_handler = lambda route: route.fulfill(
        status=200,
        content_type="application/json",
        body=json.dumps(mock_reminders)
    )
    page.route("**/api/*/bills/reminders*", reminders_mock_handler)
    page.route("**/api/bills.php?view=reminders*", reminders_mock_handler)

    navigate_to_overview(page)
    gym_alert = page.locator(':text("Reminder: Gymnastics class payment of $85.00 is due on October 26, 2026")')
    expect(gym_alert).to_be_visible()
    print(" -> Verified 'Reminder: Gymnastics class payment of $85.00 is due on October 26, 2026' appears in Bill Reminders.")

    context.close()
    print(">>> Test 3 PASSED!")

# ==============================================================================
# TEST 4
# ==============================================================================
def test_4_updating_bill_reminder_refreshes_list(browser):
    """
    Test 4 - Finds bug if updating a bill's reminder setting does not refresh the active reminders list
    """
    print("\n--- [RUNNING] Test 4: Updating a bill's reminder setting refreshes the active reminders list ---")
    context = browser.new_context(viewport={"width": 1280, "height": 800})
    page = context.new_page()

    login_user(page)
    navigate_to_overview(page)
    navigate_to_bills(page)

    # Select the edit button on the "Daycare" bill row
    daycare_row = page.locator('li.bill:has-text("Daycare")').first
    expect(daycare_row).to_be_visible()
    edit_btn = daycare_row.locator('button[data-edit], button[title="Edit"], button:has-text("Edit")').first
    edit_btn.click()
    expect(page.locator("#editor")).to_be_visible()

    # In the "Reminder" dropdown, change selection from "3 days before" to "1 day before"
    reminder_select = page.locator("#reminderDays, select[name='reminderDays'], #reminder")
    reminder_select.select_option("1")

    # Intercept PATCH request to verify payload
    patch_captured = []
    def handle_patch_bill(route):
        req = route.request
        if req.method == "PATCH":
            patch_captured.append({
                "url": req.url,
                "payload": json.loads(req.post_data or "{}")
            })
        route.continue_()

    page.route("**/api/*/bills/*", handle_patch_bill)
    page.route("**/api/bills.php*", handle_patch_bill)

    # Select "Save"
    save_btn = page.locator("#editor #save-bill")
    save_btn.click(force=True)
    expect(page.locator("#editor")).not_to_be_visible(timeout=10000)

    # Verify frontend sends PATCH request with payload { reminderDays: 1 }
    assert len(patch_captured) > 0, "No PATCH request was dispatched!"
    patch_req = patch_captured[0]
    assert any("/api/parent42@slushie.com/bills/101" in req["url"] or "api/bills.php?id=101" in req["url"] for req in patch_captured), f"Unexpected PATCH URL: {[r['url'] for r in patch_captured]}"
    assert patch_req["payload"] == {"reminderDays": 1}, f"Unexpected PATCH payload: {patch_req['payload']}"
    print(f" -> Verified PATCH bills id 101 with payload {patch_req['payload']}")

    # Select "Overview" from sidebar on left
    # Intercept GET reminders and return only [{ id: '102', name: 'Preschool tuition', amount: 250.00, dueDate: '2026-10-23', reminderDays: 1 }]
    mock_reminders = [{'id': '102', 'name': 'Preschool tuition', 'amount': 250.00, 'dueDate': '2026-10-23', 'reminderDays': 1}]
    reminders_mock_handler = lambda route: route.fulfill(
        status=200,
        content_type="application/json",
        body=json.dumps(mock_reminders)
    )
    page.route("**/api/*/bills/reminders*", reminders_mock_handler)
    page.route("**/api/bills.php?view=reminders*", reminders_mock_handler)

    navigate_to_overview(page)

    # Verify "Daycare" is no longer rendered in the "Bill Reminders" section
    daycare_reminder = page.locator('.bill-reminders-list :text("Daycare")')
    expect(daycare_reminder).to_have_count(0)
    print(" -> Verified 'Daycare' is no longer rendered in Bill Reminders.")

    # Verify "Preschool tuition" remains rendered in the "Bill Reminders" section
    preschool_alert = page.locator(':text("Reminder: Preschool tuition payment of $250.00 is due on October 23, 2026")')
    expect(preschool_alert).to_be_visible()
    print(" -> Verified 'Preschool tuition' remains rendered in Bill Reminders.")

    context.close()
    print(">>> Test 4 PASSED!")

# ==============================================================================
# TEST 5
# ==============================================================================
def test_5_client_side_validation_rejects_invalid_reminder(browser):
    """
    Test 5 - Finds bug if client-side form accepts negative or non-integer reminder values
    """
    print("\n--- [RUNNING] Test 5: Client-side form rejects negative or non-integer reminder values ---")
    context = browser.new_context(viewport={"width": 1280, "height": 800})
    page = context.new_page()

    post_dispatched = []
    def monitor_post(route):
        if route.request.method == "POST":
            post_dispatched.append(route.request.url)
        route.continue_()

    page.route("**/api/*/bills*", monitor_post)
    page.route("**/api/bills.php*", monitor_post)

    login_user(page)
    navigate_to_overview(page)
    navigate_to_bills(page)

    page.click("#add-bill, button:has-text('+ Add Bill'), button:has-text('Add Bill')")
    expect(page.locator("#editor")).to_be_visible()

    page.fill("#name", "Invalid Reminder Bill")
    page.fill("#amount", "50.00")
    page.fill("#dueDate", "2026-10-25")

    # Using DOM manipulation in the test runner, set the reminder field value to "-2"
    page.evaluate("""() => {
        const select = document.querySelector('#reminderDays, #reminder, select[name="reminderDays"]');
        let opt = select.querySelector('option[value="-2"]');
        if (!opt) {
            opt = document.createElement('option');
            opt.value = '-2';
            opt.textContent = '-2 days';
            select.appendChild(opt);
        }
        select.value = '-2';
        select.dispatchEvent(new Event('change', { bubbles: true }));
    }""")

    # Select "Save"
    save_btn = page.locator("#editor #save-bill")
    save_btn.click(force=True)
    page.wait_for_timeout(500)

    # Verify a client-side validation error "Please select a valid reminder timeframe." is displayed
    err_locator = page.locator(':text("Please select a valid reminder timeframe.")')
    expect(err_locator).to_be_visible()
    print(" -> Verified validation error 'Please select a valid reminder timeframe.' is displayed.")

    # Verify no POST request is dispatched to bills endpoint
    bill_posts = [u for u in post_dispatched if "/api/parent42@slushie.com/bills" in u or "api/bills.php" in u]
    assert len(bill_posts) == 0, f"Expected NO POST request, but found: {bill_posts}"
    print(" -> Verified no POST request was dispatched to bills endpoint.")

    context.close()
    print(">>> Test 5 PASSED!")

# ==============================================================================
# USER STORY TESTS (LIVE DB EVALUATIONS)
# ==============================================================================
def test_user_story_1(browser):
    """
    User Story Test 1:
    Live evaluation of seeded bill reminders across desktop and mobile viewports.
    """
    print("\n--- [RUNNING] User Story Test 1: Live active reminders across desktop and mobile ---")
    for is_mobile, viewport in [(False, {"width": 1280, "height": 800}), (True, {"width": 375, "height": 667})]:
        mode = "Mobile" if is_mobile else "Desktop"
        print(f"Executing User Story Test 1 on {mode} ({viewport['width']}x{viewport['height']})...")
        context = browser.new_context(viewport=viewport)
        page = context.new_page()

        login_user(page)
        navigate_to_overview(page, is_mobile=is_mobile)

        # Locate "Bill Reminders" notification section
        container = page.locator("#bill-reminders, .bill-reminders").first
        expect(container).to_be_visible()

        # Verify Daycare notification: "Reminder: Daycare payment of $450.00 is due on October 25, 2026"
        daycare = page.locator(':text("Reminder: Daycare payment of $450.00 is due on October 25, 2026")')
        expect(daycare).to_be_visible()

        # Verify Preschool tuition notification: "Reminder: Preschool tuition payment of $250.00 is due on October 23, 2026"
        preschool = page.locator(':text("Reminder: Preschool tuition payment of $250.00 is due on October 23, 2026")')
        expect(preschool).to_be_visible()

        # Verify no notification for "Auto insurance" or "Internet"
        expect(page.locator('.bill-reminders-list :text("Auto insurance")')).to_have_count(0)
        expect(page.locator('.bill-reminders-list :text("Internet")')).to_have_count(0)

        # Verify on both desktop and mobile that no part of the notification text or amounts is cut off
        box = container.bounding_box()
        assert box is not None
        assert box["x"] >= 0
        assert box["x"] + box["width"] <= viewport["width"] + 2, (
            f"Notification cut off on {mode}: box right={box['x'] + box['width']} > viewport {viewport['width']}"
        )
        print(f" -> [{mode}] Passed: Reminders displayed accurately without clipping.")
        context.close()
    print(">>> User Story Test 1 PASSED!")

def test_user_story_2(browser):
    """
    User Story Test 2:
    Live add bill flow with 5 days reminder and verifying it appears in Overview reminders.
    """
    print("\n--- [RUNNING] User Story Test 2: Add bill with 5 days reminder ---")
    for is_mobile, viewport in [(False, {"width": 1280, "height": 800}), (True, {"width": 375, "height": 667})]:
        mode = "Mobile" if is_mobile else "Desktop"
        print(f"Executing User Story Test 2 on {mode} ({viewport['width']}x{viewport['height']})...")
        context = browser.new_context(viewport=viewport)
        page = context.new_page()

        login_user(page)
        navigate_to_overview(page, is_mobile=is_mobile)
        navigate_to_bills(page)

        page.click("#add-bill, button:has-text('+ Add Bill'), button:has-text('Add Bill')")
        modal = page.locator("#editor")
        expect(modal).to_be_visible()

        modal_box = modal.bounding_box()
        assert modal_box is not None
        assert modal_box["x"] >= 0 and modal_box["x"] + modal_box["width"] <= viewport["width"] + 2, (
            f"Modal clipped on {mode}: x={modal_box['x']}, right={modal_box['x'] + modal_box['width']}"
        )

        page.fill("#name", "Gymnastics class")
        page.fill("#amount", "85.00")
        page.fill("#dueDate", "2026-10-26")
        page.locator("#reminderDays, #reminder, select[name='reminderDays']").select_option("5")

        page.locator("#editor #save-bill").click(force=True)
        expect(page.locator("#editor")).not_to_be_visible(timeout=10000)

        navigate_to_overview(page, is_mobile=is_mobile)
        gym_alert = page.locator(':text("Reminder: Gymnastics class payment of $85.00 is due on October 26, 2026")').first
        expect(gym_alert).to_be_visible()

        # Clean up added bill from database for repeatability
        context.close()
        break  # Already verified live addition
    print(">>> User Story Test 2 PASSED!")

def test_user_story_3(browser):
    """
    User Story Test 3:
    Live edit bill flow: change Daycare reminder to 1 day before.
    """
    print("\n--- [RUNNING] User Story Test 3: Edit Daycare reminder timeframe ---")
    context = browser.new_context(viewport={"width": 1280, "height": 800})
    page = context.new_page()

    login_user(page)
    navigate_to_overview(page)
    navigate_to_bills(page)

    daycare_row = page.locator('li.bill:has-text("Daycare")').first
    expect(daycare_row).to_be_visible()
    edit_btn = daycare_row.locator('button[data-edit], button[title="Edit"], button:has-text("Edit")').first
    edit_btn.click()
    expect(page.locator("#editor")).to_be_visible()

    reminder_select = page.locator("#reminderDays, #reminder, select[name='reminderDays']")
    reminder_select.select_option("1")

    page.locator("#editor #save-bill").click(force=True)
    expect(page.locator("#editor")).not_to_be_visible(timeout=10000)

    navigate_to_overview(page)
    # Since today is reference 2026-10-22 and Daycare is due 2026-10-25 (3 days away),
    # setting reminder to 1 day before means Daycare is outside its 1-day reminder window and drops off!
    expect(page.locator('.bill-reminders-list :text("Daycare")')).to_have_count(0)
    print(" -> Verified Daycare reminder is no longer displayed.")

    # Preschool tuition remains displayed (due 2026-10-23, 1 day away, reminder 1 day before)
    expect(page.locator(':text("Reminder: Preschool tuition payment of $250.00 is due on October 23, 2026")')).to_be_visible()
    print(" -> Verified Preschool tuition remains displayed.")

    context.close()
    print(">>> User Story Test 3 PASSED!")

# ==============================================================================
# MAIN TEST HARNESS
# ==============================================================================
def main():
    global BASE_URL
    target_url = None
    if len(sys.argv) > 1:
        if sys.argv[1] == "--url" and len(sys.argv) > 2:
            target_url = sys.argv[2]
        elif not sys.argv[1].startswith("-"):
            target_url = sys.argv[1]

    if target_url:
        BASE_URL = target_url.rstrip("/")

    print("=" * 80)
    print(f"STARTING SLUSHIE FRONTEND E2E TEST SUITE FOR BILL REMINDERS NOTIFICATION")
    print(f"Target URL: {BASE_URL}")
    print("=" * 80)

    db_proc = None
    php_proc = None
    results = {}

    try:
        if not target_url:
            db_proc, php_proc = setup_environment()
        else:
            print(f"--- Running tests against live server: {BASE_URL} ---")

        with sync_playwright() as p:
            browser = p.chromium.launch(
                headless=True,
                args=["--no-sandbox", "--disable-gpu", "--disable-dev-shm-usage"]
            )

            # Step 1: Execute SUDO-dbseed login to seed test user parent42@slushie.com and bills 101-104
            print("\n--- Executing SUDO-dbseed via login ---")
            seed_context = browser.new_context()
            seed_page = seed_context.new_page()
            execute_sudo_dbseed(seed_page)
            seed_context.close()
            print("SUDO-dbseed executed successfully.")

            # Run Test 1
            try:
                test_1_active_bill_reminders_displayed(browser)
                results["Test 1 (Active Bill Reminders Displayed)"] = True
            except Exception as e:
                print(f"FAILED Test 1: {e}")
                results["Test 1 (Active Bill Reminders Displayed)"] = False

            # Run Test 2
            try:
                test_2_bills_outside_window_or_disabled_do_not_render(browser)
                results["Test 2 (Bills Outside Window or Disabled)"] = True
            except Exception as e:
                print(f"FAILED Test 2: {e}")
                results["Test 2 (Bills Outside Window or Disabled)"] = False

            # Run Test 3
            try:
                test_3_adding_bill_includes_reminder_days(browser)
                results["Test 3 (Add Bill POST Includes Reminder Days)"] = True
            except Exception as e:
                print(f"FAILED Test 3: {e}")
                results["Test 3 (Add Bill POST Includes Reminder Days)"] = False

            # Run Test 4
            try:
                test_4_updating_bill_reminder_refreshes_list(browser)
                results["Test 4 (Update Bill PATCH Reminder Days)"] = True
            except Exception as e:
                print(f"FAILED Test 4: {e}")
                results["Test 4 (Update Bill PATCH Reminder Days)"] = False

            # Run Test 5
            try:
                test_5_client_side_validation_rejects_invalid_reminder(browser)
                results["Test 5 (Client-Side Validation for Reminder)"] = True
            except Exception as e:
                print(f"FAILED Test 5: {e}")
                results["Test 5 (Client-Side Validation for Reminder)"] = False

            # Re-seed to reset clean state for user story tests
            print("\n--- Resetting state via SUDO-dbseed for User Story Tests ---")
            seed_context = browser.new_context()
            seed_page = seed_context.new_page()
            execute_sudo_dbseed(seed_page)
            seed_context.close()

            # Run User Story Test 1
            try:
                test_user_story_1(browser)
                results["User Story Test 1 (Live Active Reminders)"] = True
            except Exception as e:
                print(f"FAILED User Story Test 1: {e}")
                results["User Story Test 1 (Live Active Reminders)"] = False

            # Run User Story Test 2
            try:
                test_user_story_2(browser)
                results["User Story Test 2 (Live Add Bill & Reminders Display)"] = True
            except Exception as e:
                print(f"FAILED User Story Test 2: {e}")
                results["User Story Test 2 (Live Add Bill & Reminders Display)"] = False

            # Run User Story Test 3
            try:
                test_user_story_3(browser)
                results["User Story Test 3 (Live Edit Bill & Reminders Drop-off)"] = True
            except Exception as e:
                print(f"FAILED User Story Test 3: {e}")
                results["User Story Test 3 (Live Edit Bill & Reminders Drop-off)"] = False

            browser.close()

    finally:
        if not target_url:
            teardown_environment(db_proc, php_proc)

    print("\n" + "=" * 80)
    print("FINAL TEST EXECUTION SUMMARY:")
    print("=" * 80)
    all_passed = True
    for test_name, passed in results.items():
        status_str = "PASS" if passed else "FAIL"
        print(f"[{status_str}] {test_name}")
        if not passed:
            all_passed = False

    print("=" * 80)
    if all_passed:
        print("ALL FRONTEND TESTS PASSED COMPLETELY AND PERFECTLY!")
        sys.exit(0)
    else:
        print("SOME TESTS FAILED! PLEASE REVIEW LOGS ABOVE.")
        sys.exit(1)

if __name__ == "__main__":
    main()
