<?php
declare(strict_types=1);

require_once __DIR__ . '/auth/session.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/money.php';

function income_json(mixed $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
    exit;
}

function income_date(mixed $value): DateTimeImmutable
{
    if (!is_string($value)
        || !preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/D', $value, $parts)
        || (int) $parts[1] < 1000
        || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
        throw new InvalidArgumentException('Invalid date.');
    }

    return new DateTimeImmutable($value, new DateTimeZone('America/New_York'));
}

/** Default to the current month through today and the two preceding months. */
function income_range(array $query, ?DateTimeImmutable $today = null): array
{
    if (!array_key_exists('start', $query) && !array_key_exists('end', $query)) {
        $today ??= new DateTimeImmutable('today', new DateTimeZone('America/New_York'));
        return [$today->modify('first day of this month')->modify('-2 months'), $today];
    }

    $start = income_date($query['start'] ?? null);
    $end = income_date($query['end'] ?? null);
    if ($start > $end) {
        throw new InvalidArgumentException('Invalid date range.');
    }

    return [$start, $end];
}

function income_monthly_totals(PDO $connection, int $userId, DateTimeImmutable $start, DateTimeImmutable $end): array
{
    $currency = money_user_currency($connection, $userId);
    $precision = money_currency($currency)['precision'];
    $sum = money_sql_sum('amount', 'currency', $currency);
    $query = $connection->prepare(
        "SELECT DATE_FORMAT(transaction_date, '%Y-%m') AS month, {$sum} AS income
         FROM transactions
         WHERE user_id = ? AND category = 'Income'
           AND transaction_date BETWEEN ? AND ?
         GROUP BY month
         ORDER BY month"
    );
    $query->execute([$userId, $start->format('Y-m-d'), $end->format('Y-m-d')]);

    $totals = [];
    foreach ($query->fetchAll() as $row) {
        // A failed currency conversion must not silently become zero income.
        if ($row['income'] === null) {
            throw new RuntimeException('Could not convert income to the selected currency.');
        }
        $totals[$row['month']] = (float) money_round((string) $row['income'], $precision);
    }

    $months = [];
    for ($month = $start->modify('first day of this month'); $month <= $end; $month = $month->modify('+1 month')) {
        $key = $month->format('Y-m');
        $months[] = [
            'month' => $key,
            'income' => $totals[$key] ?? 0.0,
            'currency' => $currency,
        ];
    }

    return $months;
}

function income_handle_request(string $method): void
{
    if ($method !== 'GET') {
        header('Allow: GET');
        income_json(['error' => 'Method not allowed.'], 405);
    }

    $userId = auth_user_id();
    if ($userId === null) {
        income_json(['error' => 'Authentication required.'], 401);
    }

    try {
        [$start, $end] = income_range($_GET);
    } catch (InvalidArgumentException $error) {
        income_json(['error' => $error->getMessage()], 400);
    }

    try {
        income_json(income_monthly_totals(db(), $userId, $start, $end));
    } catch (Throwable $error) {
        error_log('Slushie income error: ' . $error->getMessage());
        income_json(['error' => 'Income is temporarily unavailable.'], 500);
    }
}
