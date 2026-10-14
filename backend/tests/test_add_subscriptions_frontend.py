#!/usr/bin/env python3
"""
Automated E2E UI Test Suite for 'Add Subscriptions' Frontend Functionality.
Tests:
- Test 1 - Verify New Subscription Appears in List After Adding (Desktop)
- Test 2 - Verify New Subscription Appears in List After Adding (Mobile viewport 375px)
- Test 3 - Verify that adding a new subscription can be successfully cancelled
- Test 4 - Verify that after adding a new subscription, other accounts remains unchanged

Simulates the complete user journeys using Playwright and Google Chrome.
Provisions an isolated temporary test database and seeds required user accounts:
  User 1: bob / secretpassword
  User 2: other5@slushie.com / OtherTeamSlushie! (with Hulu, $7.99, Monthly)
Tears down and completely deletes the temporary database after test execution.
"""

import os
import sys
import time
import socket
import shutil
import subprocess
from pathlib import Path
from playwright.sync_api import sync_playwright

def find_repo_root() -> Path:
    curr = Path(__file__).resolve().parent
    while curr != curr.parent:
        if (curr / "backend").is_dir() and (curr / "db").is_dir():
            return curr
        curr = curr.parent
    return Path(__file__).resolve().parent

REPO_DIR = find_repo_root()
TEST_DB_DIR = Path("/tmp/slushie_add_sub_frontend_test_db_dir")
TEST_SOCKET = "/tmp/slushie_add_sub_frontend_test_db.sock"
TEST_PORT = 3307
HTTP_PORT = 8000
BASE_URL = f"http://127.0.0.1:{HTTP_PORT}"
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

    # Apply schema
    schema_sql_path = REPO_DIR / "db" / "schema.sql"
    run_cmd(f"/opt/lampp/bin/mysql -u slushie_test -ptestpass --socket={TEST_SOCKET} slushie_test_db < '{schema_sql_path}'", host=True)
    print("Imported schema.sql successfully.")

    # Write temporary config.php
    config_content = """<?php
define('DB_HOST', '127.0.0.1');
define('DB_PORT', 3307);
define('DB_NAME', 'slushie_test_db');
define('DB_USER', 'slushie_test');
define('DB_PASS', 'testpass');
"""
    CONFIG_FILE.write_text(config_content)
    print("Wrote temporary config.php pointing to test database.")

    # Seed required user accounts
    seed_database()

def seed_database():
    seed_path = REPO_DIR / "db" / "db-seed.php"
    res = subprocess.run(["php", str(seed_path)], cwd=str(REPO_DIR), stdout=subprocess.PIPE, stderr=subprocess.PIPE, text=True)
    if res.returncode != 0:
        raise RuntimeError(f"Seeding failed: {res.stdout}\n{res.stderr}")
    print("Seeded database: 'bob' and 'other5@slushie.com' provisioned with required subscriptions.")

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

def run_all_tests():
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
        print("PHP web server is running and ready.")

        with sync_playwright() as p:
            print("Launching Chromium browser...")
            browser = p.chromium.launch(
                executable_path="/opt/google/chrome/chrome",
                headless=True,
                args=["--no-sandbox", "--disable-gpu", "--disable-dev-shm-usage"]
            )
            context = browser.new_context()
            page = context.new_page()

            # Helper functions
            def do_login(username, password, viewport_width=1440, viewport_height=900):
                page.set_viewport_size({"width": viewport_width, "height": viewport_height})
                page.goto(f"{BASE_URL}/frontend/login.php")
                page.wait_for_selector("#login-form")
                page.fill("#username", username)
                page.fill("#password", password)
                page.click('button[type="submit"]')
                page.wait_for_url("**/overview.php*")

            def nav_subscriptions_desktop():
                page.click('a[href="subscriptions.php"]:visible')
                page.wait_for_url("**/subscriptions.php*")
                page.wait_for_selector("#subscriptions-list-section")

            def nav_subscriptions_mobile():
                # Open menu via hamburger button ("Three Dashes in the Top Left")
                page.wait_for_selector("#menu-toggle")
                page.click("#menu-toggle")
                page.wait_for_timeout(300)
                # Click Subscriptions link inside opened menu
                page.click('a[href="subscriptions.php"]:visible')
                page.wait_for_url("**/subscriptions.php*")
                page.wait_for_selector("#subscriptions-list-section")

            def do_logout():
                page.click('form[action="api/logout.php"] button')
                page.wait_for_url("**/frontend/login.php*")

            def get_subscription_rows():
                page.wait_for_selector("#subscriptions-tbody")
                rows = page.locator("#subscriptions-tbody tr.sub-row").all()
                result = []
                for r in rows:
                    name = r.locator(".sub-name").text_content().strip()
                    amt = r.locator(".sub-amount").text_content().strip()
                    period = r.locator(".sub-period").text_content().strip()
                    result.append({"name": name, "amount": amt, "period": period})
                return result

            # =========================================================================
            # Test 1 - Verify New Subscription Appears in List After Adding
            # =========================================================================
            print("\n--------------------------------------------------------------------------------")
            print("RUNNING TEST 1: Verify New Subscription Appears in List After Adding (Desktop)")
            print("--------------------------------------------------------------------------------")
            try:
                seed_database()
                do_login("bob", "secretpassword", 1440, 900)
                nav_subscriptions_desktop()

                # Verify Add Subscription button is available and click it
                page.wait_for_selector("#btn-add-subscription")
                page.click("#btn-add-subscription")

                # Verify Add Subscription popup/form opened
                page.wait_for_selector("#add-modal:not([hidden])")
                print("Opened 'Add Subscription' modal.")

                # Enter a name, cost, billing frequency, and next payment date for the new subscription
                test1_name = "Disney Plus"
                test1_cost = "13.99"
                test1_freq = "monthly"
                test1_date = "2026-10-15"

                page.fill("#add-name", test1_name)
                page.fill("#add-cost", test1_cost)
                page.select_option("#add-frequency", test1_freq)
                page.fill("#add-start-date", test1_date)
                print(f"Filled form: Name='{test1_name}', Cost={test1_cost}, Freq='{test1_freq}', Date='{test1_date}'")

                # Select "Save"
                page.click("#btn-save-add")

                # Verify you are returned to the subscription list
                page.wait_for_selector("#add-modal", state="hidden")
                page.wait_for_selector("#subscription-details-card", state="hidden")
                page.wait_for_selector("#subscriptions-list-section", state="visible")
                print("Returned to subscriptions list (Add modal and details card are closed).")

                # Verify the new subscription now appears in the list with the correct name, cost, billing frequency
                row_selector = f'#subscriptions-tbody tr.sub-row:has-text("{test1_name}")'
                page.wait_for_selector(row_selector)
                new_row = page.locator(row_selector)
                row_name = new_row.locator(".sub-name").text_content().strip()
                row_amt = new_row.locator(".sub-amount").text_content().strip()
                row_period = new_row.locator(".sub-period").text_content().strip()

                assert row_name == test1_name, f"Expected row name '{test1_name}', got '{row_name}'"
                assert row_amt == f"${test1_cost}", f"Expected row amount '${test1_cost}', got '{row_amt}'"
                assert row_period.lower() == test1_freq.lower(), f"Expected row period '{test1_freq}', got '{row_period}'"
                print(f"Verified row in list: Name='{row_name}', Cost='{row_amt}', Billing Period='{row_period}'.")

                # Select the new subscription to view its details
                new_row.click()
                page.wait_for_selector("#subscription-details-card:not([hidden])")
                print("Clicked new subscription row; details view displayed.")

                # Verify details view values
                details_name = page.locator("#details-name-value").text_content().strip()
                assert details_name == test1_name, f"Expected details name '{test1_name}', got '{details_name}'"

                details_cost = page.locator("#details-cost-value").text_content().strip()
                assert f"${test1_cost}" in details_cost, f"Expected '${test1_cost}' in details cost, got '{details_cost}'"

                details_date = page.locator("#details-date-value").text_content().strip()
                assert details_date == test1_date, f"Expected next payment date '{test1_date}', got '{details_date}'"
                print(f"Verified next payment date in details: '{details_date}'.")

                # Verify a total amount spent and number of months active are displayed for the new subscription
                total_spent_row = page.locator("#details-row-total-spent")
                assert total_spent_row.is_visible(), "Total spent row is not visible in details"

                total_spent_val = page.locator("#details-total-spent-value").text_content().strip()
                months_active_val = page.locator("#details-months-active-value").text_content().strip()
                print(f"Displayed Total Spent: '{total_spent_val}', Months Active: '{months_active_val}'")

                # Verify number of months active is 0 (or equivalent 'new' state)
                assert "0 month" in months_active_val, f"Expected 0 months active for newly added subscription, got '{months_active_val}'"

                # Verify total amount spent reflects charges so far ($0.00 since anchor is in the future)
                assert total_spent_val in ["$0.00", f"${test1_cost}"], f"Unexpected total spent: '{total_spent_val}'"
                assert total_spent_val == "$0.00", f"Expected $0.00 for future first billing date, got '{total_spent_val}'"

                print(">>> TEST 1 PASSED: New subscription correctly added and verified in list and details view.")
                results["Test 1 (Desktop Add Subscription)"] = "PASS"
            except Exception as e:
                print(f">>> TEST 1 FAILED: {e}")
                results["Test 1 (Desktop Add Subscription)"] = f"FAIL: {e}"

            # =========================================================================
            # Test 2 - Verify New Subscription Appears in List After Adding (Mobile)
            # =========================================================================
            print("\n--------------------------------------------------------------------------------")
            print("RUNNING TEST 2: Verify New Subscription Appears in List After Adding (Mobile 375px)")
            print("--------------------------------------------------------------------------------")
            try:
                do_logout()
                seed_database()

                # Go to login page on mobile configuration (375px width)
                do_login("bob", "secretpassword", 375, 812)
                print("Logged in successfully on mobile viewport (375px width).")

                # Select the Three Dashes in the Top Left to drop down the menu, then select "Subscriptions"
                nav_subscriptions_mobile()
                print("Navigated to Subscriptions page via mobile hamburger menu.")

                # Select "Add Subscription"
                page.wait_for_selector("#btn-add-subscription")
                page.click("#btn-add-subscription")
                page.wait_for_selector("#add-modal:not([hidden])")
                print("Opened 'Add Subscription' modal on mobile.")

                # Enter a name, cost, billing frequency, and next payment date for the new subscription
                test2_name = "Paramount Plus"
                test2_cost = "11.99"
                test2_freq = "monthly"
                test2_date = "2026-11-01"

                page.fill("#add-name", test2_name)
                page.fill("#add-cost", test2_cost)
                page.select_option("#add-frequency", test2_freq)
                page.fill("#add-start-date", test2_date)
                print(f"Filled mobile form: Name='{test2_name}', Cost={test2_cost}, Freq='{test2_freq}', Date='{test2_date}'")

                # Select "Save"
                page.click("#btn-save-add")

                # Verify you are returned to the subscription list
                page.wait_for_selector("#add-modal", state="hidden")
                page.wait_for_selector("#subscription-details-card", state="hidden")
                page.wait_for_selector("#subscriptions-list-section", state="visible")
                print("Returned to subscription list on mobile.")

                # Verify the new subscription now appears in the list with correct name, cost, billing frequency
                row_selector = f'#subscriptions-tbody tr.sub-row:has-text("{test2_name}")'
                page.wait_for_selector(row_selector)
                new_row = page.locator(row_selector)
                row_name = new_row.locator(".sub-name").text_content().strip()
                row_amt = new_row.locator(".sub-amount").text_content().strip()
                row_period = new_row.locator(".sub-period").text_content().strip()

                assert row_name == test2_name, f"Expected '{test2_name}', got '{row_name}'"
                assert row_amt == f"${test2_cost}", f"Expected '${test2_cost}', got '{row_amt}'"
                assert row_period.lower() == test2_freq.lower(), f"Expected '{test2_freq}', got '{row_period}'"
                print(f"Verified mobile list row: Name='{row_name}', Cost='{row_amt}', Period='{row_period}'.")

                # Select the new subscription to view its details
                new_row.click()
                page.wait_for_selector("#subscription-details-card:not([hidden])")
                print("Clicked new subscription row on mobile; details card opened.")

                # Verify total amount spent and number of months active are displayed
                total_spent_val = page.locator("#details-total-spent-value").text_content().strip()
                months_active_val = page.locator("#details-months-active-value").text_content().strip()
                details_date = page.locator("#details-date-value").text_content().strip()
                print(f"Mobile details - Total Spent: '{total_spent_val}', Months Active: '{months_active_val}', Date: '{details_date}'")

                assert total_spent_val in ["$0.00", f"${test2_cost}"], f"Unexpected total spent: '{total_spent_val}'"
                assert "0 month" in months_active_val, f"Expected 0 months active, got '{months_active_val}'"
                assert details_date == test2_date, f"Expected next payment date '{test2_date}', got '{details_date}'"

                print(">>> TEST 2 PASSED: Mobile Add Subscription flow verified successfully.")
                results["Test 2 (Mobile Add Subscription)"] = "PASS"
            except Exception as e:
                print(f">>> TEST 2 FAILED: {e}")
                results["Test 2 (Mobile Add Subscription)"] = f"FAIL: {e}"

            # =========================================================================
            # Test 3 - Verify that adding a new subscription can be successfully cancelled
            # =========================================================================
            print("\n--------------------------------------------------------------------------------")
            print("RUNNING TEST 3: Verify Adding a New Subscription Can Be Successfully Cancelled")
            print("--------------------------------------------------------------------------------")
            try:
                # Switch back to desktop viewport
                page.set_viewport_size({"width": 1440, "height": 900})
                do_logout()
                seed_database()
                do_login("bob", "secretpassword", 1440, 900)
                nav_subscriptions_desktop()

                # Note the list and total count of existing subscriptions
                initial_rows = get_subscription_rows()
                initial_names = [r["name"] for r in initial_rows]
                initial_count = len(initial_rows)
                print(f"Initial subscriptions for bob (count={initial_count}): {initial_names}")

                # Select "Add Subscription"
                page.click("#btn-add-subscription")
                page.wait_for_selector("#add-modal:not([hidden])")
                print("Opened 'Add Subscription' modal.")

                # Enter a name, cost, billing frequency, and next payment date for the new subscription
                cancel_name = "Cancelled Service"
                cancel_cost = "49.99"
                cancel_freq = "yearly"
                cancel_date = "2026-12-01"

                page.fill("#add-name", cancel_name)
                page.fill("#add-cost", cancel_cost)
                page.select_option("#add-frequency", cancel_freq)
                page.fill("#add-start-date", cancel_date)
                print(f"Filled form to cancel: Name='{cancel_name}', Cost={cancel_cost}")

                # Select "Cancel"
                page.click("#btn-cancel-add")

                # Verify the Add Subscription popup/form closes and you are returned to the subscription list
                page.wait_for_selector("#add-modal", state="hidden")
                page.wait_for_selector("#subscriptions-list-section", state="visible")
                print("Add Subscription popup closed and returned to subscription list.")

                # Verify the cancelled subscription does not appear in the subscription list
                page.wait_for_timeout(300)
                current_rows = get_subscription_rows()
                current_names = [r["name"] for r in current_rows]
                current_count = len(current_rows)

                assert cancel_name not in current_names, f"Cancelled subscription '{cancel_name}' appeared in list: {current_names}"
                print(f"Verified '{cancel_name}' does not appear in the subscription list.")

                # Verify the subscriptions list and count remain exactly unchanged
                assert current_count == initial_count, f"Count changed: expected {initial_count}, got {current_count}"
                assert current_names == initial_names, f"List changed: expected {initial_names}, got {current_names}"
                print("Verified subscriptions list and count remain exactly unchanged.")

                print(">>> TEST 3 PASSED: Cancellation verified; list remained untouched.")
                results["Test 3 (Cancel Add Subscription)"] = "PASS"
            except Exception as e:
                print(f">>> TEST 3 FAILED: {e}")
                results["Test 3 (Cancel Add Subscription)"] = f"FAIL: {e}"

            # =========================================================================
            # Test 4 - Verify that after adding a new subscription, other accounts remains unchanged
            # =========================================================================
            print("\n--------------------------------------------------------------------------------")
            print("RUNNING TEST 4: Verify Other Accounts Remain Unchanged After Adding Subscription")
            print("--------------------------------------------------------------------------------")
            try:
                do_logout()
                seed_database()

                # Step 1: Login with credentials: other5@slushie.com, OtherTeamSlushie!
                do_login("other5@slushie.com", "OtherTeamSlushie!", 1440, 900)
                nav_subscriptions_desktop()

                # Verify existing subscription "Hulu" ($7.99, Monthly) is displayed and note account subscriptions
                other5_initial_rows = get_subscription_rows()
                other5_initial_names = [r["name"] for r in other5_initial_rows]
                print(f"Initial subscriptions for other5@slushie.com: {other5_initial_rows}")

                assert len(other5_initial_rows) == 1, f"Expected exactly 1 subscription for other5, got {len(other5_initial_rows)}"
                hulu_sub = other5_initial_rows[0]
                assert hulu_sub["name"] == "Hulu", f"Expected 'Hulu', got '{hulu_sub['name']}'"
                assert hulu_sub["amount"] == "$7.99", f"Expected '$7.99', got '{hulu_sub['amount']}'"
                assert hulu_sub["period"].lower() == "monthly", f"Expected 'Monthly', got '{hulu_sub['period']}'"
                print("Verified other5@slushie.com initially has only 'Hulu' ($7.99, Monthly).")

                # Step 2: Select "Log out" from the sidebar on the left
                do_logout()
                print("Logged out of other5@slushie.com.")

                # Step 3: Login with credentials: bob, secretpassword
                do_login("bob", "secretpassword", 1440, 900)
                nav_subscriptions_desktop()
                print("Logged in as bob.")

                # Step 4: Select "Add Subscription"
                page.click("#btn-add-subscription")
                page.wait_for_selector("#add-modal:not([hidden])")

                # Step 5: Enter a name, cost, billing frequency, and next payment date for the new subscription
                bob_new_name = "HBO Max"
                bob_new_cost = "15.99"
                bob_new_freq = "monthly"
                bob_new_date = "2026-10-20"

                page.fill("#add-name", bob_new_name)
                page.fill("#add-cost", bob_new_cost)
                page.select_option("#add-frequency", bob_new_freq)
                page.fill("#add-start-date", bob_new_date)
                print(f"Bob adding subscription: Name='{bob_new_name}', Cost={bob_new_cost}")

                # Step 6: Select "Save"
                page.click("#btn-save-add")
                page.wait_for_selector("#add-modal", state="hidden")

                # Step 7: Verify new subscription appears in bob's subscription list
                row_selector = f'#subscriptions-tbody tr.sub-row:has-text("{bob_new_name}")'
                page.wait_for_selector(row_selector)
                bob_current_rows = get_subscription_rows()
                bob_current_names = [r["name"] for r in bob_current_rows]
                assert bob_new_name in bob_current_names, f"Expected '{bob_new_name}' in bob's list: {bob_current_names}"
                print(f"Verified '{bob_new_name}' appears in bob's subscription list.")

                # Step 8: Select "Log out" from the sidebar on the left
                do_logout()
                print("Logged out of bob.")

                # Step 9: Login with credentials: other5@slushie.com, OtherTeamSlushie!
                do_login("other5@slushie.com", "OtherTeamSlushie!", 1440, 900)
                nav_subscriptions_desktop()
                print("Logged back in as other5@slushie.com.")

                # Step 10: Verify subscription list for other5@slushie.com remains unchanged, showing only "Hulu" ($7.99, Monthly)
                other5_final_rows = get_subscription_rows()
                other5_final_names = [r["name"] for r in other5_final_rows]
                print(f"Final subscriptions for other5@slushie.com: {other5_final_rows}")

                assert len(other5_final_rows) == 1, f"Expected exactly 1 subscription for other5, got {len(other5_final_rows)}"
                assert other5_final_rows[0]["name"] == "Hulu", f"Expected 'Hulu', got '{other5_final_rows[0]['name']}'"
                assert other5_final_rows[0]["amount"] == "$7.99", f"Expected '$7.99', got '{other5_final_rows[0]['amount']}'"
                assert other5_final_rows[0]["period"].lower() == "monthly", f"Expected 'Monthly', got '{other5_final_rows[0]['period']}'"

                # Step 11: Verify new subscription added to bob does not appear in other5@slushie.com's list
                assert bob_new_name not in other5_final_names, f"Bob's subscription '{bob_new_name}' leaked into other5's list!"
                assert other5_final_names == other5_initial_names, f"other5's list changed: {other5_final_names}"
                print("Verified other5's subscriptions remained completely unchanged and unaffected.")

                print(">>> TEST 4 PASSED: Account isolation verified between bob and other5@slushie.com.")
                results["Test 4 (Account Isolation)"] = "PASS"
            except Exception as e:
                print(f">>> TEST 4 FAILED: {e}")
                results["Test 4 (Account Isolation)"] = f"FAIL: {e}"

            browser.close()

    finally:
        teardown_test_db(php_proc)

    # Print final summary report
    print("\n" + "=" * 80)
    print("FINAL TEST EXECUTION REPORT - ADD SUBSCRIPTIONS FRONTEND TESTING")
    print("=" * 80)
    all_passed = True
    for test_name, status in results.items():
        print(f"  [{status}] - {test_name}")
        if status != "PASS":
            all_passed = False
    print("=" * 80)
    if all_passed and len(results) == 4:
        print("ALL 4 FRONTEND TEST SUITES COMPLETED AND PASSED!")
        return 0
    else:
        print("SOME TESTS FAILED OR DID NOT COMPLETE.")
        return 1

if __name__ == "__main__":
    sys.exit(run_all_tests())

