<?php
declare(strict_types=1);

/**
 * Slushie - How many months savings will last (card #272).
 *
 * GET api/months_covered.php?username=... returns, for the logged-in user:
 *   savings           = total balance of the user's bank accounts (investments,
 *                       credit cards and other account types are left out)
 *   essential_monthly = average monthly spending on Housing and bills, Groceries,
 *                       Transport and Fuel over the last 3 full calendar months
 *   months_covered    = savings / essential_monthly rounded to one decimal, or
 *                       null when essential_monthly is 0 so the page can ask the
 *                       user to add their essential expenses
 *   score             = financial health score out of 100 (card #337): the rounded
 *                       average of the factors below that are not null, or null
 *                       when all three are null
 *   factors           = each factor's 0-100 score, or null when it has no data:
 *                       emergency_fund (months_covered, 6 months = 100),
 *                       savings_rate (this month's savings rate, 20% = 100) and
 *                       debt_load (100 - credit utilization, 0% used = 100)
 *   spending_stability = how steady spending was over the last 6 full calendar
 *                       months (spending counted as the savings rate counts
 *                       expenses): 100 - the coefficient of variation in percent,
 *                       kept within 0-100, or null with fewer than 3 months of
 *                       spending. It is shown on its own and is not in the score.
 *   improvements      = the factors that would raise the score most, most points
 *                       first: [{factor, points, tip}], where points is how much
 *                       the score would rise if that factor reached 100; [] when
 *                       there is nothing to improve
 * Every query is a prepared statement scoped to the logged-in user.
 */

require_once __DIR__ . '/auth/session.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/money.php';
require_once __DIR__ . '/savings_rate.php';
require_once __DIR__ . '/credit_utilization.php';

// #264: Fuel counts with Transport, so moving gas between the two does not change the answer
const MONTHSCOVERED_CATEGORIES = ['Housing and bills', 'Groceries', 'Transport', 'Fuel'];
const MONTHSCOVERED_WINDOW_MONTHS = 3;
const MONTHSCOVERED_GOAL_MONTHS = 6;   // a full emergency fund scores 100
const MONTHSCOVERED_GOAL_SAVINGS_RATE = 20;   // #337: a 20% savings rate scores 100
const MONTHSCOVERED_STABILITY_MONTHS = 6;   // #337: full months looked at for spending stability
const MONTHSCOVERED_STABILITY_MIN_MONTHS = 3;   // #337: months with spending needed for a stability figure
// #337: what to tell the user for each factor that can raise the score, in tie-break order
const MONTHSCOVERED_TIPS = [
    'emergency_fund' => 'Build your emergency fund to 6 months of essentials.',
    'savings_rate' => "Save at least 20% of this month's income.",
    'debt_load' => 'Pay down your credit card balances.',
];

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

/** Emergency fund factor: 0-100 (6 months covered = 100), or null with no months figure. */
function monthscovered_emergency_fund_score(?float $monthsCovered): ?int
{
    if ($monthsCovered === null) {
        return null;
    }
    return (int) round(min($monthsCovered / MONTHSCOVERED_GOAL_MONTHS, 1) * 100);
}

/** Savings rate factor: 0-100 (a 20% savings rate = 100, 0% or less = 0), or null with no income. */
function monthscovered_savings_rate_score(?int $savingsRate): ?int
{
    if ($savingsRate === null) {
        return null;
    }
    return (int) round(max(0, min($savingsRate / MONTHSCOVERED_GOAL_SAVINGS_RATE, 1)) * 100);
}

/** Debt load factor: 100 - credit utilization ("30.0" -> 70), kept within 0-100, or null with no limited card. */
function monthscovered_debt_load_score(?string $utilization): ?int
{
    if ($utilization === null) {
        return null;
    }
    return (int) round(max(0, min(100 - (float) $utilization, 100)));
}

/**
 * Overall financial health score: the weighted average of the factors that have a score.
 * Each factor is ['score' => 0-100|null, 'weight' => positive number]; a factor with a null
 * score is skipped so it neither helps nor hurts. Returns null when no factor has a score.
 * monthscovered_handle_request() passes three factors, each with weight 1: the emergency
 * fund (monthscovered_emergency_fund_score), this month's savings rate
 * (monthscovered_savings_rate_score) and the debt load (monthscovered_debt_load_score).
 * To add another factor, write a function that returns its 0-100 score and add it to that list.
 */
function monthscovered_score(array $factors): ?int
{
    $total = 0.0;
    $weights = 0.0;
    foreach ($factors as $factor) {
        if ($factor['score'] === null || $factor['weight'] <= 0) {
            continue;
        }
        $total += $factor['score'] * $factor['weight'];
        $weights += $factor['weight'];
    }
    return $weights > 0 ? (int) round($total / $weights) : null;
}

/**
 * Spending in each of the last 6 full calendar months (this month left out), newest first.
 * Each month is totalled with savings_rate_total(..., false, ...), so it counts spending
 * the same way the savings rate counts expenses (no income, no card payments).
 */
function monthscovered_monthly_spending(PDO $pdo, int $userId, ?DateTimeImmutable $today = null): array
{
    $today ??= new DateTimeImmutable('today', new DateTimeZone('America/New_York'));
    $thisMonth = $today->modify('first day of this month');
    $spending = [];
    for ($n = 1; $n <= MONTHSCOVERED_STABILITY_MONTHS; $n++) {
        $monthStart = $thisMonth->modify("-{$n} months");
        $monthEnd = $monthStart->modify('last day of this month');
        $spending[] = savings_rate_total($pdo, $userId, false, $monthStart, $monthEnd);
    }
    return $spending;
}

/**
 * Spending stability, 0-100: 100 - (population standard deviation / average * 100) of the
 * months with spending above 0, rounded and kept within 0-100. Steady spending scores 100.
 * Returns null when fewer than 3 months have spending.
 */
function monthscovered_spending_stability(array $monthlySpending): ?int
{
    $months = array_values(array_filter($monthlySpending, static fn(float $amount): bool => $amount > 0));
    $count = count($months);
    if ($count < MONTHSCOVERED_STABILITY_MIN_MONTHS) {
        return null;
    }
    $average = array_sum($months) / $count;
    $variance = array_sum(array_map(static fn(float $amount): float => ($amount - $average) ** 2, $months)) / $count;
    $variation = sqrt($variance) / $average * 100;
    return (int) round(max(0, min(100 - $variation, 100)));
}

/**
 * What will move the score most: for each factor that is not null and below 100, how many
 * points the score would rise if that factor reached 100, i.e. round((100 - factor) / the
 * number of factors that are not null). Factors worth 0 points are left out. Sorted most
 * points first; ties keep the order emergency_fund, savings_rate, debt_load.
 * Returns a list of ['factor' => name, 'points' => int, 'tip' => string], or [] when every
 * factor is null or already 100.
 */
function monthscovered_improvements(array $factors): array
{
    $scored = array_filter($factors, static fn(?int $score): bool => $score !== null);
    $improvements = [];
    foreach (MONTHSCOVERED_TIPS as $name => $tip) {
        $score = $scored[$name] ?? null;
        if ($score === null || $score >= 100) {
            continue;
        }
        $points = (int) round((100 - $score) / count($scored));
        if ($points > 0) {
            $improvements[] = ['factor' => $name, 'points' => $points, 'tip' => $tip, 'order' => count($improvements)];
        }
    }
    usort($improvements, static fn(array $a, array $b): int => [$b['points'], $a['order']] <=> [$a['points'], $b['order']]);
    return array_map(static fn(array $item): array => ['factor' => $item['factor'], 'points' => $item['points'], 'tip' => $item['tip']], $improvements);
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

        $months = monthscovered_months($savings, $essential);

        // #337: this calendar month's savings rate, worked out the same way as api/savings_rate.php
        [$monthStart, $monthEnd] = savings_rate_month();
        $income = savings_rate_total($pdo, $authId, true, $monthStart, $monthEnd);
        $expenses = savings_rate_total($pdo, $authId, false, $monthStart, $monthEnd);
        $savingsRate = savings_rate_percent($income, $expenses);

        // #337: credit utilization as api/credit_utilization.php reports it; the credit_limit
        // column may not exist yet on an older database, so make sure of it first
        accounts_ensure_table($pdo);
        $utilization = credit_utilization_summary(credit_utilization_cards($pdo, $authId))['utilization'];

        $factors = [
            'emergency_fund' => monthscovered_emergency_fund_score($months),
            'savings_rate' => monthscovered_savings_rate_score($savingsRate),
            'debt_load' => monthscovered_debt_load_score($utilization),
        ];

        monthscovered_json([
            'savings' => round($savings, 2),
            'essential_monthly' => $essential,
            'months_covered' => $months,
            'score' => monthscovered_score([
                ['score' => $factors['emergency_fund'], 'weight' => 1],
                ['score' => $factors['savings_rate'], 'weight' => 1],
                ['score' => $factors['debt_load'], 'weight' => 1],
            ]),
            'factors' => $factors,
            // #337: shown alongside the score; neither one changes it
            'spending_stability' => monthscovered_spending_stability(monthscovered_monthly_spending($pdo, $authId)),
            'improvements' => monthscovered_improvements($factors),
        ]);
    } catch (Throwable $error) {
        error_log('Slushie months covered error: ' . $error->getMessage());
        monthscovered_json(['error' => 'Months covered is temporarily unavailable.'], 500);
    }
}

/**
 * Seed the months covered test users (card #272) and the financial health score test
 * users (card #337). Transactions are dated relative to today so the last 3 full months
 * (6 for spending stability) and this month always line up. Account rows are [name, type, balance] or, for credit
 * cards, [name, type, balance, credit limit]. Each user's accounts and transactions are
 * cleared and re-created, so re-seeding is safe.
 */
function monthscovered_seed(PDO $pdo): void
{
    // The credit_limit column may not exist yet on an older database.
    accounts_ensure_table($pdo);

    $today = new DateTimeImmutable('today', new DateTimeZone('America/New_York'));
    $firstOfMonth = $today->modify('first day of this month');
    // Day 10 of the month that was $n months ago (0 = today).
    $date = static fn(int $n): string => $n === 0
        ? $today->format('Y-m-d')
        : $firstOfMonth->modify("-{$n} months")->format('Y-m-10');

    $users = [
        'runway75' => [
            'password' => 'Runway75Budget!',
            'accounts' => [['Everyday checking', 'bank', '4000.00'], ['High-yield savings', 'bank', '2000.00']],
            'transactions' => [
                [1, 'Rent', 'Housing and bills', '1800.00'],
                [2, 'Rent', 'Housing and bills', '1900.00'],
                [3, 'Rent', 'Housing and bills', '1925.00'],
            ],
        ],
        'mixdev75' => [
            'password' => 'Mixdev75Budget!',
            'accounts' => [['Everyday checking', 'bank', '3000.00'], ['Index fund', 'investment', '50000.00'], ['Travel card', 'creditCard', '1000.00']],
            'transactions' => [
                [1, 'Wegmans', 'Groceries', '1000.00'],
                [2, 'NFTA Metro', 'Transport', '1000.00'],
                [3, 'Rent', 'Housing and bills', '1000.00'],
                [1, 'Chipotle', 'Eating out', '500.00'],
                [2, 'Chipotle', 'Eating out', '500.00'],
                [3, 'Amazon', 'Other', '500.00'],
                [1, 'Paycheck', 'Income', '2000.00'],
                [2, 'Paycheck', 'Income', '2000.00'],
                [3, 'Paycheck', 'Income', '2000.00'],
            ],
        ],
        'broke75' => [
            'password' => 'Broke75Budget!',
            'accounts' => [],
            'transactions' => [
                [1, 'Rent', 'Housing and bills', '1000.00'],
                [2, 'Rent', 'Housing and bills', '1000.00'],
                [3, 'Rent', 'Housing and bills', '1000.00'],
            ],
        ],
        'nospend75' => [
            'password' => 'NoSpend75Budget!',
            'accounts' => [['Everyday checking', 'bank', '5000.00']],
            'transactions' => [],
        ],
        'window75' => [
            'password' => 'Window75Budget!',
            'accounts' => [['Everyday checking', 'bank', '3000.00']],
            'transactions' => [
                [0, 'Rent', 'Housing and bills', '9000.00'],
                [1, 'Rent', 'Housing and bills', '1000.00'],
                [2, 'Rent', 'Housing and bills', '1000.00'],
                [3, 'Rent', 'Housing and bills', '1000.00'],
                [4, 'Rent', 'Housing and bills', '9000.00'],
            ],
        ],
        // #337: financial health score users. Past months hold the rent; this month (0)
        // holds the income and other spending for the savings rate.
        'scoreCred' => [   // 3.0 months, 10% saved, 30.0% used: 50 / 50 / 70, score 57
            'password' => 'Slushie2026!',
            'accounts' => [['Everyday checking', 'bank', '6000.00'], ['Rewards card', 'creditCard', '300.00', '1000.00']],
            'transactions' => [
                [1, 'Rent', 'Housing and bills', '2000.00'],
                [2, 'Rent', 'Housing and bills', '2000.00'],
                [3, 'Rent', 'Housing and bills', '2000.00'],
                [0, 'Paycheck', 'Income', '4000.00'],
                [0, 'Best Buy', 'Shopping', '3600.00'],
            ],
        ],
        'scoreLowCred' => [   // 0.0 months, -20% saved, 150.0% used: 0 / 0 / 0, score 0
            'password' => 'Slushie2026!',
            'accounts' => [['Everyday checking', 'bank', '0.00'], ['Rewards card', 'creditCard', '1500.00', '1000.00']],
            'transactions' => [
                [1, 'Rent', 'Housing and bills', '1000.00'],
                [2, 'Rent', 'Housing and bills', '1000.00'],
                [3, 'Rent', 'Housing and bills', '1000.00'],
                [0, 'Paycheck', 'Income', '1000.00'],
                [0, 'Best Buy', 'Shopping', '1200.00'],
            ],
        ],
        'scoreHighCred' => [   // 12.0 months, 50% saved, 0.0% used: 100 / 100 / 100, score 100
            'password' => 'Slushie2026!',
            'accounts' => [['Everyday checking', 'bank', '12000.00'], ['Rewards card', 'creditCard', '0.00', '1000.00']],
            'transactions' => [
                [1, 'Rent', 'Housing and bills', '1000.00'],
                [2, 'Rent', 'Housing and bills', '1000.00'],
                [3, 'Rent', 'Housing and bills', '1000.00'],
                [0, 'Paycheck', 'Income', '2000.00'],
                [0, 'Best Buy', 'Shopping', '1000.00'],
            ],
        ],
        'scorePartCred' => [   // 3.0 months, no income, no cards: 50 / null / null, score 50
            'password' => 'Slushie2026!',
            'accounts' => [['Everyday checking', 'bank', '3000.00']],
            'transactions' => [
                [1, 'Rent', 'Housing and bills', '1000.00'],
                [2, 'Rent', 'Housing and bills', '1000.00'],
                [3, 'Rent', 'Housing and bills', '1000.00'],
            ],
        ],
        'scoreNewCred' => [   // nothing to score: everything null
            'password' => 'Slushie2026!',
            'accounts' => [],
            'transactions' => [],
        ],
        'bumpyCred' => [   // uneven spending: 1000 / 3000 each month for 6 months, stability 50
            'password' => 'Slushie2026!',
            'accounts' => [],
            'transactions' => [
                [1, 'Best Buy', 'Shopping', '1000.00'],
                [2, 'Best Buy', 'Shopping', '3000.00'],
                [3, 'Best Buy', 'Shopping', '1000.00'],
                [4, 'Best Buy', 'Shopping', '3000.00'],
                [5, 'Best Buy', 'Shopping', '1000.00'],
                [6, 'Best Buy', 'Shopping', '3000.00'],
            ],
        ],
        'healthdev' => [   // user story #105 on cattle: score 57, room to raise every factor
            'password' => 'Slushie2026!',
            'accounts' => [['Everyday checking', 'bank', '6000.00'], ['Rewards card', 'creditCard', '600.00', '2000.00']],
            'transactions' => [
                [1, 'Rent', 'Housing and bills', '2000.00'],
                [2, 'Rent', 'Housing and bills', '2000.00'],
                [3, 'Rent', 'Housing and bills', '2000.00'],
                [0, 'Paycheck', 'Income', '4000.00'],
                [0, 'Best Buy', 'Shopping', '3600.00'],
            ],
        ],
    ];

    $find = $pdo->prepare('SELECT id FROM users WHERE username = ?');
    $addAccount = $pdo->prepare('INSERT INTO accounts (user_id, name, type, balance, credit_limit) VALUES (?, ?, ?, ?, ?)');
    $addTransaction = $pdo->prepare(
        "INSERT INTO transactions (user_id, transaction_date, merchant, category, amount, currency, source) VALUES (?, ?, ?, ?, ?, 'USD', 'manual')"
    );

    foreach ($users as $username => $fixture) {
        $hash = password_hash($fixture['password'], PASSWORD_BCRYPT);
        $find->execute([$username]);
        $userId = $find->fetchColumn();
        if ($userId === false) {
            $pdo->prepare("INSERT INTO users (username, password, currency) VALUES (?, ?, 'USD')")->execute([$username, $hash]);
            $userId = (int) $pdo->lastInsertId();
        } else {
            $userId = (int) $userId;
            $pdo->prepare("UPDATE users SET password = ?, currency = 'USD' WHERE id = ?")->execute([$hash, $userId]);
        }

        $pdo->prepare('DELETE FROM accounts WHERE user_id = ?')->execute([$userId]);
        $pdo->prepare('DELETE FROM transactions WHERE user_id = ?')->execute([$userId]);
        foreach ($fixture['accounts'] as $account) {
            [$name, $type, $balance, $creditLimit] = $account + [3 => null];
            $addAccount->execute([$userId, $name, $type, $balance, $creditLimit]);
        }
        foreach ($fixture['transactions'] as [$monthsAgo, $merchant, $category, $amount]) {
            $addTransaction->execute([$userId, $date($monthsAgo), $merchant, $category, $amount]);
        }
    }
}
