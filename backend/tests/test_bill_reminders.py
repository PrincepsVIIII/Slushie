#!/usr/bin/env python3
"""
Automated backend test suite for Bill Reminders notification API.
Conforms strictly to CSE Software Development Standards:
- Test 1 - Finds bug if GET reminders endpoint does not return bills currently within their reminder window
- Test 2 - Finds bug if GET reminders endpoint includes bills outside their reminder window or with reminders disabled
- Test 3 - Finds bug if POST bills fails to persist a bill with reminder days
- Test 4 - Finds bug if PATCH bills fails to update reminder days
- Test 5 - Finds bug if POST or PATCH bills accepts negative or non-integer reminder days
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
TEST_DB_DIR = Path("/tmp/slushie_reminders_test_db_dir")
TEST_SOCKET = "/tmp/slushie_reminders_test_db.sock"
TEST_PORT = 3307
BASE_PORT = 8000
BASE_URL = f"http://127.0.0.1:{BASE_PORT}"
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
    print("--- [SETUP] Provisioning isolated temporary MariaDB test database ---")
    # Kill any leftover mysqld on TEST_PORT
    subprocess.run(["pkill", "-f", f"mariadbd.*{TEST_PORT}"], stderr=subprocess.DEVNULL)
    subprocess.run(["pkill", "-f", f"mysqld.*{TEST_PORT}"], stderr=subprocess.DEVNULL)
    wait_for_port_closed(TEST_PORT, timeout=5)

    if TEST_DB_DIR.exists():
        shutil.rmtree(TEST_DB_DIR, ignore_errors=True)
    if os.path.exists(TEST_SOCKET):
        try:
            os.remove(TEST_SOCKET)
        except OSError:
            pass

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
    subprocess.run(["pkill", "-f", f"php -S 127.0.0.1:{BASE_PORT}"], stderr=subprocess.DEVNULL)
    wait_for_port_closed(BASE_PORT, timeout=5)

    php_cmd = ["php", "-S", f"127.0.0.1:{BASE_PORT}", "router.php"]
    php_proc = subprocess.Popen(php_cmd, cwd=str(REPO_DIR), stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)

    if not wait_for_port(BASE_PORT, timeout=15):
        php_proc.kill()
        raise RuntimeError(f"PHP server failed to start on 127.0.0.1:{BASE_PORT}")

    print(f"PHP server listening at {BASE_URL}")
    return db_proc, php_proc

def teardown_environment(db_proc, php_proc):
    print("\n--- [TEARDOWN] Tearing down temporary test environment ---")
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

    # Restore or delete config.php
    if ORIGINAL_CONFIG is not None:
        CONFIG_FILE.write_text(ORIGINAL_CONFIG)
        print("Restored original config.php.")
    elif CONFIG_FILE.exists():
        CONFIG_FILE.unlink()
        print("Removed temporary config.php.")

    # Delete temporary test database directory and socket
    if TEST_DB_DIR.exists():
        shutil.rmtree(TEST_DB_DIR, ignore_errors=True)
    if os.path.exists(TEST_SOCKET):
        try:
            os.remove(TEST_SOCKET)
        except OSError:
            pass
    print("Completely wiped temporary test database files.")

class ApiClient:
    def __init__(self, base_url):
        self.base_url = base_url
        self.cookie_jar = http.cookiejar.CookieJar()
        self.opener = urllib.request.build_opener(
            urllib.request.HTTPCookieProcessor(self.cookie_jar),
            urllib.request.HTTPRedirectHandler()
        )

    def request(self, method, path, data=None, headers=None):
        url = self.base_url + path
        hdrs = headers.copy() if headers else {}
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

def run_tests(target_url=None):
    db_proc = None
    php_proc = None
    base_url = target_url.rstrip("/") if target_url else BASE_URL
    try:
        if not target_url:
            db_proc, php_proc = setup_environment()
        else:
            print(f"--- Running tests against live server: {base_url} ---")

        print("\n--- [AUTO-SEEDING] Executing SUDO-dbseed routine ---")
        client = ApiClient(base_url)
        # Execute SUDO-dbseed
        status, resp, _ = client.request(
            "POST",
            "/api/login.php",
            data={"username": "SUDO-dbseed", "password": "TeamSlushie!"},
            headers={"Content-Type": "application/json", "Accept": "application/json"}
        )
        assert status == 200, f"SUDO-dbseed failed with status {status}: {resp}"
        assert isinstance(resp, dict) and resp.get("success") is True, f"Unexpected SUDO-dbseed response: {resp}"
        print(f"SUDO-dbseed completed: {resp.get('message')}")

        print("\n==================================================")
        print("STARTING TEST CASES (DEVELOPMENT STANDARDS)")
        print("==================================================")

        # ----------------------------------------------------
        # Test 1 - Finds bug if GET reminders endpoint does not return bills currently within their reminder window
        # ----------------------------------------------------
        print("\n[RUNNING] Test 1 - Finds bug if GET reminders endpoint does not return bills currently within their reminder window")
        user_client = ApiClient(base_url)
        # Authenticate as parent42@slushie.com
        status, resp, _ = user_client.request(
            "POST",
            "/api/login.php",
            data={"username": "parent42@slushie.com", "password": "secretpassword"},
            headers={"Content-Type": "application/json"}
        )
        # Login returns 303 or 200, cookie is stored in user_client.cookie_jar
        # Verify authenticated via /api/session.php
        status, sess_resp, _ = user_client.request("GET", "/api/session.php")
        assert status == 200 and sess_resp.get("authenticated") is True, f"Authentication failed: {sess_resp}"

        # Send GET request to /api/bills.php?view=reminders
        status, reminders, _ = user_client.request("GET", "/api/bills.php?view=reminders")
        assert status == 200, f"Expected 200 OK, got {status}: {reminders}"
        assert isinstance(reminders, list), f"Expected JSON array, got {type(reminders)}"

        # Verify entry with id 101 having name "Daycare", amount "450.00", dueDate "2026-10-25", reminderDays 3
        bill_101 = next((b for b in reminders if b.get("id") == 101), None)
        assert bill_101 is not None, f"Bill 101 not found in reminders: {reminders}"
        assert bill_101.get("name") == "Daycare", f"Expected name 'Daycare', got {bill_101.get('name')}"
        assert bill_101.get("amount") == "450.00", f"Expected amount '450.00', got {bill_101.get('amount')}"
        assert bill_101.get("dueDate") == "2026-10-25", f"Expected dueDate '2026-10-25', got {bill_101.get('dueDate')}"
        assert bill_101.get("reminderDays") == 3, f"Expected reminderDays 3, got {bill_101.get('reminderDays')}"

        # Verify entry with id 102 having name "Preschool tuition", amount "250.00", dueDate "2026-10-23", reminderDays 1
        bill_102 = next((b for b in reminders if b.get("id") == 102), None)
        assert bill_102 is not None, f"Bill 102 not found in reminders: {reminders}"
        assert bill_102.get("name") == "Preschool tuition", f"Expected name 'Preschool tuition', got {bill_102.get('name')}"
        assert bill_102.get("amount") == "250.00", f"Expected amount '250.00', got {bill_102.get('amount')}"
        assert bill_102.get("dueDate") == "2026-10-23", f"Expected dueDate '2026-10-23', got {bill_102.get('dueDate')}"
        assert bill_102.get("reminderDays") == 1, f"Expected reminderDays 1, got {bill_102.get('reminderDays')}"
        print(">>> Test 1 PASSED!")

        # ----------------------------------------------------
        # Test 2 - Finds bug if GET reminders endpoint includes bills outside their reminder window or with reminders disabled
        # ----------------------------------------------------
        print("\n[RUNNING] Test 2 - Finds bug if GET reminders endpoint includes bills outside their reminder window or with reminders disabled")
        # In Postman, authenticate as parent42@slushie.com via POST /api/login.php (preserving the PHPSESSID session cookie).
        status, reminders, _ = user_client.request("GET", "/api/bills.php?view=reminders")
        assert status == 200, f"Expected 200 OK, got {status}"
        assert isinstance(reminders, list), f"Expected JSON array, got {type(reminders)}"

        # Verify response JSON array does not contain any entry with id 103 ("Auto insurance", due 2026-11-15, which is outside its 3-day reminder window)
        bill_103 = next((b for b in reminders if b.get("id") == 103), None)
        assert bill_103 is None, f"Bill 103 should NOT be in reminders, but was found: {bill_103}"

        # Verify response JSON array does not contain any entry with id 104 ("Internet", which has reminderDays set to 0)
        bill_104 = next((b for b in reminders if b.get("id") == 104), None)
        assert bill_104 is None, f"Bill 104 should NOT be in reminders, but was found: {bill_104}"
        print(">>> Test 2 PASSED!")

        # ----------------------------------------------------
        # Test 3 - Finds bug if POST bills fails to persist a bill with reminder days
        # ----------------------------------------------------
        print("\n[RUNNING] Test 3 - Finds bug if POST bills fails to persist a bill with reminder days")
        new_bill_payload = {
            "name": "Gymnastics class",
            "amount": "85.00",
            "dueDate": "2026-10-26",
            "reminderDays": 5
        }
        status, post_resp, _ = user_client.request(
            "POST",
            "/api/bills.php",
            data=new_bill_payload,
            headers={"Content-Type": "application/json"}
        )
        assert status == 201, f"Expected 201 Created, got {status}: {post_resp}"
        assert isinstance(post_resp, dict), f"Expected dict, got {type(post_resp)}"
        assert post_resp.get("name") == "Gymnastics class", f"Unexpected name: {post_resp.get('name')}"
        assert post_resp.get("amount") == "85.00", f"Unexpected amount: {post_resp.get('amount')}"
        assert post_resp.get("dueDate") == "2026-10-26", f"Unexpected dueDate: {post_resp.get('dueDate')}"
        assert post_resp.get("reminderDays") == 5, f"Unexpected reminderDays: {post_resp.get('reminderDays')}"

        # Send GET request to /api/bills.php?view=reminders
        status, reminders, _ = user_client.request("GET", "/api/bills.php?view=reminders")
        assert status == 200, f"Expected 200 OK, got {status}: {reminders}"
        new_bill = next((b for b in reminders if b.get("name") == "Gymnastics class"), None)
        assert new_bill is not None, f"Newly created bill 'Gymnastics class' not found in reminders: {reminders}"
        assert new_bill.get("amount") == "85.00", f"Expected amount '85.00', got {new_bill.get('amount')}"
        assert new_bill.get("dueDate") == "2026-10-26", f"Expected dueDate '2026-10-26', got {new_bill.get('dueDate')}"
        assert new_bill.get("reminderDays") == 5, f"Expected reminderDays 5, got {new_bill.get('reminderDays')}"
        print(">>> Test 3 PASSED!")

        # ----------------------------------------------------
        # Test 4 - Finds bug if PATCH bills fails to update reminder days
        # ----------------------------------------------------
        print("\n[RUNNING] Test 4 - Finds bug if PATCH bills fails to update reminder days")
        patch_payload = {"reminderDays": 1}
        status, patch_resp, _ = user_client.request(
            "PATCH",
            "/api/bills.php?id=101",
            data=patch_payload,
            headers={"Content-Type": "application/json"}
        )
        assert status == 200, f"Expected 200 OK on PATCH, got {status}: {patch_resp}"
        assert isinstance(patch_resp, dict), f"Expected dict, got {type(patch_resp)}"
        assert patch_resp.get("reminderDays") == 1, f"Expected updated reminderDays 1, got {patch_resp.get('reminderDays')}"

        # Send GET request to /api/bills.php?view=reminders
        status, reminders, _ = user_client.request("GET", "/api/bills.php?view=reminders")
        assert status == 200, f"Expected 200 OK, got {status}: {reminders}"

        # Verify entry with id 101 ("Daycare") is no longer included in the response array
        bill_101 = next((b for b in reminders if b.get("id") == 101), None)
        assert bill_101 is None, f"Bill 101 should no longer be in reminders, but was found: {bill_101}"

        # Verify entry with id 102 ("Preschool tuition") remains in the response array
        bill_102 = next((b for b in reminders if b.get("id") == 102), None)
        assert bill_102 is not None, f"Bill 102 should remain in reminders, but was missing: {reminders}"
        print(">>> Test 4 PASSED!")

        # ----------------------------------------------------
        # Test 5 - Finds bug if POST or PATCH bills accepts negative or non-integer reminder days
        # ----------------------------------------------------
        print("\n[RUNNING] Test 5 - Finds bug if POST or PATCH bills accepts negative or non-integer reminder days")
        # Send POST request to /api/bills.php with negative reminderDays: -3
        invalid_post_payload = {
            "name": "Invalid Reminder",
            "amount": "50.00",
            "dueDate": "2026-10-25",
            "reminderDays": -3
        }
        status, err_resp, _ = user_client.request(
            "POST",
            "/api/bills.php",
            data=invalid_post_payload,
            headers={"Content-Type": "application/json"}
        )
        assert status == 400, f"Expected 400 Bad Request on negative reminderDays, got {status}: {err_resp}"
        expected_msg = "reminderDays must be a non-negative integer."
        assert isinstance(err_resp, dict) and expected_msg in err_resp.get("error", ""), (
            f"Expected error message '{expected_msg}', got {err_resp}"
        )

        # Send PATCH request to /api/bills.php?id=102 with non-integer reminderDays: "invalid"
        invalid_patch_payload = {"reminderDays": "invalid"}
        status, err_resp, _ = user_client.request(
            "PATCH",
            "/api/bills.php?id=102",
            data=invalid_patch_payload,
            headers={"Content-Type": "application/json"}
        )
        assert status == 400, f"Expected 400 Bad Request on string reminderDays, got {status}: {err_resp}"
        assert isinstance(err_resp, dict) and expected_msg in err_resp.get("error", ""), (
            f"Expected error message '{expected_msg}', got {err_resp}"
        )
        print(">>> Test 5 PASSED!")

        print("\n==================================================")
        print("ALL 5 BACKEND TESTS PASSED COMPLETELY AND PERFECTLY!")
        print("==================================================")

    finally:
        if not target_url:
            teardown_environment(db_proc, php_proc)

if __name__ == "__main__":
    url_arg = None
    if len(sys.argv) > 1:
        if sys.argv[1] == "--url" and len(sys.argv) > 2:
            url_arg = sys.argv[2]
        else:
            url_arg = sys.argv[1]
    run_tests(url_arg)
