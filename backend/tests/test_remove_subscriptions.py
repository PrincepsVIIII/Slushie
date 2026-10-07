#!/usr/bin/env python3
"""
Automated test suite for 'Remove Subscriptions' backend API feature.
Simulates Postman requests with session cookie handling across requests.
Executes Test 1, Test 2, and Test 3 locally with isolated MySQL test DB.
Performs full teardown and cleanup upon completion.
"""

import os
import sys
import time
import socket
import json
import subprocess
import http.cookiejar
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
TEST_DB_DIR = Path("/tmp/slushie_remove_sub_test_db_dir")
TEST_SOCKET = "/tmp/slushie_remove_sub_test_db.sock"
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

class HttpSession:
    """HTTP Client that maintains cookies across requests, simulating a browser/Postman session."""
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

    # Seed test users and subscriptions
    seed_database()

def seed_database():
    seed_cmd = ["php", str(REPO_DIR / "db" / "seed-all.php")]
    subprocess.run(seed_cmd, check=True, cwd=str(REPO_DIR))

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

def run_tests():
    session = HttpSession(BASE_URL)

    # =========================================================================
    # Test 1 - Verifies that a subscription can be removed properly
    # =========================================================================
    print("\n=======================================================")
    print("Test 1 - Verifies that a subscription can be removed properly")
    print("=======================================================")

    # 1. POST /api/login.php with body { "username": "bob", "password": "secretpassword" }
    status, data, _ = session.request(
        "POST", "/api/login.php",
        body={"username": "bob", "password": "secretpassword"}
    )
    print(f"POST /api/login.php -> Status: {status}")
    assert status in (200, 303), f"Expected 200 OK or 303 See Other, got {status}"
    print(" -> PASS: Logged in as bob (status 200/303)")

    # 2. GET /api/bob/subscriptions
    status, data, _ = session.request("GET", "/api/bob/subscriptions")
    print(f"GET /api/bob/subscriptions -> Status: {status}, Total count: {len(data) if isinstance(data, list) else data}")
    assert status == 200, f"Expected 200 OK, got {status}"
    assert isinstance(data, list), f"Expected list of subscriptions, got {type(data)}"
    gym = next((s for s in data if str(s.get("id")) == "4" or s.get("name") == "Gym"), None)
    assert gym is not None, "Gym entry (id '4') not found in bob's subscriptions"
    assert str(gym.get("id")) == "4", f"Expected Gym id '4', got {gym.get('id')}"
    print(f" -> PASS: Gym entry (id '4') exists: {gym['name']}")

    # 3. DELETE /api/bob/subscriptions/4
    status, data, _ = session.request("DELETE", "/api/bob/subscriptions/4")
    print(f"DELETE /api/bob/subscriptions/4 -> Status: {status}, Response: {data}")
    assert status in (200, 204), f"Expected 200 OK or 204 No Content, got {status}"
    print(" -> PASS: Subscription 4 removed successfully")

    # 4. GET /api/bob/subscriptions
    status, data, _ = session.request("GET", "/api/bob/subscriptions")
    print(f"GET /api/bob/subscriptions -> Status: {status}, Total count: {len(data) if isinstance(data, list) else data}")
    assert status == 200, f"Expected 200 OK, got {status}"
    assert isinstance(data, list), f"Expected list, got {type(data)}"
    gym_after = next((s for s in data if str(s.get("id")) == "4" or s.get("name") == "Gym"), None)
    assert gym_after is None, f"Expected Gym (id '4') to be removed, but still found: {gym_after}"
    print(" -> PASS: Gym entry (id '4') is no longer present")

    remaining_names = [s.get("name") for s in data]
    for expected_name in ["Netflix", "Spotify", "Amazon Prime"]:
        assert expected_name in remaining_names, f"Expected {expected_name} to remain intact, found: {remaining_names}"
    print(f" -> PASS: Remaining subscriptions remain intact: {remaining_names}")


    # =========================================================================
    # Test 2 - Verifies that removed a subscription doesn't modify other accounts
    # =========================================================================
    print("\n=======================================================")
    print("Test 2 - Verifies that removing a subscription doesn't modify other accounts")
    print("=======================================================")

    # Reset seed data so bob has Gym (id 4) and other5 has Hulu (id 1)
    seed_database()
    session.clear_cookies()

    # 1. POST /api/login.php with body { "username": "other5@slushie.com", "password": "OtherTeamSlushie!" }
    status, data, _ = session.request(
        "POST", "/api/login.php",
        body={"username": "other5@slushie.com", "password": "OtherTeamSlushie!"}
    )
    print(f"POST /api/login.php (other5) -> Status: {status}")
    assert status in (200, 303), f"Expected 200 OK or 303 See Other, got {status}"
    print(" -> PASS: Logged in as other5@slushie.com")

    # 2. GET /api/other5@slushie.com/subscriptions
    status, data, _ = session.request("GET", "/api/other5@slushie.com/subscriptions")
    print(f"GET /api/other5@slushie.com/subscriptions -> Status: {status}, Items: {data}")
    assert status == 200, f"Expected 200 OK, got {status}"
    assert isinstance(data, list), f"Expected list, got {type(data)}"
    hulu = next((s for s in data if s.get("name") == "Hulu" or str(s.get("id")) == "1"), None)
    assert hulu is not None, "Hulu subscription not found for other5@slushie.com"
    print(f" -> PASS: Confirmed Hulu exists: {hulu}")

    # 3. POST /api/login.php with body { "username": "bob", "password": "secretpassword" }
    status, data, _ = session.request(
        "POST", "/api/login.php",
        body={"username": "bob", "password": "secretpassword"}
    )
    print(f"POST /api/login.php (bob) -> Status: {status}")
    assert status in (200, 303), f"Expected 200 OK or 303 See Other, got {status}"
    print(" -> PASS: Logged in as bob")

    # 4. DELETE /api/bob/subscriptions/4
    status, data, _ = session.request("DELETE", "/api/bob/subscriptions/4")
    print(f"DELETE /api/bob/subscriptions/4 -> Status: {status}")
    assert status in (200, 204), f"Expected 200 OK or 204 No Content, got {status}"
    print(" -> PASS: Deleted bob's subscription 4")

    # 5. Attempt to delete other5@slushie.com's subscription while logged in as bob via DELETE /api/other5@slushie.com/subscriptions/1
    status, data, _ = session.request("DELETE", "/api/other5@slushie.com/subscriptions/1")
    print(f"DELETE /api/other5@slushie.com/subscriptions/1 (as bob) -> Status: {status}, Response: {data}")
    assert status == 403, f"Expected 403 Forbidden, got {status}"
    print(" -> PASS: 403 Forbidden returned when attempting to delete another user's subscription")

    # 6. POST /api/login.php with body { "username": "other5@slushie.com", "password": "OtherTeamSlushie!" }
    status, data, _ = session.request(
        "POST", "/api/login.php",
        body={"username": "other5@slushie.com", "password": "OtherTeamSlushie!"}
    )
    print(f"POST /api/login.php (other5) -> Status: {status}")
    assert status in (200, 303), f"Expected 200 OK or 303 See Other, got {status}"
    print(" -> PASS: Logged back in as other5@slushie.com")

    # 7. GET /api/other5@slushie.com/subscriptions
    status, data, _ = session.request("GET", "/api/other5@slushie.com/subscriptions")
    print(f"GET /api/other5@slushie.com/subscriptions -> Status: {status}, Items: {data}")
    assert status == 200, f"Expected 200 OK, got {status}"
    assert isinstance(data, list), f"Expected list, got {type(data)}"
    hulu_after = next((s for s in data if s.get("name") == "Hulu" or str(s.get("id")) == "1"), None)
    assert hulu_after is not None, "Hulu subscription was unexpectedly removed!"
    print(f" -> PASS: other5@slushie.com subscription list remains unchanged and still contains Hulu: {hulu_after}")


    # =========================================================================
    # Test 3 - Verifies that a malformed subscription removal request is denied
    # =========================================================================
    print("\n=======================================================")
    print("Test 3 - Verifies that a malformed subscription removal request is denied")
    print("=======================================================")

    # 1. Without an active session (no session cookie), simulate DELETE /api/bob/subscriptions/1
    unauth_session = HttpSession(BASE_URL)
    status, data, _ = unauth_session.request("DELETE", "/api/bob/subscriptions/1")
    print(f"DELETE /api/bob/subscriptions/1 (unauthenticated) -> Status: {status}, Response: {data}")
    assert status == 401, f"Expected 401 Unauthorized, got {status}"
    error_msg = data.get("error", "") if isinstance(data, dict) else str(data)
    assert "Authentication required." in error_msg, f"Expected error 'Authentication required.', got '{error_msg}'"
    print(" -> PASS: 401 Unauthorized with 'Authentication required.'")

    # 2. POST /api/login.php with body { "username": "bob", "password": "secretpassword" }
    status, data, _ = unauth_session.request(
        "POST", "/api/login.php",
        body={"username": "bob", "password": "secretpassword"}
    )
    print(f"POST /api/login.php (bob) -> Status: {status}")
    assert status in (200, 303), f"Expected 200 OK or 303 See Other, got {status}"
    print(" -> PASS: Logged in as bob")

    # 3. DELETE /api/bob/subscriptions/999 (an id that does not exist)
    status, data, _ = unauth_session.request("DELETE", "/api/bob/subscriptions/999")
    print(f"DELETE /api/bob/subscriptions/999 -> Status: {status}, Response: {data}")
    assert status == 404, f"Expected 404 Not Found, got {status}"
    error_msg = data.get("error", "") if isinstance(data, dict) else str(data)
    assert "Subscription not found." in error_msg, f"Expected error 'Subscription not found.', got '{error_msg}'"
    print(" -> PASS: 404 Not Found with 'Subscription not found.'")

    # 4. DELETE /api/bob/subscriptions/abc (a non-numeric subscription id)
    status, data, _ = unauth_session.request("DELETE", "/api/bob/subscriptions/abc")
    print(f"DELETE /api/bob/subscriptions/abc -> Status: {status}, Response: {data}")
    assert status == 400, f"Expected 400 Bad Request, got {status}"
    error_msg = data.get("error", "") if isinstance(data, dict) else str(data)
    assert "Invalid subscription id." in error_msg, f"Expected error 'Invalid subscription id.', got '{error_msg}'"
    print(" -> PASS: 400 Bad Request with 'Invalid subscription id.'")

    # 5. DELETE /api/bob/subscriptions (missing subscription id)
    status, data, _ = unauth_session.request("DELETE", "/api/bob/subscriptions")
    print(f"DELETE /api/bob/subscriptions -> Status: {status}, Response: {data}")
    assert status in (400, 405), f"Expected 400 Bad Request or 405 Method Not Allowed, got {status}"
    print(" -> PASS: 400 Bad Request (or 405) on missing subscription id")

    print("\n=======================================================")
    print("ALL TESTS (Test 1, Test 2, Test 3) PASSED SUCCESSFULLY!")
    print("=======================================================")

def main():
    php_proc = None
    try:
        setup_test_db()

        # Start PHP built-in server with router.php
        print(f"\nStarting PHP web server on {BASE_URL}...")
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

        run_tests()

    finally:
        teardown_test_db(php_proc)

if __name__ == "__main__":
    main()

