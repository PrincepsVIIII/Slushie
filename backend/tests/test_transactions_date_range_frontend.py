#!/usr/bin/env python3
"""
Automated E2E UI Test Suite for "Date Range Filter on Transactions page" Frontend Feature.
Conforms strictly to CSE Software Development Standards.

Test Cases Covered:
- Test 1 - The date filter is missing or has the wrong fields
- Test 2 - The page sends the wrong dates to the server
- Test 3 - The filtered transactions or total display wrong
- Test 4 - An empty date range shows a blank list instead of a message
- Test 5 - A start date after the end date is sent to the server
- Test 6 - Only one date is sent to the server
- Test 7 - Clear doesn’t reset the boxes or reload the full list
- Test 8 - A broken server response crashes the page
- Test 9 - A merchant name with HTML in it runs as code on the page
- Test 10 - The date filter breaks the layout on desktop, tablet, or mobile screen sizes
- User Story Tests (Live End-to-End against seeded database):
  - User Story Test 1: Range filtering October 2026, verify 3 rows ($50.00), Clear back to 5 ($95.00)
  - User Story Test 2: One-day range 10/15/2026 to 10/15/2026, verify 1 row Shell ($15.00)
  - User Story Test 3: Empty range 01/01/2026 to 01/31/2026, verify empty state and $0.00, Clear back to 5
  - User Story Test 4: Inverted dates 10/31/2026 to 10/01/2026, verify error and list remains intact
  - User Story Test 5: Missing one date (start only and end only), verify error and list remains intact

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

os.environ.setdefault("PLAYWRIGHT_BROWSERS_PATH", "/home/anthony/.var/app/com.visualstudio.code/cache/ms-playwright")

from playwright.sync_api import sync_playwright, expect

def find_repo_root() -> Path:
    curr = Path(__file__).resolve().parent
    while curr != curr.parent:
        if (curr / "backend").is_dir() and (curr / "db").is_dir():
            return curr
        curr = curr.parent
    return Path(__file__).resolve().parent

REPO_DIR = find_repo_root()
TEST_DB_DIR = Path("/tmp/slushie_date_range_fe_test_db_dir")
TEST_SOCKET = "/tmp/slushie_date_range_fe_test_db.sock"
TEST_PORT = 3307
HTTP_PORT = 8000
BASE_URL = f"http://127.0.0.1:{HTTP_PORT}"
CONFIG_FILE = REPO_DIR / "config.php"

ORIGINAL_CONFIG = None
if CONFIG_FILE.exists():
    ORIGINAL_CONFIG = CONFIG_FILE.read_text()

HAS_FLATPAK = shutil.which("flatpak-spawn") is not None

def run_cmd(cmd, check=True, host=True):
    if host and HAS_FLATPAK:
        full_cmd = ["flatpak-spawn", "--host", "bash", "-c", cmd]
    else:
        full_cmd = ["bash", "-c", cmd]
    res = subprocess.run(full_cmd, stdout=subprocess.PIPE, stderr=subprocess.PIPE, text=True)
    if check and res.returncode != 0:
        raise RuntimeError(f"Command failed ({res.returncode}): {cmd}\nOutput: {res.stdout}\nError: {res.stderr}")
    return res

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

    print(f"Starting MariaDB daemon on port {TEST_PORT}...")
    mysqld_cmd = (
        f"/opt/lampp/sbin/mysqld --no-defaults --user=$(whoami) --datadir={TEST_DB_DIR} "
        f"--port={TEST_PORT} --socket={TEST_SOCKET} --bind-address=127.0.0.1"
    )
    if HAS_FLATPAK:
        subprocess.Popen(["flatpak-spawn", "--host", "bash", "-c", mysqld_cmd])
    else:
        subprocess.Popen(["bash", "-c", mysqld_cmd])

    if not wait_for_port(TEST_PORT, timeout=25):
        raise RuntimeError(f"Failed to start test MySQL/MariaDB daemon on port {TEST_PORT}")
    print(f"MariaDB test server running on port {TEST_PORT}")

    print("Creating test database and user...")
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
    print("Importing base database schema (db/schema.sql)...")
    schema_sql_path = REPO_DIR / "db" / "schema.sql"
    run_cmd(f"/opt/lampp/bin/mysql -u slushie_test -ptestpass --socket={TEST_SOCKET} slushie_test_db < '{schema_sql_path}'", host=True)

    # Write temporary config.php
    config_content = f"""<?php
define('DB_HOST', '127.0.0.1');
define('DB_PORT', {TEST_PORT});
define('DB_NAME', 'slushie_test_db');
define('DB_USER', 'slushie_test');
define('DB_PASS', 'testpass');
"""
    CONFIG_FILE.write_text(config_content)
    print("Created temporary config.php.")

    # Start PHP built-in server with router.php
    subprocess.run(["pkill", "-f", f"php.*{HTTP_PORT}"], stderr=subprocess.DEVNULL)
    wait_for_port_closed(HTTP_PORT, timeout=5)

    php_bin = "/home/anthony/.gemini/antigravity/bin/php" if os.path.exists("/home/anthony/.gemini/antigravity/bin/php") else "php"
    php_proc = subprocess.Popen([php_bin, "-S", f"127.0.0.1:{HTTP_PORT}", "router.php"], cwd=str(REPO_DIR), stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
    if not wait_for_port(HTTP_PORT, timeout=10):
        raise RuntimeError("PHP built-in server failed to start")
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

    run_cmd(f"/opt/lampp/bin/mysqladmin -u $(whoami) --socket={TEST_SOCKET} shutdown 2>/dev/null || true", check=False, host=True)
    run_cmd(f"pkill -f 'mysqld.*{TEST_PORT}' 2>/dev/null || true", check=False, host=True)
    wait_for_port_closed(TEST_PORT, timeout=5)

    if ORIGINAL_CONFIG is not None:
        CONFIG_FILE.write_text(ORIGINAL_CONFIG)
        print("Restored original config.php.")
    elif CONFIG_FILE.exists():
        CONFIG_FILE.unlink()
        print("Removed temporary config.php.")

    if TEST_DB_DIR.exists():
        run_cmd(f"rm -rf {TEST_DB_DIR}", host=True)
    if Path(TEST_SOCKET).exists():
        run_cmd(f"rm -f {TEST_SOCKET}", host=True)
    print("Completely deleted temporary test database files.")
    print("Teardown finished.")

def execute_sudo_dbseed(page):
    """Executes SUDO-dbseed via login page to populate range117 and 5 transactions."""
    page.goto(f"{BASE_URL}/frontend/login.php")
    page.wait_for_selector("#login-form", timeout=10000)
    page.fill("#username", "SUDO-dbseed")
    page.fill("#password", "TeamSlushie!")
    page.click("button[type='submit']")
    page.wait_for_selector("#form-message:not([hidden])", timeout=10000)
    page.wait_for_timeout(500)

def login_range117(page):
    page.goto(f"{BASE_URL}/frontend/login.php")
    page.wait_for_selector("#login-form", timeout=10000)
    page.fill("#username", "range117")
    page.fill("#password", "Range117Pass!")
    page.click("button[type='submit']")
    page.wait_for_url("**/overview.php*", timeout=15000)
    page.wait_for_selector(".wrap", timeout=10000)

def goto_transactions(page):
    page.goto(f"{BASE_URL}/transactions.php")
    page.wait_for_selector(".tx-date-filter", timeout=10000)
    page.wait_for_selector("#total-spent", timeout=10000)
    page.wait_for_timeout(400)

def is_color_red(color_str: str) -> bool:
    """Checks if CSS color string is in red spectrum."""
    if not color_str:
        return False
    color_lower = color_str.lower()
    if "red" in color_lower:
        return True
    if color_lower.startswith("rgb"):
        import re
        nums = [int(n) for n in re.findall(r"\d+", color_str)[:3]]
        if len(nums) == 3:
            r, g, b = nums
            return r > 120 and r > g * 1.3 and r > b * 1.3
    return False

# ==============================================================================
# TEST 1 - The date filter is missing or has the wrong fields
# ==============================================================================
def test_1(page):
    print("\n--- Test 1 - The date filter is missing or has the wrong fields ---")
    login_range117(page)
    goto_transactions(page)

    from_input = page.locator("#filter-start, input[name='start']")
    to_input = page.locator("#filter-end, input[name='end']")
    from_label = page.locator("label[for='filter-start'], label:has-text('From')").first
    to_label = page.locator("label[for='filter-end'], label:has-text('To')").first
    apply_btn = page.locator("#btn-filter-apply, button:has-text('Apply')").first
    clear_btn = page.locator("#btn-filter-clear, button:has-text('Clear')").first

    expect(from_input).to_be_visible()
    expect(to_input).to_be_visible()
    expect(from_label).to_be_visible()
    expect(to_label).to_be_visible()
    expect(apply_btn).to_be_visible()
    expect(clear_btn).to_be_visible()

    assert from_label.text_content().strip() == "From", "From label mismatch"
    assert to_label.text_content().strip() == "To", "To label mismatch"
    assert apply_btn.text_content().strip() == "Apply", "Apply button mismatch"
    assert clear_btn.text_content().strip() == "Clear", "Clear button mismatch"

    assert from_input.get_attribute("type") == "date", f"Expected type='date' for From, got {from_input.get_attribute('type')}"
    assert to_input.get_attribute("type") == "date", f"Expected type='date' for To, got {to_input.get_attribute('type')}"
    assert "primary" in apply_btn.get_attribute("class"), "Apply button should have 'primary' class"

    from_input.click()
    print(" -> PASS: All date filter fields, labels, buttons, and type='date' present.")

# ==============================================================================
# TEST 2 - The page sends the wrong dates to the server
# ==============================================================================
def test_2(page):
    print("\n--- Test 2 - The page sends the wrong dates to the server ---")
    goto_transactions(page)

    from_input = page.locator("#filter-start")
    to_input = page.locator("#filter-end")
    from_input.fill("2026-10-01")
    to_input.fill("2026-10-31")

    dispatched_urls = []
    def handle_request(route, request):
        if "api/transactions.php" in request.url:
            dispatched_urls.append(request.url)
        route.continue_()

    page.route("**/api/transactions.php*", handle_request)
    page.click("#btn-filter-apply")
    page.wait_for_timeout(1000)
    page.unroute("**/api/transactions.php*")

    assert len(dispatched_urls) > 0, "No request was dispatched to api/transactions.php on Apply!"
    target_url = dispatched_urls[-1]
    print(f" -> Dispatched URL: {target_url}")
    assert "start=2026-10-01" in target_url, f"Expected start=2026-10-01 in URL: {target_url}"
    assert "end=2026-10-31" in target_url, f"Expected end=2026-10-31 in URL: {target_url}"
    print(" -> PASS: Outgoing network request contains exactly start=2026-10-01 and end=2026-10-31.")

# ==============================================================================
# TEST 3 - The filtered transactions or total display wrong
# ==============================================================================
def test_3(page):
    print("\n--- Test 3 - The filtered transactions or total display wrong ---")
    goto_transactions(page)

    page.fill("#filter-start", "2026-10-01")
    page.fill("#filter-end", "2026-10-31")

    mock_response = [
        {"id": "3", "date": "2026-10-31", "merchant": "Tim Hortons", "amount": "10.00", "currency": "USD", "category": "Dining", "description": None, "isSpending": True},
        {"id": "2", "date": "2026-10-15", "merchant": "Shell", "amount": "15.00", "currency": "USD", "category": "Transport", "description": None, "isSpending": True},
        {"id": "1", "date": "2026-10-01", "merchant": "Target", "amount": "25.00", "currency": "USD", "category": "Shopping", "description": None, "isSpending": True}
    ]

    page.route(
        "**/api/transactions.php?*start=2026-10-01*end=2026-10-31*",
        lambda route: route.fulfill(
            status=200,
            content_type="application/json",
            body=json.dumps(mock_response)
        )
    )

    page.click("#btn-filter-apply")
    page.wait_for_timeout(600)
    page.unroute("**/api/transactions.php?*start=2026-10-01*end=2026-10-31*")

    rows = page.locator("#tx-body tr").all()
    assert len(rows) == 3, f"Expected 3 rows, found {len(rows)}"

    r1_text = rows[0].text_content()
    r2_text = rows[1].text_content()
    r3_text = rows[2].text_content()

    assert "Tim Hortons" in r1_text and "10.00" in r1_text, f"Row 1 mismatch: {r1_text}"
    assert "Shell" in r2_text and "15.00" in r2_text, f"Row 2 mismatch: {r2_text}"
    assert "Target" in r3_text and "25.00" in r3_text, f"Row 3 mismatch: {r3_text}"

    total_spent_text = page.locator("#total-spent").text_content().strip()
    count_text = page.locator("#tx-count").text_content().strip()

    assert "50.00" in total_spent_text, f"Expected $50.00 in Total spent, got: {total_spent_text}"
    assert count_text == "Showing 3 of 3 transactions", f"Expected 'Showing 3 of 3 transactions', got '{count_text}'"
    print(" -> PASS: 3 rows in correct order, Total spent $50.00, count Showing 3 of 3 transactions.")

# ==============================================================================
# TEST 4 - An empty date range shows a blank list instead of a message
# ==============================================================================
def test_4(page):
    print("\n--- Test 4 - An empty date range shows a blank list instead of a message ---")
    goto_transactions(page)

    page.fill("#filter-start", "2026-01-01")
    page.fill("#filter-end", "2026-01-31")

    page.route(
        "**/api/transactions.php?*start=*end=*",
        lambda route: route.fulfill(
            status=200,
            content_type="application/json",
            body="[]"
        )
    )

    page.click("#btn-filter-apply")
    page.wait_for_timeout(600)
    page.unroute("**/api/transactions.php?*start=*end=*")

    visible_rows = page.locator("#tx-body tr").count()
    assert visible_rows == 0, f"Expected 0 transaction rows, found {visible_rows}"

    empty_el = page.locator("#tx-empty, :text('No transactions in this date range.')").first
    expect(empty_el).to_be_visible()
    assert "No transactions in this date range." in empty_el.text_content(), f"Unexpected empty message: {empty_el.text_content()}"

    total_spent_text = page.locator("#total-spent").text_content().strip()
    assert "0.00" in total_spent_text, f"Expected $0.00 in Total spent, got: {total_spent_text}"
    print(" -> PASS: No rows, 'No transactions in this date range.' displayed, Total spent $0.00.")

# ==============================================================================
# TEST 5 - A start date after the end date is sent to the server
# ==============================================================================
def test_5(page):
    print("\n--- Test 5 - A start date after the end date is sent to the server ---")
    goto_transactions(page)

    page.fill("#filter-start", "2026-10-31")
    page.fill("#filter-end", "2026-10-01")

    requests_sent = []
    def track_request(route, request):
        if "api/transactions.php" in request.url:
            requests_sent.append(request.url)
        route.continue_()

    page.route("**/api/transactions.php*", track_request)
    page.click("#btn-filter-apply")
    page.wait_for_timeout(500)
    page.unroute("**/api/transactions.php*")

    err_el = page.locator(':text("Your start date must be on or before your end date.")').first
    expect(err_el).to_be_visible()
    err_color = err_el.evaluate("el => window.getComputedStyle(el).color")
    assert is_color_red(err_color), f"Expected error to be red, got color: {err_color}"

    assert len(requests_sent) == 0, f"Expected NO request to be dispatched, but got: {requests_sent}"
    print(" -> PASS: Blocked request, error 'Your start date must be on or before your end date.' shown in red.")

# ==============================================================================
# TEST 6 - Only one date is sent to the server
# ==============================================================================
def test_6(page):
    print("\n--- Test 6 - Only one date is sent to the server ---")
    goto_transactions(page)

    requests_sent = []
    def track_request(route, request):
        if "api/transactions.php" in request.url:
            requests_sent.append(request.url)
        route.continue_()

    page.route("**/api/transactions.php*", track_request)

    # 1. Type 10/01/2026 in From, leave To empty, click Apply
    page.fill("#filter-start", "2026-10-01")
    page.fill("#filter-end", "")
    page.click("#btn-filter-apply")
    page.wait_for_timeout(500)

    err_el = page.locator(':text("Choose both a start date and an end date.")').first
    expect(err_el).to_be_visible()
    err_color = err_el.evaluate("el => window.getComputedStyle(el).color")
    assert is_color_red(err_color), f"Expected error to be red, got color: {err_color}"
    assert len(requests_sent) == 0, f"Expected NO request, but got: {requests_sent}"

    # 2. Delete date in From, type 10/31/2026 in To, click Apply
    page.fill("#filter-start", "")
    page.fill("#filter-end", "2026-10-31")
    page.click("#btn-filter-apply")
    page.wait_for_timeout(500)

    expect(err_el).to_be_visible()
    err_color = err_el.evaluate("el => window.getComputedStyle(el).color")
    assert is_color_red(err_color), f"Expected error to be red, got color: {err_color}"
    assert len(requests_sent) == 0, f"Expected NO request, but got: {requests_sent}"

    page.unroute("**/api/transactions.php*")
    print(" -> PASS: Missing date blocked request, error 'Choose both a start date and an end date.' shown in red.")

# ==============================================================================
# TEST 7 - Clear doesn’t reset the boxes or reload the full list
# ==============================================================================
def test_7(page):
    print("\n--- Test 7 - Clear doesn’t reset the boxes or reload the full list ---")
    goto_transactions(page)

    page.fill("#filter-start", "2026-10-01")
    page.fill("#filter-end", "2026-10-31")

    requests_sent = []
    def track_clear_request(route, request):
        if "api/transactions.php" in request.url:
            requests_sent.append({"url": request.url, "method": request.method})
        route.continue_()

    page.route("**/api/transactions.php*", track_clear_request)
    page.click("#btn-filter-clear")
    page.wait_for_timeout(1000)
    page.unroute("**/api/transactions.php*")

    from_val = page.locator("#filter-start").input_value()
    to_val = page.locator("#filter-end").input_value()
    assert from_val == "", f"Expected From box to be empty, got: '{from_val}'"
    assert to_val == "", f"Expected To box to be empty, got: '{to_val}'"

    assert len(requests_sent) == 1, f"Expected exactly 1 request on Clear, got {len(requests_sent)}: {requests_sent}"
    req = requests_sent[0]
    assert req["method"] == "GET", f"Expected GET method, got {req['method']}"
    assert "start=" not in req["url"] and "end=" not in req["url"], f"URL should not contain start/end: {req['url']}"
    print(f" -> PASS: Clear reset inputs and dispatched GET {req['url']}")

# ==============================================================================
# TEST 8 - A broken server response crashes the page
# ==============================================================================
def test_8(page):
    print("\n--- Test 8 - A broken server response crashes the page ---")
    goto_transactions(page)

    initial_row_count = page.locator("#tx-body tr").count()
    assert initial_row_count > 0, "Initial transaction rows should be present"

    page.fill("#filter-start", "2026-10-01")
    page.fill("#filter-end", "2026-10-31")

    page.route(
        "**/api/transactions.php?*start=*end=*",
        lambda route: route.fulfill(
            status=200,
            content_type="application/json",
            body='[{"id":'
        )
    )

    page.click("#btn-filter-apply")
    page.wait_for_timeout(600)
    page.unroute("**/api/transactions.php?*start=*end=*")

    err_el = page.locator(':text("Could not load your transactions right now.")').first
    expect(err_el).to_be_visible()
    err_color = err_el.evaluate("el => window.getComputedStyle(el).color")
    assert is_color_red(err_color), f"Expected error to be red, got color: {err_color}"

    current_row_count = page.locator("#tx-body tr").count()
    assert current_row_count == initial_row_count, f"Expected rows intact ({initial_row_count}), got {current_row_count}"
    expect(page.locator("#search-form")).to_be_visible()
    expect(page.locator("#total-spent")).to_be_visible()
    print(" -> PASS: Malformed JSON handled gracefully, error shown in red, layout intact.")

# ==============================================================================
# TEST 9 - A merchant name with HTML in it runs as code on the page
# ==============================================================================
def test_9(page):
    print("\n--- Test 9 - A merchant name with HTML in it runs as code on the page ---")
    goto_transactions(page)

    alert_triggered = []
    page.on("dialog", lambda dialog: alert_triggered.append(dialog.message))

    page.fill("#filter-start", "2026-10-15")
    page.fill("#filter-end", "2026-10-15")

    mock_xss_response = [
        {"id": "2", "date": "2026-10-15", "merchant": "<script>alert(1)</script>", "amount": "15.00", "currency": "USD", "category": "Transport", "description": None, "isSpending": True}
    ]

    page.route(
        "**/api/transactions.php?*start=*end=*",
        lambda route: route.fulfill(
            status=200,
            content_type="application/json",
            body=json.dumps(mock_xss_response)
        )
    )

    page.click("#btn-filter-apply")
    page.wait_for_timeout(600)
    page.unroute("**/api/transactions.php?*start=*end=*")

    assert len(alert_triggered) == 0, f"XSS alert pop-up was triggered! {alert_triggered}"

    rows = page.locator("#tx-body tr").all()
    assert len(rows) == 1, f"Expected exactly 1 row, got {len(rows)}"
    merchant_el = rows[0].locator(".tx-merchant")
    assert merchant_el.text_content().strip() == "<script>alert(1)</script>", f"Merchant text mismatch: {merchant_el.text_content()}"
    assert "15.00" in rows[0].text_content(), f"Amount $15.00 not found in row: {rows[0].text_content()}"
    print(" -> PASS: No alert triggered, exact text <script>alert(1)</script> rendered harmlessly.")

# ==============================================================================
# TEST 10 - The date filter breaks the layout on desktop, tablet, or mobile screen sizes
# ==============================================================================
def test_10(page):
    print("\n--- Test 10 - The date filter breaks the layout on desktop, tablet, or mobile screen sizes ---")
    goto_transactions(page)

    # 1. Desktop 1440px
    page.set_viewport_size({"width": 1440, "height": 900})
    page.wait_for_timeout(300)

    from_box = page.locator("#filter-start").bounding_box()
    to_box = page.locator("#filter-end").bounding_box()
    apply_box = page.locator("#btn-filter-apply").bounding_box()
    clear_box = page.locator("#btn-filter-clear").bounding_box()

    assert from_box and to_box and apply_box and clear_box, "All elements must have bounding boxes"
    y_coords = [from_box["y"], to_box["y"], apply_box["y"], clear_box["y"]]
    max_y_diff = max(y_coords) - min(y_coords)
    assert max_y_diff < 40, f"Expected all filter elements in one row on 1440px desktop, y diff was {max_y_diff}"
    print(" -> PASS: Desktop 1440px layout sits in one row.")

    # 2. Tablet 768px
    page.set_viewport_size({"width": 768, "height": 1024})
    page.wait_for_timeout(300)
    # Menu is replaced by navbar (icon navbar active, text wordmark hidden)
    wordmark_visible = page.locator(".side .brand .wordmark").is_visible()
    assert not wordmark_visible, "Menu wordmark should be hidden and replaced by icon navbar at 768px"
    expect(page.locator(".side nav, .topbar").first).to_be_visible()
    expect(page.locator("#filter-start")).to_be_visible()
    expect(page.locator("#filter-end")).to_be_visible()
    expect(page.locator("#btn-filter-apply")).to_be_visible()
    expect(page.locator("#btn-filter-clear")).to_be_visible()
    print(" -> PASS: Tablet 768px layout fully visible with navbar.")

    # 3. Mobile 375px
    page.set_viewport_size({"width": 375, "height": 812})
    page.wait_for_timeout(300)

    from_box_m = page.locator("#filter-start").bounding_box()
    to_box_m = page.locator("#filter-end").bounding_box()
    apply_box_m = page.locator("#btn-filter-apply").bounding_box()
    clear_box_m = page.locator("#btn-filter-clear").bounding_box()

    assert from_box_m["y"] < to_box_m["y"], "From should be stacked above To on mobile"
    assert to_box_m["y"] < apply_box_m["y"], "To should be stacked above Apply on mobile"
    assert apply_box_m["y"] < clear_box_m["y"], "Apply should be stacked above Clear on mobile"

    has_horizontal_scroll = page.evaluate("() => document.documentElement.scrollWidth > document.documentElement.clientWidth")
    assert not has_horizontal_scroll, "Mobile viewport has horizontal scroll!"
    print(" -> PASS: Mobile 375px layout stacks vertically with no sideways scrolling.")

# ==============================================================================
# USER STORY TESTS (Live End-to-End against seeded database)
# ==============================================================================
def test_user_story_1(page):
    print("\n--- User Story Test 1: Full October 2026 range & Clear ---")
    page.set_viewport_size({"width": 1280, "height": 800})
    page.goto(f"{BASE_URL}/frontend/login.php")
    page.wait_for_selector("#login-form", timeout=10000)
    assert "Welcome back" in page.content()

    login_range117(page)
    assert "Overview" in page.content()

    page.click('a[href*="transactions.php"]')
    page.wait_for_url("**/transactions.php*", timeout=10000)
    page.wait_for_selector(".tx-date-filter", timeout=10000)
    page.wait_for_timeout(500)

    rows = page.locator("#tx-body tr").all()
    assert len(rows) == 5, f"Expected 5 transactions, got {len(rows)}"
    total_text = page.locator("#total-spent").text_content()
    assert "95.00" in total_text, f"Expected $95.00 in Total spent, got: {total_text}"

    page.fill("#filter-start", "2026-10-01")
    page.fill("#filter-end", "2026-10-31")
    page.click("#btn-filter-apply")
    page.wait_for_timeout(1000)

    rows_filtered = page.locator("#tx-body tr").all()
    assert len(rows_filtered) == 3, f"Expected 3 transactions, got {len(rows_filtered)}"
    body_text = page.locator("#tx-body").text_content()
    assert "Tim Hortons" in body_text and "10.00" in body_text
    assert "Shell" in body_text and "15.00" in body_text
    assert "Target" in body_text and "25.00" in body_text
    assert "Wegmans" not in body_text, "Wegmans should not be shown"
    assert "Starbucks" not in body_text, "Starbucks should not be shown"

    total_filtered = page.locator("#total-spent").text_content()
    assert "50.00" in total_filtered, f"Expected $50.00 in Total spent, got: {total_filtered}"

    page.click("#btn-filter-clear")
    page.wait_for_timeout(1000)

    assert page.locator("#filter-start").input_value() == ""
    assert page.locator("#filter-end").input_value() == ""
    assert page.locator("#tx-body tr").count() == 5
    assert "95.00" in page.locator("#total-spent").text_content()
    print(" -> PASS: User Story Test 1 passed completely.")

def test_user_story_2(page):
    print("\n--- User Story Test 2: One-day range (10/15/2026 to 10/15/2026) ---")
    goto_transactions(page)

    page.fill("#filter-start", "2026-10-15")
    page.fill("#filter-end", "2026-10-15")
    page.click("#btn-filter-apply")
    page.wait_for_timeout(1000)

    rows = page.locator("#tx-body tr").all()
    assert len(rows) == 1, f"Expected 1 transaction, got {len(rows)}"
    row_text = rows[0].text_content()
    assert "Shell" in row_text and "15.00" in row_text
    assert "15.00" in page.locator("#total-spent").text_content()
    print(" -> PASS: User Story Test 2 passed completely.")

def test_user_story_3(page):
    print("\n--- User Story Test 3: Empty range (01/01/2026 to 01/31/2026) ---")
    goto_transactions(page)

    page.fill("#filter-start", "2026-01-01")
    page.fill("#filter-end", "2026-01-31")
    page.click("#btn-filter-apply")
    page.wait_for_timeout(1000)

    assert page.locator("#tx-body tr").count() == 0
    empty_el = page.locator("#tx-empty").first
    expect(empty_el).to_be_visible()
    assert "No transactions in this date range." in empty_el.text_content()
    assert "0.00" in page.locator("#total-spent").text_content()

    page.click("#btn-filter-clear")
    page.wait_for_timeout(1000)
    assert page.locator("#tx-body tr").count() == 5
    assert "95.00" in page.locator("#total-spent").text_content()
    print(" -> PASS: User Story Test 3 passed completely.")

def test_user_story_4(page):
    print("\n--- User Story Test 4: Inverted dates (10/31/2026 to 10/01/2026) ---")
    goto_transactions(page)

    page.fill("#filter-start", "2026-10-31")
    page.fill("#filter-end", "2026-10-01")
    page.click("#btn-filter-apply")
    page.wait_for_timeout(500)

    err_el = page.locator(':text("Your start date must be on or before your end date.")').first
    expect(err_el).to_be_visible()
    assert page.locator("#tx-body tr").count() == 5
    assert "95.00" in page.locator("#total-spent").text_content()
    print(" -> PASS: User Story Test 4 passed completely.")

def test_user_story_5(page):
    print("\n--- User Story Test 5: Missing one date ---")
    goto_transactions(page)

    page.fill("#filter-start", "2026-10-01")
    page.fill("#filter-end", "")
    page.click("#btn-filter-apply")
    page.wait_for_timeout(500)

    err_el = page.locator(':text("Choose both a start date and an end date.")').first
    expect(err_el).to_be_visible()
    assert page.locator("#tx-body tr").count() == 5
    assert "95.00" in page.locator("#total-spent").text_content()

    page.fill("#filter-start", "")
    page.fill("#filter-end", "2026-10-31")
    page.click("#btn-filter-apply")
    page.wait_for_timeout(500)

    expect(err_el).to_be_visible()
    assert page.locator("#tx-body tr").count() == 5
    assert "95.00" in page.locator("#total-spent").text_content()
    print(" -> PASS: User Story Test 5 passed completely.")

def main():
    php_proc = setup_environment()
    test_results = {}

    try:
        with sync_playwright() as p:
            browser = p.chromium.launch(headless=True)
            page = browser.new_page()

            print("\n--- [AUTO-SEED] Executing SUDO-dbseed routine ---")
            execute_sudo_dbseed(page)
            print(" -> SUDO-dbseed executed successfully.")

            tests = [
                ("Test 1 - Filter UI fields and attributes", test_1),
                ("Test 2 - Date query parameters dispatch", test_2),
                ("Test 3 - Filtered list, total, and count display", test_3),
                ("Test 4 - Empty date range message and $0.00 total", test_4),
                ("Test 5 - Inverted dates error validation", test_5),
                ("Test 6 - Missing single date error validation", test_6),
                ("Test 7 - Clear reset inputs and full reload", test_7),
                ("Test 8 - Graceful error handling for broken response", test_8),
                ("Test 9 - XSS payload rendering safety", test_9),
                ("Test 10 - Responsive layout across viewports", test_10),
                ("User Story Test 1 - Full October range & Clear", test_user_story_1),
                ("User Story Test 2 - One-day range", test_user_story_2),
                ("User Story Test 3 - Empty date range", test_user_story_3),
                ("User Story Test 4 - Inverted dates retention", test_user_story_4),
                ("User Story Test 5 - Partial date inputs retention", test_user_story_5),
            ]

            for name, fn in tests:
                try:
                    fn(page)
                    test_results[name] = True
                except Exception as e:
                    print(f"FAILED {name}: {e}")
                    test_results[name] = False

            page.close()
            browser.close()

    finally:
        teardown_environment(php_proc)

    print("\n" + "=" * 80)
    print("FINAL TEST EXECUTION SUMMARY:")
    print("=" * 80)
    all_passed = True
    for test_name, passed in test_results.items():
        status_str = "PASS" if passed else "FAIL"
        print(f"[{status_str}] {test_name}")
        if not passed:
            all_passed = False

    print("=" * 80)
    if all_passed:
        print("ALL TESTS PASSED SUCCESSFULLY WITH ZERO ERRORS!")
        sys.exit(0)
    else:
        print("SOME TESTS FAILED! PLEASE REVIEW LOGS ABOVE.")
        sys.exit(1)

if __name__ == "__main__":
    main()
