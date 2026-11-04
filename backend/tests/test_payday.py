#!/usr/bin/env python3
"""
Automated backend test suite for Payday Countdown API (/api/payday.php).
Card #79: Implement payday countdown on the backend.

Conforms strictly to CSE Software Development Standards:
- Test 1 - Finds bug if GET /api/payday.php does not return valid nonnegative days remaining for seeded user payday1
- Test 2 - Finds bug if POST /api/payday.php fails to parse single-digit month/day format 2026-11-1 or returns incorrect calendar days until future date
- Test 3 - Finds bug if POST /api/payday.php does not return 0 days remaining when payday is set to the current date
- Test 4 - Finds bug if POST /api/payday.php fails to roll forward past payday dates by two weeks (14 days) or GET /api/payday.php does not persist and return 13 days from yesterday
- Test 5 - Finds bug if GET /api/payday.php fails to return an unconfigured state for unconfigured user payday2
- Test 6 - Finds bug if unauthenticated requests to /api/payday.php are not rejected with 401 Unauthorized
- Test 7 - Finds bug if invalid date formats to POST /api/payday.php are not rejected with 400 Bad Request
"""

import os
import sys
import time
import socket
import json
import shutil
import subprocess
import urllib.request
import urllib.error
import http.cookiejar
from datetime import datetime, timedelta
from pathlib import Path

def _find_repo_root():
    curr = Path(__file__).resolve().parent
    while curr != curr.parent:
        if (curr / "backend").is_dir() and (curr / "db").is_dir():
            return curr
        curr = curr.parent
    return Path(__file__).resolve().parent

REPO_DIR = _find_repo_root()
TEST_DB_DIR = Path("/tmp/slushie_payday_test_db_dir")
TEST_SOCKET = "/tmp/slushie_payday_test_db.sock"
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

def wait_for_port(port, timeout=20):
    start = time.time()
    while time.time() - start < timeout:
        try:
            with socket.create_connection(("127.0.0.1", port), timeout=0.5):
                return True
        except (ConnectionRefusedError, OSError):
            time.sleep(0.2)
    return False

def wait_for_port_closed(port, timeout=10):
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

    # Write temporary config.php pointing to test database
    config_content = f"""<?php
define('DB_HOST', '127.0.0.1');
define('DB_PORT', {TEST_PORT});
define('DB_NAME', 'slushie_test_db');
define('DB_USER', 'slushie_test');
define('DB_PASS', 'testpass');
"""
    CONFIG_FILE.write_text(config_content)
    print("Created temporary config.php.")

    # Start PHP server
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

class ApiClient:
    """HTTP client simulating a browser or Postman with persistent session cookie jar."""
    def __init__(self, base_url):
        self.base_url = base_url
        self.cookie_jar = http.cookiejar.CookieJar()
        self.opener = urllib.request.build_opener(
            urllib.request.HTTPCookieProcessor(self.cookie_jar),
            urllib.request.HTTPRedirectHandler()
        )

    def request(self, method, path, data=None, headers=None):
        url = self.base_url + path
        hdrs = {
            "Accept": "application/json",
        }
        if headers:
            hdrs.update(headers)

        body_bytes = None
        if data is not None:
            if isinstance(data, (dict, list)):
                body_bytes = json.dumps(data).encode("utf-8")
                hdrs.setdefault("Content-Type", "application/json")
            elif isinstance(data, str):
                body_bytes = data.encode("utf-8")
            else:
                body_bytes = data

        req = urllib.request.Request(url, data=body_bytes, headers=hdrs, method=method)
        try:
            with self.opener.open(req) as resp:
                resp_body = resp.read().decode("utf-8")
                try:
                    json_data = json.loads(resp_body) if resp_body else None
                except Exception:
                    json_data = resp_body
                return resp.status, json_data, resp.headers
        except urllib.error.HTTPError as err:
            err_body = err.read().decode("utf-8")
            try:
                json_data = json.loads(err_body) if err_body else None
            except Exception:
                json_data = err_body
            return err.code, json_data, err.headers

def run_tests():
    php_proc = None
    try:
        php_proc = setup_environment()
        client = ApiClient(BASE_URL)

        # -------------------------------------------------------------
        # AUTO-SEEDING: Execute SUDO-dbseed routine
        # -------------------------------------------------------------
        print("\n--- [AUTO-SEEDING] Executing SUDO-dbseed routine ---")
        status, data, _ = client.request(
            "POST",
            "/api/login.php",
            data={"username": "SUDO-dbseed", "password": "TeamSlushie!"},
            headers={"Content-Type": "application/json", "Accept": "application/json"}
        )
        print(f"POST /api/login.php (SUDO-dbseed) -> Status: {status}, Response: {data}")
        assert status == 200, f"Expected 200 OK for SUDO-dbseed, got {status}"
        assert isinstance(data, dict) and data.get("success") is True, f"Expected success: true, got {data}"
        assert data.get("action") == "db-seed", f"Expected action 'db-seed', got {data.get('action')}"
        print(">>> Auto-seeding succeeded.")

        # Determine reference date for calculations
        today_date = datetime.now()
        today_str = today_date.strftime("%Y-%m-%d")
        yesterday_str = (today_date - timedelta(days=1)).strftime("%Y-%m-%d")

        print("\n==================================================================")
        print(" EXECUTING POSTMAN TEST SPECIFICATIONS (DEVELOPMENT STANDARDS)")
        print("==================================================================")

        # -------------------------------------------------------------
        # Test 1 - Finds bug if GET /api/payday.php does not return valid nonnegative days remaining for seeded user payday1
        # -------------------------------------------------------------
        print("\n[RUNNING] Test 1 - Finds bug if GET /api/payday.php does not return valid nonnegative days remaining for seeded user payday1")
        user1_client = ApiClient(BASE_URL)
        # Step 1: Send a login request using credentials payday1, Slushie2026!
        status, login_resp, _ = user1_client.request(
            "POST",
            "/api/login.php",
            data={"username": "payday1", "password": "Slushie2026!"},
            headers={"Content-Type": "application/json"}
        )
        print(f"  Step 1: POST /api/login.php (payday1) -> Status: {status}")
        assert status == 200, f"Expected 200 OK on login, got {status}"

        # Step 2: Send a GET request to /api/payday.php with authenticated session
        status, data, _ = user1_client.request("GET", "/api/payday.php")
        print(f"  Step 2: GET /api/payday.php -> Status: {status}, Response: {data}")
        assert status == 200, f"Expected 200 OK, got {status}"
        assert isinstance(data, dict), f"Expected JSON object, got {type(data)}"

        # Step 3: Verify response contains the number of days remaining until next paycheck >= 0
        days_remaining = data.get("days_remaining") if "days_remaining" in data else data.get("daysRemaining")
        assert days_remaining is not None, f"Response missing days remaining: {data}"
        assert isinstance(days_remaining, int), f"Expected days_remaining to be integer, got {type(days_remaining)}"
        assert days_remaining >= 0, f"Expected days_remaining >= 0, got {days_remaining}"
        print(f"  >>> PASSED: Days remaining until next paycheck is {days_remaining} (>= 0).")

        # -------------------------------------------------------------
        # Test 2 - Finds bug if POST /api/payday.php fails to parse single-digit month/day format 2026-11-1 or returns incorrect calendar days until future date
        # -------------------------------------------------------------
        print("\n[RUNNING] Test 2 - Finds bug if POST /api/payday.php fails to parse single-digit month/day format 2026-11-1 or returns incorrect calendar days until future date")
        # Step 1: Login request using credentials payday1, Slushie2026!
        status, _, _ = user1_client.request(
            "POST",
            "/api/login.php",
            data={"username": "payday1", "password": "Slushie2026!"},
            headers={"Content-Type": "application/json"}
        )
        assert status == 200, f"Expected 200 OK on login, got {status}"

        # Step 2: Send a POST request to /api/payday.php with the value 2026-11-1
        status, data, _ = user1_client.request(
            "POST",
            "/api/payday.php",
            data={"payday": "2026-11-1"},
            headers={"Content-Type": "application/json"}
        )
        print(f"  Step 2: POST /api/payday.php (value: 2026-11-1) -> Status: {status}, Response: {data}")
        assert status == 200, f"Expected 200 OK, got {status}"
        assert isinstance(data, dict), f"Expected JSON object, got {type(data)}"

        # Step 3: Verify the number of days remaining is the number of calendar days between now and November 1st
        target_nov1 = datetime(2026, 11, 1).date()
        expected_days_nov1 = (target_nov1 - today_date.date()).days
        # If target date is past (e.g. running after Nov 1 2026), roll forward 14 days
        if expected_days_nov1 < 0:
            diff = abs(expected_days_nov1)
            periods = (diff + 13) // 14
            rolled_date = target_nov1 + timedelta(days=periods * 14)
            expected_days_nov1 = (rolled_date - today_date.date()).days

        days_remaining = data.get("days_remaining") if "days_remaining" in data else data.get("daysRemaining")
        assert days_remaining == expected_days_nov1, f"Expected {expected_days_nov1} days until Nov 1st, got {days_remaining}"
        print(f"  >>> PASSED: Correct calendar days to November 1st ({days_remaining} days).")

        # -------------------------------------------------------------
        # Test 3 - Finds bug if POST /api/payday.php does not return 0 days remaining when payday is set to the current date
        # -------------------------------------------------------------
        print("\n[RUNNING] Test 3 - Finds bug if POST /api/payday.php does not return 0 days remaining when payday is set to the current date")
        # Step 1: Login request using credentials payday1, Slushie2026!
        status, _, _ = user1_client.request(
            "POST",
            "/api/login.php",
            data={"username": "payday1", "password": "Slushie2026!"},
            headers={"Content-Type": "application/json"}
        )
        assert status == 200, f"Expected 200 OK on login, got {status}"

        # Step 2: Send a POST request to /api/payday.php with the current date
        status, data, _ = user1_client.request(
            "POST",
            "/api/payday.php",
            data={"payday": today_str},
            headers={"Content-Type": "application/json"}
        )
        print(f"  Step 2: POST /api/payday.php (current date: {today_str}) -> Status: {status}, Response: {data}")
        assert status == 200, f"Expected 200 OK, got {status}"
        assert isinstance(data, dict), f"Expected JSON object, got {type(data)}"

        # Step 3: Verify the number of days remaining is 0
        days_remaining = data.get("days_remaining") if "days_remaining" in data else data.get("daysRemaining")
        assert days_remaining == 0, f"Expected 0 days remaining for current date, got {days_remaining}"
        print("  >>> PASSED: Days remaining is exactly 0 for current date.")

        # -------------------------------------------------------------
        # Test 4 - Finds bug if POST /api/payday.php fails to roll forward past payday dates by two weeks (14 days) or GET /api/payday.php does not persist and return 13 days from yesterday
        # -------------------------------------------------------------
        print("\n[RUNNING] Test 4 - Finds bug if POST /api/payday.php fails to roll forward past payday dates by two weeks (14 days) or GET /api/payday.php does not persist and return 13 days from yesterday")
        # Step 1: Login request using credentials payday1, Slushie2026!
        status, _, _ = user1_client.request(
            "POST",
            "/api/login.php",
            data={"username": "payday1", "password": "Slushie2026!"},
            headers={"Content-Type": "application/json"}
        )
        assert status == 200, f"Expected 200 OK on login, got {status}"

        # Step 2: Send a POST request to /api/payday.php with yesterday's date
        status, post_data, _ = user1_client.request(
            "POST",
            "/api/payday.php",
            data={"payday": yesterday_str},
            headers={"Content-Type": "application/json"}
        )
        print(f"  Step 2: POST /api/payday.php (yesterday: {yesterday_str}) -> Status: {status}, Response: {post_data}")
        assert status == 200, f"Expected 200 OK on POST, got {status}"

        # Step 3: Send a GET request to /api/payday.php
        status, get_data, _ = user1_client.request("GET", "/api/payday.php")
        print(f"  Step 3: GET /api/payday.php -> Status: {status}, Response: {get_data}")
        assert status == 200, f"Expected 200 OK on GET, got {status}"

        # Step 4: Verify the number displayed is 13, or two weeks from yesterday
        days_remaining = get_data.get("days_remaining") if "days_remaining" in get_data else get_data.get("daysRemaining")
        assert days_remaining == 13, f"Expected 13 days remaining (two weeks from yesterday), got {days_remaining}"
        print("  >>> PASSED: Successfully rolled forward 14 days and returned 13 days remaining.")

        # -------------------------------------------------------------
        # Test 5 - Finds bug if GET /api/payday.php fails to return an unconfigured state for unconfigured user payday2
        # -------------------------------------------------------------
        print("\n[RUNNING] Test 5 - Finds bug if GET /api/payday.php fails to return an unconfigured state for unconfigured user payday2")
        user2_client = ApiClient(BASE_URL)
        status, _, _ = user2_client.request(
            "POST",
            "/api/login.php",
            data={"username": "payday2", "password": "Slushie2026!"},
            headers={"Content-Type": "application/json"}
        )
        assert status == 200, f"Expected 200 OK on login for payday2, got {status}"

        status, data, _ = user2_client.request("GET", "/api/payday.php")
        print(f"  GET /api/payday.php (payday2) -> Status: {status}, Response: {data}")
        assert status == 200, f"Expected 200 OK, got {status}"
        assert data.get("days_remaining") is None and data.get("daysRemaining") is None, f"Expected null days for unconfigured user, got {data}"
        assert data.get("message") == "No configured payday.", f"Expected 'No configured payday.', got {data.get('message')}"
        print("  >>> PASSED: Returns unconfigured state (null days, 'No configured payday.').")

        # -------------------------------------------------------------
        # Test 6 - Finds bug if unauthenticated requests to /api/payday.php are not rejected with 401 Unauthorized
        # -------------------------------------------------------------
        print("\n[RUNNING] Test 6 - Finds bug if unauthenticated requests to /api/payday.php are not rejected with 401 Unauthorized")
        anon_client = ApiClient(BASE_URL)
        status, data, _ = anon_client.request("GET", "/api/payday.php")
        print(f"  GET /api/payday.php (unauthenticated) -> Status: {status}")
        assert status == 401, f"Expected 401 Unauthorized, got {status}"

        status, data, _ = anon_client.request("POST", "/api/payday.php", data={"payday": "2026-11-01"})
        print(f"  POST /api/payday.php (unauthenticated) -> Status: {status}")
        assert status == 401, f"Expected 401 Unauthorized, got {status}"
        print("  >>> PASSED: Unauthenticated requests rejected with 401.")

        # -------------------------------------------------------------
        # Test 7 - Finds bug if invalid date formats to POST /api/payday.php are not rejected with 400 Bad Request
        # -------------------------------------------------------------
        print("\n[RUNNING] Test 7 - Finds bug if invalid date formats to POST /api/payday.php are not rejected with 400 Bad Request")
        for bad_date in ["not-a-date", "2026-02-31", "2026-13-01", "2026/11/01"]:
            status, data, _ = user1_client.request("POST", "/api/payday.php", data={"payday": bad_date})
            print(f"  POST /api/payday.php ('{bad_date}') -> Status: {status}")
            assert status == 400, f"Expected 400 for bad date '{bad_date}', got {status}"
        print("  >>> PASSED: Malformed and invalid dates rejected with 400.")

        print("\n==================================================================")
        print(" ALL 7 BACKEND PAYDAY TESTS PASSED SUCCESSFULLY!")
        print("==================================================================")

    finally:
        teardown_environment(php_proc)

if __name__ == "__main__":
    run_tests()

