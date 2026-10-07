#!/usr/bin/env python3
"""
Automated test suite for Subscription Total Spend backend API feature.
Sets up isolated temporary MySQL test database, seeds bob account and subscriptions,
spins up PHP web server with router.php, runs Tests 1-6 simulating Postman requests,
and performs full teardown and cleanup.
"""

import os
import sys
import time
import socket
import json
import subprocess
import urllib.request
import urllib.error
from pathlib import Path

def _find_repo_root():
    curr = Path(__file__).resolve().parent
    while curr != curr.parent:
        if (curr / "backend").is_dir() and (curr / "db").is_dir():
            return curr
        curr = curr.parent
    return Path(__file__).resolve().parent

REPO_DIR = _find_repo_root()
TEST_DB_DIR = Path("/tmp/slushie_sub_test_db_dir")
TEST_SOCKET = "/tmp/slushie_sub_test_db.sock"
TEST_PORT = 3307
BASE_URL = "http://127.0.0.1:8000"
CONFIG_FILE = REPO_DIR / "config.php"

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

import http.cookiejar
import urllib.parse

class NoRedirectHandler(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, req, fp, code, msg, headers, newurl):
        return None

cookie_jar = http.cookiejar.CookieJar()
opener = urllib.request.build_opener(NoRedirectHandler(), urllib.request.HTTPCookieProcessor(cookie_jar))

def login_as(username, password):
    url = f"{BASE_URL}/api/login.php"
    payload = urllib.parse.urlencode({"username": username, "password": password}).encode("utf-8")
    req = urllib.request.Request(
        url,
        data=payload,
        headers={"Content-Type": "application/x-www-form-urlencoded"},
        method="POST"
    )
    try:
        with opener.open(req) as resp:
            return resp.status, resp.read().decode("utf-8")
    except urllib.error.HTTPError as err:
        return err.code, err.read().decode("utf-8")

def http_request(method, path, body=None, headers=None):
    url = f"{BASE_URL}{path}"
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
        with opener.open(req) as resp:
            status = resp.status
            resp_body = resp.read().decode("utf-8")
            try:
                parsed = json.loads(resp_body) if resp_body else None
            except json.JSONDecodeError:
                parsed = resp_body
            return status, parsed
    except urllib.error.HTTPError as err:
        status = err.code
        resp_body = err.read().decode("utf-8")
        try:
            parsed = json.loads(resp_body) if resp_body else None
        except json.JSONDecodeError:
            parsed = resp_body
        return status, parsed

def setup_test_db():
    print("--- [SETUP] Provisioning isolated test database ---")
    run_cmd(f"pkill -f 'mysqld.*{TEST_PORT}' 2>/dev/null || true", check=False, host=True)
    run_cmd(f"rm -rf {TEST_DB_DIR} {TEST_SOCKET}", host=True)
    time.sleep(1)

    # Initialize datadir
    run_cmd(f"/opt/lampp/bin/mysql_install_db --no-defaults --user=$(whoami) --datadir={TEST_DB_DIR}", host=True)

    # Start mysqld daemon on port 3307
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

    # Seed bob and subscription test fixtures using db/seed-all.php
    seed_cmd = ["php", str(REPO_DIR / "db" / "seed-all.php")]
    subprocess.run(seed_cmd, check=True, cwd=str(REPO_DIR))
    print("Seeded bob and subscription test fixtures.")

def teardown_test_db(php_proc):
    print("\n--- [TEARDOWN] Cleaning up isolated test environment ---")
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

def main():
    php_proc = None
    try:
        setup_test_db()

        # Start PHP built-in server with router.php and SLUSHIE_CURRENT_DATE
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
            raise RuntimeError("Failed to start PHP server on port 8000")
        print("PHP web server is ready.")

        print("\n================== RUNNING AUTOMATED TEST SUITE ==================")

        # Step 0: Login as bob
        print("\n--- Step 0: Login as bob ---")
        login_status, login_res = login_as("bob", "secretpassword")
        assert login_status in (200, 302, 303), f"Expected 303/200 on login, got {login_status}: {login_res}"
        print(f"Logged in as bob successfully (status: {login_status})")

        # -------------------------------------------------------------
        # Test 1 - Verify monthly subscription total spend calculation
        # -------------------------------------------------------------
        print("\n--- Test 1: Monthly subscription total spend calculation ---")
        status, data = http_request("GET", "/api/bob/subscriptions")
        print(f"Status: {status}, Response items: {len(data) if isinstance(data, list) else data}")
        assert status == 200, f"Expected 200 OK, got {status}"
        assert isinstance(data, list), f"Expected list of subscriptions, got {type(data)}"

        netflix = next((s for s in data if s["name"] == "Netflix" or str(s["id"]) == "1"), None)
        assert netflix is not None, "Netflix subscription entry not found"
        print(f"Netflix entry: {netflix}")
        assert netflix["totalSpent"] == 47.97, f"Expected totalSpent 47.97, got {netflix['totalSpent']}"
        assert netflix["monthsActive"] == 3, f"Expected monthsActive 3, got {netflix['monthsActive']}"
        print(" -> PASS: Test 1 passed (Netflix totalSpent == 47.97, monthsActive == 3)")

        # -------------------------------------------------------------
        # Test 2 - Verify yearly subscription total spend calculation
        # -------------------------------------------------------------
        print("\n--- Test 2: Yearly subscription total spend calculation ---")
        status, data = http_request("GET", "/api/bob/subscriptions")
        assert status == 200, f"Expected 200 OK, got {status}"

        amazon = next((s for s in data if s["name"] == "Amazon Prime" or str(s["id"]) == "3"), None)
        assert amazon is not None, "Amazon Prime subscription entry not found"
        print(f"Amazon Prime entry: {amazon}")
        assert amazon["totalSpent"] == 139.00, f"Expected totalSpent 139.00, got {amazon['totalSpent']}"
        assert amazon["monthsActive"] == 11, f"Expected monthsActive 11, got {amazon['monthsActive']}"
        print(" -> PASS: Test 2 passed (Amazon Prime totalSpent == 139.00, monthsActive == 11)")

        # -------------------------------------------------------------
        # Test 3 - Verify weekly subscription total spend calculation
        # -------------------------------------------------------------
        print("\n--- Test 3: Weekly subscription total spend calculation ---")
        status, data = http_request("GET", "/api/bob/subscriptions")
        assert status == 200, f"Expected 200 OK, got {status}"

        gym = next((s for s in data if s["name"] == "Gym" or str(s["id"]) == "4"), None)
        assert gym is not None, "Gym subscription entry not found"
        print(f"Gym entry: {gym}")
        assert gym["totalSpent"] == 100.00, f"Expected totalSpent 100.00, got {gym['totalSpent']}"
        assert gym["monthsActive"] == 0, f"Expected monthsActive 0, got {gym['monthsActive']}"
        print(" -> PASS: Test 3 passed (Gym totalSpent == 100.00, monthsActive == 0)")

        # -------------------------------------------------------------
        # Test 4 - Verify total spend recalculates after a cost update
        # -------------------------------------------------------------
        print("\n--- Test 4: Total spend recalculates after a cost update ---")
        patch_status, patch_data = http_request("PATCH", "/api/bob/subscriptions/2", body={"cost": 12.99})
        print(f"PATCH /api/bob/subscriptions/2 status: {patch_status}, response: {patch_data}")
        assert patch_status == 200, f"Expected 200 OK on PATCH, got {patch_status}"

        status, data = http_request("GET", "/api/bob/subscriptions")
        assert status == 200, f"Expected 200 OK on GET, got {status}"
        spotify = next((s for s in data if s["name"] == "Spotify" or str(s["id"]) == "2"), None)
        assert spotify is not None, "Spotify subscription entry not found"
        print(f"Updated Spotify entry: {spotify}")
        assert spotify["totalSpent"] == 103.92, f"Expected totalSpent 103.92, got {spotify['totalSpent']}"
        assert spotify["monthsActive"] == 8, f"Expected monthsActive 8, got {spotify['monthsActive']}"
        print(" -> PASS: Test 4 passed (Spotify totalSpent == 103.92, monthsActive == 8)")

        # -------------------------------------------------------------
        # Test 5 - Verify total spend for a newly created subscription
        # -------------------------------------------------------------
        print("\n--- Test 5: Total spend for a newly created subscription ---")
        new_sub_payload = {
            "name": "Test",
            "cost": 20.00,
            "billingFrequency": "monthly",
            "startDate": "2026-09-28"
        }
        post_status, post_data = http_request("POST", "/api/bob/subscriptions", body=new_sub_payload)
        print(f"POST /api/bob/subscriptions status: {post_status}, response: {post_data}")
        assert post_status == 201, f"Expected 201 Created on POST, got {post_status}"

        status, data = http_request("GET", "/api/bob/subscriptions")
        assert status == 200, f"Expected 200 OK on GET, got {status}"
        new_entry = next((s for s in data if s["name"] == "Test"), None)
        assert new_entry is not None, "Newly created Test subscription entry not found"
        print(f"New Test entry: {new_entry}")
        assert new_entry["monthsActive"] == 0, f"Expected monthsActive 0, got {new_entry['monthsActive']}"
        assert new_entry["totalSpent"] == 20.00, f"Expected totalSpent 20.00, got {new_entry['totalSpent']}"
        print(" -> PASS: Test 5 passed (New entry monthsActive == 0, totalSpent == 20.00)")

        # -------------------------------------------------------------
        # Test 6 - Verify invalid or missing subscription requests are rejected
        # -------------------------------------------------------------
        print("\n--- Test 6: Verify invalid or missing subscription requests are rejected ---")
        # 1. PATCH non-existent ID 999
        patch_err_status, patch_err_data = http_request("PATCH", "/api/bob/subscriptions/999", body={"cost": 15.00})
        print(f"PATCH /api/bob/subscriptions/999 status: {patch_err_status}, response: {patch_err_data}")
        assert patch_err_status == 404, f"Expected 404 Not Found, got {patch_err_status}"

        # 2. POST missing cost field
        post_missing_cost = {
            "name": "TestMissingCost",
            "billingFrequency": "monthly",
            "startDate": "2026-09-28"
        }
        post_err_status, post_err_data = http_request("POST", "/api/bob/subscriptions", body=post_missing_cost)
        print(f"POST /api/bob/subscriptions (missing cost) status: {post_err_status}, response: {post_err_data}")
        assert post_err_status == 400, f"Expected 400 Bad Request, got {post_err_status}"
        print(" -> PASS: Test 6 passed (PATCH 999 returned 404, POST missing cost returned 400)")

        print("\n================== ALL 6 TESTS PASSED SUCCESSFULLY! ==================")

    finally:
        teardown_test_db(php_proc)

if __name__ == "__main__":
    main()

