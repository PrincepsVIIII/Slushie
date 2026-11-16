#!/usr/bin/env python3
"""
Automated E2E Browser Test Suite for Investing Suggestions Frontend Feature.
Slushie Application - CSE Software Development Standards Compliant.

Features Tested:
- Test 1: Finds bug if investment suggestions for long-term goals and surplus funds are not displayed on Financial Planning
- Test 2: Finds bug if low funds pool or incomplete emergency fund fails to prompt conservative investment suggestions
- Test 3: Finds bug if an account with zero funds or no set goals displays inaccurate investment prompts instead of onboarding guidance
- Test 4: Finds bug if short-term goals fail to display capital preservation prompts such as Treasury bills or CDs
- Test 5: Finds bug if network failure on investment suggestions endpoint fails to display retry option
- Test 6: Finds bug if investment suggestion cards horizontally overflow on small mobile screens (375px width)

User Story Tests (Live Backend Integration):
- User Story Test 1: test100@slushie.com (Surplus funds, emergency fund completed, long-term goals)
- User Story Test 2: other100@slushie.com (Low funds, incomplete emergency fund)
- User Story Test 3: new100@slushie.com (Zero funds, no set goals)

All tests executed across desktop (1440px) and mobile (375px) viewports.
Provisions isolated temporary MariaDB database, runs SUDO-dbseed, runs PHP server with router.php,
executes tests, and completely tears down database and server upon completion.
"""

import os
import sys
import time
import socket
import json
import shutil
import subprocess
import re
from pathlib import Path
from playwright.sync_api import sync_playwright, expect

def find_repo_root() -> Path:
    curr = Path(__file__).resolve().parent
    while curr != curr.parent:
        if (curr / "backend").is_dir() and (curr / "db").is_dir():
            return curr
        curr = curr.parent
    return Path(__file__).resolve().parent

REPO_DIR = find_repo_root()
TEST_DB_DIR = Path("/tmp/slushie_invest_fe_test_db_dir")
TEST_PORT = 3307
HTTP_PORT = 8000
BASE_URL = f"http://127.0.0.1:{HTTP_PORT}"
CONFIG_FILE = REPO_DIR / "config.php"

ORIGINAL_CONFIG = None
if CONFIG_FILE.exists():
    ORIGINAL_CONFIG = CONFIG_FILE.read_text()

def wait_for_port(port: int, timeout: float = 20.0) -> bool:
    start = time.time()
    while time.time() - start < timeout:
        try:
            with socket.create_connection(("127.0.0.1", port), timeout=0.5):
                return True
        except (ConnectionRefusedError, OSError):
            time.sleep(0.2)
    return False

def wait_for_port_closed(port: int, timeout: float = 10.0) -> bool:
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

    print(f"MariaDB test server listening on 127.0.0.1:{TEST_PORT}")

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
        db_proc.kill()
        raise RuntimeError(f"Failed to provision database/user:\n{res.stdout}\n{res.stderr}")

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
        db_proc.kill()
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

def execute_sudo_dbseed(page):
    print("\n--- [AUTO-SEEDING] Executing SUDO-dbseed routine via UI ---")
    page.goto(f"{BASE_URL}/frontend/login.php")
    page.wait_for_selector("#login-form", timeout=10000)
    page.fill("#username", "SUDO-dbseed")
    page.fill("#password", "TeamSlushie!")
    page.click("button[type='submit']")
    page.wait_for_selector("#form-message:not([hidden])", timeout=10000)
    print(" -> SUDO-dbseed routine executed successfully.")

def login(page, username, password):
    page.goto(f"{BASE_URL}/frontend/login.php")
    page.wait_for_selector("#login-form", timeout=10000)
    page.fill("#username", username)
    page.fill("#password", password)
    page.click("button[type='submit']")
    page.wait_for_url(re.compile(r".*overview\.php.*"), timeout=15000)
    page.wait_for_selector(".wrap", timeout=10000)

def navigate_to_financial_planning(page, is_mobile=False):
    if is_mobile:
        menu_toggle = page.locator("#menu-toggle")
        if menu_toggle.is_visible():
            menu_toggle.click()
            page.wait_for_selector("dialog#mobile-menu[open]", timeout=5000)
            page.locator("dialog#mobile-menu a[href*='financial-planning.php']").first.click()
        else:
            page.locator("a[href*='financial-planning.php']").first.click()
    else:
        page.locator("aside#sidebar a[href*='financial-planning.php'], a[href*='financial-planning.php']").first.click()

    page.wait_for_url(re.compile(r".*financial-planning\.php.*"), timeout=10000)
    page.wait_for_selector(".wrap", timeout=10000)

# ==============================================================================
# TEST SUITE IMPLEMENTATION
# ==============================================================================

def test_1_long_term_goals_and_surplus_funds(browser):
    """
    Test 1 - Finds bug if investment suggestions for long-term goals and surplus funds are not displayed on Financial Planning
    """
    print("\n--- Test 1 - Finds bug if investment suggestions for long-term goals and surplus funds are not displayed on Financial Planning ---")

    for viewport_name, width, height, is_mobile in [("desktop", 1440, 900, False), ("mobile", 375, 667, True)]:
        print(f"  Testing on {viewport_name} viewport ({width}x{height})...")
        context = browser.new_context(viewport={"width": width, "height": height})
        page = context.new_page()

        # Step 1: Go to login page
        # Step 2: Login with test100@slushie.com, secretpassword
        login(page, "test100@slushie.com", "secretpassword")

        # Step 4 & 5: Verify GET request sent and intercept override response
        request_captured = {"sent": False}
        mock_data = {
            "fundsPool": 8500.00,
            "goals": [
                { "name": "Emergency Fund", "term": "short", "targetAmount": "5000.00", "savedAmount": "5000.00", "isCompleted": True },
                { "name": "Retirement", "term": "long", "targetAmount": "50000.00", "savedAmount": "3500.00", "isCompleted": False }
            ],
            "suggestions": [
                {
                    "id": "s1",
                    "area": "Broad-Market Index Funds",
                    "category": "Growth",
                    "prompt": "With your emergency fund covered and $3,500 surplus toward long-term goals, consider broad-market index ETFs to maximize compound growth."
                },
                {
                    "id": "s2",
                    "area": "Roth IRA",
                    "category": "Retirement",
                    "prompt": "As a young investor, starting a Roth IRA allows your investment gains to grow and be withdrawn completely tax-free."
                }
            ]
        }

        def handle_route(route):
            if "api/investment_suggestions.php" in route.request.url:
                request_captured["sent"] = True
                route.fulfill(
                    status=200,
                    content_type="application/json",
                    body=json.dumps(mock_data)
                )
            else:
                route.continue_()

        page.route("**/api/investment_suggestions.php", handle_route)

        # Step 3: Select Financial Planning from sidebar
        navigate_to_financial_planning(page, is_mobile=is_mobile)

        # Step 4 verification
        assert request_captured["sent"], "Frontend did not send GET api/investment_suggestions.php request"

        # Step 6: Locate "Investment Suggestions" card
        suggestions_card = page.locator("#investment-suggestions-card")
        expect(suggestions_card).to_be_visible()

        # Step 7: Verify suggestion card for "Broad-Market Index Funds", category "Growth", prompt text
        card_1 = suggestions_card.locator(".suggestion-card", has_text="Broad-Market Index Funds").first
        expect(card_1).to_be_visible()
        expect(card_1.locator(".category-tag, .category-badge")).to_contain_text("Growth")
        expect(card_1.locator(".suggestion-prompt")).to_contain_text("With your emergency fund covered and $3,500 surplus")

        # Step 8: Verify suggestion card for "Roth IRA", category "Retirement", prompt text
        card_2 = suggestions_card.locator(".suggestion-card", has_text="Roth IRA").first
        expect(card_2).to_be_visible()
        expect(card_2.locator(".category-tag, .category-badge")).to_contain_text("Retirement")
        expect(card_2.locator(".suggestion-prompt")).to_contain_text("tax-free")

        # Step 9: Verify visibility and no horizontal clipping
        for card in [card_1, card_2]:
            box = card.bounding_box()
            assert box is not None, "Card bounding box is null"
            assert box["x"] >= 0, f"Card clipped on left: {box['x']}"
            assert box["x"] + box["width"] <= width + 2, f"Card clipped on right: {box['x'] + box['width']} > {width}"

        context.close()
    print(" -> PASS: Test 1 passed successfully.")

def test_2_low_funds_conservative_suggestions(browser):
    """
    Test 2 - Finds bug if low funds pool or incomplete emergency fund fails to prompt conservative investment suggestions
    """
    print("\n--- Test 2 - Finds bug if low funds pool or incomplete emergency fund fails to prompt conservative investment suggestions ---")

    for viewport_name, width, height, is_mobile in [("desktop", 1440, 900, False), ("mobile", 375, 667, True)]:
        print(f"  Testing on {viewport_name} viewport ({width}x{height})...")
        context = browser.new_context(viewport={"width": width, "height": height})
        page = context.new_page()

        login(page, "other100@slushie.com", "secretpassword")

        request_captured = {"sent": False}
        mock_data = {
            "fundsPool": 1200.00,
            "goals": [
                { "name": "Emergency Fund", "term": "short", "targetAmount": "5000.00", "savedAmount": "800.00", "isCompleted": False }
            ],
            "suggestions": [
                {
                    "id": "s3",
                    "area": "High-Yield Savings Account",
                    "category": "Capital Preservation",
                    "prompt": "Your funds pool is currently building toward your Emergency Fund. Consider high-yield savings to earn interest while keeping your funds liquid."
                }
            ]
        }

        def handle_route(route):
            if "api/investment_suggestions.php" in route.request.url:
                request_captured["sent"] = True
                route.fulfill(status=200, content_type="application/json", body=json.dumps(mock_data))
            else:
                route.continue_()

        page.route("**/api/investment_suggestions.php", handle_route)
        navigate_to_financial_planning(page, is_mobile=is_mobile)

        assert request_captured["sent"], "Frontend did not send GET api/investment_suggestions.php request"

        # Step 6: Locate "Investment Suggestions" card
        suggestions_card = page.locator("#investment-suggestions-card")
        expect(suggestions_card).to_be_visible()

        # Step 7: Verify "High-Yield Savings Account" card with category "Capital Preservation"
        hysa_card = suggestions_card.locator(".suggestion-card", has_text="High-Yield Savings Account").first
        expect(hysa_card).to_be_visible()
        expect(hysa_card.locator(".category-tag, .category-badge")).to_contain_text("Capital Preservation")
        expect(hysa_card.locator(".suggestion-prompt")).to_contain_text("liquid")

        # Step 8: Verify neither "Broad-Market Index Funds" nor "Roth IRA" appears
        expect(suggestions_card.locator(".suggestion-card", has_text="Broad-Market Index Funds")).to_have_count(0)
        expect(suggestions_card.locator(".suggestion-card", has_text="Roth IRA")).to_have_count(0)

        # Step 9: Prompt card boundaries align with page container
        wrap_box = page.locator(".wrap").bounding_box()
        hysa_box = hysa_card.bounding_box()
        assert wrap_box is not None and hysa_box is not None
        assert hysa_box["x"] >= wrap_box["x"] - 2
        assert hysa_box["x"] + hysa_box["width"] <= wrap_box["x"] + wrap_box["width"] + 2

        context.close()
    print(" -> PASS: Test 2 passed successfully.")

def test_3_zero_funds_no_goals_onboarding_guidance(browser):
    """
    Test 3 - Finds bug if an account with zero funds or no set goals displays inaccurate investment prompts instead of onboarding guidance
    """
    print("\n--- Test 3 - Finds bug if an account with zero funds or no set goals displays inaccurate investment prompts instead of onboarding guidance ---")

    for viewport_name, width, height, is_mobile in [("desktop", 1440, 900, False), ("mobile", 375, 667, True)]:
        print(f"  Testing on {viewport_name} viewport ({width}x{height})...")
        context = browser.new_context(viewport={"width": width, "height": height})
        page = context.new_page()

        login(page, "new100@slushie.com", "secretpassword")

        request_captured = {"sent": False}
        mock_data = {
            "fundsPool": 0.00,
            "goals": [],
            "suggestions": []
        }

        def handle_route(route):
            if "api/investment_suggestions.php" in route.request.url:
                request_captured["sent"] = True
                route.fulfill(status=200, content_type="application/json", body=json.dumps(mock_data))
            else:
                route.continue_()

        page.route("**/api/investment_suggestions.php", handle_route)
        navigate_to_financial_planning(page, is_mobile=is_mobile)

        assert request_captured["sent"], "Frontend did not send GET api/investment_suggestions.php request"

        # Step 6: Locate "Investment Suggestions" card
        suggestions_card = page.locator("#investment-suggestions-card")
        expect(suggestions_card).to_be_visible()

        # Step 7: Verify empty state prompt message is displayed
        empty_el = suggestions_card.locator("#suggestions-empty, .empty-msg, .empty-prompt").first
        expect(empty_el).to_be_visible()
        expect(empty_el).to_contain_text("Set a savings goal and add funds to your accounts to receive tailored investment suggestions.")

        # Step 8: Verify no suggestion prompt cards are rendered
        expect(suggestions_card.locator(".suggestion-card")).to_have_count(0)

        # Step 9: Verify message fits within card boundary
        card_box = suggestions_card.bounding_box()
        empty_box = empty_el.bounding_box()
        assert card_box is not None and empty_box is not None
        assert empty_box["x"] >= card_box["x"] - 2
        assert empty_box["x"] + empty_box["width"] <= card_box["x"] + card_box["width"] + 2

        context.close()
    print(" -> PASS: Test 3 passed successfully.")

def test_4_short_term_goals_capital_preservation(browser):
    """
    Test 4 - Finds bug if short-term goals fail to display capital preservation prompts such as Treasury bills or CDs
    """
    print("\n--- Test 4 - Finds bug if short-term goals fail to display capital preservation prompts such as Treasury bills or CDs ---")

    for viewport_name, width, height, is_mobile in [("desktop", 1440, 900, False), ("mobile", 375, 667, True)]:
        print(f"  Testing on {viewport_name} viewport ({width}x{height})...")
        context = browser.new_context(viewport={"width": width, "height": height})
        page = context.new_page()

        login(page, "test100@slushie.com", "secretpassword")

        mock_data = {
            "fundsPool": 6000.00,
            "goals": [
                {
                    "name": "Car Down Payment",
                    "term": "short",
                    "targetAmount": "5000.00",
                    "savedAmount": "4000.00",
                    "isCompleted": False,
                    "targetDate": "2027-04-01"
                }
            ],
            "suggestions": [
                {
                    "id": "s4",
                    "area": "Short-Term CDs / Treasury Bills",
                    "category": "Capital Preservation",
                    "prompt": "With near-term goal 'Car Down Payment' due in under a year, consider short-term Treasury bills (T-Bills) or CDs to preserve your principal."
                }
            ]
        }

        page.route(
            "**/api/investment_suggestions.php",
            lambda route: route.fulfill(status=200, content_type="application/json", body=json.dumps(mock_data))
        )
        navigate_to_financial_planning(page, is_mobile=is_mobile)

        suggestions_card = page.locator("#investment-suggestions-card")
        expect(suggestions_card).to_be_visible()

        # Step 6: Verify suggestion card for "Short-Term CDs / Treasury Bills" is displayed
        cd_card = suggestions_card.locator(".suggestion-card", has_text="Short-Term CDs / Treasury Bills").first
        expect(cd_card).to_be_visible()
        expect(cd_card.locator(".category-tag, .category-badge")).to_contain_text("Capital Preservation")

        # Step 7: Verify prompt specifically references preserving principal for the near-term goal
        prompt_text = cd_card.locator(".suggestion-prompt")
        expect(prompt_text).to_contain_text("preserve your principal")
        expect(prompt_text).to_contain_text("Car Down Payment")

        # Step 8: Verify text wraps cleanly without overlapping card controls
        box = cd_card.bounding_box()
        assert box is not None
        assert box["width"] <= width

        context.close()
    print(" -> PASS: Test 4 passed successfully.")

def test_5_network_failure_retry_option(browser):
    """
    Test 5 - Finds bug if network failure on investment suggestions endpoint fails to display retry option
    """
    print("\n--- Test 5 - Finds bug if network failure on investment suggestions endpoint fails to display retry option ---")

    context = browser.new_context(viewport={"width": 1440, "height": 900})
    page = context.new_page()

    login(page, "test100@slushie.com", "secretpassword")

    # Step 4: Intercept GET and return 500
    intercept_500 = {"active": True, "call_count": 0}

    def handle_retry_route(route):
        intercept_500["call_count"] += 1
        if intercept_500["active"]:
            route.fulfill(status=500, content_type="application/json", body=json.dumps({"error": "Internal Server Error"}))
        else:
            route.fulfill(
                status=200,
                content_type="application/json",
                body=json.dumps({
                    "fundsPool": 8500.00,
                    "goals": [],
                    "suggestions": [
                        {
                            "id": "s1",
                            "area": "Broad-Market Index Funds",
                            "category": "Growth",
                            "prompt": "Consider broad-market index ETFs to maximize compound growth."
                        }
                    ]
                })
            )

    page.route("**/api/investment_suggestions.php", handle_retry_route)
    navigate_to_financial_planning(page, is_mobile=False)

    suggestions_card = page.locator("#investment-suggestions-card")
    expect(suggestions_card).to_be_visible()

    # Step 5: Verify error message "Could not load investment suggestions right now."
    error_el = suggestions_card.locator("#suggestions-error, .error-msg").first
    expect(error_el).to_be_visible()
    expect(error_el).to_contain_text("Could not load investment suggestions right now.")

    # Step 6: Verify "Try again" button is displayed
    retry_btn = suggestions_card.locator("#suggestions-retry, button:has-text('Try again')").first
    expect(retry_btn).to_be_visible()

    # Step 7: Remove 500 intercept
    intercept_500["active"] = False

    # Step 8: Select "Try again"
    initial_calls = intercept_500["call_count"]
    retry_btn.click()

    # Step 9: Verify new request sent and cards displayed
    page.wait_for_selector(".suggestion-card", timeout=5000)
    assert intercept_500["call_count"] > initial_calls, "Frontend did not re-dispatch GET api/investment_suggestions.php"
    expect(suggestions_card.locator(".suggestion-card")).to_be_visible()
    expect(error_el).not_to_be_visible()

    context.close()
    print(" -> PASS: Test 5 passed successfully.")

def test_6_mobile_horizontal_overflow(browser):
    """
    Test 6 - Finds bug if investment suggestion cards horizontally overflow on small mobile screens (375px width)
    """
    print("\n--- Test 6 - Finds bug if investment suggestion cards horizontally overflow on small mobile screens (375px width) ---")

    # Step 3: Set viewport to 375px width by 667px height
    context = browser.new_context(viewport={"width": 375, "height": 667})
    page = context.new_page()

    # Step 1 & 2: Login with test100@slushie.com
    login(page, "test100@slushie.com", "secretpassword")

    # Step 6: Intercept GET returning two suggestion entries
    mock_data = {
        "fundsPool": 8500.00,
        "goals": [],
        "suggestions": [
            {
                "id": "s1",
                "area": "Broad-Market Index Funds",
                "category": "Growth",
                "prompt": "With your emergency fund covered and $3,500 surplus toward long-term goals, consider broad-market index ETFs to maximize compound growth."
            },
            {
                "id": "s2",
                "area": "Roth IRA",
                "category": "Retirement",
                "prompt": "As a young investor, starting a Roth IRA allows your investment gains to grow and be withdrawn completely tax-free."
            }
        ]
    }
    page.route(
        "**/api/investment_suggestions.php",
        lambda route: route.fulfill(status=200, content_type="application/json", body=json.dumps(mock_data))
    )

    # Step 4: Open mobile drawer menu and select Financial Planning
    menu_toggle = page.locator("#menu-toggle")
    expect(menu_toggle).to_be_visible()
    menu_toggle.click()
    page.wait_for_selector("dialog#mobile-menu[open]", timeout=5000)

    # Step 5: Select "Financial Planning"
    page.locator("dialog#mobile-menu a[href*='financial-planning.php']").first.click()
    page.wait_for_url(re.compile(r".*financial-planning\.php.*"), timeout=10000)
    page.wait_for_selector(".suggestion-card", timeout=10000)

    # Step 7: Verify each suggestion card width does not exceed 375px
    cards = page.locator(".suggestion-card").all()
    assert len(cards) >= 2, f"Expected at least 2 cards, found {len(cards)}"
    for idx, card in enumerate(cards):
        box = card.bounding_box()
        assert box is not None, f"Card {idx} bounding box is None"
        print(f"  Suggestion card {idx + 1} width: {box['width']}px (viewport: 375px)")
        assert box["width"] <= 375, f"Card {idx + 1} width {box['width']} exceeds 375px"

    # Step 8: Verify horizontal scrolling is not triggered on the body element
    scroll_widths = page.evaluate("""() => {
        return {
            bodyScrollWidth: document.body.scrollWidth,
            docScrollWidth: document.documentElement.scrollWidth,
            innerWidth: window.innerWidth
        };
    }""")
    print(f"  Scroll dimensions: {scroll_widths}")
    assert scroll_widths["bodyScrollWidth"] <= 375, f"Body scrollWidth {scroll_widths['bodyScrollWidth']} exceeds 375px"
    assert scroll_widths["docScrollWidth"] <= 375, f"Doc scrollWidth {scroll_widths['docScrollWidth']} exceeds 375px"

    # Step 9: Verify action prompts, category badges, and area titles wrap within card boundaries
    for idx, card in enumerate(cards):
        card_box = card.bounding_box()
        title_box = card.locator(".suggestion-title, .suggestion-area").bounding_box()
        badge_box = card.locator(".category-tag, .category-badge").bounding_box()
        prompt_box = card.locator(".suggestion-prompt").bounding_box()

        assert title_box is not None and badge_box is not None and prompt_box is not None
        assert title_box["x"] + title_box["width"] <= card_box["x"] + card_box["width"] + 2
        assert badge_box["x"] + badge_box["width"] <= card_box["x"] + card_box["width"] + 2
        assert prompt_box["x"] + prompt_box["width"] <= card_box["x"] + card_box["width"] + 2

    context.close()
    print(" -> PASS: Test 6 passed successfully.")

# ==============================================================================
# USER STORY TESTS (LIVE BACKEND INTEGRATION)
# ==============================================================================

def test_user_story_1(browser):
    """
    User Story Test 1:
    1. Login as test100@slushie.com, secretpassword.
    2. Select "Financial Planning".
    3. Verify "Available Funds Pool" displays $8,500.00.
    4. Verify "Emergency Fund" is completed and "Retirement" has a target date 10 years out.
    5. Verify suggestion prompts for "Broad-Market Index Funds" and "Roth IRA" are displayed with appropriate horizon and tax-free growth guidance.
    """
    print("\n--- User Story Test 1 (test100@slushie.com Live Backend Integration) ---")

    for viewport_name, width, height, is_mobile in [("desktop", 1440, 900, False), ("mobile", 375, 667, True)]:
        print(f"  Testing User Story 1 on {viewport_name} ({width}x{height})...")
        context = browser.new_context(viewport={"width": width, "height": height})
        page = context.new_page()

        # Step 1: Login
        login(page, "test100@slushie.com", "secretpassword")

        # Step 2: Select "Financial Planning"
        navigate_to_financial_planning(page, is_mobile=is_mobile)

        # Step 3: Verify Available Funds Pool displays $8,500.00
        pool_el = page.locator("#funds-pool-amount")
        expect(pool_el).to_be_visible()
        expect(pool_el).to_contain_text("$8,500.00")

        # Step 4: Verify "Emergency Fund" is completed and "Retirement" has a target date 10 years out
        emergency_fund_item = page.locator(".goal-mini-item", has_text="Emergency Fund").first
        expect(emergency_fund_item).to_be_visible()
        expect(emergency_fund_item).to_contain_text("Completed")

        retirement_item = page.locator(".goal-mini-item", has_text="Retirement").first
        expect(retirement_item).to_be_visible()
        expect(retirement_item).to_contain_text("10 years out")

        # Step 5: Verify suggestion prompts for "Broad-Market Index Funds" and "Roth IRA"
        index_card = page.locator(".suggestion-card", has_text="Broad-Market Index Funds").first
        expect(index_card).to_be_visible()
        expect(index_card.locator(".category-tag, .category-badge")).to_contain_text("Growth")
        expect(index_card.locator(".suggestion-prompt")).to_contain_text("compound growth")

        roth_card = page.locator(".suggestion-card", has_text="Roth IRA").first
        expect(roth_card).to_be_visible()
        expect(roth_card.locator(".category-tag, .category-badge")).to_contain_text("Retirement")
        expect(roth_card.locator(".suggestion-prompt")).to_contain_text("tax-free")

        context.close()
    print(" -> PASS: User Story Test 1 passed successfully.")

def test_user_story_2(browser):
    """
    User Story Test 2:
    1. Login as other100@slushie.com, secretpassword.
    2. Select "Financial Planning".
    3. Verify "Available Funds Pool" displays $1,200.00 and emergency fund has only $800.00 saved.
    4. Verify suggestion prompt for "High-Yield Savings Account (HYSA)" is displayed prioritizing liquid cash reserves, with no high-risk equity suggestions.
    """
    print("\n--- User Story Test 2 (other100@slushie.com Live Backend Integration) ---")

    for viewport_name, width, height, is_mobile in [("desktop", 1440, 900, False), ("mobile", 375, 667, True)]:
        print(f"  Testing User Story 2 on {viewport_name} ({width}x{height})...")
        context = browser.new_context(viewport={"width": width, "height": height})
        page = context.new_page()

        # Step 1: Login
        login(page, "other100@slushie.com", "secretpassword")

        # Step 2: Select "Financial Planning"
        navigate_to_financial_planning(page, is_mobile=is_mobile)

        # Step 3: Verify Available Funds Pool displays $1,200.00 and emergency fund has only $800.00 saved
        pool_el = page.locator("#funds-pool-amount")
        expect(pool_el).to_be_visible()
        expect(pool_el).to_contain_text("$1,200.00")

        emergency_fund_item = page.locator(".goal-mini-item", has_text="Emergency Fund").first
        expect(emergency_fund_item).to_be_visible()
        expect(emergency_fund_item).to_contain_text("$800.00 saved")

        # Step 4: Verify suggestion prompt for "High-Yield Savings Account (HYSA)" prioritizing liquid cash reserves
        hysa_card = page.locator(".suggestion-card", has_text="High-Yield Savings Account").first
        expect(hysa_card).to_be_visible()
        expect(hysa_card.locator(".category-tag, .category-badge")).to_contain_text("Capital Preservation")
        expect(hysa_card.locator(".suggestion-prompt")).to_contain_text("High-Yield Savings Account (HYSA)")
        expect(hysa_card.locator(".suggestion-prompt")).to_contain_text("liquid")

        # Verify no high-risk equity suggestions
        expect(page.locator(".suggestion-card", has_text="Broad-Market Index Funds")).to_have_count(0)
        expect(page.locator(".suggestion-card", has_text="Roth IRA")).to_have_count(0)

        context.close()
    print(" -> PASS: User Story Test 2 passed successfully.")

def test_user_story_3(browser):
    """
    User Story Test 3:
    1. Login as new100@slushie.com, secretpassword.
    2. Select "Financial Planning".
    3. Verify prompt is displayed: "Set a savings goal and add funds to your accounts to receive tailored investment suggestions." with no invalid/blank prompts.
    """
    print("\n--- User Story Test 3 (new100@slushie.com Live Backend Integration) ---")

    for viewport_name, width, height, is_mobile in [("desktop", 1440, 900, False), ("mobile", 375, 667, True)]:
        print(f"  Testing User Story 3 on {viewport_name} ({width}x{height})...")
        context = browser.new_context(viewport={"width": width, "height": height})
        page = context.new_page()

        # Step 1: Login
        login(page, "new100@slushie.com", "secretpassword")

        # Step 2: Select "Financial Planning"
        navigate_to_financial_planning(page, is_mobile=is_mobile)

        # Step 3: Verify prompt is displayed
        empty_el = page.locator("#suggestions-empty, .empty-msg, .empty-prompt").first
        expect(empty_el).to_be_visible()
        expect(empty_el).to_contain_text("Set a savings goal and add funds to your accounts to receive tailored investment suggestions.")

        # Verify no invalid/blank suggestion cards rendered
        expect(page.locator(".suggestion-card")).to_have_count(0)

        context.close()
    print(" -> PASS: User Story Test 3 passed successfully.")

# ==============================================================================
# MAIN TEST RUNNER
# ==============================================================================

def main():
    db_proc = None
    php_proc = None
    try:
        db_proc, php_proc = setup_environment()

        with sync_playwright() as p:
            browser = p.chromium.launch(headless=True)

            # Auto-seeding execution via SUDO-dbseed
            seed_context = browser.new_context()
            seed_page = seed_context.new_page()
            execute_sudo_dbseed(seed_page)
            seed_context.close()

            print("\n==================================================================")
            print(" EXECUTING ACCEPTANCE TESTS 1 THROUGH 6")
            print("==================================================================")
            test_1_long_term_goals_and_surplus_funds(browser)
            test_2_low_funds_conservative_suggestions(browser)
            test_3_zero_funds_no_goals_onboarding_guidance(browser)
            test_4_short_term_goals_capital_preservation(browser)
            test_5_network_failure_retry_option(browser)
            test_6_mobile_horizontal_overflow(browser)

            print("\n==================================================================")
            print(" EXECUTING LIVE BACKEND USER STORY TESTS 1 THROUGH 3")
            print("==================================================================")
            test_user_story_1(browser)
            test_user_story_2(browser)
            test_user_story_3(browser)

            browser.close()

        print("\n==================================================================")
        print(" ALL 6 TEST SUITES AND 3 USER STORIES PASSED ACROSS ALL VIEWPORTS!")
        print("==================================================================")

    finally:
        teardown_environment(db_proc, php_proc)

if __name__ == "__main__":
    main()
