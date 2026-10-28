#!/usr/bin/env python3
"""
Automated test suite for backend API "Edit Subscriptions" functionality.
Sets up an isolated temporary MySQL test database, seeds bob and other5@slushie.com accounts,
runs Test 1, Test 2, and Test 3 locally, reports detailed pass/fail results,
and tears down all temporary test infrastructure completely.
"""

import os
import sys
import time
import socket
import json
import re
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
TEST_DB_DIR = Path("/tmp/slushie_edit_test_db_dir")
TEST_SOCKET = "/tmp/slushie_edit_test_db.sock"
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

class NoRedirectHandler(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, req, fp, code, msg, headers, newurl):
        return None

class TestClient:
    def __init__(self, base_url):
        self.base_url = base_url
        self.cookie_jar = http.cookiejar.CookieJar()
        self.opener = urllib.request.build_opener(
            NoRedirectHandler(),
            urllib.request.HTTPCookieProcessor(self.cookie_jar)
        )

    def login(self, username, password):
        self.cookie_jar.clear()
        url = f"{self.base_url}/api/login.php"
        payload = json.dumps({"username": username, "password": password}).encode("utf-8")
        req = urllib.request.Request(
            url,
            data=payload,
            headers={
                "Content-Type": "application/json",
                "Accept": "application/json",
            },
            method="POST"
        )
        try:
            with self.opener.open(req) as resp:
                body = resp.read().decode("utf-8")
                return resp.status, body
        except urllib.error.HTTPError as err:
            body = err.read().decode("utf-8")
            return err.code, body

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

    # Seed users and subscription data directly via PHP PDO
    seed_php = (
        "require_once 'backend/db.php'; "
        "$pdo = db(); "
        "$pdo->exec('DELETE FROM subscriptions'); "
        "$pdo->exec('DELETE FROM users'); "
        "$stmt = $pdo->prepare('INSERT INTO users (username, password) VALUES (?, ?)'); "
        "$stmt->execute(['bob', password_hash('secretpassword', PASSWORD_BCRYPT)]); "
        "$bobId = (int) $pdo->lastInsertId(); "
        "$stmt->execute(['other5@slushie.com', password_hash('OtherTeamSlushie!', PASSWORD_BCRYPT)]); "
        "$otherId = (int) $pdo->lastInsertId(); "
        "$stmtSub = $pdo->prepare('INSERT INTO subscriptions (id, user_id, name, amount, billing_period, start_date) VALUES (?, ?, ?, ?, ?, ?)'); "
        "$stmtSub->execute([2, $bobId, 'Spotify', 9.99, 'monthly', '2026-01-28']); "
        "$stmtSub->execute([4, $otherId, 'Hulu', 7.99, 'Monthly', '2026-05-12']); "
    )
    subprocess.run(["php", "-r", seed_php], check=True, cwd=str(REPO_DIR))
    print("Provisioned test users (bob, other5@slushie.com) and subscriptions (Spotify id:2, Hulu id:4).")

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
        print("Deleted temporary test database directory.")

    if Path(TEST_SOCKET).exists():
        run_cmd(f"rm -f {TEST_SOCKET}", check=False, host=True)

    if CONFIG_FILE.exists():
        CONFIG_FILE.unlink()
        print("Removed temporary config.php.")
    print("Teardown complete.")

def run_all_tests():
    client = TestClient(BASE_URL)
    results = {}

    # =========================================================================
    # Test 1 - Verifies that a subscription can be updated properly
    # =========================================================================
    print("\n=======================================================")
    print("TEST 1: Verifies that a subscription can be updated properly")
    print("=======================================================")
    t1_passed = True
    try:
        # Step 1.1: POST /api/login.php with {"username": "bob", "password": "secretpassword"}
        print("Step 1.1: POST /api/login.php with bob's credentials...")
        status, body = client.login("bob", "secretpassword")
        print(f" -> Status: {status}")
        assert status in (200, 302, 303), f"Expected 200 OK or 303 See Other, got {status}"
        print(" -> PASS: Logged in successfully as bob.")

        # Step 1.2: PATCH /api/bob/subscriptions/2 with body {"cost": 12.99}
        print("Step 1.2: PATCH /api/bob/subscriptions/2 with {\"cost\": 12.99}...")
        status, body = client.request("PATCH", "/api/bob/subscriptions/2", body={"cost": 12.99})
        print(f" -> Status: {status}, Body: {body}")
        assert status == 200, f"Expected 200 OK, got {status}"
        assert isinstance(body, dict), f"Expected response body to be a dict, got {type(body)}"
        assert float(body.get("cost", 0)) == 12.99, f"Expected cost 12.99, got {body.get('cost')}"
        print(" -> PASS: PATCH returned 200 OK with updated cost 12.99.")

        # Step 1.3: GET /api/bob/subscriptions
        print("Step 1.3: GET /api/bob/subscriptions...")
        status, body = client.request("GET", "/api/bob/subscriptions")
        print(f" -> Status: {status}, Body: {body}")
        assert status == 200, f"Expected 200 OK, got {status}"
        assert isinstance(body, list), f"Expected list of subscriptions, got {type(body)}"

        spotify = next((s for s in body if str(s.get("id")) == "2" or s.get("name") == "Spotify"), None)
        assert spotify is not None, "Spotify entry (id '2') not found in response list"
        print(f" -> Found Spotify entry: {spotify}")

        assert float(spotify.get("cost", 0)) == 12.99, f"Expected cost 12.99, got {spotify.get('cost')}"
        print(" -> PASS: Spotify cost is 12.99.")

        assert float(spotify.get("totalSpent", 0)) == 103.92, f"Expected totalSpent 103.92, got {spotify.get('totalSpent')}"
        print(" -> PASS: Spotify totalSpent is 103.92 (8 billing cycles * $12.99).")

        assert int(spotify.get("monthsActive", 0)) == 8, f"Expected monthsActive 8, got {spotify.get('monthsActive')}"
        print(" -> PASS: Spotify monthsActive is 8, unchanged by the edit.")

    except Exception as e:
        print(f" -> FAIL in Test 1: {e}")
        t1_passed = False

    results["Test 1 - Subscription update, totalSpent & monthsActive"] = t1_passed

    # =========================================================================
    # Test 2 - Verifies that updating a subscription doesn't modify other accounts
    # =========================================================================
    print("\n=======================================================")
    print("TEST 2: Verifies that updating a subscription doesn't modify other accounts")
    print("=======================================================")
    t2_passed = True
    try:
        # Step 2.1: POST /api/login.php with other5@slushie.com
        print("Step 2.1: POST /api/login.php as other5@slushie.com...")
        status, body = client.login("other5@slushie.com", "OtherTeamSlushie!")
        print(f" -> Status: {status}")
        assert status in (200, 302, 303), f"Expected 200 OK or 303 See Other, got {status}"
        print(" -> PASS: Logged in successfully as other5@slushie.com.")

        # Step 2.2: GET /api/other5@slushie.com/subscriptions
        print("Step 2.2: GET /api/other5@slushie.com/subscriptions...")
        status, body = client.request("GET", "/api/other5@slushie.com/subscriptions")
        print(f" -> Status: {status}, Body: {body}")
        assert status == 200, f"Expected 200 OK, got {status}"
        assert isinstance(body, list), f"Expected list of subscriptions, got {type(body)}"

        hulu = next((s for s in body if str(s.get("id")) == "4" or s.get("name") == "Hulu"), None)
        assert hulu is not None, "Hulu entry (id '4') not found in other5 subscriptions"
        initial_cost = float(hulu.get("cost", 0))
        initial_total_spent = float(hulu.get("totalSpent", 0))
        print(f" -> Noted Hulu initial cost: {initial_cost}, initial totalSpent: {initial_total_spent}")
        assert initial_cost == 7.99, f"Expected initial cost 7.99, got {initial_cost}"
        print(" -> PASS: Noted Hulu entry cost ($7.99) and totalSpent.")

        # Step 2.3: POST /api/login.php with bob
        print("Step 2.3: POST /api/login.php as bob...")
        status, body = client.login("bob", "secretpassword")
        print(f" -> Status: {status}")
        assert status in (200, 302, 303), f"Expected 200 OK or 303 See Other, got {status}"
        print(" -> PASS: Logged in successfully as bob.")

        # Step 2.4: PATCH /api/bob/subscriptions/2 with {"cost": 12.99}
        print("Step 2.4: PATCH /api/bob/subscriptions/2 with {\"cost\": 12.99}...")
        status, body = client.request("PATCH", "/api/bob/subscriptions/2", body={"cost": 12.99})
        print(f" -> Status: {status}, Body: {body}")
        assert status == 200, f"Expected 200 OK, got {status}"
        print(" -> PASS: Bob's subscription updated with status 200 OK.")

        # Step 2.5: Attempt to update other5@slushie.com's subscription while logged in as bob
        print("Step 2.5: Attempt PATCH /api/other5@slushie.com/subscriptions/4 while logged in as bob...")
        status, body = client.request("PATCH", "/api/other5@slushie.com/subscriptions/4", body={"cost": 12.99})
        print(f" -> Status: {status}, Body: {body}")
        assert status == 403, f"Expected 403 Forbidden, got {status}"
        print(" -> PASS: Unauthorized cross-user update rejected with 403 Forbidden.")

        # Step 2.6: POST /api/login.php with other5@slushie.com
        print("Step 2.6: POST /api/login.php as other5@slushie.com...")
        status, body = client.login("other5@slushie.com", "OtherTeamSlushie!")
        print(f" -> Status: {status}")
        assert status in (200, 302, 303), f"Expected 200 OK or 303 See Other, got {status}"
        print(" -> PASS: Logged in back as other5@slushie.com.")

        # Step 2.7: GET /api/other5@slushie.com/subscriptions
        print("Step 2.7: GET /api/other5@slushie.com/subscriptions...")
        status, body = client.request("GET", "/api/other5@slushie.com/subscriptions")
        print(f" -> Status: {status}, Body: {body}")
        assert status == 200, f"Expected 200 OK, got {status}"
        assert isinstance(body, list), f"Expected list of subscriptions, got {type(body)}"

        hulu_after = next((s for s in body if str(s.get("id")) == "4" or s.get("name") == "Hulu"), None)
        assert hulu_after is not None, "Hulu entry not found in other5 subscriptions after bob's action"
        after_cost = float(hulu_after.get("cost", 0))
        after_total_spent = float(hulu_after.get("totalSpent", 0))

        assert after_cost == 7.99, f"Expected Hulu cost to remain 7.99, got {after_cost}"
        assert after_total_spent == initial_total_spent, f"Expected totalSpent to remain {initial_total_spent}, got {after_total_spent}"
        print(" -> PASS: other5@slushie.com's Hulu entry remains unchanged with cost 7.99 and original totalSpent.")

    except Exception as e:
        print(f" -> FAIL in Test 2: {e}")
        t2_passed = False

    results["Test 2 - Cross-account authorization and isolation"] = t2_passed

    # =========================================================================
    # Test 3 - Verifies that a malformed subscription update request is denied
    # =========================================================================
    print("\n=======================================================")
    print("TEST 3: Verifies that a malformed subscription update request is denied")
    print("=======================================================")
    t3_passed = True
    try:
        # Step 3.1: POST /api/login.php as bob
        print("Step 3.1: POST /api/login.php as bob...")
        status, body = client.login("bob", "secretpassword")
        print(f" -> Status: {status}")
        assert status in (200, 302, 303), f"Expected 200 OK or 303 See Other, got {status}"
        print(" -> PASS: Logged in successfully as bob.")

        # Step 3.2: PATCH /api/bob/subscriptions/999 with {"cost": 15.00}
        print("Step 3.2: PATCH /api/bob/subscriptions/999 (non-existent id) with {\"cost\": 15.00}...")
        status, body = client.request("PATCH", "/api/bob/subscriptions/999", body={"cost": 15.00})
        print(f" -> Status: {status}, Body: {body}")
        assert status == 404, f"Expected 404 Not Found, got {status}"
        err_str = body.get("error", "") if isinstance(body, dict) else str(body)
        assert "subscription not found." in err_str.lower(), f"Expected 'Subscription not found.' error message, got '{err_str}'"
        print(" -> PASS: 404 Not Found with message 'Subscription not found.'")

        # Step 3.3: PATCH /api/bob/subscriptions/2 with non-numeric cost: {"cost": "invalid_cost"}
        print("Step 3.3: PATCH /api/bob/subscriptions/2 with non-numeric cost: {\"cost\": \"invalid_cost\"}...")
        status, body = client.request("PATCH", "/api/bob/subscriptions/2", body={"cost": "invalid_cost"})
        print(f" -> Status: {status}, Body: {body}")
        assert status == 400, f"Expected 400 Bad Request, got {status}"
        err_str = body.get("error", "") if isinstance(body, dict) else str(body)
        assert "cost must be a positive number." in err_str.lower(), f"Expected 'Cost must be a positive number.' error message, got '{err_str}'"
        print(" -> PASS: 400 Bad Request with message 'Cost must be a positive number.'")

        # Step 3.4: PATCH /api/bob/subscriptions/2 with non-positive cost: {"cost": -5.00}
        print("Step 3.4: PATCH /api/bob/subscriptions/2 with non-positive cost: {\"cost\": -5.00}...")
        status, body = client.request("PATCH", "/api/bob/subscriptions/2", body={"cost": -5.00})
        print(f" -> Status: {status}, Body: {body}")
        assert status == 400, f"Expected 400 Bad Request, got {status}"
        err_str = body.get("error", "") if isinstance(body, dict) else str(body)
        assert "cost must be a positive number." in err_str.lower(), f"Expected 'Cost must be a positive number.' error message, got '{err_str}'"
        print(" -> PASS: 400 Bad Request with message 'Cost must be a positive number.'")

        # Step 3.5: PATCH /api/bob/subscriptions/2 with invalid date format: {"startDate": "2026-13-45"}
        print("Step 3.5: PATCH /api/bob/subscriptions/2 with invalid date format: {\"startDate\": \"2026-13-45\"}...")
        status, body = client.request("PATCH", "/api/bob/subscriptions/2", body={"startDate": "2026-13-45"})
        print(f" -> Status: {status}, Body: {body}")
        assert status == 400, f"Expected 400 Bad Request, got {status}"
        err_str = body.get("error", "") if isinstance(body, dict) else str(body)
        norm_err = re.sub(r"\s+", "", err_str.lower())
        assert ("startdatemustbeinyyyy-mm-ddformat" in norm_err or "must be in yyyy-mm-dd format" in err_str.lower()), \
            f"Expected 'Start Date must be in YYYY-MM-DD format.' error message, got '{err_str}'"
        print(" -> PASS: 400 Bad Request with message 'Start Date must be in YYYY-MM-DD format.'")

    except Exception as e:
        print(f" -> FAIL in Test 3: {e}")
        t3_passed = False

    results["Test 3 - Malformed subscription update rejection"] = t3_passed

    return results

def main():
    php_proc = None
    all_passed = True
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

        results = run_all_tests()

        print("\n=======================================================")
        print("                 TEST EXECUTION REPORT                 ")
        print("=======================================================")
        for test_name, passed in results.items():
            status_text = "PASS" if passed else "FAIL"
            print(f"[{status_text}] {test_name}")
            if not passed:
                all_passed = False
        print("=======================================================\n")

        if all_passed:
            print("ALL TEST SUITES PASSED SUCCESSFULLY!")
        else:
            print("ONE OR MORE TESTS FAILED!")
            sys.exit(1)

    finally:
        teardown_test_db(php_proc)

if __name__ == "__main__":
    main()

