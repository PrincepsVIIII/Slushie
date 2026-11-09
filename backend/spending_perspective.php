<?php
declare(strict_types=1);

/**
 * Card #144: spending totals and per-user essential-category preferences.
 *
 * Service functions take the authenticated user ID and leave transactions to
 * their caller. The HTTP handler below wraps a save and its recalculated
 * summary in one transaction. Existing spending endpoints and Financial Health
 * keep their own behavior.
 */
require_once __DIR__ . '/transactions.php';
require_once __DIR__ . '/auth/csrf.php';

const SPENDING_PERSPECTIVE_DEFAULT_ESSENTIAL_CATEGORIES = [
    'Housing and bills', 'Groceries', 'Transport', 'Fuel',
];

/** Use the shared category names and ordering, excluding income. */
function spending_perspective_available_categories(): array
{
    return array_values(array_filter(
        TRANSACTIONS_CATEGORIES,
        static fn (string $category): bool => $category !== 'Income'
    ));
}

/** Validate, canonicalize, deduplicate, and order an explicit category list. */
function spending_perspective_normalize_categories(mixed $categories): array
{
    if (!is_array($categories) || !array_is_list($categories)) {
        throw new InvalidArgumentException('essentialCategories must be an array of expense categories.', 400);
    }

    $selected = [];
    foreach ($categories as $raw) {
        $category = transactions_category_choice($raw);
        if ($category === null || $category === 'Income') {
            throw new InvalidArgumentException('Please choose valid expense categories.', 400);
        }
        $selected[$category] = true;
    }

    return array_values(array_filter(
        spending_perspective_available_categories(),
        static fn (string $category): bool => isset($selected[$category])
    ));
}

/** Missing preferences use defaults; a saved [] must remain empty. */
function spending_perspective_essential_categories(PDO $connection, int $userId): array
{
    if ($userId < 1) {
        throw new InvalidArgumentException('A valid user ID is required.');
    }

    $query = $connection->prepare(
        'SELECT essential_categories FROM spending_perspective_preferences WHERE user_id = ?'
    );
    $query->execute([$userId]);
    $stored = $query->fetchColumn();
    if ($stored === false) {
        return spending_perspective_normalize_categories(SPENDING_PERSPECTIVE_DEFAULT_ESSENTIAL_CATEGORIES);
    }

    try {
        // Decode objects as objects so {} cannot be mistaken for a saved [].
        $categories = json_decode((string) $stored, false, 512, JSON_THROW_ON_ERROR);
        return spending_perspective_normalize_categories($categories);
    } catch (JsonException | InvalidArgumentException $error) {
        // Invalid stored data is a server failure, not invalid client input.
        throw new RuntimeException('Stored essential categories are invalid.', 0, $error);
    }
}

/** Save only this user's complete selection; the caller owns the transaction. */
function spending_perspective_save_preferences(PDO $connection, int $userId, mixed $categories): array
{
    if ($userId < 1) {
        throw new InvalidArgumentException('A valid user ID is required.');
    }

    // Finish validation before executing any write, including mixed valid/invalid lists.
    $categories = spending_perspective_normalize_categories($categories);
    $encoded = json_encode($categories, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    $query = $connection->prepare(
        'INSERT INTO spending_perspective_preferences (user_id, essential_categories) VALUES (?, ?)
         ON DUPLICATE KEY UPDATE essential_categories = ?'
    );
    $query->execute([$userId, $encoded, $encoded]);
    return $categories;
}

/** First day of this month and next month, on the app's New York calendar. */
function spending_perspective_months(?DateTimeImmutable $now = null): array
{
    $zone = new DateTimeZone('America/New_York');
    $now = ($now ?? new DateTimeImmutable('now', $zone))->setTimezone($zone);
    $start = $now->modify('first day of this month')->setTime(0, 0, 0);
    return [$start, $start->modify('+1 month')];
}

/** Construct the complete GET/PATCH response without changing saved preferences. */
function spending_perspective_summary(PDO $connection, int $userId, ?DateTimeImmutable $now = null): array
{
    $essential = spending_perspective_essential_categories($connection, $userId);
    [$start, $end] = spending_perspective_months($now);
    $currency = money_user_currency($connection, $userId, true);
    $sum = money_sql_sum('amount', 'currency', $currency);

    $sql = "SELECT {$sum} AS total
            FROM transactions
            WHERE user_id = ?
              AND transaction_date >= ? AND transaction_date < ?
              AND category <> 'Income'
              AND (bank_category IS NULL OR bank_category <> 'Payment/Credit')";
    $params = [$userId, $start->format('Y-m-d'), $end->format('Y-m-d')];
    if ($essential !== []) {
        $marks = implode(', ', array_fill(0, count($essential), '?'));
        $sql .= " AND category NOT IN ({$marks})";
        $params = array_merge($params, $essential);
    }

    $query = $connection->prepare($sql);
    $query->execute($params);
    $total = $query->fetchColumn();
    if (!is_string($total)) {
        // The money helper propagates unsupported stored currencies as NULL.
        // Empty data already produces a decimal zero; failures must not become zero.
        throw new RuntimeException('Could not calculate spending in the selected currency.');
    }

    // Refunds offset purchases, but net refunds buy zero objects. Calculation
    // failures were rejected above and must never be presented as zero spending.
    if (str_starts_with($total, '-')) {
        $total = '0';
    }
    // Remove padding without rounding significant conversion digits. Exact USD
    // totals use two places; converted values retain any extra precision needed.
    [$whole, $fraction] = array_pad(explode('.', $total, 2), 2, '');
    $fraction = str_pad(rtrim($fraction, '0'), money_currency($currency)['precision'], '0');
    $total = $whole . ($fraction === '' ? '' : '.' . $fraction);

    return [
        'month' => $start->format('Y-m'),
        'currency' => $currency,
        'nonessentialTotal' => $total,
        'essentialCategories' => $essential,
        'availableCategories' => spending_perspective_available_categories(),
    ];
}

function spending_perspective_json(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    exit;
}

/** Handle only this session's spending and category selection. */
function spending_perspective_handle_request(string $method): never
{
    $userId = auth_user_id();
    if ($userId === null) {
        spending_perspective_json(['error' => 'Authentication required.'], 401);
    }
    if (!in_array($method, ['GET', 'PATCH'], true)) {
        header('Allow: GET, PATCH');
        spending_perspective_json(['error' => 'Method not allowed.'], 405);
    }

    $categories = null;
    if ($method === 'PATCH') {
        if (!auth_csrf_valid_request()) {
            spending_perspective_json(['error' => 'Invalid CSRF token.'], 403);
        }
        if (!preg_match('~^application/json(?:\s*;|$)~i', trim($_SERVER['CONTENT_TYPE'] ?? ''))) {
            spending_perspective_json(['error' => 'Content-Type must be application/json.'], 415);
        }

        try {
            $input = json_decode((string) file_get_contents('php://input'), false, 512, JSON_THROW_ON_ERROR);
            if (!$input instanceof stdClass) {
                throw new InvalidArgumentException('Request body must be a JSON object.');
            }
            if (array_keys(get_object_vars($input)) !== ['essentialCategories']) {
                throw new InvalidArgumentException('Request body must contain essentialCategories only.');
            }
            $categories = spending_perspective_normalize_categories($input->essentialCategories);
        } catch (JsonException $error) {
            spending_perspective_json(['error' => 'Request body must be a JSON object.'], 400);
        } catch (InvalidArgumentException $error) {
            spending_perspective_json(['error' => $error->getMessage()], 400);
        }
    }

    $connection = null;
    try {
        $connection = db();
        if ($method === 'PATCH') {
            $connection->beginTransaction();
            spending_perspective_save_preferences($connection, $userId, $categories);
        }
        $response = spending_perspective_summary($connection, $userId);
        if ($method === 'PATCH') {
            $connection->commit();
        }
        spending_perspective_json($response);
    } catch (Throwable $error) {
        if ($connection instanceof PDO && $connection->inTransaction()) {
            try {
                $connection->rollBack();
            } catch (Throwable $rollbackError) {
                error_log('Slushie spending perspective rollback error: ' . $rollbackError->getMessage());
            }
        }
        error_log('Slushie spending perspective error: ' . $error->getMessage());
        spending_perspective_json(['error' => 'Spending perspective is temporarily unavailable.'], 503);
    }
}
