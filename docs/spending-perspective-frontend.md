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

`PATCH api/spending_perspective.php` is also **proposed**. It must accept only
the selected category values and return status `200` with the same complete
representation as GET, including the recalculated total and saved selection:

```json
{
  "essentialCategories": ["Housing and bills", "Groceries", "Transport", "Fuel", "Eating out"]
}
```

The frontend obtains a fresh token through the existing `GET api/csrf.php`
endpoint for each save attempt, then sends JSON with
`Content-Type: application/json` and `X-CSRF-Token`. Reads and writes use same-origin session
credentials. All or none of the available expense categories may be selected;
Income is excluded and category values are sent once each. Saving this
preference must not change the existing category chart's spending totals.

## Current behavior

Slushies are selected on page load. The swap button cycles locally through
slushies, rubber ducks, and tiny plastic dinosaurs. Quantities round to the
nearest quarter with upward ties; rounded values use “About,” and tiny positive
values use “Less than ¼.” Zero spending has its own message and disabled swap.

Collapsed comparisons show the first 48 sprites and a trailing ellipsis when
more objects exist. Overflowing numeric amounts and quantities use an ellipsis;
currency and object labels remain readable, and assistive technology retains
the complete numeric text. The header shows “Expand comparison” when either a
number is clipped or more sprites exist. Container resizing updates this control.

Expansion uses the full card width for complete wrapping numbers and up to 240 sprites per page.
The range label counts illustrated objects, including one fractional object at
the end when needed. Previous/Next controls appear when more than one page is
needed. Only the current page is rendered; quantities, page indices, and ranges
use scaled integers/BigInts so counts beyond JavaScript's safe integer range
remain exact. Paging and expansion send no API requests.

“Collapse comparison” returns to the compact view. Collapsing or swapping resets
pagination to the first page; page reload starts collapsed. Successful category
saves preserve expansion and the selected equivalent while resetting the page.
Failed saves leave the current comparison and page intact. Focus stays on usable
controls when pagination reaches a boundary or resizing removes the need to
expand.

“Choose essential categories” opens a native modal dialog. Its checkboxes are a
draft; the card and saved selection change only after a valid successful PATCH
response. Saving preserves the selected equivalent. Cancel, Escape, and backdrop
dismissal discard the draft and return focus to the opener. Opening the dialog
and cancelling do not make write or CSRF requests. It remains available when
nonessential spending is zero.

While saving, checkboxes and buttons are disabled, dismissal is prevented, and a
live status announces progress. A failed token request or save keeps the dialog
open, retains the draft and previous card, and shows an inline error. Retry
obtains a new token. The category list scrolls independently so the actions stay
reachable on small screens.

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

Category tests cover request payloads and CSRF headers, successful updates,
cancel/reopen behavior, all/none/empty selections, duplicate and Income filtering,
failure/retry/timeout behavior, pending-save guards, and responsive dialog access.

Expansion tests cover 48/49 and 240/241 object boundaries, fractional final pages,
complete accessible numbers, extremely large counts, pagination bounds and
resets, preserved expansion after swaps/saves, keyboard use, and responsive
number wrapping without horizontal overflow. Together the suite covers all nine
supplied frontend scenarios with controlled responses; live persistence still
requires the proposed backend endpoint and seed fixture.

Set `SLUSHIE_TEST_ARTIFACTS` to an output directory to capture responsive review
screenshots during the suite.
