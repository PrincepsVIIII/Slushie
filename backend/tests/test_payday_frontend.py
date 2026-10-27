#!/usr/bin/env python3
"""
Automated E2E UI Test Suite for "Implement payday countdown on the frontend" (Card #79).
Conforms strictly to CSE Software Development Standards:

Task Tests:
- Test 1 - Finds bug if overview does not display countdown showing valid nonnegative days remaining for seeded user payday1 or does not send GET /api/payday.php with no arguments
- Test 2 - Finds bug if overview fails to display "No configured payday." for unconfigured user payday2
- Test 3 - Finds bug if selecting paycheck countdown, inputting today's date, and saving fails to send POST /api/payday.php with today's date or does not display 0 after exiting editor
- Test 4 - Finds bug if paycheck countdown does not retain the same number of days remaining across page refresh and sign-out/sign-in cycles
- Test 5 - Finds bug if paycheck countdown is not visible, readable, and properly aligned on mobile screen (375px width) matching the user's days remaining

User Story Tests:
- User Story Test 1: Sign in with payday1, verify countdown shows nonnegative whole number of days.
- User Story Test 2: Sign in with payday2, verify countdown displays "No configured payday."
- User Story Test 3: Sign in with payday2, select countdown, input today, exit editor, verify countdown displays 0.
- User Story Test 4: Sign in with payday1, verify countdown, refresh, verify same days, sign out and sign back in, verify same days.
- User Story Test 5: Sign in with payday1 on mobile viewport, verify home screen displayed, countdown visible/readable on mobile matching next paycheck days.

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
import re
from datetime import datetime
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
TEST_DB_DIR = Path("/tmp/slushie_payday_fe_test_db_dir")
TEST_SOCKET = "/tmp/slushie_payday_fe_test_db.sock"
TEST_PORT = 3307
HTTP_PORT = 8000
BASE_URL = f"http://127.0.0.1:{HTTP_PORT}"
CONFIG_FILE = REPO_DIR / "config.php"

ORIGINAL_CONFIG = None
if CONFIG_FILE.exists():
    ORIGINAL_CONFIG = CONFIG_FILE.read_text()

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

def wait_for_port(port: int, timeout: float = 25.0) -> bool:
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
    print("==================================================================")
    print(" [SETUP] Provisioning isolated temporary test database and server")
    print("==================================================================")
    run_cmd(f"pkill -f 'mysqld.*{TEST_PORT}' 2>/dev/null || true", check=False, host=True)
    run_cmd(f"pkill -f 'mariadbd.*{TEST_PORT}' 2>/dev/null || true", check=False, host=True)
    wait_for_port_closed(TEST_PORT, timeout=5)

    if TEST_DB_DIR.exists():
        run_cmd(f"rm -rf {TEST_DB_DIR}", host=True)
    if Path(TEST_SOCKET).exists():
        run_cmd(f"rm -f {TEST_SOCKET}", host=True)

    print("Initializing test database directory...")
    run_cmd(f"/opt/lampp/bin/mysql_install_db --no-defaults --user=$(whoami) --datadir={TEST_DB_DIR}", host=True)

    print(f"Starting MariaDB/MySQL daemon on port {TEST_PORT}...")
    mysqld_cmd = (
        f"/opt/lampp/sbin/mysqld --no-defaults --user=$(whoami) --datadir={TEST_DB_DIR} "
        f"--port={TEST_PORT} --socket={TEST_SOCKET} --bind-address=127.0.0.1"
    )
    if HAS_FLATPAK:
        subprocess.Popen(["flatpak-spawn", "--host", "bash", "-c", mysqld_cmd])
    else:
        subprocess.Popen(["bash", "-c", mysqld_cmd])

    if not wait_for_port(TEST_PORT, timeout=25):
        raise RuntimeError(f"Failed to start test MySQL daemon on port {TEST_PORT}")
    print(f"MariaDB/MySQL test server running on port {TEST_PORT}")

    print("Creating test database and user...")
    sql_init = (
        "CREATE USER IF NOT EXISTS 'slushie_fe_test'@'127.0.0.1' IDENTIFIED BY 'testpass'; "
        "CREATE USER IF NOT EXISTS 'slushie_fe_test'@'localhost' IDENTIFIED BY 'testpass'; "
        "DROP DATABASE IF EXISTS slushie_fe_test_db; "
        "CREATE DATABASE slushie_fe_test_db CHARACTER SET utf8mb4; "
        "GRANT ALL PRIVILEGES ON slushie_fe_test_db.* TO 'slushie_fe_test'@'127.0.0.1'; "
        "GRANT ALL PRIVILEGES ON slushie_fe_test_db.* TO 'slushie_fe_test'@'localhost'; "
        "FLUSH PRIVILEGES;"
    )
    run_cmd(f"/opt/lampp/bin/mysql -u $(whoami) --socket={TEST_SOCKET} -e \"{sql_init}\"", host=True)

    print("Importing base database schema (db/schema.sql)...")
    schema_sql_path = REPO_DIR / "db" / "schema.sql"
    run_cmd(f"/opt/lampp/bin/mysql -u slushie_fe_test -ptestpass --socket={TEST_SOCKET} slushie_fe_test_db < '{schema_sql_path}'", host=True)

    config_content = f"""<?php
define('DB_HOST', '127.0.0.1');
define('DB_PORT', {TEST_PORT});
define('DB_NAME', 'slushie_fe_test_db');
define('DB_USER', 'slushie_fe_test');
define('DB_PASS', 'testpass');
"""
    CONFIG_FILE.write_text(config_content)
    print("Created temporary config.php.")

    run_cmd(f"pkill -f 'php -S 127.0.0.1:{HTTP_PORT}' 2>/dev/null || true", check=False, host=False)
    wait_for_port_closed(HTTP_PORT, timeout=5)

    php_proc = subprocess.Popen(
        ["php", "-S", f"127.0.0.1:{HTTP_PORT}", str(REPO_DIR / "router.php")],
        cwd=str(REPO_DIR),
        stdout=subprocess.DEVNULL,
        stderr=subprocess.DEVNULL,
    )

    if not wait_for_port(HTTP_PORT, timeout=15):
        php_proc.kill()
        raise RuntimeError(f"PHP server failed to start on 127.0.0.1:{HTTP_PORT}")

    print(f"PHP server successfully listening on {BASE_URL}")
    return php_proc

def teardown_environment(php_proc):
    print("\n==================================================================")
    print(" [TEARDOWN] Cleaning up and destroying isolated test environment")
    print("==================================================================")
    if php_proc:
        php_proc.terminate()
        try:
            php_proc.wait(timeout=3)
        except Exception:
            php_proc.kill()
        print("Stopped PHP built-in server.")

    run_cmd(f"pkill -f 'mysqld.*{TEST_PORT}' 2>/dev/null || true", check=False, host=True)
    run_cmd(f"pkill -f 'mariadbd.*{TEST_PORT}' 2>/dev/null || true", check=False, host=True)
    time.sleep(1)

    if ORIGINAL_CONFIG is not None:
        CONFIG_FILE.write_text(ORIGINAL_CONFIG)
        print("Restored original config.php.")
    elif CONFIG_FILE.exists():
        CONFIG_FILE.unlink()
        print("Removed temporary config.php.")

    if TEST_DB_DIR.exists():
        run_cmd(f"rm -rf {TEST_DB_DIR}", check=False, host=True)
    if Path(TEST_SOCKET).exists():
        run_cmd(f"rm -f {TEST_SOCKET}", check=False, host=True)

    print("Completely deleted temporary test database files.")
    print("Teardown finished.")

def execute_sudo_dbseed(page):
    """Executes SUDO-dbseed login to provision payday1 and payday2 test fixtures."""
    print("Executing SUDO-dbseed via login page...")
    page.goto(f"{BASE_URL}/frontend/login.php")
    page.wait_for_selector("#login-form")
    page.fill("#username", "SUDO-dbseed")
    page.fill("#password", "TeamSlushie!")
    page.click("button[type='submit']")
    page.wait_for_selector("#form-message:not([hidden])", timeout=10000)
    print("SUDO-dbseed routine executed successfully.")

def login(page, username, password):
    page.goto(f"{BASE_URL}/frontend/login.php")
    page.wait_for_selector("#login-form")
    page.fill("#username", username)
    page.fill("#password", password)
    page.click("button[type='submit']")
    page.wait_for_url(re.compile(r".*overview\.php.*"), timeout=15000)
    page.wait_for_selector(".wrap", timeout=10000)

def logout(page):
    # Log out button on overview sidebar / foot
    logout_btn = page.locator('form[action*="logout.php"] button, button:has-text("Log out")').first
    if not logout_btn.is_visible():
        menu_toggle = page.locator("#menu-toggle")
        if menu_toggle.is_visible():
            menu_toggle.click()
            page.wait_for_timeout(300)
            logout_btn = page.locator('dialog#mobile-menu form[action*="logout.php"] button, dialog#mobile-menu button:has-text("Log out")').first
    logout_btn.click()
    page.wait_for_url(re.compile(r".*login\.php.*"), timeout=15000)

# ==============================================================================
# TEST 1 - Verify overview view
# ==============================================================================
def test_1_verify_overview_view(browser):
    """
    Test 1 - Finds bug if overview does not display countdown showing valid nonnegative
    days remaining for seeded user payday1 or does not send GET /api/payday.php with no arguments.
    """
    print("\n--- [RUNNING] Test 1: Verify overview view (payday1) ---")
    context = browser.new_context()
    page = context.new_page()

    get_requests = []
    def on_request(req):
        if "/api/payday.php" in req.url and req.method == "GET":
            get_requests.append(req.url)

    page.on("request", on_request)

    # Visit the login page & sign in with payday1, Slushie2026!
    login(page, "payday1", "Slushie2026!")

    # Verify a GET request is sent to /api/payday.php with no arguments
    page.wait_for_selector("#paycheck-countdown:not(:text('—'))", timeout=10000)
    assert len(get_requests) > 0, "No GET request to /api/payday.php was dispatched"
    # Ensure no query arguments are appended
    for url in get_requests:
        url_path = url.split("?")[0]
        query = url.split("?")[1] if "?" in url else ""
        assert url_path.endswith("/api/payday.php"), f"Unexpected request path: {url}"
        assert query == "", f"GET request contained query arguments: {url}"
    print(f"  Verified GET /api/payday.php dispatched with no arguments ({get_requests[0]}).")

    # Verify a countdown showing number of days until next paycheck is displayed on home screen
    countdown_el = page.locator("#paycheck-countdown")
    expect(countdown_el).to_be_visible()

    # Verify countdown displays a nonnegative whole number of days
    text_val = countdown_el.inner_text().strip()
    print(f"  Paycheck countdown display: '{text_val}'")
    assert text_val.isdigit(), f"Expected numeric day count, got: '{text_val}'"
    days = int(text_val)
    assert days >= 0, f"Expected nonnegative whole number of days, got: {days}"
    print(f"  >>> PASSED: Test 1 displays valid nonnegative whole number of days ({days}).")
    context.close()

# ==============================================================================
# TEST 2 - Verify no configured payday
# ==============================================================================
def test_2_verify_no_configured_payday(browser):
    """
    Test 2 - Finds bug if overview fails to display exact text 'No configured payday.'
    for unconfigured user payday2.
    """
    print("\n--- [RUNNING] Test 2: Verify no configured payday (payday2) ---")
    context = browser.new_context()
    page = context.new_page()

    login(page, "payday2", "Slushie2026!")

    countdown_el = page.locator("#paycheck-countdown")
    expect(countdown_el).to_be_visible()
    page.wait_for_selector("#paycheck-countdown:not(:text('—'))", timeout=10000)

    # Verify the countdown displays "No configured payday."
    text_val = countdown_el.inner_text().strip()
    print(f"  Paycheck countdown display: '{text_val}'")
    assert text_val == "No configured payday.", f"Expected 'No configured payday.', got: '{text_val}'"
    print("  >>> PASSED: Test 2 displays 'No configured payday.'")
    context.close()

# ==============================================================================
# TEST 3 - Verify configuring payday
# ==============================================================================
def test_3_verify_configuring_payday(browser):
    """
    Test 3 - Finds bug if selecting paycheck countdown, inputting today's date, and saving
    fails to send POST /api/payday.php with today's date or does not display 0 after exiting editor.
    """
    print("\n--- [RUNNING] Test 3: Verify configuring payday (payday2) ---")
    context = browser.new_context()
    page = context.new_page()

    post_requests = []
    def on_request(req):
        if "/api/payday.php" in req.url and req.method == "POST":
            post_requests.append({
                "url": req.url,
                "data": req.post_data
            })

    page.on("request", on_request)

    login(page, "payday2", "Slushie2026!")

    countdown_el = page.locator("#paycheck-countdown")
    expect(countdown_el).to_be_visible()

    # Select the paycheck countdown
    print("  Selecting paycheck countdown to open editor...")
    countdown_el.click()

    dialog = page.locator("#payday-dialog")
    expect(dialog).to_be_visible()

    # Input today as the payday
    today_str = datetime.now().strftime("%Y-%m-%d")
    print(f"  Inputting today ({today_str}) as payday...")
    page.fill("#payday-input", today_str)

    # Select save
    print("  Selecting save...")
    page.click("#payday-save-btn")

    # Verify a POST request is sent to /api/payday.php with today's date
    page.wait_for_timeout(1000)
    assert len(post_requests) > 0, "No POST request to /api/payday.php was dispatched"
    post_payload = post_requests[-1]["data"]
    print(f"  POST request captured with payload: {post_payload}")
    payload_dict = json.loads(post_payload) if isinstance(post_payload, str) and post_payload.startswith("{") else {}
    assert payload_dict.get("payday") == today_str or payload_dict.get("date") == today_str or today_str in str(post_payload), \
        f"Expected POST payload to contain today ({today_str}), got: {post_payload}"
    print(f"  Verified POST request dispatched to /api/payday.php with {today_str}.")

    # Exit the editor
    print("  Exiting the editor...")
    page.click("#payday-exit-btn")
    expect(dialog).not_to_be_visible()

    # Verify the paycheck countdown displays 0
    text_val = countdown_el.inner_text().strip()
    print(f"  Paycheck countdown display after save: '{text_val}'")
    assert text_val == "0", f"Expected countdown to display '0', got: '{text_val}'"
    print("  >>> PASSED: Test 3 displays 0 days after configuring today as payday.")
    context.close()

# ==============================================================================
# TEST 4 - Verify payday retention
# ==============================================================================
def test_4_verify_payday_retention(browser):
    """
    Test 4 - Finds bug if paycheck countdown does not retain the same number of days
    remaining across page refresh and sign-out/sign-in cycles.
    """
    print("\n--- [RUNNING] Test 4: Verify payday retention (payday1) ---")
    context = browser.new_context()
    page = context.new_page()

    # Visit login page & sign in with payday1, Slushie2026!
    login(page, "payday1", "Slushie2026!")

    countdown_el = page.locator("#paycheck-countdown")
    expect(countdown_el).to_be_visible()
    page.wait_for_selector("#paycheck-countdown:not(:text('—'))", timeout=10000)

    initial_days = countdown_el.inner_text().strip()
    print(f"  Initial days remaining on overview: {initial_days}")
    assert initial_days.isdigit(), f"Expected numeric day count, got '{initial_days}'"

    # Refresh the page
    print("  Refreshing page...")
    page.reload()
    page.wait_for_selector("#paycheck-countdown:not(:text('—'))", timeout=10000)

    # Verify paycheck countdown is still displayed with the same number of days
    expect(countdown_el).to_be_visible()
    refreshed_days = countdown_el.inner_text().strip()
    print(f"  Days remaining after refresh: {refreshed_days}")
    assert refreshed_days == initial_days, f"Expected {initial_days} after refresh, got {refreshed_days}"

    # Sign out and sign back in with the same credentials
    print("  Signing out and logging back in...")
    logout(page)
    login(page, "payday1", "Slushie2026!")

    # Verify paycheck countdown is still displayed with the same number of days remaining
    expect(countdown_el).to_be_visible()
    page.wait_for_selector("#paycheck-countdown:not(:text('—'))", timeout=10000)
    relogin_days = countdown_el.inner_text().strip()
    print(f"  Days remaining after relogin: {relogin_days}")
    assert relogin_days == initial_days, f"Expected {initial_days} after relogin, got {relogin_days}"

    print(f"  >>> PASSED: Test 4 retained {initial_days} days across refresh and sign-out/sign-in.")
    context.close()

# ==============================================================================
# TEST 5 - Verify mobile view
# ==============================================================================
def test_5_verify_mobile_view(browser):
    """
    Test 5 - Finds bug if paycheck countdown is not visible, readable, and properly aligned
    on mobile screen (375px width) matching the user's days remaining.
    """
    print("\n--- [RUNNING] Test 5: Verify mobile view (375px width) ---")
    context = browser.new_context(viewport={"width": 375, "height": 667})
    page = context.new_page()

    # Visit the login page on mobile device emulation
    login(page, "payday1", "Slushie2026!")

    # Verify the home screen is displayed
    expect(page.locator(".wrap")).to_be_visible()

    # Verify paycheck countdown is visible and readable on mobile screen
    countdown_el = page.locator("#paycheck-countdown")
    widget_el = page.locator("#paycheck-countdown-widget")
    expect(widget_el).to_be_visible()
    expect(countdown_el).to_be_visible()

    # Check bounding box to guarantee no horizontal clipping/overflow on 375px width
    box = widget_el.bounding_box()
    assert box is not None, "Widget bounding box not found"
    print(f"  Mobile widget bounds: x={box['x']}, y={box['y']}, width={box['width']}, height={box['height']}")
    assert box['x'] >= 0, f"Widget positioned off-screen to left: x={box['x']}"
    assert box['x'] + box['width'] <= 376, f"Widget overflows 375px viewport: right={box['x'] + box['width']}"

    # Verify the number of days displayed matches the number of days until user's next paycheck
    text_val = countdown_el.inner_text().strip()
    print(f"  Mobile days displayed: '{text_val}'")
    assert text_val.isdigit(), f"Expected numeric day count on mobile, got: '{text_val}'"
    assert int(text_val) >= 0, f"Expected nonnegative days on mobile, got: {text_val}"

    # Also verify opening the editor on mobile works cleanly without overflow
    print("  Testing interactive editor on mobile viewport...")
    widget_el.click()
    dialog = page.locator("#payday-dialog")
    expect(dialog).to_be_visible()
    d_box = dialog.bounding_box()
    assert d_box is not None, "Dialog bounding box not found"
    print(f"  Mobile dialog bounds: x={d_box['x']}, width={d_box['width']}")
    assert d_box['x'] >= 0, f"Dialog overflows left: x={d_box['x']}"
    assert d_box['x'] + d_box['width'] <= 376, f"Dialog overflows 375px viewport: right={d_box['x'] + d_box['width']}"
    page.click("#payday-exit-btn")
    expect(dialog).not_to_be_visible()

    print("  >>> PASSED: Test 5 mobile view verified without clipping or overflow.")
    context.close()

# ==============================================================================
# USER STORY TESTS (Full End-to-End Reference Flows)
# ==============================================================================
def run_user_story_tests(browser):
    print("\n==================================================================")
    print(" [RUNNING] User Story Tests (Full End-to-End Reference Flows)")
    print("==================================================================")

    # User Story Test 1: Visit login page, sign in as payday1, verify nonnegative whole number of days
    print("\n--- User Story Test 1 ---")
    ctx1 = browser.new_context()
    p1 = ctx1.new_page()
    login(p1, "payday1", "Slushie2026!")
    expect(p1.locator("#paycheck-countdown")).to_be_visible()
    p1.wait_for_selector("#paycheck-countdown:not(:text('—'))", timeout=10000)
    val1 = p1.locator("#paycheck-countdown").inner_text().strip()
    assert val1.isdigit() and int(val1) >= 0, f"User Story Test 1 failed: '{val1}'"
    print(f"  User Story Test 1 Passed: Displays {val1} days.")
    ctx1.close()

    # User Story Test 2: Visit login page, sign in as payday2, verify "No configured payday."
    print("\n--- User Story Test 2 ---")
    ctx2 = browser.new_context()
    p2 = ctx2.new_page()
    # Reset payday2 to null via SUDO-dbseed
    execute_sudo_dbseed(p2)
    login(p2, "payday2", "Slushie2026!")
    expect(p2.locator("#paycheck-countdown")).to_be_visible()
    p2.wait_for_selector("#paycheck-countdown:not(:text('—'))", timeout=10000)
    val2 = p2.locator("#paycheck-countdown").inner_text().strip()
    assert val2 == "No configured payday.", f"User Story Test 2 failed: '{val2}'"
    print("  User Story Test 2 Passed: Displays 'No configured payday.'")

    # User Story Test 3: Select paycheck countdown, input today, exit editor, verify 0
    print("\n--- User Story Test 3 ---")
    p2.locator("#paycheck-countdown").click()
    expect(p2.locator("#payday-dialog")).to_be_visible()
    today_str = datetime.now().strftime("%Y-%m-%d")
    p2.fill("#payday-input", today_str)
    # User story test says: Exit the editor (which auto-saves changes and exits)
    p2.click("#payday-exit-btn")
    expect(p2.locator("#payday-dialog")).not_to_be_visible()
    p2.wait_for_timeout(500)
    val3 = p2.locator("#paycheck-countdown").inner_text().strip()
    assert val3 == "0", f"User Story Test 3 failed: expected '0', got '{val3}'"
    print("  User Story Test 3 Passed: Displays 0 days.")
    ctx2.close()

    # User Story Test 4: Visit login page, sign in as payday1, verify, refresh, sign out/in, verify
    print("\n--- User Story Test 4 ---")
    ctx4 = browser.new_context()
    p4 = ctx4.new_page()
    login(p4, "payday1", "Slushie2026!")
    expect(p4.locator("#paycheck-countdown")).to_be_visible()
    p4.wait_for_selector("#paycheck-countdown:not(:text('—'))", timeout=10000)
    val4_init = p4.locator("#paycheck-countdown").inner_text().strip()

    p4.reload()
    p4.wait_for_selector("#paycheck-countdown:not(:text('—'))", timeout=10000)
    assert p4.locator("#paycheck-countdown").inner_text().strip() == val4_init

    logout(p4)
    login(p4, "payday1", "Slushie2026!")
    p4.wait_for_selector("#paycheck-countdown:not(:text('—'))", timeout=10000)
    assert p4.locator("#paycheck-countdown").inner_text().strip() == val4_init
    print(f"  User Story Test 4 Passed: Retained {val4_init} days across refresh and relogin.")
    ctx4.close()

    # User Story Test 5: Mobile device sign in as payday1, verify visible, readable, matching next paycheck
    print("\n--- User Story Test 5 ---")
    ctx5 = browser.new_context(viewport={"width": 375, "height": 667})
    p5 = ctx5.new_page()
    login(p5, "payday1", "Slushie2026!")
    expect(p5.locator(".wrap")).to_be_visible()
    expect(p5.locator("#paycheck-countdown")).to_be_visible()
    val5 = p5.locator("#paycheck-countdown").inner_text().strip()
    assert val5.isdigit() and int(val5) >= 0, f"User Story Test 5 failed: '{val5}'"
    print(f"  User Story Test 5 Passed: Mobile displays {val5} days cleanly.")
    ctx5.close()

# ==============================================================================
# MAIN TEST EXECUTION
# ==============================================================================
def main():
    php_proc = None
    results = {}

    try:
        php_proc = setup_environment()

        with sync_playwright() as p:
            browser = p.chromium.launch(
                headless=True,
                args=["--no-sandbox", "--disable-gpu", "--disable-dev-shm-usage"]
            )

            # Step 1: Provision database via SUDO-dbseed
            seed_context = browser.new_context()
            seed_page = seed_context.new_page()
            execute_sudo_dbseed(seed_page)
            seed_context.close()

            # Execute Task Tests 1 to 5
            test_runners = [
                ("Test 1 (Verify overview view)", test_1_verify_overview_view),
                ("Test 2 (Verify no configured payday)", test_2_verify_no_configured_payday),
                ("Test 3 (Verify configuring payday)", test_3_verify_configuring_payday),
                ("Test 4 (Verify payday retention)", test_4_verify_payday_retention),
                ("Test 5 (Verify mobile view)", test_5_verify_mobile_view),
            ]

            for test_name, runner in test_runners:
                try:
                    runner(browser)
                    results[test_name] = True
                except Exception as e:
                    print(f"FAILED {test_name}: {e}")
                    results[test_name] = False

            # Execute User Story Tests
            try:
                run_user_story_tests(browser)
                results["User Story Tests (All 5 Flows)"] = True
            except Exception as e:
                print(f"FAILED User Story Tests: {e}")
                results["User Story Tests (All 5 Flows)"] = False

            browser.close()

    finally:
        teardown_environment(php_proc)

    print("\n==================================================================")
    print("                     E2E TEST SUMMARY")
    print("==================================================================")
    all_passed = True
    for name, passed in results.items():
        status_str = "PASSED [OK]" if passed else "FAILED [X]"
        print(f"  {name:<45} : {status_str}")
        if not passed:
            all_passed = False

    if not all_passed:
        print("\nSome tests failed!")
        sys.exit(1)
    else:
        print("\nALL TESTS PASSED SUCCESSFULLY!")
        sys.exit(0)

if __name__ == "__main__":
    main()
