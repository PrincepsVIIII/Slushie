#!/usr/bin/env python3
"""
Postman Test Runner for Live Aptitude Server
Executes the test suite from backend/tests/Task_213.postman_collection.json
directly against https://aptitude.cse.buffalo.edu/CSE442/2026-Fall/cse-442q
using an active session cookie jar.
"""

import urllib.request
import urllib.error
import urllib.parse
import http.cookiejar
import json
import ssl
import sys

BASE_URL = "https://aptitude.cse.buffalo.edu/CSE442/2026-Fall/cse-442q"
CURRENT_DATE = "2026-09-28"

ctx = ssl.create_default_context()
cookie_jar = http.cookiejar.CookieJar()
opener = urllib.request.build_opener(
    urllib.request.HTTPSHandler(context=ctx),
    urllib.request.HTTPCookieProcessor(cookie_jar)
)

def send_request(method, path_or_query, data=None):
    url = f"{BASE_URL}/api/subscriptions.php{path_or_query}"
    headers = {
        "Accept": "application/json",
        "X-Current-Date": CURRENT_DATE,
    }
    body_bytes = None
    if data is not None:
        headers["Content-Type"] = "application/json"
        body_bytes = json.dumps(data).encode("utf-8")

    req = urllib.request.Request(url, data=body_bytes, headers=headers, method=method)
    try:
        with opener.open(req) as resp:
            resp_body = resp.read().decode("utf-8")
            return resp.status, resp_body
    except urllib.error.HTTPError as e:
        resp_body = e.read().decode("utf-8")
        return e.code, resp_body

def seed_server():
    print(f"\n[INIT] Refreshing seeds on Aptitude ({BASE_URL}/db/seed-all.php)...")
    req = urllib.request.Request(f"{BASE_URL}/db/seed-all.php")
    try:
        with opener.open(req) as resp:
            text = resp.read().decode("utf-8")
            print("   -> Seeds refreshed successfully.")
    except Exception as e:
        print(f"   -> Warning: Could not trigger seed-all.php: {e}")

def login(username, password):
    login_url = f"{BASE_URL}/api/login.php"
    post_data = urllib.parse.urlencode({"username": username, "password": password}).encode("utf-8")
    req = urllib.request.Request(login_url, data=post_data, method="POST")
    try:
        with opener.open(req) as resp:
            return resp.status
    except urllib.error.HTTPError as err:
        return err.code

def main():
    print("=" * 70)
    print("RUNNING POSTMAN COLLECTION: Task 213 - Subscription Total Spend")
    print(f"Target Server: {BASE_URL}")
    print("=" * 70)

    seed_server()

    passed = 0
    failed = 0

    def assert_true(test_name, condition, msg=""):
        nonlocal passed, failed
        if condition:
            print(f"   [PASS] {test_name}")
            passed += 1
        else:
            print(f"   [FAIL] {test_name} - {msg}")
            failed += 1

    # =========================================================================
    # Step 0: Login as bob
    # =========================================================================
    print("\n----------------------------------------------------------------------")
    print("00 - Login as bob")
    print("POST /api/login.php (username=bob, password=secretpassword)")
    login_status = login("bob", "secretpassword")
    # Redirect 303 or 200 OK after redirect
    assert_true("Login succeeded (HTTP 200/303)", login_status in [200, 303], f"Got {login_status}")

    # =========================================================================
    # Test 1: Verify monthly subscription total spend calculation
    # =========================================================================
    print("\n----------------------------------------------------------------------")
    print("Test 1: Verify monthly subscription total spend calculation")
    print("GET /api/subscriptions.php?username=bob")
    status, body = send_request("GET", "?username=bob")
    assert_true("Status code is 200 OK", status == 200, f"Got {status}")
    subs = json.loads(body)
    netflix = next((s for s in subs if s.get("name") == "Netflix" or str(s.get("id")) == "1"), None)
    assert_true("Netflix entry exists", netflix is not None)
    if netflix:
        assert_true("Netflix totalSpent equals 47.97", netflix.get("totalSpent") == 47.97, f"Got {netflix.get('totalSpent')}")
        assert_true("Netflix monthsActive equals 3", netflix.get("monthsActive") == 3, f"Got {netflix.get('monthsActive')}")

    # =========================================================================
    # Test 2: Verify yearly subscription total spend calculation
    # =========================================================================
    print("\n----------------------------------------------------------------------")
    print("Test 2: Verify yearly subscription total spend calculation")
    print("GET /api/subscriptions.php?username=bob")
    status, body = send_request("GET", "?username=bob")
    assert_true("Status code is 200 OK", status == 200, f"Got {status}")
    subs = json.loads(body)
    amazon = next((s for s in subs if s.get("name") == "Amazon Prime" or str(s.get("id")) == "3"), None)
    assert_true("Amazon Prime entry exists", amazon is not None)
    if amazon:
        assert_true("Amazon Prime totalSpent equals 139.00", float(amazon.get("totalSpent")) == 139.00, f"Got {amazon.get('totalSpent')}")
        assert_true("Amazon Prime monthsActive equals 11", amazon.get("monthsActive") == 11, f"Got {amazon.get('monthsActive')}")

    # =========================================================================
    # Test 3: Verify weekly subscription total spend calculation
    # =========================================================================
    print("\n----------------------------------------------------------------------")
    print("Test 3: Verify weekly subscription total spend calculation")
    print("GET /api/subscriptions.php?username=bob")
    status, body = send_request("GET", "?username=bob")
    assert_true("Status code is 200 OK", status == 200, f"Got {status}")
    subs = json.loads(body)
    gym = next((s for s in subs if s.get("name") == "Gym" or str(s.get("id")) == "4"), None)
    assert_true("Gym entry exists", gym is not None)
    if gym:
        assert_true("Gym totalSpent equals 100.00", float(gym.get("totalSpent")) == 100.00, f"Got {gym.get('totalSpent')}")
        assert_true("Gym monthsActive equals 0", gym.get("monthsActive") == 0, f"Got {gym.get('monthsActive')}")

    # =========================================================================
    # Test 4a: Update Spotify cost
    # =========================================================================
    print("\n----------------------------------------------------------------------")
    print("Test 4a: Update Spotify cost")
    print("PATCH /api/subscriptions.php?username=bob&id=2 (cost: 12.99)")
    status, body = send_request("PATCH", "?username=bob&id=2", {"cost": 12.99})
    assert_true("Status code is 200 OK", status == 200, f"Got {status}")

    # =========================================================================
    # Test 4b: Verify total spend recalculates after cost update
    # =========================================================================
    print("\n----------------------------------------------------------------------")
    print("Test 4b: Verify total spend recalculates after cost update")
    print("GET /api/subscriptions.php?username=bob")
    status, body = send_request("GET", "?username=bob")
    assert_true("Status code is 200 OK", status == 200, f"Got {status}")
    subs = json.loads(body)
    spotify = next((s for s in subs if s.get("name") == "Spotify" or str(s.get("id")) == "2"), None)
    assert_true("Spotify entry exists", spotify is not None)
    if spotify:
        assert_true("Spotify totalSpent equals 103.92", spotify.get("totalSpent") == 103.92, f"Got {spotify.get('totalSpent')}")
        assert_true("Spotify monthsActive remains 8", spotify.get("monthsActive") == 8, f"Got {spotify.get('monthsActive')}")

    # =========================================================================
    # Test 5a: Create new subscription Test
    # =========================================================================
    print("\n----------------------------------------------------------------------")
    print("Test 5a: Create new subscription Test")
    print("POST /api/subscriptions.php?username=bob (name: Test, cost: 20.00, frequency: monthly)")
    status, body = send_request("POST", "?username=bob", {
        "name": "Test",
        "cost": 20.00,
        "billingFrequency": "monthly",
        "startDate": "2026-09-28"
    })
    assert_true("Status code is 201 Created", status == 201, f"Got {status}: {body}")

    # =========================================================================
    # Test 5b: Verify total spend for newly created subscription
    # =========================================================================
    print("\n----------------------------------------------------------------------")
    print("Test 5b: Verify total spend for newly created subscription")
    print("GET /api/subscriptions.php?username=bob")
    status, body = send_request("GET", "?username=bob")
    assert_true("Status code is 200 OK", status == 200, f"Got {status}")
    subs = json.loads(body)
    new_sub = next((s for s in subs if s.get("name") == "Test"), None)
    assert_true("New entry 'Test' exists", new_sub is not None)
    if new_sub:
        assert_true("New entry monthsActive equals 0", new_sub.get("monthsActive") == 0, f"Got {new_sub.get('monthsActive')}")
        assert_true("New entry totalSpent equals 20.00", float(new_sub.get("totalSpent")) == 20.00, f"Got {new_sub.get('totalSpent')}")

    # =========================================================================
    # Test 6a: Reject PATCH for non-existent subscription
    # =========================================================================
    print("\n----------------------------------------------------------------------")
    print("Test 6a: Reject PATCH for non-existent subscription")
    print("PATCH /api/subscriptions.php?username=bob&id=999")
    status, body = send_request("PATCH", "?username=bob&id=999", {"cost": 15.00})
    assert_true("Status code is 404 Not Found", status == 404, f"Got {status}")

    # =========================================================================
    # Test 6b: Reject POST missing cost field
    # =========================================================================
    print("\n----------------------------------------------------------------------")
    print("Test 6b: Reject POST missing cost field")
    print("POST /api/subscriptions.php?username=bob (missing cost)")
    status, body = send_request("POST", "?username=bob", {
        "name": "TestMissingCost",
        "billingFrequency": "monthly",
        "startDate": "2026-09-28"
    })
    assert_true("Status code is 400 Bad Request", status == 400, f"Got {status}")

    # =========================================================================
    # Final Results
    # =========================================================================
    print("\n" + "=" * 70)
    print(f"POSTMAN TEST RUN RESULTS: {passed} PASSED / {failed} FAILED")
    print("=" * 70)

    if failed > 0:
        sys.exit(1)

if __name__ == "__main__":
    main()

