<?php
/**
 * Slushie - Roast my spending (Card #315, backend; user story #95).
 *
 * GET api/roast.php teases the logged-in user about one of their spending
 * categories from the last 30 days (today and the 29 days before it, using the
 * real current date in America/New_York).
 *
 * Which category: a category qualifies when its 30-day total is at least
 * ROAST_MIN_AMOUNT. The (at most) ROAST_ROTATION_SIZE biggest qualifying
 * categories are roasted in turn, one per request, biggest first, then back
 * to the start. The position is kept in the session ($_SESSION['roast_rotation'])
 * together with the user id and a fingerprint of the qualifying list, so the
 * rotation starts over at the biggest whenever that list (categories or
 * amounts) changes, and never carries over to another user. When no category
 * qualifies, the single biggest category is roasted.
 *
 * Spending uses the same rules as the My Budget page (backend/budgets.php):
 * Payment/Credit rows and Income rows are skipped, and signed amounts are
 * summed (refunds subtract). Like the other spending APIs (category_trends,
 * savings_rate), totals are converted into the user's display currency.
 *
 *   200 {"roast": "...", "category": "Eating out", "amount": "84.00", "currency": "USD"}
 *   200 {"roast": null, "message": "No recent spending to roast yet."}
 *   401 {"error": "Not logged in."}
 *
 * Categories are ranked by total, largest first; ties go to the category
 * name A to Z. Only categories with a total above zero count.
 * The user is taken from the session only, and every query is a prepared
 * statement scoped to that user. Called by api/roast.php (GET only).
 */

declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth/session.php';
require_once __DIR__ . '/money.php';

const ROAST_WINDOW_DAYS = 30;
const ROAST_TIMEZONE = 'America/New_York';
const ROAST_NOTHING_MESSAGE = 'No recent spending to roast yet.';
/** A category needs at least this much recent spending (display currency) to join the rotation. */
const ROAST_MIN_AMOUNT = '50.00';
/** How many of the biggest qualifying categories take turns. */
const ROAST_ROTATION_SIZE = 3;
const ROAST_SESSION_KEY = 'roast_rotation';

/**
 * Roast templates. {category} and {amount} are always filled in; every
 * template must contain both. Keep them friendly: tease the spending, never
 * the person.
 */
const ROAST_TEMPLATES = [
    'eating out' => [
        'You spent {amount} on {category} lately. Your kitchen called, it misses you.',
        '{amount} on {category}? At this point the delivery driver knows your middle name.',
        'Your stove is collecting dust while {category} collected {amount} from you.',
    ],
    'groceries' => [
        '{amount} on {category}. Either you are feeding a small army or those snacks are very fancy.',
        'You dropped {amount} on {category}. Hopefully some of it was vegetables.',
        '{category} took {amount} from you. That fridge had better be the best stocked on the block.',
    ],
    'shopping' => [
        '{amount} on {category}? Your closet is going to need its own zip code.',
        'You spent {amount} on {category}. The "Add to cart" button is getting a serious workout.',
        '{category} cost you {amount}. Your packages have their own spot on the porch now.',
    ],
    'entertainment' => [
        '{amount} on {category}. You are having the most fun your wallet has ever paid for.',
        'You spent {amount} on {category}. Your bank account would like a turn at having fun too.',
        '{category} took {amount}. Hope the show was worth more than the popcorn.',
    ],
    'coffee' => [
        '{amount} on {category}? You are basically a part-time investor in the coffee shop.',
        'You spent {amount} on {category}. Your blood type is now officially oat milk latte.',
        '{category} cost you {amount}. The barista starts your order when you walk in, right?',
    ],
    'transport' => [
        '{amount} on {category}. Your feet are wondering if they did something wrong.',
        'You spent {amount} on {category}. At this rate a bike would pay for itself by Friday.',
        '{category} took {amount} from you. You are going places, and so is your money.',
    ],
    'subscriptions' => [
        '{amount} on {category}. Do you remember signing up for all of them?',
        'You spent {amount} on {category}. Somewhere a free trial is laughing at you.',
        '{category} took {amount}. That is a lot of monthly "just a few dollars."',
    ],
    'streaming' => [
        '{amount} on {category}? You have more shows queued up than hours in the week.',
        'You spent {amount} on {category}. Are you still watching? Your wallet is.',
        '{category} cost you {amount}. Your couch has a permanent you-shaped dent now.',
    ],
    'default' => [
        'Your biggest spending lately was {category} at {amount}. Your wallet has some questions.',
        '{amount} on {category}? Bold move. Your savings account felt that one.',
        'You spent {amount} on {category}. Your money left the chat faster than you did.',
    ],
];

/** Today in America/New_York, or the X-Current-Date header (YYYY-MM-DD, a real date) when testing. */
function roast_today(): DateTimeImmutable
{
    $zone = new DateTimeZone(ROAST_TIMEZONE);
    $override = $_SERVER['HTTP_X_CURRENT_DATE'] ?? null;
    if (is_string($override)) {
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', trim($override), $zone);
        if ($parsed !== false && $parsed->format('Y-m-d') === trim($override)) {
            return $parsed;
        }
    }
    return new DateTimeImmutable('today', $zone);
}

/** Signed integer cents from a decimal string, e.g. "84.00" -> 8400, "-5.50" -> -550. */
function roast_cents(string $amount): int
{
    $rounded = money_round($amount, 2);
    $negative = str_starts_with($rounded, '-');
    [$whole, $fraction] = explode('.', ltrim($rounded, '-'));
    $cents = ((int) $whole) * 100 + (int) $fraction;
    return $negative ? -$cents : $cents;
}

/** Format integer cents as "84.00": two decimals, no thousands separator. */
function roast_money(int $cents): string
{
    $abs = abs($cents);
    return ($cents < 0 ? '-' : '') . sprintf('%d.%02d', intdiv($abs, 100), $abs % 100);
}

/**
 * The user's spending per category from $start to $end (inclusive), in the
 * user's display currency: ['Eating out' => 8400, ...] in integer cents.
 */
function roast_category_totals(PDO $pdo, int $userId, string $currency, DateTimeImmutable $start, DateTimeImmutable $end): array
{
    $sum = money_sql_sum('amount', 'currency', $currency);
    $query = $pdo->prepare(
        "SELECT category, {$sum} AS total
         FROM transactions
         WHERE user_id = ?
           AND transaction_date >= ?
           AND transaction_date <= ?
           AND (bank_category IS NULL OR bank_category <> 'Payment/Credit')
           AND LOWER(TRIM(category)) <> 'income'
         GROUP BY category"
    );
    $query->execute([$userId, $start->format('Y-m-d'), $end->format('Y-m-d')]);

    $totals = [];
    foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $row) {
        // A failed currency conversion must not silently become zero.
        if ($row['total'] === null) {
            throw new RuntimeException('Could not convert amounts to the selected currency.');
        }
        $category = (string) $row['category'];
        $totals[$category] = ($totals[$category] ?? 0) + roast_cents((string) $row['total']);
    }
    return $totals;
}

/** Categories above zero as [[category, cents], ...], biggest first, ties A to Z. */
function roast_rank_categories(array $totals): array
{
    $ranked = [];
    foreach ($totals as $category => $cents) {
        if ($cents > 0) {
            $ranked[] = [(string) $category, $cents];
        }
    }
    usort($ranked, static function (array $a, array $b): int {
        return ($b[1] <=> $a[1]) ?: (strcasecmp($a[0], $b[0]) ?: strcmp($a[0], $b[0]));
    });
    return $ranked;
}

/** The biggest ROAST_ROTATION_SIZE ranked categories with at least ROAST_MIN_AMOUNT. */
function roast_qualifying(array $ranked): array
{
    $minimum = roast_cents(ROAST_MIN_AMOUNT);
    $qualifying = array_values(array_filter($ranked, static fn (array $pick): bool => $pick[1] >= $minimum));
    return array_slice($qualifying, 0, ROAST_ROTATION_SIZE);
}

/**
 * The next category to roast from the qualifying list, advancing the
 * position stored in $session. The position starts over at the biggest when
 * the user or the list (categories and amounts) differs from last time.
 */
function roast_next_in_rotation(array $qualifying, int $userId, array &$session): array
{
    $fingerprint = hash('sha256', json_encode($qualifying));
    $state = $session[ROAST_SESSION_KEY] ?? null;
    $position = 0;
    if (is_array($state)
        && ($state['user_id'] ?? null) === $userId
        && ($state['fingerprint'] ?? null) === $fingerprint
        && is_int($state['next'] ?? null)) {
        $position = $state['next'] % count($qualifying);
    }

    $session[ROAST_SESSION_KEY] = [
        'user_id'     => $userId,
        'fingerprint' => $fingerprint,
        'next'        => ($position + 1) % count($qualifying),
    ];
    return $qualifying[$position];
}

/**
 * The category to roast as [category, cents], or null when there is none:
 * the next qualifying category in turn, else the single biggest one.
 */
function roast_pick_category(array $totals, int $userId, array &$session): ?array
{
    $ranked = roast_rank_categories($totals);
    if ($ranked === []) {
        unset($session[ROAST_SESSION_KEY]);
        return null;
    }

    $qualifying = roast_qualifying($ranked);
    if ($qualifying === []) {
        unset($session[ROAST_SESSION_KEY]);
        return $ranked[0];
    }
    return roast_next_in_rotation($qualifying, $userId, $session);
}

/** The template list for a category (matched ignoring case and spaces), or the default list. */
function roast_templates_for(string $category): array
{
    return ROAST_TEMPLATES[strtolower(trim($category))] ?? ROAST_TEMPLATES['default'];
}

/** Fill one template with the exact category name and amount. */
function roast_fill(string $template, string $category, string $amount): string
{
    return strtr($template, ['{category}' => $category, '{amount}' => $amount]);
}

/** A random roast for this category and amount. */
function roast_sentence(string $category, string $amount): string
{
    $templates = roast_templates_for($category);
    return roast_fill($templates[random_int(0, count($templates) - 1)], $category, $amount);
}

/**
 * Response body for one user: the roast, or the "nothing to roast" message.
 * $session holds the rotation position (normally $_SESSION).
 */
function roast_build(PDO $pdo, int $userId, DateTimeImmutable $today, array &$session): array
{
    $currency = money_user_currency($pdo, $userId);
    $start = $today->modify('-' . (ROAST_WINDOW_DAYS - 1) . ' days');
    $pick = roast_pick_category(roast_category_totals($pdo, $userId, $currency, $start, $today), $userId, $session);
    if ($pick === null) {
        return ['roast' => null, 'message' => ROAST_NOTHING_MESSAGE];
    }

    [$category, $cents] = $pick;
    $amount = roast_money($cents);
    return [
        'roast'    => roast_sentence($category, $amount),
        'category' => $category,
        'amount'   => $amount,
        'currency' => $currency,
    ];
}

/**
 * Handle one GET request: emit the roast JSON, or a 401 when not logged in.
 * Always sets Content-Type and Cache-Control.
 */
function roast_handle_request(): void
{
    // Identity comes from the session only. No user id is read from the URL.
    $userId = auth_user_id();

    // Set after the session starts, because session_start() sends its own
    // Cache-Control header that would otherwise replace this one.
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');

    if ($userId === null) {
        http_response_code(401);
        echo json_encode(['error' => 'Not logged in.']);
        return;
    }

    try {
        $out = roast_build(db(), $userId, roast_today(), $_SESSION);
    } catch (Throwable $ex) {
        // Never leak the driver message; it carries the database name/user.
        error_log('Slushie roast error: ' . $ex->getMessage());
        http_response_code(500);
        echo json_encode(['error' => 'Something went wrong. Please try again.']);
        return;
    }

    echo json_encode($out, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
}
