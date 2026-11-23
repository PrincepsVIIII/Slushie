<?php
/**
 * Slushie - No-spend streak (user story #77, backend).
 *
 * GET api/no_spend_streak.php tells the logged-in user how many days in a row
 * they have gone without nonessential spending.
 *
 * Which purchases count as nonessential: every expense whose category is NOT
 * one of the user's essential categories. The essential list is the same one
 * the spending perspective feature uses (card #144,
 * spending_perspective_essential_categories()): the user's saved choice, or
 * Housing and bills, Groceries, Transport and Fuel by default. Income rows,
 * Payment/Credit rows (paying a card is not a purchase) and refunds (amount at
 * or below zero) never count, and neither do transactions dated after today.
 *
 * The streak is the number of days since the most recent nonessential
 * purchase, using today's date in America/New_York:
 *   last nonessential buy 3 days ago  -> 3
 *   last nonessential buy today       -> 0 (brokenToday = true)
 *   no nonessential buys at all       -> 0 (hasNonessential = false)
 *
 *   200 {"days": 3, "hasNonessential": true, "brokenToday": false,
 *        "lastNonessentialDate": "2026-11-10", "today": "2026-11-13",
 *        "recentNonessentialDates": ["2026-11-10"],
 *        "essentialCategories": ["Groceries", "Transport", "Housing and bills", "Fuel"]}
 *   401 {"error": "Not logged in."}
 *   405 {"error": "Method not allowed."}
 *   503 {"error": "Your streak is temporarily unavailable."}
 *
 * recentNonessentialDates lists the days in the last 7 (today included) that
 * had a nonessential purchase, oldest first, so the Overview card can mark them.
 * The user comes from the session only, and every query is a prepared
 * statement scoped to that user. Called by api/no_spend_streak.php.
 */

declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth/session.php';
require_once __DIR__ . '/spending_perspective.php';

const NO_SPEND_STREAK_TIMEZONE = 'America/New_York';
const NO_SPEND_STREAK_WEEK_DAYS = 7;

/** Today's date in the team's time zone. */
function no_spend_streak_today(): DateTimeImmutable
{
    return new DateTimeImmutable('today', new DateTimeZone(NO_SPEND_STREAK_TIMEZONE));
}

/**
 * The WHERE conditions (and their values) that pick out this user's
 * nonessential purchases dated from $from to $to.
 *
 * @return array{0: string, 1: array}
 */
function no_spend_streak_filter(int $userId, array $essential, string $from, string $to): array
{
    $sql = "user_id = ?
        AND transaction_date BETWEEN ? AND ?
        AND amount > 0
        AND LOWER(TRIM(category)) <> 'income'
        AND (bank_category IS NULL OR bank_category <> 'Payment/Credit')";
    $params = [$userId, $from, $to];

    if ($essential !== []) {
        $marks = implode(', ', array_fill(0, count($essential), '?'));
        $sql .= " AND LOWER(TRIM(category)) NOT IN ({$marks})";
        foreach ($essential as $category) {
            $params[] = strtolower(trim($category));
        }
    }
    return [$sql, $params];
}

/** The streak figures for one user (see the file comment for the shape). */
function no_spend_streak_summary(PDO $pdo, int $userId, ?DateTimeImmutable $today = null): array
{
    $today ??= no_spend_streak_today();
    $todayText = $today->format('Y-m-d');
    $essential = spending_perspective_essential_categories($pdo, $userId);

    [$where, $params] = no_spend_streak_filter($userId, $essential, '0001-01-01', $todayText);
    $stmt = $pdo->prepare("SELECT MAX(transaction_date) FROM transactions WHERE {$where}");
    $stmt->execute($params);
    $last = $stmt->fetchColumn();
    $last = ($last === false || $last === null) ? null : substr((string) $last, 0, 10);

    $weekStart = $today->modify('-' . (NO_SPEND_STREAK_WEEK_DAYS - 1) . ' days')->format('Y-m-d');
    [$where, $params] = no_spend_streak_filter($userId, $essential, $weekStart, $todayText);
    $stmt = $pdo->prepare("SELECT DISTINCT transaction_date FROM transactions WHERE {$where} ORDER BY transaction_date");
    $stmt->execute($params);
    $recent = array_map(static fn($date): string => substr((string) $date, 0, 10), $stmt->fetchAll(PDO::FETCH_COLUMN));

    $days = 0;
    if ($last !== null) {
        $lastDate = new DateTimeImmutable($last, new DateTimeZone(NO_SPEND_STREAK_TIMEZONE));
        $days = (int) $lastDate->diff($today)->days;
    }

    return [
        'days' => $days,
        'hasNonessential' => $last !== null,
        'brokenToday' => $last === $todayText,
        'lastNonessentialDate' => $last,
        'today' => $todayText,
        'recentNonessentialDates' => $recent,
        'essentialCategories' => $essential,
    ];
}

function no_spend_streak_json(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_SLASHES);
    exit;
}

function no_spend_streak_handle_request(): never
{
    $userId = auth_user_id();
    if ($userId === null) {
        no_spend_streak_json(['error' => 'Not logged in.'], 401);
    }

    try {
        no_spend_streak_json(no_spend_streak_summary(db(), $userId));
    } catch (Throwable $error) {
        // Never echo the driver message: it carries the database name and user.
        error_log('Slushie no-spend streak error: ' . $error->getMessage());
        no_spend_streak_json(['error' => 'Your streak is temporarily unavailable.'], 503);
    }
}
