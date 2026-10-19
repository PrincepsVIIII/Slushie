#!/usr/bin/env python3
"""
Automated E2E UI Test Suite for 'Unused previous month budget to current month' (Budget Carryover) Frontend Functionality.

Test Cases:
- Test 1 - Finds bug if carried-over amount or note shows wrong values (carry87: Groceries $250.00 + note, Dining $130.00 + note)
- Test 2 - Finds bug if carryover notes break the layout on desktop (1440px), tablet (768px), or mobile (375px)
- Test 3 - Finds bug if a user with no prior month data displays an error or false carryover note (new87: Groceries $200.00, no note, no errors)
- Test 4 - Finds bug if carryover is added again on page refresh or re-login
- User Story Tests:
  - User Story Test 2 (over87: Groceries $200.00, no carryover note)

Provisions an isolated temporary test database and seeds required user accounts via the SUDO-dbseed login.
Tears down and completely deletes the temporary database after test execution.
"""

import os
import sys
import time
import socket
import shutil
import subprocess
import re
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
TEST_DB_DIR = Path("/tmp/slushie_budget_frontend_test_db_dir")
TEST_SOCKET = "/tmp/slushie_budget_frontend_test_db.sock"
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

def navigate_to_budgets(page):
    """Navigates to Budgets page via desktop sidebar or mobile hamburger menu."""
    viewport = page.viewport_size or {"width": 1280, "height": 800}
    if viewport["width"] <= 980:
        # Mobile/tablet hamburger menu
        menu_toggle = page.locator("#menu-toggle").first
        if menu_toggle.is_visible():
            menu_toggle.click()
            page.wait_for_timeout(300)
        budgets_link = page.locator('dialog.mobile-menu a[href*="budgets.php"], .side a[href*="budgets.php"]').first
        budgets_link.click()
    else:
        # Desktop sidebar
        budgets_link = page.locator('.side a[href*="budgets.php"]').first
        budgets_link.click()

    page.wait_for_url(re.compile(r".*budgets\.php.*"), timeout=7000)
    page.wait_for_selector(".card:has-text('Expenses')")
    print("Navigated to Budgets page.")

def logout(page):
    """Logs out via sidebar Logout button or mobile menu."""
    viewport = page.viewport_size or {"width": 1280, "height": 800}
    if viewport["width"] <= 980:
        menu_toggle = page.locator("#menu-toggle").first
        if menu_toggle.is_visible():
            menu_toggle.click()
            page.wait_for_timeout(300)
        logout_btn = page.locator('dialog.mobile-menu form button[type="submit"], button:has-text("Log out")').first
    else:
        logout_btn = page.locator('aside.side form button[type="submit"], button:has-text("Log out")').first

    logout_btn.wait_for(state="visible", timeout=5000)
    logout_btn.click()
    page.wait_for_url(re.compile(r".*frontend/login\.php.*"), timeout=7000)
    print("Logged out successfully.")

def run_test_1(browser):
    """
    Test 1 - Finds bug if carried-over amount or note shows wrong values
    - Login as carry87@slushie.com / Carry87Budget!
    - Verify on home page
    - Select Budgets from sidebar
    - In Expenses section, locate row Groceries
    - Verify Groceries budget displays $250.00
    - Verify note 'Includes $50.00 carried over from last month' is displayed next to Groceries budget amount
    - Locate row Dining
    - Verify Dining budget displays $130.00
    - Verify note 'Includes $30.00 carried over from last month' is displayed next to Dining budget amount
    """
    print("\n--- RUNNING TEST 1: Carried-over amount and note verification ---")
    page = browser.new_page(viewport={"width": 1440, "height": 900})
    try:
        login(page, "carry87@slushie.com", "Carry87Budget!")
        navigate_to_budgets(page)

        # Locate Groceries row in Expenses
        groceries_row = page.locator('.exp[data-category="Groceries"]').first
        expect(groceries_row).to_be_visible()

        # Verify Groceries budget displays $250.00
        groceries_amt = groceries_row.locator('.budget-amt').first
        expect(groceries_amt).to_contain_text("$250.00")
        print("PASS: Groceries budget displays $250.00")

        # Verify note 'Includes $50.00 carried over from last month' is displayed next to Groceries budget amount
        groceries_note = groceries_row.locator('.carryover-note').first
        expect(groceries_note).to_be_visible()
        expect(groceries_note).to_have_text("Includes $50.00 carried over from last month")
        print("PASS: Groceries carryover note is displayed: 'Includes $50.00 carried over from last month'")

        # Locate Dining row in Expenses
        dining_row = page.locator('.exp[data-category="Dining"]').first
        expect(dining_row).to_be_visible()

        # Verify Dining budget displays $130.00
        dining_amt = dining_row.locator('.budget-amt').first
        expect(dining_amt).to_contain_text("$130.00")
        print("PASS: Dining budget displays $130.00")

        # Verify note 'Includes $30.00 carried over from last month' is displayed next to Dining budget amount
        dining_note = dining_row.locator('.carryover-note').first
        expect(dining_note).to_be_visible()
        expect(dining_note).to_have_text("Includes $30.00 carried over from last month")
        print("PASS: Dining carryover note is displayed: 'Includes $30.00 carried over from last month'")

        return True
    finally:
        page.close()

def run_test_2(browser):
    """
    Test 2 - Finds bug if carryover notes break the layout on desktop, tablet, or mobile screen sizes
    - Login as carry87@slushie.com / Carry87Budget!
    - Navigate to Budgets
    - Viewport 1440px (desktop): verify both carryover notes sit next to their respective category amounts without overlapping or clipping text
    - Viewport 768px (tablet): verify both carryover notes remain fully legible, aligned with their respective categories, and wrap cleanly without overlapping adjacent elements
    - Viewport 375px (mobile): verify both carryover notes fit within the category row containers without text truncation, overlap, or horizontal overflow
    """
    print("\n--- RUNNING TEST 2: Responsive layout checks (1440px desktop, 768px tablet, 375px mobile) ---")
    page = browser.new_page(viewport={"width": 1440, "height": 900})
    try:
        login(page, "carry87@slushie.com", "Carry87Budget!")
        navigate_to_budgets(page)

        # ---------------- 1. Desktop (1440px) ----------------
        print("Checking Desktop viewport (1440px)...")
        page.set_viewport_size({"width": 1440, "height": 900})
        page.wait_for_timeout(300)

        for cat in ["Groceries", "Dining"]:
            row = page.locator(f'.exp[data-category="{cat}"]').first
            expect(row).to_be_visible()
            budget_amt_el = row.locator('.budget-amt').first
            note_el = row.locator('.carryover-note').first
            expect(budget_amt_el).to_be_visible()
            expect(note_el).to_be_visible()

            amt_box = budget_amt_el.bounding_box()
            note_box = note_el.bounding_box()
            row_box = row.bounding_box()

            assert amt_box is not None and note_box is not None and row_box is not None
            # Sit next to category amount horizontally
            assert note_box["x"] >= amt_box["x"], f"{cat} note should be positioned to the right of the amount"
            # Same line on desktop (aligned vertically)
            assert abs(note_box["y"] - amt_box["y"]) < 6, f"{cat} note (y={note_box['y']}) should sit on same line as amount (y={amt_box['y']})"
            # No overlap between amount and note
            assert note_box["x"] >= (amt_box["x"] + amt_box["width"] - 2), f"{cat} note should not overlap amount text"
            # Fits within row without clipping
            assert note_box["x"] + note_box["width"] <= row_box["x"] + row_box["width"] + 2, f"{cat} note clipped on desktop"
            print(f"PASS: Desktop (1440px) layout verified for {cat} (amount at x={amt_box['x']:.1f}, note at x={note_box['x']:.1f}).")

        # ---------------- 2. Tablet (768px) ----------------
        print("Checking Tablet viewport (768px)...")
        page.set_viewport_size({"width": 768, "height": 1024})
        page.wait_for_timeout(300)

        for cat in ["Groceries", "Dining"]:
            row = page.locator(f'.exp[data-category="{cat}"]').first
            expect(row).to_be_visible()
            note_el = row.locator('.carryover-note').first
            cat_el = row.locator('.cat').first
            prog_el = row.locator('.prog').first
            expect(note_el).to_be_visible()

            note_box = note_el.bounding_box()
            cat_box = cat_el.bounding_box()
            prog_box = prog_el.bounding_box()
            row_box = row.bounding_box()

            # Note is legible and visible
            assert note_box is not None and cat_box is not None and prog_box is not None and row_box is not None
            assert note_box["width"] > 0 and note_box["height"] > 0
            # Does not overlap category header or progress bar
            # Progress bar is in row 2 on tablet, check no vertical overlap with progress bar
            assert note_box["y"] + note_box["height"] <= prog_box["y"] + 2, f"{cat} note overlaps progress bar on tablet"
            # Fits within row width
            assert note_box["x"] + note_box["width"] <= row_box["x"] + row_box["width"] + 2, f"{cat} note clipped on tablet"
            print(f"PASS: Tablet (768px) layout verified for {cat} without overlapping adjacent elements.")

        # ---------------- 3. Mobile (375px) ----------------
        print("Checking Mobile viewport (375px)...")
        page.set_viewport_size({"width": 375, "height": 667})
        page.wait_for_timeout(300)

        for cat in ["Groceries", "Dining"]:
            row = page.locator(f'.exp[data-category="{cat}"]').first
            expect(row).to_be_visible()
            note_el = row.locator('.carryover-note').first
            expect(note_el).to_be_visible()

            note_box = note_el.bounding_box()
            row_box = row.bounding_box()

            assert note_box is not None and row_box is not None
            # Fit within row container without horizontal overflow or truncation
            assert note_box["x"] >= row_box["x"] - 1, f"{cat} note overflows left edge on mobile"
            assert note_box["x"] + note_box["width"] <= row_box["x"] + row_box["width"] + 2, f"{cat} note overflows right edge on mobile"

            # Check that container has no horizontal scrollbar overflow
            is_overflowing = page.evaluate("""
                () => document.documentElement.scrollWidth > document.documentElement.clientWidth
            """)
            assert not is_overflowing, "Page should not have horizontal overflow on mobile viewport"
            print(f"PASS: Mobile (375px) layout verified for {cat} within row container.")

        return True
    finally:
        page.close()

def run_test_3(browser):
    """
    Test 3 - Finds bug if a user with no prior month data displays an error or false carryover note
    - Login as new87@slushie.com / New87Budget!
    - Verify on home page
    - Select Budgets from sidebar
    - Verify Budgets page loads with no error banners or alert warnings
    - In Expenses section, locate row Groceries
    - Verify Groceries budget displays $200.00
    - Verify there is no note about money carried over from last month displayed next to Groceries or anywhere on the page
    """
    print("\n--- RUNNING TEST 3: New user with no prior data displays $200.00 and no carryover note ---")
    page = browser.new_page(viewport={"width": 1440, "height": 900})
    try:
        login(page, "new87@slushie.com", "New87Budget!")
        navigate_to_budgets(page)

        # Verify no error banners or alert warnings
        error_banner = page.locator(".err")
        expect(error_banner).to_have_count(0)
        budget_alerts = page.locator(".budget-alert")
        expect(budget_alerts).to_have_count(0)
        print("PASS: Budgets page loaded with no error banners or alert warnings.")

        # In Expenses section, locate row Groceries
        groceries_row = page.locator('.exp[data-category="Groceries"]').first
        expect(groceries_row).to_be_visible()

        # Verify Groceries budget displays $200.00
        groceries_amt = groceries_row.locator('.budget-amt').first
        expect(groceries_amt).to_contain_text("$200.00")
        print("PASS: Groceries budget displays $200.00")

        # Verify there is no note about money carried over from last month displayed next to Groceries or anywhere on page
        carryover_notes = page.locator('.carryover-note')
        expect(carryover_notes).to_have_count(0)
        assert page.get_by_text("carried over").count() == 0, "No note about money carried over should be on the page"
        print("PASS: No carryover note is displayed on the page.")

        return True
    finally:
        page.close()

def run_test_4(browser):
    """
    Test 4 - Finds bug if carryover is added again on page refresh or re-login
    - Login as carry87@slushie.com / Carry87Budget!
    - Navigate to Budgets
    - Verify Groceries budget displays $250.00 and Dining displays $130.00
    - Refresh the browser page
    - Verify Groceries budget still displays $250.00 (not $300.00) and Dining still displays $130.00
    - In the sidebar on the left, select Log out
    - On Login Page, log in again as carry87@slushie.com / Carry87Budget!
    - Select Budgets from sidebar
    - Verify Groceries budget still displays $250.00 and Dining still displays $130.00
    """
    print("\n--- RUNNING TEST 4: Idempotency across refresh and re-login ---")
    page = browser.new_page(viewport={"width": 1440, "height": 900})
    try:
        login(page, "carry87@slushie.com", "Carry87Budget!")
        navigate_to_budgets(page)

        # Initial checks
        groceries_amt = page.locator('.exp[data-category="Groceries"] .budget-amt').first
        dining_amt = page.locator('.exp[data-category="Dining"] .budget-amt').first
        expect(groceries_amt).to_have_text("$250.00")
        expect(dining_amt).to_have_text("$130.00")
        print("PASS: Initial amounts verified: Groceries $250.00, Dining $130.00")

        # Refresh browser page
        print("Refreshing page...")
        page.reload()
        page.wait_for_selector(".card:has-text('Expenses')")

        # Verify still $250.00 (not $300.00) and $130.00
        groceries_amt_after_refresh = page.locator('.exp[data-category="Groceries"] .budget-amt').first
        dining_amt_after_refresh = page.locator('.exp[data-category="Dining"] .budget-amt').first
        expect(groceries_amt_after_refresh).to_have_text("$250.00")
        expect(dining_amt_after_refresh).to_have_text("$130.00")
        # Ensure it does NOT contain $300.00
        row_text = page.locator('.exp[data-category="Groceries"]').first.inner_text()
        assert "$300.00" not in row_text, f"Unexpected amount in Groceries row: {row_text}"
        print("PASS: Amounts still $250.00 and $130.00 after page refresh (not incremented again).")

        # Log out
        print("Logging out...")
        logout(page)

        # Re-login
        print("Re-logging in as carry87@slushie.com...")
        login(page, "carry87@slushie.com", "Carry87Budget!")
        navigate_to_budgets(page)

        # Verify still $250.00 and $130.00
        groceries_amt_after_relogin = page.locator('.exp[data-category="Groceries"] .budget-amt').first
        dining_amt_after_relogin = page.locator('.exp[data-category="Dining"] .budget-amt').first
        expect(groceries_amt_after_relogin).to_have_text("$250.00")
        expect(dining_amt_after_relogin).to_have_text("$130.00")
        print("PASS: Amounts still $250.00 and $130.00 after re-login.")

        return True
    finally:
        page.close()

def run_user_story_test_2(browser):
    """
    User Story Test 2 (over87):
    - Login as over87@slushie.com / Over87Budget!
    - Verify on home page
    - Select Budgets from sidebar
    - In Expenses section, locate row Groceries
    - Verify Groceries budget displays $200.00
    - Verify there is no note about money carried over from last month next to the Groceries budget amount
    """
    print("\n--- RUNNING USER STORY TEST 2: over87 user with spending over budget has $0 carryover ---")
    page = browser.new_page(viewport={"width": 1440, "height": 900})
    try:
        login(page, "over87@slushie.com", "Over87Budget!")
        navigate_to_budgets(page)

        groceries_row = page.locator('.exp[data-category="Groceries"]').first
        expect(groceries_row).to_be_visible()

        groceries_amt = groceries_row.locator('.budget-amt').first
        expect(groceries_amt).to_contain_text("$200.00")
        print("PASS: over87 Groceries budget displays $200.00")

        carryover_notes = groceries_row.locator('.carryover-note')
        expect(carryover_notes).to_have_count(0)
        assert groceries_row.get_by_text("carried over").count() == 0, "No carryover note in groceries row"
        print("PASS: over87 has no carryover note next to Groceries amount.")

        return True
    finally:
        page.close()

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

            # Execute Test 1
            try:
                results["Test 1 (Carried-over amount & note accuracy)"] = run_test_1(browser)
            except Exception as e:
                print(f"FAILED: Test 1 - {e}")
                results["Test 1 (Carried-over amount & note accuracy)"] = False

            # Execute Test 2
            try:
                results["Test 2 (Responsive layout checks 1440px, 768px, 375px)"] = run_test_2(browser)
            except Exception as e:
                print(f"FAILED: Test 2 - {e}")
                results["Test 2 (Responsive layout checks 1440px, 768px, 375px)"] = False

            # Execute Test 3
            try:
                results["Test 3 (New user no false carryover or error)"] = run_test_3(browser)
            except Exception as e:
                print(f"FAILED: Test 3 - {e}")
                results["Test 3 (New user no false carryover or error)"] = False

            # Execute Test 4
            try:
                results["Test 4 (Idempotency across refresh and re-login)"] = run_test_4(browser)
            except Exception as e:
                print(f"FAILED: Test 4 - {e}")
                results["Test 4 (Idempotency across refresh and re-login)"] = False

            # Execute User Story Test 2 (over87)
            try:
                results["User Story Test 2 (over87 $200 budget, $0 carryover)"] = run_user_story_test_2(browser)
            except Exception as e:
                print(f"FAILED: User Story Test 2 - {e}")
                results["User Story Test 2 (over87 $200 budget, $0 carryover)"] = False

            browser.close()

    finally:
        teardown_test_db(php_proc)

    print("\n" + "=" * 80)
    print("SUMMARY OF E2E UI TEST RESULTS")
    print("=" * 80)
    all_passed = True
    for test_name, passed in results.items():
        status = "PASSED" if passed else "FAILED"
        print(f"[{status}] - {test_name}")
        if not passed:
            all_passed = False

    print("=" * 80)
    if all_passed:
        print("ALL TESTS PASSED SUCCESSFULLY!")
        sys.exit(0)
    else:
        print("SOME TESTS FAILED.")
        sys.exit(1)

if __name__ == "__main__":
    main()
