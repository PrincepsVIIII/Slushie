#!/usr/bin/env python3
"""
Automated Test Suite for Subscription Total Spend Frontend Features.
Simulates Desktop and Mobile user journeys for Tests 1 through 6.
Provisions a temporary MySQL/MariaDB database, seeds test account 'bob', runs all tests,
and tears down the temporary test database completely.
"""

import os
import sys
import time
import socket
import subprocess
from pathlib import Path
from playwright.sync_api import sync_playwright

def _find_repo_root():
    curr = Path(__file__).resolve().parent
    while curr != curr.parent:
        if (curr / "backend").is_dir() and (curr / "db").is_dir():
            return curr
        curr = curr.parent
    return Path(__file__).resolve().parent

REPO_DIR = _find_repo_root()
TEST_DB_DIR = Path("/tmp/slushie_test_db_dir")
TEST_SOCKET = "/tmp/slushie_test_db.sock"
TEST_PORT = 3307
BASE_URL = "http://127.0.0.1:8000"
CDP_URL = "http://127.0.0.1:9222"
CONFIG_FILE = REPO_DIR / "config.php"

def run_cmd(cmd, check=True, host=False):
    if host:
        full_cmd = ["flatpak-spawn", "--host", "bash", "-c", cmd]
    else:
        full_cmd = ["bash", "-c", cmd]
    res = subprocess.run(full_cmd, stdout=subprocess.PIPE, stderr=subprocess.PIPE, text=True)
    if check and res.returncode != 0:
        raise RuntimeError(f"Command failed ({res.returncode}): {cmd}\nOutput: {res.stdout}\nError: {res.stderr}")
    return res

def wait_for_port(port, timeout=15):
    start = time.time()
    while time.time() - start < timeout:
        try:
            with socket.create_connection(("127.0.0.1", port), timeout=1):
                return True
        except (ConnectionRefusedError, OSError):
            time.sleep(0.3)
    return False

def setup_test_db():
    print("--- [SETUP] Provisioning temporary test database and seeding user bob ---")
    run_cmd(f"pkill -f 'mysqld.*{TEST_PORT}' 2>/dev/null || true", check=False, host=True)
    run_cmd("rm -rf /tmp/slushie_test_db_dir /tmp/slushie_test_db.sock", host=True)
    time.sleep(1)

    # Initialize datadir
    run_cmd(f"/opt/lampp/bin/mysql_install_db --no-defaults --user=$(whoami) --datadir={TEST_DB_DIR}", host=True)

    # Start mysqld daemon in background on port 3307
    mysqld_cmd = (
        f"/opt/lampp/sbin/mysqld --no-defaults --user=$(whoami) --datadir={TEST_DB_DIR} "
        f"--port={TEST_PORT} --socket={TEST_SOCKET} --bind-address=127.0.0.1"
    )
    subprocess.Popen(["flatpak-spawn", "--host", "bash", "-c", mysqld_cmd])

    if not wait_for_port(TEST_PORT, timeout=20):
        raise RuntimeError("Failed to start test MySQL daemon on port 3307")
    print(f"MariaDB test server running on port {TEST_PORT}")

    # Provision user and database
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

    # Import schema
    schema_sql_path = REPO_DIR / "db" / "schema.sql"
    run_cmd(f"/opt/lampp/bin/mysql -u slushie_test -ptestpass --socket={TEST_SOCKET} slushie_test_db < '{schema_sql_path}'", host=True)

    # Write temporary config.php
    config_content = """<?php
define('DB_HOST', '127.0.0.1');
define('DB_PORT', 3307);
define('DB_NAME', 'slushie_test_db');
define('DB_USER', 'slushie_test');
define('DB_PASS', 'testpass');
"""
    CONFIG_FILE.write_text(config_content)
    print("Wrote temporary config.php.")

    # Run seed-all.php to provision test accounts and subscriptions
    seed_all_path = REPO_DIR / "db" / "seed-all.php"
    run_cmd(f"php '{seed_all_path}'", host=True)
    print("Seeded test account bob and subscriptions successfully.")

def teardown_test_db(php_proc):
    print("\n--- [TEARDOWN] Cleaning up test environment and removing test database ---")
    if php_proc:
        php_proc.terminate()
        try:
            php_proc.wait(timeout=3)
        except Exception:
            php_proc.kill()
        print("Stopped PHP built-in server.")

    # Kill chrome
    run_cmd("killall -9 google-chrome 2>/dev/null || true; pkill -9 -f 'google-chrome' 2>/dev/null || true", check=False, host=True)
    run_cmd("rm -rf /tmp/chrome_test_profile", check=False, host=True)

    # Kill test mysqld
    run_cmd(f"pkill -f 'mysqld.*{TEST_PORT}' 2>/dev/null || true", check=False, host=True)
    time.sleep(1)

    # Delete test database files completely
    if TEST_DB_DIR.exists():
        run_cmd(f"rm -rf {TEST_DB_DIR}", check=False, host=True)
        print("Deleted temporary test database files.")

    if Path(TEST_SOCKET).exists():
        run_cmd(f"rm -f {TEST_SOCKET}", check=False, host=True)

    if CONFIG_FILE.exists():
        CONFIG_FILE.unlink()
        print("Removed temporary config.php.")
    print("Teardown complete.")

def execute_all_tests():
    php_proc = None
    try:
        setup_test_db()

        # Start PHP web server with router.php and fixed current date
        print(f"Starting PHP web server on {BASE_URL}...")
        env = os.environ.copy()
        env["SLUSHIE_CURRENT_DATE"] = "2026-09-28"
        php_proc = subprocess.Popen(
            ["php", "-S", "127.0.0.1:8000", str(REPO_DIR / "router.php")],
            cwd=str(REPO_DIR),
            env=env,
            stdout=subprocess.PIPE,
            stderr=subprocess.PIPE,
        )
        if not wait_for_port(8000, timeout=10):
            raise RuntimeError("Failed to start PHP web server on port 8000")
        print("PHP web server is ready.")

        # Start Google Chrome CDP on host
        print("Launching headless Google Chrome...")
        run_cmd("killall -9 google-chrome 2>/dev/null || true; pkill -9 -f 'google-chrome' 2>/dev/null || true; rm -rf /tmp/chrome_test_profile", check=False, host=True)
        time.sleep(1)
        chrome_cmd = (
            "/usr/bin/google-chrome --headless=new --remote-debugging-port=9222 "
            "--user-data-dir=/tmp/chrome_test_profile --no-first-run --no-default-browser-check "
            "--disable-gpu about:blank"
        )
        subprocess.Popen(["flatpak-spawn", "--host", "bash", "-c", chrome_cmd])
        if not wait_for_port(9222, timeout=10):
            raise RuntimeError("Failed to start Google Chrome CDP on port 9222")
        print("Google Chrome CDP is ready.")

        with sync_playwright() as p:
            browser = p.chromium.connect_over_cdp(CDP_URL)
            context = browser.contexts[0]
            page = context.new_page()

            # Helper for desktop login and nav
            def login_desktop():
                page.set_viewport_size({"width": 1440, "height": 900})
                page.goto(f"{BASE_URL}/frontend/login.php")
                page.wait_for_selector("#login-form")
                page.fill("#username", "bob")
                page.fill("#password", "secretpassword")
                page.click('button[type="submit"]')
                page.wait_for_url("**/overview.php*")
                # Navigate via visible subscriptions link
                page.click('a[href="subscriptions.php"]:visible')
                page.wait_for_url("**/subscriptions.php*")

            # Helper for mobile login and nav
            def login_mobile():
                page.set_viewport_size({"width": 375, "height": 812})
                page.goto(f"{BASE_URL}/frontend/login.php")
                page.wait_for_selector("#login-form")
                page.fill("#username", "bob")
                page.fill("#password", "secretpassword")
                page.click('button[type="submit"]')
                page.wait_for_url("**/overview.php*")
                # Open hamburger menu (menu-toggle) and click visible Subscriptions link
                page.wait_for_selector("#menu-toggle")
                page.click("#menu-toggle")
                page.wait_for_timeout(400)
                page.click('a[href="subscriptions.php"]:visible')
                page.wait_for_url("**/subscriptions.php*")

            print("\n================== EXECUTING TEST 1 ==================")
            print("Test 1: Verify Subscription Total Spend Displayed - Desktop")
            login_desktop()
            # Select Netflix row to view details
            page.click('#subscriptions-tbody tr.sub-row:has-text("Netflix")')
            page.wait_for_selector("#subscription-details-card:not([hidden])")

            # Verify row 3 "Total Spent"
            total_spent_row = page.locator("#details-row-total-spent")
            assert total_spent_row.is_visible(), "Total Spent row is not visible"

            label_text = total_spent_row.locator(".details-label").text_content().strip()
            assert label_text == "Total Spent", f"Expected 'Total Spent', got '{label_text}'"

            amount_text = total_spent_row.locator("#details-total-spent-value").text_content().strip()
            months_text = total_spent_row.locator("#details-months-active-value").text_content().strip()
            print(f"Total Spent displayed: '{amount_text}', Months active: '{months_text}'")

            # Cumulative amount must be $47.97 (3 cycles * $15.99)
            assert amount_text == "$47.97", f"Expected '$47.97', got '{amount_text}'"
            assert "3 month" in months_text, f"Expected 3 months in '{months_text}'"
            print(" -> PASS: Test 1 passed (Desktop Total Spend Displayed correctly)")

            print("\n================== EXECUTING TEST 2 ==================")
            print("Test 2: Verify Subscription Total Spend Updates After Editing Cost - Desktop")
            # Currently viewing Netflix details from Test 1
            old_spent = page.locator("#details-total-spent-value").text_content().strip()
            old_months = page.locator("#details-months-active-value").text_content().strip()
            print(f"Original Netflix spend: {old_spent}, months: {old_months}")

            # Select Modify option
            page.click("#btn-modify-subscription")
            page.wait_for_selector("#modify-modal:not([hidden])")

            # Change subscription cost to 20.00
            page.fill("#modify-cost", "20.00")
            page.click("#btn-save-modify")

            # Verify returned to subscription details
            page.wait_for_selector("#modify-modal", state="hidden")
            page.wait_for_selector("#subscription-details-card", state="visible")

            # Verify updated spend: 3 cycles * $20.00 = $60.00
            new_spent = page.locator("#details-total-spent-value").text_content().strip()
            new_months = page.locator("#details-months-active-value").text_content().strip()
            print(f"Updated Netflix spend: {new_spent}, months: {new_months}")
            assert new_spent == "$60.00", f"Expected '$60.00', got '{new_spent}'"
            assert new_months == old_months, f"Expected months '{old_months}' to be unchanged, got '{new_months}'"
            print(" -> PASS: Test 2 passed (Cost edit immediately recalculated total spent)")

            print("\n================== EXECUTING TEST 3 ==================")
            print("Test 3: Verify New Subscription Appears in List After Adding - Desktop")
            # Close details or click Add Subscription
            page.click("#btn-add-subscription")
            page.wait_for_selector("#add-modal:not([hidden])")

            page.fill("#add-name", "Hulu Plus")
            page.fill("#add-cost", "14.99")
            page.select_option("#add-frequency", "monthly")
            page.fill("#add-start-date", "2026-09-28")
            page.click("#btn-save-add")

            # Verify returned to subscription list
            page.wait_for_selector("#add-modal", state="hidden")
            page.wait_for_selector('#subscriptions-tbody tr.sub-row:has-text("Hulu Plus")', state="visible")

            new_sub_row = page.locator('#subscriptions-tbody tr.sub-row:has-text("Hulu Plus")')
            assert new_sub_row.is_visible(), "New subscription 'Hulu Plus' does not appear in list"
            assert "$14.99" in new_sub_row.text_content(), "Cost $14.99 not in list row"
            print(" -> PASS: New subscription appears in list")

            # Select new subscription to view details
            new_sub_row.click()
            page.wait_for_selector("#subscription-details-card:not([hidden])")

            new_total_spent = page.locator("#details-total-spent-value").text_content().strip()
            new_months_active = page.locator("#details-months-active-value").text_content().strip()
            print(f"Hulu Plus total spent: {new_total_spent}, months active: {new_months_active}")

            # Months active is 0 for newly created subscription
            assert "0 month" in new_months_active, f"Expected 0 months active, got '{new_months_active}'"
            assert new_total_spent == "$14.99", f"Expected '$14.99' for 1 cycle charged, got '{new_total_spent}'"
            print(" -> PASS: Test 3 passed (New subscription details and 0 months verified)")

            print("\n================== EXECUTING TEST 4 ==================")
            print("Test 4: Verify Subscription Total Spend Displayed - Mobile")
            login_mobile()

            # Select Amazon Prime on mobile
            page.click('#subscriptions-tbody tr.sub-row:has-text("Amazon Prime")')
            page.wait_for_selector("#subscription-details-card:not([hidden])")

            total_spent_row_m = page.locator("#details-row-total-spent")
            assert total_spent_row_m.is_visible(), "Total Spent row not visible on mobile"

            label_m = total_spent_row_m.locator(".details-label").text_content().strip()
            amount_m = total_spent_row_m.locator("#details-total-spent-value").text_content().strip()
            months_m = total_spent_row_m.locator("#details-months-active-value").text_content().strip()
            print(f"Mobile Amazon Prime spend: {amount_m}, months: {months_m}")

            assert label_m == "Total Spent", f"Expected 'Total Spent', got '{label_m}'"
            assert amount_m == "$139.00", f"Expected '$139.00', got '{amount_m}'"
            assert "11 month" in months_m, f"Expected 11 months, got '{months_m}'"

            # Verify no clipping / no horizontal page scrolling on mobile
            scroll_width = page.evaluate("() => document.documentElement.scrollWidth")
            client_width = page.evaluate("() => document.documentElement.clientWidth")
            assert scroll_width <= client_width, f"Horizontal scroll detected on mobile: {scroll_width} > {client_width}"

            # Verify text element bounding box fits inside viewport width 375
            box = total_spent_row_m.bounding_box()
            assert box["x"] >= 0 and (box["x"] + box["width"]) <= 375, f"Element exceeds screen width: {box}"
            print(" -> PASS: Test 4 passed (Mobile Total Spend displayed with no cutoffs)")

            print("\n================== EXECUTING TEST 5 ==================")
            print("Test 5: Verify Subscription Total Spend Updates After Editing Cost - Mobile")
            # Amazon Prime is currently selected
            old_spent_m = page.locator("#details-total-spent-value").text_content().strip()
            old_months_m = page.locator("#details-months-active-value").text_content().strip()

            page.click("#btn-modify-subscription")
            page.wait_for_selector("#modify-modal:not([hidden])")

            # Change Amazon Prime cost to 149.00
            page.fill("#modify-cost", "149.00")
            page.click("#btn-save-modify")

            page.wait_for_selector("#modify-modal", state="hidden")
            page.wait_for_selector("#subscription-details-card", state="visible")

            new_spent_m = page.locator("#details-total-spent-value").text_content().strip()
            new_months_m = page.locator("#details-months-active-value").text_content().strip()
            print(f"Updated Amazon Prime spend on mobile: {new_spent_m}, months: {new_months_m}")

            assert new_spent_m == "$149.00", f"Expected '$149.00', got '{new_spent_m}'"
            assert new_months_m == old_months_m, f"Expected months unchanged, got '{new_months_m}'"
            print(" -> PASS: Test 5 passed (Mobile cost edit recalculated total spend)")

            print("\n================== EXECUTING TEST 6 ==================")
            print("Test 6: Verify New Subscription Appears in List After Adding - Mobile")
            page.click("#btn-close-details")
            page.wait_for_selector("#btn-add-subscription", state="visible")

            page.click("#btn-add-subscription")
            page.wait_for_selector("#add-modal", state="visible")

            page.fill("#add-name", "Gym Mobile")
            page.fill("#add-cost", "30.00")
            page.select_option("#add-frequency", "monthly")
            page.fill("#add-start-date", "2026-09-28")
            page.click("#btn-save-add")

            page.wait_for_selector("#add-modal", state="hidden")
            page.wait_for_selector('#subscriptions-tbody tr.sub-row:has-text("Gym Mobile")', state="visible")

            gym_row = page.locator('#subscriptions-tbody tr.sub-row:has-text("Gym Mobile")')
            assert gym_row.is_visible(), "Gym Mobile not visible in list"

            gym_row.click()
            page.wait_for_selector("#subscription-details-card:not([hidden])")

            gym_spent = page.locator("#details-total-spent-value").text_content().strip()
            gym_months = page.locator("#details-months-active-value").text_content().strip()
            print(f"Gym Mobile total spent: {gym_spent}, months: {gym_months}")

            assert "0 month" in gym_months, f"Expected 0 months active, got '{gym_months}'"
            assert gym_spent == "$30.00", f"Expected '$30.00', got '{gym_spent}'"

            # Check no horizontal scrolling / no clipping
            scroll_w = page.evaluate("() => document.documentElement.scrollWidth")
            client_w = page.evaluate("() => document.documentElement.clientWidth")
            assert scroll_w <= client_w, f"Horizontal scroll detected on mobile: {scroll_w} > {client_w}"
            print(" -> PASS: Test 6 passed (Mobile new subscription added and verified)")

            print("\n=======================================================")
            print("ALL 6 USER JOURNEY TESTS COMPLETED SUCCESSFULLY!")
            print("=======================================================\n")

    finally:
        teardown_test_db(php_proc)

if __name__ == "__main__":
    execute_all_tests()

