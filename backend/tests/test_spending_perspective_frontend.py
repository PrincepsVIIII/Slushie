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
AVAILABLE = ["Shopping", "Groceries", "Eating out", "Transport", "Housing and bills", "Bills",
             "Streaming", "Subscriptions", "Entertainment", "Other", "Coffee", "Fuel", "Health",
             "Gifts", "Books", "Education"]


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

    def open_card(self, currency="USD", total="84.00", width=1440, mode="success", config=None, wait=True, missing_images=False, height=1000):
        context = self.browser.new_context(viewport={"width": width, "height": height})
        self.contexts.append(context)
        page = context.new_page()
        self.errors = []
        page.on("pageerror", lambda error: self.errors.append(str(error)))
        state = {
            "mode": mode, "requests": [], "documents": 0, "pending": [],
            "save_mode": "success", "save_response": None, "csrf_mode": "success",
            "csrf_token": "a" * 64, "csrf_requests": [],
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
            elif path == "/api/csrf.php":
                state["csrf_requests"].append(route.request)
                if state["csrf_mode"] == "blocked":
                    route.abort("failed")
                elif state["csrf_mode"] == "pending":
                    state["pending"].append(route)
                else:
                    route.fulfill(status=503 if state["csrf_mode"] == "http-error" else 200,
                                  json={"csrfToken": "invalid" if state["csrf_mode"] == "invalid" else state["csrf_token"]})
            elif path == "/api/spending_perspective.php":
                state["requests"].append(route.request)
                if route.request.method == "PATCH":
                    if state["save_mode"] == "blocked":
                        route.abort("failed")
                    elif state["save_mode"] == "pending":
                        state["pending"].append(route)
                    elif state["save_mode"] == "invalid-json":
                        route.fulfill(status=200, content_type="application/json", body="not JSON")
                    elif state["save_mode"] in {"http-error", "forbidden", "wrong-status"}:
                        route.fulfill(status={"http-error": 500, "forbidden": 403, "wrong-status": 201}[state["save_mode"]],
                                      json={"error": "Controlled save failure"})
                    else:
                        state["response"] = state["save_response"] or {
                            **state["response"],
                            "essentialCategories": route.request.post_data_json["essentialCategories"],
                        }
                        route.fulfill(status=200, json=state["response"])
                elif state["mode"] == "blocked":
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
        expect(page.locator(".perspective-ellipsis")).to_have_text("…")
        expect(page.get_by_role("button", name="Expand comparison", exact=True)).to_be_visible()
        expect(page.locator(".perspective-sprites img")).to_have_count(48)
        state["response"]["nonessentialTotal"] = "999999999999999999.00"
        page.reload()
        expect(page.locator(".perspective-total")).to_have_text("999,999,999,999,999,999.00 USD")
        expect(page.locator(".perspective-equivalent")).to_have_text("249,999,999,999,999,999¾ slushies")
        expect(page.locator(".perspective-sprites img")).to_have_count(48)

    def test_ellipsis_expands_every_sprite_including_the_final_fraction(self):
        for total, count, last_fraction in [
            ("192.00", 48, "full"), ("193.00", 49, "quarter"), ("196.00", 49, "full"),
            ("960.00", 240, "full"), ("961.00", 241, "quarter"), ("964.00", 241, "full"),
        ]:
            with self.subTest(total=total):
                page, _ = self.open_card(total=total)
                expect(page.locator(".perspective-sprites img")).to_have_count(48)
                if count == 48:
                    expect(page.locator(".perspective-ellipsis")).to_have_count(0)
                    expect(page.locator("#spending-perspective-expand")).not_to_be_visible()
                    continue
                expect(page.locator(".perspective-ellipsis")).to_have_count(1)
                expand = page.get_by_role("button", name="Expand comparison", exact=True)
                expect(expand).to_have_attribute("aria-controls", "spending-perspective-content")
                ellipsis = page.get_by_role("button", name="Show all slushies", exact=True)
                expect(ellipsis).to_have_text("…")
                ellipsis.click()
                expect(page.locator("#spending-perspective-expand")).to_have_attribute("aria-expanded", "true")
                expect(page.get_by_role("button", name="Collapse comparison", exact=True)).to_be_focused()
                expect(page.locator(".perspective-ellipsis")).to_have_count(0)
                expect(page.locator(".perspective-sprites img")).to_have_count(count)
                expect(page.locator(".perspective-pagination, .perspective-range, .perspective-page-buttons")).to_have_count(0)
                expect(page.locator(".perspective-sprites img").last).to_have_attribute(
                    "src", f"frontend/assets/spending-perspective/slushie-{last_fraction}.png")

    def test_expansion_collapse_and_reload_without_requests(self):
        page, state = self.open_card(total="1923.00")
        page.get_by_role("button", name="Expand comparison", exact=True).click()
        expect(page.locator(".perspective-sprites img")).to_have_count(481)
        expect(page.locator(".perspective-sprites img").last).to_have_attribute(
            "src", "frontend/assets/spending-perspective/slushie-three-quarter.png")
        expect(page.get_by_role("button", name="Previous", exact=True)).to_have_count(0)
        expect(page.get_by_role("button", name="Next", exact=True)).to_have_count(0)
        page.get_by_role("button", name="Collapse comparison", exact=True).click()
        expect(page.locator(".perspective-sprites img")).to_have_count(48)
        page.get_by_role("button", name="Show all slushies", exact=True).click()
        expect(page.locator(".perspective-sprites img")).to_have_count(481)
        self.assertEqual([request.method for request in state["requests"]], ["GET"])
        self.assertEqual(state["csrf_requests"], [])
        self.assertEqual(state["documents"], 1)
        page.reload()
        expect(page.locator("#spending-perspective-expand")).to_have_attribute("aria-expanded", "false")
        expect(page.locator(".perspective-sprites img")).to_have_count(48)

    def test_all_icon_types_flow_down_the_page_without_pagination(self):
        for width in [1440, 768, 375]:
            with self.subTest(width=width):
                page, state = self.open_card(total="12003.00", width=width)
                for label, count, icon, fraction in [
                    ("slushies", 3001, "slushie", "three-quarter"),
                    ("rubber ducks", 4001, "rubber-duck", "full"),
                    ("tiny plastic dinosaurs", 6002, "tiny-dinosaur", "half"),
                ]:
                    ellipsis = page.get_by_role("button", name="Show all " + label, exact=True)
                    ellipsis.focus()
                    page.keyboard.press("Enter")
                    expect(page.locator(".perspective-sprites img")).to_have_count(count)
                    expect(page.locator(".perspective-sprites img").last).to_have_attribute(
                        "src", f"frontend/assets/spending-perspective/{icon}-{fraction}.png")
                    expect(page.locator(".perspective-pagination, .perspective-range")).to_have_count(0)
                    self.assertTrue(page.locator(".perspective-sprites").evaluate(
                        "node => node.clientHeight > window.innerHeight && node.scrollHeight === node.clientHeight"))
                    self.assertTrue(page.evaluate("document.documentElement.scrollWidth <= document.documentElement.clientWidth"))
                    artifact_dir = os.environ.get("SLUSHIE_TEST_ARTIFACTS")
                    if artifact_dir and icon == "slushie":
                        output = Path(artifact_dir)
                        output.mkdir(parents=True, exist_ok=True)
                        page.screenshot(path=str(output / f"spending-perspective-expanded-{width}.png"), full_page=True)
                    page.get_by_role("button", name="Collapse comparison", exact=True).click()
                    expect(page.locator(".perspective-sprites img")).to_have_count(48)
                    page.locator(".perspective-swap").click()
                self.assertEqual([request.method for request in state["requests"]], ["GET"])
                self.assertEqual(self.errors, [])

    def test_expansion_reveals_complete_numbers_and_huge_rendering_can_be_cancelled(self):
        for width, height in [(1440, 1000), (768, 700), (375, 667)]:
            with self.subTest(width=width):
                page, state = self.open_card(total="999999999999999999.00", width=width, height=height)
                amount = page.locator(".perspective-total .perspective-number")
                quantity = page.locator(".perspective-equivalent .perspective-number")
                expect(page.locator(".perspective-total")).to_have_text("999,999,999,999,999,999.00 USD")
                expect(page.locator(".perspective-equivalent")).to_have_text("249,999,999,999,999,999¾ slushies")
                self.assertTrue(amount.evaluate("node => node.scrollWidth > node.clientWidth"))
                self.assertEqual(amount.evaluate("node => getComputedStyle(node).textOverflow"), "ellipsis")
                expect(page.locator(".perspective-total .perspective-unit")).to_be_visible()
                expect(page.locator(".perspective-equivalent .perspective-unit")).to_be_visible()
                self.assertIn("999,999,999,999,999,999.00", page.locator(".perspective-total").aria_snapshot())
                self.assertTrue(page.evaluate("document.documentElement.scrollWidth <= document.documentElement.clientWidth"))
                artifact_dir = os.environ.get("SLUSHIE_TEST_ARTIFACTS")
                if artifact_dir:
                    output = Path(artifact_dir)
                    output.mkdir(parents=True, exist_ok=True)
                    page.screenshot(path=str(output / f"spending-perspective-collapsed-{width}.png"), full_page=True)
                expand = page.get_by_role("button", name="Expand comparison", exact=True)
                expand.focus()
                page.keyboard.press("Enter")
                expect(page.get_by_role("button", name="Collapse comparison", exact=True)).to_be_focused()
                self.assertEqual(amount.evaluate("node => getComputedStyle(node).whiteSpace"), "normal")
                self.assertEqual(quantity.evaluate("node => getComputedStyle(node).whiteSpace"), "normal")
                for number in [amount, quantity]:
                    self.assertTrue(number.evaluate("node => { const parent = node.parentElement.getBoundingClientRect(); return [...node.getClientRects()].every(rect => rect.left >= parent.left - 1 && rect.right <= parent.right + 1); }"))
                page.wait_for_function("document.querySelectorAll('.perspective-sprites img').length > 500")
                expect(page.locator(".perspective-pagination")).to_have_count(0)
                self.assertTrue(page.evaluate("document.documentElement.scrollWidth <= document.documentElement.clientWidth"))
                page.get_by_role("button", name="Collapse comparison", exact=True).click()
                page.evaluate("() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve)))")
                expect(page.locator(".perspective-sprites img")).to_have_count(48)
                self.assertEqual(len(state["requests"]), 1)

    def test_expansion_survives_swapping_and_saving(self):
        page, state = self.open_card(total="1923.00")
        page.get_by_role("button", name="Expand comparison", exact=True).click()
        page.locator(".perspective-swap").click()
        expect(page.locator("#spending-perspective-expand")).to_have_attribute("aria-expanded", "true")
        expect(page.locator(".perspective-equivalent")).to_have_text("641 rubber ducks")
        expect(page.locator(".perspective-sprites img")).to_have_count(641)
        page.get_by_role("button", name="Choose essential categories", exact=True).click()
        dialog = page.locator("#spending-essential-dialog")
        dialog.get_by_role("checkbox", name="Eating out", exact=True).check()
        state["save_response"] = {**state["response"], "nonessentialTotal": "1443.00",
                                  "essentialCategories": DEFAULT_ESSENTIAL + ["Eating out"]}
        state["save_mode"] = "blocked"
        dialog.get_by_role("button", name="Save", exact=True).click()
        expect(dialog.locator("#spending-essential-error")).to_be_visible()
        expect(page.locator(".perspective-sprites img")).to_have_count(641)
        state["save_mode"] = "success"
        dialog.get_by_role("button", name="Save", exact=True).click()
        expect(dialog).not_to_be_visible()
        expect(page.locator("#spending-perspective-expand")).to_have_attribute("aria-expanded", "true")
        expect(page.locator(".perspective-equivalent")).to_have_text("481 rubber ducks")
        expect(page.locator(".perspective-sprites img")).to_have_count(481)
        self.assertTrue(all(source.endswith("rubber-duck-full.png") for source in
                            page.locator(".perspective-sprites img").evaluate_all("nodes => nodes.map(node => node.src)")))

    def test_number_overflow_without_extra_sprites_and_resize_focus_recovery(self):
        page, _ = self.open_card()
        expect(page.locator("#spending-perspective-expand")).not_to_be_visible()
        # Emulate a narrow container without changing the response or prices.
        page.locator(".perspective-summary").evaluate("node => { node.style.maxWidth = '110px'; }")
        expand = page.get_by_role("button", name="Expand comparison", exact=True)
        expect(expand).to_be_visible()
        expect(page.locator(".perspective-ellipsis")).to_have_count(0)
        expand.click()
        expect(page.locator(".perspective-sprites img")).to_have_count(21)
        page.locator(".perspective-summary").evaluate("node => node.style.removeProperty('max-width')")
        page.get_by_role("button", name="Collapse comparison", exact=True).click()
        expect(page.locator("#spending-perspective-expand")).not_to_be_visible()
        expect(page.get_by_role("button", name="Choose essential categories", exact=True)).to_be_focused()

    def test_category_defaults_save_contract_and_saved_response_after_refresh(self):
        page, state = self.open_card()
        opener = page.get_by_role("button", name="Choose essential categories", exact=True)
        opener.click()
        dialog = page.locator("#spending-essential-dialog")
        expect(dialog).to_be_visible()
        self.assertCountEqual(dialog.locator("input:checked").evaluate_all("nodes => nodes.map(n => n.value)"), DEFAULT_ESSENTIAL)
        expect(dialog.get_by_role("checkbox")).to_have_count(len(AVAILABLE))
        expect(dialog.get_by_role("checkbox", name="Income", exact=True)).to_have_count(0)
        dialog.get_by_role("checkbox", name="Eating out", exact=True).check()
        selection = DEFAULT_ESSENTIAL + ["Eating out"]
        state["save_response"] = {**state["response"], "nonessentialTotal": "48.00", "essentialCategories": selection}
        dialog.get_by_role("button", name="Save", exact=True).click()
        expect(dialog).not_to_be_visible()
        expect(opener).to_be_focused()
        expect(page.locator(".perspective-total")).to_have_text("48.00 USD")
        expect(page.locator(".perspective-equivalent")).to_have_text("12 slushies")
        expect(page.locator("#spending-category-content")).to_contain_text("36.00 USD")
        patches = [request for request in state["requests"] if request.method == "PATCH"]
        self.assertEqual(len(patches), 1)
        self.assertEqual(set(patches[0].post_data_json), {"essentialCategories"})
        self.assertCountEqual(patches[0].post_data_json["essentialCategories"], selection)
        self.assertEqual(patches[0].headers["content-type"], "application/json")
        self.assertEqual(patches[0].headers["x-csrf-token"], "a" * 64)
        self.assertEqual(state["csrf_requests"][0].method, "GET")
        self.assertEqual(state["documents"], 1)
        opener.click()
        expect(dialog.get_by_role("checkbox", name="Eating out", exact=True)).to_be_checked()
        dialog.get_by_role("button", name="Cancel", exact=True).click()
        # The fixture now supplies the saved GET representation. This verifies
        # refresh rendering, not database persistence.
        page.reload()
        expect(page.locator(".perspective-equivalent")).to_have_text("12 slushies")
        page.get_by_role("button", name="Choose essential categories", exact=True).click()
        expect(dialog.get_by_role("checkbox", name="Eating out", exact=True)).to_be_checked()

    def test_cancel_escape_and_backdrop_discard_drafts_and_restore_focus(self):
        page, state = self.open_card()
        opener = page.get_by_role("button", name="Choose essential categories", exact=True)
        dialog = page.locator("#spending-essential-dialog")
        for close_method in ["cancel", "escape", "backdrop"]:
            with self.subTest(close=close_method):
                opener.click()
                dialog.get_by_role("checkbox", name="Eating out", exact=True).check()
                dialog.get_by_role("checkbox", name="Coffee", exact=True).check()
                if close_method == "cancel":
                    dialog.get_by_role("button", name="Cancel", exact=True).click()
                elif close_method == "escape":
                    page.keyboard.press("Escape")
                else:
                    page.mouse.click(2, 2)
                expect(dialog).not_to_be_visible()
                expect(opener).to_be_focused()
                expect(page.locator(".perspective-total")).to_have_text("84.00 USD")
                expect(page.locator(".perspective-equivalent")).to_have_text("21 slushies")
                opener.click()
                expect(dialog.get_by_role("checkbox", name="Eating out", exact=True)).not_to_be_checked()
                expect(dialog.get_by_role("checkbox", name="Coffee", exact=True)).not_to_be_checked()
                dialog.get_by_role("button", name="Cancel", exact=True).click()
        self.assertEqual([request.method for request in state["requests"]], ["GET"])
        self.assertEqual(state["csrf_requests"], [])

    def test_zero_spending_keeps_default_preferences_accessible(self):
        page, _ = self.open_card(total="0.00")
        opener = page.get_by_role("button", name="Choose essential categories", exact=True)
        expect(opener).to_be_enabled()
        opener.click()
        dialog = page.locator("#spending-essential-dialog")
        self.assertCountEqual(dialog.locator("input:checked").evaluate_all("nodes => nodes.map(n => n.value)"), DEFAULT_ESSENTIAL)
        dialog.get_by_role("button", name="Cancel", exact=True).click()
        expect(page.locator(".perspective-equivalent")).to_have_text("No nonessential spending this month.")

    def test_all_or_no_categories_are_valid_and_income_and_duplicates_are_excluded(self):
        for select_all in [True, False]:
            with self.subTest(all_categories=select_all):
                page, state = self.open_card()
                state["response"]["availableCategories"] = AVAILABLE + ["Income", "Eating out", "Groceries"]
                page.reload()
                page.get_by_role("button", name="Choose essential categories", exact=True).click()
                dialog = page.locator("#spending-essential-dialog")
                expect(dialog.get_by_role("checkbox")).to_have_count(len(AVAILABLE))
                expect(dialog.get_by_role("checkbox", name="Income", exact=True)).to_have_count(0)
                for checkbox in dialog.get_by_role("checkbox").all():
                    checkbox.set_checked(select_all)
                selected = AVAILABLE if select_all else []
                state["save_response"] = {**state["response"], "nonessentialTotal": "0.00" if select_all else "84.00",
                                          "essentialCategories": selected}
                dialog.get_by_role("button", name="Save", exact=True).click()
                expect(dialog).not_to_be_visible()
                patch = [request for request in state["requests"] if request.method == "PATCH"]
                self.assertEqual(len(patch), 1)
                self.assertCountEqual(patch[0].post_data_json["essentialCategories"], selected)
                expect(page.locator(".perspective-total")).to_have_text("0.00 USD" if select_all else "84.00 USD")
                if select_all:
                    expect(page.locator(".perspective-equivalent")).to_have_text("No nonessential spending this month.")
                page.get_by_role("button", name="Choose essential categories", exact=True).click()
                expect(dialog.locator("input:checked")).to_have_count(len(selected))

    def test_failed_saves_keep_drafts_and_retry_with_a_fresh_token(self):
        for failure in ["blocked", "http-error", "forbidden", "wrong-status", "invalid-json"]:
            with self.subTest(failure=failure):
                page, state = self.open_card()
                page.get_by_role("button", name="Choose essential categories", exact=True).click()
                dialog = page.locator("#spending-essential-dialog")
                dialog.get_by_role("checkbox", name="Eating out", exact=True).check()
                state["save_mode"] = failure
                dialog.get_by_role("button", name="Save", exact=True).click()
                expect(dialog.locator("#spending-essential-error")).to_be_visible()
                expect(dialog).to_be_visible()
                expect(dialog.get_by_role("checkbox", name="Eating out", exact=True)).to_be_checked()
                expect(page.locator(".perspective-total")).to_have_text("84.00 USD")
                expect(page.locator(".perspective-equivalent")).to_have_text("21 slushies")
                state["save_mode"] = "success"
                state["csrf_token"] = "b" * 64
                state["save_response"] = {**state["response"], "nonessentialTotal": "48.00",
                                          "essentialCategories": DEFAULT_ESSENTIAL + ["Eating out"]}
                dialog.get_by_role("button", name="Save", exact=True).click()
                expect(dialog).not_to_be_visible()
                expect(page.locator(".perspective-equivalent")).to_have_text("12 slushies")
                self.assertEqual(len(state["csrf_requests"]), 2)
                patches = [request for request in state["requests"] if request.method == "PATCH"]
                self.assertEqual(len(patches), 2)
                self.assertEqual(patches[-1].headers["x-csrf-token"], "b" * 64)
                self.assertEqual(state["documents"], 1)

    def test_csrf_failures_send_no_patch_and_retain_the_draft(self):
        for failure in ["blocked", "invalid", "http-error"]:
            with self.subTest(failure=failure):
                page, state = self.open_card()
                page.get_by_role("button", name="Choose essential categories", exact=True).click()
                dialog = page.locator("#spending-essential-dialog")
                dialog.get_by_role("checkbox", name="Eating out", exact=True).check()
                state["csrf_mode"] = failure
                dialog.get_by_role("button", name="Save", exact=True).click()
                expect(dialog.locator("#spending-essential-error")).to_have_text("Couldn’t save your essential categories. Please try again.")
                expect(dialog.locator("#spending-essential-error")).to_be_visible()
                expect(dialog.get_by_role("checkbox", name="Eating out", exact=True)).to_be_checked()
                expect(dialog.get_by_role("button", name="Save", exact=True)).to_be_enabled()
                self.assertEqual([request.method for request in state["requests"]], ["GET"])
                state["csrf_mode"] = "success"
                dialog.get_by_role("button", name="Save", exact=True).click()
                expect(dialog).not_to_be_visible()

    def test_pending_save_blocks_dismissal_and_duplicate_submissions(self):
        page, state = self.open_card()
        page.get_by_role("button", name="Choose essential categories", exact=True).click()
        dialog = page.locator("#spending-essential-dialog")
        dialog.get_by_role("checkbox", name="Eating out", exact=True).check()
        state["save_mode"] = "pending"
        with page.expect_request(lambda request: request.method == "PATCH"):
            dialog.get_by_role("button", name="Save", exact=True).click()
        expect(dialog.get_by_role("button", name="Saving…", exact=True)).to_be_disabled()
        expect(dialog.locator("form")).to_have_attribute("aria-busy", "true")
        self.assertTrue(dialog.locator("input, button").evaluate_all("nodes => nodes.every(node => node.disabled)"))
        page.keyboard.press("Escape")
        page.mouse.click(2, 2)
        dialog.locator("form").evaluate("form => { form.requestSubmit(); form.requestSubmit(); }")
        expect(dialog).to_be_visible()
        self.assertEqual(len([request for request in state["requests"] if request.method == "PATCH"]), 1)
        self.assertEqual(len(state["csrf_requests"]), 1)
        self.assertEqual(len(state["pending"]), 1)
        state["pending"].pop().fulfill(status=200, json={**state["response"], "nonessentialTotal": "48.00",
                                                       "essentialCategories": DEFAULT_ESSENTIAL + ["Eating out"]})
        expect(dialog).not_to_be_visible()
        expect(page.locator(".perspective-equivalent")).to_have_text("12 slushies")

    def test_csrf_and_save_timeouts_restore_controls_and_keep_drafts(self):
        for stage in ["csrf", "save"]:
            with self.subTest(stage=stage):
                page, state = self.open_card()
                page.clock.install()
                page.get_by_role("button", name="Choose essential categories", exact=True).click()
                dialog = page.locator("#spending-essential-dialog")
                dialog.get_by_role("checkbox", name="Eating out", exact=True).check()
                state[stage + "_mode"] = "pending"
                endpoint = "/api/csrf.php" if stage == "csrf" else "/api/spending_perspective.php"
                with page.expect_request(lambda request: urlparse(request.url).path == endpoint):
                    dialog.get_by_role("button", name="Save", exact=True).click()
                expect(dialog.locator("form")).to_have_attribute("aria-busy", "true")
                page.clock.fast_forward(15001)
                expect(dialog.locator("#spending-essential-error")).to_be_visible()
                expect(dialog.get_by_role("button", name="Save", exact=True)).to_be_enabled()
                expect(dialog.get_by_role("button", name="Cancel", exact=True)).to_be_enabled()
                expect(dialog.get_by_role("checkbox", name="Eating out", exact=True)).to_be_checked()
                expect(page.locator(".perspective-total")).to_have_text("84.00 USD")
                while state["pending"]:
                    state["pending"].pop().abort("timedout")

    def test_malformed_save_response_does_not_replace_the_card(self):
        for fields in [{"nonessentialTotal": "NaN"}, {"currency": "EUR"}, {"essentialCategories": None}]:
            with self.subTest(fields=fields):
                page, state = self.open_card()
                page.get_by_role("button", name="Choose essential categories", exact=True).click()
                dialog = page.locator("#spending-essential-dialog")
                dialog.get_by_role("checkbox", name="Eating out", exact=True).check()
                state["save_response"] = {**state["response"], **fields}
                dialog.get_by_role("button", name="Save", exact=True).click()
                expect(dialog.locator("#spending-essential-error")).to_be_visible()
                expect(dialog.get_by_role("checkbox", name="Eating out", exact=True)).to_be_checked()
                expect(page.locator(".perspective-total")).to_have_text("84.00 USD")

    def test_saving_preserves_the_selected_equivalent_and_currency(self):
        for currency in ["USD", "EUR", "JPY", "SLUSHIE"]:
            with self.subTest(currency=currency):
                page, state = self.open_card(currency, converted("84.00", currency))
                page.locator(".perspective-swap").click()
                page.get_by_role("button", name="Choose essential categories", exact=True).click()
                dialog = page.locator("#spending-essential-dialog")
                dialog.get_by_role("checkbox", name="Eating out", exact=True).check()
                state["save_response"] = {**state["response"], "nonessentialTotal": converted("48.00", currency),
                                          "essentialCategories": DEFAULT_ESSENTIAL + ["Eating out"]}
                dialog.get_by_role("button", name="Save", exact=True).click()
                expect(dialog).not_to_be_visible()
                expect(page.locator(".perspective-total")).to_have_text(money_text(converted("48.00", currency), currency))
                expect(page.locator(".perspective-equivalent")).to_contain_text("16 rubber ducks")

    def test_dialog_responsive_scrolling_keyboard_access_and_safe_labels(self):
        for width, height in [(768, 700), (375, 667)]:
            with self.subTest(width=width):
                page, state = self.open_card(width=width, height=height)
                page.get_by_role("button", name="Choose essential categories", exact=True).click()
                dialog = page.locator("#spending-essential-dialog")
                bounds = dialog.bounding_box()
                self.assertGreaterEqual(bounds["x"], 0)
                self.assertGreaterEqual(bounds["y"], 0)
                self.assertLessEqual(bounds["x"] + bounds["width"], width)
                self.assertLessEqual(bounds["y"] + bounds["height"], height)
                artifact_dir = os.environ.get("SLUSHIE_TEST_ARTIFACTS")
                if artifact_dir:
                    output = Path(artifact_dir)
                    output.mkdir(parents=True, exist_ok=True)
                    page.screenshot(path=str(output / f"spending-essential-dialog-{width}.png"))
                dialog.get_by_role("button", name="Cancel", exact=True).click()
                html_like = '<img src=x onerror="window.categoryCodeRan=true">'
                state["response"]["availableCategories"] = AVAILABLE + [html_like] + ["Long category " + str(index) + "x" * 160 for index in range(40)]
                page.reload()
                page.get_by_role("button", name="Choose essential categories", exact=True).click()
                expect(dialog.get_by_role("checkbox", name=html_like, exact=True)).to_have_count(1)
                expect(dialog.locator("img")).to_have_count(0)
                self.assertFalse(page.evaluate("Boolean(window.categoryCodeRan)"))
                self.assertTrue(page.locator(".perspective-category-scroll").evaluate("node => node.scrollHeight > node.clientHeight"))
                first = dialog.get_by_role("checkbox").first
                first.focus()
                page.keyboard.press("Shift+Tab")
                expect(dialog.get_by_role("button", name="Save", exact=True)).to_be_focused()
                page.keyboard.press("Tab")
                expect(first).to_be_focused()
                last = dialog.get_by_role("checkbox").last
                last.focus()
                page.keyboard.press("Space")
                expect(last).to_be_checked()
                for label in ["Cancel", "Save"]:
                    button = dialog.get_by_role("button", name=label, exact=True)
                    expect(button).to_be_visible()
                    bounds = button.bounding_box()
                    self.assertGreaterEqual(bounds["y"], 0)
                    self.assertLessEqual(bounds["y"] + bounds["height"], height)
                self.assertTrue(page.evaluate("document.documentElement.scrollWidth <= document.documentElement.clientWidth"))
                dialog.get_by_role("button", name="Cancel", exact=True).click()
                expect(page.get_by_role("button", name="Choose essential categories", exact=True)).to_be_focused()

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
