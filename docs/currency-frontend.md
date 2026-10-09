# Currency frontend (checkpoint 3)

For new pages, start with the [short frontend currency guide](frontend-currency-guide.md).

Settings is available at `frontend/settings.php`. The searchable picker uses the Settings API's registry, an explicit CSRF-protected Save, and a reload after saving. Failed saves retain the pending choice. Other monetary tabs receive a storage event and reload on focus/visibility restoration. Saving still works when browser storage is unavailable.

Overview, Budgets, Goals, Bills, Subscriptions, and Add Transaction now use the selected currency. Original monetary pairs stay in the database. Budget/goal status and percentages retain their existing common-currency calculations. Bill estimates and goal recommendations use exact scaled decimal arithmetic, rounding only at display or the recommended input unit.

## Shared helper recipe

1. Resolve `$moneyContext = money_context($pdo, $userId)` within the page's existing database error handling. Queries/API responses must supply already-converted decimal strings such as `displayAmount`, `displaySavedAmount`, and `displayTotalSpent`.
2. Include `partials/money.php` before the page script. It safely serializes the context and loads `frontend/money.js`. PHP-rendered amounts use the existing `money_format($displayAmount, $currency)`.
3. Use a module script and import the shared helper with the correct relative path:

   ```js
   import * as Money from './frontend/money.js'; // root page
   amount.textContent = Money.format(row.displayAmount, row.displayCurrency);
   total.textContent = Money.format(Money.add(rows.map(row => row.displayAmount)));
   ```

   `Money.add` sums twelve-place decimals using `BigInt`. `Money.format` rounds half away from zero and appends the real currency code or `Slushies`. These helpers never convert rates. Counts, dates, and percentages use the page's existing formatters.
4. Mark a money input `data-money-input`, keep `required` where appropriate, and use `data-money-zero="true"` for optional starting balances. Mark unit labels `data-currency-label`. The module configures text fields, numeric keyboards, placeholders, length limits, and validation without stripping invalid characters or accepting exponents, commas, or symbols. Numeric names remain allowed. Whole-unit currencies reject nonzero fractions; the normal limit is 99,999,999.99 (99,999,999 whole units).
5. Send the page's snapshotted `Money.currency` as `inputCurrency` on writes. Native forms use a hidden `inputCurrency` field. Show API errors inline, including `409` currency changes; keep the draft available for retry.
6. Prefill edits with `Money.prefill(input, row.displayAmount)`. Omit monetary fields when `Money.unchanged(input)` is true. Native POST forms also omit an unchanged marked input. This preserves originals even when the display rounds to zero or converts beyond the new-input limit. Intentional changes use `Money.parse(input.value)` and are submitted as decimal strings, with `inputCurrency`.

An element with an escaped JSON array in `data-money-sum` is populated with a formatted sum automatically. Only combine already-converted values in the same display currency.

## Future Accounts and transaction imports

These pages are absent from this checkout. Future balances and imported transactions must preserve their original amount/currency pairs and expose separate converted display fields. Use the shared rendering/input helpers above. Snapshot the selected currency once for an entire import batch and send that `inputCurrency` with every batch write; a stale preference should require reloading/reconfirming the batch, never mix currencies silently. Changing Settings never rewrites balances or imported records.

Fixed-rate metadata and the deliberate registry-update procedure are documented in [currency-backend.md](currency-backend.md). Deploy the frontend with the checkpoint 1/2 backend and registry, after applying the existing currency migration. The checkpoint 4 Postman/Playwright suite and deployment are separate work.
