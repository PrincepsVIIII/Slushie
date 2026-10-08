#!/usr/bin/env python3
"""
Test suite verifying SUDO-dbreset and SUDO-dbseed functionality:
1. Verifies direct HTTP access to db/db-reset.php, db/db-seed.php, db/seed-data.php is blocked (403 Forbidden).
2. Verifies db/seed-all.php is removed (404 Not Found).
3. Verifies incorrect password attempts fail login.
4. Verifies SUDO-dbreset resets the database completely and populates seed pool.
5. Verifies SUDO-dbseed only resets/adds seed accounts and data while preserving custom accounts.
6. Verifies web login form redirects properly with status message.
"""

import os
import sys
import time
import socket
import subprocess
import urllib.request
import urllib.error
import http.cookiejar
import json
from pathlib import Path

def _find_repo_root():
    curr = Path(__file__).resolve().parent
    while curr != curr.parent:
        if (curr / "backend").is_dir() and (curr / "db").is_dir():
            return curr
        curr = curr.parent
    return Path(__file__).resolve().parent

REPO_DIR = _find_repo_root()
TEST_DB_DIR = Path("/tmp/slushie_sudo_test_db_dir")
TEST_SOCKET = "/tmp/slushie_sudo_test_db.sock"
TEST_PORT = 3307
BASE_URL = "http://127.0.0.1:8000"
CONFIG_FILE = REPO_DIR / "config.php"

def run_cmd(cmd, check=True, host=True):
    full_cmd = ["flatpak-spawn", "--host", "bash", "-c", cmd]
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
    if CONFIG_FILE.exists():
        CONFIG_FILE.unlink()
    print("Teardown complete.")

class TestClient:
    def __init__(self, base_url):
        self.base_url = base_url
        self.cj = http.cookiejar.CookieJar()
        self.opener = urllib.request.build_opener(
            urllib.request.HTTPCookieProcessor(self.cj)
        )

    def request(self, method, path, data=None, headers=None):
        url = f"{self.base_url}{path}"
        req_headers = {}
        if headers:
            req_headers.update(headers)

        body = None
        if data is not None:
            if isinstance(data, (dict, list)):
                body = json.dumps(data).encode("utf-8")
                req_headers["Content-Type"] = "application/json"
            elif isinstance(data, str):
                body = data.encode("utf-8")
            elif isinstance(data, bytes):
                body = data

        req = urllib.request.Request(url, data=body, headers=req_headers, method=method)
        try:
            with self.opener.open(req) as resp:
                raw = resp.read().decode("utf-8")
                try:
                    parsed = json.loads(raw) if raw else None
                except Exception:
                    parsed = raw
                return resp.status, parsed, resp.headers
        except urllib.error.HTTPError as err:
            raw = err.read().decode("utf-8")
            try:
                parsed = json.loads(raw) if raw else None
            except Exception:
                parsed = raw
            return err.code, parsed, err.headers

def query_db(sql):
    cmd = f"/opt/lampp/bin/mysql -u slushie_test -ptestpass --socket={TEST_SOCKET} slushie_test_db -sN -e \"{sql}\""
    res = run_cmd(cmd, host=True)
    return res.stdout.strip()

def run_all_checks():
    php_proc = None
    try:
        setup_test_db()

        env = os.environ.copy()
        php_proc = subprocess.Popen(
            ["php", "-S", "127.0.0.1:8000", str(REPO_DIR / "router.php")],
            cwd=str(REPO_DIR),
            env=env,
            stdout=subprocess.PIPE,
            stderr=subprocess.PIPE,
        )
        if not wait_for_port(8000, timeout=10):
            raise RuntimeError("Failed to start PHP web server on port 8000")
        print("PHP web server ready.")

        client = TestClient(BASE_URL)

        # -------------------------------------------------------------
        # 1. Direct access vulnerability checks
        # -------------------------------------------------------------
        print("\n--- Check 1: Direct HTTP access to db scripts must be blocked ---")
        for endpoint in ["/db/db-reset.php", "/db/db-seed.php", "/db/seed-data.php"]:
            status, body, _ = client.request("GET", endpoint)
            print(f"GET {endpoint} -> Status: {status}")
            assert status == 403, f"Expected 403 Forbidden for {endpoint}, got {status}"

        print("\n--- Check 2: Original db/seed-all.php must be removed ---")
        status, _, _ = client.request("GET", "/db/seed-all.php")
        print(f"GET /db/seed-all.php -> Status: {status}")
        assert status in (404, 403), f"Expected 404/403 for removed seed-all.php, got {status}"
        assert not (REPO_DIR / "db" / "seed-all.php").exists(), "db/seed-all.php still exists on disk!"

        # -------------------------------------------------------------
        # 2. Login with wrong password
        # -------------------------------------------------------------
        print("\n--- Check 3: Sudo logins with incorrect password must fail ---")
        status, _, _ = client.request(
            "POST", "/api/login.php",
            data={"username": "SUDO-dbreset", "password": "WrongPassword!"},
            headers={"Accept": "application/json"}
        )
        assert status in (401, 303), f"Expected login failure status, got {status}"

        status, _, _ = client.request(
            "POST", "/api/login.php",
            data={"username": "SUDO-dbseed", "password": "WrongPassword!"},
            headers={"Accept": "application/json"}
        )
        assert status in (401, 303), f"Expected login failure status, got {status}"
        print(" -> PASS: Invalid passwords rejected.")

        # -------------------------------------------------------------
        # 3. Trigger SUDO-dbreset
        # -------------------------------------------------------------
        print("\n--- Check 4: Login with SUDO-dbreset / TeamSlushie! ---")
        status, data, _ = client.request(
            "POST", "/api/login.php",
            data={"username": "SUDO-dbreset", "password": "TeamSlushie!"},
            headers={"Accept": "application/json"}
        )
        print(f"POST /api/login.php (SUDO-dbreset) -> Status: {status}, Data: {data}")
        assert status == 200, f"Expected 200 OK, got {status}"
        assert isinstance(data, dict) and data.get("success") is True, f"Expected success: true, got {data}"
        assert data.get("action") == "db-reset", f"Expected action db-reset, got {data}"

        # Verify DB content after reset
        user_count = int(query_db("SELECT COUNT(*) FROM users;"))
        print(f"Total users after reset: {user_count}")
        assert user_count >= 8, f"Expected at least 8 seeded users, got {user_count}"

        bob_subs = query_db("SELECT name FROM subscriptions JOIN users ON users.id = subscriptions.user_id WHERE users.username = 'bob' ORDER BY name;")
        print(f"Bob subscriptions after reset:\n{bob_subs}")
        for expected in ["Amazon Prime", "Gym", "Netflix", "Spotify"]:
            assert expected in bob_subs, f"Expected {expected} in bob subscriptions"

        # -------------------------------------------------------------
        # 4. Add custom user and mutate bob, then test SUDO-dbseed
        # -------------------------------------------------------------
        print("\n--- Check 5: Add custom user, delete bob's Gym, then trigger SUDO-dbseed ---")
        # Add custom non-seed user
        query_db("INSERT INTO users (username, password) VALUES ('custom_student', 'somepassword');")
        # Delete Gym subscription from bob
        query_db("DELETE FROM subscriptions WHERE name = 'Gym' AND user_id = (SELECT id FROM users WHERE username = 'bob');")

        # Verify Gym is gone
        bob_subs_before = query_db("SELECT name FROM subscriptions JOIN users ON users.id = subscriptions.user_id WHERE users.username = 'bob';")
        assert "Gym" not in bob_subs_before, "Gym should be removed before db-seed test"

        # Trigger SUDO-dbseed
        status, data, _ = client.request(
            "POST", "/api/login.php",
            data={"username": "SUDO-dbseed", "password": "TeamSlushie!"},
            headers={"Accept": "application/json"}
        )
        print(f"POST /api/login.php (SUDO-dbseed) -> Status: {status}, Data: {data}")
        assert status == 200, f"Expected 200 OK, got {status}"
        assert isinstance(data, dict) and data.get("success") is True
        assert data.get("action") == "db-seed"

        # Verify bob's Gym subscription was restored
        bob_subs_after = query_db("SELECT name FROM subscriptions JOIN users ON users.id = subscriptions.user_id WHERE users.username = 'bob';")
        assert "Gym" in bob_subs_after, f"Expected Gym to be restored by db-seed, got:\n{bob_subs_after}"
        print(" -> PASS: Bob's Gym subscription successfully restored by db-seed.")

        # Verify custom_student was NOT deleted by db-seed!
        custom_exists = query_db("SELECT username FROM users WHERE username = 'custom_student';")
        assert custom_exists == "custom_student", "custom_student was modified or deleted by db-seed!"
        print(" -> PASS: Non-seed user custom_student was preserved by db-seed.")

        # -------------------------------------------------------------
        # 5. Test SUDO-dbreset wipes custom user
        # -------------------------------------------------------------
        print("\n--- Check 6: Trigger SUDO-dbreset to verify full database wipe ---")
        status, data, _ = client.request(
            "POST", "/api/login.php",
            data={"username": "SUDO-dbreset", "password": "TeamSlushie!"},
            headers={"Accept": "application/json"}
        )
        assert status == 200 and data.get("success") is True

        custom_after_reset = query_db("SELECT username FROM users WHERE username = 'custom_student';")
        assert custom_after_reset == "", "custom_student should have been wiped by db-reset!"
        print(" -> PASS: Full db-reset properly wiped non-seed accounts.")

        # -------------------------------------------------------------
        # 6. Test browser form submission with 303 redirect
        # -------------------------------------------------------------
        print("\n--- Check 7: Browser form submission redirects with message ---")
        form_data = "username=SUDO-dbreset&password=TeamSlushie!"
        status, body, headers = client.request(
            "POST", "/api/login.php",
            data=form_data,
            headers={"Content-Type": "application/x-www-form-urlencoded"}
        )
        print(f"Form POST Status: {status}")
        assert status in (200, 303), f"Expected 200 or 303 for form submission, got {status}"

        assert "Database reset completed successfully." in body, "Flash message not shown on login.php!"
        print(" -> PASS: Status message correctly rendered on login page.")

        print("\n=======================================================")
        print("ALL SUDO-dbreset AND SUDO-dbseed TESTS PASSED!")
        print("=======================================================")

    finally:
        teardown_test_db(php_proc)

if __name__ == "__main__":
    run_all_checks()
