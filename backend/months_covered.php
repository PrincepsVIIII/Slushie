<?php
declare(strict_types=1);

/**
 * Slushie - How many months savings will last (card #272).
 *
 * GET api/months_covered.php?username=... returns, for the logged-in user:
 *   savings           = total balance of the user's bank accounts (investments,
 *                       credit cards and other account types are left out)
 *   essential_monthly = average monthly spending on Housing and bills, Groceries
 *                       and Transport over the last 3 full calendar months
 *   months_covered    = savings / essential_monthly rounded to one decimal, or
 *                       null when essential_monthly is 0 so the page can ask the
 *                       user to add their essential expenses
 * Every query is a prepared statement scoped to the logged-in user.
 */

require_once __DIR__ . '/auth/session.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/money.php';

const MONTHSCOVERED_CATEGORIES = ['Housing and bills', 'Groceries', 'Transport'];
const MONTHSCOVERED_WINDOW_MONTHS = 3;

function monthscovered_json(mixed $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
    exit;
}

/** First and last day of the last 3 full calendar months, in the team's time zone. */
function monthscovered_window(?DateTimeImmutable $today = null): array
{
    $today ??= new DateTimeImmutable('today', new DateTimeZone('America/New_York'));
    $thisMonth = $today->modify('first day of this month');
    return [
        $thisMonth->modify('-' . MONTHSCOVERED_WINDOW_MONTHS . ' months'),
        $thisMonth->modify('-1 day'),
    ];
}

/** Total balance of the user's bank accounts, in cents. */
function monthscovered_savings_cents(PDO $pdo, int $userId): int
{
    $stmt = $pdo->prepare("SELECT COALESCE(SUM(ROUND(balance * 100)), 0) FROM accounts WHERE user_id = ? AND type = 'bank'");
    $stmt->execute([$userId]);
    return (int) round((float) $stmt->fetchColumn());
}

/** Average monthly essential spending over the window, in the user's currency. */
function monthscovered_essential_monthly(PDO $pdo, int $userId, DateTimeImmutable $start, DateTimeImmutable $end): float
{
    $currency = money_user_currency($pdo, $userId);
    $precision = money_currency($currency)['precision'];
    $sum = money_sql_sum('amount', 'currency', $currency);
    $marks = implode(', ', array_fill(0, count(MONTHSCOVERED_CATEGORIES), '?'));

    $stmt = $pdo->prepare(
        "SELECT COUNT(*) AS rows_found, {$sum} AS total
         FROM transactions
         WHERE user_id = ? AND transaction_date BETWEEN ? AND ? AND category IN ({$marks})"
    );
    $stmt->execute([$userId, $start->format('Y-m-d'), $end->format('Y-m-d'), ...MONTHSCOVERED_CATEGORIES]);
    $row = $stmt->fetch();

    if ((int) $row['rows_found'] === 0) {
        return 0.0;
    }
    // A failed currency conversion must not silently become zero.
    if ($row['total'] === null) {
        throw new RuntimeException('Could not convert amounts to the selected currency.');
    }
    return round((float) money_round((string) $row['total'], $precision) / MONTHSCOVERED_WINDOW_MONTHS, 2);
}

/** Months the savings cover, to one decimal, or null when there is no essential spending. */
function monthscovered_months(float $savings, float $essentialMonthly): ?float
{
    if ($essentialMonthly <= 0) {
        return null;
    }
    return round($savings / $essentialMonthly, 1);
}

function monthscovered_handle_request(string $method): void
{
    if ($method !== 'GET') {
        header('Allow: GET');
        monthscovered_json(['error' => 'Method not allowed.'], 405);
    }

    $authId = auth_user_id();
    if ($authId === null) {
        monthscovered_json(['error' => 'Authentication required.'], 401);
    }

    $urlUser = isset($_GET['username']) ? trim((string) $_GET['username']) : '';
    if ($urlUser === '') {
        monthscovered_json(['error' => 'Not found.'], 404);
    }

    try {
        $pdo = db();

        $stmt = $pdo->prepare('SELECT id FROM users WHERE LOWER(TRIM(username)) = ?');
        $stmt->execute([strtolower($urlUser)]);
        $targetId = $stmt->fetchColumn();
        if ($targetId === false) {
            monthscovered_json(['error' => 'User not found.'], 404);
        }
        if ((int) $targetId !== $authId) {
            monthscovered_json(['error' => 'Forbidden.'], 403);
        }

        [$start, $end] = monthscovered_window();
        $savings = monthscovered_savings_cents($pdo, $authId) / 100;
        $essential = monthscovered_essential_monthly($pdo, $authId, $start, $end);

        monthscovered_json([
            'savings' => round($savings, 2),
            'essential_monthly' => $essential,
            'months_covered' => monthscovered_months($savings, $essential),
        ]);
    } catch (Throwable $error) {
        error_log('Slushie months covered error: ' . $error->getMessage());
        monthscovered_json(['error' => 'Months covered is temporarily unavailable.'], 500);
    }
}
