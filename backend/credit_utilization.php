<?php
declare(strict_types=1);

/**
 * Slushie - Credit utilization API.
 *
 * GET api/credit_utilization.php returns how much of the logged-in user's credit
 * limit is in use, for the Credit Cards box on the Accounts page:
 *   utilization  = total balance / total limit * 100, one decimal (e.g. "46.7")
 *   totalBalance, totalLimit = sums over the user's credit cards, two decimals
 *   cards        = each card's name, balance, limit and utilization
 * Only credit cards with a limit above 0 count. With none, utilization is null
 * and message asks the user to add one. Money is summed in integer cents and
 * every query is a prepared statement scoped to the logged-in user.
 */

require_once __DIR__ . '/auth/session.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/accounts.php';

function credit_utilization_json(mixed $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_SLASHES);
    exit;
}

/** 30000 -> "300.00". */
function credit_utilization_amount(int $cents): string
{
    return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
}

/** Percentage with one decimal, rounded half up: (300, 1000) -> "30.0". The limit must be above 0. */
function credit_utilization_percent(int $balanceCents, int $limitCents): string
{
    $tenths = intdiv($balanceCents * 2000 + $limitCents, $limitCents * 2);
    return intdiv($tenths, 10) . '.' . ($tenths % 10);
}

/** The user's credit cards that have a limit above 0, as [name, balance in cents, limit in cents]. */
function credit_utilization_cards(PDO $connection, int $userId): array
{
    $query = $connection->prepare(
        "SELECT name, ROUND(balance * 100) AS balance_cents, ROUND(credit_limit * 100) AS limit_cents
         FROM accounts
         WHERE user_id = ? AND type = 'creditCard' AND credit_limit > 0
         ORDER BY id"
    );
    $query->execute([$userId]);

    $cards = [];
    foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $cards[] = [(string) $row['name'], (int) $row['balance_cents'], (int) $row['limit_cents']];
    }
    return $cards;
}

/** The response body for a list of [name, balance cents, limit cents] cards. */
function credit_utilization_summary(array $cards): array
{
    if (count($cards) === 0) {
        return [
            'utilization' => null,
            'message' => 'Add a credit card with a credit limit to see your utilization.',
        ];
    }

    $totalBalance = 0;
    $totalLimit = 0;
    $list = [];
    foreach ($cards as [$name, $balanceCents, $limitCents]) {
        $totalBalance += $balanceCents;
        $totalLimit += $limitCents;
        $list[] = [
            'name' => $name,
            'balance' => credit_utilization_amount($balanceCents),
            'limit' => credit_utilization_amount($limitCents),
            'utilization' => credit_utilization_percent($balanceCents, $limitCents),
        ];
    }

    return [
        'utilization' => credit_utilization_percent($totalBalance, $totalLimit),
        'totalBalance' => credit_utilization_amount($totalBalance),
        'totalLimit' => credit_utilization_amount($totalLimit),
        'cards' => $list,
    ];
}

function credit_utilization_handle_request(string $method): void
{
    if ($method !== 'GET') {
        header('Allow: GET');
        credit_utilization_json(['error' => 'Method not allowed.'], 405);
    }

    $userId = auth_user_id();
    if ($userId === null) {
        credit_utilization_json(['error' => 'Not logged in'], 401);
    }

    try {
        $connection = db();
        // The accounts table and its credit_limit column may not exist yet on a fresh or older database.
        accounts_ensure_table($connection);
        $cards = credit_utilization_cards($connection, $userId);
        credit_utilization_json(credit_utilization_summary($cards));
    } catch (Throwable $error) {
        error_log('Slushie credit utilization error: ' . $error->getMessage());
        credit_utilization_json(['error' => 'Credit utilization is temporarily unavailable.'], 500);
    }
}
