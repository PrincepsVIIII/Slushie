# Currency foundation (checkpoint 1)

The currency registry and backend money helpers are available for the next implementation checkpoint. Settings endpoints, monetary endpoint integration, and frontend changes are still separate work.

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
