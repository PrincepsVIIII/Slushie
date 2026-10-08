<?php
/**
 * Slushie - Transaction search (Card #203, backend, story #18).
 *
 * Search the logged-in user's transactions by a free-text query that matches
 * the merchant, description, category, or the amount (as text). The user is
 * taken from the session only, never from the request, and every query is a
 * prepared statement scoped to that user, so one account can never search
 * another's transactions.
 *
 * Called by api/transaction_search.php (GET only). No routing: aptitude serves
 * the file directly.
 */

declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth/session.php';

// Longest search text we will act on. Anything past this is truncated, so a
// giant query can never bloat the LIKE or the plan.
const TRANSACTION_SEARCH_MAX_LEN = 100;

// Most rows we ever return in one response.
const TRANSACTION_SEARCH_LIMIT = 200;

/**
 * Prefix %, _ and the escape char itself with a backslash so the user's text
 * is matched literally by LIKE (a typed "50%" means the characters 5-0-%, not
 * "starts with 50"). Backslash must be doubled first, before % and _.
 */
function transaction_search_escape_like(string $text): string
{
    return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $text);
}

/**
 * Handle one GET request: emit a JSON array of matching transactions, or a 401
 * when not logged in. Always sets Content-Type and Cache-Control.
 */
function transaction_search_handle_request(): void
{
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');

    // Identity comes from the session only. No user id is read from the URL.
    $userId = auth_user_id();
    if ($userId === null) {
        http_response_code(401);
        echo json_encode(['error' => 'Not logged in.']);
        return;
    }

    // Read, trim, and cap the search text. Missing or blank -> empty result.
    $search = trim((string) ($_GET['search'] ?? ''));
    if ($search === '') {
        echo json_encode([]);
        return;
    }
    if (strlen($search) > TRANSACTION_SEARCH_MAX_LEN) {
        $search = substr($search, 0, TRANSACTION_SEARCH_MAX_LEN);
    }

    $like = '%' . transaction_search_escape_like($search) . '%';

    // Match merchant / description / category / amount-as-text, case-insensitive
    // (the columns use a case-insensitive collation). The date is deliberately
    // not searched. Backslash is the LIKE escape, stated explicitly for clarity.
    $sql = <<<'SQL'
        SELECT id, merchant, amount, transaction_date, category
          FROM transactions
         WHERE user_id = ?
           AND (
                   merchant            LIKE ? ESCAPE '\\'
                OR description         LIKE ? ESCAPE '\\'
                OR category            LIKE ? ESCAPE '\\'
                OR CAST(amount AS CHAR) LIKE ? ESCAPE '\\'
               )
         ORDER BY transaction_date DESC, id DESC
        SQL;
    $sql .= ' LIMIT ' . TRANSACTION_SEARCH_LIMIT;

    try {
        $stmt = db()->prepare($sql);
        $stmt->execute([$userId, $like, $like, $like, $like]);
        $rows = $stmt->fetchAll();
    } catch (Throwable $ex) {
        // Never leak the driver message; it carries the database name/user.
        error_log('Slushie transaction_search error: ' . $ex->getMessage());
        http_response_code(500);
        echo json_encode(['error' => 'Could not run search.']);
        return;
    }

    // Shape each row exactly as the card pins. amount is a string with two
    // decimals and no thousands separator; date is the plain transaction date.
    $out = [];
    foreach ($rows as $r) {
        $out[] = [
            'id'       => (int) $r['id'],
            'merchant' => (string) $r['merchant'],
            'amount'   => number_format((float) $r['amount'], 2, '.', ''),
            'date'     => (string) $r['transaction_date'],
            'category' => (string) $r['category'],
        ];
    }

    echo json_encode($out);
}
