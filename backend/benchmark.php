<?php
/**
 * Slushie - Peer spending benchmark (user story #52, task #325 backend).
 *
 * GET api/benchmark.php?username=... compares the logged-in user's spending
 * per category this month with what households in their income range
 * typically spend in a month.
 *
 * Where the typical amounts come from: U.S. Bureau of Labor Statistics,
 * Consumer Expenditure Surveys 2023, Table 1 "Income before taxes: Average
 * annual expenditures" (https://www.bls.gov/opub/reports/consumer-expenditures/2023/).
 * The income ranges below are the survey's own ranges, and each monthly
 * benchmark is the survey's annual average divided by 12, rounded to the cent.
 * Only Slushie categories with a matching survey row are compared:
 *   Groceries         <- Food at home
 *   Eating out        <- Food away from home
 *   Shopping          <- Apparel and services
 *   Entertainment     <- Entertainment
 *   Transport         <- Transportation
 *   Housing and bills <- Housing
 *   Health            <- Healthcare
 *
 * Spending uses the same rules as the other spending features: this calendar
 * month up to today (America/New_York), Income and Payment/Credit rows
 * skipped, signed amounts summed so refunds subtract, and only categories
 * whose total is above zero. Status per category:
 *   above  = more than 10% over the benchmark
 *   below  = more than 10% under the benchmark
 *   inline = within 10% either way
 *
 *   200 {"incomeRange": "50000-70000", "incomeRangeLabel": "$50,000 to $69,999",
 *        "currency": "USD", "month": "2026-11",
 *        "categories": [{"category": "Eating out", "spent": "5000.00", "benchmark": "239.75",
 *                        "displaySpent": "5000.00", "displayBenchmark": "239.75", "status": "above"}],
 *        "source": "U.S. Bureau of Labor Statistics, Consumer Expenditure Surveys 2023"}
 *   200 with "incomeRange": null and "categories": [] when no range is saved yet
 *   401 {"error": "Authentication required."}
 *   403 {"error": "Forbidden."}            (username is someone else)
 *   404 {"error": "User not found."}
 *   503 {"error": "Benchmark is temporarily unavailable."}
 *
 * spent and benchmark are in USD (the survey's currency); displaySpent and
 * displayBenchmark are converted to the user's display currency. Every query
 * is a prepared statement scoped to the logged-in user.
 */

declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth/session.php';
require_once __DIR__ . '/money.php';

const BENCHMARK_TIMEZONE = 'America/New_York';
const BENCHMARK_SOURCE = 'U.S. Bureau of Labor Statistics, Consumer Expenditure Surveys 2023';
/** How far from the benchmark still counts as "inline", as a fraction (0.10 = 10%). */
const BENCHMARK_INLINE_BAND = 0.10;

/** Survey rows used, in the order of the values in BENCHMARK_RANGES. */
const BENCHMARK_CATEGORIES = ['Groceries', 'Eating out', 'Shopping', 'Entertainment', 'Transport', 'Housing and bills', 'Health'];

/**
 * Income range key => [label, annual averages in USD for BENCHMARK_CATEGORIES].
 * Values copied from BLS CE 2023 Table 1 (Food at home, Food away from home,
 * Apparel and services, Entertainment, Transportation, Housing, Healthcare).
 */
const BENCHMARK_RANGES = [
    'under-15000'   => ['Under $15,000',           [4037, 1647, 1039, 1317,  4909, 12928,  2711]],
    '15000-30000'   => ['$15,000 to $29,999',      [3624, 1556,  929, 1513,  5031, 14787,  4248]],
    '30000-40000'   => ['$30,000 to $39,999',      [4430, 2235, 1204, 2510,  7759, 18348,  4449]],
    '40000-50000'   => ['$40,000 to $49,999',      [4769, 2533, 1226, 2110,  8261, 18936,  5130]],
    '50000-70000'   => ['$50,000 to $69,999',      [5536, 2877, 1339, 2309, 10437, 21164,  5479]],
    '70000-100000'  => ['$70,000 to $99,999',      [6080, 3624, 2111, 3167, 12634, 24424,  6028]],
    '100000-150000' => ['$100,000 to $149,999',    [7053, 4907, 2467, 3998, 16653, 28405,  7251]],
    '150000-200000' => ['$150,000 to $199,999',    [8622, 6643, 3014, 5879, 21137, 34505,  8061]],
    '200000-plus'   => ['$200,000 and more',       [9702, 8824, 4671, 9526, 28308, 51055, 10711]],
];

/** [{value, label}] for every income range, in order (the Settings dropdown uses this). */
function benchmark_income_ranges(): array
{
    $ranges = [];
    foreach (BENCHMARK_RANGES as $key => [$label]) {
        $ranges[] = ['value' => $key, 'label' => $label];
    }
    return $ranges;
}

function benchmark_valid_range(mixed $range): bool
{
    return is_string($range) && array_key_exists($range, BENCHMARK_RANGES);
}

/** Monthly benchmark per category for one range, in whole cents. */
function benchmark_monthly_cents(string $range): array
{
    $cents = [];
    foreach (BENCHMARK_RANGES[$range][1] as $i => $annual) {
        $cents[BENCHMARK_CATEGORIES[$i]] = (int) round($annual * 100 / 12);
    }
    return $cents;
}

/** "above", "below" or "inline" for amounts in cents. */
function benchmark_status(int $spentCents, int $benchmarkCents): string
{
    if ($spentCents > $benchmarkCents * (1 + BENCHMARK_INLINE_BAND)) {
        return 'above';
    }
    if ($spentCents < $benchmarkCents * (1 - BENCHMARK_INLINE_BAND)) {
        return 'below';
    }
    return 'inline';
}

/** Ensures users.income_range exists (NULL until the user picks a range in Settings). */
function benchmark_ensure_column(PDO $connection): void
{
    static $ensured = null;
    $ensured ??= new WeakMap();
    if (isset($ensured[$connection])) {
        return;
    }
    try {
        $stmt = $connection->prepare(
            "SELECT COLUMN_NAME FROM information_schema.COLUMNS " .
            "WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'income_range'"
        );
        $stmt->execute();
        if (!$stmt->fetch(PDO::FETCH_ASSOC)) {
            $connection->exec('ALTER TABLE users ADD COLUMN income_range VARCHAR(20) NULL DEFAULT NULL');
        }
        $ensured[$connection] = true;
    } catch (PDOException $error) {
        // 1060: duplicate column name (another request added it first)
        if ((int) ($error->errorInfo[1] ?? 0) === 1060) {
            $ensured[$connection] = true;
            return;
        }
        throw $error;
    }
}

/** The user's saved income range key, or null when none is saved. */
function benchmark_user_range(PDO $connection, int $userId): ?string
{
    benchmark_ensure_column($connection);
    $stmt = $connection->prepare('SELECT income_range FROM users WHERE id = ?');
    $stmt->execute([$userId]);
    $range = $stmt->fetchColumn();
    return benchmark_valid_range($range) ? $range : null;
}

/** Save a range the caller has already validated. */
function benchmark_save_range(PDO $connection, int $userId, string $range): void
{
    benchmark_ensure_column($connection);
    $stmt = $connection->prepare('UPDATE users SET income_range = ? WHERE id = ?');
    $stmt->execute([$range, $userId]);
}

/** A decimal string from the database -> whole cents. */
function benchmark_to_cents(string $amount): int
{
    return (int) str_replace('.', '', money_round($amount, 2));
}

function benchmark_cents_text(int $cents): string
{
    return number_format($cents / 100, 2, '.', '');
}

/** The comparison for one user (see the file comment for the shape). */
function benchmark_summary(PDO $connection, int $userId, ?DateTimeImmutable $today = null): array
{
    $today ??= new DateTimeImmutable('today', new DateTimeZone(BENCHMARK_TIMEZONE));
    $currency = money_user_currency($connection, $userId);
    $precision = money_currency($currency)['precision'];
    $range = benchmark_user_range($connection, $userId);

    $result = [
        'incomeRange' => $range,
        'incomeRangeLabel' => $range === null ? null : BENCHMARK_RANGES[$range][0],
        'currency' => $currency,
        'month' => $today->format('Y-m'),
        'categories' => [],
        'source' => BENCHMARK_SOURCE,
    ];
    if ($range === null) {
        return $result;
    }

    $benchmarks = benchmark_monthly_cents($range);
    $marks = implode(', ', array_fill(0, count(BENCHMARK_CATEGORIES), '?'));
    $usd = money_sql_sum('amount', 'currency', 'USD');
    $display = money_sql_sum('amount', 'currency', $currency);
    $stmt = $connection->prepare(
        "SELECT category, {$usd} AS spent, {$display} AS display_spent
           FROM transactions
          WHERE user_id = ?
            AND transaction_date BETWEEN ? AND ?
            AND (bank_category IS NULL OR bank_category <> 'Payment/Credit')
            AND LOWER(TRIM(category)) <> 'income'
            AND category IN ({$marks})
          GROUP BY category"
    );
    $stmt->execute([$userId, $today->format('Y-m-01'), $today->format('Y-m-d'), ...BENCHMARK_CATEGORIES]);

    $rows = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        // A failed currency conversion must not silently become zero.
        if ($row['spent'] === null || $row['display_spent'] === null) {
            throw new RuntimeException('Could not convert amounts to the selected currency.');
        }
        $spentCents = benchmark_to_cents((string) $row['spent']);
        if ($spentCents <= 0) {
            continue;
        }
        $benchmarkCents = $benchmarks[$row['category']];
        $displayBenchmark = $currency === 'USD'
            ? benchmark_cents_text($benchmarkCents)
            : money_round(money_convert($connection, benchmark_cents_text($benchmarkCents), 'USD', $currency), $precision);
        $rows[] = [
            'category' => (string) $row['category'],
            'spent' => benchmark_cents_text($spentCents),
            'benchmark' => benchmark_cents_text($benchmarkCents),
            'displaySpent' => money_round((string) $row['display_spent'], $precision),
            'displayBenchmark' => $displayBenchmark,
            'status' => benchmark_status($spentCents, $benchmarkCents),
            '_sort' => $spentCents,
        ];
    }

    // Biggest spending first; ties go to the category name A to Z.
    usort($rows, static fn(array $a, array $b): int => [$b['_sort'], $a['category']] <=> [$a['_sort'], $b['category']]);
    foreach ($rows as &$row) {
        unset($row['_sort']);
    }
    unset($row);
    $result['categories'] = $rows;
    return $result;
}

function benchmark_json(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function benchmark_handle_request(): never
{
    $userId = auth_user_id();
    if ($userId === null) {
        benchmark_json(['error' => 'Authentication required.'], 401);
    }

    try {
        $connection = db();
        // The username in the URL is optional; when given it must be the logged-in user.
        $urlUser = isset($_GET['username']) ? trim((string) $_GET['username']) : '';
        if ($urlUser !== '') {
            $stmt = $connection->prepare('SELECT id FROM users WHERE LOWER(TRIM(username)) = ?');
            $stmt->execute([strtolower($urlUser)]);
            $targetId = $stmt->fetchColumn();
            if ($targetId === false) {
                benchmark_json(['error' => 'User not found.'], 404);
            }
            if ((int) $targetId !== $userId) {
                benchmark_json(['error' => 'Forbidden.'], 403);
            }
        }
        benchmark_json(benchmark_summary($connection, $userId));
    } catch (Throwable $error) {
        // Never echo the driver message: it carries the database name and user.
        error_log('Slushie benchmark error: ' . $error->getMessage());
        benchmark_json(['error' => 'Benchmark is temporarily unavailable.'], 503);
    }
}
