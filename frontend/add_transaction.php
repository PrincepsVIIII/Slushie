<?php
declare(strict_types=1);

require_once __DIR__ . '/../backend/auth/session.php';

// Logged-out visitors are sent to the login page and never see the form
$userId = auth_require_login();
require_once __DIR__ . '/../backend/db.php';
require_once __DIR__ . '/../backend/money.php';
try { $moneyContext = money_context(db(), $userId); }
catch (Throwable $error) { $moneyContext = null; }

// Message to show after the backend sends the user back here
$messages = [
    'date'        => 'Please enter a valid date.',
    'merchant'    => 'Please enter where the money went.',
    'amount'      => 'Enter a positive amount within the selected currency precision and amount limit.',
    'description' => 'Description must be 255 characters or fewer.',
    'currency'    => 'Currency changed. Reload the form and try again.',
    'server'      => 'Something went wrong saving your transaction. Please try again.',
];
$error   = $messages[$_GET['error'] ?? ''] ?? '';
$success = isset($_GET['added']) ? 'Your transaction was added.' : '';

// The Figma says the date defaults to today
$today = (new DateTime('now', new DateTimeZone('America/New_York')))->format('Y-m-d');
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Add Transaction</title>
  <style>
    :root{
      --canvas:#101214; --panel:#1a1d20; --surface:#22262a; --border:#30363a;
      --text:#f4f5f5; --muted:#a1aaaf; --accent:#f5694a; --good:#7bc47f;
    }
    *{box-sizing:border-box;margin:0;padding:0}
    body{background:var(--canvas);color:var(--text);font-family:system-ui,sans-serif;min-height:100vh;
         display:flex;align-items:center;justify-content:center;padding:32px 16px}

    /* The card from the Figma's Add Transaction box */
    .card{width:100%;max-width:480px;background:var(--panel);border:1px solid var(--border);
          border-radius:12px;padding:24px}
    h1{font-size:22px;font-weight:500;margin-bottom:6px}
    .subtitle{color:var(--muted);font-size:13px;margin-bottom:24px}
    label{display:block;font-size:13px;font-weight:600;margin-bottom:8px}
    .optional{color:var(--muted);font-weight:400}
    input{width:100%;background:var(--surface);border:1px solid var(--border);border-radius:8px;
          color:var(--text);font-size:14px;padding:11px 12px}
    input:focus{outline:2px solid var(--accent);border-color:transparent}
    input::placeholder{color:var(--muted)}
    .field{margin-bottom:18px}
    .help{color:var(--muted);font-size:12px;margin-top:6px}
    .short{max-width:220px}


    .actions{display:flex;justify-content:flex-end;gap:12px;margin-top:24px}
    .btn{border-radius:8px;font-size:14px;font-weight:600;padding:11px 18px;cursor:pointer;text-decoration:none}
    .btn-cancel{background:transparent;color:var(--text);border:1px solid var(--border)}
    .btn-add{background:var(--accent);color:#fff;border:none}

    .error{color:var(--accent);font-size:14px;margin-bottom:16px}
    .success{color:var(--good);font-size:14px;margin-bottom:16px}

    /* Phones: buttons stretch full width */
    @media (max-width: 480px){
      .actions{flex-direction:column-reverse}
      .btn{width:100%;text-align:center}
      .short{max-width:none}
    }
  </style>
</head>
<body>
  <main class="card">
    <h1>Add Transaction</h1>
    <p class="subtitle">Log something you spent or received so it lands on your transaction history.</p>

    <?php if ($error !== ''): ?>
      <p class="error" role="alert"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></p>
    <?php elseif ($success !== ''): ?>
      <p class="success" role="status"><?= htmlspecialchars($success, ENT_QUOTES, 'UTF-8') ?></p>
    <?php endif; ?>

    <form method="POST" action="../api/transactions.php">
      <input type="hidden" name="inputCurrency" value="<?= htmlspecialchars($moneyContext['currency'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
      <?php if ($moneyContext === null): ?><p class="error" role="alert">Could not load your currency settings. Reload and try again.</p><?php endif; ?>
      <div class="field">
        <label for="merchant">Merchant</label>
        <input type="text" id="merchant" name="merchant" maxlength="255" placeholder="e.g. Netflix" required>
        <p class="help">Where the money went, or who paid you.</p>
      </div>

      <div class="field">
        <label for="amount">Amount (<span data-currency-label></span>)</label>
        <div class="money short">
          <input type="text" id="amount" name="amount" data-money-input required>
        </div>
      </div>

      <div class="field">
        <label for="transaction_date">Date</label>
        <input class="short" type="date" id="transaction_date" name="transaction_date" value="<?= $today ?>" required>
        <p class="help">Defaults to today.</p>
      </div>

      <div class="field">
        <label for="description">Description <span class="optional">(optional)</span></label>
        <input type="text" id="description" name="description" maxlength="255" placeholder="e.g. Cash purchase">
      </div>

      <div class="actions">
        <a class="btn btn-cancel" href="../overview.php">Cancel</a>
        <button class="btn btn-add" type="submit">Add transaction</button>
      </div>
    </form>
  </main>
<?php require __DIR__ . '/../partials/money.php'; ?>
</body>
</html>
