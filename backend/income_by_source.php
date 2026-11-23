<?php
/**
 * Slushie - Income by source (Card #274, backend).
 *
 * Group all of the logged-in user's income by where it came from (the
 * merchant), with a total per source and the payouts that make it up. A row is
 * income when its category is "Income" (trimmed, any case). Sources are matched
 * on the trimmed merchant, case-insensitively, so "DoorDash" and "doordash "
 * are one group, shown under the trimmed merchant of its earliest payout.
 *
 * Amounts are shown positive (absolute value), so this works whichever sign a
 * row was saved with. All money math is done in integer cents.
 *
 * The user is taken from the session only, and the query is a prepared
 * statement scoped to that user. Called by api/income_by_source.php (GET only).
 */

declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth/session.php';

/**
 * Turn a stored amount ("1600.00", "-85.2", "300") into absolute integer cents
 * by parsing the digits, so no float rounding ever touches the money.
 */
function income_by_source_cents(string $amount): int
{
    if (!preg_match('/^\s*[+-]?(\d+)(?:\.(\d*))?\s*$/D', $amount, $parts)) {
        throw new UnexpectedValueException('Unreadable amount: ' . $amount);
    }
    $fraction = str_pad(substr($parts[2] ?? '', 0, 2), 2, '0');
    return (int) $parts[1] * 100 + (int) $fraction;
}

/** Format integer cents as "3200.00": two decimals, no thousands separator. */
function income_by_source_money(int $cents): string
{
    return sprintf('%d.%02d', intdiv($cents, 100), $cents % 100);
}

/**
 * Build the grouped response from income rows that are already ordered by
 * date, then id (oldest first), so the first row seen for a source is its
 * earliest payout and the payouts come out in the right order.
 */
function income_by_source_group(array $rows): array
{
    $groups = [];
    foreach ($rows as $r) {
        $merchant = trim((string) $r['merchant']);
        $key = mb_strtolower($merchant, 'UTF-8');
        $cents = income_by_source_cents((string) $r['amount']);

        if (!isset($groups[$key])) {
            $groups[$key] = ['source' => $merchant, 'cents' => 0, 'payouts' => []];
        }
        $groups[$key]['cents'] += $cents;
        $groups[$key]['payouts'][] = [
            'id'     => (int) $r['id'],
            'amount' => income_by_source_money($cents),
            'date'   => (string) $r['transaction_date'],
        ];
    }

    // Largest total first, then source name A to Z.
    usort($groups, function (array $a, array $b): int {
        if ($a['cents'] !== $b['cents']) {
            return $b['cents'] <=> $a['cents'];
        }
        return strcasecmp($a['source'], $b['source']) ?: strcmp($a['source'], $b['source']);
    });

    $out = [];
    foreach ($groups as $g) {
        $out[] = [
            'source'  => $g['source'],
            'total'   => income_by_source_money($g['cents']),
            'payouts' => $g['payouts'],
        ];
    }
    return $out;
}

/**
 * Handle one GET request: emit the JSON array of income groups, or a 401 when
 * not logged in. Always sets Content-Type and Cache-Control.
 */
function income_by_source_handle_request(): void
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

    // All of the user's income, any date. Oldest first so grouping can take
    // the earliest payout's merchant as the display name.
    $sql = <<<'SQL'
        SELECT id, merchant, amount, transaction_date
          FROM transactions
         WHERE user_id = ?
           AND LOWER(TRIM(category)) = 'income'
         ORDER BY transaction_date ASC, id ASC
        SQL;

    try {
        $stmt = db()->prepare($sql);
        $stmt->execute([$userId]);
        $out = income_by_source_group($stmt->fetchAll());
    } catch (Throwable $ex) {
        // Never leak the driver message; it carries the database name/user.
        error_log('Slushie income_by_source error: ' . $ex->getMessage());
        http_response_code(500);
        echo json_encode(['error' => 'Something went wrong. Please try again.']);
        return;
    }

    echo json_encode($out, JSON_INVALID_UTF8_SUBSTITUTE);
}
