<?php
declare(strict_types=1);

/**
 * Slushie - Savings rate API (card #258, blocks user story #62).
 *
 * GET api/savings_rate.php returns this calendar month's income, expenses and
 * savings rate for the logged-in user, for the Budgets page (card #228).
 *   income   = this month's transactions in the 'Income' category
 *   expenses = this month's other transactions, minus card payments
 *              ('Payment/Credit'), matching how budgets.php counts spending
 *   savings_rate = round((income - expenses) / income * 100), or null when
 *              income is 0, so the page can ask the user to add income
 * Every query is a prepared statement scoped to the logged-in user.
 */

require_once __DIR__ . '/auth/session.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/money.php';

function savings_rate_json(mixed $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
    exit;
}

/** First and last day of the current calendar month, in the team's time zone. */
function savings_rate_month(?DateTimeImmutable $today = null): array
{
    $today ??= new DateTimeImmutable('today', new DateTimeZone('America/New_York'));
    return [$today->modify('first day of this month'), $today->modify('last day of this month')];
}

/** Total of this month's income ($isIncome = true) or expenses (false) in the user's currency. */
function savings_rate_total(PDO $connection, int $userId, bool $isIncome, DateTimeImmutable $start, DateTimeImmutable $end): float
{
    $currency = money_user_currency($connection, $userId);
    $precision = money_currency($currency)['precision'];
    $sum = money_sql_sum('amount', 'currency', $currency);
    $filter = $isIncome
        ? "category = 'Income'"
        : "LOWER(TRIM(category)) <> 'income' AND (bank_category IS NULL OR bank_category <> 'Payment/Credit')";

    $query = $connection->prepare(
        "SELECT COUNT(*) AS rows_found, {$sum} AS total
         FROM transactions
         WHERE user_id = ? AND transaction_date BETWEEN ? AND ? AND {$filter}"
    );
    $query->execute([$userId, $start->format('Y-m-d'), $end->format('Y-m-d')]);
    $row = $query->fetch();

    if ((int) $row['rows_found'] === 0) {
        return 0.0;
    }
    // A failed currency conversion must not silently become zero.
    if ($row['total'] === null) {
        throw new RuntimeException('Could not convert amounts to the selected currency.');
    }
    return (float) money_round((string) $row['total'], $precision);
}

/** Whole-number savings rate, or null when there is no income to divide by. */
function savings_rate_percent(float $income, float $expenses): ?int
{
    if ($income <= 0) {
        return null;
    }
    return (int) round(($income - $expenses) / $income * 100);
}

function savings_rate_handle_request(string $method): void
{
    if ($method !== 'GET') {
        header('Allow: GET');
        savings_rate_json(['error' => 'Method not allowed.'], 405);
    }

    $userId = auth_user_id();
    if ($userId === null) {
        savings_rate_json(['error' => 'Authentication required.'], 401);
    }

    try {
        $connection = db();
        [$start, $end] = savings_rate_month();
        $income = savings_rate_total($connection, $userId, true, $start, $end);
        $expenses = savings_rate_total($connection, $userId, false, $start, $end);

        savings_rate_json([
            'month' => $start->format('Y-m'),
            'income' => $income,
            'expenses' => $expenses,
            'savings_rate' => savings_rate_percent($income, $expenses),
            'currency' => money_user_currency($connection, $userId),
        ]);
    } catch (Throwable $error) {
        error_log('Slushie savings rate error: ' . $error->getMessage());
        savings_rate_json(['error' => 'Savings rate is temporarily unavailable.'], 500);
    }
}