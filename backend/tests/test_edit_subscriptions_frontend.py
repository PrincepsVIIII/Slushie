#!/usr/bin/env python3
"""
Automated E2E UI Test Suite for 'Edit Subscriptions' Frontend Functionality.

Test Cases:
- Test 1 - Verify Subscription Updates After Editing (Desktop)
- Test 2 - Verify Subscription Updates After Editing (Mobile viewport 375px)
- Test 3 - Verifies A Subscription Edit Can Be Cancelled
- Test 4 - Verifies A Subscription Edit Doesn't Modify Other Accounts

Simulates user journeys using Playwright and Google Chrome.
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
TEST_DB_DIR = Path("/tmp/slushie_edit_sub_frontend_test_db_dir")
TEST_SOCKET = "/tmp/slushie_edit_sub_frontend_test_db.sock"
TEST_PORT = 3307
HTTP_PORT = 8000
BASE_URL = f"http://127.0.0.1:{HTTP_PORT}"
CHROME_PATH = "/opt/google/chrome/chrome"
CONFIG_FILE = REPO_DIR / "config.php"

HAS_FLATPAK = shutil.which("flatpak-spawn") is not None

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
    # Stop any previous mysqld instance on port 3307
    run_cmd(f"pkill -9 -f 'mysqld.*{TEST_PORT}' 2>/dev/null || true", check=False, host=True)
    run_cmd(f"rm -rf {TEST_DB_DIR} {TEST_SOCKET}", check=False, host=True)
    time.sleep(1)

    # Initialize datadir
    print(f"Initializing MySQL data directory at {TEST_DB_DIR}...")
    run_cmd(f"/opt/lampp/bin/mysql_install_db --no-defaults --user=$(whoami) --datadir={TEST_DB_DIR}", host=True)

    # Launch mysqld on isolated port 3307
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
    print("Created database slushie_test_db and user slushie_test.")

    # Write temporary config.php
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
    # Stop PHP server
    if php_proc:
        try:
            php_proc.terminate()
            php_proc.wait(timeout=3)
        except Exception:
            php_proc.kill()
        print("Stopped PHP built-in test server.")

    # Clean shutdown of mysqld
    try:
        run_cmd(f"/opt/lampp/bin/mysqladmin -u $(whoami) --socket={TEST_SOCKET} shutdown 2>/dev/null || true", check=False, host=True)
        time.sleep(1)
    except Exception:
        pass

    run_cmd(f"pkill -9 -f 'mysqld.*{TEST_PORT}' 2>/dev/null || true", check=False, host=True)

    # Delete temporary test database directory and socket completely
    if TEST_DB_DIR.exists():
        run_cmd(f"rm -rf {TEST_DB_DIR}", check=False, host=True)
        print(f"Completely removed temporary test database files at {TEST_DB_DIR}.")

    if Path(TEST_SOCKET).exists():
        run_cmd(f"rm -f {TEST_SOCKET}", check=False, host=True)
        print("Removed temporary database socket.")

    # Delete temporary config.php
    if CONFIG_FILE.exists():
        CONFIG_FILE.unlink()
        print("Removed temporary config.php.")

    print("Teardown completed successfully.")

def seed_database(page):
    """Performs the SUDO-dbseed login to reset/seed test fixtures."""
    page.goto(f"{BASE_URL}/frontend/login.php")
    page.wait_for_selector("#login-form")
    page.fill("#username", "SUDO-dbseed")
    page.fill("#password", "TeamSlushie!")
    page.click('button[type="submit"]')
    page.wait_for_selector("#form-message:not([hidden])")
    msg_text = page.locator("#form-message").inner_text()
    assert "Database seeded successfully" in msg_text or "seeded" in msg_text.lower(), f"Unexpected seed response: {msg_text}"

def login(page, username, password):
    """Logs into the Slushie app with the provided credentials."""
    page.goto(f"{BASE_URL}/frontend/login.php")
    page.wait_for_selector("#login-form")
    page.fill("#username", username)
    page.fill("#password", password)
    page.click('button[type="submit"]')
    page.wait_for_url(re.compile(r".*overview\.php.*"), timeout=5000)

def logout(page):
    """Logs out of the Slushie app using the sidebar Logout button."""
    logout_btn = page.locator('#sidebar form button[type="submit"], button:has-text("Log out")').first
    logout_btn.wait_for(state="visible", timeout=5000)
    logout_btn.click()
    page.wait_for_url(re.compile(r".*frontend/login\.php.*"), timeout=5000)

def parse_money(text):
    """Extracts float value from a currency string like $12.34."""
    m = re.search(r"\$([0-9]+\.[0-9]{2})", text)
    if m:
        return float(m.group(1))
    raise ValueError(f"Could not parse money from '{text}'")

def parse_months(text):
    """Extracts integer number of months from text like 'Active for 3 months'."""
    m = re.search(r"(\d+)\s+month", text)
    if m:
        return int(m.group(1))
    raise ValueError(f"Could not parse months from '{text}'")

def run_test_1(browser):
    """
    Test 1 - Verify Subscription Updates After Editing
    Desktop viewport.
    """
    print("\n--- Running Test 1: Verify Subscription Updates After Editing ---")
    context = browser.new_context(viewport={"width": 1280, "height": 800})
    page = context.new_page()

    try:
        # Step 1: Login with SUDO-dbseed
        seed_database(page)

        # Step 2: Login with bob
        login(page, "bob", "secretpassword")

        # Step 3: Select "Subscriptions" from the sidebar
        subscriptions_nav = page.locator('#sidebar a[href="subscriptions.php"], a:has-text("Subscriptions")').first
        subscriptions_nav.click()
        page.wait_for_url(re.compile(r".*subscriptions\.php.*"), timeout=5000)

        # Step 4: Select an existing subscription to view its details (Netflix)
        row = page.locator('tr.sub-row:has-text("Netflix")').first
        row.wait_for(state="visible", timeout=5000)
        row.click()

        # Step 5: Note displayed total amount spent and number of months active
        details_card = page.locator("#subscription-details-card")
        expect(details_card).to_be_visible()

        orig_spent_text = page.locator("#details-total-spent-value").inner_text()
        orig_months_text = page.locator("#details-months-active-value").inner_text()
        orig_cost_text = page.locator("#details-cost-value").inner_text()

        orig_spent = parse_money(orig_spent_text)
        orig_months = parse_months(orig_months_text)
        orig_cost = parse_money(orig_cost_text)

        cycles = round(orig_spent / orig_cost) if orig_cost > 0 else orig_months
        print(f"Noted: Cost=${orig_cost:.2f}, Total=${orig_spent:.2f}, Months={orig_months}, Billing cycles={cycles}")

        # Step 6: Select Modify option
        page.click("#btn-modify-subscription")
        modify_modal = page.locator("#modify-modal")
        expect(modify_modal).to_be_visible()

        # Step 7: Change subscription cost to a new value
        new_cost = 20.00
        page.fill("#modify-cost", f"{new_cost:.2f}")

        # Step 8: Select "Save"
        page.click("#btn-save-modify")

        # Step 9: Verify returned to subscription details (modal hidden, details visible)
        expect(modify_modal).to_be_hidden()
        expect(details_card).to_be_visible()

        # Step 10: Verify total amount spent has recalculated using new cost
        expected_total = round(new_cost * cycles, 2)
        expect(page.locator("#details-total-spent-value")).to_have_text(f"${expected_total:.2f}")
        new_spent_text = page.locator("#details-total-spent-value").inner_text()
        new_spent = parse_money(new_spent_text)
        print(f"Updated Total Spent: ${new_spent:.2f} (Expected: ${expected_total:.2f})")

        # Step 11: Verify number of months active is unchanged
        expect(page.locator("#details-months-active-value")).to_have_text(orig_months_text)
        new_months_text = page.locator("#details-months-active-value").inner_text()
        new_months = parse_months(new_months_text)
        print(f"Updated Months Active: {new_months} (Original: {orig_months})")
        assert new_months == orig_months, f"Months active changed from {orig_months} to {new_months}"

        print("PASSED: Test 1 - Verify Subscription Updates After Editing")
        return True
    finally:
        context.close()

def run_test_2(browser):
    """
    Test 2 - Verify Subscription Updates After Editing (Mobile)
    Mobile viewport (375px width).
    """
    print("\n--- Running Test 2: Verify Subscription Updates After Editing (Mobile) ---")
    context = browser.new_context(viewport={"width": 375, "height": 667})
    page = context.new_page()

    try:
        # Step 1: Login with SUDO-dbseed
        seed_database(page)

        # Step 2: Login with bob
        login(page, "bob", "secretpassword")

        # Step 3: Select Three Dashes in Top Left to drop down menu
        menu_toggle = page.locator("#menu-toggle").first
        menu_toggle.wait_for(state="visible", timeout=5000)
        menu_toggle.click()

        # Step 4: Select "Subscriptions"
        subs_link = page.locator('dialog#mobile-menu a[href="subscriptions.php"], #sidebar a[href="subscriptions.php"], a:has-text("Subscriptions")').first
        subs_link.wait_for(state="visible", timeout=5000)
        subs_link.click()
        page.wait_for_url(re.compile(r".*subscriptions\.php.*"), timeout=5000)

        # Step 5: Select an existing subscription to view its details (Spotify)
        row = page.locator('tr.sub-row:has-text("Spotify")').first
        row.wait_for(state="visible", timeout=5000)
        row.click()

        # Step 6: Note displayed total amount spent and number of months active
        details_card = page.locator("#subscription-details-card")
        expect(details_card).to_be_visible()

        orig_spent_text = page.locator("#details-total-spent-value").inner_text()
        orig_months_text = page.locator("#details-months-active-value").inner_text()
        orig_cost_text = page.locator("#details-cost-value").inner_text()

        orig_spent = parse_money(orig_spent_text)
        orig_months = parse_months(orig_months_text)
        orig_cost = parse_money(orig_cost_text)

        cycles = round(orig_spent / orig_cost) if orig_cost > 0 else orig_months
        print(f"Noted: Cost=${orig_cost:.2f}, Total=${orig_spent:.2f}, Months={orig_months}, Billing cycles={cycles}")

        # Step 7: Select Modify option
        page.click("#btn-modify-subscription")
        modify_modal = page.locator("#modify-modal")
        expect(modify_modal).to_be_visible()

        # Step 8: Change subscription cost to new value
        new_cost = 14.99
        page.fill("#modify-cost", f"{new_cost:.2f}")

        # Step 9: Select "Save"
        page.click("#btn-save-modify")

        # Step 10: Verify returned to subscription details
        expect(modify_modal).to_be_hidden()
        expect(details_card).to_be_visible()

        # Step 11: Verify total amount spent has recalculated using new cost
        expected_total = round(new_cost * cycles, 2)
        expect(page.locator("#details-total-spent-value")).to_have_text(f"${expected_total:.2f}")
        new_spent_text = page.locator("#details-total-spent-value").inner_text()
        new_spent = parse_money(new_spent_text)
        print(f"Updated Total Spent: ${new_spent:.2f} (Expected: ${expected_total:.2f})")

        # Step 12: Verify number of months active is unchanged
        expect(page.locator("#details-months-active-value")).to_have_text(orig_months_text)
        new_months_text = page.locator("#details-months-active-value").inner_text()
        new_months = parse_months(new_months_text)
        print(f"Updated Months Active: {new_months} (Original: {orig_months})")
        assert new_months == orig_months, f"Months active changed from {orig_months} to {new_months}"

        print("PASSED: Test 2 - Verify Subscription Updates After Editing (Mobile)")
        return True
    finally:
        context.close()

def run_test_3(browser):
    """
    Test 3 - Verifies A Subscription Edit Can Be Cancelled
    Desktop viewport.
    """
    print("\n--- Running Test 3: Verifies A Subscription Edit Can Be Cancelled ---")
    context = browser.new_context(viewport={"width": 1280, "height": 800})
    page = context.new_page()

    try:
        # Step 1: Login with SUDO-dbseed
        seed_database(page)

        # Step 2: Login with bob
        login(page, "bob", "secretpassword")

        # Step 3: Select "Subscriptions" from the sidebar
        subscriptions_nav = page.locator('#sidebar a[href="subscriptions.php"], a:has-text("Subscriptions")').first
        subscriptions_nav.click()
        page.wait_for_url(re.compile(r".*subscriptions\.php.*"), timeout=5000)

        # Step 4: Click on an existing subscription row ("Netflix") to view details
        row = page.locator('tr.sub-row:has-text("Netflix")').first
        row.wait_for(state="visible", timeout=5000)
        row.click()

        # Step 5: Note original cost, total amount spent, and number of months active
        details_card = page.locator("#subscription-details-card")
        expect(details_card).to_be_visible()

        orig_cost_text = page.locator("#details-cost-value").inner_text()
        orig_spent_text = page.locator("#details-total-spent-value").inner_text()
        orig_months_text = page.locator("#details-months-active-value").inner_text()

        print(f"Original Netflix details: Cost='{orig_cost_text}', Total='{orig_spent_text}', Months='{orig_months_text}'")

        # Step 6: Select Modify option
        page.click("#btn-modify-subscription")
        modify_modal = page.locator("#modify-modal")
        expect(modify_modal).to_be_visible()

        # Step 7: Change subscription cost to new value
        page.fill("#modify-cost", "99.99")

        # Step 8: Select "Cancel"
        page.click("#btn-cancel-modify")

        # Step 9: Verify Modify modal closes and you remain on subscription details view
        expect(modify_modal).to_be_hidden()
        expect(details_card).to_be_visible()

        # Step 10: Verify cost, total spent, and months active remain exactly unchanged
        cur_cost_text = page.locator("#details-cost-value").inner_text()
        cur_spent_text = page.locator("#details-total-spent-value").inner_text()
        cur_months_text = page.locator("#details-months-active-value").inner_text()

        assert cur_cost_text == orig_cost_text, f"Cost changed! Was '{orig_cost_text}', now '{cur_cost_text}'"
        assert cur_spent_text == orig_spent_text, f"Total spent changed! Was '{orig_spent_text}', now '{cur_spent_text}'"
        assert cur_months_text == orig_months_text, f"Months active changed! Was '{orig_months_text}', now '{cur_months_text}'"

        # Step 11: Select "Back to List" and verify table still displays original cost
        page.click("#btn-close-details")
        expect(details_card).to_be_hidden()

        netflix_row = page.locator('tr.sub-row:has-text("Netflix")').first
        expect(netflix_row).to_be_visible()
        amount_in_table = netflix_row.locator(".sub-amount").inner_text()
        orig_cost_val = parse_money(orig_cost_text)
        table_cost_val = parse_money(amount_in_table)
        print(f"Table cost for Netflix: {amount_in_table} (Original: ${orig_cost_val:.2f})")
        assert table_cost_val == orig_cost_val, f"Table cost {table_cost_val} does not match original {orig_cost_val}"

        print("PASSED: Test 3 - Verifies A Subscription Edit Can Be Cancelled")
        return True
    finally:
        context.close()

def run_test_4(browser):
    """
    Test 4 - Verifies A Subscription Edit Doesn't Modify Other Accounts
    Desktop viewport.
    """
    print("\n--- Running Test 4: Verifies A Subscription Edit Doesn't Modify Other Accounts ---")
    context = browser.new_context(viewport={"width": 1280, "height": 800})
    page = context.new_page()

    try:
        # Step 1: Login with SUDO-dbseed
        seed_database(page)

        # Step 2: Login with other5@slushie.com
        login(page, "other5@slushie.com", "OtherTeamSlushie!")

        # Step 3: Select "Subscriptions" from the sidebar
        subscriptions_nav = page.locator('#sidebar a[href="subscriptions.php"], a:has-text("Subscriptions")').first
        subscriptions_nav.click()
        page.wait_for_url(re.compile(r".*subscriptions\.php.*"), timeout=5000)

        # Step 4: Click on existing subscription "Hulu" ($7.99, Monthly) to view details and note cost & total spent
        hulu_row = page.locator('tr.sub-row:has-text("Hulu")').first
        hulu_row.wait_for(state="visible", timeout=5000)
        hulu_row.click()

        details_card = page.locator("#subscription-details-card")
        expect(details_card).to_be_visible()

        hulu_cost_text = page.locator("#details-cost-value").inner_text()
        hulu_spent_text = page.locator("#details-total-spent-value").inner_text()
        hulu_cost = parse_money(hulu_cost_text)
        hulu_spent = parse_money(hulu_spent_text)
        print(f"Noted other5's Hulu: Cost=${hulu_cost:.2f}, Total Spent=${hulu_spent:.2f}")
        assert abs(hulu_cost - 7.99) < 0.01, f"Expected Hulu cost $7.99, got ${hulu_cost:.2f}"

        # Step 5: Select "Log out" from sidebar
        logout(page)

        # Step 6: Login with bob
        login(page, "bob", "secretpassword")

        # Step 7: Select "Subscriptions" from sidebar
        subscriptions_nav = page.locator('#sidebar a[href="subscriptions.php"], a:has-text("Subscriptions")').first
        subscriptions_nav.click()
        page.wait_for_url(re.compile(r".*subscriptions\.php.*"), timeout=5000)

        # Step 8: Click on existing subscription ("Spotify") to view details
        spotify_row = page.locator('tr.sub-row:has-text("Spotify")').first
        spotify_row.wait_for(state="visible", timeout=5000)
        spotify_row.click()
        expect(details_card).to_be_visible()

        bob_spotify_orig_spent = parse_money(page.locator("#details-total-spent-value").inner_text())
        bob_spotify_orig_cost = parse_money(page.locator("#details-cost-value").inner_text())
        bob_cycles = round(bob_spotify_orig_spent / bob_spotify_orig_cost)

        # Step 9: Select Modify option
        page.click("#btn-modify-subscription")
        modify_modal = page.locator("#modify-modal")
        expect(modify_modal).to_be_visible()

        # Step 10: Change subscription cost to new value (e.g. $12.99)
        new_spotify_cost = 12.99
        page.fill("#modify-cost", f"{new_spotify_cost:.2f}")

        # Step 11: Select "Save"
        page.click("#btn-save-modify")
        expect(modify_modal).to_be_hidden()
        expect(details_card).to_be_visible()

        # Step 12: Verify total amount spent for Spotify updates under bob's account
        expected_bob_spent = round(new_spotify_cost * bob_cycles, 2)
        expect(page.locator("#details-total-spent-value")).to_have_text(f"${expected_bob_spent:.2f}")
        updated_bob_spent = parse_money(page.locator("#details-total-spent-value").inner_text())
        print(f"Bob's Spotify updated total spent: ${updated_bob_spent:.2f} (Expected: ${expected_bob_spent:.2f})")

        # Step 13: Select "Log out" from sidebar
        logout(page)

        # Step 14: Login with other5@slushie.com
        login(page, "other5@slushie.com", "OtherTeamSlushie!")

        # Step 15: Select "Subscriptions" from sidebar
        subscriptions_nav = page.locator('#sidebar a[href="subscriptions.php"], a:has-text("Subscriptions")').first
        subscriptions_nav.click()
        page.wait_for_url(re.compile(r".*subscriptions\.php.*"), timeout=5000)

        # Step 16: Click on "Hulu" to view details
        hulu_row = page.locator('tr.sub-row:has-text("Hulu")').first
        hulu_row.wait_for(state="visible", timeout=5000)
        hulu_row.click()
        expect(details_card).to_be_visible()

        # Step 17: Verify other5's subscription details remain unchanged with original cost of $7.99 and original total spent
        cur_hulu_cost = parse_money(page.locator("#details-cost-value").inner_text())
        cur_hulu_spent = parse_money(page.locator("#details-total-spent-value").inner_text())
        print(f"other5 Hulu current: Cost=${cur_hulu_cost:.2f}, Total Spent=${cur_hulu_spent:.2f}")
        assert abs(cur_hulu_cost - 7.99) < 0.01, f"Hulu cost was modified! Found ${cur_hulu_cost:.2f}"
        assert abs(cur_hulu_spent - hulu_spent) < 0.01, f"Hulu total spent changed! Was ${hulu_spent:.2f}, now ${cur_hulu_spent:.2f}"

        print("PASSED: Test 4 - Verifies A Subscription Edit Doesn't Modify Other Accounts")
        return True
    finally:
        context.close()

def main():
    print("=" * 80)
    print("Starting Slushie Frontend UI E2E Tests for Edit Subscriptions")
    print("=" * 80)

    php_proc = None
    results = {}
    try:
        setup_test_db()

        # Start PHP web server with router.php and fixed current date
        print(f"\nStarting PHP built-in web server on {BASE_URL}...")
        env = os.environ.copy()
        env["SLUSHIE_CURRENT_DATE"] = "2026-09-28"
        php_proc = subprocess.Popen(
            ["php", "-S", f"127.0.0.1:{HTTP_PORT}", str(REPO_DIR / "router.php")],
            cwd=str(REPO_DIR),
            env=env,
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
            try:
                results["Test 1 (Verify Subscription Updates After Editing)"] = run_test_1(browser)
            except Exception as e:
                print(f"FAILED: Test 1 - {e}")
                results["Test 1 (Verify Subscription Updates After Editing)"] = False

            try:
                results["Test 2 (Verify Subscription Updates After Editing - Mobile)"] = run_test_2(browser)
            except Exception as e:
                print(f"FAILED: Test 2 - {e}")
                results["Test 2 (Verify Subscription Updates After Editing - Mobile)"] = False

            try:
                results["Test 3 (Verifies A Subscription Edit Can Be Cancelled)"] = run_test_3(browser)
            except Exception as e:
                print(f"FAILED: Test 3 - {e}")
                results["Test 3 (Verifies A Subscription Edit Can Be Cancelled)"] = False

            try:
                results["Test 4 (Verifies A Subscription Edit Doesn't Modify Other Accounts)"] = run_test_4(browser)
            except Exception as e:
                print(f"FAILED: Test 4 - {e}")
                results["Test 4 (Verifies A Subscription Edit Doesn't Modify Other Accounts)"] = False

            browser.close()

    finally:
        teardown_test_db(php_proc)

    print("\n" + "=" * 80)
    print("SUMMARY OF TEST RESULTS")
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

