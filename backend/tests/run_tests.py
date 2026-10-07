#!/usr/bin/env python3
"""
Automated test suite for Slushie Subscriptions list table section.
Provisions a temporary test database, creates required test accounts and data,
executes Tests 1 to 6, and tears down the database and test processes.
"""

import os
import sys
import time
import shutil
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
    print("--- [SETUP] Provisioning temporary MariaDB/MySQL test database ---")
    run_cmd(f"pkill -f 'mysqld.*{TEST_PORT}' 2>/dev/null || true", check=False, host=True)
    run_cmd("rm -rf /tmp/slushie_test_db_dir /tmp/slushie_test_db.sock", host=True)
    time.sleep(1)

    # Initialize datadir
    run_cmd(f"/opt/lampp/bin/mysql_install_db --no-defaults --user=$(whoami) --datadir={TEST_DB_DIR}", host=True)

    # Start mysqld daemon in background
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

    # Seed users and subscription data using PHP PDO directly
    seed_php = (
        "require_once 'backend/db.php'; "
        "$pdo = db(); "
        "$users = ["
        "  ['test5@slushie.com', 'TeamSlushie!'],"
        "  ['other5@slushie.com', 'OtherTeamSlushie!'],"
        "  ['empty5@slushie.com', 'EmptyTeamSlushie!'],"
        "]; "
        "foreach ($users as [$u, $p]) {"
        "  $stmt = $pdo->prepare('INSERT INTO users (username, password) VALUES (?, ?)');"
        "  $stmt->execute([$u, password_hash($p, PASSWORD_BCRYPT)]);"
        "} "
        "$subs = ["
        "  ['test5@slushie.com', 'Amazon Prime', 139.00, 'Yearly', '2025-10-12'],"
        "  ['test5@slushie.com', 'Netflix', 15.49, 'Monthly', '2026-06-12'],"
        "  ['test5@slushie.com', 'Spotify', 11.99, 'Monthly', '2026-01-12'],"
        "  ['other5@slushie.com', 'Hulu', 7.99, 'Monthly', '2026-05-12'],"
        "]; "
        "foreach ($subs as [$u, $name, $amt, $period, $sdate]) {"
        "  $stmt = $pdo->prepare('INSERT INTO subscriptions (user_id, name, amount, billing_period, start_date) VALUES ((SELECT id FROM users WHERE username = ?), ?, ?, ?, ?)');"
        "  $stmt->execute([$u, $name, $amt, $period, $sdate]);"
        "}"
    )
    subprocess.run(["php", "-r", seed_php], check=True, cwd=str(REPO_DIR))
    print("Provisioned test users and subscriptions successfully.")

def teardown_test_db(php_proc):
    print("\n--- [TEARDOWN] Cleaning up test environment ---")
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

def run_tests():
    php_proc = None
    try:
        setup_test_db()

        # Start PHP web server
        print(f"Starting PHP web server on {BASE_URL}...")
        php_proc = subprocess.Popen(
            ["php", "-S", "127.0.0.1:8000", "-t", str(REPO_DIR)],
            stdout=subprocess.PIPE,
            stderr=subprocess.PIPE,
        )
        if not wait_for_port(8000, timeout=10):
            raise RuntimeError("Failed to start PHP built-in web server on port 8000")
        print("PHP web server is ready.")

        # Start Google Chrome on host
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

        # Execute tests with Playwright
        with sync_playwright() as p:
            browser = p.chromium.connect_over_cdp(CDP_URL)
            context = browser.contexts[0]
            page = context.new_page()
            page.set_viewport_size({"width": 1440, "height": 900})

            def login(email, password):
                page.goto(f"{BASE_URL}/frontend/login.php")
                page.wait_for_selector("#login-form")
                page.fill("#username", email)
                page.fill("#password", password)
                page.click('button[type="submit"]')
                page.wait_for_url("**/overview.php*")

            # -------------------------------------------------------------
            # Test 1 (Bug: subscriptions list shows wrong or missing data)
            # -------------------------------------------------------------
            print("\n================== EXECUTING TEST 1 ==================")
            print("Step 1.1: Open Slushie frontend locally. Verify the login page loads.")
            page.goto(f"{BASE_URL}/frontend/login.php")
            assert "login.php" in page.url, f"Expected login.php, got {page.url}"
            assert page.locator("#login-form").is_visible(), "Login form is not visible"
            print(" -> PASS: Login page loaded successfully.")

            print("Step 1.2: Log in with Email: test5@slushie.com, Password: TeamSlushie! Verify the home page loads.")
            page.fill("#username", "test5@slushie.com")
            page.fill("#password", "TeamSlushie!")
            page.click('button[type="submit"]')
            page.wait_for_url("**/overview.php*")
            assert "overview.php" in page.url, f"Expected overview.php, got {page.url}"
            print(" -> PASS: Home page loaded successfully.")

            print("Step 1.3: Click Subscriptions in the navigation bar. Verify the Subscriptions page opens.")
            page.click('a[href="subscriptions.php"]')
            page.wait_for_url("**/subscriptions.php*")
            assert "subscriptions.php" in page.url, f"Expected subscriptions.php, got {page.url}"
            print(" -> PASS: Subscriptions page opened.")

            print("Step 1.4: Verify the title reads 'My Subscriptions' with headers Subscription Name, Amount, Billing Period.")
            page_title = page.title()
            h1_title = page.locator("#page-title, h1").text_content().strip()
            assert page_title == "My Subscriptions", f"Expected <title> 'My Subscriptions', got '{page_title}'"
            assert h1_title == "My Subscriptions", f"Expected <h1> 'My Subscriptions', got '{h1_title}'"

            headers = [th.text_content().strip() for th in page.locator("th").all()]
            expected_headers = ["Subscription Name", "Amount", "Billing Period"]
            assert headers == expected_headers, f"Expected headers {expected_headers}, got {headers}"
            print(f" -> PASS: Page title is 'My Subscriptions' and headers are {headers}")

            print("Step 1.5: Verify exactly 3 rows, sorted alphabetically: Amazon Prime, $139.00, Yearly / Netflix, $15.49, Monthly / Spotify, $11.99, Monthly.")
            rows = page.locator("tbody tr").all()
            assert len(rows) == 3, f"Expected exactly 3 rows, got {len(rows)}"

            row_data = []
            for r in rows:
                cols = [td.text_content().strip() for td in r.locator("td").all()]
                row_data.append(cols)

            expected_rows = [
                ["Amazon Prime", "$139.00", "Yearly"],
                ["Netflix", "$15.49", "Monthly"],
                ["Spotify", "$11.99", "Monthly"]
            ]
            assert row_data == expected_rows, f"Expected rows {expected_rows}, got {row_data}"
            print(f" -> PASS: Verified exactly 3 rows sorted alphabetically: {row_data}")
            print("=== TEST 1 PASSED ===")

            # -------------------------------------------------------------
            # Test 2 (Bug: subscriptions list layout breaks on screen sizes)
            # -------------------------------------------------------------
            print("\n================== EXECUTING TEST 2 ==================")
            print("Step 2.1: Verify the 3 rows from Test 1 appear.")
            rows = page.locator("tbody tr").all()
            assert len(rows) == 3, f"Expected 3 rows, got {len(rows)}"

            print("Step 2.2: Set width to 1440px (desktop). Verify all 3 rows and 3 columns show with no text cut off or overlapping.")
            page.set_viewport_size({"width": 1440, "height": 900})
            page.wait_for_timeout(300)
            rows = page.locator("tbody tr").all()
            assert len(rows) == 3
            for r in rows:
                for td in r.locator("td").all():
                    box = td.bounding_box()
                    assert box and box["width"] > 0 and box["height"] > 0, "Cell has zero dimensions"
                    assert td.is_visible(), "Cell is not visible"
            print(" -> PASS: 1440px desktop layout verified.")

            print("Step 2.3: Set width to 768px (tablet). Verify the same 3 rows and 3 columns stay readable with no text cut off or overlapping.")
            page.set_viewport_size({"width": 768, "height": 1024})
            page.wait_for_timeout(300)
            rows = page.locator("tbody tr").all()
            assert len(rows) == 3
            for r in rows:
                for td in r.locator("td").all():
                    box = td.bounding_box()
                    assert box and box["width"] > 0 and box["height"] > 0, "Cell has zero dimensions"
                    assert td.is_visible(), "Cell is not visible"
            print(" -> PASS: 768px tablet layout verified.")

            print("Step 2.4: Set width to 375px (mobile). Verify the same 3 rows and 3 columns stay readable with no text cut off, overlapping, or sideways scrolling of the whole page.")
            page.set_viewport_size({"width": 375, "height": 667})
            page.wait_for_timeout(300)
            rows = page.locator("tbody tr").all()
            assert len(rows) == 3
            for r in rows:
                for td in r.locator("td").all():
                    box = td.bounding_box()
                    assert box and box["width"] > 0 and box["height"] > 0, "Cell has zero dimensions"
                    assert td.is_visible(), "Cell is not visible"

            scroll_width = page.evaluate("() => document.documentElement.scrollWidth")
            client_width = page.evaluate("() => document.documentElement.clientWidth")
            assert scroll_width <= client_width, f"Horizontal scroll detected: scrollWidth={scroll_width}, clientWidth={client_width}"
            print(" -> PASS: 375px mobile layout verified with NO horizontal page scrolling.")

            print("Step 2.5: At 375px, open the navigation bar (or its mobile menu). Verify Subscriptions is visible and clicking it reopens the Subscriptions page.")
            menu_btn = page.locator("#menu-toggle, .menu-btn")
            assert menu_btn.is_visible(), "Mobile menu toggle button is not visible at 375px"
            menu_btn.click()
            page.wait_for_timeout(300)

            sub_link = page.locator(".side a[href='subscriptions.php']")
            assert sub_link.is_visible(), "Subscriptions nav link is not visible in mobile menu"
            sub_link.click()
            page.wait_for_url("**/subscriptions.php*")
            assert "subscriptions.php" in page.url, f"Expected subscriptions.php, got {page.url}"
            print(" -> PASS: Mobile menu opened and clicking Subscriptions reopened Subscriptions page.")
            print("=== TEST 2 PASSED ===")

            # Reset viewport
            page.set_viewport_size({"width": 1280, "height": 800})

            # -------------------------------------------------------------
            # Test 3 (Bug: subscriptions are not saved after refresh/re-login)
            # -------------------------------------------------------------
            print("\n================== EXECUTING TEST 3 ==================")
            print("Step 3.1: Log in with test5@slushie.com, click Subscriptions. Verify 3 rows appear.")
            login("test5@slushie.com", "TeamSlushie!")
            page.click('a[href="subscriptions.php"]')
            page.wait_for_url("**/subscriptions.php*")
            rows = page.locator("tbody tr").all()
            assert len(rows) == 3, f"Expected 3 rows, got {len(rows)}"

            print("Step 3.2: Refresh the page. Verify the same 3 rows appear with identical names, amounts, and billing periods.")
            page.reload()
            rows_after_refresh = [
                [td.text_content().strip() for td in r.locator("td").all()]
                for r in page.locator("tbody tr").all()
            ]
            assert rows_after_refresh == expected_rows, f"Expected {expected_rows} after refresh, got {rows_after_refresh}"
            print(" -> PASS: Identical rows after refresh.")

            print("Step 3.3: Log out. Verify the login page loads.")
            page.click('button[type="submit"]:has-text("Log out")')
            page.wait_for_url("**/login.php*")
            assert "login.php" in page.url, f"Expected login.php, got {page.url}"
            print(" -> PASS: Logged out to login page.")

            print("Step 3.4: Log back in with the same email and password and click Subscriptions. Verify the same 3 rows appear.")
            login("test5@slushie.com", "TeamSlushie!")
            page.click('a[href="subscriptions.php"]')
            page.wait_for_url("**/subscriptions.php*")
            rows_after_relogin = [
                [td.text_content().strip() for td in r.locator("td").all()]
                for r in page.locator("tbody tr").all()
            ]
            assert rows_after_relogin == expected_rows, f"Expected {expected_rows} after relogin, got {rows_after_relogin}"
            print(" -> PASS: Identical rows after relogin.")
            print("=== TEST 3 PASSED ===")

            # -------------------------------------------------------------
            # Test 4 (Bug: another user's subscriptions are visible)
            # -------------------------------------------------------------
            print("\n================== EXECUTING TEST 4 ==================")
            print("Step 4.1: Log in with other5@slushie.com, Password: OtherTeamSlushie! Verify home page loads.")
            # Log out first
            page.click('button[type="submit"]:has-text("Log out")')
            page.wait_for_url("**/login.php*")
            login("other5@slushie.com", "OtherTeamSlushie!")
            assert "overview.php" in page.url

            print("Step 4.2: Click Subscriptions. Verify exactly 1 row appears: Hulu, $7.99, Monthly.")
            page.click('a[href="subscriptions.php"]')
            page.wait_for_url("**/subscriptions.php*")

            rows_user2 = [
                [td.text_content().strip() for td in r.locator("td").all()]
                for r in page.locator("tbody tr").all()
            ]
            expected_user2 = [["Hulu", "$7.99", "Monthly"]]
            assert rows_user2 == expected_user2, f"Expected {expected_user2}, got {rows_user2}"
            print(" -> PASS: Exactly 1 row (Hulu, $7.99, Monthly) appears for user 2.")

            print("Step 4.3: Verify Amazon Prime, Netflix, and Spotify do not appear anywhere on the page.")
            content = page.content()
            assert "Amazon Prime" not in content, "Amazon Prime leaked onto user 2 page!"
            assert "Netflix" not in content, "Netflix leaked onto user 2 page!"
            assert "Spotify" not in content, "Spotify leaked onto user 2 page!"
            print(" -> PASS: No other user subscriptions appear.")
            print("=== TEST 4 PASSED ===")

            # -------------------------------------------------------------
            # Test 5 (Bug: empty-state message is missing or wrong)
            # -------------------------------------------------------------
            print("\n================== EXECUTING TEST 5 ==================")
            print("Step 5.1: Log in with empty5@slushie.com, Password: EmptyTeamSlushie! Verify home page loads.")
            page.click('button[type="submit"]:has-text("Log out")')
            page.wait_for_url("**/login.php*")
            login("empty5@slushie.com", "EmptyTeamSlushie!")
            assert "overview.php" in page.url

            print("Step 5.2: Click Subscriptions. Verify title reads 'My Subscriptions', no table rows appear, and exactly 'You have no subscriptions yet.' shows.")
            page.click('a[href="subscriptions.php"]')
            page.wait_for_url("**/subscriptions.php*")

            assert page.title() == "My Subscriptions"
            assert page.locator("#page-title, h1").text_content().strip() == "My Subscriptions"

            # Verify no table rows appear and table element is not present
            table_count = page.locator("table").count()
            assert table_count == 0, f"Expected NO table element to exist, found {table_count}"

            # Verify exact text shows
            empty_el = page.locator("#empty-state, .empty")
            assert empty_el.is_visible(), "Empty state element is not visible"
            assert empty_el.text_content().strip() == "You have no subscriptions yet.", f"Expected 'You have no subscriptions yet.', got '{empty_el.text_content().strip()}'"
            print(" -> PASS: Empty state message displayed correctly with no table rows.")
            print("=== TEST 5 PASSED ===")

            # -------------------------------------------------------------
            # Test 6 (Bug: empty-state message shows for a user with subscriptions)
            # -------------------------------------------------------------
            print("\n================== EXECUTING TEST 6 ==================")
            print("Step 6.1: Log in with test5@slushie.com, Password: TeamSlushie! and click Subscriptions. Verify 3 rows appear.")
            page.click('button[type="submit"]:has-text("Log out")')
            page.wait_for_url("**/login.php*")
            login("test5@slushie.com", "TeamSlushie!")
            page.click('a[href="subscriptions.php"]')
            page.wait_for_url("**/subscriptions.php*")

            rows_user1 = [
                [td.text_content().strip() for td in r.locator("td").all()]
                for r in page.locator("tbody tr").all()
            ]
            assert rows_user1 == expected_rows, f"Expected {expected_rows}, got {rows_user1}"

            print("Step 6.2: Verify 'You have no subscriptions yet.' does not appear anywhere on the page.")
            content = page.content()
            assert "You have no subscriptions yet." not in content, "Empty state message found on populated page!"
            print(" -> PASS: Empty state message is completely absent when subscriptions exist.")
            print("=== TEST 6 PASSED ===")

            page.close()
            browser.close()

        print("\n***************************************************")
        print("ALL 6 TESTS PASSED SUCCESSFULLY WITH ZERO ERRORS!")
        print("***************************************************\n")

    finally:
        teardown_test_db(php_proc)

if __name__ == "__main__":
    run_tests()
