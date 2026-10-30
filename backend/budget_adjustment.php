<?php
/**
 * Slushie - Budget adjustment (Card #281, backend; user story #67).
 *
 * For the logged-in user's budgets this month, find the categories that are
 * overspent and recommend how much to cut from the others so the month still
 * adds up to the monthly budget.
 *
 * "Spent" uses the same rules as the My Budget page (backend/budgets.php):
 * the current calendar month, transactions.category matched to
 * budgets.category, Payment/Credit rows and Income rows skipped, signed
 * amounts (refunds subtract). All money math is done in integer cents.
 *
 *   overspent:     spent > budget, over_by = spent - budget
 *   room:          every other category, max(0, budget - max(spent, 0))
 *   on_track:      nothing is overspent
 *   adjust:        total room covers the overspend; it is split across the
 *                  categories with room in proportion to their room, using
 *                  largest remainder so the cents add up exactly
 *   cannot_offset: total room is smaller than the overspend; every category
 *                  with room is cut by all of its room
 *
 * The user is taken from the session only, and every query is a prepared
 * statement scoped to that user. Called by api/budget_adjustment.php (GET only).
 */

declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth/session.php';
require_once __DIR__ . '/budgets.php';

/** Signed integer cents from a stored or summed amount, the same way backend/budgets.php does it. */
function budget_adjustment_cents(mixed $amount): int
{
    return ($amount === null || $amount === false) ? 0 : (int) round(((float) $amount) * 100);
}

/** Format integer cents as "1050.00" or "-20.00": two decimals, no thousands separator. */
function budget_adjustment_money(int $cents): string
{
    $abs = abs($cents);
    return ($cents < 0 ? '-' : '') . sprintf('%d.%02d', intdiv($abs, 100), $abs % 100);
}

/**
 * Each budget row for the user with this month's spending in its category:
 * [['category' => string, 'budget' => cents, 'spent' => cents], ...], A to Z.
 */
function budget_adjustment_fetch(PDO $pdo, int $userId, DateTimeImmutable $today): array
{
    $monthStart = $today->format('Y-m-01');
    $nextMonthStart = $today->modify('first day of next month')->format('Y-m-01');

    $stmtBudgets = $pdo->prepare('SELECT category, amount FROM budgets WHERE user_id = ? ORDER BY category ASC');
    $stmtBudgets->execute([$userId]);

    // Same filter as budgets_calculate_category() in backend/budgets.php
    $stmtSpent = $pdo->prepare(
        "SELECT SUM(amount) FROM transactions
         WHERE user_id = ?
           AND category = ?
           AND (bank_category IS NULL OR bank_category <> 'Payment/Credit')
           AND LOWER(TRIM(category)) <> 'income'
           AND transaction_date >= ?
           AND transaction_date < ?"
    );

    $rows = [];
    foreach ($stmtBudgets->fetchAll(PDO::FETCH_ASSOC) as $b) {
        $category = (string) $b['category'];
        $stmtSpent->execute([$userId, $category, $monthStart, $nextMonthStart]);
        $rows[] = [
            'category' => $category,
            'budget'   => budget_adjustment_cents($b['amount']),
            'spent'    => budget_adjustment_cents($stmtSpent->fetchColumn()),
        ];
    }
    return $rows;
}

/** Category names A to Z (case-insensitive, then exact). */
function budget_adjustment_compare(string $a, string $b): int
{
    return strcasecmp($a, $b) ?: strcmp($a, $b);
}

/** Build the response body from the rows budget_adjustment_fetch() returns. */
function budget_adjustment_build(array $rows, string $month): array
{
    $monthlyBudget = 0;
    $totalSpent = 0;
    $amountOver = 0;
    $totalRoom = 0;
    $overspent = [];
    $withRoom = [];

    foreach ($rows as $r) {
        $monthlyBudget += $r['budget'];
        $totalSpent += $r['spent'];

        if ($r['spent'] > $r['budget']) {
            $overBy = $r['spent'] - $r['budget'];
            $amountOver += $overBy;
            $overspent[] = $r + ['over_by' => $overBy];
            continue;
        }

        $room = max(0, $r['budget'] - max($r['spent'], 0));
        if ($room > 0) {
            $totalRoom += $room;
            $withRoom[] = $r + ['room' => $room];
        }
    }

    usort($overspent, fn (array $a, array $b): int => budget_adjustment_compare($a['category'], $b['category']));
    usort($withRoom, fn (array $a, array $b): int => budget_adjustment_compare($a['category'], $b['category']));

    $message = null;
    $reductions = [];
    if ($amountOver === 0) {
        $status = 'on_track';
    } elseif ($totalRoom >= $amountOver) {
        $status = 'adjust';

        // Largest remainder: everyone gets the floor of their exact share, then
        // the leftover cents go one each to the largest remainders (ties A to Z,
        // which is the order $withRoom is already in, and usort is stable).
        $handedOut = 0;
        $remainders = [];
        foreach ($withRoom as $i => $r) {
            $reductions[$i] = intdiv($amountOver * $r['room'], $totalRoom);
            $remainders[$i] = ($amountOver * $r['room']) % $totalRoom;
            $handedOut += $reductions[$i];
        }
        $order = array_keys($remainders);
        usort($order, fn (int $a, int $b): int => $remainders[$b] <=> $remainders[$a] ?: $a <=> $b);
        for ($left = $amountOver - $handedOut, $k = 0; $left > 0; $left--, $k++) {
            $reductions[$order[$k]]++;
        }
    } else {
        $status = 'cannot_offset';
        foreach ($withRoom as $i => $r) {
            $reductions[$i] = $r['room'];
        }
        $message = sprintf(
            'Your other categories can only cover %s of the %s you overspent.',
            budget_adjustment_money($totalRoom),
            budget_adjustment_money($amountOver)
        );
    }

    $recommendations = [];
    if ($status !== 'on_track') {
        foreach ($withRoom as $i => $r) {
            $reduceBy = max(0, $reductions[$i]);
            $recommendations[] = [
                'category'      => $r['category'],
                'budget'        => budget_adjustment_money($r['budget']),
                'spent'         => budget_adjustment_money($r['spent']),
                'reduce_by'     => budget_adjustment_money($reduceBy),
                'revised_limit' => budget_adjustment_money(max(0, $r['budget'] - $reduceBy)),
            ];
        }
    }

    return [
        'month'           => $month,
        'monthly_budget'  => budget_adjustment_money($monthlyBudget),
        'total_spent'     => budget_adjustment_money($totalSpent),
        'amount_over'     => budget_adjustment_money($amountOver),
        'status'          => $status,
        'message'         => $message,
        'overspent'       => array_map(fn (array $o): array => [
            'category' => $o['category'],
            'budget'   => budget_adjustment_money($o['budget']),
            'spent'    => budget_adjustment_money($o['spent']),
            'over_by'  => budget_adjustment_money($o['over_by']),
        ], $overspent),
        'recommendations' => $recommendations,
    ];
}

/**
 * Handle one GET request: emit the adjustment JSON, or a 401 when not logged
 * in. Always sets Content-Type and Cache-Control.
 */
function budget_adjustment_handle_request(): void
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
        $pdo = db();
        $today = budgets_current_date($pdo);
        $out = budget_adjustment_build(budget_adjustment_fetch($pdo, $userId, $today), $today->format('Y-m'));
    } catch (Throwable $ex) {
        // Never leak the driver message; it carries the database name/user.
        error_log('Slushie budget_adjustment error: ' . $ex->getMessage());
        http_response_code(500);
        echo json_encode(['error' => 'Something went wrong. Please try again.']);
        return;
    }

    echo json_encode($out, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
}
