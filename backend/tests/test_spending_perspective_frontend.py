#!/usr/bin/env python3
"""Spending Perspective browser checks using controlled API responses.

Run with Python 3, Playwright, PHP CLI, and an installed Google Chrome:
    python3 backend/tests/test_spending_perspective_frontend.py

No database, application config, seed, or user account is changed. The real PHP
page markup, styles, scripts, currency registry, and sprites are served through
Playwright routes. Authentication and the proposed comparison API are fixtures;
these checks do not establish backend calculations or persistence.
"""

import json
import mimetypes
import os
from decimal import Decimal, ROUND_HALF_UP, localcontext
from pathlib import Path
import subprocess
import unittest
from urllib.parse import urlparse

from playwright.sync_api import expect, sync_playwright


ROOT = Path(__file__).resolve().parents[2]
ORIGIN = "http://slushie.test"
REGISTRY = json.loads((ROOT / "backend/currencies.json").read_text())
CATALOG = json.loads((ROOT / "frontend/assets/spending-perspective/manifest.json").read_text())
DEFAULT_ESSENTIAL = ["Housing and bills", "Groceries", "Transport", "Fuel"]
AVAILABLE = DEFAULT_ESSENTIAL + ["Shopping", "Eating out", "Entertainment", "Coffee", "Other"]


def converted(amount, currency):
    if currency == "USD":
        return str(amount)
    source = REGISTRY["currencies"]["USD"]
    target = REGISTRY["currencies"][currency]
    with localcontext() as context:
        context.prec = 100
        value = (Decimal(amount) * Decimal(target["rateNumerator"]) * Decimal(source["rateDenominator"])
                 / (Decimal(source["rateNumerator"]) * Decimal(target["rateDenominator"])))
        return str(value.quantize(Decimal("0.000000000001"), rounding=ROUND_HALF_UP))


def money_text(value, currency):
    places = REGISTRY["currencies"][currency]["precision"]
    rounded = Decimal(value).quantize(Decimal(10) ** -places, rounding=ROUND_HALF_UP)
    label = "Slushies" if currency == "SLUSHIE" else currency
    return f"{rounded:,.{places}f} {label}"


def configuration(currency):
    objects = []
    for item in CATALOG["objects"]:
        objects.append({
            "id": item["id"], "singular": item["singular"], "plural": item["plural"],
            "unitPrice": converted(item["estimatedUnitPriceUSD"], currency),
            "sprites": {key: "frontend/assets/spending-perspective/" + name
                        for key, name in item["sprites"].items()},
        })
    return {"currency": currency, "objects": objects}


def render_page(currency, config):
    money = {"currency": currency, "currencies": [dict(code=code, **item)
             for code, item in REGISTRY["currencies"].items()]}
    script = r'''
require 'partials/icons.php';
require 'partials/statement_download.php';
function e(?string $value): string { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
$username = 'Perspective test';
$moneyContext = json_decode(getenv('SLUSHIE_TEST_MONEY'), true, 512, JSON_THROW_ON_ERROR);
$perspectiveConfig = json_decode(getenv('SLUSHIE_TEST_COMPARISONS'), true, 512, JSON_THROW_ON_ERROR);
$source = file_get_contents('spending-analytics.php');
// Evaluate the actual view without running its authentication/database setup.
eval('?>' . substr($source, strpos($source, '<!DOCTYPE html>')));
'''
    return subprocess.check_output(["php", "-r", script], cwd=ROOT, text=True, env={
        **os.environ, "SLUSHIE_TEST_MONEY": json.dumps(money),
        "SLUSHIE_TEST_COMPARISONS": json.dumps(config),
    })


class SpendingPerspectiveFrontend(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.playwright = sync_playwright().start()
        cls.browser = cls.playwright.chromium.launch(channel="chrome", headless=True)

    @classmethod
    def tearDownClass(cls):
        cls.browser.close()
        cls.playwright.stop()

    def setUp(self):
        self.contexts = []

    def tearDown(self):
        for context in self.contexts:
            context.close()

    def open_card(self, currency="USD", total="84.00", width=1440, mode="success", config=None, wait=True, missing_images=False):
        context = self.browser.new_context(viewport={"width": width, "height": 1000})
        self.contexts.append(context)
        page = context.new_page()
        self.errors = []
        page.on("pageerror", lambda error: self.errors.append(str(error)))
        state = {
            "mode": mode, "requests": [], "documents": 0, "pending": [],
            "response": {"month": "2026-11", "currency": currency,
                         "nonessentialTotal": total, "essentialCategories": DEFAULT_ESSENTIAL,
                         "availableCategories": AVAILABLE},
        }
        html = render_page(currency, configuration(currency) if config is None else config)

        def route_request(route):
            path = urlparse(route.request.url).path
            if path == "/spending-analytics.php":
                state["documents"] += 1
                route.fulfill(status=200, content_type="text/html", body=html)
            elif path == "/api/spending_perspective.php":
                state["requests"].append(route.request)
                if state["mode"] == "blocked":
                    route.abort("failed")
                elif state["mode"] == "pending":
                    state["pending"].append(route)
                elif state["mode"] == "invalid-json":
                    route.fulfill(status=200, content_type="application/json", body="not JSON")
                else:
                    route.fulfill(status=500 if state["mode"] == "http-error" else 200,
                                  json=state["response"])
            elif path == "/api/category_trends.php":
                route.fulfill(json={"month": "2026-11", "currency": currency, "categories": [{
                    "category": "Eating out", "this_month": float(converted("36.00", currency)),
                    "last_month": 24, "change_percent": 50, "direction": "up",
                }]})
            else:
                target = (ROOT / path.lstrip("/")).resolve()
                if missing_images and path.endswith(".png"):
                    route.abort("failed")
                elif target.is_relative_to(ROOT) and target.is_file() and target.suffix in {".js", ".css", ".png"}:
                    route.fulfill(path=target, content_type=mimetypes.guess_type(target)[0] or "application/octet-stream")
                else:
                    route.fulfill(status=404, body="Fixture resource not found")

        page.route("**/*", route_request)
        if mode == "pending":
            page.clock.install()
        page.goto(ORIGIN + "/spending-analytics.php", wait_until="domcontentloaded")
        if wait:
            expect(page.locator("#spending-perspective-content")).to_have_attribute("aria-busy", "false")
        return page, state

    def test_default_swap_sequence_and_request_contract(self):
        page, state = self.open_card()
        card = page.locator("#spending-perspective")
        expect(card.locator("h2")).to_have_text("Spending in perspective")
        expect(page.locator("#spending-perspective-month")).to_have_text("November 2026")
        expect(card.locator(".perspective-total")).to_have_text("84.00 USD")
        for name, amount, price, sprite in [
            ("slushies", 21, "4.00", "slushie"), ("rubber ducks", 28, "3.00", "rubber-duck"),
            ("tiny plastic dinosaurs", 42, "2.00", "tiny-dinosaur"), ("slushies", 21, "4.00", "slushie"),
        ]:
            expect(card.locator(".perspective-equivalent")).to_have_text(f"{amount} {name}")
            expect(card.locator(".perspective-price")).to_have_text(f"Estimated price: {price} USD each")
            expect(card.locator(".perspective-sprites img")).to_have_count(amount)
            self.assertTrue(all(src.endswith(sprite + "-full.png")
                                for src in card.locator(".perspective-sprites img").evaluate_all("nodes => nodes.map(n => n.src)")))
            card.locator(".perspective-swap").click()
            expect(card.locator(".perspective-total")).to_have_text("84.00 USD")
        self.assertEqual(len(state["requests"]), 1)
        request = state["requests"][0]
        self.assertEqual(request.method, "GET")
        self.assertEqual(request.url, ORIGIN + "/api/spending_perspective.php")
        self.assertEqual(request.headers["accept"], "application/json")
        self.assertEqual(state["documents"], 1)
        self.assertEqual(self.errors, [])

    def test_quarters_rounding_ties_and_tiny_spending(self):
        page, state = self.open_card()
        for total, label, images, last in [
            ("1.00", "¼ slushie", 1, "quarter"), ("2.00", "½ slushie", 1, "half"),
            ("3.00", "¾ slushie", 1, "three-quarter"), ("5.00", "1¼ slushies", 2, "quarter"),
            ("0.49", "Less than ¼ slushie", 1, "quarter"), ("0.50", "About ¼ slushie", 1, "quarter"),
            ("3.50", "About 1 slushie", 1, "full"),
        ]:
            with self.subTest(total=total):
                state["response"]["nonessentialTotal"] = total
                page.reload()
                expect(page.locator(".perspective-equivalent")).to_have_text(label)
                expect(page.locator(".perspective-sprites img")).to_have_count(images)
                expect(page.locator(".perspective-sprites img").last).to_have_attribute("src", f"frontend/assets/spending-perspective/slushie-{last}.png")
        state["response"]["nonessentialTotal"] = "5.00"
        page.reload()
        page.locator(".perspective-swap").click()
        expect(page.locator(".perspective-equivalent")).to_have_text("About 1¾ rubber ducks")

    def test_all_currency_settings(self):
        for currency in REGISTRY["currencies"]:
            with self.subTest(currency=currency):
                page, _ = self.open_card(currency, converted("84.00", currency))
                expect(page.locator(".perspective-total")).to_have_text(money_text(converted("84.00", currency), currency))
                for count, item in zip([21, 28, 42], CATALOG["objects"]):
                    expect(page.locator(".perspective-equivalent")).to_contain_text(f"{count} {item['plural']}")
                    expect(page.locator(".perspective-price")).to_have_text(
                        "Estimated price: " + money_text(converted(item["estimatedUnitPriceUSD"], currency), currency) + " each")
                    page.locator(".perspective-swap").click()
                page.context.close()
                self.contexts.remove(page.context)

    def test_zero_is_distinct_from_failure(self):
        page, _ = self.open_card(total="0.00")
        expect(page.locator(".perspective-total")).to_have_text("0.00 USD")
        expect(page.locator(".perspective-equivalent")).to_have_text("No nonessential spending this month.")
        expect(page.locator(".perspective-sprites img")).to_have_count(0)
        expect(page.locator(".perspective-swap")).to_be_disabled()

    def test_blocked_request_and_retry_are_independent_of_other_analytics(self):
        page, state = self.open_card(mode="blocked")
        content = page.locator("#spending-perspective-content")
        expect(content).to_contain_text("Your spending comparison is unavailable right now.")
        expect(content.locator(".perspective-total")).to_have_count(0)
        expect(page.locator("#spending-category-content")).to_contain_text("36.00 USD")
        expect(page.locator("#trend-rows")).to_contain_text("Eating out")
        state["mode"] = "success"
        content.get_by_role("button", name="Retry").click()
        expect(content.locator(".perspective-equivalent")).to_have_text("21 slushies")
        expect(content.locator(".perspective-swap")).to_be_focused()
        self.assertEqual(len(state["requests"]), 2)
        self.assertEqual(state["documents"], 1)

    def test_timeout_http_error_and_invalid_json(self):
        for mode in ["http-error", "invalid-json", "pending"]:
            with self.subTest(mode=mode):
                page, state = self.open_card(mode=mode, wait=mode != "pending")
                if mode == "pending":
                    expect(page.locator("#spending-perspective-content")).to_have_attribute("aria-busy", "true")
                    page.clock.fast_forward(15001)
                expect(page.locator("#spending-perspective-content")).to_contain_text("Your spending comparison is unavailable right now.")
                expect(page.locator("#spending-perspective-content")).to_have_attribute("aria-busy", "false")
                # Release the intercepted route after the browser has exercised
                # its own AbortController, so no handler task survives teardown.
                for route in state["pending"]:
                    route.abort("timedout")

    def test_keyboard_swapping_and_missing_images_keep_the_quantity_readable(self):
        page, _ = self.open_card(missing_images=True)
        swap = page.locator(".perspective-swap")
        swap.focus()
        page.keyboard.press("Enter")
        expect(page.locator(".perspective-equivalent")).to_have_text("28 rubber ducks")
        expect(swap).to_be_focused()
        page.keyboard.press("Space")
        expect(page.locator(".perspective-equivalent")).to_have_text("42 tiny plastic dinosaurs")
        expect(swap).to_be_focused()
        expect(page.locator(".perspective-total")).to_have_text("84.00 USD")
        self.assertEqual(self.errors, [])

    def test_invalid_bootstrap_prices_fail_without_breaking_the_category_chart(self):
        config = configuration("USD")
        config["objects"][0]["unitPrice"] = "0.00"
        page, state = self.open_card(config=config)
        expect(page.locator("#spending-perspective-content")).to_contain_text("Your spending comparison is unavailable right now.")
        expect(page.locator(".perspective-total")).to_have_count(0)
        expect(page.locator("#spending-category-content")).to_contain_text("36.00 USD")
        self.assertEqual(state["requests"], [])

    def test_malformed_response_cannot_become_zero_spending(self):
        page, state = self.open_card()
        original = dict(state["response"])
        for fields in [
            {"nonessentialTotal": "-1.00"}, {"nonessentialTotal": 84}, {"nonessentialTotal": "NaN"},
            {"month": "2026-13"}, {"currency": "EUR"}, {"essentialCategories": None},
        ]:
            with self.subTest(fields=fields):
                state["response"] = {**original, **fields}
                page.reload()
                expect(page.locator("#spending-perspective-content")).to_contain_text("Your spending comparison is unavailable right now.")
                expect(page.locator(".perspective-total")).to_have_count(0)

    def test_large_values_remain_exact_and_render_at_most_48_sprites(self):
        page, state = self.open_card(total="193.00")
        expect(page.locator(".perspective-equivalent")).to_have_text("48¼ slushies")
        expect(page.locator(".perspective-remainder")).to_have_text("+ ¼ more slushie")
        expect(page.locator(".perspective-sprites img")).to_have_count(48)
        state["response"]["nonessentialTotal"] = "999999999999999999.00"
        page.reload()
        expect(page.locator(".perspective-total")).to_have_text("999,999,999,999,999,999.00 USD")
        expect(page.locator(".perspective-equivalent")).to_have_text("249,999,999,999,999,999¾ slushies")
        expect(page.locator(".perspective-sprites img")).to_have_count(48)

    def test_tablet_phone_layout_and_mobile_navigation(self):
        for width in [1440, 768, 375]:
            with self.subTest(width=width):
                page, _ = self.open_card(width=width)
                for _ in range(3):
                    expect(page.locator(".perspective-total")).to_be_visible()
                    expect(page.locator(".perspective-price")).to_be_visible()
                    self.assertTrue(page.evaluate("document.documentElement.scrollWidth <= document.documentElement.clientWidth"))
                    sizes = page.locator(".perspective-sprites img").first.bounding_box()
                    self.assertEqual(sizes["width"], 32 if width == 375 else 40)
                    page.locator(".perspective-swap").click()
                if width < 980:
                    page.locator("#menu-toggle").click()
                    expect(page.locator("#mobile-menu")).to_be_visible()
                    page.locator('#mobile-menu a[href="spending-analytics.php"]').click()
                    expect(page.locator("#mobile-menu")).not_to_be_visible()
                    expect(page.locator(".perspective-equivalent")).to_have_text("21 slushies")
                artifact_dir = os.environ.get("SLUSHIE_TEST_ARTIFACTS")
                if artifact_dir:
                    output = Path(artifact_dir)
                    output.mkdir(parents=True, exist_ok=True)
                    page.screenshot(path=str(output / f"spending-perspective-{width}.png"), full_page=True)


if __name__ == "__main__":
    unittest.main(verbosity=2)
