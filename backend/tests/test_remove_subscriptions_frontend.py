#!/usr/bin/env python3
"""
Automated UI test suite for 'Remove Subscriptions' frontend feature.
Simulates end-to-end user journeys for Tests 1 through 4 using Playwright.
Provisions a temporary MySQL/MariaDB database, seeds test accounts, runs all tests,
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
TEST_DB_DIR = Path("/tmp/slushie_remove_sub_ui_test_db_dir")
TEST_SOCKET = "/tmp/slushie_remove_sub_ui_test_db.sock"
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
    print("--- [SETUP] Provisioning isolated test database ---")
    run_cmd(f"pkill -f 'mysqld.*{TEST_PORT}' 2>/dev/null || true", check=False, host=True)
    run_cmd(f"rm -rf {TEST_DB_DIR} {TEST_SOCKET}", host=True)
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
        raise RuntimeError(f"Failed to start test MySQL daemon on port {TEST_PORT}")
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

    # Seed test accounts and subscriptions
    seed_database()

def seed_database():
    seed_all_path = REPO_DIR / "db" / "seed-all.php"
    res = subprocess.run(["php", str(seed_all_path)], cwd=str(REPO_DIR), stdout=subprocess.PIPE, stderr=subprocess.PIPE, text=True)
    if res.returncode != 0:
        raise RuntimeError(f"Seeding failed: {res.stdout}\n{res.stderr}")
    print("Seeded test accounts and subscriptions successfully.")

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
    run_cmd("rm -rf /tmp/chrome_remove_sub_test_profile", check=False, host=True)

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

        # Start PHP web server with router.php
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
        run_cmd("killall -9 google-chrome 2>/dev/null || true; pkill -9 -f 'google-chrome' 2>/dev/null || true; rm -rf /tmp/chrome_remove_sub_test_profile", check=False, host=True)
        time.sleep(1)
        chrome_cmd = (
            "/usr/bin/google-chrome --headless=new --remote-debugging-port=9222 "
            "--user-data-dir=/tmp/chrome_remove_sub_test_profile --no-first-run --no-default-browser-check "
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
            page.set_viewport_size({"width": 1440, "height": 900})

            def do_login(username, password):
                page.goto(f"{BASE_URL}/frontend/login.php")
                page.wait_for_selector("#login-form")
                page.fill("#username", username)
                page.fill("#password", password)
                page.click('button[type="submit"]')
                page.wait_for_url("**/overview.php*")

            def nav_subscriptions():
                page.click('a[href="subscriptions.php"]:visible')
                page.wait_for_url("**/subscriptions.php*")
                page.wait_for_selector("#subscriptions-list-section")

            def do_logout():
                page.click('form[action="api/logout.php"] button')
                page.wait_for_url("**/frontend/login.php*")

            def get_subscription_names():
                page.wait_for_selector("#subscriptions-tbody tr.sub-row")
                rows = page.locator("#subscriptions-tbody tr.sub-row .sub-name").all()
                return [r.text_content().strip() for r in rows]

            # =========================================================================
            # Test 1 - Verifies that a subscription can be removed properly
            # =========================================================================
            print("\n=======================================================")
            print("Test 1 - Verifies that a subscription can be removed properly")
            print("=======================================================")
            seed_database()
            do_login("bob", "secretpassword")
            nav_subscriptions()

            subs_before = get_subscription_names()
            print(f"Initial subscriptions for bob: {subs_before}")
            assert "Gym" in subs_before, "Expected 'Gym' in subscription list before deletion"

            # Click on the 'Gym' subscription row to view its details
            page.click('#subscriptions-tbody tr.sub-row:has-text("Gym")')
            page.wait_for_selector("#subscription-details-card:not([hidden])")
            assert page.locator("#details-name-value").text_content().strip() == "Gym"

            # Select the 'Remove' option (or 'Delete Subscription')
            page.click("#btn-delete-subscription")
            page.wait_for_selector("#delete-modal:not([hidden])")

            # Confirm the removal prompt
            page.click("#btn-confirm-delete")

            # Verify returned to the subscription list (modal hidden, details card hidden)
            page.wait_for_selector("#delete-modal", state="hidden")
            page.wait_for_selector("#subscription-details-card", state="hidden")

            # Verify 'Gym' no longer appears in the subscription list
            page.wait_for_timeout(500)
            subs_after = get_subscription_names()
            print(f"Subscriptions after removing Gym: {subs_after}")
            assert "Gym" not in subs_after, f"'Gym' was not removed from list: {subs_after}"

            # Verify the remaining subscriptions ('Netflix', 'Spotify', 'Amazon Prime') remain intact in the list
            for expected in ["Netflix", "Spotify", "Amazon Prime"]:
                assert expected in subs_after, f"Expected '{expected}' to remain in list, got: {subs_after}"
            print(" -> PASS: Test 1 passed successfully.")

            # =========================================================================
            # Test 2 - Verifies that removing a subscription persists on logout
            # =========================================================================
            print("\n=======================================================")
            print("Test 2 - Verifies that removing a subscription persists on logout")
            print("=======================================================")
            seed_database()
            do_logout()
            do_login("bob", "secretpassword")
            nav_subscriptions()

            # Click on the 'Gym' subscription row to view its details
            page.click('#subscriptions-tbody tr.sub-row:has-text("Gym")')
            page.wait_for_selector("#subscription-details-card:not([hidden])")

            # Select the 'Remove' option (or 'Delete Subscription')
            page.click("#btn-delete-subscription")
            page.wait_for_selector("#delete-modal:not([hidden])")

            # Confirm the removal prompt
            page.click("#btn-confirm-delete")
            page.wait_for_selector("#delete-modal", state="hidden")
            page.wait_for_selector("#subscription-details-card", state="hidden")

            # Verify 'Gym' no longer appears in the subscription list
            page.wait_for_timeout(500)
            subs_mid = get_subscription_names()
            assert "Gym" not in subs_mid, f"'Gym' still present before logout: {subs_mid}"

            # Select 'Log out' from the sidebar on the left
            do_logout()
            # Verify redirected to login page
            assert "login.php" in page.url

            # Login with credentials: bob, secretpassword
            do_login("bob", "secretpassword")

            # Select 'Subscriptions' from the sidebar on the left
            nav_subscriptions()

            # Verify 'Gym' remains absent from the subscription list after logging back in
            subs_final = get_subscription_names()
            print(f"Subscriptions after logging back in: {subs_final}")
            assert "Gym" not in subs_final, f"'Gym' reappeared after logging back in: {subs_final}"
            for expected in ["Netflix", "Spotify", "Amazon Prime"]:
                assert expected in subs_final, f"Expected '{expected}' to persist after relogin"
            print(" -> PASS: Test 2 passed successfully.")

            # =========================================================================
            # Test 3 - Verifies that removing a subscription doesn't modify other accounts
            # =========================================================================
            print("\n=======================================================")
            print("Test 3 - Verifies that removing a subscription doesn't modify other accounts")
            print("=======================================================")
            seed_database()
            do_logout()

            # Login with credentials: other5@slushie.com, OtherTeamSlushie!
            do_login("other5@slushie.com", "OtherTeamSlushie!")
            nav_subscriptions()

            # Verify the existing subscription 'Hulu' ($7.99, Monthly) is displayed and note subscriptions
            other_subs_initial = get_subscription_names()
            print(f"Initial subscriptions for other5: {other_subs_initial}")
            assert "Hulu" in other_subs_initial, f"Expected 'Hulu' in other5's subscriptions: {other_subs_initial}"

            # Select 'Log out' from the sidebar on the left
            do_logout()

            # Login with credentials: bob, secretpassword
            do_login("bob", "secretpassword")
            nav_subscriptions()

            # Click on 'Gym' subscription row to view its details
            page.click('#subscriptions-tbody tr.sub-row:has-text("Gym")')
            page.wait_for_selector("#subscription-details-card:not([hidden])")

            # Select the 'Remove' option (or 'Delete Subscription')
            page.click("#btn-delete-subscription")
            page.wait_for_selector("#delete-modal:not([hidden])")

            # Confirm the removal prompt
            page.click("#btn-confirm-delete")
            page.wait_for_selector("#delete-modal", state="hidden")
            page.wait_for_selector("#subscription-details-card", state="hidden")

            # Verify 'Gym' is removed from bob's subscription list
            page.wait_for_timeout(500)
            bob_subs = get_subscription_names()
            assert "Gym" not in bob_subs, f"'Gym' was not removed from bob: {bob_subs}"
            print(f"Bob's subscriptions after deletion: {bob_subs}")

            # Select 'Log out' from the sidebar on the left
            do_logout()

            # Login with credentials: other5@slushie.com, OtherTeamSlushie!
            do_login("other5@slushie.com", "OtherTeamSlushie!")
            nav_subscriptions()

            # Verify other5@slushie.com's subscription list remains unchanged and still contains 'Hulu' ($7.99, Monthly)
            other_subs_after = get_subscription_names()
            print(f"Subscriptions for other5 after bob deleted Gym: {other_subs_after}")
            assert other_subs_after == other_subs_initial, f"other5 subscriptions changed: expected {other_subs_initial}, got {other_subs_after}"
            assert "Hulu" in other_subs_after, "Expected 'Hulu' in other5 subscriptions"
            print(" -> PASS: Test 3 passed successfully.")

            # =========================================================================
            # Test 4 - Verifies that removing a subscription can be cancelled successfully
            # =========================================================================
            print("\n=======================================================")
            print("Test 4 - Verifies that removing a subscription can be cancelled successfully")
            print("=======================================================")
            do_logout()
            seed_database()
            do_login("bob", "secretpassword")
            nav_subscriptions()

            # Click on the 'Netflix' subscription row to view its details
            page.click('#subscriptions-tbody tr.sub-row:has-text("Netflix")')
            page.wait_for_selector("#subscription-details-card:not([hidden])")
            assert page.locator("#details-name-value").text_content().strip() == "Netflix"

            # Select the 'Remove' option (or 'Delete Subscription')
            page.click("#btn-delete-subscription")
            page.wait_for_selector("#delete-modal:not([hidden])")

            # When prompted with the confirmation dialog, select 'Cancel'
            page.click("#btn-cancel-delete")

            # Verify the confirmation dialog closes
            page.wait_for_selector("#delete-modal", state="hidden")

            # Verify you remain on the subscription details view or are returned to the list
            assert page.locator("#subscription-details-card").is_visible(), "Expected subscription details card to remain visible"
            assert page.locator("#details-name-value").text_content().strip() == "Netflix"

            # Verify 'Netflix' still appears in the subscription list with its original details intact
            subs_after_cancel = get_subscription_names()
            print(f"Subscriptions after cancel: {subs_after_cancel}")
            assert "Netflix" in subs_after_cancel, f"'Netflix' was removed after cancel: {subs_after_cancel}"
            print(" -> PASS: Test 4 passed successfully.")

            print("\n=======================================================")
            print("ALL 4 TESTS PASSED PERFECTLY!")
            print("=======================================================")
            page.close()

    finally:
        teardown_test_db(php_proc)

if __name__ == "__main__":
    run_tests()

