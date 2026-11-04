#!/usr/bin/env python3
"""
Automated test suite for Loan Balance Tracking backend API feature.
Spins up isolated temporary MySQL test database, triggers SUDO-dbseed,
runs PHP server with router.php, tests all 6 specified backend test cases,
and completely tears down the test environment.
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
TEST_DB_DIR = Path("/tmp/slushie_loan_test_db_dir")
TEST_SOCKET = "/tmp/slushie_loan_test_db.sock"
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

def api_request(opener, method, path, data=None, headers=None):
    if headers is None:
        headers = {}
    url = f"{BASE_URL}{path}"
    body = None
    if data is not None:
        if isinstance(data, (dict, list)):
            body = json.dumps(data).encode("utf-8")
            if "Content-Type" not in headers:
                headers["Content-Type"] = "application/json"
        elif isinstance(data, str):
            body = data.encode("utf-8")
        elif isinstance(data, bytes):
            body = data

    req = urllib.request.Request(url, data=body, headers=headers, method=method)
    try:
        resp = opener.open(req)
        status = getattr(resp, "status", getattr(resp, "code", 200))
        resp_data = resp.read().decode("utf-8", errors="ignore")
        try:
            json_data = json.loads(resp_data)
        except Exception:
            json_data = resp_data
        return status, json_data
    except urllib.error.HTTPError as err:
        status = err.code
        resp_data = err.read().decode("utf-8", errors="ignore")
        try:
            json_data = json.loads(resp_data)
        except Exception:
            json_data = resp_data
        return status, json_data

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
    print(f"MySQL/MariaDB test server running on port {TEST_PORT}")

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
            php_proc.terminate()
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
            raise RuntimeError("PHP web server failed to start on port 8000.")
        print("PHP web server started successfully.")

        # Trigger SUDO-dbseed via login
        print("\n--- [SEED] Executing SUDO-dbseed via login ---")
        seed_opener, _ = create_client()
        seed_status, seed_body = api_request(
            seed_opener,
            "POST",
            "/api/login.php",
            data={"username": "SUDO-dbseed", "password": "TeamSlushie!"},
            headers={"Content-Type": "application/json", "Accept": "application/json"}
        )
        print(f"SUDO-dbseed response: status {seed_status}, body: {seed_body}")
        assert seed_status == 200, f"Expected 200 from SUDO-dbseed, got {seed_status}"
        assert isinstance(seed_body, dict) and seed_body.get("success") is True, f"SUDO-dbseed failed: {seed_body}"

        # Authenticate as test12@slushie.com
        print("\n--- [AUTH] Authenticating as test12@slushie.com ---")
        client, cj = create_client()
        auth_status = login_user(client, "test12@slushie.com", "secretpassword")
        print(f"Login status: {auth_status}")
        assert auth_status in (200, 303), f"Failed to authenticate as test12@slushie.com, status={auth_status}"

        # ---------------------------------------------------------------------
        # TEST 1: Finds bug if GET accounts does not return interest rate and due date for loans
        # ---------------------------------------------------------------------
        print("\n=== [TEST 1] GET /api/test12@slushie.com/accounts returns interest rate and due date for loans ===")
        status, data = api_request(client, "GET", "/api/test12@slushie.com/accounts")
        print(f"Status: {status}")
        assert status == 200, f"Expected 200 OK, got {status}: {data}"
        accounts = data.get("accounts", []) if isinstance(data, dict) else data
        assert isinstance(accounts, list), f"Expected list of accounts, got {type(accounts)}"

        acct5 = next((a for a in accounts if str(a.get("id")) == "5"), None)
        acct6 = next((a for a in accounts if str(a.get("id")) == "6"), None)
        assert acct5 is not None, f"Account ID 5 not found in accounts: {accounts}"
        assert acct6 is not None, f"Account ID 6 not found in accounts: {accounts}"

        print(f"Account ID 5: {acct5}")
        print(f"Account ID 6: {acct6}")

        assert float(acct5.get("interestRate", 0)) == 6.5, f"Account 5 interestRate expected 6.5, got {acct5.get('interestRate')}"
        assert acct5.get("dueDate") == "2026-10-05", f"Account 5 dueDate expected '2026-10-05', got {acct5.get('dueDate')}"

        assert float(acct6.get("interestRate", 0)) == 4.5, f"Account 6 interestRate expected 4.5, got {acct6.get('interestRate')}"
        assert acct6.get("dueDate") == "2026-10-15", f"Account 6 dueDate expected '2026-10-15', got {acct6.get('dueDate')}"
        print("✓ Test 1 PASSED")

        # ---------------------------------------------------------------------
        # TEST 2: Finds bug if GET accounts returns an interest rate for informal loans
        # ---------------------------------------------------------------------
        print("\n=== [TEST 2] GET accounts does not return interest rate for informal loans ===")
        status, data = api_request(client, "GET", "/api/test12@slushie.com/accounts")
        assert status == 200, f"Expected 200 OK, got {status}: {data}"
        accounts = data.get("accounts", []) if isinstance(data, dict) else data

        acct7 = next((a for a in accounts if str(a.get("id")) == "7"), None)
        acct8 = next((a for a in accounts if str(a.get("id")) == "8"), None)
        assert acct7 is not None, f"Account ID 7 not found: {accounts}"
        assert acct8 is not None, f"Account ID 8 not found: {accounts}"

        print(f"Account ID 7 ('Loan from Alex'): {acct7}")
        print(f"Account ID 8 ('Loan from Family'): {acct8}")

        assert "interestRate" not in acct7 or acct7["interestRate"] is None, f"Account 7 contains unexpected interestRate: {acct7.get('interestRate')}"
        assert "interestRate" not in acct8 or acct8["interestRate"] is None, f"Account 8 contains unexpected interestRate: {acct8.get('interestRate')}"
        print("✓ Test 2 PASSED")

        # ---------------------------------------------------------------------
        # TEST 3: Finds bug if GET upcoming bills does not include loans or order by due date ascending
        # ---------------------------------------------------------------------
        print("\n=== [TEST 3] GET /api/test12@slushie.com/bills/upcoming includes loans ordered chronologically ===")
        status, bills = api_request(client, "GET", "/api/test12@slushie.com/bills/upcoming")
        print(f"Status: {status}, Bills: {bills}")
        assert status == 200, f"Expected 200 OK, got {status}: {bills}"
        assert isinstance(bills, list), f"Expected list of bills, got {type(bills)}"

        car_loan_bill = next((b for b in bills if b.get("name") == "Car loan"), None)
        student_loan_bill = next((b for b in bills if b.get("name") == "Student loan"), None)

        assert car_loan_bill is not None, f"Car loan not found in upcoming bills: {bills}"
        assert car_loan_bill.get("dueDate") == "2026-10-05", f"Car loan dueDate expected '2026-10-05', got {car_loan_bill.get('dueDate')}"

        assert student_loan_bill is not None, f"Student loan not found in upcoming bills: {bills}"
        assert student_loan_bill.get("dueDate") == "2026-10-15", f"Student loan dueDate expected '2026-10-15', got {student_loan_bill.get('dueDate')}"

        due_dates = [b.get("dueDate") for b in bills if b.get("dueDate")]
        assert due_dates == sorted(due_dates), f"Upcoming bills are not sorted ascending by dueDate: {due_dates}"
        print("✓ Test 3 PASSED")

        # ---------------------------------------------------------------------
        # TEST 4: Finds bug if POST accounts fails to create loan with interest rate and due date, or permits omitting rate
        # ---------------------------------------------------------------------
        print("\n=== [TEST 4] POST accounts creates loan with interest rate and due date, or rejects omitting rate ===")
        bad_payload = {
            "name": "No Rate Loan",
            "type": "loan",
            "balance": 2000.00,
            "dueDate": "2026-11-01"
        }
        status, bad_resp = api_request(client, "POST", "/api/test12@slushie.com/accounts", data=bad_payload)
        print(f"No Rate POST -> Status: {status}, Resp: {bad_resp}")
        assert status == 400, f"Expected 400 Bad Request when omitting interestRate, got {status}: {bad_resp}"
        err_msg = bad_resp.get("error", "") if isinstance(bad_resp, dict) else str(bad_resp)
        assert "interest rate is required" in err_msg.lower() or "required" in err_msg.lower(), f"Expected error indicating interest rate is required, got: {err_msg}"

        good_payload = {
            "name": "Personal loan",
            "type": "loan",
            "balance": 5000.00,
            "interestRate": 8.0,
            "dueDate": "2026-10-20"
        }
        status, good_resp = api_request(client, "POST", "/api/test12@slushie.com/accounts", data=good_payload)
        print(f"Good POST -> Status: {status}, Resp: {good_resp}")
        assert status == 201, f"Expected 201 Created for valid loan creation, got {status}: {good_resp}"

        status, data = api_request(client, "GET", "/api/test12@slushie.com/accounts")
        assert status == 200, f"Expected 200 OK, got {status}: {data}"
        accounts = data.get("accounts", []) if isinstance(data, dict) else data
        new_loan = next((a for a in accounts if a.get("name") == "Personal loan"), None)
        assert new_loan is not None, f"Newly created loan 'Personal loan' not found in accounts: {accounts}"
        print(f"Found created loan: {new_loan}")
        assert float(new_loan.get("interestRate", 0)) == 8.0, f"Expected interestRate 8.0, got {new_loan.get('interestRate')}"
        assert new_loan.get("dueDate") == "2026-10-20", f"Expected dueDate '2026-10-20', got {new_loan.get('dueDate')}"
        print("✓ Test 4 PASSED")

        # ---------------------------------------------------------------------
        # TEST 5: Finds bug if PATCH accounts modifies balance when updating interest rate
        # ---------------------------------------------------------------------
        print("\n=== [TEST 5] PATCH accounts/5 updates interest rate without modifying balance ===")
        patch_payload = {"interestRate": 5.9}
        status, patch_resp = api_request(client, "PATCH", "/api/test12@slushie.com/accounts/5", data=patch_payload)
        print(f"PATCH /accounts/5 -> Status: {status}, Resp: {patch_resp}")
        assert status == 200, f"Expected 200 OK for PATCH, got {status}: {patch_resp}"

        status, data = api_request(client, "GET", "/api/test12@slushie.com/accounts")
        assert status == 200, f"Expected 200 OK, got {status}: {data}"
        accounts = data.get("accounts", []) if isinstance(data, dict) else data
        acct5 = next((a for a in accounts if str(a.get("id")) == "5"), None)
        assert acct5 is not None, f"Account 5 not found after PATCH: {accounts}"
        print(f"Account 5 after patch: {acct5}")
        assert float(acct5.get("interestRate", 0)) == 5.9, f"Expected interestRate 5.9, got {acct5.get('interestRate')}"
        assert float(acct5.get("balance", 0)) == 12500.00, f"Expected balance 12500.00 unchanged, got {acct5.get('balance')}"
        print("✓ Test 5 PASSED")

        # ---------------------------------------------------------------------
        # TEST 6: Finds bug if PATCH accounts accepts a negative interest rate
        # ---------------------------------------------------------------------
        print("\n=== [TEST 6] PATCH accounts/6 rejects negative interest rate ===")
        neg_payload = {"interestRate": -3.0}
        status, neg_resp = api_request(client, "PATCH", "/api/test12@slushie.com/accounts/6", data=neg_payload)
        print(f"Negative rate PATCH /accounts/6 -> Status: {status}, Resp: {neg_resp}")
        assert status == 400, f"Expected 400 Bad Request for negative interestRate, got {status}: {neg_resp}"
        assert isinstance(neg_resp, dict), f"Expected JSON error response, got {neg_resp}"
        assert neg_resp.get("error") == "Interest rate cannot be negative.", f"Expected error 'Interest rate cannot be negative.', got: {neg_resp.get('error')}"

        status, data = api_request(client, "GET", "/api/test12@slushie.com/accounts")
        assert status == 200, f"Expected 200 OK, got {status}: {data}"
        accounts = data.get("accounts", []) if isinstance(data, dict) else data
        acct6 = next((a for a in accounts if str(a.get("id")) == "6"), None)
        assert acct6 is not None, f"Account 6 not found: {accounts}"
        print(f"Account 6 after failed patch: {acct6}")
        assert float(acct6.get("interestRate", 0)) == 4.5, f"Expected original interestRate 4.5 retained, got {acct6.get('interestRate')}"
        print("✓ Test 6 PASSED")

        print("\n=============================================")
        print("  ALL 6 LOAN BALANCE TRACKING TESTS PASSED!  ")
        print("=============================================\n")

    finally:
        teardown_test_db(php_proc)

if __name__ == "__main__":
    run_tests()

