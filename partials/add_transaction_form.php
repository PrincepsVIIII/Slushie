<?php
// #278: the Add Transaction fields, shared by frontend/add_transaction.php (Overview's button)
// and the Add Transaction dialog on transactions.php. Each page supplies the <form>, its
// buttons and $moneyContext. Field names match api/transactions.php (card #277).
require_once __DIR__ . '/../backend/transactions.php';

// Server fallback for the date; frontend/add_transaction.js swaps in the user's local today
$addTodayDate = (new DateTime('now', new DateTimeZone('America/New_York')))->format('Y-m-d');
$addEscape = fn (string $text): string => htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
?>
      <input type="hidden" name="inputCurrency" value="<?= $addEscape($moneyContext['currency'] ?? '') ?>">
      <?php if (($moneyContext ?? null) === null): ?><p class="error" role="alert">Could not load your currency settings. Reload and try again.</p><?php endif; ?>
      <div class="field field-group">
        <label for="add-merchant">Merchant / Source</label>
        <input type="text" id="add-merchant" name="merchant" maxlength="255" placeholder="e.g. Netflix" required>
        <p class="help">Where the money went, or who paid you.</p>
      </div>

      <div class="field field-group">
        <label for="add-amount">Amount (<span data-currency-label></span>)</label>
        <div class="money short">
          <input type="text" id="add-amount" name="amount" data-money-input required>
        </div>
      </div>

      <div class="field field-group">
        <label for="add-category">Category</label>
        <select class="short" id="add-category" name="category" required>
          <?php foreach (TRANSACTIONS_CATEGORIES as $choice): ?>
          <option value="<?= $addEscape($choice) ?>"<?= $choice === 'Other' ? ' selected' : '' ?>><?= $addEscape($choice) ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="field field-group">
        <label for="add-date">Date</label>
        <input class="short" type="date" id="add-date" name="date" value="<?= $addTodayDate ?>" data-add-today required>
        <p class="help">Defaults to today.</p>
      </div>

      <div class="field field-group">
        <label for="add-description">Description <span class="optional">(optional)</span></label>
        <input type="text" id="add-description" name="description" maxlength="255" placeholder="e.g. Cash purchase">
      </div>
<script type="module" src="<?= str_contains($_SERVER['SCRIPT_NAME'] ?? '', '/frontend/') ? '' : 'frontend/' ?>add_transaction.js"></script>
