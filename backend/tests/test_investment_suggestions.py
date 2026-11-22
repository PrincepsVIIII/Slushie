#!/usr/bin/env python3
"""
Automated backend test suite for Investment Suggestions API (/api/investment_suggestions.php).
Feature: Investing suggestions backend.

Conforms strictly to CSE Software Development Standards:
- Test 1 - Finds bug if GET investment suggestions fails to return growth prompts for users with surplus funds and long-term goals
- Test 2 - Finds bug if GET investment suggestions fails to prioritize liquid/HYSA prompts when emergency fund goal is incomplete
- Test 3 - Finds bug if GET investment suggestions does not correctly compute the available funds pool from user accounts
- Test 4 - Finds bug if GET investment suggestions returns suggestions based on another user's goals or funds
- Test 5 - Finds bug if unauthenticated requests to investment suggestions are not rejected with 401 Unauthorized
- Test 6 - Finds bug if GET investment suggestions fails to return informational guidance prompts when the user has no set goals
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
from pathlib import Path

def _find_repo_root():
    curr = Path(__file__).resolve().parent
    while curr != curr.parent:
        if (curr / "backend").is_dir() and (curr / "db").is_dir():
            return curr
        curr = curr.parent
    return Path(__file__).resolve().parent

REPO_DIR = _find_repo_root()
TEST_DB_DIR = Path("/tmp/slushie_invest_test_db_dir")
TEST_PORT = 3307
HTTP_PORT = 8000
BASE_URL = f"http://127.0.0.1:{HTTP_PORT}"
CONFIG_FILE = REPO_DIR / "config.php"

ORIGINAL_CONFIG = None
if CONFIG_FILE.exists():
    ORIGINAL_CONFIG = CONFIG_FILE.read_text()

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
    subprocess.run(["pkill", "-f", f"mariadbd.*{TEST_PORT}"], stderr=subprocess.DEVNULL)
    subprocess.run(["pkill", "-f", f"mysqld.*{TEST_PORT}"], stderr=subprocess.DEVNULL)
    wait_for_port_closed(TEST_PORT, timeout=5)

    if TEST_DB_DIR.exists():
        shutil.rmtree(TEST_DB_DIR, ignore_errors=True)

    # Initialize datadir using mariadb-install-db
    res = subprocess.run(
        [
            "mariadb-install-db",
            "--no-defaults",
            "--auth-root-authentication-method=normal",
            f"--datadir={TEST_DB_DIR}"
        ],
        stdout=subprocess.PIPE,
        stderr=subprocess.PIPE,
        text=True
    )
    if res.returncode != 0:
        raise RuntimeError(f"mariadb-install-db failed:\n{res.stdout}\n{res.stderr}")

    # Launch mariadbd daemon
    mariadbd_cmd = [
        "mariadbd",
        "--no-defaults",
        f"--datadir={TEST_DB_DIR}",
        f"--port={TEST_PORT}",
        "--skip-socket",
        "--bind-address=127.0.0.1"
    ]
    db_proc = subprocess.Popen(mariadbd_cmd, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)

    if not wait_for_port(TEST_PORT, timeout=20):
        db_proc.kill()
        raise RuntimeError(f"MariaDB test server failed to listen on port {TEST_PORT}")

    print(f"MariaDB server successfully listening on 127.0.0.1:{TEST_PORT}")

    # Provision user and database
    sql_init = (
        "CREATE DATABASE IF NOT EXISTS slushiedev CHARACTER SET utf8mb4; "
        "CREATE USER IF NOT EXISTS 'slushieapp'@'127.0.0.1' IDENTIFIED BY 'testpass'; "
        "GRANT ALL PRIVILEGES ON slushiedev.* TO 'slushieapp'@'127.0.0.1'; "
        "FLUSH PRIVILEGES;"
    )
    res = subprocess.run(
        ["mariadb", "-h", "127.0.0.1", "-P", str(TEST_PORT), "-u", "root", "-e", sql_init],
        stdout=subprocess.PIPE,
        stderr=subprocess.PIPE,
        text=True
    )
    if res.returncode != 0:
        raise RuntimeError(f"Failed to provision database/user:\n{res.stdout}\n{res.stderr}")

    # Write temporary config.php
    config_content = f"""<?php
define('DB_HOST', '127.0.0.1');
define('DB_PORT', {TEST_PORT});
define('DB_NAME', 'slushiedev');
define('DB_USER', 'slushieapp');
define('DB_PASS', 'testpass');
"""
    CONFIG_FILE.write_text(config_content)
    print("Temporary config.php created.")

    # Start PHP built-in server
    subprocess.run(["pkill", "-f", f"php -S 127.0.0.1:{HTTP_PORT}"], stderr=subprocess.DEVNULL)
    wait_for_port_closed(HTTP_PORT, timeout=5)

    php_cmd = ["php", "-S", f"127.0.0.1:{HTTP_PORT}", "router.php"]
    php_proc = subprocess.Popen(php_cmd, cwd=str(REPO_DIR), stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)

    if not wait_for_port(HTTP_PORT, timeout=15):
        php_proc.kill()
        raise RuntimeError(f"PHP server failed to start on 127.0.0.1:{HTTP_PORT}")

    print(f"PHP server listening at {BASE_URL}")
    return db_proc, php_proc

def teardown_environment(db_proc, php_proc):
    print("\n==================================================================")
    print(" [TEARDOWN] Cleaning up temporary test database and server")
    print("==================================================================")
    if php_proc:
        php_proc.terminate()
        try:
            php_proc.wait(timeout=3)
        except Exception:
            php_proc.kill()
        print("Stopped PHP built-in server.")

    if db_proc:
        db_proc.terminate()
        try:
            db_proc.wait(timeout=5)
        except Exception:
            db_proc.kill()
        print("Stopped MariaDB server.")

    subprocess.run(["pkill", "-f", f"mariadbd.*{TEST_PORT}"], stderr=subprocess.DEVNULL)
    subprocess.run(["pkill", "-f", f"php -S 127.0.0.1:{HTTP_PORT}"], stderr=subprocess.DEVNULL)

    if TEST_DB_DIR.exists():
        shutil.rmtree(TEST_DB_DIR, ignore_errors=True)
        print(f"Deleted temporary database directory: {TEST_DB_DIR}")

    if ORIGINAL_CONFIG is not None:
        CONFIG_FILE.write_text(ORIGINAL_CONFIG)
        print("Restored original config.php.")

class SlushieClient:
    def __init__(self, base_url):
        self.base_url = base_url
        self.cookie_jar = http.cookiejar.CookieJar()
        self.opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(self.cookie_jar))

    def clear_cookies(self):
        self.cookie_jar.clear()

    def request(self, method, path, data=None, headers=None):
        url = f"{self.base_url}{path}"
        req_headers = headers or {}
        body = None
        if data is not None:
            if isinstance(data, dict):
                body = json.dumps(data).encode("utf-8")
                req_headers["Content-Type"] = "application/json"
            elif isinstance(data, bytes):
                body = data
            elif isinstance(data, str):
                body = data.encode("utf-8")

        req = urllib.request.Request(url, data=body, headers=req_headers, method=method)
        try:
            with self.opener.open(req) as resp:
                status = resp.status
                resp_body = resp.read().decode("utf-8")
                try:
                    parsed = json.loads(resp_body)
                except Exception:
                    parsed = resp_body
                return status, parsed
        except urllib.error.HTTPError as e:
            err_body = e.read().decode("utf-8")
            try:
                parsed = json.loads(err_body)
            except Exception:
                parsed = err_body
            return e.code, parsed

    def login(self, username, password):
        self.clear_cookies()
        status, data = self.request("POST", "/api/login.php", {"username": username, "password": password})
        return status, data

def run_tests():
    client = SlushieClient(BASE_URL)

    # Trigger SUDO-dbseed
    print("\n--- [AUTO-SEEDING] Executing SUDO-dbseed routine ---")
    status, seed_res = client.login("SUDO-dbseed", "TeamSlushie!")
    print(f"SUDO-dbseed response: status={status}, body={seed_res}")
    assert status == 200, f"Expected 200 from SUDO-dbseed, got {status}: {seed_res}"
    assert isinstance(seed_res, dict) and seed_res.get("success") is True, f"SUDO-dbseed failed: {seed_res}"
    print(" -> PASS: Database seeded successfully.")

    print("\n==================================================================")
    print(" Running Backend Acceptance Test Suite (6 Tests)")
    print("==================================================================")

    # Test 1
    print("\n--- Test 1 - Finds bug if GET investment suggestions fails to return growth prompts for users with surplus funds and long-term goals ---")
    status, login_res = client.login("test100@slushie.com", "secretpassword")
    assert status == 200, f"Login failed for test100@slushie.com: status={status}, res={login_res}"

    status, body = client.request("GET", "/api/investment_suggestions.php")
    assert status == 200, f"Expected 200 OK, got {status}: {body}"
    assert isinstance(body, dict), f"Expected dict body, got {type(body)}"

    funds_pool = float(body.get("fundsPool", 0))
    print(f"Funds pool for test100: {funds_pool}")
    assert funds_pool > 5000.00, f"Expected fundsPool > 5000.00, got {funds_pool}"

    suggestions = body.get("suggestions", [])
    assert isinstance(suggestions, list), f"Expected suggestions list, got {type(suggestions)}"

    index_fund_sugg = next((s for s in suggestions if s.get("area") == "Broad-Market Index Funds" and s.get("category") == "Growth"), None)
    assert index_fund_sugg is not None, f"Missing 'Broad-Market Index Funds' (Growth) suggestion: {suggestions}"
    assert bool(index_fund_sugg.get("prompt")), f"Empty prompt in Broad-Market Index Funds suggestion: {index_fund_sugg}"

    roth_ira_sugg = next((s for s in suggestions if s.get("area") == "Roth IRA" and s.get("category") == "Retirement"), None)
    assert roth_ira_sugg is not None, f"Missing 'Roth IRA' (Retirement) suggestion: {suggestions}"
    assert bool(roth_ira_sugg.get("prompt")), f"Empty prompt in Roth IRA suggestion: {roth_ira_sugg}"
    print(" -> PASS: Test 1 passed successfully.")

    # Test 2
    print("\n--- Test 2 - Finds bug if GET investment suggestions fails to prioritize liquid/HYSA prompts when emergency fund goal is incomplete ---")
    status, login_res = client.login("other100@slushie.com", "secretpassword")
    assert status == 200, f"Login failed for other100@slushie.com: status={status}, res={login_res}"

    status, body = client.request("GET", "/api/investment_suggestions.php")
    assert status == 200, f"Expected 200 OK, got {status}: {body}"
    assert isinstance(body, dict), f"Expected dict body, got {type(body)}"

    funds_pool = float(body.get("fundsPool", 0))
    print(f"Funds pool for other100: {funds_pool}")
    assert funds_pool == 1200.00, f"Expected fundsPool == 1200.00, got {funds_pool}"

    suggestions = body.get("suggestions", [])
    assert isinstance(suggestions, list), f"Expected suggestions list, got {type(suggestions)}"

    hysa_sugg = next((s for s in suggestions if s.get("area") == "High-Yield Savings Account" and s.get("category") == "Capital Preservation"), None)
    assert hysa_sugg is not None, f"Missing 'High-Yield Savings Account' (Capital Preservation) suggestion: {suggestions}"
    assert bool(hysa_sugg.get("prompt")), f"Empty prompt in High-Yield Savings Account suggestion: {hysa_sugg}"

    equity_sugg = next((s for s in suggestions if s.get("area") == "Broad-Market Index Funds"), None)
    assert equity_sugg is None, f"Unexpected equity growth suggestion found for incomplete emergency fund user: {equity_sugg}"
    print(" -> PASS: Test 2 passed successfully.")

    # Test 3
    print("\n--- Test 3 - Finds bug if GET investment suggestions does not correctly compute the available funds pool from user accounts ---")
    status, login_res = client.login("test100@slushie.com", "secretpassword")
    assert status == 200, f"Login failed for test100@slushie.com: status={status}, res={login_res}"

    status, accounts_body = client.request("GET", "/api/accounts.php")
    assert status == 200, f"Expected 200 OK from /api/accounts.php, got {status}: {accounts_body}"
    accounts_list = accounts_body.get("accounts", [])
    assert len(accounts_list) > 0, f"Expected non-empty accounts list: {accounts_body}"

    expected_pool = 0.0
    for acc in accounts_list:
        acc_type = acc.get("type", "").lower()
        acc_name = acc.get("name", "").lower()
        if acc_type in ["bank", "checking", "savings", "depository"] or "checking" in acc_name or "savings" in acc_name:
            expected_pool += float(acc.get("balance", 0))
    expected_pool = round(expected_pool, 2)
    print(f"Expected pool calculated from accounts.php: {expected_pool}")

    status, body = client.request("GET", "/api/investment_suggestions.php")
    assert status == 200, f"Expected 200 OK, got {status}: {body}"
    actual_pool = round(float(body.get("fundsPool", 0)), 2)
    print(f"Actual fundsPool returned from investment_suggestions.php: {actual_pool}")
    assert actual_pool == expected_pool, f"Expected fundsPool {expected_pool}, got {actual_pool}"
    print(" -> PASS: Test 3 passed successfully.")

    # Test 4
    print("\n--- Test 4 - Finds bug if GET investment suggestions returns suggestions based on another user's goals or funds ---")
    # Step 1: Authenticate as test100@slushie.com, record suggestions
    status, _ = client.login("test100@slushie.com", "secretpassword")
    assert status == 200
    status, body_test100_1 = client.request("GET", "/api/investment_suggestions.php")
    assert status == 200
    sugg_test100_1 = body_test100_1.get("suggestions", [])
    pool_test100_1 = body_test100_1.get("fundsPool")

    # Step 2: Authenticate as other100@slushie.com, send GET
    status, _ = client.login("other100@slushie.com", "secretpassword")
    assert status == 200
    status, body_other100 = client.request("GET", "/api/investment_suggestions.php")
    assert status == 200
    sugg_other100 = body_other100.get("suggestions", [])
    pool_other100 = body_other100.get("fundsPool")

    # Step 4: Verify suggestions differ and reflect other100's lower funds and incomplete goal
    assert pool_other100 != pool_test100_1, f"Expected different fundsPool: {pool_other100} vs {pool_test100_1}"
    assert sugg_other100 != sugg_test100_1, f"Expected different suggestions: {sugg_other100} vs {sugg_test100_1}"
    assert any(s.get("area") == "High-Yield Savings Account" for s in sugg_other100), "Missing HYSA for other100"
    assert not any(s.get("area") == "Broad-Market Index Funds" for s in sugg_other100), "other100 has equity growth"

    # Step 5: Authenticate back as test100@slushie.com
    status, _ = client.login("test100@slushie.com", "secretpassword")
    assert status == 200
    status, body_test100_2 = client.request("GET", "/api/investment_suggestions.php")
    assert status == 200
    sugg_test100_2 = body_test100_2.get("suggestions", [])
    pool_test100_2 = body_test100_2.get("fundsPool")

    # Step 6: Verify response retains original suggestions for test100
    assert pool_test100_2 == pool_test100_1, f"Expected pool {pool_test100_1}, got {pool_test100_2}"
    assert sugg_test100_2 == sugg_test100_1, f"Expected suggestions {sugg_test100_1}, got {sugg_test100_2}"
    print(" -> PASS: Test 4 passed successfully.")

    # Test 5
    print("\n--- Test 5 - Finds bug if unauthenticated requests to investment suggestions are not rejected with 401 Unauthorized ---")
    # Step 1: Clear all cookies
    client.clear_cookies()

    # Step 2: Send GET request
    status, body = client.request("GET", "/api/investment_suggestions.php")
    assert status == 401, f"Expected 401 Unauthorized, got {status}: {body}"
    assert isinstance(body, dict), f"Expected dict response, got {type(body)}"
    err_msg = body.get("error", "")
    assert "authentication required" in err_msg.lower(), f"Expected 'Authentication required.' in error, got '{err_msg}'"
    print(f"Unauthenticated response: status={status}, error='{err_msg}'")
    print(" -> PASS: Test 5 passed successfully.")

    # Test 6
    print("\n--- Test 6 - Finds bug if GET investment suggestions fails to return informational guidance prompts when the user has no set goals ---")
    status, _ = client.login("new100@slushie.com", "secretpassword")
    assert status == 200

    status, body = client.request("GET", "/api/investment_suggestions.php")
    assert status == 200, f"Expected 200 OK, got {status}: {body}"
    assert isinstance(body, dict), f"Expected dict response, got {type(body)}"

    goals = body.get("goals")
    assert goals == [], f"Expected goals to be empty list [], got {goals}"

    suggestions = body.get("suggestions", [])
    assert isinstance(suggestions, list), f"Expected suggestions list, got {type(suggestions)}"
    # Verify suggestions is empty [] or contains onboarding guidance recommendation
    if len(suggestions) > 0:
        guidance = next((s for s in suggestions if "goal" in s.get("prompt", "").lower() or "guidance" in s.get("category", "").lower()), None)
        assert guidance is not None, f"Expected onboarding guidance in suggestions: {suggestions}"
        print(f"Onboarding guidance prompt: {guidance.get('prompt')}")
    else:
        print("Suggestions is empty array [].")
    print(" -> PASS: Test 6 passed successfully.")

    print("\n==================================================================")
    print(" ALL 6 BACKEND TESTS PASSED SUCCESSFULLY!")
    print("==================================================================")

def main():
    db_proc = None
    php_proc = None
    try:
        db_proc, php_proc = setup_environment()
        run_tests()
    except Exception as e:
        print(f"\nTEST SUITE FAILED: {e}", file=sys.stderr)
        import traceback
        traceback.print_exc()
        sys.exit(1)
    finally:
        teardown_environment(db_proc, php_proc)

if __name__ == "__main__":
    main()
