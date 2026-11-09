# Spending in Perspective frontend

The card on Spending Analytics uses a separate request and module from the
existing category chart and month-over-month view. Its failures affect only the
comparison card.

## Proposed backend dependency

`GET api/spending_perspective.php` is **proposed and not implemented in this
checkout**. It must return an authenticated user's current-month data:

```json
{
  "month": "2026-11",
  "currency": "USD",
  "nonessentialTotal": "84.00",
  "essentialCategories": ["Housing and bills", "Groceries", "Transport", "Fuel"],
  "availableCategories": ["Housing and bills", "Groceries", "Transport", "Fuel", "Shopping", "Eating out", "Coffee", "Other"]
}
```

Return the selected Settings currency and an already-converted nonnegative
decimal string, retaining up to 12 fractional digits for the comparison
calculation. Formatting to the currency's display precision happens in the
browser. The month label comes from the response, not the browser clock. A failed
or unavailable calculation must be an error response, not a zero total. The
referenced `db/seed-spending-perspective.sql` fixture is also a backend dependency.

The page converts the manifest's 4/3/2 USD estimated prices using the existing
server-side money helpers. It supplies the converted prices and money context as
escaped JSON. The frontend requires the response and prices to share a currency,
then uses the shared money formatter and scaled integer arithmetic. The 4 USD
slushie comparison estimate does not redefine the app's custom Slushies currency.

## Current behavior

Slushies are selected on page load. The swap button cycles locally through
slushies, rubber ducks, and tiny plastic dinosaurs. Quantities round to the
nearest quarter with upward ties; rounded values use “About,” and tiny positive
values use “Less than ¼.” Zero spending has its own message and disabled swap.

At most 48 sprites render. Larger comparisons retain their full text quantity
and show a remaining-quantity label. The category dialog and large-value
expansion/pagination belong to the next two review groups.

Requests time out after 15 seconds. Non-success statuses, malformed data, and
missing prices use the unavailable state. Retry reloads only the comparison.

## Verification

With Python 3, PHP CLI, Playwright, and Google Chrome installed:

```sh
python3 backend/tests/test_spending_perspective_frontend.py
```

The browser suite serves actual page markup and frontend assets with controlled
comparison/category responses. It exercises all currencies in the checked-in
registry, swap order, fractional rounding, large values, empty/error/retry/timeout
states, keyboard use, missing images, and desktop/tablet/phone layouts. It does
not alter database data, application configuration, or user accounts, and does
not establish backend persistence or spending-total calculations.

Set `SLUSHIE_TEST_ARTIFACTS` to an output directory to capture responsive review
screenshots during the suite.
