#!/usr/bin/env python3
"""
Automated backend test suite for Transactions Date Range Filter API (/api/transactions.php).
Conforms strictly to CSE Software Development Standards:
- Test 1 - Finds bug if range117’s transactions are missing or wrong after seeding
- Test 2 - Finds bug if the range leaves out the first or last day, or includes days outside it
- Test 3 - Finds bug if a one-day range returns nothing
- Test 4 - Finds bug if adding the filter broke the normal full list
- Test 5 - Finds bug if a range with no transactions returns an error instead of an empty list
- Test 6 - Finds bug if a start date after the end date is accepted
- Test 7 - Finds bug if only one date is accepted
- Test 8 - Finds bug if fake or badly formatted dates are accepted
- Test 9 - Finds bug if SQL injection in a date breaks the database
- Test 10 - Finds bug if a user can see someone else’s transactions in a range
- Test 11 - Finds bug if a logged-out visitor can filter transactions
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
TEST_DB_DIR = Path("/tmp/slushie_date_range_test_db_dir")
TEST_SOCKET = "/tmp/slushie_date_range_test_db.sock"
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
    def __init__(self, base_url):
        self.base_url = base_url
        self.cookie_jar = http.cookiejar.CookieJar()
        self.opener = urllib.request.build_opener(
            urllib.request.HTTPCookieProcessor(self.cookie_jar)
        )

    def clear_cookies(self):
        self.cookie_jar.clear()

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
                    parsed = json.loads(resp_body) if resp_body else None
                except Exception:
                    parsed = resp_body
                return resp.status, parsed, resp.headers
        except urllib.error.HTTPError as err:
            resp_body = err.read().decode("utf-8")
            try:
                parsed = json.loads(resp_body) if resp_body else None
            except Exception:
                parsed = resp_body
            return err.code, parsed, err.headers

def query_db(sql):
    cmd = f"/opt/lampp/bin/mysql -u slushie_test -ptestpass --socket={TEST_SOCKET} slushie_test_db -sN -e \"{sql}\""
    res = run_cmd(cmd, host=True)
    return res.stdout.strip()

def run_tests():
    php_proc = None
    try:
        php_proc = setup_environment()
        client = ApiClient(BASE_URL)

        print("\n==================================================================")
        print(" RUNNING TESTS: Transactions Date Range Filter")
        print("==================================================================")

        # ----------------------------------------------------------------------
        # Test 1 - range117’s transactions are missing or wrong after seeding
        # ----------------------------------------------------------------------
        print("\n--- Test 1 - Finds bug if range117’s transactions are missing or wrong after seeding ---")
        status, data, _ = client.request(
            "POST", "/api/login.php",
            data={"username": "SUDO-dbseed", "password": "TeamSlushie!"}
        )
        assert status == 200, f"Expected 200 for SUDO-dbseed, got {status}: {data}"
        print(" -> Seed executed via SUDO-dbseed / TeamSlushie!")

        # Authenticate as range117, Range117Pass!
        status, data, _ = client.request(
            "POST", "/api/login.php",
            data={"username": "range117", "password": "Range117Pass!"}
        )
        assert status == 200, f"Expected 200 for range117 login, got {status}: {data}"
        print(" -> Authenticated as range117")

        # Query database directly
        db_sql = "SELECT transaction_date, merchant, amount FROM transactions WHERE user_id = (SELECT id FROM users WHERE username = 'range117') ORDER BY transaction_date;"
        rows_raw = query_db(db_sql).splitlines()
        expected_rows = [
            ("2026-09-30", "Wegmans", "40.00"),
            ("2026-10-01", "Target", "25.00"),
            ("2026-10-15", "Shell", "15.00"),
            ("2026-10-31", "Tim Hortons", "10.00"),
            ("2026-11-01", "Starbucks", "5.00"),
        ]
        assert len(rows_raw) == 5, f"Expected 5 rows, got {len(rows_raw)}: {rows_raw}"
        for i, (exp_date, exp_merchant, exp_amt) in enumerate(expected_rows):
            parts = rows_raw[i].split("\t")
            assert len(parts) >= 3, f"Unexpected row format: {rows_raw[i]}"
            assert parts[0] == exp_date, f"Row {i}: Expected date {exp_date}, got {parts[0]}"
            assert parts[1] == exp_merchant, f"Row {i}: Expected merchant {exp_merchant}, got {parts[1]}"
            assert float(parts[2]) == float(exp_amt), f"Row {i}: Expected amount {exp_amt}, got {parts[2]}"
        print(" -> PASS: Verified exactly 5 rows in correct chronological order.")

        # ----------------------------------------------------------------------
        # Test 2 - The range leaves out the first or last day, or includes days outside it
        # ----------------------------------------------------------------------
        print("\n--- Test 2 - Finds bug if the range leaves out the first or last day, or includes days outside it ---")
        status, data, _ = client.request("GET", "/api/transactions.php?start=2026-10-01&end=2026-10-31")
        assert status == 200, f"Expected 200 OK, got {status}: {data}"
        assert isinstance(data, list), f"Expected JSON array, got {type(data)}"
        assert len(data) == 3, f"Expected exactly 3 transactions, got {len(data)}: {data}"
        expected_txs = [
            ("2026-10-31", "Tim Hortons", "10.00"),
            ("2026-10-15", "Shell", "15.00"),
            ("2026-10-01", "Target", "25.00"),
        ]
        for i, (exp_date, exp_merch, exp_amt) in enumerate(expected_txs):
            assert data[i]["date"] == exp_date, f"Index {i}: Expected date {exp_date}, got {data[i]['date']}"
            assert data[i]["merchant"] == exp_merch, f"Index {i}: Expected merchant {exp_merch}, got {data[i]['merchant']}"
            assert float(data[i]["amount"]) == float(exp_amt), f"Index {i}: Expected amount {exp_amt}, got {data[i]['amount']}"

        merchants = [tx["merchant"] for tx in data]
        assert "Wegmans" not in merchants, "Wegmans should not appear in 2026-10-01 to 2026-10-31 range"
        assert "Starbucks" not in merchants, "Starbucks should not appear in 2026-10-01 to 2026-10-31 range"
        print(" -> PASS: Exactly 3 transactions returned in correct order; Wegmans and Starbucks excluded.")

        # ----------------------------------------------------------------------
        # Test 3 - A one-day range returns nothing
        # ----------------------------------------------------------------------
        print("\n--- Test 3 - Finds bug if a one-day range returns nothing ---")
        status, data, _ = client.request("GET", "/api/transactions.php?start=2026-10-15&end=2026-10-15")
        assert status == 200, f"Expected 200 OK, got {status}: {data}"
        assert isinstance(data, list) and len(data) == 1, f"Expected exactly 1 transaction, got: {data}"
        assert data[0]["merchant"] == "Shell" and float(data[0]["amount"]) == 15.00
        print(" -> PASS: Exactly 1 transaction (Shell 15.00) returned for 2026-10-15 to 2026-10-15.")

        # ----------------------------------------------------------------------
        # Test 4 - Adding the filter broke the normal full list
        # ----------------------------------------------------------------------
        print("\n--- Test 4 - Finds bug if adding the filter broke the normal full list ---")
        status, data, _ = client.request("GET", "/api/transactions.php")
        assert status == 200, f"Expected 200 OK, got {status}: {data}"
        assert isinstance(data, list) and len(data) == 5, f"Expected 5 transactions, got {len(data)}: {data}"
        expected_full_order = [
            ("2026-11-01", "Starbucks", "5.00"),
            ("2026-10-31", "Tim Hortons", "10.00"),
            ("2026-10-15", "Shell", "15.00"),
            ("2026-10-01", "Target", "25.00"),
            ("2026-09-30", "Wegmans", "40.00"),
        ]
        for i, (exp_date, exp_merch, exp_amt) in enumerate(expected_full_order):
            assert data[i]["date"] == exp_date, f"Index {i}: Expected date {exp_date}, got {data[i]['date']}"
            assert data[i]["merchant"] == exp_merch, f"Index {i}: Expected merchant {exp_merch}, got {data[i]['merchant']}"
            assert float(data[i]["amount"]) == float(exp_amt), f"Index {i}: Expected amount {exp_amt}, got {data[i]['amount']}"
        print(" -> PASS: Full list returns all 5 transactions, newest first.")

        # ----------------------------------------------------------------------
        # Test 5 - A range with no transactions returns an error instead of an empty list
        # ----------------------------------------------------------------------
        print("\n--- Test 5 - Finds bug if a range with no transactions returns an error instead of an empty list ---")
        status, data, _ = client.request("GET", "/api/transactions.php?start=2026-01-01&end=2026-01-31")
        assert status == 200, f"Expected 200 OK, got {status}: {data}"
        assert data == [], f"Expected empty list [], got {data}"
        print(" -> PASS: 200 OK and [] returned for empty date range.")

        # ----------------------------------------------------------------------
        # Test 6 - A start date after the end date is accepted
        # ----------------------------------------------------------------------
        print("\n--- Test 6 - Finds bug if a start date after the end date is accepted ---")
        status, data, _ = client.request("GET", "/api/transactions.php?start=2026-10-31&end=2026-10-01")
        assert status == 400, f"Expected 400 Bad Request, got {status}: {data}"
        assert isinstance(data, dict) and data.get("error") == "Your start date must be on or before your end date.", \
            f"Expected error message 'Your start date must be on or before your end date.', got {data}"
        print(" -> PASS: 400 Bad Request and expected error message when start > end.")

        # ----------------------------------------------------------------------
        # Test 7 - Only one date is accepted
        # ----------------------------------------------------------------------
        print("\n--- Test 7 - Finds bug if only one date is accepted ---")
        status, data, _ = client.request("GET", "/api/transactions.php?start=2026-10-01")
        assert status == 400, f"Expected 400 Bad Request for only start, got {status}: {data}"
        assert isinstance(data, dict) and data.get("error") == "Choose both a start date and an end date.", \
            f"Expected error 'Choose both a start date and an end date.', got {data}"

        status, data, _ = client.request("GET", "/api/transactions.php?end=2026-10-31")
        assert status == 400, f"Expected 400 Bad Request for only end, got {status}: {data}"
        assert isinstance(data, dict) and data.get("error") == "Choose both a start date and an end date.", \
            f"Expected error 'Choose both a start date and an end date.', got {data}"
        print(" -> PASS: 400 Bad Request and expected error message when only one date parameter is provided.")

        # ----------------------------------------------------------------------
        # Test 8 - Fake or badly formatted dates are accepted
        # ----------------------------------------------------------------------
        print("\n--- Test 8 - Finds bug if fake or badly formatted dates are accepted ---")
        status, data, _ = client.request("GET", "/api/transactions.php?start=2026-13-45&end=2026-10-31")
        assert status == 400, f"Expected 400 Bad Request for 2026-13-45, got {status}: {data}"
        assert isinstance(data, dict) and data.get("error") == "Dates must be real dates in YYYY-MM-DD format.", \
            f"Expected 'Dates must be real dates in YYYY-MM-DD format.', got {data}"

        status, data, _ = client.request("GET", "/api/transactions.php?start=10/01/2026&end=10/31/2026")
        assert status == 400, f"Expected 400 Bad Request for 10/01/2026, got {status}: {data}"
        assert isinstance(data, dict) and data.get("error") == "Dates must be real dates in YYYY-MM-DD format.", \
            f"Expected 'Dates must be real dates in YYYY-MM-DD format.', got {data}"
        print(" -> PASS: 400 Bad Request and expected error message for invalid and malformed dates.")

        # ----------------------------------------------------------------------
        # Test 9 - SQL injection in a date breaks the database
        # ----------------------------------------------------------------------
        print("\n--- Test 9 - Finds bug if SQL injection in a date breaks the database ---")
        status, data, _ = client.request("GET", "/api/transactions.php?start=2026-10-01'%20OR%20'1'='1&end=2026-10-31")
        assert status == 400, f"Expected 400 Bad Request for SQL injection attempt, got {status}: {data}"
        assert isinstance(data, dict) and data.get("error") == "Dates must be real dates in YYYY-MM-DD format.", \
            f"Expected 'Dates must be real dates in YYYY-MM-DD format.', got {data}"

        # Verify all 5 rows for range117 remain intact
        rows_intact = query_db(db_sql).splitlines()
        assert len(rows_intact) == 5, f"Database corrupted! Expected 5 rows, found {len(rows_intact)}"
        print(" -> PASS: SQL injection rejected and database verified intact.")

        # ----------------------------------------------------------------------
        # Test 10 - A user can see someone else’s transactions in a range
        # ----------------------------------------------------------------------
        print("\n--- Test 10 - Finds bug if a user can see someone else’s transactions in a range ---")
        status, data, _ = client.request(
            "POST", "/api/login.php",
            data={"username": "taken111", "password": "Taken111Pass!"}
        )
        assert status == 200, f"Expected 200 for taken111 login, got {status}: {data}"
        print(" -> Authenticated as taken111")

        status, data, _ = client.request("GET", "/api/transactions.php?start=2026-09-01&end=2026-11-30")
        assert status == 200, f"Expected 200 OK, got {status}: {data}"
        assert data == [], f"Expected exactly [] for taken111 with 0 transactions, got: {data}"
        print(" -> PASS: taken111 receives exactly [] within the date range.")

        # ----------------------------------------------------------------------
        # Test 11 - A logged-out visitor can filter transactions
        # ----------------------------------------------------------------------
        print("\n--- Test 11 - Finds bug if a logged-out visitor can filter transactions ---")
        client.clear_cookies()
        status, data, _ = client.request("GET", "/api/transactions.php?start=2026-10-01&end=2026-10-31")
        assert status == 401, f"Expected 401 Unauthorized, got {status}: {data}"
        assert isinstance(data, dict) and data.get("error") == "Authentication required.", \
            f"Expected error 'Authentication required.', got {data}"
        print(" -> PASS: 401 Unauthorized and authentication error returned for unauthenticated request.")

        print("\n==================================================================")
        print(" ALL 11 TEST CASES PASSED SUCCESSFULLY!")
        print("==================================================================")

    finally:
        teardown_environment(php_proc)

if __name__ == "__main__":
    run_tests()
