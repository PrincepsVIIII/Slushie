<?php
declare(strict_types=1);

/**
 * Slushie - Category trends API (card #267, blocks user story #61).
 *
 * GET api/category_trends.php returns, for the logged-in user, each spending
 * category's total this calendar month and last calendar month, plus the
 * month-over-month change, for the Spending Analytics page (card #227).
 *   change_percent = round((this_month - last_month) / last_month * 100),
 *                    or null when last month was $0 (nothing to compare to)
 *   direction      = "up", "down", "same", or "new" (no spending last month)
 * Income and card payments ('Payment/Credit') are not spending, so they are
 * left out, matching how budgets.php counts spending. Every query is a
 * prepared statement scoped to the logged-in user.
 */

require_once __DIR__ . '/auth/session.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/money.php';

function category_trends_json(mixed $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
    exit;
}

/** First day of last month, first day of this month, and first day of next month. */
function category_trends_months(?DateTimeImmutable $today = null): array
{
    $today ??= new DateTimeImmutable('today', new DateTimeZone('America/New_York'));
    $thisMonth = $today->modify('first day of this month');
    return [$thisMonth->modify('-1 month'), $thisMonth, $thisMonth->modify('+1 month')];
}

/** Whole-number percent change, or null when there was nothing last month. */
function category_trends_percent(float $thisMonth, float $lastMonth): ?int
{
    if ($lastMonth <= 0) {
        return null;
    }
    return (int) round(($thisMonth - $lastMonth) / $lastMonth * 100);
}

/** "up", "down", "same", or "new" (spending this month but none last month). */
function category_trends_direction(float $thisMonth, float $lastMonth): string
{
    if ($lastMonth <= 0) {
        return 'new';
    }
    if ($thisMonth > $lastMonth) {
        return 'up';
    }
    return $thisMonth < $lastMonth ? 'down' : 'same';
}

/** One entry per category with spending last month or this month, A to Z. */
function category_trends_list(PDO $connection, int $userId, DateTimeImmutable $lastStart, DateTimeImmutable $thisStart, DateTimeImmutable $nextStart): array
{
    $currency = money_user_currency($connection, $userId);
    $precision = money_currency($currency)['precision'];
    $sum = money_sql_sum('amount', 'currency', $currency);

    $query = $connection->prepare(
        "SELECT category,
                CASE WHEN transaction_date >= ? THEN 'this' ELSE 'last' END AS period,
                {$sum} AS total
         FROM transactions
         WHERE user_id = ?
           AND transaction_date >= ? AND transaction_date < ?
           AND category <> 'Income'
           AND (bank_category IS NULL OR bank_category <> 'Payment/Credit')
         GROUP BY category, period
         ORDER BY category"
    );
    $query->execute([
        $thisStart->format('Y-m-d'), $userId,
        $lastStart->format('Y-m-d'), $nextStart->format('Y-m-d'),
    ]);

    $totals = [];
    foreach ($query->fetchAll() as $row) {
        // A failed currency conversion must not silently become zero.
        if ($row['total'] === null) {
            throw new RuntimeException('Could not convert amounts to the selected currency.');
        }
        $category = (string) $row['category'];
        $totals[$category] ??= ['this' => 0.0, 'last' => 0.0];
        $totals[$category][$row['period']] = (float) money_round((string) $row['total'], $precision);
    }

    $entries = [];
    foreach ($totals as $category => $t) {
        $entries[] = [
            'category' => $category,
            'this_month' => $t['this'],
            'last_month' => $t['last'],
            'change_percent' => category_trends_percent($t['this'], $t['last']),
            'direction' => category_trends_direction($t['this'], $t['last']),
        ];
    }
    return $entries;
}

function category_trends_handle_request(string $method): void
{
    if ($method !== 'GET') {
        header('Allow: GET');
        category_trends_json(['error' => 'Method not allowed.'], 405);
    }

    $userId = auth_user_id();
    if ($userId === null) {
        category_trends_json(['error' => 'Authentication required.'], 401);
    }

    try {
        $connection = db();
        [$lastStart, $thisStart, $nextStart] = category_trends_months();
        category_trends_json([
            'month' => $thisStart->format('Y-m'),
            'currency' => money_user_currency($connection, $userId),
            'categories' => category_trends_list($connection, $userId, $lastStart, $thisStart, $nextStart),
        ]);
    } catch (Throwable $error) {
        error_log('Slushie category trends error: ' . $error->getMessage());
        category_trends_json(['error' => 'Spending trends are temporarily unavailable.'], 500);
    }
}
