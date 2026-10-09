# Currency support for new frontend pages

Reuse the shared money helpers so changing Settings updates the page's amounts, labels, and input precision.

1. **Load the user's currency.** After authentication, inside the page's database error handling:

   ```php
   require_once __DIR__ . '/backend/money.php';
   $moneyContext = money_context($pdo, $userId);
   ```

   Backend queries should use `money_sql_convert` / `money_sql_sum` and return converted decimal strings such as `displayAmount` and `displayCurrency`. Keep original amount/currency pairs in storage.

2. **Use the shared renderer.** Before the page script:

   ```php
   <?php require __DIR__ . '/partials/money.php'; ?>
   <script type="module">
   import * as Money from './frontend/money.js';
   // After fetching rows:
   // Money.format(row.displayAmount, row.displayCurrency)
   // Money.format(Money.add(rows.map(row => row.displayAmount)))
   </script>
   ```

   These paths assume a root-level page; adjust them for other folders. Sum values already in the same display currency. PHP-rendered amounts use `money_format`. Avoid hardcoded dollar signs, float arithmetic, or converting display fields again. Loading the module also enables refresh when another tab changes currency and this tab regains focus.

3. **Mark money inputs.** Inside the page's form:

   ```html
   <label for="amount">Amount (<span data-currency-label></span>)</label>
   <input id="amount" name="amount" data-money-input required>
   ```

   The helper supplies placeholders, length limits, and currency precision validation. Optional zero amounts use `data-money-zero="true"`. Give name/description fields limits matching their database columns and continue validating server-side.

4. **Preserve values on writes.** Send `inputCurrency: Money.currency` and amounts parsed through `Money.parse`. Native forms need a hidden `inputCurrency` field. Prefill edits with `Money.prefill(input, row.displayAmount)` and omit amounts when `Money.unchanged(input)` is true. Show API errors inline; `409` means the currency changed and the form needs reloading.

For future Accounts, keep original balances and separate display fields. For imports, snapshot one selected currency for the entire batch.

Goals also expose `displaySavedAmount`, `displayTargetAmount`, and `displayMonthlyContribution`. Monthly contributions have their own `monthlyContributionCurrency`; changing the target amount does not change that original pair. Keep unchanged edit fields out of PATCH requests so changing a name, date, or term preserves monetary history.
