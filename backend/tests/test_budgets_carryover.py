#!/usr/bin/env python3
"""
Automated test suite for Budget Carryover backend API feature.
Spins up isolated temporary MySQL test database, triggers SUDO-dbseed,
runs PHP server with router.php, tests all 4 specified backend test cases
(as well as carry87 and new87 user stories), and completely tears down the test environment.
"""

import os
import sys
import time
import socket
import json
import subprocess
import urllib.request
import urllib.error
import urllib.parse
import http.cookiejar
from pathlib import Path

def _find_repo_root():
    curr = Path(__file__).resolve().parent
    while curr != curr.parent:
        if (curr / "backend").is_dir() and (curr / "db").is_dir():
            return curr
        curr = curr.parent
    return Path(__file__).resolve().parent

REPO_DIR = _find_repo_root()
TEST_DB_DIR = Path("/tmp/slushie_budget_test_db_dir")
TEST_SOCKET = "/tmp/slushie_budget_test_db.sock"
TEST_PORT = 3307
BASE_URL = "http://127.0.0.1:8000"
CONFIG_FILE = REPO_DIR / "config.php"

ORIGINAL_CONFIG = None
if CONFIG_FILE.exists():
    ORIGINAL_CONFIG = CONFIG_FILE.read_text()

def run_cmd(cmd, check=True, host=True):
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

class NoRedirectHandler(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, req, fp, code, msg, headers, newurl):
        return None
    def http_error_302(self, req, fp, code, msg, headers):
        return fp
    http_error_301 = http_error_302
    http_error_303 = http_error_302
    http_error_307 = http_error_302

def create_client():
    cj = http.cookiejar.CookieJar()
    opener = urllib.request.build_opener(NoRedirectHandler(), urllib.request.HTTPCookieProcessor(cj))
    return opener, cj

def login_user(opener, username, password):
    login_body = urllib.parse.urlencode({
        "username": username,
        "password": password
    }).encode("utf-8")
    req = urllib.request.Request(
        f"{BASE_URL}/api/login.php",
        data=login_body,
        headers={"Content-Type": "application/x-www-form-urlencoded"},
        method="POST"
    )
    try:
        resp = opener.open(req)
        return getattr(resp, "status", getattr(resp, "code", None))
    except urllib.error.HTTPError as err:
        return err.code

def setup_test_db():
    print("--- [SETUP] Provisioning isolated test database ---")
    run_cmd(f"pkill -f 'mysqld.*{TEST_PORT}' 2>/dev/null || true", check=False, host=True)
    run_cmd(f"rm -rf {TEST_DB_DIR} {TEST_SOCKET}", host=True)
    time.sleep(1)

    run_cmd(f"/opt/lampp/bin/mysql_install_db --no-defaults --user=$(whoami) --datadir={TEST_DB_DIR}", host=True)

    mysqld_cmd = (
        f"/opt/lampp/sbin/mysqld --no-defaults --user=$(whoami) --datadir={TEST_DB_DIR} "
        f"--port={TEST_PORT} --socket={TEST_SOCKET} --bind-address=127.0.0.1"
    )
    subprocess.Popen(["flatpak-spawn", "--host", "bash", "-c", mysqld_cmd])

    if not wait_for_port(TEST_PORT, timeout=20):
        raise RuntimeError(f"Failed to start test MySQL daemon on port {TEST_PORT}")
    print(f"MariaDB test server running on port {TEST_PORT}")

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

    global ORIGINAL_CONFIG
    if ORIGINAL_CONFIG is None and CONFIG_FILE.exists():
        ORIGINAL_CONFIG = CONFIG_FILE.read_text()

    config_content = """<?php
define('DB_HOST', '127.0.0.1');
define('DB_PORT', 3307);
define('DB_NAME', 'slushie_test_db');
define('DB_USER', 'slushie_test');
define('DB_PASS', 'testpass');
"""
    CONFIG_FILE.write_text(config_content)
    print("Wrote temporary config.php.")

def teardown_test_db(php_proc):
    print("\n--- [TEARDOWN] Cleaning up test environment ---")
    if php_proc:
        try:
            out, err = php_proc.communicate(timeout=1)
            print(f"PHP stdout: {out.decode('utf-8', errors='ignore')}")
            print(f"PHP stderr: {err.decode('utf-8', errors='ignore')}")
        except Exception:
            php_proc.terminate()
            try:
                php_proc.wait(timeout=3)
            except Exception:
                php_proc.kill()
        print("Stopped PHP web server.")

    run_cmd(f"pkill -f 'mysqld.*{TEST_PORT}' 2>/dev/null || true", check=False, host=True)
    time.sleep(1)

    if TEST_DB_DIR.exists():
        run_cmd(f"rm -rf {TEST_DB_DIR}", check=False, host=True)
    if Path(TEST_SOCKET).exists():
        run_cmd(f"rm -f {TEST_SOCKET}", check=False, host=True)

    if ORIGINAL_CONFIG is not None:
        CONFIG_FILE.write_text(ORIGINAL_CONFIG)
        print("Restored original config.php.")
    elif CONFIG_FILE.exists():
        CONFIG_FILE.unlink()
        print("Removed temporary config.php.")
    print("Teardown complete.")

def ensure_php83_ext():
    ext_file = Path("/tmp/php83_ext/usr/lib/php/20230831/pdo_mysql.so")
    if not ext_file.exists():
        run_cmd("mkdir -p /tmp/php83_ext && cd /tmp/php83_ext && apt-get download php8.3-mysql && dpkg -x *.deb .", host=True)

def run_tests():
    php_proc = None
    try:
        ensure_php83_ext()
        setup_test_db()

        print(f"Starting PHP web server on {BASE_URL}...")
        php_cmd = [
            "flatpak-spawn", "--host", "/usr/bin/php8.3",
            "-d", "extension=/tmp/php83_ext/usr/lib/php/20230831/mysqlnd.so",
            "-d", "extension=/tmp/php83_ext/usr/lib/php/20230831/pdo_mysql.so",
            "-S", "127.0.0.1:8000", str(REPO_DIR / "router.php")
        ]
        php_proc = subprocess.Popen(
            php_cmd,
            cwd=str(REPO_DIR),
            stdout=subprocess.PIPE,
            stderr=subprocess.PIPE,
        )

        if not wait_for_port(8000, timeout=10):
            raise RuntimeError("Failed to start PHP server on port 8000")
        print("PHP web server is ready.")

        # -----------------------------------------------------------------
        # STEP 1: Execute SUDO-dbseed to populate schema and seed accounts
        # -----------------------------------------------------------------
        print("\n--- [SEED] Executing SUDO-dbseed via login ---")
        sudo_opener, _ = create_client()
        seed_payload = urllib.parse.urlencode({
            "username": "SUDO-dbseed",
            "password": "TeamSlushie!"
        }).encode("utf-8")
        seed_req = urllib.request.Request(
            f"{BASE_URL}/api/login.php",
            data=seed_payload,
            headers={
                "Content-Type": "application/x-www-form-urlencoded",
                "Accept": "application/json"
            },
            method="POST"
        )
        with sudo_opener.open(seed_req) as resp:
            status = resp.status
            body = resp.read().decode("utf-8")
            print(f"SUDO-dbseed status: {status}, body: {body}")
            data = json.loads(body)
            assert status == 200, f"Expected 200 from SUDO-dbseed, got {status}: {body}"
            assert data.get("success") is True, f"SUDO-dbseed failed: {body}"
            print(f"SUDO-dbseed completed successfully: {data.get('message')}")

        # -----------------------------------------------------------------
        # Test 1 - Finds bug if overspending carries over a negative amount
        # -----------------------------------------------------------------
        print("\n--- Test 1: over87@slushie.com overspending does not carry over negative amount ---")
        opener1, _ = create_client()
        status1 = login_user(opener1, "over87@slushie.com", "Over87Budget!")
        print(f"Login response status: {status1}")
        assert status1 == 303, f"Expected 303 See Other, got {status1}"

        get_req1 = urllib.request.Request(
            f"{BASE_URL}/api/budgets.php?username=over87@slushie.com",
            headers={"Accept": "application/json"},
            method="GET"
        )
        with opener1.open(get_req1) as get_resp1:
            assert get_resp1.status == 200, f"Expected 200 OK, got {get_resp1.status}"
            budgets1 = json.loads(get_resp1.read().decode("utf-8"))
            print(f"Response: {budgets1}")
            assert isinstance(budgets1, list), "Response must be a JSON array"
            groceries1 = next((b for b in budgets1 if b.get("category") == "Groceries"), None)
            assert groceries1 is not None, "Category 'Groceries' not found in response"
            assert groceries1["baseAmount"] == 200.00, f"Expected baseAmount 200.00, got {groceries1['baseAmount']}"
            assert groceries1["carryover"] == 0.00, f"Expected carryover 0.00, got {groceries1['carryover']}"
            assert groceries1["displayAmount"] == 200.00, f"Expected displayAmount 200.00, got {groceries1['displayAmount']}"
            assert groceries1["note"] is None, f"Expected note None, got {groceries1['note']}"
        print(" -> PASS: Test 1 passed successfully.")

        # -----------------------------------------------------------------
        # Test 2 - Finds bug if spending exactly the budget shows a $0.00 carryover note
        # -----------------------------------------------------------------
        print("\n--- Test 2: exact87@slushie.com spending exactly budget has no carryover note ---")
        opener2, _ = create_client()
        status2 = login_user(opener2, "exact87@slushie.com", "Exact87Budget!")
        print(f"Login response status: {status2}")
        assert status2 == 303, f"Expected 303 See Other, got {status2}"

        get_req2 = urllib.request.Request(
            f"{BASE_URL}/api/budgets.php?username=exact87@slushie.com",
            headers={"Accept": "application/json"},
            method="GET"
        )
        with opener2.open(get_req2) as get_resp2:
            assert get_resp2.status == 200, f"Expected 200 OK, got {get_resp2.status}"
            budgets2 = json.loads(get_resp2.read().decode("utf-8"))
            print(f"Response: {budgets2}")
            assert isinstance(budgets2, list), "Response must be a JSON array"
            bills2 = next((b for b in budgets2 if b.get("category") == "Bills"), None)
            assert bills2 is not None, "Category 'Bills' not found in response"
            assert bills2["baseAmount"] == 100.00, f"Expected baseAmount 100.00, got {bills2['baseAmount']}"
            assert bills2["carryover"] == 0.00, f"Expected carryover 0.00, got {bills2['carryover']}"
            assert bills2["displayAmount"] == 100.00, f"Expected displayAmount 100.00, got {bills2['displayAmount']}"
            assert bills2["note"] is None, f"Expected note None, got {bills2['note']}"
        print(" -> PASS: Test 2 passed successfully.")

        # -----------------------------------------------------------------
        # Test 3 - Finds bug if carryover stacks on top of last month's carryover
        # -----------------------------------------------------------------
        print("\n--- Test 3: chain87@slushie.com carryover does not stack incorrectly ---")
        opener3, _ = create_client()
        status3 = login_user(opener3, "chain87@slushie.com", "Chain87Budget!")
        print(f"Login response status: {status3}")
        assert status3 == 303, f"Expected 303 See Other, got {status3}"

        get_req3 = urllib.request.Request(
            f"{BASE_URL}/api/budgets.php?username=chain87@slushie.com",
            headers={"Accept": "application/json"},
            method="GET"
        )
        with opener3.open(get_req3) as get_resp3:
            assert get_resp3.status == 200, f"Expected 200 OK, got {get_resp3.status}"
            budgets3 = json.loads(get_resp3.read().decode("utf-8"))
            print(f"Response: {budgets3}")
            assert isinstance(budgets3, list), "Response must be a JSON array"
            groceries3 = next((b for b in budgets3 if b.get("category") == "Groceries"), None)
            assert groceries3 is not None, "Category 'Groceries' not found in response"
            assert groceries3["baseAmount"] == 200.00, f"Expected baseAmount 200.00, got {groceries3['baseAmount']}"
            assert groceries3["carryover"] == 50.00, f"Expected carryover 50.00, got {groceries3['carryover']}"
            assert groceries3["displayAmount"] == 250.00, f"Expected displayAmount 250.00, got {groceries3['displayAmount']}"
            assert groceries3["note"] == "Includes $50.00 carried over from last month", f"Expected 'Includes $50.00 carried over from last month', got {groceries3['note']}"
        print(" -> PASS: Test 3 passed successfully.")

        # -----------------------------------------------------------------
        # Test 4 - Finds bug if cents are lost or rounded in carryover calculation
        # -----------------------------------------------------------------
        print("\n--- Test 4: cents87@slushie.com exact decimal precision preserved ---")
        opener4, _ = create_client()
        status4 = login_user(opener4, "cents87@slushie.com", "Cents87Budget!")
        print(f"Login response status: {status4}")
        assert status4 == 303, f"Expected 303 See Other, got {status4}"

        get_req4 = urllib.request.Request(
            f"{BASE_URL}/api/budgets.php?username=cents87@slushie.com",
            headers={"Accept": "application/json"},
            method="GET"
        )
        with opener4.open(get_req4) as get_resp4:
            assert get_resp4.status == 200, f"Expected 200 OK, got {get_resp4.status}"
            budgets4 = json.loads(get_resp4.read().decode("utf-8"))
            print(f"Response: {budgets4}")
            assert isinstance(budgets4, list), "Response must be a JSON array"
            dining4 = next((b for b in budgets4 if b.get("category") == "Dining"), None)
            assert dining4 is not None, "Category 'Dining' not found in response"
            assert dining4["baseAmount"] == 100.00, f"Expected baseAmount 100.00, got {dining4['baseAmount']}"
            assert dining4["carryover"] == 33.33, f"Expected carryover 33.33, got {dining4['carryover']}"
            assert dining4["displayAmount"] == 133.33, f"Expected displayAmount 133.33, got {dining4['displayAmount']}"
            assert dining4["note"] == "Includes $33.33 carried over from last month", f"Expected 'Includes $33.33 carried over from last month', got {dining4['note']}"
        print(" -> PASS: Test 4 passed successfully.")

        # -----------------------------------------------------------------
        # Extra Verification: carry87@slushie.com (multi-category carryover)
        # -----------------------------------------------------------------
        print("\n--- Extra Check: carry87@slushie.com multi-category carryover ---")
        opener5, _ = create_client()
        status5 = login_user(opener5, "carry87@slushie.com", "Carry87Budget!")
        assert status5 == 303, f"Expected 303, got {status5}"

        get_req5 = urllib.request.Request(
            f"{BASE_URL}/api/budgets.php?username=carry87@slushie.com",
            headers={"Accept": "application/json"},
            method="GET"
        )
        with opener5.open(get_req5) as get_resp5:
            assert get_resp5.status == 200, f"Expected 200, got {get_resp5.status}"
            budgets5 = json.loads(get_resp5.read().decode("utf-8"))
            print(f"Response: {budgets5}")
            g5 = next((b for b in budgets5 if b.get("category") == "Groceries"), None)
            d5 = next((b for b in budgets5 if b.get("category") == "Dining"), None)
            assert g5 is not None and g5["displayAmount"] == 250.00 and g5["note"] == "Includes $50.00 carried over from last month"
            assert d5 is not None and d5["displayAmount"] == 130.00 and d5["note"] == "Includes $30.00 carried over from last month"
        print(" -> PASS: carry87 multi-category check passed.")

        # -----------------------------------------------------------------
        # Extra Verification: new87@slushie.com (brand new user, 0 carryover)
        # -----------------------------------------------------------------
        print("\n--- Extra Check: new87@slushie.com brand new user has no carryover ---")
        opener6, _ = create_client()
        status6 = login_user(opener6, "new87@slushie.com", "New87Budget!")
        assert status6 == 303, f"Expected 303, got {status6}"

        get_req6 = urllib.request.Request(
            f"{BASE_URL}/api/budgets.php?username=new87@slushie.com",
            headers={"Accept": "application/json"},
            method="GET"
        )
        with opener6.open(get_req6) as get_resp6:
            assert get_resp6.status == 200, f"Expected 200, got {get_resp6.status}"
            budgets6 = json.loads(get_resp6.read().decode("utf-8"))
            print(f"Response: {budgets6}")
            g6 = next((b for b in budgets6 if b.get("category") == "Groceries"), None)
            assert g6 is not None and g6["baseAmount"] == 200.00 and g6["carryover"] == 0.00 and g6["displayAmount"] == 200.00 and g6["note"] is None
        print(" -> PASS: new87 brand new user check passed.")

        print("\n================== ALL 4 SPECIFIED TESTS + EXTRA CHECKS PASSED PERFECTLY! ==================")

    finally:
        teardown_test_db(php_proc)

if __name__ == "__main__":
    run_tests()
