<?php
/**
 * Slushie - Rent budget recommendation (Card #318, backend; user story #74).
 *
 * GET api/rent_budget.php recommends how much the logged-in user can spend on
 * rent each month. Every input is a monthly amount in the user's display
 * currency, worked out over the last 3 full calendar months in
 * America/New_York (the current month is left out):
 *   I = income: the user's Income-category transactions / 3
 *   E = other essentials: spending in the user's essential categories
 *       (backend/spending_perspective.php) except "Housing and bills", since
 *       rent is what is being budgeted, / 3. Spending follows the rest of the
 *       app: Income and Payment/Credit rows never count, refunds subtract.
 *   G = saving goals: monthlyContribution of every goal that is not completed
 *   high-interest debt: a creditCard, loan or informalLoan account with a
 *       balance above 0 and an interest rate of at least 6.00%
 *
 * Rules, in integer cents (halves round up):
 *   I <= 0           -> status "need_income"
 *   E > I / 2        -> rule "over_budget", amount 0.00
 *   otherwise the smallest of 30% of I ("thirty_percent"), I / 2 - E
 *   ("fifty_percent") and, only when G > 0, I - E - G ("goals"); ties prefer
 *   that order. The amount never goes below 0.00. When the status is "ok" and
 *   the user has high-interest debt, debtNote asks them to aim lower.
 *
 *   200 {"status":"ok","rule":"thirty_percent","amount":"900.00","explanation":"...","debtNote":null}
 *   401 {"error":"Authentication required."}
 *   500 {"error":"Your rent budget is unavailable right now."}
 *
 * The user is taken from the session only, and every query is a prepared
 * statement scoped to that user. Called by api/rent_budget.php (GET only).
 */

declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth/session.php';
require_once __DIR__ . '/money.php';
require_once __DIR__ . '/goals.php';
require_once __DIR__ . '/spending_perspective.php';

const RENT_BUDGET_TIMEZONE = 'America/New_York';
const RENT_BUDGET_WINDOW_MONTHS = 3;
/** Rent is what is being budgeted, so this essential category is left out of E. */
const RENT_BUDGET_HOUSING_CATEGORY = 'Housing and bills';
const RENT_BUDGET_DEBT_TYPES = ['creditCard', 'loan', 'informalLoan'];
const RENT_BUDGET_HIGH_INTEREST = '6.00';
const RENT_BUDGET_DEBT_NOTE = 'You have high-interest debt, so aim below this to pay it off faster.';
const RENT_BUDGET_ERROR = 'Your rent budget is unavailable right now.';

/** First and last day of the last 3 full calendar months, in America/New_York. */
function rent_budget_window(?DateTimeImmutable $today = null): array
{
    $today ??= new DateTimeImmutable('today', new DateTimeZone(RENT_BUDGET_TIMEZONE));
    $thisMonth = $today->modify('first day of this month');
    return [
        $thisMonth->modify('-' . RENT_BUDGET_WINDOW_MONTHS . ' months'),
        $thisMonth->modify('-1 day'),
    ];
}

/** Signed integer cents from a decimal string, halves away from zero: "84.005" -> 8401. */
function rent_budget_cents(string $amount): int
{
    $rounded = money_round($amount, 2);
    $negative = str_starts_with($rounded, '-');
    [$whole, $fraction] = explode('.', ltrim($rounded, '-'));
    $cents = ((int) $whole) * 100 + (int) $fraction;
    return $negative ? -$cents : $cents;
}

/** $numerator / $denominator in whole cents, halves away from zero ($denominator > 0). */
function rent_budget_divide(int $numerator, int $denominator): int
{
    $quotient = intdiv(2 * abs($numerator) + $denominator, 2 * $denominator);
    return $numerator < 0 ? -$quotient : $quotient;
}

/** Cents as "900.00": two decimals, no thousands separator (the "amount" field). */
function rent_budget_amount(int $cents): string
{
    $abs = abs($cents);
    return ($cents < 0 ? '-' : '') . sprintf('%d.%02d', intdiv($abs, 100), $abs % 100);
}

/** Cents as "$3,000.00" for the explanation sentences. */
function rent_budget_dollars(int $cents): string
{
    $abs = abs($cents);
    return ($cents < 0 ? '-' : '') . '$' . number_format(intdiv($abs, 100)) . sprintf('.%02d', $abs % 100);
}

/**
 * Total of the user's transactions from $start to $end (inclusive) in $currency,
 * as cents. $filter is a fixed SQL condition; $params fill its placeholders.
 */
function rent_budget_total(PDO $pdo, int $userId, string $currency, DateTimeImmutable $start, DateTimeImmutable $end, string $filter, array $params = []): int
{
    $sum = money_sql_sum('amount', 'currency', $currency);
    $query = $pdo->prepare(
        "SELECT COUNT(*) AS rows_found, {$sum} AS total
         FROM transactions
         WHERE user_id = ? AND transaction_date BETWEEN ? AND ? AND {$filter}"
    );
    $query->execute([$userId, $start->format('Y-m-d'), $end->format('Y-m-d'), ...$params]);
    $row = $query->fetch(PDO::FETCH_ASSOC);

    if (!is_array($row) || (int) $row['rows_found'] === 0) {
        return 0;
    }
    // A failed currency conversion must not silently become zero.
    if ($row['total'] === null) {
        throw new RuntimeException('Could not convert amounts to the selected currency.');
    }
    return rent_budget_cents((string) $row['total']);
}

/** Monthly income I in cents: Income-category transactions over the window / 3. */
function rent_budget_income(PDO $pdo, int $userId, string $currency, DateTimeImmutable $start, DateTimeImmutable $end): int
{
    $total = rent_budget_total($pdo, $userId, $currency, $start, $end, "category = 'Income'");
    return rent_budget_divide($total, RENT_BUDGET_WINDOW_MONTHS);
}

/** Monthly other essentials E in cents: essential categories except housing, over the window / 3. */
function rent_budget_other_essentials(PDO $pdo, int $userId, string $currency, DateTimeImmutable $start, DateTimeImmutable $end): int
{
    $categories = array_values(array_filter(
        spending_perspective_essential_categories($pdo, $userId),
        static fn (string $category): bool => $category !== RENT_BUDGET_HOUSING_CATEGORY
    ));
    if ($categories === []) {
        return 0;
    }
    $marks = implode(', ', array_fill(0, count($categories), '?'));
    $total = rent_budget_total(
        $pdo,
        $userId,
        $currency,
        $start,
        $end,
        "category IN ({$marks})
           AND LOWER(TRIM(category)) <> 'income'
           AND (bank_category IS NULL OR bank_category <> 'Payment/Credit')",
        $categories
    );
    return rent_budget_divide($total, RENT_BUDGET_WINDOW_MONTHS);
}

/** Monthly saving goals G in cents: monthly contributions of goals that are not completed. */
function rent_budget_goals(PDO $pdo, int $userId): int
{
    $total = 0;
    foreach (goals_fetch_all($pdo, $userId) as $goal) {
        if ($goal['isCompleted'] || $goal['displayMonthlyContribution'] === null) {
            continue;
        }
        $total += rent_budget_cents((string) $goal['displayMonthlyContribution']);
    }
    return $total;
}

/** True when the user owes a balance on a credit card or loan at 6.00% interest or more. */
function rent_budget_has_high_interest_debt(PDO $pdo, int $userId): bool
{
    $marks = implode(', ', array_fill(0, count(RENT_BUDGET_DEBT_TYPES), '?'));
    $query = $pdo->prepare(
        "SELECT 1 FROM accounts
         WHERE user_id = ? AND type IN ({$marks}) AND balance > 0 AND interest_rate >= ?
         LIMIT 1"
    );
    $query->execute([$userId, ...RENT_BUDGET_DEBT_TYPES, RENT_BUDGET_HIGH_INTEREST]);
    return $query->fetchColumn() !== false;
}

/**
 * The recommendation from monthly income, other essentials and saving goals
 * (all in cents) and whether the user has high-interest debt.
 */
function rent_budget_recommend(int $income, int $essentials, int $goals, bool $highInterestDebt): array
{
    if ($income <= 0) {
        return [
            'status' => 'need_income',
            'rule' => null,
            'amount' => null,
            'explanation' => 'Add your income to see your rent budget.',
            'debtNote' => null,
        ];
    }

    $i = rent_budget_dollars($income);
    $e = rent_budget_dollars($essentials);

    // E > I / 2, compared exactly without rounding.
    if (2 * $essentials > $income) {
        $rule = 'over_budget';
        $amount = 0;
        $explanation = "Your other essentials ({$e}) already use more than half of your {$i} monthly income, so there is no room for rent in your budget right now.";
    } else {
        // In tie-break order: a later rule only wins when it is strictly smaller.
        $candidates = [
            'thirty_percent' => rent_budget_divide($income * 30, 100),
            'fifty_percent' => rent_budget_divide($income, 2) - $essentials,
        ];
        if ($goals > 0) {
            $candidates['goals'] = $income - $essentials - $goals;
        }
        $rule = 'thirty_percent';
        foreach ($candidates as $name => $cents) {
            if ($cents < $candidates[$rule]) {
                $rule = $name;
            }
        }
        $amount = max(0, $candidates[$rule]);
        $explanation = match ($rule) {
            'thirty_percent' => "This is 30% of your {$i} monthly income, the most experts recommend spending on housing.",
            'fifty_percent' => "This keeps your rent plus your other essentials ({$e}) at half of your {$i} monthly income.",
            'goals' => "This leaves room for your other essentials ({$e}) and " . rent_budget_dollars($goals) . ' a month toward your saving goals.',
        };
    }

    return [
        'status' => 'ok',
        'rule' => $rule,
        'amount' => rent_budget_amount($amount),
        'explanation' => $explanation,
        'debtNote' => $highInterestDebt ? RENT_BUDGET_DEBT_NOTE : null,
    ];
}

/** Response body for one user, using today's date in America/New_York unless $today is given. */
function rent_budget_build(PDO $pdo, int $userId, ?DateTimeImmutable $today = null): array
{
    $currency = money_user_currency($pdo, $userId);
    [$start, $end] = rent_budget_window($today);
    return rent_budget_recommend(
        rent_budget_income($pdo, $userId, $currency, $start, $end),
        rent_budget_other_essentials($pdo, $userId, $currency, $start, $end),
        rent_budget_goals($pdo, $userId),
        rent_budget_has_high_interest_debt($pdo, $userId)
    );
}

/**
 * Handle one GET request: emit the rent budget JSON, a 401 when not logged in,
 * or a generic 500. Always sets Content-Type and Cache-Control.
 */
function rent_budget_handle_request(): void
{
    // Identity comes from the session only. No user id is read from the URL.
    $userId = auth_user_id();

    // Set after the session starts, because session_start() sends its own
    // Cache-Control header that would otherwise replace this one.
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');

    if ($userId === null) {
        http_response_code(401);
        echo json_encode(['error' => 'Authentication required.']);
        return;
    }

    try {
        $out = rent_budget_build(db(), $userId);
    } catch (Throwable $ex) {
        // Never leak the driver message; it carries the database name/user.
        error_log('Slushie rent budget error: ' . $ex->getMessage());
        http_response_code(500);
        echo json_encode(['error' => RENT_BUDGET_ERROR]);
        return;
    }

    echo json_encode($out, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
}
