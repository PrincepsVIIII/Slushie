<?php
declare(strict_types=1);

require_once __DIR__ . '/auth/session.php';
require_once __DIR__ . '/db.php';

// Send the user back to the add form with a short code saying what happened
function transactions_back(string $query): never
{
    header('Location: ' . auth_base_path() . '/frontend/add_transaction.php?' . $query, true, 303);
    exit;
}

function transactions_handle_create(): void
{
    // Only a logged-in user can add; the user ID always comes from the session, never the form
    $userId = auth_require_login();

    // Read and tidy the form fields
    $date        = trim((string) ($_POST['transaction_date'] ?? ''));
    $merchant    = trim((string) ($_POST['merchant'] ?? ''));
    $amount      = trim((string) ($_POST['amount'] ?? ''));
    $description = trim((string) ($_POST['description'] ?? ''));

    // Date must be a real YYYY-MM-DD date
    $parsed = DateTime::createFromFormat('!Y-m-d', $date);
    if ($parsed === false || $parsed->format('Y-m-d') !== $date) {
        transactions_back('error=date');
    }

    // Merchant is required and must fit the column
    if ($merchant === '' || mb_strlen($merchant, 'UTF-8') > 255) {
        transactions_back('error=merchant');
    }

    // Amount must be a number above 0 with at most 2 decimal places (blocks "eight dollars" and -8.00)
    if (!preg_match('/^\d{1,8}(\.\d{1,2})?$/', $amount) || (float) $amount <= 0) {
        transactions_back('error=amount');
    }

    // Description is optional: save NULL when empty, never the text "No Description"
    if (mb_strlen($description, 'UTF-8') > 255) {
        transactions_back('error=description');
    }
    $description = $description === '' ? null : $description;

    try {
        // Prepared statement: the ? placeholders keep input as plain data, so O'BRIENS and DROP TABLE text are safe
        $stmt = db()->prepare(
            "INSERT INTO transactions (user_id, transaction_date, merchant, description, amount, category, source)
             VALUES (?, ?, ?, ?, ?, 'Other', 'manual')"
        );
        $stmt->execute([$userId, $date, $merchant, $description, $amount]);
    } catch (Throwable $error) {
        transactions_back('error=server');
    }

    transactions_back('added=1');
}
