# Currency backend (checkpoints 1 and 2)

The registry, shared helpers, Settings API, and existing monetary backend paths are integrated. Checkpoint 3 frontend integration and the future-page contract are documented in [currency-frontend.md](currency-frontend.md).

## Schema and migration

`users.currency` is the user's selected input/display currency. Each monetary record has its own `currency` alongside its existing original amount. A goal contribution has its own currency independently of its goal's target. All seven columns default to USD; creating a new currency preference must never rewrite financial records.

For an existing installation, back up the database and run:

```sh
php db/migrate-currency.php
```

This CLI-only script uses the existing `config.php`. It adds only missing currency columns, backfills existing rows through the USD default, and reports added, unchanged, and absent tables. It can be rerun; existing non-USD records are preserved. Absent tables get the column from `db/schema.sql` when created. Migration requires `ALTER` privilege; a privilege or incompatible-column error is reported rather than silently ignored. Users/subscription runtime creation helpers also add missing metadata to their existing tables.

The schema, SQL/PHP seeds, and CSV fixtures explicitly identify seed amounts as USD. Apply the migration before running standalone SQL seeds on an older installation. The database seed runner migrates existing tables before inserting its fixtures.

## Registry and precision

`backend/currencies.json` contains 33 real currencies and SLUSHIE, full names/symbols, source metadata, and the fixed October 8, 2026 snapshot. Rates are currency units per EUR, represented as decimal-string numerators and denominators. ARS/COP use approximate cross-rates from rounded Central Bank of Chile quotes. Slushies use `1.1186 / 2.25` units per EUR so one Slushie is exactly US$2.25. No network service is called.

JPY, KRW, ISK, and CLP use zero display/input fractional digits. All other supported currencies use two. Original amounts retain `DECIMAL(10,2)` storage, including whole-unit values such as `100.00 JPY`.

## Helpers and integration contract

Require `backend/money.php`; it does not load database credentials or start a session. Pass your existing PDO connection and the authenticated session user ID. Never take user ownership from client input.

```php
$currency = money_user_currency($pdo, $userId);
$context = money_context($pdo, $userId);
$amount = money_parse_amount($input['amount'], $currency); // decimal string or null
$display = money_convert($pdo, '45.00', 'USD', 'SLUSHIE');
echo money_format($display, 'SLUSHIE'); // 20.00 Slushies
```

`money_user_currency` caches by connection and user only for the current PHP request. After a Settings write, pass `true` as its third argument (or to `money_context`) to refresh the cache. Missing users or unsupported stored currencies fail explicitly. `money_context` exposes the selected currency, sorted choices (Slushies last), precision, rate date, source metadata, and Slushie USD price for browser serialization.

`money_parse_amount(value, currency, allowZero = false, allowNegative = false)` enforces currency precision and the existing maximum of 99,999,999.99. It returns a normalized two-place storage string without rounding. Use the explicit flags for zero values and signed refunds. Whole-unit currencies accept `100.00` but reject `100.01`. Monetary decimal strings are preferred; strings with symbols, grouping, or exponents are rejected.

Keep original and converted fields distinct in queries:

```php
$displaySql = money_sql_convert('t.amount', 't.currency', $currency);
$totalSql = money_sql_sum('t.amount', 't.currency', $currency);
$query = $pdo->prepare("SELECT t.amount, t.currency, {$displaySql} AS displayAmount
                        FROM transactions t WHERE t.user_id = ?");
$query->execute([$userId]);
```

Only simple trusted column identifiers (including aliases such as `t.amount`) are accepted. The helpers build rates from the validated registry, not from request SQL. `money_sql_sum` converts each record before summing and returns zero for an empty set. Unsupported stored currencies propagate NULL, including through aggregates; callers must treat NULL as an error rather than an incomplete total.

`money_sql_compare(leftAmountColumn, leftCurrencyColumn, rightAmountColumn, rightCurrencyColumn)` returns -1, 0, or 1 by comparing both values in USD, independent of display preference. Unsupported currencies propagate NULL. Use a stable common currency for thresholds and progress calculations as well, and avoid display rounding for financial decisions.

Conversions use MySQL DECIMAL arithmetic and return 12 fractional digits. Identity conversion returns the original string directly. `money_round` and `money_format` use decimal-string half-away-from-zero rounding (including negative values and large aggregates), without float arithmetic. Formatting includes the real currency code, or the label Slushies, on every amount. `money_format` expects an already-converted value and never converts it again.

In future monetary writes, store the entered amount and the selected currency together. An unchanged rounded edit prefill or a nonmonetary edit must retain the original pair. Incoming imports snapshot the selected currency for the entire batch. A future account balance follows the same original amount/currency contract. Never save a display conversion merely because the user switched Settings.

## Updating fixed rates

Deliberately edit the single registry, preserving decimal strings and rational cross-rates, and record the new date/source. Do not silently replace historical quotes with live values from the source URLs. Keep EUR at 1 and retain the Slushie USD anchor when changing the USD/EUR quote. Existing original amounts remain unchanged; converted views will use the newly deployed registry. Backend and frontend must share the same registry metadata.

## Settings API

`api/settings.php` loads `backend/settings.php`. Both methods require the session cookie. GET returns:

```json
{
  "currency": "USD",
  "currencies": [{"code":"USD","name":"US dollar","symbol":"$","precision":2,"rateNumerator":"1.1186","rateDenominator":"1","source":"ECB"}],
  "ratesDate": "2026-10-08",
  "baseCurrency": "EUR",
  "sources": {},
  "slushieUsdPrice": "2.25",
  "csrfToken": "session-specific token"
}
```

The example abbreviates `currencies` and `sources`; the response includes all 34 choices and the registry's full source metadata. Send PATCH with `Content-Type: application/json`, the session cookie, `X-CSRF-Token` from GET, and `{"currency":"EUR"}`. Success returns `{"currency":"EUR"}`. Only `users.currency` changes; original monetary records remain untouched. Preference reads are cached from the database once per request, with no session currency copy.

Errors: `401` anonymous, `403` missing/invalid settings CSRF token, `400` malformed JSON, unsupported currency or extra/missing fields, `415` non-JSON PATCH, `405` unsupported method, `503` database failure. Responses use `Cache-Control: no-store`.

## Monetary fields and writes

Bills and subscriptions retain original `amount` and add `currency`, `displayCurrency`, and decimal-string `displayAmount`. Bills' upcoming view uses the same fields. Subscriptions retain `cost`, `totalSpent`, `billingFrequency`, `billing_period`, `startDate`, and `start_date` aliases in original units; `displayTotalSpent` converts the full cycle total, and `amount_formatted` uses `money_format(displayAmount, displayCurrency)`.

Goals retain `targetAmount` and add `currency`, `displayCurrency`, `displayTargetAmount`, and `displaySavedAmount`. `savedAmount` sums contributions after conversion to the goal's original currency. Each contribution keeps its own amount/currency. `isCompleted`, `completedOn`, and `progressPercent` use unrounded USD SQL totals, independently of display preference. The new goal target and any starting contribution receive the selected currency together. PATCH still edits only `term`.

Transaction POST accepts the existing form fields as form data or JSON. JSON success is `201` with `id`, original `amount`/`currency`, `displayCurrency`, and `displayAmount`; form success keeps the existing redirect. Overview queries include converted category totals and recent transactions; budget queries include original amount/currency, `displayAmount`, and `displaySpent`. Spending excludes Payment/Credit and keeps signed refunds. Budget warning decisions compare unrounded USD values in SQL. Existing page rendering is completed in checkpoint 3.

All creation/edit paths accept optional `inputCurrency`. A mismatch returns `409` for JSON or a form redirect with a clear currency-change message. Omission uses the current database preference. Invalid precision and values exceeding `DECIMAL(10,2)` return `400` or the existing form error; no write silently rounds input. Whole-unit currencies reject nonzero fractional units.

`money_amount_fields(connection, input, selectedCurrency, existingRow = null)` returns the amount/currency fields to write. Nonmonetary edits omit those fields. An amount numerically equal to the current rounded converted edit prefill also omits both fields, including a prefill that rounds to zero. An intentional monetary edit stores the entered amount and selected currency together. Bills, subscriptions (including `cost` aliases), and budget modification use this rule. Goal term edits preserve their target and all contributions.

`money_sql_convert` and `money_sql_sum` accept an optional fourth argument `true` when the target is a trusted currency-column identifier, as used to aggregate contributions into each goal's currency. Otherwise the target is a validated registry code. Converted values must never be converted again in a client or written back merely because they were displayed.
