#!/usr/bin/env python3
"""
Automated test suite for 'Add Subscriptions' backend API functionality.
Tests:
- Test 1: Verify that a new subscription can be added
- Test 2: Verify that a session is required to add a new subscription
- Test 3: Verifies that a malformed subscription creation request is denied

Executes isolated test setup, seeds test accounts (bob and other5@slushie.com),
runs all test suites, and performs complete teardown and cleanup.
"""

import os
import sys
import time
import socket
import json
import shutil
import subprocess
import http.cookiejar
import urllib.request
import urllib.error
import re
from pathlib import Path

def _find_repo_root():
    curr = Path(__file__).resolve().parent
    while curr != curr.parent:
        if (curr / "backend").is_dir() and (curr / "db").is_dir():
            return curr
        curr = curr.parent
    return Path(__file__).resolve().parent

REPO_DIR = _find_repo_root()
TEST_DB_DIR = Path("/tmp/slushie_add_sub_test_db_dir")
TEST_SOCKET = "/tmp/slushie_add_sub_test_db.sock"
TEST_PORT = 3307
HTTP_PORT = 8000
BASE_URL = f"http://127.0.0.1:{HTTP_PORT}"
CONFIG_FILE = REPO_DIR / "config.php"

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

def wait_for_port(port, timeout=15):
    start = time.time()
    while time.time() - start < timeout:
        try:
            with socket.create_connection(("127.0.0.1", port), timeout=1):
                return True
        except (ConnectionRefusedError, OSError):
            time.sleep(0.3)
    return False

class HttpSession:
    """HTTP client that maintains cookies across requests, simulating a browser or Postman session."""
    def __init__(self, base_url):
        self.base_url = base_url
        self.cookie_jar = http.cookiejar.CookieJar()
        self.opener = urllib.request.build_opener(
            urllib.request.HTTPCookieProcessor(self.cookie_jar)
        )

    def clear_cookies(self):
        self.cookie_jar.clear()

    def request(self, method, path, body=None, headers=None):
        url = f"{self.base_url}{path}"
        req_headers = {
            "Accept": "application/json",
            "X-Current-Date": "2026-09-28",
        }
        if headers:
            req_headers.update(headers)

        data = None
        if body is not None:
            if isinstance(body, (dict, list)):
                data = json.dumps(body).encode("utf-8")
                req_headers["Content-Type"] = "application/json"
            elif isinstance(body, str):
                data = body.encode("utf-8")

        req = urllib.request.Request(url, data=data, headers=req_headers, method=method)
        try:
            with self.opener.open(req) as resp:
                status = resp.status
                raw = resp.read().decode("utf-8")
                try:
                    parsed = json.loads(raw) if raw else None
                except json.JSONDecodeError:
                    parsed = raw
                return status, parsed, resp.headers
        except urllib.error.HTTPError as err:
            status = err.code
            raw = err.read().decode("utf-8")
            try:
                parsed = json.loads(raw) if raw else None
            except json.JSONDecodeError:
                parsed = raw
            return status, parsed, err.headers

def setup_test_db():
    print("==================================================================")
    print(" [SETUP] Provisioning isolated test database and accounts")
    print("==================================================================")
    run_cmd(f"pkill -f 'mysqld.*{TEST_PORT}' 2>/dev/null || true", check=False, host=True)
    run_cmd(f"rm -rf {TEST_DB_DIR} {TEST_SOCKET}", host=True)
    time.sleep(1)

    # Initialize datadir
    print("Initializing test database directory...")
    run_cmd(f"/opt/lampp/bin/mysql_install_db --no-defaults --user=$(whoami) --datadir={TEST_DB_DIR}", host=True)

    # Start mysqld daemon on test port
    print(f"Starting MariaDB daemon on port {TEST_PORT}...")
    mysqld_cmd = (
        f"/opt/lampp/sbin/mysqld --no-defaults --user=$(whoami) --datadir={TEST_DB_DIR} "
        f"--port={TEST_PORT} --socket={TEST_SOCKET} --bind-address=127.0.0.1"
    )
    if HAS_FLATPAK:
        subprocess.Popen(["flatpak-spawn", "--host", "bash", "-c", mysqld_cmd])
    else:
        subprocess.Popen(["bash", "-c", mysqld_cmd])

    if not wait_for_port(TEST_PORT, timeout=20):
        raise RuntimeError(f"Failed to start test MySQL daemon on port {TEST_PORT}")
    print(f"MariaDB test server running on port {TEST_PORT}")

    # Provision user and database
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
    print("Importing database schema...")
    schema_sql_path = REPO_DIR / "db" / "schema.sql"
    run_cmd(f"/opt/lampp/bin/mysql -u slushie_test -ptestpass --socket={TEST_SOCKET} slushie_test_db < '{schema_sql_path}'", host=True)

    # Write temporary config.php pointing to test database
    config_content = f"""<?php
define('DB_HOST', '127.0.0.1');
define('DB_PORT', {TEST_PORT});
define('DB_NAME', 'slushie_test_db');
define('DB_USER', 'slushie_test');
define('DB_PASS', 'testpass');
"""
    CONFIG_FILE.write_text(config_content)
    print("Created temporary config.php pointing to test DB.")

    # Seed test users and initial fixtures
    print("Seeding test users (bob & other5@slushie.com)...")
    seed_database()
    print("Database provisioned and seeded successfully.\n")

def seed_database():
    seed_cmd = ["php", str(REPO_DIR / "db" / "db-seed.php")]
    subprocess.run(seed_cmd, check=True, cwd=str(REPO_DIR))

def teardown_test_db(php_proc):
    print("\n==================================================================")
    print(" [TEARDOWN] Cleaning up isolated test environment")
    print("==================================================================")
    if php_proc:
        php_proc.terminate()
        try:
            php_proc.wait(timeout=3)
        except Exception:
            php_proc.kill()
        print("Stopped PHP built-in server.")

    # Kill test mysqld
    run_cmd(f"pkill -f 'mysqld.*{TEST_PORT}' 2>/dev/null || true", check=False, host=True)
    time.sleep(1)

    # Delete test database directory
    if TEST_DB_DIR.exists():
        run_cmd(f"rm -rf {TEST_DB_DIR}", check=False, host=True)
        print("Deleted temporary test database files.")

    # Delete socket file
    if Path(TEST_SOCKET).exists():
        run_cmd(f"rm -f {TEST_SOCKET}", check=False, host=True)

    # Delete temporary config.php
    if CONFIG_FILE.exists():
        CONFIG_FILE.unlink()
        print("Removed temporary config.php.")
    print("Teardown complete. Test database completely deleted.")

def run_tests():
    test_results = {}
    session = HttpSession(BASE_URL)

    # =========================================================================
    # Test 1 - Verify that a new subscription can be added
    # =========================================================================
    print("==================================================================")
    print(" Test 1 - Verify that a new subscription can be added")
    print("==================================================================")
    t1_passed = True
    try:
        # Step 1: POST /api/login.php with body { "username": "bob", "password": "secretpassword" }
        print("Step 1.1: Logging in as bob (POST /api/login.php)...")
        status, data, _ = session.request(
            "POST", "/api/login.php",
            body={"username": "bob", "password": "secretpassword"}
        )
        print(f" -> Status: {status}")
        assert status in (200, 303), f"Expected 200 OK or 303 See Other, got {status}"
        print(" -> PASS: Bob logged in successfully.")

        # Step 2: POST /api/bob/subscriptions with body
        # { "name": "Disney+", "cost": 13.99, "billingFrequency": "monthly", "startDate": "2026-09-28" }
        new_sub_payload = {
            "name": "Disney+",
            "cost": 13.99,
            "billingFrequency": "monthly",
            "startDate": "2026-09-28"
        }
        print(f"Step 1.2: Adding subscription Disney+ (POST /api/bob/subscriptions)...")
        status, data, _ = session.request(
            "POST", "/api/bob/subscriptions",
            body=new_sub_payload
        )
        print(f" -> Status: {status}, Response: {data}")
        assert status == 201, f"Expected 201 Created, got {status}"
        print(" -> PASS: Response status is 201 Created.")

        # Step 3: GET /api/bob/subscriptions
        print("Step 1.3: Fetching subscriptions (GET /api/bob/subscriptions)...")
        status, data, _ = session.request("GET", "/api/bob/subscriptions")
        print(f" -> Status: {status}")
        assert status == 200, f"Expected 200 OK, got {status}"
        assert isinstance(data, list), f"Expected list of subscriptions, got {type(data)}"
        print(f" -> Retrieved {len(data)} subscriptions.")

        disney = next((s for s in data if s.get("name") == "Disney+"), None)
        assert disney is not None, "Disney+ entry was not found in subscriptions list!"
        print(f" -> Found Disney+ entry: {disney}")

        assert float(disney.get("cost")) == 13.99, f"Expected cost == 13.99, got {disney.get('cost')}"
        assert str(disney.get("billingFrequency")).lower() == "monthly", f"Expected billingFrequency == 'monthly', got {disney.get('billingFrequency')}"
        assert str(disney.get("startDate")) == "2026-09-28", f"Expected startDate == '2026-09-28', got {disney.get('startDate')}"
        print(" -> PASS: Disney+ entry verified: cost=13.99, billingFrequency=monthly, startDate=2026-09-28.")

        assert int(disney.get("monthsActive")) == 0, f"Expected monthsActive == 0, got {disney.get('monthsActive')}"
        assert float(disney.get("totalSpent")) == 13.99, f"Expected totalSpent == 13.99, got {disney.get('totalSpent')}"
        print(" -> PASS: Disney+ monthsActive=0 and totalSpent=13.99 verified.")

    except Exception as e:
        print(f" -> FAIL in Test 1: {e}")
        t1_passed = False
    test_results["Test 1 - Verify that a new subscription can be added"] = t1_passed

    # =========================================================================
    # Test 2 - Verify that a session is required to add a new subscription
    # =========================================================================
    print("\n==================================================================")
    print(" Test 2 - Verify that a session is required to add a new subscription")
    print("==================================================================")
    t2_passed = True
    try:
        # Step 1: Without active session, simulate POST /api/bob/subscriptions
        unauth_session = HttpSession(BASE_URL)
        hulu_payload = {
            "name": "Hulu",
            "cost": 7.99,
            "billingFrequency": "monthly",
            "startDate": "2026-09-28"
        }
        print("Step 2.1: Requesting POST /api/bob/subscriptions without session cookie...")
        status, data, _ = unauth_session.request(
            "POST", "/api/bob/subscriptions",
            body=hulu_payload
        )
        print(f" -> Status: {status}, Response: {data}")
        assert status == 401, f"Expected 401 Unauthorized, got {status}"
        err_msg = data.get("error", "") if isinstance(data, dict) else str(data)
        assert "authentication required" in err_msg.lower(), f"Expected 'Authentication required.' in error message, got '{err_msg}'"
        print(" -> PASS: 401 Unauthorized returned with 'Authentication required.'")

        # Step 2: Login as other5@slushie.com
        print("Step 2.2: Logging in as other5@slushie.com (POST /api/login.php)...")
        other_session = HttpSession(BASE_URL)
        status, data, _ = other_session.request(
            "POST", "/api/login.php",
            body={"username": "other5@slushie.com", "password": "OtherTeamSlushie!"}
        )
        print(f" -> Status: {status}")
        assert status in (200, 303), f"Expected 200 OK or 303 See Other, got {status}"
        print(" -> PASS: Logged in as other5@slushie.com successfully.")

        # Step 3: Using other5 session, simulate POST /api/bob/subscriptions
        print("Step 2.3: Attempting POST /api/bob/subscriptions using other5@slushie.com session...")
        status, data, _ = other_session.request(
            "POST", "/api/bob/subscriptions",
            body=hulu_payload
        )
        print(f" -> Status: {status}, Response: {data}")
        assert status == 403, f"Expected 403 Forbidden, got {status}"
        print(" -> PASS: 403 Forbidden returned, preventing unauthorized creation under another user's account.")

    except Exception as e:
        print(f" -> FAIL in Test 2: {e}")
        t2_passed = False
    test_results["Test 2 - Verify that a session is required to add a new subscription"] = t2_passed

    # =========================================================================
    # Test 3 - Verifies that a malformed subscription creation request is denied
    # =========================================================================
    print("\n==================================================================")
    print(" Test 3 - Verifies that a malformed subscription creation request is denied")
    print("==================================================================")
    t3_passed = True
    try:
        # Step 1: Login as bob
        bob_session = HttpSession(BASE_URL)
        print("Step 3.1: Logging in as bob (POST /api/login.php)...")
        status, data, _ = bob_session.request(
            "POST", "/api/login.php",
            body={"username": "bob", "password": "secretpassword"}
        )
        print(f" -> Status: {status}")
        assert status in (200, 303), f"Expected 200 OK or 303 See Other, got {status}"
        print(" -> PASS: Logged in as bob.")

        # Step 2: Missing "cost" field
        missing_cost_payload = {
            "name": "Test Sub",
            "billingFrequency": "monthly",
            "startDate": "2026-09-28"
        }
        print("Step 3.2: Missing 'cost' field (POST /api/bob/subscriptions)...")
        status, data, _ = bob_session.request(
            "POST", "/api/bob/subscriptions",
            body=missing_cost_payload
        )
        print(f" -> Status: {status}, Response: {data}")
        assert status == 400, f"Expected 400 Bad Request, got {status}"
        err_msg = data.get("error", "") if isinstance(data, dict) else str(data)
        assert "cost is required" in err_msg.lower(), f"Expected 'Cost is required.' error message, got '{err_msg}'"
        print(" -> PASS: 400 Bad Request with 'Cost is required.'")

        # Step 3: Non-positive cost
        non_positive_cost_payload = {
            "name": "Test Sub",
            "cost": -10.00,
            "billingFrequency": "monthly",
            "startDate": "2026-09-28"
        }
        print("Step 3.3: Non-positive cost (POST /api/bob/subscriptions)...")
        status, data, _ = bob_session.request(
            "POST", "/api/bob/subscriptions",
            body=non_positive_cost_payload
        )
        print(f" -> Status: {status}, Response: {data}")
        assert status == 400, f"Expected 400 Bad Request, got {status}"
        print(" -> PASS: 400 Bad Request returned for non-positive cost.")

        # Step 4: Missing "name" field
        missing_name_payload = {
            "cost": 15.00,
            "billingFrequency": "monthly",
            "startDate": "2026-09-28"
        }
        print("Step 3.4: Missing 'name' field (POST /api/bob/subscriptions)...")
        status, data, _ = bob_session.request(
            "POST", "/api/bob/subscriptions",
            body=missing_name_payload
        )
        print(f" -> Status: {status}, Response: {data}")
        assert status == 400, f"Expected 400 Bad Request, got {status}"
        err_msg = data.get("error", "") if isinstance(data, dict) else str(data)
        assert "name is required" in err_msg.lower(), f"Expected 'Name is required.' error message, got '{err_msg}'"
        print(" -> PASS: 400 Bad Request with 'Name is required.'")

        # Step 5: Invalid date format
        invalid_date_payload = {
            "name": "Test Sub",
            "cost": 15.00,
            "billingFrequency": "monthly",
            "startDate": "not-a-date"
        }
        print("Step 3.5: Invalid date format (POST /api/bob/subscriptions)...")
        status, data, _ = bob_session.request(
            "POST", "/api/bob/subscriptions",
            body=invalid_date_payload
        )
        print(f" -> Status: {status}, Response: {data}")
        assert status == 400, f"Expected 400 Bad Request, got {status}"
        err_msg = data.get("error", "") if isinstance(data, dict) else str(data)
        norm_err = re.sub(r"\s+", "", err_msg.lower())
        assert ("startdatemustbeinyyyy-mm-ddformat" in norm_err or "must be in yyyy-mm-dd format" in err_msg.lower()), \
            f"Expected 'Start Date must be in YYYY-MM-DD format.' error message, got '{err_msg}'"
        print(" -> PASS: 400 Bad Request with 'Start Date must be in YYYY-MM-DD format.'")

    except Exception as e:
        print(f" -> FAIL in Test 3: {e}")
        t3_passed = False
    test_results["Test 3 - Verifies that a malformed subscription creation request is denied"] = t3_passed

    return test_results

def main():
    php_proc = None
    all_passed = True
    try:
        setup_test_db()

        # Start PHP built-in server with router.php
        print(f"Starting PHP web server on {BASE_URL}...")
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
            raise RuntimeError(f"Failed to start PHP server on port {HTTP_PORT}")
        print("PHP web server is running and ready.")

        results = run_tests()

        print("\n==================================================================")
        print("                    BACKEND TEST RESULTS REPORT                   ")
        print("==================================================================")
        for name, passed in results.items():
            status_str = "PASSED" if passed else "FAILED"
            print(f"[{status_str}] - {name}")
            if not passed:
                all_passed = False

        print("==================================================================")
        if all_passed:
            print("OVERALL RESULT: ALL TESTS PASSED SUCCESSFULLY!")
        else:
            print("OVERALL RESULT: SOME TESTS FAILED.")
        print("==================================================================")

    except Exception as ex:
        print(f"\nCRITICAL ERROR DURING TEST EXECUTION: {ex}")
        all_passed = False
    finally:
        teardown_test_db(php_proc)

    if not all_passed:
        sys.exit(1)

if __name__ == "__main__":
    main()

