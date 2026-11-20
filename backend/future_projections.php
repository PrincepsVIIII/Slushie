<?php
declare(strict_types=1);

require_once __DIR__ . '/accounts.php';
require_once __DIR__ . '/money.php';

const FUTURE_PROJECTION_STRATEGIES = [
    'conservative' => ['label' => 'Conservative', 'annualReturnPercent' => 3],
    'balanced' => ['label' => 'Balanced', 'annualReturnPercent' => 5],
    'growth' => ['label' => 'Growth', 'annualReturnPercent' => 7],
];
const FUTURE_PROJECTION_DEFAULT_YEARS = 20;
const FUTURE_PROJECTION_MAX_YEARS = 50;

function future_projections_json(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function future_projections_input_error(string $field, string $message, int $status = 400): never
{
    future_projections_json(['error' => $message, 'field' => $field], $status);
}

function future_projections_account_ids(mixed $rawIds, string $field): array
{
    if (!is_array($rawIds) || !array_is_list($rawIds)) {
        future_projections_input_error($field, 'Select accounts using a list of account IDs.');
    }
    $accountIds = [];
    foreach ($rawIds as $rawId) {
        if (!is_string($rawId) || !ctype_digit($rawId) || (int) $rawId < 1 || (int) $rawId > 2147483647) {
            future_projections_input_error($field, 'Select accounts using valid account IDs.');
        }
        $id = (int) $rawId;
        $accountIds[$id] = $id;
    }
    return array_values($accountIds);
}

function future_projections_inputs(array $query, string $currency, int $baseYear): array
{
    if (isset($query['inputCurrency']) && !is_string($query['inputCurrency'])) {
        future_projections_input_error('inputCurrency', 'Use a single input currency.');
    }
    try {
        money_check_input_currency($query, $currency);
    } catch (InvalidArgumentException $error) {
        future_projections_input_error('inputCurrency', $error->getMessage(), 409);
    }

    $precision = money_currency($currency)['precision'];
    $contribution = money_parse_amount($query['monthlyContribution'] ?? '0', $currency, allowZero: true);
    if ($contribution === null) {
        $limit = money_format($precision === 0 ? '99999999' : '99999999.99', $currency);
        $decimalRule = $precision === 0 ? 'using whole units' : 'with up to two decimal places';
        future_projections_input_error('monthlyContribution', "Enter a monthly contribution from zero to {$limit} {$decimalRule}.");
    }

    $year = $query['targetYear'] ?? (string) ($baseYear + FUTURE_PROJECTION_DEFAULT_YEARS);
    $minYear = $baseYear + 1;
    $maxYear = $baseYear + FUTURE_PROJECTION_MAX_YEARS;
    if (!is_string($year) || !preg_match('/^\d{4}$/D', $year) || (int) $year < $minYear || (int) $year > $maxYear) {
        future_projections_input_error('targetYear', "Enter a target year from {$minYear} to {$maxYear}.");
    }

    $strategy = $query['strategy'] ?? 'balanced';
    if (!is_string($strategy) || !isset(FUTURE_PROJECTION_STRATEGIES[$strategy])) {
        future_projections_input_error('strategy', 'Choose Conservative, Balanced, or Growth.');
    }

    // Omission defaults to all owned investments. An empty value selects none.
    $investmentIds = $query['investmentAccountIds'] ?? null;
    if ($investmentIds !== null) {
        $investmentIds = future_projections_account_ids(
            $investmentIds === '' ? [] : $investmentIds,
            'investmentAccountIds'
        );
    }

    return [
        'monthlyContribution' => money_round($contribution, $precision),
        'targetYear' => (int) $year,
        'strategy' => $strategy,
        'investmentAccountIds' => $investmentIds,
        'bankAccountIds' => future_projections_account_ids($query['bankAccountIds'] ?? [], 'bankAccountIds'),
    ];
}

function future_projections_account_sources(PDO $connection, int $userId, array $inputs, string $currency, int $precision): array
{
    // Read the account options and USD total from the same snapshot.
    $investmentIds = $inputs['investmentAccountIds'];
    $selection = array_merge($investmentIds ?? [], $inputs['bankAccountIds']) ?: [null];
    $placeholders = implode(', ', array_fill(0, count($selection), '?'));
    $defaultInvestments = $investmentIds === null ? "type = 'investment' OR " : '';
    $displayBalance = money_sql_convert('balance', 'stored_currency', $currency);
    $query = $connection->prepare(
        "SELECT id, name, type, {$displayBalance} AS display_balance,
                SUM(CASE WHEN {$defaultInvestments}id IN ({$placeholders}) THEN balance ELSE 0 END)
                    OVER () AS starting_balance
           FROM (
               SELECT id, name, type, balance, 'USD' AS stored_currency
                 FROM accounts
                WHERE user_id = ? AND BINARY type IN ('investment', 'bank')
           ) eligible
          ORDER BY id"
    );
    $query->execute([...$selection, $userId]);

    $accounts = ['investment' => [], 'bank' => []];
    $startingBalanceUsd = '0.00';
    while ($row = $query->fetch(PDO::FETCH_ASSOC)) {
        $startingBalanceUsd = (string) $row['starting_balance'];
        $id = (int) $row['id'];
        $accounts[$row['type']][$id] = [
            'id' => $id,
            'name' => (string) $row['name'],
            'displayBalance' => money_round((string) $row['display_balance'], $precision),
        ];
    }

    $selectedInvestments = $investmentIds ?? array_keys($accounts['investment']);
    foreach ([
        'investmentAccountIds' => ['investment', $selectedInvestments],
        'bankAccountIds' => ['bank', $inputs['bankAccountIds']],
    ] as $field => [$type, $ids]) {
        foreach ($ids as $id) {
            if (!isset($accounts[$type][$id])) {
                future_projections_input_error($field, "One or more selected {$type} accounts are unavailable.");
            }
        }
    }

    return [
        'investmentAccounts' => array_values($accounts['investment']),
        'bankAccounts' => array_values($accounts['bank']),
        'selectedInvestmentAccountIds' => $selectedInvestments,
        'startingBalanceUsd' => $startingBalanceUsd,
    ];
}

function future_projections_calculate(PDO $connection, string $startingBalance, int $baseYear, int $precision, array $inputs): array
{
    $annualRate = FUTURE_PROJECTION_STRATEGIES[$inputs['strategy']]['annualReturnPercent'];
    $months = ($inputs['targetYear'] - $baseYear) * 12;

    // The rate is a percentage, so its monthly fraction is annual_rate / 1200.
    // DECIMAL keeps sub-cent growth through the monthly recurrence on both MySQL and MariaDB.
    $query = $connection->prepare(
        'WITH RECURSIVE assumptions AS (
             SELECT CAST(? AS DECIMAL(38, 12)) AS starting_balance,
                    CAST(? AS DECIMAL(10, 2)) AS contribution,
                    CAST(? AS SIGNED) AS annual_rate,
                    CAST(? AS SIGNED) AS horizon_months,
                    CAST(? AS SIGNED) AS currency_precision
         ), projection AS (
             SELECT 0 AS elapsed_months, starting_balance AS balance FROM assumptions
             UNION ALL
             SELECT elapsed_months + 1,
                    CAST(balance * (1200 + annual_rate) / 1200 + contribution AS DECIMAL(38, 12))
               FROM projection
               JOIN assumptions ON elapsed_months < horizon_months
         )
         SELECT elapsed_months DIV 12 AS elapsed_years,
                ROUND(balance, currency_precision) AS balance,
                starting_balance + contribution * elapsed_months AS contributed_principal,
                contribution * elapsed_months AS total_contributions,
                ROUND(balance, currency_precision) - starting_balance - contribution * elapsed_months AS estimated_growth
           FROM projection
           CROSS JOIN assumptions
          WHERE MOD(elapsed_months, 12) = 0
          ORDER BY elapsed_months'
    );
    $query->execute([$startingBalance, $inputs['monthlyContribution'], $annualRate, $months, $precision]);
    $rows = $query->fetchAll(PDO::FETCH_ASSOC);

    $yearlyBalances = [];
    foreach ($rows as $row) {
        $yearlyBalances[] = [
            'year' => $baseYear + (int) $row['elapsed_years'],
            'balance' => money_round((string) $row['balance'], $precision),
            'contributedPrincipal' => money_round((string) $row['contributed_principal'], $precision),
        ];
    }

    $final = end($rows);
    if ($final === false || (int) $final['elapsed_years'] !== $inputs['targetYear'] - $baseYear) {
        throw new RuntimeException('Projection ended before the target year.');
    }

    return [
        'startingBalance' => $startingBalance,
        'projectedBalance' => money_round((string) $final['balance'], $precision),
        'totalContributions' => money_round((string) $final['total_contributions'], $precision),
        'estimatedGrowth' => money_round((string) $final['estimated_growth'], $precision),
        'yearlyBalances' => $yearlyBalances,
    ];
}

function future_projections_handle_request(string $method): never
{
    if ($method !== 'GET') {
        header('Allow: GET');
        future_projections_json(['error' => 'Method not allowed.'], 405);
    }

    $userId = auth_user_id();
    if ($userId === null) {
        future_projections_json(['error' => 'Authentication required.'], 401);
    }

    try {
        $connection = db();
        $currency = money_user_currency($connection, $userId);
        $precision = money_currency($currency)['precision'];
        $baseYear = (int) (new DateTimeImmutable('now', new DateTimeZone('America/New_York')))->format('Y');
        $inputs = future_projections_inputs($_GET, $currency, $baseYear);

        accounts_ensure_table($connection);
        $sources = future_projections_account_sources($connection, $userId, $inputs, $currency, $precision);
        $inputs['investmentAccountIds'] = $sources['selectedInvestmentAccountIds'];
        $startingBalance = money_round(money_convert($connection, $sources['startingBalanceUsd'], 'USD', $currency), $precision);

        future_projections_json([
            'currency' => $currency,
            'baseYear' => $baseYear,
            'minTargetYear' => $baseYear + 1,
            'maxTargetYear' => $baseYear + FUTURE_PROJECTION_MAX_YEARS,
            'strategies' => FUTURE_PROJECTION_STRATEGIES,
            'investmentAccounts' => $sources['investmentAccounts'],
            'bankAccounts' => $sources['bankAccounts'],
            'investmentAccountCount' => count($sources['investmentAccounts']),
            'inputs' => $inputs,
            ...future_projections_calculate($connection, $startingBalance, $baseYear, $precision, $inputs),
        ]);
    } catch (Throwable $error) {
        error_log('Slushie future projections error: ' . $error->getMessage());
        future_projections_json(['error' => 'Future projections are temporarily unavailable.'], 500);
    }
}
