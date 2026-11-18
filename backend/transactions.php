<?php
declare(strict_types=1);

require_once __DIR__ . '/auth/session.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/money.php';

// #274, #264: the one list of categories. Add Transaction, edits (PATCH) and the category icons on
// transactions.php / categorization.php all use it, so a name saved anywhere is a name every page knows.
const TRANSACTIONS_CATEGORIES = ['Shopping', 'Groceries', 'Eating out', 'Transport', 'Housing and bills', 'Bills',
                                 'Streaming', 'Subscriptions', 'Entertainment', 'Other', 'Income',
                                 'Coffee', 'Fuel', 'Health', 'Gifts', 'Books', 'Education'];

/** The list's own spelling of a category (matched ignoring case and spaces at the ends), or null when it is not on the list. */
function transactions_category_choice(mixed $raw): ?string
{
    if (!is_string($raw)) {
        return null;
    }
    $raw = trim($raw);
    foreach (TRANSACTIONS_CATEGORIES as $choice) {
        if (strcasecmp($choice, $raw) === 0) {
            return $choice;
        }
    }
    return null;
}

// Send the user back to the add form with a short code saying what happened
function transactions_back(string $query): never
{
    header('Location: ' . auth_base_path() . '/frontend/add_transaction.php?' . $query, true, 303);
    exit;
}

function transactions_wants_json(): bool
{
    return str_contains(strtolower(($_SERVER['CONTENT_TYPE'] ?? '') . ($_SERVER['HTTP_ACCEPT'] ?? '')), 'application/json');
}

function transactions_error(string $code, int $status = 400, ?string $message = null): never
{
    if (transactions_wants_json()) {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        http_response_code($status);
        echo json_encode(['error' => $message ?? "Invalid $code."]);
        exit;
    }
    transactions_back('error=' . $code);
}

function transactions_handle_create(): void
{
    $userId = auth_user_id();
    if ($userId === null) {
        if (transactions_wants_json()) {
            transactions_error('auth', 401, 'Authentication required.');
        }
        auth_require_login();
    }
    $input = $_POST;
    if (str_starts_with(strtolower($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json')) {
        try {
            $body = json_decode((string) file_get_contents('php://input'), false, 512, JSON_THROW_ON_ERROR);
            if (!$body instanceof stdClass) {
                throw new JsonException();
            }
            $input = get_object_vars($body);
        } catch (JsonException $error) {
            transactions_error('body', 400, 'Request body must be a JSON object.');
        }
    }

    // Read and tidy the form fields
    $date        = trim((string) ($input['transaction_date'] ?? ''));
    $merchant    = trim((string) ($input['merchant'] ?? ''));
    $description = trim((string) ($input['description'] ?? ''));

    // #274: an optional `date` (YYYY-MM-DD) is used instead of transaction_date when sent
    $hasDate = ($input['date'] ?? null) !== null;
    if ($hasDate) {
        $date = is_string($input['date']) ? trim($input['date']) : '';
    }

    // Date must be a real YYYY-MM-DD date
    $parsed = DateTime::createFromFormat('!Y-m-d', $date);
    if ($parsed === false || $parsed->format('Y-m-d') !== $date) {
        transactions_error('date', 400, $hasDate ? 'Please enter a valid date.' : null);
    }

    // Merchant is required and must fit the column
    if ($merchant === '' || mb_strlen($merchant, 'UTF-8') > 255) {
        transactions_error('merchant');
    }

    // Description is optional: save NULL when empty, never the text "No Description"
    if (mb_strlen($description, 'UTF-8') > 255) {
        transactions_error('description');
    }
    $description = $description === '' ? null : $description;

    // #274: optional category, matched case-insensitively and saved with the list's spelling; blank saves 'Other'
    $rawCategory = $input['category'] ?? '';
    $rawCategory = is_string($rawCategory) ? trim($rawCategory) : null;
    $category = $rawCategory === '' ? 'Other' : null;
    foreach (TRANSACTIONS_CATEGORIES as $choice) {
        if ($rawCategory !== null && strcasecmp($choice, $rawCategory) === 0) {
            $category = $choice;
        }
    }
    if ($category === null) {
        transactions_error('category', 400, 'Please choose a valid category.');
    }

    try {
        $connection = db();
        $currency = money_user_currency($connection, $userId);
        $money = money_amount_fields($connection, $input, $currency);
        if (!$money) {
            transactions_error('amount');
        }
        // Prepared statement: the ? placeholders keep input as plain data, so O'BRIENS and DROP TABLE text are safe
        $stmt = $connection->prepare(
            "INSERT INTO transactions (user_id, transaction_date, merchant, description, amount, currency, category, source)
             VALUES (?, ?, ?, ?, ?, ?, ?, 'manual')"
        );
        $stmt->execute([$userId, $date, $merchant, $description, $money['amount'], $currency, $category]);
        if (transactions_wants_json()) {
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store');
            http_response_code(201);
            echo json_encode(['id' => (int) $connection->lastInsertId()] + $money + [
                'displayCurrency' => $currency, 'displayAmount' => $money['amount'],
            ]);
            return;
        }
    } catch (InvalidArgumentException $error) {
        transactions_error($error->getCode() === 409 ? 'currency' : 'amount',
            $error->getCode() === 409 ? 409 : 400, $error->getMessage());
    } catch (Throwable $error) {
        transactions_error('server', 503);
    }

    transactions_back('added=1');
}

// ---------------------------------------------------------------------------
// Cards #219 and #97: list, edit, and remove the logged-in user's transactions.
// Reached through api/transactions.php with GET (list or one), PATCH (edit), and DELETE (remove).
// The user always comes from the session. An optional ?username= must match it.
// ---------------------------------------------------------------------------

function transactions_json(mixed $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($data, JSON_UNESCAPED_SLASHES);
    exit;
}

// Read a JSON body into an array, or stop with 400 if it is not a JSON object
function transactions_json_input(): array
{
    try {
        $body = json_decode((string) file_get_contents('php://input'), true, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException $error) {
        transactions_json(['error' => 'Request body must be a JSON object.'], 400);
    }
    if (!is_array($body) || array_is_list($body) && $body !== []) {
        transactions_json(['error' => 'Request body must be a JSON object.'], 400);
    }
    return $body;
}

// Shape one database row for the page and for Postman
function transactions_row(array $row): array
{
    return [
        'id'          => (string) $row['id'],
        'date'        => (string) $row['transaction_date'],
        'merchant'    => (string) $row['merchant'],
        'amount'      => money_round((string) $row['displayAmount'], 2),
        'currency'    => (string) $row['displayCurrency'],
        'category'    => (string) $row['category'],
        'description' => $row['description'] === null ? null : (string) $row['description'],
        'source'      => (string) $row['source'],
        // Refunds adjust spending; income and card payments/transfers do not.
        'isSpending'  => strtolower(trim((string) $row['category'])) !== 'income'
            && $row['bank_category'] !== 'Payment/Credit',
    ];
}

// One query for both the list (with optional date range) and a single row, always limited to this user
function transactions_validate_date(string $date): bool
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        return false;
    }
    $d = DateTime::createFromFormat('!Y-m-d', $date);
    return $d !== false && $d->format('Y-m-d') === $date;
}

function transactions_select(
    PDO $connection,
    int $userId,
    ?int $id = null,
    ?string $start = null,
    ?string $end = null
): array {
    $currency = money_user_currency($connection, $userId);
    $display = money_sql_convert('amount', 'currency', $currency);
    $where = 'WHERE user_id = ?';
    $params = [$userId];

    if ($id !== null) {
        $where .= ' AND id = ?';
        $params[] = $id;
    }

    if ($start !== null && $end !== null) {
        $where .= ' AND transaction_date >= ? AND transaction_date <= ?';
        $params[] = $start;
        $params[] = $end;
    }

    $sql = "SELECT id, transaction_date, merchant, description, category, bank_category, source, amount, currency,
                   '{$currency}' AS displayCurrency, {$display} AS displayAmount
              FROM transactions
             {$where}
             ORDER BY transaction_date DESC, id DESC";
    $stmt = $connection->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function transactions_handle_api(string $method): void
{
    $userId = auth_user_id();
    if ($userId === null) {
        transactions_json(['error' => 'Authentication required.'], 401);
    }

    try {
        $connection = db();

        // Optional username (from ?username= or /api/{username}/transactions) must be the logged-in user
        $username = $_GET['username'] ?? null;
        if (is_string($username) && trim($username) !== '') {
            $stmt = $connection->prepare('SELECT id FROM users WHERE LOWER(TRIM(username)) = ?');
            $stmt->execute([strtolower(trim($username))]);
            $ownerId = $stmt->fetchColumn();
            if ($ownerId === false) {
                transactions_json(['error' => 'User not found.'], 404);
            }
            if ((int) $ownerId !== $userId) {
                transactions_json(['error' => 'Forbidden.'], 403);
            }
        }

        // GET with no id returns the whole list (or filtered by start and end date range)
        if ($method === 'GET' && !isset($_GET['id'])) {
            $hasStartKey = isset($_GET['start']);
            $hasEndKey   = isset($_GET['end']);

            // If only one query parameter is present in the request
            if ($hasStartKey xor $hasEndKey) {
                transactions_json(['error' => 'Choose both a start date and an end date.'], 400);
            }

            // If neither query parameter is present, return the full list
            if (!$hasStartKey && !$hasEndKey) {
                transactions_json(array_map('transactions_row', transactions_select($connection, $userId)));
            }

            // Both start and end parameters were sent
            $rawStart = $_GET['start'];
            $rawEnd   = $_GET['end'];

            if (!is_string($rawStart) || !is_string($rawEnd)) {
                transactions_json(['error' => 'Dates must be real dates in YYYY-MM-DD format.'], 400);
            }

            $start = trim($rawStart);
            $end   = trim($rawEnd);

            // Both empty (e.g. ?start=&end=): treat as no filter, return full list
            if ($start === '' && $end === '') {
                transactions_json(array_map('transactions_row', transactions_select($connection, $userId)));
            }

            // Only one non-empty: return 400
            if ($start === '' || $end === '') {
                transactions_json(['error' => 'Choose both a start date and an end date.'], 400);
            }

            // Both provided: validate YYYY-MM-DD format strictly
            if (!transactions_validate_date($start) || !transactions_validate_date($end)) {
                transactions_json(['error' => 'Dates must be real dates in YYYY-MM-DD format.'], 400);
            }

            // Validate start <= end
            if ($start > $end) {
                transactions_json(['error' => 'Your start date must be on or before your end date.'], 400);
            }

            transactions_json(array_map('transactions_row', transactions_select($connection, $userId, null, $start, $end)));
        }

        // GET one, PATCH and DELETE need a positive whole-number id
        $rawId = (string) ($_GET['id'] ?? '');
        if (!ctype_digit($rawId) || (int) $rawId < 1) {
            transactions_json(['error' => 'A valid transaction id is required.'], 400);
        }
        $id = (int) $rawId;

        // Another user's transaction looks exactly like a missing one
        $existing = transactions_select($connection, $userId, $id)[0] ?? null;
        if ($existing === null) {
            transactions_json(['error' => 'Transaction not found.'], 404);
        }

        // #202: GET one transaction (404 once it has been deleted)
        if ($method === 'GET') {
            transactions_json(transactions_row($existing));
        }

        if ($method === 'PATCH') {
            transactions_handle_update($connection, $userId, $id, $existing);
        }

        // #97: remove one of this user's transactions
        if ($method === 'DELETE') {
            $stmt = $connection->prepare('DELETE FROM transactions WHERE id = ? AND user_id = ?');
            $stmt->execute([$id, $userId]);
            http_response_code(204); // 204 No Content: removed, nothing to send back (card #202)
            exit;
        }
    } catch (InvalidArgumentException $error) {
        transactions_json(['error' => $error->getMessage()], $error->getCode() === 409 ? 409 : 400);
    } catch (Throwable $error) {
        error_log('Slushie transactions error: ' . $error->getMessage());
        transactions_json(['error' => 'Database error.'], 500);
    }
}

function transactions_handle_update(PDO $connection, int $userId, int $id, array $existing): never
{
    $input = transactions_json_input();
    $allowed = ['merchant', 'category', 'amount', 'date', 'description', 'inputCurrency', 'applyTo'];
    if ($input === [] || array_diff(array_keys($input), $allowed)) {
        transactions_json(['error' => 'Send at least one of merchant, category, amount, date, description.'], 400);
    }

    // #264: applyTo 'merchant' gives the category to every one of this user's transactions from the
    // same merchant at once; 'one' (the default) changes only this transaction.
    $applyTo = $input['applyTo'] ?? 'one';
    if ($applyTo !== 'one' && $applyTo !== 'merchant') {
        transactions_json(['error' => 'applyTo must be one or merchant.'], 400);
    }
    if ($applyTo === 'merchant' && (!array_key_exists('category', $input) || array_diff(array_keys($input), ['category', 'applyTo']))) {
        transactions_json(['error' => 'applyTo merchant only changes the category.'], 400);
    }
    if (array_keys($input) === ['applyTo']) {
        transactions_json(['error' => 'Send at least one of merchant, category, amount, date, description.'], 400);
    }

    $updates = [];
    $params = [];

    // Amount: positive, at most 2 decimals. null, 0 and negatives are rejected with 400
    if (array_key_exists('amount', $input)) {
        $money = money_amount_fields($connection, $input, money_user_currency($connection, $userId), $existing);
        foreach ($money as $column => $value) {
            $updates[] = "$column = ?";
            $params[] = $value;
        }
    }

    if (array_key_exists('merchant', $input)) {
        $merchant = is_string($input['merchant']) ? trim($input['merchant']) : '';
        if ($merchant === '' || mb_strlen($merchant, 'UTF-8') > 255) {
            transactions_json(['error' => 'merchant must be 1 to 255 characters.'], 400);
        }
        $updates[] = 'merchant = ?';
        $params[] = $merchant;
    }

    if (array_key_exists('category', $input)) {
        $category = transactions_category_choice($input['category']);
        if ($category === null) {
            transactions_json(['error' => 'Please choose a valid category.'], 400);
        }
        $updates[] = 'category = ?';
        $params[] = $category;
    }

    if (array_key_exists('date', $input)) {
        $date = is_string($input['date']) ? trim($input['date']) : '';
        $parsed = DateTime::createFromFormat('!Y-m-d', $date);
        if ($parsed === false || $parsed->format('Y-m-d') !== $date) {
            transactions_json(['error' => 'date must be a real date in YYYY-MM-DD format.'], 400);
        }
        $updates[] = 'transaction_date = ?';
        $params[] = $date;
    }

    // Description is optional: empty or null clears it to NULL
    if (array_key_exists('description', $input)) {
        $description = $input['description'] === null ? '' : (is_string($input['description']) ? trim($input['description']) : null);
        if ($description === null || mb_strlen($description, 'UTF-8') > 255) {
            transactions_json(['error' => 'description must be text of 255 characters or fewer.'], 400);
        }
        $updates[] = 'description = ?';
        $params[] = $description === '' ? null : $description;
    }

    // One UPDATE for every transaction from this merchant (this user's only), so it all changes or none does.
    // Every page reads the category from this column, so budgets, Overview, trends and search follow.
    if ($applyTo === 'merchant') {
        $stmt = $connection->prepare(
            'UPDATE transactions SET category = ? WHERE user_id = ? AND LOWER(TRIM(merchant)) = LOWER(TRIM(?))'
        );
        $stmt->execute([$category, $userId, (string) $existing['merchant']]);
        transactions_json(transactions_row(transactions_select($connection, $userId, $id)[0]) + ['updated' => $stmt->rowCount()]);
    }

    if ($updates) {
        $params[] = $id;
        $params[] = $userId;
        $stmt = $connection->prepare('UPDATE transactions SET ' . implode(', ', $updates) . ' WHERE id = ? AND user_id = ?');
        $stmt->execute($params);
    }

    transactions_json(transactions_row(transactions_select($connection, $userId, $id)[0]));
}
