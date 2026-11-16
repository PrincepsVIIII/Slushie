<?php
/**
 * Slushie - Investment Suggestions Backend Logic.
 *
 * Implements investment suggestions calculation based on available funds pool
 * (depository checking and savings accounts) and user savings goals.
 */

declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth/session.php';
require_once __DIR__ . '/accounts.php';
require_once __DIR__ . '/goals.php';

function investment_suggestions_json(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
    exit;
}

/**
 * Compute the funds pool as the sum of balances across all depository checking
 * and savings accounts owned by the user.
 */
function investment_suggestions_get_funds_pool(PDO $pdo, int $userId): float
{
    accounts_ensure_table($pdo);
    $stmt = $pdo->prepare('SELECT id, name, type, balance FROM accounts WHERE user_id = ? ORDER BY id');
    $stmt->execute([$userId]);
    $accounts = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $totalCents = 0;
    foreach ($accounts as $acc) {
        $type = strtolower(trim((string) ($acc['type'] ?? '')));
        $name = strtolower(trim((string) ($acc['name'] ?? '')));

        // Check if account is a depository checking or savings account
        $isDepository = false;
        if (in_array($type, ['bank', 'checking', 'savings', 'depository'], true)) {
            $isDepository = true;
        } elseif (strpos($name, 'checking') !== false || strpos($name, 'savings') !== false) {
            // Exclude liabilities and non-depository assets
            if (!in_array($type, ['creditcard', 'loan', 'informalloan', 'informal_loan', 'investment'], true)) {
                $isDepository = true;
            }
        }

        if ($isDepository) {
            $cents = accounts_row_to_cents((string) ($acc['balance'] ?? '0'));
            $totalCents += $cents;
        }
    }

    return (float) ($totalCents / 100);
}

/**
 * Main request handler for GET /api/investment_suggestions.php.
 */
function investment_suggestions_handle_request(): void
{
    $method = $_SERVER['REQUEST_METHOD'] ?? '';
    if ($method !== 'GET') {
        header('Allow: GET');
        investment_suggestions_json(['error' => 'Method not allowed.'], 405);
    }

    $userId = auth_user_id();
    if ($userId === null) {
        investment_suggestions_json(['error' => 'Authentication required.'], 401);
    }

    try {
        $pdo = db();
        goals_ensure_columns($pdo);

        $fundsPool = investment_suggestions_get_funds_pool($pdo, $userId);
        $goals = goals_fetch_all($pdo, $userId);

        // Analyze goals
        $emergencyGoal = null;
        $hasLongTermGoal = false;

        foreach ($goals as $g) {
            $name = (string) ($g['name'] ?? '');
            if (stripos($name, 'emergency') !== false) {
                $emergencyGoal = $g;
            }
            $term = (string) ($g['term'] ?? '');
            $targetDate = $g['targetDate'] ?? null;
            if ($term === 'long' || stripos($name, 'retirement') !== false) {
                $hasLongTermGoal = true;
            } elseif (is_string($targetDate) && $targetDate !== '') {
                $timestamp = strtotime($targetDate);
                if ($timestamp !== false && $timestamp > (time() + 365 * 86400)) {
                    $hasLongTermGoal = true;
                }
            }
        }

        $emergencyCompleted = false;
        if ($emergencyGoal !== null) {
            $saved = (float) ($emergencyGoal['savedAmount'] ?? 0);
            $target = (float) ($emergencyGoal['targetAmount'] ?? 0);
            $emergencyCompleted = (!empty($emergencyGoal['isCompleted']))
                || (!empty($emergencyGoal['completedOn']))
                || ($target > 0 && $saved >= $target);
        }

        $suggestions = [];

        if (count($goals) === 0) {
            // Scenario C: No set goals / new user
            $suggestions = [
                [
                    'area' => 'Getting Started',
                    'category' => 'Guidance',
                    'prompt' => 'Set a savings goal and add funds to your accounts to receive tailored investment suggestions.',
                ],
            ];
        } elseif ($emergencyGoal !== null && !$emergencyCompleted) {
            // Scenario A: Emergency Fund Incomplete / Low Funds -> Prioritize Capital Preservation
            $suggestions = [
                [
                    'area' => 'High-Yield Savings Account',
                    'category' => 'Capital Preservation',
                    'prompt' => 'Prioritize building liquid cash reserves in a High-Yield Savings Account (HYSA) to complete your emergency fund before investing in equity markets.',
                ],
            ];
        } elseif ($fundsPool < 2000.00) {
            // Low funds without completed emergency fund
            $suggestions = [
                [
                    'area' => 'High-Yield Savings Account',
                    'category' => 'Capital Preservation',
                    'prompt' => 'Prioritize building liquid cash reserves in a High-Yield Savings Account (HYSA) for capital preservation and short-term liquidity.',
                ],
            ];
        } else {
            // Scenario B: Surplus Funds & Long-Term Goals / Emergency Fund Complete
            $suggestions = [
                [
                    'area' => 'Broad-Market Index Funds',
                    'category' => 'Growth',
                    'prompt' => 'With your emergency fund established and a long-term investment horizon, consider low-cost broad-market index funds (e.g., S&P 500 or total stock market) for long-term compound growth.',
                ],
                [
                    'area' => 'Roth IRA',
                    'category' => 'Retirement',
                    'prompt' => 'Take advantage of tax-free growth and tax-free withdrawals in retirement by contributing surplus funds into a Roth IRA for your long-term future.',
                ],
            ];
        }

        investment_suggestions_json([
            'fundsPool' => $fundsPool,
            'goals' => $goals,
            'suggestions' => $suggestions,
        ], 200);

    } catch (Throwable $e) {
        error_log('Investment suggestions API error: ' . $e->getMessage());
        investment_suggestions_json(['error' => 'Database error.'], 500);
    }
}
