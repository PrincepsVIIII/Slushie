#!/usr/bin/env python3
"""
Automated E2E UI Test Suite for Loan Balance Tracking Frontend Feature.

Simulates exact browser journeys and assertions using Playwright network interception/mocking:
- Test 1: Finds bug if loan balance and interest rate are not displayed on Accounts
- Test 2: Finds bug if informal loans display an interest rate
- Test 3: Finds bug if loan due dates do not appear or sort properly in Bills due soon on Overview
- Test 4: Finds bug if adding a loan fails to require and display interest rate and due date on Accounts and Overview
- Test 5: Finds bug if editing a loan's interest rate does not update the displayed rate
- Test 6: Finds bug if submitting a negative interest rate is not blocked by client-side validation

Provisions isolated temporary MySQL database, runs SUDO-dbseed, runs PHP server with router.php,
executes all tests, and completely tears down temporary database and server upon completion.
"""

import os
import sys
import time
import socket
import shutil
import subprocess
import json
import re
import urllib.parse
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
TEST_DB_DIR = Path("/tmp/slushie_loan_frontend_test_db_dir")
TEST_SOCKET = "/tmp/slushie_loan_frontend_test_db.sock"
TEST_PORT = 3307
HTTP_PORT = 8000
BASE_URL = f"http://127.0.0.1:{HTTP_PORT}"
CHROME_PATH = "/opt/google/chrome/chrome"
CONFIG_FILE = REPO_DIR / "config.php"

HAS_FLATPAK = shutil.which("flatpak-spawn") is not None
ORIGINAL_CONFIG = None
if CONFIG_FILE.exists():
    ORIGINAL_CONFIG = CONFIG_FILE.read_text()

def run_cmd(cmd: str, check: bool = True, host: bool = True) -> subprocess.CompletedProcess:
    if host and HAS_FLATPAK:
        full_cmd = ["flatpak-spawn", "--host", "bash", "-c", cmd]
    else:
        full_cmd = ["bash", "-c", cmd]
    res = subprocess.run(full_cmd, stdout=subprocess.PIPE, stderr=subprocess.PIPE, text=True)
    if check and res.returncode != 0:
        raise RuntimeError(f"Command failed ({res.returncode}): {cmd}\nOutput: {res.stdout}\nError: {res.stderr}")
    return res

def wait_for_port(port: int, timeout: float = 15.0) -> bool:
    start = time.time()
    while time.time() - start < timeout:
        try:
            with socket.create_connection(("127.0.0.1", port), timeout=1):
                return True
        except (ConnectionRefusedError, OSError):
            time.sleep(0.3)
    return False

def setup_test_db():
    print("================================================================================")
    print("PROVISIONING TEMPORARY TEST DATABASE & SEEDING TEST USERS")
    print("================================================================================")
    run_cmd(f"pkill -9 -f 'mysqld.*{TEST_PORT}' 2>/dev/null || true", check=False, host=True)
    run_cmd(f"rm -rf {TEST_DB_DIR} {TEST_SOCKET}", check=False, host=True)
    time.sleep(1)

    print(f"Initializing MySQL data directory at {TEST_DB_DIR}...")
    run_cmd(f"/opt/lampp/bin/mysql_install_db --no-defaults --user=$(whoami) --datadir={TEST_DB_DIR}", host=True)

    print(f"Starting mysqld daemon on port {TEST_PORT}...")
    mysqld_cmd = (
        f"/opt/lampp/sbin/mysqld --no-defaults --user=$(whoami) --datadir={TEST_DB_DIR} "
        f"--port={TEST_PORT} --socket={TEST_SOCKET} --bind-address=127.0.0.1"
    )
    if HAS_FLATPAK:
        subprocess.Popen(["flatpak-spawn", "--host", "bash", "-c", mysqld_cmd])
    else:
        subprocess.Popen(["bash", "-c", mysqld_cmd])

    if not wait_for_port(TEST_PORT, timeout=20):
        raise RuntimeError(f"Failed to start temporary test MySQL server on port {TEST_PORT}")
    print(f"Temporary MySQL server is running on port {TEST_PORT}.")

    sql_init = (
        "CREATE USER IF NOT EXISTS 'slushie_test'@'127.0.0.1' IDENTIFIED BY 'testpass'; "
        "CREATE USER IF NOT EXISTS 'slushie_test'@'localhost' IDENTIFIED BY 'testpass'; "
        "DROP DATABASE IF EXISTS slushie_test_db; "
        "CREATE DATABASE slushie_test_db CHARACTER SET utf8mb4; "
        "GRANT ALL PRIVILEGES ON slushie_test_db.* TO 'slushie_test'@'127.0.0.1'; "
        "GRANT ALL PRIVILEGES ON slushie_test_db.* TO 'slushie_test'@'localhost'; "
        "FLUSH PRIVILEGES;"
    )
    run_cmd(f"/opt/lampp/bin/mysql -u $(whoami) --socket={TEST_SOCKET} -e \"{sql_init}\"", host=True)
    print("Created database slushie_test_db and user slushie_test.")

    config_content = """<?php
declare(strict_types=1);

define('DB_HOST', '127.0.0.1');
define('DB_PORT', 3307);
define('DB_NAME', 'slushie_test_db');
define('DB_USER', 'slushie_test');
define('DB_PASS', 'testpass');
"""
    CONFIG_FILE.write_text(config_content)
    print("Wrote temporary config.php pointing to test database.")

def teardown_test_db(php_proc):
    print("\n================================================================================")
    print("TEARDOWN: SHUTTING DOWN TEST ENVIRONMENT & REMOVING TEMPORARY DATABASE")
    print("================================================================================")
    if php_proc:
        try:
            php_proc.terminate()
            php_proc.wait(timeout=3)
        except Exception:
            php_proc.kill()
        print("Stopped PHP built-in test server.")

    try:
        run_cmd(f"/opt/lampp/bin/mysqladmin -u $(whoami) --socket={TEST_SOCKET} shutdown 2>/dev/null || true", check=False, host=True)
        time.sleep(1)
    except Exception:
        pass

    run_cmd(f"pkill -9 -f 'mysqld.*{TEST_PORT}' 2>/dev/null || true", check=False, host=True)

    if TEST_DB_DIR.exists():
        run_cmd(f"rm -rf {TEST_DB_DIR}", check=False, host=True)
        print(f"Completely removed temporary test database files at {TEST_DB_DIR}.")

    if Path(TEST_SOCKET).exists():
        run_cmd(f"rm -f {TEST_SOCKET}", check=False, host=True)
        print("Removed temporary database socket.")

    if ORIGINAL_CONFIG is not None:
        CONFIG_FILE.write_text(ORIGINAL_CONFIG)
        print("Restored original config.php.")
    elif CONFIG_FILE.exists():
        CONFIG_FILE.unlink()
        print("Removed temporary config.php.")

    print("Teardown completed successfully.")

def seed_database_via_ui(page):
    """Executes SUDO-dbseed routine via login page as required."""
    print("Executing SUDO-dbseed via login page...")
    page.goto(f"{BASE_URL}/frontend/login.php")
    page.wait_for_selector("#login-form")
    page.fill("#username", "SUDO-dbseed")
    page.fill("#password", "TeamSlushie!")
    page.click('button[type="submit"]')
    page.wait_for_selector("#form-message:not([hidden])")
    msg_text = page.locator("#form-message").inner_text()
    assert "Database seeded successfully" in msg_text or "seeded" in msg_text.lower(), f"Unexpected seed response: {msg_text}"
    print("SUDO-dbseed completed successfully via UI.")

def login(page, username, password):
    """Logs into the Slushie app with the provided credentials."""
    page.goto(f"{BASE_URL}/frontend/login.php")
    page.wait_for_selector("#login-form")
    page.fill("#username", username)
    page.fill("#password", password)
    page.click('button[type="submit"]')
    page.wait_for_url(re.compile(r".*overview\.php.*"), timeout=7000)
    print(f"Logged in as {username}, on Slushie home page (overview.php).")

def navigate_to_accounts(page):
    """Navigates to Accounts page via desktop sidebar or mobile hamburger menu."""
    viewport = page.viewport_size or {"width": 1280, "height": 800}
    if viewport["width"] <= 980:
        menu_toggle = page.locator("#menu-toggle").first
        if menu_toggle.is_visible():
            menu_toggle.click()
            page.wait_for_timeout(300)
        link = page.locator('dialog.mobile-menu a[href*="accounts.php"], .side a[href*="accounts.php"]').first
        link.click()
    else:
        link = page.locator('.side a[href*="accounts.php"]').first
        link.click()

    page.wait_for_url(re.compile(r".*accounts\.php.*"), timeout=7000)
    page.wait_for_selector(".cats")
    print("Navigated to Accounts page.")

def navigate_to_overview(page):
    """Navigates to Overview page via desktop sidebar or mobile hamburger menu."""
    viewport = page.viewport_size or {"width": 1280, "height": 800}
    if viewport["width"] <= 980:
        menu_toggle = page.locator("#menu-toggle").first
        if menu_toggle.is_visible():
            menu_toggle.click()
            page.wait_for_timeout(300)
        link = page.locator('dialog.mobile-menu a[href*="overview.php"], .side a[href*="overview.php"]').first
        link.click()
    else:
        link = page.locator('.side a[href*="overview.php"]').first
        link.click()

    page.wait_for_url(re.compile(r".*overview\.php.*"), timeout=7000)
    page.wait_for_selector("#upcoming-bills")
    print("Navigated to Overview page.")

# -----------------------------------------------------------------------------
# TEST 1
# -----------------------------------------------------------------------------
def run_test_1(browser):
    """
    Test 1 - Finds bug if loan balance and interest rate are not displayed on Accounts
    """
    print("\n--- RUNNING TEST 1: Loan balance & interest rate display on Accounts ---")
    page = browser.new_page(viewport={"width": 1440, "height": 900})
    try:
        login(page, "test12@slushie.com", "secretpassword")

        accounts_requests = []
        mock_loans = [
            {"id": "5", "name": "Car loan", "type": "loan", "balance": 12500.00, "interestRate": 6.5, "dueDate": "2026-10-05"},
            {"id": "6", "name": "Student loan", "type": "loan", "balance": 8900.00, "interestRate": 4.5, "dueDate": "2026-10-15"}
        ]

        def handle_accounts(route):
            req = route.request
            if req.method == "GET" and "accounts" in req.url:
                accounts_requests.append(req.url)
                route.fulfill(
                    status=200,
                    content_type="application/json",
                    body=json.dumps(mock_loans)
                )
            else:
                route.continue_()

        page.route(re.compile(r".*api.*accounts.*"), handle_accounts)

        navigate_to_accounts(page)

        # Verify frontend sends GET accounts request
        assert len(accounts_requests) > 0, "Accounts was not requested"
        req_unquoted = urllib.parse.unquote(accounts_requests[0])
        assert ("accounts.php" in req_unquoted or "accounts" in req_unquoted) and "test12@slushie.com" in req_unquoted, f"Unexpected request: {accounts_requests[0]}"
        print(f"Verified GET request: {accounts_requests[0]}")

        # Locate Loans card
        loans_card = page.locator('.card.category[data-cat="loans"]')
        expect(loans_card).to_be_visible()

        # Verify Car loan displays balance "$12,500.00" and interest rate "6.5%"
        car_row = loans_card.locator('li:has-text("Car loan")').first
        expect(car_row).to_be_visible()
        car_text = car_row.inner_text()
        assert "$12,500.00" in car_text, f"Car loan balance missing $12,500.00: {car_text}"
        assert "6.5%" in car_text, f"Car loan interest rate missing 6.5%: {car_text}"
        print("Verified Car loan displays $12,500.00 and 6.5%")

        # Verify Student loan displays balance "$8,900.00" and interest rate "4.5%"
        student_row = loans_card.locator('li:has-text("Student loan")').first
        expect(student_row).to_be_visible()
        student_text = student_row.inner_text()
        assert "$8,900.00" in student_text, f"Student loan balance missing $8,900.00: {student_text}"
        assert "4.5%" in student_text, f"Student loan interest rate missing 4.5%: {student_text}"
        print("Verified Student loan displays $8,900.00 and 4.5%")

        # Check desktop clipping
        is_clipped_desktop = page.evaluate("""() => {
            const card = document.querySelector('.card.category[data-cat="loans"]');
            return card.scrollWidth > card.clientWidth;
        }""")
        assert not is_clipped_desktop, "Loans card has horizontal scroll / clipping on desktop"
        print("Verified desktop viewport text and numbers visible without clipping.")

        # Check mobile viewport (375x667)
        page.set_viewport_size({"width": 375, "height": 667})
        page.wait_for_timeout(300)
        expect(car_row).to_be_visible()
        expect(student_row).to_be_visible()
        is_clipped_mobile = page.evaluate("""() => {
            const card = document.querySelector('.card.category[data-cat="loans"]');
            return card.scrollWidth > card.clientWidth;
        }""")
        assert not is_clipped_mobile, "Loans card has horizontal scroll / clipping on mobile"
        print("Verified mobile viewport text and numbers visible without clipping.")

        return True
    finally:
        page.close()

# -----------------------------------------------------------------------------
# TEST 2
# -----------------------------------------------------------------------------
def run_test_2(browser):
    """
    Test 2 - Finds bug if informal loans display an interest rate
    """
    print("\n--- RUNNING TEST 2: Informal loans do not display an interest rate ---")
    page = browser.new_page(viewport={"width": 1440, "height": 900})
    try:
        login(page, "test12@slushie.com", "secretpassword")

        accounts_requests = []
        mock_informal = [
            {"id": "7", "name": "Loan from Alex", "type": "informalLoan", "balance": 500.00},
            {"id": "8", "name": "Loan from Family", "type": "informalLoan", "balance": 1200.00}
        ]

        def handle_accounts(route):
            req = route.request
            if req.method == "GET" and "accounts" in req.url:
                accounts_requests.append(req.url)
                route.fulfill(
                    status=200,
                    content_type="application/json",
                    body=json.dumps(mock_informal)
                )
            else:
                route.continue_()

        page.route(re.compile(r".*api.*accounts.*"), handle_accounts)

        navigate_to_accounts(page)

        assert len(accounts_requests) > 0, "Accounts was not requested"
        req_unquoted = urllib.parse.unquote(accounts_requests[0])
        assert ("accounts.php" in req_unquoted or "accounts" in req_unquoted) and "test12@slushie.com" in req_unquoted
        print(f"Verified GET request: {accounts_requests[0]}")

        # Locate Informal Loans card
        informal_card = page.locator('.card.category[data-cat="informalLoans"]')
        expect(informal_card).to_be_visible()

        # Verify Loan from Alex displays $500.00 and has no interest rate element rendered
        alex_row = informal_card.locator('li:has-text("Loan from Alex")').first
        expect(alex_row).to_be_visible()
        alex_text = alex_row.inner_text()
        assert "$500.00" in alex_text, f"Expected $500.00 in Alex row: {alex_text}"
        assert "%" not in alex_text, f"Unexpected interest rate in Alex row text: {alex_text}"
        expect(alex_row.locator('.rate, .interest-rate')).to_have_count(0)
        print("Verified Loan from Alex displays $500.00 and no interest rate element.")

        # Verify Loan from Family displays $1,200.00 and has no interest rate element rendered
        family_row = informal_card.locator('li:has-text("Loan from Family")').first
        expect(family_row).to_be_visible()
        family_text = family_row.inner_text()
        assert "$1,200.00" in family_text, f"Expected $1,200.00 in Family row: {family_text}"
        assert "%" not in family_text, f"Unexpected interest rate in Family row text: {family_text}"
        expect(family_row.locator('.rate, .interest-rate')).to_have_count(0)
        print("Verified Loan from Family displays $1,200.00 and no interest rate element.")

        return True
    finally:
        page.close()

# -----------------------------------------------------------------------------
# TEST 3
# -----------------------------------------------------------------------------
def run_test_3(browser):
    """
    Test 3 - Finds bug if loan due dates do not appear or sort properly in Bills due soon on Overview
    """
    print("\n--- RUNNING TEST 3: Loan due dates in Bills due soon on Overview ---")
    page = browser.new_page(viewport={"width": 1440, "height": 900})
    try:
        login(page, "test12@slushie.com", "secretpassword")

        bills_requests = []
        mock_bills = [
            {"id": "b1", "name": "Rent", "amount": 150.00, "dueDate": "2026-09-16"},
            {"id": "b2", "name": "Car loan", "amount": 350.00, "dueDate": "2026-10-05"}
        ]

        def handle_bills(route):
            req = route.request
            if req.method == "GET" and ("bills/upcoming" in req.url or "view=upcoming" in req.url or "bills" in req.url):
                bills_requests.append(req.url)
                route.fulfill(
                    status=200,
                    content_type="application/json",
                    body=json.dumps(mock_bills)
                )
            else:
                route.continue_()

        page.route(re.compile(r".*api.*bills.*"), handle_bills)

        navigate_to_overview(page)

        # Verify request GET upcoming bills
        assert len(bills_requests) > 0, "Upcoming bills was not sent"
        req_unquoted = urllib.parse.unquote(bills_requests[0])
        assert ("bills.php" in req_unquoted or "bills" in req_unquoted) and ("upcoming" in req_unquoted or "bills" in req_unquoted), f"Unexpected bills request: {bills_requests[0]}"
        print(f"Verified GET bills/upcoming request: {bills_requests[0]}")

        # Locate Bills due soon card
        bills_card = page.locator(".bills-widget")
        expect(bills_card).to_be_visible()

        # Locate Car loan row
        car_bill = bills_card.locator('.bill-row:has-text("Car loan")').first
        expect(car_bill).to_be_visible()
        car_text = car_bill.inner_text()
        assert "Due Oct 5, 2026" in car_text, f"Expected 'Due Oct 5, 2026' in Car loan row: {car_text}"
        assert "$350.00" in car_text, f"Expected '$350.00' in Car loan row: {car_text}"
        print("Verified Car loan displayed with due date 'Due Oct 5, 2026' and amount '$350.00'")

        # Verify Rent appears before Car loan in list order
        bill_rows = bills_card.locator(".bill-row")
        expect(bill_rows).to_have_count(2)
        assert "Rent" in bill_rows.nth(0).inner_text(), "Rent should appear first"
        assert "Car loan" in bill_rows.nth(1).inner_text(), "Car loan should appear second"
        print("Verified Rent appears before Car loan in list order.")

        # Verify on desktop that bill entries fit within card boundary
        card_box = bills_card.bounding_box()
        for i in range(2):
            row_box = bill_rows.nth(i).bounding_box()
            assert row_box["x"] >= card_box["x"] - 5, "Bill row left clipped"
            assert row_box["x"] + row_box["width"] <= card_box["x"] + card_box["width"] + 5, "Bill row right clipped"
        print("Verified bill entries fit within card boundary on desktop.")

        # Verify on mobile (375x667)
        page.set_viewport_size({"width": 375, "height": 667})
        page.wait_for_timeout(300)
        card_box_mobile = bills_card.bounding_box()
        for i in range(2):
            row_box_m = bill_rows.nth(i).bounding_box()
            assert row_box_m["x"] + row_box_m["width"] <= card_box_mobile["x"] + card_box_mobile["width"] + 5, "Bill row clipped on mobile"
        print("Verified bill entries fit within card boundary on mobile.")

        return True
    finally:
        page.close()

# -----------------------------------------------------------------------------
# TEST 4
# -----------------------------------------------------------------------------
def run_test_4(browser):
    """
    Test 4 - Finds bug if adding a loan fails to require and display interest rate and due date on Accounts and Overview
    """
    print("\n--- RUNNING TEST 4: Adding a loan requires and displays interest rate & due date ---")
    page = browser.new_page(viewport={"width": 1440, "height": 900})
    try:
        login(page, "test12@slushie.com", "secretpassword")
        navigate_to_accounts(page)

        post_requests = []
        get_after_post = False
        new_loan = {
            "id": "9",
            "name": "Personal loan",
            "type": "loan",
            "balance": 5000.00,
            "interestRate": 8.0,
            "dueDate": "2026-10-20"
        }

        def handle_accounts(route):
            nonlocal get_after_post
            req = route.request
            if req.method == "POST" and "accounts" in req.url:
                post_requests.append({
                    "url": req.url,
                    "payload": req.post_data_json
                })
                get_after_post = True
                route.fulfill(
                    status=201,
                    content_type="application/json",
                    body=json.dumps(new_loan)
                )
            elif req.method == "GET" and "accounts" in req.url:
                if get_after_post:
                    route.fulfill(
                        status=200,
                        content_type="application/json",
                        body=json.dumps([new_loan])
                    )
                else:
                    route.continue_()
            else:
                route.continue_()

        page.route(re.compile(r".*api.*accounts.*"), handle_accounts)

        # Select "+ Add"
        add_btn = page.locator("#add-account-button")
        add_btn.click()

        # Select "Loans" from Type dropdown
        page.select_option("#add-type", value="loans")

        # Verify Interest Rate and Payment Due Date fields are displayed and editable on desktop
        rate_field = page.locator("#add-interest-rate")
        due_field = page.locator("#add-due-date")
        expect(rate_field).to_be_visible()
        expect(rate_field).to_be_editable()
        expect(due_field).to_be_visible()
        expect(due_field).to_be_editable()
        print("Verified Interest Rate and Payment Due Date fields displayed and editable on desktop.")

        # Test mobile dialog as well
        page.set_viewport_size({"width": 375, "height": 667})
        page.wait_for_timeout(200)
        expect(rate_field).to_be_visible()
        expect(rate_field).to_be_editable()
        expect(due_field).to_be_visible()
        expect(due_field).to_be_editable()
        print("Verified Interest Rate and Payment Due Date fields displayed and editable on mobile.")
        page.set_viewport_size({"width": 1440, "height": 900})

        # Fill fields
        page.fill("#add-name", "Personal loan")
        page.fill("#add-balance", "5000.00")
        page.fill("#add-interest-rate", "8.0")
        page.fill("#add-due-date", "2026-10-20")

        # Select Save
        page.click("#add-save")

        # Verify POST request sent for accounts
        page.wait_for_timeout(500)
        assert len(post_requests) == 1, f"Expected 1 POST request, got {len(post_requests)}"
        post_req = post_requests[0]
        req_unquoted = urllib.parse.unquote(post_req["url"])
        assert ("accounts.php" in req_unquoted or "accounts" in req_unquoted) and "test12@slushie.com" in req_unquoted, f"Unexpected POST URL: {post_req['url']}"
        payload = post_req["payload"]
        print(f"Captured POST payload: {payload}")
        assert payload.get("name") == "Personal loan", f"Unexpected name: {payload.get('name')}"
        assert payload.get("type") == "loan", f"Unexpected type: {payload.get('type')}"
        assert float(payload.get("balance", 0)) == 5000.00, f"Unexpected balance: {payload.get('balance')}"
        assert float(payload.get("interestRate", 0)) == 8.0, f"Unexpected interestRate: {payload.get('interestRate')}"
        assert payload.get("dueDate") == "2026-10-20", f"Unexpected dueDate: {payload.get('dueDate')}"
        print("Verified POST request payload matching requirements.")

        # Verify Personal loan row in Loans card displays "$5,000.00" and "8.0%"
        loans_card = page.locator('.card.category[data-cat="loans"]')
        personal_row = loans_card.locator('li:has-text("Personal loan")').first
        expect(personal_row).to_be_visible()
        p_text = personal_row.inner_text()
        assert "$5,000.00" in p_text, f"Personal loan row missing $5,000.00: {p_text}"
        assert "8.0%" in p_text, f"Personal loan row missing 8.0%: {p_text}"
        print("Verified Personal loan displays $5,000.00 and 8.0% on Accounts.")

        # Select Overview from sidebar
        mock_overview_bills = [{"id": "b3", "name": "Personal loan", "amount": 5000.00, "dueDate": "2026-10-20"}]
        def handle_overview_bills(route):
            req = route.request
            if req.method == "GET" and ("bills/upcoming" in req.url or "view=upcoming" in req.url or "bills" in req.url):
                route.fulfill(
                    status=200,
                    content_type="application/json",
                    body=json.dumps(mock_overview_bills)
                )
            else:
                route.continue_()

        page.route(re.compile(r".*api.*bills.*"), handle_overview_bills)
        navigate_to_overview(page)

        # Verify Personal loan appears in Bills due soon with due date "Due Oct 20, 2026" and amount "$5,000.00"
        bills_card = page.locator(".bills-widget")
        pl_bill = bills_card.locator('.bill-row:has-text("Personal loan")').first
        expect(pl_bill).to_be_visible()
        pl_text = pl_bill.inner_text()
        assert "Due Oct 20, 2026" in pl_text, f"Expected 'Due Oct 20, 2026' in bill text: {pl_text}"
        assert "$5,000.00" in pl_text, f"Expected '$5,000.00' in bill text: {pl_text}"
        print("Verified Personal loan appears in Bills due soon with 'Due Oct 20, 2026' and '$5,000.00'.")

        return True
    finally:
        page.close()

# -----------------------------------------------------------------------------
# TEST 5
# -----------------------------------------------------------------------------
def run_test_5(browser):
    """
    Test 5 - Finds bug if editing a loan's interest rate does not update the displayed rate
    """
    print("\n--- RUNNING TEST 5: Editing a loan's interest rate updates displayed rate ---")
    page = browser.new_page(viewport={"width": 1440, "height": 900})
    try:
        login(page, "test12@slushie.com", "secretpassword")

        initial_loans = [
            {"id": "5", "name": "Car loan", "type": "loan", "balance": 12500.00, "interestRate": 6.5, "dueDate": "2026-10-05"}
        ]
        updated_loans = [
            {"id": "5", "name": "Car loan", "type": "loan", "balance": 12500.00, "interestRate": 5.9, "dueDate": "2026-10-05"}
        ]
        patch_requests = []
        is_patched = False

        def handle_accounts(route):
            nonlocal is_patched
            req = route.request
            if req.method == "PATCH" and ("accounts/5" in req.url or "id=5" in req.url):
                patch_requests.append({
                    "url": req.url,
                    "payload": req.post_data_json
                })
                is_patched = True
                route.fulfill(status=200, content_type="application/json", body=json.dumps({"success": True}))
            elif req.method == "GET" and "accounts" in req.url:
                data = updated_loans if is_patched else initial_loans
                route.fulfill(status=200, content_type="application/json", body=json.dumps(data))
            else:
                route.continue_()

        page.route(re.compile(r".*api.*accounts.*"), handle_accounts)

        navigate_to_accounts(page)

        # Select "Edit"
        page.click("#edit-account-button")

        # Select "Car loan" from account dropdown
        page.select_option("#edit-account", value="5")

        # In Interest Rate field, replace value with "5.9"
        rate_input = page.locator("#edit-interest-rate")
        expect(rate_input).to_be_visible()
        rate_input.fill("5.9")

        # Select Save
        page.click("#edit-save")

        # Verify PATCH request for account 5
        page.wait_for_timeout(500)
        assert len(patch_requests) == 1, f"Expected 1 PATCH request, got {len(patch_requests)}"
        patch_req = patch_requests[0]
        req_unquoted = urllib.parse.unquote(patch_req["url"])
        assert ("accounts.php" in req_unquoted or "/accounts" in req_unquoted) and ("id=5" in req_unquoted or "/5" in req_unquoted), f"Unexpected PATCH URL: {patch_req['url']}"
        payload = patch_req["payload"]
        print(f"Captured PATCH payload: {payload}")
        assert payload.get("interestRate") == 5.9, f"Expected interestRate 5.9, got {payload.get('interestRate')}"
        print("Verified PATCH request sent with payload { interestRate: 5.9 }.")

        # Verify Car loan row in Loans card now displays "5.9%"
        loans_card = page.locator('.card.category[data-cat="loans"]')
        car_row = loans_card.locator('li:has-text("Car loan")').first
        expect(car_row).to_be_visible()
        car_text = car_row.inner_text()
        assert "5.9%" in car_text, f"Expected '5.9%' in Car loan row, got: {car_text}"
        print("Verified Car loan row now displays '5.9%'.")

        return True
    finally:
        page.close()

# -----------------------------------------------------------------------------
# TEST 6
# -----------------------------------------------------------------------------
def run_test_6(browser):
    """
    Test 6 - Finds bug if submitting a negative interest rate is not blocked by client-side validation
    """
    print("\n--- RUNNING TEST 6: Client-side validation blocks negative interest rate ---")
    page = browser.new_page(viewport={"width": 1440, "height": 900})
    try:
        login(page, "test12@slushie.com", "secretpassword")
        navigate_to_accounts(page)

        post_requests = []

        def handle_accounts(route):
            req = route.request
            if req.method == "POST" and "accounts" in req.url:
                post_requests.append(req.url)
            route.continue_()

        page.route(re.compile(r".*api.*accounts.*"), handle_accounts)

        # Select "+ Add"
        page.click("#add-account-button")

        # Select "Loans" from Type dropdown
        page.select_option("#add-type", value="loans")

        # In Name field, enter "Invalid Loan"
        page.fill("#add-name", "Invalid Loan")

        # In Balance field, enter "1000.00"
        page.fill("#add-balance", "1000.00")

        # In Interest Rate field, enter "-3.0"
        page.fill("#add-interest-rate", "-3.0")

        # In Payment Due Date field, enter "2026-10-20"
        page.fill("#add-due-date", "2026-10-20")

        # Select Save
        page.click("#add-save")

        # Verify validation error message "Enter a valid positive interest rate." is displayed
        error_msg = page.locator("#add-error")
        expect(error_msg).to_be_visible()
        err_text = error_msg.inner_text()
        assert "Enter a valid positive interest rate." in err_text, f"Expected validation error 'Enter a valid positive interest rate.', got: {err_text}"
        print(f"Verified validation error displayed: '{err_text}'")

        # Verify no POST request is dispatched to /api/test12@slushie.com/accounts
        page.wait_for_timeout(500)
        assert len(post_requests) == 0, f"Expected 0 POST requests, got {len(post_requests)}"
        print("Verified no POST request was dispatched.")

        return True
    finally:
        page.close()

# -----------------------------------------------------------------------------
# MAIN RUNNER
# -----------------------------------------------------------------------------
def main():
    php_proc = None
    results = {}
    try:
        setup_test_db()

        print(f"\nStarting PHP built-in web server on {BASE_URL}...")
        php_cmd = [
            "flatpak-spawn", "--host", "/usr/bin/php8.3",
            "-d", "extension=/tmp/php83_ext/usr/lib/php/20230831/mysqlnd.so",
            "-d", "extension=/tmp/php83_ext/usr/lib/php/20230831/pdo_mysql.so",
            "-S", f"127.0.0.1:{HTTP_PORT}", str(REPO_DIR / "router.php")
        ]
        php_proc = subprocess.Popen(
            php_cmd,
            cwd=str(REPO_DIR),
            stdout=subprocess.PIPE,
            stderr=subprocess.PIPE,
        )
        if not wait_for_port(HTTP_PORT, timeout=10):
            raise RuntimeError(f"Failed to start PHP web server on port {HTTP_PORT}")
        print("PHP web server is running and ready.\n")

        with sync_playwright() as p:
            browser = p.chromium.launch(
                executable_path=CHROME_PATH,
                headless=True,
                args=["--no-sandbox", "--disable-gpu", "--disable-dev-shm-usage"]
            )

            # Step 1: Execute SUDO-dbseed
            seed_page = browser.new_page()
            seed_database_via_ui(seed_page)
            seed_page.close()

            # Execute Tests 1 through 6
            test_funcs = [
                ("Test 1 (Loan balance & interest rate displayed on Accounts)", run_test_1),
                ("Test 2 (Informal loans have no interest rate displayed)", run_test_2),
                ("Test 3 (Loan due dates appear & sort in Bills due soon on Overview)", run_test_3),
                ("Test 4 (Adding loan requires & displays interest rate & due date)", run_test_4),
                ("Test 5 (Editing loan interest rate updates displayed rate)", run_test_5),
                ("Test 6 (Submitting negative interest rate blocked by validation)", run_test_6),
            ]

            for test_name, test_func in test_funcs:
                try:
                    res = test_func(browser)
                    results[test_name] = res
                except Exception as e:
                    print(f"FAILED: {test_name} - {e}")
                    import traceback
                    traceback.print_exc()
                    results[test_name] = False

            browser.close()

    finally:
        teardown_test_db(php_proc)

    print("\n================================================================================")
    print("TEST EXECUTION SUMMARY:")
    print("================================================================================")
    all_passed = True
    for test_name, passed in results.items():
        status = "PASSED" if passed else "FAILED"
        print(f"[{status}] {test_name}")
        if not passed:
            all_passed = False

    if not all_passed:
        print("\nSome tests failed!")
        sys.exit(1)
    else:
        print("\nALL 6 LOCAL UI TESTS PASSED SUCCESSFULLY!")
        sys.exit(0)

if __name__ == "__main__":
    main()
